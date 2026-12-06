<?php
/**
 * CheckMate → Workspaces: the list of workspaces, creating one from a type or
 * a saved template, and each workspace's Settings, People, Roles and Log tabs.
 *
 * Who sees what:
 * - The list shows the workspaces where the person holds a permission that
 *   needs wp-admin (chkm_admin_area_permissions()). Administrators and
 *   CheckMate Managers see all of them; organization admins see all of their
 *   organizations' workspaces.
 * - Adding: those who oversee an organization add live workspaces to it.
 *   With self-serve on, any signed-in person can start a draft: they become
 *   its Workspace admin, kids modules stay off, and it opens only to
 *   signed-in people until an overseer approves it.
 * - Archive, delete and approve need chkm_oversees_workspace(); the Workspace
 *   admin of an unapproved draft may also delete it.
 * - Settings and Roles need edit_workspace; People needs assign_roles; Log
 *   needs either. Nobody hands out or edits a role beyond the permissions
 *   they hold themselves (chkm_role_grantable(), chkm_role_edit_result()).
 * Every handler checks the permission again with chkm_can().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Admin URL of the workspaces screen, with optional query args. */
function chkm_workspaces_admin_url( array $args = [] ) {
	return add_query_arg( array_merge( [ 'page' => 'chkm-workspaces' ], $args ), admin_url( 'admin.php' ) );
}

/**
 * A workspace's color dot, icon and name.
 *
 * @param object|null $workspace Workspace row.
 */
function chkm_render_workspace_badge( $workspace ) {
	if ( ! $workspace ) {
		echo '<span class="description">' . esc_html__( 'No workspace', 'checkmate-checkin' ) . '</span>';
		return;
	}
	printf(
		'<span class="chkm-ws-badge"><span class="chkm-ws-dot" style="background:%1$s"><span class="dashicons dashicons-%2$s" aria-hidden="true"></span></span>%3$s</span>',
		esc_attr( chkm_sanitize_color( $workspace->color ) ),
		esc_attr( $workspace->icon ),
		esc_html( $workspace->name )
	);
}

/** Label of a workspace type, or the key. */
function chkm_workspace_type_label( $type ) {
	$types = chkm_workspace_types();
	return isset( $types[ $type ] ) ? $types[ $type ]['label'] : (string) $type;
}

add_action( 'admin_enqueue_scripts', 'chkm_workspaces_assets' );
/**
 * Styles for the workspaces screen.
 *
 * @param string $hook Current admin page hook.
 */
function chkm_workspaces_assets( $hook ) {
	if ( chkm_admin_hook( 'workspaces' ) === $hook || chkm_admin_hook( 'events' ) === $hook ) {
		wp_enqueue_style( 'chkm-admin', CHKM_URL . 'assets/admin.css', [], CHKM_VERSION );
	}
}

// ---------------------------------------------------------------------------
// Handlers
// ---------------------------------------------------------------------------

/**
 * Back to a workspace tab with a notice.
 *
 * @param int    $id     Workspace id (0 for the list).
 * @param string $tab    Tab.
 * @param string $notice Notice flag.
 */
function chkm_workspace_redirect( $id, $tab, $notice ) {
	$args = $id ? [
		'action'      => 'edit',
		'workspace'   => $id,
		'tab'         => $tab,
		'chkm_notice' => $notice,
	] : [ 'chkm_notice' => $notice ];
	wp_safe_redirect( chkm_workspaces_admin_url( $args ) );
	exit;
}

/** Stop the request with a 403. */
function chkm_forbidden() {
	wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
}

/**
 * Find a WordPress user by username or email, as typed.
 *
 * @param string $typed Username or email.
 * @return WP_User|null
 */
function chkm_find_user( $typed ) {
	$typed = trim( (string) $typed );
	if ( '' === $typed ) {
		return null;
	}
	$user = is_email( $typed ) ? get_user_by( 'email', $typed ) : get_user_by( 'login', $typed );
	return $user ? $user : null;
}

/**
 * Whether the current user may change or remove a person's role: the role
 * they hold now must be one the current user could hand out.
 *
 * @param int $workspace_id Workspace id.
 * @param int $user_id      The person.
 * @return bool
 */
function chkm_may_manage_person( $workspace_id, $user_id ) {
	$roles = chkm_get_workspace_roles( $workspace_id );
	foreach ( chkm_get_workspace_people( $workspace_id ) as $person ) {
		if ( (int) $person->user_id === (int) $user_id && isset( $roles[ $person->role_key ] ) ) {
			return chkm_role_grantable( chkm_permissions_in( $workspace_id ), chkm_role_permissions( $roles[ $person->role_key ] ) );
		}
	}
	return true;
}

/**
 * The permissions a role row stands for (Workspace admin holds all of them).
 *
 * @param object $role Role row.
 * @return string[]
 */
function chkm_role_permissions( $role ) {
	return CHKM_WORKSPACE_ADMIN_ROLE === $role->role_key ? array_keys( chkm_workspace_permissions() ) : (array) $role->permissions;
}

/**
 * Organizations the current user may put a new workspace in: the ones they
 * oversee, and with self-serve on every organization (as a draft).
 *
 * @return object[]
 */
function chkm_creatable_orgs() {
	$all = chkm_get_organizations();
	if ( chkm_self_serve_settings()['enabled'] ) {
		return $all;
	}
	$mine = chkm_overseen_org_ids();
	return array_values(
		array_filter(
			$all,
			function ( $org ) use ( $mine ) {
				return in_array( (int) $org->id, $mine, true );
			}
		)
	);
}

