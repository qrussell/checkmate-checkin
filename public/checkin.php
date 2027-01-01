<?php
/**
 * The check-in page an event's QR code opens, and its form handlers.
 *
 * Views of the page, chosen by query args on the event's secret URL:
 * - (none)              Signed-in households, the code box and the guest form.
 * - chkm_s=<marker>     After a code was typed: that household's members, that
 *                       registration's people, or the children a pickup code
 *                       checks out. The session's token is in a cookie
 *                       (CHKM_CHECKIN_SESSION_COOKIE), never in the address,
 *                       so it stays out of browser history, shared links and
 *                       server logs. The marker (chkm_checkin_session_marker)
 *                       only tells sessions apart, so no page cache mixes them
 *                       up; it opens nothing without the cookie. It lives 15 minutes and is used up by one
 *                       check-in or check-out, so the next person at a shared
 *                       tablet can't go back to it.
 * - chkm_r=<token>      The result: who was checked in or out, and the pickup
 *                       code to keep.
 * - chkm_view=roster    "Who's here", for coordinators: check anyone out.
 * - chkm_view=household "My household" (also the [checkmate_household] shortcode).
 *
 * Forms post to admin-post.php and come back to the event's secret URL. Form
 * errors use the same short-lived stash as the sign-up form.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Most guest check-ins one visitor can send in 10 minutes. */
define( 'CHKM_GUEST_CHECKIN_RATE_LIMIT', 30 );

// ---------------------------------------------------------------------------
// Short-lived state: code sessions and results
// ---------------------------------------------------------------------------

/**
 * Remember what a typed code opened, for CHKM_CHECKIN_SESSION_SECONDS.
 *
 * @param array $data event_id, kind (household, registration, pickup) and its id or code.
 * @return string Token for the URL.
 */
function chkm_checkin_session_start( array $data ) {
	$token = chkm_random_string( 24, CHKM_KEY_ALPHABET );
	set_transient( 'chkm_cs_' . $token, $data, CHKM_CHECKIN_SESSION_SECONDS );
	return $token;
}

/** Cookie that holds the check-in session's token. */
define( 'CHKM_CHECKIN_SESSION_COOKIE', 'chkm_cs' );

/**
 * Keep a session's token in a cookie, or forget it.
 *
 * @param string $token Token; empty to forget it.
 */
function chkm_checkin_session_cookie( $token ) {
	$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
	$_COOKIE[ CHKM_CHECKIN_SESSION_COOKIE ] = $token;
	if ( headers_sent() ) {
		return;
	}
	setcookie(
		CHKM_CHECKIN_SESSION_COOKIE,
		$token,
		array(
			'expires'  => '' !== $token ? time() + CHKM_CHECKIN_SESSION_SECONDS : time() - HOUR_IN_SECONDS,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);
}

/**
 * What the address shows for a session: tells sessions apart, opens nothing. Pure, for tests.
 *
 * @param string $token Token.
 * @return string
 */
function chkm_checkin_session_marker( $token ) {
	return substr( hash( 'sha256', 'chkm_s|' . $token ), 0, 10 );
}

/**
 * The token of this browser's check-in session.
 *
 * @return string
 */
function chkm_checkin_session_cookie_token() {
	return isset( $_COOKIE[ CHKM_CHECKIN_SESSION_COOKIE ] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_COOKIE[ CHKM_CHECKIN_SESSION_COOKIE ] ) ) : '';
}

/**
 * The session named by a token, if it belongs to this event.
 *
 * @param object $event Event row.
 * @param string $token Token.
 * @return array|null Session data, with token added.
 */
function chkm_checkin_session_get( $event, $token ) {
	$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
	if ( '' === $token ) {
		return null;
	}
	$data = get_transient( 'chkm_cs_' . $token );
	if ( ! is_array( $data ) || (int) ( $data['event_id'] ?? 0 ) !== (int) $event->id ) {
		return null;
	}
	$data['token'] = $token;
	return $data;
}

/**
 * Forget a session.
 *
 * @param string $token Token.
 */
function chkm_checkin_session_end( $token ) {
	$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
	if ( '' !== $token ) {
		delete_transient( 'chkm_cs_' . $token );
		if ( chkm_checkin_session_cookie_token() === $token ) {
			chkm_checkin_session_cookie( '' );
		}
	}
}

/**
 * Keep a check-in or check-out result for the page that shows it.
 *
 * @param array $data event_id, action, names, skipped, pickup_code, texted.
 * @return string Token for the URL.
 */
function chkm_checkin_result_put( array $data ) {
	$token = chkm_random_string( 24, CHKM_KEY_ALPHABET );
	set_transient( 'chkm_cr_' . $token, $data, 30 * MINUTE_IN_SECONDS );
	return $token;
}

/**
 * The result named in the URL, if it belongs to this event.
 *
 * @param object $event Event row.
 * @return array|null
 */
function chkm_checkin_result_get( $event ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads back our own result.
	$token = isset( $_GET['chkm_r'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['chkm_r'] ) ) : '';
	$data  = '' !== $token ? get_transient( 'chkm_cr_' . $token ) : false;
	return ( is_array( $data ) && (int) ( $data['event_id'] ?? 0 ) === (int) $event->id ) ? $data : null;
}

// ---------------------------------------------------------------------------
// Form handlers
// ---------------------------------------------------------------------------

/**
 * Change a kept check-in result.
 *
 * @param string $token Result token.
 * @param array  $data  The whole result.
 */
function chkm_checkin_result_update( $token, array $data ) {
	set_transient( 'chkm_cr_' . $token, $data, 30 * MINUTE_IN_SECONDS );
}

/**
 * A kept result named by a posted or linked token, for this event.
 *
 * @param object $event Event row.
 * @param string $token Token.
 * @return array|null
 */
function chkm_checkin_result_by_token( $event, $token ) {
	$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
	$data  = '' !== $token ? get_transient( 'chkm_cr_' . $token ) : false;
	return ( is_array( $data ) && (int) ( $data['event_id'] ?? 0 ) === (int) $event->id ) ? $data : null;
}

add_action( 'admin_post_chkm_pickup_resend', 'chkm_handle_pickup_resend' );
add_action( 'admin_post_nopriv_chkm_pickup_resend', 'chkm_handle_pickup_resend' );
/**
 * Form handler: a guest fixes the email their pickup code went to (or adds
 * one), and it is sent again. Only from the done screen, a few times.
 */
function chkm_handle_pickup_resend() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event() for signed-in people; the result token is the key.
	$post   = wp_unslash( $_POST );
	$event  = chkm_checkin_posted_event( $post );
	$token  = preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $post['chkm_r'] ?? '' ) );
	$result = chkm_checkin_result_by_token( $event, $token );
	if ( ! $result || empty( $result['guest'] ) || '' === (string) ( $result['pickup_code'] ?? '' ) ) {
		chkm_checkin_fail( $event, __( 'That screen has timed out. If you didn\'t keep your pickup code, ask a staff member.', 'checkmate-checkin' ) );
	}
	$args  = array( 'chkm_r' => $token );
	$email = sanitize_email( (string) ( $post['email'] ?? '' ) );
	if ( ! is_email( $email ) ) {
		chkm_checkin_redirect( $event, $args + array( 'chkm_mail' => 'bad' ) );
	}
	if ( (int) ( $result['resends'] ?? 0 ) >= 3 ) {
		chkm_checkin_redirect( $event, $args + array( 'chkm_mail' => 'limit' ) );
	}
	$sent              = chkm_send_message(
		array(
			'email'   => $email,
			'prefers' => 'email',
		),
		chkm_pickup_message( $event, (array) $result['names'], (string) $result['pickup_code'], (array) ( $result['rooms'] ?? array() ) )
	);
	$result['resends'] = (int) ( $result['resends'] ?? 0 ) + 1;
	$ok                = $sent['email'] || $sent['dry_run'];
	if ( $ok ) {
		$result['email']   = $email;
		$result['emailed'] = true;
	}
	chkm_checkin_result_update( $token, $result );
	chkm_checkin_redirect( $event, $args + array( 'chkm_mail' => $ok ? 'sent' : 'failed' ) );
}

add_action( 'admin_post_chkm_pickup_png', 'chkm_handle_pickup_png' );
add_action( 'admin_post_nopriv_chkm_pickup_png', 'chkm_handle_pickup_png' );
/** Download: the pickup code of a just-finished check-in as a QR code image. */
function chkm_handle_pickup_png() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a download named by the result's own secret token.
	$event = chkm_get_event( isset( $_GET['event_id'] ) ? absint( wp_unslash( $_GET['event_id'] ) ) : 0 );
	$token = isset( $_GET['chkm_r'] ) ? (string) wp_unslash( $_GET['chkm_r'] ) : '';
	// phpcs:enable
	$result = $event ? chkm_checkin_result_by_token( $event, $token ) : null;
	$code   = $result ? (string) ( $result['pickup_code'] ?? '' ) : '';
	$png    = '' !== $code ? chkm_qr_png( $code, 10, 4 ) : '';
	if ( '' === $png ) {
		wp_die( esc_html__( 'That check-in screen has timed out.', 'checkmate-checkin' ), 404 );
	}
	nocache_headers();
	header( 'Content-Type: image/png' );
	header( 'Content-Disposition: attachment; filename="pickup-code-' . preg_replace( '/[^A-Za-z0-9]/', '', $code ) . '.png"' );
	header( 'X-Robots-Tag: noindex' );
	echo $png; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- PNG bytes.
	exit;
}

/**
 * The address of an event's check-in screen: its secret page, or its screen
 * in the app when the person is using the app (or a station).
 *
 * @param object $event Event row.
 * @return string
 */
function chkm_checkin_page_url( $event ) {
	if ( ! empty( $GLOBALS['chkm_in_app'] ) && function_exists( 'chkm_app_url' ) ) {
		return chkm_app_url(
			array(
				's'     => 'checkin',
				'event' => (int) $event->id,
			)
		);
	}
	return chkm_event_url( $event );
}

/**
 * Whether this device is a self check-in kiosk, which never checks anyone out.
 *
 * @return bool
 */
function chkm_checkin_only_kiosk() {
	$station = function_exists( 'chkm_acting_station' ) ? chkm_acting_station() : null;
	return $station && 'self' === $station->mode;
}

/**
 * Back to the event's check-in page.
 *
 * @param object $event Event row.
 * @param array  $args  Query args.
 */
function chkm_checkin_redirect( $event, array $args = array() ) {
	if ( isset( $args['chkm_s'] ) ) {
		// The token goes in a cookie; the address only carries its marker.
		chkm_checkin_session_cookie( (string) $args['chkm_s'] );
		$args['chkm_s'] = chkm_checkin_session_marker( chkm_checkin_session_cookie_token() );
	}
	$url = chkm_checkin_page_url( $event );
	foreach ( $args as $key => $value ) {
		$url = add_query_arg( $key, $value, $url );
	}
	wp_safe_redirect( $url );
	exit;
}

/**
 * Back to the check-in page with a message, keeping what was typed.
 *
 * @param object $event   Event row.
 * @param string $message Error message.
 * @param array  $post    Submitted values to keep.
 * @param array  $args    Other query args (the session token, the view).
 */
function chkm_checkin_fail( $event, $message, array $post = array(), array $args = array() ) {
	unset( $post['pickup_code'], $post['code'] );
	chkm_checkin_redirect( $event, array_merge( $args, array( 'chkm_form' => chkm_stash_form( $post, array( 'form' => $message ) ) ) ) );
}

/**
 * The open event a check-in form was posted for. Checks the nonce for
 * signed-in people (guests have no session to forge).
 *
 * @param array $post Submitted values.
 * @return object Event row (ends the request if there is none).
 */
function chkm_checkin_posted_event( array $post ) {
	$event = chkm_get_event( absint( $post['event_id'] ?? 0 ) );
	if ( ! $event ) {
		wp_die( esc_html__( 'This event was not found.', 'checkmate-checkin' ), 404 );
	}
	if ( ! empty( $post['chkm_app'] ) ) {
		$GLOBALS['chkm_in_app'] = true;
	}
	chkm_practice_note_event( $event );
	if ( is_user_logged_in() ) {
		check_admin_referer( 'chkm_checkin_' . $event->id );
	}
	$access = chkm_event_access( $event );
	if ( 'denied' === $access ) {
		wp_die( esc_html__( 'This check-in is only for people invited to it.', 'checkmate-checkin' ), 403 );
	}
	if ( 'sign_in' === $access ) {
		chkm_checkin_fail( $event, __( 'Please sign in to check in.', 'checkmate-checkin' ) );
	}
	if ( ! chkm_checkin_is_open( $event ) ) {
		chkm_checkin_fail( $event, chkm_checkin_closed_reason( $event ) );
	}
	return $event;
}

/**
 * Send the pickup code, or say who was checked in.
 *
 * With a pickup code: an app notification to the family's accounts; when none
 * of their devices has notifications on, a text (when a phone is given and
 * texts are set up) and an email (so it can be found again).
 * Without one: a notification only, to the family's other accounts (a
 * co-parent sees that the children arrived); never an email.
 *
 * @param object $event    Event row.
 * @param array  $result   Output of chkm_check_in().
 * @param string $phone    Phone to text the pickup code to ('' for none).
 * @param string $email    Email to send the pickup code to ('' for none).
 * @param int[]  $user_ids The family's accounts.
 * @return array{texted: bool, emailed: bool, pushed: bool}
 */
function chkm_checkin_notify( $event, array $result, $phone, $email, array $user_ids ) {
	$none = array(
		'texted'  => false,
		'emailed' => false,
		'pushed'  => false,
	);
	if ( ! $result['checked_in'] ) {
		return $none;
	}
	$names = implode( ', ', $result['checked_in'] );
	if ( '' === $result['pickup_code'] ) {
		$others = array_diff( array_map( 'absint', $user_ids ), array( get_current_user_id() ) );
		if ( ! $others ) {
			return $none;
		}
		$sent = chkm_send_message(
			array( 'user_ids' => $others ),
			array(
				/* translators: %s: activity */
				'subject'      => sprintf( __( 'Checked in: %s', 'checkmate-checkin' ), $event->title ),
				/* translators: 1: names, 2: activity */
				'short'        => sprintf( __( '%1$s checked in to %2$s.', 'checkmate-checkin' ), $names, $event->title ),
				'url'          => chkm_app_url(),
				'tag'          => 'chkm-in-' . (int) $event->id,
				'workspace_id' => (int) $event->workspace_id,
				'event_id'     => (int) $event->id,
				'push_only'    => true,
			)
		);
		return array( 'pushed' => $sent['push'] > 0 ) + $none;
	}
	$sent = chkm_send_message(
		array(
			'user_ids' => $user_ids,
			'email'    => is_email( (string) $email ) ? (string) $email : '',
			'phone'    => (string) $phone,
			'prefers'  => '' !== (string) $phone ? 'phone' : 'email',
		),
		chkm_pickup_message( $event, $result['checked_in'], $result['pickup_code'], chkm_result_rooms( $result ) )
	);
	return array(
		'texted'  => $sent['text'],
		'emailed' => $sent['email'],
		'pushed'  => $sent['push'] > 0,
	);
}

/**
 * The message that carries a pickup code: email (with the code's QR code),
 * text and app notification.
 *
 * @param object                $event Event row.
 * @param string[]              $names Names checked in.
 * @param string                $code  Pickup code.
 * @param array<string, string> $rooms Name => room.
 * @return array Message for chkm_send_message().
 */
function chkm_pickup_message( $event, array $names, $code, array $rooms ) {
	$lines = array();
	foreach ( $names as $name ) {
		$lines[] = '- ' . $name . ( isset( $rooms[ $name ] ) ? ' → ' . $rooms[ $name ] : '' );
	}
	/* translators: 1: event, 2: list of names and rooms, 3: pickup code */
	$body = sprintf( __( "Checked in to %1\$s:\n\n%2\$s\n\nYour pickup code is:\n\n%3\$s\n\nShow it, or type it at the check-in station, when you pick up. Keep this email until then.", 'checkmate-checkin' ), $event->title, implode( "\n", $lines ), $code );
	// The QR code goes under the code: staff can scan it at pick-up.
	$with = preg_replace( '/(\n\n' . preg_quote( $code, '/' ) . ')(\n\n|$)/', '$1' . "\n\n" . CHKM_MAIL_QR . '$2', $body, 1, $count );
	$body = $count ? $with : $body . "\n\n" . CHKM_MAIL_QR;
	return array(
		/* translators: 1: pickup code, 2: event */
		'subject'      => sprintf( __( 'Pickup code %1$s: %2$s', 'checkmate-checkin' ), $code, $event->title ),
		'body'         => $body,
		/* translators: 1: event, 2: names, 3: pickup code */
		'short'        => sprintf( __( '%1$s: %2$s checked in. Pickup code: %3$s. Show it when you pick up.', 'checkmate-checkin' ), $event->title, implode( ', ', $names ), $code ),
		'url'          => chkm_app_url(),
		'tag'          => 'chkm-pickup-' . (int) $event->id,
		'workspace_id' => (int) $event->workspace_id,
		'event_id'     => (int) $event->id,
		'org_id'       => chkm_mail_org_for_event( $event ),
		'email_too'    => true,
		'qr'           => $code,
	);
}

/**
 * Show an email address partly hidden: j…@gmail.com.
 *
 * @param string $email Address.
 * @return string
 */
function chkm_mask_email( $email ) {
	$email = (string) $email;
	$at    = strrpos( $email, '@' );
	if ( false === $at || $at < 1 ) {
		return $email;
	}
	return mb_substr( $email, 0, 1 ) . '…' . substr( $email, $at );
}

/**
 * Finish a check-in: keep the result and show it.
 *
 * @param object $event    Event row.
 * @param array  $result   Output of chkm_check_in().
 * @param string $phone    Phone to text the pickup code to ('' for none).
 * @param string $email    Email to send the pickup code to ('' for none).
 * @param int[]  $user_ids The family's accounts, for app notifications.
 */
function chkm_checkin_done( $event, array $result, $phone = '', $email = '', array $user_ids = array() ) {
	$sent    = chkm_checkin_notify( $event, $result, $phone, $email, $user_ids );
	$texted  = $sent['texted'];
	$emailed = $sent['emailed'];
	$token   = chkm_checkin_result_put(
		array(
			'event_id'    => (int) $event->id,
			'action'      => 'check_in',
			'names'       => $result['checked_in'],
			'skipped'     => $result['skipped'],
			'pickup_code' => $result['pickup_code'],
			'texted'      => $texted,
			'emailed'     => $emailed,
			'pushed'      => $sent['pushed'],
			'ids'         => $result['ids'] ?? array(),
			'no_room'     => $result['no_room'] ?? array(),
			// A guest's email can't be checked: show where it went, so a typo can be fixed.
			'email'       => $user_ids ? '' : ( is_email( (string) $email ) ? (string) $email : '' ),
			'guest'       => ! $user_ids,
			'rooms'       => chkm_result_rooms( $result ),
			'resends'     => 0,
		)
	);
	chkm_checkin_redirect( $event, array( 'chkm_r' => $token ) );
}

/**
 * Stop with a message when a check-in was refused because another family
 * holds one of its card numbers.
 *
 * @param object $event  Event row.
 * @param array  $result Output of chkm_check_in().
 * @param array  $post   Submitted values, to show again.
 * @param array  $args   Query args to return to.
 */
function chkm_checkin_fail_if_card_taken( $event, array $result, array $post, array $args = array() ) {
	if ( ! empty( $result['card_taken'] ) ) {
		chkm_checkin_fail( $event, chkm_card_taken_message( $result['card_taken'] ), $post, $args );
	}
}

/**
 * Typed card numbers from a check-in form, keyed by person id.
 *
 * @param array $post Submitted values.
 * @return array
 */
function chkm_posted_cards( array $post ) {
	return isset( $post['cards'] ) && is_array( $post['cards'] ) ? $post['cards'] : array();
}

/**
 * Finish a check-out: keep the result and show it.
 *
 * @param object   $event Event row.
 * @param string[] $names Names checked out.
 * @param array    $args  Extra query args (the staff view).
 */
function chkm_checkout_done( $event, array $names, array $args = array() ) {
	$token = chkm_checkin_result_put(
		array(
			'event_id'    => (int) $event->id,
			'action'      => 'check_out',
			'names'       => $names,
			'skipped'     => array(),
			'pickup_code' => '',
			'texted'      => false,
		)
	);
	chkm_checkin_redirect( $event, array_merge( $args, array( 'chkm_r' => $token ) ) );
}

/**
 * Check out chosen people, applying the secure check-out rules.
 *
 * @param object   $event    Event row.
 * @param object[] $chosen   Open check-in rows the person chose.
 * @param array    $post     Submitted values: pickup_code, signature.
 * @param array    $ctx      method, user_id, trusted (signed-in household adult or staff).
 * @param array    $args     Query args to return to on an error (the session).
 */
function chkm_checkout_chosen( $event, array $chosen, array $post, array $ctx, array $args ) {
	if ( ! $chosen ) {
		chkm_checkin_fail( $event, __( 'Choose who is checking out.', 'checkmate-checkin' ), $post, $args );
	}
	$typed     = (string) ( $post['pickup_code'] ?? '' );
	$signature = mb_substr( trim( sanitize_text_field( (string) ( $post['signature'] ?? '' ) ) ), 0, 191 );
	$secured   = false;
	$limits    = chkm_event_room_limits( $event );
	foreach ( $chosen as $checkin ) {
		// Staff kept to some rooms check out only those rooms' children, by scan as on Who's here; their own family is not limited.
		if ( ! chkm_room_limit_allows( $limits, (int) $checkin->room_id, ! $limits || chkm_user_can_pick_up( get_current_user_id(), (int) $checkin->household_id ) ) ) {
			chkm_checkin_fail( $event, __( 'This child is in a room you are not working in. Ask staff of that room or a coordinator.', 'checkmate-checkin' ), $post, $args );
		}
	}
	foreach ( $chosen as $checkin ) {
		$decision = chkm_checkout_decision( (string) $checkin->pickup_code, $typed, ! empty( $ctx['trusted'] ) );
		if ( 'need_code' === $decision ) {
			chkm_checkin_fail( $event, __( 'Enter the pickup code you were given at check-in.', 'checkmate-checkin' ), $post, $args );
		}
		if ( 'bad_code' === $decision ) {
			chkm_count_code_failure( $event );
			chkm_checkin_fail( $event, __( "That pickup code doesn't match. Check it and try again, or ask a staff member.", 'checkmate-checkin' ), $post, $args );
		}
		$secured = $secured || '' !== (string) $checkin->pickup_code;
	}
	if ( $secured && '' === $signature ) {
		chkm_checkin_fail( $event, __( 'Enter the name of the person picking up.', 'checkmate-checkin' ), $post, $args );
	}
	$verify = null;
	if ( $secured && empty( $ctx['signed_in'] ) ) {
		// The code is right; it works only for a verified name.
		list( $signature, $verify, $other ) = chkm_checkout_verified_name( $event, $chosen, $signature, $post, $args );
		if ( $other ) {
			$signature = chkm_other_parent_signature( $signature, wp_get_current_user()->display_name );
		}
	}
	if ( $verify ) {
		chkm_set_pickup_verified( $verify, (int) $event->workspace_id, true );
	}
	if ( chkm_checkout_needs_staff( $event ) ) {
		// Every rule passed: staff hand the children over and complete it.
		$pass  = chkm_pickup_pass_create( $event, $chosen, $signature, (int) ( $ctx['user_id'] ?? 0 ) );
		$token = chkm_checkin_result_put(
			array(
				'event_id'    => (int) $event->id,
				'action'      => 'pickup_pass',
				'names'       => wp_list_pluck( $chosen, 'member_name' ),
				'skipped'     => array(),
				'pickup_code' => '',
				'texted'      => false,
				'pass'        => $pass,
				'pass_name'   => $signature,
			)
		);
		if ( ! empty( $args['chkm_s'] ) ) {
			chkm_checkin_session_end( (string) $args['chkm_s'] );
		}
		chkm_checkin_redirect( $event, array( 'chkm_r' => $token ) );
	}
	return chkm_check_out(
		$event,
		$chosen,
		array(
			'method'    => $ctx['method'],
			'user_id'   => $ctx['user_id'] ?? 0,
			'signature' => $signature,
		)
	);
}

/**
 * The verified name a child with a pickup code goes home under, by code or by
 * photo ID, or stop with an error: see includes/pickup-people.php.
 *
 * @param object   $event     Event row.
 * @param object[] $chosen    Open check-ins, all of one family.
 * @param string   $signature Name typed or picked.
 * @param array    $post      Posted fields.
 * @param array    $args      Where to go back to on an error.
 * @return array{0: string, 1: object|null, 2: bool} Their name; their pickup
 *         list row when a coordinator verifies them with this check-out; and
 *         whether a coordinator checked them as a guest's other parent.
 */
function chkm_checkout_verified_name( $event, array $chosen, $signature, array $post, array $args ) {
	$staff  = chkm_is_attendant( $event );
	$shares = chkm_get_active_pickup_shares( (int) $event->id );
	$name   = $signature;
	$verify = null;
	$other  = false;
	foreach ( $chosen as $checkin ) {
		if ( '' === (string) $checkin->pickup_code ) {
			continue;
		}
		$people = chkm_checkin_pickup_people( $checkin, $shares );
		$match  = chkm_blocked_name_match( $signature, wp_list_pluck( $people['blocked'], 'name' ) );
		$person = '' === $match ? chkm_match_pickup_person( $signature, array_merge( $people['parents'], $people['pickup'] ) ) : null;
		if ( $person ) {
			$name = (string) $person->name;
			continue;
		}
		if ( ! $staff ) {
			// Never say who may: whoever holds the code would only have to read it.
			chkm_count_code_failure( $event );
			chkm_checkin_fail( $event, __( "This code doesn't work with that name. It works only for the children's parent, or for someone a parent shared a code with. Ask the parent to share a code with you, or see a staff member.", 'checkmate-checkin' ), $post, $args );
		}
		if ( '' !== $match ) {
			/* translators: %s: name */
			chkm_checkin_fail( $event, sprintf( __( '%s is on the list of people not allowed to pick up this child. Do not release the child; ask a coordinator.', 'checkmate-checkin' ), $match ), $post, $args );
		}
		if ( ! empty( $post['other_parent_ok'] ) && count( chkm_name_words( $signature ) ) > 1 && chkm_may_release_to_other_parent( $checkin ) ) {
			$other = true;
			continue;
		}
		$listed = chkm_match_pickup_person( $signature, $people['ask'] );
		// On the pickup list: a coordinator checks their ID, for this once (no code) or from now on.
		$checked = ! empty( $post['verify_pickup'] ) || ( ! empty( $post['override'] ) && '' === trim( (string) ( $post['pickup_code'] ?? '' ) ) );
		if ( ! $listed || ! $checked || ! chkm_may_verify_pickup( (int) $event->workspace_id ) ) {
			chkm_checkin_fail( $event, chkm_unverified_pickup_message( $signature, $listed, (int) $event->workspace_id, ! (int) $checkin->household_id ), $post, $args );
		}
		$name   = (string) $listed->name;
		$verify = empty( $post['verify_pickup'] ) ? null : $listed;
	}
	return array( $name, $verify, $other );
}

/**
 * What a check-out to a guest's other parent is recorded under.
 *
 * @param string $name  Their name.
 * @param string $staff The coordinator who checked their ID.
 * @return string
 */
function chkm_other_parent_signature( $name, $staff ) {
	/* translators: 1: person picking up, 2: coordinator */
	return mb_substr( sprintf( __( '%1$s (other parent or guardian, photo ID checked by %2$s)', 'checkmate-checkin' ), mb_substr( $name, 0, 100 ), $staff ), 0, 191 );
}

/**
 * At an activity where an attendant checks everyone in, stop a family checking
 * in or out on their own device.
 *
 * @param object $event Event row.
 */
function chkm_checkin_fail_unless_self_allowed( $event ) {
	if ( ! chkm_self_checkin_allowed( $event ) ) {
		chkm_checkin_fail( $event, __( 'Here an attendant checks everyone in and out. Show your pass to the attendant.', 'checkmate-checkin' ) );
	}
}

/**
 * Whether the person may open a weekly activity for today only: it is open,
 * takes check-ins, and doesn't meet today; they create and edit activities.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_may_open_today( $event ) {
	return $event && ! empty( $event->repeat_weekly ) && 'open' === $event->status
		&& ( ! isset( $event->checkin_enabled ) || ! empty( $event->checkin_enabled ) )
		&& ! chkm_acting_station()
		&& chkm_can_in_event( 'manage_activities', $event );
}

/**
 * Staff button to open a weekly activity today (closed page), or a note with
 * Undo once it was opened today.
 *
 * @param object $event  Event row.
 * @param bool   $closed Check-in is closed now.
 */
