<?php
/**
 * QR posters: themes, colors from a logo, text fitting, drawings.
 */

use PHPUnit\Framework\TestCase;

final class PostersTest extends TestCase {

	private function event( $title, $preset = 'general' ) {
		return (object) [
			'id'              => 7,
			'title'           => $title,
			'preset'          => $preset,
			'workspace_id'    => 0,
			'organization_id' => 0,
		];
	}

	public function test_auto_theme_from_name_and_kind() {
		$this->assertSame( 'vbs', chkm_poster_auto_theme( $this->event( 'VBS 2027: Ocean Quest', 'kids' ) ) );
		$this->assertSame( 'youth', chkm_poster_auto_theme( $this->event( 'Youth Night' ) ) );
		$this->assertSame( 'volunteers', chkm_poster_auto_theme( $this->event( 'Sunday serving' ) ) );
		$this->assertSame( 'small_groups', chkm_poster_auto_theme( $this->event( 'Wednesday Small Group' ) ) );
		$this->assertSame( 'celebration', chkm_poster_auto_theme( $this->event( 'Fall Festival' ) ) );
		$this->assertSame( 'kids_church', chkm_poster_auto_theme( $this->event( "Kid's Kingdom", 'kids' ) ) );
		// Not a ready-made program: the simple poster.
		$this->assertSame( 'simple', chkm_poster_auto_theme( $this->event( 'Board Meeting' ) ) );
	}

	private function workspace( $name, $type ) {
		return (object) [
			'id'              => 3,
			'name'            => $name,
			'ws_type'         => $type,
			'organization_id' => 0,
		];
	}

	public function test_workspace_auto_theme_from_name_and_type() {
		$this->assertSame( 'kids_church', chkm_workspace_poster_auto_theme( $this->workspace( "Kid's Kingdom", 'kids' ) ) );
		$this->assertSame( 'vbs', chkm_workspace_poster_auto_theme( $this->workspace( 'Summer Camp', 'event' ) ) );
		$this->assertSame( 'volunteers', chkm_workspace_poster_auto_theme( $this->workspace( 'Greeters', 'volunteer' ) ) );
		$this->assertSame( 'celebration', chkm_workspace_poster_auto_theme( $this->workspace( 'Retreat 2027', 'event' ) ) );
		$this->assertSame( 'small_groups', chkm_workspace_poster_auto_theme( $this->workspace( 'Wednesday nights', 'attendance' ) ) );
		$this->assertSame( 'simple', chkm_workspace_poster_auto_theme( $this->workspace( 'Board', 'custom' ) ) );
	}

	public function test_workspace_poster_words_for_sign_in_and_sign_up() {
		$theme = chkm_poster_themes()['kids_church'];
		$ws    = $this->workspace( "Kid's Kingdom", 'kids' );
		$in    = chkm_workspace_poster_texts( $ws, 'signin', $theme, 'Grace Church' );
		$join  = chkm_workspace_poster_texts( $ws, 'join', $theme, 'Grace Church' );
		$this->assertSame( "Kid's Kingdom", $in['title'] );
		$this->assertSame( 'Sign in', $in['step3'] );
		$this->assertSame( $theme['ribbon'], $in['ribbon'] );
		$this->assertSame( 'Sign up', $join['step3'] );
		$this->assertSame( 'New here? Join us!', $join['ribbon'] );
		$this->assertStringContainsString( 'sign up', $join['scan'] );
		$this->assertSame( 'Add your kids, then check in', $join['step4b'] );
		$this->assertSame( 'Grace Church', $join['footer'] );
		// The simple poster has no ribbon, whichever link it is for.
		$this->assertSame( '', chkm_workspace_poster_texts( $ws, 'join', chkm_poster_themes()['simple'], 'x' )['ribbon'] );
	}

	public function test_front_door_poster_words() {
		$kids = chkm_site_poster_texts( chkm_poster_themes()['kids_church'], 'Grace Church' );
		$this->assertSame( 'Check in here', $kids['title'] );
		$this->assertSame( 'Pick your kids or fill out the form', $kids['step4b'] );
		$this->assertStringContainsString( 'Grace Church', $kids['welcome'] );
		$all = chkm_site_poster_texts( chkm_poster_themes()['celebration'], 'Grace Church' );
		$this->assertSame( 'Pick your name or fill out the form', $all['step4b'] );
	}

