<?php
/**
 * The account page at /checkmate/account/ (and the [checkmate_account]
 * shortcode): sign in, create an account, Continue with Google, confirm an
 * email, link Google to an existing account, accept a workspace invite, and,
 * once signed in, contact details, password, linked sign-ins and what the
 * person can open.
 *
 * Forms post to admin-post.php?action=chkm_account with an "op"; each
 * handler redirects back to the account page with a message key (chkm_msg).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ---------------------------------------------------------------------------
// Routes
// ---------------------------------------------------------------------------

add_action( 'init', 'chkm_register_account_rewrite' );
/** Route /checkmate/account/ and /checkmate/google/. */
function chkm_register_account_rewrite() {
	add_rewrite_rule( '^' . CHKM_URL_BASE . '/account/?$', 'index.php?chkm_account=main', 'top' );
	add_rewrite_rule( '^' . CHKM_URL_BASE . '/google/?$', 'index.php?chkm_account=google', 'top' );
}

add_filter( 'query_vars', 'chkm_account_query_vars' );
/**
 * Let WordPress read chkm_account.
 *
 * @param string[] $vars Public query vars.
 * @return string[]
 */
function chkm_account_query_vars( $vars ) {
	$vars[] = 'chkm_account';
	return $vars;
}

add_action( 'template_redirect', 'chkm_maybe_render_account_page', 0 );
/** Serve the account page, the Google callback and email links. */
function chkm_maybe_render_account_page() {
	$which = (string) get_query_var( 'chkm_account' );
	if ( 'google' === $which ) {
		chkm_bounce_google_return();
		exit;
	}
	if ( 'main' !== $which ) {
		return;
	}
	if ( ! chkm_access_gate( true ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- links from emails carry their own single-use tokens.
	if ( isset( $_GET['chkm_verify'] ) ) {
		chkm_handle_verify_link( sanitize_text_field( wp_unslash( $_GET['chkm_verify'] ) ) );
	}
	if ( isset( $_GET['chkm_link_ok'] ) ) {
		chkm_handle_link_email_confirm( sanitize_text_field( wp_unslash( $_GET['chkm_link_ok'] ) ) );
	}
	if ( isset( $_GET['chkm_ec'], $_GET['chkm_code'] ) ) {
		chkm_account_code_finish( sanitize_text_field( wp_unslash( $_GET['chkm_ec'] ) ), sanitize_text_field( wp_unslash( $_GET['chkm_code'] ) ) );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow', true );
	header( 'Referrer-Policy: no-referrer', true );
	chkm_frame_headers();
	status_header( 200 );
	include CHKM_DIR . 'templates/account-page.php';
	exit;
}

add_shortcode( 'checkmate_account', 'chkm_account_shortcode' );
/**
 * [checkmate_account]: the account screens on any page.
 *
 * @return string
 */
function chkm_account_shortcode() {
	if ( ! chkm_visitor_has_access() ) {
		return ''; // "QR codes only": nothing to see here without a QR code or link.
	}
	wp_enqueue_style( 'chkm-register', CHKM_URL . 'assets/register.css', array(), CHKM_VERSION );
	wp_enqueue_style( 'chkm-account', CHKM_URL . 'assets/account.css', array( 'chkm-register' ), CHKM_VERSION );
	chkm_enqueue_ui_css();
	ob_start();
	echo '<div class="chkm-embed">';
	chkm_render_account();
	echo '</div>';
	return (string) ob_get_clean();
}

// ---------------------------------------------------------------------------
// Messages and redirects
// ---------------------------------------------------------------------------

/**
 * Message texts by key, and whether each is good news.
 *
 * @return array<string, array{0: bool, 1: string}>
 */
function chkm_account_messages() {
	return array(
		'bad_login'           => array( false, __( 'That username or email and password do not match.', 'checkmate-checkin' ) ),
		'chkm_locked'         => array( false, __( 'Too many wrong passwords. Try again in 15 minutes, or reset your password.', 'checkmate-checkin' ) ),
		'chkm_unverified'     => array( false, __( 'Please confirm your email first: open the link we sent you. You can have it sent again below.', 'checkmate-checkin' ) ),
		'chkm_locked_account' => array( false, __( 'This account is locked. Please contact the organization.', 'checkmate-checkin' ) ),
		'chkm_pending'        => array( false, __( 'Your account is waiting for approval. You will get an email when it is approved.', 'checkmate-checkin' ) ),
		'check_email'         => array( true, __( 'Almost done: we sent you an email. Open its link to confirm your address.', 'checkmate-checkin' ) ),
		'pending'             => array( true, __( 'Thanks! Your account waits for approval. You will get an email when it is approved.', 'checkmate-checkin' ) ),
		'verified'            => array( true, __( 'Your email is confirmed. Welcome!', 'checkmate-checkin' ) ),
		'bad_link'            => array( false, __( 'That link is not valid any more. Sign in, or ask for a new one.', 'checkmate-checkin' ) ),
		'resent'              => array( true, __( 'If that email has an account waiting to be confirmed, a new link is on its way.', 'checkmate-checkin' ) ),
		'google_no_account'   => array( false, __( 'No account here uses that Google address yet. To make one, scan a CheckMate sign-up QR code or open the link you were sent.', 'checkmate-checkin' ) ),
		'signup_closed'       => array( false, __( 'New accounts need an invite on this site. Ask the person who runs your group.', 'checkmate-checkin' ) ),
		'too_many'            => array( false, __( 'Too many tries from here. Please wait a while and try again.', 'checkmate-checkin' ) ),
		'saved'               => array( true, __( 'Saved.', 'checkmate-checkin' ) ),
		'password_set'        => array( true, __( 'Your password is set. You can sign in with it or with Google.', 'checkmate-checkin' ) ),
		'password_changed'    => array( true, __( 'Your password is changed.', 'checkmate-checkin' ) ),
		'bad_password'        => array( false, __( 'Your current password is not right.', 'checkmate-checkin' ) ),
		'short_password'      => array( false, chkm_password_problem( '' ) ),
		'google_linked'       => array( true, __( 'Google is linked. You can sign in either way now.', 'checkmate-checkin' ) ),
		'google_unlinked'     => array( true, __( 'Google is unlinked.', 'checkmate-checkin' ) ),
		'cannot_unlink'       => array( false, __( 'Set a password first, so you still have a way to sign in.', 'checkmate-checkin' ) ),
		'google_conflict'     => array( false, __( 'That Google account is already linked to another account here.', 'checkmate-checkin' ) ),
		'google_failed'       => array( false, __( 'Signing in with Google did not finish. Please try again.', 'checkmate-checkin' ) ),
		'google_unverified'   => array( false, __( 'Google has not confirmed that email address, so it cannot be used here.', 'checkmate-checkin' ) ),
		'google_off'          => array( false, __( 'Google sign-in is not set up on this site.', 'checkmate-checkin' ) ),
		'link_email_sent'     => array( true, __( 'We sent a link to the email of that account. Open it to link Google and sign in.', 'checkmate-checkin' ) ),
		'invite_accepted'     => array( true, __( 'You joined the workspace.', 'checkmate-checkin' ) ),
		'home_shared'         => array( true, __( 'Done: the children are now also in your household. Check them in and out from the app with your own contact details and pickup list.', 'checkmate-checkin' ) ),
		'household_joined'    => array( true, __( 'You joined the household. You can now check the children in and out and edit the household.', 'checkmate-checkin' ) ),
		'wrong_email'         => array( false, __( 'This invite was sent to a different email address. Sign in with that address, or ask for an invite to the address you use here.', 'checkmate-checkin' ) ),
		'has_household'       => array( false, __( 'You already keep a household with people in it, so you can\'t join another. Ask a CheckMate admin to combine the two households.', 'checkmate-checkin' ) ),
		'bad_invite'          => array( false, __( 'That invite is not valid any more. Ask for a new one.', 'checkmate-checkin' ) ),
		'signed_out'          => array( true, __( 'You are signed out.', 'checkmate-checkin' ) ),
		'spam_check'          => array( false, __( 'Please complete the "I am human" check, then try again.', 'checkmate-checkin' ) ),
		'code_wrong'          => array( false, __( 'That code is not right. Check the latest email from us and try again.', 'checkmate-checkin' ) ),
		'code_gone'           => array( false, __( 'That code has run out. Type your email again for a new one.', 'checkmate-checkin' ) ),
		'code_locked'         => array( false, __( 'Too many wrong codes. Type your email again for a new one.', 'checkmate-checkin' ) ),
		'code_password'       => array( false, __( 'This account signs in with its password. Use Sign in with a password below.', 'checkmate-checkin' ) ),
		'welcome'             => array( true, __( 'Welcome! Your account is ready. You can add a password or link Google below whenever you like.', 'checkmate-checkin' ) ),
		'welcome_pending'     => array( true, __( 'Welcome! Your email is confirmed. You can check your household in now; the rest of your membership waits for approval, and you will get an email.', 'checkmate-checkin' ) ),
		'need_name'           => array( false, __( 'Enter your first name.', 'checkmate-checkin' ) ),
		'two_step_wrong'      => array( false, __( 'That code is not right. Type the code your app shows now; it changes every 30 seconds.', 'checkmate-checkin' ) ),
		'two_step_gone'       => array( false, __( 'That sign-in took too long. Please sign in again.', 'checkmate-checkin' ) ),
		'two_step_locked'     => array( false, __( 'Too many wrong codes. Please sign in again.', 'checkmate-checkin' ) ),
		'two_step_set_up'     => array( true, __( 'Two-step sign-in is on. Save your backup codes below.', 'checkmate-checkin' ) ),
		'two_step_codes'      => array( true, __( 'New backup codes are ready below. The old ones no longer work.', 'checkmate-checkin' ) ),
		'two_step_off'        => array( true, __( 'Two-step sign-in is off.', 'checkmate-checkin' ) ),
		'two_step_required'   => array( false, __( 'Your role here needs two-step sign-in, so it stays on.', 'checkmate-checkin' ) ),
		'two_step_backup_used' => array( true, __( 'You signed in with a backup code, which now no longer works. Make new backup codes below when you run low.', 'checkmate-checkin' ) ),
		'google_two_step'     => array( false, __( 'This account can change the website, and this site uses a two-step sign-in plugin that Google sign-in would skip. Sign in with your password, or turn on two-step sign-in on your account page to use Google.', 'checkmate-checkin' ) ),
	);
}

/**
 * Back to the account page with a message.
 *
 * @param string $msg  Message key.
 * @param array  $args More query args.
 */
function chkm_account_redirect( $msg, array $args = array() ) {
	if ( ! $args && ! chkm_visitor_has_access() ) {
		// "QR codes only" hides the account page from this visitor: tell them on the WordPress login page.
		wp_safe_redirect( add_query_arg( 'chkm_msg', rawurlencode( $msg ), wp_login_url() ) );
		exit;
	}
	wp_safe_redirect( chkm_account_url( array_filter( array_merge( $args, array( 'chkm_msg' => $msg ) ), 'strlen' ) ) );
	exit;
}

/**
 * Keep what someone typed (never passwords) for the form shown after an error.
 *
 * @param array $values Typed values.
 * @return string Key for the chkm_f query arg.
 */
function chkm_keep_typed( array $values ) {
	$key = wp_generate_password( 12, false, false );
	set_transient( 'chkm_af_' . $key, array_map( 'sanitize_text_field', $values ), 10 * MINUTE_IN_SECONDS );
	return $key;
}

/**
 * Values kept by chkm_keep_typed().
 *
 * @return array
 */
function chkm_typed() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$key   = isset( $_GET['chkm_f'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['chkm_f'] ) ) : '';
	$saved = '' !== $key ? get_transient( 'chkm_af_' . $key ) : false;
	return is_array( $saved ) ? $saved : array();
}

/**
 * Count one try of something from this visitor (their account, known device
 * or network; see chkm_rate_identity()); true when over the limit.
 *
 * @param string $what   Bucket name.
 * @param int    $limit  Tries allowed.
 * @param int    $window Seconds.
 * @return bool
 */
function chkm_too_many( $what, $limit, $window ) {
	$who   = chkm_rate_identity();
	$key   = chkm_rate_key( $what, $who['key'] );
	$count = (int) get_transient( $key ) + 1;
	set_transient( $key, $count, $window );
	return $count > chkm_rate_limit_for( $limit, $who['kind'] );
}

// ---------------------------------------------------------------------------
// Form handler
// ---------------------------------------------------------------------------

add_action( 'admin_post_chkm_account', 'chkm_handle_account' );
add_action( 'admin_post_nopriv_chkm_account', 'chkm_handle_account' );
/** Every account form, by "op". */
function chkm_handle_account() {
	check_admin_referer( 'chkm_account' );
	$post   = wp_unslash( $_POST );
	$op     = sanitize_key( $post['op'] ?? '' );
	$return = chkm_safe_return( $post['redirect_to'] ?? '' );
	$keep   = array( 'redirect_to' => chkm_account_url() === $return ? '' : $return );
	$invite = sanitize_text_field( (string) ( $post['invite'] ?? '' ) );
	if ( '' !== $invite ) {
		$keep['chkm_invite'] = $invite;
	}
	$user = wp_get_current_user();
	if ( ! $user->exists() && ! chkm_visitor_has_access() && ! chkm_get_invite( $invite ) ) {
		// "QR codes only": these forms are only on pages this visitor can't open.
		wp_die( esc_html__( 'Unknown request.', 'checkmate-checkin' ), 404 );
	}

	switch ( $op ) {
		case 'signin':
			chkm_account_signin( $post, $keep, $return );
			break;
		case 'resend':
			if ( chkm_too_many( 'resend', 5, HOUR_IN_SECONDS ) ) {
				chkm_account_redirect( 'too_many' );
			}
			$who = get_user_by( 'email', sanitize_email( (string) ( $post['email'] ?? '' ) ) );
			if ( $who && get_user_meta( $who->ID, 'chkm_unverified', true ) && ! get_transient( 'chkm_resent_' . $who->ID ) ) {
				set_transient( 'chkm_resent_' . $who->ID, 1, 5 * MINUTE_IN_SECONDS );
				chkm_send_verification( $who );
			}
			chkm_account_redirect( 'resent', $keep );
			break;
		case 'link_password':
		case 'link_email':
			chkm_account_link_existing( $op, $post );
			break;
		case 'code_start':
			chkm_account_code_start( $post, $keep, $return );
			break;
		case 'code_check':
			chkm_account_code_finish( (string) ( $post['flow'] ?? '' ), (string) ( $post['code'] ?? '' ) );
			break;
		case 'code_name':
			$flow = (string) ( $post['flow'] ?? '' );
			if ( ! chkm_email_code_set_name( $flow, (string) ( $post['first_name'] ?? '' ), (string) ( $post['last_name'] ?? '' ) ) ) {
				chkm_account_redirect( chkm_email_code_get( $flow ) ? 'need_name' : 'code_gone', array( 'chkm_ec' => $flow ) );
			}
			chkm_account_code_finish( $flow, '' );
			break;
		case 'two_step':
			chkm_two_step_finish( (string) ( $post['code'] ?? '' ) );
			break;
	}

	if ( ! $user->exists() ) {
		chkm_account_redirect( 'bad_link', $keep );
	}

	switch ( $op ) {
		case 'save_profile':
			$first = sanitize_text_field( (string) ( $post['first_name'] ?? '' ) );
			$last  = sanitize_text_field( (string) ( $post['last_name'] ?? '' ) );
			wp_update_user(
				array(
					'ID'           => $user->ID,
					'first_name'   => $first,
					'last_name'    => $last,
					'display_name' => trim( $first . ' ' . $last ) ? trim( $first . ' ' . $last ) : $user->display_name,
				)
			);
			update_user_meta( $user->ID, 'chkm_phone', chkm_normalize_phone( $post['phone'] ?? '' ) );
			update_user_meta( $user->ID, 'chkm_contact_pref', ( 'text' === ( $post['contact_pref'] ?? '' ) ) ? 'text' : 'email' );
			chkm_account_redirect( 'saved' );
			break;

		case 'set_password':
		case 'change_password':
			$new = (string) ( $post['new_password'] ?? '' );
			if ( 'change_password' === $op ) {
				if ( chkm_signin_locked( $user->user_login ) ) {
					chkm_account_redirect( 'chkm_locked' );
				}
				if ( ! wp_check_password( (string) ( $post['current_password'] ?? '' ), $user->user_pass, $user->ID ) ) {
					chkm_count_signin_failure( $user->user_login );
					chkm_account_redirect( 'bad_password' );
				}
			} elseif ( ! get_user_meta( $user->ID, 'chkm_no_password', true ) ) {
				chkm_account_redirect( 'bad_link' );
			}
			if ( '' !== chkm_password_problem( $new ) ) {
				chkm_account_redirect( 'short_password' );
			}
			wp_set_password( $new, $user->ID );
			delete_user_meta( $user->ID, 'chkm_no_password' );
			wp_set_auth_cookie( $user->ID, true, is_ssl() );
			chkm_log( 'password_set', null, 'user', $user->ID );
			chkm_account_redirect( 'set_password' === $op ? 'password_set' : 'password_changed' );
			break;

		case 'unlink':
			chkm_account_redirect( chkm_unlink_login( $user->ID, 'google' ) ? 'google_unlinked' : 'cannot_unlink' );
			break;

		case 'two_step_on':
		case 'two_step_off':
		case 'two_step_codes':
			chkm_two_step_account_op( $op, $user, $post );
			break;

		case 'accept_invite':
			$row = chkm_get_invite( $invite );
			if ( ! $row ) {
				chkm_account_redirect( 'bad_invite' );
			}
			chkm_account_redirect( chkm_accept_any_invite( $row, $user->ID ) );
			break;
	}
	wp_die( esc_html__( 'Unknown request.', 'checkmate-checkin' ), 400 );
}

/**
 * Sign in with a username or email and password.
 *
 * @param array  $post   Posted values.
 * @param array  $keep   Query args to keep on errors.
 * @param string $return_url Where to go after.
 */
function chkm_account_signin( array $post, array $keep, $return_url ) {
	$login = sanitize_text_field( (string) ( $post['login'] ?? '' ) );
	// Where to go after a second step, if the account takes one (chkm_two_step_gate()).
	$GLOBALS['chkm_signin_next'] = ! empty( $keep['chkm_invite'] ) ? chkm_account_url( array( 'chkm_invite' => $keep['chkm_invite'] ) ) : $return_url;
	$user                        = wp_signon(
		array(
			'user_login'    => $login,
			'user_password' => (string) ( $post['password'] ?? '' ),
			'remember'      => ! empty( $post['remember'] ),
		),
		is_ssl()
	);
	if ( is_wp_error( $user ) ) {
		$code = $user->get_error_code();
		$msg  = in_array( $code, array( 'chkm_locked', 'chkm_locked_account', 'chkm_unverified', 'chkm_pending' ), true ) ? $code : 'bad_login';
		chkm_account_redirect( $msg, array_merge( $keep, array( 'chkm_f' => chkm_keep_typed( array( 'login' => $login ) ) ) ) );
	}
	if ( ! empty( $keep['chkm_invite'] ) ) {
		wp_safe_redirect( chkm_account_url( array( 'chkm_invite' => $keep['chkm_invite'] ) ) );
		exit;
	}
	wp_safe_redirect( $return_url );
	exit;
}

/**
 * "Email me a code": start a flow and show the code step.
 *
 * @param array  $post   Posted values.
 * @param array  $keep   Query args to keep on errors.
 * @param string $return_url Where to go after.
 */
function chkm_account_code_start( array $post, array $keep, $return_url ) {
	$new   = ! empty( $post['new'] );
	$typed = array(
		'email'      => (string) ( $post['email'] ?? '' ),
		'first_name' => (string) ( $post['first_name'] ?? '' ),
		'last_name'  => (string) ( $post['last_name'] ?? '' ),
	);
	$back  = function ( $msg ) use ( $keep, $typed, $new ) {
		chkm_account_redirect(
			'',
			array_merge(
				$keep,
				array(
					'view'   => $new ? 'signup' : 'signin',
					'chkm_f' => chkm_keep_typed( $typed + array( 'error' => $msg ) ),
				)
			)
		);
	};
	if ( '' !== trim( (string) ( $post['website'] ?? '' ) ) ) {
		chkm_account_redirect( 'bad_link' ); // A bot filled in the hidden field.
	}
	if ( chkm_too_many( 'ecode', CHKM_EMAIL_CODE_PER_IP, HOUR_IN_SECONDS ) ) {
		$back( 'too_many' );
	}
	if ( ! is_email( sanitize_email( $typed['email'] ) ) ) {
		$back( 'bad_email' );
	}
	if ( $new && '' === trim( $typed['first_name'] ) ) {
		$back( 'need_name' );
	}
	if ( $new && ! chkm_turnstile_passed( $post ) ) {
		$back( 'spam_check' );
	}
	$token = chkm_email_code_start(
		$typed + array(
			'redirect' => $return_url,
			'invite'   => $keep['chkm_invite'] ?? '',
		)
	);
	wp_safe_redirect( chkm_account_url( array( 'chkm_ec' => $token ) ) );
	exit;
}

/**
 * Check the code (or, with '', a flow already confirmed), then sign in or
 * create the account and go on to where the person started.
 *
 * @param string $token Flow token.
 * @param string $code  Typed code, or '' when the flow is already confirmed.
 */
function chkm_account_code_finish( $token, $code ) {
	$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
	$flow  = chkm_email_code_get( $token );
	if ( ! $flow ) {
		chkm_account_redirect( 'code_gone' );
	}
	$check = chkm_email_code_check( $token, $code );
	if ( 'ok' !== $check ) {
		$msg = array(
			'wrong'   => 'code_wrong',
			'expired' => 'code_gone',
			'locked'  => 'code_locked',
		);
		chkm_account_redirect( $msg[ $check ] ?? 'code_gone', 'wrong' === $check ? array( 'chkm_ec' => $token ) : array() );
	}
	list( $outcome, $user_id ) = chkm_email_code_complete( $token );
	if ( 'need_name' === $outcome ) {
		chkm_account_redirect( '', array( 'chkm_ec' => $token ) );
	}
	if ( in_array( $outcome, array( 'password_only', 'closed', 'bad' ), true ) ) {
		chkm_account_redirect( 'password_only' === $outcome ? 'code_password' : ( 'closed' === $outcome ? 'signup_closed' : 'code_gone' ) );
	}
	$invite = '' !== $flow['invite'] ? chkm_get_invite( $flow['invite'] ) : null;
	if ( $invite && 'create' === $outcome && 0 === strcasecmp( (string) $invite->email, $flow['email'] ) ) {
		// A new account made from its own invite joins at once, as before.
		chkm_account_redirect( chkm_accept_any_invite( $invite, $user_id ) );
	}
	if ( $invite ) {
		wp_safe_redirect( chkm_account_url( array( 'chkm_invite' => $flow['invite'] ) ) );
		exit;
	}
	$to = chkm_safe_return( $flow['redirect'] );
	if ( 'create' === $outcome && chkm_account_url() === $to ) {
		$to = chkm_account_url( array( 'chkm_msg' => get_user_meta( $user_id, 'chkm_pending', true ) ? 'welcome_pending' : 'welcome' ) );
	}
	wp_safe_redirect( $to );
	exit;
}

/**
 * Link Google to the existing account with the same email: by its password,
 * or by a link sent to that email.
 *
 * @param string $op   link_password or link_email.
 * @param array  $post Posted values.
 */
function chkm_account_link_existing( $op, array $post ) {
	$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $post['link'] ?? '' ) );
	$data  = '' !== $token ? get_transient( 'chkm_gl_' . hash( 'sha256', $token ) ) : false;
	$user  = is_array( $data ) ? get_userdata( (int) $data['user_id'] ) : false;
	if ( ! $user ) {
		chkm_account_redirect( 'bad_link' );
	}
	if ( 'link_email' === $op ) {
		delete_transient( 'chkm_gl_' . hash( 'sha256', $token ) );
		list( $confirm, $hash ) = chkm_new_token();
		set_transient( 'chkm_glc_' . $hash, $data, HOUR_IN_SECONDS );
		chkm_mail(
			$user->user_email,
			/* translators: %s: site name */
			sprintf( __( '[%s] Link your Google account', 'checkmate-checkin' ), get_bloginfo( 'name' ) ),
			/* translators: 1: Google email, 2: link */
			sprintf( __( "Someone asked to sign in to your account with the Google account %1\$s. If it was you, open this link to link them and sign in:\n\n%2\$s\n\nIf it was not you, ignore this email: nothing changes.", 'checkmate-checkin' ), $data['email'], chkm_account_url( array( 'chkm_link_ok' => $confirm ) ) )
		);
		chkm_account_redirect( 'link_email_sent' );
	}
	$check = wp_authenticate( $user->user_login, (string) ( $post['password'] ?? '' ) );
	if ( is_wp_error( $check ) ) {
		$code = $check->get_error_code();
		chkm_account_redirect( in_array( $code, array( 'chkm_locked', 'chkm_locked_account', 'chkm_pending' ), true ) ? $code : 'bad_password', array( 'chkm_link' => $token ) );
	}
	delete_transient( 'chkm_gl_' . hash( 'sha256', $token ) );
	chkm_complete_google_link( $user, $data );
}

