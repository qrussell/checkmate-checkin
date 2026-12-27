<?php
/**
 * Evacuation roll call: when everyone has left the building (a fire drill,
 * a real alarm), staff at the meeting point tick each checked-in person they
 * can see, and everyone running the roll call sees who is still missing.
 *
 * - Anyone who can run check-in or check people out for the activity, and
 *   check-in stations, can start one from the staff screen. One roll call is
 *   open per activity session at a time; several phones tick into it at once.
 * - Who is expected: everyone checked in to the session and not checked out
 *   before the roll call started. Someone checked out after it started is
 *   accounted for (they left with their family).
 * - A volunteer kept to some rooms sees and ticks only those rooms' people,
 *   with the total for everyone above.
 * - Starting and ending are written to the workspace's Log, with how many
 *   were expected and accounted for; each tick keeps who made it and when.
 * - Offline stations and staff phones run it from their offline list
 *   (assets/offline.js) and send their ticks when the connection is back.
 *
 * @package CheckMate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ---------------------------------------------------------------------------
// Pure helpers
// ---------------------------------------------------------------------------

/**
 * Who is accounted for and who is missing.
 *
 * @param array<int, array{id: int, name: string, room: string, out_at: string}> $people Expected people (check-in id, name, room name, check-out time or '').
 * @param array<int, string>                                                     $marks  Check-in id => who ticked them.
 * @return array{expected: int, accounted: int, missing: array}
 */
function chkm_rollcall_tally( array $people, array $marks ) {
	$missing = array();
	foreach ( $people as $person ) {
		if ( '' === (string) $person['out_at'] && ! isset( $marks[ (int) $person['id'] ] ) ) {
			$missing[] = $person;
		}
	}
	return array(
		'expected'  => count( $people ),
		'accounted' => count( $people ) - count( $missing ),
		'missing'   => $missing,
	);
}

// ---------------------------------------------------------------------------
// Data
// ---------------------------------------------------------------------------

/**
 * Whether the current person (or staff station) may run a roll call here.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_may_roll_call( $event ) {
	return chkm_can_in_event( 'run_station', $event ) || chkm_can_in_event( 'check_out', $event );
}

/**
 * The roll call screen of an activity.
 *
 * @param object $event Event row.
 * @return string
 */
function chkm_rollcall_url( $event ) {
	return add_query_arg( 'chkm_view', 'rollcall', chkm_checkin_page_url( $event ) );
}

/**
 * The open roll call of the activity's current session, or null.
 *
 * @param object $event Event row.
 * @return object|null
 */
function chkm_open_rollcall( $event ) {
	global $wpdb;
	$table = chkm_table( 'rollcalls' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND session_date = %s AND ended_at IS NULL ORDER BY id DESC LIMIT 1", absint( $event->id ), chkm_event_session_date( $event ) ) );
}

/**
 * One roll call.
 *
 * @param int $id Roll call id.
 * @return object|null
 */
function chkm_get_rollcall( $id ) {
	global $wpdb;
	$table = chkm_table( 'rollcalls' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) );
}

/**
 * Who is acting: a user id (0 for a station) and the name to show.
 *
 * @return array{0: int, 1: string}
 */
function chkm_rollcall_actor() {
	$station = function_exists( 'chkm_acting_station' ) ? chkm_acting_station() : null;
	if ( $station ) {
		/* translators: %s: station name */
		return array( 0, sprintf( __( 'Station %s', 'checkmate-checkin' ), $station->label ) );
	}
	return array( get_current_user_id(), wp_get_current_user()->display_name );
}

/**
 * Start a roll call, or return the one already open.
 *
 * @param object $event      Event row.
 * @param string $started_at When it started (UTC, Y-m-d H:i:s), for one run offline; now when ''.
 * @return object|null
 */
