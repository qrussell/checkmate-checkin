<?php
/**
 * Site roles and capabilities: the first of two permission layers.
 *
 * | Who               | How                               | Can                                                           |
 * |-------------------|-----------------------------------|---------------------------------------------------------------|
 * | Administrator     | WordPress administrator + caps    | Everything, including settings and sign-in setup              |
 * | CheckMate Manager | Role "CheckMate Manager"          | Create workspaces and templates, manage the People directory, |
 * |                   |                                   | oversee every workspace (name, owner, status only)            |
 * | Member            | Role "CheckMate Member"           | Own profile and household; joins workspaces                   |
 * | Guest             | No account (secret URL only)      | Public links and household codes                              |
 *
 * Inside each workspace a person's workspace role decides what they can do
 * there (second layer, see workspaces.php and chkm_can()).
 *
 * CheckMate access is kept apart from WordPress access. A person's WordPress
 * role (Subscriber, Editor, ...) stays what it is; CheckMate Manager or
 * CheckMate Member is added next to it as a second role (Users → Edit user →
 * CheckMate access). The CheckMate roles hold only "read" and CheckMate
 * capabilities, never a WordPress admin capability, so being a CheckMate
 * admin never makes someone a WordPress admin. WordPress Administrators
 * oversee every workspace but, like everyone, see inside one only through a
 * workspace role or logged emergency access. Nothing in CheckMate changes WordPress
 * roles, except an Administrator setting CheckMate access on a user.
 * People whose only roles are CheckMate roles stay out of wp-admin unless a
 * workspace role gives them CheckMate screens there.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Change plugin settings, see and regenerate the site-wide secret URL. */
define( 'CHKM_CAP_MANAGE_SETTINGS', 'chkm_manage_settings' );
/** Create workspaces and templates; oversee every workspace (not see inside it). */
define( 'CHKM_CAP_MANAGE_WORKSPACES', 'chkm_manage_workspaces' );
/** Open the People directory: the households of one's own workspaces, their members and authorized adults. */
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
	return array(
		'administrator' => array(
			'label' => null, // Built-in role: left as it is, plugin caps are added.
			'caps'  => array( CHKM_CAP_MANAGE_SETTINGS, CHKM_CAP_MANAGE_WORKSPACES, CHKM_CAP_MANAGE_PEOPLE, CHKM_CAP_CHECK_IN ),
		),
		'chkm_manager'  => array(
			'label' => __( 'CheckMate Manager', 'checkmate-checkin' ),
			'caps'  => array( CHKM_CAP_MANAGE_WORKSPACES, CHKM_CAP_MANAGE_PEOPLE, CHKM_CAP_CHECK_IN ),
		),
		'chkm_member'   => array(
			'label' => __( 'CheckMate Member', 'checkmate-checkin' ),
			'caps'  => array( CHKM_CAP_CHECK_IN ),
		),
	);
}

/**
 * Roles and capabilities from before workspaces. Their holders are moved to
 * workspace roles by chkm_migrate_to_workspaces(), then they are removed.
 *
 * @return array{roles: string[], caps: string[]}
 */
function chkm_obsolete_roles() {
	return array(
		'roles' => array( 'chkm_coordinator' ),
		'caps'  => array( 'chkm_manage_events', 'chkm_view_attendance', 'chkm_manage_households' ),
	);
}

/** Every capability the plugin adds. */
function chkm_all_caps() {
	$caps = array();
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
			$role = add_role( $slug, $def['label'], array( 'read' => true ) );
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
			array(
				'role'   => $slug,
				'fields' => 'ID',
			)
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
		$roles[ $slug ] = array(
			'label' => $slug,
			'caps'  => array(),
		);
	}
	foreach ( $roles as $slug => $def ) {
		if ( null !== $def['label'] ) {
			$users = get_users(
				array(
					'role'   => $slug,
					'fields' => 'ID',
				)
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

/**
 * The CheckMate roles, which only ever add CheckMate access.
 *
 * @return string[]
 */
function chkm_checkmate_roles() {
	return array( 'chkm_manager', 'chkm_member' );
}

/**
 * A user's CheckMate access from their roles.
 *
 * @param string[] $roles WordPress role slugs.
 * @return string admin (WordPress Administrator), manager, member or none.
 */
function chkm_access_level( array $roles ) {
	if ( in_array( 'administrator', $roles, true ) ) {
		return 'admin';
	}
	if ( in_array( 'chkm_manager', $roles, true ) ) {
		return 'manager';
	}
	return in_array( 'chkm_member', $roles, true ) ? 'member' : 'none';
}

/**
 * A user's roles after setting their CheckMate access. Their other WordPress
 * roles are kept as they are; someone left with no role becomes a Subscriber.
 *
 * @param string[] $roles  Current role slugs.
 * @param string   $access manager, member or none.
 * @return string[]
 */
function chkm_roles_with_access( array $roles, $access ) {
	$out = array_values( array_diff( $roles, chkm_checkmate_roles() ) );
	if ( in_array( $access, array( 'manager', 'member' ), true ) ) {
		$out[] = 'chkm_' . $access;
	}
	return $out ? $out : array( 'subscriber' );
}

/**
 * Whether a user has only CheckMate roles (no WordPress role of their own).
 *
 * @param string[] $roles WordPress role slugs.
 * @return bool
 */
function chkm_checkmate_only( array $roles ) {
	return $roles && ! array_diff( $roles, chkm_checkmate_roles() );
}
