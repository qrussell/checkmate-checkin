<?php
/**
 * Workspaces: one per program (Sunday school check-in, VBS registration, a
 * volunteer team). People and households are shared by the whole site;
 * activities (events), their attendance and registrations belong to one
 * workspace.
 *
 * A workspace type is only a starting template: it switches modules on and
 * fills in defaults, and the admin can change any of it afterwards or save a
 * workspace's setup as a new template.
 *
 * Permissions come in three layers:
 *
 * - Site roles (WordPress roles, see roles.php). Administrators and CheckMate
 *   Managers (chkm_manage_workspaces) oversee every workspace, create
 *   organizations and choose their admins.
 * - Organization admins (organization_people). They create their
 *   organization's workspaces, approve its drafts and oversee them.
 * - Overseeing a workspace means seeing its name, owner and status and being
 *   able to approve, move, archive, transfer or delete it: never its people
 *   or check-ins. Every workspace has an owner (its creator by default) who
 *   is its Workspace admin. Looking inside without a role takes emergency
 *   access: a reason, an email to the owner, a log entry, one hour.
 * - Workspace roles. Each person gets one role per workspace; a role is a named
 *   bundle of the permissions in chkm_workspace_permissions(), editable per
 *   workspace. chkm_can() answers "may this person do X in this workspace?",
 *   and every handler asks it on every request. Nobody hands out a role, or
 *   ticks a permission in the grid, that they do not hold themselves.
 *
 * With self-serve on (CheckMate → Settings), any signed-in user can start a
 * workspace. It starts as a draft: only signed-in people can open its pages,
 * it is left off the front door list, and secure pickup, rooms and labels
 * stay off until an Administrator, Manager or organization admin approves it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option that holds templates saved from customized workspaces. */
define( 'CHKM_TEMPLATES_OPTION', 'chkm_workspace_templates' );

/** The role every workspace has that holds every permission and cannot be edited. */
define( 'CHKM_WORKSPACE_ADMIN_ROLE', 'admin' );

// ---------------------------------------------------------------------------
// Definitions
// ---------------------------------------------------------------------------

/**
 * Workspace permissions, in the order the role grid shows them.
 *
 * @return array<string, string> Permission key => label.
 */
function chkm_workspace_permissions() {
	return array(
		'edit_workspace'       => __( 'Edit workspace settings, roles and templates', 'checkmate-checkin' ),
		'assign_roles'         => __( 'Assign workspace roles to people', 'checkmate-checkin' ),
		'manage_activities'    => __( 'Create and edit activities', 'checkmate-checkin' ),
		'manage_registrations' => __( 'Manage registrations and waitlist', 'checkmate-checkin' ),
		'schedule_volunteers'  => __( 'Schedule volunteers', 'checkmate-checkin' ),
		'run_station'          => __( "Run a check-in station, see who's here", 'checkmate-checkin' ),
		'check_out'            => __( 'Check people out, override a pickup warning', 'checkmate-checkin' ),
		'see_medical'          => __( 'See medical, allergy and custody notes', 'checkmate-checkin' ),
		'see_contacts'         => __( 'See contact details (phone, email)', 'checkmate-checkin' ),
		'message_people'       => __( 'Message people (email, text)', 'checkmate-checkin' ),
		'send_alerts'          => __( 'Send urgent messages to families of everyone checked in', 'checkmate-checkin' ),
		'send_group_messages'  => __( 'Send group messages to families, registrants, volunteers and the team', 'checkmate-checkin' ),
		'view_reports'         => __( 'View reports, export CSV', 'checkmate-checkin' ),
		'own_shifts'           => __( 'See own shifts, accept, decline, swap', 'checkmate-checkin' ),
		'own_household'        => __( 'Register and check in own household', 'checkmate-checkin' ),
	);
}

/**
 * Permissions that open the CheckMate screens in wp-admin.
 *
 * @return string[]
 */
function chkm_admin_area_permissions() {
	return array( 'edit_workspace', 'assign_roles', 'manage_activities', 'manage_registrations', 'schedule_volunteers', 'view_reports' );
}

/**
 * Roles every new workspace starts with (the doc's default grid).
 *
 * @return array<string, array{label: string, permissions: string[]}>
 */
function chkm_default_workspace_roles() {
	$all = array_keys( chkm_workspace_permissions() );
	return array(
		CHKM_WORKSPACE_ADMIN_ROLE => array(
			'label'       => __( 'Workspace admin', 'checkmate-checkin' ),
			'permissions' => $all,
		),
		'coordinator'             => array(
			'label'       => __( 'Coordinator', 'checkmate-checkin' ),
			'permissions' => array_values( array_diff( $all, array( 'edit_workspace', 'assign_roles' ) ) ),
		),
		'staff'                   => array(
			'label'       => __( 'Staff', 'checkmate-checkin' ),
			'permissions' => array( 'run_station', 'check_out', 'see_medical', 'own_shifts', 'own_household' ),
		),
		'volunteer'               => array(
			'label'       => __( 'Volunteer', 'checkmate-checkin' ),
			'permissions' => array( 'own_shifts', 'own_household' ),
		),
		'member'                  => array(
			'label'       => __( 'Member', 'checkmate-checkin' ),
			'permissions' => array( 'own_household' ),
		),
	);
}

/**
 * Modules a workspace can switch on. "available" is false for modules a later
 * phase builds: they can be switched on already, but do nothing yet.
 *
 * @return array<string, array{label: string, description: string, available: bool}>
 */
function chkm_workspace_modules() {
	$modules = array(
		'registration'  => array(
			'label'       => __( 'Registration', 'checkmate-checkin' ),
			'description' => __( 'People sign up ahead of time, with questions, capacity and a waitlist.', 'checkmate-checkin' ),
			'available'   => true,
		),
		'checkin'       => array(
			'label'       => __( 'Check-in', 'checkmate-checkin' ),
			'description' => __( 'People check in and out from a phone with the QR code.', 'checkmate-checkin' ),
			'available'   => true,
		),
		'secure_pickup' => array(
			'label'       => __( 'Secure pickup', 'checkmate-checkin' ),
			'description' => __( 'Children get a pickup code at check-in that is needed to check them out.', 'checkmate-checkin' ),
			'available'   => true,
		),
		'rooms'         => array(
			'label'       => __( 'Rooms and ratios', 'checkmate-checkin' ),
			'description' => __( 'Rooms or groups with age or grade rules and capacity; children are placed at check-in.', 'checkmate-checkin' ),
			'available'   => true,
		),
		'cards'         => array(
			'label'       => __( 'Card numbers', 'checkmate-checkin' ),
			'description' => __( 'The check-in table hands out numbered cards: each child\'s card number is entered at check-in, and staff can check a child out with it.', 'checkmate-checkin' ),
			'available'   => true,
		),
		'volunteers'    => array(
			'label'       => __( 'Volunteer shifts', 'checkmate-checkin' ),
			'description' => __( 'Positions each activity needs, scheduling, accept or decline, reminders, blockout dates and swaps.', 'checkmate-checkin' ),
			'available'   => true,
		),
		'labels'        => array(
			'label'       => __( 'Labels', 'checkmate-checkin' ),
			'description' => __( 'Name labels with alerts and pickup codes, printed from a station.', 'checkmate-checkin' ),
			'available'   => true,
		),
		'messaging'     => array(
			'label'       => __( 'Messages with families', 'checkmate-checkin' ),
			'description' => __( 'Staff message the family of someone checked in, and the family replies in the app. Every conversation is shared with the workspace owner and staff, and kept in the log.', 'checkmate-checkin' ),
			'available'   => true,
		),
	);
	/**
	 * Modules a workspace can switch on. Add-ons add their own here.
	 *
	 * @param array $modules Key => label, description, available.
	 */
	return (array) apply_filters( 'chkm_workspace_modules', $modules );
}

/**
 * Who can use a workspace's links.
 *
 * @return array<string, string>
 */
function chkm_workspace_audiences() {
	return array(
		'public'  => __( 'Anyone with the link', 'checkmate-checkin' ),
		'members' => __( 'Signed-in site members', 'checkmate-checkin' ),
		'invited' => __( 'Invited people only', 'checkmate-checkin' ),
	);
}

/**
 * Workspace types: starting templates. "preset" is the check-in preset new
 * activities in the workspace start with (see chkm_event_presets()).
 *
 * @return array<string, array{label: string, example: string, modules: string[], audience: string, preset: string, color: string, icon: string}>
 */
function chkm_workspace_types() {
	return array(
		'kids'       => array(
			'label'    => __( 'Kids check-in', 'checkmate-checkin' ),
			'example'  => __( 'Sunday school, nursery, youth night', 'checkmate-checkin' ),
			'modules'  => array( 'checkin', 'secure_pickup', 'rooms', 'labels', 'messaging' ),
			'audience' => 'public',
			'preset'   => 'kids',
			'color'    => '#2e7d32',
			'icon'     => 'smiley',
		),
		'event'      => array(
			'label'    => __( 'Event registration', 'checkmate-checkin' ),
			'example'  => __( 'VBS, retreat, banquet, class', 'checkmate-checkin' ),
			'modules'  => array( 'registration', 'checkin', 'messaging' ),
			'audience' => 'public',
			'preset'   => 'general',
			'color'    => '#1565c0',
			'icon'     => 'tickets-alt',
		),
		'volunteer'  => array(
			'label'    => __( 'Volunteer management', 'checkmate-checkin' ),
			'example'  => __( 'Greeters, kitchen, kids team', 'checkmate-checkin' ),
			'modules'  => array( 'checkin', 'volunteers', 'messaging' ),
			'audience' => 'members',
			'preset'   => 'general',
			'color'    => '#6a1b9a',
			'icon'     => 'groups',
		),
		'signup'     => array(
			'label'    => __( 'Sign-up sheet', 'checkmate-checkin' ),
			'example'  => __( 'Potluck dishes, carpool, meal train', 'checkmate-checkin' ),
			'modules'  => array( 'registration' ),
			'audience' => 'public',
			'preset'   => 'general',
			'color'    => '#ef6c00',
			'icon'     => 'clipboard',
		),
		'roster'     => array(
			'label'    => __( 'Membership roster', 'checkmate-checkin' ),
			'example'  => __( 'Daycare, school class, club', 'checkmate-checkin' ),
			'modules'  => array( 'checkin', 'secure_pickup', 'rooms', 'messaging' ),
			'audience' => 'invited',
			'preset'   => 'kids',
			'color'    => '#00838f',
			'icon'     => 'id-alt',
		),
		'attendance' => array(
			'label'    => __( 'General attendance', 'checkmate-checkin' ),
			'example'  => __( 'Small groups, classes, meetings', 'checkmate-checkin' ),
			'modules'  => array( 'checkin', 'messaging' ),
			'audience' => 'public',
			'preset'   => 'general',
			'color'    => '#546e7a',
			'icon'     => 'yes-alt',
		),
	);
}

/**
 * Dashicons a workspace can use on its tile.
 *
 * @return string[]
 */
function chkm_workspace_icons() {
	return array( 'smiley', 'tickets-alt', 'groups', 'clipboard', 'id-alt', 'yes-alt', 'heart', 'calendar-alt', 'welcome-learn-more', 'star-filled', 'megaphone', 'food', 'admin-home', 'universal-access', 'book' );
}

/**
 * Values allowed in workspaces.status. A draft was started by someone through
 * self-serve and waits for approval; an archived workspace's links are off.
 */
function chkm_workspace_statuses() {
	return array( 'draft', 'active', 'archived', 'suspended' );
}

// ---------------------------------------------------------------------------
// Pure helpers
// ---------------------------------------------------------------------------

/**
 * A color as #rrggbb, or the fallback.
 *
 * @param mixed  $color    Typed color.
 * @param string $fallback Used when $color is not a hex color.
 * @return string
 */
