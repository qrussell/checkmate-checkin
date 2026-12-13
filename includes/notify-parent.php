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
 * When texts are not set up, staff who may see the family's phone number
 * also get "Text from my phone": it opens their own messages app with the
 * number and the message filled in (an sms: link), so they send it
 * themselves. That puts the parent's number on the staff member's phone,
 * which is why it needs see_contacts.
 *
 * Each message is written to the workspace's log against the check-in, so
 * the row shows when the family was last messaged, by whom and how it
 * arrived. Practice workspaces send nothing (chkm_message_dry_run, and no
 * messages app is opened).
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
	if ( ! empty( $result['queued'] ) ) {
		return __( 'sending', 'checkmate-checkin' );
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
 * An sms: link that opens the phone's messages app with the number and the
 * message filled in. "?&body=" works on both iPhone and Android.
 *
 * @param string $phone Phone number as typed.
 * @param string $body  Message.
 * @return string '' when the number has no digits.
 */
function chkm_sms_link( $phone, $body ) {
	$phone  = trim( (string) $phone );
	$digits = preg_replace( '/\D+/', '', $phone );
	if ( '' === $digits ) {
		return '';
	}
	$number = ( 0 === strpos( $phone, '+' ) ? '+' : '' ) . $digits;
	return 'sms:' . $number . ( '' !== (string) $body ? '?&body=' . rawurlencode( (string) $body ) : '' );
}

/**
 * Whether staff should be offered "Text from my phone" for a family: texts
 * are not set up, they may see contact details and the family has a phone.
 *
 * @param object $event Event row.
 * @param string $phone The family's phone ('' for none).
 * @return bool
 */
function chkm_may_text_from_phone( $event, $phone ) {
	/**
	 * Filters whether staff are offered "Text from my phone" to message a family.
	 *
	 * @param bool   $offer True when texts are not set up and the person may see the family's phone.
	 * @param object $event Event row.
	 */
	return (bool) apply_filters(
		'chkm_offer_text_from_phone',
		'' !== chkm_sms_link( $phone, '' ) && ! chkm_can_send_texts() && chkm_can_in_event( 'see_contacts', $event ),
		$event
	);
}

/**
 * Whether the person here may message a check-in's family.
 *
 * @param object $event   Event row.
 * @param object $checkin Attendance row.
 * @return bool
 */
function chkm_may_message_parent( $event, $checkin ) {
	if ( ! is_user_logged_in() || chkm_acting_station() || ! chkm_can_in_event( 'message_people', $event ) || ! chkm_messaging_on( (int) $event->workspace_id ) ) {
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
	$to       = chkm_parent_message_recipient( $checkin );
	$by_phone = 'phone' === (string) ( $post['via'] ?? '' );
	if ( $by_phone ) {
		chkm_text_parent_from_phone( $event, $checkin, $to, $text, $args );
	}
	if ( ! $to['user_ids'] && '' === $to['email'] && ( '' === $to['phone'] || ! chkm_can_send_texts() ) ) {
		$fail = chkm_may_text_from_phone( $event, $to['phone'] )
			? __( 'This family has no app or email we can reach. Use "Text from my phone" or call them.', 'checkmate-checkin' )
			: __( 'This family has no app, email or text we can reach. Call them, or ask at the welcome desk.', 'checkmate-checkin' );
		chkm_checkin_fail( $event, $fail, array(), $args );
	}
	$conversation = chkm_conversation_for_checkin( $event, $checkin );
	if ( ! $conversation ) {
		chkm_checkin_fail( $event, __( 'The message could not be saved. Please try again.', 'checkmate-checkin' ), array(), $args );
	}
	$urgent = ! empty( $post['urgent'] );
	$result = chkm_conversation_send_to_family(
		$conversation,
		$text,
		$event,
		array(
			'urgent' => $urgent,
			'async'  => true,
		)
	);
	$how    = chkm_parent_message_how( $result );
	chkm_log(
		'parent_messaged',
		(int) $event->workspace_id,
		'attendance',
		(int) $checkin->id,
		array(
			'family'       => $to['label'],
			'person'       => (string) $checkin->member_name,
			'message'      => $text,
			'how'          => $how,
			'ok'           => ! empty( $result['queued'] ) || chkm_message_sent( $result ) || ! empty( $result['dry_run'] ),
			'conversation' => (int) $conversation->id,
			'message_id'   => (int) $result['message_id'],
			'urgent'       => $urgent,
		)
	);
	$args['chkm_msg'] = (int) $checkin->id;
	chkm_checkin_redirect( $event, $args );
}

/**
 * "Text from my phone": log the message against the check-in, then go back
 * to Who's here, which shows the button that opens the messages app. Nothing
 * is sent by the site; the staff member taps Send on their own phone.
 *
 * @param object $event   Event row.
 * @param object $checkin Attendance row.
 * @param array  $to      From chkm_parent_message_recipient().
 * @param string $text    The message.
 * @param array  $args    Query args back to Who's here.
 */
function chkm_text_parent_from_phone( $event, $checkin, array $to, $text, array $args ) {
	if ( ! chkm_may_text_from_phone( $event, $to['phone'] ) ) {
		chkm_checkin_fail( $event, __( 'Texting from your phone is not available for this family.', 'checkmate-checkin' ), array(), $args );
	}
	$ws           = chkm_event_workspace( $event );
	$practice     = $ws && function_exists( 'chkm_is_practice_workspace' ) && chkm_is_practice_workspace( $ws );
	$conversation = chkm_conversation_for_checkin( $event, $checkin );
	$sms          = ( $ws ? $ws->name . ': ' : '' ) . $text;
	if ( $conversation ) {
		// Kept with the family's conversation, so they can answer in the app.
		chkm_add_conversation_message( $conversation, 'staff', 'message', $text, get_current_user_id() );
		$sms .= ' ' . chkm_conversation_reply_line( chkm_conversation_url( $conversation ) );
	}
	chkm_log(
		'parent_messaged',
		(int) $event->workspace_id,
		'attendance',
		(int) $checkin->id,
		array(
			'family'       => $to['label'],
			'person'       => (string) $checkin->member_name,
			'message'      => $text,
			'sms'          => $sms,
			'how'          => $practice ? __( 'practice: nothing was sent', 'checkmate-checkin' ) : __( 'text from staff phone', 'checkmate-checkin' ),
			'via'          => $practice ? 'practice' : 'staff_phone',
			'ok'           => true,
			'conversation' => $conversation ? (int) $conversation->id : 0,
		)
	);
	$args['chkm_msg'] = (int) $checkin->id;
	chkm_checkin_redirect( $event, $args );
}

/**
 * After "Text from my phone": the button that opens the messages app with
 * the parent's number and the message, for the person who just logged it.
 *
 * @param object $event   Event row.
 * @param object $checkin Attendance row.
 * @param object $last    Latest message (chkm_parent_messages_for()).
 */
function chkm_render_text_from_phone_link( $event, $checkin, $last ) {
	if ( 'staff_phone' !== (string) ( $last->d['via'] ?? '' ) || get_current_user_id() !== (int) $last->user_id ) {
		return;
	}
	$to   = chkm_parent_message_recipient( $checkin );
	$link = chkm_may_text_from_phone( $event, $to['phone'] ) ? chkm_sms_link( $to['phone'], (string) ( $last->d['sms'] ?? $last->d['message'] ?? '' ) ) : '';
	if ( '' === $link ) {
		return;
	}
	?>
	<p class="chkm-sms-open">
		<a class="chkm-button" href="<?php echo esc_url( $link, array( 'sms' ) ); ?>">
			<?php
			/* translators: %s: family name */
			echo esc_html( sprintf( __( 'Open my messages app to text %s', 'checkmate-checkin' ), $to['label'] ) );
			?>
		</a>
	</p>
	<p class="chkm-note"><?php esc_html_e( 'The message and their number are filled in. Nothing is sent until you tap Send. It comes from your own number.', 'checkmate-checkin' ); ?></p>
	<?php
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
		<?php
		$when     = new DateTime( $last->created_at, new DateTimeZone( 'UTC' ) );
		$delivery = ! empty( $last->d['message_id'] ) ? chkm_get_message_delivery( (int) $last->d['message_id'] ) : array();
		$ok       = $delivery ? ( ! empty( $delivery['pending'] ) || ! empty( $delivery['reached'] ) || ! empty( $delivery['dry_run'] ) ) : ! empty( $last->d['ok'] );
		?>
		<p class="<?php echo $ok ? 'chkm-note' : 'chkm-alert-tag'; ?> chkm-parent-sent<?php echo $fresh ? ' chkm-parent-fresh' : ''; ?>" <?php echo $fresh ? 'role="status"' : ''; ?>>
			<?php
			$at = wp_date( get_option( 'time_format' ), $when->getTimestamp(), $tz );
			if ( $delivery ) {
				/* translators: 1: time, 2: staff member, 3: message */
				echo esc_html( sprintf( __( 'Messaged at %1$s by %2$s: "%3$s"', 'checkmate-checkin' ), $at, (string) $last->display_name, (string) ( $last->d['message'] ?? '' ) ) );
				echo '<br>';
				chkm_render_delivery_badges( $delivery, (int) $last->d['message_id'] );
			} else {
				echo esc_html(
					sprintf(
						/* translators: 1: time, 2: staff member, 3: how it arrived, 4: message */
						__( 'Messaged at %1$s by %2$s (%3$s): "%4$s"', 'checkmate-checkin' ),
						$at,
						(string) $last->display_name,
						(string) ( $last->d['how'] ?? '' ),
						(string) ( $last->d['message'] ?? '' )
					)
				);
			}
			?>
		</p>
	<?php endif; ?>
	<?php $by_phone = chkm_may_text_from_phone( $event, chkm_parent_message_recipient( $checkin )['phone'] ); ?>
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
			<?php chkm_render_urgent_checkbox(); ?>
			<button type="submit" class="chkm-button"><?php esc_html_e( 'Send to the family', 'checkmate-checkin' ); ?></button>
			<?php if ( $by_phone ) : ?>
				<button type="submit" name="via" value="phone" class="chkm-button chkm-button-secondary"><?php esc_html_e( 'Text from my phone', 'checkmate-checkin' ); ?></button>
				<p class="chkm-note"><?php esc_html_e( 'Send goes to their app or email. Texts are not set up for this site, so "Text from my phone" opens your messages app with their number and the message filled in; it comes from your own number.', 'checkmate-checkin' ); ?></p>
			<?php else : ?>
				<p class="chkm-note"><?php esc_html_e( 'Goes to their app first; if they have no app notifications, by text or email.', 'checkmate-checkin' ); ?></p>
			<?php endif; ?>
		</form>
	</details>
	<?php
}

/**
 * "Urgent" on a staff message to a family: an app notification and a text
 * together (and email), whatever the family chose, for a child who is sick
 * or cannot be settled.
 */
function chkm_render_urgent_checkbox() {
	?>
	<label class="chkm-check chkm-urgent-check"><input type="checkbox" name="urgent" value="1">
		<span><strong><?php esc_html_e( 'Urgent', 'checkmate-checkin' ); ?></strong>
			<small>
				<?php
				echo esc_html(
					chkm_can_send_texts()
						? __( 'Sends an app notification, a text and an email together, whatever the family prefers. For a sick or upset child.', 'checkmate-checkin' )
						: __( 'Sends an app notification and an email together, whatever the family prefers. Texts are not set up for this site, so also call or text them yourself.', 'checkmate-checkin' )
				);
				?>
			</small></span></label>
	<?php
}
