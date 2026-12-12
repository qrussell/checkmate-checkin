<?php
/**
 * Conversations with a family: the messages staff send about the children a
 * family checked in ("Message parent", urgent messages, "Received in room")
 * and the family's replies, in one thread per family per session.
 *
 * - Shared, never private: the workspace owner and its leaders (edit_workspace)
 *   see every conversation; staff who may message families (message_people)
 *   see those of their rooms. A family sees "<workspace> staff", with the
 *   sender's first name, never a one-to-one chat with a teacher.
 * - Families reply in the app. Every message sent by text or email ends with
 *   a link (carrying the conversation's own key) that opens it, so a guest
 *   without an account can answer too. Texts are never read back.
 * - Replies close CHKM_CONVERSATION_GRACE after the family's last child was
 *   checked out, so it never becomes a general chat.
 * - A family reply notifies the staff working in the child's room (Who's here
 *   "I'm in this room"), or, when nobody said so, everyone who may message
 *   families there; an owner can also ask for every reply. Each goes by
 *   app notification first, then email.
 * - Nothing here can be deleted by staff. Each message is also written to the
 *   workspace's log; the privacy tools export, erase and expire them with
 *   urgent messages (keep_messages).
 *
 * The functions down to chkm_conversation_rate_ok() hold no WordPress state.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How long after the last check-out a family may still reply (seconds). */
define( 'CHKM_CONVERSATION_GRACE', 2 * HOUR_IN_SECONDS );

/** Family replies allowed per conversation in CHKM_CONVERSATION_BURST_WINDOW. */
define( 'CHKM_CONVERSATION_BURST', 6 );

/** Window for CHKM_CONVERSATION_BURST (seconds). */
define( 'CHKM_CONVERSATION_BURST_WINDOW', 10 * MINUTE_IN_SECONDS );

/** User meta: workspace ids whose every family reply the person wants to hear about. */
define( 'CHKM_REPLY_NOTIFY_META', 'chkm_reply_notify_all' );

/**
 * Kinds of message in a conversation.
 *
 * @return array<string, string>
 */
function chkm_conversation_kinds() {
	return array(
		'message'  => __( 'Message', 'checkmate-checkin' ),
		'urgent'   => __( 'Urgent', 'checkmate-checkin' ),
		'received' => __( 'Received in room', 'checkmate-checkin' ),
		'reply'    => __( 'Reply', 'checkmate-checkin' ),
	);
}

/**
 * Typed text made safe to keep: tags removed, spaces folded (line breaks
 * kept), cut to CHKM_PARENT_MESSAGE_MAX.
 *
 * @param string $text Typed text.
 * @return string
 */
function chkm_conversation_clean_text( $text ) {
	$text  = str_replace( array( "\r\n", "\r" ), "\n", wp_strip_all_tags( (string) $text ) );
	$lines = array_map(
		function ( $line ) {
			return trim( preg_replace( '/[ \t]+/', ' ', $line ) );
		},
		explode( "\n", $text )
	);
	$text  = trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $lines ) ) );
	return mb_substr( $text, 0, CHKM_PARENT_MESSAGE_MAX );
}

/**
 * Whether a family may still reply.
 *
 * @param bool     $has_open Someone of the family is still checked in.
 * @param int|null $last_out Unix time of the family's last check-out (null for none).
 * @param int      $now      Unix time.
 * @return bool
 */
function chkm_conversation_open_rule( $has_open, $last_out, $now ) {
	if ( $has_open ) {
		return true;
	}
	return null !== $last_out && (int) $now - (int) $last_out < CHKM_CONVERSATION_GRACE;
}

/**
 * Whether one more family reply fits the burst limit.
 *
 * @param int[] $times Unix times of the conversation's recent family replies.
 * @param int   $now   Unix time.
 * @return bool
 */
function chkm_conversation_rate_ok( array $times, $now ) {
	$recent = array_filter(
		$times,
		function ( $t ) use ( $now ) {
			return (int) $now - (int) $t < CHKM_CONVERSATION_BURST_WINDOW;
		}
	);
	return count( $recent ) < CHKM_CONVERSATION_BURST;
}

/**
 * The first name of a display name ("Ana Diaz" -> "Ana").
 *
 * @param string $name Display name.
 * @return string
 */
function chkm_first_name( $name ) {
	$parts = preg_split( '/\s+/', trim( (string) $name ) );
	return (string) ( $parts[0] ?? '' );
}

// ---------------------------------------------------------------------------
// Module
// ---------------------------------------------------------------------------

/**
 * Whether a workspace has "Messages with families" on. Any workspace type can
 * switch it on: it works on check-ins, whatever the activity.
 *
 * @param int|object|null $workspace Workspace row or id.
 * @return bool
 */
function chkm_messaging_on( $workspace ) {
	$workspace = is_object( $workspace ) ? $workspace : chkm_get_workspace( (int) $workspace );
	return chkm_workspace_has_module( $workspace, 'messaging' );
}

