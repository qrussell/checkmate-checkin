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
		var here = new URL( window.location.href ), arg = <?php echo wp_json_encode( CHKM_FRESH_ARG ); ?>, skip = <?php echo wp_json_encode( chkm_cache_skip_arg() ); ?>;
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
				if ( skip ) {
					here.searchParams.set( skip, '1' );
				}
				window.location.replace( here.toString() );
			}
		} ).catch( function () {} );
	} )();
	</script>
	<?php
}

/** Query argument some hosts' caches skip (GoDaddy Managed WordPress, among others). */
const CHKM_CACHE_SKIP_ARG = 'nocache';

/**
 * Whether a cache keeps the app page, looked up at most twice a day. When one
 * does and adding ?nocache=1 gets past it, CheckMate's links carry that from
 * then on (chkm_cache_skip_arg()), so nobody has to set anything.
 *
 * @param bool $fresh Look now instead of using the last answer.
 * @return string[] Problem codes: cdn_hit (a cache served a stored copy),
 *                  long_cache (the page goes out marked as storable).
 *                  Empty when CheckMate's links already get past the cache.
 */
function chkm_page_cache_problems( $fresh = false ) {
	$saved = get_transient( 'chkm_page_cache_check' );
	if ( ! $fresh && is_array( $saved ) ) {
		return $saved;
	}
	$state    = chkm_check_page_cache();
	$problems = '' !== $state['skip'] ? array() : $state['problems'];
	set_transient( 'chkm_page_cache_check', $problems, 12 * HOUR_IN_SECONDS );
	return $problems;
}

/**
 * Look at the app page as a signed-out visitor and save whether CheckMate's
 * links need ?nocache=1 to get past a cache.
 *
 * @return array{problems: string[], skip: string}
 */
function chkm_check_page_cache() {
	$GLOBALS['chkm_raw_links'] = true; // The plain address, as a visitor's old link or QR code has it.
	$url                       = chkm_app_url();
	unset( $GLOBALS['chkm_raw_links'] );
	$problems = chkm_detect_page_cache( $url );
	$skip     = '';
	if ( $problems && ! chkm_detect_page_cache( add_query_arg( CHKM_CACHE_SKIP_ARG, '1', $url ) ) ) {
		$skip = CHKM_CACHE_SKIP_ARG;
	}
	update_option(
		'chkm_cache_skip',
		array(
			'arg'     => $skip,
			'checked' => time(),
		)
	);
	return array(
		'problems' => $problems,
		'skip'     => $skip,
	);
}

/**
 * The query argument CheckMate's links carry to get past this site's page
 * cache, or '' when none is needed. Filter chkm_cache_skip_arg to force it.
 *
 * @return string
 */
function chkm_cache_skip_arg() {
	$saved = get_option( 'chkm_cache_skip', array() );
	$arg   = is_array( $saved ) && isset( $saved['arg'] ) ? (string) $saved['arg'] : '';
	return (string) apply_filters( 'chkm_cache_skip_arg', $arg );
}

/**
 * Whether a home_url() path is a CheckMate page that should get past the
 * cache. Not Google's return address (it must match Google Cloud Console
 * exactly), the service worker or the manifest.
 *
 * @param string $path Path given to home_url().
 * @return bool
 */
function chkm_is_cache_skip_path( $path ) {
	$base = preg_quote( CHKM_URL_BASE, '#' );
	$path = ltrim( (string) $path, '/' );
	return (bool) preg_match( '#^' . $base . '/#', $path ) && ! preg_match( '#^' . $base . '/(google/?|app/sw/?|app/sw\.js|app/manifest\.webmanifest)$#', $path );
}

add_filter( 'home_url', 'chkm_cache_skip_home_url', 10, 2 );
/**
 * Add ?nocache=1 to CheckMate's own page links when the host's cache needs it.
 *
 * @param string $url  URL.
 * @param string $path Path given to home_url().
 * @return string
 */
