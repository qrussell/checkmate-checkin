<?php
/**
 * Permission slips: an activity's slip text that a parent signs on their
 * phone, typing their name, before a child checks in to it the first time.
 *
 * - A slip covers one child for one activity, for as long as the text stays
 *   the same: changing the text asks for it to be signed again.
 * - Each signature is kept in the slips table (who signed, for whom, when, a
 *   hash of the text they agreed to). Each check-in records how it stood:
 *   signed (just now), on_file (signed before) or staff (a staff member checked
 *   the child in without it, after a paper slip or a call).
 * - Only children need one; adults checking themselves in never do.
 *
 * The functions down to chkm_slip_needed_for() hold no WordPress state.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A sample permission slip an organizer can start from.
 *
 * @return string
 */
function chkm_sample_slip_text() {
	return __( 'I give permission for my child to take part in this activity, including the trip to the park. In an emergency, staff may seek medical treatment for my child.', 'checkmate-checkin' );
}

/**
 * An activity's slip text.
 *
 * @param object $event Event row.
 * @return string '' when the activity has no slip.
 */
function chkm_event_slip( $event ) {
	return trim( (string) ( $event->slip_text ?? '' ) );
}

/**
 * The hash a signature is kept with, so a changed text is signed again.
 * Spaces and line endings do not count as a change.
 *
 * @param string $text Slip text.
 * @return string 40 hex characters.
 */
function chkm_slip_hash( $text ) {
	return sha1( trim( preg_replace( '/\s+/', ' ', (string) $text ) ) );
}

/**
 * Which people of a check-in still need a slip signed.
 *
 * @param array $people    People checking in (member_type, member_id).
 * @param int[] $signed_ids Member ids with a slip on file for this text.
 * @return int[] Indexes into $people.
 */
function chkm_slip_needed_for( array $people, array $signed_ids ) {
	$need = array();
	foreach ( $people as $i => $person ) {
		if ( 'child' !== ( $person['member_type'] ?? '' ) ) {
			continue;
		}
		$id = (int) ( $person['member_id'] ?? 0 );
		if ( ! $id || ! in_array( $id, $signed_ids, true ) ) {
			$need[] = $i;
		}
	}
	return $need;
}

/**
 * Members with a slip on file for an activity's current text.
 *
 * @param object $event Event row.
 * @param int[]  $ids   Member ids to look up.
 * @return int[]
 */
function chkm_slip_signed_member_ids( $event, array $ids ) {
	global $wpdb;
	$ids  = array_values( array_filter( array_map( 'absint', $ids ) ) );
	$text = chkm_event_slip( $event );
	if ( ! $ids || '' === $text ) {
		return array();
	}
	$table = chkm_table( 'slips' );
	$args  = array_merge( array( (int) $event->id, chkm_slip_hash( $text ) ), $ids );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$rows = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT member_id FROM {$table} WHERE event_id = %d AND text_hash = %s AND member_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $args ) );
	return array_map( 'intval', (array) $rows );
}

/**
 * The newest signature on file for each member, for Who's here.
 *
 * @param object $event Event row.
 * @param int[]  $ids   Member ids.
 * @return array<int, object> Member id => slips row.
 */
function chkm_slip_signatures( $event, array $ids ) {
	global $wpdb;
	$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
	if ( ! $ids ) {
		return array();
	}
	$table = chkm_table( 'slips' );
	$args  = array_merge( array( (int) $event->id ), $ids );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND member_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY id', $args ) );
	$out  = array();
	foreach ( (array) $rows as $row ) {
		$out[ (int) $row->member_id ] = $row;
	}
	return $out;
}

/**
 * Keep a signature.
 *
 * @param object $event  Event row.
 * @param array  $person Person signed for (member_id, household_id, name or first/last name).
 * @param string $signer Name typed by the person signing.
 * @return int|false Row id.
 */