add_action( 'admin_post_chkm_workspace', 'chkm_handle_workspace' );
/** Form handler for everything on the workspaces screen, by "op". */
function chkm_handle_workspace() {
	check_admin_referer( 'chkm_workspace' );
	$post = wp_unslash( $_POST );
	$op   = sanitize_key( $post['op'] ?? '' );
	$id   = absint( $post['workspace_id'] ?? 0 );
	$ws   = $id ? chkm_get_workspace( $id ) : null;
	$me   = get_current_user_id();

	if ( 'create' === $op ) {
		if ( ! current_user_can( 'chkm_create_workspace' ) ) {
			chkm_forbidden();
		}
		$source    = (string) ( $post['source'] ?? '' );
		$templates = chkm_get_workspace_templates();
		$roles     = null;
		$raw       = [ 'name' => $post['name'] ?? '' ];
		if ( 0 === strpos( $source, 'tpl:' ) && isset( $templates[ substr( $source, 4 ) ] ) ) {
			$tpl             = $templates[ substr( $source, 4 ) ];
			$raw['ws_type']  = $tpl['ws_type'];
			$raw['modules']  = $tpl['modules'];
			$raw['audience'] = $tpl['audience'];
			$roles           = $tpl['roles'];
		} else {
			$raw['ws_type'] = substr( $source, 5 ); // "type:kids".
		}
		$data = chkm_sanitize_workspace( $raw );
		if ( ! $data ) {
			wp_safe_redirect( chkm_workspaces_admin_url( [ 'action' => 'new', 'chkm_notice' => 'no_name' ] ) );
			exit;
		}
		$org_id = chkm_organizations_enabled() ? absint( $post['organization_id'] ?? 0 ) : 0;
		if ( ! $org_id || ! chkm_get_organization( $org_id ) ) {
			$org_id = chkm_default_organization_id();
		}
		$self   = chkm_self_serve_settings();
		$status = chkm_new_workspace_status( chkm_manages_all_workspaces() || chkm_is_org_admin( $org_id ), $self['enabled'], chkm_count_self_serve_workspaces( $me ), $self['limit'] );
		if ( 'off' === $status ) {
			chkm_forbidden();
		}
		if ( 'limit' === $status ) {
			wp_safe_redirect( chkm_workspaces_admin_url( [ 'action' => 'new', 'chkm_notice' => 'limit' ] ) );
			exit;
		}
		$data['organization_id'] = $org_id;
		if ( 'draft' === $status ) {
			$data['status']     = 'draft';
			$data['self_serve'] = 1;
			$data['modules']    = wp_json_encode( chkm_draft_modules( json_decode( (string) $data['modules'], true ) ) );
		}
		$new = chkm_create_workspace( $data, $roles );
		if ( $new && 'draft' === $status ) {
			chkm_set_workspace_role( (int) $new, $me, CHKM_WORKSPACE_ADMIN_ROLE );
			chkm_notify_draft_created( chkm_get_workspace( (int) $new ), chkm_workspaces_admin_url( [ 'action' => 'edit', 'workspace' => (int) $new ] ) );
		}
		chkm_workspace_redirect( (int) $new, 'settings', $new ? ( 'draft' === $status ? 'draft_created' : 'created' ) : 'error' );
	}

	if ( 'delete_template' === $op ) {
		if ( ! current_user_can( CHKM_CAP_MANAGE_WORKSPACES ) ) {
			chkm_forbidden();
		}
		chkm_delete_workspace_template( sanitize_key( $post['template'] ?? '' ) );
		chkm_workspace_redirect( 0, '', 'template_deleted' );
	}

	if ( ! $ws ) {
		wp_die( esc_html__( 'This workspace was not found.', 'checkmate-checkin' ), 404 );
	}

	switch ( $op ) {
		case 'settings':
			if ( ! chkm_can( 'edit_workspace', $id ) ) {
				chkm_forbidden();
			}
			$data = chkm_sanitize_workspace(
				[
					'name'     => $post['name'] ?? '',
					'ws_type'  => $ws->ws_type,
					'color'    => $post['color'] ?? '',
					'icon'     => $post['icon'] ?? '',
					'audience' => $post['audience'] ?? '',
					'modules'  => isset( $post['modules'] ) ? (array) $post['modules'] : [],
					'status'   => $ws->status,
				]
			);
			if ( ! $data ) {
				chkm_workspace_redirect( $id, 'settings', 'no_name' );
			}
			if ( chkm_workspace_is_draft( $ws ) ) {
				$data['modules'] = wp_json_encode( chkm_draft_modules( json_decode( (string) $data['modules'], true ) ) );
			}
			chkm_update_workspace( $id, $data );
			$to = absint( $post['organization_id'] ?? 0 );
			if ( $to && chkm_organizations_enabled() && chkm_oversees_workspace( $ws ) && in_array( $to, chkm_overseen_org_ids(), true ) ) {
				chkm_move_workspace( $id, $to );
			}
			chkm_workspace_redirect( $id, 'settings', 'saved' );
			break;

		case 'archive':
		case 'unarchive':
			if ( ! chkm_oversees_workspace( $ws ) ) {
				chkm_forbidden();
			}
			// A self-serve workspace that was never approved goes back to being a draft.
			$back = ! empty( $ws->self_serve ) && empty( $ws->approved_at ) ? 'draft' : 'active';
			chkm_update_workspace( $id, [ 'status' => 'archive' === $op ? 'archived' : $back ] );
			chkm_workspace_redirect( $id, 'settings', 'archive' === $op ? 'archived' : 'unarchived' );
			break;

		case 'approve':
			if ( ! chkm_oversees_workspace( $ws ) ) {
				chkm_forbidden();
			}
			chkm_workspace_redirect( $id, 'settings', chkm_approve_workspace( $ws ) ? 'approved' : 'error' );
			break;

		case 'delete':
			if ( ! chkm_oversees_workspace( $ws ) && ! ( chkm_workspace_is_draft( $ws ) && chkm_can( 'edit_workspace', $id ) ) ) {
				chkm_forbidden();
			}
			if ( chkm_delete_workspace( $id ) ) {
				chkm_workspace_redirect( 0, '', 'deleted' );
			}
			chkm_workspace_redirect( $id, 'settings', 'not_deleted' );
			break;

		case 'save_template':
			if ( ! current_user_can( CHKM_CAP_MANAGE_WORKSPACES ) ) {
				chkm_forbidden();
			}
			$label = trim( (string) ( $post['template_label'] ?? '' ) );
			chkm_workspace_redirect( $id, 'settings', chkm_save_workspace_template( $ws, '' !== $label ? $label : $ws->name ) ? 'template_saved' : 'error' );
			break;

		case 'add_person':
			if ( ! chkm_can( 'assign_roles', $id ) ) {
				chkm_forbidden();
			}
			$user = chkm_find_user( (string) ( $post['user'] ?? '' ) );
			if ( ! $user ) {
				chkm_workspace_redirect( $id, 'people', 'no_user' );
			}
			if ( (int) $user->ID === $me && ! chkm_manages_all_workspaces() ) {
				chkm_workspace_redirect( $id, 'people', 'not_self' );
			}
			$roles = chkm_get_workspace_roles( $id );
			$role  = sanitize_key( $post['role'] ?? '' );
			if ( ! isset( $roles[ $role ] ) || ! chkm_role_grantable( chkm_permissions_in( $id ), chkm_role_permissions( $roles[ $role ] ) ) || ! chkm_may_manage_person( $id, (int) $user->ID ) ) {
				chkm_workspace_redirect( $id, 'people', 'too_high' );
			}
			chkm_workspace_redirect( $id, 'people', chkm_set_workspace_role( $id, (int) $user->ID, $role ) ? 'person_added' : 'error' );
			break;

		case 'set_role':
		case 'remove_person':
			if ( ! chkm_can( 'assign_roles', $id ) ) {
				chkm_forbidden();
			}
			$user_id = absint( $post['user_id'] ?? 0 );
			if ( $user_id === $me && ! chkm_manages_all_workspaces() ) {
				chkm_workspace_redirect( $id, 'people', 'not_self' );
			}
			if ( ! chkm_may_manage_person( $id, $user_id ) ) {
				chkm_workspace_redirect( $id, 'people', 'too_high' );
			}
			if ( 'remove_person' === $op ) {
				chkm_remove_workspace_person( $id, $user_id );
				chkm_workspace_redirect( $id, 'people', 'person_removed' );
			}
			$roles = chkm_get_workspace_roles( $id );
			$role  = sanitize_key( $post['role'] ?? '' );
			if ( ! isset( $roles[ $role ] ) || ! chkm_role_grantable( chkm_permissions_in( $id ), chkm_role_permissions( $roles[ $role ] ) ) ) {
				chkm_workspace_redirect( $id, 'people', 'too_high' );
			}
			chkm_workspace_redirect( $id, 'people', chkm_set_workspace_role( $id, $user_id, $role ) ? 'role_set' : 'error' );
			break;

		case 'save_roles':
			if ( ! chkm_can( 'edit_workspace', $id ) ) {
				chkm_forbidden();
			}
			$perms  = isset( $post['perms'] ) && is_array( $post['perms'] ) ? $post['perms'] : [];
			$labels = isset( $post['labels'] ) && is_array( $post['labels'] ) ? $post['labels'] : [];
			$mine   = chkm_permissions_in( $id );
			foreach ( chkm_get_workspace_roles( $id ) as $key => $role ) {
				if ( CHKM_WORKSPACE_ADMIN_ROLE === $key ) {
					continue;
				}
				$label = trim( (string) ( $labels[ $key ] ?? '' ) );
				$next  = chkm_role_edit_result( (array) $role->permissions, chkm_sanitize_permissions( $perms[ $key ] ?? [] ), $mine );
				chkm_save_workspace_role( $id, $key, '' !== $label ? $label : $role->label, $next );
			}
			chkm_workspace_redirect( $id, 'roles', 'roles_saved' );
			break;

		case 'add_role':
			if ( ! chkm_can( 'edit_workspace', $id ) ) {
				chkm_forbidden();
			}
			$label = trim( wp_strip_all_tags( (string) ( $post['label'] ?? '' ) ) );
			$roles = chkm_get_workspace_roles( $id );
			if ( '' === $label ) {
				chkm_workspace_redirect( $id, 'roles', 'no_name' );
			}
			$copy = $roles[ sanitize_key( $post['copy_from'] ?? '' ) ] ?? null;
			$key  = chkm_new_role_key( $label, array_keys( $roles ) );
			$start = $copy ? array_values( array_intersect( chkm_role_permissions( $copy ), chkm_permissions_in( $id ) ) ) : [];
			chkm_save_workspace_role( $id, $key, $label, $start, count( $roles ) );
			chkm_workspace_redirect( $id, 'roles', 'role_added' );
			break;

		case 'delete_role':
			if ( ! chkm_can( 'edit_workspace', $id ) ) {
				chkm_forbidden();
			}
			chkm_workspace_redirect( $id, 'roles', chkm_delete_workspace_role( $id, sanitize_key( $post['role'] ?? '' ) ) ? 'role_deleted' : 'role_not_deleted' );
			break;
	}
	wp_die( esc_html__( 'Unknown request.', 'checkmate-checkin' ), 400 );
}

