<?php
/**
 * Sign-in and accounts: every account is a normal WordPress user.
 *
 * - Password sign-in goes through wp_signon(), so existing WordPress users
 *   sign in with their usual username or email and password, and keep every
 *   permission they have (site roles, organizations, workspace roles).
 * - Sign-up (open, needs approval, or invite only) asks for name, email,
 *   phone, contact preference and a password, then verifies the email.
 * - Continue with Google uses Google's authorization-code flow with PKCE. The
 *   server exchanges the code itself and reads the verified email and Google
 *   account id. A Google account is linked to one WordPress user in the
 *   user_logins table. CheckMate never links silently: when the Google email
 *   matches an existing user, that user confirms with their password or a
 *   link sent to their email first.
 * - Invites: a workspace admin invites an email address to a role; the link
 *   lets that person sign up even when sign-up is invite only.
 * - Rate limits on every sign-in (wp-login.php too), with a notice to the
 *   account's email when it gets locked.
 *
 * User meta: chkm_unverified (hash|expiry of the email check), chkm_pending
 * (waits for approval), chkm_no_password (made by Google, has no password it
 * knows), chkm_phone, chkm_contact_pref (email or text).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding sign-in settings (sign-up mode, Google client). */
define( 'CHKM_SIGNIN_OPTION', 'chkm_signin' );

/** Wrong passwords per account, and per visitor, before a lockout. */
define( 'CHKM_SIGNIN_USER_LIMIT', 5 );
define( 'CHKM_SIGNIN_IP_LIMIT', 20 );

/** How long a lockout lasts, in seconds. */
define( 'CHKM_SIGNIN_WINDOW', 15 * 60 );

/** Shortest password CheckMate accepts. */
define( 'CHKM_MIN_PASSWORD', 8 );

/** Google endpoints. */
define( 'CHKM_GOOGLE_AUTH_URL', 'https://accounts.google.com/o/oauth2/v2/auth' );
define( 'CHKM_GOOGLE_TOKEN_URL', 'https://oauth2.googleapis.com/token' );
define( 'CHKM_GOOGLE_USERINFO_URL', 'https://openidconnect.googleapis.com/v1/userinfo' );

// ---------------------------------------------------------------------------
// Settings and pure helpers
// ---------------------------------------------------------------------------

/**
 * Sign-up modes, by key.
 *
 * @return array<string, string>
 */
function chkm_signup_modes() {
	return array(
		'open'     => __( 'Open: anyone can create an account (they confirm their email)', 'checkmate-checkin' ),
		'approval' => __( 'Needs approval: new accounts wait until a CheckMate Manager approves them', 'checkmate-checkin' ),
		'invite'   => __( 'Invite only: people need an invite from a workspace', 'checkmate-checkin' ),
	);
}

/**
 * Sign-in settings with defaults.
 *
 * @return array{signup_mode: string, google_client_id: string, google_client_secret: string, two_step: string}
 */
