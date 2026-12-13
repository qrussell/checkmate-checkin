<?php
/**
 * "QR codes only": hide the app and the account page from people who just
 * browse to them, and protect website sign-ups.
 *
 * When the setting is on, /checkmate/app/, /checkmate/account/, a page
 * holding [checkmate_app] and the [checkmate_account] shortcode answer with
 * the site's normal 404, unless the visitor:
 *
 * - is signed in, or this device is a check-in station;
 * - came through a sign-in or sign-up link (/checkmate/go/<key>/, the link
 *   in the QR codes), a check-in or sign-up link of an activity, or a link
 *   that carries the pass (emails, the installed app's start address); or
 * - opens a link from an email that carries its own token: a workspace or
 *   co-parent invite, an email confirmation, a sign-in code, a Google link
 *   confirmation.
 *
 * WordPress's login page stays public, with Continue with Google on it: Google
 * signs in to an existing account from any device, but makes a new account
 * only for visitors who have the pass or an invite.
 *
 * Any of those leaves a "pass" cookie on the device for a year, so later
 * visits, and signing in again after signing out, keep working. The pass is
 * derived from the access key, so making a new key retires every printed QR
 * code and every pass at once. Signed-in people get their pass renewed.
 *
 * Website sign-ups (account sign-up and guest registration) can also ask for
 * a Cloudflare Turnstile check. They already have a hidden bot field, a limit
 * per visitor, email confirmation and the "needs approval" sign-up mode.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding the access settings. */
define( 'CHKM_ACCESS_OPTION', 'chkm_access' );

/** Option holding the key of the sign-in and sign-up links. */
define( 'CHKM_ACCESS_KEY_OPTION', 'chkm_access_key' );

/** Cookie that lets this device open the app and account page. */
define( 'CHKM_PASS_COOKIE', 'chkm_pass' );

/** How long the pass cookie lasts. */
define( 'CHKM_PASS_TTL', 365 * DAY_IN_SECONDS );

/** Cloudflare Turnstile endpoints. */
define( 'CHKM_TURNSTILE_SCRIPT', 'https://challenges.cloudflare.com/turnstile/v0/api.js' );
define( 'CHKM_TURNSTILE_VERIFY', 'https://challenges.cloudflare.com/turnstile/v0/siteverify' );

// ---------------------------------------------------------------------------
// Settings and pure helpers
// ---------------------------------------------------------------------------

/**
 * Access settings with defaults.
 *
 * @return array{qr_only: bool, turnstile_site_key: string, turnstile_secret: string}
 */
function chkm_get_access_settings() {
	$saved = get_option( CHKM_ACCESS_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();
	return array(
		'qr_only'            => ! empty( $saved['qr_only'] ),
		'turnstile_site_key' => (string) ( $saved['turnstile_site_key'] ?? '' ),
		'turnstile_secret'   => (string) ( $saved['turnstile_secret'] ?? '' ),
	);
}

/**
 * Clean submitted access settings. A blank Turnstile secret keeps the saved one.
 *
 * @param mixed $input Raw form values.
 * @param array $saved Current settings.
 * @return array
 */
function chkm_clean_access_settings( $input, array $saved ) {
	$input  = is_array( $input ) ? $input : array();
	$secret = trim( (string) ( $input['turnstile_secret'] ?? '' ) );
	return array(
		'qr_only'            => ! empty( $input['qr_only'] ),
		'turnstile_site_key' => preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $input['turnstile_site_key'] ?? '' ) ),
		'turnstile_secret'   => '' !== $secret ? preg_replace( '/[^A-Za-z0-9_\-]/', '', $secret ) : (string) ( $saved['turnstile_secret'] ?? '' ),
	);
}

/**
 * Whether "QR codes only" is on.
 *
 * @return bool
 */
function chkm_qr_only() {
	return chkm_get_access_settings()['qr_only'];
}

/**
 * Whether the Turnstile check is set up.
 *
 * @return bool
 */
function chkm_turnstile_ready() {
	$s = chkm_get_access_settings();
	return '' !== $s['turnstile_site_key'] && '' !== $s['turnstile_secret'];
}

