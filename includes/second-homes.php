<?php
/**
 * Children who live in two households.
 *
 * Separated parents each keep their own household: their own contact details,
 * pickup list and co-parents. A parent shares children with the other parent's
 * household by invite (role_key CHKM_SECOND_HOME_INVITE, the children in
 * invites.member_ids). Once accepted, those children appear in both
 * households: either one can check them in and out, and the household that
 * checked them in gets the pickup code and messages. The child's details stay
 * with the household that added them (members.household_id); the other one
 * sees them read-only.
 *
 * At pickup, the parents of every household the child lives in may pick up,
 * each household's own pickup list works for its own check-ins, and everyone
 * on any of those households' "Not allowed to pick up" lists is refused.
 * Either household can stop sharing; both are told and it is logged.
 *
 * Rows: member_homes (member_id, household_id): a second home for a member.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Invite role key for sharing children with another household. */
define( 'CHKM_SECOND_HOME_INVITE', 'second_home' );

/**
 * Members whose second home is this household.
 *
 * @param int $household_id Household id.
 * @return object[] Member rows, with shared_from (their own household id).
 */
function chkm_shared_members( $household_id ) {
	global $wpdb;
	$members = chkm_table( 'members' );
	$homes   = chkm_table( 'member_homes' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table names from chkm_table().
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.*, m.household_id AS shared_from FROM {$members} m JOIN {$homes} h ON h.member_id = m.id WHERE h.household_id = %d AND m.active = 1 AND m.household_id <> h.household_id ORDER BY m.member_type ASC, m.first_name ASC", absint( $household_id ) ) );
	foreach ( $rows as $row ) {
		$row->shared_from = (int) $row->shared_from;
	}
	return $rows;
}

/**
 * The other households a member lives in.
 *
 * @param int $member_id Member id.
 * @return int[]
 */
function chkm_member_second_homes( $member_id ) {
	global $wpdb;
	$homes = chkm_table( 'member_homes' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
	return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT household_id FROM {$homes} WHERE member_id = %d ORDER BY id", absint( $member_id ) ) ) );
}

/**
 * Households that share a child with this one, either way.
 *
 * @param int $household_id Household id.
 * @return int[]
 */
function chkm_linked_household_ids( $household_id ) {
	global $wpdb;
	$hid     = absint( $household_id );
	$members = chkm_table( 'members' );
	$homes   = chkm_table( 'member_homes' );
	if ( ! $hid ) {
		return array();
	}
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table names from chkm_table().
	$out = array_merge(
		(array) $wpdb->get_col( $wpdb->prepare( "SELECT h.household_id FROM {$homes} h JOIN {$members} m ON m.id = h.member_id WHERE m.household_id = %d AND m.active = 1", $hid ) ),
		(array) $wpdb->get_col( $wpdb->prepare( "SELECT m.household_id FROM {$homes} h JOIN {$members} m ON m.id = h.member_id WHERE h.household_id = %d AND m.active = 1", $hid ) )
	);
	// phpcs:enable
	return array_values( array_diff( array_unique( array_map( 'intval', $out ) ), array( $hid, 0 ) ) );
}

/**
 * Give a member a second home.
 *
 * @param int $member_id    Member id.
 * @param int $household_id The other household.
 * @return bool
 */
function chkm_add_second_home( $member_id, $household_id ) {
	global $wpdb;
	$member = chkm_get_member( absint( $member_id ) );
	if ( ! $member || (int) $member->household_id === absint( $household_id ) || in_array( absint( $household_id ), chkm_member_second_homes( $member->id ), true ) ) {
		return false;
	}
	return (bool) $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		chkm_table( 'member_homes' ),
		array(
			'member_id'    => (int) $member->id,
			'household_id' => absint( $household_id ),
			'added_by'     => get_current_user_id() ? get_current_user_id() : null,
			'created_at'   => current_time( 'mysql', true ),
		)
	);
}

/**
 * Stop a member living in a second home, from either household.
 *
 * @param int $member_id    Member id.
 * @param int $household_id The household asking (either one).
 * @param int $other_id     The other household.
 * @return bool
 */
function chkm_stop_second_home( $member_id, $household_id, $other_id ) {
	global $wpdb;
	$member = chkm_get_member( absint( $member_id ) );
	if ( ! $member ) {
		return false;
	}
	$own    = (int) $member->household_id;
	$second = $own === absint( $household_id ) ? absint( $other_id ) : absint( $household_id );
	if ( ( $own !== absint( $household_id ) && $own !== absint( $other_id ) ) || ! in_array( $second, chkm_member_second_homes( $member->id ), true ) ) {
		return false;
	}
	$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		chkm_table( 'member_homes' ),
		array(
			'member_id'    => (int) $member->id,
			'household_id' => $second,
		)
	);
	$name = chkm_person_name( $member->first_name, $member->last_name );
	foreach ( array( $own, $second ) as $hid ) {
		chkm_log( 'second_home_stopped', null, 'household', $hid, array( 'member' => $name ) );
	}
	chkm_second_home_tell(
		array( $own, $second ),
		/* translators: %s: child's name */
		sprintf( __( '%s is no longer shared between your two households. Each household now sees only its own children.', 'checkmate-checkin' ), $name )
	);
	return true;
}

