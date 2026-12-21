<?php
/**
 * Pick an account that already exists on the site, instead of remembering
 * its username or email.
 *
 * The box still takes a typed username or email (and works without
 * JavaScript). With the script it suggests matching accounts as you type:
 * at least two letters, at most CHKM_USER_PICKER_LIMIT accounts, and only to
 * someone who may add people in that place. Nobody gets a list of every
 * account. Emails show in full only to people who can already see every
 * account (site Administrators and CheckMate Managers); everyone else sees
 * them partly hidden (chkm_mask_email()), enough to tell two people with the same name apart.
 *
 * @package CheckMate
 */

defined( 'ABSPATH' ) || exit;

/** Most accounts one search suggests. */
const CHKM_USER_PICKER_LIMIT = 8;

/** Fewest letters before a search runs. */
const CHKM_USER_PICKER_MIN = 2;

add_action( 'wp_ajax_chkm_user_search', 'chkm_handle_user_search_ajax' );

/**
 * Whether the signed-in person may search accounts for this box.
 *
 * @param string $scope        people (add to a workspace), transfer (new owner of a workspace),
 *                             owner (owner of a new workspace) or org_admin.
 * @param int    $workspace_id The workspace, for people and transfer.
 * @return bool
 */
function chkm_may_search_users( $scope, $workspace_id = 0 ) {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	switch ( $scope ) {
		case 'people':
			return $workspace_id > 0 && chkm_can( 'assign_roles', $workspace_id );
		case 'transfer':
			$ws = $workspace_id > 0 ? chkm_get_workspace( $workspace_id ) : null;
			return $ws && chkm_oversees_workspace( $ws );
		case 'owner':
			return chkm_oversees_all_workspaces() || (bool) chkm_overseen_org_ids();
		case 'org_admin':
			return chkm_oversees_all_workspaces();
	}
	return false;
}

/**
 * Whether the signed-in person sees full emails in the suggestions.
 *
 * @return bool
 */
function chkm_user_picker_shows_email() {
	return current_user_can( 'list_users' ) || chkm_oversees_all_workspaces();
}

/**
 * Accounts that match what was typed, for the suggestions.
 *
 * @param string $typed        Part of a name, username or email.
 * @param string $scope        See chkm_may_search_users().
 * @param int    $workspace_id The workspace, for people and transfer.
 * @return array[] Rows with id, name, detail, full (detail is the whole email) and note.
 */
function chkm_search_users_for_picker( $typed, $scope, $workspace_id = 0 ) {
	$typed = trim( (string) $typed );
	if ( mb_strlen( $typed ) < CHKM_USER_PICKER_MIN ) {
		return array();
	}
	$found = new WP_User_Query(
		array(
			'search'         => '*' . $typed . '*',
			'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
			'number'         => CHKM_USER_PICKER_LIMIT,
			'orderby'        => 'display_name',
			'order'          => 'ASC',
			'count_total'    => false,
			'fields'         => array( 'ID', 'display_name', 'user_email', 'user_login' ),
		)
	);
	$held  = array();
	if ( 'people' === $scope || 'transfer' === $scope ) {
		$roles = chkm_get_workspace_roles( $workspace_id );
		foreach ( chkm_get_workspace_people( $workspace_id ) as $person ) {
			$held[ (int) $person->user_id ] = isset( $roles[ $person->role_key ] ) ? $roles[ $person->role_key ]->label : $person->role_key;
		}
	}
	$full = chkm_user_picker_shows_email();
	$me   = get_current_user_id();
	$rows = array();
	foreach ( (array) $found->get_results() as $user ) {
		$id = (int) $user->ID;
		if ( 'people' === $scope && $id === $me ) {
			continue;
		}
		$note = '';
		if ( isset( $held[ $id ] ) ) {
			/* translators: %s: role name, such as Staff. */
			$note = sprintf( __( 'Already here: %s', 'checkmate-checkin' ), $held[ $id ] );
		}
		$name   = '' !== trim( (string) $user->display_name ) ? (string) $user->display_name : (string) $user->user_login;
		$rows[] = array(
			'id'     => $id,
			'name'   => $name,
			'detail' => $full ? (string) $user->user_email : chkm_mask_email( $user->user_email ),
			'full'   => $full,
			'note'   => $note,
		);
	}
	return $rows;
}

