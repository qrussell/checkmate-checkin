<?php
use PHPUnit\Framework\TestCase;

final class PageCacheTest extends TestCase {

	public function test_wordpress_no_cache_headers_are_fine() {
		$this->assertSame( [], chkm_page_cache_header_problems( [ 'cache-control' => 'no-cache, must-revalidate, max-age=0, no-store, private', 'cf-cache-status' => 'DYNAMIC' ] ) );
		$this->assertSame( [], chkm_page_cache_header_problems( [] ) );
		$this->assertSame( [], chkm_page_cache_header_problems( [ 'cf-cache-status' => 'BYPASS', 'age' => '0' ] ) );
	}

	public function test_a_cdn_copy_or_long_cache_header_is_a_problem() {
		// What acocg.org's Cloudflare sent for /checkmate/app/.
		$this->assertSame( [ 'cdn_hit', 'long_cache' ], chkm_page_cache_header_problems( [ 'cache-control' => 'public, max-age=2678400', 'cf-cache-status' => 'HIT', 'age' => '2' ] ) );
		$this->assertSame( [ 'long_cache' ], chkm_page_cache_header_problems( [ 'cache-control' => 'public, max-age=2678400', 'cf-cache-status' => 'MISS' ] ) );
		$this->assertSame( [ 'long_cache' ], chkm_page_cache_header_problems( [ 'cache-control' => 'public, s-maxage=600, max-age=60' ] ) );
		$this->assertSame( [ 'cdn_hit' ], chkm_page_cache_header_problems( [ 'x-cache' => 'HIT from varnish' ] ) );
		$this->assertSame( [ 'cdn_hit' ], chkm_page_cache_header_problems( [ 'age' => '120' ] ) );
	}

	public function test_only_checkmate_pages_skip_the_cache_and_never_googles_return_address() {
		$this->assertTrue( chkm_is_cache_skip_path( 'checkmate/app/' ) );
		$this->assertTrue( chkm_is_cache_skip_path( '/checkmate/account/' ) );
		$this->assertTrue( chkm_is_cache_skip_path( 'checkmate/go/abc/signup/' ) );
		$this->assertTrue( chkm_is_cache_skip_path( 'checkmate/0123456789abcdef0123456789abcdef/' ) );
		$this->assertFalse( chkm_is_cache_skip_path( 'checkmate/google/' ) );
		$this->assertFalse( chkm_is_cache_skip_path( 'checkmate/google' ) );
		$this->assertFalse( chkm_is_cache_skip_path( 'checkmate/app/sw.js' ) );
		$this->assertFalse( chkm_is_cache_skip_path( 'checkmate/app/sw/' ) );
		$this->assertFalse( chkm_is_cache_skip_path( 'checkmate/app/manifest.webmanifest' ) );
		$this->assertFalse( chkm_is_cache_skip_path( '/' ) );
		$this->assertFalse( chkm_is_cache_skip_path( 'about/checkmate/' ) );
	}

	public function test_links_carry_nocache_only_when_the_check_found_it_needed() {
		$GLOBALS['chkm_test_options'] = [];
		$this->assertSame( 'https://x.test/checkmate/app/', chkm_cache_skip_home_url( 'https://x.test/checkmate/app/', 'checkmate/app/' ) );
		$GLOBALS['chkm_test_options'] = [ 'chkm_cache_skip' => [ 'arg' => 'nocache', 'checked' => 1 ] ];
		$this->assertSame( 'https://x.test/checkmate/app/?nocache=1', chkm_cache_skip_home_url( 'https://x.test/checkmate/app/', 'checkmate/app/' ) );
		$this->assertSame( 'https://x.test/checkmate/google/', chkm_cache_skip_home_url( 'https://x.test/checkmate/google/', 'checkmate/google/' ) );
		$this->assertSame( 'https://x.test/', chkm_cache_skip_home_url( 'https://x.test/', '/' ) );
		$GLOBALS['chkm_raw_links'] = true;
		$this->assertSame( 'https://x.test/checkmate/app/', chkm_cache_skip_home_url( 'https://x.test/checkmate/app/', 'checkmate/app/' ) );
		unset( $GLOBALS['chkm_raw_links'] );
		$GLOBALS['chkm_test_options'] = [];
	}

	public function test_checkmate_pages_on_the_sites_other_name_move_to_its_address() {
		// acocg.org answered CheckMate pages for www.acocg.org, so sign-in cookies (on www) never applied there.
		$this->assertSame( 'https://example.org/checkmate/app/?nocache=1', chkm_site_host_url( 'www.example.org', '/checkmate/app/?nocache=1' ) );
		$this->assertSame( 'https://example.org/checkmate/account/', chkm_site_host_url( 'WWW.example.org', '/checkmate/account/' ) );
		$this->assertSame( 'https://example.org/?chkm_account=google&state=a', chkm_site_host_url( 'www.example.org', '/?chkm_account=google&state=a' ) );
		$this->assertSame( '', chkm_site_host_url( 'example.org', '/checkmate/app/' ), 'already there' );
		$this->assertSame( '', chkm_site_host_url( 'www.example.org', '/about/' ), 'not a CheckMate page: WordPress handles it' );
		$this->assertSame( '', chkm_site_host_url( 'evil.test', '/checkmate/app/' ), 'never to or from another site' );
		$this->assertSame( '', chkm_site_host_url( 'www.example.org.evil.test', '/checkmate/app/' ) );
		$this->assertSame( '', chkm_site_host_url( '', '/checkmate/app/' ) );
	}
}
