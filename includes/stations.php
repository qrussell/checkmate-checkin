<?php
/**
 * Stations: a shared tablet that checks people in for one workspace (or one
 * of its activities) without anyone's account staying open on it.
 *
 * Someone who may run a check-in station in a workspace turns a device into
 * a station from the app. They are signed out on that device, and it keeps
 * a station cookie instead (a random token; only its hash is stored). A
 * staff station may check people in and out and see what staff need (notes
 * for staff, who may pick up); a self station is a kiosk for families: it
 * checks in, never out. A PIN takes the device out of station mode, and the
 * workspace's admins or any site admin can revoke a station at any time.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Name of the station cookie. */
define( 'CHKM_STATION_COOKIE', 'chkm_station' );

/** A station unused for this long stops working. */
define( 'CHKM_STATION_IDLE_TTL', 90 * DAY_IN_SECONDS );

/**
 * Station modes and their labels.
 *
 * @return array<string, string>
 */
function chkm_station_modes() {
	return array(
		'staff' => __( 'Staff station: check in and out, see notes for staff', 'checkmate-checkin' ),
		'self'  => __( 'Self check-in kiosk: families check in, never out', 'checkmate-checkin' ),
	);
}

/**
 * The workspace permissions a station of this mode holds, limited to what
 * the person who set it up holds themselves.
 *
 * @param string   $mode    staff or self.
 * @param string[] $creator The creator's permissions in the workspace.
 * @return string[]
 */
function chkm_station_permissions( $mode, array $creator ) {
	if ( 'staff' !== $mode ) {
		return array();
	}
	return array_values( array_intersect( array( 'run_station', 'check_out', 'see_medical' ), $creator ) );
}

/**
 * Whether a PIN is acceptable: 4 to 8 digits.
 *
 * @param string $pin Typed PIN.
 * @return bool
 */
function chkm_station_pin_ok( $pin ) {
	return 1 === preg_match( '/^[0-9]{4,8}$/', (string) $pin );
}

/**
 * Whether a station may be used for an activity: its own activity, or any
 * activity of its workspace when it is set to the whole workspace.
 *
 * @param object $station Station row.
 * @param object $event   Event row.
 * @return bool
 */
function chkm_station_covers_event( $station, $event ) {
	if ( ! $station || ! $event || (int) $event->workspace_id !== (int) $station->workspace_id ) {
		return false;
	}
	return empty( $station->event_id ) || (int) $station->event_id === (int) $event->id;
}

/**
 * Whether the station this request comes from stands at the door of one of
 * the activity's rooms.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_station_at_door( $event ) {
	$station = chkm_acting_station();
	if ( ! $station || empty( $station->door_room_id ) || empty( $station->id ) ) {
		return false;
	}
	foreach ( chkm_event_rooms( $event ) as $room ) {
		if ( (int) $room->id === (int) $station->door_room_id ) {
			return true;
		}
	}
	return false;
}

/**
 * Make a device a station. The caller sets the cookie with the token.
 *
 * @param object $workspace Workspace row.
 * @param array  $data      label, mode, event_id, pin, door_room_id (0: lobby).
 * @return array{id: int, token: string}|WP_Error
 */
function chkm_create_station( $workspace, array $data ) {
	global $wpdb;
	$mode  = isset( chkm_station_modes()[ $data['mode'] ?? '' ] ) ? $data['mode'] : 'self';
	$pin   = (string) ( $data['pin'] ?? '' );
	$label = mb_substr( trim( sanitize_text_field( (string) ( $data['label'] ?? '' ) ) ), 0, 100 );
	if ( ! chkm_station_pin_ok( $pin ) ) {
		return new WP_Error( 'pin', __( 'Choose a PIN of 4 to 8 digits.', 'checkmate-checkin' ) );
	}
	$event_id = absint( $data['event_id'] ?? 0 );
	if ( $event_id ) {
		$event = chkm_get_event( $event_id );
		if ( ! $event || (int) $event->workspace_id !== (int) $workspace->id ) {
			return new WP_Error( 'event', __( 'That activity is not in this workspace.', 'checkmate-checkin' ) );
		}
	}
	$perms = chkm_station_permissions( $mode, chkm_permissions_in( (int) $workspace->id ) );
	if ( 'staff' === $mode && ! in_array( 'run_station', $perms, true ) ) {
		return new WP_Error( 'mode', __( 'You can only set up a station with what you may do yourself.', 'checkmate-checkin' ) );
	}
	$door = absint( $data['door_room_id'] ?? 0 );
	if ( $door ) {
		$room = chkm_get_room( $door );
		if ( ! $room || (int) $room->workspace_id !== (int) $workspace->id ) {
			$door = 0;
		}
	}
	$token = wp_generate_password( 40, false, false );
	$now   = current_time( 'mysql', true );
	$ok    = $wpdb->insert(
		chkm_table( 'stations' ),
		array(
			'workspace_id' => (int) $workspace->id,
			'event_id'     => $event_id ? $event_id : null,
			'label'        => '' !== $label ? $label : $workspace->name,
			'mode'         => $mode,
			'permissions'  => wp_json_encode( $perms ),
			'token_hash'   => hash( 'sha256', $token ),
			'pin_hash'     => wp_hash_password( $pin ),
			'door_room_id' => $door ? $door : null,
			'created_by'   => get_current_user_id(),
			'created_at'   => $now,
			'last_seen_at' => $now,
		)
	);
	if ( ! $ok ) {
		return new WP_Error( 'db', __( 'The station could not be saved. Please try again.', 'checkmate-checkin' ) );
	}
	$id = (int) $wpdb->insert_id;
	chkm_log(
		'station_created',
		(int) $workspace->id,
		'station',
		$id,
		array(
			'label' => '' !== $label ? $label : $workspace->name,
			'mode'  => $mode,
		)
	);
	return array(
		'id'    => $id,
		'token' => $token,
	);
}

