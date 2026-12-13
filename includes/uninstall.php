<?php
/**
 * What deleting the plugin removes (uninstall.php runs these).
 *
 * | Always                                   | With "Delete all CheckMate data"        | With "Also delete CheckMate-only accounts" |
 * |------------------------------------------|-----------------------------------------|--------------------------------------------|
 * | Roles and capabilities (holders who are  | Every wp_chkm_* table, every chkm_*     | Users whose only roles are CheckMate roles |
 * | left with no role become Subscribers),   | option, transient and user setting,     | (Member, Manager). Their posts go to the   |
 * | keys and stored credentials, devices     | member photos and import files, app     | admin deleting the plugin. Never anyone    |
 * | with notifications on, scheduled jobs.   | icons, logos the rest of the site does  | with another role, nor a super admin.      |
 * |                                          | not use.                                |                                            |
 *
 * Pages that hold CheckMate shortcodes are the site's own content and stay.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Post meta that marks a Media Library item CheckMate uploaded (logos). */
define( 'CHKM_MEDIA_META', '_chkm_media' );

/**
 * Mark a Media Library item as CheckMate's, so full removal can delete it.
 *
 * @param int|WP_Error $attachment_id Attachment id.
 * @return int|WP_Error The same value.
 */
function chkm_mark_media( $attachment_id ) {
	if ( is_int( $attachment_id ) && $attachment_id > 0 ) {
		update_post_meta( $attachment_id, CHKM_MEDIA_META, 1 );
	}
	return $attachment_id;
}

/**
 * Users whose every role on this site is a CheckMate role, so the account
 * exists only for CheckMate, and CheckMate sign-ups still waiting for
 * approval (they have no role yet). Anyone holding any other role, Subscriber
 * included, is left out, and so are super admins and the current user.
 *
 * @return int[] User ids.
 */
function chkm_checkmate_only_user_ids() {
	$ours  = chkm_checkmate_roles();
	$users = array_merge(
		get_users(
			array(
				'role__in' => $ours,
				'fields'   => 'all',
			)
		),
		get_users(
			array(
				'meta_key' => 'chkm_pending', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a handful of accounts, once, on uninstall.
				'blog_id'  => 0,
				'fields'   => 'all',
			)
		)
	);
	$ids   = array();
	foreach ( $users as $user ) {
		$roles   = array_values( (array) $user->roles );
		$pending = ! $roles && ( ! is_multisite() || is_user_member_of_blog( $user->ID ) );
		if ( ( ! $roles && ! $pending ) || array_diff( $roles, $ours ) || in_array( (int) $user->ID, $ids, true ) ) {
			continue;
		}
		if ( is_super_admin( $user->ID ) || get_current_user_id() === (int) $user->ID ) {
			continue;
		}
		$ids[] = (int) $user->ID;
	}
	return $ids;
}

/**
 * Who gets the posts of deleted accounts: the administrator deleting the
 * plugin, otherwise the site's first administrator.
 *
 * @return int User id, or 0 when there is no administrator.
 */
function chkm_uninstall_reassign_to() {
	$me = get_current_user_id();
	if ( $me && user_can( $me, 'delete_users' ) ) {
		return $me;
	}
	$admins = get_users(
		array(
			'role'    => 'administrator',
			'number'  => 1,
			'orderby' => 'ID',
			'order'   => 'ASC',
			'fields'  => 'ID',
		)
	);
	return $admins ? (int) $admins[0] : 0;
}

/**
 * Delete the CheckMate-only accounts. Their posts and links go to an
 * administrator; without one, an account that wrote posts is kept. On
 * multisite the person is only removed from this site.
 *
 * @return int[] Ids deleted.
 */
function chkm_delete_checkmate_only_users() {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	$to      = chkm_uninstall_reassign_to();
	$deleted = array();
	foreach ( chkm_checkmate_only_user_ids() as $id ) {
		if ( ! $to && count_user_posts( $id, get_post_types(), false ) ) {
			continue;
		}
		if ( wp_delete_user( $id, $to ? $to : null ) ) {
			$deleted[] = $id;
		}
	}
	return $deleted;
}

/**
 * Attachment ids held under a logo_id key anywhere in a value.
 *
 * @param mixed $value Option value.
 * @return int[]
 */
