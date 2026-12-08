<?php
/**
 * Registration messages by email (wp_mail) or text message.
 *
 * Text messages go through Twilio when its details are filled in under
 * CheckMate → Settings. Another plugin can send them instead by returning
 * true from the chkm_send_text filter.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding the text message provider's settings. */
define( 'CHKM_TEXT_OPTION', 'chkm_text_settings' );

/**
 * Text message settings merged over the defaults.
 *
 * @return array{provider: string, twilio_sid: string, twilio_token: string, twilio_from: string}
 */
function chkm_get_text_settings() {
	$saved = get_option( CHKM_TEXT_OPTION, [] );
	return array_merge(
		[
			'provider'     => '',
			'twilio_sid'   => '',
			'twilio_token' => '',
			'twilio_from'  => '',
		],
		is_array( $saved ) ? $saved : []
	);
}

/** Whether text messages can be sent: Twilio is set up, or another plugin handles them. */
function chkm_can_send_texts() {
	$s = chkm_get_text_settings();
	$twilio = 'twilio' === $s['provider'] && '' !== $s['twilio_sid'] && '' !== $s['twilio_token'] && '' !== $s['twilio_from'];
	/**
	 * Filters whether CheckMate offers text message confirmations.
	 *
	 * @param bool $can True when Twilio is set up.
	 */
	return (bool) apply_filters( 'chkm_can_send_texts', $twilio );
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
	/**
	 * Send a text message another way. Return true when sent, to skip Twilio.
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
	if ( 'twilio' !== $s['provider'] || '' === $s['twilio_sid'] || '' === $s['twilio_token'] || '' === $s['twilio_from'] ) {
		return false;
	}
	$response = wp_remote_post(
		'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode( $s['twilio_sid'] ) . '/Messages.json',
		[
			'timeout' => 15,
			'headers' => [
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
				'Authorization' => 'Basic ' . base64_encode( $s['twilio_sid'] . ':' . $s['twilio_token'] ),
			],
			'body'    => [
				'To'   => chkm_e164( $to ),
				'From' => chkm_e164( $s['twilio_from'] ),
				'Body' => $body,
			],
		]
	);
	$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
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
 *                       manage_url, extra (the event's confirmation message).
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

	$lines = [];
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
		if ( 'cancelled' !== $kind && '' !== $vars['manage_url'] ) {
			/* translators: %s: link */
			$lines[] = sprintf( __( 'View or cancel: %s', 'checkmate-checkin' ), $vars['manage_url'] );
		}
		return [
			'subject' => $subject,
			'body'    => implode( "\n", $lines ),
		];
	}

	$lines[] = $lead;
	$lines[] = '';
	$lines[] = $event;
	foreach ( [ 'when', 'location' ] as $key ) {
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
		if ( '' !== $vars['manage_url'] ) {
			$lines[] = '';
			/* translators: %s: link */
			$lines[] = sprintf( __( 'See or cancel your registration: %s', 'checkmate-checkin' ), $vars['manage_url'] );
		}
	}
	$lines[] = '';
	$lines[] = $vars['org'];
	return [
		'subject' => $subject,
		'body'    => implode( "\n", $lines ),
	];
}

/**
 * Tell a registration's contact about it, by their chosen method. Falls back to
 * email when texts can't be sent and an email address is known.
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
	$people = [];
	foreach ( chkm_get_registration_people( $reg->id ) as $person ) {
		$people[] = trim( $person->first_name . ' ' . $person->last_name );
	}
	$vars = [
		'org'        => chkm_organization_name(),
		'event'      => $event->title,
		'when'       => null === $start ? chkm_event_when( $event ) : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $start, chkm_site_timezone() ),
		'location'   => (string) $event->location,
		'code'       => $reg->confirmation_code,
		'people'     => $people,
		'manage_url' => chkm_registration_manage_url( $event, $reg ),
		'extra'      => (string) $event->confirmation_message,
	];
	if ( 'phone' === $reg->contact_method && '' !== $reg->phone && chkm_can_send_texts() ) {
		$msg = chkm_registration_message( $kind, $vars, true );
		if ( chkm_send_text( $reg->phone, $msg['body'] ) ) {
			return true;
		}
	}
	if ( '' !== $reg->email ) {
		$msg = chkm_registration_message( $kind, $vars );
		return (bool) chkm_mail( $reg->email, $msg['subject'], $msg['body'], '', [], chkm_mail_org_for_event( $event ) );
	}
	return false;
}
