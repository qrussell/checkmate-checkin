<?php
/**
 * Roles and capabilities.
 *
 * | Who           | How                                   | Can                                                       |
 * |---------------|---------------------------------------|-----------------------------------------------------------|
 * | Administrator | WordPress administrator + plugin caps | Everything, including settings and secret URLs            |
 * | Coordinator   | Role "CheckMate Coordinator"          | Run events, manage households and members, see attendance |
 * | Member/Parent | Role "CheckMate Member"               | Keep own household and authorized adults; check in/out    |
 * | Guest         | No account (secret URL only)          | Check in by typing names and a phone number               |
 *
 * Guests never log in, so they have no WordPress role: an event's secret
 * check-in URL is what lets them in.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Change plugin settings, see and regenerate the site-wide secret URL. */
define( 'CHKM_CAP_MANAGE_SETTINGS', 'chkm_manage_settings' );
/** Create and edit events, see and regenerate their secret URLs and QR codes. */
define( 'CHKM_CAP_MANAGE_EVENTS', 'chkm_manage_events' );
/** Read attendance (the check-in/check-out log). */
define( 'CHKM_CAP_VIEW_ATTENDANCE', 'chkm_view_attendance' );
/** Add and edit any household, its members and authorized adults. */
define( 'CHKM_CAP_MANAGE_HOUSEHOLDS', 'chkm_manage_households' );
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
		'administrator'    => [
			'label' => null, // Built-in role: left as it is, plugin caps are added.
			'caps'  => [ CHKM_CAP_MANAGE_SETTINGS, CHKM_CAP_MANAGE_EVENTS, CHKM_CAP_VIEW_ATTENDANCE, CHKM_CAP_MANAGE_HOUSEHOLDS, CHKM_CAP_CHECK_IN ],
		],
		'chkm_coordinator' => [
			'label' => 'CheckMate Coordinator',
			'caps'  => [ CHKM_CAP_MANAGE_EVENTS, CHKM_CAP_VIEW_ATTENDANCE, CHKM_CAP_MANAGE_HOUSEHOLDS, CHKM_CAP_CHECK_IN ],
		],
		'chkm_member'      => [
			'label' => 'CheckMate Member',
			'caps'  => [ CHKM_CAP_CHECK_IN ],
		],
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
 * Remove the plugin roles and capabilities. Users who had a plugin role are
 * moved to Subscriber so they keep their account.
 */
function chkm_remove_roles() {
	foreach ( chkm_role_definitions() as $slug => $def ) {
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
			foreach ( $def['caps'] as $cap ) {
				$role->remove_cap( $cap );
			}
		}
	}
}
