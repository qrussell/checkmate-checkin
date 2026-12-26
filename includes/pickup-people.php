<?php
/**
 * Who a pickup code works for.
 *
 * A code alone does not release a child: the name of the person picking up
 * must be verified too. Verified names are the children's parents (the
 * household's owner, co-parents and adults), people a parent shared a code
 * with (pickup-shares.php) while it works, and people on the household's
 * "Who else may pick up" list once a coordinator verified them.
 *
 * A guest has no household: their code works for the adult who checked the
 * children in and the other parent or guardian they named at check-in. A sign-up's code works for whoever signed up and the adults on
 * it.
 *
 * Without the code, staff check the photo ID of someone with a verified name
 * instead, and the check-out says so. For someone on the pickup list who is
 * not verified, that takes a coordinator. Nobody else can pick up, except a
 * guest's other parent or guardian who was not named at check-in: a coordinator
 * types their name and checks their photo ID. A card number taken back by staff
 * stands in for the code, so the same names go with it.
 *
 * A coordinator verifies a person for their own workspace, once. It is kept on
 * the person's authorized_adults row (verified_ws, workspace ids) and written
 * to the workspace Log. Taking the person off the list ends it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the current user may verify people for pickup: coordinators and
 * workspace admins, never a station.
 *
 * @param int $workspace_id Workspace id.
 * @return bool
 */
function chkm_may_verify_pickup( $workspace_id ) {
	return is_user_logged_in() && ! chkm_acting_station() && ! chkm_emergency_only( (int) $workspace_id ) && chkm_can( 'manage_activities', (int) $workspace_id );
}

/**
 * Workspaces whose coordinators verified a person on a pickup list.
 *
 * @param object $adult authorized_adults row.
 * @return int[]
 */
function chkm_pickup_verified_workspaces( $adult ) {
	return array_values( array_filter( array_map( 'absint', explode( ',', (string) ( $adult->verified_ws ?? '' ) ) ) ) );
}

/**
 * Whether a workspace's coordinator verified a person on a pickup list.
 *
 * @param object $adult        authorized_adults row.
 * @param int    $workspace_id Workspace id.
 * @return bool
 */
function chkm_pickup_verified( $adult, $workspace_id ) {
	return empty( $adult->blocked ) && in_array( (int) $workspace_id, chkm_pickup_verified_workspaces( $adult ), true );
}

/**
 * Verify a person on a household's pickup list, or take that back.
 *
 * @param object $adult        authorized_adults row.
 * @param int    $workspace_id Workspace id.
 * @param bool   $verified     True to verify.
 * @return bool
 */
function chkm_set_pickup_verified( $adult, $workspace_id, $verified ) {
	global $wpdb;
	$workspace_id = (int) $workspace_id;
	if ( empty( $adult->id ) || ! $workspace_id || ! empty( $adult->blocked ) || ! empty( $adult->co_parent ) ) {
		return false;
	}
	$ids = array_diff( chkm_pickup_verified_workspaces( $adult ), array( $workspace_id ) );
	if ( $verified ) {
		$ids[] = $workspace_id;
	}
	$value = implode( ',', $ids );
	if ( false === $wpdb->update( chkm_table( 'authorized_adults' ), array( 'verified_ws' => $value ), array( 'id' => (int) $adult->id ) ) ) {
		return false;
	}
	$adult->verified_ws = $value;
	chkm_log( $verified ? 'pickup_verified' : 'pickup_unverified', $workspace_id, 'household', (int) $adult->household_id, array( 'name' => (string) $adult->name ) );
	return true;
}

/**
 * The people a check-in's pickup code works for, and those it does not yet.
 *
 * @param object   $checkin Attendance row of the check-in.
 * @param object[] $shares  The activity's codes in use (chkm_get_active_pickup_shares()).
 * @return array{parents: object[], pickup: object[], ask: object[], blocked: object[]}
 *         "ask" is the household's pickup list that no coordinator verified
 *         and nobody shared a code with.
 */
