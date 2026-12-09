<?php
/**
 * Branding: the logo and colors on the phone screens (app, check-in, sign-up,
 * account, stations) and the installed app's colors.
 *
 * Three sources: CheckMate's own look, the website's logo and colors (its
 * custom logo or site icon, and its theme's color palette), or a logo and
 * colors chosen here. With organizations on, each organization can have its
 * own, or follow the site's. Check in (green), check out (yellow) and remove
 * (red) keep their colors whatever the brand, so they always mean the same.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CHKM_BRANDING_OPTION', 'chkm_branding' );
define( 'CHKM_ORG_BRANDING_OPTION', 'chkm_org_branding' );
define( 'CHKM_DEFAULT_PRIMARY', '#2f6fde' );

/**
 * Branding sources.
 *
 * @param bool $for_org Include "Same as the site", for an organization.
 * @return array<string,string>
 */
function chkm_branding_sources( $for_org = false ) {
	$out = array();
	if ( $for_org ) {
		$out['inherit'] = __( 'Same as the site', 'checkmate-checkin' );
	}
	$out['default'] = __( 'CheckMate blue, no logo', 'checkmate-checkin' );
	$out['site']    = __( "Use this website's logo and colors", 'checkmate-checkin' );
	$out['custom']  = __( 'Choose a logo and colors', 'checkmate-checkin' );
	return $out;
}

/**
 * Clean branding settings.
 *
 * @param mixed $input   Raw values.
 * @param bool  $for_org Allow "inherit".
 * @return array{source:string,logo_id:int,primary:string,header:string,show_name:bool}
 */
function chkm_clean_branding( $input, $for_org = false ) {
	$input   = is_array( $input ) ? $input : array();
	$sources = chkm_branding_sources( $for_org );
	$source  = (string) ( $input['source'] ?? '' );
	if ( ! isset( $sources[ $source ] ) ) {
		$source = $for_org ? 'inherit' : 'default';
	}
	return array(
		'source'    => $source,
		'logo_id'   => absint( $input['logo_id'] ?? 0 ),
		'primary'   => chkm_clean_hex( $input['primary'] ?? '' ),
		'header'    => chkm_clean_hex( $input['header'] ?? '' ),
		'show_name' => ! isset( $input['show_name'] ) || ! empty( $input['show_name'] ),
	);
}

/**
 * A #rrggbb color, or ''.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function chkm_clean_hex( $value ) {
	$value = strtolower( trim( (string) $value ) );
	if ( preg_match( '/^#([0-9a-f]{3})$/', $value, $m ) ) {
		$value = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
	}
	return preg_match( '/^#[0-9a-f]{6}$/', $value ) ? $value : '';
}

/**
 * The site's branding settings.
 *
 * @return array
 */
function chkm_get_branding_settings() {
	return chkm_clean_branding( get_option( CHKM_BRANDING_OPTION, array() ) );
}

/**
 * An organization's branding settings ("inherit" when it has none).
 *
 * @param int $org_id Organization id.
 * @return array
 */
function chkm_get_org_branding_settings( $org_id ) {
	$all = get_option( CHKM_ORG_BRANDING_OPTION, array() );
	$all = is_array( $all ) ? $all : array();
	return chkm_clean_branding( $all[ absint( $org_id ) ] ?? array(), true );
}

/**
 * Save an organization's branding settings.
 *
 * @param int   $org_id Organization id.
 * @param mixed $input  Raw values.
 */
function chkm_save_org_branding_settings( $org_id, $input ) {
	$all                      = get_option( CHKM_ORG_BRANDING_OPTION, array() );
	$all                      = is_array( $all ) ? $all : array();
	$all[ absint( $org_id ) ] = chkm_clean_branding( $input, true );
	update_option( CHKM_ORG_BRANDING_OPTION, $all, false );
}

/**
 * The website's own logo and main color, as far as WordPress tells them: the
 * theme's custom logo (or else the site icon), and from the theme's color
 * palette the color named primary, brand, accent or secondary (or else the
 * first color that is not near white, black or gray).
 *
 * @return array{logo:string,primary:string}
 */