/**
 * The key in the sign-in and sign-up links, created on first use.
 *
 * @return string
 */
function chkm_get_access_key() {
	$key = get_option( CHKM_ACCESS_KEY_OPTION );
	if ( ! chkm_is_well_formed_key( $key ) ) {
		$key = chkm_generate_secret_key();
		update_option( CHKM_ACCESS_KEY_OPTION, $key, false );
	}
	return $key;
}

/**
 * Replace the access key: printed sign-in and sign-up QR codes, and every
 * pass on people's devices, stop working. Signed-in people are not affected.
 *
 * @return string The new key.
 */
function chkm_regenerate_access_key() {
	$key = chkm_generate_secret_key();
	update_option( CHKM_ACCESS_KEY_OPTION, $key, false );
	return $key;
}

/**
 * The pass for a key: what the cookie and pass links hold. Never the key
 * itself, so a pass can't be turned back into a sign-up link.
 *
 * @param string $key  Access key.
 * @param string $salt Site secret.
 * @return string
 */
function chkm_pass_for_key( $key, $salt ) {
	return substr( hash_hmac( 'sha256', 'chkm_pass|' . $key, $salt ), 0, 40 );
}

/**
 * This site's current pass.
 *
 * @return string
 */
function chkm_current_pass() {
	return chkm_pass_for_key( chkm_get_access_key(), wp_salt( 'auth' ) );
}

/**
 * Whether a value is this site's current pass (timing-safe).
 *
 * @param mixed $value Value from a cookie or link.
 * @return bool
 */
function chkm_pass_matches( $value ) {
	return is_string( $value ) && 40 === strlen( $value ) && hash_equals( chkm_current_pass(), $value );
}

/**
 * The sign-in or sign-up link that QR codes carry. With "QR codes only" off,
 * the plain app or sign-up address.
 *
 * @param string $which signin or signup.
 * @param bool   $qr_only Whether "QR codes only" is on.
 * @param string $key     Access key.
 * @return string
 */
function chkm_access_link( $which, $qr_only = null, $key = null ) {
	$qr_only = null === $qr_only ? chkm_qr_only() : $qr_only;
	if ( ! $qr_only ) {
		return 'signup' === $which ? chkm_account_url( array( 'view' => 'signup' ) ) : chkm_app_url();
	}
	$key = null === $key ? chkm_get_access_key() : $key;
	if ( get_option( 'permalink_structure' ) ) {
		return home_url( user_trailingslashit( CHKM_URL_BASE . '/go/' . $key . ( 'signup' === $which ? '/signup' : '' ) ) );
	}
	$url = add_query_arg( 'chkm_go', $key, home_url( '/' ) );
	return 'signup' === $which ? add_query_arg( 'chkm_to', 'signup', $url ) : $url;
}

/**
 * A link that also carries the pass, for emails sent to one person, so it
 * opens on any of their devices.
 *
 * @param string $url Link.
 * @return string
 */
function chkm_with_pass( $url ) {
	return chkm_qr_only() ? add_query_arg( 'chkm_pass', chkm_current_pass(), $url ) : $url;
}

// ---------------------------------------------------------------------------
// Who may see the app and the account page
// ---------------------------------------------------------------------------

/**
 * Leave the pass on this device (once per request).
 */
function chkm_grant_pass() {
	$GLOBALS['chkm_pass_granted'] = true;
	if ( ! chkm_qr_only() || ! empty( $GLOBALS['chkm_pass_cookie_sent'] ) || headers_sent() ) {
		return;
	}
	$GLOBALS['chkm_pass_cookie_sent'] = true;
	setcookie(
		CHKM_PASS_COOKIE,
		chkm_current_pass(),
		array(
			'expires'  => time() + CHKM_PASS_TTL,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);
}

/**
 * Whether this visitor may see the app and the account page.
 *
 * @return bool
 */
function chkm_visitor_has_access() {
	if ( ! chkm_qr_only() || is_user_logged_in() || ! empty( $GLOBALS['chkm_pass_granted'] ) ) {
		return true;
	}
	$cookie = isset( $_COOKIE[ CHKM_PASS_COOKIE ] ) ? preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_COOKIE[ CHKM_PASS_COOKIE ] ) ) : '';
	if ( chkm_pass_matches( $cookie ) ) {
		return true;
	}
	return function_exists( 'chkm_current_station' ) && (bool) chkm_current_station();
}

