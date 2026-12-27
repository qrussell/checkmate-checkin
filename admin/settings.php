<?php
/**
 * CheckMate → Settings: the organization, the site-wide secret URL and its QR
 * code (show, copy, download, print, regenerate), and uninstall behaviour.
 * Only users with chkm_manage_settings (administrators) can open it.
 *
 * Also holds the QR panel and the admin menu, which the other screens share.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Settings option name. */
define( 'CHKM_SETTINGS_OPTION', 'chkm_settings' );

/**
 * Saved settings merged over the defaults.
 *
 * @return array{delete_on_uninstall: bool, delete_users_on_uninstall: bool, self_serve: bool, self_serve_limit: int, offline: bool, offline_days: int, offline_alerts: bool, photos: bool, screening_days: int, proxy: string, proxy_ips: string, keep_attendance: int, keep_slips: int, keep_messages: int, keep_log: int, code_refresh: string, code_refresh_email: bool, grade_rollover: string}
 */
function chkm_get_settings() {
	$saved = get_option( CHKM_SETTINGS_OPTION, array() );
	return array_merge(
		array(
			'delete_on_uninstall'       => false,
			'delete_users_on_uninstall' => false,
			'self_serve'                => false,
			'organizations'             => false,
			'self_serve_limit'          => 2,
			'emergency_approval'        => false,
			'offline'                   => false,
			'offline_days'              => 7,
			'offline_alerts'            => false,
			'photos'                    => false,
			'screening_days'            => 14,
			'proxy'                     => 'none',
			'proxy_ips'                 => '',
			'keep_attendance'           => 0,
			'keep_slips'                => 0,
			'keep_messages'             => 0,
			'keep_log'                  => 0,
			'code_refresh'              => 'never',
			'code_refresh_email'        => true,
			'grade_rollover'            => '08-01',
		),
		is_array( $saved ) ? $saved : array()
	);
}

/** Name of the default organization, for page headings and printed signs. */
function chkm_organization_name() {
	$org = chkm_get_organization( chkm_default_organization_id() );
	return $org ? (string) $org->name : get_bloginfo( 'name' );
}

add_action( 'admin_menu', 'chkm_admin_menu' );
/**
 * Top-level "CheckMate" menu. Workspaces and Activities show for anyone who
 * manages something in a workspace (chkm_admin_area, see chkm_dynamic_caps());
 * each screen then lists only the workspaces they hold permissions in. People
 * is for Administrators and CheckMate Managers, Settings for Administrators.
 */
function chkm_admin_menu() {
	$hooks = array();
	add_menu_page(
		__( 'CheckMate', 'checkmate-checkin' ),
		__( 'CheckMate', 'checkmate-checkin' ),
		'chkm_admin_area',
		'chkm-workspaces',
		'chkm_render_workspaces_page',
		'dashicons-yes-alt',
		30
	);
	$hooks['workspaces'] = add_submenu_page(
		'chkm-workspaces',
		__( 'Workspaces', 'checkmate-checkin' ),
		__( 'Workspaces', 'checkmate-checkin' ),
		'chkm_admin_area',
		'chkm-workspaces',
		'chkm_render_workspaces_page'
	);
	$hooks['events']     = add_submenu_page(
		'chkm-workspaces',
		__( 'Activities', 'checkmate-checkin' ),
		__( 'Activities', 'checkmate-checkin' ),
		'chkm_admin_area',
		'chkm-events',
		'chkm_render_events_page'
	);
	$hooks['reports']    = add_submenu_page(
		'chkm-workspaces',
		__( 'Reports', 'checkmate-checkin' ),
		__( 'Reports', 'checkmate-checkin' ),
		'chkm_admin_area',
		'chkm-reports',
		'chkm_render_reports_page'
	);
	if ( chkm_organizations_enabled() ) {
		$hooks['orgs'] = add_submenu_page(
			'chkm-workspaces',
			__( 'Organizations', 'checkmate-checkin' ),
			__( 'Organizations', 'checkmate-checkin' ),
			'chkm_org_area',
			'chkm-organizations',
			'chkm_render_organizations_page'
		);
	}
	$hooks['people']             = add_submenu_page(
		'chkm-workspaces',
		__( 'People', 'checkmate-checkin' ),
		__( 'People', 'checkmate-checkin' ),
		CHKM_CAP_MANAGE_PEOPLE,
		'chkm-households',
		'chkm_render_households_page'
	);
	$hooks['settings']           = add_submenu_page(
		'chkm-workspaces',
		__( 'CheckMate Settings', 'checkmate-checkin' ),
		__( 'Settings', 'checkmate-checkin' ),
		CHKM_CAP_MANAGE_SETTINGS,
		'chkm-settings',
		'chkm_render_settings_page'
	);
	$GLOBALS['chkm_admin_hooks'] = array_filter( $hooks );
}

/**
 * The page hook of one of CheckMate's admin screens, for admin_enqueue_scripts.
 *
 * @param string $screen workspaces, events, people or settings.
 * @return string Empty if the screen is not registered for this user.
 */
function chkm_admin_hook( $screen ) {
	return (string) ( $GLOBALS['chkm_admin_hooks'][ $screen ] ?? '' );
}

add_action( 'admin_init', 'chkm_register_settings' );
/** Register the settings option with its sanitizer. */
function chkm_register_settings() {
	register_setting(
		'chkm_settings_group',
		CHKM_SETTINGS_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'chkm_sanitize_settings',
			'default'           => array(),
		)
	);
	register_setting(
		'chkm_settings_group',
		CHKM_SIGNIN_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'chkm_sanitize_signin_settings',
			'default'           => array(),
		)
	);
	register_setting(
		'chkm_settings_group',
		CHKM_ACCESS_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'chkm_sanitize_access_settings',
			'default'           => array(),
		)
	);
	register_setting(
		'chkm_settings_group',
		CHKM_BRANDING_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'chkm_clean_branding',
			'default'           => array(),
		)
	);
	register_setting(
		'chkm_settings_group',
		CHKM_WS_BRANDING_POLICY_OPTION,
		array(
			'type'              => 'string',
			'sanitize_callback' => 'chkm_clean_ws_branding_policy',
			'default'           => 'ask',
		)
	);
	register_setting(
		'chkm_settings_group',
		CHKM_TEXT_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'chkm_sanitize_text_settings',
			'default'           => array(),
		)
	);
}

/**
 * Clean submitted sign-in settings.
 *
 * @param mixed $input Raw form values.
 * @return array
 */
function chkm_sanitize_signin_settings( $input ) {
	return chkm_clean_signin_settings( $input, chkm_get_signin_settings() );
}

/**
 * Clean submitted access settings ("QR codes only", Turnstile).
 *
 * @param mixed $input Raw form values.
 * @return array
 */
function chkm_sanitize_access_settings( $input ) {
	return chkm_clean_access_settings( $input, chkm_get_access_settings() );
}

/**
 * Clean submitted text message settings. A blank auth token keeps the saved one,
 * so the token never has to be shown again.
 *
 * @param mixed $input Raw form values.
 * @return array
 */
function chkm_sanitize_text_settings( $input ) {
	$input    = is_array( $input ) ? $input : array();
	$saved    = chkm_get_text_settings();
	$token    = trim( (string) ( $input['twilio_token'] ?? '' ) );
	$key      = trim( (string) ( $input['telnyx_key'] ?? '' ) );
	$provider = (string) ( $input['provider'] ?? '' );
	return array(
		'provider'     => array_key_exists( $provider, chkm_text_providers() ) ? $provider : '',
		'twilio_sid'   => preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $input['twilio_sid'] ?? '' ) ),
		'twilio_token' => '' !== $token ? preg_replace( '/[^A-Za-z0-9]/', '', $token ) : $saved['twilio_token'],
		'twilio_from'  => chkm_normalize_phone( $input['twilio_from'] ?? '' ),
		'telnyx_key'   => '' !== $key ? preg_replace( '/[^A-Za-z0-9_\-]/', '', $key ) : $saved['telnyx_key'],
		'telnyx_from'  => chkm_normalize_phone( $input['telnyx_from'] ?? '' ),
		'countries'    => chkm_sanitize_calling_codes( $input['countries'] ?? '' ),
		'guest_daily'  => '' === trim( (string) ( $input['guest_daily'] ?? '' ) ) ? '' : (string) absint( $input['guest_daily'] ),
	);
}

