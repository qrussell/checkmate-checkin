<?php
/**
 * Check out a whole room at once, at the end of a service.
 *
 * From Who's here or the Check out screen, a signed-in staff member who may
 * check people out picks a room (or everyone they can see), reads the list of
 * who is still checked in, ticks that they have all gone, and checks them out
 * in one step. Each check-out is signed "Room check-out by <name>" and the
 * whole step is written to the workspace Log.
 *
 * Children whose family has people who must not pick them up are left out:
 * they are checked out one at a time, with the usual check. A room-limited
 * role sees and closes only its own rooms. Shared stations can't do it: the
 * step needs a person to answer for it.
 *
 * @package CheckMate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the current person may check out a whole room at this activity.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_may_room_checkout( $event ) {
	return is_user_logged_in() && ! chkm_acting_station() && chkm_can_in_event( 'check_out', $event );
}

/**
 * The URL of the room check-out screen.
 *
 * @param object $event   Event row.
 * @param int    $room_id A room, or 0 for everyone the person can see.
 * @return string
 */
function chkm_room_checkout_url( $event, $room_id = 0 ) {
	$args = array( 'chkm_view' => 'endroom' );
	if ( $room_id ) {
		$args['chkm_room'] = (int) $room_id;
	}
	return add_query_arg( $args, chkm_checkin_page_url( $event ) );
}

/**
 * Who a room check-out would close: the open check-ins in a room (or every
 * room the person may see), split into those it may close and those with
 * pickup limits, who must be checked out one at a time.
 *
 * @param object $event   Event row.
 * @param int    $room_id A room, or 0 for all.
 * @return array{rows: object[], held: object[]}
 */
function chkm_room_checkout_rows( $event, $room_id ) {
	$limits = chkm_event_room_limits( $event );
	$rows   = array();
	$held   = array();
	$limit  = array();
	foreach ( chkm_get_open_checkins( $event->id ) as $row ) {
		if ( $limits && ! in_array( (int) $row->room_id, $limits, true ) ) {
			continue;
		}
		if ( $room_id && (int) $row->room_id !== (int) $room_id ) {
			continue;
		}
		$hid = (int) $row->household_id;
		if ( $hid && ! isset( $limit[ $hid ] ) ) {
			$limit[ $hid ] = (bool) chkm_blocked_pickup_names( $hid );
		}
		if ( $hid && $limit[ $hid ] ) {
			$held[] = $row;
		} else {
			$rows[] = $row;
		}
	}
	return array(
		'rows' => $rows,
		'held' => $held,
	);
}

/**
 * The room check-out screen.
 *
 * @param object $event Event row.
 */
