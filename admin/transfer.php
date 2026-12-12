<?php
/**
 * CheckMate → Move to a new site: download an export file, or import one
 * (upload, preview, confirm). Administrators only (chkm_manage_settings).
 * The export and import themselves are in includes/transfer.php.
 *
 * Between upload and import the file waits in the private CheckMate folder
 * (the one photos use: no index, deny-all .htaccess) under a random name
 * remembered in the uploader's user meta, for an hour at most. Importing or
 * cancelling deletes it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** User meta naming the uploaded file that waits for confirmation. */
define( 'CHKM_TRANSFER_UPLOAD_META', 'chkm_transfer_upload' );

/** Largest import file accepted, in bytes. */
define( 'CHKM_TRANSFER_MAX_BYTES', 64 * 1048576 );

add_action( 'admin_menu', 'chkm_transfer_menu', 20 );
/** The "Move to a new site" screen, after Settings. */
function chkm_transfer_menu() {
	$hook = add_submenu_page(
		'chkm-workspaces',
		__( 'Move to a new site', 'checkmate-checkin' ),
		__( 'Move to a new site', 'checkmate-checkin' ),
		CHKM_CAP_MANAGE_SETTINGS,
		'chkm-transfer',
		'chkm_render_transfer_page'
	);
	if ( $hook ) {
		$GLOBALS['chkm_admin_hooks']['transfer'] = $hook;
	}
}

add_action( 'admin_enqueue_scripts', 'chkm_transfer_assets' );
/**
 * Admin styles on the screen.
 *
 * @param string $hook Page hook.
 */
function chkm_transfer_assets( $hook ) {
	if ( chkm_admin_hook( 'transfer' ) === $hook ) {
		wp_enqueue_style( 'chkm-admin', CHKM_URL . 'assets/admin.css', array(), CHKM_VERSION );
	}
}

/**
 * Address of the screen.
 *
 * @param array $args Query args.
 * @return string
 */
function chkm_transfer_url( array $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'chkm-transfer' ), $args ), admin_url( 'admin.php' ) );
}

/**
 * The upload waiting for confirmation, if it is still there and fresh.
 *
 * @return string Path, or ''.
 */
function chkm_transfer_pending_file() {
	$saved = (string) get_user_meta( get_current_user_id(), CHKM_TRANSFER_UPLOAD_META, true );
	$parts = explode( '|', $saved );
	if ( 2 !== count( $parts ) || ! preg_match( '/^import-[a-f0-9]{32}\.json$/D', $parts[0] ) || (int) $parts[1] < time() ) {
		return '';
	}
	$dir = chkm_photo_dir();
	return '' !== $dir && is_readable( $dir . $parts[0] ) ? $dir . $parts[0] : '';
}

/** Forget and delete the waiting upload. */
function chkm_transfer_forget_upload() {
	$path = chkm_transfer_pending_file();
	if ( '' !== $path ) {
		wp_delete_file( $path );
	}
	delete_user_meta( get_current_user_id(), CHKM_TRANSFER_UPLOAD_META );
}

/**
 * Read and check a file.
 *
 * @param string $path File path.
 * @return array|string The decoded file, or why it can't be used.
 */
function chkm_transfer_read_file( $path ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file CheckMate saved.
	$data  = json_decode( (string) file_get_contents( $path ), true );
	$check = chkm_transfer_check_file( $data );
	return true === $check ? $data : $check;
}

