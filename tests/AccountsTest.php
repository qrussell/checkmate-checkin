<?php
use PHPUnit\Framework\TestCase;

final class AccountsTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['chkm_test_options'] = [];
	}

	public function test_sign_up_modes() {
		$this->assertSame( [ 'open', 'approval', 'invite' ], array_keys( chkm_signup_modes() ) );
		$this->assertTrue( chkm_signup_allowed( 'open', false ) );
		$this->assertTrue( chkm_signup_allowed( 'approval', false ) );
		$this->assertFalse( chkm_signup_allowed( 'invite', false ) );
		$this->assertTrue( chkm_signup_allowed( 'invite', true ) );
	}

	public function test_signin_settings_default_to_open_and_keep_the_saved_secret() {
		$this->assertSame( [ 'signup_mode' => 'open', 'google_client_id' => '', 'google_client_secret' => '', 'two_step' => 'optional' ], chkm_get_signin_settings() );
		$saved = [ 'google_client_secret' => 'GOCSPX-old' ];
		$clean = chkm_clean_signin_settings( [ 'signup_mode' => 'nonsense', 'google_client_id' => ' 123-abc.apps.googleusercontent.com<script>', 'google_client_secret' => '' ], $saved );
		$this->assertSame( 'open', $clean['signup_mode'] );
		$this->assertSame( '123-abc.apps.googleusercontent.comscript', $clean['google_client_id'] );
		$this->assertSame( 'GOCSPX-old', $clean['google_client_secret'] );
		$clean = chkm_clean_signin_settings( [ 'signup_mode' => 'invite', 'google_client_secret' => 'GOCSPX-new' ], $saved );
		$this->assertSame( 'invite', $clean['signup_mode'] );
		$this->assertSame( 'GOCSPX-new', $clean['google_client_secret'] );
		$this->assertSame( 'staff', chkm_clean_signin_settings( [ 'two_step' => 'staff' ], [] )['two_step'] );
		$this->assertSame( 'optional', chkm_clean_signin_settings( [ 'two_step' => 'all' ], [] )['two_step'] );
		$this->assertSame( [ 'signup_mode' => 'open', 'google_client_id' => '', 'google_client_secret' => '', 'two_step' => 'optional' ], chkm_clean_signin_settings( 'junk', [] ) );
	}

	public function test_pkce_matches_rfc_7636() {
		$this->assertSame( 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', chkm_pkce_challenge( 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk' ) );
	}

	public function test_google_auth_url_asks_for_code_with_pkce() {
		$url = chkm_google_auth_url( 'cid', 'https://example.org/checkmate/google/', 'st', 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk' );
		$this->assertStringStartsWith( CHKM_GOOGLE_AUTH_URL . '?', $url );
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
		$this->assertSame( 'cid', $q['client_id'] );
		$this->assertSame( 'https://example.org/checkmate/google/', $q['redirect_uri'] );
		$this->assertSame( 'code', $q['response_type'] );
		$this->assertSame( 'openid email profile', $q['scope'] );
		$this->assertSame( 'st', $q['state'] );
		$this->assertSame( 'S256', $q['code_challenge_method'] );
		$this->assertSame( 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', $q['code_challenge'] );
	}

	public function test_google_never_makes_a_second_account() {
		// Signed in: link, or refuse a Google account linked to someone else.
		$this->assertSame( 'linked', chkm_google_decision( 0, 0, 5, true, true ) );
		$this->assertSame( 'already', chkm_google_decision( 5, 5, 5, true, true ) );
		$this->assertSame( 'conflict', chkm_google_decision( 6, 0, 5, true, true ) );
		// Signed out.
		$this->assertSame( 'signin', chkm_google_decision( 5, 0, 0, false, false ) );
		$this->assertSame( 'unverified', chkm_google_decision( 0, 5, 0, false, true ) );
		$this->assertSame( 'confirm', chkm_google_decision( 0, 5, 0, true, true ) );
		$this->assertSame( 'confirm', chkm_google_decision( 0, 5, 0, true, false ) );
		$this->assertSame( 'link', chkm_google_decision( 0, 5, 0, true, false, true ) );
		$this->assertSame( 'unverified', chkm_google_decision( 0, 5, 0, false, true, true ) );
		$this->assertSame( 'signin', chkm_google_decision( 5, 6, 0, true, true, true ) );
		$this->assertSame( 'create', chkm_google_decision( 0, 0, 0, true, true ) );
		$this->assertSame( 'closed', chkm_google_decision( 0, 0, 0, true, false ) );
	}

	public function test_last_way_in_cannot_be_unlinked() {
		$this->assertTrue( chkm_can_unlink( true, 0 ) );
		$this->assertTrue( chkm_can_unlink( false, 1 ) );
		$this->assertFalse( chkm_can_unlink( false, 0 ) );
	}

	public function test_usernames_from_email() {
		$taken = [ 'jo.smith', 'jo.smith2' ];
		$exists = function ( $name ) use ( $taken ) {
			return in_array( $name, $taken, true );
		};
		$this->assertSame( 'jo.smith3', chkm_username_from_email( 'Jo.Smith@example.org', $exists ) );
		$this->assertSame( 'ann', chkm_username_from_email( 'ann@example.org', $exists ) );
		$this->assertSame( 'member', chkm_username_from_email( '+++@example.org', $exists ) );
	}

	public function test_password_length() {
		$this->assertNotSame( '', chkm_password_problem( 'short' ) );
		$this->assertSame( '', chkm_password_problem( 'long enough' ) );
	}

	public function test_schema_has_sign_in_and_privacy_tables() {
		$sql = implode( "\n", chkm_schema( 'wp_', '' ) );
		foreach ( [ 'user_logins', 'invites', 'access_grants' ] as $table ) {
			$this->assertStringContainsString( "CREATE TABLE wp_chkm_{$table} (", $sql );
			$this->assertContains( $table, chkm_table_names() );
		}
		$this->assertStringContainsString( 'UNIQUE KEY provider_account (provider,provider_uid)', $sql );
		$this->assertStringContainsString( 'token_hash char(64)', $sql );
		$this->assertStringContainsString( 'owner_id bigint(20) unsigned DEFAULT NULL', $sql );
	}

	public function test_google_redirect_problems_catch_what_google_refuses() {
		$this->assertSame( [], chkm_google_redirect_problems( 'https://church.example.org/checkmate/google/' ) );
		$this->assertSame( [], chkm_google_redirect_problems( 'http://localhost:8080/checkmate/google/' ) );
		$this->assertSame( [ 'http' ], chkm_google_redirect_problems( 'http://church.org/checkmate/google/' ) );
		$this->assertSame( [ 'http', 'ip' ], chkm_google_redirect_problems( 'http://192.168.1.20/checkmate/google/' ) );
		$this->assertSame( [ 'private_host' ], chkm_google_redirect_problems( 'https://church.local/?chkm_account=google' ) );
		$this->assertSame( [ 'private_host' ], chkm_google_redirect_problems( 'https://intranet/checkmate/google/' ) );
	}

	public function test_google_owns_only_gmail_and_its_workspace_domain() {
		$this->assertTrue( chkm_google_owns_email( 'Quentin@Gmail.com', '' ) );
		$this->assertTrue( chkm_google_owns_email( 'a@googlemail.com', '' ) );
		$this->assertTrue( chkm_google_owns_email( 'pastor@church.org', 'church.org' ) );
		$this->assertFalse( chkm_google_owns_email( 'pastor@church.org', '' ) );
		$this->assertFalse( chkm_google_owns_email( 'pastor@church.org', 'other.org' ) );
		$this->assertFalse( chkm_google_owns_email( 'a@gmail.com.evil.org', '' ) );
		$this->assertFalse( chkm_google_owns_email( 'nobody', '' ) );
	}
}
