<?php
/**
 * Two-step sign-in: after the password, Google or an emailed code, people
 * who turned it on type a 6-digit code from an authenticator app (Google
 * Authenticator, Microsoft Authenticator, 1Password, Authy...) or one of
 * their backup codes.
 *
 * - One gate for every way in: CheckMate's own sign-ins and wp-login.php all
 *   end in the wp_login action. When the account needs the second step, the
 *   session WordPress just made is destroyed, a short-lived "pending" record
 *   is kept server side (its key in an HttpOnly cookie, never in the
 *   address), and the person is sent to the account page for the code.
 * - Each person can turn it on for their own account. A site setting can
 *   require it for staff: anyone who can edit the website, CheckMate
 *   Managers, and anyone with a workspace role beyond their own household
 *   and shifts. They set it up during their next sign-in.
 * - Codes follow RFC 6238 (TOTP, SHA-1, 30 seconds, 6 digits), accepted one
 *   step either side for phone clocks that drift, and never twice.
 * - Ten backup codes, each used once, stored hashed. A site admin can turn
 *   two-step sign-in off for someone who lost their phone (wp-admin user
 *   profile). define( 'CHKM_TWO_STEP_OFF', true ) in wp-config.php switches
 *   the whole check off in an emergency.
 * - Continue with Google: an account that can edit the website, on a site
 *   that uses another two-step plugin CheckMate can't pass through, signs
 *   in with its password, so Google never skips that plugin.
 *
 * User meta: chkm_2fa_secret (base32), chkm_2fa_on (time turned on),
 * chkm_2fa_last_step (last code step used), chkm_2fa_backup (hashes),
 * chkm_2fa_setup (secret being set up from the account page).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Cookie holding the key of a sign-in waiting for its second step. */
define( 'CHKM_TWO_STEP_COOKIE', 'chkm_2fp' );

/** How long the second step waits, in seconds. */
define( 'CHKM_TWO_STEP_TTL', 10 * MINUTE_IN_SECONDS );

/** Wrong codes allowed in one sign-in. */
define( 'CHKM_TWO_STEP_TRIES', 5 );

/** Backup codes made at a time. */
define( 'CHKM_TWO_STEP_BACKUP_COUNT', 10 );

// ---------------------------------------------------------------------------
// Pure helpers
// ---------------------------------------------------------------------------

/**
 * Base32 (RFC 4648, no padding), as authenticator apps expect.
 *
 * @param string $bytes Raw bytes.
 * @return string
 */
function chkm_base32_encode( $bytes ) {
	$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
	$bits     = '';
	foreach ( str_split( (string) $bytes ) as $char ) {
		if ( '' === $char ) {
			continue;
		}
		$bits .= str_pad( decbin( ord( $char ) ), 8, '0', STR_PAD_LEFT );
	}
	$out = '';
	foreach ( str_split( $bits, 5 ) as $chunk ) {
		if ( '' === $chunk ) {
			continue;
		}
		$out .= $alphabet[ bindec( str_pad( $chunk, 5, '0' ) ) ];
	}
	return $out;
}

/**
 * Bytes of a base32 text (spaces, dashes and case ignored).
 *
 * @param string $text Base32.
 * @return string Raw bytes, or '' when the text is not base32.
 */
function chkm_base32_decode( $text ) {
	$text = strtoupper( preg_replace( '/[\s\-=]/', '', (string) $text ) );
	if ( '' === $text || preg_match( '/[^A-Z2-7]/', $text ) ) {
		return '';
	}
	$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
	$bits     = '';
	foreach ( str_split( $text ) as $char ) {
		$bits .= str_pad( decbin( strpos( $alphabet, $char ) ), 5, '0', STR_PAD_LEFT );
	}
	$out = '';
	foreach ( str_split( $bits, 8 ) as $byte ) {
		if ( 8 === strlen( $byte ) ) {
			$out .= chr( bindec( $byte ) );
		}
	}
	return $out;
}

/**
 * A new secret for an authenticator app: 20 random bytes, in base32.
 *
 * @return string
 */
function chkm_totp_new_secret() {
	return chkm_base32_encode( random_bytes( 20 ) );
}

/**
 * The 6-digit code of a time step (RFC 6238 with SHA-1).
 *
 * @param string $secret Base32 secret.
 * @param int    $step   Time step (Unix time / 30).
 * @return string
 */
