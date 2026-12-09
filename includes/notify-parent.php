<?php
/**
 * Message one family from Who's here: "Please come to the Nursery, Sofia
 * needs you", "Leo is ready to be picked up", or anything staff type.
 *
 * Staff with the message_people permission (and, for a role limited to some
 * rooms, only for children of their rooms) open "Message parent" on a
 * person's row, pick a ready-made message or write one, and send. It goes
 * through chkm_send_message(): an app notification to the household's
 * accounts and whoever checked the person in, and when no device took it, a
 * text (if the family prefers texts and texts are set up) or an email.
 * A guest's phone gets a text when texts are set up.
 *
 * Each message is written to the workspace's log against the check-in, so
 * the row shows when the family was last messaged, by whom and how it
 * arrived. Practice workspaces send nothing (chkm_message_dry_run).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Longest message staff may type. */
define( 'CHKM_PARENT_MESSAGE_MAX', 300 );

/**
 * Ready-made messages. {name} is the person, {room} their room (or the
 * activity when they have none).
 *
 * @return array<string, array{label: string, text: string}>
 */
function chkm_parent_message_templates() {
	return array(
		'come_room' => array(
			'label' => __( 'Please come to the room', 'checkmate-checkin' ),
			'text'  => __( 'Please come to {room}: {name} needs you. Nothing urgent is wrong; a staff member will meet you.', 'checkmate-checkin' ),
		),
		'pickup'    => array(
			'label' => __( 'Ready to be picked up', 'checkmate-checkin' ),
			'text'  => __( '{name} is ready to be picked up from {room}.', 'checkmate-checkin' ),
		),
		'supplies'  => array(
			'label' => __( 'Bring supplies', 'checkmate-checkin' ),
			'text'  => __( 'Could you bring a diaper or a change of clothes for {name} to {room}? Thank you!', 'checkmate-checkin' ),
		),
		'custom'    => array(
			'label' => __( 'Write my own', 'checkmate-checkin' ),
			'text'  => '',
		),
	);
}

/**
 * The message to send: the typed text, or the template's with the name and
 * room filled in; trimmed and cut to CHKM_PARENT_MESSAGE_MAX.
 *
 * @param string $template Template key.
 * @param string $typed    Typed text ('' to use the template).
 * @param string $name     Person's first name.
 * @param string $room     Room or activity.
 * @return string '' when there is nothing to send.
 */
function chkm_parent_message_text( $template, $typed, $name, $room ) {
	$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $typed ) ) );
	if ( '' === $text ) {
		$templates = chkm_parent_message_templates();
		$text      = isset( $templates[ $template ] ) ? $templates[ $template ]['text'] : '';
		$text      = str_replace( array( '{name}', '{room}' ), array( (string) $name, (string) $room ), $text );
	}
	return mb_substr( $text, 0, CHKM_PARENT_MESSAGE_MAX );
}

/**
 * How a sent message arrived, in words.
 *
 * @param array $result From chkm_send_message() (or [] for nothing known).
 * @return string
 */
function chkm_parent_message_how( array $result ) {
	if ( ! empty( $result['dry_run'] ) ) {
		return __( 'practice: nothing was sent', 'checkmate-checkin' );
	}
	$how = array();
	if ( ! empty( $result['push'] ) ) {
		$how[] = __( 'app notification', 'checkmate-checkin' );
	}
	if ( ! empty( $result['text'] ) ) {
		$how[] = __( 'text', 'checkmate-checkin' );
	}
	if ( ! empty( $result['email'] ) ) {
		$how[] = __( 'email', 'checkmate-checkin' );
	}
	return $how ? implode( ', ', $how ) : __( 'could not be delivered', 'checkmate-checkin' );
}

/**
 * Whether the person here may message a check-in's family.
 *
 * @param object $event   Event row.
 * @param object $checkin Attendance row.
 * @return bool
 */
function chkm_may_message_parent( $event, $checkin ) {
	if ( ! is_user_logged_in() || chkm_acting_station() || ! chkm_can_in_event( 'message_people', $event ) ) {
		return false;
	}
	$limits = chkm_event_room_limits( $event );
	return ! $limits || in_array( (int) $checkin->room_id, $limits, true );
}

/**
 * Who a check-in's family message goes to.
 *
 * @param object $checkin Attendance row.
 * @return array{user_ids: int[], email: string, phone: string, prefers: string, label: string}
 */
