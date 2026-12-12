<?php
use PHPUnit\Framework\TestCase;

final class TransferTest extends TestCase {

	public function test_export_row_drops_secrets_and_turns_users_into_emails() {
		$spec = chkm_transfer_tables()['events'];
		$row  = array(
			'id'               => 7,
			'title'            => 'Sunday School',
			'secret_key'       => str_repeat( 'a', 32 ),
			'registration_key' => str_repeat( 'b', 32 ),
			'created_by'       => 3,
			'workspace_id'     => 2,
		);
		$out  = chkm_transfer_export_row(
			$row,
			$spec,
			function ( $id ) {
				return 3 === $id ? 'jordan@example.com' : '';
			}
		);
		$this->assertArrayNotHasKey( 'secret_key', $out );
		$this->assertArrayNotHasKey( 'registration_key', $out );
		$this->assertSame( 'jordan@example.com', $out['created_by'] );
		$this->assertSame( 2, $out['workspace_id'] );

		$hh = chkm_transfer_export_row( array( 'id' => 1, 'household_code' => 'ABC123', 'owner_user_id' => null ), chkm_transfer_tables()['households'], 'strval' );
		$this->assertArrayNotHasKey( 'household_code', $hh );
		$this->assertSame( '', $hh['owner_user_id'] );
	}

	public function test_every_table_with_a_secret_key_drops_it() {
		foreach ( chkm_transfer_tables() as $name => $spec ) {
			if ( in_array( $name, array( 'workspaces', 'events' ), true ) ) {
				$this->assertContains( 'secret_key', $spec['drop'], $name );
			}
		}
		$this->assertArrayNotHasKey( 'stations', chkm_transfer_tables() );
		$this->assertArrayNotHasKey( 'invites', chkm_transfer_tables() );
		$this->assertArrayNotHasKey( 'attendance', chkm_transfer_tables() );
	}

	public function test_secret_options_are_never_carried() {
		foreach ( chkm_transfer_secret_options() as $name ) {
			$this->assertArrayNotHasKey( $name, chkm_transfer_option_rules() );
		}
		$signin = chkm_transfer_clean_option( array( 'signup_mode' => 'open', 'google_client_id' => 'x', 'google_client_secret' => 'y' ), chkm_transfer_option_rules()['chkm_signin'] );
		$this->assertSame( array( 'signup_mode' => 'open' ), $signin );
		$access = chkm_transfer_clean_option( array( 'qr_only' => true, 'turnstile_site_key' => 'k', 'turnstile_secret' => 's' ), chkm_transfer_option_rules()['chkm_access'] );
		$this->assertSame( array( 'qr_only' => true ), $access );
	}

	public function test_file_check() {
		$this->assertIsString( chkm_transfer_check_file( null ) );
		$this->assertIsString( chkm_transfer_check_file( array( 'format' => 'other' ) ) );
		$ok = array(
			'format'  => CHKM_TRANSFER_FORMAT,
			'version' => 1,
			'tables'  => array(),
		);
		$this->assertTrue( chkm_transfer_check_file( $ok ) );
		$this->assertStringContainsString( 'newer', chkm_transfer_check_file( array_merge( $ok, array( 'version' => CHKM_TRANSFER_VERSION + 1 ) ) ) );
		$this->assertStringContainsString( 'secrets', chkm_transfer_check_file( array_merge( $ok, array( 'options' => array( 'chkm_push_vapid' => array() ) ) ) ) );
	}

	public function test_counts_and_room_lists() {
		$data = array(
			'tables' => array(
				'workspaces' => array( array(), array() ),
				'members'    => array( array( 'member_type' => 'child' ), array( 'member_type' => 'adult' ), array( 'member_type' => 'child' ) ),
			),
			'people' => array( 'a@x.org' => array() ),
			'photos' => array( 'p.jpg' => '' ),
		);
		$c    = chkm_transfer_counts( $data );
		$this->assertSame( 2, $c['workspaces'] );
		$this->assertSame( 2, $c['children'] );
		$this->assertSame( 1, $c['people'] );
		$this->assertSame( 0, $c['events'] );
		$this->assertSame( '12,13', chkm_transfer_map_id_list( '3,7,9', array( 3 => 12, 7 => 13 ) ) );
		$this->assertSame( '', chkm_transfer_map_id_list( '', array() ) );
	}

	public function test_code_refresh_due() {
		$now = 1800000000;
		$this->assertFalse( chkm_code_refresh_due( 'never', $now - 30 * DAY_IN_SECONDS, $now, $now - DAY_IN_SECONDS, false ) );
		$this->assertTrue( chkm_code_refresh_due( 'weekly', $now - WEEK_IN_SECONDS, $now, null, false ) );
		$this->assertTrue( chkm_code_refresh_due( 'weekly', $now - WEEK_IN_SECONDS + 30 * MINUTE_IN_SECONDS, $now, null, false ) );
		$this->assertFalse( chkm_code_refresh_due( 'weekly', $now - 3 * DAY_IN_SECONDS, $now, null, false ) );
		$this->assertFalse( chkm_code_refresh_due( 'weekly', $now - 30 * DAY_IN_SECONDS, $now, null, true ) );
		$this->assertTrue( chkm_code_refresh_due( 'activity', $now - DAY_IN_SECONDS, $now, $now - HOUR_IN_SECONDS, false ) );
		$this->assertFalse( chkm_code_refresh_due( 'activity', $now - HOUR_IN_SECONDS, $now, $now - DAY_IN_SECONDS, false ) );
		$this->assertFalse( chkm_code_refresh_due( 'activity', $now - DAY_IN_SECONDS, $now, null, false ) );
		$this->assertFalse( chkm_code_refresh_due( 'activity', $now - DAY_IN_SECONDS, $now, $now - HOUR_IN_SECONDS, true ) );
	}
}
