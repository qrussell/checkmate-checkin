<?php
/**
 * Managing CheckMate accounts: the rules and actions behind the app's Users
 * screen (public/app-users.php).
 *
 * Administrators and CheckMate Managers (chkm_manage_people) can list every
 * account, see which workspaces each person belongs to and with what role
 * (never what is inside a workspace), approve or decline new accounts, send
 * the email confirmation again, send a password reset, and lock an account so
 * it cannot sign in. Only Administrators set CheckMate access (Manager,
 * Member, none), and that never changes a WordPress role: see
 * chkm_roles_with_access(). Nobody acts on their own account or on a
 * WordPress Administrator here, and a Manager acts only on accounts that hold
 * nothing but CheckMate access, so a Manager can never lock out or reset the
 * password of someone with WordPress rights. Every action is logged.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Accounts per page on the Users screen. */
const CHKM_USERS_PER_PAGE = 25;

/**
 * The Users screen's filters, by key.
 *
 * @return array<string, string>
 */
function chkm_user_filters() {
	return array(
		'all'        => __( 'Everyone', 'checkmate-checkin' ),
		'pending'    => __( 'Waiting for approval', 'checkmate-checkin' ),
		'unverified' => __( 'Email not confirmed', 'checkmate-checkin' ),
		'locked'     => __( 'Locked', 'checkmate-checkin' ),
		'managers'   => __( 'Managers and admins', 'checkmate-checkin' ),
		'members'    => __( 'Members', 'checkmate-checkin' ),
	);
}

/**
 * Labels for a person's CheckMate access.
 *
 * @return array<string, string>
 */
function chkm_access_labels() {
	return array(
		'admin'   => __( 'Administrator', 'checkmate-checkin' ),
		'manager' => __( 'CheckMate Manager', 'checkmate-checkin' ),
		'member'  => __( 'Member', 'checkmate-checkin' ),
		'none'    => __( 'No CheckMate access', 'checkmate-checkin' ),
	);
}

/**
 * Whether the signed-in person may open the Users screen.
 *
 * @return bool
 */
function chkm_may_manage_users() {
	return is_user_logged_in() && current_user_can( CHKM_CAP_MANAGE_PEOPLE );
}

/**
 * Whether roles hold a WordPress role beyond CheckMate access and Subscriber,
 * such as Editor: such an account is the Administrators' to act on.
 *
 * @param string[] $roles Role slugs.
 * @return bool
 */
function chkm_has_wordpress_role( array $roles ) {
	return (bool) array_diff( $roles, array_merge( chkm_checkmate_roles(), array( 'subscriber' ) ) );
}

/**
 * What one person may do to one account on the Users screen. Pure, so the
 * rules are tested on their own; every handler asks it again.
 *
 * @param array $ctx {
 *     @type string $actor       admin (may change settings and promote) or manager.
 *     @type bool   $self        The account is the actor's own.
 *     @type string $level       The account's access: admin, manager, member or none.
 *     @type bool   $wp_role     The account holds a WordPress role (chkm_has_wordpress_role()).
 *     @type bool   $pending     It waits for approval.
 *     @type bool   $unverified  Its email is not confirmed.
 *     @type bool   $locked      It is locked.
 * }
 * @return string[] Any of approve, decline, resend, reset, lock, unlock, access.
 */
function chkm_user_admin_ops( array $ctx ) {
	$ctx = array_merge(
		array(
			'actor'      => 'manager',
			'self'       => false,
			'level'      => 'none',
			'wp_role'    => false,
			'pending'    => false,
			'unverified' => false,
			'locked'     => false,
		),
		$ctx
	);
	if ( $ctx['self'] || 'admin' === $ctx['level'] || ! in_array( $ctx['actor'], array( 'admin', 'manager' ), true ) ) {
		return array();
	}
	$admin   = 'admin' === $ctx['actor'];
	$plain   = in_array( $ctx['level'], array( 'member', 'none' ), true ) && ! $ctx['wp_role'];
	$may_act = $admin || $plain;
	$ops     = array();
	if ( $ctx['pending'] ) {
		$ops[] = 'approve';
		if ( $plain ) {
			$ops[] = 'decline';
		}
	}
	if ( $ctx['unverified'] && ! $ctx['locked'] ) {
		$ops[] = 'resend';
	}
	if ( $may_act && ! $ctx['locked'] && ! $ctx['pending'] && ! $ctx['unverified'] ) {
		$ops[] = 'reset';
	}
	if ( $may_act ) {
		$ops[] = $ctx['locked'] ? 'unlock' : 'lock';
	}
	if ( $admin ) {
		$ops[] = 'access';
	}
	return $ops;
}

