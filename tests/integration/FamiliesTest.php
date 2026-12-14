<?php
/**
 * A workspace's Families tab: which households it lists, and who may see it.
 */
final class FamiliesTest extends CHKM_Integration_TestCase {

	/**
	 * A household with its own name.
	 *
	 * @param string $name     Household name.
	 * @param array  $children First names.
	 * @param int    $owner    Owner user id.
	 * @return array From make_household().
	 */
	private function family( $name, array $children, $owner = 0 ) {
		global $wpdb;
		$family = $this->make_household( $children, $owner );
		$wpdb->update( chkm_table( 'households' ), array( 'household_name' => $name ), array( 'id' => $family['id'] ) );
		return $family;
	}

	/**
	 * Household names a workspace's Families tab lists.
	 *
	 * @param int    $ws    Workspace id.
	 * @param string $query Search.
	 * @return string[]
	 */
	private function names( $ws, $query = '' ) {
		return wp_list_pluck( chkm_workspace_households( $ws, $query )['rows'], 'household_name' );
	}

	public function test_lists_families_tied_to_the_workspace_only() {
		$kids  = $this->make_workspace();
		$youth = $this->make_workspace();
		$event = $this->make_event( $kids );
		$other = $this->make_event( $youth );

		$checked = $this->family( 'Alvarez', array( 'Leo' ) );
		$this->check_in_household( $event, $checked, array( 'Leo' ) );
		$elsewhere = $this->family( 'Brown', array( 'Mia' ) );
		$this->check_in_household( $other, $elsewhere, array( 'Mia' ) );
		$imported = $this->family( 'Chen', array( 'Ava' ) );
		global $wpdb;
		$wpdb->insert(
			chkm_table( 'household_workspaces' ),
			array(
				'household_id' => $imported['id'],
				'workspace_id' => $kids,
				'created_at'   => current_time( 'mysql', true ),
			)
		);
		$parent = self::factory()->user->create();
		chkm_set_workspace_role( $kids, $parent, 'member' );
		$this->family( 'Davis', array( 'Noah' ), $parent );
		$this->family( 'Evans', array( 'Zoe' ) );

		$this->assertSame( array( 'Alvarez', 'Chen', 'Davis' ), $this->names( $kids ) );
		$this->assertSame( array( 'Brown' ), $this->names( $youth ) );
		$this->assertSame( array( 'Chen' ), $this->names( $kids, 'Ava' ) );

		$rows = chkm_workspace_households( $kids )['rows'];
		$this->assertNotEmpty( $rows[0]->last_checkin, 'Alvarez checked in' );
		$this->assertNull( $rows[1]->last_checkin, 'Chen never checked in' );
		$this->assertSame( 3, chkm_workspace_households( $kids )['total'] );
	}

	public function test_only_people_with_view_reports_see_families_and_contacts_follow_permission() {
		$ws    = $this->make_workspace();
		$event = $this->make_event( $ws );
		$fam   = $this->family( 'Alvarez', array( 'Leo' ) );
		$this->check_in_household( $event, $fam, array( 'Leo' ) );

		$coordinator = self::factory()->user->create();
		$staff       = self::factory()->user->create();
		chkm_set_workspace_role( $ws, $coordinator, 'coordinator' );
		chkm_set_workspace_role( $ws, $staff, 'staff' );

		wp_set_current_user( $staff );
		unset( $GLOBALS['chkm_permission_cache'] );
		$this->assertFalse( chkm_may_see_families( $ws ) );

		wp_set_current_user( $coordinator );
		unset( $GLOBALS['chkm_permission_cache'] );
		$this->assertTrue( chkm_may_see_families( $ws ) );

		$with    = chkm_families_csv_rows( $ws, '', true, false );
		$without = chkm_families_csv_rows( $ws, '', false, false );
		$this->assertContains( 'Email', $with[0] );
		$this->assertNotContains( 'Email', $without[0] );
		$this->assertNotContains( 'diaz@example.org', $without[1] );
		$this->assertSame( array( 'Alvarez', $fam['id'] ? chkm_get_household( $fam['id'] )->household_code : '' ), array_slice( $without[1], 0, 2 ) );
		$this->assertStringContainsString( 'Leo Diaz', $without[1][3] );
	}
}
