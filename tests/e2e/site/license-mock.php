<?php
/**
 * Must-use plugin for the e2e site: a pretend Cielo License Server and a
 * pretend GitHub, so the license client is tested without the network and no
 * test ever calls cielocloud.org.
 *
 * The pretend server signs its answers the way the real one does (cls-sig-v1,
 * Ed25519) with its own key, which the license SDK's clients are told to trust
 * on plugins_loaded (for tests only). Its two
 * addresses are https://license.test/ and, as the fallback,
 * https://license-fallback.test/ (filter chkm_license_servers).
 *
 * Switches, in the option chkm_test_license (an array):
 *   down          the first address answers HTTP 500 (the fallback answers)
 *   down_all      both addresses answer HTTP 500
 *   github_down   GitHub answers HTTP 500
 *   maintenance   both addresses answer HTTP 503 while this site is in maintenance
 *                 mode, as when the site is the license server itself
 *   bad_sig       answers are signed with another key
 *   tamper        "expired" is changed to "valid" after signing
 *   unlicensed    what sites without a license get: nothing, see, can (default can)
 *   wrong_sha     GitHub's digest of the zip is wrong
 *   notice        an end-of-support notice in every answer
 *   no_betas      the product gives betas to no one
 *
 * Products: checkmate-checkin (sites without a license can update) and
 * checkmate-payments (they only see new versions). Licenses, all for
 * pat@example.com: CHKM-GOOD-1 and CHKM-GOOD-2 (lifetime, updates), CHKM-NOUPD
 * (plan without updates), CHKM-OLD (expired), and PAY-GOOD for Payments. Each
 * works on one site at a time.
 *
 * Every call is written to $E2E_DIR/license.log, one JSON line each.
 */

define( 'CHKM_TEST_KID', 'e2e0e2e0e2e0e2e0' );

/** The pretend store's key pair, made once per site. */
function chkm_test_license_keypair() {
	$kp = get_option( 'chkm_test_license_kp' );
	if ( ! $kp ) {
		$kp = base64_encode( sodium_crypto_sign_keypair() );
		update_option( 'chkm_test_license_kp', $kp, false );
	}
	return base64_decode( $kp );
}

// CheckMate and its add-ons (option chkm_<addon>_license) all trust the pretend store.
foreach ( array( 'chkm_license', 'chkm_pay_license' ) as $chkm_test_option ) {
	add_filter(
		$chkm_test_option . '_servers',
		function () {
			return array( 'https://license.test/wp-json/cielo-licenses/v1/', 'https://license-fallback.test/wp-json/cielo-licenses/v1/' );
		}
	);
}
/*
 * The license SDK takes the store's keys from cielo-license.json and has no
 * filter for them, so its clients are told here, in this site only, to trust
 * the pretend store's key too (as the license server's test kit does).
 */
add_action(
	'plugins_loaded',
	function () {
		foreach ( array( 'checkmate-checkin', 'checkmate-payments' ) as $product ) {
			$client = function_exists( 'cielo_license' ) ? cielo_license( $product ) : null;
			if ( ! $client ) {
				continue;
			}
			$args  = new ReflectionProperty( get_class( $client ), 'args' );
			if ( PHP_VERSION_ID < 80100 ) {
				$args->setAccessible( true );
			}
			$value = $args->getValue( $client );
			$value['public_keys'][ CHKM_TEST_KID ] = base64_encode( sodium_crypto_sign_publickey( chkm_test_license_keypair() ) );
			$args->setValue( $client, $value );
		}
	},
	2
);

/** The switches. */
function chkm_test_license_mode() {
	return wp_parse_args( (array) get_option( 'chkm_test_license', array() ), array( 'unlicensed' => 'can' ) );
}

/** A canned HTTP answer. */
function chkm_test_http( $code, $body ) {
	return array(
		'headers'  => array(),
		'body'     => is_string( $body ) ? $body : wp_json_encode( $body ),
		'response' => array(
			'code'    => $code,
			'message' => 'OK',
		),
		'cookies'  => array(),
		'filename' => null,
	);
}

