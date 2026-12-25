<?php
/**
 * Door check: when a family checks a child in themselves (on their phone, with
 * their family code, the guest form or a self check-in kiosk), a staff
 * member at the room door verifies the child before letting them in.
 *
 * - An activity turns it on with events.door_check (on by default for kids'
 *   activities).
 * - A child a family checks in starts "waiting" (attendance.door_status).
 *   Staff (people and staff stations that run check-in) verify from Who's here,
 *   or by scanning the family's pass, which records who verified, when, and the
 *   room they let the child into. Children staff check in are verified then.
 * - A device remembers which room's door it is at (cookie chkm_door_room), so
 *   staff see at a glance whether a child belongs in this room.
 * - Checking out an unverified child only warns; it is never blocked.
 * - Each parent account chooses how it hears that its child was received
 *   (user meta chkm_received_via): app notification, email, text or off.
 *
 * The functions down to chkm_door_received_text() hold no WordPress state.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** User meta: how a parent wants to hear that a child was received at the door. */
define( 'CHKM_RECEIVED_META', 'chkm_received_via' );

/** Cookie: the room whose door this device is at. */
define( 'CHKM_DOOR_ROOM_COOKIE', 'chkm_door_room' );

/**
 * A new check-in's door status.
 *
 * @param bool   $door_check  The activity checks children at the door.
 * @param string $member_type child or adult.
 * @param bool   $staff       Staff are checking the child in.
 * @return string '' (no door check), waiting or verified.
 */
function chkm_door_new_status( $door_check, $member_type, $staff ) {
	if ( ! $door_check || 'child' !== $member_type ) {
		return '';
	}
	return $staff ? 'verified' : 'waiting';
}

/**
 * Where an open check-in stands, for the staff member at a door.
 *
 * @param object $row       Open check-in (door_status, room_id).
 * @param int    $door_room The room this device is at, 0 for none chosen.
 * @return string other_room (checked in for another room), waiting (needs
 *                verifying), verified, or here (checked in, no door check).
 */
function chkm_door_state( $row, $door_room ) {
	$room = (int) ( $row->room_id ?? 0 );
	if ( $door_room && $room && $room !== (int) $door_room ) {
		return 'other_room';
	}
	$status = (string) ( $row->door_status ?? '' );
	return in_array( $status, array( 'waiting', 'verified' ), true ) ? $status : 'here';
}

/**
 * Ways a parent can hear that a child was received at the door.
 *
 * @param bool $can_text Texts are set up.
 * @return array<string, string> Value => label.
 */
function chkm_received_choices( $can_text ) {
	$out = array(
		'app'   => __( 'App notification', 'checkmate-checkin' ),
		'email' => __( 'Email', 'checkmate-checkin' ),
		'text'  => __( 'Text message', 'checkmate-checkin' ),
		'off'   => __( 'Don\'t tell me', 'checkmate-checkin' ),
	);
	if ( ! $can_text ) {
		unset( $out['text'] );
	}
	return $out;
}

/**
 * Who a "received" message goes to and how, from the parent's choice.
 *
 * @param string $choice   app, email, text or off.
 * @param array  $contact  user_id, email (the account's), phone and prefers
 *                         (the family's contact setting).
 * @return array|null chkm_send_message() recipient, or null to send nothing.
 */
function chkm_received_recipient( $choice, array $contact ) {
	$email = (string) ( $contact['email'] ?? '' );
	$phone = (string) ( $contact['phone'] ?? '' );
	switch ( $choice ) {
		case 'off':
			return null;
		case 'email':
			return '' !== $email ? array( 'email' => $email ) : null;
		case 'text':
			if ( '' !== $phone ) {
				return array(
					'phone'   => $phone,
					'prefers' => 'phone',
					'email'   => $email,
				);
			}
			return '' !== $email ? array( 'email' => $email ) : null;
		default:
			return array(
				'user_id' => (int) ( $contact['user_id'] ?? 0 ),
				'email'   => $email,
				'phone'   => $phone,
				'prefers' => 'phone' === ( $contact['prefers'] ?? '' ) ? 'phone' : 'email',
			);
	}
}

/**
 * The words of a "received" message.
 *
 * @param string   $activity Activity title.
 * @param string[] $names    Name => room name ('' for none).
 * @return array{subject: string, short: string}
 */