function chkm_checkin_pickup_people( $checkin, array $shares = array() ) {
	$hid    = (int) $checkin->household_id;
	$shares = $hid ? array_values(
		array_filter(
			$shares,
			function ( $share ) use ( $checkin ) {
				return chkm_pickup_share_covers( $share, $checkin );
			}
		)
	) : array();
	$out    = chkm_household_handover_adults( $hid, $shares );
	$pickup = array();
	// A child who lives in two households: the other household's parents may pick up too.
	$member = ! empty( $checkin->member_id ) && function_exists( 'chkm_member_second_homes' ) ? chkm_get_member( (int) $checkin->member_id ) : null;
	if ( $member ) {
		$homes  = array_merge( array( (int) $member->household_id ), chkm_member_second_homes( (int) $member->id ) );
		$listed = array_map( 'strtolower', array_map( 'trim', wp_list_pluck( array_merge( $out['parents'], $out['blocked'] ), 'name' ) ) );
		foreach ( array_diff( $homes, array( $hid ) ) as $other ) {
			foreach ( chkm_household_handover_adults( (int) $other )['parents'] as $parent ) {
				$key = strtolower( trim( (string) $parent->name ) );
				if ( '' !== $key && ! in_array( $key, $listed, true ) && '' === chkm_blocked_name_match( (string) $parent->name, wp_list_pluck( $out['blocked'], 'name' ) ) ) {
					$listed[]         = $key;
					$out['parents'][] = $parent;
				}
			}
		}
	}

	$out['ask'] = array();
	foreach ( $out['pickup'] as $adult ) {
		$shared = false;
		foreach ( $shares as $share ) {
			$shared = $shared || chkm_same_name( $share->name, $adult->name );
		}
		if ( $shared || empty( $adult->id ) || chkm_pickup_verified( $adult, (int) $checkin->workspace_id ) ) {
			$pickup[] = $adult;
		} else {
			$out['ask'][] = $adult;
		}
	}
	$out['pickup'] = $pickup;
	if ( $out['parents'] || $out['pickup'] || $out['ask'] ) {
		return $out;
	}

	$names = array();
	if ( ! $hid && ! empty( $checkin->registration_person_id ) ) {
		$reg = chkm_get_registration_by_person( (int) $checkin->registration_person_id );
		if ( $reg ) {
			$names[ (string) $reg->contact_name ] = __( 'signed them up', 'checkmate-checkin' );
			foreach ( chkm_get_registration_people( (int) $reg->id ) as $row ) {
				if ( 'child' !== $row->member_type ) {
					$names += array( chkm_person_name( $row->first_name, $row->last_name ) => __( 'on the sign-up', 'checkmate-checkin' ) );
				}
			}
		}
	}
	if ( ! $names ) {
		$names[ (string) $checkin->signature ] = __( 'checked them in', 'checkmate-checkin' );
		if ( ! $hid ) {
			// The guest may have named one more.
			$names += array( (string) ( $checkin->other_parent ?? '' ) => __( 'other parent or guardian', 'checkmate-checkin' ) );
		}
	}
	foreach ( $names as $name => $how ) {
		$name = trim( (string) $name );
		if ( '' !== $name && '' === chkm_blocked_name_match( $name, wp_list_pluck( $out['blocked'], 'name' ) ) ) {
			$out['pickup'][] = (object) array(
				'id'           => 0,
				'name'         => $name,
				'relationship' => $how,
				'photo'        => '',
			);
		}
	}
	return $out;
}

/**
 * A name's words, without case, accents or punctuation.
 *
 * @param mixed $name Name.
 * @return string[]
 */
function chkm_name_words( $name ) {
	$name = is_scalar( $name ) ? mb_strtolower( remove_accents( (string) $name ) ) : '';
	$name = (string) preg_replace( "/[\\p{M}'\x{2019}\x{02BC}`]+/u", '', $name );
	return array_values( array_filter( explode( ' ', (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $name ) ), 'strlen' ) );
}

/**
 * Whether a typed name is someone's name: the same words, or the same first
 * and last name with or without what is between ("Maria L. Diaz").
 *
 * @param mixed $typed Typed name.
 * @param mixed $name  Their name.
 * @return bool
 */
function chkm_name_matches( $typed, $name ) {
	$a = chkm_name_words( $typed );
	$b = chkm_name_words( $name );
	if ( ! $a || ! $b ) {
		return false;
	}
	return $a === $b || ( count( $a ) > 1 && count( $b ) > 1 && $a[0] === $b[0] && end( $a ) === end( $b ) );
}

