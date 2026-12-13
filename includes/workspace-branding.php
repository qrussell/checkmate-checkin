<?php
/**
 * A workspace's own branding: its logo and colors on its pages, emails and
 * posters, over the site's and its organization's.
 *
 * A site setting decides whether workspaces may have their own branding:
 * not allowed, allowed after a site admin or organization admin approves it
 * ("ask first", the default), or allowed. With "ask first", what the owner
 * saves waits as a request, and the workspace keeps its current look until
 * someone who oversees it approves. Going back to "Same as the site" never
 * needs approval.
 *
 * @package CheckMate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CHKM_WS_BRANDING_OPTION', 'chkm_ws_branding' );
define( 'CHKM_WS_BRANDING_POLICY_OPTION', 'chkm_ws_branding_policy' );

/**
 * Whether workspaces may have their own branding.
 *
 * @return array<string,string>
 */
function chkm_ws_branding_policies() {
	return array(
		'no'  => __( 'Not allowed: every workspace uses the site or organization branding', 'checkmate-checkin' ),
		'ask' => __( 'Ask first: a workspace owner asks, and a site or organization admin approves', 'checkmate-checkin' ),
		'yes' => __( 'Allowed: workspace owners set their own branding', 'checkmate-checkin' ),
	);
}

/**
 * The site's choice ("ask" until someone changes it).
 *
 * @return string no, ask or yes.
 */
function chkm_ws_branding_policy() {
	$policy = (string) get_option( CHKM_WS_BRANDING_POLICY_OPTION, 'ask' );
	return isset( chkm_ws_branding_policies()[ $policy ] ) ? $policy : 'ask';
}

/**
 * Clean the site's choice (register_setting).
 *
 * @param mixed $value Raw value.
 * @return string
 */
function chkm_clean_ws_branding_policy( $value ) {
	$value = sanitize_key( (string) $value );
	return isset( chkm_ws_branding_policies()[ $value ] ) ? $value : 'ask';
}

/**
 * A workspace's branding record.
 *
 * @param int $ws_id Workspace id.
 * @return array{live:array|null,pending:array|null,by:int,at:int}
 */
function chkm_get_ws_branding( $ws_id ) {
	$all = (array) get_option( CHKM_WS_BRANDING_OPTION, array() );
	$row = (array) ( $all[ absint( $ws_id ) ] ?? array() );
	return array(
		'live'    => ! empty( $row['live'] ) ? chkm_clean_branding( $row['live'], true ) : null,
		'pending' => ! empty( $row['pending'] ) ? chkm_clean_branding( $row['pending'], true ) : null,
		'by'      => absint( $row['by'] ?? 0 ),
		'at'      => absint( $row['at'] ?? 0 ),
	);
}

/**
 * Store a workspace's branding record.
 *
 * @param int   $ws_id Workspace id.
 * @param array $row   From chkm_get_ws_branding().
 */
function chkm_put_ws_branding( $ws_id, array $row ) {
	$all = (array) get_option( CHKM_WS_BRANDING_OPTION, array() );
	if ( empty( $row['live'] ) && empty( $row['pending'] ) ) {
		unset( $all[ absint( $ws_id ) ] );
	} else {
		$all[ absint( $ws_id ) ] = $row;
	}
	update_option( CHKM_WS_BRANDING_OPTION, $all, false );
	unset( $GLOBALS['chkm_ws_branding_cache'] );
}

/**
 * The branding a workspace shows now, or null when it uses the site's or
 * its organization's (none set, or the site does not allow it).
 *
 * @param int $ws_id Workspace id.
 * @return array|null From chkm_clean_branding().
 */
function chkm_ws_branding_live( $ws_id ) {
	$ws_id = absint( $ws_id );
	if ( ! $ws_id || 'no' === chkm_ws_branding_policy() ) {
		return null;
	}
	$cache = &$GLOBALS['chkm_ws_branding_cache'];
	if ( ! is_array( $cache ) ) {
		$cache = array();
	}
	if ( ! array_key_exists( $ws_id, $cache ) ) {
		$live            = chkm_get_ws_branding( $ws_id )['live'];
		$cache[ $ws_id ] = ( $live && 'inherit' !== $live['source'] ) ? $live : null;
	}
	return $cache[ $ws_id ];
}

