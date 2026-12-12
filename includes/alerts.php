<?php
/**
 * Urgent messages to families of everyone checked in.
 *
 * Someone with the send_alerts permission in a workspace picks who to reach
 * (one activity, one room of it, or everyone checked in across the
 * workspace), picks a template or writes a message, reviews it, and sends.
 * Each family of a person checked in right now gets it:
 *
 * - by email (chkm_mail(), branded) to the household's address, its owner's
 *   and co-parents' accounts and whoever checked the person in;
 * - by text to the household's phone and a guest's phone, when texts are set
 *   up (Twilio, or another plugin through chkm_send_text);
 * - as a banner at the top of the app for those accounts, until they tap
 *   "Got it" or the message is 12 hours old.
 *
 * Every send is kept (tables alerts and alert_recipients) with what happened
 * to each family's email and text and when they saw it, and written to the
 * workspace's audit log. The sender sees family names and delivery results;
 * phone numbers and addresses only with see_contacts.
 *
 * Practice workspaces never send: the chkm_alert_dry_run filter (and
 * chkm_is_practice_workspace(), when practice mode is installed) turns a send
 * into a record marked "practice".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How long a sent message shows as a banner in the app, in seconds. */
define( 'CHKM_ALERT_BANNER_SECONDS', 12 * HOUR_IN_SECONDS );

/** Longest message, in characters. */
define( 'CHKM_ALERT_MAX_LENGTH', 600 );

// ---------------------------------------------------------------------------
// Pure helpers
// ---------------------------------------------------------------------------

/**
 * Ready-made messages. {place} becomes the activity, room or workspace name.
 *
 * @return array<string, array{label: string, text: string}>
 */
function chkm_alert_templates() {
	return array(
		'lockdown'  => array(
			'label' => __( 'Lockdown', 'checkmate-checkin' ),
			'text'  => __( 'We are in a lockdown at {place}. Your children are safe with our staff. Please do not come to the building until we tell you it is safe. We will send an update.', 'checkmate-checkin' ),
		),
		'weather'   => array(
			'label' => __( 'Severe weather', 'checkmate-checkin' ),
			'text'  => __( 'Severe weather: everyone at {place} is sheltering in a safe area with our staff. Please wait for an update before you come.', 'checkmate-checkin' ),
		),
		'come_now'  => array(
			'label' => __( 'Please come now', 'checkmate-checkin' ),
			'text'  => __( 'Please come to {place} now to pick up your children. Our staff will meet you there.', 'checkmate-checkin' ),
		),
		'all_clear' => array(
			'label' => __( 'All clear', 'checkmate-checkin' ),
			'text'  => __( 'All clear at {place}. Everything is back to normal. Thank you for your patience.', 'checkmate-checkin' ),
		),
		'custom'    => array(
			'label' => __( 'Write my own', 'checkmate-checkin' ),
			'text'  => '',
		),
	);
}

/**
 * A template's text with the place filled in.
 *
 * @param string $text  Template text.
 * @param string $place Activity, room or workspace name.
 * @return string
 */
function chkm_alert_fill( $text, $place ) {
	return str_replace( '{place}', (string) $place, (string) $text );
}

/**
 * Clean a typed message: plain text, single spaces kept inside lines, at most
 * CHKM_ALERT_MAX_LENGTH characters.
 *
 * @param string $text Typed text.
 * @return string
 */
function chkm_alert_clean_message( $text ) {
	$text  = str_replace( array( "\r\n", "\r" ), "\n", wp_strip_all_tags( (string) $text ) );
	$lines = array_map(
		function ( $line ) {
			return trim( preg_replace( '/[ \t]+/', ' ', $line ) );
		},
		explode( "\n", $text )
	);
	$text  = trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $lines ) ) );
	return mb_substr( $text, 0, CHKM_ALERT_MAX_LENGTH );
}

/**
 * Group open check-ins into the families to reach: one per household, and
 * one per guest phone number for guests who came without a household.
 *
 * @param object[] $rows Attendance rows (check-ins still open).
 * @return array<string, array{household_id: int, people: string[], user_ids: int[], phones: string[], attendance_ids: int[], event_ids: int[]}>
 *         Keyed "h<id>" or "g<phone>" (or "a<attendance id>" for a guest with no phone).
 */
