<?php
use PHPUnit\Framework\TestCase;

final class CoparentsTest extends TestCase {

	public function test_only_the_invited_address_can_join() {
		$this->assertSame( 'wrong_email', chkm_coparent_join_decision( false, null, false, 5 ) );
		$this->assertSame( 'wrong_email', chkm_coparent_join_decision( false, 5, false, 5 ) );
		$this->assertSame( 'ok', chkm_coparent_join_decision( true, null, false, 5 ) );
	}

	public function test_joining_never_splits_or_swallows_a_family() {
		$this->assertSame( 'already', chkm_coparent_join_decision( true, 5, false, 5 ) );
		// An empty household they set up by mistake gives way to the shared one.
		$this->assertSame( 'ok_replace', chkm_coparent_join_decision( true, 3, true, 5 ) );
		// One with people in it is never dropped.
		$this->assertSame( 'has_household', chkm_coparent_join_decision( true, 3, false, 5 ) );
	}

	public function test_leaving_keeps_someone_in_charge() {
		$this->assertSame( 'remove_coparent', chkm_household_leave_plan( false, [ 7, 9 ], 9 )['action'] );
		$this->assertSame(
			[
				'action'    => 'transfer',
				'new_owner' => 7,
			],
			chkm_household_leave_plan( true, [ '7', 9 ], 2 )
		);
		$this->assertSame( 'refuse', chkm_household_leave_plan( true, [], 2 )['action'] );
		$this->assertSame( 'refuse', chkm_household_leave_plan( true, [ 2, 0 ], 2 )['action'] );
	}

	public function test_schema_has_coparents_and_household_invites() {
		$sql = implode( "\n", chkm_schema( 'wp_', '' ) );
		$this->assertStringContainsString( 'co_parent tinyint(1) NOT NULL DEFAULT 0,', $sql );
		$this->assertStringContainsString( "email varchar(191) NOT NULL DEFAULT '',\n  name varchar(191)", $sql );
		$this->assertStringContainsString( 'household_id bigint(20) unsigned DEFAULT NULL,
  role_key', $sql );
		$this->assertStringContainsString( 'KEY household_id (household_id)
) ', $sql );
	}
}
