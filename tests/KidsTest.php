<?php
use PHPUnit\Framework\TestCase;

/** Rooms, grades, ages, blocked pickup names and weekly sessions. */
final class KidsTest extends TestCase {

	private function room( array $over = [] ) {
		return (object) array_merge(
			[
				'id'             => 1,
				'capacity'       => null,
				'min_age_months' => null,
				'max_age_months' => null,
				'min_grade'      => null,
				'max_grade'      => null,
			],
			$over
		);
	}

	public function test_grades_run_from_preschool_to_twelfth() {
		$grades = chkm_grades();
		$this->assertSame( -2, array_key_first( $grades ) );
		$this->assertSame( 12, array_key_last( $grades ) );
		$this->assertSame( 0, chkm_sanitize_grade( '0' ) );
		$this->assertNull( chkm_sanitize_grade( '' ) );
		$this->assertNull( chkm_sanitize_grade( '13' ) );
	}

	public function test_birthdates_must_be_real_and_past() {
		$this->assertSame( '2020-02-29', chkm_sanitize_birthdate( '2020-02-29', '2026-12-06' ) );
		$this->assertNull( chkm_sanitize_birthdate( '2021-02-29', '2026-12-06' ) );
		$this->assertNull( chkm_sanitize_birthdate( '2027-01-01', '2026-12-06' ) );
		$this->assertNull( chkm_sanitize_birthdate( 'soon', '2026-12-06' ) );
	}

	public function test_birthdate_from_month_day_year_lists() {
		$today = '2026-12-06';
		$this->assertSame( '2019-05-02', chkm_sanitize_birthdate( [ 'm' => '5', 'd' => '2', 'y' => '2019' ], $today ) );
		$this->assertSame( '', chkm_birthdate_from_input( [ 'm' => '', 'd' => '', 'y' => '' ] ) );
		$this->assertSame( 'incomplete', chkm_birthdate_from_input( [ 'm' => '5', 'd' => '', 'y' => '2019' ] ) );
		$this->assertSame( '2019-05-02', chkm_birthdate_from_input( '2019-05-02' ) );
		$this->assertSame( '', chkm_birthdate_from_input( [ 'm' => [ 'x' ] ] ) );

		$this->assertFalse( chkm_birthdate_problem( [ 'm' => '', 'd' => '', 'y' => '' ], $today ) );
		$this->assertFalse( chkm_birthdate_problem( '', $today ) );
		$this->assertFalse( chkm_birthdate_problem( [ 'm' => '2', 'd' => '29', 'y' => '2020' ], $today ) );
		$this->assertTrue( chkm_birthdate_problem( [ 'm' => '2', 'd' => '30', 'y' => '2020' ], $today ) );
		$this->assertTrue( chkm_birthdate_problem( [ 'm' => '', 'd' => '3', 'y' => '2020' ], $today ) );
		$this->assertTrue( chkm_birthdate_problem( [ 'm' => '12', 'd' => '25', 'y' => '2026' ], $today ) );
	}

	public function test_age_in_months_counts_whole_months() {
		$this->assertSame( 48, chkm_age_in_months( '2022-12-06', '2026-12-06' ) );
		$this->assertSame( 47, chkm_age_in_months( '2022-12-07', '2026-12-06' ) );
		$this->assertNull( chkm_age_in_months( '', '2026-12-06' ) );
	}

	public function test_room_form_is_cleaned() {
		$this->assertFalse( chkm_sanitize_room( [ 'name' => '  ' ] ) );
		$row = chkm_sanitize_room(
			[
				'name'      => 'Toddlers',
				'capacity'  => '12',
				'min_age'   => '3',
				'max_age'   => '1.5',
				'min_grade' => '',
			]
		);
		$this->assertSame( 12, $row['capacity'] );
		$this->assertSame( 36, $row['min_age_months'] );
		$this->assertSame( 36, $row['max_age_months'], 'An inverted range is closed up.' );
		$this->assertNull( $row['min_grade'] );
	}

	public function test_age_rooms_include_the_whole_top_year() {
		$room = $this->room(
			[
				'min_age_months' => 24,
				'max_age_months' => 36,
			]
		);
		$this->assertTrue( chkm_room_fits( $room, [ 'birthdate' => '2022-12-07' ], '2026-12-06' ), 'Still 3 the day before their 4th birthday.' );
		$this->assertFalse( chkm_room_fits( $room, [ 'birthdate' => '2022-12-06' ], '2026-12-06' ), '4 today.' );
		$this->assertFalse( chkm_room_fits( $room, [ 'birthdate' => '' ], '2026-12-06' ), 'No birth date, no age room.' );
		$this->assertTrue( chkm_room_fits( $this->room(), [], '2026-12-06' ), 'A room without rules takes anyone.' );
	}

