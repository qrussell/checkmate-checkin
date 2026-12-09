<?php
/**
 * Volunteer shifts (the "volunteers" module).
 *
 * - Positions: what an activity needs on each date (Greeter x 3), set by
 *   people who schedule volunteers (schedule_volunteers).
 * - Assignments: a person scheduled to a position on a date. Schedulers can
 *   pick anyone in the workspace who may see their own shifts (own_shifts);
 *   they are warned about blockout dates and double bookings. The person is
 *   emailed, then accepts or declines in the app (My schedule).
 * - Swaps: a volunteer who cannot make it asks for a swap. Anyone else in the
 *   workspace with own_shifts sees it in My schedule and can take it; the
 *   shift is theirs then, and the first person is told.
 * - Blockout dates: days a person cannot serve.
 * - Reminders: a daily task emails people the day before an accepted or
 *   still-unanswered shift.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ---------------------------------------------------------------------------
// Pure helpers
// ---------------------------------------------------------------------------

/**
 * Shift statuses and their labels.
 *
 * @return array<string, string>
 */
function chkm_shift_statuses() {
	return array(
		'pending'  => __( 'Not answered yet', 'checkmate-checkin' ),
		'accepted' => __( 'Accepted', 'checkmate-checkin' ),
		'declined' => __( 'Declined', 'checkmate-checkin' ),
		'swap'     => __( 'Looking for a swap', 'checkmate-checkin' ),
	);
}

/**
 * Clean a submitted position.
 *
 * @param array $data name, needed, sort_order.
 * @return array|false False without a name.
 */
function chkm_sanitize_position( array $data ) {
	$name = mb_substr( trim( sanitize_text_field( (string) ( $data['name'] ?? '' ) ) ), 0, 100 );
	if ( '' === $name ) {
		return false;
	}
	return array(
		'name'       => $name,
		'needed'     => max( 1, min( 99, absint( $data['needed'] ?? 1 ) ) ),
		'sort_order' => (int) ( $data['sort_order'] ?? 0 ),
	);
}

/**
 * A date as Y-m-d, or '' when it is not a real date.
 *
 * @param mixed $value Typed date.
 * @return string
 */
function chkm_sanitize_date( $value ) {
	$value = trim( (string) $value );
	if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
		return '';
	}
	return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $value : '';
}

/**
 * Whether a date falls in one of a person's blockouts.
 *
 * @param object[] $blockouts Rows with starts_on and ends_on (Y-m-d).
 * @param string   $date      Y-m-d.
 * @return bool
 */
function chkm_blocked_out_on( array $blockouts, $date ) {
	foreach ( $blockouts as $row ) {
		if ( $date >= (string) $row->starts_on && $date <= (string) $row->ends_on ) {
			return true;
		}
	}
	return false;
}

/**
 * Why scheduling a person on a date deserves a second look.
 *
 * @param object[] $blockouts Their blockouts.
 * @param object[] $shifts    Their other live shifts that date (rows with position_name, event_title).
 * @param string   $date      Y-m-d.
 * @return string[] Warnings, empty when there are none.
 */
function chkm_shift_warnings( array $blockouts, array $shifts, $date ) {
	$out = array();
	if ( chkm_blocked_out_on( $blockouts, $date ) ) {
		$out[] = __( 'blocked out that day', 'checkmate-checkin' );
	}
	foreach ( $shifts as $shift ) {
		/* translators: 1: position, 2: activity */
		$out[] = sprintf( __( 'already serving as %1$s at %2$s', 'checkmate-checkin' ), $shift->position_name, $shift->event_title );
	}
	return $out;
}

/**
 * Whether an activity has a session on a date: its start date, or for a
 * weekly activity, its weekday from the start date on.
 *
 * @param object $event Event row.
 * @param string $date  Y-m-d.
 * @return bool
 */
