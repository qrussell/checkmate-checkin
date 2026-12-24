<?php
/**
 * The People directory: households, their members and authorized adults.
 * Administrators and CheckMate Managers (chkm_manage_people) manage it under
 * CheckMate → People, but each of them sees only the households of the
 * workspaces they belong to (chkm_household_scope_sql()), and the ones they
 * added themselves. Nobody browses every family on the site.
 *
 * Also the CSV helpers used by its export.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * One CSV cell. Text that a spreadsheet would run as a formula gets a leading
 * apostrophe, so an exported file can't run anything someone typed into a form.
 *
 * @param mixed $value Cell value.
 * @return string
 */
function chkm_csv_cell( $value ) {
	$value = (string) $value;
	if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
		$value = "'" . $value;
	}
	if ( strpbrk( $value, "\",\r\n" ) !== false ) {
		$value = '"' . str_replace( '"', '""', $value ) . '"';
	}
	return $value;
}

/**
 * One CSV line, ending in CRLF.
 *
 * @param array $cells Cell values.
 * @return string
 */
function chkm_csv_line( array $cells ) {
	return implode( ',', array_map( 'chkm_csv_cell', $cells ) ) . "\r\n";
}

/**
 * Households for the People screen, with member counts.
 *
 * @param string $query  Search: household name, code, email, phone or a member's name.
 * @param int    $limit  Most rows.
 * @param int    $offset Rows to skip.
 * @return array{rows: object[], total: int}
 */
function chkm_search_households( $query, $limit = 50, $offset = 0, $user_id = null ) {
	global $wpdb;
	$homes   = chkm_table( 'households' );
	$members = chkm_table( 'members' );
	$where   = null === $user_id ? 'h.practice_ws = 0' : chkm_household_scope_sql( chkm_household_workspace_ids( (int) $user_id ), (int) $user_id, $wpdb->prefix . 'chkm_' );
	$args    = array();
	$query   = trim( (string) $query );
	if ( '' !== $query ) {
		$like   = '%' . $wpdb->esc_like( $query ) . '%';
		$where .= " AND (h.household_name LIKE %s OR h.household_code LIKE %s OR h.email LIKE %s OR h.phone LIKE %s OR h.id IN (SELECT household_id FROM {$members} WHERE active = 1 AND CONCAT(first_name, ' ', last_name) LIKE %s))";
		$args   = array( $like, $like, $like, $like, $like );
	}
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table names from chkm_table(); placeholders match $args.
	$count = "SELECT COUNT(*) FROM {$homes} h WHERE {$where}";
	$list  = "SELECT h.*, (SELECT COUNT(*) FROM {$members} m WHERE m.household_id = h.id AND m.active = 1) AS member_count FROM {$homes} h WHERE {$where} ORDER BY h.household_name ASC, h.id ASC LIMIT %d OFFSET %d";
	$total = (int) $wpdb->get_var( $args ? $wpdb->prepare( $count, ...$args ) : $count );
	$rows  = (array) $wpdb->get_results( $wpdb->prepare( $list, ...array_merge( $args, array( max( 1, absint( $limit ) ), absint( $offset ) ) ) ) );
	// phpcs:enable
	return array(
		'rows'  => $rows,
		'total' => $total,
	);
}

/**
 * The workspaces whose households a user sees in the People directory: the
 * ones they belong to (with any role, or open emergency access).
 *
 * @param int $user_id User id.
 * @return int[]
 */
function chkm_household_workspace_ids( $user_id ) {
	$ids = array_map( 'intval', array_keys( chkm_user_workspace_permissions( $user_id ) ) );
	// Emergency access opens a workspace's own screens, not the People directory.
	return array_values( array_diff( $ids, $GLOBALS['chkm_grant_only'][ (int) $user_id ] ?? array() ) );
}

/**
 * SQL condition (on households aliased h) for the households a user may see:
 * ones they added, and ones tied to their workspaces because the household's
 * owner, a co-parent or one of its people holds a role there, the workspace
 * imported it, or it registered or checked in to one of its activities.
 *
 * @param int[]  $workspace_ids Workspaces the user belongs to.
 * @param int    $user_id       User id.
 * @param string $prefix        Table prefix including "chkm_".
 * @return string Safe SQL (integers only).
 */
function chkm_household_scope_sql( array $workspace_ids, $user_id, $prefix ) {
	$uid = absint( $user_id );
	// Practice sample families never show in the directory (see includes/practice.php).
	return "h.practice_ws = 0 AND (h.created_by = {$uid} OR " . chkm_household_ties_sql( $workspace_ids, $prefix ) . ')';
}

/**
 * SQL condition (on households aliased h) for households tied to any of these
 * workspaces: the household's owner, a co-parent or one of its people holds a
 * role there, the workspace imported it, or it registered or checked in to
 * one of its activities.
 *
 * @param int[]  $workspace_ids Workspace ids.
 * @param string $prefix        Table prefix including "chkm_".
 * @return string Safe SQL (integers only), in parentheses.
 */
