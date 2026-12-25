<?php
/**
 * Sharing a pickup code with someone by name: their own code, saved with
 * their name and email, that works only while the children are here.
 */
final class PickupShareTest extends CHKM_Integration_TestCase {

	/** @var object */
	private $event;
	/** @var object */
	private $household;
	/** @var array */
	private $family;
	/** @var string */
	private $code;

	/** Leo and Sofia, checked in by their signed-in mother. */
	private function family_here() {
		$maria = self::factory()->user->create( array( 'display_name' => 'Maria Diaz' ) );
		wp_set_current_user( $maria );
		$this->event     = $this->make_event( $this->make_workspace() );
		$this->family    = $this->make_household( array( 'Leo', 'Sofia' ), $maria );
		$this->household = chkm_get_household( $this->family['id'] );
		$this->code      = $this->check_in_household( $this->event, $this->family, array( 'Leo', 'Sofia' ) )['pickup_code'];
	}

	public function test_a_named_person_gets_their_own_code_for_these_children_only() {
		$this->family_here();
		$other = $this->make_household( array( 'Mia' ) );
		$this->check_in_household( $this->event, $other, array( 'Mia' ) );

		$share = chkm_share_pickup_code( $this->household, $this->event, $this->code, '  Rosa   Lopez ' );

		$this->assertSame( 'Rosa Lopez', $share->name );
		$this->assertSame( 'Maria Diaz', $share->shared_name );
		$this->assertNotSame( $this->code, $share->code );
		$this->assertSame( CHKM_PICKUP_CODE_LENGTH, strlen( $share->code ) );
		$found = chkm_find_pickup_share( $this->event, strtolower( $share->code ) );
		$this->assertSame( (int) $share->id, (int) $found->id );
		$this->assertNull( chkm_find_pickup_share( $this->event, $this->code ), "the parent's own code is not a shared one" );
		$covered = array();
		foreach ( chkm_get_open_checkins( $this->event->id ) as $row ) {
			if ( chkm_pickup_share_covers( $found, $row ) ) {
				$covered[] = $row->member_name;
			}
		}
		$this->assertSame( array( 'Leo Diaz', 'Sofia Diaz' ), $covered );

		$again = chkm_share_pickup_code( $this->household, $this->event, $this->code, 'rosa lopez' );
		$this->assertSame( (int) $share->id, (int) $again->id, 'the same person keeps one code' );
	}

	public function test_they_may_pick_up_only_until_the_code_ends_and_stay_selectable() {
		$this->family_here();
		$share = chkm_share_pickup_code( $this->household, $this->event, $this->code, 'Rosa Lopez', 'rosa@example.org' );
		$names = function () {
			$shares = chkm_pickup_shares_by_household( chkm_get_active_pickup_shares( $this->event->id ) );
			return wp_list_pluck( chkm_household_handover_adults( $this->family['id'], $shares[ $this->family['id'] ] ?? array() )['pickup'], 'name' );
		};
		$this->assertSame( array( 'Rosa Lopez' ), $names() );

		$open = chkm_get_open_checkins( $this->event->id );
		chkm_check_out( $this->event, array( $open[0] ), array( 'method' => 'pickup_code' ) );
		$this->assertSame( array( 'Rosa Lopez' ), $names(), 'Sofia is still here' );

		chkm_check_out( $this->event, array( $open[1] ), array( 'method' => 'pickup_code' ) );
		$this->assertSame( array(), $names(), 'no longer a pickup person' );
		$this->assertNull( chkm_find_pickup_share( $this->event, $share->code ) );
		$this->assertSame( array(), chkm_get_authorized_adults( $this->family['id'] ), 'never on the lasting list' );
		$this->assertSame(
			array(
				array(
					'name'  => 'Rosa Lopez',
					'email' => 'rosa@example.org',
				),
			),
			chkm_pickup_people_choices( $this->family['id'] )
		);
		$this->assertSame( 'gone', chkm_share_pickup_code( $this->household, $this->event, $this->code, 'Rosa Lopez' ) );

		chkm_forget_pickup_name( $this->family['id'], 'Rosa Lopez' );
		$this->assertSame( array(), chkm_pickup_people_choices( $this->family['id'] ) );
	}

