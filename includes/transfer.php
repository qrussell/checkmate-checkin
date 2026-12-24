<?php
/**
 * Move CheckMate to another website: one export file with the setup
 * (organizations, workspaces, roles, rooms, activities, volunteer positions,
 * settings, branding) and, if asked, the families. Import reads it into a
 * site that has no CheckMate workspaces or families yet.
 *
 * What never goes in the file:
 * - Secrets that belong to the old site: the app notification keys, label
 *   printer signing keys, Google, text message and Turnstile credentials.
 * - Secret links: the site, access, workspace, activity and registration
 *   keys. The new site makes new ones, so old QR codes and posters stop
 *   working and nobody can use a copy of the file to open the new site.
 * - Stations, invites, sign-in tokens and pickup codes.
 * - Check-in history, registrations, signed slips, messages and the log.
 * - Practice workspaces and their sample families.
 *
 * Families get new family codes on import, and each family is emailed its
 * new code (chkm_queue_code_emails()). People are carried by email: an
 * account with that email on the new site is used, otherwise one is made
 * without a password (they sign in with an emailed code or Google). Only
 * CheckMate roles are carried, never a WordPress role such as Administrator.
 *
 * The functions that build and check the file's shape hold no WordPress
 * state where they can, so they can be unit tested.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** What the file says it is. */
define( 'CHKM_TRANSFER_FORMAT', 'checkmate-export' );

/** Version of the file's layout. Import refuses a newer one. */
define( 'CHKM_TRANSFER_VERSION', 1 );

/**
 * The tables the file carries, in import order (parents first). For each:
 * - group: setup or families.
 * - drop:  columns never exported (secrets, or remade on import).
 * - users: columns holding a user id, carried as an email.
 * - refs:  columns holding another table's id => that table.
 * - where: extra SQL condition on export (no user input in it).
 *
 * @return array<string, array>
 */
function chkm_transfer_tables() {
	$tables = array(
		'organizations'        => array(
			'group' => 'setup',
		),
		'organization_people'  => array(
			'group' => 'setup',
			'users' => array( 'user_id' ),
			'refs'  => array( 'organization_id' => 'organizations' ),
			'drop'  => array( 'added_by' ),
		),
		'workspaces'           => array(
			'group' => 'setup',
			'drop'  => array( 'secret_key', 'practice_of' ),
			'users' => array( 'owner_id', 'created_by', 'approved_by' ),
			'refs'  => array( 'organization_id' => 'organizations' ),
			'where' => 'is_practice = 0',
		),
		'workspace_roles'      => array(
			'group' => 'setup',
			'refs'  => array( 'workspace_id' => 'workspaces' ),
		),
		'rooms'                => array(
			'group' => 'setup',
			'refs'  => array( 'workspace_id' => 'workspaces' ),
		),
		'workspace_people'     => array(
			'group' => 'setup',
			'users' => array( 'user_id' ),
			'refs'  => array( 'workspace_id' => 'workspaces' ),
			'drop'  => array( 'added_by' ),
		),
		'events'               => array(
			'group' => 'setup',
			'drop'  => array( 'secret_key', 'registration_key' ),
			'users' => array( 'created_by' ),
			'refs'  => array(
				'organization_id' => 'organizations',
				'workspace_id'    => 'workspaces',
			),
		),
		'positions'            => array(
			'group' => 'setup',
			'refs'  => array(
				'event_id'     => 'events',
				'workspace_id' => 'workspaces',
			),
		),
		'households'           => array(
			'group' => 'families',
			'drop'  => array( 'household_code', 'code_changed_at', 'practice_ws' ),
			'users' => array( 'owner_user_id', 'created_by' ),
			'where' => 'practice_ws = 0',
		),
		'members'              => array(
			'group' => 'families',
			'users' => array( 'user_id' ),
			'refs'  => array( 'household_id' => 'households' ),
		),
		'authorized_adults'    => array(
			'group' => 'families',
			'users' => array( 'user_id' ),
			'refs'  => array( 'household_id' => 'households' ),
			'drop'  => array( 'added_by', 'verified_ws' ),
		),
		'household_workspaces' => array(
			'group' => 'families',
			'refs'  => array(
				'household_id' => 'households',
				'workspace_id' => 'workspaces',
			),
			'drop'  => array( 'added_by' ),
		),
	);
	/**
	 * Add-ons' tables in the site transfer file, added after CheckMate's own
	 * (so their refs can point at them). Each needs an id column; the key is
	 * the table name without the wp_chkm_ prefix.
	 *
	 * @param array $tables Name => group, drop, users, refs, where.
	 */
	$more = (array) apply_filters( 'chkm_transfer_tables', array() );
	return $tables + array_diff_key( $more, $tables );
}