// ---------------------------------------------------------------------------
// Screens
// ---------------------------------------------------------------------------

/** Notice text for a chkm_notice flag. */
function chkm_workspaces_notice( $notice ) {
	$messages = [
		'created'          => [ 'success', __( 'Workspace created with its default roles. Add people under People, and activities under Activities.', 'checkmate-checkin' ) ],
		'draft_created'    => [ 'success', __( 'Draft workspace created, and you are its Workspace admin. Only signed-in people can open it, and kids check-in features stay off, until it is approved. The approvers were told by email.', 'checkmate-checkin' ) ],
		'approved'         => [ 'success', __( 'Workspace approved. It is live now.', 'checkmate-checkin' ) ],
		'limit'            => [ 'error', __( 'You have reached the most workspaces you can start yourself. Archive one, or ask a CheckMate Manager.', 'checkmate-checkin' ) ],
		'too_high'         => [ 'error', __( 'That role holds permissions you do not have, so you cannot hand it out or change it.', 'checkmate-checkin' ) ],
		'saved'            => [ 'success', __( 'Workspace saved.', 'checkmate-checkin' ) ],
		'archived'         => [ 'success', __( 'Workspace archived. Its links stop working until it is made active again.', 'checkmate-checkin' ) ],
		'unarchived'       => [ 'success', __( 'Workspace is active again.', 'checkmate-checkin' ) ],
		'deleted'          => [ 'success', __( 'Workspace deleted.', 'checkmate-checkin' ) ],
		'not_deleted'      => [ 'error', __( 'This workspace has activities, so it was kept. Archive it instead.', 'checkmate-checkin' ) ],
		'template_saved'   => [ 'success', __( 'Saved as a template. It is offered when adding a workspace.', 'checkmate-checkin' ) ],
		'template_deleted' => [ 'success', __( 'Template deleted.', 'checkmate-checkin' ) ],
		'no_name'          => [ 'error', __( 'Give it a name.', 'checkmate-checkin' ) ],
		'no_user'          => [ 'error', __( 'No account has that username or email. The person needs an account first.', 'checkmate-checkin' ) ],
		'not_self'         => [ 'error', __( 'You cannot change your own role. Ask another workspace admin or a CheckMate Manager.', 'checkmate-checkin' ) ],
		'person_added'     => [ 'success', __( 'Person added.', 'checkmate-checkin' ) ],
		'person_removed'   => [ 'success', __( 'Person removed from this workspace.', 'checkmate-checkin' ) ],
		'role_set'         => [ 'success', __( 'Role changed.', 'checkmate-checkin' ) ],
		'roles_saved'      => [ 'success', __( 'Roles saved.', 'checkmate-checkin' ) ],
		'role_added'       => [ 'success', __( 'Role added. Tick its permissions below and save.', 'checkmate-checkin' ) ],
		'role_deleted'     => [ 'success', __( 'Role deleted.', 'checkmate-checkin' ) ],
		'role_not_deleted' => [ 'error', __( 'Default roles, and roles people still hold, cannot be deleted.', 'checkmate-checkin' ) ],
		'error'            => [ 'error', __( 'That could not be saved.', 'checkmate-checkin' ) ],
	];
	if ( isset( $messages[ $notice ] ) ) {
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $notice ][0] ), esc_html( $messages[ $notice ][1] ) );
	}
}

/**
 * The hidden fields every workspace form carries.
 *
 * @param string $op           Operation.
 * @param int    $workspace_id Workspace id.
 */
function chkm_workspace_form_fields( $op, $workspace_id = 0 ) {
	?>
	<input type="hidden" name="action" value="chkm_workspace">
	<input type="hidden" name="op" value="<?php echo esc_attr( $op ); ?>">
	<input type="hidden" name="workspace_id" value="<?php echo esc_attr( (string) $workspace_id ); ?>">
	<?php
	wp_nonce_field( 'chkm_workspace' );
}

