<?php
use PHPUnit\Framework\TestCase;

/** School years, grades moving up, suggested rooms and roster status. */
final class RostersTest extends TestCase {

	private function room( array $over = [] ) {
		return (object) array_merge(
			[
				'id'             => 1,
				'name'           => 'Room',
				'capacity'       => null,
				'min_age_months' => null,
				'max_age_months' => null,
				'min_grade'      => null,
				'max_grade'      => null,
			],
			$over
		);
	}

	/** Nursery 0-1, Preschool 2-4, Elementary K-5, in that order. */
	private function rooms() {
		return [
			$this->room( [ 'id' => 1, 'name' => 'Nursery', 'min_age_months' => 0, 'max_age_months' => 12 ] ),
			$this->room( [ 'id' => 2, 'name' => 'Preschool', 'min_age_months' => 24, 'max_age_months' => 48, 'capacity' => 2 ] ),
			$this->room( [ 'id' => 3, 'name' => 'Elementary', 'min_grade' => 0, 'max_grade' => 5 ] ),
		];
	}

	public function test_school_year_starts_on_the_rollover_date() {
		$this->assertSame( 2026, chkm_school_year( '2026-08-01' ) );
		$this->assertSame( 2025, chkm_school_year( '2026-07-31' ) );
		$this->assertSame( 2026, chkm_school_year( '2027-03-10' ) );
		$this->assertSame( 2026, chkm_school_year( '2026-09-02', '09-01' ) );
		$this->assertSame( 2025, chkm_school_year( '2026-08-31', '09-01' ) );
	}

	public function test_rollover_dates_are_cleaned() {
		$this->assertSame( '09-01', chkm_clean_rollover( [ 'm' => '9', 'd' => '1' ] ) );
		$this->assertSame( '08-01', chkm_clean_rollover( [ 'm' => '2', 'd' => '30' ] ) );
		$this->assertSame( '08-01', chkm_clean_rollover( 'junk' ) );
		$this->assertSame( '06-15', chkm_clean_rollover( '06-15' ) );
	}

	public function test_grades_move_up_with_the_years_and_end_after_twelfth() {
		$this->assertSame( 3, chkm_grade_in_year( 2, 2025, 2026 ) );
		$this->assertSame( 0, chkm_grade_in_year( -1, 2025, 2026 ) );
		$this->assertSame( 2, chkm_grade_in_year( '2', 2026, 2026 ) );
		$this->assertSame( 2, chkm_grade_in_year( 2, 2026, 2025 ), 'never moves down' );
		$this->assertNull( chkm_grade_in_year( 12, 2025, 2026 ) );
		$this->assertNull( chkm_grade_in_year( null, 2020, 2026 ) );
		$this->assertNull( chkm_grade_in_year( '', 2020, 2026 ) );
	}

	public function test_suggestion_prefers_the_usual_room_while_the_child_still_fits() {
		$rooms = $this->rooms();
		// Three years old: fits Preschool only.
		$child = [ 'birthdate' => '2023-10-01', 'grade' => null ];
		$this->assertSame( 2, chkm_suggest_room( $rooms, $child, [], '2026-12-13' )['room']->id );
		$this->assertSame( 2, chkm_suggest_room( $rooms, $child, [], '2026-12-13', 3 )['room']->id, 'usual room no longer fits' );

		// In kindergarten and 5: fits Elementary by grade; Preschool by age (4 until 60 months).
		$kid = [ 'birthdate' => '2022-01-10', 'grade' => 0 ];
		$this->assertSame( 2, chkm_suggest_room( $rooms, $kid, [], '2026-12-13' )['room']->id, 'first room that fits' );
		$this->assertSame( 3, chkm_suggest_room( $rooms, $kid, [], '2026-12-13', 3 )['room']->id, 'the room they go to' );
		$this->assertSame( 3, chkm_suggest_room( $rooms, $kid, [ 2 => 2 ], '2026-12-13' )['room']->id, 'Preschool is full' );
		$this->assertSame( 3, chkm_suggest_room( $rooms, $kid, [ 2 => 2 ], '2026-12-13', 2 )['room']->id, 'usual room full' );
	}

	public function test_roster_flags_aged_out_too_young_and_not_seen_lately() {
		$rooms     = $this->rooms();
		$preschool = $rooms[1];
		$today     = '2026-12-13';

		$five = chkm_roster_flags( $preschool, $rooms, [ 'birthdate' => '2021-06-01', 'grade' => 0 ], '2026-12-06', $today, 6 );
		$this->assertTrue( $five['aged_out'] );
		$this->assertFalse( $five['too_young'] );
		$this->assertFalse( $five['away'] );
		$this->assertSame( 'Elementary', $five['fits']->name );

		$baby = chkm_roster_flags( $preschool, $rooms, [ 'birthdate' => '2026-01-01', 'grade' => null ], '2026-12-06', $today, 6 );
		$this->assertTrue( $baby['too_young'] );
		$this->assertSame( 'Nursery', $baby['fits']->name );

		$three = chkm_roster_flags( $preschool, $rooms, [ 'birthdate' => '2023-06-01', 'grade' => null ], '2026-10-01', $today, 6 );
		$this->assertFalse( $three['aged_out'] );
		$this->assertTrue( $three['away'] );
		$this->assertNull( $three['fits'] );

		$edge = chkm_roster_flags( $preschool, $rooms, [ 'birthdate' => '2023-06-01', 'grade' => null ], '2026-11-01', $today, 6 );
		$this->assertFalse( $edge['away'], 'exactly six weeks ago still counts' );

		$unknown = chkm_roster_flags( $preschool, $rooms, [ 'birthdate' => '', 'grade' => null ], '2026-12-06', $today, 6 );
		$this->assertFalse( $unknown['aged_out'], 'no age or grade: nothing to say' );
		$this->assertFalse( $unknown['too_young'] );
	}

	public function test_a_room_without_rules_never_ages_anyone_out() {
		$open = $this->room( [ 'id' => 9, 'name' => 'Everyone' ] );
		$out  = chkm_roster_flags( $open, [ $open ], [ 'birthdate' => '2010-01-01', 'grade' => 11 ], '2026-12-13', '2026-12-13', 6 );
		$this->assertFalse( $out['aged_out'] );
		$this->assertFalse( $out['too_young'] );
	}

	public function test_age_in_words() {
		$this->assertSame( '', chkm_age_text( null ) );
		$this->assertSame( '1 month', chkm_age_text( 1 ) );
		$this->assertSame( '18 months', chkm_age_text( 18 ) );
		$this->assertSame( '4 years', chkm_age_text( 53 ) );
	}
}
