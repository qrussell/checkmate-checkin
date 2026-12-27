<?php
/**
 * Offline check-in: a station keeps working while the site cannot be reached,
 * and sends what it did when the connection comes back.
 *
 * The rules (docs/ROADMAP.md, "Offline check-in"):
 *
 * - Off by default. An Administrator switches it on under CheckMate →
 *   Settings, where a warning says personal details will be kept on devices.
 * - The site decides what a device may download. Only stations, and people
 *   who run a check-in station for the activity (run_station), get a check-in
 *   list, and only for one activity's session today. A member's phone gets
 *   nothing: never a list, never another family.
 * - The list holds what check-in needs: household names and a hash of their
 *   codes, first and last names, child or adult, and for staff the alerts and
 *   who may not pick up. Private notes, phones and emails are never sent.
 * - The device keeps it encrypted (assets/offline.js), for the whole session,
 *   so check-in stays fast. It is deleted when the session's day is over,
 *   when the device signs out, and after the number of days set here.
 * - Check-ins done offline are kept, encrypted, until the site confirms them,
 *   then deleted. Each has a reference so sending it twice records it once.
 *
 * Every list downloaded is written to the workspace's log.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Most offline check-ins and check-outs one sync may send. */
define( 'CHKM_OFFLINE_SYNC_MAX', 500 );

/** PBKDF2 rounds for the codes in an offline list. */
define( 'CHKM_OFFLINE_HASH_ROUNDS', 10000 );

/**
 * Hex characters of each code hash kept in a list: 6, which is 24 bits. With
 * about 890 million possible codes, each hash fits some 50 codes, so even a
 * list that is decrypted and fully cracked only narrows a code down to a
 * guess among many (and wrong guesses are limited), while a code typed at a
 * station almost never matches the wrong family.
 */
define( 'CHKM_OFFLINE_HASH_HEX', 6 );

/**
 * Offline check-in settings.
 *
 * @return array{enabled: bool, days: int, alerts: bool}
 */
function chkm_offline_settings() {
	$saved = get_option( 'chkm_settings', array() );
	$saved = is_array( $saved ) ? $saved : array();
	return array(
		'enabled' => ! empty( $saved['offline'] ),
		'days'    => max( 1, min( 30, absint( $saved['offline_days'] ?? 7 ) ) ),
		'alerts'  => ! empty( $saved['offline_alerts'] ),
	);
}

/**
 * What this device may do offline for an activity, decided by the site.
 *
 * @param object|null $event Event row.
 * @return array{list: bool, staff: bool, check_out: bool}
 */
function chkm_offline_access( $event ) {
	$none = array(
		'list'      => false,
		'staff'     => false,
		'check_out' => false,
	);
	if ( ! $event || ! chkm_offline_settings()['enabled'] || 'open' !== $event->status || empty( $event->checkin_enabled ) ) {
		return $none;
	}
	$ws = chkm_event_workspace( $event );
	if ( ! $ws || chkm_workspace_is_closed( $ws ) || ! chkm_workspace_has_module( $ws, 'checkin' ) || ! chkm_event_meets_today( $event ) ) {
		return $none;
	}
	$station = chkm_acting_station();
	if ( $station ) {
		if ( ! chkm_station_covers_event( $station, $event ) ) {
			return $none;
		}
		$staff = chkm_station_can( $station, 'run_station', (int) $ws->id );
		return array(
			'list'      => true,
			'staff'     => $staff,
			'check_out' => $staff && chkm_station_can( $station, 'check_out', (int) $ws->id ),
		);
	}
	if ( ! is_user_logged_in() || ! chkm_can( 'run_station', (int) $ws->id ) ) {
		return $none;
	}
	return array(
		'list'      => true,
		'staff'     => true,
		'check_out' => chkm_can( 'check_out', (int) $ws->id ),
	);
}

/**
 * Activities this device may keep a list for today.
 *
 * @return object[]
 */
function chkm_offline_events_for_device() {
	if ( ! chkm_offline_settings()['enabled'] ) {
		return array();
	}
	$station = chkm_acting_station();
	if ( $station ) {
		$ids = array( (int) $station->workspace_id );
	} elseif ( is_user_logged_in() ) {
		$ids = chkm_workspace_ids_where( 'run_station' );
	} else {
		return array();
	}
	if ( ! $ids ) {
		return array();
	}
	$out = array();
	foreach ( chkm_get_events(
		array(
			'status'        => 'open',
			'workspace_ids' => $ids,
		)
	) as $event ) {
		if ( chkm_offline_access( $event )['list'] && chkm_checkin_is_open( $event ) ) {
			$out[] = $event;
		}
	}
	return $out;
}

/**
 * The hash a device compares a typed code with: PBKDF2-SHA256, shortened
 * (see CHKM_OFFLINE_HASH_HEX). Slow on purpose: a device hashes one typed
 * code at a time, someone trying every code hashes hundreds of millions.
 *
 * @param string $salt Salt of the list.
 * @param string $code Normalized code.
 * @return string
 */
