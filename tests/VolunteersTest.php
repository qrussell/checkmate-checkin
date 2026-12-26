<?php
use PHPUnit\Framework\TestCase;

/** Volunteer shifts and offline check-in helpers. */
final class VolunteersTest extends TestCase {

	protected function tearDown(): void {
		$GLOBALS['chkm_test_options'] = [];
	}

	public function test_positions_need_a_name_and_a_sensible_count() {
		$this->assertFalse( chkm_sanitize_position( [ 'name' => ' ' ] ) );
		$row = chkm_sanitize_position(
			[
				'name'   => '<b>Greeter</b>',
				'needed' => '0',
			]
		);
		$this->assertSame( 'Greeter', $row['name'] );
		$this->assertSame( 1, $row['needed'] );
		$this->assertSame( 99, chkm_sanitize_position( [ 'name' => 'Ushers', 'needed' => 500 ] )['needed'] );
	}

	public function test_dates_must_be_real() {
		$this->assertSame( '2026-12-13', chkm_sanitize_date( ' 2026-12-13 ' ) );
		$this->assertSame( '', chkm_sanitize_date( '2026-02-30' ) );
		$this->assertSame( '', chkm_sanitize_date( '13/12/2026' ) );
	}

	public function test_blockouts_and_double_bookings_warn() {
		$blocks = [
			(object) [
				'starts_on' => '2026-12-20',
				'ends_on'   => '2026-12-27',
			],
		];
		$this->assertTrue( chkm_blocked_out_on( $blocks, '2026-12-20' ) );
		$this->assertTrue( chkm_blocked_out_on( $blocks, '2026-12-27' ) );
		$this->assertFalse( chkm_blocked_out_on( $blocks, '2026-12-13' ) );
		$this->assertSame( [], chkm_shift_warnings( $blocks, [], '2026-12-13' ) );
		$warn = chkm_shift_warnings(
			$blocks,
			[
				(object) [
					'position_name' => 'Greeter',
					'event_title'   => 'Sunday School',
				],
			],
			'2026-12-20'
		);
		$this->assertCount( 2, $warn );
		$this->assertStringContainsString( 'Greeter', $warn[1] );
	}

	public function test_scheduling_dates_follow_the_activity() {
		$weekly = (object) [
			'starts_at'     => '2026-12-06 15:00:00',
			'repeat_weekly' => 1,
		];
		$this->assertTrue( chkm_event_meets_on( $weekly, '2026-12-20' ) );
		$this->assertFalse( chkm_event_meets_on( $weekly, '2026-12-21' ) );
		$this->assertFalse( chkm_event_meets_on( $weekly, '2026-11-29' ) );
		$once = (object) [ 'starts_at' => '2026-12-06 15:00:00' ];
		$this->assertTrue( chkm_event_meets_on( $once, '2026-12-06' ) );
		$this->assertFalse( chkm_event_meets_on( $once, '2026-12-13' ) );
		$this->assertFalse( chkm_event_meets_on( (object) [ 'starts_at' => '' ], '2026-12-06' ) );
	}

	public function test_shift_statuses() {
		$this->assertSame( [ 'pending', 'accepted', 'declined', 'swap' ], array_keys( chkm_shift_statuses() ) );
	}

	public function test_offline_is_off_by_default() {
		$this->assertFalse( chkm_offline_settings()['enabled'] );
		$this->assertSame( 7, chkm_offline_settings()['days'] );
		update_option(
			'chkm_settings',
			[
				'offline'      => true,
				'offline_days' => 99,
			]
		);
		$this->assertTrue( chkm_offline_settings()['enabled'] );
		$this->assertSame( 30, chkm_offline_settings()['days'] );
		$this->assertFalse( chkm_offline_settings()['alerts'], 'medical alerts stay off the list unless turned on' );
	}

	public function test_offline_references_and_times_are_checked() {
		$this->assertSame( 'a1b2c3d4-e5f6', chkm_offline_ref( 'a1b2c3d4-e5f6' ) );
		$this->assertSame( '', chkm_offline_ref( 'short' ) );
		$this->assertSame( '', chkm_offline_ref( "x'; DROP TABLE" ) );
		$now = strtotime( '2026-12-06 12:00:00 UTC' );
		$this->assertSame( '2026-12-06 11:00:00', chkm_offline_time( ( $now - 3600 ) * 1000, $now ) );
		$this->assertSame( '2026-12-06 12:00:00', chkm_offline_time( ( $now + 3600 ) * 1000, $now ), 'Not in the future.' );
		$this->assertSame( '2026-12-06 12:00:00', chkm_offline_time( ( $now - 30 * DAY_IN_SECONDS ) * 1000, $now ), 'Not older than the limit.' );
	}

	public function test_offline_hash_depends_on_the_salt() {
		// PBKDF2-SHA256, 10,000 rounds, first 24 bits: the same as WebCrypto's deriveBits on the device.
		$this->assertSame( '65871f', chkm_offline_hash( 'salt', 'K7MPQ3' ) );
		$this->assertNotSame( chkm_offline_hash( 'a', 'K7MPQ3' ), chkm_offline_hash( 'b', 'K7MPQ3' ) );
	}
}
