<?php
/**
 * A pickup code works only for a verified name: a parent, someone a parent
 * shared a code with, or someone on the pickup list whom a coordinator
 * verified. A guest's code works for the adult who checked the children in.
 */
final class PickupPeopleTest extends CHKM_Integration_TestCase {

	/** @var object */
	private $event;
	/** @var array */
	private $family;
	/** @var string */
	private $code;
	/** @var object The grandmother on the pickup list. */
	private $rosa;

	/** Leo, checked in by his mother, with a grandmother on the pickup list and an uncle who may not. */
	private function family_here() {
		$maria       = self::factory()->user->create( array( 'display_name' => 'Mia D', 'first_name' => 'María', 'last_name' => 'Díaz' ) ); // phpcs:ignore
		$this->event  = $this->make_event( $this->make_workspace() );
		$this->family = $this->make_household( array( 'Leo' ), $maria );
		chkm_add_authorized_adult( $this->family['id'], array( 'name' => 'Rosa Lopez', 'relationship' => 'Grandmother' ) ); // phpcs:ignore
		chkm_add_authorized_adult( $this->family['id'], array( 'name' => 'Victor Diaz', 'blocked' => true ) ); // phpcs:ignore
		$this->code = $this->check_in_household( $this->event, $this->family, array( 'Leo' ) )['pickup_code'];
		foreach ( chkm_get_authorized_adults( $this->family['id'] ) as $adult ) {
			if ( 'Rosa Lopez' === $adult->name ) {
				$this->rosa = $adult;
			}
		}
	}

	/** Lists of names for the open check-in. */
	private function people() {
		$row    = chkm_get_open_checkins( $this->event->id )[0];
		$people = chkm_checkin_pickup_people( $row, chkm_get_active_pickup_shares( $this->event->id ) );
		return array_map(
			function ( $adults ) {
				return array_values( wp_list_pluck( $adults, 'name' ) );
			},
			$people
		);
	}

	/** The name a check-out by code is recorded under, or null when refused. */
	private function verified_name( $typed, array $post = array() ) {
		$stop = function () {
			throw new RuntimeException( 'refused' );
		};
		add_filter( 'wp_redirect', $stop );
		try {
			return chkm_checkout_verified_name( $this->event, chkm_get_open_checkins( $this->event->id ), $typed, $post, array() )[0];
		} catch ( RuntimeException $e ) {
			return null;
		} finally {
			remove_filter( 'wp_redirect', $stop );
		}
	}

	public function test_being_on_the_pickup_list_is_not_enough() {
		$this->family_here();
		$this->assertSame( array( 'parents' => array( 'Mia D' ), 'pickup' => array(), 'blocked' => array( 'Victor Diaz' ), 'ask' => array( 'Rosa Lopez' ) ), $this->people() ); // phpcs:ignore

		$this->assertSame( 'Mia D', $this->verified_name( 'mia d' ) );
		$this->assertSame( 'Mia D', $this->verified_name( 'Maria L. Diaz' ), "the account's first and last name count too" );
		foreach ( array( 'Rosa Lopez', 'Victor Diaz', 'Maria', 'Diaz', 'Someone New', '...' ) as $name ) {
			$this->assertNull( $this->verified_name( $name ), $name );
		}
	}

	public function test_a_shared_code_verifies_the_person_while_it_works() {
		$this->family_here();
		$household = chkm_get_household( $this->family['id'] );
		$share     = chkm_share_pickup_code( $household, $this->event, $this->code, 'Rosa Lopez' );
		chkm_share_pickup_code( $household, $this->event, $this->code, 'Ben Park' );
		$this->assertSame( array( 'Rosa Lopez', 'Ben Park' ), $this->people()['pickup'] );
		$this->assertSame( array(), $this->people()['ask'] );

		chkm_stop_pickup_share( $this->family['id'], $share->id );
		$this->assertSame( array( 'Ben Park' ), $this->people()['pickup'] );
		$this->assertSame( array( 'Rosa Lopez' ), $this->people()['ask'] );
	}

