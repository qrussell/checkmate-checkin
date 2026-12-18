<?php
/**
 * Reports: each workspace's dashboard (attendance by week, first-time guests,
 * busiest sessions against capacity), CSV exports of attendance and
 * registrations, and the overview of totals per workspace.
 *
 * Who sees what:
 * - A workspace's dashboard and exports need view_reports in that workspace
 *   (membership, never oversight). Phone and email columns also need
 *   see_contacts. Emergency access may look, never export. Every export is
 *   written to the workspace's Log.
 * - The overview (CheckMate → Reports) lists totals only, never names: for
 *   overseers the workspaces they oversee, for members the ones where they
 *   hold view_reports.
 *
 * The functions down to chkm_overview_csv_rows() hold no WordPress state, so
 * they can be unit tested.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Most check-in rows one report or export reads. */
const CHKM_REPORT_ROW_LIMIT = 50000;

/** Date ranges a report offers, in weeks; 'custom' takes typed dates. */
function chkm_report_presets() {
	return array(
		'4w'     => __( 'Last 4 weeks', 'checkmate-checkin' ),
		'12w'    => __( 'Last 12 weeks', 'checkmate-checkin' ),
		'26w'    => __( 'Last 6 months', 'checkmate-checkin' ),
		'52w'    => __( 'Last 12 months', 'checkmate-checkin' ),
		'custom' => __( 'Dates I choose', 'checkmate-checkin' ),
	);
}

/**
 * Whether a text is a real Y-m-d date.
 *
 * @param string $value Text.
 * @return bool
 */
function chkm_is_ymd( $value ) {
	$value = (string) $value;
	return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value ) && checkdate( (int) substr( $value, 5, 2 ), (int) substr( $value, 8, 2 ), (int) substr( $value, 0, 4 ) );
}

/**
 * A date moved by some days.
 *
 * @param string $ymd  Y-m-d.
 * @param int    $days Days to add (negative to go back).
 * @return string Y-m-d.
 */
function chkm_add_days( $ymd, $days ) {
	$dt = new \DateTimeImmutable( $ymd . ' 00:00:00', new \DateTimeZone( 'UTC' ) );
	return $dt->modify( sprintf( '%+d days', (int) $days ) )->format( 'Y-m-d' );
}

/**
 * The date range of a report from a request. The default is the last 12
 * weeks; typed dates are put in order, end no later than today, and span at
 * most two years.
 *
 * @param array  $input Raw values (unslashed): range, from, to.
 * @param string $today Site's today, Y-m-d.
 * @return array{range: string, from: string, to: string}
 */
function chkm_report_range( array $input, $today ) {
	$range = isset( $input['range'] ) && is_scalar( $input['range'] ) ? (string) $input['range'] : '12w';
	if ( ! isset( chkm_report_presets()[ $range ] ) ) {
		$range = '12w';
	}
	if ( 'custom' === $range ) {
		$from = isset( $input['from'] ) && is_scalar( $input['from'] ) ? trim( (string) $input['from'] ) : '';
		$to   = isset( $input['to'] ) && is_scalar( $input['to'] ) ? trim( (string) $input['to'] ) : '';
		if ( chkm_is_ymd( $from ) && chkm_is_ymd( $to ) ) {
			if ( $to < $from ) {
				list( $from, $to ) = array( $to, $from );
			}
			$to = min( $to, $today );
			if ( $from > $to ) {
				$from = $to;
			}
			$from = max( $from, chkm_add_days( $to, -730 ) );
			return array(
				'range' => 'custom',
				'from'  => $from,
				'to'    => $to,
			);
		}
		$range = '12w';
	}
	return array(
		'range' => $range,
		'from'  => chkm_add_days( $today, 1 - 7 * (int) $range ),
		'to'    => $today,
	);
}

/**
 * Who a check-in row was: the household member, or else the typed name, so a
 * guest who comes back under the same name counts as one person.
 *
 * @param object $row Attendance row.
 * @return string
 */