/** Signs an answer like the real server. */
function chkm_test_sign( $action, $site, $product, array $data, $bad = false ) {
	$ts    = time();
	$lines = array( 'cls-sig-v1', $action, $site, $product );
	foreach ( array( 'status', 'expires', 'updates_end', 'new_version', 'package', 'package_sha256', 'includes' ) as $field ) {
		$lines[] = isset( $data[ $field ] ) ? (string) $data[ $field ] : '';
	}
	$lines[]           = (string) $ts;
	$secret            = $bad ? sodium_crypto_sign_secretkey( sodium_crypto_sign_keypair() ) : sodium_crypto_sign_secretkey( chkm_test_license_keypair() );
	$data['signature'] = array(
		'kid'  => CHKM_TEST_KID,
		'site' => $site,
		'ts'   => $ts,
		'sig'  => base64_encode( sodium_crypto_sign_detached( implode( "\n", $lines ), $secret ) ),
	);
	return $data;
}

/** The pretend server's answer to one call. */
function chkm_test_license_answer( $action, array $in ) {
	$mode     = chkm_test_license_mode();
	$licenses = array(
		'CHKM-GOOD-1' => array( 'expires' => 'lifetime', 'plan' => 'free', 'includes' => 'updates' ),
		'CHKM-GOOD-2' => array( 'expires' => 'lifetime', 'plan' => 'free', 'includes' => 'updates' ),
		'CHKM-NOUPD'  => array( 'expires' => 'lifetime', 'plan' => 'basic', 'includes' => 'templates' ),
		'CHKM-OLD'    => array( 'expires' => '2020-01-01', 'plan' => 'yearly', 'includes' => 'updates' ),
		'PAY-GOOD'    => array( 'expires' => 'lifetime', 'plan' => 'paid', 'includes' => 'updates' ),
	);
	$sites    = (array) get_option( 'chkm_test_license_sites', array() );
	$key      = (string) $in['license_key'];
	if ( isset( $licenses[ $key ] ) ) {
		$key_for = 0 === strpos( $key, 'PAY-' ) ? 'checkmate-payments' : 'checkmate-checkin';
	}
	$site     = (string) $in['domain'];
	$out      = array( 'status' => 'invalid' );
	// Like the server's default: betas only for sites running a beta.
	$product  = (string) $in['plugin'];
	$pointer  = 'github:qrussell/' . $product . ( empty( $mode['no_betas'] ) && preg_match( '/beta|rc/i', (string) $in['version'] ) ? '#betas' : '' );
	// Like the real products: CheckMate updates sites without a license (unless a
	// test says otherwise); Payments only shows them that a new version exists.
	$unlicensed = 'checkmate-payments' === $product ? 'see' : $mode['unlicensed'];
	if ( ! in_array( $product, array( 'checkmate-checkin', 'checkmate-payments' ), true ) ) {
		$out = array( 'status' => 'wrong_plugin' );
	} elseif ( '' === $key && 'update' === $action ) {
		$out = array( 'status' => 'no_license', 'new_version' => '', 'package' => '' );
		if ( 'nothing' !== $unlicensed ) {
			$out['new_version'] = '9.9.9';
		}
		if ( 'can' === $unlicensed ) {
			$out['package'] = $pointer;
		}
	} elseif ( isset( $licenses[ $key ] ) ) {
		$l = $licenses[ $key ];
		if ( $key_for !== $product ) {
			$out = array( 'status' => 'wrong_plugin' );
		} elseif ( 'pat@example.com' !== $in['email'] ) {
			$out = array( 'status' => 'email_mismatch' );
		} elseif ( 'lifetime' !== $l['expires'] ) {
			$out = array( 'status' => 'expired', 'expires' => $l['expires'] );
		} elseif ( 'deactivate' === $action ) {
			unset( $sites[ $key ] );
			$out = array( 'status' => 'deactivated' );
		} elseif ( isset( $sites[ $key ] ) && $sites[ $key ] !== $site ) {
			$out = 'activate' === $action ? array( 'status' => 'domain_limit', 'domain' => $sites[ $key ] ) : array( 'status' => 'site_inactive' );
		} else {
			$sites[ $key ] = $site;
			$out           = array(
				'status'   => 'valid',
				'expires'  => $l['expires'],
				'plan'     => $l['plan'],
				'includes' => $l['includes'],
			);
			if ( 'update' === $action ) {
				$out['new_version'] = '9.9.9';
				$out['package']     = false !== strpos( $l['includes'], 'updates' ) ? $pointer : '';
			}
		}
	}
	update_option( 'chkm_test_license_sites', $sites, false );
	if ( ! empty( $mode['notice'] ) ) {
		$out['notice'] = 'Support for this version ends soon.';
	}
	$out = chkm_test_sign( $action, $site, (string) $in['plugin'], $out, ! empty( $mode['bad_sig'] ) );
	return wp_json_encode( $out );
}