/** The workspaces screen: the list, the add form, or one workspace. */
function chkm_render_workspaces_page() {
	if ( ! current_user_can( 'chkm_admin_area' ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only routing and flags.
	$action = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';
	$notice = isset( $_GET['chkm_notice'] ) ? sanitize_key( $_GET['chkm_notice'] ) : '';
	$id     = isset( $_GET['workspace'] ) ? absint( $_GET['workspace'] ) : 0;
	$tab    = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$visible = chkm_workspace_ids_where( chkm_admin_area_permissions() );

	echo '<div class="wrap chkm-workspaces">';
	if ( 'new' === $action && current_user_can( 'chkm_create_workspace' ) ) {
		chkm_workspaces_notice( $notice );
		chkm_render_workspace_new();
	} elseif ( 'edit' === $action && $id && in_array( $id, $visible, true ) ) {
		chkm_render_workspace_edit( chkm_get_workspace( $id ), $tab, $notice );
	} else {
		chkm_render_workspaces_list( $visible, $notice );
	}
	echo '</div>';
}

/**
 * The workspaces the current user manages something in.
 *
 * @param int[]  $ids    Workspace ids to show.
 * @param string $notice Notice flag.
 */
function chkm_render_workspaces_list( array $ids, $notice ) {
	$spaces    = chkm_get_workspaces( [ 'ids' => $ids ] );
	$manager   = current_user_can( CHKM_CAP_MANAGE_WORKSPACES );
	$templates = $manager ? chkm_get_workspace_templates() : [];
	$orgs_on   = chkm_organizations_enabled();
	$org_names = $orgs_on ? wp_list_pluck( chkm_get_organizations(), 'name', 'id' ) : [];
	?>
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Workspaces', 'checkmate-checkin' ); ?></h1>
	<?php if ( current_user_can( 'chkm_create_workspace' ) ) : ?>
		<a href="<?php echo esc_url( chkm_workspaces_admin_url( [ 'action' => 'new' ] ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add workspace', 'checkmate-checkin' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">
	<?php chkm_workspaces_notice( $notice ); ?>
	<p class="description"><?php esc_html_e( 'Each workspace is one program, such as Sunday school check-in, VBS registration or a volunteer team, with its own activities, links, staff and roles. Households are shared by every workspace.', 'checkmate-checkin' ); ?></p>
	<?php if ( ! $spaces ) : ?>
		<p><?php echo $manager ? esc_html__( 'No workspaces yet. Add one to start.', 'checkmate-checkin' ) : esc_html__( 'You do not manage any workspace yet.', 'checkmate-checkin' ); ?></p>
	<?php else : ?>
		<div class="chkm-ws-grid">
			<?php foreach ( $spaces as $space ) : ?>
				<?php
				$role_key = '';
				foreach ( chkm_get_workspace_people( $space->id ) as $person ) {
					if ( (int) $person->user_id === get_current_user_id() ) {
						$role_key = $person->role_key;
					}
				}
				$roles = chkm_get_workspace_roles( $space->id );
				?>
				<a class="chkm-ws-card <?php echo 'active' !== $space->status ? 'chkm-ws-' . esc_attr( $space->status ) : ''; ?>" href="<?php echo esc_url( chkm_workspaces_admin_url( [ 'action' => 'edit', 'workspace' => $space->id ] ) ); ?>" style="border-top-color:<?php echo esc_attr( chkm_sanitize_color( $space->color ) ); ?>">
					<span class="chkm-ws-card-title"><?php chkm_render_workspace_badge( $space ); ?></span>
					<?php if ( $orgs_on ) : ?>
						<span class="chkm-ws-card-meta"><?php echo esc_html( $org_names[ $space->organization_id ] ?? '' ); ?></span>
					<?php endif; ?>
					<span class="chkm-ws-card-meta"><?php echo esc_html( chkm_workspace_type_label( $space->ws_type ) ); ?> · <?php echo esc_html( chkm_workspace_audiences()[ $space->audience ] ?? $space->audience ); ?></span>
					<span class="chkm-ws-card-meta">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: number of activities, 2: number of people */
								__( '%1$d activities · %2$d people', 'checkmate-checkin' ),
								chkm_count_workspace_events( $space->id ),
								count( chkm_get_workspace_people( $space->id ) )
							)
						);
						?>
					</span>
					<span class="chkm-ws-card-meta">
						<?php
						if ( '' !== $role_key && isset( $roles[ $role_key ] ) ) {
							/* translators: %s: workspace role */
							echo esc_html( sprintf( __( 'Your role: %s', 'checkmate-checkin' ), $roles[ $role_key ]->label ) );
						} elseif ( $manager ) {
							esc_html_e( 'You manage every workspace', 'checkmate-checkin' );
						} elseif ( chkm_is_org_admin( (int) $space->organization_id ) ) {
							esc_html_e( 'You run its organization', 'checkmate-checkin' );
						}
						if ( 'archived' === $space->status ) {
							echo ' · ' . esc_html__( 'Archived', 'checkmate-checkin' );
						}
						if ( 'draft' === $space->status ) {
							echo ' · <strong>' . esc_html__( 'Draft, waiting for approval', 'checkmate-checkin' ) . '</strong>';
						}
						?>
					</span>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if ( $templates ) : ?>
		<h2><?php esc_html_e( 'Saved templates', 'checkmate-checkin' ); ?></h2>
		<table class="widefat striped chkm-narrow-table">
			<thead><tr>
				<th><?php esc_html_e( 'Template', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Based on', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Roles', 'checkmate-checkin' ); ?></th>
				<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'checkmate-checkin' ); ?></span></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $templates as $tid => $tpl ) : ?>
				<tr>
					<td><?php echo esc_html( $tpl['label'] ); ?></td>
					<td><?php echo esc_html( chkm_workspace_type_label( $tpl['ws_type'] ) ); ?></td>
					<td><?php echo esc_html( implode( ', ', wp_list_pluck( $tpl['roles'], 'label' ) ) ); ?></td>
					<td>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php chkm_workspace_form_fields( 'delete_template' ); ?>
							<input type="hidden" name="template" value="<?php echo esc_attr( $tid ); ?>">
							<button type="submit" class="button-link button-link-delete" onclick="return window.confirm(this.getAttribute('data-confirm'));" data-confirm="<?php esc_attr_e( 'Delete this template? Workspaces made from it are not changed.', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Delete', 'checkmate-checkin' ); ?></button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
	<?php
}

/**
 * Icon and color fields.
 *
 * @param string $icon  Current icon.
 * @param string $color Current color.
 */
function chkm_render_workspace_look_fields( $icon, $color ) {
	?>
	<tr>
		<th scope="row"><label for="chkm-ws-color"><?php esc_html_e( 'Color', 'checkmate-checkin' ); ?></label></th>
		<td><input type="color" id="chkm-ws-color" name="color" value="<?php echo esc_attr( chkm_sanitize_color( $color ) ); ?>"></td>
	</tr>
	<tr>
		<th scope="row"><?php esc_html_e( 'Icon', 'checkmate-checkin' ); ?></th>
		<td>
			<fieldset class="chkm-icon-choices">
				<?php foreach ( chkm_workspace_icons() as $choice ) : ?>
					<label title="<?php echo esc_attr( $choice ); ?>">
						<input type="radio" name="icon" value="<?php echo esc_attr( $choice ); ?>" <?php checked( $icon, $choice ); ?>>
						<span class="dashicons dashicons-<?php echo esc_attr( $choice ); ?>" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php echo esc_html( $choice ); ?></span>
					</label>
				<?php endforeach; ?>
			</fieldset>
		</td>
	</tr>
	<?php
}

