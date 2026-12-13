<?php
/**
 * Deleting activities and workspaces: the normal delete once an activity is
 * Closed with nobody checked in (history kept), and delete everything.
 */
final class DeleteTest extends CHKM_Integration_TestCase {

	/**
	 * Set an activity's status.
	 *
	 * @param object $event  Event row.
	 * @param string $status Status.
	 * @return object Fresh row.
	 */
	private function set_status( $event, $status ) {
		global $wpdb;
		$wpdb->update( chkm_table( 'events' ), array( 'status' => $status ), array( 'id' => $event->id ) );
		return chkm_get_event( $event->id );
	}

	/**
	 * Rows in a table for a column value.
	 *
	 * @param string $table  Table key.
	 * @param string $column Column.
	 * @param int    $value  Value.
	 * @return int
	 */
	private function rows( $table, $column, $value ) {
		global $wpdb;
		$t = chkm_table( $table );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE {$column} = %d", $value ) ); // phpcs:ignore
	}

	public function test_closed_activity_with_everyone_checked_out_deletes_and_keeps_history() {
		$ws     = $this->make_workspace();
		$event  = $this->make_event( $ws );
		$family = $this->make_household( array( 'Leo' ) );
		$this->check_in_household( $event, $family, array( 'Leo' ) );

		$this->assertSame( array( 'not_closed', 'checked_in' ), chkm_event_delete_blockers( $event ) );
		chkm_check_out( $event, chkm_get_open_checkins( $event->id ), array( 'method' => 'staff' ) );
		$this->assertSame( array( 'not_closed' ), chkm_event_delete_blockers( $event ) );
		$this->assertFalse( chkm_delete_event( $event->id ), 'still open' );

		$event = $this->set_status( $event, 'closed' );
		$this->assertSame( array(), chkm_event_delete_blockers( $event ) );
		$this->assertTrue( chkm_delete_event( $event->id ) );
		$this->assertNull( chkm_get_event( $event->id ) );
		$this->assertSame( 2, $this->rows( 'attendance', 'event_id', $event->id ), 'check-in and check-out kept' );
		$this->assertSame( array( (int) $event->id => 'Sunday School (deleted)' ), chkm_deleted_event_titles( $ws ) );
	}

	public function test_closed_activity_with_someone_still_checked_in_is_kept() {
		$ws     = $this->make_workspace();
		$event  = $this->make_event( $ws );
		$family = $this->make_household( array( 'Leo' ) );
		$this->check_in_household( $event, $family, array( 'Leo' ) );
		$event = $this->set_status( $event, 'closed' );

		$this->assertSame( array( 'checked_in' ), chkm_event_delete_blockers( $event ) );
		$this->assertFalse( chkm_delete_event( $event->id ) );
		$this->assertNotNull( chkm_get_event( $event->id ) );
	}

	public function test_force_delete_removes_activity_with_its_history_and_logs_it() {
		$ws     = $this->make_workspace();
		$event  = $this->make_event( $ws );
		$family = $this->make_household( array( 'Leo', 'Sofia' ) );
		$this->check_in_household( $event, $family, array( 'Leo', 'Sofia' ) );

		$this->assertTrue( chkm_force_delete_event( $event, 'Test activity' ) );
		$this->assertNull( chkm_get_event( $event->id ) );
		$this->assertSame( 0, $this->rows( 'attendance', 'event_id', $event->id ) );

		global $wpdb;
		$log = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . chkm_table( 'audit_log' ) . " WHERE action = 'activity_force_deleted' AND object_id = %d", $event->id ) ); // phpcs:ignore
		$this->assertNotNull( $log );
		$details = json_decode( $log->details, true );
		$this->assertSame( 'Sunday School', $details['title'] );
		$this->assertSame( 2, $details['checked_in'] );
		$this->assertSame( 'Test activity', $details['reason'] );
	}

	public function test_workspace_with_kept_history_needs_delete_everything() {
		$ws     = $this->make_workspace();
		$event  = $this->make_event( $ws );
		$family = $this->make_household( array( 'Leo' ) );
		$this->check_in_household( $event, $family, array( 'Leo' ) );
		chkm_check_out( $event, chkm_get_open_checkins( $event->id ), array( 'method' => 'staff' ) );
		$this->set_status( $event, 'closed' );
		$this->assertTrue( chkm_delete_event( $event->id ) );

		$this->assertFalse( chkm_delete_workspace( $ws ), 'history left' );
		$this->assertTrue( chkm_force_delete_workspace( chkm_get_workspace( $ws ) ) );
		$this->assertNull( chkm_get_workspace( $ws ) );
		$this->assertSame( 0, $this->rows( 'attendance', 'workspace_id', $ws ) );
		$this->assertSame( 1, $this->rows( 'households', 'id', $family['id'] ), 'the family keeps its household' );
	}

	public function test_force_delete_workspace_with_open_activity_and_people_here() {
		$ws     = $this->make_workspace();
		$this->make_room( $ws, 'Nursery' );
		$event  = $this->make_event( $ws );
		$family = $this->make_household( array( 'Leo' ) );
		$this->check_in_household( $event, $family, array( 'Leo' ) );

		$this->assertTrue( chkm_force_delete_workspace( chkm_get_workspace( $ws ), 'Closing program' ) );
		$this->assertNull( chkm_get_workspace( $ws ) );
		$this->assertNull( chkm_get_event( $event->id ) );
		$this->assertSame( 0, $this->rows( 'rooms', 'workspace_id', $ws ) );
		$this->assertSame( 0, $this->rows( 'attendance', 'workspace_id', $ws ) );
		global $wpdb;
		$logged = $wpdb->get_var( $wpdb->prepare( 'SELECT details FROM ' . chkm_table( 'audit_log' ) . " WHERE action = 'workspace_force_deleted' AND object_id = %d", $ws ) ); // phpcs:ignore
		$this->assertStringContainsString( 'Closing program', (string) $logged );
		$this->assertSame( 0, $this->rows( 'household_workspaces', 'workspace_id', $ws ) );
	}

	public function test_typed_name_must_match() {
		$this->assertTrue( chkm_typed_name_matches( '  sunday   school ', 'Sunday School' ) );
		$this->assertFalse( chkm_typed_name_matches( 'Sunday', 'Sunday School' ) );
		$this->assertFalse( chkm_typed_name_matches( '', '' ) );
	}
}
