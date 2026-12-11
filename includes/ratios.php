<?php
/**
 * Rooms and the people who work in them.
 *
 * Room-limited roles: a person's role in a workspace can be limited to some
 * of its rooms (workspace_people.room_ids, set on the People tab). They then
 * see and check out only the children in those rooms on Who's here. People
 * who can edit the workspace, and check-in stations, are never limited.
 *
 * Staff-to-child ratios: a room can say how many children one adult may look
 * after (rooms.ratio) and how many adults it needs at least (rooms.min_staff,
 * for a two-adult rule). Staff tap "I'm in this room" on Who's here
 * (room_staff), and Who's here and the Coordinator screen warn when a room
 * with children has fewer adults than it needs.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Room ids from a stored comma-separated list.
 *
 * @param string $text Stored list.
 * @return int[]
 */
function chkm_parse_room_ids( $text ) {
	return array_values( array_unique( array_filter( array_map( 'absint', explode( ',', (string) $text ) ) ) ) );
}

/**
 * How many adults a room needs for this many children: enough for its ratio,
 * and at least its minimum. No children, no adults needed.
 *
 * @param object $room     Room row (ratio, min_staff).
 * @param int    $children Children in the room.
 * @return int
 */
function chkm_room_staff_needed( $room, $children ) {
	$children = (int) $children;
	if ( $children <= 0 ) {
		return 0;
	}
	$ratio = isset( $room->ratio ) ? (int) $room->ratio : 0;
	$need  = $ratio > 0 ? (int) ceil( $children / $ratio ) : 0;
	return max( $need, isset( $room->min_staff ) ? (int) $room->min_staff : 0 );
}

/**
 * A room's ratio rule in words, or '' when it has none.
 *
 * @param object $room Room row.
 * @return string
 */
function chkm_room_ratio_text( $room ) {
	$parts = array();
	if ( ! empty( $room->ratio ) ) {
		/* translators: %d: children per adult */
		$parts[] = sprintf( _n( '1 adult for every %d child', '1 adult for every %d children', (int) $room->ratio, 'checkmate-checkin' ), (int) $room->ratio );
	}
	if ( ! empty( $room->min_staff ) ) {
		/* translators: %d: adults */
		$parts[] = sprintf( _n( 'at least %d adult', 'at least %d adults', (int) $room->min_staff, 'checkmate-checkin' ), (int) $room->min_staff );
	}
	return implode( ', ', $parts );
}

/**
 * Each room of an activity right now: children in it, adults working in it,
 * and how many adults it needs.
 *
 * @param object[] $rooms Rooms, keyed by id.
 * @param object[] $open  Open check-ins (chkm_get_open_checkins()).
 * @param array    $staff Room id => [ user id => name ] (chkm_room_staff_now()).
 * @return array<int, array{children: int, here: int, staff: string[], needed: int, short: int}>
 *         short: adults missing (0 when the room is fine).
 */
function chkm_room_ratio_status( array $rooms, array $open, array $staff ) {
	$out = array();
	foreach ( $rooms as $id => $room ) {
		$out[ (int) $id ] = array(
			'children' => 0,
			'here'     => 0,
			'staff'    => array_values( $staff[ (int) $id ] ?? array() ),
			'needed'   => 0,
			'short'    => 0,
		);
	}
	foreach ( $open as $row ) {
		$id = (int) ( $row->room_id ?? 0 );
		if ( ! isset( $out[ $id ] ) ) {
			continue;
		}
		++$out[ $id ]['here'];
		if ( 'child' === ( $row->member_type ?? '' ) ) {
			++$out[ $id ]['children'];
		}
	}
	foreach ( $out as $id => &$room ) {
		$room['needed'] = chkm_room_staff_needed( $rooms[ $id ], $room['children'] );
		$room['short']  = max( 0, $room['needed'] - count( $room['staff'] ) );
	}
	unset( $room );
	return $out;
}

// ---------------------------------------------------------------------------
// Database
// ---------------------------------------------------------------------------

/**
 * The rooms a person's role is limited to in a workspace. Empty means every
 * room: no limit, or the person can edit the workspace.
 *
 * @param int $workspace_id Workspace id.
 * @param int $user_id      User id; 0 for the current user.
 * @return int[]
 */
