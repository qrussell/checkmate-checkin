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
 * The work is done by CHKM_License_Client (class-chkm-license-client.php), a
 * renamed copy of the Cielo License Server's drop-in client (GitLab
 * lab/cielo-license-server, examples/license-client/). It asks the license
 * server where updates come from (GitHub releases of qrussell/checkmate-checkin,
 * betas included for sites on a beta), accepts only answers signed with the
 * store's key, checks the zip's SHA-256 before installing and asks at most
 * every 12 hours. This file gives it CheckMate's settings and adds the
 * License box text and the Plugins row link.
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

require_once __DIR__ . '/class-chkm-license-client.php';

/** The license server's License API address. Fallback addresses go after it in chkm_license_client(). */
if ( ! defined( 'CHKM_LICENSE_SERVER' ) ) {
	define( 'CHKM_LICENSE_SERVER', 'https://cielocloud.org/wp-json/cielo-licenses/v1/' );
}
/** CheckMate's product slug on the license server. It can't change later. */
define( 'CHKM_LICENSE_PRODUCT', 'checkmate-checkin' );
/** Where people read about the free license. */
if ( ! defined( 'CHKM_LICENSE_GET_URL' ) ) {
	define( 'CHKM_LICENSE_GET_URL', 'https://checkmate.cielocloud.org/#license' );
}
define( 'CHKM_ISSUES_URL', 'https://github.com/qrussell/checkmate-checkin/issues' );

/**
 * The store's public signing keys (key id => base64 Ed25519 public key), from
 * Licenses > Setup on cielocloud.org. Built in, never fetched at run time.
 * When the store replaces its key, keep the old one here for one release.
 *
 * @return array
 */
function chkm_license_public_keys() {
	$keys = array(
		// cielocloud.org > Licenses > Setup. Key id = first 16 hex of sha256(key).
		'ad7c779d16052891' => 'kv+yfLcH4J87JrApT/Ste+F0Pm9VWXchmKSSoe7lWWM=',
	);
	/** Filter for tests only: the test site's pretend server signs with its own key. */
	return (array) apply_filters( 'chkm_license_public_keys', $keys );
}

/**
 * The license client, made once. Making it registers the update hooks.
 *
 * @return CHKM_License_Client
 */
function chkm_license_client() {
	static $client = null;
	if ( null === $client ) {
		$client = new CHKM_License_Client(
			array(
				'servers'     => array( CHKM_LICENSE_SERVER ),
				'public_keys' => chkm_license_public_keys(),
				'product'     => CHKM_LICENSE_PRODUCT,
				'file'        => CHKM_FILE,
				'name'        => 'CheckMate',
				'get_url'     => CHKM_LICENSE_GET_URL,
				'option'      => 'chkm_license',
				// Get license: a free license by email confirm link. CheckMate has no paid plan.
				'free_button' => true,
				'buy_button'  => false,
			)
		);
	}
	return $client;
}
chkm_license_client();

/** Whether this site holds a valid license, from the last signed answer (no request). */
function chkm_license_is_active() {
	return chkm_license_client()->is_active();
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
	return chkm_license_client()->includes( $type );
}

/* ---------- CheckMate → Settings: the License box ---------- */

/** The License section of the Settings page, for administrators. */
function chkm_render_license_box() {
	if ( ! current_user_can( 'manage_options' ) ) {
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
		<?php chkm_license_client()->render_box(); ?>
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
 * "Get a free license" on the Plugins row while the site has none.
 *
 * @param array $links The row's links.
 * @return array
 */
function chkm_license_action_link( $links ) {
	if ( current_user_can( 'manage_options' ) && ! chkm_license_is_active() ) {
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=chkm-settings#chkm-license' ) ) . '">' . esc_html__( 'Get a free license', 'checkmate-checkin' ) . '</a>';
	}
	return $links;
}
