<?php
/**
 * Sync families with Planning Center or Breeze.
 *
 * A workspace admin connects the church's Planning Center (a personal access
 * token: application id and secret) or Breeze (the church's subdomain and API
 * key) on the workspace's **Import** tab. Two parts, each switched on by the
 * workspace:
 *
 * - **Bring families in.** CheckMate reads households and their people
 *   (names, child or adult, date of birth, grade, email, phone) once a day,
 *   or when someone taps Sync now, and imports them the way the CSV import
 *   does: new households and people are added, blank details filled in, and
 *   nothing a family changed in CheckMate is overwritten. Each household and
 *   person is linked to its id there (sync_links), so a family without email
 *   or phone isn't added twice.
 * - **Send attendance back** (Breeze). Each activity can be paired with a
 *   Breeze event; once an hour, check-ins of linked people are added to the
 *   matching Breeze event on the same day (attendance.synced). Planning
 *   Center's Check-Ins API doesn't take check-ins from other systems, so for
 *   Planning Center the workspace's attendance download stays the way to
 *   move attendance.
 *
 * Keys are kept in a site option, never shown again after saving, and sent
 * only to the provider's own address.
 *
 * @package CheckMate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding each workspace's sync settings. */
define( 'CHKM_SYNC_OPTION', 'chkm_sync_settings' );

/** Most people read in one sync (a safety stop). */
define( 'CHKM_SYNC_MAX_PEOPLE', 20000 );

/**
 * Providers and their names.
 *
 * @return array<string, string>
 */
function chkm_sync_providers() {
	return array(
		'pco'    => 'Planning Center',
		'breeze' => 'Breeze',
	);
}

/**
 * A workspace's sync settings, with defaults.
 *
 * @param int $workspace_id Workspace id.
 * @return array
 */
function chkm_sync_settings( $workspace_id ) {
	$all  = get_option( CHKM_SYNC_OPTION, array() );
	$mine = is_array( $all ) && isset( $all[ (int) $workspace_id ] ) && is_array( $all[ (int) $workspace_id ] ) ? $all[ (int) $workspace_id ] : array();
	return array_merge(
		array(
			'provider'    => '',
			'pco_id'      => '',
			'pco_secret'  => '',
			'breeze_sub'  => '',
			'breeze_key'  => '',
			'families'    => true,
			'attendance'  => false,
			'event_map'   => array(),
			'since'       => '',
			'last_run'    => '',
			'last_result' => array(),
			'last_error'  => '',
		),
		$mine
	);
}

/**
 * Save a workspace's sync settings (merged into what is there).
 *
 * @param int   $workspace_id Workspace id.
 * @param array $changes      Keys to change.
 */
function chkm_sync_save_settings( $workspace_id, array $changes ) {
	$all = get_option( CHKM_SYNC_OPTION, array() );
	$all = is_array( $all ) ? $all : array();

	$all[ (int) $workspace_id ] = array_merge( chkm_sync_settings( $workspace_id ), $changes );
	update_option( CHKM_SYNC_OPTION, $all, false );
}

/**
 * Whether a workspace's sync has what it needs to connect.
 *
 * @param array $s Settings.
 * @return bool
 */
function chkm_sync_connected( array $s ) {
	if ( 'pco' === $s['provider'] ) {
		return '' !== $s['pco_id'] && '' !== $s['pco_secret'];
	}
	if ( 'breeze' === $s['provider'] ) {
		return '' !== $s['breeze_sub'] && '' !== $s['breeze_key'];
	}
	return false;
}

/**
 * A Breeze subdomain as typed ("grace", "grace.breezechms.com", a full URL).
 *
 * @param string $value Typed value.
 * @return string '' when it isn't one.
 */
function chkm_sync_breeze_subdomain( $value ) {
	$value = strtolower( trim( (string) $value ) );
	$value = preg_replace( '#^https?://#', '', $value );
	$value = preg_replace( '#\.breezechms\.com.*$#', '', $value );
	return preg_match( '/^[a-z0-9][a-z0-9-]{0,62}$/', $value ) ? $value : '';
}

/**
 * GET a provider URL and decode its JSON.
 *
 * @param string $url        URL.
 * @param array  $headers    Headers.
 * @param bool   $need_array False for an answer that is a plain true or false
 *                           (Breeze's attendance add): false becomes an error.
 * @return array|WP_Error
 */
