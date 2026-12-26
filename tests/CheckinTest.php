<?php
use PHPUnit\Framework\TestCase;

final class CheckinTest extends TestCase {

	public function test_code_kind_tells_pickup_codes_from_household_and_confirmation_codes() {
		$this->assertSame( 'pickup', chkm_code_kind( '7kq4' ) );
		$this->assertSame( 'pickup', chkm_code_kind( ' 7K-Q4 ' ) );
		$this->assertSame( 'account_code', chkm_code_kind( 'k7mpq3' ) );
		$this->assertSame( 'account_code', chkm_code_kind( 'K7M PQ3' ) );
		$this->assertSame( '', chkm_code_kind( '' ) );
		$this->assertSame( '', chkm_code_kind( 'ABCDE' ), 'Five characters is neither' );
		$this->assertSame( '', chkm_code_kind( 'O0I1' ), 'Look-alike characters are never in codes' );
	}

	public function test_checkout_without_a_pickup_code_is_always_allowed() {
		$this->assertSame( 'ok', chkm_checkout_decision( '', '', false ) );
		$this->assertSame( 'ok', chkm_checkout_decision( '', 'WXYZ', false ) );
	}

	public function test_checkout_of_a_child_with_a_pickup_code_needs_that_code() {
		$this->assertSame( 'need_code', chkm_checkout_decision( '7KQ4', '', false ) );
		$this->assertSame( 'need_code', chkm_checkout_decision( '7KQ4', '   ', false ) );
		$this->assertSame( 'bad_code', chkm_checkout_decision( '7KQ4', '7KQ5', false ) );
		$this->assertSame( 'bad_code', chkm_checkout_decision( '7KQ4', 'nonsense', false ) );
		$this->assertSame( 'ok', chkm_checkout_decision( '7KQ4', '7kq4', false ) );
		$this->assertSame( 'ok', chkm_checkout_decision( '7KQ4', '7K-Q4', false ) );
	}

	public function test_signed_in_household_adults_and_staff_need_no_pickup_code() {
		$this->assertSame( 'ok', chkm_checkout_decision( '7KQ4', '', true ) );
	}

	public function test_unused_pickup_code_avoids_codes_in_use() {
		$code = chkm_unused_pickup_code( [] );
		$this->assertSame( $code, chkm_normalize_pickup_code( $code ) );
		for ( $i = 0; $i < 50; $i++ ) {
			$in_use = [ chkm_generate_pickup_code(), chkm_generate_pickup_code(), chkm_generate_pickup_code() ];
			$this->assertNotContains( chkm_unused_pickup_code( $in_use ), $in_use );
		}
	}

	public function test_only_secure_events_with_children_get_a_pickup_code() {
		$secure  = (object) [ 'secure_checkout' => 1 ];
		$general = (object) [ 'secure_checkout' => 0 ];
		$kids    = [ [ 'member_type' => 'adult' ], [ 'member_type' => 'child' ] ];
		$adults  = [ [ 'member_type' => 'adult' ] ];
		$this->assertTrue( chkm_batch_needs_pickup_code( $secure, $kids ) );
		$this->assertFalse( chkm_batch_needs_pickup_code( $secure, $adults ), 'Adults check themselves out' );
		$this->assertFalse( chkm_batch_needs_pickup_code( $secure, [] ) );
		$this->assertFalse( chkm_batch_needs_pickup_code( $general, $kids ) );
	}

	public function test_typed_people_rows_are_cleaned() {
		list( $people, $error ) = chkm_parse_people_rows(
			[
				[
					'first_name' => ' <b>Ava</b> ',
					'last_name'  => 'Lee',
				],
				[
					'first_name' => '',
					'last_name'  => '',
				],
				'not a row',
				[ 'first_name' => 'Ben' ],
			]
		);
		$this->assertSame( '', $error );
		$this->assertSame(
			[
				[
					'first_name' => 'Ava',
					'last_name'  => 'Lee',
				],
				[
					'first_name' => 'Ben',
					'last_name'  => '',
				],
			],
			$people
		);
	}

