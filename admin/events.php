<?php
/**
 * CheckMate → Events: list events, add and edit them, and show each event's
 * own QR code and secret URL. Users with chkm_manage_events (coordinators and
 * administrators) can open it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Admin URL of the events screen, with optional query args. */
function chkm_events_admin_url( array $args = [] ) {
	return add_query_arg( array_merge( [ 'page' => 'chkm-events' ], $args ), admin_url( 'admin.php' ) );
}

/** Label of an event status. */
function chkm_event_status_label( $status ) {
	$labels = [
		'draft'  => __( 'Draft', 'checkmate-checkin' ),
		'open'   => __( 'Open', 'checkmate-checkin' ),
		'closed' => __( 'Closed', 'checkmate-checkin' ),
	];
	return $labels[ $status ] ?? $status;
}

/** The event being edited on this request, if any. */
function chkm_current_admin_event() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup for display.
	$id = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0;
	return $id ? chkm_get_event( $id ) : null;
}

add_action( 'admin_enqueue_scripts', 'chkm_events_assets' );
/**
 * Styles for the events screen, and the QR script when editing an event.
 *
 * @param string $hook Current admin page hook.
 */
function chkm_events_assets( $hook ) {
	if ( 'toplevel_page_chkm-events' !== $hook ) {
		return;
	}
	wp_enqueue_style( 'chkm-admin', CHKM_URL . 'assets/admin.css', [], CHKM_VERSION );
	$event = chkm_current_admin_event();
	if ( $event ) {
		chkm_enqueue_qr_assets( chkm_event_url( $event ), $event->title, 'checkmate-' . sanitize_title( $event->title ) . '-qr' );
	}
}

add_action( 'admin_post_chkm_save_event', 'chkm_handle_save_event' );
/** Form handler: create or update an event. */
function chkm_handle_save_event() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_EVENTS ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	check_admin_referer( 'chkm_save_event' );
	$id   = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
	$post = wp_unslash( $_POST );
	$raw  = [
		'organization_id' => $post['organization_id'] ?? 0,
		'title'           => $post['title'] ?? '',
		'preset'          => $post['preset'] ?? 'general',
		'status'          => $post['status'] ?? 'open',
		'starts_at'       => $post['starts_at'] ?? '',
		'ends_at'         => $post['ends_at'] ?? '',
		'location'        => $post['location'] ?? '',
		'capacity'        => $post['capacity'] ?? '',
	];
	// New events take their rules from the preset; edits keep what was ticked.
	if ( $id ) {
		$raw['allow_guests']    = ! empty( $post['allow_guests'] );
		$raw['secure_checkout'] = ! empty( $post['secure_checkout'] );
	}
	$data = chkm_sanitize_event( $raw, chkm_site_timezone() );
	if ( false === $data ) {
		wp_safe_redirect( chkm_events_admin_url( $id ? [ 'action' => 'edit', 'event' => $id, 'chkm_notice' => 'no_title' ] : [ 'action' => 'new', 'chkm_notice' => 'no_title' ] ) );
		exit;
	}
	if ( $id ) {
		chkm_update_event( $id, $data );
		$notice = 'saved';
	} else {
		$id     = chkm_create_event( $data );
		$notice = $id ? 'created' : 'error';
	}
	wp_safe_redirect( $id ? chkm_events_admin_url( [ 'action' => 'edit', 'event' => $id, 'chkm_notice' => $notice ] ) : chkm_events_admin_url( [ 'chkm_notice' => $notice ] ) );
	exit;
}

add_action( 'admin_post_chkm_regenerate_event_key', 'chkm_handle_regenerate_event_key' );
/** Form handler: give one event a new secret key. */
function chkm_handle_regenerate_event_key() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_EVENTS ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	check_admin_referer( 'chkm_regenerate_event_key' );
	$id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
	chkm_regenerate_event_key( $id );
	wp_safe_redirect( chkm_events_admin_url( [ 'action' => 'edit', 'event' => $id, 'chkm_notice' => 'regenerated' ] ) );
	exit;
}

add_action( 'admin_post_chkm_delete_event', 'chkm_handle_delete_event' );
/** Form handler: delete an event that has no attendance. */
function chkm_handle_delete_event() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_EVENTS ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	check_admin_referer( 'chkm_delete_event' );
	$id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
	if ( chkm_delete_event( $id ) ) {
		wp_safe_redirect( chkm_events_admin_url( [ 'chkm_notice' => 'deleted' ] ) );
	} else {
		wp_safe_redirect( chkm_events_admin_url( [ 'action' => 'edit', 'event' => $id, 'chkm_notice' => 'not_deleted' ] ) );
	}
	exit;
}

