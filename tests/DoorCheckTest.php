<?php
use PHPUnit\Framework\TestCase;

final class DoorCheckTest extends TestCase {

	public function test_only_children_families_check_in_wait_for_the_door() {
		$this->assertSame( 'waiting', chkm_door_new_status( true, 'child', false ) );
		$this->assertSame( 'verified', chkm_door_new_status( true, 'child', true ) );
		$this->assertSame( '', chkm_door_new_status( true, 'adult', false ) );
		$this->assertSame( '', chkm_door_new_status( false, 'child', false ) );
	}

	public function test_door_state_follows_the_room_at_this_door() {
		$row = (object) [
			'room_id'     => 3,
			'door_status' => 'waiting',
		];
		$this->assertSame( 'waiting', chkm_door_state( $row, 0 ) );
		$this->assertSame( 'waiting', chkm_door_state( $row, 3 ) );
		$this->assertSame( 'other_room', chkm_door_state( $row, 4 ) );
		$row->door_status = 'verified';
		$this->assertSame( 'verified', chkm_door_state( $row, 3 ) );
		$this->assertSame( 'here', chkm_door_state( (object) [ 'room_id' => null, 'door_status' => '' ], 4 ) );
	}

	public function test_text_choice_is_offered_only_when_texts_work() {
		$this->assertArrayHasKey( 'text', chkm_received_choices( true ) );
		$this->assertArrayNotHasKey( 'text', chkm_received_choices( false ) );
		$this->assertSame( [ 'app', 'email', 'off' ], array_keys( chkm_received_choices( false ) ) );
	}

	public function test_received_message_goes_the_way_the_parent_chose() {
		$contact = [
			'user_id' => 7,
			'email'   => 'pat@example.org',
			'phone'   => '+15550100',
			'prefers' => 'email',
		];
		$this->assertNull( chkm_received_recipient( 'off', $contact ) );
		$this->assertSame( [ 'email' => 'pat@example.org' ], chkm_received_recipient( 'email', $contact ) );
		$this->assertSame( 'phone', chkm_received_recipient( 'text', $contact )['prefers'] );
		$this->assertArrayNotHasKey( 'user_id', chkm_received_recipient( 'text', $contact ) );
		$app = chkm_received_recipient( 'app', $contact );
		$this->assertSame( 7, $app['user_id'] );
		$this->assertSame( 'email', $app['prefers'] );
		// Text without a phone falls back to email; email without an address sends nothing.
		$this->assertSame( [ 'email' => 'pat@example.org' ], chkm_received_recipient( 'text', [ 'phone' => '' ] + $contact ) );
		$this->assertNull( chkm_received_recipient( 'email', [ 'email' => '' ] + $contact ) );
	}

	public function test_received_text_names_children_and_rooms() {
		$text = chkm_door_received_text( 'Sunday Kids', [ 'Emma' => 'Room 3', 'Leo' => '' ] );
		$this->assertSame( 'Received: Sunday Kids', $text['subject'] );
		$this->assertStringContainsString( 'Emma (Room 3), Leo', $text['short'] );
	}

	public function test_kids_activities_check_at_the_door_by_default() {
		$tz = new DateTimeZone( 'UTC' );
		$this->assertSame( 1, chkm_sanitize_event( [ 'title' => 'Kids', 'preset' => 'kids' ], $tz )['door_check'] );
		$this->assertSame( 0, chkm_sanitize_event( [ 'title' => 'Dinner' ], $tz )['door_check'] );
		$this->assertSame( 0, chkm_sanitize_event( [ 'title' => 'Kids', 'preset' => 'kids', 'door_check' => false ], $tz )['door_check'] );
	}
}
