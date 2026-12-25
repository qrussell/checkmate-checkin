<?php
use PHPUnit\Framework\TestCase;

class ReportsTest extends TestCase {

	private function row( $id, $name, $date, array $more = [] ) {
		return (object) array_merge(
			[
				'id'            => $id,
				'event_id'      => 1,
				'method'        => 'household_code',
				'member_id'     => null,
				'member_name'   => $name,
				'member_type'   => 'child',
				'session_date'  => $date,
				'room_id'       => null,
				'created_at'    => $date . ' 15:00:00',
				'signature'     => 'Pat',
				'guest_phone'   => '',
				'out_at'        => null,
				'out_signature' => '',
				'out_method'    => '',
				'household_name' => 'Lee',
				'phone'         => '555-0100',
				'email'         => 'lee@example.org',
			],
			$more
		);
	}

	public function test_range_defaults_to_twelve_weeks_ending_today() {
		$r = chkm_report_range( [], '2026-12-06' );
		$this->assertSame( '12w', $r['range'] );
		$this->assertSame( '2026-12-06', $r['to'] );
		$this->assertSame( '2026-09-14', $r['from'] );
	}

	public function test_range_presets_and_bad_input() {
		$this->assertSame( '2026-11-09', chkm_report_range( [ 'range' => '4w' ], '2026-12-06' )['from'] );
		$this->assertSame( '12w', chkm_report_range( [ 'range' => 'drop table' ], '2026-12-06' )['range'] );
		$this->assertSame( '12w', chkm_report_range( [ 'range' => 'custom', 'from' => '2026-02-30', 'to' => '2026-03-01' ], '2026-12-06' )['range'] );
	}

	public function test_custom_range_is_ordered_capped_at_today_and_two_years() {
		$r = chkm_report_range( [ 'range' => 'custom', 'from' => '2026-12-31', 'to' => '2026-11-01' ], '2026-12-06' );
		$this->assertSame( [ 'custom', '2026-11-01', '2026-12-06' ], [ $r['range'], $r['from'], $r['to'] ] );
		$r = chkm_report_range( [ 'range' => 'custom', 'from' => '2020-01-01', 'to' => '2026-12-01' ], '2026-12-06' );
		$this->assertSame( '2024-12-01', $r['from'] );
	}

	public function test_weeks_follow_the_site_start_of_week() {
		// 2026-12-06 is a Sunday.
		$this->assertSame( '2026-12-06', chkm_week_of( '2026-12-06', 0 ) );
		$this->assertSame( '2026-11-30', chkm_week_of( '2026-12-06', 1 ) );
		$this->assertSame( [ '2026-11-22', '2026-11-29', '2026-12-06' ], chkm_report_weeks( '2026-11-25', '2026-12-06', 0 ) );
	}

	public function test_person_key_prefers_the_member_then_the_name() {
		$this->assertSame( 'm7', chkm_person_key( (object) [ 'member_id' => 7, 'member_name' => 'Ann' ] ) );
		$this->assertSame( 'nann lee', chkm_person_key( (object) [ 'member_id' => null, 'member_name' => '  Ann Lee ' ] ) );
	}

	public function test_session_date_falls_back_to_the_local_day() {
		$tz = new DateTimeZone( 'America/Chicago' );
		$this->assertSame( '2026-12-06', chkm_row_session_date( (object) [ 'session_date' => '2026-12-06', 'created_at' => '2026-12-07 03:00:00' ], $tz ) );
		$this->assertSame( '2026-12-06', chkm_row_session_date( (object) [ 'session_date' => null, 'created_at' => '2026-12-07 03:00:00' ], $tz ) );
	}

	public function test_summary_counts_people_once_and_finds_busiest_session() {
		$tz   = new DateTimeZone( 'UTC' );
		$rows = [
			$this->row( 1, 'Ann', '2026-11-29', [ 'member_id' => 1, 'room_id' => 3 ] ),
			$this->row( 2, 'Ben', '2026-11-29', [ 'member_id' => 2, 'room_id' => 3 ] ),
			$this->row( 3, 'Ann', '2026-12-06', [ 'member_id' => 1, 'room_id' => 3 ] ),
			$this->row( 4, 'Guest Gail', '2026-12-06', [ 'member_type' => 'adult', 'method' => 'guest' ] ),
			$this->row( 5, 'Old Olga', '2026-10-01' ),
		];
		$sum  = chkm_summarize_attendance( $rows, [ 'm2', 'nguest gail' ], '2026-11-23', '2026-12-06', 0, $tz );
		$this->assertSame( 4, $sum['check_ins'] );
		$this->assertSame( 3, $sum['people'] );
		$this->assertSame( 2, $sum['first_time'] );
		$this->assertSame( 2, $sum['sessions'] );
		$this->assertSame( 2.0, $sum['average'] );
		$this->assertSame( [ 3, 1 ], [ $sum['children'], $sum['adults'] ] );
		$this->assertSame( [ 'check_ins' => 2, 'first_time' => 1 ], $sum['weeks']['2026-11-29'] );
		$this->assertSame( [ 'check_ins' => 2, 'first_time' => 1 ], $sum['weeks']['2026-12-06'] );
		$this->assertSame( 2, $sum['activities'][1]['peak'] );
		$this->assertSame( '2026-11-29', $sum['activities'][1]['peak_date'] );
		$this->assertSame( 3, $sum['rooms'][3]['check_ins'] );
		$this->assertSame( [ 'nguest gail', 'm2' ], array_keys( array_reverse( $sum['newcomers'] ) ) );
		$this->assertSame( 1, $sum['methods']['guest'] );
	}