/** Add a workspace: name, starting template, look. */
function chkm_render_workspace_new() {
	$types     = chkm_workspace_types();
	$templates = chkm_get_workspace_templates();
	$modules   = chkm_workspace_modules();
	$overseen  = chkm_overseen_org_ids();
	$self      = chkm_self_serve_settings();
	$orgs      = chkm_organizations_enabled() ? chkm_creatable_orgs() : [];
	?>
	<h1><?php esc_html_e( 'Add workspace', 'checkmate-checkin' ); ?></h1>
	<p><a href="<?php echo esc_url( chkm_workspaces_admin_url() ); ?>">&larr; <?php esc_html_e( 'All workspaces', 'checkmate-checkin' ); ?></a></p>
	<?php if ( ! chkm_manages_all_workspaces() && $self['enabled'] ) : ?>
		<div class="notice notice-info inline"><p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: most self-serve workspaces per person */
					__( 'A workspace you start yourself is a draft until it is approved: only signed-in people can open it, it is left off the public check-in page, and kids check-in features (secure pickup, rooms, labels) stay off. You can start up to %d.', 'checkmate-checkin' ),
					$self['limit']
				)
			);
			if ( $overseen ) {
				echo ' ' . esc_html__( 'Workspaces in an organization you run go live at once.', 'checkmate-checkin' );
			}
			?>
		</p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php chkm_workspace_form_fields( 'create' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="chkm-ws-name"><?php esc_html_e( 'Name', 'checkmate-checkin' ); ?></label></th>
				<td><input type="text" id="chkm-ws-name" name="name" class="regular-text" required placeholder="<?php esc_attr_e( 'Sunday school', 'checkmate-checkin' ); ?>"></td>
			</tr>
			<?php if ( $orgs ) : ?>
				<tr>
					<th scope="row"><label for="chkm-ws-org"><?php esc_html_e( 'Organization', 'checkmate-checkin' ); ?></label></th>
					<td>
						<select id="chkm-ws-org" name="organization_id">
							<?php foreach ( $orgs as $org ) : ?>
								<option value="<?php echo esc_attr( (string) $org->id ); ?>">
									<?php
									echo esc_html( $org->name );
									if ( ! in_array( (int) $org->id, $overseen, true ) ) {
										echo ' ' . esc_html__( '(draft, needs approval)', 'checkmate-checkin' );
									}
									?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
			<?php endif; ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Start from', 'checkmate-checkin' ); ?></th>
				<td>
					<fieldset>
						<?php $first = true; ?>
						<?php foreach ( $types as $key => $type ) : ?>
							<label class="chkm-preset">
								<input type="radio" name="source" value="<?php echo esc_attr( 'type:' . $key ); ?>" <?php checked( $first ); ?>>
								<strong><?php echo esc_html( $type['label'] ); ?></strong>
								<span class="description">
									<?php
									$on = [];
									foreach ( $type['modules'] as $module ) {
										$on[] = $modules[ $module ]['label'];
									}
									/* translators: 1: examples, 2: modules switched on */
									echo esc_html( sprintf( __( '%1$s. Starts with: %2$s.', 'checkmate-checkin' ), $type['example'], implode( ', ', $on ) ) );
									?>
								</span>
							</label>
							<?php $first = false; ?>
						<?php endforeach; ?>
						<?php foreach ( $templates as $tid => $tpl ) : ?>
							<label class="chkm-preset">
								<input type="radio" name="source" value="<?php echo esc_attr( 'tpl:' . $tid ); ?>">
								<strong><?php echo esc_html( $tpl['label'] ); ?></strong>
								<span class="description">
									<?php
									/* translators: %s: workspace type */
									echo esc_html( sprintf( __( 'Saved template, based on %s, with its own roles.', 'checkmate-checkin' ), chkm_workspace_type_label( $tpl['ws_type'] ) ) );
									?>
								</span>
							</label>
						<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'This only sets the starting modules, audience and roles. You can change any of them afterwards.', 'checkmate-checkin' ); ?></p>
				</td>
			</tr>
		</table>
		<p class="description"><?php esc_html_e( 'The workspace starts with the color and icon of its type; change them under Settings.', 'checkmate-checkin' ); ?></p>
		<?php submit_button( __( 'Create workspace', 'checkmate-checkin' ) ); ?>
	</form>
	<?php
}

/**
 * One workspace with its tabs.
 *
 * @param object $ws     Workspace row.
 * @param string $tab    Requested tab.
 * @param string $notice Notice flag.
 */
