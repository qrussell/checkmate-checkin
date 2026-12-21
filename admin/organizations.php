<?php
/**
 * CheckMate → Organizations (only when the organization layer is on in
 * CheckMate → Settings).
 *
 * Who sees what:
 * - Administrators and CheckMate Managers see every organization, add and
 *   delete organizations, and choose each one's admins.
 * - Organization admins see only their own organizations: rename them, see
 *   their workspaces (name, owner and status, never their people) and approve
 *   their drafts. They cannot add or remove
 *   organization admins, so nobody hands out more than they hold.
 * Every handler checks again on the server.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Admin URL of the organizations screen, with optional query args. */
function chkm_orgs_admin_url( array $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'chkm-organizations' ), $args ), admin_url( 'admin.php' ) );
}

add_action( 'admin_enqueue_scripts', 'chkm_orgs_assets' );
/**
 * Styles for the organizations screen.
 *
 * @param string $hook Current admin page hook.
 */
function chkm_orgs_assets( $hook ) {
	if ( '' !== chkm_admin_hook( 'orgs' ) && chkm_admin_hook( 'orgs' ) === $hook ) {
		wp_enqueue_style( 'chkm-admin', CHKM_URL . 'assets/admin.css', array(), CHKM_VERSION );
		chkm_enqueue_branding_admin();
	}
}

/**
 * Back to the organizations screen with a notice.
 *
 * @param int    $org_id Organization id (0 for the list).
 * @param string $notice Notice flag.
 */
function chkm_org_redirect( $org_id, $notice ) {
	$args = array( 'chkm_notice' => $notice );
	if ( $org_id ) {
		$args['org'] = $org_id;
	}
	wp_safe_redirect( chkm_orgs_admin_url( $args ) );
	exit;
}

/**
 * Workspaces of one organization, drafts first.
 *
 * @param int $org_id Organization id.
 * @return object[]
 */
function chkm_get_org_workspaces( $org_id ) {
	global $wpdb;
	$table = chkm_table( 'workspaces' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE organization_id = %d ORDER BY status = 'draft' DESC, name ASC", absint( $org_id ) ) );
}

add_action( 'admin_post_chkm_org', 'chkm_handle_org' );
/** Form handler for the organizations screen, by "op". */
function chkm_handle_org() {
	check_admin_referer( 'chkm_org' );
	if ( ! chkm_organizations_enabled() ) {
		chkm_forbidden();
	}
	$post    = wp_unslash( $_POST );
	$op      = sanitize_key( $post['op'] ?? '' );
	$org_id  = absint( $post['org_id'] ?? 0 );
	$manager = chkm_oversees_all_workspaces();

	if ( 'create' === $op ) {
		if ( ! $manager ) {
			chkm_forbidden();
		}
		$new = chkm_create_organization(
			array(
				'name'     => $post['name'] ?? '',
				'org_type' => sanitize_key( $post['org_type'] ?? '' ),
			)
		);
		if ( $new ) {
			chkm_log( 'org_created', null, 'organization', $new, array( 'name' => sanitize_text_field( $post['name'] ?? '' ) ) );
		}
		chkm_org_redirect( (int) $new, $new ? 'created' : 'no_name' );
	}

	$org = chkm_get_organization( $org_id );
	if ( ! $org ) {
		wp_die( esc_html__( 'This organization was not found.', 'checkmate-checkin' ), 404 );
	}
	$runs = $manager || chkm_is_org_admin( $org_id );

	switch ( $op ) {
		case 'update':
			if ( ! $runs ) {
				chkm_forbidden();
			}
			chkm_update_organization(
				$org_id,
				array(
					'name'     => $post['name'] ?? '',
					'org_type' => sanitize_key( $post['org_type'] ?? '' ),
				)
			);
			if ( isset( $post['branding'] ) ) {
				chkm_save_org_branding_settings( $org_id, $post['branding'] );
			}
			chkm_org_redirect( $org_id, 'saved' );
			break;

		case 'add_admin':
			if ( ! $manager ) {
				chkm_forbidden();
			}
			$user = chkm_picked_user( $post, 'user' );
			if ( ! $user ) {
				chkm_org_redirect( $org_id, 'no_user' );
			}
			chkm_org_redirect( $org_id, chkm_add_org_admin( $org_id, (int) $user->ID ) ? 'admin_added' : 'already' );
			break;

		case 'remove_admin':
			if ( ! $manager ) {
				chkm_forbidden();
			}
			chkm_remove_org_admin( $org_id, absint( $post['user_id'] ?? 0 ) );
			chkm_org_redirect( $org_id, 'admin_removed' );
			break;

		case 'approve':
			$ws = chkm_get_workspace( absint( $post['workspace_id'] ?? 0 ) );
			if ( ! $ws || (int) $ws->organization_id !== $org_id || ! chkm_oversees_workspace( $ws ) ) {
				chkm_forbidden();
			}
			chkm_org_redirect( $org_id, chkm_approve_workspace( $ws ) ? 'approved' : 'error' );
			break;

		case 'delete':
			if ( ! $manager ) {
				chkm_forbidden();
			}
			if ( chkm_delete_organization( $org_id ) ) {
				chkm_org_redirect( 0, 'deleted' );
			}
			chkm_org_redirect( $org_id, 'not_deleted' );
			break;
	}
	wp_die( esc_html__( 'Unknown request.', 'checkmate-checkin' ), 400 );
}

/** Notice text for a chkm_notice flag. */
function chkm_orgs_notice( $notice ) {
	$messages = array(
		'created'       => array( 'success', __( 'Organization added. Give it an admin below; they can then add its workspaces.', 'checkmate-checkin' ) ),
		'saved'         => array( 'success', __( 'Organization saved.', 'checkmate-checkin' ) ),
		'admin_added'   => array( 'success', __( 'Organization admin added.', 'checkmate-checkin' ) ),
		'admin_removed' => array( 'success', __( 'Organization admin removed.', 'checkmate-checkin' ) ),
		'already'       => array( 'error', __( 'That person is already an admin of this organization.', 'checkmate-checkin' ) ),
		'approved'      => array( 'success', __( 'Workspace approved. It is live now.', 'checkmate-checkin' ) ),
		'deleted'       => array( 'success', __( 'Organization deleted.', 'checkmate-checkin' ) ),
		'not_deleted'   => array( 'error', __( 'Only an organization with no workspaces, other than the main one, can be deleted. Move or delete its workspaces first.', 'checkmate-checkin' ) ),
		'no_name'       => array( 'error', __( 'Give it a name.', 'checkmate-checkin' ) ),
		'no_user'       => array( 'error', __( 'No account has that username or email. The person needs an account first.', 'checkmate-checkin' ) ),
		'error'         => array( 'error', __( 'That could not be saved.', 'checkmate-checkin' ) ),
	);
	if ( isset( $messages[ $notice ] ) ) {
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $notice ][0] ), esc_html( $messages[ $notice ][1] ) );
	}
}