/**
 * The station this device is, from its cookie, or null. Revoked stations,
 * and ones idle too long, are not stations any more.
 *
 * @return object|null
 */
function chkm_current_station() {
	global $wpdb;
	if ( array_key_exists( 'chkm_station_cache', $GLOBALS ) ) {
		return $GLOBALS['chkm_station_cache'];
	}
	$GLOBALS['chkm_station_cache'] = null;
	if ( function_exists( 'chkm_handover' ) && chkm_handover() ) {
		// A staff phone handed to a parent acts as a kiosk for one activity (includes/handover.php).
		$GLOBALS['chkm_station_cache'] = chkm_handover_station( chkm_handover() );
		return $GLOBALS['chkm_station_cache'];
	}
	$token                         = isset( $_COOKIE[ CHKM_STATION_COOKIE ] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_COOKIE[ CHKM_STATION_COOKIE ] ) ) : '';
	if ( strlen( $token ) < 20 || ! function_exists( 'chkm_table' ) ) {
		return null;
	}
	$table = chkm_table( 'stations' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE token_hash = %s AND revoked_at IS NULL", hash( 'sha256', $token ) ) );
	if ( ! $row || strtotime( $row->last_seen_at . ' UTC' ) < time() - CHKM_STATION_IDLE_TTL ) {
		return null;
	}
	$ws = chkm_get_workspace( (int) $row->workspace_id );
	if ( ! $ws || chkm_workspace_is_closed( $ws ) ) {
		return null;
	}
	if ( strtotime( $row->last_seen_at . ' UTC' ) < time() - HOUR_IN_SECONDS ) {
		$wpdb->update( $table, array( 'last_seen_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $row->id ) );
	}
	$GLOBALS['chkm_station_cache'] = $row;
	return $row;
}

/**
 * Whether this request comes from a station: a station cookie and nobody
 * signed in.
 *
 * @return object|null The station.
 */
function chkm_acting_station() {
	return is_user_logged_in() ? null : chkm_current_station();
}

/**
 * Whether the station may do something in a workspace.
 *
 * @param object $station      Station row.
 * @param string $permission   Permission key.
 * @param int    $workspace_id Workspace id.
 * @return bool
 */
function chkm_station_can( $station, $permission, $workspace_id ) {
	if ( ! $station || (int) $station->workspace_id !== (int) $workspace_id ) {
		return false;
	}
	$perms = json_decode( (string) $station->permissions, true );
	return is_array( $perms ) && in_array( $permission, $perms, true );
}

/**
 * Set or clear the station cookie on this device.
 *
 * @param string $token Token, or '' to clear.
 */
function chkm_set_station_cookie( $token ) {
	$args = array(
		'expires'  => '' === $token ? time() - DAY_IN_SECONDS : time() + CHKM_STATION_IDLE_TTL,
		'path'     => COOKIEPATH ? COOKIEPATH : '/',
		'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
		'secure'   => is_ssl(),
		'httponly' => true,
		'samesite' => 'Strict',
	);
	setcookie( CHKM_STATION_COOKIE, $token, $args );
	unset( $GLOBALS['chkm_station_cache'] );
}

/**
 * Check a station's PIN, with a limit on wrong tries.
 *
 * @param object $station Station row.
 * @param string $pin     Typed PIN.
 * @return string ok, wrong or locked.
 */
function chkm_station_check_pin( $station, $pin ) {
	$key   = 'chkm_station_pin_' . (int) $station->id;
	$tries = (int) get_transient( $key );
	if ( $tries >= 5 ) {
		return 'locked';
	}
	if ( wp_check_password( (string) $pin, (string) $station->pin_hash ) ) {
		delete_transient( $key );
		return 'ok';
	}
	set_transient( $key, $tries + 1, 15 * MINUTE_IN_SECONDS );
	return 'wrong';
}

/**
 * A workspace's stations that still work.
 *
 * @param int $workspace_id Workspace id.
 * @return object[]
 */
function chkm_get_stations( $workspace_id ) {
	global $wpdb;
	$table = chkm_table( 'stations' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE workspace_id = %d AND revoked_at IS NULL ORDER BY id DESC", absint( $workspace_id ) ) );
}

/**
 * Revoke a station: the device stops being a station on its next request.
 *
 * @param int    $workspace_id Workspace id.
 * @param int    $station_id   Station id.
 * @param string $action       Log action: station_revoked, or station_exited when left with its PIN.
 * @return bool
 */
function chkm_revoke_station( $workspace_id, $station_id, $action = 'station_revoked' ) {
	global $wpdb;
	$table = chkm_table( 'stations' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$label = (string) $wpdb->get_var( $wpdb->prepare( "SELECT label FROM {$table} WHERE id = %d AND workspace_id = %d AND revoked_at IS NULL", absint( $station_id ), absint( $workspace_id ) ) );
	$done  = (bool) $wpdb->update(
		chkm_table( 'stations' ),
		array( 'revoked_at' => current_time( 'mysql', true ) ),
		array(
			'id'           => absint( $station_id ),
			'workspace_id' => absint( $workspace_id ),
		)
	);
	if ( $done ) {
		chkm_log( 'station_exited' === $action ? 'station_exited' : 'station_revoked', (int) $workspace_id, 'station', (int) $station_id, array( 'label' => $label ) );
	}
	return $done;
}