function chkm_totp_code( $secret, $step ) {
	$key     = chkm_base32_decode( $secret );
	$counter = pack( 'N*', 0 ) . pack( 'N*', (int) $step );
	$hash    = hash_hmac( 'sha1', $counter, $key, true );
	$offset  = ord( $hash[19] ) & 0x0f;
	$value   = ( ( ord( $hash[ $offset ] ) & 0x7f ) << 24 )
		| ( ord( $hash[ $offset + 1 ] ) << 16 )
		| ( ord( $hash[ $offset + 2 ] ) << 8 )
		| ord( $hash[ $offset + 3 ] );
	return str_pad( (string) ( $value % 1000000 ), 6, '0', STR_PAD_LEFT );
}

/**
 * The time step a typed code belongs to, if it fits now (one step either
 * side) and is newer than the last one used.
 *
 * @param string $secret    Base32 secret.
 * @param string $typed     Typed code ("123 456" works).
 * @param int    $now       Unix time.
 * @param int    $last_step Last step used, 0 for none.
 * @return int The step, or 0 when the code does not fit.
 */
function chkm_totp_match( $secret, $typed, $now, $last_step = 0 ) {
	$typed = preg_replace( '/\D/', '', (string) $typed );
	if ( 6 !== strlen( $typed ) || '' === chkm_base32_decode( $secret ) ) {
		return 0;
	}
	$now_step = intdiv( (int) $now, 30 );
	foreach ( array( 0, -1, 1 ) as $drift ) {
		$step = $now_step + $drift;
		if ( $step > (int) $last_step && hash_equals( chkm_totp_code( $secret, $step ), $typed ) ) {
			return $step;
		}
	}
	return 0;
}

/**
 * The otpauth:// link an authenticator app reads from the QR code.
 *
 * @param string $secret  Base32 secret.
 * @param string $account Account name shown in the app (email).
 * @param string $issuer  Site name shown in the app.
 * @return string
 */
function chkm_totp_link( $secret, $account, $issuer ) {
	$issuer = trim( str_replace( ':', '', (string) $issuer ) );
	$issuer = '' !== $issuer ? $issuer : 'CheckMate';
	return 'otpauth://totp/' . rawurlencode( $issuer ) . ':' . rawurlencode( (string) $account )
		. '?secret=' . $secret . '&issuer=' . rawurlencode( $issuer ) . '&digits=6&period=30';
}

/**
 * A secret shown in groups of four, easier to type into an app.
 *
 * @param string $secret Base32 secret.
 * @return string
 */
function chkm_totp_secret_display( $secret ) {
	return trim( chunk_split( (string) $secret, 4, ' ' ) );
}

/**
 * New backup codes: 10 of "abcd-efgh", no look-alike letters.
 *
 * @return string[]
 */
function chkm_two_step_new_backup_codes() {
	$alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
	$codes    = array();
	while ( count( $codes ) < CHKM_TWO_STEP_BACKUP_COUNT ) {
		$code = '';
		for ( $i = 0; $i < 8; $i++ ) {
			$code .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
		}
		$codes[ substr( $code, 0, 4 ) . '-' . substr( $code, 4 ) ] = true;
	}
	return array_keys( $codes );
}

/**
 * A typed backup code in its stored form: lower case, no spaces or dashes.
 *
 * @param string $typed Typed code.
 * @return string
 */
function chkm_two_step_clean_backup( $typed ) {
	return strtolower( preg_replace( '/[^A-Za-z0-9]/', '', (string) $typed ) );
}

/**
 * Whether a set of workspace permissions makes someone staff: anything
 * beyond their own household and their own volunteer shifts.
 *
 * @param array<int, string[]> $by_workspace Permissions by workspace.
 * @return bool
 */
function chkm_permissions_make_staff( array $by_workspace ) {
	foreach ( $by_workspace as $permissions ) {
		if ( array_diff( (array) $permissions, array( 'own_household', 'own_shifts' ) ) ) {
			return true;
		}
	}
	return false;
}

// ---------------------------------------------------------------------------
// Who needs it
// ---------------------------------------------------------------------------

/**
 * Two-step sign-in choices for the site.
 *
 * @return array<string, string>
 */
function chkm_two_step_modes() {
	return array(
		'optional' => __( 'Anyone can turn it on for their own account', 'checkmate-checkin' ),
		'staff'    => __( 'Required for staff: website editors, CheckMate Managers and anyone with a workspace role beyond their own household', 'checkmate-checkin' ),
	);
}

/**
 * Whether the emergency switch in wp-config.php turned the check off.
 *
 * @return bool
 */
function chkm_two_step_switched_off() {
	return defined( 'CHKM_TWO_STEP_OFF' ) && CHKM_TWO_STEP_OFF;
}

/**
 * Whether an account has two-step sign-in on.
 *
 * @param int $user_id User id.
 * @return bool
 */