/**
 * Tell the account's owner that Google was linked without asking them, since
 * Google proved they read that mailbox: if it was not them, they can act.
 *
 * @param WP_User $user  The user.
 * @param string  $email Google email.
 */
function chkm_notify_google_linked( $user, $email ) {
	chkm_mail(
		$user->user_email,
		/* translators: %s: site name */
		sprintf( __( '[%s] Google sign-in added to your account', 'checkmate-checkin' ), get_bloginfo( 'name' ) ),
		/* translators: 1: Google email, 2: account page link */
		sprintf( __( "You signed in with the Google account %1\$s, so it is now linked to your account and you can sign in with it from now on.\n\nIf this was not you, open your account page, unlink Google and change your password:\n\n%2\$s", 'checkmate-checkin' ), $email, chkm_with_pass( chkm_account_url() ) )
	);
}

/**
 * Link Google to a user who proved the account is theirs, then sign them in.
 *
 * @param WP_User $user The user.
 * @param array   $data Pending link: sub, email, redirect, invite.
 */
function chkm_complete_google_link( $user, array $data ) {
	if ( ! chkm_link_login( $user->ID, 'google', $data['sub'], $data['email'] ) ) {
		chkm_account_redirect( 'google_conflict' );
	}
	if ( chkm_safe_return( $data['redirect'] ?? '' ) === chkm_account_url() ) {
		$data['redirect'] = chkm_account_url( array( 'chkm_msg' => 'google_linked' ) );
	}
	chkm_google_sign_in( $user, $data );
}

