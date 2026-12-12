<?php
/**
 * The app's home screen icon, made from the logo chosen under CheckMate →
 * Settings → Branding (or the website's logo when that is the choice).
 *
 * Logos are seldom square, so each icon is the logo centered on a square:
 * on the logo's own background color when its edges are solid, otherwise on
 * white, or on the branding's top bar color when the logo is light. The
 * "maskable" icons (Android shapes them as circles or rounded squares) keep
 * the logo inside the middle safe zone. The icons are made once with GD and
 * kept in uploads/checkmate-app-icons/; a new logo or color makes new ones.
 *
 * @package CheckMate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The image file to make the app icon from, or '' to keep the site icon or
 * CheckMate's own icon.
 *
 * @return string Absolute path.
 */
function chkm_app_icon_source() {
	$settings = chkm_get_branding_settings();
	$ids      = array();
	if ( 'custom' === $settings['source'] && $settings['logo_id'] ) {
		$ids[] = (int) $settings['logo_id'];
	} elseif ( in_array( $settings['source'], array( 'site', 'site_logo' ), true ) ) {
		// A site icon is made to be an app icon, so it comes first.
		$ids[] = (int) get_option( 'site_icon' );
		$ids[] = (int) get_theme_mod( 'custom_logo' );
	}
	foreach ( array_filter( $ids ) as $id ) {
		$file = (string) get_attached_file( $id );
		$type = '' !== $file && is_readable( $file ) ? wp_check_filetype( $file )['type'] : '';
		if ( in_array( $type, array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ), true ) && filesize( $file ) <= 8 * MB_IN_BYTES ) {
			return $file;
		}
	}
	return '';
}

/**
 * The app icons for the manifest and the home screen.
 *
 * @return array{icons:array[],apple:string,small:string}
 */
function chkm_app_icons() {
	static $out = null;
	if ( null !== $out ) {
		return $out;
	}
	$source = chkm_app_icon_source();
	$made   = array();
	if ( '' !== $source && function_exists( 'imagecreatetruecolor' ) ) {
		foreach ( array( '192', '512', '192m', '512m', '180a' ) as $kind ) {
			$url = chkm_app_icon_file( $source, (int) $kind, substr( $kind, -1 ) );
			if ( '' === $url ) {
				$made = array();
				break;
			}
			$made[ $kind ] = $url;
		}
	}
	if ( $made ) {
		$icons = array();
		foreach ( array( '192', '512' ) as $size ) {
			$icons[] = array(
				'src'     => $made[ $size ],
				'sizes'   => $size . 'x' . $size,
				'type'    => 'image/png',
				'purpose' => 'any',
			);
			$icons[] = array(
				'src'     => $made[ $size . 'm' ],
				'sizes'   => $size . 'x' . $size,
				'type'    => 'image/png',
				'purpose' => 'maskable',
			);
		}
		$out = array(
			'icons' => $icons,
			'apple' => $made['180a'],
			'small' => $made['192'],
		);
		return $out;
	}
	// No logo to use: the site icon, or CheckMate's own icon.
	$icons = array();
	foreach ( array( 192, 512 ) as $size ) {
		$site    = get_site_icon_url( $size );
		$icons[] = array(
			'src'     => '' !== $site ? $site : CHKM_URL . 'assets/app-icon-' . $size . '.png',
			'sizes'   => $size . 'x' . $size,
			'type'    => 'image/png',
			'purpose' => 'any',
		);
	}
	$apple = get_site_icon_url( 180 );
	$out   = array(
		'icons' => $icons,
		'apple' => '' !== $apple ? $apple : CHKM_URL . 'assets/app-icon-192.png',
		'small' => $icons[0]['src'],
	);
	return $out;
}

/**
 * Make (once) one icon and return its address, or '' when it cannot be made.
 *
 * @param string $source Logo file.
 * @param int    $size   Width and height.
 * @param string $kind   'm' maskable, 'a' Apple, anything else "any".
 * @return string URL.
 */