/**
 * Whether the account page request carries an email link's own token, which
 * its handler checks: an email confirmation, a Google link confirmation, a
 * workspace or household invite, or a Google link waiting for a password.
 *
 * @return bool
 */
function chkm_account_request_has_token() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- these links carry their own single-use tokens.
	if ( isset( $_GET['chkm_verify'] ) || isset( $_GET['chkm_link_ok'] ) ) {
		return true;
	}
	if ( isset( $_GET['chkm_invite'] ) && chkm_get_invite( sanitize_text_field( wp_unslash( $_GET['chkm_invite'] ) ) ) ) {
		return true;
	}
	if ( isset( $_GET['chkm_ec'] ) && function_exists( 'chkm_email_code_get' ) && chkm_email_code_get( sanitize_text_field( wp_unslash( $_GET['chkm_ec'] ) ) ) ) {
		return true;
	}
	if ( isset( $_GET['chkm_link'] ) ) {
		$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['chkm_link'] ) );
		return '' !== $token && false !== get_transient( 'chkm_gl_' . hash( 'sha256', $token ) );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	return false;
}

/**
 * Gate for the app and the account page: true to go on, false after
 * answering with the site's 404.
 *
 * @param bool $account This is the account page (email links may open it).
 * @return bool
 */
function chkm_access_gate( $account = false ) {
	if ( ! chkm_qr_only() ) {
		return true;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the pass is a secret of its own.
	$pass = isset( $_GET['chkm_pass'] ) ? preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_GET['chkm_pass'] ) ) : '';
	if ( '' !== $pass && chkm_pass_matches( $pass ) ) {
		chkm_grant_pass();
		$url = remove_query_arg( 'chkm_pass' );
		wp_safe_redirect( $url );
		exit;
	}
	if ( is_user_logged_in() ) {
		chkm_grant_pass();
		return true;
	}
	if ( chkm_visitor_has_access() ) {
		return true;
	}
	if ( $account && chkm_account_request_has_token() ) {
		chkm_grant_pass();
		return true;
	}
	if ( ! $account && function_exists( 'chkm_app_request_has_reply_key' ) && chkm_app_request_has_reply_key() ) {
		// A family's reply link opens only its own conversation; no pass is granted.
		return true;
	}
	chkm_not_found();
	return false;
}

// ---------------------------------------------------------------------------
// The sign-in and sign-up links: /checkmate/go/<key>/ and /checkmate/go/<key>/signup/
// ---------------------------------------------------------------------------

add_action( 'init', 'chkm_register_access_rewrite' );
/** Route the sign-in and sign-up links. */
function chkm_register_access_rewrite() {
	add_rewrite_rule( '^' . CHKM_URL_BASE . '/go/([A-Za-z0-9]{' . CHKM_KEY_LENGTH . '})/signup/?$', 'index.php?chkm_go=$matches[1]&chkm_to=signup', 'top' );
	add_rewrite_rule( '^' . CHKM_URL_BASE . '/go/([A-Za-z0-9]{' . CHKM_KEY_LENGTH . '})/?$', 'index.php?chkm_go=$matches[1]', 'top' );
}

add_action( 'init', 'chkm_access_check_rewrite', 98 );
/** Sites updated from an earlier version don't know the sign-in links yet: rebuild the rules once. */
function chkm_access_check_rewrite() {
	$rules = get_option( 'rewrite_rules' );
	if ( is_array( $rules ) && $rules && ! isset( $rules[ '^' . CHKM_URL_BASE . '/go/([A-Za-z0-9]{' . CHKM_KEY_LENGTH . '})/?$' ] ) ) {
		update_option( 'chkm_flush_rewrites', 1 );
	}
}

