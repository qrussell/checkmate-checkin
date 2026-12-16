<?php
/**
 * Group messages: one message from a workspace's coordinators to many
 * families, volunteers or the team (permission send_group_messages).
 *
 * The message is put into each family's own conversation (see
 * includes/conversations.php), so a family's reply stays between it and the
 * staff; nobody sees who else got it. Audiences: families of everyone checked
 * in to an activity now, everyone registered for an activity (with or
 * without its waitlist), every family of the workspace, families not seen
 * lately (includes/followups.php), volunteers on an activity's upcoming
 * schedule, and the team (posted to the team conversation).
 *
 * Delivery: an app notification, else an email; never a text (texts are for
 * urgent messages). Someone who muted the workspace's group messages is not
 * notified, but finds the message in the app. Practice workspaces send nothing.
 *
 * A record (table broadcasts) keeps what was sent, by whom, to how many; the
 * sender sees, per family, whether they read it and replied.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Longest group message. */
define( 'CHKM_GROUP_MESSAGE_MAX', 1000 );

/**
 * Who a group message can go to. "event" says it needs an activity.
 *
 * @return array<string, array{label: string, event: bool}>
 */
function chkm_broadcast_audiences() {
	return array(
		'checked_in'  => array(
			'label' => __( 'Families of everyone checked in now', 'checkmate-checkin' ),
			'event' => true,
		),
		'registrants' => array(
			'label' => __( 'Everyone registered', 'checkmate-checkin' ),
			'event' => true,
		),
		'waitlist'    => array(
			'label' => __( 'Everyone registered, and the waitlist', 'checkmate-checkin' ),
			'event' => true,
		),
		'volunteers'  => array(
			'label' => __( 'Volunteers on the upcoming schedule', 'checkmate-checkin' ),
			'event' => true,
		),
		'families'    => array(
			'label' => __( 'Every family of this workspace', 'checkmate-checkin' ),
			'event' => false,
		),
		'lapsed'      => array(
			'label' => __( 'Families not seen lately (see the Dashboard)', 'checkmate-checkin' ),
			'event' => false,
		),
		'team'        => array(
			'label' => __( 'The team chat (owner, coordinators, staff and volunteers)', 'checkmate-checkin' ),
			'event' => false,
		),
	);
}

/**
 * Whether the person here may send group messages in a workspace: the
 * permission, messaging on, and not limited to some rooms.
 *
 * @param int $workspace_id Workspace id.
 * @return bool
 */
function chkm_may_send_broadcast( $workspace_id ) {
	$ws_id = absint( $workspace_id );
	if ( ! is_user_logged_in() || ( function_exists( 'chkm_acting_station' ) && chkm_acting_station() ) || ! chkm_messaging_on( $ws_id ) ) {
		return false;
	}
	if ( chkm_emergency_only( $ws_id ) || chkm_user_room_ids( $ws_id ) ) {
		return false;
	}
	$ws = chkm_get_workspace( $ws_id );
	return chkm_can( 'send_group_messages', $ws_id ) || ( $ws && get_current_user_id() === (int) $ws->owner_id );
}

/**
 * Workspaces where the person here may send group messages.
 *
 * @return int[]
 */
function chkm_broadcast_workspaces() {
	return array_values( array_filter( chkm_conversation_staff_workspaces( get_current_user_id() ), 'chkm_may_send_broadcast' ) );
}

/**
 * Who a group message reaches: one entry per family (or person).
 *
 * @param object      $workspace Workspace row.
 * @param string      $audience  Key of chkm_broadcast_audiences().
 * @param object|null $event     The activity, for audiences that need one.
 * @return array[] Each: who (for chkm_family_conversation()), checkins (attendance rows, for context).
 */
