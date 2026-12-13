<?php
/**
 * Web Push: notifications on the phones where people installed the app.
 *
 * Self-hosted: the site makes its own VAPID key pair the first time it needs
 * one, so no account with a push service is needed. Each phone or browser
 * that turns notifications on gives the app a subscription (an address at
 * its browser's push service plus two keys); it is kept in the person's user
 * meta, so it belongs to them and goes away with their account. Messages are
 * encrypted for that one device (RFC 8291, aes128gcm) and signed with the
 * site's key (RFC 8292), so the push service can neither read them nor send
 * its own.
 *
 * A subscription the push service says is gone (404 or 410) is removed. One
 * that fails five times in a row is removed too. Signing out on a device
 * removes that device's subscription (cookie chkm_push_dev), so a shared
 * phone stops getting the last person's notifications.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding the site's VAPID keys: public (base64url, 65 bytes) and private (PEM). */
define( 'CHKM_PUSH_KEYS_OPTION', 'chkm_push_vapid' );

/** User meta holding a person's devices: hash => endpoint, p256dh, auth, label, created, last_ok, fails. */
define( 'CHKM_PUSH_META', 'chkm_push_subs' );

/** User meta, one row per device hash, so a device can be found whoever it belongs to. */
define( 'CHKM_PUSH_INDEX_META', 'chkm_push_endpoint' );

/** Cookie naming this browser's own subscription, removed on sign-out. */
define( 'CHKM_PUSH_COOKIE', 'chkm_push_dev' );

/** Most devices one person keeps; the oldest goes when another is added. */
define( 'CHKM_PUSH_MAX_DEVICES', 10 );

/** Seconds one message's app notifications may take over all devices. */
define( 'CHKM_PUSH_BUDGET', 8 );

/** Failed sends in a row before a device is dropped. */
define( 'CHKM_PUSH_MAX_FAILS', 5 );

// ---------------------------------------------------------------------------
// Encoding helpers
// ---------------------------------------------------------------------------

/**
 * Base64url without padding.
 *
 * @param string $bytes Raw bytes.
 * @return string
 */
function chkm_b64url_encode( $bytes ) {
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Web Push keys and JWTs are base64url.
	return rtrim( strtr( base64_encode( (string) $bytes ), '+/', '-_' ), '=' );
}

/**
 * Decode base64url (or plain base64), with or without padding.
 *
 * @param string $text Encoded text.
 * @return string Raw bytes; '' when it is not valid.
 */
function chkm_b64url_decode( $text ) {
	$text = strtr( trim( (string) $text ), '-_', '+/' );
	if ( '' === $text || ! preg_match( '#^[A-Za-z0-9+/]+=*$#', $text ) ) {
		return '';
	}
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Web Push keys are base64url.
	$raw = base64_decode( str_pad( rtrim( $text, '=' ), (int) ( ceil( strlen( rtrim( $text, '=' ) ) / 4 ) * 4 ), '=' ), true );
	return false === $raw ? '' : $raw;
}

/**
 * A raw uncompressed P-256 public point (0x04 || X || Y) as a PEM public key,
 * so OpenSSL can use it.
 *
 * @param string $point 65 bytes.
 * @return string PEM, or '' when the point is not 65 bytes starting with 0x04.
 */
function chkm_push_point_to_pem( $point ) {
	if ( 65 !== strlen( $point ) || "\x04" !== $point[0] ) {
		return '';
	}
	// SubjectPublicKeyInfo header for id-ecPublicKey on prime256v1.
	$der = hex2bin( '3059301306072a8648ce3d020106082a8648ce3d030107034200' ) . $point;
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PEM.
	return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
}

/**
 * The raw public point of an OpenSSL EC key.
 *
 * @param resource|OpenSSLAsymmetricKey $key Key.
 * @return string 65 bytes, or '' on failure.
 */
