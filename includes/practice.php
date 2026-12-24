<?php
/**
 * Practice mode: a private copy of a workspace, with sample families, where
 * staff rehearse check-in and check-out (stations, Who's here, pickup codes,
 * card numbers, alerts, a blocked pickup) before a real Sunday.
 *
 * A practice workspace (workspaces.is_practice, practice_of = the real one)
 * copies the real workspace's rooms, card settings, roles and team, and gets
 * one open "Practice Sunday" activity and six sample households
 * (households.practice_ws = the practice workspace). Two of them are already
 * checked in, so check-out can be tried straight away.
 *
 * What keeps it apart from real data:
 * - Nothing is emailed or texted while a practice activity or station is
 *   being used (chkm_practice_mute(), checked by chkm_mail() and
 *   chkm_send_text()), and sample addresses end in .invalid, which never
 *   delivers. Urgent messages honour the chkm_alert_dry_run filter.
 * - Sample households only check in to practice activities, and real
 *   households only to real ones (chkm_practice_household_ok()).
 * - Practice workspaces are left out of chkm_get_workspaces() unless asked
 *   for, so the site Reports overview, activity lists and the public
 *   "choose your event" list never show them, and sample households are left
 *   out of the People directory and its export.
 * - Ending practice deletes the practice workspace with everything in it,
 *   its log included; nothing is written to the real workspace's log.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Email domain of sample households: .invalid never delivers (RFC 2606). */
define( 'CHKM_PRACTICE_EMAIL_DOMAIN', 'practice.invalid' );

/**
 * Whether a workspace is a practice workspace.
 *
 * @param object|int|null $workspace Workspace row or id.
 * @return bool
 */
function chkm_is_practice_workspace( $workspace ) {
	if ( is_numeric( $workspace ) ) {
		$workspace = chkm_get_workspace( (int) $workspace );
	}
	return is_object( $workspace ) && ! empty( $workspace->is_practice );
}

/**
 * Whether an activity belongs to a practice workspace.
 *
 * @param object|null $event Event row.
 * @return bool
 */
function chkm_event_is_practice( $event ) {
	return $event && ! empty( $event->workspace_id ) && chkm_is_practice_workspace( (int) $event->workspace_id );
}

/**
 * Turn sending off for the rest of this request (a practice activity or
 * station is being used), or read whether it is off.
 *
 * @param bool|null $set True to mute, false to unmute (tests run many
 *                       requests' worth of work in one); omit to read.
 * @return bool
 */
function chkm_practice_mute( $set = null ) {
	static $muted = false;
	if ( is_bool( $set ) ) {
		$muted = $set;
	}
	return $muted;
}

/**
 * Mute sending when this activity is a practice one.
 *
 * @param object|null $event Event row.
 */
function chkm_practice_note_event( $event ) {
	if ( chkm_event_is_practice( $event ) ) {
		chkm_practice_mute( true );
	}
}

/**
 * Whether a message to these recipients must not be sent: sending is muted
 * for practice, or every address is a sample one.
 *
 * @param string|string[] $to Recipients.
 * @return bool
 */
function chkm_practice_blocks_mail( $to ) {
	if ( chkm_practice_mute() ) {
		return true;
	}
	$list = is_array( $to ) ? $to : explode( ',', (string) $to );
	$list = array_filter( array_map( 'trim', $list ) );
	if ( ! $list ) {
		return false;
	}
	foreach ( $list as $address ) {
		if ( ! preg_match( '/\.invalid>?$/i', $address ) ) {
			return false;
		}
	}
	return true;
}

add_action( 'init', 'chkm_practice_mute_for_station', 20 );
/** A device set up as a practice station never sends anything. */
function chkm_practice_mute_for_station() {
	$station = function_exists( 'chkm_acting_station' ) ? chkm_acting_station() : null;
	if ( $station && chkm_is_practice_workspace( (int) $station->workspace_id ) ) {
		chkm_practice_mute( true );
	}
}

add_filter( 'chkm_alert_dry_run', 'chkm_practice_alert_dry_run', 10, 2 );
/**
 * Urgent messages to families are never sent from practice.
 *
 * @param bool  $dry_run Already a dry run.
 * @param mixed $target  Event row, workspace row or workspace id.
 * @return bool
 */
function chkm_practice_alert_dry_run( $dry_run, $target = null ) {
	if ( $dry_run || chkm_practice_mute() ) {
		return true;
	}
	if ( is_object( $target ) && isset( $target->workspace_id ) && ! isset( $target->is_practice ) ) {
		return chkm_event_is_practice( $target );
	}
	return chkm_is_practice_workspace( $target );
}

add_filter( 'chkm_message_dry_run', 'chkm_practice_message_dry_run', 10, 3 );
/**
 * Push, email and text messages (chkm_send_message()) are never sent from practice.
 *
 * @param bool  $dry Already a dry run.
 * @param array $to  Recipients.
 * @param array $msg Message, with workspace_id (and event_id when known).
 * @return bool
 */
function chkm_practice_message_dry_run( $dry, $to = array(), $msg = array() ) {
	if ( $dry || chkm_practice_mute() ) {
		return true;
	}
	if ( ! empty( $msg['event_id'] ) && chkm_event_is_practice( chkm_get_event( (int) $msg['event_id'] ) ) ) {
		return true;
	}
	return ! empty( $msg['workspace_id'] ) && chkm_is_practice_workspace( (int) $msg['workspace_id'] );
}

