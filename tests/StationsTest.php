<?php
use PHPUnit\Framework\TestCase;

final class StationsTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['chkm_test_user']        = 0;
		$GLOBALS['chkm_test_caps']        = [];
		$GLOBALS['chkm_permission_cache'] = [];
		$GLOBALS['chkm_grant_only']       = [];
		$GLOBALS['chkm_emergency_views']  = [];
		$GLOBALS['chkm_station_cache']    = null;
		$_SERVER['REQUEST_METHOD']        = 'GET';
	}

	protected function tearDown(): void {
		unset( $GLOBALS['chkm_station_cache'], $_SERVER['REQUEST_METHOD'] );
	}

	public function test_suspended_and_archived_workspaces_are_closed() {
		$this->assertTrue( chkm_workspace_is_closed( (object) [ 'status' => 'suspended' ] ) );
		$this->assertTrue( chkm_workspace_is_closed( (object) [ 'status' => 'archived' ] ) );
		$this->assertFalse( chkm_workspace_is_closed( (object) [ 'status' => 'active' ] ) );
		$this->assertFalse( chkm_workspace_is_closed( (object) [ 'status' => 'draft' ] ) );
		$this->assertFalse( chkm_workspace_is_closed( null ) );
		$this->assertContains( 'suspended', chkm_workspace_statuses() );
	}

	public function test_emergency_access_is_view_only_and_noted() {
		$GLOBALS['chkm_permission_cache'][4] = [
			3 => [ 'run_station', 'see_medical' ],
			8 => array_keys( chkm_workspace_permissions() ),
		];
		$GLOBALS['chkm_grant_only'][4]       = [ 8 ];
		$GLOBALS['chkm_test_user']           = 4;

		$this->assertTrue( chkm_can( 'see_medical', 8 ) );
		$this->assertSame( [ 8 => 4 ], $GLOBALS['chkm_emergency_views'] );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->assertFalse( chkm_can( 'see_medical', 8 ) );
		$this->assertFalse( chkm_can( 'edit_workspace', 8 ) );
		// Their own workspace is not affected.
		$this->assertTrue( chkm_can( 'run_station', 3 ) );
		$this->assertTrue( chkm_emergency_only( 8 ) );
		$this->assertFalse( chkm_emergency_only( 3 ) );
	}

	public function test_write_requests() {
		foreach ( [ 'GET', 'HEAD', 'OPTIONS', 'get' ] as $method ) {
			$_SERVER['REQUEST_METHOD'] = $method;
			$this->assertFalse( chkm_is_write_request(), $method );
		}
		foreach ( [ 'POST', 'PUT', 'PATCH', 'DELETE' ] as $method ) {
			$_SERVER['REQUEST_METHOD'] = $method;
			$this->assertTrue( chkm_is_write_request(), $method );
		}
	}

	public function test_viewed_page_keeps_the_path_and_what_was_opened() {
		$this->assertSame(
			'/wp-admin/admin.php?page=chkm-households&action=edit&household=12',
			chkm_describe_viewed_page( '/wp-admin/admin.php?page=chkm-households&action=edit&household=12&_wp_http_referer=x&search=Smith' )
		);
		$this->assertSame( '/checkmate/app/', chkm_describe_viewed_page( '/checkmate/app/?q=Ava' ) );
		$this->assertSame( '/x?event=5&chkm_view=roster', chkm_describe_viewed_page( '/x?chkm_view=roster&event=5' ) );
	}

	public function test_station_permissions_never_exceed_the_creator() {
		$this->assertSame( [ 'run_station', 'check_out' ], chkm_station_permissions( 'staff', [ 'run_station', 'check_out', 'edit_workspace' ] ) );
		$this->assertSame( [ 'run_station', 'check_out', 'see_medical' ], chkm_station_permissions( 'staff', array_keys( chkm_workspace_permissions() ) ) );
		$this->assertSame( [], chkm_station_permissions( 'self', array_keys( chkm_workspace_permissions() ) ) );
		$this->assertSame( [], chkm_station_permissions( 'other', [ 'run_station' ] ) );
		$this->assertSame( [ 'staff', 'self' ], array_keys( chkm_station_modes() ) );
	}

	public function test_station_pins() {
		$this->assertTrue( chkm_station_pin_ok( '1234' ) );
		$this->assertTrue( chkm_station_pin_ok( '12345678' ) );
		$this->assertFalse( chkm_station_pin_ok( '123' ) );
		$this->assertFalse( chkm_station_pin_ok( '123456789' ) );
		$this->assertFalse( chkm_station_pin_ok( '12a4' ) );
		$this->assertFalse( chkm_station_pin_ok( '' ) );
	}

	public function test_station_covers_its_activity_or_its_workspace() {
		$whole = (object) [ 'workspace_id' => 2, 'event_id' => null ];
		$one   = (object) [ 'workspace_id' => 2, 'event_id' => 7 ];
		$this->assertTrue( chkm_station_covers_event( $whole, (object) [ 'id' => 9, 'workspace_id' => 2 ] ) );
		$this->assertFalse( chkm_station_covers_event( $whole, (object) [ 'id' => 9, 'workspace_id' => 3 ] ) );
		$this->assertTrue( chkm_station_covers_event( $one, (object) [ 'id' => 7, 'workspace_id' => 2 ] ) );
		$this->assertFalse( chkm_station_covers_event( $one, (object) [ 'id' => 9, 'workspace_id' => 2 ] ) );
		$this->assertFalse( chkm_station_covers_event( null, (object) [ 'id' => 7, 'workspace_id' => 2 ] ) );
	}

	public function test_a_station_acts_only_when_nobody_is_signed_in() {
		$GLOBALS['chkm_station_cache'] = (object) [
			'id'           => 1,
			'workspace_id' => 2,
			'event_id'     => null,
			'permissions'  => '["run_station","check_out"]',
		];
		$this->assertTrue( chkm_can( 'run_station', 2 ) );
		$this->assertTrue( chkm_can( 'check_out', 2 ) );
		$this->assertFalse( chkm_can( 'see_medical', 2 ) );
		$this->assertFalse( chkm_can( 'run_station', 3 ) );

		$GLOBALS['chkm_test_user'] = 5;
		$GLOBALS['chkm_permission_cache'][5] = [];
		$this->assertNull( chkm_acting_station() );
		$this->assertFalse( chkm_can( 'run_station', 2 ) );
	}

	public function test_stations_table_in_schema() {
		$sql = implode( "\n", chkm_schema( 'wp_', '' ) );
		$this->assertStringContainsString( 'CREATE TABLE wp_chkm_stations', $sql );
		$this->assertStringContainsString( 'UNIQUE KEY token_hash (token_hash)', $sql );
		$this->assertContains( 'stations', chkm_table_names() );
	}
}