/**
 * The hidden fields every organization form carries.
 *
 * @param string $op     Operation.
 * @param int    $org_id Organization id.
 */
function chkm_org_form_fields( $op, $org_id = 0 ) {
	?>
	<input type="hidden" name="action" value="chkm_org">
	<input type="hidden" name="op" value="<?php echo esc_attr( $op ); ?>">
	<input type="hidden" name="org_id" value="<?php echo esc_attr( (string) $org_id ); ?>">
	<?php
	wp_nonce_field( 'chkm_org' );
}

/**
 * Organization type dropdown.
 *
 * @param string $current Selected type.
 */
function chkm_render_org_type_select( $current ) {
	echo '<select name="org_type" id="chkm-org-type">';
	foreach ( chkm_organization_types() as $key => $label ) {
		printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $key ), selected( $current, $key, false ), esc_html( $label ) );
	}
	echo '</select>';
}

/** The organizations screen: the list, or one organization. */
function chkm_render_organizations_page() {
	if ( ! current_user_can( 'chkm_org_area' ) || ! chkm_organizations_enabled() ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only routing and flags.
	$notice = isset( $_GET['chkm_notice'] ) ? sanitize_key( $_GET['chkm_notice'] ) : '';
	$org_id = isset( $_GET['org'] ) ? absint( $_GET['org'] ) : 0;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$visible = chkm_overseen_org_ids();
	echo '<div class="wrap chkm-orgs">';
	if ( $org_id && in_array( $org_id, $visible, true ) ) {
		chkm_render_org_edit( chkm_get_organization( $org_id ), $notice );
	} else {
		chkm_render_orgs_list( $visible, $notice );
	}
	echo '</div>';
}

/**
 * The organizations the current user runs.
 *
 * @param int[]  $ids    Organization ids to show.
 * @param string $notice Notice flag.
 */
function chkm_render_orgs_list( array $ids, $notice ) {
	$manager = chkm_oversees_all_workspaces();
	$main    = chkm_default_organization_id();
	$orgs    = array_filter(
		chkm_get_organizations(),
		function ( $org ) use ( $ids ) {
			return in_array( (int) $org->id, $ids, true );
		}
	);
	?>
	<h1><?php esc_html_e( 'Organizations', 'checkmate-checkin' ); ?></h1>
	<?php chkm_orgs_notice( $notice ); ?>
	<p class="description"><?php esc_html_e( 'Each organization has its own admins, who add and run its workspaces and approve drafts started in it. Households are shared by the whole site.', 'checkmate-checkin' ); ?></p>
	<table class="widefat striped chkm-narrow-table">
		<thead><tr>
			<th><?php esc_html_e( 'Organization', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Admins', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Workspaces', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Waiting for approval', 'checkmate-checkin' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $orgs as $org ) : ?>
			<?php
			$spaces = chkm_get_org_workspaces( (int) $org->id );
			$drafts = count(
				array_filter(
					$spaces,
					function ( $ws ) {
						return 'draft' === $ws->status;
					}
				)
			);
			?>
			<tr>
				<td>
					<a href="<?php echo esc_url( chkm_orgs_admin_url( array( 'org' => $org->id ) ) ); ?>"><strong><?php echo esc_html( $org->name ); ?></strong></a>
					<?php if ( (int) $org->id === $main ) : ?>
						<span class="description"><?php esc_html_e( '(main)', 'checkmate-checkin' ); ?></span>
					<?php endif; ?>
					<br><span class="description"><?php echo esc_html( chkm_organization_types()[ $org->org_type ] ?? $org->org_type ); ?></span>
				</td>
				<td><?php echo esc_html( implode( ', ', wp_list_pluck( chkm_get_org_admins( (int) $org->id ), 'display_name' ) ) ); ?></td>
				<td><?php echo esc_html( (string) count( $spaces ) ); ?></td>
				<td><?php echo $drafts ? '<strong>' . esc_html( (string) $drafts ) . '</strong>' : '0'; ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( $manager ) : ?>
		<h2><?php esc_html_e( 'Add an organization', 'checkmate-checkin' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
			<?php chkm_org_form_fields( 'create' ); ?>
			<label for="chkm-org-name"><?php esc_html_e( 'Name', 'checkmate-checkin' ); ?></label>
			<input type="text" id="chkm-org-name" name="name" class="regular-text" required placeholder="<?php esc_attr_e( 'Little Lambs Preschool', 'checkmate-checkin' ); ?>">
			<label for="chkm-org-type"><?php esc_html_e( 'Type', 'checkmate-checkin' ); ?></label>
			<?php chkm_render_org_type_select( 'church' ); ?>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Add organization', 'checkmate-checkin' ); ?></button>
		</form>
	<?php endif; ?>
	<?php
}

/**
 * One organization: name and type, admins, workspaces and drafts.
 *
 * @param object $org    Organization row.
 * @param string $notice Notice flag.
 */
function chkm_render_org_edit( $org, $notice ) {
	$manager = chkm_oversees_all_workspaces();
	$admins  = chkm_get_org_admins( (int) $org->id );
	$spaces  = chkm_get_org_workspaces( (int) $org->id );
	?>
	<h1><?php echo esc_html( $org->name ); ?></h1>
	<p><a href="<?php echo esc_url( chkm_orgs_admin_url() ); ?>">&larr; <?php esc_html_e( 'All organizations', 'checkmate-checkin' ); ?></a></p>
	<?php chkm_orgs_notice( $notice ); ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php chkm_org_form_fields( 'update', (int) $org->id ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="chkm-org-name"><?php esc_html_e( 'Name', 'checkmate-checkin' ); ?></label></th>
				<td><input type="text" id="chkm-org-name" name="name" class="regular-text" required value="<?php echo esc_attr( $org->name ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="chkm-org-type"><?php esc_html_e( 'Type', 'checkmate-checkin' ); ?></label></th>
				<td><?php chkm_render_org_type_select( $org->org_type ); ?></td>
			</tr>
			<?php chkm_render_branding_fields( 'branding', chkm_get_org_branding_settings( (int) $org->id ), true ); ?>
		</table>
		<?php submit_button( __( 'Save organization', 'checkmate-checkin' ) ); ?>
	</form>

	<h2><?php esc_html_e( 'Workspaces', 'checkmate-checkin' ); ?></h2>
	<?php if ( ! $spaces ) : ?>
		<p><?php esc_html_e( 'No workspaces yet.', 'checkmate-checkin' ); ?> <a href="<?php echo esc_url( chkm_workspaces_admin_url( array( 'action' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add one', 'checkmate-checkin' ); ?></a></p>
	<?php else : ?>
		<table class="widefat striped chkm-narrow-table">
			<thead><tr>
				<th><?php esc_html_e( 'Workspace', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Owner', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Status', 'checkmate-checkin' ); ?></th>
				<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'checkmate-checkin' ); ?></span></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $spaces as $ws ) : ?>
				<tr>
				<?php
				$ws_url = chkm_workspaces_admin_url(
					array(
						'action'    => 'edit',
						'workspace' => $ws->id,
					)
				);
				?>
					<td><a href="<?php echo esc_url( $ws_url ); ?>"><?php chkm_render_workspace_badge( $ws ); ?></a></td>
					<td>
						<?php
						$owner = ! empty( $ws->owner_id ) ? get_userdata( (int) $ws->owner_id ) : null;
						echo esc_html( $owner ? $owner->display_name : '' );
						?>
					</td>
					<td>
						<?php
						if ( 'draft' === $ws->status ) {
							$creator = $ws->created_by ? get_userdata( (int) $ws->created_by ) : null;
							echo '<strong>' . esc_html__( 'Draft, waiting for approval', 'checkmate-checkin' ) . '</strong>';
							if ( $creator ) {
								/* translators: %s: person */
								echo '<br><span class="description">' . esc_html( sprintf( __( 'Started by %s', 'checkmate-checkin' ), $creator->display_name ) ) . '</span>';
							}
						} else {
							echo esc_html( 'archived' === $ws->status ? __( 'Archived', 'checkmate-checkin' ) : __( 'Live', 'checkmate-checkin' ) );
						}
						?>
					</td>
					<td>
						<?php if ( 'draft' === $ws->status ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php chkm_org_form_fields( 'approve', (int) $org->id ); ?>
								<input type="hidden" name="workspace_id" value="<?php echo esc_attr( (string) $ws->id ); ?>">
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Approve', 'checkmate-checkin' ); ?></button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Organization admins', 'checkmate-checkin' ); ?></h2>
	<p class="description"><?php esc_html_e( 'They add workspaces to this organization, approve its drafts and can transfer, archive or delete them. Like Administrators, they see a workspace by name, owner and status only unless they are a member of it or open emergency access. Only Administrators and CheckMate Managers choose them.', 'checkmate-checkin' ); ?></p>
	<?php if ( $admins ) : ?>
		<table class="widefat striped chkm-narrow-table">
			<tbody>
			<?php foreach ( $admins as $admin ) : ?>
				<tr>
					<td><strong><?php echo esc_html( $admin->display_name ); ?></strong><br><span class="description"><?php echo esc_html( $admin->user_login . ' · ' . $admin->user_email ); ?></span></td>
					<td>
						<?php if ( $manager ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php chkm_org_form_fields( 'remove_admin', (int) $org->id ); ?>
								<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $admin->user_id ); ?>">
								<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php else : ?>
		<p><?php esc_html_e( 'No organization admins yet. Administrators and CheckMate Managers run it until one is added.', 'checkmate-checkin' ); ?></p>
	<?php endif; ?>
	<?php if ( $manager ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
			<?php chkm_org_form_fields( 'add_admin', (int) $org->id ); ?>
			<label for="chkm-org-admin"><?php esc_html_e( 'Name, username or email', 'checkmate-checkin' ); ?></label>
			<?php
			chkm_user_picker(
				array(
					'id'    => 'chkm-org-admin',
					'name'  => 'user',
					'scope' => 'org_admin',
				)
			);
			?>
			<button type="submit" class="button"><?php esc_html_e( 'Add admin', 'checkmate-checkin' ); ?></button>
		</form>

		<?php if ( chkm_default_organization_id() !== (int) $org->id ) : ?>
			<h2><?php esc_html_e( 'Delete', 'checkmate-checkin' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
				<?php chkm_org_form_fields( 'delete', (int) $org->id ); ?>
				<button type="submit" class="button button-link-delete" onclick="return window.confirm(this.getAttribute('data-confirm'));" data-confirm="<?php esc_attr_e( 'Delete this organization and its list of admins?', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Delete organization', 'checkmate-checkin' ); ?></button>
				<span class="description"><?php esc_html_e( 'Only organizations with no workspaces can be deleted.', 'checkmate-checkin' ); ?></span>
			</form>
		<?php endif; ?>
	<?php endif; ?>
	<?php
}
