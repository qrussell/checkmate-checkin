<?php
/**
 * Photos of household members and of the people who may (or may not) pick
 * children up, shown to staff at check-out. Off unless turned on under
 * CheckMate → Settings.
 *
 * Who sees a photo:
 * - The household's owner, in My household.
 * - Staff, or a staff station, who may check people out in a workspace where
 *   someone of that household is checked in today. Nobody else: not overseers,
 *   not the People directory, not downloads, not the offline list.
 *
 * How they are kept: shrunk to 480 pixels and re-saved as JPEG (which drops
 * location and camera details), under a random name in uploads/checkmate-private/,
 * a folder with no index and a deny-all .htaccess, outside the media library.
 * They are served only through admin-post.php?action=chkm_photo after the
 * checks above, never cached by browsers or shared caches.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Largest photo accepted, in bytes. */
const CHKM_PHOTO_MAX_BYTES = 10485760;

/** Whether photos are turned on. */
function chkm_photos_enabled() {
	return ! empty( chkm_get_settings()['photos'] );
}

/**
 * Whether a stored photo name is one CheckMate made.
 *
 * @param string $name File name.
 * @return bool
 */
function chkm_valid_photo_name( $name ) {
	return 1 === preg_match( '/^[a-f0-9]{32}\.jpg$/D', (string) $name );
}

/**
 * The folder photos are kept in, made on first use with its guards.
 *
 * @return string Absolute path with a trailing slash, or '' if it can't be made.
 */