function chkm_get_signin_settings() {
	$saved = get_option( CHKM_SIGNIN_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();
	return array(
		'signup_mode'          => isset( chkm_signup_modes()[ $saved['signup_mode'] ?? '' ] ) ? $saved['signup_mode'] : 'open',
		'google_client_id'     => (string) ( $saved['google_client_id'] ?? '' ),
		'google_client_secret' => (string) ( $saved['google_client_secret'] ?? '' ),
		'two_step'             => 'staff' === ( $saved['two_step'] ?? '' ) ? 'staff' : 'optional',
	);
}

/**
 * Clean submitted sign-in settings. A blank client secret keeps the saved one.
 *
 * @param mixed $input Raw form values.
 * @param array $saved Current settings.
 * @return array
 */
function chkm_clean_signin_settings( $input, array $saved ) {
	$input  = is_array( $input ) ? $input : array();
	$secret = trim( (string) ( $input['google_client_secret'] ?? '' ) );
	return array(
		'signup_mode'          => isset( chkm_signup_modes()[ $input['signup_mode'] ?? '' ] ) ? $input['signup_mode'] : 'open',
		'google_client_id'     => preg_replace( '/[^A-Za-z0-9._\-]/', '', (string) ( $input['google_client_id'] ?? '' ) ),
		'google_client_secret' => '' !== $secret ? preg_replace( '/[^A-Za-z0-9._\-]/', '', $secret ) : (string) ( $saved['google_client_secret'] ?? '' ),
		'two_step'             => 'staff' === ( $input['two_step'] ?? '' ) ? 'staff' : 'optional',
	);
}

/**
 * Whether someone may create an account.
 *
 * @param string $mode       Sign-up mode.
 * @param bool   $has_invite They hold a valid invite.
 * @return bool
 */
function chkm_signup_allowed( $mode, $has_invite ) {
	return $has_invite || 'invite' !== $mode;
}

/**
 * Whether Continue with Google is set up in CheckMate itself.
 *
 * @return bool
 */
function chkm_google_ready() {
	$s = chkm_get_signin_settings();
	return '' !== $s['google_client_id'] && '' !== $s['google_client_secret'];
}

/**
 * The PKCE code challenge (S256) for a code verifier.
 *
 * @param string $verifier Code verifier.
 * @return string
 */
function chkm_pkce_challenge( $verifier ) {
	return rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE needs base64url.
}

/**
 * Google's sign-in page address.
 *
 * @param string $client_id Client ID.
 * @param string $redirect  Our callback URL.
 * @param string $state     Random state.
 * @param string $verifier  PKCE code verifier.
 * @return string
 */
function chkm_google_auth_url( $client_id, $redirect, $state, $verifier ) {
	return CHKM_GOOGLE_AUTH_URL . '?' . http_build_query(
		array(
			'client_id'             => $client_id,
			'redirect_uri'          => $redirect,
			'response_type'         => 'code',
			'scope'                 => 'openid email profile',
			'state'                 => $state,
			'code_challenge'        => chkm_pkce_challenge( $verifier ),
			'code_challenge_method' => 'S256',
			'prompt'                => 'select_account',
		),
		'',
		'&',
		PHP_QUERY_RFC3986
	);
}

/**
 * What to do after Google says who someone is.
 *
 * @param int  $linked_user  User the Google account is linked to (0 if none).
 * @param int  $email_user   User whose email matches the Google email (0 if none).
 * @param int  $current_user Signed-in user when linking (0 when signing in).
 * @param bool $verified     Google has verified the email.
 * @param bool $can_sign_up  A new account may be made.
 * @param bool $google_owns  Google runs that mailbox (see chkm_google_owns_email()).
 * @return string signin, linked, already, conflict, link, confirm, create, unverified or closed.
 */
function chkm_google_decision( $linked_user, $email_user, $current_user, $verified, $can_sign_up, $google_owns = false ) {
	if ( $current_user ) {
		if ( $linked_user ) {
			return (int) $linked_user === (int) $current_user ? 'already' : 'conflict';
		}
		return 'linked';
	}
	if ( $linked_user ) {
		return 'signin';
	}
	if ( ! $verified ) {
		return 'unverified';
	}
	if ( $email_user ) {
		return $google_owns ? 'link' : 'confirm';
	}
	return $can_sign_up ? 'create' : 'closed';
}

/**
 * Whether Google itself runs the mailbox of an email address: a Gmail address,
 * or an address of the Google Workspace domain the account belongs to (Google's
 * "hd" claim). Then Google's sign-in proves the person reads that mailbox, the
 * same proof as an emailed link. For any other address Google only checked
 * the email once, when the Google account was made, so the address may have
 * changed hands since.
 *
 * @param string $email Email Google gave.
 * @param string $hd    Google Workspace domain ('' for none).
 * @return bool
 */
function chkm_google_owns_email( $email, $hd ) {
	$domain = strtolower( (string) substr( (string) strrchr( (string) $email, '@' ), 1 ) );
	if ( '' === $domain ) {
		return false;
	}
	return in_array( $domain, array( 'gmail.com', 'googlemail.com' ), true ) || ( '' !== (string) $hd && strtolower( (string) $hd ) === $domain );
}

/**
 * Whether a sign-in method can be removed: only if another way in remains.
 *
 * @param bool $has_password The user knows a password.
 * @param int  $other        Other linked sign-ins.
 * @return bool
 */
function chkm_can_unlink( $has_password, $other ) {
	return $has_password || (int) $other > 0;
}

/**
 * A free username made from an email address.
 *
 * @param string   $email  Email.
 * @param callable $exists Returns true when a username is taken.
 * @return string
 */
function chkm_username_from_email( $email, $exists ) {
	$base = strtolower( (string) preg_replace( '/[^A-Za-z0-9._-]/', '', strstr( (string) $email, '@', true ) ) );
	$base = '' !== $base ? substr( $base, 0, 50 ) : 'member';
	$name = $base;
	$n    = 2;
	while ( $exists( $name ) ) {
		$name = $base . $n;
		++$n;
	}
	return $name;
}

/**
 * Problems with a password, or '' when it is fine.
 *
 * @param string $password Password.
 * @return string
 */
function chkm_password_problem( $password ) {
	if ( strlen( (string) $password ) < CHKM_MIN_PASSWORD ) {
		/* translators: %d: characters */
		return sprintf( __( 'Use a password of at least %d characters.', 'checkmate-checkin' ), CHKM_MIN_PASSWORD );
	}
	return '';
}

/**
 * A random token and its hash; only the hash is stored.
 *
 * @return array{0: string, 1: string} Token, hash.
 */
function chkm_new_token() {
	$token = wp_generate_password( 32, false, false );
	return array( $token, hash( 'sha256', $token ) );
}

// ---------------------------------------------------------------------------
// URLs
// ---------------------------------------------------------------------------

/**
 * The CheckMate account page (sign in, sign up, linked accounts).
 *
 * @param array $args Query args.
 * @return string
 */
function chkm_account_url( array $args = array() ) {
	$base = get_option( 'permalink_structure' ) ? home_url( user_trailingslashit( CHKM_URL_BASE . '/account' ) ) : add_query_arg( 'chkm_account', 'main', home_url( '/' ) );
	foreach ( $args as $key => $value ) {
		$base = add_query_arg( $key, rawurlencode( (string) $value ), $base );
	}
	return $base;
}

/**
 * Sign in, then come back to $return.
 *
 * @param string $return_url Where to go after signing in.
 * @return string
 */
function chkm_signin_url( $return_url = '' ) {
	return '' === $return_url ? chkm_account_url() : chkm_account_url( array( 'redirect_to' => $return_url ) );
}

/**
 * Where Google sends people back to. Paste this into Google Cloud Console.
 *
 * @return string
 */
function chkm_google_redirect_uri() {
	return get_option( 'permalink_structure' ) ? home_url( user_trailingslashit( CHKM_URL_BASE . '/google' ) ) : add_query_arg( 'chkm_account', 'google', home_url( '/' ) );
}

/**
 * Reasons Google will refuse a redirect URI, before anyone tries it: Google
 * accepts only https (except localhost), a host name rather than an IP
 * address, and a public domain ending.
 *
 * @param string $uri Redirect URI.
 * @return string[] Problem codes: http, ip, private_host.
 */
function chkm_google_redirect_problems( $uri ) {
	$parts = wp_parse_url( (string) $uri );
	$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
	$local = 'localhost' === $host || '127.0.0.1' === $host || '[::1]' === $host;
	$found = array();
	if ( 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) && ! $local ) {
		$found[] = 'http';
	}
	if ( ! $local && ( filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) ) ) {
		$found[] = 'ip';
	} elseif ( ! $local && '' !== $host ) {
		$tld = substr( (string) strrchr( '.' . $host, '.' ), 1 );
		if ( false === strpos( $host, '.' ) || in_array( $tld, array( 'local', 'localhost', 'test', 'internal', 'lan', 'home', 'corp', 'invalid', 'example' ), true ) ) {
			$found[] = 'private_host';
		}
	}
	return $found;
}

