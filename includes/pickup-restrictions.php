<?php
/**
 * "Not allowed to pick up" is owned by staff.
 *
 * A parent can ask for someone to be added (with a note, such as "court order
 * of 3 March, copy given to the office"), and the request works at once, so a
 * child is never handed over while it waits. Only a coordinator or workspace
 * admin (or a site admin in wp-admin) confirms it or takes it off. A parent
 * can withdraw only a request they made themselves that nobody confirmed yet;
 * a confirmed one stays until staff remove it. In a custody dispute the person
 * restricted may be the other parent, so every change is logged in each of the
 * family's workspaces, and the family's parents and those workspaces'
 * coordinators are told.
 *
 * Rows are authorized_adults with blocked = 1. block_state is '' (asked by
 * the family, not reviewed yet) or 'confirmed'.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether staff confirmed a restriction.
 *
 * @param object $adult authorized_adults row.
 * @return bool
 */
function chkm_restriction_confirmed( $adult ) {
	return ! empty( $adult->blocked ) && 'confirmed' === (string) ( $adult->block_state ?? '' );
}

/**
 * How staff see a restriction: name, relationship and why. Pure, for tests.
 *
 * @param object $adult authorized_adults row.
 * @return string Such as "Tom Brown (former partner): Court order of March 3".
 */
function chkm_restriction_label( $adult ) {
	$label = (string) $adult->name;
	if ( '' !== (string) ( $adult->relationship ?? '' ) ) {
		$label .= ' (' . $adult->relationship . ')';
	}
	if ( '' !== (string) ( $adult->block_note ?? '' ) ) {
		$label .= ': ' . $adult->block_note;
	}
	return $label;
}

/**
 * How staff see a household's restrictions.
 *
 * @param int $household_id Household id.
 * @return string[]
 */
function chkm_restriction_labels( $household_id ) {
	$out = array();
	foreach ( $household_id ? chkm_get_authorized_adults( (int) $household_id ) : array() as $row ) {
		if ( ! empty( $row->blocked ) ) {
			$out[] = chkm_restriction_label( $row );
		}
	}
	return $out;
}

/**
 * Whether a person may withdraw a restriction from their own household page:
 * only their own request, before staff confirmed it. Pure, for tests.
 *
 * @param object $adult   authorized_adults row.
 * @param int    $user_id Who asks.
 * @return bool
 */
function chkm_may_withdraw_restriction( $adult, $user_id ) {
	return ! empty( $adult->blocked ) && ! chkm_restriction_confirmed( $adult ) && (int) $user_id > 0 && (int) ( $adult->added_by ?? 0 ) === (int) $user_id;
}

/**
 * Whether the current user may confirm or remove restrictions for a workspace's families.
 *
 * @param int $workspace_id Workspace id.
 * @return bool
 */
function chkm_may_review_restrictions( $workspace_id ) {
	return function_exists( 'chkm_may_verify_pickup' ) && chkm_may_verify_pickup( $workspace_id );
}

/**
 * The workspaces a household belongs to (their Families tabs).
 *
 * @param int $household_id Household id.
 * @return int[]
 */
function chkm_household_workspace_list( $household_id ) {
	global $wpdb;
	$ws    = chkm_table( 'workspaces' );
	$ids   = array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$ws}" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
	$out   = array();
	foreach ( $ids as $id ) {
		if ( chkm_household_in_workspace( (int) $household_id, $id ) ) {
			$out[] = $id;
		}
	}
	return $out;
}

/**
 * Coordinators and workspace admins of some workspaces, as user ids.
 *
 * @param int[] $workspace_ids Workspace ids.
 * @return int[]
 */