	public function test_capacity_share() {
		$this->assertSame( 84, chkm_capacity_share( 42, 50 ) );
		$this->assertNull( chkm_capacity_share( 42, null ) );
		$this->assertNull( chkm_capacity_share( 42, 0 ) );
	}

	public function test_attendance_csv_leaves_out_contacts_without_permission() {
		$tz   = new DateTimeZone( 'UTC' );
		$rows = [ $this->row( 1, 'Ann', '2026-12-06', [ 'member_id' => 1 ] ), $this->row( 2, 'Ann', '2026-12-13', [ 'member_id' => 1 ] ) ];
		$out  = chkm_attendance_csv_rows( $rows, [ 'events' => [ 1 => 'Sunday kids' ], 'first_keys' => [ 'm1' ] ], $tz );
		$this->assertNotContains( 'Phone', $out[0] );
		$this->assertSame( 'Sunday kids', $out[1][1] );
		$this->assertSame( 'Yes', $out[1][12] );
		$this->assertSame( '', $out[2][12], 'Only the first visit is marked first time.' );
		$this->assertStringNotContainsString( '555-0100', implode( ',', array_merge( ...$out ) ) );

		$with = chkm_attendance_csv_rows( $rows, [ 'contacts' => true ], $tz );
		$this->assertSame( [ 'Phone', 'Email' ], array_slice( $with[0], -2 ) );
		$this->assertSame( '555-0100', $with[1][14] );
		$this->assertSame( 'Card', $out[0][13] );
	}

	public function test_registrations_csv_one_row_per_person_with_answers() {
		$reg = (object) [
			'event_title'       => 'Camp',
			'status'            => 'confirmed',
			'confirmation_code' => 'ABC123',
			'contact_name'      => 'Pat Lee',
			'email'             => 'pat@example.org',
			'phone'             => '555',
			'created_at'        => '2026-12-01 10:00:00',
			'answers'           => json_encode( [ 'size' => 'M' ] ),
			'people'            => [
				(object) [ 'first_name' => 'Ann', 'last_name' => 'Lee', 'member_type' => 'child' ],
				(object) [ 'first_name' => 'Ben', 'last_name' => 'Lee', 'member_type' => 'child' ],
			],
		];
		$out = chkm_registrations_csv_rows( [ $reg ], [ 'size' => 'T-shirt' ], false, new DateTimeZone( 'UTC' ) );
		$this->assertCount( 3, $out );
		$this->assertSame( 'T-shirt', end( $out[0] ) );
		$this->assertNotContains( 'Email', $out[0] );
		$this->assertSame( 'M', end( $out[2] ) );

		// A question asked of each person: their own answer on their own row.
		$reg->people[0]->answers = json_encode( [ 'size' => 'S' ] );
		$out                     = chkm_registrations_csv_rows( [ $reg ], [ 'size' => 'T-shirt' ], false, new DateTimeZone( 'UTC' ) );
		$this->assertSame( [ 'S', 'M' ], [ end( $out[1] ), end( $out[2] ) ] );
	}

	public function test_overview_csv_has_only_numbers_per_workspace() {
		$out = chkm_overview_csv_rows(
			[
				[
					'name'         => 'Kids',
					'organization' => 'Main',
					'type'         => 'Kids check-in',
					'status'       => 'Active',
					'activities'   => 2,
					'sessions'     => 5,
					'check_ins'    => 40,
					'people'       => 12,
					'first_time'   => 3,
					'registered'   => 0,
				],
			]
		);
		$this->assertSame( [ 'Kids', 'Main', 'Kids check-in', 'Active', '2', '5', '40', '12', '3', '0' ], $out[1] );
	}
}
