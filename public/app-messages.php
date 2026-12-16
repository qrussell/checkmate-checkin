<?php
/**
 * The app's Messages screen (?s=messages):
 *
 * - a family's conversations with workspaces, and "Message the organizers"
 *   (?compose=organizers);
 * - for staff, the family conversations of their workspaces (?archived=1 for
 *   the archive), one per family per workspace;
 * - the team conversation of each workspace someone is on;
 * - group messages (?compose=group to write one, ?g=ID for who read and
 *   replied);
 * - one conversation (?c=ID for staff and the team, ?chkm_reply=KEY from a
 *   family's link) with its reply box.
 *
 * Also the Home card and the Who's here parts. Storage and rules are in
 * includes/conversations.php and includes/broadcasts.php.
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
 * Whether the signed-in person gets the Messages tab: they have a
 * conversation, may write to a workspace's organizers, are on a team, or may
 * read families' conversations somewhere.
 *
 * @param int $user_id User id.
 * @return bool
 */
function chkm_app_has_messages( $user_id ) {
	if ( ! $user_id || chkm_acting_station() ) {
		return false;
	}
	return chkm_conversation_staff_workspaces( $user_id ) || chkm_team_workspaces( $user_id ) || chkm_user_message_workspaces( $user_id ) || chkm_family_conversations( $user_id );
}

/**
 * A link to the Messages screen.
 *
 * @param array $args More query arguments.
 * @return string
 */
function chkm_messages_url( array $args = array() ) {
	return chkm_app_url( array_merge( array( 's' => 'messages' ), $args ) );
}

