<?php
use PHPUnit\Framework\TestCase;

/**
 * Reminders, screening questions and photo names.
 */
class PhaseSixTest extends TestCase {

	private function tz() {
		return new DateTimeZone( 'America/Chicago' );
	}

	private function event( array $more = [] ) {
		return (object) array_merge(
			[
				'starts_at'      => '2026-12-13 15:00:00', // Sunday 09:00 Chicago.
				'repeat_weekly'  => 0,
				'reminder_hours' => 24,
			],
			$more
		);
	}

	private function local( $local ) {
		return ( new DateTimeImmutable( $local, $this->tz() ) )->getTimestamp();
	}

	public function test_reminder_is_due_inside_the_window_only() {
		$this->assertNull( chkm_reminder_due( $this->event(), $this->local( '2026-12-12 08:00' ), $this->tz() ) );
		$due = chkm_reminder_due( $this->event(), $this->local( '2026-12-12 10:00' ), $this->tz() );
		$this->assertSame( '2026-12-13', $due['date'] );
		$this->assertSame( $this->local( '2026-12-13 09:00' ), $due['start'] );
		$this->assertNull( chkm_reminder_due( $this->event(), $this->local( '2026-12-13 09:30' ), $this->tz() ) );
	}

	public function test_no_reminder_when_off_or_without_a_start() {
		$this->assertNull( chkm_reminder_due( $this->event( [ 'reminder_hours' => 0 ] ), $this->local( '2026-12-12 10:00' ), $this->tz() ) );
		$this->assertNull( chkm_reminder_due( $this->event( [ 'starts_at' => null ] ), $this->local( '2026-12-12 10:00' ), $this->tz() ) );
	}

	public function test_weekly_activity_reminds_before_each_session() {
		$weekly = $this->event( [ 'repeat_weekly' => 1 ] );
		$due    = chkm_reminder_due( $weekly, $this->local( '2026-12-26 12:00' ), $this->tz() );
		$this->assertSame( '2026-12-27', $due['date'] );
		$this->assertSame( $this->local( '2026-12-27 09:00' ), $due['start'] );
		$this->assertNull( chkm_reminder_due( $weekly, $this->local( '2026-12-23 12:00' ), $this->tz() ) );
		// Just after this week's session began, the next one is a week away.
		$this->assertNull( chkm_reminder_due( $weekly, $this->local( '2026-12-27 09:05' ), $this->tz() ) );
		$week = chkm_reminder_due( $this->event( [ 'repeat_weekly' => 1, 'reminder_hours' => 168 ] ), $this->local( '2026-12-27 09:05' ), $this->tz() );
		$this->assertSame( '2027-01-03', $week['date'] );
	}

	public function test_reminder_choices_include_off() {
		$this->assertArrayHasKey( 0, chkm_reminder_choices() );
		$this->assertArrayHasKey( 24, chkm_reminder_choices() );
	}

	public function test_screening_questions_are_parsed() {
		$q = chkm_parse_screening_questions( "Any fever today?\n\n# a comment\n<b>Feeling well?</b> | no\nCough? | YES\n" );
		$this->assertCount( 3, $q );
		$this->assertSame( [ 'key' => 'q1', 'label' => 'Any fever today?', 'stop' => 'yes' ], $q[0] );
		$this->assertSame( [ 'key' => 'q2', 'label' => 'Feeling well?', 'stop' => 'no' ], $q[1] );
		$this->assertSame( 'yes', $q[2]['stop'] );
		$this->assertCount( 10, chkm_parse_screening_questions( str_repeat( "Question?\n", 15 ) ) );
		$this->assertSame( [], chkm_parse_screening_questions( '' ) );
	}

	public function test_screening_questions_round_trip_to_text() {
		$q = chkm_parse_screening_questions( "Fever?\nFeeling well? | no" );
		$this->assertSame( $q, chkm_parse_screening_questions( chkm_screening_questions_to_text( $q ) ) );
	}

	public function test_screening_result() {
		$q = chkm_parse_screening_questions( "Fever?\nFeeling well? | no" );
		$this->assertSame( 'none', chkm_screening_result( [], [] )['status'] );
		$this->assertSame( 'missing', chkm_screening_result( $q, [ 'q1' => 'no' ] )['status'] );
		$this->assertSame( 'missing', chkm_screening_result( $q, [ 'q1' => 'no', 'q2' => [ 'yes' ] ] )['status'] );
		$this->assertSame( 'passed', chkm_screening_result( $q, [ 'q1' => 'no', 'q2' => 'YES' ] )['status'] );
		$flag = chkm_screening_result( $q, [ 'q1' => 'yes', 'q2' => 'no' ] );
		$this->assertSame( 'flagged', $flag['status'] );
		$this->assertSame( [ 'Fever?', 'Feeling well?' ], $flag['flagged'] );
	}

	public function test_screening_label() {
		$this->assertSame( '', chkm_screening_label( (object) [ 'screening' => '' ] ) );
		$this->assertSame( 'Screening passed', chkm_screening_label( (object) [ 'screening' => 'passed' ] ) );
		$this->assertStringContainsString( 'Fever?', chkm_screening_label( (object) [ 'screening' => 'override', 'screening_note' => 'Fever?' ] ) );
	}

	public function test_photo_names_are_strict() {
		$this->assertTrue( chkm_valid_photo_name( str_repeat( 'a1', 16 ) . '.jpg' ) );
		$this->assertFalse( chkm_valid_photo_name( '../' . str_repeat( 'a', 29 ) . '.jpg' ) );
		$this->assertFalse( chkm_valid_photo_name( str_repeat( 'a', 32 ) . '.php' ) );
		$this->assertFalse( chkm_valid_photo_name( str_repeat( 'a', 32 ) . ".jpg\n" ) );
		$this->assertFalse( chkm_valid_photo_name( '' ) );
		$this->assertFalse( chkm_valid_photo_name( null ) );
	}

	public function test_event_sanitize_keeps_reminder_and_questions() {
		$event = chkm_sanitize_event(
			[
				'title'               => 'Kids',
				'reminder_hours'      => '48',
				'screening_questions' => "Fever?\nFeeling well? | no",
			],
			$this->tz()
		);
		$this->assertSame( 48, $event['reminder_hours'] );
		$this->assertCount( 2, json_decode( $event['screening_questions'], true ) );

		$bad = chkm_sanitize_event( [ 'title' => 'Kids', 'reminder_hours' => '5' ], $this->tz() );
		$this->assertSame( 0, $bad['reminder_hours'] );
	}
}
