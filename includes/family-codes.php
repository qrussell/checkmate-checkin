<?php
/**
 * Family code refresh: a site can give every family a new family code
 * (households.household_code, shown on My pass) every week, or after each
 * session of the activities the family takes part in. Off ("never") unless
 * an administrator turns it on under CheckMate → Settings.
 *
 * A code only changes when it can't get in anyone's way:
 * - nobody in the family is checked in anywhere, and
 * - none of the family's activities has a session today. That keeps the
 *   check-in list a station downloaded for today's session (it holds the
 *   codes, hashed) and the pickup at the end of the session working.
 *
 * The app's My pass always shows the current code. A printed or saved copy
 * of an old pass stops working. When "Email families their new code" is on,
 * each family is emailed the new code; after a move to a new site
 * (includes/transfer.php) every family is emailed, whatever the setting.
 * Emails go out in small batches from a background task.
 *
 * The functions down to chkm_code_refresh_due() hold no WordPress state, so
 * they can be unit tested.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding families waiting for a "your new code" email. */
define( 'CHKM_CODE_EMAIL_QUEUE', 'chkm_code_email_queue' );

/** Emails sent per run of the background task. */
define( 'CHKM_CODE_EMAIL_BATCH', 40 );

/** Families refreshed per run of the hourly task. */
define( 'CHKM_CODE_REFRESH_BATCH', 200 );

/**
 * The refresh choices.
 *
 * @return array<string,string>
 */
function chkm_code_refresh_modes() {
	return array(
		'never'    => __( 'Never (families keep their code)', 'checkmate-checkin' ),
		'weekly'   => __( 'Every week', 'checkmate-checkin' ),
		'activity' => __( 'After each session of their activities', 'checkmate-checkin' ),
	);
}

/**
 * Whether a family's code is due for a new one.
 *
 * @param string   $mode         never, weekly or activity.
 * @param int      $changed      Unix time the code last changed.
 * @param int      $now          Unix time now.
 * @param int|null $last_session Unix time of the latest session of one of the
 *                               family's activities (its check-ins), or null.
 * @param bool     $busy         Someone is checked in, or an activity meets today.
 * @return bool
 */
function chkm_code_refresh_due( $mode, $changed, $now, $last_session, $busy ) {
	if ( $busy ) {
		return false;
	}
	if ( 'weekly' === $mode ) {
		// An hour's slack so the hourly task doesn't drift a little later each week.
		return $now - $changed >= WEEK_IN_SECONDS - HOUR_IN_SECONDS;
	}
	if ( 'activity' === $mode ) {
		return null !== $last_session && $last_session > $changed;
	}
	return false;
}

/**
 * The saved refresh settings.
 *
 * @return array{mode:string,email:bool}
 */
function chkm_code_refresh_settings() {
	$s    = chkm_get_settings();
	$mode = (string) ( $s['code_refresh'] ?? 'never' );
	return array(
		'mode'  => isset( chkm_code_refresh_modes()[ $mode ] ) ? $mode : 'never',
		'email' => ! empty( $s['code_refresh_email'] ),
	);
}

/**
 * Whether an activity has a session today, for the "don't change codes on a
 * session day" rule. A weekly activity: its weekday. A one-off activity:
 * from its start date to its end date (or just its start date).
 *
 * @param object $event Event row.
 * @param int    $now   Unix time.
 * @return bool
 */
function chkm_code_refresh_event_today( $event, $now ) {
	if ( 'open' !== $event->status || empty( $event->checkin_enabled ) ) {
		return false;
	}
	if ( ! empty( $event->repeat_weekly ) ) {
		return chkm_event_meets_today( $event, $now );
	}
	if ( empty( $event->starts_at ) ) {
		return true; // Open with no date: check-in can happen any day.
	}
	$tz    = chkm_site_timezone();
	$today = wp_date( 'Y-m-d', $now, $tz );
	$start = wp_date( 'Y-m-d', strtotime( $event->starts_at . ' UTC' ), $tz );
	$end   = empty( $event->ends_at ) ? $start : wp_date( 'Y-m-d', strtotime( $event->ends_at . ' UTC' ), $tz );
	return $today >= $start && $today <= $end;
}

/**
 * Workspaces with an activity session today.
 *
 * @param int $now Unix time.
 * @return int[]
 */