/**
 * Whether a household may check in to an activity: sample households only to
 * practice activities, real ones only to real activities.
 *
 * @param object|int|null $household Household row or id.
 * @param object          $event     Event row.
 * @return bool
 */
function chkm_practice_household_ok( $household, $event ) {
	if ( is_numeric( $household ) ) {
		$household = (int) $household ? chkm_get_household( (int) $household ) : null;
	}
	if ( ! $household ) {
		return true;
	}
	$practice_ws = (int) ( $household->practice_ws ?? 0 );
	if ( chkm_event_is_practice( $event ) ) {
		return $practice_ws === (int) $event->workspace_id;
	}
	return 0 === $practice_ws;
}

// ---------------------------------------------------------------------------
// Who may practice
// ---------------------------------------------------------------------------

/**
 * Whether the current person may start, reset or end practice for a real
 * workspace: they edit it or create its activities.
 *
 * @param object $workspace Real workspace row.
 * @return bool
 */
function chkm_may_run_practice( $workspace ) {
	return $workspace && empty( $workspace->is_practice ) && ! chkm_workspace_is_closed( $workspace )
		&& ! chkm_workspace_is_draft( $workspace ) && chkm_workspace_has_module( $workspace, 'checkin' )
		&& ! chkm_emergency_only( (int) $workspace->id )
		&& ( chkm_can( 'edit_workspace', (int) $workspace->id ) || chkm_can( 'manage_activities', (int) $workspace->id ) );
}

/**
 * The practice workspace of a real workspace, if it has one.
 *
 * @param int $workspace_id Real workspace id.
 * @return object|null
 */