function chkm_push_key_point( $key ) {
	$details = openssl_pkey_get_details( $key );
	if ( empty( $details['ec']['x'] ) || empty( $details['ec']['y'] ) ) {
		return '';
	}
	return "\x04" . str_pad( $details['ec']['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $details['ec']['y'], 32, "\0", STR_PAD_LEFT );
}

/**
 * A new P-256 key pair.
 *
 * @return resource|OpenSSLAsymmetricKey|false
 */
function chkm_push_new_key() {
	return openssl_pkey_new(
		array(
			'private_key_type' => OPENSSL_KEYTYPE_EC,
			'curve_name'       => 'prime256v1',
		)
	);
}

/**
 * An ECDSA signature from OpenSSL (DER) as the raw 64-byte r || s that JWT ES256 uses.
 *
 * @param string $der DER signature.
 * @return string 64 bytes, or '' when it cannot be read.
 */
function chkm_push_der_to_raw_signature( $der ) {
	$pos = 0;
	if ( strlen( $der ) < 8 || "\x30" !== $der[ $pos++ ] ) {
		return '';
	}
	$len = ord( $der[ $pos++ ] );
	if ( $len & 0x80 ) {
		$pos += $len & 0x7f;
	}
	$out = '';
	for ( $i = 0; $i < 2; $i++ ) {
		if ( ! isset( $der[ $pos + 1 ] ) || "\x02" !== $der[ $pos++ ] ) {
			return '';
		}
		$n    = ord( $der[ $pos++ ] );
		$int  = substr( $der, $pos, $n );
		$pos += $n;
		$int  = ltrim( $int, "\0" );
		if ( strlen( $int ) > 32 ) {
			return '';
		}
		$out .= str_pad( $int, 32, "\0", STR_PAD_LEFT );
	}
	return $out;
}

// ---------------------------------------------------------------------------
// The site's keys
// ---------------------------------------------------------------------------

/** Whether this server can send Web Push (PHP's OpenSSL with EC keys and AES-GCM). */
function chkm_push_supported() {
	static $ok = null;
	if ( null === $ok ) {
		$ok = function_exists( 'openssl_pkey_new' ) && function_exists( 'openssl_pkey_derive' ) && function_exists( 'hash_hkdf' )
			&& in_array( 'aes-128-gcm', array_map( 'strtolower', openssl_get_cipher_methods() ), true );
	}
	return $ok;
}

/**
 * The site's VAPID keys, made the first time they are needed.
 *
 * @return array{public: string, private: string}|null Null when they cannot be made.
 */
function chkm_push_keys() {
	$keys = get_option( CHKM_PUSH_KEYS_OPTION );
	if ( is_array( $keys ) && ! empty( $keys['public'] ) && ! empty( $keys['private'] ) ) {
		return $keys;
	}
	if ( ! chkm_push_supported() ) {
		return null;
	}
	$key = chkm_push_new_key();
	$pem = '';
	if ( ! $key || ! openssl_pkey_export( $key, $pem ) ) {
		return null;
	}
	$point = chkm_push_key_point( $key );
	if ( '' === $point ) {
		return null;
	}
	$keys = array(
		'public'  => chkm_b64url_encode( $point ),
		'private' => $pem,
	);
	update_option( CHKM_PUSH_KEYS_OPTION, $keys, false );
	return $keys;
}

/** Whether notifications can be sent: the server supports it and the keys exist. */
function chkm_push_ready() {
	/**
	 * Filters whether CheckMate sends app notifications.
	 *
	 * @param bool $ready True when the server can sign and encrypt them.
	 */
	return (bool) apply_filters( 'chkm_push_ready', chkm_push_supported() && null !== chkm_push_keys() );
}

/** The public key the app subscribes with (base64url), or ''. */
function chkm_push_public_key() {
	$keys = chkm_push_ready() ? chkm_push_keys() : null;
	return $keys ? $keys['public'] : '';
}

/**
 * Who the push services can contact about this site's notifications: the
 * site admin's email as a plain mailto: address, else the site's https
 * address without a trailing slash.
 *
 * Apple's push service (iPhone and iPad) refuses a token whose "sub" it does
 * not like with 403 BadJwtToken, and it has been seen refusing site
 * addresses that Chrome's and Firefox's services accept; a plain
 * mailto:name@example.org (no space, no angle brackets) is what it is known
 * to take.
 *
 * @return string
 */
function chkm_push_subject() {
	$email = trim( (string) get_option( 'admin_email' ) );
	if ( '' !== $email && is_email( $email ) ) {
		$sub = 'mailto:' . $email;
	} else {
		$home = rtrim( home_url( '/' ), '/' );
		$sub  = 0 === strpos( $home, 'https://' ) ? $home : 'mailto:' . $email;
	}
	/**
	 * Filters the VAPID "sub" claim sent to push services.
	 *
	 * @param string $sub https: or mailto: address.
	 */
	return (string) apply_filters( 'chkm_push_subject', $sub );
}

/**
 * The VAPID Authorization header for one push service.
 *
 * @param string   $endpoint Subscription endpoint.
 * @param int|null $now      Unix time; now when null.
 * @return string '' when it cannot be signed.
 */
function chkm_push_vapid_header( $endpoint, $now = null ) {
	$keys  = chkm_push_keys();
	$parts = wp_parse_url( $endpoint );
	if ( ! $keys || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return '';
	}
	$audience = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	$header   = chkm_b64url_encode(
		wp_json_encode(
			array(
				'typ' => 'JWT',
				'alg' => 'ES256',
			)
		)
	);
	$claims   = chkm_b64url_encode(
		wp_json_encode(
			array(
				'aud' => $audience,
				'exp' => ( null === $now ? time() : (int) $now ) + 12 * HOUR_IN_SECONDS,
				'sub' => chkm_push_subject(),
			),
			JSON_UNESCAPED_SLASHES
		)
	);
	$der      = '';
	$key      = openssl_pkey_get_private( $keys['private'] );
	if ( ! $key || ! openssl_sign( $header . '.' . $claims, $der, $key, OPENSSL_ALGO_SHA256 ) ) {
		return '';
	}
	$sig = chkm_push_der_to_raw_signature( $der );
	if ( '' === $sig ) {
		return '';
	}
	return 'vapid t=' . $header . '.' . $claims . '.' . chkm_b64url_encode( $sig ) . ', k=' . $keys['public'];
}

// ---------------------------------------------------------------------------
// Encryption (RFC 8291)
// ---------------------------------------------------------------------------

/**
 * Encrypt a message for one device.
 *
 * @param string $payload  The message (JSON), at most about 3 KB.
 * @param string $p256dh   The device's public key (base64url, 65 bytes).
 * @param string $auth     The device's auth secret (base64url, 16 bytes).
 * @param string $salt     16 random bytes; random when ''. (For tests.)
 * @param mixed  $as_key   The sender's one-time key; new when null. (For tests.)
 * @return string Request body (aes128gcm), or '' on failure.
 */
function chkm_push_encrypt( $payload, $p256dh, $auth, $salt = '', $as_key = null ) {
	$ua_public = chkm_b64url_decode( $p256dh );
	$secret    = chkm_b64url_decode( $auth );
	$ua_pem    = chkm_push_point_to_pem( $ua_public );
	if ( '' === $ua_pem || 16 !== strlen( $secret ) || strlen( $payload ) > 3800 ) {
		return '';
	}
	$as_key = null === $as_key ? chkm_push_new_key() : $as_key;
	$ua_key = openssl_pkey_get_public( $ua_pem );
	if ( ! $as_key || ! $ua_key ) {
		return '';
	}
	$as_public = chkm_push_key_point( $as_key );
	$shared    = openssl_pkey_derive( $ua_key, $as_key, 32 );
	if ( '' === $as_public || false === $shared || 32 !== strlen( $shared ) ) {
		return '';
	}
	$salt = 16 === strlen( $salt ) ? $salt : random_bytes( 16 );
	$ikm  = hash_hkdf( 'sha256', $shared, 32, "WebPush: info\0" . $ua_public . $as_public, $secret );
	$cek  = hash_hkdf( 'sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt );
	$iv   = hash_hkdf( 'sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt );
	$tag  = '';
	// A single record: the message, then the last-record delimiter 0x02.
	$cipher = openssl_encrypt( $payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
	if ( false === $cipher ) {
		return '';
	}
	return $salt . pack( 'N', 4096 ) . chr( 65 ) . $as_public . $cipher . $tag;
}

// ---------------------------------------------------------------------------
// Devices
// ---------------------------------------------------------------------------

/**
 * Whether an endpoint is at a known browser push service (Chrome, Firefox,
 * Safari, Edge). Others are refused, so the server never posts to an address
 * someone typed in.
 *
 * @param string $endpoint Endpoint URL.
 * @return bool
 */
function chkm_push_endpoint_allowed( $endpoint ) {
	$parts = wp_parse_url( (string) $endpoint );
	if ( empty( $parts['host'] ) || 'https' !== ( $parts['scheme'] ?? '' ) || strlen( (string) $endpoint ) > 1000 ) {
		return false;
	}
	$host = strtolower( $parts['host'] );
	/**
	 * Filters the push service hosts CheckMate sends to. An entry starting
	 * with a dot matches any host ending with it.
	 *
	 * @param string[] $hosts Hosts.
	 */
	$hosts = (array) apply_filters( 'chkm_push_hosts', array( 'fcm.googleapis.com', 'android.googleapis.com', 'updates.push.services.mozilla.com', '.push.apple.com', '.notify.windows.com' ) );
	foreach ( $hosts as $allowed ) {
		$allowed = strtolower( (string) $allowed );
		if ( '' === $allowed ) {
			continue;
		}
		if ( '.' === $allowed[0] ? substr( $host, -strlen( $allowed ) ) === $allowed : $host === $allowed ) {
			return true;
		}
	}
	return false;
}

/**
 * A device's id: a hash of its endpoint.
 *
 * @param string $endpoint Endpoint URL.
 * @return string 32 hex characters.
 */
function chkm_push_hash( $endpoint ) {
	return substr( hash( 'sha256', (string) $endpoint ), 0, 32 );
}

/**
 * A person's devices.
 *
 * @param int $user_id User id.
 * @return array<string, array> By device hash.
 */
function chkm_push_devices( $user_id ) {
	$subs = $user_id ? get_user_meta( (int) $user_id, CHKM_PUSH_META, true ) : array();
	return is_array( $subs ) ? $subs : array();
}

/**
 * Save a person's devices.
 *
 * @param int   $user_id User id.
 * @param array $subs    By device hash.
 */
function chkm_push_save_devices( $user_id, array $subs ) {
	if ( $subs ) {
		update_user_meta( (int) $user_id, CHKM_PUSH_META, $subs );
	} else {
		delete_user_meta( (int) $user_id, CHKM_PUSH_META );
	}
}

/**
 * A short name for a device, from its browser's user agent.
 *
 * @param string $agent User agent.
 * @return string e.g. "iPhone", "Android phone", "Chrome on Windows".
 */
function chkm_push_device_label( $agent ) {
	$agent = (string) $agent;
	if ( preg_match( '/iPhone/', $agent ) ) {
		return __( 'iPhone', 'checkmate-checkin' );
	}
	if ( preg_match( '/iPad/', $agent ) ) {
		return __( 'iPad', 'checkmate-checkin' );
	}
	if ( preg_match( '/Android/', $agent ) ) {
		return preg_match( '/Mobile/', $agent ) ? __( 'Android phone', 'checkmate-checkin' ) : __( 'Android tablet', 'checkmate-checkin' );
	}
	$browser = preg_match( '/Edg\//', $agent ) ? 'Edge' : ( preg_match( '/Firefox\//', $agent ) ? 'Firefox' : ( preg_match( '/Chrome\//', $agent ) ? 'Chrome' : ( preg_match( '/Safari\//', $agent ) ? 'Safari' : '' ) ) );
	$system  = preg_match( '/Windows/', $agent ) ? 'Windows' : ( preg_match( '/Mac OS X|Macintosh/', $agent ) ? 'Mac' : ( preg_match( '/CrOS/', $agent ) ? 'ChromeOS' : ( preg_match( '/Linux/', $agent ) ? 'Linux' : '' ) ) );
	if ( '' !== $browser && '' !== $system ) {
		/* translators: 1: browser, 2: operating system */
		return sprintf( __( '%1$s on %2$s', 'checkmate-checkin' ), $browser, $system );
	}
	return '' !== $browser ? $browser : __( 'This browser', 'checkmate-checkin' );
}

/**
 * Remove a device from whoever has it.
 *
 * @param string   $hash    Device hash.
 * @param int|null $user_id Only from this person; anyone when null.
 * @return int How many people it was removed from.
 */
function chkm_push_forget( $hash, $user_id = null ) {
	$hash  = preg_replace( '/[^a-f0-9]/', '', (string) $hash );
	$users = null === $user_id ? get_users(
		array(
			'meta_key'   => CHKM_PUSH_INDEX_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- rare: subscribe and sign-out.
			'meta_value' => $hash, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'fields'     => 'ID',
		)
	) : array( (int) $user_id );
	$n     = 0;
	foreach ( $users as $uid ) {
		$subs = chkm_push_devices( (int) $uid );
		if ( isset( $subs[ $hash ] ) ) {
			unset( $subs[ $hash ] );
			chkm_push_save_devices( (int) $uid, $subs );
			++$n;
		}
		delete_user_meta( (int) $uid, CHKM_PUSH_INDEX_META, $hash );
	}
	return $n;
}

/**
 * Keep a device for a person. A device belongs to one person: if someone else
 * had it (a shared phone), it moves.
 *
 * @param int    $user_id  User id.
 * @param string $endpoint Endpoint URL.
 * @param string $p256dh   Device public key (base64url).
 * @param string $auth     Device auth secret (base64url).
 * @param string $label    Device name.
 * @return string|WP_Error Device hash.
 */
function chkm_push_subscribe( $user_id, $endpoint, $p256dh, $auth, $label = '' ) {
	$endpoint = trim( (string) $endpoint );
	if ( ! $user_id || ! chkm_push_endpoint_allowed( $endpoint ) ) {
		return new WP_Error( 'chkm_push_endpoint', __( 'This browser’s notification service is not supported.', 'checkmate-checkin' ) );
	}
	$point = chkm_b64url_decode( $p256dh );
	if ( 65 !== strlen( $point ) || "\x04" !== $point[0] || 16 !== strlen( chkm_b64url_decode( $auth ) ) ) {
		return new WP_Error( 'chkm_push_keys', __( 'The browser sent keys CheckMate could not read.', 'checkmate-checkin' ) );
	}
	$hash = chkm_push_hash( $endpoint );
	chkm_push_forget( $hash );
	$subs          = chkm_push_devices( $user_id );
	$subs[ $hash ] = array(
		'endpoint' => $endpoint,
		'p256dh'   => chkm_b64url_encode( $point ),
		'auth'     => chkm_b64url_encode( chkm_b64url_decode( $auth ) ),
		'label'    => mb_substr( sanitize_text_field( (string) $label ), 0, 60 ),
		'created'  => time(),
		'last_ok'  => 0,
		'fails'    => 0,
	);
	$total         = count( $subs );
	while ( $total > CHKM_PUSH_MAX_DEVICES ) {
		$oldest = array_keys( $subs )[0];
		unset( $subs[ $oldest ] );
		delete_user_meta( (int) $user_id, CHKM_PUSH_INDEX_META, $oldest );
		--$total;
	}
	chkm_push_save_devices( $user_id, $subs );
	add_user_meta( (int) $user_id, CHKM_PUSH_INDEX_META, $hash );
	return $hash;
}

// ---------------------------------------------------------------------------
// Sending
// ---------------------------------------------------------------------------

/**
 * What the push service answered for the last device sent to.
 *
 * @param array|null $set Set it (for chkm_push_send_one()).
 * @return array{code: int, reason: string}
 */
function chkm_push_last_answer( $set = null ) {
	static $last = array(
		'code'   => 0,
		'reason' => '',
	);
	if ( is_array( $set ) ) {
		$last = $set;
	}
	return $last;
}

/**
 * A short reason from a push service's error answer. Apple answers
 * {"reason":"BadJwtToken"}; Google and Mozilla answer text or JSON.
 *
 * @param int    $code HTTP status (0 when the request did not get through).
 * @param string $body Response body, or the request error.
 * @return string
 */
function chkm_push_answer_reason( $code, $body ) {
	$body = trim( (string) $body );
	$json = json_decode( $body, true );
	if ( is_array( $json ) ) {
		foreach ( array( 'reason', 'message', 'error' ) as $key ) {
			if ( ! empty( $json[ $key ] ) && is_string( $json[ $key ] ) ) {
				$body = $json[ $key ];
				break;
			}
		}
	}
	$body = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $body ) ) );
	$text = $code ? 'HTTP ' . (int) $code : '';
	if ( '' !== $body ) {
		$text .= ( '' !== $text ? ': ' : '' ) . mb_substr( $body, 0, 120 );
	}
	return $text;
}

/**
 * The Urgency header for a message. Messages to people are "high" unless
 * asked otherwise: Apple and Google hold "normal" ones back while a phone is
 * saving power, which can mean no sound until the phone is next woken.
 *
 * @param array $opts urgent (bool), urgency (very-low, low, normal, high).
 * @return string
 */
function chkm_push_urgency( array $opts ) {
	if ( ! empty( $opts['urgent'] ) ) {
		return 'high';
	}
	$urgency = isset( $opts['urgency'] ) ? strtolower( (string) $opts['urgency'] ) : 'high';
	return in_array( $urgency, array( 'very-low', 'low', 'normal', 'high' ), true ) ? $urgency : 'high';
}

/**
 * Seconds left for app notifications of the message being sent. One message
 * gets CHKM_PUSH_BUDGET seconds over all its devices, so a family with
 * several dead phones never holds the text and email behind them for long.
 *
 * @param bool $start Start a new budget (chkm_send_message() does).
 * @return float
 */
function chkm_push_time_left( $start = false ) {
	static $deadline = null;
	if ( $start || null === $deadline ) {
		/**
		 * Filters how many seconds one message's app notifications may take, all devices together.
		 *
		 * @param int $seconds Seconds.
		 */
		$deadline = microtime( true ) + (float) apply_filters( 'chkm_push_budget', CHKM_PUSH_BUDGET );
	}
	return max( 0.0, $deadline - microtime( true ) );
}

/**
 * Send one message to one device. chkm_push_last_answer() then holds what
 * the push service said.
 *
 * @param array $sub     Device: endpoint, p256dh, auth.
 * @param array $message title, body, url, tag, icon.
 * @param array $opts    urgent (bool), urgency, ttl (seconds).
 * @return string sent, gone (remove the device), failed or skipped (the
 *                message's time budget was used up; not counted against the device).
 */
function chkm_push_send_one( array $sub, array $message, array $opts = array() ) {
	chkm_push_last_answer(
		array(
			'code'   => 0,
			'reason' => '',
		)
	);
	if ( ! chkm_push_endpoint_allowed( $sub['endpoint'] ?? '' ) ) {
		return 'gone';
	}
	$body = chkm_push_encrypt( (string) wp_json_encode( $message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), $sub['p256dh'] ?? '', $sub['auth'] ?? '' );
	$auth = chkm_push_vapid_header( $sub['endpoint'] );
	if ( '' === $body || '' === $auth ) {
		chkm_push_last_answer(
			array(
				'code'   => 0,
				'reason' => '' === $body ? 'encrypt' : 'sign',
			)
		);
		return 'failed';
	}
	$timeout = chkm_push_time_left();
	if ( $timeout < 1 ) {
		chkm_push_last_answer(
			array(
				'code'   => 0,
				'reason' => 'skipped: time budget used',
			)
		);
		return 'skipped';
	}
	$response = wp_safe_remote_post(
		$sub['endpoint'],
		array(
			'timeout' => min( 5, $timeout ),
			'headers' => array(
				'Authorization'    => $auth,
				'Content-Type'     => 'application/octet-stream',
				'Content-Encoding' => 'aes128gcm',
				'TTL'              => (string) (int) ( $opts['ttl'] ?? DAY_IN_SECONDS ),
				'Urgency'          => chkm_push_urgency( $opts ),
			),
			'body'    => $body,
		)
	);
	$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	if ( $code >= 200 && $code < 300 ) {
		chkm_push_last_answer(
			array(
				'code'   => $code,
				'reason' => '',
			)
		);
		return 'sent';
	}
	chkm_push_last_answer(
		array(
			'code'   => $code,
			'reason' => chkm_push_answer_reason( $code, is_wp_error( $response ) ? $response->get_error_message() : wp_remote_retrieve_body( $response ) ),
		)
	);
	return in_array( $code, array( 404, 410 ), true ) ? 'gone' : 'failed';
}

/**
 * Send a notification to every device of one person.
 *
 * @param int   $user_id User id.
 * @param array $message title, body, url (opened on tap), tag (a newer one
 *                       with the same tag replaces it).
 * @param array $opts    urgent (bool), urgency, ttl (seconds), shared_budget (the
 *                       caller started the time budget for several people).
 * @return int Devices the push service accepted it for.
 */
function chkm_push_to_user( $user_id, array $message, array $opts = array() ) {
	$subs = chkm_push_devices( $user_id );
	if ( ! $subs || ! chkm_push_ready() ) {
		return 0;
	}
	$icon             = get_site_icon_url( 192 );
	$message          = array_merge(
		array(
			'title' => '',
			'body'  => '',
			'url'   => function_exists( 'chkm_app_url' ) ? chkm_app_url() : home_url( '/' ),
			'tag'   => '',
			'icon'  => '' !== $icon ? $icon : CHKM_URL . 'assets/app-icon-192.png',
		),
		array_filter( $message, 'strlen' )
	);
	$message['title'] = mb_substr( wp_strip_all_tags( (string) $message['title'] ), 0, 120 );
	$message['body']  = mb_substr( wp_strip_all_tags( (string) $message['body'] ), 0, 1000 );
	if ( ! empty( $opts['urgent'] ) ) {
		$message['urgent'] = 1;
	}
	if ( empty( $opts['shared_budget'] ) ) {
		chkm_push_time_left( true );
	}
	$sent    = 0;
	$changed = false;
	foreach ( $subs as $hash => $sub ) {
		$result                      = chkm_push_send_one( $sub, $message, $opts );
		$answer                      = chkm_push_last_answer();
		$subs[ $hash ]['last_try']   = time();
		$subs[ $hash ]['last_code']  = $answer['code'];
		$subs[ $hash ]['last_error'] = $answer['reason'];
		if ( 'sent' === $result ) {
			++$sent;
			$subs[ $hash ]['last_ok'] = time();
			$subs[ $hash ]['fails']   = 0;
		} elseif ( 'skipped' === $result ) {
			continue;
		} elseif ( 'gone' === $result || (int) ( $sub['fails'] ?? 0 ) + 1 >= CHKM_PUSH_MAX_FAILS ) {
			unset( $subs[ $hash ] );
			delete_user_meta( (int) $user_id, CHKM_PUSH_INDEX_META, $hash );
		} else {
			$subs[ $hash ]['fails'] = (int) ( $sub['fails'] ?? 0 ) + 1;
		}
		$changed = true;
	}
	if ( $changed ) {
		chkm_push_save_devices( $user_id, $subs );
	}
	return $sent;
}

// ---------------------------------------------------------------------------
// The app's requests
// ---------------------------------------------------------------------------

add_action( 'wp_ajax_chkm_push', 'chkm_handle_push_ajax' );
/**
 * The app turning notifications on or off on this device, asking whether this
 * device is on for the person signed in, or sending a test.
 */
function chkm_handle_push_ajax() {
	if ( ! check_ajax_referer( 'chkm_push', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'This page is out of date. Reload it and try again.', 'checkmate-checkin' ) ), 403 );
	}
	$user_id  = get_current_user_id();
	$op       = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
	$endpoint = esc_url_raw( wp_unslash( $_POST['endpoint'] ?? '' ), array( 'https' ) );
	$hash     = '' !== $endpoint ? chkm_push_hash( $endpoint ) : '';
	$mine     = '' !== $hash && isset( chkm_push_devices( $user_id )[ $hash ] );

	switch ( $op ) {
		case 'subscribe':
			$result = chkm_push_subscribe(
				$user_id,
				$endpoint,
				(string) wp_unslash( $_POST['p256dh'] ?? '' ),
				(string) wp_unslash( $_POST['auth'] ?? '' ),
				chkm_push_device_label( (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) )
			);
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			}
			setcookie( CHKM_PUSH_COOKIE, $result, time() + YEAR_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
			wp_send_json_success( array( 'on' => true ) );
			break;
		case 'unsubscribe':
			if ( '' !== $hash ) {
				chkm_push_forget( $hash, $user_id );
			}
			wp_send_json_success( array( 'on' => false ) );
			break;
		case 'test':
			if ( ! $mine ) {
				wp_send_json_error( array( 'message' => __( 'Turn notifications on first.', 'checkmate-checkin' ) ), 400 );
			}
			chkm_push_time_left( true );
			$sent = 'sent' === chkm_push_send_one(
				chkm_push_devices( $user_id )[ $hash ],
				array(
					'title' => chkm_organization_name(),
					'body'  => __( 'Notifications work on this device.', 'checkmate-checkin' ),
					'url'   => chkm_app_url( array( 's' => 'notifications' ) ),
					'tag'   => 'chkm-test',
				)
			);
			$answer  = chkm_push_last_answer();
			$devices = chkm_push_devices( $user_id );
			if ( isset( $devices[ $hash ] ) ) {
				$devices[ $hash ]['last_try']   = time();
				$devices[ $hash ]['last_code']  = $answer['code'];
				$devices[ $hash ]['last_error'] = $answer['reason'];
				if ( $sent ) {
					$devices[ $hash ]['last_ok'] = time();
					$devices[ $hash ]['fails']   = 0;
				}
				chkm_push_save_devices( $user_id, $devices );
			}
			if ( ! $sent ) {
				$message = __( 'The notification could not be sent. Turn notifications off and on again.', 'checkmate-checkin' );
				if ( '' !== $answer['reason'] ) {
					/* translators: %s: the push service's answer, e.g. "HTTP 403: BadJwtToken" */
					$message .= ' ' . sprintf( __( '(The notification service said: %s)', 'checkmate-checkin' ), $answer['reason'] );
				}
				wp_send_json_error( array( 'message' => $message ), 502 );
			}
			wp_send_json_success( array( 'message' => __( 'Sent. It should show in a few seconds.', 'checkmate-checkin' ) ) );
			break;
		default:
			wp_send_json_success( array( 'on' => $mine ) );
	}
}