function chkm_alert_group_checkins( array $rows ) {
	$out = array();
	foreach ( $rows as $row ) {
		$hid   = (int) ( $row->household_id ?? 0 );
		$phone = chkm_normalize_phone( (string) ( $row->guest_phone ?? '' ) );
		$key   = $hid ? 'h' . $hid : ( '' !== $phone ? 'g' . $phone : 'a' . (int) $row->id );
		if ( ! isset( $out[ $key ] ) ) {
			$out[ $key ] = array(
				'household_id'   => $hid,
				'people'         => array(),
				'user_ids'       => array(),
				'phones'         => array(),
				'attendance_ids' => array(),
				'event_ids'      => array(),
			);
		}
		$name = (string) ( $row->member_name ?? '' );
		if ( '' !== $name && ! in_array( $name, $out[ $key ]['people'], true ) ) {
			$out[ $key ]['people'][] = $name;
		}
		$uid = (int) ( $row->user_id ?? 0 );
		if ( $uid && ! in_array( $uid, $out[ $key ]['user_ids'], true ) ) {
			$out[ $key ]['user_ids'][] = $uid;
		}
		if ( '' !== $phone && ! in_array( $phone, $out[ $key ]['phones'], true ) ) {
			$out[ $key ]['phones'][] = $phone;
		}
		$out[ $key ]['attendance_ids'][] = (int) $row->id;
		if ( ! in_array( (int) $row->event_id, $out[ $key ]['event_ids'], true ) ) {
			$out[ $key ]['event_ids'][] = (int) $row->event_id;
		}
	}
	return $out;
}

/**
 * Valid, distinct email addresses, compared without case.
 *
 * @param string[] $emails Addresses.
 * @return string[]
 */
function chkm_alert_unique_emails( array $emails ) {
	$out = array();
	foreach ( $emails as $email ) {
		$email = trim( (string) $email );
		if ( '' !== $email && is_email( $email ) && ! isset( $out[ strtolower( $email ) ] ) ) {
			$out[ strtolower( $email ) ] = $email;
		}
	}
	return array_values( $out );
}

/**
 * Distinct phone numbers, compared in E.164 form.
 *
 * @param string[] $phones Numbers.
 * @return string[]
 */
function chkm_alert_unique_phones( array $phones ) {
	$out = array();
	foreach ( $phones as $phone ) {
		$phone = chkm_normalize_phone( (string) $phone );
		if ( strlen( preg_replace( '/\D/', '', $phone ) ) >= 7 && ! isset( $out[ chkm_e164( $phone ) ] ) ) {
			$out[ chkm_e164( $phone ) ] = $phone;
		}
	}
	return array_values( $out );
}

/**
 * The text message: short, with who it is from first.
 *
 * @param string $from    Workspace or organization name.
 * @param string $message The message.
 * @return string
 */
function chkm_alert_text_body( $from, $message ) {
	/* translators: 1: workspace name, 2: the message */
	return sprintf( __( 'URGENT from %1$s: %2$s', 'checkmate-checkin' ), $from, $message );
}

/**
 * A delivery result for a list of attempts: sent when all went, partial when
 * some did, failed when none did, none when there was nothing to try.
 *
 * @param bool[] $results One result per address or number.
 * @return string sent, partial, failed or none.
 */
function chkm_alert_delivery_status( array $results ) {
	if ( ! $results ) {
		return 'none';
	}
	$ok = count( array_filter( $results ) );
	if ( count( $results ) === $ok ) {
		return 'sent';
	}
	return $ok ? 'partial' : 'failed';
}

/**
 * Labels for the delivery statuses.
 *
 * @return array<string, string>
 */
function chkm_alert_status_labels() {
	return array(
		'sent'     => __( 'Sent', 'checkmate-checkin' ),
		'partial'  => __( 'Partly sent', 'checkmate-checkin' ),
		'failed'   => __( 'Failed', 'checkmate-checkin' ),
		'none'     => __( 'No contact', 'checkmate-checkin' ),
		'off'      => __( 'Texts not set up', 'checkmate-checkin' ),
		'nodevice' => __( 'Notifications off', 'checkmate-checkin' ),
		'practice' => __( 'Practice, not sent', 'checkmate-checkin' ),
	);
}

