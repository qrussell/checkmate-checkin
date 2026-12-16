<?php
/**
 * CheckMate → Activities: list activities (events), add and edit them, and
 * show each one's own QR code and secret URL. Everything is checked against
 * the activity's workspace: creating and editing needs manage_activities
 * there, cancelling registrations needs manage_registrations.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Address of the activities screen, with optional query args: in wp-admin,
 * or in the app's Activities screen while that is showing (or handling a
 * form posted from it, see chkm_manage_in_app()).
 *
 * @param array $args Query args (action, event, workspace, chkm_notice).
 * @return string
 */
function chkm_events_admin_url( array $args = array() ) {
	if ( chkm_manage_in_app() ) {
		return chkm_app_url( array_merge( array( 's' => 'activities' ), $args ) );
	}
	return add_query_arg( array_merge( array( 'page' => 'chkm-events' ), $args ), admin_url( 'admin.php' ) );
}

/** Label of an event status. */
function chkm_event_status_label( $status ) {
	$labels = array(
		'draft'  => __( 'Draft', 'checkmate-checkin' ),
		'open'   => __( 'Open', 'checkmate-checkin' ),
		'closed' => __( 'Closed', 'checkmate-checkin' ),
	);
	return $labels[ $status ] ?? $status;
}

/** The event being edited on this request, if the current user may see it. */
function chkm_current_admin_event() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup for display.
	$id    = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0;
	$event = $id ? chkm_get_event( $id ) : null;
	if ( ! $event || ! ( chkm_can_in_event( 'manage_activities', $event ) || chkm_can_in_event( 'manage_registrations', $event ) || chkm_can_in_event( 'schedule_volunteers', $event ) ) ) {
		return null;
	}
	return $event;
}

/**
 * Stop the request unless the current user holds a permission in an
 * activity's workspace.
 *
 * @param string      $permission Workspace permission.
 * @param object|null $event      Event row.
 */