function chkm_site_brand() {
	$logo    = '';
	$logo_id = (int) get_theme_mod( 'custom_logo' );
	if ( $logo_id ) {
		$logo = (string) wp_get_attachment_image_url( $logo_id, 'medium' );
	}
	if ( '' === $logo ) {
		$logo = (string) get_site_icon_url( 192 );
	}
	$palette = array();
	if ( function_exists( 'wp_get_global_settings' ) ) {
		$colors = wp_get_global_settings( array( 'color', 'palette' ) );
		foreach ( array( 'custom', 'theme' ) as $origin ) {
			if ( ! empty( $colors[ $origin ] ) && is_array( $colors[ $origin ] ) ) {
				foreach ( $colors[ $origin ] as $entry ) {
					$hex = chkm_clean_hex( $entry['color'] ?? '' );
					if ( '' !== $hex ) {
						$palette[ sanitize_key( (string) ( $entry['slug'] ?? '' ) ) ] = $hex;
					}
				}
			}
		}
	}
	// Classic themes keep their colors as Customizer settings.
	foreach ( array( 'primary_color', 'accent_color', 'link_color', 'header_textcolor' ) as $mod ) {
		$hex = chkm_clean_hex( (string) get_theme_mod( $mod, '' ) );
		if ( '' === $hex && 'header_textcolor' === $mod ) {
			$hex = chkm_clean_hex( '#' . ltrim( (string) get_theme_mod( $mod, '' ), '#' ) );
		}
		if ( '' !== $hex ) {
			$palette[ $mod ] = $hex;
		}
	}
	return array(
		'logo'    => $logo,
		'primary' => chkm_pick_brand_color( $palette ),
	);
}

/**
 * Pick a brand color from a theme palette (slug => #rrggbb).
 *
 * @param array<string,string> $palette Colors by slug.
 * @return string '' if none fits.
 */
function chkm_pick_brand_color( array $palette ) {
	foreach ( array( 'primary', 'brand', 'primary_color', 'accent', 'accent_color', 'secondary', 'vivid-cyan-blue', 'link_color' ) as $slug ) {
		if ( isset( $palette[ $slug ] ) && chkm_color_is_usable( $palette[ $slug ] ) ) {
			return $palette[ $slug ];
		}
	}
	foreach ( $palette as $slug => $hex ) {
		if ( false !== strpos( (string) $slug, 'primary' ) || false !== strpos( (string) $slug, 'accent' ) ) {
			if ( chkm_color_is_usable( $hex ) ) {
				return $hex;
			}
		}
	}
	foreach ( $palette as $hex ) {
		if ( chkm_color_is_usable( $hex ) ) {
			return $hex;
		}
	}
	return '';
}

/**
 * A color that can carry a button: not near white or black, and not gray.
 *
 * @param string $hex #rrggbb.
 * @return bool
 */
function chkm_color_is_usable( $hex ) {
	$rgb = chkm_hex_rgb( $hex );
	if ( ! $rgb ) {
		return false;
	}
	$lum = chkm_luminance( $hex );
	$sat = max( $rgb ) - min( $rgb );
	return $lum > 0.03 && $lum < 0.8 && $sat >= 40;
}

/**
 * A #rrggbb color as [r, g, b].
 *
 * @param string $hex Color.
 * @return int[] Empty if not a color.
 */
function chkm_hex_rgb( $hex ) {
	$hex = chkm_clean_hex( $hex );
	if ( '' === $hex ) {
		return array();
	}
	return array( hexdec( substr( $hex, 1, 2 ) ), hexdec( substr( $hex, 3, 2 ) ), hexdec( substr( $hex, 5, 2 ) ) );
}

/**
 * Relative luminance (WCAG), 0 black to 1 white.
 *
 * @param string $hex #rrggbb.
 * @return float
 */
function chkm_luminance( $hex ) {
	$rgb = chkm_hex_rgb( $hex );
	if ( ! $rgb ) {
		return 0.0;
	}
	$lin = array_map(
		function ( $c ) {
			$c = $c / 255;
			return $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		},
		$rgb
	);
	return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
}