/** Render the screen. */
function chkm_render_transfer_page() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_SETTINGS ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
	$notice = isset( $_GET['chkm_notice'] ) ? sanitize_key( wp_unslash( $_GET['chkm_notice'] ) ) : '';
	$error  = isset( $_GET['chkm_error'] ) ? sanitize_key( wp_unslash( $_GET['chkm_error'] ) ) : '';
	// phpcs:enable
	$pending = chkm_transfer_pending_file();
	$empty   = chkm_transfer_site_is_empty();
	$errors  = array(
		'upload'    => __( 'The file did not arrive. Please try again.', 'checkmate-checkin' ),
		'too_big'   => __( 'That file is too large.', 'checkmate-checkin' ),
		'not_empty' => __( 'This site already has CheckMate workspaces or families. Import only works on a site that has none yet.', 'checkmate-checkin' ),
		'expired'   => __( 'The uploaded file is gone (uploads wait an hour). Upload it again.', 'checkmate-checkin' ),
	);

	$bad = get_transient( 'chkm_transfer_bad_' . get_current_user_id() );
	?>
	<div class="wrap chkm-transfer">
		<h1><?php esc_html_e( 'Move CheckMate to a new site', 'checkmate-checkin' ); ?></h1>
		<?php if ( isset( $errors[ $error ] ) ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( $errors[ $error ] ); ?></p></div>
		<?php elseif ( 'bad_file' === $error && $bad ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( (string) $bad ); ?></p></div>
		<?php endif; ?>

		<?php if ( 'imported' === $notice ) : ?>
			<?php chkm_render_transfer_done(); ?>
		<?php elseif ( '' !== $pending ) : ?>
			<?php chkm_render_transfer_preview( $pending ); ?>
		<?php else : ?>
			<h2><?php esc_html_e( 'Export from this site', 'checkmate-checkin' ); ?></h2>
			<p><?php esc_html_e( 'Download one file with your CheckMate setup: organizations, workspaces, roles, rooms, activities and their schedules, volunteer positions, card and check-in settings, branding and templates. Import it on the new website to carry everything over.', 'checkmate-checkin' ); ?></p>
			<p class="description"><?php esc_html_e( 'Never in the file: secret links and QR codes, app notification keys, label printer keys, Google, text message and Turnstile settings, stations, invites and passwords. Check-in history, registrations, signed slips and messages stay on this site: download the reports you want to keep first.', 'checkmate-checkin' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="chkm_transfer_export">
				<?php wp_nonce_field( 'chkm_transfer_export' ); ?>
				<p>
					<label>
						<input type="checkbox" name="families" value="1">
						<?php esc_html_e( 'Include families: households, children, parents, authorized pickups, allergies and notes, and photos', 'checkmate-checkin' ); ?>
					</label>
				</p>
				<p class="chkm-warning"><?php esc_html_e( 'With families, the file holds personal data about children. Keep it somewhere private and delete it once the new site is set up.', 'checkmate-checkin' ); ?></p>
				<?php submit_button( __( 'Download export file', 'checkmate-checkin' ), 'primary', 'submit', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Import into this site', 'checkmate-checkin' ); ?></h2>
			<?php if ( ! $empty ) : ?>
				<p><?php esc_html_e( 'This site already has CheckMate workspaces or families, so it can\'t take an import. Import works on a new site where CheckMate has just been installed.', 'checkmate-checkin' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Upload an export file from your old site. You will see what it holds before anything is added.', 'checkmate-checkin' ); ?></p>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="chkm_transfer_upload">
					<?php wp_nonce_field( 'chkm_transfer_upload' ); ?>
					<p><input type="file" name="chkm_file" accept=".json,application/json" required></p>
					<?php submit_button( __( 'Upload and preview', 'checkmate-checkin' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * What an uploaded file holds, with Import and Cancel.
 *
 * @param string $path The waiting file.
 */
function chkm_render_transfer_preview( $path ) {
	$data = chkm_transfer_read_file( $path );
	if ( ! is_array( $data ) ) {
		echo '<div class="notice notice-error"><p>' . esc_html( (string) $data ) . '</p></div>';
		return;
	}
	$c    = chkm_transfer_counts( $data );
	$rows = array(
		__( 'Organizations', 'checkmate-checkin' )        => $c['organizations'],
		__( 'Workspaces', 'checkmate-checkin' )           => $c['workspaces'],
		__( 'Rooms', 'checkmate-checkin' )                => $c['rooms'],
		__( 'Activities', 'checkmate-checkin' )           => $c['events'],
		__( 'People with accounts', 'checkmate-checkin' ) => $c['people'],
		__( 'Families', 'checkmate-checkin' )             => $c['households'],
		__( 'Children', 'checkmate-checkin' )             => $c['children'],
		__( 'Photos', 'checkmate-checkin' )               => $c['photos'],
	);
	?>
	<h2><?php esc_html_e( 'Check before importing', 'checkmate-checkin' ); ?></h2>
	<p>
		<?php
		/* translators: 1: website address, 2: date */
		echo esc_html( sprintf( __( 'Exported from %1$s on %2$s.', 'checkmate-checkin' ), (string) ( $data['from_site'] ?? '' ), get_date_from_gmt( gmdate( 'Y-m-d H:i:s', strtotime( (string) ( $data['exported_at'] ?? 'now' ) ) ), get_option( 'date_format' ) ) ) );
		?>
	</p>
	<table class="widefat striped chkm-transfer-counts" style="max-width:420px">
		<tbody>
			<?php foreach ( $rows as $label => $n ) : ?>
				<tr><th scope="row"><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( number_format_i18n( $n ) ); ?></td></tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<h3><?php esc_html_e( 'What happens', 'checkmate-checkin' ); ?></h3>
	<ul class="ul-disc">
		<li><?php esc_html_e( 'Every activity, workspace and registration gets a new secret link. Old QR codes and posters stop working: print new ones from the list you will see next.', 'checkmate-checkin' ); ?></li>
		<li><?php esc_html_e( 'People are matched by email. Someone without an account here gets one with no password, and signs in with an emailed code or Google. Only CheckMate roles come over, never WordPress roles such as Administrator.', 'checkmate-checkin' ); ?></li>
		<?php if ( $c['households'] ) : ?>
			<li><?php esc_html_e( 'Every family gets a new family code, and is emailed it with a link to the app. Printed or saved passes stop working.', 'checkmate-checkin' ); ?></li>
		<?php endif; ?>
		<li><?php esc_html_e( 'Set up again on this site: check-in stations, app notifications (families turn them on again), label printing, Google sign-in and text messages.', 'checkmate-checkin' ); ?></li>
	</ul>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="chkm_transfer_import">
		<?php wp_nonce_field( 'chkm_transfer_import' ); ?>
		<p>
			<?php submit_button( __( 'Import', 'checkmate-checkin' ), 'primary', 'import', false ); ?>
			<?php submit_button( __( 'Cancel', 'checkmate-checkin' ), 'secondary', 'cancel', false ); ?>
		</p>
	</form>
	<?php
}

/** The result of an import: what came over and what to do next. */
function chkm_render_transfer_done() {
	$done = get_transient( 'chkm_transfer_done_' . get_current_user_id() );
	if ( ! is_array( $done ) ) {
		echo '<div class="notice notice-success"><p>' . esc_html__( 'Import finished.', 'checkmate-checkin' ) . '</p></div>';
		return;
	}
	$c = $done['counts'];
	?>
	<div class="notice notice-success"><p>
		<?php
		/* translators: 1: workspaces, 2: activities, 3: families, 4: people */
		echo esc_html( sprintf( __( 'Imported %1$d workspaces, %2$d activities, %3$d families and %4$d people.', 'checkmate-checkin' ), (int) $c['workspaces'], (int) $c['events'], (int) $c['households'], (int) $done['people'] ) );
		?>
	</p></div>
	<?php if ( $c['households'] ) : ?>
		<p><?php esc_html_e( 'Each family is being emailed its new family code, a few dozen at a time.', 'checkmate-checkin' ); ?></p>
	<?php endif; ?>
	<h2><?php esc_html_e( 'Print new posters and QR codes', 'checkmate-checkin' ); ?></h2>
	<p><?php esc_html_e( 'The old ones no longer work. Replace every printed sign:', 'checkmate-checkin' ); ?></p>
	<ul class="ul-disc">
		<?php
		foreach ( (array) $done['events'] as $event_id ) :
			$event = chkm_get_event( (int) $event_id );
			if ( ! $event ) {
				continue;
			}
			?>
			<li>
				<?php echo esc_html( $event->title ); ?> &middot;
				<a href="<?php echo esc_url( chkm_poster_url( $event ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Print poster', 'checkmate-checkin' ); ?></a>
			</li>
		<?php endforeach; ?>
		<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=chkm-settings' ) ); ?>"><?php esc_html_e( 'Front door, sign-in and sign-up QR codes (Settings)', 'checkmate-checkin' ); ?></a></li>
		<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=chkm-workspaces' ) ); ?>"><?php esc_html_e( 'Workspace links and QR codes (each workspace\'s Settings tab)', 'checkmate-checkin' ); ?></a></li>
	</ul>
	<h2><?php esc_html_e( 'Set up again on this site', 'checkmate-checkin' ); ?></h2>
	<ul class="ul-disc">
		<li><?php esc_html_e( 'Check-in stations: set each device up again from its workspace.', 'checkmate-checkin' ); ?></li>
		<li><?php esc_html_e( 'Google sign-in, text messages and Turnstile: enter them under Settings.', 'checkmate-checkin' ); ?></li>
		<li><?php esc_html_e( 'Label printing with QZ Tray: set the printer up again.', 'checkmate-checkin' ); ?></li>
		<li><?php esc_html_e( 'App notifications: families and staff turn them on again in the app.', 'checkmate-checkin' ); ?></li>
		<li><?php esc_html_e( 'Point your church website, emails and bulletins to this site\'s app address:', 'checkmate-checkin' ); ?> <a href="<?php echo esc_url( chkm_app_url() ); ?>"><?php echo esc_html( chkm_app_url() ); ?></a></li>
	</ul>
	<?php
}

add_action( 'admin_post_chkm_transfer_export', 'chkm_handle_transfer_export' );
/** Send the export file as a download. */
function chkm_handle_transfer_export() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_SETTINGS ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	check_admin_referer( 'chkm_transfer_export' );
	$families = ! empty( $_POST['families'] );
	$data     = chkm_transfer_export( $families );
	chkm_log( 'site_exported', null, 'site', 0, array( 'families' => $families ) );
	$name = 'checkmate-export-' . gmdate( 'Y-m-d' ) . '.json';
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $name . '"' );
	header( 'X-Content-Type-Options: nosniff' );
	echo wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	exit;
}

add_action( 'admin_post_chkm_transfer_upload', 'chkm_handle_transfer_upload' );
/** Keep an uploaded file for the preview. */
function chkm_handle_transfer_upload() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_SETTINGS ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	check_admin_referer( 'chkm_transfer_upload' );
	if ( ! chkm_transfer_site_is_empty() ) {
		wp_safe_redirect( chkm_transfer_url( array( 'chkm_error' => 'not_empty' ) ) );
		exit;
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a file upload; tmp_name is checked with is_uploaded_file().
	$file = isset( $_FILES['chkm_file'] ) && is_array( $_FILES['chkm_file'] ) ? $_FILES['chkm_file'] : array();
	if ( empty( $file['tmp_name'] ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? 1 ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
		wp_safe_redirect( chkm_transfer_url( array( 'chkm_error' => 'upload' ) ) );
		exit;
	}
	if ( (int) $file['size'] > CHKM_TRANSFER_MAX_BYTES ) {
		wp_safe_redirect( chkm_transfer_url( array( 'chkm_error' => 'too_big' ) ) );
		exit;
	}
	$data = chkm_transfer_read_file( $file['tmp_name'] );
	if ( ! is_array( $data ) ) {
		set_transient( 'chkm_transfer_bad_' . get_current_user_id(), (string) $data, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( chkm_transfer_url( array( 'chkm_error' => 'bad_file' ) ) );
		exit;
	}
	$dir = chkm_photo_dir();
	if ( '' === $dir ) {
		wp_safe_redirect( chkm_transfer_url( array( 'chkm_error' => 'upload' ) ) );
		exit;
	}
	chkm_transfer_forget_upload();
	$name = 'import-' . bin2hex( random_bytes( 16 ) ) . '.json';
	if ( ! move_uploaded_file( $file['tmp_name'], $dir . $name ) ) {
		wp_safe_redirect( chkm_transfer_url( array( 'chkm_error' => 'upload' ) ) );
		exit;
	}
	update_user_meta( get_current_user_id(), CHKM_TRANSFER_UPLOAD_META, $name . '|' . ( time() + HOUR_IN_SECONDS ) );
	wp_safe_redirect( chkm_transfer_url() );
	exit;
}

add_action( 'admin_post_chkm_transfer_import', 'chkm_handle_transfer_import' );
/** Import the waiting file, or cancel it. */
function chkm_handle_transfer_import() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_SETTINGS ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	check_admin_referer( 'chkm_transfer_import' );
	if ( ! empty( $_POST['cancel'] ) ) {
		chkm_transfer_forget_upload();
		wp_safe_redirect( chkm_transfer_url() );
		exit;
	}
	$path = chkm_transfer_pending_file();
	if ( '' === $path ) {
		wp_safe_redirect( chkm_transfer_url( array( 'chkm_error' => 'expired' ) ) );
		exit;
	}
	$data = chkm_transfer_read_file( $path );
	if ( ! is_array( $data ) ) {
		chkm_transfer_forget_upload();
		set_transient( 'chkm_transfer_bad_' . get_current_user_id(), (string) $data, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( chkm_transfer_url( array( 'chkm_error' => 'bad_file' ) ) );
		exit;
	}
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- a big import with photos can take a while.
	}
	$result = chkm_transfer_import( $data );
	chkm_transfer_forget_upload();
	if ( is_wp_error( $result ) ) {
		wp_safe_redirect( chkm_transfer_url( array( 'chkm_error' => $result->get_error_code() ) ) );
		exit;
	}
	set_transient( 'chkm_transfer_done_' . get_current_user_id(), $result, DAY_IN_SECONDS );
	wp_safe_redirect( chkm_transfer_url( array( 'chkm_notice' => 'imported' ) ) );
	exit;
}