/**
 * Tell the parents of some households about a change.
 *
 * @param int[]  $household_ids Households.
 * @param string $body          Text.
 */
function chkm_second_home_tell( array $household_ids, $body ) {
	$me = get_current_user_id();
	foreach ( $household_ids as $hid ) {
		$household = chkm_get_household( (int) $hid );
		if ( ! $household || ! empty( $household->practice_ws ) ) {
			continue;
		}
		$users = array_values( array_diff( chkm_household_user_ids( (int) $hid ), array( $me ) ) );
		if ( ! $users ) {
			continue;
		}
		chkm_send_message(
			array( 'user_ids' => $users ),
			array(
				'subject' => __( 'Children shared between two households', 'checkmate-checkin' ),
				'body'    => $body,
				'short'   => $body,
				'url'     => chkm_app_url( array( 's' => 'household' ) ),
			)
		);
	}
}

/**
 * Invite the other parent to share some children with their own household.
 *
 * @param object $household  The household the children belong to.
 * @param string $email      The other parent's email.
 * @param int[]  $member_ids Children to share.
 * @return string sent, bad_email, self or no_children.
 */
function chkm_invite_second_home( $household, $email, array $member_ids ) {
	global $wpdb;
	$email = sanitize_email( $email );
	if ( ! $household || ! is_email( $email ) ) {
		return 'bad_email';
	}
	$own = array();
	foreach ( chkm_get_household_members( (int) $household->id ) as $member ) {
		if ( in_array( (int) $member->id, array_map( 'absint', $member_ids ), true ) && 'child' === $member->member_type ) {
			$own[ (int) $member->id ] = chkm_person_name( $member->first_name, $member->last_name );
		}
	}
	if ( ! $own ) {
		return 'no_children';
	}
	foreach ( chkm_household_user_ids( (int) $household->id ) as $uid ) {
		$keeper = get_userdata( $uid );
		if ( $keeper && 0 === strcasecmp( $keeper->user_email, $email ) ) {
			return 'self';
		}
	}
	$table = chkm_table( 'invites' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE household_id = %d AND email = %s AND role_key = %s AND accepted_at IS NULL", (int) $household->id, $email, CHKM_SECOND_HOME_INVITE ) );
	list( $token, $hash ) = chkm_new_token();
	$now                  = time();
	$ok                   = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$table,
		array(
			'token_hash'   => $hash,
			'email'        => $email,
			'workspace_id' => 0,
			'household_id' => (int) $household->id,
			'role_key'     => CHKM_SECOND_HOME_INVITE,
			'member_ids'   => implode( ',', array_keys( $own ) ),
			'invited_by'   => get_current_user_id() ? get_current_user_id() : null,
			'created_at'   => gmdate( 'Y-m-d H:i:s', $now ),
			'expires_at'   => gmdate( 'Y-m-d H:i:s', $now + CHKM_COPARENT_INVITE_DAYS * DAY_IN_SECONDS ),
		)
	);
	if ( ! $ok ) {
		return 'bad_email';
	}
	chkm_log( 'second_home_invited', null, 'household', (int) $household->id, array( 'email' => $email, 'children' => array_values( $own ) ) );
	$from = wp_get_current_user();
	chkm_mail(
		$email,
		/* translators: %s: children's names */
		sprintf( __( 'Share %s in your own household', 'checkmate-checkin' ), implode( ', ', $own ) ),
		sprintf(
			/* translators: 1: person, 2: children's names, 3: link, 4: days the link works */
			__( "%1\$s invited you to add %2\$s to your own household here, so you can check them in and out with your own contact details and pickup list. Each of you keeps your own household.\n\nOpen this link to sign in, or create your account with this email address, and accept:\n\n%3\$s\n\nThe link works for %4\$d days. If you don't know who this is, ignore this email.", 'checkmate-checkin' ),
			$from->exists() ? $from->display_name : get_bloginfo( 'name' ),
			implode( ', ', $own ),
			chkm_account_url( array( 'chkm_invite' => $token ) ),
			CHKM_COPARENT_INVITE_DAYS
		)
	);
	return 'sent';
}