function chkm_start_rollcall( $event, $started_at = '' ) {
	global $wpdb;
	$open = chkm_open_rollcall( $event );
	if ( $open ) {
		return $open;
	}
	list( $user, $name ) = chkm_rollcall_actor();
	$wpdb->insert(
		chkm_table( 'rollcalls' ),
		array(
			'workspace_id' => absint( $event->workspace_id ?? 0 ),
			'event_id'     => absint( $event->id ),
			'session_date' => chkm_event_session_date( $event ),
			'started_by'   => $user ? $user : null,
			'started_name' => mb_substr( $name, 0, 191 ),
			'started_at'   => '' !== $started_at ? $started_at : current_time( 'mysql', true ),
		)
	);
	$rollcall = chkm_get_rollcall( (int) $wpdb->insert_id );
	if ( $rollcall && ! empty( $event->workspace_id ) ) {
		chkm_log( 'rollcall_started', (int) $event->workspace_id, 'event', (int) $event->id, array( 'expected' => count( chkm_rollcall_people( $event, $rollcall ) ) ) );
	}
	return $rollcall;
}

/**
 * Everyone a roll call expects: checked in to its session and not checked out
 * before it started, with their room and any check-out since.
 *
 * @param object $event    Event row.
 * @param object $rollcall Roll call row.
 * @return array<int, array{id: int, name: string, room: string, room_id: int, out_at: string}>
 */