/**
 * What the signed-in person may do to an account.
 *
 * @param WP_User $user The account.
 * @return string[] See chkm_user_admin_ops().
 */
function chkm_user_ops_for( $user ) {
	if ( ! chkm_may_manage_users() || ! $user || ! $user->exists() ) {
		return array();
	}
	$roles = (array) $user->roles;
	return chkm_user_admin_ops(
		array(
			'actor'      => chkm_can_set_access( $user->ID ) ? 'admin' : 'manager',
			'self'       => get_current_user_id() === (int) $user->ID,
			'level'      => chkm_access_level( $roles ),
			'wp_role'    => chkm_has_wordpress_role( $roles ),
			'pending'    => (bool) get_user_meta( $user->ID, 'chkm_pending', true ),
			'unverified' => (bool) get_user_meta( $user->ID, 'chkm_unverified', true ),
			'locked'     => chkm_account_locked( $user->ID ),
		)
	);
}

/**
 * Whether an account is locked.
 *
 * @param int $user_id User id.
 * @return bool
 */
function chkm_account_locked( $user_id ) {
	return (bool) get_user_meta( $user_id, 'chkm_locked', true );
}

/**
 * Lock an account: it cannot sign in any way (password, Google, email links)
 * and is signed out on every device. Its household and history stay.
 *
 * @param int    $user_id User id.
 * @param string $reason  Why, kept in the log.
 * @return bool
 */
function chkm_lock_account( $user_id, $reason = '' ) {
	$user = get_userdata( $user_id );
	if ( ! $user || chkm_account_locked( $user_id ) ) {
		return false;
	}
	$reason = mb_substr( sanitize_text_field( (string) $reason ), 0, 200 );
	update_user_meta( $user_id, 'chkm_locked', time() );
	update_user_meta( $user_id, 'chkm_locked_reason', $reason );
	WP_Session_Tokens::get_instance( $user_id )->destroy_all();
	chkm_log( 'account_locked', null, 'user', $user_id, '' !== $reason ? array( 'reason' => $reason ) : array() );
	return true;
}

/**
 * Unlock an account.
 *
 * @param int $user_id User id.
 * @return bool
 */
function chkm_unlock_account( $user_id ) {
	if ( ! chkm_account_locked( $user_id ) ) {
		return false;
	}
	delete_user_meta( $user_id, 'chkm_locked' );
	delete_user_meta( $user_id, 'chkm_locked_reason' );
	chkm_log( 'account_unlocked', null, 'user', $user_id );
	return true;
}

/**
 * Set someone's CheckMate access, keeping their WordPress role. Never for a
 * WordPress Administrator.
 *
 * @param int    $user_id User id.
 * @param string $access  manager, member or none.
 * @return bool Whether it changed.
 */
function chkm_set_checkmate_access( $user_id, $access ) {
	if ( ! isset( chkm_access_choices()[ $access ] ) ) {
		return false;
	}
	$user = new WP_User( $user_id );
	$from = chkm_access_level( (array) $user->roles );
	if ( ! $user->exists() || 'admin' === $from || $from === $access ) {
		return false;
	}
	$want = chkm_roles_with_access( (array) $user->roles, $access );
	foreach ( array_diff( (array) $user->roles, $want ) as $role ) {
		$user->remove_role( $role );
	}
	foreach ( array_diff( $want, (array) $user->roles ) as $role ) {
		$user->add_role( $role );
	}
	chkm_reset_permission_cache();
	chkm_log(
		'access_changed',
		null,
		'user',
		$user_id,
		array(
			'from' => $from,
			'to'   => $access,
		)
	);
	return true;
}

