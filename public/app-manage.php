<?php
/**
 * Workspaces in the app: the screens of CheckMate → Workspaces (list, add,
 * Settings, People, Roles, Rooms, Log), shown inside the app for people who
 * are not WordPress admins, such as the owner of a self-serve workspace.
 *
 * The app shows the same screens as wp-admin (admin/workspaces.php) and posts
 * to the same handler, so every permission check stays in one place. While
 * chkm_manage_in_app() is on, the screens' links and the handler's redirects
 * point back into the app instead of wp-admin. Oversight (approve, suspend,
 * transfer, emergency access), saved templates and the dashboard stay in
 * wp-admin.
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
	require_once ABSPATH . 'wp-admin/includes/template.php'; // submit_button().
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
	?>
	<p class="chkm-app-manage-links">
		<?php if ( $manages ) : ?>
			<a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( chkm_app_url( [ 's' => 'workspaces' ] ) ); ?>"><?php esc_html_e( 'Manage workspaces', 'checkmate-checkin' ); ?></a>
		<?php endif; ?>
		<?php if ( current_user_can( 'chkm_create_workspace' ) ) : ?>
			<a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( chkm_app_url( [ 's' => 'workspaces', 'action' => 'new' ] ) ); ?>"><?php esc_html_e( 'New workspace', 'checkmate-checkin' ); ?></a>
		<?php endif; ?>
	</p>
	<?php
}