/**
 * Settings options the file carries, with the keys left out of each because
 * they are secrets or belong to the old site.
 *
 * @return array<string, string[]|null> Option name => keys to drop (null: carry none of it but the listed keep keys).
 */
function chkm_transfer_option_rules() {
	$rules = array(
		'chkm_settings'            => array(),
		'chkm_branding'            => array(),
		'chkm_workspace_templates' => array(),
		'chkm_signin'              => array( 'google_client_id', 'google_client_secret' ),
		'chkm_access'              => array( 'turnstile_site_key', 'turnstile_secret' ),
	);
	/**
	 * Add-ons' settings in the site transfer file, with their secret keys
	 * to leave out. Secret options (chkm_transfer_secret_options) never go.
	 *
	 * @param array $more Option name => keys to drop.
	 */
	$more = (array) apply_filters( 'chkm_transfer_option_rules', array() );
	return $rules + array_diff_key( $more, $rules );
}

/**
 * Option names that must never be in an export file, whatever a filter or a
 * later change adds. Checked on export and on import.
 *
 * @return string[]
 */
function chkm_transfer_secret_options() {
	$own = array( 'chkm_push_vapid', 'chkm_qz_signing', 'chkm_text_settings', 'chkm_secret_key', 'chkm_access_key' );
	/**
	 * Add-ons' options that must never be in a transfer file. CheckMate's own
	 * stay on the list whatever this returns.
	 *
	 * @param string[] $more Option names.
	 */
	return array_values( array_unique( array_merge( $own, array_map( 'strval', (array) apply_filters( 'chkm_transfer_secret_options', array() ) ) ) ) );
}

/**
 * Remove the dropped keys from an option's value.
 *
 * @param mixed    $value Option value.
 * @param string[] $drop  Keys to remove.
 * @return mixed
 */
function chkm_transfer_clean_option( $value, array $drop ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	foreach ( $drop as $key ) {
		unset( $value[ $key ] );
	}
	return $value;
}

/**
 * Prepare one exported row: drop columns, turn user ids into references
 * to the file's people list.
 *
 * @param array    $row   Row as an associative array.
 * @param array    $spec  The table's entry from chkm_transfer_tables().
 * @param callable $user  Turns a user id into a people-list key ('' for none).
 * @return array
 */
function chkm_transfer_export_row( array $row, array $spec, callable $user ) {
	foreach ( (array) ( $spec['drop'] ?? array() ) as $col ) {
		unset( $row[ $col ] );
	}
	foreach ( (array) ( $spec['users'] ?? array() ) as $col ) {
		if ( array_key_exists( $col, $row ) ) {
			$row[ $col ] = empty( $row[ $col ] ) ? '' : (string) call_user_func( $user, (int) $row[ $col ] );
		}
	}
	return $row;
}

/**
 * Check a decoded file before anything is imported.
 *
 * @param mixed $data Decoded JSON.
 * @return true|string True, or why it can't be imported.
 */
