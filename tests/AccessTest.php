<?php
use PHPUnit\Framework\TestCase;

final class AccessTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['chkm_test_options'] = [];
		$GLOBALS['chkm_test_user']    = 0;
	}

	public function test_access_settings_default_off_and_keep_the_saved_secret() {
		$this->assertSame( [ 'qr_only' => false, 'turnstile_site_key' => '', 'turnstile_secret' => '' ], chkm_get_access_settings() );
		$saved = [ 'qr_only' => true, 'turnstile_site_key' => 'k', 'turnstile_secret' => '0x4AAA-secret' ];
		$clean = chkm_clean_access_settings( [ 'qr_only' => '1', 'turnstile_site_key' => ' 0x4AAAAAAA<b>', 'turnstile_secret' => '' ], $saved );
		$this->assertSame( [ 'qr_only' => true, 'turnstile_site_key' => '0x4AAAAAAAb', 'turnstile_secret' => '0x4AAA-secret' ], $clean );
		$this->assertFalse( chkm_clean_access_settings( [], $saved )['qr_only'] );
		$this->assertSame( 'new', chkm_clean_access_settings( [ 'turnstile_secret' => 'new' ], $saved )['turnstile_secret'] );
		$this->assertSame( [ 'qr_only' => false, 'turnstile_site_key' => '', 'turnstile_secret' => '' ], chkm_clean_access_settings( 'junk', [] ) );
	}

	public function test_access_key_is_kept_until_regenerated() {
		$key = chkm_get_access_key();
		$this->assertTrue( chkm_is_well_formed_key( $key ) );
		$this->assertSame( $key, chkm_get_access_key() );
		$this->assertNotSame( chkm_get_secret_key(), $key );
		$new = chkm_regenerate_access_key();
		$this->assertNotSame( $key, $new );
		$this->assertSame( $new, chkm_get_access_key() );
	}

	public function test_pass_depends_on_key_and_salt_and_is_not_the_key() {
		$key  = str_repeat( 'K', CHKM_KEY_LENGTH );
		$pass = chkm_pass_for_key( $key, 'salt' );
		$this->assertSame( 40, strlen( $pass ) );
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{40}$/', $pass );
		$this->assertSame( $pass, chkm_pass_for_key( $key, 'salt' ) );
		$this->assertNotSame( $pass, chkm_pass_for_key( str_repeat( 'L', CHKM_KEY_LENGTH ), 'salt' ) );
		$this->assertNotSame( $pass, chkm_pass_for_key( $key, 'other salt' ) );
		$this->assertStringNotContainsString( $key, $pass );
	}

	public function test_qr_only_links_carry_the_key() {
		$key = str_repeat( 'K', CHKM_KEY_LENGTH );
		update_option( 'permalink_structure', '/%postname%/' );
		$this->assertSame( 'https://example.org/checkmate/go/' . $key . '/', chkm_access_link( 'signin', true, $key ) );
		$this->assertSame( 'https://example.org/checkmate/go/' . $key . '/signup/', chkm_access_link( 'signup', true, $key ) );
		update_option( 'permalink_structure', '' );
		$this->assertSame( 'https://example.org/?chkm_go=' . $key, chkm_access_link( 'signin', true, $key ) );
		$this->assertSame( 'https://example.org/?chkm_go=' . $key . '&chkm_to=signup', chkm_access_link( 'signup', true, $key ) );
	}

	public function test_everyone_has_access_while_qr_only_is_off() {
		$this->assertTrue( chkm_visitor_has_access() );
		$this->assertFalse( chkm_qr_only() );
		$this->assertFalse( chkm_turnstile_ready() );
		update_option( CHKM_ACCESS_OPTION, [ 'turnstile_site_key' => 'a', 'turnstile_secret' => 'b' ] );
		$this->assertTrue( chkm_turnstile_ready() );
	}

	public function test_qr_code_is_drawn_on_the_server() {
		$url = 'https://example.org/checkmate/go/' . str_repeat( 'K', CHKM_KEY_LENGTH ) . '/signup/';
		$svg = chkm_qr_svg( $url, 200, 'Create "your" account' );
		// 71 bytes at level M is version 5: 37 modules plus a 2-module quiet zone each side.
		$this->assertStringStartsWith( '<svg ', $svg );
		$this->assertStringContainsString( 'viewBox="0 0 41 41"', $svg );
		$this->assertStringContainsString( 'width="200"', $svg );
		$this->assertStringContainsString( 'aria-label="Create &quot;your&quot; account"', $svg );
		// Finder pattern: the top-left module of the code is dark.
		$this->assertStringContainsString( 'M2 2h1v1h-1z', $svg );
		$this->assertSame( '', chkm_qr_svg( str_repeat( 'a', 214 ), 200, 'x' ), 'too long for versions 1-10: left to the browser' );
	}

	public function test_workspace_link_carries_its_key() {
		$key = str_repeat( 'W', CHKM_KEY_LENGTH );
		$ws  = (object) [ 'secret_key' => $key ];
		update_option( 'permalink_structure', '/%postname%/' );
		$this->assertSame( 'https://example.org/checkmate/ws/' . $key . '/', chkm_workspace_link( $ws ) );
		update_option( 'permalink_structure', '' );
		$this->assertSame( 'https://example.org/?chkm_ws=' . $key, chkm_workspace_link( $ws ) );
		$this->assertSame( '', chkm_workspace_link( (object) [ 'secret_key' => 'short' ] ) );
	}

	public function test_workspace_join_link_opens_sign_up() {
		$key = str_repeat( 'J', CHKM_KEY_LENGTH );
		$ws  = (object) [ 'secret_key' => $key ];
		update_option( 'permalink_structure', '/%postname%/' );
		$this->assertSame( 'https://example.org/checkmate/ws/' . $key . '/join/', chkm_workspace_link( $ws, 'join' ) );
		update_option( 'permalink_structure', '' );
		$this->assertSame( 'https://example.org/?chkm_ws=' . $key . '&chkm_ws_to=join', chkm_workspace_link( $ws, 'join' ) );
		$this->assertSame( '', chkm_workspace_link( (object) [ 'secret_key' => 'short' ], 'join' ) );
	}
}
