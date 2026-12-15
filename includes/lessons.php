<?php
/**
 * Lessons and notes: what a room did today, and notes about a child's day,
 * shown to the family as the day's report.
 *
 * Staff open **Lesson and notes** under the staff buttons on an activity's
 * screen, choose a room, write what the room did (a title and a few lines)
 * and add short notes about a child (a meal, a nap, the toilet, their mood or
 * anything else). Each note is shared with the family unless staff tick
 * "Only for staff". The family sees the room's lesson and their child's
 * shared notes under the child's name on the app's Home, for the day of the
 * session.
 *
 * Lessons and notes follow the attendance they belong to: Keep old records
 * (attendance), erasing a family (its children's notes), and deleting an
 * activity with its history or a workspace.
 *
 * @package CheckMate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Longest note about a child. */
define( 'CHKM_CHILD_NOTE_MAX', 500 );

/**
 * Kinds of note about a child.
 *
 * @return array<string, string>
 */
function chkm_child_note_kinds() {
	return array(
		'note'   => __( 'Note', 'checkmate-checkin' ),
		'meal'   => __( 'Meal or snack', 'checkmate-checkin' ),
		'nap'    => __( 'Nap', 'checkmate-checkin' ),
		'toilet' => __( 'Diaper or toilet', 'checkmate-checkin' ),
		'mood'   => __( 'Mood', 'checkmate-checkin' ),
	);
}

/**
 * Whether the current person (or staff station) may write lessons and notes.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_may_write_lessons( $event ) {
	return chkm_can_in_event( 'run_station', $event ) || chkm_can_in_event( 'check_out', $event );
}

/**
 * The URL of the lesson screen.
 *
 * @param object $event   Event row.
 * @param int    $room_id Room, or 0.
 * @return string
 */
function chkm_lesson_url( $event, $room_id = 0 ) {
	$args = array( 'chkm_view' => 'lesson' );
	if ( $room_id ) {
		$args['chkm_room'] = (int) $room_id;
	}
	return add_query_arg( $args, chkm_checkin_page_url( $event ) );
}

/**
 * A room's lesson for a session.
 *
 * @param int    $event_id     Event id.
 * @param string $session_date Y-m-d.
 * @param int    $room_id      Room id, or 0 for the whole activity.
 * @return object|null
 */