	public function test_typed_people_rows_need_first_names_and_a_limit() {
		list( , $error ) = chkm_parse_people_rows( [ [ 'last_name' => 'Lee' ] ] );
		$this->assertNotSame( '', $error );

		$rows = array_fill( 0, CHKM_MAX_PEOPLE_PER_CHECKIN + 1, [ 'first_name' => 'Kid' ] );
		list( , $error ) = chkm_parse_people_rows( $rows );
		$this->assertNotSame( '', $error );

		list( $people, $error ) = chkm_parse_people_rows( 'nope' );
		$this->assertSame( [], $people );
		$this->assertSame( '', $error );
	}

	public function test_open_checkins_are_keyed_by_member_and_registration_person() {
		$open = [
			(object) [
				'id'                     => 1,
				'member_id'              => 7,
				'registration_person_id' => null,
			],
			(object) [
				'id'                     => 2,
				'member_id'              => null,
				'registration_person_id' => 9,
			],
		];
		$this->assertSame( [ 7 ], array_keys( chkm_open_checkins_by_member( $open ) ) );
		$this->assertSame( [ 9 ], array_keys( chkm_open_checkins_by_registration_person( $open ) ) );
	}

	public function test_attendance_records_every_way_in() {
		foreach ( [ 'account', 'household_code', 'registration', 'pickup_code', 'guest', 'staff' ] as $method ) {
			$this->assertContains( $method, chkm_attendance_methods() );
		}
	}

	public function test_schema_links_attendance_to_registrations_and_member_types() {
		$sql = implode( "\n", chkm_schema( 'wp_', '' ) );
		$this->assertStringContainsString( 'registration_person_id bigint(20) unsigned DEFAULT NULL', $sql );
		$this->assertStringContainsString( "member_type varchar(10) NOT NULL DEFAULT 'adult',\n  registration_person_id", $sql );
		$this->assertStringContainsString( "CREATE TABLE wp_chkm_text_numbers (\n  phone varchar(20) NOT NULL,", $sql );
		$this->assertSame( '35', CHKM_DB_VERSION );
		$this->assertStringContainsString( "blocked tinyint(1) NOT NULL DEFAULT 0,\n  block_state varchar(10) NOT NULL DEFAULT '',\n  block_note varchar(255) NOT NULL DEFAULT '',", $sql );
		$this->assertStringContainsString( "door_check tinyint(1) NOT NULL DEFAULT 0,\n  checkout_by varchar(10) NOT NULL DEFAULT '',", $sql );
		$this->assertStringContainsString( "birthdate date DEFAULT NULL,\n  grade tinyint(4) DEFAULT NULL,\n  parent_location varchar(100) NOT NULL DEFAULT '',\n  other_parent varchar(191) NOT NULL DEFAULT '',\n  created_at", $sql );
		$this->assertStringContainsString( "time_limit smallint(5) unsigned NOT NULL DEFAULT 0,\n  ask_location tinyint(1) NOT NULL DEFAULT 0,", $sql );
		$this->assertStringContainsString( "delivery varchar(255) NOT NULL DEFAULT ''", $sql );
		$this->assertStringContainsString( "door_status varchar(10) NOT NULL DEFAULT ''", $sql );
		$this->assertStringContainsString( 'door_check tinyint(1) NOT NULL DEFAULT 0', $sql );
		$this->assertStringContainsString( 'is_practice tinyint(1) NOT NULL DEFAULT 0', $sql );
		$this->assertStringContainsString( 'practice_ws bigint(20) unsigned NOT NULL DEFAULT 0', $sql );
		$this->assertStringContainsString( "card_number varchar(10) NOT NULL DEFAULT ''", $sql );
		$this->assertStringContainsString( 'card_settings text NULL', $sql );
	}
}