function chkm_door_received_text( $activity, array $names ) {
	$parts = array();
	foreach ( $names as $name => $room ) {
		/* translators: 1: child's name, 2: room */
		$parts[] = '' !== (string) $room ? sprintf( __( '%1$s (%2$s)', 'checkmate-checkin' ), $name, $room ) : (string) $name;
	}
	return array(
		/* translators: %s: activity */
		'subject' => sprintf( __( 'Received: %s', 'checkmate-checkin' ), $activity ),
		/* translators: 1: names and rooms, 2: activity */
		'short'   => sprintf( __( '%1$s arrived in class at %2$s. Staff checked them in at the door.', 'checkmate-checkin' ), implode( ', ', $parts ), $activity ),
	);
}

/**
 * The door scan choices of an activity (events.door_check).
 *
 * @return array<int, string> Stored value => label.
 */
function chkm_door_modes() {
	return array(
		0 => __( 'Off: a check-in is all it takes', 'checkmate-checkin' ),
		2 => __( 'Optional: children count as in class at check-in; staff may still scan them at the door, or parents scan the room\'s door QR', 'checkmate-checkin' ),
		1 => __( 'Required: children checked in away from the door wait until staff scan them at the door', 'checkmate-checkin' ),
	);
}

/**
 * A door scan choice as stored: 0 off, 1 required, 2 optional.
 *
 * @param mixed $value Posted or stored value (true counts as required).
 * @return int
 */
function chkm_door_mode_value( $value ) {
	if ( true === $value ) {
		return 1;
	}
	$value = absint( $value );
	return in_array( $value, array( 0, 1, 2 ), true ) ? $value : 0;
}

/**
 * An activity's door scan: off, optional or required.
 *
 * @param object $event Event row.
 * @return string
 */
function chkm_event_door_mode( $event ) {
	if ( empty( $event->checkin_enabled ) ) {
		return 'off';
	}
	$value = chkm_door_mode_value( $event->door_check ?? 0 );
	return 1 === $value ? 'required' : ( 2 === $value ? 'optional' : 'off' );
}

/**
 * Whether an activity checks children at the door (required or optional).
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_event_door_check( $event ) {
	return 'off' !== chkm_event_door_mode( $event );
}

/**
 * Whether children must be scanned at the door before they count as in class.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_door_required( $event ) {
	return 'required' === chkm_event_door_mode( $event );
}

/**
 * Children here now at an activity whom no staff member has verified at the door.
 *
 * @param object $event Event row.
 * @return int
 */
function chkm_door_waiting_count( $event ) {
	if ( ! chkm_door_required( $event ) ) {
		return 0;
	}
	$n = 0;
	foreach ( chkm_get_open_checkins( $event->id ) as $row ) {
		$n += 'waiting' === (string) $row->door_status ? 1 : 0;
	}
	return $n;
}

/**
 * A yellow link to the children waiting for a door check, for staff; nothing
 * when none are waiting.
 *
 * @param object $event Event row.
 * @param string $url   Who's here URL.
 * @return string HTML.
 */
function chkm_door_waiting_link( $event, $url ) {
	$n = chkm_door_waiting_count( $event );
	if ( ! $n ) {
		return '';
	}
	/* translators: %d: children */
	return '<a class="chkm-chip chkm-door-waiting-chip" href="' . esc_url( add_query_arg( 'chkm_wait', 1, $url ) ) . '">' . esc_html( sprintf( _n( '%d to verify at the door', '%d to verify at the door', $n, 'checkmate-checkin' ), $n ) ) . '</a>';
}

/**
 * The person or station verifying a child now.
 *
 * @return array{id: int, name: string}
 */
function chkm_door_actor() {
	$handed = function_exists( 'chkm_handover_actor' ) ? chkm_handover_actor() : null;
	if ( $handed ) {
		return $handed;
	}
	$user = wp_get_current_user();
	if ( $user && $user->exists() ) {
		return array(
			'id'   => (int) $user->ID,
			'name' => (string) $user->display_name,
		);
	}
	$station = function_exists( 'chkm_acting_station' ) ? chkm_acting_station() : null;
	return array(
		'id'   => 0,
		'name' => $station && '' !== (string) $station->label ? (string) $station->label : __( 'Staff station', 'checkmate-checkin' ),
	);
}

/**
 * The room this device is at the door of, when it is one of the activity's rooms.
 *
 * @param object $event Event row.
 * @return object|null Room row.
 */
