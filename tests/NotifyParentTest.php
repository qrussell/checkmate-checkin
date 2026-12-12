<?php
use PHPUnit\Framework\TestCase;

final class NotifyParentTest extends TestCase {

	public function test_templates_fill_name_and_room_and_typed_text_wins() {
		$this->assertSame( 'Leo is ready to be picked up from Preschool.', chkm_parent_message_text( 'pickup', '', 'Leo', 'Preschool' ) );
		$this->assertStringStartsWith( 'Please come to Nursery: Sofia needs you.', chkm_parent_message_text( 'come_room', '', 'Sofia', 'Nursery' ) );
		$this->assertSame( 'Snack time over', chkm_parent_message_text( 'pickup', "  Snack <b>time</b> \n over ", 'Leo', 'X' ), 'Typed text wins, without tags or extra spaces.' );
		$this->assertSame( '', chkm_parent_message_text( 'custom', '', 'Leo', 'X' ) );
		$this->assertSame( '', chkm_parent_message_text( 'nope', '   ', 'Leo', 'X' ) );
		$this->assertSame( CHKM_PARENT_MESSAGE_MAX, mb_strlen( chkm_parent_message_text( 'custom', str_repeat( 'é', 500 ), 'Leo', 'X' ) ) );
	}

	public function test_how_a_message_arrived_reads_plainly() {
		$this->assertSame( 'app notification', chkm_parent_message_how( [ 'push' => 2, 'text' => false, 'email' => false ] ) );
		$this->assertSame( 'text, email', chkm_parent_message_how( [ 'push' => 0, 'text' => true, 'email' => true ] ) );
		$this->assertSame( 'could not be delivered', chkm_parent_message_how( [ 'push' => 0, 'text' => false, 'email' => false ] ) );
		$this->assertSame( 'practice: nothing was sent', chkm_parent_message_how( [ 'dry_run' => true ] ) );
	}

	public function test_sms_link_fills_number_and_message_for_iphone_and_android() {
		$this->assertSame( 'sms:5551234567?&body=Leo%20is%20ready%20%26%20waiting%3F', chkm_sms_link( '(555) 123-4567', 'Leo is ready & waiting?' ) );
		$this->assertSame( '+15551234567?&body=Hi', substr( chkm_sms_link( '+1 555 123 4567', 'Hi' ), 4 ), 'A leading + is kept.' );
		$this->assertSame( 'sms:5551234567', chkm_sms_link( '555.123.4567', '' ) );
		$this->assertSame( '', chkm_sms_link( 'none', 'Hi' ), 'No digits, no link.' );
		$this->assertSame( 'sms:5551234567?&body=%C3%A9', chkm_sms_link( '5551234567', 'é' ) );
	}
}
