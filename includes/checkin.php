<?php
/**
 * Check-in and check-out at an event, and the household records they use.
 *
 * Ways in, all from the page an event's QR code opens:
 * - Signed in: the person's own household, and any household that named them
 *   an authorized adult.
 * - A family code: the household's members.
 * - A registration's confirmation code: the people it signed up.
 * - A pickup code: the children checked in with it, for check-out only. A
 *   parent can share it with someone by name, who gets their own code
 *   (includes/pickup-shares.php).
 * - As a guest (when the event allows guests): typed names.
 * - Staff (coordinators): anyone checked in, from the "Who's here" list.
 *
 * Secure check-out: at an event with secure check-out, children checked in
 * together get one pickup code. A child checked in with a pickup code can only
 * be checked out with that code, by the household's owner or an authorized
 * adult signed in to their own account, or by staff. A family code or a
 * confirmation code alone never checks such a child out.
 *
 * The functions down to chkm_parse_people_rows() hold no WordPress state, so
 * they can be unit tested.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Most people checked in or out in one go. */
define( 'CHKM_MAX_PEOPLE_PER_CHECKIN', 12 );

/** Wrong codes from one network address (visitors not known here) in 10 minutes before they must wait. */
define( 'CHKM_CODE_FAILURE_LIMIT', 20 );

/** Wrong codes in 10 minutes before a signed-in person or known phone must wait. */
define( 'CHKM_CODE_FAILURE_OWN_LIMIT', 10 );

/** How long a code, once typed, keeps the household or registration open on that device. */
define( 'CHKM_CHECKIN_SESSION_SECONDS', 15 * MINUTE_IN_SECONDS );

/**
 * Whether an event takes check-ins and check-outs now.
 *
 * @param object   $event Event row.
 * @param int|null $now   Unix time; now when null.
 * @return bool
 */
function chkm_checkin_is_open( $event, $now = null ) {
	return 'open' === $event->status && ( ! isset( $event->checkin_enabled ) || ! empty( $event->checkin_enabled ) ) && chkm_event_meets_today( $event, $now );
}

/**
 * Why an event takes no check-ins now, and when it will, in words for the
 * check-in page. Start and end times never open or close check-in: the
 * status, the Check-in switch and (weekly) the weekday do.
 *
 * @param object   $event Event row.
 * @param int|null $now   Unix time; now when null.
 * @return string Empty when check-in is open.
 */
function chkm_checkin_closed_reason( $event, $now = null ) {
	if ( 'draft' === $event->status ) {
		return __( 'This activity is still a draft. Check-in opens when its status is set to Open.', 'checkmate-checkin' );
	}
	if ( 'open' !== $event->status ) {
		return __( 'This activity is closed, so check-in is not open.', 'checkmate-checkin' );
	}
	if ( isset( $event->checkin_enabled ) && empty( $event->checkin_enabled ) ) {
		return __( 'Check-in is turned off for this activity.', 'checkmate-checkin' );
	}
	if ( ! chkm_event_meets_today( $event, $now ) ) {
		$next = chkm_event_upcoming_dates( $event, 1, $now );
		if ( ! $next ) {
			return __( 'Check-in for this event is not open.', 'checkmate-checkin' );
		}
		$tz  = chkm_site_timezone();
		$day = new DateTime( $next[0] . ' 12:00:00', $tz );
		return sprintf(
			/* translators: 1: weekday, e.g. Sunday, 2: date of the next session */
			__( 'This activity meets on %1$s. Check-in is open all day then, next on %2$s.', 'checkmate-checkin' ),
			wp_date( 'l', $day->getTimestamp(), $tz ),
			wp_date( get_option( 'date_format', 'F j, Y' ), $day->getTimestamp(), $tz )
		);
	}
	return chkm_checkin_is_open( $event, $now ) ? '' : __( 'Check-in for this event is not open.', 'checkmate-checkin' );
}

/**
 * What kind of code a person typed. Pickup, household and confirmation codes
 * are all six characters and are told apart by lookup (pickup first); only an
 * older four-character pickup code is known by its length.
 *
 * @param mixed $code Typed code.
 * @return string pickup (an older short pickup code), account_code (pickup,
 *                household or confirmation), or '' if it can't be a code.
 */
function chkm_code_kind( $code ) {
	if ( '' !== chkm_normalize_code( $code, CHKM_PICKUP_CODE_OLD_LENGTH ) ) {
		return 'pickup';
	}
	if ( '' !== chkm_normalize_household_code( $code ) ) {
		return 'account_code';
	}
	return '';
}

/**
 * Whether someone may check a person out.
 *
 * @param string $stored_code    Pickup code saved with the check-in ('' if none was handed out).
 * @param string $typed_code     Pickup code the person typed ('' if none).
 * @param bool   $is_trusted     Signed in as the household's owner or an authorized adult, or staff.
 * @return string ok, need_code (a pickup code is required), or bad_code (the typed code is wrong).
 */
