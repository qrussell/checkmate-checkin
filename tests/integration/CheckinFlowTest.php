<?php
/**
 * Check-in and check-out against the real database: pickup codes, rooms
 * filling up, and people not checked in twice.
 */
final class CheckinFlowTest extends CHKM_Integration_TestCase {

	public function test_children_checked_in_together_share_one_pickup_code() {
		$ws     = $this->make_workspace();
		$event  = $this->make_event( $ws );
		$family = $this->make_household( array( 'Leo', 'Sofia' ) );

		$result = $this->check_in_household( $event, $family, array( 'Leo', 'Sofia' ) );

		$this->assertSame( array( 'Leo Diaz', 'Sofia Diaz' ), $result['checked_in'] );
		$this->assertSame( CHKM_PICKUP_CODE_LENGTH, strlen( $result['pickup_code'] ) );
		$open = chkm_get_open_checkins( $event->id );
		$this->assertCount( 2, $open );
		foreach ( $open as $row ) {
			$this->assertSame( $result['pickup_code'], $row->pickup_code );
		}
	}

	public function test_a_child_already_here_is_skipped_not_checked_in_twice() {
		$ws     = $this->make_workspace();
		$event  = $this->make_event( $ws );
		$family = $this->make_household( array( 'Leo' ) );

		$this->check_in_household( $event, $family, array( 'Leo' ) );
		$again = $this->check_in_household( $event, $family, array( 'Leo' ) );

		$this->assertSame( array(), $again['checked_in'] );
		$this->assertSame( array( 'Leo Diaz' ), $again['skipped'] );
		$this->assertCount( 1, chkm_get_open_checkins( $event->id ) );
	}

	public function test_check_out_closes_the_check_in_and_a_second_check_out_does_nothing() {
		$ws     = $this->make_workspace();
		$event  = $this->make_event( $ws );
		$family = $this->make_household( array( 'Leo' ) );
		$this->check_in_household( $event, $family, array( 'Leo' ) );
		$open = chkm_get_open_checkins( $event->id );

		$out = chkm_check_out( $event, $open, array( 'method' => 'pickup_code', 'signature' => 'Maria Diaz' ) );
		$this->assertSame( array( 'Leo Diaz' ), $out );
		$this->assertCount( 0, chkm_get_open_checkins( $event->id ) );

		$this->assertSame( array(), chkm_check_out( $event, $open, array( 'method' => 'pickup_code' ) ), 'already checked out' );
	}

	public function test_a_check_in_from_another_activity_cannot_be_checked_out_here() {
		$ws     = $this->make_workspace();
		$event  = $this->make_event( $ws );
		$other  = $this->make_event( $ws, array( 'title' => 'Youth' ) );
		$family = $this->make_household( array( 'Leo' ) );
		$this->check_in_household( $other, $family, array( 'Leo' ) );

		$this->assertSame( array(), chkm_check_out( $event, chkm_get_open_checkins( $other->id ), array( 'method' => 'staff' ) ) );
		$this->assertCount( 1, chkm_get_open_checkins( $other->id ) );
	}

	public function test_children_go_to_the_next_room_when_one_is_full_and_get_no_room_when_all_are() {
		$ws    = $this->make_workspace();
		$event = $this->make_event( $ws );
		$small = $this->make_room( $ws, 'Small room', 1 );
		$big   = $this->make_room( $ws, 'Big room', 2 );

		$this->check_in_household( $event, $this->make_household( array( 'Ana' ) ), array( 'Ana' ) );
		$this->check_in_household( $event, $this->make_household( array( 'Ben', 'Cal' ) ), array( 'Ben', 'Cal' ) );
		$full = $this->check_in_household( $event, $this->make_household( array( 'Dee' ) ), array( 'Dee' ) );

		$rooms = array();
		foreach ( chkm_get_open_checkins( $event->id ) as $row ) {
			$rooms[ $row->member_name ] = (int) $row->room_id;
		}
		$this->assertSame( $small, $rooms['Ana Diaz'] );
		$this->assertSame( $big, $rooms['Ben Diaz'] );
		$this->assertSame( $big, $rooms['Cal Diaz'] );
		$this->assertSame( array( 'Dee Diaz' ), $full['no_room'], 'every room is full' );
	}

	public function test_a_room_frees_up_when_a_child_is_checked_out() {
		$ws    = $this->make_workspace();
		$event = $this->make_event( $ws );
		$room  = $this->make_room( $ws, 'Nursery', 1 );
		$this->check_in_household( $event, $this->make_household( array( 'Ana' ) ), array( 'Ana' ) );
		chkm_check_out( $event, chkm_get_open_checkins( $event->id ), array( 'method' => 'staff' ) );

		$next = $this->check_in_household( $event, $this->make_household( array( 'Ben' ) ), array( 'Ben' ) );

		$this->assertSame( array(), $next['no_room'] );
		$this->assertSame( $room, (int) chkm_get_open_checkins( $event->id )[0]->room_id );
	}

	public function test_pickup_code_decides_who_may_check_a_child_out() {
		$ws     = $this->make_workspace();
		$event  = $this->make_event( $ws );
		$family = $this->make_household( array( 'Leo' ) );
		$code   = $this->check_in_household( $event, $family, array( 'Leo' ) )['pickup_code'];
		$stored = chkm_get_open_checkins( $event->id )[0]->pickup_code;

		$this->assertSame( 'ok', chkm_checkout_decision( $stored, strtolower( $code ), false ) );
		$this->assertSame( 'bad_code', chkm_checkout_decision( $stored, 'ZZZZ' === $code ? 'YYYY' : 'ZZZZ', false ) );
		$this->assertSame( 'need_code', chkm_checkout_decision( $stored, '', false ) );
	}
}