function chkm_render_workspace_edit( $ws, $tab, $notice ) {
	$tabs = [];
	if ( chkm_can( 'edit_workspace', $ws->id ) ) {
		$tabs['settings'] = __( 'Settings', 'checkmate-checkin' );
	}
	if ( chkm_can( 'assign_roles', $ws->id ) ) {
		$tabs['people'] = __( 'People', 'checkmate-checkin' );
	}
	if ( chkm_can( 'edit_workspace', $ws->id ) ) {
		$tabs['roles'] = __( 'Roles', 'checkmate-checkin' );
	}
	if ( chkm_can( 'edit_workspace', $ws->id ) || chkm_can( 'assign_roles', $ws->id ) ) {
		$tabs['log'] = __( 'Log', 'checkmate-checkin' );
	}
	if ( ! isset( $tabs[ $tab ] ) ) {
		$tab = (string) key( $tabs );
	}
	?>
	<h1><?php chkm_render_workspace_badge( $ws ); ?></h1>
	<p>
		<a href="<?php echo esc_url( chkm_workspaces_admin_url() ); ?>">&larr; <?php esc_html_e( 'All workspaces', 'checkmate-checkin' ); ?></a>
		<?php if ( chkm_can( 'manage_activities', $ws->id ) || chkm_can( 'manage_registrations', $ws->id ) ) : ?>
			· <a href="<?php echo esc_url( chkm_events_admin_url( [ 'workspace' => $ws->id ] ) ); ?>">
				<?php
				/* translators: %d: number of activities */
				echo esc_html( sprintf( __( 'Activities (%d)', 'checkmate-checkin' ), chkm_count_workspace_events( $ws->id ) ) );
				?>
			</a>
		<?php endif; ?>
	</p>
	<?php if ( 'archived' === $ws->status ) : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'This workspace is archived: its check-in and sign-up links do not work.', 'checkmate-checkin' ); ?></p></div>
	<?php endif; ?>
	<?php if ( chkm_workspace_is_draft( $ws ) ) : ?>
		<div class="notice notice-warning inline chkm-draft-banner">
			<p>
				<strong><?php esc_html_e( 'Draft, waiting for approval.', 'checkmate-checkin' ); ?></strong>
				<?php
				$creator = $ws->created_by ? get_userdata( (int) $ws->created_by ) : null;
				if ( $creator ) {
					/* translators: %s: person */
					echo esc_html( sprintf( __( 'Started by %s.', 'checkmate-checkin' ), $creator->display_name ) ) . ' ';
				}
				esc_html_e( 'Only signed-in people can open its links, it is left off the public check-in page, and kids check-in features stay off until it is approved.', 'checkmate-checkin' );
				?>
			</p>
			<?php if ( chkm_oversees_workspace( $ws ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php chkm_workspace_form_fields( 'approve', (int) $ws->id ); ?>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Approve and make live', 'checkmate-checkin' ); ?></button></p>
				</form>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<?php chkm_workspaces_notice( $notice ); ?>
	<?php if ( $tabs ) : ?>
		<nav class="nav-tab-wrapper">
			<?php foreach ( $tabs as $key => $label ) : ?>
				<a class="nav-tab <?php echo $key === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( chkm_workspaces_admin_url( [ 'action' => 'edit', 'workspace' => $ws->id, 'tab' => $key ] ) ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
	<?php
	switch ( $tab ) {
		case 'settings':
			chkm_render_workspace_settings_tab( $ws );
			break;
		case 'people':
			chkm_render_workspace_people_tab( $ws );
			break;
		case 'roles':
			chkm_render_workspace_roles_tab( $ws );
			break;
		case 'log':
			chkm_render_workspace_log_tab( $ws );
			break;
		default:
			echo '<p>' . esc_html__( 'Open Activities to manage this workspace\'s activities and registrations.', 'checkmate-checkin' ) . '</p>';
	}
}

/**
 * Settings tab: name, look, audience, modules; archive, delete, save as template.
 *
 * @param object $ws Workspace row.
 */
function chkm_render_workspace_settings_tab( $ws ) {
	$on       = chkm_workspace_module_list( $ws );
	$manager  = current_user_can( CHKM_CAP_MANAGE_WORKSPACES );
	$oversees = chkm_oversees_workspace( $ws );
	$draft    = chkm_workspace_is_draft( $ws );
	$org      = chkm_get_organization( (int) $ws->organization_id );
	$movable  = chkm_organizations_enabled() && $oversees ? array_values(
		array_filter(
			chkm_get_organizations(),
			function ( $row ) {
				return in_array( (int) $row->id, chkm_overseen_org_ids(), true );
			}
		)
	) : [];
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php chkm_workspace_form_fields( 'settings', (int) $ws->id ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="chkm-ws-name"><?php esc_html_e( 'Name', 'checkmate-checkin' ); ?></label></th>
				<td><input type="text" id="chkm-ws-name" name="name" class="regular-text" required value="<?php echo esc_attr( $ws->name ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Type', 'checkmate-checkin' ); ?></th>
				<td><?php echo esc_html( chkm_workspace_type_label( $ws->ws_type ) ); ?>
				<p class="description"><?php esc_html_e( 'The type only set the starting modules and roles; change them here and under Roles.', 'checkmate-checkin' ); ?></p></td>
			</tr>
			<?php if ( chkm_organizations_enabled() ) : ?>
				<tr>
					<th scope="row"><label for="chkm-ws-org"><?php esc_html_e( 'Organization', 'checkmate-checkin' ); ?></label></th>
					<td>
						<?php if ( count( $movable ) > 1 ) : ?>
							<select id="chkm-ws-org" name="organization_id">
								<?php foreach ( $movable as $row ) : ?>
									<option value="<?php echo esc_attr( (string) $row->id ); ?>" <?php selected( (int) $ws->organization_id, (int) $row->id ); ?>><?php echo esc_html( $row->name ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php else : ?>
							<?php echo esc_html( $org ? $org->name : '' ); ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endif; ?>
			<?php chkm_render_workspace_look_fields( $ws->icon, $ws->color ); ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Who can use its links', 'checkmate-checkin' ); ?></th>
				<td>
					<fieldset>
						<?php foreach ( chkm_workspace_audiences() as $key => $label ) : ?>
							<label class="chkm-preset"><input type="radio" name="audience" value="<?php echo esc_attr( $key ); ?>" <?php checked( $ws->audience, $key ); ?>> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Anyone: guests can check in and sign up where an activity allows guests. Signed-in members: people must sign in first. Invited only: people must hold a role in this workspace that lets them register and check in their household.', 'checkmate-checkin' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Modules', 'checkmate-checkin' ); ?></th>
				<td>
					<fieldset>
						<?php foreach ( chkm_workspace_modules() as $key => $module ) : ?>
							<label class="chkm-preset">
								<?php $locked = $draft && in_array( $key, chkm_kids_modules(), true ); ?>
								<input type="checkbox" name="modules[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $on, true ) ); ?> <?php disabled( $locked ); ?>>
								<strong><?php echo esc_html( $module['label'] ); ?></strong>
								<?php if ( $locked ) : ?>
									<em><?php esc_html_e( '(after approval)', 'checkmate-checkin' ); ?></em>
								<?php elseif ( ! $module['available'] ) : ?>
									<em><?php esc_html_e( '(coming in a later update)', 'checkmate-checkin' ); ?></em>
								<?php endif; ?>
								<span class="description"><?php echo esc_html( $module['description'] ); ?></span>
							</label>
						<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Switching Registration, Check-in or Secure pickup off turns it off on every activity in this workspace.', 'checkmate-checkin' ); ?></p>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Save workspace', 'checkmate-checkin' ) ); ?>
	</form>

	<?php if ( $manager ) : ?>
		<h2><?php esc_html_e( 'Save as a template', 'checkmate-checkin' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
			<?php chkm_workspace_form_fields( 'save_template', (int) $ws->id ); ?>
			<label for="chkm-tpl-label" class="screen-reader-text"><?php esc_html_e( 'Template name', 'checkmate-checkin' ); ?></label>
			<input type="text" id="chkm-tpl-label" name="template_label" class="regular-text" value="<?php echo esc_attr( $ws->name ); ?>">
			<button type="submit" class="button"><?php esc_html_e( 'Save as template', 'checkmate-checkin' ); ?></button>
			<p class="description"><?php esc_html_e( 'Keeps this workspace\'s modules, audience and roles, so new workspaces can start from them.', 'checkmate-checkin' ); ?></p>
		</form>
	<?php endif; ?>

	<?php if ( $oversees || ( $draft && chkm_can( 'edit_workspace', (int) $ws->id ) ) ) : ?>
		<h2><?php echo $oversees ? esc_html__( 'Archive or delete', 'checkmate-checkin' ) : esc_html__( 'Delete this draft', 'checkmate-checkin' ); ?></h2>
		<?php if ( $oversees ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
				<?php chkm_workspace_form_fields( 'archived' === $ws->status ? 'unarchive' : 'archive', (int) $ws->id ); ?>
				<button type="submit" class="button"><?php echo 'archived' === $ws->status ? esc_html__( 'Make active again', 'checkmate-checkin' ) : esc_html__( 'Archive workspace', 'checkmate-checkin' ); ?></button>
			</form>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
			<?php chkm_workspace_form_fields( 'delete', (int) $ws->id ); ?>
			<button type="submit" class="button button-link-delete" onclick="return window.confirm(this.getAttribute('data-confirm'));" data-confirm="<?php esc_attr_e( 'Delete this workspace with its roles and people list?', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Delete workspace', 'checkmate-checkin' ); ?></button>
			<span class="description"><?php esc_html_e( 'Only workspaces with no activities can be deleted.', 'checkmate-checkin' ); ?></span>
		</form>
	<?php endif; ?>
	<?php
}

/**
 * A role dropdown.
 *
 * @param array<string, object> $roles   The workspace's roles.
 * @param string                $current Selected role key.
 * @param string                $attrs   Extra attributes (already escaped).
 */
function chkm_render_role_select( array $roles, $current, $attrs = '' ) {
	echo '<select name="role" ' . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attribute strings from callers.
	foreach ( $roles as $key => $role ) {
		printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $key ), selected( $current, $key, false ), esc_html( $role->label ) );
	}
	echo '</select>';
}