/**
 * The color, darkened as little as needed to reach 4.5:1 on white.
 *
 * @param string $hex #rrggbb.
 * @return string
 */
function chkm_readable_on_white( $hex ) {
	$rgb = chkm_hex_rgb( $hex );
	if ( ! $rgb ) {
		return CHKM_DEFAULT_PRIMARY;
	}
	for ( $i = 0; $i < 40; $i++ ) {
		$out = sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] );
		if ( 1.05 / ( chkm_luminance( $out ) + 0.05 ) >= 4.5 ) {
			return $out;
		}
		$rgb = array_map(
			function ( $c ) {
				return (int) floor( $c * 0.94 );
			},
			$rgb
		);
	}
	return '#10131a';
}

/**
 * Text color that reads on a background: white or a near black.
 *
 * @param string $hex Background.
 * @return string
 */
function chkm_ink_for( $hex ) {
	$lum = chkm_luminance( $hex );
	// Contrast with white vs. with #10131a; pick the higher.
	$white = 1.05 / ( $lum + 0.05 );
	$dark  = ( $lum + 0.05 ) / ( chkm_luminance( '#10131a' ) + 0.05 );
	return $white >= $dark ? '#ffffff' : '#10131a';
}

/**
 * The organization whose branding a page shows.
 *
 * @param object|null $event     Event row, if the page is about one.
 * @param int         $workspace Workspace id, if not an event.
 * @return int Organization id, 0 for the site.
 */
function chkm_branding_org_id( $event = null, $workspace = 0 ) {
	if ( ! chkm_organizations_enabled() ) {
		return 0;
	}
	$ws_id = $event ? (int) $event->workspace_id : absint( $workspace );
	$ws    = $ws_id ? chkm_get_workspace( $ws_id ) : null;
	return $ws ? (int) $ws->organization_id : 0;
}

/**
 * The branding to show: logo URL, name, colors.
 *
 * @param int $org_id Organization id, 0 for the site.
 * @return array{source:string,logo:string,name:string,show_name:bool,primary:string,primary_ink:string,header:string,header_ink:string}
 */
function chkm_branding( $org_id = 0 ) {
	static $cache = array();
	$org_id       = absint( $org_id );
	if ( isset( $cache[ $org_id ] ) ) {
		return $cache[ $org_id ];
	}
	$settings = chkm_get_branding_settings();
	$name     = chkm_organization_name();
	if ( $org_id ) {
		$org = chkm_get_organization( $org_id );
		if ( $org ) {
			$name = (string) $org->name;
		}
		$own = chkm_get_org_branding_settings( $org_id );
		if ( 'inherit' !== $own['source'] ) {
			$settings = $own;
		}
	}
	$logo    = '';
	$primary = '';
	$header  = '';
	if ( 'site' === $settings['source'] ) {
		$site    = chkm_site_brand();
		$logo    = $site['logo'];
		$primary = $site['primary'];
	} elseif ( 'custom' === $settings['source'] ) {
		$logo    = $settings['logo_id'] ? (string) wp_get_attachment_image_url( $settings['logo_id'], 'medium' ) : '';
		$primary = $settings['primary'];
		$header  = $settings['header'];
	}
	$primary = '' !== $primary ? $primary : CHKM_DEFAULT_PRIMARY;
	$header  = '' !== $header ? $header : $primary;
	// Buttons, links and headings sit on white: darken a light brand color
	// until it reads there (WCAG AA, 4.5:1). The top bar keeps it as chosen.
	$primary = chkm_readable_on_white( $primary );
	$brand   = array(
		'source'      => $settings['source'],
		'logo'        => $logo,
		'name'        => $name,
		'show_name'   => '' === $logo || $settings['show_name'],
		'primary'     => $primary,
		'primary_ink' => chkm_ink_for( $primary ),
		'header'      => $header,
		'header_ink'  => chkm_ink_for( $header ),
	);
	/**
	 * Filter the branding a CheckMate page shows.
	 *
	 * @param array $brand  Logo, name and colors.
	 * @param int   $org_id Organization id, 0 for the site.
	 */
	$cache[ $org_id ] = apply_filters( 'chkm_branding', $brand, $org_id );
	return $cache[ $org_id ];
}