function chkm_person_key( $row ) {
	if ( ! empty( $row->member_id ) ) {
		return 'm' . (int) $row->member_id;
	}
	return 'n' . mb_strtolower( trim( (string) $row->member_name ) );
}

/**
 * The session date of a check-in row: its session_date, or (rows from before
 * weekly sessions) the site date it was made.
 *
 * @param object        $row Attendance row.
 * @param \DateTimeZone $tz  Site time zone.
 * @return string Y-m-d.
 */
function chkm_row_session_date( $row, \DateTimeZone $tz ) {
	if ( ! empty( $row->session_date ) && chkm_is_ymd( $row->session_date ) ) {
		return (string) $row->session_date;
	}
	$dt = \DateTime::createFromFormat( 'Y-m-d H:i:s', (string) $row->created_at, new \DateTimeZone( 'UTC' ) );
	if ( ! $dt ) {
		return substr( (string) $row->created_at, 0, 10 );
	}
	return $dt->setTimezone( $tz )->format( 'Y-m-d' );
}

/**
 * The first day of the week a date falls in.
 *
 * @param string $ymd        Y-m-d.
 * @param int    $week_start Day weeks start on: 0 Sunday … 6 Saturday.
 * @return string Y-m-d.
 */
function chkm_week_of( $ymd, $week_start ) {
	$dow = (int) ( new \DateTimeImmutable( $ymd . ' 00:00:00', new \DateTimeZone( 'UTC' ) ) )->format( 'w' );
	return chkm_add_days( $ymd, -( ( $dow - (int) $week_start + 7 ) % 7 ) );
}

/**
 * Every week a range touches, oldest first.
 *
 * @param string $from       Y-m-d.
 * @param string $to         Y-m-d.
 * @param int    $week_start Day weeks start on.
 * @return string[] First day of each week.
 */
function chkm_report_weeks( $from, $to, $week_start ) {
	$weeks = array();
	for ( $week = chkm_week_of( $from, $week_start ); $week <= $to; $week = chkm_add_days( $week, 7 ) ) {
		$weeks[] = $week;
	}
	return $weeks;
}

/**
 * A share of a capacity, as a whole percent.
 *
 * @param int      $count    Count.
 * @param int|null $capacity Capacity; none when empty.
 * @return int|null
 */
function chkm_capacity_share( $count, $capacity ) {
	$capacity = (int) $capacity;
	return $capacity > 0 ? (int) round( 100 * (int) $count / $capacity ) : null;
}

/**
 * Numbers for a dashboard from a range's check-in rows.
 *
 * @param object[]      $rows       Check-in rows (chkm_get_report_checkins()).
 * @param string[]      $first_keys Person keys whose first check-in in the workspace falls in the range.
 * @param string        $from       Range start, Y-m-d.
 * @param string        $to         Range end, Y-m-d.
 * @param int           $week_start Day weeks start on.
 * @param \DateTimeZone $tz         Site time zone.
 * @return array{check_ins: int, people: int, first_time: int, sessions: int, average: float, children: int, adults: int,
 *               weeks: array<string, array{check_ins: int, first_time: int}>,
 *               activities: array<int, array{check_ins: int, people: int, sessions: int, peak: int, peak_date: string, by_date: array<string, int>}>,
 *               rooms: array<int, array{check_ins: int, peak: int, peak_date: string}>,
 *               methods: array<string, int>,
 *               newcomers: array<string, array{name: string, date: string, event_id: int}>}
 */