/** The Messages screen. */
function chkm_render_app_messages() {
	$msgs = chkm_conversation_messages_text();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only routing.
	$m        = isset( $_GET['m'] ) ? sanitize_key( wp_unslash( $_GET['m'] ) ) : '';
	$compose  = isset( $_GET['compose'] ) ? sanitize_key( wp_unslash( $_GET['compose'] ) ) : '';
	$group    = isset( $_GET['g'] ) ? absint( $_GET['g'] ) : 0;
	$archived = ! empty( $_GET['archived'] );
	$one      = isset( $_GET['chkm_reply'] ) || isset( $_GET['c'] );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( isset( $msgs[ $m ] ) ) {
		printf( '<p class="%1$s" role="status">%2$s</p>', $msgs[ $m ][0] ? 'chkm-ok' : 'chkm-alert', esc_html( $msgs[ $m ][1] ) );
	}
	if ( $one ) {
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
	if ( ! $uid ) {
		return;
	}
	if ( 'organizers' === $compose ) {
		chkm_render_organizers_compose( $uid );
		return;
	}
	if ( 'group' === $compose ) {
		chkm_render_group_compose();
		return;
	}
	if ( $group ) {
		chkm_render_group_detail( $group );
		return;
	}
	if ( $archived ) {
		chkm_render_archived_conversations( $uid );
		return;
	}
	chkm_render_messages_inbox( $uid );
}

/**
 * The inbox: buttons to write, the team, the family's own conversations,
 * families' conversations for staff, and group messages sent.
 *
 * @param int $uid User id.
 */
function chkm_render_messages_inbox( $uid ) {
	$mine    = chkm_user_message_workspaces( $uid );
	$family  = chkm_family_conversations( $uid );
	$spaces  = chkm_conversation_staff_workspaces( $uid );
	$teams   = chkm_team_workspaces( $uid );
	$groups  = chkm_broadcast_workspaces();
	$staff   = $spaces ? chkm_staff_conversations( $uid ) : array();
	$tz      = chkm_site_timezone();
	$actions = array();
	$as      = chkm_messages_side( (bool) ( $family || $mine ), (bool) ( $spaces || $teams || $groups ) );
	if ( 'staff' === $as ) {
		$family = array();
		$mine   = array();
	} elseif ( 'family' === $as ) {
		$spaces = array();
		$teams  = array();
		$groups = array();
		$staff  = array();
	}
	if ( $groups ) {
		$actions[] = array( chkm_messages_url( array( 'compose' => 'group' ) ), __( 'New group message', 'checkmate-checkin' ), 'chkm-button' );
	}
	if ( $mine ) {
		$actions[] = array( chkm_messages_url( array( 'compose' => 'organizers' ) ), __( 'Message the organizers', 'checkmate-checkin' ), $groups ? 'chkm-button chkm-button-secondary' : 'chkm-button' );
	}
	echo '<h1>' . esc_html__( 'Messages', 'checkmate-checkin' ) . '</h1>';
	chkm_render_messages_side_switch( $as );
	if ( $actions ) {
		echo '<p class="chkm-conv-actions">';
		foreach ( $actions as $a ) {
			echo '<a class="' . esc_attr( $a[2] ) . '" href="' . esc_url( $a[0] ) . '">' . esc_html( $a[1] ) . '</a> ';
		}
		echo '</p>';
	}

	if ( $teams ) {
		echo '<h2>' . esc_html__( 'Team chat', 'checkmate-checkin' ) . '</h2>';
		echo '<ul class="chkm-conv-list">';
		foreach ( $teams as $ws_id ) {
			$team = chkm_team_conversation( $ws_id );
			if ( ! $team ) {
				continue;
			}
			$ws     = chkm_get_workspace( $ws_id );
			$unread = chkm_team_unread( $team, $uid );
			echo '<li' . ( $unread ? ' class="chkm-conv-unread"' : '' ) . '><a href="' . esc_url( chkm_conversation_url( $team, 'staff' ) ) . '">';
			echo chkm_conv_avatar( $ws ? $ws->name : '', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in chkm_conv_avatar().
			echo '<strong>' . esc_html( $ws ? $ws->name : '' ) . '</strong>';
			if ( $unread ) {
				echo ' <span class="chkm-badge chkm-conv-new">' . esc_html__( 'New', 'checkmate-checkin' ) . '</span>';
			}
			echo '<span>' . esc_html__( 'Owner, coordinators, staff and volunteers', 'checkmate-checkin' ) . '</span>';
			if ( '' !== (string) $team->last_from ) {
				echo '<span>' . esc_html( wp_date( 'D ' . get_option( 'time_format' ), strtotime( $team->last_at . ' UTC' ), $tz ) ) . '</span>';
			}
			echo '</a></li>';
		}
		echo '</ul>';
	}

	if ( $family ) {
		echo '<h2>' . esc_html__( 'Your conversations', 'checkmate-checkin' ) . '</h2>';
		chkm_render_conversation_list( $family, 'family' );
	}

	if ( $spaces ) {
		echo '<h2>' . esc_html__( 'Conversations with families', 'checkmate-checkin' ) . '</h2>';
		echo '<p class="chkm-note">' . esc_html__( 'One conversation per family in each workspace, shared with the workspace owner and staff. Families reply in the app.', 'checkmate-checkin' ) . '</p>';
		if ( $staff ) {
			chkm_render_conversation_list( $staff, 'staff' );
		} else {
			echo '<p>' . esc_html__( 'No open conversations. Use Message on People, Registrations, the volunteer schedule or Who\'s here to start one.', 'checkmate-checkin' ) . '</p>';
		}
		echo '<p><a href="' . esc_url( chkm_messages_url( array( 'archived' => 1 ) ) ) . '">' . esc_html__( 'Archived conversations', 'checkmate-checkin' ) . '</a></p>';
	}

	if ( $groups ) {
		$sent = chkm_get_broadcasts( $groups, 10 );
		if ( $sent ) {
			echo '<h2>' . esc_html__( 'Group messages', 'checkmate-checkin' ) . '</h2>';
			echo '<ul class="chkm-conv-list">';
			foreach ( $sent as $b ) {
				echo '<li><a href="' . esc_url( chkm_messages_url( array( 'g' => (int) $b->id ) ) ) . '">';
				echo chkm_conv_avatar( (string) $b->label, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in chkm_conv_avatar().
				echo '<strong>' . esc_html( (string) $b->label ) . '</strong>';
				if ( ! empty( $b->practice ) ) {
					echo ' <span class="chkm-alert-badge">' . esc_html__( 'Practice', 'checkmate-checkin' ) . '</span>';
				}
				echo '<span>' . esc_html( mb_strimwidth( (string) $b->body, 0, 90, '…' ) ) . '</span>';
				/* translators: 1: sender, 2: number of families, 3: date and time */
				echo '<span>' . esc_html( sprintf( __( '%1$s · to %2$d · %3$s', 'checkmate-checkin' ), (string) $b->display_name, (int) $b->recipients, wp_date( 'D j M ' . get_option( 'time_format' ), strtotime( $b->created_at . ' UTC' ), $tz ) ) ) . '</span>';
				echo '</a></li>';
			}
			echo '</ul>';
		}
	}

	if ( $spaces ) {
		chkm_render_reply_notify_settings( $spaces );
	}
	if ( $mine ) {
		chkm_render_mute_settings( $uid, array_keys( $mine ) );
	}
	if ( ! $family && ! $spaces && ! $teams && ! $mine ) {
		echo '<p>' . esc_html__( 'No messages yet. When an organizer messages you, it shows here and you can reply.', 'checkmate-checkin' ) . '</p>';
	}
}

/**
 * Which side of Messages to show someone who is both a family and staff:
 * ?as=family or ?as=staff, else the app's mode (Serving shows staff).
 *
 * @param bool $family They have family conversations or may write to organizers.
 * @param bool $staff  They read families' conversations, a team chat or group messages.
 * @return string family, staff, or '' when they have only one side.
 */
function chkm_messages_side( $family, $staff ) {
	if ( ! $family || ! $staff ) {
		return '';
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only choice.
	$as = isset( $_GET['as'] ) ? sanitize_key( wp_unslash( $_GET['as'] ) ) : '';
	if ( in_array( $as, array( 'family', 'staff' ), true ) ) {
		return $as;
	}
	return function_exists( 'chkm_app_current_mode' ) && 'serve' === chkm_app_current_mode() ? 'staff' : 'family';
}

/**
 * "As a parent | As staff" at the top of Messages, for someone who is both.
 *
 * @param string $as Current side ('' for none).
 */
function chkm_render_messages_side_switch( $as ) {
	if ( '' === $as ) {
		return;
	}
	$sides = array(
		'family' => __( 'As a parent', 'checkmate-checkin' ),
		'staff'  => __( 'As staff', 'checkmate-checkin' ),
	);
	echo '<nav class="chkm-msg-side" aria-label="' . esc_attr__( 'Whose messages', 'checkmate-checkin' ) . '">';
	foreach ( $sides as $key => $label ) {
		echo '<a href="' . esc_url( chkm_messages_url( array( 'as' => $key ) ) ) . '"' . ( $key === $as ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
	}
	echo '</nav>';
	echo '<p class="chkm-note chkm-msg-side-note">' . esc_html( 'staff' === $as ? __( 'Conversations with families, your team and group messages.', 'checkmate-checkin' ) : __( 'Your own family\'s messages with organizers.', 'checkmate-checkin' ) ) . '</p>';
}

/**
 * A big Back to the Messages list, on the side someone came from.
 *
 * @param string $side family, staff, or '' for no side.
 */
function chkm_render_messages_back( $side ) {
	$url = chkm_messages_url( '' !== $side ? array( 'as' => $side ) : array() );
	echo '<p class="chkm-conv-back"><a class="chkm-back-button" href="' . esc_url( $url ) . '"><span aria-hidden="true">&larr;</span> ' . esc_html__( 'All messages', 'checkmate-checkin' ) . '</a></p>';
}

/**
 * A round initial in front of a conversation in a list.
 *
 * @param string $name  Family, workspace or group name.
 * @param bool   $group A team or group, not one family.
 * @return string HTML.
 */
function chkm_conv_avatar( $name, $group = false ) {
	$initial = mb_strtoupper( mb_substr( trim( (string) $name ), 0, 1 ) );
	return '<span class="chkm-conv-avatar' . ( $group ? ' chkm-conv-avatar-group' : '' ) . '" aria-hidden="true">' . esc_html( '' !== $initial ? $initial : '?' ) . '</span>';
}

/**
 * Staff: archived and quiet conversations.
 *
 * @param int $uid User id.
 */
function chkm_render_archived_conversations( $uid ) {
	chkm_render_messages_back( 'staff' );
	echo '<h1>' . esc_html__( 'Archived conversations', 'checkmate-checkin' ) . '</h1>';
	/* translators: %d: days */
	echo '<p class="chkm-note">' . esc_html( sprintf( __( 'Conversations someone archived, and those quiet for %d days. A new message brings one back to the inbox.', 'checkmate-checkin' ), CHKM_CONVERSATION_IDLE_DAYS ) ) . '</p>';
	$rows = chkm_staff_conversations( $uid, array( 'archived' => true ) );
	if ( $rows ) {
		chkm_render_conversation_list( $rows, 'staff' );
	} else {
		echo '<p>' . esc_html__( 'Nothing archived.', 'checkmate-checkin' ) . '</p>';
	}
}

/**
 * A list of family conversations.
 *
 * @param object[] $rows Conversations.
 * @param string   $side family or staff.
 */
function chkm_render_conversation_list( array $rows, $side ) {
	$tz = chkm_site_timezone();
	echo '<ul class="chkm-conv-list">';
	foreach ( $rows as $c ) {
		$ws     = chkm_get_workspace( (int) $c->workspace_id );
		$event  = ! empty( $c->event_id ) ? chkm_get_event( (int) $c->event_id ) : null;
		$unread = 'staff' === $side ? ! empty( $c->staff_unread ) : ! empty( $c->family_unread );
		$title  = 'staff' === $side ? (string) $c->label : ( $ws ? $ws->name : '' );
		$meta   = array_filter( array( $event ? $event->title : '', 'staff' === $side && $ws ? $ws->name : '', wp_date( 'D j M ' . get_option( 'time_format' ), strtotime( $c->last_at . ' UTC' ), $tz ) ) );
		echo '<li' . ( $unread ? ' class="chkm-conv-unread"' : '' ) . '><a href="' . esc_url( chkm_conversation_url( $c, $side ) ) . '">';
		echo chkm_conv_avatar( $title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in chkm_conv_avatar().
		echo '<strong>' . esc_html( $title ) . '</strong>';
		if ( $unread ) {
			echo ' <span class="chkm-badge chkm-conv-new">' . esc_html( 'staff' === $side ? __( 'New reply', 'checkmate-checkin' ) : __( 'New', 'checkmate-checkin' ) ) . '</span>';
		}
		if ( ! empty( $c->practice ) ) {
			echo ' <span class="chkm-alert-badge">' . esc_html__( 'Practice', 'checkmate-checkin' ) . '</span>';
		}
		$last = chkm_conversation_last_message( $c );
		if ( $last ) {
			echo '<span>' . esc_html( mb_strimwidth( (string) $last->body, 0, 90, '…' ) ) . '</span>';
		}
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
		<p class="chkm-note"><?php esc_html_e( 'A reply about a checked-in child notifies the staff working in that room (from "I\'m in this room" on Who\'s here). Other replies, and those nobody\'s room covers, notify whoever wrote last to the family, else everyone who may message families there. You can also ask for every reply.', 'checkmate-checkin' ); ?></p>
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
 * Families: turn group-message notifications off per workspace.
 *
 * @param int   $uid           User id.
 * @param int[] $workspace_ids Workspaces they may write to.
 */
function chkm_render_mute_settings( $uid, array $workspace_ids ) {
	?>
	<details class="chkm-panel chkm-mute-settings">
		<summary><?php esc_html_e( 'Group message notifications', 'checkmate-checkin' ); ?></summary>
		<p class="chkm-note"><?php esc_html_e( 'Group messages go to many families at once. Turned off, they still show here, but you are not notified. Messages written to you, and urgent messages, always notify you.', 'checkmate-checkin' ); ?></p>
		<?php foreach ( $workspace_ids as $ws_id ) : ?>
			<?php
			$ws = chkm_get_workspace( $ws_id );
			if ( ! $ws ) {
				continue;
			}
			$muted = chkm_muted_workspace( $uid, $ws_id );
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
				<input type="hidden" name="action" value="chkm_conversation">
				<input type="hidden" name="op" value="mute">
				<input type="hidden" name="workspace_id" value="<?php echo esc_attr( (string) $ws_id ); ?>">
				<input type="hidden" name="on" value="<?php echo $muted ? '' : '1'; ?>">
				<?php wp_nonce_field( 'chkm_conversation' ); ?>
				<span><?php echo esc_html( $ws->name ); ?>:</span>
				<strong><?php echo $muted ? esc_html__( 'off', 'checkmate-checkin' ) : esc_html__( 'on', 'checkmate-checkin' ); ?></strong>
				<button type="submit" class="chkm-small-button"><?php echo $muted ? esc_html__( 'Turn on', 'checkmate-checkin' ) : esc_html__( 'Turn off', 'checkmate-checkin' ); ?></button>
			</form>
		<?php endforeach; ?>
	</details>
	<?php
}

/**
 * A family, registrant or volunteer writes to a workspace's organizers.
 *
 * @param int $uid User id.
 */
function chkm_render_organizers_compose( $uid ) {
	$mine = chkm_user_message_workspaces( $uid );
	chkm_render_messages_back( 'family' );
	echo '<h1>' . esc_html__( 'Message the organizers', 'checkmate-checkin' ) . '</h1>';
	if ( ! $mine ) {
		echo '<p>' . esc_html__( 'You can write to the organizers of a program once you have registered, checked in or joined its team.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	?>
	<p class="chkm-note"><?php esc_html_e( 'The organizers and staff of the program can read and answer it. Their answer comes to this app. For anything urgent, call or speak to someone in person.', 'checkmate-checkin' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-conv-form">
		<input type="hidden" name="action" value="chkm_conversation">
		<input type="hidden" name="op" value="organizers">
		<?php wp_nonce_field( 'chkm_conversation' ); ?>
		<?php if ( 1 === count( $mine ) ) : ?>
			<?php
			$ws_id = (int) array_key_first( $mine );
			$ws    = chkm_get_workspace( $ws_id );
			?>
			<input type="hidden" name="workspace_id" value="<?php echo esc_attr( (string) $ws_id ); ?>">
			<p><strong><?php echo esc_html( $ws ? $ws->name : '' ); ?></strong></p>
		<?php else : ?>
			<label><span><?php esc_html_e( 'Program', 'checkmate-checkin' ); ?></span>
				<select name="workspace_id" required>
					<?php foreach ( array_keys( $mine ) as $ws_id ) : ?>
						<?php $ws = chkm_get_workspace( (int) $ws_id ); ?>
						<option value="<?php echo esc_attr( (string) (int) $ws_id ); ?>"><?php echo esc_html( $ws ? $ws->name : '' ); ?></option>
					<?php endforeach; ?>
				</select></label>
		<?php endif; ?>
		<label><span><?php esc_html_e( 'Your message', 'checkmate-checkin' ); ?></span>
			<textarea name="message" rows="4" maxlength="<?php echo esc_attr( (string) CHKM_PARENT_MESSAGE_MAX ); ?>" required></textarea></label>
		<button type="submit" class="chkm-button"><?php esc_html_e( 'Send', 'checkmate-checkin' ); ?></button>
	</form>
	<?php
}

/** Coordinators write a group message. */
function chkm_render_group_compose() {
	$spaces = chkm_broadcast_workspaces();
	chkm_render_messages_back( 'staff' );
	echo '<h1>' . esc_html__( 'New group message', 'checkmate-checkin' ) . '</h1>';
	if ( ! $spaces ) {
		echo '<p class="chkm-alert">' . esc_html__( 'You may not send a group message there.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	$audiences = chkm_broadcast_audiences();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which choice to start on, from a link.
	$pick    = isset( $_GET['audience'] ) ? sanitize_key( wp_unslash( $_GET['audience'] ) ) : '';
	$pick    = isset( $audiences[ $pick ] ) ? $pick : 'families';
	$pick_ws = isset( $_GET['ws'] ) ? absint( $_GET['ws'] ) : 0;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$events = array_values(
		array_filter(
			chkm_get_events( array( 'workspace_ids' => $spaces ) ),
			function ( $event ) {
				return 'closed' !== (string) $event->status;
			}
		)
	);
	?>
	<p class="chkm-note"><?php esc_html_e( 'Each family gets it in their own conversation, as an app notification or an email (never a text: use an urgent message for that). Nobody sees who else got it, and each reply comes back to the staff privately.', 'checkmate-checkin' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-conv-form chkm-group-form">
		<input type="hidden" name="action" value="chkm_conversation">
		<input type="hidden" name="op" value="group">
		<?php wp_nonce_field( 'chkm_conversation' ); ?>
		<?php if ( 1 === count( $spaces ) ) : ?>
			<input type="hidden" name="workspace_id" value="<?php echo esc_attr( (string) $spaces[0] ); ?>">
		<?php else : ?>
			<label><span><?php esc_html_e( 'Workspace', 'checkmate-checkin' ); ?></span>
				<select name="workspace_id" required>
					<?php foreach ( $spaces as $ws_id ) : ?>
						<?php $ws = chkm_get_workspace( $ws_id ); ?>
						<option value="<?php echo esc_attr( (string) $ws_id ); ?>"<?php selected( $pick_ws, (int) $ws_id ); ?>><?php echo esc_html( $ws ? $ws->name : '' ); ?></option>
					<?php endforeach; ?>
				</select></label>
		<?php endif; ?>
		<fieldset>
			<legend><?php esc_html_e( 'Send to', 'checkmate-checkin' ); ?></legend>
			<?php foreach ( $audiences as $key => $a ) : ?>
				<label class="chkm-choice"><input type="radio" name="audience" value="<?php echo esc_attr( $key ); ?>" required <?php checked( $pick, $key ); ?>> <?php echo esc_html( $a['label'] ); ?></label>
			<?php endforeach; ?>
		</fieldset>
		<label><span><?php esc_html_e( 'Activity', 'checkmate-checkin' ); ?></span>
			<select name="event_id">
				<option value="0"><?php esc_html_e( 'Not needed for this choice', 'checkmate-checkin' ); ?></option>
				<?php foreach ( $events as $event ) : ?>
					<?php $ws = 1 < count( $spaces ) ? chkm_get_workspace( (int) $event->workspace_id ) : null; ?>
					<option value="<?php echo esc_attr( (string) (int) $event->id ); ?>"><?php echo esc_html( $event->title . ( $ws ? ' (' . $ws->name . ')' : '' ) ); ?></option>
				<?php endforeach; ?>
			</select></label>
		<p class="chkm-note"><?php esc_html_e( 'Choose the activity for everyone checked in, registered or on its volunteer schedule.', 'checkmate-checkin' ); ?></p>
		<label><span><?php esc_html_e( 'Message', 'checkmate-checkin' ); ?></span>
			<textarea name="message" rows="5" maxlength="<?php echo esc_attr( (string) CHKM_GROUP_MESSAGE_MAX ); ?>" required></textarea></label>
		<button type="submit" class="chkm-button"><?php esc_html_e( 'Send group message', 'checkmate-checkin' ); ?></button>
	</form>
	<?php
}

/**
 * One group message: who it reached, who read it and who replied.
 *
 * @param int $id Group message id.
 */
function chkm_render_group_detail( $id ) {
	$b = chkm_get_broadcast( $id );
	chkm_render_messages_back( 'staff' );
	if ( ! $b || ! in_array( (int) $b->workspace_id, chkm_broadcast_workspaces(), true ) ) {
		echo '<p class="chkm-alert">' . esc_html__( 'This conversation was not found, or it is not yours to open.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	$tz  = chkm_site_timezone();
	$res = chkm_broadcast_results( $b );
	echo '<h1>' . esc_html( (string) $b->label ) . '</h1>';
	/* translators: 1: sender, 2: date and time */
	echo '<p class="chkm-conv-about">' . esc_html( sprintf( __( 'Sent by %1$s, %2$s', 'checkmate-checkin' ), (string) $b->display_name, wp_date( 'D j M ' . get_option( 'time_format' ), strtotime( $b->created_at . ' UTC' ), $tz ) ) ) . '</p>';
	echo '<blockquote class="chkm-conv-body">' . nl2br( esc_html( (string) $b->body ) ) . '</blockquote>';
	if ( 'team' === $b->audience ) {
		$team = chkm_team_conversation( (int) $b->workspace_id );
		if ( $team ) {
			echo '<p><a class="chkm-button" href="' . esc_url( chkm_conversation_url( $team, 'staff' ) ) . '">' . esc_html__( 'Open the team chat', 'checkmate-checkin' ) . '</a></p>';
		}
		return;
	}
	echo '<p><strong>' . esc_html(
		sprintf(
			/* translators: 1: families, 2: read, 3: replied */
			__( 'Sent to %1$d · read by %2$d · replied %3$d', 'checkmate-checkin' ),
			(int) $b->recipients,
			$res['read'],
			$res['replied']
		)
	) . '</strong></p>';
	echo '<ul class="chkm-conv-list">';
	foreach ( $res['rows'] as $row ) {
		if ( ! chkm_conversation_staff_may_see( $row ) ) {
			continue;
		}
		echo '<li' . ( ! empty( $row->staff_unread ) ? ' class="chkm-conv-unread"' : '' ) . '><a href="' . esc_url( chkm_conversation_url( $row, 'staff' ) ) . '">';
		echo chkm_conv_avatar( (string) $row->label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in chkm_conv_avatar().
		echo '<strong>' . esc_html( (string) $row->label ) . '</strong> ';
		if ( (int) $row->replies ) {
			echo '<span class="chkm-badge chkm-conv-new">' . esc_html__( 'Replied', 'checkmate-checkin' ) . '</span>';
		} elseif ( (int) $row->was_read ) {
			echo '<span class="chkm-badge">' . esc_html__( 'Read', 'checkmate-checkin' ) . '</span>';
		} else {
			echo '<span class="chkm-badge chkm-badge-muted">' . esc_html__( 'Not read yet', 'checkmate-checkin' ) . '</span>';
		}
		echo '</a></li>';
	}
	echo '</ul>';
}

/**
 * Who a staff message shows as.
 *
 * @param object $msg     Message row (sender_name).
 * @param string $side    The side reading: family or staff.
 * @param string $ws_name Workspace name.
 * @return string
 */
function chkm_conversation_staff_label( $msg, $side, $ws_name ) {
	$first = chkm_first_name( (string) $msg->sender_name );
	if ( 'staff' === $side ) {
		return '' !== (string) $msg->sender_name ? (string) $msg->sender_name : __( 'Check-in station', 'checkmate-checkin' );
	}
	if ( '' !== $first ) {
		/* translators: 1: workspace, 2: staff member's first name */
		return sprintf( __( '%1$s staff · %2$s', 'checkmate-checkin' ), $ws_name, $first );
	}
	/* translators: %s: workspace */
	return sprintf( __( '%s staff', 'checkmate-checkin' ), $ws_name );
}

/**
 * One conversation and its reply box.
 *
 * @param object $conversation Conversation row.
 * @param string $side         family or staff.
 * @param string $key          The reply key it was opened with ('' for none).
 */
function chkm_render_conversation( $conversation, $side, $key = '' ) {
	$team = 'team' === $conversation->kind;
	$uid  = get_current_user_id();
	if ( $team ) {
		update_user_meta( $uid, 'chkm_team_seen_' . (int) $conversation->id, current_time( 'mysql', true ) );
	} elseif ( 'staff' === $side ) {
		chkm_conversation_staff_seen( $conversation );
	} else {
		chkm_conversation_family_seen( $conversation );
	}
	$ws       = chkm_get_workspace( (int) $conversation->workspace_id );
	$event    = ! empty( $conversation->event_id ) ? chkm_get_event( (int) $conversation->event_id ) : null;
	$open     = chkm_conversation_is_open( $conversation );
	$tz       = chkm_site_timezone();
	$ws_name  = $ws ? $ws->name : '';
	$kinds    = chkm_conversation_kinds();
	$archived = 'archived' === (string) $conversation->status;
	if ( $team ) {
		/* translators: %s: workspace */
		$title = sprintf( __( 'Team: %s', 'checkmate-checkin' ), $ws_name );
	} else {
		$title = 'staff' === $side ? (string) $conversation->label : $ws_name;
	}
	?>
	<?php if ( $uid ) : ?>
		<?php chkm_render_messages_back( $team ? 'staff' : $side ); ?>
	<?php endif; ?>
	<h1><?php echo esc_html( $title ); ?></h1>
	<?php if ( ! $team && ( '' !== (string) $conversation->people || $event || ! empty( $conversation->practice ) ) ) : ?>
		<p class="chkm-conv-about">
			<?php
			if ( '' !== (string) $conversation->people && $event ) {
				/* translators: 1: names, 2: activity */
				echo esc_html( sprintf( __( 'About %1$s at %2$s', 'checkmate-checkin' ), (string) $conversation->people, $event->title ) );
			} elseif ( $event ) {
				/* translators: %s: activity */
				echo esc_html( sprintf( __( 'Last about %s', 'checkmate-checkin' ), $event->title ) );
			} elseif ( '' !== (string) $conversation->people ) {
				/* translators: %s: names */
				echo esc_html( sprintf( __( 'About %s', 'checkmate-checkin' ), (string) $conversation->people ) );
			}
			?>
			<?php if ( ! empty( $conversation->practice ) ) : ?>
				<span class="chkm-alert-badge"><?php esc_html_e( 'Practice', 'checkmate-checkin' ); ?></span>
			<?php endif; ?>
		</p>
	<?php endif; ?>
	<p class="chkm-note">
		<?php
		if ( $team ) {
			esc_html_e( 'The owner, coordinators, staff and volunteers of this workspace can read and write here. Families never see it.', 'checkmate-checkin' );
		} elseif ( 'staff' === $side ) {
			esc_html_e( 'Shared with the workspace owner and staff, and kept in the workspace log.', 'checkmate-checkin' );
		} else {
			/* translators: %s: workspace name */
			echo esc_html( sprintf( __( 'The %s staff and leaders can read this conversation. For anything urgent, call or come to the room.', 'checkmate-checkin' ), $ws_name ) );
		}
		?>
	</p>
	<?php if ( ! $team && 'staff' === $side && ! chkm_emergency_only( (int) $conversation->workspace_id ) ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form chkm-conv-archive">
			<input type="hidden" name="action" value="chkm_conversation">
			<input type="hidden" name="op" value="<?php echo $archived ? 'unarchive' : 'archive'; ?>">
			<input type="hidden" name="conversation_id" value="<?php echo esc_attr( (string) $conversation->id ); ?>">
			<?php wp_nonce_field( 'chkm_conversation' ); ?>
			<button type="submit" class="chkm-small-button"><?php echo $archived ? esc_html__( 'Back to the inbox', 'checkmate-checkin' ) : esc_html__( 'Archive', 'checkmate-checkin' ); ?></button>
		</form>
	<?php endif; ?>
	<ol class="chkm-conv">
		<?php foreach ( chkm_conversation_messages( (int) $conversation->id ) as $msg ) : ?>
			<?php
			if ( $team ) {
				$mine = (int) $msg->user_id === $uid;
				$who  = $mine ? __( 'You', 'checkmate-checkin' ) : (string) $msg->sender_name;
			} else {
				$mine = $msg->sender === $side;
				if ( 'staff' === $msg->sender ) {
					$who = chkm_conversation_staff_label( $msg, $side, $ws_name );
				} else {
					$who = 'family' === $side
						? __( 'You', 'checkmate-checkin' )
						: (string) $conversation->label . ( '' !== (string) $msg->sender_name ? ' · ' . (string) $msg->sender_name : '' );
				}
			}
			?>
			<li class="chkm-conv-msg chkm-conv-<?php echo esc_attr( $team ? ( $mine ? 'family' : 'staff' ) : $msg->sender ); ?> chkm-conv-kind-<?php echo esc_attr( $msg->kind ); ?><?php echo $mine ? ' chkm-conv-mine' : ''; ?>">
				<p class="chkm-conv-meta">
					<?php if ( in_array( $msg->kind, array( 'urgent', 'received', 'group' ), true ) ) : ?>
						<span class="chkm-badge"><?php echo esc_html( $kinds[ $msg->kind ] ); ?></span>
					<?php endif; ?>
					<?php echo esc_html( $who ); ?> · <?php echo esc_html( wp_date( 'D j M ' . get_option( 'time_format' ), strtotime( $msg->created_at . ' UTC' ), $tz ) ); ?>
				</p>
				<p class="chkm-conv-body"><?php echo nl2br( esc_html( (string) $msg->body ) ); ?></p>
				<?php if ( ! $team && 'staff' === $side && 'staff' === $msg->sender && '' !== (string) ( $msg->delivery ?? '' ) ) : ?>
					<?php $delivery = json_decode( (string) $msg->delivery, true ); ?>
					<?php if ( is_array( $delivery ) ) : ?>
						<p class="chkm-conv-delivery"><?php chkm_render_delivery_badges( $delivery, (int) $msg->id ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ol>
	<?php if ( ! $team && 'staff' === $side && ! empty( $conversation->staff_seen_by ) && $uid !== (int) $conversation->staff_seen_by ) : ?>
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
			<?php
			if ( $team ) {
				$label  = __( 'Message to the team', 'checkmate-checkin' );
				$button = __( 'Send to the team', 'checkmate-checkin' );
			} elseif ( 'staff' === $side ) {
				$label  = __( 'Message to the family', 'checkmate-checkin' );
				$button = __( 'Send to the family', 'checkmate-checkin' );
			} else {
				$label  = __( 'Your reply', 'checkmate-checkin' );
				$button = __( 'Send reply', 'checkmate-checkin' );
			}
			?>
			<p class="chkm-writing-as"><?php echo esc_html( chkm_conversation_writing_as( $conversation, $side, $ws_name ) ); ?></p>
			<label><span><?php echo esc_html( $label ); ?></span>
				<textarea name="message" rows="3" maxlength="<?php echo esc_attr( (string) CHKM_PARENT_MESSAGE_MAX ); ?>" required></textarea></label>
			<?php if ( ! $team && 'staff' === $side ) : ?>
				<?php chkm_render_urgent_checkbox(); ?>
			<?php endif; ?>
			<button type="submit" class="chkm-button"><?php echo esc_html( $button ); ?></button>
		</form>
	<?php else : ?>
		<p class="chkm-note chkm-conv-closed">
			<?php
			echo 'staff' === $side
				? esc_html__( 'This conversation is closed: the guest was checked out more than two hours ago, or messages are off in this workspace.', 'checkmate-checkin' )
				: esc_html__( 'This conversation is closed. Please contact the organizers directly.', 'checkmate-checkin' );
			?>
		</p>
	<?php endif; ?>
	<?php if ( ! $team && 'staff' === $side && chkm_may_delete_conversation( $conversation ) ) : ?>
		<details class="chkm-panel chkm-conv-delete">
			<summary><?php esc_html_e( 'Delete this conversation', 'checkmate-checkin' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
				<input type="hidden" name="action" value="chkm_conversation">
				<input type="hidden" name="op" value="delete">
				<input type="hidden" name="conversation_id" value="<?php echo esc_attr( (string) $conversation->id ); ?>">
				<?php wp_nonce_field( 'chkm_conversation' ); ?>
				<p class="chkm-note"><?php esc_html_e( 'Deletes every message here for everyone: staff, leaders and the family. Their text is also taken out of the workspace log, which keeps only that a message was sent. This cannot be undone. To just tidy the inbox, use Archive.', 'checkmate-checkin' ); ?></p>
				<label class="chkm-check"><input type="checkbox" name="confirm" value="1" required> <?php esc_html_e( 'Yes, delete this conversation for everyone', 'checkmate-checkin' ); ?></label>
				<button type="submit" class="chkm-button chkm-button-danger"><?php esc_html_e( 'Delete conversation', 'checkmate-checkin' ); ?></button>
			</form>
		</details>
	<?php endif; ?>
	<?php
}

/**
 * Above the reply box: who this message goes out as, and to whom.
 *
 * @param object $conversation Conversation row.
 * @param string $side         family or staff.
 * @param string $ws_name      Workspace name.
 * @return string
 */
function chkm_conversation_writing_as( $conversation, $side, $ws_name ) {
	$user = wp_get_current_user();
	$name = $user && $user->exists() ? (string) $user->display_name : '';
	if ( 'team' === $conversation->kind ) {
		/* translators: 1: your name, 2: workspace */
		return sprintf( __( 'You\'re writing as %1$s to the %2$s team.', 'checkmate-checkin' ), $name, $ws_name );
	}
	if ( 'staff' === $side ) {
		/* translators: 1: your name, 2: workspace, 3: family */
		return sprintf( __( 'You\'re writing as %1$s, staff of %2$s, to the %3$s.', 'checkmate-checkin' ), $name, $ws_name, (string) $conversation->label );
	}
	if ( '' !== $name ) {
		/* translators: 1: your name, 2: your family, 3: workspace */
		return sprintf( __( 'You\'re writing as %1$s (%2$s) to the %3$s staff.', 'checkmate-checkin' ), $name, (string) $conversation->label, $ws_name );
	}
	/* translators: 1: your family, 2: workspace */
	return sprintf( __( 'You\'re writing as %1$s to the %2$s staff.', 'checkmate-checkin' ), (string) $conversation->label, $ws_name );
}

/** Home: new messages for the family, new family replies and team messages for staff. */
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
	$new    = chkm_staff_unread_count( $uid );
	$teams  = array();
	foreach ( chkm_team_workspaces( $uid ) as $ws_id ) {
		$team = chkm_team_conversation( $ws_id );
		if ( $team && chkm_team_unread( $team, $uid ) ) {
			$teams[] = $team;
		}
	}
	if ( ! $family && ! $new && ! $teams ) {
		return;
	}
	?>
	<section class="chkm-panel chkm-messages-card">
		<h2><span class="dashicons dashicons-format-chat" aria-hidden="true"></span> <?php esc_html_e( 'Messages', 'checkmate-checkin' ); ?></h2>
		<?php foreach ( $family as $c ) : ?>
			<?php $ws = chkm_get_workspace( (int) $c->workspace_id ); ?>
			<p><a class="chkm-button" href="<?php echo esc_url( chkm_conversation_url( $c ) ); ?>">
				<?php
				/* translators: %s: workspace */
				echo esc_html( sprintf( __( 'New message from %s', 'checkmate-checkin' ), $ws ? $ws->name : '' ) );
				?>
			</a></p>
		<?php endforeach; ?>
		<?php if ( $new ) : ?>
			<p><a class="chkm-button" href="<?php echo esc_url( chkm_messages_url() ); ?>">
				<?php
				/* translators: %d: conversations */
				echo esc_html( sprintf( _n( '%d family replied', '%d families replied', $new, 'checkmate-checkin' ), $new ) );
				?>
			</a></p>
		<?php endif; ?>
		<?php foreach ( $teams as $team ) : ?>
			<?php $ws = chkm_get_workspace( (int) $team->workspace_id ); ?>
			<p><a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( chkm_conversation_url( $team, 'staff' ) ); ?>">
				<?php
				/* translators: %s: workspace */
				echo esc_html( sprintf( __( 'New in the team chat: %s', 'checkmate-checkin' ), $ws ? $ws->name : '' ) );
				?>
			</a></p>
		<?php endforeach; ?>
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
	$last = chkm_conversation_last_message( $conversation, 'family' );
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
		<a href="<?php echo esc_url( chkm_messages_url() ); ?>">
			<?php
			/* translators: %d: conversations */
			echo esc_html( sprintf( _n( '%d family replied to a message', '%d families replied to messages', $new, 'checkmate-checkin' ), $new ) );
			?>
		</a>
	</p>
	<?php
}
