<?php
/**
 * Plugin Name: CheckMate
 * Plugin URI:  https://github.com/qrussell/checkmate-checkin
 * Description: Event check-in and check-out from mobile devices for churches, schools, daycares and any organization that hosts events. Each event gets its own secret QR code link.
 * Version:     0.1.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author:      Quentin Russell
 * License:     GPL v2 or later
 * Text Domain: checkmate-checkin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// 1. CONSTANTS
define( 'CHKM_VERSION', '0.1.0' );
define( 'CHKM_FILE', __FILE__ );
define( 'CHKM_DIR', plugin_dir_path( __FILE__ ) );
define( 'CHKM_URL', plugin_dir_url( __FILE__ ) );

// 2. FILES
require_once CHKM_DIR . 'includes/helpers.php';
require_once CHKM_DIR . 'includes/roles.php';
require_once CHKM_DIR . 'includes/db.php';
require_once CHKM_DIR . 'includes/events.php';
require_once CHKM_DIR . 'includes/secret-url.php';
require_once CHKM_DIR . 'admin/settings.php';
require_once CHKM_DIR . 'admin/events.php';

// 3. GITHUB UPDATE CHECKER
// Uses the latest GitHub release and installs its checkmate-checkin.zip
// asset (built by bin/build-zip.sh in .github/workflows/release.yml).
if ( file_exists( CHKM_DIR . 'plugin-update-checker/plugin-update-checker.php' ) ) {
	require_once CHKM_DIR . 'plugin-update-checker/plugin-update-checker.php';

	$chkm_update_checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
		'https://github.com/qrussell/checkmate-checkin/',
		__FILE__,
		'checkmate-checkin'
	);
	$chkm_update_checker->setBranch( 'main' );
	$chkm_update_checker->getVcsApi()->enableReleaseAssets( '/checkmate-checkin\.zip$/' );
}

// 4. ACTIVATION AND UPGRADES
register_activation_hook( __FILE__, 'chkm_activate' );
register_deactivation_hook( __FILE__, 'chkm_deactivate' );

/**
 * Create tables, roles and the default organization, make sure the site-wide
 * secret key exists, and register the check-in URL so the first visit after
 * activation works.
 */
function chkm_activate() {
	chkm_maybe_upgrade();
	chkm_get_secret_key();
	chkm_register_rewrite();
	flush_rewrite_rules();
}

/** Remove the check-in URL. Roles, tables and data stay until the plugin is deleted. */
function chkm_deactivate() {
	flush_rewrite_rules();
}

add_action( 'plugins_loaded', 'chkm_maybe_upgrade' );
/** Bring tables and roles up to date after an update installed through the updater. */
function chkm_maybe_upgrade() {
	if ( get_option( 'chkm_db_version' ) === CHKM_DB_VERSION ) {
		return;
	}
	chkm_install_tables();
	chkm_install_roles();
	chkm_default_organization_id();
	update_option( 'chkm_db_version', CHKM_DB_VERSION );
}