function chkm_summarize_attendance( array $rows, array $first_keys, $from, $to, $week_start, \DateTimeZone $tz ) {
	$first   = array_fill_keys( $first_keys, true );
	$out     = array(
		'check_ins'  => 0,
		'people'     => 0,
		'first_time' => 0,
		'sessions'   => 0,
		'average'    => 0.0,
		'children'   => 0,
		'adults'     => 0,
		'weeks'      => array(),
		'activities' => array(),
		'rooms'      => array(),
		'methods'    => array(),
		'newcomers'  => array(),
	);
	$people  = array();
	$session = array();
	$by_room = array();
	$act_ppl = array();
	foreach ( chkm_report_weeks( $from, $to, $week_start ) as $week ) {
		$out['weeks'][ $week ] = array(
			'check_ins'  => 0,
			'first_time' => 0,
		);
	}
	usort(
		$rows,
		function ( $a, $b ) {
			$order = strcmp( (string) $a->created_at, (string) $b->created_at );
			return 0 !== $order ? $order : ( (int) $a->id <=> (int) $b->id );
		}
	);
	foreach ( $rows as $row ) {
		$date = chkm_row_session_date( $row, $tz );
		if ( $date < $from || $date > $to ) {
			continue;
		}
		$key   = chkm_person_key( $row );
		$event = (int) $row->event_id;
		$week  = chkm_week_of( $date, $week_start );
		++$out['check_ins'];
		if ( 'child' === $row->member_type ) {
			++$out['children'];
		} else {
			++$out['adults'];
		}
		$out['methods'][ $row->method ] = ( $out['methods'][ $row->method ] ?? 0 ) + 1;
		if ( isset( $out['weeks'][ $week ] ) ) {
			++$out['weeks'][ $week ]['check_ins'];
		}
		if ( ! isset( $people[ $key ] ) ) {
			$people[ $key ] = true;
			if ( isset( $first[ $key ] ) ) {
				++$out['first_time'];
				if ( isset( $out['weeks'][ $week ] ) ) {
					++$out['weeks'][ $week ]['first_time'];
				}
				$out['newcomers'][ $key ] = array(
					'name'     => (string) $row->member_name,
					'date'     => $date,
					'event_id' => $event,
				);
			}
		}
		$session[ $event ][ $date ] = ( $session[ $event ][ $date ] ?? 0 ) + 1;
		$act_ppl[ $event ][ $key ]  = true;
		if ( ! empty( $row->room_id ) ) {
			$room                      = (int) $row->room_id;
			$by_room[ $room ][ $date ] = ( $by_room[ $room ][ $date ] ?? 0 ) + 1;
		}
	}
	$out['people'] = count( $people );
	foreach ( $session as $event => $dates ) {
		$peak_date                   = (string) array_search( max( $dates ), $dates, true );
		$out['activities'][ $event ] = array(
			'check_ins' => array_sum( $dates ),
			'people'    => count( $act_ppl[ $event ] ),
			'sessions'  => count( $dates ),
			'peak'      => max( $dates ),
			'peak_date' => $peak_date,
			'by_date'   => $dates,
		);
		$out['sessions']            += count( $dates );
	}
	foreach ( $by_room as $room => $dates ) {
		$out['rooms'][ $room ] = array(
			'check_ins' => array_sum( $dates ),
			'peak'      => max( $dates ),
			'peak_date' => (string) array_search( max( $dates ), $dates, true ),
		);
	}
	$out['average'] = $out['sessions'] ? round( $out['check_ins'] / $out['sessions'], 1 ) : 0.0;
	return $out;
}

/** Labels of attendance methods, for reports. */
function chkm_attendance_method_labels() {
	return array(
		'account'        => __( 'Signed in', 'checkmate-checkin' ),
		'household_code' => __( 'Family code', 'checkmate-checkin' ),
		'registration'   => __( 'Confirmation code', 'checkmate-checkin' ),
		'pickup_code'    => __( 'Pickup code', 'checkmate-checkin' ),
		'guest'          => __( 'Guest form', 'checkmate-checkin' ),
		'staff'          => __( 'Staff', 'checkmate-checkin' ),
		'offline'        => __( 'Offline station', 'checkmate-checkin' ),
	);
}

/**
 * A UTC date and time from the database as local text.
 *
 * @param string|null   $utc    "Y-m-d H:i:s" in UTC.
 * @param \DateTimeZone $tz     Site time zone.
 * @param string        $format PHP date format.
 * @return string '' when empty.
 */
