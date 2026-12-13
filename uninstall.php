<?php
/**
 * Runs when the plugin is deleted from the Plugins screen. Roles, the site-wide
 * secret key, text message credentials, the app notification key and devices,
 * the Google client and the scheduled clean-ups are always removed. Organizations,
 * workspaces (with their roles, people and templates), activities, households,
 * members, authorized adults, attendance, registrations, rooms, volunteer
 * positions, shifts and blockout dates, photos, and the change log are
 * removed only when "Delete all ..." is ticked under CheckMate → Settings.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/roles.php';
chkm_remove_roles();
delete_option( 'chkm_secret_key' );
delete_option( 'chkm_text_settings' ); // Holds the text message provider's credentials.
delete_option( 'chkm_signin' ); // Holds the Google client secret.
delete_option( 'chkm_access' ); // Holds the Turnstile secret.
delete_option( 'chkm_access_key' );
delete_option( 'chkm_push_vapid' ); // The site's private key for app notifications.
delete_option( 'chkm_qz_signing' ); // The site's private key for QZ Tray label printing.
// Devices with app notifications on: useless without the key above.
foreach ( array( 'chkm_push_subs', 'chkm_push_endpoint' ) as $chkm_meta ) {
	delete_metadata( 'user', 0, $chkm_meta, '', true );
}
wp_clear_scheduled_hook( 'chkm_shift_reminders' );
wp_clear_scheduled_hook( 'chkm_registration_reminders' );
wp_clear_scheduled_hook( 'chkm_screening_cleanup' );
wp_clear_scheduled_hook( 'chkm_retention_cleanup' );
delete_option( 'chkm_flush_rewrites' );
delete_option( 'chkm_cache_skip' );
delete_transient( 'chkm_page_cache_check' );
wp_clear_scheduled_hook( 'chkm_page_cache_check' );

$chkm_opts = get_option( 'chkm_settings', array() );
if ( empty( $chkm_opts['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'organizations', 'organization_people', 'user_logins', 'invites', 'access_grants', 'stations', 'workspaces', 'workspace_roles', 'workspace_people', 'audit_log', 'households', 'members', 'authorized_adults', 'household_workspaces', 'events', 'attendance', 'slips', 'registrations', 'registration_people', 'rooms', 'room_staff', 'positions', 'assignments', 'blockouts', 'alerts', 'alert_recipients' ) as $chkm_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}chkm_{$chkm_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
}
$chkm_up  = wp_upload_dir( null, false );
$chkm_dir = trailingslashit( $chkm_up['basedir'] ) . 'checkmate-private/';
if ( is_dir( $chkm_dir ) ) {
	foreach ( (array) glob( $chkm_dir . '*.jpg' ) as $chkm_file ) {
		wp_delete_file( $chkm_file );
	}
	wp_delete_file( $chkm_dir . '.htaccess' );
	wp_delete_file( $chkm_dir . 'index.php' );
	rmdir( $chkm_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own, now empty, folder.
}
delete_option( 'chkm_settings' );
delete_option( 'chkm_db_version' );
delete_option( 'chkm_default_organization_id' );
delete_option( 'chkm_workspace_templates' );
delete_option( 'chkm_branding' );
delete_option( 'chkm_setup' );
delete_option( 'chkm_draft_wanted_modules' );
delete_option( 'chkm_org_branding' );
delete_option( 'chkm_app_page' );
delete_option( 'chkm_send_alerts_granted' );
delete_option( 'chkm_poster_choices' );
delete_option( 'chkm_poster_styles' );
delete_option( 'chkm_ws_branding' );
delete_option( 'chkm_ws_branding_policy' );
delete_option( 'chkm_retention_last' );
// The home screen icons made from the branding logo.
$chkm_icon_dir = wp_upload_dir( null, false )['basedir'] . '/checkmate-app-icons';
foreach ( (array) glob( $chkm_icon_dir . '/*.png' ) as $chkm_icon_file ) {
	wp_delete_file( (string) $chkm_icon_file );
}
if ( is_dir( $chkm_icon_dir ) ) {
	rmdir( $chkm_icon_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own empty folder.
}
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'chkm\_suspended\_from\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
foreach ( array( 'chkm_unverified', 'chkm_pending', 'chkm_no_password', 'chkm_phone', 'chkm_contact_pref', 'chkm_locked', 'chkm_locked_reason', 'chkm_received_via', 'chkm_reply_notify_all', 'chkm_muted_workspaces' ) as $chkm_meta ) {
	delete_metadata( 'user', 0, $chkm_meta, '', true );
}
$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'chkm\\_team\\_seen\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
