<?php
/**
 * Room door QR codes: a poster at each classroom door that parents scan to
 * say "my children are in class", where an activity's door scan is
 * Optional and no staff member is free to scan the family's pass.
 *
 * - The QR is an app address with the room id and a key made from the site's
 *   salts (chkm_room_door_key()), so it can't be made up from the room id.
 * - Only a signed-in parent (or pickup person) of the family can confirm, and
 *   only children checked in today to an open activity of the room's
 *   workspace whose door scan is Optional. Where it is Required, staff still
 *   scan at the door.
 * - The check-in is marked verified at the door in that room, by the parent
 *   (chkm_door_verify()), and the family's other accounts get the usual
 *   "received" message.
 *
 * @package CheckMate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The key in a room's door QR.
 *
 * @param int $room_id Room id.
 * @return string 12 hex characters.
 */
function chkm_room_door_key( $room_id ) {
	return substr( hash_hmac( 'sha256', 'chkm-room-door:' . absint( $room_id ), wp_salt( 'auth' ) ), 0, 12 );
}

/**
 * The address a room's door QR opens.
 *
 * @param object $room Room row.
 * @return string
 */
function chkm_room_door_url( $room ) {
	return chkm_app_url(
		array(
			's'    => 'door',
			'room' => (int) $room->id,
			'k'    => chkm_room_door_key( (int) $room->id ),
		)
	);
}

/**
 * The room a door QR names, when its key is right.
 *
 * @param mixed $room_id Room id from the address.
 * @param mixed $key     Key from the address.
 * @return object|null Room row.
 */
function chkm_room_from_door_qr( $room_id, $key ) {
	$room_id = absint( $room_id );
	if ( ! $room_id || ! is_string( $key ) || ! hash_equals( chkm_room_door_key( $room_id ), $key ) ) {
		return null;
	}
	return chkm_get_room( $room_id );
}

/**
 * Today's check-ins of the signed-in person's families that a parent may
 * confirm at this room's door: children checked in to this room (or to no
 * room) and not yet in class, at open
 * activities of the room's workspace whose door scan is Optional.
 *
 * @param object $room    Room row.
 * @param int    $user_id User id.
 * @return array<int, array{event: object, rows: object[]}> By event id.
 */
function chkm_parent_door_rows( $room, $user_id ) {
	$homes = array();
	foreach ( chkm_get_households_for_user( (int) $user_id ) as $household ) {
		$homes[ (int) $household->id ] = true;
	}
	$out = array();
	if ( ! $homes ) {
		return $out;
	}
	foreach ( chkm_get_events(
		array(
			'status'        => 'open',
			'workspace_ids' => array( (int) $room->workspace_id ),
		)
	) as $event ) {
		if ( ! chkm_checkin_is_open( $event ) || 'optional' !== chkm_event_door_mode( $event ) ) {
			continue;
		}
		$rows = array();
		foreach ( chkm_get_open_checkins( $event->id ) as $row ) {
			// Only the children checked in to this room (or to no room) go in at this door.
			$here = ! (int) $row->room_id || (int) $row->room_id === (int) $room->id;
			if ( $here && isset( $homes[ (int) $row->household_id ] ) && 'child' === (string) $row->member_type && 'waiting' === (string) $row->door_status ) {
				$rows[] = $row;
			}
		}
		if ( $rows ) {
			$out[ (int) $event->id ] = array(
				'event' => $event,
				'rows'  => $rows,
			);
		}
	}
	return $out;
}