function chkm_two_step_on( $user_id ) {
	return (bool) get_user_meta( (int) $user_id, 'chkm_2fa_on', true ) && '' !== (string) get_user_meta( (int) $user_id, 'chkm_2fa_secret', true );
}

/**
 * Whether an account is staff, for the "required for staff" setting.
 *
 * @param WP_User $user The account.
 * @return bool
 */
function chkm_two_step_is_staff( $user ) {
	if ( user_can( $user, 'edit_posts' ) || user_can( $user, 'manage_options' ) || in_array( 'chkm_manager', (array) $user->roles, true ) ) {
		return true;
	}
	return chkm_permissions_make_staff( chkm_user_workspace_permissions( $user->ID ) );
}

/**
 * Whether the site requires two-step sign-in for this account.
 *
 * @param WP_User $user The account.
 * @return bool
 */
function chkm_two_step_required( $user ) {
	$required = 'staff' === chkm_get_signin_settings()['two_step'] && chkm_two_step_is_staff( $user );
	/**
	 * Filters whether an account must use two-step sign-in.
	 *
	 * @param bool    $required True when the site requires it for this account.
	 * @param WP_User $user     The account.
	 */
	return (bool) apply_filters( 'chkm_two_step_required', $required, $user );
}

/**
 * Whether signing in as this account takes the second step now.
 *
 * @param WP_User $user The account.
 * @return bool
 */
function chkm_two_step_needed( $user ) {
	if ( chkm_two_step_switched_off() || ! $user || ! $user->exists() ) {
		return false;
	}
	return chkm_two_step_on( $user->ID ) || chkm_two_step_required( $user );
}

/**
 * Whether another two-step plugin is active that CheckMate's own sign-ins
 * (Google) can't pass through. The Two Factor plugin is not on the list: it
 * runs on wp_login, which every CheckMate sign-in fires.
 *
 * @return bool
 */
function chkm_other_two_step_plugin() {
	$active = defined( 'WORDFENCE_LS_VERSION' ) || defined( 'WP_2FA_VERSION' ) || defined( 'MO2F_VERSION' ) || class_exists( 'ITSEC_Core', false ) || defined( 'AIO_WP_SECURITY_VERSION' ) || class_exists( 'Shield\\Controller\\Controller', false );
	/**
	 * Filters whether the site uses a two-step plugin that Continue with
	 * Google can't pass through. When true, accounts that can edit the
	 * website sign in with their password, unless they turned on CheckMate's
	 * own two-step sign-in.
	 *
	 * @param bool $active Whether a known plugin is active.
	 */
	return (bool) apply_filters( 'chkm_other_two_step_plugin', $active );
}

/**
 * Whether this account may sign in with Google.
 *
 * @param WP_User $user The account.
 * @return bool
 */
function chkm_google_signin_allowed( $user ) {
	if ( ! user_can( $user, 'edit_posts' ) && ! user_can( $user, 'manage_options' ) ) {
		return true;
	}
	if ( chkm_two_step_on( $user->ID ) && ! chkm_two_step_switched_off() ) {
		return true; // CheckMate's own second step follows.
	}
	if ( class_exists( 'Two_Factor_Core', false ) && method_exists( 'Two_Factor_Core', 'is_user_using_two_factor' ) && Two_Factor_Core::is_user_using_two_factor( $user->ID ) ) {
		return true; // The Two Factor plugin asks on wp_login.
	}
	return ! chkm_other_two_step_plugin();
}

// ---------------------------------------------------------------------------
// The gate on every sign-in
// ---------------------------------------------------------------------------

add_action( 'set_logged_in_cookie', 'chkm_two_step_note_session', 10, 6 );
/**
 * Remember the session WordPress just made, so the gate can undo it.
 *
 * @param string $cookie     Cookie value.
 * @param int    $expire     When the browser drops it (0: at the end of the session).
 * @param int    $expiration When it stops working.
 * @param int    $user_id    User id.
 * @param string $scheme     Scheme.
 * @param string $token      Session token.
 */
function chkm_two_step_note_session( $cookie, $expire, $expiration, $user_id, $scheme = '', $token = '' ) {
	$GLOBALS['chkm_new_session'] = array(
		'user_id'  => (int) $user_id,
		'token'    => (string) $token,
		'remember' => (int) $expire > 0,
	);
}

add_action( 'wp_login', 'chkm_two_step_gate', 0, 2 );
/**
 * Hold a sign-in for its second step: undo the session and ask for a code.
 *
 * @param string  $login Username.
 * @param WP_User $user  The account.
 */