function chkm_practice_for( $workspace_id ) {
	global $wpdb;
	$table = chkm_table( 'workspaces' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE is_practice = 1 AND practice_of = %d ORDER BY id DESC LIMIT 1", absint( $workspace_id ) ) );
}

/**
 * Real workspaces the current person may start practice for.
 *
 * @return object[]
 */
function chkm_practice_sources() {
	$ids = chkm_workspace_ids_where( array( 'edit_workspace', 'manage_activities' ) );
	return array_values( array_filter( $ids ? chkm_get_workspaces( array( 'ids' => $ids ) ) : array(), 'chkm_may_run_practice' ) );
}

/**
 * Practice workspaces the current person belongs to.
 *
 * @return object[]
 */
function chkm_practice_workspaces_for_user() {
	$ids = array_keys( chkm_user_workspace_permissions( get_current_user_id() ) );
	return $ids ? chkm_get_workspaces(
		array(
			'ids'      => $ids,
			'practice' => 'only',
		)
	) : array();
}

/**
 * The practice activity of a practice workspace.
 *
 * @param int $workspace_id Practice workspace id.
 * @return object|null
 */
function chkm_practice_event( $workspace_id ) {
	$events = chkm_get_events( array( 'workspace_ids' => array( (int) $workspace_id ) ) );
	return $events ? end( $events ) : null;
}

// ---------------------------------------------------------------------------
// Sample families
// ---------------------------------------------------------------------------

/**
 * The sample families. Ages are years today, so rooms by age keep fitting.
 *
 * @return array[] Each: last, parent, phone, kids (first, age, grade, alerts,
 *                 notes), adults (name, relationship, blocked), checked_in.
 */
function chkm_practice_families() {
	return array(
		array(
			'last'       => 'Garcia',
			'parent'     => 'Ana Garcia',
			'phone'      => '5550100101',
			'kids'       => array(
				array(
					'first' => 'Sofia',
					'age'   => 7,
					'grade' => 2,
				),
				array(
					'first' => 'Mateo',
					'age'   => 4,
				),
			),
			'adults'     => array(
				array(
					'name'         => 'Luis Garcia',
					'relationship' => __( 'Grandfather', 'checkmate-checkin' ),
				),
			),
			'checked_in' => false,
		),
		array(
			'last'       => 'Kim',
			'parent'     => 'Grace Kim',
			'phone'      => '5550100102',
			'kids'       => array(
				array(
					'first' => 'Ethan',
					'age'   => 9,
					'grade' => 4,
				),
			),
			'checked_in' => true,
		),
		array(
			'last'       => 'Thompson',
			'parent'     => 'Megan Thompson',
			'phone'      => '5550100103',
			'kids'       => array(
				array(
					'first' => 'Lily',
					'age'   => 5,
					'grade' => 0,
				),
				array(
					'first' => 'Jack',
					'age'   => 8,
					'grade' => 3,
				),
			),
			'adults'     => array(
				array(
					'name'    => 'Rick Thompson',
					'blocked' => true,
				),
			),
			'checked_in' => true,
		),
		array(
			'last'       => 'Bennett',
			'parent'     => 'Chris Bennett',
			'phone'      => '5550100104',
			'kids'       => array(
				array(
					'first'  => 'Noah',
					'age'    => 6,
					'grade'  => 1,
					'alerts' => __( 'Peanut allergy: no snacks with nuts', 'checkmate-checkin' ),
				),
			),
			'checked_in' => false,
		),
		array(
			'last'       => 'Okafor',
			'parent'     => 'Ada Okafor',
			'phone'      => '5550100105',
			'kids'       => array(
				array(
					'first' => 'Zara',
					'age'   => 2,
				),
				array(
					'first'  => 'Tobi',
					'age'    => 10,
					'grade'  => 5,
					'alerts' => __( 'Asthma: inhaler in backpack', 'checkmate-checkin' ),
				),
			),
			'checked_in' => false,
		),
		array(
			'last'       => 'Nguyen',
			'parent'     => 'Linh Nguyen',
			'phone'      => '5550100106',
			'kids'       => array(
				array(
					'first' => 'Mia',
					'age'   => 1,
				),
			),
			'adults'     => array(
				array(
					'name'         => 'Tuan Nguyen',
					'relationship' => __( 'Uncle', 'checkmate-checkin' ),
				),
			),
			'checked_in' => false,
		),
	);
}

/**
 * Add the sample families to a practice workspace, and check two of them in.
 *
 * @param object $workspace Practice workspace row.
 * @param object $event     Practice activity row.
 */
function chkm_practice_seed( $workspace, $event ) {
	global $wpdb;
	$today = chkm_site_today();
	$cards = chkm_event_card_settings( $event );
	$card  = 11;
	foreach ( chkm_practice_families() as $family ) {
		$hid = chkm_create_household(
			array(
				/* translators: %s: family name */
				'household_name' => sprintf( __( '%s family', 'checkmate-checkin' ), $family['last'] ),
				'email'          => strtolower( $family['last'] ) . '@' . CHKM_PRACTICE_EMAIL_DOMAIN,
				'phone'          => $family['phone'],
				'contact_method' => 'email',
			)
		);
		if ( ! $hid ) {
			continue;
		}
		$wpdb->update(
			chkm_table( 'households' ),
			array(
				'practice_ws' => (int) $workspace->id,
				'created_by'  => null,
			),
			array( 'id' => $hid )
		);
		$people = array();
		foreach ( $family['kids'] as $kid ) {
			$mid = chkm_add_household_member(
				$hid,
				array(
					'first_name'  => $kid['first'],
					'last_name'   => $family['last'],
					'member_type' => 'child',
				)
			);
			if ( ! $mid ) {
				continue;
			}
			chkm_update_household_member(
				$mid,
				array(
					'birthdate' => chkm_birthdate_for_age( (string) $kid['age'], $today ),
					'grade'     => isset( $kid['grade'] ) ? (string) $kid['grade'] : '',
					'alerts'    => $kid['alerts'] ?? '',
				)
			);
			$people[] = array(
				'first_name'   => $kid['first'],
				'last_name'    => $family['last'],
				'member_type'  => 'child',
				'member_id'    => $mid,
				'household_id' => $hid,
				'birthdate'    => chkm_birthdate_for_age( (string) $kid['age'], $today ),
				'grade'        => $kid['grade'] ?? null,
			);
		}
		$parts = explode( ' ', $family['parent'], 2 );
		chkm_add_household_member(
			$hid,
			array(
				'first_name'  => $parts[0],
				'last_name'   => $parts[1] ?? '',
				'member_type' => 'adult',
			)
		);
		foreach ( $family['adults'] ?? array() as $adult ) {
			chkm_add_authorized_adult(
				$hid,
				array(
					'name'         => $adult['name'],
					'relationship' => $adult['relationship'] ?? '',
					'blocked'      => ! empty( $adult['blocked'] ),
				)
			);
		}
		if ( $family['checked_in'] && $people ) {
			if ( $cards ) {
				foreach ( $people as $i => $person ) {
					$number = chkm_normalize_card_number( (string) $card++, $cards );
					if ( is_string( $number ) && '' !== $number ) {
						$people[ $i ]['card_number'] = $number;
					}
				}
			}
			chkm_check_in(
				$event,
				$people,
				array(
					'method'       => 'household_code',
					'household_id' => $hid,
					'signature'    => $family['parent'],
				)
			);
		}
	}
}

// ---------------------------------------------------------------------------
// Start, start over, end
// ---------------------------------------------------------------------------

/**
 * Start practice for a real workspace: a private copy with its rooms, card
 * settings, roles and team, a practice activity and the sample families.
 * The person starting it is its admin.
 *
 * @param object $source Real workspace row.
 * @return object|false The practice workspace.
 */
function chkm_start_practice( $source ) {
	global $wpdb;
	$existing = chkm_practice_for( (int) $source->id );
	if ( $existing ) {
		return $existing;
	}
	$modules = array_values( array_unique( array_merge( chkm_workspace_module_list( $source ), array( 'checkin', 'secure_pickup' ) ) ) );
	$modules = array_values( array_diff( $modules, array( 'registration', 'volunteers' ) ) );
	$roles   = array();
	foreach ( chkm_get_workspace_roles( (int) $source->id ) as $key => $role ) {
		$roles[ $key ] = array(
			'label'       => $role->label,
			'permissions' => (array) $role->permissions,
		);
	}
	$id = chkm_create_workspace(
		array(
			'organization_id' => (int) $source->organization_id,
			/* translators: %s: workspace name */
			'name'            => mb_substr( sprintf( __( 'Practice: %s', 'checkmate-checkin' ), $source->name ), 0, 191 ),
			'ws_type'         => $source->ws_type,
			'color'           => $source->color,
			'icon'            => $source->icon,
			'audience'        => 'invited',
			'modules'         => wp_json_encode( chkm_sanitize_modules( $modules ) ),
			'card_settings'   => $source->card_settings,
			'status'          => 'active',
			'owner_id'        => get_current_user_id() ? get_current_user_id() : null,
			'is_practice'     => 1,
			'practice_of'     => (int) $source->id,
		),
		$roles ? $roles : null
	);
	if ( ! $id ) {
		return false;
	}
	chkm_practice_copy_team( $source, $id );
	$rooms = chkm_get_rooms( (int) $source->id );
	if ( $rooms ) {
		foreach ( $rooms as $room ) {
			$row = (array) $room;
			unset( $row['id'], $row['workspace_id'], $row['created_at'] );
			chkm_save_room( $id, $row );
		}
	} elseif ( in_array( 'rooms', $modules, true ) ) {
		foreach ( chkm_practice_default_rooms() as $i => $room ) {
			chkm_save_room( $id, $room + array( 'sort_order' => $i ) );
		}
	}
	$workspace = chkm_get_workspace( $id );
	$event     = chkm_practice_add_event( $workspace );
	if ( $event ) {
		chkm_practice_seed( $workspace, $event );
	}
	chkm_reset_permission_cache();
	return $workspace;
}

/**
 * Rooms for practice when the real workspace has none yet.
 *
 * @return array[]
 */
function chkm_practice_default_rooms() {
	return array(
		array(
			'name'           => __( 'Nursery', 'checkmate-checkin' ),
			'min_age_months' => 0,
			'max_age_months' => 35,
			'capacity'       => 8,
		),
		array(
			'name'           => __( 'Preschool', 'checkmate-checkin' ),
			'min_age_months' => 36,
			'max_age_months' => 71,
			'capacity'       => 12,
		),
		array(
			'name'           => __( 'Elementary', 'checkmate-checkin' ),
			'min_age_months' => 72,
			'max_age_months' => 143,
			'capacity'       => 20,
		),
	);
}

/**
 * The practice activity: kids' check-in with pickup codes, open every day.
 *
 * @param object $workspace Practice workspace row.
 * @return object|null
 */
function chkm_practice_add_event( $workspace ) {
	$id = chkm_create_event(
		array(
			'organization_id' => (int) $workspace->organization_id,
			'workspace_id'    => (int) $workspace->id,
			'title'           => __( 'Practice Sunday', 'checkmate-checkin' ),
			'preset'          => 'kids',
			'status'          => 'open',
			'starts_at'       => null, // No date: practice is open every day.
			'repeat_weekly'   => 0,
			'location'        => '',
			'allow_guests'    => 1,
			'checkin_enabled' => 1,
			'secure_checkout' => 1,
		)
	);
	return $id ? chkm_get_event( $id ) : null;
}

/**
 * Give the practice workspace the real one's team, with the same roles, and
 * make the person running practice its admin.
 *
 * @param object $source      Real workspace row.
 * @param int    $practice_id Practice workspace id.
 */
function chkm_practice_copy_team( $source, $practice_id ) {
	foreach ( chkm_get_workspace_people( (int) $source->id ) as $person ) {
		chkm_set_workspace_role( $practice_id, (int) $person->user_id, (string) $person->role_key );
	}
	if ( get_current_user_id() ) {
		chkm_set_workspace_role( $practice_id, get_current_user_id(), CHKM_WORKSPACE_ADMIN_ROLE );
	}
}

/**
 * Delete what was done in a practice workspace: check-ins, stations, sign-ups,
 * sample households, the activity and its log. Keeps the workspace itself.
 *
 * @param int $workspace_id Practice workspace id.
 * @return bool False when the workspace is not a practice one.
 */
function chkm_practice_clear( $workspace_id ) {
	global $wpdb;
	$workspace_id = absint( $workspace_id );
	if ( ! chkm_is_practice_workspace( $workspace_id ) ) {
		return false;
	}
	$homes = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . chkm_table( 'households' ) . ' WHERE practice_ws = %d', $workspace_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from chkm_table().
	if ( $homes ) {
		$in = implode( ',', $homes );
		if ( function_exists( 'chkm_delete_photo_file' ) ) {
			foreach ( (array) $wpdb->get_col( 'SELECT photo FROM ' . chkm_table( 'members' ) . " WHERE household_id IN ({$in}) AND photo <> '' UNION SELECT photo FROM " . chkm_table( 'authorized_adults' ) . " WHERE household_id IN ({$in}) AND photo <> ''" ) as $photo ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- ids are integers.
				chkm_delete_photo_file( (string) $photo );
			}
		}
		foreach ( array( 'members', 'authorized_adults', 'pickup_shares' ) as $table ) {
			$wpdb->query( 'DELETE FROM ' . chkm_table( $table ) . " WHERE household_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- ids are integers.
		}
		$wpdb->query( 'DELETE FROM ' . chkm_table( 'households' ) . " WHERE id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- ids are integers.
	}
	$events = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . chkm_table( 'events' ) . ' WHERE workspace_id = %d', $workspace_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from chkm_table().
	if ( $events ) {
		$in = implode( ',', $events );
		$wpdb->query( 'DELETE FROM ' . chkm_table( 'registration_people' ) . " WHERE event_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- ids are integers.
		$wpdb->query( 'DELETE FROM ' . chkm_table( 'attendance' ) . " WHERE event_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- ids are integers.
	}
	foreach ( array( 'attendance', 'slips', 'registrations', 'stations', 'positions', 'assignments', 'events', 'audit_log', 'invites', 'access_grants' ) as $table ) {
		$wpdb->delete( chkm_table( $table ), array( 'workspace_id' => $workspace_id ) );
	}
	/**
	 * Practice data was cleared: delete rows other features keep for it.
	 *
	 * @param int $workspace_id Practice workspace id.
	 */
	do_action( 'chkm_practice_cleared', $workspace_id );
	return true;
}

/**
 * Start practice over: sample families as new, nobody checked in but the two
 * sample families, no stations. The team is brought up to date.
 *
 * @param object $workspace Practice workspace row.
 * @return bool
 */
function chkm_reset_practice( $workspace ) {
	if ( ! chkm_practice_clear( (int) $workspace->id ) ) {
		return false;
	}
	$source = chkm_get_workspace( (int) $workspace->practice_of );
	if ( $source ) {
		chkm_practice_copy_team( $source, (int) $workspace->id );
	}
	$event = chkm_practice_add_event( $workspace );
	if ( $event ) {
		chkm_practice_seed( $workspace, $event );
	}
	chkm_reset_permission_cache();
	return true;
}

/**
 * End practice: delete the practice workspace and everything in it.
 *
 * @param object $workspace Practice workspace row.
 * @return bool
 */
function chkm_end_practice( $workspace ) {
	global $wpdb;
	$id = (int) $workspace->id;
	if ( ! chkm_practice_clear( $id ) ) {
		return false;
	}
	$wpdb->delete( chkm_table( 'rooms' ), array( 'workspace_id' => $id ) );
	$wpdb->delete( chkm_table( 'workspace_people' ), array( 'workspace_id' => $id ) );
	$wpdb->delete( chkm_table( 'workspace_roles' ), array( 'workspace_id' => $id ) );
	$ok = (bool) $wpdb->delete(
		chkm_table( 'workspaces' ),
		array(
			'id'          => $id,
			'is_practice' => 1,
		)
	);
	// Its creation was logged under its own id; nothing about it stays.
	$wpdb->delete( chkm_table( 'audit_log' ), array( 'workspace_id' => $id ) );
	chkm_reset_permission_cache();
	return $ok;
}

// ---------------------------------------------------------------------------
// Form handler
// ---------------------------------------------------------------------------

add_action( 'admin_post_chkm_practice', 'chkm_handle_practice' );
/** Form handler: start, start over or end practice. */
function chkm_handle_practice() {
	check_admin_referer( 'chkm_practice' );
	$post = wp_unslash( $_POST );
	$op   = sanitize_key( (string) ( $post['op'] ?? '' ) );
	$ws   = chkm_get_workspace( absint( $post['workspace_id'] ?? 0 ) );
	$back = function ( $msg, $ws_id = 0 ) {
		wp_safe_redirect(
			chkm_app_url(
				array_filter(
					array(
						's'  => 'practice',
						'ws' => $ws_id,
						'm'  => $msg,
					)
				)
			)
		);
		exit;
	};
	if ( ! $ws ) {
		$back( 'not_found' );
	}
	// The real workspace decides who starts practice; its admins, or the practice's own, may start over or end it.
	$allowed = chkm_is_practice_workspace( $ws ) ? chkm_practice_may_end( $ws ) : chkm_may_run_practice( $ws );
	if ( ! $allowed ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	if ( 'start' === $op && ! chkm_is_practice_workspace( $ws ) ) {
		$practice = chkm_start_practice( $ws );
		$back( $practice ? 'practice_started' : 'practice_failed', $practice ? (int) $practice->id : 0 );
	}
	if ( 'reset' === $op && chkm_is_practice_workspace( $ws ) ) {
		$back( chkm_reset_practice( $ws ) ? 'practice_reset' : 'practice_failed', (int) $ws->id );
	}
	if ( 'end' === $op && chkm_is_practice_workspace( $ws ) ) {
		$back( chkm_end_practice( $ws ) ? 'practice_ended' : 'practice_failed' );
	}
	$back( '' );
}

// ---------------------------------------------------------------------------
// Screens
// ---------------------------------------------------------------------------

/**
 * The practice workspace a page is about, for the banner: a practice
 * station, or the workspace or activity named in the address.
 *
 * @param object|null $event Event the page shows, if known.
 * @return object|null
 */
function chkm_practice_page_workspace( $event = null ) {
	$station = function_exists( 'chkm_acting_station' ) ? chkm_acting_station() : null;
	if ( $station ) {
		$ws = chkm_get_workspace( (int) $station->workspace_id );
		return chkm_is_practice_workspace( $ws ) ? $ws : null;
	}
	if ( $event ) {
		$ws = chkm_event_workspace( $event );
		return chkm_is_practice_workspace( $ws ) ? $ws : null;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
	if ( isset( $_GET['event'] ) ) {
		return chkm_practice_page_workspace( chkm_get_event( absint( $_GET['event'] ) ) );
	}
	foreach ( array( 'ws', 'workspace' ) as $key ) {
		if ( isset( $_GET[ $key ] ) ) {
			$ws = chkm_get_workspace( absint( $_GET[ $key ] ) );
			return chkm_is_practice_workspace( $ws ) ? $ws : null;
		}
	}
	if ( isset( $_GET['s'] ) && 'practice' === $_GET['s'] && is_user_logged_in() ) {
		$mine = chkm_practice_workspaces_for_user();
		return $mine ? $mine[0] : null;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	return null;
}

/**
 * The striped "Practice" banner at the top of every practice page.
 *
 * @param object|null $workspace Practice workspace row, or null to print nothing.
 */
function chkm_render_practice_banner( $workspace ) {
	if ( ! $workspace ) {
		return;
	}
	$guide = ! chkm_acting_station() && function_exists( 'chkm_app_url' );
	?>
	<div class="chkm-practice-banner" role="note">
		<strong><?php esc_html_e( 'Practice', 'checkmate-checkin' ); ?></strong>
		<span><?php esc_html_e( 'Sample families only. Nothing is emailed or texted, and nothing counts in real reports.', 'checkmate-checkin' ); ?></span>
		<?php if ( $guide ) : ?>
			<?php
			$guide_url = chkm_app_url(
				array(
					's'  => 'practice',
					'ws' => (int) $workspace->id,
				)
			);
			?>
			<a href="<?php echo esc_url( $guide_url ); ?>"><?php esc_html_e( 'Practice guide', 'checkmate-checkin' ); ?></a>
			<?php chkm_render_practice_end_form( $workspace, 'chkm-practice-banner-end', __( 'End practice', 'checkmate-checkin' ) ); ?>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Whether the current person may start over or end a practice workspace:
 * the same rule as the form handler.
 *
 * @param object $workspace Practice workspace row.
 * @return bool
 */
function chkm_practice_may_end( $workspace ) {
	if ( ! chkm_is_practice_workspace( $workspace ) ) {
		return false;
	}
	$source = chkm_get_workspace( (int) $workspace->practice_of );
	// Whoever may start practice may end it; so may the practice's own admins
	// (the person who started it is one), even when the real workspace has
	// since been archived, suspended or had check-in turned off.
	return ( $source && chkm_may_run_practice( $source ) )
		|| ( ! chkm_emergency_only( (int) $workspace->id ) && chkm_can( 'edit_workspace', (int) $workspace->id ) );
}

/**
 * The End practice button, with its "are you sure", for people who may end
 * it; nothing for everyone else.
 *
 * @param object $workspace Practice workspace row.
 * @param string $class     Class of the form.
 * @param string $label     Button text.
 */
function chkm_render_practice_end_form( $workspace, $class, $label ) {
	if ( ! chkm_practice_may_end( $workspace ) ) {
		return;
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="<?php echo esc_attr( $class ); ?>" onsubmit="return window.confirm(this.dataset.confirm);" data-confirm="<?php esc_attr_e( 'End practice and delete the sample families, practice check-ins and practice stations?', 'checkmate-checkin' ); ?>">
		<?php chkm_practice_form_fields( 'end', (int) $workspace->id ); ?>
		<button type="submit" class="chkm-button chkm-button-danger"><?php echo esc_html( $label ); ?></button>
	</form>
	<?php
}

/**
 * Hidden fields of a practice form.
 *
 * @param string $op           start, reset or end.
 * @param int    $workspace_id Workspace id.
 */
function chkm_practice_form_fields( $op, $workspace_id ) {
	wp_nonce_field( 'chkm_practice' );
	echo '<input type="hidden" name="action" value="chkm_practice">';
	echo '<input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
	echo '<input type="hidden" name="workspace_id" value="' . (int) $workspace_id . '">';
}

/** The Home card that leads to practice, for people who can use it. */
function chkm_render_practice_home_card() {
	$mine    = chkm_practice_workspaces_for_user();
	$sources = $mine ? array() : chkm_practice_sources();
	if ( ! $mine && ! $sources ) {
		return;
	}
	?>
	<div class="chkm-panel chkm-practice-card">
		<h2><?php esc_html_e( 'Practice check-in', 'checkmate-checkin' ); ?></h2>
		<p><?php echo $mine ? esc_html__( 'Practice is on. Try check-in and check-out with the sample families. End practice when you are done.', 'checkmate-checkin' ) : esc_html__( 'Rehearse check-in and check-out with sample families before a real Sunday.', 'checkmate-checkin' ); ?></p>
		<p class="chkm-button-row">
			<a class="chkm-button" href="<?php echo esc_url( chkm_app_url( array( 's' => 'practice' ) ) ); ?>"><?php echo $mine ? esc_html__( 'Open practice', 'checkmate-checkin' ) : esc_html__( 'Set up practice', 'checkmate-checkin' ); ?></a>
		</p>
		<?php
		foreach ( $mine as $ws ) {
			$label = 1 === count( $mine ) ? __( 'End practice', 'checkmate-checkin' )
				/* translators: %s: practice workspace name */
				: sprintf( __( 'End practice: %s', 'checkmate-checkin' ), $ws->name );
			chkm_render_practice_end_form( $ws, 'chkm-practice-card-end', $label );
		}
		?>
	</div>
	<?php
}

/**
 * The Menu row that leads to practice, for people who can use it.
 *
 * @return array{0: string, 1: string, 2: string}|null URL, label and icon, or null.
 */
function chkm_practice_menu_row() {
	$mine = chkm_practice_workspaces_for_user();
	if ( ! $mine && ! chkm_practice_sources() ) {
		return null;
	}
	return array(
		chkm_app_url( array( 's' => 'practice' ) ),
		$mine ? __( 'Practice is on: open or end it', 'checkmate-checkin' ) : __( 'Practice check-in', 'checkmate-checkin' ),
		'dashicons-welcome-learn-more',
	);
}

/**
 * Messages of the practice screen.
 *
 * @return array<string, array{0: bool, 1: string}>
 */
function chkm_practice_messages() {
	return array(
		'practice_started' => array( true, __( 'Practice is ready. Everyone on the team can open it from Home.', 'checkmate-checkin' ) ),
		'practice_reset'   => array( true, __( 'Practice starts over: the sample families are back as they were.', 'checkmate-checkin' ) ),
		'practice_ended'   => array( true, __( 'Practice ended. The sample families and everything done with them are deleted.', 'checkmate-checkin' ) ),
		'practice_failed'  => array( false, __( 'That did not work. Please try again.', 'checkmate-checkin' ) ),
	);
}

/** App screen: practice guide, with start, start over and end. */
function chkm_render_app_practice() {
	$mine  = chkm_practice_workspaces_for_user();
	$taken = array();
	foreach ( $mine as $ws ) {
		$taken[] = (int) $ws->practice_of;
	}
	$sources = array_filter(
		chkm_practice_sources(),
		function ( $ws ) use ( $taken ) {
			return ! in_array( (int) $ws->id, $taken, true );
		}
	);
	?>
	<h1><?php esc_html_e( 'Practice check-in', 'checkmate-checkin' ); ?></h1>
	<?php
	chkm_hint(
		__( 'Practice is a private copy of your workspace with six sample families and one activity, Practice Sunday, open every day. Your team and rooms are copied in. Use it like a real Sunday: stations, Who\'s here, pickup codes, card numbers and alerts all work. Nothing is emailed or texted, real families can\'t be checked in here, and nothing shows in real reports. When you are done, end practice to delete it all.', 'checkmate-checkin' ),
		__( 'How practice works', 'checkmate-checkin' )
	);
	foreach ( $mine as $ws ) {
		chkm_render_practice_workspace( $ws );
	}
	if ( $sources ) {
		?>
		<div class="chkm-section">
			<h2><?php echo $mine ? esc_html__( 'Practice another workspace', 'checkmate-checkin' ) : esc_html__( 'Start practice', 'checkmate-checkin' ); ?></h2>
			<?php foreach ( $sources as $ws ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
					<?php chkm_practice_form_fields( 'start', (int) $ws->id ); ?>
					<button type="submit" class="chkm-button">
						<?php
						/* translators: %s: workspace name */
						echo esc_html( sprintf( __( 'Start practice for %s', 'checkmate-checkin' ), $ws->name ) );
						?>
					</button>
				</form>
			<?php endforeach; ?>
		</div>
		<?php
	} elseif ( ! $mine ) {
		echo '<p class="chkm-note">' . esc_html__( 'Ask a workspace admin or coordinator to start practice. It will show here when it is ready.', 'checkmate-checkin' ) . '</p>';
	}
}

/**
 * One practice workspace: where to go, what to try, and start over / end.
 *
 * @param object $ws Practice workspace row.
 */
function chkm_render_practice_workspace( $ws ) {
	$event  = chkm_practice_event( (int) $ws->id );
	$admin  = chkm_practice_may_end( $ws );
	$homes  = chkm_practice_households( (int) $ws->id );
	$open   = $event ? chkm_get_open_checkins( $event->id ) : array();
	$cards  = $event ? chkm_event_card_settings( $event ) : null;
	$here   = array();
	foreach ( $open as $row ) {
		$here[ (int) $row->household_id ][] = $row;
	}
	$checkin_url = $event ? chkm_app_url(
		array(
			's'     => 'checkin',
			'event' => (int) $event->id,
		)
	) : '';
	$code_of     = function ( $last ) use ( $homes ) {
		foreach ( $homes as $home ) {
			if ( $home->last === $last ) {
				return (string) $home->household_code;
			}
		}
		return '';
	};
	$pickup_of   = function ( $last ) use ( $homes, $here ) {
		foreach ( $homes as $home ) {
			if ( $home->last === $last && ! empty( $here[ (int) $home->id ] ) ) {
				return (string) $here[ (int) $home->id ][0]->pickup_code;
			}
		}
		return '';
	};
	?>
	<section class="chkm-section chkm-practice">
		<h2><?php chkm_render_workspace_badge( $ws ); ?></h2>
		<?php if ( $event ) : ?>
			<p class="chkm-button-row">
				<a class="chkm-button chkm-button-in" href="<?php echo esc_url( $checkin_url ); ?>"><?php esc_html_e( 'Open practice check-in', 'checkmate-checkin' ); ?></a>
				<a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( add_query_arg( 'chkm_view', 'roster', $checkin_url ) ); ?>">
					<?php
					/* translators: %d: people here now */
					echo esc_html( sprintf( __( "Who's here (%d)", 'checkmate-checkin' ), count( $open ) ) );
					?>
				</a>
			</p>
		<?php endif; ?>

		<?php if ( $admin ) : ?>
			<div class="chkm-practice-admin">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php chkm_practice_form_fields( 'reset', (int) $ws->id ); ?>
					<button type="submit" class="chkm-button chkm-button-secondary"><?php esc_html_e( 'Start over', 'checkmate-checkin' ); ?></button>
				</form>
				<?php chkm_render_practice_end_form( $ws, 'chkm-practice-end', __( 'End practice and delete it', 'checkmate-checkin' ) ); ?>
			</div>
			<p class="chkm-note"><?php esc_html_e( 'Start over puts the sample families back as they were and removes practice stations. End practice deletes everything in practice.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Try these', 'checkmate-checkin' ); ?></h3>
		<ol class="chkm-practice-steps">
			<li>
				<?php
				/* translators: %s: family code */
				echo wp_kses( sprintf( __( 'Check in the Garcia family: open practice check-in, type their family code %s and pick both children. Note the pickup code you get.', 'checkmate-checkin' ), '<code>' . esc_html( $code_of( 'Garcia' ) ) . '</code>' ), array( 'code' => array() ) );
				?>
			</li>
			<li><?php esc_html_e( 'Check in the Bennett family the same way, then find Noah\'s peanut allergy in Who\'s here.', 'checkmate-checkin' ); ?></li>
			<li>
				<?php
				/* translators: %s: pickup code */
				echo wp_kses( sprintf( __( 'Ethan Kim is already here. Check him out with pickup code %s, from Who\'s here or by typing it on the check-in screen.', 'checkmate-checkin' ), '<code>' . esc_html( $pickup_of( 'Kim' ) ) . '</code>' ), array( 'code' => array() ) );
				?>
			</li>
			<li><?php esc_html_e( 'Lily and Jack Thompson are here too. Rick Thompson may not pick them up: try checking them out with "Rick Thompson" as the person picking up, and see the warning.', 'checkmate-checkin' ); ?></li>
			<li><?php esc_html_e( 'Check in a new family as guests, with any made-up names and phone number.', 'checkmate-checkin' ); ?></li>
			<?php if ( $cards ) : ?>
				<li><?php esc_html_e( 'Give a child a card number at check-in, then check them out with the card instead of the pickup code.', 'checkmate-checkin' ); ?></li>
			<?php endif; ?>
			<li>
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: link to the Station screen */
						__( 'Make a phone or tablet a practice station from %s (choose this practice workspace), check a family in there, then leave station mode with your PIN.', 'checkmate-checkin' ),
						'<a href="' . esc_url( chkm_app_url( array( 's' => 'station' ) ) ) . '">' . esc_html__( 'Station', 'checkmate-checkin' ) . '</a>'
					),
					array( 'a' => array( 'href' => array() ) )
				);
				?>
			</li>
		</ol>

		<details class="chkm-practice-families">
			<summary><?php esc_html_e( 'Sample families and their codes', 'checkmate-checkin' ); ?></summary>
			<ul>
				<?php foreach ( $homes as $home ) : ?>
					<li>
						<strong><?php echo esc_html( $home->household_name ); ?></strong>
						<code><?php echo esc_html( $home->household_code ); ?></code>
						<?php if ( ! empty( $here[ (int) $home->id ] ) ) : ?>
							<span class="chkm-practice-here">
								<?php
								/* translators: %s: pickup code */
								echo esc_html( sprintf( __( 'Here now, pickup code %s', 'checkmate-checkin' ), $here[ (int) $home->id ][0]->pickup_code ) );
								?>
							</span>
						<?php endif; ?>
						<br><span class="chkm-meta"><?php echo esc_html( $home->people ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</details>

	</section>
	<?php
}

/**
 * A practice workspace's sample households, each with last (family name as
 * seeded) and people (a short line: children with ages and alerts).
 *
 * @param int $workspace_id Practice workspace id.
 * @return object[]
 */
function chkm_practice_households( $workspace_id ) {
	global $wpdb;
	$homes = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . chkm_table( 'households' ) . ' WHERE practice_ws = %d ORDER BY id ASC', absint( $workspace_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from chkm_table().
	$today = chkm_site_today();
	foreach ( $homes as $home ) {
		$home->last = ucfirst( (string) strtok( (string) $home->email, '@' ) );
		$bits       = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . chkm_table( 'members' ) . " WHERE household_id = %d AND active = 1 AND member_type = 'child' ORDER BY id ASC", (int) $home->id ) ) as $kid ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from chkm_table().
			$age  = $kid->birthdate ? (int) floor( chkm_age_in_months( $kid->birthdate, $today ) / 12 ) : null;
			$line = null === $age ? $kid->first_name : sprintf( /* translators: 1: name, 2: age in years */ __( '%1$s (%2$d)', 'checkmate-checkin' ), $kid->first_name, $age );
			if ( '' !== (string) $kid->alerts ) {
				$line .= ' ⚠ ' . $kid->alerts;
			}
			$bits[] = $line;
		}
		foreach ( chkm_blocked_pickup_names( (int) $home->id ) as $name ) {
			/* translators: %s: name */
			$bits[] = sprintf( __( 'Not allowed to pick up: %s', 'checkmate-checkin' ), $name );
		}
		$home->people = implode( ' · ', $bits );
	}
	return $homes;
}
