<?php
/**
 * Kids' ministry depth: rooms or groups with age or grade rules, a child's
 * alerts and grade, people not allowed to pick children up, and labels.
 *
 * Rooms belong to a workspace with the Rooms module on. At check-in each
 * child is placed in the first room (in the workspace's order) whose rules
 * fit and that has space this session. A child who fits no room, or whose
 * rooms are full, is still checked in, without a room, and staff see that.
 *
 * Alerts (allergies, medical) are short and safety-critical: they show at
 * stations and print on the child's label. Notes are private to people who
 * may see medical notes and never print.
 *
 * The functions down to chkm_pick_room() hold no WordPress state, so they
 * can be unit tested.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * School grades: -2 and -1 are the two preschool years, 0 kindergarten.
 *
 * @return array<int, string>
 */
function chkm_grades() {
	$out = array(
		-2 => __( 'Preschool (3)', 'checkmate-checkin' ),
		-1 => __( 'Pre-K', 'checkmate-checkin' ),
		0  => __( 'Kindergarten', 'checkmate-checkin' ),
	);
	for ( $g = 1; $g <= 12; $g++ ) {
		/* translators: %d: school grade */
		$out[ $g ] = sprintf( __( 'Grade %d', 'checkmate-checkin' ), $g );
	}
	return $out;
}

/**
 * A grade as typed or chosen, or null.
 *
 * @param mixed $value Raw value.
 * @return int|null
 */
function chkm_sanitize_grade( $value ) {
	if ( null === $value || '' === trim( (string) $value ) || ! is_numeric( $value ) ) {
		return null;
	}
	$grade = (int) $value;
	return array_key_exists( $grade, chkm_grades() ) ? $grade : null;
}

/**
 * A date of birth as posted, as one Y-m-d string. Accepts the month, day and
 * year lists of chkm_birthdate_field() ([m, d, y]) or a Y-m-d string.
 *
 * @param mixed $value Posted value.
 * @return string '' when nothing was chosen, 'incomplete' when only some of
 *                month, day and year were, otherwise Y-m-d (not yet checked).
 */
function chkm_birthdate_from_input( $value ) {
	if ( ! is_array( $value ) ) {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}
	$parts = array();
	foreach ( array( 'y', 'm', 'd' ) as $key ) {
		$parts[ $key ] = isset( $value[ $key ] ) && is_scalar( $value[ $key ] ) ? preg_replace( '/\D/', '', (string) $value[ $key ] ) : '';
	}
	$chosen = array_filter( $parts, 'strlen' );
	if ( ! $chosen ) {
		return '';
	}
	if ( count( $chosen ) < 3 ) {
		return 'incomplete';
	}
	return sprintf( '%04d-%02d-%02d', (int) $parts['y'], (int) $parts['m'], (int) $parts['d'] );
}

/**
 * Whether a date of birth was entered but can't be used: only some of month,
 * day and year chosen, a day the month doesn't have, or a date in the future.
 *
 * @param mixed  $value Posted value.
 * @param string $today Y-m-d.
 * @return bool
 */
function chkm_birthdate_problem( $value, $today ) {
	return '' !== chkm_birthdate_from_input( $value ) && null === chkm_sanitize_birthdate( $value, $today );
}

/**
 * Echo a date of birth as three lists: month, day and year (newest year
 * first). Easier on phones than a calendar, which opens on today and makes
 * going back years slow. Posted as {$name}[m], [d] and [y].
 *
 * @param string       $name  Field name.
 * @param string|array $value Y-m-d, or the posted parts.
 * @param bool         $show_label Show "Date of birth" above the lists (else only for screen readers).
 */
