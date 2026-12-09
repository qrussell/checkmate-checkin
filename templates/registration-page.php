<?php
/**
 * An event's sign-up page, opened from its registration link.
 *
 * @var object $chkm_event Set by chkm_maybe_render_checkin_page().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$chkm_when  = chkm_event_when( $chkm_event );
$chkm_brand = chkm_branding( chkm_branding_org_id( $chkm_event ) );
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<?php chkm_theme_head(); ?>
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<meta name="referrer" content="no-referrer">
	<title><?php echo esc_html( $chkm_event->title ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( CHKM_URL . 'assets/checkin.css?ver=' . CHKM_VERSION ); ?>">
	<link rel="stylesheet" href="<?php echo esc_url( CHKM_URL . 'assets/register.css?ver=' . CHKM_VERSION ); ?>">
	<link rel="stylesheet" href="<?php echo esc_url( chkm_ui_css_url() ); ?>">
	<?php chkm_brand_head( $chkm_brand ); ?>
</head>
<body class="chkm-checkin chkm-register-page">
	<main class="chkm-card">
		<?php
		if ( ! chkm_acting_station() ) {
			$chkm_install_mode = 'link';
			include CHKM_DIR . 'templates/install-banner.php';
		}
		?>
		<?php chkm_brand_masthead( $chkm_brand ); ?>
		<h1><?php echo esc_html( $chkm_event->title ); ?></h1>
		<?php if ( '' !== $chkm_when || '' !== $chkm_event->location ) : ?>
			<p class="chkm-meta"><?php echo esc_html( implode( ' · ', array_filter( array( $chkm_when, $chkm_event->location ) ) ) ); ?></p>
		<?php endif; ?>
		<?php chkm_render_registration( $chkm_event, chkm_registration_url( $chkm_event ) ); ?>
	</main>
	<script src="<?php echo esc_url( CHKM_URL . 'assets/register.js?ver=' . CHKM_VERSION ); ?>"></script>
	<?php chkm_theme_script(); ?>
</body>
</html>