function chkm_sync_get_json( $url, array $headers, $need_array = true ) {
	$response = wp_remote_get(
		$url,
		array(
			'timeout' => 30,
			'headers' => array_merge( array( 'User-Agent' => 'CheckMate WordPress plugin' ), $headers ),
		)
	);
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( 401 === $code || 403 === $code ) {
		return new WP_Error( 'chkm_sync_auth', __( 'The key was refused. Check it and save it again.', 'checkmate-checkin' ) );
	}
	if ( $code < 200 || $code >= 300 ) {
		/* translators: %d: HTTP status */
		return new WP_Error( 'chkm_sync_http', sprintf( __( 'The service answered with an error (%d). Try again later.', 'checkmate-checkin' ), $code ) );
	}
	$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	if ( ! $need_array && ! is_array( $data ) ) {
		return $data ? array( 'ok' => $data ) : new WP_Error( 'chkm_sync_refused', __( 'The service did not accept it.', 'checkmate-checkin' ) );
	}
	if ( ! is_array( $data ) ) {
		return new WP_Error( 'chkm_sync_json', __( 'The service sent something CheckMate could not read.', 'checkmate-checkin' ) );
	}
	return $data;
}

/**
 * People from Planning Center, active only, with their households, emails
 * and phone numbers.
 *
 * @param array $s Settings.
 * @return array[]|WP_Error Each: id, family, family_name, first, last, child, birthdate, grade, email, phone.
 */
