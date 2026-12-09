<?php
/**
 * The page a QR code opens. With $chkm_event set (an event's key) it is that
 * event's check-in page (see public/checkin.php); without it (the site-wide
 * key) it lists open events.
 *
 * @var object|null $chkm_event Set by chkm_maybe_render_checkin_page().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$chkm_brand    = chkm_branding( $chkm_event ? chkm_branding_org_id( $chkm_event ) : 0 );
$chkm_org_name = $chkm_brand['name'];
$chkm_title    = $chkm_event ? $chkm_event->title : $chkm_org_name;
$chkm_open     = $chkm_event ? array() : array_values( array_filter( chkm_get_events( array( 'status' => 'open' ) ), 'chkm_event_listed' ) );
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<?php chkm_theme_head(); ?>
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<meta name="referrer" content="no-referrer">
	<title><?php echo esc_html( $chkm_title ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( CHKM_URL . 'assets/checkin.css?ver=' . CHKM_VERSION ); ?>">
	<?php if ( $chkm_event ) : ?>
		<link rel="stylesheet" href="<?php echo esc_url( CHKM_URL . 'assets/register.css?ver=' . CHKM_VERSION ); ?>">
		<link rel="stylesheet" href="<?php echo esc_url( CHKM_URL . 'assets/checkin-parts.css?ver=' . CHKM_VERSION ); ?>">
		<link rel="stylesheet" href="<?php echo esc_url( CHKM_URL . 'assets/account.css?ver=' . CHKM_VERSION ); ?>">
	<?php endif; ?>
	<link rel="stylesheet" href="<?php echo esc_url( chkm_ui_css_url() ); ?>">
	<?php chkm_brand_head( $chkm_brand ); ?>
</head>
<body class="chkm-checkin<?php echo $chkm_event ? ' chkm-checkin-event' : ''; ?>">
	<?php chkm_render_practice_banner( $chkm_event ? chkm_practice_page_workspace( $chkm_event ) : null ); ?>
	<main class="chkm-card">
		<?php
		if ( ! chkm_acting_station() ) {
			$chkm_install_mode = 'link';
			include CHKM_DIR . 'templates/install-banner.php';
		}
		?>
		<?php if ( $chkm_event ) : ?>
			<?php chkm_brand_masthead( $chkm_brand ); ?>
			<h1><?php echo esc_html( $chkm_event->title ); ?></h1>
			<?php $chkm_when = chkm_event_when( $chkm_event ); ?>
			<?php if ( '' !== $chkm_when || '' !== $chkm_event->location ) : ?>
				<p class="chkm-meta"><?php echo esc_html( implode( ' · ', array_filter( array( $chkm_when, $chkm_event->location ) ) ) ); ?></p>
			<?php endif; ?>
			<?php chkm_render_checkin( $chkm_event ); ?>
		<?php else : ?>
			<?php if ( '' !== $chkm_brand['logo'] ) : ?>
				<p class="chkm-org chkm-org-logo"><?php chkm_brand_logo( $chkm_brand, 'chkm-brand-logo-big' ); ?></p>
			<?php endif; ?>
			<h1><?php echo esc_html( $chkm_org_name ); ?></h1>
			<?php if ( ! $chkm_open ) : ?>
				<p><?php esc_html_e( 'No events are open for check-in right now.', 'checkmate-checkin' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Choose your event to check in.', 'checkmate-checkin' ); ?></p>
				<ul class="chkm-event-list">
					<?php foreach ( $chkm_open as $chkm_item ) : ?>
						<li>
							<a href="<?php echo esc_url( chkm_event_url( $chkm_item ) ); ?>">
								<strong><?php echo esc_html( $chkm_item->title ); ?></strong>
								<?php $chkm_item_when = chkm_event_when( $chkm_item ); ?>
								<?php if ( '' !== $chkm_item_when ) : ?>
									<span><?php echo esc_html( $chkm_item_when ); ?></span>
								<?php endif; ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		<?php endif; ?>
	</main>
	<?php if ( $chkm_event ) : ?>
		<script src="<?php echo esc_url( CHKM_URL . 'assets/register.js?ver=' . CHKM_VERSION ); ?>"></script>
	<?php endif; ?>
	<?php chkm_theme_script(); ?>
</body>
</html>
