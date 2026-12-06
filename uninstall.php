<?php
/**
 * Runs when the plugin is deleted from the Plugins screen. Roles and the
 * site-wide secret key are always removed. Organizations, events, households,
 * members, authorized adults and attendance are removed only when "Delete all
 * ..." is ticked under CheckMate → Settings.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/roles.php';
chkm_remove_roles();
delete_option( 'chkm_secret_key' );

$chkm_opts = get_option( 'chkm_settings', [] );
if ( empty( $chkm_opts['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;
foreach ( [ 'organizations', 'households', 'members', 'authorized_adults', 'events', 'attendance' ] as $chkm_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}chkm_{$chkm_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
}
delete_option( 'chkm_settings' );
delete_option( 'chkm_db_version' );
delete_option( 'chkm_default_organization_id' );