function chkm_offline_hash( $salt, $code ) {
	return hash_pbkdf2( 'sha256', (string) $code, (string) $salt, CHKM_OFFLINE_HASH_ROUNDS, CHKM_OFFLINE_HASH_HEX );
}

/**
 * The salt of a workspace's lists today. It is new every day, so lists from
 * different days can't be matched up, and the same for every device on one
 * day, so each code is hashed once a day (chkm_offline_hash_cached()).
 *
 * @param int $workspace_id Workspace.
 * @return string
 */
function chkm_offline_salt( $workspace_id ) {
	$key  = 'chkm_offline_salt_' . (int) $workspace_id . '_' . chkm_site_today();
	$salt = get_transient( $key );
	if ( ! is_string( $salt ) || '' === $salt ) {
		$salt = wp_generate_password( 24, false, false );
		set_transient( $key, $salt, 2 * DAY_IN_SECONDS );
	}
	return $salt;
}

/**
 * chkm_offline_hash(), remembered for the day so the next device's list
 * is quick.
 *
 * @param string $salt Salt of the list.
 * @param string $code Normalized code.
 * @return string
 */
function chkm_offline_hash_cached( $salt, $code ) {
	$key = 'chkm_offline_h_' . md5( $salt );
	if ( ! isset( $GLOBALS['chkm_offline_hashes'][ $key ] ) ) {
		$saved                                  = get_transient( $key );
		$GLOBALS['chkm_offline_hashes'][ $key ] = is_array( $saved ) ? $saved : array();
	}
	$id = md5( $code );
	if ( ! isset( $GLOBALS['chkm_offline_hashes'][ $key ][ $id ] ) ) {
		$GLOBALS['chkm_offline_hashes'][ $key ][ $id ] = chkm_offline_hash( $salt, $code );
		$GLOBALS['chkm_offline_hashes_dirty'][ $key ]  = true;
	}
	return $GLOBALS['chkm_offline_hashes'][ $key ][ $id ];
}

/**
 * Save the hashes made while building a list.
 */
function chkm_offline_save_hashes() {
	foreach ( array_keys( $GLOBALS['chkm_offline_hashes_dirty'] ?? array() ) as $key ) {
		set_transient( $key, $GLOBALS['chkm_offline_hashes'][ $key ], 2 * DAY_IN_SECONDS );
	}
	$GLOBALS['chkm_offline_hashes_dirty'] = array();
}

/**
 * Households a workspace's check-in list holds: those who checked in to one
 * of its activities in the last year, or registered for this activity.
 *
 * @param object $event Event row.
 * @return int[]
 */
