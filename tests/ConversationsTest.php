<?php
use PHPUnit\Framework\TestCase;

final class ConversationsTest extends TestCase {

	public function test_family_may_reply_while_checked_in_and_two_hours_after() {
		$now = 1800000000;
		$this->assertTrue( chkm_conversation_open_rule( true, null, $now ), 'Someone is still checked in.' );
		$this->assertTrue( chkm_conversation_open_rule( false, $now - HOUR_IN_SECONDS, $now ), 'An hour after the last check-out.' );
		$this->assertFalse( chkm_conversation_open_rule( false, $now - 2 * HOUR_IN_SECONDS, $now ), 'Two hours after: closed.' );
		$this->assertFalse( chkm_conversation_open_rule( false, null, $now ), 'Nobody checked in and no check-out known.' );
	}

	public function test_burst_limit_counts_only_recent_replies() {
		$now    = 1800000000;
		$recent = array_fill( 0, CHKM_CONVERSATION_BURST - 1, $now - 60 );
		$this->assertTrue( chkm_conversation_rate_ok( $recent, $now ) );
		$recent[] = $now - 30;
		$this->assertFalse( chkm_conversation_rate_ok( $recent, $now ), 'The limit is reached.' );
		$old = array_fill( 0, 20, $now - CHKM_CONVERSATION_BURST_WINDOW - 1 );
		$this->assertTrue( chkm_conversation_rate_ok( $old, $now ), 'Older replies do not count.' );
	}

	public function test_typed_text_is_cleaned_and_cut() {
		$this->assertSame( "Thank you!\nHe is allergic to peanuts.", chkm_conversation_clean_text( "  Thank   <b>you</b>!\r\n He is allergic to peanuts.  " ) );
		$this->assertSame( "a\n\nb", chkm_conversation_clean_text( "a\n\n\n\n\nb" ), 'At most one blank line.' );
		$this->assertSame( '', chkm_conversation_clean_text( " \n <i></i> " ) );
		$this->assertSame( CHKM_PARENT_MESSAGE_MAX, mb_strlen( chkm_conversation_clean_text( str_repeat( 'é', 900 ) ) ) );
	}

	public function test_first_name_and_kinds() {
		$this->assertSame( 'Ana', chkm_first_name( '  Ana María Diaz ' ) );
		$this->assertSame( '', chkm_first_name( '' ) );
		$this->assertSame( array( 'message', 'urgent', 'received', 'reply' ), array_keys( chkm_conversation_kinds() ) );
	}

	public function test_messaging_is_a_module_every_check_in_type_starts_with() {
		$this->assertTrue( chkm_workspace_modules()['messaging']['available'] );
		foreach ( chkm_workspace_types() as $key => $type ) {
			if ( in_array( 'checkin', $type['modules'], true ) ) {
				$this->assertContains( 'messaging', $type['modules'], $key );
			}
		}
	}
}
