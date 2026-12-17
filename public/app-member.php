<?php
/**
 * The app's screens for everyone (see public/app.php):
 *
 * - My pass: the family card (family code or today's pickup code as a QR
 *   code, and where everyone checked in today stands).
 * - My schedule: the person's volunteer shifts (accept, decline, ask for a
 *   swap), swaps they could take, and their blockout dates.
 * - Sign up: activities open for registration, linking to their sign-up page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activities the signed-in person may sign up for now: open for registration,
 * in their workspaces or on the public list.
 *
 * @return object[]
 */
function chkm_app_signup_events() {
	$mine = array_keys( chkm_user_workspace_permissions( get_current_user_id() ) );
	$now  = current_time( 'mysql', true );
	$list = array();
	foreach ( chkm_get_events( array( 'status' => 'open' ) ) as $event ) {
		if ( 'open' !== chkm_registration_state( $event, $now ) ) {
			continue;
		}
		$ws = chkm_event_workspace( $event );
		if ( ! $ws || chkm_workspace_is_closed( $ws ) || ! chkm_workspace_has_module( $ws, 'registration' ) ) {
			continue;
		}
		if ( in_array( (int) $event->workspace_id, $mine, true ) || chkm_event_listed( $event ) ) {
			$list[] = $event;
		}
	}
	return $list;
}