function chkm_broadcast_targets( $workspace, $audience, $event = null ) {
	global $wpdb;
	$ws_id = (int) $workspace->id;
	$out   = array();
	$add   = function ( array $who, $checkin = null ) use ( &$out ) {
		$pick = chkm_conversation_who( $who );
		if ( ! $pick ) {
			return;
		}
		$key = $pick[0] . ':' . $pick[1];
		if ( ! isset( $out[ $key ] ) ) {
			$out[ $key ] = array(
				'who'      => array( $pick[0] => $pick[1] ),
				'checkins' => array(),
			);
		}
		if ( $checkin ) {
			$out[ $key ]['checkins'][] = $checkin;
		}
	};
	switch ( $audience ) {
		case 'checked_in':
			foreach ( chkm_get_open_checkins( (int) $event->id ) as $row ) {
				$add(
					array(
						'household_id' => (int) $row->household_id,
						'user_id'      => (int) $row->user_id,
						'checkin_id'   => (int) $row->id,
					),
					$row
				);
			}
			break;
		case 'registrants':
		case 'waitlist':
			$statuses = 'waitlist' === $audience ? array( 'confirmed', 'waitlisted' ) : array( 'confirmed' );
			foreach ( chkm_get_event_registrations( (int) $event->id ) as $reg ) {
				if ( in_array( $reg->status, $statuses, true ) ) {
					$add(
						array(
							'household_id'    => (int) $reg->household_id,
							'user_id'         => (int) $reg->user_id,
							'registration_id' => (int) $reg->id,
						)
					);
				}
			}
			break;
		case 'volunteers':
			$table = chkm_table( 'assignments' );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$table} WHERE event_id = %d AND status <> 'declined' AND session_date >= %s", (int) $event->id, chkm_site_today() ) ) as $uid ) {
				$add( array( 'user_id' => (int) $uid ) );
			}
			break;
		case 'families':
			$hw = chkm_table( 'household_workspaces' );
			$at = chkm_table( 'attendance' );
			$rg = chkm_table( 'registrations' );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
			$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT household_id FROM {$hw} WHERE workspace_id = %d UNION SELECT household_id FROM {$at} WHERE workspace_id = %d AND household_id IS NOT NULL UNION SELECT household_id FROM {$rg} WHERE workspace_id = %d AND household_id IS NOT NULL", $ws_id, $ws_id, $ws_id ) );
			foreach ( $ids as $hid ) {
				if ( chkm_get_household( (int) $hid ) ) {
					$add( array( 'household_id' => (int) $hid ) );
				}
			}
			break;
		case 'lapsed':
			foreach ( chkm_lapsed_household_ids( $ws_id, chkm_site_today() ) as $hid ) {
				if ( chkm_get_household( (int) $hid ) ) {
					$add( array( 'household_id' => (int) $hid ) );
				}
			}
			break;
	}
	return array_values( $out );
}

/**
 * Send a group message from the compose form.
 *
 * @param array $post Unslashed form: workspace_id, audience, event_id, message.
 * @return int|WP_Error The group message's id.
 */
function chkm_send_broadcast( array $post ) {
	global $wpdb;
	$ws_id    = absint( $post['workspace_id'] ?? 0 );
	$ws       = chkm_get_workspace( $ws_id );
	$audience = sanitize_key( (string) ( $post['audience'] ?? '' ) );
	$all      = chkm_broadcast_audiences();
	if ( ! $ws || ! chkm_may_send_broadcast( $ws_id ) ) {
		return new WP_Error( 'denied', '' );
	}
	if ( ! isset( $all[ $audience ] ) ) {
		return new WP_Error( 'target', '' );
	}
	$event = null;
	if ( $all[ $audience ]['event'] ) {
		$event = chkm_get_event( absint( $post['event_id'] ?? 0 ) );
		if ( ! $event || (int) $event->workspace_id !== $ws_id ) {
			return new WP_Error( 'target', '' );
		}
	}
	$text = chkm_conversation_clean_text( (string) ( $post['message'] ?? '' ), CHKM_GROUP_MESSAGE_MAX );
	if ( '' === $text ) {
		return new WP_Error( 'empty', '' );
	}
	$targets = 'team' === $audience ? array() : chkm_broadcast_targets( $ws, $audience, $event );
	if ( 'team' !== $audience && ! $targets ) {
		return new WP_Error( 'nobody', '' );
	}
	$practice = function_exists( 'chkm_is_practice_workspace' ) && chkm_is_practice_workspace( $ws_id );
	$label    = $all[ $audience ]['label'] . ( $event ? ': ' . $event->title : '' );
	$wpdb->insert(
		chkm_table( 'broadcasts' ),
		array(
			'workspace_id' => $ws_id,
			'event_id'     => $event ? (int) $event->id : null,
			'audience'     => $audience,
			'label'        => mb_substr( $label, 0, 191 ),
			'body'         => $text,
			'sent_by'      => get_current_user_id(),
			'practice'     => $practice ? 1 : 0,
			'created_at'   => current_time( 'mysql', true ),
		)
	);
	$id = (int) $wpdb->insert_id;
	if ( ! $id ) {
		return new WP_Error( 'db', '' );
	}
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- may be disabled on the host.
	}
	$reached = 0;
	$sent    = 0;
	if ( 'team' === $audience ) {
		$team = chkm_team_conversation( $ws_id );
		if ( $team && ! is_wp_error( chkm_team_post( $team, $text, $id ) ) ) {
			$reached = 1;
		}
	}
	/* translators: %s: workspace name */
	$subject = sprintf( __( 'Message from %s', 'checkmate-checkin' ), $ws->name );
	foreach ( $targets as $target ) {
		$conversation = chkm_family_conversation( $ws_id, $target['who'] );
		if ( ! $conversation ) {
			continue;
		}
		if ( $event ) {
			chkm_conversation_note_context( $conversation, $event );
			foreach ( $target['checkins'] as $row ) {
				chkm_conversation_note_context( chkm_get_conversation( (int) $conversation->id ), $event, $row );
			}
			$conversation = chkm_get_conversation( (int) $conversation->id );
		}
		$to    = chkm_conversation_recipient( $conversation );
		$muted = array_filter(
			$to['user_ids'],
			function ( $uid ) use ( $ws_id ) {
				return chkm_muted_workspace( $uid, $ws_id );
			}
		);
		++$reached;
		if ( $to['user_ids'] && count( $muted ) === count( $to['user_ids'] ) ) {
			// Everyone in the family muted group messages: keep it in the app only.
			chkm_add_conversation_message( $conversation, 'staff', 'group', $text, get_current_user_id(), $id );
			continue;
		}
		$result = chkm_conversation_send_to_family(
			$conversation,
			$text,
			$event,
			array(
				'kind'         => 'group',
				'broadcast_id' => $id,
				'subject'      => $subject,
				'no_text'      => true,
			)
		);
		$sent  += chkm_message_sent( $result ) ? 1 : 0;
	}
	$wpdb->update(
		chkm_table( 'broadcasts' ),
		array(
			'recipients' => $reached,
			'delivered'  => $sent,
		),
		array( 'id' => $id )
	);
	chkm_log(
		$practice ? 'group_message_practice' : 'group_message_sent',
		$ws_id,
		'broadcast',
		$id,
		array(
			'audience' => $label,
			'families' => $reached,
			'message'  => $text,
		)
	);
	return $id;
}