/** What pretend GitHub lists: a final release and a newer beta. */
function chkm_test_github_releases( $repo ) {
	$mode = chkm_test_license_mode();
	$sha  = hash( 'sha256', 'pretend-zip' );
	$rel  = function ( $tag, $pre ) use ( $mode, $sha, $repo ) {
		return array(
			'tag_name'   => $tag,
			'draft'      => false,
			'prerelease' => $pre,
			'assets'     => array(
				array(
					'browser_download_url' => 'https://github.com/qrussell/' . $repo . '/releases/download/' . $tag . '/' . $repo . '.zip',
					'digest'               => 'sha256:' . ( empty( $mode['wrong_sha'] ) ? $sha : str_repeat( '0', 64 ) ),
				),
			),
		);
	};
	return array( $rel( 'v9.9.10-beta.1', true ), $rel( 'v9.9.9', false ), array_merge( $rel( 'v9.9.11', false ), array( 'draft' => true ) ) );
}

add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		$log = ( getenv( 'E2E_DIR' ) ?: '/tmp/chkm-e2e' ) . '/license.log';
		if ( preg_match( '#^https://(license|license-fallback)\.test/wp-json/cielo-licenses/v1/(\w+)#', $url, $m ) ) {
			$mode = chkm_test_license_mode();
			$in   = json_decode( (string) $args['body'], true );
			file_put_contents( $log, wp_json_encode( array( 'host' => $m[1], 'action' => $m[2], 'body' => $in ) ) . "\n", FILE_APPEND );
			if ( ! empty( $mode['down_all'] ) || ( ! empty( $mode['down'] ) && 'license' === $m[1] ) ) {
				return chkm_test_http( 500, 'down' );
			}
			if ( ! empty( $mode['maintenance'] ) && file_exists( ABSPATH . '.maintenance' ) ) {
				return chkm_test_http( 503, 'maintenance' );
			}
			$body = chkm_test_license_answer( $m[2], is_array( $in ) ? $in : array() );
			if ( ! empty( $mode['tamper'] ) ) {
				$body = str_replace( '"status":"expired"', '"status":"valid"', $body );
			}
			return chkm_test_http( 200, $body );
		}
		if ( preg_match( '#^https://api\.github\.com/repos/qrussell/(checkmate-checkin|checkmate-payments)/releases#', $url, $m ) ) {
			file_put_contents( $log, wp_json_encode( array( 'host' => 'github', 'action' => 'releases', 'headers' => $args['headers'] ) ) . "\n", FILE_APPEND );
			return empty( chkm_test_license_mode()['github_down'] ) ? chkm_test_http( 200, chkm_test_github_releases( $m[1] ) ) : chkm_test_http( 500, 'down' );
		}
		if ( preg_match( '#^https://github\.com/qrussell/(checkmate-checkin|checkmate-payments)/releases/download/#', $url ) && ! empty( $args['filename'] ) ) {
			file_put_contents( $args['filename'], 'pretend-zip' );
			$r             = chkm_test_http( 200, '' );
			$r['filename'] = $args['filename'];
			return $r;
		}
		if ( preg_match( '#^https://([a-z0-9.-]+\.)?cielocloud\.org/#', $url ) ) {
			return new WP_Error( 'e2e', 'The e2e site never calls cielocloud.org.' );
		}
		return $pre;
	},
	10,
	3
);