function chkm_cache_skip_home_url( $url, $path ) {
	if ( ! empty( $GLOBALS['chkm_raw_links'] ) || ! is_string( $path ) || ! chkm_is_cache_skip_path( $path ) ) {
		return $url;
	}
	$arg = chkm_cache_skip_arg();
	return '' !== $arg ? add_query_arg( $arg, '1', $url ) : $url;
}

add_action( 'init', 'chkm_schedule_page_cache_check' );
/** Look at the cache once a day, so links follow a host that starts or stops caching. */
function chkm_schedule_page_cache_check() {
	if ( ! wp_next_scheduled( 'chkm_page_cache_check' ) ) {
		wp_schedule_event( time() + MINUTE_IN_SECONDS, 'daily', 'chkm_page_cache_check' );
	}
}
add_action( 'chkm_page_cache_check', 'chkm_run_page_cache_check' );
/** The daily look. */
function chkm_run_page_cache_check() {
	chkm_page_cache_problems( true );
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
	$skip     = chkm_cache_skip_arg();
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
	if ( '' !== $skip ) {
		/* translators: %s: query argument such as ?nocache=1 */
		$result['description'] = '<p>' . esc_html( sprintf( __( 'This site\'s page cache stores pages, so CheckMate adds %s to the links to its own pages, which this cache skips. Old links and printed QR codes still work: their pages notice a signed-in visitor and load fresh.', 'checkmate-checkin' ), '?' . $skip . '=1' ) ) . '</p>';
	}
	if ( $problems ) {
		$result['label']          = __( 'CheckMate pages are being cached', 'checkmate-checkin' );
		$result['status']         = 'critical';
		$result['badge']['color'] = 'red';
		$result['description']    = '<p>' . esc_html( chkm_page_cache_advice() ) . '</p>';
	}
	return $result;
}

add_action( 'template_redirect', 'chkm_redirect_to_site_host', -20 );
/**
 * Send CheckMate pages opened on another name of the site (acocg.org when the
 * site is www.acocg.org) to the site's own address.
 *
 * WordPress does this for ordinary pages (redirect_canonical), but CheckMate
 * draws its pages before that runs, so they also answered on the other name.
 * Sign-in cookies belong to one name only: Google, the emailed links and
 * every CheckMate link sign people in on the site's address, so on the
 * other name they still looked signed out and were sent to sign in again,
 * over and over. Some hosts also cache the other name's pages.
 */
function chkm_redirect_to_site_host() {
	if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) && 'HEAD' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return;
	}
	$target = chkm_site_host_url( (string) ( $_SERVER['HTTP_HOST'] ?? '' ), (string) ( $_SERVER['REQUEST_URI'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared and rebuilt, never echoed.
	if ( '' === $target ) {
		return;
	}
	nocache_headers();
	wp_redirect( $target, 301 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the site's own address.
	exit;
}

/**
 * The address on the site's own host for a CheckMate page asked for on
 * another host, or '' when no move is needed.
 *
 * @param string $host        Host the request came to (Host header, may have a port).
 * @param string $request_uri Path and query of the request.
 * @return string
 */
function chkm_site_host_url( $host, $request_uri ) {
	$home      = wp_parse_url( home_url( '/' ) );
	$home_host = strtolower( (string) ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) );
	$host      = strtolower( trim( $host ) );
	if ( '' === $host || '' === $home_host || $host === $home_host ) {
		return '';
	}
	// Only the other name of the same site (www. or not): never send anyone to a host from the request.
	$bare = preg_replace( '/^www\./', '', $home_host );
	if ( preg_replace( '/^www\./', '', $host ) !== $bare ) {
		return '';
	}
	$path      = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
	$query     = (string) wp_parse_url( $request_uri, PHP_URL_QUERY );
	$home_path = rtrim( (string) ( $home['path'] ?? '' ), '/' );
	$ours      = 0 === strpos( $path, $home_path . '/' . CHKM_URL_BASE . '/' ) || $path === $home_path . '/' . CHKM_URL_BASE
		|| (bool) preg_match( '/(^|&)chkm_[a-z_]+=/', $query );
	if ( ! $ours ) {
		return '';
	}
	return ( $home['scheme'] ?? 'https' ) . '://' . $home_host . $request_uri;
}