function chkm_transfer_check_file( $data ) {
	if ( ! is_array( $data ) || CHKM_TRANSFER_FORMAT !== ( $data['format'] ?? '' ) ) {
		return __( 'This is not a CheckMate export file.', 'checkmate-checkin' );
	}
	if ( (int) ( $data['version'] ?? 0 ) < 1 || (int) $data['version'] > CHKM_TRANSFER_VERSION ) {
		return __( 'This file was made by a newer CheckMate. Update CheckMate on this site, then import it again.', 'checkmate-checkin' );
	}
	if ( ! isset( $data['tables'] ) || ! is_array( $data['tables'] ) ) {
		return __( 'The file has no CheckMate setup in it.', 'checkmate-checkin' );
	}
	foreach ( chkm_transfer_secret_options() as $name ) {
		if ( isset( $data['options'][ $name ] ) ) {
			return __( 'The file holds secrets from the other site, so it was not imported. Make a new export with this version of CheckMate.', 'checkmate-checkin' );
		}
	}
	return true;
}

/**
 * How many of each thing a file holds, for the preview.
 *
 * @param array $data Checked file.
 * @return array<string,int>
 */
function chkm_transfer_counts( array $data ) {
	$count = function ( $table ) use ( $data ) {
		return isset( $data['tables'][ $table ] ) && is_array( $data['tables'][ $table ] ) ? count( $data['tables'][ $table ] ) : 0;
	};
	$kids  = 0;
	foreach ( (array) ( $data['tables']['members'] ?? array() ) as $row ) {
		if ( 'child' === ( $row['member_type'] ?? '' ) ) {
			++$kids;
		}
	}
	return array(
		'organizations' => $count( 'organizations' ),
		'workspaces'    => $count( 'workspaces' ),
		'rooms'         => $count( 'rooms' ),
		'events'        => $count( 'events' ),
		'people'        => count( (array) ( $data['people'] ?? array() ) ),
		'households'    => $count( 'households' ),
		'children'      => $kids,
		'photos'        => count( (array) ( $data['photos'] ?? array() ) ),
	);
}

/**
 * A room list ("3,7") with old room ids turned into new ones. Rooms that
 * did not come over are left out.
 *
 * @param string $ids Comma-separated ids.
 * @param array  $map  Old room id => new room id.
 * @return string
 */
function chkm_transfer_map_id_list( $ids, array $map ) {
	$out = array();
	foreach ( array_filter( array_map( 'absint', explode( ',', (string) $ids ) ) ) as $id ) {
		if ( isset( $map[ $id ] ) ) {
			$out[] = (int) $map[ $id ];
		}
	}
	return implode( ',', $out );
}

// ---------------------------------------------------------------------------
// Export
// ---------------------------------------------------------------------------

/**
 * A logo as data for the file: its bytes, type and name. Empty when there is
 * no logo or it can't be read.
 *
 * @param int $attachment_id Media library id.
 * @return array
 */
function chkm_transfer_export_logo( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id ) {
		return array();
	}
	$path = get_attached_file( $attachment_id );
	$type = (string) get_post_mime_type( $attachment_id );
	if ( ! $path || ! is_readable( $path ) || 0 !== strpos( $type, 'image/' ) || filesize( $path ) > 4 * MB_IN_BYTES ) {
		return array();
	}
	return array(
		'name' => sanitize_file_name( wp_basename( $path ) ),
		'type' => $type,
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a local media file, stored as text in the export.
		'data' => base64_encode( (string) file_get_contents( $path ) ),
	);
}

/**
 * Build the export.
 *
 * @param bool $families Include families (households, people in them, pickups, photos).
 * @return array The file's content.
 */