function chkm_user_room_ids( $workspace_id, $user_id = 0 ) {
	global $wpdb;
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( ! $user_id || chkm_can( 'edit_workspace', (int) $workspace_id, $user_id ) ) {
		return array();
	}
	$table = chkm_table( 'workspace_people' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$text = $wpdb->get_var( $wpdb->prepare( "SELECT room_ids FROM {$table} WHERE workspace_id = %d AND user_id = %d", absint( $workspace_id ), $user_id ) );
	return chkm_parse_room_ids( (string) $text );
}

/**
 * The rooms the person (not a station) at Who's here is limited to.
 *
 * @param object $event Event row.
 * @return int[] Empty for every room.
 */
function chkm_event_room_limits( $event ) {
	if ( function_exists( 'chkm_acting_station' ) && chkm_acting_station() ) {
		return array();
	}
	return chkm_user_room_ids( (int) $event->workspace_id );
}

/**
 * Whether a room limit lets someone act on a child in a room: no limit, one of
 * their rooms, or their own family's child (a volunteer still picks up their own).
 *
 * @param int[] $limits     The person's rooms; empty for every room.
 * @param int   $room_id    The child's room.
 * @param bool  $own_family Whether the child is in a household the person may pick up for.
 * @return bool
 */
function chkm_room_limit_allows( array $limits, $room_id, $own_family = false ) {
	return ! $limits || $own_family || in_array( (int) $room_id, array_map( 'intval', $limits ), true );
}

/**
 * Limit a person's role in a workspace to some rooms, or to none (every room).
 *
 * @param int   $workspace_id Workspace id.
 * @param int   $user_id      User id.
 * @param int[] $room_ids     Rooms; ids that are not the workspace's are dropped.
 * @return bool
 */
function chkm_set_user_room_ids( $workspace_id, $user_id, array $room_ids ) {
	global $wpdb;
	$valid = array_map( 'intval', wp_list_pluck( chkm_get_rooms( (int) $workspace_id ), 'id' ) );
	$ids   = array_values( array_intersect( chkm_parse_room_ids( implode( ',', $room_ids ) ), $valid ) );
	return false !== $wpdb->update(
		chkm_table( 'workspace_people' ),
		array(
			'room_ids'   => implode( ',', $ids ),
			'updated_at' => current_time( 'mysql', true ),
		),
		array(
			'workspace_id' => absint( $workspace_id ),
			'user_id'      => absint( $user_id ),
		)
	);
}

/**
 * SQL for the current session of an activity, on room_staff.
 *
 * @param object $event Event row.
 * @return string Safe SQL.
 */
function chkm_room_staff_session_sql( $event ) {
	global $wpdb;
	return empty( $event->repeat_weekly ) ? 'session_date IS NULL' : $wpdb->prepare( 'session_date = %s', chkm_event_session_date( $event ) );
}

/**
 * Who is working in each room of an activity now.
 *
 * @param object $event Event row.
 * @return array<int, array<int, string>> Room id => [ user id => name ].
 */
function chkm_room_staff_now( $event ) {
	global $wpdb;
	$table   = chkm_table( 'room_staff' );
	$session = chkm_room_staff_session_sql( $event );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table() and $wpdb; $session is prepared.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT s.room_id, s.user_id, u.display_name FROM {$table} s JOIN {$wpdb->users} u ON u.ID = s.user_id WHERE s.event_id = %d AND s.left_at IS NULL AND {$session} ORDER BY s.joined_at ASC", absint( $event->id ) ) );
	$out  = array();
	foreach ( $rows as $row ) {
		$out[ (int) $row->room_id ][ (int) $row->user_id ] = (string) $row->display_name;
	}
	return $out;
}

/**
 * Say a person works in a room of an activity now (leaving any other room of
 * it), or, with room 0, that they left.
 *
 * @param object $event   Event row.
 * @param int    $room_id Room id, or 0 to leave.
 * @param int    $user_id User id.
 */
function chkm_set_room_staff( $event, $room_id, $user_id ) {
	global $wpdb;
	$table   = chkm_table( 'room_staff' );
	$session = chkm_room_staff_session_sql( $event );
	$now     = current_time( 'mysql', true );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $session is prepared.
	$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET left_at = %s WHERE event_id = %d AND user_id = %d AND left_at IS NULL AND {$session}", $now, absint( $event->id ), absint( $user_id ) ) );
	if ( $room_id ) {
		$wpdb->insert(
			$table,
			array(
				'workspace_id' => absint( $event->workspace_id ),
				'event_id'     => absint( $event->id ),
				'session_date' => empty( $event->repeat_weekly ) ? null : chkm_event_session_date( $event ),
				'room_id'      => absint( $room_id ),
				'user_id'      => absint( $user_id ),
				'joined_at'    => $now,
			)
		);
	}
}

/**
 * Rooms of an activity that are short of adults now, for warnings.
 *
 * @param object $event Event row.
 * @return array<int, array{name: string, children: int, adults: int, short: int}>
 */
function chkm_event_short_rooms( $event ) {
	$rooms = array();
	foreach ( chkm_event_rooms( $event ) as $room ) {
		if ( ! empty( $room->ratio ) || ! empty( $room->min_staff ) ) {
			$rooms[ (int) $room->id ] = $room;
		}
	}
	if ( ! $rooms ) {
		return array();
	}
	$out = array();
	foreach ( chkm_room_ratio_status( $rooms, chkm_get_open_checkins( $event->id ), chkm_room_staff_now( $event ) ) as $id => $status ) {
		if ( $status['short'] ) {
			$out[ $id ] = array(
				'name'     => $rooms[ $id ]->name,
				'children' => $status['children'],
				'adults'   => count( $status['staff'] ),
				'short'    => $status['short'],
			);
		}
	}
	return $out;
}

/**
 * A warning about one short room.
 *
 * @param array $room From chkm_event_short_rooms().
 * @return string
 */
function chkm_short_room_text( array $room ) {
	/* translators: 1: room, 2: number of adults missing, 3: children, 4: adults */
	return sprintf( _n( '%1$s needs %2$d more adult (%3$d children, %4$d adults).', '%1$s needs %2$d more adults (%3$d children, %4$d adults).', $room['short'], 'checkmate-checkin' ), $room['name'], $room['short'], $room['children'], $room['adults'] );
}

add_action( 'admin_post_chkm_room_staff', 'chkm_handle_room_staff' );
/** Form handler: "I'm in this room" and "Leave room" on Who's here. */
function chkm_handle_room_staff() {
	$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event().
	$event = chkm_checkin_posted_event( $post );
	if ( ! chkm_staff_can_check_out( $event ) || chkm_acting_station() ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$room_id = absint( $post['room_id'] ?? 0 );
	$rooms   = wp_list_pluck( chkm_event_rooms( $event ), 'id' );
	$limits  = chkm_event_room_limits( $event );
	if ( $room_id && ( ! in_array( $room_id, array_map( 'intval', $rooms ), true ) || ( $limits && ! in_array( $room_id, $limits, true ) ) ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	chkm_set_room_staff( $event, $room_id, get_current_user_id() );
	chkm_checkin_redirect( $event, array( 'chkm_view' => 'roster' ) );
}
