<?php
/**
 * Who a visitor is for rate limits, and the visitor's real address behind a
 * proxy or Cloudflare.
 *
 * Limits are kept per "identity" so that one church Wi-Fi, where every phone
 * shares one public address, does not lock everyone out when a few people
 * mistype a code:
 *
 * - A check-in station counts on its own.
 * - A signed-in person with a confirmed account counts on their own.
 * - A phone that has used a family's code, or signed in, before carries a
 *   signed "known device" cookie and counts on its own.
 * - Everyone else counts together by network address, as before.
 *
 * Wrong codes and wrong passwords from a known device or account still add to
 * its network's count, but only unknown visitors are stopped by the network
 * count. So a stranger guessing codes gets no more tries than before, while
 * families and staff who have been here before keep working.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Cookie that marks a device that has signed in or used a family code here. */
define( 'CHKM_DEVICE_COOKIE', 'chkm_device' );

/** How long a known-device cookie lasts. */
define( 'CHKM_DEVICE_TTL', 180 * DAY_IN_SECONDS );

/**
 * Cloudflare's published address ranges (cloudflare.com/ips). Change with the
 * chkm_cloudflare_ranges filter if Cloudflare adds ranges before a plugin update.
 *
 * @return string[]
 */
function chkm_cloudflare_ranges() {
	$ranges = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);
	return (array) apply_filters( 'chkm_cloudflare_ranges', $ranges );
}

/**
 * Whether an address is inside a range (a single address or CIDR, IPv4 or IPv6).
 *
 * @param string $ip    Address.
 * @param string $range Address or CIDR.
 * @return bool
 */