/**
 * A safe local redirect target, or the account page.
 *
 * @param mixed $url Requested target.
 * @return string
 */
function chkm_safe_return( $url ) {
	$url = is_string( $url ) ? $url : '';
	return '' !== $url ? wp_validate_redirect( $url, chkm_account_url() ) : chkm_account_url();
}

// ---------------------------------------------------------------------------
// Linked sign-ins
// ---------------------------------------------------------------------------

/**
 * The user a provider account is linked to.
 *
 * @param string $provider     Provider key (google).
 * @param string $provider_uid The provider's account id.
 * @return int User id, or 0.
 */
function chkm_linked_user( $provider, $provider_uid ) {
	global $wpdb;
	$table = chkm_table( 'user_logins' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$table} WHERE provider = %s AND provider_uid = %s", $provider, $provider_uid ) );
}

/**
 * A user's linked sign-ins.
 *
 * @param int $user_id User id.
 * @return object[]
 */
function chkm_user_logins( $user_id ) {
	global $wpdb;
	$table = chkm_table( 'user_logins' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY provider ASC", absint( $user_id ) ) );
}

/**
 * Link a provider account to a user.
 *
 * @param int    $user_id      User id.
 * @param string $provider     Provider key.
 * @param string $provider_uid Provider account id.
 * @param string $email        Email the provider gave.
 * @return bool
 */
function chkm_link_login( $user_id, $provider, $provider_uid, $email ) {
	global $wpdb;
	if ( chkm_linked_user( $provider, $provider_uid ) ) {
		return false;
	}
	$ok = (bool) $wpdb->insert(
		chkm_table( 'user_logins' ),
		array(
			'user_id'      => absint( $user_id ),
			'provider'     => $provider,
			'provider_uid' => $provider_uid,
			'email'        => sanitize_email( $email ),
			'linked_at'    => current_time( 'mysql', true ),
		)
	);
	if ( $ok ) {
		chkm_log( 'login_linked', null, 'user', $user_id, array( 'provider' => $provider ) );
	}
	return $ok;
}

/**
 * Unlink a provider from a user, if another way in remains.
 *
 * @param int    $user_id  User id.
 * @param string $provider Provider key.
 * @return bool
 */
function chkm_unlink_login( $user_id, $provider ) {
	global $wpdb;
	$logins = chkm_user_logins( $user_id );
	$others = count(
		array_filter(
			$logins,
			function ( $row ) use ( $provider ) {
				return $row->provider !== $provider;
			}
		)
	);
	if ( ! chkm_can_unlink( ! get_user_meta( $user_id, 'chkm_no_password', true ), $others ) ) {
		return false;
	}
	$ok = (bool) $wpdb->delete(
		chkm_table( 'user_logins' ),
		array(
			'user_id'  => absint( $user_id ),
			'provider' => $provider,
		)
	);
	if ( $ok ) {
		chkm_log( 'login_unlinked', null, 'user', $user_id, array( 'provider' => $provider ) );
	}
	return $ok;
}

add_action( 'deleted_user', 'chkm_forget_deleted_user' );
/**
 * Remove a deleted user's linked sign-ins and memberships.
 *
 * @param int $user_id User id.
 */
function chkm_forget_deleted_user( $user_id ) {
	global $wpdb;
	foreach ( array( 'user_logins', 'workspace_people', 'organization_people', 'clearances' ) as $table ) {
		$wpdb->delete( chkm_table( $table ), array( 'user_id' => absint( $user_id ) ) );
	}
	chkm_reset_permission_cache();
}

// ---------------------------------------------------------------------------
// Signing in
// ---------------------------------------------------------------------------

/**
 * Sign a user in (cookie and current user), as WordPress does after a password.
 *
 * When the account takes a second step (two-step sign-in), the wp_login
 * action stops here and sends the person to type their code; $next is
 * where they go after it.
 *
 * @param WP_User $user     The user.
 * @param bool    $remember Keep them signed in.
 * @param string  $next     Where to go once signed in, for the second step.
 */
function chkm_sign_user_in( $user, $remember = true, $next = '' ) {
	$GLOBALS['chkm_signin_next'] = (string) $next;
	if ( chkm_account_locked( $user->ID ) ) {
		chkm_account_redirect( 'chkm_locked_account' ); // Every way in ends here; a locked account never gets a session.
	}
	wp_set_current_user( $user->ID );
	wp_set_auth_cookie( $user->ID, $remember, is_ssl() );
	do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
}

/**
 * Why a user may not sign in yet, or ''.
 *
 * @param int $user_id User id.
 * @return string locked, unverified, pending or ''.
 */
function chkm_account_hold( $user_id ) {
	if ( get_user_meta( $user_id, 'chkm_locked', true ) ) {
		return 'locked_account';
	}
	if ( get_user_meta( $user_id, 'chkm_unverified', true ) ) {
		return 'unverified';
	}
	if ( get_user_meta( $user_id, 'chkm_pending', true ) ) {
		return 'pending';
	}
	return '';
}

/**
 * Transient key counting wrong passwords for an account.
 *
 * @param string $login Username or email typed.
 * @return array{user: string}
 */
function chkm_signin_keys( $login ) {
	return array(
		'user' => 'chkm_lf_u_' . md5( strtolower( trim( (string) $login ) ) . wp_salt( 'nonce' ) ),
	);
}

/**
 * Whether sign-ins for this account, or from this visitor, are locked.
 *
 * @param string $login Username or email typed.
 * @return bool
 */
function chkm_signin_locked( $login ) {
	$keys = chkm_signin_keys( $login );
	return (int) get_transient( $keys['user'] ) >= CHKM_SIGNIN_USER_LIMIT || chkm_rate_failures_exceeded( 'signin', CHKM_SIGNIN_IP_LIMIT, CHKM_SIGNIN_IP_LIMIT );
}

/**
 * The user a typed username or email belongs to.
 *
 * @param string $login Username or email.
 * @return WP_User|false
 */
function chkm_user_by_login( $login ) {
	$login = trim( (string) $login );
	return is_email( $login ) ? get_user_by( 'email', $login ) : get_user_by( 'login', $login );
}

add_filter( 'wp_is_application_passwords_available_for_user', 'chkm_no_app_passwords_when_locked', 10, 2 );
/**
 * A locked account cannot use application passwords either.
 *
 * @param bool    $available Whether they are available.
 * @param WP_User $user      The user.
 * @return bool
 */
function chkm_no_app_passwords_when_locked( $available, $user ) {
	return $available && ! ( $user instanceof WP_User && chkm_account_locked( $user->ID ) );
}

add_action( 'wp_login_failed', 'chkm_count_signin_failure' );
/**
 * Count a wrong password. When an account gets locked, tell its owner.
 *
 * @param string $login Username or email typed.
 */
function chkm_count_signin_failure( $login ) {
	$keys = chkm_signin_keys( $login );
	$user = (int) get_transient( $keys['user'] ) + 1;
	set_transient( $keys['user'], $user, CHKM_SIGNIN_WINDOW );
	chkm_rate_count_failure( 'signin', CHKM_SIGNIN_WINDOW );
	if ( CHKM_SIGNIN_USER_LIMIT === $user ) {
		$account = chkm_user_by_login( $login );
		if ( $account && is_email( $account->user_email ) ) {
			chkm_mail(
				$account->user_email,
				/* translators: %s: site name */
				sprintf( __( '[%s] Sign-in paused after wrong passwords', 'checkmate-checkin' ), get_bloginfo( 'name' ) ),
				sprintf(
					/* translators: 1: number of tries, 2: minutes, 3: password reset link */
					__( "Someone typed a wrong password for your account %1\$d times, so signing in is paused for %2\$d minutes. If it was you, wait and try again, or reset your password:\n\n%3\$s\n\nIf it was not you, your account is still safe; consider choosing a new password.", 'checkmate-checkin' ),
					CHKM_SIGNIN_USER_LIMIT,
					(int) ( CHKM_SIGNIN_WINDOW / 60 ),
					wp_lostpassword_url()
				)
			);
		}
	}
}

add_action( 'wp_login', 'chkm_clear_signin_failures' );
/**
 * Forget an account's wrong passwords after it signs in.
 *
 * @param string $login Username.
 */
function chkm_clear_signin_failures( $login ) {
	delete_transient( chkm_signin_keys( $login )['user'] );
}

add_filter( 'authenticate', 'chkm_authenticate_guard', 99, 3 );
/**
 * Last word on every password sign-in, wp-login.php included: refuse locked
 * accounts and visitors, accounts an admin locked, accounts whose email is
 * not confirmed yet, and accounts waiting for approval.
 *
 * @param WP_User|WP_Error|null $user     Result so far.
 * @param string                $login    Username or email typed.
 * @param string                $password Password typed.
 * @return WP_User|WP_Error|null
 */
function chkm_authenticate_guard( $user, $login, $password ) {
	if ( '' === (string) $login && '' === (string) $password ) {
		return $user;
	}
	if ( chkm_signin_locked( $login ) ) {
		remove_action( 'wp_login_failed', 'chkm_count_signin_failure' );
		/* translators: %d: minutes */
		return new WP_Error( 'chkm_locked', sprintf( __( 'Too many wrong passwords. Try again in %d minutes, or reset your password.', 'checkmate-checkin' ), (int) ( CHKM_SIGNIN_WINDOW / 60 ) ) );
	}
	if ( $user instanceof WP_User ) {
		$hold = chkm_account_hold( $user->ID );
		if ( 'locked_account' === $hold ) {
			remove_action( 'wp_login_failed', 'chkm_count_signin_failure' );
			return new WP_Error( 'chkm_locked_account', __( 'This account is locked. Please contact the organization.', 'checkmate-checkin' ) );
		}
		if ( 'unverified' === $hold ) {
			remove_action( 'wp_login_failed', 'chkm_count_signin_failure' );
			return new WP_Error( 'chkm_unverified', __( 'Please confirm your email first: open the link we sent you.', 'checkmate-checkin' ) );
		}
		if ( 'pending' === $hold ) {
			remove_action( 'wp_login_failed', 'chkm_count_signin_failure' );
			return new WP_Error( 'chkm_pending', __( 'Your account is waiting for approval. You will get an email when it is approved.', 'checkmate-checkin' ) );
		}
	}
	return $user;
}

// ---------------------------------------------------------------------------
// Sign-up, verification and approval
// ---------------------------------------------------------------------------

/**
 * Create an account. Adds the CheckMate Member role.
 *
 * @param array $data first_name, last_name, email, phone, contact_pref,
 *                    password ('' for none: Google or an email code), by
 *                    (how it was made, for the log).
 * @param bool  $verified The email is known to be theirs (Google or invite).
 * @param bool  $pending  The account waits for approval.
 * @return int|WP_Error New user id.
 */
function chkm_create_account( array $data, $verified, $pending ) {
	$email = sanitize_email( $data['email'] ?? '' );
	if ( ! is_email( $email ) ) {
		return new WP_Error( 'email', __( 'Enter a valid email address.', 'checkmate-checkin' ) );
	}
	if ( email_exists( $email ) ) {
		return new WP_Error( 'exists', __( 'That email already has an account. Sign in instead, or reset its password.', 'checkmate-checkin' ) );
	}
	$first    = sanitize_text_field( $data['first_name'] ?? '' );
	$last     = sanitize_text_field( $data['last_name'] ?? '' );
	$password = (string) ( $data['password'] ?? '' );
	$no_pass  = '' === $password;
	$user_id  = wp_insert_user(
		array(
			'user_login'   => chkm_username_from_email( $email, 'username_exists' ),
			'user_email'   => $email,
			'user_pass'    => $no_pass ? wp_generate_password( 32, true, true ) : $password,
			'first_name'   => $first,
			'last_name'    => $last,
			'display_name' => trim( $first . ' ' . $last ) ? trim( $first . ' ' . $last ) : $email,
			// Accounts waiting for approval get the Member role once approved.
			'role'         => $pending ? '' : 'chkm_member',
		)
	);
	if ( is_wp_error( $user_id ) ) {
		return $user_id;
	}
	$phone = chkm_normalize_phone( $data['phone'] ?? '' );
	if ( '' !== $phone ) {
		update_user_meta( $user_id, 'chkm_phone', $phone );
	}
	update_user_meta( $user_id, 'chkm_contact_pref', ( 'text' === ( $data['contact_pref'] ?? '' ) ) ? 'text' : 'email' );
	if ( $no_pass ) {
		update_user_meta( $user_id, 'chkm_no_password', 1 );
	}
	if ( $pending ) {
		update_user_meta( $user_id, 'chkm_pending', 1 );
		chkm_notify_pending_signup( get_userdata( $user_id ) );
	}
	if ( ! $verified ) {
		chkm_send_verification( get_userdata( $user_id ) );
	}
	$by = (string) ( $data['by'] ?? '' );
	chkm_log( 'account_created', null, 'user', $user_id, array( 'by' => '' !== $by ? $by : ( $no_pass ? 'google' : 'password' ) ) );
	if ( $verified ) {
		chkm_link_pending_pickups( get_userdata( $user_id ) );
	}
	return (int) $user_id;
}

/**
 * Email a link that confirms the address. Replaces any earlier link.
 *
 * @param WP_User $user The user.
 */
function chkm_send_verification( $user ) {
	list( $token, $hash ) = chkm_new_token();
	update_user_meta( $user->ID, 'chkm_unverified', $hash . '|' . ( time() + 2 * DAY_IN_SECONDS ) );
	$url = chkm_account_url( array( 'chkm_verify' => $user->ID . '.' . $token ) );
	chkm_mail(
		$user->user_email,
		/* translators: %s: site name */
		sprintf( __( '[%s] Confirm your email', 'checkmate-checkin' ), get_bloginfo( 'name' ) ),
		/* translators: 1: name, 2: link */
		sprintf( __( "Hi %1\$s,\n\nOpen this link to confirm your email and finish setting up your account:\n\n%2\$s\n\nThe link works for 2 days. If you did not sign up, ignore this email.", 'checkmate-checkin' ), $user->display_name, $url )
	);
}

/**
 * Check an email confirmation link.
 *
 * @param string $value user_id.token from the link.
 * @return WP_User|null The user, now confirmed.
 */
function chkm_verify_email( $value ) {
	$parts = explode( '.', (string) $value, 2 );
	if ( 2 !== count( $parts ) ) {
		return null;
	}
	$user  = get_userdata( absint( $parts[0] ) );
	$saved = $user ? (string) get_user_meta( $user->ID, 'chkm_unverified', true ) : '';
	if ( '' === $saved ) {
		return null;
	}
	list( $hash, $expires ) = array_pad( explode( '|', $saved, 2 ), 2, 0 );
	if ( (int) $expires < time() || ! hash_equals( $hash, hash( 'sha256', $parts[1] ) ) ) {
		return null;
	}
	delete_user_meta( $user->ID, 'chkm_unverified' );
	chkm_log( 'email_verified', null, 'user', $user->ID );
	chkm_link_pending_pickups( $user );
	return $user;
}

/**
 * Confirm an account's email because its owner just proved they read that
 * mailbox some other way than the account's own confirmation link (an emailed
 * code, or Google).
 *
 * An unconfirmed account may have been made by someone else with this email
 * and a password of their choosing, waiting for the real owner to sign in. So
 * its password is replaced by one nobody knows and every device is signed out:
 * the owner signs in by code or Google, or sets a password on the account page.
 * Does nothing to an account that is already confirmed.
 *
 * @param WP_User $user The user.
 * @param string  $via  How the email was proved: 'code' or 'google'.
 * @return bool Whether the account was unconfirmed until now.
 */
function chkm_confirm_email_by_proof( $user, $via ) {
	if ( ! $user || ! get_user_meta( $user->ID, 'chkm_unverified', true ) ) {
		return false;
	}
	$had_password = ! get_user_meta( $user->ID, 'chkm_no_password', true );
	if ( $had_password ) {
		wp_set_password( wp_generate_password( 32, true, true ), $user->ID );
		update_user_meta( $user->ID, 'chkm_no_password', 1 );
	}
	WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
	delete_user_meta( $user->ID, 'chkm_unverified' );
	chkm_log(
		'email_verified',
		null,
		'user',
		$user->ID,
		array(
			'via'              => $via,
			'password_cleared' => $had_password ? 1 : 0,
		)
	);
	chkm_link_pending_pickups( $user );
	return true;
}

/**
 * Accounts waiting for approval.
 *
 * @return WP_User[]
 */
function chkm_pending_accounts() {
	return get_users(
		array(
			'meta_key' => 'chkm_pending', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small list of new accounts.
			'orderby'  => 'registered',
			'order'    => 'ASC',
		)
	);
}

/**
 * Tell the site's admin email that an account waits for approval.
 *
 * @param WP_User $user The new account.
 */
function chkm_notify_pending_signup( $user ) {
	$to = (string) get_option( 'admin_email' );
	if ( ! is_email( $to ) ) {
		return;
	}
	chkm_mail(
		$to,
		/* translators: %s: person */
		sprintf( __( 'New CheckMate account waiting for approval: %s', 'checkmate-checkin' ), $user->display_name ),
		/* translators: 1: person, 2: email, 3: link */
		sprintf(
			__( "%1\$s (%2\$s) created an account. Approve or decline it in the CheckMate app under Users:\n\n%3\$s", 'checkmate-checkin' ),
			$user->display_name,
			$user->user_email,
			chkm_with_pass(
				chkm_app_url(
					array(
						's'      => 'users',
						'filter' => 'pending',
					)
				)
			)
		)
	);
}

/**
 * Approve an account that waits for approval.
 *
 * @param int $user_id User id.
 * @return bool
 */
function chkm_approve_account( $user_id ) {
	$user = get_userdata( $user_id );
	if ( ! $user || ! get_user_meta( $user_id, 'chkm_pending', true ) ) {
		return false;
	}
	delete_user_meta( $user_id, 'chkm_pending' );
	if ( ! $user->roles ) {
		$user->set_role( 'chkm_member' );
	}
	chkm_log( 'account_approved', null, 'user', $user_id );
	chkm_mail(
		$user->user_email,
		/* translators: %s: site name */
		sprintf( __( '[%s] Your account is approved', 'checkmate-checkin' ), get_bloginfo( 'name' ) ),
		/* translators: %s: link */
		sprintf( __( "Your account is approved. Sign in here:\n\n%s", 'checkmate-checkin' ), chkm_with_pass( chkm_account_url() ) )
	);
	return true;
}

/**
 * Someone tried to create an account with an email that already has one:
 * tell the owner, at most once every 15 minutes, instead of telling the
 * visitor that the email is taken.
 *
 * @param WP_User|false $user The account with that email.
 */
function chkm_notify_signup_for_existing( $user ) {
	if ( ! $user || get_transient( 'chkm_dup_' . $user->ID ) ) {
		return;
	}
	set_transient( 'chkm_dup_' . $user->ID, 1, 15 * MINUTE_IN_SECONDS );
	chkm_mail(
		$user->user_email,
		/* translators: %s: site name */
		sprintf( __( '[%s] You already have an account', 'checkmate-checkin' ), get_bloginfo( 'name' ) ),
		/* translators: 1: name, 2: sign-in link, 3: reset password link */
		sprintf( __( "Hi %1\$s,\n\nSomeone tried to create a new account with this email address, but you already have one. If it was you, sign in here:\n\n%2\$s\n\nForgot your password? Reset it here:\n\n%3\$s\n\nIf it was not you, ignore this email: nothing changes.", 'checkmate-checkin' ), $user->display_name, chkm_with_pass( chkm_account_url() ), wp_lostpassword_url() )
	);
}

// ---------------------------------------------------------------------------
// Invites
// ---------------------------------------------------------------------------

/**
 * Invite an email address to a role in a workspace and email the link.
 *
 * @param int    $workspace_id Workspace id.
 * @param string $email        Email address.
 * @param string $role_key     Workspace role.
 * @return string|false The invite link, or false.
 */
function chkm_create_invite( $workspace_id, $email, $role_key ) {
	global $wpdb;
	$ws    = chkm_get_workspace( $workspace_id );
	$roles = chkm_get_workspace_roles( $workspace_id );
	$email = sanitize_email( $email );
	if ( ! $ws || ! is_email( $email ) || ! isset( $roles[ $role_key ] ) ) {
		return false;
	}
	list( $token, $hash ) = chkm_new_token();
	$now                  = time();
	$ok                   = $wpdb->insert(
		chkm_table( 'invites' ),
		array(
			'token_hash'   => $hash,
			'email'        => $email,
			'workspace_id' => (int) $ws->id,
			'role_key'     => $role_key,
			'invited_by'   => get_current_user_id() ? get_current_user_id() : null,
			'created_at'   => gmdate( 'Y-m-d H:i:s', $now ),
			'expires_at'   => gmdate( 'Y-m-d H:i:s', $now + 14 * DAY_IN_SECONDS ),
		)
	);
	if ( ! $ok ) {
		return false;
	}
	$url = chkm_account_url( array( 'chkm_invite' => $token ) );
	chkm_log(
		'invite_sent',
		(int) $ws->id,
		'invite',
		(int) $wpdb->insert_id,
		array(
			'email' => $email,
			'role'  => $role_key,
		)
	);
	$from = wp_get_current_user();
	chkm_mail(
		$email,
		/* translators: 1: workspace, 2: site name */
		sprintf( __( 'You are invited to %1$s at %2$s', 'checkmate-checkin' ), $ws->name, get_bloginfo( 'name' ) ),
		sprintf(
			/* translators: 1: person, 2: workspace, 3: role, 4: link */
			__( "%1\$s invited you to %2\$s as %3\$s. Open this link to sign in or create your account and join:\n\n%4\$s\n\nThe link works for 14 days.", 'checkmate-checkin' ),
			$from->exists() ? $from->display_name : get_bloginfo( 'name' ),
			$ws->name,
			$roles[ $role_key ]->label,
			$url
		)
	);
	return $url;
}

/**
 * A usable invite (not accepted, not expired, its workspace or household
 * still there).
 *
 * @param string $token Token from the link.
 * @return object|null Invite row.
 */
function chkm_get_invite( $token ) {
	global $wpdb;
	$token = (string) $token;
	if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ) {
		return null;
	}
	$table = chkm_table( 'invites' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE token_hash = %s", hash( 'sha256', $token ) ) );
	if ( ! $row || $row->accepted_at || strtotime( $row->expires_at . ' UTC' ) < time() ) {
		return null;
	}
	if ( ! empty( $row->household_id ) ) {
		return chkm_household_invite_usable( $row ) ? $row : null;
	}
	$ws = chkm_get_workspace( (int) $row->workspace_id );
	return $ws && ! chkm_workspace_is_closed( $ws ) && isset( chkm_get_workspace_roles( $ws->id )[ $row->role_key ] ) ? $row : null;
}

/**
 * Accept an invite for a user: they get the role in the workspace.
 *
 * @param object $invite  Invite row.
 * @param int    $user_id User id.
 * @return bool
 */
function chkm_accept_invite( $invite, $user_id ) {
	global $wpdb;
	$claimed = $wpdb->update(
		chkm_table( 'invites' ),
		array(
			'accepted_by' => absint( $user_id ),
			'accepted_at' => current_time( 'mysql', true ),
		),
		array(
			'id'          => (int) $invite->id,
			'accepted_at' => null,
		)
	);
	if ( ! $claimed ) {
		return false;
	}
	chkm_log( 'invite_accepted', (int) $invite->workspace_id, 'user', $user_id, array( 'role' => $invite->role_key ) );
	return chkm_set_workspace_role( (int) $invite->workspace_id, absint( $user_id ), $invite->role_key );
}

/**
 * Invites of a workspace that are still open.
 *
 * @param int $workspace_id Workspace id.
 * @return object[]
 */
function chkm_get_open_invites( $workspace_id ) {
	global $wpdb;
	$table = chkm_table( 'invites' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE workspace_id = %d AND accepted_at IS NULL AND expires_at > %s ORDER BY created_at DESC", absint( $workspace_id ), current_time( 'mysql', true ) ) );
}

/**
 * Withdraw an open invite.
 *
 * @param int $workspace_id Workspace id.
 * @param int $invite_id    Invite id.
 * @return bool
 */
function chkm_revoke_invite( $workspace_id, $invite_id ) {
	global $wpdb;
	$ok = (bool) $wpdb->delete(
		chkm_table( 'invites' ),
		array(
			'id'           => absint( $invite_id ),
			'workspace_id' => absint( $workspace_id ),
		)
	);
	if ( $ok ) {
		chkm_log( 'invite_revoked', $workspace_id, 'invite', $invite_id );
	}
	return $ok;
}

// ---------------------------------------------------------------------------
// Google
// ---------------------------------------------------------------------------

/**
 * Ask Google who signed in: exchange the code, then read the profile.
 *
 * @param string $code     Authorization code.
 * @param string $verifier PKCE code verifier.
 * @return array|WP_Error sub, email, email_verified, given_name, family_name, hd.
 */
function chkm_google_profile( $code, $verifier ) {
	$s     = chkm_get_signin_settings();
	$reply = wp_remote_post(
		CHKM_GOOGLE_TOKEN_URL,
		array(
			'timeout' => 15,
			'body'    => array(
				'code'          => $code,
				'client_id'     => $s['google_client_id'],
				'client_secret' => $s['google_client_secret'],
				'redirect_uri'  => chkm_google_redirect_uri(),
				'grant_type'    => 'authorization_code',
				'code_verifier' => $verifier,
			),
		)
	);
	$token = is_wp_error( $reply ) ? null : json_decode( (string) wp_remote_retrieve_body( $reply ), true );
	if ( empty( $token['access_token'] ) ) {
		return new WP_Error( 'google', __( 'Google did not confirm the sign-in. Please try again.', 'checkmate-checkin' ) );
	}
	$reply   = wp_remote_get(
		CHKM_GOOGLE_USERINFO_URL,
		array(
			'timeout' => 15,
			'headers' => array( 'Authorization' => 'Bearer ' . $token['access_token'] ),
		)
	);
	$profile = is_wp_error( $reply ) ? null : json_decode( (string) wp_remote_retrieve_body( $reply ), true );
	if ( empty( $profile['sub'] ) || empty( $profile['email'] ) ) {
		return new WP_Error( 'google', __( 'Google did not share your email address. Please try again.', 'checkmate-checkin' ) );
	}
	return array(
		'sub'            => preg_replace( '/[^0-9A-Za-z]/', '', (string) $profile['sub'] ),
		'email'          => sanitize_email( (string) $profile['email'] ),
		'email_verified' => true === $profile['email_verified'] || 'true' === $profile['email_verified'],
		'given_name'     => sanitize_text_field( (string) ( $profile['given_name'] ?? '' ) ),
		'family_name'    => sanitize_text_field( (string) ( $profile['family_name'] ?? '' ) ),
		'hd'             => strtolower( preg_replace( '/[^A-Za-z0-9.\-]/', '', (string) ( $profile['hd'] ?? '' ) ) ),
	);
}

/**
 * Whether the Nextend Social Login plugin offers Google, for sites that use it
 * instead of CheckMate's own Google sign-in.
 *
 * @return bool
 */
function chkm_nextend_google() {
	return ! chkm_google_ready() && class_exists( 'NextendSocialLogin' );
}
