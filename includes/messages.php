<?php
/**
 * One way to send a message to a person: app notification first, email when
 * they have no device with notifications on, text when they asked for texts.
 *
 * - Normal messages: push to every device of every account given. When at
 *   least one device took it, that is all. Otherwise a text if the person
 *   prefers texts and texts are set up, else (or if the text failed) email.
 * - urgent: push AND email AND text (when a phone is known and texts are set
 *   up), whatever arrived.
 * - push_only: a notification or nothing (a courtesy, such as "Sam was
 *   checked in"), never an email.
 *
 * Practice: chkm_message_dry_run decides, before anything is sent.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which channels a message goes to, given what is known. Pure, for tests.
 *
 * @param int   $pushed    Devices that took the notification.
 * @param array $to        email, phone, prefers.
 * @param array $msg       urgent, push_only, email_too.
 * @param bool  $can_text  Texts are set up.
 * @return array{text: bool, email: bool} What to try next. Email after a text
 *                                        is only tried if the text fails,
 *                                        unless urgent or email_too.
 */
function chkm_message_fallback_plan( $pushed, array $to, array $msg, $can_text ) {
	$urgent = ! empty( $msg['urgent'] );
	if ( ! empty( $msg['push_only'] ) || ( $pushed > 0 && ! $urgent ) ) {
		return array(
			'text'  => false,
			'email' => false,
		);
	}
	$phone = '' !== (string) ( $to['phone'] ?? '' );
	$email = '' !== (string) ( $to['email'] ?? '' );
	return array(
		'text'  => $can_text && $phone && ( $urgent || 'phone' === ( $to['prefers'] ?? '' ) ),
		'email' => $email,
	);
}

/**
 * Send a message to a person.
 *
 * @param array $to  user_id or user_ids (accounts whose devices get the
 *                   notification), email, phone, prefers (email or phone).
 * @param array $msg subject (email and notification title), body (email),
 *                   short (notification and text; the subject when empty),
 *                   push (the notification's text when it should differ from short),
 *                   text (the text message when it should differ from short),
 *                   url (opened when the notification is tapped), tag,
 *                   workspace_id, event_id, org_id (email branding),
 *                   urgent, push_only, email_too (email even after a text).
 * @return array{push: int, text: bool, email: bool, dry_run: bool, push_devices: int, text_tried: bool, email_tried: bool, can_text: bool, urgent: bool, fallback: int}
 */
function chkm_send_message( array $to, array $msg ) {
	$to  = array_merge(
		array(
			'user_id'  => 0,
			'user_ids' => array(),
			'email'    => '',
			'phone'    => '',
			'prefers'  => 'email',
		),
		$to
	);
	$msg = array_merge(
		array(
			'subject'      => '',
			'body'         => '',
			'short'        => '',
			'push'         => '',
			'text'         => '',
			'url'          => '',
			'tag'          => '',
			'workspace_id' => 0,
			'event_id'     => 0,
			'org_id'       => null,
			'urgent'       => false,
			'push_only'    => false,
			'email_too'    => false,
			'qr'           => '',
		),
		$msg
	);
	$out = array(
		'push'         => 0,
		'text'         => false,
		'email'        => false,
		'dry_run'      => false,
		'push_devices' => 0,
		'text_tried'   => false,
		'email_tried'  => false,
		'can_text'     => chkm_can_send_texts(),
		'urgent'       => ! empty( $msg['urgent'] ),
		'fallback'     => 0,
	);

	$dry = $msg['workspace_id'] && function_exists( 'chkm_is_practice_workspace' ) && chkm_is_practice_workspace( (int) $msg['workspace_id'] );
	/**
	 * Filters whether a message is only pretended (practice mode): nothing is sent.
	 *
	 * @param bool  $dry True to send nothing.
	 * @param array $to  Recipient.
	 * @param array $msg Message (workspace_id, event_id when known).
	 */
	if ( apply_filters( 'chkm_message_dry_run', $dry, $to, $msg ) ) {
		$out['dry_run'] = true;
		return $out;
	}

	$short = '' !== $msg['short'] ? $msg['short'] : $msg['subject'];
	$users = array_unique( array_filter( array_map( 'absint', array_merge( (array) $to['user_ids'], array( $to['user_id'] ) ) ) ) );
	$tried = array();
	if ( $users && chkm_push_ready() ) {
		chkm_push_time_left( true );
		foreach ( $users as $user_id ) {
			$had  = count( chkm_push_devices( $user_id ) );
			$sent = chkm_push_to_user(
				$user_id,
				array(
					'title' => $msg['subject'],
					'body'  => '' !== $msg['push'] ? $msg['push'] : ( $short !== $msg['subject'] ? $short : '' ),
					'url'   => $msg['url'],
					'tag'   => $msg['tag'],
				),
				array(
					'urgent'        => ! empty( $msg['urgent'] ),
					'shared_budget' => true,
				)
			);

			$out['push']         += $sent;
			$out['push_devices'] += $had;
			$tried[ $user_id ]    = array(
				'devices' => $had,
				'sent'    => $sent,
			);
		}
	}

	$plan = chkm_message_fallback_plan( $out['push'], $to, $msg, $out['can_text'] );
	if ( $plan['text'] ) {
		$out['text_tried'] = true;
		$out['text']       = chkm_send_text( $to['phone'], '' !== $msg['text'] ? $msg['text'] : $short );
	}
	if ( $plan['email'] && ( ! $out['text'] || ! empty( $msg['urgent'] ) || ! empty( $msg['email_too'] ) ) ) {
		$out['email_tried'] = true;
		$out['email']       = (bool) chkm_mail( $to['email'], $msg['subject'], '' !== $msg['body'] ? $msg['body'] : $short, '', array(), $msg['org_id'], $msg['qr'] );
	}
	// An account whose phones all turned notifications on but none took this
	// one (the push service said the device is gone, 404/410, or refused it)
	// gets it by its own email, even when another account's phone took it.
	foreach ( empty( $msg['push_only'] ) ? chkm_push_dead_accounts( $tried ) : array() as $user_id ) {
		$user  = get_userdata( $user_id );
		$email = $user ? (string) $user->user_email : '';
		if ( '' === $email || ( $out['email'] && 0 === strcasecmp( $email, (string) $to['email'] ) ) ) {
			continue;
		}
		if ( chkm_mail( $email, $msg['subject'], '' !== $msg['body'] ? $msg['body'] : $short, '', array(), $msg['org_id'], $msg['qr'] ) ) {
			++$out['fallback'];
		}
	}
	return $out;
}