/**
 * Sign in someone who came through Google, if their account may sign in.
 *
 * @param WP_User $user The user.
 * @param array   $data email, redirect, invite.
 */
function chkm_google_sign_in( $user, array $data ) {
	if ( 0 === strcasecmp( $user->user_email, (string) $data['email'] ) ) {
		// Google confirmed this address. An unconfirmed account's password may be someone else's.
		if ( ! chkm_confirm_email_by_proof( $user, 'google' ) ) {
			chkm_link_pending_pickups( $user );
		}
	}
	$hold = chkm_account_hold( $user->ID );
	if ( '' !== $hold ) {
		chkm_account_redirect( 'chkm_' . $hold );
	}
	if ( chkm_signin_locked( $user->user_login ) ) {
		chkm_account_redirect( 'chkm_locked' );
	}
	if ( ! chkm_google_signin_allowed( $user ) ) {
		chkm_log( 'google_refused_two_step', null, 'user', $user->ID );
		chkm_account_redirect( 'google_two_step' );
	}
	$next = ! empty( $data['invite'] ) ? chkm_account_url( array( 'chkm_invite' => $data['invite'] ) ) : chkm_safe_return( $data['redirect'] ?? '' );
	chkm_sign_user_in( $user, true, $next );
	if ( ! empty( $data['invite'] ) ) {
		$invite = chkm_get_invite( $data['invite'] );
		if ( $invite ) {
			chkm_account_redirect( chkm_accept_any_invite( $invite, $user->ID ) );
		}
	}
	wp_safe_redirect( chkm_safe_return( $data['redirect'] ?? '' ) );
	exit;
}

