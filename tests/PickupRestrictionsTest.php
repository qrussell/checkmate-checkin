<?php
use PHPUnit\Framework\TestCase;

class PickupRestrictionsTest extends TestCase {
	public function test_only_staff_confirm() {
		$this->assertFalse( chkm_restriction_confirmed( (object) array( 'blocked' => 1, 'block_state' => '' ) ) );
		$this->assertTrue( chkm_restriction_confirmed( (object) array( 'blocked' => 1, 'block_state' => 'confirmed' ) ) );
		$this->assertFalse( chkm_restriction_confirmed( (object) array( 'blocked' => 0, 'block_state' => 'confirmed' ) ) );
	}

	public function test_a_parent_withdraws_only_their_own_unreviewed_request() {
		$mine = (object) array( 'blocked' => 1, 'block_state' => '', 'added_by' => 7 );
		$this->assertTrue( chkm_may_withdraw_restriction( $mine, 7 ) );
		$this->assertFalse( chkm_may_withdraw_restriction( $mine, 8 ), 'the other parent can not take it off' );
		$this->assertFalse( chkm_may_withdraw_restriction( $mine, 0 ) );
		$mine->block_state = 'confirmed';
		$this->assertFalse( chkm_may_withdraw_restriction( $mine, 7 ), 'once confirmed, only staff' );
		$this->assertFalse( chkm_may_withdraw_restriction( (object) array( 'blocked' => 0, 'added_by' => 7 ), 7 ) );
	}
}