function chkm_two_step_gate( $login, $user = null ) {
	if ( ! $user instanceof WP_User ) {
		$user = get_user_by( 'login', $login );
	}
	if ( ! $user || (int) ( $GLOBALS['chkm_two_step_passed'] ?? 0 ) === (int) $user->ID || ! chkm_two_step_needed( $user ) ) {
		return;
	}
	$session  = $GLOBALS['chkm_new_session'] ?? array();
	$remember = true;
	if ( ! empty( $session['user_id'] ) && (int) $session['user_id'] === (int) $user->ID ) {
		$remember = ! empty( $session['remember'] );
		if ( '' !== $session['token'] ) {
			WP_Session_Tokens::get_instance( $user->ID )->destroy( $session['token'] );
		}
	}
	wp_clear_auth_cookie();
	wp_set_current_user( 0 );

	// phpcs:ignore WordPress.Security.NonceVerification -- only read as a place to go next; checked by chkm_safe_return().
	$asked = isset( $_REQUEST['redirect_to'] ) ? (string) wp_unslash( $_REQUEST['redirect_to'] ) : '';
	$next  = (string) ( $GLOBALS['chkm_signin_next'] ?? '' );
	$next  = '' !== $next ? $next : $asked;
	$key   = wp_generate_password( 40, false, false );
	$setup = ! chkm_two_step_on( $user->ID );
	chkm_two_step_put(
		$key,
		array(
			'user_id'  => (int) $user->ID,
			'remember' => $remember,
			'next'     => '' !== $next ? chkm_safe_return( $next ) : '',
			'tries'    => 0,
			'expires'  => time() + CHKM_TWO_STEP_TTL,
			'secret'   => $setup ? chkm_totp_new_secret() : '',
		)
	);
	chkm_two_step_cookie( $key );
	if ( function_exists( 'chkm_grant_pass' ) ) {
		chkm_grant_pass(); // Their password or Google got them this far: let them see the code page.
	}
	wp_safe_redirect( chkm_account_url( array( 'view' => 'two_step' ) ) );
	exit;
}

/**
 * Transient key of a waiting sign-in.
 *
 * @param string $key Cookie value.
 * @return string
 */
function chkm_two_step_key( $key ) {
	return 'chkm_2fp_' . substr( hash( 'sha256', (string) $key ), 0, 40 );
}

/**
 * Save a waiting sign-in.
 *
 * @param string $key     Cookie value.
 * @param array  $pending Waiting sign-in.
 */
function chkm_two_step_put( $key, array $pending ) {
	set_transient( chkm_two_step_key( $key ), $pending, CHKM_TWO_STEP_TTL );
}

/**
 * Set or clear the waiting sign-in cookie.
 *
 * @param string $key Cookie value, '' to clear.
 */
function chkm_two_step_cookie( $key ) {
	$_COOKIE[ CHKM_TWO_STEP_COOKIE ] = $key;
	if ( headers_sent() ) {
		return;
	}
	setcookie(
		CHKM_TWO_STEP_COOKIE,
		$key,
		array(
			'expires'  => '' !== $key ? time() + CHKM_TWO_STEP_TTL : time() - HOUR_IN_SECONDS,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);
}

/**
 * This browser's waiting sign-in, with its key, or null.
 *
 * @return array{0: string, 1: array}|null
 */
function chkm_two_step_pending() {
	$key = isset( $_COOKIE[ CHKM_TWO_STEP_COOKIE ] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_COOKIE[ CHKM_TWO_STEP_COOKIE ] ) ) : '';
	if ( strlen( $key ) < 30 ) {
		return null;
	}
	$pending = get_transient( chkm_two_step_key( $key ) );
	if ( ! is_array( $pending ) || (int) ( $pending['expires'] ?? 0 ) < time() || ! get_userdata( (int) $pending['user_id'] ) ) {
		return null;
	}
	return array( $key, $pending );
}

/**
 * Forget the waiting sign-in.
 *
 * @param string $key Cookie value.
 */
function chkm_two_step_forget( $key ) {
	delete_transient( chkm_two_step_key( $key ) );
	chkm_two_step_cookie( '' );
}

/**
 * Check a typed app code or backup code for an account that has two-step on.
 * A code that works is used up.
 *
 * @param int    $user_id User id.
 * @param string $typed   Typed code.
 * @return string app, backup or ''.
 */
