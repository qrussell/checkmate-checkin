<?php
/**
 * Accounts: confirming an email, the pre-takeover fix (an unconfirmed
 * account's password is cleared when the real owner proves the email), and
 * what password sign-in lets through.
 */
final class AccountsTest extends CHKM_Integration_TestCase {

	private function sign_up( $email = 'maria@example.org', $password = 'attacker-pass-123' ) {
		$id = chkm_create_account(
			array(
				'first_name' => 'Maria',
				'last_name'  => 'Diaz',
				'email'      => $email,
				'password'   => $password,
			),
			false,
			false
		);
		$this->assertIsInt( $id );
		return $id;
	}

	/** The token in the confirmation link of the last email sent. */
	private function token_from_last_mail() {
		$mail = $this->sent_mail();
		$this->assertNotEmpty( $mail, 'a confirmation email was sent' );
		$this->assertSame( 1, preg_match( '/chkm_verify=([0-9]+\.[A-Za-z0-9]+)/', end( $mail )['body'], $m ), 'link in the email' );
		return $m[1];
	}

	public function test_password_sign_up_is_unconfirmed_until_the_emailed_link_is_opened() {
		$id = $this->sign_up();
		$this->assertSame( 'unverified', chkm_account_hold( $id ) );
		$this->assertContains( 'chkm_member', get_userdata( $id )->roles );

		$user = chkm_verify_email( $this->token_from_last_mail() );

		$this->assertSame( $id, $user->ID );
		$this->assertSame( '', chkm_account_hold( $id ) );
	}

	public function test_a_wrong_or_expired_link_confirms_nothing() {
		$id    = $this->sign_up();
		$token = $this->token_from_last_mail();

		$this->assertNull( chkm_verify_email( $id . '.wrongtoken' ) );
		$this->assertNull( chkm_verify_email( 'garbage' ) );
		list( $hash ) = explode( '|', get_user_meta( $id, 'chkm_unverified', true ) );
		update_user_meta( $id, 'chkm_unverified', $hash . '|' . ( time() - 1 ) );
		$this->assertNull( chkm_verify_email( $token ), 'expired' );
		$this->assertSame( 'unverified', chkm_account_hold( $id ) );
	}

	public function test_the_same_email_cannot_sign_up_twice() {
		$this->sign_up();
		$again = chkm_create_account( array( 'email' => 'MARIA@example.org', 'password' => 'x' ), false, false );
		$this->assertWPError( $again );
		$this->assertSame( 'exists', $again->get_error_code() );
	}

	public function test_password_sign_in_is_refused_until_the_email_is_confirmed() {
		$this->sign_up();
		$result = wp_authenticate( 'maria@example.org', 'attacker-pass-123' );
		$this->assertWPError( $result );
		$this->assertSame( 'chkm_unverified', $result->get_error_code() );
	}

	public function test_proving_the_email_clears_a_password_someone_else_may_have_set() {
		$id = $this->sign_up();
		$sessions = WP_Session_Tokens::get_instance( $id );
		$sessions->create( time() + HOUR_IN_SECONDS );

		$this->assertTrue( chkm_confirm_email_by_proof( get_userdata( $id ), 'code' ) );

		$this->assertSame( '', chkm_account_hold( $id ) );
		$this->assertFalse( wp_check_password( 'attacker-pass-123', get_userdata( $id )->user_pass, $id ), 'old password no longer works' );
		$this->assertSame( array(), $sessions->get_all(), 'every device signed out' );
		$this->assertNotEmpty( get_user_meta( $id, 'chkm_no_password', true ) );
	}

	public function test_proof_does_nothing_to_an_account_that_is_already_confirmed() {
		$id = $this->sign_up();
		chkm_verify_email( $this->token_from_last_mail() );

		$this->assertFalse( chkm_confirm_email_by_proof( get_userdata( $id ), 'google' ) );
		$this->assertTrue( wp_check_password( 'attacker-pass-123', get_userdata( $id )->user_pass, $id ), 'password kept' );
	}

	public function test_accounts_waiting_for_approval_get_the_member_role_only_when_approved() {
		$id = chkm_create_account( array( 'email' => 'new@example.org', 'password' => '' ), true, true );

		$this->assertSame( 'pending', chkm_account_hold( $id ) );
		$this->assertSame( array(), get_userdata( $id )->roles );
		$this->assertContains( $id, wp_list_pluck( chkm_pending_accounts(), 'ID' ) );

		$this->assertTrue( chkm_approve_account( $id ) );
		$this->assertSame( '', chkm_account_hold( $id ) );
		$this->assertSame( array( 'chkm_member' ), get_userdata( $id )->roles );
		$this->assertFalse( chkm_approve_account( $id ), 'only once' );
	}

	public function test_a_locked_account_cannot_sign_in_even_with_the_right_password() {
		$id = $this->sign_up();
		chkm_verify_email( $this->token_from_last_mail() );
		update_user_meta( $id, 'chkm_locked', 1 );

		$result = wp_authenticate( 'maria@example.org', 'attacker-pass-123' );
		$this->assertWPError( $result );
		$this->assertSame( 'chkm_locked_account', $result->get_error_code() );
	}

	public function test_googles_return_address_hands_over_to_admin_post() {
		// The return page is a front-end address that host caches stand in front of;
		// the sign-in itself happens on admin-post.php, like the emailed code.
		$_GET     = array(
			'state' => 'abcDEF123',
			'code'  => '4/0AbC-x_y',
			'scope' => 'email',
		);
		$location = '';
		$catch    = function ( $to ) use ( &$location ) {
			$location = $to;
			throw new RuntimeException( 'redirected' );
		};
		add_filter( 'wp_redirect', $catch );
		try {
			chkm_bounce_google_return();
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'redirected', $e->getMessage() );
		}
		remove_filter( 'wp_redirect', $catch );
		$_GET = array();
		$this->assertStringStartsWith( admin_url( 'admin-post.php' ), $location );
		parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $q );
		$this->assertSame( 'chkm_google_return', $q['action'] );
		$this->assertSame( 'abcDEF123', $q['state'] );
		$this->assertSame( '4/0AbC-x_y', $q['code'] );
		$this->assertArrayNotHasKey( 'scope', $q );
		$this->assertSame( 10, has_action( 'admin_post_nopriv_chkm_google_return', 'chkm_finish_google' ) );
	}
}