function chkm_parent_message_recipient( $checkin ) {
	$home  = ! empty( $checkin->household_id ) ? chkm_get_household( (int) $checkin->household_id ) : null;
	$users = $home ? chkm_household_user_ids( (int) $home->id ) : array();
	if ( ! empty( $checkin->user_id ) ) {
		$users[] = (int) $checkin->user_id;
	}
	$email = $home ? (string) $home->email : '';
	if ( '' === $email && $home && $home->owner_user_id ) {
		$owner = get_userdata( (int) $home->owner_user_id );
		$email = $owner ? (string) $owner->user_email : '';
	}
	return array(
		'user_ids' => array_values( array_unique( array_filter( array_map( 'intval', $users ) ) ) ),
		'email'    => $email,
		'phone'    => '' !== (string) $checkin->guest_phone ? (string) $checkin->guest_phone : ( $home ? (string) $home->phone : '' ),
		'prefers'  => '' !== (string) $checkin->guest_phone ? 'phone' : ( $home ? (string) $home->contact_method : 'email' ),
		'label'    => $home ? chkm_household_display_name( $home ) : (string) $checkin->member_name,
	);
}

/**
 * The latest family message for each of some check-ins.
 *
 * @param int   $workspace_id Workspace id.
 * @param int[] $checkin_ids  Attendance ids.
 * @return array<int, object> Attendance id => log row (with details decoded into ->d and the sender's name).
 */
function chkm_parent_messages_for( $workspace_id, array $checkin_ids ) {
	global $wpdb;
	$ids = array_filter( array_map( 'absint', $checkin_ids ) );
	if ( ! $ids ) {
		return array();
	}
	$table = chkm_table( 'audit_log' );
	$in    = implode( ',', $ids );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table() and $wpdb; $in holds integers only.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT l.*, u.display_name FROM {$table} l LEFT JOIN {$wpdb->users} u ON u.ID = l.user_id WHERE l.workspace_id = %d AND l.action = 'parent_messaged' AND l.object_type = 'attendance' AND l.object_id IN ({$in}) ORDER BY l.id ASC", absint( $workspace_id ) ) );
	$out  = array();
	foreach ( $rows as $row ) {
		$row->d                       = (array) json_decode( (string) $row->details, true );
		$out[ (int) $row->object_id ] = $row;
	}
	return $out;
}