	public function test_a_code_ends_after_a_day_even_when_nobody_was_checked_out() {
		global $wpdb;
		$this->family_here();
		$share = chkm_share_pickup_code( $this->household, $this->event, $this->code, 'Rosa Lopez' );
		$wpdb->update( chkm_table( 'pickup_shares' ), array( 'created_at' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS - 5 ) ), array( 'id' => $share->id ) );
		$this->assertNull( chkm_find_pickup_share( $this->event, $share->code ) );
	}

	public function test_stopping_ends_the_code_and_only_the_family_can() {
		$this->family_here();
		$share = chkm_share_pickup_code( $this->household, $this->event, $this->code, 'Rosa Lopez' );
		$other = $this->make_household( array( 'Mia' ) );

		$this->assertFalse( chkm_stop_pickup_share( $other['id'], $share->id ) );
		$this->assertNotNull( chkm_find_pickup_share( $this->event, $share->code ) );
		$this->assertTrue( chkm_stop_pickup_share( $this->family['id'], $share->id ) );
		$this->assertNull( chkm_find_pickup_share( $this->event, $share->code ) );

		$actions = wp_list_pluck( chkm_get_audit_log( (int) $this->event->workspace_id ), 'action' );
		$this->assertContains( 'pickup_shared', $actions );
		$this->assertContains( 'pickup_share_stopped', $actions );
	}

	public function test_nobody_on_the_not_allowed_list_can_be_given_a_code_or_keep_one() {
		$this->family_here();
		$share = chkm_share_pickup_code( $this->household, $this->event, $this->code, 'Rosa Lopez' );
		foreach ( array( 'Rosa Lopez', 'Victor Diaz' ) as $name ) {
			chkm_add_authorized_adult(
				$this->family['id'],
				array(
					'name'    => $name,
					'blocked' => true,
				)
			);
		}
		$this->assertSame( 'blocked', chkm_share_pickup_code( $this->household, $this->event, $this->code, 'victor  DIAZ' ) );
		$this->assertNull( chkm_find_pickup_share( $this->event, $share->code ), 'blocked since' );
		$this->assertSame( array(), chkm_pickup_people_choices( $this->family['id'] ) );
	}

	public function test_only_a_few_people_at_a_time_and_a_name_is_needed() {
		$this->family_here();
		$this->assertSame( 'name', chkm_share_pickup_code( $this->household, $this->event, $this->code, '  ' ) );
		for ( $i = 1; $i <= CHKM_PICKUP_SHARE_LIMIT; $i++ ) {
			$this->assertIsObject( chkm_share_pickup_code( $this->household, $this->event, $this->code, 'Helper ' . $i ) );
		}
		$this->assertSame( 'limit', chkm_share_pickup_code( $this->household, $this->event, $this->code, 'One More' ) );
	}

	public function test_the_code_is_emailed_with_its_name_and_never_the_parents_own_code() {
		$this->family_here();
		$share = chkm_share_pickup_code( $this->household, $this->event, $this->code, 'Rosa Lopez', 'rosa@example.org' );
		$this->assertSame( 'sent', chkm_email_pickup_share( $share, $this->event, array( 'Leo Diaz', 'Sofia Diaz' ) ) );
		$mail = $this->sent_mail()[0];
		$this->assertSame( 'rosa@example.org', $mail['to'][0][0] );
		$this->assertStringContainsString( $share->code, $mail['body'] );
		$this->assertStringContainsString( 'Rosa Lopez', $mail['body'] );
		$this->assertStringContainsString( 'Leo Diaz, Sofia Diaz', $mail['body'] );
		$this->assertStringNotContainsString( $this->code, $mail['subject'] . $mail['body'] );

		for ( $i = 1; $i < CHKM_PICKUP_SHARE_EMAIL_LIMIT; $i++ ) {
			$this->assertSame( 'sent', chkm_email_pickup_share( $share, $this->event, array( 'Leo Diaz' ) ) );
		}
		$this->assertSame( 'limit', chkm_email_pickup_share( $share, $this->event, array( 'Leo Diaz' ) ) );
	}

	public function test_offline_a_shared_code_checks_out_under_the_persons_name() {
		$this->family_here();
		$share = chkm_share_pickup_code( $this->household, $this->event, $this->code, 'Rosa Lopez' );
		$row   = chkm_get_open_checkins( $this->event->id )[0];
		$list  = chkm_offline_roster( $this->event, array( 'staff' => true, 'check_out' => true ) );
		$this->assertSame( 'Rosa Lopez', $list['open'][0]['s'][0]['n'] );
		$this->assertSame( chkm_offline_hash( $list['salt'], $share->code ), $list['open'][0]['s'][0]['h'] );
		$this->assertStringNotContainsString( '"' . $share->code . '"', wp_json_encode( $list ), 'only a hash of the code' );

		chkm_stop_pickup_share( $this->family['id'], $share->id );
		$this->assertSame( (int) $share->id, (int) chkm_pickup_share_for_checkin( $row, $share->code )->id, 'the child already went home' );
		$this->assertNull( chkm_pickup_share_for_checkin( $row, 'ZZZZ' ) );
	}

	public function test_erasing_removes_the_people_a_family_named() {
		global $wpdb;
		$this->family_here();
		$table = chkm_table( 'pickup_shares' );
		chkm_share_pickup_code( $this->household, $this->event, $this->code, 'Rosa Lopez', 'rosa@example.org' );
		chkm_share_pickup_code( $this->household, $this->event, $this->code, 'Ben Park' );

		$this->assertTrue( chkm_privacy_erase( 'rosa@example.org' )['items_removed'] );
		$this->assertSame( array( 'Ben Park' ), $wpdb->get_col( "SELECT name FROM {$table}" ) ); // phpcs:ignore

		chkm_erase_household( $this->family['id'] );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) ); // phpcs:ignore
		$log = chkm_table( 'audit_log' );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$log} WHERE details LIKE '%Ben Park%'" ) ); // phpcs:ignore
	}
}
