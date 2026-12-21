<?php
/**
 * Printable QR code posters for an activity.
 *
 * A poster carries the organization's logo and name, the activity's name, a
 * large QR code and short "how to check in" steps, in colors taken from the
 * brand and from the logo itself. Its look (theme) follows the kind of
 * program: Sunday kids at church, VBS, a classroom, youth, a serving team,
 * small groups or an event, each with its own drawings (see poster-art.php).
 * An activity that matches none of them gets the simple poster: logo,
 * organization, activity and QR code. The theme can be changed per activity.
 *
 * The poster is one SVG, drawn here, so the page can print it and the browser
 * can also save it as PDF, PNG or SVG (assets/poster.js).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/poster-art.php';

define( 'CHKM_POSTER_OPTION', 'chkm_poster_choices' );
define( 'CHKM_POSTER_STYLE_OPTION', 'chkm_poster_styles' );

/**
 * Poster layouts: the playful one with drawings, and two plainer ones.
 *
 * @return array<string,string>
 */
function chkm_poster_layouts() {
	return array(
		'playful' => __( 'Playful: drawings and a ribbon', 'checkmate-checkin' ),
		'clean'   => __( 'Clean: color band and plain type', 'checkmate-checkin' ),
		'bold'    => __( 'Bold: dark background', 'checkmate-checkin' ),
	);
}

/**
 * Where a poster's colors come from.
 *
 * @return array<string,string>
 */
function chkm_poster_color_sources() {
	return array(
		'brand'  => __( 'From the logo and branding', 'checkmate-checkin' ),
		'site'   => __( "This website's theme colors", 'checkmate-checkin' ),
		'custom' => __( 'Colors I pick', 'checkmate-checkin' ),
	);
}

/**
 * A poster's layout and colors, made safe.
 *
 * @param mixed $raw layout, colors (brand, site or custom), custom (three #rrggbb), logo (brand, site, own or none), logo_id (own logo).
 * @return array{layout:string,colors:string,custom:string[],logo:string,logo_id:int}
 */
function chkm_poster_clean_style( $raw ) {
	$raw    = is_array( $raw ) ? $raw : array();
	$layout = sanitize_key( (string) ( $raw['layout'] ?? '' ) );
	$colors = sanitize_key( (string) ( $raw['colors'] ?? '' ) );
	$custom = array();
	foreach ( array_slice( array_values( (array) ( $raw['custom'] ?? array() ) ), 0, 3 ) as $hex ) {
		$hex = chkm_clean_hex( $hex );
		if ( '' !== $hex ) {
			$custom[] = $hex;
		}
	}
	$logo = sanitize_key( (string) ( $raw['logo'] ?? '' ) );
	return array(
		'layout'  => isset( chkm_poster_layouts()[ $layout ] ) ? $layout : 'playful',
		'colors'  => isset( chkm_poster_color_sources()[ $colors ] ) ? $colors : 'brand',
		'custom'  => $custom,
		'logo'    => isset( chkm_poster_logo_sources()[ $logo ] ) ? $logo : 'brand',
		'logo_id' => absint( $raw['logo_id'] ?? 0 ),
	);
}

/**
 * Where a poster's logo comes from.
 *
 * @return array<string,string>
 */
function chkm_poster_logo_sources() {
	return array(
		'brand' => __( 'From the branding', 'checkmate-checkin' ),
		'site'  => __( "This website's logo", 'checkmate-checkin' ),
		'own'   => __( "This poster's own logo", 'checkmate-checkin' ),
		'none'  => __( 'No logo', 'checkmate-checkin' ),
	);
}

/**
 * Whether the signed-in person may change a poster's look, logo and colors.
 *
 * @param string $key Event id, "ws<id>", "room<id>" or "site".
 * @return bool
 */
function chkm_poster_may_style( $key ) {
	$key = (string) $key;
	if ( 'site' === $key ) {
		return current_user_can( CHKM_CAP_MANAGE_SETTINGS );
	}
	if ( preg_match( '/^ws(\d+)$/', $key, $m ) ) {
		return chkm_can( 'edit_workspace', (int) $m[1] );
	}
	if ( preg_match( '/^room(\d+)$/', $key, $m ) ) {
		$room = chkm_get_room( (int) $m[1] );
		return $room && chkm_may_print_door_posters( chkm_get_workspace( (int) $room->workspace_id ) );
	}
	$event = ctype_digit( $key ) ? chkm_get_event( (int) $key ) : null;
	return $event && chkm_can_in_event( 'manage_activities', $event );
}

/**
 * The layout and colors saved for a poster, else the site's default ones.
 *
 * @param string $key Event id, "ws<id>" or "site".
 * @return array{layout:string,colors:string,custom:string[]}
 */
function chkm_poster_style_for( $key ) {
	$all = (array) get_option( CHKM_POSTER_STYLE_OPTION, array() );
	return chkm_poster_clean_style( $all[ (string) $key ] ?? ( $all['default'] ?? array() ) );
}

/**
 * The layout and colors asked for on the poster page, saved for next time
 * when the person may change the poster.
 *
 * @param string $key      Event id, "ws<id>" or "site".
 * @param bool   $may_save Remember the choice.
 * @return array{layout:string,colors:string,custom:string[]}
 */