function chkm_sync_fetch_pco( array $s ) {
	$auth   = array( 'Authorization' => 'Basic ' . base64_encode( $s['pco_id'] . ':' . $s['pco_secret'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
	$url    = 'https://api.planningcenteronline.com/people/v2/people?per_page=100&where[status]=active&include=households,emails,phone_numbers';
	$people = array();
	for ( $pages = 0; $url && $pages < CHKM_SYNC_MAX_PEOPLE / 100; $pages++ ) {
		$data = chkm_sync_get_json( $url, $auth );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$people = array_merge( $people, chkm_sync_parse_pco_page( $data ) );
		$next   = (string) ( $data['links']['next'] ?? '' );
		$url    = 0 === strpos( $next, 'https://api.planningcenteronline.com/' ) ? $next : '';
	}
	return $people;
}

/**
 * The people of one page of Planning Center's people list (JSON:API).
 *
 * @param array $data Decoded page.
 * @return array[]
 */
function chkm_sync_parse_pco_page( array $data ) {
	$included = array();
	foreach ( (array) ( $data['included'] ?? array() ) as $item ) {
		if ( is_array( $item ) && isset( $item['type'], $item['id'] ) ) {
			$included[ $item['type'] . ':' . $item['id'] ] = (array) ( $item['attributes'] ?? array() );
		}
	}
	$pick = function ( $rel, $type, $field ) use ( $included ) {
		$first = '';
		foreach ( (array) ( $rel['data'] ?? array() ) as $ref ) {
			$attrs = $included[ $type . ':' . ( $ref['id'] ?? '' ) ] ?? null;
			if ( ! $attrs || '' === (string) ( $attrs[ $field ] ?? '' ) ) {
				continue;
			}
			if ( ! empty( $attrs['primary'] ) ) {
				return (string) $attrs[ $field ];
			}
			$first = '' === $first ? (string) $attrs[ $field ] : $first;
		}
		return $first;
	};
	$out  = array();
	foreach ( (array) ( $data['data'] ?? array() ) as $person ) {
		if ( ! is_array( $person ) || 'Person' !== ( $person['type'] ?? '' ) ) {
			continue;
		}
		$a     = (array) ( $person['attributes'] ?? array() );
		$rels  = (array) ( $person['relationships'] ?? array() );
		$homes = (array) ( $rels['households']['data'] ?? array() );
		$home  = $homes ? (string) ( $homes[0]['id'] ?? '' ) : '';
		$out[] = array(
			'id'          => (string) ( $person['id'] ?? '' ),
			'family'      => '' !== $home ? 'h' . $home : 'p' . ( $person['id'] ?? '' ),
			'family_name' => '' !== $home ? (string) ( $included[ 'Household:' . $home ]['name'] ?? '' ) : '',
			'first'       => (string) ( $a['first_name'] ?? '' ),
			'last'        => (string) ( $a['last_name'] ?? '' ),
			'child'       => ! empty( $a['child'] ),
			'birthdate'   => (string) ( $a['birthdate'] ?? '' ),
			'grade'       => isset( $a['grade'] ) && null !== $a['grade'] ? (string) $a['grade'] : '',
			'email'       => $pick( $rels['emails'] ?? array(), 'Email', 'address' ),
			'phone'       => $pick( $rels['phone_numbers'] ?? array(), 'PhoneNumber', 'number' ),
		);
	}
	return $out;
}

/**
 * People from Breeze.
 *
 * @param array $s Settings.
 * @return array[]|WP_Error As chkm_sync_fetch_pco().
 */
function chkm_sync_fetch_breeze( array $s ) {
	$base   = 'https://' . $s['breeze_sub'] . '.breezechms.com/api/';
	$auth   = array( 'Api-Key' => $s['breeze_key'] );
	$people = array();
	for ( $offset = 0; $offset < CHKM_SYNC_MAX_PEOPLE; $offset += 100 ) {
		$data = chkm_sync_get_json( $base . 'people?details=1&limit=100&offset=' . $offset, $auth );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$people = array_merge( $people, chkm_sync_parse_breeze_people( $data ) );
		if ( count( $data ) < 100 ) {
			break;
		}
	}
	return $people;
}

/**
 * Find values in Breeze's details, which keep fields under numeric ids:
 * the first value of a key, or the first address/number in a list.
 *
 * @param mixed  $tree Details.
 * @param string $key  Key to find.
 * @return string
 */
function chkm_sync_breeze_find( $tree, $key ) {
	if ( ! is_array( $tree ) ) {
		return '';
	}
	if ( isset( $tree[ $key ] ) && is_scalar( $tree[ $key ] ) && '' !== (string) $tree[ $key ] ) {
		return (string) $tree[ $key ];
	}
	foreach ( $tree as $value ) {
		$found = chkm_sync_breeze_find( $value, $key );
		if ( '' !== $found ) {
			return $found;
		}
	}
	return '';
}

/**
 * The people of one page of Breeze's people list.
 *
 * @param array $data Decoded page: a list of people.
 * @return array[]
 */
function chkm_sync_parse_breeze_people( array $data ) {
	$out = array();
	foreach ( $data as $person ) {
		if ( ! is_array( $person ) || empty( $person['id'] ) ) {
			continue;
		}
		$id     = (string) $person['id'];
		$family = '';
		$role   = '';
		foreach ( (array) ( $person['family'] ?? array() ) as $member ) {
			if ( is_array( $member ) && '' === $family && ! empty( $member['family_id'] ) ) {
				$family = (string) $member['family_id'];
			}
			if ( is_array( $member ) && (string) ( $member['person_id'] ?? '' ) === $id ) {
				$role = strtolower( (string) ( $member['role_name'] ?? '' ) );
			}
		}
		$details = $person['details'] ?? array();
		$birth   = chkm_sync_breeze_find( $details, 'birthdate' );
		$out[]   = array(
			'id'          => $id,
			'family'      => '' !== $family ? 'f' . $family : 'p' . $id,
			'family_name' => '',
			'first'       => (string) ( $person['force_first_name'] ?? $person['first_name'] ?? '' ),
			'last'        => (string) ( $person['last_name'] ?? '' ),
			'child'       => false !== strpos( $role, 'child' ),
			'birthdate'   => $birth,
			'grade'       => chkm_sync_breeze_find( $details, 'grade' ),
			'email'       => chkm_sync_breeze_find( $details, 'address' ),
			'phone'       => chkm_sync_breeze_find( $details, 'phone_number' ),
		);
	}
	return $out;
}

/**
 * Turn people from a provider into an import plan (chkm_import_plan()'s
 * shape), one family per household there, each with its external ids.
 *
 * @param array[] $people From a fetch.
 * @param string  $today  Y-m-d.
 * @return array{families: array[], skipped: array}
 */
function chkm_sync_plan( array $people, $today ) {
	$families = array();
	foreach ( $people as $p ) {
		$first = trim( (string) $p['first'] );
		if ( '' === $first ) {
			continue;
		}
		$last  = trim( (string) $p['last'] );
		$birth = '' !== (string) $p['birthdate'] ? chkm_import_parse_date( (string) $p['birthdate'], $today ) : null;
		$grade = '' !== (string) $p['grade'] ? chkm_import_parse_grade( (string) $p['grade'] ) : null;
		$type  = $p['child'] ? 'child' : chkm_import_member_type( '', '', $birth, $grade, $today );
		$key   = (string) $p['family'];
		if ( ! isset( $families[ $key ] ) ) {
			$families[ $key ] = array(
				'ext'     => $key,
				'name'    => (string) $p['family_name'],
				'email'   => '',
				'phone'   => '',
				'people'  => array(),
				'pickups' => array(),
				'rows'    => array(),
				'last'    => '',
			);
		}
		$family =& $families[ $key ];
		$email  = strtolower( trim( (string) $p['email'] ) );
		if ( is_email( $email ) && ( '' === $family['email'] || 'adult' === $type ) && ( '' === $family['email'] || empty( $family['email_adult'] ) ) ) {
			$family['email']       = $email;
			$family['email_adult'] = 'adult' === $type;
		}
		$phone = chkm_normalize_phone( (string) $p['phone'] );
		if ( '' !== $phone && ( '' === $family['phone'] || ( 'adult' === $type && empty( $family['phone_adult'] ) ) ) ) {
			$family['phone']       = $phone;
			$family['phone_adult'] = 'adult' === $type;
		}
		if ( '' === $family['last'] || 'adult' === $type ) {
			$family['last'] = '' !== $last ? $last : $family['last'];
		}
		$family['people'][] = array(
			'ext'         => (string) $p['id'],
			'first_name'  => mb_substr( $first, 0, 100 ),
			'last_name'   => mb_substr( $last, 0, 100 ),
			'member_type' => $type,
			'birthdate'   => $birth,
			'grade'       => $grade,
			'alerts'      => '',
			'notes'       => '',
		);
		unset( $family );
	}
	$out = array();
	foreach ( $families as $family ) {
		if ( '' === $family['name'] ) {
			/* translators: %s: family name */
			$family['name'] = sprintf( __( '%s family', 'checkmate-checkin' ), '' !== $family['last'] ? $family['last'] : $family['people'][0]['first_name'] );
		}
		$family['name'] = mb_substr( $family['name'], 0, 191 );
		unset( $family['email_adult'], $family['phone_adult'], $family['last'] );
		$out[] = $family;
	}
	return array(
		'families' => $out,
		'skipped'  => array(),
	);
}

/**
 * Our id linked to an id there.
 *
 * @param int    $workspace_id Workspace id.
 * @param string $source       pco or breeze.
 * @param string $kind         household or person.
 * @param string $external_id  The id there.
 * @return object|null Link row.
 */
function chkm_sync_link( $workspace_id, $source, $kind, $external_id ) {
	global $wpdb;
	$table = chkm_table( 'sync_links' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE workspace_id = %d AND source = %s AND kind = %s AND external_id = %s", absint( $workspace_id ), $source, $kind, (string) $external_id ) );
}

/**
 * Link our household or person to its id there.
 *
 * @param int      $workspace_id Workspace id.
 * @param string   $source       pco or breeze.
 * @param string   $kind         household or person.
 * @param string   $external_id  The id there.
 * @param int      $household_id Household.
 * @param int|null $member_id    Member, for a person.
 */
function chkm_sync_set_link( $workspace_id, $source, $kind, $external_id, $household_id, $member_id = null ) {
	global $wpdb;
	$table = chkm_table( 'sync_links' );
	$now   = current_time( 'mysql', true );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (workspace_id, source, kind, external_id, household_id, member_id, synced_at) VALUES (%d, %s, %s, %s, %d, %d, %s) ON DUPLICATE KEY UPDATE household_id = VALUES(household_id), member_id = VALUES(member_id), synced_at = VALUES(synced_at)", absint( $workspace_id ), $source, $kind, mb_substr( (string) $external_id, 0, 64 ), absint( $household_id ), absint( (int) $member_id ), $now ) );
}

/**
 * Bring a workspace's families in from its provider now.
 *
 * @param int $workspace_id Workspace id.
 * @return array|WP_Error Totals of chkm_import_run().
 */
function chkm_sync_families( $workspace_id ) {
	$s = chkm_sync_settings( $workspace_id );
	if ( ! chkm_sync_connected( $s ) ) {
		return new WP_Error( 'chkm_sync_off', __( 'Connect Planning Center or Breeze first.', 'checkmate-checkin' ) );
	}
	$people = 'pco' === $s['provider'] ? chkm_sync_fetch_pco( $s ) : chkm_sync_fetch_breeze( $s );
	if ( is_wp_error( $people ) ) {
		chkm_sync_save_settings(
			$workspace_id,
			array(
				'last_run'   => current_time( 'mysql', true ),
				'last_error' => $people->get_error_message(),
			)
		);
		return $people;
	}
	$source = $s['provider'];
	$plan   = chkm_sync_plan( $people, chkm_site_today() );
	foreach ( $plan['families'] as $i => $family ) {
		$link = chkm_sync_link( $workspace_id, $source, 'household', $family['ext'] );
		if ( $link && chkm_get_household( (int) $link->household_id ) ) {
			$plan['families'][ $i ]['household_id'] = (int) $link->household_id;
		}
	}
	$ids   = array();
	$stats = chkm_import_run( $plan, $workspace_id, $ids );
	foreach ( $plan['families'] as $i => $family ) {
		if ( empty( $ids[ $i ] ) ) {
			continue;
		}
		$hid = (int) $ids[ $i ];
		chkm_sync_set_link( $workspace_id, $source, 'household', $family['ext'], $hid );
		$members = array();
		foreach ( chkm_get_household_members( $hid ) as $member ) {
			$members[ strtolower( $member->first_name . ' ' . $member->last_name ) ] = (int) $member->id;
		}
		foreach ( $family['people'] as $person ) {
			$who = strtolower( sanitize_text_field( $person['first_name'] ) . ' ' . sanitize_text_field( $person['last_name'] ) );
			if ( isset( $members[ $who ] ) ) {
				chkm_sync_set_link( $workspace_id, $source, 'person', $person['ext'], $hid, $members[ $who ] );
			}
		}
	}
	$stats['read'] = count( $people );
	chkm_sync_save_settings(
		$workspace_id,
		array(
			'last_run'    => current_time( 'mysql', true ),
			'last_result' => $stats,
			'last_error'  => '',
		)
	);
	return $stats;
}

/**
 * Breeze events to pair activities with: those meeting from 30 days ago to
 * 60 days ahead, one entry per event (not per date).
 *
 * @param array $s Settings.
 * @return array<string, string>|WP_Error Breeze event id => name.
 */
function chkm_sync_breeze_events( array $s ) {
	$cache = 'chkm_breeze_events_' . md5( $s['breeze_sub'] . $s['breeze_key'] );
	$have  = get_transient( $cache );
	if ( is_array( $have ) ) {
		return $have;
	}
	$today = chkm_site_today();
	$data  = chkm_sync_get_json( 'https://' . $s['breeze_sub'] . '.breezechms.com/api/events?start=' . chkm_add_days( $today, -30 ) . '&end=' . chkm_add_days( $today, 60 ), array( 'Api-Key' => $s['breeze_key'] ) );
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	$out = array();
	foreach ( $data as $instance ) {
		if ( is_array( $instance ) && ! empty( $instance['event_id'] ) ) {
			$out[ (string) $instance['event_id'] ] = (string) ( $instance['name'] ?? $instance['event_id'] );
		}
	}
	asort( $out );
	set_transient( $cache, $out, 10 * MINUTE_IN_SECONDS );
	return $out;
}

/**
 * Send a workspace's new check-ins to Breeze: each check-in of a linked
 * person at an activity paired with a Breeze event is added to that event on
 * the session's day. Marks each check-in sent, skipped (nobody to send it to)
 * or failed (tried again next time, up to a week old).
 *
 * @param int $workspace_id Workspace id.
 * @return array{sent: int, skipped: int, failed: int}|WP_Error
 */
function chkm_sync_send_attendance( $workspace_id ) {
	global $wpdb;
	$s    = chkm_sync_settings( $workspace_id );
	$done = array(
		'sent'    => 0,
		'skipped' => 0,
		'failed'  => 0,
	);
	if ( 'breeze' !== $s['provider'] || ! chkm_sync_connected( $s ) || empty( $s['attendance'] ) || ! $s['event_map'] ) {
		return $done;
	}
	$att    = chkm_table( 'attendance' );
	$links  = chkm_table( 'sync_links' );
	$events = implode( ',', array_map( 'absint', array_keys( $s['event_map'] ) ) );
	$since  = chkm_is_ymd( (string) $s['since'] ) ? max( (string) $s['since'], chkm_add_days( chkm_site_today(), -7 ) ) : chkm_add_days( chkm_site_today(), -7 );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names from chkm_table(); $events holds integers only.
	$rows = (array) $wpdb->get_results(
		$wpdb->prepare(
			"SELECT a.id, a.event_id, a.session_date, l.external_id FROM {$att} a LEFT JOIN {$links} l ON l.workspace_id = a.workspace_id AND l.source = 'breeze' AND l.kind = 'person' AND l.member_id = a.member_id
			WHERE a.workspace_id = %d AND a.action = 'check_in' AND a.event_id IN ({$events}) AND a.synced IN ('', 'failed') AND a.session_date >= %s ORDER BY a.id ASC LIMIT 500",
			absint( $workspace_id ),
			$since
		)
	);
	// phpcs:enable
	$instances = array();
	$base      = 'https://' . $s['breeze_sub'] . '.breezechms.com/api/';
	$auth      = array( 'Api-Key' => $s['breeze_key'] );
	foreach ( $rows as $row ) {
		$series = (string) ( $s['event_map'][ (int) $row->event_id ] ?? '' );
		if ( '' === $series || empty( $row->external_id ) ) {
			$wpdb->update( $att, array( 'synced' => 'skipped' ), array( 'id' => (int) $row->id ) );
			++$done['skipped'];
			continue;
		}
		$key = $series . '|' . $row->session_date;
		if ( ! array_key_exists( $key, $instances ) ) {
			$instances[ $key ] = '';
			$list              = chkm_sync_get_json( $base . 'events?start=' . $row->session_date . '&end=' . $row->session_date, $auth );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			foreach ( $list as $instance ) {
				if ( is_array( $instance ) && (string) ( $instance['event_id'] ?? '' ) === $series ) {
					$instances[ $key ] = (string) ( $instance['id'] ?? '' );
					break;
				}
			}
		}
		if ( '' === $instances[ $key ] ) {
			// No Breeze event that day: nothing to add it to.
			$wpdb->update( $att, array( 'synced' => 'skipped' ), array( 'id' => (int) $row->id ) );
			++$done['skipped'];
			continue;
		}
		$added = chkm_sync_get_json( $base . 'events/attendance/add?person_id=' . rawurlencode( (string) $row->external_id ) . '&instance_id=' . rawurlencode( $instances[ $key ] ) . '&direction=in', $auth, false );
		$state = is_wp_error( $added ) ? 'failed' : 'sent';
		$wpdb->update( $att, array( 'synced' => $state ), array( 'id' => (int) $row->id ) );
		++$done[ 'sent' === $state ? 'sent' : 'failed' ];
	}
	return $done;
}

add_action( 'init', 'chkm_schedule_sync' );
/** Daily family sync and hourly attendance sending. */
function chkm_schedule_sync() {
	if ( ! wp_next_scheduled( 'chkm_sync_daily' ) ) {
		wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', 'chkm_sync_daily' );
	}
	if ( ! wp_next_scheduled( 'chkm_sync_hourly' ) ) {
		wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'hourly', 'chkm_sync_hourly' );
	}
}

/**
 * Run something for each workspace with sync set up, as its owner (so the
 * import sees the families the owner sees, and the Log says who).
 *
 * @param callable $callback Called with the workspace id and settings.
 */
function chkm_sync_each_workspace( $callback ) {
	$all = get_option( CHKM_SYNC_OPTION, array() );
	if ( ! is_array( $all ) ) {
		return;
	}
	$me = get_current_user_id();
	foreach ( array_keys( $all ) as $ws_id ) {
		$ws = chkm_get_workspace( (int) $ws_id );
		$s  = chkm_sync_settings( (int) $ws_id );
		if ( ! $ws || 'active' !== (string) $ws->status || ! empty( $ws->is_practice ) || ! chkm_sync_connected( $s ) ) {
			continue;
		}
		wp_set_current_user( (int) $ws->owner_id );
		$callback( (int) $ws_id, $s );
	}
	wp_set_current_user( $me );
}

add_action( 'chkm_sync_daily', 'chkm_run_daily_sync' );
/** Bring families in for every workspace that asked for it. */
function chkm_run_daily_sync() {
	chkm_sync_each_workspace(
		function ( $ws_id, $s ) {
			if ( ! empty( $s['families'] ) ) {
				chkm_sync_families( $ws_id );
			}
		}
	);
}

add_action( 'chkm_sync_hourly', 'chkm_run_hourly_sync' );
/** Send attendance for every workspace that asked for it. */
function chkm_run_hourly_sync() {
	chkm_sync_each_workspace(
		function ( $ws_id, $s ) {
			if ( ! empty( $s['attendance'] ) ) {
				chkm_sync_send_attendance( $ws_id );
			}
		}
	);
}

/**
 * The sync section of the workspace's Import tab.
 *
 * @param object $ws Workspace row.
 */
function chkm_render_sync_section( $ws ) {
	$s         = chkm_sync_settings( (int) $ws->id );
	$connected = chkm_sync_connected( $s );
	$tz        = chkm_site_timezone();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a notice.
	$note     = isset( $_GET['chkm_sync'] ) ? sanitize_key( wp_unslash( $_GET['chkm_sync'] ) ) : '';
	$back     = remove_query_arg( 'chkm_sync' );
	$fields   = function ( $op ) use ( $ws, $back ) {
		echo '<input type="hidden" name="action" value="chkm_sync">';
		echo '<input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
		echo '<input type="hidden" name="workspace_id" value="' . (int) $ws->id . '">';
		echo '<input type="hidden" name="back" value="' . esc_attr( $back ) . '">';
		wp_nonce_field( 'chkm_sync_' . (int) $ws->id );
	};
	$events   = $connected && 'breeze' === $s['provider'] ? chkm_get_events( array( 'workspace_ids' => array( (int) $ws->id ) ) ) : array();
	$b_events = $events ? chkm_sync_breeze_events( $s ) : array();
	?>
	<h2 id="chkm-sync"><?php esc_html_e( 'Sync with Planning Center or Breeze', 'checkmate-checkin' ); ?></h2>
	<p><?php esc_html_e( 'Keep this workspace\'s families up to date from your church database: once a day, or now. New families and people are added and blank details filled in; nothing a family changed here is overwritten.', 'checkmate-checkin' ); ?></p>
	<?php if ( 'saved' === $note ) : ?>
		<div class="notice notice-success inline"><p><?php esc_html_e( 'Saved.', 'checkmate-checkin' ); ?></p></div>
	<?php elseif ( 'ran' === $note && '' === $s['last_error'] ) : ?>
		<div class="notice notice-success inline"><p><?php esc_html_e( 'Sync finished.', 'checkmate-checkin' ); ?></p></div>
	<?php endif; ?>
	<?php if ( '' !== $s['last_error'] ) : ?>
		<div class="notice notice-error inline"><p>
			<?php
			/* translators: %s: error */
			echo esc_html( sprintf( __( 'The last sync failed: %s', 'checkmate-checkin' ), $s['last_error'] ) );
			?>
		</p></div>
	<?php endif; ?>
	<?php if ( '' !== $s['last_run'] && $s['last_result'] ) : ?>
		<p class="description">
			<?php
			$r = $s['last_result'];
			/* translators: 1: date and time, 2: people read, 3: new households, 4: households updated, 5: people added */
			echo esc_html( sprintf( __( 'Last sync %1$s: %2$d people read, %3$d new households, %4$d updated, %5$d people added.', 'checkmate-checkin' ), chkm_format_utc( $s['last_run'], $tz, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ), (int) ( $r['read'] ?? 0 ), (int) ( $r['created'] ?? 0 ), (int) ( $r['updated'] ?? 0 ), (int) ( $r['people'] ?? 0 ) ) );
			?>
		</p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-sync-form">
		<?php $fields( 'save' ); ?>
		<p>
			<label><input type="radio" name="provider" value=""<?php checked( '', $s['provider'] ); ?>> <?php esc_html_e( 'Off', 'checkmate-checkin' ); ?></label>
			<?php foreach ( chkm_sync_providers() as $key => $label ) : ?>
				<label><input type="radio" name="provider" value="<?php echo esc_attr( $key ); ?>"<?php checked( $key, $s['provider'] ); ?>> <?php echo esc_html( $label ); ?></label>
			<?php endforeach; ?>
		</p>
		<fieldset class="chkm-sync-pco">
			<legend><?php esc_html_e( 'Planning Center', 'checkmate-checkin' ); ?></legend>
			<p class="description"><?php esc_html_e( 'Make a personal access token at api.planningcenteronline.com/oauth/applications (signed in as someone who may see People), then paste its Application ID and Secret.', 'checkmate-checkin' ); ?></p>
			<p><label><?php esc_html_e( 'Application ID', 'checkmate-checkin' ); ?> <input type="text" name="pco_id" autocomplete="off" value="<?php echo esc_attr( $s['pco_id'] ); ?>"></label></p>
			<p><label><?php esc_html_e( 'Secret', 'checkmate-checkin' ); ?> <input type="password" name="pco_secret" autocomplete="new-password" placeholder="<?php echo '' !== $s['pco_secret'] ? esc_attr__( 'Saved. Type to replace it.', 'checkmate-checkin' ) : ''; ?>"></label></p>
		</fieldset>
		<fieldset class="chkm-sync-breeze">
			<legend><?php esc_html_e( 'Breeze', 'checkmate-checkin' ); ?></legend>
			<p class="description"><?php esc_html_e( 'Your Breeze address (yourchurch.breezechms.com) and the API key the account owner finds under Manage Account → API Key.', 'checkmate-checkin' ); ?></p>
			<p><label><?php esc_html_e( 'Breeze address', 'checkmate-checkin' ); ?> <input type="text" name="breeze_sub" value="<?php echo esc_attr( '' !== $s['breeze_sub'] ? $s['breeze_sub'] . '.breezechms.com' : '' ); ?>" placeholder="yourchurch.breezechms.com"></label></p>
			<p><label><?php esc_html_e( 'API key', 'checkmate-checkin' ); ?> <input type="password" name="breeze_key" autocomplete="new-password" placeholder="<?php echo '' !== $s['breeze_key'] ? esc_attr__( 'Saved. Type to replace it.', 'checkmate-checkin' ) : ''; ?>"></label></p>
		</fieldset>
		<p><label class="chkm-check"><input type="checkbox" name="families" value="1"<?php checked( ! empty( $s['families'] ) ); ?>> <?php esc_html_e( 'Bring families in every day', 'checkmate-checkin' ); ?></label></p>
		<p><label class="chkm-check"><input type="checkbox" name="attendance" value="1"<?php checked( ! empty( $s['attendance'] ) ); ?>> <?php esc_html_e( 'Send check-ins back (Breeze), every hour', 'checkmate-checkin' ); ?></label>
			<br><span class="description"><?php esc_html_e( 'Planning Center does not accept check-ins from other systems; use the attendance download there.', 'checkmate-checkin' ); ?></span></p>
		<?php if ( $events ) : ?>
			<?php if ( is_wp_error( $b_events ) ) : ?>
				<p class="description"><?php echo esc_html( $b_events->get_error_message() ); ?></p>
			<?php else : ?>
				<table class="widefat striped chkm-sync-events">
					<thead><tr><th><?php esc_html_e( 'Activity', 'checkmate-checkin' ); ?></th><th><?php esc_html_e( 'Breeze event', 'checkmate-checkin' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $events as $event ) : ?>
						<tr>
							<td><?php echo esc_html( $event->title ); ?></td>
							<td>
								<select name="event_map[<?php echo (int) $event->id; ?>]">
									<option value=""><?php esc_html_e( 'Don\'t send', 'checkmate-checkin' ); ?></option>
									<?php foreach ( $b_events as $bid => $bname ) : ?>
										<option value="<?php echo esc_attr( $bid ); ?>"<?php selected( (string) ( $s['event_map'][ (int) $event->id ] ?? '' ), (string) $bid ); ?>><?php echo esc_html( $bname ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		<?php endif; ?>
		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'checkmate-checkin' ); ?></button></p>
	</form>
	<?php if ( $connected ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php $fields( 'now' ); ?>
			<p><button type="submit" class="button"><?php esc_html_e( 'Sync now', 'checkmate-checkin' ); ?></button></p>
		</form>
	<?php endif; ?>
	<?php
}

add_action( 'admin_post_chkm_sync', 'chkm_handle_sync' );
/** Form handler: save the sync settings, or sync now. */
function chkm_handle_sync() {
	$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked below.
	$ws   = chkm_get_workspace( absint( $post['workspace_id'] ?? 0 ) );
	check_admin_referer( 'chkm_sync_' . ( $ws ? (int) $ws->id : 0 ) );
	if ( ! $ws || ! chkm_may_import_families( $ws ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$back = is_scalar( $post['back'] ?? null ) ? (string) $post['back'] : '';
	$back = wp_validate_redirect( $back, wp_get_referer() ? wp_get_referer() : admin_url() );
	if ( 'now' === ( $post['op'] ?? '' ) ) {
		$result = chkm_sync_families( (int) $ws->id );
		if ( ! is_wp_error( $result ) ) {
			chkm_sync_send_attendance( (int) $ws->id );
		}
		wp_safe_redirect( add_query_arg( 'chkm_sync', 'ran', $back ) . '#chkm-sync' );
		exit;
	}
	$s        = chkm_sync_settings( (int) $ws->id );
	$provider = is_scalar( $post['provider'] ?? null ) && isset( chkm_sync_providers()[ (string) $post['provider'] ] ) ? (string) $post['provider'] : '';
	$changes  = array(
		'provider'   => $provider,
		'pco_id'     => is_scalar( $post['pco_id'] ?? null ) ? sanitize_text_field( (string) $post['pco_id'] ) : '',
		'breeze_sub' => chkm_sync_breeze_subdomain( is_scalar( $post['breeze_sub'] ?? null ) ? (string) $post['breeze_sub'] : '' ),
		'families'   => ! empty( $post['families'] ),
		'attendance' => ! empty( $post['attendance'] ),
		'last_error' => '',
	);
	foreach ( array( 'pco_secret', 'breeze_key' ) as $secret ) {
		$typed = is_scalar( $post[ $secret ] ?? null ) ? trim( (string) $post[ $secret ] ) : '';
		if ( '' !== $typed ) {
			$changes[ $secret ] = sanitize_text_field( $typed );
		}
	}
	if ( is_array( $post['event_map'] ?? null ) ) {
		$map = array();
		foreach ( $post['event_map'] as $event_id => $series ) {
			$event = chkm_get_event( absint( $event_id ) );
			if ( $event && (int) $event->workspace_id === (int) $ws->id && is_scalar( $series ) && preg_match( '/^[0-9]{1,20}$/', (string) $series ) ) {
				$map[ (int) $event->id ] = (string) $series;
			}
		}
		$changes['event_map'] = $map;
	}
	if ( $changes['attendance'] && empty( $s['attendance'] ) ) {
		// Only check-ins from now on are sent, never the past.
		$changes['since'] = chkm_site_today();
	}
	chkm_sync_save_settings( (int) $ws->id, $changes );
	chkm_log(
		'sync_settings_saved',
		(int) $ws->id,
		'workspace',
		(int) $ws->id,
		array(
			'provider'   => $provider,
			'families'   => $changes['families'],
			'attendance' => $changes['attendance'],
		)
	);
	wp_safe_redirect( add_query_arg( 'chkm_sync', 'saved', $back ) . '#chkm-sync' );
	exit;
}
