<?php
use PHPUnit\Framework\TestCase;

final class HelpersTest extends TestCase {

	public function test_secret_keys_are_well_formed_and_differ() {
		$a = chkm_generate_secret_key();
		$b = chkm_generate_secret_key();
		$this->assertTrue( chkm_is_well_formed_key( $a ) );
		$this->assertSame( CHKM_KEY_LENGTH, strlen( $a ) );
		$this->assertNotSame( $a, $b );
	}

	public function test_malformed_keys_are_rejected() {
		$this->assertFalse( chkm_is_well_formed_key( '' ) );
		$this->assertFalse( chkm_is_well_formed_key( null ) );
		$this->assertFalse( chkm_is_well_formed_key( [ 'x' ] ) );
		$this->assertFalse( chkm_is_well_formed_key( str_repeat( 'a', CHKM_KEY_LENGTH - 1 ) ) );
		$this->assertFalse( chkm_is_well_formed_key( str_repeat( 'a', CHKM_KEY_LENGTH - 1 ) . '/' ) );
		$this->assertFalse( chkm_is_well_formed_key( str_repeat( 'a', CHKM_KEY_LENGTH ) . "\n" ) );
	}

	public function test_codes_use_unambiguous_characters() {
		for ( $i = 0; $i < 200; $i++ ) {
			$household = chkm_generate_household_code();
			$pickup    = chkm_generate_pickup_code();
			$this->assertSame( CHKM_HOUSEHOLD_CODE_LENGTH, strlen( $household ) );
			$this->assertSame( CHKM_PICKUP_CODE_LENGTH, strlen( $pickup ) );
			$this->assertDoesNotMatchRegularExpression( '/[01OIL]/', $household . $pickup );
			$this->assertSame( $household, chkm_normalize_household_code( $household ) );
			$this->assertSame( $pickup, chkm_normalize_pickup_code( $pickup ) );
		}
	}

	public function test_typed_household_codes_are_normalized() {
		$this->assertSame( 'K7MPQ3', chkm_normalize_household_code( ' k7m-pq3 ' ) );
		$this->assertSame( '', chkm_normalize_household_code( 'K7MPQ' ) );
		$this->assertSame( '', chkm_normalize_household_code( 'K7MPQ0' ) );
		$this->assertSame( '', chkm_normalize_household_code( "K7MPQ3' OR 1=1" ) );
	}

	public function test_pickup_codes_must_match_exactly() {
		$this->assertTrue( chkm_pickup_code_matches( ' 7k-q4 ', '7KQ4' ) );
		$this->assertFalse( chkm_pickup_code_matches( '7KQ5', '7KQ4' ) );
		$this->assertFalse( chkm_pickup_code_matches( '', '' ) );
		$this->assertFalse( chkm_pickup_code_matches( '7KQ4', '' ) );
		$this->assertFalse( chkm_pickup_code_matches( '7KQ', '7KQ4' ) );
	}

	public function test_phone_numbers_are_normalized() {
		$this->assertSame( '5551234567', chkm_normalize_phone( '(555) 123-4567' ) );
		$this->assertSame( '+447911123456', chkm_normalize_phone( '+44 7911 123456' ) );
		$this->assertSame( '', chkm_normalize_phone( '123' ) );
		$this->assertSame( '', chkm_normalize_phone( 'call me' ) );
	}

	public function test_local_times_convert_to_utc_and_back() {
		$tz = new DateTimeZone( 'America/Chicago' );
		$this->assertSame( '2026-12-13 15:30:00', chkm_local_to_utc( '2026-12-13T09:30', $tz ) );
		$this->assertSame( '2026-07-04 14:00:00', chkm_local_to_utc( '2026-07-04 09:00', $tz ) );
		$this->assertSame( '2026-12-13T09:30', chkm_utc_to_local_input( '2026-12-13 15:30:00', $tz ) );
		$this->assertSame( '', chkm_local_to_utc( 'next sunday', $tz ) );
		$this->assertSame( '', chkm_local_to_utc( '2026-02-30T09:00', $tz ) );
		$this->assertSame( '', chkm_utc_to_local_input( null, $tz ) );
	}
}
