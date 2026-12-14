<?php
/**
 * Class rosters, suggested classes and school grades that move up.
 *
 * - A room's roster is built from attendance: every child ever checked in to
 *   that room, with their age and grade now, first and last visit, number of
 *   visits, and whether they are still coming ("Not seen lately", after a
 *   number of weeks each workspace chooses) or have outgrown the room
 *   ("Aged out", with the room they fit now).
 * - At check-in each child gets a suggested room: the room they went to last
 *   time if they still fit it and it has space, else the first room that
 *   fits. Families and staff may pick another room; nobody is forced.
 * - Staff can move a checked-in child to another room from Who's here.
 * - School grades move up once a year on the rollover date (August 1 by
 *   default, Settings → General). Grades of guests, kept on their check-in,
 *   are moved up when read.
 *
 * The functions down to chkm_roster_flags() hold no WordPress state, so they
 * are unit tested.
 *
 * @package CheckMate
 */

defined( 'ABSPATH' ) || exit;

/** Weeks without a visit before a child shows as "Not seen lately", unless the workspace chose otherwise. */
define( 'CHKM_ROSTER_WEEKS_DEFAULT', 6 );

/** Option: weeks before "Not seen lately", keyed by workspace id. */
define( 'CHKM_ROSTER_WEEKS_OPTION', 'chkm_roster_weeks' );

/** Option: the school year (the calendar year it starts) all saved grades are for. */
define( 'CHKM_GRADES_YEAR_OPTION', 'chkm_grades_year' );

/**
 * The school year a day falls in, as the calendar year that school year
 * started: with an August 1 rollover, 2027-03-10 is in school year 2026.
 *
 * @param string $date     Y-m-d.
 * @param string $rollover m-d the school year starts.
 * @return int
 */
function chkm_school_year( $date, $rollover = '08-01' ) {
	$year = (int) substr( (string) $date, 0, 4 );
	return substr( (string) $date, 5, 5 ) >= $rollover ? $year : $year - 1;
}

/**
 * A rollover date as typed or chosen (m-d), or the default 08-01.
 *
 * @param mixed $value Raw value: "m-d", or array with m and d.
 * @return string
 */
function chkm_clean_rollover( $value ) {
	if ( is_array( $value ) ) {
		$value = sprintf( '%02d-%02d', (int) ( $value['m'] ?? 0 ), (int) ( $value['d'] ?? 0 ) );
	}
	if ( ! is_string( $value ) || ! preg_match( '/^(\d{2})-(\d{2})$/', $value, $m ) || ! checkdate( (int) $m[1], (int) $m[2], 2023 ) ) {
		return '08-01';
	}
	return $value;
}

/**
 * A grade moved on by the school years between two years.
 *
 * @param int|string|null $grade     Grade then (-2 to 12), or null.
 * @param int             $from_year School year the grade was for.
 * @param int             $to_year   School year wanted.
 * @return int|null Null when unknown or past grade 12.
 */
function chkm_grade_in_year( $grade, $from_year, $to_year ) {
	if ( null === $grade || '' === $grade ) {
		return null;
	}
	$now = (int) $grade + max( 0, (int) $to_year - (int) $from_year );
	return $now > 12 ? null : $now;
}

/**
 * The room to suggest for a child: the one they usually go to, if it is
 * open to them (they fit it, and it has space), else the first room that
 * fits and has space.
 *
 * @param object[]        $rooms  Rooms in order.
 * @param array           $child  birthdate, grade.
 * @param array<int, int> $counts Children in each room now, by room id.
 * @param string          $today  Y-m-d.
 * @param int             $usual  Room id they went to last time, or 0.
 * @return array{room: object|null, full: bool}
 */
function chkm_suggest_room( array $rooms, array $child, array $counts, $today, $usual = 0 ) {
	if ( $usual ) {
		foreach ( $rooms as $room ) {
			if ( (int) $room->id === (int) $usual
				&& ( chkm_room_has_rules( $room ) && chkm_room_fits( $room, $child, $today ) )
				&& ! chkm_room_is_full( $room, $counts ) ) {
				return array(
					'room' => $room,
					'full' => false,
				);
			}
		}
	}
	return chkm_pick_room( $rooms, $child, $counts, $today );
}

/**
 * Whether a room has an age or grade rule.
 *
 * @param object $room Room row.
 * @return bool
 */
function chkm_room_has_rules( $room ) {
	return null !== $room->min_age_months || null !== $room->max_age_months || null !== $room->min_grade || null !== $room->max_grade;
}

/**
 * Whether a room has no space left.
 *
 * @param object          $room   Room row.
 * @param array<int, int> $counts Children in each room now, by room id.
 * @return bool
 */
function chkm_room_is_full( $room, array $counts ) {
	return ! empty( $room->capacity ) && ( $counts[ (int) $room->id ] ?? 0 ) >= (int) $room->capacity;
}

/**
 * How a child stands against a room on its roster.
 *
 * @param object   $room      The roster's room.
 * @param object[] $rooms     All rooms, in order.
 * @param array    $child     birthdate, grade (now).
 * @param string   $last_seen Y-m-d of their last visit.
 * @param string   $today     Y-m-d.
 * @param int      $weeks     Weeks without a visit before "Not seen lately".
 * @return array{aged_out: bool, too_young: bool, away: bool, fits: object|null}
 *         fits: the first other room they fit, when they no longer fit this one.
 */
