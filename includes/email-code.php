<?php
/**
 * Email-first sign-up and sign-in: type your email, enter the 6-digit code
 * we email you (or tap the link in that email), and you are in. No password
 * needed. The same code signs in people who already have an account, so the
 * page never says whether an email has one.
 *
 * A "flow" is one try: a random token kept in the address bar, with the
 * email, the name typed and the hash of the code saved in a transient. The
 * code works for 15 minutes and 5 tries.
 *
 * New accounts are created only once the email is confirmed, so they get the
 * CheckMate Member role at once (open sign-ups), or wait for approval
 * without a role ("Needs approval"): they can still sign in and check their
 * own household in to activities open to everyone.
 *
 * Accounts that can edit the website (edit_posts) never sign in by code:
 * they keep their password (and any two-step check another plugin adds).
 * Their email says so, and the visitor sees the same screen as anyone else.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How long a code works. */
define( 'CHKM_EMAIL_CODE_TTL', 15 * MINUTE_IN_SECONDS );

/** Wrong codes allowed before the flow stops. */
define( 'CHKM_EMAIL_CODE_TRIES', 5 );

/** Codes sent to one email address per 15 minutes. */
define( 'CHKM_EMAIL_CODE_PER_EMAIL', 3 );

/** Codes asked for from one network per hour (a church's Wi-Fi is shared by many families). */
define( 'CHKM_EMAIL_CODE_PER_IP', 40 );

// ---------------------------------------------------------------------------
// Pure helpers
// ---------------------------------------------------------------------------

/**
 * A new 6-digit code.
 *
 * @return string
 */
function chkm_email_code_generate() {
	return str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
}

/**
 * Keep only the digits of a typed code ("123 456" works).
 *
 * @param mixed $typed Typed code.
 * @return string
 */
function chkm_email_code_clean( $typed ) {
	return substr( preg_replace( '/\D/', '', (string) $typed ), 0, 6 );
}

/**
 * Check a typed code against a saved flow.
 *
 * @param array  $flow  Saved flow: code_hash, expires, tries.
 * @param string $typed Typed code, digits only.
 * @param int    $now   Current time.
 * @return string ok, wrong, expired or locked.
 */
function chkm_email_code_decision( array $flow, $typed, $now ) {
	if ( (int) ( $flow['expires'] ?? 0 ) < $now ) {
		return 'expired';
	}
	if ( (int) ( $flow['tries'] ?? 0 ) >= CHKM_EMAIL_CODE_TRIES ) {
		return 'locked';
	}
	$hash = (string) ( $flow['code_hash'] ?? '' );
	if ( '' === $hash || 6 !== strlen( (string) $typed ) || ! hash_equals( $hash, hash( 'sha256', (string) $typed ) ) ) {
		return 'wrong';
	}
	return 'ok';
}

/**
 * What happens once an email is confirmed.
 *
 * @param bool   $has_account   The email has an account.
 * @param bool   $code_allowed  That account may sign in by code.
 * @param bool   $has_name      A first name was typed.
 * @param string $signup_mode   open, approval or invite.
 * @param bool   $invite_fits   An invite for this email came with the flow.
 * @return string signin, password_only, need_name, closed or create.
 */
function chkm_email_code_outcome( $has_account, $code_allowed, $has_name, $signup_mode, $invite_fits ) {
	if ( $has_account ) {
		return $code_allowed ? 'signin' : 'password_only';
	}
	if ( ! chkm_signup_allowed( $signup_mode, $invite_fits ) ) {
		return 'closed';
	}
	return $has_name ? 'create' : 'need_name';
}

// ---------------------------------------------------------------------------
// Flows
// ---------------------------------------------------------------------------

/**
 * Whether this account may sign in with an emailed code.
 *
 * @param WP_User $user The account.
 * @return bool
 */
function chkm_code_signin_allowed( $user ) {
	$allowed = ! user_can( $user, 'edit_posts' ) && ! user_can( $user, 'manage_options' );
	/**
	 * Filters whether an account may sign in with a code sent to its email.
	 *
	 * @param bool    $allowed False for accounts that can edit the website.
	 * @param WP_User $user    The account.
	 */
	return (bool) apply_filters( 'chkm_code_signin_allowed', $allowed, $user );
}