/**
 * Switch "Messages with families" on, once, for workspaces that already
 * check people in, when a site updates to the version that adds it (Message
 * parent worked there before it was a module).
 */
function chkm_conversations_upgrade() {
	global $wpdb;
	$from = (int) get_option( 'chkm_db_version' );
	if ( ! $from || $from >= 19 ) {
		return;
	}
	$table = chkm_table( 'workspaces' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	foreach ( (array) $wpdb->get_results( "SELECT id, modules FROM {$table}" ) as $ws ) {
		$modules = chkm_workspace_module_list( $ws );
		if ( in_array( 'checkin', $modules, true ) && ! in_array( 'messaging', $modules, true ) ) {
			$modules[] = 'messaging';
			$wpdb->update( $table, array( 'modules' => wp_json_encode( array_values( $modules ) ) ), array( 'id' => (int) $ws->id ) );
		}
	}
}

// ---------------------------------------------------------------------------
// Storage
// ---------------------------------------------------------------------------

/**
 * One conversation.
 *
 * @param int $id Conversation id.
 * @return object|null
 */
function chkm_get_conversation( $id ) {
	global $wpdb;
	$table = chkm_table( 'conversations' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) );
}

/**
 * The conversation a reply link opens.
 *
 * @param string $key Its reply_key.
 * @return object|null
 */