function chkm_two_step_check_code( $user_id, $typed ) {
	$secret = (string) get_user_meta( $user_id, 'chkm_2fa_secret', true );
	$step   = chkm_totp_match( $secret, $typed, time(), (int) get_user_meta( $user_id, 'chkm_2fa_last_step', true ) );
	if ( $step ) {
		update_user_meta( $user_id, 'chkm_2fa_last_step', $step );
		return 'app';
	}
	$clean = chkm_two_step_clean_backup( $typed );
	if ( 8 !== strlen( $clean ) ) {
		return '';
	}
	$hashes = (array) get_user_meta( $user_id, 'chkm_2fa_backup', true );
	foreach ( $hashes as $i => $hash ) {
		if ( wp_check_password( $clean, (string) $hash ) ) {
			unset( $hashes[ $i ] );
			update_user_meta( $user_id, 'chkm_2fa_backup', array_values( $hashes ) );
			return 'backup';
		}
	}
	return '';
}

/**
 * Turn two-step sign-in on with a secret the person's app now holds.
 *
 * @param int    $user_id User id.
 * @param string $secret  Base32 secret.
 * @param int    $step    Step of the code that proved the app has it.
 * @return string[] New backup codes, to show once.
 */
function chkm_two_step_turn_on( $user_id, $secret, $step ) {
	update_user_meta( $user_id, 'chkm_2fa_secret', $secret );
	update_user_meta( $user_id, 'chkm_2fa_last_step', (int) $step );
	update_user_meta( $user_id, 'chkm_2fa_on', time() );
	delete_user_meta( $user_id, 'chkm_2fa_setup' );
	chkm_log( 'two_step_on', null, 'user', $user_id );
	return chkm_two_step_new_backups( $user_id );
}

/**
 * Replace an account's backup codes.
 *
 * @param int $user_id User id.
 * @return string[] The new codes, to show once.
 */
function chkm_two_step_new_backups( $user_id ) {
	$codes = chkm_two_step_new_backup_codes();
	update_user_meta(
		$user_id,
		'chkm_2fa_backup',
		array_map(
			function ( $code ) {
				return wp_hash_password( chkm_two_step_clean_backup( $code ) );
			},
			$codes
		)
	);
	set_transient( 'chkm_2fa_show_' . (int) $user_id, $codes, 10 * MINUTE_IN_SECONDS );
	return $codes;
}

/**
 * Turn two-step sign-in off.
 *
 * @param int    $user_id User id.
 * @param string $by      self or admin.
 */
function chkm_two_step_turn_off( $user_id, $by = 'self' ) {
	foreach ( array( 'chkm_2fa_secret', 'chkm_2fa_on', 'chkm_2fa_last_step', 'chkm_2fa_backup', 'chkm_2fa_setup' ) as $key ) {
		delete_user_meta( $user_id, $key );
	}
	chkm_log( 'two_step_off', null, 'user', $user_id, array( 'by' => $by ) );
}

/**
 * The second step was typed: finish signing in, or say what went wrong.
 *
 * @param string $typed Typed code.
 */
function chkm_two_step_finish( $typed ) {
	$found = chkm_two_step_pending();
	if ( ! $found ) {
		chkm_account_redirect( 'two_step_gone' );
	}
	list( $key, $pending ) = $found;
	$user_id               = (int) $pending['user_id'];
	$user                  = get_userdata( $user_id );
	if ( chkm_too_many( 'two_step', 30, HOUR_IN_SECONDS ) ) {
		chkm_two_step_forget( $key );
		chkm_account_redirect( 'too_many' );
	}
	$used = '';
	if ( '' !== (string) $pending['secret'] ) {
		$step = chkm_totp_match( $pending['secret'], $typed, time() );
		if ( $step ) {
			chkm_two_step_turn_on( $user_id, $pending['secret'], $step );
			$used = 'setup';
		}
	} else {
		$used = chkm_two_step_check_code( $user_id, $typed );
	}
	if ( '' === $used ) {
		++$pending['tries'];
		if ( $pending['tries'] >= CHKM_TWO_STEP_TRIES ) {
			chkm_two_step_forget( $key );
			chkm_count_signin_failure( $user->user_login ); // Counts toward the account's lockout, as a wrong password does.
			chkm_log( 'two_step_failed', null, 'user', $user_id );
			chkm_account_redirect( 'two_step_locked' );
		}
		chkm_two_step_put( $key, $pending );
		chkm_account_redirect( 'two_step_wrong', array( 'view' => 'two_step' ) );
	}
	chkm_two_step_forget( $key );
	if ( 'backup' === $used ) {
		chkm_log( 'two_step_backup_used', null, 'user', $user_id, array( 'left' => count( (array) get_user_meta( $user_id, 'chkm_2fa_backup', true ) ) ) );
	}
	$GLOBALS['chkm_two_step_passed'] = $user_id;
	chkm_sign_user_in( $user, ! empty( $pending['remember'] ) );
	if ( 'setup' === $used ) {
		chkm_account_redirect( 'two_step_set_up' ); // Show the backup codes before going on.
	}
	$next = (string) $pending['next'];
	if ( 'backup' === $used ) {
		chkm_account_redirect( 'two_step_backup_used' );
	}
	wp_safe_redirect( '' !== $next ? $next : chkm_account_url() );
	exit;
}