function chkm_format_utc( $utc, \DateTimeZone $tz, $format = 'Y-m-d H:i' ) {
	if ( empty( $utc ) ) {
		return '';
	}
	$dt = \DateTime::createFromFormat( 'Y-m-d H:i:s', (string) $utc, new \DateTimeZone( 'UTC' ) );
	if ( ! $dt ) {
		return '';
	}
	return $dt->setTimezone( $tz )->format( $format );
}

/**
 * Rows for an attendance CSV, header first: one row per check-in.
 *
 * @param object[]      $rows       Check-in rows (chkm_get_report_checkins()).
 * @param array         $opts       contacts (bool): add phone and email; events (id => title); rooms (id => name); first_keys (person keys new in the range).
 * @param \DateTimeZone $tz         Site time zone.
 * @return array<int, string[]>
 */
function chkm_attendance_csv_rows( array $rows, array $opts, \DateTimeZone $tz ) {
	$methods  = chkm_attendance_method_labels();
	$contacts = ! empty( $opts['contacts'] );
	$events   = (array) ( $opts['events'] ?? array() );
	$rooms    = (array) ( $opts['rooms'] ?? array() );
	$first    = array_fill_keys( (array) ( $opts['first_keys'] ?? array() ), true );
	$header   = array( __( 'Session', 'checkmate-checkin' ), __( 'Activity', 'checkmate-checkin' ), __( 'Name', 'checkmate-checkin' ), __( 'Type', 'checkmate-checkin' ), __( 'Room', 'checkmate-checkin' ), __( 'Checked in', 'checkmate-checkin' ), __( 'Checked in by', 'checkmate-checkin' ), __( 'Check-in method', 'checkmate-checkin' ), __( 'Checked out', 'checkmate-checkin' ), __( 'Picked up by', 'checkmate-checkin' ), __( 'Check-out method', 'checkmate-checkin' ), __( 'Household', 'checkmate-checkin' ), __( 'First time', 'checkmate-checkin' ), __( 'Card', 'checkmate-checkin' ) );
	if ( $contacts ) {
		array_push( $header, __( 'Phone', 'checkmate-checkin' ), __( 'Email', 'checkmate-checkin' ) );
	}
	$out  = array( $header );
	$seen = array();
	foreach ( $rows as $row ) {
		$key  = chkm_person_key( $row );
		$new  = isset( $first[ $key ] ) && ! isset( $seen[ $key ] );
		$line = array(
			chkm_row_session_date( $row, $tz ),
			(string) ( $events[ (int) $row->event_id ] ?? '' ),
			(string) $row->member_name,
			'child' === $row->member_type ? __( 'Child', 'checkmate-checkin' ) : __( 'Adult', 'checkmate-checkin' ),
			empty( $row->room_id ) ? '' : (string) ( $rooms[ (int) $row->room_id ] ?? '' ),
			chkm_format_utc( $row->created_at, $tz ),
			(string) $row->signature,
			(string) ( $methods[ $row->method ] ?? $row->method ),
			chkm_format_utc( $row->out_at ?? null, $tz ),
			(string) ( $row->out_signature ?? '' ),
			empty( $row->out_method ) ? '' : (string) ( $methods[ $row->out_method ] ?? $row->out_method ),
			(string) ( $row->household_name ?? '' ),
			$new ? __( 'Yes', 'checkmate-checkin' ) : '',
			(string) ( $row->card_number ?? '' ),
		);
		if ( $contacts ) {
			$line[] = '' !== (string) ( $row->guest_phone ?? '' ) ? (string) $row->guest_phone : (string) ( $row->phone ?? '' );
			$line[] = (string) ( $row->email ?? '' );
		}
		$seen[ $key ] = true;
		$out[]        = $line;
	}
	return $out;
}

