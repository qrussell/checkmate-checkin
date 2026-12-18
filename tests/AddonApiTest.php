<?php
/**
 * The add-on API: version checks, and every hook in docs/ADDON-API.md still
 * fired somewhere in CheckMate's code.
 *
 * @package CheckMate
 */

use PHPUnit\Framework\TestCase;

class AddonApiTest extends TestCase {

	public function test_version_checks() {
		$this->assertSame( '', chkm_addon_problem( '0.1.0-beta.22', 1, '0.1.0-beta.22', 1 ) );
		$this->assertSame( '', chkm_addon_problem( '', 1, '0.1.0', 1 ) );
		$this->assertSame( '', chkm_addon_problem( '0.1.0-beta.22', 1, '0.1.0', 1 ), 'a final release is newer than its betas' );
		$this->assertSame( 'core_too_old', chkm_addon_problem( '0.1.0-beta.23', 1, '0.1.0-beta.22', 1 ) );
		$this->assertSame( 'api_too_old', chkm_addon_problem( '', 2, '0.2.0', 1 ) );
		$this->assertSame( 'api_too_new', chkm_addon_problem( '', 1, '0.2.0', 2 ) );
	}

	public function test_every_documented_hook_is_still_there() {
		$root = dirname( __DIR__ );
		$doc  = (string) file_get_contents( $root . '/docs/ADDON-API.md' );
		preg_match_all( '/^\| `(chkm_[a-z_{}]+)` \| (action|filter) \|/m', $doc, $m, PREG_SET_ORDER );
		$this->assertGreaterThan( 20, count( $m ), 'the hook table was read' );

		$code = '';
		$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			$path = str_replace( '\\', '/', (string) $file );
			if ( '.php' === substr( $path, -4 ) && ! preg_match( '#/(vendor|tests|plugin-update-checker)/#', $path ) ) {
				$code .= (string) file_get_contents( $path );
			}
		}
		foreach ( $m as $hook ) {
			$name = $hook[1];
			$call = 'action' === $hook[2] ? 'do_action' : 'apply_filters';
			if ( false !== strpos( $name, '{' ) ) {
				// A dynamic hook: chkm_x_{key} is fired as 'chkm_x_' . $key.
				$prefix = substr( $name, 0, strpos( $name, '{' ) );
				$this->assertMatchesRegularExpression( '/' . $call . '\(\s*\'' . preg_quote( $prefix, '/' ) . '\'\s*\./', $code, $name );
			} else {
				$this->assertMatchesRegularExpression( '/' . $call . '\(\s*\'' . preg_quote( $name, '/' ) . '\'/', $code, $name );
			}
		}
	}
}