function chkm_get_lesson( $event_id, $session_date, $room_id ) {
	global $wpdb;
	$table = chkm_table( 'lessons' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND session_date = %s AND room_id = %d", absint( $event_id ), (string) $session_date, absint( $room_id ) ) );
}

/**
 * Save a room's lesson for the current session (empty title and text removes it).
 *
 * @param object $event   Event row.
 * @param int    $room_id Room, or 0.
 * @param string $title   Title.
 * @param string $body    What the room did.
 * @param int    $user    Who wrote it (0 for a station).
 * @param string $by      Their name.
 * @return bool
 */
function chkm_save_lesson( $event, $room_id, $title, $body, $user, $by ) {
	global $wpdb;
	$table   = chkm_table( 'lessons' );
	$session = chkm_event_session_date( $event );
	$title   = mb_substr( trim( sanitize_text_field( (string) $title ) ), 0, 191 );
	$body    = mb_substr( trim( sanitize_textarea_field( (string) $body ) ), 0, 2000 );
	$have    = chkm_get_lesson( $event->id, $session, $room_id );
	if ( '' === $title && '' === $body ) {
		if ( $have ) {
			$wpdb->delete( $table, array( 'id' => (int) $have->id ) );
		}
		return true;
	}
	$row = array(
		'title'        => $title,
		'body'         => $body,
		'written_by'   => $user ? absint( $user ) : null,
		'written_name' => mb_substr( (string) $by, 0, 191 ),
		'updated_at'   => current_time( 'mysql', true ),
	);
	if ( $have ) {
		return false !== $wpdb->update( $table, $row, array( 'id' => (int) $have->id ) );
	}
	return (bool) $wpdb->insert(
		$table,
		array_merge(
			$row,
			array(
				'workspace_id' => absint( $event->workspace_id ?? 0 ),
				'event_id'     => absint( $event->id ),
				'session_date' => $session,
				'room_id'      => absint( $room_id ),
			)
		)
	);
}

/**
 * Add a note about a checked-in child.
 *
 * @param object $event   Event row.
 * @param object $checkin Check-in row.
 * @param string $kind    One of chkm_child_note_kinds().
 * @param string $body    The note.
 * @param bool   $shared  Shown to the family.
 * @param int    $user    Who wrote it (0 for a station).
 * @param string $by      Their name.
 * @return int|false New note id.
 */
function chkm_add_child_note( $event, $checkin, $kind, $body, $shared, $user, $by ) {
	global $wpdb;
	$kind = isset( chkm_child_note_kinds()[ $kind ] ) ? $kind : 'note';
	$body = mb_substr( trim( sanitize_text_field( (string) $body ) ), 0, CHKM_CHILD_NOTE_MAX );
	if ( '' === $body || (int) $checkin->event_id !== (int) $event->id ) {
		return false;
	}
	$ok = $wpdb->insert(
		chkm_table( 'child_notes' ),
		array(
			'workspace_id'  => absint( $event->workspace_id ?? 0 ),
			'event_id'      => absint( $event->id ),
			'attendance_id' => absint( $checkin->id ),
			'household_id'  => ! empty( $checkin->household_id ) ? absint( $checkin->household_id ) : null,
			'kind'          => $kind,
			'body'          => $body,
			'shared'        => $shared ? 1 : 0,
			'written_by'    => $user ? absint( $user ) : null,
			'written_name'  => mb_substr( (string) $by, 0, 191 ),
			'created_at'    => current_time( 'mysql', true ),
		)
	);
	return $ok ? (int) $wpdb->insert_id : false;
}

/**
 * Notes about some check-ins, oldest first.
 *
 * @param int[] $checkin_ids Check-in ids.
 * @param bool  $shared_only Only those shared with families.
 * @return array<int, object[]> By check-in id.
 */
function chkm_get_child_notes( array $checkin_ids, $shared_only = false ) {
	global $wpdb;
	$ids = array_filter( array_map( 'absint', $checkin_ids ) );
	if ( ! $ids ) {
		return array();
	}
	$table = chkm_table( 'child_notes' );
	$in    = implode( ',', $ids );
	$where = $shared_only ? 'AND shared = 1' : '';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table(); $in holds integers only; $where is fixed.
	$rows = (array) $wpdb->get_results( "SELECT * FROM {$table} WHERE attendance_id IN ({$in}) {$where} ORDER BY id ASC" );
	$out  = array();
	foreach ( $rows as $row ) {
		$out[ (int) $row->attendance_id ][] = $row;
	}
	return $out;
}

/**
 * Check-ins of this session in a room (or every room the person may see,
 * with room 0), still here or already gone, one per person (sorted by name).
 *
 * @param object $event   Event row.
 * @param int    $room_id Room, or 0.
 * @return object[]
 */
function chkm_lesson_checkins( $event, $room_id ) {
	global $wpdb;
	$table  = chkm_table( 'attendance' );
	$limits = chkm_event_room_limits( $event );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND action = 'check_in' AND session_date = %s ORDER BY member_name ASC, id ASC", absint( $event->id ), chkm_event_session_date( $event ) ) );
	// A child checked in twice today (picked up, then back) is listed once, by the latest check-in.
	$latest = array();
	foreach ( $rows as $row ) {
		if ( $limits && ! in_array( (int) $row->room_id, $limits, true ) ) {
			continue;
		}
		if ( $room_id && (int) $row->room_id !== (int) $room_id ) {
			continue;
		}
		$who = ! empty( $row->member_id ) ? 'm' . (int) $row->member_id : 'n' . strtolower( (string) $row->member_name );
		if ( ! isset( $latest[ $who ] ) || (int) $row->id > (int) $latest[ $who ]->id ) {
			$latest[ $who ] = $row;
		}
	}
	return array_values( $latest );
}

/**
 * Who is writing, for the record.
 *
 * @return array{0: int, 1: string} User id (0 for a station) and name.
 */
function chkm_lesson_writer() {
	$station = chkm_acting_station();
	if ( $station ) {
		/* translators: %s: station name */
		return array( 0, sprintf( __( 'Station %s', 'checkmate-checkin' ), $station->label ) );
	}
	return array( get_current_user_id(), wp_get_current_user()->display_name );
}

/**
 * The lesson and notes screen.
 *
 * @param object $event Event row.
 */
function chkm_render_lesson_screen( $event ) {
	$rooms  = array();
	$limits = chkm_event_room_limits( $event );
	foreach ( chkm_event_rooms( $event ) as $room ) {
		if ( ! $limits || in_array( (int) $room->id, $limits, true ) ) {
			$rooms[ (int) $room->id ] = $room;
		}
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which room to show.
	$room_id = isset( $_GET['chkm_room'] ) ? absint( $_GET['chkm_room'] ) : 0;
	if ( $rooms && ! isset( $rooms[ $room_id ] ) ) {
		$room_id = (int) key( $rooms );
	}
	if ( ! $rooms ) {
		$room_id = 0;
	}
	$lesson  = chkm_get_lesson( $event->id, chkm_event_session_date( $event ), $room_id );
	$kids    = chkm_lesson_checkins( $event, $room_id );
	$notes   = chkm_get_child_notes( wp_list_pluck( $kids, 'id' ) );
	$kinds   = chkm_child_note_kinds();
	$tz      = chkm_site_timezone();
	$time_fm = get_option( 'time_format', 'g:i a' );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a notice.
	$saved = ! empty( $_GET['chkm_saved'] );
	?>
	<div class="chkm-section chkm-lesson">
		<p><a href="<?php echo esc_url( chkm_checkin_page_url( $event ) ); ?>">&larr; <?php esc_html_e( 'Back to check-in', 'checkmate-checkin' ); ?></a></p>
		<h2><?php esc_html_e( 'Lesson and notes', 'checkmate-checkin' ); ?></h2>
		<p class="chkm-note"><?php esc_html_e( 'Families see the lesson and the notes about their child under the child\'s name in the app today.', 'checkmate-checkin' ); ?></p>
		<?php if ( $saved ) : ?>
			<p class="chkm-ok" role="status"><?php esc_html_e( 'Saved.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
		<?php if ( count( $rooms ) > 1 ) : ?>
			<p class="chkm-chips">
				<?php foreach ( $rooms as $room ) : ?>
					<a class="chkm-chip"<?php echo (int) $room->id === $room_id ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( chkm_lesson_url( $event, (int) $room->id ) ); ?>"><?php echo esc_html( $room->name ); ?></a>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-lesson-form">
			<?php chkm_checkin_form_fields( $event, 'chkm_lesson' ); ?>
			<input type="hidden" name="room_id" value="<?php echo (int) $room_id; ?>">
			<h3>
				<?php
				/* translators: %s: room */
				echo esc_html( $room_id ? sprintf( __( "Today's lesson in %s", 'checkmate-checkin' ), $rooms[ $room_id ]->name ) : __( "Today's lesson", 'checkmate-checkin' ) );
				?>
			</h3>
			<p><label for="chkm-lesson-title"><?php esc_html_e( 'Title', 'checkmate-checkin' ); ?></label>
				<input type="text" id="chkm-lesson-title" name="title" maxlength="191" value="<?php echo esc_attr( $lesson ? (string) $lesson->title : '' ); ?>" placeholder="<?php esc_attr_e( 'David and Goliath', 'checkmate-checkin' ); ?>"></p>
			<p><label for="chkm-lesson-body"><?php esc_html_e( 'What we did', 'checkmate-checkin' ); ?></label>
				<textarea id="chkm-lesson-body" name="body" rows="4" maxlength="2000" placeholder="<?php esc_attr_e( 'The story, the craft, a question to ask at home.', 'checkmate-checkin' ); ?>"><?php echo esc_textarea( $lesson ? (string) $lesson->body : '' ); ?></textarea></p>
			<?php if ( $lesson ) : ?>
				<p class="chkm-note">
					<?php
					/* translators: 1: who wrote it, 2: time */
					echo esc_html( sprintf( __( 'Last saved by %1$s at %2$s.', 'checkmate-checkin' ), (string) $lesson->written_name, chkm_format_utc( $lesson->updated_at, $tz, $time_fm ) ) );
					?>
				</p>
			<?php endif; ?>
			<p><button type="submit" class="chkm-button"><?php esc_html_e( 'Save lesson', 'checkmate-checkin' ); ?></button></p>
		</form>

		<h3><?php esc_html_e( 'Notes about a child', 'checkmate-checkin' ); ?></h3>
		<?php if ( ! $kids ) : ?>
			<p><?php esc_html_e( 'Nobody has checked in here today yet.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
		<ul class="chkm-roster chkm-lesson-kids">
			<?php foreach ( $kids as $kid ) : ?>
				<li class="chkm-roster-item">
					<details class="chkm-roster-row">
						<summary class="chkm-roster-head">
							<span class="chkm-roster-name"><strong><?php echo esc_html( $kid->member_name ); ?></strong></span>
							<span class="chkm-tile-count" aria-hidden="true"><?php echo (int) count( $notes[ (int) $kid->id ] ?? array() ); ?></span>
						</summary>
						<div class="chkm-roster-body">
							<?php if ( ! empty( $notes[ (int) $kid->id ] ) ) : ?>
								<ul class="chkm-child-notes">
									<?php foreach ( $notes[ (int) $kid->id ] as $note ) : ?>
										<li>
											<strong><?php echo esc_html( $kinds[ $note->kind ] ?? $note->kind ); ?>:</strong> <?php echo esc_html( $note->body ); ?>
											<span class="chkm-note">
												<?php
												echo esc_html( (string) $note->written_name . ', ' . chkm_format_utc( $note->created_at, $tz, $time_fm ) );
												echo $note->shared ? '' : ' · ' . esc_html__( 'Only for staff', 'checkmate-checkin' );
												?>
											</span>
										</li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-child-note-form">
								<?php chkm_checkin_form_fields( $event, 'chkm_child_note' ); ?>
								<input type="hidden" name="room_id" value="<?php echo (int) $room_id; ?>">
								<input type="hidden" name="checkin_id" value="<?php echo (int) $kid->id; ?>">
								<label class="screen-reader-text" for="chkm-note-kind-<?php echo (int) $kid->id; ?>"><?php esc_html_e( 'Kind of note', 'checkmate-checkin' ); ?></label>
								<select name="kind" id="chkm-note-kind-<?php echo (int) $kid->id; ?>">
									<?php foreach ( $kinds as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
								<label class="screen-reader-text" for="chkm-note-body-<?php echo (int) $kid->id; ?>"><?php esc_html_e( 'Note', 'checkmate-checkin' ); ?></label>
								<input type="text" name="body" id="chkm-note-body-<?php echo (int) $kid->id; ?>" maxlength="<?php echo (int) CHKM_CHILD_NOTE_MAX; ?>" required placeholder="<?php esc_attr_e( 'Ate all of the snack', 'checkmate-checkin' ); ?>">
								<label class="chkm-check"><input type="checkbox" name="staff_only" value="1"> <?php esc_html_e( 'Only for staff', 'checkmate-checkin' ); ?></label>
								<button type="submit" class="chkm-button chkm-button-secondary"><?php esc_html_e( 'Add note', 'checkmate-checkin' ); ?></button>
							</form>
						</div>
					</details>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php
}

add_action( 'admin_post_chkm_lesson', 'chkm_handle_lesson' );
add_action( 'admin_post_nopriv_chkm_lesson', 'chkm_handle_lesson' );
/** Form handler: save a room's lesson. */
function chkm_handle_lesson() {
	$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event().
	$event = chkm_checkin_posted_event( $post );
	if ( ! chkm_may_write_lessons( $event ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$room_id           = chkm_lesson_posted_room( $event, $post );
	list( $user, $by ) = chkm_lesson_writer();
	chkm_save_lesson( $event, $room_id, $post['title'] ?? '', $post['body'] ?? '', $user, $by );
	chkm_checkin_redirect(
		$event,
		array(
			'chkm_view'  => 'lesson',
			'chkm_room'  => $room_id,
			'chkm_saved' => 1,
		)
	);
}

add_action( 'admin_post_chkm_child_note', 'chkm_handle_child_note' );
add_action( 'admin_post_nopriv_chkm_child_note', 'chkm_handle_child_note' );
/** Form handler: add a note about a child. */
function chkm_handle_child_note() {
	$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event().
	$event = chkm_checkin_posted_event( $post );
	if ( ! chkm_may_write_lessons( $event ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$room_id = chkm_lesson_posted_room( $event, $post );
	$args    = array(
		'chkm_view' => 'lesson',
		'chkm_room' => $room_id,
	);
	$checkin = chkm_get_attendance( absint( $post['checkin_id'] ?? 0 ) );
	$allowed = $checkin ? wp_list_pluck( chkm_lesson_checkins( $event, 0 ), 'id' ) : array();
	if ( ! $checkin || ! in_array( (string) $checkin->id, array_map( 'strval', $allowed ), true ) ) {
		chkm_checkin_fail( $event, __( 'That check-in was not found.', 'checkmate-checkin' ), array(), $args );
	}
	list( $user, $by ) = chkm_lesson_writer();
	if ( ! chkm_add_child_note( $event, $checkin, is_scalar( $post['kind'] ?? null ) ? sanitize_key( (string) $post['kind'] ) : 'note', is_scalar( $post['body'] ?? null ) ? (string) $post['body'] : '', empty( $post['staff_only'] ), $user, $by ) ) {
		chkm_checkin_fail( $event, __( 'Write the note first.', 'checkmate-checkin' ), array(), $args );
	}
	$args['chkm_saved'] = 1;
	chkm_checkin_redirect( $event, $args );
}

/**
 * The room a lesson form was posted for: one of the activity's rooms the
 * person may work in, or 0 when the activity has none.
 *
 * @param object $event Event row.
 * @param array  $post  Submitted values.
 * @return int
 */
function chkm_lesson_posted_room( $event, array $post ) {
	$room_id = absint( $post['room_id'] ?? 0 );
	$limits  = chkm_event_room_limits( $event );
	$ids     = array_map( 'intval', wp_list_pluck( chkm_event_rooms( $event ), 'id' ) );
	if ( ! $ids ) {
		return 0;
	}
	if ( ! in_array( $room_id, $ids, true ) || ( $limits && ! in_array( $room_id, $limits, true ) ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	return $room_id;
}

/**
 * The day's report under a child's name on the family's Home: the room's
 * lesson and the notes shared with the family.
 *
 * @param array $item An entry of chkm_household_today().
 */
function chkm_render_child_day_report( array $item ) {
	if ( empty( $item['id'] ) || empty( $item['event'] ) ) {
		return;
	}
	$session = '' !== (string) ( $item['session'] ?? '' ) ? (string) $item['session'] : chkm_event_session_date( $item['event'] );
	$lesson  = chkm_get_lesson( (int) $item['event']->id, $session, (int) ( $item['room_id'] ?? 0 ) );
	$notes   = chkm_get_child_notes( array( (int) $item['id'] ), true )[ (int) $item['id'] ] ?? array();
	if ( ! $lesson && ! $notes ) {
		return;
	}
	$kinds = chkm_child_note_kinds();
	?>
	<details class="chkm-day-report">
		<summary><?php esc_html_e( "Today's report", 'checkmate-checkin' ); ?></summary>
		<?php if ( $lesson ) : ?>
			<p class="chkm-day-lesson">
				<?php if ( '' !== (string) $lesson->title ) : ?>
					<strong><?php echo esc_html( $lesson->title ); ?></strong><br>
				<?php endif; ?>
				<?php echo nl2br( esc_html( (string) $lesson->body ) ); ?>
			</p>
		<?php endif; ?>
		<?php if ( $notes ) : ?>
			<ul class="chkm-child-notes">
				<?php foreach ( $notes as $note ) : ?>
					<li><strong><?php echo esc_html( $kinds[ $note->kind ] ?? $note->kind ); ?>:</strong> <?php echo esc_html( $note->body ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</details>
	<?php
}

/**
 * Remove notes about a household's children (when the family is erased).
 *
 * @param int $household_id Household id.
 */
function chkm_delete_household_child_notes( $household_id ) {
	global $wpdb;
	$wpdb->delete( chkm_table( 'child_notes' ), array( 'household_id' => absint( $household_id ) ) );
}
