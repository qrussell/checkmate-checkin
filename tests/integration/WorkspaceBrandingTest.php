<?php
/**
 * A workspace's own branding: the site setting, the owner's request, the
 * approval, and where the approved look shows.
 */
final class WorkspaceBrandingTest extends CHKM_Integration_TestCase {

	/** An owner without oversight, and the workspace they run. */
	private function owner_and_workspace() {
		$owner = self::factory()->user->create( array( 'user_email' => 'owner@example.org' ) );
		wp_set_current_user( $owner );
		$id = $this->make_workspace();
		chkm_set_workspace_owner( $id, $owner );
		unset( $GLOBALS['chkm_permission_cache'] );
		return array( $owner, chkm_get_workspace( $id ) );
	}

	private function look() {
		return array(
			'source'  => 'custom',
			'primary' => '#8a2be2',
			'header'  => 'rgb(20, 20, 80)',
		);
	}

	public function test_ask_first_waits_for_approval() {
		update_option( CHKM_WS_BRANDING_POLICY_OPTION, 'ask' );
		list( , $ws ) = $this->owner_and_workspace();
		$this->assertTrue( chkm_can( 'edit_workspace', (int) $ws->id ), 'owner may edit' );
		$this->assertFalse( chkm_oversees_workspace( $ws ), 'owner does not oversee' );

		$this->assertSame( 'requested', chkm_save_ws_branding( $ws, $this->look() ) );
		$this->assertNull( chkm_ws_branding_live( (int) $ws->id ), 'nothing shows before approval' );
		$this->assertGreaterThanOrEqual( 0, chkm_branding_org_id( null, (int) $ws->id ) );
		$this->assertNotEmpty( $this->sent_mail(), 'approvers emailed' );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		unset( $GLOBALS['chkm_permission_cache'] );
		$this->assertSame( array( (int) $ws->id ), array_map( 'intval', wp_list_pluck( chkm_pending_ws_branding(), 'id' ) ) );
		$this->assertTrue( chkm_approve_ws_branding( $ws ) );

		$key = chkm_branding_org_id( null, (int) $ws->id );
		$this->assertSame( -(int) $ws->id, $key );
		$brand = chkm_branding( $key );
		$this->assertSame( '#8a2be2', $brand['primary'] );
		$this->assertSame( '#141450', $brand['header'] );
		$event = $this->make_event( (int) $ws->id );
		$this->assertSame( -(int) $ws->id, chkm_branding_org_id( $event ), 'its activities follow' );
		$this->assertSame( array(), chkm_pending_ws_branding() );
	}

	public function test_declined_keeps_current_look() {
		update_option( CHKM_WS_BRANDING_POLICY_OPTION, 'ask' );
		list( , $ws ) = $this->owner_and_workspace();
		chkm_save_ws_branding( $ws, $this->look() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( chkm_decline_ws_branding( $ws ) );
		$this->assertNull( chkm_ws_branding_live( (int) $ws->id ) );
		$this->assertNull( chkm_get_ws_branding( (int) $ws->id )['pending'] );
	}

	public function test_allowed_saves_at_once_and_not_allowed_hides_it() {
		update_option( CHKM_WS_BRANDING_POLICY_OPTION, 'yes' );
		list( , $ws ) = $this->owner_and_workspace();
		$this->assertSame( 'saved', chkm_save_ws_branding( $ws, $this->look() ) );
		$this->assertSame( -(int) $ws->id, chkm_branding_org_id( null, (int) $ws->id ) );

		update_option( CHKM_WS_BRANDING_POLICY_OPTION, 'no' );
		$this->assertNull( chkm_ws_branding_live( (int) $ws->id ), 'switching the site setting off hides it' );
		$this->assertGreaterThanOrEqual( 0, chkm_branding_org_id( null, (int) $ws->id ) );
		$this->assertSame( 'refused', chkm_save_ws_branding( $ws, $this->look() ) );

		// Going back to the site's look never needs approval.
		update_option( CHKM_WS_BRANDING_POLICY_OPTION, 'ask' );
		$this->assertSame( 'saved', chkm_save_ws_branding( $ws, array( 'source' => 'inherit' ) ) );
		$this->assertNull( chkm_ws_branding_live( (int) $ws->id ) );
	}
}