function chkm_rollcall_people( $event, $rollcall ) {
	global $wpdb;
	$att     = chkm_table( 'attendance' );
	$session = chkm_session_filter_sql( $event->id, 'a.' ); // Weekly activities: today's session only, as Who's here.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $session from prepare().
	$sql   = $wpdb->prepare( "SELECT a.id, a.member_name, a.room_id, o.created_at AS out_at FROM {$att} a LEFT JOIN {$att} o ON o.checkin_id = a.id AND o.action = 'check_out' WHERE a.event_id = %d AND a.action = 'check_in' AND ( o.id IS NULL OR o.created_at >= %s ) {$session} ORDER BY a.member_name ASC, a.id ASC", absint( $event->id ), (string) $rollcall->started_at );
	$rows  = (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
	$rooms = array();
	foreach ( chkm_event_rooms( $event ) as $room ) {
		$rooms[ (int) $room->id ] = (string) $room->name;
	}
	$out = array();
	foreach ( $rows as $row ) {
		$out[] = array(
			'id'      => (int) $row->id,
			'name'    => (string) $row->member_name,
			'room_id' => (int) $row->room_id,
			'room'    => $rooms[ (int) $row->room_id ] ?? '',
			'out_at'  => (string) ( $row->out_at ?? '' ),
		);
	}
	return $out;
}

/**
 * The ticks of a roll call: check-in id => who ticked.
 *
 * @param int $rollcall_id Roll call id.
 * @return array<int, string>
 */
function chkm_rollcall_marks( $rollcall_id ) {
	global $wpdb;
	$table = chkm_table( 'rollcall_marks' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT checkin_id, marked_name FROM {$table} WHERE rollcall_id = %d", absint( $rollcall_id ) ) );
	$out  = array();
	foreach ( $rows as $row ) {
		$out[ (int) $row->checkin_id ] = (string) $row->marked_name;
	}
	return $out;
}

/**
 * Tick someone here, or take the tick back.
 *
 * @param object $event      Event row.
 * @param object $rollcall   Roll call row (open).
 * @param int    $checkin_id Check-in id.
 * @param bool   $here       Here (true) or not after all.
 * @param string $when       When it was ticked (UTC, Y-m-d H:i:s), for ticks sent from offline.
 * @return bool
 */
function chkm_rollcall_mark( $event, $rollcall, $checkin_id, $here, $when = '' ) {
	global $wpdb;
	$checkin_id = absint( $checkin_id );
	$ids        = wp_list_pluck( chkm_rollcall_people( $event, $rollcall ), 'id' );
	if ( ! in_array( $checkin_id, array_map( 'intval', $ids ), true ) ) {
		return false;
	}
	$table = chkm_table( 'rollcall_marks' );
	if ( ! $here ) {
		return false !== $wpdb->delete(
			$table,
			array(
				'rollcall_id' => (int) $rollcall->id,
				'checkin_id'  => $checkin_id,
			)
		);
	}
	list( $user, $name ) = chkm_rollcall_actor();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return false !== $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (rollcall_id, event_id, checkin_id, marked_by, marked_name, marked_at) VALUES (%d, %d, %d, %d, %s, %s)", (int) $rollcall->id, absint( $event->id ), $checkin_id, $user, mb_substr( $name, 0, 191 ), '' !== $when ? $when : current_time( 'mysql', true ) ) );
}

/**
 * End a roll call, keeping its numbers.
 *
 * @param object $event    Event row.
 * @param object $rollcall Roll call row.
 * @return array The tally (see chkm_rollcall_tally()).
 */
function chkm_end_rollcall( $event, $rollcall ) {
	global $wpdb;
	$tally            = chkm_rollcall_tally( chkm_rollcall_people( $event, $rollcall ), chkm_rollcall_marks( $rollcall->id ) );
	list( , $name )   = chkm_rollcall_actor();
	$wpdb->update(
		chkm_table( 'rollcalls' ),
		array(
			'ended_at'   => current_time( 'mysql', true ),
			'ended_name' => mb_substr( $name, 0, 191 ),
			'expected'   => $tally['expected'],
			'accounted'  => $tally['accounted'],
		),
		array( 'id' => (int) $rollcall->id )
	);
	if ( ! empty( $event->workspace_id ) ) {
		chkm_log(
			'rollcall_ended',
			(int) $event->workspace_id,
			'event',
			(int) $event->id,
			array(
				'expected'  => $tally['expected'],
				'accounted' => $tally['accounted'],
				'missing'   => array_values( wp_list_pluck( $tally['missing'], 'name' ) ),
			)
		);
	}
	return $tally;
}

/**
 * The roll call as the screen shows it, for the person looking: their rooms'
 * people, ticks, and the totals for everyone.
 *
 * @param object $event    Event row.
 * @param object $rollcall Roll call row.
 * @return array
 */
function chkm_rollcall_state( $event, $rollcall ) {
	$people = chkm_rollcall_people( $event, $rollcall );
	$marks  = chkm_rollcall_marks( $rollcall->id );
	$all    = chkm_rollcall_tally( $people, $marks );
	$limits = chkm_event_room_limits( $event );
	$mine   = array_values(
		array_filter(
			$people,
			function ( $person ) use ( $limits ) {
				return chkm_room_limit_allows( $limits, $person['room_id'] );
			}
		)
	);
	$tz     = chkm_site_timezone();
	$format = get_option( 'time_format', 'g:i a' );
	foreach ( $mine as $i => $person ) {
		$mine[ $i ]['by']  = $marks[ $person['id'] ] ?? '';
		$mine[ $i ]['out'] = '' !== $person['out_at'] ? chkm_format_utc( $person['out_at'], $tz, $format ) : '';
		unset( $mine[ $i ]['out_at'] );
	}
	return array(
		'id'        => (int) $rollcall->id,
		'expected'  => $all['expected'],
		'accounted' => $all['accounted'],
		'missing'   => count( $all['missing'] ),
		'limited'   => (bool) $limits,
		'people'    => $mine,
	);
}

// ---------------------------------------------------------------------------
// Screen
// ---------------------------------------------------------------------------

/**
 * The roll call screen.
 *
 * @param object $event Event row.
 */
function chkm_render_rollcall( $event ) {
	$rollcall = chkm_open_rollcall( $event );
	?>
	<div class="chkm-section chkm-rollcall">
		<p><a href="<?php echo esc_url( chkm_checkin_page_url( $event ) ); ?>">&larr; <?php esc_html_e( 'Back to check-in', 'checkmate-checkin' ); ?></a></p>
		<h2><?php esc_html_e( 'Roll call', 'checkmate-checkin' ); ?></h2>
		<?php if ( ! $rollcall ) : ?>
			<p><?php esc_html_e( 'For a fire drill or an emergency: once everyone is at the meeting point, start a roll call and tick each person you can see. Everyone running it sees who is still missing.', 'checkmate-checkin' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php chkm_checkin_form_fields( $event, 'chkm_rollcall' ); ?>
				<input type="hidden" name="op" value="start">
				<button type="submit" class="chkm-button chkm-danger chkm-rollcall-start"><?php esc_html_e( 'Start roll call', 'checkmate-checkin' ); ?></button>
			</form>
			<?php chkm_render_last_rollcall( $event ); ?>
		</div>
			<?php
			return;
		endif;
		$state = chkm_rollcall_state( $event, $rollcall );
		chkm_page_script( CHKM_URL . 'assets/roll-call.js?ver=' . CHKM_VERSION . '.' . (int) @filemtime( CHKM_DIR . 'assets/roll-call.js' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file just gets no time.
		$post_url = admin_url( 'admin-post.php' );
		?>
		<div class="chkm-rollcall-live" data-chkm-rollcall="<?php echo esc_attr( (string) $rollcall->id ); ?>" data-url="<?php echo esc_url( $post_url ); ?>" data-event="<?php echo esc_attr( (string) $event->id ); ?>" data-nonce="<?php echo esc_attr( is_user_logged_in() ? wp_create_nonce( 'chkm_checkin_' . $event->id ) : '' ); ?>" data-app="<?php echo empty( $GLOBALS['chkm_in_app'] ) ? '' : '1'; ?>" data-t="<?php echo esc_attr( (string) wp_json_encode( chkm_rollcall_strings() ) ); ?>">
			<p class="chkm-rollcall-total <?php echo $state['missing'] ? 'chkm-alert' : 'chkm-ok'; ?>" role="status" aria-live="polite">
				<?php
				/* translators: 1: people accounted for, 2: people expected, 3: people missing */
				echo esc_html( sprintf( __( '%1$d of %2$d accounted for. Missing: %3$d', 'checkmate-checkin' ), $state['accounted'], $state['expected'], $state['missing'] ) );
				?>
			</p>
			<?php if ( $state['limited'] ) : ?>
				<p class="chkm-note"><?php esc_html_e( 'You see the people of your rooms. The total counts everyone.', 'checkmate-checkin' ); ?></p>
			<?php endif; ?>
			<p class="chkm-note">
				<?php
				/* translators: 1: who started it, 2: time */
				echo esc_html( sprintf( __( 'Started by %1$s at %2$s. Tap each person you can see.', 'checkmate-checkin' ), $rollcall->started_name, chkm_format_utc( $rollcall->started_at, chkm_site_timezone(), get_option( 'time_format', 'g:i a' ) ) ) );
				?>
			</p>
			<?php
			$room = null;
			foreach ( $state['people'] as $person ) :
				if ( $room !== $person['room'] ) :
					if ( null !== $room ) {
						echo '</ul>';
					}
					$room = $person['room'];
					echo '<h3>' . esc_html( '' !== $room ? $room : __( 'No room', 'checkmate-checkin' ) ) . '</h3><ul class="chkm-rollcall-list">';
				endif;
				$done = '' !== $person['out'] || '' !== $person['by'];
				?>
				<li class="chkm-rollcall-person<?php echo $done ? ' is-here' : ''; ?>" data-id="<?php echo esc_attr( (string) $person['id'] ); ?>">
					<form method="post" action="<?php echo esc_url( $post_url ); ?>">
						<?php chkm_checkin_form_fields( $event, 'chkm_rollcall' ); ?>
						<input type="hidden" name="op" value="mark">
						<input type="hidden" name="checkin" value="<?php echo esc_attr( (string) $person['id'] ); ?>">
						<input type="hidden" name="here" value="<?php echo '' !== $person['by'] ? '0' : '1'; ?>">
						<button type="submit" class="chkm-rollcall-tick" aria-pressed="<?php echo $done ? 'true' : 'false'; ?>" <?php disabled( '' !== $person['out'] ); ?>>
							<span class="chkm-rollcall-box" aria-hidden="true"><?php echo $done ? '&#10003;' : ''; ?></span>
							<strong><?php echo esc_html( $person['name'] ); ?></strong>
							<small class="chkm-rollcall-by">
								<?php
								if ( '' !== $person['out'] ) {
									/* translators: %s: time */
									echo esc_html( sprintf( __( 'Checked out at %s', 'checkmate-checkin' ), $person['out'] ) );
								} elseif ( '' !== $person['by'] ) {
									/* translators: %s: who ticked */
									echo esc_html( sprintf( __( 'Here (%s)', 'checkmate-checkin' ), $person['by'] ) );
								}
								?>
							</small>
						</button>
					</form>
				</li>
				<?php
			endforeach;
			if ( null !== $room ) {
				echo '</ul>';
			}
			if ( ! $state['people'] ) {
				echo '<p>' . esc_html__( 'Nobody is checked in.', 'checkmate-checkin' ) . '</p>';
			}
			?>
			<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="chkm-rollcall-end">
				<?php chkm_checkin_form_fields( $event, 'chkm_rollcall' ); ?>
				<input type="hidden" name="op" value="end">
				<button type="submit" class="chkm-button chkm-button-secondary"><?php esc_html_e( 'End roll call', 'checkmate-checkin' ); ?></button>
			</form>
		</div>
	</div>
	<?php
}

/**
 * Words the roll call script fills in.
 *
 * @return array<string, string>
 */
function chkm_rollcall_strings() {
	return array(
		/* translators: 1: people accounted for, 2: people expected, 3: people missing */
		'total'  => __( '%1$d of %2$d accounted for. Missing: %3$d', 'checkmate-checkin' ),
		/* translators: %s: who ticked */
		'here'   => __( 'Here (%s)', 'checkmate-checkin' ),
		'failed' => __( 'Not saved: check the connection and tap again.', 'checkmate-checkin' ),
		'ended'  => __( 'This roll call has ended.', 'checkmate-checkin' ),
	);
}

/**
 * The last roll call of this session that ended, if any.
 *
 * @param object $event Event row.
 */
function chkm_render_last_rollcall( $event ) {
	global $wpdb;
	$table = chkm_table( 'rollcalls' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$last = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND session_date = %s AND ended_at IS NOT NULL ORDER BY id DESC LIMIT 1", absint( $event->id ), chkm_event_session_date( $event ) ) );
	if ( ! $last ) {
		return;
	}
	echo '<p class="chkm-note">';
	/* translators: 1: time, 2: accounted for, 3: expected, 4: who ended it */
	echo esc_html( sprintf( __( 'Last roll call ended at %1$s: %2$d of %3$d accounted for (%4$s).', 'checkmate-checkin' ), chkm_format_utc( $last->ended_at, chkm_site_timezone(), get_option( 'time_format', 'g:i a' ) ), (int) $last->accounted, (int) $last->expected, $last->ended_name ) );
	echo '</p>';
}

/**
 * A banner on staff screens while a roll call is open.
 *
 * @param object $event Event row.
 */
function chkm_render_rollcall_banner( $event ) {
	if ( ! chkm_may_roll_call( $event ) ) {
		return;
	}
	$rollcall = chkm_open_rollcall( $event );
	if ( ! $rollcall ) {
		return;
	}
	$state = chkm_rollcall_state( $event, $rollcall );
	echo '<p class="chkm-alert chkm-rollcall-banner"><a href="' . esc_url( chkm_rollcall_url( $event ) ) . '"><strong>' . esc_html__( 'Roll call in progress', 'checkmate-checkin' ) . '</strong> ';
	/* translators: %d: people missing */
	echo esc_html( sprintf( __( 'Missing: %d. Open it', 'checkmate-checkin' ), $state['missing'] ) );
	echo '</a></p>';
}

add_action( 'admin_post_chkm_rollcall', 'chkm_handle_rollcall' );
add_action( 'admin_post_nopriv_chkm_rollcall', 'chkm_handle_rollcall' );
/** Form handler: start, tick, end; with ajax=1 answers JSON. */
function chkm_handle_rollcall() {
	$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event().
	$event = chkm_checkin_posted_event( $post );
	$ajax  = ! empty( $post['ajax'] );
	if ( ! chkm_may_roll_call( $event ) ) {
		if ( $ajax ) {
			wp_send_json( array( 'error' => 'not_allowed' ), 403 );
		}
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$op       = sanitize_key( (string) ( $post['op'] ?? '' ) );
	$args     = array( 'chkm_view' => 'rollcall' );
	$rollcall = 'start' === $op ? chkm_start_rollcall( $event ) : chkm_open_rollcall( $event );
	if ( ! $rollcall ) {
		if ( $ajax ) {
			wp_send_json( array( 'ended' => true ) );
		}
		chkm_checkin_redirect( $event, $args );
	}
	if ( 'mark' === $op ) {
		chkm_rollcall_mark( $event, $rollcall, absint( $post['checkin'] ?? 0 ), ! empty( $post['here'] ) );
	} elseif ( 'end' === $op ) {
		chkm_end_rollcall( $event, $rollcall );
		chkm_checkin_redirect( $event, $args );
	}
	if ( $ajax ) {
		wp_send_json( chkm_rollcall_state( $event, $rollcall ) );
	}
	chkm_checkin_redirect( $event, $args );
}
