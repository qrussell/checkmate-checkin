<?php
/**
 * Page caches that keep CheckMate's pages.
 *
 * CheckMate's pages say "never store this" (nocache_headers()), but some hosts
 * and CDNs (Cloudflare "cache everything" rules, host page caches) store them
 * anyway and hand the signed-out sign-in page to everyone, even to people who
 * have just signed in. Then signing in seems to do nothing.
 *
 * Two answers: every signed-out sign-in screen asks the server (admin-ajax,
 * which caches leave alone) whether this browser is signed in after all, and
 * if so loads the page again with a fresh address the cache has not seen; and
 * admins are warned, on CheckMate's screens and in Site Health, when a cache
 * keeps the app page, with what to exclude.
 *
 * @package CheckMate
 */

defined( 'ABSPATH' ) || exit;

/** Query argument that makes an address no cache has seen. */
const CHKM_FRESH_ARG = 'chkm_fresh';

add_action( 'wp_ajax_chkm_session', 'chkm_ajax_session' );
add_action( 'wp_ajax_nopriv_chkm_session', 'chkm_ajax_session' );
/** "Is this browser signed in?" Says yes or no, nothing else. */
function chkm_ajax_session() {
	nocache_headers();
	wp_send_json( array( 'in' => is_user_logged_in() ) );
}

/**
 * On a page drawn for someone signed out: if the browser is signed in after
 * all (the page came from a cache), load it again past the cache. Once a page.
 */
function chkm_print_session_check() {
	static $done = false;
	if ( $done || is_user_logged_in() ) {
		return;
	}
	$done = true;
	$ajax = add_query_arg( 'action', 'chkm_session', admin_url( 'admin-ajax.php' ) );
	?>
	<script>
	( function () {
		if ( ! window.fetch || ! window.URL ) {
			return;
		}
		var here = new URL( window.location.href ), arg = <?php echo wp_json_encode( CHKM_FRESH_ARG ); ?>;
		if ( here.searchParams.has( arg ) ) {
			// Already a fresh copy: tidy the address and stop, so this can never loop.
			here.searchParams.delete( arg );
			if ( window.history && window.history.replaceState ) {
				window.history.replaceState( window.history.state, '', here.toString() );
			}
			return;
		}
		fetch( <?php echo wp_json_encode( $ajax ); ?>, { credentials: 'same-origin', cache: 'no-store' } ).then( function ( r ) {
			return r.ok ? r.json() : {};
		} ).then( function ( data ) {
			if ( data && data.in ) {
				here.searchParams.set( arg, String( Date.now() ) );
				window.location.replace( here.toString() );
			}
		} ).catch( function () {} );
	} )();
	</script>
	<?php
}

/**
 * Whether a cache keeps the app page, looked up at most twice a day.
 *
 * @param bool $fresh Look now instead of using the last answer.
 * @return string[] Problem codes: cdn_hit (a cache served a stored copy),
 *                  long_cache (the page goes out marked as storable).
 */
function chkm_page_cache_problems( $fresh = false ) {
	$saved = get_transient( 'chkm_page_cache_check' );
	if ( ! $fresh && is_array( $saved ) ) {
		return $saved;
	}
	$problems = chkm_detect_page_cache( chkm_app_url() );
	set_transient( 'chkm_page_cache_check', $problems, 12 * HOUR_IN_SECONDS );
	return $problems;
}

/**
 * Ask for a page twice, as a signed-out visitor, and see whether a cache kept it.
 *
 * @param string $url Page address.
 * @return string[] Problem codes, empty when fine or when the site cannot reach itself.
 */
function chkm_detect_page_cache( $url ) {
	$problems = array();
	for ( $i = 0; $i < 2; $i++ ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'cookies'     => array(),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}
		$problems = chkm_page_cache_header_problems(
			array(
				'cache-control'   => (string) wp_remote_retrieve_header( $response, 'cache-control' ),
				'cf-cache-status' => (string) wp_remote_retrieve_header( $response, 'cf-cache-status' ),
				'x-cache'         => (string) wp_remote_retrieve_header( $response, 'x-cache' ),
				'age'             => (string) wp_remote_retrieve_header( $response, 'age' ),
			)
		);
	}
	return $problems;
}