/**
 * An email confirmation link was opened.
 *
 * @param string $value user_id.token.
 */
function chkm_handle_verify_link( $value ) {
	$user = chkm_verify_email( $value );
	if ( ! $user ) {
		chkm_account_redirect( 'bad_link' );
	}
	if ( get_user_meta( $user->ID, 'chkm_pending', true ) ) {
		chkm_account_redirect( 'pending' );
	}
	if ( chkm_account_locked( $user->ID ) ) {
		chkm_account_redirect( 'chkm_locked_account' );
	}
	chkm_sign_user_in( $user, true, chkm_account_url( array( 'chkm_msg' => 'verified' ) ) );
	chkm_account_redirect( 'verified' );
}

/**
 * The "link your Google account" email link was opened.
 *
 * @param string $token Token from the link.
 */
function chkm_handle_link_email_confirm( $token ) {
	$key  = 'chkm_glc_' . hash( 'sha256', preg_replace( '/[^A-Za-z0-9]/', '', $token ) );
	$data = get_transient( $key );
	$user = is_array( $data ) ? get_userdata( (int) $data['user_id'] ) : false;
	if ( ! $user ) {
		chkm_account_redirect( 'bad_link' );
	}
	delete_transient( $key );
	chkm_complete_google_link( $user, $data );
}

// ---------------------------------------------------------------------------
// Google
// ---------------------------------------------------------------------------

add_action( 'admin_post_chkm_google', 'chkm_start_google' );
add_action( 'admin_post_nopriv_chkm_google', 'chkm_start_google' );
/**
 * Send the visitor to Google. Signing in needs no nonce (the state cookie
 * ties the answer to this browser); linking to the signed-in account does.
 */
