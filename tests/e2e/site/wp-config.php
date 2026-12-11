<?php
/**
 * wp-config.php for the throwaway end-to-end test site (copied into the site
 * by tests/e2e/setup-site.sh). Everything comes from environment variables.
 */
define( 'DB_NAME', getenv( 'E2E_DB_NAME' ) ?: 'wp_e2e' );
define( 'DB_USER', getenv( 'E2E_DB_USER' ) ?: 'wp' );
define( 'DB_PASSWORD', false !== getenv( 'E2E_DB_PASSWORD' ) ? getenv( 'E2E_DB_PASSWORD' ) : 'wp' );
define( 'DB_HOST', getenv( 'E2E_DB_HOST' ) ?: '127.0.0.1' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

define( 'AUTH_KEY', 'e2e-a1' );
define( 'SECURE_AUTH_KEY', 'e2e-a2' );
define( 'LOGGED_IN_KEY', 'e2e-a3' );
define( 'NONCE_KEY', 'e2e-a4' );
define( 'AUTH_SALT', 'e2e-b1' );
define( 'SECURE_AUTH_SALT', 'e2e-b2' );
define( 'LOGGED_IN_SALT', 'e2e-b3' );
define( 'NONCE_SALT', 'e2e-b4' );

$table_prefix = 'wp_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', ( getenv( 'E2E_DIR' ) ?: '/tmp/chkm-e2e' ) . '/debug.log' );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISABLE_WP_CRON', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
