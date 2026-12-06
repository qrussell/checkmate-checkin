<?php
use PHPUnit\Framework\TestCase;

final class WorkspacesTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['chkm_test_user']        = 0;
		$GLOBALS['chkm_test_caps']        = [];
		$GLOBALS['chkm_permission_cache'] = [];
	}

	public function test_default_roles_follow_the_design_grid() {
		$roles = chkm_default_workspace_roles();
		$all   = array_keys( chkm_workspace_permissions() );
		$this->assertSame( [ 'admin', 'coordinator', 'staff', 'volunteer', 'member' ], array_keys( $roles ) );
		$this->assertSame( $all, $roles['admin']['permissions'] );
		$this->assertNotContains( 'edit_workspace', $roles['coordinator']['permissions'] );
		$this->assertNotContains( 'assign_roles', $roles['coordinator']['permissions'] );
		$this->assertContains( 'view_reports', $roles['coordinator']['permissions'] );
		$this->assertEqualsCanonicalizing( [ 'run_station', 'check_out', 'see_medical', 'own_shifts', 'own_household' ], $roles['staff']['permissions'] );
		$this->assertNotContains( 'see_contacts', $roles['staff']['permissions'] );
		$this->assertSame( [ 'own_shifts', 'own_household' ], $roles['volunteer']['permissions'] );
		$this->assertSame( [ 'own_household' ], $roles['member']['permissions'] );
		foreach ( $roles as $role ) {
			$this->assertSame( $role['permissions'], chkm_sanitize_permissions( $role['permissions'] ) );
		}
	}

	public function test_every_type_uses_known_modules_audience_and_preset() {
		foreach ( chkm_workspace_types() as $key => $type ) {
			$this->assertSame( $type['modules'], chkm_sanitize_modules( $type['modules'] ), $key );
			$this->assertArrayHasKey( $type['audience'], chkm_workspace_audiences(), $key );
			$this->assertArrayHasKey( $type['preset'], chkm_event_presets(), $key );
			$this->assertContains( $type['icon'], chkm_workspace_icons(), $key );
			$this->assertSame( $type['color'], chkm_sanitize_color( $type['color'] ), $key );
		}
		$this->assertNotContains( 'checkin', chkm_workspace_types()['signup']['modules'] );
		$this->assertContains( 'secure_pickup', chkm_workspace_types()['kids']['modules'] );
	}

	public function test_permissions_and_modules_keep_only_known_keys_in_order() {
		$this->assertSame( [ 'edit_workspace', 'own_household' ], chkm_sanitize_permissions( [ 'own_household', 'hack', 'edit_workspace' ] ) );
		$this->assertSame( [], chkm_sanitize_permissions( 'edit_workspace' ) );
		$this->assertSame( [ 'registration', 'checkin' ], chkm_sanitize_modules( [ 'checkin', 'registration', 'nope' ] ) );
	}

	public function test_colors() {
		$this->assertSame( '#aabbcc', chkm_sanitize_color( '#ABC' ) );
		$this->assertSame( '#123456', chkm_sanitize_color( ' #123456 ' ) );
		$this->assertSame( '#000000', chkm_sanitize_color( 'red;', '#000000' ) );
		$this->assertSame( '#546e7a', chkm_sanitize_color( 'url(x)' ) );
	}

	public function test_sanitize_workspace_fills_from_the_type() {
		$this->assertFalse( chkm_sanitize_workspace( [ 'name' => '  ' ] ) );
		$ws = chkm_sanitize_workspace(
			[
				'name'    => " Sunday\n<b>school</b> ",
				'ws_type' => 'kids',
			]
		);
		$this->assertSame( 'Sunday school', $ws['name'] );
		$this->assertSame( 'kids', $ws['ws_type'] );
		$this->assertSame( 'public', $ws['audience'] );
		$this->assertSame( '#2e7d32', $ws['color'] );
		$this->assertSame( 'smiley', $ws['icon'] );
		$this->assertSame( [ 'checkin', 'secure_pickup', 'rooms', 'labels' ], json_decode( $ws['modules'], true ) );
		$this->assertSame( 'active', $ws['status'] );

		$ws = chkm_sanitize_workspace(
			[
				'name'     => 'X',
				'ws_type'  => 'bogus',
				'audience' => 'invited',
				'modules'  => [],
				'icon'     => 'evil',
				'status'   => 'archived',
			]
		);
		$this->assertSame( 'attendance', $ws['ws_type'] );
		$this->assertSame( 'invited', $ws['audience'] );
		$this->assertSame( '[]', $ws['modules'] );
		$this->assertSame( 'yes-alt', $ws['icon'] );
		$this->assertSame( 'archived', $ws['status'] );
	}

	public function test_modules_switched_off_force_rules_off() {
		$this->assertSame( [], chkm_rules_forced_off( [ 'registration', 'checkin', 'secure_pickup' ] ) );
		$this->assertSame(
			[
				'registration_enabled' => 0,
				'checkin_enabled'      => 0,
				'secure_checkout'      => 0,
			],
			chkm_rules_forced_off( [] )
		);
		$this->assertSame( [ 'secure_checkout' => 0 ], chkm_rules_forced_off( [ 'registration', 'checkin' ] ) );
		$ws = (object) [ 'modules' => '["checkin","bad"]' ];
		$this->assertTrue( chkm_workspace_has_module( $ws, 'checkin' ) );
		$this->assertFalse( chkm_workspace_has_module( $ws, 'bad' ) );
		$this->assertFalse( chkm_workspace_has_module( null, 'checkin' ) );
	}

	public function test_audience() {
		$this->assertSame( 'ok', chkm_audience_decision( 'public', false, false ) );
		$this->assertSame( 'sign_in', chkm_audience_decision( 'members', false, false ) );
		$this->assertSame( 'ok', chkm_audience_decision( 'members', true, false ) );
		$this->assertSame( 'sign_in', chkm_audience_decision( 'invited', false, true ) );
		$this->assertSame( 'denied', chkm_audience_decision( 'invited', true, false ) );
		$this->assertSame( 'ok', chkm_audience_decision( 'invited', true, true ) );
	}

	public function test_new_role_keys_are_unique() {
		$this->assertSame( 'nursery_lead', chkm_new_role_key( 'Nursery lead!', [] ) );
		$this->assertSame( 'nursery_lead_2', chkm_new_role_key( 'Nursery lead', [ 'nursery_lead' ] ) );
		$this->assertSame( 'role', chkm_new_role_key( '***', [] ) );
		$this->assertSame( 'staff_2', chkm_new_role_key( 'Staff', [ 'admin', 'staff' ] ) );
	}

	public function test_templates_are_cleaned_and_keep_an_admin_role() {
		$this->assertNull( chkm_sanitize_template( [ 'label' => 'x', 'ws_type' => 'nope' ] ) );
		$this->assertNull( chkm_sanitize_template( 'x' ) );
		$tpl = chkm_sanitize_template(
			[
				'label'    => 'Nursery',
				'ws_type'  => 'kids',
				'modules'  => [ 'checkin', 'zzz' ],
				'audience' => 'weird',
				'roles'    => [
					'admin'   => [
						'label'       => 'Boss',
						'permissions' => [],
					],
					'lead<x>' => [
						'label'       => 'Lead',
						'permissions' => [ 'run_station', 'fly' ],
					],
				],
			]
		);
		$this->assertSame( [ 'checkin' ], $tpl['modules'] );
		$this->assertSame( 'public', $tpl['audience'] );
		$this->assertSame( array_keys( chkm_workspace_permissions() ), $tpl['roles']['admin']['permissions'] );
		$this->assertSame( [ 'run_station' ], $tpl['roles']['leadx']['permissions'] );

		$tpl = chkm_sanitize_template(
			[
				'label'   => 'No roles',
				'ws_type' => 'event',
			]
		);
		$this->assertSame( [ 'admin' ], array_keys( $tpl['roles'] ) );
	}

	public function test_migration_plan_groups_events_and_keeps_used_modules() {
		$plan = chkm_workspace_migration_plan(
			[
				(object) [ 'id' => 1, 'preset' => 'kids', 'registration_enabled' => 1, 'secure_checkout' => 1 ],
				(object) [ 'id' => 2, 'preset' => 'general', 'registration_enabled' => 0, 'secure_checkout' => 1 ],
				(object) [ 'id' => 3, 'preset' => 'general', 'registration_enabled' => 1, 'secure_checkout' => 0 ],
				(object) [ 'id' => 4, 'preset' => 'odd', 'registration_enabled' => 0, 'secure_checkout' => 0 ],
			]
		);
		$this->assertSame( [ 'kids', 'general' ], array_keys( $plan ) );
		$this->assertSame( 'kids', $plan['kids']['ws_type'] );
		$this->assertSame( 'Kids check-in', $plan['kids']['name'] );
		$this->assertSame( [ 1 ], $plan['kids']['event_ids'] );
		$this->assertContains( 'registration', $plan['kids']['modules'] );
		$this->assertSame( 'event', $plan['general']['ws_type'] );
		$this->assertSame( [ 2, 3, 4 ], $plan['general']['event_ids'] );
		$this->assertContains( 'secure_pickup', $plan['general']['modules'] );
		$this->assertContains( 'checkin', $plan['general']['modules'] );
		$this->assertSame( [], chkm_workspace_migration_plan( [] ) );
	}

	public function test_can_uses_the_role_in_that_workspace_only() {
		$GLOBALS['chkm_permission_cache'][7] = [
			1 => [ 'run_station', 'own_household' ],
			2 => [ 'own_household' ],
		];
		$GLOBALS['chkm_test_user'] = 7;
		$this->assertTrue( chkm_can( 'run_station', 1 ) );
		$this->assertFalse( chkm_can( 'run_station', 2 ) );
		$this->assertFalse( chkm_can( 'run_station', 3 ) );
		$this->assertFalse( chkm_can( 'made_up', 1 ) );
		$this->assertFalse( chkm_can( 'run_station', 0 ) );
		$this->assertTrue( chkm_can_in_event( 'own_household', (object) [ 'workspace_id' => 2 ] ) );
		$this->assertFalse( chkm_can_in_event( 'own_household', null ) );
		$this->assertSame( [ 1 ], chkm_workspace_ids_where( 'run_station' ) );
		$this->assertSame( [ 1, 2 ], chkm_workspace_ids_where( [ 'run_station', 'own_household' ] ) );

		$GLOBALS['chkm_test_user'] = 0;
		$this->assertFalse( chkm_can( 'own_household', 2 ) );
		$this->assertTrue( chkm_can( 'own_household', 2, 7 ) );
	}

	public function test_managers_can_do_everything_everywhere() {
		$GLOBALS['chkm_test_caps'][9]        = [ CHKM_CAP_MANAGE_WORKSPACES ];
		$GLOBALS['chkm_permission_cache'][9] = [];
		$GLOBALS['chkm_test_user']           = 9;
		$this->assertTrue( chkm_can( 'edit_workspace', 42 ) );
		$this->assertTrue( chkm_manages_all_workspaces() );
		$this->assertFalse( chkm_manages_all_workspaces( 7 ) );
	}

	public function test_dynamic_caps_open_the_admin_area_for_workspace_staff_only() {
		$GLOBALS['chkm_permission_cache'][5] = [ 3 => [ 'run_station', 'own_household' ] ];
		$GLOBALS['chkm_permission_cache'][6] = [ 4 => [ 'manage_activities' ] ];
		$staff = (object) [ 'ID' => 5 ];
		$coord = (object) [ 'ID' => 6 ];
		$this->assertArrayNotHasKey( 'chkm_admin_area', chkm_dynamic_caps( [], [ 'chkm_admin_area' ], [], $staff ) );
		$this->assertTrue( chkm_dynamic_caps( [], [ 'chkm_any_run_station' ], [], $staff )['chkm_any_run_station'] );
		$this->assertTrue( chkm_dynamic_caps( [], [ 'chkm_admin_area' ], [], $coord )['chkm_admin_area'] );
		$this->assertTrue( chkm_dynamic_caps( [ CHKM_CAP_MANAGE_WORKSPACES => true ], [ 'chkm_admin_area' ], [], $staff )['chkm_admin_area'] );
		$this->assertSame( [ 'read' => true ], chkm_dynamic_caps( [ 'read' => true ], [ 'edit_posts' ], [], $coord ) );
	}

	public function test_schema_has_workspace_tables_and_columns() {
		$sql = implode( "\n", chkm_schema( 'wp_', '' ) );
		foreach ( [ 'workspaces', 'workspace_roles', 'workspace_people', 'audit_log' ] as $table ) {
			$this->assertStringContainsString( "CREATE TABLE wp_chkm_{$table} (", $sql );
			$this->assertContains( $table, chkm_table_names() );
		}
		$this->assertStringContainsString( 'UNIQUE KEY workspace_user (workspace_id,user_id)', $sql );
		$this->assertStringContainsString( 'UNIQUE KEY workspace_role (workspace_id,role_key)', $sql );
		$this->assertSame( 3, substr_count( $sql, 'workspace_id bigint(20) unsigned NOT NULL DEFAULT 0,' ) );
		$this->assertStringContainsString( 'checkin_enabled tinyint(1) NOT NULL DEFAULT 1,', $sql );
	}

	public function test_checkin_closed_when_the_activity_has_check_in_off() {
		$this->assertTrue( chkm_checkin_is_open( (object) [ 'status' => 'open', 'checkin_enabled' => 1 ] ) );
		$this->assertFalse( chkm_checkin_is_open( (object) [ 'status' => 'open', 'checkin_enabled' => 0 ] ) );
		$this->assertTrue( chkm_checkin_is_open( (object) [ 'status' => 'open' ] ) );
	}
}
