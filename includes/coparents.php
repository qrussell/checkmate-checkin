<?php
/**
 * Co-parents: two (or more) parents keep one household together.
 *
 * A household has one owner (households.owner_user_id). The owner or a
 * co-parent invites another parent by email; the invite is a row in the
 * invites table with household_id set (workspace_id 0, role_key "coparent").
 * Whoever accepts it, signed in with the invited email address, becomes a
 * co-parent: an authorized_adults row with co_parent set. Co-parents have the
 * same rights in the household as the owner (people, pickups, contact
 * details, code, more invites); only the owner removes a co-parent. Anyone
 * may leave; when the owner leaves or their account is deleted, the longest-
 * standing co-parent becomes the owner.
 *
 * Privacy: inviting never says whether an email has an account here, and an
 * invite only works for the account with the invited address, so a forwarded
 * link can't be used to see a family's children.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** role_key of a household invite in the invites table. */
define( 'CHKM_COPARENT_INVITE', 'coparent' );

/** Days a co-parent invite works. */
define( 'CHKM_COPARENT_INVITE_DAYS', 14 );

// ---------------------------------------------------------------------------
// Decisions (pure, unit-tested)
// ---------------------------------------------------------------------------

/**
 * Whether someone may join a household with an invite.
 *
 * @param bool     $email_matches  Their account email is the invited address.
 * @param int|null $own_id         Household they already keep (own or co-parent), or null.
 * @param bool     $own_is_empty   That household has no people, pickups or co-parents, and they own it.
 * @param int      $target_id      Household of the invite.
 * @return string ok, ok_replace (drop their own empty household first),
 *                already, wrong_email or has_household.
 */
function chkm_coparent_join_decision( $email_matches, $own_id, $own_is_empty, $target_id ) {
	if ( ! $email_matches ) {
		return 'wrong_email';
	}
	if ( ! $own_id ) {
		return 'ok';
	}
	if ( (int) $own_id === (int) $target_id ) {
		return 'already';
	}
	return $own_is_empty ? 'ok_replace' : 'has_household';
}

/**
 * What happens when someone leaves a household.
 *
 * @param bool  $is_owner        They are the owner.
 * @param int[] $coparent_users  User ids of the co-parents, longest-standing first.
 * @param int   $user_id         Who leaves.
 * @return array{action: string, new_owner: int} action is remove_coparent,
 *               transfer (new_owner becomes owner) or refuse (the owner is the
 *               only parent: nobody would keep the household).
 */
function chkm_household_leave_plan( $is_owner, array $coparent_users, $user_id ) {
	$others = array_values(
		array_filter(
			array_map( 'absint', $coparent_users ),
			function ( $id ) use ( $user_id ) {
				return $id && absint( $user_id ) !== $id;
			}
		)
	);
	if ( ! $is_owner ) {
		return array(
			'action'    => 'remove_coparent',
			'new_owner' => 0,
		);
	}
	return $others ? array(
		'action'    => 'transfer',
		'new_owner' => $others[0],
	) : array(
		'action'    => 'refuse',
		'new_owner' => 0,
	);
}

// ---------------------------------------------------------------------------
// Who keeps a household
// ---------------------------------------------------------------------------

/**
 * A household's co-parents, longest-standing first.
 *
 * @param int $household_id Household id.
 * @return object[] authorized_adults rows.
 */
function chkm_get_coparents( $household_id ) {
	global $wpdb;
	$table = chkm_table( 'authorized_adults' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE household_id = %d AND co_parent = 1 AND blocked = 0 AND user_id IS NOT NULL ORDER BY created_at ASC, id ASC", absint( $household_id ) ) );
}

/**
 * How a user keeps a household.
 *
 * @param object $household Household row.
 * @param int    $user_id   User id.
 * @return string owner, coparent or ''.
 */
function chkm_household_role( $household, $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $household || ! $user_id ) {
		return '';
	}
	if ( (int) $household->owner_user_id === $user_id ) {
		return 'owner';
	}
	foreach ( chkm_get_coparents( (int) $household->id ) as $row ) {
		if ( (int) $row->user_id === $user_id ) {
			return 'coparent';
		}
	}
	return '';
}

