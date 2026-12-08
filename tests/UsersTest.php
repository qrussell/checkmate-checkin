<?php
use PHPUnit\Framework\TestCase;

final class UsersTest extends TestCase {

	private function ops( array $ctx ) {
		$ops = chkm_user_admin_ops( $ctx );
		sort( $ops );
		return $ops;
	}

	public function test_nobody_acts_on_their_own_account_or_an_administrator() {
		$this->assertSame( [], chkm_user_admin_ops( [ 'actor' => 'admin', 'self' => true, 'level' => 'member' ] ) );
		$this->assertSame( [], chkm_user_admin_ops( [ 'actor' => 'admin', 'level' => 'admin' ] ) );
		$this->assertSame( [], chkm_user_admin_ops( [ 'actor' => 'manager', 'level' => 'admin' ] ) );
		$this->assertSame( [], chkm_user_admin_ops( [ 'actor' => 'member', 'level' => 'member' ] ) );
	}

	public function test_manager_on_a_member() {
		$this->assertSame( [ 'lock', 'reset' ], $this->ops( [ 'actor' => 'manager', 'level' => 'member' ] ) );
		$this->assertSame( [ 'unlock' ], $this->ops( [ 'actor' => 'manager', 'level' => 'member', 'locked' => true ] ) );
	}

	public function test_only_administrators_set_access() {
		$this->assertNotContains( 'access', chkm_user_admin_ops( [ 'actor' => 'manager', 'level' => 'member' ] ) );
		$this->assertContains( 'access', chkm_user_admin_ops( [ 'actor' => 'admin', 'level' => 'member' ] ) );
		$this->assertContains( 'access', chkm_user_admin_ops( [ 'actor' => 'admin', 'level' => 'manager' ] ) );
	}

	public function test_manager_cannot_touch_managers_or_people_with_wordpress_roles() {
		$this->assertSame( [], chkm_user_admin_ops( [ 'actor' => 'manager', 'level' => 'manager' ] ) );
		$this->assertSame( [], chkm_user_admin_ops( [ 'actor' => 'manager', 'level' => 'member', 'wp_role' => true ] ) );
		$this->assertSame( [ 'access', 'lock', 'reset' ], $this->ops( [ 'actor' => 'admin', 'level' => 'member', 'wp_role' => true ] ) );
	}

	public function test_pending_accounts() {
		$this->assertSame( [ 'approve', 'decline', 'lock' ], $this->ops( [ 'actor' => 'manager', 'level' => 'member', 'pending' => true ] ) );
		// Someone with a WordPress role is approved, never deleted from here.
		$this->assertSame( [ 'access', 'approve', 'lock' ], $this->ops( [ 'actor' => 'admin', 'level' => 'member', 'pending' => true, 'wp_role' => true ] ) );
	}

	public function test_unconfirmed_email_gets_the_link_again_not_a_password_reset() {
		$this->assertSame( [ 'lock', 'resend' ], $this->ops( [ 'actor' => 'manager', 'level' => 'member', 'unverified' => true ] ) );
		$this->assertSame( [ 'unlock' ], $this->ops( [ 'actor' => 'manager', 'level' => 'member', 'unverified' => true, 'locked' => true ] ) );
	}

	public function test_wordpress_role_detection() {
		$this->assertFalse( chkm_has_wordpress_role( [ 'chkm_member' ] ) );
		$this->assertFalse( chkm_has_wordpress_role( [ 'subscriber', 'chkm_member' ] ) );
		$this->assertTrue( chkm_has_wordpress_role( [ 'editor', 'chkm_member' ] ) );
	}

	public function test_filters_and_history_words() {
		$this->assertSame( [ 'all', 'pending', 'unverified', 'locked', 'managers', 'members' ], array_keys( chkm_user_filters() ) );
		$this->assertSame( 'CheckMate access changed from Member to CheckMate Manager.', chkm_describe_user_log( 'access_changed', [ 'from' => 'member', 'to' => 'manager' ] ) );
		$this->assertSame( 'Account locked. Reason: spam', chkm_describe_user_log( 'account_locked', [ 'reason' => 'spam' ] ) );
	}
}