/**
 * Rows for a registrations CSV, header first: one row per registered person,
 * so the file sorts and counts like a sign-up sheet. Answers to an activity's
 * questions follow, under the questions of every activity in the file.
 *
 * @param object[]      $regs   Registrations, each with people and event_title.
 * @param array         $fields Questions: key => label, across the activities.
 * @param bool          $contacts Add the email and phone columns.
 * @param \DateTimeZone $tz     Site time zone.
 * @return array<int, string[]>
 */
function chkm_registrations_csv_rows( array $regs, array $fields, $contacts, \DateTimeZone $tz ) {
	$header = array( __( 'Activity', 'checkmate-checkin' ), __( 'First name', 'checkmate-checkin' ), __( 'Last name', 'checkmate-checkin' ), __( 'Type', 'checkmate-checkin' ), __( 'Status', 'checkmate-checkin' ), __( 'Confirmation code', 'checkmate-checkin' ), __( 'Registered by', 'checkmate-checkin' ), __( 'Registered', 'checkmate-checkin' ) );
	if ( $contacts ) {
		array_push( $header, __( 'Email', 'checkmate-checkin' ), __( 'Phone', 'checkmate-checkin' ) );
	}
	foreach ( $fields as $label ) {
		$header[] = (string) $label;
	}
	/**
	 * Extra columns at the end of a registrations CSV (e.g. Paid). Each
	 * cell comes from the filter chkm_registration_csv_value.
	 *
	 * @param array $columns Key => heading.
	 */
	$extra = (array) apply_filters( 'chkm_registration_csv_columns', array() );
	foreach ( $extra as $label ) {
		$header[] = (string) $label;
	}
	$statuses = array(
		'confirmed'  => __( 'Confirmed', 'checkmate-checkin' ),
		'waitlisted' => __( 'Waitlist', 'checkmate-checkin' ),
		'cancelled'  => __( 'Cancelled', 'checkmate-checkin' ),
	);
	$out      = array( $header );
	foreach ( $regs as $reg ) {
		$answers = json_decode( (string) ( $reg->answers ?? '' ), true );
		foreach ( (array) ( $reg->people ?? array() ) as $person ) {
			$line = array(
				(string) ( $reg->event_title ?? '' ),
				(string) $person->first_name,
				(string) $person->last_name,
				'child' === $person->member_type ? __( 'Child', 'checkmate-checkin' ) : __( 'Adult', 'checkmate-checkin' ),
				(string) ( $statuses[ $reg->status ] ?? $reg->status ),
				(string) $reg->confirmation_code,
				(string) $reg->contact_name,
				chkm_format_utc( $reg->created_at, $tz ),
			);
			if ( $contacts ) {
				$line[] = (string) $reg->email;
				$line[] = (string) $reg->phone;
			}
			foreach ( array_keys( $fields ) as $key ) {
				$value  = is_array( $answers ) && isset( $answers[ $key ] ) ? $answers[ $key ] : '';
				$line[] = is_bool( $value ) ? ( $value ? __( 'Yes', 'checkmate-checkin' ) : '' ) : ( is_scalar( $value ) ? (string) $value : '' );
			}
			foreach ( array_keys( $extra ) as $key ) {
				/**
				 * One cell of an add-on's registrations CSV column.
				 *
				 * @param string        $value Default ''.
				 * @param string        $key   Column key.
				 * @param object        $reg   Registration row.
				 * @param \DateTimeZone $tz    Site time zone.
				 */
				$line[] = (string) apply_filters( 'chkm_registration_csv_value', '', $key, $reg, $tz );
			}
			$out[] = $line;
		}
	}
	return $out;
}

/**
 * Rows for the overview CSV, header first: totals per workspace, no names.
 *
 * @param array $lines Each: name, organization, type, status, activities, sessions, check_ins, people, first_time, registered.
 * @return array<int, string[]>
 */