function chkm_code_refresh_busy_workspaces( $now ) {
	$busy = array();
	foreach ( chkm_get_events( array( 'status' => 'open' ) ) as $event ) {
		if ( chkm_code_refresh_event_today( $event, $now ) ) {
			$busy[] = (int) $event->workspace_id;
		}
	}
	return array_values( array_unique( $busy ) );
}

add_action( 'init', 'chkm_schedule_code_refresh' );
/** Make sure the hourly refresh task is scheduled while refresh is on. */
function chkm_schedule_code_refresh() {
	$on = 'never' !== chkm_code_refresh_settings()['mode'];
	if ( $on && ! wp_next_scheduled( 'chkm_code_refresh' ) ) {
		wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'hourly', 'chkm_code_refresh' );
	} elseif ( ! $on && wp_next_scheduled( 'chkm_code_refresh' ) ) {
		wp_clear_scheduled_hook( 'chkm_code_refresh' );
	}
}

add_action( 'chkm_code_refresh', 'chkm_run_code_refresh' );
/**
 * Give new codes to the families that are due.
 *
 * @param int|null $now Unix time; now when null.
 * @return int[] Households that got a new code.
 */
function chkm_run_code_refresh( $now = null ) {
	global $wpdb;
	$now      = null === $now ? time() : (int) $now;
	$settings = chkm_code_refresh_settings();
	if ( 'never' === $settings['mode'] ) {
		return array();
	}
	$hh    = chkm_table( 'households' );
	$links = chkm_table( 'household_workspaces' );
	$att   = chkm_table( 'attendance' );
	$busy  = chkm_code_refresh_busy_workspaces( $now );

	// Families with someone checked in (and not out) in the last day.
	$since = gmdate( 'Y-m-d H:i:s', $now - DAY_IN_SECONDS );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table names from chkm_table().
	$here = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT a.household_id FROM {$att} a LEFT JOIN {$att} o ON o.checkin_id = a.id AND o.action = 'check_out' WHERE a.action = 'check_in' AND o.id IS NULL AND a.household_id IS NOT NULL AND a.created_at >= %s", $since ) ) );

	// Oldest codes first, so a big site catches up over a few runs.
	$cutoff = 'weekly' === $settings['mode'] ? gmdate( 'Y-m-d H:i:s', $now - WEEK_IN_SECONDS + HOUR_IN_SECONDS ) : gmdate( 'Y-m-d H:i:s', $now );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table names from chkm_table().
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, UNIX_TIMESTAMP(COALESCE(code_changed_at, created_at)) AS changed FROM {$hh} WHERE practice_ws = 0 AND COALESCE(code_changed_at, created_at) <= %s ORDER BY COALESCE(code_changed_at, created_at) ASC LIMIT %d", $cutoff, CHKM_CODE_REFRESH_BATCH * 5 ) );

	$done = array();
	foreach ( $rows as $row ) {
		if ( count( $done ) >= CHKM_CODE_REFRESH_BATCH ) {
			break;
		}
		$id = (int) $row->id;
		// The family's workspaces: joined, or checked in to in the last year.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table names from chkm_table().
		$ws        = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT workspace_id FROM {$links} WHERE household_id = %d UNION SELECT DISTINCT workspace_id FROM {$att} WHERE household_id = %d AND created_at >= %s", $id, $id, gmdate( 'Y-m-d H:i:s', $now - YEAR_IN_SECONDS ) ) ) );
		$is_busy   = in_array( $id, $here, true ) || (bool) array_intersect( $ws, $busy );
		$last_seen = null;
		if ( 'activity' === $settings['mode'] && $ws && ! $is_busy ) {
			$in = implode( ',', array_map( 'absint', $ws ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table names from chkm_table(); ids are integers.
			$last      = $wpdb->get_var( "SELECT UNIX_TIMESTAMP(MAX(created_at)) FROM {$att} WHERE workspace_id IN ({$in})" );
			$last_seen = null === $last ? null : (int) $last;
		}
		if ( ! chkm_code_refresh_due( $settings['mode'], (int) $row->changed, $now, $last_seen, $is_busy ) ) {
			continue;
		}
		if ( chkm_regenerate_household_code( $id ) ) {
			$done[] = $id;
		}
	}
	if ( $done ) {
		chkm_log(
			'family_codes_refreshed',
			null,
			'household',
			0,
			array(
				'mode'  => $settings['mode'],
				'count' => count( $done ),
			)
		);
		if ( $settings['email'] ) {
			chkm_queue_code_emails( $done, 'refresh' );
		}
	}
	return $done;
}

/**
 * Queue "your family code changed" emails, sent in batches in the background.
 *
 * @param int[]  $household_ids Families.
 * @param string $reason        refresh or import (changes the wording).
 */
function chkm_queue_code_emails( array $household_ids, $reason ) {
	$queue = get_option( CHKM_CODE_EMAIL_QUEUE, array() );
	$queue = is_array( $queue ) ? $queue : array();
	foreach ( $household_ids as $id ) {
		$queue[ (int) $id ] = in_array( $reason, array( 'import', 'lost' ), true ) ? $reason : 'refresh';
	}
	update_option( CHKM_CODE_EMAIL_QUEUE, $queue, false );
	if ( ! wp_next_scheduled( 'chkm_send_code_emails' ) ) {
		wp_schedule_single_event( time() + 30, 'chkm_send_code_emails' );
	}
}

/**
 * Where a family's code email goes: the family's email, its owner and its
 * co-parents with accounts.
 *
 * @param object $household Household row.
 * @return string[]
 */
function chkm_code_email_recipients( $household ) {
	global $wpdb;
	$to = array();
	if ( is_email( $household->email ) ) {
		$to[] = strtolower( $household->email );
	}
	$users = array();
	if ( ! empty( $household->owner_user_id ) ) {
		$users[] = (int) $household->owner_user_id;
	}
	$adults = chkm_table( 'authorized_adults' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table name from chkm_table().
	$users = array_merge( $users, array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$adults} WHERE household_id = %d AND co_parent = 1 AND blocked = 0 AND user_id IS NOT NULL", (int) $household->id ) ) ) );
	foreach ( array_unique( $users ) as $uid ) {
		$u = get_userdata( $uid );
		if ( $u && is_email( $u->user_email ) ) {
			$to[] = strtolower( $u->user_email );
		}
	}
	return array_values( array_unique( $to ) );
}

/**
 * Email one family its current code.
 *
 * @param int      $household_id Family.
 * @param string   $reason       refresh, import, family (a parent made a new
 *                               code) or admin (an admin did).
 * @param string[] $skip         Addresses not to email, such as the person
 *                               who made the change.
 * @return bool Sent to at least one address.
 */
function chkm_send_code_email( $household_id, $reason, array $skip = array() ) {
	$household = chkm_get_household( $household_id );
	if ( ! $household || ! empty( $household->practice_ws ) ) {
		return false;
	}
	$skip = array_map( 'strtolower', $skip );
	$to   = array_values( array_diff( chkm_code_email_recipients( $household ), $skip ) );
	if ( ! $to ) {
		return false;
	}
	$org  = chkm_organization_name();
	$name = '' !== (string) $household->household_name ? $household->household_name : __( 'your family', 'checkmate-checkin' );
	if ( 'import' === $reason ) {
		/* translators: %s: organization name */
		$subject = sprintf( __( '%s has moved check-in to a new website', 'checkmate-checkin' ), $org );
		/* translators: %s: organization name */
		$intro = sprintf( __( '%s now checks people in on a new website. Your family has a new family code there, and the old one no longer works.', 'checkmate-checkin' ), $org );
	} elseif ( 'lost' === $reason ) {
		/* translators: %s: organization name */
		$subject = sprintf( __( 'Your family code for %s has changed', 'checkmate-checkin' ), $org );
		/* translators: %s: organization name */
		$intro = sprintf( __( 'A device %s uses for check-in was lost, so to be safe every family on its check-in list has a new family code. The old code no longer works.', 'checkmate-checkin' ), $org );
	} elseif ( 'family' === $reason || 'admin' === $reason ) {
		/* translators: %s: organization name */
		$subject = sprintf( __( 'Your family code for %s has changed', 'checkmate-checkin' ), $org );
		$who     = wp_get_current_user();
		if ( 'family' === $reason && $who->exists() ) {
			/* translators: %s: name of the parent who made the new code */
			$intro = sprintf( __( '%s made a new family code for your family. The old code no longer works.', 'checkmate-checkin' ), $who->display_name );
		} else {
			/* translators: %s: organization name */
			$intro = sprintf( __( 'An organizer at %s made a new family code for your family. The old code no longer works.', 'checkmate-checkin' ), $org );
		}
	} else {
		/* translators: %s: organization name */
		$subject = sprintf( __( 'Your new family code for %s', 'checkmate-checkin' ), $org );
		/* translators: %s: organization name */
		$intro = sprintf( __( '%s gives families a new family code from time to time, to keep check-in safe. The old code no longer works.', 'checkmate-checkin' ), $org );
	}
	$lines = array(
		$intro,
		/* translators: 1: family name, 2: family code */
		sprintf( __( 'New family code for %1$s: %2$s', 'checkmate-checkin' ), $name, $household->household_code ),
		__( 'Open the app to see your current code and pass under My pass:', 'checkmate-checkin' ) . "\n" . chkm_app_url( array( 's' => 'pass' ) ),
		__( 'If you printed your pass or saved a picture of it, the old one will not work at check-in. Print or save the new one.', 'checkmate-checkin' ),
	);
	if ( 'import' === $reason ) {
		$lines[] = __( 'To sign in on the new website, use your email address: we will email you a code, or you can continue with Google. Your old password does not move over. If you added the app to your home screen, add it again from the link above.', 'checkmate-checkin' );
	}
	return chkm_mail( $to, $subject, implode( "\n\n", $lines ) );
}

/**
 * A person made a new family code by hand: log it and tell the family's other
 * parents. The person who made it is not emailed: they see the new code.
 *
 * @param int    $household_id Family.
 * @param string $by           family (a parent, from My household) or admin (wp-admin People).
 * @return bool Emailed at least one address.
 */
function chkm_family_code_changed( $household_id, $by ) {
	$by = 'admin' === $by ? 'admin' : 'family';
	chkm_log( 'family_code_changed', null, 'household', (int) $household_id, array( 'by' => $by ) );
	$me = wp_get_current_user();
	return chkm_send_code_email( (int) $household_id, $by, $me->exists() ? array( $me->user_email ) : array() );
}

/**
 * A family's code changes made by hand, newest first.
 *
 * @param int $household_id Family.
 * @param int $limit        Most rows.
 * @return object[] Log rows with the acting user's display_name.
 */
function chkm_family_code_history( $household_id, $limit = 5 ) {
	global $wpdb;
	$table = chkm_table( 'audit_log' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table() and $wpdb.
	$sql = $wpdb->prepare( "SELECT l.*, u.display_name FROM {$table} l LEFT JOIN {$wpdb->users} u ON u.ID = l.user_id WHERE l.action = 'family_code_changed' AND l.object_type = 'household' AND l.object_id = %d ORDER BY l.id DESC LIMIT %d", absint( $household_id ), max( 1, min( 50, absint( $limit ) ) ) );
	return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- prepared above.
}

add_action( 'chkm_send_code_emails', 'chkm_send_queued_code_emails' );
/**
 * Send the next batch of queued code emails; schedule another run if more wait.
 *
 * @return int How many families were emailed.
 */
function chkm_send_queued_code_emails() {
	$queue = get_option( CHKM_CODE_EMAIL_QUEUE, array() );
	$queue = is_array( $queue ) ? $queue : array();
	$batch = array_slice( $queue, 0, CHKM_CODE_EMAIL_BATCH, true );
	$sent  = 0;
	foreach ( $batch as $id => $reason ) {
		unset( $queue[ $id ] );
		// Save first, so a failure part way never emails a family twice.
		update_option( CHKM_CODE_EMAIL_QUEUE, $queue, false );
		if ( chkm_send_code_email( (int) $id, (string) $reason ) ) {
			++$sent;
		}
	}
	if ( $queue ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'chkm_send_code_emails' );
	} else {
		delete_option( CHKM_CODE_EMAIL_QUEUE );
	}
	return $sent;
}

/**
 * How many families still wait for a code email.
 *
 * @return int
 */
function chkm_code_emails_waiting() {
	$queue = get_option( CHKM_CODE_EMAIL_QUEUE, array() );
	return is_array( $queue ) ? count( $queue ) : 0;
}