add_action( 'admin_post_chkm_app_shift', 'chkm_handle_app_shift' );
/** Form handler: a volunteer answers a shift, takes a swap, or keeps blockout dates. */
function chkm_handle_app_shift() {
	check_admin_referer( 'chkm_app_shift' );
	$uid = get_current_user_id();
	if ( ! $uid ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$post = wp_unslash( $_POST );
	$op   = sanitize_key( (string) ( $post['op'] ?? '' ) );
	$msg  = '';
	switch ( $op ) {
		case 'answer':
			$shift  = chkm_get_shift( absint( $post['shift_id'] ?? 0 ) );
			$answer = sanitize_key( (string) ( $post['answer'] ?? '' ) );
			if ( $shift && (int) $shift->user_id === $uid && chkm_answer_shift( $shift, $answer ) ) {
				$msg = 'shift_' . $answer;
			} else {
				$msg = 'shift_gone';
			}
			break;
		case 'take':
			$shift = chkm_get_shift( absint( $post['shift_id'] ?? 0 ) );
			$taken = $shift ? chkm_take_swap( $shift, $uid ) : new WP_Error( 'gone', '' );
			$msg   = is_wp_error( $taken ) ? 'shift_gone' : 'shift_taken';
			break;
		case 'add_blockout':
			$made = chkm_add_blockout( $uid, $post['starts_on'] ?? '', $post['ends_on'] ?? '', $post['note'] ?? '' );
			$msg  = is_wp_error( $made ) ? 'blockout_date' : 'blockout_added';
			break;
		case 'delete_blockout':
			chkm_delete_blockout( $uid, absint( $post['blockout_id'] ?? 0 ) );
			$msg = 'blockout_removed';
			break;
	}
	wp_safe_redirect(
		chkm_app_url(
			array(
				's' => 'schedule',
				'm' => $msg,
			)
		)
	);
	exit;
}

/** My pass: the family card, full size. */
function chkm_render_app_pass() {
	$household = chkm_get_household_for_user( get_current_user_id() );
	echo '<h1>' . esc_html__( 'My pass', 'checkmate-checkin' ) . '</h1>';
	if ( ! $household || chkm_needs_household_setup() ) {
		echo '<p>' . esc_html__( 'Set up your household first. Your pass then shows here.', 'checkmate-checkin' ) . '</p>';
		chkm_render_get_started();
		return;
	}
	chkm_render_family_card( true );
}

/**
 * Where each of a household's people stands today: one row per check-in of
 * an activity open today, newest last.
 *
 * @param int $household_id Household id.
 * @return array<int, array{name: string, event: object, status: string, room: string, code: string, door: bool}>
 *         status: waiting (checked in, not in class yet), in_class (received
 *         at the door), checked_in (no door check), picked_up.
 */
function chkm_household_today( $household_id ) {
	global $wpdb;
	if ( ! $household_id ) {
		return array();
	}
	$table = chkm_table( 'attendance' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$sql  = $wpdb->prepare( "SELECT a.*, o.id AS out_id FROM {$table} a LEFT JOIN {$table} o ON o.checkin_id = a.id AND o.action = 'check_out' WHERE a.household_id = %d AND a.action = 'check_in' AND a.created_at >= %s ORDER BY a.created_at ASC, a.id ASC", absint( $household_id ), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) );
	$rows = (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
	$out  = array();
	$evs  = array();
	foreach ( $rows as $row ) {
		$id = (int) $row->event_id;
		if ( ! array_key_exists( $id, $evs ) ) {
			$evs[ $id ] = chkm_get_event( $id );
		}
		$event = $evs[ $id ];
		if ( ! $event || 'open' !== $event->status ) {
			continue;
		}
		if ( ! empty( $event->repeat_weekly ) && chkm_event_session_date( $event ) !== (string) $row->session_date ) {
			continue;
		}
		if ( $row->out_id ) {
			$status = 'picked_up';
		} elseif ( 'waiting' === (string) $row->door_status && chkm_door_required( $event ) ) {
			$status = 'waiting';
		} elseif ( 'verified' === (string) $row->door_status ) {
			$status = 'in_class';
		} else {
			$status = 'checked_in';
		}
		$room_id = 'in_class' === $status && ! empty( $row->verified_room_id ) ? (int) $row->verified_room_id : (int) $row->room_id;
		$room    = $room_id ? chkm_get_room( $room_id ) : null;
		// One line per person and activity: a later check-in replaces an earlier one.
		$out[ $id . ':' . ( $row->member_id ? 'm' . (int) $row->member_id : 'n' . $row->member_name ) ] = array(
			'name'    => (string) $row->member_name,
			'event'   => $event,
			'status'  => $status,
			'room'    => $room ? (string) $room->name : '',
			'code'    => 'picked_up' === $status ? '' : (string) $row->pickup_code,
			// Not in class yet where parents may confirm it with the room's door QR.
			'door'    => 'picked_up' !== $status && 'waiting' === (string) $row->door_status && 'optional' === chkm_event_door_mode( $event ),
			// For the day's report: the check-in, its room and session.
			'id'      => (int) $row->id,
			'room_id' => (int) $row->room_id,
			'session' => (string) $row->session_date,
		);
	}
	return array_values( $out );
}

/**
 * The words for a status from chkm_household_today().
 *
 * @param string $status Status key.
 * @param string $room   Room name, may be empty.
 * @return string
 */
function chkm_today_status_label( $status, $room ) {
	switch ( $status ) {
		case 'waiting':
			return __( 'Checked in, not in class yet', 'checkmate-checkin' );
		case 'in_class':
			/* translators: %s: room name */
			return '' !== $room ? sprintf( __( 'In class · %s', 'checkmate-checkin' ), $room ) : __( 'In class', 'checkmate-checkin' );
		case 'picked_up':
			return __( 'Picked up', 'checkmate-checkin' );
	}
	/* translators: %s: room name */
	return '' !== $room ? sprintf( __( 'Checked in · %s', 'checkmate-checkin' ), $room ) : __( 'Checked in', 'checkmate-checkin' );
}

/**
 * What a family can do now, for the big buttons on Home: check in the
 * children not yet checked in to a children's activity today, check out
 * those who are here, and confirm at a classroom door.
 *
 * @param object $household Household row.
 * @param array  $today     From chkm_household_today().
 * @return array{check_in: array<int, array{event: object, names: string[]}>, check_out: object[], door: bool}
 */
function chkm_family_actions( $household, array $today ) {
	$out = array(
		'check_in'  => array(),
		'check_out' => array(),
		'door'      => false,
	);
	foreach ( $today as $item ) {
		if ( 'picked_up' === $item['status'] ) {
			continue;
		}
		$out['door'] = $out['door'] || ! empty( $item['door'] );
		if ( chkm_self_checkin_allowed( $item['event'] ) ) {
			$out['check_out'][ (int) $item['event']->id ] = $item['event'];
		}
	}
	$kids = array_filter(
		chkm_get_household_members( (int) $household->id ),
		function ( $m ) {
			return 'child' === $m->member_type;
		}
	);
	if ( ! $kids || ! function_exists( 'chkm_app_upcoming_events' ) ) {
		return $out;
	}
	foreach ( chkm_app_upcoming_events() as $event ) {
		if ( empty( $event->secure_checkout ) || ! chkm_checkin_is_open( $event ) || ! chkm_event_is_today( $event ) || ! chkm_self_checkin_allowed( $event ) || 'denied' === chkm_event_access( $event ) ) {
			continue;
		}
		$here  = chkm_open_checkins_by_member( chkm_get_open_checkins( $event->id ) );
		$names = array();
		foreach ( $kids as $kid ) {
			if ( ! isset( $here[ (int) $kid->id ] ) ) {
				$names[] = (string) $kid->first_name;
			}
		}
		if ( $names ) {
			$out['check_in'][ (int) $event->id ] = array(
				'event' => $event,
				'names' => $names,
			);
		}
	}
	return $out;
}

/**
 * A list of first names in words: "Leo", "Leo and Sofia", "Leo, Sofia and Mia".
 *
 * @param string[] $names Names.
 * @return string
 */
function chkm_names_in_words( array $names ) {
	$names = array_values( $names );
	if ( count( $names ) < 2 ) {
		return (string) ( $names[0] ?? '' );
	}
	$last = array_pop( $names );
	/* translators: 1: names separated by commas, 2: last name */
	return sprintf( __( '%1$s and %2$s', 'checkmate-checkin' ), implode( ', ', $names ), $last );
}

/**
 * The big buttons of the family card on Home.
 *
 * @param array $actions From chkm_family_actions().
 * @param bool  $top     The check-in buttons (above the QR) or the rest (below).
 */
function chkm_render_family_actions( array $actions, $top ) {
	$link = function ( $event, $hash = '', array $more = array() ) {
		return chkm_app_url(
			array_merge(
				array(
					's'     => 'checkin',
					'event' => (int) $event->id,
				),
				$more
			)
		) . $hash;
	};
	if ( $top ) {
		foreach ( $actions['check_in'] as $item ) {
			/* translators: 1: children's first names, 2: activity */
			$label = count( $actions['check_in'] ) > 1 ? sprintf( __( 'Check in %1$s · %2$s', 'checkmate-checkin' ), chkm_names_in_words( $item['names'] ), $item['event']->title ) : sprintf( /* translators: %s: children's first names */ __( 'Check in %s', 'checkmate-checkin' ), chkm_names_in_words( $item['names'] ) );
			echo '<a class="chkm-button chkm-button-in chkm-family-action" href="' . esc_url( $link( $item['event'], '', array( 'chkm_tick' => 'kids' ) ) ) . '">' . esc_html( $label ) . '</a>';
		}
		return;
	}
	if ( $actions['door'] ) {
		$url  = chkm_app_url();
		$args = array();
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
		?>
		<form method="get" action="<?php echo esc_url( strtok( $url, '?' ) ); ?>" class="chkm-family-door">
			<?php foreach ( $args as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( (string) $key ); ?>" value="<?php echo esc_attr( is_scalar( $value ) ? (string) $value : '' ); ?>">
			<?php endforeach; ?>
			<input type="hidden" name="s" value="door">
			<input type="hidden" name="code" value="">
			<button type="button" class="chkm-button chkm-button-secondary chkm-scan-pass chkm-family-action" hidden><span class="dashicons dashicons-camera" aria-hidden="true"></span> <?php esc_html_e( 'At the door? Scan the classroom QR', 'checkmate-checkin' ); ?></button>
		</form>
		<?php
	}
	foreach ( $actions['check_out'] as $event ) {
		/* translators: %s: activity */
		$label = count( $actions['check_out'] ) > 1 ? sprintf( __( 'Check out · %s', 'checkmate-checkin' ), $event->title ) : __( 'Check out', 'checkmate-checkin' );
		echo '<a class="chkm-button chkm-button-out chkm-family-action" href="' . esc_url( $link( $event, '#chkm-family-checkout' ) ) . '">' . esc_html( $label ) . '</a>';
	}
}

/**
 * Whether the signed-in person still has to set up their household: they
 * keep none, or it has nobody in it yet.
 *
 * @return bool
 */
function chkm_needs_household_setup() {
	$user_id = get_current_user_id();
	if ( ! $user_id ) {
		return false;
	}
	$household = chkm_get_household_for_user( $user_id );
	return ! $household || ! chkm_get_household_members( (int) $household->id );
}

/**
 * Start here: a new person's first steps, setting up the household first.
 * Shown until the household has someone in it.
 */
function chkm_render_get_started() {
	if ( ! chkm_needs_household_setup() ) {
		return;
	}
	$household = chkm_get_household_for_user( get_current_user_id() );
	$return    = chkm_app_url( array( 's' => 'household' ) );
	$steps     = array(
		array(
			__( 'Set up your household', 'checkmate-checkin' ),
			__( 'Add your children and anyone who comes with you, and who may pick the children up. You do this once.', 'checkmate-checkin' ),
		),
		array(
			__( 'Check in', 'checkmate-checkin' ),
			__( 'When an activity opens, a Check in button shows here. Tick who is coming and you are done.', 'checkmate-checkin' ),
		),
		array(
			__( 'Show your pass', 'checkmate-checkin' ),
			__( 'Staff scan your family pass at the classroom door and at pick-up.', 'checkmate-checkin' ),
		),
	);
	?>
	<section class="chkm-panel chkm-get-started" aria-labelledby="chkm-get-started-title">
		<h2 id="chkm-get-started-title"><?php esc_html_e( 'Start here', 'checkmate-checkin' ); ?></h2>
		<ol class="chkm-get-started-steps">
			<?php foreach ( $steps as $i => $step ) : ?>
				<li<?php echo 0 === $i ? ' class="chkm-get-started-now" aria-current="step"' : ''; ?>>
					<strong><?php echo esc_html( $step[0] ); ?></strong>
					<span><?php echo esc_html( $step[1] ); ?></span>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php if ( $household ) : ?>
			<a class="chkm-button chkm-get-started-go" href="<?php echo esc_url( $return . '#chkm-household' ); ?>"><?php esc_html_e( 'Add your family', 'checkmate-checkin' ); ?></a>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="chkm_household">
				<input type="hidden" name="op" value="create">
				<input type="hidden" name="return" value="<?php echo esc_url( $return ); ?>">
				<?php wp_nonce_field( 'chkm_household' ); ?>
				<button type="submit" class="chkm-button chkm-get-started-go"><?php esc_html_e( 'Set up my household', 'checkmate-checkin' ); ?></button>
			</form>
		<?php endif; ?>
	</section>
	<?php
}

/**
 * The family card: one QR code with what to do with it right now, the
 * family code, and where everyone checked in today stands.
 *
 * Before drop-off (or with nobody checked in) the QR is the family code, to
 * show at the classroom door or to an attendant. Once children are in class
 * (or checked in where there is no door check) it is today's pickup code.
 *
 * @param bool $full The My pass screen: bigger, with a Share button.
 */
function chkm_render_family_card( $full = false ) {
	$household = chkm_get_household_for_user( get_current_user_id() );
	if ( ! $household ) {
		return;
	}
	$today   = chkm_household_today( (int) $household->id );
	$pickups = array();
	$waiting = false;
	foreach ( $today as $item ) {
		if ( 'waiting' === $item['status'] ) {
			$waiting = true;
		} elseif ( '' !== $item['code'] ) {
			$key = (int) $item['event']->id . ':' . $item['code'];
			if ( ! isset( $pickups[ $key ] ) ) {
				$pickups[ $key ] = array(
					'code'  => $item['code'],
					'event' => $item['event'],
					'names' => array(),
				);
			}
			$pickups[ $key ]['names'][] = $item['name'];
		}
	}
	$name    = '' !== $household->household_name ? $household->household_name : __( 'My household', 'checkmate-checkin' );
	$size    = $full ? 260 : 176;
	$actions = $full ? null : chkm_family_actions( $household, $today );
	?>
	<section class="chkm-family-card<?php echo $full ? ' chkm-family-card-full' : ''; ?>" aria-label="<?php esc_attr_e( 'My pass', 'checkmate-checkin' ); ?>">
		<p class="chkm-family-card-name"><?php echo esc_html( $name ); ?></p>
		<?php
		if ( $actions ) {
			chkm_render_family_actions( $actions, true );
		}
		?>
		<?php if ( $pickups && ! $waiting ) : ?>
			<?php foreach ( $pickups as $item ) : ?>
				<?php
				$names = implode( ', ', $item['names'] );
				/* translators: 1: children's names, 2: activity, 3: pickup code */
				$share = sprintf( __( 'Pickup code for %1$s at %2$s: %3$s', 'checkmate-checkin' ), $names, $item['event']->title, $item['code'] );
				?>
				<div class="chkm-family-qr chkm-family-qr-pickup">
					<p class="chkm-family-qr-for"><?php esc_html_e( 'Show at pick-up', 'checkmate-checkin' ); ?></p>
					<div class="chkm-pickup-qr"><?php echo chkm_qr_svg( $item['code'], $size, __( 'QR code of your pickup code', 'checkmate-checkin' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from escaped parts. ?></div>
					<p class="chkm-code"><?php echo esc_html( $item['code'] ); ?></p>
					<p class="chkm-meta"><?php echo esc_html( $names . ' · ' . $item['event']->title ); ?></p>
					<?php if ( $full ) : ?>
						<button type="button" class="chkm-button chkm-button-out" data-chkm-share="<?php echo esc_attr( $share ); ?>" data-chkm-copied="<?php esc_attr_e( 'Copied. Paste it in a message.', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Share pickup code', 'checkmate-checkin' ); ?></button>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			<p class="chkm-family-code-line">
				<?php esc_html_e( 'Family code', 'checkmate-checkin' ); ?>: <strong class="chkm-code-inline"><?php echo esc_html( $household->household_code ); ?></strong>
			</p>
		<?php else : ?>
			<div class="chkm-family-qr">
				<p class="chkm-family-qr-for"><?php echo $waiting ? esc_html__( 'Show at the classroom door', 'checkmate-checkin' ) : esc_html__( 'Show when you check in', 'checkmate-checkin' ); ?></p>
				<div class="chkm-pass-qr chkm-pass-qr-ready"><?php echo chkm_qr_svg( $household->household_code, $size, __( 'QR code of your family code', 'checkmate-checkin' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from escaped parts. ?></div>
				<p class="chkm-family-code-line"><?php esc_html_e( 'Family code', 'checkmate-checkin' ); ?></p>
				<p class="chkm-code"><?php echo esc_html( $household->household_code ); ?></p>
			</div>
			<?php foreach ( $pickups as $item ) : ?>
				<p class="chkm-family-code-line chkm-family-pickup-line">
					<?php
					/* translators: %s: children's names */
					echo esc_html( sprintf( __( 'Pickup code for %s', 'checkmate-checkin' ), implode( ', ', $item['names'] ) ) . ': ' );
					?>
					<strong class="chkm-code-inline"><?php echo esc_html( $item['code'] ); ?></strong>
				</p>
			<?php endforeach; ?>
		<?php endif; ?>
		<?php if ( $today ) : ?>
			<ul class="chkm-today-list">
				<?php foreach ( $today as $item ) : ?>
					<li class="chkm-today-<?php echo esc_attr( $item['status'] ); ?>">
						<strong><?php echo esc_html( $item['name'] ); ?></strong>
						<span class="chkm-today-status"><?php echo esc_html( chkm_today_status_label( $item['status'], $item['room'] ) ); ?></span>
						<?php chkm_render_child_day_report( $item ); ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php if ( ! $full ) : ?>
			<?php chkm_render_family_actions( $actions, false ); ?>
			<p><a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( chkm_app_url( array( 's' => 'pass' ) ) ); ?>"><?php esc_html_e( 'Show full screen', 'checkmate-checkin' ); ?></a></p>
		<?php else : ?>
			<?php
			if ( $pickups && ! $waiting ) {
				chkm_hint( __( 'At pick-up, show this to staff to scan, or give the code. Share it only with someone you trust to pick up. The family code checks children in only.', 'checkmate-checkin' ) );
			} else {
				chkm_hint( __( 'Check your children in on your phone or at the kiosk first. Then show this at the classroom door: staff scan it to receive your children, and their status here changes to In class. Share it only with people you trust.', 'checkmate-checkin' ) );
			}
			?>
		<?php endif; ?>
	</section>
	<?php
	if ( $full && $pickups ) {
		chkm_page_script( chkm_app_file_url( 'share.js' ), true );
	}
}

/** My schedule: shifts, swaps to take, blockout dates. */
function chkm_render_app_schedule() {
	$uid      = get_current_user_id();
	$today    = chkm_site_today();
	$statuses = chkm_shift_statuses();
	$shifts   = chkm_get_shifts(
		array(
			'user_id' => $uid,
			'from'    => $today,
		)
	);
	$swaps    = chkm_open_swaps_for( $uid );
	$blocks   = chkm_get_blockouts( $uid, true );
	$form     = function ( $op, array $fields = array() ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="chkm-inline">';
		echo '<input type="hidden" name="action" value="chkm_app_shift">';
		echo '<input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		wp_nonce_field( 'chkm_app_shift' );
	};
	$day      = function ( $date ) {
		return wp_date( 'l, ' . get_option( 'date_format' ), strtotime( $date . ' 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) );
	};
	?>
	<h1><?php esc_html_e( 'My schedule', 'checkmate-checkin' ); ?></h1>
	<?php if ( ! $shifts ) : ?>
		<p class="chkm-note"><?php esc_html_e( 'You are not on the schedule yet.', 'checkmate-checkin' ); ?></p>
	<?php endif; ?>
	<ul class="chkm-shifts">
		<?php foreach ( $shifts as $shift ) : ?>
			<li class="chkm-section chkm-shift chkm-shift-<?php echo esc_attr( $shift->status ); ?>">
				<strong><?php echo esc_html( $shift->position_name ); ?></strong>
				<span class="chkm-meta"><?php echo esc_html( $shift->event_title . ' · ' . $day( $shift->session_date ) ); ?></span>
				<span class="chkm-shift-status"><?php echo esc_html( $statuses[ $shift->status ] ?? $shift->status ); ?></span>
				<?php if ( 'declined' !== $shift->status ) : ?>
					<div class="chkm-links chkm-shift-actions">
						<?php if ( 'accepted' !== $shift->status ) : ?>
							<?php
							$form(
								'answer',
								array(
									'shift_id' => $shift->id,
									'answer'   => 'accepted',
								)
							);
							?>
								<button type="submit" class="chkm-button"><?php esc_html_e( 'Accept', 'checkmate-checkin' ); ?></button>
							</form>
						<?php endif; ?>
						<?php if ( 'pending' === $shift->status ) : ?>
							<?php
							$form(
								'answer',
								array(
									'shift_id' => $shift->id,
									'answer'   => 'declined',
								)
							);
							?>
								<button type="submit" class="chkm-small-button chkm-danger"><?php esc_html_e( 'Decline', 'checkmate-checkin' ); ?></button>
							</form>
						<?php elseif ( 'accepted' === $shift->status ) : ?>
							<?php
							$form(
								'answer',
								array(
									'shift_id' => $shift->id,
									'answer'   => 'swap',
								)
							);
							?>
								<button type="submit" class="chkm-small-button"><?php esc_html_e( "I can't make it: ask for a swap", 'checkmate-checkin' ); ?></button>
							</form>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>

	<?php if ( $swaps ) : ?>
		<h2><?php esc_html_e( 'Shifts looking for a swap', 'checkmate-checkin' ); ?></h2>
		<ul class="chkm-shifts">
			<?php foreach ( $swaps as $shift ) : ?>
				<li class="chkm-section chkm-shift">
					<strong><?php echo esc_html( $shift->position_name ); ?></strong>
					<span class="chkm-meta"><?php echo esc_html( $shift->event_title . ' · ' . $day( $shift->session_date ) ); ?></span>
					<?php $form( 'take', array( 'shift_id' => $shift->id ) ); ?>
						<button type="submit" class="chkm-button"><?php esc_html_e( 'Take this shift', 'checkmate-checkin' ); ?></button>
					</form>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php chkm_heading_hint( __( 'Days I cannot serve', 'checkmate-checkin' ), __( 'Schedulers see these days and are warned before putting you on the schedule.', 'checkmate-checkin' ), 'h2' ); ?>
	<?php if ( $blocks ) : ?>
		<ul class="chkm-blockouts">
			<?php foreach ( $blocks as $block ) : ?>
				<li>
					<?php echo esc_html( $block->starts_on === $block->ends_on ? $day( $block->starts_on ) : $day( $block->starts_on ) . ' – ' . $day( $block->ends_on ) ); ?>
					<?php if ( '' !== $block->note ) : ?>
						<span class="chkm-meta"><?php echo esc_html( $block->note ); ?></span>
					<?php endif; ?>
					<?php $form( 'delete_blockout', array( 'blockout_id' => $block->id ) ); ?>
						<button type="submit" class="chkm-small-button chkm-danger"><?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></button>
					</form>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<details class="chkm-add"<?php echo $blocks ? '' : ' open'; ?>>
	<summary><?php esc_html_e( '+ Add days I cannot serve', 'checkmate-checkin' ); ?></summary>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
		<input type="hidden" name="action" value="chkm_app_shift">
		<input type="hidden" name="op" value="add_blockout">
		<?php wp_nonce_field( 'chkm_app_shift' ); ?>
		<label><span><?php esc_html_e( 'From', 'checkmate-checkin' ); ?></span><input type="date" name="starts_on" min="<?php echo esc_attr( $today ); ?>" required></label>
		<label><span><?php esc_html_e( 'To (leave empty for one day)', 'checkmate-checkin' ); ?></span><input type="date" name="ends_on" min="<?php echo esc_attr( $today ); ?>"></label>
		<label><span><?php esc_html_e( 'Note (optional)', 'checkmate-checkin' ); ?></span><input type="text" name="note" maxlength="191"></label>
		<button type="submit" class="chkm-button"><?php esc_html_e( 'Add', 'checkmate-checkin' ); ?></button>
	</form>
	</details>
	<?php
}

/** Sign up: activities open for registration. */
function chkm_render_app_signup() {
	$events = chkm_app_signup_events();
	echo '<h1>' . esc_html__( 'Sign up', 'checkmate-checkin' ) . '</h1>';
	if ( ! $events ) {
		echo '<p class="chkm-note">' . esc_html__( 'Nothing is open for sign-up right now.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	echo '<ul class="chkm-event-list chkm-app-events">';
	foreach ( $events as $event ) {
		$ws = chkm_event_workspace( $event );
		echo '<li><a href="' . esc_url( chkm_registration_url( $event ) ) . '">';
		if ( $ws ) {
			echo '<span class="chkm-app-dot" style="background:' . esc_attr( chkm_sanitize_color( $ws->color ) ) . '" aria-hidden="true"></span>';
		}
		echo '<strong>' . esc_html( $event->title ) . '</strong>';
		$meta = array_filter( array( chkm_event_when( $event ), $ws ? $ws->name : '' ) );
		if ( $meta ) {
			echo '<span>' . esc_html( implode( ' · ', $meta ) ) . '</span>';
		}
		echo '</a></li>';
	}
	echo '</ul>';
}

/**
 * Today's pickup codes of a household: one per activity and code, while the
 * children it covers are still checked in. A weekly activity counts today's
 * session only; a one-off one, check-ins of the last day.
 *
 * @param int $household_id Household id.
 * @return array<int, array{event: object, code: string, names: string[]}>
 */
function chkm_household_pickup_codes( $household_id ) {
	global $wpdb;
	if ( ! $household_id ) {
		return array();
	}
	$table = chkm_table( 'attendance' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$sql  = $wpdb->prepare( "SELECT a.* FROM {$table} a LEFT JOIN {$table} o ON o.checkin_id = a.id AND o.action = 'check_out' WHERE a.household_id = %d AND a.action = 'check_in' AND a.pickup_code <> '' AND o.id IS NULL AND a.created_at >= %s ORDER BY a.created_at ASC, a.id ASC", absint( $household_id ), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) );
	$rows = (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
	$out  = array();
	foreach ( $rows as $row ) {
		$event = chkm_get_event( (int) $row->event_id );
		if ( ! $event || 'open' !== $event->status ) {
			continue;
		}
		if ( ! empty( $event->repeat_weekly ) && chkm_event_session_date( $event ) !== (string) $row->session_date ) {
			continue;
		}
		$key = (int) $event->id . ':' . $row->pickup_code;
		if ( ! isset( $out[ $key ] ) ) {
			$out[ $key ] = array(
				'event' => $event,
				'code'  => (string) $row->pickup_code,
				'names' => array(),
			);
		}
		$out[ $key ]['names'][] = (string) $row->member_name;
	}
	return array_values( $out );
}

/**
 * Echo a yellow card for each of today's pickup codes of the signed-in
 * person's household, with a Share button for whoever picks the children up.
 * Nothing when no child is checked in.
 */
function chkm_render_pickup_code_cards() {
	$household = chkm_get_household_for_user( get_current_user_id() );
	$codes     = $household ? chkm_household_pickup_codes( (int) $household->id ) : array();
	if ( ! $codes ) {
		return;
	}
	foreach ( $codes as $item ) {
		$names = implode( ', ', $item['names'] );
		/* translators: 1: children's names, 2: activity, 3: pickup code */
		$share = sprintf( __( 'Pickup code for %1$s at %2$s: %3$s', 'checkmate-checkin' ), $names, $item['event']->title, $item['code'] );
		?>
		<section class="chkm-pickup-card">
			<p class="chkm-pickup-card-label"><?php esc_html_e( 'Pickup code', 'checkmate-checkin' ); ?></p>
			<p class="chkm-code"><?php echo esc_html( $item['code'] ); ?></p>
			<div class="chkm-pickup-qr"><?php echo chkm_qr_svg( $item['code'], 168, __( 'QR code of your pickup code', 'checkmate-checkin' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from escaped parts. ?></div>
			<p class="chkm-pickup-card-who"><strong><?php echo esc_html( $names ); ?></strong><br><?php echo esc_html( $item['event']->title ); ?></p>
			<button type="button" class="chkm-button chkm-button-out" data-chkm-share="<?php echo esc_attr( $share ); ?>" data-chkm-copied="<?php esc_attr_e( 'Copied. Paste it in a message.', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Share code', 'checkmate-checkin' ); ?></button>
			<?php chkm_hint( __( 'At pickup, show this to the attendant to scan, or give the code. Share it only with someone you trust to pick up.', 'checkmate-checkin' ) ); ?>
		</section>
		<?php
	}
	static $script = false;
	if ( ! $script ) {
		$script = true;
		chkm_page_script( chkm_app_file_url( 'share.js' ), true );
	}
}