/** The suggestions, as JSON, for assets/user-picker.js. */
function chkm_handle_user_search_ajax() {
	check_ajax_referer( 'chkm_user_search', 'nonce' );
	$scope        = sanitize_key( wp_unslash( $_GET['scope'] ?? '' ) );
	$workspace_id = absint( $_GET['ws'] ?? 0 );
	if ( ! chkm_may_search_users( $scope, $workspace_id ) ) {
		wp_send_json_error( null, 403 );
	}
	$typed = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) );
	wp_send_json_success( chkm_search_users_for_picker( $typed, $scope, $workspace_id ) );
}

/**
 * The account a picker box names: the one picked from the suggestions, or
 * else the username or email typed.
 *
 * @param array  $post  Posted fields (unslashed).
 * @param string $field The box's name, such as user or owner.
 * @return WP_User|null
 */
function chkm_picked_user( array $post, $field ) {
	$picked = absint( $post[ $field . '_pick' ] ?? 0 );
	if ( $picked ) {
		$user = get_user_by( 'id', $picked );
		if ( $user ) {
			return $user;
		}
	}
	return chkm_find_user( (string) ( $post[ $field ] ?? '' ) );
}

/**
 * Echo a box that suggests existing accounts as you type.
 *
 * @param array $args id, name, scope, workspace, required, placeholder, class.
 */
function chkm_user_picker( array $args ) {
	$args = wp_parse_args(
		$args,
		array(
			'id'          => '',
			'name'        => 'user',
			'scope'       => 'people',
			'workspace'   => 0,
			'required'    => true,
			'placeholder' => __( 'Start typing a name or email', 'checkmate-checkin' ),
			'class'       => 'regular-text',
		)
	);
	$id   = '' !== $args['id'] ? $args['id'] : 'chkm-pick-' . $args['name'];
	$text = array(
		'none'   => __( 'No account matches. Check the spelling, or invite them by email.', 'checkmate-checkin' ),
		/* translators: %d: number of accounts. */
		'count'  => __( '%d accounts found. Use the up and down arrows to choose.', 'checkmate-checkin' ),
		'picked' => __( 'Chosen:', 'checkmate-checkin' ),
		'failed' => __( 'Could not search just now. You can still type a full username or email.', 'checkmate-checkin' ),
	);
	printf(
		'<span class="chkm-user-picker" data-chkm-user-picker data-url="%1$s" data-nonce="%2$s" data-scope="%3$s" data-ws="%4$d" data-min="%5$d" data-text="%6$s">',
		esc_url( admin_url( 'admin-ajax.php' ) ),
		esc_attr( wp_create_nonce( 'chkm_user_search' ) ),
		esc_attr( $args['scope'] ),
		absint( $args['workspace'] ),
		(int) CHKM_USER_PICKER_MIN,
		esc_attr( wp_json_encode( $text ) )
	);
	printf(
		'<input type="text" id="%1$s" name="%2$s" class="%3$s" autocomplete="off" spellcheck="false" placeholder="%4$s"%5$s role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="%1$s-list">',
		esc_attr( $id ),
		esc_attr( $args['name'] ),
		esc_attr( $args['class'] ),
		esc_attr( $args['placeholder'] ),
		$args['required'] ? ' required' : ''
	);
	printf( '<input type="hidden" name="%s" value="">', esc_attr( $args['name'] . '_pick' ) );
	printf( '<ul id="%s-list" class="chkm-user-picker-list" role="listbox" hidden></ul>', esc_attr( $id ) );
	echo '<span class="chkm-user-picker-status screen-reader-text" aria-live="polite"></span>';
	echo '</span>';
	chkm_user_picker_assets();
}

/** Print the picker's style and script once, where the box is. */
function chkm_user_picker_assets() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	chkm_page_style( chkm_app_file_url( 'user-picker.css' ) );
	chkm_page_script( chkm_app_file_url( 'user-picker.js' ), true );
}