/**
 * A <style> that puts the brand's colors into the design system
 * (assets/ui.css). Nothing for CheckMate's own look.
 *
 * @param array $brand From chkm_branding().
 * @return string
 */
function chkm_brand_style( array $brand ) {
	if ( CHKM_DEFAULT_PRIMARY === $brand['primary'] && $brand['header'] === $brand['primary'] ) {
		return '';
	}
	$p   = $brand['primary'];
	$css = ':root{--chkm-accent:' . $p . ';--chkm-primary:' . $p . ';--chkm-primary-ink:' . $brand['primary_ink'] . ';--chkm-primary-soft:color-mix(in srgb,' . $p . ' 12%,#fff);--chkm-header:' . $brand['header'] . ';--chkm-header-ink:' . $brand['header_ink'] . ';}';
	// Dark mode: the same hue, lighter, so it reads on a dark card.
	$dark = '{--chkm-accent:color-mix(in srgb,' . $p . ' 62%,#fff);--chkm-primary:color-mix(in srgb,' . $p . ' 62%,#fff);--chkm-primary-ink:#0b1530;--chkm-primary-soft:color-mix(in srgb,' . $p . ' 28%,#1d2230);--chkm-header:' . $brand['header'] . ';--chkm-header-ink:' . $brand['header_ink'] . ';}';
	// Dark when the phone is dark (unless switched to Light), or when switched to Dark.
	$css .= '@media (prefers-color-scheme: dark){:root:not([data-theme="light"])' . $dark . '}:root[data-theme="dark"]' . $dark;
	return '<style id="chkm-brand">' . $css . '</style>';
}

/**
 * Echo the brand's <style> and theme-color for a page's <head>.
 *
 * @param array $brand From chkm_branding().
 */
