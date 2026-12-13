<?php
/**
 * Full removal on uninstall: which accounts go, whose posts are kept, which
 * logos go and that every scheduled job is cleared. Dropping the tables is
 * checked on a real site, since tests here run inside one transaction.
 */
final class UninstallTest extends CHKM_Integration_TestCase {

	/**
	 * A user with these roles.
	 *
	 * @param string[] $roles Role slugs.
	 * @return int
	 */
	private function user_with( array $roles ) {
		$id   = self::factory()->user->create( array( 'role' => array_shift( $roles ) ) );
		$user = new WP_User( $id );
		foreach ( $roles as $role ) {
			$user->add_role( $role );
		}
		return $id;
	}

	public function test_only_accounts_with_nothing_but_checkmate_roles_are_picked() {
		$member         = $this->user_with( array( 'chkm_member' ) );
		$manager        = $this->user_with( array( 'chkm_manager' ) );
		$both           = $this->user_with( array( 'chkm_member', 'chkm_manager' ) );
		$editor_member  = $this->user_with( array( 'editor', 'chkm_member' ) );
		$subscriber_mgr = $this->user_with( array( 'subscriber', 'chkm_manager' ) );
		$admin          = $this->user_with( array( 'administrator', 'chkm_member' ) );
		$plain          = $this->user_with( array( 'subscriber' ) );

		$ids = chkm_checkmate_only_user_ids();
		$this->assertEqualsCanonicalizing( array( $member, $manager, $both ), $ids );
		foreach ( array( $editor_member, $subscriber_mgr, $admin, $plain ) as $kept ) {
			$this->assertNotContains( $kept, $ids );
		}
	}

	public function test_deleted_accounts_hand_their_posts_to_the_admin_deleting_the_plugin() {
		$admin  = $this->user_with( array( 'administrator' ) );
		$member = $this->user_with( array( 'chkm_member' ) );
		$editor = $this->user_with( array( 'editor', 'chkm_member' ) );
		$post   = self::factory()->post->create( array( 'post_author' => $member ) );
		wp_set_current_user( $admin );

		$deleted = chkm_delete_checkmate_only_users();

		$this->assertContains( $member, $deleted );
		$this->assertFalse( get_userdata( $member ) );
		$this->assertInstanceOf( WP_User::class, get_userdata( $editor ) );
		$this->assertSame( $admin, (int) get_post( $post )->post_author );
	}

	public function test_sign_ups_waiting_for_approval_are_picked_but_a_plain_subscriber_is_not() {
		$pending = wp_insert_user(
			array(
				'user_login' => 'waiting',
				'user_pass'  => 'x',
				'user_email' => 'waiting@example.com',
				'role'       => '',
			)
		);
		update_user_meta( $pending, 'chkm_pending', 1 );
		$subscriber = $this->user_with( array( 'subscriber' ) );

		$ids = chkm_checkmate_only_user_ids();
		$this->assertContains( $pending, $ids );
		$this->assertNotContains( $subscriber, $ids );
	}

	public function test_the_admin_running_it_is_never_deleted() {
		$me = $this->user_with( array( 'chkm_manager' ) );
		wp_set_current_user( $me );
		$this->assertNotContains( $me, chkm_checkmate_only_user_ids() );
	}

	public function test_logos_checkmate_uploaded_go_but_the_site_logo_stays() {
		$marked  = self::factory()->attachment->create( array( 'post_mime_type' => 'image/png' ) );
		$branded = self::factory()->attachment->create( array( 'post_mime_type' => 'image/png' ) );
		$site    = self::factory()->attachment->create( array( 'post_mime_type' => 'image/png' ) );
		$other   = self::factory()->attachment->create( array( 'post_mime_type' => 'image/png' ) );
		chkm_mark_media( $marked );
		update_option( 'chkm_ws_branding', array( 3 => array( 'logo_id' => $branded ) ) );
		update_option( 'chkm_branding', array( 'logo_id' => $site ) );
		set_theme_mod( 'custom_logo', $site );

		$ids = chkm_uninstall_media_ids();

		$this->assertEqualsCanonicalizing( array( $marked, $branded ), $ids );
		$this->assertNotContains( $other, $ids );
	}

	public function test_a_logo_the_site_uses_in_a_page_or_as_a_featured_image_stays() {
		$in_page  = self::factory()->attachment->create( array( 'post_mime_type' => 'image/png' ) );
		$featured = self::factory()->attachment->create( array( 'post_mime_type' => 'image/png' ) );
		update_option( 'chkm_branding', array( 'logo_id' => $in_page ) );
		update_option( 'chkm_poster_styles', array( 'default' => array( 'logo_id' => $featured ) ) );
		self::factory()->post->create( array( 'post_content' => '<img class="wp-image-' . $in_page . '" src="x.png">' ) );
		update_post_meta( self::factory()->post->create(), '_thumbnail_id', $featured );

		$this->assertSame( array(), chkm_uninstall_media_ids() );
	}

	public function test_every_checkmate_job_is_unscheduled_whatever_its_arguments() {
		wp_schedule_single_event( time() + 60, 'chkm_send_job', array( 42 ) );
		wp_schedule_event( time() + 60, 'hourly', 'chkm_code_refresh' );
		wp_schedule_event( time() + 60, 'hourly', 'someone_elses_job' );

		chkm_uninstall_cron();

		$this->assertFalse( wp_next_scheduled( 'chkm_send_job', array( 42 ) ) );
		$this->assertFalse( wp_next_scheduled( 'chkm_code_refresh' ) );
		$this->assertNotFalse( wp_next_scheduled( 'someone_elses_job' ) );
		wp_clear_scheduled_hook( 'someone_elses_job' );
	}

	public function test_full_removal_setting_needs_the_data_box_too() {
		$base = array_merge( chkm_get_settings(), array( 'delete_on_uninstall' => false ) );
		$on   = chkm_sanitize_settings(
			array_merge(
				$base,
				array(
					'delete_on_uninstall'       => '1',
					'delete_users_on_uninstall' => '1',
				)
			)
		);
		$off  = chkm_sanitize_settings( array_merge( $base, array( 'delete_users_on_uninstall' => '1' ) ) );
		$this->assertTrue( $on['delete_users_on_uninstall'] );
		$this->assertFalse( $off['delete_users_on_uninstall'] );
	}
}
