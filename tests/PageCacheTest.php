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
}