function chkm_require_event_permission( $permission, $event ) {
	if ( ! $event || ! chkm_can_in_event( $permission, $event ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
}

add_action( 'admin_enqueue_scripts', 'chkm_events_assets' );
/**
 * Styles for the events screen, and the QR script when editing an event.
 *
 * @param string $hook Current admin page hook.
 */
function chkm_events_assets( $hook ) {
	if ( chkm_admin_hook( 'events' ) !== $hook ) {
		return;
	}
	wp_enqueue_style( 'chkm-admin', CHKM_URL . 'assets/admin.css', array(), CHKM_VERSION );
	$event = chkm_current_admin_event();
	if ( $event ) {
		chkm_enqueue_qr_assets( chkm_event_url( $event ), $event->title, 'checkmate-' . sanitize_title( $event->title ) . '-qr' );
	} else {
		// The "Use the sample text" boxes on the new-activity form.
		wp_enqueue_script( 'chkm-admin', CHKM_URL . 'assets/admin.js', array(), CHKM_VERSION, true );
	}
}

/**
 * A "Use the sample text" box under a text area. With scripts on, ticking it
 * fills the text area with the sample to edit; without, the save handler uses
 * the sample when the text area was left empty (chkm_text_or_sample()).
 *
 * @param string $target  Text area id.
 * @param string $name    Checkbox field name.
 * @param string $sample  Sample text.
 * @param string $current Text the field holds now.
 * @param string $label   Checkbox label.
 */
function chkm_render_use_sample( $target, $name, $sample, $current, $label ) {
	$same = '' !== trim( $current ) && chkm_normalize_sample( $current ) === chkm_normalize_sample( $sample );
	printf(
		'<p class="chkm-use-sample"><label><input type="checkbox" name="%1$s" value="1" data-target="%2$s" data-sample="%3$s"%4$s> %5$s</label></p>',
		esc_attr( $name ),
		esc_attr( $target ),
		esc_attr( $sample ),
		checked( $same, true, false ),
		esc_html( $label )
	);
}

add_action( 'admin_post_chkm_save_event', 'chkm_handle_save_event' );
/** Form handler: create or update an event. */
function chkm_handle_save_event() {
	check_admin_referer( 'chkm_save_event' );
	$id        = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
	$post      = wp_unslash( $_POST );
	$existing  = $id ? chkm_get_event( $id ) : null;
	$workspace = chkm_get_workspace( absint( $post['workspace_id'] ?? ( $existing ? $existing->workspace_id : 0 ) ) );
	if ( $id ) {
		chkm_require_event_permission( 'manage_activities', $existing );
	}
	if ( ! $workspace || ! chkm_can( 'manage_activities', (int) $workspace->id ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$raw = array(
		'workspace_id'           => $workspace->id,
		'organization_id'        => $workspace->organization_id,
		'title'                  => $post['title'] ?? '',
		'preset'                 => $post['preset'] ?? 'general',
		'status'                 => $post['status'] ?? 'open',
		'starts_at'              => $post['starts_at'] ?? '',
		'ends_at'                => $post['ends_at'] ?? '',
		'repeat_weekly'          => ! empty( $post['repeat_weekly'] ),
		'location'               => $post['location'] ?? '',
		'capacity'               => $post['capacity'] ?? '',
		'registration_enabled'   => ! empty( $post['registration_enabled'] ),
		'registration_opens_at'  => $post['registration_opens_at'] ?? '',
		'registration_closes_at' => $post['registration_closes_at'] ?? '',
		'waitlist_enabled'       => ! empty( $post['waitlist_enabled'] ),
		'form_fields'            => $post['form_fields'] ?? '',
		'confirmation_message'   => $post['confirmation_message'] ?? '',
		'payment_url'            => $post['payment_url'] ?? '',
		'payment_note'           => $post['payment_note'] ?? '',
		'payment_method'         => $post['payment_method'] ?? 'link',
		'price'                  => $post['price'] ?? '',
		'reminder_hours'         => $post['reminder_hours'] ?? 0,
		'screening_questions'    => chkm_text_or_sample( $post, 'screening_questions', 'screening_use_sample', chkm_sample_screening_questions() ),
		'slip_text'              => chkm_text_or_sample( $post, 'slip_text', 'slip_use_sample', chkm_sample_slip_text() ),
	);
	// New events take their rules from the preset; edits keep what was ticked.
	if ( $id ) {
		$raw['allow_guests']    = ! empty( $post['allow_guests'] );
		$raw['secure_checkout'] = ! empty( $post['secure_checkout'] );
		$raw['door_check']      = chkm_door_mode_value( $post['door_check'] ?? 0 );
		$raw['checkin_enabled'] = ! empty( $post['checkin_enabled'] );
		$raw['time_limit']      = $post['time_limit'] ?? 0;
		$raw['ask_location']    = ! empty( $post['ask_location'] );
		if ( isset( $post['checkin_mode'] ) ) {
			$raw['checkin_mode'] = sanitize_key( (string) $post['checkin_mode'] );
		}
	}
	$data = chkm_sanitize_event( $raw, chkm_site_timezone() );
	if ( false === $data ) {
		wp_safe_redirect(
			chkm_events_admin_url(
				$id ? array(
					'action'      => 'edit',
					'event'       => $id,
					'chkm_notice' => 'no_title',
				) : array(
					'action'      => 'new',
					'workspace'   => $workspace->id,
					'chkm_notice' => 'no_title',
				)
			)
		);
		exit;
	}
	// A module the workspace has switched off keeps its rule off.
	$data = array_merge( $data, chkm_rules_forced_off( chkm_workspace_module_list( $workspace ) ) );
	if ( $id ) {
		chkm_update_event( $id, $data );
		$notice = 'saved';
	} else {
		$id     = chkm_create_event( $data );
		$notice = $id ? 'created' : 'error';
	}
	wp_safe_redirect(
		$id ? chkm_events_admin_url(
			array(
				'action'      => 'edit',
				'event'       => $id,
				'chkm_notice' => $notice,
			)
		) : chkm_events_admin_url( array( 'chkm_notice' => $notice ) )
	);
	exit;
}

add_action( 'admin_post_chkm_regenerate_event_key', 'chkm_handle_regenerate_event_key' );
/** Form handler: give one event a new secret key. */
function chkm_handle_regenerate_event_key() {
	check_admin_referer( 'chkm_regenerate_event_key' );
	$id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
	chkm_require_event_permission( 'manage_activities', chkm_get_event( $id ) );
	chkm_regenerate_event_key( $id );
	wp_safe_redirect(
		chkm_events_admin_url(
			array(
				'action'      => 'edit',
				'event'       => $id,
				'chkm_notice' => 'regenerated',
			)
		)
	);
	exit;
}

add_action( 'admin_post_chkm_regenerate_registration_key', 'chkm_handle_regenerate_registration_key' );
/** Form handler: give one event a new sign-up link. */
function chkm_handle_regenerate_registration_key() {
	check_admin_referer( 'chkm_regenerate_registration_key' );
	$id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
	chkm_require_event_permission( 'manage_activities', chkm_get_event( $id ) );
	chkm_regenerate_registration_key( $id );
	wp_safe_redirect(
		chkm_events_admin_url(
			array(
				'action'      => 'edit',
				'event'       => $id,
				'chkm_notice' => 'reg_regenerated',
			)
		) . '#chkm-registration'
	);
	exit;
}

add_action( 'admin_post_chkm_admin_cancel_registration', 'chkm_handle_admin_cancel_registration' );
/** Form handler: a coordinator cancels someone's registration. The person is told. */
function chkm_handle_admin_cancel_registration() {
	check_admin_referer( 'chkm_admin_cancel_registration' );
	$reg   = chkm_get_registration( isset( $_POST['registration_id'] ) ? absint( $_POST['registration_id'] ) : 0 );
	$event = $reg ? chkm_get_event( $reg->event_id ) : null;
	chkm_require_event_permission( 'manage_registrations', $event );
	if ( $reg && $event && 'cancelled' !== $reg->status ) {
		chkm_cancel_registration( $reg );
		chkm_notify_registration( $reg, $event, 'cancelled' );
	}
	wp_safe_redirect(
		chkm_events_admin_url(
			array(
				'action'      => 'edit',
				'event'       => $event ? $event->id : 0,
				'chkm_notice' => 'reg_cancelled',
			)
		) . '#chkm-registrations'
	);
	exit;
}

add_action( 'admin_post_chkm_delete_event', 'chkm_handle_delete_event' );
/**
 * Form handler: delete an activity. The normal delete needs it Closed with
 * nobody checked in and keeps its history. "Delete everything" (force) is for
 * workspace admins and owners only, needs the name typed, deletes the history
 * too and is logged.
 */
function chkm_handle_delete_event() {
	check_admin_referer( 'chkm_delete_event' );
	$id    = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
	$event = chkm_get_event( $id );
	chkm_require_event_permission( 'manage_activities', $event );
	$force = ! empty( $_POST['force'] );
	$back  = function ( $notice ) use ( $id ) {
		wp_safe_redirect(
			chkm_events_admin_url(
				array(
					'action'      => 'edit',
					'event'       => $id,
					'chkm_notice' => $notice,
				)
			) . '#chkm-delete-event'
		);
		exit;
	};
	if ( $force ) {
		if ( ! chkm_may_force_delete_event( $event ) ) {
			chkm_forbidden();
		}
		$typed = isset( $_POST['confirm_name'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm_name'] ) ) : '';
		if ( ! chkm_typed_name_matches( $typed, $event->title ) ) {
			$back( 'confirm_name' );
		}
		$reason = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : '';
		$ok     = chkm_force_delete_event( $event, $reason );
	} else {
		$blockers = chkm_event_delete_blockers( $event );
		if ( $blockers ) {
			$back( in_array( 'checked_in', $blockers, true ) ? 'not_deleted_here' : 'not_deleted' );
		}
		$ok = chkm_delete_event( $id );
	}
	if ( ! $ok ) {
		$back( 'error' );
	}
	wp_safe_redirect(
		chkm_events_admin_url(
			array(
				'workspace'   => $event->workspace_id,
				'chkm_notice' => $force ? 'force_deleted' : 'deleted',
			)
		)
	);
	exit;
}

/**
 * Whether the current user may delete an activity with all its history:
 * the workspace's owner or admins (Edit workspace), or whoever oversees it.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_may_force_delete_event( $event ) {
	$ws = chkm_get_workspace( (int) $event->workspace_id );
	if ( ! $ws ) {
		return current_user_can( 'manage_options' );
	}
	return (int) $ws->owner_id === get_current_user_id() || chkm_can( 'edit_workspace', (int) $ws->id ) || chkm_oversees_workspace( $ws );
}

/** Notice text for a chkm_notice flag. */
function chkm_events_notice( $notice ) {
	$messages = array(
		'created'         => array( 'success', __( 'Activity created. Its QR code is below.', 'checkmate-checkin' ) ),
		'saved'           => array( 'success', __( 'Activity saved.', 'checkmate-checkin' ) ),
		'deleted'         => array( 'success', __( 'Activity deleted. Its check-in history is kept in Reports.', 'checkmate-checkin' ) ),
		'force_deleted'   => array( 'success', __( 'Activity deleted with all its check-ins, registrations and permission slips. This was recorded in the workspace log.', 'checkmate-checkin' ) ),
		'not_deleted_here' => array( 'error', __( 'Someone is still checked in to this activity, so it was kept. Check everyone out on Who\'s here, set it to Closed, then delete it.', 'checkmate-checkin' ) ),
		'confirm_name'    => array( 'error', __( 'Nothing was deleted: type the activity\'s name exactly to confirm.', 'checkmate-checkin' ) ),
		'regenerated'     => array( 'success', __( 'A new secret URL was made for this activity. Print or download the new QR code: the old one no longer works.', 'checkmate-checkin' ) ),
		'no_title'        => array( 'error', __( 'Give the activity a name.', 'checkmate-checkin' ) ),
		'not_deleted'     => array( 'error', __( 'Only a Closed activity can be deleted. Set Status to Closed and save, then delete it.', 'checkmate-checkin' ) ),
		'error'           => array( 'error', __( 'The activity could not be saved.', 'checkmate-checkin' ) ),
		'reg_regenerated' => array( 'success', __( 'This event has a new sign-up link. The old link, and links already sent to people who registered, no longer work.', 'checkmate-checkin' ) ),
		'reg_paid'        => array( 'success', __( 'Marked paid.', 'checkmate-checkin' ) ),
		'reg_unpaid'      => array( 'success', __( 'Marked not paid.', 'checkmate-checkin' ) ),
		'reg_paid_same'   => array( 'info', __( 'Nothing changed.', 'checkmate-checkin' ) ),
		'reg_cancelled'   => array( 'success', __( 'Registration cancelled. The person was told, and anyone who now fits was moved off the waitlist.', 'checkmate-checkin' ) ),
	);
	if ( ! isset( $messages[ $notice ] ) ) {
		return;
	}
	printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $notice ][0] ), esc_html( $messages[ $notice ][1] ) );
}

/**
 * An event's sign-up link and its registrations.
 *
 * @param object $event Event row.
 */
function chkm_render_event_registrations( $event ) {
	$contact = chkm_can_in_event( 'see_contacts', $event );
	$manage  = chkm_can_in_event( 'manage_registrations', $event );
	$url     = chkm_registration_url( $event );
	$regs    = chkm_get_event_registrations( $event->id );
	$fields  = chkm_event_form_fields( $event );
	$payment = chkm_event_takes_payment( $event );
	$counts  = array(
		'confirmed'  => 0,
		'waitlisted' => 0,
	);
	$unpaid  = 0;
	foreach ( $regs as $reg ) {
		if ( isset( $counts[ $reg->status ] ) ) {
			$counts[ $reg->status ] += count( $reg->people );
		}
		if ( $payment && 'confirmed' === $reg->status && ! chkm_registration_is_paid( $reg ) ) {
			++$unpaid;
		}
	}
	$state  = chkm_registration_state( $event, current_time( 'mysql', true ) );
	$states = array(
		'off'     => __( 'Off', 'checkmate-checkin' ),
		'not_yet' => __( 'Not open yet', 'checkmate-checkin' ),
		'open'    => __( 'Open', 'checkmate-checkin' ),
		'closed'  => __( 'Closed', 'checkmate-checkin' ),
	);
	?>
	<h2 id="chkm-registrations"><?php esc_html_e( 'Registrations', 'checkmate-checkin' ); ?></h2>
	<p>
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: registration state, 2: people confirmed, 3: capacity text, 4: people waitlisted */
				__( 'Registration: %1$s. Confirmed: %2$d%3$s. Waitlist: %4$d.', 'checkmate-checkin' ),
				$states[ $state ],
				$counts['confirmed'],
				null !== $event->capacity ? ' / ' . (int) $event->capacity : '',
				$counts['waitlisted']
			)
		);
		if ( $payment ) {
			echo ' ' . esc_html(
				sprintf(
					/* translators: %d: confirmed registrations not marked paid */
					_n( 'Not paid yet: %d registration.', 'Not paid yet: %d registrations.', $unpaid, 'checkmate-checkin' ),
					$unpaid
				)
			);
		}
		?>
	</p>
	<?php if ( '' !== $url ) : ?>
		<div class="chkm-reg-link">
			<label for="chkm-reg-url"><strong><?php esc_html_e( 'Sign-up link', 'checkmate-checkin' ); ?></strong></label>
			<div class="chkm-url-row">
				<input type="text" id="chkm-reg-url" class="large-text code" readonly value="<?php echo esc_attr( $url ); ?>" onfocus="this.select()">
				<a class="button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open', 'checkmate-checkin' ); ?></a>
			</div>
			<p class="description">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: shortcode */
						__( 'Share this link (it does not open check-in), or put the form on any page with %s.', 'checkmate-checkin' ),
						'[checkmate_register event="' . (int) $event->id . '"]'
					)
				);
				?>
			</p>
			<?php if ( chkm_can_in_event( 'manage_activities', $event ) ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
				<input type="hidden" name="action" value="chkm_regenerate_registration_key">
				<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>">
				<?php wp_nonce_field( 'chkm_regenerate_registration_key' ); ?>
				<?php chkm_in_app_field(); ?>
				<button type="submit" class="button button-link-delete" onclick="return window.confirm(this.getAttribute('data-confirm'));" data-confirm="<?php esc_attr_e( 'Make a new sign-up link? The old link and the links already sent to people who registered stop working.', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Make a new sign-up link', 'checkmate-checkin' ); ?></button>
			</form>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( ! $regs ) : ?>
		<p><?php esc_html_e( 'No registrations yet.', 'checkmate-checkin' ); ?></p>
		<?php return; ?>
	<?php endif; ?>
	<table class="widefat striped chkm-registrations">
		<thead><tr>
			<th><?php esc_html_e( 'People', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Contact', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Status', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Code', 'checkmate-checkin' ); ?></th>
			<?php foreach ( $fields as $field ) : ?>
				<th><?php echo esc_html( $field['label'] ); ?></th>
			<?php endforeach; ?>
			<th><?php esc_html_e( 'Registered', 'checkmate-checkin' ); ?></th>
			<?php if ( $payment ) : ?>
				<th><?php esc_html_e( 'Paid', 'checkmate-checkin' ); ?></th>
			<?php endif; ?>
			<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'checkmate-checkin' ); ?></span></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $regs as $reg ) : ?>
			<?php $answers = json_decode( (string) $reg->answers, true ); ?>
			<tr class="chkm-reg-<?php echo esc_attr( $reg->status ); ?>">
				<td>
					<?php
					$names = array();
					foreach ( $reg->people as $person ) {
						$names[] = trim( $person->first_name . ' ' . $person->last_name );
					}
					echo esc_html( implode( ', ', $names ) );
					?>
				</td>
				<td>
					<?php echo esc_html( $reg->contact_name ); ?>
					<?php if ( $contact && '' !== $reg->email ) : ?>
						<br><a href="mailto:<?php echo esc_attr( $reg->email ); ?>"><?php echo esc_html( $reg->email ); ?></a>
					<?php endif; ?>
					<?php if ( $contact && '' !== $reg->phone ) : ?>
						<br><a href="tel:<?php echo esc_attr( $reg->phone ); ?>"><?php echo esc_html( $reg->phone ); ?></a>
					<?php endif; ?>
				</td>
				<td><?php echo esc_html( chkm_registration_status_label( $reg->status ) ); ?></td>
				<td><code><?php echo esc_html( $reg->confirmation_code ); ?></code></td>
				<?php foreach ( $fields as $field ) : ?>
					<td><?php echo esc_html( is_array( $answers ) && isset( $answers[ $field['key'] ] ) && is_scalar( $answers[ $field['key'] ] ) ? (string) $answers[ $field['key'] ] : '' ); ?></td>
				<?php endforeach; ?>
				<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $reg->created_at . ' UTC' ) ) ); ?></td>
				<?php if ( $payment ) : ?>
					<td><?php chkm_render_registration_paid_cell( $event, $reg, $manage ); ?></td>
				<?php endif; ?>
				<td>
					<?php
					chkm_render_message_button(
						(int) $event->workspace_id,
						array(
							'household_id'    => (int) $reg->household_id,
							'user_id'         => (int) $reg->user_id,
							'registration_id' => (int) $reg->id,
						),
						(int) $event->id
					);
					?>
					<?php if ( $manage && 'cancelled' !== $reg->status ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="chkm_admin_cancel_registration">
							<input type="hidden" name="registration_id" value="<?php echo esc_attr( (string) $reg->id ); ?>">
							<?php wp_nonce_field( 'chkm_admin_cancel_registration' ); ?>
						<?php chkm_in_app_field(); ?>
							<button type="submit" class="button-link button-link-delete" onclick="return window.confirm(this.getAttribute('data-confirm'));" data-confirm="<?php esc_attr_e( 'Cancel this registration? The person will be told.', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Cancel', 'checkmate-checkin' ); ?></button>
						</form>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/** Label of a registration status. */
function chkm_registration_status_label( $status ) {
	$labels = array(
		'confirmed'  => __( 'Confirmed', 'checkmate-checkin' ),
		'waitlisted' => __( 'Waitlist', 'checkmate-checkin' ),
		'cancelled'  => __( 'Cancelled', 'checkmate-checkin' ),
	);
	return $labels[ $status ] ?? $status;
}

/** The events screen: the list, or the add/edit form. */
function chkm_render_events_page() {
	if ( ! current_user_can( 'chkm_admin_area' ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only routing and flags.
	$action = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';
	$notice = isset( $_GET['chkm_notice'] ) ? sanitize_key( $_GET['chkm_notice'] ) : '';
	$ws_id  = isset( $_GET['workspace'] ) ? absint( $_GET['workspace'] ) : 0;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$event = chkm_current_admin_event();

	echo '<div class="wrap chkm-events">';
	if ( 'new' === $action && chkm_workspace_ids_where( 'manage_activities' ) ) {
		chkm_events_notice( $notice );
		chkm_render_event_form( null, $ws_id );
	} elseif ( 'edit' === $action && $event ) {
		chkm_events_notice( $notice );
		chkm_render_event_form( $event );
	} else {
		chkm_render_events_list( $notice, $ws_id );
	}
	echo '</div>';
}

/**
 * The activities list, for the workspaces the current user can manage.
 *
 * @param string $notice Notice flag.
 * @param int    $ws_id  Show only this workspace (0 for all).
 */
function chkm_render_events_list( $notice, $ws_id = 0 ) {
	$ids    = chkm_workspace_ids_where( array( 'manage_activities', 'manage_registrations', 'schedule_volunteers' ) );
	$spaces = array();
	foreach ( chkm_get_workspaces( array( 'ids' => $ids ) ) as $space ) {
		$spaces[ (int) $space->id ] = $space;
	}
	if ( $ws_id && ! isset( $spaces[ $ws_id ] ) ) {
		$ws_id = 0;
	}
	$events  = chkm_get_events( array( 'workspace_ids' => $ws_id ? array( $ws_id ) : array_keys( $spaces ) ) );
	$presets = chkm_event_presets();
	$can_add = (bool) chkm_workspace_ids_where( 'manage_activities' );
	?>
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Activities', 'checkmate-checkin' ); ?></h1>
	<?php if ( $can_add ) : ?>
		<?php
		$add_url = chkm_events_admin_url(
			array_filter(
				array(
					'action'    => 'new',
					'workspace' => $ws_id,
				)
			)
		);
		?>
		<a href="<?php echo esc_url( $add_url ); ?>" class="page-title-action"><?php esc_html_e( 'Add activity', 'checkmate-checkin' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">
	<?php chkm_events_notice( $notice ); ?>
	<?php if ( ! $spaces ) : ?>
		<p>
			<?php esc_html_e( 'Activities belong to a workspace, and there are none you can manage yet.', 'checkmate-checkin' ); ?>
			<?php if ( current_user_can( CHKM_CAP_MANAGE_WORKSPACES ) ) : ?>
				<a href="<?php echo esc_url( chkm_workspaces_admin_url( array( 'action' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add a workspace', 'checkmate-checkin' ); ?></a>
			<?php endif; ?>
		</p>
		<?php return; ?>
	<?php endif; ?>
	<?php if ( count( $spaces ) > 1 ) : ?>
		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( chkm_events_admin_url() ); ?>" <?php echo 0 === $ws_id ? 'class="current"' : ''; ?>><?php esc_html_e( 'All workspaces', 'checkmate-checkin' ); ?></a></li>
			<?php foreach ( $spaces as $space ) : ?>
				<li>| <a href="<?php echo esc_url( chkm_events_admin_url( array( 'workspace' => $space->id ) ) ); ?>" <?php echo (int) $space->id === $ws_id ? 'class="current"' : ''; ?>><?php echo esc_html( $space->name ); ?></a></li>
			<?php endforeach; ?>
		</ul>
		<br class="clear">
	<?php endif; ?>
	<?php if ( ! $events ) : ?>
		<p><?php esc_html_e( 'No activities yet. Add one to get its check-in QR code.', 'checkmate-checkin' ); ?></p>
		<?php return; ?>
	<?php endif; ?>
	<table class="widefat striped chkm-events-table">
		<thead><tr>
			<th><?php esc_html_e( 'Activity', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Workspace', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'When', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Type', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Status', 'checkmate-checkin' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $events as $event ) : ?>
			<?php $space = $spaces[ (int) $event->workspace_id ] ?? null; ?>
			<tr>
				<td>
					<?php
					$edit_url = chkm_events_admin_url(
						array(
							'action' => 'edit',
							'event'  => $event->id,
						)
					);
					?>
					<strong><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $event->title ); ?></a></strong>
					<?php if ( '' !== $event->location ) : ?>
						<br><span class="description"><?php echo esc_html( $event->location ); ?></span>
					<?php endif; ?>
				</td>
				<td><?php chkm_render_workspace_badge( $space ); ?></td>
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
 * The add/edit form, with the activity's QR code when editing. People who
 * only manage registrations see the registrations, not the form.
 *
 * @param object|null $event Event row, or null for a new activity.
 * @param int         $ws_id Workspace a new activity starts in.
 */
function chkm_render_event_form( $event, $ws_id = 0 ) {
	$tz      = chkm_site_timezone();
	$presets = chkm_event_presets();
	$types   = chkm_workspace_types();
	$is_new  = null === $event;
	$spaces  = chkm_get_workspaces(
		array(
			'ids'    => chkm_workspace_ids_where( 'manage_activities' ),
			'status' => array( 'active', 'draft' ),
		)
	);
	if ( $is_new ) {
		$workspace = null;
		foreach ( $spaces as $space ) {
			if ( ! $workspace || (int) $space->id === (int) $ws_id ) {
				$workspace = $space;
			}
		}
		if ( ! $workspace ) {
			echo '<p>' . esc_html__( 'There is no active workspace you can add activities to.', 'checkmate-checkin' ) . '</p>';
			return;
		}
	} else {
		$workspace = chkm_event_workspace( $event );
	}
	$can_edit    = $is_new || chkm_can_in_event( 'manage_activities', $event );
	$modules     = $workspace ? chkm_workspace_module_list( $workspace ) : array_keys( chkm_workspace_modules() );
	$has_reg     = in_array( 'registration', $modules, true );
	$has_checkin = in_array( 'checkin', $modules, true );
	$has_pickup  = in_array( 'secure_pickup', $modules, true );
	$val         = function ( $field, $fallback = '' ) use ( $event ) {
		return ( $event && isset( $event->$field ) ) ? $event->$field : $fallback;
	};
	?>
	<h1><?php echo $is_new ? esc_html__( 'Add activity', 'checkmate-checkin' ) : esc_html( $event->title ); ?></h1>
	<p>
		<a href="<?php echo esc_url( chkm_events_admin_url( $workspace ? array( 'workspace' => $workspace->id ) : array() ) ); ?>">&larr; <?php esc_html_e( 'All activities', 'checkmate-checkin' ); ?></a>
		<?php if ( ! $is_new && $workspace ) : ?>
			· <?php chkm_render_workspace_badge( $workspace ); ?>
		<?php endif; ?>
	</p>

	<?php if ( ! $is_new && $has_checkin ) : ?>
		<h2><?php esc_html_e( 'Check-in QR code', 'checkmate-checkin' ); ?></h2>
		<p class="description"><?php esc_html_e( 'People scan this code to check in to this activity only. Print poster makes a sign in your colors, with your logo and pictures that fit the activity, to print or save as PDF.', 'checkmate-checkin' ); ?></p>
		<?php chkm_render_qr_panel( chkm_event_url( $event ), 'chkm_regenerate_event_key', array( 'event_id' => (string) $event->id ), 'chkm_regenerate_event_key', $can_edit, chkm_poster_url( $event ) ); ?>
		<?php $chkm_counts = chkm_event_attendance_counts( $event->id ); ?>
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: people here now, 2: check-ins, 3: check-outs */
					__( 'Here now: %1$d. Check-ins: %2$d. Check-outs: %3$d.', 'checkmate-checkin' ),
					$chkm_counts['here'],
					$chkm_counts['check_in'],
					$chkm_counts['check_out']
				)
			);
			?>
			<?php if ( chkm_can_in_event( 'run_station', $event ) ) : ?>
				<a href="<?php echo esc_url( add_query_arg( 'chkm_view', 'roster', chkm_event_url( $event ) ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( "Open Who's here (check people out from a phone or tablet)", 'checkmate-checkin' ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<?php
	if ( $event && function_exists( 'chkm_render_event_downloads' ) ) {
		chkm_render_event_downloads( $event );
	}
	if ( ! $can_edit ) {
		if ( ! empty( $event->registration_enabled ) && chkm_can_in_event( 'manage_registrations', $event ) ) {
			chkm_render_event_registrations( $event );
		}
		chkm_render_event_volunteers( $event );
		return;
	}
	?>

	<h2><?php esc_html_e( 'Details', 'checkmate-checkin' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="chkm_save_event">
		<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $val( 'id', 0 ) ); ?>">
		<?php if ( ! $is_new ) : ?>
			<input type="hidden" name="workspace_id" value="<?php echo esc_attr( (string) $event->workspace_id ); ?>">
		<?php endif; ?>
		<?php wp_nonce_field( 'chkm_save_event' ); ?>
				<?php chkm_in_app_field(); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="chkm-title"><?php esc_html_e( 'Name', 'checkmate-checkin' ); ?></label></th>
				<td><input type="text" id="chkm-title" name="title" class="regular-text" required value="<?php echo esc_attr( $val( 'title' ) ); ?>"></td>
			</tr>
			<?php if ( $is_new ) : ?>
			<tr>
				<th scope="row"><label for="chkm-workspace"><?php esc_html_e( 'Workspace', 'checkmate-checkin' ); ?></label></th>
				<td>
					<select id="chkm-workspace" name="workspace_id">
						<?php foreach ( $spaces as $space ) : ?>
							<option value="<?php echo esc_attr( (string) $space->id ); ?>" <?php selected( (int) $workspace->id, (int) $space->id ); ?>><?php echo esc_html( $space->name ); ?></option>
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
								<input type="radio" name="preset" value="<?php echo esc_attr( $key ); ?>" <?php checked( $val( 'preset', $types[ $workspace->ws_type ]['preset'] ?? 'general' ), $key ); ?>>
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
				<th scope="row"><?php esc_html_e( 'Repeats', 'checkmate-checkin' ); ?></th>
				<td><label><input type="checkbox" name="repeat_weekly" value="1" <?php checked( (int) $val( 'repeat_weekly', 0 ), 1 ); ?>> <?php esc_html_e( 'Every week, on the day and at the time it starts', 'checkmate-checkin' ); ?></label>
				<p class="description"><?php esc_html_e( "One activity with one QR code for every week, such as Sunday school. Check-in is open all day on that weekday (the times are shown to families but don't open or close it), and each week's Who's here starts empty.", 'checkmate-checkin' ); ?></p></td>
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
					<p class="description"><?php esc_html_e( 'Only open activities take check-ins.', 'checkmate-checkin' ); ?></p>
				</td>
			</tr>
			<?php if ( ! $is_new ) : ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Check-in rules', 'checkmate-checkin' ); ?></th>
				<td>
					<?php if ( $has_checkin ) : ?>
						<label><input type="checkbox" name="checkin_enabled" value="1" <?php checked( (int) $event->checkin_enabled, 1 ); ?>> <?php esc_html_e( 'People can check in and out with the QR code', 'checkmate-checkin' ); ?></label><br>
					<?php endif; ?>
					<label><input type="checkbox" name="allow_guests" value="1" <?php checked( (int) $event->allow_guests, 1 ); ?>> <?php esc_html_e( 'Guests can check in and register without an account', 'checkmate-checkin' ); ?></label><br>
					<?php if ( $has_pickup ) : ?>
						<label><input type="checkbox" name="secure_checkout" value="1" <?php checked( (int) $event->secure_checkout, 1 ); ?>> <?php esc_html_e( 'Secure check-out: hand out a pickup code at check-in and require it (or a signed-in household adult) at check-out', 'checkmate-checkin' ); ?></label><br>
					<?php endif; ?>
					<?php if ( $has_checkin ) : ?>
						<p><label for="chkm-door-check"><?php esc_html_e( 'Scan at the classroom door', 'checkmate-checkin' ); ?></label><br>
							<select id="chkm-door-check" name="door_check">
								<?php foreach ( chkm_door_modes() as $value => $label ) : ?>
									<option value="<?php echo (int) $value; ?>" <?php selected( (int) ( $event->door_check ?? 0 ), $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select></p>
						<p class="description"><?php esc_html_e( 'Staff receive children at the room door from Who\'s here or by scanning the family\'s pass. Kiosks and staff phones at a door count as received; see "Where is this kiosk?" when you make a station.', 'checkmate-checkin' ); ?></p>
					<?php endif; ?>
					<?php if ( $has_checkin ) : ?>
						<p><label for="chkm-checkin-mode"><?php esc_html_e( 'Who checks people in', 'checkmate-checkin' ); ?></label><br>
							<select id="chkm-checkin-mode" name="checkin_mode">
								<?php foreach ( chkm_checkin_modes() as $mode => $label ) : ?>
									<option value="<?php echo esc_attr( $mode ); ?>" <?php selected( chkm_event_checkin_mode( $event ), $mode ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select></p>
						<p class="description"><?php esc_html_e( 'With an attendant, families\' phones show their pass instead of check-in buttons, and the attendant scans it, chooses who is here and checks them in. At pickup the attendant scans the family\'s pickup code. Families on their phones: families check themselves in and out with the app.', 'checkmate-checkin' ); ?></p>
						<p><label for="chkm-time-limit"><?php esc_html_e( 'Time limit for children (minutes)', 'checkmate-checkin' ); ?></label><br>
							<input type="number" id="chkm-time-limit" name="time_limit" class="small-text" min="0" max="<?php echo (int) CHKM_TIME_LIMIT_MAX; ?>" step="1" value="<?php echo esc_attr( ! empty( $event->time_limit ) ? (string) (int) $event->time_limit : '' ); ?>"></p>
						<p class="description"><?php esc_html_e( 'Optional, such as 120 for childcare during a meeting. Who\'s here and the Coordinator screen warn about a child checked in longer than this. Children still here 15 minutes after the activity\'s end time are flagged too, with or without a limit.', 'checkmate-checkin' ); ?></p>
						<label><input type="checkbox" name="ask_location" value="1" <?php checked( (int) ( $event->ask_location ?? 0 ), 1 ); ?>> <?php esc_html_e( 'Ask parents where they will be (an optional box at check-in, shown to staff on Who\'s here)', 'checkmate-checkin' ); ?></label><br>
					<?php endif; ?>
					<?php if ( ! $has_checkin || ! $has_pickup ) : ?>
						<p class="description"><?php esc_html_e( 'Rules for modules this workspace has switched off are hidden.', 'checkmate-checkin' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<?php endif; ?>
			<?php if ( $has_checkin ) : ?>
			<tr>
				<th scope="row"><label for="chkm-screening"><?php esc_html_e( 'Screening questions', 'checkmate-checkin' ); ?></label></th>
				<td>
					<?php $screening_text = $event ? chkm_screening_questions_to_text( chkm_event_screening_questions( $event ) ) : ''; ?>
					<textarea id="chkm-screening" name="screening_questions" rows="3" class="large-text" placeholder="<?php echo esc_attr( chkm_sample_screening_questions() ); ?>"><?php echo esc_textarea( $screening_text ); ?></textarea>
					<?php chkm_render_use_sample( 'chkm-screening', 'screening_use_sample', chkm_sample_screening_questions(), $screening_text, __( 'Use the sample questions', 'checkmate-checkin' ) ); ?>
					<p class="description"><?php esc_html_e( 'Optional yes or no questions asked at every check-in, one per line. A Yes answer stops the check-in; add "| no" after a question when a No answer should stop it. Families are asked to see a staff member, and staff can let them in. Only the result is kept, for the days set under CheckMate → Settings.', 'checkmate-checkin' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="chkm-slip"><?php esc_html_e( 'Permission slip', 'checkmate-checkin' ); ?></label></th>
				<td>
					<?php $slip_text = $event ? (string) ( $event->slip_text ?? '' ) : ''; ?>
					<textarea id="chkm-slip" name="slip_text" rows="4" class="large-text" placeholder="<?php echo esc_attr( chkm_sample_slip_text() ); ?>"><?php echo esc_textarea( $slip_text ); ?></textarea>
					<?php chkm_render_use_sample( 'chkm-slip', 'slip_use_sample', chkm_sample_slip_text(), $slip_text, __( 'Use the sample permission slip', 'checkmate-checkin' ) ); ?>
					<p class="description"><?php esc_html_e( 'Optional. When filled in, a parent signs it on their phone (typing their name) the first time each child checks in to this activity, and again if you change the text. Staff see on Who\'s here who signed, and can check a child in without it.', 'checkmate-checkin' ); ?></p>
				</td>
			</tr>
			<?php else : ?>
				<input type="hidden" name="screening_questions" value="<?php echo esc_attr( $event ? chkm_screening_questions_to_text( chkm_event_screening_questions( $event ) ) : '' ); ?>">
				<input type="hidden" name="slip_text" value="<?php echo esc_attr( $event ? (string) ( $event->slip_text ?? '' ) : '' ); ?>">
			<?php endif; ?>
		</table>

		<?php if ( $has_reg ) : ?>
		<h2 id="chkm-registration"><?php esc_html_e( 'Registration', 'checkmate-checkin' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Sign-up', 'checkmate-checkin' ); ?></th>
				<td>
					<label><input type="checkbox" name="registration_enabled" value="1" <?php checked( (int) $val( 'registration_enabled', 0 ), 1 ); ?>> <?php esc_html_e( 'People can register ahead of time', 'checkmate-checkin' ); ?></label><br>
					<label><input type="checkbox" name="waitlist_enabled" value="1" <?php checked( (int) $val( 'waitlist_enabled', 1 ), 1 ); ?>> <?php esc_html_e( 'When the event is full, put new registrations on a waitlist', 'checkmate-checkin' ); ?></label>
					<p class="description"><?php esc_html_e( 'Capacity above limits how many people can be confirmed.', 'checkmate-checkin' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="chkm-reg-opens"><?php esc_html_e( 'Registration opens', 'checkmate-checkin' ); ?></label></th>
				<td><input type="datetime-local" id="chkm-reg-opens" name="registration_opens_at" value="<?php echo esc_attr( chkm_utc_to_local_input( $val( 'registration_opens_at' ), $tz ) ); ?>">
				<p class="description"><?php esc_html_e( 'Leave empty to open now.', 'checkmate-checkin' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="chkm-reg-closes"><?php esc_html_e( 'Registration closes', 'checkmate-checkin' ); ?></label></th>
				<td><input type="datetime-local" id="chkm-reg-closes" name="registration_closes_at" value="<?php echo esc_attr( chkm_utc_to_local_input( $val( 'registration_closes_at' ), $tz ) ); ?>">
				<p class="description"><?php esc_html_e( 'Leave empty to close when the event ends (or starts, if it has no end).', 'checkmate-checkin' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="chkm-form-fields"><?php esc_html_e( 'Questions', 'checkmate-checkin' ); ?></label></th>
				<td>
					<textarea id="chkm-form-fields" name="form_fields" rows="5" class="large-text code" placeholder="<?php echo esc_attr( "T-shirt size | select | required | S, M, L, XL\nAllergies or medical notes | textarea\nPhoto permission | checkbox" ); ?>"><?php echo esc_textarea( $event ? chkm_form_fields_to_text( chkm_event_form_fields( $event ) ) : '' ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Optional. One question per line: Question | type | required | choices. Types: text, textarea, email, phone, number, select (list the choices, separated by commas), checkbox.', 'checkmate-checkin' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="chkm-confirmation"><?php esc_html_e( 'Confirmation note', 'checkmate-checkin' ); ?></label></th>
				<td><textarea id="chkm-confirmation" name="confirmation_message" rows="3" class="large-text"><?php echo esc_textarea( (string) $val( 'confirmation_message' ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Optional. Added to the confirmation email and page, e.g. what to bring or where to park.', 'checkmate-checkin' ); ?></p></td>
			</tr>
			<?php
			$chkm_pay_methods = chkm_payment_methods();
			$chkm_pay_method  = (string) $val( 'payment_method', 'link' );
			$chkm_price_cents = (int) $val( 'price_cents', 0 );
			?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Payment', 'checkmate-checkin' ); ?></th>
				<td>
					<fieldset class="chkm-payment-method">
						<?php foreach ( $chkm_pay_methods as $chkm_key => $chkm_label ) : ?>
							<label><input type="radio" name="payment_method" value="<?php echo esc_attr( $chkm_key ); ?>" <?php checked( isset( $chkm_pay_methods[ $chkm_pay_method ] ) ? $chkm_pay_method : 'link', $chkm_key ); ?>> <?php echo esc_html( $chkm_label ); ?></label><br>
						<?php endforeach; ?>
					</fieldset>
					<?php if ( count( $chkm_pay_methods ) < 3 && current_user_can( CHKM_CAP_MANAGE_SETTINGS ) ) : ?>
						<p class="description"><a href="<?php echo esc_url( admin_url( 'admin.php?page=chkm-settings#chkm-payments' ) ); ?>"><?php esc_html_e( 'Connect Stripe or PayPal in Settings', 'checkmate-checkin' ); ?></a></p>
					<?php endif; ?>
					<?php if ( count( $chkm_pay_methods ) > 1 ) : ?>
						<p><label for="chkm-price"><?php esc_html_e( 'Price per person (Stripe or PayPal)', 'checkmate-checkin' ); ?></label><br>
						<input type="text" inputmode="decimal" id="chkm-price" name="price" class="small-text" value="<?php echo $chkm_price_cents > 0 ? esc_attr( number_format( $chkm_price_cents / 100, 2, '.', '' ) ) : ''; ?>" placeholder="25.00"> <?php echo esc_html( chkm_payment_settings()['currency'] ); ?></p>
						<p class="description"><?php esc_html_e( 'Each registration pays the price times its people. Leave empty for a free activity.', 'checkmate-checkin' ); ?></p>
					<?php else : ?>
						<input type="hidden" name="price" value="<?php echo $chkm_price_cents > 0 ? esc_attr( number_format( $chkm_price_cents / 100, 2, '.', '' ) ) : ''; ?>">
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="chkm-payment-url"><?php esc_html_e( 'Payment page', 'checkmate-checkin' ); ?></label></th>
				<td>
					<input type="url" id="chkm-payment-url" name="payment_url" class="large-text" placeholder="https://" value="<?php echo esc_attr( (string) $val( 'payment_url' ) ); ?>">
					<p class="description"><?php esc_html_e( 'Optional. A link to your payment or giving page (Kindrid, PayPal, Square, Stripe or any other). People who register get a Pay now button, and staff tick Paid on each registration once the payment comes in.', 'checkmate-checkin' ); ?></p>
					<label for="chkm-payment-note" class="screen-reader-text"><?php esc_html_e( 'Payment note', 'checkmate-checkin' ); ?></label>
					<input type="text" id="chkm-payment-note" name="payment_note" class="large-text" maxlength="200" placeholder="<?php esc_attr_e( 'e.g. $25 per child. Choose the Camp fund.', 'checkmate-checkin' ); ?>" value="<?php echo esc_attr( (string) $val( 'payment_note' ) ); ?>">
					<p class="description"><?php esc_html_e( 'Optional. Shown above the Pay button: the amount, or which fund to choose. The payment page link is used only with the first choice above.', 'checkmate-checkin' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="chkm-reminder"><?php esc_html_e( 'Reminder', 'checkmate-checkin' ); ?></label></th>
				<td>
					<select id="chkm-reminder" name="reminder_hours">
						<?php foreach ( chkm_reminder_choices() as $hours => $label ) : ?>
							<option value="<?php echo esc_attr( (string) $hours ); ?>" <?php selected( (int) $val( 'reminder_hours', $is_new ? 24 : 0 ), $hours ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Confirmed registrations get a reminder by email, or by text message when that is how they asked to be contacted. A weekly activity sends one before each week.', 'checkmate-checkin' ); ?></p>
				</td>
			</tr>
		</table>
		<?php else : ?>
			<input type="hidden" name="waitlist_enabled" value="<?php echo esc_attr( (string) $val( 'waitlist_enabled', 1 ) ); ?>">
			<input type="hidden" name="form_fields" value="<?php echo esc_attr( $event ? chkm_form_fields_to_text( chkm_event_form_fields( $event ) ) : '' ); ?>">
			<input type="hidden" name="confirmation_message" value="<?php echo esc_attr( (string) $val( 'confirmation_message' ) ); ?>">
			<input type="hidden" name="payment_url" value="<?php echo esc_attr( (string) $val( 'payment_url' ) ); ?>">
			<input type="hidden" name="payment_note" value="<?php echo esc_attr( (string) $val( 'payment_note' ) ); ?>">
			<input type="hidden" name="payment_method" value="<?php echo esc_attr( (string) $val( 'payment_method', 'link' ) ); ?>">
			<input type="hidden" name="price" value="<?php echo (int) $val( 'price_cents', 0 ) > 0 ? esc_attr( number_format( (int) $val( 'price_cents', 0 ) / 100, 2, '.', '' ) ) : ''; ?>">
			<input type="hidden" name="reminder_hours" value="<?php echo esc_attr( (string) $val( 'reminder_hours', 0 ) ); ?>">
		<?php endif; ?>
		<?php submit_button( $is_new ? __( 'Create activity', 'checkmate-checkin' ) : __( 'Save activity', 'checkmate-checkin' ) ); ?>
	</form>

	<?php
	if ( ! $is_new && ! empty( $event->registration_enabled ) ) {
		chkm_render_event_registrations( $event );
	}
	if ( ! $is_new ) {
		chkm_render_event_volunteers( $event );
	}
	?>

	<?php if ( ! $is_new ) : ?>
		<?php chkm_render_event_delete_forms( $event ); ?>
	<?php endif; ?>
	<?php
}

/**
 * The Delete activity section: the normal delete (Closed, nobody checked in,
 * history kept) and, for workspace admins and owners, delete everything.
 *
 * @param object $event Event row.
 */
function chkm_render_event_delete_forms( $event ) {
	$blockers = chkm_event_delete_blockers( $event );
	$here     = count( chkm_get_open_checkins( (int) $event->id ) );
	$history  = chkm_count_event_attendance( $event->id );
	?>
	<div class="chkm-delete-event" id="chkm-delete-event">
		<h2><?php esc_html_e( 'Delete activity', 'checkmate-checkin' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="chkm_delete_event">
			<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>">
			<?php wp_nonce_field( 'chkm_delete_event' ); ?>
			<?php chkm_in_app_field(); ?>
			<?php if ( $blockers ) : ?>
				<p class="description"><?php esc_html_e( 'To delete this activity:', 'checkmate-checkin' ); ?></p>
				<ul class="chkm-delete-steps">
					<li><?php echo in_array( 'checked_in', $blockers, true ) ? '&#9744; ' : '&#9745; '; ?>
						<?php
						if ( $here ) {
							/* translators: %d: number of people still checked in */
							echo esc_html( sprintf( _n( 'Check everyone out: %d person is still checked in.', 'Check everyone out: %d people are still checked in.', $here, 'checkmate-checkin' ), $here ) );
						} else {
							esc_html_e( 'Everyone is checked out.', 'checkmate-checkin' );
						}
						?>
					</li>
					<li><?php echo in_array( 'not_closed', $blockers, true ) ? '&#9744; ' : '&#9745; '; ?><?php esc_html_e( 'Set Status to Closed above and save.', 'checkmate-checkin' ); ?></li>
				</ul>
			<?php endif; ?>
			<button type="submit" class="button button-link-delete" <?php disabled( (bool) $blockers ); ?> onclick="return window.confirm(this.getAttribute('data-confirm'));" data-confirm="<?php esc_attr_e( 'Delete this activity? Its check-in history stays in Reports.', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Delete activity', 'checkmate-checkin' ); ?></button>
			<span class="description">
				<?php
				if ( $history ) {
					esc_html_e( 'Its check-in history, registrations and signed permission slips are kept in Reports.', 'checkmate-checkin' );
				} else {
					esc_html_e( 'Only Closed activities with nobody checked in can be deleted.', 'checkmate-checkin' );
				}
				?>
			</span>
		</form>
		<?php if ( chkm_may_force_delete_event( $event ) ) : ?>
			<details class="chkm-force-delete">
				<summary><?php esc_html_e( 'Delete everything (workspace admins and owners only)', 'checkmate-checkin' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="chkm_delete_event">
					<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>">
					<input type="hidden" name="force" value="1">
					<?php wp_nonce_field( 'chkm_delete_event' ); ?>
					<?php chkm_in_app_field(); ?>
					<p><?php esc_html_e( 'Deletes this activity now, even if it is open or people are checked in, with all its check-ins, registrations, signed permission slips and volunteer schedule. This can\'t be undone. Messages and urgent alerts sent about it stay with the families. Who did it, and how much was deleted, is kept in the workspace log.', 'checkmate-checkin' ); ?></p>
					<?php if ( $here ) : ?>
						<p class="chkm-warning"><strong>
						<?php
						/* translators: %d: number of people still checked in */
						echo esc_html( sprintf( _n( '%d person is still checked in. Their check-in will be deleted, and nobody will be able to check them out.', '%d people are still checked in. Their check-ins will be deleted, and nobody will be able to check them out.', $here, 'checkmate-checkin' ), $here ) );
						?>
						</strong></p>
					<?php endif; ?>
					<p>
						<label for="chkm-force-name">
						<?php
						/* translators: %s: activity name */
						echo esc_html( sprintf( __( 'Type the activity\'s name, %s, to confirm', 'checkmate-checkin' ), $event->title ) );
						?>
						</label><br>
						<input type="text" id="chkm-force-name" name="confirm_name" class="regular-text" autocomplete="off" required>
					</p>
					<p>
						<label for="chkm-force-reason"><?php esc_html_e( 'Reason (optional, kept in the log)', 'checkmate-checkin' ); ?></label><br>
						<input type="text" id="chkm-force-reason" name="reason" class="regular-text" maxlength="200">
					</p>
					<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete activity and all its history', 'checkmate-checkin' ); ?></button>
				</form>
			</details>
		<?php endif; ?>
	</div>
	<?php
}

