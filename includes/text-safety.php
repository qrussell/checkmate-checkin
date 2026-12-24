<?php
/**
 * Safe texting: who CheckMate may text, how often, and their STOP and HELP replies.
 *
 * - Countries: texts go only to numbers whose country calling code is allowed
 *   (Settings → Messages; by default the country of the sending number), so a
 *   typed number abroad can't run up the bill (SMS pumping).
 * - Daily limits: at most CHKM_TEXT_NUMBER_DAILY_LIMIT texts a day to any one
 *   number, and at most the site's daily limit to numbers that are on no
 *   household or account (guests). A text over a limit isn't sent, so the
 *   message falls back to email.
 * - STOP and HELP: the provider forwards replies to a secret address on the
 *   site (chkm_text_reply_url()). STOP (and the other opt-out words) marks the
 *   number as opted out; START or UNSTOP takes that back; HELP is answered. A
 *   send the provider refuses because the person opted out marks it too.
 * - Consent: when a number is typed into a form that says we may text it, the
 *   time and the form are saved with the number. The first text to a number
 *   ends with how to stop texts.
 *
 * Numbers are kept in the text_numbers table in E.164 form.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Most texts a day to one number. */
define( 'CHKM_TEXT_NUMBER_DAILY_LIMIT', 10 );

/** Default most texts a day, site-wide, to numbers on no household or account. */
define( 'CHKM_TEXT_GUEST_DAILY_LIMIT', 200 );

/** Words that stop texts, as carriers define them. */
function chkm_text_stop_words() {
	return array( 'STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'OPTOUT', 'REVOKE' );
}

/** Words that start texts again. */
function chkm_text_start_words() {
	return array( 'START', 'UNSTOP', 'YES', 'OPTIN' );
}

/** Words that ask for help. */
function chkm_text_help_words() {
	return array( 'HELP', 'INFO' );
}

/**
 * What a reply asks for. Pure, for tests.
 *
 * @param string $body The text the person sent.
 * @return string stop, start, help or '' (anything else).
 */
function chkm_text_reply_kind( $body ) {
	$word = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $body ) );
	if ( in_array( $word, chkm_text_stop_words(), true ) ) {
		return 'stop';
	}
	if ( in_array( $word, chkm_text_start_words(), true ) ) {
		return 'start';
	}
	if ( in_array( $word, chkm_text_help_words(), true ) ) {
		return 'help';
	}
	return '';
}

/** Two-digit country calling codes (the rest have one digit, 1 and 7, or three). */
function chkm_two_digit_calling_codes() {
	return array( 20, 27, 30, 31, 32, 33, 34, 36, 39, 40, 41, 43, 44, 45, 46, 47, 48, 49, 51, 52, 53, 54, 55, 56, 57, 58, 60, 61, 62, 63, 64, 65, 66, 81, 82, 84, 86, 90, 91, 92, 93, 94, 95, 98 );
}

/**
 * The country calling code of a number. Pure, for tests.
 *
 * @param string $phone Phone number (E.164 or one chkm_e164() understands).
 * @return string Digits, such as 1, 44 or 353; '' when unknown.
 */
function chkm_calling_code( $phone ) {
	$e164 = chkm_e164( $phone );
	if ( '' === $e164 || '+' !== $e164[0] || strlen( $e164 ) < 4 ) {
		return '';
	}
	$digits = substr( $e164, 1 );
	if ( '1' === $digits[0] || '7' === $digits[0] ) {
		return $digits[0];
	}
	if ( in_array( (int) substr( $digits, 0, 2 ), chkm_two_digit_calling_codes(), true ) ) {
		return substr( $digits, 0, 2 );
	}
	return substr( $digits, 0, 3 );
}

/**
 * Clean a typed list of calling codes. Pure, for tests.
 *
 * @param string $list Such as "+1, 44 52".
 * @return string Such as "1, 44, 52".
 */
function chkm_sanitize_calling_codes( $list ) {
	preg_match_all( '/\d{1,3}/', (string) $list, $m );
	return implode( ', ', array_values( array_unique( $m[0] ) ) );
}

/**
 * Calling codes texts may go to.
 *
 * @param array|null $s Text settings (chkm_get_text_settings() when null).
 * @return string[]
 */
