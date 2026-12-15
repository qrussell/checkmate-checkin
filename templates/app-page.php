<?php
/**
 * The CheckMate app page (see public/app.php): full screen, without the theme.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$chkm_state = chkm_app_state();
$chkm_ws_id = $chkm_state['station'] ? (int) $chkm_state['station']->workspace_id : 0;
if ( ! $chkm_ws_id && 'workspace' === $chkm_state['screen'] && isset( $_GET['ws'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: a workspace's own page wears its branding.
	$chkm_ws_id = absint( $_GET['ws'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- as above.
}
$chkm_brand    = chkm_branding( $chkm_ws_id ? chkm_branding_org_id( null, $chkm_ws_id ) : 0 );
$chkm_org_name = $chkm_brand['name'];
$chkm_css      = array( 'checkin.css', 'register.css', 'checkin-parts.css', 'account.css', 'app.css', 'ui.css' );
if ( in_array( $chkm_state['screen'], array( 'home', 'setup' ), true ) ) {
	$chkm_css[] = 'setup.css';
}
if ( in_array( $chkm_state['screen'], array( 'workspaces', 'activities' ), true ) ) {
	// The workspace screens are wp-admin's (see public/app-manage.php), restyled for the app.
	$chkm_css[] = 'admin.css';
	$chkm_css[] = 'app-manage.css';
}
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<?php chkm_theme_head(); ?>
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="robots" content="noindex, nofollow">
	<meta name="referrer" content="no-referrer">
	<meta name="theme-color" content="<?php echo esc_attr( $chkm_brand['header'] ); ?>">
	<meta name="apple-mobile-web-app-capable" content="yes">
	<meta name="mobile-web-app-capable" content="yes">
	<meta name="apple-mobile-web-app-title" content="<?php echo esc_attr( $chkm_org_name ); ?>">
	<title><?php echo esc_html( $chkm_org_name ); ?></title>
	<link rel="manifest" href="<?php echo esc_url( chkm_app_manifest_url() ); ?>">
	<link rel="apple-touch-icon" href="<?php echo esc_url( chkm_app_icons()['apple'] ); ?>">
	<?php wp_print_styles( 'dashicons' ); ?>
	<?php foreach ( $chkm_css as $chkm_file ) : ?>
		<?php chkm_page_style( chkm_app_file_url( $chkm_file ) ); ?>
	<?php endforeach; ?>
	<?php chkm_brand_head( $chkm_brand ); ?>
</head>
<body class="chkm-checkin chkm-app chkm-app-<?php echo esc_attr( $chkm_state['screen'] ); ?><?php echo '' !== $chkm_state['mode'] ? ' chkm-mode-' . esc_attr( $chkm_state['mode'] ) : ''; ?><?php echo $chkm_state['station'] ? ' chkm-app-station-mode' : ''; ?>">
	<header class="chkm-app-bar">
		<a class="chkm-app-title<?php echo '' !== $chkm_brand['logo'] ? ' chkm-app-title-logo' : ''; ?>" href="<?php echo esc_url( chkm_app_url() ); ?>"><?php chkm_brand_logo( $chkm_brand, '#ffffff' === $chkm_brand['header_ink'] ? 'chkm-logo-plate' : '' ); ?><?php echo $chkm_brand['show_name'] ? '<span>' . esc_html( $chkm_org_name ) . '</span>' : ''; ?></a>
		<span class="chkm-app-bar-end">
		<?php
		if ( $chkm_state['station'] || ! is_user_logged_in() ) {
			// Signed in, Appearance and Account are in Menu.
			chkm_theme_switch( true );
		}
		?>
		<?php if ( $chkm_state['station'] ) : ?>
			<?php if ( ! empty( $chkm_state['station']->handover ) ) : ?>
				<a class="chkm-app-exit chkm-app-back-staff" href="<?php echo esc_url( chkm_app_url( array( 's' => 'exit' ) ) ); ?>"><span class="dashicons dashicons-lock" aria-hidden="true"></span> <?php esc_html_e( 'Back to staff', 'checkmate-checkin' ); ?></a>
			<?php else : ?>
				<a class="chkm-app-exit" href="<?php echo esc_url( chkm_app_url( array( 's' => 'exit' ) ) ); ?>"><?php esc_html_e( 'Station', 'checkmate-checkin' ); ?>: <?php echo esc_html( $chkm_state['station']->label ); ?></a>
			<?php endif; ?>
		<?php elseif ( is_user_logged_in() && count( $chkm_state['menu'] ) < 2 ) : ?>
			<a class="chkm-app-account" href="<?php echo esc_url( chkm_account_url() ); ?>"><?php esc_html_e( 'Account', 'checkmate-checkin' ); ?></a>
		<?php endif; ?>
		</span>
	</header>
	<?php if ( '' !== $chkm_state['mode'] ) : ?>
		<?php chkm_render_mode_switch( $chkm_state['mode'], $chkm_state['runs'] ); ?>
	<?php endif; ?>
	<?php chkm_render_practice_banner( chkm_practice_page_workspace() ); ?>
	<main class="chkm-card chkm-app-main">
		<?php
		if ( ! $chkm_state['station'] && 'offline' !== $chkm_state['screen'] ) {
			chkm_render_alert_banners();
		}
		?>
		<?php chkm_render_app_screen( $chkm_state ); ?>
	</main>
	<?php if ( count( $chkm_state['menu'] ) > 1 ) : ?>
		<nav class="chkm-app-nav" aria-label="<?php esc_attr_e( 'App', 'checkmate-checkin' ); ?>">
			<?php foreach ( $chkm_state['menu'] as $chkm_key => $chkm_label ) : ?>
				<a href="<?php echo esc_url( chkm_app_tab_url( $chkm_key ) ); ?>"<?php echo chkm_app_tab_current( $chkm_key, $chkm_state['screen'] ) ? ' aria-current="page"' : ''; ?>><span class="dashicons <?php echo esc_attr( chkm_app_screen_icon( $chkm_key ) ); ?>" aria-hidden="true"></span><span class="chkm-app-nav-label"><?php echo esc_html( $chkm_label ); ?></span></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
	<?php
	$chkm_app_config = array(
		'sw'    => chkm_app_asset_url( 'sw' ),
		'scope' => chkm_app_scope(),
		'close' => __( 'Close', 'checkmate-checkin' ),
		'jsqr'  => CHKM_URL . 'assets/vendor/jsQR.js?ver=1.4.0',
	);
	?>
	<script>window.chkmApp = <?php echo wp_json_encode( $chkm_app_config, JSON_UNESCAPED_SLASHES ); ?>;</script>
	<?php if ( 'offline' !== $chkm_state['screen'] ) : ?>
		<script>window.chkmOffline = <?php echo wp_json_encode( chkm_offline_client_config(), JSON_UNESCAPED_SLASHES ); ?>;</script>
	<?php else : ?>
		<?php
		$chkm_offline_page = array(
			'offlinePage' => true,
			'i18n'        => chkm_offline_strings(),
		);
		?>
		<script>window.chkmOffline = <?php echo wp_json_encode( $chkm_offline_page, JSON_UNESCAPED_SLASHES ); ?>;</script>
	<?php endif; ?>
	<?php chkm_page_script( chkm_app_file_url( 'register.js' ) ); ?>
	<?php chkm_page_script( chkm_app_file_url( 'app.js' ) ); ?>
	<?php chkm_page_script( chkm_app_file_url( 'offline.js' ) ); ?>
	<?php if ( is_user_logged_in() && ! $chkm_state['station'] && in_array( $chkm_state['screen'], array( 'home', 'notifications' ), true ) && chkm_push_ready() ) : ?>
		<script>window.chkmPush = <?php echo wp_json_encode( chkm_push_client_config(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); ?>;</script>
		<?php chkm_page_script( chkm_app_file_url( 'push.js' ) ); ?>
	<?php endif; ?>
	<?php
	if ( ! $chkm_state['station'] && 'offline' !== $chkm_state['screen'] ) {
		$chkm_install_mode = 'app';
		include CHKM_DIR . 'templates/install-banner.php';
	}
	?>
	<?php chkm_theme_script(); ?>
	<?php chkm_loading_script(); ?>
</body>
</html>