/**
 * Whether a household has nothing in it yet: no people, pickups or co-parents.
 *
 * @param int $household_id Household id.
 * @return bool
 */
function chkm_household_is_empty( $household_id ) {
	return ! chkm_get_household_members( $household_id ) && ! chkm_get_authorized_adults( $household_id );
}

/**
 * Delete an empty household (one a parent set up before joining their
 * partner's). Does nothing if anything is in it, or it has check-ins or
 * registrations.
 *
 * @param int $household_id Household id.
 * @return bool
 */
function chkm_delete_empty_household( $household_id ) {
	global $wpdb;
	$household_id = absint( $household_id );
	if ( ! chkm_household_is_empty( $household_id ) ) {
		return false;
	}
	foreach ( array( 'attendance', 'registrations' ) as $name ) {
		$table = chkm_table( $name );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE household_id = %d", $household_id ) ) ) {
			return false;
		}
	}
	$wpdb->delete( chkm_table( 'members' ), array( 'household_id' => $household_id ) ); // Removed (inactive) people.
	return (bool) $wpdb->delete( chkm_table( 'households' ), array( 'id' => $household_id ) );
}

// ---------------------------------------------------------------------------
// Invites
// ---------------------------------------------------------------------------

/**
 * Invite another parent to keep a household, and email them the link. The
 * same email goes out whether or not the address has an account here.
 *
 * @param object $household Household row.
 * @param string $email     Their email address.
 * @return string sent, bad_email or self (the address of someone who already keeps it).
 */