function chkm_checkout_decision( $stored_code, $typed_code, $is_trusted ) {
	if ( '' === (string) $stored_code || $is_trusted ) {
		return 'ok';
	}
	if ( '' === trim( (string) $typed_code ) ) {
		return 'need_code';
	}
	return chkm_pickup_code_matches( $typed_code, $stored_code ) ? 'ok' : 'bad_code';
}

/**
 * A pickup code not used by anyone still checked in at the event.
 *
 * @param string[] $in_use Codes of open check-ins at the event.
 * @return string
 */
function chkm_unused_pickup_code( array $in_use ) {
	$in_use = array_flip( $in_use );
	for ( $try = 0; $try < 100; $try++ ) {
		$code = chkm_generate_pickup_code();
		if ( ! isset( $in_use[ $code ] ) ) {
			return $code;
		}
	}
	return $code; // 923,521 codes: only reached with a huge event; a repeat still needs the right child.
}

/**
 * Whether a check-in batch gets a pickup code: the event has secure check-out
 * and at least one of the people is a child.
 *
 * @param object $event  Event row.
 * @param array  $people Each with member_type.
 * @return bool
 */
function chkm_batch_needs_pickup_code( $event, array $people ) {
	if ( empty( $event->secure_checkout ) ) {
		return false;
	}
	foreach ( $people as $person ) {
		if ( 'child' === ( $person['member_type'] ?? '' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * A person's full name.
 *
 * @param string $first First name.
 * @param string $last  Last name.
 * @return string
 */
function chkm_person_name( $first, $last ) {
	return trim( $first . ' ' . $last );
}

/**
 * Names typed into a form, one row per person.
 *
 * @param mixed $rows Submitted rows, each first_name and last_name, and for a
 *                    guest child optionally age (years), grade and card (number).
 * @return array{0: array<int, array{first_name: string, last_name: string}>, 1: string} People, and an error ('' if none).
 */
function chkm_parse_people_rows( $rows ) {
	$people = array();
	$error  = '';
	foreach ( is_array( $rows ) ? $rows : array() as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$first = mb_substr( trim( wp_strip_all_tags( (string) ( $row['first_name'] ?? '' ) ) ), 0, 100 );
		$last  = mb_substr( trim( wp_strip_all_tags( (string) ( $row['last_name'] ?? '' ) ) ), 0, 100 );
		if ( '' === $first && '' === $last ) {
			continue;
		}
		if ( '' === $first ) {
			$error = __( 'Enter a first name for each person.', 'checkmate-checkin' );
			continue;
		}
		$person = array(
			'first_name' => $first,
			'last_name'  => $last,
		);
		// A guest child's grade, card number and the class chosen for them.
		foreach ( array( 'grade', 'card', 'room' ) as $key ) {
			if ( isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) && '' !== trim( (string) $row[ $key ] ) ) {
				$person[ $key ] = trim( (string) $row[ $key ] );
			}
		}
		// Their date of birth: month, day and year lists.
		if ( isset( $row['birthdate'] ) && ( is_array( $row['birthdate'] ) || is_scalar( $row['birthdate'] ) ) ) {
			$person['birthdate'] = $row['birthdate'];
		}
		$people[] = $person;
	}
	if ( count( $people ) > CHKM_MAX_PEOPLE_PER_CHECKIN ) {
		/* translators: %d: number of people */
		$error = sprintf( __( 'Check in at most %d people at a time.', 'checkmate-checkin' ), CHKM_MAX_PEOPLE_PER_CHECKIN );
	}
	return array( $people, $error );
}

/**
 * The rows of the "Who's checking in today?" form shown the first time a
 * signed-in person checks in: names, and for children date of birth, grade
 * and alerts, which are kept in their household.
 *
 * @param mixed  $rows  Posted rows.
 * @param string $today Y-m-d, for dates of birth.
 * @return array{0: array, 1: string} People, and an error message or ''.
 */
function chkm_parse_family_rows( $rows, $today ) {
	$people = array();
	$error  = '';
	foreach ( is_array( $rows ) ? $rows : array() as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$first = mb_substr( trim( wp_strip_all_tags( (string) ( $row['first_name'] ?? '' ) ) ), 0, 100 );
		$last  = mb_substr( trim( wp_strip_all_tags( (string) ( $row['last_name'] ?? '' ) ) ), 0, 100 );
		if ( '' === $first && '' === $last ) {
			continue;
		}
		if ( '' === $first ) {
			$error = __( 'Enter a first name for each person.', 'checkmate-checkin' );
			continue;
		}
		if ( chkm_birthdate_problem( $row['birthdate'] ?? '', $today ) ) {
			/* translators: %s: first name */
			$error = sprintf( __( "Check %s's date of birth: choose the month, day and year.", 'checkmate-checkin' ), $first );
		}
		$people[] = array(
			'first_name' => $first,
			'last_name'  => $last,
			'birthdate'  => chkm_sanitize_birthdate( $row['birthdate'] ?? '', $today ),
			'grade'      => chkm_sanitize_grade( $row['grade'] ?? '' ),
			'alerts'     => mb_substr( trim( wp_strip_all_tags( (string) ( $row['alerts'] ?? '' ) ) ), 0, 255 ),
			'room'       => isset( $row['room'] ) && is_scalar( $row['room'] ) ? absint( $row['room'] ) : 0,
		);
	}
	if ( count( $people ) > CHKM_MAX_PEOPLE_PER_CHECKIN ) {
		/* translators: %d: number of people */
		$error = sprintf( __( 'Check in at most %d people at a time.', 'checkmate-checkin' ), CHKM_MAX_PEOPLE_PER_CHECKIN );
	}
	return array( $people, $error );
}

// ---------------------------------------------------------------------------
// Database: attendance
// ---------------------------------------------------------------------------

/**
 * Everyone checked in to an event and not yet checked out, oldest first.
 *
 * @param int $event_id Event id.
 * @return object[] Attendance rows (action check_in).
 */
function chkm_get_open_checkins( $event_id ) {
	global $wpdb;
	$table   = chkm_table( 'attendance' );
	$session = chkm_session_filter_sql( $event_id, 'a.' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $session from prepare().
	$sql = $wpdb->prepare( "SELECT a.* FROM {$table} a LEFT JOIN {$table} o ON o.checkin_id = a.id AND o.action = 'check_out' WHERE a.event_id = %d AND a.action = 'check_in' AND o.id IS NULL {$session} ORDER BY a.created_at ASC, a.id ASC", absint( $event_id ) );
	return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
}

/**
 * SQL that limits attendance to today's session of a weekly activity, so
 * last week's check-ins are not "here" today. Empty for one-off activities.
 *
 * @param int    $event_id Event id.
 * @param string $alias    Table alias with its dot, or ''.
 * @return string
 */
function chkm_session_filter_sql( $event_id, $alias = '' ) {
	global $wpdb;
	$event = chkm_get_event( $event_id );
	if ( ! $event || empty( $event->repeat_weekly ) ) {
		return '';
	}
	return $wpdb->prepare( "AND {$alias}session_date = %s", chkm_event_session_date( $event ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- alias is a fixed string.
}

/**
 * One attendance row.
 *
 * @param int $id Attendance id.
 * @return object|null
 */
function chkm_get_attendance( $id ) {
	global $wpdb;
	$table = chkm_table( 'attendance' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) );
}

/**
 * Open check-ins at an event keyed by member id, for members only.
 *
 * @param object[] $open Output of chkm_get_open_checkins().
 * @return array<int, object>
 */
function chkm_open_checkins_by_member( array $open ) {
	$out = array();
	foreach ( $open as $row ) {
		if ( ! empty( $row->member_id ) ) {
			$out[ (int) $row->member_id ] = $row;
		}
	}
	return $out;
}

/**
 * Open check-ins at an event keyed by registration person id.
 *
 * @param object[] $open Output of chkm_get_open_checkins().
 * @return array<int, object>
 */
function chkm_open_checkins_by_registration_person( array $open ) {
	$out = array();
	foreach ( $open as $row ) {
		if ( ! empty( $row->registration_person_id ) ) {
			$out[ (int) $row->registration_person_id ] = $row;
		}
	}
	return $out;
}

/**
 * Check people in to an event. People already checked in (the same member or
 * registration person) are skipped. At an event with secure check-out, the
 * batch's children share one new pickup code.
 *
 * @param object $event  Event row.
 * @param array  $people Each first_name, last_name, member_type and optional
 *                       member_id, household_id, registration_person_id, card_number.
 * @param array  $ctx    method, and optional user_id, household_id, signature, guest_phone,
 *                       card_check (false: record card numbers even if another family holds one, for offline check-ins),
 *                       parent_location (where the parent will be, kept on each child's check-in),
 *                       other_parent (a guest's other parent or guardian, kept on each child's check-in),
 *                       staff (staff are checking them in, so no door check is needed; default: whether
 *                       this person or station is an attendant at the event).
 * @return array{checked_in: string[], skipped: string[], pickup_code: string, ids: int[]} With card_taken
 *         (card numbers another family holds) when nothing was recorded for that reason.
 */
function chkm_check_in( $event, array $people, array $ctx ) {
	chkm_practice_note_event( $event );
	return chkm_with_event_lock(
		$event->id,
		function () use ( $event, $people, $ctx ) {
			$open      = chkm_get_open_checkins( $event->id );
			$by_member = chkm_open_checkins_by_member( $open );
			$by_rp     = chkm_open_checkins_by_registration_person( $open );
			$result    = array(
				'checked_in'  => array(),
				'skipped'     => array(),
				'pickup_code' => '',
				'ids'         => array(),
			);
			$new       = array();
			foreach ( $people as $person ) {
				$name = chkm_person_name( $person['first_name'], $person['last_name'] ?? '' );
				// Sample families check in only to practice, real families only to real activities.
				if ( ! chkm_practice_household_ok( ! empty( $person['household_id'] ) ? (int) $person['household_id'] : (int) ( $ctx['household_id'] ?? 0 ), $event ) ) {
					$result['skipped'][] = $name;
					continue;
				}
				if ( ( ! empty( $person['member_id'] ) && isset( $by_member[ (int) $person['member_id'] ] ) )
					|| ( ! empty( $person['registration_person_id'] ) && isset( $by_rp[ (int) $person['registration_person_id'] ] ) ) ) {
					$result['skipped'][] = $name;
					continue;
				}
				$new[] = $person + array( 'name' => $name );
			}
			// A card another family holds stops the whole check-in, before anyone is recorded.
			$cards = array();
			foreach ( $new as $person ) {
				if ( 'child' === ( $person['member_type'] ?? '' ) && '' !== (string) ( $person['card_number'] ?? '' ) ) {
					$cards[] = (string) $person['card_number'];
				}
			}
			if ( $cards && false !== ( $ctx['card_check'] ?? true ) ) {
				$household = ! empty( $new[0]['household_id'] ) ? $new[0]['household_id'] : ( $ctx['household_id'] ?? 0 );
				$taken     = chkm_card_conflicts( $open, $cards, chkm_card_family_key( $household, (string) ( $ctx['guest_phone'] ?? '' ), 'new' ) );
				if ( $taken ) {
					$result['card_taken'] = $taken;
					return $result;
				}
			}
			$result['no_room'] = chkm_assign_rooms( $event, $new, $open );
			$door_check        = chkm_event_door_check( $event );
			$staff             = array_key_exists( 'staff', $ctx ) ? (bool) $ctx['staff'] : chkm_is_attendant( $event );
			// A staff phone handed to a parent, or a kiosk, at a classroom door:
			// children of that room go straight in; others still wait for their door.
			$at_door = 0;
			if ( ! $staff && ! array_key_exists( 'staff', $ctx ) && $door_check ) {
				$room    = chkm_door_room( $event );
				$at_door = $room && ( ( function_exists( 'chkm_handover_at_door' ) && chkm_handover_at_door( $event ) ) || chkm_station_at_door( $event ) ) ? (int) $room->id : 0;
			}
			if ( $at_door ) {
				$staff = true;
			}
			$actor = $door_check && $staff ? chkm_door_actor() : null;
			if ( chkm_batch_needs_pickup_code( $event, $new ) ) {
				$in_use = array();
				foreach ( $open as $row ) {
					if ( '' !== (string) $row->pickup_code ) {
						$in_use[] = (string) $row->pickup_code;
					}
				}
				foreach ( chkm_get_active_pickup_shares( (int) $event->id, $open ) as $share ) {
					$in_use[] = (string) $share->code;
				}
				// A code given offline keeps working when it is still free.
				$given                 = chkm_normalize_pickup_code( $ctx['pickup_code'] ?? '' );
				$result['pickup_code'] = '' !== $given && ! in_array( $given, $in_use, true ) ? $given : chkm_unused_pickup_code( $in_use );
			}
			foreach ( $new as $person ) {
				$child = 'child' === ( $person['member_type'] ?? '' );
				$door  = chkm_door_new_status( $door_check, $child ? 'child' : 'adult', $staff && ( ! $at_door || empty( $person['room_id'] ) || (int) $person['room_id'] === $at_door ) );
				$id    = chkm_record_attendance(
					array(
						'event_id'               => $event->id,
						'workspace_id'           => $event->workspace_id ?? 0,
						'action'                 => 'check_in',
						'method'                 => $ctx['method'],
						'member_id'              => ! empty( $person['member_id'] ) ? $person['member_id'] : null,
						'registration_person_id' => ! empty( $person['registration_person_id'] ) ? $person['registration_person_id'] : null,
						'member_name'            => $person['name'],
						'member_type'            => $child ? 'child' : 'adult',
						'household_id'           => ! empty( $person['household_id'] ) ? $person['household_id'] : ( $ctx['household_id'] ?? null ),
						'user_id'                => ! empty( $ctx['user_id'] ) ? $ctx['user_id'] : null,
						'signature'              => $ctx['signature'] ?? '',
						'guest_phone'            => $ctx['guest_phone'] ?? '',
						'pickup_code'            => $child ? $result['pickup_code'] : '',
						'card_number'            => $child ? (string) ( $person['card_number'] ?? '' ) : '',
						'session_date'           => $ctx['session_date'] ?? chkm_event_session_date( $event ),
						'room_id'                => $person['room_id'] ?? null,
						'client_ref'             => $person['client_ref'] ?? null,
						'created_at'             => $ctx['created_at'] ?? null,
						'screening'              => $ctx['screening'] ?? '',
						'screening_note'         => $ctx['screening_note'] ?? '',
						'door_status'            => $door,
						'verified_at'            => 'verified' === $door ? ( $ctx['created_at'] ?? current_time( 'mysql', true ) ) : null,
						'verified_by'            => 'verified' === $door ? $actor['id'] : null,
						'verified_by_name'       => 'verified' === $door ? $actor['name'] : '',
						'verified_room_id'       => 'verified' === $door ? ( $person['room_id'] ?? null ) : null,
						'slip'                   => $child ? (string) ( $person['slip'] ?? '' ) : '',
						// A guest child's date of birth and grade, for their class's roster; a household's are kept with the household.
						'birthdate'              => $child && empty( $person['member_id'] ) ? (string) ( $person['birthdate'] ?? '' ) : null,
						'grade'                  => $child && empty( $person['member_id'] ) ? ( $person['grade'] ?? null ) : null,
						'parent_location'        => $child ? (string) ( $ctx['parent_location'] ?? '' ) : '',
						'other_parent'           => $child ? (string) ( $ctx['other_parent'] ?? '' ) : '',
					)
				);
				if ( $id ) {
					$result['ids'][]        = $id;
					$result['checked_in'][] = $person['name'];
				}
			}
			return $result;
		}
	);
}

/**
 * Check people out. Each check-in must still be open at this event; the
 * caller has already decided the person may check each one out.
 *
 * @param object   $event    Event row.
 * @param object[] $checkins Open check-in rows.
 * @param array    $ctx      method, and optional user_id, signature (who picked up).
 * @return string[] Names checked out.
 */
function chkm_check_out( $event, array $checkins, array $ctx ) {
	chkm_practice_note_event( $event );
	return chkm_with_event_lock(
		$event->id,
		function () use ( $event, $checkins, $ctx ) {
			$open  = array();
			$names = array();
			foreach ( chkm_get_open_checkins( $event->id ) as $row ) {
				$open[ (int) $row->id ] = true;
			}
			foreach ( $checkins as $checkin ) {
				if ( ! isset( $open[ (int) $checkin->id ] ) || (int) $checkin->event_id !== (int) $event->id ) {
					continue;
				}
				$ok = chkm_record_attendance(
					array(
						'event_id'               => $event->id,
						'workspace_id'           => $event->workspace_id ?? 0,
						'action'                 => 'check_out',
						'method'                 => $ctx['method'],
						'member_id'              => $checkin->member_id,
						'registration_person_id' => $checkin->registration_person_id,
						'member_name'            => $checkin->member_name,
						'member_type'            => $checkin->member_type,
						'household_id'           => $checkin->household_id,
						'user_id'                => ! empty( $ctx['user_id'] ) ? $ctx['user_id'] : null,
						'signature'              => $ctx['signature'] ?? '',
						'checkin_id'             => $checkin->id,
						'session_date'           => $checkin->session_date ?? chkm_event_session_date( $event ),
						'room_id'                => $checkin->room_id ?? null,
						'client_ref'             => $ctx['client_ref'] ?? null,
						'created_at'             => $ctx['created_at'] ?? null,
					)
				);
				if ( $ok ) {
					$names[] = $checkin->member_name;
					unset( $open[ (int) $checkin->id ] );
				}
			}
			return $names;
		}
	);
}

/**
 * Numbers for an event: people here now, and check-ins and check-outs so far.
 *
 * @param int $event_id Event id.
 * @return array{here: int, check_in: int, check_out: int}
 */
function chkm_event_attendance_counts( $event_id ) {
	global $wpdb;
	$table = chkm_table( 'attendance' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$session = chkm_session_filter_sql( $event_id );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $session from prepare().
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT action, COUNT(*) AS n FROM {$table} WHERE event_id = %d {$session} GROUP BY action", absint( $event_id ) ) );
	$out  = array(
		'check_in'  => 0,
		'check_out' => 0,
	);
	foreach ( $rows as $row ) {
		if ( isset( $out[ $row->action ] ) ) {
			$out[ $row->action ] = (int) $row->n;
		}
	}
	$out['here'] = max( 0, $out['check_in'] - $out['check_out'] );
	return $out;
}

// ---------------------------------------------------------------------------
// Database: households, members and authorized adults
// ---------------------------------------------------------------------------

/**
 * One household.
 *
 * @param int $id Household id.
 * @return object|null
 */
function chkm_get_household( $id ) {
	global $wpdb;
	$table = chkm_table( 'households' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) );
}

/**
 * Update a household's name and contact details.
 *
 * @param int   $id   Household id.
 * @param array $data household_name, email, phone, contact_method.
 * @return bool
 */
function chkm_update_household( $id, array $data ) {
	global $wpdb;
	$row = array( 'updated_at' => current_time( 'mysql', true ) );
	if ( isset( $data['household_name'] ) ) {
		$row['household_name'] = mb_substr( sanitize_text_field( $data['household_name'] ), 0, 191 );
	}
	if ( isset( $data['email'] ) ) {
		$row['email'] = sanitize_email( $data['email'] );
	}
	if ( isset( $data['phone'] ) ) {
		$row['phone'] = chkm_normalize_phone( $data['phone'] );
	}
	if ( isset( $data['contact_method'] ) && in_array( $data['contact_method'], chkm_contact_methods(), true ) ) {
		$row['contact_method'] = $data['contact_method'];
	}
	return false !== $wpdb->update( chkm_table( 'households' ), $row, array( 'id' => absint( $id ) ) );
}

/**
 * Give a household a new family code. The old code stops working at once.
 *
 * @param int $id Household id.
 * @return string|false The new code.
 */
function chkm_regenerate_household_code( $id ) {
	global $wpdb;
	for ( $try = 0; $try < 10; $try++ ) {
		$code = chkm_generate_household_code();
		$ok   = $wpdb->update(
			chkm_table( 'households' ),
			array(
				'household_code'  => $code,
				'code_changed_at' => current_time( 'mysql', true ),
				'updated_at'      => current_time( 'mysql', true ),
			),
			array( 'id' => absint( $id ) )
		);
		if ( $ok ) {
			return $code;
		}
	}
	return false;
}

/**
 * One member.
 *
 * @param int $id Member id.
 * @return object|null
 */
function chkm_get_member( $id ) {
	global $wpdb;
	$table = chkm_table( 'members' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) );
}

/**
 * Members with their notes, by id, for the staff list.
 *
 * @param int[] $ids Member ids.
 * @return array<int, object>
 */
function chkm_get_members_by_ids( array $ids ) {
	global $wpdb;
	$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	if ( ! $ids ) {
		return array();
	}
	$table        = chkm_table( 'members' );
	$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table name from chkm_table(); one %d per id.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE id IN ({$placeholders})", ...$ids ) );
	$out  = array();
	foreach ( $rows as $row ) {
		$out[ (int) $row->id ] = $row;
	}
	return $out;
}

/**
 * Change a member's name, type and notes.
 *
 * @param int   $id   Member id.
 * @param array $data first_name, last_name, member_type, notes, alerts,
 *                    birthdate (Y-m-d or ''), grade (or '').
 * @return bool
 */
function chkm_update_household_member( $id, array $data ) {
	global $wpdb;
	$row = array( 'updated_at' => current_time( 'mysql', true ) );
	if ( isset( $data['first_name'] ) && '' !== trim( $data['first_name'] ) ) {
		$row['first_name'] = mb_substr( sanitize_text_field( $data['first_name'] ), 0, 100 );
	}
	if ( isset( $data['last_name'] ) ) {
		$row['last_name'] = mb_substr( sanitize_text_field( $data['last_name'] ), 0, 100 );
	}
	if ( isset( $data['member_type'] ) && in_array( $data['member_type'], chkm_member_types(), true ) ) {
		$row['member_type'] = $data['member_type'];
	}
	if ( isset( $data['notes'] ) ) {
		$row['notes'] = mb_substr( sanitize_textarea_field( $data['notes'] ), 0, 1000 );
	}
	if ( isset( $data['alerts'] ) ) {
		$row['alerts'] = mb_substr( sanitize_text_field( $data['alerts'] ), 0, 255 );
	}
	if ( array_key_exists( 'birthdate', $data ) ) {
		$row['birthdate'] = chkm_sanitize_birthdate( $data['birthdate'], chkm_site_today() );
	}
	if ( array_key_exists( 'grade', $data ) ) {
		$row['grade'] = chkm_sanitize_grade( $data['grade'] );
	}
	return false !== $wpdb->update( chkm_table( 'members' ), $row, array( 'id' => absint( $id ) ) );
}

/**
 * Take a member off a household's list. Their attendance stays.
 *
 * @param int $id Member id.
 * @return bool
 */
function chkm_remove_household_member( $id ) {
	global $wpdb;
	if ( function_exists( 'chkm_set_photo' ) ) {
		chkm_set_photo( 'member', $id, '' );
	}
	return false !== $wpdb->update(
		chkm_table( 'members' ),
		array(
			'active'     => 0,
			'updated_at' => current_time( 'mysql', true ),
		),
		array( 'id' => absint( $id ) )
	);
}

/**
 * A household's authorized adults, by name.
 *
 * @param int $household_id Household id.
 * @return object[]
 */
function chkm_get_authorized_adults( $household_id ) {
	global $wpdb;
	$table = chkm_table( 'authorized_adults' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE household_id = %d ORDER BY name ASC, id ASC", absint( $household_id ) ) );
}

/**
 * Authorize someone to pick up a household's children.
 *
 * @param int   $household_id Household id.
 * @param array $data         name, phone, relationship, optional user_id, and
 *                            blocked: someone who must NOT pick the children up,
 *                            with block_note (why).
 *                            email: for someone with no account yet, linked
 *                            when they make one (chkm_link_pending_pickups()).
 * @return int|false New id.
 */
function chkm_add_authorized_adult( $household_id, array $data ) {
	global $wpdb;
	$name = mb_substr( sanitize_text_field( $data['name'] ?? '' ), 0, 191 );
	if ( '' === $name ) {
		return false;
	}
	$ok = $wpdb->insert(
		chkm_table( 'authorized_adults' ),
		array(
			'household_id' => absint( $household_id ),
			'user_id'      => ! empty( $data['user_id'] ) ? absint( $data['user_id'] ) : null,
			'email'        => empty( $data['user_id'] ) && ! empty( $data['email'] ) && is_email( $data['email'] ) ? mb_substr( sanitize_email( $data['email'] ), 0, 191 ) : '',
			'name'         => $name,
			'phone'        => chkm_normalize_phone( $data['phone'] ?? '' ),
			'relationship' => mb_substr( sanitize_text_field( $data['relationship'] ?? '' ), 0, 100 ),
			'blocked'      => empty( $data['blocked'] ) ? 0 : 1,
			'block_note'   => empty( $data['blocked'] ) ? '' : mb_substr( sanitize_text_field( $data['block_note'] ?? '' ), 0, 255 ),
			'added_by'     => get_current_user_id() ? get_current_user_id() : null,
			'created_at'   => current_time( 'mysql', true ),
		)
	);
	return $ok ? (int) $wpdb->insert_id : false;
}

/**
 * Remove an authorized adult from a household.
 *
 * @param int $household_id Household id (so one household can't remove another's).
 * @param int $id           Authorized adult id.
 * @return bool
 */
function chkm_remove_authorized_adult( $household_id, $id ) {
	global $wpdb;
	$row = function_exists( 'chkm_photo_owner_row' ) ? chkm_photo_owner_row( 'adult', $id ) : null;
	if ( $row && absint( $household_id ) === (int) $row->household_id ) {
		chkm_set_photo( 'adult', $id, '' );
	}
	return (bool) $wpdb->delete(
		chkm_table( 'authorized_adults' ),
		array(
			'id'           => absint( $id ),
			'household_id' => absint( $household_id ),
		)
	);
}

/**
 * Households whose children a user may check in and out: the one they own
 * or keep as a co-parent, and those that named them (their account) an
 * authorized adult.
 *
 * @param int $user_id User id.
 * @return object[] Household rows, each with is_owner set (true for a
 *                  co-parent too: they keep it).
 */
function chkm_get_households_for_user( $user_id ) {
	global $wpdb;
	if ( ! $user_id ) {
		return array();
	}
	$households = chkm_table( 'households' );
	$adults     = chkm_table( 'authorized_adults' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
	$sql  = $wpdb->prepare( "SELECT h.*, IF(h.owner_user_id = %d OR h.id IN (SELECT household_id FROM {$adults} WHERE user_id = %d AND co_parent = 1 AND blocked = 0), 1, 0) AS is_owner FROM {$households} h WHERE h.owner_user_id = %d OR h.id IN (SELECT household_id FROM {$adults} WHERE user_id = %d AND blocked = 0) ORDER BY is_owner DESC, h.household_name ASC", absint( $user_id ), absint( $user_id ), absint( $user_id ), absint( $user_id ) );
	$rows = (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
	foreach ( $rows as $row ) {
		$row->is_owner = (bool) (int) $row->is_owner;
	}
	return $rows;
}

/**
 * Whether a user is a household's owner or one of its authorized adults.
 *
 * @param int $user_id      User id.
 * @param int $household_id Household id.
 * @return bool
 */
function chkm_user_can_pick_up( $user_id, $household_id ) {
	if ( ! $user_id || ! $household_id ) {
		return false;
	}
	foreach ( chkm_get_households_for_user( $user_id ) as $household ) {
		if ( (int) $household->id === (int) $household_id ) {
			return true;
		}
	}
	return false;
}

/**
 * The confirmed registration for an event with a confirmation code.
 *
 * @param int    $event_id Event id.
 * @param string $code     Typed confirmation code.
 * @return object|null
 */
function chkm_get_registration_by_code( $event_id, $code ) {
	global $wpdb;
	$code = chkm_normalize_code( $code, CHKM_CONFIRMATION_CODE_LENGTH );
	if ( '' === $code ) {
		return null;
	}
	$table = chkm_table( 'registrations' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$reg = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND confirmation_code = %s AND status = 'confirmed' ORDER BY id DESC LIMIT 1", absint( $event_id ), $code ) );
	return ( $reg && hash_equals( (string) $reg->confirmation_code, $code ) ) ? $reg : null;
}

// ---------------------------------------------------------------------------
// Limits
// ---------------------------------------------------------------------------

/**
 * Whether whoever is typing has had too many wrong codes lately. Only wrong
 * codes count. A station, a signed-in person or a phone that has used its
 * family's code here before counts on its own (CHKM_CODE_FAILURE_OWN_LIMIT),
 * so a stranger's guesses on the building's Wi-Fi don't lock out the
 * families who come every week; other visitors share their network's count
 * (CHKM_CODE_FAILURE_LIMIT), as before. See includes/limits.php. At an
 * activity, phones also stop when the whole activity has had too many wrong
 * codes (includes/pickup-pass.php).
 *
 * @param object|null $event The activity the code was typed for.
 * @return bool
 */
function chkm_code_failures_exceeded( $event = null ) {
	return chkm_rate_failures_exceeded( 'code', CHKM_CODE_FAILURE_OWN_LIMIT, CHKM_CODE_FAILURE_LIMIT ) || chkm_activity_codes_paused( $event );
}

/**
 * Count one wrong code from whoever is typing, and at the activity.
 *
 * @param object|null $event The activity the code was typed for.
 */
function chkm_count_code_failure( $event = null ) {
	chkm_rate_count_failure( 'code', 10 * MINUTE_IN_SECONDS );
	chkm_count_activity_code_failure( $event );
}

/**
 * Who checks people in at an activity.
 *
 * @return array<string, string> Mode => label.
 */
function chkm_checkin_modes() {
	return array(
		'both'      => __( 'Families on their phones, or an attendant', 'checkmate-checkin' ),
		'attendant' => __( 'An attendant: families show their pass', 'checkmate-checkin' ),
		'family'    => __( 'Families on their phones (no attendant)', 'checkmate-checkin' ),
	);
}

/**
 * An activity's check-in mode: both, attendant or family.
 *
 * @param object $event Event row.
 * @return string
 */
function chkm_event_checkin_mode( $event ) {
	$mode = (string) ( $event->checkin_mode ?? 'both' );
	return isset( chkm_checkin_modes()[ $mode ] ) ? $mode : 'both';
}

/**
 * Whether the person (or staff station) using this device checks others in
 * and out at an activity: staff who run check-in or check people out.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_is_attendant( $event ) {
	return chkm_can_in_event( 'run_station', $event ) || chkm_can_in_event( 'check_out', $event );
}

/**
 * Whether families may check in and out themselves on this device: always,
 * except at an activity where an attendant checks everyone in.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_self_checkin_allowed( $event ) {
	return 'attendant' !== chkm_event_checkin_mode( $event ) || chkm_is_attendant( $event );
}

/**
 * The adults a staff member hands children over to: the household's parents
 * (the account that keeps it, co-parents and adults in it), the people it
 * allows to pick up, and the people it says must not.
 *
 * @param int      $household_id Household id.
 * @param object[] $shares       Its pickup codes shared by name that work now:
 *                               those people may pick up too, for now.
 * @return array{parents: object[], pickup: object[], blocked: object[]} Each
 *         item has name, relationship, and is an authorized_adults row when
 *         it has an id (for its photo).
 */
function chkm_household_handover_adults( $household_id, array $shares = array() ) {
	$out       = array(
		'parents' => array(),
		'pickup'  => array(),
		'blocked' => array(),
	);
	$household = $household_id ? chkm_get_household( (int) $household_id ) : null;
	if ( ! $household ) {
		return $out;
	}
	$seen   = array();
	$add    = function ( $items, $row ) use ( &$out, &$seen ) {
		$key = strtolower( trim( (string) $row->name ) );
		if ( '' === $key || isset( $seen[ $key ] ) ) {
			return;
		}
		$seen[ $key ]    = true;
		$out[ $items ][] = $row;
	};
	$adults = chkm_get_authorized_adults( (int) $household->id );
	foreach ( $adults as $adult ) {
		if ( ! empty( $adult->blocked ) ) {
			$add( 'blocked', $adult );
		}
	}
	$owner = ! empty( $household->owner_user_id ) ? get_userdata( (int) $household->owner_user_id ) : false;
	if ( $owner ) {
		$add(
			'parents',
			(object) array(
				'id'           => 0,
				'user_id'      => (int) $owner->ID,
				'name'         => (string) $owner->display_name,
				'relationship' => '',
				'photo'        => '',
			)
		);
	}
	foreach ( $adults as $adult ) {
		if ( empty( $adult->blocked ) && ! empty( $adult->co_parent ) ) {
			if ( '' === trim( (string) $adult->name ) && ! empty( $adult->user_id ) ) {
				$user        = get_userdata( (int) $adult->user_id );
				$adult->name = $user ? (string) $user->display_name : '';
			}
			$add( 'parents', $adult );
		}
	}
	foreach ( chkm_get_household_members( (int) $household->id ) as $member ) {
		if ( 'child' !== $member->member_type ) {
			$add(
				'parents',
				(object) array(
					'id'           => 0,
					'name'         => chkm_person_name( $member->first_name, $member->last_name ),
					'relationship' => '',
					'photo'        => '',
				)
			);
		}
	}
	foreach ( $adults as $adult ) {
		if ( empty( $adult->blocked ) && empty( $adult->co_parent ) ) {
			$add( 'pickup', $adult );
		}
	}
	foreach ( $shares as $share ) {
		$add(
			'pickup',
			(object) array(
				'id'           => 0,
				'name'         => (string) $share->name,
				'relationship' => __( 'code shared today', 'checkmate-checkin' ),
				'photo'        => '',
			)
		);
	}
	return $out;
}
