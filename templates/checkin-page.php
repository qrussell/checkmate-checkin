<?php
/**
 * The page a QR code opens. With $chkm_event set (an event's key) it is that
 * event's check-in page; without it (the site-wide key) it lists open events.
 * Step 1 shows that the secret URLs work; the member, household-code and guest
 * check-in forms replace the placeholder in a later step.
 *
 * @var object|null $chkm_event Set by chkm_maybe_render_checkin_page().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$chkm_org_name = chkm_organization_name();
$chkm_title    = $chkm_event ? $chkm_event->title : $chkm_org_name;
$chkm_open     = $chkm_event ? [] : chkm_get_events( [ 'status' => 'open' ] );
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<meta name="referrer" content="no-referrer">
	<title><?php echo esc_html( $chkm_title ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( CHKM_URL . 'assets/checkin.css?ver=' . CHKM_VERSION ); ?>">
</head>
<body class="chkm-checkin">
	<main class="chkm-card">
		<?php if ( $chkm_event ) : ?>
			<p class="chkm-org"><?php echo esc_html( $chkm_org_name ); ?></p>
			<h1><?php echo esc_html( $chkm_event->title ); ?></h1>
			<?php $chkm_when = chkm_event_when( $chkm_event ); ?>
			<?php if ( '' !== $chkm_when || '' !== $chkm_event->location ) : ?>
				<p class="chkm-meta"><?php echo esc_html( implode( ' · ', array_filter( [ $chkm_when, $chkm_event->location ] ) ) ); ?></p>
			<?php endif; ?>
			<?php if ( 'open' !== $chkm_event->status ) : ?>
				<p><?php esc_html_e( 'Check-in for this event is not open.', 'checkmate-checkin' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Check-in is coming soon. This page is ready for the check-in form.', 'checkmate-checkin' ); ?></p>
			<?php endif; ?>
		<?php else : ?>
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
</body>
</html>