function chkm_roster_flags( $room, array $rooms, array $child, $last_seen, $today, $weeks ) {
	$out    = array(
		'aged_out'  => false,
		'too_young' => false,
		'away'      => false,
		'fits'      => null,
	);
	$cutoff = gmdate( 'Y-m-d', strtotime( $today . ' 00:00:00 UTC' ) - max( 1, (int) $weeks ) * 7 * 86400 );
	if ( '' !== (string) $last_seen && $last_seen < $cutoff ) {
		$out['away'] = true;
	}
	$months = chkm_age_in_months( $child['birthdate'] ?? '', $today );
	$grade  = isset( $child['grade'] ) && '' !== $child['grade'] ? (int) $child['grade'] : null;
	if ( ! chkm_room_has_rules( $room ) || ( null === $months && null === $grade ) || chkm_room_fits( $room, $child, $today ) ) {
		return $out;
	}
	$older = ( null !== $months && null !== $room->max_age_months && $months >= (int) $room->max_age_months + 12 )
		|| ( null !== $grade && null !== $room->max_grade && $grade > (int) $room->max_grade );
	if ( $older ) {
		$out['aged_out'] = true;
	} else {
		$out['too_young'] = true;
	}
	foreach ( $rooms as $other ) {
		if ( (int) $other->id !== (int) $room->id && chkm_room_has_rules( $other ) && chkm_room_fits( $other, $child, $today ) ) {
			$out['fits'] = $other;
			break;
		}
	}
	return $out;
}

// ---------------------------------------------------------------------------
// Grades move up each school year
// ---------------------------------------------------------------------------

/**
 * The school year rollover date (m-d) from Settings.
 *
 * @return string
 */
function chkm_grade_rollover() {
	$settings = function_exists( 'chkm_get_settings' ) ? chkm_get_settings() : array();
	return chkm_clean_rollover( $settings['grade_rollover'] ?? '08-01' );
}

/**
 * The school year today is in.
 *
 * @return int
 */
function chkm_current_school_year() {
	return chkm_school_year( chkm_site_today(), chkm_grade_rollover() );
}

add_action( 'init', 'chkm_maybe_roll_grades', 5 );
/**
 * Once a new school year starts, move every saved grade up by the years
 * passed; grade 12 becomes no grade. The first run only notes the year.
 *
 * @return int Grades moved up (0 when nothing was due).
 */