function chkm_sanitize_color( $color, $fallback = '#546e7a' ) {
	$color = strtolower( trim( (string) $color ) );
	if ( preg_match( '/^#([0-9a-f]{3})$/', $color, $m ) ) {
		$color = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
	}
	return preg_match( '/^#[0-9a-f]{6}$/', $color ) ? $color : $fallback;
}

/**
 * Keep only known permission keys, in the grid's order.
 *
 * @param mixed $permissions Submitted keys.
 * @return string[]
 */
function chkm_sanitize_permissions( $permissions ) {
	$given = is_array( $permissions ) ? array_map( 'strval', $permissions ) : array();
	return array_values( array_intersect( array_keys( chkm_workspace_permissions() ), $given ) );
}

/**
 * Keep only known module keys, in the module list's order.
 *
 * @param mixed $modules Submitted keys.
 * @return string[]
 */
function chkm_sanitize_modules( $modules ) {
	$given = is_array( $modules ) ? array_map( 'strval', $modules ) : array();
	return array_values( array_intersect( array_keys( chkm_workspace_modules() ), $given ) );
}

/**
 * Clean a workspace form into column values.
 *
 * @param array $data name, ws_type, color, icon, audience, modules[], status.
 * @return array|false Column values, or false without a name.
 */
function chkm_sanitize_workspace( array $data ) {
	$name = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) ( $data['name'] ?? '' ) ) ) );
	if ( '' === $name ) {
		return false;
	}
	$types = chkm_workspace_types();
	$type  = array_key_exists( $data['ws_type'] ?? '', $types ) ? $data['ws_type'] : 'attendance';
	$icon  = in_array( $data['icon'] ?? '', chkm_workspace_icons(), true ) ? $data['icon'] : $types[ $type ]['icon'];
	return array(
		'name'     => mb_substr( $name, 0, 191 ),
		'ws_type'  => $type,
		'color'    => chkm_sanitize_color( $data['color'] ?? '', $types[ $type ]['color'] ),
		'icon'     => $icon,
		'audience' => array_key_exists( $data['audience'] ?? '', chkm_workspace_audiences() ) ? $data['audience'] : $types[ $type ]['audience'],
		'modules'  => wp_json_encode( chkm_sanitize_modules( $data['modules'] ?? $types[ $type ]['modules'] ) ),
		'status'   => in_array( $data['status'] ?? '', chkm_workspace_statuses(), true ) ? $data['status'] : 'active',
	);
}

/**
 * A workspace's modules.
 *
 * @param object $workspace Workspace row.
 * @return string[]
 */
function chkm_workspace_module_list( $workspace ) {
	$modules = json_decode( (string) ( $workspace->modules ?? '' ), true );
	return chkm_sanitize_modules( is_array( $modules ) ? $modules : array() );
}

/**
 * Whether a workspace has a module switched on.
 *
 * @param object|null $workspace Workspace row.
 * @param string      $module    Module key.
 * @return bool
 */
function chkm_workspace_has_module( $workspace, $module ) {
	return $workspace && in_array( $module, chkm_workspace_module_list( $workspace ), true );
}

/**
 * The activity rules a workspace's modules force: a module that is off turns
 * the matching rule off on every activity.
 *
 * @param string[] $modules The workspace's modules.
 * @return array<string, int> Column => 0 for each rule that must be off.
 */
function chkm_rules_forced_off( array $modules ) {
	$off = array();
	if ( ! in_array( 'registration', $modules, true ) ) {
		$off['registration_enabled'] = 0;
	}
	if ( ! in_array( 'checkin', $modules, true ) ) {
		$off['checkin_enabled'] = 0;
	}
	if ( ! in_array( 'secure_pickup', $modules, true ) ) {
		$off['secure_checkout'] = 0;
	}
	return $off;
}

/**
 * Whether a person may use a workspace's public pages (check-in, sign-up).
 *
 * @param string $audience     The workspace's audience.
 * @param bool   $signed_in    The person is signed in.
 * @param bool   $is_included  The person holds a workspace role that lets them
 *                             register and check in their household.
 * @return string ok, sign_in (they must sign in first) or denied.
 */
function chkm_audience_decision( $audience, $signed_in, $is_included ) {
	if ( 'members' === $audience ) {
		return $signed_in ? 'ok' : 'sign_in';
	}
	if ( 'invited' === $audience ) {
		if ( ! $signed_in ) {
			return 'sign_in';
		}
		return $is_included ? 'ok' : 'denied';
	}
	return 'ok';
}

/**
 * A role key for a new custom role, unique among the workspace's roles.
 *
 * @param string   $label Role name.
 * @param string[] $taken Keys already used.
 * @return string
 */
function chkm_new_role_key( $label, array $taken ) {
	$base = strtolower( (string) preg_replace( '/[^A-Za-z0-9]+/', '_', (string) $label ) );
	$base = trim( substr( $base, 0, 30 ), '_' );
	if ( '' === $base ) {
		$base = 'role';
	}
	$key = $base;
	$n   = 2;
	while ( in_array( $key, $taken, true ) ) {
		$key = $base . '_' . $n;
		++$n;
	}
	return $key;
}

/**
 * Clean a saved template.
 *
 * @param mixed $template label, ws_type, modules, audience, roles.
 * @return array|null
 */
function chkm_sanitize_template( $template ) {
	if ( ! is_array( $template ) ) {
		return null;
	}
	$label = trim( wp_strip_all_tags( (string) ( $template['label'] ?? '' ) ) );
	$types = chkm_workspace_types();
	if ( '' === $label || ! isset( $types[ $template['ws_type'] ?? '' ] ) ) {
		return null;
	}
	$roles = array();
	foreach ( (array) ( $template['roles'] ?? array() ) as $key => $role ) {
		$key = strtolower( (string) preg_replace( '/[^A-Za-z0-9_]/', '', (string) $key ) );
		if ( '' === $key || ! is_array( $role ) ) {
			continue;
		}
		$role_label    = trim( wp_strip_all_tags( (string) ( $role['label'] ?? '' ) ) );
		$roles[ $key ] = array(
			'label'       => '' !== $role_label ? mb_substr( $role_label, 0, 100 ) : $key,
			'permissions' => CHKM_WORKSPACE_ADMIN_ROLE === $key ? array_keys( chkm_workspace_permissions() ) : chkm_sanitize_permissions( $role['permissions'] ?? array() ),
		);
	}
	if ( ! isset( $roles[ CHKM_WORKSPACE_ADMIN_ROLE ] ) ) {
		$defaults = chkm_default_workspace_roles();
		$roles    = array( CHKM_WORKSPACE_ADMIN_ROLE => $defaults[ CHKM_WORKSPACE_ADMIN_ROLE ] ) + $roles;
	}
	return array(
		'label'    => mb_substr( $label, 0, 100 ),
		'ws_type'  => $template['ws_type'],
		'modules'  => chkm_sanitize_modules( $template['modules'] ?? array() ),
		'audience' => array_key_exists( $template['audience'] ?? '', chkm_workspace_audiences() ) ? $template['audience'] : 'public',
		'roles'    => $roles,
	);
}

/**
 * Which workspace each migrated event goes to, and the modules that workspace
 * needs so nothing an event already uses is switched off.
 *
 * @param object[] $events Events with id, preset, registration_enabled, secure_checkout.
 * @return array<string, array{ws_type: string, name: string, event_ids: int[], modules: string[]}>
 *         Keyed by preset (kids, general); a preset with no events is left out.
 */
function chkm_workspace_migration_plan( array $events ) {
	$types = chkm_workspace_types();
	$plan  = array();
	foreach ( $events as $event ) {
		$preset = 'kids' === $event->preset ? 'kids' : 'general';
		if ( ! isset( $plan[ $preset ] ) ) {
			$type            = 'kids' === $preset ? 'kids' : 'event';
			$plan[ $preset ] = array(
				'ws_type'   => $type,
				'name'      => 'kids' === $preset ? __( 'Kids check-in', 'checkmate-checkin' ) : __( 'Events', 'checkmate-checkin' ),
				'event_ids' => array(),
				'modules'   => $types[ $type ]['modules'],
			);
		}
		$plan[ $preset ]['event_ids'][] = (int) $event->id;
		if ( ! empty( $event->registration_enabled ) ) {
			$plan[ $preset ]['modules'][] = 'registration';
		}
		if ( ! empty( $event->secure_checkout ) ) {
			$plan[ $preset ]['modules'][] = 'secure_pickup';
		}
		$plan[ $preset ]['modules'][] = 'checkin';
	}
	foreach ( $plan as $preset => $item ) {
		$plan[ $preset ]['modules'] = chkm_sanitize_modules( array_unique( $item['modules'] ) );
	}
	return $plan;
}

// ---------------------------------------------------------------------------
// Workspaces
// ---------------------------------------------------------------------------

/**
 * Create a workspace with its own secret key and starting roles.
 *
 * @param array      $data  Output of chkm_sanitize_workspace().
 * @param array|null $roles Roles to start with (key => label, permissions);
 *                          the default roles when null.
 * @return int|false New workspace id, or false on failure.
 */
