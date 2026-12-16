<?php
/**
 * Add an activity to a calendar: an .ics file (Apple Calendar, iPhone,
 * Android, Outlook desktop) and links that open Google Calendar and Outlook
 * on the web with the event filled in. Shown to people who registered, on
 * their confirmation page and in their confirmation message.
 *
 * The .ics file is served from the activity's sign-up link with ?chkm_ics=1
 * (see chkm_maybe_render_checkin_page()), so it carries no more than the
 * sign-up page already shows: title, time, place and the organization.
 *
 * @package CheckMate
 */

defined( 'ABSPATH' ) || exit;

/**
 * An activity's start and end as Unix times. Without an end, one hour.
 *
 * @param object $event Event row.
 * @return array{0: int, 1: int}|null Null without a start.
 */
function chkm_calendar_times( $event ) {
	if ( empty( $event->starts_at ) ) {
		return null;
	}
	$start = strtotime( $event->starts_at . ' UTC' );
	$end   = ! empty( $event->ends_at ) ? strtotime( $event->ends_at . ' UTC' ) : 0;
	if ( ! $start ) {
		return null;
	}
	if ( ! $end || $end <= $start ) {
		$end = $start + HOUR_IN_SECONDS;
	}
	return array( $start, $end );
}

/**
 * Text for a calendar: escape what iCalendar treats as special.
 *
 * @param string $text Text.
 * @return string
 */
function chkm_ics_escape( $text ) {
	$text = str_replace( array( '\\', ';', ',' ), array( '\\\\', '\\;', '\\,' ), (string) $text );
	return str_replace( array( "\r\n", "\r", "\n" ), '\\n', $text );
}

/**
 * Fold an iCalendar line at 75 bytes, without splitting a character.
 *
 * @param string $line Line.
 * @return string Line, with CRLF + space where folded.
 */
function chkm_ics_fold( $line ) {
	$out   = '';
	$limit = 75;
	for ( $length = strlen( $line ); $length > $limit; $length = strlen( $line ) ) {
		$cut = $limit;
		// Step back to the start of a UTF-8 character.
		while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
			--$cut;
		}
		$out  .= substr( $line, 0, $cut ) . "\r\n ";
		$line  = substr( $line, $cut );
		$limit = 74; // The leading space counts.
	}
	return $out . $line;
}

/**
 * The words under the event in a calendar: the organization and the link to
 * see or cancel the registration, when there is one.
 *
 * @param object      $event Event row.
 * @param string|null $link  Link to add.
 * @return string
 */
function chkm_calendar_details( $event, $link = null ) {
	$lines = array( function_exists( 'chkm_organization_name' ) ? chkm_organization_name() : '' );
	if ( '' !== (string) ( $event->confirmation_message ?? '' ) ) {
		$lines[] = (string) $event->confirmation_message;
	}
	if ( $link ) {
		$lines[] = $link;
	}
	return implode( "\n", array_filter( $lines, 'strlen' ) );
}

/**
 * An activity as an iCalendar file.
 *
 * @param object $event Event row.
 * @param int    $now   Unix time for DTSTAMP; now when 0.
 * @return string Empty without a start.
 */
function chkm_event_ics( $event, $now = 0 ) {
	$times = chkm_calendar_times( $event );
	if ( ! $times ) {
		return '';
	}
	$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$stamp = gmdate( 'Ymd\THis\Z', $now ? $now : time() );
	$lines = array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//Cielo Cloud Plugins//CheckMate//EN',
		'CALSCALE:GREGORIAN',
		'METHOD:PUBLISH',
		'BEGIN:VEVENT',
		'UID:chkm-event-' . (int) $event->id . '@' . ( '' !== $host ? $host : 'checkmate' ),
		'DTSTAMP:' . $stamp,
		'DTSTART:' . gmdate( 'Ymd\THis\Z', $times[0] ),
		'DTEND:' . gmdate( 'Ymd\THis\Z', $times[1] ),
	);
	if ( ! empty( $event->repeat_weekly ) ) {
		$lines[] = 'RRULE:FREQ=WEEKLY';
	}
	$lines[] = 'SUMMARY:' . chkm_ics_escape( $event->title );
	if ( '' !== (string) $event->location ) {
		$lines[] = 'LOCATION:' . chkm_ics_escape( $event->location );
	}
	$lines[] = 'DESCRIPTION:' . chkm_ics_escape( chkm_calendar_details( $event ) );
	$lines[] = 'END:VEVENT';
	$lines[] = 'END:VCALENDAR';
	return implode( "\r\n", array_map( 'chkm_ics_fold', $lines ) ) . "\r\n";
}

