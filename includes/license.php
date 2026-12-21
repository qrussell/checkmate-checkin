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

/* ---------- Plugins screen: Check for updates ---------- */

add_filter( 'plugin_row_meta', 'chkm_check_for_updates_link', 10, 2 );

/**
 * "Check for updates" on CheckMate's Plugins row. WordPress asks the license
 * server only every 12 hours; this asks right away.
 *
 * @param array  $links The row's meta links.
 * @param string $file  The plugin file of the row.
 * @return array
 */
function chkm_check_for_updates_link( $links, $file ) {
	if ( plugin_basename( CHKM_FILE ) !== $file || ! current_user_can( 'update_plugins' ) ) {
		return $links;
	}
	$url     = wp_nonce_url( self_admin_url( 'plugins.php?chkm_check_for_updates=1' ), 'chkm_check_for_updates' );
	$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Check for updates', 'checkmate-checkin' ) . '</a>';
	return $links;
}

add_action( 'admin_init', 'chkm_handle_check_for_updates' );

/**
 * Runs the check: asks the license server (and GitHub, where it points) again,
 * refreshes WordPress's update list and comes back to Plugins with a notice.
 */
function chkm_handle_check_for_updates() {
	if ( empty( $_GET['chkm_check_for_updates'] ) ) {
		return;
	}
	if ( ! current_user_can( 'update_plugins' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to update plugins.', 'checkmate-checkin' ), 403 );
	}
	check_admin_referer( 'chkm_check_for_updates' );

	$result = chkm_run_update_check( chkm_license_client(), CHKM_FILE );
	wp_safe_redirect( add_query_arg( 'chkm_update_check', $result, self_admin_url( 'plugins.php' ) ) );
	exit;
}

/**
 * Asks a license client for a fresh answer and refreshes WordPress's update
 * list for one plugin. Add-ons use it for their own Check for updates link.
 *
 * @param CHKM_License_Client|object $client The plugin's license client.
 * @param string                     $file   The plugin's main file.
 * @return string update (can install), notactive (newer version, no download), none (up to date) or error.
 */
function chkm_run_update_check( $client, $file ) {
	$basename = plugin_basename( $file );
	$release  = $client->latest( true );
	delete_site_transient( 'update_plugins' );
	wp_update_plugins();
	$updates = get_site_transient( 'update_plugins' );
	if ( ! is_object( $updates ) || empty( $updates->checked[ $basename ] ) ) {
		// WordPress saves nothing when api.wordpress.org can't be reached. Save
		// this plugin's entry anyway; the license client adds the update to it.
		$header                = get_file_data( $file, array( 'Version' => 'Version' ) );
		$updates               = is_object( $updates ) ? $updates : new stdClass();
		$updates->last_checked = time();
		$updates->checked      = array_merge( isset( $updates->checked ) ? (array) $updates->checked : array(), array( $basename => $header['Version'] ) );
		set_site_transient( 'update_plugins', $updates );
		$updates = get_site_transient( 'update_plugins' );
	}
	if ( is_object( $updates ) && isset( $updates->response[ $basename ] ) ) {
		return empty( $updates->response[ $basename ]->package ) ? 'notactive' : 'update';
	}
	return null === $release ? 'error' : 'none';
}

add_action( 'admin_notices', 'chkm_check_for_updates_notice' );
add_action( 'network_admin_notices', 'chkm_check_for_updates_notice' );

/** The notice after Check for updates. */
function chkm_check_for_updates_notice() {
	if ( empty( $_GET['chkm_update_check'] ) || ! current_user_can( 'update_plugins' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which notice to show.
		return;
	}
	$result = sanitize_key( wp_unslash( $_GET['chkm_update_check'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	chkm_update_check_notice( $result, chkm_license_client(), CHKM_FILE, 'CheckMate' );
}

/**
 * Prints the notice for one plugin's update check.
 *
 * @param string                     $result What chkm_run_update_check() found.
 * @param CHKM_License_Client|object $client The plugin's license client.
 * @param string                     $file   The plugin's main file.
 * @param string                     $name   The plugin's name.
 */
function chkm_update_check_notice( $result, $client, $file, $name ) {
	$updates = get_site_transient( 'update_plugins' );
	$base    = plugin_basename( $file );
	$version = isset( $updates->response[ $base ]->new_version ) ? (string) $updates->response[ $base ]->new_version : '';
	if ( 'update' === $result ) {
		/* translators: 1: plugin name, 2: new version number */
		$message = sprintf( __( '%1$s %2$s is available. Use "update now" below.', 'checkmate-checkin' ), $name, $version );
		$class   = 'notice-warning';
	} elseif ( 'notactive' === $result ) {
		$status = $client->is_active() ? 'no_updates' : $client->get()['status'];
		/* translators: 1: plugin name, 2: new version number, 3: why it can't be installed */
		$message = sprintf( __( '%1$s %2$s is available. %3$s', 'checkmate-checkin' ), $name, $version, $client->status_text( $status ) );
		$class   = 'notice-warning';
	} elseif ( 'error' === $result ) {
		/* translators: %s: plugin name */
		$message = sprintf( __( '%s could not reach the update server. Please try again later.', 'checkmate-checkin' ), $name );
		$class   = 'notice-error';
	} elseif ( 'none' === $result ) {
		$header = get_file_data( $file, array( 'Version' => 'Version' ) );
		/* translators: 1: plugin name, 2: installed version number */
		$message = sprintf( __( '%1$s is up to date (version %2$s).', 'checkmate-checkin' ), $name, $header['Version'] );
		$class   = 'notice-success';
	} else {
		return;
	}
	echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
}