// ---------------------------------------------------------------------------
// Who to reach
// ---------------------------------------------------------------------------

/**
 * Whether the current person may send urgent messages in a workspace. Never
 * from a shared station.
 *
 * @param int $workspace_id Workspace id.
 * @return bool
 */
function chkm_may_send_alerts( $workspace_id ) {
	if ( ! is_user_logged_in() || ( function_exists( 'chkm_acting_station' ) && chkm_acting_station() ) ) {
		return false;
	}
	$ws = chkm_get_workspace( absint( $workspace_id ) );
	return $ws && ! chkm_workspace_is_closed( $ws ) && chkm_can( 'send_alerts', (int) $ws->id );
}

/**
 * Normalize who a message goes to.
 *
 * @param array $args scope (event, room or workspace), event_id, room_id, workspace_id.
 * @return array{scope: string, event: object|null, room: object|null, workspace: object|null, place: string}|WP_Error
 */
function chkm_alert_target( array $args ) {
	$scope = in_array( $args['scope'] ?? '', array( 'event', 'room', 'workspace' ), true ) ? $args['scope'] : 'event';
	$event = ! empty( $args['event_id'] ) ? chkm_get_event( absint( $args['event_id'] ) ) : null;
	$ws    = $event ? chkm_event_workspace( $event ) : ( ! empty( $args['workspace_id'] ) ? chkm_get_workspace( absint( $args['workspace_id'] ) ) : null );
	if ( ! $ws || ( 'workspace' !== $scope && ! $event ) ) {
		return new WP_Error( 'target', __( 'That activity is not open to you here.', 'checkmate-checkin' ) );
	}
	$room = null;
	if ( 'room' === $scope ) {
		$room = chkm_get_room( absint( $args['room_id'] ?? 0 ) );
		if ( ! $room || (int) $room->workspace_id !== (int) $ws->id ) {
			return new WP_Error( 'target', __( 'Choose a room.', 'checkmate-checkin' ) );
		}
	}
	$place = 'workspace' === $scope ? $ws->name : ( $room ? $event->title . ', ' . $room->name : $event->title );
	return array(
		'scope'     => $scope,
		'event'     => 'workspace' === $scope ? null : $event,
		'room'      => $room,
		'workspace' => $ws,
		'place'     => $place,
	);
}

/**
 * Open activities of a workspace, as a list.
 *
 * @param int $workspace_id Workspace id.
 * @return object[]
 */
function chkm_alert_open_events( $workspace_id ) {
	return chkm_get_events(
		array(
			'status'        => 'open',
			'workspace_ids' => array( absint( $workspace_id ) ),
		)
	);
}

/**
 * Check-ins still open for a target.
 *
 * @param array $target From chkm_alert_target().
 * @return object[]
 */
function chkm_alert_open_checkins( array $target ) {
	$events = $target['event'] ? array( $target['event'] ) : chkm_alert_open_events( (int) $target['workspace']->id );
	$rows   = array();
	foreach ( $events as $event ) {
		foreach ( chkm_get_open_checkins( (int) $event->id ) as $row ) {
			if ( $target['room'] && (int) $row->room_id !== (int) $target['room']->id ) {
				continue;
			}
			$rows[] = $row;
		}
	}
	return $rows;
}

/**
 * The families to reach and how: emails, phones and the accounts that see the
 * banner.
 *
 * @param array $target From chkm_alert_target().
 * @return array[] Each: household_id, label, people, emails, phones, user_ids, attendance_ids.
 */