function chkm_overview_csv_rows( array $lines ) {
	$out = array( array( __( 'Workspace', 'checkmate-checkin' ), __( 'Organization', 'checkmate-checkin' ), __( 'Type', 'checkmate-checkin' ), __( 'Status', 'checkmate-checkin' ), __( 'Activities', 'checkmate-checkin' ), __( 'Sessions', 'checkmate-checkin' ), __( 'Check-ins', 'checkmate-checkin' ), __( 'People', 'checkmate-checkin' ), __( 'First-time', 'checkmate-checkin' ), __( 'Registered', 'checkmate-checkin' ) ) );
	foreach ( $lines as $line ) {
		$out[] = array(
			(string) $line['name'],
			(string) $line['organization'],
			(string) $line['type'],
			(string) $line['status'],
			(string) (int) $line['activities'],
			(string) (int) $line['sessions'],
			(string) (int) $line['check_ins'],
			(string) (int) $line['people'],
			(string) (int) $line['first_time'],
			(string) (int) $line['registered'],
		);
	}
	return $out;
}

// ---------------------------------------------------------------------------
// Database
// ---------------------------------------------------------------------------

/**
 * SQL for a check-in row's session date, for range filters.
 *
 * @param string $alias Table alias with its dot, or ''.
 * @return string
 */
function chkm_session_date_sql( $alias = '' ) {
	return "COALESCE({$alias}session_date, DATE({$alias}created_at))";
}

/**
 * SQL for the person a check-in row was (see chkm_person_key()).
 *
 * @param string $alias Table alias with its dot, or ''.
 * @return string
 */
function chkm_person_key_sql( $alias = '' ) {
	return "IF({$alias}member_id IS NOT NULL AND {$alias}member_id > 0, CONCAT('m', {$alias}member_id), CONCAT('n', LOWER(TRIM({$alias}member_name))))";
}

/**
 * Check-ins of a workspace in a date range, with the check-out (if any) and
 * the household's name and contact details.
 *
 * @param int    $workspace_id Workspace id.
 * @param string $from         Y-m-d.
 * @param string $to           Y-m-d.
 * @param int    $event_id     Only this activity, or 0 for all.
 * @return object[] Oldest first.
 */
function chkm_get_report_checkins( $workspace_id, $from, $to, $event_id = 0 ) {
	global $wpdb;
	$att   = chkm_table( 'attendance' );
	$homes = chkm_table( 'households' );
	$date  = chkm_session_date_sql( 'a.' );
	$where = $event_id ? $wpdb->prepare( 'AND a.event_id = %d', absint( $event_id ) ) : '';
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names from chkm_table(); $date fixed SQL; $where from prepare().
	$sql  = $wpdb->prepare(
		"SELECT a.id, a.event_id, a.workspace_id, a.method, a.member_id, a.member_name, a.member_type, a.registration_person_id,
			a.household_id, a.signature, a.guest_phone, a.card_number, a.session_date, a.room_id, a.created_at,
			o.created_at AS out_at, o.signature AS out_signature, o.method AS out_method,
			h.household_name, COALESCE(h.phone, '') AS phone, COALESCE(h.email, '') AS email
		FROM {$att} a
		LEFT JOIN {$att} o ON o.checkin_id = a.id AND o.action = 'check_out'
		LEFT JOIN {$homes} h ON h.id = a.household_id
		WHERE a.workspace_id = %d AND a.action = 'check_in' AND {$date} BETWEEN %s AND %s {$where}
		ORDER BY a.created_at ASC, a.id ASC LIMIT %d",
		absint( $workspace_id ),
		$from,
		$to,
		CHKM_REPORT_ROW_LIMIT
	);
	$rows = (array) $wpdb->get_results( $sql );
	// phpcs:enable
	return $rows;
}

/**
 * People whose first check-in in a workspace falls in a date range.
 *
 * @param int    $workspace_id Workspace id.
 * @param string $from         Y-m-d.
 * @param string $to           Y-m-d.
 * @return string[] Person keys (chkm_person_key()).
 */