function chkm_text_allowed_codes( $s = null ) {
	$s     = null === $s ? chkm_get_text_settings() : $s;
	$codes = array_filter( array_map( 'trim', explode( ',', chkm_sanitize_calling_codes( $s['countries'] ?? '' ) ) ) );
	if ( ! $codes ) {
		$from  = 'telnyx' === ( $s['provider'] ?? '' ) ? ( $s['telnyx_from'] ?? '' ) : ( $s['twilio_from'] ?? '' );
		$code  = chkm_calling_code( $from );
		$codes = '' !== $code ? array( $code ) : array( '1' );
	}
	return array_values( $codes );
}

/**
 * Whether a number is in a country texts may go to. Pure, for tests.
 *
 * @param string   $phone Phone number.
 * @param string[] $codes Allowed calling codes.
 * @return bool
 */
function chkm_text_country_allowed( $phone, array $codes ) {
	$code = chkm_calling_code( $phone );
	return '' !== $code && in_array( $code, $codes, true );
}

/**
 * Most texts a day, site-wide, to numbers on no household or account.
 *
 * @return int 0 for no limit.
 */
function chkm_text_guest_daily_limit() {
	$s = chkm_get_text_settings();
	return isset( $s['guest_daily'] ) && '' !== (string) $s['guest_daily'] ? max( 0, (int) $s['guest_daily'] ) : CHKM_TEXT_GUEST_DAILY_LIMIT;
}

/**
 * A number's row.
 *
 * @param string $phone Phone number.
 * @return object|null
 */
function chkm_text_number( $phone ) {
	global $wpdb;
	$e164 = chkm_e164( $phone );
	if ( '' === $e164 ) {
		return null;
	}
	$table = chkm_table( 'text_numbers' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE phone = %s", $e164 ) );
	return $row ? $row : null;
}

/**
 * Save something about a number, adding its row when new.
 *
 * @param string $phone  Phone number.
 * @param array  $fields Columns to set.
 */
function chkm_text_number_set( $phone, array $fields ) {
	global $wpdb;
	$e164 = chkm_e164( $phone );
	if ( '' === $e164 ) {
		return;
	}
	$table = chkm_table( 'text_numbers' );
	if ( chkm_text_number( $e164 ) ) {
		$wpdb->update( $table, $fields, array( 'phone' => $e164 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return;
	}
	$wpdb->insert( $table, array( 'phone' => $e164 ) + $fields ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Whether a number replied STOP (and not START since).
 *
 * @param string $phone Phone number.
 * @return bool
 */
function chkm_text_opted_out( $phone ) {
	$row = chkm_text_number( $phone );
	return $row && ! empty( $row->opted_out_at );
}

/**
 * Save that a person typed their number into a form that says we may text it.
 *
 * @param string $phone  Phone number.
 * @param string $source Where: guest_checkin, registration, household, signup.
 */
function chkm_text_record_consent( $phone, $source ) {
	if ( '' === chkm_e164( $phone ) || ! chkm_can_send_texts() ) {
		return;
	}
	chkm_text_number_set(
		$phone,
		array(
			'consent_at'     => current_time( 'mysql', true ),
			'consent_source' => mb_substr( sanitize_key( $source ), 0, 40 ),
		)
	);
}

/**
 * The line shown under a phone box when texts may be sent to it.
 *
 * @return string Empty when texts are off.
 */
function chkm_text_consent_note() {
	if ( ! chkm_can_send_texts() ) {
		return '';
	}
	return __( 'We may text this number about your check-ins and sign-ups. Message and data rates may apply. Reply STOP to stop, HELP for help.', 'checkmate-checkin' );
}

/**
 * Print the consent note, when texts are on.
 */
function chkm_text_consent_note_html() {
	$note = chkm_text_consent_note();
	if ( '' !== $note ) {
		echo '<small class="chkm-hint chkm-text-consent">' . esc_html( $note ) . '</small>';
	}
}

/**
 * Whether a number belongs to a household or an account.
 *
 * @param string $phone Phone number.
 * @return bool
 */
function chkm_text_number_known( $phone ) {
	global $wpdb;
	$norm = chkm_normalize_phone( $phone );
	if ( '' === $norm ) {
		return false;
	}
	$e164  = chkm_e164( $norm );
	$forms = array_values( array_unique( array( $norm, $e164, ltrim( $e164, '+' ) ) ) );
	$in    = implode( ',', array_fill( 0, count( $forms ), '%s' ) );
	$table = chkm_table( 'households' );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table names from chkm_table()/$wpdb, placeholders built above.
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE phone IN ({$in}) AND practice_ws = 0 LIMIT 1", $forms ) ) ) {
		return true;
	}
	$found = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->usermeta} WHERE meta_key = 'chkm_phone' AND meta_value IN ({$in}) LIMIT 1", $forms ) );
	// phpcs:enable
	return (bool) $found;
}

/**
 * Why a text may not go to a number right now, before counting it.
 *
 * @param string $phone Phone number.
 * @return string '' when it may go; else country, opted_out, number_limit or guest_limit.
 */
function chkm_text_blocked_reason( $phone ) {
	global $wpdb;
	if ( ! chkm_text_country_allowed( $phone, chkm_text_allowed_codes() ) ) {
		return 'country';
	}
	$row   = chkm_text_number( $phone );
	$today = chkm_site_today();
	if ( $row && ! empty( $row->opted_out_at ) ) {
		return 'opted_out';
	}
	if ( $row && $today === (string) $row->day && (int) $row->day_count >= CHKM_TEXT_NUMBER_DAILY_LIMIT ) {
		return 'number_limit';
	}
	$limit = chkm_text_guest_daily_limit();
	if ( $limit > 0 && ! chkm_text_number_known( $phone ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read straight from the table, as the count is kept there atomically.
		$sent = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'chkm_texts_guest_' . $today ) );
		if ( $sent >= $limit ) {
			return 'guest_limit';
		}
	}
	return '';
}

/**
 * Count a text that is about to go to a number.
 *
 * @param string $phone Phone number.
 * @return bool Whether this is the first text the number has had.
 */
function chkm_text_count_send( $phone ) {
	global $wpdb;
	$e164  = chkm_e164( $phone );
	$today = chkm_site_today();
	$row   = chkm_text_number( $e164 );
	$first = ! $row || empty( $row->first_text_at );
	$table = chkm_table( 'text_numbers' );
	$now   = current_time( 'mysql', true );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- an atomic count; table name from chkm_table().
	$wpdb->query(
		$wpdb->prepare(
			"INSERT INTO {$table} (phone, first_text_at, day, day_count) VALUES (%s, %s, %s, 1)
			ON DUPLICATE KEY UPDATE first_text_at = COALESCE(first_text_at, VALUES(first_text_at)), day_count = IF(day = VALUES(day), day_count + 1, 1), day = VALUES(day)",
			$e164,
			$now,
			$today
		)
	);
	if ( ! chkm_text_number_known( $e164 ) ) {
		$key = 'chkm_texts_guest_' . $today;
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no') ON DUPLICATE KEY UPDATE option_value = option_value + 1", $key ) );
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) );
		if ( 1 === $count ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name <> %s", $wpdb->esc_like( 'chkm_texts_guest_' ) . '%', $key ) );
		}
		if ( $count === chkm_text_guest_daily_limit() ) {
			chkm_log( 'text_guest_limit', null, 'site', 0, array( 'limit' => $count ) );
		}
	}
	// phpcs:enable
	return $first;
}