add_action( 'admin_post_chkm_push_remove', 'chkm_handle_push_remove' );
/** Remove one of my devices from the list on the Notifications screen. */
function chkm_handle_push_remove() {
	check_admin_referer( 'chkm_push_remove' );
	chkm_push_forget( sanitize_key( wp_unslash( $_POST['device'] ?? '' ) ), get_current_user_id() );
	wp_safe_redirect(
		chkm_app_url(
			array(
				's' => 'notifications',
				'm' => 'push_removed',
			)
		)
	);
	exit;
}

add_action( 'wp_logout', 'chkm_push_forget_on_logout' );
/**
 * Signing out on a device stops its notifications for that person.
 *
 * @param int $user_id The person signing out.
 */
function chkm_push_forget_on_logout( $user_id = 0 ) {
	$hash = isset( $_COOKIE[ CHKM_PUSH_COOKIE ] ) ? preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_COOKIE[ CHKM_PUSH_COOKIE ] ) ) : '';
	if ( '' === $hash ) {
		return;
	}
	chkm_push_forget( $hash, $user_id ? (int) $user_id : null );
	setcookie( CHKM_PUSH_COOKIE, '', time() - YEAR_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
}

/**
 * What the app's notification script needs.
 *
 * @return array
 */
function chkm_push_client_config() {
	return array(
		'key'   => chkm_push_public_key(),
		'ajax'  => admin_url( 'admin-ajax.php' ),
		'nonce' => wp_create_nonce( 'chkm_push' ),
		'i18n'  => array(
			'on'          => __( 'Notifications are on for this device.', 'checkmate-checkin' ),
			'off'         => __( 'Notifications are off for this device.', 'checkmate-checkin' ),
			'blocked'     => __( 'Notifications are blocked for this site. Allow them in your phone or browser settings, then come back.', 'checkmate-checkin' ),
			'unsupported' => __( 'This browser cannot show notifications. You will get emails instead.', 'checkmate-checkin' ),
			'install'     => __( 'On iPhone and iPad, notifications work only in the installed app. Add it to your Home Screen first, then open it from there.', 'checkmate-checkin' ),
			'working'     => __( 'One moment…', 'checkmate-checkin' ),
			'failed'      => __( 'That did not work. Try again.', 'checkmate-checkin' ),
			'prefOff'     => __( 'Notifications are not on for this phone yet, so these would come by your family\'s email or text setting instead. Turn them on now?', 'checkmate-checkin' ),
			'prefInstall' => __( 'On iPhone and iPad, notifications work only in the app added to your Home Screen. Add it, open it from the Home Screen, sign in and turn notifications on. Until then these come by your family\'s email or text setting.', 'checkmate-checkin' ),
			'prefBlocked' => __( 'Notifications are blocked for this app, so these would come by your family\'s email or text setting. Allow notifications in your phone\'s Settings, then come back.', 'checkmate-checkin' ),
			'prefNo'      => __( 'This browser cannot show notifications, so these would come by your family\'s email or text setting.', 'checkmate-checkin' ),
		),
	);
}
