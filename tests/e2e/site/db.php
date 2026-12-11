<?php
/**
 * Run one SQL query on the e2e site and print the rows as JSON, for tests
 * that check what was saved: php db.php "SELECT ..."
 */
if ( PHP_SAPI !== 'cli' ) {
	exit;
}
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
require __DIR__ . '/wp-load.php';
global $wpdb;
echo wp_json_encode( $wpdb->get_results( $argv[1], ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.Security.EscapeOutput.OutputNotEscaped -- test helper.
