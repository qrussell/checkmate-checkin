<?php
/**
 * Pictures for the printable QR posters: small drawings (sun, church, kids,
 * tents, crayons, balloons...) and the step icons.
 *
 * Every drawing is CheckMate's own, made of plain SVG shapes, so posters need
 * no downloaded or licensed art. Colors come from CSS variables the poster
 * sets from the logo and brand (--c1, --c2, --c3 and their tints), so the
 * same drawing takes on each organization's colors.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A fill or stroke color: c1, c2, c3 (brand), t1-t3 (light tints), m1-m3
 * (mid tints), dark (deep brand color), sun (yellow), ink, white, or a #hex.
 *
 * @param string $key Color key.
 * @return string CSS color.
 */
function chkm_art_color( $key ) {
	$fixed = array(
		'sun'   => '#ffd25a',
		'ink'   => '#2b2d42',
		'white' => '#ffffff',
		'wood'  => '#a0673f',
		'flame' => '#ff8a3d',
		'pink'  => '#f4a6b8',
		'green' => '#5fb36b',
	);
	if ( isset( $fixed[ $key ] ) ) {
		return $fixed[ $key ];
	}
	if ( 'dark' === $key || preg_match( '/^[ctm][123]$/', $key ) ) {
		return 'var(--' . $key . ')';
	}
	return preg_match( '/^#[0-9a-f]{6}$/i', $key ) ? $key : 'var(--c1)';
}

/**
 * The points of a star.
 *
 * @param float $cx     Center x.
 * @param float $cy     Center y.
 * @param float $outer  Outer radius.
 * @param float $inner  Inner radius.
 * @param int   $points Points.
 * @return string
 */
function chkm_art_star_points( $cx, $cy, $outer, $inner, $points = 5 ) {
	$out = array();
	for ( $i = 0; $i < $points * 2; $i++ ) {
		$r     = 0 === $i % 2 ? $outer : $inner;
		$a     = M_PI * $i / $points - M_PI / 2;
		$out[] = round( $cx + $r * cos( $a ), 1 ) . ',' . round( $cy + $r * sin( $a ), 1 );
	}
	return implode( ' ', $out );
}

/**
 * One drawing in a 100 x 100 box.
 *
 * @param string $name  Drawing name (see the switch).
 * @param string $color Main color key (see chkm_art_color()).
 * @param int    $seed  Varies small details, such as a child's skin and hair.
 * @return string SVG markup (no outer <svg>).
 */