/**
 * One group message with its sender's name.
 *
 * @param int $id Group message id.
 * @return object|null
 */
function chkm_get_broadcast( $id ) {
	global $wpdb;
	$table = chkm_table( 'broadcasts' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table() and $wpdb.
	return $wpdb->get_row( $wpdb->prepare( "SELECT b.*, u.display_name FROM {$table} b LEFT JOIN {$wpdb->users} u ON u.ID = b.sent_by WHERE b.id = %d", absint( $id ) ) );
}

/**
 * Recent group messages of some workspaces, newest first.
 *
 * @param int[] $workspace_ids Workspaces.
 * @param int   $limit         Most to return.
 * @return object[]
 */
function chkm_get_broadcasts( array $workspace_ids, $limit = 10 ) {
	global $wpdb;
	$ids = array_filter( array_map( 'absint', $workspace_ids ) );
	if ( ! $ids ) {
		return array();
	}
	$table = chkm_table( 'broadcasts' );
	$in    = implode( ',', $ids );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table() and $wpdb; $in holds integers only.
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT b.*, u.display_name FROM {$table} b LEFT JOIN {$wpdb->users} u ON u.ID = b.sent_by WHERE b.workspace_id IN ({$in}) ORDER BY b.id DESC LIMIT %d", max( 1, (int) $limit ) ) );
}

/**
 * Each family a group message went to: its conversation, whether they read
 * it and whether they replied since.
 *
 * @param object $broadcast Group message row.
 * @return array{rows: object[], read: int, replied: int}
 */
function chkm_broadcast_results( $broadcast ) {
	global $wpdb;
	$msgs = chkm_table( 'conversation_messages' );
	$conv = chkm_table( 'conversations' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
	$rows    = (array) $wpdb->get_results( $wpdb->prepare( "SELECT c.*, m.id AS message_id, m.created_at AS sent_at, ( c.family_seen_at IS NOT NULL AND c.family_seen_at >= m.created_at ) AS was_read, ( SELECT COUNT(*) FROM {$msgs} r WHERE r.conversation_id = c.id AND r.sender = 'family' AND r.id > m.id ) AS replies FROM {$msgs} m JOIN {$conv} c ON c.id = m.conversation_id WHERE m.broadcast_id = %d AND c.kind = 'family' ORDER BY c.label ASC", (int) $broadcast->id ) );
	$read    = 0;
	$replied = 0;
	foreach ( $rows as $row ) {
		$read    += (int) $row->was_read ? 1 : 0;
		$replied += (int) $row->replies ? 1 : 0;
	}
	return array(
		'rows'    => $rows,
		'read'    => $read,
		'replied' => $replied,
	);
}