add_filter( 'query_vars', 'chkm_access_query_vars' );
/**
 * Let WordPress read chkm_go and chkm_to.
 *
 * @param string[] $vars Public query vars.
 * @return string[]
 */
function chkm_access_query_vars( $vars ) {
	$vars[] = 'chkm_go';
	$vars[] = 'chkm_to';
	return $vars;
}

add_action( 'template_redirect', 'chkm_maybe_follow_access_link', -1 );
/** A sign-in or sign-up link: leave the pass and go on; a wrong key gets a 404. */
function chkm_maybe_follow_access_link() {
	$key = (string) get_query_var( 'chkm_go' );
	if ( '' === $key ) {
		return;
	}
	if ( ! chkm_is_well_formed_key( $key ) || ! hash_equals( chkm_get_access_key(), $key ) ) {
		chkm_not_found();
		return;
	}
	nocache_headers();
	chkm_grant_pass();
	$signup = 'signup' === get_query_var( 'chkm_to' );
	if ( $signup && ! is_user_logged_in() ) {
		wp_safe_redirect( chkm_account_url( array( 'view' => 'signup' ) ) );
	} else {
		wp_safe_redirect( chkm_app_url() );
	}
	exit;
}

// ---------------------------------------------------------------------------
// [checkmate_qr]: a sign-in or sign-up QR code for a website page
// ---------------------------------------------------------------------------

add_shortcode( 'checkmate_qr', 'chkm_qr_shortcode' );
/**
 * [checkmate_qr link="signin|signup" size="200" title="..."]: a QR code for
 * the sign-in or sign-up link, with the link under it for people reading on
 * their phone. [checkmate_qr link="workspace" id="12"]: the same for a
 * workspace's link (see includes/workspace-link.php).
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function chkm_qr_shortcode( $atts ) {
	$atts  = shortcode_atts(
		array(
			'link'  => 'signin',
			'id'    => 0,
			'size'  => 200,
			'title' => '',
		),
		$atts,
		'checkmate_qr'
	);
	$which = in_array( $atts['link'], array( 'signup', 'workspace' ), true ) ? $atts['link'] : 'signin';
	$size  = max( 120, min( 600, absint( $atts['size'] ) ) );
	if ( 'workspace' === $which ) {
		$ws = chkm_get_workspace( absint( $atts['id'] ) );
		if ( ! $ws || chkm_workspace_is_closed( $ws ) ) {
			return ''; // A closed workspace's link would only lead to "not found".
		}
		$url   = chkm_workspace_link( $ws );
		$title = '' !== $atts['title'] ? $atts['title'] : $ws->name;
	} else {
		$url   = chkm_access_link( $which );
		$title = '' !== $atts['title'] ? $atts['title'] : ( 'signup' === $which ? __( 'Create your account', 'checkmate-checkin' ) : __( 'Sign in to the app', 'checkmate-checkin' ) );
	}
	if ( '' === $url ) {
		return '';
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // A new key must show up at once.
	}
	$svg = chkm_qr_svg( $url, $size, $title );
	if ( '' === $svg ) {
		chkm_enqueue_access_qr(); // Too long for the server drawing: draw it in the browser.
	}
	ob_start();
	?>
	<figure class="chkm-access-qr" style="text-align:center;margin:1.5em auto;max-width:<?php echo esc_attr( (string) ( $size + 40 ) ); ?>px">
		<figcaption style="font-weight:600;margin-bottom:.5em"><?php echo esc_html( $title ); ?></figcaption>
		<?php if ( '' !== $svg ) : ?>
			<div class="chkm-qr-drawn" style="display:inline-block;background:#fff;padding:8px;line-height:0">
				<?php echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by chkm_qr_svg() from numbers and an escaped label. ?>
			</div>
		<?php else : ?>
			<div class="chkm-qr" data-url="<?php echo esc_attr( $url ); ?>" data-size="<?php echo esc_attr( (string) $size ); ?>" role="img" aria-label="<?php echo esc_attr( $title ); ?>" style="display:inline-block;background:#fff;padding:8px;line-height:0"></div>
		<?php endif; ?>
		<p style="margin:.5em 0 0;font-size:.9em">
			<?php esc_html_e( 'On this phone? Tap here instead:', 'checkmate-checkin' ); ?><br>
			<a href="<?php echo esc_url( $url ); ?>" rel="nofollow"><?php echo esc_html( 'signup' === $which ? __( 'Create an account', 'checkmate-checkin' ) : ( 'workspace' === $which ? __( 'Open it in the app', 'checkmate-checkin' ) : __( 'Open the app', 'checkmate-checkin' ) ) ); ?></a>
		</p>
	</figure>
	<?php
	return (string) ob_get_clean();
}

/**
 * A QR code for a link, drawn on the server as an SVG, so it shows whatever
 * the theme, page builder or caching and script-delay plugins do with
 * scripts. Same encoder and settings as assets/vendor/qrcode.js (error
 * correction M), so the code matches what the browser would draw.
 *
 * @param string $url   Link to encode.
 * @param int    $size  Width and height in pixels.
 * @param string $label Accessible name.
 * @return string SVG markup, or '' when the link is too long for the
 *                server encoder (it handles QR versions 1-10, up to 213 bytes).
 */