function chkm_poster_request_style( $key, $may_save ) {
	$style = chkm_poster_style_for( $key );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the poster page checks its nonce first.
	if ( ! isset( $_GET['layout'] ) && ! isset( $_GET['colors'] ) && ! isset( $_GET['logo'] ) ) {
		return $style;
	}
	$custom = array();
	foreach ( array( 'c1', 'c2', 'c3' ) as $c ) {
		if ( isset( $_GET[ $c ] ) ) {
			// A hex code typed without its "#" is fine too.
			$custom[] = chkm_parse_color( sanitize_text_field( wp_unslash( $_GET[ $c ] ) ) );
		}
	}
	$asked = chkm_poster_clean_style(
		array(
			'layout'  => isset( $_GET['layout'] ) ? sanitize_key( wp_unslash( $_GET['layout'] ) ) : $style['layout'],
			'colors'  => isset( $_GET['colors'] ) ? sanitize_key( wp_unslash( $_GET['colors'] ) ) : $style['colors'],
			'custom'  => $custom ? $custom : $style['custom'],
			'logo'    => isset( $_GET['logo'] ) ? sanitize_key( wp_unslash( $_GET['logo'] ) ) : $style['logo'],
			'logo_id' => $style['logo_id'],
		)
	);
	$all   = (array) get_option( CHKM_POSTER_STYLE_OPTION, array() );
	if ( $may_save ) {
		$all[ (string) $key ] = $asked;
	}
	// "Use for every poster": the default for posters nobody has styled yet.
	if ( isset( $_GET['make_default'] ) && current_user_can( CHKM_CAP_MANAGE_SETTINGS ) ) {
		// A poster's own logo stays with that poster.
		$all['default'] = 'own' === $asked['logo'] ? array_merge(
			$asked,
			array(
				'logo'    => 'brand',
				'logo_id' => 0,
			)
		) : $asked;
	}
	if ( $may_save || isset( $all['default'] ) ) {
		update_option( CHKM_POSTER_STYLE_OPTION, $all, false );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	return $asked;
}

/**
 * The colors a poster starts from for its color choice: the picked ones, the
 * website theme's usable colors, or none (then the branding and logo).
 *
 * @param array $style From chkm_poster_clean_style().
 * @return string[]
 */
function chkm_poster_start_colors( array $style ) {
	if ( 'custom' === $style['colors'] ) {
		return $style['custom'];
	}
	if ( 'site' !== $style['colors'] ) {
		return array();
	}
	$palette = chkm_site_palette();
	$first   = chkm_pick_brand_color( $palette );
	$out     = '' !== $first ? array( $first ) : array();
	foreach ( $palette as $hex ) {
		if ( count( $out ) >= 3 ) {
			break;
		}
		if ( ! chkm_color_is_usable( $hex ) ) {
			continue;
		}
		$hsl = chkm_hex_hsl( $hex );
		foreach ( $out as $have ) {
			$h = chkm_hex_hsl( $have );
			$d = abs( $h[0] - $hsl[0] );
			if ( min( $d, 360 - $d ) < 28 && abs( $h[2] - $hsl[2] ) < 0.25 ) {
				continue 2;
			}
		}
		$out[] = $hex;
	}
	return $out;
}

/**
 * The poster themes.
 *
 * Each has a label, the ribbon line, whether it is for children, and its
 * drawings: beside the QR code (sides) and around the title (title).
 * A drawing is [ name, x, y, size, rotate, color, seed ] on a Letter page
 * 850 units wide (see chkm_art_place()).
 *
 * @return array<string,array>
 */
function chkm_poster_themes() {
	$stars = array(
		array( 'star', 92, 236, 46, -12, 'sun' ),
		array( 'sparkle', 140, 300, 30, 0, 'c2' ),
		array( 'star', 760, 312, 42, 14, 'c3' ),
		array( 'sparkle', 712, 228, 32, 0, 'c1' ),
		array( 'dot', 70, 330, 12, 0, 'c1' ),
		array( 'dot', 792, 222, 12, 0, 'sun' ),
	);
	$kids  = __( 'Mobile check-in · Fast, safe & easy', 'checkmate-checkin' );
	$all   = __( 'Mobile check-in · Quick & easy', 'checkmate-checkin' );
	$t     = array(
		'kids_church'  => array(
			'label'  => __( 'Kids at church', 'checkmate-checkin' ),
			'ribbon' => $kids,
			'kids'   => true,
			'sides'  => array(
				array( 'church', 120, 560, 160 ),
				array( 'kid', 112, 745, 140, 0, 'c2', 1 ),
				array( 'sun', 735, 545, 125 ),
				array( 'kid', 740, 745, 140, 0, 'c3', 2 ),
				array( 'heart', 196, 660, 38, -10, 'c3' ),
				array( 'rainbow', 668, 640, 70, 0 ),
			),
			'title'  => $stars,
		),
		'vbs'          => array(
			'label'  => __( 'VBS or summer camp', 'checkmate-checkin' ),
			'ribbon' => $kids,
			'kids'   => true,
			'sides'  => array(
				array( 'tent', 118, 560, 150, 0, 'c2' ),
				array( 'campfire', 120, 745, 110 ),
				array( 'compass', 735, 545, 115, 12 ),
				array( 'kid', 740, 745, 140, 0, 'c1', 4 ),
				array( 'flag', 205, 650, 56, 8, 'c3' ),
			),
			'title'  => $stars,
		),
		'classroom'    => array(
			'label'  => __( 'Classroom or daycare', 'checkmate-checkin' ),
			'ribbon' => $kids,
			'kids'   => true,
			'sides'  => array(
				array( 'block', 100, 540, 100, -8, 'c1', 0 ),
				array( 'block', 150, 640, 86, 6, 'c2', 1 ),
				array( 'apple', 112, 760, 110, 0, 'c3' ),
				array( 'pencil', 740, 540, 140, 0 ),
				array( 'book', 738, 670, 120, 0, 'c2' ),
				array( 'crayon', 745, 780, 100, 10, 'c1' ),
			),
			'title'  => $stars,
		),
		'youth'        => array(
			'label'  => __( 'Youth group', 'checkmate-checkin' ),
			'ribbon' => $all,
			'kids'   => false,
			'sides'  => array(
				array( 'note', 112, 560, 120, 0, 'c1' ),
				array( 'splat', 118, 740, 130, 0, 'c3' ),
				array( 'bubble', 738, 555, 125, 0, 'c2' ),
				array( 'bolt', 740, 745, 120, 12, 'sun' ),
			),
			'title'  => $stars,
		),
		'volunteers'   => array(
			'label'  => __( 'Serving team', 'checkmate-checkin' ),
			'ribbon' => __( 'Thank you for serving!', 'checkmate-checkin' ),
			'kids'   => false,
			'sides'  => array(
				array( 'badge', 112, 560, 120, -8, 'c1' ),
				array( 'grownup', 115, 750, 140, 0, 'c2', 1 ),
				array( 'clipboard', 738, 555, 120, 8, 'c3' ),
				array( 'cup', 738, 760, 110, 0, 'c1' ),
				array( 'heart', 205, 650, 44, -10, 'c2' ),
			),
			'title'  => $stars,
		),
		'small_groups' => array(
			'label'  => __( 'Small group or class', 'checkmate-checkin' ),
			'ribbon' => $all,
			'kids'   => false,
			'sides'  => array(
				array( 'bible', 112, 560, 120, -8, 'c1' ),
				array( 'cup', 116, 750, 115, 0, 'c2' ),
				array( 'bubble', 738, 555, 120, 0, 'c3' ),
				array( 'house', 738, 750, 130, 0, 'c1' ),
			),
			'title'  => $stars,
		),
		'celebration'  => array(
			'label'  => __( 'Event or party', 'checkmate-checkin' ),
			'ribbon' => $all,
			'kids'   => false,
			'sides'  => array(
				array( 'balloon', 100, 560, 140, -8, 'c1' ),
				array( 'balloon', 160, 600, 120, 8, 'c3' ),
				array( 'ticket', 116, 760, 120, 0, 'c2' ),
				array( 'balloon', 740, 560, 140, 8, 'c2' ),
				array( 'star', 735, 755, 100, 10, 'sun' ),
			),
			'title'  => $stars,
		),
		'simple'       => array(
			'label'  => __( 'Simple: name and QR code only', 'checkmate-checkin' ),
			'ribbon' => '',
			'kids'   => false,
			'sides'  => array(),
			'title'  => array(),
		),
	);
	/**
	 * Filter the poster themes.
	 *
	 * @param array $t Themes (see chkm_poster_themes()).
	 */
	return apply_filters( 'chkm_poster_themes', $t );
}

/**
 * A theme suggested by words in a name (VBS, youth, serving...), or ''.
 *
 * @param string $name Activity or workspace name.
 * @return string Theme key or ''.
 */
function chkm_poster_theme_from_name( $name ) {
	$title = strtolower( remove_accents( (string) $name ) );
	$words = array(
		'vbs'          => array( 'vbs', 'vacation bible', 'camp', 'escuela biblica' ),
		'youth'        => array( 'youth', 'teen', 'student ministr', 'jovenes', 'juvenil' ),
		'volunteers'   => array( 'volunteer', 'serving', 'serve team', 'voluntari', 'servidores' ),
		'small_groups' => array( 'small group', 'bible study', 'life group', 'grupo', 'estudio biblico' ),
		'celebration'  => array( 'party', 'festival', 'picnic', 'celebrat', 'fiesta', 'concert', 'fair', 'banquet', 'potluck' ),
	);
	foreach ( $words as $theme => $list ) {
		foreach ( $list as $word ) {
			if ( false !== strpos( $title, $word ) ) {
				return $theme;
			}
		}
	}
	return '';
}

/**
 * The theme a poster starts with: from the activity's name and the kind of
 * program (the setup wizard's ready-made programs), else the simple poster.
 *
 * @param object $event Event row.
 * @return string Theme key.
 */
function chkm_poster_auto_theme( $event ) {
	$by_name = chkm_poster_theme_from_name( (string) $event->title );
	if ( '' !== $by_name ) {
		return $by_name;
	}
	$workspace = chkm_event_workspace( $event );
	$org       = ! empty( $event->organization_id ) ? chkm_get_organization( $event->organization_id ) : null;
	$org_type  = $org ? (string) $org->org_type : '';
	if ( 'kids' === $event->preset || ( $workspace && 'kids' === $workspace->ws_type ) ) {
		return in_array( $org_type, array( 'school', 'daycare' ), true ) ? 'classroom' : 'kids_church';
	}
	if ( $workspace && 'volunteer' === $workspace->ws_type ) {
		return 'volunteers';
	}
	return 'simple';
}

/**
 * The theme chosen for an activity's poster, or the automatic one.
 *
 * @param object $event Event row.
 * @return string
 */
function chkm_poster_theme_for( $event ) {
	$choices = (array) get_option( CHKM_POSTER_OPTION, array() );
	$key     = (string) ( $choices[ (int) $event->id ] ?? '' );
	return isset( chkm_poster_themes()[ $key ] ) ? $key : chkm_poster_auto_theme( $event );
}

/**
 * Remember the theme picked for an activity ('' goes back to automatic).
 *
 * @param int|string $event_id Event id, or "ws<id>" for a workspace.
 * @param string     $theme    Theme key or ''.
 */
function chkm_poster_save_theme( $event_id, $theme ) {
	$choices = (array) get_option( CHKM_POSTER_OPTION, array() );
	// Activities are kept by id, workspaces as "ws<id>".
	$key = is_int( $event_id ) || ctype_digit( (string) $event_id ) ? (int) $event_id : (string) $event_id;
	if ( '' === $theme || ! isset( chkm_poster_themes()[ $theme ] ) ) {
		unset( $choices[ $key ] );
	} else {
		$choices[ $key ] = $theme;
	}
	update_option( CHKM_POSTER_OPTION, $choices, false );
}

// ---------------------------------------------------------------------------
// Colors from the brand and the logo
// ---------------------------------------------------------------------------

/**
 * Hue (0-360), saturation and lightness (0-1) of a color.
 *
 * @param int $r Red.
 * @param int $g Green.
 * @param int $b Blue.
 * @return float[]
 */
function chkm_rgb_hsl( $r, $g, $b ) {
	$r  /= 255;
	$g  /= 255;
	$b  /= 255;
	$max = max( $r, $g, $b );
	$min = min( $r, $g, $b );
	$l   = ( $max + $min ) / 2;
	if ( $max === $min ) {
		return array( 0.0, 0.0, $l );
	}
	$d = $max - $min;
	$s = $l > 0.5 ? $d / ( 2 - $max - $min ) : $d / ( $max + $min );
	if ( $max === $r ) {
		$h = ( $g - $b ) / $d + ( $g < $b ? 6 : 0 );
	} elseif ( $max === $g ) {
		$h = ( $b - $r ) / $d + 2;
	} else {
		$h = ( $r - $g ) / $d + 4;
	}
	return array( $h * 60, $s, $l );
}

/**
 * A color from hue, saturation and lightness.
 *
 * @param float $h Hue 0-360.
 * @param float $s Saturation 0-1.
 * @param float $l Lightness 0-1.
 * @return string #rrggbb
 */
function chkm_hsl_hex( $h, $s, $l ) {
	$h   = fmod( fmod( $h, 360 ) + 360, 360 ) / 360;
	$hue = function ( $p, $q, $t ) {
		$t = $t < 0 ? $t + 1 : ( $t > 1 ? $t - 1 : $t );
		if ( $t < 1 / 6 ) {
			return $p + ( $q - $p ) * 6 * $t;
		}
		if ( $t < 1 / 2 ) {
			return $q;
		}
		if ( $t < 2 / 3 ) {
			return $p + ( $q - $p ) * ( 2 / 3 - $t ) * 6;
		}
		return $p;
	};
	if ( 0.0 === (float) $s ) {
		$r = $g = $b = $l; // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments.Found
	} else {
		$q = $l < 0.5 ? $l * ( 1 + $s ) : $l + $s - $l * $s;
		$p = 2 * $l - $q;
		$r = $hue( $p, $q, $h + 1 / 3 );
		$g = $hue( $p, $q, $h );
		$b = $hue( $p, $q, $h - 1 / 3 );
	}
	return sprintf( '#%02x%02x%02x', round( $r * 255 ), round( $g * 255 ), round( $b * 255 ) );
}

/**
 * Two colors mixed.
 *
 * @param string $a      #rrggbb.
 * @param string $b      #rrggbb.
 * @param float  $amount Share of $a, 0-1.
 * @return string
 */
function chkm_mix_hex( $a, $b, $amount ) {
	$x = chkm_hex_rgb( $a );
	$y = chkm_hex_rgb( $b );
	if ( ! $x || ! $y ) {
		return $a;
	}
	$out = '#';
	for ( $i = 0; $i < 3; $i++ ) {
		$out .= sprintf( '%02x', round( $x[ $i ] * $amount + $y[ $i ] * ( 1 - $amount ) ) );
	}
	return $out;
}

/**
 * Hue of a color.
 *
 * @param string $hex #rrggbb.
 * @return float[] Hue, saturation, lightness.
 */
function chkm_hex_hsl( $hex ) {
	$rgb = chkm_hex_rgb( $hex );
	return $rgb ? chkm_rgb_hsl( $rgb[0], $rgb[1], $rgb[2] ) : array( 0.0, 0.0, 0.0 );
}

/**
 * The main colors of an image file: its most used colorful colors, most used
 * first, each a clearly different hue. White, black and grays are left out.
 *
 * @param string $file Image path (PNG, JPEG, GIF or WebP).
 * @param int    $max  Colors wanted.
 * @return string[] #rrggbb colors; none without GD or for an unreadable file.
 */
function chkm_image_palette( $file, $max = 3 ) {
	if ( ! function_exists( 'imagecreatefromstring' ) || ! is_readable( $file ) || filesize( $file ) > 8 * MB_IN_BYTES ) {
		return array();
	}
	$cache_key = 'chkm_pal_' . md5( $file . '|' . filemtime( $file ) . '|' . $max );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- local upload; a file that is not an image just gets no palette.
	$img = @imagecreatefromstring( (string) file_get_contents( $file ) );
	if ( ! $img ) {
		return array();
	}
	$small = imagecreatetruecolor( 64, 64 );
	imagealphablending( $small, false );
	imagesavealpha( $small, true );
	imagefill( $small, 0, 0, imagecolorallocatealpha( $small, 0, 0, 0, 127 ) );
	imagecopyresampled( $small, $img, 0, 0, 0, 0, 64, 64, imagesx( $img ), imagesy( $img ) );
	$buckets = array();
	$opaque  = 0;
	for ( $y = 0; $y < 64; $y++ ) {
		for ( $x = 0; $x < 64; $x++ ) {
			$px = imagecolorat( $small, $x, $y );
			if ( ( ( $px >> 24 ) & 127 ) > 64 ) {
				continue;
			}
			++$opaque;
			$r               = ( $px >> 16 ) & 255;
			$g               = ( $px >> 8 ) & 255;
			$b               = $px & 255;
			list( , $s, $l ) = chkm_rgb_hsl( $r, $g, $b );
			if ( $s < 0.22 || $l > 0.9 || $l < 0.1 ) {
				continue;
			}
			$key = ( $r >> 5 ) . '-' . ( $g >> 5 ) . '-' . ( $b >> 5 );
			if ( ! isset( $buckets[ $key ] ) ) {
				$buckets[ $key ] = array( 0, 0, 0, 0 );
			}
			$buckets[ $key ][0] += $r;
			$buckets[ $key ][1] += $g;
			$buckets[ $key ][2] += $b;
			++$buckets[ $key ][3];
		}
	}
	uasort(
		$buckets,
		function ( $a, $b ) {
			return $b[3] <=> $a[3];
		}
	);
	$out  = array();
	$hues = array();
	foreach ( $buckets as $bucket ) {
		if ( $bucket[3] < max( 3, $opaque * 0.01 ) || count( $out ) >= $max ) {
			break;
		}
		$r   = (int) round( $bucket[0] / $bucket[3] );
		$g   = (int) round( $bucket[1] / $bucket[3] );
		$b   = (int) round( $bucket[2] / $bucket[3] );
		$hsl = chkm_rgb_hsl( $r, $g, $b );
		foreach ( $hues as $h ) {
			$d = abs( $h - $hsl[0] );
			if ( min( $d, 360 - $d ) < 28 ) {
				continue 2;
			}
		}
		$hues[] = $hsl[0];
		$out[]  = sprintf( '#%02x%02x%02x', $r, $g, $b );
	}
	set_transient( $cache_key, $out, MONTH_IN_SECONDS );
	return $out;
}

/**
 * The logo a poster shows: the brand's logo attachment (large size) and its
 * original file, for its colors. Without a logo in the branding, the
 * website's own logo or site icon.
 *
 * @param int        $org_id Branding key (see chkm_branding_org_id()).
 * @param array      $brand  From chkm_branding().
 * @param string|int $pick   '' for the branding's, 'site' for the website's, 'none', or an image attachment id.
 * @return array{url:string,file:string,data:string,width:int,height:int}
 */
function chkm_poster_logo( $org_id, array $brand, $pick = '' ) {
	$out = array(
		'url'    => (string) $brand['logo'],
		'file'   => '',
		'data'   => '',
		'width'  => 0,
		'height' => 0,
	);
	if ( 'none' === $pick ) {
		$out['url'] = '';
		return $out;
	}
	$settings = chkm_branding_settings_for( $org_id )[0];
	$id       = 0;
	if ( is_int( $pick ) && $pick > 0 ) {
		// This poster's own logo.
		$out['url'] = '';
		$id         = $pick;
	} elseif ( 'site' === $pick ) {
		$out['url'] = '';
		$settings   = array( 'source' => 'site' );
	}
	if ( $id ) {
		$settings = array( 'source' => 'own' );
	}
	if ( 'custom' === $settings['source'] ) {
		$id = (int) $settings['logo_id'];
	} elseif ( in_array( $settings['source'], array( 'site', 'site_logo' ), true ) ) {
		$id = (int) get_theme_mod( 'custom_logo' );
		$id = $id ? $id : (int) get_option( 'site_icon' );
	}
	// No logo in the branding: the poster takes the website's own logo
	// (Appearance → Customize → Site Identity), or else its site icon.
	if ( '' === $out['url'] && ! $id ) {
		$id = (int) get_theme_mod( 'custom_logo' );
		$id = $id ? $id : (int) get_option( 'site_icon' );
	}
	if ( '' === $out['url'] && ! ( $id && wp_attachment_is_image( $id ) ) ) {
		return $out;
	}
	if ( $id && wp_attachment_is_image( $id ) ) {
		$src  = wp_get_attachment_image_src( $id, 'large' );
		$file = (string) get_attached_file( $id );
		if ( $src ) {
			$out['url']    = (string) $src[0];
			$out['width']  = (int) $src[1];
			$out['height'] = (int) $src[2];
		}
		$out['file'] = is_readable( $file ) ? $file : '';
	}
	// The poster carries the logo inside it, so saving it as an image or PDF keeps it.
	$uploads = wp_get_upload_dir();
	$local   = '';
	if ( 0 === strpos( $out['url'], $uploads['baseurl'] ) ) {
		$local = $uploads['basedir'] . substr( $out['url'], strlen( $uploads['baseurl'] ) );
		$real  = realpath( $local );
		$base  = realpath( $uploads['basedir'] );
		$local = ( $real && $base && 0 === strpos( $real, $base ) && is_readable( $real ) ) ? $real : '';
	}
	if ( '' !== $local && filesize( $local ) <= 2 * MB_IN_BYTES ) {
		$type = wp_check_filetype( $local );
		if ( in_array( $type['type'], array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/svg+xml' ), true ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- local upload, inlined as a data: URL so the poster prints offline.
			$out['data'] = 'data:' . $type['type'] . ';base64,' . base64_encode( (string) file_get_contents( $local ) );
			if ( ! $out['width'] && 'image/svg+xml' !== $type['type'] ) {
				$size          = @getimagesize( $local ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$out['width']  = $size ? (int) $size[0] : 0;
				$out['height'] = $size ? (int) $size[1] : 0;
			}
		}
		if ( '' === $out['file'] ) {
			$out['file'] = $local;
		}
	}
	return $out;
}

/**
 * The poster's colors: c1 (the app color, or the logo's main color when the
 * app keeps CheckMate blue), c2 and c3 (the logo's other colors, or ones that
 * go with c1), their tints, and darker shades for text and bands.
 *
 * @param array    $brand     From chkm_branding().
 * @param string   $logo_file Logo file, '' for none.
 * @param string[] $start     Colors to use first, in place of the brand and logo (the website's or picked ones).
 * @return array<string,string>
 */
function chkm_poster_colors( array $brand, $logo_file, array $start = array() ) {
	$colors = array_slice( array_values( array_filter( array_map( 'chkm_clean_hex', $start ) ) ), 0, 3 );
	$logo   = ( ! $colors && '' !== $logo_file ) ? chkm_image_palette( $logo_file, 3 ) : array();
	if ( $colors ) {
		$brand = array_merge(
			$brand,
			array(
				'primary' => '',
				'header'  => '',
			)
		);
	} elseif ( 'default' !== $brand['source'] && CHKM_DEFAULT_PRIMARY !== $brand['header'] ) {
		$colors[] = $brand['header'];
	} elseif ( 'default' !== $brand['source'] && CHKM_DEFAULT_PRIMARY !== $brand['primary'] ) {
		$colors[] = $brand['primary'];
	}
	foreach ( array_merge( $logo, array( $brand['primary'], $brand['header'] ) ) as $hex ) {
		$hex = chkm_clean_hex( $hex );
		if ( '' === $hex ) {
			continue;
		}
		$hsl = chkm_hex_hsl( $hex );
		foreach ( $colors as $have ) {
			$h = chkm_hex_hsl( $have );
			$d = abs( $h[0] - $hsl[0] );
			if ( min( $d, 360 - $d ) < 28 && abs( $h[2] - $hsl[2] ) < 0.25 ) {
				continue 2;
			}
		}
		$colors[] = $hex;
	}
	if ( ! $colors ) {
		$colors[] = CHKM_DEFAULT_PRIMARY;
	}
	// Fill up to three with hues that go with the first.
	$base = chkm_hex_hsl( $colors[0] );
	$s    = max( 0.55, $base[1] );
	$l    = min( 0.5, max( 0.38, $base[2] ) );
	foreach ( array( 150, -100, 60 ) as $turn ) {
		if ( count( $colors ) >= 3 ) {
			break;
		}
		$colors[] = chkm_hsl_hex( $base[0] + $turn, $s, $l );
	}
	$out = array();
	foreach ( array( 1, 2, 3 ) as $i ) {
		$c              = $colors[ $i - 1 ];
		$out[ "c$i" ]   = $c;
		$out[ "t$i" ]   = chkm_mix_hex( $c, '#ffffff', 0.14 );
		$out[ "m$i" ]   = chkm_mix_hex( $c, '#ffffff', 0.45 );
		$out[ "d$i" ]   = chkm_readable_on_white( $c );
		$out[ "ink$i" ] = chkm_ink_for( $c );
	}
	// The dark band and the title's outline: the darkest brand color, deepened.
	$dark = $out['c1'];
	foreach ( array( $out['c2'], $out['c3'] ) as $c ) {
		if ( chkm_luminance( $c ) < chkm_luminance( $dark ) ) {
			$dark = $c;
		}
	}
	$out['dark'] = chkm_luminance( $dark ) > 0.08 ? chkm_mix_hex( $dark, '#10131f', 0.55 ) : $dark;
	return $out;
}

// ---------------------------------------------------------------------------
// Drawing the poster
// ---------------------------------------------------------------------------

/**
 * Paper sizes, in hundredths of an inch.
 *
 * @return array<string,array{label:string,w:int,h:int,css:string}>
 */
function chkm_poster_papers() {
	return array(
		'letter' => array(
			'label' => __( 'Letter (8.5 × 11 in)', 'checkmate-checkin' ),
			'w'     => 850,
			'h'     => 1100,
			'css'   => 'letter',
		),
		'a4'     => array(
			'label' => __( 'A4', 'checkmate-checkin' ),
			'w'     => 827,
			'h'     => 1169,
			'css'   => 'A4',
		),
	);
}

/** Letter in the Americas, else A4. */
function chkm_poster_default_paper() {
	$locale = get_user_locale();
	return preg_match( '/^(en_US|en_CA|es_MX|es_US|es_CO|es_VE|es_CL|es_PR|es_GT|es_CR|es_PE|es_DO|fr_CA|pt_BR)/', $locale ) ? 'letter' : 'a4';
}

/**
 * Break text into lines that fit a width, at a font size (an estimate the
 * page's script redoes with real font widths).
 *
 * @param string $text  Text.
 * @param float  $size  Font size.
 * @param float  $width Line width.
 * @param float  $em    Average letter width, in em.
 * @return string[]
 */
function chkm_poster_wrap( $text, $size, $width, $em = 0.56 ) {
	$max   = max( 4, (int) floor( $width / ( $size * $em ) ) );
	$words = preg_split( '/\s+/u', trim( (string) $text ) );
	$lines = array();
	$line  = '';
	foreach ( $words as $word ) {
		$try = '' === $line ? $word : $line . ' ' . $word;
		if ( '' !== $line && mb_strlen( $try ) > $max ) {
			$lines[] = $line;
			$line    = $word;
		} else {
			$line = $try;
		}
	}
	if ( '' !== $line ) {
		$lines[] = $line;
	}
	return $lines;
}

/**
 * The largest font size, from $sizes, at which text fits $max_lines lines.
 *
 * @param string $text      Text.
 * @param int[]  $sizes     Sizes, largest first.
 * @param float  $width     Line width.
 * @param int    $max_lines Lines allowed.
 * @param float  $em        Average letter width, in em.
 * @param int    $multi     Largest size for more than one line; 0 for any.
 * @return array{0:int,1:string[]} Size and lines.
 */
function chkm_poster_fit( $text, array $sizes, $width, $max_lines, $em, $multi = 0 ) {
	foreach ( $sizes as $size ) {
		$lines = chkm_poster_wrap( $text, $size, $width, $em );
		if ( count( $lines ) <= $max_lines && ( ! $multi || 1 === count( $lines ) || $size <= $multi ) ) {
			return array( $size, $lines );
		}
	}
	$size = end( $sizes );
	return array( $size, array_slice( chkm_poster_wrap( $text, $size, $width, $em ), 0, $max_lines ) );
}

/**
 * An SVG <text> of one or more centered lines, which the page's script can
 * change and re-fit (data-* attributes).
 *
 * @param string $field   Text field name (title, ribbon, welcome...).
 * @param string $text    Text.
 * @param array  $o       x, y (center of the block), width, sizes[], lines, em, class, line (line height factor), words (color words), multi (see chkm_poster_fit()), attrs.
 * @return string
 */
function chkm_poster_text( $field, $text, array $o ) {
	$o                    = array_merge(
		array(
			'lines' => 1,
			'em'    => 0.56,
			'line'  => 1.15,
			'class' => '',
			'words' => array(),
			'multi' => 0,
			'attrs' => '',
		),
		$o
	);
	list( $size, $lines ) = chkm_poster_fit( $text, $o['sizes'], $o['width'], $o['lines'], $o['em'], $o['multi'] );
	$lh                   = $size * $o['line'];
	$first                = $o['y'] - ( count( $lines ) - 1 ) * $lh / 2 + $size * 0.35;
	$out                  = '<text class="' . esc_attr( $o['class'] ) . '" x="' . $o['x'] . '" y="' . round( $first, 1 ) . '" font-size="' . $size . '" text-anchor="middle"'
		. ' data-field="' . esc_attr( $field ) . '" data-text="' . esc_attr( $text ) . '" data-cy="' . $o['y'] . '" data-width="' . $o['width'] . '" data-sizes="' . esc_attr( implode( ',', $o['sizes'] ) ) . '"'
		. ' data-lines="' . (int) $o['lines'] . '" data-line="' . $o['line'] . '"' . ( $o['multi'] ? ' data-multi="' . (int) $o['multi'] . '"' : '' ) . ( $o['words'] ? ' data-words="' . esc_attr( implode( ',', $o['words'] ) ) . '"' : '' ) . $o['attrs'] . '>';
	$n                    = 0;
	foreach ( $lines as $i => $line ) {
		$out .= '<tspan x="' . $o['x'] . '"' . ( $i ? ' dy="' . round( $lh, 1 ) . '"' : '' ) . '>';
		if ( $o['words'] ) {
			$parts = explode( ' ', $line );
			foreach ( $parts as $j => $word ) {
				$out .= '<tspan fill="' . esc_attr( $o['words'][ $n % count( $o['words'] ) ] ) . '">' . esc_html( $word . ( $j < count( $parts ) - 1 ? ' ' : '' ) ) . '</tspan>';
				++$n;
			}
		} else {
			$out .= esc_html( $line );
		}
		$out .= '</tspan>';
	}
	return $out . '</text>';
}

/**
 * The texts on an activity's poster, which people can change on the page.
 *
 * @param object $event Event row.
 * @param array  $theme Theme (see chkm_poster_themes()).
 * @param string $org   Organization name.
 * @return array<string,string>
 */
function chkm_poster_texts( $event, array $theme, $org ) {
	$kids  = $theme['kids'] || 'kids' === $event->preset;
	$where = array_filter( array( chkm_event_when( $event ), (string) $event->location ) );
	/* translators: %s: activity name */
	$welcome = __( 'Welcome to %s! Please scan to check in.', 'checkmate-checkin' );
	if ( $kids ) {
		/* translators: %s: activity name */
		$welcome = __( 'Welcome to %s! Please scan to check in your child.', 'checkmate-checkin' );
	}
	$texts = array(
		'title'   => (string) $event->title,
		'ribbon'  => (string) $theme['ribbon'],
		'welcome' => sprintf( $welcome, $event->title ),
		'when'    => implode( ' · ', $where ),
		'scan'    => __( 'Scan with your phone camera to check in', 'checkmate-checkin' ),
		'note1'   => __( 'Check-ins are kept private and secure with CheckMate.', 'checkmate-checkin' ),
		'note2'   => $kids
			? __( 'Need help? Just ask any of our kids volunteers!', 'checkmate-checkin' )
			: __( 'Need help? Just ask anyone on our team!', 'checkmate-checkin' ),
		'step1'   => __( 'Open camera', 'checkmate-checkin' ),
		'step1b'  => __( "Open your phone's camera", 'checkmate-checkin' ),
		'step2'   => __( 'Scan the code', 'checkmate-checkin' ),
		'step2b'  => __( 'Point it at the QR code', 'checkmate-checkin' ),
		'step3'   => __( 'Enter info', 'checkmate-checkin' ),
		'step3b'  => $kids ? __( 'Pick your kids or fill out the form', 'checkmate-checkin' ) : __( 'Pick your name or fill out the form', 'checkmate-checkin' ),
		'step4'   => __( 'All set!', 'checkmate-checkin' ),
		'step4b'  => ! empty( $event->secure_checkout ) ? __( 'Keep your pickup code for pickup', 'checkmate-checkin' ) : __( "You're checked in", 'checkmate-checkin' ),
		'footer'  => $org,
	);
	/**
	 * Filter a poster's texts.
	 *
	 * @param array  $texts Texts by field.
	 * @param object $event Event row.
	 */
	return apply_filters( 'chkm_poster_texts', $texts, $event );
}

/**
 * The poster as one SVG document.
 *
 * @param object $event     Event row.
 * @param string $theme_key Theme key.
 * @param string $paper_key Paper key.
 * @param array  $style     Layout and colors (see chkm_poster_clean_style()).
 * @return string
 */
function chkm_poster_svg( $event, $theme_key, $paper_key, array $style = array() ) {
	return chkm_poster_draw(
		array(
			'style'  => $style,
			'title'  => (string) $event->title,
			'url'    => chkm_event_url( $event ),
			'org_id' => chkm_branding_org_id( $event ),
			'texts'  => function ( array $theme, $org ) use ( $event ) {
				return chkm_poster_texts( $event, $theme, $org );
			},
		),
		$theme_key,
		$paper_key
	);
}

/**
 * Draw a poster for anything with a QR link: an activity, or a workspace's
 * sign-in or sign-up link.
 *
 * @param array  $subject   title, url (what the QR code holds), org_id (for the branding), texts (callable( array $theme, string $org ): array, see chkm_poster_texts()), style (layout and colors, see chkm_poster_clean_style()).
 * @param string $theme_key Theme key.
 * @param string $paper_key Paper key.
 * @return string
 */
function chkm_poster_draw( array $subject, $theme_key, $paper_key ) {
	$themes = chkm_poster_themes();
	$theme  = $themes[ $theme_key ] ?? $themes['simple'];
	$simple = ! $theme['sides'] && '' === $theme['ribbon'];
	$papers = chkm_poster_papers();
	$paper  = $papers[ $paper_key ] ?? $papers['letter'];
	$w      = $paper['w'];
	$h      = $paper['h'];
	$cx     = $w / 2;
	$org_id = (int) $subject['org_id'];
	$brand  = chkm_branding( $org_id );
	$style  = chkm_poster_clean_style( $subject['style'] ?? array() );
	$pick   = array(
		'brand' => '',
		'site'  => 'site',
		'none'  => 'none',
		'own'   => $style['logo_id'] ? $style['logo_id'] : '',
	)[ $style['logo'] ];
	$logo   = chkm_poster_logo( $org_id, $brand, $pick );
	$col    = chkm_poster_colors( $brand, $logo['file'], chkm_poster_start_colors( $style ) );
	// The poster page offers these as the starting point for "Colors I pick".
	$GLOBALS['chkm_poster_last_colors'] = array( $col['c1'], $col['c2'], $col['c3'] );
	$texts                              = call_user_func( $subject['texts'], $theme, $brand['name'] );
	$qr                                 = chkm_qr_path( $subject['url'], 0 );
	$host                               = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$host                               = preg_replace( '/^www\./', '', $host );
	// A4 is taller: share the extra height out between the parts.
	$extra = $h - 1100;
	$dx    = ( $w - 850 ) / 2;
	$font  = "'Trebuchet MS','Segoe UI',system-ui,-apple-system,Roboto,Arial,sans-serif";
	$round = "'Arial Rounded MT Bold','Varela Round','Nunito','Fredoka','Trebuchet MS','Segoe UI',system-ui,Arial,sans-serif";

	$svg  = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" class="chkm-poster-svg" viewBox="0 0 ' . $w . ' ' . $h . '" width="' . ( $w / 100 ) . 'in" height="' . ( $h / 100 ) . 'in" role="img" aria-label="' . esc_attr( $subject['title'] ) . '">';
	$svg .= '<style>text{font-family:' . $font . ';white-space:pre}.chkm-r{font-family:' . $round . ';font-weight:900}.chkm-b{font-weight:800}</style>';
	$svg .= '<rect width="' . $w . '" height="' . $h . '" fill="#fff"/>';
	if ( 'playful' !== $style['layout'] ) {
		$ctx = compact( 'w', 'h', 'cx', 'extra', 'brand', 'logo', 'col', 'texts', 'qr', 'host', 'theme' );
		$svg = 'bold' === $style['layout'] ? chkm_poster_layout_bold( $svg, $ctx ) : chkm_poster_layout_clean( $svg, $ctx );
		return chkm_poster_finish( $svg . '</svg>', $col );
	}

	// Top: logo and organization name, with the website under it.
	$y      = 36;
	$logo_h = 0;
	$logo_w = 0;
	if ( '' !== $logo['url'] ) {
		$logo_h = 118;
		$ratio  = ( $logo['width'] && $logo['height'] ) ? $logo['width'] / $logo['height'] : 1;
		$logo_w = min( 300, (int) round( $logo_h * $ratio ) );
		$logo_h = (int) round( $logo_w / $ratio );
	}
	$show_name = $brand['show_name'] || '' === $logo['url'];
	$name_w    = $show_name ? min( 460, max( 200, mb_strlen( $brand['name'] ) * 22 ) ) : 0;
	$gap       = ( $logo_w && $show_name ) ? 26 : 0;
	$left      = $cx - ( $logo_w + $gap + $name_w ) / 2;
	if ( $logo_w ) {
		$svg .= '<image x="' . round( $left, 1 ) . '" y="' . ( $y + ( 118 - $logo_h ) / 2 ) . '" width="' . $logo_w . '" height="' . $logo_h . '" preserveAspectRatio="xMidYMid meet" href="' . esc_attr( '' !== $logo['data'] ? $logo['data'] : $logo['url'] ) . '"/>';
	}
	if ( $show_name ) {
		$nx   = $left + $logo_w + $gap + $name_w / 2;
		$svg .= chkm_poster_text(
			'org',
			$brand['name'],
			array(
				'x'     => round( $nx, 1 ),
				'y'     => $y + 46,
				'width' => $name_w,
				'sizes' => array( 44, 38, 32, 28 ),
				'lines' => 2,
				'em'    => 0.55,
				'line'  => 1.05,
				'class' => 'chkm-b',
				'attrs' => ' fill="' . esc_attr( $col['dark'] ) . '" letter-spacing="0.5"',
			)
		);
		if ( '' !== $host ) {
			$svg .= '<text x="' . round( $nx, 1 ) . '" y="' . ( $y + 112 ) . '" font-size="22" text-anchor="middle" fill="#3b3f52">' . esc_html( $host ) . '</text>';
		}
	}

	if ( $simple ) {
		// Simple: name, QR code, one line, a band at the foot.
		$svg .= chkm_poster_text(
			'title',
			$texts['title'],
			array(
				'x'     => $cx,
				'y'     => 270 + $extra * 0.2,
				'width' => $w - 140,
				'sizes' => array( 76, 66, 56, 48, 40 ),
				'lines' => 2,
				'em'    => 0.58,
				'line'  => 1.08,
				'class' => 'chkm-b',
				'attrs' => ' fill="' . esc_attr( $col['d1'] ) . '"',
			)
		);
		if ( '' !== $texts['when'] ) {
			$svg .= '<text x="' . $cx . '" y="' . ( 362 + $extra * 0.2 ) . '" font-size="24" text-anchor="middle" fill="#3b3f52" data-field="when">' . esc_html( $texts['when'] ) . '</text>';
		}
		$size = 470;
		$top  = 392 + $extra * 0.45;
		$svg .= '<rect x="' . ( $cx - $size / 2 - 14 ) . '" y="' . ( $top - 14 ) . '" width="' . ( $size + 28 ) . '" height="' . ( $size + 28 ) . '" rx="26" fill="#fff" stroke="' . esc_attr( $col['c1'] ) . '" stroke-width="10"/>';
		$svg .= chkm_poster_qr( $qr, $cx - $size / 2 + 22, $top + 22, $size - 44 );
		$svg .= '<text x="' . $cx . '" y="' . ( $top + $size + 66 ) . '" font-size="30" text-anchor="middle" fill="#2b2d42" class="chkm-b" data-field="scan">' . esc_html( $texts['scan'] ) . '</text>';
		$svg .= '<rect x="0" y="' . ( $h - 64 ) . '" width="' . $w . '" height="64" fill="' . esc_attr( $col['c1'] ) . '"/>';
		$svg .= '<text x="' . $cx . '" y="' . ( $h - 24 ) . '" font-size="24" text-anchor="middle" class="chkm-b" fill="' . esc_attr( $col['ink1'] ) . '" data-field="footer">' . esc_html( strtoupper( $texts['footer'] ) . ( '' !== $host ? '  ·  ' . $host : '' ) ) . '</text>';
		return chkm_poster_finish( $svg . '</svg>', $col );
	}

	// Themed: playful title with drawings around it.
	$ty  = 252 + $extra * 0.15;
	$art = '';
	foreach ( $theme['title'] as $p ) {
		if ( ! empty( $p[3] ) ) {
			$p[1] += $dx;
			$p[2] += $extra * 0.15;
			$art  .= chkm_art_place( $p );
		}
	}
	if ( preg_match( '/king|queen|royal|princes|reino|rey/i', remove_accents( $subject['title'] ) ) ) {
		$art .= chkm_art_place( array( 'crown', 70 + $dx, 180 + $extra * 0.15, 62, -14 ) ) . chkm_art_place( array( 'crown', 780 + $dx, 180 + $extra * 0.15, 62, 14 ) );
	}
	$svg .= $art;
	$svg .= chkm_poster_text(
		'title',
		$texts['title'],
		array(
			'x'     => $cx,
			'y'     => $ty,
			'width' => $w - 250,
			'sizes' => array( 92, 80, 72, 64, 56, 48, 42 ),
			'lines' => 2,
			'multi' => 72,
			'em'    => 0.62,
			'line'  => 1.0,
			'class' => 'chkm-r',
			'words' => array( $col['c1'], $col['c2'], $col['c3'], '#f5b82e' ),
			'attrs' => ' stroke="' . esc_attr( $col['dark'] ) . '" stroke-width="9" stroke-linejoin="round" paint-order="stroke" letter-spacing="1"',
		)
	);

	// Ribbon.
	$ry   = 360 + $extra * 0.25;
	$rw   = 600;
	$rl   = $cx - $rw / 2;
	$svg .= '<path d="M' . ( $rl - 44 ) . ' ' . ( $ry + 8 ) . 'h70v44h-70l18-22z" fill="#e0a11b"/><path d="M' . ( $rl + $rw + 44 ) . ' ' . ( $ry + 8 ) . 'h-70v44h70l-18-22z" fill="#e0a11b"/>';
	$svg .= '<path d="M' . ( $rl + 4 ) . ' ' . ( $ry + 52 ) . 'l22 10v-10zM' . ( $rl + $rw - 4 ) . ' ' . ( $ry + 52 ) . 'l-22 10v-10z" fill="#a66f00"/>';
	$svg .= '<rect x="' . $rl . '" y="' . $ry . '" width="' . $rw . '" height="52" fill="#f8c23a"/>';
	$svg .= chkm_poster_text(
		'ribbon',
		strtoupper( $texts['ribbon'] ),
		array(
			'x'     => $cx,
			'y'     => $ry + 26,
			'width' => $rw - 40,
			'sizes' => array( 28, 25, 22, 19 ),
			'em'    => 0.6,
			'class' => 'chkm-b',
			'attrs' => ' fill="#2b2d42" data-upper="1"',
		)
	);
	$svg .= chkm_poster_text(
		'welcome',
		$texts['welcome'],
		array(
			'x'     => $cx,
			'y'     => $ry + 80,
			'width' => $w - 120,
			'sizes' => array( 28, 25, 22, 20 ),
			'em'    => 0.5,
			'attrs' => ' fill="#2b2d42"',
		)
	);

	// Drawings beside the QR code, then the framed code.
	$qy = 470 + $extra * 0.45;
	foreach ( $theme['sides'] as $p ) {
		$p[1] += ( $p[1] < 425 ? 0 : 2 * $dx );
		$p[2] += $extra * 0.45;
		$svg  .= chkm_art_place( $p );
	}
	$fs   = 350;
	$fx   = $cx - $fs / 2;
	$svg .= '<defs><clipPath id="chkm-frame"><rect x="' . $fx . '" y="' . $qy . '" width="' . $fs . '" height="' . $fs . '" rx="30"/></clipPath></defs>';
	$svg .= '<rect x="' . ( $fx + 6 ) . '" y="' . ( $qy + 10 ) . '" width="' . $fs . '" height="' . $fs . '" rx="30" fill="' . esc_attr( $col['dark'] ) . '" opacity=".25"/>';
	$svg .= '<g clip-path="url(#chkm-frame)"><rect x="' . $fx . '" y="' . $qy . '" width="' . $fs . '" height="' . $fs . '" fill="' . esc_attr( $col['dark'] ) . '"/>'
		. '<path d="M' . $fx . ' ' . $qy . 'h' . ( $fs * 0.62 ) . 'L' . $fx . ' ' . ( $qy + $fs * 0.78 ) . 'z" fill="' . esc_attr( $col['c1'] ) . '"/></g>';
	$svg .= '<rect x="' . ( $fx + 12 ) . '" y="' . ( $qy + 12 ) . '" width="' . ( $fs - 24 ) . '" height="' . ( $fs - 24 ) . '" rx="22" fill="#fff"/>';
	$svg .= chkm_poster_qr( $qr, $fx + 46, $qy + 40, $fs - 92 );
	$svg .= chkm_art_place( array( 'star', $fx + 36, $qy + 44, 26, -10, 'flame' ) ) . chkm_art_place( array( 'star', $fx + $fs - 34, $qy + $fs - 52, 28, 12, 'sun' ) )
		. chkm_art_place( array( 'camera', $fx + $fs - 36, $qy + 40, 36, 0, 'dark' ) );
	// "Powered by" tab on the frame's lower edge.
	$tw   = 230;
	$svg .= '<rect x="' . ( $cx - $tw / 2 ) . '" y="' . ( $qy + $fs - 18 ) . '" width="' . $tw . '" height="36" rx="10" fill="#fff" stroke="' . esc_attr( $col['c1'] ) . '" stroke-width="3"/>';
	$svg .= '<text x="' . $cx . '" y="' . ( $qy + $fs + 6 ) . '" font-size="17" text-anchor="middle" fill="#2b2d42">' . esc_html__( 'Powered by CheckMate', 'checkmate-checkin' ) . '</text>';

	// Four steps over a striped band.
	$sy     = $qy + $fs + 50 + $extra * 0.2;
	$svg   .= '<rect x="0" y="' . ( $sy + 40 ) . '" width="' . $w . '" height="35" fill="' . esc_attr( $col['dark'] ) . '"/><rect x="0" y="' . ( $sy + 75 ) . '" width="' . $w . '" height="' . ( $h - 120 - $sy - 75 ) . '" fill="' . esc_attr( $col['c1'] ) . '"/>';
	$colors = array( $col['c1'], '#e8901c', $col['c2'], $col['c3'] );
	$icons  = array( 'i_phone', 'i_qr', 'i_form', 'i_done' );
	$cw     = ( $w - 80 - 3 * 16 ) / 4;
	for ( $i = 0; $i < 4; $i++ ) {
		$x    = 40 + $i * ( $cw + 16 );
		$svg .= '<rect x="' . $x . '" y="' . ( $sy + 18 ) . '" width="' . $cw . '" height="90" rx="14" fill="#fff" stroke="' . esc_attr( $colors[ $i ] ) . '" stroke-width="4"/>';
		$svg .= '<circle cx="' . ( $x + $cw / 2 ) . '" cy="' . ( $sy + 14 ) . '" r="30" fill="' . esc_attr( $colors[ $i ] ) . '" stroke="#fff" stroke-width="4"/>';
		$svg .= chkm_art_place( array( $icons[ $i ], $x + $cw / 2, $sy + 14, 40 ) );
		$svg .= chkm_poster_text(
			'step' . ( $i + 1 ),
			( $i + 1 ) . '. ' . strtoupper( $texts[ 'step' . ( $i + 1 ) ] ),
			array(
				'x'     => $x + $cw / 2,
				'y'     => $sy + 52,
				'width' => $cw - 16,
				'sizes' => array( 19, 17, 15 ),
				'em'    => 0.62,
				'class' => 'chkm-b',
				'attrs' => ' fill="#2b2d42" data-upper="1" data-prefix="' . ( $i + 1 ) . '. "',
			)
		);
		$svg .= chkm_poster_text(
			'step' . ( $i + 1 ) . 'b',
			$texts[ 'step' . ( $i + 1 ) . 'b' ],
			array(
				'x'     => $x + $cw / 2,
				'y'     => $sy + 83,
				'width' => $cw - 18,
				'sizes' => array( 15, 14, 13 ),
				'lines' => 2,
				'em'    => 0.5,
				'line'  => 1.2,
				'attrs' => ' fill="#3b3f52"',
			)
		);
	}

	// Dark band with a short note, then the foot band.
	$by   = $h - 120;
	$svg .= '<rect x="0" y="' . $by . '" width="' . $w . '" height="66" fill="' . esc_attr( $col['dark'] ) . '"/>';
	$svg .= '<text x="' . $cx . '" y="' . ( $by + 27 ) . '" font-size="19" text-anchor="middle" fill="#fff" data-field="note1">' . esc_html( $texts['note1'] ) . '</text>';
	$svg .= '<text x="' . $cx . '" y="' . ( $by + 52 ) . '" font-size="19" text-anchor="middle" fill="#fff" data-field="note2">' . esc_html( $texts['note2'] ) . '</text>';
	$svg .= '<rect x="0" y="' . ( $h - 54 ) . '" width="' . $w . '" height="54" fill="' . esc_attr( $col['c1'] ) . '"/>';
	$foot = strtoupper( $texts['footer'] ) . ( '' !== $host ? '  ·  ' . $host : '' ) . ( '' !== $texts['when'] ? '  ·  ' . $texts['when'] : '' );
	$svg .= '<text x="' . $cx . '" y="' . ( $h - 20 ) . '" font-size="' . ( mb_strlen( $foot ) > 60 ? 17 : 21 ) . '" text-anchor="middle" class="chkm-b" fill="' . esc_attr( $col['ink1'] ) . '" data-field="footer">' . esc_html( $foot ) . '</text>';
	return chkm_poster_finish( $svg . '</svg>', $col );
}

/**
 * The logo and organization name at the top of the plainer layouts.
 *
 * @param array  $c    Poster context (see chkm_poster_draw()).
 * @param string $ink  Color of the name and website.
 * @param bool   $chip Put the logo on a white card (on a colored background).
 * @return string
 */
function chkm_poster_head( array $c, $ink, $chip ) {
	$y      = 36;
	$logo   = $c['logo'];
	$logo_h = 0;
	$logo_w = 0;
	if ( '' !== $logo['url'] ) {
		$logo_h = 110;
		$ratio  = ( $logo['width'] && $logo['height'] ) ? $logo['width'] / $logo['height'] : 1;
		$logo_w = min( 280, (int) round( $logo_h * $ratio ) );
		$logo_h = (int) round( $logo_w / $ratio );
	}
	$show_name = $c['brand']['show_name'] || '' === $logo['url'];
	$name_w    = $show_name ? min( 460, max( 200, mb_strlen( $c['brand']['name'] ) * 22 ) ) : 0;
	$gap       = ( $logo_w && $show_name ) ? 30 : 0;
	$left      = $c['cx'] - ( $logo_w + $gap + $name_w ) / 2;
	$svg       = '';
	if ( $logo_w ) {
		$ly = $y + ( 118 - $logo_h ) / 2;
		if ( $chip ) {
			$svg .= '<rect x="' . round( $left - 12, 1 ) . '" y="' . round( $ly - 10, 1 ) . '" width="' . ( $logo_w + 24 ) . '" height="' . ( $logo_h + 20 ) . '" rx="16" fill="#fff"/>';
		}
		$svg .= '<image x="' . round( $left, 1 ) . '" y="' . $ly . '" width="' . $logo_w . '" height="' . $logo_h . '" preserveAspectRatio="xMidYMid meet" href="' . esc_attr( '' !== $logo['data'] ? $logo['data'] : $logo['url'] ) . '"/>';
	}
	if ( $show_name ) {
		$nx   = $left + $logo_w + $gap + $name_w / 2;
		$svg .= chkm_poster_text(
			'org',
			$c['brand']['name'],
			array(
				'x'     => round( $nx, 1 ),
				'y'     => $y + 46,
				'width' => $name_w,
				'sizes' => array( 44, 38, 32, 28 ),
				'lines' => 2,
				'em'    => 0.55,
				'line'  => 1.05,
				'class' => 'chkm-b',
				'attrs' => ' fill="' . esc_attr( $ink ) . '" letter-spacing="0.5"',
			)
		);
		if ( '' !== $c['host'] ) {
			$svg .= '<text x="' . round( $nx, 1 ) . '" y="' . ( $y + 112 ) . '" font-size="22" text-anchor="middle" fill="' . esc_attr( $ink ) . '" opacity=".85">' . esc_html( $c['host'] ) . '</text>';
		}
	}
	return $svg;
}

/**
 * The four numbered steps of the plainer layouts.
 *
 * @param array  $c      Poster context.
 * @param float  $sy     Top of the step numbers.
 * @param string $ink    Text color.
 * @param string $soft   Second line color.
 * @param string $stroke Box outline, '' for none.
 * @return string
 */
function chkm_poster_plain_steps( array $c, $sy, $ink, $soft, $stroke ) {
	$col    = $c['col'];
	$colors = array( $col['c1'], $col['c2'], $col['c3'], '#f5b82e' );
	$cw     = ( $c['w'] - 80 - 3 * 16 ) / 4;
	$svg    = '';
	for ( $i = 0; $i < 4; $i++ ) {
		$x  = 40 + $i * ( $cw + 16 );
		$mx = $x + $cw / 2;
		if ( '' !== $stroke ) {
			$svg .= '<rect x="' . $x . '" y="' . ( $sy + 4 ) . '" width="' . $cw . '" height="96" rx="14" fill="none" stroke="' . esc_attr( $stroke ) . '" stroke-opacity=".35" stroke-width="2"/>';
		}
		$svg .= '<circle cx="' . $mx . '" cy="' . $sy . '" r="22" fill="' . esc_attr( $colors[ $i ] ) . '"/>';
		$svg .= '<text x="' . $mx . '" y="' . ( $sy + 8 ) . '" font-size="22" text-anchor="middle" class="chkm-b" fill="' . esc_attr( chkm_ink_for( $colors[ $i ] ) ) . '">' . ( $i + 1 ) . '</text>';
		$svg .= chkm_poster_text(
			'step' . ( $i + 1 ),
			strtoupper( $c['texts'][ 'step' . ( $i + 1 ) ] ),
			array(
				'x'     => $mx,
				'y'     => $sy + 44,
				'width' => $cw - 16,
				'sizes' => array( 19, 17, 15 ),
				'em'    => 0.62,
				'class' => 'chkm-b',
				'attrs' => ' fill="' . esc_attr( $ink ) . '" data-upper="1"',
			)
		);
		$svg .= chkm_poster_text(
			'step' . ( $i + 1 ) . 'b',
			$c['texts'][ 'step' . ( $i + 1 ) . 'b' ],
			array(
				'x'     => $mx,
				'y'     => $sy + 78,
				'width' => $cw - 18,
				'sizes' => array( 15, 14, 13 ),
				'lines' => 2,
				'em'    => 0.5,
				'line'  => 1.2,
				'attrs' => ' fill="' . esc_attr( $soft ) . '"',
			)
		);
	}
	return $svg;
}

/**
 * The clean layout: a color band with the logo, plain bold title, framed QR
 * code and numbered steps.
 *
 * @param string $svg The poster so far (its start).
 * @param array  $c   Poster context.
 * @return string
 */
function chkm_poster_layout_clean( $svg, array $c ) {
	$col  = $c['col'];
	$w    = $c['w'];
	$h    = $c['h'];
	$cx   = $c['cx'];
	$ex   = $c['extra'];
	$svg .= '<rect width="' . $w . '" height="200" fill="' . esc_attr( $col['c1'] ) . '"/>';
	$svg .= '<rect y="200" width="' . $w . '" height="8" fill="' . esc_attr( $col['c2'] ) . '"/>';
	$svg .= chkm_poster_head( $c, $col['ink1'], true );
	$svg .= chkm_poster_text(
		'title',
		$c['texts']['title'],
		array(
			'x'     => $cx,
			'y'     => 290 + $ex * 0.15,
			'width' => $w - 120,
			'sizes' => array( 84, 72, 64, 56, 48, 42 ),
			'lines' => 2,
			'multi' => 64,
			'em'    => 0.58,
			'line'  => 1.05,
			'class' => 'chkm-b',
			'attrs' => ' fill="' . esc_attr( $col['d1'] ) . '"',
		)
	);
	if ( '' !== $c['texts']['ribbon'] ) {
		$svg .= chkm_poster_text(
			'ribbon',
			strtoupper( $c['texts']['ribbon'] ),
			array(
				'x'     => $cx,
				'y'     => 372 + $ex * 0.2,
				'width' => $w - 160,
				'sizes' => array( 22, 20, 18 ),
				'em'    => 0.66,
				'class' => 'chkm-b',
				'attrs' => ' fill="' . esc_attr( $col['d2'] ) . '" letter-spacing="2" data-upper="1"',
			)
		);
	}
	$svg .= chkm_poster_text(
		'welcome',
		$c['texts']['welcome'],
		array(
			'x'     => $cx,
			'y'     => 412 + $ex * 0.2,
			'width' => $w - 120,
			'sizes' => array( 26, 24, 22, 20 ),
			'em'    => 0.5,
			'attrs' => ' fill="#3b3f52"',
		)
	);
	$size = 340;
	$top  = 452 + $ex * 0.45;
	$svg .= '<rect x="' . ( $cx - $size / 2 ) . '" y="' . $top . '" width="' . $size . '" height="' . $size . '" rx="24" fill="#fff" stroke="' . esc_attr( $col['c1'] ) . '" stroke-width="6"/>';
	$svg .= chkm_poster_qr( $c['qr'], $cx - $size / 2 + 30, $top + 30, $size - 60 );
	$svg .= '<text x="' . $cx . '" y="' . ( $top + $size + 42 ) . '" font-size="24" text-anchor="middle" fill="#2b2d42" class="chkm-b" data-field="scan">' . esc_html( $c['texts']['scan'] ) . '</text>';
	$svg .= chkm_poster_plain_steps( $c, $top + $size + 92 + $ex * 0.2, '#2b2d42', '#3b3f52', '' );
	$svg .= '<text x="' . $cx . '" y="' . ( $h - 74 ) . '" font-size="17" text-anchor="middle" fill="#5a5f73" data-field="note1">' . esc_html( $c['texts']['note1'] ) . '</text>';
	$svg .= '<rect x="0" y="' . ( $h - 54 ) . '" width="' . $w . '" height="54" fill="' . esc_attr( $col['c1'] ) . '"/>';
	$foot = strtoupper( $c['texts']['footer'] ) . ( '' !== $c['host'] ? '  ·  ' . $c['host'] : '' ) . ( '' !== $c['texts']['when'] ? '  ·  ' . $c['texts']['when'] : '' );
	$svg .= '<text x="' . $cx . '" y="' . ( $h - 20 ) . '" font-size="' . ( mb_strlen( $foot ) > 60 ? 17 : 21 ) . '" text-anchor="middle" class="chkm-b" fill="' . esc_attr( $col['ink1'] ) . '" data-field="footer">' . esc_html( $foot ) . '</text>';
	return $svg;
}

/**
 * The bold layout: a dark background, white type, a pill under the title
 * and a QR code on a white card.
 *
 * @param string $svg The poster so far (its start).
 * @param array  $c   Poster context.
 * @return string
 */
function chkm_poster_layout_bold( $svg, array $c ) {
	$col  = $c['col'];
	$w    = $c['w'];
	$h    = $c['h'];
	$cx   = $c['cx'];
	$ex   = $c['extra'];
	$svg .= '<rect width="' . $w . '" height="' . $h . '" fill="' . esc_attr( $col['dark'] ) . '"/>';
	$svg .= '<circle cx="' . ( $w - 40 ) . '" cy="60" r="170" fill="' . esc_attr( $col['c1'] ) . '" opacity=".35"/><circle cx="30" cy="' . ( $h - 300 ) . '" r="140" fill="' . esc_attr( $col['c1'] ) . '" opacity=".2"/>';
	$svg .= chkm_poster_head( $c, '#ffffff', true );
	$svg .= chkm_poster_text(
		'title',
		$c['texts']['title'],
		array(
			'x'     => $cx,
			'y'     => 270 + $ex * 0.15,
			'width' => $w - 120,
			'sizes' => array( 92, 80, 72, 64, 56, 48, 42 ),
			'lines' => 2,
			'multi' => 72,
			'em'    => 0.62,
			'line'  => 1.0,
			'class' => 'chkm-r',
			'attrs' => ' fill="#ffffff" letter-spacing="1"',
		)
	);
	$py   = 350 + $ex * 0.2;
	if ( '' !== $c['texts']['ribbon'] ) {
		$svg .= '<rect x="' . ( $cx - 300 ) . '" y="' . $py . '" width="600" height="48" rx="24" fill="#f8c23a"/>';
		$svg .= chkm_poster_text(
			'ribbon',
			strtoupper( $c['texts']['ribbon'] ),
			array(
				'x'     => $cx,
				'y'     => $py + 24,
				'width' => 560,
				'sizes' => array( 24, 22, 20, 18 ),
				'em'    => 0.6,
				'class' => 'chkm-b',
				'attrs' => ' fill="#2b2d42" data-upper="1"',
			)
		);
	}
	$svg .= chkm_poster_text(
		'welcome',
		$c['texts']['welcome'],
		array(
			'x'     => $cx,
			'y'     => $py + 82,
			'width' => $w - 120,
			'sizes' => array( 26, 24, 22, 20 ),
			'em'    => 0.5,
			'attrs' => ' fill="#ffffff" opacity=".92"',
		)
	);
	$size = 330;
	$top  = $py + 116 + $ex * 0.25;
	$svg .= '<rect x="' . ( $cx - $size / 2 ) . '" y="' . $top . '" width="' . $size . '" height="' . $size . '" rx="30" fill="#fff" stroke="' . esc_attr( $col['c1'] ) . '" stroke-width="12"/>';
	$svg .= chkm_poster_qr( $c['qr'], $cx - $size / 2 + 34, $top + 34, $size - 68 );
	$svg .= '<text x="' . $cx . '" y="' . ( $top + $size + 42 ) . '" font-size="24" text-anchor="middle" fill="#ffffff" class="chkm-b" data-field="scan">' . esc_html( $c['texts']['scan'] ) . '</text>';
	$svg .= chkm_poster_plain_steps( $c, $top + $size + 84 + $ex * 0.15, '#ffffff', '#dfe3ee', '#ffffff' );
	$svg .= '<text x="' . $cx . '" y="' . ( $h - 70 ) . '" font-size="17" text-anchor="middle" fill="#dfe3ee" data-field="note1">' . esc_html( $c['texts']['note1'] ) . '</text>';
	$svg .= '<rect x="0" y="' . ( $h - 50 ) . '" width="' . $w . '" height="50" fill="' . esc_attr( $col['c1'] ) . '"/>';
	$foot = strtoupper( $c['texts']['footer'] ) . ( '' !== $c['host'] ? '  ·  ' . $c['host'] : '' ) . ( '' !== $c['texts']['when'] ? '  ·  ' . $c['texts']['when'] : '' );
	$svg .= '<text x="' . $cx . '" y="' . ( $h - 18 ) . '" font-size="' . ( mb_strlen( $foot ) > 60 ? 17 : 20 ) . '" text-anchor="middle" class="chkm-b" fill="' . esc_attr( $col['ink1'] ) . '" data-field="footer">' . esc_html( $foot ) . '</text>';
	return $svg;
}

/**
 * The QR code, drawn at a place and size.
 *
 * @param array|null $qr   From chkm_qr_path().
 * @param float      $x    Left.
 * @param float      $y    Top.
 * @param float      $size Width and height.
 * @return string
 */
function chkm_poster_qr( $qr, $x, $y, $size ) {
	if ( ! $qr ) {
		return '<text x="' . ( $x + $size / 2 ) . '" y="' . ( $y + $size / 2 ) . '" text-anchor="middle" font-size="20">' . esc_html__( 'The check-in link is too long for a QR code.', 'checkmate-checkin' ) . '</text>';
	}
	$scale = $size / $qr['box'];
	return '<g transform="translate(' . round( $x, 2 ) . ' ' . round( $y, 2 ) . ') scale(' . round( $scale, 5 ) . ')" shape-rendering="crispEdges"><path d="' . $qr['path'] . '" fill="#000"/></g>';
}

/**
 * Put the poster's colors in place of the drawings' color names.
 *
 * @param string $svg SVG.
 * @param array  $col From chkm_poster_colors().
 * @return string
 */
function chkm_poster_finish( $svg, array $col ) {
	$map = array( 'var(--dark)' => $col['dark'] );
	foreach ( array( 'c', 't', 'm' ) as $kind ) {
		foreach ( array( 1, 2, 3 ) as $i ) {
			$map[ "var(--$kind$i)" ] = $col[ "$kind$i" ];
		}
	}
	return strtr( $svg, $map );
}

// ---------------------------------------------------------------------------
// The poster page
// ---------------------------------------------------------------------------

/**
 * Link to an activity's poster page (opens in a new tab from the QR panel).
 *
 * @param object $event Event row.
 * @param array  $args  theme, paper.
 * @return string
 */
function chkm_poster_url( $event, array $args = array() ) {
	return add_query_arg(
		array_merge(
			array(
				'action'   => 'chkm_qr_poster',
				'event_id' => (int) $event->id,
				'_wpnonce' => wp_create_nonce( 'chkm_qr_poster_' . (int) $event->id ),
			),
			$args
		),
		admin_url( 'admin-post.php' )
	);
}

/**
 * Whether the signed-in person may make a poster for an activity: anyone who
 * can open the activity and its QR code.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_can_make_poster( $event ) {
	foreach ( chkm_activity_permissions() as $permission ) {
		if ( chkm_can_in_event( $permission, $event ) ) {
			return true;
		}
	}
	return false;
}

add_action( 'admin_post_chkm_qr_poster', 'chkm_render_poster_page' );
/** The poster page for an activity. */
function chkm_render_poster_page() {
	$id    = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
	$event = $id ? chkm_get_event( $id ) : null;
	check_admin_referer( 'chkm_qr_poster_' . $id );
	if ( ! $event || ! chkm_can_make_poster( $event ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$themes = chkm_poster_themes();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked above.
	if ( isset( $_GET['theme'] ) && chkm_can_in_event( 'manage_activities', $event ) ) {
		$picked = sanitize_key( wp_unslash( $_GET['theme'] ) );
		chkm_poster_save_theme( $id, 'auto' === $picked ? '' : $picked );
	}
	$theme = isset( $_GET['theme'] ) ? sanitize_key( wp_unslash( $_GET['theme'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$theme = isset( $themes[ $theme ] ) ? $theme : chkm_poster_theme_for( $event );
	$paper = chkm_poster_requested_paper();
	$style = chkm_poster_request_style( (string) $id, chkm_can_in_event( 'manage_activities', $event ) );
	chkm_poster_page(
		array(
			'key'     => (string) $id,
			'name'    => (string) $event->title,
			'heading' => __( 'QR code poster', 'checkmate-checkin' ),
			'help'    => __( 'Pick a look, then print it or save it. Every printed copy works until you make a new secret URL for this activity.', 'checkmate-checkin' ),
			'fields'  => array(
				'action'   => 'chkm_qr_poster',
				'event_id' => $id,
				'_wpnonce' => wp_create_nonce( 'chkm_qr_poster_' . $id ),
			),
			'auto'    => chkm_poster_auto_theme( $event ),
			'theme'   => $theme,
			'paper'   => $paper,
			'style'   => $style,
			'svg'     => chkm_poster_svg( $event, $theme, $paper, $style ),
			'file'    => 'checkmate-' . sanitize_title( $event->title ) . '-poster',
		)
	);
}

/**
 * The paper asked for on the poster page, else the usual one here.
 *
 * @return string Paper key.
 */
function chkm_poster_requested_paper() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display choice; the page checks its nonce first.
	$paper = isset( $_GET['paper'] ) ? sanitize_key( wp_unslash( $_GET['paper'] ) ) : '';
	return isset( chkm_poster_papers()[ $paper ] ) ? $paper : chkm_poster_default_paper();
}

/**
 * Print the poster page (a toolbar: look, paper, words, print, download; then
 * the poster) and stop.
 *
 * @param array $page name, heading, help, fields (hidden fields that reload this page), auto (suggested theme), theme, paper, style (layout and colors), svg, file (download name).
 */
function chkm_poster_page( array $page ) {
	$papers = chkm_poster_papers();
	$style  = chkm_poster_clean_style( $page['style'] ?? array() );
	$picked = $style['custom'] ? $style['custom'] : (array) ( $GLOBALS['chkm_poster_last_colors'] ?? array() );
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'Referrer-Policy: no-referrer' );
	chkm_frame_headers();
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( sprintf( /* translators: %s: activity or workspace name */ __( 'QR poster: %s', 'checkmate-checkin' ), $page['name'] ) ); ?></title>
	<?php chkm_page_style( CHKM_URL . 'assets/poster.css?ver=' . CHKM_VERSION ); ?>
<style>@page{size:<?php echo esc_html( $papers[ $page['paper'] ]['css'] ); ?>;margin:0}</style>
</head>
<body class="chkm-poster-page">
<form class="chkm-poster-tools" method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php foreach ( $page['fields'] as $name => $value ) : ?>
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>">
	<?php endforeach; ?>
	<h1><?php echo esc_html( $page['heading'] ); ?></h1>
	<p class="chkm-poster-help"><?php echo esc_html( $page['help'] ); ?></p>
	<label><?php esc_html_e( 'Look', 'checkmate-checkin' ); ?>
		<select name="theme" onchange="this.form.submit()">
			<?php foreach ( chkm_poster_themes() as $key => $t ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $page['theme'], $key ); ?>><?php echo esc_html( $t['label'] . ( $key === $page['auto'] ? ' ' . __( '(suggested)', 'checkmate-checkin' ) : '' ) ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<label><?php esc_html_e( 'Paper', 'checkmate-checkin' ); ?>
		<select name="paper" onchange="this.form.submit()">
			<?php foreach ( $papers as $key => $p ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $page['paper'], $key ); ?>><?php echo esc_html( $p['label'] ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<label><?php esc_html_e( 'Layout', 'checkmate-checkin' ); ?>
		<select name="layout" onchange="this.form.submit()">
			<?php foreach ( chkm_poster_layouts() as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $style['layout'], $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<label><?php esc_html_e( 'Colors', 'checkmate-checkin' ); ?>
		<select name="colors" onchange="this.form.submit()">
			<?php foreach ( chkm_poster_color_sources() as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $style['colors'], $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<?php if ( 'custom' === $style['colors'] ) : ?>
		<div class="chkm-poster-swatches">
			<?php foreach ( array( 1, 2, 3 ) as $i ) : ?>
				<?php $hex = (string) ( $picked[ $i - 1 ] ?? CHKM_DEFAULT_PRIMARY ); ?>
				<label><?php echo esc_html( sprintf( /* translators: %d: 1, 2 or 3 */ __( 'Color %d', 'checkmate-checkin' ), $i ) ); ?>
					<span class="chkm-poster-color">
						<input type="color" value="<?php echo esc_attr( $hex ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: 1, 2 or 3 */ __( 'Pick color %d', 'checkmate-checkin' ), $i ) ); ?>" onchange="this.nextElementSibling.value=this.value;this.form.submit()">
						<input type="text" name="c<?php echo (int) $i; ?>" value="<?php echo esc_attr( $hex ); ?>" size="12" maxlength="24" placeholder="#2f6fde / rgb(…)" spellcheck="false" autocomplete="off" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: 1, 2 or 3 */ __( 'Hex code or rgb for color %d', 'checkmate-checkin' ), $i ) ); ?>" onchange="this.form.submit()">
					</span>
				</label>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<label><?php esc_html_e( 'Logo', 'checkmate-checkin' ); ?>
		<select name="logo" onchange="this.form.submit()">
			<?php foreach ( chkm_poster_logo_sources() as $key => $label ) : ?>
				<?php
				if ( 'own' === $key && ! $style['logo_id'] ) {
					continue;
				}
				?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $style['logo'], $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<?php if ( current_user_can( CHKM_CAP_MANAGE_SETTINGS ) ) : ?>
		<?php // Not a submit button: pressing Enter in a hex box must not make it the default. ?>
		<input type="hidden" name="make_default" value="1" disabled>
		<button type="button" class="chkm-poster-default" onclick="this.form.make_default.disabled=false;this.form.submit()"><?php esc_html_e( 'Use this layout and these colors for every poster', 'checkmate-checkin' ); ?></button>
	<?php endif; ?>
	<?php if ( 'site' === $style['colors'] && ! chkm_poster_start_colors( $style ) ) : ?>
		<p class="chkm-poster-help"><?php esc_html_e( 'This website\'s theme has no colors CheckMate can use, so the poster keeps the CheckMate branding colors.', 'checkmate-checkin' ); ?></p>
	<?php endif; ?>
	<noscript><button type="submit"><?php esc_html_e( 'Show', 'checkmate-checkin' ); ?></button></noscript>
	<details class="chkm-poster-edit">
		<summary><?php esc_html_e( 'Change the words', 'checkmate-checkin' ); ?></summary>
		<div class="chkm-poster-fields" data-chkm-poster-fields></div>
		<p class="chkm-poster-help"><?php esc_html_e( 'Changes show on the poster right away. They are not saved: print or download before you leave.', 'checkmate-checkin' ); ?></p>
	</details>
	<div class="chkm-poster-buttons">
		<button type="button" class="chkm-poster-primary" data-chkm-poster="print"><?php esc_html_e( 'Print', 'checkmate-checkin' ); ?></button>
		<button type="button" data-chkm-poster="pdf"><?php esc_html_e( 'Download PDF', 'checkmate-checkin' ); ?></button>
		<button type="button" data-chkm-poster="png"><?php esc_html_e( 'Download PNG', 'checkmate-checkin' ); ?></button>
		<button type="button" data-chkm-poster="svg"><?php esc_html_e( 'Download SVG', 'checkmate-checkin' ); ?></button>
	</div>
	<p class="chkm-poster-help"><?php esc_html_e( 'Printing tip: to fill the whole sheet, set Margins to Default or None in the print dialog (not Minimum or Custom) and keep Scale at 100%. Most printers still leave a thin white edge; for edge to edge, turn on Borderless in the printer\'s own settings if it has it. Download PDF always fills the page.', 'checkmate-checkin' ); ?></p>
	<p class="chkm-poster-status" role="status" aria-live="polite"></p>
</form>
	<?php if ( ! empty( $page['key'] ) && chkm_poster_may_style( $page['key'] ) ) : ?>
<form class="chkm-poster-tools chkm-poster-upload" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="chkm_poster_logo">
	<input type="hidden" name="key" value="<?php echo esc_attr( $page['key'] ); ?>">
	<input type="hidden" name="back" value="<?php echo esc_url( add_query_arg( $page['fields'], admin_url( 'admin-post.php' ) ) ); ?>">
		<?php wp_nonce_field( 'chkm_poster_logo_' . $page['key'] ); ?>
	<label><?php esc_html_e( 'A different logo for this poster (PNG, JPG, GIF or WebP, up to 2 MB)', 'checkmate-checkin' ); ?>
		<input type="file" name="logo_file" accept="image/png,image/jpeg,image/gif,image/webp" required>
	</label>
	<button type="submit" class="chkm-poster-default"><?php esc_html_e( 'Upload logo', 'checkmate-checkin' ); ?></button>
</form>
	<?php endif; ?>
<main class="chkm-poster-sheet chkm-paper-<?php echo esc_attr( $page['paper'] ); ?>">
	<?php echo $page['svg']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in chkm_poster_draw(). ?>
</main>
<script>window.CHKM_POSTER = <?php echo wp_json_encode( chkm_poster_script_data( $page['file'], $page['paper'] ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); ?>;</script>
	<?php chkm_page_script( CHKM_URL . 'assets/poster.js?ver=' . CHKM_VERSION ); ?>
</body>
</html>
	<?php
	exit;
}

/**
 * What the poster page's script needs.
 *
 * @param string $file  Download name without extension.
 * @param string $paper Paper key.
 * @return array
 */
function chkm_poster_script_data( $file, $paper ) {
	$p = chkm_poster_papers()[ $paper ];
	return array(
		'file'   => $file,
		'width'  => $p['w'],
		'height' => $p['h'],
		'labels' => array(
			'org'     => __( 'Organization', 'checkmate-checkin' ),
			'title'   => __( 'Title', 'checkmate-checkin' ),
			'ribbon'  => __( 'Ribbon', 'checkmate-checkin' ),
			'welcome' => __( 'Welcome line', 'checkmate-checkin' ),
			'when'    => __( 'Day and place', 'checkmate-checkin' ),
			'scan'    => __( 'Under the code', 'checkmate-checkin' ),
			'note1'   => __( 'Note, line 1', 'checkmate-checkin' ),
			'note2'   => __( 'Note, line 2', 'checkmate-checkin' ),
			'footer'  => __( 'Bottom line', 'checkmate-checkin' ),
			'step'    => __( 'Step', 'checkmate-checkin' ),
		),
		'i18n'   => array(
			'working' => __( 'Making the file…', 'checkmate-checkin' ),
			'failed'  => __( 'This browser could not make the file. Use Print and choose "Save as PDF" instead.', 'checkmate-checkin' ),
		),
	);
}

// ---------------------------------------------------------------------------
// Workspace posters: its sign-in link, and its sign-up ("join") link
// ---------------------------------------------------------------------------

/**
 * The theme a workspace's poster starts with: from its name, then its type.
 *
 * @param object $ws Workspace row.
 * @return string Theme key.
 */
function chkm_workspace_poster_auto_theme( $ws ) {
	$by_name = chkm_poster_theme_from_name( (string) $ws->name );
	if ( '' !== $by_name ) {
		return $by_name;
	}
	$org      = ! empty( $ws->organization_id ) ? chkm_get_organization( (int) $ws->organization_id ) : null;
	$org_type = $org ? (string) $org->org_type : '';
	switch ( (string) $ws->ws_type ) {
		case 'kids':
		case 'roster':
			return in_array( $org_type, array( 'school', 'daycare' ), true ) ? 'classroom' : 'kids_church';
		case 'volunteer':
			return 'volunteers';
		case 'event':
		case 'signup':
			return 'celebration';
		case 'attendance':
			return 'small_groups';
	}
	return 'simple';
}

/**
 * The theme chosen for a workspace's posters, or the automatic one.
 *
 * @param object $ws Workspace row.
 * @return string
 */
function chkm_workspace_poster_theme_for( $ws ) {
	$choices = (array) get_option( CHKM_POSTER_OPTION, array() );
	$key     = (string) ( $choices[ 'ws' . (int) $ws->id ] ?? '' );
	return isset( chkm_poster_themes()[ $key ] ) ? $key : chkm_workspace_poster_auto_theme( $ws );
}

/**
 * Whether the workspace is for children (kids check-in or a roster with pickup).
 *
 * @param object $ws    Workspace row.
 * @param array  $theme Theme.
 * @return bool
 */
function chkm_workspace_poster_is_kids( $ws, array $theme ) {
	return ! empty( $theme['kids'] ) || in_array( (string) $ws->ws_type, array( 'kids', 'roster' ), true );
}

/**
 * The texts on a workspace's poster, which people can change on the page.
 *
 * @param object $ws    Workspace row.
 * @param string $which signin or join.
 * @param array  $theme Theme (see chkm_poster_themes()).
 * @param string $org   Organization name.
 * @return array<string,string>
 */
function chkm_workspace_poster_texts( $ws, $which, array $theme, $org ) {
	$kids = chkm_workspace_poster_is_kids( $ws, $theme );
	$join = 'join' === $which;
	$name = (string) $ws->name;
	if ( $join ) {
		/* translators: %s: workspace name */
		$welcome = sprintf( __( 'New to %s? Scan to sign up. It takes a minute.', 'checkmate-checkin' ), $name );
		$step4b  = $kids ? __( 'Add your kids, then check in', 'checkmate-checkin' ) : __( 'Check in any time from the app', 'checkmate-checkin' );
	} else {
		/* translators: %s: workspace name */
		$welcome = sprintf( __( 'Welcome to %s! Scan to sign in and check in.', 'checkmate-checkin' ), $name );
		$step4b  = $kids ? __( 'Pick the activity and your kids', 'checkmate-checkin' ) : __( 'Pick the activity and check in', 'checkmate-checkin' );
	}
	$texts = array(
		'title'   => $name,
		'ribbon'  => $join && '' !== (string) $theme['ribbon'] ? __( 'New here? Join us!', 'checkmate-checkin' ) : (string) $theme['ribbon'],
		'welcome' => $welcome,
		'when'    => '',
		'scan'    => $join ? __( 'Scan with your phone camera to sign up', 'checkmate-checkin' ) : __( 'Scan with your phone camera to sign in', 'checkmate-checkin' ),
		'note1'   => __( 'Your information is kept private and secure with CheckMate.', 'checkmate-checkin' ),
		'note2'   => $kids
			? __( 'Need help? Just ask any of our kids volunteers!', 'checkmate-checkin' )
			: __( 'Need help? Just ask anyone on our team!', 'checkmate-checkin' ),
		'step1'   => __( 'Open camera', 'checkmate-checkin' ),
		'step1b'  => __( "Open your phone's camera", 'checkmate-checkin' ),
		'step2'   => __( 'Scan the code', 'checkmate-checkin' ),
		'step2b'  => __( 'Point it at the QR code', 'checkmate-checkin' ),
		'step3'   => $join ? __( 'Sign up', 'checkmate-checkin' ) : __( 'Sign in', 'checkmate-checkin' ),
		'step3b'  => $join ? __( 'Enter your email and the code we send', 'checkmate-checkin' ) : __( 'Use your email, or tap "I\'m new"', 'checkmate-checkin' ),
		'step4'   => $join ? __( "You're in!", 'checkmate-checkin' ) : __( 'Check in', 'checkmate-checkin' ),
		'step4b'  => $step4b,
		'footer'  => $org,
	);
	/**
	 * Filter a workspace poster's texts.
	 *
	 * @param array  $texts Texts by field.
	 * @param object $ws    Workspace row.
	 * @param string $which signin or join.
	 */
	return apply_filters( 'chkm_workspace_poster_texts', $texts, $ws, $which );
}

/**
 * A workspace poster as one SVG document.
 *
 * @param object $ws        Workspace row.
 * @param string $which     signin or join.
 * @param string $theme_key Theme key.
 * @param string $paper_key Paper key.
 * @param array  $style     Layout and colors (see chkm_poster_clean_style()).
 * @return string
 */
function chkm_workspace_poster_svg( $ws, $which, $theme_key, $paper_key, array $style = array() ) {
	return chkm_poster_draw(
		array(
			'style'  => $style,
			'title'  => (string) $ws->name,
			'url'    => chkm_workspace_link( $ws, $which ),
			'org_id' => chkm_branding_org_id( null, (int) $ws->id ),
			'texts'  => function ( array $theme, $org ) use ( $ws, $which ) {
				return chkm_workspace_poster_texts( $ws, $which, $theme, $org );
			},
		),
		$theme_key,
		$paper_key
	);
}

/**
 * Link to a workspace's poster page.
 *
 * @param object $ws    Workspace row.
 * @param string $which signin or join.
 * @return string
 */
function chkm_workspace_poster_url( $ws, $which ) {
	return add_query_arg(
		array(
			'action'       => 'chkm_ws_poster',
			'workspace_id' => (int) $ws->id,
			'link'         => 'join' === $which ? 'join' : 'signin',
			'_wpnonce'     => wp_create_nonce( 'chkm_ws_poster_' . (int) $ws->id ),
		),
		admin_url( 'admin-post.php' )
	);
}

add_action( 'admin_post_chkm_ws_poster', 'chkm_render_workspace_poster_page' );
/** The poster page for a workspace's sign-in or sign-up link: for those who can change its settings. */
function chkm_render_workspace_poster_page() {
	$id = isset( $_GET['workspace_id'] ) ? absint( $_GET['workspace_id'] ) : 0;
	check_admin_referer( 'chkm_ws_poster_' . $id );
	$ws = $id ? chkm_get_workspace( $id ) : null;
	if ( ! $ws || ! chkm_can( 'edit_workspace', $id ) || '' === chkm_workspace_link( $ws ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$themes = chkm_poster_themes();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked above.
	$which = isset( $_GET['link'] ) && 'join' === $_GET['link'] ? 'join' : 'signin';
	if ( isset( $_GET['theme'] ) ) {
		$picked = sanitize_key( wp_unslash( $_GET['theme'] ) );
		chkm_poster_save_theme( 'ws' . $id, 'auto' === $picked ? '' : $picked );
	}
	$theme = isset( $_GET['theme'] ) ? sanitize_key( wp_unslash( $_GET['theme'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$theme = isset( $themes[ $theme ] ) ? $theme : chkm_workspace_poster_theme_for( $ws );
	$paper = chkm_poster_requested_paper();
	$style = chkm_poster_request_style( 'ws' . $id, true );
	chkm_poster_page(
		array(
			'key'     => 'ws' . $id,
			'name'    => (string) $ws->name,
			'heading' => 'join' === $which ? __( 'Sign-up poster', 'checkmate-checkin' ) : __( 'Sign-in poster', 'checkmate-checkin' ),
			'help'    => 'join' === $which
				? __( 'For people who are new: the code opens "I\'m new", and after signing up they land in this workspace. Every printed copy works until you make a new link for this workspace.', 'checkmate-checkin' )
				: __( 'The code opens this workspace in the app, after signing in if needed. Every printed copy works until you make a new link for this workspace.', 'checkmate-checkin' ),
			'fields'  => array(
				'action'       => 'chkm_ws_poster',
				'workspace_id' => $id,
				'link'         => $which,
				'_wpnonce'     => wp_create_nonce( 'chkm_ws_poster_' . $id ),
			),
			'auto'    => chkm_workspace_poster_auto_theme( $ws ),
			'theme'   => $theme,
			'paper'   => $paper,
			'style'   => $style,
			'svg'     => chkm_workspace_poster_svg( $ws, $which, $theme, $paper, $style ),
			'file'    => 'checkmate-' . sanitize_title( $ws->name ) . ( 'join' === $which ? '-sign-up' : '-sign-in' ) . '-poster',
		)
	);
}

// ---------------------------------------------------------------------------
// The site's front-door poster: the code that lists every open activity
// ---------------------------------------------------------------------------

/**
 * The theme the front-door poster starts with: kids at church (or a
 * classroom at a school or daycare) when the site runs kids check-in, else
 * the event look.
 *
 * @return string Theme key.
 */
function chkm_site_poster_auto_theme() {
	global $wpdb;
	$table = chkm_table( 'workspaces' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- table name from chkm_table(); one count when the poster page opens.
	$kids = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE ws_type IN ('kids','roster') AND status NOT IN ('archived','suspended')" );
	if ( ! $kids ) {
		return 'celebration';
	}
	$org = chkm_get_organization( chkm_default_organization_id() );
	return $org && in_array( (string) $org->org_type, array( 'school', 'daycare' ), true ) ? 'classroom' : 'kids_church';
}

/**
 * The theme chosen for the front-door poster, or the automatic one.
 *
 * @return string
 */
function chkm_site_poster_theme_for() {
	$choices = (array) get_option( CHKM_POSTER_OPTION, array() );
	$key     = (string) ( $choices['site'] ?? '' );
	return isset( chkm_poster_themes()[ $key ] ) ? $key : chkm_site_poster_auto_theme();
}

/**
 * The texts on the front-door poster.
 *
 * @param array  $theme Theme (see chkm_poster_themes()).
 * @param string $org   Organization name.
 * @return array<string,string>
 */
function chkm_site_poster_texts( array $theme, $org ) {
	$kids  = ! empty( $theme['kids'] );
	$texts = array(
		'title'   => __( 'Check in here', 'checkmate-checkin' ),
		'ribbon'  => (string) $theme['ribbon'],
		/* translators: %s: organization name */
		'welcome' => sprintf( __( 'Welcome to %s! Scan to see what is open and check in.', 'checkmate-checkin' ), $org ),
		'when'    => '',
		'scan'    => __( 'Scan with your phone camera to check in', 'checkmate-checkin' ),
		'note1'   => __( 'Check-ins are kept private and secure with CheckMate.', 'checkmate-checkin' ),
		'note2'   => $kids
			? __( 'Need help? Just ask any of our kids volunteers!', 'checkmate-checkin' )
			: __( 'Need help? Just ask anyone on our team!', 'checkmate-checkin' ),
		'step1'   => __( 'Open camera', 'checkmate-checkin' ),
		'step1b'  => __( "Open your phone's camera", 'checkmate-checkin' ),
		'step2'   => __( 'Scan the code', 'checkmate-checkin' ),
		'step2b'  => __( 'Point it at the QR code', 'checkmate-checkin' ),
		'step3'   => __( 'Pick one', 'checkmate-checkin' ),
		'step3b'  => __( 'Choose what you are here for', 'checkmate-checkin' ),
		'step4'   => __( 'Check in', 'checkmate-checkin' ),
		'step4b'  => $kids ? __( 'Pick your kids or fill out the form', 'checkmate-checkin' ) : __( 'Pick your name or fill out the form', 'checkmate-checkin' ),
		'footer'  => $org,
	);
	/**
	 * Filter the front-door poster's texts.
	 *
	 * @param array $texts Texts by field.
	 */
	return apply_filters( 'chkm_site_poster_texts', $texts );
}

/**
 * Link to the front-door poster page.
 *
 * @return string
 */
function chkm_site_poster_url() {
	return add_query_arg(
		array(
			'action'   => 'chkm_site_poster',
			'_wpnonce' => wp_create_nonce( 'chkm_site_poster' ),
		),
		admin_url( 'admin-post.php' )
	);
}

add_action( 'admin_post_chkm_site_poster', 'chkm_render_site_poster_page' );
/** The front-door poster page, for those who manage CheckMate's settings. */
function chkm_render_site_poster_page() {
	check_admin_referer( 'chkm_site_poster' );
	if ( ! current_user_can( CHKM_CAP_MANAGE_SETTINGS ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$themes = chkm_poster_themes();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked above.
	if ( isset( $_GET['theme'] ) ) {
		$picked = sanitize_key( wp_unslash( $_GET['theme'] ) );
		chkm_poster_save_theme( 'site', 'auto' === $picked ? '' : $picked );
	}
	$theme = isset( $_GET['theme'] ) ? sanitize_key( wp_unslash( $_GET['theme'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$theme = isset( $themes[ $theme ] ) ? $theme : chkm_site_poster_theme_for();
	$paper = chkm_poster_requested_paper();
	$name  = chkm_organization_name();
	$style = chkm_poster_request_style( 'site', true );
	chkm_poster_page(
		array(
			'key'     => 'site',
			'name'    => $name,
			'heading' => __( 'Front door poster', 'checkmate-checkin' ),
			'help'    => __( 'The code opens a page listing every open activity, so one printed poster works for all of them. Every printed copy works until you make a new secret URL for the front door.', 'checkmate-checkin' ),
			'fields'  => array(
				'action'   => 'chkm_site_poster',
				'_wpnonce' => wp_create_nonce( 'chkm_site_poster' ),
			),
			'auto'    => chkm_site_poster_auto_theme(),
			'theme'   => $theme,
			'paper'   => $paper,
			'style'   => $style,
			'svg'     => chkm_poster_draw(
				array(
					'style'  => $style,
					'title'  => __( 'Check in here', 'checkmate-checkin' ),
					'url'    => chkm_checkin_url(),
					'org_id' => 0,
					'texts'  => 'chkm_site_poster_texts',
				),
				$theme,
				$paper
			),
			'file'    => 'checkmate-' . sanitize_title( $name ) . '-front-door-poster',
		)
	);
}

add_action( 'admin_post_chkm_poster_logo', 'chkm_handle_poster_logo_upload' );
/** Upload a logo for one poster (an event that is not the church's own, say), then go back to the poster. */
function chkm_handle_poster_logo_upload() {
	$key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
	check_admin_referer( 'chkm_poster_logo_' . $key );
	if ( '' === $key || ! chkm_poster_may_style( $key ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$back = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : '';
	$back = wp_validate_redirect( $back, admin_url() );
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- checked by wp_handle_upload().
	$file = $_FILES['logo_file'] ?? null;
	if ( ! $file || ! empty( $file['error'] ) || (int) $file['size'] > 2 * MB_IN_BYTES ) {
		wp_die( esc_html__( 'Choose a PNG, JPG, GIF or WebP image of up to 2 MB.', 'checkmate-checkin' ), 400 );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	$id = media_handle_upload(
		'logo_file',
		0,
		array(),
		array(
			'test_form' => false,
			'mimes'     => array(
				'png'          => 'image/png',
				'jpg|jpeg|jpe' => 'image/jpeg',
				'gif'          => 'image/gif',
				'webp'         => 'image/webp',
			),
		)
	);
	if ( is_wp_error( $id ) ) {
		wp_die( esc_html( $id->get_error_message() ), 400 );
	}
	chkm_mark_media( (int) $id );
	$all              = (array) get_option( CHKM_POSTER_STYLE_OPTION, array() );
	$style            = chkm_poster_style_for( $key );
	$style['logo']    = 'own';
	$style['logo_id'] = (int) $id;
	$all[ $key ]      = $style;
	update_option( CHKM_POSTER_STYLE_OPTION, $all, false );
	wp_safe_redirect( $back );
	exit;
}
