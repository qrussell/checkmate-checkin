<?php
/**
 * Volunteers whose role is kept to some rooms see and act on only those
 * rooms' children, at Who's here, the door and in the offline roster.
 */
final class RoomLimitsTest extends CHKM_Integration_TestCase {

	private $ws;
	private $event;
	private $nursery;
	private $elementary;

	public function set_up() {
		parent::set_up();
		update_option( 'chkm_settings', array( 'offline' => 1 ) );
		$this->ws         = $this->make_workspace();
		$this->nursery    = $this->make_room( $this->ws, 'Nursery', 1 );
		$this->elementary = $this->make_room( $this->ws, 'Elementary' );
		$this->event      = $this->make_event( $this->ws );
	}

	/** A volunteer in this workspace kept to the Elementary room. */
	private function elementary_volunteer() {
		$user = self::factory()->user->create();
		$this->assertTrue( chkm_set_workspace_role( $this->ws, $user, 'staff' ) );
		$this->assertTrue( chkm_set_user_room_ids( $this->ws, $user, array( $this->elementary ) ) );
		return $user;
	}

	public function test_room_ids_are_saved_and_rooms_of_other_workspaces_are_dropped() {
		$other_ws   = $this->make_workspace();
		$other_room = $this->make_room( $other_ws, 'Elsewhere' );
		$user       = self::factory()->user->create();
		chkm_set_workspace_role( $this->ws, $user, 'staff' );

		chkm_set_user_room_ids( $this->ws, $user, array( $this->elementary, $other_room ) );

		$this->assertSame( array( $this->elementary ), chkm_user_room_ids( $this->ws, $user ) );
	}

	public function test_workspace_admins_are_never_limited_to_rooms() {
		$admin = self::factory()->user->create();
		chkm_set_workspace_role( $this->ws, $admin, CHKM_WORKSPACE_ADMIN_ROLE );
		chkm_set_user_room_ids( $this->ws, $admin, array( $this->elementary ) );

		$this->assertSame( array(), chkm_user_room_ids( $this->ws, $admin ) );
	}

	public function test_door_rooms_and_verify_follow_the_room_limit() {
		wp_set_current_user( $this->elementary_volunteer() );
		$this->check_in_household( $this->event, $this->make_household( array( 'Ana' ) ), array( 'Ana' ) ); // Nursery (first room that fits).
		$this->check_in_household( $this->event, $this->make_household( array( 'Ben' ) ), array( 'Ben' ) ); // Nursery is full: Elementary.
		$rows = array();
		foreach ( chkm_get_open_checkins( $this->event->id ) as $row ) {
			$rows[ $row->member_name ] = $row;
		}

		$this->assertSame( array( $this->elementary ), array_keys( chkm_door_allowed_rooms( $this->event ) ) );
		$this->assertSame( $this->elementary, (int) chkm_door_room( $this->event )->id, 'a single-room volunteer starts at their own door' );
		$this->assertFalse( chkm_door_may_verify( $this->event, $rows['Ana Diaz'] ) );
		$this->assertTrue( chkm_door_may_verify( $this->event, $rows['Ben Diaz'] ) );
	}

	public function test_offline_roster_hides_names_and_codes_of_children_in_other_rooms() {
		wp_set_current_user( $this->elementary_volunteer() );
		$this->check_in_household( $this->event, $this->make_household( array( 'Ana' ) ), array( 'Ana' ) );
		$this->check_in_household( $this->event, $this->make_household( array( 'Ben' ) ), array( 'Ben' ) );

		$access = chkm_offline_access( $this->event );
		$this->assertTrue( $access['staff'], 'staff role may run a station offline' );
		$roster = chkm_offline_roster( $this->event, $access );

		$names = array_filter( array_column( $roster['open'], 'name' ) );
		$this->assertSame( array( 'Ben Diaz' ), array_values( $names ) );
		$this->assertCount( 2, $roster['open'], 'both stay on the list, so nobody checks Ana in twice' );
	}

	public function test_without_a_room_limit_everything_is_visible() {
		$user = self::factory()->user->create();
		chkm_set_workspace_role( $this->ws, $user, 'staff' );
		wp_set_current_user( $user );
		$this->check_in_household( $this->event, $this->make_household( array( 'Ana' ) ), array( 'Ana' ) );
		$this->check_in_household( $this->event, $this->make_household( array( 'Ben' ) ), array( 'Ben' ) );

		$this->assertCount( 2, chkm_door_allowed_rooms( $this->event ) );
		$this->assertNull( chkm_door_room( $this->event ), 'no door chosen yet' );
		$roster = chkm_offline_roster( $this->event, chkm_offline_access( $this->event ) );
		$this->assertCount( 2, array_filter( array_column( $roster['open'], 'name' ) ) );
	}
}
