<?php
/**
 * Messaging inside a workspace (module "messaging", "Messages with families").
 *
 * A conversation is a shared thread between a workspace's staff and one
 * family, or its whole team:
 * - family: one ongoing conversation per household in a workspace (or per
 *   account without a household, per registration made without an account,
 *   or per guest check-in). It holds "Message parent" notes, urgent
 *   messages, "Received in room" notes, group messages and the family's
 *   replies, whatever activity they were about. A family (or a volunteer, or
 *   someone registered) can also start it with "Message the organizers".
 * - team: one per workspace, for everyone who holds a role there and the
 *   coordinators ("running late", "need a sub").
 *
 * Shared, never private: the workspace owner and leaders (edit_workspace)
 * see every family conversation; staff who may message people see those of
 * their rooms (a role limited to some rooms sees only those). Families see
 * "<workspace> staff · <first name>", never a one-to-one chat with a person.
 * Messages go to adult accounts and household contacts, never to children.
 *
 * Families reply in the app. A text or email ends with a link carrying the
 * conversation's own key, so a guest or someone who registered without an
 * account can answer too. Texts are never read back.
 *
 * Staff can archive a conversation; a new message brings it back. The
 * workspace owner and leaders (edit_workspace) can also delete one for
 * everyone, and a workspace can delete messages older than a set number of
 * days (message_keep_days) on its own. A guest
 * check-in's conversation takes replies until CHKM_CONVERSATION_GRACE after
 * the guest's check-out, since nothing else ties a guest to the workspace.
 *
 * Group messages (includes/broadcasts.php) put one message into many family
 * conversations, so each family's reply stays between it and the staff.
 *
 * Every message is also written to the workspace's log; the privacy tools
 * export, erase and expire them with urgent messages (keep_messages).
 *
 * The functions down to chkm_conversation_is_archived() hold no WordPress state.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How long after a guest's check-out the guest may still reply (seconds). */
define( 'CHKM_CONVERSATION_GRACE', 2 * HOUR_IN_SECONDS );

/** Messages one side may send to a conversation in CHKM_CONVERSATION_BURST_WINDOW. */
define( 'CHKM_CONVERSATION_BURST', 6 );

/** Window for CHKM_CONVERSATION_BURST (seconds). */
define( 'CHKM_CONVERSATION_BURST_WINDOW', 10 * MINUTE_IN_SECONDS );

/** Quiet days after which a conversation leaves the staff inbox (archived). */
define( 'CHKM_CONVERSATION_IDLE_DAYS', 30 );

/** User meta: workspace ids whose every family message the person wants to hear about. */
define( 'CHKM_REPLY_NOTIFY_META', 'chkm_reply_notify_all' );

/** User meta: workspace ids whose group messages the person muted. */
define( 'CHKM_MUTED_META', 'chkm_muted_workspaces' );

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
		'group'    => __( 'To everyone', 'checkmate-checkin' ),
		'reply'    => __( 'Reply', 'checkmate-checkin' ),
	);
}

/**
 * Typed text made safe to keep: tags removed, spaces folded (line breaks
 * kept), cut to a length.
 *
 * @param string $text Typed text.
 * @param int    $max  Longest (defaults to CHKM_PARENT_MESSAGE_MAX).
 * @return string
 */
function chkm_conversation_clean_text( $text, $max = 0 ) {
	$text  = str_replace( array( "\r\n", "\r" ), "\n", wp_strip_all_tags( (string) $text ) );
	$lines = array_map(
		function ( $line ) {
			return trim( preg_replace( '/[ \t]+/', ' ', $line ) );
		},
		explode( "\n", $text )
	);
	$text  = trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $lines ) ) );
	return mb_substr( $text, 0, $max ? (int) $max : CHKM_PARENT_MESSAGE_MAX );
}

/**
 * Whether a guest may still reply.
 *
 * @param bool     $has_open The guest is still checked in.
 * @param int|null $last_out Unix time of the check-out (null for none).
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
 * Whether one more message fits the burst limit.
 *
 * @param int[] $times Unix times of that side's recent messages.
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

/**
 * Whether a conversation is out of the inbox: archived by staff, or quiet
 * for CHKM_CONVERSATION_IDLE_DAYS.
 *
 * @param object $conversation Conversation row (status, last_at).
 * @param int    $now          Unix time.
 * @return bool
 */
function chkm_conversation_is_archived( $conversation, $now ) {
	if ( 'archived' === (string) $conversation->status ) {
		return true;
	}
	return (int) $now - strtotime( $conversation->last_at . ' UTC' ) > CHKM_CONVERSATION_IDLE_DAYS * DAY_IN_SECONDS;
}

// ---------------------------------------------------------------------------
// Module
// ---------------------------------------------------------------------------

/**
 * Whether a workspace has "Messages with families" on. Any workspace type can
 * switch it on: it does not depend on check-in.
 *
 * @param int|object|null $workspace Workspace row or id.
 * @return bool
 */
function chkm_messaging_on( $workspace ) {
	$workspace = is_object( $workspace ) ? $workspace : chkm_get_workspace( (int) $workspace );
	return chkm_workspace_has_module( $workspace, 'messaging' );
}

/**
 * Once, when a site updates to the version that adds messaging: switch the
 * module on for workspaces that already check people in (Message parent
 * worked there before it was a module), and give "Send group messages" to
 * every role that may send urgent messages.
 */
