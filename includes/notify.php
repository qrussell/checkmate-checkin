<?php
/**
 * Registration messages, and text messages.
 *
 * Messages go out through chkm_send_message() (includes/messages.php): app
 * notification first, then email or text. Text messages go through Twilio or
 * Telnyx when its details are filled in under CheckMate → Settings. Another
 * plugin can send them instead by returning true from the chkm_send_text
 * filter.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding the text message provider's settings. */
define( 'CHKM_TEXT_OPTION', 'chkm_text_settings' );

/**
 * Text message settings merged over the defaults.
 *
 * @return array{provider: string, twilio_sid: string, twilio_token: string, twilio_from: string, telnyx_key: string, telnyx_from: string, countries: string, guest_daily: string}
 */
function chkm_get_text_settings() {
	$saved = get_option( CHKM_TEXT_OPTION, array() );
	return array_merge(
		array(
			'provider'     => '',
			'twilio_sid'   => '',
			'twilio_token' => '',
			'twilio_from'  => '',
			'telnyx_key'   => '',
			'telnyx_from'  => '',
			'countries'    => '',
			'guest_daily'  => '',
		),
		is_array( $saved ) ? $saved : array()
	);
}

/** Text message providers CheckMate sends through itself, by key. */
function chkm_text_providers() {
	return array(
		'twilio' => 'Twilio',
		'telnyx' => 'Telnyx',
	);
}

/**
 * Whether the chosen provider has everything it needs.
 *
 * @param array $s Text settings.
 * @return bool
 */
function chkm_text_provider_ready( array $s ) {
	switch ( $s['provider'] ?? '' ) {
		case 'twilio':
			return '' !== $s['twilio_sid'] && '' !== $s['twilio_token'] && '' !== $s['twilio_from'];
		case 'telnyx':
			return '' !== $s['telnyx_key'] && '' !== $s['telnyx_from'];
	}
	return false;
}

/** Whether text messages can be sent: Twilio or Telnyx is set up, or another plugin handles them. */
function chkm_can_send_texts() {
	/**
	 * Filters whether CheckMate offers text message confirmations.
	 *
	 * @param bool $can True when Twilio or Telnyx is set up.
	 */
	return (bool) apply_filters( 'chkm_can_send_texts', chkm_text_provider_ready( chkm_get_text_settings() ) );
}

/**
 * Send a text message.
 *
 * @param string $to   Phone number (digits, optional leading +).
 * @param string $body Message text.
 * @return bool Whether it was handed to the provider.
 */
function chkm_send_text( $to, $body ) {
	if ( function_exists( 'chkm_practice_mute' ) && chkm_practice_mute() ) {
		// Practice: nothing is texted. Reported as sent, so practice runs like the real thing.
		return true;
	}
	$blocked = chkm_text_blocked_reason( $to );
	/**
	 * Filters whether a text may go to a number (see includes/text-safety.php).
	 *
	 * @param string $blocked '' to send; else country, opted_out, number_limit or guest_limit.
	 * @param string $to      Phone number.
	 */
	if ( '' !== (string) apply_filters( 'chkm_text_blocked', $blocked, $to ) ) {
		return false;
	}
	if ( chkm_text_count_send( $to ) ) {
		$body = rtrim( $body ) . "\n" . chkm_text_stop_line();
	}
	/**
	 * Send a text message another way. Return true when sent, to skip Twilio and Telnyx.
	 *
	 * @param bool|null $sent Null to let CheckMate send it.
	 * @param string    $to   Phone number.
	 * @param string    $body Message.
	 */
	$sent = apply_filters( 'chkm_send_text', null, $to, $body );
	if ( null !== $sent ) {
		return (bool) $sent;
	}
	$s = chkm_get_text_settings();
	if ( ! chkm_text_provider_ready( $s ) ) {
		return false;
	}
	if ( 'telnyx' === $s['provider'] ) {
		$response = wp_remote_post(
			'https://api.telnyx.com/v2/messages',
			array(
				'timeout' => 8,
				'headers' => array(
					'Authorization' => 'Bearer ' . $s['telnyx_key'],
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'from' => chkm_e164( $s['telnyx_from'] ),
						'to'   => chkm_e164( $to ),
						'text' => $body,
					)
				),
			)
		);
	} else {
		$response = wp_remote_post(
			'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode( $s['twilio_sid'] ) . '/Messages.json',
			array(
				'timeout' => 8,
				'headers' => array(
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
					'Authorization' => 'Basic ' . base64_encode( $s['twilio_sid'] . ':' . $s['twilio_token'] ),
				),
				'body'    => array(
					'To'   => chkm_e164( $to ),
					'From' => chkm_e164( $s['twilio_from'] ),
					'Body' => $body,
				),
			)
		);
	}
	$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	if ( $code && chkm_text_refused_opted_out( $s['provider'], $code, wp_remote_retrieve_body( $response ) ) ) {
		// The person replied STOP to the provider before: stop trying.
		chkm_text_set_opted_out( $to, true );
	}
	return $code >= 200 && $code < 300;
}

