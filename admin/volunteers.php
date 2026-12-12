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
			array(
				'action'      => 'edit',
				'event'       => (int) $event->id,
				'vdate'       => $date,
				'chkm_notice' => $notice,
			)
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
		case 'save_positions':
			$back( chkm_save_positions_table( $event, is_array( $post['positions'] ?? null ) ? $post['positions'] : array() ) );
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
	return array(
		'positions_saved' => array( 'success', __( 'Positions saved.', 'checkmate-checkin' ) ),
		'positions_name'  => array( 'error', __( 'Positions saved, except a row with no name: give it a name and save again.', 'checkmate-checkin' ) ),
		'shift_assigned'  => array( 'success', __( 'Scheduled. They were emailed to accept or decline.', 'checkmate-checkin' ) ),
		'shift_removed'   => array( 'success', __( 'Taken off the schedule. They were told.', 'checkmate-checkin' ) ),
		'shift_date'      => array( 'error', __( 'The activity does not meet that day.', 'checkmate-checkin' ) ),
		'shift_person'    => array( 'error', __( 'That person does not volunteer in this workspace.', 'checkmate-checkin' ) ),
		'shift_twice'     => array( 'error', __( 'That person is already on this position that day.', 'checkmate-checkin' ) ),
		'shift_db'        => array( 'error', __( 'The shift could not be saved.', 'checkmate-checkin' ) ),
		'shift_error'     => array( 'error', __( 'That position is not part of this activity.', 'checkmate-checkin' ) ),
	);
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
	<?php
	// One table row. $key is the position id, or "new…" for a row to add.
	$row = function ( $position, $key ) use ( $positions ) {
		$name = function ( $field ) use ( $key ) {
			return 'positions[' . $key . '][' . $field . ']';
		};
		?>
		<tr class="<?php echo $position ? 'chkm-position-row' : 'chkm-position-row chkm-row-new'; ?>" data-chkm-row>
			<td><input type="text" name="<?php echo esc_attr( $name( 'name' ) ); ?>" maxlength="100" <?php echo $position ? 'required' : ''; ?> value="<?php echo esc_attr( $position ? $position->name : '' ); ?>" <?php echo $position ? '' : 'placeholder="' . esc_attr__( 'Greeter', 'checkmate-checkin' ) . '"'; ?> aria-label="<?php echo $position ? esc_attr__( 'Position', 'checkmate-checkin' ) : esc_attr__( 'New position', 'checkmate-checkin' ); ?>"></td>
			<td><input type="number" name="<?php echo esc_attr( $name( 'needed' ) ); ?>" min="1" max="99" class="small-text" value="<?php echo esc_attr( $position ? (string) $position->needed : '1' ); ?>" aria-label="<?php esc_attr_e( 'People needed', 'checkmate-checkin' ); ?>"></td>
			<td><input type="number" name="<?php echo esc_attr( $name( 'sort_order' ) ); ?>" class="small-text" value="<?php echo esc_attr( $position ? (string) $position->sort_order : (string) count( $positions ) ); ?>" aria-label="<?php esc_attr_e( 'Order', 'checkmate-checkin' ); ?>"></td>
			<td class="chkm-row-actions">
				<?php if ( $position ) : ?>
					<label class="chkm-row-remove"><input type="checkbox" name="<?php echo esc_attr( $name( 'remove' ) ); ?>" value="1"> <?php esc_html_e( 'Delete', 'checkmate-checkin' ); ?></label>
				<?php else : ?>
					<button type="button" class="button-link button-link-delete chkm-row-discard" hidden><?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></button>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	};
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-rows-form" data-chkm-rows-form data-unsaved="<?php esc_attr_e( 'You have changes to the positions that are not saved yet.', 'checkmate-checkin' ); ?>" data-removed="<?php esc_attr_e( 'Deleted, with its shifts, when you save.', 'checkmate-checkin' ); ?>" data-undo="<?php esc_attr_e( 'Undo', 'checkmate-checkin' ); ?>">
		<?php $hidden( 'save_positions' ); ?>
		<table class="widefat striped chkm-positions">
			<thead><tr>
				<th><?php esc_html_e( 'Position', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'People needed', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Order', 'checkmate-checkin' ); ?></th>
				<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'checkmate-checkin' ); ?></span></th>
			</tr></thead>
			<tbody>
				<?php foreach ( $positions as $position ) : ?>
					<?php $row( $position, (int) $position->id ); ?>
				<?php endforeach; ?>
				<?php $row( null, 'new0' ); ?>
			</tbody>
		</table>
		<template class="chkm-row-template"><?php $row( null, 'new__N__' ); ?></template>
		<p class="chkm-rows-actions">
			<button type="button" class="button chkm-row-add" hidden><?php esc_html_e( '+ Add another position', 'checkmate-checkin' ); ?></button>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Save positions', 'checkmate-checkin' ); ?></button>
		</p>
		<p class="description"><?php esc_html_e( 'Type a new position in the empty row at the bottom. Nothing changes until you press Save positions.', 'checkmate-checkin' ); ?></p>
	</form>
	<?php chkm_rows_form_script(); ?>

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
		array(
			'event_id'     => (int) $event->id,
			'session_date' => $date,
		)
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
							<?php chkm_render_message_button( (int) $event->workspace_id, array( 'user_id' => (int) $shift->user_id ), (int) $event->id, 'button-link' ); ?>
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