/**
 * Clean submitted settings. The organization fields are saved to the default
 * organization's row, not to the option.
 *
 * @param mixed $input Raw form values.
 * @return array
 */
function chkm_sanitize_settings( $input ) {
	$input = is_array( $input ) ? $input : array();
	if ( isset( $input['organization_name'] ) || isset( $input['organization_type'] ) ) {
		chkm_update_organization(
			chkm_default_organization_id(),
			array(
				'name'     => (string) ( $input['organization_name'] ?? '' ),
				'org_type' => (string) ( $input['organization_type'] ?? '' ),
			)
		);
	}
	$orgs_on = ! empty( $input['organizations'] );
	if ( $orgs_on && ! chkm_organizations_enabled() ) {
		chkm_assign_workspaces_to_main_org();
	}
	return array(
		'organizations'             => $orgs_on,
		'delete_on_uninstall'       => ! empty( $input['delete_on_uninstall'] ),
		'delete_users_on_uninstall' => ! empty( $input['delete_on_uninstall'] ) && ! empty( $input['delete_users_on_uninstall'] ),
		'self_serve'                => ! empty( $input['self_serve'] ),
		'self_serve_limit'          => max( 1, min( 20, absint( $input['self_serve_limit'] ?? 2 ) ) ),
		'emergency_approval'        => ! empty( $input['emergency_approval'] ),
		'offline'                   => ! empty( $input['offline'] ),
		'offline_days'              => max( 1, min( 30, absint( $input['offline_days'] ?? 7 ) ) ),
		'offline_alerts'            => ! empty( $input['offline_alerts'] ),
		'photos'                    => ! empty( $input['photos'] ),
		'screening_days'            => max( 1, min( 90, absint( $input['screening_days'] ?? 14 ) ) ),
		'proxy'                     => in_array( $input['proxy'] ?? 'none', array( 'none', 'cloudflare', 'custom' ), true ) ? $input['proxy'] : 'none',
		'proxy_ips'                 => implode( "\n", chkm_parse_proxy_list( (string) ( $input['proxy_ips'] ?? '' ) ) ),
		'keep_attendance'           => chkm_clean_retention( $input['keep_attendance'] ?? 0 ),
		'keep_slips'                => chkm_clean_retention( $input['keep_slips'] ?? 0 ),
		'keep_messages'             => chkm_clean_retention( $input['keep_messages'] ?? 0 ),
		'keep_log'                  => chkm_clean_retention( $input['keep_log'] ?? 0 ),
		'code_refresh'              => isset( chkm_code_refresh_modes()[ $input['code_refresh'] ?? '' ] ) ? $input['code_refresh'] : 'never',
		'code_refresh_email'        => ! empty( $input['code_refresh_email'] ),
		'grade_rollover'            => chkm_clean_rollover( $input['grade_rollover'] ?? '08-01' ),
	);
}

// The option_page_capability filter lets chkm_manage_settings save the form,
// which otherwise needs manage_options.
add_filter(
	'option_page_capability_chkm_settings_group',
	function () {
		return CHKM_CAP_MANAGE_SETTINGS;
	}
);

/**
 * Load the QR panel's script and style for one URL.
 *
 * @param string $url      URL the QR code holds.
 * @param string $title    Heading on the printed sign.
 * @param string $filename Download file name, without extension.
 */
function chkm_enqueue_qr_assets( $url, $title, $filename ) {
	wp_enqueue_style( 'chkm-admin', CHKM_URL . 'assets/admin.css', array(), CHKM_VERSION );
	wp_enqueue_script( 'chkm-qrcode', CHKM_URL . 'assets/vendor/qrcode.js', array(), '1.4.4', true );
	wp_enqueue_script( 'chkm-admin', CHKM_URL . 'assets/admin.js', array( 'chkm-qrcode' ), CHKM_VERSION, true );
	wp_localize_script( 'chkm-admin', 'CHKM_ADMIN', chkm_qr_script_data( $url, $title, $filename ) );
}

/**
 * What the QR panel's script needs (window.CHKM_ADMIN).
 *
 * @param string $url      URL the QR code holds.
 * @param string $title    Heading on the printed sign.
 * @param string $filename Download file name, without extension.
 * @return array
 */
function chkm_qr_script_data( $url, $title, $filename ) {
	return array(
		'url'      => $url,
		'title'    => $title,
		'filename' => $filename,
		'i18n'     => array(
			'copied'  => __( 'Copied', 'checkmate-checkin' ),
			'confirm' => __( 'Make a new secret URL? The current URL and every printed QR code will stop working right away.', 'checkmate-checkin' ),
			'scan'    => __( 'Scan to check in', 'checkmate-checkin' ),
		),
	);
}

add_action( 'admin_enqueue_scripts', 'chkm_settings_assets' );
/**
 * Scripts and styles for the settings screen.
 *
 * @param string $hook Current admin page hook.
 */
function chkm_settings_assets( $hook ) {
	if ( chkm_admin_hook( 'settings' ) !== $hook ) {
		return;
	}
	chkm_enqueue_qr_assets( chkm_checkin_url(), chkm_organization_name(), 'checkmate-qr' );
	chkm_enqueue_access_qr();
	chkm_enqueue_branding_admin();
	wp_enqueue_script( 'chkm-settings-tabs', CHKM_URL . 'assets/settings-tabs.js', array(), CHKM_VERSION, true );
}

/**
 * The QR code panel: code, URL, copy, open, download, print, and a form that
 * makes a new secret URL.
 *
 * @param string $url    URL the QR code holds.
 * @param string $action admin-post action that regenerates the key.
 * @param array  $fields Extra hidden fields for that form (name => value).
 * @param string $nonce  Nonce action for that form.
 * @param bool   $regen  Show the form that makes a new secret URL.
 * @param string $poster Link to a printable poster page; '' prints a plain sign.
 */