function chkm_maybe_roll_grades() {
	global $wpdb;
	$now = chkm_current_school_year();
	$was = (int) get_option( CHKM_GRADES_YEAR_OPTION, 0 );
	if ( ! $was ) {
		update_option( CHKM_GRADES_YEAR_OPTION, $now );
		return 0;
	}
	if ( $was >= $now ) {
		return 0;
	}
	// Claim the roll: only the request that changes the option moves grades.
	$claimed = $wpdb->update(
		$wpdb->options,
		array( 'option_value' => (string) $now ),
		array(
			'option_name'  => CHKM_GRADES_YEAR_OPTION,
			'option_value' => (string) $was,
		)
	);
	wp_cache_delete( CHKM_GRADES_YEAR_OPTION, 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	if ( 1 !== (int) $claimed ) {
		return 0;
	}
	$years = $now - $was;
	$table = chkm_table( 'members' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
	$moved = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET grade = IF(grade + %d > 12, NULL, grade + %d) WHERE grade IS NOT NULL", $years, $years ) );
	chkm_log(
		'grades_rolled',
		null,
		'site',
		0,
		array(
			'year'   => $now,
			'people' => $moved,
		)
	);
	return $moved;
}

// ---------------------------------------------------------------------------
// Suggested rooms at check-in
// ---------------------------------------------------------------------------

/**
 * The room each child was checked in to last time in a workspace.
 *
 * @param int   $workspace_id Workspace id.
 * @param int[] $member_ids   Member ids.
 * @return array<int, int> Room id by member id.
 */
function chkm_usual_rooms( $workspace_id, array $member_ids ) {
	global $wpdb;
	$member_ids = array_values( array_unique( array_filter( array_map( 'absint', $member_ids ) ) ) );
	if ( ! $member_ids || ! $workspace_id ) {
		return array();
	}
	$table        = chkm_table( 'attendance' );
	$placeholders = implode( ',', array_fill( 0, count( $member_ids ), '%d' ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table(); one %d per id.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT member_id, room_id FROM {$table} WHERE id IN (SELECT MAX(id) FROM {$table} WHERE workspace_id = %d AND action = 'check_in' AND room_id IS NOT NULL AND member_id IN ({$placeholders}) GROUP BY member_id)", absint( $workspace_id ), ...$member_ids ) );
	$out  = array();
	foreach ( $rows as $row ) {
		$out[ (int) $row->member_id ] = (int) $row->room_id;
	}
	return $out;
}

/**
 * Suggested rooms for children about to check in, for the room list shown
 * beside each name.
 *
 * @param object $event  Event row.
 * @param array  $people Keyed as the form keys them; each member_type and
 *                       member_id (a member row's id counts as one), or
 *                       birthdate and grade.
 * @return array{rooms: object[], suggest: array<int|string, int>} suggest: room id by key (0: none fits).
 */
function chkm_room_suggestions( $event, array $people ) {
	$rooms = chkm_event_rooms( $event );
	$out   = array(
		'rooms'   => $rooms,
		'suggest' => array(),
	);
	if ( count( $rooms ) < 2 ) {
		return $out;
	}
	$ids = array();
	foreach ( $people as $person ) {
		$person = (array) $person;
		$mid    = (int) ( $person['member_id'] ?? ( $person['id'] ?? 0 ) );
		if ( 'child' === ( $person['member_type'] ?? '' ) && $mid ) {
			$ids[] = $mid;
		}
	}
	$members = $ids ? chkm_get_members_by_ids( $ids ) : array();
	$usual   = chkm_usual_rooms( (int) ( $event->workspace_id ?? 0 ), $ids );
	$counts  = chkm_room_counts( chkm_get_open_checkins( $event->id ) );
	$today   = chkm_event_session_date( $event );
	foreach ( $people as $key => $person ) {
		$person = (array) $person;
		if ( 'child' !== ( $person['member_type'] ?? '' ) ) {
			continue;
		}
		$mid                    = (int) ( $person['member_id'] ?? ( $person['id'] ?? 0 ) );
		$member                 = $mid ? ( $members[ $mid ] ?? null ) : null;
		$pick                   = chkm_suggest_room(
			$rooms,
			array(
				'birthdate' => $member ? (string) $member->birthdate : (string) ( $person['birthdate'] ?? '' ),
				'grade'     => $member ? $member->grade : ( $person['grade'] ?? null ),
			),
			$counts,
			$today,
			$usual[ $mid ] ?? 0
		);
		$out['suggest'][ $key ] = $pick['room'] ? (int) $pick['room']->id : 0;
	}
	return $out;
}

/**
 * The "Class" list beside a child at check-in: the suggested room first, then
 * every other room with its ages or grades. Shown only when the activity has
 * two rooms or more.
 *
 * @param object[] $rooms   The activity's rooms.
 * @param string   $name    Field name.
 * @param int      $suggest Suggested room id; 0 when none fits or it is not known yet.
 * @param int      $chosen  Room chosen before an error, or 0.
 */
function chkm_render_room_pick( array $rooms, $name, $suggest, $chosen = 0 ) {
	if ( count( $rooms ) < 2 ) {
		return;
	}
	?>
	<label class="chkm-room-pick"><span><?php esc_html_e( 'Class', 'checkmate-checkin' ); ?></span>
		<select name="<?php echo esc_attr( $name ); ?>" data-chkm-room-pick>
			<option value="" data-auto="1">
				<?php
				$named = null;
				foreach ( $rooms as $room ) {
					if ( (int) $room->id === (int) $suggest ) {
						$named = $room;
					}
				}
				echo $named
					/* translators: %s: room or class name */
					? esc_html( sprintf( __( 'Suggested: %s', 'checkmate-checkin' ), $named->name ) )
					: esc_html__( 'Suggested by age or grade', 'checkmate-checkin' );
				?>
			</option>
			<?php foreach ( $rooms as $room ) : ?>
				<?php $rules = chkm_room_rules_text( $room ); ?>
				<option value="<?php echo esc_attr( (string) $room->id ); ?>" <?php selected( (int) $chosen, (int) $room->id ); ?>><?php echo esc_html( $room->name . ( '' !== $rules ? ' (' . $rules . ')' : '' ) ); ?></option>
			<?php endforeach; ?>
		</select></label>
	<?php
}

/**
 * The rooms of an activity as data for the check-in page script, which names
 * the suggested room as a family types a child's date of birth or grade.
 *
 * @param object[] $rooms Rooms in order.
 * @return string JSON.
 */
function chkm_rooms_script_data( array $rooms ) {
	$out = array();
	foreach ( $rooms as $room ) {
		$out[] = array(
			'id'       => (int) $room->id,
			'name'     => (string) $room->name,
			'minAge'   => null === $room->min_age_months ? null : (int) $room->min_age_months,
			'maxAge'   => null === $room->max_age_months ? null : (int) $room->max_age_months,
			'minGrade' => null === $room->min_grade ? null : (int) $room->min_grade,
			'maxGrade' => null === $room->max_grade ? null : (int) $room->max_grade,
		);
	}
	return (string) wp_json_encode(
		array(
			'rooms'     => $out,
			'today'     => chkm_site_today(),
			/* translators: %s: room or class name */
			'suggested' => __( 'Suggested: %s', 'checkmate-checkin' ),
			'unknown'   => __( 'Suggested by age or grade', 'checkmate-checkin' ),
		)
	);
}

/**
 * The room a family or staff member chose for each person, from the form.
 * Sets room_choice on people keyed as the form keys them.
 *
 * @param array $people People keyed by form id.
 * @param array $post   Posted form.
 * @return array
 */
function chkm_attach_room_choices( array $people, array $post ) {
	$picks = isset( $post['room_pick'] ) && is_array( $post['room_pick'] ) ? $post['room_pick'] : array();
	foreach ( $people as $key => $person ) {
		if ( isset( $picks[ $key ] ) && is_scalar( $picks[ $key ] ) && absint( $picks[ $key ] ) ) {
			$people[ $key ]['room_choice'] = absint( $picks[ $key ] );
		}
	}
	return $people;
}

// ---------------------------------------------------------------------------
// Moving a child to another room
// ---------------------------------------------------------------------------

add_action( 'admin_post_chkm_checkin_move_room', 'chkm_handle_move_room' );
add_action( 'admin_post_nopriv_chkm_checkin_move_room', 'chkm_handle_move_room' );
/** Form handler: staff move a checked-in child to another room from Who's here. */
function chkm_handle_move_room() {
	$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event().
	$event = chkm_checkin_posted_event( $post );
	if ( ! chkm_can_in_event( 'run_station', $event ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$args    = array( 'chkm_view' => 'roster' );
	$checkin = chkm_get_attendance( absint( $post['checkin_id'] ?? 0 ) );
	$open    = $checkin ? chkm_open_checkins_by_id( $event ) : array();
	if ( ! $checkin || ! isset( $open[ (int) $checkin->id ] ) || 'child' !== $checkin->member_type ) {
		chkm_checkin_fail( $event, __( 'That check-in was not found.', 'checkmate-checkin' ), array(), $args );
	}
	$limits = chkm_event_room_limits( $event );
	if ( $limits && ! in_array( (int) $checkin->room_id, $limits, true ) ) {
		chkm_checkin_fail( $event, __( 'This child is in a room you are not working in. Ask staff of that room or a coordinator.', 'checkmate-checkin' ), array(), $args );
	}
	$to   = null;
	$want = absint( $post['room_id'] ?? 0 );
	foreach ( chkm_event_rooms( $event ) as $room ) {
		if ( (int) $room->id === $want ) {
			$to = $room;
		}
	}
	if ( ! $to ) {
		chkm_checkin_fail( $event, __( 'Choose a room.', 'checkmate-checkin' ), array(), $args );
	}
	if ( (int) $to->id !== (int) $checkin->room_id ) {
		chkm_move_checkin_room( $event, $checkin, $to );
	}
	chkm_checkin_redirect( $event, $args );
}

/**
 * Put a checked-in child in another room. With door check on, the new
 * room's staff receive them at their door.
 *
 * @param object $event   Event row.
 * @param object $checkin Open check-in row.
 * @param object $room    Room row.
 * @return bool
 */
function chkm_move_checkin_room( $event, $checkin, $room ) {
	global $wpdb;
	$row = array( 'room_id' => (int) $room->id );
	if ( chkm_event_door_check( $event ) && '' !== (string) $checkin->door_status ) {
		$row += array(
			'door_status'      => 'waiting',
			'verified_at'      => null,
			'verified_by'      => null,
			'verified_by_name' => '',
			'verified_room_id' => null,
		);
	}
	$ok = false !== $wpdb->update( chkm_table( 'attendance' ), $row, array( 'id' => (int) $checkin->id ) );
	if ( $ok ) {
		chkm_log(
			'room_moved',
			(int) ( $event->workspace_id ?? 0 ),
			'attendance',
			(int) $checkin->id,
			array(
				'name' => (string) $checkin->member_name,
				'from' => (int) $checkin->room_id,
				'to'   => (int) $room->id,
			)
		);
	}
	return $ok;
}

/**
 * The "Move to another room" box on a child's row in Who's here.
 *
 * @param object   $event Event row.
 * @param object   $row   Open check-in row.
 * @param object[] $rooms The activity's rooms.
 */
function chkm_render_move_room( $event, $row, array $rooms ) {
	if ( count( $rooms ) < 2 || 'child' !== $row->member_type ) {
		return;
	}
	?>
	<details class="chkm-card-set chkm-move-room">
		<summary><?php esc_html_e( 'Move to another room', 'checkmate-checkin' ); ?></summary>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-inline">
			<?php chkm_checkin_form_fields( $event, 'chkm_checkin_move_room' ); ?>
			<input type="hidden" name="checkin_id" value="<?php echo esc_attr( (string) $row->id ); ?>">
			<label>
				<select name="room_id" aria-label="<?php esc_attr_e( 'Room', 'checkmate-checkin' ); ?>">
					<?php foreach ( $rooms as $room ) : ?>
						<?php $rules = chkm_room_rules_text( $room ); ?>
						<option value="<?php echo esc_attr( (string) $room->id ); ?>" <?php selected( (int) $row->room_id, (int) $room->id ); ?>><?php echo esc_html( $room->name . ( '' !== $rules ? ' (' . $rules . ')' : '' ) ); ?></option>
					<?php endforeach; ?>
				</select></label>
			<button type="submit" class="chkm-button chkm-button-secondary"><?php esc_html_e( 'Move', 'checkmate-checkin' ); ?></button>
		</form>
	</details>
	<?php
}

// ---------------------------------------------------------------------------
// Rosters
// ---------------------------------------------------------------------------

/**
 * Weeks without a visit before a child shows as "Not seen lately" in a
 * workspace.
 *
 * @param int $workspace_id Workspace id.
 * @return int
 */
function chkm_roster_weeks( $workspace_id ) {
	$all = get_option( CHKM_ROSTER_WEEKS_OPTION, array() );
	$n   = is_array( $all ) ? absint( $all[ absint( $workspace_id ) ] ?? 0 ) : 0;
	return $n ? min( 52, $n ) : CHKM_ROSTER_WEEKS_DEFAULT;
}

/**
 * Every child ever checked in to a room, with their visits and how they
 * stand against the room now.
 *
 * @param object   $workspace Workspace row.
 * @param object   $room      Room row.
 * @param object[] $rooms     All the workspace's rooms, in order.
 * @param string   $today     Y-m-d.
 * @return array[] Each key, name, member_id, household_id, phone (guests),
 *                 birthdate, grade, months, first, last, visits, guest,
 *                 flags (chkm_roster_flags()); newest visit first.
 */
function chkm_class_roster( $workspace, $room, array $rooms, $today ) {
	global $wpdb;
	$table = chkm_table( 'attendance' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
	$rows     = (array) $wpdb->get_results( $wpdb->prepare( "SELECT member_id, member_name, household_id, guest_phone, session_date, created_at, birthdate, grade FROM {$table} WHERE workspace_id = %d AND room_id = %d AND action = 'check_in' AND member_type = 'child' AND member_name <> %s ORDER BY id ASC", (int) $workspace->id, (int) $room->id, chkm_erased_name() ) );
	$rollover = chkm_grade_rollover();
	$year_now = chkm_school_year( $today, $rollover );
	$kids     = array();
	foreach ( $rows as $row ) {
		$key  = $row->member_id ? 'm' . (int) $row->member_id : 'g' . md5( mb_strtolower( trim( (string) $row->member_name ) ) . '|' . (string) $row->guest_phone );
		$date = (string) ( $row->session_date ? $row->session_date : substr( (string) $row->created_at, 0, 10 ) );
		if ( ! isset( $kids[ $key ] ) ) {
			$kids[ $key ] = array(
				'key'          => $key,
				'name'         => (string) $row->member_name,
				'member_id'    => (int) $row->member_id,
				'household_id' => (int) $row->household_id,
				'phone'        => (string) $row->guest_phone,
				'guest'        => ! $row->member_id,
				'birthdate'    => '',
				'grade'        => null,
				'first'        => $date,
				'last'         => $date,
				'dates'        => array(),
			);
		}
		$kid                   = &$kids[ $key ];
		$kid['name']           = (string) $row->member_name;
		$kid['last']           = max( $kid['last'], $date );
		$kid['first']          = min( $kid['first'], $date );
		$kid['dates'][ $date ] = true;
		if ( ! $row->member_id ) {
			// A guest's date of birth and grade as typed at their latest check-in; the grade moves up with the school years since.
			if ( null !== $row->birthdate && '' !== (string) $row->birthdate ) {
				$kid['birthdate'] = (string) $row->birthdate;
			}
			if ( null !== $row->grade ) {
				$kid['grade'] = chkm_grade_in_year( $row->grade, chkm_school_year( $date, $rollover ), $year_now );
			}
		}
		unset( $kid );
	}
	$ids     = array();
	$members = array();
	foreach ( $kids as $kid ) {
		if ( $kid['member_id'] ) {
			$ids[] = $kid['member_id'];
		}
	}
	if ( $ids ) {
		$members = chkm_get_members_by_ids( $ids );
	}
	$weeks = chkm_roster_weeks( (int) $workspace->id );
	// Where each child went last: a child now checked in to another room has moved on from this one.
	$latest = $ids ? chkm_usual_rooms( (int) $workspace->id, $ids ) : array();
	$names  = array();
	foreach ( $rooms as $r ) {
		$names[ (int) $r->id ] = $r;
	}
	foreach ( $kids as $key => $kid ) {
		$member = $kid['member_id'] ? ( $members[ $kid['member_id'] ] ?? null ) : null;
		if ( $member ) {
			$kids[ $key ]['name']      = chkm_person_name( $member->first_name, $member->last_name );
			$kids[ $key ]['birthdate'] = (string) $member->birthdate;
			$kids[ $key ]['grade']     = null === $member->grade ? null : (int) $member->grade;
			$kids[ $key ]['removed']   = empty( $member->active );
		}
		$kids[ $key ]['visits'] = count( $kid['dates'] );
		$kids[ $key ]['months'] = chkm_age_in_months( $kids[ $key ]['birthdate'], $today );
		$kids[ $key ]['flags']  = chkm_roster_flags(
			$room,
			$rooms,
			array(
				'birthdate' => $kids[ $key ]['birthdate'],
				'grade'     => $kids[ $key ]['grade'],
			),
			$kid['last'],
			$today,
			$weeks
		);
		$now                    = $kid['member_id'] ? (int) ( $latest[ $kid['member_id'] ] ?? 0 ) : 0;
		$kids[ $key ]['now_in'] = $now && $now !== (int) $room->id && isset( $names[ $now ] ) ? $names[ $now ] : null;
		unset( $kids[ $key ]['dates'] );
	}
	usort(
		$kids,
		function ( $a, $b ) {
			$by_last = strcmp( $b['last'], $a['last'] );
			return 0 !== $by_last ? $by_last : strcasecmp( $a['name'], $b['name'] );
		}
	);
	return $kids;
}

/**
 * A roster row's status key: moved (now goes to another room), aged_out,
 * too_young, away or active.
 *
 * @param array $kid Row from chkm_class_roster().
 * @return string
 */
function chkm_roster_status( array $kid ) {
	if ( ! empty( $kid['now_in'] ) ) {
		return 'moved';
	}
	if ( $kid['flags']['aged_out'] ) {
		return 'aged_out';
	}
	if ( $kid['flags']['too_young'] ) {
		return 'too_young';
	}
	return $kid['flags']['away'] ? 'away' : 'active';
}

/**
 * Status filters of a roster, with their labels.
 *
 * @return array<string, string>
 */
function chkm_roster_filters() {
	return array(
		'all'       => __( 'Everyone', 'checkmate-checkin' ),
		'active'    => __( 'Coming', 'checkmate-checkin' ),
		'away'      => __( 'Not seen lately', 'checkmate-checkin' ),
		'aged_out'  => __( 'Aged out', 'checkmate-checkin' ),
		'too_young' => __( 'Younger than the room', 'checkmate-checkin' ),
		'moved'     => __( 'Moved on', 'checkmate-checkin' ),
	);
}

/**
 * A child's age in words: "4 years", "18 months".
 *
 * @param int|null $months Age in months.
 * @return string
 */
function chkm_age_text( $months ) {
	if ( null === $months ) {
		return '';
	}
	if ( $months < 24 ) {
		/* translators: %d: age in months */
		return sprintf( _n( '%d month', '%d months', $months, 'checkmate-checkin' ), $months );
	}
	$years = intdiv( (int) $months, 12 );
	/* translators: %d: age in years */
	return sprintf( _n( '%d year', '%d years', $years, 'checkmate-checkin' ), $years );
}

/**
 * The rooms whose rosters a person may see in a workspace: all of them for
 * anyone who edits the workspace, sees its reports or runs check-in, except
 * that staff kept to some rooms see only those.
 *
 * @param object $workspace Workspace row.
 * @return object[]
 */
function chkm_roster_rooms_for_user( $workspace ) {
	$id = (int) $workspace->id;
	if ( ! chkm_workspace_has_module( $workspace, 'rooms' ) ) {
		return array();
	}
	$full = chkm_can( 'edit_workspace', $id ) || chkm_can( 'view_reports', $id );
	if ( ! $full && ! chkm_can( 'run_station', $id ) ) {
		return array();
	}
	$rooms = chkm_get_rooms( $id );
	if ( $full ) {
		return $rooms;
	}
	$limits = chkm_user_room_ids( $id );
	if ( ! $limits ) {
		return $rooms;
	}
	return array_values(
		array_filter(
			$rooms,
			function ( $room ) use ( $limits ) {
				return in_array( (int) $room->id, $limits, true );
			}
		)
	);
}

/**
 * Workspaces where the current person may see class rosters.
 *
 * @return object[]
 */
function chkm_roster_workspaces() {
	$out = array();
	foreach ( chkm_workspace_ids_where( array( 'edit_workspace', 'view_reports', 'run_station' ) ) as $id ) {
		$ws = chkm_get_workspace( $id );
		if ( $ws && 'active' === $ws->status && chkm_roster_rooms_for_user( $ws ) ) {
			$out[] = $ws;
		}
	}
	return $out;
}

add_action( 'admin_post_chkm_roster', 'chkm_handle_roster' );
/** Form handler: export a roster as CSV, or set the "Not seen lately" weeks. */
function chkm_handle_roster() {
	$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked next.
	$ws   = chkm_get_workspace( absint( $post['workspace'] ?? 0 ) );
	if ( ! $ws || ! wp_verify_nonce( (string) ( $post['_wpnonce'] ?? '' ), 'chkm_roster_' . (int) $ws->id ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$back = isset( $post['back'] ) && is_scalar( $post['back'] ) ? wp_validate_redirect( (string) $post['back'], chkm_app_url() ) : chkm_app_url();
	if ( 'weeks' === ( $post['op'] ?? '' ) ) {
		if ( ! chkm_can( 'edit_workspace', (int) $ws->id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
		}
		$all                  = get_option( CHKM_ROSTER_WEEKS_OPTION, array() );
		$all                  = is_array( $all ) ? $all : array();
		$all[ (int) $ws->id ] = max( 1, min( 52, absint( $post['weeks'] ?? CHKM_ROSTER_WEEKS_DEFAULT ) ) );
		update_option( CHKM_ROSTER_WEEKS_OPTION, $all, false );
		chkm_log( 'roster_weeks_set', (int) $ws->id, 'workspace', (int) $ws->id, array( 'weeks' => $all[ (int) $ws->id ] ) );
		wp_safe_redirect( add_query_arg( 'saved', '1', $back ) );
		exit;
	}
	$room = null;
	$want = absint( $post['room'] ?? 0 );
	foreach ( chkm_roster_rooms_for_user( $ws ) as $r ) {
		if ( (int) $r->id === $want ) {
			$room = $r;
		}
	}
	if ( ! $room ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$kids    = chkm_class_roster( $ws, $room, chkm_get_rooms( (int) $ws->id ), chkm_site_today() );
	$filters = chkm_roster_filters();
	$grades  = chkm_grades();
	chkm_log(
		'report_exported',
		(int) $ws->id,
		'workspace',
		(int) $ws->id,
		array(
			'kind'   => 'roster',
			'covers' => (string) $room->name,
			'rows'   => count( $kids ),
		)
	);
	$file = sanitize_file_name( strtolower( $room->name ) . '-roster-' . chkm_site_today() . '.csv' );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $file . '"' );
	$lines = chkm_csv_line( array( __( 'Name', 'checkmate-checkin' ), __( 'Age', 'checkmate-checkin' ), __( 'Date of birth', 'checkmate-checkin' ), __( 'School grade', 'checkmate-checkin' ), __( 'First visit', 'checkmate-checkin' ), __( 'Last visit', 'checkmate-checkin' ), __( 'Visits', 'checkmate-checkin' ), __( 'Status', 'checkmate-checkin' ), __( 'Now in, or fits', 'checkmate-checkin' ), __( 'Guest', 'checkmate-checkin' ) ) );
	foreach ( $kids as $kid ) {
		$lines .= chkm_csv_line(
			array(
				$kid['name'],
				chkm_age_text( $kid['months'] ),
				$kid['birthdate'],
				null === $kid['grade'] ? '' : ( $grades[ $kid['grade'] ] ?? '' ),
				$kid['first'],
				$kid['last'],
				$kid['visits'],
				$filters[ chkm_roster_status( $kid ) ] ?? '',
				$kid['now_in'] ? $kid['now_in']->name : ( $kid['flags']['fits'] ? $kid['flags']['fits']->name : '' ),
				$kid['guest'] ? __( 'Yes', 'checkmate-checkin' ) : '',
			)
		);
	}
	echo "\xEF\xBB\xBF" . $lines; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, not HTML; cells are quoted by chkm_csv_line().
	exit;
}

/**
 * Class rosters of a workspace: the rooms with how many children are coming,
 * not seen lately and aged out, and one room's list.
 *
 * @param object $ws   Workspace row.
 * @param string $base URL of this screen; room and show are added to it.
 */
function chkm_render_class_rosters( $ws, $base ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display filters only.
	$room_id = isset( $_GET['room'] ) ? absint( $_GET['room'] ) : 0;
	$show    = isset( $_GET['show'] ) ? sanitize_key( wp_unslash( $_GET['show'] ) ) : 'all';
	$saved   = ! empty( $_GET['saved'] );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$rooms   = chkm_roster_rooms_for_user( $ws );
	$all     = chkm_get_rooms( (int) $ws->id );
	$today   = chkm_site_today();
	$filters = chkm_roster_filters();
	$show    = isset( $filters[ $show ] ) ? $show : 'all';
	$weeks   = chkm_roster_weeks( (int) $ws->id );
	$grades  = chkm_grades();
	if ( ! $rooms ) {
		echo '<p class="chkm-note">' . esc_html__( 'This workspace has no rooms or groups yet. Add them under Rooms; each one then keeps a roster of the children checked in to it.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	$room = null;
	foreach ( $rooms as $r ) {
		if ( (int) $r->id === $room_id ) {
			$room = $r;
		}
	}
	echo '<div class="chkm-classes">';
	if ( $saved ) {
		echo '<p class="chkm-ok" role="status">' . esc_html__( 'Saved.', 'checkmate-checkin' ) . '</p>';
	}
	if ( ! $room ) {
		?>
		<p class="chkm-note"><?php echo esc_html( sprintf( /* translators: %d: weeks */ _n( 'Every child who has been checked in to each room or group. "Not seen lately" means no visit in %d week; "Aged out" means their age or grade is now past the room\'s; "Moved on" means they now go to another room.', 'Every child who has been checked in to each room or group. "Not seen lately" means no visit in %d weeks; "Aged out" means their age or grade is now past the room\'s; "Moved on" means they now go to another room.', $weeks, 'checkmate-checkin' ), $weeks ) ); ?></p>
		<ul class="chkm-class-rooms">
			<?php foreach ( $rooms as $r ) : ?>
				<?php
				$counts = array_fill_keys( array_keys( $filters ), 0 );
				foreach ( chkm_class_roster( $ws, $r, $all, $today ) as $kid ) {
					++$counts['all'];
					++$counts[ chkm_roster_status( $kid ) ];
				}
				$rules = chkm_room_rules_text( $r );
				?>
				<li>
					<a class="chkm-class-room" href="<?php echo esc_url( add_query_arg( 'room', (int) $r->id, $base ) ); ?>">
						<strong><?php echo esc_html( $r->name ); ?></strong>
						<?php if ( '' !== $rules ) : ?>
							<span class="chkm-muted"><?php echo esc_html( $rules ); ?></span>
						<?php endif; ?>
						<span class="chkm-class-counts">
							<span class="chkm-tag chkm-class-active">
								<?php
								/* translators: %d: number of children */
								echo esc_html( sprintf( __( '%d coming', 'checkmate-checkin' ), $counts['active'] ) );
								?>
							</span>
							<?php if ( $counts['away'] ) : ?>
								<span class="chkm-tag chkm-class-away">
									<?php
									/* translators: %d: number of children */
									echo esc_html( sprintf( __( '%d not seen lately', 'checkmate-checkin' ), $counts['away'] ) );
									?>
								</span>
							<?php endif; ?>
							<?php if ( $counts['moved'] ) : ?>
								<span class="chkm-tag">
									<?php
									/* translators: %d: number of children */
									echo esc_html( sprintf( __( '%d moved on', 'checkmate-checkin' ), $counts['moved'] ) );
									?>
								</span>
							<?php endif; ?>
							<?php if ( $counts['aged_out'] ) : ?>
								<span class="chkm-tag chkm-class-aged">
									<?php
									/* translators: %d: number of children */
									echo esc_html( sprintf( __( '%d aged out', 'checkmate-checkin' ), $counts['aged_out'] ) );
									?>
								</span>
							<?php endif; ?>
						</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( chkm_can( 'edit_workspace', (int) $ws->id ) ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-inline chkm-class-weeks">
				<input type="hidden" name="action" value="chkm_roster">
				<input type="hidden" name="op" value="weeks">
				<input type="hidden" name="workspace" value="<?php echo esc_attr( (string) $ws->id ); ?>">
				<input type="hidden" name="back" value="<?php echo esc_url( $base ); ?>">
				<?php wp_nonce_field( 'chkm_roster_' . (int) $ws->id ); ?>
				<label><span><?php esc_html_e( '"Not seen lately" after', 'checkmate-checkin' ); ?></span>
					<input type="number" name="weeks" min="1" max="52" class="small-text" value="<?php echo esc_attr( (string) $weeks ); ?>"> <?php esc_html_e( 'weeks', 'checkmate-checkin' ); ?></label>
				<button type="submit" class="chkm-button chkm-button-secondary button"><?php esc_html_e( 'Save', 'checkmate-checkin' ); ?></button>
			</form>
		<?php endif; ?>
		<?php
		echo '</div>';
		return;
	}
	$kids  = chkm_class_roster( $ws, $room, $all, $today );
	$count = array_fill_keys( array_keys( $filters ), 0 );
	foreach ( $kids as $kid ) {
		++$count['all'];
		++$count[ chkm_roster_status( $kid ) ];
	}
	$rules = chkm_room_rules_text( $room );
	$here  = add_query_arg( 'room', (int) $room->id, $base );
	?>
	<p><a href="<?php echo esc_url( $base ); ?>">&larr; <?php esc_html_e( 'All rooms', 'checkmate-checkin' ); ?></a></p>
	<h2><?php echo esc_html( $room->name ); ?>
		<?php if ( '' !== $rules ) : ?>
			<span class="chkm-muted"><?php echo esc_html( $rules ); ?></span>
		<?php endif; ?>
	</h2>
	<nav class="chkm-chips chkm-class-filter" aria-label="<?php esc_attr_e( 'Show', 'checkmate-checkin' ); ?>">
		<?php foreach ( $filters as $key => $label ) : ?>
			<?php
			if ( 'all' !== $key && ! $count[ $key ] ) {
				continue;
			}
			?>
			<a class="chkm-chip<?php echo $key === $show ? ' is-on' : ''; ?>" href="<?php echo esc_url( 'all' === $key ? $here : add_query_arg( 'show', $key, $here ) ); ?>" <?php echo $key === $show ? 'aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?> (<?php echo (int) $count[ $key ]; ?>)</a>
		<?php endforeach; ?>
	</nav>
	<?php if ( ! $kids ) : ?>
		<p class="chkm-note"><?php esc_html_e( 'No child has been checked in to this room yet. Children are added here as they check in.', 'checkmate-checkin' ); ?></p>
	<?php else : ?>
		<ul class="chkm-class-list">
			<?php foreach ( $kids as $kid ) : ?>
				<?php
				$status = chkm_roster_status( $kid );
				if ( 'all' !== $show && $status !== $show ) {
					continue;
				}
				$facts = array_filter(
					array(
						chkm_age_text( $kid['months'] ),
						null === $kid['grade'] ? '' : ( $grades[ $kid['grade'] ] ?? '' ),
					)
				);
				?>
				<li class="chkm-class-kid chkm-class-<?php echo esc_attr( $status ); ?>">
					<span class="chkm-class-name">
						<strong><?php echo esc_html( $kid['name'] ); ?></strong>
						<?php if ( $kid['guest'] ) : ?>
							<span class="chkm-tag"><?php esc_html_e( 'Guest', 'checkmate-checkin' ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $kid['removed'] ) ) : ?>
							<span class="chkm-tag"><?php esc_html_e( 'Removed from household', 'checkmate-checkin' ); ?></span>
						<?php endif; ?>
						<?php if ( 'moved' === $status ) : ?>
							<span class="chkm-tag">
								<?php
								/* translators: %s: room name */
								echo esc_html( sprintf( __( 'Now in %s', 'checkmate-checkin' ), $kid['now_in']->name ) );
								?>
							</span>
						<?php elseif ( 'aged_out' === $status ) : ?>
							<span class="chkm-tag chkm-class-aged"><?php esc_html_e( 'Aged out', 'checkmate-checkin' ); ?></span>
						<?php elseif ( 'too_young' === $status ) : ?>
							<span class="chkm-tag chkm-class-aged"><?php esc_html_e( 'Younger than the room', 'checkmate-checkin' ); ?></span>
						<?php endif; ?>
						<?php if ( $kid['flags']['away'] && 'moved' !== $status ) : ?>
							<span class="chkm-tag chkm-class-away"><?php esc_html_e( 'Not seen lately', 'checkmate-checkin' ); ?></span>
						<?php endif; ?>
					</span>
					<span class="chkm-class-facts chkm-muted">
						<?php echo esc_html( $facts ? implode( ' · ', $facts ) : __( 'Age not known', 'checkmate-checkin' ) ); ?>
						·
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: date, 2: number of visits */
								_n( 'Last here %1$s, %2$d visit', 'Last here %1$s, %2$d visits', $kid['visits'], 'checkmate-checkin' ),
								wp_date( get_option( 'date_format' ), strtotime( $kid['last'] . ' 12:00:00 UTC' ) ),
								$kid['visits']
							)
						);
						?>
					</span>
					<?php if ( $kid['flags']['fits'] && 'moved' !== $status ) : ?>
						<span class="chkm-class-fits">
							<?php
							/* translators: %s: room name */
							echo esc_html( sprintf( __( 'Fits %s now', 'checkmate-checkin' ), $kid['flags']['fits']->name ) );
							?>
						</span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-class-export">
			<input type="hidden" name="action" value="chkm_roster">
			<input type="hidden" name="op" value="csv">
			<input type="hidden" name="workspace" value="<?php echo esc_attr( (string) $ws->id ); ?>">
			<input type="hidden" name="room" value="<?php echo esc_attr( (string) $room->id ); ?>">
			<?php wp_nonce_field( 'chkm_roster_' . (int) $ws->id ); ?>
			<button type="submit" class="chkm-button chkm-button-secondary button"><?php esc_html_e( 'Download as spreadsheet (CSV)', 'checkmate-checkin' ); ?></button>
		</form>
	<?php endif; ?>
	<?php
	echo '</div>';
}

/** App screen ?s=classes: a workspace's class rosters. */
function chkm_render_app_classes() {
	$spaces = chkm_roster_workspaces();
	echo '<h1>' . esc_html__( 'Class rosters', 'checkmate-checkin' ) . '</h1>';
	if ( ! $spaces ) {
		echo '<p class="chkm-note">' . esc_html__( 'You have no workspace with rooms or groups to show.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing what to view.
	$want = isset( $_GET['ws'] ) ? absint( $_GET['ws'] ) : 0;
	$ws   = $spaces[0];
	foreach ( $spaces as $space ) {
		if ( (int) $space->id === $want ) {
			$ws = $space;
		}
	}
	if ( count( $spaces ) > 1 ) {
		echo '<nav class="chkm-chips chkm-class-filter" aria-label="' . esc_attr__( 'Workspace', 'checkmate-checkin' ) . '">';
		foreach ( $spaces as $space ) {
			printf(
				'<a class="chkm-chip%1$s" href="%2$s">%3$s</a>',
				(int) $space->id === (int) $ws->id ? ' is-on' : '',
				esc_url(
					chkm_app_url(
						array(
							's'  => 'classes',
							'ws' => (int) $space->id,
						)
					)
				),
				esc_html( $space->name )
			);
		}
		echo '</nav>';
	}
	chkm_render_class_rosters(
		$ws,
		chkm_app_url(
			array(
				's'  => 'classes',
				'ws' => (int) $ws->id,
			)
		)
	);
}