/**
 * Accounts that had notification devices but none took a message. Pure, for tests.
 *
 * @param array $tried user_id => devices (before sending), sent.
 * @return int[]
 */
function chkm_push_dead_accounts( array $tried ) {
	$out = array();
	foreach ( $tried as $user_id => $result ) {
		if ( (int) ( $result['devices'] ?? 0 ) > 0 && 0 === (int) ( $result['sent'] ?? 0 ) ) {
			$out[] = (int) $user_id;
		}
	}
	return $out;
}

/**
 * Whether a chkm_send_message() result reached the person some way.
 *
 * @param array $result Its result.
 * @return bool
 */
function chkm_message_sent( array $result ) {
	return $result['push'] > 0 || $result['text'] || $result['email'];
}

/**
 * Accounts that keep a household: its owner and co-parents.
 *
 * @param int $household_id Household id.
 * @return int[] User ids.
 */
function chkm_household_user_ids( $household_id ) {
	$household = $household_id ? chkm_get_household( (int) $household_id ) : null;
	if ( ! $household ) {
		return array();
	}
	$ids = $household->owner_user_id ? array( (int) $household->owner_user_id ) : array();
	foreach ( chkm_get_coparents( (int) $household->id ) as $row ) {
		$ids[] = (int) $row->user_id;
	}
	return array_values( array_unique( array_filter( $ids ) ) );
}

/**
 * How a message went, channel by channel, for the badges staff see next to
 * it. Pure, for tests.
 *
 * @param array $result chkm_send_message()'s result.
 * @return array{push: string, text: string, email: string, urgent: bool, dry_run: bool, reached: bool}
 *               push: sent, failed (their phones did not take it) or none (no phone has notifications on);
 *               text: sent, failed, skipped or off (texts not set up);
 *               email: sent, failed or skipped. reached: something left the site for a phone or inbox.
 */
function chkm_message_delivery( array $result ) {
	$push  = ! empty( $result['push'] ) ? 'sent' : ( ! empty( $result['push_devices'] ) ? 'failed' : 'none' );
	$text  = ! empty( $result['text'] ) ? 'sent' : ( ! empty( $result['text_tried'] ) ? 'failed' : ( empty( $result['can_text'] ) ? 'off' : 'skipped' ) );
	$email = ! empty( $result['email'] ) || ! empty( $result['fallback'] ) ? 'sent' : ( ! empty( $result['email_tried'] ) ? 'failed' : 'skipped' );
	return array(
		'push'    => $push,
		'text'    => $text,
		'email'   => $email,
		'urgent'  => ! empty( $result['urgent'] ),
		'dry_run' => ! empty( $result['dry_run'] ),
		'reached' => 'sent' === $push || 'sent' === $text || 'sent' === $email,
	);
}

/**
 * The badges for a delivery: label and tone (ok, bad, skip) per channel.
 *
 * @param array $delivery From chkm_message_delivery().
 * @return array<int, array{label: string, tone: string}>
 */