function chkm_create_workspace( array $data, $roles = null ) {
	global $wpdb;
	if ( empty( $data['name'] ) ) {
		return false;
	}
	$now = current_time( 'mysql', true );
	$id  = 0;
	for ( $try = 0; $try < 5 && ! $id; $try++ ) {
		$row = array_merge(
			array( 'organization_id' => chkm_default_organization_id() ),
			$data,
			array(
				'secret_key' => chkm_generate_secret_key(),
				'created_by' => get_current_user_id() ? get_current_user_id() : null,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		if ( $wpdb->insert( chkm_table( 'workspaces' ), $row ) ) {
			$id = (int) $wpdb->insert_id;
		}
	}
	if ( ! $id ) {
		return false;
	}
	chkm_log( 'workspace_created', $id, 'workspace', $id, array( 'name' => $data['name'] ) );
	$sort = 0;
	foreach ( ( null === $roles ? chkm_default_workspace_roles() : $roles ) as $key => $role ) {
		chkm_save_workspace_role( $id, $key, $role['label'], $role['permissions'], $sort++ );
	}
	return $id;
}

/**
 * Update a workspace. Modules switched off turn the matching rule off on all
 * of its activities.
 *
 * @param int   $id   Workspace id.
 * @param array $data Output of chkm_sanitize_workspace().
 * @return bool
 */
function chkm_update_workspace( $id, array $data ) {
	global $wpdb;
	$before = chkm_get_workspace( $id );
	unset( $data['secret_key'], $data['created_by'], $data['created_at'], $data['organization_id'] );
	$data['updated_at'] = current_time( 'mysql', true );
	$ok                 = false !== $wpdb->update( chkm_table( 'workspaces' ), $data, array( 'id' => absint( $id ) ) );
	if ( $ok && isset( $data['modules'] ) ) {
		$modules = chkm_sanitize_modules( json_decode( (string) $data['modules'], true ) );
		$off     = chkm_rules_forced_off( $modules );
		if ( $off ) {
			$wpdb->update( chkm_table( 'events' ), $off, array( 'workspace_id' => absint( $id ) ) );
		}
		if ( $before && in_array( 'checkin', $modules, true ) && ! chkm_workspace_has_module( $before, 'checkin' ) ) {
			// Check-in was switched back on: every activity takes check-ins again.
			$wpdb->update( chkm_table( 'events' ), array( 'checkin_enabled' => 1 ), array( 'workspace_id' => absint( $id ) ) );
		}
	}
	if ( $ok && $before ) {
		$changes = array();
		foreach ( $data as $key => $value ) {
			if ( 'updated_at' !== $key && isset( $before->$key ) && (string) $before->$key !== (string) $value ) {
				$changes[ $key ] = array( (string) $before->$key, (string) $value );
			}
		}
		if ( $changes ) {
			chkm_log( 'workspace_updated', $id, 'workspace', $id, $changes );
		}
	}
	return $ok;
}

/**
 * One workspace.
 *
 * @param int $id Workspace id.
 * @return object|null
 */
function chkm_get_workspace( $id ) {
	global $wpdb;
	$id = absint( $id );
	if ( ! $id ) {
		return null;
	}
	$table = chkm_table( 'workspaces' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
}

/**
 * Workspaces by name.
 *
 * @param array $args status (one status or a list; every status when empty), ids (limit to these),
 *                    practice ('' leaves practice workspaces out, the default; 'any' includes
 *                    them; 'only' returns only them).
 * @return object[]
 */
function chkm_get_workspaces( array $args = array() ) {
	global $wpdb;
	$table  = chkm_table( 'workspaces' );
	$status = array_values( array_intersect( (array) ( $args['status'] ?? array() ), chkm_workspace_statuses() ) );
	$where  = $status ? "WHERE status IN ('" . implode( "','", $status ) . "')" : 'WHERE 1=1';
	$prac   = (string) ( $args['practice'] ?? '' );
	if ( 'any' !== $prac ) {
		$where .= 'only' === $prac ? ' AND is_practice = 1' : ' AND is_practice = 0';
	}
	if ( isset( $args['ids'] ) ) {
		$ids = array_filter( array_map( 'absint', (array) $args['ids'] ) );
		if ( ! $ids ) {
			return array();
		}
		$where .= ' AND id IN (' . implode( ',', $ids ) . ')';
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $where built from prepare() and integers.
	return (array) $wpdb->get_results( "SELECT * FROM {$table} {$where} ORDER BY status ASC, name ASC" );
}

/**
 * The workspace an activity belongs to.
 *
 * @param object $event Event row.
 * @return object|null
 */
function chkm_event_workspace( $event ) {
	return ( $event && ! empty( $event->workspace_id ) ) ? chkm_get_workspace( $event->workspace_id ) : null;
}

/**
 * Number of activities in a workspace.
 *
 * @param int $id Workspace id.
 * @return int
 */
function chkm_count_workspace_events( $id ) {
	global $wpdb;
	$table = chkm_table( 'events' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE workspace_id = %d", absint( $id ) ) );
}

/**
 * Check-ins kept from a workspace's deleted activities.
 *
 * @param int $id Workspace id.
 * @return int
 */
function chkm_count_workspace_history( $id ) {
	global $wpdb;
	$table = chkm_table( 'attendance' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE workspace_id = %d", absint( $id ) ) );
}

/**
 * Delete a workspace that has no activities and no check-in history, with its
 * roles and people. A workspace with activities or history is archived
 * instead, or deleted with everything by chkm_force_delete_workspace().
 *
 * @param int $id Workspace id.
 * @return bool False if it has activities or history, or could not be deleted.
 */
function chkm_delete_workspace( $id ) {
	$id = absint( $id );
	if ( ! $id || chkm_count_workspace_events( $id ) > 0 || chkm_count_workspace_history( $id ) > 0 ) {
		return false;
	}
	$ws = chkm_get_workspace( $id );
	$ok = chkm_delete_workspace_rows( $id );
	if ( $ok ) {
		chkm_log( 'workspace_deleted', null, 'workspace', $id, array( 'name' => $ws ? $ws->name : '' ) );
	}
	return $ok;
}

/**
 * Delete a workspace with everything in it: its activities with their
 * check-ins, registrations and permission slips, its rooms, stations, team,
 * messages, alerts and practice copy. Families' own households are kept (they
 * can belong to other workspaces); only their link to this one goes. The
 * deletion is logged site-wide, so it outlives the workspace. Callers check
 * the permission and the typed confirmation.
 *
 * @param object $ws     Workspace row.
 * @param string $reason Optional note for the log.
 * @return bool
 */
function chkm_force_delete_workspace( $ws, $reason = '' ) {
	global $wpdb;
	$id      = absint( $ws->id );
	$events  = chkm_get_events(
		array(
			'workspace_ids' => array( $id ),
			'limit'         => 500,
		)
	);
	$details = array(
		'name'       => $ws->name,
		'owner_id'   => (int) $ws->owner_id,
		'activities' => count( $events ),
		'checkins'   => chkm_count_workspace_history( $id ),
	);
	if ( '' !== trim( $reason ) ) {
		$details['reason'] = mb_substr( sanitize_text_field( $reason ), 0, 200 );
	}
	foreach ( $events as $event ) {
		chkm_force_delete_event( $event, $reason );
	}
	if ( function_exists( 'chkm_end_practice' ) ) {
		$table = chkm_table( 'workspaces' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE is_practice = 1 AND practice_of = %d", $id ) ) as $practice ) {
			chkm_end_practice( $practice );
		}
	}
	$ok = chkm_delete_workspace_rows( $id, true );
	if ( $ok ) {
		chkm_log( 'workspace_force_deleted', null, 'workspace', $id, $details );
	}
	return $ok;
}

/**
 * Remove a workspace's rows.
 *
 * @param int  $id  Workspace id.
 * @param bool $all Also everything left from its activities and messages.
 * @return bool Whether the workspace row was deleted.
 */
function chkm_delete_workspace_rows( $id, $all = false ) {
	global $wpdb;
	$where = array( 'workspace_id' => $id );
	if ( $all ) {
		$t   = static function ( $name ) {
			return chkm_table( $name );
		};
		$ids = static function ( $table ) use ( $wpdb, $id ) {
			$tbl = chkm_table( $table );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
			return implode( ',', array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tbl} WHERE workspace_id = %d", $id ) ) ) );
		};
		$children = array(
			'registrations' => array( 'registration_people', 'registration_id' ),
			'alerts'        => array( 'alert_recipients', 'alert_id' ),
			'conversations' => array( 'conversation_messages', 'conversation_id' ),
		);
		foreach ( $children as $parent => $child ) {
			$in = $ids( $parent );
			if ( '' !== $in ) {
				$wpdb->query( "DELETE FROM {$t( $child[0] )} WHERE {$child[1]} IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- fixed names, integer ids.
			}
		}
		foreach ( array( 'attendance', 'slips', 'registrations', 'alerts', 'conversations', 'broadcasts', 'headcounts', 'followups', 'clearances', 'lessons', 'child_notes', 'sync_links', 'pickup_shares', 'positions', 'assignments', 'room_staff', 'rooms', 'stations', 'invites', 'access_grants', 'events' ) as $table ) {
			$wpdb->delete( chkm_table( $table ), $where );
		}
		if ( function_exists( 'chkm_put_ws_branding' ) ) {
			chkm_put_ws_branding( $id, array() );
		}
	}
	$wpdb->delete( chkm_table( 'workspace_people' ), $where );
	$wpdb->delete( chkm_table( 'workspace_roles' ), $where );
	$wpdb->delete( chkm_table( 'household_workspaces' ), $where );
	$ok = (bool) $wpdb->delete( chkm_table( 'workspaces' ), array( 'id' => $id ) );
	if ( $ok ) {
		chkm_reset_permission_cache();
	}
	return $ok;
}

/**
 * Whether the current user may delete a workspace with everything in it:
 * its owner, its admins (Edit workspace), or whoever oversees it.
 *
 * @param object $ws Workspace row.
 * @return bool
 */
function chkm_may_force_delete_workspace( $ws ) {
	return $ws && ( (int) $ws->owner_id === get_current_user_id() || chkm_can( 'edit_workspace', (int) $ws->id ) || chkm_oversees_workspace( $ws ) );
}

/**
 * Give a workspace a new secret key. Its old link stops working.
 *
 * @param int $id Workspace id.
 * @return string|false The new key, or false on failure.
 */
function chkm_regenerate_workspace_key( $id ) {
	global $wpdb;
	$key = chkm_generate_secret_key();
	$ok  = $wpdb->update(
		chkm_table( 'workspaces' ),
		array(
			'secret_key' => $key,
			'updated_at' => current_time( 'mysql', true ),
		),
		array( 'id' => absint( $id ) )
	);
	if ( $ok ) {
		chkm_log( 'workspace_key_regenerated', $id, 'workspace', $id );
	}
	return $ok ? $key : false;
}

// ---------------------------------------------------------------------------
// Workspace roles
// ---------------------------------------------------------------------------

/**
 * A workspace's roles in grid order, with permissions decoded.
 *
 * @param int $workspace_id Workspace id.
 * @return array<string, object> Role key => row (label, permissions array, is_custom).
 */
function chkm_get_workspace_roles( $workspace_id ) {
	global $wpdb;
	$table = chkm_table( 'workspace_roles' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$rows     = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE workspace_id = %d ORDER BY sort_order ASC, id ASC", absint( $workspace_id ) ) );
	$defaults = chkm_default_workspace_roles();
	$roles    = array();
	foreach ( $rows as $row ) {
		$perms                   = json_decode( (string) $row->permissions, true );
		$row->permissions        = CHKM_WORKSPACE_ADMIN_ROLE === $row->role_key ? array_keys( chkm_workspace_permissions() ) : chkm_sanitize_permissions( is_array( $perms ) ? $perms : array() );
		$row->is_custom          = ! isset( $defaults[ $row->role_key ] );
		$roles[ $row->role_key ] = $row;
	}
	return $roles;
}

/**
 * Create or update a role. The workspace admin role always keeps every permission.
 *
 * @param int      $workspace_id Workspace id.
 * @param string   $key          Role key.
 * @param string   $label        Role name.
 * @param string[] $permissions  Permission keys.
 * @param int|null $sort         Position in the grid; kept when null.
 * @return bool
 */
function chkm_save_workspace_role( $workspace_id, $key, $label, array $permissions, $sort = null ) {
	global $wpdb;
	$key   = strtolower( (string) preg_replace( '/[^A-Za-z0-9_]/', '', (string) $key ) );
	$label = mb_substr( trim( wp_strip_all_tags( (string) $label ) ), 0, 100 );
	if ( '' === $key || '' === $label ) {
		return false;
	}
	$perms = CHKM_WORKSPACE_ADMIN_ROLE === $key ? array_keys( chkm_workspace_permissions() ) : chkm_sanitize_permissions( $permissions );
	$table = chkm_table( 'workspace_roles' );
	$now   = current_time( 'mysql', true );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE workspace_id = %d AND role_key = %s", absint( $workspace_id ), $key ) );
	if ( $existing ) {
		$row = array(
			'label'       => $label,
			'permissions' => wp_json_encode( $perms ),
			'updated_at'  => $now,
		);
		if ( null !== $sort ) {
			$row['sort_order'] = (int) $sort;
		}
		$ok  = false !== $wpdb->update( $table, $row, array( 'id' => (int) $existing->id ) );
		$old = json_decode( (string) $existing->permissions, true );
		if ( $ok && ( $label !== $existing->label || chkm_sanitize_permissions( is_array( $old ) ? $old : array() ) !== $perms ) ) {
			chkm_log(
				'role_updated',
				$workspace_id,
				'role',
				(int) $existing->id,
				array(
					'role'    => $key,
					'label'   => $label,
					'added'   => array_values( array_diff( $perms, is_array( $old ) ? $old : array() ) ),
					'removed' => array_values( array_diff( is_array( $old ) ? $old : array(), $perms ) ),
				)
			);
		}
	} else {
		$ok = (bool) $wpdb->insert(
			$table,
			array(
				'workspace_id' => absint( $workspace_id ),
				'role_key'     => $key,
				'label'        => $label,
				'permissions'  => wp_json_encode( $perms ),
				'sort_order'   => null !== $sort ? (int) $sort : 100,
				'created_at'   => $now,
				'updated_at'   => $now,
			)
		);
		if ( $ok ) {
			chkm_log(
				'role_created',
				$workspace_id,
				'role',
				(int) $wpdb->insert_id,
				array(
					'role'        => $key,
					'label'       => $label,
					'permissions' => $perms,
				)
			);
		}
	}
	chkm_reset_permission_cache();
	return $ok;
}

/**
 * Delete a custom role nobody holds.
 *
 * @param int    $workspace_id Workspace id.
 * @param string $key          Role key.
 * @return bool False for a default role or one people still hold.
 */
function chkm_delete_workspace_role( $workspace_id, $key ) {
	global $wpdb;
	if ( isset( chkm_default_workspace_roles()[ $key ] ) ) {
		return false;
	}
	$people = chkm_table( 'workspace_people' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$held = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$people} WHERE workspace_id = %d AND role_key = %s", absint( $workspace_id ), $key ) );
	if ( $held > 0 ) {
		return false;
	}
	$ok = (bool) $wpdb->delete(
		chkm_table( 'workspace_roles' ),
		array(
			'workspace_id' => absint( $workspace_id ),
			'role_key'     => $key,
		)
	);
	if ( $ok ) {
		chkm_log( 'role_deleted', $workspace_id, 'role', 0, array( 'role' => $key ) );
		chkm_reset_permission_cache();
	}
	return $ok;
}

// ---------------------------------------------------------------------------
// People in workspaces
// ---------------------------------------------------------------------------

/**
 * People who hold a role in a workspace, by name.
 *
 * @param int $workspace_id Workspace id.
 * @return object[] Rows with user_id, role_key, display_name, user_email, user_login.
 */
function chkm_get_workspace_people( $workspace_id ) {
	global $wpdb;
	$table = chkm_table( 'workspace_people' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table() and $wpdb.
	$sql = $wpdb->prepare( "SELECT p.*, u.display_name, u.user_email, u.user_login FROM {$table} p JOIN {$wpdb->users} u ON u.ID = p.user_id WHERE p.workspace_id = %d ORDER BY u.display_name ASC", absint( $workspace_id ) );
	return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
}

/**
 * Give a person a role in a workspace, or change it.
 *
 * @param int    $workspace_id Workspace id.
 * @param int    $user_id      WordPress user id.
 * @param string $role_key     One of the workspace's roles.
 * @return bool
 */
function chkm_set_workspace_role( $workspace_id, $user_id, $role_key ) {
	global $wpdb;
	$workspace_id = absint( $workspace_id );
	$user_id      = absint( $user_id );
	$roles        = chkm_get_workspace_roles( $workspace_id );
	if ( ! $workspace_id || ! $user_id || ! isset( $roles[ $role_key ] ) ) {
		return false;
	}
	$table = chkm_table( 'workspace_people' );
	$now   = current_time( 'mysql', true );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE workspace_id = %d AND user_id = %d", $workspace_id, $user_id ) );
	if ( $existing ) {
		if ( $existing->role_key === $role_key ) {
			return true;
		}
		$ok = false !== $wpdb->update(
			$table,
			array(
				'role_key'   => $role_key,
				'updated_at' => $now,
			),
			array( 'id' => (int) $existing->id )
		);
	} else {
		$ok = (bool) $wpdb->insert(
			$table,
			array(
				'workspace_id' => $workspace_id,
				'user_id'      => $user_id,
				'role_key'     => $role_key,
				'added_by'     => get_current_user_id() ? get_current_user_id() : null,
				'created_at'   => $now,
				'updated_at'   => $now,
			)
		);
	}
	if ( $ok ) {
		chkm_log(
			'role_granted',
			$workspace_id,
			'user',
			$user_id,
			array(
				'role' => $role_key,
				'from' => $existing ? $existing->role_key : '',
			)
		);
		chkm_reset_permission_cache();
	}
	return $ok;
}

/**
 * Take a person out of a workspace.
 *
 * @param int $workspace_id Workspace id.
 * @param int $user_id      WordPress user id.
 * @return bool
 */
function chkm_remove_workspace_person( $workspace_id, $user_id ) {
	global $wpdb;
	$ok = (bool) $wpdb->delete(
		chkm_table( 'workspace_people' ),
		array(
			'workspace_id' => absint( $workspace_id ),
			'user_id'      => absint( $user_id ),
		)
	);
	if ( $ok ) {
		chkm_log( 'role_removed', $workspace_id, 'user', $user_id );
		chkm_reset_permission_cache();
	}
	return $ok;
}

// ---------------------------------------------------------------------------
// Permission checks
// ---------------------------------------------------------------------------

/** Forget cached permissions, after roles or people change. */
function chkm_reset_permission_cache() {
	$GLOBALS['chkm_permission_cache'] = array();
	$GLOBALS['chkm_org_admin_cache']  = array();
}

/**
 * Every workspace permission a user holds, by workspace: from their role in
 * each workspace, and every permission in a workspace they opened with
 * emergency access (until it ends). Being a site Administrator, a CheckMate
 * Manager or an organization admin adds nothing here: workspaces are private
 * to their members (see chkm_oversees_workspace()).
 *
 * @param int $user_id WordPress user id.
 * @return array<int, string[]> Workspace id => permission keys.
 */
function chkm_user_workspace_permissions( $user_id ) {
	global $wpdb;
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return array();
	}
	if ( isset( $GLOBALS['chkm_permission_cache'][ $user_id ] ) ) {
		return $GLOBALS['chkm_permission_cache'][ $user_id ];
	}
	$all    = array_keys( chkm_workspace_permissions() );
	$people = chkm_table( 'workspace_people' );
	$roles  = chkm_table( 'workspace_roles' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
	$spaces = chkm_table( 'workspaces' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
	$sql  = $wpdb->prepare( "SELECT p.workspace_id, p.role_key, r.permissions FROM {$people} p JOIN {$roles} r ON r.workspace_id = p.workspace_id AND r.role_key = p.role_key JOIN {$spaces} w ON w.id = p.workspace_id WHERE p.user_id = %d AND w.status <> 'suspended'", $user_id );
	$rows = (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
	$out  = array();
	foreach ( $rows as $row ) {
		$perms                           = json_decode( (string) $row->permissions, true );
		$out[ (int) $row->workspace_id ] = CHKM_WORKSPACE_ADMIN_ROLE === $row->role_key ? $all : chkm_sanitize_permissions( is_array( $perms ) ? $perms : array() );
	}
	$GLOBALS['chkm_grant_only'][ $user_id ] = array();
	foreach ( chkm_active_grant_workspaces( $user_id ) as $workspace_id ) {
		if ( ! isset( $out[ $workspace_id ] ) ) {
			$GLOBALS['chkm_grant_only'][ $user_id ][] = (int) $workspace_id;
		}
		$out[ $workspace_id ] = $all;
	}
	$GLOBALS['chkm_permission_cache'][ $user_id ] = $out;
	return $out;
}

/**
 * Whether a user oversees every workspace (Administrators and CheckMate
 * Managers): they see each workspace's name, owner and status, create,
 * approve, archive and transfer workspaces, but see inside only the ones
 * they belong to, or by emergency access.
 *
 * @param int $user_id WordPress user id; 0 for the current user.
 * @return bool
 */
function chkm_oversees_all_workspaces( $user_id = 0 ) {
	$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
	return $user_id && user_can( $user_id, CHKM_CAP_MANAGE_WORKSPACES );
}

/**
 * Whether a user oversees a workspace: oversees every workspace, or
 * administers its organization. They may approve, archive, delete and
 * transfer it, and open it with emergency access, but they do not see its
 * people, activities or check-ins otherwise.
 *
 * @param object|null $workspace Workspace row.
 * @param int         $user_id   WordPress user id; 0 for the current user.
 * @return bool
 */
function chkm_oversees_workspace( $workspace, $user_id = 0 ) {
	return $workspace && ( chkm_oversees_all_workspaces( $user_id ) || chkm_is_org_admin( (int) $workspace->organization_id, $user_id ) );
}

/**
 * Whether a user may do something in a workspace. Every handler calls this on
 * every request; screens only hide what a person cannot use.
 *
 * @param string $permission   Key from chkm_workspace_permissions().
 * @param int    $workspace_id Workspace id.
 * @param int    $user_id      WordPress user id; 0 for the current user.
 * @return bool
 */
function chkm_can( $permission, $workspace_id, $user_id = 0 ) {
	$user_id      = $user_id ? absint( $user_id ) : get_current_user_id();
	$workspace_id = absint( $workspace_id );
	if ( ! $workspace_id || ! isset( chkm_workspace_permissions()[ $permission ] ) ) {
		return false;
	}
	if ( ! $user_id ) {
		// A shared tablet set up as a station acts with the station's permissions.
		return function_exists( 'chkm_acting_station' ) && chkm_station_can( chkm_acting_station(), $permission, $workspace_id );
	}
	$all = chkm_user_workspace_permissions( $user_id );
	if ( ! isset( $all[ $workspace_id ] ) || ! in_array( $permission, $all[ $workspace_id ], true ) ) {
		return false;
	}
	if ( chkm_emergency_only( $workspace_id, $user_id ) ) {
		// Emergency access is for looking, never for changing, and each look is logged.
		if ( chkm_is_write_request() ) {
			return false;
		}
		$GLOBALS['chkm_emergency_views'][ $workspace_id ] = $user_id;
	}
	return true;
}

/**
 * Whether a user sees a workspace only through emergency access (they hold
 * no role there).
 *
 * @param int $workspace_id Workspace id.
 * @param int $user_id      User id; 0 for the current user.
 * @return bool
 */
function chkm_emergency_only( $workspace_id, $user_id = 0 ) {
	$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
	chkm_user_workspace_permissions( $user_id );
	return in_array( absint( $workspace_id ), $GLOBALS['chkm_grant_only'][ $user_id ] ?? array(), true );
}

/**
 * Whether this request changes something (a form post, or an API call that
 * is not a read).
 *
 * @return bool
 */
function chkm_is_write_request() {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
	return ! in_array( $method, array( 'GET', 'HEAD', 'OPTIONS' ), true );
}

add_action( 'shutdown', 'chkm_log_emergency_views' );
/**
 * Record every page a person opened inside a workspace through emergency
 * access: one log entry per workspace and page, with its address.
 */
function chkm_log_emergency_views() {
	if ( empty( $GLOBALS['chkm_emergency_views'] ) || ! function_exists( 'chkm_log' ) ) {
		return;
	}
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$uri = remove_query_arg( array( '_wpnonce', 'chkm_notice', 'chkm_msg' ), $uri );
	foreach ( $GLOBALS['chkm_emergency_views'] as $workspace_id => $user_id ) {
		chkm_log( 'emergency_view', (int) $workspace_id, 'user', (int) $user_id, array( 'page' => chkm_describe_viewed_page( $uri ) ) );
	}
	$GLOBALS['chkm_emergency_views'] = array();
}

/**
 * A short description of a page address, for the emergency access log.
 *
 * @param string $uri Request path and query.
 * @return string
 */
function chkm_describe_viewed_page( $uri ) {
	$parts = wp_parse_url( (string) $uri );
	$query = array();
	parse_str( (string) ( $parts['query'] ?? '' ), $query );
	$keep = array();
	foreach ( array( 'page', 'tab', 'action', 'workspace', 'event', 'household', 'chkm_view', 'view' ) as $key ) {
		if ( isset( $query[ $key ] ) && is_scalar( $query[ $key ] ) ) {
			$keep[] = $key . '=' . sanitize_text_field( (string) $query[ $key ] );
		}
	}
	return trim( (string) ( $parts['path'] ?? '' ) . ( $keep ? '?' . implode( '&', $keep ) : '' ) );
}

/**
 * The permissions a user holds in one workspace.
 *
 * @param int $workspace_id Workspace id.
 * @param int $user_id      WordPress user id; 0 for the current user.
 * @return string[]
 */
function chkm_permissions_in( $workspace_id, $user_id = 0 ) {
	$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
	return chkm_user_workspace_permissions( $user_id )[ absint( $workspace_id ) ] ?? array();
}

/**
 * Whether someone holding $held may hand out a role: only if the role's
 * permissions are all ones they hold, so nobody grants more than they have.
 *
 * @param string[] $held       The granter's permissions in the workspace.
 * @param string[] $role_perms The role's permissions.
 * @return bool
 */
function chkm_role_grantable( array $held, array $role_perms ) {
	return ! array_diff( $role_perms, $held );
}

/**
 * A role's permissions after an edit by someone who holds only some of them:
 * they can tick or untick only what they hold; everything else stays as it was.
 *
 * @param string[] $old       The role's permissions before.
 * @param string[] $submitted What was ticked.
 * @param string[] $held      The editor's permissions in the workspace.
 * @return string[] In grid order.
 */
function chkm_role_edit_result( array $old, array $submitted, array $held ) {
	$kept = array_diff( $old, $held );
	$set  = array_intersect( $submitted, $held );
	return chkm_sanitize_permissions( array_merge( $kept, $set ) );
}

/**
 * Whether an activity belongs to a draft that is not approved yet.
 *
 * @param object|null $workspace Workspace row.
 * @return bool
 */
function chkm_workspace_is_draft( $workspace ) {
	return $workspace && 'draft' === $workspace->status;
}

/**
 * Whether a workspace's links and screens are closed: archived by its admins,
 * or suspended by a site admin.
 *
 * @param object|null $workspace Workspace row.
 * @return bool
 */
function chkm_workspace_is_closed( $workspace ) {
	return $workspace && in_array( $workspace->status, array( 'archived', 'suspended' ), true );
}

/**
 * Whether a user may do something in an activity's workspace.
 *
 * @param string $permission Key from chkm_workspace_permissions().
 * @param object $event      Event row.
 * @param int    $user_id    WordPress user id; 0 for the current user.
 * @return bool
 */
function chkm_can_in_event( $permission, $event, $user_id = 0 ) {
	return $event && chkm_can( $permission, (int) $event->workspace_id, $user_id );
}

/**
 * Workspaces where a user holds any of some permissions.
 *
 * @param string|string[] $permissions One or more keys from chkm_workspace_permissions().
 * @param int             $user_id     WordPress user id; 0 for the current user.
 * @return int[] Workspace ids.
 */
function chkm_workspace_ids_where( $permissions, $user_id = 0 ) {
	$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
	if ( ! $user_id ) {
		return array();
	}
	$ids = array();
	foreach ( chkm_user_workspace_permissions( $user_id ) as $workspace_id => $perms ) {
		if ( array_intersect( (array) $permissions, $perms ) ) {
			$ids[] = (int) $workspace_id;
		}
	}
	return $ids;
}

/**
 * Whether the current person may use an activity's check-in and sign-up pages,
 * by its workspace's status and audience. Drafts are for signed-in people only.
 *
 * @param object $event Event row.
 * @return string ok, sign_in or denied.
 */
function chkm_event_access( $event ) {
	$ws = chkm_event_workspace( $event );
	if ( ! $ws ) {
		return 'ok';
	}
	if ( chkm_workspace_is_closed( $ws ) ) {
		return 'denied';
	}
	$station = function_exists( 'chkm_acting_station' ) ? chkm_acting_station() : null;
	if ( $station ) {
		// A station serves the activities it was set up for, whatever the audience.
		return chkm_station_covers_event( $station, $event ) ? 'ok' : 'denied';
	}
	$signed_in = is_user_logged_in();
	if ( chkm_workspace_is_draft( $ws ) && ! $signed_in ) {
		return 'sign_in';
	}
	return chkm_audience_decision( (string) $ws->audience, $signed_in, $signed_in && chkm_can( 'own_household', (int) $ws->id ) );
}

/**
 * Whether an activity belongs on the site-wide "choose your event" list: it
 * takes check-ins, its workspace is live (not a draft), and the person can use
 * it or could after signing in as a site member. Invite-only workspaces stay
 * off the list for everyone else.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_event_listed( $event ) {
	if ( chkm_event_is_practice( $event ) ) {
		return false;
	}
	if ( ! chkm_checkin_is_open( $event ) || chkm_workspace_is_draft( chkm_event_workspace( $event ) ) ) {
		return false;
	}
	$access = chkm_event_access( $event );
	if ( 'sign_in' === $access ) {
		$ws = chkm_event_workspace( $event );
		return $ws && 'members' === $ws->audience;
	}
	return 'ok' === $access;
}

add_filter( 'user_has_cap', 'chkm_dynamic_caps', 10, 4 );
/**
 * Capabilities that depend on organizations and workspace roles rather than
 * WordPress roles, so wp-admin menus can use them:
 *
 * - chkm_admin_area: holds a permission that needs the CheckMate screens in
 *   some workspace (chkm_admin_area_permissions()), can create a workspace, or
 *   oversees every workspace.
 * - chkm_org_area: administers an organization, or oversees every workspace.
 * - chkm_create_workspace: oversees every workspace, administers an
 *   organization, or self-serve workspaces are on.
 * - chkm_any_<permission>: holds that permission in some workspace (only
 *   from membership or emergency access, never from overseeing).
 *
 * @param array    $allcaps Capabilities the user has.
 * @param string[] $caps    Capabilities being checked.
 * @param array    $args    Arguments of the check.
 * @param WP_User  $user    The user.
 * @return array
 */
function chkm_dynamic_caps( $allcaps, $caps, $args, $user ) {
	foreach ( (array) $caps as $cap ) {
		$cap = (string) $cap;
		if ( ! in_array( $cap, array( 'chkm_admin_area', 'chkm_org_area', 'chkm_create_workspace' ), true ) && 0 !== strpos( $cap, 'chkm_any_' ) ) {
			continue;
		}
		if ( ! empty( $allcaps[ CHKM_CAP_MANAGE_WORKSPACES ] ) && 0 !== strpos( $cap, 'chkm_any_' ) ) {
			$allcaps[ $cap ] = true;
			continue;
		}
		$org_admin = (bool) chkm_org_admin_ids( $user->ID );
		$creator   = $org_admin || ( chkm_self_serve_settings()['enabled'] && ! empty( $user->ID ) );
		if ( 'chkm_org_area' === $cap ) {
			if ( $org_admin ) {
				$allcaps[ $cap ] = true;
			}
			continue;
		}
		if ( 'chkm_create_workspace' === $cap ) {
			if ( $creator ) {
				$allcaps[ $cap ] = true;
			}
			continue;
		}
		// Starting a self-serve workspace does not open wp-admin: that is done
		// in the app (public/app-manage.php). Organization admins keep it.
		if ( 'chkm_admin_area' === $cap && $org_admin ) {
			$allcaps[ $cap ] = true;
			continue;
		}
		$wanted = 'chkm_admin_area' === $cap ? chkm_admin_area_permissions() : array( substr( $cap, strlen( 'chkm_any_' ) ) );
		foreach ( chkm_user_workspace_permissions( $user->ID ) as $perms ) {
			if ( array_intersect( $wanted, $perms ) ) {
				$allcaps[ $cap ] = true;
				break;
			}
		}
	}
	return $allcaps;
}

// ---------------------------------------------------------------------------
// Organizations and their admins
// ---------------------------------------------------------------------------

/**
 * Whether the organization layer is on (CheckMate → Settings). Off by default:
 * the site then works as one organization, with no organization screens, and
 * organization admins hold nothing.
 *
 * @return bool
 */
function chkm_organizations_enabled() {
	$saved = get_option( 'chkm_settings', array() );
	return is_array( $saved ) && ! empty( $saved['organizations'] );
}

/**
 * Put every workspace whose organization is missing into the main
 * organization. Run when the organization layer is switched on.
 *
 * @return int Workspaces moved.
 */
function chkm_assign_workspaces_to_main_org() {
	global $wpdb;
	$main = chkm_default_organization_id();
	if ( ! $main ) {
		return 0;
	}
	$ws   = chkm_table( 'workspaces' );
	$orgs = chkm_table( 'organizations' );
	$ev   = chkm_table( 'events' );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
	$moved = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$ws} w LEFT JOIN {$orgs} o ON o.id = w.organization_id SET w.organization_id = %d WHERE o.id IS NULL", $main ) );
	$wpdb->query( "UPDATE {$ev} e JOIN {$ws} w ON w.id = e.workspace_id SET e.organization_id = w.organization_id" );
	// phpcs:enable
	chkm_reset_permission_cache();
	return $moved;
}

/**
 * Organizations a user administers.
 *
 * @param int $user_id WordPress user id; 0 for the current user.
 * @return int[]
 */
function chkm_org_admin_ids( $user_id = 0 ) {
	global $wpdb;
	$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
	if ( ! $user_id || ! chkm_organizations_enabled() ) {
		return array();
	}
	if ( isset( $GLOBALS['chkm_org_admin_cache'][ $user_id ] ) ) {
		return $GLOBALS['chkm_org_admin_cache'][ $user_id ];
	}
	$table = chkm_table( 'organization_people' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT organization_id FROM {$table} WHERE user_id = %d AND role_key = 'admin'", $user_id ) ) );
	$GLOBALS['chkm_org_admin_cache'][ $user_id ] = $ids;
	return $ids;
}

/**
 * Whether a user administers an organization.
 *
 * @param int $organization_id Organization id.
 * @param int $user_id         WordPress user id; 0 for the current user.
 * @return bool
 */
function chkm_is_org_admin( $organization_id, $user_id = 0 ) {
	return in_array( absint( $organization_id ), chkm_org_admin_ids( $user_id ), true );
}

/**
 * Organizations a user may put new live workspaces in, and approve drafts of.
 *
 * @param int $user_id WordPress user id; 0 for the current user.
 * @return int[] Every organization for those who manage every workspace.
 */
function chkm_overseen_org_ids( $user_id = 0 ) {
	if ( chkm_oversees_all_workspaces( $user_id ) ) {
		return array_map( 'intval', wp_list_pluck( chkm_get_organizations(), 'id' ) );
	}
	return chkm_org_admin_ids( $user_id );
}

/**
 * An organization's admins, by name.
 *
 * @param int $organization_id Organization id.
 * @return object[] Rows with user_id, display_name, user_email, user_login.
 */
function chkm_get_org_admins( $organization_id ) {
	global $wpdb;
	$table = chkm_table( 'organization_people' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table() and $wpdb.
	$sql = $wpdb->prepare( "SELECT p.*, u.display_name, u.user_email, u.user_login FROM {$table} p JOIN {$wpdb->users} u ON u.ID = p.user_id WHERE p.organization_id = %d AND p.role_key = 'admin' ORDER BY u.display_name ASC", absint( $organization_id ) );
	return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
}

/**
 * Make someone an admin of an organization.
 *
 * @param int $organization_id Organization id.
 * @param int $user_id         WordPress user id.
 * @return bool
 */
function chkm_add_org_admin( $organization_id, $user_id ) {
	global $wpdb;
	$organization_id = absint( $organization_id );
	$user_id         = absint( $user_id );
	if ( ! $organization_id || ! $user_id || chkm_is_org_admin( $organization_id, $user_id ) ) {
		return false;
	}
	$ok = (bool) $wpdb->insert(
		chkm_table( 'organization_people' ),
		array(
			'organization_id' => $organization_id,
			'user_id'         => $user_id,
			'role_key'        => 'admin',
			'added_by'        => get_current_user_id() ? get_current_user_id() : null,
			'created_at'      => current_time( 'mysql', true ),
		)
	);
	if ( $ok ) {
		chkm_log( 'org_admin_added', null, 'user', $user_id, array( 'organization' => $organization_id ) );
		chkm_reset_permission_cache();
	}
	return $ok;
}

/**
 * Stop someone administering an organization.
 *
 * @param int $organization_id Organization id.
 * @param int $user_id         WordPress user id.
 * @return bool
 */
function chkm_remove_org_admin( $organization_id, $user_id ) {
	global $wpdb;
	$ok = (bool) $wpdb->delete(
		chkm_table( 'organization_people' ),
		array(
			'organization_id' => absint( $organization_id ),
			'user_id'         => absint( $user_id ),
		)
	);
	if ( $ok ) {
		chkm_log( 'org_admin_removed', null, 'user', $user_id, array( 'organization' => absint( $organization_id ) ) );
		chkm_reset_permission_cache();
	}
	return $ok;
}

/**
 * Number of workspaces in an organization.
 *
 * @param int $organization_id Organization id.
 * @return int
 */
function chkm_count_org_workspaces( $organization_id ) {
	global $wpdb;
	$table = chkm_table( 'workspaces' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE organization_id = %d", absint( $organization_id ) ) );
}

/**
 * Delete an organization that has no workspaces and is not the main one.
 *
 * @param int $organization_id Organization id.
 * @return bool
 */
function chkm_delete_organization( $organization_id ) {
	global $wpdb;
	$organization_id = absint( $organization_id );
	if ( ! $organization_id || chkm_default_organization_id() === $organization_id || chkm_count_org_workspaces( $organization_id ) > 0 ) {
		return false;
	}
	$wpdb->delete( chkm_table( 'organization_people' ), array( 'organization_id' => $organization_id ) );
	$ok = (bool) $wpdb->delete( chkm_table( 'organizations' ), array( 'id' => $organization_id ) );
	if ( $ok ) {
		chkm_log( 'org_deleted', null, 'organization', $organization_id );
		chkm_reset_permission_cache();
	}
	return $ok;
}

// ---------------------------------------------------------------------------
// Self-serve drafts
// ---------------------------------------------------------------------------

/**
 * Whether any signed-in user may start a workspace, and how many each.
 *
 * @return array{enabled: bool, limit: int}
 */
function chkm_self_serve_settings() {
	$saved = get_option( 'chkm_settings', array() );
	$saved = is_array( $saved ) ? $saved : array();
	return array(
		'enabled' => ! empty( $saved['self_serve'] ),
		'limit'   => max( 1, min( 20, absint( $saved['self_serve_limit'] ?? 2 ) ) ),
	);
}

/**
 * Modules a draft keeps off until it is approved: the ones that hand out
 * pickup codes and handle children by room.
 *
 * @return string[]
 */
function chkm_kids_modules() {
	return array( 'secure_pickup', 'rooms', 'labels', 'cards' );
}

/**
 * How a new workspace starts for a person in an organization.
 *
 * @param bool $oversees  Manages every workspace or administers the organization.
 * @param bool $enabled   Self-serve workspaces are on.
 * @param int  $count     Self-serve workspaces the person already started (not archived).
 * @param int  $limit     Most self-serve workspaces per person.
 * @return string active (live at once), draft (waits for approval), off or limit.
 */
function chkm_new_workspace_status( $oversees, $enabled, $count, $limit ) {
	if ( $oversees ) {
		return 'active';
	}
	if ( ! $enabled ) {
		return 'off';
	}
	return (int) $count < (int) $limit ? 'draft' : 'limit';
}

/**
 * Self-serve workspaces a person started that are still drafts or live.
 *
 * @param int $user_id WordPress user id.
 * @return int
 */
function chkm_count_self_serve_workspaces( $user_id ) {
	global $wpdb;
	$table = chkm_table( 'workspaces' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE created_by = %d AND self_serve = 1 AND status <> 'archived'", absint( $user_id ) ) );
}

/**
 * A draft's modules: the requested ones without the kids modules.
 *
 * @param string[] $modules Requested modules.
 * @return string[]
 */
function chkm_draft_modules( array $modules ) {
	return array_values( array_diff( chkm_sanitize_modules( $modules ), chkm_kids_modules() ) );
}

/**
 * Move a workspace, with its activities, to another organization.
 *
 * @param int $workspace_id    Workspace id.
 * @param int $organization_id Organization id.
 * @return bool
 */
function chkm_move_workspace( $workspace_id, $organization_id ) {
	global $wpdb;
	$ws  = chkm_get_workspace( $workspace_id );
	$org = chkm_get_organization( $organization_id );
	if ( ! $ws || ! $org ) {
		return false;
	}
	if ( (int) $ws->organization_id === (int) $org->id ) {
		return true;
	}
	$ok = false !== $wpdb->update( chkm_table( 'workspaces' ), array( 'organization_id' => (int) $org->id ), array( 'id' => (int) $ws->id ) );
	if ( $ok ) {
		$wpdb->update( chkm_table( 'events' ), array( 'organization_id' => (int) $org->id ), array( 'workspace_id' => (int) $ws->id ) );
		chkm_log(
			'workspace_moved',
			(int) $ws->id,
			'workspace',
			(int) $ws->id,
			array(
				'from' => (int) $ws->organization_id,
				'to'   => (int) $org->id,
			)
		);
		chkm_reset_permission_cache();
	}
	return $ok;
}

/**
 * Approve a draft: it goes live, and a kids type gets its kids modules back.
 *
 * @param object $workspace Workspace row (a draft).
 * @return bool
 */
function chkm_approve_workspace( $workspace ) {
	global $wpdb;
	if ( ! chkm_workspace_is_draft( $workspace ) ) {
		return false;
	}
	$types   = chkm_workspace_types();
	$modules = chkm_workspace_module_list( $workspace );
	// The kids modules it asked for when it was started (a starter program
	// can ask for other ones than its type), else its type's.
	$wanted  = chkm_draft_wanted_modules( (int) $workspace->id, true );
	$wanted  = null !== $wanted ? $wanted : ( $types[ $workspace->ws_type ]['modules'] ?? array() );
	$modules = chkm_sanitize_modules( array_merge( $modules, array_intersect( $wanted, chkm_kids_modules() ) ) );
	$ok      = false !== $wpdb->update(
		chkm_table( 'workspaces' ),
		array(
			'status'      => 'active',
			'modules'     => wp_json_encode( $modules ),
			'approved_by' => get_current_user_id() ? get_current_user_id() : null,
			'approved_at' => current_time( 'mysql', true ),
			'updated_at'  => current_time( 'mysql', true ),
		),
		array( 'id' => (int) $workspace->id )
	);
	if ( $ok ) {
		chkm_log( 'workspace_approved', (int) $workspace->id, 'workspace', (int) $workspace->id );
		$creator = ! empty( $workspace->created_by ) ? get_userdata( (int) $workspace->created_by ) : null;
		if ( $creator && is_email( $creator->user_email ) ) {
			chkm_mail(
				$creator->user_email,
				/* translators: %s: workspace name */
				sprintf( __( 'Your workspace %s is approved', 'checkmate-checkin' ), $workspace->name ),
				/* translators: %s: workspace name */
				sprintf( __( 'Your CheckMate workspace "%s" was approved and is now live.', 'checkmate-checkin' ), $workspace->name )
			);
		}
	}
	return $ok;
}

/**
 * Tell the site's admin email and the organization's admins that a draft
 * waits for approval.
 *
 * @param object $workspace Workspace row.
 * @param string $url       Where to review it.
 */
function chkm_notify_draft_created( $workspace, $url ) {
	$to = array( (string) get_option( 'admin_email' ) );
	foreach ( chkm_get_org_admins( (int) $workspace->organization_id ) as $admin ) {
		$to[] = (string) $admin->user_email;
	}
	$to = array_values( array_unique( array_filter( $to, 'is_email' ) ) );
	if ( ! $to ) {
		return;
	}
	$creator = wp_get_current_user();
	chkm_mail(
		$to,
		/* translators: %s: workspace name */
		sprintf( __( 'New workspace waiting for approval: %s', 'checkmate-checkin' ), $workspace->name ),
		/* translators: 1: person, 2: workspace name, 3: link */
		sprintf( __( "%1\$s started the CheckMate workspace \"%2\$s\". It stays a draft, open only to signed-in people, until it is approved:\n\n%3\$s", 'checkmate-checkin' ), $creator->display_name, $workspace->name, $url )
	);
}

// ---------------------------------------------------------------------------
// Ownership, oversight and emergency access
// ---------------------------------------------------------------------------

/** How long emergency access lasts, in seconds. */
define( 'CHKM_EMERGENCY_ACCESS_TTL', HOUR_IN_SECONDS );

/**
 * Workspaces a user oversees (sees by name, owner and status only).
 *
 * @param int $user_id WordPress user id; 0 for the current user.
 * @return int[]
 */
function chkm_overseen_workspace_ids( $user_id = 0 ) {
	global $wpdb;
	$table = chkm_table( 'workspaces' );
	if ( chkm_oversees_all_workspaces( $user_id ) ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
		return array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$table}" ) );
	}
	$orgs = chkm_org_admin_ids( $user_id );
	if ( ! $orgs ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE organization_id IN (" . implode( ',', array_fill( 0, count( $orgs ), '%d' ) ) . ')', $orgs ) ) );
}

/**
 * Workspaces a user holds open emergency access to.
 *
 * @param int $user_id User id.
 * @return int[]
 */
function chkm_active_grant_workspaces( $user_id ) {
	global $wpdb;
	if ( ! function_exists( 'chkm_table' ) || ! isset( $wpdb ) || ! method_exists( $wpdb, 'get_col' ) ) {
		return array();
	}
	$table = chkm_table( 'access_grants' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT workspace_id FROM {$table} WHERE user_id = %d AND status = 'active' AND ended_at IS NULL AND expires_at > %s", absint( $user_id ), current_time( 'mysql', true ) ) ) );
}

/**
 * The open emergency access of a user to a workspace.
 *
 * @param int $workspace_id Workspace id.
 * @param int $user_id      User id; 0 for the current user.
 * @return object|null
 */
function chkm_active_grant( $workspace_id, $user_id = 0 ) {
	global $wpdb;
	$table = chkm_table( 'access_grants' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE workspace_id = %d AND user_id = %d AND status = 'active' AND ended_at IS NULL AND expires_at > %s ORDER BY id DESC LIMIT 1", absint( $workspace_id ), $user_id ? absint( $user_id ) : get_current_user_id(), current_time( 'mysql', true ) ) );
}

/**
 * Whether a reason for emergency access is good enough to record.
 *
 * @param string $reason Reason typed.
 * @return bool
 */
function chkm_emergency_reason_ok( $reason ) {
	return mb_strlen( trim( (string) $reason ) ) >= 10;
}

/** How long a request for emergency access waits for a second admin. */
define( 'CHKM_EMERGENCY_REQUEST_TTL', DAY_IN_SECONDS );

/**
 * Whether emergency access needs a second admin's approval (a setting, off
 * by default).
 *
 * @return bool
 */
function chkm_emergency_needs_approval() {
	$saved = get_option( 'chkm_settings', array() );
	return is_array( $saved ) && ! empty( $saved['emergency_approval'] );
}

/**
 * Whether someone may approve a request for emergency access: they oversee
 * the workspace and did not ask for it themselves.
 *
 * @param int  $requester_id Who asked.
 * @param int  $approver_id  Who would approve.
 * @param bool $oversees     The approver oversees the workspace.
 * @return bool
 */
function chkm_may_approve_grant( $requester_id, $approver_id, $oversees ) {
	return $oversees && (int) $approver_id > 0 && (int) $requester_id !== (int) $approver_id;
}

/**
 * Ask for emergency access to a workspace. Without the approval setting it
 * opens at once for an hour; with it, it waits for a second admin
 * (chkm_approve_emergency_access()), who is asked by email. Either way the
 * reason goes in the workspace's log.
 *
 * @param object $workspace Workspace row.
 * @param string $reason    Why.
 * @return string active, pending, or '' when refused.
 */
function chkm_grant_emergency_access( $workspace, $reason ) {
	global $wpdb;
	$reason = sanitize_textarea_field( (string) $reason );
	if ( ! $workspace || ! chkm_oversees_workspace( $workspace ) || ! chkm_emergency_reason_ok( $reason ) ) {
		return '';
	}
	$now     = time();
	$pending = chkm_emergency_needs_approval();
	$ok      = $wpdb->insert(
		chkm_table( 'access_grants' ),
		array(
			'workspace_id' => (int) $workspace->id,
			'user_id'      => get_current_user_id(),
			'reason'       => $reason,
			'status'       => $pending ? 'pending' : 'active',
			'created_at'   => gmdate( 'Y-m-d H:i:s', $now ),
			'expires_at'   => gmdate( 'Y-m-d H:i:s', $now + ( $pending ? CHKM_EMERGENCY_REQUEST_TTL : CHKM_EMERGENCY_ACCESS_TTL ) ),
		)
	);
	if ( ! $ok ) {
		return '';
	}
	$who = wp_get_current_user();
	if ( $pending ) {
		chkm_log( 'emergency_requested', (int) $workspace->id, 'user', get_current_user_id(), array( 'reason' => $reason ) );
		$to = array();
		foreach ( chkm_workspace_overseers( $workspace ) as $user ) {
			if ( get_current_user_id() !== (int) $user->ID ) {
				$to[] = (string) $user->user_email;
			}
		}
		$to = array_values( array_unique( array_filter( $to, 'is_email' ) ) );
		if ( $to ) {
			chkm_mail(
				$to,
				/* translators: %s: workspace */
				sprintf( __( 'Approve emergency access to %s?', 'checkmate-checkin' ), $workspace->name ),
				/* translators: 1: person, 2: workspace, 3: reason, 4: link */
				sprintf( __( "%1\$s asks for emergency access to the workspace \"%2\$s\". The reason they gave:\n\n%3\$s\n\nA second admin must approve it before they can see inside. Approve or decline it here:\n\n%4\$s", 'checkmate-checkin' ), $who->display_name, $workspace->name, $reason, admin_url( 'admin.php?page=chkm-workspaces&action=edit&tab=oversight&workspace=' . (int) $workspace->id ) )
			);
		}
		return 'pending';
	}
	chkm_log( 'emergency_access', (int) $workspace->id, 'user', get_current_user_id(), array( 'reason' => $reason ) );
	chkm_reset_permission_cache();
	chkm_notify_emergency_access( $workspace, $who, $reason );
	return 'active';
}

/**
 * Tell a workspace's owner and Workspace admins that someone opened it.
 *
 * @param object  $workspace Workspace row.
 * @param WP_User $who       Who has access now.
 * @param string  $reason    Their reason.
 * @param string  $approver  Who approved it, if anyone.
 */
function chkm_notify_emergency_access( $workspace, $who, $reason, $approver = '' ) {
	$to = array();
	foreach ( chkm_get_workspace_people( (int) $workspace->id ) as $person ) {
		if ( CHKM_WORKSPACE_ADMIN_ROLE === $person->role_key || (int) $person->user_id === (int) $workspace->owner_id ) {
			$to[] = (string) $person->user_email;
		}
	}
	$to = array_values( array_unique( array_filter( $to, 'is_email' ) ) );
	if ( ! $to ) {
		return;
	}
	/* translators: 1: person, 2: workspace, 3: reason, 4: minutes */
	$body = sprintf( __( "%1\$s opened the workspace \"%2\$s\" with emergency access, for up to %4\$d minutes. The reason they gave:\n\n%3\$s\n\nThis is recorded in the workspace's Log.", 'checkmate-checkin' ), $who->display_name, $workspace->name, $reason, (int) ( CHKM_EMERGENCY_ACCESS_TTL / 60 ) );
	if ( '' !== $approver ) {
		/* translators: %s: person */
		$body .= "\n\n" . sprintf( __( 'Approved by %s.', 'checkmate-checkin' ), $approver );
	}
	/* translators: %s: workspace */
	chkm_mail( $to, sprintf( __( 'Emergency access to your workspace %s', 'checkmate-checkin' ), $workspace->name ), $body );
}

/**
 * Everyone who oversees a workspace: Administrators, CheckMate Managers and,
 * with organizations on, the admins of its organization.
 *
 * @param object $workspace Workspace row.
 * @return WP_User[]
 */
function chkm_workspace_overseers( $workspace ) {
	$users = get_users( array( 'role__in' => array( 'administrator', 'chkm_manager' ) ) );
	if ( chkm_organizations_enabled() ) {
		foreach ( chkm_get_org_admins( (int) $workspace->organization_id ) as $row ) {
			$user = get_userdata( (int) $row->user_id );
			if ( $user ) {
				$users[] = $user;
			}
		}
	}
	$out = array();
	foreach ( $users as $user ) {
		$out[ (int) $user->ID ] = $user;
	}
	return array_values( $out );
}

/**
 * Requests for emergency access to a workspace that wait for approval.
 *
 * @param int $workspace_id Workspace id.
 * @return object[]
 */
function chkm_pending_grants( $workspace_id ) {
	global $wpdb;
	$table = chkm_table( 'access_grants' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE workspace_id = %d AND status = 'pending' AND ended_at IS NULL AND expires_at > %s ORDER BY id ASC", absint( $workspace_id ), current_time( 'mysql', true ) ) );
}

/**
 * Approve or decline a request for emergency access.
 *
 * @param int  $grant_id Request id.
 * @param bool $approve  Approve, or decline.
 * @return bool
 */
function chkm_decide_emergency_request( $grant_id, $approve ) {
	global $wpdb;
	$table = chkm_table( 'access_grants' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$grant = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND status = 'pending' AND ended_at IS NULL AND expires_at > %s", absint( $grant_id ), current_time( 'mysql', true ) ) );
	$ws    = $grant ? chkm_get_workspace( (int) $grant->workspace_id ) : null;
	if ( ! $ws || ! chkm_may_approve_grant( (int) $grant->user_id, get_current_user_id(), chkm_oversees_workspace( $ws ) ) ) {
		return false;
	}
	$asker = get_userdata( (int) $grant->user_id );
	$me    = wp_get_current_user();
	if ( ! $approve ) {
		$wpdb->update(
			$table,
			array(
				'status'      => 'declined',
				'approved_by' => get_current_user_id(),
				'ended_at'    => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $grant->id )
		);
		chkm_log( 'emergency_declined', (int) $ws->id, 'user', (int) $grant->user_id );
		if ( $asker ) {
			/* translators: %s: workspace */
			chkm_mail( $asker->user_email, sprintf( __( 'Emergency access to %s was declined', 'checkmate-checkin' ), $ws->name ), sprintf( /* translators: 1: person, 2: workspace */ __( '%1$s declined your request for emergency access to the workspace "%2$s".', 'checkmate-checkin' ), $me->display_name, $ws->name ) );
		}
		return true;
	}
	$wpdb->update(
		$table,
		array(
			'status'      => 'active',
			'approved_by' => get_current_user_id(),
			'expires_at'  => gmdate( 'Y-m-d H:i:s', time() + CHKM_EMERGENCY_ACCESS_TTL ),
		),
		array( 'id' => (int) $grant->id )
	);
	chkm_log(
		'emergency_access',
		(int) $ws->id,
		'user',
		(int) $grant->user_id,
		array(
			'reason'      => $grant->reason,
			'approved_by' => get_current_user_id(),
		)
	);
	chkm_reset_permission_cache();
	if ( $asker ) {
		chkm_notify_emergency_access( $ws, $asker, (string) $grant->reason, $me->display_name );
		/* translators: %s: workspace */
		chkm_mail( $asker->user_email, sprintf( __( 'Emergency access to %s was approved', 'checkmate-checkin' ), $ws->name ), sprintf( /* translators: 1: person, 2: workspace, 3: minutes */ __( '%1$s approved your emergency access to the workspace "%2$s". It lasts %3$d minutes.', 'checkmate-checkin' ), $me->display_name, $ws->name, (int) ( CHKM_EMERGENCY_ACCESS_TTL / 60 ) ) );
	}
	return true;
}

/**
 * Whether the current user has asked for emergency access to a workspace and
 * waits for approval.
 *
 * @param int $workspace_id Workspace id.
 * @return object|null The request.
 */
function chkm_own_pending_grant( $workspace_id ) {
	foreach ( chkm_pending_grants( $workspace_id ) as $grant ) {
		if ( get_current_user_id() === (int) $grant->user_id ) {
			return $grant;
		}
	}
	return null;
}

add_action( 'update_option_chkm_settings', 'chkm_report_emergency_setting_change', 10, 2 );
add_action(
	'add_option_chkm_settings',
	function ( $option, $value ) {
		chkm_report_emergency_setting_change( array(), $value );
	},
	10,
	2
);
/**
 * Every Administrator and CheckMate Manager is told, and the log records it,
 * when someone turns second-admin approval for emergency access on or off.
 *
 * @param mixed $old Old settings.
 * @param mixed $new_value New settings.
 */
function chkm_report_emergency_setting_change( $old, $new_value ) {
	$was = is_array( $old ) && ! empty( $old['emergency_approval'] );
	$now = is_array( $new_value ) && ! empty( $new_value['emergency_approval'] );
	if ( $was === $now ) {
		return;
	}
	chkm_log( 'emergency_setting', 0, 'setting', 0, array( 'on' => $now ) );
	$who = wp_get_current_user();
	$to  = array();
	foreach ( get_users( array( 'role__in' => array( 'administrator', 'chkm_manager' ) ) ) as $user ) {
		$to[] = (string) $user->user_email;
	}
	$to = array_values( array_unique( array_filter( $to, 'is_email' ) ) );
	if ( ! $to ) {
		return;
	}
	$name = $who && $who->exists() ? $who->display_name : __( 'Someone', 'checkmate-checkin' );
	chkm_mail(
		$to,
		$now ? __( 'CheckMate: emergency access now needs a second admin', 'checkmate-checkin' ) : __( 'CheckMate: emergency access no longer needs a second admin', 'checkmate-checkin' ),
		$now
			? sprintf( /* translators: 1: person, 2: site */ __( '%1$s turned on second-admin approval for emergency access on %2$s. From now on, looking inside a workspace you do not belong to needs another admin to approve it.', 'checkmate-checkin' ), $name, get_bloginfo( 'name' ) )
			: sprintf( /* translators: 1: person, 2: site */ __( '%1$s turned off second-admin approval for emergency access on %2$s. From now on, an admin can open emergency access on their own; the workspace owner is still told and it is still logged.', 'checkmate-checkin' ), $name, get_bloginfo( 'name' ) )
	);
}

/**
 * End one's emergency access to a workspace now.
 *
 * @param int $workspace_id Workspace id.
 * @return bool
 */
function chkm_end_emergency_access( $workspace_id ) {
	global $wpdb;
	$grant = chkm_active_grant( $workspace_id );
	if ( ! $grant ) {
		return false;
	}
	$wpdb->update( chkm_table( 'access_grants' ), array( 'ended_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $grant->id ) );
	chkm_log( 'emergency_access_ended', (int) $workspace_id, 'user', get_current_user_id() );
	chkm_reset_permission_cache();
	return true;
}

/**
 * Suspend a workspace: its links and screens close to everyone, its owner
 * included, until a site admin lifts it. Logged, and the owner is emailed.
 *
 * @param object $workspace Workspace row.
 * @param string $reason    Optional reason for the owner.
 * @return bool
 */
function chkm_suspend_workspace( $workspace, $reason = '' ) {
	if ( ! $workspace || 'suspended' === $workspace->status ) {
		return false;
	}
	chkm_update_workspace( (int) $workspace->id, array( 'status' => 'suspended' ) );
	update_option( 'chkm_suspended_from_' . (int) $workspace->id, (string) $workspace->status, false );
	chkm_log( 'workspace_suspended', (int) $workspace->id, 'workspace', (int) $workspace->id, array( 'reason' => $reason ) );
	chkm_reset_permission_cache();
	$owner = ! empty( $workspace->owner_id ) ? get_userdata( (int) $workspace->owner_id ) : null;
	if ( $owner ) {
		/* translators: %s: workspace */
		$body = sprintf( __( 'A site admin suspended your workspace "%s". Its links and screens are closed until they lift it. Nothing was deleted.', 'checkmate-checkin' ), $workspace->name );
		if ( '' !== $reason ) {
			/* translators: %s: reason */
			$body .= "\n\n" . sprintf( __( 'Reason: %s', 'checkmate-checkin' ), $reason );
		}
		/* translators: %s: workspace */
		chkm_mail( $owner->user_email, sprintf( __( 'Your workspace %s is suspended', 'checkmate-checkin' ), $workspace->name ), $body );
	}
	return true;
}

/**
 * Lift a suspension: the workspace goes back to the status it had.
 *
 * @param object $workspace Workspace row.
 * @return bool
 */
function chkm_unsuspend_workspace( $workspace ) {
	if ( ! $workspace || 'suspended' !== $workspace->status ) {
		return false;
	}
	$back = (string) get_option( 'chkm_suspended_from_' . (int) $workspace->id, 'active' );
	$back = in_array( $back, array( 'draft', 'active', 'archived' ), true ) ? $back : 'active';
	chkm_update_workspace( (int) $workspace->id, array( 'status' => $back ) );
	delete_option( 'chkm_suspended_from_' . (int) $workspace->id );
	chkm_log( 'workspace_unsuspended', (int) $workspace->id, 'workspace', (int) $workspace->id );
	chkm_reset_permission_cache();
	$owner = ! empty( $workspace->owner_id ) ? get_userdata( (int) $workspace->owner_id ) : null;
	if ( $owner ) {
		/* translators: %s: workspace */
		chkm_mail( $owner->user_email, sprintf( __( 'Your workspace %s works again', 'checkmate-checkin' ), $workspace->name ), sprintf( /* translators: %s: workspace */ __( 'A site admin lifted the suspension of your workspace "%s".', 'checkmate-checkin' ), $workspace->name ) );
	}
	return true;
}

/**
 * Make someone a workspace's owner: they get the Workspace admin role.
 *
 * @param int $workspace_id Workspace id.
 * @param int $user_id      New owner.
 * @return bool
 */
function chkm_set_workspace_owner( $workspace_id, $user_id ) {
	global $wpdb;
	$ws   = chkm_get_workspace( $workspace_id );
	$user = get_userdata( absint( $user_id ) );
	if ( ! $ws || ! $user ) {
		return false;
	}
	$wpdb->update( chkm_table( 'workspaces' ), array( 'owner_id' => (int) $user->ID ), array( 'id' => (int) $ws->id ) );
	chkm_set_workspace_role( (int) $ws->id, (int) $user->ID, CHKM_WORKSPACE_ADMIN_ROLE );
	if ( (int) $ws->owner_id !== (int) $user->ID ) {
		chkm_log(
			'owner_set',
			(int) $ws->id,
			'user',
			(int) $user->ID,
			array( 'from' => (int) $ws->owner_id )
		);
	}
	return true;
}

/**
 * Give every workspace without an owner one: a Workspace admin it already
 * has, else whoever created it, else the first site Administrator. Run on
 * upgrade, since site Administrators no longer see inside workspaces they do
 * not belong to.
 */
function chkm_assign_workspace_owners() {
	global $wpdb;
	$table = chkm_table( 'workspaces' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$rows = (array) $wpdb->get_results( "SELECT id, created_by FROM {$table} WHERE owner_id IS NULL OR owner_id = 0" );
	if ( ! $rows ) {
		return;
	}
	$admins = get_users(
		array(
			'role'    => 'administrator',
			'orderby' => 'ID',
			'order'   => 'ASC',
			'number'  => 1,
			'fields'  => 'ID',
		)
	);
	foreach ( $rows as $row ) {
		$owner = 0;
		foreach ( chkm_get_workspace_people( (int) $row->id ) as $person ) {
			if ( CHKM_WORKSPACE_ADMIN_ROLE === $person->role_key ) {
				$owner = (int) $person->user_id;
				break;
			}
		}
		if ( ! $owner && $row->created_by && get_userdata( (int) $row->created_by ) ) {
			$owner = (int) $row->created_by;
		}
		if ( ! $owner && $admins ) {
			$owner = (int) $admins[0];
		}
		if ( $owner ) {
			chkm_set_workspace_owner( (int) $row->id, $owner );
		}
	}
}

// ---------------------------------------------------------------------------
// Templates
// ---------------------------------------------------------------------------

/**
 * Templates saved from workspaces.
 *
 * @return array<string, array> Template id => template.
 */
function chkm_get_workspace_templates() {
	$saved = get_option( CHKM_TEMPLATES_OPTION, array() );
	$out   = array();
	foreach ( is_array( $saved ) ? $saved : array() as $id => $template ) {
		$clean = chkm_sanitize_template( $template );
		if ( $clean ) {
			$out[ (string) $id ] = $clean;
		}
	}
	return $out;
}

/**
 * Save a workspace's type, modules, audience and roles as a template.
 *
 * @param object $workspace Workspace row.
 * @param string $label     Template name.
 * @return string|false Template id.
 */
function chkm_save_workspace_template( $workspace, $label ) {
	$roles = array();
	foreach ( chkm_get_workspace_roles( $workspace->id ) as $key => $role ) {
		$roles[ $key ] = array(
			'label'       => $role->label,
			'permissions' => $role->permissions,
		);
	}
	$template = chkm_sanitize_template(
		array(
			'label'    => $label,
			'ws_type'  => $workspace->ws_type,
			'modules'  => chkm_workspace_module_list( $workspace ),
			'audience' => $workspace->audience,
			'roles'    => $roles,
		)
	);
	if ( ! $template ) {
		return false;
	}
	$all        = get_option( CHKM_TEMPLATES_OPTION, array() );
	$all        = is_array( $all ) ? $all : array();
	$id         = 't' . substr( md5( $template['label'] . microtime() ), 0, 10 );
	$all[ $id ] = $template;
	update_option( CHKM_TEMPLATES_OPTION, $all, false );
	chkm_log(
		'template_saved',
		$workspace->id,
		'template',
		0,
		array(
			'id'    => $id,
			'label' => $template['label'],
		)
	);
	return $id;
}

/**
 * Delete a saved template. Workspaces made from it are not changed.
 *
 * @param string $id Template id.
 * @return bool
 */
function chkm_delete_workspace_template( $id ) {
	$all = get_option( CHKM_TEMPLATES_OPTION, array() );
	if ( ! is_array( $all ) || ! isset( $all[ $id ] ) ) {
		return false;
	}
	unset( $all[ $id ] );
	update_option( CHKM_TEMPLATES_OPTION, $all, false );
	chkm_log( 'template_deleted', null, 'template', 0, array( 'id' => $id ) );
	return true;
}

// ---------------------------------------------------------------------------
// Audit log
// ---------------------------------------------------------------------------

/**
 * Record who changed what. Used for workspaces, roles and role grants.
 *
 * @param string   $action       What happened, e.g. role_granted.
 * @param int|null $workspace_id Workspace, or null for site-wide changes.
 * @param string   $object_type  What was changed: workspace, role, user, template.
 * @param int      $object_id    Its id (0 when it has none).
 * @param array    $details      Anything worth keeping.
 * @return int The log row's id (0 when it could not be written).
 */
function chkm_log( $action, $workspace_id, $object_type, $object_id, array $details = array() ) {
	global $wpdb;
	$ok = $wpdb->insert(
		chkm_table( 'audit_log' ),
		array(
			'workspace_id' => $workspace_id ? absint( $workspace_id ) : null,
			'user_id'      => get_current_user_id() ? get_current_user_id() : null,
			'action'       => mb_substr( sanitize_key( $action ), 0, 40 ),
			'object_type'  => mb_substr( sanitize_key( $object_type ), 0, 20 ),
			'object_id'    => absint( $object_id ),
			'details'      => $details ? wp_json_encode( $details ) : '',
			'created_at'   => current_time( 'mysql', true ),
		)
	);
	return $ok ? (int) $wpdb->insert_id : 0;
}

/**
 * A workspace's log, newest first.
 *
 * @param int $workspace_id Workspace id.
 * @param int $limit        Most rows to return.
 * @return object[] Rows with the acting user's display_name.
 */
function chkm_get_audit_log( $workspace_id, $limit = 100 ) {
	global $wpdb;
	$table = chkm_table( 'audit_log' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table() and $wpdb.
	$sql = $wpdb->prepare( "SELECT l.*, u.display_name FROM {$table} l LEFT JOIN {$wpdb->users} u ON u.ID = l.user_id WHERE l.workspace_id = %d ORDER BY l.id DESC LIMIT %d", absint( $workspace_id ), max( 1, min( 500, absint( $limit ) ) ) );
	return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
}

// ---------------------------------------------------------------------------
// Migration from events without workspaces
// ---------------------------------------------------------------------------

/**
 * Put every event that has no workspace into a default one (kids events into
 * "Kids check-in", the rest into "Events"), give their attendance and
 * registrations the workspace id, and make every CheckMate Coordinator a
 * Coordinator in each new workspace and a CheckMate Member on the site.
 * Safe to run again: it only touches rows without a workspace.
 *
 * @return int[] Ids of the workspaces it created.
 */
function chkm_migrate_to_workspaces() {
	global $wpdb;
	$events_t = chkm_table( 'events' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$events  = (array) $wpdb->get_results( "SELECT id, preset, registration_enabled, secure_checkout FROM {$events_t} WHERE workspace_id = 0" );
	$created = array();
	$types   = chkm_workspace_types();
	foreach ( chkm_workspace_migration_plan( $events ) as $item ) {
		$data = chkm_sanitize_workspace(
			array(
				'name'     => $item['name'],
				'ws_type'  => $item['ws_type'],
				'audience' => $types[ $item['ws_type'] ]['audience'],
				'modules'  => $item['modules'],
			)
		);
		$id   = chkm_create_workspace( $data );
		if ( ! $id ) {
			continue;
		}
		$created[] = $id;
		$ids       = implode( ',', array_map( 'intval', $item['event_ids'] ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); ids are integers.
		$wpdb->query( $wpdb->prepare( "UPDATE {$events_t} SET workspace_id = %d WHERE id IN ({$ids}) AND workspace_id = 0", $id ) );
	}
	foreach ( array( 'attendance', 'registrations' ) as $name ) {
		$table = chkm_table( $name );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
		$wpdb->query( "UPDATE {$table} t JOIN {$events_t} e ON e.id = t.event_id SET t.workspace_id = e.workspace_id WHERE t.workspace_id = 0" );
	}

	$coordinators = get_users(
		array(
			'role'   => 'chkm_coordinator',
			'fields' => 'ID',
		)
	);
	foreach ( $coordinators as $user_id ) {
		foreach ( $created as $workspace_id ) {
			chkm_set_workspace_role( $workspace_id, (int) $user_id, 'coordinator' );
		}
		$user = new WP_User( (int) $user_id );
		$user->remove_role( 'chkm_coordinator' );
		$user->add_role( 'chkm_member' );
	}
	return $created;
}
