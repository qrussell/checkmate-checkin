<?php
use PHPUnit\Framework\TestCase;

class PracticeTest extends TestCase {
	public function test_sample_addresses_never_get_mail() {
		$this->assertTrue( chkm_practice_blocks_mail( 'garcia@' . CHKM_PRACTICE_EMAIL_DOMAIN ) );
		$this->assertTrue( chkm_practice_blocks_mail( [ 'a@practice.invalid', 'Kim <kim@practice.invalid>' ] ) );
		$this->assertFalse( chkm_practice_blocks_mail( 'parent@example.com' ) );
		$this->assertFalse( chkm_practice_blocks_mail( 'a@practice.invalid, parent@example.com' ) );
		$this->assertFalse( chkm_practice_blocks_mail( '' ) );
	}

	public function test_sample_families() {
		$families = chkm_practice_families();
		$this->assertCount( 6, $families );
		$here    = 0;
		$blocked = 0;
		$alerts  = 0;
		foreach ( $families as $family ) {
			$this->assertNotEmpty( $family['kids'] );
			$this->assertMatchesRegularExpression( '/^555010\d{4}$/', $family['phone'] );
			$here += $family['checked_in'] ? 1 : 0;
			foreach ( $family['adults'] ?? [] as $adult ) {
				$blocked += empty( $adult['blocked'] ) ? 0 : 1;
			}
			foreach ( $family['kids'] as $kid ) {
				$alerts += empty( $kid['alerts'] ) ? 0 : 1;
				$this->assertLessThanOrEqual( 18, $kid['age'] );
			}
		}
		$this->assertSame( 2, $here, 'two families are already checked in, for check-out practice' );
		$this->assertSame( 1, $blocked );
		$this->assertGreaterThanOrEqual( 1, $alerts );
	}

}
