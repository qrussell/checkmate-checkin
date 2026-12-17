<?php
/**
 * Quick items found on 2026-12-16: time limits, where the parent will be,
 * staff taking a photo and following up with people not seen lately.
 */
final class QuickBatchTest extends CHKM_Integration_TestCase {

	private $ws;
	private $event;

	public function set_up() {
		parent::set_up();
		$this->ws    = $this->make_workspace( array( 'checkin', 'secure_pickup', 'rooms', 'messaging' ) );
		$this->event = $this->make_event( $this->ws );
	}

	/** A check-in on a day long ago, with its check-out. */
	private function past_visit( array $household, $index, $days_ago ) {
		$date = gmdate( 'Y-m-d', strtotime( chkm_site_today() . ' -' . (int) $days_ago . ' days' ) );
		$in   = chkm_record_attendance(
			array(
				'event_id'     => $this->event->id,
				'workspace_id' => $this->ws,
				'action'       => 'check_in',
				'method'       => 'staff',
				'member_id'    => $household['members'][ $index ],
				'member_name'  => 'Child ' . $index,
				'member_type'  => 'child',
				'household_id' => $household['id'],
				'session_date' => $date,
				'created_at'   => $date . ' 15:00:00',
			)
		);
		chkm_record_attendance(
			array(
				'event_id'     => $this->event->id,
				'workspace_id' => $this->ws,
				'action'       => 'check_out',
				'method'       => 'staff',
				'member_name'  => 'Child ' . $index,
				'checkin_id'   => $in,
				'session_date' => $date,
				'created_at'   => $date . ' 16:00:00',
			)
		);
	}

	public function test_the_parent_location_is_kept_on_each_child_only() {
		$household = $this->make_household( array( 'Ana', 'Ben' ) );
		$result    = chkm_check_in(
			$this->event,
			array(
				array(
					'first_name'   => 'Ana',
					'last_name'    => 'Diaz',
					'member_type'  => 'child',
					'member_id'    => $household['members'][0],
					'household_id' => $household['id'],
				),
				array(
					'first_name'   => 'Maria',
					'last_name'    => 'Diaz',
					'member_type'  => 'adult',
					'household_id' => $household['id'],
				),
			),
			array(
				'method'          => 'account',
				'household_id'    => $household['id'],
				'signature'       => 'Maria Diaz',
				'staff'           => false,
				'parent_location' => " Sanctuary,\n left side ",
			)
		);
		$rows = array();
		foreach ( $result['ids'] as $id ) {
			$row                      = chkm_get_attendance( $id );
			$rows[ $row->member_name ] = (string) $row->parent_location;
		}
		$this->assertSame( 'Sanctuary, left side', $rows['Ana Diaz'] );
		$this->assertSame( '', $rows['Maria Diaz'], 'an adult checking in is not asked about themselves' );

		chkm_erase_household( $household['id'] );
		$this->assertSame( '', (string) chkm_get_attendance( $result['ids'][0] )->parent_location, 'erased with the family' );
	}

	public function test_overstays_follow_the_limit_and_the_session_end() {
		$household = $this->make_household( array( 'Ana', 'Ben' ) );
		$this->check_in_household( $this->event, $household, array( 'Ana', 'Ben' ) );
		$open = chkm_get_open_checkins( $this->event->id );
		$now  = time();
		$this->assertSame( array(), chkm_event_overstays( $this->event, $open, $now ), 'no limit and no end' );

		$event             = clone $this->event;
		$event->time_limit = 30;
		$this->assertCount( 2, chkm_event_overstays( $event, $open, $now + 31 * 60 ) );
		$this->assertSame( array(), chkm_event_overstays( $event, $open, $now + 29 * 60 ) );

		// A weekly activity ends at its end time on the session's day.
		$weekly                = clone $this->event;
		$weekly->repeat_weekly = 1;
		// End an hour from now, but before the site's midnight, so the end
		// time of day stays on the session's day whenever the test runs.
		$midnight              = ( new DateTime( 'tomorrow', chkm_site_timezone() ) )->getTimestamp() - MINUTE_IN_SECONDS;
		$ends                  = min( $now + HOUR_IN_SECONDS, $midnight );
		$weekly->starts_at     = gmdate( 'Y-m-d H:i:s', $ends - 30 * DAY_IN_SECONDS - HOUR_IN_SECONDS );
		$weekly->ends_at       = gmdate( 'Y-m-d H:i:s', $ends - 30 * DAY_IN_SECONDS );
		$end                   = chkm_session_end_time( $weekly, $open[0]->session_date );
		$this->assertSame( gmdate( 'H:i', $ends ), gmdate( 'H:i', $end ), 'the end time of day' );
		$over = chkm_event_overstays( $weekly, $open, $end + 20 * MINUTE_IN_SECONDS );
		$this->assertCount( 2, $over );
		$this->assertSame( 'ended', reset( $over )['reason'] );
	}

