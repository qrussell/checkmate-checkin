<?php
/**
 * Secret check-in URLs: /checkmate/<key>/ (or ?chkm_key=<key> without pretty
 * permalinks).
 *
 * - An event's key opens that event's check-in page.
 * - The site-wide key opens a page that lists the open events, for a sign at
 *   the front door that never needs reprinting.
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

add_action( 'init', 'chkm_register_rewrite' );
/** Route /checkmate/<key>/ to the check-in page. The key is checked later. */
function chkm_register_rewrite() {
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
	return $vars;
}

add_action( 'template_redirect', 'chkm_maybe_render_checkin_page', 0 );
/** Serve the page for a site-wide or event key, and a 404 for any other key. */
function chkm_maybe_render_checkin_page() {
	$key = get_query_var( 'chkm_key' );
	if ( '' === $key || null === $key ) {
		return;
	}
	$chkm_event = null;
	if ( ! chkm_key_matches( $key ) ) {
		$chkm_event = chkm_get_event_by_key( $key );
		if ( ! $chkm_event ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}
	}

	// Different for every visitor, and the URL is a secret: no caching, no
	// search engines, and never send the URL to other sites as a referrer.
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow', true );
	header( 'Referrer-Policy: no-referrer', true );
	status_header( 200 );

	include CHKM_DIR . 'templates/checkin-page.php';
	exit;
}
