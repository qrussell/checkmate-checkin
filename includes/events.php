<?php
/**
 * Events (shown as "activities"): what people sign up for and check in to.
 * Each belongs to a workspace. Each event has its own secret key, so its
 * QR code opens that event's check-in page and nothing else, and regenerating
 * one event's key leaves every other event's printed codes working.
 *
 * Presets fill in an event's check-in rules when it is created; a coordinator
 * can still change each rule afterwards.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Event presets and the rules each one starts with.
 *
 * general  Services, meetings, classes, volunteer shifts: anyone checks in,
 *          check-out is optional and needs no code.
 * kids     Children's programs, daycare, school pickup: children are checked in
 *          by an adult, who gets a pickup code; check-out needs that code, or a
 *          logged-in household owner or authorized adult.
 *
 * @return array<string, array{label: string, description: string, allow_guests: bool, secure_checkout: bool, door_check: bool}>
 */
function chkm_event_presets() {
	return array(
		'general' => array(
			'label'           => __( 'General event', 'checkmate-checkin' ),
			'description'     => __( 'Anyone can check in. Check-out is optional and needs no code.', 'checkmate-checkin' ),
			'allow_guests'    => true,
			'secure_checkout' => false,
			'door_check'      => false,
		),
		'kids'    => array(
			'label'           => __( "Kids' check-in", 'checkmate-checkin' ),
			'description'     => __( 'Children are checked in by an adult who gets a pickup code. Check-out needs that code, or the household owner or an authorized adult signed in.', 'checkmate-checkin' ),
			'allow_guests'    => true,
			'secure_checkout' => true,
			'door_check'      => true,
		),
	);
}

/** Values allowed in events.status. Only open events accept check-ins. */
function chkm_event_statuses() {
	return array( 'draft', 'open', 'closed' );
}

/**
 * Clean an event form or array into column values. Applies the preset's rules
 * for any rule the input leaves out.
 *
 * @param array         $data Raw values: workspace_id, organization_id, title, preset, status,
 *                            starts_at/ends_at (local "Y-m-d\TH:i"), repeat_weekly
 *                            (needs a start), location,
 *                            capacity, allow_guests, checkin_enabled, secure_checkout,
 *                            door_check (staff verify children families checked in
 *                            themselves, see includes/door-check.php),
 *                            registration_enabled, registration_opens_at,
 *                            registration_closes_at (local), waitlist_enabled,
 *                            form_fields (typed text, see chkm_parse_form_fields()),
 *                            checkin_mode (see chkm_checkin_modes(); left as it
 *                            is when missing),
 *                            confirmation_message, reminder_hours (one of
 *                            chkm_reminder_choices()), screening_questions (typed
 *                            text, see chkm_parse_screening_questions()),
 *                            slip_text (a permission slip parents sign at
 *                            check-in, '' for none; see includes/slips.php),
 *                            time_limit (minutes, 0 for none; see
 *                            includes/time-limits.php), ask_location (ask
 *                            where the parent will be; see
 *                            includes/parent-location.php).
 * @param \DateTimeZone $tz   The site's time zone, for the dates.
 * @return array|false Column values, or false without a title.
 */