function chkm_conversation_by_key( $key ) {
	global $wpdb;
	$key = preg_replace( '/[^A-Za-z0-9]/', '', (string) $key );
	if ( 32 !== strlen( $key ) ) {
		return null;
	}
	$table = chkm_table( 'conversations' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE reply_key = %s", $key ) );
	return $row && hash_equals( (string) $row->reply_key, $key ) ? $row : null;
}

/**
 * A conversation's messages, oldest first.
 *
 * @param int $conversation_id Conversation id.
 * @return object[]
 */
function chkm_conversation_messages( $conversation_id ) {
	global $wpdb;
	$table = chkm_table( 'conversation_messages' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE conversation_id = %d ORDER BY id ASC", absint( $conversation_id ) ) );
}

/**
 * The conversation for a check-in's family in this session: one per household
 * (or, for a guest, per check-in) per activity session, made when missing.
 *
 * @param object $event   Event row.
 * @param object $checkin Attendance row (a check-in).
 * @param bool   $create  Make it when there is none.
 * @return object|null
 */
function chkm_conversation_for_checkin( $event, $checkin, $create = true ) {
	global $wpdb;
	$table   = chkm_table( 'conversations' );
	$session = (string) ( $checkin->session_date ?? '' );
	$hid     = (int) ( $checkin->household_id ?? 0 );
	$sql     = '' === $session ? 'session_date IS NULL' : $wpdb->prepare( 'session_date = %s', $session );
	if ( $hid ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $sql is prepared.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND household_id = %d AND {$sql} ORDER BY id DESC LIMIT 1", absint( $event->id ), $hid ) );
	} else {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND household_id IS NULL AND checkin_id = %d ORDER BY id DESC LIMIT 1", absint( $event->id ), absint( $checkin->id ) ) );
	}
	if ( $row ) {
		chkm_conversation_add_person( $row, $checkin );
		return chkm_get_conversation( (int) $row->id );
	}
	if ( ! $create || ! chkm_messaging_on( (int) $event->workspace_id ) ) {
		return null;
	}
	$home  = $hid ? chkm_get_household( $hid ) : null;
	$label = $home ? chkm_household_display_name( $home ) : (string) $checkin->member_name;
	$now   = current_time( 'mysql', true );
	$ok    = $wpdb->insert(
		$table,
		array(
			'workspace_id' => absint( $event->workspace_id ),
			'event_id'     => absint( $event->id ),
			'session_date' => '' === $session ? null : $session,
			'household_id' => $hid ? $hid : null,
			'checkin_id'   => absint( $checkin->id ),
			'label'        => mb_substr( $label, 0, 191 ),
			'people'       => mb_substr( (string) $checkin->member_name, 0, 255 ),
			'room_ids'     => ! empty( $checkin->room_id ) ? (string) (int) $checkin->room_id : '',
			'reply_key'    => wp_generate_password( 32, false, false ),
			'practice'     => function_exists( 'chkm_is_practice_workspace' ) && chkm_is_practice_workspace( (int) $event->workspace_id ) ? 1 : 0,
			'created_at'   => $now,
			'last_at'      => $now,
		)
	);
	return $ok ? chkm_get_conversation( (int) $wpdb->insert_id ) : null;
}

/**
 * Add a checked-in person (and their room) to a conversation's "about" list.
 *
 * @param object $conversation Conversation row.
 * @param object $checkin      Attendance row.
 */
function chkm_conversation_add_person( $conversation, $checkin ) {
	global $wpdb;
	$people = array_filter( array_map( 'trim', explode( ',', (string) $conversation->people ) ) );
	$rooms  = chkm_parse_room_ids( (string) $conversation->room_ids );
	$name   = trim( (string) $checkin->member_name );
	$room   = (int) ( $checkin->room_id ?? 0 );
	$change = false;
	if ( '' !== $name && ! in_array( $name, $people, true ) ) {
		$people[] = $name;
		$change   = true;
	}
	if ( $room && ! in_array( $room, $rooms, true ) ) {
		$rooms[] = $room;
		$change  = true;
	}
	if ( $change ) {
		$wpdb->update(
			chkm_table( 'conversations' ),
			array(
				'people'   => mb_substr( implode( ', ', $people ), 0, 255 ),
				'room_ids' => implode( ',', $rooms ),
			),
			array( 'id' => (int) $conversation->id )
		);
	}
}

/**
 * Add a message to a conversation and mark it unread for the other side.
 *
 * @param object $conversation Conversation row.
 * @param string $sender       staff or family.
 * @param string $kind         Key of chkm_conversation_kinds().
 * @param string $body         Text (cleaned here).
 * @param int    $user_id      Who wrote it (0 for a guest or nobody).
 * @return int|false Message id.
 */
function chkm_add_conversation_message( $conversation, $sender, $kind, $body, $user_id = 0 ) {
	global $wpdb;
	$body = 'urgent' === $kind ? trim( wp_strip_all_tags( (string) $body ) ) : chkm_conversation_clean_text( $body );
	if ( '' === $body || ! in_array( $sender, array( 'staff', 'family' ), true ) ) {
		return false;
	}
	$user = $user_id ? get_userdata( (int) $user_id ) : null;
	$now  = current_time( 'mysql', true );
	$ok   = $wpdb->insert(
		chkm_table( 'conversation_messages' ),
		array(
			'conversation_id' => (int) $conversation->id,
			'sender'          => $sender,
			'kind'            => isset( chkm_conversation_kinds()[ $kind ] ) ? $kind : 'message',
			'user_id'         => $user ? (int) $user->ID : null,
			'sender_name'     => $user ? mb_substr( (string) $user->display_name, 0, 191 ) : '',
			'body'            => $body,
			'created_at'      => $now,
		)
	);
	if ( ! $ok ) {
		return false;
	}
	$id     = (int) $wpdb->insert_id;
	$update = array(
		'last_at'   => $now,
		'last_from' => $sender,
	);
	if ( 'family' === $sender ) {
		$update['staff_unread']  = 1;
		$update['staff_seen_by'] = null;
		$update['staff_seen_at'] = null;
	} else {
		$update['family_unread'] = 1;
	}
	$wpdb->update( chkm_table( 'conversations' ), $update, array( 'id' => (int) $conversation->id ) );
	return $id;
}

/**
 * Where a conversation opens in the app: with its key for the family (a link
 * in a text works on any phone), by id for staff.
 *
 * @param object $conversation Conversation row.
 * @param string $side         family or staff.
 * @return string
 */
function chkm_conversation_url( $conversation, $side = 'family' ) {
	if ( 'staff' === $side ) {
		return chkm_app_url(
			array(
				's' => 'messages',
				'c' => (int) $conversation->id,
			)
		);
	}
	return chkm_app_url(
		array(
			's'          => 'messages',
			'chkm_reply' => (string) $conversation->reply_key,
		)
	);
}

/**
 * Whether the family may still reply: someone is checked in, or the last
 * check-out was less than CHKM_CONVERSATION_GRACE ago.
 *
 * @param object   $conversation Conversation row.
 * @param int|null $now          Unix time; now when null.
 * @return bool
 */
function chkm_conversation_is_open( $conversation, $now = null ) {
	global $wpdb;
	if ( ! chkm_messaging_on( (int) $conversation->workspace_id ) ) {
		return false;
	}
	$now   = null === $now ? time() : (int) $now;
	$table = chkm_table( 'attendance' );
	$where = ! empty( $conversation->household_id )
		? $wpdb->prepare( 'household_id = %d', (int) $conversation->household_id )
		: $wpdb->prepare( 'id = %d', (int) $conversation->checkin_id );
	$sess  = empty( $conversation->session_date ) ? 'session_date IS NULL' : $wpdb->prepare( 'session_date = %s', $conversation->session_date );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $where and $sess are prepared.
	$ins = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE event_id = %d AND action = 'check_in' AND {$where} AND {$sess}", (int) $conversation->event_id ) ) );
	if ( ! $ins ) {
		return false;
	}
	$in   = implode( ',', $ins );
	$outs = (array) $wpdb->get_results( "SELECT checkin_id, created_at FROM {$table} WHERE action = 'check_out' AND checkin_id IN ({$in})" );
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$closed  = array();
	$last_at = null;
	foreach ( $outs as $out ) {
		$closed[ (int) $out->checkin_id ] = true;
		$ts                               = strtotime( $out->created_at . ' UTC' );
		$last_at                          = null === $last_at ? $ts : max( $last_at, $ts );
	}
	return chkm_conversation_open_rule( count( $closed ) < count( array_unique( $ins ) ), $last_at, $now );
}

/**
 * The accounts that speak for a conversation's family: the household's owner
 * and co-parents, and whoever checked the children in.
 *
 * @param object $conversation Conversation row.
 * @return int[]
 */
function chkm_conversation_family_user_ids( $conversation ) {
	$ids     = ! empty( $conversation->household_id ) ? chkm_household_user_ids( (int) $conversation->household_id ) : array();
	$checkin = chkm_get_attendance( (int) $conversation->checkin_id );
	if ( $checkin && ! empty( $checkin->user_id ) ) {
		$ids[] = (int) $checkin->user_id;
	}
	return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
}

/**
 * Whether someone may read a conversation as its workspace's staff: the
 * owner, a leader (edit_workspace), or someone who may message families
 * whose rooms (if limited) include one of the conversation's.
 *
 * @param object $conversation Conversation row.
 * @param int    $user_id      User id; 0 for the current user.
 * @return bool
 */
function chkm_conversation_staff_may_see( $conversation, $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	$ws_id   = (int) $conversation->workspace_id;
	if ( ! $user_id || ( function_exists( 'chkm_acting_station' ) && chkm_acting_station() ) ) {
		return false;
	}
	$ws = chkm_get_workspace( $ws_id );
	if ( ! $ws ) {
		return false;
	}
	if ( (int) $ws->owner_id === $user_id || chkm_can( 'edit_workspace', $ws_id, $user_id ) ) {
		return true;
	}
	if ( ! chkm_can( 'message_people', $ws_id, $user_id ) ) {
		return false;
	}
	$limits = chkm_user_room_ids( $ws_id, $user_id );
	return ! $limits || (bool) array_intersect( $limits, chkm_parse_room_ids( (string) $conversation->room_ids ) );
}

/**
 * How someone may open a conversation: as its family, as staff, or not.
 *
 * @param object $conversation Conversation row.
 * @param string $key          The reply key they came with ('' for none).
 * @param int    $user_id      User id; 0 for the current user.
 * @return string family, staff or ''.
 */
function chkm_conversation_access( $conversation, $key = '', $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( ! $conversation || ( function_exists( 'chkm_acting_station' ) && chkm_acting_station() ) ) {
		return '';
	}
	if ( $user_id && in_array( $user_id, chkm_conversation_family_user_ids( $conversation ), true ) ) {
		return 'family';
	}
	if ( chkm_conversation_staff_may_see( $conversation, $user_id ) ) {
		return 'staff';
	}
	if ( '' !== (string) $key && hash_equals( (string) $conversation->reply_key, (string) $key ) ) {
		return 'family';
	}
	return '';
}

/**
 * Recent conversations of the signed-in person's family (last 7 days), newest first.
 *
 * @param int $user_id User id.
 * @return object[]
 */
function chkm_family_conversations( $user_id ) {
	global $wpdb;
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return array();
	}
	$home  = chkm_get_household_for_user( $user_id );
	$conv  = chkm_table( 'conversations' );
	$att   = chkm_table( 'attendance' );
	$since = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
	$hid   = $home ? (int) $home->id : 0;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
	$sql = $wpdb->prepare( "SELECT c.* FROM {$conv} c WHERE c.last_at >= %s AND c.last_from <> '' AND ( c.household_id = %d OR c.checkin_id IN (SELECT id FROM {$att} WHERE user_id = %d) ) ORDER BY c.last_at DESC LIMIT 20", $since, $hid ? $hid : -1, $user_id );
	return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
}

/**
 * Recent conversations staff may read (last 7 days), unread replies first.
 *
 * @param int      $user_id  User id.
 * @param int|null $event_id Only this activity's.
 * @return object[]
 */
function chkm_staff_conversations( $user_id, $event_id = null ) {
	global $wpdb;
	$user_id = absint( $user_id );
	$ws_ids  = chkm_conversation_staff_workspaces( $user_id );
	if ( ! $ws_ids ) {
		return array();
	}
	$conv  = chkm_table( 'conversations' );
	$in    = implode( ',', $ws_ids );
	$since = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
	$and   = null === $event_id ? '' : $wpdb->prepare( ' AND c.event_id = %d', absint( $event_id ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $in holds integers only; $and is prepared.
	$sql  = $wpdb->prepare( "SELECT c.* FROM {$conv} c WHERE c.workspace_id IN ({$in}) AND c.last_at >= %s{$and} AND c.last_from <> '' ORDER BY c.staff_unread DESC, c.last_at DESC LIMIT 100", $since );
	$rows = (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
	return array_values(
		array_filter(
			$rows,
			function ( $row ) use ( $user_id ) {
				return chkm_conversation_staff_may_see( $row, $user_id );
			}
		)
	);
}

/**
 * Workspaces where someone may read families' conversations at all.
 *
 * @param int $user_id User id.
 * @return int[]
 */
function chkm_conversation_staff_workspaces( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || ( function_exists( 'chkm_acting_station' ) && chkm_acting_station() ) ) {
		return array();
	}
	$ids = chkm_workspace_ids_where( array( 'message_people', 'edit_workspace' ), $user_id );
	$out = array();
	foreach ( chkm_get_workspaces( array( 'practice' => 'any' ) ) as $ws ) {
		if ( ( (int) $ws->owner_id === $user_id || in_array( (int) $ws->id, $ids, true ) ) && chkm_messaging_on( $ws ) ) {
			$out[] = (int) $ws->id;
		}
	}
	return $out;
}

/**
 * Conversations of an activity's check-ins, keyed by check-in id, for Who's here.
 *
 * @param object   $event Event row.
 * @param object[] $rows  Open check-ins.
 * @return array<int, object>
 */
function chkm_conversations_for_rows( $event, array $rows ) {
	global $wpdb;
	if ( ! $rows ) {
		return array();
	}
	$table = chkm_table( 'conversations' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$all     = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND last_at >= %s ORDER BY id ASC", absint( $event->id ), gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) ) );
	$by_home = array();
	$by_in   = array();
	foreach ( $all as $c ) {
		if ( ! empty( $c->household_id ) ) {
			$by_home[ (int) $c->household_id . '|' . (string) $c->session_date ] = $c;
		} else {
			$by_in[ (int) $c->checkin_id ] = $c;
		}
	}
	$out = array();
	foreach ( $rows as $row ) {
		$key = (int) $row->household_id . '|' . (string) $row->session_date;
		if ( ! empty( $row->household_id ) && isset( $by_home[ $key ] ) ) {
			$out[ (int) $row->id ] = $by_home[ $key ];
		} elseif ( isset( $by_in[ (int) $row->id ] ) ) {
			$out[ (int) $row->id ] = $by_in[ (int) $row->id ];
		}
	}
	return $out;
}

/**
 * How many conversations have a reply no staff member opened yet.
 *
 * @param int      $user_id  User id.
 * @param int|null $event_id Only this activity's.
 * @return int
 */
function chkm_staff_unread_count( $user_id, $event_id = null ) {
	return count(
		array_filter(
			chkm_staff_conversations( $user_id, $event_id ),
			function ( $c ) {
				return ! empty( $c->staff_unread );
			}
		)
	);
}

// ---------------------------------------------------------------------------
// Sending
// ---------------------------------------------------------------------------

/**
 * Send a staff message to a conversation's family and keep it: an app
 * notification that opens the conversation, else a text or email with the
 * reply link.
 *
 * @param object $event        Event row.
 * @param object $conversation Conversation row.
 * @param string $text         The message.
 * @param string $kind         message (urgent and received are sent by their own code).
 * @return array chkm_send_message()'s result plus to (recipient) and message_id.
 */
function chkm_conversation_send_to_family( $event, $conversation, $text, $kind = 'message' ) {
	$checkin        = chkm_get_attendance( (int) $conversation->checkin_id );
	$to             = $checkin ? chkm_parent_message_recipient( $checkin ) : array(
		'user_ids' => array(),
		'email'    => '',
		'phone'    => '',
		'prefers'  => 'email',
		'label'    => (string) $conversation->label,
	);
	$to['user_ids'] = array_values( array_unique( array_merge( $to['user_ids'], chkm_conversation_family_user_ids( $conversation ) ) ) );
	$message_id     = chkm_add_conversation_message( $conversation, 'staff', $kind, $text, get_current_user_id() );
	$ws             = chkm_event_workspace( $event );
	$sender         = wp_get_current_user();
	$link           = chkm_conversation_url( $conversation );
	/* translators: %s: workspace or activity name */
	$subject = sprintf( __( 'Message from %s', 'checkmate-checkin' ), $ws ? $ws->name : $event->title );
	/* translators: 1: message, 2: staff member's name */
	$body              = sprintf( __( "%1\$s\n\nSent by %2\$s.", 'checkmate-checkin' ), $text, $sender->display_name ) . "\n\n" . chkm_conversation_reply_line( $link );
	$out               = chkm_send_message(
		$to,
		array(
			'subject'      => $subject,
			'body'         => $body,
			'short'        => ( $ws ? $ws->name . ': ' : '' ) . $text,
			'text'         => ( $ws ? $ws->name . ': ' : '' ) . $text . ' ' . chkm_conversation_reply_line( $link ),
			'push'         => $text,
			'url'          => $link,
			'tag'          => 'chkm-conv-' . (int) $conversation->id,
			'workspace_id' => (int) $event->workspace_id,
			'event_id'     => (int) $event->id,
			'org_id'       => chkm_branding_org_id( $event, (int) $event->workspace_id ),
		)
	);
	$out['to']         = $to;
	$out['message_id'] = $message_id;
	return $out;
}

/**
 * The line that ends a text or email to a family.
 *
 * @param string $link Reply link.
 * @return string
 */
function chkm_conversation_reply_line( $link ) {
	/* translators: %s: link */
	return sprintf( __( 'Reply in the app: %s', 'checkmate-checkin' ), $link );
}

/**
 * Keep an urgent message in each family's conversation and return the reply
 * link to put in its text and email.
 *
 * @param string $message        The urgent message.
 * @param int[]  $attendance_ids The family's open check-ins.
 * @return object|null The conversation.
 */
function chkm_conversation_note_urgent( $message, array $attendance_ids ) {
	foreach ( $attendance_ids as $id ) {
		$checkin = chkm_get_attendance( (int) $id );
		$event   = $checkin ? chkm_get_event( (int) $checkin->event_id ) : null;
		if ( ! $event ) {
			continue;
		}
		$conversation = chkm_conversation_for_checkin( $event, $checkin );
		if ( ! $conversation ) {
			return null;
		}
		foreach ( $attendance_ids as $other ) {
			$row = (int) $other !== (int) $id ? chkm_get_attendance( (int) $other ) : null;
			if ( $row && (int) $row->event_id === (int) $event->id ) {
				chkm_conversation_add_person( chkm_get_conversation( (int) $conversation->id ), $row );
			}
		}
		chkm_add_conversation_message( $conversation, 'staff', 'urgent', $message, get_current_user_id() );
		return chkm_get_conversation( (int) $conversation->id );
	}
	return null;
}

/**
 * Keep a "received in room" note in a family's conversation.
 *
 * @param object   $event Event row.
 * @param object[] $rows  The family's check-ins just verified.
 * @param string   $text  The note.
 * @return object|null The conversation.
 */
function chkm_conversation_note_received( $event, array $rows, $text ) {
	$conversation = null;
	foreach ( $rows as $row ) {
		$conversation = $conversation ? $conversation : chkm_conversation_for_checkin( $event, $row );
		if ( $conversation ) {
			chkm_conversation_add_person( chkm_get_conversation( (int) $conversation->id ), $row );
		}
	}
	if ( $conversation ) {
		chkm_add_conversation_message( $conversation, 'staff', 'received', $text, get_current_user_id() );
	}
	return $conversation;
}

/**
 * Staff who hear about a family's reply: those working in the children's
 * rooms now who may message families; when none, everyone who may see the
 * conversation except owners and leaders who did not ask; plus anyone who
 * asked for every reply in the workspace.
 *
 * @param object $conversation Conversation row.
 * @param int    $except       User id to leave out (who wrote).
 * @return int[]
 */
function chkm_conversation_staff_to_notify( $conversation, $except = 0 ) {
	$event = chkm_get_event( (int) $conversation->event_id );
	$ws_id = (int) $conversation->workspace_id;
	$rooms = chkm_parse_room_ids( (string) $conversation->room_ids );
	$ids   = array();
	if ( $event && $rooms ) {
		foreach ( chkm_room_staff_now( $event ) as $room_id => $people ) {
			if ( in_array( (int) $room_id, $rooms, true ) ) {
				foreach ( array_keys( $people ) as $uid ) {
					if ( chkm_conversation_staff_may_see( $conversation, (int) $uid ) ) {
						$ids[] = (int) $uid;
					}
				}
			}
		}
	}
	if ( ! $ids ) {
		foreach ( chkm_get_workspace_people( $ws_id ) as $person ) {
			$uid = (int) $person->user_id;
			if ( chkm_can( 'message_people', $ws_id, $uid ) && ! chkm_can( 'edit_workspace', $ws_id, $uid ) && chkm_conversation_staff_may_see( $conversation, $uid ) ) {
				$ids[] = $uid;
			}
		}
	}
	if ( ! $ids ) {
		// Nobody on staff may message families: tell the leaders.
		foreach ( chkm_get_workspace_people( $ws_id ) as $person ) {
			if ( chkm_can( 'edit_workspace', $ws_id, (int) $person->user_id ) ) {
				$ids[] = (int) $person->user_id;
			}
		}
	}
	foreach ( chkm_get_workspace_people( $ws_id ) as $person ) {
		if ( chkm_wants_every_reply( (int) $person->user_id, $ws_id ) && chkm_conversation_staff_may_see( $conversation, (int) $person->user_id ) ) {
			$ids[] = (int) $person->user_id;
		}
	}
	$ws = chkm_get_workspace( $ws_id );
	if ( $ws && $ws->owner_id && chkm_wants_every_reply( (int) $ws->owner_id, $ws_id ) ) {
		$ids[] = (int) $ws->owner_id;
	}
	$ids = array_unique( array_filter( array_map( 'intval', $ids ) ) );
	return array_values( array_diff( $ids, array( (int) $except ) ) );
}

/**
 * Whether someone asked to hear about every family reply in a workspace.
 *
 * @param int $user_id      User id.
 * @param int $workspace_id Workspace id.
 * @return bool
 */
function chkm_wants_every_reply( $user_id, $workspace_id ) {
	$list = (array) get_user_meta( (int) $user_id, CHKM_REPLY_NOTIFY_META, true );
	return in_array( (int) $workspace_id, array_map( 'intval', $list ), true );
}

/**
 * Turn "every reply" on or off for someone in a workspace.
 *
 * @param int  $user_id      User id.
 * @param int  $workspace_id Workspace id.
 * @param bool $on           On.
 */
function chkm_set_wants_every_reply( $user_id, $workspace_id, $on ) {
	$list = array_map( 'intval', array_filter( (array) get_user_meta( (int) $user_id, CHKM_REPLY_NOTIFY_META, true ) ) );
	$list = array_diff( $list, array( (int) $workspace_id ) );
	if ( $on ) {
		$list[] = (int) $workspace_id;
	}
	update_user_meta( (int) $user_id, CHKM_REPLY_NOTIFY_META, array_values( array_unique( $list ) ) );
}

/**
 * Keep a family's reply and tell the staff.
 *
 * @param object $conversation Conversation row.
 * @param string $text         The reply.
 * @return true|WP_Error
 */
function chkm_conversation_family_reply( $conversation, $text ) {
	global $wpdb;
	$text = chkm_conversation_clean_text( $text );
	if ( '' === $text ) {
		return new WP_Error( 'empty', __( 'Write your reply first.', 'checkmate-checkin' ) );
	}
	if ( ! chkm_conversation_is_open( $conversation ) ) {
		return new WP_Error( 'closed', __( 'This conversation is closed. Please contact the organizers directly.', 'checkmate-checkin' ) );
	}
	$table = chkm_table( 'conversation_messages' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$times = array_map( 'strtotime', (array) $wpdb->get_col( $wpdb->prepare( "SELECT CONCAT(created_at, ' UTC') FROM {$table} WHERE conversation_id = %d AND sender = 'family' AND created_at >= %s", (int) $conversation->id, gmdate( 'Y-m-d H:i:s', time() - CHKM_CONVERSATION_BURST_WINDOW ) ) ) );
	if ( ! chkm_conversation_rate_ok( $times, time() ) ) {
		return new WP_Error( 'busy', __( 'You sent several replies just now. Please wait a few minutes, or speak to a staff member.', 'checkmate-checkin' ) );
	}
	$uid = get_current_user_id();
	if ( ! chkm_add_conversation_message( $conversation, 'family', 'reply', $text, $uid ) ) {
		return new WP_Error( 'db', __( 'Your reply could not be saved. Please try again.', 'checkmate-checkin' ) );
	}
	chkm_log(
		'family_replied',
		(int) $conversation->workspace_id,
		'conversation',
		(int) $conversation->id,
		array(
			'family'  => (string) $conversation->label,
			'person'  => (string) $conversation->people,
			'message' => $text,
		)
	);
	$event = chkm_get_event( (int) $conversation->event_id );
	$ws    = chkm_get_workspace( (int) $conversation->workspace_id );
	/* translators: %s: family */
	$subject = sprintf( __( 'Reply from %s', 'checkmate-checkin' ), (string) $conversation->label );
	$url     = chkm_conversation_url( $conversation, 'staff' );
	/* translators: 1: people the conversation is about, 2: the reply */
	$short = sprintf( __( 'About %1$s: %2$s', 'checkmate-checkin' ), (string) $conversation->people, $text );
	foreach ( chkm_conversation_staff_to_notify( $conversation, $uid ) as $staff_id ) {
		$user = get_userdata( $staff_id );
		if ( ! $user ) {
			continue;
		}
		chkm_send_message(
			array(
				'user_id' => $staff_id,
				'email'   => (string) $user->user_email,
			),
			array(
				'subject'      => $subject,
				'body'         => $short . "\n\n" . ( $ws ? $ws->name . "\n" : '' ) . $url,
				'short'        => $short,
				'url'          => $url,
				'tag'          => 'chkm-conv-staff-' . (int) $conversation->id,
				'workspace_id' => (int) $conversation->workspace_id,
				'event_id'     => (int) $conversation->event_id,
				'org_id'       => $event ? chkm_branding_org_id( $event, (int) $conversation->workspace_id ) : null,
			)
		);
	}
	return true;
}

/**
 * Mark a conversation's replies as opened by a staff member.
 *
 * @param object $conversation Conversation row.
 */
function chkm_conversation_staff_seen( $conversation ) {
	global $wpdb;
	if ( empty( $conversation->staff_unread ) ) {
		return;
	}
	$wpdb->update(
		chkm_table( 'conversations' ),
		array(
			'staff_unread'  => 0,
			'staff_seen_by' => get_current_user_id(),
			'staff_seen_at' => current_time( 'mysql', true ),
		),
		array( 'id' => (int) $conversation->id )
	);
}

/**
 * Mark a conversation's staff messages as read by the family.
 *
 * @param object $conversation Conversation row.
 */
function chkm_conversation_family_seen( $conversation ) {
	global $wpdb;
	if ( ! empty( $conversation->family_unread ) ) {
		$wpdb->update( chkm_table( 'conversations' ), array( 'family_unread' => 0 ), array( 'id' => (int) $conversation->id ) );
	}
}

// ---------------------------------------------------------------------------
// Form handler
// ---------------------------------------------------------------------------

add_action( 'admin_post_chkm_conversation', 'chkm_handle_conversation' );
add_action( 'admin_post_nopriv_chkm_conversation', 'chkm_handle_conversation' );
/** Form handler: a reply (family or staff), or "every reply" on or off. */
function chkm_handle_conversation() {
	check_admin_referer( 'chkm_conversation' );
	$post = wp_unslash( $_POST );
	$op   = sanitize_key( (string) ( $post['op'] ?? '' ) );
	$key  = preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $post['chkm_reply'] ?? '' ) );

	if ( 'notify_all' === $op ) {
		$ws_id = absint( $post['workspace_id'] ?? 0 );
		if ( ! is_user_logged_in() || ! in_array( $ws_id, chkm_conversation_staff_workspaces( get_current_user_id() ), true ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
		}
		chkm_set_wants_every_reply( get_current_user_id(), $ws_id, ! empty( $post['on'] ) );
		wp_safe_redirect(
			chkm_app_url(
				array(
					's' => 'messages',
					'm' => 'reply_notify_saved',
				)
			)
		);
		exit;
	}

	$conversation = '' !== $key ? chkm_conversation_by_key( $key ) : chkm_get_conversation( absint( $post['conversation_id'] ?? 0 ) );
	$side         = $conversation ? chkm_conversation_access( $conversation, $key ) : '';
	if ( '' === $side ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$back = function ( $msg ) use ( $conversation, $side, $key ) {
		$url = 'family' === $side && '' !== $key ? chkm_conversation_url( $conversation ) : chkm_conversation_url( $conversation, 'staff' );
		wp_safe_redirect( add_query_arg( 'm', $msg, $url ) . '#chkm-conv-end' );
		exit;
	};
	if ( 'family' === $side ) {
		$done = chkm_conversation_family_reply( $conversation, (string) ( $post['message'] ?? '' ) );
		$back( is_wp_error( $done ) ? 'conv_' . $done->get_error_code() : 'conv_sent' );
	}
	// Staff: chkm_conversation_access() checked they may see it.
	$event = chkm_get_event( (int) $conversation->event_id );
	if ( ! $event || chkm_emergency_only( (int) $conversation->workspace_id ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$text = chkm_conversation_clean_text( (string) ( $post['message'] ?? '' ) );
	if ( '' === $text ) {
		$back( 'conv_empty' );
	}
	chkm_conversation_staff_seen( $conversation );
	$result = chkm_conversation_send_to_family( $event, $conversation, $text );
	chkm_log(
		'parent_messaged',
		(int) $conversation->workspace_id,
		'attendance',
		(int) $conversation->checkin_id,
		array(
			'family'       => (string) $conversation->label,
			'person'       => (string) $conversation->people,
			'message'      => $text,
			'how'          => chkm_parent_message_how( $result ),
			'ok'           => chkm_message_sent( $result ) || ! empty( $result['dry_run'] ),
			'conversation' => (int) $conversation->id,
		)
	);
	$back( 'conv_sent_staff' );
}

/**
 * Messages after a conversation form.
 *
 * @return array<string, array{0: bool, 1: string}>
 */
function chkm_conversation_messages_text() {
	return array(
		'conv_sent'          => array( true, __( 'Sent. The staff will see your reply.', 'checkmate-checkin' ) ),
		'conv_sent_staff'    => array( true, __( 'Sent to the family.', 'checkmate-checkin' ) ),
		'conv_empty'         => array( false, __( 'Write your reply first.', 'checkmate-checkin' ) ),
		'conv_closed'        => array( false, __( 'This conversation is closed. Please contact the organizers directly.', 'checkmate-checkin' ) ),
		'conv_busy'          => array( false, __( 'You sent several replies just now. Please wait a few minutes, or speak to a staff member.', 'checkmate-checkin' ) ),
		'conv_db'            => array( false, __( 'Your reply could not be saved. Please try again.', 'checkmate-checkin' ) ),
		'reply_notify_saved' => array( true, __( 'Saved.', 'checkmate-checkin' ) ),
	);
}
