<?php
/**
 * License and updates, from Cielo Cloud's license server.
 *
 * CheckMate is free, and so are its updates: a site without a license still
 * gets them (the store's product is set to "Sites without a license: Can
 * update"). A free license is optional but recommended: it ties the site to
 * the owner's email on cielocloud.org, so they hear about end-of-support and
 * security notices, and it is how Cielo Cloud sees how many sites use
 * CheckMate. Nothing in CheckMate needs a license.
 *
 * The work is done by the Cielo License SDK in cielo-license/ (a copy of the
 * license server's sdk/ folder, never edited), registered in the main plugin
 * file with cielo_license_register(). Its settings (the store's addresses and
 * signing keys, the Get license button) are in cielo-license.json, which comes
 * from cielocloud.org > Licenses > Integrate. The SDK asks the license server
 * where updates come from (GitHub releases of qrussell/checkmate-checkin,
 * betas included for sites on a beta), accepts only answers signed with the
 * store's key, checks the zip's SHA-256 before installing, and adds the
 * Plugins row's Check for updates link. This file adds CheckMate's text around
 * the SDK's License box and the Plugins row's Get a free license link.
 *
 * A license belongs to one email address and works on one site at a time.
 * Moving to a new domain: deactivate on the old site, then activate on the new
 * one (or free the old site under My licenses on cielocloud.org).
 *
 * @package CheckMate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** CheckMate's product slug on the license server (the "slug" in cielo-license.json). It can't change later. */
define( 'CHKM_LICENSE_PRODUCT', 'checkmate-checkin' );
define( 'CHKM_ISSUES_URL', 'https://github.com/qrussell/checkmate-checkin/issues' );

/**
 * The SDK's license client for CheckMate, or null before plugins_loaded, when
 * the SDK is missing, or when cielo-license.json lacks the store's settings.
 *
 * @return Cielo_License_Client|null
 */
function chkm_license_client() {
	return function_exists( 'cielo_license' ) ? cielo_license( CHKM_LICENSE_PRODUCT ) : null;
}

/** Whether this site holds a valid license, from the last signed answer (no request). */
function chkm_license_is_active() {
	$client = chkm_license_client();
	return $client && $client->is_active();
}

/**
 * Whether this site's license includes something ("updates", "templates",
 * "addons"), from the last signed answer. Nothing in CheckMate is switched on
 * or off by it today; it is here for add-ons and later use.
 *
 * @param string $type What to ask about.
 * @return bool
 */
function chkm_license_includes( $type ) {
	$client = chkm_license_client();
	return $client && $client->includes( $type );
}

/* ---------- CheckMate → Settings: the License box ---------- */

/** The License section of the Settings page, for administrators. */
function chkm_render_license_box() {
	$client = chkm_license_client();
	if ( ! $client || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$links = array(
		'a' => array(
			'href'   => array(),
			'target' => array(),
			'rel'    => array(),
		),
	);
	?>
	<h2 id="chkm-license"><?php esc_html_e( 'License and updates', 'checkmate-checkin' ); ?></h2>
	<p class="description" style="max-width: 760px;"><?php esc_html_e( 'CheckMate and its updates are free, with or without a license. A free license is optional but recommended: it links this site to your email on cielocloud.org, so you hear about security and end-of-support notices, and it tells Cielo Cloud that one more site uses CheckMate. One license works on one site at a time: moving to a new domain, deactivate here first, then activate on the new site.', 'checkmate-checkin' ); ?></p>
	<div style="margin: 12px 0 20px;">
		<?php $client->render_box(); ?>
		<div style="max-width: 760px;">
			<p class="description"><?php esc_html_e( 'Updates are offered for as long as Cielo Cloud offers them. Cielo Cloud may stop support or updates for CheckMate at its sole discretion, after giving license holders at least one year\'s notice. CheckMate keeps working on your site either way.', 'checkmate-checkin' ); ?></p>
			<p>
				<?php
				/* translators: %s: link to the GitHub issues page */
				echo wp_kses( sprintf( __( 'Found a problem or have an idea? <a href="%s" target="_blank" rel="noopener">Report it on GitHub</a>. Anyone can, with or without a license.', 'checkmate-checkin' ), esc_url( CHKM_ISSUES_URL ) ), $links );
				?>
			</p>
		</div>
	</div>
	<?php
}

/* ---------- Plugins screen ---------- */

add_filter( 'plugin_action_links_' . plugin_basename( CHKM_FILE ), 'chkm_license_action_link' );

/**
 * "Get a free license" on the Plugins row while the site has none. The SDK
 * adds the row's Check for updates link itself.
 *
 * @param array $links The row's links.
 * @return array
 */
function chkm_license_action_link( $links ) {
	if ( chkm_license_client() && current_user_can( 'manage_options' ) && ! chkm_license_is_active() ) {
		$links[] = '<a href="' . esc_url( chkm_settings_url( 'addons' ) . '#chkm-license' ) . '">' . esc_html__( 'Get a free license', 'checkmate-checkin' ) . '</a>';
	}
	return $links;
}