function chkm_transfer_export( $families ) {
	global $wpdb;
	$people = array();
	$user   = function ( $id ) use ( &$people ) {
		$u = $id ? get_userdata( $id ) : false;
		if ( ! $u || ! is_email( $u->user_email ) ) {
			return '';
		}
		$key = strtolower( $u->user_email );
		if ( ! isset( $people[ $key ] ) ) {
			$people[ $key ] = array(
				'email'        => $u->user_email,
				'first_name'   => (string) $u->first_name,
				'last_name'    => (string) $u->last_name,
				'display_name' => (string) $u->display_name,
				'phone'        => (string) get_user_meta( $u->ID, 'chkm_phone', true ),
				'contact_pref' => (string) get_user_meta( $u->ID, 'chkm_contact_pref', true ),
				'roles'        => array_values( array_filter( (array) $u->roles, 'chkm_transfer_is_checkmate_role' ) ),
			);
		}
		return $key;
	};

	$tables = array();
	foreach ( chkm_transfer_tables() as $name => $spec ) {
		if ( 'families' === $spec['group'] && ! $families ) {
			continue;
		}
		$table = chkm_table( $name );
		$where = isset( $spec['where'] ) ? 'WHERE ' . $spec['where'] : '';
		// Keep rows that point at a left-out workspace (practice) out too.
		if ( isset( $spec['refs']['workspace_id'] ) ) {
			$ws    = chkm_table( 'workspaces' );
			$where = "WHERE (workspace_id = 0 OR workspace_id IN (SELECT id FROM {$ws} WHERE is_practice = 0))";
		}
		if ( isset( $spec['refs']['household_id'] ) ) {
			$hh     = chkm_table( 'households' );
			$where .= ( '' === $where ? 'WHERE' : ' AND' ) . " household_id IN (SELECT id FROM {$hh} WHERE practice_ws = 0)";
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table names from chkm_table(), conditions are fixed strings.
		$rows = (array) $wpdb->get_results( "SELECT * FROM {$table} {$where} ORDER BY id ASC", ARRAY_A );
		foreach ( $rows as $i => $row ) {
			$rows[ $i ] = chkm_transfer_export_row( $row, $spec, $user );
		}
		$tables[ $name ] = $rows;
	}

	$options = array();
	foreach ( chkm_transfer_option_rules() as $name => $drop ) {
		$value = get_option( $name, null );
		if ( null !== $value ) {
			$options[ $name ] = chkm_transfer_clean_option( $value, $drop );
		}
	}
	$logos = array();
	if ( ! empty( $options['chkm_branding']['logo_id'] ) ) {
		$logos['site'] = chkm_transfer_export_logo( $options['chkm_branding']['logo_id'] );
	}
	$org_brand = get_option( CHKM_ORG_BRANDING_OPTION, array() );
	if ( is_array( $org_brand ) && $org_brand ) {
		$options[ CHKM_ORG_BRANDING_OPTION ] = $org_brand;
		foreach ( $org_brand as $org_id => $brand ) {
			if ( ! empty( $brand['logo_id'] ) ) {
				$logos[ 'org' . absint( $org_id ) ] = chkm_transfer_export_logo( $brand['logo_id'] );
			}
		}
	}
	$posters = get_option( CHKM_POSTER_OPTION, array() );
	if ( is_array( $posters ) && $posters ) {
		$options[ CHKM_POSTER_OPTION ] = $posters;
	}
	foreach ( chkm_transfer_secret_options() as $name ) {
		unset( $options[ $name ] );
	}

	$photos = array();
	if ( $families ) {
		$dir = chkm_photo_dir();
		foreach ( array( 'members', 'authorized_adults' ) as $name ) {
			foreach ( $tables[ $name ] as $row ) {
				$file = (string) ( $row['photo'] ?? '' );
				if ( '' !== $file && chkm_valid_photo_name( $file ) && '' !== $dir && is_readable( $dir . $file ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- CheckMate's own private photo files.
					$photos[ $file ] = base64_encode( (string) file_get_contents( $dir . $file ) );
				}
			}
		}
	}

	return array(
		'format'         => CHKM_TRANSFER_FORMAT,
		'version'        => CHKM_TRANSFER_VERSION,
		'plugin_version' => CHKM_VERSION,
		'db_version'     => (string) get_option( 'chkm_db_version' ),
		'exported_at'    => gmdate( 'c' ),
		'from_site'      => home_url( '/' ),
		'default_org'    => chkm_default_organization_id(),
		'families'       => (bool) $families,
		'tables'         => $tables,
		'options'        => $options,
		'logos'          => array_filter( $logos ),
		'people'         => $people,
		'photos'         => $photos,
	);
}

/**
 * Whether a WordPress role is one of CheckMate's own.
 *
 * @param string $role Role name.
 * @return bool
 */
function chkm_transfer_is_checkmate_role( $role ) {
	return 0 === strpos( (string) $role, 'chkm_' );
}

// ---------------------------------------------------------------------------
// Import
// ---------------------------------------------------------------------------

/**
 * Whether this site can take an import: it has no CheckMate workspaces or
 * families yet (practice ones aside). Import adds; it never merges into or
 * replaces what a site already has.
 *
 * @return bool
 */
function chkm_transfer_site_is_empty() {
	global $wpdb;
	$ws = chkm_table( 'workspaces' );
	$hh = chkm_table( 'households' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table names from chkm_table().
	$n = (int) $wpdb->get_var( "SELECT (SELECT COUNT(*) FROM {$ws} WHERE is_practice = 0) + (SELECT COUNT(*) FROM {$hh} WHERE practice_ws = 0)" );
	return 0 === $n;
}

/**
 * The columns a table has on this site.
 *
 * @param string $name Table short name.
 * @return string[]
 */
function chkm_transfer_columns( $name ) {
	global $wpdb;
	static $cache = array();
	if ( ! isset( $cache[ $name ] ) ) {
		$table = chkm_table( $name );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name from chkm_table(); reads the column list.
		$cache[ $name ] = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$table}" );
	}
	return $cache[ $name ];
}

/**
 * Find or make the account for one person in the file. An existing account
 * keeps its WordPress role and gains the CheckMate roles the person had.
 * A new one has no password: its owner signs in with an emailed code or Google.
 *
 * @param array $person Entry of the file's people list.
 * @return int User id, or 0.
 */
function chkm_transfer_user( array $person ) {
	$email = sanitize_email( (string) ( $person['email'] ?? '' ) );
	if ( ! is_email( $email ) ) {
		return 0;
	}
	$roles = array_filter( array_map( 'sanitize_key', (array) ( $person['roles'] ?? array() ) ), 'chkm_transfer_is_checkmate_role' );
	$roles = array_intersect( $roles, array_keys( wp_roles()->roles ) );
	$found = get_user_by( 'email', $email );
	if ( $found ) {
		foreach ( $roles as $role ) {
			if ( ! in_array( $role, (array) $found->roles, true ) ) {
				$found->add_role( $role );
			}
		}
		return (int) $found->ID;
	}
	$first = sanitize_text_field( (string) ( $person['first_name'] ?? '' ) );
	$last  = sanitize_text_field( (string) ( $person['last_name'] ?? '' ) );
	$name  = sanitize_text_field( (string) ( $person['display_name'] ?? '' ) );
	$id    = wp_insert_user(
		array(
			'user_login'   => chkm_username_from_email( $email, 'username_exists' ),
			'user_email'   => $email,
			'user_pass'    => wp_generate_password( 32, true, true ),
			'first_name'   => $first,
			'last_name'    => $last,
			'display_name' => '' !== $name ? $name : $email,
			'role'         => $roles ? reset( $roles ) : 'chkm_member',
		)
	);
	if ( is_wp_error( $id ) ) {
		return 0;
	}
	$user = get_userdata( $id );
	foreach ( array_slice( array_values( $roles ), 1 ) as $role ) {
		$user->add_role( $role );
	}
	if ( ! in_array( 'chkm_member', (array) $user->roles, true ) ) {
		$user->add_role( 'chkm_member' );
	}
	update_user_meta( $id, 'chkm_no_password', 1 );
	$phone = chkm_normalize_phone( (string) ( $person['phone'] ?? '' ) );
	if ( '' !== $phone ) {
		update_user_meta( $id, 'chkm_phone', $phone );
	}
	$pref = (string) ( $person['contact_pref'] ?? '' );
	update_user_meta( $id, 'chkm_contact_pref', 'text' === $pref ? 'text' : 'email' );
	chkm_log( 'account_created', null, 'user', $id, array( 'by' => 'import' ) );
	return (int) $id;
}

/**
 * A logo from the file, added to the media library.
 *
 * @param array $logo name, type, data.
 * @return int Attachment id, or 0.
 */
function chkm_transfer_import_logo( $logo ) {
	if ( ! is_array( $logo ) || empty( $logo['data'] ) || 0 !== strpos( (string) ( $logo['type'] ?? '' ), 'image/' ) ) {
		return 0;
	}
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the logo's bytes, stored as text in the export.
	$bytes = base64_decode( (string) $logo['data'], true );
	$name  = sanitize_file_name( (string) ( $logo['name'] ?? 'logo.png' ) );
	if ( false === $bytes || '' === $bytes || strlen( $bytes ) > 4 * MB_IN_BYTES ) {
		return 0;
	}
	$check = wp_check_filetype( $name );
	if ( empty( $check['type'] ) || 0 !== strpos( $check['type'], 'image/' ) ) {
		return 0;
	}
	$saved = wp_upload_bits( $name, null, $bytes );
	if ( ! empty( $saved['error'] ) ) {
		return 0;
	}
	$id = wp_insert_attachment(
		array(
			'post_mime_type' => $check['type'],
			'post_title'     => preg_replace( '/\.[^.]+$/', '', $name ),
			'post_status'    => 'inherit',
		),
		$saved['file']
	);
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $saved['file'] ) );
	chkm_mark_media( (int) $id );
	return (int) $id;
}