function chkm_restriction_reviewers( array $workspace_ids ) {
	$out = array();
	foreach ( $workspace_ids as $ws_id ) {
		foreach ( chkm_get_workspace_people( (int) $ws_id ) as $person ) {
			if ( chkm_can( 'manage_activities', (int) $ws_id, (int) $person->user_id ) ) {
				$out[] = (int) $person->user_id;
			}
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * Log a change to a restriction and tell the family's parents and coordinators.
 *
 * @param string $action  restriction_requested, restriction_confirmed,
 *                        restriction_withdrawn or restriction_removed.
 * @param object $adult   authorized_adults row (as it was).
 * @param int    $skip_ws Workspace already logged by the caller (0 for none).
 */
function chkm_restriction_changed( $action, $adult, $skip_ws = 0 ) {
	$hid       = (int) $adult->household_id;
	$household = chkm_get_household( $hid );
	if ( ! $household ) {
		return;
	}
	$details = array(
		'name' => (string) $adult->name,
		'note' => (string) ( $adult->block_note ?? '' ),
	);
	$wss     = chkm_household_workspace_list( $hid );
	if ( ! $wss ) {
		chkm_log( $action, null, 'household', $hid, $details );
	}
	foreach ( $wss as $ws_id ) {
		chkm_log( $action, $ws_id, 'household', $hid, $details );
	}
	if ( ! empty( $household->practice_ws ) ) {
		return;
	}
	$me     = get_current_user_id();
	$by     = $me ? wp_get_current_user()->display_name : __( 'Someone', 'checkmate-checkin' );
	$family = '' !== (string) $household->household_name ? (string) $household->household_name : __( 'a family', 'checkmate-checkin' );
	switch ( $action ) {
		case 'restriction_requested':
			/* translators: 1: who, 2: restricted person, 3: family */
			$line = __( '%1$s asked that %2$s not pick up the children of %3$s. Staff will not hand the children to them, and a coordinator will review it.', 'checkmate-checkin' );
			break;
		case 'restriction_confirmed':
			/* translators: 1: who, 2: restricted person, 3: family */
			$line = __( '%1$s confirmed that %2$s may not pick up the children of %3$s.', 'checkmate-checkin' );
			break;
		case 'restriction_withdrawn':
			/* translators: 1: who, 2: restricted person, 3: family */
			$line = __( '%1$s withdrew the request that %2$s not pick up the children of %3$s.', 'checkmate-checkin' );
			break;
		default:
			/* translators: 1: who, 2: restricted person, 3: family */
			$line = __( '%1$s took %2$s off the list of people not allowed to pick up the children of %3$s.', 'checkmate-checkin' );
	}
	$body = sprintf( $line, $by, (string) $adult->name, $family );
	if ( '' !== $details['note'] ) {
		/* translators: %s: the parent's note */
		$body .= "\n\n" . sprintf( __( 'Note: %s', 'checkmate-checkin' ), $details['note'] );
	}
	$subject = __( 'Change to who may not pick up', 'checkmate-checkin' );
	$parents = array_values( array_diff( chkm_household_user_ids( $hid ), array( $me ) ) );
	chkm_send_message(
		array(
			'user_ids' => $parents,
			'email'    => $parents || ! is_email( $household->email ) ? '' : (string) $household->email,
		),
		array(
			'subject' => $subject,
			'body'    => $body,
			'short'   => $body,
			'url'     => chkm_app_url( array( 's' => 'household' ) ),
		)
	);
	foreach ( array_diff( chkm_restriction_reviewers( $wss ), array( $me ), $parents ) as $uid ) {
		$user = get_userdata( $uid );
		chkm_send_message(
			array(
				'user_id' => $uid,
				'email'   => $user ? (string) $user->user_email : '',
			),
			array(
				'subject' => $subject,
				'body'    => $body,
				'short'   => $body,
			)
		);
	}
}

/**
 * A parent asks for someone to be added to "Not allowed to pick up".
 *
 * @param int    $household_id Household id.
 * @param string $name         Name.
 * @param string $relationship Relationship.
 * @param string $note         Why, or which court order.
 * @return int|false New row id.
 */
function chkm_request_restriction( $household_id, $name, $relationship, $note ) {
	$id = chkm_add_authorized_adult(
		$household_id,
		array(
			'name'         => $name,
			'relationship' => $relationship,
			'blocked'      => true,
			'block_note'   => $note,
		)
	);
	$row = $id ? chkm_get_authorized_adult( $id ) : null;
	if ( $row ) {
		chkm_restriction_changed( 'restriction_requested', $row );
	}
	return $id;
}

/**
 * A staff member adds a restriction that is confirmed at once (wp-admin People).
 *
 * @param int    $household_id Household id.
 * @param array  $data         name, relationship, note.
 * @return int|false
 */
function chkm_add_confirmed_restriction( $household_id, array $data ) {
	$id = chkm_add_authorized_adult(
		$household_id,
		array(
			'name'         => (string) ( $data['name'] ?? '' ),
			'relationship' => (string) ( $data['relationship'] ?? '' ),
			'blocked'      => true,
			'block_note'   => (string) ( $data['note'] ?? '' ),
		)
	);
	if ( $id ) {
		chkm_set_restriction_confirmed( $id );
		chkm_restriction_changed( 'restriction_confirmed', chkm_get_authorized_adult( $id ) );
	}
	return $id;
}

/**
 * Mark a restriction confirmed by the current user.
 *
 * @param int $id authorized_adults id.
 * @return bool
 */
function chkm_set_restriction_confirmed( $id ) {
	global $wpdb;
	return false !== $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		chkm_table( 'authorized_adults' ),
		array(
			'block_state'       => 'confirmed',
			'block_reviewed_by' => get_current_user_id() ? get_current_user_id() : null,
			'block_reviewed_at' => current_time( 'mysql', true ),
		),
		array(
			'id'      => absint( $id ),
			'blocked' => 1,
		)
	);
}

/**
 * One authorized_adults row.
 *
 * @param int $id Id.
 * @return object|null
 */
function chkm_get_authorized_adult( $id ) {
	global $wpdb;
	$table = chkm_table( 'authorized_adults' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) );
	return $row ? $row : null;
}

/**
 * Take a restriction off: a parent's withdrawal or a staff removal.
 *
 * @param object $adult  authorized_adults row.
 * @param string $action restriction_withdrawn or restriction_removed.
 * @return bool
 */
function chkm_remove_restriction( $adult, $action ) {
	if ( empty( $adult->blocked ) || ! chkm_remove_authorized_adult( (int) $adult->household_id, (int) $adult->id ) ) {
		return false;
	}
	chkm_restriction_changed( $action, $adult );
	return true;
}

add_action( 'admin_post_chkm_review_restriction', 'chkm_handle_review_restriction' );
/** Form handler: a coordinator confirms or removes a restriction on the Families tab. */
function chkm_handle_review_restriction() {
	check_admin_referer( 'chkm_review_restriction' );
	$ws_id = absint( $_POST['workspace'] ?? 0 );
	$hid   = absint( $_POST['household_id'] ?? 0 );
	if ( ! chkm_may_review_restrictions( $ws_id ) || ! chkm_may_see_families( $ws_id ) || ! chkm_household_in_workspace( $hid, $ws_id ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$adult = chkm_get_authorized_adult( absint( $_POST['adult_id'] ?? 0 ) );
	if ( $adult && (int) $adult->household_id === $hid && ! empty( $adult->blocked ) ) {
		$op = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		if ( 'confirm' === $op && ! chkm_restriction_confirmed( $adult ) && chkm_set_restriction_confirmed( (int) $adult->id ) ) {
			chkm_restriction_changed( 'restriction_confirmed', $adult );
		} elseif ( 'remove' === $op ) {
			chkm_remove_restriction( $adult, 'restriction_removed' );
		}
	}
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url() );
	exit;
}

/**
 * A family's restrictions on the Families tab, with Confirm and Remove for coordinators.
 *
 * @param object[] $adults       authorized_adults rows with blocked set.
 * @param int      $workspace_id Workspace id.
 */
function chkm_render_family_restrictions( array $adults, $workspace_id ) {
	$may = chkm_may_review_restrictions( $workspace_id );
	foreach ( $adults as $adult ) {
		$confirmed = chkm_restriction_confirmed( $adult );
		$name      = $adult->name . ( '' !== (string) $adult->relationship ? ' (' . $adult->relationship . ')' : '' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-family-pickup chkm-family-restriction">
			<span class="chkm-import-alert">
				<?php
				/* translators: %s: name */
				echo esc_html( sprintf( $confirmed ? __( 'Not allowed to pick up: %s, confirmed', 'checkmate-checkin' ) : __( 'Not allowed to pick up: %s, asked by the family, not reviewed yet', 'checkmate-checkin' ), $name ) );
				if ( '' !== (string) ( $adult->block_note ?? '' ) ) {
					echo ' · ' . esc_html( (string) $adult->block_note );
				}
				?>
			</span>
			<?php if ( $may ) : ?>
				<?php wp_nonce_field( 'chkm_review_restriction' ); ?>
				<input type="hidden" name="action" value="chkm_review_restriction">
				<input type="hidden" name="workspace" value="<?php echo esc_attr( (string) $workspace_id ); ?>">
				<input type="hidden" name="household_id" value="<?php echo esc_attr( (string) $adult->household_id ); ?>">
				<input type="hidden" name="adult_id" value="<?php echo esc_attr( (string) $adult->id ); ?>">
				<?php if ( ! $confirmed ) : ?>
					<?php /* translators: %s: name */ ?>
					<button type="submit" name="op" value="confirm" class="button button-small" aria-label="<?php echo esc_attr( sprintf( __( 'Confirm restriction: %s', 'checkmate-checkin' ), $adult->name ) ); ?>"><?php esc_html_e( 'Confirm', 'checkmate-checkin' ); ?></button>
				<?php endif; ?>
				<?php /* translators: %s: name */ ?>
				<button type="submit" name="op" value="remove" class="button button-small" aria-label="<?php echo esc_attr( sprintf( __( 'Remove restriction: %s', 'checkmate-checkin' ), $adult->name ) ); ?>"><?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></button>
			<?php endif; ?>
		</form>
		<?php
	}
}