function chkm_conversations_upgrade() {
	global $wpdb;
	$from = (int) get_option( 'chkm_db_version' );
	if ( ! $from || $from >= 20 ) {
		return;
	}
	if ( 19 === $from ) {
		// A site that ran the first conversations version (one per check-in
		// session): conversations now last, and need no activity.
		$conv = chkm_table( 'conversations' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name from chkm_table().
		$wpdb->query( "ALTER TABLE {$conv} MODIFY event_id bigint(20) unsigned NOT NULL DEFAULT 0" );
		if ( $wpdb->get_var( "SHOW COLUMNS FROM {$conv} LIKE 'session_date'" ) ) {
			$wpdb->query( "ALTER TABLE {$conv} DROP COLUMN session_date" );
		}
		// phpcs:enable
	}
	$table = chkm_table( 'workspaces' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	foreach ( (array) $wpdb->get_results( "SELECT id, modules FROM {$table}" ) as $ws ) {
		$modules = chkm_workspace_module_list( $ws );
		if ( $from < 19 && in_array( 'checkin', $modules, true ) && ! in_array( 'messaging', $modules, true ) ) {
			$modules[] = 'messaging';
			$wpdb->update( $table, array( 'modules' => wp_json_encode( array_values( $modules ) ) ), array( 'id' => (int) $ws->id ) );
		}
	}
	$roles = chkm_table( 'workspace_roles' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	foreach ( (array) $wpdb->get_results( "SELECT id, permissions FROM {$roles}" ) as $row ) {
		$perms = json_decode( (string) $row->permissions, true );
		$perms = is_array( $perms ) ? $perms : array();
		if ( in_array( 'send_alerts', $perms, true ) && ! in_array( 'send_group_messages', $perms, true ) ) {
			$perms[] = 'send_group_messages';
			$wpdb->update( $roles, array( 'permissions' => wp_json_encode( chkm_sanitize_permissions( $perms ) ) ), array( 'id' => (int) $row->id ) );
		}
	}
	chkm_reset_permission_cache();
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
	return $row && 'team' !== $row->kind && hash_equals( (string) $row->reply_key, $key ) ? $row : null;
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
 * A conversation's newest message.
 *
 * @param object $conversation Conversation row.
 * @param string $sender       Only from this side ('' for either).
 * @return object|null
 */
function chkm_conversation_last_message( $conversation, $sender = '' ) {
	global $wpdb;
	$table = chkm_table( 'conversation_messages' );
	$and   = '' !== $sender ? $wpdb->prepare( ' AND sender = %s', $sender ) : '';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $and is prepared.
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE conversation_id = %d{$and} ORDER BY id DESC LIMIT 1", (int) $conversation->id ) );
}

/**
 * Who a family conversation is with, cleaned: one of household_id, user_id,
 * registration_id or checkin_id (a guest), in that order of preference.
 *
 * @param array $who Any of those keys.
 * @return array{0: string, 1: int}|null Column and id.
 */
function chkm_conversation_who( array $who ) {
	foreach ( array( 'household_id', 'user_id', 'registration_id', 'checkin_id' ) as $col ) {
		if ( ! empty( $who[ $col ] ) ) {
			return array( $col, absint( $who[ $col ] ) );
		}
	}
	return null;
}

/**
 * A workspace's conversation with a family (or person), made when missing.
 *
 * @param int   $workspace_id Workspace id.
 * @param array $who          household_id, user_id, registration_id or checkin_id.
 * @param bool  $create       Make it when there is none.
 * @return object|null
 */
function chkm_family_conversation( $workspace_id, array $who, $create = true ) {
	global $wpdb;
	$pick = chkm_conversation_who( $who );
	if ( ! $pick || ! $workspace_id ) {
		return null;
	}
	list( $col, $id ) = $pick;
	$table            = chkm_table( 'conversations' );
	$where            = 'checkin_id' === $col ? 'checkin_id = %d AND household_id IS NULL AND user_id IS NULL AND registration_id IS NULL' : "{$col} = %d";
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table name from chkm_table(); $where from a fixed list holds the second placeholder.
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE workspace_id = %d AND kind = 'family' AND {$where} ORDER BY id DESC LIMIT 1", absint( $workspace_id ), $id ) );
	if ( $row || ! $create || ! chkm_messaging_on( (int) $workspace_id ) ) {
		return $row ? $row : null;
	}
	$label = '';
	if ( 'household_id' === $col ) {
		$home  = chkm_get_household( $id );
		$label = $home ? chkm_household_display_name( $home ) : '';
	} elseif ( 'user_id' === $col ) {
		$user  = get_userdata( $id );
		$label = $user ? (string) $user->display_name : '';
	} elseif ( 'registration_id' === $col ) {
		$reg   = chkm_get_registration( $id );
		$label = $reg ? (string) $reg->contact_name : '';
	} else {
		$att   = chkm_get_attendance( $id );
		$label = $att ? (string) $att->member_name : '';
	}
	$now          = current_time( 'mysql', true );
	$data         = array(
		'workspace_id' => absint( $workspace_id ),
		'kind'         => 'family',
		'label'        => mb_substr( '' !== $label ? $label : __( 'Family', 'checkmate-checkin' ), 0, 191 ),
		'reply_key'    => wp_generate_password( 32, false, false ),
		'status'       => 'open',
		'practice'     => function_exists( 'chkm_is_practice_workspace' ) && chkm_is_practice_workspace( (int) $workspace_id ) ? 1 : 0,
		'created_at'   => $now,
		'last_at'      => $now,
	);
	$data[ $col ] = $id;
	return $wpdb->insert( $table, $data ) ? chkm_get_conversation( (int) $wpdb->insert_id ) : null;
}

/**
 * A workspace's team conversation, made when missing.
 *
 * @param int $workspace_id Workspace id.
 * @return object|null
 */
function chkm_team_conversation( $workspace_id ) {
	global $wpdb;
	$table = chkm_table( 'conversations' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE workspace_id = %d AND kind = 'team' ORDER BY id ASC LIMIT 1", absint( $workspace_id ) ) );
	if ( $row || ! chkm_messaging_on( (int) $workspace_id ) ) {
		return $row ? $row : null;
	}
	$ws  = chkm_get_workspace( (int) $workspace_id );
	$now = current_time( 'mysql', true );
	$ok  = $wpdb->insert(
		$table,
		array(
			'workspace_id' => absint( $workspace_id ),
			'kind'         => 'team',
			'label'        => mb_substr( $ws ? $ws->name : '', 0, 191 ),
			'reply_key'    => wp_generate_password( 32, false, false ),
			'status'       => 'open',
			'practice'     => $ws && ! empty( $ws->is_practice ) ? 1 : 0,
			'created_at'   => $now,
			'last_at'      => $now,
		)
	);
	return $ok ? chkm_get_conversation( (int) $wpdb->insert_id ) : null;
}

/**
 * The conversation with a check-in's family: its household's, the account's
 * that checked in, or the guest check-in's own.
 *
 * @param object $event   Event row.
 * @param object $checkin Attendance row (a check-in).
 * @param bool   $create  Make it when there is none.
 * @return object|null
 */
function chkm_conversation_for_checkin( $event, $checkin, $create = true ) {
	$who          = array(
		'household_id' => (int) ( $checkin->household_id ?? 0 ),
		'user_id'      => (int) ( $checkin->user_id ?? 0 ),
		'checkin_id'   => (int) $checkin->id,
	);
	$conversation = chkm_family_conversation( (int) $event->workspace_id, $who, $create );
	if ( $conversation && $create ) {
		chkm_conversation_note_context( $conversation, $event, $checkin );
		$conversation = chkm_get_conversation( (int) $conversation->id );
	}
	return $conversation;
}

/**
 * Remember what a conversation was last about: the activity, the person and
 * their room (staff of that room then see it and hear about replies).
 *
 * @param object      $conversation Conversation row.
 * @param object|null $event        Event row.
 * @param object|null $checkin      Attendance row.
 */
function chkm_conversation_note_context( $conversation, $event, $checkin = null ) {
	global $wpdb;
	$update = array();
	if ( $event && (int) $conversation->event_id !== (int) $event->id ) {
		$update['event_id'] = (int) $event->id;
		$update['people']   = '';
		$update['room_ids'] = '';
		$conversation       = (object) array_merge( (array) $conversation, $update );
	}
	if ( $checkin ) {
		$people = array_filter( array_map( 'trim', explode( ',', (string) $conversation->people ) ) );
		$rooms  = chkm_parse_room_ids( (string) $conversation->room_ids );
		$name   = trim( (string) $checkin->member_name );
		$room   = (int) ( $checkin->room_id ?? 0 );
		if ( '' !== $name && ! in_array( $name, $people, true ) ) {
			$people[]         = $name;
			$update['people'] = mb_substr( implode( ', ', $people ), 0, 255 );
		}
		if ( $room && ! in_array( $room, $rooms, true ) ) {
			$rooms[]            = $room;
			$update['room_ids'] = implode( ',', $rooms );
		}
	}
	if ( $update ) {
		$wpdb->update( chkm_table( 'conversations' ), $update, array( 'id' => (int) $conversation->id ) );
	}
}

/**
 * Add a message to a conversation, bring it back to the inbox and mark it
 * unread for the other side.
 *
 * @param object $conversation Conversation row.
 * @param string $sender       staff or family.
 * @param string $kind         Key of chkm_conversation_kinds().
 * @param string $body         Text (cleaned here).
 * @param int    $user_id      Who wrote it (0 for a guest, a station or nobody).
 * @param int    $broadcast_id The group message it belongs to.
 * @return int|false Message id.
 */
function chkm_add_conversation_message( $conversation, $sender, $kind, $body, $user_id = 0, $broadcast_id = 0 ) {
	global $wpdb;
	$body = in_array( $kind, array( 'urgent', 'group' ), true ) ? chkm_conversation_clean_text( $body, 2000 ) : chkm_conversation_clean_text( $body );
	if ( '' === $body || ! in_array( $sender, array( 'staff', 'family' ), true ) ) {
		return false;
	}
	$user = $user_id ? get_userdata( (int) $user_id ) : null;
	$now  = current_time( 'mysql', true );
	$ok   = $wpdb->insert(
		chkm_table( 'conversation_messages' ),
		array(
			'conversation_id' => (int) $conversation->id,
			'broadcast_id'    => $broadcast_id ? (int) $broadcast_id : null,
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
		'status'    => 'open',
	);
	if ( 'family' === $sender ) {
		$update['staff_unread']  = 1;
		$update['staff_seen_by'] = null;
		$update['staff_seen_at'] = null;
	} elseif ( 'team' !== $conversation->kind ) {
		$update['family_unread'] = 1;
	}
	$wpdb->update( chkm_table( 'conversations' ), $update, array( 'id' => (int) $conversation->id ) );
	return $id;
}

/**
 * Where a conversation opens in the app: with its key for the family (a link
 * in a text works on any phone), by id for staff and the team.
 *
 * @param object $conversation Conversation row.
 * @param string $side         family or staff.
 * @return string
 */
function chkm_conversation_url( $conversation, $side = 'family' ) {
	if ( 'staff' === $side || 'team' === $conversation->kind ) {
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
 * Whether the family may still write: always while the module is on,
 * except a guest check-in's conversation, which closes
 * CHKM_CONVERSATION_GRACE after the guest's check-out.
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
	if ( 'team' === $conversation->kind || ! empty( $conversation->household_id ) || ! empty( $conversation->user_id ) || ! empty( $conversation->registration_id ) ) {
		return true;
	}
	$now   = null === $now ? time() : (int) $now;
	$table = chkm_table( 'attendance' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$out = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(created_at) FROM {$table} WHERE action = 'check_out' AND checkin_id = %d", (int) $conversation->checkin_id ) );
	return chkm_conversation_open_rule( ! $out, $out ? strtotime( $out . ' UTC' ) : null, $now );
}

/**
 * The accounts that speak for a conversation's family: the household's owner
 * and co-parents, the account it is with, the account that made the
 * registration, or whoever checked the guest in.
 *
 * @param object $conversation Conversation row.
 * @return int[]
 */
function chkm_conversation_family_user_ids( $conversation ) {
	if ( 'team' === $conversation->kind ) {
		return array();
	}
	$ids = ! empty( $conversation->household_id ) ? chkm_household_user_ids( (int) $conversation->household_id ) : array();
	if ( ! empty( $conversation->user_id ) ) {
		$ids[] = (int) $conversation->user_id;
	}
	if ( ! empty( $conversation->registration_id ) ) {
		$reg = chkm_get_registration( (int) $conversation->registration_id );
		if ( $reg && ! empty( $reg->user_id ) ) {
			$ids[] = (int) $reg->user_id;
		}
	}
	if ( ! empty( $conversation->checkin_id ) && empty( $conversation->household_id ) && empty( $conversation->user_id ) && empty( $conversation->registration_id ) ) {
		$checkin = chkm_get_attendance( (int) $conversation->checkin_id );
		if ( $checkin && ! empty( $checkin->user_id ) ) {
			$ids[] = (int) $checkin->user_id;
		}
	}
	return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
}

/**
 * Where to reach a conversation's family: its accounts' devices, and an
 * email and phone for when no device takes the notification.
 *
 * @param object $conversation Conversation row.
 * @return array{user_ids: int[], email: string, phone: string, prefers: string, label: string}
 */
function chkm_conversation_recipient( $conversation ) {
	$to = array(
		'user_ids' => chkm_conversation_family_user_ids( $conversation ),
		'email'    => '',
		'phone'    => '',
		'prefers'  => 'email',
		'label'    => (string) $conversation->label,
	);
	if ( ! empty( $conversation->household_id ) ) {
		$home = chkm_get_household( (int) $conversation->household_id );
		if ( $home ) {
			$to['email']   = (string) $home->email;
			$to['phone']   = (string) $home->phone;
			$to['prefers'] = (string) $home->contact_method;
		}
	} elseif ( ! empty( $conversation->registration_id ) ) {
		$reg = chkm_get_registration( (int) $conversation->registration_id );
		if ( $reg ) {
			$to['email']   = (string) $reg->email;
			$to['phone']   = (string) $reg->phone;
			$to['prefers'] = (string) $reg->contact_method;
		}
	} elseif ( ! empty( $conversation->checkin_id ) && empty( $conversation->user_id ) ) {
		$checkin = chkm_get_attendance( (int) $conversation->checkin_id );
		if ( $checkin && '' !== (string) $checkin->guest_phone ) {
			$to['phone']   = (string) $checkin->guest_phone;
			$to['prefers'] = 'phone';
		}
	}
	if ( '' === $to['email'] ) {
		foreach ( $to['user_ids'] as $uid ) {
			$user = get_userdata( $uid );
			if ( $user && '' !== (string) $user->user_email ) {
				$to['email'] = (string) $user->user_email;
				break;
			}
		}
	}
	return $to;
}

/**
 * Whether someone is on a workspace's team: its owner, or a role holder (not
 * only emergency access).
 *
 * @param int $workspace_id Workspace id.
 * @param int $user_id      User id.
 * @return bool
 */
function chkm_is_on_team( $workspace_id, $user_id ) {
	$ws = chkm_get_workspace( (int) $workspace_id );
	if ( ! $ws || ! $user_id ) {
		return false;
	}
	if ( (int) $ws->owner_id === (int) $user_id ) {
		return true;
	}
	$perms = chkm_user_workspace_permissions( (int) $user_id )[ (int) $workspace_id ] ?? array();
	return $perms && ! chkm_emergency_only( (int) $workspace_id, (int) $user_id ) && array_diff( $perms, array( 'own_household' ) );
}

/**
 * Whether someone may read a conversation as its workspace's staff: the
 * owner, a leader (edit_workspace), or someone who may message people whose
 * rooms (if limited) include one of the conversation's. The team's
 * conversation: anyone on the team.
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
	if ( 'team' === $conversation->kind ) {
		return chkm_is_on_team( $ws_id, $user_id );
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
 * How someone may open a conversation: as its family, as staff (the team's
 * conversation counts as staff), or not.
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
	if ( 'team' !== $conversation->kind && '' !== (string) $key && hash_equals( (string) $conversation->reply_key, (string) $key ) ) {
		return 'family';
	}
	return '';
}

// ---------------------------------------------------------------------------
// Lists
// ---------------------------------------------------------------------------

/**
 * Households and registrations a person speaks for.
 *
 * @param int $user_id User id.
 * @return array{household_ids: int[], registration_ids: int[]}
 */
function chkm_user_family_ties( $user_id ) {
	global $wpdb;
	$user_id = absint( $user_id );
	$homes   = array();
	if ( ! $user_id ) {
		return array(
			'household_ids'    => array(),
			'registration_ids' => array(),
		);
	}
	$table  = chkm_table( 'households' );
	$adults = chkm_table( 'authorized_adults' );
	$regs   = chkm_table( 'registrations' );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
	$homes   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE owner_user_id = %d UNION SELECT household_id FROM {$adults} WHERE user_id = %d AND co_parent = 1 AND blocked = 0", $user_id, $user_id ) ) );
	$reg_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$regs} WHERE user_id = %d", $user_id ) ) );
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return array(
		'household_ids'    => array_values( array_unique( array_filter( $homes ) ) ),
		'registration_ids' => $reg_ids,
	);
}

/**
 * A person's conversations with workspaces' staff (as a family), newest first.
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
	$ties  = chkm_user_family_ties( $user_id );
	$conv  = chkm_table( 'conversations' );
	$att   = chkm_table( 'attendance' );
	$homes = $ties['household_ids'] ? implode( ',', $ties['household_ids'] ) : '0';
	$regs  = $ties['registration_ids'] ? implode( ',', $ties['registration_ids'] ) : '0';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table(); $homes and $regs hold integers only.
	$sql = $wpdb->prepare( "SELECT c.* FROM {$conv} c WHERE c.kind = 'family' AND c.last_from <> '' AND ( c.household_id IN ({$homes}) OR c.user_id = %d OR c.registration_id IN ({$regs}) OR ( c.household_id IS NULL AND c.user_id IS NULL AND c.registration_id IS NULL AND c.checkin_id IN (SELECT id FROM {$att} WHERE user_id = %d) ) ) ORDER BY c.last_at DESC LIMIT 50", $user_id, $user_id );
	return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
}

/**
 * Workspaces where someone may read families' conversations.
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
		if ( ( (int) $ws->owner_id === $user_id || in_array( (int) $ws->id, $ids, true ) ) && chkm_messaging_on( $ws ) && ! chkm_emergency_only( (int) $ws->id, $user_id ) ) {
			$out[] = (int) $ws->id;
		}
	}
	return $out;
}

/**
 * Workspaces whose team conversation someone is in.
 *
 * @param int $user_id User id.
 * @return int[]
 */
function chkm_team_workspaces( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || ( function_exists( 'chkm_acting_station' ) && chkm_acting_station() ) ) {
		return array();
	}
	$out = array();
	foreach ( chkm_get_workspaces( array( 'practice' => 'any' ) ) as $ws ) {
		if ( ! chkm_workspace_is_closed( $ws ) && chkm_messaging_on( $ws ) && chkm_is_on_team( (int) $ws->id, $user_id ) ) {
			$out[] = (int) $ws->id;
		}
	}
	return $out;
}

/**
 * Family conversations staff may read, unread first, then newest.
 *
 * @param int   $user_id User id.
 * @param array $args    event_id (only those last about that activity), archived (true for the archive), workspace_id.
 * @return object[]
 */
function chkm_staff_conversations( $user_id, array $args = array() ) {
	global $wpdb;
	$user_id = absint( $user_id );
	$ws_ids  = chkm_conversation_staff_workspaces( $user_id );
	if ( ! empty( $args['workspace_id'] ) ) {
		$ws_ids = array_intersect( $ws_ids, array( absint( $args['workspace_id'] ) ) );
	}
	if ( ! $ws_ids ) {
		return array();
	}
	$conv  = chkm_table( 'conversations' );
	$in    = implode( ',', array_map( 'intval', $ws_ids ) );
	$and   = ! empty( $args['event_id'] ) ? $wpdb->prepare( ' AND c.event_id = %d', absint( $args['event_id'] ) ) : '';
	$idle  = gmdate( 'Y-m-d H:i:s', time() - CHKM_CONVERSATION_IDLE_DAYS * DAY_IN_SECONDS );
	$state = empty( $args['archived'] )
		? $wpdb->prepare( " AND c.status = 'open' AND c.last_at >= %s", $idle )
		: $wpdb->prepare( " AND ( c.status = 'archived' OR c.last_at < %s )", $idle );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $in holds integers only; $and and $state are prepared.
	$rows = (array) $wpdb->get_results( "SELECT c.* FROM {$conv} c WHERE c.kind = 'family' AND c.workspace_id IN ({$in}) AND c.last_from <> ''{$and}{$state} ORDER BY c.staff_unread DESC, c.last_at DESC LIMIT 200" );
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
 * Conversations of an activity's check-ins, keyed by check-in id, for Who's here.
 *
 * @param object   $event Event row.
 * @param object[] $rows  Open check-ins.
 * @return array<int, object>
 */
function chkm_conversations_for_rows( $event, array $rows ) {
	$out = array();
	foreach ( $rows as $row ) {
		$c = chkm_conversation_for_checkin( $event, $row, false );
		if ( $c ) {
			$out[ (int) $row->id ] = $c;
		}
	}
	return $out;
}

/**
 * How many family conversations have a message no staff member opened yet.
 *
 * @param int      $user_id  User id.
 * @param int|null $event_id Only those last about this activity.
 * @return int
 */
function chkm_staff_unread_count( $user_id, $event_id = null ) {
	return count(
		array_filter(
			chkm_staff_conversations( $user_id, array( 'event_id' => $event_id ) ),
			function ( $c ) {
				return ! empty( $c->staff_unread );
			}
		)
	);
}

/**
 * Workspaces someone may write to as a family ("Message the organizers"):
 * those their household belongs to or came to, where they registered, where
 * they hold a role, with messaging on.
 *
 * @param int $user_id User id.
 * @return array<int, array> Workspace id => who they write as (household_id or user_id).
 */
function chkm_user_message_workspaces( $user_id ) {
	global $wpdb;
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return array();
	}
	$ties = chkm_user_family_ties( $user_id );
	$out  = array();
	if ( $ties['household_ids'] ) {
		$in = implode( ',', $ties['household_ids'] );
		$hw = chkm_table( 'household_workspaces' );
		$at = chkm_table( 'attendance' );
		$rg = chkm_table( 'registrations' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table(); $in holds integers only.
		$rows = (array) $wpdb->get_results( "SELECT workspace_id, household_id FROM {$hw} WHERE household_id IN ({$in}) UNION SELECT DISTINCT workspace_id, household_id FROM {$at} WHERE household_id IN ({$in}) UNION SELECT DISTINCT workspace_id, household_id FROM {$rg} WHERE household_id IN ({$in})" );
		foreach ( $rows as $row ) {
			if ( (int) $row->workspace_id && ! isset( $out[ (int) $row->workspace_id ] ) ) {
				$out[ (int) $row->workspace_id ] = array( 'household_id' => (int) $row->household_id );
			}
		}
	}
	foreach ( $ties['registration_ids'] as $reg_id ) {
		$reg = chkm_get_registration( $reg_id );
		if ( $reg && (int) $reg->workspace_id && ! isset( $out[ (int) $reg->workspace_id ] ) ) {
			$out[ (int) $reg->workspace_id ] = $reg->household_id ? array( 'household_id' => (int) $reg->household_id ) : array( 'user_id' => $user_id );
		}
	}
	foreach ( array_keys( chkm_user_workspace_permissions( $user_id ) ) as $ws_id ) {
		$ws_id = (int) $ws_id;
		if ( ! isset( $out[ $ws_id ] ) && ! chkm_emergency_only( $ws_id, $user_id ) ) {
			$out[ $ws_id ] = array( 'user_id' => $user_id );
		}
	}
	foreach ( array_keys( $out ) as $ws_id ) {
		$ws = chkm_get_workspace( $ws_id );
		if ( ! $ws || chkm_workspace_is_closed( $ws ) || ! chkm_messaging_on( $ws ) ) {
			unset( $out[ $ws_id ] );
		}
	}
	return $out;
}

// ---------------------------------------------------------------------------
// Sending
// ---------------------------------------------------------------------------

/**
 * Send a staff message to a conversation's family and keep it: an app
 * notification that opens the conversation, else a text (when they prefer
 * texts) or an email, each with the reply link.
 *
 * @param object      $conversation Conversation row.
 * @param string      $text         The message.
 * @param object|null $event        The activity it is about, for branding.
 * @param array       $opts         kind (message or group), broadcast_id, subject, no_text (never a text),
 *                                  urgent (app notification, text and email together, whatever the family prefers),
 *                                  async (save now, send after the response; the result then has queued).
 * @return array chkm_send_message()'s result plus to (recipient) and message_id.
 */
function chkm_conversation_send_to_family( $conversation, $text, $event = null, array $opts = array() ) {
	$urgent     = ! empty( $opts['urgent'] );
	$kind       = $urgent ? 'urgent' : ( $opts['kind'] ?? 'message' );
	$to         = chkm_conversation_recipient( $conversation );
	$message_id = chkm_add_conversation_message( $conversation, 'staff', $kind, $text, get_current_user_id(), (int) ( $opts['broadcast_id'] ?? 0 ) );
	$ws         = chkm_get_workspace( (int) $conversation->workspace_id );
	$sender     = wp_get_current_user();
	$link       = chkm_conversation_url( $conversation );
	$from       = $ws ? $ws->name : ( $event ? $event->title : '' );
	if ( ! empty( $opts['no_text'] ) ) {
		$to['prefers'] = 'email';
	}
	/* translators: %s: workspace or activity name */
	$subject = '' !== (string) ( $opts['subject'] ?? '' ) ? (string) $opts['subject'] : sprintf( __( 'Message from %s', 'checkmate-checkin' ), $from );
	/* translators: 1: message, 2: staff member's name */
	$body              = sprintf( __( "%1\$s\n\nSent by %2\$s.", 'checkmate-checkin' ), $text, $sender->display_name ) . "\n\n" . chkm_conversation_reply_line( $link );
	$msg               = array(
		'subject'      => $subject,
		'body'         => $body,
		'short'        => ( '' !== $from ? $from . ': ' : '' ) . $text,
		'text'         => ( '' !== $from ? $from . ': ' : '' ) . $text . ' ' . chkm_conversation_reply_line( $link ),
		'push'         => $text,
		'url'          => $link,
		'tag'          => 'chkm-conv-' . (int) $conversation->id,
		'workspace_id' => (int) $conversation->workspace_id,
		'event_id'     => $event ? (int) $event->id : 0,
		'org_id'       => chkm_branding_org_id( $event, (int) $conversation->workspace_id ),
		'urgent'       => $urgent,
	);
	if ( ! empty( $opts['async'] ) && $message_id ) {
		// Saved now; app notification, text and email go out after the page
		// is sent back (includes/send-queue.php), so Send never waits on them.
		chkm_queue_message( $message_id, $to, $msg );
		return array(
			'push'       => 0,
			'text'       => false,
			'email'      => false,
			'dry_run'    => false,
			'queued'     => true,
			'to'         => $to,
			'message_id' => $message_id,
			'delivery'   => chkm_message_pending_delivery( $urgent ),
		);
	}
	$out               = chkm_send_message( $to, $msg );
	$out['to']         = $to;
	$out['message_id'] = $message_id;
	$out['delivery']   = chkm_message_delivery( $out );
	if ( $message_id ) {
		chkm_save_message_delivery( $message_id, $out['delivery'] );
	}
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
 * Keep an urgent message in a family's conversation and return it, for the
 * reply link in its text and email.
 *
 * @param string $message        The urgent message.
 * @param int[]  $attendance_ids The family's open check-ins.
 * @return object|null The conversation.
 */
function chkm_conversation_note_urgent( $message, array $attendance_ids ) {
	$conversation = null;
	foreach ( $attendance_ids as $id ) {
		$checkin = chkm_get_attendance( (int) $id );
		$event   = $checkin ? chkm_get_event( (int) $checkin->event_id ) : null;
		if ( ! $event ) {
			continue;
		}
		if ( $conversation ) {
			chkm_conversation_note_context( chkm_get_conversation( (int) $conversation->id ), $event, $checkin );
			continue;
		}
		$conversation = chkm_conversation_for_checkin( $event, $checkin );
		if ( ! $conversation ) {
			return null;
		}
	}
	if ( $conversation ) {
		chkm_add_conversation_message( $conversation, 'staff', 'urgent', $message, get_current_user_id() );
		$conversation = chkm_get_conversation( (int) $conversation->id );
	}
	return $conversation;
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
		if ( $conversation ) {
			chkm_conversation_note_context( chkm_get_conversation( (int) $conversation->id ), $event, $row );
		} else {
			$conversation = chkm_conversation_for_checkin( $event, $row );
		}
	}
	if ( $conversation ) {
		chkm_add_conversation_message( $conversation, 'staff', 'received', $text, get_current_user_id() );
	}
	return $conversation;
}

/**
 * Staff who hear about a family's message: those working in the rooms it is
 * about who may read it; when none, staff who may message people (within
 * their rooms; not leaders); when none, the leaders; plus anyone who asked
 * for every message in the workspace.
 *
 * @param object $conversation Conversation row.
 * @param int    $except       User id to leave out (who wrote).
 * @return int[]
 */
function chkm_conversation_staff_to_notify( $conversation, $except = 0 ) {
	$event  = ! empty( $conversation->event_id ) ? chkm_get_event( (int) $conversation->event_id ) : null;
	$ws_id  = (int) $conversation->workspace_id;
	$rooms  = chkm_parse_room_ids( (string) $conversation->room_ids );
	$people = chkm_get_workspace_people( $ws_id );
	$ids    = array();
	if ( $event && $rooms ) {
		foreach ( chkm_room_staff_now( $event ) as $room_id => $here ) {
			if ( in_array( (int) $room_id, $rooms, true ) ) {
				foreach ( array_keys( $here ) as $uid ) {
					if ( chkm_conversation_staff_may_see( $conversation, (int) $uid ) ) {
						$ids[] = (int) $uid;
					}
				}
			}
		}
	}
	if ( ! $ids ) {
		// Whoever wrote to the family last answers for it.
		$last = chkm_conversation_last_message( $conversation, 'staff' );
		if ( $last && $last->user_id && (int) $last->user_id !== (int) $except && chkm_conversation_staff_may_see( $conversation, (int) $last->user_id ) ) {
			$ids[] = (int) $last->user_id;
		}
	}
	if ( ! $ids ) {
		foreach ( $people as $person ) {
			$uid = (int) $person->user_id;
			if ( chkm_can( 'message_people', $ws_id, $uid ) && ! chkm_can( 'edit_workspace', $ws_id, $uid ) && chkm_conversation_staff_may_see( $conversation, $uid ) ) {
				$ids[] = $uid;
			}
		}
	}
	if ( ! $ids ) {
		foreach ( $people as $person ) {
			if ( chkm_can( 'edit_workspace', $ws_id, (int) $person->user_id ) ) {
				$ids[] = (int) $person->user_id;
			}
		}
	}
	foreach ( $people as $person ) {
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
 * Ids kept in a user meta list.
 *
 * @param int    $user_id User id.
 * @param string $key     Meta key.
 * @return int[]
 */
function chkm_user_meta_ids( $user_id, $key ) {
	return array_values( array_filter( array_map( 'intval', (array) get_user_meta( (int) $user_id, $key, true ) ) ) );
}

/**
 * Add an id to a user meta list, or take it off.
 *
 * @param int    $user_id User id.
 * @param string $key     Meta key.
 * @param int    $id      The id.
 * @param bool   $on      Add (true) or remove.
 */
function chkm_set_user_meta_id( $user_id, $key, $id, $on ) {
	$list = array_diff( chkm_user_meta_ids( $user_id, $key ), array( (int) $id ) );
	if ( $on ) {
		$list[] = (int) $id;
	}
	update_user_meta( (int) $user_id, $key, array_values( array_unique( $list ) ) );
}

/**
 * Whether someone asked to hear about every family message in a workspace.
 *
 * @param int $user_id      User id.
 * @param int $workspace_id Workspace id.
 * @return bool
 */
function chkm_wants_every_reply( $user_id, $workspace_id ) {
	return in_array( (int) $workspace_id, chkm_user_meta_ids( $user_id, CHKM_REPLY_NOTIFY_META ), true );
}

/**
 * Turn "every message" on or off for someone in a workspace.
 *
 * @param int  $user_id      User id.
 * @param int  $workspace_id Workspace id.
 * @param bool $on           On.
 */
function chkm_set_wants_every_reply( $user_id, $workspace_id, $on ) {
	chkm_set_user_meta_id( $user_id, CHKM_REPLY_NOTIFY_META, $workspace_id, $on );
}

/**
 * Whether someone muted a workspace's group messages (urgent messages still come).
 *
 * @param int $user_id      User id.
 * @param int $workspace_id Workspace id.
 * @return bool
 */
function chkm_muted_workspace( $user_id, $workspace_id ) {
	return in_array( (int) $workspace_id, chkm_user_meta_ids( $user_id, CHKM_MUTED_META ), true );
}

/**
 * Recent message times of one side of a conversation (for the burst limit).
 *
 * @param object $conversation Conversation row.
 * @param string $sender       staff or family.
 * @param int    $user_id      Only this person's (0 for anyone's).
 * @return int[]
 */
function chkm_conversation_recent_times( $conversation, $sender, $user_id = 0 ) {
	global $wpdb;
	$table = chkm_table( 'conversation_messages' );
	$since = gmdate( 'Y-m-d H:i:s', time() - CHKM_CONVERSATION_BURST_WINDOW );
	$who   = $user_id ? $wpdb->prepare( ' AND user_id = %d', (int) $user_id ) : '';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $who is prepared.
	$rows = (array) $wpdb->get_col( $wpdb->prepare( "SELECT created_at FROM {$table} WHERE conversation_id = %d AND sender = %s AND broadcast_id IS NULL AND created_at >= %s{$who}", (int) $conversation->id, $sender, $since ) );
	return array_map(
		function ( $t ) {
			return strtotime( $t . ' UTC' );
		},
		$rows
	);
}

/**
 * Keep a family's message and tell the staff.
 *
 * @param object $conversation Conversation row.
 * @param string $text         The message.
 * @return true|WP_Error
 */
function chkm_conversation_family_reply( $conversation, $text ) {
	$text = chkm_conversation_clean_text( $text );
	if ( '' === $text ) {
		return new WP_Error( 'empty', __( 'Write your reply first.', 'checkmate-checkin' ) );
	}
	if ( ! chkm_conversation_is_open( $conversation ) ) {
		return new WP_Error( 'closed', __( 'This conversation is closed. Please contact the organizers directly.', 'checkmate-checkin' ) );
	}
	if ( ! chkm_conversation_rate_ok( chkm_conversation_recent_times( $conversation, 'family' ), time() ) ) {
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
	$event = ! empty( $conversation->event_id ) ? chkm_get_event( (int) $conversation->event_id ) : null;
	$ws    = chkm_get_workspace( (int) $conversation->workspace_id );
	/* translators: %s: family */
	$subject = sprintf( __( 'Message from %s', 'checkmate-checkin' ), (string) $conversation->label );
	$url     = chkm_conversation_url( $conversation, 'staff' );
	/* translators: 1: people the conversation is about, 2: the message */
	$short = '' !== (string) $conversation->people ? sprintf( __( 'About %1$s: %2$s', 'checkmate-checkin' ), (string) $conversation->people, $text ) : $text;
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
				'event_id'     => $event ? (int) $event->id : 0,
				'org_id'       => chkm_branding_org_id( $event, (int) $conversation->workspace_id ),
			)
		);
	}
	return true;
}

/**
 * Post to a workspace's team conversation and tell the team: an app
 * notification to everyone else on it, and an email to coordinators (people
 * who may send group messages, and the owner) when no device took it. A
 * group message to the team is emailed to everyone without a device.
 *
 * @param object $conversation The team conversation.
 * @param string $text         The message.
 * @param int    $broadcast_id The group message it belongs to.
 * @return true|WP_Error
 */
function chkm_team_post( $conversation, $text, $broadcast_id = 0 ) {
	$text = chkm_conversation_clean_text( $text, $broadcast_id ? 2000 : 0 );
	$uid  = get_current_user_id();
	if ( '' === $text ) {
		return new WP_Error( 'empty', __( 'Write your reply first.', 'checkmate-checkin' ) );
	}
	if ( ! chkm_messaging_on( (int) $conversation->workspace_id ) ) {
		return new WP_Error( 'closed', __( 'This conversation is closed. Please contact the organizers directly.', 'checkmate-checkin' ) );
	}
	if ( ! $broadcast_id && ! chkm_conversation_rate_ok( chkm_conversation_recent_times( $conversation, 'staff', $uid ), time() ) ) {
		return new WP_Error( 'busy', __( 'You sent several replies just now. Please wait a few minutes, or speak to a staff member.', 'checkmate-checkin' ) );
	}
	if ( ! chkm_add_conversation_message( $conversation, 'staff', $broadcast_id ? 'group' : 'message', $text, $uid, $broadcast_id ) ) {
		return new WP_Error( 'db', __( 'Your reply could not be saved. Please try again.', 'checkmate-checkin' ) );
	}
	update_user_meta( $uid, 'chkm_team_seen_' . (int) $conversation->id, current_time( 'mysql', true ) );
	chkm_log( 'team_message', (int) $conversation->workspace_id, 'conversation', (int) $conversation->id, array( 'message' => $text ) );
	$ws_id  = (int) $conversation->workspace_id;
	$ws     = chkm_get_workspace( $ws_id );
	$sender = wp_get_current_user();
	$url    = chkm_conversation_url( $conversation, 'staff' );
	/* translators: %s: workspace */
	$subject = sprintf( __( 'Team: %s', 'checkmate-checkin' ), $ws ? $ws->name : '' );
	$users   = array_map( 'intval', wp_list_pluck( chkm_get_workspace_people( $ws_id ), 'user_id' ) );
	if ( $ws && $ws->owner_id ) {
		$users[] = (int) $ws->owner_id;
	}
	foreach ( array_unique( $users ) as $member ) {
		if ( $member === $uid || ! chkm_is_on_team( $ws_id, $member ) ) {
			continue;
		}
		$user  = get_userdata( $member );
		$coord = chkm_can( 'send_group_messages', $ws_id, $member ) || ( $ws && (int) $ws->owner_id === $member );
		chkm_send_message(
			array(
				'user_id' => $member,
				'email'   => $user ? (string) $user->user_email : '',
			),
			array(
				'subject'      => $subject,
				'short'        => $sender->display_name . ': ' . $text,
				'body'         => $sender->display_name . ': ' . $text . "\n\n" . $url,
				'url'          => $url,
				'tag'          => 'chkm-team-' . (int) $conversation->id,
				'workspace_id' => $ws_id,
				'org_id'       => chkm_branding_org_id( null, $ws_id ),
				'push_only'    => ! $coord && ! $broadcast_id,
			)
		);
	}
	return true;
}

/**
 * Mark a conversation's family messages as opened by a staff member.
 *
 * @param object $conversation Conversation row.
 */
function chkm_conversation_staff_seen( $conversation ) {
	global $wpdb;
	if ( empty( $conversation->staff_unread ) || 'team' === $conversation->kind ) {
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
	$wpdb->update(
		chkm_table( 'conversations' ),
		array(
			'family_unread'  => 0,
			'family_seen_at' => current_time( 'mysql', true ),
		),
		array( 'id' => (int) $conversation->id )
	);
}

/**
 * Whether the team conversation has a message someone has not read.
 *
 * @param object $conversation Team conversation.
 * @param int    $user_id      User id.
 * @return bool
 */
function chkm_team_unread( $conversation, $user_id ) {
	$seen = (string) get_user_meta( (int) $user_id, 'chkm_team_seen_' . (int) $conversation->id, true );
	return '' !== (string) $conversation->last_from && ( '' === $seen || $seen < (string) $conversation->last_at );
}

// ---------------------------------------------------------------------------
// Form handler
// ---------------------------------------------------------------------------

add_action( 'admin_post_chkm_conversation', 'chkm_handle_conversation' );
add_action( 'admin_post_nopriv_chkm_conversation', 'chkm_handle_conversation' );
/**
 * Form handler: reply (family, staff or team), start (staff open a family's
 * conversation), organizers (a family writes to a workspace), archive,
 * every-message notifications, mute group messages, and a group message.
 */
function chkm_handle_conversation() {
	check_admin_referer( 'chkm_conversation' );
	$post  = wp_unslash( $_POST );
	$op    = sanitize_key( (string) ( $post['op'] ?? '' ) );
	$key   = preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $post['chkm_reply'] ?? '' ) );
	$uid   = get_current_user_id();
	$ws_id = absint( $post['workspace_id'] ?? 0 );
	$deny  = function () {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	};
	$home  = function ( $msg, array $more = array() ) {
		wp_safe_redirect( chkm_app_url( array_merge( array( 's' => 'messages' ), $more, array( 'm' => $msg ) ) ) );
		exit;
	};

	if ( in_array( $op, array( 'notify_all', 'mute' ), true ) ) {
		$allowed = 'notify_all' === $op ? chkm_conversation_staff_workspaces( $uid ) : array_keys( chkm_user_message_workspaces( $uid ) );
		if ( ! $uid || ! in_array( $ws_id, $allowed, true ) ) {
			$deny();
		}
		chkm_set_user_meta_id( $uid, 'notify_all' === $op ? CHKM_REPLY_NOTIFY_META : CHKM_MUTED_META, $ws_id, ! empty( $post['on'] ) );
		$home( 'reply_notify_saved' );
	}

	if ( 'group' === $op ) {
		$done = chkm_send_broadcast( $post );
		if ( is_wp_error( $done ) ) {
			$home( 'group_' . $done->get_error_code(), array( 'compose' => 'group' ) );
		}
		$home( 'group_sent', array( 'g' => (int) $done ) );
	}

	if ( 'start' === $op ) {
		// Staff open a family's conversation from People, Registrations or the schedule.
		$who = array();
		foreach ( array( 'household_id', 'user_id', 'registration_id' ) as $col ) {
			if ( ! empty( $post[ $col ] ) ) {
				$who[ $col ] = absint( $post[ $col ] );
			}
		}
		if ( ! chkm_may_start_conversation( $ws_id, $who ) ) {
			$deny();
		}
		$conversation = chkm_family_conversation( $ws_id, $who );
		if ( ! $conversation ) {
			$home( 'conv_db' );
		}
		$event = ! empty( $post['event_id'] ) ? chkm_get_event( absint( $post['event_id'] ) ) : null;
		if ( $event && (int) $event->workspace_id === $ws_id ) {
			chkm_conversation_note_context( $conversation, $event );
		}
		wp_safe_redirect( chkm_conversation_url( $conversation, 'staff' ) . '#chkm-conv-end' );
		exit;
	}

	if ( 'organizers' === $op ) {
		// A family, registrant or team member writes to a workspace's organizers.
		$mine = chkm_user_message_workspaces( $uid );
		if ( ! isset( $mine[ $ws_id ] ) ) {
			$deny();
		}
		$conversation = chkm_family_conversation( $ws_id, $mine[ $ws_id ] );
		if ( ! $conversation ) {
			$home( 'conv_db' );
		}
		$done = chkm_conversation_family_reply( $conversation, (string) ( $post['message'] ?? '' ) );
		if ( is_wp_error( $done ) ) {
			$home( 'conv_' . $done->get_error_code(), array( 'compose' => 'organizers' ) );
		}
		wp_safe_redirect( add_query_arg( 'm', 'conv_sent', chkm_conversation_url( $conversation ) ) . '#chkm-conv-end' );
		exit;
	}

	$conversation = '' !== $key ? chkm_conversation_by_key( $key ) : chkm_get_conversation( absint( $post['conversation_id'] ?? 0 ) );
	$side         = $conversation ? chkm_conversation_access( $conversation, $key ) : '';
	if ( '' === $side ) {
		$deny();
	}
	$back = function ( $msg ) use ( $conversation, $side, $key ) {
		$url = 'family' === $side && '' !== $key ? chkm_conversation_url( $conversation ) : chkm_conversation_url( $conversation, $side );
		wp_safe_redirect( add_query_arg( 'm', $msg, $url ) . '#chkm-conv-end' );
		exit;
	};
	if ( 'family' === $side ) {
		$done = chkm_conversation_family_reply( $conversation, (string) ( $post['message'] ?? '' ) );
		$back( is_wp_error( $done ) ? 'conv_' . $done->get_error_code() : 'conv_sent' );
	}
	if ( chkm_emergency_only( (int) $conversation->workspace_id ) ) {
		$deny();
	}
	if ( 'team' === $conversation->kind ) {
		$done = chkm_team_post( $conversation, (string) ( $post['message'] ?? '' ) );
		$back( is_wp_error( $done ) ? 'conv_' . $done->get_error_code() : 'conv_sent_team' );
	}
	if ( 'delete' === $op ) {
		if ( ! chkm_may_delete_conversation( $conversation ) ) {
			$deny();
		}
		if ( empty( $post['confirm'] ) ) {
			$back( 'conv_delete_confirm' );
		}
		chkm_delete_conversation( $conversation );
		$home( 'conv_deleted' );
	}
	if ( 'archive' === $op || 'unarchive' === $op ) {
		global $wpdb;
		$wpdb->update( chkm_table( 'conversations' ), array( 'status' => 'archive' === $op ? 'archived' : 'open' ), array( 'id' => (int) $conversation->id ) );
		if ( 'archive' === $op ) {
			chkm_conversation_staff_seen( $conversation );
			$home( 'conv_archived' );
		}
		$back( 'conv_unarchived' );
	}
	// A staff message.
	$text = chkm_conversation_clean_text( (string) ( $post['message'] ?? '' ) );
	if ( '' === $text ) {
		$back( 'conv_empty' );
	}
	if ( ! chkm_conversation_is_open( $conversation ) ) {
		$back( 'conv_closed' );
	}
	chkm_conversation_staff_seen( $conversation );
	$event  = ! empty( $conversation->event_id ) ? chkm_get_event( (int) $conversation->event_id ) : null;
	$urgent = ! empty( $post['urgent'] );
	$result = chkm_conversation_send_to_family(
		$conversation,
		$text,
		$event,
		array(
			'urgent' => $urgent,
			'async'  => true,
		)
	);
	$guest  = empty( $conversation->household_id ) && empty( $conversation->user_id ) && empty( $conversation->registration_id );
	chkm_log(
		'parent_messaged',
		(int) $conversation->workspace_id,
		$guest ? 'attendance' : 'conversation',
		$guest ? (int) $conversation->checkin_id : (int) $conversation->id,
		array(
			'family'       => (string) $conversation->label,
			'person'       => (string) $conversation->people,
			'message'      => $text,
			'how'          => chkm_parent_message_how( $result ),
			'ok'           => ! empty( $result['queued'] ) || chkm_message_sent( $result ) || ! empty( $result['dry_run'] ),
			'conversation' => (int) $conversation->id,
			'message_id'   => (int) $result['message_id'],
			'urgent'       => $urgent,
		)
	);
	$back( 'conv_sent_staff' );
}

// ---------------------------------------------------------------------------
// Deleting conversations and old messages
// ---------------------------------------------------------------------------

/** Log actions whose details hold the text of a message. */
function chkm_message_log_actions() {
	return array( 'parent_messaged', 'family_replied', 'team_message', 'group_message_sent', 'group_message_practice' );
}

/**
 * Choices for a workspace's "Delete old messages", in days (0 = keep them;
 * the site's Keep old records setting still applies).
 *
 * @return array<int, string>
 */
function chkm_message_keep_choices() {
	return array(
		0   => __( 'Keep them (only the site\'s Keep old records setting applies)', 'checkmate-checkin' ),
		30  => __( 'After 30 days', 'checkmate-checkin' ),
		90  => __( 'After 90 days', 'checkmate-checkin' ),
		180 => __( 'After 6 months', 'checkmate-checkin' ),
		365 => __( 'After 1 year', 'checkmate-checkin' ),
		730 => __( 'After 2 years', 'checkmate-checkin' ),
	);
}

/**
 * A saved "Delete old messages" choice, cleaned.
 *
 * @param mixed $days Days.
 * @return int One of chkm_message_keep_choices()'s keys.
 */
function chkm_clean_message_keep_days( $days ) {
	$days = absint( $days );
	return array_key_exists( $days, chkm_message_keep_choices() ) ? $days : 0;
}

/**
 * Whether the person here may delete a family conversation for everyone:
 * the workspace owner and leaders (edit_workspace), never on emergency access.
 *
 * @param object $conversation Conversation row.
 * @param int    $user_id      User id; 0 for the current user.
 * @return bool
 */
function chkm_may_delete_conversation( $conversation, $user_id = 0 ) {
	$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
	if ( ! $conversation || 'family' !== $conversation->kind || ! $user_id ) {
		return false;
	}
	$ws_id = (int) $conversation->workspace_id;
	if ( chkm_emergency_only( $ws_id, $user_id ) ) {
		return false;
	}
	$ws = chkm_get_workspace( $ws_id );
	return ( $ws && (int) $ws->owner_id === $user_id ) || chkm_can( 'edit_workspace', $ws_id, $user_id );
}

/**
 * Take the text of messages out of the workspace log, keeping the line that
 * says a message was sent (who, when, to which family). For a deleted
 * conversation, or for messages older than a date.
 *
 * @param int    $workspace_id    Workspace id.
 * @param int    $conversation_id Only this conversation's lines (0 for all).
 * @param string $before          Only lines older than this UTC "Y-m-d H:i:s" ('' for all).
 * @return int Lines changed.
 */
function chkm_scrub_message_log( $workspace_id, $conversation_id = 0, $before = '' ) {
	global $wpdb;
	$table   = chkm_table( 'audit_log' );
	$actions = "'" . implode( "','", chkm_message_log_actions() ) . "'";
	$where   = $wpdb->prepare( 'workspace_id = %d', absint( $workspace_id ) );
	if ( '' !== $before ) {
		$where .= $wpdb->prepare( ' AND created_at < %s', $before );
	}
	if ( $conversation_id ) {
		$where .= $wpdb->prepare(
			" AND ( ( object_type = 'conversation' AND object_id = %d ) OR details LIKE %s OR details LIKE %s )",
			absint( $conversation_id ),
			'%"conversation":' . absint( $conversation_id ) . ',%',
			'%"conversation":' . absint( $conversation_id ) . '}%'
		);
	}
	$gone    = __( '(message deleted)', 'checkmate-checkin' );
	$changed = 0;
	$last    = 0;
	for ( $i = 0; $i < 50; $i++ ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table(); $actions is a fixed list; $where prepared above.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, details FROM {$table} WHERE id > %d AND action IN ({$actions}) AND {$where} ORDER BY id LIMIT %d", $last, CHKM_RETENTION_BATCH ) );
		foreach ( $rows as $row ) {
			$last = (int) $row->id;
			$d    = json_decode( (string) $row->details, true );
			if ( ! is_array( $d ) || ! empty( $d['message_deleted'] ) ) {
				continue;
			}
			foreach ( array( 'message', 'sms' ) as $field ) {
				if ( isset( $d[ $field ] ) ) {
					$d[ $field ] = $gone;
				}
			}
			$d['message_deleted'] = 1;
			$wpdb->update( $table, array( 'details' => wp_json_encode( $d ) ), array( 'id' => (int) $row->id ) );
			++$changed;
		}
		if ( count( $rows ) < CHKM_RETENTION_BATCH ) {
			break;
		}
	}
	return $changed;
}

/**
 * Delete a family conversation for everyone: its messages, the conversation
 * (the family starts a fresh one next time), and the text of its messages in
 * the workspace log. Logged as conversation_deleted, without any message.
 *
 * @param object $conversation Conversation row.
 * @return int Messages deleted.
 */
function chkm_delete_conversation( $conversation ) {
	global $wpdb;
	$id   = (int) $conversation->id;
	$msgs = chkm_table( 'conversation_messages' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
	$count = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$msgs} WHERE conversation_id = %d", $id ) );
	$wpdb->delete( chkm_table( 'conversations' ), array( 'id' => $id ) );
	chkm_scrub_message_log( (int) $conversation->workspace_id, $id );
	chkm_log(
		'conversation_deleted',
		(int) $conversation->workspace_id,
		'conversation',
		$id,
		array(
			'family'   => (string) $conversation->label,
			'messages' => $count,
		)
	);
	return $count;
}

add_action( 'chkm_retention_cleanup', 'chkm_run_message_cleanup' );
/**
 * Delete messages older than each workspace's "Delete old messages" choice:
 * family and team messages, group messages, and their text in the log. A
 * family conversation left with no messages goes too.
 *
 * @param int|null $now Unix time; now when null.
 * @return array<int, int> Workspace id => messages deleted.
 */
function chkm_run_message_cleanup( $now = null ) {
	global $wpdb;
	$now   = null === $now ? time() : (int) $now;
	$ws    = chkm_table( 'workspaces' );
	$conv  = chkm_table( 'conversations' );
	$msgs  = chkm_table( 'conversation_messages' );
	$casts = chkm_table( 'broadcasts' );
	$done  = array();
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table names from chkm_table(); $in holds integers only.
	foreach ( (array) $wpdb->get_results( "SELECT id, message_keep_days FROM {$ws} WHERE message_keep_days > 0" ) as $row ) {
		$days = chkm_clean_message_keep_days( $row->message_keep_days );
		if ( ! $days ) {
			continue;
		}
		$ws_id = (int) $row->id;
		$cut   = gmdate( 'Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS );
		$n     = 0;
		for ( $i = 0; $i < 50; $i++ ) {
			$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT m.id FROM {$msgs} m JOIN {$conv} c ON c.id = m.conversation_id WHERE c.workspace_id = %d AND m.created_at < %s ORDER BY m.id LIMIT %d", $ws_id, $cut, CHKM_RETENTION_BATCH ) ) );
			if ( ! $ids ) {
				break;
			}
			$in = implode( ',', $ids );
			$n += (int) $wpdb->query( "DELETE FROM {$msgs} WHERE id IN ({$in})" );
			if ( count( $ids ) < CHKM_RETENTION_BATCH ) {
				break;
			}
		}
		$empty = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT c.id FROM {$conv} c LEFT JOIN {$msgs} m ON m.conversation_id = c.id WHERE c.workspace_id = %d AND c.kind = 'family' AND c.last_at < %s AND m.id IS NULL", $ws_id, $cut ) ) );
		if ( $empty ) {
			$wpdb->query( 'DELETE FROM ' . $conv . ' WHERE id IN (' . implode( ',', $empty ) . ')' );
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$casts} WHERE workspace_id = %d AND created_at < %s", $ws_id, $cut ) );
		chkm_scrub_message_log( $ws_id, 0, $cut );
		$done[ $ws_id ] = $n;
	}
	// phpcs:enable
	return $done;
}

/**
 * Whether the person here may open (and write in) a family's conversation in
 * a workspace: they may message people there (or own or lead it), the family
 * is the workspace's (household linked to it, came, or registered there; an
 * account registered or on its schedule or team; a registration there), and
 * a role limited to rooms reaches only households with a child checked in to
 * one of them.
 *
 * @param int   $workspace_id Workspace id.
 * @param array $who          household_id, user_id or registration_id.
 * @return bool
 */
function chkm_may_start_conversation( $workspace_id, array $who ) {
	global $wpdb;
	$ws_id = absint( $workspace_id );
	$uid   = get_current_user_id();
	$pick  = chkm_conversation_who( $who );
	if ( ! $uid || ! $pick || 'checkin_id' === $pick[0] || ! in_array( $ws_id, chkm_conversation_staff_workspaces( $uid ), true ) ) {
		return false;
	}
	list( $col, $id ) = $pick;
	$limits           = chkm_user_room_ids( $ws_id );
	$count            = function ( $table, $where, ...$args ) use ( $wpdb, $ws_id ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table name from chkm_table(); $where is a fixed string with its own placeholders.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . chkm_table( $table ) . " WHERE workspace_id = %d AND {$where}", $ws_id, ...$args ) );
	};
	if ( 'registration_id' === $col ) {
		$reg = chkm_get_registration( $id );
		return $reg && (int) $reg->workspace_id === $ws_id && ! $limits;
	}
	if ( 'user_id' === $col ) {
		return ! $limits && ( $count( 'assignments', 'user_id = %d', $id ) || $count( 'registrations', 'user_id = %d', $id ) || chkm_is_on_team( $ws_id, $id ) );
	}
	if ( $limits ) {
		$in = implode( ',', array_map( 'intval', $limits ) );
		return (bool) $count( 'attendance', "household_id = %d AND room_id IN ({$in})", $id );
	}
	return $count( 'household_workspaces', 'household_id = %d', $id ) || $count( 'attendance', 'household_id = %d', $id ) || $count( 'registrations', 'household_id = %d', $id );
}

/**
 * A small "Message" button that opens a family's conversation (for People,
 * Registrations and the volunteer schedule). Shows nothing when the person
 * here may not.
 *
 * @param int    $workspace_id Workspace id.
 * @param array  $who          household_id, user_id or registration_id.
 * @param int    $event_id     The activity it is about (0 for none).
 * @param string $css          Button class.
 * @param string $label        Button text ('' for "Message").
 */
function chkm_render_message_button( $workspace_id, array $who, $event_id = 0, $css = 'button button-small', $label = '' ) {
	if ( ! chkm_messaging_on( (int) $workspace_id ) || ! chkm_may_start_conversation( $workspace_id, $who ) ) {
		return;
	}
	$pick = chkm_conversation_who( $who );
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form chkm-message-button">
		<input type="hidden" name="action" value="chkm_conversation">
		<input type="hidden" name="op" value="start">
		<input type="hidden" name="workspace_id" value="<?php echo esc_attr( (string) (int) $workspace_id ); ?>">
		<input type="hidden" name="<?php echo esc_attr( $pick[0] ); ?>" value="<?php echo esc_attr( (string) $pick[1] ); ?>">
		<?php if ( $event_id ) : ?>
			<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) (int) $event_id ); ?>">
		<?php endif; ?>
		<?php wp_nonce_field( 'chkm_conversation' ); ?>
		<button type="submit" class="<?php echo esc_attr( $css ); ?>"><?php echo esc_html( '' !== $label ? $label : __( 'Message', 'checkmate-checkin' ) ); ?></button>
	</form>
	<?php
}

/**
 * Messages after a conversation form.
 *
 * @return array<string, array{0: bool, 1: string}>
 */
function chkm_conversation_messages_text() {
	return array(
		'conv_sent'           => array( true, __( 'Sent. The staff will see your reply.', 'checkmate-checkin' ) ),
		'conv_sent_staff'     => array( true, __( 'Sent to the family.', 'checkmate-checkin' ) ),
		'conv_sent_team'      => array( true, __( 'Sent to the team.', 'checkmate-checkin' ) ),
		'conv_empty'          => array( false, __( 'Write your reply first.', 'checkmate-checkin' ) ),
		'conv_closed'         => array( false, __( 'This conversation is closed. Please contact the organizers directly.', 'checkmate-checkin' ) ),
		'conv_busy'           => array( false, __( 'You sent several replies just now. Please wait a few minutes, or speak to a staff member.', 'checkmate-checkin' ) ),
		'conv_db'             => array( false, __( 'Your reply could not be saved. Please try again.', 'checkmate-checkin' ) ),
		'conv_archived'       => array( true, __( 'Archived. A new message brings it back.', 'checkmate-checkin' ) ),
		'conv_unarchived'     => array( true, __( 'Back in the inbox.', 'checkmate-checkin' ) ),
		'conv_deleted'        => array( true, __( 'Conversation deleted for everyone.', 'checkmate-checkin' ) ),
		'conv_delete_confirm' => array( false, __( 'Tick the box to confirm, then tap Delete again.', 'checkmate-checkin' ) ),
		'reply_notify_saved'  => array( true, __( 'Saved.', 'checkmate-checkin' ) ),
		'group_sent'          => array( true, __( 'Your group message was sent. Each reply comes back to you privately.', 'checkmate-checkin' ) ),
		'group_empty'         => array( false, __( 'Write a message first.', 'checkmate-checkin' ) ),
		'group_nobody'        => array( false, __( 'Nobody matches that choice.', 'checkmate-checkin' ) ),
		'group_denied'        => array( false, __( 'You may not send a group message there.', 'checkmate-checkin' ) ),
		'group_target'        => array( false, __( 'Choose who it goes to.', 'checkmate-checkin' ) ),
	);
}