	public function test_a_coordinator_verifies_someone_for_their_own_workspace() {
		$this->family_here();
		$ws    = (int) $this->event->workspace_id;
		$staff = self::factory()->user->create();
		$coord = self::factory()->user->create();
		chkm_set_workspace_role( $ws, $staff, 'staff' );
		chkm_set_workspace_role( $ws, $coord, 'coordinator' );
		$GLOBALS['chkm_permission_cache'] = array();

		wp_set_current_user( $staff );
		$this->assertFalse( chkm_may_verify_pickup( $ws ) );
		$this->assertNull( $this->verified_name( 'Rosa Lopez', array( 'verify_pickup' => 1 ) ), 'staff cannot verify, even with the field posted' );
		$this->assertNull( $this->verified_name( 'Rosa Lopez', array( 'override' => 1 ) ), 'nor let her pick up by ID' );
		$this->assertSame( 'Mia D', $this->verified_name( 'Mia D', array( 'override' => 1 ) ), 'a parent without the code' );

		wp_set_current_user( $coord );
		$this->assertTrue( chkm_may_verify_pickup( $ws ) );
		$this->assertNull( $this->verified_name( 'Rosa Lopez' ), 'not without saying so' );
		$this->assertSame( 'Rosa Lopez', $this->verified_name( 'rosa lopez', array( 'verify_pickup' => 1 ) ) );
		$this->assertSame( 'Rosa Lopez', $this->verified_name( 'Rosa Lopez', array( 'override' => 1 ) ), 'no code: the coordinator checked her ID' );
		$this->assertNull( $this->verified_name( 'Nina Neighbor', array( 'override' => 1 ) ), 'no name on record, even for a coordinator' );
		$this->assertNull( $this->verified_name( 'Victor Diaz', array( 'verify_pickup' => 1 ) ), 'never someone who may not pick up' );

		$this->assertTrue( chkm_set_pickup_verified( $this->rosa, $ws, true ) );
		$this->assertSame( array( 'Rosa Lopez' ), $this->people()['pickup'] );
		$rosa = chkm_get_authorized_adults( $this->family['id'] )[0];
		$this->assertFalse( chkm_pickup_verified( $rosa, $ws + 1 ), 'only in this workspace' );
		$this->assertContains( 'pickup_verified', wp_list_pluck( chkm_get_audit_log( $ws ), 'action' ) );

		chkm_set_pickup_verified( $rosa, $ws, false );
		$this->assertSame( array( 'Rosa Lopez' ), $this->people()['ask'] );
	}

	public function test_a_signed_in_pickup_person_needs_verifying_and_a_parent_does_not() {
		global $wpdb;
		$this->family_here();
		$ws   = (int) $this->event->workspace_id;
		$rosa = self::factory()->user->create( array( 'display_name' => 'Rosa Lopez' ) );
		$wpdb->update( chkm_table( 'authorized_adults' ), array( 'user_id' => $rosa ), array( 'id' => $this->rosa->id ) );
		$owner = (int) chkm_get_household( $this->family['id'] )->owner_user_id;

		$this->assertTrue( chkm_user_pickup_verified( $owner, $this->family['id'], $ws ) );
		$this->assertFalse( chkm_user_pickup_verified( $rosa, $this->family['id'], $ws ) );
		chkm_set_pickup_verified( $this->rosa, $ws, true );
		$this->assertTrue( chkm_user_pickup_verified( $rosa, $this->family['id'], $ws ) );
	}

	public function test_a_guests_code_works_for_the_adult_who_checked_in() {
		$this->event = $this->make_event( $this->make_workspace() );
		chkm_check_in(
			$this->event,
			array( array( 'first_name' => 'Olivia', 'last_name' => 'Hart', 'member_type' => 'child' ) ), // phpcs:ignore
			array( 'method' => 'guest', 'signature' => "Rachel O'Hart", 'guest_phone' => '5125550111', 'staff' => false ) // phpcs:ignore
		);
		$this->assertSame( "Rachel O'Hart", $this->verified_name( 'rachel ohart' ) );
		$this->assertNull( $this->verified_name( 'Olivia Hart' ) );
	}

	/** Olivia, checked in by a guest who may name another parent. */
	private function guest_here( $other = '', $card = '' ) {
		$this->event = $this->make_event( $this->make_workspace() );
		$person      = array( 'first_name' => 'Olivia', 'last_name' => 'Hart', 'member_type' => 'child' ); // phpcs:ignore
		if ( '' !== $card ) {
			$person['card_number'] = $card;
		}
		chkm_check_in( $this->event, array( $person ), array( 'method' => 'guest', 'signature' => 'Rachel Hart', 'guest_phone' => '5125550111', 'other_parent' => $other, 'staff' => false ) ); // phpcs:ignore
	}

	public function test_a_guests_code_works_for_the_other_parent_they_named() {
		$this->guest_here( 'Tom Hart' );
		$this->assertSame( array( 'Rachel Hart', 'Tom Hart' ), $this->people()['pickup'] );
		$this->assertSame( 'Tom Hart', $this->verified_name( 'tom hart' ) );
		$this->assertNull( $this->verified_name( 'Ed Hart' ) );
	}