/**
 * Save what a workspace owner chose: at once when the site allows it, or
 * when they oversee the workspace themselves; as a request with "ask first".
 *
 * @param object $ws    Workspace row.
 * @param mixed  $input Raw branding fields.
 * @return string saved, requested or refused.
 */
function chkm_save_ws_branding( $ws, $input ) {
	$policy = chkm_ws_branding_policy();
	$new    = chkm_clean_branding( $input, true );
	$row    = chkm_get_ws_branding( (int) $ws->id );
	if ( 'inherit' === $new['source'] ) {
		// Back to the site's look: never needs approval.
		chkm_put_ws_branding( (int) $ws->id, array() );
		return 'saved';
	}
	if ( 'no' === $policy ) {
		return 'refused';
	}
	if ( 'yes' === $policy || chkm_oversees_workspace( $ws ) ) {
		$row['live']    = $new;
		$row['pending'] = null;
		chkm_put_ws_branding( (int) $ws->id, $row );
		return 'saved';
	}
	$row['pending'] = $new;
	$row['by']      = get_current_user_id();
	$row['at']      = time();
	chkm_put_ws_branding( (int) $ws->id, $row );
	chkm_notify_ws_branding_request( $ws );
	return 'requested';
}

/**
 * Approve a workspace's branding request.
 *
 * @param object $ws Workspace row.
 * @return bool
 */
function chkm_approve_ws_branding( $ws ) {
	$row = chkm_get_ws_branding( (int) $ws->id );
	if ( ! $row['pending'] ) {
		return false;
	}
	$row['live']    = $row['pending'];
	$row['pending'] = null;
	chkm_put_ws_branding( (int) $ws->id, $row );
	chkm_notify_ws_branding_answer( $ws, $row['by'], true );
	return true;
}

/**
 * Decline a workspace's branding request (or let its owner withdraw it).
 *
 * @param object $ws     Workspace row.
 * @param bool   $notify Tell the person who asked.
 * @return bool
 */
function chkm_decline_ws_branding( $ws, $notify = true ) {
	$row = chkm_get_ws_branding( (int) $ws->id );
	if ( ! $row['pending'] ) {
		return false;
	}
	$by             = $row['by'];
	$row['pending'] = null;
	chkm_put_ws_branding( (int) $ws->id, $row );
	if ( $notify ) {
		chkm_notify_ws_branding_answer( $ws, $by, false );
	}
	return true;
}

/**
 * Workspaces with a branding request that the current user can approve.
 *
 * @return object[] Workspace rows.
 */
function chkm_pending_ws_branding() {
	if ( 'ask' !== chkm_ws_branding_policy() ) {
		return array();
	}
	$out = array();
	foreach ( array_keys( (array) get_option( CHKM_WS_BRANDING_OPTION, array() ) ) as $id ) {
		$ws = chkm_get_workspace( (int) $id );
		if ( $ws && chkm_get_ws_branding( (int) $id )['pending'] && chkm_oversees_workspace( $ws ) ) {
			$out[] = $ws;
		}
	}
	return $out;
}

/**
 * Email the site admin and the organization's admins about a request.
 *
 * @param object $ws Workspace row.
 */
function chkm_notify_ws_branding_request( $ws ) {
	$to = array( (string) get_option( 'admin_email' ) );
	foreach ( chkm_get_org_admins( (int) $ws->organization_id ) as $admin ) {
		$to[] = (string) $admin->user_email;
	}
	$to = array_values( array_unique( array_filter( $to, 'is_email' ) ) );
	if ( ! $to ) {
		return;
	}
	chkm_mail(
		$to,
		/* translators: %s: workspace name */
		sprintf( __( 'Branding waiting for approval: %s', 'checkmate-checkin' ), $ws->name ),
		/* translators: 1: person, 2: workspace name, 3: link */
		sprintf( __( "%1\$s asked to give the CheckMate workspace \"%2\$s\" its own logo and colors. It keeps its current look until it is approved:\n\n%3\$s", 'checkmate-checkin' ), wp_get_current_user()->display_name, $ws->name, chkm_app_url( array( 's' => 'workspaces' ) ) . '#chkm-pending-branding' )
	);
}

/**
 * Tell the person who asked whether their branding was approved.
 *
 * @param object $ws       Workspace row.
 * @param int    $user_id  Who asked.
 * @param bool   $approved Approved or declined.
 */