/**
 * Transient key of a flow.
 *
 * @param string $token Flow token.
 * @return string
 */
function chkm_email_code_key( $token ) {
	return 'chkm_ec_' . substr( hash( 'sha256', (string) $token ), 0, 40 );
}

/**
 * A saved flow, or null.
 *
 * @param string $token Flow token.
 * @return array|null
 */
function chkm_email_code_get( $token ) {
	$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
	if ( strlen( $token ) < 20 ) {
		return null;
	}
	$flow = get_transient( chkm_email_code_key( $token ) );
	return is_array( $flow ) ? $flow : null;
}

/**
 * Save a flow.
 *
 * @param string $token Flow token.
 * @param array  $flow  Flow.
 */
function chkm_email_code_put( $token, array $flow ) {
	set_transient( chkm_email_code_key( $token ), $flow, HOUR_IN_SECONDS );
}

/**
 * Start a flow and email the code. Always returns a token, even when nothing
 * is sent (too many codes for that email), so the screen never differs.
 *
 * @param array $data email, first_name, last_name, redirect, invite.
 * @return string Flow token.
 */
function chkm_email_code_start( array $data ) {
	$email    = strtolower( sanitize_email( (string) ( $data['email'] ?? '' ) ) );
	$token    = wp_generate_password( 32, false, false );
	$code     = chkm_email_code_generate();
	$user     = get_user_by( 'email', $email );
	$flow     = array(
		'email'      => $email,
		'first_name' => mb_substr( sanitize_text_field( (string) ( $data['first_name'] ?? '' ) ), 0, 100 ),
		'last_name'  => mb_substr( sanitize_text_field( (string) ( $data['last_name'] ?? '' ) ), 0, 100 ),
		'redirect'   => (string) ( $data['redirect'] ?? '' ),
		'invite'     => preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $data['invite'] ?? '' ) ),
		'code_hash'  => hash( 'sha256', $code ),
		'expires'    => time() + CHKM_EMAIL_CODE_TTL,
		'tries'      => 0,
		'verified'   => false,
	);
	$sent_key = 'chkm_ecm_' . md5( $email . wp_salt( 'nonce' ) );
	$sent     = (int) get_transient( $sent_key );
	if ( $sent >= CHKM_EMAIL_CODE_PER_EMAIL ) {
		$flow['code_hash'] = ''; // Nothing sent, so no code can match.
		chkm_email_code_put( $token, $flow );
		return $token;
	}
	set_transient( $sent_key, $sent + 1, 15 * MINUTE_IN_SECONDS );
	$site = get_bloginfo( 'name' );
	if ( $user && ! chkm_code_signin_allowed( $user ) ) {
		$flow['code_hash'] = '';
		chkm_mail(
			$email,
			/* translators: %s: site name */
			sprintf( __( '[%s] Sign in with your password', 'checkmate-checkin' ), $site ),
			/* translators: 1: sign-in link, 2: reset password link */
			sprintf( __( "Someone asked for a sign-in code for this email address. This account can change the website, so it signs in with its password only:\n\n%1\$s\n\nForgot your password? Reset it here:\n\n%2\$s\n\nIf it was not you, ignore this email: nothing changes.", 'checkmate-checkin' ), chkm_with_pass( chkm_account_url( array( 'view' => 'signin' ) ) ), wp_lostpassword_url() )
		);
	} else {
		$link = chkm_with_pass(
			chkm_account_url(
				array(
					'chkm_ec'   => $token,
					'chkm_code' => $code,
				)
			)
		);
		chkm_mail(
			$email,
			/* translators: 1: code, 2: site name */
			sprintf( __( '%1$s is your %2$s code', 'checkmate-checkin' ), $code, $site ),
			/* translators: 1: code, 2: link, 3: minutes */
			sprintf( __( "Your code is:\n\n%1\$s\n\nType it on the page where you asked for it, or open this link:\n\n%2\$s\n\nThe code works for %3\$d minutes. If you did not ask for it, ignore this email: nothing changes.", 'checkmate-checkin' ), $code, $link, (int) ( CHKM_EMAIL_CODE_TTL / 60 ) )
		);
	}
	chkm_email_code_put( $token, $flow );
	return $token;
}