function chkm_sanitize_event( array $data, \DateTimeZone $tz ) {
	$title = trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', wp_strip_all_tags( (string) ( $data['title'] ?? '' ) ) ) );
	if ( '' === $title ) {
		return false;
	}
	$presets = chkm_event_presets();
	$preset  = array_key_exists( $data['preset'] ?? '', $presets ) ? $data['preset'] : 'general';
	$status  = in_array( $data['status'] ?? '', chkm_event_statuses(), true ) ? $data['status'] : 'open';
	$cap     = isset( $data['capacity'] ) && '' !== trim( (string) $data['capacity'] ) ? absint( $data['capacity'] ) : 0;
	$starts  = chkm_local_to_utc( (string) ( $data['starts_at'] ?? '' ), $tz );
	$ends    = chkm_local_to_utc( (string) ( $data['ends_at'] ?? '' ), $tz );
	if ( '' !== $starts && '' !== $ends && $ends < $starts ) {
		$ends = '';
	}
	$reg_opens  = chkm_local_to_utc( (string) ( $data['registration_opens_at'] ?? '' ), $tz );
	$reg_closes = chkm_local_to_utc( (string) ( $data['registration_closes_at'] ?? '' ), $tz );
	if ( '' !== $reg_opens && '' !== $reg_closes && $reg_closes < $reg_opens ) {
		$reg_closes = '';
	}
	$clean = array(
		'workspace_id'           => absint( $data['workspace_id'] ?? 0 ),
		'organization_id'        => absint( $data['organization_id'] ?? 0 ),
		'title'                  => mb_substr( $title, 0, 191 ),
		'preset'                 => $preset,
		'status'                 => $status,
		'starts_at'              => '' !== $starts ? $starts : null,
		'ends_at'                => '' !== $ends ? $ends : null,
		'repeat_weekly'          => '' !== $starts && ! empty( $data['repeat_weekly'] ) ? 1 : 0,
		'location'               => mb_substr( trim( wp_strip_all_tags( (string) ( $data['location'] ?? '' ) ) ), 0, 191 ),
		'capacity'               => $cap > 0 ? $cap : null,
		'allow_guests'           => array_key_exists( 'allow_guests', $data ) ? (int) ! empty( $data['allow_guests'] ) : (int) $presets[ $preset ]['allow_guests'],
		'checkin_enabled'        => array_key_exists( 'checkin_enabled', $data ) ? (int) ! empty( $data['checkin_enabled'] ) : 1,
		'secure_checkout'        => array_key_exists( 'secure_checkout', $data ) ? (int) ! empty( $data['secure_checkout'] ) : (int) $presets[ $preset ]['secure_checkout'],
		'door_check'             => array_key_exists( 'door_check', $data ) ? chkm_door_mode_value( $data['door_check'] ) : (int) $presets[ $preset ]['door_check'],
		'registration_enabled'   => (int) ! empty( $data['registration_enabled'] ),
		'registration_opens_at'  => '' !== $reg_opens ? $reg_opens : null,
		'registration_closes_at' => '' !== $reg_closes ? $reg_closes : null,
		'waitlist_enabled'       => array_key_exists( 'waitlist_enabled', $data ) ? (int) ! empty( $data['waitlist_enabled'] ) : 1,
		'form_fields'            => wp_json_encode( chkm_parse_form_fields( (string) ( $data['form_fields'] ?? '' ) ) ),
		'confirmation_message'   => mb_substr( trim( wp_strip_all_tags( (string) ( $data['confirmation_message'] ?? '' ) ) ), 0, 1000 ),
		'payment_url'            => chkm_clean_payment_url( $data['payment_url'] ?? '' ),
		'payment_note'           => mb_substr( trim( sanitize_text_field( (string) ( $data['payment_note'] ?? '' ) ) ), 0, 200 ),
		'payment_method'         => in_array( (string) ( $data['payment_method'] ?? '' ), array( 'stripe', 'paypal' ), true ) ? (string) $data['payment_method'] : 'link',
		'price_cents'            => chkm_parse_price_cents( $data['price'] ?? '' ),
		'reminder_hours'         => isset( chkm_reminder_choices()[ (int) ( $data['reminder_hours'] ?? 0 ) ] ) ? (int) ( $data['reminder_hours'] ?? 0 ) : 0,
		'screening_questions'    => wp_json_encode( chkm_parse_screening_questions( (string) ( $data['screening_questions'] ?? '' ) ) ),
		'slip_text'              => mb_substr( trim( sanitize_textarea_field( (string) ( $data['slip_text'] ?? '' ) ) ), 0, 4000 ),
		'time_limit'             => chkm_clean_time_limit( $data['time_limit'] ?? 0 ),
		'ask_location'           => (int) ! empty( $data['ask_location'] ),
	);
	if ( array_key_exists( 'checkin_mode', $data ) ) {
		$mode                  = (string) $data['checkin_mode'];
		$clean['checkin_mode'] = in_array( $mode, array( 'both', 'attendant', 'family' ), true ) ? $mode : 'both';
	}
	return $clean;
}