function chkm_offline_household_ids( $event ) {
	global $wpdb;
	$att   = chkm_table( 'attendance' );
	$since = gmdate( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT household_id FROM {$att} WHERE workspace_id = %d AND household_id IS NOT NULL AND created_at >= %s LIMIT 3000", (int) $event->workspace_id, $since ) );
	$reg = chkm_table( 'registrations' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$ids = array_merge( $ids, (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT household_id FROM {$reg} WHERE event_id = %d AND household_id IS NOT NULL AND status <> 'cancelled'", (int) $event->id ) ) );
	return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
}

/**
 * The check-in list for one activity's session today, for this device.
 *
 * @param object $event  Event row.
 * @param array  $access From chkm_offline_access().
 * @return array
 */
function chkm_offline_roster( $event, array $access ) {
	global $wpdb;
	$salt   = chkm_offline_salt( (int) $event->workspace_id );
	$today  = chkm_site_today();
	$grades = chkm_grades();
	$homes  = array();
	$ids    = chkm_offline_household_ids( $event );
	if ( $ids ) {
		$h   = chkm_table( 'households' );
		$m   = chkm_table( 'members' );
		$in  = implode( ',', $ids );
		$hhs = (array) $wpdb->get_results( "SELECT id, household_name, household_code, owner_user_id FROM {$h} WHERE id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- ids are integers.
		$mem = (array) $wpdb->get_results( "SELECT id, household_id, member_type, first_name, last_name, birthdate, grade, alerts FROM {$m} WHERE active = 1 AND household_id IN ({$in}) ORDER BY member_type DESC, first_name ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- ids are integers.
		$may = $access['staff'] ? chkm_offline_pickup_names( $hhs, $mem, (int) $event->workspace_id ) : array();
		foreach ( $hhs as $row ) {
			$homes[ (int) $row->id ] = array(
				'id'      => (int) $row->id,
				'h'       => chkm_offline_hash_cached( $salt, chkm_normalize_household_code( $row->household_code ) ),
				'name'    => (string) $row->household_name,
				'members' => array(),
				'blocked' => $may[ (int) $row->id ]['blocked'] ?? array(),
				// Staff devices: the names the family's pickup code works for.
				'may'     => $may[ (int) $row->id ]['may'] ?? array(),
				// On the pickup list, but only a coordinator may let them pick up.
				'ask'     => $may[ (int) $row->id ]['ask'] ?? array(),
			);
		}
		foreach ( $mem as $row ) {
			if ( ! isset( $homes[ (int) $row->household_id ] ) ) {
				continue;
			}
			$person = array(
				'id'   => (int) $row->id,
				'name' => chkm_person_name( $row->first_name, $row->last_name ),
				'type' => 'child' === $row->member_type ? 'child' : 'adult',
			);
			if ( $access['staff'] ) {
				$person['alerts'] = chkm_offline_settings()['alerts'] ? (string) $row->alerts : '';
				$person['grade']  = null !== $row->grade && '' !== $row->grade ? ( $grades[ (int) $row->grade ] ?? '' ) : '';
				$age              = $row->birthdate ? chkm_age_in_months( $row->birthdate, $today ) : null;
				$person['age']    = null === $age ? '' : (string) floor( $age / 12 );
			}
			$homes[ (int) $row->household_id ]['members'][] = $person;
		}
	}
	$open        = array();
	$limits      = $access['staff'] ? chkm_event_room_limits( $event ) : array();
	$rooms_by_id = array();
	foreach ( $access['staff'] ? chkm_event_rooms( $event ) : array() as $room ) {
		$rooms_by_id[ (int) $room->id ] = (string) $room->name;
	}
	$here   = chkm_get_open_checkins( (int) $event->id );
	$shares = $access['staff'] ? chkm_get_active_pickup_shares( (int) $event->id, $here ) : array();
	foreach ( $here as $row ) {
		$item = array(
			'id'     => (int) $row->id,
			'member' => (int) $row->member_id,
		);
		// Staff kept to some rooms get names and pickup details only for their rooms' children, as on Who's here.
		if ( $access['staff'] && chkm_room_limit_allows( $limits, (int) $row->room_id ) ) {
			$item['name']      = (string) $row->member_name;
			$item['household'] = (int) $row->household_id;
			$item['room']      = (string) ( $rooms_by_id[ (int) $row->room_id ] ?? '' );
			$item['p']         = '' !== (string) $row->pickup_code ? chkm_offline_hash_cached( $salt, chkm_normalize_pickup_code( $row->pickup_code ) ) : '';
			// Codes the family shared with someone by name: a hash, and the name to hand over to.
			$item['s'] = array();
			foreach ( $shares as $share ) {
				if ( chkm_pickup_share_covers( $share, $row ) ) {
					$item['s'][] = array(
						'h' => chkm_offline_hash_cached( $salt, chkm_normalize_pickup_code( $share->code ) ),
						'n' => (string) $share->name,
					);
				}
			}
			// The names its pickup code works for, shared ones included.
			$people    = chkm_checkin_pickup_people( $row, $shares );
			$item['v'] = array_values( wp_list_pluck( array_merge( $people['parents'], $people['pickup'] ), 'name' ) );
			$item['q'] = array_values( wp_list_pluck( $people['ask'], 'name' ) );
			$item['c'] = '' !== (string) $row->card_number ? chkm_offline_hash_cached( $salt, 'card:' . $row->card_number ) : '';
		}
		$open[] = $item;
	}
	return array(
		'event'     => array(
			'id'        => (int) $event->id,
			'title'     => (string) $event->title,
			'session'   => $today,
			// When the session's day ends (site time), in milliseconds: the
			// device deletes the list then, whatever its own clock's time zone.
			'ends'      => ( new DateTime( $today . ' 00:00:00', chkm_site_timezone() ) )->modify( '+1 day' )->getTimestamp() * 1000,
			'secure'    => ! empty( $event->secure_checkout ) && chkm_workspace_has_module( chkm_event_workspace( $event ), 'secure_pickup' ),
			// Card numbers: whether to ask for them, and what they look like.
			'cards'     => chkm_event_card_settings( $event ),
			// The activity's screening questions (no answers or people): asked on the device too.
			'screening' => array_map(
				function ( $q ) {
					return array(
						'key'   => $q['key'],
						'label' => $q['label'],
						'stop'  => $q['stop'],
					);
				},
				chkm_event_screening_questions( $event )
			),
		),
		'salt'      => $salt,
		'hash'      => 'pbkdf2',
		'rounds'    => CHKM_OFFLINE_HASH_ROUNDS,
		'bits'      => CHKM_OFFLINE_HASH_HEX * 4,
		'staff'     => (bool) $access['staff'],
		'check_out' => (bool) $access['check_out'],
		'expires'   => ( time() + chkm_offline_settings()['days'] * DAY_IN_SECONDS ) * 1000,
		'alphabet'  => CHKM_CODE_ALPHABET,
		'pickup'    => CHKM_PICKUP_CODE_LENGTH,
		'homes'     => array_values(
			array_filter(
				$homes,
				function ( $home ) {
					return (bool) $home['members'];
				}
			)
		),
		'open'      => $open,
	);
}

/**
 * The names each household's pickup code works for, without shared ones, and
 * those who may not pick up: chkm_checkin_pickup_people() for a whole list of
 * households at once.
 *
 * @param object[] $households   Rows with id and owner_user_id.
 * @param object[] $members      Their members.
 * @param int      $workspace_id Workspace id.
 * @return array<int, array{may: string[], ask: string[], blocked: string[]}> By household id.
 */
function chkm_offline_pickup_names( array $households, array $members, $workspace_id ) {
	global $wpdb;
	if ( ! $households ) {
		return array();
	}
	$table  = chkm_table( 'authorized_adults' );
	$in     = implode( ',', array_map( 'absint', wp_list_pluck( $households, 'id' ) ) );
	$adults = (array) $wpdb->get_results( "SELECT * FROM {$table} WHERE household_id IN ({$in}) ORDER BY name ASC, id ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- ids are integers.
	cache_users( array_filter( array_map( 'absint', array_merge( wp_list_pluck( $households, 'owner_user_id' ), wp_list_pluck( $adults, 'user_id' ) ) ) ) );
	$account = function ( $user_id ) {
		$user = $user_id ? get_userdata( (int) $user_id ) : false;
		return $user ? (string) $user->display_name : '';
	};
	$out     = array();
	foreach ( $households as $row ) {
		$out[ (int) $row->id ] = array(
			'may'     => array( $account( $row->owner_user_id ) ),
			'ask'     => array(),
			'blocked' => array(),
		);
	}
	foreach ( $adults as $adult ) {
		$list = ! empty( $adult->co_parent ) || chkm_pickup_verified( $adult, $workspace_id ) ? 'may' : 'ask';
		$list = empty( $adult->blocked ) ? $list : 'blocked';

		$out[ (int) $adult->household_id ][ $list ][] = '' !== (string) $adult->name ? (string) $adult->name : $account( $adult->user_id );
	}
	foreach ( $members as $member ) {
		if ( 'child' !== $member->member_type && isset( $out[ (int) $member->household_id ] ) ) {
			$out[ (int) $member->household_id ]['may'][] = chkm_person_name( $member->first_name, $member->last_name );
		}
	}
	foreach ( $out as $id => $lists ) {
		// Restrictions of households that share children with this one apply too.
		$lists['blocked']      = array_values( array_unique( array_merge( $lists['blocked'], chkm_blocked_pickup_names( $id ) ) ) );
		$out[ $id ]['blocked'] = $lists['blocked'];
		$out[ $id ]['may']     = array_values(
			array_filter(
				array_unique( $lists['may'] ),
				function ( $name ) use ( $lists ) {
					return '' !== $name && '' === chkm_blocked_name_match( $name, $lists['blocked'] );
				}
			)
		);
	}
	return $out;
}

/**
 * The name to record for a check-out by code or card that a device did offline. It
 * happened already, so an unverified name is recorded as such, not refused.
 *
 * @param object      $checkin   Attendance row of the check-in.
 * @param string      $signature Name the device sent.
 * @param object|null $share     The shared code that was used.
 * @return string
 */
function chkm_offline_pickup_signature( $checkin, $signature, $share ) {
	$signature = trim( $signature );
	if ( $share ) {
		$people = array( $share );
		$person = '' === $signature ? $share : chkm_match_pickup_person( $signature, $people );
	} else {
		$people = chkm_checkin_pickup_people( $checkin, chkm_get_active_pickup_shares( (int) $checkin->event_id ) );
		$person = chkm_match_pickup_person( $signature, array_merge( $people['parents'], $people['pickup'] ) );
	}
	if ( $person ) {
		return (string) $person->name;
	}
	/* translators: %s: name of the person who picked up */
	return mb_substr( sprintf( __( '%s (name not verified)', 'checkmate-checkin' ), '' === $signature ? '?' : mb_substr( $signature, 0, 140 ) ), 0, 191 );
}

/**
 * A time sent by a device, as a UTC MySQL date: not in the future, and not
 * older than the offline limit. Anything else becomes now.
 *
 * @param mixed    $ms  Milliseconds since 1970.
 * @param int|null $now Unix time; now when null.
 * @return string
 */
function chkm_offline_time( $ms, $now = null ) {
	$now = null === $now ? time() : (int) $now;
	$at  = (int) floor( (float) $ms / 1000 );
	if ( $at > $now || $at < $now - chkm_offline_settings()['days'] * DAY_IN_SECONDS ) {
		$at = $now;
	}
	return gmdate( 'Y-m-d H:i:s', $at );
}

/**
 * Whether an attendance row with this reference was recorded already.
 *
 * @param string $ref Client reference.
 * @return object|null The row.
 */
function chkm_attendance_by_ref( $ref ) {
	global $wpdb;
	$table = chkm_table( 'attendance' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE client_ref = %s", (string) $ref ) );
}

/**
 * A device reference: letters, digits and dashes, up to 40.
 *
 * @param mixed $ref Sent reference.
 * @return string Empty when unusable.
 */
function chkm_offline_ref( $ref ) {
	$ref = (string) $ref;
	return 1 === preg_match( '/^[A-Za-z0-9\-]{8,40}$/D', $ref ) ? $ref : '';
}

/**
 * Record what a device did offline. Check-ins of one household with the same
 * pickup code go in together, so they keep sharing it.
 *
 * @param object $event  Event row.
 * @param array  $access From chkm_offline_access().
 * @param array  $items  Sent items: ref, type (in or out), at, and member,
 *                       household, pickup (in) or checkin, in_ref, code,
 *                       signature (out).
 * @return array{done: string[], failed: array<string, string>, changed: array<string, string>}
 */
function chkm_offline_sync( $event, array $access, array $items ) {
	$out  = array(
		'done'    => array(),
		'failed'  => array(),
		'changed' => array(),
	);
	$ins   = array();
	$outs  = array();
	$rolls = array();
	foreach ( array_slice( $items, 0, CHKM_OFFLINE_SYNC_MAX ) as $item ) {
		$ref = chkm_offline_ref( $item['ref'] ?? '' );
		if ( '' === $ref ) {
			continue;
		}
		if ( 'roll' === ( $item['type'] ?? '' ) ) {
			$rolls[] = array( 'ref' => $ref ) + $item;
			continue;
		}
		if ( chkm_attendance_by_ref( $ref ) ) {
			$out['done'][] = $ref;
			continue;
		}
		if ( 'out' === ( $item['type'] ?? '' ) ) {
			$outs[] = array( 'ref' => $ref ) + $item;
		} else {
			$ins[] = array( 'ref' => $ref ) + $item;
		}
	}

	// Check-ins, grouped by household and pickup code.
	$cards  = chkm_event_card_settings( $event );
	$groups = array();
	foreach ( $ins as $item ) {
		$member = chkm_get_member( absint( $item['member'] ?? 0 ) );
		if ( ! $member || empty( $member->active ) || absint( $item['household'] ?? 0 ) !== (int) $member->household_id ) {
			$out['failed'][ $item['ref'] ] = 'person';
			continue;
		}
		$key              = (int) $member->household_id . '|' . chkm_normalize_pickup_code( $item['pickup'] ?? '' );
		$groups[ $key ][] = array( $member, $item );
	}
	foreach ( $groups as $group ) {
		$people = array();
		foreach ( $group as $pair ) {
			list( $member, $item ) = $pair;
			$people[]              = array(
				'member_id'    => (int) $member->id,
				'household_id' => (int) $member->household_id,
				'first_name'   => $member->first_name,
				'last_name'    => $member->last_name,
				'member_type'  => $member->member_type,
				'birthdate'    => $member->birthdate,
				'grade'        => $member->grade,
				'client_ref'   => $item['ref'],
				'card_number'  => $cards ? (string) chkm_normalize_card_number( $item['card'] ?? '', $cards ) : '',
			);
		}
		$first  = $group[0][1];
		$at     = chkm_offline_time( $first['at'] ?? 0 );
		$screen = (string) ( $first['screening'] ?? '' );
		if ( 'override' === $screen && ! $access['staff'] ) {
			$screen = '';
		}
		$result = chkm_check_in(
			$event,
			$people,
			array(
				'method'         => 'offline',
				'household_id'   => (int) $group[0][0]->household_id,
				'user_id'        => get_current_user_id(),
				'signature'      => mb_substr( sanitize_text_field( (string) ( $first['signature'] ?? '' ) ), 0, 191 ),
				'created_at'     => $at,
				'session_date'   => get_date_from_gmt( $at, 'Y-m-d' ),
				'pickup_code'    => chkm_normalize_pickup_code( $first['pickup'] ?? '' ),
				// The card was handed over at the door already: keep it, even if the site sees another family holding it.
				'card_check'     => false,
				// Staff devices hand children over themselves; a family's own phone does not.
				'staff'          => ! empty( $access['staff'] ),
				'screening'      => in_array( $screen, array( 'passed', 'override' ), true ) ? $screen : '',
				'screening_note' => 'override' === $screen ? mb_substr( sanitize_text_field( (string) ( $first['screening_note'] ?? '' ) ), 0, 255 ) : '',
			)
		);
		$sent   = chkm_normalize_pickup_code( $first['pickup'] ?? '' );
		foreach ( $group as $pair ) {
			// Recorded now, or skipped because they were already here: either way it is done.
			$out['done'][] = $pair[1]['ref'];
			if ( '' !== $sent && '' !== $result['pickup_code'] && $sent !== $result['pickup_code'] ) {
				$out['changed'][ $pair[1]['ref'] ] = $result['pickup_code'];
			}
		}
	}

	// Check-outs.
	foreach ( $outs as $item ) {
		$checkin = null;
		if ( ! empty( $item['checkin'] ) ) {
			$checkin = chkm_get_attendance( absint( $item['checkin'] ) );
		} elseif ( ! empty( $item['in_ref'] ) ) {
			$checkin = chkm_attendance_by_ref( chkm_offline_ref( $item['in_ref'] ) );
		}
		if ( ! $checkin || 'check_in' !== $checkin->action || (int) $checkin->event_id !== (int) $event->id ) {
			$out['failed'][ $item['ref'] ] = 'not_found';
			continue;
		}
		$code_ok  = '' !== (string) $checkin->pickup_code && chkm_pickup_code_matches( $item['code'] ?? '', (string) $checkin->pickup_code );
		$code_ok  = $code_ok || ( $access['staff'] && chkm_card_checkout_allowed( $event ) && chkm_card_matches( (string) ( $item['code'] ?? '' ), $checkin, $event ) );
		$share    = $code_ok ? null : chkm_pickup_share_for_checkin( $checkin, $item['code'] ?? '' );
		$code_ok  = $code_ok || $share;
		$limits   = chkm_event_room_limits( $event );
		$in_rooms = chkm_room_limit_allows( $limits, (int) $checkin->room_id, ! $limits || chkm_user_can_pick_up( get_current_user_id(), (int) $checkin->household_id ) );
		if ( ! $access['check_out'] || ! $in_rooms || ( '' !== (string) $checkin->pickup_code && ! $code_ok && empty( $item['override'] ) ) ) {
			$out['failed'][ $item['ref'] ] = 'not_allowed';
			continue;
		}
		$signature = mb_substr( sanitize_text_field( (string) ( $item['signature'] ?? '' ) ), 0, 191 );
		if ( '' !== (string) $checkin->pickup_code ) {
			$signature = chkm_offline_pickup_signature( $checkin, $signature, $share );
		}
		$names = chkm_check_out(
			$event,
			array( $checkin ),
			array(
				'method'     => 'offline',
				'user_id'    => get_current_user_id(),
				'signature'  => $signature,
				'client_ref' => $item['ref'],
				'created_at' => chkm_offline_time( $item['at'] ?? 0 ),
			)
		);
		// Already checked out (online, by someone else) counts as done too.
		$out['done'][] = $item['ref'];
		unset( $names );
	}
	// Roll call ticks, after the check-ins they may point at.
	foreach ( $rolls as $item ) {
		if ( ! $access['staff'] || ! chkm_may_roll_call( $event ) ) {
			$out['failed'][ $item['ref'] ] = 'not_allowed';
			continue;
		}
		if ( ! get_transient( 'chkm_roll_' . md5( $item['ref'] ) ) ) {
			chkm_offline_roll_call( $event, $item );
			set_transient( 'chkm_roll_' . md5( $item['ref'] ), 1, WEEK_IN_SECONDS );
		}
		$out['done'][] = $item['ref'];
	}
	$out['done'] = array_values( array_unique( $out['done'] ) );
	return $out;
}

/**
 * Ticks of a roll call run offline: into the open roll call of the session,
 * or one started at the time the device started its own.
 *
 * @param object $event Event row.
 * @param array  $item  started (ms), ticks: list of {checkin, in_ref, at}.
 */
function chkm_offline_roll_call( $event, array $item ) {
	$rollcall = chkm_start_rollcall( $event, chkm_offline_time( $item['started'] ?? 0 ) );
	if ( ! $rollcall ) {
		return;
	}
	foreach ( array_slice( (array) ( $item['ticks'] ?? array() ), 0, CHKM_OFFLINE_SYNC_MAX ) as $tick ) {
		$tick    = is_array( $tick ) ? $tick : array();
		$checkin = ! empty( $tick['checkin'] ) ? chkm_get_attendance( absint( $tick['checkin'] ) ) : chkm_attendance_by_ref( chkm_offline_ref( $tick['in_ref'] ?? '' ) );
		if ( $checkin && (int) $checkin->event_id === (int) $event->id ) {
			chkm_rollcall_mark( $event, $rollcall, (int) $checkin->id, true, chkm_offline_time( $tick['at'] ?? 0 ) );
		}
	}
}

add_action( 'admin_post_chkm_offline', 'chkm_handle_offline' );
add_action( 'admin_post_nopriv_chkm_offline', 'chkm_handle_offline' );
/**
 * The device endpoint: GET a check-in list, POST what was done offline.
 * Both need the X-CheckMate header, which another site's page cannot send
 * without the site's say-so.
 */
function chkm_handle_offline() {
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow', true );
	if ( empty( $_SERVER['HTTP_X_CHECKMATE'] ) ) {
		wp_send_json( array( 'error' => 'header' ), 400 );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the X-CheckMate header guards these requests.
	$event_id = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0;
	$body     = array();
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		$body     = json_decode( (string) file_get_contents( 'php://input' ), true );
		$body     = is_array( $body ) ? $body : array();
		$event_id = absint( $body['event'] ?? $event_id );
	}
	$event  = chkm_get_event( $event_id );
	$access = chkm_offline_access( $event );
	if ( ! chkm_offline_settings()['enabled'] ) {
		wp_send_json( array( 'error' => 'off' ), 403 );
	}
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		if ( ! $access['list'] ) {
			wp_send_json( array( 'error' => is_user_logged_in() || chkm_acting_station() ? 'not_allowed' : 'signin' ), 403 );
		}
		$roster = chkm_offline_roster( $event, $access );
		chkm_offline_save_hashes();
		chkm_log(
			'offline_list',
			(int) $event->workspace_id,
			'event',
			(int) $event->id,
			array(
				'households' => count( $roster['homes'] ),
				'station'    => chkm_acting_station() ? (int) chkm_acting_station()->id : 0,
			)
		);
		wp_send_json( $roster );
	}
	// Sending can happen after the session's day: what counts is that the
	// device may still run check-in for the activity's workspace.
	$may_send = $event && ( chkm_acting_station() ? chkm_station_covers_event( chkm_acting_station(), $event ) : ( is_user_logged_in() && chkm_can( 'run_station', (int) $event->workspace_id ) ) );
	if ( ! $may_send ) {
		wp_send_json( array( 'error' => is_user_logged_in() || chkm_acting_station() ? 'not_allowed' : 'signin' ), 403 );
	}
	if ( ! $access['list'] ) {
		$ws     = chkm_event_workspace( $event );
		$access = array(
			'list'      => false,
			'staff'     => true,
			'check_out' => chkm_acting_station() ? chkm_station_can( chkm_acting_station(), 'check_out', (int) $ws->id ) : chkm_can( 'check_out', (int) $ws->id ),
		);
	}
	$items  = isset( $body['items'] ) && is_array( $body['items'] ) ? $body['items'] : array();
	$result = chkm_offline_sync( $event, $access, $items );
	if ( $result['done'] ) {
		chkm_log( 'offline_synced', (int) $event->workspace_id, 'event', (int) $event->id, array( 'items' => count( $result['done'] ) ) );
	}
	wp_send_json( $result );
}

/**
 * Settings for the device script, printed on app pages. An empty events
 * list tells the device to delete any check-in list it holds.
 *
 * @return array
 */
function chkm_offline_client_config() {
	$events = array();
	foreach ( chkm_offline_events_for_device() as $event ) {
		$events[] = array(
			'id'    => (int) $event->id,
			'title' => (string) $event->title,
		);
	}
	return array(
		'enabled'  => chkm_offline_settings()['enabled'],
		'endpoint' => admin_url( 'admin-post.php?action=chkm_offline' ),
		'events'   => $events,
		'today'    => chkm_site_today(),
		'signedIn' => is_user_logged_in() || (bool) chkm_acting_station(),
		'i18n'     => chkm_offline_strings(),
	);
}

/**
 * Words the offline screen uses.
 *
 * @return array<string, string>
 */
function chkm_offline_strings() {
	return array(
		'title'        => __( 'Offline check-in', 'checkmate-checkin' ),
		'none'         => __( 'This device has no check-in list saved, so it cannot check people in offline. When the site is back, open the app on a station to save today\'s list.', 'checkmate-checkin' ),
		/* translators: %d: number of households */
		'ready'        => __( 'Ready for offline check-in: %d households saved on this device until the end of today.', 'checkmate-checkin' ),
		/* translators: %d: number of check-ins and check-outs */
		'queued'       => __( '%d check-ins and check-outs are waiting to be sent to the site.', 'checkmate-checkin' ),
		'send'         => __( 'Send now', 'checkmate-checkin' ),
		'sent'         => __( 'Sent. The site has them all.', 'checkmate-checkin' ),
		'signin'       => __( 'Sign in again to send the check-ins this device kept.', 'checkmate-checkin' ),
		'code'         => __( 'Family code', 'checkmate-checkin' ),
		'find'         => __( 'Find', 'checkmate-checkin' ),
		'notfound'     => __( 'No household with that code is saved on this device. Check in by name when the site is back.', 'checkmate-checkin' ),
		'checkin'      => __( 'Check in', 'checkmate-checkin' ),
		'here'         => __( 'already here', 'checkmate-checkin' ),
		/* translators: %s: names */
		'done'         => __( 'Checked in: %s. It will be sent to the site when the connection is back.', 'checkmate-checkin' ),
		'pickup'       => __( 'Pickup code', 'checkmate-checkin' ),
		'pickupnote'   => __( 'Keep this code: it is needed to pick the children up.', 'checkmate-checkin' ),
		'checkout'     => __( 'Check out', 'checkmate-checkin' ),
		'pickuptype'   => __( 'Type the pickup code', 'checkmate-checkin' ),
		'pickuporcard' => __( 'Type the pickup code or card number', 'checkmate-checkin' ),
		'card'         => __( 'Card number', 'checkmate-checkin' ),
		'optional'     => __( '(optional)', 'checkmate-checkin' ),
		/* translators: %s: card number */
		'cardlabel'    => __( 'Card %s', 'checkmate-checkin' ),
		'cardnote'     => __( 'Enter the number on the card the check-in table gave each child. Brothers and sisters can share one card: enter the same number.', 'checkmate-checkin' ),
		/* translators: %s: name */
		'cardbad'      => __( 'Check the card number for %s.', 'checkmate-checkin' ),
		'signature'    => __( 'Picked up by (name)', 'checkmate-checkin' ),
		'checkedinby'  => __( 'Checked in by (name)', 'checkmate-checkin' ),
		'choose'       => __( 'Choose a name', 'checkmate-checkin' ),
		'ask'          => __( 'Need a shared code or a coordinator', 'checkmate-checkin' ),
		'asknote'      => __( 'This person is not verified. Hand the child over only if a coordinator checked their photo ID. The record says that their name was not verified.', 'checkmate-checkin' ),
		'nomatch'      => __( 'No one checked in with that code.', 'checkmate-checkin' ),
		/* translators: %s: names */
		'out'          => __( 'Checked out: %s.', 'checkmate-checkin' ),
		/* translators: %s: names */
		'blocked'      => __( 'Not allowed to pick up: %s', 'checkmate-checkin' ),
		'yes'          => __( 'Yes', 'checkmate-checkin' ),
		'no'           => __( 'No', 'checkmate-checkin' ),
		'screening'    => __( 'Before checking in', 'checkmate-checkin' ),
		'answerall'    => __( 'Please answer every question before checking in.', 'checkmate-checkin' ),
		'seestaff'     => __( 'Please see a staff member before checking in. Thank you for letting us know.', 'checkmate-checkin' ),
		'letin'        => __( 'Staff: I have spoken with them and they may come in despite an answer', 'checkmate-checkin' ),
		'needletin'    => __( 'A screening answer needs a staff decision. Tick that you have spoken with them and they may come in, or do not check them in.', 'checkmate-checkin' ),
		'activity'     => __( 'Activity', 'checkmate-checkin' ),
		'next'         => __( 'Next family', 'checkmate-checkin' ),
		/* translators: 1: person's name, 2: pickup code */
		'changed'      => __( 'The site gave a new pickup code to %1$s: %2$s. Tell the family.', 'checkmate-checkin' ),
		/* translators: %d: number of check-ins */
		'failed'       => __( '%d could not be recorded (the person or the check-in was no longer there).', 'checkmate-checkin' ),
		'online'       => __( 'You are back online.', 'checkmate-checkin' ),
		'roll'         => __( 'Roll call', 'checkmate-checkin' ),
		'rollnote'     => __( 'For a fire drill or an emergency: tick each person you can see at the meeting point. The ticks are sent to the site when the connection is back.', 'checkmate-checkin' ),
		'rollstart'    => __( 'Start roll call', 'checkmate-checkin' ),
		/* translators: 1: people accounted for, 2: people expected, 3: people missing */
		'rolltotal'    => __( '%1$d of %2$d accounted for. Missing: %3$d', 'checkmate-checkin' ),
		'rollend'      => __( 'End roll call', 'checkmate-checkin' ),
		'rollsaved'    => __( 'Roll call ended. The ticks will be sent to the site when the connection is back.', 'checkmate-checkin' ),
		'noroom'       => __( 'No room', 'checkmate-checkin' ),
		'open'         => __( 'Open the app', 'checkmate-checkin' ),
		'unsupported'  => __( 'This browser cannot keep data safely, so offline check-in is off on this device.', 'checkmate-checkin' ),
	);
}

/**
 * Families on the check-in lists downloaded in the last days (the days a
 * device may keep a list), for "a device was lost".
 *
 * @return int[] Household ids.
 */
function chkm_offline_recent_households() {
	global $wpdb;
	$log   = chkm_table( 'audit_log' );
	$since = gmdate( 'Y-m-d H:i:s', time() - ( chkm_offline_settings()['days'] + 1 ) * DAY_IN_SECONDS );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table name from chkm_table().
	$events = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT object_id FROM {$log} WHERE action = 'offline_list' AND object_type = 'event' AND created_at >= %s", $since ) ) );
	$ids    = array();
	foreach ( $events as $event_id ) {
		$event = chkm_get_event( $event_id );
		if ( $event ) {
			$ids = array_merge( $ids, chkm_offline_household_ids( $event ) );
		}
	}
	return array_values( array_unique( $ids ) );
}

add_action( 'admin_post_chkm_offline_lost', 'chkm_handle_offline_lost' );
/**
 * "A device was lost": every family on a recent check-in list gets a new
 * family code and an email with it, and the old lists' hashes are dropped.
 */
function chkm_handle_offline_lost() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'checkmate-checkin' ), 403 );
	}
	check_admin_referer( 'chkm_offline_lost' );
	$done = array();
	foreach ( chkm_offline_recent_households() as $id ) {
		$household = chkm_get_household( $id );
		if ( $household && empty( $household->practice_ws ) && chkm_regenerate_household_code( $id ) ) {
			$done[] = (int) $id;
		}
	}
	if ( $done ) {
		chkm_queue_code_emails( $done, 'lost' );
	}
	chkm_log( 'offline_device_lost', null, 'household', 0, array( 'count' => count( $done ) ) );
	wp_safe_redirect(
		add_query_arg(
			array(
				'chkm_notice' => 'offline_lost',
				'chkm_lost'   => count( $done ),
			),
			chkm_settings_url( 'checkin' )
		)
	);
	exit;
}