function chkm_birthdate_field( $name, $value, $show_label = true ) {
	global $wp_locale;
	if ( is_array( $value ) ) {
		$parts = array(
			'y' => (int) ( $value['y'] ?? 0 ),
			'm' => (int) ( $value['m'] ?? 0 ),
			'd' => (int) ( $value['d'] ?? 0 ),
		);
	} elseif ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $value, $m ) ) {
		$parts = array(
			'y' => (int) $m[1],
			'm' => (int) $m[2],
			'd' => (int) $m[3],
		);
	} else {
		$parts = array(
			'y' => 0,
			'm' => 0,
			'd' => 0,
		);
	}
	$this_year = (int) substr( chkm_site_today(), 0, 4 );
	$oldest    = max( 1900, $this_year - 110 );
	if ( $parts['y'] && $parts['y'] < $oldest && $parts['y'] >= 1900 ) {
		$oldest = $parts['y'];
	}
	$lists = array();
	ob_start();
	?>
	<select name="<?php echo esc_attr( $name . '[m]' ); ?>" class="chkm-dob-m" aria-label="<?php esc_attr_e( 'Month', 'checkmate-checkin' ); ?>">
		<option value=""><?php esc_html_e( 'Month', 'checkmate-checkin' ); ?></option>
		<?php for ( $i = 1; $i <= 12; $i++ ) : ?>
			<option value="<?php echo (int) $i; ?>" <?php selected( $parts['m'], $i ); ?>><?php echo esc_html( $wp_locale ? $wp_locale->get_month( $i ) : (string) $i ); ?></option>
		<?php endfor; ?>
	</select>
	<?php
	$lists['m'] = ob_get_clean();
	ob_start();
	?>
	<select name="<?php echo esc_attr( $name . '[d]' ); ?>" class="chkm-dob-d" aria-label="<?php esc_attr_e( 'Day', 'checkmate-checkin' ); ?>">
		<option value=""><?php esc_html_e( 'Day', 'checkmate-checkin' ); ?></option>
		<?php for ( $i = 1; $i <= 31; $i++ ) : ?>
			<option value="<?php echo (int) $i; ?>" <?php selected( $parts['d'], $i ); ?>><?php echo (int) $i; ?></option>
		<?php endfor; ?>
	</select>
	<?php
	$lists['d'] = ob_get_clean();
	ob_start();
	?>
	<select name="<?php echo esc_attr( $name . '[y]' ); ?>" class="chkm-dob-y" aria-label="<?php esc_attr_e( 'Year', 'checkmate-checkin' ); ?>">
		<option value=""><?php esc_html_e( 'Year', 'checkmate-checkin' ); ?></option>
		<?php for ( $i = $this_year; $i >= $oldest; $i-- ) : ?>
			<option value="<?php echo (int) $i; ?>" <?php selected( $parts['y'], $i ); ?>><?php echo (int) $i; ?></option>
		<?php endfor; ?>
	</select>
	<?php
	$lists['y'] = ob_get_clean();
	/* translators: Order of the month (m), day (d) and year (y) lists for a date of birth, separated by spaces. English: "m d y"; Spanish: "d m y". */
	$order = preg_split( '/\s+/', trim( _x( 'm d y', 'date of birth order', 'checkmate-checkin' ) ) );
	if ( count( array_intersect( $order, array( 'm', 'd', 'y' ) ) ) !== 3 ) {
		$order = array( 'm', 'd', 'y' );
	}
	echo '<div class="chkm-dob-field" role="group" aria-label="' . esc_attr__( 'Date of birth', 'checkmate-checkin' ) . '">';
	if ( $show_label ) {
		echo '<span class="chkm-dob-label" aria-hidden="true">' . esc_html__( 'Date of birth', 'checkmate-checkin' ) . '</span>';
	}
	echo '<span class="chkm-dob chkm-dob-' . esc_attr( implode( '', $order ) ) . '">';
	foreach ( $order as $key ) {
		echo $lists[ $key ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
	echo '</span></div>';
}

/**
 * A birth date as typed (Y-m-d), or null. Dates in the future are refused.
 *
 * @param mixed  $value Raw value.
 * @param string $today Today, Y-m-d.
 * @return string|null
 */
function chkm_sanitize_birthdate( $value, $today ) {
	$value = chkm_birthdate_from_input( $value );
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		return null;
	}
	return $value <= $today && $value >= '1900-01-01' ? $value : null;
}

/**
 * A stand-in date of birth for a child whose age in years is all we know:
 * halfway through that year of age, so "3" fits a room for ages 2 to 3 and
 * one for 3 to 5.
 *
 * @param mixed  $years Age in whole years (0 for under one).
 * @param string $today Y-m-d.
 * @return string|null Y-m-d, or null if not an age from 0 to 18.
 */
function chkm_birthdate_for_age( $years, $today ) {
	$years = trim( (string) $years );
	if ( ! preg_match( '/^\d{1,2}$/', $years ) || (int) $years > 18 || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $today ) ) {
		return null;
	}
	$date = new \DateTimeImmutable( $today . ' 12:00:00', new \DateTimeZone( 'UTC' ) );
	return $date->modify( '-' . ( (int) $years * 12 + 6 ) . ' months' )->format( 'Y-m-d' );
}

