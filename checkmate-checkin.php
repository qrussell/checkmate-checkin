<?php
/**
 * Plugin Name: CheckMate
 * Plugin URI:  https://checkmate.cielocloud.org/
 * Description: Check-in, registration and volunteer workspaces for churches, schools, daycares and any organization that hosts programs, from phones. Each workspace has its own roles, and each activity its own secret QR code link.
 * Version:     0.1.0-beta.25
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author:      Cielo Cloud Plugins
 * Author URI:  https://cielocloud.org/
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI:  https://checkmate.cielocloud.org/checkmate-checkin/
 * Text Domain: checkmate-checkin
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// 1. CONSTANTS
define( 'CHKM_VERSION', '0.1.0-beta.25' );
define( 'CHKM_FILE', __FILE__ );
define( 'CHKM_DIR', plugin_dir_path( __FILE__ ) );
define( 'CHKM_URL', plugin_dir_url( __FILE__ ) );

// 2. FILES
require_once CHKM_DIR . 'includes/helpers.php';
require_once CHKM_DIR . 'includes/addons.php';
require_once CHKM_DIR . 'includes/limits.php';
require_once CHKM_DIR . 'includes/ui.php';
require_once CHKM_DIR . 'includes/branding.php';
require_once CHKM_DIR . 'includes/mail.php';
require_once CHKM_DIR . 'includes/app-icon.php';
require_once CHKM_DIR . 'includes/roles.php';
require_once CHKM_DIR . 'includes/db.php';
require_once CHKM_DIR . 'includes/workspaces.php';
require_once CHKM_DIR . 'includes/workspace-branding.php';
require_once CHKM_DIR . 'includes/starters.php';
require_once CHKM_DIR . 'includes/events.php';
require_once CHKM_DIR . 'includes/registration.php';
require_once CHKM_DIR . 'includes/checkin.php';
require_once CHKM_DIR . 'includes/notify.php';
require_once CHKM_DIR . 'includes/text-safety.php';
require_once CHKM_DIR . 'includes/push.php';
require_once CHKM_DIR . 'includes/messages.php';
require_once CHKM_DIR . 'includes/send-queue.php';
require_once CHKM_DIR . 'includes/secret-url.php';
require_once CHKM_DIR . 'includes/access.php';
require_once CHKM_DIR . 'includes/workspace-link.php';
require_once CHKM_DIR . 'includes/people.php';
require_once CHKM_DIR . 'includes/accounts.php';
require_once CHKM_DIR . 'includes/page-cache.php';
require_once CHKM_DIR . 'includes/email-code.php';
require_once CHKM_DIR . 'includes/two-factor.php';
require_once CHKM_DIR . 'includes/users.php';
require_once CHKM_DIR . 'includes/user-picker.php';
require_once CHKM_DIR . 'includes/coparents.php';
require_once CHKM_DIR . 'includes/stations.php';
require_once CHKM_DIR . 'includes/handover.php';
require_once CHKM_DIR . 'includes/kids.php';
require_once CHKM_DIR . 'includes/pickup-shares.php';
require_once CHKM_DIR . 'includes/pickup-people.php';
require_once CHKM_DIR . 'includes/pickup-restrictions.php';
require_once CHKM_DIR . 'includes/second-homes.php';
require_once CHKM_DIR . 'includes/cards.php';
require_once CHKM_DIR . 'includes/labels.php';
require_once CHKM_DIR . 'includes/volunteers.php';
require_once CHKM_DIR . 'includes/offline.php';
require_once CHKM_DIR . 'includes/reports.php';
require_once CHKM_DIR . 'includes/reminders.php';
require_once CHKM_DIR . 'includes/screening.php';
require_once CHKM_DIR . 'includes/time-limits.php';
require_once CHKM_DIR . 'includes/parent-location.php';
require_once CHKM_DIR . 'includes/door-check.php';
require_once CHKM_DIR . 'includes/pickup-pass.php';
require_once CHKM_DIR . 'includes/door-room.php';
require_once CHKM_DIR . 'includes/slips.php';
require_once CHKM_DIR . 'includes/photos.php';
require_once CHKM_DIR . 'includes/practice.php';
require_once CHKM_DIR . 'includes/alerts.php';
require_once CHKM_DIR . 'includes/posters.php';
require_once CHKM_DIR . 'includes/import.php';
require_once CHKM_DIR . 'includes/ratios.php';
require_once CHKM_DIR . 'includes/rosters.php';
require_once CHKM_DIR . 'includes/room-checkout.php';
require_once CHKM_DIR . 'includes/headcounts.php';
require_once CHKM_DIR . 'includes/roll-call.php';
require_once CHKM_DIR . 'includes/followups.php';
require_once CHKM_DIR . 'includes/clearances.php';
require_once CHKM_DIR . 'includes/lessons.php';
require_once CHKM_DIR . 'includes/sync.php';
require_once CHKM_DIR . 'includes/calendar.php';
require_once CHKM_DIR . 'includes/notify-parent.php';
require_once CHKM_DIR . 'includes/conversations.php';
require_once CHKM_DIR . 'includes/broadcasts.php';
require_once CHKM_DIR . 'includes/privacy.php';
require_once CHKM_DIR . 'includes/family-codes.php';
require_once CHKM_DIR . 'includes/transfer.php';
require_once CHKM_DIR . 'includes/uninstall.php';
require_once CHKM_DIR . 'public/registration.php';
require_once CHKM_DIR . 'public/checkin.php';
require_once CHKM_DIR . 'public/account.php';
require_once CHKM_DIR . 'public/app.php';
require_once CHKM_DIR . 'public/app-member.php';
require_once CHKM_DIR . 'public/app-manage.php';
require_once CHKM_DIR . 'public/app-users.php';
require_once CHKM_DIR . 'public/app-alerts.php';
require_once CHKM_DIR . 'public/app-push.php';
require_once CHKM_DIR . 'public/app-messages.php';
require_once CHKM_DIR . 'public/app-nav.php';
require_once CHKM_DIR . 'admin/settings.php';
require_once CHKM_DIR . 'admin/setup.php';
require_once CHKM_DIR . 'admin/workspaces.php';
require_once CHKM_DIR . 'admin/organizations.php';
require_once CHKM_DIR . 'admin/events.php';
require_once CHKM_DIR . 'admin/volunteers.php';
require_once CHKM_DIR . 'admin/households.php';
require_once CHKM_DIR . 'admin/families.php';
require_once CHKM_DIR . 'admin/import.php';
require_once CHKM_DIR . 'admin/reports.php';
require_once CHKM_DIR . 'admin/users.php';
require_once CHKM_DIR . 'admin/transfer.php';

// 3. LICENSE AND UPDATES
// Updates come through Cielo Cloud's license server, by the Cielo License SDK
// in cielo-license/ with the store's settings in cielo-license.json. The
// server points the plugin at the GitHub releases of qrussell/checkmate-checkin
// (betas included for sites on a beta). They are free; a license is optional.
// The option keeps the name CheckMate's own client used, so a saved license
// stays. includes/license.php adds CheckMate's text to the License box.
// Guarded so a build without the license files still loads.
if ( file_exists( CHKM_DIR . 'cielo-license/cielo-license.php' ) ) {
	require_once CHKM_DIR . 'cielo-license/cielo-license.php';
	cielo_license_register(
		__FILE__,
		array(
			'option'       => 'chkm_license',
			'license_page' => false, // The License box is on CheckMate → Settings → Add-ons and license.
		)
	);
	require_once CHKM_DIR . 'includes/license.php';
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
	chkm_push_keys(); // The key pair app notifications are signed with.
	chkm_register_rewrite();
	chkm_register_account_rewrite();
	chkm_register_app_rewrite();
	flush_rewrite_rules();
	if ( chkm_setup_needed() ) {
		set_transient( 'chkm_setup_redirect', 1, MINUTE_IN_SECONDS );
	}
}

/** Remove the check-in URL. Roles, tables and data stay until the plugin is deleted. */
function chkm_deactivate() {
	wp_clear_scheduled_hook( 'chkm_shift_reminders' );
	wp_clear_scheduled_hook( 'chkm_registration_reminders' );
	wp_clear_scheduled_hook( 'chkm_screening_cleanup' );
	wp_clear_scheduled_hook( 'chkm_code_refresh' );
	wp_clear_scheduled_hook( 'chkm_page_cache_check' );
	flush_rewrite_rules();
}