/**
 * People tab: who holds which role, add a person, change or remove a role.
 *
 * @param object $ws Workspace row.
 */
function chkm_render_workspace_people_tab( $ws ) {
	$all    = chkm_get_workspace_roles( $ws->id );
	$held   = chkm_permissions_in( $ws->id );
	$roles  = array_filter(
		$all,
		function ( $role ) use ( $held ) {
			return chkm_role_grantable( $held, chkm_role_permissions( $role ) );
		}
	);
	$people = chkm_get_workspace_people( $ws->id );
	$me     = get_current_user_id();
	$self   = chkm_manages_all_workspaces();
	?>
	<h2><?php esc_html_e( 'Add a person', 'checkmate-checkin' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
		<?php chkm_workspace_form_fields( 'add_person', (int) $ws->id ); ?>
		<label for="chkm-person"><?php esc_html_e( 'Username or email', 'checkmate-checkin' ); ?></label>
		<input type="text" id="chkm-person" name="user" class="regular-text" required autocomplete="off">
		<?php chkm_render_role_select( $roles, 'member', 'aria-label="' . esc_attr__( 'Role', 'checkmate-checkin' ) . '"' ); ?>
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Add', 'checkmate-checkin' ); ?></button>
		<?php if ( count( $roles ) < count( $all ) ) : ?>
			<p class="description"><?php esc_html_e( 'You can hand out only roles whose permissions you hold yourself.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'The person needs a site account. Inviting people by email or text comes with the new sign-in screens.', 'checkmate-checkin' ); ?></p>
	</form>

	<h2><?php esc_html_e( 'People in this workspace', 'checkmate-checkin' ); ?></h2>
	<?php if ( ! $people ) : ?>
		<p><?php esc_html_e( 'No one has a role here yet. Administrators and CheckMate Managers can always manage every workspace.', 'checkmate-checkin' ); ?></p>
		<?php return; ?>
	<?php endif; ?>
	<table class="widefat striped chkm-narrow-table">
		<thead><tr>
			<th><?php esc_html_e( 'Person', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Role', 'checkmate-checkin' ); ?></th>
			<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'checkmate-checkin' ); ?></span></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $people as $person ) : ?>
			<?php
			$form_id = 'chkm-person-' . (int) $person->user_id;
			$is_me   = (int) $person->user_id === $me && ! $self;
			$locked  = $is_me || ! isset( $roles[ $person->role_key ] );
			?>
			<tr>
				<td><strong><?php echo esc_html( $person->display_name ); ?></strong><br><span class="description"><?php echo esc_html( $person->user_login . ' · ' . $person->user_email ); ?></span></td>
				<td>
					<?php if ( $locked ) : ?>
						<?php echo esc_html( isset( $all[ $person->role_key ] ) ? $all[ $person->role_key ]->label : $person->role_key ); ?>
						<br><span class="description"><?php echo $is_me ? esc_html__( 'Your own role', 'checkmate-checkin' ) : esc_html__( 'Holds more than you can grant', 'checkmate-checkin' ); ?></span>
					<?php else : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="<?php echo esc_attr( $form_id ); ?>" class="chkm-inline-form">
							<?php chkm_workspace_form_fields( 'set_role', (int) $ws->id ); ?>
							<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $person->user_id ); ?>">
							<?php chkm_render_role_select( $roles, $person->role_key, 'aria-label="' . esc_attr__( 'Role', 'checkmate-checkin' ) . '"' ); ?>
							<button type="submit" class="button"><?php esc_html_e( 'Change', 'checkmate-checkin' ); ?></button>
						</form>
					<?php endif; ?>
				</td>
				<td>
					<?php if ( ! $locked ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php chkm_workspace_form_fields( 'remove_person', (int) $ws->id ); ?>
							<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $person->user_id ); ?>">
							<button type="submit" class="button-link button-link-delete" onclick="return window.confirm(this.getAttribute('data-confirm'));" data-confirm="<?php esc_attr_e( 'Remove this person from the workspace? Their account and household stay.', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></button>
						</form>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/**
 * Roles tab: the permission grid, add a custom role, delete one.
 *
 * @param object $ws Workspace row.
 */
function chkm_render_workspace_roles_tab( $ws ) {
	$roles = chkm_get_workspace_roles( $ws->id );
	$perms = chkm_workspace_permissions();
	$mine  = chkm_permissions_in( $ws->id );
	$held  = [];
	foreach ( chkm_get_workspace_people( $ws->id ) as $person ) {
		$held[ $person->role_key ] = ( $held[ $person->role_key ] ?? 0 ) + 1;
	}
	?>
	<p class="description"><?php esc_html_e( 'A role is a bundle of permissions. Tick what each role can do in this workspace. The server checks these on every request; the app only hides what a person cannot use.', 'checkmate-checkin' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php chkm_workspace_form_fields( 'save_roles', (int) $ws->id ); ?>
		<div class="chkm-grid-scroll">
		<table class="widefat striped chkm-role-grid">
			<thead><tr>
				<th><?php esc_html_e( 'Permission', 'checkmate-checkin' ); ?></th>
				<?php foreach ( $roles as $key => $role ) : ?>
					<th>
						<?php if ( CHKM_WORKSPACE_ADMIN_ROLE === $key ) : ?>
							<?php echo esc_html( $role->label ); ?>
						<?php else : ?>
							<label class="screen-reader-text" for="chkm-role-label-<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Role name', 'checkmate-checkin' ); ?></label>
							<input type="text" id="chkm-role-label-<?php echo esc_attr( $key ); ?>" name="labels[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $role->label ); ?>" class="chkm-role-label">
						<?php endif; ?>
						<br><span class="description">
							<?php
							/* translators: %d: number of people */
							echo esc_html( sprintf( _n( '%d person', '%d people', $held[ $key ] ?? 0, 'checkmate-checkin' ), $held[ $key ] ?? 0 ) );
							?>
						</span>
					</th>
				<?php endforeach; ?>
			</tr></thead>
			<tbody>
			<?php foreach ( $perms as $perm => $label ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( $label ); ?></th>
					<?php foreach ( $roles as $key => $role ) : ?>
						<td class="chkm-grid-cell">
							<input type="checkbox" aria-label="<?php echo esc_attr( $role->label . ': ' . $label ); ?>" name="perms[<?php echo esc_attr( $key ); ?>][]" value="<?php echo esc_attr( $perm ); ?>" <?php checked( in_array( $perm, $role->permissions, true ) ); ?> <?php disabled( CHKM_WORKSPACE_ADMIN_ROLE === $key || ! in_array( $perm, $mine, true ) ); ?>>
						</td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<p class="description"><?php esc_html_e( 'Workspace admin always holds every permission, so a workspace can never be left without someone who can manage it. You can tick or untick only permissions you hold yourself.', 'checkmate-checkin' ); ?></p>
		<?php submit_button( __( 'Save roles', 'checkmate-checkin' ) ); ?>
	</form>

	<h2><?php esc_html_e( 'Add a role', 'checkmate-checkin' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
		<?php chkm_workspace_form_fields( 'add_role', (int) $ws->id ); ?>
		<label for="chkm-new-role"><?php esc_html_e( 'Name', 'checkmate-checkin' ); ?></label>
		<input type="text" id="chkm-new-role" name="label" required placeholder="<?php esc_attr_e( 'Nursery lead', 'checkmate-checkin' ); ?>">
		<label for="chkm-copy-role"><?php esc_html_e( 'Start with the permissions of', 'checkmate-checkin' ); ?></label>
		<select id="chkm-copy-role" name="copy_from">
			<option value=""><?php esc_html_e( 'None', 'checkmate-checkin' ); ?></option>
			<?php foreach ( $roles as $key => $role ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $role->label ); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="submit" class="button"><?php esc_html_e( 'Add role', 'checkmate-checkin' ); ?></button>
	</form>

	<?php
	$custom = array_filter(
		$roles,
		function ( $role ) {
			return $role->is_custom;
		}
	);
	?>
	<?php if ( $custom ) : ?>
		<h2><?php esc_html_e( 'Delete a role', 'checkmate-checkin' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
			<?php chkm_workspace_form_fields( 'delete_role', (int) $ws->id ); ?>
			<?php chkm_render_role_select( $custom, '', 'aria-label="' . esc_attr__( 'Role', 'checkmate-checkin' ) . '"' ); ?>
			<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete role', 'checkmate-checkin' ); ?></button>
			<span class="description"><?php esc_html_e( 'Only custom roles that nobody holds can be deleted.', 'checkmate-checkin' ); ?></span>
		</form>
	<?php endif; ?>
	<?php
}

/**
 * A log entry in words.
 *
 * @param object                $row   Log row.
 * @param array<string, object> $roles The workspace's roles.
 * @return string
 */
function chkm_describe_log_entry( $row, array $roles ) {
	$d     = json_decode( (string) $row->details, true );
	$d     = is_array( $d ) ? $d : [];
	$role  = function ( $key ) use ( $roles ) {
		return isset( $roles[ $key ] ) ? $roles[ $key ]->label : (string) $key;
	};
	$who   = '';
	if ( 'user' === $row->object_type ) {
		$user = get_userdata( (int) $row->object_id );
		$who  = $user ? $user->display_name : '#' . (int) $row->object_id;
	}
	$perms = chkm_workspace_permissions();
	$names = function ( $keys ) use ( $perms ) {
		$out = [];
		foreach ( (array) $keys as $key ) {
			$out[] = $perms[ $key ] ?? $key;
		}
		return implode( '; ', $out );
	};
	switch ( $row->action ) {
		case 'workspace_created':
			return __( 'Created the workspace.', 'checkmate-checkin' );
		case 'workspace_updated':
			/* translators: %s: changed fields */
			return sprintf( __( 'Changed %s.', 'checkmate-checkin' ), implode( ', ', array_keys( $d ) ) );
		case 'workspace_key_regenerated':
			return __( 'Made a new workspace link.', 'checkmate-checkin' );
		case 'role_granted':
			return '' !== ( $d['from'] ?? '' )
				/* translators: 1: person, 2: old role, 3: new role */
				? sprintf( __( 'Changed %1$s from %2$s to %3$s.', 'checkmate-checkin' ), $who, $role( $d['from'] ), $role( $d['role'] ?? '' ) )
				/* translators: 1: person, 2: role */
				: sprintf( __( 'Gave %1$s the role %2$s.', 'checkmate-checkin' ), $who, $role( $d['role'] ?? '' ) );
		case 'role_removed':
			/* translators: %s: person */
			return sprintf( __( 'Removed %s from the workspace.', 'checkmate-checkin' ), $who );
		case 'role_created':
			/* translators: %s: role */
			return sprintf( __( 'Added the role %s.', 'checkmate-checkin' ), $d['label'] ?? '' );
		case 'role_updated':
			$parts = [];
			if ( ! empty( $d['added'] ) ) {
				/* translators: %s: permissions */
				$parts[] = sprintf( __( 'added %s', 'checkmate-checkin' ), $names( $d['added'] ) );
			}
			if ( ! empty( $d['removed'] ) ) {
				/* translators: %s: permissions */
				$parts[] = sprintf( __( 'removed %s', 'checkmate-checkin' ), $names( $d['removed'] ) );
			}
			/* translators: 1: role, 2: changes */
			return sprintf( __( 'Changed the role %1$s: %2$s.', 'checkmate-checkin' ), $d['label'] ?? '', $parts ? implode( ', ', $parts ) : __( 'renamed', 'checkmate-checkin' ) );
		case 'role_deleted':
			/* translators: %s: role key */
			return sprintf( __( 'Deleted the role %s.', 'checkmate-checkin' ), $d['role'] ?? '' );
		case 'workspace_approved':
			return __( 'Approved the draft. It went live.', 'checkmate-checkin' );
		case 'workspace_moved':
			$from = chkm_get_organization( (int) ( $d['from'] ?? 0 ) );
			$to   = chkm_get_organization( (int) ( $d['to'] ?? 0 ) );
			/* translators: 1: old organization, 2: new organization */
			return sprintf( __( 'Moved from %1$s to %2$s.', 'checkmate-checkin' ), $from ? $from->name : '?', $to ? $to->name : '?' );
		case 'template_saved':
			/* translators: %s: template name */
			return sprintf( __( 'Saved as the template %s.', 'checkmate-checkin' ), $d['label'] ?? '' );
	}
	return (string) $row->action;
}

/**
 * Log tab: the last changes to this workspace, its roles and who holds them.
 *
 * @param object $ws Workspace row.
 */
function chkm_render_workspace_log_tab( $ws ) {
	$rows  = chkm_get_audit_log( $ws->id, 200 );
	$roles = chkm_get_workspace_roles( $ws->id );
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'No changes yet.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	?>
	<table class="widefat striped chkm-narrow-table">
		<thead><tr>
			<th><?php esc_html_e( 'When', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Who', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'What', 'checkmate-checkin' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $rows as $row ) : ?>
			<tr>
				<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row->created_at . ' UTC' ) ) ); ?></td>
				<td><?php echo esc_html( $row->display_name ? $row->display_name : __( 'System', 'checkmate-checkin' ) ); ?></td>
				<td><?php echo esc_html( chkm_describe_log_entry( $row, $roles ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}