function chkm_photo_dir() {
	$up  = wp_upload_dir( null, false );
	$dir = trailingslashit( $up['basedir'] ) . 'checkmate-private/';
	if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
		return '';
	}
	if ( ! file_exists( $dir . '.htaccess' ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- small guard files in our own folder.
		file_put_contents( $dir . '.htaccess', "Require all denied\nDeny from all\n" );
	}
	if ( ! file_exists( $dir . 'index.php' ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- small guard files in our own folder.
		file_put_contents( $dir . 'index.php', "<?php\n// Silence.\n" );
	}
	return $dir;
}

/**
 * Save an uploaded photo: shrink, re-save as JPEG, random name.
 *
 * @param array $file One entry of $_FILES.
 * @return string|WP_Error The stored name.
 */
function chkm_store_photo( array $file ) {
	if ( ! isset( $file['tmp_name'], $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		return new WP_Error( 'upload', __( 'The photo did not arrive. Please try again.', 'checkmate-checkin' ) );
	}
	if ( (int) $file['size'] > CHKM_PHOTO_MAX_BYTES ) {
		return new WP_Error( 'size', __( 'That photo is too large (10 MB at most).', 'checkmate-checkin' ) );
	}
	return chkm_store_photo_file( $file['tmp_name'], (string) ( $file['name'] ?? '' ) );
}

/**
 * Shrink a photo file, re-save it as JPEG under a random name in the
 * private photo folder. For uploads (chkm_store_photo()) and for photos
 * brought over from another site (chkm_transfer_import_photo()).
 *
 * @param string $path      Photo file.
 * @param string $file_name Its original name, for the type check.
 * @return string|WP_Error The stored name.
 */
function chkm_store_photo_file( $path, $file_name ) {
	$file = array( 'tmp_name' => $path );
	$type = wp_check_filetype_and_ext(
		$file['tmp_name'],
		(string) $file_name,
		array(
			'jpg|jpeg' => 'image/jpeg',
			'png'      => 'image/png',
			'webp'     => 'image/webp',
			'heic'     => 'image/heic',
		)
	);
	$info = @getimagesize( $file['tmp_name'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- not an image is an expected answer.
	if ( empty( $type['type'] ) && empty( $info['mime'] ) ) {
		return new WP_Error( 'type', __( 'Choose a photo (JPEG, PNG or WebP).', 'checkmate-checkin' ) );
	}
	$dir = chkm_photo_dir();
	if ( '' === $dir ) {
		return new WP_Error( 'dir', __( 'Photos cannot be saved on this site.', 'checkmate-checkin' ) );
	}
	$editor = wp_get_image_editor( $file['tmp_name'] );
	if ( is_wp_error( $editor ) ) {
		return new WP_Error( 'type', __( 'Choose a photo (JPEG, PNG or WebP).', 'checkmate-checkin' ) );
	}
	if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
		$editor->maybe_exif_rotate();
	}
	$editor->resize( 480, 480, false );
	$editor->set_quality( 82 );
	$name  = bin2hex( random_bytes( 16 ) ) . '.jpg';
	$saved = $editor->save( $dir . $name, 'image/jpeg' );
	if ( is_wp_error( $saved ) ) {
		return new WP_Error( 'save', __( 'The photo could not be saved.', 'checkmate-checkin' ) );
	}
	return $name;
}

/**
 * Delete a stored photo file.
 *
 * @param string $name Stored name.
 */
function chkm_delete_photo_file( $name ) {
	if ( ! chkm_valid_photo_name( $name ) ) {
		return;
	}
	$dir = chkm_photo_dir();
	if ( '' !== $dir && file_exists( $dir . $name ) ) {
		wp_delete_file( $dir . $name );
	}
}

/**
 * The row a photo belongs to.
 *
 * @param string $kind member or adult.
 * @param int    $id   Row id.
 * @return object|null Row with household_id and photo.
 */
function chkm_photo_owner_row( $kind, $id ) {
	global $wpdb;
	$table = 'adult' === $kind ? chkm_table( 'authorized_adults' ) : chkm_table( 'members' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT id, household_id, photo FROM {$table} WHERE id = %d", absint( $id ) ) );
}

/**
 * Set or clear the photo of a member or authorized adult, deleting the old file.
 *
 * @param string $kind member or adult.
 * @param int    $id   Row id.
 * @param string $name New stored name, or '' to remove.
 * @return bool
 */
function chkm_set_photo( $kind, $id, $name ) {
	global $wpdb;
	$row = chkm_photo_owner_row( $kind, $id );
	if ( ! $row ) {
		chkm_delete_photo_file( $name );
		return false;
	}
	if ( '' !== (string) $row->photo && $row->photo !== $name ) {
		chkm_delete_photo_file( $row->photo );
	}
	return false !== $wpdb->update( 'adult' === $kind ? chkm_table( 'authorized_adults' ) : chkm_table( 'members' ), array( 'photo' => chkm_valid_photo_name( $name ) ? $name : '' ), array( 'id' => (int) $row->id ) );
}

/**
 * Whether the current person (or station) may see a household's photos.
 *
 * @param int $household_id Household id.
 * @return bool
 */
function chkm_may_view_household_photos( $household_id ) {
	global $wpdb;
	$household_id = absint( $household_id );
	if ( ! $household_id || ! chkm_photos_enabled() ) {
		return false;
	}
	$user_id = get_current_user_id();
	$own     = chkm_get_household_for_user( $user_id );
	if ( $own && (int) $own->id === $household_id ) {
		return true;
	}
	$station = $user_id ? null : chkm_acting_station();
	if ( $station ) {
		$spaces = chkm_station_can( $station, 'check_out', (int) $station->workspace_id ) ? array( (int) $station->workspace_id ) : array();
	} else {
		$spaces = chkm_workspace_ids_where( 'check_out' );
		// Emergency access is for looking at records, not for staff work at a station.
		$spaces = array_values(
			array_filter(
				$spaces,
				function ( $ws ) use ( $user_id ) {
					return ! chkm_emergency_only( $ws, $user_id );
				}
			)
		);
	}
	if ( ! $spaces ) {
		return false;
	}
	$table = chkm_table( 'attendance' );
	$in    = implode( ',', array_map( 'intval', $spaces ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); ids are integers.
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE household_id = %d AND action = 'check_in' AND session_date = %s AND workspace_id IN ({$in})", $household_id, chkm_site_today() ) );
}

/**
 * The address of a photo.
 *
 * @param string $kind member or adult.
 * @param object $row  Member or authorized adult row.
 * @return string '' without a photo.
 */
function chkm_photo_url( $kind, $row ) {
	if ( ! chkm_photos_enabled() || empty( $row->photo ) || ! chkm_valid_photo_name( $row->photo ) ) {
		return '';
	}
	return add_query_arg(
		array(
			'action' => 'chkm_photo',
			'kind'   => 'adult' === $kind ? 'adult' : 'member',
			'id'     => (int) $row->id,
			'v'      => substr( $row->photo, 0, 8 ),
		),
		admin_url( 'admin-post.php' )
	);
}

/**
 * A photo as an image tag.
 *
 * @param string $kind member or adult.
 * @param object $row  Member or authorized adult row.
 * @param string $alt  Alternative text (the person's name).
 * @param string $size small or large.
 */
function chkm_render_photo( $kind, $row, $alt, $size = 'small' ) {
	$url = chkm_photo_url( $kind, $row );
	if ( '' === $url ) {
		return;
	}
	printf(
		'<img class="chkm-photo chkm-photo-%1$s" src="%2$s" alt="%3$s" loading="lazy" referrerpolicy="no-referrer">',
		esc_attr( 'large' === $size ? 'large' : 'small' ),
		esc_url( $url ),
		esc_attr( $alt )
	);
}

add_action( 'admin_post_chkm_photo', 'chkm_serve_photo' );
add_action( 'admin_post_nopriv_chkm_photo', 'chkm_serve_photo' );
/** Send a photo to someone who may see it. */
function chkm_serve_photo() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only, checked by permission.
	$kind = isset( $_GET['kind'] ) && 'adult' === $_GET['kind'] ? 'adult' : 'member';
	$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	// phpcs:enable
	$row = chkm_photo_owner_row( $kind, $id );
	$dir = chkm_photo_dir();
	if ( ! $row || ! chkm_valid_photo_name( $row->photo ) || '' === $dir || ! file_exists( $dir . $row->photo ) || ! chkm_may_view_household_photos( (int) $row->household_id ) ) {
		status_header( 404 );
		nocache_headers();
		exit;
	}
	nocache_headers();
	header( 'Cache-Control: private, no-store, max-age=0' );
	header( 'Content-Type: image/jpeg' );
	header( 'Content-Length: ' . (string) filesize( $dir . $row->photo ) );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Content-Disposition: inline; filename="photo.jpg"' );
	readfile( $dir . $row->photo ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- our own file, checked above.
	exit;
}

add_action( 'admin_post_chkm_household_photo', 'chkm_handle_household_photo' );
/** Form handler: a household's owner adds, replaces or removes a photo. */
function chkm_handle_household_photo() {
	check_admin_referer( 'chkm_household' );
	$post      = wp_unslash( $_POST );
	$back      = wp_validate_redirect( (string) ( $post['return'] ?? '' ), home_url( '/' ) );
	$back      = remove_query_arg( array( 'chkm_hh', 'chkm_form' ), $back );
	$done      = function ( $notice ) use ( $back ) {
		wp_safe_redirect( add_query_arg( 'chkm_hh', $notice, $back ) . '#chkm-household' );
		exit;
	};
	$household = chkm_get_household_for_user( get_current_user_id() );
	$kind      = 'adult' === ( $post['kind'] ?? '' ) ? 'adult' : 'member';
	$row       = chkm_photo_owner_row( $kind, absint( $post['id'] ?? 0 ) );
	if ( ! chkm_photos_enabled() || ! $household || ! $row || (int) $row->household_id !== (int) $household->id ) {
		$done( 'none' );
	}
	if ( ! empty( $post['remove'] ) ) {
		chkm_set_photo( $kind, (int) $row->id, '' );
		$done( 'photo_removed' );
	}
	$stored = chkm_store_photo( isset( $_FILES['photo'] ) && is_array( $_FILES['photo'] ) ? $_FILES['photo'] : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked and re-encoded by chkm_store_photo().
	if ( is_wp_error( $stored ) ) {
		$done( 'photo_failed' );
	}
	chkm_set_photo( $kind, (int) $row->id, $stored );
	$done( 'photo_saved' );
}

/**
 * The add or change photo form for a member or adult, in My household.
 *
 * @param string $kind   member or adult.
 * @param object $row    Member or authorized adult row.
 * @param string $name   The person's name.
 * @param string $return_url Where to come back to.
 */
function chkm_render_photo_form( $kind, $row, $name, $return_url ) {
	if ( ! chkm_photos_enabled() ) {
		return;
	}
	?>
	<div class="chkm-photo-edit">
		<?php chkm_render_photo( $kind, $row, $name ); ?>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-inline">
			<input type="hidden" name="action" value="chkm_household_photo">
			<input type="hidden" name="kind" value="<?php echo esc_attr( $kind ); ?>">
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $row->id ); ?>">
			<input type="hidden" name="return" value="<?php echo esc_url( $return_url ); ?>">
			<?php wp_nonce_field( 'chkm_household' ); ?>
			<label><span><?php echo empty( $row->photo ) ? esc_html__( 'Add a photo', 'checkmate-checkin' ) : esc_html__( 'Change photo', 'checkmate-checkin' ); ?></span>
				<input type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/heic" required></label>
			<button type="submit" class="chkm-button chkm-button-secondary"><?php esc_html_e( 'Upload', 'checkmate-checkin' ); ?></button>
		</form>
		<?php if ( ! empty( $row->photo ) ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-inline">
				<input type="hidden" name="action" value="chkm_household_photo">
				<input type="hidden" name="kind" value="<?php echo esc_attr( $kind ); ?>">
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $row->id ); ?>">
				<input type="hidden" name="remove" value="1">
				<input type="hidden" name="return" value="<?php echo esc_url( $return_url ); ?>">
				<?php wp_nonce_field( 'chkm_household' ); ?>
				<button type="submit" class="chkm-link-button chkm-danger"><?php esc_html_e( 'Remove photo', 'checkmate-checkin' ); ?></button>
			</form>
		<?php endif; ?>
	</div>
	<?php
}

// ---------------------------------------------------------------------------
// Staff take a photo at check-in
// ---------------------------------------------------------------------------

/**
 * Whether staff (or a staff station) may take a photo of a household member
 * or pickup adult for an activity: photos on, they may check people out
 * there, someone of that household is checked in to it now (in a room they
 * may see), and nobody has added a photo yet. A family's own photo is never
 * replaced by staff; the family can change or remove a staff photo in My
 * household.
 *
 * @param object $event Event row.
 * @param string $kind  member or adult.
 * @param object $row   Member or authorized adult row (id, household_id, photo).
 * @return bool
 */
function chkm_staff_may_take_photo( $event, $kind, $row ) {
	if ( ! chkm_photos_enabled() || ! $row || '' !== (string) $row->photo || empty( $row->household_id ) ) {
		return false;
	}
	if ( ! function_exists( 'chkm_staff_can_check_out' ) || ! chkm_staff_can_check_out( $event ) || chkm_emergency_only( (int) $event->workspace_id ) ) {
		return false;
	}
	$limits = chkm_event_room_limits( $event );
	foreach ( chkm_get_open_checkins( (int) $event->id ) as $open ) {
		if ( (int) $open->household_id !== (int) $row->household_id || ! chkm_room_limit_allows( $limits, (int) $open->room_id ) ) {
			continue;
		}
		if ( 'adult' === $kind || (int) $open->member_id === (int) $row->id ) {
			return true;
		}
	}
	return false;
}

/**
 * The Take photo button for one person on Who's here. On a phone or tablet
 * the camera opens; elsewhere a file can be chosen.
 *
 * @param object $event Event row.
 * @param string $kind  member or adult.
 * @param object $row   Member or authorized adult row.
 * @param string $name  The person's name.
 */
function chkm_render_take_photo( $event, $kind, $row, $name ) {
	$id = 'chkm-take-' . ( 'adult' === $kind ? 'a' : 'm' ) . (int) $row->id;
	chkm_page_script( CHKM_URL . 'assets/take-photo.js?ver=' . CHKM_VERSION . '.' . (int) @filemtime( CHKM_DIR . 'assets/take-photo.js' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file just gets no time.
	?>
	<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-take-photo">
		<?php chkm_checkin_form_fields( $event, 'chkm_staff_photo' ); ?>
		<input type="hidden" name="kind" value="<?php echo esc_attr( 'adult' === $kind ? 'adult' : 'member' ); ?>">
		<input type="hidden" name="id" value="<?php echo esc_attr( (string) (int) $row->id ); ?>">
		<label for="<?php echo esc_attr( $id ); ?>" class="chkm-chip chkm-take-photo-label">
			<?php
			/* translators: %s: the person's name */
			echo esc_html( sprintf( __( 'Take photo of %s', 'checkmate-checkin' ), $name ) );
			?>
		</label>
		<input type="file" id="<?php echo esc_attr( $id ); ?>" name="photo" accept="image/*" capture="environment" data-chkm-autosubmit class="chkm-take-photo-input">
		<button type="submit" class="chkm-button chkm-button-secondary chkm-take-photo-save"><?php esc_html_e( 'Save photo', 'checkmate-checkin' ); ?></button>
	</form>
	<?php
}

add_action( 'admin_post_chkm_staff_photo', 'chkm_handle_staff_photo' );
add_action( 'admin_post_nopriv_chkm_staff_photo', 'chkm_handle_staff_photo' );
/** Form handler: staff take a photo of a child or pickup adult from Who's here. */
function chkm_handle_staff_photo() {
	$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event().
	$event = chkm_checkin_posted_event( $post );
	$kind  = 'adult' === ( $post['kind'] ?? '' ) ? 'adult' : 'member';
	$row   = chkm_photo_owner_row( $kind, absint( $post['id'] ?? 0 ) );
	$back  = array( 'chkm_view' => 'roster' );
	if ( ! chkm_staff_may_take_photo( $event, $kind, $row ) ) {
		chkm_checkin_redirect( $event, $back + array( 'chkm_photo' => 'denied' ) );
	}
	$stored = chkm_store_photo( isset( $_FILES['photo'] ) && is_array( $_FILES['photo'] ) ? $_FILES['photo'] : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- nonce checked by chkm_checkin_posted_event(); file re-encoded by chkm_store_photo().
	if ( is_wp_error( $stored ) ) {
		chkm_checkin_redirect( $event, $back + array( 'chkm_photo' => 'failed' ) );
	}
	chkm_set_photo( $kind, (int) $row->id, $stored );
	chkm_log(
		'photo_taken_by_staff',
		(int) $event->workspace_id,
		'household',
		(int) $row->household_id,
		array(
			'kind'  => $kind,
			'event' => (int) $event->id,
		)
	);
	chkm_checkin_redirect( $event, $back + array( 'chkm_photo' => 'saved' ) );
}

/**
 * The notice on Who's here after Take photo.
 */
function chkm_render_take_photo_notice() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a notice after a redirect.
	$done = isset( $_GET['chkm_photo'] ) ? sanitize_key( wp_unslash( $_GET['chkm_photo'] ) ) : '';
	$all  = array(
		'saved'  => array( true, __( 'Photo saved. The family sees it in My household and can change it.', 'checkmate-checkin' ) ),
		'failed' => array( false, __( 'The photo could not be saved. Please try again.', 'checkmate-checkin' ) ),
		'denied' => array( false, __( 'That photo cannot be taken here: the person already has one, or is not checked in now.', 'checkmate-checkin' ) ),
	);
	if ( isset( $all[ $done ] ) ) {
		printf( '<p class="%1$s" role="status">%2$s</p>', $all[ $done ][0] ? 'chkm-ok' : 'chkm-alert', esc_html( $all[ $done ][1] ) );
	}
}