	public function test_age_or_grade_either_fits() {
		$room = $this->room(
			[
				'min_age_months' => 60,
				'max_age_months' => 60,
				'min_grade'      => 0,
				'max_grade'      => 0,
			]
		);
		$this->assertTrue( chkm_room_fits( $room, [ 'grade' => 0 ], '2026-12-06' ) );
		$this->assertTrue( chkm_room_fits( $room, [ 'birthdate' => '2021-06-01' ], '2026-12-06' ) );
		$this->assertFalse( chkm_room_fits( $room, [ 'grade' => 1 ], '2026-12-06' ) );
	}

	public function test_first_room_with_space_wins() {
		$small = $this->room(
			[
				'id'        => 1,
				'capacity'  => 1,
				'min_grade' => 0,
				'max_grade' => 2,
			]
		);
		$big   = $this->room(
			[
				'id'        => 2,
				'min_grade' => 0,
				'max_grade' => 5,
			]
		);
		$pick  = chkm_pick_room( [ $small, $big ], [ 'grade' => 1 ], [], '2026-12-06' );
		$this->assertSame( 1, $pick['room']->id );
		$pick = chkm_pick_room( [ $small, $big ], [ 'grade' => 1 ], [ 1 => 1 ], '2026-12-06' );
		$this->assertSame( 2, $pick['room']->id );
		$pick = chkm_pick_room( [ $small ], [ 'grade' => 1 ], [ 1 => 1 ], '2026-12-06' );
		$this->assertNull( $pick['room'] );
		$this->assertTrue( $pick['full'] );
		$pick = chkm_pick_room( [ $small ], [ 'grade' => 9 ], [], '2026-12-06' );
		$this->assertFalse( $pick['full'] );
	}

	public function test_room_rules_in_words() {
		$this->assertSame( 'Ages 2–3', chkm_room_rules_text( $this->room( [ 'min_age_months' => 24, 'max_age_months' => 36 ] ) ) );
		$this->assertSame( 'Kindergarten–Grade 2', chkm_room_rules_text( $this->room( [ 'min_grade' => 0, 'max_grade' => 2 ] ) ) );
		$this->assertSame( 'Anyone', chkm_room_rules_text( $this->room() ) );
	}

	public function test_blocked_names_match_loosely() {
		$blocked = [ 'John Q. Smith', 'Ann Lee' ];
		$this->assertSame( 'Ann Lee', chkm_blocked_name_match( 'ann  LEE', $blocked ) );
		$this->assertSame( 'John Q. Smith', chkm_blocked_name_match( 'john q smith', $blocked ) );
		$this->assertSame( 'Ann Lee', chkm_blocked_name_match( 'Mrs Ann Lee', $blocked ) );
		$this->assertSame( '', chkm_blocked_name_match( 'Annie Leeds', $blocked ) );
		$this->assertSame( '', chkm_blocked_name_match( '', $blocked ) );
	}

	public function test_weekly_activities_meet_on_their_weekday() {
		$event = (object) [
			'starts_at'     => '2026-12-06 15:00:00', // A Sunday.
			'repeat_weekly' => 1,
		];
		$sunday  = strtotime( '2026-12-13 10:00:00 UTC' );
		$monday  = strtotime( '2026-12-14 10:00:00 UTC' );
		$earlier = strtotime( '2026-11-29 10:00:00 UTC' );
		$this->assertTrue( chkm_event_meets_today( $event, $sunday ) );
		$this->assertFalse( chkm_event_meets_today( $event, $monday ) );
		$this->assertFalse( chkm_event_meets_today( $event, $earlier ), 'Not before the first date.' );
		$this->assertSame( [ '2026-12-13', '2026-12-20' ], chkm_event_upcoming_dates( $event, 2, $monday - DAY_IN_SECONDS ) );
		$this->assertSame( [ '2026-12-20' ], chkm_event_upcoming_dates( $event, 1, $monday ) );

		$once = (object) [ 'starts_at' => '2026-12-06 15:00:00' ];
		$this->assertTrue( chkm_event_meets_today( $once, $monday ), 'A one-off activity is left to its status.' );
		$this->assertSame( [], chkm_event_upcoming_dates( $once, 4, $monday ) );
	}