function chkm_event_meets_on( $event, $date ) {
	if ( empty( $event->starts_at ) || '' === chkm_sanitize_date( $date ) ) {
		return false;
	}
	$tz    = chkm_site_timezone();
	$start = new DateTime( $event->starts_at, new DateTimeZone( 'UTC' ) );
	$start->setTimezone( $tz );
	if ( empty( $event->repeat_weekly ) ) {
		return $start->format( 'Y-m-d' ) === $date;
	}
	$day = new DateTime( $date . ' 12:00:00', $tz );
	return $date >= $start->format( 'Y-m-d' ) && $day->format( 'N' ) === $start->format( 'N' );
}

// ---------------------------------------------------------------------------
// Positions
// ---------------------------------------------------------------------------

/**
 * An activity's positions, in order.
 *
 * @param int $event_id Event id.
 * @return object[]
 */
function chkm_get_positions( $event_id ) {
	global $wpdb;
	$table = chkm_table( 'positions' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d ORDER BY sort_order ASC, id ASC", absint( $event_id ) ) );
}

/**
 * One position.
 *
 * @param int $id Position id.
 * @return object|null
 */
function chkm_get_position( $id ) {
	global $wpdb;
	$table = chkm_table( 'positions' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) );
}

/**
 * Add or update a position of an activity.
 *
 * @param object $event Event row.
 * @param array  $data  Submitted fields.
 * @param int    $id    Position id, 0 for a new one.
 * @return int Position id, 0 on failure.
 */
function chkm_save_position( $event, array $data, $id = 0 ) {
	global $wpdb;
	$clean = chkm_sanitize_position( $data );
	if ( false === $clean ) {
		return 0;
	}
	$table = chkm_table( 'positions' );
	if ( $id ) {
		$row = chkm_get_position( $id );
		if ( ! $row || (int) $row->event_id !== (int) $event->id ) {
			return 0;
		}
		$wpdb->update( $table, $clean, array( 'id' => absint( $id ) ) );
		return absint( $id );
	}
	$ok = $wpdb->insert(
		$table,
		$clean + array(
			'event_id'     => (int) $event->id,
			'workspace_id' => (int) $event->workspace_id,
		)
	);
	return $ok ? (int) $wpdb->insert_id : 0;
}

/**
 * Save an activity's whole Positions table in one go: change the positions
 * that changed, delete the ones marked (with their shifts), and add the new
 * rows that have a name. Blank new rows are skipped.
 *
 * @param object $event Event row.
 * @param array  $rows  Posted rows (unslashed), keyed by position id, or by "new…".
 * @return string Notice key: positions_saved, or positions_name when a row needs a name.
 */
function chkm_save_positions_table( $event, array $rows ) {
	$existing = array();
	foreach ( chkm_get_positions( (int) $event->id ) as $position ) {
		$existing[ (int) $position->id ] = $position;
	}
	$notice = 'positions_saved';
	foreach ( $rows as $key => $data ) {
		if ( ! is_array( $data ) ) {
			continue;
		}
		$is_new = 0 === strpos( (string) $key, 'new' );
		$id     = $is_new ? 0 : absint( $key );
		if ( ! $is_new && ! isset( $existing[ $id ] ) ) {
			continue;
		}
		if ( ! $is_new && ! empty( $data['remove'] ) ) {
			if ( chkm_delete_position( $event, $id ) ) {
				chkm_log( 'position_deleted', (int) $event->workspace_id, 'position', $id );
			}
			continue;
		}
		$clean = chkm_sanitize_position( $data );
		if ( false === $clean ) {
			if ( ! $is_new ) {
				$notice = 'positions_name';
			}
			continue;
		}
		if ( ! $is_new ) {
			$old = $existing[ $id ];
			if ( $clean['name'] === $old->name && (int) $clean['needed'] === (int) $old->needed && (int) $clean['sort_order'] === (int) $old->sort_order ) {
				continue;
			}
		}
		$saved = chkm_save_position( $event, $data, $id );
		if ( $saved ) {
			chkm_log( 'position_saved', (int) $event->workspace_id, 'position', $saved, array( 'name' => $clean['name'] ) );
		}
	}
	return $notice;
}