	public function test_staff_take_a_photo_only_of_people_checked_in_without_one() {
		update_option( CHKM_SETTINGS_OPTION, array( 'photos' => true ) );
		$here  = $this->make_household( array( 'Ana' ) );
		$other = $this->make_household( array( 'Cam' ) );
		$this->check_in_household( $this->event, $here, array( 'Ana' ) );
		$adult = chkm_add_authorized_adult( $here['id'], array( 'name' => 'Rosa Diaz' ) );

		$user = self::factory()->user->create();
		chkm_set_workspace_role( $this->ws, $user, 'staff' );
		wp_set_current_user( $user );
		$ana = chkm_photo_owner_row( 'member', $here['members'][0] );
		$this->assertTrue( chkm_staff_may_take_photo( $this->event, 'member', $ana ) );
		$this->assertTrue( chkm_staff_may_take_photo( $this->event, 'adult', chkm_photo_owner_row( 'adult', $adult ) ) );
		$this->assertFalse( chkm_staff_may_take_photo( $this->event, 'member', chkm_photo_owner_row( 'member', $other['members'][0] ) ), 'not checked in' );

		$ana->photo = 'abc.jpg';
		$this->assertFalse( chkm_staff_may_take_photo( $this->event, 'member', $ana ), 'the family\'s own photo stays' );

		wp_set_current_user( self::factory()->user->create() );
		$this->assertFalse( chkm_staff_may_take_photo( $this->event, 'member', chkm_photo_owner_row( 'member', $here['members'][0] ) ), 'not staff here' );

		update_option( CHKM_SETTINGS_OPTION, array( 'photos' => false ) );
		wp_set_current_user( $user );
		$this->assertFalse( chkm_staff_may_take_photo( $this->event, 'member', chkm_photo_owner_row( 'member', $here['members'][0] ) ), 'photos off' );
	}

	public function test_not_seen_lately_lists_regulars_who_stopped_coming() {
		$today = chkm_site_today();
		$this->assertTrue( chkm_is_lapsed( 2, gmdate( 'Y-m-d', strtotime( $today . ' -50 days' ) ), $today, 6 ) );
		$this->assertFalse( chkm_is_lapsed( 1, gmdate( 'Y-m-d', strtotime( $today . ' -50 days' ) ), $today, 6 ), 'came once' );
		$this->assertFalse( chkm_is_lapsed( 5, gmdate( 'Y-m-d', strtotime( $today . ' -20 days' ) ), $today, 6 ), 'came lately' );

		$gone   = $this->make_household( array( 'Ana' ) );
		$skip   = $this->make_household( array( 'Ben' ) );
		$lately = $this->make_household( array( 'Cam' ) );
		$once   = $this->make_household( array( 'Dee' ) );
		foreach ( array( 70, 63 ) as $days ) {
			$this->past_visit( $gone, 0, $days );
			$this->past_visit( $skip, 0, $days );
		}
		$this->past_visit( $lately, 0, 70 );
		$this->past_visit( $lately, 0, 7 );
		$this->past_visit( $once, 0, 70 );

		$people = chkm_lapsed_people( $this->ws, $today );
		$this->assertSame( array( 'm' . $gone['members'][0], 'm' . $skip['members'][0] ), array_keys( $people ) );
		$this->assertSame( 2, $people[ 'm' . $gone['members'][0] ]['visits'] );

		chkm_save_followup( $this->ws, CHKM_LAPSED_PREFIX . 'm' . $skip['members'][0], 'skip', '', 0 );
		$this->assertSame( array( $gone['id'] ), chkm_lapsed_household_ids( $this->ws, $today ), 'No follow-up leaves a family out of the message' );

		$targets = chkm_broadcast_targets( chkm_get_workspace( $this->ws ), 'lapsed' );
		$this->assertCount( 1, $targets );
		$this->assertSame( array( 'household_id' => $gone['id'] ), $targets[0]['who'] );

		// A family's erasure takes their follow-ups.
		chkm_delete_member_followups( array( $skip['members'][0] ) );
		$this->assertSame( array(), chkm_get_followups( $this->ws, array( CHKM_LAPSED_PREFIX . 'm' . $skip['members'][0] ) ) );
	}
}
