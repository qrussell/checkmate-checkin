<?php
/**
 * Runs when the plugin is deleted from the Plugins screen. Roles, keys and
 * stored credentials, devices with app notifications on and every scheduled
 * job are always removed. Everything else CheckMate stored (tables, options,
 * user settings, files, the logos it uploaded) goes only when "Delete all
 * CheckMate data" is ticked under CheckMate → Settings, and accounts whose
 * only roles are CheckMate roles only when "Also delete CheckMate-only
 * accounts" is ticked as well. See includes/uninstall.php.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/roles.php';
require_once __DIR__ . '/includes/uninstall.php';

$chkm_opts = get_option( 'chkm_settings', array() );
$chkm_all  = ! empty( $chkm_opts['delete_on_uninstall'] );

// Before the roles go: afterwards these people are Subscribers like anyone else.
if ( $chkm_all && ! empty( $chkm_opts['delete_users_on_uninstall'] ) ) {
	chkm_delete_checkmate_only_users();
}

chkm_remove_roles();
// License: free it on the license server so it can be used on another site.
if ( file_exists( __DIR__ . '/includes/license.php' ) ) {
	if ( ! defined( 'CHKM_FILE' ) ) {
		define( 'CHKM_FILE', __DIR__ . '/checkmate-checkin.php' );
	}
	require_once __DIR__ . '/includes/license.php';
	chkm_license_client()->deactivate();
}
delete_option( 'chkm_license' );
delete_option( 'chkm_secret_key' );
delete_option( 'chkm_text_settings' ); // Holds the text message provider's credentials.
delete_option( 'chkm_text_reply_key' ); // The secret in the address text replies come to.
delete_option( 'chkm_signin' ); // Holds the Google client secret.
delete_option( 'chkm_access' ); // Holds the Turnstile secret.
delete_option( 'chkm_access_key' );
delete_option( 'chkm_push_vapid' ); // The site's private key for app notifications.
delete_option( 'chkm_qz_signing' ); // The site's private key for QZ Tray label printing.
// Devices with app notifications on: useless without the key above.
foreach ( array( 'chkm_push_subs', 'chkm_push_endpoint', 'chkm_handover_pin' ) as $chkm_meta ) {
	delete_metadata( 'user', 0, $chkm_meta, '', true );
}
chkm_uninstall_cron();
delete_option( 'chkm_flush_rewrites' );
delete_option( 'chkm_cache_skip' );
delete_transient( 'chkm_page_cache_check' );

if ( $chkm_all ) {
	chkm_uninstall_data();
}