/**
 * What a guest must tell us about a child so their room can be found: their
 * age when some room has an age rule, their grade when some room has a
 * grade rule.
 *
 * @param object[] $rooms Rooms.
 * @return array{age: bool, grade: bool}
 */
function chkm_rooms_ask( array $rooms ) {
	$ask = array(
		'age'   => false,
		'grade' => false,
	);
	foreach ( $rooms as $room ) {
		$ask['age']   = $ask['age'] || null !== $room->min_age_months || null !== $room->max_age_months;
		$ask['grade'] = $ask['grade'] || null !== $room->min_grade || null !== $room->max_grade;
	}
	return $ask;
}

/**
 * Age in whole months on a day.
 *
 * @param string $birthdate Y-m-d.
 * @param string $today     Y-m-d.
 * @return int|null
 */
function chkm_age_in_months( $birthdate, $today ) {
	if ( empty( $birthdate ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $birthdate ) ) {
		return null;
	}
	list( $by, $bm, $bd ) = array_map( 'intval', explode( '-', $birthdate ) );
	list( $ty, $tm, $td ) = array_map( 'intval', explode( '-', $today ) );
	$months               = ( $ty - $by ) * 12 + ( $tm - $bm ) - ( $td < $bd ? 1 : 0 );
	return $months >= 0 ? $months : null;
}

/**
 * Clean a room form into column values.
 *
 * @param array $data name, capacity, min_age and max_age (years, may be
 *                    decimals such as 1.5), min_grade, max_grade, sort_order.
 * @return array|false False without a name.
 */
function chkm_sanitize_room( array $data ) {
	$name = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) ( $data['name'] ?? '' ) ) ) );
	if ( '' === $name ) {
		return false;
	}
	$years = function ( $v ) {
		$v = str_replace( ',', '.', trim( (string) $v ) );
		return '' !== $v && is_numeric( $v ) && (float) $v >= 0 ? (int) round( (float) $v * 12 ) : null;
	};
	$cap   = absint( $data['capacity'] ?? 0 );
	$ratio = min( 999, absint( $data['ratio'] ?? 0 ) );
	$least = min( 20, absint( $data['min_staff'] ?? 0 ) );
	$row   = array(
		'name'           => mb_substr( $name, 0, 100 ),
		'capacity'       => $cap > 0 ? $cap : null,
		'min_age_months' => $years( $data['min_age'] ?? '' ),
		'max_age_months' => $years( $data['max_age'] ?? '' ),
		'min_grade'      => chkm_sanitize_grade( $data['min_grade'] ?? null ),
		'max_grade'      => chkm_sanitize_grade( $data['max_grade'] ?? null ),
		'ratio'          => $ratio > 0 ? $ratio : null,
		'min_staff'      => $least > 0 ? $least : null,
		'sort_order'     => (int) ( $data['sort_order'] ?? 0 ),
	);
	foreach ( array( array( 'min_age_months', 'max_age_months' ), array( 'min_grade', 'max_grade' ) ) as $pair ) {
		if ( null !== $row[ $pair[0] ] && null !== $row[ $pair[1] ] && $row[ $pair[1] ] < $row[ $pair[0] ] ) {
			$row[ $pair[1] ] = $row[ $pair[0] ];
		}
	}
	return $row;
}

/**
 * Whether a child fits a room's rules. A room with no rules fits everyone.
 * An age rule needs a birth date and a grade rule needs a grade; a room
 * with both takes a child who meets either one.
 *
 * Ages: min_age is "at least this old", max_age "younger than the next
 * year after it", so a 2 to 3 room takes children until their 4th birthday.
 *
 * @param object $room  Room row.
 * @param array  $child birthdate (Y-m-d or ''), grade (int or null).
 * @param string $today Y-m-d.
 * @return bool
 */
function chkm_room_fits( $room, array $child, $today ) {
	$has_age   = null !== $room->min_age_months || null !== $room->max_age_months;
	$has_grade = null !== $room->min_grade || null !== $room->max_grade;
	if ( ! $has_age && ! $has_grade ) {
		return true;
	}
	$age_ok = false;
	$months = chkm_age_in_months( $child['birthdate'] ?? '', $today );
	if ( $has_age && null !== $months ) {
		$age_ok = ( null === $room->min_age_months || $months >= (int) $room->min_age_months )
			&& ( null === $room->max_age_months || $months < (int) $room->max_age_months + 12 );
	}
	$grade_ok = false;
	$grade    = $child['grade'] ?? null;
	if ( $has_grade && null !== $grade && '' !== $grade ) {
		$grade_ok = ( null === $room->min_grade || (int) $grade >= (int) $room->min_grade )
			&& ( null === $room->max_grade || (int) $grade <= (int) $room->max_grade );
	}
	return $age_ok || $grade_ok;
}