/** Notice text for a chkm_notice flag. */
function chkm_events_notice( $notice ) {
	$messages = [
		'created'     => [ 'success', __( 'Event created. Its QR code is below.', 'checkmate-checkin' ) ],
		'saved'       => [ 'success', __( 'Event saved.', 'checkmate-checkin' ) ],
		'deleted'     => [ 'success', __( 'Event deleted.', 'checkmate-checkin' ) ],
		'regenerated' => [ 'success', __( 'A new secret URL was made for this event. Print or download the new QR code: the old one no longer works.', 'checkmate-checkin' ) ],
		'no_title'    => [ 'error', __( 'Give the event a name.', 'checkmate-checkin' ) ],
		'not_deleted' => [ 'error', __( 'This event has check-ins, so it was kept. Set it to Closed instead.', 'checkmate-checkin' ) ],
		'error'       => [ 'error', __( 'The event could not be saved.', 'checkmate-checkin' ) ],
	];
	if ( ! isset( $messages[ $notice ] ) ) {
		return;
	}
	printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $notice ][0] ), esc_html( $messages[ $notice ][1] ) );
}

/** The events screen: the list, or the add/edit form. */
function chkm_render_events_page() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_EVENTS ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only routing and flags.
	$action = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';
	$notice = isset( $_GET['chkm_notice'] ) ? sanitize_key( $_GET['chkm_notice'] ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$event = chkm_current_admin_event();

	echo '<div class="wrap chkm-events">';
	if ( 'new' === $action || ( 'edit' === $action && $event ) ) {
		chkm_events_notice( $notice );
		chkm_render_event_form( 'edit' === $action ? $event : null );
	} else {
		chkm_render_events_list( $notice );
	}
	echo '</div>';
}

/**
 * The events list.
 *
 * @param string $notice Notice flag.
 */