/**
 * Create an event with its own secret key.
 *
 * @param array $data Output of chkm_sanitize_event().
 * @return int|false New event id, or false on failure.
 */
function chkm_create_event( array $data ) {
	global $wpdb;
	if ( empty( $data['title'] ) ) {
		return false;
	}
	if ( empty( $data['organization_id'] ) ) {
		$data['organization_id'] = chkm_default_organization_id();
	}
	$now = current_time( 'mysql', true );
	for ( $try = 0; $try < 5; $try++ ) {
		$row = array_merge(
			$data,
			array(
				'secret_key'       => chkm_generate_secret_key(),
				'registration_key' => chkm_generate_secret_key(),
				'created_by'       => get_current_user_id() ? get_current_user_id() : null,
				'created_at'       => $now,
				'updated_at'       => $now,
			)
		);
		if ( $wpdb->insert( chkm_table( 'events' ), $row ) ) {
			return (int) $wpdb->insert_id;
		}
	}
	return false;
}

/**
 * Update an event. The secret key is changed only by chkm_regenerate_event_key().
 *
 * @param int   $id   Event id.
 * @param array $data Output of chkm_sanitize_event().
 * @return bool
 */
function chkm_update_event( $id, array $data ) {
	global $wpdb;
	unset( $data['secret_key'], $data['registration_key'], $data['created_by'], $data['created_at'] );
	if ( empty( $data['organization_id'] ) ) {
		$data['organization_id'] = chkm_default_organization_id();
	}
	$data['updated_at'] = current_time( 'mysql', true );
	return false !== $wpdb->update( chkm_table( 'events' ), $data, array( 'id' => absint( $id ) ) );
}

/**
 * One event.
 *
 * @param int $id Event id.
 * @return object|null
 */
function chkm_get_event( $id ) {
	global $wpdb;
	$table = chkm_table( 'events' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) );
}

/**
 * The event a secret key belongs to.
 *
 * @param mixed $key Key from the URL.
 * @return object|null
 */