/**
 * A phone number in E.164 form. Ten-digit numbers without a "+" are taken as
 * North American (+1); other numbers need their country code.
 *
 * @param string $phone Normalized phone number.
 * @return string
 */
function chkm_e164( $phone ) {
	$phone = chkm_normalize_phone( $phone );
	if ( '' === $phone || '+' === $phone[0] ) {
		return $phone;
	}
	return ( 10 === strlen( $phone ) ? '+1' : '+' ) . $phone;
}

/**
 * The text of a registration message, for email or text.
 *
 * @param string $kind   confirmed, waitlisted, promoted, cancelled or reminder.
 * @param array  $vars   org, event, when, location, code, people (string[]),
 *                       manage_url, extra (the event's confirmation message),
 *                       optional more (string[]: paragraphs add-ons add, see
 *                       chkm_registration_message_vars), optional calendar
 *                       (.ics link, see includes/calendar.php).
 * @param bool   $short  True for a text message: fewer lines.
 * @return array{subject: string, body: string}
 */
function chkm_registration_message( $kind, array $vars, $short = false ) {
	$event = $vars['event'];
	switch ( $kind ) {
		case 'waitlisted':
			/* translators: %s: event name */
			$subject = sprintf( __( "You're on the waitlist for %s", 'checkmate-checkin' ), $event );
			$lead    = __( "The event is full, so you're on the waitlist. We'll let you know if a place opens up.", 'checkmate-checkin' );
			break;
		case 'promoted':
			/* translators: %s: event name */
			$subject = sprintf( __( "You're in: %s", 'checkmate-checkin' ), $event );
			$lead    = __( 'A place opened up and your registration is now confirmed.', 'checkmate-checkin' );
			break;
		case 'reminder':
			/* translators: %s: event name */
			$subject = sprintf( __( 'Reminder: %s', 'checkmate-checkin' ), $event );
			$lead    = __( "You're registered, and we look forward to seeing you. If your plans have changed, please cancel so someone else can have your place.", 'checkmate-checkin' );
			break;
		case 'cancelled':
			/* translators: %s: event name */
			$subject = sprintf( __( 'Registration cancelled: %s', 'checkmate-checkin' ), $event );
			$lead    = __( 'Your registration has been cancelled.', 'checkmate-checkin' );
			break;
		default:
			/* translators: %s: event name */
			$subject = sprintf( __( "You're registered for %s", 'checkmate-checkin' ), $event );
			$lead    = __( 'Your registration is confirmed.', 'checkmate-checkin' );
	}

	$lines = array();
	if ( $short ) {
		$lines[] = $vars['org'] . ': ' . $subject . '.';
		$lines[] = $lead;
		if ( 'cancelled' !== $kind ) {
			/* translators: %s: confirmation code */
			$lines[] = sprintf( __( 'Code: %s', 'checkmate-checkin' ), $vars['code'] );
		}
		if ( '' !== $vars['when'] ) {
			$lines[] = $vars['when'];
		}
		if ( 'cancelled' !== $kind && '' !== ( $vars['pay_url'] ?? '' ) ) {
			/* translators: %s: link */
			$lines[] = sprintf( __( 'Pay: %s', 'checkmate-checkin' ), $vars['pay_url'] );
		}
		if ( 'cancelled' !== $kind && '' !== $vars['manage_url'] ) {
			/* translators: %s: link */
			$lines[] = sprintf( __( 'View or cancel: %s', 'checkmate-checkin' ), $vars['manage_url'] );
		}
		return array(
			'subject' => $subject,
			'body'    => implode( "\n", $lines ),
		);
	}

	$lines[] = $lead;
	$lines[] = '';
	$lines[] = $event;
	foreach ( array( 'when', 'location' ) as $key ) {
		if ( '' !== $vars[ $key ] ) {
			$lines[] = $vars[ $key ];
		}
	}
	if ( $vars['people'] ) {
		$lines[] = '';
		$lines[] = __( 'People:', 'checkmate-checkin' );
		foreach ( $vars['people'] as $person ) {
			$lines[] = '- ' . $person;
		}
	}
	if ( 'cancelled' !== $kind ) {
		$lines[] = '';
		/* translators: %s: confirmation code */
		$lines[] = sprintf( __( 'Confirmation code: %s', 'checkmate-checkin' ), $vars['code'] );
		if ( '' !== $vars['extra'] ) {
			$lines[] = '';
			$lines[] = $vars['extra'];
		}
		foreach ( (array) ( $vars['more'] ?? array() ) as $more ) {
			if ( '' !== trim( (string) $more ) ) {
				$lines[] = '';
				$lines[] = (string) $more;
			}
		}
		if ( '' !== ( $vars['calendar'] ?? '' ) ) {
			$lines[] = '';
			/* translators: %s: link to a calendar file */
			$lines[] = sprintf( __( 'Add it to your calendar: %s', 'checkmate-checkin' ), $vars['calendar'] );
		}
		if ( '' !== $vars['manage_url'] ) {
			$lines[] = '';
			/* translators: %s: link */
			$lines[] = sprintf( __( 'See or cancel your registration: %s', 'checkmate-checkin' ), $vars['manage_url'] );
		}
	}
	$lines[] = '';
	$lines[] = $vars['org'];
	return array(
		'subject' => $subject,
		'body'    => implode( "\n", $lines ),
	);
}

