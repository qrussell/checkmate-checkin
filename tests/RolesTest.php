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

	public function test_managers_and_members() {
		$defs = chkm_role_definitions();
		$this->assertSame( 'CheckMate Manager', $defs['chkm_manager']['label'] );
		$this->assertEqualsCanonicalizing( [ CHKM_CAP_MANAGE_WORKSPACES, CHKM_CAP_MANAGE_PEOPLE, CHKM_CAP_CHECK_IN ], $defs['chkm_manager']['caps'] );
		$this->assertSame( [ CHKM_CAP_CHECK_IN ], $defs['chkm_member']['caps'] );
	}

	public function test_coordinator_role_is_gone_and_its_caps_are_obsolete() {
		$this->assertArrayNotHasKey( 'chkm_coordinator', chkm_role_definitions() );
		$old = chkm_obsolete_roles();
		$this->assertContains( 'chkm_coordinator', $old['roles'] );
		$this->assertEmpty( array_intersect( $old['caps'], chkm_all_caps() ) );
	}
}
