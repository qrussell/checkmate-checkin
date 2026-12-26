<?php
use PHPUnit\Framework\TestCase;

class TwoStepTest extends TestCase {
	/** The RFC 6238 SHA-1 secret, "12345678901234567890", in base32. */
	const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

	public function test_base32_round_trip() {
		$this->assertSame( self::RFC_SECRET, chkm_base32_encode( '12345678901234567890' ) );
		$this->assertSame( '12345678901234567890', chkm_base32_decode( strtolower( chunk_split( self::RFC_SECRET, 4, ' ' ) ) ) );
		$this->assertSame( '', chkm_base32_decode( 'not base32!' ) );
		$this->assertSame( 32, strlen( chkm_totp_new_secret() ) );
	}

	public function test_codes_match_the_rfc_6238_test_vectors() {
		// RFC 6238 appendix B, SHA-1, last 6 of the 8 digits.
		$this->assertSame( '287082', chkm_totp_code( self::RFC_SECRET, intdiv( 59, 30 ) ) );
		$this->assertSame( '081804', chkm_totp_code( self::RFC_SECRET, intdiv( 1111111109, 30 ) ) );
		$this->assertSame( '050471', chkm_totp_code( self::RFC_SECRET, intdiv( 1111111111, 30 ) ) );
		$this->assertSame( '005924', chkm_totp_code( self::RFC_SECRET, intdiv( 1234567890, 30 ) ) );
	}

	public function test_a_code_fits_one_step_either_side_and_only_once() {
		$now  = 1234567890;
		$step = intdiv( $now, 30 );
		$this->assertSame( $step, chkm_totp_match( self::RFC_SECRET, '005 924', $now ) );
		$this->assertSame( $step - 1, chkm_totp_match( self::RFC_SECRET, chkm_totp_code( self::RFC_SECRET, $step - 1 ), $now ), 'a phone a little behind' );
		$this->assertSame( $step + 1, chkm_totp_match( self::RFC_SECRET, chkm_totp_code( self::RFC_SECRET, $step + 1 ), $now ), 'a phone a little ahead' );
		$this->assertSame( 0, chkm_totp_match( self::RFC_SECRET, chkm_totp_code( self::RFC_SECRET, $step - 2 ), $now ) );
		$this->assertSame( 0, chkm_totp_match( self::RFC_SECRET, '005924', $now, $step ), 'a code already used does not work again' );
		$this->assertSame( 0, chkm_totp_match( self::RFC_SECRET, '12345', $now ) );
		$this->assertSame( 0, chkm_totp_match( '', '005924', $now ) );
	}

	public function test_app_link_and_backup_codes() {
		$link = chkm_totp_link( 'ABCD', 'ana@example.com', 'Grace: Kids' );
		$this->assertSame( 'otpauth://totp/Grace%20Kids:ana%40example.com?secret=ABCD&issuer=Grace%20Kids&digits=6&period=30', $link );
		$codes = chkm_two_step_new_backup_codes();
		$this->assertCount( CHKM_TWO_STEP_BACKUP_COUNT, $codes );
		$this->assertCount( CHKM_TWO_STEP_BACKUP_COUNT, array_unique( $codes ) );
		foreach ( $codes as $code ) {
			$this->assertMatchesRegularExpression( '/^[a-z2-9]{4}-[a-z2-9]{4}$/', $code );
		}
		$this->assertSame( 'abcd2345', chkm_two_step_clean_backup( ' ABCD-2345 ' ) );
	}

	public function test_staff_is_anything_beyond_own_household_and_shifts() {
		$this->assertFalse( chkm_permissions_make_staff( array() ) );
		$this->assertFalse( chkm_permissions_make_staff( array( 3 => array( 'own_household', 'own_shifts' ) ) ) );
		$this->assertTrue( chkm_permissions_make_staff( array( 3 => array( 'own_household' ), 4 => array( 'run_station' ) ) ) );
	}
}