function chkm_qr_svg( $url, $size, $label ) {
	$qr = chkm_qr_path( $url, 2 );
	if ( ! $qr ) {
		return '';
	}
	$box  = $qr['box'];
	$size = (int) $size;
	return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $box . ' ' . $box . '" role="img" aria-label="' . esc_attr( $label ) . '" shape-rendering="crispEdges" style="display:block;max-width:100%;height:auto">'
		. '<rect width="' . $box . '" height="' . $box . '" fill="#fff"/><path d="' . $qr['path'] . '" fill="#000"/></svg>';
}

/**
 * A QR code as a PNG image (black on white), for emails and downloads. Plain
 * PHP: needs only zlib, not GD.
 *
 * @param string $text   Text to encode.
 * @param int    $scale  Pixels per module.
 * @param int    $margin Quiet zone, in modules.
 * @return string PNG bytes, or '' when the text can't be encoded.
 */
function chkm_qr_png( $text, $scale = 8, $margin = 4 ) {
	$matrix = chkm_qr_matrix( $text );
	if ( ! $matrix || ! function_exists( 'gzcompress' ) ) {
		return '';
	}
	$n     = count( $matrix );
	$scale = max( 1, (int) $scale );
	$m     = max( 0, (int) $margin );
	$side  = ( $n + 2 * $m ) * $scale;
	$raw   = '';
	for ( $y = 0; $y < $side; $y++ ) {
		$r    = intdiv( $y, $scale ) - $m;
		$line = "\0"; // Filter: none.
		for ( $x = 0; $x < $side; $x++ ) {
			$c     = intdiv( $x, $scale ) - $m;
			$dark  = $r >= 0 && $r < $n && $c >= 0 && $c < $n && $matrix[ $r ][ $c ];
			$line .= $dark ? "\0" : "\xff";
		}
		$raw .= $line;
	}
	$chunk = static function ( $type, $data ) {
		return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) );
	};
	return "\x89PNG\r\n\x1a\n"
		. $chunk( 'IHDR', pack( 'NNCCCCC', $side, $side, 8, 0, 0, 0, 0 ) )
		. $chunk( 'IDAT', gzcompress( $raw, 9 ) )
		. $chunk( 'IEND', '' );
}

/**
 * A QR code's modules: rows of booleans, true for dark.
 *
 * @param string $text Text to encode.
 * @return bool[][]|null
 */
function chkm_qr_matrix( $text ) {
	$qr = chkm_qr_make( $text );
	if ( ! $qr ) {
		return null;
	}
	$n   = $qr->getModuleCount();
	$out = array();
	for ( $r = 0; $r < $n; $r++ ) {
		for ( $c = 0; $c < $n; $c++ ) {
			$out[ $r ][ $c ] = (bool) $qr->isDark( $r, $c );
		}
	}
	return $out;
}