function chkm_ip_in_range( $ip, $range ) {
	$ip    = trim( (string) $ip );
	$range = trim( (string) $range );
	$bits  = null;
	if ( false !== strpos( $range, '/' ) ) {
		list( $range, $bits ) = explode( '/', $range, 2 );
		if ( ! ctype_digit( $bits ) ) {
			return false;
		}
		$bits = (int) $bits;
	}
	$a = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- bad input just fails.
	$b = @inet_pton( $range ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- bad input just fails.
	if ( false === $a || false === $b || strlen( $a ) !== strlen( $b ) ) {
		return false;
	}
	$max  = strlen( $a ) * 8;
	$bits = null === $bits ? $max : $bits;
	if ( $bits < 0 || $bits > $max ) {
		return false;
	}
	$whole = intdiv( $bits, 8 );
	if ( substr( $a, 0, $whole ) !== substr( $b, 0, $whole ) ) {
		return false;
	}
	$rest = $bits % 8;
	if ( 0 === $rest ) {
		return true;
	}
	$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
	return ( ord( $a[ $whole ] ) & $mask ) === ( ord( $b[ $whole ] ) & $mask );
}

/**
 * Whether an address is in any of the ranges.
 *
 * @param string   $ip     Address.
 * @param string[] $ranges Addresses or CIDRs.
 * @return bool
 */
function chkm_ip_in_ranges( $ip, array $ranges ) {
	foreach ( $ranges as $range ) {
		if ( chkm_ip_in_range( $ip, $range ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The valid addresses and ranges in a list typed by an admin (one per line,
 * or separated by commas or spaces).
 *
 * @param string $text Typed list.
 * @return string[]
 */
function chkm_parse_proxy_list( $text ) {
	$out = array();
	foreach ( preg_split( '/[\s,]+/', (string) $text, -1, PREG_SPLIT_NO_EMPTY ) as $item ) {
		$addr = explode( '/', $item, 2 )[0];
		if ( false === filter_var( $addr, FILTER_VALIDATE_IP ) ) {
			continue;
		}
		if ( false !== strpos( $item, '/' ) ) {
			$bits = explode( '/', $item, 2 )[1];
			$max  = false !== strpos( $addr, ':' ) ? 128 : 32;
			if ( ! ctype_digit( $bits ) || (int) $bits > $max ) {
				continue;
			}
		}
		$out[] = $item;
	}
	return array_values( array_unique( $out ) );
}

/**
 * The visitor's real address, given what the web server saw.
 *
 * The address a proxy reports is believed only when the request came from a
 * proxy the admin trusts (or from Cloudflare, when that is switched on), so a
 * visitor can't dodge limits by sending a made-up header.
 *
 * @param string   $remote     REMOTE_ADDR.
 * @param array    $server     $_SERVER (only the forwarding headers are read).
 * @param bool     $cloudflare Whether the site is behind Cloudflare.
 * @param string[] $trusted    Other trusted proxies (addresses or CIDRs).
 * @return string
 */
function chkm_resolve_client_ip( $remote, array $server, $cloudflare, array $trusted ) {
	$remote = trim( (string) $remote );
	$cf     = $cloudflare ? chkm_cloudflare_ranges() : array();
	$all    = array_merge( $trusted, $cf );
	if ( ! $all || ! chkm_ip_in_ranges( $remote, $all ) ) {
		return $remote;
	}
	if ( $cloudflare && chkm_ip_in_ranges( $remote, $cf ) ) {
		$cip = trim( (string) ( $server['HTTP_CF_CONNECTING_IP'] ?? '' ) );
		if ( false !== filter_var( $cip, FILTER_VALIDATE_IP ) ) {
			return $cip;
		}
	}
	// Walk the forwarded chain from the nearest hop; the first address that is
	// not one of our proxies is the visitor.
	$chain = array_reverse( array_map( 'trim', explode( ',', (string) ( $server['HTTP_X_FORWARDED_FOR'] ?? '' ) ) ) );
	foreach ( $chain as $hop ) {
		if ( false === filter_var( $hop, FILTER_VALIDATE_IP ) ) {
			break;
		}
		if ( ! chkm_ip_in_ranges( $hop, $all ) ) {
			return $hop;
		}
		// From Cloudflare's edge onward, Cloudflare's own header is the answer.
		if ( $cloudflare && chkm_ip_in_ranges( $hop, $cf ) ) {
			$cip = trim( (string) ( $server['HTTP_CF_CONNECTING_IP'] ?? '' ) );
			if ( false !== filter_var( $cip, FILTER_VALIDATE_IP ) ) {
				return $cip;
			}
		}
	}
	return $remote;
}

/**
 * The proxy settings: mode none, cloudflare or custom, and trusted addresses.
 *
 * @return array{proxy: string, proxy_ips: string}
 */
function chkm_proxy_settings() {
	$s = function_exists( 'chkm_get_settings' ) ? chkm_get_settings() : array();
	return array(
		'proxy'     => in_array( $s['proxy'] ?? 'none', array( 'none', 'cloudflare', 'custom' ), true ) ? $s['proxy'] : 'none',
		'proxy_ips' => (string) ( $s['proxy_ips'] ?? '' ),
	);
}

/** The visitor's IP address, for rate limits and slip records. */
function chkm_client_ip() {
	$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$proxy  = chkm_proxy_settings();
	if ( 'none' === $proxy['proxy'] ) {
		return $remote;
	}
	$server = array();
	foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR' ) as $header ) {
		if ( isset( $_SERVER[ $header ] ) ) {
			$server[ $header ] = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
		}
	}
	$trusted = 'custom' === $proxy['proxy'] || 'cloudflare' === $proxy['proxy'] ? chkm_parse_proxy_list( $proxy['proxy_ips'] ) : array();
	return chkm_resolve_client_ip( $remote, $server, 'cloudflare' === $proxy['proxy'], $trusted );
}

/**
 * A hint for the settings page: the request looks like it came through
 * Cloudflare or another proxy, but the setting is off.
 *
 * @return string cloudflare, proxy or ''.
 */
function chkm_proxy_detected() {
	if ( 'none' !== chkm_proxy_settings()['proxy'] ) {
		return '';
	}
	$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	if ( isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && chkm_ip_in_ranges( $remote, chkm_cloudflare_ranges() ) ) {
		return 'cloudflare';
	}
	return isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? 'proxy' : '';
}

// ---------------------------------------------------------------------------
// Known devices
// ---------------------------------------------------------------------------

/**
 * A signed known-device token.
 *
 * @param string $kind    u (account) or h (household).
 * @param int    $id      User or household id.
 * @param int    $expires Unix time.
 * @param string $secret  Signing secret.
 * @return string
 */
function chkm_device_token( $kind, $id, $expires, $secret ) {
	$body = $kind . '.' . absint( $id ) . '.' . absint( $expires );
	return $body . '.' . hash_hmac( 'sha256', $body, $secret );
}

/**
 * Read a known-device token.
 *
 * @param string $token  Cookie value.
 * @param string $secret Signing secret.
 * @param int    $now    Unix time.
 * @return string|null "u5" or "h12", or null when not valid.
 */
function chkm_device_token_read( $token, $secret, $now ) {
	if ( ! preg_match( '/^([uh])\.(\d{1,20})\.(\d{1,12})\.([0-9a-f]{64})$/D', (string) $token, $m ) ) {
		return null;
	}
	$body = $m[1] . '.' . $m[2] . '.' . $m[3];
	if ( ! hash_equals( hash_hmac( 'sha256', $body, $secret ), $m[4] ) || (int) $m[3] < (int) $now || '0' === $m[2] ) {
		return null;
	}
	return $m[1] . $m[2];
}

/** Secret for known-device tokens. */
function chkm_device_secret() {
	return wp_salt( 'auth' ) . 'chkm_device';
}

/**
 * Mark this device as known: it signed in, or used a family's code.
 *
 * @param string $kind u or h.
 * @param int    $id   User or household id.
 */
function chkm_remember_device( $kind, $id ) {
	if ( headers_sent() || ! $id ) {
		return;
	}
	$expires = time() + CHKM_DEVICE_TTL;
	$token   = chkm_device_token( $kind, $id, $expires, chkm_device_secret() );
	setcookie(
		CHKM_DEVICE_COOKIE,
		$token,
		array(
			'expires'  => $expires,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);
	$_COOKIE[ CHKM_DEVICE_COOKIE ] = $token;
}

add_action( 'wp_login', 'chkm_remember_device_on_login', 10, 2 );
/**
 * A device that signs in becomes a known device.
 *
 * @param string  $login Username.
 * @param WP_User $user  User.
 */
function chkm_remember_device_on_login( $login, $user = null ) {
	if ( $user instanceof WP_User ) {
		chkm_remember_device( 'u', (int) $user->ID );
	}
}

/**
 * Who is asking, for rate limits.
 *
 * @return array{key: string, kind: string, shared: bool} kind is station,
 *         user, device or network; shared is true only for network.
 */
function chkm_rate_identity() {
	if ( function_exists( 'chkm_current_station' ) && ! is_user_logged_in() ) {
		$station = chkm_current_station();
		if ( $station ) {
			return array(
				'key'    => 'st' . (int) $station->id,
				'kind'   => 'station',
				'shared' => false,
			);
		}
	}
	$user_id = get_current_user_id();
	if ( $user_id && ! get_user_meta( $user_id, 'chkm_unverified', true ) ) {
		return array(
			'key'    => 'u' . $user_id,
			'kind'   => 'user',
			'shared' => false,
		);
	}
	$cookie = isset( $_COOKIE[ CHKM_DEVICE_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ CHKM_DEVICE_COOKIE ] ) ) : '';
	$device = '' !== $cookie ? chkm_device_token_read( $cookie, chkm_device_secret(), time() ) : null;
	if ( $device ) {
		return array(
			'key'    => 'd' . $device,
			'kind'   => 'device',
			'shared' => false,
		);
	}
	return array(
		'key'    => 'ip' . chkm_client_ip(),
		'kind'   => 'network',
		'shared' => true,
	);
}

/**
 * Transient key for one bucket of one identity.
 *
 * @param string $bucket What is counted.
 * @param string $who    Identity key, or ip... for the network.
 * @return string
 */
function chkm_rate_key( $bucket, $who ) {
	return 'chkm_rl_' . md5( $bucket . '|' . $who . '|' . wp_salt( 'nonce' ) );
}

/**
 * How many the limit allows for this kind of identity. Stations serve many
 * families, so they get three times as many.
 *
 * @param int    $limit Base limit.
 * @param string $kind  Identity kind.
 * @return int
 */
function chkm_rate_limit_for( $limit, $kind ) {
	return 'station' === $kind ? 3 * (int) $limit : (int) $limit;
}

/**
 * Count one attempt (a sign-up, a guest check-in) from whoever is asking.
 * Returns true, without counting, when they are already over the limit.
 *
 * @param string $bucket What is counted.
 * @param int    $limit  Attempts allowed in the window.
 * @param int    $window Seconds.
 * @return bool True when over the limit.
 */
function chkm_rate_attempt( $bucket, $limit, $window ) {
	$who  = chkm_rate_identity();
	$key  = chkm_rate_key( $bucket, $who['key'] );
	$hits = (int) get_transient( $key );
	if ( $hits >= chkm_rate_limit_for( $limit, $who['kind'] ) ) {
		return true;
	}
	set_transient( $key, $hits + 1, $window );
	return false;
}

/**
 * Whether whoever is asking has had too many failures (wrong codes, wrong
 * passwords). Known identities are stopped only by their own count; unknown
 * visitors by their network's.
 *
 * @param string $bucket       What is counted.
 * @param int    $own_limit    Failures allowed for a station, account or known device.
 * @param int    $shared_limit Failures allowed for a network address.
 * @return bool
 */
function chkm_rate_failures_exceeded( $bucket, $own_limit, $shared_limit ) {
	$who = chkm_rate_identity();
	if ( $who['shared'] ) {
		return (int) get_transient( chkm_rate_key( $bucket, $who['key'] ) ) >= $shared_limit;
	}
	return (int) get_transient( chkm_rate_key( $bucket, $who['key'] ) ) >= ( 'station' === $who['kind'] ? $shared_limit : $own_limit );
}

/**
 * Count one failure: on the identity, and on its network so known devices
 * can't be used to add to a stranger's tries.
 *
 * @param string $bucket What is counted.
 * @param int    $window Seconds.
 */
function chkm_rate_count_failure( $bucket, $window ) {
	$who  = chkm_rate_identity();
	$keys = array( chkm_rate_key( $bucket, $who['key'] ) );
	if ( ! $who['shared'] ) {
		$keys[] = chkm_rate_key( $bucket, 'ip' . chkm_client_ip() );
	}
	foreach ( $keys as $key ) {
		set_transient( $key, (int) get_transient( $key ) + 1, $window );
	}
}
