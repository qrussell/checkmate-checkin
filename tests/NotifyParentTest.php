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
}