	public function test_staff_can_open_a_weekly_activity_for_today_only() {
		$GLOBALS['chkm_test_options'] = [];
		$event  = (object) [
			'id'            => 7,
			'status'        => 'open',
			'starts_at'     => '2026-12-06 15:00:00', // A Sunday.
			'repeat_weekly' => 1,
		];
		$monday  = strtotime( '2026-12-14 10:00:00 UTC' );
		$tuesday = strtotime( '2026-12-15 10:00:00 UTC' );
		$this->assertStringContainsString( 'Sunday', chkm_checkin_closed_reason( $event, $monday ) );
		$this->assertStringContainsString( 'December 20, 2026', chkm_checkin_closed_reason( $event, $monday ) );

		chkm_set_event_opened_today( $event, true, $monday );
		$this->assertTrue( chkm_event_meets_today( $event, $monday ) );
		$this->assertFalse( chkm_event_meets_today_by_schedule( $event, $monday ) );
		$this->assertSame( '', chkm_checkin_closed_reason( $event, $monday ) );
		$this->assertFalse( chkm_event_meets_today( $event, $tuesday ), 'Only for that day.' );

		chkm_set_event_opened_today( $event, false, $monday );
		$this->assertFalse( chkm_event_meets_today( $event, $monday ) );

		chkm_set_event_opened_today( $event, true, $monday );
		chkm_set_event_opened_today( (object) [ 'id' => 8 ], true, $tuesday );
		$this->assertSame( [ 8 => '2026-12-15' ], get_option( 'chkm_open_today' ), 'Past days are dropped.' );
		$GLOBALS['chkm_test_options'] = [];
	}

	public function test_the_closed_reason_names_the_cause() {
		$this->assertStringContainsString( 'draft', chkm_checkin_closed_reason( (object) [ 'status' => 'draft' ] ) );
		$this->assertStringContainsString( 'closed', chkm_checkin_closed_reason( (object) [ 'status' => 'closed' ] ) );
		$this->assertStringContainsString( 'turned off', chkm_checkin_closed_reason( (object) [ 'status' => 'open', 'checkin_enabled' => 0 ] ) );
		$this->assertSame( '', chkm_checkin_closed_reason( (object) [ 'status' => 'open', 'starts_at' => '2026-12-06 15:00:00' ] ) );
	}

	public function test_a_guest_childs_age_stands_in_for_a_birth_date() {
		$this->assertSame( '2023-06-07', chkm_birthdate_for_age( '3', '2026-12-07' ) );
		$this->assertSame( '2026-06-07', chkm_birthdate_for_age( 0, '2026-12-07' ) );
		$this->assertNull( chkm_birthdate_for_age( '', '2026-12-07' ) );
		$this->assertNull( chkm_birthdate_for_age( '19', '2026-12-07' ) );
		$this->assertNull( chkm_birthdate_for_age( '-1', '2026-12-07' ) );
		$this->assertNull( chkm_birthdate_for_age( '3.5', '2026-12-07' ) );
		// Age 3 fits rooms for 2 to 3 and for 3 to 5, and not 4 to 5.
		$born = chkm_birthdate_for_age( 3, '2026-12-07' );
		$this->assertTrue( chkm_room_fits( $this->room( [ 'min_age_months' => 24, 'max_age_months' => 47 ] ), [ 'birthdate' => $born ], '2026-12-07' ) );
		$this->assertTrue( chkm_room_fits( $this->room( [ 'min_age_months' => 36, 'max_age_months' => 71 ] ), [ 'birthdate' => $born ], '2026-12-07' ) );
		$this->assertFalse( chkm_room_fits( $this->room( [ 'min_age_months' => 48, 'max_age_months' => 71 ] ), [ 'birthdate' => $born ], '2026-12-07' ) );
	}

	public function test_rooms_ask_for_age_or_grade_as_their_rules_need() {
		$none = [ 'age' => false, 'grade' => false ];
		$this->assertSame( $none, chkm_rooms_ask( [] ) );
		$this->assertSame( $none, chkm_rooms_ask( [ $this->room() ] ) );
		$this->assertSame( [ 'age' => true, 'grade' => false ], chkm_rooms_ask( [ $this->room( [ 'max_age_months' => 47 ] ) ] ) );
		$this->assertSame( [ 'age' => true, 'grade' => true ], chkm_rooms_ask( [ $this->room( [ 'min_age_months' => 24 ] ), $this->room( [ 'min_grade' => 0 ] ) ] ) );
	}

	public function test_guest_rows_keep_birthdate_grade_and_class_when_given() {
		$born           = [ 'm' => '5', 'd' => '2', 'y' => '2021' ];
		list( $people ) = chkm_parse_people_rows( [ [ 'first_name' => 'Ada', 'birthdate' => $born, 'grade' => '', 'room' => ' 7 ', 'age' => '4' ], [ 'first_name' => 'Bo' ] ] );
		$this->assertSame( [ 'first_name' => 'Ada', 'last_name' => '', 'room' => '7', 'birthdate' => $born ], $people[0] );
		$this->assertSame( [ 'first_name' => 'Bo', 'last_name' => '' ], $people[1] );
	}
}
