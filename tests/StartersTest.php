<?php
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/admin/setup.php';

/** Starter programs (includes/starters.php) and the setup wizard's steps. */
final class StartersTest extends TestCase {

	public function test_next_weekday_is_today_or_later() {
		// 2026-12-08 is a Tuesday.
		$this->assertSame( '2026-12-13', chkm_starter_next_weekday( 7, '2026-12-08' ) );
		$this->assertSame( '2026-12-08', chkm_starter_next_weekday( 2, '2026-12-08' ) );
		$this->assertSame( '2026-12-14', chkm_starter_next_weekday( 1, '2026-12-08' ) );
		$this->assertSame( '2026-12-10', chkm_starter_next_weekday( 4, '2026-12-08' ) );
	}

	public function test_vbs_is_the_fourth_monday_of_june_still_ahead() {
		$this->assertSame( '2027-06-28', chkm_starter_vbs_monday( '2026-12-08' ) );
		$this->assertSame( '2027-06-28', chkm_starter_vbs_monday( '2027-06-01' ) );
		$this->assertSame( '2028-06-26', chkm_starter_vbs_monday( '2027-06-28' ) );
		$this->assertSame( 'Mon', gmdate( 'D', strtotime( chkm_starter_vbs_monday( '2030-01-01' ) ) ) );
	}

	public function test_every_starter_uses_known_types_modules_and_audiences() {
		$types   = chkm_workspace_types();
		$modules = array_keys( chkm_workspace_modules() );
		foreach ( chkm_starter_templates() as $key => $s ) {
			$this->assertArrayHasKey( $s['ws_type'], $types, $key );
			$this->assertSame( [], array_diff( $s['modules'], $modules ), $key );
			$this->assertArrayHasKey( $s['audience'], chkm_workspace_audiences(), $key );
			$this->assertContains( $s['icon'], chkm_workspace_icons(), $key );
			$this->assertNotEmpty( $s['activities'], $key );
			$this->assertSame( (bool) $s['rooms'], in_array( 'rooms', $s['modules'], true ), $key . ': rooms need the Rooms module' );
			foreach ( $s['rooms'] as $room ) {
				$this->assertNotFalse( chkm_sanitize_room( $room ), $key );
			}
			foreach ( $s['activities'] as $activity ) {
				$this->assertArrayHasKey( $activity['preset'], chkm_event_presets(), $key );
				foreach ( $activity['positions'] ?? [] as $position ) {
					$this->assertNotFalse( chkm_sanitize_position( $position ), $key );
				}
			}
		}
	}

	/** Rooms as saved, with ids, in their order. */
	private function rooms( $key ) {
		$out = [];
		foreach ( chkm_starter_templates()[ $key ]['rooms'] as $i => $room ) {
			$out[] = (object) ( chkm_sanitize_room( $room ) + [ 'id' => $i + 1 ] );
		}
		return $out;
	}

	private function room_for( $key, array $child ) {
		$picked = chkm_pick_room( $this->rooms( $key ), $child, [], '2026-12-13' );
		return $picked['room'] ? $picked['room']->name : null;
	}

	public function test_sunday_kids_rooms_place_children_by_age_or_grade() {
		$this->assertSame( 'Nursery', $this->room_for( 'sunday_kids', [ 'birthdate' => '2026-03-01', 'grade' => null ] ) );
		$this->assertSame( 'Toddlers', $this->room_for( 'sunday_kids', [ 'birthdate' => '2023-06-01', 'grade' => null ] ) );
		$this->assertSame( 'Preschool', $this->room_for( 'sunday_kids', [ 'birthdate' => '2022-06-01', 'grade' => -1 ] ) );
		$this->assertSame( 'Kindergarten to 2nd grade', $this->room_for( 'sunday_kids', [ 'birthdate' => '2021-06-01', 'grade' => 0 ] ) );
		$this->assertSame( 'Kindergarten to 2nd grade', $this->room_for( 'sunday_kids', [ 'birthdate' => '', 'grade' => 2 ] ) );
		$this->assertSame( '3rd to 5th grade', $this->room_for( 'sunday_kids', [ 'birthdate' => '2017-01-01', 'grade' => null ] ) );
		$this->assertSame( '3rd to 5th grade', $this->room_for( 'sunday_kids', [ 'birthdate' => '', 'grade' => 5 ] ) );
		$this->assertNull( $this->room_for( 'sunday_kids', [ 'birthdate' => '', 'grade' => 7 ] ) );
	}

	public function test_weekly_activity_starts_on_its_next_day() {
		$activity = chkm_starter_templates()['sunday_kids']['activities'][0];
		$data     = chkm_starter_activity_data( $activity, 4, '2026-12-08' );
		$this->assertSame( '2026-12-13T09:00', $data['starts_at'] );
		$this->assertSame( '2026-12-13T12:00', $data['ends_at'] );
		$this->assertSame( 1, $data['repeat_weekly'] );
		$this->assertSame( 'kids', $data['preset'] );
		$this->assertSame( 4, $data['workspace_id'] );
		$this->assertArrayNotHasKey( 'registration_enabled', $data );
	}

	public function test_vbs_is_one_week_with_sign_up_and_check_in_off() {
		$activity = chkm_starter_templates()['vbs']['activities'][0];
		$data     = chkm_starter_activity_data( $activity, 2, '2026-12-08' );
		$this->assertSame( '2027-06-28T09:00', $data['starts_at'] );
		$this->assertSame( '2027-07-02T12:00', $data['ends_at'] );
		$this->assertSame( 0, $data['repeat_weekly'] );
		$this->assertSame( 0, $data['checkin_enabled'] );
		$this->assertSame( 1, $data['registration_enabled'] );
		$fields = chkm_parse_form_fields( $data['form_fields'] );
		$this->assertCount( 3, $fields );
		$this->assertSame( 'select', $fields[0]['type'] );
		$this->assertTrue( $fields[0]['required'] );
		$this->assertCount( 6, $fields[0]['options'] );
		$this->assertSame( 'checkbox', $fields[1]['type'] );
		$this->assertSame( array( true, true, true ), array_column( $fields, 'each' ), 'asked for each child' );
	}

	public function test_volunteer_team_does_not_take_guests() {
		$activity = chkm_starter_templates()['volunteers']['activities'][0];
		$data     = chkm_starter_activity_data( $activity, 3, '2026-12-08' );
		$this->assertSame( 0, $data['allow_guests'] );
		$this->assertCount( 6, $activity['positions'] );
	}

	public function test_wizard_steps_go_in_order() {
		$this->assertSame( 'look', chkm_setup_next_step( 'org' ) );
		$this->assertSame( 'share', chkm_setup_next_step( 'team' ) );
		$this->assertSame( '', chkm_setup_next_step( 'share' ) );
		$this->assertSame( '', chkm_setup_next_step( 'nope' ) );
		$this->assertSame( '', chkm_setup_previous_step( 'org' ) );
		$this->assertSame( 'program', chkm_setup_previous_step( 'team' ) );
	}
}