function chkm_app_icon_file( $source, $size, $kind ) {
	$uploads = wp_upload_dir( null, false );
	if ( ! empty( $uploads['error'] ) ) {
		return '';
	}
	$dir  = trailingslashit( $uploads['basedir'] ) . 'checkmate-app-icons';
	$url  = trailingslashit( $uploads['baseurl'] ) . 'checkmate-app-icons';
	$bar  = chkm_branding()['header'];
	$hash = substr( md5( $source . '|' . (int) filemtime( $source ) . '|' . $bar . '|2' ), 0, 12 );
	$name = $hash . '-' . $size . ( 'm' === $kind ? '-maskable' : ( 'a' === $kind ? '-apple' : '' ) ) . '.png';
	if ( is_readable( $dir . '/' . $name ) ) {
		return $url . '/' . $name;
	}
	if ( ! wp_mkdir_p( $dir ) ) {
		return '';
	}
	// Icons of an earlier logo or color are not needed any more.
	foreach ( (array) glob( $dir . '/*.png' ) as $old ) {
		if ( 0 !== strpos( basename( (string) $old ), $hash ) ) {
			wp_delete_file( (string) $old );
		}
	}
	$png = chkm_make_app_icon( $source, $size, 'm' === $kind ? 0.62 : ( 'a' === $kind ? 0.78 : 0.84 ), $bar );
	if ( '' === $png || false === file_put_contents( $dir . '/' . $name, $png ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a generated image in uploads.
		return '';
	}
	return $url . '/' . $name;
}

/**
 * A square PNG icon with the logo centered on it.
 *
 * @param string $source Logo file.
 * @param int    $size   Width and height.
 * @param float  $fill   Share of the square the logo may take.
 * @param string $bar    The branding's top bar color, for light logos.
 * @return string PNG bytes, or '' on failure.
 */
function chkm_make_app_icon( $source, $size, $fill, $bar ) {
	$data = file_get_contents( $source ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local upload.
	$logo = false !== $data ? @imagecreatefromstring( $data ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a broken image just gets no icon.
	if ( ! $logo ) {
		return '';
	}
	$bg                = chkm_app_icon_background( $logo, $bar );
	$w                 = imagesx( $logo );
	$h                 = imagesy( $logo );
	$box               = $size * $fill;
	$zoom              = min( $box / $w, $box / $h );
	$dw                = max( 1, (int) round( $w * $zoom ) );
	$dh                = max( 1, (int) round( $h * $zoom ) );
	$icon              = imagecreatetruecolor( $size, $size );
	list( $r, $g, $b ) = sscanf( $bg, '#%02x%02x%02x' );
	imagefill( $icon, 0, 0, imagecolorallocate( $icon, $r, $g, $b ) );
	imagealphablending( $icon, true );
	imagecopyresampled( $icon, $logo, (int) ( ( $size - $dw ) / 2 ), (int) ( ( $size - $dh ) / 2 ), 0, 0, $dw, $dh, $w, $h );
	ob_start();
	imagepng( $icon );
	$png = (string) ob_get_clean();
	imagedestroy( $icon );
	imagedestroy( $logo );
	return $png;
}

/**
 * The color behind the logo: its own edge color when the edges are solid
 * and of one color, else white, or the top bar color for a light logo that
 * would vanish on white.
 *
 * @param resource|GdImage $logo Logo image.
 * @param string           $bar  Top bar color.
 * @return string #rrggbb
 */
function chkm_app_icon_background( $logo, $bar ) {
	$w      = imagesx( $logo );
	$h      = imagesy( $logo );
	$step   = max( 1, (int) floor( min( $w, $h ) / 40 ) );
	$edges  = array();
	$solid  = true;
	$points = array();
	for ( $x = 0; $x < $w; $x += $step ) {
		$points[] = array( $x, 0 );
		$points[] = array( $x, $h - 1 );
	}
	for ( $y = 0; $y < $h; $y += $step ) {
		$points[] = array( 0, $y );
		$points[] = array( $w - 1, $y );
	}
	foreach ( $points as $p ) {
		$c = imagecolorsforindex( $logo, imagecolorat( $logo, $p[0], $p[1] ) );
		if ( $c['alpha'] > 10 ) {
			$solid = false;
			break;
		}
		$edges[] = array( $c['red'], $c['green'], $c['blue'] );
	}
	if ( $solid && $edges ) {
		$avg    = array_map(
			function ( $i ) use ( $edges ) {
				return (int) round( array_sum( array_column( $edges, $i ) ) / count( $edges ) );
			},
			array( 0, 1, 2 )
		);
		$spread = 0;
		foreach ( $edges as $e ) {
			$spread = max( $spread, abs( $e[0] - $avg[0] ) + abs( $e[1] - $avg[1] ) + abs( $e[2] - $avg[2] ) );
		}
		if ( $spread < 60 ) {
			return sprintf( '#%02x%02x%02x', $avg[0], $avg[1], $avg[2] );
		}
		return '#ffffff';
	}
	// See-through edges: how light is the logo itself?
	$sum   = 0.0;
	$count = 0;
	for ( $i = 0; $i < $w * $h; $i += $step * $step ) {
		$c = imagecolorsforindex( $logo, imagecolorat( $logo, $i % $w, intdiv( $i, $w ) ) );
		if ( $c['alpha'] < 64 ) {
			$sum += chkm_luminance( sprintf( '#%02x%02x%02x', $c['red'], $c['green'], $c['blue'] ) );
			++$count;
		}
	}
	return ( $count && $sum / $count > 0.6 ) ? chkm_clean_hex( $bar ) : '#ffffff';
}