/**
 * Accept a second-home invite: the children join the person's own household
 * (made for them if they have none).
 *
 * @param object $invite  Invite row.
 * @param int    $user_id User id.
 * @return string Account page message: home_shared, wrong_email or bad_invite.
 */
function chkm_join_second_home( $invite, $user_id ) {
	global $wpdb;
	$user = get_userdata( absint( $user_id ) );
	$from = chkm_get_household( (int) $invite->household_id );
	if ( ! $user || ! $from ) {
		return 'bad_invite';
	}
	if ( 0 !== strcasecmp( (string) $user->user_email, (string) $invite->email ) ) {
		return 'wrong_email';
	}
	$own = chkm_get_household_for_user( $user->ID );
	if ( $own && (int) $own->id === (int) $from->id ) {
		return 'bad_invite';
	}
	$claimed = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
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
	if ( ! $own ) {
		$id  = chkm_create_household(
			array(
				/* translators: %s: person's name */
				'household_name' => sprintf( __( '%s household', 'checkmate-checkin' ), '' !== $user->last_name ? $user->last_name : $user->display_name ),
				'owner_user_id'  => $user->ID,
				'email'          => $user->user_email,
			)
		);
		$own = $id ? chkm_get_household( $id ) : null;
		if ( ! $own ) {
			return 'bad_invite';
		}
	}
	$names = array();
	foreach ( array_filter( array_map( 'absint', explode( ',', (string) $invite->member_ids ) ) ) as $member_id ) {
		$member = chkm_get_member( $member_id );
		if ( $member && (int) $member->household_id === (int) $from->id && chkm_add_second_home( $member_id, (int) $own->id ) ) {
			$names[] = chkm_person_name( $member->first_name, $member->last_name );
		}
	}
	if ( ! $names ) {
		return 'home_shared';
	}
	foreach ( array( (int) $from->id, (int) $own->id ) as $hid ) {
		chkm_log( 'second_home_added', null, 'household', $hid, array( 'children' => $names, 'user' => $user->ID ) );
	}
	chkm_second_home_tell(
		array( (int) $from->id ),
		/* translators: 1: person, 2: children's names */
		sprintf( __( '%1$s accepted: %2$s now also live in their household. They check them in and out with their own contact details and pickup list.', 'checkmate-checkin' ), $user->display_name, implode( ', ', $names ) )
	);
	return 'home_shared';
}

/**
 * Who keeps a household that a member lives in, for showing it.
 *
 * @param int $household_id Household id.
 * @return string
 */
function chkm_second_home_label( $household_id ) {
	$household = chkm_get_household( (int) $household_id );
	return $household ? chkm_household_display_name( $household ) : '';
}

