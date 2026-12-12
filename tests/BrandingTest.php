<?php
/**
 * Branding colors: cleaning, picking a theme color, readable text.
 */

use PHPUnit\Framework\TestCase;

final class BrandingTest extends TestCase {

	public function test_clean_hex() {
		$this->assertSame( '#aabbcc', chkm_clean_hex( '#ABC' ) );
		$this->assertSame( '#2f6fde', chkm_clean_hex( ' #2F6FDE ' ) );
		$this->assertSame( '', chkm_clean_hex( 'red' ) );
		$this->assertSame( '', chkm_clean_hex( '#12345' ) );
		$this->assertSame( '', chkm_clean_hex( '#2f6fde;}body{x' ) );
	}

	public function test_colors_typed_as_hex_or_rgb() {
		$this->assertSame( '#2f6fde', chkm_parse_color( '#2F6FDE' ) );
		$this->assertSame( '#2f6fde', chkm_parse_color( '2f6fde' ) );
		$this->assertSame( '#22ccdd', chkm_parse_color( '#2cd' ) );
		$this->assertSame( '#2f6fde', chkm_parse_color( 'rgb(47, 111, 222)' ) );
		$this->assertSame( '#2f6fde', chkm_parse_color( 'rgba(47,111,222,0.5)' ) );
		$this->assertSame( '#2f6fde', chkm_parse_color( '47 111 222' ) );
		$this->assertSame( '', chkm_parse_color( 'rgb(300, 0, 0)' ) );
		$this->assertSame( '', chkm_parse_color( 'blue' ) );
		$this->assertSame( '#2f6fde', chkm_clean_branding( [ 'source' => 'site_logo', 'primary' => 'rgb(47,111,222)' ] )['primary'] );
		$this->assertSame( 'site_logo', chkm_clean_branding( [ 'source' => 'site_logo' ] )['source'] );
	}

	public function test_clean_branding_defaults() {
		$site = chkm_clean_branding( [ 'source' => 'inherit' ] );
		$this->assertSame( 'default', $site['source'] );
		$org = chkm_clean_branding( [], true );
		$this->assertSame( 'inherit', $org['source'] );
		$this->assertTrue( $org['show_name'] );
		$this->assertFalse( chkm_clean_branding( [ 'show_name' => '0' ] )['show_name'] );
	}

	public function test_pick_brand_color_prefers_named_colors() {
		$this->assertSame( '#503aa8', chkm_pick_brand_color( [ 'base' => '#ffffff', 'contrast' => '#111111', 'accent-1' => '#ffee58', 'accent-3' => '#503aa8' ] ) );
		$this->assertSame( '#0b6e4f', chkm_pick_brand_color( [ 'base' => '#ffffff', 'primary' => '#0b6e4f', 'accent' => '#503aa8' ] ) );
		$this->assertSame( '', chkm_pick_brand_color( [ 'base' => '#ffffff', 'contrast' => '#000000', 'gray' => '#777777' ] ) );
	}

	public function test_readable_on_white() {
		$this->assertSame( '#2f6fde', chkm_readable_on_white( '#2f6fde' ) );
		$dark = chkm_readable_on_white( '#ffd25a' );
		$this->assertGreaterThanOrEqual( 4.5, 1.05 / ( chkm_luminance( $dark ) + 0.05 ) );
	}

	public function test_ink_for() {
		$this->assertSame( '#ffffff', chkm_ink_for( '#2f6fde' ) );
		$this->assertSame( '#10131a', chkm_ink_for( '#ffd25a' ) );
		$this->assertSame( '#10131a', chkm_ink_for( '#ffffff' ) );
	}
}