// ---------------------------------------------------------------------------
// Screens
// ---------------------------------------------------------------------------

/**
 * The QR code, the secret to type and a code field, to set up an app.
 *
 * @param string $secret  Base32 secret.
 * @param string $account Email shown in the app.
 */
function chkm_render_two_step_qr( $secret, $account ) {
	$link = chkm_totp_link( $secret, $account, get_bloginfo( 'name' ) );
	$svg  = chkm_qr_svg( $link, 180, __( 'QR code for your authenticator app', 'checkmate-checkin' ) );
	?>
	<ol class="chkm-steps">
		<li><?php esc_html_e( 'Open an authenticator app on your phone, such as Google Authenticator, Microsoft Authenticator or 1Password, and add an account.', 'checkmate-checkin' ); ?></li>
		<li><?php esc_html_e( 'Scan this QR code. On the phone itself, tap the link instead, or type the key.', 'checkmate-checkin' ); ?></li>
		<li><?php esc_html_e( 'Type the 6-digit code the app shows.', 'checkmate-checkin' ); ?></li>
	</ol>
	<div class="chkm-two-step-qr">
		<?php echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by chkm_qr_svg() from numbers and an escaped label. ?>
	</div>
	<p><a href="<?php echo esc_attr( $link ); ?>"><?php esc_html_e( 'Add to an app on this phone', 'checkmate-checkin' ); ?></a></p>
	<p class="chkm-note"><?php esc_html_e( 'Key:', 'checkmate-checkin' ); ?> <code class="chkm-two-step-secret"><?php echo esc_html( chkm_totp_secret_display( $secret ) ); ?></code></p>
	<?php
}

/**
 * The code field of a two-step form.
 *
 * @param bool $backup Mention backup codes.
 */
function chkm_render_two_step_code_field( $backup ) {
	?>
	<label><span><?php echo $backup ? esc_html__( 'Code from your app, or a backup code', 'checkmate-checkin' ) : esc_html__( 'Code from your app', 'checkmate-checkin' ); ?></span>
		<input type="text" name="code" class="chkm-code-input" autocomplete="one-time-code" <?php echo $backup ? '' : 'inputmode="numeric"'; ?> maxlength="12" required autofocus></label>
	<?php
}

/**
 * The second step of a sign-in: type the code, or set up the app first.
 */
function chkm_render_two_step() {
	$found = chkm_two_step_pending();
	if ( ! $found ) {
		printf( '<p class="chkm-alert" role="status">%s</p>', esc_html( chkm_account_messages()['two_step_gone'][1] ) );
		echo '<p><a class="chkm-button" href="' . esc_url( chkm_account_url( array( 'view' => 'signin' ) ) ) . '">' . esc_html__( 'Sign in', 'checkmate-checkin' ) . '</a></p>';
		return;
	}
	$pending = $found[1];
	$user    = get_userdata( (int) $pending['user_id'] );
	$setup   = '' !== (string) $pending['secret'];
	?>
	<h2><?php echo $setup ? esc_html__( 'Set up two-step sign-in', 'checkmate-checkin' ) : esc_html__( 'Two-step sign-in', 'checkmate-checkin' ); ?></h2>
	<?php if ( $setup ) : ?>
		<p><?php esc_html_e( 'Your role here needs a second step when you sign in: a code from an app on your phone. It takes a minute, once.', 'checkmate-checkin' ); ?></p>
		<?php chkm_render_two_step_qr( $pending['secret'], $user->user_email ); ?>
	<?php else : ?>
		<p><?php esc_html_e( 'Open your authenticator app and type the 6-digit code it shows for this site.', 'checkmate-checkin' ); ?></p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
		<?php chkm_account_fields( 'two_step' ); ?>
		<?php chkm_render_two_step_code_field( ! $setup ); ?>
		<button type="submit" class="chkm-button"><?php esc_html_e( 'Continue', 'checkmate-checkin' ); ?></button>
	</form>
	<?php if ( ! $setup ) : ?>
		<p class="chkm-note"><?php esc_html_e( 'Lost your phone? Type one of your backup codes. No backup codes left? Ask the site administrator to turn two-step sign-in off for your account.', 'checkmate-checkin' ); ?></p>
	<?php endif; ?>
	<p class="chkm-links"><a href="<?php echo esc_url( chkm_account_url( array( 'view' => 'signin' ) ) ); ?>"><?php esc_html_e( 'Start over', 'checkmate-checkin' ); ?></a></p>
	<?php
}

