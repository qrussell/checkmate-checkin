<?php
/**
 * Integration tests: the plugin running inside a real WordPress with a real
 * database (the WordPress core test suite, from Composer). Each test runs in
 * a transaction that is rolled back, so tests don't see each other's data.
 *
 * Needs a MySQL or MariaDB database; see tests/integration/README.md.
 */
if ( PHP_SAPI !== 'cli' ) {
	exit;
}

$root = dirname( __DIR__, 2 );
require_once $root . '/vendor/autoload.php';

if ( false === getenv( 'WP_PHPUNIT__TESTS_CONFIG' ) ) {
	putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );
}
if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $root . '/vendor/yoast/phpunit-polyfills' );
}

$tests_dir = getenv( 'WP_PHPUNIT__DIR' );
require_once $tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	function () use ( $root ) {
		require $root . '/checkmate-checkin.php';
	}
);

// Mail never leaves the test run; tests read it from the mock mailer.
require $tests_dir . '/includes/bootstrap.php';

// Tables, roles and the default organization, as on activation. Created
// before any test starts its transaction, so they are real tables.
chkm_activate();

require_once __DIR__ . '/TestCase.php';