/**
 * The room for a child: the first room that fits and has space.
 *
 * @param object[]        $rooms  Rooms in order.
 * @param array           $child  birthdate, grade.
 * @param array<int, int> $counts Children in each room now, by room id.
 * @param string          $today  Y-m-d.
 * @return array{room: object|null, full: bool} full: some room fit, but all were full.
 */
function chkm_pick_room( array $rooms, array $child, array $counts, $today ) {
	$full = false;
	foreach ( $rooms as $room ) {
		if ( ! chkm_room_fits( $room, $child, $today ) ) {
			continue;
		}
		if ( ! empty( $room->capacity ) && ( $counts[ (int) $room->id ] ?? 0 ) >= (int) $room->capacity ) {
			$full = true;
			continue;
		}
		return array(
			'room' => $room,
			'full' => false,
		);
	}
	return array(
		'room' => null,
		'full' => $full,
	);
}

/**
 * A room's rules in words, e.g. "Ages 2–3, Kindergarten–Grade 2".
 *
 * @param object $room Room row.
 * @return string
 */
function chkm_room_rules_text( $room ) {
	$parts  = array();
	$grades = chkm_grades();
	$age    = function ( $m ) {
		return 0 === $m % 12 ? (string) ( $m / 12 ) : rtrim( rtrim( number_format( $m / 12, 1 ), '0' ), '.' );
	};
	if ( null !== $room->min_age_months || null !== $room->max_age_months ) {
		$from    = null !== $room->min_age_months ? $age( (int) $room->min_age_months ) : '0';
		$parts[] = null !== $room->max_age_months
			? sprintf( /* translators: 1: youngest age, 2: oldest age */ __( 'Ages %1$s–%2$s', 'checkmate-checkin' ), $from, $age( (int) $room->max_age_months ) )
			: sprintf( /* translators: %s: youngest age */ __( 'Ages %s and up', 'checkmate-checkin' ), $from );
	}
	if ( null !== $room->min_grade || null !== $room->max_grade ) {
		$lo      = null !== $room->min_grade ? $grades[ (int) $room->min_grade ] : $grades[-2];
		$hi      = null !== $room->max_grade ? $grades[ (int) $room->max_grade ] : $grades[12];
		$parts[] = $lo === $hi ? $lo : $lo . '–' . $hi;
	}
	return $parts ? implode( ', ', $parts ) : __( 'Anyone', 'checkmate-checkin' );
}

/**
 * Whether a typed pickup name matches someone not allowed to pick up: same
 * words, ignoring case, spacing and punctuation.
 *
 * @param string   $typed   Name typed at check-out.
 * @param string[] $blocked Names not allowed.
 * @return string The matching blocked name, or ''.
 */
function chkm_blocked_name_match( $typed, array $blocked ) {
	$norm = function ( $s ) {
		return trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( (string) $s ) ) ) );
	};
	$t    = $norm( $typed );
	if ( '' === $t ) {
		return '';
	}
	foreach ( $blocked as $name ) {
		$n = $norm( $name );
		if ( '' !== $n && ( $n === $t || false !== strpos( ' ' . $t . ' ', ' ' . $n . ' ' ) ) ) {
			return (string) $name;
		}
	}
	return '';
}

// ---------------------------------------------------------------------------
// Database: rooms
// ---------------------------------------------------------------------------

/**
 * A workspace's rooms, in order.
 *
 * @param int $workspace_id Workspace id.
 * @return object[]
 */