	public function test_only_a_coordinator_releases_a_guests_child_to_another_parent() {
		$this->guest_here();
		$ws    = (int) $this->event->workspace_id;
		$staff = self::factory()->user->create();
		$coord = self::factory()->user->create();
		chkm_set_workspace_role( $ws, $staff, 'staff' );
		chkm_set_workspace_role( $ws, $coord, 'coordinator' );
		$GLOBALS['chkm_permission_cache'] = array();
		$tick                             = array( 'other_parent_ok' => 1 );

		$this->assertNull( $this->verified_name( 'Tom Hart', $tick ), 'not the person themselves' );
		wp_set_current_user( $staff );
		$this->assertNull( $this->verified_name( 'Tom Hart', $tick ), 'nor other staff' );
		wp_set_current_user( $coord );
		$this->assertNull( $this->verified_name( 'Tom Hart' ), 'not without the ID check' );
		$this->assertNull( $this->verified_name( 'Tom', $tick ), 'first and last name' );
		$this->assertSame( 'Tom Hart', $this->verified_name( 'Tom Hart', $tick ) );

		// A family with a household has a list: no way round it.
		$this->family_here();
		chkm_set_workspace_role( (int) $this->event->workspace_id, $coord, 'coordinator' );
		$GLOBALS['chkm_permission_cache'] = array();
		$this->assertNull( $this->verified_name( 'Tom Hart', $tick ) );
	}

	public function test_a_sign_ups_code_works_for_whoever_signed_up_and_its_adults() {
		global $wpdb;
		$this->event = $this->make_event( $this->make_workspace() );
		$now         = current_time( 'mysql', true );
		$wpdb->insert( chkm_table( 'registrations' ), array( 'event_id' => $this->event->id, 'workspace_id' => $this->event->workspace_id, 'contact_name' => 'Dana Reed', 'status' => 'confirmed', 'created_at' => $now ) ); // phpcs:ignore
		$reg = (int) $wpdb->insert_id;
		$ids = array();
		foreach ( array( 'Sam' => 'child', 'Alex' => 'adult' ) as $first => $type ) { // phpcs:ignore
			$wpdb->insert( chkm_table( 'registration_people' ), array( 'registration_id' => $reg, 'event_id' => $this->event->id, 'first_name' => $first, 'last_name' => 'Reed', 'member_type' => $type ) ); // phpcs:ignore
			$ids[ $first ] = (int) $wpdb->insert_id;
		}
		chkm_check_in(
			$this->event,
			array( array( 'first_name' => 'Sam', 'last_name' => 'Reed', 'member_type' => 'child', 'registration_person_id' => $ids['Sam'] ) ), // phpcs:ignore
			array( 'method' => 'registration', 'signature' => 'Nobody Known', 'staff' => false ) // phpcs:ignore
		);
		$this->assertSame( array( 'Dana Reed', 'Alex Reed' ), $this->people()['pickup'] );
	}

	public function test_offline_devices_get_the_same_names_and_mark_any_other() {
		$this->family_here();
		$access = array( 'staff' => true, 'check_out' => true, 'list' => true ); // phpcs:ignore
		$list   = chkm_offline_roster( $this->event, $access );
		$this->assertSame( array( 'Mia D' ), $list['open'][0]['v'] );
		$this->assertSame( array( 'Mia D' ), $list['homes'][0]['may'] );
		$this->assertSame( array( 'Rosa Lopez' ), $list['homes'][0]['ask'] );
		$this->assertSame( array( 'Rosa Lopez' ), $list['open'][0]['q'] );
		$this->assertSame( array( 'Victor Diaz' ), $list['homes'][0]['blocked'] );
		chkm_set_pickup_verified( $this->rosa, (int) $this->event->workspace_id, true );
		$list = chkm_offline_roster( $this->event, $access );
		$this->assertSame( array( 'Mia D', 'Rosa Lopez' ), $list['homes'][0]['may'] );
		$family = chkm_offline_roster( $this->event, array( 'staff' => false ) + $access );
		$this->assertSame( array(), $family['homes'][0]['may'], "a family's device holds no names" );

		$row = chkm_get_open_checkins( $this->event->id )[0];
		$out = chkm_offline_sync( $this->event, $access, array( array( 'ref' => 'abcdefgh1', 'type' => 'out', 'checkin' => $row->id, 'code' => $this->code, 'signature' => 'Nina Neighbor', 'at' => time() * 1000 ) ) ); // phpcs:ignore
		$this->assertSame( array( 'abcdefgh1' ), $out['done'], 'it happened: never lost' );
		$this->assertSame( 'Nina Neighbor (name not verified)', chkm_attendance_by_ref( 'abcdefgh1' )->signature );
		$this->assertSame( 'Mia D', chkm_offline_pickup_signature( $row, 'mia d', null ) );
	}
}
