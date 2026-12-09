<?php
/**
 * Reminders before registered activities: every confirmed registration gets
 * one message, by email or (when that is how they asked to be contacted and
 * texts are set up) by text, a set time before the activity starts. A weekly
 * activity sends one before each week's session. An hourly task sends them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How long before an activity its reminder goes out, in hours; 0 is off. */
function chkm_reminder_choices() {
	return array(
		0   => __( 'No reminder', 'checkmate-checkin' ),
		2   => __( '2 hours before', 'checkmate-checkin' ),
		24  => __( '1 day before', 'checkmate-checkin' ),
		48  => __( '2 days before', 'checkmate-checkin' ),
		168 => __( '1 week before', 'checkmate-checkin' ),
	);
}

/**
 * The session a reminder is due for now: the next start of the activity (its
 * date, or this week's for a weekly one) when it is no more than the
 * reminder's hours away and has not begun.
 *
 * @param object        $event Event row (starts_at in UTC, repeat_weekly, reminder_hours).
 * @param int           $now   Unix time.
 * @param \DateTimeZone $tz    Site time zone.
 * @return array{date: string, start: int}|null The session's local date and start time, or null.
 */
function chkm_reminder_due( $event, $now, \DateTimeZone $tz ) {
	$hours = (int) ( $event->reminder_hours ?? 0 );
	if ( $hours <= 0 || empty( $event->starts_at ) ) {
		return null;
	}
	$first = new \DateTimeImmutable( $event->starts_at, new \DateTimeZone( 'UTC' ) );
	$first = $first->setTimezone( $tz );
	$start = $first;
	if ( ! empty( $event->repeat_weekly ) && $first->getTimestamp() <= $now ) {
		// This week's session: same weekday and clock time, the next one not yet begun.
		$local = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $tz );
		$start = $local->setTime( (int) $first->format( 'H' ), (int) $first->format( 'i' ) );
		while ( $start->format( 'N' ) !== $first->format( 'N' ) || $start->getTimestamp() <= $now ) {
			$start = $start->modify( '+1 day' )->setTime( (int) $first->format( 'H' ), (int) $first->format( 'i' ) );
		}
	}
	$at = $start->getTimestamp();
	if ( $at <= $now || $at - $now > $hours * 3600 ) {
		return null;
	}
	return array(
		'date'  => $start->format( 'Y-m-d' ),
		'start' => $at,
	);
}

add_action( 'init', 'chkm_schedule_registration_reminders' );
/** Make sure the hourly reminder task is scheduled. */
function chkm_schedule_registration_reminders() {
	if ( ! wp_next_scheduled( 'chkm_registration_reminders' ) ) {
		wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', 'chkm_registration_reminders' );
	}
}

add_action( 'chkm_registration_reminders', 'chkm_send_registration_reminders' );
/**
 * Send the reminders that are due, each registration once per session.
 *
 * @param int|null $now Unix time; now when null.
 * @return int How many reminders were sent.
 */
function chkm_send_registration_reminders( $now = null ) {
	global $wpdb;
	$now    = null === $now ? time() : (int) $now;
	$tz     = chkm_site_timezone();
	$events = chkm_table( 'events' );
	$regs   = chkm_table( 'registrations' );
	$sent   = 0;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$list = (array) $wpdb->get_results( "SELECT * FROM {$events} WHERE registration_enabled = 1 AND reminder_hours > 0 AND status = 'open' AND starts_at IS NOT NULL" );
	foreach ( $list as $event ) {
		$due = chkm_reminder_due( $event, $now, $tz );
		if ( ! $due ) {
			continue;
		}
		$ws = chkm_event_workspace( $event );
		if ( ! $ws || chkm_workspace_is_closed( $ws ) || ! chkm_workspace_has_module( $ws, 'registration' ) ) {
			continue;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$regs} WHERE event_id = %d AND status = 'confirmed' AND reminded_for <> %s", (int) $event->id, $due['date'] ) );
		foreach ( $rows as $reg ) {
			// Mark first, so a slow mail server never sends one twice.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
			$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$regs} SET reminded_for = %s WHERE id = %d AND reminded_for <> %s", $due['date'], (int) $reg->id, $due['date'] ) );
			if ( ! $claimed ) {
				continue;
			}
			if ( chkm_notify_registration( $reg, $event, 'reminder', $due['start'] ) ) {
				++$sent;
			}
		}
	}
	return $sent;
}