function chkm_render_qr_panel( $url, $action, array $fields, $nonce, $regen = true, $poster = '' ) {
	?>
	<div class="chkm-qr-panel">
		<div id="chkm-qr" class="chkm-qr" aria-label="<?php esc_attr_e( 'QR code for the check-in page', 'checkmate-checkin' ); ?>"></div>
		<div class="chkm-qr-side">
			<label for="chkm-url"><strong><?php esc_html_e( 'Secret check-in URL', 'checkmate-checkin' ); ?></strong></label>
			<div class="chkm-url-row">
				<input type="text" id="chkm-url" class="large-text code" readonly value="<?php echo esc_attr( $url ); ?>">
				<button type="button" class="button" id="chkm-copy"><?php esc_html_e( 'Copy', 'checkmate-checkin' ); ?></button>
			</div>
			<p class="chkm-buttons">
				<a class="button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open', 'checkmate-checkin' ); ?></a>
				<button type="button" class="button button-primary" id="chkm-download-png"><?php esc_html_e( 'Download PNG', 'checkmate-checkin' ); ?></button>
				<button type="button" class="button" id="chkm-download-svg"><?php esc_html_e( 'Download SVG', 'checkmate-checkin' ); ?></button>
				<?php if ( '' !== $poster ) : ?>
					<a class="button" href="<?php echo esc_url( $poster ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Print poster', 'checkmate-checkin' ); ?></a>
				<?php else : ?>
					<button type="button" class="button" id="chkm-print"><?php esc_html_e( 'Print sign', 'checkmate-checkin' ); ?></button>
				<?php endif; ?>
			</p>
			<?php if ( $regen ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="chkm-regenerate-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
				<?php foreach ( $fields as $name => $value ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
				<?php endforeach; ?>
				<?php wp_nonce_field( $nonce ); ?>
				<?php chkm_in_app_field(); ?>
				<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Make a new secret URL', 'checkmate-checkin' ); ?></button>
				<span class="description"><?php esc_html_e( 'Use this if the link was shared too widely. Old QR codes stop working.', 'checkmate-checkin' ); ?></span>
			</form>
			<?php endif; ?>
			<?php if ( ! get_option( 'permalink_structure' ) ) : ?>
				<p class="description"><?php esc_html_e( 'Tip: with pretty permalinks (Settings → Permalinks → Post name) the URL becomes /checkmate/<key>/.', 'checkmate-checkin' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

add_action( 'admin_post_chkm_regenerate_key', 'chkm_handle_regenerate_key' );
/** Form handler: make a new site-wide secret key, then return to the settings page. */
function chkm_handle_regenerate_key() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_SETTINGS ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	check_admin_referer( 'chkm_regenerate_key' );
	chkm_regenerate_secret_key();
	wp_safe_redirect( add_query_arg( 'chkm_notice', 'regenerated', chkm_settings_url( 'qr' ) ) );
	exit;
}

add_action( 'admin_post_chkm_regenerate_access_key', 'chkm_handle_regenerate_access_key' );
/** Form handler: new sign-in and sign-up links; old QR codes and passes stop working. */
function chkm_handle_regenerate_access_key() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_SETTINGS ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	check_admin_referer( 'chkm_regenerate_access_key' );
	chkm_regenerate_access_key();
	wp_safe_redirect( add_query_arg( 'chkm_notice', 'access_regenerated', chkm_settings_url( 'qr' ) ) . '#chkm-access-links' );
	exit;
}

/** The sign-in and sign-up QR codes, their links and shortcodes, and a new-key button. */
function chkm_render_access_links() {
	$qr_only = chkm_qr_only();
	?>
	<h2 id="chkm-access-links"><?php esc_html_e( 'Sign-in and sign-up QR codes', 'checkmate-checkin' ); ?></h2>
	<p class="description">
		<?php
		echo esc_html(
			$qr_only
				? __( '"QR codes only" is on: the app and the sign-in page open only through these links (or a check-in, sign-up or invite link). Scanning one leaves a pass on the phone for a year, so people do not need to scan again.', 'checkmate-checkin' )
				: __( 'These open the app and the sign-up page. Turn on "QR codes only" on the Accounts tab to hide both from people who just browse to them; these codes then carry a secret key.', 'checkmate-checkin' )
		);
		?>
	</p>
	<div style="display:flex;flex-wrap:wrap;gap:32px;margin:16px 0">
		<?php
		foreach (
			array(
				'signin' => __( 'Sign in (opens the app)', 'checkmate-checkin' ),
				'signup' => __( 'Create an account', 'checkmate-checkin' ),
			) as $which => $label
		) :
			$url = chkm_access_link( $which );
			?>
			<div style="max-width:320px">
				<p><strong><?php echo esc_html( $label ); ?></strong></p>
				<div class="chkm-qr" data-url="<?php echo esc_attr( $url ); ?>" data-size="180" style="background:#fff;display:inline-block;padding:6px;line-height:0"></div>
				<p><input type="text" class="large-text code" readonly value="<?php echo esc_attr( $url ); ?>" onfocus="this.select()"></p>
				<p class="description">
					<?php esc_html_e( 'Shortcode for a website page:', 'checkmate-checkin' ); ?>
					<code>[checkmate_qr link="<?php echo esc_html( $which ); ?>"]</code>
				</p>
			</div>
		<?php endforeach; ?>
	</div>
	<?php if ( $qr_only ) : ?>
		<p class="description"><?php esc_html_e( 'Anyone who can see a page with one of these shortcodes can use it. Put it on a members-only or password-protected page, or print it, if the codes should stay with your own people.', 'checkmate-checkin' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="chkm_regenerate_access_key">
			<?php wp_nonce_field( 'chkm_regenerate_access_key' ); ?>
			<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Make new sign-in and sign-up links', 'checkmate-checkin' ); ?></button>
			<span class="description"><?php esc_html_e( 'Old QR codes stop working, and phones that scanned them need a new one. People who are signed in stay signed in.', 'checkmate-checkin' ); ?></span>
		</form>
	<?php endif; ?>
	<?php
}

/**
 * The tabs of the settings screen.
 *
 * @return array Tab key => label.
 */
function chkm_settings_tabs() {
	return array(
		'general'  => __( 'General', 'checkmate-checkin' ),
		'qr'       => __( 'QR codes', 'checkmate-checkin' ),
		'accounts' => __( 'Accounts', 'checkmate-checkin' ),
		'checkin'  => __( 'Check-in', 'checkmate-checkin' ),
		'messages' => __( 'Messages', 'checkmate-checkin' ),
		'branding' => __( 'Branding', 'checkmate-checkin' ),
		'privacy'  => __( 'Privacy and data', 'checkmate-checkin' ),
		'addons'   => __( 'Add-ons and license', 'checkmate-checkin' ),
	);
}

/** The settings tab asked for in the address, or the first one. */
function chkm_settings_current_tab() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- picks which tab to show.
	$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '';
	return isset( chkm_settings_tabs()[ $tab ] ) ? $tab : 'general';
}

/**
 * Address of a settings tab.
 *
 * @param string $tab Tab key from chkm_settings_tabs().
 * @return string
 */
function chkm_settings_url( $tab ) {
	return add_query_arg(
		array(
			'page' => 'chkm-settings',
			'tab'  => $tab,
		),
		admin_url( 'admin.php' )
	);
}

/** The settings screen. */
function chkm_render_settings_page() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_SETTINGS ) ) {
		return;
	}
	$settings = chkm_get_settings();
	$text     = chkm_get_text_settings();
	$signin   = chkm_get_signin_settings();
	$access   = chkm_get_access_settings();
	$org      = chkm_get_organization( chkm_default_organization_id() );
	$org_name = $org ? $org->name : chkm_organization_name();
	$org_type = $org ? $org->org_type : 'other';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag set by our own redirect.
	$notice = isset( $_GET['chkm_notice'] ) ? sanitize_key( $_GET['chkm_notice'] ) : '';
	$tab    = chkm_settings_current_tab();
	?>
	<div class="wrap chkm-settings">
		<h1><?php esc_html_e( 'CheckMate Settings', 'checkmate-checkin' ); ?></h1>

		<?php settings_errors( 'general' ); ?>
		<?php if ( 'regenerated' === $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php esc_html_e( 'A new secret URL was made. Print or download the new QR code: the old one no longer works.', 'checkmate-checkin' ); ?>
			</p></div>
		<?php endif; ?>
		<?php if ( 'access_regenerated' === $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php esc_html_e( 'New sign-in and sign-up links were made. Print or share the new QR codes: the old ones no longer work.', 'checkmate-checkin' ); ?>
			</p></div>
		<?php endif; ?>

		<?php if ( 'offline_lost' === $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only count set by our own redirect.
				$chkm_lost = isset( $_GET['chkm_lost'] ) ? absint( $_GET['chkm_lost'] ) : 0;
				/* translators: %d: number of families */
				echo esc_html( sprintf( _n( '%d family got a new family code. They are being emailed it now; the old codes no longer work.', '%d families got a new family code. They are being emailed it now; the old codes no longer work.', $chkm_lost, 'checkmate-checkin' ), $chkm_lost ) );
				?>
			</p></div>
		<?php endif; ?>

		<nav class="nav-tab-wrapper chkm-settings-tabs" aria-label="<?php esc_attr_e( 'Settings', 'checkmate-checkin' ); ?>">
			<?php foreach ( chkm_settings_tabs() as $key => $label ) : ?>
				<a class="nav-tab <?php echo $key === $tab ? 'nav-tab-active' : ''; ?>" data-chkm-tab-link="<?php echo esc_attr( $key ); ?>" href="<?php echo esc_url( chkm_settings_url( $key ) ); ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>

		<div class="chkm-tab-panel" data-chkm-tab="qr"<?php echo 'qr' === $tab ? '' : ' hidden'; ?>>
		<h2><?php esc_html_e( 'Front door QR code', 'checkmate-checkin' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'This code opens a page listing every open event, so one printed sign works for all of them. Each event also has its own QR code under CheckMate → Events. The address contains a secret key, so keep it off public web pages.', 'checkmate-checkin' ); ?>
		</p>
		<?php chkm_render_qr_panel( chkm_checkin_url(), 'chkm_regenerate_key', array(), 'chkm_regenerate_key', true, chkm_site_poster_url() ); ?>

		<?php chkm_render_access_links(); ?>
		</div>

		<?php // One form for every tab below, so Save keeps changes made on any of them. ?>
		<form method="post" action="options.php" id="chkm-settings-form">
			<?php settings_fields( 'chkm_settings_group' ); ?>
			<div class="chkm-tab-panel" data-chkm-tab="general"<?php echo 'general' === $tab ? '' : ' hidden'; ?>>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="chkm-organization-name"><?php esc_html_e( 'Main organization name', 'checkmate-checkin' ); ?></label></th>
					<td>
						<input type="text" id="chkm-organization-name" class="regular-text" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[organization_name]" value="<?php echo esc_attr( $org_name ); ?>">
						<p class="description"><?php esc_html_e( 'Shown on the front door page and printed signs. Add more organizations under CheckMate → Organizations.', 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="chkm-organization-type"><?php esc_html_e( 'Kind of organization', 'checkmate-checkin' ); ?></label></th>
					<td>
						<select id="chkm-organization-type" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[organization_type]">
							<?php foreach ( chkm_organization_types() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $org_type, $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Organizations', 'checkmate-checkin' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[organizations]" value="1" <?php checked( $settings['organizations'] ); ?>>
							<?php esc_html_e( 'This site hosts more than one organization (for example a church, its preschool and its youth ministry)', 'checkmate-checkin' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Adds CheckMate → Organizations, where each organization gets its own admins who create and run its workspaces. When you switch it on, every existing workspace goes into the main organization above.', 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Self-serve workspaces', 'checkmate-checkin' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[self_serve]" value="1" <?php checked( $settings['self_serve'] ); ?>>
							<?php esc_html_e( 'Any signed-in user can start a workspace as a draft', 'checkmate-checkin' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Drafts can only be opened by signed-in people, for testing and review, and keep secure pickup, rooms and labels off. They go live when an Administrator, a CheckMate Manager or an admin of their organization approves them.', 'checkmate-checkin' ); ?></p>
						<p>
							<label for="chkm-self-serve-limit"><?php esc_html_e( 'Most self-serve workspaces per person', 'checkmate-checkin' ); ?></label>
							<input type="number" min="1" max="20" id="chkm-self-serve-limit" class="small-text" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[self_serve_limit]" value="<?php echo esc_attr( (string) $settings['self_serve_limit'] ); ?>">
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'App', 'checkmate-checkin' ); ?></th>
					<td>
						<p><a href="<?php echo esc_url( chkm_app_url() ); ?>"><?php echo esc_html( chkm_app_url() ); ?></a></p>
						<p class="description"><?php esc_html_e( 'The CheckMate app for phones and tablets: workspaces, household, check-in stations and coordinators. People add it to their home screen from there. To give it your own address, put the [checkmate_app] shortcode on a page; that page then shows the app full screen.', 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
			</table>
			</div>

			<div class="chkm-tab-panel" data-chkm-tab="accounts"<?php echo 'accounts' === $tab ? '' : ' hidden'; ?>>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Sign-in page', 'checkmate-checkin' ); ?></th>
					<td>
						<p><a href="<?php echo esc_url( chkm_account_url() ); ?>"><?php echo esc_html( chkm_account_url() ); ?></a></p>
						<p class="description"><?php esc_html_e( 'Where people sign in, create an account and link Google. Check-in and sign-up pages send people here. Existing WordPress users sign in with their usual username or email and password. You can also put it on any page with the [checkmate_account] shortcode.', 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'New accounts', 'checkmate-checkin' ); ?></th>
					<td>
						<fieldset>
							<?php foreach ( chkm_signup_modes() as $key => $label ) : ?>
								<label style="display:block;margin-bottom:6px"><input type="radio" name="<?php echo esc_attr( CHKM_SIGNIN_OPTION ); ?>[signup_mode]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $signin['signup_mode'], $key ); ?>> <?php echo esc_html( $label ); ?></label>
							<?php endforeach; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'New accounts get the CheckMate Member role and nothing else. Someone invited to a workspace by email can always create an account from the invite.', 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Two-step sign-in', 'checkmate-checkin' ); ?></th>
					<td>
						<fieldset>
							<?php foreach ( chkm_two_step_modes() as $key => $label ) : ?>
								<label style="display:block;margin-bottom:6px"><input type="radio" name="<?php echo esc_attr( CHKM_SIGNIN_OPTION ); ?>[two_step]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $signin['two_step'], $key ); ?>> <?php echo esc_html( $label ); ?></label>
							<?php endforeach; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'After their password, Google or an emailed code, people with two-step sign-in type a code from an authenticator app on their phone, or a backup code. It covers the WordPress login page too. When it is required, staff set it up at their next sign-in. A site admin can turn it off for someone who lost their phone, on that person\'s WordPress profile.', 'checkmate-checkin' ); ?></p>
						<?php if ( chkm_two_step_switched_off() ) : ?>
							<p class="description"><strong><?php esc_html_e( 'CHKM_TWO_STEP_OFF in wp-config.php has switched two-step sign-in off for everyone.', 'checkmate-checkin' ); ?></strong></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'QR codes only', 'checkmate-checkin' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( CHKM_ACCESS_OPTION ); ?>[qr_only]" value="1" <?php checked( $access['qr_only'] ); ?>> <?php esc_html_e( 'Hide the app and the sign-in page from people who just browse to them', 'checkmate-checkin' ); ?></label>
						<p class="description"><?php esc_html_e( 'Their plain addresses then show your site\'s "page not found". People get in through the sign-in and sign-up QR codes on the QR codes tab, a check-in or sign-up QR code of an activity, an invite, or a link in an email from CheckMate. People who are signed in, and check-in stations, keep working. The [checkmate_app] and [checkmate_account] shortcodes show nothing to other visitors.', 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="chkm-turnstile-key"><?php esc_html_e( 'Spam check on sign-ups', 'checkmate-checkin' ); ?></label></th>
					<td>
						<p>
							<label for="chkm-turnstile-key"><?php esc_html_e( 'Cloudflare Turnstile site key', 'checkmate-checkin' ); ?></label><br>
							<input type="text" id="chkm-turnstile-key" class="regular-text code" autocomplete="off" name="<?php echo esc_attr( CHKM_ACCESS_OPTION ); ?>[turnstile_site_key]" value="<?php echo esc_attr( $access['turnstile_site_key'] ); ?>">
						</p>
						<p>
							<label for="chkm-turnstile-secret"><?php esc_html_e( 'Cloudflare Turnstile secret key', 'checkmate-checkin' ); ?></label><br>
							<input type="password" id="chkm-turnstile-secret" class="regular-text code" autocomplete="new-password" name="<?php echo esc_attr( CHKM_ACCESS_OPTION ); ?>[turnstile_secret]" value="" placeholder="<?php echo '' !== $access['turnstile_secret'] ? esc_attr__( 'Saved. Leave empty to keep it.', 'checkmate-checkin' ) : ''; ?>">
						</p>
						<p class="description"><?php esc_html_e( 'Optional. With both keys, new accounts and guest sign-ups for activities show Cloudflare\'s "I am human" check, which is free. Get the keys at dash.cloudflare.com under Turnstile. Sign-ups also always have a hidden bot trap and a limit on tries per visitor, and new accounts confirm their email; choose "Needs approval" above to approve every new account yourself.', 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="chkm-google-id"><?php esc_html_e( 'Continue with Google', 'checkmate-checkin' ); ?></label></th>
					<td>
						<p>
							<label for="chkm-google-id"><?php esc_html_e( 'Google Client ID', 'checkmate-checkin' ); ?></label><br>
							<input type="text" id="chkm-google-id" class="large-text code" autocomplete="off" name="<?php echo esc_attr( CHKM_SIGNIN_OPTION ); ?>[google_client_id]" value="<?php echo esc_attr( $signin['google_client_id'] ); ?>">
						</p>
						<p>
							<label for="chkm-google-secret"><?php esc_html_e( 'Google Client secret', 'checkmate-checkin' ); ?></label><br>
							<input type="password" id="chkm-google-secret" class="regular-text code" autocomplete="new-password" name="<?php echo esc_attr( CHKM_SIGNIN_OPTION ); ?>[google_client_secret]" value="" placeholder="<?php echo '' !== $signin['google_client_secret'] ? esc_attr__( 'Saved. Leave empty to keep it.', 'checkmate-checkin' ) : ''; ?>">
						</p>
						<?php chkm_render_google_redirect_help(); ?>
						<p class="description"><?php esc_html_e( 'A Google account whose email matches an existing user is linked to that user, never made into a second account; the person confirms it once with their password or a link sent to their email. Leave these empty to keep Google sign-in off, or to use the Nextend Social Login plugin instead if it is active.', 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
			</table>
			</div>

			<div class="chkm-tab-panel" data-chkm-tab="checkin"<?php echo 'checkin' === $tab ? '' : ' hidden'; ?>>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Offline check-in', 'checkmate-checkin' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[offline]" value="1" <?php checked( $settings['offline'] ); ?>>
							<?php esc_html_e( 'Stations keep checking people in when the site cannot be reached', 'checkmate-checkin' ); ?>
						</label>
						<p class="chkm-warning"><strong><?php esc_html_e( 'Personal details will be kept on devices.', 'checkmate-checkin' ); ?></strong>
						<?php esc_html_e( "With this on, stations and the phones of people who run check-in keep the day's check-in list: household names, first and last names, who may not pick up and, if you tick it below, children's alerts. Family and pickup codes are kept only as a slow, shortened hash that matches many codes, so the list can't be turned back into codes. It is encrypted on the device and deleted at the end of the day, when the device signs out, and after the number of days below. Members' phones never get it. Private notes, phone numbers and emails are never kept. Use it only on devices your organization controls.", 'checkmate-checkin' ); ?></p>
						<p>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[offline_alerts]" value="1" <?php checked( $settings['offline_alerts'] ); ?>>
								<?php esc_html_e( "Include children's medical and allergy alerts in the list on staff devices", 'checkmate-checkin' ); ?>
							</label>
						</p>
						<p>
							<label for="chkm-offline-days"><?php esc_html_e( 'Delete check-ins not yet sent after this many days', 'checkmate-checkin' ); ?></label>
							<input type="number" min="1" max="30" id="chkm-offline-days" class="small-text" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[offline_days]" value="<?php echo esc_attr( (string) $settings['offline_days'] ); ?>">
						</p>
						<?php if ( $settings['offline'] ) : ?>
							<p><strong><?php esc_html_e( 'A device with the check-in list was lost or stolen?', 'checkmate-checkin' ); ?></strong>
							<?php esc_html_e( 'Sign it out first (for a station, remove it under Stations). Then give every family on the lists downloaded in the last days a new family code, so the old codes stop working; families get an email with their new code.', 'checkmate-checkin' ); ?></p>
							<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=chkm_offline_lost' ), 'chkm_offline_lost' ) ); ?>" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Give every family on recent check-in lists a new family code and email them?', 'checkmate-checkin' ) ) ); ?>);"><?php esc_html_e( 'A device was lost: new family codes', 'checkmate-checkin' ); ?></a></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="chkm-code-refresh"><?php esc_html_e( 'New family codes', 'checkmate-checkin' ); ?></label></th>
					<td>
						<select id="chkm-code-refresh" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[code_refresh]">
							<?php foreach ( chkm_code_refresh_modes() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['code_refresh'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[code_refresh_email]" value="1" <?php checked( $settings['code_refresh_email'] ); ?>>
								<?php esc_html_e( 'Email families their new code', 'checkmate-checkin' ); ?>
							</label>
						</p>
						<p class="description"><?php esc_html_e( 'Give every family a new family code from time to time, so an old code someone saw or kept stops working. A code never changes while someone in the family is checked in, or on a day one of their activities meets, so check-in lists on stations and pickups keep working. The app always shows the current code under My pass. A printed or saved pass stops working when its code changes. Moving CheckMate to a new website always gives every family a new code and emails it to them.', 'checkmate-checkin' ); ?></p>
						<?php if ( chkm_code_emails_waiting() ) : ?>
							<p class="description">
								<?php
								/* translators: %d: number of families */
								echo esc_html( sprintf( _n( '%d family is still waiting for its new code email. They go out in small batches.', '%d families are still waiting for their new code email. They go out in small batches.', chkm_code_emails_waiting(), 'checkmate-checkin' ), chkm_code_emails_waiting() ) );
								?>
							</p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Photos', 'checkmate-checkin' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[photos]" value="1" <?php checked( $settings['photos'] ); ?>>
							<?php esc_html_e( 'Families may add photos of their children and of the people who may pick them up', 'checkmate-checkin' ); ?>
						</label>
						<p class="chkm-warning"><strong><?php esc_html_e( 'Photos of children are personal data.', 'checkmate-checkin' ); ?></strong>
						<?php esc_html_e( "With this on, families add photos in My household. Staff who can check people out see them on Who's here, only while that family has someone checked in today, so they can match a child and the adult collecting them. Nobody else sees them: they are not in the People list for other workspaces, downloads or the offline list, and they are kept outside the media library, under random names, and never sent to search engines. Photos are shrunk and their location and camera details removed. A family can remove a photo at any time, and removing a person removes their photo. Turning this off hides every photo; they are deleted with the people they show, or with all CheckMate data when the plugin is deleted.", 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'New school year', 'checkmate-checkin' ); ?></th>
					<td>
						<?php
						global $wp_locale;
						$chkm_roll = explode( '-', chkm_clean_rollover( $settings['grade_rollover'] ) );
						?>
						<fieldset class="chkm-inline-fields">
							<legend class="screen-reader-text"><?php esc_html_e( 'New school year', 'checkmate-checkin' ); ?></legend>
							<?php esc_html_e( 'Move every child\'s school grade up on', 'checkmate-checkin' ); ?>
							<select name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[grade_rollover][m]" aria-label="<?php esc_attr_e( 'Month', 'checkmate-checkin' ); ?>">
								<?php for ( $chkm_m = 1; $chkm_m <= 12; $chkm_m++ ) : ?>
									<option value="<?php echo (int) $chkm_m; ?>" <?php selected( (int) $chkm_roll[0], $chkm_m ); ?>><?php echo esc_html( $wp_locale ? $wp_locale->get_month( $chkm_m ) : (string) $chkm_m ); ?></option>
								<?php endfor; ?>
							</select>
							<select name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[grade_rollover][d]" aria-label="<?php esc_attr_e( 'Day', 'checkmate-checkin' ); ?>">
								<?php for ( $chkm_d = 1; $chkm_d <= 31; $chkm_d++ ) : ?>
									<option value="<?php echo (int) $chkm_d; ?>" <?php selected( (int) $chkm_roll[1], $chkm_d ); ?>><?php echo (int) $chkm_d; ?></option>
								<?php endfor; ?>
							</select>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Families enter a school grade once. Each year on this day, every grade moves up by one (Kindergarten becomes Grade 1), so suggested classes and class rosters stay right. After Grade 12 the grade is cleared. Families can still change a grade at any time in My household.', 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
			</table>
			</div>

			<div class="chkm-tab-panel" data-chkm-tab="messages"<?php echo 'messages' === $tab ? '' : ' hidden'; ?>>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'App notifications', 'checkmate-checkin' ); ?></th>
					<td>
						<?php if ( chkm_push_ready() ) : ?>
							<p><strong><?php esc_html_e( 'On.', 'checkmate-checkin' ); ?></strong> <?php esc_html_e( 'Pickup codes, check-in confirmations, volunteer reminders and registration messages go first to the phones where people turned notifications on in the app (Notifications, from the app’s Home or the account page). People without them get email, or a text if they chose texts. No push service account is needed: this site has its own key.', 'checkmate-checkin' ); ?></p>
						<?php else : ?>
							<p><strong><?php esc_html_e( 'Not available.', 'checkmate-checkin' ); ?></strong> <?php esc_html_e( 'This server’s PHP lacks the OpenSSL features app notifications need (EC keys and AES-GCM). Messages go by email and text instead. Ask your host to enable the PHP OpenSSL extension.', 'checkmate-checkin' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="chkm-text-provider"><?php esc_html_e( 'Text messages', 'checkmate-checkin' ); ?></label></th>
					<td>
						<select id="chkm-text-provider" data-chkm-provider name="<?php echo esc_attr( CHKM_TEXT_OPTION ); ?>[provider]">
							<option value="" <?php selected( $text['provider'], '' ); ?>><?php esc_html_e( 'Off (app notifications and email only)', 'checkmate-checkin' ); ?></option>
							<?php foreach ( chkm_text_providers() as $chkm_key => $chkm_label ) : ?>
								<option value="<?php echo esc_attr( $chkm_key ); ?>" <?php selected( $text['provider'], $chkm_key ); ?>><?php echo esc_html( $chkm_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Optional. With texts on, people without app notifications can choose texts instead of email, and urgent messages are texted too. Each text costs a little; Telnyx usually costs about half what Twilio does. In the US, either needs carrier registration (10DLC) or a toll-free number.', 'checkmate-checkin' ); ?></p>
						<fieldset data-chkm-provider-fields="twilio">
							<p>
								<label for="chkm-twilio-sid"><?php esc_html_e( 'Twilio Account SID', 'checkmate-checkin' ); ?></label><br>
								<input type="text" id="chkm-twilio-sid" class="regular-text code" autocomplete="off" name="<?php echo esc_attr( CHKM_TEXT_OPTION ); ?>[twilio_sid]" value="<?php echo esc_attr( $text['twilio_sid'] ); ?>">
							</p>
							<p>
								<label for="chkm-twilio-token"><?php esc_html_e( 'Twilio Auth Token', 'checkmate-checkin' ); ?></label><br>
								<input type="password" id="chkm-twilio-token" class="regular-text code" autocomplete="new-password" name="<?php echo esc_attr( CHKM_TEXT_OPTION ); ?>[twilio_token]" value="" placeholder="<?php echo '' !== $text['twilio_token'] ? esc_attr__( 'Saved. Leave empty to keep it.', 'checkmate-checkin' ) : ''; ?>">
							</p>
							<p>
								<label for="chkm-twilio-from"><?php esc_html_e( 'Send from (your Twilio number)', 'checkmate-checkin' ); ?></label><br>
								<input type="tel" id="chkm-twilio-from" class="regular-text" name="<?php echo esc_attr( CHKM_TEXT_OPTION ); ?>[twilio_from]" value="<?php echo esc_attr( $text['twilio_from'] ); ?>" placeholder="+15551234567">
							</p>
						</fieldset>
						<fieldset data-chkm-provider-fields="telnyx">
							<p>
								<label for="chkm-telnyx-key"><?php esc_html_e( 'Telnyx API key', 'checkmate-checkin' ); ?></label><br>
								<input type="password" id="chkm-telnyx-key" class="regular-text code" autocomplete="new-password" name="<?php echo esc_attr( CHKM_TEXT_OPTION ); ?>[telnyx_key]" value="" placeholder="<?php echo '' !== $text['telnyx_key'] ? esc_attr__( 'Saved. Leave empty to keep it.', 'checkmate-checkin' ) : 'KEY…'; ?>">
							</p>
							<p>
								<label for="chkm-telnyx-from"><?php esc_html_e( 'Send from (your Telnyx number)', 'checkmate-checkin' ); ?></label><br>
								<input type="tel" id="chkm-telnyx-from" class="regular-text" name="<?php echo esc_attr( CHKM_TEXT_OPTION ); ?>[telnyx_from]" value="<?php echo esc_attr( $text['telnyx_from'] ); ?>" placeholder="+15551234567">
							</p>
							<p class="description"><?php esc_html_e( 'In the Telnyx portal: create an API key, buy a number, and give the number a messaging profile.', 'checkmate-checkin' ); ?></p>
						</fieldset>
						<fieldset data-chkm-text-safety>
							<p>
								<label for="chkm-text-countries"><?php esc_html_e( 'Text only these country codes', 'checkmate-checkin' ); ?></label><br>
								<input type="text" id="chkm-text-countries" class="regular-text" name="<?php echo esc_attr( CHKM_TEXT_OPTION ); ?>[countries]" value="<?php echo esc_attr( $text['countries'] ); ?>" placeholder="<?php echo esc_attr( implode( ', ', chkm_text_allowed_codes( array( 'countries' => '' ) + $text ) ) ); ?>">
							</p>
							<p class="description"><?php esc_html_e( 'Country calling codes, such as 1 for the US and Canada or 52 for Mexico, separated by commas. Empty means the country of your sending number. Numbers elsewhere get email instead, so nobody can run up your bill by typing numbers abroad.', 'checkmate-checkin' ); ?></p>
							<p>
								<label for="chkm-text-guest-daily"><?php esc_html_e( 'Most texts a day to guests', 'checkmate-checkin' ); ?></label><br>
								<input type="number" min="0" step="1" id="chkm-text-guest-daily" class="small-text" name="<?php echo esc_attr( CHKM_TEXT_OPTION ); ?>[guest_daily]" value="<?php echo esc_attr( $text['guest_daily'] ); ?>" placeholder="<?php echo esc_attr( (string) CHKM_TEXT_GUEST_DAILY_LIMIT ); ?>">
							</p>
							<p class="description">
								<?php
								/* translators: %d: most texts a day to one number */
								echo esc_html( sprintf( __( 'Texts a day, in all, to numbers that belong to no household or account (0 for no limit). Any one number gets at most %d texts a day. Past a limit, messages go by email.', 'checkmate-checkin' ), CHKM_TEXT_NUMBER_DAILY_LIMIT ) );
								?>
							</p>
							<p>
								<label for="chkm-text-reply-url"><?php esc_html_e( 'Address for replies', 'checkmate-checkin' ); ?></label><br>
								<input type="text" id="chkm-text-reply-url" class="large-text code" readonly value="<?php echo esc_attr( chkm_text_reply_url() ); ?>">
							</p>
							<p class="description"><?php esc_html_e( 'Paste this as your number’s incoming message webhook (Twilio: “A message comes in”, HTTP POST; Telnyx: the messaging profile’s webhook URL). Then STOP and START replies are saved here, and HELP is answered. Keep it private.', 'checkmate-checkin' ); ?></p>
						</fieldset>
						<script>
						( function () {
							var select = document.getElementById( 'chkm-text-provider' );
							var sync = function () {
								document.querySelectorAll( '[data-chkm-provider-fields]' ).forEach( function ( set ) {
									set.hidden = set.getAttribute( 'data-chkm-provider-fields' ) !== select.value;
								} );
							};
							select.addEventListener( 'change', sync );
							sync();
						}() );
						</script>
					</td>
				</tr>
			</table>
			</div>

			<div class="chkm-tab-panel" data-chkm-tab="privacy"<?php echo 'privacy' === $tab ? '' : ' hidden'; ?>>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Emergency access', 'checkmate-checkin' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[emergency_approval]" value="1" <?php checked( $settings['emergency_approval'] ); ?>>
							<?php esc_html_e( 'A second admin must approve emergency access to a workspace', 'checkmate-checkin' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Emergency access lets an Administrator, CheckMate Manager or organization admin look inside a workspace they do not belong to for one hour, with a reason that is emailed to its owner and logged. With this on, another of them must approve each request first, so the site needs at least two. Every Administrator and CheckMate Manager gets an email when this setting changes.', 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="chkm-screening-days"><?php esc_html_e( 'Screening answers', 'checkmate-checkin' ); ?></label></th>
					<td>
						<?php esc_html_e( 'Keep the result of screening questions for', 'checkmate-checkin' ); ?>
						<input type="number" min="1" max="90" id="chkm-screening-days" class="small-text" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[screening_days]" value="<?php echo esc_attr( (string) $settings['screening_days'] ); ?>">
						<?php esc_html_e( 'days', 'checkmate-checkin' ); ?>
						<p class="description"><?php esc_html_e( 'Activities can ask yes or no health or screening questions at check-in. Only the result is kept with each check-in (passed, or let in by staff with the question that was flagged), shown to staff who may see medical notes, and wiped after this many days. Individual answers are never stored.', 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Keep old records', 'checkmate-checkin' ); ?></th>
					<td>
						<?php foreach ( chkm_retention_kinds() as $chkm_key => $chkm_label ) : ?>
							<p>
								<label for="chkm-<?php echo esc_attr( $chkm_key ); ?>"><?php echo esc_html( $chkm_label ); ?></label>
								<select id="chkm-<?php echo esc_attr( $chkm_key ); ?>" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[<?php echo esc_attr( $chkm_key ); ?>]">
									<?php foreach ( chkm_retention_choices() as $chkm_months => $chkm_choice ) : ?>
										<option value="<?php echo esc_attr( (string) $chkm_months ); ?>" <?php selected( (int) $settings[ $chkm_key ], $chkm_months ); ?>><?php echo esc_html( $chkm_choice ); ?></option>
									<?php endforeach; ?>
								</select>
							</p>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Everything is kept forever until you choose otherwise. Once a day, older records go: attendance keeps its counts for reports, but names, signatures, phone numbers, pickup codes and notes are removed from it; signed permission slips are deleted, so families sign again next time; urgent messages, the change log and the list of who was messaged are deleted. Households and accounts are never removed by this. Check what your organization, insurer or local law asks you to keep, especially for children\'s attendance, before you shorten these. To remove one person\'s data, use Tools → Erase Personal Data.', 'checkmate-checkin' ); ?></p>
						<?php $chkm_last = get_option( 'chkm_retention_last' ); ?>
						<?php if ( is_array( $chkm_last ) && ! empty( $chkm_last['at'] ) ) : ?>
							<p class="description">
								<?php
								/* translators: 1: date, 2: attendance rows, 3: slips, 4: messages, 5: log entries */
								echo esc_html( sprintf( __( 'Last clean-up %1$s: names removed from %2$d attendance records, %3$d slips, %4$d messages and %5$d log entries deleted.', 'checkmate-checkin' ), get_date_from_gmt( $chkm_last['at'], get_option( 'date_format' ) ), (int) ( $chkm_last['keep_attendance'] ?? 0 ), (int) ( $chkm_last['keep_slips'] ?? 0 ), (int) ( $chkm_last['keep_messages'] ?? 0 ), (int) ( $chkm_last['keep_log'] ?? 0 ) ) );
								?>
							</p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="chkm-proxy"><?php esc_html_e( 'Visitor addresses', 'checkmate-checkin' ); ?></label></th>
					<td>
						<select id="chkm-proxy" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[proxy]">
							<option value="none" <?php selected( $settings['proxy'], 'none' ); ?>><?php esc_html_e( 'Visitors reach this site directly', 'checkmate-checkin' ); ?></option>
							<option value="cloudflare" <?php selected( $settings['proxy'], 'cloudflare' ); ?>><?php esc_html_e( 'The site is behind Cloudflare', 'checkmate-checkin' ); ?></option>
							<option value="custom" <?php selected( $settings['proxy'], 'custom' ); ?>><?php esc_html_e( 'The site is behind another proxy or load balancer', 'checkmate-checkin' ); ?></option>
						</select>
						<p>
							<label for="chkm-proxy-ips"><?php esc_html_e( 'Trusted proxy addresses (one per line; ranges like 10.0.0.0/8 work)', 'checkmate-checkin' ); ?></label><br>
							<textarea id="chkm-proxy-ips" class="regular-text code" rows="3" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[proxy_ips]"><?php echo esc_textarea( $settings['proxy_ips'] ); ?></textarea>
						</p>
						<?php $chkm_seen = chkm_proxy_detected(); ?>
						<?php if ( 'cloudflare' === $chkm_seen ) : ?>
							<p class="chkm-warning"><?php esc_html_e( 'This page came through Cloudflare. Choose "The site is behind Cloudflare", or every visitor looks like one of Cloudflare\'s addresses and a few wrong codes can make many people wait.', 'checkmate-checkin' ); ?></p>
						<?php elseif ( 'proxy' === $chkm_seen ) : ?>
							<p class="chkm-warning"><?php esc_html_e( 'This page came through a proxy. If your host puts one in front of the site, choose "another proxy" and add its address, so each visitor is counted on their own.', 'checkmate-checkin' ); ?></p>
						<?php endif; ?>
						<p class="description">
							<?php
							/* translators: %s: an IP address */
							echo esc_html( sprintf( __( 'Your address as CheckMate sees it: %s.', 'checkmate-checkin' ), chkm_client_ip() ) );
							?>
							<?php esc_html_e( 'CheckMate limits wrong codes, wrong passwords and sign-ups by address to stop guessing. Phones on one Wi-Fi share one address, so check-in stations, signed-in people and phones that have used their family\'s code before are counted on their own and keep working when strangers on the same Wi-Fi make mistakes. Behind Cloudflare or a proxy, every visitor arrives from the proxy\'s address unless you say so here. The forwarded address is believed only from Cloudflare\'s own addresses or the proxies you list, so visitors can\'t fake it.', 'checkmate-checkin' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'When the plugin is deleted', 'checkmate-checkin' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[delete_on_uninstall]" value="1" <?php checked( $settings['delete_on_uninstall'] ); ?>>
							<?php esc_html_e( 'Delete all CheckMate data: organizations, workspaces, activities, registrations, households, members, attendance, messages, photos, the logos CheckMate uploaded, every CheckMate setting and the change log', 'checkmate-checkin' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Off by default, so reinstalling keeps your records. Pages you made that hold CheckMate shortcodes stay.', 'checkmate-checkin' ); ?></p>
						<?php $chkm_only_users = count( chkm_checkmate_only_user_ids() ); ?>
						<p>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( CHKM_SETTINGS_OPTION ); ?>[delete_users_on_uninstall]" value="1" <?php checked( $settings['delete_users_on_uninstall'] ); ?>>
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: number of user accounts. */
										_n( 'Also delete the %d account that only has CheckMate roles', 'Also delete the %d accounts that only have CheckMate roles', $chkm_only_users, 'checkmate-checkin' ),
										$chkm_only_users
									)
								);
								?>
							</label>
						</p>
						<p class="description"><?php esc_html_e( 'Only with the box above. Deletes the WordPress accounts whose only roles are CheckMate Member or CheckMate Manager, for a site with no trace of CheckMate. Anyone with another role, such as Administrator, Editor or Subscriber, is kept, and loses only their CheckMate role. Posts of deleted accounts go to the administrator who deletes the plugin. This can\'t be undone: to keep your setup and families, download them first under CheckMate → Move to a new site.', 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
			</table>
			</div>

			<div class="chkm-tab-panel" data-chkm-tab="branding"<?php echo 'branding' === $tab ? '' : ' hidden'; ?>>
			<h2 id="chkm-branding"><?php esc_html_e( 'Branding', 'checkmate-checkin' ); ?></h2>
			<p class="description"><?php esc_html_e( 'The logo and colors of the app, the check-in and sign-up pages, the account page and stations.', 'checkmate-checkin' ); ?><?php echo chkm_organizations_enabled() ? ' ' . esc_html__( 'Each organization can have its own under CheckMate → Organizations.', 'checkmate-checkin' ) : ''; ?></p>
			<table class="form-table" role="presentation">
				<?php chkm_render_branding_fields( CHKM_BRANDING_OPTION, chkm_get_branding_settings() ); ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Workspace branding', 'checkmate-checkin' ); ?></th>
					<td>
						<fieldset>
							<?php foreach ( chkm_ws_branding_policies() as $key => $label ) : ?>
								<label><input type="radio" name="<?php echo esc_attr( CHKM_WS_BRANDING_POLICY_OPTION ); ?>" value="<?php echo esc_attr( $key ); ?>" <?php checked( chkm_ws_branding_policy(), $key ); ?>> <?php echo esc_html( $label ); ?></label><br>
							<?php endforeach; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Whether a workspace can have its own logo and colors, set by its owner under the workspace\'s Settings. Requests show on the Workspaces screen, and the approvers are emailed.', 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
			</table>
			</div>

			<div class="chkm-settings-save"<?php echo in_array( $tab, array( 'qr', 'addons' ), true ) ? ' hidden' : ''; ?>>
				<?php submit_button(); ?>
			</div>
		</form>

		<div class="chkm-tab-panel" data-chkm-tab="accounts"<?php echo 'accounts' === $tab ? '' : ' hidden'; ?>>
		<h2><?php esc_html_e( 'Site roles', 'checkmate-checkin' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Give people CheckMate access under Users → Edit user. It sits beside their WordPress role and never adds WordPress admin rights. What they can do inside a workspace comes only from their workspace role there: the person who creates a workspace owns it, and nobody else sees its people unless the owner adds them.', 'checkmate-checkin' ); ?></p>
		<table class="widefat striped chkm-roles">
			<thead><tr><th><?php esc_html_e( 'Role', 'checkmate-checkin' ); ?></th><th><?php esc_html_e( 'Can', 'checkmate-checkin' ); ?></th></tr></thead>
			<tbody>
				<tr><td><?php esc_html_e( 'Administrator', 'checkmate-checkin' ); ?></td><td><?php esc_html_e( 'These settings, sign-in, organizations and oversight of every workspace: approve, transfer, archive or delete it. A workspace\'s people and check-ins stay private to its members; looking inside takes emergency access, which tells the owner and is logged.', 'checkmate-checkin' ); ?></td></tr>
				<tr><td><?php esc_html_e( 'Organization admin', 'checkmate-checkin' ); ?></td><td><?php esc_html_e( 'Only when Organizations is on (General tab). Not a WordPress role: given per organization under CheckMate → Organizations. Creates the workspaces of that organization, approves its drafts and oversees them the same way, without seeing inside.', 'checkmate-checkin' ); ?></td></tr>
				<tr><td><?php esc_html_e( 'CheckMate Manager', 'checkmate-checkin' ); ?></td><td><?php esc_html_e( 'Create workspaces and templates, keep the households of their own workspaces (the People directory) and oversee every workspace like an Administrator, without WordPress admin rights.', 'checkmate-checkin' ); ?></td></tr>
				<tr><td><?php esc_html_e( 'CheckMate Member', 'checkmate-checkin' ); ?></td><td><?php esc_html_e( 'Parents and members: keep their own household and authorized adults, and check themselves or their children in and out. Workspace roles add more.', 'checkmate-checkin' ); ?></td></tr>
				<tr><td><?php esc_html_e( 'Guest', 'checkmate-checkin' ); ?></td><td><?php esc_html_e( 'No account. Registers or checks in by typing names and a phone number or email, where the workspace is open to anyone.', 'checkmate-checkin' ); ?></td></tr>
			</tbody>
		</table>
		</div>

		<div class="chkm-tab-panel" data-chkm-tab="addons"<?php echo 'addons' === $tab ? '' : ' hidden'; ?>>
		<?php chkm_render_addons_section(); ?>

		<?php
		/**
		 * Add-ons' own sections of the Settings page (Add-ons tab), each with its own form.
		 */
		do_action( 'chkm_settings_sections' );
		?>

		<?php
		if ( function_exists( 'chkm_render_license_box' ) ) {
			chkm_render_license_box();
		}
		?>
		</div>
	</div>
	<?php
}

/**
 * Settings → Continue with Google: the redirect URI to copy into Google Cloud
 * Console, how to add it, and what Google will refuse about it.
 */
function chkm_render_google_redirect_help() {
	$uri      = chkm_google_redirect_uri();
	$messages = array(
		'http'         => __( 'This site\'s address starts with http://, and Google only accepts https:// redirect URIs. Turn on HTTPS for the site (and set the WordPress Address and Site Address under Settings → General to https://) before setting up Google sign-in.', 'checkmate-checkin' ),
		'ip'           => __( 'This site\'s address is an IP address, and Google only accepts a domain name. Give the site a domain name first.', 'checkmate-checkin' ),
		'private_host' => __( 'This site\'s address does not end in a public domain (such as .org or .com), and Google will refuse it. Google sign-in works once the site is on its public address.', 'checkmate-checkin' ),
	);
	echo '<p class="description">' . esc_html__( 'Authorized redirect URI. Copy it exactly as shown:', 'checkmate-checkin' ) . '</p>';
	echo '<p class="chkm-url-row"><input type="text" id="chkm-google-redirect" class="code" readonly value="' . esc_attr( $uri ) . '" onfocus="this.select()"> ';
	echo '<button type="button" class="button chkm-copy-field" data-target="chkm-google-redirect">' . esc_html__( 'Copy', 'checkmate-checkin' ) . '</button></p>';
	foreach ( chkm_google_redirect_problems( $uri ) as $problem ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html( $messages[ $problem ] ) . '</p></div>';
	}
	echo '<ol class="description chkm-google-steps">';
	echo '<li>' . esc_html__( 'In Google Cloud Console, open APIs & Services → Credentials and create an OAuth client ID of type "Web application" (or open the one you have).', 'checkmate-checkin' ) . ' <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open Google Cloud Console credentials', 'checkmate-checkin' ) . '</a></li>';
	echo '<li>' . esc_html__( 'Under "Authorized redirect URIs", add the address above. It must match exactly: https, www or no www, and the slash at the end. Leave "Authorized JavaScript origins" empty.', 'checkmate-checkin' ) . '</li>';
	echo '<li>' . esc_html__( 'Save, then paste the client ID and secret here. Google can take a few minutes to apply a new redirect URI.', 'checkmate-checkin' ) . '</li>';
	echo '</ol>';
	echo '<p class="description">' . esc_html__( 'If Google shows "Error 400: redirect_uri_mismatch", the address in Google Cloud Console differs from the one above. If the site\'s address changes (a new domain, or moving to https), update it there too.', 'checkmate-checkin' ) . '</p>';
}
