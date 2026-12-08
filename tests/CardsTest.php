<?php
use PHPUnit\Framework\TestCase;

class CardsTest extends TestCase {

	public function test_settings_default_and_clean() {
		$this->assertSame( chkm_card_defaults(), chkm_sanitize_card_settings( '' ) );
		$s = chkm_sanitize_card_settings( '{"mode":"required","format":"letters","length":"40","checkout":0}' );
		$this->assertSame( 'required', $s['mode'] );
		$this->assertSame( 'letters', $s['format'] );
		$this->assertSame( CHKM_CARD_MAX_LENGTH, $s['length'] );
		$this->assertFalse( $s['checkout'] );
		$s = chkm_sanitize_card_settings( [ 'mode' => 'sometimes', 'format' => 'emoji', 'length' => 0 ] );
		$this->assertSame( 'optional', $s['mode'] );
		$this->assertSame( 'digits', $s['format'] );
		$this->assertSame( 1, $s['length'] );
		$this->assertTrue( $s['checkout'] );
	}

	public function test_normalize_digits() {
		$s = chkm_card_defaults();
		$this->assertSame( '7', chkm_normalize_card_number( ' 07 ', $s ) );
		$this->assertSame( '42', chkm_normalize_card_number( '4 2', $s ) );
		$this->assertSame( '0', chkm_normalize_card_number( '00', $s ) );
		$this->assertSame( '', chkm_normalize_card_number( '  ', $s ) );
		$this->assertFalse( chkm_normalize_card_number( '123', $s ), 'Longer than two digits.' );
		$this->assertFalse( chkm_normalize_card_number( 'A1', $s ), 'Letters are not allowed.' );
		$this->assertFalse( chkm_normalize_card_number( [ '1' ], $s ) );
	}

	public function test_normalize_letters() {
		$s = chkm_sanitize_card_settings( [ 'format' => 'letters', 'length' => 3 ] );
		$this->assertSame( 'B12', chkm_normalize_card_number( 'b-12', $s ) );
		$this->assertSame( '5', chkm_normalize_card_number( '005', $s ) );
		$this->assertFalse( chkm_normalize_card_number( 'B123', $s ) );
		$this->assertFalse( chkm_normalize_card_number( 'B#1', $s ) );
	}

	public function test_family_key() {
		$this->assertSame( 'h12', chkm_card_family_key( 12, '555', 'x' ) );
		$this->assertSame( 'p555', chkm_card_family_key( 0, '555', 'x' ) );
		$this->assertSame( 'xrow9', chkm_card_family_key( null, '', 'row9' ) );
	}

	public function test_siblings_share_but_families_do_not() {
		$open = [
			(object) [ 'id' => 1, 'card_number' => '7', 'household_id' => 3, 'guest_phone' => '' ],
			(object) [ 'id' => 2, 'card_number' => '8', 'household_id' => null, 'guest_phone' => '+15550100' ],
			(object) [ 'id' => 3, 'card_number' => '', 'household_id' => 4, 'guest_phone' => '' ],
			(object) [ 'id' => 4, 'card_number' => '9', 'household_id' => null, 'guest_phone' => '' ],
		];
		$this->assertSame( [], chkm_card_conflicts( $open, [ '7', '7' ], 'h3' ), 'The same household may add a sibling with card 7.' );
		$this->assertSame( [ '7' ], chkm_card_conflicts( $open, [ '7', '10' ], 'h5' ) );
		$this->assertSame( [], chkm_card_conflicts( $open, [ '8' ], 'p+15550100' ), 'The same guest phone is the same family.' );
		$this->assertSame( [ '8' ], chkm_card_conflicts( $open, [ '8' ], 'p+15550199' ) );
		$this->assertSame( [ '9' ], chkm_card_conflicts( $open, [ '9' ], 'xnew' ), 'A check-in with no family shares with no one.' );
		$this->assertSame( [], chkm_card_conflicts( $open, [ '', '11' ], 'h5' ) );
	}

	public function test_format_hint() {
		$this->assertStringContainsString( '2 digits', chkm_card_format_hint( chkm_card_defaults() ) );
		$this->assertStringContainsString( 'letters', chkm_card_format_hint( chkm_sanitize_card_settings( [ 'format' => 'letters' ] ) ) );
	}

	public function test_cards_is_a_kids_module() {
		$this->assertArrayHasKey( 'cards', chkm_workspace_modules() );
		$this->assertContains( 'cards', chkm_kids_modules() );
	}
}
