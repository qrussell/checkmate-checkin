<?php
/**
 * Sharing a pickup code with someone by name.
 *
 * A parent who sends someone else to pick up doesn't pass on their own
 * pickup code: they say who it is for, and that person gets a code of their
 * own. Staff see the name when the code is scanned or typed, and among the
 * people who may pick up, and the check-out is recorded under that name.
 *
 * The person may pick up only while their code works: until the children it
 * covers are checked out, the parent stops sharing, the activity's session
 * is over, or CHKM_PICKUP_SHARE_SECONDS have passed. They are never put on
 * the household's lasting list (authorized_adults). Their name and email are
 * kept in pickup_shares only so the parent can choose them the next time, and
 * can be forgotten.
 *
 * The code can be emailed to them from here, or sent from the parent's phone.
 *
 * A shared code has the same form as a pickup code and is unique among the
 * codes in use at the activity.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How long a shared code works at most. */
define( 'CHKM_PICKUP_SHARE_SECONDS', DAY_IN_SECONDS );

/** Most people one pickup code can be shared with at a time. */
define( 'CHKM_PICKUP_SHARE_LIMIT', 5 );

/** Most shared codes one person can have emailed in an hour. */
define( 'CHKM_PICKUP_SHARE_EMAIL_LIMIT', 10 );

/**
 * A person's name as typed on the share form.
 *
 * @param mixed $name Typed name.
 * @return string
 */
function chkm_clean_share_name( $name ) {
	return is_scalar( $name ) ? mb_substr( trim( (string) preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $name ) ) ), 0, 100 ) : '';
}

/**
 * Whether two names are the same person's, ignoring case and spacing.
 *
 * @param string $a Name.
 * @param string $b Name.
 * @return bool
 */
function chkm_same_name( $a, $b ) {
	$norm = function ( $s ) {
		return mb_strtolower( trim( (string) preg_replace( '/\s+/', ' ', (string) $s ) ) );
	};
	return '' !== $norm( $a ) && $norm( $a ) === $norm( $b );
}

/**
 * Whether a shared code still works: not stopped, not too old, and a child
 * it covers is still checked in.
 *
 * @param object   $share pickup_shares row.
 * @param object[] $open  Open check-ins of its activity (chkm_get_open_checkins()).
 * @param int      $now   Unix time.
 * @return bool
 */
