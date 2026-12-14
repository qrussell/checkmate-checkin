<?php
/**
 * Workspaces and activities in the app: the screens of CheckMate →
 * Workspaces (list, add, Settings, People, Roles, Rooms, Log) and CheckMate →
 * Activities (list, add, edit, QR code, registrations, volunteer schedule),
 * shown inside the app for people who are not WordPress admins, such as the
 * owner of a self-serve workspace.
 *
 * The app shows the same screens as wp-admin (admin/workspaces.php,
 * admin/events.php, admin/volunteers.php) and posts to the same handlers, so
 * every permission check stays in one place. While chkm_manage_in_app() is
 * on, the screens' links and the handlers' redirects point back into the app
 * instead of wp-admin. Oversight (approve, suspend, transfer, emergency
 * access), saved templates and the dashboard stay in wp-admin.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the workspace screens are showing inside the app, or a form posted
 * from there is being handled.
 *
 * @param bool|null $set Switch it on or off; omit to read.
 * @return bool
 */
function chkm_manage_in_app( $set = null ) {
	static $on = false;
	if ( null !== $set ) {
		$on = (bool) $set;
	}
	return $on;
}

/**
 * A hidden field that tells a form handler the form was posted from the app,
 * so it answers there (see chkm_note_app_post()). Prints nothing in wp-admin.
 */
function chkm_in_app_field() {
	if ( chkm_manage_in_app() ) {
		echo '<input type="hidden" name="chkm_in_app" value="1">';
	}
}

add_action( 'admin_init', 'chkm_note_app_post', 0 );
/**
 * A form posted from the app (admin-post.php runs admin_init first): its
 * handler's redirects go back into the app. Permission checks are the same.
 */
function chkm_note_app_post() {
	global $pagenow;
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only picks where to redirect; each handler checks its nonce.
	if ( 'admin-post.php' === $pagenow && ! empty( $_POST['chkm_in_app'] ) ) {
		chkm_manage_in_app( true );
	}
}

/**
 * Hidden fields of a GET form that reloads a screen: wp-admin's page slug, or
 * in the app its screen and the app address's own query args.
 *
 * @param string $admin_page wp-admin page slug.
 * @param string $app_screen App screen.
 */
function chkm_screen_get_fields( $admin_page, $app_screen ) {
	$fields = array( 'page' => $admin_page );
	if ( chkm_manage_in_app() ) {
		$query  = (string) wp_parse_url( chkm_app_url(), PHP_URL_QUERY );
		$fields = array();
		wp_parse_str( $query, $fields );
		$fields['s'] = $app_screen;
	}
	foreach ( $fields as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '">';
	}
}

/**
 * Whether the signed-in person may open the app's Workspaces screen: they
 * manage something in a workspace, or may start one.
 *
 * @return bool
 */
function chkm_app_may_manage_workspaces() {
	return is_user_logged_in() && ( current_user_can( 'chkm_admin_area' ) || current_user_can( 'chkm_create_workspace' ) );
}

/** The app's Workspaces screen. */
function chkm_render_app_workspaces() {
	if ( ! chkm_app_may_manage_workspaces() ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/template.php'; // For submit_button.
	chkm_manage_in_app( true );
	echo '<div class="chkm-manage">';
	chkm_render_workspaces_page();
	echo '</div>';
	chkm_manage_in_app( false );
}

/**
 * Home's links to the Workspaces screen.
 */
function chkm_render_app_manage_links() {
	if ( ! chkm_app_may_manage_workspaces() ) {
		return;
	}
	$manages = (bool) chkm_workspace_ids_where( chkm_admin_area_permissions() );
	$pending = chkm_pending_workspaces( chkm_overseen_workspace_ids() );
	?>
	<?php if ( $pending ) : ?>
		<p class="chkm-alert">
			<a href="<?php echo esc_url( chkm_app_url( array( 's' => 'workspaces' ) ) . '#chkm-pending' ); ?>">
				<?php
				/* translators: %d: number of draft workspaces */
				echo esc_html( sprintf( _n( '%d new workspace is waiting for your approval.', '%d new workspaces are waiting for your approval.', count( $pending ), 'checkmate-checkin' ), count( $pending ) ) );
				?>
			</a>
		</p>
	<?php endif; ?>
	<p class="chkm-app-manage-links">
		<?php if ( $manages || $pending ) : ?>
			<a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( chkm_app_url( array( 's' => 'workspaces' ) ) ); ?>"><?php esc_html_e( 'Manage workspaces', 'checkmate-checkin' ); ?></a>
		<?php endif; ?>
		<?php if ( current_user_can( 'chkm_create_workspace' ) ) : ?>
			<?php
			$new_url = chkm_app_url(
				array(
					's'      => 'workspaces',
					'action' => 'new',
				)
			);
			?>
			<a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( $new_url ); ?>"><?php esc_html_e( 'New workspace', 'checkmate-checkin' ); ?></a>
		<?php endif; ?>
	</p>
	<?php
}

/** Permissions that open the app's Activities screen. */
function chkm_activity_permissions() {
	return array( 'manage_activities', 'manage_registrations', 'schedule_volunteers' );
}

/**
 * Whether the signed-in person may open the app's Activities screen.
 *
 * @return bool
 */
function chkm_app_may_manage_activities() {
	return is_user_logged_in() && (bool) chkm_workspace_ids_where( chkm_activity_permissions() );
}

/** The app's Activities screen, with the QR panel's script when editing one. */
function chkm_render_app_activities() {
	if ( ! chkm_app_may_manage_activities() ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/template.php'; // For submit_button.
	chkm_manage_in_app( true );
	echo '<div class="chkm-manage">';
	chkm_render_events_page();
	echo '</div>';
	$event = chkm_current_admin_event();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only routing.
	if ( $event && isset( $_GET['action'] ) && 'edit' === $_GET['action'] ) {
		$data = chkm_qr_script_data( chkm_event_url( $event ), $event->title, 'checkmate-' . sanitize_title( $event->title ) . '-qr' );
		echo '<script>window.CHKM_ADMIN = ' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) . ';</script>';
		chkm_page_script( CHKM_URL . 'assets/vendor/qrcode.js?ver=1.4.4' );
		chkm_page_script( chkm_app_file_url( 'admin.js' ) );
	} elseif ( isset( $_GET['action'] ) && 'new' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only routing.
		chkm_page_script( chkm_app_file_url( 'admin.js' ) );
	}
	chkm_manage_in_app( false );
}