function chkm_alert_recipients( array $target ) {
	$out = array();
	foreach ( chkm_alert_group_checkins( chkm_alert_open_checkins( $target ) ) as $group ) {
		$emails   = array();
		$phones   = $group['phones'];
		$user_ids = $group['user_ids'];
		$label    = '';
		if ( $group['household_id'] ) {
			$home = chkm_get_household( $group['household_id'] );
			if ( $home ) {
				$label    = chkm_household_display_name( $home );
				$emails[] = (string) $home->email;
				$phones[] = (string) $home->phone;
				if ( $home->owner_user_id ) {
					$user_ids[] = (int) $home->owner_user_id;
				}
				foreach ( chkm_get_coparents( (int) $home->id ) as $adult ) {
					$user_ids[] = (int) $adult->user_id;
				}
			}
		}
		$user_ids = array_values( array_unique( array_filter( array_map( 'intval', $user_ids ) ) ) );
		foreach ( $user_ids as $uid ) {
			$user = get_userdata( $uid );
			if ( $user ) {
				$emails[] = (string) $user->user_email;
			}
		}
		$out[] = array(
			'household_id'   => $group['household_id'],
			'label'          => '' !== $label ? $label : implode( ', ', $group['people'] ),
			'people'         => $group['people'],
			'emails'         => chkm_alert_unique_emails( $emails ),
			'phones'         => chkm_alert_unique_phones( $phones ),
			'user_ids'       => $user_ids,
			'attendance_ids' => $group['attendance_ids'],
		);
	}
	return $out;
}

/**
 * Counts for the review step.
 *
 * @param array[] $recipients From chkm_alert_recipients().
 * @return array{families: int, people: int, emails: int, phones: int, devices: int, unreachable: int}
 */
function chkm_alert_summary( array $recipients ) {
	$texts = chkm_can_send_texts();
	$sum   = array(
		'families'    => count( $recipients ),
		'people'      => 0,
		'emails'      => 0,
		'phones'      => 0,
		'devices'     => 0,
		'unreachable' => 0,
	);
	foreach ( $recipients as $r ) {
		$sum['people']  += count( $r['people'] );
		$sum['emails']  += count( $r['emails'] );
		$sum['phones']  += $texts ? count( $r['phones'] ) : 0;
		$sum['devices'] += chkm_alert_push_devices( $r['user_ids'] );
		if ( ! $r['emails'] && ( ! $texts || ! $r['phones'] ) && ! $r['user_ids'] ) {
			++$sum['unreachable'];
		}
	}
	return $sum;
}

// ---------------------------------------------------------------------------
// Sending
// ---------------------------------------------------------------------------

/**
 * How many phones or browsers of a family have app notifications on.
 *
 * @param int[] $user_ids The family's accounts.
 * @return int
 */
function chkm_alert_push_devices( array $user_ids ) {
	if ( ! chkm_push_ready() ) {
		return 0;
	}
	$n = 0;
	foreach ( array_unique( array_map( 'absint', $user_ids ) ) as $uid ) {
		$n += count( chkm_push_devices( $uid ) );
	}
	return $n;
}

/**
 * A family's notification result.
 *
 * @param int $devices Devices that had notifications on.
 * @param int $sent    Devices the push service took it for.
 * @return string sent, partial, failed or nodevice.
 */
function chkm_alert_push_status( $devices, $sent ) {
	if ( ! $devices ) {
		return 'nodevice';
	}
	if ( $sent >= $devices ) {
		return 'sent';
	}
	return $sent ? 'partial' : 'failed';
}

/**
 * Whether a send in this workspace is practice only.
 *
 * @param int $workspace_id Workspace id.
 * @return bool
 */
function chkm_alert_is_practice( $workspace_id ) {
	$practice = function_exists( 'chkm_is_practice_workspace' ) && chkm_is_practice_workspace( absint( $workspace_id ) );
	/**
	 * Filters whether an urgent message is only recorded, not sent (practice).
	 *
	 * @param bool $dry_run      True to send nothing.
	 * @param int  $workspace_id The workspace it is sent in.
	 */
	return (bool) apply_filters( 'chkm_alert_dry_run', $practice, absint( $workspace_id ) );
}

/**
 * Send an urgent message now and record it.
 *
 * @param array  $target  From chkm_alert_target().
 * @param string $message The message (cleaned).
 * @param string $template Template key it started from.
 * @return int|WP_Error The alert's id.
 */