function chkm_door_room( $event ) {
	$handed = function_exists( 'chkm_handover' ) ? chkm_handover() : null;
	if ( $handed && $handed['r'] && (int) $event->id === $handed['e'] ) {
		// A staff phone handed to a parent keeps the door it was at (includes/handover.php).
		foreach ( chkm_event_rooms( $event ) as $room ) {
			if ( (int) $room->id === $handed['r'] ) {
				return $room;
			}
		}
	}
	$station = function_exists( 'chkm_acting_station' ) ? chkm_acting_station() : null;
	if ( $station && ! empty( $station->door_room_id ) ) {
		// A kiosk set up at a classroom door (see chkm_create_station()).
		$rooms = chkm_event_rooms( $event );
		foreach ( $rooms as $room ) {
			if ( (int) $room->id === (int) $station->door_room_id ) {
				return $room;
			}
		}
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- checked with isset in the expression.
	$id    = isset( $_COOKIE[ CHKM_DOOR_ROOM_COOKIE ] ) ? absint( wp_unslash( $_COOKIE[ CHKM_DOOR_ROOM_COOKIE ] ) ) : 0;
	$rooms = chkm_door_allowed_rooms( $event );
	if ( $id && isset( $rooms[ $id ] ) ) {
		return $rooms[ $id ];
	}
	// Someone kept to a single room is at that room's door unless they say otherwise.
	if ( 1 === count( $rooms ) && chkm_event_room_limits( $event ) ) {
		return reset( $rooms );
	}
	return null;
}

/**
 * The rooms whose door this person may work at: the activity's rooms, or only
 * their own when their role is limited to some rooms.
 *
 * @param object $event Event row.
 * @return array<int, object> Room id => room row.
 */
function chkm_door_allowed_rooms( $event ) {
	$limits = chkm_event_room_limits( $event );
	$rooms  = array();
	foreach ( chkm_event_rooms( $event ) as $room ) {
		if ( chkm_room_limit_allows( $limits, (int) $room->id ) ) {
			$rooms[ (int) $room->id ] = $room;
		}
	}
	return $rooms;
}

/**
 * Whether this person may verify a check-in at the door: anyone who may, unless
 * their role is limited to rooms other than the child's.
 *
 * @param object $event Event row.
 * @param object $row   Open check-in row.
 * @return bool
 */
function chkm_door_may_verify( $event, $row ) {
	return chkm_room_limit_allows( chkm_event_room_limits( $event ), (int) $row->room_id );
}

/**
 * Mark open check-ins as verified at the door, and tell the families.
 *
 * @param object   $event Event row.
 * @param object[] $rows  Open check-in rows of this event.
 * @param int      $room  The room the child was let into (0 for none chosen).
 * @return string[] Names verified now.
 */
function chkm_door_verify( $event, array $rows, $room = 0 ) {
	global $wpdb;
	$open = array();
	foreach ( chkm_get_open_checkins( $event->id ) as $row ) {
		$open[ (int) $row->id ] = $row;
	}
	$actor = chkm_door_actor();
	$now   = current_time( 'mysql', true );
	$done  = array();
	foreach ( $rows as $row ) {
		$row = $open[ (int) $row->id ] ?? null;
		if ( ! $row || 'verified' === (string) $row->door_status || 'child' !== (string) $row->member_type ) {
			continue;
		}
		$into = $room ? (int) $room : (int) $row->room_id;
		$ok   = $wpdb->update(
			chkm_table( 'attendance' ),
			array(
				'door_status'      => 'verified',
				'verified_at'      => $now,
				'verified_by'      => $actor['id'] ? $actor['id'] : null,
				'verified_by_name' => mb_substr( $actor['name'], 0, 191 ),
				'verified_room_id' => $into ? $into : null,
			),
			array( 'id' => (int) $row->id )
		);
		if ( $ok ) {
			$row->door_status      = 'verified';
			$row->verified_room_id = $into;
			$done[]                = $row;
		}
	}
	if ( $done ) {
		chkm_door_notify( $event, $done );
		chkm_log( 'door_verified', (int) $event->workspace_id, 'event', (int) $event->id, array( 'count' => count( $done ) ) );
	}
	return wp_list_pluck( $done, 'member_name' );
}

/**
 * Tell each parent account of the families whose children were received, the
 * way each one chose.
 *
 * @param object   $event Event row.
 * @param object[] $rows  Check-ins just verified.
 */
function chkm_door_notify( $event, array $rows ) {
	$rooms = array();
	foreach ( chkm_event_rooms( $event ) as $room ) {
		$rooms[ (int) $room->id ] = (string) $room->name;
	}
	$by_home = array();
	foreach ( $rows as $row ) {
		if ( ! empty( $row->household_id ) ) {
			$by_home[ (int) $row->household_id ][ (string) $row->member_name ] = $rooms[ (int) $row->verified_room_id ] ?? '';
		}
	}
	foreach ( $by_home as $hid => $names ) {
		$household = chkm_get_household( $hid );
		if ( ! $household ) {
			continue;
		}
		$text = chkm_door_received_text( $event->title, $names );
		$tos  = array();
		foreach ( chkm_household_user_ids( $hid ) as $user_id ) {
			if ( get_current_user_id() === (int) $user_id ) {
				continue; // A parent who confirmed at the door (or staff who are the parent) already knows.
			}
			$user = get_userdata( $user_id );
			$to   = $user ? chkm_received_recipient(
				chkm_received_choice( $user_id ),
				array(
					'user_id' => $user_id,
					'email'   => (string) $user->user_email,
					'phone'   => (string) $household->phone,
					'prefers' => (string) $household->contact_method,
				)
			) : null;
			if ( $to ) {
				$tos[] = $to;
			}
		}
		if ( ! $tos ) {
			continue;
		}
		// Kept in the family's conversation (once, not per account), so they can reply.
		$conversation = chkm_conversation_note_received(
			$event,
			array_values(
				array_filter(
					$rows,
					function ( $row ) use ( $hid ) {
						return (int) $row->household_id === (int) $hid;
					}
				)
			),
			$text['short']
		);
		$url          = $conversation ? chkm_conversation_url( $conversation ) : chkm_app_url();
		foreach ( $tos as $to ) {
			chkm_send_message(
				$to,
				array(
					'subject'      => $text['subject'],
					'short'        => $text['short'],
					'text'         => $conversation ? $text['short'] . ' ' . chkm_conversation_reply_line( $url ) : '',
					'body'         => $conversation ? $text['short'] . "\n\n" . chkm_conversation_reply_line( $url ) : '',
					'url'          => $url,
					'tag'          => 'chkm-received-' . (int) $event->id,
					'workspace_id' => (int) $event->workspace_id,
					'event_id'     => (int) $event->id,
					'org_id'       => chkm_mail_org_for_event( $event ),
				)
			);
		}
	}
}

/**
 * A parent's choice for "received" messages.
 *
 * @param int $user_id User id.
 * @return string app, email, text or off.
 */
function chkm_received_choice( $user_id ) {
	$choice = (string) get_user_meta( (int) $user_id, CHKM_RECEIVED_META, true );
	if ( 'text' === $choice && ! chkm_can_send_texts() ) {
		return 'app';
	}
	return isset( chkm_received_choices( true )[ $choice ] ) ? $choice : 'app';
}

/**
 * Turn the door check on for activities that already hand out pickup codes,
 * once, when a site updates to the version that adds it.
 */
function chkm_door_check_upgrade() {
	global $wpdb;
	if ( (int) get_option( 'chkm_db_version' ) >= 15 ) {
		return;
	}
	$table = chkm_table( 'events' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
	$wpdb->query( "UPDATE {$table} SET door_check = 1 WHERE secure_checkout = 1" );
}

add_action( 'admin_post_chkm_door_verify', 'chkm_handle_door_verify' );
add_action( 'admin_post_nopriv_chkm_door_verify', 'chkm_handle_door_verify' );
/** Form handler: staff verify children at the door. */
function chkm_handle_door_verify() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event() for signed-in people.
	$post  = wp_unslash( $_POST );
	$event = chkm_checkin_posted_event( $post );
	$back  = chkm_door_back_args( $post );
	if ( ! chkm_is_attendant( $event ) ) {
		chkm_checkin_fail( $event, __( 'Only staff can verify children at the door.', 'checkmate-checkin' ), array(), $back );
	}
	$ids  = isset( $post['checkin_ids'] ) && is_array( $post['checkin_ids'] ) ? array_map( 'absint', $post['checkin_ids'] ) : array();
	$rows = array();
	foreach ( chkm_get_open_checkins( $event->id ) as $row ) {
		if ( in_array( (int) $row->id, $ids, true ) && chkm_door_may_verify( $event, $row ) ) {
			$rows[] = $row;
		}
	}
	$room  = chkm_door_room( $event );
	$names = chkm_door_verify( $event, $rows, $room ? (int) $room->id : 0 );
	if ( isset( $back['chkm_s'] ) ) {
		// A door code is used up once everyone it stood for is in: back to the staff buttons, ready to scan the next family.
		$session = chkm_checkin_session_get( $event, $back['chkm_s'] );
		if ( $session && 'door' === $session['kind'] && ! chkm_checkin_session_scope( $event, $session ) ) {
			chkm_checkin_session_end( $session['token'] );
			$back = array();
		}
	}
	chkm_checkin_redirect( $event, $back + array( 'chkm_door_ok' => count( $names ) ) );
}

add_action( 'admin_post_chkm_door_room', 'chkm_handle_door_room' );
add_action( 'admin_post_nopriv_chkm_door_room', 'chkm_handle_door_room' );
/** Form handler: staff say which room's door this device is at. */
function chkm_handle_door_room() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event() for signed-in people.
	$post  = wp_unslash( $_POST );
	$event = chkm_checkin_posted_event( $post );
	$room  = absint( $post['room_id'] ?? 0 );
	$ok    = isset( chkm_door_allowed_rooms( $event )[ $room ] );
	if ( chkm_is_attendant( $event ) ) {
		setcookie( CHKM_DOOR_ROOM_COOKIE, $ok ? (string) $room : '', $ok ? time() + 180 * DAY_IN_SECONDS : time() - HOUR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
	}
	chkm_checkin_redirect( $event, chkm_door_back_args( $post ) );
}

/**
 * Where a door form goes back to: Who's here (optionally only those waiting)
 * or the family's screen after a scan.
 *
 * @param array $post Submitted values.
 * @return array Query args.
 */
function chkm_door_back_args( array $post ) {
	$session = isset( $post['session'] ) && is_scalar( $post['session'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $post['session'] ) : '';
	if ( '' !== $session ) {
		return array( 'chkm_s' => $session );
	}
	$args = array( 'chkm_view' => 'roster' );
	if ( ! empty( $post['waiting'] ) ) {
		$args['chkm_wait'] = 1;
	}
	return $args;
}

add_action( 'admin_post_chkm_received_via', 'chkm_handle_received_via' );
/** Form handler: a parent chooses how to hear that a child was received. */
function chkm_handle_received_via() {
	check_admin_referer( 'chkm_received_via' );
	$choice = sanitize_key( wp_unslash( $_POST['received_via'] ?? '' ) );
	if ( isset( chkm_received_choices( chkm_can_send_texts() )[ $choice ] ) ) {
		update_user_meta( get_current_user_id(), CHKM_RECEIVED_META, $choice );
	}
	wp_safe_redirect(
		chkm_app_url(
			array(
				's'     => 'notifications',
				'saved' => 'received',
			)
		)
	);
	exit;
}

/**
 * For a parent on the Notifications screen: how to hear that a child was
 * received at the door.
 */
function chkm_render_received_choice() {
	$user_id = get_current_user_id();
	if ( ! $user_id || ! chkm_get_household_for_user( $user_id ) ) {
		return;
	}
	$current = chkm_received_choice( $user_id );
	?>
	<section class="chkm-panel" id="chkm-received">
		<h2><?php esc_html_e( 'Received at the door', 'checkmate-checkin' ); ?></h2>
		<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only. ?>
		<?php if ( isset( $_GET['saved'] ) && 'received' === $_GET['saved'] ) : ?>
			<p class="chkm-ok" role="status"><?php esc_html_e( 'Saved.', 'checkmate-checkin' ); ?></p>
			<?php if ( 'app' === $current && function_exists( 'chkm_push_devices' ) && ! chkm_push_devices( $user_id ) ) : ?>
				<p class="chkm-warning" role="status"><?php esc_html_e( 'None of your phones has notifications on yet, so these come by your family\'s email or text setting until one does. Turn notifications on above.', 'checkmate-checkin' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
		<p><?php esc_html_e( 'When you check your children in on your phone, staff check them in again at the classroom door. Tell me they arrived by:', 'checkmate-checkin' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form" data-chkm-push-pref>
			<input type="hidden" name="action" value="chkm_received_via">
			<?php wp_nonce_field( 'chkm_received_via' ); ?>
			<div class="chkm-received-choices" role="radiogroup" aria-label="<?php esc_attr_e( 'Received at the door', 'checkmate-checkin' ); ?>">
				<?php foreach ( chkm_received_choices( chkm_can_send_texts() ) as $value => $label ) : ?>
					<label class="chkm-choice"><input type="radio" name="received_via" value="<?php echo esc_attr( $value ); ?>" <?php checked( $current, $value ); ?>>
						<span><?php echo esc_html( $label ); ?>
							<?php if ( 'app' === $value ) : ?>
								<small><?php esc_html_e( 'When this phone has notifications off, it comes by your family\'s email or text setting.', 'checkmate-checkin' ); ?></small>
							<?php endif; ?>
						</span></label>
				<?php endforeach; ?>
			</div>
			<div class="chkm-push-pref-note chkm-warning" data-push-pref-note role="status" hidden>
				<p data-push-pref-text></p>
				<p class="chkm-push-buttons">
					<button type="button" class="chkm-button" data-push-pref-on hidden><?php esc_html_e( 'Turn on notifications', 'checkmate-checkin' ); ?></button>
					<a class="chkm-button" data-push-pref-install hidden href="<?php echo esc_url( chkm_app_url( array( 'install' => '1' ) ) ); ?>"><?php esc_html_e( 'How to add the app', 'checkmate-checkin' ); ?></a>
					<button type="button" class="chkm-button chkm-button-secondary" data-push-pref-anyway><?php esc_html_e( 'Save anyway', 'checkmate-checkin' ); ?></button>
				</p>
			</div>
			<button type="submit" class="chkm-button"><?php esc_html_e( 'Save', 'checkmate-checkin' ); ?></button>
		</form>
	</section>
	<?php
}

/**
 * The door status tag of an open check-in, for staff.
 *
 * @param object $row       Open check-in.
 * @param int    $door_room The room this device is at, 0 for none.
 * @param array  $rooms     Room id => room row.
 * @param bool   $optional  The activity's door scan is optional.
 */
function chkm_render_door_tag( $row, $door_room, array $rooms, $optional = false ) {
	$state = chkm_door_state( $row, $door_room );
	$room  = isset( $rooms[ (int) $row->room_id ] ) ? $rooms[ (int) $row->room_id ]->name : '';
	if ( 'other_room' === $state ) {
		/* translators: %s: room */
		echo '<span class="chkm-tag chkm-door-tag chkm-door-other">' . esc_html( sprintf( __( 'Checked in for %s', 'checkmate-checkin' ), $room ) ) . '</span>';
	} elseif ( 'waiting' === $state && $optional ) {
		echo '<span class="chkm-tag chkm-door-tag">' . esc_html__( 'Not scanned at the door (optional)', 'checkmate-checkin' ) . '</span>';
	} elseif ( 'waiting' === $state ) {
		echo '<span class="chkm-tag chkm-door-tag chkm-door-waiting">' . esc_html__( 'Not verified at the door yet', 'checkmate-checkin' ) . '</span>';
	} elseif ( 'verified' === $state ) {
		$time = '';
		if ( ! empty( $row->verified_at ) ) {
			$at   = new DateTime( $row->verified_at, new DateTimeZone( 'UTC' ) );
			$time = wp_date( get_option( 'time_format' ), $at->getTimestamp(), chkm_site_timezone() );
		}
		$by = (string) ( $row->verified_by_name ?? '' );
		/* translators: 1: staff name, 2: time */
		$label = '' !== $by ? sprintf( __( 'Verified by %1$s at %2$s', 'checkmate-checkin' ), $by, $time ) : __( 'Verified', 'checkmate-checkin' );
		echo '<span class="chkm-tag chkm-door-tag chkm-door-ok">' . esc_html( $label ) . '</span>';
	}
}

/**
 * "I'm at the door of": choose the room this device checks children into.
 *
 * @param object $event     Event row.
 * @param array  $rooms     Room id => room row.
 * @param int    $door_room Chosen room, 0 for none.
 * @param array  $back      Hidden fields for the way back (session, waiting).
 */
function chkm_render_door_room_picker( $event, array $rooms, $door_room, array $back = array() ) {
	$rooms = array_intersect_key( $rooms, chkm_door_allowed_rooms( $event ) );
	if ( ! $rooms ) {
		return;
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-inline chkm-door-room">
		<?php chkm_checkin_form_fields( $event, 'chkm_door_room' ); ?>
		<?php foreach ( $back as $name => $value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>">
		<?php endforeach; ?>
		<label><span><?php esc_html_e( 'I\'m at the door of', 'checkmate-checkin' ); ?></span>
			<select name="room_id" onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit();">
				<option value="0"><?php esc_html_e( 'Any room', 'checkmate-checkin' ); ?></option>
				<?php foreach ( $rooms as $room ) : ?>
					<option value="<?php echo esc_attr( (string) $room->id ); ?>" <?php selected( (int) $door_room, (int) $room->id ); ?>><?php echo esc_html( $room->name ); ?></option>
				<?php endforeach; ?>
			</select></label>
		<noscript><button type="submit" class="chkm-button chkm-button-secondary"><?php esc_html_e( 'Set', 'checkmate-checkin' ); ?></button></noscript>
	</form>
	<?php
}

/**
 * How many were just verified, after a Verify button.
 */
function chkm_render_door_done_notice() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$n = isset( $_GET['chkm_door_ok'] ) ? absint( wp_unslash( $_GET['chkm_door_ok'] ) ) : -1;
	if ( $n < 0 ) {
		return;
	}
	echo '<p class="chkm-ok chkm-door-done" role="status">' . esc_html(
		$n
			/* translators: %d: children */
			? sprintf( _n( '%d child verified at the door.', '%d children verified at the door.', $n, 'checkmate-checkin' ), $n )
			: __( 'Nothing changed: they were already verified.', 'checkmate-checkin' )
	) . '</p>';
}

/**
 * After staff scan a family's pass or pickup code: a large status for each of
 * the family's children (OK to enter this room, checked in for another room,
 * not checked in), and one button to verify them all.
 *
 * @param object $event   Event row.
 * @param array  $session Code session (token).
 * @param array  $scope   chkm_checkin_session_scope() result.
 */
function chkm_render_door_panel( $event, array $session, array $scope ) {
	if ( ! chkm_event_door_check( $event ) || ! chkm_is_attendant( $event ) ) {
		return;
	}
	$rooms = array();
	foreach ( chkm_event_rooms( $event ) as $room ) {
		$rooms[ (int) $room->id ] = $room;
	}
	$door  = chkm_door_room( $event );
	$door  = $door ? (int) $door->id : 0;
	$items = array();
	foreach ( $scope['open'] as $row ) {
		if ( 'child' === (string) $row->member_type ) {
			$items[] = array(
				'name'  => (string) $row->member_name,
				'row'   => $row,
				'state' => chkm_door_state( $row, $door ),
			);
		}
	}
	foreach ( $scope['people'] as $key => $person ) {
		if ( 'child' === ( $person['member_type'] ?? '' ) && ! isset( $scope['open'][ $key ] ) ) {
			$items[] = array(
				'name'  => chkm_person_name( $person['first_name'], $person['last_name'] ?? '' ),
				'row'   => null,
				'state' => 'not_here',
			);
		}
	}
	if ( ! $items ) {
		return;
	}
	$to_verify = array();
	foreach ( $items as $item ) {
		if ( ( 'waiting' === $item['state'] || 'here' === $item['state'] ) && chkm_door_may_verify( $event, $item['row'] ) ) {
			$to_verify[] = (int) $item['row']->id;
		}
	}
	$door_name = $door && isset( $rooms[ $door ] ) ? $rooms[ $door ]->name : '';
	?>
	<section class="chkm-section chkm-door-panel" aria-labelledby="chkm-door-h">
		<h2 id="chkm-door-h"><?php esc_html_e( 'At the door', 'checkmate-checkin' ); ?></h2>
		<?php chkm_render_door_done_notice(); ?>
		<?php chkm_render_door_room_picker( $event, $rooms, $door, array( 'session' => $session['token'] ) ); ?>
		<ul class="chkm-door-list">
			<?php foreach ( $items as $item ) : ?>
				<?php
				$row  = $item['row'];
				$room = $row && isset( $rooms[ (int) $row->room_id ] ) ? $rooms[ (int) $row->room_id ]->name : '';
				switch ( $item['state'] ) {
					case 'not_here':
						$class = 'chkm-door-no';
						$head  = __( 'Not checked in', 'checkmate-checkin' );
						$line  = __( 'Do not let them in until they are checked in.', 'checkmate-checkin' );
						break;
					case 'other_room':
						$class = 'chkm-door-other';
						/* translators: %s: room */
						$head = sprintf( __( 'Checked in for %s', 'checkmate-checkin' ), $room );
						/* translators: %s: room */
						$line = '' !== $door_name ? sprintf( __( 'Not this room (%s).', 'checkmate-checkin' ), $door_name ) : '';
						break;
					case 'verified':
						$class = 'chkm-door-ok';
						$head  = '' !== $room ? sprintf( /* translators: %s: room */ __( 'OK to enter %s', 'checkmate-checkin' ), $room ) : __( 'OK to enter', 'checkmate-checkin' );
						/* translators: %s: staff name */
						$line = sprintf( __( 'Already verified by %s.', 'checkmate-checkin' ), (string) $row->verified_by_name );
						break;
					default:
						$class = 'chkm-door-ok';
						$head  = '' !== $room ? sprintf( /* translators: %s: room */ __( 'OK to enter %s', 'checkmate-checkin' ), $room ) : __( 'OK to enter', 'checkmate-checkin' );
						$line  = 'waiting' === $item['state'] ? __( 'Checked in by the family. Tap Verify when they go in.', 'checkmate-checkin' ) : __( 'Checked in.', 'checkmate-checkin' );
				}
				?>
				<li class="chkm-door-item <?php echo esc_attr( $class ); ?>">
					<strong class="chkm-door-name"><?php echo esc_html( $item['name'] ); ?></strong>
					<span class="chkm-door-head"><?php echo esc_html( $head ); ?></span>
					<?php if ( '' !== $line ) : ?>
						<span class="chkm-door-line"><?php echo esc_html( $line ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( $to_verify ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
				<?php chkm_checkin_form_fields( $event, 'chkm_door_verify' ); ?>
				<input type="hidden" name="session" value="<?php echo esc_attr( $session['token'] ); ?>">
				<?php foreach ( $to_verify as $id ) : ?>
					<input type="hidden" name="checkin_ids[]" value="<?php echo esc_attr( (string) $id ); ?>">
				<?php endforeach; ?>
				<button type="submit" class="chkm-button chkm-button-big chkm-door-verify">
					<?php
					echo esc_html(
						1 === count( $to_verify )
							? __( 'Verify and let in', 'checkmate-checkin' )
							/* translators: %d: children */
							: sprintf( __( 'Verify all %d and let in', 'checkmate-checkin' ), count( $to_verify ) )
					);
					?>
				</button>
			</form>
		<?php endif; ?>
	</section>
	<?php
}

/**
 * A one-time door code for children a family just checked in on their own
 * phone: its QR code is what staff scan at the classroom door. It differs
 * from the activity's QR code (which only opens the check-in page), works
 * only for these check-ins while they wait, and stops working once they are
 * all received or after a few hours.
 *
 * @param object $event Event row.
 * @param int[]  $ids   Attendance ids of the check-ins.
 * @return string The code, e.g. DOOR-7KQ2M9XP4A.
 */
function chkm_door_token_create( $event, array $ids ) {
	$code = 'DOOR-' . strtoupper( wp_generate_password( 10, false, false ) );
	set_transient(
		'chkm_door_' . md5( $code ),
		array(
			'e'   => (int) $event->id,
			'ids' => array_values( array_map( 'intval', $ids ) ),
		),
		6 * HOUR_IN_SECONDS
	);
	return $code;
}

/**
 * The check-ins a door code stands for, when it is a live code of this activity.
 *
 * @param string $code  Scanned or typed code.
 * @param object $event Event row.
 * @return int[]|null
 */
function chkm_door_token_ids( $code, $event ) {
	$code = strtoupper( trim( (string) $code ) );
	if ( 1 !== preg_match( '/^DOOR-[A-Z0-9]{10}$/', $code ) ) {
		return null;
	}
	$data = get_transient( 'chkm_door_' . md5( $code ) );
	if ( ! is_array( $data ) || (int) ( $data['e'] ?? 0 ) !== (int) $event->id ) {
		return null;
	}
	return array_map( 'intval', (array) ( $data['ids'] ?? array() ) );
}

/**
 * Forget a door code once it has done its job.
 *
 * @param string $code Door code.
 */
function chkm_door_token_spend( $code ) {
	delete_transient( 'chkm_door_' . md5( strtoupper( trim( (string) $code ) ) ) );
}