/**
 * Decline an account that waits for approval: delete it. Only an account
 * that is nothing but CheckMate access waiting for approval.
 *
 * @param int $user_id User id.
 * @return bool
 */
function chkm_decline_account( $user_id ) {
	$user = get_userdata( $user_id );
	if ( ! $user || ! get_user_meta( $user_id, 'chkm_pending', true ) || chkm_has_wordpress_role( (array) $user->roles ) || 'manager' === chkm_access_level( (array) $user->roles ) ) {
		return false;
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	chkm_log( 'account_declined', null, 'user', $user_id, array( 'email' => $user->user_email ) );
	return (bool) wp_delete_user( $user_id );
}

/**
 * Find accounts for the Users screen.
 *
 * @param array $args search, filter (key of chkm_user_filters()), page.
 * @return array{users: WP_User[], total: int, pages: int}
 */
function chkm_find_users( array $args ) {
	$query  = array(
		'number'      => CHKM_USERS_PER_PAGE,
		'paged'       => max( 1, (int) ( $args['page'] ?? 1 ) ),
		'orderby'     => 'display_name',
		'order'       => 'ASC',
		'count_total' => true,
	);
	$search = trim( (string) ( $args['search'] ?? '' ) );
	if ( '' !== $search ) {
		$query['search']         = '*' . $search . '*';
		$query['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
	}
	// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a few flagged accounts.
	switch ( $args['filter'] ?? 'all' ) {
		case 'pending':
			$query['meta_key'] = 'chkm_pending';
			$query['orderby']  = 'registered';
			break;
		case 'unverified':
			$query['meta_key'] = 'chkm_unverified';
			$query['orderby']  = 'registered';
			break;
		case 'locked':
			$query['meta_key'] = 'chkm_locked';
			break;
		case 'managers':
			$query['role__in'] = array( 'administrator', 'chkm_manager' );
			break;
		case 'members':
			$query['role'] = 'chkm_member';
			break;
	}
	// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	$found = new WP_User_Query( $query );
	$total = (int) $found->get_total();
	return array(
		'users' => (array) $found->get_results(),
		'total' => $total,
		'pages' => (int) max( 1, ceil( $total / CHKM_USERS_PER_PAGE ) ),
	);
}

/**
 * How many workspaces each of some users belongs to.
 *
 * @param int[] $user_ids User ids.
 * @return array<int, int>
 */
function chkm_workspace_counts( array $user_ids ) {
	global $wpdb;
	$ids = array_filter( array_map( 'absint', $user_ids ) );
	if ( ! $ids ) {
		return array();
	}
	$table = chkm_table( 'workspace_people' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- table name from chkm_table().
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT user_id, COUNT(*) AS n FROM {$table} WHERE user_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') GROUP BY user_id', $ids ) );
	$out  = array();
	foreach ( $rows as $row ) {
		$out[ (int) $row->user_id ] = (int) $row->n;
	}
	return $out;
}

/**
 * The workspaces a user belongs to, with their role's name: what the Users
 * screen shows about workspaces (never what is inside them).
 *
 * @param int $user_id User id.
 * @return array<int, array{name: string, role: string, status: string, color: string, owner: bool}>
 */
function chkm_user_workspace_list( $user_id ) {
	global $wpdb;
	$people = chkm_table( 'workspace_people' );
	$spaces = chkm_table( 'workspaces' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
	$sql  = $wpdb->prepare( "SELECT w.id, w.name, w.status, w.color, w.owner_id, p.role_key FROM {$people} p JOIN {$spaces} w ON w.id = p.workspace_id WHERE p.user_id = %d ORDER BY w.name ASC", absint( $user_id ) );
	$rows = (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- prepared above.
	$out  = array();
	foreach ( $rows as $row ) {
		$roles                 = chkm_get_workspace_roles( (int) $row->id );
		$out[ (int) $row->id ] = array(
			'name'   => (string) $row->name,
			'role'   => isset( $roles[ $row->role_key ] ) ? (string) $roles[ $row->role_key ]->label : (string) $row->role_key,
			'status' => (string) $row->status,
			'color'  => (string) $row->color,
			'owner'  => (int) $row->owner_id === (int) $user_id,
		);
	}
	return $out;
}

/**
 * Site-wide log entries about an account (not what happened inside a
 * workspace), newest first.
 *
 * @param int $user_id User id.
 * @param int $limit   Most rows.
 * @return object[] Rows with the acting user's display_name.
 */
function chkm_user_history( $user_id, $limit = 20 ) {
	global $wpdb;
	$table = chkm_table( 'audit_log' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table() and $wpdb.
	$sql = $wpdb->prepare( "SELECT l.*, u.display_name FROM {$table} l LEFT JOIN {$wpdb->users} u ON u.ID = l.user_id WHERE l.object_type = 'user' AND l.object_id = %d AND l.workspace_id IS NULL ORDER BY l.id DESC LIMIT %d", absint( $user_id ), max( 1, min( 100, absint( $limit ) ) ) );
	return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- prepared above.
}

/**
 * One line of an account's history, in words.
 *
 * @param string $action  Log action.
 * @param array  $details Log details.
 * @return string
 */
function chkm_describe_user_log( $action, array $details ) {
	$levels = chkm_access_labels();
	switch ( $action ) {
		case 'account_created':
			return 'google' === ( $details['by'] ?? '' ) ? __( 'Account created with Google.', 'checkmate-checkin' ) : __( 'Account created.', 'checkmate-checkin' );
		case 'email_verified':
			return __( 'Email confirmed.', 'checkmate-checkin' );
		case 'account_approved':
			return __( 'Account approved.', 'checkmate-checkin' );
		case 'account_locked':
			/* translators: %s: reason */
			return '' !== (string) ( $details['reason'] ?? '' ) ? sprintf( __( 'Account locked. Reason: %s', 'checkmate-checkin' ), $details['reason'] ) : __( 'Account locked.', 'checkmate-checkin' );
		case 'account_unlocked':
			return __( 'Account unlocked.', 'checkmate-checkin' );
		case 'access_changed':
			/* translators: 1: old access, 2: new access */
			return sprintf( __( 'CheckMate access changed from %1$s to %2$s.', 'checkmate-checkin' ), $levels[ $details['from'] ?? '' ] ?? '?', $levels[ $details['to'] ?? '' ] ?? '?' );
		case 'verification_resent':
			return __( 'Email confirmation sent again.', 'checkmate-checkin' );
		case 'password_reset_sent':
			return __( 'Password reset email sent.', 'checkmate-checkin' );
		case 'password_set':
			return __( 'Password set.', 'checkmate-checkin' );
		case 'login_linked':
			return __( 'Google sign-in linked.', 'checkmate-checkin' );
		case 'login_unlinked':
			return __( 'Google sign-in unlinked.', 'checkmate-checkin' );
		case 'two_step_on':
			return __( 'Two-step sign-in turned on.', 'checkmate-checkin' );
		case 'two_step_off':
			return 'admin' === ( $details['by'] ?? '' ) ? __( 'Two-step sign-in turned off by a site admin.', 'checkmate-checkin' ) : __( 'Two-step sign-in turned off.', 'checkmate-checkin' );
		case 'two_step_codes':
			return __( 'New backup codes made.', 'checkmate-checkin' );
		case 'two_step_backup_used':
			/* translators: %d: backup codes left */
			return sprintf( __( 'Signed in with a backup code (%d left).', 'checkmate-checkin' ), (int) ( $details['left'] ?? 0 ) );
		case 'two_step_failed':
			return __( 'Too many wrong two-step codes at sign-in.', 'checkmate-checkin' );
		case 'google_refused_two_step':
			return __( 'Google sign-in refused: this account signs in with its password and the site\'s two-step plugin.', 'checkmate-checkin' );
		case 'pickups_linked':
			return __( 'Linked to households that listed this email for pickup.', 'checkmate-checkin' );
		case 'org_admin_added':
			return __( 'Made an organization admin.', 'checkmate-checkin' );
		case 'org_admin_removed':
			return __( 'No longer an organization admin.', 'checkmate-checkin' );
	}
	return (string) $action;
}
