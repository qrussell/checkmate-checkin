<?php
/**
 * The app's "Urgent message" screen (?s=alert) and the banner families see.
 *
 * - ?s=alert                      Activities with people here, and recent messages.
 * - ?s=alert&event=ID[&scope=…]   Write: who to reach, a template, the message.
 * - ?s=alert&ws=ID&scope=workspace  Write, to everyone checked in across a workspace.
 * - ?s=alert&review=TOKEN         Check it and send.
 * - ?s=alert&id=ID                What happened for each family.
 *
 * Sending happens in includes/alerts.php (chkm_handle_alert()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Whether the current person may open the Urgent message screen at all. */
function chkm_app_may_send_alerts() {
	return is_user_logged_in() && ! chkm_acting_station() && (bool) chkm_workspace_ids_where( 'send_alerts' );
}

/**
 * The red "Urgent message" button, for one activity or for the screen's list.
 *
 * @param object|null $event Event row, or null for the list of activities.
 * @param string      $css_class Extra class.
 */
function chkm_render_alert_button( $event = null, $css_class = '' ) {
	if ( $event ? ! chkm_may_send_alerts( (int) $event->workspace_id ) : ! chkm_app_may_send_alerts() ) {
		return;
	}
	$args = array( 's' => 'alert' );
	if ( $event ) {
		$args['event'] = (int) $event->id;
	}
	printf(
		'<a class="chkm-button chkm-button-danger chkm-alert-button %1$s" href="%2$s"><span class="dashicons dashicons-megaphone" aria-hidden="true"></span> %3$s</a>',
		esc_attr( $css_class ),
		esc_url( chkm_app_url( $args ) ),
		esc_html__( 'Urgent message to families', 'checkmate-checkin' )
	);
}