function chkm_get_first_time_keys( $workspace_id, $from, $to ) {
	global $wpdb;
	$att  = chkm_table( 'attendance' );
	$key  = chkm_person_key_sql();
	$date = chkm_session_date_sql();
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table name from chkm_table(); $key and $date are fixed SQL.
	$keys = (array) $wpdb->get_col(
		$wpdb->prepare(
			"SELECT pkey FROM (SELECT {$key} AS pkey, MIN({$date}) AS first_date FROM {$att} WHERE workspace_id = %d AND action = 'check_in' GROUP BY pkey) t WHERE first_date BETWEEN %s AND %s",
			absint( $workspace_id ),
			$from,
			$to
		)
	);
	// phpcs:enable
	return array_map( 'strval', $keys );
}

/**
 * Registrations for a workspace's activities: all of one activity's, or
 * those made in a date range.
 *
 * @param int           $workspace_id Workspace id.
 * @param string        $from         Y-m-d (ignored with an activity).
 * @param string        $to           Y-m-d (ignored with an activity).
 * @param int           $event_id     One activity, or 0.
 * @param \DateTimeZone $tz           Site time zone.
 * @return object[] Each with people and event_title, oldest first.
 */
function chkm_get_report_registrations( $workspace_id, $from, $to, $event_id, \DateTimeZone $tz ) {
	global $wpdb;
	$regs   = chkm_table( 'registrations' );
	$people = chkm_table( 'registration_people' );
	$events = chkm_table( 'events' );
	if ( $event_id ) {
		$where = $wpdb->prepare( 'r.workspace_id = %d AND r.event_id = %d', absint( $workspace_id ), absint( $event_id ) );
	} else {
		$start = chkm_local_to_utc( $from . ' 00:00:00', $tz );
		$end   = chkm_local_to_utc( $to . ' 23:59:59', $tz );
		$where = $wpdb->prepare( 'r.workspace_id = %d AND r.created_at BETWEEN %s AND %s', absint( $workspace_id ), $start, $end );
	}
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names from chkm_table(); $where from prepare().
	$rows = (array) $wpdb->get_results( "SELECT r.*, e.title AS event_title FROM {$regs} r LEFT JOIN {$events} e ON e.id = r.event_id WHERE {$where} ORDER BY r.created_at ASC, r.id ASC LIMIT 20000" );
	$gone = null;
	foreach ( $rows as $row ) {
		if ( null === $row->event_title ) {
			$gone             = $gone ?? chkm_deleted_event_titles( (int) $row->workspace_id );
			$row->event_title = $gone[ (int) $row->event_id ] ?? '';
		}
	}
	if ( ! $rows ) {
		return array();
	}
	$ids = implode( ',', array_map( 'intval', wp_list_pluck( $rows, 'id' ) ) );
	$all = (array) $wpdb->get_results( "SELECT * FROM {$people} WHERE registration_id IN ({$ids}) ORDER BY id ASC" );
	// phpcs:enable
	$by_reg = array();
	foreach ( $all as $person ) {
		$by_reg[ (int) $person->registration_id ][] = $person;
	}
	foreach ( $rows as $row ) {
		$row->people = $by_reg[ (int) $row->id ] ?? array();
	}
	return $rows;
}

/**
 * Registered people of each activity: confirmed and waitlisted.
 *
 * @param int[] $event_ids Activity ids.
 * @return array<int, array{confirmed: int, waitlisted: int}>
 */
