<?php
/**
 * The app's Messages screen (?s=messages): a family's conversations with
 * staff, and for staff the conversations of their workspaces; one
 * conversation (?c=ID for staff, ?chkm_reply=KEY from a family's link) with
 * its reply box. Also the Home card and the Who's here parts. Storage and
 * rules are in includes/conversations.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The conversation a Messages screen request asks for, and how it may be opened.
 *
 * @return array{0: object|null, 1: string, 2: string} Conversation, side (family, staff or ''), key.
 */
function chkm_app_requested_conversation() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only; the key is a secret of its own.
	$key = isset( $_GET['chkm_reply'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['chkm_reply'] ) ) : '';
	$cid = isset( $_GET['c'] ) ? absint( $_GET['c'] ) : 0;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$conversation = '' !== $key ? chkm_conversation_by_key( $key ) : ( $cid ? chkm_get_conversation( $cid ) : null );
	$side         = $conversation ? chkm_conversation_access( $conversation, $key ) : '';
	return array( $conversation, $side, $key );
}

/**
 * Whether the request carries a valid reply key (the app opens for it even
 * signed out, and in "QR codes only" mode).
 *
 * @return bool
 */
function chkm_app_request_has_reply_key() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the key is a secret of its own.
	if ( ! isset( $_GET['chkm_reply'] ) ) {
		return false;
	}
	list( $conversation, $side ) = chkm_app_requested_conversation();
	return $conversation && '' !== $side;
}

/**
 * Whether the signed-in person gets the Messages tab: they have a recent
 * conversation, or may read families' conversations somewhere.
 *
 * @param int $user_id User id.
 * @return bool
 */
function chkm_app_has_messages( $user_id ) {
	return $user_id && ( chkm_conversation_staff_workspaces( $user_id ) || chkm_family_conversations( $user_id ) );
}

