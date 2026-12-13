<?php
/**
 * Ending practice: the End practice button shows for whoever may end it,
 * on the practice bar and the Home card, even after the real workspace is
 * archived, and never for team members who only take part.
 */
final class PracticeEndTest extends CHKM_Integration_TestCase {

	/**
	 * Start practice for a workspace as its admin.
	 *
	 * @return array{0: object, 1: int, 2: object} Real workspace, its admin's id, practice workspace.
	 */
	private function start_practice() {
		$ws_id = $this->make_workspace();
		$admin = self::factory()->user->create();
		chkm_set_workspace_role( $ws_id, $admin, CHKM_WORKSPACE_ADMIN_ROLE );
		wp_set_current_user( $admin );
		$this->forget_permissions();
		$practice = chkm_start_practice( chkm_get_workspace( $ws_id ) );
		$this->assertNotEmpty( $practice, 'practice started' );
		return array( chkm_get_workspace( $ws_id ), $admin, $practice );
	}

	/** Practice mutes mail for the rest of a request; the next test is a new one. */
	public function tear_down() {
		chkm_practice_mute( false );
		parent::tear_down();
	}

	/** Permissions are cached per request. */
	private function forget_permissions() {
		unset( $GLOBALS['chkm_permission_cache'] );
	}

	/**
	 * Output of a render function.
	 *
	 * @param callable $render Function.
	 * @param mixed    ...$args Its arguments.
	 * @return string
	 */
	private function html( $render, ...$args ) {
		ob_start();
		$render( ...$args );
		return (string) ob_get_clean();
	}

	public function test_admin_sees_end_practice_on_the_bar_and_home_card() {
		list( , , $practice ) = $this->start_practice();
		$this->assertTrue( chkm_practice_may_end( $practice ) );

		$bar = $this->html( 'chkm_render_practice_banner', $practice );
		$this->assertStringContainsString( 'name="op" value="end"', $bar );
		$this->assertStringContainsString( 'End practice', $bar );

		$card = $this->html( 'chkm_render_practice_home_card' );
		$this->assertStringContainsString( 'name="op" value="end"', $card );

		$row = chkm_practice_menu_row();
		$this->assertSame( 'Practice is on: open or end it', $row[1] );
	}

	public function test_starter_can_still_end_it_after_the_real_workspace_is_archived() {
		global $wpdb;
		list( $ws, , $practice ) = $this->start_practice();
		$wpdb->update( chkm_table( 'workspaces' ), array( 'status' => 'archived' ), array( 'id' => $ws->id ) );
		$this->forget_permissions();
		$this->assertFalse( chkm_may_run_practice( chkm_get_workspace( $ws->id ) ), 'no new practice for an archived workspace' );
		$this->assertTrue( chkm_practice_may_end( $practice ), 'but the practice it already has can be ended' );
		$this->assertStringContainsString( 'value="end"', $this->html( 'chkm_render_practice_banner', $practice ) );
		$this->assertTrue( chkm_end_practice( $practice ) );
		$this->assertNull( chkm_practice_for( $ws->id ) );
	}

	public function test_team_member_who_only_takes_part_gets_no_end_button() {
		list( $ws, , $practice ) = $this->start_practice();
		$helper = self::factory()->user->create();
		chkm_set_workspace_role( $ws->id, $helper, 'member' );
		chkm_set_workspace_role( $practice->id, $helper, 'member' );
		wp_set_current_user( $helper );
		$this->forget_permissions();
		$this->assertFalse( chkm_practice_may_end( $practice ) );
		$bar = $this->html( 'chkm_render_practice_banner', $practice );
		$this->assertStringContainsString( 'Practice guide', $bar );
		$this->assertStringNotContainsString( 'value="end"', $bar );
	}
}