function chkm_art_motif( $name, $color = 'c1', $seed = 0 ) {
	$c   = chkm_art_color( $color );
	$ink = chkm_art_color( 'ink' );
	$sun = chkm_art_color( 'sun' );
	switch ( $name ) {
		case 'sun':
			$rays = '';
			for ( $i = 0; $i < 8; $i++ ) {
				$rays .= '<rect x="46.5" y="4" width="7" height="15" rx="3.5" transform="rotate(' . ( $i * 45 ) . ' 50 50)"/>';
			}
			return '<g fill="' . $sun . '">' . $rays . '<circle cx="50" cy="50" r="25"/></g>'
				. '<circle cx="42" cy="46" r="2.8" fill="' . $ink . '"/><circle cx="58" cy="46" r="2.8" fill="' . $ink . '"/>'
				. '<circle cx="36" cy="54" r="3.5" fill="#ff9f80" opacity=".6"/><circle cx="64" cy="54" r="3.5" fill="#ff9f80" opacity=".6"/>'
				. '<path d="M41 55q9 9 18 0" fill="none" stroke="' . $ink . '" stroke-width="3" stroke-linecap="round"/>';
		case 'cloud':
			return '<path d="M24 74h54a15 15 0 0 0 1-30a21 21 0 0 0-40-7a17 17 0 0 0-15 37z" fill="#fff"/>';
		case 'star':
			return '<polygon points="' . chkm_art_star_points( 50, 54, 42, 18 ) . '" fill="' . $c . '" stroke="' . $c . '" stroke-width="7" stroke-linejoin="round"/>';
		case 'sparkle':
			return '<path d="M50 6Q55 45 94 50Q55 55 50 94Q45 55 6 50Q45 45 50 6z" fill="' . $c . '"/>';
		case 'heart':
			return '<path d="M50 86C18 64 8 44 19 30c10-12 24-9 31 2c7-11 21-14 31-2c11 14 1 34-31 56z" fill="' . $c . '"/>'
				. '<path d="M28 36q4-6 10-6" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" opacity=".55"/>';
		case 'rainbow':
			$arcs = '';
			foreach ( array( array( 'c1', 40 ), array( 'sun', 32 ), array( 'c2', 24 ), array( 'c3', 16 ) ) as $arc ) {
				$r     = $arc[1];
				$arcs .= '<path d="M' . ( 50 - $r ) . ' 76a' . $r . ' ' . $r . ' 0 0 1 ' . ( 2 * $r ) . ' 0" fill="none" stroke="' . chkm_art_color( $arc[0] ) . '" stroke-width="8"/>';
			}
			return $arcs . '<path d="M2 80h20a8 8 0 0 0 0-14a10 10 0 0 0-18 2a6 6 0 0 0-2 12z" fill="#fff"/><path d="M78 80h20a6 6 0 0 0 0-12a10 10 0 0 0-18-2a8 8 0 0 0-2 14z" fill="#fff"/>';
		case 'church':
			return '<rect x="46.5" y="2" width="7" height="20" rx="2" fill="' . $sun . '"/><rect x="40" y="8" width="20" height="7" rx="2" fill="' . $sun . '"/>'
				. '<path d="M36 40L50 22L64 40z" fill="' . chkm_art_color( 'c2' ) . '"/>'
				. '<rect x="39" y="38" width="22" height="20" fill="#fff" stroke="' . $c . '" stroke-width="3"/>'
				. '<path d="M14 62L50 40L86 62z" fill="' . chkm_art_color( 'c2' ) . '" stroke="' . chkm_art_color( 'c2' ) . '" stroke-width="3" stroke-linejoin="round"/>'
				. '<rect x="20" y="60" width="60" height="36" fill="#fff" stroke="' . $c . '" stroke-width="3"/>'
				. '<path d="M43 96V82a7 7 0 0 1 14 0v14z" fill="' . $c . '"/>'
				. '<circle cx="50" cy="49" r="5" fill="' . $sun . '"/>'
				. '<rect x="27" y="70" width="9" height="12" rx="4.5" fill="' . chkm_art_color( 't1' ) . '" stroke="' . $c . '" stroke-width="2"/>'
				. '<rect x="64" y="70" width="9" height="12" rx="4.5" fill="' . chkm_art_color( 't1' ) . '" stroke="' . $c . '" stroke-width="2"/>';
		case 'kid':
		case 'grownup':
			$skins = array( '#f6cfa8', '#c68b5e', '#8d5a3b', '#eab991', '#a8714a' );
			$hairs = array( '#3a2a20', '#1f1a17', '#d9a441', '#7a3f1d', '#2b2d42' );
			$skin  = $skins[ $seed % count( $skins ) ];
			$hair  = $hairs[ ( $seed * 3 + 1 ) % count( $hairs ) ];
			$tall  = 'grownup' === $name;
			$top   = $tall ? 36 : 44;
			$hy    = $tall ? 20 : 30;
			$out   = '<path d="M38 ' . ( $top + 8 ) . 'L16 ' . ( $top + 18 ) . 'M62 ' . ( $top + 8 ) . 'L84 ' . ( $top + 18 ) . '" stroke="' . $c . '" stroke-width="8" stroke-linecap="round"/>'
				. '<circle cx="15" cy="' . ( $top + 18 ) . '" r="4.5" fill="' . $skin . '"/><circle cx="85" cy="' . ( $top + 18 ) . '" r="4.5" fill="' . $skin . '"/>'
				. '<path d="M43 ' . ( $tall ? 76 : 74 ) . 'v20M57 ' . ( $tall ? 76 : 74 ) . 'v20" stroke="' . $ink . '" stroke-width="8" stroke-linecap="round"/>'
				. '<rect x="35" y="' . $top . '" width="30" height="' . ( $tall ? 42 : 32 ) . '" rx="11" fill="' . $c . '"/>'
				. '<circle cx="50" cy="' . $hy . '" r="13.5" fill="' . $skin . '"/>';
			$out  .= 0 === $seed % 2
				? '<path d="M36 ' . ( $hy - 1 ) . 'a14 14 0 0 1 28 0q-7-7-14-4q-7-3-14 4z" fill="' . $hair . '"/>'
				: '<path d="M36 ' . ( $hy + 2 ) . 'a14 14 0 0 1 28 0q0-8-6-10q-10 6-22 10z" fill="' . $hair . '"/><circle cx="' . ( $tall ? 50 : 34 ) . '" cy="' . ( $hy - ( $tall ? 14 : 4 ) ) . '" r="6" fill="' . $hair . '"/>';
			return $out . '<circle cx="45" cy="' . ( $hy + 1 ) . '" r="1.9" fill="' . $ink . '"/><circle cx="55" cy="' . ( $hy + 1 ) . '" r="1.9" fill="' . $ink . '"/>'
				. '<path d="M45 ' . ( $hy + 6 ) . 'q5 4 10 0" fill="none" stroke="' . $ink . '" stroke-width="2" stroke-linecap="round"/>';
		case 'balloon':
			return '<path d="M50 64q-7 12 3 20q8 7-2 15" fill="none" stroke="' . $ink . '" stroke-width="1.6"/>'
				. '<ellipse cx="50" cy="36" rx="22" ry="27" fill="' . $c . '"/><path d="M45 66h10l-5-6z" fill="' . $c . '"/>'
				. '<ellipse cx="41" cy="26" rx="5" ry="8" fill="#fff" opacity=".45" transform="rotate(20 41 26)"/>';
		case 'crayon':
			return '<g transform="rotate(-35 50 50)"><rect x="12" y="40" width="62" height="20" rx="3" fill="' . $c . '"/>'
				. '<path d="M74 40L94 50L74 60z" fill="' . $c . '"/><rect x="28" y="40" width="34" height="20" fill="#fff" opacity=".3"/>'
				. '<path d="M33 44v12M57 44v12" stroke="#fff" stroke-width="2" opacity=".8"/></g>';
		case 'pencil':
			return '<g transform="rotate(-40 50 50)"><rect x="8" y="41" width="14" height="18" rx="4" fill="' . chkm_art_color( 'pink' ) . '"/>'
				. '<rect x="20" y="41" width="8" height="18" fill="#c9ccd6"/><rect x="28" y="41" width="48" height="18" fill="' . $sun . '"/>'
				. '<path d="M28 47h48" stroke="#e8b93a" stroke-width="2"/><path d="M76 41L94 50L76 59z" fill="#f2d3a2"/><path d="M88 47L94 50L88 53z" fill="' . $ink . '"/></g>';
		case 'apple':
			return '<path d="M50 30q2-14 10-20" stroke="' . chkm_art_color( 'wood' ) . '" stroke-width="4" fill="none" stroke-linecap="round"/>'
				. '<path d="M53 24q14-14 26-4q-12 12-26 4z" fill="' . chkm_art_color( 'green' ) . '"/>'
				. '<path d="M50 34c-9-7-30-6-30 18c0 22 16 40 30 34c14 6 30-12 30-34c0-24-21-25-30-18z" fill="' . $c . '"/>'
				. '<ellipse cx="34" cy="48" rx="4" ry="8" fill="#fff" opacity=".4"/>';
		case 'block':
			$letters = array( 'A', 'B', 'C', '1', '2', '3' );
			return '<rect x="14" y="14" width="72" height="72" rx="10" fill="' . $c . '"/><rect x="22" y="22" width="56" height="56" rx="6" fill="none" stroke="#fff" stroke-width="3" opacity=".7"/>'
				. '<text x="50" y="66" text-anchor="middle" font-family="Arial Rounded MT Bold,Arial,sans-serif" font-weight="800" font-size="44" fill="#fff">' . $letters[ $seed % count( $letters ) ] . '</text>';
		case 'book':
			return '<path d="M50 30C38 22 22 20 8 22v56c14-2 30 0 42 8c12-8 28-10 42-8V22c-14-2-30 0-42 8z" fill="' . $c . '"/>'
				. '<path d="M48 32C38 26 26 25 14 26v48c12-1 24 1 34 6zM52 32c10-6 22-7 34-6v48c-12-1-24 1-34 6z" fill="#fff"/>'
				. '<path d="M20 38h20M20 48h22M20 58h18M60 38h20M58 48h22M62 58h16" stroke="' . chkm_art_color( 'm1' ) . '" stroke-width="3" stroke-linecap="round"/>';
		case 'bible':
			return '<rect x="22" y="12" width="56" height="76" rx="6" fill="' . $c . '"/><rect x="70" y="16" width="8" height="68" fill="#fff" opacity=".85"/>'
				. '<rect x="46" y="28" width="8" height="38" rx="2" fill="' . $sun . '"/><rect x="36" y="38" width="28" height="8" rx="2" fill="' . $sun . '"/>';
		case 'note':
			return '<g fill="' . $c . '"><ellipse cx="30" cy="76" rx="13" ry="10" transform="rotate(-20 30 76)"/><ellipse cx="74" cy="66" rx="13" ry="10" transform="rotate(-20 74 66)"/>'
				. '<rect x="38" y="20" width="6" height="56"/><rect x="82" y="10" width="6" height="56"/><path d="M38 20L88 8v14L38 34z"/></g>';
		case 'bolt':
			return '<polygon points="58,4 20,56 46,56 38,96 82,40 56,40 66,4" fill="' . $c . '" stroke="' . $c . '" stroke-width="4" stroke-linejoin="round"/>';
		case 'bubble':
			return '<path d="M20 16h60a12 12 0 0 1 12 12v32a12 12 0 0 1-12 12H48L30 88V72H20A12 12 0 0 1 8 60V28a12 12 0 0 1 12-12z" fill="' . $c . '"/>'
				. '<circle cx="34" cy="44" r="5" fill="#fff"/><circle cx="50" cy="44" r="5" fill="#fff"/><circle cx="66" cy="44" r="5" fill="#fff"/>';
		case 'cup':
			return '<path d="M36 26q-6-8 0-14M50 26q-6-8 0-14M64 26q-6-8 0-14" fill="none" stroke="' . chkm_art_color( 'm2' ) . '" stroke-width="4" stroke-linecap="round"/>'
				. '<path d="M70 44h6a12 12 0 0 1 0 24h-8" fill="none" stroke="' . $c . '" stroke-width="7"/>'
				. '<path d="M20 34h54v30a18 18 0 0 1-18 18H38a18 18 0 0 1-18-18z" fill="' . $c . '"/>'
				. '<ellipse cx="48" cy="88" rx="38" ry="6" fill="' . chkm_art_color( 'm1' ) . '"/><path d="M38 54a8 8 0 0 1 16 0q0 8-8 12q-8-4-8-12z" fill="#fff" opacity=".8"/>';
		case 'badge':
			return '<rect x="12" y="20" width="76" height="62" rx="9" fill="' . $c . '"/><rect x="18" y="40" width="64" height="36" rx="5" fill="#fff"/>'
				. '<circle cx="50" cy="30" r="4" fill="#fff"/><path d="M50 72C38 63 34 56 38 50c3-4 9-4 12 1c3-5 9-5 12-1c4 6 0 13-12 22z" fill="' . $c . '"/>';
		case 'clipboard':
			return '<rect x="20" y="14" width="60" height="80" rx="8" fill="' . $c . '"/><rect x="27" y="24" width="46" height="62" rx="3" fill="#fff"/>'
				. '<rect x="38" y="8" width="24" height="12" rx="4" fill="' . $ink . '"/>'
				. '<path d="M33 40l4 4l7-8M33 56l4 4l7-8M33 72l4 4l7-8" fill="none" stroke="' . chkm_art_color( 'green' ) . '" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>'
				. '<path d="M50 40h16M50 56h16M50 72h16" stroke="' . chkm_art_color( 'm1' ) . '" stroke-width="3.5" stroke-linecap="round"/>';
		case 'tent':
			return '<path d="M50 20V6l14 5l-14 5" fill="' . $sun . '" stroke="' . $ink . '" stroke-width="2"/>'
				. '<polygon points="50,20 92,88 8,88" fill="' . $c . '" stroke="' . $c . '" stroke-width="4" stroke-linejoin="round"/>'
				. '<polygon points="50,46 66,88 34,88" fill="' . $ink . '" opacity=".75"/><path d="M50 20L36 88" stroke="#fff" stroke-width="2" opacity=".4"/>';
		case 'campfire':
			return '<g transform="rotate(18 50 82)"><rect x="18" y="76" width="64" height="11" rx="5.5" fill="' . chkm_art_color( 'wood' ) . '"/></g>'
				. '<g transform="rotate(-18 50 82)"><rect x="18" y="76" width="64" height="11" rx="5.5" fill="#8a5432"/></g>'
				. '<path d="M50 14C62 34 72 44 70 60a20 20 0 0 1-40 0c-1-12 8-18 10-30c6 8 6 12 10 16c2-10 2-20 0-32z" fill="' . chkm_art_color( 'flame' ) . '"/>'
				. '<path d="M50 44c6 8 10 12 9 20a9 9 0 0 1-18 0c0-6 6-10 9-20z" fill="' . $sun . '"/>';
		case 'compass':
			return '<circle cx="50" cy="50" r="40" fill="#fff" stroke="' . $c . '" stroke-width="8"/>'
				. '<polygon points="50,18 58,50 42,50" fill="' . chkm_art_color( 'c2' ) . '"/><polygon points="50,82 58,50 42,50" fill="' . $ink . '" opacity=".75"/>'
				. '<circle cx="50" cy="50" r="5" fill="' . $sun . '"/>';
		case 'flag':
			return '<rect x="24" y="10" width="5" height="84" rx="2.5" fill="' . $ink . '"/><path d="M29 14h50l-10 16l10 16H29z" fill="' . $c . '"/>';
		case 'ticket':
			return '<g transform="rotate(-12 50 50)"><path d="M10 28h80v14a8 8 0 0 0 0 16v14H10V58a8 8 0 0 0 0-16z" fill="' . $c . '"/>'
				. '<path d="M66 32v36" stroke="#fff" stroke-width="2.5" stroke-dasharray="4 4"/>'
				. '<polygon points="' . chkm_art_star_points( 38, 51, 13, 6 ) . '" fill="#fff"/></g>';
		case 'leaf':
			return '<path d="M16 84C16 42 46 16 86 14C86 56 60 84 16 84z" fill="' . $c . '"/><path d="M22 78Q48 50 76 24" fill="none" stroke="#fff" stroke-width="3" opacity=".7" stroke-linecap="round"/>';
		case 'house':
			return '<path d="M10 50L50 16L90 50" fill="' . chkm_art_color( 'c2' ) . '" stroke="' . chkm_art_color( 'c2' ) . '" stroke-width="6" stroke-linejoin="round"/>'
				. '<rect x="20" y="46" width="60" height="46" fill="#fff" stroke="' . $c . '" stroke-width="3"/>'
				. '<rect x="44" y="64" width="14" height="28" rx="2" fill="' . $c . '"/><rect x="27" y="56" width="12" height="12" fill="' . $sun . '"/><rect x="63" y="56" width="12" height="12" fill="' . $sun . '"/>';
		case 'splat':
			return '<path d="M50 14c6 12 14 4 20 10s-6 14 4 20s18 2 16 10s-14 4-14 14s8 14 0 18s-14-8-22-4s-8 14-16 10s0-14-10-18s-18 2-20-6s12-8 10-16s-12-10-6-16s14 6 20-2s12-20 18-20z" fill="' . $c . '"/>'
				. '<circle cx="88" cy="22" r="5" fill="' . $c . '"/><circle cx="12" cy="86" r="4" fill="' . $c . '"/>';
		case 'check':
			return '<circle cx="50" cy="50" r="40" fill="' . $c . '"/><path d="M32 51l12 12l24-26" fill="none" stroke="#fff" stroke-width="9" stroke-linecap="round" stroke-linejoin="round"/>';
		case 'flower':
			$petals = '';
			for ( $i = 0; $i < 6; $i++ ) {
				$petals .= '<ellipse cx="50" cy="26" rx="10" ry="16" transform="rotate(' . ( $i * 60 ) . ' 50 44)"/>';
			}
			return '<path d="M50 60V98" stroke="' . chkm_art_color( 'green' ) . '" stroke-width="5"/><path d="M50 82q-14-10-22-2q10 10 22 2z" fill="' . chkm_art_color( 'green' ) . '"/>'
				. '<g fill="' . $c . '">' . $petals . '</g><circle cx="50" cy="44" r="10" fill="' . $sun . '"/>';
		case 'crown':
			return '<path d="M12 74L8 30l22 20L50 18l20 32l22-20l-4 44z" fill="' . $sun . '" stroke="#c98a12" stroke-width="4" stroke-linejoin="round"/>'
				. '<rect x="12" y="72" width="76" height="12" rx="4" fill="#f0b429" stroke="#c98a12" stroke-width="4"/>'
				. '<circle cx="50" cy="56" r="6" fill="' . $c . '"/><circle cx="29" cy="60" r="4" fill="' . chkm_art_color( 'c2' ) . '"/><circle cx="71" cy="60" r="4" fill="' . chkm_art_color( 'c2' ) . '"/>';
		case 'i_phone':
			return '<rect x="32" y="14" width="36" height="72" rx="7" fill="none" stroke="#fff" stroke-width="6"/><circle cx="50" cy="74" r="3.5" fill="#fff"/>';
		case 'i_qr':
			return '<g fill="none" stroke="#fff" stroke-width="5"><rect x="22" y="22" width="20" height="20" rx="2"/><rect x="58" y="22" width="20" height="20" rx="2"/><rect x="22" y="58" width="20" height="20" rx="2"/></g>'
				. '<g fill="#fff"><rect x="29" y="29" width="6" height="6"/><rect x="65" y="29" width="6" height="6"/><rect x="29" y="65" width="6" height="6"/><rect x="58" y="58" width="8" height="8"/><rect x="70" y="70" width="8" height="8"/><rect x="70" y="58" width="8" height="5"/><rect x="58" y="72" width="6" height="6"/></g>'
				. '<path d="M10 24V10h14M76 10h14v14M90 76v14H76M24 90H10V76" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round"/>';
		case 'i_form':
			return '<rect x="26" y="18" width="48" height="66" rx="6" fill="none" stroke="#fff" stroke-width="5.5"/><rect x="40" y="12" width="20" height="11" rx="3" fill="#fff"/>'
				. '<path d="M35 40l3 3l6-6M35 54l3 3l6-6M35 68l3 3l6-6" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>'
				. '<path d="M51 40h14M51 54h14M51 68h14" stroke="#fff" stroke-width="4" stroke-linecap="round"/>';
		case 'i_done':
			return '<path d="M26 52l16 16l32-34" fill="none" stroke="#fff" stroke-width="10" stroke-linecap="round" stroke-linejoin="round"/>';
		case 'camera':
			return '<path d="M14 34a8 8 0 0 1 8-8h12l6-9h20l6 9h12a8 8 0 0 1 8 8v40a8 8 0 0 1-8 8H22a8 8 0 0 1-8-8z" fill="' . $c . '"/>'
				. '<circle cx="50" cy="54" r="16" fill="none" stroke="#fff" stroke-width="6"/><circle cx="74" cy="38" r="3.5" fill="#fff"/>';
		case 'dot':
			return '<circle cx="50" cy="50" r="40" fill="' . $c . '"/>';
	}
	return '';
}

/**
 * Place a drawing: a 100 x 100 drawing scaled to $size, centered on $x, $y.
 *
 * @param array $p [ name, x, y, size, rotate, color, seed ].
 * @return string
 */
function chkm_art_place( array $p ) {
	$p     = array_pad( $p, 7, 0 );
	$name  = (string) $p[0];
	$scale = (float) $p[3] / 100;
	$tf    = 'translate(' . ( $p[1] - $p[3] / 2 ) . ' ' . ( $p[2] - $p[3] / 2 ) . ')';
	if ( $p[4] ) {
		$tf .= ' rotate(' . (float) $p[4] . ' ' . ( $p[3] / 2 ) . ' ' . ( $p[3] / 2 ) . ')';
	}
	$tf .= ' scale(' . round( $scale, 4 ) . ')';
	return '<g transform="' . esc_attr( $tf ) . '">' . chkm_art_motif( $name, $p[5] ? (string) $p[5] : 'c1', (int) $p[6] ) . '</g>';
}