/**
 * A QR code as one SVG path, one unit per module (error correction M).
 *
 * @param string $url    Link to encode.
 * @param int    $margin Quiet zone around it, in modules.
 * @return array{path:string,box:int}|null Null when the link is empty or too long (QR versions 1-10).
 */
function chkm_qr_path( $url, $margin = 2 ) {
	$qr = chkm_qr_make( $url );
	if ( ! $qr ) {
		return null;
	}
	$n    = $qr->getModuleCount();
	$m    = (int) $margin;
	$path = '';
	for ( $r = 0; $r < $n; $r++ ) {
		for ( $c = 0; $c < $n; $c++ ) {
			if ( $qr->isDark( $r, $c ) ) {
				$path .= 'M' . ( $c + $m ) . ' ' . ( $r + $m ) . 'h1v1h-1z';
			}
		}
	}
	return array(
		'path' => $path,
		'box'  => $n + 2 * $m,
	);
}

/**
 * Build a QR code (error correction M, versions 1-10).
 *
 * @param string $url Text to encode.
 * @return \Chkm\QR\QRCode|null Null when the text is empty or too long.
 */
function chkm_qr_make( $url ) {
	require_once __DIR__ . '/vendor/qrcode.php';
	$url   = (string) $url;
	$level = \Chkm\QR\QR_ERROR_CORRECT_LEVEL_M;
	$type  = 0;
	for ( $t = 1; $t <= 10; $t++ ) {
		if ( strlen( $url ) <= \Chkm\QR\QRUtil::getMaxLength( $t, \Chkm\QR\QR_MODE_8BIT_BYTE, $level ) ) {
			$type = $t;
			break;
		}
	}
	if ( ! $type || '' === $url ) {
		return null;
	}
	$qr = new \Chkm\QR\QRCode();
	$qr->setTypeNumber( $type );
	$qr->setErrorCorrectLevel( $level );
	$qr->addData( $url, \Chkm\QR\QR_MODE_8BIT_BYTE );
	$qr->make();
	return $qr;
}

/** Load the QR code drawing for [checkmate_qr] and the settings page. */
function chkm_enqueue_access_qr() {
	wp_enqueue_script( 'chkm-qrcode', CHKM_URL . 'assets/vendor/qrcode.js', array(), '1.4.4', true );
	wp_enqueue_script( 'chkm-access-qr', CHKM_URL . 'assets/access-qr.js', array( 'chkm-qrcode' ), CHKM_VERSION, true );
}

// ---------------------------------------------------------------------------
// Cloudflare Turnstile on website sign-ups
// ---------------------------------------------------------------------------

/** The Turnstile box for a sign-up form, when it is set up. */
function chkm_render_turnstile() {
	if ( ! chkm_turnstile_ready() ) {
		return;
	}
	// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- the account page has no wp_head(); Cloudflare's script must load from Cloudflare.
	echo '<script src="' . esc_url( CHKM_TURNSTILE_SCRIPT ) . '" async defer></script>';
	echo '<div class="cf-turnstile" data-sitekey="' . esc_attr( chkm_get_access_settings()['turnstile_site_key'] ) . '" style="margin:12px 0"></div>';
}

/**
 * Whether the posted form passed the Turnstile check. Always true when it is
 * not set up. When Cloudflare can't be reached the form is refused, so a bot
 * can't get through by waiting for an outage.
 *
 * @param array $post Posted values.
 * @return bool
 */
function chkm_turnstile_passed( array $post ) {
	if ( ! chkm_turnstile_ready() ) {
		return true;
	}
	$token = (string) ( $post['cf-turnstile-response'] ?? '' );
	if ( '' === $token || strlen( $token ) > 2048 ) {
		return false;
	}
	$res = wp_remote_post(
		CHKM_TURNSTILE_VERIFY,
		array(
			'timeout' => 10,
			'body'    => array(
				'secret'   => chkm_get_access_settings()['turnstile_secret'],
				'response' => $token,
				'remoteip' => chkm_client_ip(),
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		return false;
	}
	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	return is_array( $body ) && ! empty( $body['success'] );
}