function chkm_get_rooms( $workspace_id ) {
	global $wpdb;
	$table = chkm_table( 'rooms' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE workspace_id = %d ORDER BY sort_order ASC, id ASC", absint( $workspace_id ) ) );
}

/**
 * Add or change a room.
 *
 * @param int   $workspace_id Workspace id.
 * @param array $data         Output of chkm_sanitize_room().
 * @param int   $id           Room id to change, or 0 to add.
 * @return int|false Room id.
 */
function chkm_save_room( $workspace_id, array $data, $id = 0 ) {
	global $wpdb;
	if ( $id ) {
		$ok = false !== $wpdb->update(
			chkm_table( 'rooms' ),
			$data,
			array(
				'id'           => absint( $id ),
				'workspace_id' => absint( $workspace_id ),
			)
		);
		return $ok ? (int) $id : false;
	}
	$ok = $wpdb->insert(
		chkm_table( 'rooms' ),
		$data + array(
			'workspace_id' => absint( $workspace_id ),
			'created_at'   => current_time( 'mysql', true ),
		)
	);
	return $ok ? (int) $wpdb->insert_id : false;
}

/**
 * Save the whole Rooms table in one go: change the rooms that changed,
 * remove the ones marked for removal, and add the new rows that have a name.
 * A new row left blank is skipped; an existing room whose name was cleared
 * keeps its old values.
 *
 * @param int   $workspace_id Workspace id.
 * @param array $rows         Posted rows (unslashed), keyed by room id, or by "new…" for new rows.
 * @return string Notice key: rooms_saved, or rooms_no_name when a row needs a name.
 */
function chkm_save_rooms_table( $workspace_id, array $rows ) {
	$workspace_id = absint( $workspace_id );
	$existing     = array();
	foreach ( chkm_get_rooms( $workspace_id ) as $room ) {
		$existing[ (int) $room->id ] = $room;
	}
	$notice = 'rooms_saved';
	foreach ( $rows as $key => $data ) {
		if ( ! is_array( $data ) ) {
			continue;
		}
		$is_new = 0 === strpos( (string) $key, 'new' );
		$id     = $is_new ? 0 : absint( $key );
		if ( ! $is_new && ! isset( $existing[ $id ] ) ) {
			continue; // Not a room of this workspace (or already gone).
		}
		if ( ! $is_new && ! empty( $data['remove'] ) ) {
			chkm_delete_room( $workspace_id, $id );
			chkm_log( 'room_deleted', $workspace_id, 'room', $id );
			continue;
		}
		$room = chkm_sanitize_room( $data );
		if ( ! $room ) {
			$filled = array_filter(
				array_intersect_key( $data, array_flip( array( 'name', 'capacity', 'min_age', 'max_age', 'min_grade', 'max_grade', 'ratio', 'min_staff' ) ) ),
				function ( $v ) {
					return '' !== trim( (string) $v );
				}
			);
			if ( ! $is_new || $filled ) {
				$notice = 'rooms_no_name';
			}
			continue;
		}
		if ( ! $is_new ) {
			$old  = $existing[ $id ];
			$same = true;
			foreach ( $room as $field => $value ) {
				if ( ( null === $value ? null : (string) $value ) !== ( null === $old->$field ? null : (string) $old->$field ) ) {
					$same = false;
					break;
				}
			}
			if ( $same ) {
				continue;
			}
		}
		$saved = chkm_save_room( $workspace_id, $room, $id );
		if ( $saved ) {
			chkm_log( 'room_saved', $workspace_id, 'room', (int) $saved, array( 'name' => $room['name'] ) );
		}
	}
	return $notice;
}

/**
 * Remove a room. Past check-ins keep its id, and show no room.
 *
 * @param int $workspace_id Workspace id.
 * @param int $id           Room id.
 * @return bool
 */
function chkm_delete_room( $workspace_id, $id ) {
	global $wpdb;
	return (bool) $wpdb->delete(
		chkm_table( 'rooms' ),
		array(
			'id'           => absint( $id ),
			'workspace_id' => absint( $workspace_id ),
		)
	);
}

/**
 * Whether an activity places children in rooms: its workspace has the
 * Rooms module on and at least one room.
 *
 * @param object $event Event row.
 * @return object[] The rooms, or [] when it does not.
 */
function chkm_event_rooms( $event ) {
	$ws = chkm_event_workspace( $event );
	if ( ! $ws || ! chkm_workspace_has_module( $ws, 'rooms' ) ) {
		return array();
	}
	return chkm_get_rooms( (int) $ws->id );
}

/**
 * Children here now in each room.
 *
 * @param object[] $open Open check-ins.
 * @return array<int, int>
 */
function chkm_room_counts( array $open ) {
	$out = array();
	foreach ( $open as $row ) {
		if ( ! empty( $row->room_id ) ) {
			$out[ (int) $row->room_id ] = ( $out[ (int) $row->room_id ] ?? 0 ) + 1;
		}
	}
	return $out;
}

/**
 * Place the children of a check-in batch in rooms. Changes $people in place
 * (room_id) and returns the names of children who got no room.
 *
 * Each child goes to the room chosen for them (room_choice) when it is one of
 * the activity's rooms with space, whether or not their age fits: the
 * suggestion never forces a room. Otherwise they go to the suggested room
 * (chkm_suggest_room()): the one they went to last time if they still fit it,
 * else the first that fits.
 *
 * @param object   $event  Event row.
 * @param array    $people People to check in (with member_id, member_type, optional room_choice).
 * @param object[] $open   Open check-ins now.
 * @return string[] Names placed in no room.
 */
function chkm_assign_rooms( $event, array &$people, array $open ) {
	$rooms = chkm_event_rooms( $event );
	if ( ! $rooms ) {
		return array();
	}
	$counts  = chkm_room_counts( $open );
	$today   = chkm_event_session_date( $event );
	$ids     = array_filter( array_map( 'absint', array_column( $people, 'member_id' ) ) );
	$members = chkm_get_members_by_ids( $ids );
	$usual   = chkm_usual_rooms( (int) ( $event->workspace_id ?? 0 ), $ids );
	$by_id   = array();
	foreach ( $rooms as $room ) {
		$by_id[ (int) $room->id ] = $room;
	}
	$none = array();
	foreach ( $people as $i => $person ) {
		if ( 'child' !== ( $person['member_type'] ?? '' ) ) {
			continue;
		}
		$mid    = ! empty( $person['member_id'] ) ? (int) $person['member_id'] : 0;
		$member = $mid ? ( $members[ $mid ] ?? null ) : null;
		$child  = array(
			'birthdate' => $member ? (string) $member->birthdate : (string) ( $person['birthdate'] ?? '' ),
			'grade'     => $member ? $member->grade : ( $person['grade'] ?? null ),
		);
		$chosen = $by_id[ (int) ( $person['room_choice'] ?? 0 ) ] ?? null;
		$room   = $chosen && ! chkm_room_is_full( $chosen, $counts ) ? $chosen : null;
		if ( ! $room ) {
			$pick = chkm_suggest_room( $rooms, $child, $counts, $today, $usual[ $mid ] ?? 0 );
			$room = $pick['room'];
		}
		if ( $room ) {
			$people[ $i ]['room_id']   = (int) $room->id;
			$people[ $i ]['room_name'] = $room->name;
			$counts[ (int) $room->id ] = ( $counts[ (int) $room->id ] ?? 0 ) + 1;
		} else {
			$none[] = chkm_person_name( $person['first_name'], $person['last_name'] ?? '' );
		}
	}
	return $none;
}

/**
 * Names not allowed to pick up a household's children: its own list and
 * those of the households it shares children with (includes/second-homes.php).
 *
 * @param int $household_id Household id.
 * @return string[]
 */
function chkm_blocked_pickup_names( $household_id ) {
	return wp_list_pluck( chkm_blocked_pickup_rows( $household_id ), 'name' );
}

/**
 * The "Not allowed to pick up" rows that apply to a household's children:
 * its own and those of the households it shares children with.
 *
 * @param int $household_id Household id.
 * @return object[] authorized_adults rows.
 */
function chkm_blocked_pickup_rows( $household_id ) {
	$out = array();
	$ids = $household_id ? array_merge( array( (int) $household_id ), function_exists( 'chkm_linked_household_ids' ) ? chkm_linked_household_ids( (int) $household_id ) : array() ) : array();
	foreach ( $ids as $hid ) {
		foreach ( chkm_get_authorized_adults( $hid ) as $row ) {
			if ( ! empty( $row->blocked ) ) {
				$out[] = $row;
			}
		}
	}
	return $out;
}

/**
 * One room.
 *
 * @param int $id Room id.
 * @return object|null
 */
function chkm_get_room( $id ) {
	global $wpdb;
	$table = chkm_table( 'rooms' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) );
}

/**
 * Attendance rows by id, in id order.
 *
 * @param int[] $ids Attendance ids.
 * @return object[]
 */
function chkm_get_attendance_rows( array $ids ) {
	global $wpdb;
	$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
	if ( ! $ids ) {
		return array();
	}
	$table = chkm_table( 'attendance' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY id ASC', $ids ) );
}