/** The Urgent message screen. */
function chkm_render_app_alert() {
	if ( ! chkm_app_may_send_alerts() ) {
		echo '<p class="chkm-alert" role="status">' . esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only routing.
	$msg = isset( $_GET['m'] ) ? sanitize_key( wp_unslash( $_GET['m'] ) ) : '';
	$all = chkm_alert_messages();
	if ( isset( $all[ $msg ] ) ) {
		printf( '<p class="%1$s" role="status">%2$s</p>', $all[ $msg ][0] ? 'chkm-ok' : 'chkm-alert', esc_html( $all[ $msg ][1] ) );
	}
	if ( isset( $_GET['review'] ) ) {
		chkm_render_alert_review( sanitize_key( wp_unslash( $_GET['review'] ) ) );
		return;
	}
	if ( isset( $_GET['id'] ) ) {
		chkm_render_alert_log( absint( $_GET['id'] ) );
		return;
	}
	if ( isset( $_GET['event'] ) || isset( $_GET['ws'] ) ) {
		chkm_render_alert_compose(
			array(
				'event_id'     => isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0,
				'workspace_id' => isset( $_GET['ws'] ) ? absint( $_GET['ws'] ) : 0,
				'scope'        => isset( $_GET['scope'] ) ? sanitize_key( wp_unslash( $_GET['scope'] ) ) : ( isset( $_GET['event'] ) ? 'event' : 'workspace' ),
				'room_id'      => isset( $_GET['room'] ) ? absint( $_GET['room'] ) : 0,
				'template'     => isset( $_GET['template'] ) ? sanitize_key( wp_unslash( $_GET['template'] ) ) : '',
				'edit'         => isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : '',
			)
		);
		return;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	chkm_render_alert_start();
}

/** Start: activities with people here now, then recent messages. */
function chkm_render_alert_start() {
	$ids = chkm_workspace_ids_where( 'send_alerts' );
	?>
	<h1><?php esc_html_e( 'Urgent message', 'checkmate-checkin' ); ?></h1>
	<?php chkm_hint( array( __( 'Reach the families of everyone checked in right now, by email, by text when texts are set up, and with a banner in their app.', 'checkmate-checkin' ), __( 'Choose the activity first. You can then choose one room, or everyone checked in across the workspace.', 'checkmate-checkin' ) ) ); ?>
	<?php
	$any = false;
	foreach ( chkm_get_workspaces(
		array(
			'ids'      => $ids,
			'practice' => 'any',
		)
	) as $ws ) {
		if ( chkm_workspace_is_closed( $ws ) || ! chkm_may_send_alerts( (int) $ws->id ) ) {
			continue;
		}
		foreach ( chkm_alert_open_events( (int) $ws->id ) as $event ) {
			$here = count( chkm_get_open_checkins( (int) $event->id ) );
			if ( ! $here ) {
				continue;
			}
			$any = true;
			?>
			<?php
			$pick_url = chkm_app_url(
				array(
					's'     => 'alert',
					'event' => (int) $event->id,
				)
			);
			?>
			<a class="chkm-alert-pick" href="<?php echo esc_url( $pick_url ); ?>">
				<strong><?php echo esc_html( $event->title ); ?></strong>
				<span>
					<?php
					/* translators: 1: workspace, 2: people here now */
					echo esc_html( sprintf( _n( '%1$s · %2$d here now', '%1$s · %2$d here now', $here, 'checkmate-checkin' ), $ws->name, $here ) );
					?>
				</span>
			</a>
			<?php
		}
	}
	if ( ! $any ) {
		echo '<p class="chkm-note">' . esc_html__( 'Nobody is checked in right now, so there is nobody to message.', 'checkmate-checkin' ) . '</p>';
	}
	chkm_render_recent_alerts( $ids );
}

/**
 * Recent messages, linking to their delivery log.
 *
 * @param int[] $workspace_ids Workspaces.
 */
function chkm_render_recent_alerts( array $workspace_ids ) {
	$rows = chkm_get_recent_alerts( $workspace_ids, 10 );
	if ( ! $rows ) {
		return;
	}
	$tz = chkm_site_timezone();
	?>
	<h2><?php esc_html_e( 'Sent lately', 'checkmate-checkin' ); ?></h2>
	<ul class="chkm-alert-history">
		<?php foreach ( $rows as $row ) : ?>
			<li>
				<?php
				$row_url = chkm_app_url(
					array(
						's'  => 'alert',
						'id' => (int) $row->id,
					)
				);
				?>
				<a href="<?php echo esc_url( $row_url ); ?>">
					<strong><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row->created_at . ' UTC' ), $tz ) ); ?></strong>
					<?php if ( ! empty( $row->practice ) ) : ?>
						<span class="chkm-alert-badge"><?php esc_html_e( 'Practice', 'checkmate-checkin' ); ?></span>
					<?php endif; ?>
					<span><?php echo esc_html( $row->place ); ?> · <?php echo esc_html( sprintf( /* translators: %d: families */ _n( '%d family', '%d families', (int) $row->families, 'checkmate-checkin' ), (int) $row->families ) ); ?></span>
					<span class="chkm-alert-history-text"><?php echo esc_html( wp_trim_words( $row->message, 14 ) ); ?></span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php
}

/**
 * Write a message: who to reach, a template, the text.
 *
 * @param array $args event_id, workspace_id, scope, room_id, template, edit (review token).
 */