function chkm_send_alert( array $target, $message, $template = 'custom' ) {
	global $wpdb;
	$message = chkm_alert_clean_message( $message );
	if ( '' === $message ) {
		return new WP_Error( 'empty', __( 'Write a message first.', 'checkmate-checkin' ) );
	}
	$ws         = $target['workspace'];
	$recipients = chkm_alert_recipients( $target );
	if ( ! $recipients ) {
		return new WP_Error( 'nobody', __( 'Nobody is checked in there right now.', 'checkmate-checkin' ) );
	}
	$practice = chkm_alert_is_practice( (int) $ws->id );
	$texts    = chkm_can_send_texts();
	$now      = current_time( 'mysql', true );
	$wpdb->insert(
		chkm_table( 'alerts' ),
		array(
			'workspace_id' => (int) $ws->id,
			'event_id'     => $target['event'] ? (int) $target['event']->id : 0,
			'room_id'      => $target['room'] ? (int) $target['room']->id : null,
			'scope'        => $target['scope'],
			'place'        => mb_substr( $target['place'], 0, 191 ),
			'template'     => array_key_exists( $template, chkm_alert_templates() ) ? $template : 'custom',
			'message'      => $message,
			'sent_by'      => get_current_user_id(),
			'practice'     => $practice ? 1 : 0,
			'families'     => count( $recipients ),
			'created_at'   => $now,
			'expires_at'   => gmdate( 'Y-m-d H:i:s', time() + CHKM_ALERT_BANNER_SECONDS ),
		)
	);
	$alert_id = (int) $wpdb->insert_id;
	if ( ! $alert_id ) {
		return new WP_Error( 'db', __( 'The message could not be saved. Please try again.', 'checkmate-checkin' ) );
	}

	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- may be disabled on the host.
	}
	$org_id  = chkm_branding_org_id( $target['event'], (int) $ws->id );
	$sender  = wp_get_current_user();
	$subject = sprintf( /* translators: %s: workspace name */ __( 'Urgent message from %s', 'checkmate-checkin' ), $ws->name );
	$tz      = chkm_site_timezone();
	$time    = wp_date( get_option( 'time_format' ), time(), $tz );
	$sms     = chkm_alert_text_body( $ws->name, $message );
	$totals  = array(
		'emails' => 0,
		'texts'  => 0,
		'pushes' => 0,
		'failed' => 0,
	);
	foreach ( $recipients as $r ) {
		$email_results = array();
		$text_results  = array();
		$devices       = chkm_alert_push_devices( $r['user_ids'] );
		$pushed        = 0;
		// Kept in the family's conversation; its link lets them reply in the app.
		$conversation = chkm_conversation_note_urgent( $message, (array) ( $r['attendance_ids'] ?? array() ) );
		$link         = $conversation ? chkm_conversation_url( $conversation ) : chkm_app_url();
		$reply        = $conversation ? chkm_conversation_reply_line( $link ) : $link;
		if ( ! $practice ) {
			// Urgent: a notification AND an email AND a text, whatever arrived first.
			foreach ( array_unique( array_map( 'absint', $r['user_ids'] ) ) as $uid ) {
				$pushed += chkm_push_to_user(
					$uid,
					array(
						'title' => $subject,
						'body'  => $message,
						'url'   => $link,
						'tag'   => 'chkm-alert-' . $alert_id,
					),
					array(
						'urgent' => true,
						'ttl'    => CHKM_ALERT_BANNER_SECONDS,
					)
				);
			}
			/* translators: 1: names of the people checked in, 2: place */
			$why = sprintf( __( 'You get this because %1$s is checked in at %2$s.', 'checkmate-checkin' ), implode( ', ', $r['people'] ), $target['place'] );
			/* translators: 1: sender's name, 2: time */
			$by   = sprintf( __( 'Sent by %1$s at %2$s.', 'checkmate-checkin' ), $sender->display_name, $time );
			$body = $message . "\n\n" . $why . "\n\n" . $by . "\n\n" . $reply;
			foreach ( $r['emails'] as $email ) {
				$email_results[] = chkm_mail( $email, $subject, $body, array( 'X-Priority: 1 (Highest)', 'Importance: High' ), array(), $org_id );
			}
			if ( $texts ) {
				foreach ( $r['phones'] as $phone ) {
					$text_results[] = chkm_send_text( $phone, $sms . ( $conversation ? ' ' . $reply : '' ) );
				}
			}
		}
		$email_status      = $practice ? 'practice' : chkm_alert_delivery_status( $email_results );
		$text_status       = $practice ? 'practice' : ( $texts ? chkm_alert_delivery_status( $text_results ) : ( $r['phones'] ? 'off' : 'none' ) );
		$push_status       = $practice ? 'practice' : chkm_alert_push_status( $devices, $pushed );
		$totals['pushes'] += $pushed;
		$totals['emails'] += count( array_filter( $email_results ) );
		$totals['texts']  += count( array_filter( $text_results ) );
		$totals['failed'] += count( $email_results ) - count( array_filter( $email_results ) ) + count( $text_results ) - count( array_filter( $text_results ) );
		$wpdb->insert(
			chkm_table( 'alert_recipients' ),
			array(
				'alert_id'     => $alert_id,
				'household_id' => $r['household_id'] ? $r['household_id'] : null,
				'label'        => mb_substr( $r['label'], 0, 191 ),
				'people'       => mb_substr( implode( ', ', $r['people'] ), 0, 255 ),
				'user_ids'     => $r['user_ids'] ? ',' . implode( ',', $r['user_ids'] ) . ',' : '',
				'emails'       => count( $r['emails'] ),
				'phones'       => count( $r['phones'] ),
				'email_status' => $email_status,
				'text_status'  => $text_status,
				'push_status'  => $push_status,
				'push_devices' => $devices,
			)
		);
	}
	$wpdb->update(
		chkm_table( 'alerts' ),
		array(
			'emails_sent' => $totals['emails'],
			'texts_sent'  => $totals['texts'],
			'pushes_sent' => $totals['pushes'],
			'failed'      => $totals['failed'],
		),
		array( 'id' => $alert_id )
	);
	chkm_log(
		$practice ? 'alert_practice' : 'alert_sent',
		(int) $ws->id,
		'alert',
		$alert_id,
		array(
			'place'    => $target['place'],
			'template' => $template,
			'families' => count( $recipients ),
			'emails'   => $totals['emails'],
			'texts'    => $totals['texts'],
			'pushes'   => $totals['pushes'],
			'failed'   => $totals['failed'],
		)
	);
	/**
	 * After an urgent message was sent (or recorded as practice).
	 *
	 * @param int   $alert_id   The alert's id.
	 * @param array $target     Who it went to.
	 * @param array $recipients The families.
	 */
	do_action( 'chkm_alert_sent', $alert_id, $target, $recipients );
	return $alert_id;
}

