<?php
use PHPUnit\Framework\TestCase;

/**
 * Add to calendar: the .ics file and the Google and Outlook links.
 */
final class CalendarTest extends TestCase {

	private function event( array $data = array() ) {
		return (object) ( $data + array(
			'id'                   => 7,
			'title'                => 'Family Dinner, with dessert; bring a dish',
			'location'             => 'Fellowship Hall',
			'starts_at'            => '2026-12-25 22:30:00',
			'ends_at'              => '2026-12-26 01:00:00',
			'repeat_weekly'        => 0,
			'confirmation_message' => '',
			'registration_key'     => str_repeat( 'a', 32 ),
		) );
	}

	public function test_ics_has_the_event_in_utc_and_escapes_text() {
		$ics = chkm_event_ics( $this->event(), 1765000000 );
		$this->assertStringStartsWith( "BEGIN:VCALENDAR\r\n", $ics );
		$this->assertStringContainsString( "DTSTART:20261225T223000Z\r\n", $ics );
		$this->assertStringContainsString( "DTEND:20261226T010000Z\r\n", $ics );
		$this->assertStringContainsString( 'SUMMARY:Family Dinner\\, with dessert\; bring a dish', $ics );
		$this->assertStringContainsString( "UID:chkm-event-7@", $ics );
		$this->assertStringNotContainsString( 'RRULE', $ics );
		foreach ( explode( "\r\n", $ics ) as $line ) {
			$this->assertLessThanOrEqual( 75, strlen( $line ) );
		}
	}

	public function test_weekly_activity_repeats_and_no_end_means_one_hour() {
		$ics = chkm_event_ics( $this->event( array( 'repeat_weekly' => 1, 'ends_at' => null ) ) );
		$this->assertStringContainsString( "RRULE:FREQ=WEEKLY\r\n", $ics );
		$this->assertStringContainsString( "DTEND:20261225T233000Z\r\n", $ics );
		$this->assertStringContainsString( 'recur=RRULE%3AFREQ%3DWEEKLY', chkm_google_calendar_url( $this->event( array( 'repeat_weekly' => 1 ) ) ) );
	}

	public function test_no_start_means_no_calendar() {
		$event = $this->event( array( 'starts_at' => null ) );
		$this->assertSame( '', chkm_event_ics( $event ) );
		$this->assertSame( '', chkm_calendar_file_url( $event ) );
		$this->assertSame( '', chkm_google_calendar_url( $event ) );
	}

	public function test_long_lines_fold_without_splitting_a_character() {
		$folded = chkm_ics_fold( 'SUMMARY:' . str_repeat( 'é', 60 ) );
		foreach ( explode( "\r\n ", $folded ) as $part ) {
			$this->assertTrue( mb_check_encoding( $part, 'UTF-8' ) );
		}
		$this->assertSame( 'SUMMARY:' . str_repeat( 'é', 60 ), str_replace( "\r\n ", '', $folded ) );
	}

	public function test_links_carry_the_dates() {
		$google = chkm_google_calendar_url( $this->event(), 'https://example.org/manage' );
		$this->assertStringContainsString( 'dates=20261225T223000Z%2F20261226T010000Z', $google );
		$this->assertStringContainsString( 'example.org%2Fmanage', $google );
		$outlook = chkm_outlook_calendar_url( $this->event() );
		$this->assertStringContainsString( 'startdt=2026-12-25T22%3A30%3A00Z', $outlook );
		$this->assertStringContainsString( 'chkm_ics=1', chkm_calendar_file_url( $this->event() ) );
	}
}