function chkm_household_ties_sql( array $workspace_ids, $prefix ) {
	$ids = array_filter( array_map( 'absint', $workspace_ids ) );
	$in  = $ids ? implode( ',', $ids ) : '0';
	$p   = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $prefix );
	return "(h.owner_user_id IN (SELECT user_id FROM {$p}workspace_people WHERE workspace_id IN ({$in}))"
		. " OR h.id IN (SELECT household_id FROM {$p}authorized_adults WHERE co_parent = 1 AND user_id IN (SELECT user_id FROM {$p}workspace_people WHERE workspace_id IN ({$in})))"
		. " OR h.id IN (SELECT household_id FROM {$p}members WHERE user_id IN (SELECT user_id FROM {$p}workspace_people WHERE workspace_id IN ({$in})))"
		. " OR h.id IN (SELECT household_id FROM {$p}household_workspaces WHERE workspace_id IN ({$in}))"
		. " OR h.id IN (SELECT household_id FROM {$p}registrations WHERE household_id IS NOT NULL AND workspace_id IN ({$in}))"
		. " OR h.id IN (SELECT household_id FROM {$p}attendance WHERE household_id IS NOT NULL AND workspace_id IN ({$in})))";
}

/**
 * Whether a household is one of a workspace's families (its Families tab).
 *
 * @param int $household_id Household id.
 * @param int $workspace_id Workspace id.
 * @return bool
 */
function chkm_household_in_workspace( $household_id, $workspace_id ) {
	global $wpdb;
	$homes = chkm_table( 'households' );
	$ties  = chkm_household_ties_sql( array( absint( $workspace_id ) ), $wpdb->prefix . 'chkm_' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table(); ids are integers.
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT h.id FROM {$homes} h WHERE h.id = %d AND {$ties}", absint( $household_id ) ) );
}

/**
 * The households of one workspace, for its Families tab: every household tied
 * to it (chkm_household_ties_sql()), with member counts and when someone from
 * it last checked in there. Practice sample families are left out.
 *
 * @param int    $workspace_id Workspace id.
 * @param string $query        Search: household name, code, email, phone or a member's name.
 * @param int    $limit        Most rows.
 * @param int    $offset       Rows to skip.
 * @return array{rows: object[], total: int}
 */
function chkm_workspace_households( $workspace_id, $query = '', $limit = 50, $offset = 0 ) {
	global $wpdb;
	$ws_id   = absint( $workspace_id );
	$homes   = chkm_table( 'households' );
	$members = chkm_table( 'members' );
	$att     = chkm_table( 'attendance' );
	$where   = 'h.practice_ws = 0 AND ' . chkm_household_ties_sql( array( $ws_id ), $wpdb->prefix . 'chkm_' );
	$args    = array();
	$query   = trim( (string) $query );
	if ( '' !== $query ) {
		$like   = '%' . $wpdb->esc_like( $query ) . '%';
		$where .= " AND (h.household_name LIKE %s OR h.household_code LIKE %s OR h.email LIKE %s OR h.phone LIKE %s OR h.id IN (SELECT household_id FROM {$members} WHERE active = 1 AND CONCAT(first_name, ' ', last_name) LIKE %s))";
		$args   = array( $like, $like, $like, $like, $like );
	}
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table names from chkm_table(); ids are integers; placeholders match $args.
	$count = "SELECT COUNT(*) FROM {$homes} h WHERE {$where}";
	$list  = "SELECT h.*, (SELECT COUNT(*) FROM {$members} m WHERE m.household_id = h.id AND m.active = 1) AS member_count,"
		. " (SELECT MAX(a.created_at) FROM {$att} a WHERE a.household_id = h.id AND a.workspace_id = {$ws_id} AND a.action = 'check_in') AS last_checkin"
		. " FROM {$homes} h WHERE {$where} ORDER BY h.household_name ASC, h.id ASC LIMIT %d OFFSET %d";
	$total = (int) $wpdb->get_var( $args ? $wpdb->prepare( $count, ...$args ) : $count );
	$rows  = (array) $wpdb->get_results( $wpdb->prepare( $list, ...array_merge( $args, array( max( 1, absint( $limit ) ), absint( $offset ) ) ) ) );
	// phpcs:enable
	return array(
		'rows'  => $rows,
		'total' => $total,
	);
}

/**
 * Whether a user may open a household in the People directory.
 *
 * @param int $household_id Household id.
 * @param int $user_id      User id; 0 for the current user.
 * @return bool
 */
function chkm_user_can_see_household( $household_id, $user_id = 0 ) {
	global $wpdb;
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	$homes   = chkm_table( 'households' );
	$scope   = chkm_household_scope_sql( chkm_household_workspace_ids( $user_id ), $user_id, $wpdb->prefix . 'chkm_' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $scope holds integers only.
	return $user_id && (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$homes} h WHERE h.id = %d AND {$scope}", absint( $household_id ) ) );
}

/**
 * Set or clear a household's owner (the member account that keeps it).
 *
 * @param int      $household_id Household id.
 * @param int|null $user_id      User id, or null for none.
 * @return bool
 */
function chkm_set_household_owner( $household_id, $user_id ) {
	global $wpdb;
	return false !== $wpdb->update(
		chkm_table( 'households' ),
		array(
			'owner_user_id' => $user_id ? absint( $user_id ) : null,
			'updated_at'    => current_time( 'mysql', true ),
		),
		array( 'id' => absint( $household_id ) )
	);
}