function chkm_logo_ids_in( $value ) {
	$ids = array();
	if ( is_array( $value ) ) {
		foreach ( $value as $key => $item ) {
			if ( is_string( $key ) && 'logo_id' === substr( $key, -7 ) && is_scalar( $item ) && (int) $item > 0 ) {
				$ids[] = (int) $item;
			} else {
				$ids = array_merge( $ids, chkm_logo_ids_in( $item ) );
			}
		}
	}
	return $ids;
}

/**
 * Whether the rest of the site uses a Media Library item: as the site logo or
 * icon, as a featured image, or in a post's content.
 *
 * @param int $id Attachment id.
 * @return bool
 */
function chkm_media_used_elsewhere( $id ) {
	global $wpdb;
	if ( in_array( $id, array( (int) get_theme_mod( 'custom_logo' ), (int) get_option( 'site_icon' ) ), true ) ) {
		return true;
	}
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %s LIMIT 1", (string) $id ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return true;
	}
	$file  = basename( (string) get_attached_file( $id ) );
	$where = $wpdb->prepare( 'post_content LIKE %s', '%' . $wpdb->esc_like( 'wp-image-' . $id ) . '%' );
	if ( '' !== $file ) {
		$where .= $wpdb->prepare( ' OR post_content LIKE %s', '%' . $wpdb->esc_like( pathinfo( $file, PATHINFO_FILENAME ) ) . '%' );
	}
	return (bool) $wpdb->get_var( "SELECT 1 FROM {$wpdb->posts} WHERE post_type NOT IN ('attachment', 'revision') AND ( {$where} ) LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is prepared above.
}

/**
 * Media Library items CheckMate uploaded: those marked when uploaded, and the
 * logos its settings point to (which may have been picked from the Media
 * Library). Anything the rest of the site uses is kept.
 *
 * @return int[]
 */
function chkm_uninstall_media_ids() {
	global $wpdb;
	$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", CHKM_MEDIA_META ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( array( 'chkm_branding', 'chkm_org_branding', 'chkm_ws_branding', 'chkm_poster_styles', 'chkm_poster_choices' ) as $option ) {
		$ids = array_merge( $ids, chkm_logo_ids_in( get_option( $option ) ) );
	}
	$out = array();
	foreach ( array_unique( $ids ) as $id ) {
		if ( $id > 0 && 'attachment' === get_post_type( $id ) && ! chkm_media_used_elsewhere( $id ) ) {
			$out[] = $id;
		}
	}
	return $out;
}

/** Unschedule every CheckMate job, whatever its arguments. */
function chkm_uninstall_cron() {
	$hooks = array();
	foreach ( (array) _get_cron_array() as $events ) {
		foreach ( array_keys( (array) $events ) as $hook ) {
			if ( 0 === strpos( (string) $hook, 'chkm_' ) ) {
				$hooks[ $hook ] = true;
			}
		}
	}
	foreach ( array_keys( $hooks ) as $hook ) {
		wp_unschedule_hook( $hook );
	}
}

/**
 * Remove a folder of CheckMate's in uploads with everything in it.
 *
 * @param string $dir Folder path.
 */
function chkm_uninstall_folder( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$files = array_merge( (array) glob( trailingslashit( $dir ) . '*' ), (array) glob( trailingslashit( $dir ) . '.[!.]*' ) );
	foreach ( $files as $file ) {
		if ( is_file( (string) $file ) ) {
			wp_delete_file( (string) $file );
		}
	}
	rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own folder, now empty.
}

/**
 * Remove everything CheckMate stored: tables, options, transients, user
 * settings, files and its logos. Accounts are separate:
 * chkm_delete_checkmate_only_users().
 */
function chkm_uninstall_data() {
	global $wpdb;
	foreach ( chkm_uninstall_media_ids() as $id ) {
		wp_delete_attachment( $id, true );
	}
	$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'chkm_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $tables as $table ) {
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $table ) . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
	}
	$up = wp_upload_dir( null, false );
	chkm_uninstall_folder( trailingslashit( $up['basedir'] ) . 'checkmate-private' );
	chkm_uninstall_folder( trailingslashit( $up['basedir'] ) . 'checkmate-app-icons' );
	foreach ( array( 'chkm\_%', '\_transient\_chkm\_%', '\_transient\_timeout\_chkm\_%', '\_site\_transient\_chkm\_%', '\_site\_transient\_timeout\_chkm\_%' ) as $like ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", 'chkm\_%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s", CHKM_MEDIA_META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	wp_cache_flush();
}
