<?php
/**
 * The People directory: households, their members and authorized adults,
 * shared by every workspace. Administrators and CheckMate Managers
 * (chkm_manage_people) manage it under CheckMate → People.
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
function chkm_search_households( $query, $limit = 50, $offset = 0 ) {
	global $wpdb;
	$homes   = chkm_table( 'households' );
	$members = chkm_table( 'members' );
	$where   = '1=1';
	$args    = [];
	$query   = trim( (string) $query );
	if ( '' !== $query ) {
		$like  = '%' . $wpdb->esc_like( $query ) . '%';
		$where = "(h.household_name LIKE %s OR h.household_code LIKE %s OR h.email LIKE %s OR h.phone LIKE %s OR h.id IN (SELECT household_id FROM {$members} WHERE active = 1 AND CONCAT(first_name, ' ', last_name) LIKE %s))";
		$args  = [ $like, $like, $like, $like, $like ];
	}
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table names from chkm_table(); placeholders match $args.
	$count = "SELECT COUNT(*) FROM {$homes} h WHERE {$where}";
	$list  = "SELECT h.*, (SELECT COUNT(*) FROM {$members} m WHERE m.household_id = h.id AND m.active = 1) AS member_count FROM {$homes} h WHERE {$where} ORDER BY h.household_name ASC, h.id ASC LIMIT %d OFFSET %d";
	$total = (int) $wpdb->get_var( $args ? $wpdb->prepare( $count, ...$args ) : $count );
	$rows  = (array) $wpdb->get_results( $wpdb->prepare( $list, ...array_merge( $args, [ max( 1, absint( $limit ) ), absint( $offset ) ] ) ) );
	// phpcs:enable
	return [
		'rows'  => $rows,
		'total' => $total,
	];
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
		[
			'owner_user_id' => $user_id ? absint( $user_id ) : null,
			'updated_at'    => current_time( 'mysql', true ),
		],
		[ 'id' => absint( $household_id ) ]
	);
}
