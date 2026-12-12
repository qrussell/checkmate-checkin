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
	$out['default']   = __( 'CheckMate blue, no logo', 'checkmate-checkin' );
	$out['site']      = __( "Use this website's logo and colors", 'checkmate-checkin' );
	$out['site_logo'] = __( "Use this website's logo, with colors I choose", 'checkmate-checkin' );
	$out['custom']    = __( 'Choose a logo and colors', 'checkmate-checkin' );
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
		'primary'   => chkm_parse_color( $input['primary'] ?? '' ),
		'header'    => chkm_parse_color( $input['header'] ?? '' ),
		'show_name' => ! isset( $input['show_name'] ) || ! empty( $input['show_name'] ),
	);
}

/**
 * A color typed by a person, as #rrggbb: a hex code (#2f6fde, 2f6fde, #26d)
 * or rgb (rgb(47, 111, 222) or 47, 111, 222). '' if it is not a color.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function chkm_parse_color( $value ) {
	$value = strtolower( trim( (string) $value ) );
	if ( preg_match( '/^(?:rgba?\s*\(\s*)?(\d{1,3})\s*[,\s]\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})\s*(?:[,\/]\s*[\d.]+%?\s*)?\)?$/', $value, $m ) ) {
		if ( max( (int) $m[1], (int) $m[2], (int) $m[3] ) > 255 ) {
			return '';
		}
		return sprintf( '#%02x%02x%02x', (int) $m[1], (int) $m[2], (int) $m[3] );
	}
	if ( preg_match( '/^#?([0-9a-f]{3}|[0-9a-f]{6})$/', $value, $m ) ) {
		return chkm_clean_hex( '#' . $m[1] );
	}
	return '';
}

/**
 * A color field: the browser's color picker and a box for a hex code or rgb
 * value, kept in step (assets/branding-admin.js). The box carries the value,
 * so it works without the script too.
 *
 * @param string $name  Input name.
 * @param string $value #rrggbb.
 * @param string $label Label.
 */
function chkm_color_field( $name, $value, $label ) {
	$value = chkm_clean_hex( $value );
	$value = '' !== $value ? $value : CHKM_DEFAULT_PRIMARY;
	?>
	<span class="chkm-color-field">
		<input type="color" class="chkm-color-pick" value="<?php echo esc_attr( $value ); ?>" aria-label="<?php echo esc_attr( $label ); ?>">
		<input type="text" class="chkm-color-code code" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" size="18" spellcheck="false" autocomplete="off" placeholder="#2f6fde / rgb(47, 111, 222)" data-invalid="<?php esc_attr_e( 'Use a hex code like #2f6fde or rgb(47, 111, 222).', 'checkmate-checkin' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: what the color is for */ __( '%s: hex code or rgb', 'checkmate-checkin' ), $label ) ); ?>">
		<span class="chkm-color-label"><?php echo esc_html( $label ); ?></span>
	</span>
	<?php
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
	$palette = chkm_site_palette();
	return array(
		'logo'    => $logo,
		'primary' => chkm_pick_brand_color( $palette ),
	);
}

/**
 * The website theme's colors (slug => #rrggbb): the block theme's palette
 * (custom colors first), then a classic theme's Customizer colors.
 *
 * @return array<string,string>
 */