/**
 * Whether a provider's refusal means the person opted out. Pure, for tests.
 *
 * @param string $provider twilio or telnyx.
 * @param int    $status   HTTP status.
 * @param string $body     Response body.
 * @return bool
 */
function chkm_text_refused_opted_out( $provider, $status, $body ) {
	if ( $status >= 200 && $status < 300 ) {
		return false;
	}
	$data = json_decode( (string) $body, true );
	if ( 'telnyx' === $provider ) {
		foreach ( (array) ( $data['errors'] ?? array() ) as $error ) {
			if ( '40300' === (string) ( $error['code'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}
	return 21610 === (int) ( $data['code'] ?? 0 );
}

/**
 * Mark a number as opted out, or back in.
 *
 * @param string $phone Phone number.
 * @param bool   $out   True for STOP, false for START.
 */
function chkm_text_set_opted_out( $phone, $out ) {
	chkm_text_number_set( $phone, array( 'opted_out_at' => $out ? current_time( 'mysql', true ) : null ) );
	chkm_log( $out ? 'text_opted_out' : 'text_opted_in', null, 'site', 0, array( 'phone' => chkm_phone_tail( $phone ) ) );
}

/**
 * The last digits of a number, for logs.
 *
 * @param string $phone Phone number.
 * @return string Such as …4567.
 */
function chkm_phone_tail( $phone ) {
	$digits = preg_replace( '/\D+/', '', (string) $phone );
	return '…' . substr( $digits, -4 );
}

/** The line added to the first text a number gets. */
function chkm_text_stop_line() {
	return __( 'Reply STOP to stop texts.', 'checkmate-checkin' );
}

/** The answer to HELP. */
function chkm_text_help_answer() {
	/* translators: %s: site name */
	return sprintf( __( '%s check-in messages. Reply STOP to stop texts. For help, ask a staff member.', 'checkmate-checkin' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
}

// ---------------------------------------------------------------------------
// Replies from the provider
// ---------------------------------------------------------------------------

/** Option holding the secret in the reply address. */
define( 'CHKM_TEXT_REPLY_KEY_OPTION', 'chkm_text_reply_key' );

/**
 * The secret in the reply address, made the first time it is asked for.
 *
 * @return string
 */
function chkm_text_reply_key() {
	$key = (string) get_option( CHKM_TEXT_REPLY_KEY_OPTION, '' );
	if ( '' === $key ) {
		$key = chkm_random_string( 32, CHKM_KEY_ALPHABET );
		update_option( CHKM_TEXT_REPLY_KEY_OPTION, $key, false );
	}
	return $key;
}

/**
 * The address the provider sends replies to (its incoming-message webhook).
 *
 * @return string
 */
function chkm_text_reply_url() {
	return add_query_arg( 'key', chkm_text_reply_key(), rest_url( 'checkmate/v1/text-reply' ) );
}

add_action( 'rest_api_init', 'chkm_text_register_reply_route' );
/** Register the reply address. */
function chkm_text_register_reply_route() {
	register_rest_route(
		'checkmate/v1',
		'/text-reply',
		array(
			'methods'             => 'POST',
			'callback'            => 'chkm_text_handle_reply',
			'permission_callback' => 'chkm_text_reply_allowed',
		)
	);
}

/**
 * Whether a reply came with the right secret.
 *
 * @param WP_REST_Request $request Request.
 * @return bool
 */
function chkm_text_reply_allowed( $request ) {
	$key = (string) $request->get_param( 'key' );
	return '' !== $key && hash_equals( chkm_text_reply_key(), $key );
}

/**
 * Who sent a reply and what it said, from Twilio's form post or Telnyx's JSON. Pure, for tests.
 *
 * @param array $params Request parameters (form fields or decoded JSON).
 * @return array{from: string, body: string, provider: string}|null
 */
function chkm_text_parse_reply( array $params ) {
	if ( isset( $params['From'], $params['Body'] ) ) {
		return array(
			'from'     => (string) $params['From'],
			'body'     => (string) $params['Body'],
			'provider' => 'twilio',
		);
	}
	$payload = $params['data']['payload'] ?? null;
	if ( is_array( $payload ) && 'message.received' === ( $params['data']['event_type'] ?? '' ) ) {
		return array(
			'from'     => (string) ( $payload['from']['phone_number'] ?? '' ),
			'body'     => (string) ( $payload['text'] ?? '' ),
			'provider' => 'telnyx',
		);
	}
	return null;
}

/**
 * Handle a reply: STOP, START or HELP.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function chkm_text_handle_reply( $request ) {
	$reply = chkm_text_parse_reply( (array) $request->get_params() );
	$kind  = $reply ? chkm_text_reply_kind( $reply['body'] ) : '';
	if ( $reply && '' !== chkm_e164( $reply['from'] ) ) {
		if ( 'stop' === $kind ) {
			chkm_text_set_opted_out( $reply['from'], true );
		} elseif ( 'start' === $kind && chkm_text_opted_out( $reply['from'] ) ) {
			chkm_text_set_opted_out( $reply['from'], false );
		}
	}
	$answer = 'help' === $kind ? chkm_text_help_answer() : '';
	if ( $reply && 'twilio' === $reply['provider'] ) {
		// Twilio sends the answer itself, from TwiML.
		$xml = '<?xml version="1.0" encoding="UTF-8"?><Response>' . ( '' !== $answer ? '<Message>' . esc_xml( $answer ) . '</Message>' : '' ) . '</Response>';
		add_filter(
			'rest_pre_serve_request',
			function ( $served ) use ( $xml ) {
				if ( ! headers_sent() ) {
					header( 'Content-Type: text/xml; charset=utf-8' );
				}
				echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_xml().
				return true;
			}
		);
		return new WP_REST_Response( null, 200 );
	}
	if ( $reply && '' !== $answer ) {
		chkm_send_text( $reply['from'], $answer );
	}
	return new WP_REST_Response( array( 'ok' => true ), 200 );
}
