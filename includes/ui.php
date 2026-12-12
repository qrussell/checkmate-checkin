<?php
/**
 * Shared pieces of the phone screens: hint boxes and the stylesheet that
 * gives buttons their colors (assets/ui.css).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Echo a hint box: "? How this works", closed until tapped, with the
 * explanation inside. Use it for text that helps the first time but gets in
 * the way after that.
 *
 * @param string|string[] $text  Plain text, or several paragraphs.
 * @param string          $label The line to tap. Default "How this works".
 * @param bool            $open  Start open (say, until the first use).
 */
function chkm_hint( $text, $label = '', $open = false ) {
	echo chkm_get_hint( $text, $label, $open ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
}

/**
 * A hint box as HTML. See chkm_hint().
 *
 * @param string|string[] $text  Plain text, or several paragraphs.
 * @param string          $label The line to tap.
 * @param bool            $open  Start open.
 * @return string
 */
function chkm_get_hint( $text, $label = '', $open = false ) {
	$label = '' !== $label ? $label : __( 'How this works', 'checkmate-checkin' );
	$body  = '';
	foreach ( (array) $text as $paragraph ) {
		if ( '' !== (string) $paragraph ) {
			$body .= '<p>' . esc_html( (string) $paragraph ) . '</p>';
		}
	}
	if ( '' === $body ) {
		return '';
	}
	return '<details class="chkm-hint"' . ( $open ? ' open' : '' ) . '><summary>' . esc_html( $label ) . '</summary><div class="chkm-hint-body">' . $body . '</div></details>';
}

/**
 * Echo a heading with a "?" beside it that opens the explanation below.
 *
 * @param string          $title Heading text.
 * @param string|string[] $text  The explanation.
 * @param string          $tag   h2 or h3.
 */
function chkm_heading_hint( $title, $text, $tag = 'h3' ) {
	$tag  = in_array( $tag, array( 'h2', 'h3' ), true ) ? $tag : 'h3';
	$body = '';
	foreach ( (array) $text as $paragraph ) {
		if ( '' !== (string) $paragraph ) {
			$body .= '<p>' . esc_html( (string) $paragraph ) . '</p>';
		}
	}
	echo '<div class="chkm-title-row"><' . $tag . '>' . esc_html( $title ) . '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $tag is h2 or h3.
	if ( '' !== $body ) {
		echo '<details class="chkm-hint"><summary><span class="chkm-sr">' . esc_html__( 'How this works', 'checkmate-checkin' ) . '</span></summary><div class="chkm-hint-body">' . $body . '</div></details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
	echo '</div>';
}

/**
 * Prints a stylesheet <link> right here, through WordPress's style queue.
 *
 * CheckMate's own full pages (app, check-in, sign-up, account, poster) skip
 * wp_head() on purpose, so they print their files where the page needs them.
 *
 * @param string $src The file's URL, with its own ?ver=.
 */
function chkm_page_style( $src ) {
	$handle = chkm_page_asset_handle( $src );
	if ( ! wp_style_is( $handle, 'registered' ) ) {
		wp_register_style( $handle, $src, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the URL carries its own ?ver=.
	}
	wp_print_styles( $handle );
}

/**
 * Prints a <script src> right here, through WordPress's script queue (see chkm_page_style()).
 *
 * @param string $src   The file's URL, with its own ?ver=.
 * @param bool   $defer Load it with defer.
 */
function chkm_page_script( $src, $defer = false ) {
	$handle = chkm_page_asset_handle( $src );
	if ( ! wp_script_is( $handle, 'registered' ) ) {
		$args = $defer ? array( 'strategy' => 'defer' ) : array();
		wp_register_script( $handle, $src, array(), null, $args + array( 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the URL carries its own ?ver=.
	}
	wp_print_scripts( $handle );
}

/**
 * The queue handle for a file printed by chkm_page_style() or chkm_page_script().
 *
 * @param string $src The file's URL.
 * @return string Such as chkm-page-app.
 */
function chkm_page_asset_handle( $src ) {
	return 'chkm-page-' . sanitize_key( pathinfo( (string) wp_parse_url( $src, PHP_URL_PATH ), PATHINFO_FILENAME ) );
}

/**
 * The design system stylesheet's URL, for pages that print their own <link>s.
 *
 * @return string
 */
function chkm_ui_css_url() {
	return CHKM_URL . 'assets/ui.css?ver=' . CHKM_VERSION;
}

/**
 * Load the design system on pages that use wp_enqueue_style (the shortcodes).
 */
function chkm_enqueue_ui_css() {
	wp_enqueue_style( 'chkm-ui', CHKM_URL . 'assets/ui.css', array(), CHKM_VERSION );
}

/**
 * Echo the script that applies this device's Light / Dark choice before the
 * page paints (no flash). With no choice the phone's setting decides.
 */
function chkm_theme_head() {
	echo "<script>try{var chkmT=localStorage.getItem('chkmTheme');if(chkmT==='light'||chkmT==='dark'){document.documentElement.setAttribute('data-theme',chkmT);}}catch(e){}</script>\n";
}

/**
 * The labels of the three appearance choices.
 *
 * @return array<string,string>
 */
function chkm_theme_choices() {
	return array(
		'system' => __( 'System', 'checkmate-checkin' ),
		'light'  => __( 'Light', 'checkmate-checkin' ),
		'dark'   => __( 'Dark', 'checkmate-checkin' ),
	);
}

/**
 * Echo the Light / Dark / System switch. Remembered on this device only
 * (assets/theme.js).
 *
 * @param bool $compact One button in the app's top bar that steps through the choices.
 */
function chkm_theme_switch( $compact = false ) {
	$choices = chkm_theme_choices();
	if ( $compact ) {
		echo '<button type="button" class="chkm-theme-cycle" data-chkm-theme-cycle data-labels="' . esc_attr( wp_json_encode( $choices ) ) . '" aria-label="' . esc_attr__( 'Appearance', 'checkmate-checkin' ) . '"><span class="chkm-theme-icon" aria-hidden="true"></span></button>';
		return;
	}
	echo '<div class="chkm-theme-switch" role="radiogroup" aria-label="' . esc_attr__( 'Appearance', 'checkmate-checkin' ) . '">';
	foreach ( $choices as $key => $label ) {
		echo '<button type="button" role="radio" aria-checked="false" data-chkm-theme="' . esc_attr( $key ) . '"><span class="chkm-theme-icon chkm-theme-icon-' . esc_attr( $key ) . '" aria-hidden="true"></span>' . esc_html( $label ) . '</button>';
	}
	echo '</div>';
}

/**
 * The switch's script tag.
 */
function chkm_theme_script() {
	chkm_page_script( chkm_app_file_url( 'theme.js' ) );
}

/**
 * The loading feedback script (assets/loading.js): a bar at the top while the
 * next page loads, a spinner on the tapped button and one send per form.
 * Printed at the end of CheckMate's own pages, which print no footer scripts.
 */
function chkm_loading_script() {
	$src    = chkm_app_file_url( 'loading.js' );
	$handle = chkm_page_asset_handle( $src );
	if ( ! wp_script_is( $handle, 'registered' ) ) {
		wp_register_script( $handle, $src, array(), null, array( 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the URL carries its own ?ver=.
		$text = array(
			'loading' => __( 'Loading…', 'checkmate-checkin' ),
			'still'   => __( 'Still working…', 'checkmate-checkin' ),
			'hint'    => __( 'This is taking longer than usual. Check your connection. If nothing happens, tap again or reload the page.', 'checkmate-checkin' ),
		);
		wp_add_inline_script( $handle, 'window.chkmBusyText=' . wp_json_encode( $text ) . ';', 'before' );
	}
	wp_print_scripts( $handle );
}

/**
 * The script for tables saved with one button (form[data-chkm-rows-form]):
 * add and remove rows, and a warning on leaving with changes not saved.
 * Printed in place, after the form, because the app prints no footer scripts.
 */
function chkm_rows_form_script() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	// Shared by wp-admin and the app, which prints no footer scripts.
	chkm_page_script( CHKM_URL . 'assets/rows-form.js?ver=' . CHKM_VERSION );
}
