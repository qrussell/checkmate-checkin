<?php
/**
 * Site roles and capabilities: the first of two permission layers.
 *
 * | Who               | How                               | Can                                                           |
 * |-------------------|-----------------------------------|---------------------------------------------------------------|
 * | Administrator     | WordPress administrator + caps    | Everything, including settings and sign-in setup              |
 * | CheckMate Manager | Role "CheckMate Manager"          | Create workspaces and templates, manage the People directory, |
 * |                   |                                   | assign workspace roles anywhere (everything in every workspace)|
 * | Member            | Role "CheckMate Member"           | Own profile and household; joins workspaces                   |
 * | Guest             | No account (secret URL only)      | Public links and household codes                              |
 *
 * Inside each workspace a person's workspace role decides what they can do
 * there (second layer, see workspaces.php and chkm_can()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Change plugin settings, see and regenerate the site-wide secret URL. */
define( 'CHKM_CAP_MANAGE_SETTINGS', 'chkm_manage_settings' );
/** Create workspaces and templates; holds every permission in every workspace. */
define( 'CHKM_CAP_MANAGE_WORKSPACES', 'chkm_manage_workspaces' );
/** Add and edit any household, its members and authorized adults (the People directory). */
define( 'CHKM_CAP_MANAGE_PEOPLE', 'chkm_manage_people' );
/** Keep one's own household and check its members in and out. */
define( 'CHKM_CAP_CHECK_IN', 'chkm_check_in' );

/**
 * Plugin roles and the plugin capabilities of each, including WordPress'
 * administrator role, which only gains capabilities.
 *
 * @return array<string, array{label: string|null, caps: string[]}>
 */
function chkm_role_definitions() {
	return [
		'administrator' => [
			'label' => null, // Built-in role: left as it is, plugin caps are added.
			'caps'  => [ CHKM_CAP_MANAGE_SETTINGS, CHKM_CAP_MANAGE_WORKSPACES, CHKM_CAP_MANAGE_PEOPLE, CHKM_CAP_CHECK_IN ],
		],
		'chkm_manager'  => [
			'label' => 'CheckMate Manager',
			'caps'  => [ CHKM_CAP_MANAGE_WORKSPACES, CHKM_CAP_MANAGE_PEOPLE, CHKM_CAP_CHECK_IN ],
		],
		'chkm_member'   => [
			'label' => 'CheckMate Member',
			'caps'  => [ CHKM_CAP_CHECK_IN ],
		],
	];
}

/**
 * Roles and capabilities from before workspaces. Their holders are moved to
 * workspace roles by chkm_migrate_to_workspaces(), then they are removed.
 *
 * @return array{roles: string[], caps: string[]}
 */
function chkm_obsolete_roles() {
	return [
		'roles' => [ 'chkm_coordinator' ],
		'caps'  => [ 'chkm_manage_events', 'chkm_view_attendance', 'chkm_manage_households' ],
	];
}

/** Every capability the plugin adds. */
function chkm_all_caps() {
	$caps = [];
	foreach ( chkm_role_definitions() as $def ) {
		$caps = array_merge( $caps, $def['caps'] );
	}
	return array_values( array_unique( $caps ) );
}

/** Create the plugin roles and grant capabilities. Safe to run again. */
function chkm_install_roles() {
	foreach ( chkm_role_definitions() as $slug => $def ) {
		$role = get_role( $slug );
		if ( ! $role && null !== $def['label'] ) {
			$role = add_role( $slug, $def['label'], [ 'read' => true ] );
		}
		if ( ! $role ) {
			continue;
		}
		foreach ( $def['caps'] as $cap ) {
			$role->add_cap( $cap );
		}
	}
}

/**
 * Remove roles and capabilities from before workspaces. Run after
 * chkm_migrate_to_workspaces(), which moves the people who held them.
 */
function chkm_remove_obsolete_roles() {
	$old = chkm_obsolete_roles();
	foreach ( $old['roles'] as $slug ) {
		$users = get_users(
			[
				'role'   => $slug,
				'fields' => 'ID',
			]
		);
		foreach ( $users as $user_id ) {
			$user = new WP_User( $user_id );
			$user->remove_role( $slug );
			if ( empty( $user->roles ) ) {
				$user->add_role( 'chkm_member' );
			}
		}
		remove_role( $slug );
	}
	foreach ( wp_roles()->role_objects as $role ) {
		foreach ( $old['caps'] as $cap ) {
			if ( $role->has_cap( $cap ) ) {
				$role->remove_cap( $cap );
			}
		}
	}
}

/**
 * Remove the plugin roles and capabilities. Users who had a plugin role are
 * moved to Subscriber so they keep their account.
 */
function chkm_remove_roles() {
	$roles = chkm_role_definitions();
	foreach ( chkm_obsolete_roles()['roles'] as $slug ) {
		$roles[ $slug ] = [
			'label' => $slug,
			'caps'  => [],
		];
	}
	foreach ( $roles as $slug => $def ) {
		if ( null !== $def['label'] ) {
			$users = get_users(
				[
					'role'   => $slug,
					'fields' => 'ID',
				]
			);
			foreach ( $users as $user_id ) {
				$user = new WP_User( $user_id );
				$user->remove_role( $slug );
				if ( empty( $user->roles ) ) {
					$user->add_role( 'subscriber' );
				}
			}
			remove_role( $slug );
			continue;
		}
		$role = get_role( $slug );
		if ( $role ) {
			foreach ( array_merge( $def['caps'], chkm_obsolete_roles()['caps'] ) as $cap ) {
				$role->remove_cap( $cap );
			}
		}
	}
}
