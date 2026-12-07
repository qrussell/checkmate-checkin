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

	public function test_checkmate_access_sits_beside_the_wordpress_role() {
		$this->assertSame( 'admin', chkm_access_level( [ 'administrator', 'chkm_manager' ] ) );
		$this->assertSame( 'manager', chkm_access_level( [ 'editor', 'chkm_manager' ] ) );
		$this->assertSame( 'member', chkm_access_level( [ 'chkm_member' ] ) );
		$this->assertSame( 'none', chkm_access_level( [ 'editor' ] ) );

		$this->assertSame( [ 'editor', 'chkm_manager' ], chkm_roles_with_access( [ 'editor', 'chkm_member' ], 'manager' ) );
		$this->assertSame( [ 'editor' ], chkm_roles_with_access( [ 'editor', 'chkm_manager' ], 'none' ) );
		$this->assertSame( [ 'subscriber' ], chkm_roles_with_access( [ 'chkm_member' ], 'none' ) );
		$this->assertSame( [ 'author', 'chkm_member' ], chkm_roles_with_access( [ 'author' ], 'member' ) );
		$this->assertSame( [ 'editor' ], chkm_roles_with_access( [ 'editor' ], 'administrator' ) );
	}

	public function test_checkmate_roles_never_hold_wordpress_admin_caps() {
		$defs = chkm_role_definitions();
		foreach ( [ 'chkm_manager', 'chkm_member' ] as $slug ) {
			foreach ( [ 'manage_options', 'promote_users', 'edit_users', 'activate_plugins', 'edit_posts' ] as $cap ) {
				$this->assertNotContains( $cap, $defs[ $slug ]['caps'], $slug );
			}
		}
	}

	public function test_checkmate_only_users() {
		$this->assertTrue( chkm_checkmate_only( [ 'chkm_member' ] ) );
		$this->assertTrue( chkm_checkmate_only( [ 'chkm_manager', 'chkm_member' ] ) );
		$this->assertFalse( chkm_checkmate_only( [ 'subscriber', 'chkm_member' ] ) );
		$this->assertFalse( chkm_checkmate_only( [] ) );
	}
}
