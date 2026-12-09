<?php
/**
 * A workspace's own link and QR code: /checkmate/ws/<key>/.
 *
 * Signed in, it opens the workspace's screen in the app (its activities to
 * check in and sign up for, and the tools the person's role there gives
 * them). Signed out, it opens the sign-in page with its "I'm new" switch, and
 * comes back to the workspace afterwards. Scanning it leaves the "QR codes
 * only" pass, like the site's sign-in link. The key is the workspace's
 * secret_key; "Make a new link" retires the old one.
 *
 * @package CheckMate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A workspace's link, or '' when it has no key.
 *
 * @param object $workspace Workspace row.
 * @return string
 */
function chkm_workspace_link( $workspace ) {
	$key = $workspace ? (string) $workspace->secret_key : '';
	if ( ! chkm_is_well_formed_key( $key ) ) {
		return '';
	}
	if ( get_option( 'permalink_structure' ) ) {
		return home_url( user_trailingslashit( CHKM_URL_BASE . '/ws/' . $key ) );
	}
	return add_query_arg( 'chkm_ws', $key, home_url( '/' ) );
}

/**
 * The workspace a key belongs to.
 *
 * @param string $key Key from a workspace link.
 * @return object|null Workspace row.
 */
function chkm_get_workspace_by_key( $key ) {
	global $wpdb;
	if ( ! chkm_is_well_formed_key( $key ) ) {
		return null;
	}
	$table = chkm_table( 'workspaces' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE secret_key = %s", $key ) );
	$ws = $id ? chkm_get_workspace( $id ) : null;
	// The database compares without case; keys are case-sensitive.
	return $ws && hash_equals( (string) $ws->secret_key, $key ) ? $ws : null;
}

/**
 * Where a workspace link sends someone.
 *
 * @param int  $workspace_id Workspace id.
 * @param bool $signed_in    The person is signed in.
 * @return string
 */
function chkm_workspace_link_target( $workspace_id, $signed_in ) {
	$screen = chkm_app_url(
		array(
			's'  => 'workspace',
			'ws' => (int) $workspace_id,
		)
	);
	return $signed_in ? $screen : chkm_signin_url( $screen );
}

add_action( 'init', 'chkm_register_workspace_link_rewrite' );
/** Route /checkmate/ws/<key>/. */
function chkm_register_workspace_link_rewrite() {
	add_rewrite_rule( '^' . CHKM_URL_BASE . '/ws/([A-Za-z0-9]{' . CHKM_KEY_LENGTH . '})/?$', 'index.php?chkm_ws=$matches[1]', 'top' );
}

add_action( 'init', 'chkm_workspace_link_check_rewrite', 98 );
/** Sites updated from an earlier version don't know workspace links yet: rebuild the rules once. */
function chkm_workspace_link_check_rewrite() {
	$rules = get_option( 'rewrite_rules' );
	if ( is_array( $rules ) && $rules && ! isset( $rules[ '^' . CHKM_URL_BASE . '/ws/([A-Za-z0-9]{' . CHKM_KEY_LENGTH . '})/?$' ] ) ) {
		update_option( 'chkm_flush_rewrites', 1 );
	}
}

add_filter( 'query_vars', 'chkm_workspace_link_query_vars' );
/**
 * Let WordPress read chkm_ws.
 *
 * @param string[] $vars Public query vars.
 * @return string[]
 */
function chkm_workspace_link_query_vars( $vars ) {
	$vars[] = 'chkm_ws';
	return $vars;
}

add_action( 'template_redirect', 'chkm_maybe_follow_workspace_link', -1 );
/** A workspace link: leave the pass, then open the workspace or sign in first. A wrong key, or a closed workspace, gets a 404. */
function chkm_maybe_follow_workspace_link() {
	$key = (string) get_query_var( 'chkm_ws' );
	if ( '' === $key ) {
		return;
	}
	$ws = chkm_get_workspace_by_key( $key );
	if ( ! $ws || chkm_workspace_is_closed( $ws ) ) {
		chkm_not_found();
		return;
	}
	nocache_headers();
	chkm_grant_pass();
	wp_safe_redirect( chkm_workspace_link_target( (int) $ws->id, is_user_logged_in() ) );
	exit;
}

/**
 * Whether the signed-in person may open a workspace's screen in the app:
 * anyone who holds a role there, otherwise by its "Who can use its links".
 *
 * @param object $ws Workspace row.
 * @return bool
 */
function chkm_may_open_workspace( $ws ) {
	if ( ! $ws || chkm_workspace_is_closed( $ws ) || ! is_user_logged_in() ) {
		return false;
	}
	$perms = chkm_user_workspace_permissions( get_current_user_id() );
	if ( ! empty( $perms[ (int) $ws->id ] ) ) {
		return true;
	}
	return 'ok' === chkm_audience_decision( (string) $ws->audience, true, chkm_can( 'own_household', (int) $ws->id ) );
}

/** The app's screen for one workspace, where its link lands. */
function chkm_render_app_workspace() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only routing.
	$ws = isset( $_GET['ws'] ) ? chkm_get_workspace( absint( $_GET['ws'] ) ) : null;
	if ( ! $ws || chkm_workspace_is_closed( $ws ) ) {
		echo '<h1>' . esc_html__( 'Workspace not found', 'checkmate-checkin' ) . '</h1>';
		echo '<p>' . esc_html__( 'This workspace is closed, or the link is old. Ask its organizers for a new one.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	$id = (int) $ws->id;
	?>
	<h1 class="chkm-app-ws-title">
		<span class="dashicons dashicons-<?php echo esc_attr( $ws->icon ); ?>" style="color:<?php echo esc_attr( chkm_sanitize_color( $ws->color ) ); ?>" aria-hidden="true"></span>
		<?php echo esc_html( $ws->name ); ?>
	</h1>
	<?php
	if ( ! chkm_may_open_workspace( $ws ) ) {
		echo '<p class="chkm-alert" role="status">' . esc_html__( 'This workspace is for invited people only. Ask its organizers to invite you, then open this link again.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	$links = array();
	if ( chkm_can( 'run_station', $id ) ) {
		$links[] = array( chkm_app_url( array( 's' => 'station' ) ), __( 'Station', 'checkmate-checkin' ) );
	}
	if ( array_filter( chkm_coordinator_permissions(), fn( $p ) => chkm_can( $p, $id ) ) ) {
		$links[] = array( chkm_app_url( array( 's' => 'coordinator' ) ), __( 'Coordinator', 'checkmate-checkin' ) );
	}
	if ( array_filter( chkm_activity_permissions(), fn( $p ) => chkm_can( $p, $id ) ) ) {
		$links[] = array(
			chkm_app_url(
				array(
					's'         => 'activities',
					'workspace' => $id,
				)
			),
			__( 'Manage activities', 'checkmate-checkin' ),
		);
	}
	if ( chkm_app_may_manage_workspaces() && ( chkm_can( 'edit_workspace', $id ) || chkm_can( 'assign_roles', $id ) || chkm_oversees_workspace( $ws ) ) ) {
		$links[] = array(
			chkm_app_url(
				array(
					's'         => 'workspaces',
					'action'    => 'edit',
					'workspace' => $id,
				)
			),
			__( 'Manage workspace', 'checkmate-checkin' ),
		);
	}
	if ( $links ) {
		echo '<p class="chkm-app-manage-links">';
		foreach ( $links as $link ) {
			echo '<a class="chkm-button chkm-button-secondary" href="' . esc_url( $link[0] ) . '">' . esc_html( $link[1] ) . '</a> ';
		}
		echo '</p>';
	}
	$mine = function ( $event ) use ( $id ) {
		return (int) $event->workspace_id === $id;
	};
	echo '<h2>' . esc_html__( 'Check in', 'checkmate-checkin' ) . '</h2>';
	$events = array_values( array_filter( chkm_app_upcoming_events(), $mine ) );
	if ( $events ) {
		chkm_render_app_event_list( $events );
	} else {
		echo '<p class="chkm-note">' . esc_html__( 'Nothing in this workspace is open for check-in right now.', 'checkmate-checkin' ) . '</p>';
	}
	$signups = array_values( array_filter( chkm_app_signup_events(), $mine ) );
	if ( $signups ) {
		echo '<h2>' . esc_html__( 'Sign up', 'checkmate-checkin' ) . '</h2><ul class="chkm-event-list chkm-app-events">';
		foreach ( $signups as $event ) {
			$when = chkm_event_when( $event );
			echo '<li><a href="' . esc_url( chkm_registration_url( $event ) ) . '"><strong>' . esc_html( $event->title ) . '</strong>';
			if ( '' !== $when ) {
				echo '<span>' . esc_html( $when ) . '</span>';
			}
			echo '</a></li>';
		}
		echo '</ul>';
	}
}

/**
 * The workspace link and its QR code, for the workspace's Settings tab (in
 * wp-admin and in the app).
 *
 * @param object $ws Workspace row.
 */
function chkm_render_workspace_link_panel( $ws ) {
	$url = chkm_workspace_link( $ws );
	if ( '' === $url ) {
		return;
	}
	?>
	<h2 id="chkm-ws-link"><?php esc_html_e( 'Workspace link and QR code', 'checkmate-checkin' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Opens this workspace in the app. People who are not signed in sign in or create their account first, then land here. Who can use it follows "Who can use its links" above.', 'checkmate-checkin' ); ?></p>
	<div style="display:flex;flex-wrap:wrap;gap:24px;align-items:flex-start;margin:12px 0">
		<div style="background:#fff;padding:6px;line-height:0;display:inline-block">
			<?php echo chkm_qr_svg( $url, 180, $ws->name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by chkm_qr_svg() from numbers and an escaped label. ?>
		</div>
		<div style="max-width:420px;flex:1 1 260px">
			<p><input type="text" class="large-text code" readonly value="<?php echo esc_attr( $url ); ?>" onfocus="this.select()" aria-label="<?php esc_attr_e( 'Workspace link', 'checkmate-checkin' ); ?>"></p>
			<p class="description">
				<?php esc_html_e( 'Shortcode for a website page:', 'checkmate-checkin' ); ?>
				<code>[checkmate_qr link="workspace" id="<?php echo esc_html( (string) $ws->id ); ?>"]</code>
			</p>
			<?php if ( chkm_can( 'edit_workspace', (int) $ws->id ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php chkm_workspace_form_fields( 'new_link', (int) $ws->id ); ?>
					<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Make a new link', 'checkmate-checkin' ); ?></button>
					<span class="description"><?php esc_html_e( 'The old link and printed QR codes stop working.', 'checkmate-checkin' ); ?></span>
				</form>
			<?php endif; ?>
		</div>
	</div>
	<?php
}