function chkm_registration_counts( array $event_ids ) {
	global $wpdb;
	$ids = array_values( array_filter( array_map( 'absint', $event_ids ) ) );
	$out = array();
	foreach ( $ids as $id ) {
		$out[ $id ] = array(
			'confirmed'  => 0,
			'waitlisted' => 0,
		);
	}
	if ( ! $ids ) {
		return $out;
	}
	$regs   = chkm_table( 'registrations' );
	$people = chkm_table( 'registration_people' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names from chkm_table(); ids are integers.
	$rows = (array) $wpdb->get_results( "SELECT r.event_id, r.status, COUNT(p.id) AS n FROM {$regs} r INNER JOIN {$people} p ON p.registration_id = r.id WHERE r.event_id IN (" . implode( ',', $ids ) . ') GROUP BY r.event_id, r.status' );
	foreach ( $rows as $row ) {
		if ( isset( $out[ (int) $row->event_id ][ $row->status ] ) ) {
			$out[ (int) $row->event_id ][ $row->status ] = (int) $row->n;
		}
	}
	return $out;
}

/**
 * Totals per workspace for the overview: no names, only counts.
 *
 * @param int[]         $workspace_ids Workspace ids.
 * @param string        $from          Y-m-d.
 * @param string        $to            Y-m-d.
 * @param \DateTimeZone $tz            Site time zone.
 * @return array<int, array{activities: int, sessions: int, check_ins: int, people: int, first_time: int, registered: int}>
 */
function chkm_workspace_report_totals( array $workspace_ids, $from, $to, \DateTimeZone $tz ) {
	global $wpdb;
	$ids = array_values( array_filter( array_map( 'absint', $workspace_ids ) ) );
	$out = array();
	foreach ( $ids as $id ) {
		$out[ $id ] = array(
			'activities' => 0,
			'sessions'   => 0,
			'check_ins'  => 0,
			'people'     => 0,
			'first_time' => 0,
			'registered' => 0,
		);
	}
	if ( ! $ids ) {
		return $out;
	}
	$in     = implode( ',', $ids );
	$att    = chkm_table( 'attendance' );
	$events = chkm_table( 'events' );
	$regs   = chkm_table( 'registrations' );
	$people = chkm_table( 'registration_people' );
	$key    = chkm_person_key_sql();
	$date   = chkm_session_date_sql();
	$start  = chkm_local_to_utc( $from . ' 00:00:00', $tz );
	$end    = chkm_local_to_utc( $to . ' 23:59:59', $tz );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names from chkm_table(); ids are integers; $key and $date are fixed SQL.
	$sets = array(
		'activities' => "SELECT workspace_id, COUNT(*) AS n FROM {$events} WHERE workspace_id IN ({$in}) GROUP BY workspace_id",
		'check_ins'  => $wpdb->prepare( "SELECT workspace_id, COUNT(*) AS n FROM {$att} WHERE workspace_id IN ({$in}) AND action = 'check_in' AND {$date} BETWEEN %s AND %s GROUP BY workspace_id", $from, $to ),
		'people'     => $wpdb->prepare( "SELECT workspace_id, COUNT(DISTINCT {$key}) AS n FROM {$att} WHERE workspace_id IN ({$in}) AND action = 'check_in' AND {$date} BETWEEN %s AND %s GROUP BY workspace_id", $from, $to ),
		'sessions'   => $wpdb->prepare( "SELECT workspace_id, COUNT(DISTINCT CONCAT(event_id, '/', {$date})) AS n FROM {$att} WHERE workspace_id IN ({$in}) AND action = 'check_in' AND {$date} BETWEEN %s AND %s GROUP BY workspace_id", $from, $to ),
		'first_time' => $wpdb->prepare( "SELECT workspace_id, COUNT(*) AS n FROM (SELECT workspace_id, {$key} AS pkey, MIN({$date}) AS first_date FROM {$att} WHERE workspace_id IN ({$in}) AND action = 'check_in' GROUP BY workspace_id, pkey) t WHERE first_date BETWEEN %s AND %s GROUP BY workspace_id", $from, $to ),
		'registered' => $wpdb->prepare( "SELECT r.workspace_id, COUNT(p.id) AS n FROM {$regs} r INNER JOIN {$people} p ON p.registration_id = r.id WHERE r.workspace_id IN ({$in}) AND r.status = 'confirmed' AND r.created_at BETWEEN %s AND %s GROUP BY r.workspace_id", $start, $end ),
	);
	foreach ( $sets as $field => $sql ) {
		foreach ( (array) $wpdb->get_results( $sql ) as $row ) {
			if ( isset( $out[ (int) $row->workspace_id ] ) ) {
				$out[ (int) $row->workspace_id ][ $field ] = (int) $row->n;
			}
		}
	}
	// phpcs:enable
	return $out;
}
