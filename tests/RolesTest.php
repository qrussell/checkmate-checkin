<?php
use PHPUnit\Framework\TestCase;

final class RolesTest extends TestCase {

	public function test_administrator_has_every_capability() {
		$defs = chkm_role_definitions();
		$this->assertEqualsCanonicalizing( chkm_all_caps(), $defs['administrator']['caps'] );
		$this->assertNull( $defs['administrator']['label'] );
	}

	public function test_only_administrators_manage_settings() {
		foreach ( chkm_role_definitions() as $slug => $def ) {
			$this->assertSame( 'administrator' === $slug, in_array( CHKM_CAP_MANAGE_SETTINGS, $def['caps'], true ), $slug );
		}
	}

	public function test_coordinators_and_members() {
		$defs = chkm_role_definitions();
		foreach ( [ CHKM_CAP_MANAGE_EVENTS, CHKM_CAP_VIEW_ATTENDANCE, CHKM_CAP_MANAGE_HOUSEHOLDS, CHKM_CAP_CHECK_IN ] as $cap ) {
			$this->assertContains( $cap, $defs['chkm_coordinator']['caps'] );
		}
		$this->assertSame( [ CHKM_CAP_CHECK_IN ], $defs['chkm_member']['caps'] );
	}
}