function chkm_notify_ws_branding_answer( $ws, $user_id, $approved ) {
	$user = $user_id ? get_userdata( $user_id ) : null;
	if ( ! $user || ! is_email( $user->user_email ) ) {
		return;
	}
	chkm_mail(
		$user->user_email,
		$approved
			/* translators: %s: workspace name */
			? sprintf( __( 'Branding approved: %s', 'checkmate-checkin' ), $ws->name )
			/* translators: %s: workspace name */
			: sprintf( __( 'Branding not approved: %s', 'checkmate-checkin' ), $ws->name ),
		$approved
			/* translators: %s: workspace name */
			? sprintf( __( 'The logo and colors you chose for "%s" are approved. Its pages, emails and posters show them now.', 'checkmate-checkin' ), $ws->name )
			/* translators: %s: workspace name */
			: sprintf( __( 'The logo and colors you chose for "%s" were not approved, so it keeps its current look. Ask your site admin if you would like to know why.', 'checkmate-checkin' ), $ws->name ),
		'',
		array(),
		chkm_branding_org_id( null, (int) $ws->id )
	);
}

/**
 * Upload a logo posted from the app (where the media library is not
 * available) and return its attachment id, or 0.
 *
 * @param string $field File field name.
 * @return int|WP_Error
 */