add_action( 'init', 'chkm_load_textdomain', 0 );
/**
 * Load CheckMate's own translations (languages/), so the plugin works in the
 * site's language. Translations installed in wp-content/languages/plugins/
 * win, so a translator can still replace one there.
 */
function chkm_load_textdomain() {
	load_plugin_textdomain( 'checkmate-checkin', false, dirname( plugin_basename( CHKM_FILE ) ) . '/languages' );
}

// On init, right after the translations: default names the upgrade stores
// (roles, the first organization) are then in the site's language.
add_action( 'init', 'chkm_maybe_upgrade', 1 );
/**
 * Bring tables and roles up to date after an update installed through the
 * updater. Version 4 moves events into workspaces and Coordinators onto
 * workspace roles (chkm_migrate_to_workspaces()).
 */
function chkm_maybe_upgrade() {
	if ( get_option( 'chkm_db_version' ) === CHKM_DB_VERSION ) {
		return;
	}
	chkm_install_tables();
	chkm_door_check_upgrade();
	chkm_install_roles();
	chkm_default_organization_id();
	chkm_fill_missing_registration_keys();
	chkm_migrate_to_workspaces();
	chkm_assign_workspace_owners();
	chkm_remove_obsolete_roles();
	chkm_grant_send_alerts_to_messengers();
	chkm_conversations_upgrade();
	update_option( 'chkm_db_version', CHKM_DB_VERSION );
	update_option( 'chkm_flush_rewrites', 1 );
}

add_action( 'init', 'chkm_maybe_flush_rewrites', 99 );
/** After an update adds URLs, rebuild WordPress' rewrite rules once. */
function chkm_maybe_flush_rewrites() {
	if ( get_option( 'chkm_flush_rewrites' ) ) {
		delete_option( 'chkm_flush_rewrites' );
		flush_rewrite_rules();
	}
}