function chkm_render_open_today_form( $event, $closed ) {
	if ( ! chkm_may_open_today( $event ) ) {
		return;
	}
	$opened = chkm_event_opened_today( $event );
	if ( ! $closed && ! $opened ) {
		return;
	}
	if ( $closed && ! chkm_event_meets_today_by_schedule( $event ) ) {
		$label = __( 'Open check-in today', 'checkmate-checkin' );
		$note  = __( 'Staff only: open it until midnight, for a test or an extra session. Its weekly day stays the same.', 'checkmate-checkin' );
		$op    = 'open';
	} elseif ( $opened && ! $closed ) {
		$label = __( 'Close it again', 'checkmate-checkin' );
		$note  = __( 'Opened for today only by staff. It closes at midnight.', 'checkmate-checkin' );
		$op    = 'close';
	} else {
		return;
	}
	?>
	<form class="chkm-open-today" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="chkm_open_today">
		<input type="hidden" name="event_id" value="<?php echo (int) $event->id; ?>">
		<input type="hidden" name="op" value="<?php echo esc_attr( $op ); ?>">
		<input type="hidden" name="back" value="<?php echo esc_url( chkm_checkin_page_url( $event ) ); ?>">
		<?php wp_nonce_field( 'chkm_open_today_' . (int) $event->id ); ?>
		<p class="chkm-note"><?php echo esc_html( $note ); ?></p>
		<button type="submit" class="chkm-button <?php echo 'open' === $op ? '' : 'chkm-button-secondary'; ?>"><?php echo esc_html( $label ); ?></button>
	</form>
	<?php
}

add_action( 'admin_post_chkm_open_today', 'chkm_handle_open_today' );
/** Form handler: staff open a weekly activity for today, or close it again. */
function chkm_handle_open_today() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked just below, per event.
	$event = chkm_get_event( absint( $_POST['event_id'] ?? 0 ) );
	if ( ! $event ) {
		wp_die( esc_html__( 'That activity no longer exists.', 'checkmate-checkin' ), 404 );
	}
	check_admin_referer( 'chkm_open_today_' . (int) $event->id );
	if ( ! chkm_may_open_today( $event ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'checkmate-checkin' ), 403 );
	}
	$open = 'open' === sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
	chkm_set_event_opened_today( $event, $open );
	chkm_log( $open ? 'activity_opened_today' : 'activity_open_today_undone', (int) $event->workspace_id, 'event', (int) $event->id, array( 'title' => $event->title ) );
	$back = esc_url_raw( wp_unslash( $_POST['back'] ?? '' ) );
	wp_safe_redirect( wp_validate_redirect( $back, chkm_event_url( $event ) ) );
	exit;
}

add_action( 'admin_post_chkm_checkin_code', 'chkm_handle_checkin_code' );
add_action( 'admin_post_nopriv_chkm_checkin_code', 'chkm_handle_checkin_code' );
/** Form handler: a household, confirmation or pickup code was typed. */
function chkm_handle_checkin_code() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event() for signed-in people.
	$post  = wp_unslash( $_POST );
	$event = chkm_checkin_posted_event( $post );
	chkm_checkin_fail_unless_self_allowed( $event );
	if ( chkm_code_failures_exceeded( $event ) ) {
		chkm_checkin_fail( $event, __( 'Too many codes that didn\'t match. Please wait a few minutes, or ask a staff member.', 'checkmate-checkin' ) );
	}
	$code    = (string) ( $post['code'] ?? '' );
	if ( '' !== chkm_pickup_pass_parse( $code ) ) {
		// A family's pickup pass: only staff complete it.
		if ( ! chkm_is_attendant( $event ) ) {
			chkm_checkin_fail( $event, __( 'This is a pickup pass. Show it to a staff member, who scans it as they hand your children over.', 'checkmate-checkin' ) );
		}
		$names = chkm_pickup_pass_complete( $event, $code );
		if ( null === $names ) {
			chkm_checkin_fail( $event, __( 'That pickup pass has already been used or has run out. Ask the family to choose the children again.', 'checkmate-checkin' ) );
		}
		chkm_checkout_done( $event, $names, array( 'chkm_view' => 'checkout' ) );
	}
	$kind    = chkm_code_kind( $code );
	$session = null;
	if ( 0 === stripos( trim( $code ), 'DOOR-' ) ) {
		// A family's one-time door code: only staff at the door use it.
		if ( chkm_is_attendant( $event ) && null !== chkm_door_token_ids( $code, $event ) ) {
			$session = array(
				'kind'      => 'door',
				'door_code' => strtoupper( trim( $code ) ),
			);
			// Once its children are all in, the code is spent.
			$session = chkm_checkin_session_scope( $event, $session ) ? $session : null;
		}
		$kind = 'door';
	}
	if ( 'pickup' === $kind || 'account_code' === $kind ) {
		foreach ( chkm_get_open_checkins( $event->id ) as $row ) {
			if ( '' === (string) $row->pickup_code ) {
				continue;
			}
			if ( chkm_pickup_code_matches( $code, (string) $row->pickup_code ) ) {
				$session = array(
					'kind'        => 'pickup',
					'pickup_code' => chkm_normalize_pickup_code( $code ),
				);
				break;
			}
		}
		$share = $session ? null : chkm_find_pickup_share( $event, $code );
		if ( $share ) {
			// A code a parent shared with someone by name.
			$session = array(
				'kind'        => 'pickup',
				'pickup_code' => (string) $share->pickup_code,
				'share_code'  => (string) $share->code,
			);
		}
	}
	if ( ! $session && 'account_code' === $kind ) {
		$household = chkm_get_household_by_code( $code );
		if ( $household && ! chkm_practice_household_ok( $household, $event ) ) {
			if ( chkm_event_is_practice( $event ) ) {
				chkm_checkin_fail( $event, __( 'That is a real family\'s code. In practice, use the sample families\' codes from the practice guide.', 'checkmate-checkin' ) );
			}
			$household = null; // A sample family's code does nothing outside practice.
		}
		if ( $household && hash_equals( (string) $household->household_code, chkm_normalize_household_code( $code ) ) ) {
			$session = array(
				'kind'         => 'household',
				'household_id' => (int) $household->id,
			);
		} else {
			$reg = chkm_get_registration_by_code( $event->id, $code );
			if ( $reg ) {
				$session = array(
					'kind'            => 'registration',
					'registration_id' => (int) $reg->id,
				);
			}
		}
	}
	if ( $session && 'pickup' === $session['kind'] && chkm_checkin_only_kiosk() ) {
		chkm_checkin_fail( $event, __( 'This kiosk only checks people in. Please ask a staff member to check out.', 'checkmate-checkin' ) );
	}
	if ( ! $session ) {
		chkm_count_code_failure( $event );
		chkm_checkin_fail( $event, __( "We couldn't find that code for this event. Check it and try again.", 'checkmate-checkin' ) );
	}
	if ( 'household' === $session['kind'] ) {
		// This phone knows its family's code: from now on its typos count on
		// their own, not with the whole building's Wi-Fi.
		chkm_remember_device( 'h', (int) $session['household_id'] );
	}
	$session['event_id'] = (int) $event->id;
	chkm_checkin_redirect( $event, array( 'chkm_s' => chkm_checkin_session_start( $session ) ) );
}

/**
 * What a code session can act on: people to check in and open check-ins to
 * check out.
 *
 * @param object $event   Event row.
 * @param array  $session Session data.
 * @return array{title: string, people: array, open: array<int, object>, share?: object|null}|null
 *         people: id => [first_name, last_name, member_type, member_id, household_id,
 *         registration_person_id]; open: id => check-in row; share: the shared
 *         code of a pickup, when it is one. Null if it no longer applies.
 */
function chkm_checkin_session_scope( $event, array $session ) {
	$open = chkm_get_open_checkins( $event->id );
	if ( 'household' === $session['kind'] ) {
		$household = chkm_get_household( $session['household_id'] ?? 0 );
		if ( ! $household ) {
			return null;
		}
		$by_member = chkm_open_checkins_by_member( $open );
		$people    = array();
		$here      = array();
		foreach ( chkm_get_household_members( $household->id, true ) as $member ) {
			$people[ (int) $member->id ] = array(
				'first_name'   => $member->first_name,
				'last_name'    => $member->last_name,
				'member_type'  => $member->member_type,
				'member_id'    => (int) $member->id,
				'household_id' => (int) $household->id,
			);
			if ( isset( $by_member[ (int) $member->id ] ) ) {
				$here[ (int) $member->id ] = $by_member[ (int) $member->id ];
			}
		}
		return array(
			'title'  => '' !== $household->household_name ? $household->household_name : __( 'Your household', 'checkmate-checkin' ),
			'people' => $people,
			'open'   => $here,
		);
	}
	if ( 'registration' === $session['kind'] ) {
		$reg = chkm_get_registration( $session['registration_id'] ?? 0 );
		if ( ! $reg || 'confirmed' !== $reg->status || (int) $reg->event_id !== (int) $event->id ) {
			return null;
		}
		$by_rp  = chkm_open_checkins_by_registration_person( $open );
		$people = array();
		$here   = array();
		foreach ( chkm_get_registration_people( $reg->id ) as $person ) {
			$people[ (int) $person->id ] = array(
				'first_name'             => $person->first_name,
				'last_name'              => $person->last_name,
				'member_type'            => $person->member_type,
				'member_id'              => (int) $person->member_id,
				'household_id'           => (int) $reg->household_id,
				'registration_person_id' => (int) $person->id,
			);
			if ( isset( $by_rp[ (int) $person->id ] ) ) {
				$here[ (int) $person->id ] = $by_rp[ (int) $person->id ];
			}
		}
		return array(
			/* translators: %s: name of the person who registered */
			'title'  => sprintf( __( 'Registration for %s', 'checkmate-checkin' ), $reg->contact_name ),
			'people' => $people,
			'open'   => $here,
		);
	}
	if ( 'door' === $session['kind'] ) {
		$ids  = chkm_door_token_ids( (string) ( $session['door_code'] ?? '' ), $event );
		$here = array();
		foreach ( $open as $row ) {
			if ( $ids && in_array( (int) $row->id, $ids, true ) && 'waiting' === (string) $row->door_status ) {
				$here[ (int) $row->id ] = $row;
			}
		}
		if ( ! $here ) {
			// Everyone it stood for is in (or gone): the code is used up.
			chkm_door_token_spend( (string) ( $session['door_code'] ?? '' ) );
			return null;
		}
		return array(
			'title'  => __( 'At the door', 'checkmate-checkin' ),
			'people' => array(),
			'open'   => $here,
		);
	}
	if ( 'pickup' === $session['kind'] ) {
		$here  = array();
		$share = null;
		if ( ! empty( $session['share_code'] ) ) {
			$share = chkm_find_pickup_share( $event, $session['share_code'], $open );
			if ( ! $share ) {
				return null; // The parent stopped sharing it since.
			}
		}
		foreach ( $open as $row ) {
			if ( chkm_pickup_code_matches( (string) $session['pickup_code'], (string) $row->pickup_code ) && ( ! $share || chkm_pickup_share_covers( $share, $row ) ) ) {
				$here[ (int) $row->id ] = $row;
			}
		}
		return $here ? array(
			'title'  => __( 'Pick up', 'checkmate-checkin' ),
			'people' => array(),
			'open'   => $here,
			'share'  => $share,
		) : null;
	}
	return null;
}

add_action( 'admin_post_chkm_checkin_session', 'chkm_handle_checkin_session' );
add_action( 'admin_post_nopriv_chkm_checkin_session', 'chkm_handle_checkin_session' );
/** Form handler: check in or out the people chosen after typing a code. */
function chkm_handle_checkin_session() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event() for signed-in people.
	$post  = wp_unslash( $_POST );
	$event = chkm_checkin_posted_event( $post );
	chkm_checkin_fail_unless_self_allowed( $event );
	$session = chkm_checkin_session_get( $event, (string) ( $post['session'] ?? '' ) );
	$scope   = $session ? chkm_checkin_session_scope( $event, $session ) : null;
	if ( ! $scope ) {
		chkm_checkin_fail( $event, __( 'That code has timed out. Please type it again.', 'checkmate-checkin' ) );
	}
	if ( 'door' === $session['kind'] ) {
		// A door code only lets children into class.
		chkm_checkin_fail( $event, __( 'That code has timed out. Please type it again.', 'checkmate-checkin' ) );
	}
	$args = array( 'chkm_s' => $session['token'] );
	if ( '' === trim( (string) ( $post['signature'] ?? '' ) ) && isset( $post['signature_pick'] ) && is_scalar( $post['signature_pick'] ) && 'other' !== $post['signature_pick'] ) {
		// Staff tapped a parent or pickup person instead of typing a name.
		$post['signature'] = (string) $post['signature_pick'];
	}
	if ( ! empty( $scope['share'] ) ) {
		// A shared code is one person's.
		$post['signature'] = (string) $scope['share']->name;
	}
	$chosen  = isset( $post['ids'] ) && is_array( $post['ids'] ) ? array_map( 'absint', $post['ids'] ) : array();
	$do      = 'check_out' === ( $post['do'] ?? '' ) || 'pickup' === $session['kind'] ? 'check_out' : 'check_in';
	$method  = array(
		'household'    => 'household_code',
		'registration' => 'registration',
		'pickup'       => 'pickup_code',
	)[ $session['kind'] ];
	$user_id = get_current_user_id();
	if ( 'check_out' === $do && chkm_checkin_only_kiosk() ) {
		chkm_checkin_fail( $event, __( 'This kiosk only checks people in. Please ask a staff member to check out.', 'checkmate-checkin' ), array(), $args );
	}

	if ( 'check_in' === $do ) {
		$people = array();
		foreach ( $chosen as $id ) {
			if ( isset( $scope['people'][ $id ] ) && ! isset( $scope['open'][ $id ] ) ) {
				$people[ $id ] = $scope['people'][ $id ];
			}
		}
		if ( ! $people ) {
			chkm_checkin_fail( $event, __( 'Choose who is checking in.', 'checkmate-checkin' ), $post, $args );
		}
		list( $people, $card_error ) = chkm_attach_card_numbers( $event, $people, chkm_posted_cards( $post ) );
		if ( '' !== $card_error ) {
			chkm_checkin_fail( $event, $card_error, $post, $args );
		}
		$people    = array_values( chkm_attach_room_choices( $people, $post ) );
		$signature = mb_substr( trim( sanitize_text_field( (string) ( $post['signature'] ?? '' ) ) ), 0, 191 );
		if ( '' === $signature && chkm_batch_needs_pickup_code( $event, $people ) ) {
			chkm_checkin_fail( $event, __( 'Enter your name: you are checking children in.', 'checkmate-checkin' ), $post, $args );
		}
		$screen    = chkm_checkin_screening( $event, $post, $args );
		$people    = chkm_checkin_slip( $event, $post, $people, $args );
		$household = ! empty( $people[0]['household_id'] ) ? chkm_get_household( $people[0]['household_id'] ) : null;
		$result    = chkm_check_in(
			$event,
			$people,
			array(
				'method'       => $method,
				'user_id'      => $user_id,
				'household_id' => $household ? (int) $household->id : null,
				'signature'    => $signature,
			) + $screen + chkm_checkin_parent_location( $event, $post )
		);
		chkm_checkin_fail_if_card_taken( $event, $result, $post, $args );
		chkm_checkin_session_end( $session['token'] );
		chkm_checkin_done( $event, $result, $household && 'phone' === $household->contact_method ? (string) $household->phone : '', $household ? (string) $household->email : '', $household ? chkm_household_user_ids( (int) $household->id ) : array() );
	}

	$rows = array();
	foreach ( $chosen as $id ) {
		if ( isset( $scope['open'][ $id ] ) ) {
			$rows[] = $scope['open'][ $id ];
		}
	}
	if ( chkm_code_failures_exceeded( $event ) ) {
		chkm_checkin_fail( $event, __( 'Too many codes that didn\'t match. Please wait a few minutes, or ask a staff member.', 'checkmate-checkin' ), array(), $args );
	}
	$household_id = $rows ? (int) $rows[0]->household_id : 0;
	$signed_in    = empty( $scope['share'] ) && ! chkm_is_attendant( $event ) && chkm_user_pickup_verified( $user_id, $household_id, (int) $event->workspace_id );
	if ( $signed_in ) {
		// Recorded under the account that is signed in, whatever was typed.
		$post['signature'] = wp_get_current_user()->display_name;
	}
	$names = chkm_checkout_chosen(
		$event,
		$rows,
		$post,
		array(
			'method'    => $method,
			'user_id'   => $user_id,
			// The pickup code was typed already; a signed-in parent needs none.
			'trusted'   => 'pickup' === $session['kind'] || chkm_user_pickup_verified( $user_id, $household_id, (int) $event->workspace_id ),
			'signed_in' => $signed_in,
		),
		$args
	);
	chkm_checkin_session_end( $session['token'] );
	chkm_checkout_done( $event, $names );
}

add_action( 'admin_post_chkm_checkin_account', 'chkm_handle_checkin_account' );
/** Form handler: a signed-in person checks their household (or one they may pick up for) in or out. */
function chkm_handle_checkin_account() {
	$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event().
	$event = chkm_checkin_posted_event( $post );
	chkm_checkin_fail_unless_self_allowed( $event );
	$user   = wp_get_current_user();
	$chosen = isset( $post['ids'] ) && is_array( $post['ids'] ) ? array_map( 'absint', $post['ids'] ) : array();
	$do     = 'check_out' === ( $post['do'] ?? '' ) ? 'check_out' : 'check_in';

	$members = array();
	foreach ( chkm_get_households_for_user( $user->ID ) as $household ) {
		foreach ( chkm_get_household_members( $household->id, true ) as $member ) {
			$members[ (int) $member->id ] = array(
				'first_name'   => $member->first_name,
				'last_name'    => $member->last_name,
				'member_type'  => $member->member_type,
				'member_id'    => (int) $member->id,
				'household_id' => (int) $household->id,
				'phone'        => 'phone' === $household->contact_method ? (string) $household->phone : '',
			);
		}
	}
	$by_member = chkm_open_checkins_by_member( chkm_get_open_checkins( $event->id ) );

	if ( 'check_in' === $do ) {
		$people = array();
		foreach ( $chosen as $id ) {
			if ( isset( $members[ $id ] ) && ! isset( $by_member[ $id ] ) ) {
				$people[ $id ] = $members[ $id ];
			}
		}
		if ( ! $people ) {
			chkm_checkin_fail( $event, __( 'Choose who is checking in.', 'checkmate-checkin' ), $post );
		}
		list( $people, $card_error ) = chkm_attach_card_numbers( $event, $people, chkm_posted_cards( $post ) );
		if ( '' !== $card_error ) {
			chkm_checkin_fail( $event, $card_error, $post );
		}
		$people = array_values( chkm_attach_room_choices( $people, $post ) );
		$screen = chkm_checkin_screening( $event, $post );
		$people = chkm_checkin_slip( $event, $post, $people );
		$result = chkm_check_in(
			$event,
			$people,
			array(
				'method'       => 'account',
				'user_id'      => $user->ID,
				'household_id' => $people[0]['household_id'],
				'signature'    => $user->display_name,
			) + $screen + chkm_checkin_parent_location( $event, $post )
		);
		chkm_checkin_fail_if_card_taken( $event, $result, $post );
		chkm_checkin_done( $event, $result, $people[0]['phone'], $user->user_email, array_merge( array( (int) $user->ID ), chkm_household_user_ids( (int) $people[0]['household_id'] ) ) );
	}

	$rows = array();
	foreach ( $chosen as $id ) {
		if ( isset( $members[ $id ], $by_member[ $id ] ) ) {
			$rows[] = $by_member[ $id ];
		}
	}
	foreach ( $rows as $row ) {
		if ( '' !== (string) $row->pickup_code && ! chkm_user_pickup_verified( $user->ID, (int) $row->household_id, (int) $event->workspace_id ) ) {
			chkm_checkin_fail( $event, __( 'You are on the family\'s pickup list, but a coordinator has not verified you yet. Ask a parent to share a pickup code with you and type it under "Have a code?", or see a coordinator.', 'checkmate-checkin' ), $post );
		}
	}
	$post['signature'] = $user->display_name;
	$names             = chkm_checkout_chosen(
		$event,
		$rows,
		$post,
		array(
			'method'    => 'account',
			'user_id'   => $user->ID,
			'trusted'   => true, // A parent, or verified for pickup: checked above.
			'signed_in' => true,
		),
		array()
	);
	chkm_checkout_done( $event, $names );
}

add_action( 'admin_post_chkm_checkin_first', 'chkm_handle_checkin_first' );
/**
 * Form handler: the first check-in of a signed-in person whose household is
 * still empty. The people typed are saved to their household (created if
 * needed), then checked in, so there is no separate household setup.
 */
function chkm_handle_checkin_first() {
	$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event().
	$event = chkm_checkin_posted_event( $post );
	chkm_checkin_fail_unless_self_allowed( $event );
	$user = wp_get_current_user();
	if ( ! $user->exists() ) {
		chkm_checkin_fail( $event, __( 'Please sign in to check in.', 'checkmate-checkin' ) );
	}
	$household = chkm_get_household_for_user( $user->ID );
	if ( $household && ! chkm_household_is_empty( $household->id ) ) {
		chkm_checkin_redirect( $event ); // Already set up (another tab or parent): tick them instead.
	}
	$kids                   = ! empty( $event->secure_checkout );
	list( $people, $error ) = chkm_parse_family_rows( $post['people'] ?? array(), chkm_site_today() );
	if ( '' !== $error ) {
		chkm_checkin_fail( $event, $error, $post );
	}
	if ( ! $people ) {
		chkm_checkin_fail( $event, __( 'Enter the name of each person checking in.', 'checkmate-checkin' ), $post );
	}
	$ask = $kids ? chkm_rooms_ask( chkm_event_rooms( $event ) ) : array(
		'age'   => false,
		'grade' => false,
	);
	foreach ( $people as $person ) {
		if ( ( $ask['age'] || $ask['grade'] ) && null === $person['birthdate'] && null === $person['grade'] ) {
			chkm_checkin_fail(
				$event,
				$ask['age']
					? __( "Enter each child's date of birth, so we can take them to the right room.", 'checkmate-checkin' )
					: __( "Choose each child's school grade, so we can take them to the right room.", 'checkmate-checkin' ),
				$post
			);
		}
	}
	$phone = chkm_normalize_phone( $post['phone'] ?? '' );
	if ( '' !== trim( (string) ( $post['phone'] ?? '' ) ) && '' === $phone ) {
		chkm_checkin_fail( $event, __( 'Enter a valid phone number.', 'checkmate-checkin' ), $post );
	}
	if ( $kids && '' === $phone && ( ! $household || '' === (string) $household->phone ) ) {
		chkm_checkin_fail( $event, __( 'Enter your mobile number, so we can reach you while your children are with us.', 'checkmate-checkin' ), $post );
	}
	if ( $kids && '' !== chkm_event_slip( $event ) && '' !== chkm_slip_error( $event, $post ) ) {
		chkm_checkin_fail( $event, chkm_slip_error( $event, $post ), $post );
	}
	$method = $kids && '' !== $phone && chkm_can_send_texts() ? 'phone' : 'email';
	if ( ! $household ) {
		$id        = chkm_create_household(
			array(
				/* translators: %s: person's name */
				'household_name' => sprintf( __( '%s household', 'checkmate-checkin' ), '' !== $user->last_name ? $user->last_name : $user->display_name ),
				'owner_user_id'  => $user->ID,
				'email'          => $user->user_email,
				'phone'          => $phone,
				'contact_method' => $method,
			)
		);
		$household = $id ? chkm_get_household( $id ) : null;
		if ( ! $household ) {
			chkm_checkin_fail( $event, __( 'Something went wrong. Please try again.', 'checkmate-checkin' ), $post );
		}
	} elseif ( '' !== $phone ) {
		chkm_update_household(
			$household->id,
			array(
				'household_name' => (string) $household->household_name,
				'email'          => (string) $household->email,
				'phone'          => $phone,
				'contact_method' => $method,
			)
		);
	}
	if ( '' !== $phone && '' === (string) get_user_meta( $user->ID, 'chkm_phone', true ) ) {
		update_user_meta( $user->ID, 'chkm_phone', $phone );
	}
	if ( '' !== $phone ) {
		chkm_text_record_consent( $phone, 'checkin' );
	}
	$checkin = array();
	foreach ( $people as $person ) {
		$type = $kids ? 'child' : 'adult';
		$id   = chkm_add_household_member(
			$household->id,
			array(
				'first_name'  => $person['first_name'],
				'last_name'   => '' !== $person['last_name'] ? $person['last_name'] : (string) $user->last_name,
				'member_type' => $type,
			)
		);
		if ( ! $id ) {
			continue;
		}
		chkm_update_household_member(
			$id,
			array(
				'birthdate' => (string) $person['birthdate'],
				'grade'     => null === $person['grade'] ? '' : (string) $person['grade'],
				'alerts'    => $person['alerts'],
			)
		);
		$checkin[] = array(
			'first_name'   => $person['first_name'],
			'last_name'    => '' !== $person['last_name'] ? $person['last_name'] : (string) $user->last_name,
			'member_type'  => $type,
			'member_id'    => (int) $id,
			'household_id' => (int) $household->id,
			'phone'        => $phone,
			'room_choice'  => $person['room'],
		);
	}
	chkm_log( 'household_set_up_at_checkin', null, 'household', $household->id, array( 'people' => count( $checkin ) ) );
	$checkin = chkm_checkin_slip( $event, $post, $checkin );
	$result  = chkm_check_in(
		$event,
		$checkin,
		array(
			'method'       => 'account',
			'user_id'      => $user->ID,
			'household_id' => (int) $household->id,
			'signature'    => $user->display_name,
		) + chkm_checkin_screening( $event, $post ) + chkm_checkin_parent_location( $event, $post )
	);
	chkm_checkin_fail_if_card_taken( $event, $result, $post );
	chkm_checkin_done( $event, $result, 'phone' === $method ? $phone : '', $user->user_email, array( (int) $user->ID ) );
}

/**
 * Whether this visitor (their account, station, known device or network)
 * has sent too many guest check-ins lately. Counts the attempt.
 *
 * @return bool
 */
function chkm_guest_checkin_rate_limited() {
	return chkm_rate_attempt( 'guest', CHKM_GUEST_CHECKIN_RATE_LIMIT, 10 * MINUTE_IN_SECONDS );
}

add_action( 'admin_post_chkm_checkin_guest', 'chkm_handle_checkin_guest' );
add_action( 'admin_post_nopriv_chkm_checkin_guest', 'chkm_handle_checkin_guest' );
/** Form handler: guests check in by typing names. */
function chkm_handle_checkin_guest() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event() for signed-in people.
	$post  = wp_unslash( $_POST );
	$event = chkm_checkin_posted_event( $post );
	chkm_checkin_fail_unless_self_allowed( $event );
	if ( empty( $event->allow_guests ) ) {
		chkm_checkin_fail( $event, __( 'Please sign in or use your family code to check in.', 'checkmate-checkin' ) );
	}
	// Bots fill in every field, including the hidden one.
	if ( '' !== trim( (string) ( $post['website'] ?? '' ) ) ) {
		chkm_checkin_redirect( $event );
	}
	if ( chkm_guest_checkin_rate_limited() ) {
		chkm_checkin_fail( $event, __( 'Too many check-ins from this device. Please wait a few minutes, or ask a staff member.', 'checkmate-checkin' ), $post );
	}
	list( $people, $error ) = chkm_parse_people_rows( $post['people'] ?? array() );
	if ( '' !== $error ) {
		chkm_checkin_fail( $event, $error, $post );
	}
	if ( ! $people ) {
		chkm_checkin_fail( $event, __( 'Enter the name of each person checking in.', 'checkmate-checkin' ), $post );
	}
	$kids      = ! empty( $event->secure_checkout );
	$signature = mb_substr( trim( sanitize_text_field( (string) ( $post['signature'] ?? '' ) ) ), 0, 191 );
	$phone     = chkm_normalize_phone( $post['phone'] ?? '' );
	if ( '' !== trim( (string) ( $post['phone'] ?? '' ) ) && '' === $phone ) {
		chkm_checkin_fail( $event, __( 'Enter a valid phone number.', 'checkmate-checkin' ), $post );
	}
	$email = sanitize_email( (string) ( $post['email'] ?? '' ) );
	if ( '' !== trim( (string) ( $post['email'] ?? '' ) ) && ! is_email( $email ) ) {
		chkm_checkin_fail( $event, __( 'Enter a valid email address.', 'checkmate-checkin' ), $post );
	}
	if ( $kids && ( '' === $signature || '' === $phone ) ) {
		chkm_checkin_fail( $event, __( 'Enter your name and mobile number, so we can reach you while your children are with us.', 'checkmate-checkin' ), $post );
	}
	$other = $kids ? mb_substr( trim( sanitize_text_field( (string) ( $post['other_parent'] ?? '' ) ) ), 0, 191 ) : '';
	if ( '' !== $phone ) {
		chkm_text_record_consent( $phone, 'guest_checkin' );
	}
	if ( '' !== $other && count( chkm_name_words( $other ) ) < 2 ) {
		chkm_checkin_fail( $event, __( 'Enter the first and last name of the other parent or guardian, or leave it empty.', 'checkmate-checkin' ), $post );
	}
	$ask   = $kids ? chkm_rooms_ask( chkm_event_rooms( $event ) ) : array(
		'age'   => false,
		'grade' => false,
	);
	$today = chkm_event_session_date( $event );
	foreach ( $people as $i => $person ) {
		$people[ $i ]['member_type'] = $kids ? 'child' : 'adult';
		if ( $ask['age'] && chkm_birthdate_problem( $person['birthdate'] ?? '', $today ) ) {
			/* translators: %s: first name */
			chkm_checkin_fail( $event, sprintf( __( "Check %s's date of birth: choose the month, day and year.", 'checkmate-checkin' ), $person['first_name'] ), $post );
		}
		$birthdate = $ask['age'] ? chkm_sanitize_birthdate( $person['birthdate'] ?? '', $today ) : null;
		$grade     = $ask['grade'] && isset( $person['grade'] ) ? chkm_sanitize_grade( $person['grade'] ) : null;
		if ( ( $ask['age'] || $ask['grade'] ) && null === $birthdate && null === $grade ) {
			chkm_checkin_fail(
				$event,
				$ask['age']
					? __( "Enter each child's date of birth, so we can take them to the right room.", 'checkmate-checkin' )
					: __( "Choose each child's school grade, so we can take them to the right room.", 'checkmate-checkin' ),
				$post
			);
		}
		// Kept on the check-in for their class's roster; a guest has no household to keep it in.
		$people[ $i ]['birthdate']   = (string) $birthdate;
		$people[ $i ]['grade']       = $grade;
		$people[ $i ]['room_choice'] = absint( $person['room'] ?? 0 );
		unset( $people[ $i ]['room'] );
	}
	$typed_cards = array();
	foreach ( $people as $i => $person ) {
		$typed_cards[ $i ] = $person['card'] ?? '';
		unset( $people[ $i ]['card'] );
	}
	list( $people, $card_error ) = chkm_attach_card_numbers( $event, $people, $typed_cards );
	if ( '' !== $card_error ) {
		chkm_checkin_fail( $event, $card_error, $post );
	}
	$screen = chkm_checkin_screening( $event, $post );
	$people = chkm_checkin_slip( $event, $post, $people );
	$result = chkm_check_in(
		$event,
		$people,
		array(
			'method'       => 'guest',
			'user_id'      => get_current_user_id(),
			'signature'    => '' !== $signature ? $signature : chkm_person_name( $people[0]['first_name'], $people[0]['last_name'] ),
			'guest_phone'  => $phone,
			'other_parent' => $other,
		) + $screen + chkm_checkin_parent_location( $event, $post )
	);
	chkm_checkin_fail_if_card_taken( $event, $result, $post );
	chkm_checkin_done( $event, $result, $phone, $email, get_current_user_id() ? array( get_current_user_id() ) : array() );
}