/** The screen a room's door QR opens (?s=door): confirm the children are in class. */
function chkm_render_app_door() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the QR's own key is checked.
	$room = chkm_room_from_door_qr( wp_unslash( $_GET['room'] ?? 0 ), isset( $_GET['k'] ) ? (string) wp_unslash( $_GET['k'] ) : '' );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( ! $room ) {
		echo '<h1>' . esc_html__( 'Classroom door', 'checkmate-checkin' ) . '</h1>';
		echo '<p class="chkm-alert" role="status">' . esc_html__( 'That is not a classroom door QR code. Scan the code on the poster at the door.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	$found = chkm_parent_door_rows( $room, get_current_user_id() );
	echo '<h1>' . esc_html( $room->name ) . '</h1>';
	if ( ! $found ) {
		echo '<p class="chkm-note">' . esc_html__( 'None of your children here is waiting to go into class. Check them in first, or ask the teacher.', 'checkmate-checkin' ) . '</p>';
		echo '<p><a class="chkm-button chkm-button-secondary" href="' . esc_url( chkm_app_url() ) . '">' . esc_html__( 'Home', 'checkmate-checkin' ) . '</a></p>';
		return;
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-panel chkm-door-confirm">
		<input type="hidden" name="action" value="chkm_parent_door">
		<input type="hidden" name="room" value="<?php echo (int) $room->id; ?>">
		<input type="hidden" name="k" value="<?php echo esc_attr( chkm_room_door_key( (int) $room->id ) ); ?>">
		<?php wp_nonce_field( 'chkm_parent_door' ); ?>
		<p><?php esc_html_e( 'Tick who is going into this room now.', 'checkmate-checkin' ); ?></p>
		<div class="chkm-members">
			<?php foreach ( $found as $item ) : ?>
				<?php foreach ( $item['rows'] as $row ) : ?>
					<label class="chkm-check chkm-person-choice">
						<input type="checkbox" name="checkin_ids[]" value="<?php echo (int) $row->id; ?>" checked>
						<span class="chkm-name"><?php echo esc_html( $row->member_name ); ?></span>
						<span class="chkm-tag"><?php echo esc_html( $item['event']->title ); ?></span>
					</label>
				<?php endforeach; ?>
			<?php endforeach; ?>
		</div>
		<div class="chkm-actions">
			<button type="submit" class="chkm-button">&#10003; <?php esc_html_e( 'They are in class', 'checkmate-checkin' ); ?></button>
		</div>
	</form>
	<?php
}

add_action( 'admin_post_chkm_parent_door', 'chkm_handle_parent_door' );
/** Form handler: a parent confirms at a room's door that the children went in. */
function chkm_handle_parent_door() {
	check_admin_referer( 'chkm_parent_door' );
	$post = wp_unslash( $_POST );
	$room = chkm_room_from_door_qr( $post['room'] ?? 0, isset( $post['k'] ) ? (string) $post['k'] : '' );
	if ( ! $room ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$ids   = array_map( 'absint', is_array( $post['checkin_ids'] ?? null ) ? $post['checkin_ids'] : array() );
	$names = array();
	foreach ( chkm_parent_door_rows( $room, get_current_user_id() ) as $item ) {
		$rows = array_values(
			array_filter(
				$item['rows'],
				function ( $row ) use ( $ids ) {
					return in_array( (int) $row->id, $ids, true );
				}
			)
		);
		if ( $rows ) {
			$names = array_merge( $names, chkm_door_verify( $item['event'], $rows, (int) $room->id ) );
		}
	}
	wp_safe_redirect( chkm_app_url( array( 'm' => $names ? 'door_in' : 'door_none' ) ) );
	exit;
}

/**
 * Whether the signed-in person may print a workspace's door posters.
 *
 * @param object|null $ws Workspace row.
 * @return bool
 */
function chkm_may_print_door_posters( $ws ) {
	return $ws && ( chkm_can( 'edit_workspace', (int) $ws->id ) || chkm_can( 'manage_activities', (int) $ws->id ) ) && chkm_workspace_has_module( $ws, 'rooms' );
}

/**
 * Where a workspace's door posters print from.
 *
 * @param int $ws_id Workspace id.
 * @return string
 */
function chkm_door_posters_url( $ws_id ) {
	return chkm_app_url(
		array(
			's'  => 'doorposters',
			'ws' => (int) $ws_id,
		)
	);
}

/**
 * Link to a room's door poster page (the same themed poster page as the
 * activity and workspace posters).
 *
 * @param object $room Room row.
 * @return string
 */
function chkm_room_poster_url( $room ) {
	return add_query_arg(
		array(
			'action'   => 'chkm_room_poster',
			'room_id'  => (int) $room->id,
			'_wpnonce' => wp_create_nonce( 'chkm_room_poster_' . (int) $room->id ),
		),
		admin_url( 'admin-post.php' )
	);
}

/**
 * The texts on a room's door poster, which people can change on the page.
 *
 * @param object $room  Room row.
 * @param object $ws    Workspace row.
 * @param array  $theme Theme (see chkm_poster_themes()).
 * @param string $org   Organization name.
 * @return array<string,string>
 */
function chkm_room_poster_texts( $room, $ws, array $theme, $org ) {
	$texts = array(
		'title'   => (string) $room->name,
		'ribbon'  => __( 'Kids in class · Safe & sound', 'checkmate-checkin' ),
		/* translators: %s: room name */
		'welcome' => sprintf( __( 'Parents: at the %s door, scan to tell us your children are in class.', 'checkmate-checkin' ), $room->name ),
		'when'    => (string) $ws->name,
		'scan'    => __( 'Scan with the app or your phone camera', 'checkmate-checkin' ),
		'note1'   => __( 'Only your own children checked in to this room are listed.', 'checkmate-checkin' ),
		'note2'   => __( 'Need help? Just ask any volunteer at the door.', 'checkmate-checkin' ),
		'step1'   => __( 'Check in', 'checkmate-checkin' ),
		'step1b'  => __( 'On your phone or at the kiosk', 'checkmate-checkin' ),
		'step2'   => __( 'Walk over', 'checkmate-checkin' ),
		/* translators: %s: room name */
		'step2b'  => sprintf( __( 'Bring your children to %s', 'checkmate-checkin' ), $room->name ),
		'step3'   => __( 'Scan the code', 'checkmate-checkin' ),
		'step3b'  => __( 'Scan this QR at the classroom door', 'checkmate-checkin' ),
		'step4'   => __( 'All set', 'checkmate-checkin' ),
		'step4b'  => __( 'Tap "They are in class"', 'checkmate-checkin' ),
		'footer'  => $org,
	);
	/**
	 * Filter a room door poster's texts.
	 *
	 * @param array  $texts Texts by field.
	 * @param object $room  Room row.
	 */
	return apply_filters( 'chkm_room_poster_texts', $texts, $room );
}

add_action( 'admin_post_chkm_room_poster', 'chkm_render_room_poster_page' );
/** A room's door poster page: themed like the sign-up poster, to print or download. */
function chkm_render_room_poster_page() {
	$id = isset( $_GET['room_id'] ) ? absint( $_GET['room_id'] ) : 0;
	check_admin_referer( 'chkm_room_poster_' . $id );
	$room = $id ? chkm_get_room( $id ) : null;
	$ws   = $room ? chkm_get_workspace( (int) $room->workspace_id ) : null;
	if ( ! $room || ! chkm_may_print_door_posters( $ws ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$themes = chkm_poster_themes();
	$key    = 'room' . $id;
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked above.
	if ( isset( $_GET['theme'] ) ) {
		$picked = sanitize_key( wp_unslash( $_GET['theme'] ) );
		chkm_poster_save_theme( $key, 'auto' === $picked ? '' : $picked );
	}
	$theme = isset( $_GET['theme'] ) ? sanitize_key( wp_unslash( $_GET['theme'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$saved = (string) ( ( (array) get_option( CHKM_POSTER_OPTION, array() ) )[ $key ] ?? '' );
	$auto  = chkm_workspace_poster_theme_for( $ws );
	$theme = isset( $themes[ $theme ] ) ? $theme : ( isset( $themes[ $saved ] ) ? $saved : $auto );
	$paper = chkm_poster_requested_paper();
	// Starts with the workspace poster's layout and colors until this room's are changed.
	$style = isset( ( (array) get_option( CHKM_POSTER_STYLE_OPTION, array() ) )[ $key ] ) || isset( $_GET['layout'] ) || isset( $_GET['colors'] ) || isset( $_GET['logo'] ) ? chkm_poster_request_style( $key, true ) : chkm_poster_style_for( 'ws' . (int) $ws->id ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked above.
	chkm_poster_page(
		array(
			'key'     => $key,
			/* translators: 1: room, 2: workspace */
			'name'    => sprintf( __( '%1$s (%2$s)', 'checkmate-checkin' ), $room->name, $ws->name ),
			'heading' => __( 'Door QR poster', 'checkmate-checkin' ),
			'help'    => __( 'For this classroom door. Where an activity\'s door scan is Optional, a parent who checked in scans it to mark their children In class. Where it is Required, staff still scan the family\'s pass. Printed copies keep working.', 'checkmate-checkin' ),
			'fields'  => array(
				'action'   => 'chkm_room_poster',
				'room_id'  => $id,
				'_wpnonce' => wp_create_nonce( 'chkm_room_poster_' . $id ),
			),
			'auto'    => $auto,
			'theme'   => $theme,
			'paper'   => $paper,
			'style'   => $style,
			'svg'     => chkm_poster_draw(
				array(
					'style'  => $style,
					'title'  => (string) $room->name,
					'url'    => chkm_room_door_url( $room ),
					'org_id' => chkm_branding_org_id( null, (int) $ws->id ),
					'texts'  => function ( array $theme, $org ) use ( $room, $ws ) {
						return chkm_room_poster_texts( $room, $ws, $theme, $org );
					},
				),
				$theme,
				$paper
			),
			'file'    => 'checkmate-' . sanitize_title( $ws->name . ' ' . $room->name ) . '-door-poster',
		)
	);
}

/** The rooms of a workspace (?s=doorposters&ws=ID), each opening its door poster to print or download. */
function chkm_render_app_door_posters() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only.
	$ws = isset( $_GET['ws'] ) ? chkm_get_workspace( absint( $_GET['ws'] ) ) : null;
	if ( ! chkm_may_print_door_posters( $ws ) ) {
		echo '<p class="chkm-alert" role="status">' . esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	$rooms = chkm_get_rooms( (int) $ws->id );
	echo '<h1>' . esc_html__( 'Door QR posters', 'checkmate-checkin' ) . '</h1>';
	chkm_hint( __( 'Put one at each classroom door. When an activity\'s door scan is Optional, a parent who checked in on their phone scans it at the door to mark their children In class. Where the door scan is Required, staff still scan the family\'s pass.', 'checkmate-checkin' ) );
	if ( ! $rooms ) {
		echo '<p class="chkm-note">' . esc_html__( 'This workspace has no rooms yet.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	echo '<ul class="chkm-menu-list chkm-door-poster-list">';
	foreach ( $rooms as $room ) {
		echo '<li data-chkm-door-url="' . esc_url( chkm_room_door_url( $room ) ) . '"><a class="chkm-menu-row" href="' . esc_url( chkm_room_poster_url( $room ) ) . '" target="_blank" rel="noopener"><span class="dashicons dashicons-format-image" aria-hidden="true"></span><span class="chkm-menu-label">' . esc_html( $room->name ) . '</span></a></li>';
	}
	echo '</ul>';
}