function chkm_upload_logo_file( $field ) {
	$file = $_FILES[ $field ] ?? null; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the calling handler checks its nonce; media_handle_upload() checks the file.
	if ( ! $file || UPLOAD_ERR_NO_FILE === (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
		return 0;
	}
	if ( ! empty( $file['error'] ) || (int) $file['size'] > 2 * MB_IN_BYTES ) {
		return new WP_Error( 'logo', __( 'Choose a PNG, JPG, GIF or WebP image of up to 2 MB.', 'checkmate-checkin' ) );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	return chkm_mark_media(
		media_handle_upload(
			$field,
			0,
			array(),
			array(
				'test_form' => false,
				'mimes'     => array(
					'png'          => 'image/png',
					'jpg|jpeg|jpe' => 'image/jpeg',
					'gif'          => 'image/gif',
					'webp'         => 'image/webp',
				),
			)
		)
	);
}

/**
 * The Branding section of a workspace's Settings tab.
 *
 * @param object $ws Workspace row.
 */
function chkm_render_workspace_branding_section( $ws ) {
	$policy = chkm_ws_branding_policy();
	if ( 'no' === $policy || ! chkm_can( 'edit_workspace', (int) $ws->id ) ) {
		return;
	}
	$row      = chkm_get_ws_branding( (int) $ws->id );
	$current  = $row['pending'] ? $row['pending'] : ( $row['live'] ? $row['live'] : chkm_clean_branding( array(), true ) );
	$asks     = 'ask' === $policy && ! chkm_oversees_workspace( $ws );
	$in_app   = chkm_manage_in_app();
	$org_name = chkm_organizations_enabled() && $ws->organization_id ? (string) ( chkm_get_organization( (int) $ws->organization_id )->name ?? '' ) : '';
	?>
	<h2 id="chkm-ws-branding"><?php esc_html_e( 'Branding', 'checkmate-checkin' ); ?></h2>
	<p class="description">
		<?php esc_html_e( "This workspace's own logo and colors, for its check-in and sign-up pages, stations, emails and QR posters.", 'checkmate-checkin' ); ?>
		<?php if ( $asks ) : ?>
			<?php esc_html_e( 'A site or organization admin approves a new look first; until then the workspace keeps its current one.', 'checkmate-checkin' ); ?>
		<?php endif; ?>
	</p>
	<?php if ( $row['pending'] ) : ?>
		<p class="notice notice-warning inline chkm-alert" style="padding:8px 12px"><?php esc_html_e( 'Waiting for approval. The fields below show what you asked for.', 'checkmate-checkin' ); ?></p>
	<?php endif; ?>
	<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php chkm_workspace_form_fields( 'branding', (int) $ws->id ); ?>
		<table class="form-table" role="presentation">
			<?php
			chkm_render_branding_fields(
				'branding',
				$current,
				true,
				'' !== $org_name
					/* translators: %s: organization name */
					? sprintf( __( 'Same as %s', 'checkmate-checkin' ), $org_name )
					: __( 'Same as the site', 'checkmate-checkin' )
			);
			?>
			<?php if ( $in_app ) : ?>
				<tr>
					<th scope="row"><label for="chkm-ws-logo-file"><?php esc_html_e( 'Upload a logo', 'checkmate-checkin' ); ?></label></th>
					<td>
						<input type="file" id="chkm-ws-logo-file" name="branding_logo" accept="image/png,image/jpeg,image/gif,image/webp">
						<p class="description"><?php esc_html_e( 'PNG, JPG, GIF or WebP, up to 2 MB. Used with "Choose a logo and colors".', 'checkmate-checkin' ); ?></p>
					</td>
				</tr>
			<?php endif; ?>
		</table>
		<p>
			<button type="submit" class="button button-primary"><?php echo esc_html( $asks ? __( 'Ask for approval', 'checkmate-checkin' ) : __( 'Save branding', 'checkmate-checkin' ) ); ?></button>
		</p>
	</form>
	<?php if ( $row['pending'] && $asks ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php chkm_workspace_form_fields( 'branding_withdraw', (int) $ws->id ); ?>
			<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Withdraw the request', 'checkmate-checkin' ); ?></button>
		</form>
	<?php endif; ?>
	<?php if ( $in_app ) : ?>
		<?php chkm_page_script( chkm_app_file_url( 'branding-admin.js' ), true ); ?>
	<?php endif; ?>
	<?php
}

/**
 * A small picture of a branding choice: logo and color swatches.
 *
 * @param array $settings From chkm_clean_branding().
 */
function chkm_render_branding_sample( array $settings ) {
	$logo = '';
	if ( in_array( $settings['source'], array( 'site', 'site_logo' ), true ) ) {
		$logo = chkm_site_brand()['logo'];
	} elseif ( 'custom' === $settings['source'] && $settings['logo_id'] ) {
		$logo = (string) wp_get_attachment_image_url( $settings['logo_id'], 'medium' );
	}
	$colors = 'site' === $settings['source'] ? array( chkm_site_brand()['primary'] ) : array( $settings['primary'], $settings['header'] );
	echo '<span class="chkm-branding-preview">';
	if ( '' !== $logo ) {
		echo '<img src="' . esc_url( $logo ) . '" alt="">';
	}
	foreach ( array_unique( array_filter( $colors ) ) as $hex ) {
		echo '<span class="chkm-swatch" style="background:' . esc_attr( $hex ) . '"></span> <code>' . esc_html( $hex ) . '</code> ';
	}
	echo '</span>';
}

/**
 * Branding requests waiting for the current user's approval (the
 * Workspaces screen, in wp-admin and in the app).
 */
function chkm_render_pending_ws_branding() {
	$spaces = chkm_pending_ws_branding();
	if ( ! $spaces ) {
		return;
	}
	?>
	<h2 id="chkm-pending-branding"><?php esc_html_e( 'Branding waiting for approval', 'checkmate-checkin' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Approving shows the new logo and colors on the workspace\'s pages, emails and posters, and emails the person who asked.', 'checkmate-checkin' ); ?></p>
	<table class="widefat striped chkm-narrow-table">
		<thead><tr>
			<th><?php esc_html_e( 'Workspace', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Asked for', 'checkmate-checkin' ); ?></th>
			<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'checkmate-checkin' ); ?></span></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $spaces as $space ) : ?>
			<?php
			$row = chkm_get_ws_branding( (int) $space->id );
			$by  = $row['by'] ? get_userdata( $row['by'] ) : null;
			?>
			<tr>
				<td><?php chkm_render_workspace_badge( $space ); ?><?php echo $by ? '<br><span class="description">' . esc_html( $by->display_name ) . '</span>' : ''; ?></td>
				<td><?php chkm_render_branding_sample( $row['pending'] ); ?><br><span class="description"><?php echo esc_html( chkm_branding_sources( true )[ $row['pending']['source'] ] ?? '' ); ?></span></td>
				<td>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
						<?php chkm_workspace_form_fields( 'branding_approve', (int) $space->id ); ?>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Approve', 'checkmate-checkin' ); ?></button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
						<?php chkm_workspace_form_fields( 'branding_decline', (int) $space->id ); ?>
						<button type="submit" class="button"><?php esc_html_e( 'Decline', 'checkmate-checkin' ); ?></button>
					</form>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}