function chkm_render_room_checkout( $event ) {
	$rooms  = array();
	$limits = chkm_event_room_limits( $event );
	foreach ( chkm_event_rooms( $event ) as $room ) {
		if ( ! $limits || in_array( (int) $room->id, $limits, true ) ) {
			$rooms[ (int) $room->id ] = $room;
		}
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which room to show.
	$room_id = isset( $_GET['chkm_room'] ) ? absint( $_GET['chkm_room'] ) : 0;
	if ( ! isset( $rooms[ $room_id ] ) ) {
		$room_id = 1 === count( $rooms ) && $limits ? (int) key( $rooms ) : 0;
	}
	$found  = chkm_room_checkout_rows( $event, $room_id );
	$rows   = $found['rows'];
	$counts = chkm_room_counts( chkm_room_checkout_rows( $event, 0 )['rows'] );
	$coded  = (bool) array_filter( wp_list_pluck( $rows, 'pickup_code' ), 'strlen' );
	$title  = $room_id ? $rooms[ $room_id ]->name : ( $rooms && $limits ? __( 'Your rooms', 'checkmate-checkin' ) : __( 'Everyone', 'checkmate-checkin' ) );
	?>
	<div class="chkm-section chkm-room-checkout">
		<p><a href="<?php echo esc_url( chkm_staff_checkout_url( $event ) ); ?>">&larr; <?php esc_html_e( "Back to Who's here", 'checkmate-checkin' ); ?></a></p>
		<h2><?php esc_html_e( 'Check out a whole room', 'checkmate-checkin' ); ?></h2>
		<p class="chkm-note"><?php esc_html_e( 'At the end of a service: check out everyone still checked in, in one step.', 'checkmate-checkin' ); ?></p>
		<?php if ( $rooms ) : ?>
			<p class="chkm-chips">
				<?php if ( count( $rooms ) > 1 || ! $limits ) : ?>
					<a class="chkm-chip"<?php echo $room_id ? '' : ' aria-current="page"'; ?> href="<?php echo esc_url( chkm_room_checkout_url( $event ) ); ?>"><?php echo $limits ? esc_html__( 'All your rooms', 'checkmate-checkin' ) : esc_html__( 'Everyone', 'checkmate-checkin' ); ?></a>
				<?php endif; ?>
				<?php foreach ( $rooms as $room ) : ?>
					<a class="chkm-chip"<?php echo (int) $room->id === $room_id ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( chkm_room_checkout_url( $event, (int) $room->id ) ); ?>"><?php echo esc_html( $room->name . ' ' . (int) ( $counts[ (int) $room->id ] ?? 0 ) ); ?></a>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>
		<?php if ( $found['held'] ) : ?>
			<p class="chkm-alert" role="status">
				<?php
				/* translators: %s: names */
				echo esc_html( sprintf( __( 'Check these out one at a time, because their family has people who must not pick them up: %s.', 'checkmate-checkin' ), implode( ', ', wp_list_pluck( $found['held'], 'member_name' ) ) ) );
				?>
				<a href="<?php echo esc_url( chkm_staff_checkout_list_url( $event ) ); ?>"><?php esc_html_e( 'Check out', 'checkmate-checkin' ); ?></a>
			</p>
		<?php endif; ?>
		<?php if ( ! $rows ) : ?>
			<p><?php esc_html_e( 'Nobody here is still checked in.', 'checkmate-checkin' ); ?></p>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-room-checkout-form">
				<?php chkm_checkin_form_fields( $event, 'chkm_room_checkout' ); ?>
				<input type="hidden" name="room_id" value="<?php echo (int) $room_id; ?>">
				<h3>
					<?php
					/* translators: 1: room or "Everyone", 2: people still checked in */
					echo esc_html( sprintf( _n( '%1$s: %2$d still checked in', '%1$s: %2$d still checked in', count( $rows ), 'checkmate-checkin' ), $title, count( $rows ) ) );
					?>
				</h3>
				<ul class="chkm-room-checkout-list">
					<?php foreach ( $rows as $row ) : ?>
						<li>
							<input type="hidden" name="checkin_ids[]" value="<?php echo (int) $row->id; ?>">
							<?php echo esc_html( $row->member_name ); ?>
							<?php if ( ! $room_id && isset( $rooms[ (int) $row->room_id ] ) ) : ?>
								<span class="chkm-tag chkm-room-tag"><?php echo esc_html( $rooms[ (int) $row->room_id ]->name ); ?></span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
				<label class="chkm-check">
					<input type="checkbox" name="confirm" value="1" required>
					<span><?php echo $coded ? esc_html__( 'Every child listed has left with a parent or an adult allowed to pick them up.', 'checkmate-checkin' ) : esc_html__( 'Everyone listed has left.', 'checkmate-checkin' ); ?></span>
				</label>
				<p><button type="submit" class="chkm-button chkm-button-out">
					<?php
					/* translators: %d: people */
					echo esc_html( sprintf( _n( 'Check out %d person', 'Check out all %d', count( $rows ), 'checkmate-checkin' ), count( $rows ) ) );
					?>
				</button></p>
				<p class="chkm-note"><?php esc_html_e( 'Each check-out is signed with your name and written to the workspace Log.', 'checkmate-checkin' ); ?></p>
			</form>
		<?php endif; ?>
	</div>
	<?php
}

add_action( 'admin_post_chkm_room_checkout', 'chkm_handle_room_checkout' );
/** Form handler: check out everyone listed on the room check-out screen. */
function chkm_handle_room_checkout() {
	$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event().
	$event = chkm_checkin_posted_event( $post );
	if ( ! chkm_may_room_checkout( $event ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$room_id = absint( $post['room_id'] ?? 0 );
	$args    = array( 'chkm_view' => 'endroom' );
	if ( $room_id ) {
		$args['chkm_room'] = $room_id;
	}
	if ( empty( $post['confirm'] ) ) {
		chkm_checkin_fail( $event, __( 'Tick that everyone listed has left.', 'checkmate-checkin' ), array(), $args );
	}
	// Only who the screen showed: someone who arrived since stays checked in.
	$shown = is_array( $post['checkin_ids'] ?? null ) ? array_flip( array_map( 'absint', $post['checkin_ids'] ) ) : array();
	$rows  = array_values(
		array_filter(
			chkm_room_checkout_rows( $event, $room_id )['rows'],
			function ( $row ) use ( $shown ) {
				return isset( $shown[ (int) $row->id ] );
			}
		)
	);
	if ( ! $rows ) {
		chkm_checkin_fail( $event, __( 'Nobody here is still checked in.', 'checkmate-checkin' ), array(), $args );
	}
	$user  = wp_get_current_user();
	$room  = $room_id ? chkm_get_room( $room_id ) : null;
	$names = chkm_check_out(
		$event,
		$rows,
		array(
			'method'    => 'staff',
			'user_id'   => $user->ID,
			/* translators: %s: staff member */
			'signature' => sprintf( __( 'Room check-out by %s', 'checkmate-checkin' ), $user->display_name ),
		)
	);
	if ( $names && ! empty( $event->workspace_id ) ) {
		chkm_log(
			'room_checked_out',
			(int) $event->workspace_id,
			'event',
			(int) $event->id,
			array(
				'activity' => (string) $event->title,
				'room'     => $room ? (string) $room->name : '',
				'people'   => count( $names ),
			)
		);
	}
	chkm_checkout_done( $event, $names, array( 'chkm_view' => 'roster' ) );
}