/**
 * The person a typed name stands for. Someone with an account also goes by
 * its first and last name, as their display name may be a nickname.
 *
 * @param mixed    $typed  Typed name.
 * @param object[] $adults People, from chkm_checkin_pickup_people().
 * @return object|null
 */
function chkm_match_pickup_person( $typed, array $adults ) {
	foreach ( $adults as $adult ) {
		if ( chkm_name_matches( $typed, $adult->name ) ) {
			return $adult;
		}
	}
	foreach ( $adults as $adult ) {
		$user = ! empty( $adult->user_id ) ? get_userdata( (int) $adult->user_id ) : false;
		if ( $user && chkm_name_matches( $typed, chkm_person_name( $user->first_name, $user->last_name ) ) ) {
			return $adult;
		}
	}
	return null;
}

/**
 * Whether being signed in is enough for a user to pick up a household's
 * children: its parents, and people on its pickup list whom a coordinator of
 * the workspace verified. Anyone else needs a code shared with them.
 *
 * @param int $user_id      User id.
 * @param int $household_id Household id.
 * @param int $workspace_id Workspace id.
 * @return bool
 */
function chkm_user_pickup_verified( $user_id, $household_id, $workspace_id ) {
	if ( ! $user_id || ! $household_id ) {
		return false;
	}
	foreach ( chkm_get_households_for_user( $user_id ) as $household ) {
		if ( (int) $household->id !== (int) $household_id ) {
			continue;
		}
		if ( $household->is_owner ) {
			return true;
		}
		foreach ( chkm_get_authorized_adults( (int) $household_id ) as $adult ) {
			if ( (int) $adult->user_id === (int) $user_id && chkm_pickup_verified( $adult, $workspace_id ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * What to tell staff when someone's name is not verified for pickup.
 *
 * @param string      $name         Name given.
 * @param object|null $adult        Their row on the pickup list, when they are on it.
 * @param int         $workspace_id Workspace id.
 * @param bool        $guest        The child has no household.
 * @return string
 */
function chkm_unverified_pickup_message( $name, $adult, $workspace_id, $guest = false ) {
	if ( $guest ) {
		/* translators: %s: name */
		return sprintf( __( '%s is not on record to pick up this child, who is here as a guest. Do not release the child. If this is the other parent or a guardian, a coordinator can check their photo ID, tick that they did and check the child out.', 'checkmate-checkin' ), $name );
	}
	if ( $adult && chkm_may_verify_pickup( $workspace_id ) ) {
		/* translators: %s: name */
		return sprintf( __( "%s is on the family's pickup list but not verified yet. Check their ID and tick that you verify them, or ask a parent to share a code with them.", 'checkmate-checkin' ), $adult->name );
	}
	if ( $adult ) {
		/* translators: %s: name */
		return sprintf( __( "%s is on the family's pickup list but not verified yet. Ask a parent to share a code with them, or a coordinator to check their ID and verify them.", 'checkmate-checkin' ), $adult->name );
	}
	/* translators: %s: name */
	return sprintf( __( "%s is not on record to pick up this child: not a parent, and no parent shared a code with them. Do not release the child. Ask a parent to share a code with them, or ask a coordinator.", 'checkmate-checkin' ), $name );
}

/**
 * Whether the current user may release a check-in's child to a guest's other
 * parent, by name and photo ID.
 *
 * @param object $checkin Attendance row of the check-in.
 * @return bool
 */
function chkm_may_release_to_other_parent( $checkin ) {
	return ! (int) $checkin->household_id && '' !== (string) $checkin->pickup_code && chkm_may_verify_pickup( (int) $checkin->workspace_id );
}

/**
 * The name and the photo ID tick for a guest's other parent.
 *
 * @param string $id Id of the name box.
 */
function chkm_render_other_parent_fields( $id ) {
	?>
	<div class="chkm-pickup-other">
		<label for="<?php echo esc_attr( $id ); ?>"><span><?php esc_html_e( "Other parent or guardian: first and last name", 'checkmate-checkin' ); ?></span></label>
		<input type="text" id="<?php echo esc_attr( $id ); ?>" name="signature" autocomplete="off">
		<label class="chkm-check"><input type="checkbox" name="other_parent_ok" value="1"> <?php esc_html_e( "Coordinator: I checked their photo ID and they are this child's parent or guardian", 'checkmate-checkin' ); ?></label>
	</div>
	<?php
}

/**
 * The tick a coordinator uses at check-out to verify someone on the family's
 * pickup list. Nothing for others, or when there is no one to verify.
 *
 * @param object[] $ask          People not verified yet.
 * @param int      $workspace_id Workspace id.
 */
function chkm_render_verify_pickup_tick( array $ask, $workspace_id ) {
	if ( ! $ask || ! chkm_may_verify_pickup( $workspace_id ) ) {
		return;
	}
	?>
	<label class="chkm-check chkm-verify-pickup"><input type="checkbox" name="verify_pickup" value="1">
		<?php
		/* translators: %s: names */
		echo esc_html( sprintf( __( 'Not verified yet: %s. I checked the ID of the one I chose: verify them for pickup from now on', 'checkmate-checkin' ), implode( ', ', wp_list_pluck( $ask, 'name' ) ) ) );
		?>
	</label>
	<?php
}

add_action( 'admin_post_chkm_verify_pickup', 'chkm_handle_verify_pickup' );
/** Form handler: a coordinator verifies someone on the Families tab, or takes it back. */
function chkm_handle_verify_pickup() {
	check_admin_referer( 'chkm_verify_pickup' );
	$ws_id = absint( $_POST['workspace'] ?? 0 );
	$hid   = absint( $_POST['household_id'] ?? 0 );
	if ( ! chkm_may_verify_pickup( $ws_id ) || ! chkm_may_see_families( $ws_id ) || ! chkm_household_in_workspace( $hid, $ws_id ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	foreach ( chkm_get_authorized_adults( $hid ) as $adult ) {
		if ( (int) $adult->id === absint( $_POST['adult_id'] ?? 0 ) ) {
			chkm_set_pickup_verified( $adult, $ws_id, ! empty( $_POST['verified'] ) );
		}
	}
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url() );
	exit;
}

/**
 * A family's pickup list on the Families tab, with who is verified.
 *
 * @param object[] $adults       authorized_adults rows that are neither parents nor blocked.
 * @param int      $workspace_id Workspace id.
 */
function chkm_render_family_pickup_list( array $adults, $workspace_id ) {
	$may = chkm_may_verify_pickup( $workspace_id );
	foreach ( $adults as $adult ) {
		$verified = chkm_pickup_verified( $adult, $workspace_id );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-family-pickup">
			<span class="description">
				<?php
				$name = $adult->name . ( '' !== $adult->relationship ? ' (' . $adult->relationship . ')' : '' );
				/* translators: %s: name */
				echo esc_html( sprintf( $verified ? __( 'Also picks up: %s, verified', 'checkmate-checkin' ) : __( 'Also picks up: %s, only with a shared code', 'checkmate-checkin' ), $name ) );
				?>
			</span>
			<?php if ( $may ) : ?>
				<?php wp_nonce_field( 'chkm_verify_pickup' ); ?>
				<input type="hidden" name="action" value="chkm_verify_pickup">
				<input type="hidden" name="workspace" value="<?php echo esc_attr( (string) $workspace_id ); ?>">
				<input type="hidden" name="household_id" value="<?php echo esc_attr( (string) $adult->household_id ); ?>">
				<input type="hidden" name="adult_id" value="<?php echo esc_attr( (string) $adult->id ); ?>">
				<?php if ( ! $verified ) : ?>
					<input type="hidden" name="verified" value="1">
				<?php endif; ?>
				<?php /* translators: %s: name */ ?>
				<button type="submit" class="button button-small" aria-label="<?php echo esc_attr( sprintf( $verified ? __( 'Remove verification: %s', 'checkmate-checkin' ) : __( 'Verify for pickup: %s', 'checkmate-checkin' ), $adult->name ) ); ?>"><?php echo $verified ? esc_html__( 'Remove verification', 'checkmate-checkin' ) : esc_html__( 'Verify for pickup', 'checkmate-checkin' ); ?></button>
			<?php endif; ?>
		</form>
		<?php
	}
}