function chkm_message_delivery_badges( array $delivery ) {
	if ( ! empty( $delivery['dry_run'] ) ) {
		return array(
			array(
				'label' => __( 'Practice: nothing sent', 'checkmate-checkin' ),
				'tone'  => 'skip',
			),
		);
	}
	$labels = array(
		'push'  => array(
			'sent'   => array( __( 'Push sent', 'checkmate-checkin' ), 'ok' ),
			'failed' => array( __( 'Push failed', 'checkmate-checkin' ), 'bad' ),
			'none'   => array( __( 'No push (notifications off)', 'checkmate-checkin' ), 'skip' ),
		),
		'text'  => array(
			'sent'    => array( __( 'SMS sent', 'checkmate-checkin' ), 'ok' ),
			'failed'  => array( __( 'SMS failed', 'checkmate-checkin' ), 'bad' ),
			'skipped' => array( __( 'SMS skipped', 'checkmate-checkin' ), 'skip' ),
			'off'     => null,
		),
		'email' => array(
			'sent'    => array( __( 'Email sent', 'checkmate-checkin' ), 'ok' ),
			'failed'  => array( __( 'Email failed', 'checkmate-checkin' ), 'bad' ),
			'skipped' => array( __( 'Email skipped', 'checkmate-checkin' ), 'skip' ),
		),
	);
	$out    = array();
	if ( ! empty( $delivery['urgent'] ) ) {
		$out[] = array(
			'label' => __( 'Urgent', 'checkmate-checkin' ),
			'tone'  => 'bad',
		);
	}
	$out[] = array(
		'label' => __( 'In app ✓', 'checkmate-checkin' ),
		'tone'  => 'ok',
	);
	foreach ( $labels as $channel => $states ) {
		$state = (string) ( $delivery[ $channel ] ?? '' );
		if ( ! empty( $states[ $state ] ) ) {
			$out[] = array(
				'label' => $states[ $state ][0],
				'tone'  => $states[ $state ][1],
			);
		}
	}
	return $out;
}

/**
 * Print delivery badges, and a warning when nothing reached a phone or inbox.
 * While the message is still going out, "Sending…" with the message id, so
 * assets/delivery.js can fill the badges in.
 *
 * @param array $delivery   From chkm_message_delivery() or chkm_message_pending_delivery().
 * @param int   $message_id Conversation message id (0 when not known).
 */
function chkm_render_delivery_badges( array $delivery, $message_id = 0 ) {
	if ( ! $delivery ) {
		return;
	}
	$pending = ! empty( $delivery['pending'] );
	if ( ! empty( $delivery['stalled'] ) ) {
		echo '<span class="chkm-delivery-wrap"><span class="chkm-delivery"><span class="chkm-delivery-badge chkm-delivery-bad">' . esc_html__( 'Not confirmed', 'checkmate-checkin' ) . '</span></span>';
		echo '<span class="chkm-delivery-warn" role="status">' . esc_html__( 'Sending did not finish, so it may not have reached them: walk over or call them.', 'checkmate-checkin' ) . '</span></span>';
		return;
	}
	echo '<span class="chkm-delivery-wrap"' . ( $pending && $message_id ? ' data-chkm-delivery="' . esc_attr( (string) (int) $message_id ) . '"' : '' ) . ' aria-live="polite">';
	echo '<span class="chkm-delivery" aria-label="' . esc_attr__( 'How it was delivered', 'checkmate-checkin' ) . '">';
	$badges = $pending ? array_merge(
		! empty( $delivery['urgent'] ) ? array(
			array(
				'label' => __( 'Urgent', 'checkmate-checkin' ),
				'tone'  => 'bad',
			),
		) : array(),
		array(
			array(
				'label' => __( 'In app ✓', 'checkmate-checkin' ),
				'tone'  => 'ok',
			),
			array(
				'label' => __( 'Sending…', 'checkmate-checkin' ),
				'tone'  => 'skip',
			),
		)
	) : chkm_message_delivery_badges( $delivery );
	foreach ( $badges as $i => $badge ) {
		echo ( $i ? '<span class="chkm-delivery-sep" aria-hidden="true"> · </span>' : '' ) . '<span class="chkm-delivery-badge chkm-delivery-' . esc_attr( $badge['tone'] ) . '">' . esc_html( $badge['label'] ) . '</span>';
	}
	echo '</span>';
	if ( ! $pending && empty( $delivery['dry_run'] ) && empty( $delivery['reached'] ) ) {
		echo '<span class="chkm-delivery-warn" role="status">' . esc_html__( 'Not delivered to their phone or email: walk over or call them.', 'checkmate-checkin' ) . '</span>';
	}
	echo '</span>';
	if ( $pending && $message_id ) {
		chkm_enqueue_delivery_script();
	}
}
