<?php
/**
 * Staff-completed pickup and the per-activity wrong-code limit.
 *
 * Who completes a check-out (events.checkout_by, DB 32):
 * - staff:  a parent (or someone with the pickup code) chooses the children
 *           on their own phone as before, and every check-out rule is
 *           applied (code, verified name, photo ID). Instead of being checked
 *           out, they get a pickup pass: a one-time code and QR, "OUT-...",
 *           that a staff member scans or types at the door. The staff member
 *           sees the children and the name, hands them over, and the scan
 *           checks them out under the parent's name and the staff account.
 *           The default for activities with secure check-out (kids).
 * - family: families check out on their own phone, as before. The default
 *           for other activities.
 * Stored '' means "the default for the activity's secure check-out". Staff,
 * stations and an attendant-only activity are not affected.
 *
 * Wrong codes at one activity: beside each visitor's own limit (includes/
 * limits.php), an activity counts every wrong code typed on families'
 * phones. Past CHKM_ACTIVITY_CODE_FAILURE_LIMIT in ten minutes, codes typed
 * on phones stop working there for the rest of those ten minutes (staff and
 * stations carry on), and the activity's Log says so once. The count is one
 * row in the options table changed with a single SQL statement, so requests
 * at the same moment can't lose a count.
 *
 * The functions down to chkm_pickup_pass_parse() hold no WordPress state.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Wrong codes typed on phones at one activity in ten minutes before phones are paused there. */
define( 'CHKM_ACTIVITY_CODE_FAILURE_LIMIT', 40 );

/** How long a pickup pass works. */
define( 'CHKM_PICKUP_PASS_TTL', 30 * MINUTE_IN_SECONDS );

/**
 * The check-out choices of an activity.
 *
 * @return array<string, string> Stored value => label.
 */
function chkm_checkout_by_choices() {
	return array(
		'staff'  => __( 'Staff complete it: families choose the children on their phone and show a pickup pass that staff scan', 'checkmate-checkin' ),
		'family' => __( 'Families check out on their own phone', 'checkmate-checkin' ),
	);
}

/**
 * A check-out choice as stored.
 *
 * @param mixed $value Posted or stored value.
 * @return string staff, family or '' (the default).
 */
function chkm_checkout_by_value( $value ) {
	$value = (string) $value;
	return in_array( $value, array( 'staff', 'family' ), true ) ? $value : '';
}

/**
 * Who completes check-out at an activity.
 *
 * @param object $event Event row (checkout_by, secure_checkout).
 * @return string staff or family.
 */
function chkm_event_checkout_by( $event ) {
	$value = chkm_checkout_by_value( $event->checkout_by ?? '' );
	if ( '' !== $value ) {
		return $value;
	}
	return ! empty( $event->secure_checkout ) ? 'staff' : 'family';
}

/**
 * Whether a pickup pass code looks right: OUT- and ten letters or digits.
 *
 * @param mixed $code Scanned or typed.
 * @return string The code in upper case, or '' when it can't be one.
 */
function chkm_pickup_pass_parse( $code ) {
	$code = strtoupper( (string) preg_replace( '/\s+/', '', (string) $code ) );
	if ( 1 === preg_match( '/^OUT-?([A-Z0-9]{10})$/', $code, $m ) ) {
		return 'OUT-' . $m[1];
	}
	return '';
}

// ---------------------------------------------------------------------------
// Pickup passes

/**
 * Whether a check-out on this device must go through staff.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_checkout_needs_staff( $event ) {
	return 'staff' === chkm_event_checkout_by( $event ) && ! chkm_is_attendant( $event );
}

/**
 * Make a pickup pass for check-ins a family chose, after every check-out
 * rule passed.
 *
 * @param object   $event     Event row.
 * @param object[] $chosen    Open check-in rows.
 * @param string   $signature The verified name they go home with.
 * @param int      $user_id   The account that asked (0 for none).
 * @return string The code, e.g. OUT-7KQ2M9XP4A.
 */
function chkm_pickup_pass_create( $event, array $chosen, $signature, $user_id ) {
	$code = 'OUT-' . strtoupper( wp_generate_password( 10, false, false ) );
	set_transient(
		'chkm_out_' . md5( $code ),
		array(
			'e'    => (int) $event->id,
			'ids'  => array_values( array_map( 'intval', wp_list_pluck( $chosen, 'id' ) ) ),
			'name' => (string) $signature,
			'user' => (int) $user_id,
		),
		CHKM_PICKUP_PASS_TTL
	);
	return $code;
}

/**
 * What a pickup pass stands for, when it is a live pass of this activity.
 *
 * @param string $code  Scanned or typed code.
 * @param object $event Event row.
 * @return array{ids: int[], name: string, user: int}|null
 */