/**
 * Where the activity's .ics file downloads from.
 *
 * @param object $event Event row.
 * @return string '' without a sign-up link or a start.
 */
function chkm_calendar_file_url( $event ) {
	$url = chkm_registration_url( $event );
	return '' === $url || ! chkm_calendar_times( $event ) ? '' : add_query_arg( 'chkm_ics', '1', $url );
}

/**
 * A link that opens Google Calendar with the event filled in.
 *
 * @param object      $event Event row.
 * @param string|null $link  Link for the details.
 * @return string
 */
function chkm_google_calendar_url( $event, $link = null ) {
	$times = chkm_calendar_times( $event );
	if ( ! $times ) {
		return '';
	}
	$args = array(
		'action'   => 'TEMPLATE',
		'text'     => (string) $event->title,
		'dates'    => gmdate( 'Ymd\THis\Z', $times[0] ) . '/' . gmdate( 'Ymd\THis\Z', $times[1] ),
		'details'  => chkm_calendar_details( $event, $link ),
		'location' => (string) $event->location,
	);
	if ( ! empty( $event->repeat_weekly ) ) {
		$args['recur'] = 'RRULE:FREQ=WEEKLY';
	}
	return 'https://calendar.google.com/calendar/render?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
}

/**
 * A link that opens Outlook on the web with the event filled in. Outlook's
 * link can't repeat weekly: for a weekly activity it adds the first session,
 * so the .ics file is offered first.
 *
 * @param object      $event Event row.
 * @param string|null $link  Link for the details.
 * @return string
 */
function chkm_outlook_calendar_url( $event, $link = null ) {
	$times = chkm_calendar_times( $event );
	if ( ! $times ) {
		return '';
	}
	$args = array(
		'path'     => '/calendar/action/compose',
		'rru'      => 'addevent',
		'subject'  => (string) $event->title,
		'startdt'  => gmdate( 'Y-m-d\TH:i:s\Z', $times[0] ),
		'enddt'    => gmdate( 'Y-m-d\TH:i:s\Z', $times[1] ),
		'body'     => chkm_calendar_details( $event, $link ),
		'location' => (string) $event->location,
	);
	return 'https://outlook.live.com/calendar/0/action/compose?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
}

/**
 * Send an activity's .ics file and stop.
 *
 * @param object $event Event row.
 */
function chkm_send_event_ics( $event ) {
	$ics = chkm_event_ics( $event );
	if ( '' === $ics ) {
		chkm_not_found();
		return;
	}
	$name = sanitize_file_name( sanitize_title( $event->title ) );
	nocache_headers();
	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . ( '' !== $name ? $name : 'event' ) . '.ics"' );
	header( 'X-Robots-Tag: noindex, nofollow', true );
	echo $ics; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar text, escaped by chkm_ics_escape().
	exit;
}

/**
 * "Add to calendar" buttons for a registration.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 */
function chkm_render_add_to_calendar( $event, $reg ) {
	$file = chkm_calendar_file_url( $event );
	if ( '' === $file || 'confirmed' !== (string) $reg->status ) {
		return;
	}
	$link = chkm_registration_manage_url( $event, $reg );
	?>
	<div class="chkm-add-calendar">
		<p><strong><?php esc_html_e( 'Add to your calendar', 'checkmate-checkin' ); ?></strong></p>
		<p class="chkm-calendar-links">
			<a href="<?php echo esc_url( $file ); ?>" download><?php esc_html_e( 'Apple, Android or Outlook (.ics)', 'checkmate-checkin' ); ?></a>
			<a href="<?php echo esc_url( chkm_google_calendar_url( $event, $link ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Google Calendar', 'checkmate-checkin' ); ?></a>
			<?php if ( empty( $event->repeat_weekly ) ) : ?>
				<a href="<?php echo esc_url( chkm_outlook_calendar_url( $event, $link ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Outlook.com', 'checkmate-checkin' ); ?></a>
			<?php endif; ?>
		</p>
	</div>
	<?php
}
