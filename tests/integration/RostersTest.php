<?php
/**
 * Class rosters, the suggested class at check-in, choosing another class,
 * moving a child between rooms and school grades moving up.
 */
final class RostersTest extends CHKM_Integration_TestCase {

	/**
	 * A room with age or grade rules.
	 *
	 * @param int    $workspace_id Workspace id.
	 * @param string $name         Room name.
	 * @param array  $rules        min_age, max_age (years), min_grade, max_grade, capacity.
	 * @return int Room id.
	 */
	private function rule_room( $workspace_id, $name, array $rules ) {
		static $order = 0;
		$id = chkm_save_room( $workspace_id, chkm_sanitize_room( $rules + array( 'name' => $name, 'sort_order' => ++$order ) ) );
		$this->assertIsInt( $id );
		return $id;
	}

	/**
	 * Today's room of each open check-in, by name.
	 *
	 * @param object $event Event row.
	 * @return array<string, int>
	 */
	private function rooms_now( $event ) {
		$out = array();
		foreach ( chkm_get_open_checkins( $event->id ) as $row ) {
			$out[ $row->member_name ] = (int) $row->room_id;
		}
		return $out;
	}

	/**
	 * A household whose one child has a date of birth.
	 *
	 * @param string $first     First name.
	 * @param string $birthdate Y-m-d.
	 * @return array From make_household().
	 */
	private function child_born( $first, $birthdate ) {
		$family = $this->make_household( array( $first ) );
		chkm_update_household_member( $family['members'][0], array( 'birthdate' => $birthdate ) );
		return $family;
	}

	private function years_ago( $years ) {
		return gmdate( 'Y-m-d', strtotime( chkm_site_today() . ' -' . $years . ' years -2 months' ) );
	}

	/**
	 * A past visit: a check-in and its check-out a week ago.
	 *
	 * @param object $event   Event row.
	 * @param array  $family  From make_household().
	 * @param string $name    Child's full name.
	 * @param int    $room_id Room id.
	 */
	private function past_visit( $event, array $family, $name, $room_id ) {
		global $wpdb;
		$row = array(
			'event_id'     => $event->id,
			'workspace_id' => (int) $event->workspace_id,
			'action'       => 'check_in',
			'method'       => 'account',
			'member_id'    => $family['members'][0],
			'member_name'  => $name,
			'member_type'  => 'child',
			'household_id' => $family['id'],
			'session_date' => gmdate( 'Y-m-d', strtotime( chkm_site_today() . ' -7 days' ) ),
			'room_id'      => $room_id,
			'created_at'   => gmdate( 'Y-m-d H:i:s', strtotime( '-7 days' ) ),
		);
		$wpdb->insert( chkm_table( 'attendance' ), $row );
		$wpdb->insert( chkm_table( 'attendance' ), array_merge( $row, array( 'action' => 'check_out', 'checkin_id' => $wpdb->insert_id ) ) );
	}

	public function test_a_chosen_class_wins_over_the_suggestion_unless_it_is_full() {
		$ws        = $this->make_workspace();
		$event     = $this->make_event( $ws );
		$preschool = $this->rule_room( $ws, 'Preschool', array( 'min_age' => 3, 'max_age' => 5 ) );
		$older     = $this->rule_room( $ws, 'Elementary', array( 'min_age' => 6, 'max_age' => 11, 'capacity' => 1 ) );
		$ana       = $this->child_born( 'Ana', $this->years_ago( 4 ) );
		$ben       = $this->child_born( 'Ben', $this->years_ago( 4 ) );

		$people = array(
			array(
				'first_name'   => 'Ana',
				'last_name'    => 'Diaz',
				'member_type'  => 'child',
				'member_id'    => $ana['members'][0],
				'household_id' => $ana['id'],
				'room_choice'  => $older,
			),
		);
		chkm_check_in( $event, $people, array( 'method' => 'account', 'household_id' => $ana['id'], 'signature' => 'Maria', 'staff' => false ) );
		$people[0] = array_merge(
			$people[0],
			array(
				'first_name'   => 'Ben',
				'member_id'    => $ben['members'][0],
				'household_id' => $ben['id'],
			)
		);
		chkm_check_in( $event, $people, array( 'method' => 'account', 'household_id' => $ben['id'], 'signature' => 'Maria', 'staff' => false ) );

		$rooms = $this->rooms_now( $event );
		$this->assertSame( $older, $rooms['Ana Diaz'], 'the family chose Elementary for a four-year-old: not forced back' );
		$this->assertSame( $preschool, $rooms['Ben Diaz'], 'Elementary is full, so the suggestion is used' );
	}

	public function test_the_suggestion_is_the_room_the_child_went_to_last_time_while_they_fit() {
		$ws    = $this->make_workspace();
		$event = $this->make_event( $ws );
		$young = $this->rule_room( $ws, 'Preschool', array( 'min_age' => 3, 'max_age' => 5 ) );
		$k2    = $this->rule_room( $ws, 'K-2', array( 'min_age' => 5, 'max_age' => 7 ) );
		$kid   = $this->child_born( 'Cal', $this->years_ago( 5 ) );
		$this->assertSame( $young, chkm_room_suggestions( $event, array( 1 => array( 'member_type' => 'child', 'member_id' => $kid['members'][0] ) ) )['suggest'][1], 'first room that fits' );

		$this->past_visit( $event, $kid, 'Cal Diaz', $k2 );
		$this->assertSame( $k2, chkm_room_suggestions( $event, array( 1 => array( 'member_type' => 'child', 'member_id' => $kid['members'][0] ) ) )['suggest'][1], 'the room they go to' );
		$this->check_in_household( $event, $kid, array( 'Cal' ) );
		$this->assertSame( $k2, $this->rooms_now( $event )['Cal Diaz'] );
	}

