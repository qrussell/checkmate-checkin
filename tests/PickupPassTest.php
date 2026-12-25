<?php
/**
 * Staff-completed pickup and six-character pickup codes: the parts that
 * hold no WordPress state. The browser tests cover the flow.
 */

use PHPUnit\Framework\TestCase;

final class PickupPassTest extends TestCase {

	public function test_checkout_by_defaults_to_staff_for_secure_checkout() {
		$this->assertSame( 'staff', chkm_event_checkout_by( (object) array( 'secure_checkout' => 1, 'checkout_by' => '' ) ) );
		$this->assertSame( 'family', chkm_event_checkout_by( (object) array( 'secure_checkout' => 0, 'checkout_by' => '' ) ) );
		$this->assertSame( 'family', chkm_event_checkout_by( (object) array( 'secure_checkout' => 1, 'checkout_by' => 'family' ) ) );
		$this->assertSame( 'staff', chkm_event_checkout_by( (object) array( 'secure_checkout' => 0, 'checkout_by' => 'staff' ) ) );
		$this->assertSame( 'family', chkm_event_checkout_by( (object) array() ), 'An activity from before DB 32' );
	}

	public function test_checkout_by_value_keeps_only_known_choices() {
		$this->assertSame( 'staff', chkm_checkout_by_value( 'staff' ) );
		$this->assertSame( '', chkm_checkout_by_value( 'anyone' ) );
		$this->assertSame( '', chkm_checkout_by_value( null ) );
	}

	public function test_pickup_pass_codes() {
		$this->assertSame( 'OUT-7KQ2M9XP4A', chkm_pickup_pass_parse( 'out-7kq2m9xp4a' ) );
		$this->assertSame( 'OUT-7KQ2M9XP4A', chkm_pickup_pass_parse( 'OUT7KQ2M9XP4A' ), 'A scanner may drop the dash' );
		$this->assertSame( '', chkm_pickup_pass_parse( 'DOOR-7KQ2M9XP4A' ) );
		$this->assertSame( '', chkm_pickup_pass_parse( 'OUT-7KQ2' ) );
	}

	public function test_pickup_codes_have_six_characters_and_old_four_still_work() {
		$this->assertSame( 6, strlen( chkm_generate_pickup_code() ) );
		$this->assertSame( 'account_code', chkm_code_kind( '7KQ4MP' ), 'Six characters: told apart by lookup' );
		$this->assertSame( 'pickup', chkm_code_kind( '7KQ4' ), 'An older code still checks out today\'s children' );
		$this->assertSame( '7KQ4MP', chkm_normalize_pickup_code( '7kq-4mp' ) );
		$this->assertSame( '7KQ4', chkm_normalize_pickup_code( '7kq4' ) );
		$this->assertSame( '', chkm_normalize_pickup_code( '7KQ4M' ) );
		$this->assertSame( 'ok', chkm_checkout_decision( '7KQ4MP', '7kq 4mp', false ) );
		$this->assertSame( 'bad_code', chkm_checkout_decision( '7KQ4MP', '7KQ4', false ) );
	}

	public function test_activity_failure_counts_by_ten_minutes() {
		$event = (object) array( 'id' => 9 );
		$this->assertSame( chkm_activity_code_failure_key( $event, 1200 ), chkm_activity_code_failure_key( $event, 1799 ) );
		$this->assertNotSame( chkm_activity_code_failure_key( $event, 1799 ), chkm_activity_code_failure_key( $event, 1800 ) );
	}
}