function chkm_brand_head( array $brand ) {
	echo chkm_brand_style( $brand ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- colors are cleaned #rrggbb.
}

/**
 * Echo the logo (and the name, unless the logo replaces it).
 *
 * @param array  $brand From chkm_branding().
 * @param string $class Extra class.
 */
function chkm_brand_logo( array $brand, $class = '' ) {
	if ( '' === $brand['logo'] ) {
		return;
	}
	echo '<img class="chkm-brand-logo ' . esc_attr( $class ) . '" src="' . esc_url( $brand['logo'] ) . '" alt="' . esc_attr( $brand['show_name'] ? '' : $brand['name'] ) . '">';
}

/**
 * Echo the line above a page's title: the logo, and the name unless the logo
 * replaces it.
 *
 * @param array $brand From chkm_branding().
 */
function chkm_brand_masthead( array $brand ) {
	echo '<p class="chkm-org' . ( '' !== $brand['logo'] ? ' chkm-org-logo' : '' ) . '">';
	chkm_brand_logo( $brand );
	if ( $brand['show_name'] ) {
		echo '<span>' . esc_html( $brand['name'] ) . '</span>';
	}
	echo '</p>';
}

// ---------------------------------------------------------------------------
// Settings fields (CheckMate → Settings, and each organization)
// ---------------------------------------------------------------------------

/**
 * Echo the branding fields as form-table rows.
 *
 * @param string $name     Input name prefix, such as chkm_branding.
 * @param array  $settings From chkm_clean_branding().
 * @param bool   $for_org  Offer "Same as the site".
 */
function chkm_render_branding_fields( $name, array $settings, $for_org = false ) {
	$site    = chkm_site_brand();
	$logo    = $settings['logo_id'] ? (string) wp_get_attachment_image_url( $settings['logo_id'], 'medium' ) : '';
	$primary = '' !== $settings['primary'] ? $settings['primary'] : CHKM_DEFAULT_PRIMARY;
	?>
	<tr class="chkm-branding">
		<th scope="row"><?php esc_html_e( 'Logo and colors', 'checkmate-checkin' ); ?></th>
		<td>
			<fieldset>
				<?php foreach ( chkm_branding_sources( $for_org ) as $key => $label ) : ?>
					<label class="chkm-branding-source"><input type="radio" name="<?php echo esc_attr( $name ); ?>[source]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $settings['source'], $key ); ?>> <?php echo esc_html( $label ); ?></label><br>
				<?php endforeach; ?>
			</fieldset>
			<div class="chkm-branding-site">
				<p class="description">
					<?php esc_html_e( "From this website: its logo (Appearance → Customize or the Site Editor), or the site icon if it has no logo, and the main color of its theme's palette.", 'checkmate-checkin' ); ?>
				</p>
				<p class="chkm-branding-preview">
					<?php if ( '' !== $site['logo'] ) : ?>
						<img src="<?php echo esc_url( $site['logo'] ); ?>" alt="">
					<?php else : ?>
						<em><?php esc_html_e( 'No logo or site icon found.', 'checkmate-checkin' ); ?></em>
					<?php endif; ?>
					<?php if ( '' !== $site['primary'] ) : ?>
						<span class="chkm-swatch" style="background:<?php echo esc_attr( $site['primary'] ); ?>"></span> <code><?php echo esc_html( $site['primary'] ); ?></code>
					<?php else : ?>
						<em><?php esc_html_e( 'No theme color found: CheckMate blue is used.', 'checkmate-checkin' ); ?></em>
					<?php endif; ?>
				</p>
			</div>
			<div class="chkm-branding-custom">
				<p>
					<input type="hidden" class="chkm-logo-id" name="<?php echo esc_attr( $name ); ?>[logo_id]" value="<?php echo esc_attr( (string) $settings['logo_id'] ); ?>">
					<span class="chkm-logo-preview"><?php if ( '' !== $logo ) : ?><img src="<?php echo esc_url( $logo ); ?>" alt=""><?php endif; ?></span>
					<button type="button" class="button chkm-logo-pick" data-title="<?php esc_attr_e( 'Choose a logo', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Choose logo', 'checkmate-checkin' ); ?></button>
					<button type="button" class="button-link chkm-logo-clear"<?php echo '' === $logo ? ' hidden' : ''; ?>><?php esc_html_e( 'Remove logo', 'checkmate-checkin' ); ?></button>
				</p>
				<p>
					<label><input type="color" name="<?php echo esc_attr( $name ); ?>[primary]" value="<?php echo esc_attr( $primary ); ?>"> <?php esc_html_e( 'Main color: buttons, links and headings', 'checkmate-checkin' ); ?></label>
				</p>
				<p>
					<label><input type="color" name="<?php echo esc_attr( $name ); ?>[header]" value="<?php echo esc_attr( '' !== $settings['header'] ? $settings['header'] : $primary ); ?>"> <?php esc_html_e( "Top bar of the app (and the phone's status bar)", 'checkmate-checkin' ); ?></label>
				</p>
			</div>
			<p>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[show_name]" value="0">
				<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[show_name]" value="1" <?php checked( $settings['show_name'] ); ?>> <?php esc_html_e( 'Show the name beside the logo', 'checkmate-checkin' ); ?></label>
			</p>
			<p class="description"><?php esc_html_e( 'Check in stays green, check out yellow and remove red, whatever the colors, so they always mean the same. Text on your colors turns white or dark by itself so it stays readable.', 'checkmate-checkin' ); ?></p>
		</td>
	</tr>
	<?php
}

/**
 * Load the media library and the branding script on a settings screen.
 */
function chkm_enqueue_branding_admin() {
	wp_enqueue_media();
	wp_enqueue_script( 'chkm-branding-admin', CHKM_URL . 'assets/branding-admin.js', array( 'jquery' ), CHKM_VERSION, true );
	wp_enqueue_style( 'chkm-admin', CHKM_URL . 'assets/admin.css', array(), CHKM_VERSION );
}
