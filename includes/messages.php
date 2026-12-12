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
 * @return array{push: int, text: bool, email: bool, dry_run: bool}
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
		),
		$msg
	);
	$out = array(
		'push'    => 0,
		'text'    => false,
		'email'   => false,
		'dry_run' => false,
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
	if ( $users && chkm_push_ready() ) {
		foreach ( $users as $user_id ) {
			$out['push'] += chkm_push_to_user(
				$user_id,
				array(
					'title' => $msg['subject'],
					'body'  => '' !== $msg['push'] ? $msg['push'] : ( $short !== $msg['subject'] ? $short : '' ),
					'url'   => $msg['url'],
					'tag'   => $msg['tag'],
				),
				array( 'urgent' => ! empty( $msg['urgent'] ) )
			);
		}
	}

	$plan = chkm_message_fallback_plan( $out['push'], $to, $msg, chkm_can_send_texts() );
	if ( $plan['text'] ) {
		$out['text'] = chkm_send_text( $to['phone'], '' !== $msg['text'] ? $msg['text'] : $short );
	}
	if ( $plan['email'] && ( ! $out['text'] || ! empty( $msg['urgent'] ) || ! empty( $msg['email_too'] ) ) ) {
		$out['email'] = (bool) chkm_mail( $to['email'], $msg['subject'], '' !== $msg['body'] ? $msg['body'] : $short, '', array(), $msg['org_id'] );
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