function chkm_render_events_list( $notice ) {
	$events  = chkm_get_events();
	$presets = chkm_event_presets();
	?>
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Events', 'checkmate-checkin' ); ?></h1>
	<a href="<?php echo esc_url( chkm_events_admin_url( [ 'action' => 'new' ] ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add event', 'checkmate-checkin' ); ?></a>
	<hr class="wp-header-end">
	<?php chkm_events_notice( $notice ); ?>
	<?php if ( ! $events ) : ?>
		<p><?php esc_html_e( 'No events yet. Add one to get its check-in QR code.', 'checkmate-checkin' ); ?></p>
		<?php return; ?>
	<?php endif; ?>
	<table class="widefat striped chkm-events-table">
		<thead><tr>
			<th><?php esc_html_e( 'Event', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'When', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Type', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Status', 'checkmate-checkin' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $events as $event ) : ?>
			<tr>
				<td>
					<strong><a href="<?php echo esc_url( chkm_events_admin_url( [ 'action' => 'edit', 'event' => $event->id ] ) ); ?>"><?php echo esc_html( $event->title ); ?></a></strong>
					<?php if ( '' !== $event->location ) : ?>
						<br><span class="description"><?php echo esc_html( $event->location ); ?></span>
					<?php endif; ?>
				</td>
				<td><?php echo esc_html( chkm_event_when( $event ) ); ?></td>
				<td><?php echo esc_html( isset( $presets[ $event->preset ] ) ? $presets[ $event->preset ]['label'] : $event->preset ); ?></td>
				<td><?php echo esc_html( chkm_event_status_label( $event->status ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/**
 * The add/edit form, with the event's QR code when editing.
 *
 * @param object|null $event Event row, or null for a new event.
 */
function chkm_render_event_form( $event ) {
	$tz      = chkm_site_timezone();
	$orgs    = chkm_get_organizations();
	$presets = chkm_event_presets();
	$is_new  = null === $event;
	$val     = function ( $field, $fallback = '' ) use ( $event ) {
		return ( $event && isset( $event->$field ) ) ? $event->$field : $fallback;
	};
	?>
	<h1><?php echo $is_new ? esc_html__( 'Add event', 'checkmate-checkin' ) : esc_html( $event->title ); ?></h1>
	<p><a href="<?php echo esc_url( chkm_events_admin_url() ); ?>">&larr; <?php esc_html_e( 'All events', 'checkmate-checkin' ); ?></a></p>

	<?php if ( ! $is_new ) : ?>
		<h2><?php esc_html_e( 'Check-in QR code', 'checkmate-checkin' ); ?></h2>
		<p class="description"><?php esc_html_e( 'People scan this code to check in to this event only. Print it for the door or show it on a screen.', 'checkmate-checkin' ); ?></p>
		<?php chkm_render_qr_panel( chkm_event_url( $event ), 'chkm_regenerate_event_key', [ 'event_id' => (string) $event->id ], 'chkm_regenerate_event_key' ); ?>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Details', 'checkmate-checkin' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="chkm_save_event">
		<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $val( 'id', 0 ) ); ?>">
		<?php wp_nonce_field( 'chkm_save_event' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="chkm-title"><?php esc_html_e( 'Name', 'checkmate-checkin' ); ?></label></th>
				<td><input type="text" id="chkm-title" name="title" class="regular-text" required value="<?php echo esc_attr( $val( 'title' ) ); ?>"></td>
			</tr>
			<?php if ( count( $orgs ) > 1 ) : ?>
			<tr>
				<th scope="row"><label for="chkm-org"><?php esc_html_e( 'Organization', 'checkmate-checkin' ); ?></label></th>
				<td>
					<select id="chkm-org" name="organization_id">
						<?php foreach ( $orgs as $org ) : ?>
							<option value="<?php echo esc_attr( $org->id ); ?>" <?php selected( (int) $val( 'organization_id', chkm_default_organization_id() ), (int) $org->id ); ?>><?php echo esc_html( $org->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<?php endif; ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Type', 'checkmate-checkin' ); ?></th>
				<td>
					<fieldset>
						<?php foreach ( $presets as $key => $preset ) : ?>
							<label class="chkm-preset">
								<input type="radio" name="preset" value="<?php echo esc_attr( $key ); ?>" <?php checked( $val( 'preset', 'general' ), $key ); ?>>
								<strong><?php echo esc_html( $preset['label'] ); ?></strong>
								<span class="description"><?php echo esc_html( $preset['description'] ); ?></span>
							</label>
						<?php endforeach; ?>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="chkm-starts"><?php esc_html_e( 'Starts', 'checkmate-checkin' ); ?></label></th>
				<td><input type="datetime-local" id="chkm-starts" name="starts_at" value="<?php echo esc_attr( chkm_utc_to_local_input( $val( 'starts_at' ), $tz ) ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="chkm-ends"><?php esc_html_e( 'Ends', 'checkmate-checkin' ); ?></label></th>
				<td><input type="datetime-local" id="chkm-ends" name="ends_at" value="<?php echo esc_attr( chkm_utc_to_local_input( $val( 'ends_at' ), $tz ) ); ?>">
				<p class="description"><?php echo esc_html( sprintf( /* translators: %s: time zone name */ __( 'Times are in the site time zone (%s).', 'checkmate-checkin' ), wp_timezone_string() ) ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="chkm-location"><?php esc_html_e( 'Location', 'checkmate-checkin' ); ?></label></th>
				<td><input type="text" id="chkm-location" name="location" class="regular-text" value="<?php echo esc_attr( $val( 'location' ) ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="chkm-capacity"><?php esc_html_e( 'Capacity', 'checkmate-checkin' ); ?></label></th>
				<td><input type="number" min="0" id="chkm-capacity" name="capacity" class="small-text" value="<?php echo esc_attr( (string) $val( 'capacity' ) ); ?>">
				<p class="description"><?php esc_html_e( 'Leave empty for no limit.', 'checkmate-checkin' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="chkm-status"><?php esc_html_e( 'Status', 'checkmate-checkin' ); ?></label></th>
				<td>
					<select id="chkm-status" name="status">
						<?php foreach ( chkm_event_statuses() as $status ) : ?>
							<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $val( 'status', 'open' ), $status ); ?>><?php echo esc_html( chkm_event_status_label( $status ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Only open events take check-ins.', 'checkmate-checkin' ); ?></p>
				</td>
			</tr>
			<?php if ( ! $is_new ) : ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Check-in rules', 'checkmate-checkin' ); ?></th>
				<td>
					<label><input type="checkbox" name="allow_guests" value="1" <?php checked( (int) $event->allow_guests, 1 ); ?>> <?php esc_html_e( 'Guests can check in without an account', 'checkmate-checkin' ); ?></label><br>
					<label><input type="checkbox" name="secure_checkout" value="1" <?php checked( (int) $event->secure_checkout, 1 ); ?>> <?php esc_html_e( 'Secure check-out: hand out a pickup code at check-in and require it (or a signed-in household adult) at check-out', 'checkmate-checkin' ); ?></label>
				</td>
			</tr>
			<?php endif; ?>
		</table>
		<?php submit_button( $is_new ? __( 'Create event', 'checkmate-checkin' ) : __( 'Save event', 'checkmate-checkin' ) ); ?>
	</form>

	<?php if ( ! $is_new ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-delete-event">
			<input type="hidden" name="action" value="chkm_delete_event">
			<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>">
			<?php wp_nonce_field( 'chkm_delete_event' ); ?>
			<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete event', 'checkmate-checkin' ); ?></button>
			<span class="description"><?php esc_html_e( 'Only events with no check-ins can be deleted.', 'checkmate-checkin' ); ?></span>
		</form>
	<?php endif; ?>
	<?php
}