/**
 * The "Two households" panel of My household.
 *
 * @param object   $household Household row.
 * @param object[] $members   Its own members.
 * @param object[] $shared    Members whose second home it is.
 * @param callable $form      Opens a household form for an op.
 */
function chkm_render_second_homes_panel( $household, array $members, array $shared, $form ) {
	$kids = array_filter(
		$members,
		function ( $m ) {
			return 'child' === $m->member_type;
		}
	);
	if ( ! $kids && ! $shared ) {
		return;
	}
	?>
	<section class="chkm-panel" id="chkm-second-homes">
	<?php chkm_heading_hint( __( 'Children who live in two households', 'checkmate-checkin' ), __( 'If the children also live with a parent who keeps their own household here, share them: each of you checks them in and out with your own contact details and pickup list. Both of you, and the people either of you says must not pick up, apply at every pickup.', 'checkmate-checkin' ) ); ?>
	<ul class="chkm-adults">
		<?php foreach ( $kids as $member ) : ?>
			<?php foreach ( chkm_member_second_homes( (int) $member->id ) as $other ) : ?>
				<li>
					<span>
						<?php
						/* translators: 1: child, 2: other household */
						echo esc_html( sprintf( __( '%1$s also lives with %2$s', 'checkmate-checkin' ), chkm_person_name( $member->first_name, $member->last_name ), chkm_second_home_label( $other ) ) );
						?>
					</span>
					<?php $form( 'stop_home', 'chkm-inline' ); ?>
						<input type="hidden" name="member_id" value="<?php echo esc_attr( (string) $member->id ); ?>">
						<input type="hidden" name="other_id" value="<?php echo esc_attr( (string) $other ); ?>">
						<button type="submit" class="chkm-small-button chkm-danger"><?php esc_html_e( 'Stop sharing', 'checkmate-checkin' ); ?></button>
					</form>
				</li>
			<?php endforeach; ?>
		<?php endforeach; ?>
		<?php foreach ( $shared as $member ) : ?>
			<li>
				<span>
					<?php
					/* translators: 1: child, 2: other household */
					echo esc_html( sprintf( __( '%1$s also lives here. %2$s keeps their details.', 'checkmate-checkin' ), chkm_person_name( $member->first_name, $member->last_name ), chkm_second_home_label( (int) $member->shared_from ) ) );
					?>
				</span>
				<?php $form( 'stop_home', 'chkm-inline' ); ?>
					<input type="hidden" name="member_id" value="<?php echo esc_attr( (string) $member->id ); ?>">
					<input type="hidden" name="other_id" value="<?php echo esc_attr( (string) $member->shared_from ); ?>">
					<button type="submit" class="chkm-small-button chkm-danger"><?php esc_html_e( 'Stop sharing', 'checkmate-checkin' ); ?></button>
				</form>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if ( $kids ) : ?>
		<details class="chkm-add">
			<summary><?php esc_html_e( '+ Share children with the other parent\'s household', 'checkmate-checkin' ); ?></summary>
			<?php $form( 'invite_home' ); ?>
				<fieldset class="chkm-fieldset">
					<legend><?php esc_html_e( 'Children to share', 'checkmate-checkin' ); ?></legend>
					<?php foreach ( $kids as $member ) : ?>
						<label class="chkm-check"><input type="checkbox" name="member_ids[]" value="<?php echo esc_attr( (string) $member->id ); ?>" checked> <?php echo esc_html( chkm_person_name( $member->first_name, $member->last_name ) ); ?></label>
					<?php endforeach; ?>
				</fieldset>
				<label><span><?php esc_html_e( 'Their email', 'checkmate-checkin' ); ?></span><input type="email" name="email" inputmode="email" required></label>
				<button type="submit" class="chkm-button"><?php esc_html_e( 'Send invite', 'checkmate-checkin' ); ?></button>
			</form>
		</details>
	<?php endif; ?>
	</section>
	<?php
}
