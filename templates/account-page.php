<?php
/**
 * The account page at /checkmate/account/: a page of its own, phone first,
 * without the theme around it (see public/account.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$chkm_brand = chkm_branding();
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<?php chkm_theme_head(); ?>
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( is_user_logged_in() ? __( 'Your account', 'checkmate-checkin' ) : __( 'Sign in', 'checkmate-checkin' ) ); ?> · <?php echo esc_html( chkm_organization_name() ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( CHKM_URL . 'assets/checkin.css?ver=' . CHKM_VERSION ); ?>">
	<link rel="stylesheet" href="<?php echo esc_url( CHKM_URL . 'assets/register.css?ver=' . CHKM_VERSION ); ?>">
	<link rel="stylesheet" href="<?php echo esc_url( CHKM_URL . 'assets/account.css?ver=' . CHKM_VERSION ); ?>">
	<link rel="stylesheet" href="<?php echo esc_url( chkm_ui_css_url() ); ?>">
	<?php chkm_brand_head( $chkm_brand ); ?>
</head>
<body class="chkm-checkin chkm-account-page">
	<main class="chkm-card">
		<?php chkm_brand_masthead( $chkm_brand ); ?>
		<?php chkm_render_account(); ?>
	</main>
	<?php chkm_theme_script(); ?>
</body>
</html>
