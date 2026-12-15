<?php
/**
 * Room check-out, headcounts and first-time guest follow-up (the gaps found
 * by comparing CheckMate with other check-in services, 2026-12-15).
 */
final class GapFeaturesTest extends CHKM_Integration_TestCase {

	private $ws;
	private $event;
	private $nursery;
	private $elementary;

	public function set_up() {
		parent::set_up();
		$this->ws         = $this->make_workspace();
		$this->nursery    = $this->make_room( $this->ws, 'Nursery', 1 );
		$this->elementary = $this->make_room( $this->ws, 'Elementary' );
		$this->event      = $this->make_event( $this->ws );
	}

	/** Open check-ins by name. */
	private function open_by_name() {
		$out = array();
		foreach ( chkm_get_open_checkins( $this->event->id ) as $row ) {
			$out[ $row->member_name ] = $row;
		}
		return $out;
	}

	public function test_room_checkout_lists_one_room_and_holds_back_families_with_pickup_limits() {
		$this->check_in_household( $this->event, $this->make_household( array( 'Ana' ) ), array( 'Ana' ) ); // Nursery.
		$ben = $this->make_household( array( 'Ben' ) );
		$this->check_in_household( $this->event, $ben, array( 'Ben' ) ); // Nursery full: Elementary.
		$cam = $this->make_household( array( 'Cam' ) );
		$this->check_in_household( $this->event, $cam, array( 'Cam' ) ); // Elementary.
		chkm_add_authorized_adult(
			$cam['id'],
			array(
				'name'    => 'Not Allowed',
				'blocked' => 1,
			)
		);

		$elementary = chkm_room_checkout_rows( $this->event, $this->elementary );
		$this->assertSame( array( 'Ben Diaz' ), wp_list_pluck( $elementary['rows'], 'member_name' ) );
		$this->assertSame( array( 'Cam Diaz' ), wp_list_pluck( $elementary['held'], 'member_name' ), 'a family with pickup limits is checked out one at a time' );

		$all = chkm_room_checkout_rows( $this->event, 0 );
		$this->assertCount( 2, $all['rows'] );
	}

	public function test_room_checkout_follows_the_room_limit_and_needs_a_signed_in_person() {
		$this->check_in_household( $this->event, $this->make_household( array( 'Ana' ) ), array( 'Ana' ) );
		$this->check_in_household( $this->event, $this->make_household( array( 'Ben' ) ), array( 'Ben' ) );
		$this->assertFalse( chkm_may_room_checkout( $this->event ), 'nobody signed in' );

		$user = self::factory()->user->create();
		chkm_set_workspace_role( $this->ws, $user, 'staff' );
		chkm_set_user_room_ids( $this->ws, $user, array( $this->elementary ) );
		wp_set_current_user( $user );
		$GLOBALS['chkm_permission_cache'] = array();

		$this->assertTrue( chkm_may_room_checkout( $this->event ) );
		$found = chkm_room_checkout_rows( $this->event, 0 );
		$this->assertSame( array( 'Ben Diaz' ), wp_list_pluck( $found['rows'], 'member_name' ), 'only the rooms the role works in' );

		$names = chkm_check_out(
			$this->event,
			$found['rows'],
			array(
				'method'    => 'staff',
				'user_id'   => $user,
				'signature' => 'Room check-out by Sam',
			)
		);
		$this->assertSame( array( 'Ben Diaz' ), $names );
		$this->assertSame( array( 'Ana Diaz' ), array_keys( $this->open_by_name() ) );
	}

