<?php
/**
 * Secret check-in URLs: /checkmate/<key>/ (or ?chkm_key=<key> without pretty
 * permalinks).
 *
 * - An event's key opens that event's check-in page.
 * - The site-wide key opens a page that lists the open events, for a sign at
 *   the front door that never needs reprinting.
 *
 * - An event's registration key, at /checkmate/register/<key>/, opens its
 *   sign-up page. It is a separate key, so sharing the sign-up link widely
 *   never gives away the check-in page.
 *
 * Any other key gets the site's normal 404, so the pages can't be found by
 * guessing. Regenerating a key retires its URL and QR code at once.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** First path segment of check-in URLs. */
define( 'CHKM_URL_BASE', 'checkmate' );

/** Option that holds the site-wide key. */
define( 'CHKM_KEY_OPTION', 'chkm_secret_key' );

/**
 * The site-wide secret key, created on first use.
 *
 * @return string
 */
function chkm_get_secret_key() {
	$key = get_option( CHKM_KEY_OPTION );
	if ( ! chkm_is_well_formed_key( $key ) ) {
		$key = chkm_generate_secret_key();
		update_option( CHKM_KEY_OPTION, $key, false );
	}
	return $key;
}

/**
 * Replace the site-wide key. Its old URL and printed QR codes stop working;
 * event URLs are not affected.
 *
 * @return string The new key.
 */
function chkm_regenerate_secret_key() {
	$key = chkm_generate_secret_key();
	update_option( CHKM_KEY_OPTION, $key, false );
	return $key;
}

/**
 * Whether a key from a request is the site-wide key (timing-safe).
 *
 * @param mixed $key Key from the URL.
 * @return bool
 */
function chkm_key_matches( $key ) {
	return chkm_is_well_formed_key( $key ) && hash_equals( chkm_get_secret_key(), $key );
}

/**
 * The check-in URL for a key.
 *
 * @param string $key A site-wide or event key.
 * @return string
 */
function chkm_url_for_key( $key ) {
	if ( get_option( 'permalink_structure' ) ) {
		return home_url( user_trailingslashit( CHKM_URL_BASE . '/' . $key ) );
	}
	return add_query_arg( 'chkm_key', $key, home_url( '/' ) );
}

/** The site-wide check-in URL (lists open events). */
function chkm_checkin_url() {
	return chkm_url_for_key( chkm_get_secret_key() );
}

/**
 * An event's check-in URL.
 *
 * @param object $event Event row.
 * @return string
 */
function chkm_event_url( $event ) {
	return chkm_url_for_key( (string) $event->secret_key );
}

/**
 * An event's sign-up URL, or '' when it has no registration key.
 *
 * @param object $event Event row.
 * @return string
 */
function chkm_registration_url( $event ) {
	if ( empty( $event->registration_key ) ) {
		return '';
	}
	if ( get_option( 'permalink_structure' ) ) {
		return home_url( user_trailingslashit( CHKM_URL_BASE . '/register/' . $event->registration_key ) );
	}
	return add_query_arg( 'chkm_reg_key', $event->registration_key, home_url( '/' ) );
}

/**
 * The secret link where a person sees or cancels their registration.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 * @return string
 */
function chkm_registration_manage_url( $event, $reg ) {
	$url = chkm_registration_url( $event );
	return '' === $url ? '' : add_query_arg( 'chkm_manage', $reg->manage_token, $url );
}

add_action( 'init', 'chkm_register_rewrite' );
/** Route /checkmate/<key>/ and /checkmate/register/<key>/. Keys are checked later. */
function chkm_register_rewrite() {
	add_rewrite_rule(
		'^' . CHKM_URL_BASE . '/register/([A-Za-z0-9]{' . CHKM_KEY_LENGTH . '})/?$',
		'index.php?chkm_reg_key=$matches[1]',
		'top'
	);
	add_rewrite_rule(
		'^' . CHKM_URL_BASE . '/([A-Za-z0-9]{' . CHKM_KEY_LENGTH . '})/?$',
		'index.php?chkm_key=$matches[1]',
		'top'
	);
}

add_filter( 'query_vars', 'chkm_query_vars' );
/**
 * Let WordPress read the key from the rewrite rule or query string.
 *
 * @param string[] $vars Public query vars.
 * @return string[]
 */
function chkm_query_vars( $vars ) {
	$vars[] = 'chkm_key';
	$vars[] = 'chkm_reg_key';
	return $vars;
}

add_action( 'template_redirect', 'chkm_maybe_render_checkin_page', 0 );
/** Headers for every secret page: no caching, no indexing, no referrer. */
function chkm_secret_page_headers() {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow', true );
	header( 'Referrer-Policy: no-referrer', true );
	chkm_frame_headers();
	status_header( 200 );
}

/** The site's normal 404 page, for a key that matches nothing. */
function chkm_not_found() {
	global $wp_query;
	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();
}

/** Serve the page for a site-wide, event or registration key, and a 404 for any other key. */
function chkm_maybe_render_checkin_page() {
	$reg_key = get_query_var( 'chkm_reg_key' );
	if ( '' !== $reg_key && null !== $reg_key ) {
		$chkm_event = chkm_get_event_by_registration_key( $reg_key );
		$chkm_ws    = $chkm_event ? chkm_event_workspace( $chkm_event ) : null;
		if ( ! $chkm_event || 'off' === chkm_registration_state( $chkm_event, current_time( 'mysql', true ) ) || chkm_workspace_is_closed( $chkm_ws ) ) {
			chkm_not_found();
			return;
		}
		if ( isset( $_GET['chkm_ics'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only download of what the sign-up page shows.
			chkm_send_event_ics( $chkm_event );
			return;
		}
		chkm_secret_page_headers();
		chkm_grant_pass(); // Its "Sign in" links open the account page, even with "QR codes only".
		include CHKM_DIR . 'templates/registration-page.php';
		exit;
	}

	$key = get_query_var( 'chkm_key' );
	if ( '' === $key || null === $key ) {
		return;
	}
	$chkm_event = null;
	if ( ! chkm_key_matches( $key ) ) {
		$chkm_event = chkm_get_event_by_key( $key );
		if ( ! $chkm_event ) {
			chkm_not_found();
			return;
		}
	}

	// Different for every visitor, and the URL is a secret: no caching, no
	// search engines, and never send the URL to other sites as a referrer.
	chkm_secret_page_headers();
	chkm_grant_pass(); // Its "Sign in" links open the account page, even with "QR codes only".

	include CHKM_DIR . 'templates/checkin-page.php';
	exit;
}