/**
 * A photo from the file, re-saved in this site's private photo folder.
 * It goes through the same shrink-and-re-save as an upload.
 *
 * @param string $b64 Photo bytes, base64.
 * @return string New photo name, or ''.
 */
function chkm_transfer_import_photo( $b64 ) {
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- photo bytes, stored as text in the export.
	$bytes = base64_decode( (string) $b64, true );
	if ( false === $bytes || '' === $bytes || strlen( $bytes ) > CHKM_PHOTO_MAX_BYTES ) {
		return '';
	}
	$tmp = wp_tempnam( 'chkm-photo' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a temporary file for chkm_store_photo().
	file_put_contents( $tmp, $bytes );
	$name = chkm_store_photo_file( $tmp, 'photo.jpg' );
	wp_delete_file( $tmp );
	return is_wp_error( $name ) ? '' : (string) $name;
}

/**
 * Import a checked file into an empty site.
 *
 * @param array $data Checked file (chkm_transfer_check_file()).
 * @return array|WP_Error Counts of what was added, and the households to email.
 */
function chkm_transfer_import( array $data ) {
	global $wpdb;
	if ( ! chkm_transfer_site_is_empty() ) {
		return new WP_Error( 'not_empty', __( 'This site already has CheckMate workspaces or families. Import only works on a site that has none yet.', 'checkmate-checkin' ) );
	}
	$users = array();
	foreach ( (array) ( $data['people'] ?? array() ) as $key => $person ) {
		$users[ (string) $key ] = is_array( $person ) ? chkm_transfer_user( $person ) : 0;
	}
	$map         = array();
	$default_old = absint( $data['default_org'] ?? 0 );
	$now         = current_time( 'mysql', true );
	$photos      = (array) ( $data['photos'] ?? array() );
	$households  = array();

	foreach ( chkm_transfer_tables() as $name => $spec ) {
		$map[ $name ] = array();
		$rows         = $data['tables'][ $name ] ?? array();
		if ( ! is_array( $rows ) ) {
			continue;
		}
		$columns = chkm_transfer_columns( $name );
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$old_id = absint( $row['id'] ?? 0 );
			unset( $row['id'] );
			foreach ( (array) ( $spec['drop'] ?? array() ) as $col ) {
				unset( $row[ $col ] );
			}
			foreach ( (array) ( $spec['users'] ?? array() ) as $col ) {
				if ( array_key_exists( $col, $row ) ) {
					$row[ $col ] = ! empty( $users[ (string) $row[ $col ] ] ) ? $users[ (string) $row[ $col ] ] : null;
				}
			}
			$skip = false;
			foreach ( (array) ( $spec['refs'] ?? array() ) as $col => $parent ) {
				$ref = absint( $row[ $col ] ?? 0 );
				if ( ! $ref && 'events' === $name && 'workspace_id' === $col ) {
					continue; // A site-wide activity with no workspace.
				}
				if ( ! isset( $map[ $parent ][ $ref ] ) ) {
					$skip = true;
					break;
				}
				$row[ $col ] = $map[ $parent ][ $ref ];
			}
			if ( $skip ) {
				continue;
			}
			// Keep only what this site's table has; anything else from a
			// newer or older CheckMate is left out.
			$row = array_intersect_key( $row, array_flip( $columns ) );
			foreach ( $row as $col => $value ) {
				if ( is_array( $value ) || is_object( $value ) ) {
					unset( $row[ $col ] );
				}
			}

			switch ( $name ) {
				case 'organizations':
					if ( $old_id === $default_old ) {
						$main = chkm_default_organization_id();
						unset( $row['created_at'] );
						$row['updated_at'] = $now;
						$wpdb->update( chkm_table( $name ), $row, array( 'id' => $main ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- CheckMate's own table.
						$map[ $name ][ $old_id ] = $main;
						continue 2;
					}
					break;
				case 'workspaces':
					$row['secret_key'] = chkm_generate_secret_key();
					break;
				case 'events':
					$row['secret_key'] = chkm_generate_secret_key();
					if ( in_array( 'registration_key', $columns, true ) ) {
						$row['registration_key'] = chkm_generate_secret_key();
					}
					break;
				case 'workspace_people':
					if ( empty( $row['user_id'] ) ) {
						continue 2;
					}
					if ( isset( $row['room_ids'] ) ) {
						$row['room_ids'] = chkm_transfer_map_id_list( $row['room_ids'], $map['rooms'] );
					}
					break;
				case 'organization_people':
					if ( empty( $row['user_id'] ) ) {
						continue 2;
					}
					break;
				case 'households':
					$row['household_code'] = chkm_generate_household_code();
					if ( in_array( 'code_changed_at', $columns, true ) ) {
						$row['code_changed_at'] = $now;
					}
					break;
				case 'members':
				case 'authorized_adults':
					$photo        = (string) ( $row['photo'] ?? '' );
					$row['photo'] = '' !== $photo && isset( $photos[ $photo ] ) ? chkm_transfer_import_photo( $photos[ $photo ] ) : '';
					break;
			}

			$ok = $wpdb->insert( chkm_table( $name ), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- CheckMate's own table.
			if ( ! $ok && 'households' === $name ) {
				// A family code taken by chance: try once more.
				$row['household_code'] = chkm_generate_household_code();
				$ok                    = $wpdb->insert( chkm_table( $name ), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- CheckMate's own table.
			}
			if ( $ok ) {
				$map[ $name ][ $old_id ] = (int) $wpdb->insert_id;
				if ( 'households' === $name ) {
					$households[] = (int) $wpdb->insert_id;
				}
			}
		}
	}

	chkm_transfer_import_options( $data, $map );
	update_option( 'chkm_setup', array_merge( (array) get_option( 'chkm_setup', array() ), array( 'completed' => true ) ), false );
	update_option( 'chkm_flush_rewrites', 1 );
	if ( $households ) {
		chkm_queue_code_emails( $households, 'import' );
	}
	$counts = array_map( 'count', $map );
	chkm_log(
		'site_imported',
		null,
		'site',
		0,
		array(
			'from'       => esc_url_raw( (string) ( $data['from_site'] ?? '' ) ),
			'workspaces' => $counts['workspaces'],
			'events'     => $counts['events'],
			'households' => $counts['households'],
		)
	);
	return array(
		'counts'     => $counts,
		'people'     => count( array_filter( $users ) ),
		'households' => $households,
		'events'     => array_values( $map['events'] ),
	);
}

/**
 * Imported settings with each value given the type of its default; keys
 * this site's CheckMate doesn't know are left out.
 *
 * @param array $value    Imported settings.
 * @param array $defaults This site's settings.
 * @return array
 */
function chkm_transfer_typed_settings( array $value, array $defaults ) {
	$out = $defaults;
	foreach ( $defaults as $key => $default ) {
		if ( ! array_key_exists( $key, $value ) || is_array( $value[ $key ] ) || is_object( $value[ $key ] ) ) {
			continue;
		}
		if ( is_bool( $default ) ) {
			$out[ $key ] = (bool) $value[ $key ];
		} elseif ( is_int( $default ) ) {
			$out[ $key ] = (int) $value[ $key ];
		} else {
			$out[ $key ] = sanitize_textarea_field( (string) $value[ $key ] );
		}
	}
	if ( isset( $out['code_refresh'] ) && ! isset( chkm_code_refresh_modes()[ $out['code_refresh'] ] ) ) {
		$out['code_refresh'] = 'never';
	}
	return $out;
}

/**
 * Bring the file's settings over, with ids turned into this site's.
 *
 * @param array $data File.
 * @param array $map  Table => old id => new id.
 */
function chkm_transfer_import_options( array $data, array $map ) {
	$options = (array) ( $data['options'] ?? array() );
	$logos   = (array) ( $data['logos'] ?? array() );
	foreach ( chkm_transfer_option_rules() as $name => $drop ) {
		if ( ! isset( $options[ $name ] ) || ! is_array( $options[ $name ] ) ) {
			continue;
		}
		$value = chkm_transfer_clean_option( $options[ $name ], $drop );
		switch ( $name ) {
			case 'chkm_settings':
				$value = chkm_transfer_typed_settings( $value, chkm_get_settings() );
				break;
			case 'chkm_signin':
				// This site's own Google credentials stay.
				$saved = chkm_get_signin_settings();
				$value = chkm_clean_signin_settings( array_merge( $saved, $value, array( 'google_client_secret' => '' ) ), $saved );
				break;
			case 'chkm_access':
				$saved = chkm_get_access_settings();
				$value = array_merge( $saved, array( 'qr_only' => ! empty( $value['qr_only'] ) ) );
				break;
			case 'chkm_branding':
				$value['logo_id'] = isset( $logos['site'] ) ? chkm_transfer_import_logo( $logos['site'] ) : 0;
				$value            = chkm_clean_branding( $value );
				break;
			case 'chkm_workspace_templates':
				$clean = array();
				foreach ( $value as $id => $template ) {
					$template = chkm_sanitize_template( $template );
					if ( $template ) {
						$clean[ sanitize_key( (string) $id ) ] = $template;
					}
				}
				$value = $clean;
				break;
		}
		// Saved as cleaned here: the settings screen's sanitizers expect a
		// form (and one of them reassigns workspaces when Organizations is
		// turned on), so they are not run on imported values.
		remove_all_filters( 'sanitize_option_' . $name );
		update_option( $name, $value, false );
	}
	if ( isset( $options[ CHKM_ORG_BRANDING_OPTION ] ) && is_array( $options[ CHKM_ORG_BRANDING_OPTION ] ) ) {
		$out = array();
		foreach ( $options[ CHKM_ORG_BRANDING_OPTION ] as $old => $brand ) {
			$new = $map['organizations'][ absint( $old ) ] ?? 0;
			if ( $new && is_array( $brand ) ) {
				$key              = 'org' . absint( $old );
				$brand['logo_id'] = isset( $logos[ $key ] ) ? chkm_transfer_import_logo( $logos[ $key ] ) : 0;
				$out[ $new ]      = chkm_clean_branding( $brand, true );
			}
		}
		update_option( CHKM_ORG_BRANDING_OPTION, $out, false );
	}
	if ( isset( $options[ CHKM_POSTER_OPTION ] ) && is_array( $options[ CHKM_POSTER_OPTION ] ) ) {
		$out = array();
		foreach ( $options[ CHKM_POSTER_OPTION ] as $old => $theme ) {
			$new = $map['events'][ absint( $old ) ] ?? 0;
			if ( $new && is_string( $theme ) ) {
				$out[ $new ] = sanitize_key( $theme );
			}
		}
		update_option( CHKM_POSTER_OPTION, $out, false );
	}
}
