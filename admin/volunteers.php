<?php
/**
 * Volunteer scheduling on an activity's edit screen (CheckMate → Activities):
 * the positions it needs, and who serves on each date. Needs the volunteers
 * module and schedule_volunteers in the activity's workspace.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the current user schedules volunteers for an activity.
 *
 * @param object|null $event Event row.
 * @return bool
 */
function chkm_may_schedule( $event ) {
	if ( ! $event || ! chkm_can_in_event( 'schedule_volunteers', $event ) ) {
		return false;
	}
	$ws = chkm_event_workspace( $event );
	return $ws && chkm_workspace_has_module( $ws, 'volunteers' );
}

/**
 * Address of an activity's volunteer section.
 *
 * @param object $event  Event row.
 * @param string $date   Date shown (Y-m-d), or ''.
 * @param string $notice Notice flag.
 * @return string
 */
function chkm_volunteers_admin_url( $event, $date = '', $notice = '' ) {
	return chkm_events_admin_url(
		array_filter(
			[
				'action'      => 'edit',
				'event'       => (int) $event->id,
				'vdate'       => $date,
				'chkm_notice' => $notice,
			]
		)
	) . '#chkm-volunteers';
}

add_action( 'admin_post_chkm_volunteers', 'chkm_handle_volunteers' );
/** Form handler: positions and shifts of an activity. */
function chkm_handle_volunteers() {
	check_admin_referer( 'chkm_volunteers' );
	$post  = wp_unslash( $_POST );
	$event = chkm_get_event( absint( $post['event_id'] ?? 0 ) );
	if ( ! chkm_may_schedule( $event ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$date = chkm_sanitize_date( $post['vdate'] ?? '' );
	$op   = sanitize_key( (string) ( $post['op'] ?? '' ) );
	$back = function ( $notice ) use ( $event, $date ) {
		wp_safe_redirect( chkm_volunteers_admin_url( $event, $date, $notice ) );
		exit;
	};
	switch ( $op ) {
		case 'save_position':
			$id = chkm_save_position( $event, $post, absint( $post['position_id'] ?? 0 ) );
			if ( $id ) {
				chkm_log( 'position_saved', (int) $event->workspace_id, 'position', $id, [ 'name' => sanitize_text_field( (string) ( $post['name'] ?? '' ) ) ] );
			}
			$back( $id ? 'position_saved' : 'position_name' );
			break;
		case 'delete_position':
			$id = absint( $post['position_id'] ?? 0 );
			if ( chkm_delete_position( $event, $id ) ) {
				chkm_log( 'position_deleted', (int) $event->workspace_id, 'position', $id );
			}
			$back( 'position_deleted' );
			break;
		case 'assign':
			$position = chkm_get_position( absint( $post['position_id'] ?? 0 ) );
			if ( ! $position || (int) $position->event_id !== (int) $event->id ) {
				$back( 'shift_error' );
			}
			$made = chkm_schedule_volunteer( $position, absint( $post['user_id'] ?? 0 ), $date );
			$back( is_wp_error( $made ) ? 'shift_' . $made->get_error_code() : 'shift_assigned' );
			break;
		case 'unassign':
			$shift = chkm_get_shift( absint( $post['shift_id'] ?? 0 ) );
			if ( $shift && (int) $shift->event_id === (int) $event->id ) {
				chkm_remove_shift( $shift );
			}
			$back( 'shift_removed' );
			break;
	}
	$back( '' );
}

/**
 * Notices of the volunteer section.
 *
 * @return array<string, array{0: string, 1: string}>
 */
function chkm_volunteer_notices() {
	return [
		'position_saved'   => [ 'success', __( 'Position saved.', 'checkmate-checkin' ) ],
		'position_deleted' => [ 'success', __( 'Position deleted, with its shifts.', 'checkmate-checkin' ) ],
		'position_name'    => [ 'error', __( 'Give the position a name.', 'checkmate-checkin' ) ],
		'shift_assigned'   => [ 'success', __( 'Scheduled. They were emailed to accept or decline.', 'checkmate-checkin' ) ],
		'shift_removed'    => [ 'success', __( 'Taken off the schedule. They were told.', 'checkmate-checkin' ) ],
		'shift_date'       => [ 'error', __( 'The activity does not meet that day.', 'checkmate-checkin' ) ],
		'shift_person'     => [ 'error', __( 'That person does not volunteer in this workspace.', 'checkmate-checkin' ) ],
		'shift_twice'      => [ 'error', __( 'That person is already on this position that day.', 'checkmate-checkin' ) ],
		'shift_db'         => [ 'error', __( 'The shift could not be saved.', 'checkmate-checkin' ) ],
		'shift_error'      => [ 'error', __( 'That position is not part of this activity.', 'checkmate-checkin' ) ],
	];
}

/**
 * The volunteer section of an activity: positions, then the schedule of one date.
 *
 * @param object $event Event row.
 */
function chkm_render_event_volunteers( $event ) {
	if ( ! chkm_may_schedule( $event ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only routing and flags.
	$notice = isset( $_GET['chkm_notice'] ) ? sanitize_key( $_GET['chkm_notice'] ) : '';
	$date   = isset( $_GET['vdate'] ) ? chkm_sanitize_date( sanitize_text_field( wp_unslash( $_GET['vdate'] ) ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$dates = chkm_event_upcoming_dates( $event, 12 );
	if ( '' === $date || ! chkm_event_meets_on( $event, $date ) ) {
		$date = $dates ? $dates[0] : '';
	}
	$positions = chkm_get_positions( (int) $event->id );
	$notices   = chkm_volunteer_notices();
	$hidden    = function ( $op ) use ( $event, $date ) {
		echo '<input type="hidden" name="action" value="chkm_volunteers">';
		echo '<input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
		echo '<input type="hidden" name="event_id" value="' . esc_attr( (string) $event->id ) . '">';
		echo '<input type="hidden" name="vdate" value="' . esc_attr( $date ) . '">';
		wp_nonce_field( 'chkm_volunteers' );
		chkm_in_app_field();
	};
	?>
	<h2 id="chkm-volunteers"><?php esc_html_e( 'Volunteers', 'checkmate-checkin' ); ?></h2>
	<?php if ( isset( $notices[ $notice ] ) ) : ?>
		<div class="notice notice-<?php echo esc_attr( $notices[ $notice ][0] ); ?> inline"><p><?php echo esc_html( $notices[ $notice ][1] ); ?></p></div>
	<?php endif; ?>
	<h3><?php esc_html_e( 'Positions', 'checkmate-checkin' ); ?></h3>
	<p class="description"><?php esc_html_e( 'What this activity needs each time it meets, for example Greeter x 2.', 'checkmate-checkin' ); ?></p>
	<table class="widefat striped chkm-positions">
		<thead><tr>
			<th><?php esc_html_e( 'Position', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'People needed', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Order', 'checkmate-checkin' ); ?></th>
			<th></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $positions as $position ) : ?>
			<?php $form_id = 'chkm-position-' . (int) $position->id; ?>
			<tr>
				<td><input type="text" name="name" maxlength="100" required form="<?php echo esc_attr( $form_id ); ?>" value="<?php echo esc_attr( $position->name ); ?>" aria-label="<?php esc_attr_e( 'Position', 'checkmate-checkin' ); ?>"></td>
				<td><input type="number" name="needed" min="1" max="99" class="small-text" form="<?php echo esc_attr( $form_id ); ?>" value="<?php echo esc_attr( (string) $position->needed ); ?>" aria-label="<?php esc_attr_e( 'People needed', 'checkmate-checkin' ); ?>"></td>
				<td><input type="number" name="sort_order" class="small-text" form="<?php echo esc_attr( $form_id ); ?>" value="<?php echo esc_attr( (string) $position->sort_order ); ?>" aria-label="<?php esc_attr_e( 'Order', 'checkmate-checkin' ); ?>"></td>
				<td>
					<form id="<?php echo esc_attr( $form_id ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
						<?php $hidden( 'save_position' ); ?>
						<input type="hidden" name="position_id" value="<?php echo esc_attr( (string) $position->id ); ?>">
						<button type="submit" class="button"><?php esc_html_e( 'Save', 'checkmate-checkin' ); ?></button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
						<?php $hidden( 'delete_position' ); ?>
						<input type="hidden" name="position_id" value="<?php echo esc_attr( (string) $position->id ); ?>">
						<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete', 'checkmate-checkin' ); ?></button>
					</form>
				</td>
			</tr>
		<?php endforeach; ?>
			<tr>
				<td><input type="text" name="name" maxlength="100" form="chkm-position-new" placeholder="<?php esc_attr_e( 'Greeter', 'checkmate-checkin' ); ?>" aria-label="<?php esc_attr_e( 'New position', 'checkmate-checkin' ); ?>"></td>
				<td><input type="number" name="needed" min="1" max="99" class="small-text" form="chkm-position-new" value="1" aria-label="<?php esc_attr_e( 'People needed', 'checkmate-checkin' ); ?>"></td>
				<td><input type="number" name="sort_order" class="small-text" form="chkm-position-new" value="<?php echo esc_attr( (string) count( $positions ) ); ?>" aria-label="<?php esc_attr_e( 'Order', 'checkmate-checkin' ); ?>"></td>
				<td>
					<form id="chkm-position-new" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php $hidden( 'save_position' ); ?>
						<button type="submit" class="button"><?php esc_html_e( 'Add position', 'checkmate-checkin' ); ?></button>
					</form>
				</td>
			</tr>
		</tbody>
	</table>

	<?php if ( ! $positions ) : ?>
		<?php return; ?>
	<?php endif; ?>
	<h3><?php esc_html_e( 'Schedule', 'checkmate-checkin' ); ?></h3>
	<?php if ( ! $dates ) : ?>
		<p><?php esc_html_e( 'This activity has no dates coming up. Give it a start date, or make it repeat weekly.', 'checkmate-checkin' ); ?></p>
		<?php return; ?>
	<?php endif; ?>
	<form method="get" action="<?php echo esc_url( chkm_manage_in_app() ? chkm_app_url() : admin_url( 'admin.php' ) ); ?>">
		<?php chkm_screen_get_fields( 'chkm-events', 'activities' ); ?>
		<input type="hidden" name="action" value="edit">
		<input type="hidden" name="event" value="<?php echo esc_attr( (string) $event->id ); ?>">
		<label for="chkm-vdate"><?php esc_html_e( 'Date', 'checkmate-checkin' ); ?></label>
		<select id="chkm-vdate" name="vdate" onchange="this.form.submit()">
			<?php foreach ( $dates as $day ) : ?>
				<option value="<?php echo esc_attr( $day ); ?>" <?php selected( $date, $day ); ?>><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $day . ' 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<noscript><button type="submit" class="button"><?php esc_html_e( 'Show', 'checkmate-checkin' ); ?></button></noscript>
	</form>
	<?php
	$shifts   = chkm_get_shifts(
		[
			'event_id'     => (int) $event->id,
			'session_date' => $date,
		]
	);
	$people   = chkm_schedulable_people( (int) $event->workspace_id );
	$statuses = chkm_shift_statuses();
	?>
	<table class="widefat striped chkm-schedule">
		<thead><tr>
			<th><?php esc_html_e( 'Position', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Scheduled', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Add someone', 'checkmate-checkin' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $positions as $position ) : ?>
			<?php
			$mine   = array_filter(
				$shifts,
				function ( $shift ) use ( $position ) {
					return (int) $shift->position_id === (int) $position->id;
				}
			);
			$filled = count(
				array_filter(
					$mine,
					function ( $shift ) {
						return 'declined' !== $shift->status;
					}
				)
			);
			?>
			<tr>
				<td>
					<strong><?php echo esc_html( $position->name ); ?></strong><br>
					<span class="<?php echo $filled < (int) $position->needed ? 'chkm-short' : 'chkm-filled'; ?>">
						<?php
						/* translators: 1: people scheduled, 2: people needed */
						echo esc_html( sprintf( __( '%1$d of %2$d', 'checkmate-checkin' ), $filled, (int) $position->needed ) );
						?>
					</span>
				</td>
				<td>
					<?php if ( ! $mine ) : ?>
						<span class="description"><?php esc_html_e( 'Nobody yet.', 'checkmate-checkin' ); ?></span>
					<?php endif; ?>
					<ul class="chkm-shift-list">
					<?php foreach ( $mine as $shift ) : ?>
						<li>
							<?php echo esc_html( (string) $shift->display_name ); ?>
							<em>(<?php echo esc_html( $statuses[ $shift->status ] ?? $shift->status ); ?>)</em>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
								<?php $hidden( 'unassign' ); ?>
								<input type="hidden" name="shift_id" value="<?php echo esc_attr( (string) $shift->id ); ?>">
								<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></button>
							</form>
						</li>
					<?php endforeach; ?>
					</ul>
				</td>
				<td>
					<?php if ( ! $people ) : ?>
						<span class="description"><?php esc_html_e( 'Nobody in this workspace has a role that sees their own shifts.', 'checkmate-checkin' ); ?></span>
					<?php else : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php $hidden( 'assign' ); ?>
							<input type="hidden" name="position_id" value="<?php echo esc_attr( (string) $position->id ); ?>">
							<select name="user_id" aria-label="<?php esc_attr_e( 'Person', 'checkmate-checkin' ); ?>">
								<?php foreach ( $people as $person ) : ?>
									<?php $warn = chkm_person_shift_warnings( (int) $person->user_id, $date ); ?>
									<option value="<?php echo esc_attr( (string) $person->user_id ); ?>"><?php echo esc_html( $person->display_name . ( $warn ? ' — ' . implode( '; ', $warn ) : '' ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<button type="submit" class="button"><?php esc_html_e( 'Schedule', 'checkmate-checkin' ); ?></button>
						</form>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<p class="description"><?php esc_html_e( 'A warning after a name means that person blocked out the day or is already serving. They get an email to accept or decline, and a reminder the day before.', 'checkmate-checkin' ); ?></p>
	<?php
}