/**
 * Delete a position and its shifts.
 *
 * @param object $event Event row.
 * @param int    $id    Position id.
 * @return bool
 */
function chkm_delete_position( $event, $id ) {
	global $wpdb;
	$row = chkm_get_position( $id );
	if ( ! $row || (int) $row->event_id !== (int) $event->id ) {
		return false;
	}
	$wpdb->delete( chkm_table( 'assignments' ), array( 'position_id' => (int) $row->id ) );
	return (bool) $wpdb->delete( chkm_table( 'positions' ), array( 'id' => (int) $row->id ) );
}

// ---------------------------------------------------------------------------
// Shifts (assignments)
// ---------------------------------------------------------------------------

/**
 * Shifts with their position, activity and person.
 *
 * @param array $args event_id, workspace_ids, user_id, session_date, from (Y-m-d), statuses, exclude_user.
 * @return object[] Rows with position_name, event_title, display_name, user_email.
 */
function chkm_get_shifts( array $args = array() ) {
	global $wpdb;
	$a     = chkm_table( 'assignments' );
	$p     = chkm_table( 'positions' );
	$e     = chkm_table( 'events' );
	$where = array( '1=1' );
	$vals  = array();
	if ( ! empty( $args['event_id'] ) ) {
		$where[] = 'a.event_id = %d';
		$vals[]  = absint( $args['event_id'] );
	}
	if ( isset( $args['workspace_ids'] ) ) {
		$ids = array_filter( array_map( 'absint', (array) $args['workspace_ids'] ) );
		if ( ! $ids ) {
			return array();
		}
		$where[] = 'a.workspace_id IN (' . implode( ',', $ids ) . ')';
	}
	if ( ! empty( $args['user_id'] ) ) {
		$where[] = 'a.user_id = %d';
		$vals[]  = absint( $args['user_id'] );
	}
	if ( ! empty( $args['exclude_user'] ) ) {
		$where[] = 'a.user_id <> %d';
		$vals[]  = absint( $args['exclude_user'] );
	}
	if ( ! empty( $args['session_date'] ) ) {
		$where[] = 'a.session_date = %s';
		$vals[]  = (string) $args['session_date'];
	}
	if ( ! empty( $args['from'] ) ) {
		$where[] = 'a.session_date >= %s';
		$vals[]  = (string) $args['from'];
	}
	if ( ! empty( $args['statuses'] ) ) {
		$statuses = array_intersect( (array) $args['statuses'], array_keys( chkm_shift_statuses() ) );
		if ( ! $statuses ) {
			return array();
		}
		$where[] = "a.status IN ('" . implode( "','", $statuses ) . "')";
	}
	$sql = "SELECT a.*, p.name AS position_name, e.title AS event_title, e.starts_at AS event_starts_at, e.location AS event_location, u.display_name, u.user_email
		FROM {$a} a
		JOIN {$p} p ON p.id = a.position_id
		JOIN {$e} e ON e.id = a.event_id
		LEFT JOIN {$wpdb->users} u ON u.ID = a.user_id
		WHERE " . implode( ' AND ', $where ) . ' ORDER BY a.session_date ASC, p.sort_order ASC, p.id ASC, u.display_name ASC';
	if ( $vals ) {
		$sql = $wpdb->prepare( $sql, $vals ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above.
	}
	return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above, or fixed SQL.
}

/**
 * One shift, with its position, activity and person.
 *
 * @param int $id Assignment id.
 * @return object|null
 */
function chkm_get_shift( $id ) {
	global $wpdb;
	$a = chkm_table( 'assignments' );
	$p = chkm_table( 'positions' );
	$e = chkm_table( 'events' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table() and $wpdb.
	$sql = $wpdb->prepare( "SELECT a.*, p.name AS position_name, e.title AS event_title, e.starts_at AS event_starts_at, e.location AS event_location, u.display_name, u.user_email FROM {$a} a JOIN {$p} p ON p.id = a.position_id JOIN {$e} e ON e.id = a.event_id LEFT JOIN {$wpdb->users} u ON u.ID = a.user_id WHERE a.id = %d", absint( $id ) );
	return $wpdb->get_row( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
}

/**
 * People a workspace's schedulers can put on a shift: those with own_shifts.
 *
 * @param int $workspace_id Workspace id.
 * @return object[] Rows from chkm_get_workspace_people().
 */
function chkm_schedulable_people( $workspace_id ) {
	return array_values(
		array_filter(
			chkm_get_workspace_people( $workspace_id ),
			function ( $person ) use ( $workspace_id ) {
				return chkm_can( 'own_shifts', $workspace_id, (int) $person->user_id );
			}
		)
	);
}

/**
 * A person's blockout dates, soonest first.
 *
 * @param int  $user_id  WordPress user id.
 * @param bool $upcoming Only those that have not ended.
 * @return object[]
 */
function chkm_get_blockouts( $user_id, $upcoming = false ) {
	global $wpdb;
	$table = chkm_table( 'blockouts' );
	$from  = $upcoming ? chkm_site_today() : '0000-00-00';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d AND ends_on >= %s ORDER BY starts_on ASC", absint( $user_id ), $from ) );
}

/**
 * Add a blockout.
 *
 * @param int    $user_id WordPress user id.
 * @param string $from    Y-m-d.
 * @param string $to      Y-m-d, empty for one day.
 * @param string $note    Optional note.
 * @return int|WP_Error Id.
 */
function chkm_add_blockout( $user_id, $from, $to, $note = '' ) {
	global $wpdb;
	$from = chkm_sanitize_date( $from );
	$to   = '' === trim( (string) $to ) ? $from : chkm_sanitize_date( $to );
	if ( '' === $from || '' === $to ) {
		return new WP_Error( 'date', __( 'Choose a date.', 'checkmate-checkin' ) );
	}
	if ( $to < $from ) {
		list( $from, $to ) = array( $to, $from );
	}
	$ok = $wpdb->insert(
		chkm_table( 'blockouts' ),
		array(
			'user_id'    => absint( $user_id ),
			'starts_on'  => $from,
			'ends_on'    => $to,
			'note'       => mb_substr( sanitize_text_field( (string) $note ), 0, 191 ),
			'created_at' => current_time( 'mysql', true ),
		)
	);
	return $ok ? (int) $wpdb->insert_id : new WP_Error( 'db', __( 'The date could not be saved.', 'checkmate-checkin' ) );
}

/**
 * Remove one of a person's blockouts.
 *
 * @param int $user_id WordPress user id.
 * @param int $id      Blockout id.
 * @return bool
 */
function chkm_delete_blockout( $user_id, $id ) {
	global $wpdb;
	return (bool) $wpdb->delete(
		chkm_table( 'blockouts' ),
		array(
			'id'      => absint( $id ),
			'user_id' => absint( $user_id ),
		)
	);
}

/**
 * Warnings for putting a person on a shift on a date.
 *
 * @param int    $user_id WordPress user id.
 * @param string $date    Y-m-d.
 * @return string[]
 */
function chkm_person_shift_warnings( $user_id, $date ) {
	$shifts = chkm_get_shifts(
		array(
			'user_id'      => $user_id,
			'session_date' => $date,
			'statuses'     => array( 'pending', 'accepted', 'swap' ),
		)
	);
	return chkm_shift_warnings( chkm_get_blockouts( $user_id ), $shifts, $date );
}

/**
 * Schedule a person to a position on a date, and email them.
 *
 * @param object $position Position row.
 * @param int    $user_id  WordPress user id.
 * @param string $date     Y-m-d.
 * @return int|WP_Error Assignment id.
 */
function chkm_schedule_volunteer( $position, $user_id, $date ) {
	global $wpdb;
	$event = chkm_get_event( (int) $position->event_id );
	$date  = chkm_sanitize_date( $date );
	if ( ! $event || ! chkm_event_meets_on( $event, $date ) ) {
		return new WP_Error( 'date', __( 'The activity does not meet that day.', 'checkmate-checkin' ) );
	}
	if ( ! chkm_can( 'own_shifts', (int) $event->workspace_id, $user_id ) ) {
		return new WP_Error( 'person', __( 'That person does not volunteer in this workspace.', 'checkmate-checkin' ) );
	}
	foreach ( chkm_get_shifts(
		array(
			'event_id'     => $event->id,
			'user_id'      => $user_id,
			'session_date' => $date,
		)
	) as $shift ) {
		if ( (int) $shift->position_id === (int) $position->id && 'declined' !== $shift->status ) {
			return new WP_Error( 'twice', __( 'That person is already on this position that day.', 'checkmate-checkin' ) );
		}
	}
	$ok = $wpdb->insert(
		chkm_table( 'assignments' ),
		array(
			'position_id'  => (int) $position->id,
			'event_id'     => (int) $event->id,
			'workspace_id' => (int) $event->workspace_id,
			'user_id'      => absint( $user_id ),
			'session_date' => $date,
			'status'       => 'pending',
			'assigned_by'  => get_current_user_id() ? get_current_user_id() : null,
			'created_at'   => current_time( 'mysql', true ),
		)
	);
	if ( ! $ok ) {
		return new WP_Error( 'db', __( 'The shift could not be saved.', 'checkmate-checkin' ) );
	}
	$id = (int) $wpdb->insert_id;
	chkm_log(
		'shift_assigned',
		(int) $event->workspace_id,
		'shift',
		$id,
		array(
			'user'     => absint( $user_id ),
			'position' => $position->name,
			'date'     => $date,
		)
	);
	chkm_notify_shift( chkm_get_shift( $id ), 'assigned' );
	return $id;
}

/**
 * Take a person off a shift (a scheduler's undo). They are told.
 *
 * @param object $shift Shift row from chkm_get_shift().
 * @return bool
 */
function chkm_remove_shift( $shift ) {
	global $wpdb;
	$ok = (bool) $wpdb->delete( chkm_table( 'assignments' ), array( 'id' => (int) $shift->id ) );
	if ( $ok ) {
		chkm_log(
			'shift_removed',
			(int) $shift->workspace_id,
			'shift',
			(int) $shift->id,
			array(
				'user' => (int) $shift->user_id,
				'date' => $shift->session_date,
			)
		);
		if ( $shift->session_date >= chkm_site_today() ) {
			chkm_notify_shift( $shift, 'removed' );
		}
	}
	return $ok;
}

/**
 * A volunteer answers their own shift: accept, decline or ask for a swap.
 *
 * @param object $shift  Shift row.
 * @param string $answer accepted, declined or swap.
 * @return bool
 */
function chkm_answer_shift( $shift, $answer ) {
	global $wpdb;
	if ( ! in_array( $answer, array( 'accepted', 'declined', 'swap' ), true ) || $shift->session_date < chkm_site_today() ) {
		return false;
	}
	$ok = false !== $wpdb->update(
		chkm_table( 'assignments' ),
		array(
			'status'       => $answer,
			'responded_at' => current_time( 'mysql', true ),
		),
		array( 'id' => (int) $shift->id )
	);
	if ( $ok ) {
		chkm_log(
			'shift_' . $answer,
			(int) $shift->workspace_id,
			'shift',
			(int) $shift->id,
			array( 'date' => $shift->session_date )
		);
	}
	return $ok;
}

/**
 * Someone takes a shift another volunteer asked to swap. It becomes theirs,
 * accepted; the first volunteer is told.
 *
 * @param object $shift   Shift row, status swap.
 * @param int    $user_id Who takes it.
 * @return true|WP_Error
 */
function chkm_take_swap( $shift, $user_id ) {
	global $wpdb;
	if ( 'swap' !== $shift->status || (int) $shift->user_id === (int) $user_id || $shift->session_date < chkm_site_today() ) {
		return new WP_Error( 'gone', __( 'That shift is no longer looking for a swap.', 'checkmate-checkin' ) );
	}
	if ( ! chkm_can( 'own_shifts', (int) $shift->workspace_id, $user_id ) ) {
		return new WP_Error( 'person', __( 'You do not volunteer in this workspace.', 'checkmate-checkin' ) );
	}
	// Only the first person to take it gets it.
	$rows = $wpdb->query(
		$wpdb->prepare(
			'UPDATE ' . chkm_table( 'assignments' ) . " SET user_id = %d, status = 'accepted', responded_at = %s, reminded_at = NULL WHERE id = %d AND status = 'swap'", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from chkm_table().
			absint( $user_id ),
			current_time( 'mysql', true ),
			(int) $shift->id
		)
	);
	if ( 1 !== (int) $rows ) {
		return new WP_Error( 'gone', __( 'That shift is no longer looking for a swap.', 'checkmate-checkin' ) );
	}
	chkm_log(
		'shift_swapped',
		(int) $shift->workspace_id,
		'shift',
		(int) $shift->id,
		array(
			'from' => (int) $shift->user_id,
			'to'   => absint( $user_id ),
			'date' => $shift->session_date,
		)
	);
	chkm_notify_shift( $shift, 'swapped' );
	return true;
}

/**
 * Shifts other volunteers want to swap that this person could take: in
 * workspaces where they have own_shifts and the volunteers module, from today.
 *
 * @param int $user_id WordPress user id.
 * @return object[]
 */
function chkm_open_swaps_for( $user_id ) {
	$spaces = array();
	foreach ( chkm_workspace_ids_where( 'own_shifts', $user_id ) as $ws_id ) {
		$ws = chkm_get_workspace( $ws_id );
		if ( $ws && ! chkm_workspace_is_closed( $ws ) && chkm_workspace_has_module( $ws, 'volunteers' ) ) {
			$spaces[] = (int) $ws_id;
		}
	}
	return chkm_get_shifts(
		array(
			'workspace_ids' => $spaces,
			'statuses'      => array( 'swap' ),
			'from'          => chkm_site_today(),
			'exclude_user'  => $user_id,
		)
	);
}

/**
 * Whether a person sees My schedule in the app: they may see their own shifts
 * in a workspace with the volunteers module.
 *
 * @param int $user_id WordPress user id.
 * @return bool
 */
function chkm_user_volunteers( $user_id ) {
	foreach ( chkm_workspace_ids_where( 'own_shifts', $user_id ) as $ws_id ) {
		$ws = chkm_get_workspace( $ws_id );
		if ( $ws && ! chkm_workspace_is_closed( $ws ) && chkm_workspace_has_module( $ws, 'volunteers' ) ) {
			return true;
		}
	}
	return false;
}

// ---------------------------------------------------------------------------
// Email
// ---------------------------------------------------------------------------

/**
 * The words of a shift email.
 *
 * @param object $shift Shift row from chkm_get_shift().
 * @param string $kind  assigned, reminder, swapped or removed.
 * @return array{subject: string, body: string}
 */
function chkm_shift_message( $shift, $kind ) {
	$date = wp_date( get_option( 'date_format' ), strtotime( $shift->session_date . ' 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) );
	$time = '';
	if ( ! empty( $shift->event_starts_at ) ) {
		$time = wp_date( get_option( 'time_format' ), strtotime( $shift->event_starts_at . ' UTC' ), chkm_site_timezone() );
	}
	$what = trim( sprintf( '%s, %s %s', $shift->event_title, $date, $time ) );
	$link = chkm_app_url( array( 's' => 'schedule' ) );
	switch ( $kind ) {
		case 'reminder':
			/* translators: %s: position */
			$subject = sprintf( __( 'Reminder: you serve tomorrow as %s', 'checkmate-checkin' ), $shift->position_name );
			/* translators: 1: position, 2: activity and time, 3: link */
			$body = sprintf( __( "You are on the schedule tomorrow as %1\$s at %2\$s.\n\nIf you can no longer make it, ask for a swap: %3\$s", 'checkmate-checkin' ), $shift->position_name, $what, $link );
			break;
		case 'swapped':
			/* translators: %s: position */
			$subject = sprintf( __( 'Your %s shift was taken', 'checkmate-checkin' ), $shift->position_name );
			/* translators: 1: position, 2: activity and time */
			$body = sprintf( __( "Someone took your swap: you are no longer serving as %1\$s at %2\$s.\n\nThank you.", 'checkmate-checkin' ), $shift->position_name, $what );
			break;
		case 'removed':
			/* translators: %s: position */
			$subject = sprintf( __( 'You are off the schedule: %s', 'checkmate-checkin' ), $shift->position_name );
			/* translators: 1: position, 2: activity and time */
			$body = sprintf( __( 'You were taken off the schedule as %1$s at %2$s.', 'checkmate-checkin' ), $shift->position_name, $what );
			break;
		default:
			/* translators: %s: position */
			$subject = sprintf( __( 'You are on the schedule: %s', 'checkmate-checkin' ), $shift->position_name );
			/* translators: 1: position, 2: activity and time, 3: link */
			$body = sprintf( __( "You were scheduled as %1\$s at %2\$s.\n\nPlease accept or decline: %3\$s", 'checkmate-checkin' ), $shift->position_name, $what, $link );
	}
	return array(
		'subject' => $subject,
		'body'    => $body,
	);
}

/**
 * Tell a volunteer about a shift: an app notification, or an email when none
 * of their devices has notifications on.
 *
 * @param object|null $shift Shift row from chkm_get_shift().
 * @param string      $kind  assigned, reminder, swapped or removed.
 * @return bool
 */
function chkm_notify_shift( $shift, $kind ) {
	if ( ! $shift || ( empty( $shift->user_email ) && empty( $shift->user_id ) ) ) {
		return false;
	}
	$msg = chkm_shift_message( $shift, $kind );
	return chkm_message_sent(
		chkm_send_message(
			array(
				'user_id' => (int) ( $shift->user_id ?? 0 ),
				'email'   => (string) ( $shift->user_email ?? '' ),
			),
			array(
				'subject'      => $msg['subject'],
				'body'         => $msg['body'],
				'short'        => strtok( $msg['body'], "\n" ),
				'url'          => chkm_app_url( array( 's' => 'schedule' ) ),
				'tag'          => 'chkm-shift-' . (int) $shift->id,
				'workspace_id' => (int) ( $shift->workspace_id ?? 0 ),
				'event_id'     => (int) ( $shift->event_id ?? 0 ),
			)
		)
	);
}

add_action( 'init', 'chkm_schedule_shift_reminders' );
/** Make sure the daily reminder task is scheduled. */
function chkm_schedule_shift_reminders() {
	if ( ! wp_next_scheduled( 'chkm_shift_reminders' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'chkm_shift_reminders' );
	}
}

add_action( 'chkm_shift_reminders', 'chkm_send_shift_reminders' );
/**
 * Email everyone serving tomorrow (accepted or not yet answered), once.
 *
 * @param int|null $now Unix time; now when null.
 * @return int How many reminders were sent.
 */
function chkm_send_shift_reminders( $now = null ) {
	global $wpdb;
	$tomorrow = chkm_site_today( ( null === $now ? time() : (int) $now ) + DAY_IN_SECONDS );
	$sent     = 0;
	foreach ( chkm_get_shifts(
		array(
			'session_date' => $tomorrow,
			'statuses'     => array( 'pending', 'accepted' ),
		)
	) as $shift ) {
		if ( ! empty( $shift->reminded_at ) ) {
			continue;
		}
		$ws = chkm_get_workspace( (int) $shift->workspace_id );
		if ( ! $ws || chkm_workspace_is_closed( $ws ) || ! chkm_workspace_has_module( $ws, 'volunteers' ) ) {
			continue;
		}
		$wpdb->update( chkm_table( 'assignments' ), array( 'reminded_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $shift->id ) );
		if ( chkm_notify_shift( $shift, 'reminder' ) ) {
			++$sent;
		}
	}
	return $sent;
}