	public function test_style_is_cleaned() {
		$style = chkm_poster_clean_style( [ 'layout' => 'bold', 'colors' => 'custom', 'custom' => [ '#ABC', 'nope', '#123456', '#ffffff', '#000000' ] ] );
		$this->assertSame( 'bold', $style['layout'] );
		$this->assertSame( 'custom', $style['colors'] );
		$this->assertSame( [ '#aabbcc', '#123456' ], $style['custom'] );
		$this->assertSame( [ '#aabbcc', '#123456' ], chkm_poster_start_colors( $style ) );
		$bad = chkm_poster_clean_style( [ 'layout' => 'x', 'colors' => 'y' ] );
		$this->assertSame( [ 'playful', 'brand' ], [ $bad['layout'], $bad['colors'] ] );
	}

	public function test_picked_colors_come_first() {
		$brand = [ 'source' => 'custom', 'primary' => '#5c2d78', 'header' => '#5c2d78' ];
		$c     = chkm_poster_colors( $brand, '', [ '#1b8a3a', '#e0457b' ] );
		$this->assertSame( '#1b8a3a', $c['c1'] );
		$this->assertSame( '#e0457b', $c['c2'] );
		$this->assertNotSame( '#5c2d78', $c['c3'] );
	}

	public function test_every_theme_drawing_exists() {
		foreach ( chkm_poster_themes() as $key => $theme ) {
			foreach ( array_merge( $theme['sides'], $theme['title'] ) as $p ) {
				$this->assertNotSame( '', chkm_art_motif( $p[0] ), "$key: {$p[0]}" );
			}
		}
		foreach ( [ 'crown', 'camera', 'i_phone', 'i_qr', 'i_form', 'i_done' ] as $name ) {
			$this->assertNotSame( '', chkm_art_motif( $name ), $name );
		}
	}

	public function test_hsl_round_trip_and_mix() {
		$hsl = chkm_hex_hsl( '#2f6fde' );
		$this->assertSame( '#2f6fde', chkm_hsl_hex( $hsl[0], $hsl[1], $hsl[2] ) );
		$this->assertSame( '#808080', chkm_mix_hex( '#ffffff', '#000000', 0.5 ) );
		$this->assertSame( '#ffffff', chkm_mix_hex( '#ffffff', '#000000', 1 ) );
	}

	public function test_colors_fill_up_to_three_distinct() {
		$brand = [
			'source'  => 'custom',
			'primary' => '#5c2d78',
			'header'  => '#5c2d78',
		];
		$c     = chkm_poster_colors( $brand, '' );
		$this->assertSame( '#5c2d78', $c['c1'] );
		$this->assertNotSame( $c['c1'], $c['c2'] );
		$this->assertNotSame( $c['c2'], $c['c3'] );
		$this->assertMatchesRegularExpression( '/^#[0-9a-f]{6}$/', $c['dark'] );
	}

	public function test_fit_shrinks_long_titles_to_two_lines() {
		list( $size, $lines ) = chkm_poster_fit( 'Kids Club', [ 92, 72, 56 ], 600, 2, 0.62, 72 );
		$this->assertSame( 92, $size );
		$this->assertCount( 1, $lines );
		list( $size, $lines ) = chkm_poster_fit( 'Wednesday Night Bible Study and Dinner', [ 92, 72, 56, 42 ], 600, 2, 0.62, 72 );
		$this->assertLessThanOrEqual( 72, $size );
		$this->assertLessThanOrEqual( 2, count( $lines ) );
	}

	public function test_finish_replaces_color_names() {
		$col = chkm_poster_colors( [ 'source' => 'default', 'primary' => '#2f6fde', 'header' => '#2f6fde' ], '' );
		$svg = chkm_poster_finish( '<svg>' . chkm_art_motif( 'church' ) . chkm_art_motif( 'camera', 'dark' ) . '</svg>', $col );
		$this->assertStringNotContainsString( 'var(--', $svg );
	}
}