function chkm_pickup_share_works( $share, array $open, $now ) {
	if ( ! empty( $share->revoked_at ) || strtotime( $share->created_at . ' UTC' ) + CHKM_PICKUP_SHARE_SECONDS <= $now ) {
		return false;
	}
	foreach ( $open as $row ) {
		if ( chkm_pickup_share_covers( $share, $row ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a shared code stands for a check-in: same family, activity and
 * pickup code.
 *
 * @param object $share   pickup_shares row.
 * @param object $checkin Check-in row.
 * @return bool
 */
function chkm_pickup_share_covers( $share, $checkin ) {
	return (int) $share->household_id === (int) $checkin->household_id
		&& (int) $share->event_id === (int) $checkin->event_id
		&& chkm_pickup_code_matches( (string) $share->pickup_code, (string) $checkin->pickup_code );
}

/**
 * The shared codes that work at an activity now. Someone the family has
 * since put on its "not allowed" list is left out.
 *
 * @param int           $event_id Event id.
 * @param object[]|null $open     Open check-ins, when already read.
 * @return object[] pickup_shares rows, oldest first.
 */
function chkm_get_active_pickup_shares( $event_id, $open = null ) {
	global $wpdb;
	$table = chkm_table( 'pickup_shares' );
	$since = gmdate( 'Y-m-d H:i:s', time() - CHKM_PICKUP_SHARE_SECONDS );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND revoked_at IS NULL AND created_at > %s ORDER BY id ASC", absint( $event_id ), $since ) );
	if ( ! $rows ) {
		return array();
	}
	$open    = null === $open ? chkm_get_open_checkins( $event_id ) : $open;
	$blocked = array();
	$out     = array();
	foreach ( $rows as $row ) {
		$hid = (int) $row->household_id;
		if ( ! chkm_pickup_share_works( $row, $open, time() ) ) {
			continue;
		}
		if ( ! isset( $blocked[ $hid ] ) ) {
			$blocked[ $hid ] = chkm_blocked_pickup_names( $hid );
		}
		if ( '' === chkm_blocked_name_match( (string) $row->name, $blocked[ $hid ] ) ) {
			$out[] = $row;
		}
	}
	return $out;
}

/**
 * The working shared code someone typed or scanned at an activity.
 *
 * @param object        $event Event row.
 * @param mixed         $code  Typed code.
 * @param object[]|null $open  Open check-ins, when already read.
 * @return object|null pickup_shares row.
 */
function chkm_find_pickup_share( $event, $code, $open = null ) {
	if ( '' === chkm_normalize_pickup_code( $code ) ) {
		return null;
	}
	foreach ( chkm_get_active_pickup_shares( (int) $event->id, $open ) as $share ) {
		if ( chkm_pickup_code_matches( $code, (string) $share->code ) ) {
			return $share;
		}
	}
	return null;
}

/**
 * The shared code typed on a device that was offline, for a check-in it
 * covers. The child has already gone home with that person, so a code
 * stopped or run out since then still counts.
 *
 * @param object $checkin Check-in row.
 * @param mixed  $code    Typed code.
 * @return object|null pickup_shares row.
 */
function chkm_pickup_share_for_checkin( $checkin, $code ) {
	global $wpdb;
	$code = chkm_normalize_pickup_code( $code );
	if ( '' === $code || '' === (string) $checkin->pickup_code || ! (int) $checkin->household_id ) {
		return null;
	}
	$table = chkm_table( 'pickup_shares' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$share = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND household_id = %d AND pickup_code = %s AND code = %s AND created_at >= %s ORDER BY id DESC LIMIT 1", (int) $checkin->event_id, (int) $checkin->household_id, (string) $checkin->pickup_code, $code, (string) $checkin->created_at ) );
	return $share ? $share : null;
}

/**
 * Share a pickup code with someone: a code of their own under their name.
 *
 * @param object $household   Household row.
 * @param object $event       Event row.
 * @param string $pickup_code The family's own pickup code there.
 * @param string $name        Who will pick up.
 * @param string $email       Their email, kept with the name ('' for none).
 * @return object|string pickup_shares row (the one there is, when it is already
 *                       shared with them), or why not: name, blocked, gone, limit, failed.
 */
function chkm_share_pickup_code( $household, $event, $pickup_code, $name, $email = '' ) {
	$email = is_email( $email ) ? mb_substr( sanitize_email( $email ), 0, 191 ) : '';
	$name  = chkm_clean_share_name( $name );
	if ( '' === $name ) {
		return 'name';
	}
	if ( '' !== chkm_blocked_name_match( $name, chkm_blocked_pickup_names( (int) $household->id ) ) ) {
		return 'blocked';
	}
	return chkm_with_event_lock(
		$event->id,
		function () use ( $household, $event, $pickup_code, $name, $email ) {
			global $wpdb;
			$open   = chkm_get_open_checkins( $event->id );
			$user   = wp_get_current_user();
			$new    = (object) array(
				'workspace_id' => (int) ( $event->workspace_id ?? 0 ),
				'event_id'     => (int) $event->id,
				'household_id' => (int) $household->id,
				'pickup_code'  => chkm_normalize_pickup_code( $pickup_code ),
				'name'         => $name,
				'email'        => $email,
				'shared_by'    => $user->ID ? (int) $user->ID : null,
				'shared_name'  => $user->ID ? (string) $user->display_name : '',
				'created_at'   => current_time( 'mysql', true ),
			);
			$in_use = array_filter( array_map( 'strval', wp_list_pluck( $open, 'pickup_code' ) ) );
			if ( ! chkm_pickup_share_works( $new, $open, time() ) ) {
				return 'gone';
			}
			$count = 0;
			foreach ( chkm_get_active_pickup_shares( (int) $event->id, $open ) as $share ) {
				$in_use[] = (string) $share->code;
				if ( (int) $share->household_id !== (int) $household->id || (string) $share->pickup_code !== $new->pickup_code ) {
					continue;
				}
				if ( chkm_same_name( $share->name, $name ) ) {
					if ( '' !== $email ) {
						chkm_save_pickup_share_email( $share, $email );
					}
					return $share;
				}
				++$count;
			}
			if ( $count >= CHKM_PICKUP_SHARE_LIMIT ) {
				return 'limit';
			}
			$new->code = chkm_unused_pickup_code( $in_use );
			if ( ! $wpdb->insert( chkm_table( 'pickup_shares' ), (array) $new ) ) {
				return 'failed';
			}
			$new->id         = (int) $wpdb->insert_id;
			$new->revoked_at = null;
			chkm_log(
				'pickup_shared',
				$new->workspace_id,
				'household',
				$new->household_id,
				array(
					'name'     => $name,
					'activity' => (string) $event->title,
				)
			);
			return $new;
		}
	);
}

/**
 * Stop sharing: the person's code no longer works. Their name can still be
 * chosen next time.
 *
 * @param int $household_id Household id.
 * @param int $share_id     pickup_shares id.
 * @return bool
 */
function chkm_stop_pickup_share( $household_id, $share_id ) {
	global $wpdb;
	$table = chkm_table( 'pickup_shares' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$share = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND household_id = %d AND revoked_at IS NULL", absint( $share_id ), absint( $household_id ) ) );
	if ( ! $share || ! $wpdb->update( $table, array( 'revoked_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $share->id ) ) ) {
		return false;
	}
	$event = chkm_get_event( (int) $share->event_id );
	chkm_log(
		'pickup_share_stopped',
		(int) $share->workspace_id,
		'household',
		(int) $share->household_id,
		array(
			'name'     => (string) $share->name,
			'activity' => $event ? (string) $event->title : '',
		)
	);
	return true;
}

/**
 * Keep an email with a shared code, and so with the person's name.
 *
 * @param object $share pickup_shares row; its email is updated too.
 * @param string $email Valid address.
 */
function chkm_save_pickup_share_email( $share, $email ) {
	global $wpdb;
	$share->email = mb_substr( sanitize_email( $email ), 0, 191 );
	$wpdb->update( chkm_table( 'pickup_shares' ), array( 'email' => $share->email ), array( 'id' => (int) $share->id ) );
}

/**
 * Email someone the code a parent shared with them, with its QR code.
 *
 * @param object   $share pickup_shares row, with an email.
 * @param object   $event Event row.
 * @param string[] $kids  Names of the children to pick up.
 * @return string sent, limit (too many emails lately) or failed.
 */
function chkm_email_pickup_share( $share, $event, array $kids ) {
	if ( ! is_email( (string) $share->email ) ) {
		return 'failed';
	}
	if ( chkm_rate_attempt( 'pickup_share_mail', CHKM_PICKUP_SHARE_EMAIL_LIMIT, HOUR_IN_SECONDS ) ) {
		return 'limit';
	}
	$parent = '' !== (string) $share->shared_name ? (string) $share->shared_name : chkm_organization_name();
	$lines  = array(
		/* translators: %s: name of the person picking up */
		sprintf( __( 'Hello %s,', 'checkmate-checkin' ), $share->name ),
		/* translators: 1: parent, 2: children's names, 3: activity */
		sprintf( __( '%1$s asked you to pick up %2$s from %3$s. Your pickup code is:', 'checkmate-checkin' ), $parent, implode( ', ', $kids ), $event->title ),
		(string) $share->code,
		CHKM_MAIL_QR,
		__( 'Show it when you pick up, and give your name. The code is only for you, and it stops working after pickup.', 'checkmate-checkin' ),
	);
	$sent   = chkm_send_message(
		array(
			'email'   => (string) $share->email,
			'prefers' => 'email',
		),
		array(
			/* translators: 1: parent, 2: activity */
			'subject'      => sprintf( __( 'Pickup code from %1$s: %2$s', 'checkmate-checkin' ), $parent, $event->title ),
			'body'         => implode( "\n\n", $lines ),
			'workspace_id' => (int) $event->workspace_id,
			'event_id'     => (int) $event->id,
			'org_id'       => chkm_mail_org_for_event( $event ),
			'qr'           => (string) $share->code,
		)
	);
	return $sent['email'] || $sent['dry_run'] ? 'sent' : 'failed';
}

/**
 * People a household shared a pickup code with before, newest first, each
 * with the email used last.
 *
 * @param int $household_id Household id.
 * @return array<int, array{name: string, email: string}>
 */
function chkm_past_pickup_people( $household_id ) {
	global $wpdb;
	$table = chkm_table( 'pickup_shares' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT name, email FROM {$table} WHERE household_id = %d ORDER BY id DESC LIMIT 200", absint( $household_id ) ) );
	$out  = array();
	foreach ( $rows as $row ) {
		$out += array(
			mb_strtolower( (string) $row->name ) => array(
				'name'  => (string) $row->name,
				'email' => (string) $row->email,
			),
		);
	}
	return array_values( $out );
}

/**
 * Forget a name: it is no longer offered on the share form, and a code
 * still shared with that person stops working.
 *
 * @param int    $household_id Household id.
 * @param string $name         Name.
 */
function chkm_forget_pickup_name( $household_id, $name ) {
	global $wpdb;
	$table = chkm_table( 'pickup_shares' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, name FROM {$table} WHERE household_id = %d", absint( $household_id ) ) ) as $row ) {
		if ( chkm_same_name( $row->name, $name ) ) {
			chkm_stop_pickup_share( $household_id, (int) $row->id );
			$wpdb->delete( $table, array( 'id' => (int) $row->id ) );
		}
	}
}

/**
 * The people a parent can choose on the share form: those shared with
 * before, then the household's lasting pickup list. Nobody it says must not
 * pick up.
 *
 * @param int $household_id Household id.
 * @return array<int, array{name: string, email: string}>
 */
function chkm_pickup_people_choices( $household_id ) {
	$blocked = chkm_blocked_pickup_names( $household_id );
	$people  = chkm_past_pickup_people( $household_id );
	foreach ( chkm_get_authorized_adults( $household_id ) as $adult ) {
		if ( empty( $adult->blocked ) && empty( $adult->co_parent ) ) {
			$people[] = array(
				'name'  => (string) $adult->name,
				'email' => (string) $adult->email,
			);
		}
	}
	$out = array();
	foreach ( $people as $person ) {
		if ( '' !== trim( $person['name'] ) && '' === chkm_blocked_name_match( $person['name'], $blocked ) ) {
			$out += array( mb_strtolower( $person['name'] ) => $person );
		}
	}
	return array_values( $out );
}

/**
 * "Rosa Diaz (from Maria Diaz)" for each shared code, for staff.
 *
 * @param object[] $shares pickup_shares rows.
 * @return string
 */
function chkm_pickup_share_names( array $shares ) {
	$out = array();
	foreach ( $shares as $share ) {
		/* translators: 1: person picking up, 2: parent who shared the code */
		$text  = '' !== (string) $share->shared_name ? sprintf( __( '%1$s (from %2$s)', 'checkmate-checkin' ), $share->name, $share->shared_name ) : (string) $share->name;
		$out[] = $text;
	}
	return implode( ', ', array_unique( $out ) );
}

/**
 * On a child's or family's check-out for staff: who a parent shared a pickup
 * code with.
 *
 * @param object[] $shares pickup_shares rows of the family.
 */
function chkm_render_pickup_share_note( array $shares ) {
	if ( ! $shares ) {
		return;
	}
	?>
	<p class="chkm-parent-where chkm-shared-with">
		<?php
		/* translators: %s: names */
		echo esc_html( sprintf( __( 'Pickup code shared today with: %s', 'checkmate-checkin' ), chkm_pickup_share_names( $shares ) ) );
		?>
	</p>
	<?php
}

/**
 * Shared codes grouped by household.
 *
 * @param object[] $shares pickup_shares rows.
 * @return array<int, object[]>
 */
function chkm_pickup_shares_by_household( array $shares ) {
	$out = array();
	foreach ( $shares as $share ) {
		$out[ (int) $share->household_id ][] = $share;
	}
	return $out;
}

add_action( 'admin_post_chkm_pickup_share', 'chkm_handle_pickup_share' );
/** Form handler: a parent shares a pickup code, emails it, stops sharing it, or forgets a name. */
function chkm_handle_pickup_share() {
	check_admin_referer( 'chkm_pickup_share' );
	$post      = wp_unslash( $_POST );
	$back      = remove_query_arg( array( 'chkm_share', 'chkm_shared' ), wp_validate_redirect( (string) ( $post['return'] ?? '' ), chkm_app_url( array( 's' => 'pass' ) ) ) );
	$done      = function ( $notice, $share = 0 ) use ( $back ) {
		$args = array( 'chkm_share' => $notice );
		if ( $share ) {
			$args['chkm_shared'] = (int) $share;
		}
		wp_safe_redirect( add_query_arg( $args, $back ) . '#chkm-share' );
		exit;
	};
	$household = chkm_get_household_for_user( get_current_user_id() );
	if ( ! $household ) {
		$done( 'gone' );
	}
	$hid   = (int) $household->id;
	$codes = chkm_household_pickup_codes( $hid );
	$email = is_scalar( $post['email'] ?? '' ) ? trim( (string) ( $post['email'] ?? '' ) ) : '';
	if ( '' !== $email && ! is_email( $email ) ) {
		$done( 'bad_email' );
	}
	switch ( sanitize_key( (string) ( $post['op'] ?? '' ) ) ) {
		case 'share':
			$name = chkm_clean_share_name( $post['name'] ?? '' );
			if ( '' === $name && 'other' !== ( $post['name_pick'] ?? '' ) ) {
				$name = chkm_clean_share_name( $post['name_pick'] ?? '' );
			}
			if ( '' === $email && empty( $post['email_shown'] ) ) {
				// Without JavaScript the saved email was not filled in for the parent to see: use it.
				foreach ( chkm_pickup_people_choices( $hid ) as $person ) {
					$email = chkm_same_name( $person['name'], $name ) ? $person['email'] : $email;
				}
			}
			foreach ( $codes as $item ) {
				if ( (int) $item['event']->id === absint( $post['event_id'] ?? 0 ) && chkm_pickup_code_matches( $post['pickup_code'] ?? '', $item['code'] ) ) {
					$share = chkm_share_pickup_code( $household, $item['event'], $item['code'], $name, $email );
					if ( ! is_object( $share ) ) {
						$done( $share );
					}
					$sent = '' !== $email ? chkm_email_pickup_share( $share, $item['event'], $item['names'] ) : '';
					$done( '' === $sent ? 'ready' : 'mail_' . $sent, (int) $share->id );
				}
			}
			$done( 'gone' );
			break;
		case 'email':
			foreach ( $codes as $item ) {
				foreach ( chkm_get_active_pickup_shares( (int) $item['event']->id ) as $share ) {
					if ( (int) $share->id === absint( $post['share_id'] ?? 0 ) && (int) $share->household_id === $hid && chkm_pickup_code_matches( $item['code'], (string) $share->pickup_code ) ) {
						if ( '' === $email ) {
							$done( 'bad_email', (int) $share->id );
						}
						chkm_save_pickup_share_email( $share, $email );
						$done( 'mail_' . chkm_email_pickup_share( $share, $item['event'], $item['names'] ), (int) $share->id );
					}
				}
			}
			$done( 'gone' );
			break;
		case 'stop':
			$done( chkm_stop_pickup_share( $hid, absint( $post['share_id'] ?? 0 ) ) ? 'stopped' : 'gone' );
			break;
		case 'forget':
			chkm_forget_pickup_name( $hid, chkm_clean_share_name( $post['name'] ?? '' ) );
			$done( 'forgotten' );
			break;
	}
	$done( 'gone' );
}

/**
 * What the share form says after it was sent.
 *
 * @return array<string, array{0: bool, 1: string}> Key => good news or not, text.
 */
function chkm_pickup_share_notices() {
	return array(
		'ready'       => array( true, __( 'Their code is ready. Now send it to them.', 'checkmate-checkin' ) ),
		'mail_sent'   => array( true, __( 'Emailed. They have their own pickup code now.', 'checkmate-checkin' ) ),
		'mail_failed' => array( false, __( 'Their code is ready, but the email could not be sent. Send it from your phone instead.', 'checkmate-checkin' ) ),
		'mail_limit'  => array( false, __( 'Their code is ready, but you have sent many emails in the last hour. Send it from your phone instead.', 'checkmate-checkin' ) ),
		'bad_email'   => array( false, __( 'Enter a valid email address.', 'checkmate-checkin' ) ),
		'stopped'     => array( true, __( 'Stopped. That code no longer works.', 'checkmate-checkin' ) ),
		'forgotten'   => array( true, __( 'Removed. That person is no longer saved.', 'checkmate-checkin' ) ),
		'name'        => array( false, __( 'Choose or enter the name of the person who will pick up.', 'checkmate-checkin' ) ),
		'blocked'     => array( false, __( 'That person is on your list of people not allowed to pick up, so the code was not shared.', 'checkmate-checkin' ) ),
		/* translators: %d: number of people */
		'limit'       => array( false, sprintf( __( 'A pickup code can be shared with %d people at a time. Stop sharing with someone first.', 'checkmate-checkin' ), CHKM_PICKUP_SHARE_LIMIT ) ),
		'gone'        => array( false, __( 'That pickup code is no longer in use.', 'checkmate-checkin' ) ),
		'failed'      => array( false, __( 'The code could not be shared. Please try again.', 'checkmate-checkin' ) ),
	);
}

/**
 * Hidden fields of a form sent to chkm_handle_pickup_share().
 *
 * @param string $op Operation.
 */
function chkm_pickup_share_fields( $op ) {
	?>
	<input type="hidden" name="action" value="chkm_pickup_share">
	<input type="hidden" name="op" value="<?php echo esc_attr( $op ); ?>">
	<input type="hidden" name="return" value="<?php echo esc_url( remove_query_arg( array( 'chkm_share', 'chkm_shared' ) ) ); ?>">
	<?php
	wp_nonce_field( 'chkm_pickup_share', '_wpnonce', false );
}

/**
 * Under a parent's own pickup code: who it is shared with (each with their
 * own code, a Send button and Stop sharing), and the form to share it with
 * someone by name.
 *
 * @param object $household Household row.
 * @param array  $item      event, code and names, as from chkm_household_pickup_codes().
 */
function chkm_render_pickup_share( $household, array $item ) {
	static $count = 0;
	++$count;
	$event  = $item['event'];
	$kids   = implode( ', ', $item['names'] );
	$shares = array();
	foreach ( chkm_get_active_pickup_shares( (int) $event->id ) as $share ) {
		if ( (int) $share->household_id === (int) $household->id && chkm_pickup_code_matches( $item['code'], (string) $share->pickup_code ) ) {
			$shares[] = $share;
		}
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only: our own notice.
	$notice = 1 === $count && isset( $_GET['chkm_share'] ) ? sanitize_key( wp_unslash( $_GET['chkm_share'] ) ) : '';
	$fresh  = isset( $_GET['chkm_shared'] ) ? absint( $_GET['chkm_shared'] ) : 0;
	// phpcs:enable
	$notices = chkm_pickup_share_notices();
	$choices = array();
	foreach ( chkm_pickup_people_choices( (int) $household->id ) as $person ) {
		foreach ( $shares as $share ) {
			if ( chkm_same_name( $share->name, $person['name'] ) ) {
				continue 2; // They have a code already.
			}
		}
		$choices[] = $person;
	}
	$past = chkm_past_pickup_people( (int) $household->id );
	$id   = 'chkm-share-name-' . $count;
	?>
	<div class="chkm-share"<?php echo 1 === $count ? ' id="chkm-share"' : ''; ?>>
		<?php if ( isset( $notices[ $notice ] ) ) : ?>
			<p class="<?php echo $notices[ $notice ][0] ? 'chkm-ok' : 'chkm-alert'; ?>" role="status"><?php echo esc_html( $notices[ $notice ][1] ); ?></p>
		<?php endif; ?>
		<?php foreach ( $shares as $share ) : ?>
			<?php
			/* translators: 1: person picking up, 2: children's names, 3: activity, 4: pickup code */
			$text = sprintf( __( '%1$s, you can pick up %2$s from %3$s. Your pickup code is %4$s. It is only for you: show it and give your name. It stops working after pickup.', 'checkmate-checkin' ), $share->name, $kids, $event->title, $share->code );
			?>
			<div class="chkm-share-person<?php echo $fresh === (int) $share->id ? ' is-new' : ''; ?>">
				<p class="chkm-share-who">
					<?php
					/* translators: %s: name of the person picking up */
					echo esc_html( sprintf( __( 'Code for %s', 'checkmate-checkin' ), $share->name ) );
					?>
					<strong class="chkm-code-inline"><?php echo esc_html( $share->code ); ?></strong>
				</p>
				<div class="chkm-share-send">
					<button type="button" class="chkm-button chkm-button-out" data-chkm-share="<?php echo esc_attr( $text ); ?>" data-chkm-copied="<?php esc_attr_e( 'Copied. Paste it in a message.', 'checkmate-checkin' ); ?>">
						<?php
						/* translators: %s: name of the person picking up */
						echo esc_html( sprintf( __( 'Send to %s', 'checkmate-checkin' ), $share->name ) );
						?>
					</button>
				</div>
				<details class="chkm-share-mail">
					<summary><?php echo '' !== (string) $share->email ? esc_html__( 'Email it again', 'checkmate-checkin' ) : esc_html__( 'Email it', 'checkmate-checkin' ); ?></summary>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
						<?php chkm_pickup_share_fields( 'email' ); ?>
						<input type="hidden" name="share_id" value="<?php echo (int) $share->id; ?>">
						<label><span><?php esc_html_e( 'Email', 'checkmate-checkin' ); ?></span>
							<input type="email" name="email" maxlength="191" inputmode="email" autocomplete="off" required value="<?php echo esc_attr( $share->email ); ?>"></label>
						<button type="submit" class="chkm-button chkm-button-secondary"><?php esc_html_e( 'Send', 'checkmate-checkin' ); ?></button>
					</form>
				</details>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php chkm_pickup_share_fields( 'stop' ); ?>
					<input type="hidden" name="share_id" value="<?php echo (int) $share->id; ?>">
					<button type="submit" class="chkm-link-button"><?php esc_html_e( 'Stop sharing', 'checkmate-checkin' ); ?></button>
				</form>
			</div>
		<?php endforeach; ?>
		<?php if ( count( $shares ) < CHKM_PICKUP_SHARE_LIMIT ) : ?>
			<details class="chkm-share-new"<?php echo in_array( $notice, array( 'name', 'blocked', 'bad_email' ), true ) && ! $fresh ? ' open' : ''; ?>>
				<summary class="chkm-button <?php echo $shares ? 'chkm-button-secondary' : 'chkm-button-out'; ?>"><?php echo $shares ? esc_html__( 'Share with someone else', 'checkmate-checkin' ) : esc_html__( 'Share code', 'checkmate-checkin' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-share-form">
					<?php chkm_pickup_share_fields( 'share' ); ?>
					<input type="hidden" name="event_id" value="<?php echo (int) $event->id; ?>">
					<input type="hidden" name="pickup_code" value="<?php echo esc_attr( $item['code'] ); ?>">
					<?php if ( $choices ) : ?>
						<div data-chkm-pickup-person>
							<label for="<?php echo esc_attr( $id . '-pick' ); ?>"><span><?php esc_html_e( 'Who will pick up?', 'checkmate-checkin' ); ?></span></label>
							<select id="<?php echo esc_attr( $id . '-pick' ); ?>" name="name_pick" required>
								<option value=""><?php esc_html_e( 'Choose a name', 'checkmate-checkin' ); ?></option>
								<?php foreach ( $choices as $person ) : ?>
									<option value="<?php echo esc_attr( $person['name'] ); ?>" data-email="<?php echo esc_attr( $person['email'] ); ?>"><?php echo esc_html( $person['name'] ); ?></option>
								<?php endforeach; ?>
								<option value="other"><?php esc_html_e( 'Someone else…', 'checkmate-checkin' ); ?></option>
							</select>
							<label class="chkm-pickup-other" for="<?php echo esc_attr( $id ); ?>"><span><?php esc_html_e( 'First and last name', 'checkmate-checkin' ); ?></span>
								<input type="text" id="<?php echo esc_attr( $id ); ?>" name="name" maxlength="100" autocomplete="off"></label>
						</div>
					<?php else : ?>
						<label for="<?php echo esc_attr( $id ); ?>"><span><?php esc_html_e( 'Who will pick up? First and last name', 'checkmate-checkin' ); ?></span>
							<input type="text" id="<?php echo esc_attr( $id ); ?>" name="name" maxlength="100" autocomplete="off" required></label>
					<?php endif; ?>
					<label for="<?php echo esc_attr( $id . '-email' ); ?>"><span><?php esc_html_e( 'Their email (optional): we send them the code', 'checkmate-checkin' ); ?></span>
						<input type="email" id="<?php echo esc_attr( $id . '-email' ); ?>" name="email" maxlength="191" inputmode="email" autocomplete="off"></label>
					<p class="chkm-note"><?php esc_html_e( 'They get their own code. Staff see this name at pickup, and the code stops working once the children are checked out. Their name and email are saved for next time.', 'checkmate-checkin' ); ?></p>
					<button type="submit" class="chkm-button chkm-button-out"><?php esc_html_e( 'Make their code', 'checkmate-checkin' ); ?></button>
				</form>
				<?php if ( $past ) : ?>
					<details class="chkm-share-past">
						<summary><?php esc_html_e( 'Remove saved people', 'checkmate-checkin' ); ?></summary>
						<?php foreach ( $past as $person ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php chkm_pickup_share_fields( 'forget' ); ?>
								<input type="hidden" name="name" value="<?php echo esc_attr( $person['name'] ); ?>">
								<span><?php echo esc_html( $person['name'] ); ?></span>
								<button type="submit" class="chkm-link-button" aria-label="<?php /* translators: %s: name */ echo esc_attr( sprintf( __( 'Remove %s', 'checkmate-checkin' ), $person['name'] ) ); ?>"><?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></button>
							</form>
						<?php endforeach; ?>
					</details>
				<?php endif; ?>
			</details>
		<?php endif; ?>
	</div>
	<?php
	if ( 1 === $count ) {
		chkm_page_script( chkm_app_file_url( 'share.js' ), true );
		chkm_page_script( chkm_app_file_url( 'pickup-person.js' ) );
	}
}
