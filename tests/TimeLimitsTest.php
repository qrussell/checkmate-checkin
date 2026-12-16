<?php
use PHPUnit\Framework\TestCase;

/** Time limits, still here after the end, and where the parent will be. */
final class TimeLimitsTest extends TestCase {

	public function test_time_limit_is_whole_minutes_up_to_a_day() {
		$this->assertSame( 0, chkm_clean_time_limit( '' ) );
		$this->assertSame( 0, chkm_clean_time_limit( null ) );
		$this->assertSame( 120, chkm_clean_time_limit( '120' ) );
		$this->assertSame( 90, chkm_clean_time_limit( 90 ) );
		$this->assertSame( CHKM_TIME_LIMIT_MAX, chkm_clean_time_limit( 5000 ) );
		$this->assertSame( 0, chkm_clean_time_limit( array( 5 ) ) );
	}

	public function test_over_the_limit() {
		$in  = 1000000;
		$now = $in + 125 * 60;
		$this->assertSame( array( 'over' => true, 'reason' => 'limit', 'minutes' => 125 ), chkm_overstay( $in, $now, 120, 0 ) );
		$this->assertFalse( chkm_overstay( $in, $in + 120 * 60, 120, 0 )['over'], 'Exactly the limit is fine.' );
		$this->assertFalse( chkm_overstay( $in, $now, 0, 0 )['over'], 'No limit, no end.' );
	}

	public function test_still_here_after_the_end() {
		$in   = 1000000;
		$ends = $in + 3600;
		$this->assertFalse( chkm_overstay( $in, $ends + 10 * 60, 0, $ends )['over'], 'Within the 15 minutes after the end.' );
		$over = chkm_overstay( $in, $ends + 20 * 60, 0, $ends );
		$this->assertTrue( $over['over'] );
		$this->assertSame( 'ended', $over['reason'] );
		$this->assertSame( 20, $over['minutes'] );
		$this->assertFalse( chkm_overstay( $ends + 60, $ends + 40 * 60, 0, $ends )['over'], 'Checked in after the end: not flagged for it.' );
		$this->assertSame( 'limit', chkm_overstay( $in, $ends + 20 * 60, 60, $ends )['reason'], 'The limit is named first.' );
	}

	public function test_minutes_as_text() {
		$this->assertSame( '45 min', chkm_minutes_text( 45 ) );
		$this->assertSame( '2 h', chkm_minutes_text( 120 ) );
		$this->assertSame( '2 h 10 min', chkm_minutes_text( 130 ) );
		$this->assertSame( '', chkm_overstay_text( array( 'over' => false ) ) );
		$this->assertSame( 'Over the time limit: here 2 h 5 min', chkm_overstay_text( array( 'over' => true, 'reason' => 'limit', 'minutes' => 125 ) ) );
		$this->assertSame( 'Still here 20 min after the end', chkm_overstay_text( array( 'over' => true, 'reason' => 'ended', 'minutes' => 20 ) ) );
	}

	public function test_activities_keep_the_settings() {
		$data = chkm_sanitize_event(
			array(
				'title'        => 'Childcare',
				'time_limit'   => '150',
				'ask_location' => '1',
			),
			new DateTimeZone( 'UTC' )
		);
		$this->assertSame( 150, $data['time_limit'] );
		$this->assertSame( 1, $data['ask_location'] );
		$plain = chkm_sanitize_event( array( 'title' => 'Dinner' ), new DateTimeZone( 'UTC' ) );
		$this->assertSame( 0, $plain['time_limit'] );
		$this->assertSame( 0, $plain['ask_location'] );
	}

	public function test_parent_location_is_one_short_line() {
		$this->assertSame( 'Sanctuary, left side', chkm_clean_parent_location( "  Sanctuary,\n left   side " ) );
		$this->assertSame( 'Room 3', chkm_clean_parent_location( '<b>Room 3</b>' ) );
		$this->assertSame( '', chkm_clean_parent_location( array( 'x' ) ) );
		$this->assertSame( CHKM_PARENT_LOCATION_MAX, mb_strlen( chkm_clean_parent_location( str_repeat( 'a', 300 ) ) ) );
		$event = (object) array( 'ask_location' => 1 );
		$this->assertSame( array( 'parent_location' => 'Hall' ), chkm_checkin_parent_location( $event, array( 'parent_location' => 'Hall' ) ) );
		$this->assertSame( array(), chkm_checkin_parent_location( (object) array( 'ask_location' => 0 ), array( 'parent_location' => 'Hall' ) ) );
	}
}