/** The Messages screen. */
function chkm_render_app_messages() {
	$msgs = chkm_conversation_messages_text();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only message key.
	$m = isset( $_GET['m'] ) ? sanitize_key( wp_unslash( $_GET['m'] ) ) : '';
	if ( isset( $msgs[ $m ] ) ) {
		printf( '<p class="%1$s" role="status">%2$s</p>', $msgs[ $m ][0] ? 'chkm-ok' : 'chkm-alert', esc_html( $msgs[ $m ][1] ) );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing.
	if ( isset( $_GET['chkm_reply'] ) || isset( $_GET['c'] ) ) {
		list( $conversation, $side, $key ) = chkm_app_requested_conversation();
		if ( ! $conversation || '' === $side ) {
			echo '<h1>' . esc_html__( 'Messages', 'checkmate-checkin' ) . '</h1>';
			echo '<p class="chkm-alert">' . esc_html__( 'This conversation was not found, or it is not yours to open.', 'checkmate-checkin' ) . '</p>';
			return;
		}
		chkm_render_conversation( $conversation, $side, $key );
		return;
	}
	$uid = get_current_user_id();
	echo '<h1>' . esc_html__( 'Messages', 'checkmate-checkin' ) . '</h1>';
	$family = chkm_family_conversations( $uid );
	$staff  = chkm_staff_conversations( $uid );
	$spaces = chkm_conversation_staff_workspaces( $uid );
	if ( $family ) {
		echo '<h2>' . esc_html__( 'From staff', 'checkmate-checkin' ) . '</h2>';
		chkm_render_conversation_list( $family, 'family' );
	}
	if ( $spaces ) {
		echo '<h2>' . esc_html__( 'Conversations with families', 'checkmate-checkin' ) . '</h2>';
		echo '<p class="chkm-note">' . esc_html__( 'Shared with the workspace owner and staff. Families reply in the app; conversations close two hours after their last check-out.', 'checkmate-checkin' ) . '</p>';
		if ( $staff ) {
			chkm_render_conversation_list( $staff, 'staff' );
		} else {
			echo '<p>' . esc_html__( 'No conversations in the last 7 days.', 'checkmate-checkin' ) . '</p>';
		}
		chkm_render_reply_notify_settings( $spaces );
	}
	if ( ! $family && ! $spaces ) {
		echo '<p>' . esc_html__( 'No messages in the last 7 days. When staff message you about someone you checked in, it shows here and you can reply.', 'checkmate-checkin' ) . '</p>';
	}
}

/**
 * A list of conversations.
 *
 * @param object[] $rows Conversations.
 * @param string   $side family or staff.
 */
function chkm_render_conversation_list( array $rows, $side ) {
	$tz = chkm_site_timezone();
	echo '<ul class="chkm-conv-list">';
	foreach ( $rows as $c ) {
		$ws     = chkm_get_workspace( (int) $c->workspace_id );
		$event  = chkm_get_event( (int) $c->event_id );
		$unread = 'staff' === $side ? ! empty( $c->staff_unread ) : ! empty( $c->family_unread );
		$title  = 'staff' === $side ? (string) $c->label : ( $ws ? $ws->name : '' );
		$meta   = array_filter( array( $event ? $event->title : '', 'staff' === $side && $ws ? $ws->name : '', wp_date( 'D ' . get_option( 'time_format' ), strtotime( $c->last_at . ' UTC' ), $tz ) ) );
		echo '<li' . ( $unread ? ' class="chkm-conv-unread"' : '' ) . '><a href="' . esc_url( chkm_conversation_url( $c, $side ) ) . '">';
		echo '<strong>' . esc_html( $title ) . '</strong>';
		if ( $unread ) {
			echo ' <span class="chkm-badge chkm-conv-new">' . esc_html( 'staff' === $side ? __( 'New reply', 'checkmate-checkin' ) : __( 'New', 'checkmate-checkin' ) ) . '</span>';
		}
		if ( ! empty( $c->practice ) ) {
			echo ' <span class="chkm-alert-badge">' . esc_html__( 'Practice', 'checkmate-checkin' ) . '</span>';
		}
		/* translators: %s: names */
		echo '<span>' . esc_html( sprintf( __( 'About %s', 'checkmate-checkin' ), (string) $c->people ) ) . '</span>';
		echo '<span>' . esc_html( implode( ' · ', $meta ) ) . '</span>';
		echo '</a></li>';
	}
	echo '</ul>';
}

/**
 * "Notify me of every reply", per workspace, for those who may read them.
 *
 * @param int[] $workspace_ids Workspaces.
 */
function chkm_render_reply_notify_settings( array $workspace_ids ) {
	$uid = get_current_user_id();
	?>
	<details class="chkm-panel chkm-reply-notify">
		<summary><?php esc_html_e( 'Who hears about replies', 'checkmate-checkin' ); ?></summary>
		<p class="chkm-note"><?php esc_html_e( 'A reply notifies the staff working in that room (from "I\'m in this room" on Who\'s here). When nobody said so, everyone who may message families there hears about it. You can also ask for every reply.', 'checkmate-checkin' ); ?></p>
		<?php foreach ( $workspace_ids as $ws_id ) : ?>
			<?php
			$ws = chkm_get_workspace( $ws_id );
			if ( ! $ws ) {
				continue;
			}
			$on = chkm_wants_every_reply( $uid, $ws_id );
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
				<input type="hidden" name="action" value="chkm_conversation">
				<input type="hidden" name="op" value="notify_all">
				<input type="hidden" name="workspace_id" value="<?php echo esc_attr( (string) $ws_id ); ?>">
				<input type="hidden" name="on" value="<?php echo $on ? '' : '1'; ?>">
				<?php wp_nonce_field( 'chkm_conversation' ); ?>
				<span><?php echo esc_html( $ws->name ); ?>:</span>
				<strong><?php echo $on ? esc_html__( 'every reply', 'checkmate-checkin' ) : esc_html__( 'only when it is for me', 'checkmate-checkin' ); ?></strong>
				<button type="submit" class="chkm-small-button"><?php echo $on ? esc_html__( 'Only when it is for me', 'checkmate-checkin' ) : esc_html__( 'Notify me of every reply', 'checkmate-checkin' ); ?></button>
			</form>
		<?php endforeach; ?>
	</details>
	<?php
}

/**
 * One conversation and its reply box.
 *
 * @param object $conversation Conversation row.
 * @param string $side         family or staff.
 * @param string $key          The reply key it was opened with ('' for none).
 */
function chkm_render_conversation( $conversation, $side, $key = '' ) {
	if ( 'staff' === $side ) {
		chkm_conversation_staff_seen( $conversation );
	} else {
		chkm_conversation_family_seen( $conversation );
	}
	$ws      = chkm_get_workspace( (int) $conversation->workspace_id );
	$event   = chkm_get_event( (int) $conversation->event_id );
	$open    = chkm_conversation_is_open( $conversation );
	$tz      = chkm_site_timezone();
	$ws_name = $ws ? $ws->name : '';
	?>
	<p><a href="<?php echo esc_url( chkm_app_url( array( 's' => 'messages' ) ) ); ?>">&larr; <?php esc_html_e( 'Messages', 'checkmate-checkin' ); ?></a></p>
	<h1><?php echo esc_html( 'staff' === $side ? (string) $conversation->label : $ws_name ); ?></h1>
	<p class="chkm-conv-about">
		<?php
		/* translators: 1: names, 2: activity */
		echo esc_html( sprintf( __( 'About %1$s at %2$s', 'checkmate-checkin' ), (string) $conversation->people, $event ? $event->title : '' ) );
		?>
		<?php if ( ! empty( $conversation->practice ) ) : ?>
			<span class="chkm-alert-badge"><?php esc_html_e( 'Practice', 'checkmate-checkin' ); ?></span>
		<?php endif; ?>
	</p>
	<p class="chkm-note">
		<?php
		if ( 'staff' === $side ) {
			esc_html_e( 'Shared with the workspace owner and staff, and kept in the workspace log.', 'checkmate-checkin' );
		} else {
			/* translators: %s: workspace name */
			echo esc_html( sprintf( __( 'The %s staff and leaders can read this conversation. For anything urgent, call or come to the room.', 'checkmate-checkin' ), $ws_name ) );
		}
		?>
	</p>
	<ol class="chkm-conv">
		<?php foreach ( chkm_conversation_messages( (int) $conversation->id ) as $msg ) : ?>
			<?php
			$mine = $msg->sender === $side;
			if ( 'staff' === $msg->sender ) {
				$first = chkm_first_name( (string) $msg->sender_name );
				if ( 'staff' === $side ) {
					$who = '' !== (string) $msg->sender_name ? (string) $msg->sender_name : __( 'Check-in station', 'checkmate-checkin' );
				} elseif ( '' !== $first ) {
					/* translators: 1: workspace, 2: staff member's first name */
					$who = sprintf( __( '%1$s staff · %2$s', 'checkmate-checkin' ), $ws_name, $first );
				} else {
					/* translators: %s: workspace */
					$who = sprintf( __( '%s staff', 'checkmate-checkin' ), $ws_name );
				}
			} else {
				$who = 'family' === $side
					? __( 'You', 'checkmate-checkin' )
					: (string) $conversation->label . ( '' !== (string) $msg->sender_name ? ' · ' . (string) $msg->sender_name : '' );
			}
			$kinds = chkm_conversation_kinds();
			?>
			<li class="chkm-conv-msg chkm-conv-<?php echo esc_attr( $msg->sender ); ?> chkm-conv-kind-<?php echo esc_attr( $msg->kind ); ?><?php echo $mine ? ' chkm-conv-mine' : ''; ?>">
				<p class="chkm-conv-meta">
					<?php if ( in_array( $msg->kind, array( 'urgent', 'received' ), true ) ) : ?>
						<span class="chkm-badge"><?php echo esc_html( $kinds[ $msg->kind ] ); ?></span>
					<?php endif; ?>
					<?php echo esc_html( $who ); ?> · <?php echo esc_html( wp_date( get_option( 'time_format' ), strtotime( $msg->created_at . ' UTC' ), $tz ) ); ?>
				</p>
				<p class="chkm-conv-body"><?php echo nl2br( esc_html( (string) $msg->body ) ); ?></p>
			</li>
		<?php endforeach; ?>
	</ol>
	<?php if ( 'staff' === $side && ! empty( $conversation->staff_seen_by ) && get_current_user_id() !== (int) $conversation->staff_seen_by ) : ?>
		<?php $seen = get_userdata( (int) $conversation->staff_seen_by ); ?>
		<p class="chkm-note">
			<?php
			/* translators: 1: staff member, 2: time */
			echo esc_html( sprintf( __( 'Seen by %1$s at %2$s.', 'checkmate-checkin' ), $seen ? $seen->display_name : '', wp_date( get_option( 'time_format' ), strtotime( $conversation->staff_seen_at . ' UTC' ), $tz ) ) );
			?>
		</p>
	<?php endif; ?>
	<div id="chkm-conv-end"></div>
	<?php if ( $open ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-conv-form">
			<input type="hidden" name="action" value="chkm_conversation">
			<input type="hidden" name="op" value="reply">
			<?php if ( '' !== $key && 'family' === $side ) : ?>
				<input type="hidden" name="chkm_reply" value="<?php echo esc_attr( $key ); ?>">
			<?php else : ?>
				<input type="hidden" name="conversation_id" value="<?php echo esc_attr( (string) $conversation->id ); ?>">
			<?php endif; ?>
			<?php wp_nonce_field( 'chkm_conversation' ); ?>
			<label><span><?php echo 'staff' === $side ? esc_html__( 'Message to the family', 'checkmate-checkin' ) : esc_html__( 'Your reply', 'checkmate-checkin' ); ?></span>
				<textarea name="message" rows="3" maxlength="<?php echo esc_attr( (string) CHKM_PARENT_MESSAGE_MAX ); ?>" required></textarea></label>
			<button type="submit" class="chkm-button"><?php echo 'staff' === $side ? esc_html__( 'Send to the family', 'checkmate-checkin' ) : esc_html__( 'Send reply', 'checkmate-checkin' ); ?></button>
		</form>
	<?php else : ?>
		<p class="chkm-note chkm-conv-closed">
			<?php
			echo 'staff' === $side
				? esc_html__( 'This conversation is closed: everyone was checked out more than two hours ago.', 'checkmate-checkin' )
				: esc_html__( 'This conversation is closed. Please contact the organizers directly.', 'checkmate-checkin' );
			?>
		</p>
	<?php endif; ?>
	<?php
}

/** Home: new staff messages for the family, and new family replies for staff. */
function chkm_render_messages_home_card() {
	$uid = get_current_user_id();
	if ( ! $uid || chkm_acting_station() ) {
		return;
	}
	$family = array_filter(
		chkm_family_conversations( $uid ),
		function ( $c ) {
			return ! empty( $c->family_unread );
		}
	);
	$staff  = chkm_staff_conversations( $uid );
	$new    = count(
		array_filter(
			$staff,
			function ( $c ) {
				return ! empty( $c->staff_unread );
			}
		)
	);
	if ( ! $family && ! $new ) {
		return;
	}
	?>
	<section class="chkm-panel chkm-messages-card">
		<h2><span class="dashicons dashicons-format-chat" aria-hidden="true"></span> <?php esc_html_e( 'Messages', 'checkmate-checkin' ); ?></h2>
		<?php foreach ( $family as $c ) : ?>
			<?php $ws = chkm_get_workspace( (int) $c->workspace_id ); ?>
			<p><a class="chkm-button" href="<?php echo esc_url( chkm_conversation_url( $c ) ); ?>">
				<?php
				/* translators: 1: workspace, 2: names */
				echo esc_html( sprintf( __( 'New message from %1$s about %2$s', 'checkmate-checkin' ), $ws ? $ws->name : '', (string) $c->people ) );
				?>
			</a></p>
		<?php endforeach; ?>
		<?php if ( $new ) : ?>
			<p><a class="chkm-button" href="<?php echo esc_url( chkm_app_url( array( 's' => 'messages' ) ) ); ?>">
				<?php
				/* translators: %d: conversations */
				echo esc_html( sprintf( _n( '%d family replied', '%d families replied', $new, 'checkmate-checkin' ), $new ) );
				?>
			</a></p>
		<?php endif; ?>
	</section>
	<?php
}

/**
 * Who's here: the row's conversation, when the family replied.
 *
 * @param object|null $conversation Conversation row.
 */
function chkm_render_row_conversation( $conversation ) {
	if ( ! $conversation || 'family' !== (string) $conversation->last_from ) {
		return;
	}
	global $wpdb;
	$table = chkm_table( 'conversation_messages' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$last = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE conversation_id = %d AND sender = 'family' ORDER BY id DESC LIMIT 1", (int) $conversation->id ) );
	if ( ! $last ) {
		return;
	}
	?>
	<p class="chkm-conv-row<?php echo ! empty( $conversation->staff_unread ) ? ' chkm-conv-unread' : ''; ?>">
		<?php if ( ! empty( $conversation->staff_unread ) ) : ?>
			<span class="chkm-badge chkm-conv-new"><?php esc_html_e( 'New reply', 'checkmate-checkin' ); ?></span>
		<?php endif; ?>
		<?php
		/* translators: %s: the family's reply */
		echo esc_html( sprintf( __( 'Family replied: "%s"', 'checkmate-checkin' ), mb_strimwidth( (string) $last->body, 0, 120, '…' ) ) );
		?>
		<a href="<?php echo esc_url( chkm_conversation_url( $conversation, 'staff' ) ); ?>"><?php esc_html_e( 'Open conversation', 'checkmate-checkin' ); ?></a>
	</p>
	<?php
}

/**
 * Who's here: how many families replied and nobody opened it yet.
 *
 * @param object $event Event row.
 */
function chkm_render_roster_reply_notice( $event ) {
	if ( ! is_user_logged_in() || chkm_acting_station() || ! chkm_messaging_on( (int) $event->workspace_id ) ) {
		return;
	}
	$new = chkm_staff_unread_count( get_current_user_id(), (int) $event->id );
	if ( ! $new ) {
		return;
	}
	?>
	<p class="chkm-alert-tag chkm-conv-notice" role="status">
		<span class="dashicons dashicons-format-chat" aria-hidden="true"></span>
		<a href="<?php echo esc_url( chkm_app_url( array( 's' => 'messages' ) ) ); ?>">
			<?php
			/* translators: %d: conversations */
			echo esc_html( sprintf( _n( '%d family replied to a message', '%d families replied to messages', $new, 'checkmate-checkin' ), $new ) );
			?>
		</a>
	</p>
	<?php
}