add_action( 'admin_post_chkm_checkin_staff', 'chkm_handle_checkin_staff' );
add_action( 'admin_post_nopriv_chkm_checkin_staff', 'chkm_handle_checkin_staff' );
/** Form handler: a coordinator checks someone out from "Who's here". */
function chkm_handle_checkin_staff() {
	$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event().
	$event = chkm_checkin_posted_event( $post );
	if ( ! chkm_can_in_event( 'check_out', $event ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	// From the Check out list (one family, children ticked) or a single row of Who's here.
	$ids  = is_array( $post['checkin_ids'] ?? null ) ? array_values( array_unique( array_filter( array_map( 'absint', $post['checkin_ids'] ) ) ) ) : array( absint( $post['checkin_id'] ?? 0 ) );
	$args = array( 'chkm_view' => 'roster' );
	if ( 'checkout' === ( $post['view'] ?? '' ) ) {
		$args = array( 'chkm_view' => 'checkout' );
		if ( ! empty( $post['family'] ) && is_scalar( $post['family'] ) ) {
			$args['chkm_family'] = sanitize_key( (string) $post['family'] );
		}
	}
	if ( ! array_filter( $ids ) ) {
		chkm_checkin_fail( $event, __( 'Tick who is going home.', 'checkmate-checkin' ), array(), $args );
	}
	$limits   = chkm_event_room_limits( $event );
	$checkins = array();
	foreach ( $ids as $id ) {
		$checkin = chkm_get_attendance( $id );
		if ( ! $checkin || (int) $checkin->event_id !== (int) $event->id || 'check_in' !== $checkin->action ) {
			chkm_checkin_fail( $event, __( 'That check-in was not found.', 'checkmate-checkin' ), array(), $args );
		}
		if ( $limits && ! in_array( (int) $checkin->room_id, $limits, true ) ) {
			chkm_checkin_fail( $event, __( 'This child is in a room you are not working in. Ask staff of that room or a coordinator.', 'checkmate-checkin' ), array(), $args );
		}
		if ( $checkins && ( ! (int) $checkin->household_id || (int) $checkin->household_id !== (int) $checkins[0]->household_id ) ) {
			// One family at a time: one person picks them up.
			chkm_checkin_fail( $event, __( 'Check out one family at a time.', 'checkmate-checkin' ), array(), $args );
		}
		$checkins[] = $checkin;
	}
	$typed   = trim( (string) ( $post['pickup_code'] ?? '' ) );
	$card_ok = chkm_card_checkout_allowed( $event );
	$share   = chkm_find_pickup_share( $event, $typed );
	$coded   = array();
	$other   = false;

	$need_code = __( 'Enter the pickup code, or tick that you checked the photo ID of the person picking up.', 'checkmate-checkin' );
	foreach ( $checkins as $checkin ) {
		// The child's card, taken back by staff, stands in for the pickup code where the workspace allows it.
		$by_card = '' !== $typed && $card_ok && chkm_card_matches( $typed, $checkin, $event );
		if ( $by_card ) {
			// Back to the same card afterwards (or after a problem), for a brother or sister holding it too.
			$args['chkm_card'] = (string) $checkin->card_number;
		}
		if ( '' !== (string) $checkin->pickup_code ) {
			// A typed code must be right; without one staff must say they checked the person's photo ID. Either way the name must be on record.
			if ( '' !== $typed && ! $by_card && ! chkm_pickup_code_matches( $typed, (string) $checkin->pickup_code ) && ! ( $share && chkm_pickup_share_covers( $share, $checkin ) ) ) {
				chkm_checkin_fail( $event, $card_ok && '' !== (string) $checkin->card_number ? __( "That pickup code or card number doesn't match.", 'checkmate-checkin' ) : __( "That pickup code doesn't match.", 'checkmate-checkin' ), array(), $args );
			}
			$coded[] = $checkin;
			if ( '' === $typed && empty( $post['override'] ) && empty( $post['other_parent_ok'] ) ) {
				chkm_checkin_fail( $event, $need_code, array(), $args );
			}
		} elseif ( '' !== $typed && '' !== (string) $checkin->card_number && ! $by_card ) {
			chkm_checkin_fail( $event, __( "That card number doesn't match.", 'checkmate-checkin' ), array(), $args );
		}
	}
	if ( '' === trim( (string) ( $post['signature'] ?? '' ) ) && isset( $post['signature_pick'] ) && is_scalar( $post['signature_pick'] ) && 'other' !== $post['signature_pick'] ) {
		// Staff picked a parent or pickup person from the list instead of typing a name.
		$post['signature'] = (string) $post['signature_pick'];
	}
	$signature = mb_substr( trim( sanitize_text_field( (string) ( $post['signature'] ?? '' ) ) ), 0, 150 );
	if ( $share && chkm_pickup_share_covers( $share, $checkins[0] ) ) {
		if ( '' === $signature ) {
			$signature = (string) $share->name;
		} elseif ( ! chkm_same_name( $signature, $share->name ) ) {
			/* translators: %s: name of the person the code was shared with */
			chkm_checkin_fail( $event, sprintf( __( 'That code was shared with %s only. If that is who is here, choose their name under Picked up by. If not, do not release the child on this code: ask the parent.', 'checkmate-checkin' ), $share->name ), array(), $args );
		}
	}
	$blocked   = chkm_blocked_pickup_names( (int) $checkins[0]->household_id );
	if ( $blocked ) {
		$match = chkm_blocked_name_match( $signature, $blocked );
		if ( '' !== $match ) {
			/* translators: %s: name */
			chkm_checkin_fail( $event, sprintf( __( '%s is on the list of people not allowed to pick up this child. Do not release the child; ask a coordinator.', 'checkmate-checkin' ), $match ), array(), $args );
		}
		if ( '' === $signature || empty( $post['override_block'] ) ) {
			chkm_checkin_fail( $event, __( 'This child has people who are not allowed to pick up. Say who is picking up, check their ID, and tick that they are not on the list.', 'checkmate-checkin' ), array(), $args );
		}
	}
	$verify = null;
	if ( $coded && ! $share ) {
		if ( '' === $signature ) {
			chkm_checkin_fail( $event, __( 'Say who is picking up: choose their name under Picked up by.', 'checkmate-checkin' ), array(), $args );
		}
		list( $signature, $verify, $other ) = chkm_checkout_verified_name( $event, $coded, $signature, $post, $args );
		if ( '' === $typed && ! $other && empty( $post['override'] ) ) {
			// The other parent's tick is no way round the code for anyone else.
			chkm_checkin_fail( $event, $need_code, array(), $args );
		}
	} elseif ( ! empty( $post['verify_pickup'] ) && '' !== $signature && chkm_may_verify_pickup( (int) $event->workspace_id ) ) {
		// No code needed here: a coordinator can verify them for next time all the same.
		$verify = chkm_match_pickup_person( $signature, chkm_checkin_pickup_people( $checkins[0] )['ask'] );
	}
	if ( $verify ) {
		chkm_set_pickup_verified( $verify, (int) $event->workspace_id, true );
	}
	$staff   = wp_get_current_user();
	$station = chkm_acting_station();
	if ( $station ) {
		$staff = (object) array(
			'ID'           => 0,
			/* translators: %s: station name */
			'display_name' => sprintf( __( 'Station %s', 'checkmate-checkin' ), $station->label ),
		);
	}
	$signed = $staff->display_name;
	if ( $other ) {
		$signed = chkm_other_parent_signature( $signature, $staff->display_name );
	} elseif ( '' !== $signature && $coded && '' === $typed ) {
		/* translators: 1: person picking up, 2: staff member */
		$signed = sprintf( __( '%1$s (no code, photo ID checked by %2$s)', 'checkmate-checkin' ), $signature, $staff->display_name );
	} elseif ( '' !== $signature ) {
		/* translators: 1: person picking up, 2: staff member */
		$signed = sprintf( __( '%1$s (by %2$s)', 'checkmate-checkin' ), $signature, $staff->display_name );
	}
	$names = chkm_check_out(
		$event,
		$checkins,
		array(
			'method'    => 'staff',
			'user_id'   => $staff->ID,
			'signature' => $signed,
		)
	);
	unset( $args['chkm_family'] );
	chkm_checkout_done( $event, $names, $args );
}

add_action( 'admin_post_chkm_checkin_card', 'chkm_handle_checkin_card' );
add_action( 'admin_post_nopriv_chkm_checkin_card', 'chkm_handle_checkin_card' );
/** Form handler: staff give a checked-in child a card number, or change it, from "Who's here". */
function chkm_handle_checkin_card() {
	$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event().
	$event = chkm_checkin_posted_event( $post );
	if ( ! chkm_can_in_event( 'run_station', $event ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$args     = array( 'chkm_view' => 'roster' );
	$settings = chkm_event_card_settings( $event );
	$checkin  = chkm_get_attendance( absint( $post['checkin_id'] ?? 0 ) );
	$open     = $checkin ? chkm_open_checkins_by_id( $event ) : array();
	if ( ! $settings || ! $checkin || ! isset( $open[ (int) $checkin->id ] ) || 'child' !== $checkin->member_type ) {
		chkm_checkin_fail( $event, __( 'That check-in was not found.', 'checkmate-checkin' ), array(), $args );
	}
	$limits = chkm_event_room_limits( $event );
	if ( $limits && ! in_array( (int) $checkin->room_id, $limits, true ) ) {
		chkm_checkin_fail( $event, __( 'This child is in a room you are not working in. Ask staff of that room or a coordinator.', 'checkmate-checkin' ), array(), $args );
	}
	$card = chkm_normalize_card_number( $post['card'] ?? '', $settings );
	if ( false === $card ) {
		chkm_checkin_fail( $event, chkm_card_format_hint( $settings ), array(), $args );
	}
	$problem = chkm_set_card_number( $event, $checkin, $card );
	if ( '' !== $problem ) {
		chkm_checkin_fail( $event, $problem, array(), $args );
	}
	chkm_checkin_redirect( $event, $args );
}

/**
 * Open check-ins at an event keyed by attendance id.
 *
 * @param object $event Event row.
 * @return array<int, object>
 */
function chkm_open_checkins_by_id( $event ) {
	$out = array();
	foreach ( chkm_get_open_checkins( $event->id ) as $row ) {
		$out[ (int) $row->id ] = $row;
	}
	return $out;
}

// ---------------------------------------------------------------------------
// The page
// ---------------------------------------------------------------------------

/**
 * The hidden fields every check-in form carries.
 *
 * @param object $event  Event row.
 * @param string $action admin-post action.
 */
function chkm_checkin_form_fields( $event, $action ) {
	?>
	<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
	<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>">
	<?php if ( ! empty( $GLOBALS['chkm_in_app'] ) ) : ?>
		<input type="hidden" name="chkm_app" value="1">
	<?php endif; ?>
	<?php
	if ( is_user_logged_in() ) {
		wp_nonce_field( 'chkm_checkin_' . $event->id );
	}
}

/**
 * The check-in area of an event's page.
 *
 * @param object $event Event row.
 */
function chkm_render_checkin( $event ) {
	$access = chkm_event_access( $event );
	if ( 'denied' === $access ) {
		echo '<p class="chkm-note">' . esc_html__( 'This check-in is only for people invited to it. Ask the organizer to add you.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	if ( 'sign_in' === $access ) {
		echo '<p class="chkm-note">' . esc_html__( 'Please sign in to check in.', 'checkmate-checkin' ) . '</p>';
		if ( chkm_acting_station() ) {
			return;
		}
		echo '<div class="chkm-account">';
		chkm_render_start( chkm_checkin_page_url( $event ), '', 'signin' );
		echo '</div>';
		return;
	}
	if ( ! chkm_checkin_is_open( $event ) ) {
		echo '<p class="chkm-note">' . esc_html( chkm_checkin_closed_reason( $event ) ) . '</p>';
		chkm_render_open_today_form( $event, true );
		return;
	}
	chkm_render_open_today_form( $event, false );
	$result = chkm_checkin_result_get( $event );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only routing.
	$view = isset( $_GET['chkm_view'] ) ? sanitize_key( wp_unslash( $_GET['chkm_view'] ) ) : '';
	$end  = isset( $_GET['chkm_end'] ) ? (string) wp_unslash( $_GET['chkm_end'] ) : '';
	$asked = isset( $_GET['chkm_s'] );
	$tok   = $asked ? chkm_checkin_session_cookie_token() : '';
	if ( '' !== $tok && ! hash_equals( chkm_checkin_session_marker( $tok ), (string) wp_unslash( $_GET['chkm_s'] ) ) ) {
		$tok = ''; // An old address: this browser's session is another one.
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( '' !== $end ) {
		chkm_checkin_session_end( chkm_checkin_session_cookie_token() );
		chkm_checkin_session_cookie( '' );
		$tok = '';
	}
	$stash = chkm_unstash_form();
	if ( isset( $stash['errors']['form'] ) ) {
		echo '<p class="chkm-alert" role="alert">' . esc_html( $stash['errors']['form'] ) . '</p>';
	}
	if ( $result && 'labels' === $view && chkm_may_print_labels( $event ) ) {
		chkm_render_labels( $event, $result );
		return;
	}
	if ( $result ) {
		chkm_render_checkin_result( $event, $result, in_array( $view, array( 'roster', 'checkout' ), true ) ? $view : false );
		return;
	}
	if ( 'roster' === $view && chkm_can_in_event( 'run_station', $event ) ) {
		chkm_render_checkin_roster( $event );
		return;
	}
	if ( 'checkout' === $view && chkm_can_in_event( 'check_out', $event ) ) {
		chkm_render_staff_checkout( $event );
		return;
	}
	if ( 'endroom' === $view && chkm_may_room_checkout( $event ) ) {
		chkm_render_room_checkout( $event );
		return;
	}
	if ( 'lesson' === $view && chkm_may_write_lessons( $event ) ) {
		chkm_render_lesson_screen( $event );
		return;
	}
	if ( 'headcount' === $view && chkm_may_headcount( $event ) ) {
		chkm_render_headcount( $event );
		return;
	}
	if ( 'rollcall' === $view && chkm_may_roll_call( $event ) ) {
		chkm_render_rollcall( $event );
		return;
	}
	if ( 'household' === $view ) {
		echo '<p><a href="' . esc_url( chkm_checkin_page_url( $event ) ) . '">&larr; ' . esc_html__( 'Back to check-in', 'checkmate-checkin' ) . '</a></p>';
		chkm_render_household_manager( add_query_arg( 'chkm_view', 'household', chkm_checkin_page_url( $event ) ) );
		return;
	}
	$session = '' !== $tok ? chkm_checkin_session_get( $event, $tok ) : null;
	$scope   = $session ? chkm_checkin_session_scope( $event, $session ) : null;
	if ( $scope ) {
		chkm_render_checkin_session( $event, $session, $scope, $stash['post'] );
		return;
	}
	if ( $asked && '' === $end ) {
		echo '<p class="chkm-alert" role="alert">' . esc_html__( 'That code has timed out. Please type it again.', 'checkmate-checkin' ) . '</p>';
	} elseif ( chkm_is_attendant( $event ) ) {
		chkm_render_door_done_notice();
	}
	chkm_render_checkin_home( $event, $stash['post'] );
}

/**
 * The pickup pass a family shows at the door when staff complete check-out
 * (includes/pickup-pass.php).
 *
 * @param object $event  Event row.
 * @param array  $result Stored result: names, pass, pass_name.
 */
function chkm_render_pickup_pass( $event, array $result ) {
	$pass = (string) ( $result['pass'] ?? '' );
	$live = '' !== $pass && null !== chkm_pickup_pass_get( $pass, $event );
	?>
	<div class="chkm-status chkm-result chkm-pickup-pass">
		<?php if ( ! $live ) : ?>
			<h2><?php esc_html_e( 'Pickup done', 'checkmate-checkin' ); ?></h2>
			<p><?php esc_html_e( 'This pickup pass has been used or has run out. If your children are still here, choose them again.', 'checkmate-checkin' ); ?></p>
		<?php else : ?>
			<h2><?php esc_html_e( 'Show this to a staff member', 'checkmate-checkin' ); ?></h2>
			<p><?php esc_html_e( 'A staff member scans it as they hand over:', 'checkmate-checkin' ); ?></p>
			<ul class="chkm-people">
				<?php foreach ( (array) $result['names'] as $name ) : ?>
					<li><?php echo esc_html( $name ); ?></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( '' !== (string) ( $result['pass_name'] ?? '' ) ) : ?>
				<p class="chkm-note">
					<?php
					/* translators: %s: name of the person picking up */
					echo esc_html( sprintf( __( 'Picked up by %s', 'checkmate-checkin' ), (string) $result['pass_name'] ) );
					?>
				</p>
			<?php endif; ?>
			<div class="chkm-pickup-qr"><?php echo chkm_qr_svg( $pass, 220, __( 'Pickup pass QR code for staff to scan', 'checkmate-checkin' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from escaped parts. ?></div>
			<p class="chkm-door-code chkm-pass-code"><?php echo esc_html( $pass ); ?></p>
			<p class="chkm-note"><?php esc_html_e( 'Your children are checked out once staff scan this. It works once, for the next 30 minutes.', 'checkmate-checkin' ); ?></p>
			<p><a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( remove_query_arg( array( 'chkm_r' ) ) ); ?>"><?php esc_html_e( 'Done', 'checkmate-checkin' ); ?></a></p>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Who was just checked in or out, and the pickup code to keep.
 *
 * @param object      $event  Event row.
 * @param array       $result Stored result.
 * @param bool|string $staff  Came from a staff screen: its view (roster or checkout), or true for Who's here.
 */
function chkm_render_checkin_result( $event, array $result, $staff ) {
	// From a staff screen: which one (Who's here or Check out) to go back to.
	$back_view = is_string( $staff ) ? $staff : 'roster';
	$staff     = (bool) $staff;
	$in        = 'check_in' === $result['action'];
	if ( 'pickup_pass' === $result['action'] ) {
		chkm_render_pickup_pass( $event, $result );
		return;
	}
	?>
	<div class="chkm-status chkm-result">
		<?php if ( $result['names'] ) : ?>
			<p class="chkm-big-check" aria-hidden="true">&#10003;</p>
			<h2><?php echo $in ? esc_html__( 'Checked in', 'checkmate-checkin' ) : esc_html__( 'Checked out', 'checkmate-checkin' ); ?></h2>
			<ul class="chkm-people">
				<?php foreach ( $result['names'] as $name ) : ?>
					<li><?php echo esc_html( $name ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
		$cards = $in ? chkm_result_cards( $result ) : array();
		if ( $cards ) :
			?>
			<div class="chkm-pickup chkm-result-cards">
				<p class="chkm-code-label"><?php echo esc_html( _n( 'Card number', 'Card numbers', count( array_unique( $cards ) ), 'checkmate-checkin' ) ); ?></p>
				<ul class="chkm-rooms-result">
					<?php foreach ( $cards as $name => $card ) : ?>
						<li><strong><?php echo esc_html( $name ); ?></strong> &rarr; <span class="chkm-card-number"><?php echo esc_html( $card ); ?></span></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
		<?php
		$rooms = $in ? chkm_result_rooms( $result ) : array();
		if ( $rooms ) :
			?>
			<ul class="chkm-rooms-result">
				<?php foreach ( $rooms as $name => $room ) : ?>
					<li><strong><?php echo esc_html( $name ); ?></strong> &rarr; <?php echo esc_html( $room ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php if ( $in && ! $staff && ! empty( $result['ids'] ) && chkm_door_required( $event ) && in_array( 'waiting', wp_list_pluck( chkm_get_attendance_rows( $result['ids'] ), 'door_status' ), true ) ) : ?>
			<p class="chkm-note chkm-door-next"><?php esc_html_e( 'At the classroom door, a staff member receives your children. Show your pass there, or give your family name.', 'checkmate-checkin' ); ?></p>
			<?php if ( ! chkm_acting_station() ) : ?>
				<?php
				$door_code  = chkm_door_token_create( $event, $result['ids'] );
				$door_shown = true;
				?>
				<div class="chkm-door-qr">
					<p class="chkm-family-qr-for"><?php esc_html_e( 'Show at the classroom door', 'checkmate-checkin' ); ?></p>
					<div class="chkm-pickup-qr"><?php echo chkm_qr_svg( $door_code, 200, __( 'QR code for staff to scan at the classroom door', 'checkmate-checkin' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from escaped parts. ?></div>
					<p class="chkm-door-code"><?php echo esc_html( $door_code ); ?></p>
					<p class="chkm-note"><?php esc_html_e( 'Staff scan this at the door to receive your children. It works once, for today\'s check-in only. Keep your pickup code below for pick-up.', 'checkmate-checkin' ); ?></p>
				</div>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( function_exists( 'chkm_handover' ) && chkm_handover() ) : ?>
			<p class="chkm-panel chkm-handover-done"><strong><?php esc_html_e( 'All done. Please hand the phone back to the staff member.', 'checkmate-checkin' ); ?></strong></p>
			<?php
			$next = chkm_app_url(
				array(
					's'     => 'checkin',
					'event' => (int) $event->id,
				)
			);
			?>
			<p><a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( $next ); ?>"><?php esc_html_e( 'Next family', 'checkmate-checkin' ); ?></a></p>
		<?php endif; ?>
		<?php if ( ! empty( $result['no_room'] ) ) : ?>
			<p class="chkm-alert" role="alert">
				<?php
				/* translators: %s: names */
				echo esc_html( sprintf( __( 'No room fits or has space for %s. Please see a staff member.', 'checkmate-checkin' ), implode( ', ', $result['no_room'] ) ) );
				?>
			</p>
		<?php endif; ?>
		<?php if ( $result['skipped'] ) : ?>
			<p class="chkm-note">
				<?php
				/* translators: %s: names */
				echo esc_html( sprintf( __( 'Already checked in: %s.', 'checkmate-checkin' ), implode( ', ', $result['skipped'] ) ) );
				?>
			</p>
		<?php endif; ?>
		<?php if ( ! $result['names'] && ! $result['skipped'] ) : ?>
			<p><?php esc_html_e( 'Nothing changed: they were already checked out.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $result['pickup_code'] ) : ?>
			<div class="chkm-pickup">
				<p class="chkm-code-label"><?php esc_html_e( 'Pickup code', 'checkmate-checkin' ); ?></p>
				<p class="chkm-code"><?php echo esc_html( $result['pickup_code'] ); ?></p>
				<?php $pickup_qr = '<div class="chkm-pickup-qr">' . chkm_qr_svg( $result['pickup_code'], 168, __( 'QR code of your pickup code', 'checkmate-checkin' ) ) . '</div>'; ?>
				<?php if ( empty( $door_shown ) ) : ?>
					<?php echo $pickup_qr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from escaped parts. ?>
				<?php else : ?>
					<details class="chkm-pickup-qr-later"><summary><?php esc_html_e( 'QR code for pick-up', 'checkmate-checkin' ); ?></summary><?php echo $pickup_qr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from escaped parts. ?></details>
				<?php endif; ?>
				<p class="chkm-note">
					<?php
					if ( ! empty( $result['pushed'] ) ) {
						$note = __( 'We sent this code to your phone as a notification. You need it to pick up.', 'checkmate-checkin' );
					} elseif ( ! empty( $result['emailed'] ) ) {
						$note = $result['texted']
							? __( 'We texted and emailed you this code. You need it to pick up.', 'checkmate-checkin' )
							: __( 'We emailed you this code, so you can find it again later. You need it to pick up.', 'checkmate-checkin' );
					} else {
						$note = $result['texted']
							? __( 'We texted you this code. You need it to pick up, so keep it or take a screenshot.', 'checkmate-checkin' )
							: __( 'You need this code to pick up. Write it down or take a screenshot.', 'checkmate-checkin' );
					}
					echo esc_html( $note );
					?>
				</p>
				<?php chkm_render_pickup_copy( $event, $result ); ?>
			</div>
		<?php endif; ?>
		<?php if ( $in && ! empty( $result['ids'] ) && chkm_may_print_labels( $event ) ) : ?>
			<a class="chkm-button chkm-button-secondary" data-chkm-labels-link href="<?php echo esc_url( add_query_arg( 'chkm_view', 'labels', chkm_checkin_result_url( $event ) ) ); ?>"><?php esc_html_e( 'Print labels', 'checkmate-checkin' ); ?></a>
			<?php chkm_print_labels_script(); ?>
		<?php endif; ?>
		<?php
		$done = $staff ? add_query_arg( 'chkm_view', $back_view, chkm_checkin_page_url( $event ) ) : chkm_checkin_page_url( $event );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only: the card searched for.
		$card = $staff && isset( $_GET['chkm_card'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['chkm_card'] ) ) : '';
		if ( '' !== $card ) {
			$done = add_query_arg( 'chkm_card', $card, $done );
		}
		?>
		<a class="chkm-button" href="<?php echo esc_url( $done ); ?>"><?php esc_html_e( 'Done', 'checkmate-checkin' ); ?></a>
	</div>
	<?php
}

/**
 * The start of the check-in page: signed-in households, the code box, guests.
 *
 * @param object $event Event row.
 * @param array  $old   Values typed before an error.
 */
function chkm_render_checkin_home( $event, array $old ) {
	$user     = wp_get_current_user();
	$kids     = ! empty( $event->secure_checkout );
	$station  = (bool) chkm_acting_station();
	$practice = chkm_event_is_practice( $event );
	chkm_render_staff_checkout_entry( $event );
	chkm_render_own_phone_qr( $event );
	if ( ! $practice && ! chkm_self_checkin_allowed( $event ) ) {
		chkm_render_attendant_only( $event, $user, $station );
		return;
	}
	if ( $practice ) {
		// Your own family is real: in practice, check in the sample families by their codes.
		echo '<p class="chkm-note">' . esc_html__( 'Practice: type a sample family\'s family code below, or check in a made-up family as guests.', 'checkmate-checkin' ) . '</p>';
	} elseif ( $user->exists() && 'serve' === chkm_app_current_mode() && chkm_can_in_event( 'run_station', $event ) ) {
		// Serving: staff tools only; the person's own family is under My family.
		chkm_render_serving_family_note( $event );
	} elseif ( $user->exists() ) {
		chkm_render_checkin_account( $event, $user, $old );
		if ( 'both' === chkm_event_checkin_mode( $event ) && ! $station && chkm_get_household_for_user( $user->ID ) ) {
			echo '<p class="chkm-footer-links"><a href="' . esc_url( chkm_app_url( array( 's' => 'pass' ) ) ) . '">' . esc_html__( 'Or show your pass to an attendant', 'checkmate-checkin' ) . '</a></p>';
		}
	} elseif ( ! $station ) {
		echo '<div class="chkm-section chkm-account">';
		chkm_render_start( chkm_checkin_page_url( $event ), '', 'new' );
		echo '</div>';
	}
	// Signed in, the family's own list (or the staff tiles) comes first: codes and guests fold away.
	$fold = $user->exists() && ! $station && ! $practice;
	if ( $fold ) {
		echo '<details class="chkm-section chkm-other-ways"' . ( ! empty( $old['people'] ) || ! empty( $old['code'] ) ? ' open' : '' ) . '><summary><h2>' . esc_html__( 'Other ways to check in', 'checkmate-checkin' ) . '</h2></summary>';
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-section">
		<?php chkm_checkin_form_fields( $event, 'chkm_checkin_code' ); ?>
		<h2><?php esc_html_e( 'Have a code?', 'checkmate-checkin' ); ?></h2>
		<label><span><?php echo $kids ? esc_html__( 'Family code, confirmation code, or pickup code', 'checkmate-checkin' ) : esc_html__( 'Family code or confirmation code', 'checkmate-checkin' ); ?></span>
			<input type="text" name="code" class="chkm-code-input" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="16" required></label>
		<button type="submit" class="chkm-button"><?php esc_html_e( 'Continue', 'checkmate-checkin' ); ?></button>
		<?php if ( ! empty( $GLOBALS['chkm_in_app'] ) && ! chkm_is_attendant( $event ) ) : ?>
			<?php // Staff have the big Scan button at the top. ?>
			<button type="button" class="chkm-button chkm-button-secondary chkm-scan-pass" hidden><?php esc_html_e( 'Scan a pass', 'checkmate-checkin' ); ?></button>
		<?php endif; ?>
	</form>

	<?php if ( ! empty( $event->allow_guests ) ) : ?>
		<?php
		$rows        = isset( $old['people'] ) && is_array( $old['people'] ) ? array_values( $old['people'] ) : array();
		$guest_rooms = $kids ? chkm_event_rooms( $event ) : array();
		$ask         = $kids ? chkm_rooms_ask( $guest_rooms ) : array(
			'age'   => false,
			'grade' => false,
		);
		$count       = max( 1, count( $rows ) );
		$cards       = $kids ? chkm_event_card_settings( $event ) : null;
		$scalar      = function ( $key ) use ( $old ) {
			return isset( $old[ $key ] ) && is_scalar( $old[ $key ] ) ? (string) $old[ $key ] : '';
		};
	?>
		<?php
		if ( $user->exists() ) {
			$guest_title = __( 'Check in someone else', 'checkmate-checkin' );
		} elseif ( $station ) {
			$guest_title = __( 'New here? Check in as a guest', 'checkmate-checkin' );
		} else {
			$guest_title = __( 'Check in as a guest, without an account', 'checkmate-checkin' );
		}
		?>
		<details class="chkm-section" <?php echo ( ( $rows && empty( $old['chkm_first'] ) ) || ( $station && ! $user->exists() ) ) ? 'open' : ''; ?>>
			<summary><h2><?php echo esc_html( $guest_title ); ?></h2></summary>
			<?php if ( ! $user->exists() && ! $station ) : ?>
				<p class="chkm-note"><?php esc_html_e( 'Nothing is saved: you type everyone again next time.', 'checkmate-checkin' ); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
				<?php chkm_checkin_form_fields( $event, 'chkm_checkin_guest' ); ?>
				<div class="chkm-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
				<fieldset class="chkm-fieldset">
					<legend><?php echo $kids ? esc_html__( 'Children checking in', 'checkmate-checkin' ) : esc_html__( 'Who is checking in?', 'checkmate-checkin' ); ?></legend>
					<div class="chkm-people-rows" data-next="<?php echo esc_attr( (string) $count ); ?>" <?php echo count( $guest_rooms ) > 1 ? 'data-chkm-rooms="' . esc_attr( chkm_rooms_script_data( $guest_rooms ) ) . '"' : ''; ?>>
						<?php for ( $i = 0; $i < $count; $i++ ) : ?>
							<div class="chkm-person">
								<label><span><?php esc_html_e( 'First name', 'checkmate-checkin' ); ?></span>
									<input type="text" name="people[<?php echo (int) $i; ?>][first_name]" autocomplete="off" value="<?php echo esc_attr( (string) ( $rows[ $i ]['first_name'] ?? '' ) ); ?>"></label>
								<label><span><?php esc_html_e( 'Last name', 'checkmate-checkin' ); ?></span>
									<input type="text" name="people[<?php echo (int) $i; ?>][last_name]" autocomplete="off" value="<?php echo esc_attr( (string) ( $rows[ $i ]['last_name'] ?? '' ) ); ?>"></label>
								<?php if ( $ask['age'] ) : ?>
									<?php chkm_birthdate_field( 'people[' . (int) $i . '][birthdate]', isset( $rows[ $i ]['birthdate'] ) && ( is_array( $rows[ $i ]['birthdate'] ) || is_string( $rows[ $i ]['birthdate'] ) ) ? $rows[ $i ]['birthdate'] : '' ); ?>
								<?php endif; ?>
								<?php if ( $ask['grade'] ) : ?>
									<?php $was = isset( $rows[ $i ]['grade'] ) && is_scalar( $rows[ $i ]['grade'] ) ? (string) $rows[ $i ]['grade'] : ''; ?>
									<label><span><?php echo $ask['age'] ? esc_html__( 'School grade (if in school)', 'checkmate-checkin' ) : esc_html__( 'School grade', 'checkmate-checkin' ); ?></span>
										<select name="people[<?php echo (int) $i; ?>][grade]" <?php echo $ask['age'] ? '' : 'required'; ?>>
											<option value=""></option>
											<?php foreach ( chkm_grades() as $value => $label ) : ?>
												<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( $was, (string) $value ); ?>><?php echo esc_html( $label ); ?></option>
											<?php endforeach; ?>
										</select></label>
								<?php endif; ?>
								<?php
								if ( $kids ) {
									chkm_render_room_pick( $guest_rooms, 'people[' . (int) $i . '][room]', 0, isset( $rows[ $i ]['room'] ) && is_scalar( $rows[ $i ]['room'] ) ? absint( $rows[ $i ]['room'] ) : 0 );
								}
								if ( $cards ) {
									chkm_render_card_input( $cards, 'people[' . (int) $i . '][card]', isset( $rows[ $i ]['card'] ) && is_scalar( $rows[ $i ]['card'] ) ? (string) $rows[ $i ]['card'] : '' );
								}
								?>
							</div>
						<?php endfor; ?>
					</div>
					<?php chkm_render_card_note( $cards ); ?>
					<button type="button" class="chkm-link-button chkm-add-person"><?php esc_html_e( '+ Add another person', 'checkmate-checkin' ); ?></button>
				</fieldset>
				<fieldset class="chkm-fieldset">
					<legend><?php echo $kids ? esc_html__( 'Your details', 'checkmate-checkin' ) : esc_html__( 'Contact (optional)', 'checkmate-checkin' ); ?></legend>
					<?php if ( $kids ) : ?>
						<label><span><?php esc_html_e( 'Your name', 'checkmate-checkin' ); ?></span>
							<input type="text" name="signature" autocomplete="name" required value="<?php echo esc_attr( $scalar( 'signature' ) ); ?>"></label>
						<label><span><?php esc_html_e( 'Other parent or guardian (optional: first and last name, so they can pick up too)', 'checkmate-checkin' ); ?></span>
							<input type="text" name="other_parent" autocomplete="off" maxlength="191" value="<?php echo esc_attr( $scalar( 'other_parent' ) ); ?>"></label>
					<?php endif; ?>
					<label><span><?php esc_html_e( 'Mobile phone', 'checkmate-checkin' ); ?></span>
						<input type="tel" name="phone" autocomplete="tel" inputmode="tel" <?php echo $kids ? 'required' : ''; ?> value="<?php echo esc_attr( $scalar( 'phone' ) ); ?>"></label>
					<?php chkm_text_consent_note_html(); ?>
					<?php if ( $kids ) : ?>
						<label><span><?php esc_html_e( 'Email (optional: we send your pickup code there too)', 'checkmate-checkin' ); ?></span>
							<input type="email" name="email" autocomplete="email" inputmode="email" value="<?php echo esc_attr( $scalar( 'email' ) ); ?>"></label>
					<?php endif; ?>
				</fieldset>
				<?php chkm_render_parent_location_field( $event, $old ); ?>
				<?php chkm_render_screening_questions( $event, $old ); ?>
				<?php chkm_render_permission_slip( $event, $old, $kids ? null : array(), $scalar( 'signature' ) ); ?>
				<button type="submit" class="chkm-button"><?php esc_html_e( 'Check in', 'checkmate-checkin' ); ?></button>
				<?php if ( $kids ) : ?>
					<p class="chkm-note"><?php esc_html_e( "You'll get a pickup code. You need it to check your children out.", 'checkmate-checkin' ); ?></p>
				<?php endif; ?>
			</form>
		</details>
	<?php endif; ?>
	<?php
	if ( $fold ) {
		echo '</details>';
	}
	?>

	<p class="chkm-footer-links">
		<?php if ( $user->exists() ) : ?>
			<?php if ( ! $practice && 'serve' !== chkm_app_current_mode() ) : ?>
				<a href="<?php echo esc_url( add_query_arg( 'chkm_view', 'household', chkm_checkin_page_url( $event ) ) ); ?>"><?php esc_html_e( 'My household', 'checkmate-checkin' ); ?></a>
			<?php endif; ?>
			<?php if ( $practice && chkm_can_in_event( 'run_station', $event ) ) : // Otherwise the Who's here tile is at the top. ?>
				<?php $counts = chkm_event_attendance_counts( $event->id ); ?>
				<a href="<?php echo esc_url( add_query_arg( 'chkm_view', 'roster', chkm_checkin_page_url( $event ) ) ); ?>">
				<?php
				/* translators: %d: people here now */
				echo esc_html( sprintf( __( "Who's here (%d)", 'checkmate-checkin' ), $counts['here'] ) );
				?>
				</a>
			<?php endif; ?>
		<?php elseif ( chkm_acting_station() ) : ?>
			<?php if ( chkm_can_in_event( 'run_station', $event ) ) : ?>
				<?php $counts = chkm_event_attendance_counts( $event->id ); ?>
				<a href="<?php echo esc_url( add_query_arg( 'chkm_view', 'roster', chkm_checkin_page_url( $event ) ) ); ?>">
				<?php
				/* translators: %d: people here now */
				echo esc_html( sprintf( __( "Who's here (%d)", 'checkmate-checkin' ), $counts['here'] ) );
				?>
				</a>
			<?php endif; ?>
		<?php endif; ?>
	</p>
	<?php
}

/**
 * The signed-in person's households, with who is here.
 *
 * @param object  $event Event row.
 * @param WP_User $user  Signed-in user.
 * @param array   $old   Values typed before an error.
 */
function chkm_render_checkin_account( $event, $user, array $old = array() ) {
	$households    = chkm_get_households_for_user( $user->ID );
	$by_member     = chkm_open_checkins_by_member( chkm_get_open_checkins( $event->id ) );
	$any           = false;
	$cards         = chkm_event_card_settings( $event );
	$any_card      = false;
	$slip_children = array();
	$out_ids       = isset( $old['ids'] ) && is_array( $old['ids'] ) && 'check_out' === ( $old['do'] ?? '' ) ? array_map( 'absint', $old['ids'] ) : array();
	$legend        = function ( $household ) {
		?>
		<legend>
			<?php echo esc_html( '' !== $household->household_name ? $household->household_name : __( 'Your household', 'checkmate-checkin' ) ); ?>
			<?php if ( ! $household->is_owner ) : ?>
				<span class="chkm-tag"><?php esc_html_e( 'authorized pickup', 'checkmate-checkin' ); ?></span>
			<?php endif; ?>
		</legend>
		<?php
	};
	// Who is here goes in the check-out list, everyone else in the check-in list, so Check out is never hidden.
	$here_list = '';
	$in_list   = '';
	$any_in    = false;
	foreach ( $households as $household ) {
		$members = chkm_get_household_members( $household->id, true );
		if ( ! $members ) {
			continue;
		}
		$any  = true;
		$here = array();
		$away = array();
		foreach ( $members as $member ) {
			if ( isset( $by_member[ (int) $member->id ] ) ) {
				$here[] = $member;
			} else {
				$away[] = $member;
			}
		}
		if ( $here ) {
			ob_start();
			?>
			<fieldset class="chkm-fieldset">
				<?php $legend( $household ); ?>
				<?php chkm_render_people_choices( $here, $by_member, 'member', null, array(), array(), false, null, array(), $out_ids ); ?>
			</fieldset>
			<?php
			$here_list .= (string) ob_get_clean();
		}
		if ( $away ) {
			$any_in = true;
			ob_start();
			?>
			<?php
			// At a children's activity the children come first; adults (rarely checked in there) fold away.
			$first = $away;
			$later = array();
			if ( ! empty( $event->secure_checkout ) ) {
				$kids_away = array_values(
					array_filter(
						$away,
						function ( $m ) {
							return 'child' === $m->member_type;
						}
					)
				);
				if ( $kids_away && count( $kids_away ) < count( $away ) ) {
					$first = $kids_away;
					$later = array_values(
						array_filter(
							$away,
							function ( $m ) {
								return 'child' !== $m->member_type;
							}
						)
					);
				}
			}
			$room_old = isset( $old['room_pick'] ) && is_array( $old['room_pick'] ) ? $old['room_pick'] : array();
			// From Home's "Check in Leo and Sofia": the children come already ticked.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			$tick_kids = ! $old && isset( $_GET['chkm_tick'] ) && 'kids' === $_GET['chkm_tick'];
			$tick_ids  = array();
			foreach ( $tick_kids ? $first : array() as $m ) {
				if ( 'child' === $m->member_type ) {
					$tick_ids[] = (int) $m->id;
				}
			}
			?>
			<fieldset class="chkm-fieldset">
				<?php $legend( $household ); ?>
				<?php chkm_render_people_choices( $first, $by_member, 'member', $cards, chkm_posted_cards( $old ), array(), false, ! empty( $event->secure_checkout ) ? chkm_room_suggestions( $event, $first ) : null, $room_old, $tick_ids ); ?>
				<?php if ( $later ) : ?>
					<details class="chkm-adults-fold">
						<summary><?php esc_html_e( 'Check in an adult too', 'checkmate-checkin' ); ?></summary>
						<?php chkm_render_people_choices( $later, $by_member, 'member', null, array(), array(), false, null, $room_old ); ?>
					</details>
				<?php endif; ?>
			</fieldset>
			<?php
			$in_list .= (string) ob_get_clean();
		}
		foreach ( $away as $member ) {
			if ( 'child' === $member->member_type ) {
				$any_card                           = true;
				$slip_children[ (int) $member->id ] = chkm_person_name( $member->first_name, $member->last_name );
			}
		}
	}
	?>
	<div class="chkm-section">
		<h2>
			<?php
			/* translators: %s: person's name */
			echo esc_html( sprintf( __( 'Hi, %s', 'checkmate-checkin' ), $user->display_name ) );
			?>
		</h2>
		<?php if ( $any ) : ?>
			<?php if ( '' !== $here_list ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-panel chkm-family-out" id="chkm-family-checkout">
					<?php chkm_checkin_form_fields( $event, 'chkm_checkin_account' ); ?>
					<h3><?php esc_html_e( 'Check out', 'checkmate-checkin' ); ?></h3>
					<p class="chkm-note"><?php esc_html_e( 'Choose who you are taking home.', 'checkmate-checkin' ); ?></p>
					<?php echo $here_list; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with escaping. ?>
					<div class="chkm-actions">
						<button type="submit" name="do" value="check_out" class="chkm-button chkm-button-out"><?php esc_html_e( 'Check out', 'checkmate-checkin' ); ?></button>
					</div>
				</form>
			<?php endif; ?>
			<?php
			// At a children's activity with every child already here, checking in an adult is rare: fold it.
			$fold_in = $any_in && '' !== $here_list && ! empty( $event->secure_checkout ) && ! $any_card;
			if ( $fold_in ) {
				echo '<details class="chkm-section chkm-adults-fold"><summary>' . esc_html__( 'Check in an adult too', 'checkmate-checkin' ) . '</summary>';
			}
			?>
			<?php if ( $any_in ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-family-in">
					<?php chkm_checkin_form_fields( $event, 'chkm_checkin_account' ); ?>
					<?php if ( '' !== $here_list && ! $fold_in ) : ?>
						<h3><?php esc_html_e( 'Check in', 'checkmate-checkin' ); ?></h3>
					<?php endif; ?>
					<?php echo $in_list; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with escaping. ?>
					<?php chkm_render_card_note( $any_card ? $cards : null ); ?>
					<?php chkm_render_parent_location_field( $event ); ?>
					<?php chkm_render_screening_questions( $event ); ?>
					<?php chkm_render_permission_slip( $event, $old, $slip_children, $user->display_name ); ?>
					<div class="chkm-actions">
						<button type="submit" name="do" value="check_in" class="chkm-button"><?php esc_html_e( 'Check in', 'checkmate-checkin' ); ?></button>
					</div>
				</form>
			<?php endif; ?>
			<?php
			if ( $fold_in ) {
				echo '</details>';
			}
			?>
		<?php else : ?>
			<?php chkm_render_checkin_first( $event, $user, $old ); ?>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Check-in page at an activity where an attendant checks everyone in: the
 * family's pass to show (and today's pickup code, for check-out), a way to
 * set up the household first, or sign-up for someone new.
 *
 * @param object  $event   Event row.
 * @param WP_User $user    Current user.
 * @param bool    $station This device is a station.
 */
function chkm_render_attendant_only( $event, $user, $station ) {
	echo '<div class="chkm-section">';
	echo '<p class="chkm-note">' . esc_html__( 'Here an attendant checks everyone in and out.', 'checkmate-checkin' ) . '</p>';
	if ( $station ) {
		echo '<p>' . esc_html__( 'Please ask the attendant to check you in.', 'checkmate-checkin' ) . '</p></div>';
		return;
	}
	if ( ! $user->exists() ) {
		echo '<p>' . esc_html__( 'Sign in, or sign up if you are new, to get your family pass. First visit? The attendant can also check you in as a guest.', 'checkmate-checkin' ) . '</p>';
		echo '<div class="chkm-account">';
		chkm_render_start( chkm_checkin_page_url( $event ), '', 'new' );
		echo '</div></div>';
		return;
	}
	$household = chkm_get_household_for_user( $user->ID );
	$members   = $household ? chkm_get_household_members( $household->id, true ) : array();
	if ( ! $household || ! $members ) {
		echo '<p>' . esc_html__( 'Add your children to your household first. Your pass then shows here for the attendant to scan.', 'checkmate-checkin' ) . '</p>';
		echo '<p><a class="chkm-button" href="' . esc_url( add_query_arg( 'chkm_view', 'household', chkm_checkin_page_url( $event ) ) ) . '">' . esc_html__( 'Set up my household', 'checkmate-checkin' ) . '</a></p></div>';
		return;
	}
	chkm_render_pickup_code_cards();
	$names = array();
	foreach ( $members as $member ) {
		$names[] = $member->first_name;
	}
	?>
	<div class="chkm-pass">
		<p class="chkm-pass-name"><?php echo esc_html( '' !== $household->household_name ? $household->household_name : __( 'My household', 'checkmate-checkin' ) ); ?></p>
		<div class="chkm-pass-qr chkm-pass-qr-ready"><?php echo chkm_qr_svg( $household->household_code, 240, __( 'QR code of your family code', 'checkmate-checkin' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from escaped parts. ?></div>
		<p class="chkm-code"><?php echo esc_html( $household->household_code ); ?></p>
		<p class="chkm-meta"><?php echo esc_html( implode( ', ', $names ) ); ?></p>
	</div>
	<?php
	chkm_hint( __( 'Show this to the attendant. They scan it, choose who is here and check them in. At pickup, show the yellow pickup code.', 'checkmate-checkin' ) );
	echo '</div>';
}

/**
 * "Who's checking in today?": the first check-in of a signed-in person with
 * an empty household. What they type is saved to their household, so next
 * time they just tick names.
 *
 * @param object  $event Event row.
 * @param WP_User $user  Signed-in user.
 * @param array   $old   Values typed before an error.
 */
function chkm_render_checkin_first( $event, $user, array $old ) {
	$kids      = ! empty( $event->secure_checkout );
	$rooms     = $kids ? chkm_event_rooms( $event ) : array();
	$ask       = $kids ? chkm_rooms_ask( $rooms ) : array(
		'age'   => false,
		'grade' => false,
	);
	$rows      = ! empty( $old['chkm_first'] ) && isset( $old['people'] ) && is_array( $old['people'] ) ? array_values( $old['people'] ) : array();
	$household = chkm_get_household_for_user( $user->ID );
	$phone     = ! empty( $old['chkm_first'] ) && isset( $old['phone'] ) && is_scalar( $old['phone'] ) ? (string) $old['phone'] : (string) get_user_meta( $user->ID, 'chkm_phone', true );
	if ( ! $kids && ! $rows ) {
		$rows = array(
			array(
				'first_name' => $user->first_name,
				'last_name'  => $user->last_name,
			),
		);
	}
	$count = max( 1, count( $rows ) );
	$value = function ( $i, $key ) use ( $rows ) {
		return isset( $rows[ $i ][ $key ] ) && is_scalar( $rows[ $i ][ $key ] ) ? (string) $rows[ $i ][ $key ] : '';
	};
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-first-checkin">
		<?php chkm_checkin_form_fields( $event, 'chkm_checkin_first' ); ?>
		<input type="hidden" name="chkm_first" value="1">
		<p class="chkm-note"><?php echo $kids ? esc_html__( "Add your children once. We'll remember them, so next time you just tick their names.", 'checkmate-checkin' ) : esc_html__( "Who's checking in? We'll remember them, so next time you just tick their names.", 'checkmate-checkin' ); ?></p>
		<fieldset class="chkm-fieldset">
			<legend><?php echo $kids ? esc_html__( 'Children checking in', 'checkmate-checkin' ) : esc_html__( 'Who is checking in?', 'checkmate-checkin' ); ?></legend>
			<div class="chkm-people-rows" data-next="<?php echo esc_attr( (string) $count ); ?>" <?php echo count( $rooms ) > 1 ? 'data-chkm-rooms="' . esc_attr( chkm_rooms_script_data( $rooms ) ) . '"' : ''; ?>>
				<?php for ( $i = 0; $i < $count; $i++ ) : ?>
					<div class="chkm-person-block">
						<div class="chkm-person">
							<label><span><?php esc_html_e( 'First name', 'checkmate-checkin' ); ?></span>
								<input type="text" name="people[<?php echo (int) $i; ?>][first_name]" autocomplete="off" value="<?php echo esc_attr( $value( $i, 'first_name' ) ); ?>"></label>
							<label><span><?php esc_html_e( 'Last name', 'checkmate-checkin' ); ?></span>
								<input type="text" name="people[<?php echo (int) $i; ?>][last_name]" autocomplete="off" placeholder="<?php echo esc_attr( (string) $user->last_name ); ?>" value="<?php echo esc_attr( $value( $i, 'last_name' ) ); ?>"></label>
						</div>
						<?php if ( $kids ) : ?>
							<div class="chkm-person">
								<?php if ( $ask['age'] || ! $ask['grade'] ) : ?>
									<?php chkm_birthdate_field( 'people[' . (int) $i . '][birthdate]', $rows[ $i ]['birthdate'] ?? '' ); ?>
								<?php endif; ?>
								<label><span><?php echo $ask['age'] ? esc_html__( 'School grade (if in school)', 'checkmate-checkin' ) : esc_html__( 'School grade', 'checkmate-checkin' ); ?></span>
									<select name="people[<?php echo (int) $i; ?>][grade]">
										<option value=""></option>
										<?php foreach ( chkm_grades() as $grade => $label ) : ?>
											<option value="<?php echo esc_attr( (string) $grade ); ?>" <?php selected( $value( $i, 'grade' ), (string) $grade ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select></label>
							</div>
							<label><span><?php esc_html_e( 'Allergies or medical alerts (optional)', 'checkmate-checkin' ); ?></span>
								<input type="text" name="people[<?php echo (int) $i; ?>][alerts]" maxlength="255" value="<?php echo esc_attr( $value( $i, 'alerts' ) ); ?>"></label>
							<?php chkm_render_room_pick( $rooms, 'people[' . (int) $i . '][room]', 0, absint( $value( $i, 'room' ) ) ); ?>
						<?php endif; ?>
					</div>
				<?php endfor; ?>
			</div>
			<button type="button" class="chkm-link-button chkm-add-person"><?php esc_html_e( '+ Add another person', 'checkmate-checkin' ); ?></button>
		</fieldset>
		<?php if ( $kids && ( ! $household || '' === (string) $household->phone ) ) : ?>
			<label><span><?php esc_html_e( 'Your mobile phone', 'checkmate-checkin' ); ?></span>
				<input type="tel" name="phone" autocomplete="tel" inputmode="tel" required value="<?php echo esc_attr( $phone ); ?>"></label>
			<?php chkm_text_consent_note_html(); ?>
		<?php endif; ?>
		<?php chkm_render_parent_location_field( $event, $old ); ?>
		<?php chkm_render_screening_questions( $event, $old ); ?>
		<?php chkm_render_permission_slip( $event, $old, $kids ? null : array(), $user->display_name ); ?>
		<button type="submit" class="chkm-button"><?php esc_html_e( 'Check in', 'checkmate-checkin' ); ?></button>
		<?php if ( $kids ) : ?>
			<p class="chkm-note"><?php esc_html_e( "You'll get a pickup code. You need it to check your children out. Add pickup people and more details later under My household.", 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
	</form>
	<?php
}

/**
 * Tick boxes for people, each marked "Here" when checked in, with a card
 * number box for each child not here yet when the activity hands out cards.
 * The last argument lists ids to show ticked (after an error).
 *
 * @param array      $people Member rows (objects) or session people (arrays), keyed by id.
 * @param array      $open   Open check-ins keyed the same way.
 * @param string     $kind   member (objects) or session (arrays keyed by id).
 * @param array|null $cards  Card settings, or null for no card boxes.
 * @param array      $old    Card numbers typed before an error, keyed by id.
 */
function chkm_render_people_choices( array $people, array $open, $kind, $cards = null, array $old = array(), array $details = array(), $medical = false, $rooms = null, array $old_rooms = array(), array $checked = array() ) {
	echo '<div class="chkm-members">';
	foreach ( $people as $key => $person ) {
		$person = (object) $person;
		$id     = 'member' === $kind ? (int) $person->id : (int) $key;
		$here   = isset( $open[ $id ] ) ? $open[ $id ] : null;
		$card   = $cards && ! $here && 'child' === $person->member_type;
		$pick   = $rooms && ! $here && 'child' === $person->member_type && count( $rooms['rooms'] ) > 1;
		if ( $card || $pick ) {
			echo '<div class="' . ( $card ? 'chkm-choice-with-card' : 'chkm-choice-with-room' ) . '">';
		}
		?>
		<label class="chkm-check chkm-person-choice<?php echo $here ? ' is-here' : ''; ?>">
			<input type="checkbox" name="ids[]" value="<?php echo esc_attr( (string) $id ); ?>"<?php checked( in_array( $id, $checked, true ) ); ?>>
			<?php
			$info = isset( $details[ $key ] ) ? $details[ $key ] : null;
			if ( $info && chkm_photos_enabled() ) {
				chkm_render_photo( 'member', $info, chkm_person_name( $person->first_name, $person->last_name ) );
			}
			?>
			<span class="chkm-name"><?php echo esc_html( chkm_person_name( $person->first_name, $person->last_name ) ); ?></span>
			<?php chkm_render_member_staff_info( $info, $medical ); ?>
			<?php if ( $here ) : ?>
				<span class="chkm-tag chkm-tag-here"><?php esc_html_e( 'Here', 'checkmate-checkin' ); ?></span>
				<?php $here_event = 'waiting' === (string) ( $here->door_status ?? '' ) && ! empty( $here->event_id ) ? chkm_get_event( (int) $here->event_id ) : null; ?>
				<?php if ( $here_event && chkm_door_required( $here_event ) ) : // Where the door scan is optional, a check-in already counts as in class. ?>
					<span class="chkm-tag chkm-door-tag chkm-door-waiting"><?php esc_html_e( 'Not in class yet', 'checkmate-checkin' ); ?></span>
				<?php elseif ( 'verified' === (string) ( $here->door_status ?? '' ) ) : ?>
					<span class="chkm-tag chkm-door-tag chkm-door-ok"><?php esc_html_e( 'In class', 'checkmate-checkin' ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== (string) ( $here->card_number ?? '' ) ) : ?>
					<span class="chkm-tag chkm-card-tag"><?php echo esc_html( chkm_card_label( $here->card_number ) ); ?></span>
				<?php endif; ?>
			<?php endif; ?>
		</label>
		<?php
		if ( $card ) {
			$was = isset( $old[ $id ] ) && is_scalar( $old[ $id ] ) ? (string) $old[ $id ] : '';
			chkm_render_card_input( $cards, 'cards[' . $id . ']', $was );
		}
		if ( $pick ) {
			chkm_render_room_pick( $rooms['rooms'], 'room_pick[' . $id . ']', (int) ( $rooms['suggest'][ $key ] ?? 0 ), isset( $old_rooms[ $id ] ) && is_scalar( $old_rooms[ $id ] ) ? absint( $old_rooms[ $id ] ) : 0 );
		}
		if ( $card || $pick ) {
			echo '</div>';
		}
	}
	echo '</div>';
}

/**
 * For staff, under a name: the person's allergy or medical alert, and their
 * private notes when the viewer may see medical notes.
 *
 * @param object|null $member  Member row, or null.
 * @param bool        $medical The viewer may see medical notes.
 */
function chkm_render_member_staff_info( $member, $medical ) {
	if ( ! $member ) {
		return;
	}
	if ( '' !== (string) ( $member->alerts ?? '' ) ) {
		echo '<span class="chkm-alert-tag">' . esc_html( $member->alerts ) . '</span>';
	}
	if ( $medical && '' !== (string) ( $member->notes ?? '' ) ) {
		echo '<span class="chkm-note chkm-notes">' . esc_html( $member->notes ) . '</span>';
	}
}

/**
 * Staff tap who drops off or picks up. Dropping off, any other name can be
 * typed; picking up, only the names the code works for can be chosen.
 *
 * @param int         $household_id Household id, for dropping off.
 * @param string      $typed        Name typed before, after an error.
 * @param bool        $required     Whether a name is needed.
 * @param array|null  $people       Picking up: from chkm_checkin_pickup_people().
 * @param int         $workspace_id Workspace id, for picking up.
 * @param object|null $share        The shared code that was scanned.
 * @param bool        $other_parent Offer a guest's other parent.
 */
function chkm_render_handover_choice( $household_id, $typed, $required, $people = null, $workspace_id = 0, $share = null, $other_parent = false ) {
	$pickup = null !== $people;
	$adults = $pickup ? $people : chkm_household_handover_adults( $household_id );
	$photos = chkm_photos_enabled();
	$verify = $pickup && ! $share && chkm_may_verify_pickup( $workspace_id );
	if ( $share ) {
		// The code is this person's only.
		$adults['parents'] = array();
		$adults['ask']     = array();
		$adults['pickup']  = array_filter(
			$adults['pickup'],
			function ( $adult ) use ( $share ) {
				return chkm_same_name( $share->name, $adult->name );
			}
		);
	}
	$listed = $adults['parents'] || $adults['pickup'];
	?>
	<fieldset class="chkm-fieldset chkm-handover">
		<legend><?php echo $pickup ? esc_html__( 'Who is picking up?', 'checkmate-checkin' ) : esc_html__( 'Who is dropping off?', 'checkmate-checkin' ); ?></legend>
		<?php if ( $adults['blocked'] ) : ?>
			<?php if ( $photos ) : ?>
				<div class="chkm-photo-row">
					<?php
					foreach ( $adults['blocked'] as $adult ) {
						chkm_render_photo( 'adult', $adult, $adult->name );
					}
					?>
				</div>
			<?php endif; ?>
			<p class="chkm-alert" role="alert">
				<?php
				$names = array();
				foreach ( $adults['blocked'] as $adult ) {
					$names[] = chkm_restriction_label( $adult );
				}
				/* translators: %s: names */
				echo esc_html( sprintf( __( 'Not allowed to pick up: %s', 'checkmate-checkin' ), implode( '; ', $names ) ) );
				?>
			</p>
		<?php endif; ?>
		<div class="chkm-members chkm-handover-adults">
			<?php foreach ( array( 'parents', 'pickup', 'ask' ) as $list ) : ?>
				<?php foreach ( $adults[ $list ] ?? array() as $adult ) : ?>
					<label class="chkm-check chkm-person-choice chkm-adult-choice">
						<input type="radio" name="signature_pick" value="<?php echo esc_attr( $adult->name ); ?>"<?php checked( (bool) $share ); ?><?php disabled( 'ask' === $list && ! $verify ); ?><?php echo $pickup ? ' required' : ''; ?>>
						<?php
						if ( $photos && ! empty( $adult->id ) ) {
							chkm_render_photo( 'adult', $adult, $adult->name );
						}
						?>
						<span class="chkm-name"><?php echo esc_html( $adult->name ); ?></span>
						<span class="chkm-tag"><?php echo esc_html( 'parents' === $list ? __( 'parent', 'checkmate-checkin' ) : ( '' !== (string) $adult->relationship ? $adult->relationship : __( 'may pick up', 'checkmate-checkin' ) ) ); ?></span>
						<?php if ( 'ask' === $list ) : ?>
							<span class="chkm-tag chkm-roster-waiting"><?php esc_html_e( 'needs a shared code or a coordinator', 'checkmate-checkin' ); ?></span>
						<?php endif; ?>
					</label>
				<?php endforeach; ?>
			<?php endforeach; ?>
			<?php if ( $other_parent ) : ?>
				<label class="chkm-check chkm-person-choice chkm-adult-choice"><input type="radio" name="signature_pick" value="other" required> <span class="chkm-name"><?php esc_html_e( 'Other parent or guardian…', 'checkmate-checkin' ); ?></span></label>
				<?php chkm_render_other_parent_fields( 'chkm-other-parent' ); ?>
			<?php endif; ?>
		</div>
		<?php if ( ! $pickup ) : ?>
			<label><span><?php echo $listed ? esc_html__( 'Someone else (name)', 'checkmate-checkin' ) : esc_html__( 'Name', 'checkmate-checkin' ); ?></span>
				<input type="text" name="signature" autocomplete="off" value="<?php echo esc_attr( $typed ); ?>"<?php echo $required && ! $listed ? ' required' : ''; ?>></label>
		<?php elseif ( ! $share ) : ?>
			<?php chkm_render_verify_pickup_tick( $adults['ask'], $workspace_id ); ?>
			<?php chkm_hint( __( 'This code works only for the names above. For anyone else, ask a parent to share a code with them, or ask a coordinator.', 'checkmate-checkin' ) ); ?>
		<?php endif; ?>
	</fieldset>
	<?php
}

/**
 * "Card 7".
 *
 * @param string $card Card number.
 * @return string
 */
function chkm_card_label( $card ) {
	/* translators: %s: card number */
	return sprintf( __( 'Card %s', 'checkmate-checkin' ), $card );
}

/**
 * The note under card number boxes.
 *
 * @param array|null $cards Card settings.
 */
function chkm_render_card_note( $cards ) {
	if ( $cards ) {
		echo '<p class="chkm-note chkm-card-note">' . esc_html__( 'Enter the number on the card the check-in table gave each child. Brothers and sisters can share one card: enter the same number.', 'checkmate-checkin' ) . '</p>';
	}
}

/**
 * After a code: the people it covers, to check in or out.
 *
 * @param object $event   Event row.
 * @param array  $session Session data.
 * @param array  $scope   Output of chkm_checkin_session_scope().
 * @param array  $old     Values typed before an error.
 */
function chkm_render_checkin_session( $event, array $session, array $scope, array $old ) {
	$pickup    = 'pickup' === $session['kind'];
	$share     = $scope['share'] ?? null;
	$need_code = false;
	$any_child = false;
	foreach ( $scope['open'] as $row ) {
		$need_code = $need_code || '' !== (string) $row->pickup_code;
	}
	foreach ( $scope['people'] as $person ) {
		$any_child = $any_child || 'child' === $person['member_type'];
	}
	$secure    = ! empty( $event->secure_checkout ) && ( $any_child || $need_code );
	$signature = isset( $old['signature'] ) && is_scalar( $old['signature'] ) ? (string) $old['signature'] : '';
	// Staff see each child's photo and alerts, and tap who hands them over.
	$staff   = chkm_is_attendant( $event );
	$medical = $staff && chkm_can_in_event( 'see_medical', $event );
	$hid     = 0;
	$details = array();
	if ( 'household' === $session['kind'] ) {
		$hid = (int) ( $session['household_id'] ?? 0 );
	} else {
		foreach ( $scope['people'] as $person ) {
			$hid = $hid ? $hid : (int) ( $person['household_id'] ?? 0 );
		}
		foreach ( $scope['open'] as $row ) {
			$hid = $hid ? $hid : (int) $row->household_id;
		}
	}
	if ( $staff ) {
		$ids = array();
		foreach ( $scope['people'] as $person ) {
			$ids[] = (int) ( $person['member_id'] ?? 0 );
		}
		foreach ( $scope['open'] as $row ) {
			$ids[] = (int) $row->member_id;
		}
		$found = chkm_get_members_by_ids( array_values( array_filter( $ids ) ) );
		foreach ( $scope['people'] as $key => $person ) {
			if ( ! empty( $person['member_id'] ) && isset( $found[ (int) $person['member_id'] ] ) ) {
				$details[ $key ] = $found[ (int) $person['member_id'] ];
			}
		}
		foreach ( $scope['open'] as $key => $row ) {
			if ( ! isset( $details[ $key ] ) && ! empty( $row->member_id ) && isset( $found[ (int) $row->member_id ] ) && $pickup ) {
				$details[ $key ] = $found[ (int) $row->member_id ];
			}
		}
	}
	$unverified = array();
	foreach ( $scope['open'] as $row ) {
		if ( 'waiting' === (string) ( $row->door_status ?? '' ) && chkm_door_required( $event ) ) {
			$unverified[] = (string) $row->member_name;
		}
	}
	// Staff who scanned a family's pass at a classroom door see first whether each child may go in.
	chkm_render_door_panel( $event, $session, $scope );
	if ( 'door' === $session['kind'] ) {
		// A door code only lets children in; pick-up needs the pickup code.
		echo '<p class="chkm-footer-links"><a href="' . esc_url( chkm_checkin_page_url( $event ) ) . '">' . esc_html__( 'Done', 'checkmate-checkin' ) . '</a></p>';
		return;
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-section">
		<?php chkm_checkin_form_fields( $event, 'chkm_checkin_session' ); ?>
		<input type="hidden" name="session" value="<?php echo esc_attr( $session['token'] ); ?>">
		<h2><?php echo esc_html( $scope['title'] ); ?></h2>
		<?php if ( $share ) : ?>
			<p class="chkm-shared-with-note">
				<?php
				if ( $staff ) {
					/* translators: %s: name of the person the code was shared with, and by whom */
					echo esc_html( sprintf( __( 'This pickup code was shared with %s. Make sure that is who is here.', 'checkmate-checkin' ), chkm_pickup_share_names( array( $share ) ) ) );
				} else {
					/* translators: %s: name of the person the code was shared with */
					echo esc_html( sprintf( __( 'This code is for %s. The check-out is recorded under that name.', 'checkmate-checkin' ), $share->name ) );
				}
				?>
			</p>
		<?php endif; ?>
		<?php if ( $pickup ) : ?>
			<p><?php esc_html_e( 'Choose who you are picking up.', 'checkmate-checkin' ); ?></p>
			<div class="chkm-members">
				<?php foreach ( $scope['open'] as $id => $row ) : ?>
					<label class="chkm-check chkm-person-choice is-here">
						<input type="checkbox" name="ids[]" value="<?php echo esc_attr( (string) $id ); ?>" checked>
						<?php
						if ( isset( $details[ $id ] ) && chkm_photos_enabled() ) {
							chkm_render_photo( 'member', $details[ $id ], $row->member_name );
						}
						?>
						<span class="chkm-name"><?php echo esc_html( $row->member_name ); ?></span>
						<?php chkm_render_member_staff_info( $details[ $id ] ?? null, $medical ); ?>
						<?php if ( '' !== (string) ( $row->card_number ?? '' ) ) : ?>
							<span class="chkm-tag chkm-card-tag"><?php echo esc_html( chkm_card_label( $row->card_number ) ); ?></span>
						<?php endif; ?>
					</label>
				<?php endforeach; ?>
			</div>
		<?php elseif ( ! $scope['people'] ) : ?>
			<p><?php esc_html_e( 'There is no one on this list yet.', 'checkmate-checkin' ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'Choose who is checking in or out.', 'checkmate-checkin' ); ?></p>
			<?php
			$cards    = chkm_event_card_settings( $event );
			$any_card = false;
			foreach ( $scope['people'] as $id => $person ) {
				$any_card = $any_card || ( 'child' === $person['member_type'] && ! isset( $scope['open'][ $id ] ) );
			}
			chkm_render_people_choices( $scope['people'], $scope['open'], 'session', $cards, chkm_posted_cards( $old ), $details, $medical, ! empty( $event->secure_checkout ) ? chkm_room_suggestions( $event, $scope['people'] ) : null, isset( $old['room_pick'] ) && is_array( $old['room_pick'] ) ? $old['room_pick'] : array() );
			chkm_render_card_note( $any_card ? $cards : null );
			?>
		<?php endif; ?>

		<?php if ( $staff && $pickup ) : ?>
			<?php chkm_render_handover_choice( $hid, '', true, chkm_checkin_pickup_people( reset( $scope['open'] ), chkm_get_active_pickup_shares( (int) $event->id ) ), (int) $event->workspace_id, $share, chkm_may_release_to_other_parent( reset( $scope['open'] ) ) ); ?>
		<?php elseif ( $staff && $hid && $scope['people'] ) : ?>
			<?php chkm_render_handover_choice( $hid, $signature, $secure ); ?>
		<?php elseif ( ! $share && ( $secure || $pickup ) ) : ?>
			<label><span><?php echo $pickup ? esc_html__( 'Who is picking up?', 'checkmate-checkin' ) : esc_html__( 'Your name', 'checkmate-checkin' ); ?></span>
				<input type="text" name="signature" autocomplete="name" value="<?php echo esc_attr( $signature ); ?>" <?php echo $pickup ? 'required' : ''; ?>></label>
			<?php
			if ( $pickup ) {
				chkm_hint( __( "Type your first and last name. The code works only for the children's parent, or for someone a parent shared a code with.", 'checkmate-checkin' ) );
			}
			?>
		<?php endif; ?>
		<?php if ( ! $pickup && $scope['people'] && count( $scope['open'] ) < count( $scope['people'] ) ) : ?>
			<?php chkm_render_parent_location_field( $event, $old, $staff ); ?>
			<?php chkm_render_screening_questions( $event, $old ); ?>
			<?php chkm_render_permission_slip( $event, $old, chkm_slip_children( $scope['people'], $scope['open'] ), $staff ? '' : $signature ); ?>
		<?php endif; ?>
		<?php if ( $need_code && ! $pickup ) : ?>
			<label><span><?php esc_html_e( 'Pickup code (to check children out)', 'checkmate-checkin' ); ?></span>
				<input type="text" name="pickup_code" class="chkm-code-input" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="8"></label>
			<?php
			if ( $staff ) {
				chkm_hint( __( 'This is the family\'s family pass, which checks children in only. To check out, scan the yellow pickup code on their My pass, or type it here.', 'checkmate-checkin' ) );
			}
			?>
		<?php endif; ?>

		<?php if ( $staff && $unverified && ( $pickup || $scope['open'] ) ) : ?>
			<p class="chkm-alert-tag chkm-door-warn">
				<?php
				/* translators: %s: names */
				echo esc_html( sprintf( __( 'Never verified at the door: %s. Make sure they were in class before you hand them over.', 'checkmate-checkin' ), implode( ', ', $unverified ) ) );
				?>
			</p>
		<?php endif; ?>
		<div class="chkm-actions">
			<?php if ( $pickup ) : ?>
				<button type="submit" name="do" value="check_out" class="chkm-button"><?php esc_html_e( 'Check out', 'checkmate-checkin' ); ?></button>
			<?php elseif ( $scope['people'] ) : ?>
				<button type="submit" name="do" value="check_in" class="chkm-button"><?php esc_html_e( 'Check in', 'checkmate-checkin' ); ?></button>
				<?php if ( $scope['open'] && ! chkm_checkin_only_kiosk() ) : ?>
					<button type="submit" name="do" value="check_out" class="chkm-button chkm-button-secondary"><?php esc_html_e( 'Check out', 'checkmate-checkin' ); ?></button>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<p class="chkm-footer-links"><a href="<?php echo esc_url( add_query_arg( 'chkm_end', 1, chkm_checkin_page_url( $event ) ) ); ?>"><?php esc_html_e( 'Not you? Start over', 'checkmate-checkin' ); ?></a></p>
	</form>
	<?php
}

/**
 * The "Picked up by" field of a check-out from "Who's here": a list of the
 * people the pickup code works for, the one who dropped the child off (or
 * else the first parent) already chosen, then those on the pickup list nobody
 * verified, and "Someone else" for a name to type where no code is needed.
 *
 * @param array  $adults       From chkm_checkin_pickup_people().
 * @param string $dropoff      Who checked the child in (the attendance signature).
 * @param int    $row_id       Check-in id, for unique field ids.
 * @param bool   $ask          Choose nobody beforehand: a parent shared the
 *                             pickup code, so staff must say who came.
 * @param int    $workspace_id Workspace id.
 * @param bool   $other_name   Offer "Someone else": no pickup code to match.
 * @param bool   $other_parent Offer a guest's other parent.
 */
function chkm_render_pickup_person( $adults, $dropoff, $row_id, $ask = false, $workspace_id = 0, $other_name = true, $other_parent = false ) {
	$choices = array_merge( $adults['parents'], $adults['pickup'] );
	if ( ! $choices && ! $adults['ask'] ) {
		?>
		<label><span><?php esc_html_e( 'Picked up by', 'checkmate-checkin' ); ?></span>
			<input type="text" name="signature" autocomplete="off"></label>
		<?php
		return;
	}
	$chosen  = '';
	$dropoff = strtolower( trim( $dropoff ) );
	foreach ( $choices as $adult ) {
		$name = strtolower( trim( (string) $adult->name ) );
		if ( '' !== $dropoff && '' !== $name && 0 === strpos( $dropoff, $name ) ) {
			$chosen = (string) $adult->name;
			break;
		}
	}
	// Dropped off by someone the code doesn't work for: staff say who came.
	$ask = $ask || ! $choices || ( '' === $chosen && chkm_match_pickup_person( $dropoff, $adults['ask'] ) );
	if ( $ask ) {
		$chosen = '';
	} elseif ( '' === $chosen ) {
		$chosen = (string) $choices[0]->name;
	}
	$select = 'chkm-pickup-pick-' . $row_id;
	$other  = 'chkm-pickup-other-' . $row_id;
	?>
	<div class="chkm-pickup-person" data-chkm-pickup-person>
		<label for="<?php echo esc_attr( $select ); ?>"><span><?php esc_html_e( 'Picked up by', 'checkmate-checkin' ); ?></span></label>
		<select id="<?php echo esc_attr( $select ); ?>" name="signature_pick" class="chkm-pickup-pick"<?php echo $ask ? ' required' : ''; ?>>
			<?php if ( $ask ) : ?>
				<option value=""><?php esc_html_e( 'Choose a name', 'checkmate-checkin' ); ?></option>
			<?php endif; ?>
			<?php
			$groups = array(
				'parents' => __( 'Parents', 'checkmate-checkin' ),
				'pickup'  => __( 'May pick up', 'checkmate-checkin' ),
				'ask'     => __( 'Need a shared code or a coordinator', 'checkmate-checkin' ),
			);
			?>
			<?php foreach ( $groups as $list => $group ) : ?>
				<?php if ( $adults[ $list ] ) : ?>
					<optgroup label="<?php echo esc_attr( $group ); ?>">
						<?php foreach ( $adults[ $list ] as $adult ) : ?>
							<?php $label = (string) $adult->name . ( 'parents' !== $list && '' !== (string) $adult->relationship ? ' (' . $adult->relationship . ')' : '' ); ?>
							<option value="<?php echo esc_attr( $adult->name ); ?>"<?php selected( (string) $adult->name, $chosen ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</optgroup>
				<?php endif; ?>
			<?php endforeach; ?>
			<?php if ( $other_name ) : ?>
				<option value="other"><?php esc_html_e( 'Someone else…', 'checkmate-checkin' ); ?></option>
			<?php elseif ( $other_parent ) : ?>
				<option value="other"><?php esc_html_e( 'Other parent or guardian…', 'checkmate-checkin' ); ?></option>
			<?php endif; ?>
		</select>
		<?php if ( $other_name ) : ?>
			<label class="chkm-pickup-other" for="<?php echo esc_attr( $other ); ?>"><span><?php esc_html_e( 'Someone else (name)', 'checkmate-checkin' ); ?></span>
				<input type="text" id="<?php echo esc_attr( $other ); ?>" name="signature" autocomplete="off"></label>
		<?php elseif ( $other_parent ) : ?>
			<?php chkm_render_other_parent_fields( $other ); ?>
		<?php endif; ?>
	</div>
	<?php
	chkm_render_verify_pickup_tick( $adults['ask'], $workspace_id );
}

/**
 * "Who's here": everyone checked in, with what staff need to hand children
 * over safely, and a check-out button for each.
 *
 * @param object $event Event row.
 */
function chkm_render_checkin_roster( $event ) {
	chkm_render_rollcall_banner( $event );
	$open     = chkm_get_open_checkins( $event->id );
	$counts   = chkm_event_attendance_counts( $event->id );
	$members  = chkm_get_members_by_ids( wp_list_pluck( $open, 'member_id' ) );
	$adults   = array();
	$homes    = array();
	$can_out  = chkm_can_in_event( 'check_out', $event );
	$contact  = chkm_can_in_event( 'see_contacts', $event );
	$medical  = chkm_can_in_event( 'see_medical', $event );
	$photos   = $can_out && chkm_photos_enabled();
	$can_take = $photos && ! chkm_emergency_only( (int) $event->workspace_id );
	$tz       = chkm_site_timezone();
	$blocked  = array();
	$shares   = $can_out ? chkm_pickup_shares_by_household( chkm_get_active_pickup_shares( (int) $event->id, $open ) ) : array();
	foreach ( $open as $row ) {
		$hid = (int) $row->household_id;
		if ( $hid && ! isset( $homes[ $hid ] ) ) {
			$homes[ $hid ]    = chkm_get_household( $hid );
			$adults[ $hid ]   = array();
			$blocked[ $hid ]  = array();
			foreach ( chkm_get_authorized_adults( $hid ) as $adult ) {
				if ( empty( $adult->blocked ) ) {
					$adults[ $hid ][] = $adult;
				} else {
					$blocked[ $hid ][] = $adult;
				}
			}
		}
	}
	$rooms     = array();
	$all_rooms = chkm_event_rooms( $event );
	foreach ( $all_rooms as $room ) {
		$rooms[ (int) $room->id ] = $room;
	}
	if ( $rooms ) {
		// Group by room, in the rooms' order, then people with no room.
		$order = array_flip( array_keys( $rooms ) );
		usort(
			$open,
			function ( $a, $b ) use ( $order ) {
				$ra  = isset( $order[ (int) $a->room_id ] ) ? $order[ (int) $a->room_id ] : PHP_INT_MAX;
				$rb  = isset( $order[ (int) $b->room_id ] ) ? $order[ (int) $b->room_id ] : PHP_INT_MAX;
				$cmp = $ra <=> $rb;
				return 0 !== $cmp ? $cmp : strcmp( (string) $a->created_at, (string) $b->created_at );
			}
		);
	}
	$limits = $rooms ? chkm_event_room_limits( $event ) : array();
	if ( $limits ) {
		// A role limited to some rooms sees only their children.
		$rooms = array_intersect_key( $rooms, array_flip( $limits ) );
		$open  = array_values(
			array_filter(
				$open,
				function ( $row ) use ( $rooms ) {
					return isset( $rooms[ (int) $row->room_id ] );
				}
			)
		);
	}
	$room_counts = chkm_room_counts( $open );
	$here_count  = count( $open );
	$overstays   = chkm_event_overstays( $event, $open );
	$room_staff  = $rooms ? chkm_room_staff_now( $event ) : array();
	// Coordinators see when an adult in a room has no current background check or training.
	$uncleared = $room_staff && ! empty( $event->workspace_id ) && is_user_logged_in() && chkm_can_in_event( 'manage_activities', $event ) ? chkm_clearance_problems( (int) $event->workspace_id, current_time( 'Y-m-d' ) ) : array();
	$ratios      = $rooms ? chkm_room_ratio_status( $rooms, $open, $room_staff ) : array();
	$me          = get_current_user_id();
	$can_join    = $me && ! chkm_acting_station();
	// Door check: children families checked in themselves, waiting for staff at the door.
	$door_check = chkm_event_door_check( $event );
	$door_room  = $door_check ? chkm_door_room( $event ) : null;
	$door_room  = $door_room ? (int) $door_room->id : 0;
	$waiting    = 0;
	foreach ( $open as $row ) {
		$waiting += 'waiting' === (string) $row->door_status ? 1 : 0;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a filter link.
	$only_waiting = $door_check && ! empty( $_GET['chkm_wait'] );
	if ( $only_waiting ) {
		$open = array_values(
			array_filter(
				$open,
				function ( $row ) {
					return 'waiting' === (string) $row->door_status;
				}
			)
		);
	}
	$can_message = $me && ! chkm_acting_station() && chkm_can_in_event( 'message_people', $event ) && chkm_messaging_on( (int) $event->workspace_id );
	$messaged    = $can_message ? chkm_parent_messages_for( (int) $event->workspace_id, wp_list_pluck( $open, 'id' ) ) : array();
	$threads     = $can_message ? chkm_conversations_for_rows( $event, $open ) : array();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which row to point at after a send.
	$just_sent = isset( $_GET['chkm_msg'] ) ? absint( $_GET['chkm_msg'] ) : 0;
	$cards     = chkm_event_card_settings( $event );
	$card_out  = $cards && $cards['checkout'];
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a search box.
	$find = $cards && isset( $_GET['chkm_card'] ) ? chkm_normalize_card_number( wp_unslash( $_GET['chkm_card'] ), $cards ) : '';
	$find = is_string( $find ) ? $find : '';
	if ( '' !== $find ) {
		$open = array_values(
			array_filter(
				$open,
				function ( $row ) use ( $find ) {
					return (string) $row->card_number === $find;
				}
			)
		);
	}
	$slip_sigs = '' !== chkm_event_slip( $event ) ? chkm_slip_signatures( $event, wp_list_pluck( $open, 'member_id' ) ) : null;
	?>
	<div class="chkm-section">
		<p><a href="<?php echo esc_url( chkm_checkin_page_url( $event ) ); ?>">&larr; <?php esc_html_e( 'Back to check-in', 'checkmate-checkin' ); ?></a></p>
		<?php
		chkm_render_take_photo_notice();
		if ( $can_message ) {
			chkm_render_roster_reply_notice( $event );
		}
		?>
		<?php if ( $can_out && $here_count ) : ?>
			<p><a class="chkm-button chkm-button-out" href="<?php echo esc_url( chkm_staff_checkout_list_url( $event ) ); ?>"><?php esc_html_e( 'Check out', 'checkmate-checkin' ); ?></a></p>
			<?php if ( chkm_may_room_checkout( $event ) ) : ?>
				<p class="chkm-chips"><a class="chkm-chip chkm-room-checkout-link" href="<?php echo esc_url( chkm_room_checkout_url( $event ) ); ?>"><?php echo $rooms ? esc_html__( 'Check out a whole room', 'checkmate-checkin' ) : esc_html__( 'Check out everyone', 'checkmate-checkin' ); ?></a></p>
			<?php endif; ?>
		<?php endif; ?>
		<h2>
			<?php
			/* translators: %d: people here now */
			echo esc_html( sprintf( __( "Who's here (%d)", 'checkmate-checkin' ), $here_count ) );
			?>
		</h2>
		<?php if ( $just_sent && isset( $messaged[ $just_sent ] ) ) : ?>
			<p class="<?php echo empty( $messaged[ $just_sent ]->d['ok'] ) ? 'chkm-alert' : 'chkm-ok'; ?>" role="status">
				<?php
				/* translators: 1: family, 2: how it arrived */
				echo esc_html( sprintf( __( 'Message to %1$s: %2$s.', 'checkmate-checkin' ), (string) ( $messaged[ $just_sent ]->d['family'] ?? '' ), (string) ( $messaged[ $just_sent ]->d['how'] ?? '' ) ) );
				?>
			</p>
			<?php
			foreach ( $open as $sent_row ) {
				if ( (int) $sent_row->id === $just_sent ) {
					chkm_render_text_from_phone_link( $event, $sent_row, $messaged[ $just_sent ] );
				}
			}
			?>
		<?php endif; ?>
		<p class="chkm-note">
			<?php
			/* translators: 1: check-ins, 2: check-outs */
			echo esc_html( sprintf( __( '%1$d check-ins and %2$d check-outs so far.', 'checkmate-checkin' ), $counts['check_in'], $counts['check_out'] ) );
			?>
		</p>
		<?php if ( $overstays ) : ?>
			<p class="chkm-alert chkm-overstay-summary" role="status">
				<?php
				/* translators: %d: children */
				echo esc_html( sprintf( _n( '%d child has been here too long. Look for the red "Too long" tag below.', '%d children have been here too long. Look for the red "Too long" tags below.', count( $overstays ), 'checkmate-checkin' ), count( $overstays ) ) );
				?>
			</p>
		<?php endif; ?>
		<?php if ( $rooms ) : ?>
			<?php if ( $limits ) : ?>
				<p class="chkm-note">
					<?php
					/* translators: %s: rooms */
					echo esc_html( sprintf( __( 'You see the children of your rooms: %s.', 'checkmate-checkin' ), implode( ', ', wp_list_pluck( $rooms, 'name' ) ) ) );
					?>
				</p>
			<?php endif; ?>
			<?php
			$room_line = array();
			foreach ( $rooms as $room ) {
				$room_line[] = $room->name . ' ' . (int) ( $room_counts[ (int) $room->id ] ?? 0 );
			}
			?>
			<details class="chkm-roster-rooms"<?php echo $limits ? ' open' : ''; ?>>
			<summary><span class="chkm-roster-rooms-label"><?php esc_html_e( 'Rooms', 'checkmate-checkin' ); ?></span> <?php echo esc_html( implode( ' · ', $room_line ) ); ?></summary>
			<ul class="chkm-room-counts">
				<?php foreach ( $rooms as $room ) : ?>
					<?php
					$n      = $room_counts[ (int) $room->id ] ?? 0;
					$status = $ratios[ (int) $room->id ];
					$in     = isset( $room_staff[ (int) $room->id ][ $me ] );
					$class  = trim( ( ! empty( $room->capacity ) && $n >= (int) $room->capacity ? 'chkm-full' : '' ) . ( $status['short'] ? ' chkm-short' : '' ) );
					?>
					<li class="<?php echo esc_attr( $class ); ?>">
						<strong><?php echo esc_html( $room->name ); ?></strong> <?php echo esc_html( ! empty( $room->capacity ) ? $n . ' / ' . $room->capacity : (string) $n ); ?>
						<?php if ( $status['staff'] || $status['needed'] || ! empty( $room->ratio ) || ! empty( $room->min_staff ) ) : ?>
							<span class="chkm-room-staff">
								<?php
								/* translators: 1: number of adults, 2: their names */
								echo esc_html( $status['staff'] ? sprintf( _n( '%1$d adult: %2$s', '%1$d adults: %2$s', count( $status['staff'] ), 'checkmate-checkin' ), count( $status['staff'] ), implode( ', ', $status['staff'] ) ) : __( 'No adults yet', 'checkmate-checkin' ) );
								?>
							</span>
						<?php endif; ?>
						<?php foreach ( array_intersect_key( $uncleared, $room_staff[ (int) $room->id ] ?? array() ) as $flag ) : ?>
							<span class="chkm-room-short chkm-room-uncleared">
								<?php echo esc_html( $flag['name'] . ': ' . chkm_clearance_problem_text( $flag['problems'] ) ); ?>
							</span>
						<?php endforeach; ?>
						<?php if ( $status['short'] ) : ?>
							<span class="chkm-room-short">
								<?php
								/* translators: %d: adults missing */
								echo esc_html( sprintf( _n( 'Needs %d more adult', 'Needs %d more adults', $status['short'], 'checkmate-checkin' ), $status['short'] ) );
								?>
							</span>
						<?php endif; ?>
						<?php if ( $can_join ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-room-join">
								<?php chkm_checkin_form_fields( $event, 'chkm_room_staff' ); ?>
								<input type="hidden" name="room_id" value="<?php echo esc_attr( $in ? '0' : (string) $room->id ); ?>">
								<button type="submit" class="chkm-chip<?php echo $in ? ' chkm-chip-on' : ''; ?>"><?php echo $in ? esc_html__( 'Leave room', 'checkmate-checkin' ) : esc_html__( "I'm in this room", 'checkmate-checkin' ); ?></button>
							</form>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( is_user_logged_in() && ! empty( $event->workspace_id ) ) : ?>
				<p class="chkm-chips"><a class="chkm-chip" href="
				<?php
				echo esc_url(
					chkm_app_url(
						array(
							's'  => 'classes',
							'ws' => (int) $event->workspace_id,
						)
					)
				);
				?>
																	"><?php esc_html_e( 'Class rosters', 'checkmate-checkin' ); ?></a></p>
			<?php endif; ?>
			</details>
		<?php endif; ?>
		<?php if ( $door_check ) : ?>
			<div class="chkm-door-bar">
				<?php chkm_render_door_done_notice(); ?>
				<?php chkm_render_door_room_picker( $event, $rooms, $door_room, $only_waiting ? array( 'waiting' => 1 ) : array() ); ?>
				<p class="chkm-chips">
					<a class="chkm-chip"<?php echo $only_waiting ? '' : ' aria-current="page"'; ?> href="<?php echo esc_url( chkm_staff_checkout_url( $event ) ); ?>"><?php esc_html_e( 'Everyone', 'checkmate-checkin' ); ?></a>
					<a class="chkm-chip chkm-door-waiting-chip"<?php echo $only_waiting ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( add_query_arg( 'chkm_wait', 1, chkm_staff_checkout_url( $event ) ) ); ?>">
						<?php
						/* translators: %d: children waiting for a door check */
						echo esc_html( sprintf( __( 'Not verified at the door (%d)', 'checkmate-checkin' ), $waiting ) );
						?>
					</a>
				</p>
			</div>
		<?php endif; ?>
		<?php if ( $cards ) : ?>
			<?php chkm_render_card_search( $event, $find, $card_out && $can_out ); ?>
		<?php endif; ?>
		<?php if ( ! $open && $only_waiting ) : ?>
			<p><?php esc_html_e( 'Everyone checked in has been verified at the door.', 'checkmate-checkin' ); ?></p>
		<?php elseif ( ! $open ) : ?>
			<p><?php echo '' !== $find ? esc_html( sprintf( /* translators: %s: card number */ __( 'No one here has card %s.', 'checkmate-checkin' ), $find ) ) : esc_html__( 'No one is checked in right now.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
		<?php if ( count( $open ) > 3 ) : ?>
			<label class="chkm-roster-find"><span class="screen-reader-text"><?php esc_html_e( 'Find a name', 'checkmate-checkin' ); ?></span>
				<input type="search" data-chkm-roster-find placeholder="<?php esc_attr_e( 'Find a name', 'checkmate-checkin' ); ?>" autocomplete="off" spellcheck="false"></label>
			<?php chkm_page_script( CHKM_URL . 'assets/roster-find.js?ver=' . CHKM_VERSION . '.' . (int) @filemtime( CHKM_DIR . 'assets/roster-find.js' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file just gets no time. ?>
		<?php endif; ?>
		<?php if ( $can_out && $open ) : ?>
			<?php chkm_page_script( CHKM_URL . 'assets/pickup-person.js?ver=' . CHKM_VERSION . '.' . (int) @filemtime( CHKM_DIR . 'assets/pickup-person.js' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file just gets no time. ?>
		<?php endif; ?>
		<?php $open_rows = '' !== $find || 1 === count( $open ); // A card search or a lone child: ready to check out. ?>
		<ul class="chkm-roster">
			<?php foreach ( $open as $row ) : ?>
				<?php
				$hid    = (int) $row->household_id;
				$member = ! empty( $row->member_id ) && isset( $members[ (int) $row->member_id ] ) ? $members[ (int) $row->member_id ] : null;
				$time   = new DateTime( $row->created_at, new DateTimeZone( 'UTC' ) );
				$time->setTimezone( $tz );
				?>
				<li class="chkm-roster-item<?php echo $hid && ! empty( $blocked[ $hid ] ) ? ' chkm-has-block' : ''; ?>">
					<details class="chkm-roster-row"<?php echo $open_rows ? ' open' : ''; ?>>
					<summary class="chkm-roster-head">
						<?php if ( $photos && $member ) : ?>
							<?php chkm_render_photo( 'member', $member, $row->member_name ); ?>
						<?php endif; ?>
						<span class="chkm-roster-name">
							<strong><?php echo esc_html( $row->member_name ); ?></strong>
							<span class="chkm-roster-sub">
								<?php if ( $rooms ) : ?>
									<span class="chkm-tag chkm-room-tag"><?php echo esc_html( isset( $rooms[ (int) $row->room_id ] ) ? $rooms[ (int) $row->room_id ]->name : __( 'No room', 'checkmate-checkin' ) ); ?></span>
								<?php elseif ( 'child' === $row->member_type ) : ?>
									<span class="chkm-tag"><?php esc_html_e( 'child', 'checkmate-checkin' ); ?></span>
								<?php endif; ?>
								<?php if ( '' !== (string) $row->card_number ) : ?>
									<span class="chkm-tag chkm-card-tag"><?php echo esc_html( chkm_card_label( $row->card_number ) ); ?></span>
								<?php endif; ?>
								<?php if ( $door_check && 'child' === $row->member_type && 'waiting' === (string) $row->door_status ) : ?>
									<span class="chkm-tag chkm-roster-waiting"><?php esc_html_e( 'Not verified', 'checkmate-checkin' ); ?></span>
								<?php endif; ?>
								<?php if ( $member && '' !== (string) $member->alerts ) : ?>
									<span class="chkm-tag chkm-roster-flag" title="<?php echo esc_attr( $member->alerts ); ?>"><?php echo esc_html( $member->alerts ); ?></span>
								<?php endif; ?>
								<?php if ( $hid && ! empty( $blocked[ $hid ] ) ) : ?>
									<span class="chkm-tag chkm-roster-flag"><?php esc_html_e( 'Pickup limits', 'checkmate-checkin' ); ?></span>
								<?php endif; ?>
								<?php if ( isset( $overstays[ (int) $row->id ] ) ) : ?>
									<span class="chkm-tag chkm-roster-flag chkm-overstay-tag" title="<?php echo esc_attr( $overstays[ (int) $row->id ]['text'] ); ?>"><?php esc_html_e( 'Too long', 'checkmate-checkin' ); ?></span>
								<?php endif; ?>
							</span>
						</span>
						<span class="chkm-time"><?php echo esc_html( wp_date( get_option( 'time_format' ), $time->getTimestamp(), $tz ) ); ?></span>
					</summary>
					<div class="chkm-roster-body">
					<?php if ( isset( $overstays[ (int) $row->id ] ) ) : ?>
						<p class="chkm-alert-tag chkm-overstay"><?php echo esc_html( $overstays[ (int) $row->id ]['text'] ); ?></p>
					<?php endif; ?>
					<?php if ( '' !== (string) ( $row->parent_location ?? '' ) ) : ?>
						<p class="chkm-parent-where">
							<?php
							/* translators: %s: where the parent said they would be */
							echo esc_html( sprintf( __( 'Parent will be: %s', 'checkmate-checkin' ), (string) $row->parent_location ) );
							?>
						</p>
					<?php endif; ?>
					<?php chkm_render_pickup_share_note( $shares[ $hid ] ?? array() ); ?>
					<?php if ( $door_check && 'child' === $row->member_type ) : ?>
						<p class="chkm-door-status"><?php chkm_render_door_tag( $row, $door_room, $rooms, ! chkm_door_required( $event ) ); ?></p>
					<?php endif; ?>
					<?php if ( $member && '' !== (string) $member->alerts ) : ?>
						<p class="chkm-alert-tag"><?php echo esc_html( $member->alerts ); ?></p>
					<?php endif; ?>
					<?php if ( $medical && '' !== chkm_screening_label( $row ) ) : ?>
						<p class="<?php echo 'override' === $row->screening ? 'chkm-alert-tag' : 'chkm-note'; ?> chkm-screening-result"><?php echo esc_html( chkm_screening_label( $row ) ); ?></p>
					<?php endif; ?>
					<?php if ( null !== $slip_sigs && 'child' === $row->member_type ) : ?>
						<?php $slip = chkm_slip_label( $row, $slip_sigs[ (int) $row->member_id ] ?? null ); ?>
						<p class="<?php echo $slip['missing'] ? 'chkm-alert-tag' : 'chkm-note'; ?> chkm-slip-result"><?php echo esc_html( $slip['text'] ); ?></p>
					<?php endif; ?>
					<?php if ( $hid && ! empty( $blocked[ $hid ] ) ) : ?>
						<?php if ( $photos ) : ?>
							<div class="chkm-photo-row">
								<?php foreach ( $blocked[ $hid ] as $adult ) : ?>
									<?php chkm_render_photo( 'adult', $adult, $adult->name ); ?>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
						<p class="chkm-alert" role="alert">
							<?php
							$names = array();
							foreach ( $blocked[ $hid ] as $adult ) {
								$names[] = chkm_restriction_label( $adult );
							}
							/* translators: %s: names */
							echo esc_html( sprintf( __( 'Not allowed to pick up: %s', 'checkmate-checkin' ), implode( '; ', $names ) ) );
							?>
						</p>
					<?php endif; ?>
					<?php if ( $can_take && $member && '' === (string) $member->photo && $hid ) : ?>
						<?php chkm_render_take_photo( $event, 'member', $member, (string) $row->member_name ); ?>
					<?php endif; ?>
					<details class="chkm-roster-more">
					<summary><?php esc_html_e( 'Details', 'checkmate-checkin' ); ?></summary>
					<dl class="chkm-roster-details">
						<?php if ( '' !== (string) $row->signature ) : ?>
							<dt><?php esc_html_e( 'Checked in by', 'checkmate-checkin' ); ?></dt>
							<dd><?php echo esc_html( $row->signature ); ?></dd>
						<?php endif; ?>
						<?php
						$phone = '' !== (string) $row->guest_phone ? (string) $row->guest_phone : ( $hid && $homes[ $hid ] ? (string) $homes[ $hid ]->phone : '' );
						if ( $contact && '' !== $phone ) :
							?>
							<dt><?php esc_html_e( 'Phone', 'checkmate-checkin' ); ?></dt>
							<dd><a href="tel:<?php echo esc_attr( $phone ); ?>"><?php echo esc_html( $phone ); ?></a></dd>
						<?php endif; ?>
						<?php if ( $medical && $member && '' !== (string) $member->notes ) : ?>
							<dt><?php esc_html_e( 'Notes', 'checkmate-checkin' ); ?></dt>
							<dd class="chkm-notes"><?php echo esc_html( $member->notes ); ?></dd>
						<?php endif; ?>
						<?php if ( $hid && ! empty( $adults[ $hid ] ) ) : ?>
							<dt><?php esc_html_e( 'May pick up', 'checkmate-checkin' ); ?></dt>
							<dd>
								<?php if ( $photos ) : ?>
									<span class="chkm-photo-row">
										<?php
										foreach ( $adults[ $hid ] as $adult ) {
											chkm_render_photo( 'adult', $adult, $adult->name );
										}
										?>
									</span>
								<?php endif; ?>
								<?php
								$list = array();
								foreach ( $adults[ $hid ] as $adult ) {
									$list[] = $adult->name . ( '' !== $adult->relationship ? ' (' . $adult->relationship . ')' : '' );
								}
								echo esc_html( implode( ', ', $list ) );
								?>
								<?php if ( $can_take ) : ?>
									<?php foreach ( $adults[ $hid ] as $adult ) : ?>
										<?php if ( '' === (string) $adult->photo ) : ?>
											<?php chkm_render_take_photo( $event, 'adult', $adult, (string) $adult->name ); ?>
										<?php endif; ?>
									<?php endforeach; ?>
								<?php endif; ?>
							</dd>
						<?php endif; ?>
					</dl>
					</details>
					<?php if ( $can_message ) : ?>
						<?php chkm_render_row_conversation( $threads[ (int) $row->id ] ?? null ); ?>
					<?php endif; ?>
					<div class="chkm-roster-actions">
					<?php if ( $door_check && 'waiting' === (string) $row->door_status ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-door-verify-form">
							<?php chkm_checkin_form_fields( $event, 'chkm_door_verify' ); ?>
							<input type="hidden" name="checkin_ids[]" value="<?php echo esc_attr( (string) $row->id ); ?>">
							<?php if ( $only_waiting ) : ?>
								<input type="hidden" name="waiting" value="1">
							<?php endif; ?>
							<button type="submit" class="chkm-button chkm-door-verify" aria-label="<?php esc_attr_e( 'Verify at the door', 'checkmate-checkin' ); ?>">&#10003; <?php esc_html_e( 'Verify', 'checkmate-checkin' ); ?></button>
						</form>
					<?php endif; ?>
					<?php if ( $can_out && '' === $find ) : ?>
						<a class="chkm-button chkm-button-out" href="<?php echo esc_url( chkm_staff_checkout_list_url( $event, $hid ? (string) $hid : 'g' . (int) $row->id ) ); ?>"><?php esc_html_e( 'Check out', 'checkmate-checkin' ); ?></a>
					<?php elseif ( $can_out ) : ?>
						<details class="chkm-roster-out-toggle">
						<summary class="chkm-button chkm-button-out"><?php esc_html_e( 'Check out', 'checkmate-checkin' ); ?></summary>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-roster-out">
							<?php chkm_checkin_form_fields( $event, 'chkm_checkin_staff' ); ?>
							<input type="hidden" name="checkin_id" value="<?php echo esc_attr( (string) $row->id ); ?>">
							<?php if ( 'waiting' === (string) $row->door_status ) : ?>
								<p class="chkm-alert-tag chkm-door-warn"><?php esc_html_e( 'This child was never verified at the door. Make sure they were in class before you hand them over.', 'checkmate-checkin' ); ?></p>
							<?php endif; ?>
							<?php chkm_render_pickup_person( chkm_checkin_pickup_people( $row, $shares[ $hid ] ?? array() ), (string) $row->signature, (int) $row->id, ! empty( $shares[ $hid ] ), (int) $event->workspace_id, '' === (string) $row->pickup_code, chkm_may_release_to_other_parent( $row ) ); ?>
							<?php $with_card = $card_out && '' !== (string) $row->card_number; ?>
							<?php if ( '' !== (string) $row->pickup_code || $with_card ) : ?>
								<label><span><?php echo '' === (string) $row->pickup_code ? esc_html__( 'Card number (optional)', 'checkmate-checkin' ) : ( $with_card ? esc_html__( 'Pickup code or card number', 'checkmate-checkin' ) : esc_html__( 'Pickup code', 'checkmate-checkin' ) ); ?></span>
									<input type="text" name="pickup_code" class="chkm-code-input" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="12" value="<?php echo esc_attr( $with_card && '' !== $find ? $find : '' ); ?>"></label>
							<?php endif; ?>
							<?php if ( '' !== (string) $row->pickup_code ) : ?>
								<label class="chkm-check"><input type="checkbox" name="override" value="1"> <?php esc_html_e( 'No code: I checked their photo ID', 'checkmate-checkin' ); ?></label>
							<?php endif; ?>
							<?php if ( $hid && ! empty( $blocked[ $hid ] ) ) : ?>
								<label class="chkm-check"><input type="checkbox" name="override_block" value="1"> <?php esc_html_e( 'The person picking up is not on the "not allowed" list (I checked their ID)', 'checkmate-checkin' ); ?></label>
							<?php endif; ?>
							<button type="submit" class="chkm-button chkm-button-out"><?php esc_html_e( 'Check out', 'checkmate-checkin' ); ?></button>
						</form>
						</details>
					<?php endif; ?>
					<?php if ( $can_message ) : ?>
						<?php chkm_render_parent_message( $event, $row, $messaged[ (int) $row->id ] ?? null, $just_sent === (int) $row->id ); ?>
					<?php endif; ?>
					</div>
					<?php if ( $cards && 'child' === $row->member_type ) : ?>
						<details class="chkm-card-set">
							<summary><?php echo '' !== (string) $row->card_number ? esc_html__( 'Change card number', 'checkmate-checkin' ) : esc_html__( 'Add card number', 'checkmate-checkin' ); ?></summary>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-inline">
								<?php chkm_checkin_form_fields( $event, 'chkm_checkin_card' ); ?>
								<input type="hidden" name="checkin_id" value="<?php echo esc_attr( (string) $row->id ); ?>">
								<?php chkm_render_card_input( array_merge( $cards, array( 'mode' => 'required' ) ), 'card', (string) $row->card_number ); ?>
								<button type="submit" class="chkm-button chkm-button-secondary"><?php esc_html_e( 'Save card', 'checkmate-checkin' ); ?></button>
							</form>
						</details>
					<?php endif; ?>
					<?php chkm_render_move_room( $event, $row, $all_rooms ); ?>
					</div>
					</details>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( $here_count && 'open' === $event->status ) : ?>
			<?php // At the bottom, away from the thumb: it messages every family here. ?>
			<?php chkm_render_alert_button( $event, 'chkm-roster-alert' ); ?>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Staff Check out: everyone here, one card per family (a guest on their own),
 * so brothers and sisters go home together. Staff open the family, tick who
 * is going home (all are ticked), say who is picking up, and check them out
 * in one go, as parents do on their own phone. The pickup code box (and
 * Scan) sits on top for a family showing their code.
 *
 * @param object $event Event row.
 */
function chkm_render_staff_checkout( $event ) {
	$open   = chkm_get_open_checkins( $event->id );
	$limits = chkm_event_room_limits( $event );
	if ( $limits ) {
		$open = array_values(
			array_filter(
				$open,
				function ( $row ) use ( $limits ) {
					return in_array( (int) $row->room_id, $limits, true );
				}
			)
		);
	}
	$rooms = array();
	foreach ( chkm_event_rooms( $event ) as $room ) {
		$rooms[ (int) $room->id ] = $room;
	}
	$members = chkm_get_members_by_ids( wp_list_pluck( $open, 'member_id' ) );
	$photos  = chkm_photos_enabled();
	$cards   = chkm_event_card_settings( $event );
	$card_ok = $cards && $cards['checkout'];
	$door    = chkm_event_door_check( $event );
	$shares  = chkm_pickup_shares_by_household( chkm_get_active_pickup_shares( (int) $event->id, $open ) );
	// One card per family, in the order they arrived; a guest is their own family.
	$families = array();
	foreach ( $open as $row ) {
		$key = (int) $row->household_id ? (string) (int) $row->household_id : 'g' . (int) $row->id;
		if ( ! isset( $families[ $key ] ) ) {
			$families[ $key ] = array(
				'household' => (int) $row->household_id ? chkm_get_household( (int) $row->household_id ) : null,
				'rows'      => array(),
			);
		}
		$families[ $key ]['rows'][] = $row;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which card to open.
	$want = isset( $_GET['chkm_family'] ) ? sanitize_key( wp_unslash( $_GET['chkm_family'] ) ) : '';
	?>
	<div class="chkm-section chkm-staff-checkout">
		<p><a href="<?php echo esc_url( chkm_checkin_page_url( $event ) ); ?>">&larr; <?php esc_html_e( 'Back to check-in', 'checkmate-checkin' ); ?></a></p>
		<?php chkm_render_checkout_code_box( $event, true ); ?>
		<h2>
			<?php
			/* translators: %d: families with someone here */
			echo esc_html( sprintf( _n( '%d family here', '%d families here', count( $families ), 'checkmate-checkin' ), count( $families ) ) );
			?>
		</h2>
		<?php if ( ! $families ) : ?>
			<p><?php esc_html_e( 'No one is checked in right now.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
		<?php if ( count( $families ) > 1 && chkm_may_room_checkout( $event ) ) : ?>
			<p class="chkm-chips"><a class="chkm-chip chkm-room-checkout-link" href="<?php echo esc_url( chkm_room_checkout_url( $event ) ); ?>"><?php echo $rooms ? esc_html__( 'Check out a whole room', 'checkmate-checkin' ) : esc_html__( 'Check out everyone', 'checkmate-checkin' ); ?></a></p>
		<?php endif; ?>
		<?php if ( count( $families ) > 3 ) : ?>
			<label class="chkm-roster-find"><span class="screen-reader-text"><?php esc_html_e( 'Find a name', 'checkmate-checkin' ); ?></span>
				<input type="search" data-chkm-roster-find placeholder="<?php esc_attr_e( 'Find a name', 'checkmate-checkin' ); ?>" autocomplete="off" spellcheck="false"></label>
			<?php chkm_page_script( CHKM_URL . 'assets/roster-find.js?ver=' . CHKM_VERSION . '.' . (int) @filemtime( CHKM_DIR . 'assets/roster-find.js' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file just gets no time. ?>
		<?php endif; ?>
		<?php chkm_page_script( CHKM_URL . 'assets/pickup-person.js?ver=' . CHKM_VERSION . '.' . (int) @filemtime( CHKM_DIR . 'assets/pickup-person.js' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file just gets no time. ?>
		<ul class="chkm-roster chkm-out-families">
			<?php foreach ( $families as $key => $family ) : ?>
				<?php
				$household = $family['household'];
				$rows      = $family['rows'];
				$hid       = $household ? (int) $household->id : 0;
				$blocked   = $hid ? chkm_blocked_pickup_names( $hid ) : array();
				$names     = wp_list_pluck( $rows, 'member_name' );
				$title     = $household && '' !== (string) $household->household_name ? (string) $household->household_name : implode( ', ', $names );
				$coded     = array_filter( wp_list_pluck( $rows, 'pickup_code' ), 'strlen' );
				$carded    = $card_ok && array_filter( wp_list_pluck( $rows, 'card_number' ), 'strlen' );
				$waiting   = $door && in_array( 'waiting', wp_list_pluck( $rows, 'door_status' ), true );
				$alerts    = array();
				foreach ( $rows as $row ) {
					$member = ! empty( $row->member_id ) && isset( $members[ (int) $row->member_id ] ) ? $members[ (int) $row->member_id ] : null;
					if ( $member && '' !== (string) $member->alerts ) {
						$alerts[] = $member->alerts;
					}
				}
				?>
				<li class="chkm-roster-item<?php echo $blocked ? ' chkm-has-block' : ''; ?>" id="chkm-out-<?php echo esc_attr( (string) $key ); ?>" data-chkm-find="<?php echo esc_attr( strtolower( $title . ' ' . implode( ' ', $names ) ) ); ?>">
					<details class="chkm-roster-row"<?php echo ( (string) $key === $want || 1 === count( $families ) ) ? ' open' : ''; ?>>
					<summary class="chkm-roster-head">
						<span class="chkm-roster-name">
							<strong><?php echo esc_html( $title ); ?></strong>
							<span class="chkm-roster-sub">
								<?php if ( $household ) : ?>
									<span class="chkm-out-kids"><?php echo esc_html( implode( ', ', $names ) ); ?></span>
								<?php endif; ?>
								<?php if ( $waiting ) : ?>
									<span class="chkm-tag chkm-roster-waiting"><?php esc_html_e( 'Not verified', 'checkmate-checkin' ); ?></span>
								<?php endif; ?>
								<?php if ( $blocked ) : ?>
									<span class="chkm-tag chkm-roster-flag"><?php esc_html_e( 'Pickup limits', 'checkmate-checkin' ); ?></span>
								<?php endif; ?>
							</span>
						</span>
						<span class="chkm-tile-count" aria-hidden="true"><?php echo (int) count( $rows ); ?></span>
					</summary>
					<div class="chkm-roster-body">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-roster-out chkm-family-out">
							<?php chkm_checkin_form_fields( $event, 'chkm_checkin_staff' ); ?>
							<input type="hidden" name="view" value="checkout">
							<input type="hidden" name="family" value="<?php echo esc_attr( (string) $key ); ?>">
							<p class="chkm-note"><?php esc_html_e( 'Tick who is going home.', 'checkmate-checkin' ); ?></p>
							<div class="chkm-members">
								<?php foreach ( $rows as $row ) : ?>
									<?php $member = ! empty( $row->member_id ) && isset( $members[ (int) $row->member_id ] ) ? $members[ (int) $row->member_id ] : null; ?>
									<label class="chkm-check chkm-person-choice is-here">
										<input type="checkbox" name="checkin_ids[]" value="<?php echo (int) $row->id; ?>" checked>
										<?php if ( $photos && $member ) : ?>
											<?php chkm_render_photo( 'member', $member, $row->member_name ); ?>
										<?php endif; ?>
										<span class="chkm-name"><?php echo esc_html( $row->member_name ); ?></span>
										<?php if ( isset( $rooms[ (int) $row->room_id ] ) ) : ?>
											<span class="chkm-tag chkm-room-tag"><?php echo esc_html( $rooms[ (int) $row->room_id ]->name ); ?></span>
										<?php endif; ?>
										<?php if ( '' !== (string) $row->card_number ) : ?>
											<span class="chkm-tag chkm-card-tag"><?php echo esc_html( chkm_card_label( $row->card_number ) ); ?></span>
										<?php endif; ?>
										<?php if ( $door && 'child' === $row->member_type && 'waiting' === (string) $row->door_status ) : ?>
											<span class="chkm-tag chkm-roster-waiting"><?php esc_html_e( 'Not verified', 'checkmate-checkin' ); ?></span>
										<?php endif; ?>
										<?php if ( $member && '' !== (string) $member->alerts ) : ?>
											<span class="chkm-tag chkm-roster-flag"><?php echo esc_html( $member->alerts ); ?></span>
										<?php endif; ?>
									</label>
								<?php endforeach; ?>
							</div>
							<?php if ( $waiting ) : ?>
								<p class="chkm-alert-tag chkm-door-warn"><?php esc_html_e( 'Not every child here was verified at the door. Make sure they were in class before you hand them over.', 'checkmate-checkin' ); ?></p>
							<?php endif; ?>
							<?php if ( $blocked ) : ?>
								<p class="chkm-alert" role="alert">
									<?php
									/* translators: %s: names */
									echo esc_html( sprintf( __( 'Not allowed to pick up: %s', 'checkmate-checkin' ), implode( '; ', chkm_restriction_labels( $hid ) ) ) );
									?>
								</p>
							<?php endif; ?>
							<?php chkm_render_pickup_share_note( $shares[ $hid ] ?? array() ); ?>
							<?php chkm_render_pickup_person( chkm_checkin_pickup_people( $rows[0], $shares[ $hid ] ?? array() ), (string) $rows[0]->signature, 'f' . $key, ! empty( $shares[ $hid ] ), (int) $event->workspace_id, ! $coded, chkm_may_release_to_other_parent( $rows[0] ) ); ?>
							<?php if ( $coded || $carded ) : ?>
								<label><span><?php echo ! $coded ? esc_html__( 'Card number (optional)', 'checkmate-checkin' ) : ( $carded ? esc_html__( 'Pickup code or card number', 'checkmate-checkin' ) : esc_html__( 'Pickup code', 'checkmate-checkin' ) ); ?></span>
									<input type="text" name="pickup_code" class="chkm-code-input" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="12"></label>
							<?php endif; ?>
							<?php if ( $coded ) : ?>
								<label class="chkm-check"><input type="checkbox" name="override" value="1"> <?php esc_html_e( 'No code: I checked their photo ID', 'checkmate-checkin' ); ?></label>
							<?php endif; ?>
							<?php if ( $blocked ) : ?>
								<label class="chkm-check"><input type="checkbox" name="override_block" value="1"> <?php esc_html_e( 'The person picking up is not on the "not allowed" list (I checked their ID)', 'checkmate-checkin' ); ?></label>
							<?php endif; ?>
							<div class="chkm-actions">
								<button type="submit" class="chkm-button chkm-button-out"><?php esc_html_e( 'Check out', 'checkmate-checkin' ); ?></button>
							</div>
						</form>
					</div>
					</details>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="chkm-footer-links"><a href="<?php echo esc_url( chkm_staff_checkout_url( $event ) ); ?>"><?php esc_html_e( "Who's here", 'checkmate-checkin' ); ?></a></p>
	</div>
	<?php
}

/**
 * The "Find by card" box at the top of "Who's here": a child's card number
 * shows only the children holding that card, ready to check out.
 *
 * @param object $event    Event row.
 * @param string $find     Card number searched for ('' for none).
 * @param bool   $checkout Staff can check out with the card.
 */
function chkm_render_card_search( $event, $find, $checkout ) {
	$url   = add_query_arg( 'chkm_view', 'roster', chkm_checkin_page_url( $event ) );
	$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
	parse_str( $query, $args );
	$base = strtok( $url, '?' );
	?>
	<form method="get" action="<?php echo esc_url( $base ); ?>" class="chkm-form chkm-card-search" role="search">
		<?php foreach ( $args as $key => $value ) : ?>
			<?php if ( is_scalar( $value ) && 'chkm_card' !== $key ) : ?>
				<input type="hidden" name="<?php echo esc_attr( (string) $key ); ?>" value="<?php echo esc_attr( (string) $value ); ?>">
			<?php endif; ?>
		<?php endforeach; ?>
		<label><span><?php echo $checkout ? esc_html__( 'Check out by card: type the card number', 'checkmate-checkin' ) : esc_html__( 'Find by card number', 'checkmate-checkin' ); ?></span>
			<input type="search" name="chkm_card" class="chkm-card-input" value="<?php echo esc_attr( $find ); ?>" autocomplete="off" spellcheck="false" autocapitalize="characters"></label>
		<button type="submit" class="chkm-button chkm-button-secondary"><?php esc_html_e( 'Find', 'checkmate-checkin' ); ?></button>
		<?php if ( '' !== $find ) : ?>
			<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Show everyone', 'checkmate-checkin' ); ?></a>
		<?php endif; ?>
	</form>
	<?php
}

// ---------------------------------------------------------------------------
// My household
// ---------------------------------------------------------------------------

add_action( 'admin_post_chkm_household', 'chkm_handle_household' );
/** Form handler: a signed-in person keeps their household, members and authorized adults. */
function chkm_handle_household() {
	check_admin_referer( 'chkm_household' );
	$user      = wp_get_current_user();
	$post      = wp_unslash( $_POST );
	$back      = wp_validate_redirect( (string) ( $post['return'] ?? '' ), home_url( '/' ) );
	$back      = remove_query_arg( array( 'chkm_hh', 'chkm_form' ), $back );
	$done      = function ( $notice ) use ( $back ) {
		wp_safe_redirect( add_query_arg( 'chkm_hh', $notice, $back ) . '#chkm-household' );
		exit;
	};
	$op        = sanitize_key( (string) ( $post['op'] ?? '' ) );
	$household = chkm_get_household_for_user( $user->ID );

	if ( 'create' === $op ) {
		if ( ! $household ) {
			chkm_create_household(
				array(
					'household_name' => '' !== trim( (string) ( $post['household_name'] ?? '' ) ) ? $post['household_name'] : sprintf( /* translators: %s: person's name */ __( '%s household', 'checkmate-checkin' ), '' !== $user->last_name ? $user->last_name : $user->display_name ),
					'owner_user_id'  => $user->ID,
					'email'          => $user->user_email,
				)
			);
		}
		$done( 'created' );
	}
	if ( ! $household ) {
		$done( 'none' );
	}
	switch ( $op ) {
		case 'details':
			chkm_update_household(
				$household->id,
				array(
					'household_name' => (string) ( $post['household_name'] ?? '' ),
					'email'          => (string) ( $post['email'] ?? '' ),
					'phone'          => (string) ( $post['phone'] ?? '' ),
					'contact_method' => (string) ( $post['contact_method'] ?? 'email' ),
				)
			);
			chkm_text_record_consent( (string) ( $post['phone'] ?? '' ), 'household' );
			$done( 'saved' );
			break;
		case 'new_code':
			if ( chkm_regenerate_household_code( $household->id ) ) {
				chkm_family_code_changed( (int) $household->id, 'family' );
			}
			$done( 'new_code' );
			break;
		case 'add_member':
			$first = mb_substr( trim( sanitize_text_field( (string) ( $post['first_name'] ?? '' ) ) ), 0, 100 );
			if ( '' === $first ) {
				$done( 'need_name' );
			}
			if ( chkm_birthdate_problem( $post['birthdate'] ?? '', chkm_site_today() ) ) {
				$done( 'bad_birthdate' );
			}
			$id = chkm_add_household_member(
				$household->id,
				array(
					'first_name'  => $first,
					'last_name'   => mb_substr( trim( sanitize_text_field( (string) ( $post['last_name'] ?? '' ) ) ), 0, 100 ),
					'member_type' => (string) ( $post['member_type'] ?? 'child' ),
				)
			);
			if ( $id ) {
				chkm_update_household_member( $id, chkm_posted_member_details( $post ) );
			}
			$done( 'member_added' );
			break;
		case 'update_member':
		case 'remove_member':
			$member = chkm_get_member( absint( $post['member_id'] ?? 0 ) );
			if ( ! $member || (int) $member->household_id !== (int) $household->id ) {
				$done( 'none' );
			}
			if ( 'remove_member' === $op ) {
				chkm_remove_household_member( $member->id );
				$done( 'member_removed' );
			}
			if ( chkm_birthdate_problem( $post['birthdate'] ?? '', chkm_site_today() ) ) {
				$done( 'bad_birthdate' );
			}
			chkm_update_household_member(
				$member->id,
				array(
					'first_name'  => (string) ( $post['first_name'] ?? '' ),
					'last_name'   => (string) ( $post['last_name'] ?? '' ),
					'member_type' => (string) ( $post['member_type'] ?? '' ),
				) + chkm_posted_member_details( $post )
			);
			$done( 'saved' );
			break;
		case 'add_adult':
			$email   = sanitize_email( (string) ( $post['email'] ?? '' ) );
			$account = '' !== $email ? get_user_by( 'email', $email ) : false;
			// Whether the email has an account is never shown, so the form can't be used to find accounts.
			// With no account yet, the email is kept and the row is linked once they confirm that address.
			$id = chkm_add_authorized_adult(
				$household->id,
				array(
					'name'         => (string) ( $post['name'] ?? '' ),
					'phone'        => (string) ( $post['phone'] ?? '' ),
					'relationship' => (string) ( $post['relationship'] ?? '' ),
					'user_id'      => $account && (int) $account->ID !== (int) $user->ID ? $account->ID : 0,
					'email'        => $account ? '' : $email,
				)
			);
			$done( $id ? 'adult_added' : 'need_name' );
			break;
		case 'add_blocked':
			$id = chkm_request_restriction( (int) $household->id, (string) ( $post['name'] ?? '' ), (string) ( $post['relationship'] ?? '' ), (string) ( $post['block_note'] ?? '' ) );
			$done( $id ? 'restriction_asked' : 'need_name' );
			break;
		case 'remove_adult':
			$adult_id = absint( $post['adult_id'] ?? 0 );
			foreach ( chkm_get_coparents( $household->id ) as $row ) {
				if ( (int) $row->id === $adult_id ) {
					$done( 'none' ); // Co-parents are removed with remove_parent, by the owner.
				}
			}
			$adult = chkm_get_authorized_adult( $adult_id );
			if ( $adult && (int) $adult->household_id === (int) $household->id && ! empty( $adult->blocked ) ) {
				// Restrictions belong to staff: a parent may only withdraw their own request.
				if ( ! chkm_may_withdraw_restriction( $adult, $user->ID ) ) {
					$done( 'restriction_staff' );
				}
				chkm_remove_restriction( $adult, 'restriction_withdrawn' );
				$done( 'restriction_withdrawn' );
			}
			chkm_remove_authorized_adult( $household->id, $adult_id );
			$done( 'adult_removed' );
			break;
		case 'invite_home':
			$ids  = isset( $post['member_ids'] ) && is_array( $post['member_ids'] ) ? array_map( 'absint', $post['member_ids'] ) : array();
			$sent = chkm_invite_second_home( $household, (string) ( $post['email'] ?? '' ), $ids );
			$done( 'sent' === $sent ? 'home_invite_sent' : ( 'self' === $sent ? 'invite_self' : ( 'no_children' === $sent ? 'home_no_children' : 'bad_email' ) ) );
			break;
		case 'stop_home':
			$done( chkm_stop_second_home( absint( $post['member_id'] ?? 0 ), (int) $household->id, absint( $post['other_id'] ?? 0 ) ) ? 'home_stopped' : 'none' );
			break;
		case 'invite_parent':
			$sent = chkm_invite_coparent( $household, (string) ( $post['email'] ?? '' ) );
			$done( 'sent' === $sent ? 'invite_sent' : ( 'self' === $sent ? 'invite_self' : 'bad_email' ) );
			break;
		case 'cancel_invite':
			chkm_revoke_household_invite( $household->id, absint( $post['invite_id'] ?? 0 ) );
			$done( 'invite_cancelled' );
			break;
		case 'remove_parent':
			if ( 'owner' !== chkm_household_role( $household, $user->ID ) ) {
				$done( 'none' );
			}
			$done( chkm_remove_coparent( $household, absint( $post['adult_id'] ?? 0 ) ) ? 'parent_removed' : 'none' );
			break;
		case 'leave':
			$left = chkm_leave_household( $household, $user->ID );
			$done( 'left' === $left ? 'left' : 'only_parent' );
			break;
	}
	$done( 'none' );
}

add_shortcode( 'checkmate_household', 'chkm_household_shortcode' );
/**
 * [checkmate_household]: "My household" on any page.
 *
 * @return string
 */
function chkm_household_shortcode() {
	wp_enqueue_style( 'chkm-register', CHKM_URL . 'assets/register.css', array(), CHKM_VERSION );
	wp_enqueue_style( 'chkm-checkin-parts', CHKM_URL . 'assets/checkin-parts.css', array( 'chkm-register' ), CHKM_VERSION );
	chkm_enqueue_ui_css();
	ob_start();
	echo '<div class="chkm-embed">';
	chkm_render_household_manager( get_permalink() ? get_permalink() : home_url( '/' ) );
	echo '</div>';
	return (string) ob_get_clean();
}

/**
 * "My household": the family code, contact details, people, and who else
 * may pick up the children.
 *
 * @param string $return_url URL of the page it is on.
 */
function chkm_render_household_manager( $return_url ) {
	$user = wp_get_current_user();
	echo '<div class="chkm-household" id="chkm-household">';
	if ( ! $user->exists() ) {
		echo '<p>' . esc_html__( 'Sign in to keep your household and check everyone in with one tap.', 'checkmate-checkin' ) . '</p>';
		echo '<p><a class="chkm-button" href="' . esc_url( chkm_signin_url( $return_url ) ) . '">' . esc_html__( 'Sign in', 'checkmate-checkin' ) . '</a></p></div>';
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice flag.
	$notice  = isset( $_GET['chkm_hh'] ) ? sanitize_key( wp_unslash( $_GET['chkm_hh'] ) ) : '';
	$notices = array(
		'created'          => __( 'Your household is set up. Now add your children, and anyone else who comes with you.', 'checkmate-checkin' ),
		'saved'            => __( 'Saved.', 'checkmate-checkin' ),
		'new_code'         => __( 'Your household has a new code. The old one no longer works.', 'checkmate-checkin' ),
		'member_added'     => __( 'Added.', 'checkmate-checkin' ),
		'member_removed'   => __( 'Removed from your household.', 'checkmate-checkin' ),
		'adult_added'      => __( 'Added. Staff will see this person as allowed to pick up your children.', 'checkmate-checkin' ),
		'adult_removed'    => __( 'Removed.', 'checkmate-checkin' ),
		'restriction_asked'     => __( 'Added. Staff will not hand your children to this person, and a coordinator will review it. Your household\'s other parents and the coordinators were told.', 'checkmate-checkin' ),
		'restriction_withdrawn' => __( 'Withdrawn. Your household\'s other parents and the coordinators were told.', 'checkmate-checkin' ),
		'home_invite_sent'      => __( 'Invite sent. Once the other parent accepts, the children are in both households.', 'checkmate-checkin' ),
		'home_no_children'      => __( 'Tick at least one child to share.', 'checkmate-checkin' ),
		'home_stopped'          => __( 'Stopped. The children are no longer shared, and the other household was told.', 'checkmate-checkin' ),
		'restriction_staff'     => __( 'Only a coordinator can take someone off this list. Ask them at the welcome desk.', 'checkmate-checkin' ),
		'need_name'        => __( 'Enter a name.', 'checkmate-checkin' ),
		'bad_birthdate'    => __( 'Nothing was saved: choose the month, day and year of the date of birth (a date that has passed), or leave all three empty.', 'checkmate-checkin' ),
		'photo_saved'      => __( 'Photo saved.', 'checkmate-checkin' ),
		'photo_removed'    => __( 'Photo removed.', 'checkmate-checkin' ),
		'photo_failed'     => __( 'That photo could not be used. Choose a JPEG, PNG or WebP photo of 10 MB or less.', 'checkmate-checkin' ),
		'invite_sent'      => __( 'Invite sent. They join when they open the link and sign in, or create their account, with that email address.', 'checkmate-checkin' ),
		'invite_self'      => __( 'That person already keeps this household.', 'checkmate-checkin' ),
		'bad_email'        => __( 'Enter a valid email address.', 'checkmate-checkin' ),
		'invite_cancelled' => __( 'Invite cancelled. Its link no longer works.', 'checkmate-checkin' ),
		'parent_removed'   => __( 'Removed. They can no longer see or edit your household.', 'checkmate-checkin' ),
		'left'             => __( 'You left the household. Its people are no longer on your account.', 'checkmate-checkin' ),
		'only_parent'      => __( 'You are the only parent keeping this household, so you can\'t leave it. Invite another parent first.', 'checkmate-checkin' ),
	);
	if ( isset( $notices[ $notice ] ) ) {
		$class = in_array( $notice, array( 'need_name', 'bad_birthdate', 'photo_failed', 'invite_self', 'bad_email', 'only_parent' ), true ) ? 'chkm-alert' : 'chkm-ok';
		echo '<p class="' . esc_attr( $class ) . '" role="status">' . esc_html( $notices[ $notice ] ) . '</p>';
	}
	$household = chkm_get_household_for_user( $user->ID );
	$form      = function ( $op, $extra = '' ) use ( $return_url ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="chkm-form ' . esc_attr( $extra ) . '">';
		echo '<input type="hidden" name="action" value="chkm_household">';
		echo '<input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
		echo '<input type="hidden" name="return" value="' . esc_url( $return_url ) . '">';
		wp_nonce_field( 'chkm_household' );
	};
	if ( ! $household ) {
		?>
		<h2><?php esc_html_e( 'My household', 'checkmate-checkin' ); ?></h2>
		<p><?php esc_html_e( 'Set up your household once: add your children and anyone else who comes with you, and who may pick the children up.', 'checkmate-checkin' ); ?></p>
		<?php $form( 'create' ); ?>
			<label><span><?php esc_html_e( 'Household name', 'checkmate-checkin' ); ?></span>
				<input type="text" name="household_name" value="<?php echo esc_attr( sprintf( /* translators: %s: person's name */ __( '%s household', 'checkmate-checkin' ), $user->last_name ? $user->last_name : $user->display_name ) ); ?>"></label>
			<button type="submit" class="chkm-button"><?php esc_html_e( 'Set up my household', 'checkmate-checkin' ); ?></button>
		</form>
		</div>
		<?php
		return;
	}
	$members = chkm_get_household_members( $household->id );
	$adults  = array();
	$blocked = array();
	foreach ( chkm_get_authorized_adults( $household->id ) as $adult ) {
		if ( ! empty( $adult->co_parent ) && empty( $adult->blocked ) ) {
			continue; // Listed under Parents.
		}
		if ( empty( $adult->blocked ) ) {
			$adults[] = $adult;
		} else {
			$blocked[] = $adult;
		}
	}
	$texts = chkm_can_send_texts();
	// The people come first while there are none: adding the children is the first thing to do.
	ob_start();
	?>
	<section class="chkm-panel">
	<h3><?php esc_html_e( 'People', 'checkmate-checkin' ); ?></h3>
	<?php if ( ! $members ) : ?>
		<p class="chkm-note"><?php esc_html_e( 'No one yet.', 'checkmate-checkin' ); ?></p>
	<?php endif; ?>
	<?php foreach ( $members as $member ) : ?>
		<details class="chkm-member-edit">
			<summary>
				<?php echo esc_html( chkm_person_name( $member->first_name, $member->last_name ) ); ?>
				<span class="chkm-tag"><?php echo 'child' === $member->member_type ? esc_html__( 'child', 'checkmate-checkin' ) : esc_html__( 'adult', 'checkmate-checkin' ); ?></span>
			</summary>
			<?php $form( 'update_member' ); ?>
				<input type="hidden" name="member_id" value="<?php echo esc_attr( (string) $member->id ); ?>">
				<div class="chkm-person">
					<label><span><?php esc_html_e( 'First name', 'checkmate-checkin' ); ?></span><input type="text" name="first_name" required value="<?php echo esc_attr( $member->first_name ); ?>"></label>
					<label><span><?php esc_html_e( 'Last name', 'checkmate-checkin' ); ?></span><input type="text" name="last_name" value="<?php echo esc_attr( $member->last_name ); ?>"></label>
				</div>
				<?php chkm_render_member_type_choice( $member->member_type ); ?>
				<?php chkm_render_member_details_fields( $member ); ?>
				<button type="submit" class="chkm-button chkm-button-secondary"><?php esc_html_e( 'Save', 'checkmate-checkin' ); ?></button>
			</form>
			<?php $form( 'remove_member', 'chkm-inline' ); ?>
				<input type="hidden" name="member_id" value="<?php echo esc_attr( (string) $member->id ); ?>">
				<button type="submit" class="chkm-small-button chkm-danger" onclick="return window.confirm(this.getAttribute('data-confirm'));" data-confirm="<?php esc_attr_e( 'Remove this person from your household?', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></button>
			</form>
			<?php chkm_render_photo_form( 'member', $member, chkm_person_name( $member->first_name, $member->last_name ), $return_url ); ?>
		</details>
	<?php endforeach; ?>
	<details class="chkm-add" id="chkm-add-person" <?php echo $members ? '' : 'open'; ?>>
		<summary><?php esc_html_e( '+ Add a person', 'checkmate-checkin' ); ?></summary>
		<?php $form( 'add_member' ); ?>
			<div class="chkm-person">
				<label><span><?php esc_html_e( 'First name', 'checkmate-checkin' ); ?></span><input type="text" name="first_name" required></label>
				<label><span><?php esc_html_e( 'Last name', 'checkmate-checkin' ); ?></span><input type="text" name="last_name" value="<?php echo esc_attr( $user->last_name ); ?>"></label>
			</div>
			<?php chkm_render_member_type_choice( 'child' ); ?>
			<?php chkm_render_member_details_fields( null ); ?>
			<button type="submit" class="chkm-button"><?php esc_html_e( 'Add', 'checkmate-checkin' ); ?></button>
		</form>
	</details>

	</section>
	<?php
	$people_panel = (string) ob_get_clean();
	?>
	<h2><?php echo esc_html( '' !== $household->household_name ? $household->household_name : __( 'My household', 'checkmate-checkin' ) ); ?></h2>

	<?php
	if ( ! $members ) {
		echo $people_panel; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with escaping.
	}
	?>
	<div class="chkm-status chkm-household-code chkm-panel">
		<p class="chkm-code-label"><?php esc_html_e( 'Family code', 'checkmate-checkin' ); ?></p>
		<p class="chkm-code"><?php echo esc_html( $household->household_code ); ?></p>
		<?php chkm_hint( __( 'Type this at check-in when you are not signed in. Share it only with people you trust to check your household in.', 'checkmate-checkin' ) ); ?>
		<?php $form( 'new_code', 'chkm-inline' ); ?>
			<button type="submit" class="chkm-small-button" onclick="return window.confirm(this.getAttribute('data-confirm'));" data-confirm="<?php esc_attr_e( 'Make a new family code? The old one stops working, and your family\'s other parents get the new code by email.', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Make a new code', 'checkmate-checkin' ); ?></button>
		</form>
	</div>

	<section class="chkm-panel">
	<?php chkm_render_household_parents( $household, $user, $form ); ?>
	</section>

	<?php
	if ( $members ) {
		echo $people_panel; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with escaping.
	}
	chkm_render_second_homes_panel( $household, $members, chkm_shared_members( (int) $household->id ), $form );
	?>

	<section class="chkm-panel">
	<?php chkm_heading_hint( __( 'Who else may pick up the children', 'checkmate-checkin' ), __( 'Staff see this list at check-out. Being on it is not enough to pick up: share a pickup code with them on the day, or ask a coordinator to check their ID and verify them once. Enter the email someone signs in with (or will sign up with) and they can also check your children in from their own phone, and out once verified. To share editing the household, invite them as a parent above instead.', 'checkmate-checkin' ) ); ?>
	<?php if ( $adults ) : ?>
		<ul class="chkm-adults">
			<?php foreach ( $adults as $adult ) : ?>
				<li>
					<span>
						<strong><?php echo esc_html( $adult->name ); ?></strong>
						<?php echo esc_html( implode( ' · ', array_filter( array( $adult->relationship, $adult->phone ) ) ) ); ?>
						<span class="chkm-tag"><?php echo chkm_pickup_verified_workspaces( $adult ) ? esc_html__( 'verified by a coordinator', 'checkmate-checkin' ) : esc_html__( 'needs a code you share', 'checkmate-checkin' ); ?></span>
					</span>
					<?php $form( 'remove_adult', 'chkm-inline' ); ?>
						<input type="hidden" name="adult_id" value="<?php echo esc_attr( (string) $adult->id ); ?>">
						<button type="submit" class="chkm-small-button chkm-danger"><?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></button>
					</form>
					<?php chkm_render_photo_form( 'adult', $adult, $adult->name, $return_url ); ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<details class="chkm-add">
		<summary><?php esc_html_e( '+ Add someone who may pick up', 'checkmate-checkin' ); ?></summary>
		<?php $form( 'add_adult' ); ?>
			<label><span><?php esc_html_e( 'Name', 'checkmate-checkin' ); ?></span><input type="text" name="name" required></label>
			<label><span><?php esc_html_e( 'Relationship', 'checkmate-checkin' ); ?></span><input type="text" name="relationship" placeholder="<?php esc_attr_e( 'Grandparent, neighbor…', 'checkmate-checkin' ); ?>"></label>
			<label><span><?php esc_html_e( 'Mobile phone', 'checkmate-checkin' ); ?></span><input type="tel" name="phone" inputmode="tel"></label>
			<label><span><?php esc_html_e( 'Their account email (optional)', 'checkmate-checkin' ); ?></span><input type="email" name="email" inputmode="email"></label>
			<button type="submit" class="chkm-button"><?php esc_html_e( 'Add', 'checkmate-checkin' ); ?></button>
		</form>
	</details>

	</section>

	<section class="chkm-panel chkm-panel-warn">
	<?php chkm_heading_hint( __( 'Not allowed to pick up', 'checkmate-checkin' ), __( 'For a custody order or anyone else who must never collect your children. Staff will not hand your children to them. A coordinator reviews each name, your household\'s other parents are told, and only a coordinator can take a name off.', 'checkmate-checkin' ) ); ?>
	<?php if ( $blocked ) : ?>
		<ul class="chkm-adults chkm-blocked">
			<?php foreach ( $blocked as $adult ) : ?>
				<li>
					<span>
						<strong><?php echo esc_html( $adult->name ); ?></strong>
						<?php echo esc_html( $adult->relationship ); ?>
						<small class="chkm-hint"><?php echo chkm_restriction_confirmed( $adult ) ? esc_html__( 'Confirmed by a coordinator', 'checkmate-checkin' ) : esc_html__( 'Waiting for a coordinator to review', 'checkmate-checkin' ); ?></small>
					</span>
					<?php if ( chkm_may_withdraw_restriction( $adult, get_current_user_id() ) ) : ?>
						<?php $form( 'remove_adult', 'chkm-inline' ); ?>
							<input type="hidden" name="adult_id" value="<?php echo esc_attr( (string) $adult->id ); ?>">
							<button type="submit" class="chkm-small-button chkm-danger"><?php esc_html_e( 'Withdraw', 'checkmate-checkin' ); ?></button>
						</form>
					<?php endif; ?>
					<?php chkm_render_photo_form( 'adult', $adult, $adult->name, $return_url ); ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<details class="chkm-add">
		<summary><?php esc_html_e( '+ Add someone who may not pick up', 'checkmate-checkin' ); ?></summary>
		<?php $form( 'add_blocked' ); ?>
			<label><span><?php esc_html_e( 'Full name', 'checkmate-checkin' ); ?></span><input type="text" name="name" required></label>
			<label><span><?php esc_html_e( 'Relationship (optional)', 'checkmate-checkin' ); ?></span><input type="text" name="relationship" placeholder="<?php esc_attr_e( 'Uncle, former partner…', 'checkmate-checkin' ); ?>"></label>
			<label><span><?php esc_html_e( 'Why, for the coordinator', 'checkmate-checkin' ); ?></span><input type="text" name="block_note" maxlength="255" placeholder="<?php esc_attr_e( 'Court order of March 3, copy given to the office', 'checkmate-checkin' ); ?>"></label>
			<button type="submit" class="chkm-button"><?php esc_html_e( 'Add', 'checkmate-checkin' ); ?></button>
		</form>
	</details>

	</section>

	<section class="chkm-panel">
	<h3><?php esc_html_e( 'Contact details', 'checkmate-checkin' ); ?></h3>
	<?php $form( 'details' ); ?>
		<label><span><?php esc_html_e( 'Household name', 'checkmate-checkin' ); ?></span><input type="text" name="household_name" value="<?php echo esc_attr( $household->household_name ); ?>"></label>
		<label><span><?php esc_html_e( 'Email', 'checkmate-checkin' ); ?></span><input type="email" name="email" inputmode="email" value="<?php echo esc_attr( $household->email ); ?>"></label>
		<label><span><?php esc_html_e( 'Mobile phone', 'checkmate-checkin' ); ?></span><input type="tel" name="phone" inputmode="tel" value="<?php echo esc_attr( $household->phone ); ?>"></label>
		<?php chkm_text_consent_note_html(); ?>
		<?php if ( $texts ) : ?>
			<div class="chkm-choice">
				<span><?php esc_html_e( 'Send messages and pickup codes by', 'checkmate-checkin' ); ?></span>
				<label class="chkm-check"><input type="radio" name="contact_method" value="email" <?php checked( $household->contact_method, 'email' ); ?>> <?php esc_html_e( 'Email', 'checkmate-checkin' ); ?></label>
				<label class="chkm-check"><input type="radio" name="contact_method" value="phone" <?php checked( $household->contact_method, 'phone' ); ?>> <?php esc_html_e( 'Text message', 'checkmate-checkin' ); ?></label>
			</div>
		<?php endif; ?>
		<button type="submit" class="chkm-button"><?php esc_html_e( 'Save', 'checkmate-checkin' ); ?></button>
	</form>
	</section>
	</div>
	<?php
}

/**
 * Parents who keep the household: the owner and co-parents, open invites,
 * a form to invite another parent, and leaving.
 *
 * @param object   $household Household row.
 * @param WP_User  $user      Signed-in user.
 * @param callable $form      Opens a household form: $form( $op, $class ).
 */
function chkm_render_household_parents( $household, $user, $form ) {
	$role      = chkm_household_role( $household, $user->ID );
	$owner     = $household->owner_user_id ? get_userdata( (int) $household->owner_user_id ) : false;
	$coparents = chkm_get_coparents( $household->id );
	$invites   = chkm_get_household_invites( $household->id );
	?>
	<?php chkm_heading_hint( __( 'Parents', 'checkmate-checkin' ), __( 'Parents keep this household together: each signs in with their own account, checks the children in and out, and can change everything here.', 'checkmate-checkin' ) ); ?>
	<ul class="chkm-adults chkm-parents">
		<?php if ( $owner ) : ?>
			<li>
				<span>
					<strong><?php echo esc_html( $owner->display_name ); ?></strong>
					<?php echo esc_html( (int) $owner->ID === (int) $user->ID ? __( 'you, owner', 'checkmate-checkin' ) : __( 'owner', 'checkmate-checkin' ) ); ?>
				</span>
			</li>
		<?php endif; ?>
		<?php foreach ( $coparents as $row ) : ?>
			<li>
				<span>
					<strong><?php echo esc_html( $row->name ); ?></strong>
					<?php echo esc_html( (int) $row->user_id === (int) $user->ID ? __( 'you, parent', 'checkmate-checkin' ) : __( 'parent', 'checkmate-checkin' ) ); ?>
				</span>
				<?php if ( 'owner' === $role ) : ?>
					<?php $form( 'remove_parent', 'chkm-inline' ); ?>
						<input type="hidden" name="adult_id" value="<?php echo esc_attr( (string) $row->id ); ?>">
						<button type="submit" class="chkm-small-button chkm-danger" onclick="return window.confirm(this.getAttribute('data-confirm'));" data-confirm="<?php esc_attr_e( 'Remove this parent? They will no longer see or edit your household, or check the children in and out from their account.', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></button>
					</form>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
		<?php foreach ( $invites as $invite ) : ?>
			<li>
				<span>
					<strong><?php echo esc_html( $invite->email ); ?></strong>
					<?php esc_html_e( 'invited, not joined yet', 'checkmate-checkin' ); ?>
				</span>
				<?php $form( 'cancel_invite', 'chkm-inline' ); ?>
					<input type="hidden" name="invite_id" value="<?php echo esc_attr( (string) $invite->id ); ?>">
					<button type="submit" class="chkm-small-button"><?php esc_html_e( 'Cancel invite', 'checkmate-checkin' ); ?></button>
				</form>
			</li>
		<?php endforeach; ?>
	</ul>
	<details class="chkm-add">
		<summary><?php esc_html_e( '+ Invite another parent', 'checkmate-checkin' ); ?></summary>
		<?php $form( 'invite_parent' ); ?>
			<label><span><?php esc_html_e( 'Their email address', 'checkmate-checkin' ); ?></span><input type="email" name="email" inputmode="email" required></label>
			<?php chkm_hint( __( 'We email them a link. They join by signing in, or creating an account, with this address. Invite only someone you trust with your children: they can change who may pick up.', 'checkmate-checkin' ) ); ?>
			<button type="submit" class="chkm-button"><?php esc_html_e( 'Send invite', 'checkmate-checkin' ); ?></button>
		</form>
	</details>
	<?php if ( 'coparent' === $role || ( 'owner' === $role && $coparents ) ) : ?>
		<?php $form( 'leave', 'chkm-inline' ); ?>
			<button type="submit" class="chkm-small-button chkm-danger" onclick="return window.confirm(this.getAttribute('data-confirm'));" data-confirm="<?php echo esc_attr( 'owner' === $role ? __( 'Leave this household? The other parent becomes its owner, and you will no longer see or edit it.', 'checkmate-checkin' ) : __( 'Leave this household? You will no longer see or edit it, or check the children in and out from your account.', 'checkmate-checkin' ) ); ?>"><?php esc_html_e( 'Leave this household', 'checkmate-checkin' ); ?></button>
		</form>
	<?php endif; ?>
	<?php
}

/**
 * Child or adult radio buttons.
 *
 * @param string $current Current type.
 */
function chkm_render_member_type_choice( $current ) {
	?>
	<div class="chkm-choice chkm-inline-choice">
		<label class="chkm-check"><input type="radio" name="member_type" value="child" <?php checked( $current, 'child' ); ?>> <?php esc_html_e( 'Child', 'checkmate-checkin' ); ?></label>
		<label class="chkm-check"><input type="radio" name="member_type" value="adult" <?php checked( $current, 'adult' ); ?>> <?php esc_html_e( 'Adult', 'checkmate-checkin' ); ?></label>
	</div>
	<?php
}

/**
 * A child's date of birth, grade, alerts and notes from a household form.
 *
 * @param array $post Posted values.
 * @return array For chkm_update_household_member().
 */
function chkm_posted_member_details( array $post ) {
	$out = array(
		'notes'  => (string) ( $post['notes'] ?? '' ),
		'alerts' => (string) ( $post['alerts'] ?? '' ),
	);
	if ( array_key_exists( 'birthdate', $post ) ) {
		$out['birthdate'] = chkm_birthdate_from_input( $post['birthdate'] );
	}
	if ( array_key_exists( 'grade', $post ) ) {
		$out['grade'] = (string) $post['grade'];
	}
	return $out;
}

/**
 * Date of birth, grade, alerts and private notes, for a household member.
 *
 * @param object|null $member Member row, or null for a new one.
 */
function chkm_render_member_details_fields( $member ) {
	?>
	<div class="chkm-person">
		<?php chkm_birthdate_field( 'birthdate', $member ? (string) $member->birthdate : '' ); ?>
		<label><span><?php esc_html_e( 'School grade', 'checkmate-checkin' ); ?></span>
			<select name="grade">
				<option value=""><?php esc_html_e( 'None', 'checkmate-checkin' ); ?></option>
				<?php foreach ( chkm_grades() as $value => $label ) : ?>
					<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( $member && null !== $member->grade && '' !== $member->grade ? (int) $member->grade : null, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select></label>
	</div>
	<label><span><?php esc_html_e( 'Allergies or medical alerts (shown to staff and printed on name labels)', 'checkmate-checkin' ); ?></span>
		<input type="text" name="alerts" maxlength="255" placeholder="<?php esc_attr_e( 'Peanut allergy, EpiPen in bag', 'checkmate-checkin' ); ?>" value="<?php echo esc_attr( $member ? (string) $member->alerts : '' ); ?>"></label>
	<label><span><?php esc_html_e( 'Private notes for staff (never printed)', 'checkmate-checkin' ); ?></span>
		<textarea name="notes" rows="2"><?php echo $member ? esc_textarea( (string) $member->notes ) : ''; ?></textarea></label>
	<?php
}

/**
 * The address of the result screen for this request's result.
 *
 * @param object $event Event row.
 * @return string
 */
function chkm_checkin_result_url( $event ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- our own result token.
	$token = isset( $_GET['chkm_r'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['chkm_r'] ) ) : '';
	return add_query_arg( 'chkm_r', $token, chkm_checkin_page_url( $event ) );
}

/**
 * Rooms the children of a check-in result were placed in, by name.
 *
 * @param array $result A check-in result.
 * @return array<string, string> Name => room name.
 */
function chkm_result_rooms( array $result ) {
	$out = array();
	if ( empty( $result['ids'] ) ) {
		return $out;
	}
	$rooms = array();
	foreach ( chkm_get_attendance_rows( $result['ids'] ) as $row ) {
		if ( ! empty( $row->room_id ) ) {
			if ( ! isset( $rooms[ (int) $row->room_id ] ) ) {
				$rooms[ (int) $row->room_id ] = chkm_get_room( (int) $row->room_id );
			}
			if ( $rooms[ (int) $row->room_id ] ) {
				$out[ $row->member_name ] = $rooms[ (int) $row->room_id ]->name;
			}
		}
	}
	return $out;
}

/**
 * Card numbers the children of a check-in result were given, by name.
 *
 * @param array $result A check-in result.
 * @return array<string, string> Name => card number.
 */
function chkm_result_cards( array $result ) {
	$out = array();
	if ( empty( $result['ids'] ) ) {
		return $out;
	}
	foreach ( chkm_get_attendance_rows( $result['ids'] ) as $row ) {
		if ( '' !== (string) ( $row->card_number ?? '' ) ) {
			$out[ $row->member_name ] = (string) $row->card_number;
		}
	}
	return $out;
}

/**
 * Whether this device may print labels for an activity: its workspace has
 * the Labels module, and it is a station there or someone who runs check-in.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_may_print_labels( $event ) {
	$ws = chkm_event_workspace( $event );
	if ( ! $ws || ! chkm_workspace_has_module( $ws, 'labels' ) ) {
		return false;
	}
	$station = chkm_acting_station();
	if ( $station ) {
		return chkm_station_covers_event( $station, $event );
	}
	return chkm_can_in_event( 'run_station', $event );
}

/**
 * Name labels for a check-in (see includes/labels.php for what they say):
 * an on-screen preview drawn exactly as it prints, a Print button, and this
 * device's printer setup. Without JavaScript the labels show as plain boxes
 * for the browser's print dialog, sized 2.25 x 1.25 inches.
 *
 * @param object $event  Event row.
 * @param array  $result A check-in result.
 */
function chkm_render_labels( $event, array $result ) {
	$items = chkm_label_items( $event, $result );
	$back  = chkm_checkin_result_url( $event );
	?>
	<div class="chkm-labels-screen" data-chkm-labels="<?php echo esc_attr( wp_json_encode( $items ) ); ?>" data-chkm-back="<?php echo esc_url( $back ); ?>">
		<h2><?php esc_html_e( 'Print labels', 'checkmate-checkin' ); ?></h2>
		<div class="chkm-labels-tools">
			<button type="button" class="chkm-button" data-chkm-labels-print onclick="if(!window.chkmLabelsReady){window.print();}"><?php esc_html_e( 'Print', 'checkmate-checkin' ); ?></button>
			<a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Back', 'checkmate-checkin' ); ?></a>
		</div>
		<p class="chkm-labels-status" role="status" aria-live="polite"></p>
		<div class="chkm-labels-preview" hidden></div>
		<p class="chkm-labels-size-note chkm-note" hidden></p>
		<div class="chkm-labels">
			<?php foreach ( $items as $item ) : ?>
				<?php if ( 'child' === $item['kind'] ) : ?>
					<div class="chkm-label">
						<p class="chkm-label-name"><?php echo esc_html( $item['name'] ); ?></p>
						<p class="chkm-label-meta"><?php echo esc_html( implode( ' · ', array_filter( array( $item['room'], $item['event'], $item['date'] ) ) ) ); ?></p>
						<?php if ( '' !== $item['alert'] ) : ?>
							<p class="chkm-label-alert"><?php echo esc_html( $item['alert'] ); ?></p>
						<?php endif; ?>
						<?php if ( '' !== $item['code'] ) : ?>
							<p class="chkm-label-code"><?php echo esc_html( $item['code'] ); ?></p>
						<?php endif; ?>
						<?php if ( '' !== $item['card'] ) : ?>
							<p class="chkm-label-card"><?php echo esc_html( $item['card'] ); ?></p>
						<?php endif; ?>
					</div>
				<?php else : ?>
					<div class="chkm-label chkm-label-stub">
						<p class="chkm-label-meta"><?php esc_html_e( 'Pickup', 'checkmate-checkin' ); ?> · <?php echo esc_html( $item['date'] ); ?></p>
						<p class="chkm-label-code"><?php echo esc_html( $item['code'] ); ?></p>
						<p class="chkm-label-meta"><?php esc_html_e( 'Show this to pick up your children.', 'checkmate-checkin' ); ?></p>
					</div>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
		<?php chkm_render_label_printer_setup(); ?>
	</div>
	<?php
	chkm_print_labels_script();
}

/**
 * This device's label printer setup: label size, how it prints, the QZ Tray
 * printer, and printing right after each check-in. Kept in the device's
 * browser by assets/labels.js, so each station keeps its own printer.
 */
function chkm_render_label_printer_setup() {
	?>
	<details class="chkm-section chkm-label-setup">
		<summary><h2><?php esc_html_e( 'Printer setup for this device', 'checkmate-checkin' ); ?></h2></summary>
		<form class="chkm-form" data-chkm-label-setup onsubmit="return false;">
			<label><span><?php esc_html_e( 'Label size', 'checkmate-checkin' ); ?></span>
				<select name="size">
					<?php foreach ( chkm_label_sizes() as $key => $size ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $size['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<fieldset class="chkm-label-method">
				<legend><?php esc_html_e( 'How this device prints', 'checkmate-checkin' ); ?></legend>
				<label class="chkm-check"><input type="radio" name="method" value="browser" checked> <span><?php esc_html_e( 'Print dialog. With Chrome kiosk printing it goes straight to the default printer.', 'checkmate-checkin' ); ?></span></label>
				<label class="chkm-check"><input type="radio" name="method" value="qz"> <span><?php esc_html_e( 'QZ Tray: choose a printer here and print without a dialog.', 'checkmate-checkin' ); ?></span></label>
			</fieldset>
			<div class="chkm-label-qz" hidden>
				<label><span><?php esc_html_e( 'Printer', 'checkmate-checkin' ); ?></span>
					<select name="printer"><option value=""><?php esc_html_e( 'Choose a printer', 'checkmate-checkin' ); ?></option></select>
				</label>
				<p><button type="button" class="chkm-small-button" data-chkm-qz-find><?php esc_html_e( 'Find printers', 'checkmate-checkin' ); ?></button></p>
				<?php
				chkm_hint(
					array(
						__( 'Install QZ Tray (free, from qz.io) on this computer and start it.', 'checkmate-checkin' ),
						__( 'To print without QZ Tray asking each time, download this site\'s certificate, save it as override.crt in QZ Tray\'s install folder (on Windows usually C:\\Program Files\\QZ Tray), and restart QZ Tray. Then tick Remember this decision and Allow the first time.', 'checkmate-checkin' ),
						__( 'Tap Find printers and choose the label printer. Set the printer\'s own paper size to the label size above in its driver settings.', 'checkmate-checkin' ),
					),
					__( 'Set up QZ Tray', 'checkmate-checkin' )
				);
				?>
				<p><a class="chkm-small-button" data-chkm-qz-cert href="#" download="override.crt"><?php esc_html_e( 'Download certificate', 'checkmate-checkin' ); ?></a></p>
			</div>
			<label class="chkm-check"><input type="checkbox" name="auto" value="1"> <span><?php esc_html_e( 'Print labels right after each check-in on this device', 'checkmate-checkin' ); ?></span></label>
			<p><button type="button" class="chkm-small-button" data-chkm-label-test><?php esc_html_e( 'Print a test label', 'checkmate-checkin' ); ?></button></p>
			<?php
			chkm_hint(
				array(
					__( 'Kiosk printing: on the station computer, start Chrome with --kiosk --kiosk-printing and this app\'s address. Print then goes to the default printer with no dialog. Set the label printer as the default printer and its paper size to your labels.', 'checkmate-checkin' ),
					__( 'Print dialog: choose the label printer, set margins to None, turn off headers and footers, and keep the scale at 100%.', 'checkmate-checkin' ),
				),
				__( 'Print dialog tips', 'checkmate-checkin' )
			);
			?>
		</form>
	</details>
	<?php
}

/** The labels script and its settings, printed once on a page. */
function chkm_print_labels_script() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	echo '<script>window.chkmLabels = ' . wp_json_encode( chkm_labels_client_config(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . ';</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON for our own script.
	chkm_page_script( CHKM_URL . 'assets/labels.js?ver=' . CHKM_VERSION . '.' . (int) @filemtime( CHKM_DIR . 'assets/labels.js' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file just gets no time.
}

// ---------------------------------------------------------------------------
// Check-out for staff: easy to find
// ---------------------------------------------------------------------------

/**
 * Whether the person (or station) here can open "Who's here" and check out.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_staff_can_check_out( $event ) {
	return chkm_can_in_event( 'run_station', $event ) || chkm_can_in_event( 'check_out', $event );
}

/**
 * The URL of an activity's check-out screen ("Who's here").
 *
 * @param object $event Event row.
 * @return string
 */
function chkm_staff_checkout_url( $event ) {
	return add_query_arg( 'chkm_view', 'roster', chkm_checkin_page_url( $event ) );
}

/**
 * The staff Check out list: families with their children to tick.
 *
 * @param object     $event  Event row.
 * @param string|int $family Open this family's card: a household id, or g + a guest's check-in id.
 * @return string
 */
function chkm_staff_checkout_list_url( $event, $family = '' ) {
	$args = array( 'chkm_view' => 'checkout' );
	if ( '' !== (string) $family ) {
		$args['chkm_family'] = (string) $family;
	}
	return add_query_arg( $args, chkm_checkin_page_url( $event ) ) . ( '' !== (string) $family ? '#chkm-out-' . $family : '' );
}

/**
 * At the top of the check-in page, for staff: a yellow Check out button and
 * how many are here, so check-out is never hidden in a link at the bottom.
 *
 * @param object $event Event row.
 */
function chkm_render_staff_checkout_entry( $event ) {
	if ( ! chkm_staff_can_check_out( $event ) ) {
		return;
	}
	// In My family mode, staff are a parent here: their own family's Check out is below, and staff tools are under Serving.
	if ( function_exists( 'chkm_app_current_mode' ) && 'family' === chkm_app_current_mode() && ! chkm_event_is_practice( $event ) && ! chkm_acting_station() && chkm_get_household_for_user( get_current_user_id() ) ) {
		return;
	}
	chkm_render_rollcall_banner( $event );
	echo chkm_staff_tiles( $event, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in chkm_staff_tiles().
}

/**
 * Staff's big buttons for an activity, each with its own color and icon so
 * they can't be mistaken for one another: Scan (a pass, a pickup code or a
 * door code: the code says what happens), Who's here (with how many), Check
 * out and, on the check-in screen, Hand to a parent.
 *
 * @param object $event    Event row.
 * @param bool   $handover Offer Hand to a parent.
 * @return string HTML.
 */
function chkm_staff_tiles( $event, $handover = false ) {
	$counts = chkm_event_attendance_counts( $event->id );
	$roster = chkm_staff_checkout_url( $event );
	$icon   = static function ( $name ) {
		return '<span class="chkm-tile-icon dashicons dashicons-' . esc_attr( $name ) . '" aria-hidden="true"></span>';
	};
	ob_start();
	?>
	<nav class="chkm-staff-tiles" aria-label="<?php esc_attr_e( 'Staff', 'checkmate-checkin' ); ?>">
		<?php if ( ! empty( $GLOBALS['chkm_in_app'] ) && chkm_is_attendant( $event ) ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-tile-form">
				<?php chkm_checkin_form_fields( $event, 'chkm_checkin_code' ); ?>
				<input type="hidden" name="code" value="">
				<button type="button" class="chkm-tile chkm-tile-scan chkm-scan-pass" hidden>
					<?php echo $icon( 'camera' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above. ?>
					<span class="chkm-tile-text"><strong><?php esc_html_e( 'Scan', 'checkmate-checkin' ); ?></strong>
					<small><?php esc_html_e( 'Family pass, pickup code or door code', 'checkmate-checkin' ); ?></small></span>
				</button>
			</form>
		<?php endif; ?>
		<a class="chkm-tile chkm-tile-here" href="<?php echo esc_url( $roster ); ?>">
			<?php echo $icon( 'groups' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above. ?>
			<span class="chkm-tile-text"><strong><?php esc_html_e( "Who's here", 'checkmate-checkin' ); ?></strong>
			<span class="screen-reader-text">
				<?php
				/* translators: %d: people checked in now */
				echo esc_html( sprintf( _n( '%d checked in', '%d checked in', (int) $counts['here'], 'checkmate-checkin' ), (int) $counts['here'] ) );
				?>
			</span></span>
			<span class="chkm-tile-count" aria-hidden="true"><?php echo (int) $counts['here']; ?></span>
		</a>
		<a class="chkm-tile chkm-tile-out" href="<?php echo esc_url( chkm_staff_checkout_list_url( $event ) ); ?>">
			<?php echo $icon( 'migrate' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above. ?>
			<span class="chkm-tile-text"><strong><?php esc_html_e( 'Check out', 'checkmate-checkin' ); ?></strong>
			<small><?php esc_html_e( 'Pickup code or name', 'checkmate-checkin' ); ?></small></span>
		</a>
		<?php if ( $handover && ! empty( $GLOBALS['chkm_in_app'] ) && function_exists( 'chkm_may_hand_over' ) && chkm_may_hand_over( $event ) ) : ?>
			<a class="chkm-tile chkm-tile-handover" href="<?php echo esc_url( chkm_handover_url( $event ) ); ?>">
				<?php echo $icon( 'smartphone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above. ?>
				<span class="chkm-tile-text"><strong><?php esc_html_e( 'Hand to a parent', 'checkmate-checkin' ); ?></strong>
				<small><?php esc_html_e( 'Your phone becomes a check-in screen', 'checkmate-checkin' ); ?></small></span>
			</a>
		<?php endif; ?>
	</nav>
	<?php echo chkm_door_waiting_link( $event, $roster ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in chkm_door_waiting_link(). ?>
	<?php if ( chkm_may_headcount( $event ) ) : ?>
		<p class="chkm-chips chkm-headcount-entry">
			<a class="chkm-chip chkm-rollcall-entry" href="<?php echo esc_url( chkm_rollcall_url( $event ) ); ?>"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Roll call', 'checkmate-checkin' ); ?></a>
			<a class="chkm-chip" href="<?php echo esc_url( chkm_headcount_url( $event ) ); ?>"><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span> <?php esc_html_e( 'Headcount', 'checkmate-checkin' ); ?></a>
			<?php if ( chkm_may_write_lessons( $event ) ) : ?>
				<a class="chkm-chip chkm-lesson-entry" href="<?php echo esc_url( chkm_lesson_url( $event ) ); ?>"><span class="dashicons dashicons-welcome-write-blog" aria-hidden="true"></span> <?php esc_html_e( 'Lesson and notes', 'checkmate-checkin' ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>
	<?php if ( $handover && ! empty( $GLOBALS['chkm_in_app'] ) && ! chkm_acting_station() && chkm_can_in_event( 'manage_activities', $event ) ) : ?>
		<?php
		$settings = chkm_app_url(
			array(
				's'      => 'activities',
				'action' => 'edit',
				'event'  => (int) $event->id,
			)
		);
		?>
		<p class="chkm-chips chkm-activity-settings">
			<a class="chkm-chip" href="<?php echo esc_url( $settings ); ?>"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span> <?php esc_html_e( 'Settings for this activity', 'checkmate-checkin' ); ?></a>
			<?php if ( 'optional' === chkm_event_door_mode( $event ) && chkm_event_rooms( $event ) && chkm_may_print_door_posters( chkm_event_workspace( $event ) ) ) : ?>
				<a class="chkm-chip" href="<?php echo esc_url( chkm_door_posters_url( (int) $event->workspace_id ) ); ?>"><span class="dashicons dashicons-format-image" aria-hidden="true"></span> <?php esc_html_e( 'Door QR posters', 'checkmate-checkin' ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>
	<?php
	return (string) ob_get_clean();
}

/**
 * At the top of "Who's here": check out by typing the pickup code from the
 * family's phone or label, or tap Check out beside a name below.
 *
 * @param object $event   Event row.
 * @param bool   $can_out The viewer may check people out.
 */
function chkm_render_checkout_code_box( $event, $can_out ) {
	if ( ! $can_out ) {
		return;
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-panel chkm-checkout-box" id="chkm-checkout">
		<?php chkm_checkin_form_fields( $event, 'chkm_checkin_code' ); ?>
		<h2><?php esc_html_e( 'Check out', 'checkmate-checkin' ); ?></h2>
		<label><span><?php echo ! empty( $event->secure_checkout ) ? esc_html__( 'Pickup code or family code', 'checkmate-checkin' ) : esc_html__( 'Family code or confirmation code', 'checkmate-checkin' ); ?></span>
			<input type="text" name="code" class="chkm-code-input" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="16" required></label>
		<button type="submit" class="chkm-button chkm-button-out"><?php esc_html_e( 'Find and check out', 'checkmate-checkin' ); ?></button>
		<?php if ( ! empty( $GLOBALS['chkm_in_app'] ) ) : ?>
			<button type="button" class="chkm-button chkm-button-secondary chkm-scan-pass" hidden><?php esc_html_e( 'Scan pickup code', 'checkmate-checkin' ); ?></button>
		<?php endif; ?>
		<?php chkm_hint( __( 'Scan the pickup pass or the yellow pickup code on the family\'s phone, or type the code from their phone, email or label. Or find the family below and tick who is going home.', 'checkmate-checkin' ) ); ?>
	</form>
	<?php
}

/**
 * On a kiosk: a QR code families can scan to check in on their own phone,
 * without signing in, so nobody waits for the tablet. Their phone then shows
 * a code for staff to scan at the classroom door.
 *
 * @param object $event Event row.
 */
function chkm_render_own_phone_qr( $event ) {
	$station = chkm_acting_station();
	if ( ! $station || ! empty( $station->handover ) || chkm_event_is_practice( $event ) || 'attendant' === chkm_event_checkin_mode( $event ) ) {
		return;
	}
	?>
	<section class="chkm-panel chkm-own-phone">
		<div class="chkm-pickup-qr"><?php echo chkm_qr_svg( chkm_event_url( $event ), 132, __( 'QR code to check in on your own phone', 'checkmate-checkin' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from escaped parts. ?></div>
		<div>
			<h2><?php esc_html_e( 'Check in on your own phone', 'checkmate-checkin' ); ?></h2>
			<p><?php esc_html_e( 'Scan this with your phone\'s camera. No account needed. Then show the code on your phone at the classroom door.', 'checkmate-checkin' ); ?></p>
		</div>
	</section>
	<?php
}

/**
 * Under a pickup code on the done screen: where the email went (a guest's
 * address can't be checked, so a typo can be fixed and the code sent again),
 * a reminder to take a screenshot, and a download of the code with its QR code.
 *
 * @param object $event  Event row.
 * @param array  $result Kept check-in result.
 */
function chkm_render_pickup_copy( $event, array $result ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only: our own result token and notice.
	$token  = isset( $_GET['chkm_r'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['chkm_r'] ) ) : '';
	$notice = isset( $_GET['chkm_mail'] ) ? sanitize_key( wp_unslash( $_GET['chkm_mail'] ) ) : '';
	// phpcs:enable
	if ( '' === $token ) {
		return;
	}
	$code    = (string) $result['pickup_code'];
	$email   = (string) ( $result['email'] ?? '' );
	$guest   = ! empty( $result['guest'] );
	$notices = array(
		'sent'   => __( 'Sent. Check your inbox (and spam folder) for your pickup code.', 'checkmate-checkin' ),
		'bad'    => __( 'Enter a valid email address.', 'checkmate-checkin' ),
		'limit'  => __( 'We can\'t send it again from here. Take a screenshot of your pickup code instead.', 'checkmate-checkin' ),
		'failed' => __( 'We couldn\'t send the email. Take a screenshot of your pickup code instead.', 'checkmate-checkin' ),
	);
	$png     = add_query_arg(
		array(
			'action'   => 'chkm_pickup_png',
			'event_id' => (int) $event->id,
			'chkm_r'   => $token,
		),
		admin_url( 'admin-post.php' )
	);
	?>
	<div class="chkm-pickup-copy">
		<?php if ( isset( $notices[ $notice ] ) ) : ?>
			<p class="<?php echo 'sent' === $notice ? 'chkm-ok' : 'chkm-alert'; ?>" role="status"><?php echo esc_html( $notices[ $notice ] ); ?></p>
		<?php endif; ?>
		<?php if ( $guest && '' !== $email ) : ?>
			<p class="chkm-sent-to">
				<?php
				/* translators: %s: email address, partly hidden */
				echo esc_html( sprintf( __( 'Sent to %s', 'checkmate-checkin' ), chkm_mask_email( $email ) ) );
				?>
			</p>
		<?php endif; ?>
		<p class="chkm-note"><?php esc_html_e( 'Take a screenshot now, or download the code, in case the email or text doesn\'t arrive.', 'checkmate-checkin' ); ?></p>
		<a class="chkm-button chkm-button-secondary" data-chkm-pickup-download href="<?php echo esc_url( $png ); ?>" download="<?php echo esc_attr( 'pickup-code-' . preg_replace( '/[^A-Za-z0-9]/', '', $code ) . '.png' ); ?>" data-code="<?php echo esc_attr( $code ); ?>" data-title="<?php echo esc_attr( $event->title ); ?>" data-label="<?php esc_attr_e( 'Pickup code', 'checkmate-checkin' ); ?>" data-names="<?php echo esc_attr( implode( ', ', (array) $result['names'] ) ); ?>"><?php esc_html_e( 'Download pickup code', 'checkmate-checkin' ); ?></a>
		<?php chkm_page_script( CHKM_URL . 'assets/pickup-download.js?ver=' . CHKM_VERSION . '.' . (int) @filemtime( CHKM_DIR . 'assets/pickup-download.js' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file just gets no time. ?>
		<?php if ( $guest && (int) ( $result['resends'] ?? 0 ) < 3 ) : ?>
			<details class="chkm-fix-email"<?php echo 'bad' === $notice ? ' open' : ''; ?>>
				<summary><?php echo '' !== $email ? esc_html__( 'Wrong address? Fix it', 'checkmate-checkin' ) : esc_html__( 'Email me this code', 'checkmate-checkin' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
					<?php chkm_checkin_form_fields( $event, 'chkm_pickup_resend' ); ?>
					<input type="hidden" name="chkm_r" value="<?php echo esc_attr( $token ); ?>">
					<label><span><?php esc_html_e( 'Email', 'checkmate-checkin' ); ?></span>
						<input type="email" name="email" autocomplete="email" inputmode="email" required></label>
					<button type="submit" class="chkm-button"><?php echo '' !== $email ? esc_html__( 'Send again', 'checkmate-checkin' ) : esc_html__( 'Send', 'checkmate-checkin' ); ?></button>
				</form>
			</details>
		<?php endif; ?>
	</div>
	<?php
}