add_action( 'admin_post_chkm_message_parent', 'chkm_handle_message_parent' );
/** Form handler: "Message parent" on Who's here. */
function chkm_handle_message_parent() {
	$post    = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event().
	$event   = chkm_checkin_posted_event( $post );
	$args    = array( 'chkm_view' => 'roster' );
	$checkin = chkm_get_attendance( absint( $post['checkin_id'] ?? 0 ) );
	$open    = $checkin ? chkm_open_checkins_by_id( $event ) : array();
	if ( ! $checkin || ! isset( $open[ (int) $checkin->id ] ) ) {
		chkm_checkin_fail( $event, __( 'That check-in was not found.', 'checkmate-checkin' ), array(), $args );
	}
	if ( ! chkm_may_message_parent( $event, $checkin ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$room  = ! empty( $checkin->room_id ) ? chkm_get_room( (int) $checkin->room_id ) : null;
	$first = preg_split( '/\s+/', trim( (string) $checkin->member_name ) )[0];
	$tpl   = sanitize_key( (string) ( $post['template'] ?? 'custom' ) );
	$text  = chkm_parent_message_text( $tpl, (string) ( $post['message'] ?? '' ), $first, $room ? $room->name : $event->title );
	if ( '' === $text ) {
		chkm_checkin_fail( $event, __( 'Pick a message or write one first.', 'checkmate-checkin' ), array(), $args );
	}
	$to = chkm_parent_message_recipient( $checkin );
	if ( ! $to['user_ids'] && '' === $to['email'] && ( '' === $to['phone'] || ! chkm_can_send_texts() ) ) {
		chkm_checkin_fail( $event, __( 'This family has no app, email or text we can reach. Call them, or ask at the welcome desk.', 'checkmate-checkin' ), array(), $args );
	}
	$ws     = chkm_event_workspace( $event );
	$sender = wp_get_current_user();
	/* translators: %s: workspace or activity name */
	$subject = sprintf( __( 'Message from %s', 'checkmate-checkin' ), $ws ? $ws->name : $event->title );
	/* translators: 1: message, 2: staff member's name */
	$body   = sprintf( __( "%1\$s\n\nSent by %2\$s.", 'checkmate-checkin' ), $text, $sender->display_name ) . "\n\n" . chkm_app_url();
	$result = chkm_send_message(
		$to,
		array(
			'subject'      => $subject,
			'body'         => $body,
			'short'        => ( $ws ? $ws->name . ': ' : '' ) . $text,
			'push'         => $text,
			'url'          => chkm_app_url(),
			'tag'          => 'chkm-parent-' . (int) $checkin->id,
			'workspace_id' => (int) $event->workspace_id,
			'event_id'     => (int) $event->id,
			'org_id'       => chkm_branding_org_id( $event, (int) $event->workspace_id ),
		)
	);
	$how    = chkm_parent_message_how( $result );
	chkm_log(
		'parent_messaged',
		(int) $event->workspace_id,
		'attendance',
		(int) $checkin->id,
		array(
			'family'  => $to['label'],
			'person'  => (string) $checkin->member_name,
			'message' => $text,
			'how'     => $how,
			'ok'      => chkm_message_sent( $result ) || ! empty( $result['dry_run'] ),
		)
	);
	$args['chkm_msg'] = (int) $checkin->id;
	chkm_checkin_redirect( $event, $args );
}

/**
 * The "Message parent" part of a Who's here row: when the family was last
 * messaged, and the form.
 *
 * @param object      $event   Event row.
 * @param object      $checkin Attendance row.
 * @param object|null $last    Latest message (chkm_parent_messages_for()).
 * @param bool        $fresh   This row's message was just sent.
 */
function chkm_render_parent_message( $event, $checkin, $last, $fresh ) {
	$tz = chkm_site_timezone();
	?>
	<?php if ( $last ) : ?>
		<?php $when = new DateTime( $last->created_at, new DateTimeZone( 'UTC' ) ); ?>
		<p class="<?php echo empty( $last->d['ok'] ) ? 'chkm-alert-tag' : 'chkm-note'; ?> chkm-parent-sent<?php echo $fresh ? ' chkm-parent-fresh' : ''; ?>" <?php echo $fresh ? 'role="status"' : ''; ?>>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: time, 2: staff member, 3: how it arrived, 4: message */
					__( 'Messaged at %1$s by %2$s (%3$s): "%4$s"', 'checkmate-checkin' ),
					wp_date( get_option( 'time_format' ), $when->getTimestamp(), $tz ),
					(string) $last->display_name,
					(string) ( $last->d['how'] ?? '' ),
					(string) ( $last->d['message'] ?? '' )
				)
			);
			?>
		</p>
	<?php endif; ?>
	<details class="chkm-parent-message">
		<summary class="chkm-chip"><?php esc_html_e( 'Message parent', 'checkmate-checkin' ); ?></summary>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
			<?php chkm_checkin_form_fields( $event, 'chkm_message_parent' ); ?>
			<input type="hidden" name="checkin_id" value="<?php echo esc_attr( (string) $checkin->id ); ?>">
			<fieldset>
				<legend><?php esc_html_e( 'Message', 'checkmate-checkin' ); ?></legend>
				<?php $i = 0; ?>
				<?php foreach ( chkm_parent_message_templates() as $key => $tpl ) : ?>
					<label class="chkm-check"><input type="radio" name="template" value="<?php echo esc_attr( $key ); ?>" <?php checked( 0 === $i++ ); ?>> <?php echo esc_html( $tpl['label'] ); ?></label>
				<?php endforeach; ?>
			</fieldset>
			<label><span><?php esc_html_e( 'Your own words (optional, replaces the one chosen)', 'checkmate-checkin' ); ?></span>
				<textarea name="message" rows="2" maxlength="<?php echo esc_attr( (string) CHKM_PARENT_MESSAGE_MAX ); ?>"></textarea></label>
			<button type="submit" class="chkm-button"><?php esc_html_e( 'Send to the family', 'checkmate-checkin' ); ?></button>
			<p class="chkm-note"><?php esc_html_e( 'Goes to their app first; if they have no app notifications, by text or email.', 'checkmate-checkin' ); ?></p>
		</form>
	</details>
	<?php
}
