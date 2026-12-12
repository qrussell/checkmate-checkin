<?php
/**
 * The home screen icon: the color behind the logo.
 */

use PHPUnit\Framework\TestCase;

final class AppIconTest extends TestCase {

	protected function setUp(): void {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'PHP GD is not installed (the e2e tests cover the icons).' );
		}
	}

	private function image( $w, $h, array $bg, array $fg, $alpha_bg = 0 ) {
		$img = imagecreatetruecolor( $w, $h );
		imagealphablending( $img, false );
		imagefill( $img, 0, 0, imagecolorallocatealpha( $img, $bg[0], $bg[1], $bg[2], $alpha_bg ) );
		imagefilledrectangle( $img, (int) ( $w / 4 ), (int) ( $h / 4 ), (int) ( $w * 3 / 4 ), (int) ( $h * 3 / 4 ), imagecolorallocatealpha( $img, $fg[0], $fg[1], $fg[2], 0 ) );
		return $img;
	}

	public function test_solid_logo_keeps_its_own_background() {
		$this->assertSame( '#faf0c8', chkm_app_icon_background( $this->image( 80, 40, array( 250, 240, 200 ), array( 20, 90, 60 ) ), '#3b1166' ) );
	}

	public function test_see_through_dark_logo_goes_on_white() {
		$this->assertSame( '#ffffff', chkm_app_icon_background( $this->image( 80, 40, array( 0, 0, 0 ), array( 30, 40, 120 ), 127 ), '#3b1166' ) );
	}

	public function test_see_through_light_logo_goes_on_the_top_bar_color() {
		$this->assertSame( '#3b1166', chkm_app_icon_background( $this->image( 80, 40, array( 0, 0, 0 ), array( 255, 255, 255 ), 127 ), '#3b1166' ) );
	}
}