function chkm_start_google() {
	if ( ! chkm_google_ready() ) {
		chkm_account_redirect( 'google_off' );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked below for linking.
	$mode     = isset( $_GET['mode'] ) && 'link' === $_GET['mode'] ? 'link' : 'signin';
	$redirect = isset( $_GET['redirect_to'] ) ? chkm_safe_return( wp_unslash( $_GET['redirect_to'] ) ) : chkm_account_url();
	$invite   = isset( $_GET['invite'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['invite'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( 'link' === $mode ) {
		check_admin_referer( 'chkm_google_link' );
		if ( ! is_user_logged_in() ) {
			chkm_account_redirect( 'bad_link' );
		}
	}
	// "QR codes only": anyone may sign in to an account they have (wp-login.php is
	// public anyway), but only visitors with a pass or an invite may make one.
	$access   = chkm_visitor_has_access() || (bool) chkm_get_invite( $invite );
	$state    = wp_generate_password( 32, false, false );
	$verifier = wp_generate_password( 64, false, false );
	set_transient(
		'chkm_gs_' . $state,
		array(
			'verifier' => $verifier,
			'mode'     => $mode,
			'user_id'  => 'link' === $mode ? get_current_user_id() : 0,
			'redirect' => $redirect,
			'invite'   => $invite,
			'access'   => $access,
		),
		10 * MINUTE_IN_SECONDS
	);
	setcookie( 'chkm_gstate', $state, time() + 10 * MINUTE_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
	wp_redirect( chkm_google_auth_url( chkm_get_signin_settings()['google_client_id'], chkm_google_redirect_uri(), $state, $verifier ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Google's sign-in page.
	exit;
}

/**
 * Google's return address (/checkmate/google/) is a front-end page, and some
 * hosts' page caches stand in front of those: on GoDaddy Managed WordPress
 * people came back from Google and were still signed out, while the emailed
 * code, which signs in on admin-post.php, worked. So the return address only
 * passes Google's answer on to admin-post.php, which hosts never cache, and
 * the sign-in happens there.
 */
function chkm_bounce_google_return() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- passed on as is; chkm_finish_google() checks the state.
	$args = array( 'action' => 'chkm_google_return' );
	foreach ( array( 'state', 'code', 'error' ) as $key ) {
		if ( isset( $_GET[ $key ] ) ) {
			$args[ $key ] = rawurlencode( sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) );
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	nocache_headers();
	if ( ! headers_sent() ) {
		header( 'Referrer-Policy: no-referrer', true );
	}
	wp_safe_redirect( add_query_arg( $args, admin_url( 'admin-post.php' ) ) );
	exit;
}

add_action( 'admin_post_chkm_google_return', 'chkm_finish_google' );
add_action( 'admin_post_nopriv_chkm_google_return', 'chkm_finish_google' );
/** Google sent the visitor back: check the state, ask Google who it is, act. */
function chkm_finish_google() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the state value and cookie stand in for a nonce.
	$state  = isset( $_GET['state'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['state'] ) ) : '';
	$code   = isset( $_GET['code'] ) ? (string) wp_unslash( $_GET['code'] ) : '';
	$cookie = isset( $_COOKIE['chkm_gstate'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_COOKIE['chkm_gstate'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$data = '' !== $state ? get_transient( 'chkm_gs_' . $state ) : false;
	if ( '' !== $state ) {
		delete_transient( 'chkm_gs_' . $state );
	}
	setcookie( 'chkm_gstate', '', time() - HOUR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
	if ( ! is_array( $data ) || '' === $code || ! hash_equals( $state, $cookie ) ) {
		chkm_account_redirect( 'google_failed' );
	}
	$profile = chkm_google_profile( $code, $data['verifier'] );
	if ( is_wp_error( $profile ) ) {
		chkm_account_redirect( 'google_failed' );
	}
	$current = 'link' === $data['mode'] ? get_current_user_id() : 0;
	if ( 'link' === $data['mode'] && ( ! $current || (int) $data['user_id'] !== $current ) ) {
		chkm_account_redirect( 'bad_link' );
	}
	$linked  = chkm_linked_user( 'google', $profile['sub'] );
	$match   = get_user_by( 'email', $profile['email'] );
	$invite  = chkm_get_invite( $data['invite'] );
	$mode    = chkm_get_signin_settings()['signup_mode'];
	$next    = array(
		'sub'      => $profile['sub'],
		'email'    => $profile['email'],
		'redirect' => $data['redirect'],
		'invite'   => $invite ? $data['invite'] : '',
	);
	$may_new = chkm_signup_allowed( $mode, (bool) $invite ) && ( $data['access'] ?? true );
	switch ( chkm_google_decision( $linked, $match ? $match->ID : 0, $current, $profile['email_verified'], $may_new, chkm_google_owns_email( $profile['email'], $profile['hd'] ) ) ) {
		case 'already':
			chkm_account_redirect( 'google_linked' );
			break;
		case 'conflict':
			chkm_account_redirect( 'google_conflict' );
			break;
		case 'linked':
			chkm_account_redirect( chkm_link_login( $current, 'google', $profile['sub'], $profile['email'] ) ? 'google_linked' : 'google_conflict' );
			break;
		case 'signin':
			chkm_google_sign_in( get_userdata( $linked ), $next );
			break;
		case 'unverified':
			chkm_account_redirect( 'google_unverified' );
			break;
		case 'link':
			chkm_notify_google_linked( $match, $profile['email'] );
			chkm_complete_google_link( $match, $next );
			break;
		case 'confirm':
			list( $token, $hash ) = chkm_new_token();
			set_transient( 'chkm_gl_' . $hash, $next + array( 'user_id' => $match->ID ), 15 * MINUTE_IN_SECONDS );
			wp_safe_redirect( chkm_account_url( array( 'chkm_link' => $token ) ) );
			exit;
		case 'create':
			$pending = 'approval' === $mode && ! $invite;
			$user_id = chkm_create_account(
				array(
					'first_name' => $profile['given_name'],
					'last_name'  => $profile['family_name'],
					'email'      => $profile['email'],
					'password'   => '',
				),
				true,
				$pending
			);
			if ( is_wp_error( $user_id ) ) {
				chkm_account_redirect( 'google_failed' );
			}
			chkm_link_login( $user_id, 'google', $profile['sub'], $profile['email'] );
			if ( $pending ) {
				chkm_account_redirect( 'pending' );
			}
			chkm_google_sign_in( get_userdata( $user_id ), $next );
			break;
		default:
			chkm_account_redirect( ( $data['access'] ?? true ) ? 'signup_closed' : 'google_no_account' );
	}
	exit;
}

/**
 * Link to start Continue with Google.
 *
 * @param string $mode     signin or link.
 * @param string $redirect Where to go after.
 * @param string $invite   Invite token to carry.
 * @return string
 */
function chkm_google_start_url( $mode, $redirect = '', $invite = '' ) {
	$url = add_query_arg(
		array_filter(
			array(
				'action'      => 'chkm_google',
				'mode'        => $mode,
				'redirect_to' => rawurlencode( $redirect ),
				'invite'      => $invite,
			),
			'strlen'
		),
		admin_url( 'admin-post.php' )
	);
	return 'link' === $mode ? wp_nonce_url( $url, 'chkm_google_link' ) : $url;
}

add_filter( 'login_message', 'chkm_wp_login_message' );
/**
 * A CheckMate message on wp-login.php, for visitors who can't see the account page.
 *
 * @param string $message Login page message.
 * @return string
 */
function chkm_wp_login_message( $message ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, from a fixed list.
	$key  = isset( $_GET['chkm_msg'] ) ? sanitize_key( wp_unslash( $_GET['chkm_msg'] ) ) : '';
	$list = chkm_account_messages();
	if ( ! isset( $list[ $key ] ) ) {
		return $message;
	}
	$attrs = $list[ $key ][0] ? 'class="message notice notice-info"' : 'id="login_error" class="notice notice-error"';
	return $message . '<div ' . $attrs . '><p>' . esc_html( $list[ $key ][1] ) . '</p></div>';
}

add_action( 'login_form', 'chkm_wp_login_google_button' );
/** Continue with Google on wp-login.php too, when CheckMate's Google sign-in is set up. */
function chkm_wp_login_google_button() {
	if ( ! chkm_google_ready() ) {
		return;
	}
	// Like the password form: without a redirect_to, go to the dashboard (people kept out of wp-admin then land on their account page).
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$redirect = ! empty( $_REQUEST['redirect_to'] ) ? chkm_safe_return( wp_unslash( $_REQUEST['redirect_to'] ) ) : admin_url();
	printf( '<p style="margin:0 0 16px"><a class="button button-large" style="width:100%%;text-align:center" href="%1$s">%2$s</a></p>', esc_url( chkm_google_start_url( 'signin', $redirect ) ), esc_html__( 'Continue with Google', 'checkmate-checkin' ) );
}

// ---------------------------------------------------------------------------
// Keep CheckMate-only accounts out of wp-admin
// ---------------------------------------------------------------------------

add_action( 'admin_init', 'chkm_keep_members_out_of_admin' );
// Also before WordPress's own "not allowed" check, which stops accounts without a role first.
add_action( 'admin_menu', 'chkm_keep_members_out_of_admin', 0 );
/**
 * People whose only roles are CheckMate roles, and who have no CheckMate
 * screens in wp-admin, go to their account page instead.
 */
function chkm_keep_members_out_of_admin() {
	global $pagenow;
	if ( wp_doing_ajax() || 'admin-post.php' === $pagenow || ! is_user_logged_in() ) {
		return;
	}
	$user = wp_get_current_user();
	// No role at all: an account waiting for approval.
	if ( ( ! $user->roles || chkm_checkmate_only( (array) $user->roles ) ) && ! current_user_can( 'chkm_admin_area' ) ) {
		wp_safe_redirect( chkm_account_url() );
		exit;
	}
}

add_filter( 'show_admin_bar', 'chkm_hide_admin_bar_for_members' );
/**
 * No admin bar for people kept out of wp-admin.
 *
 * @param bool $show Show the bar.
 * @return bool
 */
function chkm_hide_admin_bar_for_members( $show ) {
	if ( ! $show || ! is_user_logged_in() ) {
		return $show;
	}
	$user = wp_get_current_user();
	return ! ( ( ! $user->roles || chkm_checkmate_only( (array) $user->roles ) ) && ! current_user_can( 'chkm_admin_area' ) );
}

// ---------------------------------------------------------------------------
// Screens
// ---------------------------------------------------------------------------

/**
 * The nonce and hidden fields of an account form.
 *
 * @param string $op     Operation.
 * @param array  $hidden More hidden fields.
 */
function chkm_account_fields( $op, array $hidden = array() ) {
	echo '<input type="hidden" name="action" value="chkm_account">';
	echo '<input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
	foreach ( $hidden as $name => $value ) {
		if ( '' !== (string) $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
	}
	wp_nonce_field( 'chkm_account' );
}

/** The account screens, by state. */
function chkm_render_account() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only routing.
	$msg      = isset( $_GET['chkm_msg'] ) ? sanitize_key( wp_unslash( $_GET['chkm_msg'] ) ) : '';
	$view     = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
	$redirect = isset( $_GET['redirect_to'] ) ? chkm_safe_return( rawurldecode( (string) wp_unslash( $_GET['redirect_to'] ) ) ) : '';
	$token    = isset( $_GET['chkm_invite'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['chkm_invite'] ) ) : '';
	$link     = isset( $_GET['chkm_link'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['chkm_link'] ) ) : '';
	$flow     = isset( $_GET['chkm_ec'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['chkm_ec'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$redirect = chkm_account_url() === $redirect ? '' : $redirect;
	$invite   = '' !== $token ? chkm_get_invite( $token ) : null;
	$messages = chkm_account_messages();
	echo '<div class="chkm-account">';
	if ( isset( $messages[ $msg ] ) ) {
		printf( '<p class="%1$s" role="status">%2$s</p>', $messages[ $msg ][0] ? 'chkm-ok' : 'chkm-alert', esc_html( $messages[ $msg ][1] ) );
	}
	if ( '' !== $token && ! $invite ) {
		printf( '<p class="chkm-alert" role="status">%s</p>', esc_html( $messages['bad_invite'][1] ) );
	}
	if ( $invite && ! empty( $invite->household_id ) && CHKM_SECOND_HOME_INVITE === (string) $invite->role_key ) {
		$from = $invite->invited_by ? get_userdata( (int) $invite->invited_by ) : false;
		$kids = array();
		foreach ( array_filter( array_map( 'absint', explode( ',', (string) $invite->member_ids ) ) ) as $chkm_mid ) {
			$chkm_member = chkm_get_member( $chkm_mid );
			if ( $chkm_member ) {
				$kids[] = chkm_person_name( $chkm_member->first_name, $chkm_member->last_name );
			}
		}
		/* translators: 1: person, 2: children's names */
		$line = sprintf( __( '%1$s invited you to add %2$s to your own household.', 'checkmate-checkin' ), $from ? $from->display_name : get_bloginfo( 'name' ), implode( ', ', $kids ) );
		echo '<div class="chkm-invite"><p>' . esc_html( $line ) . '</p><p class="chkm-note">' . esc_html__( 'Each of you keeps your own household, contact details and pickup list. You can both check these children in and out. Use the email address the invite was sent to.', 'checkmate-checkin' ) . '</p>';
	} elseif ( $invite && ! empty( $invite->household_id ) ) {
		$home = chkm_get_household( (int) $invite->household_id );
		$from = $invite->invited_by ? get_userdata( (int) $invite->invited_by ) : false;
		if ( $from ) {
			/* translators: 1: person, 2: household name */
			$line = sprintf( __( '%1$s invited you to keep %2$s with them.', 'checkmate-checkin' ), $from->display_name, chkm_household_display_name( $home ) );
		} else {
			/* translators: %s: household name */
			$line = sprintf( __( 'You are invited to keep %s.', 'checkmate-checkin' ), chkm_household_display_name( $home ) );
		}
		echo '<div class="chkm-invite"><p>' . esc_html( $line ) . '</p><p class="chkm-note">' . esc_html__( 'You will both see the same household: check the children in and out, and edit its people, pickups and contact details. Use the email address the invite was sent to.', 'checkmate-checkin' ) . '</p>';
	} elseif ( $invite ) {
		$ws    = chkm_get_workspace( (int) $invite->workspace_id );
		$roles = chkm_get_workspace_roles( (int) $invite->workspace_id );
		echo '<div class="chkm-invite"><p>';
		/* translators: 1: workspace, 2: role */
		echo esc_html( sprintf( __( 'You are invited to %1$s as %2$s.', 'checkmate-checkin' ), $ws->name, $roles[ $invite->role_key ]->label ) );
		echo '</p>';
	}
	if ( $invite ) {
		if ( is_user_logged_in() ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			chkm_account_fields( 'accept_invite', array( 'invite' => $token ) );
			echo '<button type="submit" class="chkm-button">' . esc_html__( 'Join', 'checkmate-checkin' ) . '</button></form>';
		} else {
			echo '<p class="chkm-note">' . esc_html__( 'Sign in, or create your account, to join.', 'checkmate-checkin' ) . '</p>';
		}
		echo '</div>';
	}
	if ( is_user_logged_in() ) {
		chkm_render_account_home( wp_get_current_user() );
	} elseif ( 'two_step' === $view ) {
		chkm_render_two_step();
	} elseif ( '' !== $link ) {
		chkm_render_link_existing( $link );
	} elseif ( '' !== $flow && chkm_email_code_get( $flow ) ) {
		chkm_render_code_step( $flow );
	} else {
		$first = 'signup' === $view ? 'new' : 'signin';
		chkm_render_start( $redirect, $invite ? $token : '', $first, in_array( $msg, array( 'chkm_unverified', 'check_email' ), true ) );
	}
	echo '</div>';
}

/**
 * Continue with Google (CheckMate's own, or Nextend Social Login's).
 *
 * @param string $redirect Where to go after.
 * @param string $invite   Invite token.
 * @param bool   $after    Below a form ("or" first) instead of above one.
 */
function chkm_render_google_button( $redirect, $invite, $after = false ) {
	$or = '<p class="chkm-or">' . esc_html__( 'or', 'checkmate-checkin' ) . '</p>';
	if ( chkm_google_ready() ) {
		echo $after ? $or : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		printf( '<a class="chkm-button chkm-google" href="%1$s"><span aria-hidden="true">G</span> %2$s</a>', esc_url( chkm_google_start_url( 'signin', $redirect, $invite ) ), esc_html__( 'Continue with Google', 'checkmate-checkin' ) );
		echo $after ? '' : $or; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	} elseif ( chkm_nextend_google() ) {
		echo $after ? $or : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		echo do_shortcode( '[nextend_social_login provider="google" redirect="' . esc_attr( '' !== $redirect ? $redirect : chkm_account_url() ) . '"]' );
		echo $after ? '' : $or; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
}

/**
 * The "I'm new" and "Sign in" switch shown wherever someone may need to sign
 * in: the account page, every check-in page opened from a QR code, and the
 * app. Both start with an email: we send a 6-digit code, so nobody needs a
 * password to begin. Switching needs no JavaScript and keeps the page (and
 * the activity it was opened for).
 *
 * @param string $redirect    Where to go after.
 * @param string $invite      Invite token.
 * @param string $first       Tab shown first: new or signin.
 * @param bool   $show_resend Offer to send an old-style confirmation email again.
 */
function chkm_render_start( $redirect, $invite = '', $first = 'new', $show_resend = false ) {
	static $n = 0;
	++$n;
	$typed   = chkm_typed();
	$mode    = chkm_get_signin_settings()['signup_mode'];
	$can_new = chkm_signup_allowed( $mode, '' !== $invite );
	$first   = $can_new && 'new' === $first ? 'new' : 'signin';
	$errors  = array(
		'need_name'  => __( 'Enter your first name.', 'checkmate-checkin' ),
		'bad_email'  => __( 'Enter a valid email address.', 'checkmate-checkin' ),
		'spam_check' => chkm_account_messages()['spam_check'][1],
		'too_many'   => chkm_account_messages()['too_many'][1],
	);
	$error   = $errors[ $typed['error'] ?? '' ] ?? '';
	$id_new  = 'chkm-tab-new-' . $n;
	$id_in   = 'chkm-tab-in-' . $n;
	$hidden  = array(
		'redirect_to' => $redirect,
		'invite'      => $invite,
	);
	?>
	<div class="chkm-start">
		<?php if ( $can_new ) : ?>
			<input type="radio" class="chkm-tab-radio chkm-tab-new" name="chkm_start_<?php echo (int) $n; ?>" id="<?php echo esc_attr( $id_new ); ?>" <?php checked( 'new', $first ); ?>>
			<input type="radio" class="chkm-tab-radio chkm-tab-in" name="chkm_start_<?php echo (int) $n; ?>" id="<?php echo esc_attr( $id_in ); ?>" <?php checked( 'signin', $first ); ?>>
			<div class="chkm-tabs">
				<label for="<?php echo esc_attr( $id_new ); ?>"><?php esc_html_e( "I'm new", 'checkmate-checkin' ); ?></label>
				<label for="<?php echo esc_attr( $id_in ); ?>"><?php esc_html_e( 'Sign in', 'checkmate-checkin' ); ?></label>
			</div>
		<?php endif; ?>
		<?php if ( '' !== $error ) : ?>
			<p class="chkm-alert" role="alert"><?php echo esc_html( $error ); ?></p>
		<?php endif; ?>

		<?php if ( $can_new ) : ?>
			<div class="chkm-tab-panel chkm-panel-new">
				<h2><?php esc_html_e( 'Welcome!', 'checkmate-checkin' ); ?></h2>
				<p class="chkm-note"><?php esc_html_e( "Tell us your name and email. We'll email you a 6-digit code to confirm it's you: no password needed.", 'checkmate-checkin' ); ?></p>
				<?php if ( 'approval' === $mode && '' === $invite ) : ?>
					<p class="chkm-note"><?php esc_html_e( 'You can check your household in as soon as your email is confirmed. The rest of your membership is approved by the people who run this site.', 'checkmate-checkin' ); ?></p>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form" novalidate>
					<?php chkm_account_fields( 'code_start', $hidden + array( 'new' => '1' ) ); ?>
					<div class="chkm-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
					<div class="chkm-person">
						<label><span><?php esc_html_e( 'First name', 'checkmate-checkin' ); ?></span>
							<input type="text" name="first_name" autocomplete="given-name" required value="<?php echo esc_attr( $typed['first_name'] ?? '' ); ?>"></label>
						<label><span><?php esc_html_e( 'Last name', 'checkmate-checkin' ); ?></span>
							<input type="text" name="last_name" autocomplete="family-name" value="<?php echo esc_attr( $typed['last_name'] ?? '' ); ?>"></label>
					</div>
					<label><span><?php esc_html_e( 'Email', 'checkmate-checkin' ); ?></span>
						<input type="email" name="email" autocomplete="email" inputmode="email" required value="<?php echo esc_attr( $typed['email'] ?? '' ); ?>"></label>
					<?php chkm_render_turnstile(); ?>
					<button type="submit" class="chkm-button"><?php esc_html_e( 'Email me a code', 'checkmate-checkin' ); ?></button>
				</form>
				<?php chkm_render_google_button( $redirect, $invite, true ); ?>
			</div>
		<?php endif; ?>

		<div class="chkm-tab-panel chkm-panel-signin">
			<h2><?php esc_html_e( 'Sign in', 'checkmate-checkin' ); ?></h2>
			<?php chkm_render_google_button( $redirect, $invite ); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
				<?php chkm_account_fields( 'code_start', $hidden ); ?>
				<div class="chkm-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
				<label><span><?php esc_html_e( 'Email', 'checkmate-checkin' ); ?></span>
					<input type="email" name="email" autocomplete="email" inputmode="email" required value="<?php echo esc_attr( $typed['email'] ?? '' ); ?>"></label>
				<button type="submit" class="chkm-button"><?php esc_html_e( 'Email me a sign-in code', 'checkmate-checkin' ); ?></button>
			</form>
			<details class="chkm-password-signin" <?php echo isset( $typed['login'] ) ? 'open' : ''; ?>>
				<summary><?php esc_html_e( 'Sign in with a password', 'checkmate-checkin' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
					<?php chkm_account_fields( 'signin', $hidden ); ?>
					<label><span><?php esc_html_e( 'Email or username', 'checkmate-checkin' ); ?></span>
						<input type="text" name="login" autocomplete="username" required value="<?php echo esc_attr( $typed['login'] ?? '' ); ?>"></label>
					<label><span><?php esc_html_e( 'Password', 'checkmate-checkin' ); ?></span>
						<input type="password" name="password" autocomplete="current-password" required></label>
					<label class="chkm-check"><input type="checkbox" name="remember" value="1" checked> <?php esc_html_e( 'Keep me signed in', 'checkmate-checkin' ); ?></label>
					<button type="submit" class="chkm-button"><?php esc_html_e( 'Sign in', 'checkmate-checkin' ); ?></button>
				</form>
				<p class="chkm-links"><a href="<?php echo esc_url( wp_lostpassword_url( chkm_account_url() ) ); ?>"><?php esc_html_e( 'Forgot your password?', 'checkmate-checkin' ); ?></a></p>
			</details>
			<?php if ( $show_resend ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-resend">
					<?php chkm_account_fields( 'resend' ); ?>
					<label><span><?php esc_html_e( 'Send the confirmation email again to', 'checkmate-checkin' ); ?></span>
						<input type="email" name="email" autocomplete="email" required></label>
					<button type="submit" class="chkm-link-button"><?php esc_html_e( 'Send it again', 'checkmate-checkin' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
	</div>
	<?php
	chkm_print_session_check(); // A cache may have handed this signed-out copy to someone signed in.
}

/**
 * Kept for older callers: the sign-in screen is now the start switch.
 *
 * @param string $redirect    Where to go after.
 * @param string $invite      Invite token.
 * @param bool   $show_resend Offer to send the confirmation email again.
 */
function chkm_render_signin( $redirect, $invite, $show_resend ) {
	chkm_render_start( $redirect, $invite, 'signin', $show_resend );
}

/**
 * "Check your email": type the 6-digit code, or give the name we still need.
 *
 * @param string $token Flow token.
 */
function chkm_render_code_step( $token ) {
	$flow = chkm_email_code_get( $token );
	if ( ! empty( $flow['verified'] ) ) {
		?>
		<h2><?php esc_html_e( "What's your name?", 'checkmate-checkin' ); ?></h2>
		<p class="chkm-note">
			<?php
			/* translators: %s: email */
			echo esc_html( sprintf( __( '%s is confirmed. One more step to set up your account.', 'checkmate-checkin' ), $flow['email'] ) );
			?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
			<?php chkm_account_fields( 'code_name', array( 'flow' => $token ) ); ?>
			<div class="chkm-person">
				<label><span><?php esc_html_e( 'First name', 'checkmate-checkin' ); ?></span>
					<input type="text" name="first_name" autocomplete="given-name" required></label>
				<label><span><?php esc_html_e( 'Last name', 'checkmate-checkin' ); ?></span>
					<input type="text" name="last_name" autocomplete="family-name"></label>
			</div>
			<button type="submit" class="chkm-button"><?php esc_html_e( 'Continue', 'checkmate-checkin' ); ?></button>
		</form>
		<?php
		return;
	}
	?>
	<h2><?php esc_html_e( 'Check your email', 'checkmate-checkin' ); ?></h2>
	<p>
		<?php
		/* translators: %s: email */
		echo esc_html( sprintf( __( 'We sent a 6-digit code to %s. Type it here, or tap the link in the email.', 'checkmate-checkin' ), $flow['email'] ) );
		?>
	</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
		<?php chkm_account_fields( 'code_check', array( 'flow' => $token ) ); ?>
		<label><span><?php esc_html_e( 'Code', 'checkmate-checkin' ); ?></span>
			<input type="text" name="code" class="chkm-code-input" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="7" required autofocus></label>
		<button type="submit" class="chkm-button"><?php esc_html_e( 'Continue', 'checkmate-checkin' ); ?></button>
	</form>
	<p class="chkm-note"><?php esc_html_e( 'No email? Check your spam folder. It can take a minute to arrive.', 'checkmate-checkin' ); ?></p>
	<?php
	$restart_url = chkm_account_url(
		array_filter(
			array(
				'view'        => '' !== trim( $flow['first_name'] ) ? 'signup' : 'signin',
				'redirect_to' => $flow['redirect'],
				'chkm_invite' => $flow['invite'],
			),
			'strlen'
		)
	);
	?>
	<p class="chkm-links"><a href="<?php echo esc_url( $restart_url ); ?>"><?php esc_html_e( 'Use a different email, or send a new code', 'checkmate-checkin' ); ?></a></p>
	<?php
}

/**
 * Google email matches an existing account: prove it is yours.
 *
 * @param string $link Pending link token.
 */
function chkm_render_link_existing( $link ) {
	$data = get_transient( 'chkm_gl_' . hash( 'sha256', $link ) );
	$user = is_array( $data ) ? get_userdata( (int) $data['user_id'] ) : false;
	if ( ! $user ) {
		echo '<p class="chkm-alert">' . esc_html( chkm_account_messages()['bad_link'][1] ) . '</p>';
		chkm_render_signin( '', '', false );
		return;
	}
	?>
	<h2><?php esc_html_e( 'Link Google to your account', 'checkmate-checkin' ); ?></h2>
	<p>
		<?php
		/* translators: %s: email */
		echo esc_html( sprintf( __( 'There is already an account for %s. To use Google with it, show that it is yours once: we email that address a link, and opening it links Google and signs you in. You will not be asked again.', 'checkmate-checkin' ), $data['email'] ) );
		?>
	</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
		<?php chkm_account_fields( 'link_email', array( 'link' => $link ) ); ?>
		<button type="submit" class="chkm-button"><?php esc_html_e( 'Email me a link', 'checkmate-checkin' ); ?></button>
	</form>
	<details class="chkm-link-password">
		<summary><?php esc_html_e( 'Or use the password of that account', 'checkmate-checkin' ); ?></summary>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
			<?php chkm_account_fields( 'link_password', array( 'link' => $link ) ); ?>
			<label><span><?php esc_html_e( 'Password of that account', 'checkmate-checkin' ); ?></span>
				<input type="password" name="password" autocomplete="current-password" required></label>
			<button type="submit" class="chkm-button"><?php esc_html_e( 'Link and sign in', 'checkmate-checkin' ); ?></button>
		</form>
	</details>
	<?php
}

/**
 * The way in, at the top of the signed-in account page: one big green button
 * that opens the app to check in, and the activities open for check-in now.
 */
function chkm_render_account_start() {
	$open = array_values( array_filter( chkm_app_upcoming_events(), 'chkm_checkin_is_open' ) );
	?>
	<section class="chkm-start">
		<a class="chkm-button chkm-button-in chkm-start-button chkm-open-app" href="<?php echo esc_url( chkm_app_url() ); ?>"><?php esc_html_e( 'Open the app to check in', 'checkmate-checkin' ); ?></a>
		<?php if ( $open ) : ?>
			<p class="chkm-start-label"><?php esc_html_e( 'Open for check-in now:', 'checkmate-checkin' ); ?></p>
			<ul class="chkm-start-events">
				<?php foreach ( array_slice( $open, 0, 3 ) as $event ) : ?>
					<?php
					$event_url = chkm_app_url(
						array(
							's'     => 'checkin',
							'event' => (int) $event->id,
						)
					);
					?>
					<li><a href="<?php echo esc_url( $event_url ); ?>"><?php echo esc_html( $event->title ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p class="chkm-start-label"><?php esc_html_e( 'Your activities show in the app when check-in opens.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
	</section>
	<?php
}

/**
 * Signed in: what they can open, contact details, password, linked sign-ins.
 *
 * @param WP_User $user The user.
 */
function chkm_render_account_home( $user ) {
	$logins = chkm_user_logins( $user->ID );
	$google = null;
	foreach ( $logins as $row ) {
		if ( 'google' === $row->provider ) {
			$google = $row;
		}
	}
	$no_pass = (bool) get_user_meta( $user->ID, 'chkm_no_password', true );
	$pref    = get_user_meta( $user->ID, 'chkm_contact_pref', true );
	$level   = chkm_access_level( (array) $user->roles );
	$roles   = array();
	foreach ( chkm_get_workspaces( array( 'ids' => array_keys( chkm_user_workspace_permissions( $user->ID ) ) ) ) as $ws ) {
		if ( chkm_workspace_is_closed( $ws ) ) {
			continue;
		}
		$label = '';
		foreach ( chkm_get_workspace_people( $ws->id ) as $person ) {
			if ( (int) $person->user_id === (int) $user->ID ) {
				$all   = chkm_get_workspace_roles( $ws->id );
				$label = isset( $all[ $person->role_key ] ) ? $all[ $person->role_key ]->label : '';
			}
		}
		$roles[] = array( $ws, '' !== $label ? $label : __( 'Organization admin', 'checkmate-checkin' ) );
	}
	?>
	<h2>
		<?php
		/* translators: %s: person's name */
		echo esc_html( sprintf( __( 'Hi, %s', 'checkmate-checkin' ), $user->display_name ) );
		?>
	</h2>

	<?php chkm_render_new_backup_codes( $user->ID ); ?>
	<?php chkm_render_alert_banners( chkm_account_url() ); ?>
	<?php chkm_render_get_started(); ?>
	<?php chkm_render_account_start(); ?>
	<?php chkm_render_pickup_code_cards(); ?>

	<section class="chkm-section chkm-panel">
		<h3><?php esc_html_e( 'Your access', 'checkmate-checkin' ); ?></h3>
		<?php if ( 'admin' === $level || 'manager' === $level ) : ?>
			<p><?php echo 'admin' === $level ? esc_html__( 'You are a site Administrator: you change CheckMate settings and oversee every workspace.', 'checkmate-checkin' ) : esc_html__( 'You are a CheckMate Manager: you oversee every workspace and keep the households of your own workspaces.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
		<?php if ( $roles ) : ?>
			<ul class="chkm-ws-list">
				<?php foreach ( $roles as $item ) : ?>
					<li>
						<span class="chkm-ws-dot" style="background:<?php echo esc_attr( chkm_sanitize_color( $item[0]->color ) ); ?>"></span>
						<strong><?php echo esc_html( $item[0]->name ); ?></strong> · <?php echo esc_html( $item[1] ); ?>
						<?php if ( 'draft' === $item[0]->status ) : ?>
							<em><?php esc_html_e( '(draft)', 'checkmate-checkin' ); ?></em>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php elseif ( 'admin' !== $level && 'manager' !== $level ) : ?>
			<p class="chkm-note"><?php esc_html_e( 'You do not have a role in any workspace yet. You can still check your household in where a workspace is open to members.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
		<?php if ( current_user_can( 'chkm_admin_area' ) ) : ?>
			<p><a class="chkm-button" href="<?php echo esc_url( admin_url( 'admin.php?page=chkm-workspaces' ) ); ?>"><?php esc_html_e( 'Open CheckMate admin', 'checkmate-checkin' ); ?></a></p>
		<?php endif; ?>
		<?php if ( ! chkm_checkmate_only( (array) $user->roles ) ) : ?>
			<p><a class="chkm-button" href="<?php echo esc_url( admin_url() ); ?>"><?php esc_html_e( 'WordPress dashboard', 'checkmate-checkin' ); ?></a></p>
		<?php endif; ?>
		<p class="chkm-note">
			<?php
			/* translators: 1: username, 2: email */
			echo esc_html( sprintf( __( 'Signed in as %1$s (%2$s).', 'checkmate-checkin' ), $user->user_login, $user->user_email ) );
			?>
		</p>
	</section>

	<section class="chkm-section chkm-panel">
		<h3><?php esc_html_e( 'Your details', 'checkmate-checkin' ); ?></h3>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
			<?php chkm_account_fields( 'save_profile' ); ?>
			<div class="chkm-person">
				<label><span><?php esc_html_e( 'First name', 'checkmate-checkin' ); ?></span>
					<input type="text" name="first_name" autocomplete="given-name" value="<?php echo esc_attr( $user->first_name ); ?>"></label>
				<label><span><?php esc_html_e( 'Last name', 'checkmate-checkin' ); ?></span>
					<input type="text" name="last_name" autocomplete="family-name" value="<?php echo esc_attr( $user->last_name ); ?>"></label>
			</div>
			<p class="chkm-note"><?php echo esc_html( $user->user_email ); ?></p>
			<label><span><?php esc_html_e( 'Mobile phone', 'checkmate-checkin' ); ?></span>
				<input type="tel" name="phone" autocomplete="tel" value="<?php echo esc_attr( (string) get_user_meta( $user->ID, 'chkm_phone', true ) ); ?>"></label>
			<fieldset class="chkm-fieldset">
				<legend class="chkm-sub"><?php esc_html_e( 'How should we reach you?', 'checkmate-checkin' ); ?></legend>
				<label class="chkm-check"><input type="radio" name="contact_pref" value="email" <?php checked( 'text' !== $pref ); ?>> <?php esc_html_e( 'Email', 'checkmate-checkin' ); ?></label>
				<label class="chkm-check"><input type="radio" name="contact_pref" value="text" <?php checked( 'text' === $pref ); ?>> <?php esc_html_e( 'Text message', 'checkmate-checkin' ); ?></label>
			</fieldset>
			<button type="submit" class="chkm-button"><?php esc_html_e( 'Save', 'checkmate-checkin' ); ?></button>
		</form>
	</section>

	<section class="chkm-section chkm-panel">
		<h3><?php esc_html_e( 'Ways to sign in', 'checkmate-checkin' ); ?></h3>
		<h4><?php esc_html_e( 'Password', 'checkmate-checkin' ); ?></h4>
		<details class="chkm-add">
		<summary><?php echo $no_pass ? esc_html__( 'Set password', 'checkmate-checkin' ) : esc_html__( 'Change password', 'checkmate-checkin' ); ?></summary>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
			<?php chkm_account_fields( $no_pass ? 'set_password' : 'change_password' ); ?>
			<?php if ( $no_pass ) : ?>
				<p class="chkm-note"><?php esc_html_e( 'You sign in with Google. Add a password to sign in without it too.', 'checkmate-checkin' ); ?></p>
			<?php else : ?>
				<label><span><?php esc_html_e( 'Current password', 'checkmate-checkin' ); ?></span>
					<input type="password" name="current_password" autocomplete="current-password" required></label>
			<?php endif; ?>
			<label><span><?php esc_html_e( 'New password', 'checkmate-checkin' ); ?></span>
				<input type="password" name="new_password" autocomplete="new-password" required minlength="<?php echo esc_attr( (string) CHKM_MIN_PASSWORD ); ?>"></label>
			<button type="submit" class="chkm-button"><?php echo $no_pass ? esc_html__( 'Set password', 'checkmate-checkin' ) : esc_html__( 'Change password', 'checkmate-checkin' ); ?></button>
		</form>
		</details>
		<h4><?php esc_html_e( 'Google', 'checkmate-checkin' ); ?></h4>
		<?php if ( $google ) : ?>
			<p>
				<?php
				/* translators: %s: Google email */
				echo esc_html( sprintf( __( 'Linked to %s.', 'checkmate-checkin' ), $google->email ) );
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php chkm_account_fields( 'unlink' ); ?>
				<button type="submit" class="chkm-small-button chkm-danger" <?php disabled( $no_pass && count( $logins ) < 2 ); ?>><?php esc_html_e( 'Unlink Google', 'checkmate-checkin' ); ?></button>
				<?php if ( $no_pass && count( $logins ) < 2 ) : ?>
					<span class="chkm-note"><?php esc_html_e( 'Set a password first.', 'checkmate-checkin' ); ?></span>
				<?php endif; ?>
			</form>
		<?php elseif ( chkm_google_ready() ) : ?>
			<p><a class="chkm-button chkm-google" href="<?php echo esc_url( chkm_google_start_url( 'link' ) ); ?>"><span aria-hidden="true">G</span> <?php esc_html_e( 'Link Google', 'checkmate-checkin' ); ?></a></p>
		<?php else : ?>
			<p class="chkm-note"><?php esc_html_e( 'Google sign-in is not set up on this site.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
		<?php if ( ! chkm_two_step_switched_off() ) : ?>
			<?php chkm_render_two_step_settings( $user ); ?>
		<?php endif; ?>
	</section>

	<?php if ( chkm_push_ready() ) : ?>
		<section class="chkm-section chkm-panel">
			<h3><?php esc_html_e( 'Notifications', 'checkmate-checkin' ); ?></h3>
			<p>
				<?php
				$chkm_devices = count( chkm_push_devices( get_current_user_id() ) );
				/* translators: %d: number of phones or browsers */
				$chkm_on = sprintf( _n( 'On for %d device.', 'On for %d devices.', $chkm_devices, 'checkmate-checkin' ), $chkm_devices );
				echo esc_html( $chkm_devices ? $chkm_on : __( 'Off. Messages come by email.', 'checkmate-checkin' ) );
				?>
			</p>
			<p><a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( chkm_app_url( array( 's' => 'notifications' ) ) ); ?>"><?php esc_html_e( 'Notification settings', 'checkmate-checkin' ); ?></a></p>
		</section>
	<?php endif; ?>

	<section class="chkm-section chkm-panel">
		<h3><?php esc_html_e( 'Appearance', 'checkmate-checkin' ); ?></h3>
		<?php chkm_theme_switch(); ?>
		<?php chkm_hint( __( 'System follows your phone or computer. Your choice is kept on this device only.', 'checkmate-checkin' ) ); ?>
	</section>

	<p><a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( wp_logout_url( chkm_account_url( array( 'chkm_msg' => 'signed_out' ) ) ) ); ?>"><?php esc_html_e( 'Sign out', 'checkmate-checkin' ); ?></a></p>
	<?php
}