// ---------------------------------------------------------------------------
// Reading
// ---------------------------------------------------------------------------

/**
 * One alert with its sender's name.
 *
 * @param int $id Alert id.
 * @return object|null
 */
function chkm_get_alert( $id ) {
	global $wpdb;
	$table = chkm_table( 'alerts' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table() and $wpdb.
	return $wpdb->get_row( $wpdb->prepare( "SELECT a.*, u.display_name AS sender_name FROM {$table} a LEFT JOIN {$wpdb->users} u ON u.ID = a.sent_by WHERE a.id = %d", absint( $id ) ) );
}

/**
 * An alert's families, in the order they were sent to.
 *
 * @param int $alert_id Alert id.
 * @return object[]
 */
function chkm_get_alert_recipients( $alert_id ) {
	global $wpdb;
	$table = chkm_table( 'alert_recipients' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE alert_id = %d ORDER BY id ASC", absint( $alert_id ) ) );
}

/**
 * Recent alerts of some workspaces, newest first.
 *
 * @param int[] $workspace_ids Workspace ids.
 * @param int   $limit         Most rows.
 * @return object[]
 */
function chkm_get_recent_alerts( array $workspace_ids, $limit = 10 ) {
	global $wpdb;
	$ids = array_filter( array_map( 'absint', $workspace_ids ) );
	if ( ! $ids ) {
		return array();
	}
	$table  = chkm_table( 'alerts' );
	$args   = array_values( $ids );
	$args[] = max( 1, min( 100, absint( $limit ) ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table() and $wpdb.
	$sql = $wpdb->prepare( "SELECT a.*, u.display_name AS sender_name FROM {$table} a LEFT JOIN {$wpdb->users} u ON u.ID = a.sent_by WHERE a.workspace_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY a.id DESC LIMIT %d', $args );
	return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
}

/**
 * Messages a person has not dismissed yet, newest first: those sent to a
 * family they keep or checked someone in for, in the last 12 hours.
 *
 * @param int $user_id User id.
 * @return object[] Recipient rows with message, place, practice, created_at and the workspace name.
 */
function chkm_active_alerts_for_user( $user_id ) {
	global $wpdb;
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return array();
	}
	$household_ids = array();
	foreach ( chkm_get_households_for_user( $user_id ) as $home ) {
		if ( $home->is_owner ) {
			$household_ids[] = (int) $home->id;
		}
	}
	$alerts = chkm_table( 'alerts' );
	$recips = chkm_table( 'alert_recipients' );
	$spaces = chkm_table( 'workspaces' );
	$where  = $wpdb->prepare( 'r.user_ids LIKE %s', '%,' . $user_id . ',%' );
	if ( $household_ids ) {
		$where = '(' . $where . ' OR r.household_id IN (' . implode( ',', $household_ids ) . '))';
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table(); $where from prepare() and integers.
	$sql = $wpdb->prepare( "SELECT r.*, a.message, a.place, a.practice, a.created_at, w.name AS workspace_name FROM {$recips} r JOIN {$alerts} a ON a.id = r.alert_id LEFT JOIN {$spaces} w ON w.id = a.workspace_id WHERE {$where} AND r.seen_at IS NULL AND a.expires_at > %s ORDER BY a.id DESC LIMIT 5", current_time( 'mysql', true ) );
	return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
}

/**
 * Mark a message seen for a person's family, if it was sent to them.
 *
 * @param int $recipient_id alert_recipients id.
 * @param int $user_id      User id.
 * @return bool
 */
function chkm_mark_alert_seen( $recipient_id, $user_id ) {
	global $wpdb;
	foreach ( chkm_active_alerts_for_user( $user_id ) as $row ) {
		if ( absint( $recipient_id ) === (int) $row->id ) {
			return (bool) $wpdb->update(
				chkm_table( 'alert_recipients' ),
				array(
					'seen_at' => current_time( 'mysql', true ),
					'seen_by' => absint( $user_id ),
				),
				array( 'id' => (int) $row->id )
			);
		}
	}
	return false;
}

/**
 * Give send_alerts to every existing role that may message people, once, so
 * workspaces made before it existed keep working the same.
 */
function chkm_grant_send_alerts_to_messengers() {
	global $wpdb;
	if ( get_option( 'chkm_send_alerts_granted' ) ) {
		return;
	}
	$table = chkm_table( 'workspace_roles' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	foreach ( (array) $wpdb->get_results( "SELECT id, permissions FROM {$table}" ) as $row ) {
		$perms = json_decode( (string) $row->permissions, true );
		$perms = is_array( $perms ) ? $perms : array();
		if ( in_array( 'message_people', $perms, true ) && ! in_array( 'send_alerts', $perms, true ) ) {
			$perms[] = 'send_alerts';
			$wpdb->update( $table, array( 'permissions' => wp_json_encode( chkm_sanitize_permissions( $perms ) ) ), array( 'id' => (int) $row->id ) );
		}
	}
	update_option( 'chkm_send_alerts_granted', 1, false );
	chkm_reset_permission_cache();
}

// ---------------------------------------------------------------------------
// Form handler
// ---------------------------------------------------------------------------

add_action( 'admin_post_chkm_alert', 'chkm_handle_alert' );
/** Review, send, or dismiss an urgent message. */
function chkm_handle_alert() {
	$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked below.
	$op   = sanitize_key( (string) ( $post['op'] ?? '' ) );
	check_admin_referer( 'chkm_alert' );
	$uid = get_current_user_id();
	if ( ! $uid ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}

	if ( 'seen' === $op ) {
		chkm_mark_alert_seen( absint( $post['recipient'] ?? 0 ), $uid );
		$back = isset( $post['back'] ) ? esc_url_raw( (string) $post['back'] ) : chkm_app_url();
		wp_safe_redirect( $back ? $back : chkm_app_url() );
		exit;
	}

	if ( 'review' === $op ) {
		$who = (string) ( $post['who'] ?? '' );
		if ( 0 === strpos( $who, 'room:' ) ) {
			$post['scope']   = 'room';
			$post['room_id'] = absint( substr( $who, 5 ) );
		} elseif ( in_array( $who, array( 'event', 'workspace' ), true ) ) {
			$post['scope'] = $who;
		}
		$target = chkm_alert_target( $post );
		if ( is_wp_error( $target ) || ! chkm_may_send_alerts( (int) $target['workspace']->id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
		}
		$templates = chkm_alert_templates();
		$template  = sanitize_key( (string) ( $post['template'] ?? 'custom' ) );
		$template  = isset( $templates[ $template ] ) ? $template : 'custom';
		$message   = chkm_alert_clean_message( (string) ( $post['message'] ?? '' ) );
		if ( '' === $message && 'custom' !== $template ) {
			$message = chkm_alert_fill( $templates[ $template ]['text'], $target['place'] );
		}
		$back = array(
			's'     => 'alert',
			'scope' => $target['scope'],
		);
		if ( $target['event'] ) {
			$back['event'] = (int) $target['event']->id;
		} else {
			$back['ws'] = (int) $target['workspace']->id;
		}
		if ( $target['room'] ) {
			$back['room'] = (int) $target['room']->id;
		}
		if ( '' === $message ) {
			wp_safe_redirect( chkm_app_url( array_merge( $back, array( 'm' => 'alert_empty' ) ) ) );
			exit;
		}
		$token = strtolower( chkm_random_string( 20, 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789' ) );
		set_transient(
			'chkm_alert_' . $uid . '_' . $token,
			array(
				'scope'        => $target['scope'],
				'event_id'     => $target['event'] ? (int) $target['event']->id : 0,
				'room_id'      => $target['room'] ? (int) $target['room']->id : 0,
				'workspace_id' => (int) $target['workspace']->id,
				'template'     => $template,
				'message'      => $message,
			),
			30 * MINUTE_IN_SECONDS
		);
		wp_safe_redirect(
			chkm_app_url(
				array(
					's'      => 'alert',
					'review' => $token,
				)
			)
		);
		exit;
	}

	if ( 'send' === $op ) {
		$token = sanitize_key( (string) ( $post['review'] ?? '' ) );
		$draft = '' !== $token ? get_transient( 'chkm_alert_' . $uid . '_' . $token ) : false;
		if ( ! is_array( $draft ) ) {
			// Sent already (a second tap), or too old.
			wp_safe_redirect(
				chkm_app_url(
					array(
						's' => 'alert',
						'm' => 'alert_gone',
					)
				)
			);
			exit;
		}
		delete_transient( 'chkm_alert_' . $uid . '_' . $token );
		$target = chkm_alert_target( $draft );
		if ( is_wp_error( $target ) || ! chkm_may_send_alerts( (int) $target['workspace']->id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
		}
		$id = chkm_send_alert( $target, $draft['message'], $draft['template'] );
		if ( is_wp_error( $id ) ) {
			wp_safe_redirect(
				chkm_app_url(
					array(
						's' => 'alert',
						'm' => 'alert_' . $id->get_error_code(),
					)
				)
			);
			exit;
		}
		wp_safe_redirect(
			chkm_app_url(
				array(
					's'  => 'alert',
					'id' => $id,
					'm'  => 'alert_sent',
				)
			)
		);
		exit;
	}
	wp_safe_redirect( chkm_app_url() );
	exit;
}

/**
 * Messages the alert screens show after a redirect.
 *
 * @return array<string, array{0: bool, 1: string}>
 */
function chkm_alert_messages() {
	return array(
		'alert_sent'   => array( true, __( 'Sent. Here is what happened for each family.', 'checkmate-checkin' ) ),
		'alert_empty'  => array( false, __( 'Write a message first.', 'checkmate-checkin' ) ),
		'alert_gone'   => array( false, __( 'That message was already sent or is too old. Check the list below before you send again.', 'checkmate-checkin' ) ),
		'alert_nobody' => array( false, __( 'Nobody is checked in there right now.', 'checkmate-checkin' ) ),
		'alert_db'     => array( false, __( 'The message could not be saved. Please try again.', 'checkmate-checkin' ) ),
		'alert_target' => array( false, __( 'That activity is not open to you here.', 'checkmate-checkin' ) ),
	);
}