/**
 * Tell a registration's contact about it: an app notification when they have
 * an account with notifications on, else by their chosen method (text or
 * email), falling back to email when a text can't be sent.
 *
 * @param object   $reg   Registration row.
 * @param object   $event Event row.
 * @param string   $kind  confirmed, waitlisted, promoted, cancelled or reminder.
 * @param int|null $start For a reminder: the session's start (Unix time), shown instead of the activity's schedule.
 * @return bool Whether a message was sent.
 */
function chkm_notify_registration( $reg, $event, $kind, $start = null ) {
	if ( function_exists( 'chkm_event_is_practice' ) && chkm_event_is_practice( $event ) ) {
		return false; // Practice sign-ups are never messaged.
	}
	$people = array();
	foreach ( chkm_get_registration_people( $reg->id ) as $person ) {
		$people[] = trim( $person->first_name . ' ' . $person->last_name );
	}
	$vars = array(
		'org'        => chkm_organization_name(),
		'event'      => $event->title,
		'when'       => null === $start ? chkm_event_when( $event ) : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $start, chkm_site_timezone() ),
		'location'   => (string) $event->location,
		'code'       => $reg->confirmation_code,
		'people'     => $people,
		'manage_url' => chkm_registration_manage_url( $event, $reg ),
		'extra'      => (string) $event->confirmation_message,
		'calendar'   => 'confirmed' === $kind || 'promoted' === $kind ? chkm_calendar_file_url( $event ) : '',
		'more'       => array(),
	);
	/**
	 * What a registration message says. Add-ons add paragraphs to 'more'
	 * (e.g. a payment link), shown after the confirmation note.
	 *
	 * @param array  $vars  See chkm_registration_message().
	 * @param object $event Event row.
	 * @param object $reg   Registration row.
	 * @param string $kind  confirmed, waitlisted, promoted, cancelled or reminder.
	 */
	$vars   = (array) apply_filters( 'chkm_registration_message_vars', $vars, $event, $reg, $kind );
	$long   = chkm_registration_message( $kind, $vars );
	$short  = chkm_registration_message( $kind, $vars, true );
	$result = chkm_send_message(
		array(
			'user_id' => (int) $reg->user_id,
			'email'   => (string) $reg->email,
			'phone'   => (string) $reg->phone,
			'prefers' => (string) $reg->contact_method,
		),
		array(
			'subject'      => $long['subject'],
			'body'         => $long['body'],
			'short'        => $short['body'],
			// The notification's title is the subject; its text skips the "Org: subject." line.
			'push'         => implode( "\n", array_slice( explode( "\n", $short['body'] ), 1 ) ),
			'url'          => $vars['manage_url'],
			'tag'          => 'chkm-reg-' . (int) $reg->id,
			'workspace_id' => (int) ( $reg->workspace_id ?? 0 ),
			'event_id'     => (int) $event->id,
			'org_id'       => chkm_mail_org_for_event( $event ),
		)
	);
	return chkm_message_sent( $result );
}
