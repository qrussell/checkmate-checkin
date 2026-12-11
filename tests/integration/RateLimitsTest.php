<?php
/**
 * Limits on guessing: wrong passwords per account and per visitor, and wrong
 * check-in codes per visitor.
 */
final class RateLimitsTest extends CHKM_Integration_TestCase {

	public function set_up() {
		parent::set_up();
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
	}

	public function tear_down() {
		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		parent::tear_down();
	}

	private function confirmed_user( $login, $password ) {
		return self::factory()->user->create(
			array(
				'user_login' => $login,
				'user_pass'  => $password,
				'user_email' => $login . '@example.org',
			)
		);
	}

	public function test_an_account_is_paused_after_too_many_wrong_passwords_and_its_owner_is_told() {
		$this->confirmed_user( 'maria', 'right-password' );

		for ( $i = 0; $i < CHKM_SIGNIN_USER_LIMIT; $i++ ) {
			$this->assertWPError( wp_authenticate( 'maria', 'wrong' ) );
		}
		$result = wp_authenticate( 'maria', 'right-password' );

		$this->assertWPError( $result, 'even the right password waits' );
		$this->assertSame( 'chkm_locked', $result->get_error_code() );
		$this->assertCount( 1, $this->sent_mail(), 'one email to the owner' );
		$this->assertSame( 'maria@example.org', $this->sent_mail()[0]['to'][0][0] );
	}

	public function test_other_accounts_still_sign_in_while_one_is_paused() {
		$this->confirmed_user( 'maria', 'right-password' );
		$sam = $this->confirmed_user( 'sam', 'sams-password' );
		for ( $i = 0; $i < CHKM_SIGNIN_USER_LIMIT; $i++ ) {
			wp_authenticate( 'maria', 'wrong' );
		}

		$this->assertSame( $sam, wp_authenticate( 'sam', 'sams-password' )->ID );
	}

	public function test_a_visitor_is_paused_after_many_wrong_passwords_across_accounts() {
		$this->confirmed_user( 'maria', 'right-password' );
		for ( $i = 0; $i < CHKM_SIGNIN_IP_LIMIT; $i++ ) {
			wp_authenticate( 'nobody' . $i, 'wrong' );
		}

		$this->assertTrue( chkm_signin_locked( 'maria' ) );
		$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
		$this->assertFalse( chkm_signin_locked( 'maria' ), 'another visitor is not affected' );
	}

	public function test_wrong_check_in_codes_are_limited_per_visitor() {
		for ( $i = 0; $i < CHKM_CODE_FAILURE_LIMIT - 1; $i++ ) {
			chkm_count_code_failure();
		}
		$this->assertFalse( chkm_code_failures_exceeded() );
		chkm_count_code_failure();
		$this->assertTrue( chkm_code_failures_exceeded() );

		$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
		$this->assertFalse( chkm_code_failures_exceeded(), 'another visitor is not affected' );
	}

	public function test_guest_check_ins_are_limited_per_visitor() {
		for ( $i = 0; $i < CHKM_GUEST_CHECKIN_RATE_LIMIT; $i++ ) {
			$this->assertFalse( chkm_guest_checkin_rate_limited() );
		}
		$this->assertTrue( chkm_guest_checkin_rate_limited() );
	}
}
