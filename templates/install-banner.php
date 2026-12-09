<?php
/**
 * "Install the app" card (see assets/install.js). Shown by the app page and by
 * the pages a QR code opens; never on a station. The script decides what it
 * shows: on Android (and other browsers with an install prompt) an Install
 * button, on iPhone and iPad the Add to Home Screen steps, on pages a QR code
 * opens a link to the app, which is where the app gets installed from.
 *
 * @var string $chkm_install_mode app (the app page) or link (a QR code page).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$chkm_install_mode = isset( $chkm_install_mode ) && 'link' === $chkm_install_mode ? 'link' : 'app';
$chkm_install_icon = get_site_icon_url( 96 );
$chkm_install_icon = '' !== $chkm_install_icon ? $chkm_install_icon : CHKM_URL . 'assets/app-icon-192.png';
$chkm_share_icon   = '<svg class="chkm-install-share" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M12 3v12M7.5 7.5 12 3l4.5 4.5M6 11H5v10h14V11h-1" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
?>
<aside class="chkm-install chkm-install-<?php echo esc_attr( $chkm_install_mode ); ?>" data-mode="<?php echo esc_attr( $chkm_install_mode ); ?>" aria-label="<?php esc_attr_e( 'Install the app', 'checkmate-checkin' ); ?>" hidden>
	<img class="chkm-install-icon" src="<?php echo esc_url( $chkm_install_icon ); ?>" alt="" width="48" height="48">
	<div class="chkm-install-body">
		<p class="chkm-install-title"><?php esc_html_e( 'Install the app', 'checkmate-checkin' ); ?></p>
		<?php if ( 'link' === $chkm_install_mode ) : ?>
			<p class="chkm-install-text"><?php esc_html_e( 'Check in and sign up faster next time, right from your home screen.', 'checkmate-checkin' ); ?></p>
			<a class="chkm-install-go" data-show="link" href="<?php echo esc_url( chkm_app_url( array( 'install' => '1' ) ) ); ?>" hidden><?php esc_html_e( 'Get the app', 'checkmate-checkin' ); ?></a>
		<?php else : ?>
			<p class="chkm-install-text"><?php esc_html_e( 'Open it from your home screen, full screen, like any other app.', 'checkmate-checkin' ); ?></p>
			<button type="button" class="chkm-install-go" data-show="prompt" hidden><?php esc_html_e( 'Install', 'checkmate-checkin' ); ?></button>
			<ol class="chkm-install-steps" data-show="ios" hidden>
				<li>
					<?php
					/* translators: %s: the Share icon (a square with an arrow pointing up). */
					printf( esc_html__( 'Tap Share %s in the browser bar.', 'checkmate-checkin' ), $chkm_share_icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG above.
					?>
				</li>
				<li><?php esc_html_e( 'Scroll down and tap "Add to Home Screen".', 'checkmate-checkin' ); ?></li>
				<li><?php esc_html_e( 'Tap "Add". The app is on your home screen.', 'checkmate-checkin' ); ?></li>
			</ol>
			<div class="chkm-install-other" data-show="ios-other" hidden>
				<p><?php esc_html_e( 'To install the app, open this page in Safari, then tap Share and "Add to Home Screen".', 'checkmate-checkin' ); ?></p>
				<button type="button" class="chkm-install-copy" data-copied="<?php esc_attr_e( 'Link copied. Paste it in Safari.', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Copy link', 'checkmate-checkin' ); ?></button>
			</div>
			<p class="chkm-install-other" data-show="menu" hidden><?php esc_html_e( 'Open your browser menu (⋮) and tap "Install app" or "Add to Home screen".', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
	</div>
	<button type="button" class="chkm-install-close" aria-label="<?php esc_attr_e( 'Not now', 'checkmate-checkin' ); ?>">&times;</button>
</aside>
<script src="<?php echo esc_url( chkm_app_file_url( 'install.js' ) ); ?>"></script>