/**
 * Backup codes made in the last minutes, shown once.
 *
 * @param int $user_id User id.
 */
function chkm_render_new_backup_codes( $user_id ) {
	$codes = get_transient( 'chkm_2fa_show_' . (int) $user_id );
	if ( ! is_array( $codes ) || ! $codes ) {
		return;
	}
	delete_transient( 'chkm_2fa_show_' . (int) $user_id );
	?>
	<div class="chkm-two-step-codes" role="status">
		<p><strong><?php esc_html_e( 'Your backup codes', 'checkmate-checkin' ); ?></strong></p>
		<p class="chkm-note"><?php esc_html_e( 'Keep these somewhere safe, away from your phone: a printout, or your password manager. Each one signs you in once if you lose your phone. They are shown only now.', 'checkmate-checkin' ); ?></p>
		<ul>
			<?php foreach ( $codes as $code ) : ?>
				<li><code><?php echo esc_html( $code ); ?></code></li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php
}

/**
 * The "Two-step sign-in" part of the account page.
 *
 * @param WP_User $user The account.
 */
function chkm_render_two_step_settings( $user ) {
	$on       = chkm_two_step_on( $user->ID );
	$required = chkm_two_step_required( $user );
	?>
	<h4 id="chkm-two-step"><?php esc_html_e( 'Two-step sign-in', 'checkmate-checkin' ); ?></h4>
	<?php if ( $on ) : ?>
		<?php $left = count( (array) get_user_meta( $user->ID, 'chkm_2fa_backup', true ) ); ?>
		<p>
			<?php
			/* translators: %d: backup codes left */
			echo esc_html( sprintf( _n( 'On. After your password or Google, you type a code from your authenticator app. %d backup code left.', 'On. After your password or Google, you type a code from your authenticator app. %d backup codes left.', $left, 'checkmate-checkin' ), $left ) );
			?>
		</p>
		<details class="chkm-add">
			<summary><?php esc_html_e( 'New backup codes', 'checkmate-checkin' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
				<?php chkm_account_fields( 'two_step_codes' ); ?>
				<p class="chkm-note"><?php esc_html_e( 'Your old backup codes stop working.', 'checkmate-checkin' ); ?></p>
				<?php chkm_render_two_step_code_field( false ); ?>
				<button type="submit" class="chkm-button"><?php esc_html_e( 'Make new backup codes', 'checkmate-checkin' ); ?></button>
			</form>
		</details>
		<?php if ( $required ) : ?>
			<p class="chkm-note"><?php esc_html_e( 'Your role here needs it, so it stays on.', 'checkmate-checkin' ); ?></p>
		<?php else : ?>
			<details class="chkm-add">
				<summary><?php esc_html_e( 'Turn off', 'checkmate-checkin' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
					<?php chkm_account_fields( 'two_step_off' ); ?>
					<?php chkm_render_two_step_code_field( true ); ?>
					<button type="submit" class="chkm-button chkm-danger"><?php esc_html_e( 'Turn off two-step sign-in', 'checkmate-checkin' ); ?></button>
				</form>
			</details>
		<?php endif; ?>
		<?php
		return;
	endif;
	$secret = (string) get_user_meta( $user->ID, 'chkm_2fa_setup', true );
	if ( '' === chkm_base32_decode( $secret ) ) {
		$secret = chkm_totp_new_secret();
		update_user_meta( $user->ID, 'chkm_2fa_setup', $secret );
	}
	?>
	<p class="<?php echo $required ? 'chkm-alert' : 'chkm-note'; ?>"><?php echo $required ? esc_html__( 'Your role here needs two-step sign-in. Set it up now: you will be asked for it the next time you sign in anyway.', 'checkmate-checkin' ) : esc_html__( 'Off. Turn it on so that a stolen password or Google account is not enough to get in: you also type a code from an app on your phone.', 'checkmate-checkin' ); ?></p>
	<details class="chkm-add"<?php echo $required ? ' open' : ''; ?>>
		<summary><?php esc_html_e( 'Turn on', 'checkmate-checkin' ); ?></summary>
		<?php chkm_render_two_step_qr( $secret, $user->user_email ); ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
			<?php chkm_account_fields( 'two_step_on' ); ?>
			<?php chkm_render_two_step_code_field( false ); ?>
			<button type="submit" class="chkm-button"><?php esc_html_e( 'Turn on two-step sign-in', 'checkmate-checkin' ); ?></button>
		</form>
	</details>
	<?php
}

/**
 * Account page forms about two-step sign-in, for the signed-in person.
 *
 * @param string  $op   two_step_on, two_step_off or two_step_codes.
 * @param WP_User $user The account.
 * @param array   $post Posted values.
 */
function chkm_two_step_account_op( $op, $user, array $post ) {
	$typed = (string) ( $post['code'] ?? '' );
	if ( chkm_too_many( 'two_step', 30, HOUR_IN_SECONDS ) ) {
		chkm_account_redirect( 'too_many' );
	}
	if ( 'two_step_on' === $op ) {
		$secret = (string) get_user_meta( $user->ID, 'chkm_2fa_setup', true );
		$step   = chkm_totp_match( $secret, $typed, time() );
		if ( ! $step ) {
			chkm_account_redirect( 'two_step_wrong' );
		}
		chkm_two_step_turn_on( $user->ID, $secret, $step );
		chkm_account_redirect( 'two_step_set_up' );
	}
	$used = chkm_two_step_check_code( $user->ID, $typed );
	if ( '' === $used || ( 'two_step_codes' === $op && 'app' !== $used ) ) {
		chkm_account_redirect( 'two_step_wrong' );
	}
	if ( 'two_step_codes' === $op ) {
		chkm_two_step_new_backups( $user->ID );
		chkm_log( 'two_step_codes', null, 'user', $user->ID );
		chkm_account_redirect( 'two_step_codes' );
	}
	if ( chkm_two_step_required( $user ) ) {
		chkm_account_redirect( 'two_step_required' );
	}
	chkm_two_step_turn_off( $user->ID );
	chkm_account_redirect( 'two_step_off' );
}

// ---------------------------------------------------------------------------
// wp-admin: a site admin turns it off for someone who lost their phone
// ---------------------------------------------------------------------------

add_action( 'edit_user_profile', 'chkm_two_step_profile_field' );
add_action( 'show_user_profile', 'chkm_two_step_profile_field' );
/**
 * Two-step status on a wp-admin user profile, with "turn off" for admins.
 *
 * @param WP_User $user The account.
 */
function chkm_two_step_profile_field( $user ) {
	$on = chkm_two_step_on( $user->ID );
	?>
	<h2><?php esc_html_e( 'CheckMate two-step sign-in', 'checkmate-checkin' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Status', 'checkmate-checkin' ); ?></th>
			<td>
				<p><?php echo $on ? esc_html__( 'On', 'checkmate-checkin' ) : esc_html__( 'Off', 'checkmate-checkin' ); ?></p>
				<?php if ( $on && current_user_can( 'manage_options' ) && get_current_user_id() !== (int) $user->ID ) : ?>
					<label><input type="checkbox" name="chkm_two_step_off" value="1"> <?php esc_html_e( 'Turn it off, for someone who lost their phone and their backup codes', 'checkmate-checkin' ); ?></label>
					<p class="description"><?php esc_html_e( 'Check who is asking first. They can turn it on again from their account page; if your site requires it for staff, they set it up at their next sign-in.', 'checkmate-checkin' ); ?></p>
				<?php elseif ( get_current_user_id() === (int) $user->ID ) : ?>
					<p><a href="<?php echo esc_url( chkm_account_url() . '#chkm-two-step' ); ?>"><?php esc_html_e( 'Change it on your account page', 'checkmate-checkin' ); ?></a></p>
				<?php endif; ?>
			</td>
		</tr>
	</table>
	<?php
}

add_action( 'edit_user_profile_update', 'chkm_two_step_profile_save' );
/**
 * Save "turn it off" from a wp-admin user profile.
 *
 * @param int $user_id User id.
 */
function chkm_two_step_profile_save( $user_id ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WordPress checked the profile form's nonce (update-user_{id}) before this action.
	if ( empty( $_POST['chkm_two_step_off'] ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_user', $user_id ) || ! chkm_two_step_on( $user_id ) ) {
		return;
	}
	chkm_two_step_turn_off( $user_id, 'admin' );
	$user = get_userdata( $user_id );
	chkm_mail(
		$user->user_email,
		/* translators: %s: site name */
		sprintf( __( '[%s] Two-step sign-in turned off', 'checkmate-checkin' ), get_bloginfo( 'name' ) ),
		/* translators: %s: account page link */
		sprintf( __( "A site administrator turned off two-step sign-in for your account. You can turn it on again from your account page:\n\n%s\n\nIf you did not ask for this, tell the site administrator.", 'checkmate-checkin' ), chkm_with_pass( chkm_account_url() ) )
	);
}