/**
 * Read cache headers of a page that should never be stored.
 *
 * @param array<string,string> $headers cache-control, cf-cache-status, x-cache, age.
 * @return string[] Problem codes: cdn_hit, long_cache.
 */
function chkm_page_cache_header_problems( array $headers ) {
	$problems = array();
	$status   = strtoupper( (string) ( $headers['cf-cache-status'] ?? '' ) . ' ' . (string) ( $headers['x-cache'] ?? '' ) );
	if ( false !== strpos( $status, 'HIT' ) || (int) ( $headers['age'] ?? 0 ) > 0 ) {
		$problems[] = 'cdn_hit';
	}
	$control = strtolower( (string) ( $headers['cache-control'] ?? '' ) );
	if ( '' !== $control && false === strpos( $control, 'no-store' ) && false === strpos( $control, 'private' ) && false === strpos( $control, 'no-cache' ) ) {
		if ( preg_match( '/(?:s-)?max-age=(\d+)/', $control, $m ) && (int) $m[1] > 0 ) {
			$problems[] = 'long_cache';
		}
	}
	return $problems;
}

/**
 * What to tell an admin about a cache that keeps CheckMate's pages.
 *
 * @return string
 */
function chkm_page_cache_advice() {
	$path = (string) wp_parse_url( home_url( user_trailingslashit( CHKM_URL_BASE ) ), PHP_URL_PATH );
	/* translators: %s: address pattern such as /checkmate/* */
	return sprintf( __( 'A page cache (your host\'s, a caching plugin\'s or Cloudflare\'s) is storing CheckMate\'s pages and showing everyone the same copy, so people who sign in can still see the sign-in page, and sign-in forms go stale. Turn caching off for %s (a "Bypass cache" rule in Cloudflare, or your host\'s or caching plugin\'s exclusions), then clear the cache.', 'checkmate-checkin' ), trailingslashit( $path ) . '*' );
}

add_action( 'admin_notices', 'chkm_page_cache_notice' );
/** On CheckMate's screens, for admins: warn when a cache keeps the app page. */
function chkm_page_cache_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || ! current_user_can( 'manage_options' ) || false === strpos( (string) $screen->id, 'chkm-' ) ) {
		return;
	}
	if ( ! chkm_page_cache_problems() ) {
		return;
	}
	printf( '<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p></div>', esc_html__( 'CheckMate pages are being cached.', 'checkmate-checkin' ), esc_html( chkm_page_cache_advice() ) );
}

add_filter( 'site_status_tests', 'chkm_page_cache_site_health' );
/**
 * Site Health: "CheckMate pages are not cached".
 *
 * @param array $tests Tests.
 * @return array
 */
function chkm_page_cache_site_health( $tests ) {
	$tests['direct']['chkm_page_cache'] = array(
		'label' => __( 'CheckMate pages are not cached', 'checkmate-checkin' ),
		'test'  => 'chkm_page_cache_site_health_result',
	);
	return $tests;
}

/**
 * Result of the Site Health test.
 *
 * @return array
 */
function chkm_page_cache_site_health_result() {
	$problems = chkm_page_cache_problems( true );
	$result   = array(
		'label'       => __( 'CheckMate pages are not cached', 'checkmate-checkin' ),
		'status'      => 'good',
		'badge'       => array(
			'label' => 'CheckMate',
			'color' => 'blue',
		),
		'description' => '<p>' . esc_html__( 'Sign-in and check-in pages reach each visitor fresh.', 'checkmate-checkin' ) . '</p>',
		'test'        => 'chkm_page_cache',
	);
	if ( $problems ) {
		$result['label']          = __( 'CheckMate pages are being cached', 'checkmate-checkin' );
		$result['status']         = 'critical';
		$result['badge']['color'] = 'red';
		$result['description']    = '<p>' . esc_html( chkm_page_cache_advice() ) . '</p>';
	}
	return $result;
}