function chkm_pickup_pass_get( $code, $event ) {
	$code = chkm_pickup_pass_parse( $code );
	if ( '' === $code ) {
		return null;
	}
	$data = get_transient( 'chkm_out_' . md5( $code ) );
	if ( ! is_array( $data ) || (int) ( $data['e'] ?? 0 ) !== (int) $event->id ) {
		return null;
	}
	return array(
		'ids'  => array_map( 'intval', (array) ( $data['ids'] ?? array() ) ),
		'name' => (string) ( $data['name'] ?? '' ),
		'user' => (int) ( $data['user'] ?? 0 ),
	);
}

/**
 * Forget a pickup pass once used.
 *
 * @param string $code Pickup pass code.
 */
function chkm_pickup_pass_spend( $code ) {
	delete_transient( 'chkm_out_' . md5( chkm_pickup_pass_parse( $code ) ) );
}

/**
 * Staff scanned or typed a pickup pass: check the children out under the
 * name the family's check-out was verified with, by this staff member.
 *
 * @param object $event Event row.
 * @param string $code  The pass.
 * @return string[]|null Names checked out, or null when the pass is not live.
 */
function chkm_pickup_pass_complete( $event, $code ) {
	$pass = chkm_pickup_pass_get( $code, $event );
	if ( ! $pass ) {
		return null;
	}
	$rows = array();
	foreach ( chkm_get_open_checkins( $event->id ) as $row ) {
		if ( in_array( (int) $row->id, $pass['ids'], true ) ) {
			$rows[] = $row;
		}
	}
	chkm_pickup_pass_spend( $code );
	if ( ! $rows ) {
		return array();
	}
	$station = chkm_acting_station();
	/* translators: %s: station name */
	$by    = $station ? sprintf( __( 'Station %s', 'checkmate-checkin' ), $station->label ) : wp_get_current_user()->display_name;
	$names = chkm_check_out(
		$event,
		$rows,
		array(
			'method'    => 'staff',
			'user_id'   => $station ? 0 : get_current_user_id(),
			/* translators: 1: person picking up, 2: staff member */
			'signature' => sprintf( __( '%1$s (by %2$s)', 'checkmate-checkin' ), $pass['name'], $by ),
		)
	);
	if ( $names ) {
		chkm_log(
			'pickup_pass_completed',
			(int) $event->workspace_id,
			'event',
			(int) $event->id,
			array(
				'title' => (string) $event->title,
				'names' => $names,
				'name'  => $pass['name'],
			)
		);
	}
	return $names;
}

// ---------------------------------------------------------------------------
// Wrong codes at one activity

/**
 * The options row that counts an activity's wrong codes in this ten minutes.
 *
 * @param object $event Event row.
 * @param int    $now   Unix time.
 * @return string
 */
function chkm_activity_code_failure_key( $event, $now = 0 ) {
	$slot = (int) floor( ( $now ? $now : time() ) / ( 10 * MINUTE_IN_SECONDS ) );
	return 'chkm_cf_' . (int) $event->id . '_' . $slot;
}

/**
 * Wrong codes typed on phones at an activity in this ten minutes.
 *
 * @param object $event Event row.
 * @return int
 */
function chkm_activity_code_failures( $event ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", chkm_activity_code_failure_key( $event ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read past the options cache on purpose: other requests change it.
}

/**
 * Whether phones' codes are paused at an activity for too many wrong codes.
 * Staff and stations are never paused.
 *
 * @param object|null $event Event row.
 * @return bool
 */
function chkm_activity_codes_paused( $event ) {
	if ( ! $event || chkm_is_attendant( $event ) ) {
		return false;
	}
	return chkm_activity_code_failures( $event ) >= CHKM_ACTIVITY_CODE_FAILURE_LIMIT;
}

/**
 * Count one wrong code typed on a phone at an activity, in one statement.
 *
 * @param object|null $event Event row.
 */
function chkm_count_activity_code_failure( $event ) {
	global $wpdb;
	if ( ! $event || chkm_is_attendant( $event ) ) {
		return;
	}
	$key = chkm_activity_code_failure_key( $event );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- an atomic count; autoload off so it never loads with every page.
	$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no') ON DUPLICATE KEY UPDATE option_value = option_value + 1", $key ) );
	$count = chkm_activity_code_failures( $event );
	if ( CHKM_ACTIVITY_CODE_FAILURE_LIMIT === $count ) {
		chkm_log( 'activity_codes_paused', (int) $event->workspace_id, 'event', (int) $event->id, array( 'title' => (string) $event->title ) );
	}
	if ( 1 === $count ) {
		// First count of a new ten minutes: drop this activity's older counts.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- clean-up of the count above.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name <> %s", $wpdb->esc_like( 'chkm_cf_' . (int) $event->id . '_' ) . '%', $key ) );
	}
}