function chkm_site_palette() {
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
	return $palette;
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
 * The branding a page shows, as a "branding key": 0 for the site, an
 * organization id, or minus a workspace id when that workspace has its own
 * approved branding (see includes/workspace-branding.php). Pass it on to
 * chkm_branding() and chkm_mail() as it is.
 *
 * @param object|null $event     Event row, if the page is about one.
 * @param int         $workspace Workspace id, if not an event.
 * @return int
 */
function chkm_branding_org_id( $event = null, $workspace = 0 ) {
	$ws_id = $event ? (int) $event->workspace_id : absint( $workspace );
	$ws    = $ws_id ? chkm_get_workspace( $ws_id ) : null;
	if ( $ws && function_exists( 'chkm_ws_branding_live' ) && chkm_ws_branding_live( (int) $ws->id ) ) {
		return - (int) $ws->id;
	}
	if ( ! chkm_organizations_enabled() ) {
		return 0;
	}
	return $ws ? (int) $ws->organization_id : 0;
}

/**
 * The branding settings that apply for a branding key: the site's, an
 * organization's own (unless it follows the site), then a workspace's own
 * approved ones.
 *
 * @param int $key Branding key (see chkm_branding_org_id()).
 * @return array{0:array,1:int} Settings (from chkm_clean_branding()) and the organization id.
 */
function chkm_branding_settings_for( $key ) {
	$key      = (int) $key;
	$settings = chkm_get_branding_settings();
	$org_id   = $key > 0 ? $key : 0;
	$live     = null;
	if ( $key < 0 ) {
		$ws     = chkm_get_workspace( -$key );
		$org_id = ( $ws && chkm_organizations_enabled() ) ? (int) $ws->organization_id : 0;
		$live   = function_exists( 'chkm_ws_branding_live' ) ? chkm_ws_branding_live( -$key ) : null;
	}
	if ( $org_id ) {
		$own = chkm_get_org_branding_settings( $org_id );
		if ( 'inherit' !== $own['source'] ) {
			$settings = $own;
		}
	}
	if ( $live ) {
		$settings = $live;
	}
	return array( $settings, $org_id );
}

/**
 * The branding to show: logo URL, name, colors.
 *
 * @param int $org_id Branding key: 0 for the site, an organization id, or minus a workspace id (see chkm_branding_org_id()).
 * @return array{source:string,logo:string,name:string,show_name:bool,primary:string,primary_ink:string,header:string,header_ink:string}
 */
function chkm_branding( $org_id = 0 ) {
	static $cache = array();
	$org_id       = (int) $org_id;
	if ( isset( $cache[ $org_id ] ) ) {
		return $cache[ $org_id ];
	}
	list( $settings, $real_org ) = chkm_branding_settings_for( $org_id );
	$name                        = chkm_organization_name();
	$org                         = $real_org ? chkm_get_organization( $real_org ) : null;
	if ( $org ) {
		$name = (string) $org->name;
	}
	$logo    = '';
	$primary = '';
	$header  = '';
	if ( 'site' === $settings['source'] ) {
		$site    = chkm_site_brand();
		$logo    = $site['logo'];
		$primary = $site['primary'];
	} elseif ( 'site_logo' === $settings['source'] ) {
		$logo    = chkm_site_brand()['logo'];
		$primary = $settings['primary'];
		$header  = $settings['header'];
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
	 * @param int   $org_id Branding key: 0 for the site, an organization id, or minus a workspace id.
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
 * @param string $css_class Extra class.
 */
function chkm_brand_logo( array $brand, $css_class = '' ) {
	if ( '' === $brand['logo'] ) {
		return;
	}
	echo '<img class="chkm-brand-logo ' . esc_attr( $css_class ) . '" src="' . esc_url( $brand['logo'] ) . '" alt="' . esc_attr( $brand['show_name'] ? '' : $brand['name'] ) . '">';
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
 * @param string $name          Input name prefix, such as chkm_branding.
 * @param array  $settings      From chkm_clean_branding().
 * @param bool   $for_org       Offer "Same as the site".
 * @param string $inherit_label Other words for "Same as the site".
 */
function chkm_render_branding_fields( $name, array $settings, $for_org = false, $inherit_label = '' ) {
	$in_app  = function_exists( 'chkm_manage_in_app' ) && chkm_manage_in_app();
	$site    = chkm_site_brand();
	$logo    = $settings['logo_id'] ? (string) wp_get_attachment_image_url( $settings['logo_id'], 'medium' ) : '';
	$primary = '' !== $settings['primary'] ? $settings['primary'] : CHKM_DEFAULT_PRIMARY;
	?>
	<tr class="chkm-branding">
		<th scope="row"><?php esc_html_e( 'Logo and colors', 'checkmate-checkin' ); ?></th>
		<td>
			<fieldset>
				<?php foreach ( chkm_branding_sources( $for_org ) as $key => $label ) : ?>
					<?php $label = ( 'inherit' === $key && '' !== $inherit_label ) ? $inherit_label : $label; ?>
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
				<p class="chkm-branding-site-logo">
					<?php if ( '' !== $site['logo'] ) : ?>
						<img src="<?php echo esc_url( $site['logo'] ); ?>" alt="">
					<?php else : ?>
						<em><?php esc_html_e( 'No logo or site icon found. Add one under Appearance → Customize → Site Identity.', 'checkmate-checkin' ); ?></em>
					<?php endif; ?>
				</p>
				<p class="chkm-branding-own-logo">
					<input type="hidden" class="chkm-logo-id" name="<?php echo esc_attr( $name ); ?>[logo_id]" value="<?php echo esc_attr( (string) $settings['logo_id'] ); ?>">
					<span class="chkm-logo-preview"><?php echo '' !== $logo ? '<img src="' . esc_url( $logo ) . '" alt="">' : ''; ?></span>
					<?php if ( ! $in_app ) : ?>
					<button type="button" class="button chkm-logo-pick" data-title="<?php esc_attr_e( 'Choose a logo', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Choose logo', 'checkmate-checkin' ); ?></button>
					<?php endif; ?>
					<button type="button" class="button-link chkm-logo-clear"<?php echo '' === $logo ? ' hidden' : ''; ?>><?php esc_html_e( 'Remove logo', 'checkmate-checkin' ); ?></button>
				</p>
				<p><?php chkm_color_field( $name . '[primary]', $primary, __( 'Main color: buttons, links and headings', 'checkmate-checkin' ) ); ?></p>
				<p><?php chkm_color_field( $name . '[header]', '' !== $settings['header'] ? $settings['header'] : $primary, __( "Top bar of the app (and the phone's status bar)", 'checkmate-checkin' ) ); ?></p>
				<p class="description"><?php esc_html_e( 'Pick a color, or type its hex code (#2f6fde) or rgb value (rgb(47, 111, 222)).', 'checkmate-checkin' ); ?></p>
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