function chkm_record_slip( $event, array $person, $signer ) {
	global $wpdb;
	$name = isset( $person['name'] ) ? (string) $person['name'] : chkm_person_name( (string) ( $person['first_name'] ?? '' ), (string) ( $person['last_name'] ?? '' ) );
	$ip   = chkm_client_ip();
	$ok   = $wpdb->insert(
		chkm_table( 'slips' ),
		array(
			'event_id'       => (int) $event->id,
			'workspace_id'   => (int) ( $event->workspace_id ?? 0 ),
			'member_id'      => ! empty( $person['member_id'] ) ? (int) $person['member_id'] : null,
			'household_id'   => ! empty( $person['household_id'] ) ? (int) $person['household_id'] : null,
			'member_name'    => mb_substr( $name, 0, 201 ),
			'signer_name'    => mb_substr( (string) $signer, 0, 191 ),
			'signer_user_id' => get_current_user_id() ? get_current_user_id() : null,
			'text_hash'      => chkm_slip_hash( chkm_event_slip( $event ) ),
			'ip'             => substr( $ip, 0, 45 ),
			'signed_at'      => current_time( 'mysql', true ),
		)
	);
	return $ok ? (int) $wpdb->insert_id : false;
}

/**
 * The error that stops a check-in whose slip is not signed, before anything is saved.
 *
 * @param object $event Event row.
 * @param array  $post  Posted values (unslashed).
 * @return string '' when it may go on.
 */
function chkm_slip_error( $event, array $post ) {
	if ( ! empty( $post['slip_staff'] ) && chkm_screening_staff( $event ) ) {
		return '';
	}
	if ( empty( $post['slip_agree'] ) ) {
		return __( 'Please read the permission slip and tick that you agree, or ask a staff member.', 'checkmate-checkin' );
	}
	if ( mb_strlen( trim( sanitize_text_field( (string) ( $post['slip_name'] ?? '' ) ) ) ) < 2 ) {
		return __( 'Type your full name to sign the permission slip.', 'checkmate-checkin' );
	}
	return '';
}

/**
 * Check the slip posted with a check-in and keep new signatures. Stops the
 * request with a message when a child still needs one.
 *
 * @param object $event  Event row.
 * @param array  $post   Posted values (unslashed).
 * @param array  $people People checking in.
 * @param array  $args   Query args for the page shown on failure.
 * @return array $people with 'slip' set on each child.
 */
function chkm_checkin_slip( $event, array $post, array $people, array $args = array() ) {
	if ( '' === chkm_event_slip( $event ) ) {
		return $people;
	}
	$ids = array();
	foreach ( $people as $person ) {
		$ids[] = (int) ( $person['member_id'] ?? 0 );
	}
	$signed = chkm_slip_signed_member_ids( $event, $ids );
	$need   = chkm_slip_needed_for( $people, $signed );
	foreach ( $people as $i => $person ) {
		if ( 'child' === ( $person['member_type'] ?? '' ) && ! in_array( $i, $need, true ) ) {
			$people[ $i ]['slip'] = 'on_file';
		}
	}
	if ( ! $need ) {
		return $people;
	}
	$error = chkm_slip_error( $event, $post );
	if ( '' !== $error ) {
		chkm_checkin_fail( $event, $error, $post, $args );
	}
	$by_staff = empty( $post['slip_agree'] ) && ! empty( $post['slip_staff'] );
	$signer   = mb_substr( trim( sanitize_text_field( (string) ( $post['slip_name'] ?? '' ) ) ), 0, 191 );
	foreach ( $need as $i ) {
		if ( $by_staff ) {
			$people[ $i ]['slip'] = 'staff';
			continue;
		}
		chkm_record_slip( $event, $people[ $i ], $signer );
		$people[ $i ]['slip'] = 'signed';
	}
	if ( $by_staff ) {
		chkm_log( 'slip_waived', (int) ( $event->workspace_id ?? 0 ), 'event', (int) $event->id, array( 'people' => count( $need ) ) );
	}
	return $people;
}

/**
 * Children of a household-code list who are not here yet, for the slip on its form.
 *
 * @param array $people People listed (first_name, last_name, member_type, member_id).
 * @param array $open   Open check-ins, keyed like $people.
 * @return array|null Member id => name; null when one has no member record (asked every time).
 */
function chkm_slip_children( array $people, array $open ) {
	$out = array();
	foreach ( $people as $key => $person ) {
		if ( 'child' !== ( $person['member_type'] ?? '' ) || isset( $open[ $key ] ) ) {
			continue;
		}
		if ( empty( $person['member_id'] ) ) {
			return null;
		}
		$out[ (int) $person['member_id'] ] = chkm_person_name( (string) $person['first_name'], (string) $person['last_name'] );
	}
	return $out;
}

