<?php
/**
 * Time limits: warn staff about children still checked in too long.
 *
 * Two warnings, both for children only, both shown on Who's here and on the
 * Coordinator screen while check-in is open:
 * - Over the time limit: an activity can set a time limit in minutes
 *   (events.time_limit, 0 = none), such as 120 for childcare during a
 *   meeting. A child checked in longer than that is flagged.
 * - Still here after the end: an activity with an end time flags every child
 *   still checked in 15 minutes after the session ended, so nobody is
 *   forgotten in a room. A weekly activity's session ends at its end time on
 *   the session's day.
 *
 * Nothing is sent: the warning is for the staff looking at the screen. The
 * functions down to chkm_overstay_text() hold no WordPress state, so they
 * are unit tested.
 *
 * @package CheckMate
 */

defined( 'ABSPATH' ) || exit;

/** Minutes after a session's end before children still here are flagged. */
define( 'CHKM_OVERSTAY_GRACE_MINUTES', 15 );

/** Longest time limit an activity can set, in minutes (one day). */
define( 'CHKM_TIME_LIMIT_MAX', 1440 );

/**
 * A typed time limit as whole minutes: 0 for none.
 *
 * @param mixed $value Raw value (minutes).
 * @return int
 */
function chkm_clean_time_limit( $value ) {
	if ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
		return 0;
	}
	return min( CHKM_TIME_LIMIT_MAX, absint( $value ) );
}

/**
 * Whether one check-in has gone on too long.
 *
 * @param int $checked_in Unix time of the check-in.
 * @param int $now        Unix time now.
 * @param int $limit      Time limit in minutes, 0 for none.
 * @param int $ends       Unix time the session ends, 0 when unknown.
 * @param int $grace      Minutes after the end before it counts.
 * @return array{over: bool, reason: string, minutes: int} reason is "limit"
 *         (longer than the limit) or "ended" (still here after the end);
 *         minutes is how long they have been here, or how long since the end.
 */
function chkm_overstay( $checked_in, $now, $limit, $ends, $grace = CHKM_OVERSTAY_GRACE_MINUTES ) {
	$here = max( 0, (int) floor( ( (int) $now - (int) $checked_in ) / 60 ) );
	if ( (int) $limit > 0 && $here > (int) $limit ) {
		return array(
			'over'    => true,
			'reason'  => 'limit',
			'minutes' => $here,
		);
	}
	if ( (int) $ends > 0 && (int) $checked_in < (int) $ends && (int) $now > (int) $ends + 60 * max( 0, (int) $grace ) ) {
		return array(
			'over'    => true,
			'reason'  => 'ended',
			'minutes' => (int) floor( ( (int) $now - (int) $ends ) / 60 ),
		);
	}
	return array(
		'over'    => false,
		'reason'  => '',
		'minutes' => $here,
	);
}

/**
 * A number of minutes as hours and minutes: "45 min", "2 h", "2 h 10 min".
 *
 * @param int $minutes Minutes.
 * @return string
 */
function chkm_minutes_text( $minutes ) {
	$minutes = max( 0, (int) $minutes );
	$hours   = intdiv( $minutes, 60 );
	$rest    = $minutes % 60;
	if ( ! $hours ) {
		/* translators: %d: minutes */
		return sprintf( __( '%d min', 'checkmate-checkin' ), $rest );
	}
	if ( ! $rest ) {
		/* translators: %d: hours */
		return sprintf( __( '%d h', 'checkmate-checkin' ), $hours );
	}
	/* translators: 1: hours, 2: minutes */
	return sprintf( __( '%1$d h %2$d min', 'checkmate-checkin' ), $hours, $rest );
}

/**
 * The warning for one check-in that has gone on too long.
 *
 * @param array $over From chkm_overstay().
 * @return string '' when it has not.
 */
function chkm_overstay_text( array $over ) {
	if ( empty( $over['over'] ) ) {
		return '';
	}
	if ( 'ended' === $over['reason'] ) {
		/* translators: %s: time since the end, like "20 min" */
		return sprintf( __( 'Still here %s after the end', 'checkmate-checkin' ), chkm_minutes_text( $over['minutes'] ) );
	}
	/* translators: %s: time checked in, like "2 h 10 min" */
	return sprintf( __( 'Over the time limit: here %s', 'checkmate-checkin' ), chkm_minutes_text( $over['minutes'] ) );
}

/**
 * When an activity's session on a day ends: a one-off activity at its end;
 * a weekly one at its end time on that day.
 *
 * @param object $event        Event row.
 * @param string $session_date Y-m-d (site time).
 * @return int Unix time, 0 when the activity has no end.
 */
function chkm_session_end_time( $event, $session_date ) {
	if ( empty( $event->ends_at ) ) {
		return 0;
	}
	$end = strtotime( $event->ends_at . ' UTC' );
	if ( false === $end ) {
		return 0;
	}
	if ( empty( $event->repeat_weekly ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $session_date ) ) {
		return (int) $end;
	}
	$tz    = chkm_site_timezone();
	$local = ( new DateTime( '@' . $end ) )->setTimezone( $tz )->format( 'H:i:s' );
	$on    = DateTime::createFromFormat( 'Y-m-d H:i:s', $session_date . ' ' . $local, $tz );
	return $on ? $on->getTimestamp() : 0;
}

/**
 * The children of an activity who have been here too long.
 *
 * @param object   $event Event row.
 * @param object[] $open  Open check-in rows (chkm_get_open_checkins()).
 * @param int|null $now   Unix time; now when null.
 * @return array<int, array> By attendance id: from chkm_overstay(), with text.
 */
function chkm_event_overstays( $event, array $open, $now = null ) {
	$now   = null === $now ? time() : (int) $now;
	$limit = (int) ( $event->time_limit ?? 0 );
	$out   = array();
	if ( ! $limit && empty( $event->ends_at ) ) {
		return $out;
	}
	$ends = array();
	foreach ( $open as $row ) {
		if ( 'child' !== (string) $row->member_type ) {
			continue;
		}
		$date = (string) ( $row->session_date ?? '' );
		if ( ! isset( $ends[ $date ] ) ) {
			$ends[ $date ] = chkm_session_end_time( $event, '' !== $date ? $date : chkm_site_today( $now ) );
		}
		$over = chkm_overstay( (int) strtotime( $row->created_at . ' UTC' ), $now, $limit, $ends[ $date ] );
		if ( $over['over'] ) {
			$over['text']          = chkm_overstay_text( $over );
			$out[ (int) $row->id ] = $over;
		}
	}
	return $out;
}

/**
 * The Coordinator screen's line about children here too long, limited to
 * the rooms the person may see.
 *
 * @param object $event Event row.
 * @return string '' when nobody is.
 */
function chkm_event_overstay_summary( $event ) {
	$open   = chkm_get_open_checkins( (int) $event->id );
	$limits = chkm_event_room_limits( $event );
	if ( $limits ) {
		$open = array_values(
			array_filter(
				$open,
				function ( $row ) use ( $limits ) {
					return in_array( (int) $row->room_id, $limits, true );
				}
			)
		);
	}
	$n = count( chkm_event_overstays( $event, $open ) );
	if ( ! $n ) {
		return '';
	}
	/* translators: %d: children */
	return sprintf( _n( '%d child has been here too long: see Who\'s here.', '%d children have been here too long: see Who\'s here.', $n, 'checkmate-checkin' ), $n );
}
