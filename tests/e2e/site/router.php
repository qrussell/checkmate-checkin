<?php
/**
 * Router for PHP's built-in web server: serve real files, send everything
 * else to WordPress (pretty permalinks). Run from the site folder:
 * php -S 127.0.0.1:8080 router.php
 */
$chkm_path = (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$chkm_file = __DIR__ . $chkm_path;
if ( '/' !== $chkm_path && is_file( $chkm_file ) ) {
	return false;
}
if ( is_dir( $chkm_file ) && is_file( rtrim( $chkm_file, '/' ) . '/index.php' ) ) {
	chdir( $chkm_file );
	require rtrim( $chkm_file, '/' ) . '/index.php';
	return;
}
chdir( __DIR__ );
require __DIR__ . '/index.php';