	public function test_roster_lists_children_with_guests_aged_out_and_moved_on() {
		$ws        = $this->make_workspace();
		$event     = $this->make_event( $ws );
		$preschool = $this->rule_room( $ws, 'Preschool', array( 'min_age' => 3, 'max_age' => 5 ) );
		$older     = $this->rule_room( $ws, 'Elementary', array( 'min_age' => 6, 'max_age' => 11 ) );
		$kid       = $this->child_born( 'Dee', $this->years_ago( 4 ) );

		// Dee came to Preschool last week and is back today.
		$this->past_visit( $event, $kid, 'Dee Diaz', $preschool );
		$this->check_in_household( $event, $kid, array( 'Dee' ) );
		// A guest typed with a date of birth that makes them seven.
		chkm_check_in(
			$event,
			array(
				array(
					'first_name'  => 'Gus',
					'last_name'   => 'Guest',
					'member_type' => 'child',
					'birthdate'   => $this->years_ago( 7 ),
					'grade'       => null,
					'room_choice' => $preschool,
				),
			),
			array( 'method' => 'guest', 'signature' => 'Gail Guest', 'guest_phone' => '5125550111', 'staff' => false )
		);
		$open = chkm_get_open_checkins( $event->id );
		$this->assertCount( 2, $open );
		$guest_row = null;
		foreach ( $open as $row ) {
			if ( 'Gus Guest' === $row->member_name ) {
				$guest_row = $row;
			}
		}
		$this->assertSame( $this->years_ago( 7 ), $guest_row->birthdate, 'a guest\'s date of birth is kept with their check-in' );
		$this->assertSame( $preschool, (int) $guest_row->room_id );

		$roster = chkm_class_roster( chkm_get_workspace( $ws ), chkm_get_room( $preschool ), chkm_get_rooms( $ws ), chkm_site_today() );
		$by     = array_column( $roster, null, 'name' );
		$this->assertSame( array( 'Dee Diaz', 'Gus Guest' ), array_values( array_intersect( array( 'Dee Diaz', 'Gus Guest' ), array_keys( $by ) ) ) );
		$this->assertSame( 'active', chkm_roster_status( $by['Dee Diaz'] ) );
		$this->assertTrue( $by['Gus Guest']['guest'] );
		$this->assertSame( 'aged_out', chkm_roster_status( $by['Gus Guest'] ) );
		$this->assertSame( 'Elementary', $by['Gus Guest']['flags']['fits']->name );
		$this->assertSame( 2, $by['Dee Diaz']['visits'] );

		// Staff move Dee today: the Preschool roster now says she moved on.
		foreach ( chkm_get_open_checkins( $event->id ) as $row ) {
			if ( 'Dee Diaz' === $row->member_name ) {
				$this->assertTrue( chkm_move_checkin_room( $event, $row, chkm_get_room( $older ) ) );
			}
		}
		$this->assertSame( $older, $this->rooms_now( $event )['Dee Diaz'] );
		$roster = chkm_class_roster( chkm_get_workspace( $ws ), chkm_get_room( $preschool ), chkm_get_rooms( $ws ), chkm_site_today() );
		$by     = array_column( $roster, null, 'name' );
		$this->assertSame( 'moved', chkm_roster_status( $by['Dee Diaz'] ) );
		$this->assertSame( 'Elementary', $by['Dee Diaz']['now_in']->name );
	}

	public function test_moving_a_child_with_door_check_on_waits_for_the_new_room() {
		$ws    = $this->make_workspace();
		$event = $this->make_event( $ws, array( 'door_check' => 1 ) );
		$one   = $this->rule_room( $ws, 'Room one', array() );
		$two   = $this->rule_room( $ws, 'Room two', array() );
		$kid   = $this->make_household( array( 'Eve' ) );
		chkm_check_in(
			$event,
			array(
				array(
					'first_name'   => 'Eve',
					'last_name'    => 'Diaz',
					'member_type'  => 'child',
					'member_id'    => $kid['members'][0],
					'household_id' => $kid['id'],
				),
			),
			array( 'method' => 'account', 'household_id' => $kid['id'], 'signature' => 'Staff', 'staff' => true )
		);
		$row = chkm_get_open_checkins( $event->id )[0];
		$this->assertSame( $one, (int) $row->room_id );
		$this->assertSame( 'verified', $row->door_status );

		chkm_move_checkin_room( $event, $row, chkm_get_room( $two ) );
		$row = chkm_get_open_checkins( $event->id )[0];
		$this->assertSame( $two, (int) $row->room_id );
		$this->assertSame( 'waiting', $row->door_status, 'the new room receives them at its door' );
	}

	public function test_grades_move_up_once_when_a_new_school_year_starts() {
		$family = $this->make_household( array( 'Fay', 'Gil' ) );
		chkm_update_household_member( $family['members'][0], array( 'grade' => '2' ) );
		chkm_update_household_member( $family['members'][1], array( 'grade' => '12' ) );
		update_option( CHKM_GRADES_YEAR_OPTION, chkm_current_school_year() - 1 );

		$this->assertSame( 2, chkm_maybe_roll_grades() );
		$this->assertSame( 0, chkm_maybe_roll_grades(), 'only once a year' );

		$members = chkm_get_members_by_ids( $family['members'] );
		$this->assertSame( '3', (string) $members[ $family['members'][0] ]->grade );
		$this->assertNull( $members[ $family['members'][1] ]->grade, 'after grade 12 there is no grade' );
		$this->assertSame( chkm_current_school_year(), (int) get_option( CHKM_GRADES_YEAR_OPTION ) );
	}
}