/**
 * The slip on a check-in form.
 *
 * @param object     $event    Event row.
 * @param array      $old      Values typed before an error.
 * @param array|null $children Children who could check in (member id => name), or null when they are typed in
 *                             (always new, so always asked). Nothing is shown for an empty list.
 * @param string     $signer   Name to start the signature with.
 */
function chkm_render_permission_slip( $event, array $old = array(), $children = null, $signer = '' ) {
	$text = chkm_event_slip( $event );
	if ( '' === $text || ( is_array( $children ) && ! $children ) ) {
		return;
	}
	$on_file = array();
	if ( is_array( $children ) ) {
		$signed = chkm_slip_signed_member_ids( $event, array_keys( $children ) );
		foreach ( $children as $id => $name ) {
			if ( in_array( (int) $id, $signed, true ) ) {
				$on_file[] = $name;
			}
		}
		if ( count( $on_file ) === count( $children ) ) {
			?>
			<p class="chkm-slip-on-file">
				<?php
				/* translators: %s: children's names */
				echo esc_html( sprintf( __( 'Permission slip on file for %s.', 'checkmate-checkin' ), implode( ', ', $on_file ) ) );
				?>
			</p>
			<?php
			return;
		}
	}
	$name = isset( $old['slip_name'] ) && is_scalar( $old['slip_name'] ) ? (string) $old['slip_name'] : $signer;
	?>
	<fieldset class="chkm-fieldset chkm-slip">
		<legend><?php esc_html_e( 'Permission slip', 'checkmate-checkin' ); ?></legend>
		<div class="chkm-slip-text" tabindex="0"><?php echo wp_kses_post( wpautop( esc_html( $text ) ) ); ?></div>
		<?php if ( $on_file ) : ?>
			<p class="chkm-note">
				<?php
				/* translators: %s: children's names */
				echo esc_html( sprintf( __( 'Already signed for %s. Sign below for the others.', 'checkmate-checkin' ), implode( ', ', $on_file ) ) );
				?>
			</p>
		<?php endif; ?>
		<label class="chkm-check"><input type="checkbox" name="slip_agree" value="1" <?php checked( ! empty( $old['slip_agree'] ) ); ?>> <?php esc_html_e( 'I am the parent or guardian and I agree, for the children I am checking in.', 'checkmate-checkin' ); ?></label>
		<label><span><?php esc_html_e( 'Type your full name to sign', 'checkmate-checkin' ); ?></span>
			<input type="text" name="slip_name" autocomplete="name" maxlength="191" value="<?php echo esc_attr( $name ); ?>"></label>
		<?php if ( chkm_screening_staff( $event ) ) : ?>
			<label class="chkm-check chkm-screening-override"><input type="checkbox" name="slip_staff" value="1"> <?php esc_html_e( 'Staff: check in without it (we have a paper slip, or a parent gave permission another way)', 'checkmate-checkin' ); ?></label>
		<?php endif; ?>
	</fieldset>
	<?php
}

/**
 * How a check-in's slip stood, for Who's here.
 *
 * @param object      $row       Attendance row.
 * @param object|null $signature Newest slips row for the child, if any.
 * @return array{text: string, missing: bool} text '' when the activity asks for no slip.
 */
function chkm_slip_label( $row, $signature = null ) {
	switch ( (string) ( $row->slip ?? '' ) ) {
		case 'signed':
		case 'on_file':
			return array(
				'text'    => $signature
					/* translators: 1: name of the person who signed, 2: date */
					? sprintf( __( 'Permission slip signed by %1$s, %2$s', 'checkmate-checkin' ), $signature->signer_name, wp_date( get_option( 'date_format' ), strtotime( $signature->signed_at . ' UTC' ) ) )
					: __( 'Permission slip signed', 'checkmate-checkin' ),
				'missing' => false,
			);
		case 'staff':
			return array(
				'text'    => __( 'Permission slip: checked in by staff without one', 'checkmate-checkin' ),
				'missing' => false,
			);
	}
	return array(
		'text'    => __( 'No permission slip', 'checkmate-checkin' ),
		'missing' => true,
	);
}
