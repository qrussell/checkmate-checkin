<?php
/**
 * Tidying messages with families: only the workspace owner and leaders may
 * delete a conversation, deleting it also takes its text out of the log, and
 * a workspace's "Delete old messages" removes what is older than its choice.
 */
final class ConversationCleanupTest extends CHKM_Integration_TestCase {

	/**
	 * A messaging workspace with one family conversation holding a staff
	 * message (logged like Message parent does) and the family's reply.
	 *
	 * @return array{0: int, 1: object}
	 */
	private function conversation_with_messages() {
		$ws           = $this->make_workspace( array( 'checkin', 'rooms', 'messaging' ) );
		$family       = $this->make_household( array( 'Leo' ) );
		$conversation = chkm_family_conversation( $ws, array( 'household_id' => $family['id'] ) );
		$this->assertNotEmpty( $conversation, 'conversation made' );
		$this->assertNotEmpty( chkm_add_conversation_message( $conversation, 'staff', 'message', 'Leo needs a change of clothes.' ) );
		chkm_log(
			'parent_messaged',
			$ws,
			'attendance',
			7,
			array(
				'family'       => 'Diaz family',
				'message'      => 'Leo needs a change of clothes.',
				'conversation' => (int) $conversation->id,
			)
		);
		$this->assertNotEmpty( chkm_add_conversation_message( $conversation, 'family', 'reply', 'On my way.' ) );
		chkm_log(
			'family_replied',
			$ws,
			'conversation',
			(int) $conversation->id,
			array(
				'family'  => 'Diaz family',
				'message' => 'On my way.',
			)
		);
		return array( $ws, chkm_get_conversation( (int) $conversation->id ) );
	}

	/**
	 * The texts of a workspace's log lines for an action.
	 *
	 * @param int    $ws     Workspace id.
	 * @param string $action Log action.
	 * @return array
	 */
	private function logged( $ws, $action ) {
		global $wpdb;
		$t    = chkm_table( 'audit_log' );
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT details FROM {$t} WHERE workspace_id = %d AND action = %s ORDER BY id", $ws, $action ) ); // phpcs:ignore
		return array_map(
			function ( $json ) {
				return json_decode( $json, true );
			},
			$rows
		);
	}

	public function test_only_owner_and_leaders_may_delete() {
		list( $ws, $conversation ) = $this->conversation_with_messages();
		$leader = self::factory()->user->create();
		$staff  = self::factory()->user->create();
		chkm_set_workspace_role( $ws, $leader, CHKM_WORKSPACE_ADMIN_ROLE );
		chkm_set_workspace_role( $ws, $staff, 'coordinator' );

		$this->assertTrue( chkm_may_delete_conversation( $conversation, $leader ) );
		$this->assertFalse( chkm_may_delete_conversation( $conversation, $staff ), 'coordinators archive, never delete' );
		$this->assertFalse( chkm_may_delete_conversation( chkm_team_conversation( $ws ), $leader ), 'team chat is never deleted whole' );
	}

	public function test_delete_removes_messages_and_their_text_in_the_log() {
		list( $ws, $conversation ) = $this->conversation_with_messages();

		$this->assertSame( 2, chkm_delete_conversation( $conversation ) );
		$this->assertNull( chkm_get_conversation( (int) $conversation->id ) );
		$this->assertSame( array(), chkm_conversation_messages( (int) $conversation->id ) );
		$sent  = $this->logged( $ws, 'parent_messaged' );
		$reply = $this->logged( $ws, 'family_replied' );
		$this->assertSame( '(message deleted)', $sent[0]['message'] );
		$this->assertSame( 'Diaz family', $sent[0]['family'], 'the log still says a message was sent' );
		$this->assertSame( '(message deleted)', $reply[0]['message'] );
		$gone = $this->logged( $ws, 'conversation_deleted' );
		$this->assertSame( 2, $gone[0]['messages'] );
		$this->assertArrayNotHasKey( 'message', $gone[0] );
	}

	public function test_delete_leaves_other_conversations_alone() {
		list( $ws, $conversation ) = $this->conversation_with_messages();
		$other = chkm_family_conversation( $ws, array( 'household_id' => $this->make_household( array( 'Ana' ) )['id'] ) );
		chkm_add_conversation_message( $other, 'staff', 'message', 'Ana did great today.' );
		chkm_log( 'parent_messaged', $ws, 'attendance', 8, array( 'message' => 'Ana did great today.', 'conversation' => (int) $other->id ) );

		chkm_delete_conversation( $conversation );
		$this->assertCount( 1, chkm_conversation_messages( (int) $other->id ) );
		$sent = $this->logged( $ws, 'parent_messaged' );
		$this->assertSame( 'Ana did great today.', $sent[1]['message'] );
	}

	public function test_workspace_setting_deletes_only_older_messages() {
		global $wpdb;
		list( $ws, $conversation ) = $this->conversation_with_messages();
		$team = chkm_team_conversation( $ws );
		chkm_add_conversation_message( $team, 'staff', 'message', 'Running late.' );
		$quiet = chkm_family_conversation( $ws, array( 'household_id' => $this->make_household( array( 'Ana' ) )['id'] ) );
		chkm_add_conversation_message( $quiet, 'staff', 'message', 'See you Sunday.' );

		// Everything so far happened 40 days ago, except one new reply.
		$old  = gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS );
		$msgs = chkm_table( 'conversation_messages' );
		$conv = chkm_table( 'conversations' );
		$log  = chkm_table( 'audit_log' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$msgs} SET created_at = %s", $old ) ); // phpcs:ignore
		$wpdb->query( $wpdb->prepare( "UPDATE {$conv} SET last_at = %s, created_at = %s", $old, $old ) ); // phpcs:ignore
		$wpdb->query( $wpdb->prepare( "UPDATE {$log} SET created_at = %s", $old ) ); // phpcs:ignore
		chkm_add_conversation_message( chkm_get_conversation( (int) $conversation->id ), 'family', 'reply', 'Thanks!' );

		$this->assertSame( array(), chkm_run_message_cleanup(), 'nothing happens while the workspace keeps messages' );
		chkm_update_workspace( $ws, array( 'message_keep_days' => 30 ) );
		$done = chkm_run_message_cleanup();
		$this->assertSame( 4, $done[ $ws ] );

		$left = chkm_conversation_messages( (int) $conversation->id );
		$this->assertCount( 1, $left );
		$this->assertSame( 'Thanks!', $left[0]->body );
		$this->assertNotNull( chkm_get_conversation( (int) $team->id ), 'the team conversation stays, empty' );
		$this->assertSame( array(), chkm_conversation_messages( (int) $team->id ) );
		$this->assertNull( chkm_get_conversation( (int) $quiet->id ), 'an emptied family conversation goes' );
		$this->assertSame( '(message deleted)', $this->logged( $ws, 'family_replied' )[0]['message'] );
	}

	public function test_setting_choices_are_cleaned() {
		$this->assertSame( 90, chkm_clean_message_keep_days( '90' ) );
		$this->assertSame( 0, chkm_clean_message_keep_days( 45 ) );
		$this->assertSame( 0, chkm_clean_message_keep_days( 'forever' ) );
	}
}
