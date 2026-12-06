<?php
/**
 * Runs when the plugin is deleted from the Plugins screen. Roles, the site-wide
 * secret key and text message credentials are always removed. Organizations,
 * workspaces (with their roles, people and templates), activities, households,
 * members, authorized adults, attendance, registrations and the change log are
 * removed only when "Delete all ..." is ticked under CheckMate → Settings.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/roles.php';
chkm_remove_roles();
delete_option( 'chkm_secret_key' );
delete_option( 'chkm_text_settings' ); // Holds the text message provider's credentials.

$chkm_opts = get_option( 'chkm_settings', [] );
if ( empty( $chkm_opts['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;
foreach ( [ 'organizations', 'organization_people', 'workspaces', 'workspace_roles', 'workspace_people', 'audit_log', 'households', 'members', 'authorized_adults', 'events', 'attendance', 'registrations', 'registration_people' ] as $chkm_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}chkm_{$chkm_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
}
delete_option( 'chkm_settings' );
delete_option( 'chkm_db_version' );
delete_option( 'chkm_default_organization_id' );
delete_option( 'chkm_workspace_templates' );