function chkm_invite_coparent( $household, $email ) {
	global $wpdb;
	$email = sanitize_email( $email );
	if ( ! $household || ! is_email( $email ) ) {
		return 'bad_email';
	}
	$keepers = array_merge( array( (int) $household->owner_user_id ), array_map( 'intval', wp_list_pluck( chkm_get_coparents( (int) $household->id ), 'user_id' ) ) );
	foreach ( $keepers as $uid ) {
		$keeper = $uid ? get_userdata( $uid ) : false;
		if ( $keeper && 0 === strcasecmp( $keeper->user_email, $email ) ) {
			return 'self';
		}
	}
	// A new invite to the same address replaces the old one.
	$table = chkm_table( 'invites' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE household_id = %d AND email = %s AND accepted_at IS NULL", (int) $household->id, $email ) );
	list( $token, $hash ) = chkm_new_token();
	$now                  = time();
	$ok                   = $wpdb->insert(
		$table,
		array(
			'token_hash'   => $hash,
			'email'        => $email,
			'workspace_id' => 0,
			'household_id' => (int) $household->id,
			'role_key'     => CHKM_COPARENT_INVITE,
			'invited_by'   => get_current_user_id() ? get_current_user_id() : null,
			'created_at'   => gmdate( 'Y-m-d H:i:s', $now ),
			'expires_at'   => gmdate( 'Y-m-d H:i:s', $now + CHKM_COPARENT_INVITE_DAYS * DAY_IN_SECONDS ),
		)
	);
	if ( ! $ok ) {
		return 'bad_email';
	}
	chkm_log( 'coparent_invited', null, 'household', (int) $household->id, array( 'email' => $email ) );
	$from = wp_get_current_user();
	$name = chkm_household_display_name( $household );
	chkm_mail(
		$email,
		/* translators: 1: household name, 2: site name */
		sprintf( __( 'Join %1$s at %2$s', 'checkmate-checkin' ), $name, get_bloginfo( 'name' ) ),
		sprintf(
			/* translators: 1: person, 2: household name, 3: link, 4: days the link works */
			__( "%1\$s invited you to keep %2\$s with them: check the children in and out, and edit the household's people, pickups and contact details.\n\nOpen this link to sign in, or create your account with this email address, and join:\n\n%3\$s\n\nThe link works for %4\$d days. If you don't know who this is, ignore this email.", 'checkmate-checkin' ),
			$from->exists() ? $from->display_name : get_bloginfo( 'name' ),
			$name,
			chkm_account_url( array( 'chkm_invite' => $token ) ),
			CHKM_COPARENT_INVITE_DAYS
		)
	);
	return 'sent';
}

/**
 * A household's name for messages.
 *
 * @param object $household Household row.
 * @return string
 */
function chkm_household_display_name( $household ) {
	return '' !== (string) $household->household_name ? (string) $household->household_name : __( 'a household', 'checkmate-checkin' );
}

/**
 * Open co-parent invites of a household.
 *
 * @param int $household_id Household id.
 * @return object[]
 */
function chkm_get_household_invites( $household_id ) {
	global $wpdb;
	$table = chkm_table( 'invites' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE household_id = %d AND accepted_at IS NULL AND expires_at > %s ORDER BY created_at DESC", absint( $household_id ), current_time( 'mysql', true ) ) );
}

/**
 * Withdraw an open co-parent invite.
 *
 * @param int $household_id Household id (so one household can't touch another's).
 * @param int $invite_id    Invite id.
 * @return bool
 */
function chkm_revoke_household_invite( $household_id, $invite_id ) {
	global $wpdb;
	$ok = (bool) $wpdb->delete(
		chkm_table( 'invites' ),
		array(
			'id'           => absint( $invite_id ),
			'household_id' => absint( $household_id ),
		)
	);
	if ( $ok ) {
		chkm_log( 'coparent_invite_revoked', null, 'household', absint( $household_id ), array( 'invite' => absint( $invite_id ) ) );
	}
	return $ok;
}

/**
 * Whether an invite row is a co-parent invite whose household still exists
 * and whose sender still keeps it.
 *
 * @param object $row Invite row.
 * @return bool
 */
function chkm_household_invite_usable( $row ) {
	$household = chkm_get_household( (int) $row->household_id );
	return $household && ( ! $row->invited_by || '' !== chkm_household_role( $household, (int) $row->invited_by ) );
}

/**
 * Join a household with an invite.
 *
 * @param object $invite  Invite row (household_id set).
 * @param int    $user_id User id.
 * @return string Account page message: household_joined, wrong_email,
 *                has_household or bad_invite.
 */
function chkm_join_household( $invite, $user_id ) {
	global $wpdb;
	$user      = get_userdata( absint( $user_id ) );
	$household = chkm_get_household( (int) $invite->household_id );
	if ( ! $user || ! $household ) {
		return 'bad_invite';
	}
	$own      = chkm_get_household_for_user( $user->ID );
	$decision = chkm_coparent_join_decision(
		0 === strcasecmp( (string) $user->user_email, (string) $invite->email ),
		$own ? (int) $own->id : null,
		$own && 'owner' === chkm_household_role( $own, $user->ID ) && chkm_household_is_empty( (int) $own->id ),
		(int) $household->id
	);
	if ( in_array( $decision, array( 'wrong_email', 'has_household' ), true ) ) {
		return $decision;
	}
	$claimed = $wpdb->update(
		chkm_table( 'invites' ),
		array(
			'accepted_by' => $user->ID,
			'accepted_at' => current_time( 'mysql', true ),
		),
		array(
			'id'          => (int) $invite->id,
			'accepted_at' => null,
		)
	);
	if ( ! $claimed ) {
		return 'bad_invite';
	}
	if ( 'already' === $decision ) {
		return 'household_joined';
	}
	if ( 'ok_replace' === $decision ) {
		chkm_delete_empty_household( (int) $own->id );
	}
	// Already on the pickup list (by account, or by this email before they had one)? Promote that row.
	$table = chkm_table( 'authorized_adults' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE household_id = %d AND blocked = 0 AND (user_id = %d OR (user_id IS NULL AND email = %s)) ORDER BY id ASC LIMIT 1", (int) $household->id, $user->ID, $user->user_email ) );
	if ( $row ) {
		$wpdb->update(
			$table,
			array(
				'user_id'      => $user->ID,
				'email'        => '',
				'co_parent'    => 1,
				'relationship' => '' !== (string) $row->relationship ? $row->relationship : __( 'Parent', 'checkmate-checkin' ),
			),
			array( 'id' => (int) $row->id )
		);
	} else {
		$wpdb->insert(
			$table,
			array(
				'household_id' => (int) $household->id,
				'user_id'      => $user->ID,
				'name'         => mb_substr( $user->display_name, 0, 191 ),
				'phone'        => chkm_normalize_phone( (string) get_user_meta( $user->ID, 'chkm_phone', true ) ),
				'relationship' => __( 'Parent', 'checkmate-checkin' ),
				'co_parent'    => 1,
				'added_by'     => $invite->invited_by ? (int) $invite->invited_by : null,
				'created_at'   => current_time( 'mysql', true ),
			)
		);
	}
	chkm_log( 'coparent_joined', null, 'household', (int) $household->id, array( 'user' => $user->ID ) );
	$inviter = $invite->invited_by ? get_userdata( (int) $invite->invited_by ) : false;
	if ( $inviter ) {
		chkm_mail(
			$inviter->user_email,
			/* translators: 1: person, 2: household name */
			sprintf( __( '%1$s joined %2$s', 'checkmate-checkin' ), $user->display_name, chkm_household_display_name( $household ) ),
			/* translators: 1: person, 2: household name */
			sprintf( __( "%1\$s accepted your invite and now keeps %2\$s with you. They can check the children in and out and edit the household.\n\nIf you did not expect this, open your household and remove them.", 'checkmate-checkin' ), $user->display_name, chkm_household_display_name( $household ) )
		);
	}
	return 'household_joined';
}

/**
 * Accept any invite: a workspace role or a household.
 *
 * @param object $invite  Invite row from chkm_get_invite().
 * @param int    $user_id User id.
 * @return string Account page message key.
 */
function chkm_accept_any_invite( $invite, $user_id ) {
	if ( ! empty( $invite->household_id ) && CHKM_SECOND_HOME_INVITE === (string) $invite->role_key ) {
		return chkm_join_second_home( $invite, $user_id );
	}
	if ( ! empty( $invite->household_id ) ) {
		return chkm_join_household( $invite, $user_id );
	}
	return chkm_accept_invite( $invite, $user_id ) ? 'invite_accepted' : 'bad_invite';
}

// ---------------------------------------------------------------------------
// Removing and leaving
// ---------------------------------------------------------------------------

/**
 * The owner removes a co-parent. They stay off the household entirely (not
 * on the pickup list either); the owner can add them back as a pickup.
 *
 * @param object $household Household row.
 * @param int    $adult_id  Co-parent's authorized_adults id.
 * @return bool
 */
function chkm_remove_coparent( $household, $adult_id ) {
	foreach ( chkm_get_coparents( (int) $household->id ) as $row ) {
		if ( absint( $adult_id ) !== (int) $row->id ) {
			continue;
		}
		chkm_remove_authorized_adult( (int) $household->id, (int) $row->id );
		chkm_log( 'coparent_removed', null, 'household', (int) $household->id, array( 'user' => (int) $row->user_id ) );
		$gone = get_userdata( (int) $row->user_id );
		if ( $gone ) {
			chkm_mail(
				$gone->user_email,
				/* translators: %s: household name */
				sprintf( __( 'You no longer keep %s', 'checkmate-checkin' ), chkm_household_display_name( $household ) ),
				/* translators: 1: household name, 2: site name */
				sprintf( __( "You were removed from %1\$s at %2\$s. You can no longer see or edit it, or check its children in and out from your account.\n\nIf this is a mistake, talk to the person who keeps the household.", 'checkmate-checkin' ), chkm_household_display_name( $household ), get_bloginfo( 'name' ) )
			);
		}
		return true;
	}
	return false;
}

/**
 * Leave a household. A co-parent just leaves; the owner hands it to the
 * longest-standing co-parent.
 *
 * @param object $household Household row.
 * @param int    $user_id   Who leaves.
 * @return string left, or only_parent when the owner is the only parent.
 */
function chkm_leave_household( $household, $user_id ) {
	$user_id   = absint( $user_id );
	$coparents = chkm_get_coparents( (int) $household->id );
	$plan      = chkm_household_leave_plan( 'owner' === chkm_household_role( $household, $user_id ), wp_list_pluck( $coparents, 'user_id' ), $user_id );
	if ( 'refuse' === $plan['action'] ) {
		return 'only_parent';
	}
	if ( 'transfer' === $plan['action'] ) {
		chkm_pass_household_to( $household, $plan['new_owner'] );
	} else {
		foreach ( $coparents as $row ) {
			if ( (int) $row->user_id === $user_id ) {
				chkm_remove_authorized_adult( (int) $household->id, (int) $row->id );
			}
		}
	}
	chkm_log( 'coparent_left', null, 'household', (int) $household->id, array( 'user' => $user_id ) );
	$owner = get_userdata( 'transfer' === $plan['action'] ? $plan['new_owner'] : (int) $household->owner_user_id );
	$who   = get_userdata( $user_id );
	if ( $owner && $who ) {
		if ( 'transfer' === $plan['action'] ) {
			/* translators: 1: person, 2: household name */
			$body = sprintf( __( '%1$s left %2$s, so you now own it. You can invite another parent from your household page.', 'checkmate-checkin' ), $who->display_name, chkm_household_display_name( $household ) );
		} else {
			/* translators: 1: person, 2: household name */
			$body = sprintf( __( '%1$s left %2$s. They can no longer see or edit it.', 'checkmate-checkin' ), $who->display_name, chkm_household_display_name( $household ) );
		}
		chkm_mail(
			$owner->user_email,
			/* translators: 1: person, 2: household name */
			sprintf( __( '%1$s left %2$s', 'checkmate-checkin' ), $who->display_name, chkm_household_display_name( $household ) ),
			$body
		);
	}
	return 'left';
}

/**
 * Make a co-parent the owner. Their co-parent row goes; the old owner's
 * place is not kept.
 *
 * @param object $household Household row.
 * @param int    $user_id   The co-parent's user id.
 */
function chkm_pass_household_to( $household, $user_id ) {
	foreach ( chkm_get_coparents( (int) $household->id ) as $row ) {
		if ( absint( $user_id ) === (int) $row->user_id ) {
			chkm_remove_authorized_adult( (int) $household->id, (int) $row->id );
		}
	}
	chkm_set_household_owner( (int) $household->id, absint( $user_id ) );
	chkm_log( 'household_owner_changed', null, 'household', (int) $household->id, array( 'user' => absint( $user_id ) ) );
}

add_action( 'deleted_user', 'chkm_households_forget_user' );
/**
 * When an account is deleted: households it owned pass to a co-parent (or
 * are left without an owner for an admin to sort out), and pickup rows tied
 * to it keep the name only.
 *
 * @param int $user_id Deleted user id.
 */
function chkm_households_forget_user( $user_id ) {
	global $wpdb;
	$user_id = absint( $user_id );
	$homes   = chkm_table( 'households' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$homes} WHERE owner_user_id = %d", $user_id ) ) as $household ) {
		$coparents = chkm_get_coparents( (int) $household->id );
		if ( $coparents ) {
			chkm_pass_household_to( $household, (int) $coparents[0]->user_id );
		} else {
			chkm_set_household_owner( (int) $household->id, null );
		}
	}
	$wpdb->update(
		chkm_table( 'authorized_adults' ),
		array(
			'user_id'   => null,
			'co_parent' => 0,
		),
		array( 'user_id' => $user_id )
	);
}

// ---------------------------------------------------------------------------
// Pickups added before they had an account
// ---------------------------------------------------------------------------

/**
 * Link pickup rows that were added with this person's email before they had
 * an account, and claim a household imported with this email. Called once
 * the address is known to be theirs.
 *
 * @param WP_User $user The user.
 * @return int Rows linked.
 */
function chkm_link_pending_pickups( $user ) {
	global $wpdb;
	if ( ! $user || '' === (string) $user->user_email ) {
		return 0;
	}
	$table = chkm_table( 'authorized_adults' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$n = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET user_id = %d, email = '' WHERE user_id IS NULL AND blocked = 0 AND email = %s", $user->ID, $user->user_email ) );
	if ( $n ) {
		chkm_log( 'pickups_linked', null, 'user', $user->ID, array( 'rows' => $n ) );
	}
	// A family a workspace imported becomes theirs too (includes/import.php).
	chkm_claim_imported_household( $user );
	return $n;
}
