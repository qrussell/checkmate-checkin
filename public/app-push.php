<?php
/**
 * The app's Notifications screen (?s=notifications) and the Home card that
 * offers to turn notifications on. assets/push.js does the turning on and off;
 * includes/push.php keeps the devices and sends.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The buttons and status line push.js fills in.
 *
 * @param bool $with_test Also offer a test notification.
 */
function chkm_render_push_controls( $with_test = true ) {
	?>
	<p class="chkm-push-status" data-push-status aria-live="polite"><?php esc_html_e( 'Checking this device…', 'checkmate-checkin' ); ?></p>
	<p class="chkm-push-buttons">
		<button type="button" class="chkm-button" data-push-on hidden><?php esc_html_e( 'Turn on notifications', 'checkmate-checkin' ); ?></button>
		<a class="chkm-button" data-push-install hidden href="<?php echo esc_url( chkm_app_url( array( 'install' => '1' ) ) ); ?>"><?php esc_html_e( 'How to add the app', 'checkmate-checkin' ); ?></a>
		<?php if ( $with_test ) : ?>
			<button type="button" class="chkm-button chkm-button-secondary" data-push-test hidden><?php esc_html_e( 'Send a test', 'checkmate-checkin' ); ?></button>
		<?php endif; ?>
		<button type="button" class="chkm-small-button chkm-danger" data-push-off hidden><?php esc_html_e( 'Turn off on this device', 'checkmate-checkin' ); ?></button>
	</p>
	<?php
}

/** Home: a card offering notifications, shown by push.js only when they are off here. */
function chkm_render_push_card() {
	if ( ! chkm_push_ready() ) {
		return;
	}
	?>
	<section class="chkm-panel chkm-push-card" data-chkm-push="card" hidden>
		<button type="button" class="chkm-install-close" data-push-close aria-label="<?php esc_attr_e( 'Not now', 'checkmate-checkin' ); ?>">&times;</button>
		<h2><span class="dashicons dashicons-bell" aria-hidden="true"></span> <?php esc_html_e( 'Get notifications on this phone', 'checkmate-checkin' ); ?></h2>
		<p><?php esc_html_e( 'Pickup codes, reminders and urgent messages arrive right away, instead of by email.', 'checkmate-checkin' ); ?></p>
		<?php chkm_render_push_controls( false ); ?>
	</section>
	<?php
}

/** The Notifications screen. */
function chkm_render_app_notifications() {
	$user_id = get_current_user_id();
	?>
	<h1><?php esc_html_e( 'Notifications', 'checkmate-checkin' ); ?></h1>
	<?php if ( ! chkm_push_ready() ) : ?>
		<p class="chkm-note"><?php esc_html_e( 'This site cannot send app notifications yet, so messages come by email.', 'checkmate-checkin' ); ?></p>
		<?php
		chkm_render_received_choice();
		return;
	endif;
	?>
	<section class="chkm-panel" data-chkm-push="screen">
		<h2><?php esc_html_e( 'This device', 'checkmate-checkin' ); ?></h2>
		<?php chkm_render_push_controls(); ?>
		<?php
		chkm_hint(
			array(
				__( 'With notifications on, pickup codes, check-in confirmations, volunteer reminders, registration messages and urgent messages come to this device. Without them, they come by email (or text, if you chose texts). Urgent messages always come by email too.', 'checkmate-checkin' ),
				__( 'On iPhone and iPad, add the app to your Home Screen and open it from there first: Safari shows notifications only for installed apps. Signing out on a device turns its notifications off.', 'checkmate-checkin' ),
			)
		);
		?>
	</section>
	<?php
	chkm_render_received_choice();
	$devices = chkm_push_devices( $user_id );
	if ( ! $devices ) {
		return;
	}
	?>
	<section class="chkm-panel">
		<h2><?php esc_html_e( 'My devices', 'checkmate-checkin' ); ?></h2>
		<ul class="chkm-push-devices">
			<?php foreach ( $devices as $hash => $device ) : ?>
				<li>
					<span>
						<strong><?php echo esc_html( '' !== $device['label'] ? $device['label'] : __( 'Device', 'checkmate-checkin' ) ); ?></strong>
						<span class="chkm-note">
							<?php
							/* translators: %s: date */
							echo esc_html( sprintf( __( 'Since %s', 'checkmate-checkin' ), wp_date( get_option( 'date_format' ), (int) $device['created'] ) ) );
							?>
						</span>
						<?php if ( ! empty( $device['last_ok'] ) && (int) $device['last_ok'] >= (int) ( $device['last_try'] ?? 0 ) ) : ?>
							<span class="chkm-note">
								<?php
								/* translators: %s: date and time */
								echo esc_html( sprintf( __( 'Last notification delivered to the phone’s notification service %s', 'checkmate-checkin' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $device['last_ok'] ) ) );
								?>
							</span>
						<?php elseif ( ! empty( $device['last_try'] ) ) : ?>
							<span class="chkm-note chkm-push-device-failed">
								<?php
								/* translators: 1: date and time, 2: the push service's answer, e.g. "HTTP 403: BadJwtToken" */
								echo esc_html( sprintf( __( 'Last notification failed %1$s (%2$s)', 'checkmate-checkin' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $device['last_try'] ), '' !== (string) ( $device['last_error'] ?? '' ) ? (string) $device['last_error'] : __( 'no answer', 'checkmate-checkin' ) ) );
								?>
							</span>
						<?php endif; ?>
					</span>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="chkm_push_remove">
						<input type="hidden" name="device" value="<?php echo esc_attr( $hash ); ?>">
						<?php wp_nonce_field( 'chkm_push_remove' ); ?>
						<button type="submit" class="chkm-small-button chkm-danger"><?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></button>
					</form>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
	<?php
}