/**
 * Check a typed code. Counts wrong tries.
 *
 * @param string $token Flow token.
 * @param string $typed Typed code.
 * @return string ok, wrong, expired, locked or gone.
 */
function chkm_email_code_check( $token, $typed ) {
	$flow = chkm_email_code_get( $token );
	if ( ! $flow ) {
		return 'gone';
	}
	if ( ! empty( $flow['verified'] ) ) {
		return 'ok';
	}
	$decision = chkm_email_code_decision( $flow, chkm_email_code_clean( $typed ), time() );
	if ( 'wrong' === $decision ) {
		++$flow['tries'];
		if ( $flow['tries'] >= CHKM_EMAIL_CODE_TRIES ) {
			$decision = 'locked';
		}
	}
	if ( 'ok' === $decision ) {
		$flow['verified']  = true;
		$flow['code_hash'] = '';
	}
	chkm_email_code_put( $token, $flow );
	return $decision;
}

/**
 * The email is confirmed: sign in, or create the account and sign in.
 *
 * @param string $token Flow token (verified).
 * @return array{0: string, 1: int} Outcome (see chkm_email_code_outcome(),
 *                                  or bad), and the user id when signed in.
 */
function chkm_email_code_complete( $token ) {
	$flow = chkm_email_code_get( $token );
	if ( ! $flow || empty( $flow['verified'] ) ) {
		return array( 'bad', 0 );
	}
	$user        = get_user_by( 'email', $flow['email'] );
	$invite      = '' !== $flow['invite'] ? chkm_get_invite( $flow['invite'] ) : null;
	$invite_fits = $invite && 0 === strcasecmp( (string) $invite->email, $flow['email'] );
	$mode        = chkm_get_signin_settings()['signup_mode'];
	$outcome     = chkm_email_code_outcome( (bool) $user, $user ? chkm_code_signin_allowed( $user ) : false, '' !== trim( $flow['first_name'] ), $mode, $invite_fits );

	if ( 'signin' === $outcome ) {
		delete_transient( chkm_email_code_key( $token ) );
		// They just proved the address is theirs. An unconfirmed account's password may be someone else's.
		chkm_confirm_email_by_proof( $user, 'code' );
		if ( get_user_meta( $user->ID, 'chkm_pending', true ) && array( 'chkm_member' ) === array_values( $user->roles ) ) {
			$user->set_role( '' ); // Made before approvals held the role back: it comes with the approval.
		}
		chkm_log( 'signed_in_by_code', null, 'user', $user->ID );
		chkm_sign_user_in( $user, true, '' !== $flow['invite'] ? chkm_account_url( array( 'chkm_invite' => $flow['invite'] ) ) : chkm_safe_return( $flow['redirect'] ) );
		return array( 'signin', (int) $user->ID );
	}
	if ( 'create' !== $outcome ) {
		return array( $outcome, 0 );
	}
	$user_id = chkm_create_account(
		array(
			'first_name' => $flow['first_name'],
			'last_name'  => $flow['last_name'],
			'email'      => $flow['email'],
			'password'   => '',
			'by'         => 'email_code',
		),
		true,
		'approval' === $mode && ! $invite_fits
	);
	if ( is_wp_error( $user_id ) ) {
		return array( 'bad', 0 );
	}
	delete_transient( chkm_email_code_key( $token ) );
	chkm_sign_user_in( get_userdata( $user_id ) );
	return array( 'create', (int) $user_id );
}

/**
 * Save the name typed on the "What's your name?" step.
 *
 * @param string $token Flow token.
 * @param string $first First name.
 * @param string $last  Last name.
 * @return bool
 */
function chkm_email_code_set_name( $token, $first, $last ) {
	$flow = chkm_email_code_get( $token );
	if ( ! $flow || empty( $flow['verified'] ) ) {
		return false;
	}
	$flow['first_name'] = mb_substr( sanitize_text_field( (string) $first ), 0, 100 );
	$flow['last_name']  = mb_substr( sanitize_text_field( (string) $last ), 0, 100 );
	chkm_email_code_put( $token, $flow );
	return '' !== trim( $flow['first_name'] );
}
