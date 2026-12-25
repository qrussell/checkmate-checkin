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

/**
 * Address of the workspaces screen, with optional query args: in wp-admin,
 * or in the app's Workspaces screen while that is showing (or handling a
 * form posted from it, see chkm_manage_in_app()).
 *
 * @param array $args Query args (action, workspace, tab, chkm_notice).
 * @return string
 */
function chkm_workspaces_admin_url( array $args = array() ) {
	if ( chkm_manage_in_app() ) {
		return chkm_app_url( array_merge( array( 's' => 'workspaces' ), $args ) );
	}
	return chkm_workspaces_wp_admin_url( $args );
}

/**
 * The wp-admin workspaces screen, wherever the request came from (for emails
 * to site admins and links to wp-admin-only tabs).
 *
 * @param array $args Query args.
 * @return string
 */
function chkm_workspaces_wp_admin_url( array $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'chkm-workspaces' ), $args ), admin_url( 'admin.php' ) );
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
	if ( in_array( $hook, array_filter( array( chkm_admin_hook( 'workspaces' ), chkm_admin_hook( 'events' ), chkm_admin_hook( 'reports' ) ) ), true ) ) {
		wp_enqueue_style( 'chkm-admin', CHKM_URL . 'assets/admin.css', array(), CHKM_VERSION );
	}
	if ( chkm_admin_hook( 'workspaces' ) === $hook && 'no' !== chkm_ws_branding_policy() ) {
		chkm_enqueue_branding_admin();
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
	$args = $id ? array(
		'action'      => 'edit',
		'workspace'   => $id,
		'tab'         => $tab,
		'chkm_notice' => $notice,
	) : array( 'chkm_notice' => $notice );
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
 * The first tab of a workspace for the current user.
 *
 * @param object $ws Workspace row.
 * @return string
 */
function chkm_workspace_home_tab( $ws ) {
	return chkm_can( 'edit_workspace', (int) $ws->id ) ? 'settings' : ( chkm_oversees_workspace( $ws ) ? 'oversight' : '' );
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
	// Posted from the app: answer there. Permission checks below are the same.
	chkm_manage_in_app( ! empty( $post['chkm_in_app'] ) );
	$op = sanitize_key( $post['op'] ?? '' );
	$id = absint( $post['workspace_id'] ?? 0 );
	$ws = $id ? chkm_get_workspace( $id ) : null;
	$me = get_current_user_id();

	if ( 'create' === $op ) {
		if ( ! current_user_can( 'chkm_create_workspace' ) ) {
			chkm_forbidden();
		}
		$source    = (string) ( $post['source'] ?? '' );
		$templates = chkm_get_workspace_templates();
		$roles     = null;
		$raw       = array( 'name' => $post['name'] ?? '' );
		$starter   = 0 === strpos( $source, 'starter:' ) ? substr( $source, 8 ) : '';
		if ( '' !== $starter && isset( chkm_starter_templates()[ $starter ] ) ) {
			$from = chkm_starter_templates()[ $starter ];
			$raw  = array(
				'name'     => '' !== trim( (string) ( $post['name'] ?? '' ) ) ? $post['name'] : $from['name'],
				'ws_type'  => $from['ws_type'],
				'modules'  => $from['modules'],
				'audience' => $from['audience'],
				'color'    => $from['color'],
				'icon'     => $from['icon'],
			);
		} elseif ( 0 === strpos( $source, 'tpl:' ) && isset( $templates[ substr( $source, 4 ) ] ) ) {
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
			wp_safe_redirect(
				chkm_workspaces_admin_url(
					array(
						'action'      => 'new',
						'chkm_notice' => 'no_name',
					)
				)
			);
			exit;
		}
		$org_id = chkm_organizations_enabled() ? absint( $post['organization_id'] ?? 0 ) : 0;
		if ( ! $org_id || ! chkm_get_organization( $org_id ) ) {
			$org_id = chkm_default_organization_id();
		}
		$self   = chkm_self_serve_settings();
		$status = chkm_new_workspace_status( chkm_oversees_all_workspaces() || chkm_is_org_admin( $org_id ), $self['enabled'], chkm_count_self_serve_workspaces( $me ), $self['limit'] );
		if ( 'off' === $status ) {
			chkm_forbidden();
		}
		if ( 'limit' === $status ) {
			wp_safe_redirect(
				chkm_workspaces_admin_url(
					array(
						'action'      => 'new',
						'chkm_notice' => 'limit',
					)
				)
			);
			exit;
		}
		$data['organization_id'] = $org_id;
		$owner                   = $me;
		$typed_owner             = trim( (string) ( $post['owner'] ?? '' ) );
		if ( 'active' === $status && '' !== $typed_owner ) {
			$found = chkm_picked_user( $post, 'owner' );
			if ( ! $found ) {
				wp_safe_redirect(
					chkm_workspaces_admin_url(
						array(
							'action'      => 'new',
							'chkm_notice' => 'no_user',
						)
					)
				);
				exit;
			}
			$owner = (int) $found->ID;
		}
		$asked = json_decode( (string) $data['modules'], true );
		if ( 'draft' === $status ) {
			$data['status']     = 'draft';
			$data['self_serve'] = 1;
			$data['modules']    = wp_json_encode( chkm_draft_modules( $asked ) );
		}
		$new = chkm_create_workspace( $data, $roles );
		if ( $new ) {
			chkm_set_workspace_owner( (int) $new, $owner );
			if ( 'draft' === $status ) {
				chkm_remember_draft_modules( (int) $new, is_array( $asked ) ? $asked : array() );
			}
			if ( isset( $from ) ) {
				chkm_apply_starter( (int) $new, $starter );
			}
		}
		if ( $new && $owner !== $me ) {
			chkm_workspace_redirect( 0, '', 'created_for' );
		}
		if ( $new && 'draft' === $status ) {
			chkm_notify_draft_created( chkm_get_workspace( (int) $new ), chkm_app_url( array( 's' => 'workspaces' ) ) . '#chkm-pending' );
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
				array(
					'name'     => $post['name'] ?? '',
					'ws_type'  => $ws->ws_type,
					'color'    => $post['color'] ?? '',
					'icon'     => $post['icon'] ?? '',
					'audience' => $post['audience'] ?? '',
					'modules'  => isset( $post['modules'] ) ? (array) $post['modules'] : array(),
					'status'   => $ws->status,
				)
			);
			if ( ! $data ) {
				chkm_workspace_redirect( $id, 'settings', 'no_name' );
			}
			if ( chkm_workspace_is_draft( $ws ) ) {
				$data['modules'] = wp_json_encode( chkm_draft_modules( json_decode( (string) $data['modules'], true ) ) );
			}
			if ( isset( $post['card_mode'] ) ) {
				$data['card_settings'] = wp_json_encode(
					chkm_sanitize_card_settings(
						array(
							'mode'     => $post['card_mode'],
							'format'   => $post['card_format'] ?? '',
							'length'   => $post['card_length'] ?? '',
							'checkout' => ! empty( $post['card_checkout'] ),
						)
					)
				);
			}
			if ( isset( $post['message_keep_days'] ) ) {
				$data['message_keep_days'] = chkm_clean_message_keep_days( $post['message_keep_days'] );
			}
			chkm_update_workspace( $id, $data );
			chkm_workspace_redirect( $id, 'settings', 'saved' );
			break;

		case 'archive':
		case 'unarchive':
			if ( ( ! chkm_oversees_workspace( $ws ) && ! chkm_can( 'edit_workspace', $id ) ) || 'suspended' === $ws->status ) {
				chkm_forbidden();
			}
			// A self-serve workspace that was never approved goes back to being a draft.
			$back = ! empty( $ws->self_serve ) && empty( $ws->approved_at ) ? 'draft' : 'active';
			chkm_update_workspace( $id, array( 'status' => 'archive' === $op ? 'archived' : $back ) );
			chkm_workspace_redirect( $id, chkm_workspace_home_tab( $ws ), 'archive' === $op ? 'archived' : 'unarchived' );
			break;

		case 'suspend':
		case 'unsuspend':
			if ( ! chkm_oversees_workspace( $ws ) ) {
				chkm_forbidden();
			}
			if ( 'suspend' === $op ) {
				chkm_suspend_workspace( $ws, sanitize_textarea_field( (string) ( $post['reason'] ?? '' ) ) );
			} else {
				chkm_unsuspend_workspace( $ws );
			}
			chkm_workspace_redirect( $id, 'oversight', 'suspend' === $op ? 'suspended' : 'unsuspended' );
			break;

		case 'import_upload':
		case 'import_preview':
		case 'import_run':
		case 'import_cancel':
			chkm_handle_import_op( $op, $ws, $post );
			break;

		case 'save_rooms':
			if ( ! chkm_can( 'edit_workspace', $id ) ) {
				chkm_forbidden();
			}
			$result = chkm_save_rooms_table( $id, is_array( $post['rooms'] ?? null ) ? $post['rooms'] : array() );
			chkm_workspace_redirect( $id, 'rooms', $result );
			break;

		case 'revoke_station':
			if ( ! chkm_oversees_workspace( $ws ) && ! chkm_can( 'edit_workspace', $id ) ) {
				chkm_forbidden();
			}
			chkm_revoke_station( $id, absint( $post['station_id'] ?? 0 ) );
			chkm_workspace_redirect( $id, chkm_workspace_home_tab( $ws ), 'station_revoked' );
			break;

		case 'branding':
			if ( ! chkm_can( 'edit_workspace', $id ) ) {
				chkm_forbidden();
			}
			$input = is_array( $post['branding'] ?? null ) ? $post['branding'] : array();
			$logo  = chkm_upload_logo_file( 'branding_logo' );
			if ( is_wp_error( $logo ) ) {
				chkm_workspace_redirect( $id, 'settings', 'branding_bad_logo' );
			}
			if ( $logo ) {
				$input['source']  = 'custom';
				$input['logo_id'] = $logo;
			}
			chkm_workspace_redirect( $id, 'settings', 'branding_' . chkm_save_ws_branding( $ws, $input ) );
			break;

		case 'branding_withdraw':
			if ( ! chkm_can( 'edit_workspace', $id ) ) {
				chkm_forbidden();
			}
			chkm_decline_ws_branding( $ws, false );
			chkm_workspace_redirect( $id, 'settings', 'branding_withdrawn' );
			break;

		case 'branding_approve':
		case 'branding_decline':
			if ( ! chkm_oversees_workspace( $ws ) ) {
				chkm_forbidden();
			}
			$done = 'branding_approve' === $op ? chkm_approve_ws_branding( $ws ) : chkm_decline_ws_branding( $ws );
			chkm_workspace_redirect( 0, '', $done ? ( 'branding_approve' === $op ? 'branding_approved' : 'branding_declined' ) : 'error' );
			break;

		case 'new_link':
			if ( ! chkm_can( 'edit_workspace', $id ) ) {
				chkm_forbidden();
			}
			chkm_workspace_redirect( $id, 'settings', chkm_regenerate_workspace_key( $id ) ? 'new_link' : 'error' );
			break;

		case 'approve':
			if ( ! chkm_oversees_workspace( $ws ) ) {
				chkm_forbidden();
			}
			chkm_workspace_redirect( $id, chkm_workspace_home_tab( $ws ), chkm_approve_workspace( $ws ) ? 'approved' : 'error' );
			break;

		case 'delete':
			if ( ! chkm_oversees_workspace( $ws ) && ! chkm_can( 'edit_workspace', $id ) ) {
				chkm_forbidden();
			}
			if ( chkm_delete_workspace( $id ) ) {
				chkm_workspace_redirect( 0, '', 'deleted' );
			}
			chkm_workspace_redirect( $id, chkm_workspace_home_tab( $ws ), 'not_deleted' );
			break;

		case 'force_delete':
			if ( ! chkm_may_force_delete_workspace( $ws ) ) {
				chkm_forbidden();
			}
			$back = chkm_can( 'edit_workspace', $id ) ? 'settings' : 'oversight';
			if ( ! chkm_typed_name_matches( (string) ( $post['confirm_name'] ?? '' ), (string) $ws->name ) ) {
				chkm_workspace_redirect( $id, $back, 'confirm_name' );
			}
			if ( chkm_force_delete_workspace( $ws, (string) ( $post['reason'] ?? '' ) ) ) {
				chkm_workspace_redirect( 0, '', 'force_deleted' );
			}
			chkm_workspace_redirect( $id, $back, 'error' );
			break;

		case 'transfer':
			if ( ! chkm_oversees_workspace( $ws ) ) {
				chkm_forbidden();
			}
			$user = chkm_picked_user( $post, 'owner' );
			if ( ! $user ) {
				chkm_workspace_redirect( $id, 'oversight', 'no_user' );
			}
			chkm_set_workspace_owner( $id, (int) $user->ID );
			chkm_workspace_redirect( $id, 'oversight', 'transferred' );
			break;

		case 'move':
			$to = absint( $post['organization_id'] ?? 0 );
			if ( ! chkm_organizations_enabled() || ! chkm_oversees_workspace( $ws ) || ! in_array( $to, chkm_overseen_org_ids(), true ) ) {
				chkm_forbidden();
			}
			chkm_move_workspace( $id, $to );
			chkm_workspace_redirect( $id, 'oversight', 'moved' );
			break;

		case 'emergency':
			if ( ! chkm_oversees_workspace( $ws ) ) {
				chkm_forbidden();
			}
			if ( ! chkm_emergency_reason_ok( (string) ( $post['reason'] ?? '' ) ) ) {
				chkm_workspace_redirect( $id, 'oversight', 'need_reason' );
			}
			$opened = chkm_grant_emergency_access( $ws, (string) $post['reason'] );
			if ( 'active' === $opened ) {
				chkm_workspace_redirect( $id, 'settings', 'emergency_open' );
			}
			chkm_workspace_redirect( $id, 'oversight', 'pending' === $opened ? 'emergency_requested' : 'error' );
			break;

		case 'approve_emergency':
		case 'decline_emergency':
			if ( ! chkm_oversees_workspace( $ws ) ) {
				chkm_forbidden();
			}
			$approve = 'approve_emergency' === $op;
			$done    = chkm_decide_emergency_request( absint( $post['grant_id'] ?? 0 ), $approve );
			chkm_workspace_redirect( $id, 'oversight', $done ? ( $approve ? 'emergency_approved' : 'emergency_declined' ) : 'error' );
			break;

		case 'end_emergency':
			chkm_end_emergency_access( $id );
			chkm_workspace_redirect( $id, 'oversight', 'emergency_ended' );
			break;

		case 'save_template':
			if ( ! current_user_can( CHKM_CAP_MANAGE_WORKSPACES ) || ! chkm_can( 'edit_workspace', $id ) ) {
				chkm_forbidden();
			}
			$label = trim( (string) ( $post['template_label'] ?? '' ) );
			chkm_workspace_redirect( $id, 'settings', chkm_save_workspace_template( $ws, '' !== $label ? $label : $ws->name ) ? 'template_saved' : 'error' );
			break;

		case 'add_person':
			if ( ! chkm_can( 'assign_roles', $id ) ) {
				chkm_forbidden();
			}
			$user = chkm_picked_user( $post, 'user' );
			if ( ! $user ) {
				chkm_workspace_redirect( $id, 'people', 'no_user' );
			}
			if ( (int) $user->ID === $me ) {
				chkm_workspace_redirect( $id, 'people', 'not_self' );
			}
			$roles = chkm_get_workspace_roles( $id );
			$role  = sanitize_key( $post['role'] ?? '' );
			if ( ! isset( $roles[ $role ] ) || ! chkm_role_grantable( chkm_permissions_in( $id ), chkm_role_permissions( $roles[ $role ] ) ) || ! chkm_may_manage_person( $id, (int) $user->ID ) ) {
				chkm_workspace_redirect( $id, 'people', 'too_high' );
			}
			chkm_workspace_redirect( $id, 'people', chkm_set_workspace_role( $id, (int) $user->ID, $role ) ? 'person_added' : 'error' );
			break;

		case 'invite':
			if ( ! chkm_can( 'assign_roles', $id ) ) {
				chkm_forbidden();
			}
			$email = sanitize_email( (string) ( $post['email'] ?? '' ) );
			$roles = chkm_get_workspace_roles( $id );
			$role  = sanitize_key( $post['role'] ?? '' );
			if ( ! is_email( $email ) ) {
				chkm_workspace_redirect( $id, 'people', 'bad_email' );
			}
			if ( email_exists( $email ) ) {
				chkm_workspace_redirect( $id, 'people', 'has_account' );
			}
			if ( ! isset( $roles[ $role ] ) || ! chkm_role_grantable( chkm_permissions_in( $id ), chkm_role_permissions( $roles[ $role ] ) ) ) {
				chkm_workspace_redirect( $id, 'people', 'too_high' );
			}
			chkm_workspace_redirect( $id, 'people', chkm_create_invite( $id, $email, $role ) ? 'invited' : 'error' );
			break;

		case 'revoke_invite':
			if ( ! chkm_can( 'assign_roles', $id ) ) {
				chkm_forbidden();
			}
			chkm_revoke_invite( $id, absint( $post['invite_id'] ?? 0 ) );
			chkm_workspace_redirect( $id, 'people', 'invite_revoked' );
			break;

		case 'set_role':
		case 'remove_person':
			if ( ! chkm_can( 'assign_roles', $id ) ) {
				chkm_forbidden();
			}
			$user_id = absint( $post['user_id'] ?? 0 );
			if ( $user_id === $me ) {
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

		case 'set_rooms':
			if ( ! chkm_can( 'assign_roles', $id ) ) {
				chkm_forbidden();
			}
			$user_id = absint( $post['user_id'] ?? 0 );
			if ( $user_id === $me || ! chkm_may_manage_person( $id, $user_id ) ) {
				chkm_workspace_redirect( $id, 'people', $user_id === $me ? 'not_self' : 'too_high' );
			}
			$picked = isset( $post['room_ids'] ) ? array_map( 'absint', (array) $post['room_ids'] ) : array();
			chkm_set_user_room_ids( $id, $user_id, $picked );
			chkm_log( 'rooms_limited', $id, 'user', $user_id, array( 'rooms' => implode( ',', chkm_user_room_ids( $id, $user_id ) ) ) );
			chkm_workspace_redirect( $id, 'people', 'rooms_set' );
			break;

		case 'save_roles':
			if ( ! chkm_can( 'edit_workspace', $id ) ) {
				chkm_forbidden();
			}
			$perms  = isset( $post['perms'] ) && is_array( $post['perms'] ) ? $post['perms'] : array();
			$labels = isset( $post['labels'] ) && is_array( $post['labels'] ) ? $post['labels'] : array();
			$mine   = chkm_permissions_in( $id );
			foreach ( chkm_get_workspace_roles( $id ) as $key => $role ) {
				if ( CHKM_WORKSPACE_ADMIN_ROLE === $key ) {
					continue;
				}
				$label = trim( (string) ( $labels[ $key ] ?? '' ) );
				$next  = chkm_role_edit_result( (array) $role->permissions, chkm_sanitize_permissions( $perms[ $key ] ?? array() ), $mine );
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
			$copy  = $roles[ sanitize_key( $post['copy_from'] ?? '' ) ] ?? null;
			$key   = chkm_new_role_key( $label, array_keys( $roles ) );
			$start = $copy ? array_values( array_intersect( chkm_role_permissions( $copy ), chkm_permissions_in( $id ) ) ) : array();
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
	$messages  = array(
		'created'             => array( 'success', __( 'Workspace created with its default roles, and you are its owner and Workspace admin. Add people under People, and activities under Activities.', 'checkmate-checkin' ) ),
		'created_for'         => array( 'success', __( 'Workspace created. Its owner is its Workspace admin; you see it here by name and status only.', 'checkmate-checkin' ) ),
		'transferred'         => array( 'success', __( 'Owner changed. The new owner is a Workspace admin now.', 'checkmate-checkin' ) ),
		'moved'               => array( 'success', __( 'Workspace moved to the other organization.', 'checkmate-checkin' ) ),
		'need_reason'         => array( 'error', __( 'Write the reason you need to look inside (at least a sentence). It is sent to the owner and kept in the log.', 'checkmate-checkin' ) ),
		'emergency_open'      => array( 'warning', __( 'Emergency access is open for one hour. The owner was told why, and it is in the log.', 'checkmate-checkin' ) ),
		'emergency_ended'     => array( 'success', __( 'Emergency access ended.', 'checkmate-checkin' ) ),
		'suspended'           => array( 'warning', __( 'Workspace suspended. Its links and screens are closed to everyone until a site admin lifts it, and its owner was told.', 'checkmate-checkin' ) ),
		'new_link'            => array( 'success', __( 'New workspace link made. The old link and its QR codes no longer work.', 'checkmate-checkin' ) ),
		'rooms_saved'         => array( 'success', __( 'Rooms saved.', 'checkmate-checkin' ) ),
		'rooms_no_name'       => array( 'error', __( 'Rooms saved, except a row with no name: give it a name and save again.', 'checkmate-checkin' ) ),
		'station_revoked'     => array( 'success', __( 'Station revoked. That device is not a station any more.', 'checkmate-checkin' ) ),
		'unsuspended'         => array( 'success', __( 'Suspension lifted. The workspace works again.', 'checkmate-checkin' ) ),
		'emergency_requested' => array( 'warning', __( 'Request sent. Another admin must approve it before you can look inside; they were emailed.', 'checkmate-checkin' ) ),
		'emergency_approved'  => array( 'success', __( 'Approved. They have emergency access for one hour, and the owner was told.', 'checkmate-checkin' ) ),
		'emergency_declined'  => array( 'success', __( 'Request declined. They were told.', 'checkmate-checkin' ) ),
		'draft_created'       => array( 'success', __( 'Draft workspace created, and you are its Workspace admin. Only signed-in people can open it, and kids check-in features stay off, until it is approved. The approvers were told by email.', 'checkmate-checkin' ) ),
		'approved'            => array( 'success', __( 'Workspace approved. It is live now.', 'checkmate-checkin' ) ),
		'limit'               => array( 'error', __( 'You have reached the most workspaces you can start yourself. Archive one, or ask a CheckMate Manager.', 'checkmate-checkin' ) ),
		'too_high'            => array( 'error', __( 'That role holds permissions you do not have, so you cannot hand it out or change it.', 'checkmate-checkin' ) ),
		'saved'               => array( 'success', __( 'Workspace saved.', 'checkmate-checkin' ) ),
		'archived'            => array( 'success', __( 'Workspace archived. Its links stop working until it is made active again.', 'checkmate-checkin' ) ),
		'unarchived'          => array( 'success', __( 'Workspace is active again.', 'checkmate-checkin' ) ),
		'deleted'             => array( 'success', __( 'Workspace deleted.', 'checkmate-checkin' ) ),
		'not_deleted'         => array( 'error', __( 'This workspace has activities or check-in history, so it was kept. Archive it, or use Delete everything.', 'checkmate-checkin' ) ),
		'force_deleted'       => array( 'success', __( 'Workspace deleted with all its activities and check-in history. This was recorded in the site log.', 'checkmate-checkin' ) ),
		'confirm_name'        => array( 'error', __( 'Nothing was deleted: type the workspace\'s name exactly to confirm.', 'checkmate-checkin' ) ),
		'template_saved'      => array( 'success', __( 'Saved as a template. It is offered when adding a workspace.', 'checkmate-checkin' ) ),
		'setup_done'          => array( 'success', __( 'CheckMate is set up. Here is your first program: check its rooms and activities, and add more programs from Workspaces → Add workspace.', 'checkmate-checkin' ) ),
		'template_deleted'    => array( 'success', __( 'Template deleted.', 'checkmate-checkin' ) ),
		'no_name'             => array( 'error', __( 'Give it a name.', 'checkmate-checkin' ) ),
		'no_user'             => array( 'error', __( 'No account has that username or email. The person needs an account first.', 'checkmate-checkin' ) ),
		'not_self'            => array( 'error', __( 'You cannot change your own role. Ask another Workspace admin, or the person who oversees this workspace to transfer it.', 'checkmate-checkin' ) ),
		'person_added'        => array( 'success', __( 'Person added.', 'checkmate-checkin' ) ),
		'invited'             => array( 'success', __( 'Invite sent. They join with this role when they open the link and sign in or create their account.', 'checkmate-checkin' ) ),
		'invite_revoked'      => array( 'success', __( 'Invite withdrawn. Its link no longer works.', 'checkmate-checkin' ) ),
		'has_account'         => array( 'error', __( 'That email already has an account: add them under Add a person instead.', 'checkmate-checkin' ) ),
		'bad_email'           => array( 'error', __( 'Enter a valid email address.', 'checkmate-checkin' ) ),
		'person_removed'      => array( 'success', __( 'Person removed from this workspace.', 'checkmate-checkin' ) ),
		'role_set'            => array( 'success', __( 'Role changed.', 'checkmate-checkin' ) ),
		'rooms_set'           => array( 'success', __( 'Rooms saved. On Who\'s here they see and check out only the children in their rooms.', 'checkmate-checkin' ) ),
		'roles_saved'         => array( 'success', __( 'Roles saved.', 'checkmate-checkin' ) ),
		'role_added'          => array( 'success', __( 'Role added. Tick its permissions below and save.', 'checkmate-checkin' ) ),
		'role_deleted'        => array( 'success', __( 'Role deleted.', 'checkmate-checkin' ) ),
		'role_not_deleted'    => array( 'error', __( 'Default roles, and roles people still hold, cannot be deleted.', 'checkmate-checkin' ) ),
		'branding_saved'      => array( 'success', __( 'Branding saved.', 'checkmate-checkin' ) ),
		'branding_requested'  => array( 'success', __( 'Branding sent for approval. The workspace keeps its current look until it is approved, and you will get an email.', 'checkmate-checkin' ) ),
		'branding_refused'    => array( 'error', __( 'This site does not allow workspaces to have their own branding.', 'checkmate-checkin' ) ),
		'branding_bad_logo'   => array( 'error', __( 'Choose a PNG, JPG, GIF or WebP image of up to 2 MB.', 'checkmate-checkin' ) ),
		'branding_withdrawn'  => array( 'success', __( 'Request withdrawn.', 'checkmate-checkin' ) ),
		'branding_approved'   => array( 'success', __( 'Branding approved. The workspace shows it now, and the person who asked was told.', 'checkmate-checkin' ) ),
		'branding_declined'   => array( 'success', __( 'Branding declined. The person who asked was told.', 'checkmate-checkin' ) ),
		'error'               => array( 'error', __( 'That could not be saved.', 'checkmate-checkin' ) ),
	);
	$messages += chkm_import_notices();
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
	chkm_in_app_field();
	wp_nonce_field( 'chkm_workspace' );
}

/** The workspaces screen: the list, the add form, or one workspace. */
function chkm_render_workspaces_page() {
	if ( ! current_user_can( 'chkm_admin_area' ) && ! ( chkm_manage_in_app() && current_user_can( 'chkm_create_workspace' ) ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only routing and flags.
	$action = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';
	$notice = isset( $_GET['chkm_notice'] ) ? sanitize_key( $_GET['chkm_notice'] ) : '';
	$id     = isset( $_GET['workspace'] ) ? absint( $_GET['workspace'] ) : 0;
	$tab    = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$mine     = chkm_workspace_ids_where( chkm_admin_area_permissions() );
	$overseen = array_values( array_diff( chkm_overseen_workspace_ids(), $mine ) );
	$in_app   = chkm_manage_in_app();
	$pending  = array();
	if ( $in_app ) {
		// In the app, overseers approve drafts (chkm_render_pending_workspaces());
		// the rest of oversight (suspend, transfer, emergency access) stays in wp-admin.
		$pending  = chkm_pending_workspaces( $overseen );
		$overseen = array();
	}

	echo '<div class="wrap chkm-workspaces">';
	if ( 'new' === $action && current_user_can( 'chkm_create_workspace' ) ) {
		chkm_workspaces_notice( $notice );
		chkm_render_workspace_new();
	} elseif ( 'edit' === $action && $id && ( in_array( $id, $mine, true ) || in_array( $id, $overseen, true ) ) ) {
		chkm_render_workspace_edit( chkm_get_workspace( $id ), $tab, $notice );
	} else {
		chkm_render_workspaces_list( $mine, $notice, $overseen );
		chkm_render_pending_workspaces( $pending );
		chkm_render_pending_ws_branding();
	}
	echo '</div>';
}

/**
 * The workspaces the current user manages something in.
 *
 * @param int[]  $ids      Workspaces they belong to.
 * @param string $notice   Notice flag.
 * @param int[]  $overseen Workspaces they only oversee (name, owner, status).
 */
function chkm_render_workspaces_list( array $ids, $notice, array $overseen = array() ) {
	$spaces    = chkm_get_workspaces(
		array(
			'ids'      => $ids,
			'practice' => 'any',
		)
	);
	$manager   = current_user_can( CHKM_CAP_MANAGE_WORKSPACES );
	$templates = $manager && ! chkm_manage_in_app() ? chkm_get_workspace_templates() : array();
	$orgs_on   = chkm_organizations_enabled();
	$org_names = $orgs_on ? wp_list_pluck( chkm_get_organizations(), 'name', 'id' ) : array();
	?>
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Workspaces', 'checkmate-checkin' ); ?></h1>
	<?php if ( current_user_can( 'chkm_create_workspace' ) ) : ?>
		<a href="<?php echo esc_url( chkm_workspaces_admin_url( array( 'action' => 'new' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add workspace', 'checkmate-checkin' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">
	<?php chkm_workspaces_notice( $notice ); ?>
	<?php
	if ( ! chkm_manage_in_app() ) {
		chkm_render_ready_checklist();
	}
	?>
	<p class="description"><?php esc_html_e( 'Each workspace is one program, such as Sunday school check-in, VBS registration or a volunteer team, with its own activities, links, staff and roles. Households are shared by every workspace.', 'checkmate-checkin' ); ?></p>
	<?php if ( ! $spaces ) : ?>
		<p><?php esc_html_e( 'You do not belong to any workspace yet.', 'checkmate-checkin' ); ?></p>
	<?php else : ?>
		<div class="chkm-ws-grid">
			<?php foreach ( $spaces as $space ) : ?>
				<?php
				$role_key = '';
				foreach ( chkm_get_workspace_people( $space->id ) as $person ) {
					if ( get_current_user_id() === (int) $person->user_id ) {
						$role_key = $person->role_key;
					}
				}
				$roles = chkm_get_workspace_roles( $space->id );
				?>
				<?php
				$card_url = chkm_workspaces_admin_url(
					array(
						'action'    => 'edit',
						'workspace' => $space->id,
					)
				);
				?>
				<a class="chkm-ws-card <?php echo 'active' !== $space->status ? 'chkm-ws-' . esc_attr( $space->status ) : ''; ?>" href="<?php echo esc_url( $card_url ); ?>" style="border-top-color:<?php echo esc_attr( chkm_sanitize_color( $space->color ) ); ?>">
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
						} elseif ( chkm_active_grant( (int) $space->id ) ) {
							esc_html_e( 'Emergency access open', 'checkmate-checkin' );
						}
						if ( 'archived' === $space->status ) {
							echo ' · ' . esc_html__( 'Archived', 'checkmate-checkin' );
						}
						if ( 'suspended' === $space->status ) {
							echo ' · <strong>' . esc_html__( 'Suspended', 'checkmate-checkin' ) . '</strong>';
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

	<?php if ( chkm_manage_in_app() && current_user_can( CHKM_CAP_MANAGE_WORKSPACES ) ) : ?>
		<p class="description">
			<?php esc_html_e( 'Suspending and transferring workspaces you oversee, emergency access and saved templates are in wp-admin.', 'checkmate-checkin' ); ?>
			<a href="<?php echo esc_url( chkm_workspaces_wp_admin_url() ); ?>"><?php esc_html_e( 'Open in wp-admin', 'checkmate-checkin' ); ?></a>
		</p>
	<?php endif; ?>

	<?php if ( $overseen ) : ?>
		<h2><?php esc_html_e( 'Workspaces you oversee', 'checkmate-checkin' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Each workspace is private to its members. Here you see only its name, owner and status, and can approve, archive, transfer or delete it. To look inside, ask the owner to add you, or use emergency access, which tells the owner and is logged.', 'checkmate-checkin' ); ?></p>
		<?php chkm_render_overseen_table( chkm_get_workspaces( array( 'ids' => $overseen ) ), $org_names ); ?>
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
 * Drafts waiting for approval among the workspaces someone oversees.
 *
 * @param int[] $ids Overseen workspace ids.
 * @return object[]
 */
function chkm_pending_workspaces( array $ids ) {
	if ( ! $ids ) {
		return array();
	}
	return array_values(
		array_filter(
			chkm_get_workspaces( array( 'ids' => $ids ) ),
			function ( $ws ) {
				return chkm_workspace_is_draft( $ws ) && chkm_oversees_workspace( $ws );
			}
		)
	);
}

/**
 * Drafts waiting for approval, each with an Approve button (the app's
 * Workspaces screen; wp-admin shows them in the overseen table).
 *
 * @param object[] $spaces Draft workspace rows.
 */
function chkm_render_pending_workspaces( array $spaces ) {
	if ( ! $spaces ) {
		return;
	}
	?>
	<h2 id="chkm-pending"><?php esc_html_e( 'Waiting for approval', 'checkmate-checkin' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Approving makes a draft live for its audience and emails its owner. You see only its name, owner and type, not its people.', 'checkmate-checkin' ); ?></p>
	<table class="widefat striped chkm-narrow-table">
		<thead><tr>
			<th><?php esc_html_e( 'Workspace', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Owner', 'checkmate-checkin' ); ?></th>
			<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'checkmate-checkin' ); ?></span></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $spaces as $space ) : ?>
			<?php $owner = $space->owner_id ? get_userdata( (int) $space->owner_id ) : null; ?>
			<tr>
				<td><?php chkm_render_workspace_badge( $space ); ?><br><span class="description"><?php echo esc_html( chkm_workspace_type_label( $space->ws_type ) ); ?></span></td>
				<td><?php echo esc_html( $owner ? $owner->display_name : __( 'No owner', 'checkmate-checkin' ) ); ?></td>
				<td>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php chkm_workspace_form_fields( 'approve', (int) $space->id ); ?>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Approve', 'checkmate-checkin' ); ?></button>
					</form>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/**
 * Workspaces seen from above: name, organization, owner, status.
 *
 * @param object[]              $spaces    Workspace rows.
 * @param array<int|string, string> $org_names Organization names by id (empty when organizations are off).
 */
function chkm_render_overseen_table( array $spaces, array $org_names ) {
	?>
	<table class="widefat striped chkm-narrow-table">
		<thead><tr>
			<th><?php esc_html_e( 'Workspace', 'checkmate-checkin' ); ?></th>
			<?php if ( $org_names ) : ?>
				<th><?php esc_html_e( 'Organization', 'checkmate-checkin' ); ?></th>
			<?php endif; ?>
			<th><?php esc_html_e( 'Owner', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Status', 'checkmate-checkin' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $spaces as $space ) : ?>
			<?php $owner = $space->owner_id ? get_userdata( (int) $space->owner_id ) : null; ?>
			<tr>
				<?php
				$oversight_url = chkm_workspaces_admin_url(
					array(
						'action'    => 'edit',
						'workspace' => $space->id,
						'tab'       => 'oversight',
					)
				);
				?>
				<td><a href="<?php echo esc_url( $oversight_url ); ?>"><?php chkm_render_workspace_badge( $space ); ?></a></td>
				<?php if ( $org_names ) : ?>
					<td><?php echo esc_html( $org_names[ $space->organization_id ] ?? '' ); ?></td>
				<?php endif; ?>
				<td><?php echo esc_html( $owner ? $owner->display_name : __( 'No owner', 'checkmate-checkin' ) ); ?></td>
				<td><?php echo esc_html( chkm_workspace_status_label( $space->status ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/** Label of a workspace status. */
function chkm_workspace_status_label( $status ) {
	$labels = array(
		'active'    => __( 'Live', 'checkmate-checkin' ),
		'draft'     => __( 'Draft, waiting for approval', 'checkmate-checkin' ),
		'archived'  => __( 'Archived', 'checkmate-checkin' ),
		'suspended' => __( 'Suspended by a site admin', 'checkmate-checkin' ),
	);
	return $labels[ $status ] ?? (string) $status;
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
	$orgs      = chkm_organizations_enabled() ? chkm_creatable_orgs() : array();
	?>
	<h1><?php esc_html_e( 'Add workspace', 'checkmate-checkin' ); ?></h1>
	<p><a href="<?php echo esc_url( chkm_workspaces_admin_url() ); ?>">&larr; <?php esc_html_e( 'All workspaces', 'checkmate-checkin' ); ?></a></p>
	<?php if ( ! chkm_oversees_all_workspaces() && $self['enabled'] ) : ?>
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
				<td>
					<input type="text" id="chkm-ws-name" name="name" class="regular-text" placeholder="<?php esc_attr_e( 'Sunday school', 'checkmate-checkin' ); ?>">
					<p class="description"><?php esc_html_e( 'Leave empty to use the name of the ready-made program.', 'checkmate-checkin' ); ?></p>
				</td>
			</tr>
			<?php if ( $overseen || chkm_oversees_all_workspaces() ) : ?>
				<tr>
					<th scope="row"><label for="chkm-ws-owner"><?php esc_html_e( 'Owner', 'checkmate-checkin' ); ?></label></th>
					<td>
						<?php
						chkm_user_picker(
							array(
								'id'          => 'chkm-ws-owner',
								'name'        => 'owner',
								'scope'       => 'owner',
								'required'    => false,
								'placeholder' => __( 'Name, username or email (empty: you)', 'checkmate-checkin' ),
							)
						);
						?>
						<p class="description"><?php esc_html_e( 'The owner becomes its Workspace admin and runs it. They do not need to be a WordPress admin. If you set someone else, you see the workspace by name and status only.', 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
			<?php endif; ?>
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
					<fieldset class="chkm-starter-choices">
						<legend class="chkm-preset-group"><?php esc_html_e( 'Ready-made programs', 'checkmate-checkin' ); ?></legend>
						<p class="description"><?php esc_html_e( 'Comes with rooms by age and grade, the activity with its day and times, and sign-up questions or volunteer positions where they fit. Change anything afterwards.', 'checkmate-checkin' ); ?></p>
						<?php $first = true; ?>
						<?php foreach ( chkm_starter_templates() as $key => $starter ) : ?>
							<label class="chkm-preset">
								<input type="radio" name="source" value="<?php echo esc_attr( 'starter:' . $key ); ?>" <?php checked( $first ); ?>>
								<strong><?php echo esc_html( $starter['label'] ); ?></strong>
								<span class="description"><?php echo esc_html( $starter['summary'] ); ?></span>
							</label>
							<?php $first = false; ?>
						<?php endforeach; ?>
					</fieldset>
					<fieldset>
						<legend class="chkm-preset-group"><?php esc_html_e( 'Start empty, by kind', 'checkmate-checkin' ); ?></legend>
						<?php foreach ( $types as $key => $type ) : ?>
							<label class="chkm-preset">
								<input type="radio" name="source" value="<?php echo esc_attr( 'type:' . $key ); ?>" <?php checked( $first ); ?>>
								<strong><?php echo esc_html( $type['label'] ); ?></strong>
								<span class="description">
									<?php
									$on = array();
									foreach ( $type['modules'] as $module ) {
										$on[] = $modules[ $module ]['label'];
									}
									/* translators: 1: examples, 2: modules switched on */
									echo esc_html( sprintf( __( '%1$s. Starts with: %2$s.', 'checkmate-checkin' ), $type['example'], implode( ', ', $on ) ) );
									?>
								</span>
							</label>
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
					<p class="description"><?php esc_html_e( 'This only sets where you start. You can change any of it afterwards.', 'checkmate-checkin' ); ?></p>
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
	$tabs = array();
	if ( chkm_can( 'view_reports', $ws->id ) ) {
		$tabs['dashboard'] = __( 'Dashboard', 'checkmate-checkin' );
	}
	if ( chkm_can( 'edit_workspace', $ws->id ) ) {
		$tabs['settings'] = __( 'Settings', 'checkmate-checkin' );
	}
	if ( chkm_can( 'assign_roles', $ws->id ) ) {
		$tabs['people'] = __( 'People', 'checkmate-checkin' );
	}
	if ( chkm_may_see_families( $ws->id ) ) {
		$tabs['families'] = __( 'Families', 'checkmate-checkin' );
	}
	if ( chkm_may_manage_clearances( (int) $ws->id ) ) {
		$tabs['safety'] = __( 'Background checks', 'checkmate-checkin' );
	}
	if ( chkm_can( 'edit_workspace', $ws->id ) ) {
		$tabs['roles'] = __( 'Roles', 'checkmate-checkin' );
	}
	if ( chkm_can( 'edit_workspace', $ws->id ) && chkm_workspace_has_module( $ws, 'rooms' ) ) {
		$tabs['rooms'] = __( 'Rooms', 'checkmate-checkin' );
	}
	if ( chkm_roster_rooms_for_user( $ws ) ) {
		$tabs['classes'] = __( 'Class rosters', 'checkmate-checkin' );
	}
	if ( chkm_may_import_families( $ws ) ) {
		$tabs['import'] = __( 'Import', 'checkmate-checkin' );
	}
	if ( chkm_can( 'edit_workspace', $ws->id ) || chkm_can( 'assign_roles', $ws->id ) ) {
		$tabs['log'] = __( 'Log', 'checkmate-checkin' );
	}
	if ( chkm_oversees_workspace( $ws ) ) {
		$tabs['oversight'] = __( 'Oversight', 'checkmate-checkin' );
	}
	/**
	 * Tabs of a workspace's screen. An add-on adds key => label here and
	 * prints the tab on chkm_workspace_tab_{key}.
	 *
	 * @param array  $tabs Key => label, only those the viewer may open.
	 * @param object $ws   Workspace row.
	 */
	$tabs = (array) apply_filters( 'chkm_workspace_tabs', $tabs, $ws );
	if ( chkm_manage_in_app() ) {
		// Oversight (suspend, transfer, emergency access) stays in wp-admin.
		unset( $tabs['oversight'] );
	}
	if ( ! isset( $tabs[ $tab ] ) ) {
		$tab = (string) key( $tabs );
	}
	?>
	<h1><?php chkm_render_workspace_badge( $ws ); ?></h1>
	<p>
		<a href="<?php echo esc_url( chkm_workspaces_admin_url() ); ?>">&larr; <?php esc_html_e( 'All workspaces', 'checkmate-checkin' ); ?></a>
		<?php if ( chkm_can( 'manage_activities', $ws->id ) || chkm_can( 'manage_registrations', $ws->id ) ) : ?>
			· <a href="<?php echo esc_url( chkm_events_admin_url( array( 'workspace' => $ws->id ) ) ); ?>">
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
	<?php if ( 'suspended' === $ws->status ) : ?>
		<div class="notice notice-error inline"><p><?php esc_html_e( 'This workspace is suspended by a site admin: its links and screens are closed to its members until the suspension is lifted.', 'checkmate-checkin' ); ?></p></div>
	<?php endif; ?>
	<?php if ( chkm_emergency_only( (int) $ws->id ) ) : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'You are looking with emergency access: view only. Nothing can be changed, and every page you open here is recorded in the workspace\'s Log.', 'checkmate-checkin' ); ?></p></div>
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
				<?php
				$tab_url = chkm_workspaces_admin_url(
					array(
						'action'    => 'edit',
						'workspace' => $ws->id,
						'tab'       => $key,
					)
				);
				?>
				<a class="nav-tab <?php echo $key === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( $tab_url ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
	<?php
	switch ( $tab ) {
		case 'dashboard':
			chkm_render_workspace_dashboard_tab( $ws );
			break;
		case 'settings':
			chkm_render_workspace_settings_tab( $ws );
			break;
		case 'people':
			chkm_render_workspace_people_tab( $ws );
			break;
		case 'families':
			chkm_render_workspace_families_tab( $ws );
			break;
		case 'safety':
			chkm_render_workspace_clearances_tab( $ws );
			break;
		case 'roles':
			chkm_render_workspace_roles_tab( $ws );
			break;
		case 'log':
			chkm_render_workspace_log_tab( $ws );
			break;
		case 'rooms':
			chkm_render_workspace_rooms_tab( $ws );
			break;
		case 'classes':
			chkm_render_class_rosters(
				$ws,
				chkm_workspaces_admin_url(
					array(
						'action'    => 'edit',
						'workspace' => $ws->id,
						'tab'       => 'classes',
					)
				)
			);
			break;
		case 'import':
			chkm_render_workspace_import_tab( $ws );
			break;
		case 'oversight':
			chkm_render_workspace_oversight_tab( $ws );
			break;
		default:
			if ( has_action( 'chkm_workspace_tab_' . $tab ) ) {
				/**
				 * An add-on's workspace tab (see chkm_workspace_tabs).
				 *
				 * @param object $ws Workspace row.
				 */
				do_action( 'chkm_workspace_tab_' . $tab, $ws );
				break;
			}
			echo '<p>' . esc_html__( 'Open Activities to manage this workspace\'s activities and registrations.', 'checkmate-checkin' ) . '</p>';
	}
}

/**
 * Settings tab: name, look, audience, modules; archive, delete, save as template.
 *
 * @param object $ws Workspace row.
 */
function chkm_render_workspace_settings_tab( $ws ) {
	$on      = chkm_workspace_module_list( $ws );
	$manager = current_user_can( CHKM_CAP_MANAGE_WORKSPACES );
	$draft   = chkm_workspace_is_draft( $ws );
	$org     = chkm_get_organization( (int) $ws->organization_id );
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
					<th scope="row"><?php esc_html_e( 'Organization', 'checkmate-checkin' ); ?></th>
					<td><?php echo esc_html( $org ? $org->name : '' ); ?></td>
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
			<?php $card = chkm_sanitize_card_settings( (string) ( $ws->card_settings ?? '' ) ); ?>
			<tr class="chkm-card-settings">
				<th scope="row"><?php esc_html_e( 'Card numbers', 'checkmate-checkin' ); ?></th>
				<td>
					<p class="description"><?php esc_html_e( 'Used when the Card numbers module is on. Siblings can share one card by entering the same number; two families can never hold the same card at once.', 'checkmate-checkin' ); ?></p>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Card number at check-in', 'checkmate-checkin' ); ?></legend>
						<label class="chkm-preset"><input type="radio" name="card_mode" value="optional" <?php checked( $card['mode'], 'optional' ); ?>> <?php esc_html_e( 'Optional: enter a card number when one is handed out', 'checkmate-checkin' ); ?></label>
						<label class="chkm-preset"><input type="radio" name="card_mode" value="required" <?php checked( $card['mode'], 'required' ); ?>> <?php esc_html_e( 'Required: every child checked in needs a card number', 'checkmate-checkin' ); ?></label>
					</fieldset>
					<p>
						<label><?php esc_html_e( 'Card numbers are', 'checkmate-checkin' ); ?>
							<select name="card_format">
								<?php foreach ( chkm_card_formats() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $card['format'], $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select></label>
						<label><?php esc_html_e( 'up to', 'checkmate-checkin' ); ?>
							<input type="number" name="card_length" min="1" max="<?php echo esc_attr( (string) CHKM_CARD_MAX_LENGTH ); ?>" class="small-text" value="<?php echo esc_attr( (string) $card['length'] ); ?>"></label>
						<?php esc_html_e( 'characters long', 'checkmate-checkin' ); ?>
					</p>
					<label class="chkm-preset"><input type="checkbox" name="card_checkout" value="1" <?php checked( $card['checkout'] ); ?>> <?php esc_html_e( 'Staff can check a child out with their card (Who\'s here and staff stations), in place of the pickup code', 'checkmate-checkin' ); ?></label>
					<p class="description"><?php esc_html_e( 'Families never check out with a card from their own phone: a short number is too easy to guess.', 'checkmate-checkin' ); ?></p>
				</td>
			</tr>
			<tr class="chkm-message-keep">
				<th scope="row"><label for="chkm-message-keep"><?php esc_html_e( 'Delete old messages', 'checkmate-checkin' ); ?></label></th>
				<td>
					<select id="chkm-message-keep" name="message_keep_days">
						<?php foreach ( chkm_message_keep_choices() as $days => $label ) : ?>
							<option value="<?php echo esc_attr( (string) $days ); ?>" <?php selected( (int) ( $ws->message_keep_days ?? 0 ), $days ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Once a day, messages with families, team chat messages and group messages older than this are deleted for everyone, and their text is taken out of the workspace log. Used when Messages with families is on.', 'checkmate-checkin' ); ?></p>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Save workspace', 'checkmate-checkin' ) ); ?>
	</form>

	<?php chkm_render_workspace_link_panel( $ws ); ?>

	<?php chkm_render_workspace_branding_section( $ws ); ?>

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

	<?php chkm_render_workspace_stations( $ws ); ?>

	<h2><?php esc_html_e( 'Archive or delete', 'checkmate-checkin' ); ?></h2>
	<?php if ( ! $draft ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
			<?php chkm_workspace_form_fields( 'archived' === $ws->status ? 'unarchive' : 'archive', (int) $ws->id ); ?>
			<button type="submit" class="button"><?php echo 'archived' === $ws->status ? esc_html__( 'Make active again', 'checkmate-checkin' ) : esc_html__( 'Archive workspace', 'checkmate-checkin' ); ?></button>
		</form>
	<?php endif; ?>
	<?php chkm_render_workspace_delete_form( $ws ); ?>
	<?php
}

/**
 * Rooms tab: the workspace's rooms or groups. Children are placed in the
 * first one (top to bottom) whose rules fit and that has space.
 *
 * @param object $ws Workspace row.
 */
function chkm_render_workspace_rooms_tab( $ws ) {
	$rooms  = chkm_get_rooms( (int) $ws->id );
	$grades = chkm_grades();
	$age    = function ( $m ) {
		return null === $m ? '' : rtrim( rtrim( number_format( (int) $m / 12, 1, '.', '' ), '0' ), '.' );
	};
	// One table row. $key is the room id, or "new…" for a row to add.
	$row = function ( $room, $key ) use ( $grades, $rooms, $age ) {
		$name = function ( $field ) use ( $key ) {
			return 'rooms[' . $key . '][' . $field . ']';
		};
		?>
		<tr class="<?php echo $room ? 'chkm-room-row' : 'chkm-room-row chkm-row-new'; ?>" data-chkm-row>
			<td><input type="text" name="<?php echo esc_attr( $name( 'name' ) ); ?>" <?php echo $room ? 'required' : ''; ?> maxlength="100" class="regular-text" value="<?php echo esc_attr( $room ? $room->name : '' ); ?>" aria-label="<?php esc_attr_e( 'Room or group', 'checkmate-checkin' ); ?>"></td>
			<td><input type="number" name="<?php echo esc_attr( $name( 'capacity' ) ); ?>" min="0" class="small-text" value="<?php echo esc_attr( $room && $room->capacity ? (string) $room->capacity : '' ); ?>" aria-label="<?php esc_attr_e( 'Capacity', 'checkmate-checkin' ); ?>"></td>
			<td class="chkm-room-range">
				<input type="number" name="<?php echo esc_attr( $name( 'min_age' ) ); ?>" min="0" step="any" class="small-text" value="<?php echo esc_attr( $room ? $age( $room->min_age_months ) : '' ); ?>" aria-label="<?php esc_attr_e( 'Youngest age', 'checkmate-checkin' ); ?>">
				–
				<input type="number" name="<?php echo esc_attr( $name( 'max_age' ) ); ?>" min="0" step="any" class="small-text" value="<?php echo esc_attr( $room ? $age( $room->max_age_months ) : '' ); ?>" aria-label="<?php esc_attr_e( 'Oldest age', 'checkmate-checkin' ); ?>">
			</td>
			<td class="chkm-room-range">
				<?php foreach ( array( 'min_grade', 'max_grade' ) as $i => $field ) : ?>
					<?php echo $i ? '–' : ''; ?>
					<select name="<?php echo esc_attr( $name( $field ) ); ?>" aria-label="<?php echo $i ? esc_attr__( 'Highest grade', 'checkmate-checkin' ) : esc_attr__( 'Lowest grade', 'checkmate-checkin' ); ?>">
						<option value=""></option>
						<?php foreach ( $grades as $value => $label ) : ?>
							<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( $room && null !== $room->$field ? (int) $room->$field : null, $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endforeach; ?>
			</td>
			<td class="chkm-room-range">
				<input type="number" name="<?php echo esc_attr( $name( 'ratio' ) ); ?>" min="0" max="999" class="small-text" value="<?php echo esc_attr( $room && $room->ratio ? (string) $room->ratio : '' ); ?>" aria-label="<?php esc_attr_e( 'Children per adult', 'checkmate-checkin' ); ?>">
			</td>
			<td><input type="number" name="<?php echo esc_attr( $name( 'min_staff' ) ); ?>" min="0" max="20" class="small-text" value="<?php echo esc_attr( $room && $room->min_staff ? (string) $room->min_staff : '' ); ?>" aria-label="<?php esc_attr_e( 'Adults at least', 'checkmate-checkin' ); ?>"></td>
			<td><input type="number" name="<?php echo esc_attr( $name( 'sort_order' ) ); ?>" class="small-text" value="<?php echo esc_attr( $room ? (string) $room->sort_order : (string) count( $rooms ) ); ?>" aria-label="<?php esc_attr_e( 'Order', 'checkmate-checkin' ); ?>"></td>
			<td class="chkm-row-actions">
				<?php if ( $room ) : ?>
					<label class="chkm-row-remove"><input type="checkbox" name="<?php echo esc_attr( $name( 'remove' ) ); ?>" value="1"> <?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></label>
				<?php else : ?>
					<button type="button" class="button-link button-link-delete chkm-row-discard" hidden><?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></button>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	};
	?>
	<p class="description"><?php esc_html_e( 'At check-in, each child is offered a suggested room: the one they went to last time if they still fit it, else the first room, from the top, whose ages or grades fit and that has space. Families and staff may choose another room from the list; nobody is forced. Ages come from the child\'s date of birth, grades from their school grade, both kept in the household; grades move up each school year. A room with no rules takes anyone. A child who fits no room, or whose rooms are full, is still checked in, with a warning. Each room keeps a roster of the children checked in to it, under Class rosters.', 'checkmate-checkin' ); ?></p>
	<p class="description"><?php esc_html_e( 'Children per adult and Adults at least set the staff-to-child ratio: for a 1 to 4 nursery with a two-adult rule, type 4 and 2. Staff tap "I\'m in this room" on Who\'s here, which then warns when a room has fewer adults than it needs. To limit someone to some rooms, use the People tab.', 'checkmate-checkin' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-rows-form" data-chkm-rows-form data-unsaved="<?php esc_attr_e( 'You have changes to the rooms that are not saved yet.', 'checkmate-checkin' ); ?>" data-removed="<?php esc_attr_e( 'Removed when you save.', 'checkmate-checkin' ); ?>" data-undo="<?php esc_attr_e( 'Undo', 'checkmate-checkin' ); ?>">
		<?php chkm_workspace_form_fields( 'save_rooms', (int) $ws->id ); ?>
		<table class="widefat striped chkm-rooms">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Room or group', 'checkmate-checkin' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Capacity', 'checkmate-checkin' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Ages (years)', 'checkmate-checkin' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Grades', 'checkmate-checkin' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Children per adult', 'checkmate-checkin' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Adults at least', 'checkmate-checkin' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Order', 'checkmate-checkin' ); ?></th>
				<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'checkmate-checkin' ); ?></span></th>
			</tr></thead>
			<tbody>
				<?php foreach ( $rooms as $room ) : ?>
					<?php $row( $room, (int) $room->id ); ?>
				<?php endforeach; ?>
				<?php $row( null, 'new0' ); ?>
			</tbody>
		</table>
		<template class="chkm-row-template"><?php $row( null, 'new__N__' ); ?></template>
		<p class="chkm-rows-actions">
			<button type="button" class="button chkm-row-add" hidden><?php esc_html_e( '+ Add another room', 'checkmate-checkin' ); ?></button>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Save rooms', 'checkmate-checkin' ); ?></button>
		</p>
		<p class="description"><?php esc_html_e( 'Type a new room in the empty row at the bottom. Nothing changes until you press Save rooms.', 'checkmate-checkin' ); ?></p>
	</form>
	<?php if ( $rooms ) : ?>
		<p><a class="button" href="<?php echo esc_url( chkm_door_posters_url( (int) $ws->id ) ); ?>"><?php esc_html_e( 'Print door QR posters', 'checkmate-checkin' ); ?></a></p>
		<p class="description"><?php esc_html_e( 'One QR per room, for the classroom door. Where an activity\'s door scan is Optional, parents scan it to mark their children In class.', 'checkmate-checkin' ); ?></p>
	<?php endif; ?>
	<?php chkm_rows_form_script(); ?>
	<?php
}

/**
 * Check-in stations of a workspace (shared devices set up in the app), each
 * with a Revoke button: the device stops being a station on its next request.
 *
 * @param object $ws Workspace row.
 */
function chkm_render_workspace_stations( $ws ) {
	$stations = chkm_get_stations( (int) $ws->id );
	?>
	<h2><?php esc_html_e( 'Check-in stations', 'checkmate-checkin' ); ?></h2>
	<?php if ( ! $stations ) : ?>
		<p class="description"><?php esc_html_e( 'No devices are stations. People who run check-in can make a shared tablet a station in the app, under Station.', 'checkmate-checkin' ); ?></p>
		<?php
		return;
	endif;
	?>
	<table class="widefat striped chkm-stations">
		<thead><tr>
			<th scope="col"><?php esc_html_e( 'Station', 'checkmate-checkin' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Kind', 'checkmate-checkin' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Set up by', 'checkmate-checkin' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Last used', 'checkmate-checkin' ); ?></th>
			<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Revoke', 'checkmate-checkin' ); ?></span></th>
		</tr></thead>
		<tbody>
			<?php foreach ( $stations as $station ) : ?>
				<?php $maker = get_userdata( (int) $station->created_by ); ?>
				<tr>
					<td><?php echo esc_html( $station->label ); ?></td>
					<td><?php echo esc_html( chkm_station_modes()[ $station->mode ] ?? $station->mode ); ?></td>
					<td><?php echo esc_html( $maker ? $maker->display_name : '' ); ?></td>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), get_date_from_gmt( (string) $station->last_seen_at ) ) ); ?></td>
					<td>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
							<?php chkm_workspace_form_fields( 'revoke_station', (int) $ws->id ); ?>
							<input type="hidden" name="station_id" value="<?php echo esc_attr( (string) $station->id ); ?>">
							<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Revoke', 'checkmate-checkin' ); ?></button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/**
 * The delete button for a workspace.
 *
 * @param object $ws Workspace row.
 */
function chkm_render_workspace_delete_form( $ws ) {
	$activities = chkm_count_workspace_events( (int) $ws->id );
	$history    = chkm_count_workspace_history( (int) $ws->id );
	$blocked    = $activities > 0 || $history > 0;
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
		<?php chkm_workspace_form_fields( 'delete', (int) $ws->id ); ?>
		<button type="submit" class="button button-link-delete" <?php disabled( $blocked ); ?> onclick="return window.confirm(this.getAttribute('data-confirm'));" data-confirm="<?php esc_attr_e( 'Delete this workspace with its roles and people list?', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Delete workspace', 'checkmate-checkin' ); ?></button>
		<span class="description">
			<?php
			if ( $activities ) {
				/* translators: %d: number of activities */
				echo esc_html( sprintf( _n( 'It has %d activity. Delete it first, or archive the workspace.', 'It has %d activities. Delete them first, or archive the workspace.', $activities, 'checkmate-checkin' ), $activities ) );
			} elseif ( $history ) {
				esc_html_e( 'It still has check-in history from deleted activities, so only Delete everything can remove it.', 'checkmate-checkin' );
			} else {
				esc_html_e( 'Only workspaces with no activities can be deleted.', 'checkmate-checkin' );
			}
			?>
		</span>
	</form>
	<?php if ( $blocked && chkm_may_force_delete_workspace( $ws ) ) : ?>
		<details class="chkm-force-delete">
			<summary><?php esc_html_e( 'Delete everything (owner and admins only)', 'checkmate-checkin' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php chkm_workspace_form_fields( 'force_delete', (int) $ws->id ); ?>
				<p><?php esc_html_e( 'Deletes this workspace now with all its activities, check-ins, registrations, signed permission slips, rooms, stations, team, messages and alerts. This can\'t be undone. Families keep their own household details and their place in other workspaces. Who did it, and how much was deleted, is kept in the site log.', 'checkmate-checkin' ); ?></p>
				<p>
					<label for="chkm-ws-force-name">
					<?php
					/* translators: %s: workspace name */
					echo esc_html( sprintf( __( 'Type the workspace\'s name, %s, to confirm', 'checkmate-checkin' ), $ws->name ) );
					?>
					</label><br>
					<input type="text" id="chkm-ws-force-name" name="confirm_name" class="regular-text" autocomplete="off" required>
				</p>
				<p>
					<label for="chkm-ws-force-reason"><?php esc_html_e( 'Reason (optional, kept in the log)', 'checkmate-checkin' ); ?></label><br>
					<input type="text" id="chkm-ws-force-reason" name="reason" class="regular-text" maxlength="200">
				</p>
				<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete workspace and everything in it', 'checkmate-checkin' ); ?></button>
			</form>
		</details>
	<?php endif; ?>
	<?php
}

/**
 * Oversight tab: what a WordPress admin, CheckMate Manager or organization
 * admin sees of a workspace they do not belong to. Name, owner and status
 * only, never its people or check-ins; emergency access is asked for here.
 *
 * @param object $ws Workspace row.
 */
function chkm_render_workspace_oversight_tab( $ws ) {
	$owner   = ! empty( $ws->owner_id ) ? get_userdata( (int) $ws->owner_id ) : null;
	$org     = chkm_get_organization( (int) $ws->organization_id );
	$grant   = chkm_active_grant( (int) $ws->id );
	$movable = chkm_organizations_enabled() ? array_values(
		array_filter(
			chkm_get_organizations(),
			function ( $row ) {
				return in_array( (int) $row->id, chkm_overseen_org_ids(), true );
			}
		)
	) : array();
	?>
	<p class="description"><?php esc_html_e( 'This workspace is private to its members. You see its name, owner and status, and can approve, move, archive, transfer or delete it. To see its people and check-ins, ask the owner to add you, or open emergency access below.', 'checkmate-checkin' ); ?></p>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Owner', 'checkmate-checkin' ); ?></th>
			<td><?php echo $owner ? esc_html( $owner->display_name . ' (' . $owner->user_email . ')' ) : esc_html__( 'Nobody', 'checkmate-checkin' ); ?></td>
		</tr>
		<?php if ( chkm_organizations_enabled() ) : ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Organization', 'checkmate-checkin' ); ?></th>
				<td><?php echo esc_html( $org ? $org->name : '' ); ?></td>
			</tr>
		<?php endif; ?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Type', 'checkmate-checkin' ); ?></th>
			<td><?php echo esc_html( chkm_workspace_type_label( $ws->ws_type ) ); ?></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Status', 'checkmate-checkin' ); ?></th>
			<td><?php echo esc_html( chkm_workspace_status_label( $ws->status ) ); ?></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Started', 'checkmate-checkin' ); ?></th>
			<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), (string) $ws->created_at ) ); ?></td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Transfer ownership', 'checkmate-checkin' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
		<?php chkm_workspace_form_fields( 'transfer', (int) $ws->id ); ?>
		<label for="chkm-ws-new-owner" class="screen-reader-text"><?php esc_html_e( 'New owner', 'checkmate-checkin' ); ?></label>
		<?php
		chkm_user_picker(
			array(
				'id'          => 'chkm-ws-new-owner',
				'name'        => 'owner',
				'scope'       => 'transfer',
				'workspace'   => (int) $ws->id,
				'placeholder' => __( 'Name, username or email', 'checkmate-checkin' ),
			)
		);
		?>
		<button type="submit" class="button"><?php esc_html_e( 'Make owner', 'checkmate-checkin' ); ?></button>
		<p class="description"><?php esc_html_e( 'The new owner becomes a Workspace admin. Everyone else keeps their role.', 'checkmate-checkin' ); ?></p>
	</form>

	<?php if ( count( $movable ) > 1 ) : ?>
		<h2><?php esc_html_e( 'Move to another organization', 'checkmate-checkin' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
			<?php chkm_workspace_form_fields( 'move', (int) $ws->id ); ?>
			<label for="chkm-ws-org" class="screen-reader-text"><?php esc_html_e( 'Organization', 'checkmate-checkin' ); ?></label>
			<select id="chkm-ws-org" name="organization_id">
				<?php foreach ( $movable as $row ) : ?>
					<option value="<?php echo esc_attr( (string) $row->id ); ?>" <?php selected( (int) $ws->organization_id, (int) $row->id ); ?>><?php echo esc_html( $row->name ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button"><?php esc_html_e( 'Move', 'checkmate-checkin' ); ?></button>
		</form>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Suspend', 'checkmate-checkin' ); ?></h2>
	<?php if ( 'suspended' === $ws->status ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
			<?php chkm_workspace_form_fields( 'unsuspend', (int) $ws->id ); ?>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Lift suspension', 'checkmate-checkin' ); ?></button>
		</form>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php chkm_workspace_form_fields( 'suspend', (int) $ws->id ); ?>
			<p><label for="chkm-ws-suspend-reason"><?php esc_html_e( 'Reason (sent to the owner, optional)', 'checkmate-checkin' ); ?></label></p>
			<textarea id="chkm-ws-suspend-reason" name="reason" rows="2" class="large-text"></textarea>
			<p class="description"><?php esc_html_e( 'Closes its links and screens to everyone, the owner included, until you lift it. Unlike archiving, only a site admin can undo it. Nothing is deleted.', 'checkmate-checkin' ); ?></p>
			<p><button type="submit" class="button"><?php esc_html_e( 'Suspend workspace', 'checkmate-checkin' ); ?></button></p>
		</form>
	<?php endif; ?>

	<?php chkm_render_workspace_stations( $ws ); ?>

	<h2><?php esc_html_e( 'Archive or delete', 'checkmate-checkin' ); ?></h2>
	<?php if ( ! in_array( $ws->status, array( 'draft', 'suspended' ), true ) ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
			<?php chkm_workspace_form_fields( 'archived' === $ws->status ? 'unarchive' : 'archive', (int) $ws->id ); ?>
			<button type="submit" class="button"><?php echo 'archived' === $ws->status ? esc_html__( 'Make active again', 'checkmate-checkin' ) : esc_html__( 'Archive workspace', 'checkmate-checkin' ); ?></button>
		</form>
	<?php endif; ?>
	<?php chkm_render_workspace_delete_form( $ws ); ?>

	<h2><?php esc_html_e( 'Emergency access', 'checkmate-checkin' ); ?></h2>
	<?php foreach ( chkm_pending_grants( (int) $ws->id ) as $request ) : ?>
		<?php
		if ( get_current_user_id() === (int) $request->user_id ) {
			continue;
		}
		$asker = get_userdata( (int) $request->user_id );
		?>
		<div class="notice notice-warning inline">
			<p>
				<?php
				/* translators: 1: person, 2: reason */
				echo esc_html( sprintf( __( '%1$s asks for emergency access. Reason: %2$s', 'checkmate-checkin' ), $asker ? $asker->display_name : '?', $request->reason ) );
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
				<?php chkm_workspace_form_fields( 'approve_emergency', (int) $ws->id ); ?>
				<input type="hidden" name="grant_id" value="<?php echo esc_attr( (string) $request->id ); ?>">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Approve', 'checkmate-checkin' ); ?></button>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
				<?php chkm_workspace_form_fields( 'decline_emergency', (int) $ws->id ); ?>
				<input type="hidden" name="grant_id" value="<?php echo esc_attr( (string) $request->id ); ?>">
				<button type="submit" class="button"><?php esc_html_e( 'Decline', 'checkmate-checkin' ); ?></button>
			</form>
		</div>
	<?php endforeach; ?>
	<?php if ( ! $grant && chkm_own_pending_grant( (int) $ws->id ) ) : ?>
		<p><?php esc_html_e( 'You asked for emergency access. It opens when another admin approves it.', 'checkmate-checkin' ); ?></p>
	<?php elseif ( $grant ) : ?>
		<p>
			<?php
			/* translators: %s: time */
			echo esc_html( sprintf( __( 'You have emergency access until %s. The owner was told and it is in the log.', 'checkmate-checkin' ), get_date_from_gmt( (string) $grant->expires_at, get_option( 'time_format' ) ) ) );
			?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php chkm_workspace_form_fields( 'end_emergency', (int) $ws->id ); ?>
			<button type="submit" class="button"><?php esc_html_e( 'End emergency access', 'checkmate-checkin' ); ?></button>
		</form>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php chkm_workspace_form_fields( 'emergency', (int) $ws->id ); ?>
			<p><label for="chkm-ws-reason"><?php esc_html_e( 'Why do you need to look inside?', 'checkmate-checkin' ); ?></label></p>
			<textarea id="chkm-ws-reason" name="reason" rows="3" class="large-text" required minlength="10"></textarea>
			<p class="description">
				<?php
				esc_html_e( 'For a safeguarding concern or when the owner cannot be reached. Access lasts one hour as a Workspace admin. The owner and the workspace admins get an email with your reason, and it is kept in the log.', 'checkmate-checkin' );
				if ( chkm_emergency_needs_approval() ) {
					echo ' ' . esc_html__( 'On this site another admin must approve it first.', 'checkmate-checkin' );
				}
				?>
			</p>
			<p><button type="submit" class="button button-secondary"><?php esc_html_e( 'Open emergency access', 'checkmate-checkin' ); ?></button></p>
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
	$rooms  = chkm_workspace_has_module( $ws, 'rooms' ) ? chkm_get_rooms( (int) $ws->id ) : array();
	?>
	<h2><?php esc_html_e( 'Add a person', 'checkmate-checkin' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
		<?php chkm_workspace_form_fields( 'add_person', (int) $ws->id ); ?>
		<label for="chkm-person"><?php esc_html_e( 'Name, username or email', 'checkmate-checkin' ); ?></label>
		<?php
		chkm_user_picker(
			array(
				'id'        => 'chkm-person',
				'name'      => 'user',
				'scope'     => 'people',
				'workspace' => (int) $ws->id,
			)
		);
		?>
		<?php chkm_render_role_select( $roles, 'member', 'aria-label="' . esc_attr__( 'Role', 'checkmate-checkin' ) . '"' ); ?>
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Add', 'checkmate-checkin' ); ?></button>
		<?php if ( count( $roles ) < count( $all ) ) : ?>
			<p class="description"><?php esc_html_e( 'You can hand out only roles whose permissions you hold yourself.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'For someone who already has an account on this site. Start typing and pick them from the list.', 'checkmate-checkin' ); ?></p>
	</form>

	<h2><?php esc_html_e( 'Invite by email', 'checkmate-checkin' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
		<?php chkm_workspace_form_fields( 'invite', (int) $ws->id ); ?>
		<label for="chkm-invite-email"><?php esc_html_e( 'Email', 'checkmate-checkin' ); ?></label>
		<input type="email" id="chkm-invite-email" name="email" class="regular-text" required autocomplete="off">
		<?php chkm_render_role_select( $roles, 'member', 'aria-label="' . esc_attr__( 'Role', 'checkmate-checkin' ) . '"' ); ?>
		<button type="submit" class="button"><?php esc_html_e( 'Send invite', 'checkmate-checkin' ); ?></button>
		<p class="description"><?php esc_html_e( 'For someone without an account yet. The link lets them create one, even when new accounts are invite only, and works for 14 days.', 'checkmate-checkin' ); ?></p>
	</form>
	<?php $invites = chkm_get_open_invites( (int) $ws->id ); ?>
	<?php if ( $invites ) : ?>
		<table class="widefat striped chkm-narrow-table">
			<thead><tr>
				<th><?php esc_html_e( 'Invited', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Role', 'checkmate-checkin' ); ?></th>
				<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'checkmate-checkin' ); ?></span></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $invites as $inv ) : ?>
				<tr>
					<td><?php echo esc_html( $inv->email ); ?></td>
					<td><?php echo esc_html( isset( $all[ $inv->role_key ] ) ? $all[ $inv->role_key ]->label : $inv->role_key ); ?></td>
					<td>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php chkm_workspace_form_fields( 'revoke_invite', (int) $ws->id ); ?>
							<input type="hidden" name="invite_id" value="<?php echo esc_attr( (string) $inv->id ); ?>">
							<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Withdraw', 'checkmate-checkin' ); ?></button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<h2><?php esc_html_e( 'People in this workspace', 'checkmate-checkin' ); ?></h2>
	<?php if ( ! $people ) : ?>
		<p><?php esc_html_e( 'No one has a role here yet. Add the owner as Workspace admin under Oversight.', 'checkmate-checkin' ); ?></p>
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
			$is_me   = (int) $person->user_id === $me;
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
					<?php if ( $rooms ) : ?>
						<?php chkm_render_person_rooms( $ws, $person, $rooms, $locked ); ?>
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
 * On the People tab: the rooms a person's role is limited to, and a form to
 * change them.
 *
 * @param object   $ws     Workspace row.
 * @param object   $person Row from chkm_get_workspace_people().
 * @param object[] $rooms  The workspace's rooms.
 * @param bool     $locked Whether the person can't be changed by the viewer.
 */
function chkm_render_person_rooms( $ws, $person, array $rooms, $locked ) {
	$mine  = chkm_parse_room_ids( (string) ( $person->room_ids ?? '' ) );
	$names = array();
	foreach ( $rooms as $room ) {
		if ( in_array( (int) $room->id, $mine, true ) ) {
			$names[] = $room->name;
		}
	}
	$label = $names ? implode( ', ', $names ) : __( 'All rooms', 'checkmate-checkin' );
	if ( chkm_can( 'edit_workspace', (int) $ws->id, (int) $person->user_id ) ) {
		$label  = __( 'All rooms (can edit the workspace)', 'checkmate-checkin' );
		$locked = true;
	}
	if ( $locked ) {
		echo '<p class="chkm-person-rooms description">' . esc_html( sprintf( /* translators: %s: room names */ __( 'Rooms: %s', 'checkmate-checkin' ), $label ) ) . '</p>';
		return;
	}
	?>
	<details class="chkm-person-rooms">
		<summary>
			<?php
			/* translators: %s: room names */
			echo esc_html( sprintf( __( 'Rooms: %s', 'checkmate-checkin' ), $label ) );
			?>
		</summary>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php chkm_workspace_form_fields( 'set_rooms', (int) $ws->id ); ?>
			<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $person->user_id ); ?>">
			<?php foreach ( $rooms as $room ) : ?>
				<label><input type="checkbox" name="room_ids[]" value="<?php echo esc_attr( (string) $room->id ); ?>" <?php checked( in_array( (int) $room->id, $mine, true ) ); ?>> <?php echo esc_html( $room->name ); ?></label>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'They see and check out only the children of the rooms ticked here on Who\'s here. Tick none for every room.', 'checkmate-checkin' ); ?></p>
			<button type="submit" class="button"><?php esc_html_e( 'Save rooms', 'checkmate-checkin' ); ?></button>
		</form>
	</details>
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
	$held  = array();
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
	$d    = json_decode( (string) $row->details, true );
	$d    = is_array( $d ) ? $d : array();
	$role = function ( $key ) use ( $roles ) {
		return isset( $roles[ $key ] ) ? $roles[ $key ]->label : (string) $key;
	};
	$who  = '';
	if ( 'user' === $row->object_type ) {
		$user = get_userdata( (int) $row->object_id );
		$who  = $user ? $user->display_name : '#' . (int) $row->object_id;
	}
	$perms = chkm_workspace_permissions();
	$names = function ( $keys ) use ( $perms ) {
		$out = array();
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
				? sprintf( /* translators: 1: person, 2: old role, 3: new role */ __( 'Changed %1$s from %2$s to %3$s.', 'checkmate-checkin' ), $who, $role( $d['from'] ), $role( $d['role'] ?? '' ) )
				: sprintf( /* translators: 1: person, 2: role */ __( 'Gave %1$s the role %2$s.', 'checkmate-checkin' ), $who, $role( $d['role'] ?? '' ) );
		case 'role_removed':
			/* translators: %s: person */
			return sprintf( __( 'Removed %s from the workspace.', 'checkmate-checkin' ), $who );
		case 'role_created':
			/* translators: %s: role */
			return sprintf( __( 'Added the role %s.', 'checkmate-checkin' ), $d['label'] ?? '' );
		case 'role_updated':
			$parts = array();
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
		case 'invite_sent':
			/* translators: 1: email, 2: role */
			return sprintf( __( 'Invited %1$s as %2$s.', 'checkmate-checkin' ), $d['email'] ?? '', $role( $d['role'] ?? '' ) );
		case 'invite_accepted':
			/* translators: 1: person, 2: role */
			return sprintf( __( '%1$s accepted an invite as %2$s.', 'checkmate-checkin' ), $who, $role( $d['role'] ?? '' ) );
		case 'invite_revoked':
			return __( 'Withdrew an invite.', 'checkmate-checkin' );
		case 'owner_set':
			/* translators: %s: person */
			return sprintf( __( 'Made %s the owner.', 'checkmate-checkin' ), $who );
		case 'emergency_access':
			/* translators: 1: person, 2: reason */
			return sprintf( __( '%1$s opened emergency access. Reason: %2$s', 'checkmate-checkin' ), $who, $d['reason'] ?? '' );
		case 'emergency_access_ended':
			/* translators: %s: person */
			return sprintf( __( '%s ended emergency access.', 'checkmate-checkin' ), $who );
		case 'emergency_view':
			/* translators: 1: person, 2: page */
			return sprintf( __( '%1$s viewed %2$s with emergency access.', 'checkmate-checkin' ), $who, $d['page'] ?? '' );
		case 'workspace_suspended':
			/* translators: %s: reason */
			return '' !== (string) ( $d['reason'] ?? '' ) ? sprintf( __( 'Suspended by a site admin. Reason: %s', 'checkmate-checkin' ), $d['reason'] ) : __( 'Suspended by a site admin.', 'checkmate-checkin' );
		case 'workspace_unsuspended':
			return __( 'Suspension lifted.', 'checkmate-checkin' );
		case 'room_saved':
			/* translators: %s: room name */
			return sprintf( __( 'Saved the room %s.', 'checkmate-checkin' ), $d['name'] ?? '' );
		case 'room_deleted':
			return __( 'Removed a room.', 'checkmate-checkin' );
		case 'room_moved':
			$from = chkm_get_room( (int) ( $d['from'] ?? 0 ) );
			$to   = chkm_get_room( (int) ( $d['to'] ?? 0 ) );
			/* translators: 1: child's name, 2: room, 3: room */
			return sprintf( __( 'Moved %1$s from %2$s to %3$s.', 'checkmate-checkin' ), $d['name'] ?? '', $from ? $from->name : '?', $to ? $to->name : '?' );
		case 'roster_weeks_set':
			/* translators: %d: weeks */
			return sprintf( _n( 'Set "Not seen lately" to %d week.', 'Set "Not seen lately" to %d weeks.', (int) ( $d['weeks'] ?? 0 ), 'checkmate-checkin' ), (int) ( $d['weeks'] ?? 0 ) );
		case 'station_created':
			/* translators: %s: station name */
			return sprintf( __( 'Made a device the check-in station %s.', 'checkmate-checkin' ), $d['label'] ?? '' );
		case 'station_revoked':
			/* translators: %s: station name */
			return sprintf( __( 'Revoked the check-in station %s.', 'checkmate-checkin' ), $d['label'] ?? '' );
		case 'station_exited':
			/* translators: %s: station name */
			return sprintf( __( 'The check-in station %s was ended on its device with its PIN.', 'checkmate-checkin' ), $d['label'] ?? '' );
		case 'emergency_requested':
			/* translators: 1: person, 2: reason */
			return sprintf( __( '%1$s asked for emergency access. Reason: %2$s', 'checkmate-checkin' ), $who, $d['reason'] ?? '' );
		case 'emergency_declined':
			/* translators: %s: person */
			return sprintf( __( 'Emergency access for %s was declined.', 'checkmate-checkin' ), $who );
		case 'parent_messaged':
			if ( '' === (string) ( $d['person'] ?? '' ) ) {
				/* translators: 1: family, 2: how it arrived, 3: message */
				return sprintf( __( 'Messaged %1$s (%2$s): "%3$s"', 'checkmate-checkin' ), $d['family'] ?? '', $d['how'] ?? '', $d['message'] ?? '' );
			}
			/* translators: 1: family, 2: person checked in, 3: how it arrived, 4: message */
			return sprintf( __( 'Messaged %1$s about %2$s (%3$s): "%4$s"', 'checkmate-checkin' ), $d['family'] ?? '', $d['person'] ?? '', $d['how'] ?? '', $d['message'] ?? '' );
		case 'family_replied':
			if ( '' === (string) ( $d['person'] ?? '' ) ) {
				/* translators: 1: family, 2: the reply */
				return sprintf( __( '%1$s wrote: "%2$s"', 'checkmate-checkin' ), $d['family'] ?? '', $d['message'] ?? '' );
			}
			/* translators: 1: family, 2: people the conversation is about, 3: the reply */
			return sprintf( __( '%1$s replied about %2$s: "%3$s"', 'checkmate-checkin' ), $d['family'] ?? '', $d['person'] ?? '', $d['message'] ?? '' );
		case 'conversation_deleted':
			/* translators: 1: family, 2: number of messages */
			return sprintf( _n( 'Deleted the conversation with %1$s (%2$d message).', 'Deleted the conversation with %1$s (%2$d messages).', (int) ( $d['messages'] ?? 0 ), 'checkmate-checkin' ), $d['family'] ?? '', (int) ( $d['messages'] ?? 0 ) );
		case 'team_message':
			/* translators: %s: message */
			return sprintf( __( 'Wrote to the team: "%s"', 'checkmate-checkin' ), $d['message'] ?? '' );
		case 'group_message_sent':
		case 'group_message_practice':
			/* translators: 1: who it went to, 2: number of families, 3: message */
			return sprintf( __( 'Sent a group message to %1$s (%2$d): "%3$s"', 'checkmate-checkin' ), $d['audience'] ?? '', (int) ( $d['families'] ?? 0 ), $d['message'] ?? '' );
		case 'clearance_saved':
			$kinds = chkm_clearance_kinds();
			/* translators: 1: background check or training, 2: person */
			return sprintf( __( 'Updated the %1$s of %2$s.', 'checkmate-checkin' ), strtolower( $kinds[ $d['kind'] ?? '' ] ?? '' ), $d['name'] ?? '' );
		case 'sync_settings_saved':
			$names = chkm_sync_providers();
			return '' === (string) ( $d['provider'] ?? '' ) ? __( 'Turned off syncing with Planning Center or Breeze.', 'checkmate-checkin' ) : sprintf( /* translators: %s: Planning Center or Breeze */ __( 'Set up syncing with %s.', 'checkmate-checkin' ), $names[ $d['provider'] ] ?? '' );
		case 'clearance_settings_saved':
			return __( 'Changed who needs background checks and training.', 'checkmate-checkin' );
		case 'pickup_shared':
			/* translators: 1: person picking up, 2: activity */
			return empty( $d['name'] ) ? __( 'Shared a pickup code.', 'checkmate-checkin' ) : sprintf( __( 'Shared a pickup code with %1$s (%2$s).', 'checkmate-checkin' ), $d['name'], $d['activity'] ?? '' );
		case 'pickup_share_stopped':
			/* translators: 1: person picking up, 2: activity */
			return empty( $d['name'] ) ? __( 'Stopped sharing a pickup code.', 'checkmate-checkin' ) : sprintf( __( 'Stopped sharing a pickup code with %1$s (%2$s).', 'checkmate-checkin' ), $d['name'], $d['activity'] ?? '' );
		case 'pickup_verified':
			/* translators: %s: name */
			return empty( $d['name'] ) ? __( 'Verified someone for pickup.', 'checkmate-checkin' ) : sprintf( __( 'Verified %s for pickup.', 'checkmate-checkin' ), $d['name'] );
		case 'pickup_unverified':
			/* translators: %s: name */
			return empty( $d['name'] ) ? __( 'Removed a pickup verification.', 'checkmate-checkin' ) : sprintf( __( 'Removed the pickup verification of %s.', 'checkmate-checkin' ), $d['name'] );
		case 'pickup_pass_completed':
			/* translators: 1: names, 2: person picking up, 3: activity */
			return sprintf( __( 'Handed %1$s to %2$s at %3$s with a pickup pass.', 'checkmate-checkin' ), implode( ', ', (array) ( $d['names'] ?? array() ) ), $d['name'] ?? '', $d['title'] ?? '' );
		case 'activity_codes_paused':
			/* translators: %s: activity */
			return sprintf( __( 'Too many wrong codes at %s: codes typed on phones are paused for up to 10 minutes. Staff and stations still work.', 'checkmate-checkin' ), $d['title'] ?? '' );
		case 'room_checked_out':
			/* translators: 1: number of people, 2: room or activity */
			return sprintf( _n( 'Checked out %1$d person still in %2$s at once.', 'Checked out %1$d people still in %2$s at once.', (int) ( $d['people'] ?? 0 ), 'checkmate-checkin' ), (int) ( $d['people'] ?? 0 ), '' !== (string) ( $d['room'] ?? '' ) ? $d['room'] : ( $d['activity'] ?? '' ) );
		case 'headcount_saved':
			/* translators: 1: area, 2: number counted */
			return sprintf( __( 'Saved a headcount: %1$s %2$d.', 'checkmate-checkin' ), $d['area'] ?? '', (int) ( $d['count'] ?? 0 ) );
		case 'headcount_removed':
			/* translators: 1: area, 2: number counted */
			return sprintf( __( 'Removed a headcount: %1$s %2$d.', 'checkmate-checkin' ), $d['area'] ?? '', (int) ( $d['count'] ?? 0 ) );
		case 'followup_saved':
			$statuses = chkm_followup_statuses();
			if ( 'lapsed' === ( $d['list'] ?? '' ) ) {
				/* translators: %s: follow-up status */
				return sprintf( __( 'Set the follow-up of someone not seen lately to %s.', 'checkmate-checkin' ), $statuses[ $d['status'] ?? '' ] ?? '' );
			}
			/* translators: %s: follow-up status */
			return sprintf( __( 'Set a first-time guest\'s follow-up to %s.', 'checkmate-checkin' ), $statuses[ $d['status'] ?? '' ] ?? '' );
		case 'photo_taken_by_staff':
			return 'adult' === ( $d['kind'] ?? '' ) ? __( 'Took a photo of a pickup adult at check-in.', 'checkmate-checkin' ) : __( 'Took a photo of a family member at check-in.', 'checkmate-checkin' );
		case 'slip_waived':
			/* translators: %d: children */
			return sprintf( _n( 'Checked in %d child without a signed permission slip.', 'Checked in %d children without a signed permission slip.', (int) ( $d['people'] ?? 0 ), 'checkmate-checkin' ), (int) ( $d['people'] ?? 0 ) );
		case 'rooms_limited':
			$names = array();
			foreach ( chkm_parse_room_ids( (string) ( $d['rooms'] ?? '' ) ) as $room_id ) {
				$room    = chkm_get_room( $room_id );
				$names[] = $room ? $room->name : '#' . $room_id;
			}
			/* translators: 1: person, 2: rooms */
			return $names ? sprintf( __( 'Limited %1$s to the rooms %2$s.', 'checkmate-checkin' ), $who, implode( ', ', $names ) ) : sprintf( /* translators: %s: person */ __( 'Let %s work in every room.', 'checkmate-checkin' ), $who );
		case 'families_imported':
			/* translators: 1: new households, 2: households that got new details, 3: people added */
			return sprintf( __( 'Imported families from a CSV file: %1$d new households, %2$d updated, %3$d people added.', 'checkmate-checkin' ), (int) ( $d['created'] ?? 0 ), (int) ( $d['updated'] ?? 0 ), (int) ( $d['people'] ?? 0 ) );
		case 'families_exported':
			/* translators: %d: number of families */
			return sprintf( __( 'Downloaded the families list as CSV (%d families).', 'checkmate-checkin' ), (int) ( $d['rows'] ?? 0 ) );
		case 'report_exported':
			$kinds = array(
				'attendance'    => __( 'attendance', 'checkmate-checkin' ),
				'registrations' => __( 'registrations', 'checkmate-checkin' ),
				'roster'        => __( 'a class roster', 'checkmate-checkin' ),
			);
			/* translators: 1: attendance or registrations, 2: what the file covers, 3: number of rows */
			return sprintf( __( 'Exported %1$s as CSV (%2$s, %3$d rows).', 'checkmate-checkin' ), $kinds[ $d['kind'] ?? '' ] ?? '', $d['covers'] ?? '', (int) ( $d['rows'] ?? 0 ) );
		case 'template_saved':
			/* translators: %s: template name */
			return sprintf( __( 'Saved as the template %s.', 'checkmate-checkin' ), $d['label'] ?? '' );
	}
	/**
	 * The sentence for a workspace Log entry CheckMate itself doesn't know,
	 * such as one an add-on wrote with chkm_log().
	 *
	 * @param string $text Default: the entry's action key.
	 * @param object $row  Log row (action, details, ...).
	 * @param array  $d    Its details, decoded.
	 */
	return (string) apply_filters( 'chkm_log_entry_text', (string) $row->action, $row, $d );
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