	public function test_saving_an_area_again_replaces_its_count() {
		$this->assertTrue( chkm_save_headcount( $this->event, 'Sanctuary', 120, 0, 'Station A' ) );
		$this->assertTrue( chkm_save_headcount( $this->event, ' Sanctuary ', 134, 0, 'Station A' ) );
		$this->assertTrue( chkm_save_headcount( $this->event, 'Overflow', 20, 0, 'Station A' ) );
		$this->assertFalse( chkm_save_headcount( $this->event, '   ', 5, 0, 'Station A' ) );

		$today = chkm_event_session_date( $this->event );
		$rows  = chkm_get_headcounts( $this->event->id, $today );
		$this->assertSame( array( 'Sanctuary', 'Overflow' ), wp_list_pluck( $rows, 'area' ) );
		$this->assertSame( array( 134, 20 ), array_map( 'intval', wp_list_pluck( $rows, 'head_count' ) ) );

		$report = chkm_get_report_headcounts( $this->ws, $today, $today );
		$this->assertCount( 1, $report );
		$session = reset( $report );
		$this->assertSame( 154, $session['total'] );
		$this->assertSame(
			array(
				'Sanctuary' => 134,
				'Overflow'  => 20,
			),
			$session['areas']
		);

		$removed = chkm_delete_headcount( $this->event, (int) $rows[1]->id );
		$this->assertSame( 'Overflow', $removed->area );
		$this->assertCount( 1, chkm_get_headcounts( $this->event->id, $today ) );
	}

	public function test_came_back_counts_later_days_and_follow_ups_are_saved_per_person() {
		global $wpdb;
		$ana = $this->make_household( array( 'Ana' ) );
		$this->check_in_household( $this->event, $ana, array( 'Ana' ) );
		$ben = $this->make_household( array( 'Ben' ) );
		$this->check_in_household( $this->event, $ben, array( 'Ben' ) );
		// Ana came on Dec 6 and Dec 13, Ben only on Dec 13.
		$att = chkm_table( 'attendance' );
		$wpdb->query( "UPDATE {$att} SET session_date = '2026-12-13'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$first = chkm_get_attendance( (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$att} WHERE member_id = %d", $ana['members'][0] ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$copy  = (array) $first;
		unset( $copy['id'] );
		$copy['session_date'] = '2026-12-06';
		$wpdb->insert( $att, $copy );

		$keys   = array( 'm' . $ana['members'][0], 'm' . $ben['members'][0] );
		$visits = chkm_person_visits( $this->ws, $keys, '2026-12-31' );
		$this->assertSame( 2, $visits[ $keys[0] ]['visits'] );
		$this->assertSame( '2026-12-13', $visits[ $keys[0] ]['last'] );
		$this->assertSame( 1, $visits[ $keys[1] ]['visits'] );
		$this->assertSame(
			array(
				'came_back' => 1,
				'of'        => 2,
				'share'     => 50,
			),
			chkm_came_back_summary( $visits, $keys )
		);
		$this->assertSame( 1, chkm_person_visits( $this->ws, $keys, '2026-12-10' )[ $keys[0] ]['visits'], 'only visits up to the day asked' );

		$this->assertTrue( chkm_save_followup( $this->ws, $keys[1], 'contacted', 'Called Maria', 1 ) );
		$this->assertTrue( chkm_save_followup( $this->ws, $keys[1], 'connected', 'Joined a small group', 1 ) );
		$this->assertFalse( chkm_save_followup( $this->ws, $keys[1], 'made-up', '', 1 ) );
		$saved = chkm_get_followups( $this->ws, $keys );
		$this->assertSame( array( $keys[1] ), array_keys( $saved ) );
		$this->assertSame( 'connected', $saved[ $keys[1] ]->status );
		$this->assertSame( 'Joined a small group', $saved[ $keys[1] ]->note );

		chkm_erase_household( $ben['id'] );
		$this->assertSame( array(), chkm_get_followups( $this->ws, $keys ), 'erasing the family removes its follow-up notes' );
	}

	public function test_old_follow_ups_go_with_keep_old_records() {
		global $wpdb;
		chkm_save_followup( $this->ws, 'nsam guest', 'contacted', 'Left a voicemail', 1 );
		$wpdb->update( chkm_table( 'followups' ), array( 'updated_at' => '2020-01-01 00:00:00' ), array( 'person_key' => 'nsam guest' ) );
		$settings                    = chkm_get_settings();
		$settings['keep_attendance'] = 12;
		update_option( 'chkm_settings', $settings );

		chkm_run_retention_cleanup();

		$this->assertSame( array(), chkm_get_followups( $this->ws, array( 'nsam guest' ) ) );
	}
}