function chkm_render_alert_compose( array $args ) {
	$message  = '';
	$template = $args['template'];
	if ( '' !== $args['edit'] ) {
		$draft = get_transient( 'chkm_alert_' . get_current_user_id() . '_' . $args['edit'] );
		if ( is_array( $draft ) ) {
			$args     = array_merge( $args, $draft );
			$message  = (string) $draft['message'];
			$template = (string) $draft['template'];
		}
	}
	$target = chkm_alert_target( $args );
	if ( is_wp_error( $target ) || ! chkm_may_send_alerts( (int) $target['workspace']->id ) ) {
		echo '<p class="chkm-alert" role="status">' . esc_html__( 'That activity is not open to you here.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	$ws    = $target['workspace'];
	$event = $target['event'] ? $target['event'] : ( ! empty( $args['event_id'] ) ? chkm_get_event( absint( $args['event_id'] ) ) : null );

	// Who: this activity, one of its rooms, or the whole workspace.
	$choices = array();
	if ( $event ) {
		$t         = chkm_alert_target(
			array(
				'scope'    => 'event',
				'event_id' => (int) $event->id,
			)
		);
		$choices[] = array( 'event', 0, $event->title, chkm_alert_summary( chkm_alert_recipients( $t ) ) );
		$open      = chkm_get_open_checkins( (int) $event->id );
		$in_room   = chkm_room_counts( $open );
		foreach ( chkm_event_rooms( $event ) as $room ) {
			if ( empty( $in_room[ (int) $room->id ] ) ) {
				continue;
			}
			$t = chkm_alert_target(
				array(
					'scope'    => 'room',
					'event_id' => (int) $event->id,
					'room_id'  => (int) $room->id,
				)
			);
			/* translators: %s: room name */
			$choices[] = array( 'room', (int) $room->id, sprintf( __( 'Only %s', 'checkmate-checkin' ), $room->name ), chkm_alert_summary( chkm_alert_recipients( $t ) ) );
		}
	}
	if ( count( chkm_alert_open_events( (int) $ws->id ) ) > 1 || ! $event ) {
		$t = chkm_alert_target(
			array(
				'scope'        => 'workspace',
				'workspace_id' => (int) $ws->id,
			)
		);
		/* translators: %s: workspace name */
		$choices[] = array( 'workspace', 0, sprintf( __( 'Everyone checked in across %s', 'checkmate-checkin' ), $ws->name ), chkm_alert_summary( chkm_alert_recipients( $t ) ) );
	}
	$templates = chkm_alert_templates();
	$practice  = chkm_alert_is_practice( (int) $ws->id );
	?>
	<p><a href="<?php echo esc_url( chkm_app_url( array( 's' => 'alert' ) ) ); ?>">&larr; <?php esc_html_e( 'Urgent message', 'checkmate-checkin' ); ?></a></p>
	<h1><?php esc_html_e( 'Urgent message to families', 'checkmate-checkin' ); ?></h1>
	<?php if ( $practice ) : ?>
		<p class="chkm-note chkm-alert-practice"><?php esc_html_e( 'Practice workspace: nothing will be sent. The message is only recorded so you can see how it works.', 'checkmate-checkin' ); ?></p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-alert-form">
		<input type="hidden" name="action" value="chkm_alert">
		<input type="hidden" name="op" value="review">
		<?php wp_nonce_field( 'chkm_alert' ); ?>
		<?php if ( $event ) : ?>
			<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>">
		<?php endif; ?>
		<input type="hidden" name="workspace_id" value="<?php echo esc_attr( (string) $ws->id ); ?>">
		<fieldset class="chkm-alert-who">
			<legend><?php esc_html_e( 'Who gets it', 'checkmate-checkin' ); ?></legend>
			<?php foreach ( $choices as $i => $c ) : ?>
				<?php
				$checked = $target['scope'] === $c[0] && ( 'room' !== $c[0] || (int) ( $target['room']->id ?? 0 ) === (int) $c[1] );
				$value   = 'room' === $c[0] ? 'room:' . $c[1] : $c[0];
				?>
				<label class="chkm-choice">
					<input type="radio" name="who" value="<?php echo esc_attr( $value ); ?>"<?php checked( $checked || ( 0 === $i && ! array_filter( $choices, fn( $x ) => $x[0] === $target['scope'] ) ) ); ?>>
					<span>
						<strong><?php echo esc_html( $c[2] ); ?></strong>
						<small>
							<?php
							/* translators: 1: families, 2: people */
							echo esc_html( sprintf( __( '%1$d families of %2$d people here now', 'checkmate-checkin' ), $c[3]['families'], $c[3]['people'] ) );
							?>
						</small>
					</span>
				</label>
			<?php endforeach; ?>
		</fieldset>
		<fieldset class="chkm-alert-templates">
			<legend><?php esc_html_e( 'Start from', 'checkmate-checkin' ); ?></legend>
			<div class="chkm-choice-chips">
				<?php foreach ( $templates as $key => $tpl ) : ?>
					<label class="chkm-choice-chip">
						<input type="radio" name="template" value="<?php echo esc_attr( $key ); ?>" data-text="<?php echo esc_attr( chkm_alert_fill( $tpl['text'], $target['place'] ) ); ?>"<?php checked( $template, $key ); ?>>
						<span><?php echo esc_html( $tpl['label'] ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<p>
			<label for="chkm-alert-message"><?php esc_html_e( 'Message', 'checkmate-checkin' ); ?></label>
			<textarea id="chkm-alert-message" name="message" rows="6" maxlength="<?php echo esc_attr( (string) CHKM_ALERT_MAX_LENGTH ); ?>" placeholder="<?php esc_attr_e( 'Choose a message above, or write your own. Say what is happening and what parents should do.', 'checkmate-checkin' ); ?>"><?php echo esc_textarea( $message ); ?></textarea>
		</p>
		<?php chkm_hint( array( __( 'Keep it short and calm. Say what is happening, that the children are with staff, and what parents should do now.', 'checkmate-checkin' ), __( 'Nothing is sent yet. The next step shows how many families get it, and you send it from there.', 'checkmate-checkin' ) ) ); ?>
		<p class="chkm-button-row"><button type="submit" class="chkm-button"><?php esc_html_e( 'Review', 'checkmate-checkin' ); ?></button></p>
	</form>
	<script>
	( function () {
		var form = document.querySelector( '.chkm-alert-form' );
		if ( ! form ) { return; }
		var box = form.querySelector( 'textarea' ), last = '';
		form.querySelectorAll( 'input[name="template"]' ).forEach( function ( r ) {
			r.addEventListener( 'change', function () {
				if ( box.value.trim() === '' || box.value === last ) {
					box.value = r.dataset.text || '';
					last = box.value;
				}
				box.focus();
			} );
		} );
	} )();
	</script>
	<?php
}

/**
 * Check a message and send it.
 *
 * @param string $token Review token.
 */
function chkm_render_alert_review( $token ) {
	$draft = get_transient( 'chkm_alert_' . get_current_user_id() . '_' . $token );
	if ( ! is_array( $draft ) ) {
		echo '<p class="chkm-alert" role="status">' . esc_html( chkm_alert_messages()['alert_gone'][1] ) . '</p>';
		chkm_render_alert_start();
		return;
	}
	$target = chkm_alert_target( $draft );
	if ( is_wp_error( $target ) || ! chkm_may_send_alerts( (int) $target['workspace']->id ) ) {
		echo '<p class="chkm-alert" role="status">' . esc_html__( 'That activity is not open to you here.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	$recipients                                = chkm_alert_recipients( $target );
	$sum                                       = chkm_alert_summary( $recipients );
	$practice                                  = chkm_alert_is_practice( (int) $target['workspace']->id );
	$edit                                      = array(
		's'    => 'alert',
		'edit' => $token,
	);
	$edit[ $target['event'] ? 'event' : 'ws' ] = $target['event'] ? (int) $target['event']->id : (int) $target['workspace']->id;
	?>
	<h1><?php esc_html_e( 'Check and send', 'checkmate-checkin' ); ?></h1>
	<?php if ( $practice ) : ?>
		<p class="chkm-note chkm-alert-practice"><?php esc_html_e( 'Practice workspace: nothing will be sent. The message is only recorded so you can see how it works.', 'checkmate-checkin' ); ?></p>
	<?php endif; ?>
	<section class="chkm-alert-preview">
		<p class="chkm-alert-preview-to"><?php echo esc_html( $target['place'] ); ?></p>
		<p class="chkm-alert-preview-text"><?php echo nl2br( esc_html( $draft['message'] ) ); ?></p>
	</section>
	<?php if ( ! $recipients ) : ?>
		<p class="chkm-alert" role="status"><?php echo esc_html( chkm_alert_messages()['alert_nobody'][1] ); ?></p>
		<p><a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( chkm_app_url( $edit ) ); ?>"><?php esc_html_e( 'Edit', 'checkmate-checkin' ); ?></a></p>
		<?php
		return;
	endif;
	?>
	<ul class="chkm-alert-reach">
		<li>
			<?php
			/* translators: 1: families, 2: people */
			echo esc_html( sprintf( __( '%1$d families of %2$d people here now', 'checkmate-checkin' ), $sum['families'], $sum['people'] ) );
			?>
		</li>
		<li>
			<?php
			/* translators: %d: email addresses */
			echo esc_html( sprintf( _n( 'Email to %d address', 'Email to %d addresses', $sum['emails'], 'checkmate-checkin' ), $sum['emails'] ) );
			?>
		</li>
		<li>
			<?php
			if ( chkm_can_send_texts() ) {
				/* translators: %d: phone numbers */
				echo esc_html( sprintf( _n( 'Text to %d phone', 'Text to %d phones', $sum['phones'], 'checkmate-checkin' ), $sum['phones'] ) );
			} else {
				esc_html_e( 'No texts: text messages are not set up on this site.', 'checkmate-checkin' );
			}
			?>
		</li>
		<?php if ( chkm_push_ready() ) : ?>
			<li>
				<?php
				/* translators: %d: phones or browsers with app notifications on */
				echo esc_html( sprintf( _n( 'App notification to %d phone', 'App notifications to %d phones', $sum['devices'], 'checkmate-checkin' ), $sum['devices'] ) );
				?>
			</li>
		<?php endif; ?>
		<li><?php esc_html_e( 'A banner in the app for parents who are signed in', 'checkmate-checkin' ); ?></li>
	</ul>
	<?php if ( $sum['unreachable'] ) : ?>
		<p class="chkm-alert">
			<?php
			/* translators: %d: families */
			echo esc_html( sprintf( _n( '%d family has no email or phone we can use. Reach them another way.', '%d families have no email or phone we can use. Reach them another way.', $sum['unreachable'], 'checkmate-checkin' ), $sum['unreachable'] ) );
			?>
		</p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-alert-send">
		<input type="hidden" name="action" value="chkm_alert">
		<input type="hidden" name="op" value="send">
		<input type="hidden" name="review" value="<?php echo esc_attr( $token ); ?>">
		<?php wp_nonce_field( 'chkm_alert' ); ?>
		<p class="chkm-button-row">
			<a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( chkm_app_url( $edit ) ); ?>"><?php esc_html_e( 'Edit', 'checkmate-checkin' ); ?></a>
			<button type="submit" class="chkm-button chkm-button-danger" data-chkm-once>
				<?php
				/* translators: %d: families */
				echo esc_html( sprintf( _n( 'Send now to %d family', 'Send now to %d families', $sum['families'], 'checkmate-checkin' ), $sum['families'] ) );
				?>
			</button>
		</p>
	</form>
	<script>
	document.querySelectorAll( '.chkm-alert-send' ).forEach( function ( f ) {
		f.addEventListener( 'submit', function () {
			var b = f.querySelector( '[data-chkm-once]' );
			if ( b ) { b.disabled = true; b.textContent = <?php echo wp_json_encode( __( 'Sending…', 'checkmate-checkin' ) ); ?>; }
		} );
	} );
	</script>
	<?php
}

/**
 * What happened for each family.
 *
 * @param int $id Alert id.
 */
function chkm_render_alert_log( $id ) {
	$alert = chkm_get_alert( $id );
	if ( ! $alert || ! chkm_can( 'send_alerts', (int) $alert->workspace_id ) ) {
		echo '<p class="chkm-alert" role="status">' . esc_html__( 'That message is not open to you here.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	$rows   = chkm_get_alert_recipients( (int) $alert->id );
	$labels = chkm_alert_status_labels();
	$tz     = chkm_site_timezone();
	$fmt    = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	$seen   = count( array_filter( wp_list_pluck( $rows, 'seen_at' ) ) );
	$again  = array(
		's'        => 'alert',
		'scope'    => $alert->scope,
		'template' => 'all_clear',
	);
	if ( (int) $alert->event_id ) {
		$again['event'] = (int) $alert->event_id;
	} else {
		$again['ws'] = (int) $alert->workspace_id;
	}
	if ( $alert->room_id ) {
		$again['room'] = (int) $alert->room_id;
	}
	?>
	<p><a href="<?php echo esc_url( chkm_app_url( array( 's' => 'alert' ) ) ); ?>">&larr; <?php esc_html_e( 'Urgent message', 'checkmate-checkin' ); ?></a></p>
	<h1><?php esc_html_e( 'Message sent', 'checkmate-checkin' ); ?></h1>
	<?php if ( ! empty( $alert->practice ) ) : ?>
		<p class="chkm-note chkm-alert-practice"><?php esc_html_e( 'Practice: nothing was sent.', 'checkmate-checkin' ); ?></p>
	<?php endif; ?>
	<section class="chkm-alert-preview">
		<p class="chkm-alert-preview-to"><?php echo esc_html( $alert->place ); ?></p>
		<p class="chkm-alert-preview-text"><?php echo nl2br( esc_html( $alert->message ) ); ?></p>
		<p class="chkm-meta">
			<?php
			/* translators: 1: sender, 2: date and time */
			echo esc_html( sprintf( __( 'Sent by %1$s, %2$s', 'checkmate-checkin' ), $alert->sender_name ? $alert->sender_name : '—', wp_date( $fmt, strtotime( $alert->created_at . ' UTC' ), $tz ) ) );
			?>
		</p>
	</section>
	<dl class="chkm-app-counts">
		<div><dt><?php esc_html_e( 'Families', 'checkmate-checkin' ); ?></dt><dd><?php echo esc_html( (string) (int) $alert->families ); ?></dd></div>
		<div><dt><?php esc_html_e( 'Emails sent', 'checkmate-checkin' ); ?></dt><dd><?php echo esc_html( (string) (int) $alert->emails_sent ); ?></dd></div>
		<div><dt><?php esc_html_e( 'Texts sent', 'checkmate-checkin' ); ?></dt><dd><?php echo esc_html( (string) (int) $alert->texts_sent ); ?></dd></div>
		<div><dt><?php esc_html_e( 'Notifications sent', 'checkmate-checkin' ); ?></dt><dd><?php echo esc_html( (string) (int) ( $alert->pushes_sent ?? 0 ) ); ?></dd></div>
		<div><dt><?php esc_html_e( 'Seen in app', 'checkmate-checkin' ); ?></dt><dd><?php echo esc_html( (string) $seen ); ?></dd></div>
	</dl>
	<?php if ( (int) $alert->failed ) : ?>
		<p class="chkm-alert">
			<?php
			/* translators: %d: failed emails and texts */
			echo esc_html( sprintf( _n( '%d email or text could not be sent. Call those families.', '%d emails or texts could not be sent. Call those families.', (int) $alert->failed, 'checkmate-checkin' ), (int) $alert->failed ) );
			?>
		</p>
	<?php endif; ?>
	<p><a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( chkm_app_url( $again ) ); ?>"><?php esc_html_e( 'Send an update', 'checkmate-checkin' ); ?></a></p>
	<h2><?php esc_html_e( 'Each family', 'checkmate-checkin' ); ?></h2>
	<ul class="chkm-alert-families">
		<?php foreach ( $rows as $r ) : ?>
			<?php $bad = in_array( $r->email_status, array( 'failed', 'none' ), true ) && in_array( $r->text_status, array( 'failed', 'none', 'off' ), true ) && ! in_array( $r->push_status ?? 'none', array( 'sent', 'partial' ), true ) && ! $r->seen_at; ?>
			<li class="<?php echo $bad ? 'chkm-alert-family-bad' : ''; ?>">
				<strong><?php echo esc_html( $r->label ); ?></strong>
				<?php if ( $r->people !== $r->label ) : ?>
					<span class="chkm-meta"><?php echo esc_html( $r->people ); ?></span>
				<?php endif; ?>
				<span class="chkm-alert-status">
					<span class="chkm-alert-st chkm-alert-st-<?php echo esc_attr( $r->email_status ); ?>"><?php esc_html_e( 'Email', 'checkmate-checkin' ); ?>: <?php echo esc_html( $labels[ $r->email_status ] ?? $r->email_status ); ?></span>
					<span class="chkm-alert-st chkm-alert-st-<?php echo esc_attr( $r->text_status ); ?>"><?php esc_html_e( 'Text', 'checkmate-checkin' ); ?>: <?php echo esc_html( $labels[ $r->text_status ] ?? $r->text_status ); ?></span>
					<?php if ( isset( $r->push_status ) ) : ?>
						<span class="chkm-alert-st chkm-alert-st-<?php echo esc_attr( 'nodevice' === $r->push_status ? 'off' : $r->push_status ); ?>"><?php esc_html_e( 'App', 'checkmate-checkin' ); ?>: <?php echo esc_html( $labels[ $r->push_status ] ?? $r->push_status ); ?></span>
					<?php endif; ?>
					<?php if ( $r->seen_at ) : ?>
						<span class="chkm-alert-st chkm-alert-st-sent">
							<?php
							/* translators: %s: time */
							echo esc_html( sprintf( __( 'Seen %s', 'checkmate-checkin' ), wp_date( get_option( 'time_format' ), strtotime( $r->seen_at . ' UTC' ), $tz ) ) );
							?>
						</span>
					<?php endif; ?>
				</span>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php
}

/**
 * Urgent messages for the signed-in person's family, at the top of the app
 * and the account page, until they tap "Got it" or it is 12 hours old.
 *
 * @param string $back Where "Got it" returns to.
 */
function chkm_render_alert_banners( $back = '' ) {
	if ( ! is_user_logged_in() || chkm_acting_station() ) {
		return;
	}
	$rows = chkm_active_alerts_for_user( get_current_user_id() );
	if ( ! $rows ) {
		return;
	}
	$tz = chkm_site_timezone();
	foreach ( $rows as $row ) {
		?>
		<section class="chkm-urgent" role="alert">
			<p class="chkm-urgent-label">
				<span class="dashicons dashicons-megaphone" aria-hidden="true"></span>
				<?php
				/* translators: 1: workspace, 2: time */
				echo esc_html( sprintf( __( 'Urgent from %1$s · %2$s', 'checkmate-checkin' ), $row->workspace_name, wp_date( get_option( 'time_format' ), strtotime( $row->created_at . ' UTC' ), $tz ) ) );
				?>
				<?php if ( ! empty( $row->practice ) ) : ?>
					<span class="chkm-alert-badge"><?php esc_html_e( 'Practice', 'checkmate-checkin' ); ?></span>
				<?php endif; ?>
			</p>
			<p class="chkm-urgent-text"><?php echo nl2br( esc_html( $row->message ) ); ?></p>
			<?php if ( '' !== (string) $row->people ) : ?>
				<p class="chkm-urgent-who">
					<?php
					/* translators: %s: names */
					echo esc_html( sprintf( __( 'About: %s', 'checkmate-checkin' ), $row->people ) );
					?>
				</p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="chkm_alert">
				<input type="hidden" name="op" value="seen">
				<input type="hidden" name="recipient" value="<?php echo esc_attr( (string) $row->id ); ?>">
				<input type="hidden" name="back" value="<?php echo esc_attr( '' !== $back ? $back : chkm_app_url() ); ?>">
				<?php wp_nonce_field( 'chkm_alert' ); ?>
				<button type="submit" class="chkm-button"><?php esc_html_e( 'Got it', 'checkmate-checkin' ); ?></button>
			</form>
		</section>
		<?php
	}
}