function chkm_get_event_by_key( $key ) {
	global $wpdb;
	if ( ! chkm_is_well_formed_key( $key ) ) {
		return null;
	}
	$table = chkm_table( 'events' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$event = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE secret_key = %s", $key ) );
	// MySQL compares case-insensitively under most collations; keys are case-sensitive.
	return ( $event && hash_equals( (string) $event->secret_key, $key ) ) ? $event : null;
}

/**
 * The event a registration key belongs to.
 *
 * @param mixed $key Key from the URL.
 * @return object|null
 */
function chkm_get_event_by_registration_key( $key ) {
	global $wpdb;
	if ( ! chkm_is_well_formed_key( $key ) ) {
		return null;
	}
	$table = chkm_table( 'events' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$event = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE registration_key = %s", $key ) );
	return ( $event && hash_equals( (string) $event->registration_key, $key ) ) ? $event : null;
}

/**
 * Give an event a new registration key. Its old sign-up link stops working;
 * manage links sent to people who registered change with it.
 *
 * @param int $id Event id.
 * @return string|false The new key, or false on failure.
 */
function chkm_regenerate_registration_key( $id ) {
	global $wpdb;
	$key = chkm_generate_secret_key();
	$ok  = $wpdb->update(
		chkm_table( 'events' ),
		array(
			'registration_key' => $key,
			'updated_at'       => current_time( 'mysql', true ),
		),
		array( 'id' => absint( $id ) )
	);
	return $ok ? $key : false;
}

/**
 * Events, soonest first, then undated events by newest.
 *
 * @param array $args status (one of chkm_event_statuses() or ''), limit,
 *                    workspace_ids (only events in these workspaces).
 * @return object[]
 */
function chkm_get_events( array $args = array() ) {
	global $wpdb;
	$table  = chkm_table( 'events' );
	$limit  = max( 1, min( 500, absint( $args['limit'] ?? 200 ) ) );
	$status = $args['status'] ?? '';
	$where  = in_array( $status, chkm_event_statuses(), true ) ? $wpdb->prepare( 'WHERE status = %s', $status ) : 'WHERE 1=1';
	if ( isset( $args['workspace_ids'] ) ) {
		$ids = array_filter( array_map( 'absint', (array) $args['workspace_ids'] ) );
		if ( ! $ids ) {
			return array();
		}
		$where .= ' AND workspace_id IN (' . implode( ',', $ids ) . ')';
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $where built from prepare() and integers.
	$sql = $wpdb->prepare( "SELECT * FROM {$table} {$where} ORDER BY starts_at IS NULL, starts_at DESC, id DESC LIMIT %d", $limit );
	return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
}

/**
 * Give an event a new secret key. Its old URL and printed QR codes stop working.
 *
 * @param int $id Event id.
 * @return string|false The new key, or false on failure.
 */
function chkm_regenerate_event_key( $id ) {
	global $wpdb;
	$key = chkm_generate_secret_key();
	$ok  = $wpdb->update(
		chkm_table( 'events' ),
		array(
			'secret_key' => $key,
			'updated_at' => current_time( 'mysql', true ),
		),
		array( 'id' => absint( $id ) )
	);
	return $ok ? $key : false;
}

/**
 * Number of attendance rows for an event.
 *
 * @param int $id Event id.
 * @return int
 */
function chkm_count_event_attendance( $id ) {
	global $wpdb;
	$table = chkm_table( 'attendance' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE event_id = %d", absint( $id ) ) );
}

/**
 * Why an activity can't be deleted the normal way yet. Empty when it can:
 * it is Closed and nobody is still checked in (today's session, for a
 * weekly activity, as on Who's here).
 *
 * @param object $event Event row.
 * @return string[] Reasons: not_closed, checked_in.
 */
function chkm_event_delete_blockers( $event ) {
	$out = array();
	if ( 'closed' !== (string) $event->status ) {
		$out[] = 'not_closed';
	}
	if ( chkm_get_open_checkins( (int) $event->id ) ) {
		$out[] = 'checked_in';
	}
	return $out;
}

/**
 * Delete an activity that is Closed with nobody checked in. Its check-in
 * history, registrations and signed permission slips are kept, so reports
 * stay complete: they show it as "(deleted)". Its set-up goes: volunteer
 * positions and schedule, room staff, and stations point at no activity.
 *
 * @param int $id Event id.
 * @return bool False if it is not Closed, someone is checked in, or it could not be deleted.
 */
function chkm_delete_event( $id ) {
	$event = chkm_get_event( absint( $id ) );
	if ( ! $event || chkm_event_delete_blockers( $event ) ) {
		return false;
	}
	$checkins = chkm_count_event_attendance( $event->id );
	if ( ! chkm_delete_event_rows( $event, false ) ) {
		return false;
	}
	chkm_log(
		'activity_deleted',
		(int) $event->workspace_id,
		'event',
		(int) $event->id,
		array(
			'title'        => $event->title,
			'history_kept' => $checkins,
		)
	);
	return true;
}

/**
 * Delete an activity whatever its state, with its whole history: check-ins,
 * registrations, permission slips, volunteer schedule. Messages and urgent
 * alerts sent about it stay with the families, no longer tied to it.
 * Callers check the permission and the typed confirmation.
 *
 * @param object $event  Event row.
 * @param string $reason Optional note for the log.
 * @return bool
 */
function chkm_force_delete_event( $event, $reason = '' ) {
	$details = array(
		'title'         => $event->title,
		'status'        => $event->status,
		'checked_in'    => count( chkm_get_open_checkins( (int) $event->id ) ),
		'checkins'      => chkm_count_event_attendance( $event->id ),
		'registrations' => chkm_count_event_rows( 'registrations', (int) $event->id ),
	);
	if ( '' !== trim( $reason ) ) {
		$details['reason'] = mb_substr( sanitize_text_field( $reason ), 0, 200 );
	}
	if ( ! chkm_delete_event_rows( $event, true ) ) {
		return false;
	}
	chkm_log( 'activity_force_deleted', (int) $event->workspace_id, 'event', (int) $event->id, $details );
	return true;
}

/**
 * Rows in a table that belong to an activity.
 *
 * @param string $table    Table key for chkm_table().
 * @param int    $event_id Event id.
 * @return int
 */
function chkm_count_event_rows( $table, $event_id ) {
	global $wpdb;
	$t = chkm_table( $table );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE event_id = %d", absint( $event_id ) ) );
}

/**
 * Remove an activity and what hangs off it.
 *
 * @param object $event   Event row.
 * @param bool   $history Also delete check-ins, registrations and slips.
 * @return bool Whether the activity row was deleted.
 */
function chkm_delete_event_rows( $event, $history ) {
	global $wpdb;
	$id    = absint( $event->id );
	$where = array( 'event_id' => $id );
	foreach ( array( 'positions', 'assignments', 'room_staff' ) as $table ) {
		$wpdb->delete( chkm_table( $table ), $where );
	}
	if ( $history ) {
		foreach ( array( 'attendance', 'slips', 'registration_people', 'registrations', 'headcounts', 'lessons', 'child_notes' ) as $table ) {
			$wpdb->delete( chkm_table( $table ), $where );
		}
	}
	// Messages, alerts and stations outlive the activity, tied to none.
	$wpdb->update( chkm_table( 'stations' ), array( 'event_id' => null ), $where );
	foreach ( array( 'conversations', 'alerts' ) as $table ) {
		$wpdb->update( chkm_table( $table ), array( 'event_id' => 0 ), $where );
	}
	$wpdb->update( chkm_table( 'broadcasts' ), array( 'event_id' => null ), $where );
	$ok = (bool) $wpdb->delete( chkm_table( 'events' ), array( 'id' => $id ) );
	/**
	 * An activity was deleted.
	 *
	 * @param object $event   The deleted event row.
	 * @param bool   $history Whether its history was deleted too.
	 */
	do_action( 'chkm_event_deleted', $event, $history );
	return $ok;
}

/**
 * Titles of a workspace's deleted activities whose history was kept, from the
 * log, as "Title (deleted)", so reports can still name them.
 *
 * @param int $workspace_id Workspace id.
 * @return array<int, string> Event id => label.
 */
function chkm_deleted_event_titles( $workspace_id ) {
	global $wpdb;
	$log = chkm_table( 'audit_log' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT object_id, details FROM {$log} WHERE workspace_id = %d AND action = 'activity_deleted' AND object_type = 'event'", absint( $workspace_id ) ) );
	$out  = array();
	foreach ( $rows as $row ) {
		$details = json_decode( (string) $row->details, true );
		$title   = is_array( $details ) && isset( $details['title'] ) ? (string) $details['title'] : '';
		/* translators: %s: name of an activity that was deleted */
		$out[ (int) $row->object_id ] = sprintf( __( '%s (deleted)', 'checkmate-checkin' ), '' !== $title ? $title : __( 'Activity', 'checkmate-checkin' ) );
	}
	return $out;
}

/**
 * Whether a typed confirmation matches a name: same text, ignoring case and
 * extra spaces.
 *
 * @param string $typed What the person typed.
 * @param string $name  The activity or workspace name.
 * @return bool
 */
function chkm_typed_name_matches( $typed, $name ) {
	$norm = static function ( $text ) {
		return mb_strtolower( trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) ) );
	};
	return '' !== $norm( $name ) && $norm( $typed ) === $norm( $name );
}

/** The site's time zone, for event dates typed and shown in the admin. */
function chkm_site_timezone() {
	return wp_timezone();
}

/**
 * An event's start and end as a short local string, e.g. "Dec 13, 2026 9:30 am – 11:00 am".
 *
 * @param object $event Event row.
 * @return string Empty without a start.
 */
function chkm_event_when( $event ) {
	if ( empty( $event->starts_at ) ) {
		return '';
	}
	$df    = get_option( 'date_format' );
	$tf    = get_option( 'time_format' );
	$tz    = chkm_site_timezone();
	$start = new DateTime( $event->starts_at, new DateTimeZone( 'UTC' ) );
	$start->setTimezone( $tz );
	if ( ! empty( $event->repeat_weekly ) ) {
		/* translators: 1: weekday, 2: time */
		$out = sprintf( __( 'Every %1$s, %2$s', 'checkmate-checkin' ), wp_date( 'l', $start->getTimestamp(), $tz ), wp_date( $tf, $start->getTimestamp(), $tz ) );
		if ( ! empty( $event->ends_at ) ) {
			$end  = new DateTime( $event->ends_at, new DateTimeZone( 'UTC' ) );
			$out .= ' – ' . wp_date( $tf, $end->getTimestamp(), $tz );
		}
		return $out;
	}
	$out = wp_date( $df . ' ' . $tf, $start->getTimestamp(), $tz );
	if ( ! empty( $event->ends_at ) ) {
		$end = new DateTime( $event->ends_at, new DateTimeZone( 'UTC' ) );
		$end->setTimezone( $tz );
		$same = $start->format( 'Y-m-d' ) === $end->format( 'Y-m-d' );
		$out .= ' – ' . wp_date( $same ? $tf : $df . ' ' . $tf, $end->getTimestamp(), $tz );
	}
	return $out;
}

/** Give every event made before registration existed its own registration key. */
function chkm_fill_missing_registration_keys() {
	global $wpdb;
	$table = chkm_table( 'events' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$ids = (array) $wpdb->get_col( "SELECT id FROM {$table} WHERE registration_key IS NULL OR registration_key = ''" );
	foreach ( $ids as $id ) {
		chkm_regenerate_registration_key( (int) $id );
	}
}

// ---------------------------------------------------------------------------
// Weekly activities and their sessions
// ---------------------------------------------------------------------------

/**
 * Today's date in the site's time zone, Y-m-d.
 *
 * @param int|null $now Unix time; now when null.
 * @return string
 */
function chkm_site_today( $now = null ) {
	return wp_date( 'Y-m-d', null === $now ? time() : (int) $now, chkm_site_timezone() );
}

/**
 * The session a check-in belongs to: today's date (site time). A weekly
 * activity's Who's here and counts cover only that session; a one-off
 * activity's cover it all.
 *
 * @param object   $event Event row.
 * @param int|null $now   Unix time; now when null.
 * @return string Y-m-d.
 */
function chkm_event_session_date( $event, $now = null ) {
	return chkm_site_today( $now );
}

/**
 * Whether a weekly activity has a session today: the weekday it started on,
 * from its first date on. One-off activities always say yes (their status
 * decides).
 *
 * @param object   $event Event row.
 * @param int|null $now   Unix time; now when null.
 * @return bool
 */
function chkm_event_meets_today( $event, $now = null ) {
	if ( empty( $event->repeat_weekly ) || empty( $event->starts_at ) ) {
		return true;
	}
	return chkm_event_opened_today( $event, $now ) || chkm_event_meets_today_by_schedule( $event, $now );
}

/**
 * Whether an activity happens today, for what the app puts first: a weekly
 * activity on its day (or opened for today), a one-off activity from its
 * start date to its end date. One-off activities without a date count as
 * today. This only sorts screens; check-in itself stays open by status (see
 * chkm_checkin_is_open()).
 *
 * @param object   $event Event row.
 * @param int|null $now   Unix time; now when null.
 * @return bool
 */
function chkm_event_is_today( $event, $now = null ) {
	if ( ! empty( $event->repeat_weekly ) ) {
		return chkm_event_meets_today( $event, $now );
	}
	if ( empty( $event->starts_at ) ) {
		return true;
	}
	$tz    = chkm_site_timezone();
	$today = chkm_site_today( $now );
	$start = ( new DateTime( $event->starts_at, new DateTimeZone( 'UTC' ) ) )->setTimezone( $tz )->format( 'Y-m-d' );
	$end   = empty( $event->ends_at ) ? $start : ( new DateTime( $event->ends_at, new DateTimeZone( 'UTC' ) ) )->setTimezone( $tz )->format( 'Y-m-d' );
	return $today >= $start && $today <= max( $start, $end );
}

/**
 * Whether a weekly activity's own schedule has a session today (ignoring
 * Open today).
 *
 * @param object   $event Event row.
 * @param int|null $now   Unix time; now when null.
 * @return bool
 */
function chkm_event_meets_today_by_schedule( $event, $now = null ) {
	if ( empty( $event->repeat_weekly ) || empty( $event->starts_at ) ) {
		return true;
	}
	$tz    = chkm_site_timezone();
	$start = new DateTime( $event->starts_at, new DateTimeZone( 'UTC' ) );
	$start->setTimezone( $tz );
	$today = new DateTime( '@' . ( null === $now ? time() : (int) $now ) );
	$today->setTimezone( $tz );
	return $start->format( 'N' ) === $today->format( 'N' ) && $today->format( 'Y-m-d' ) >= $start->format( 'Y-m-d' );
}

/**
 * Whether staff opened a weekly activity for today only (Open today), on a
 * day it doesn't meet: for testing, or an extra session.
 *
 * @param object   $event Event row.
 * @param int|null $now   Unix time; now when null.
 * @return bool
 */
function chkm_event_opened_today( $event, $now = null ) {
	$days = (array) get_option( 'chkm_open_today', array() );
	$id   = (int) ( $event->id ?? 0 );
	return $id && isset( $days[ $id ] ) && chkm_site_today( $now ) === (string) $days[ $id ];
}

/**
 * Open a weekly activity for today only, or take that back. Days that have
 * passed are dropped from the option as it is saved.
 *
 * @param object   $event Event row.
 * @param bool     $open  True to open it today, false to undo.
 * @param int|null $now   Unix time; now when null.
 */
function chkm_set_event_opened_today( $event, $open, $now = null ) {
	$today = chkm_site_today( $now );
	$days  = array_filter(
		(array) get_option( 'chkm_open_today', array() ),
		function ( $day ) use ( $today ) {
			return (string) $day >= $today;
		}
	);
	if ( $open ) {
		$days[ (int) $event->id ] = $today;
	} else {
		unset( $days[ (int) $event->id ] );
	}
	update_option( 'chkm_open_today', $days, false );
}

/**
 * The next session dates of an activity, from today: the start date of a
 * one-off activity (if it is today or later), or the next weeks of a
 * weekly one.
 *
 * @param object   $event Event row.
 * @param int      $count How many weeks, for a weekly activity.
 * @param int|null $now   Unix time; now when null.
 * @return string[] Y-m-d dates.
 */
function chkm_event_upcoming_dates( $event, $count = 8, $now = null ) {
	if ( empty( $event->starts_at ) ) {
		return array();
	}
	$tz    = chkm_site_timezone();
	$start = new DateTime( $event->starts_at, new DateTimeZone( 'UTC' ) );
	$start->setTimezone( $tz );
	$today = chkm_site_today( $now );
	if ( empty( $event->repeat_weekly ) ) {
		return $start->format( 'Y-m-d' ) >= $today ? array( $start->format( 'Y-m-d' ) ) : array();
	}
	$day = new DateTime( $today . ' 00:00:00', $tz );
	if ( $start->format( 'Y-m-d' ) > $today ) {
		$day = new DateTime( $start->format( 'Y-m-d' ) . ' 00:00:00', $tz );
	}
	while ( $day->format( 'N' ) !== $start->format( 'N' ) ) {
		$day->modify( '+1 day' );
	}
	$out   = array();
	$weeks = max( 1, (int) $count );
	for ( $i = 0; $i < $weeks; $i++ ) {
		$out[] = $day->format( 'Y-m-d' );
		$day->modify( '+7 days' );
	}
	return $out;
}
