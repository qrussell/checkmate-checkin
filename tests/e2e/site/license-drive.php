<?php
/**
 * Drives CheckMate's license client on the e2e site for test_license.py:
 *   php license-drive.php '<json>'
 * with {"domain": "...", "mode": {...switches...}, "do": [steps], "addon": "pay"}
 * ("addon" drives an add-on's client instead of CheckMate's, e.g. "pay" for
 * chkm_pay_license_client()). The site's
 * address is changed to "domain" (as if a copy on another site), the pretend
 * server's switches set, the client's caches emptied, then each step runs and
 * its result is printed as one JSON object. See site/license-mock.php.
 */
if ( PHP_SAPI !== 'cli' ) {
	exit;
}
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$chkm_in                = json_decode( $argv[1], true );
$chkm_domain            = isset( $chkm_in['domain'] ) ? $chkm_in['domain'] : '';
if ( '' !== $chkm_domain ) {
	// Before WordPress loads, so the client sees this address from the start.
	$GLOBALS['wp_filter'] = array(
		'home_url' => array(
			10 => array(
				array(
					'function'      => function () use ( $chkm_domain ) {
						return 'https://' . $chkm_domain;
					},
					'accepted_args' => 1,
				),
			),
		),
	);
}
require __DIR__ . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

update_option( 'chkm_test_license', isset( $chkm_in['mode'] ) ? $chkm_in['mode'] : array(), false );
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%cls_client_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
wp_cache_flush();

$chkm_pre  = empty( $chkm_in['addon'] ) ? 'chkm' : 'chkm_' . preg_replace( '/[^a-z]/', '', $chkm_in['addon'] );
$chkm_c    = call_user_func( $chkm_pre . '_license_client' );
$chkm_file = constant( strtoupper( $chkm_pre ) . '_FILE' );
$chkm_ver  = constant( strtoupper( $chkm_pre ) . '_VERSION' );
$chkm_out  = array();
foreach ( isset( $chkm_in['do'] ) ? $chkm_in['do'] : array() as $chkm_i => $chkm_step ) {
	$chkm_name = $chkm_step[0];
	switch ( $chkm_name ) {
		case 'activate':
			$r = $chkm_c->activate( $chkm_step[1], $chkm_step[2] );
			$r = is_wp_error( $r ) ? $r->get_error_code() : $r;
			break;
		case 'deactivate':
			$r = $chkm_c->deactivate();
			$r = is_wp_error( $r ) ? $r->get_error_code() : $r;
			break;
		case 'check':
			$r = $chkm_c->check( true );
			break;
		case 'saved':
			$r = $chkm_c->get();
			unset( $r['claim'] );
			break;
		case 'active':
			$r = array(
				'active'  => $chkm_c->is_active(),
				'updates' => $chkm_c->includes( 'updates' ),
			);
			break;
		case 'update':
			// What WordPress's update check would list for CheckMate.
			$t    = $chkm_c->add_update(
				(object) array(
					'checked'   => array( plugin_basename( $chkm_file ) => $chkm_ver ),
					'response'  => array(),
					'no_update' => array(),
				)
			);
			$item = isset( $t->response[ plugin_basename( $chkm_file ) ] ) ? $t->response[ plugin_basename( $chkm_file ) ] : null;
			$r    = $item ? array(
				'new_version' => $item->new_version,
				'package'     => $item->package,
			) : null;
			break;
		case 'download':
			$f = $chkm_c->download_package( false, 'ignored', null, array( 'plugin' => plugin_basename( $chkm_file ) ) );
			if ( is_wp_error( $f ) ) {
				$r = $f->get_error_code();
			} else {
				$r = file_get_contents( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				wp_delete_file( $f );
			}
			break;
		case 'mode':
			// Other switches from here on, with every cached answer gone (the last
			// signed answer, which the license SDK goes by while the store is down, stays).
			update_option( 'chkm_test_license', $chkm_step[1], false );
			foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_cls\\_client\\_%'" ) as $chkm_t ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( false === strpos( $chkm_t, '_offer_' ) && '_last' !== substr( $chkm_t, -5 ) ) {
					delete_transient( substr( $chkm_t, 11 ) );
				}
			}
			$r = true;
			break;
		case 'maintenance':
			// Maintenance mode, as WordPress turns it on before it downloads an update.
			if ( $chkm_step[1] ) {
				file_put_contents( ABSPATH . '.maintenance', '<?php $upgrading = ' . time() . ';' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			} else {
				unlink( ABSPATH . '.maintenance' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
			$r = true;
			break;
		case 'age':
			// Pretend the last good answer is this many days old.
			$l       = $chkm_c->get();
			$l['ok'] = time() - (int) $chkm_step[1] * DAY_IN_SECONDS;
			update_option( $chkm_pre . '_license', $l, false );
			$r = true;
			break;
		case 'box':
			// The License box's text, as an administrator sees it.
			wp_set_current_user( 1 );
			ob_start();
			call_user_func( $chkm_pre . '_render_license_box' );
			$r = wp_strip_all_tags( ob_get_clean() );
			break;
		default:
			$r = 'unknown step';
	}
	$chkm_out[] = array( $chkm_name, $r );
}
echo wp_json_encode( $chkm_out ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- test helper.
