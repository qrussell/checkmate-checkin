<?php
/**
 * The app's screens for everyone (see public/app.php):
 *
 * - My pass: the household code as a QR code, for a station to scan.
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
	$list = [];
	foreach ( chkm_get_events( [ 'status' => 'open' ] ) as $event ) {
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
			[
				's' => 'schedule',
				'm' => $msg,
			]
		)
	);
	exit;
}

/** My pass: the household code, big and as a QR code. */
function chkm_render_app_pass() {
	$household = chkm_get_household_for_user( get_current_user_id() );
	echo '<h1>' . esc_html__( 'My pass', 'checkmate-checkin' ) . '</h1>';
	if ( ! $household ) {
		echo '<p>' . esc_html__( 'Set up your household first. Your pass then shows here.', 'checkmate-checkin' ) . '</p>';
		echo '<p><a class="chkm-button" href="' . esc_url( chkm_app_url( [ 's' => 'household' ] ) ) . '">' . esc_html__( 'Set up my household', 'checkmate-checkin' ) . '</a></p>';
		return;
	}
	$names = [];
	foreach ( chkm_get_household_members( $household->id ) as $member ) {
		$names[] = $member->first_name;
	}
	?>
	<div class="chkm-pass">
		<p class="chkm-pass-name"><?php echo esc_html( '' !== $household->household_name ? $household->household_name : __( 'My household', 'checkmate-checkin' ) ); ?></p>
		<div class="chkm-pass-qr" data-code="<?php echo esc_attr( $household->household_code ); ?>" role="img" aria-label="<?php esc_attr_e( 'QR code of your household code', 'checkmate-checkin' ); ?>"></div>
		<p class="chkm-code"><?php echo esc_html( $household->household_code ); ?></p>
		<?php if ( $names ) : ?>
			<p class="chkm-meta"><?php echo esc_html( implode( ', ', $names ) ); ?></p>
		<?php endif; ?>
	</div>
	<?php chkm_hint( __( 'Show this at a check-in station to scan, or type the code. Anyone with it can check your household in, so share it only with people you trust.', 'checkmate-checkin' ) ); ?>
	<?php
}

/** My schedule: shifts, swaps to take, blockout dates. */
function chkm_render_app_schedule() {
	$uid      = get_current_user_id();
	$today    = chkm_site_today();
	$statuses = chkm_shift_statuses();
	$shifts   = chkm_get_shifts(
		[
			'user_id' => $uid,
			'from'    => $today,
		]
	);
	$swaps    = chkm_open_swaps_for( $uid );
	$blocks   = chkm_get_blockouts( $uid, true );
	$form     = function ( $op, array $fields = [] ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="chkm-inline">';
		echo '<input type="hidden" name="action" value="chkm_app_shift">';
		echo '<input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		wp_nonce_field( 'chkm_app_shift' );
	};
	$day = function ( $date ) {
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
							<?php $form( 'answer', [ 'shift_id' => $shift->id, 'answer' => 'accepted' ] ); ?>
								<button type="submit" class="chkm-button"><?php esc_html_e( 'Accept', 'checkmate-checkin' ); ?></button>
							</form>
						<?php endif; ?>
						<?php if ( 'pending' === $shift->status ) : ?>
							<?php $form( 'answer', [ 'shift_id' => $shift->id, 'answer' => 'declined' ] ); ?>
								<button type="submit" class="chkm-small-button chkm-danger"><?php esc_html_e( 'Decline', 'checkmate-checkin' ); ?></button>
							</form>
						<?php elseif ( 'accepted' === $shift->status ) : ?>
							<?php $form( 'answer', [ 'shift_id' => $shift->id, 'answer' => 'swap' ] ); ?>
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
					<?php $form( 'take', [ 'shift_id' => $shift->id ] ); ?>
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
					<?php $form( 'delete_blockout', [ 'blockout_id' => $block->id ] ); ?>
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
		$meta = array_filter( [ chkm_event_when( $event ), $ws ? $ws->name : '' ] );
		if ( $meta ) {
			echo '<span>' . esc_html( implode( ' · ', $meta ) ) . '</span>';
		}
		echo '</a></li>';
	}
	echo '</ul>';
}
