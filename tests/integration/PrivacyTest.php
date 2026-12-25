<?php
/**
 * WordPress's Export and Erase Personal Data tools, and the "Keep old
 * records" clean-up.
 */
final class PrivacyTest extends CHKM_Integration_TestCase {

	/** Every value in every page of a person's export, as one string. */
	private function export_text( $email ) {
		$values = array();
		for ( $page = 1; $page < 50; $page++ ) {
			$result = chkm_privacy_export( $email, $page );
			foreach ( $result['data'] as $item ) {
				foreach ( $item['data'] as $field ) {
					$values[] = $field['value'];
				}
			}
			if ( $result['done'] ) {
				break;
			}
		}
		return implode( "\n", $values );
	}

	/** Maria's account and household (Leo), with Leo checked in once. */
	private function maria() {
		$user   = self::factory()->user->create( array( 'user_email' => 'maria@example.org' ) );
		$family = $this->make_household( array( 'Leo' ), $user );
		$event  = $this->make_event( $this->make_workspace() );
		$this->check_in_household( $event, $family, array( 'Leo' ) );
		return array( $user, $family, $event );
	}

	public function test_checkmate_is_registered_with_the_privacy_tools() {
		$this->assertArrayHasKey( 'checkmate-checkin', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$this->assertArrayHasKey( 'checkmate-checkin', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );
	}

	public function test_export_holds_the_household_and_its_attendance() {
		$this->maria();
		$text = $this->export_text( 'maria@example.org' );
		$this->assertStringContainsString( 'Leo', $text );
		$this->assertStringContainsString( 'Sunday School', $text );
		$this->assertSame( '', $this->export_text( 'nobody@example.org' ) );
	}

	public function test_erase_removes_the_household_and_takes_names_off_attendance() {
		list( , $family, $event ) = $this->maria();
		$other                    = $this->make_household( array( 'Ana' ) );
		$this->check_in_household( $event, $other, array( 'Ana' ) );

		$result = chkm_privacy_erase( 'maria@example.org' );

		$this->assertTrue( $result['items_removed'] );
		$this->assertNull( chkm_get_household( $family['id'] ) );
		$names = wp_list_pluck( chkm_get_open_checkins( $event->id ), 'member_name' );
		$this->assertNotContains( 'Leo Diaz', $names );
		$this->assertContains( chkm_erased_name(), $names, 'the row is kept for the head count' );
		$this->assertContains( 'Ana Diaz', $names, 'other families untouched' );
		$this->assertStringNotContainsString( 'Leo', $this->export_text( 'maria@example.org' ) );
	}

	public function test_answers_given_for_each_person_are_kept_exported_and_erased() {
		global $wpdb;
		$event = $this->make_event(
			$this->make_workspace(),
			array(
				'registration_enabled' => 1,
				'form_fields'          => wp_json_encode( chkm_parse_form_fields( "Size | select | required, each person | S, M\nChurch" ) ),
			)
		);
		$input = chkm_registration_input(
			array(
				'contact_name' => 'Pat Lee',
				'email'        => 'pat@example.org',
				'people'       => array(
					array(
						'first_name' => 'Ava',
						'last_name'  => 'Lee',
						'answers'    => array( 'size' => 'S' ),
					),
					array(
						'first_name' => 'Ben',
						'last_name'  => 'Lee',
						'answers'    => array( 'size' => 'M' ),
					),
				),
				'answers'      => array( 'church' => 'Grace' ),
			),
			chkm_event_form_fields( $event )
		);
		$this->assertSame( array(), $input['errors'] );
		$result = chkm_create_registration(
			$event,
			array(
				'contact' => $input['contact'],
				'people'  => $input['people'],
				'answers' => $input['answers'],
			)
		);
		$this->assertSame( 'confirmed', $result['status'] );

		$people = chkm_table( 'registration_people' );
		$sizes  = "SELECT answers FROM {$people} WHERE event_id = " . (int) $event->id . ' ORDER BY id';
		$this->assertSame( array( '{"size":"S"}', '{"size":"M"}' ), $wpdb->get_col( $sizes ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$text = $this->export_text( 'pat@example.org' );
		$this->assertStringContainsString( '"Ben Lee":{"size":"M"}', $text );
		$this->assertStringContainsString( '"church":"Grace"', $text );

		chkm_privacy_erase( 'pat@example.org' );
		$this->assertSame( array( null, null ), $wpdb->get_col( $sizes ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public function test_old_attendance_loses_its_names_only_when_a_limit_is_set() {
		global $wpdb;
		list( , , $event ) = $this->maria();
		$table             = chkm_table( 'attendance' );
		$wpdb->query( "UPDATE {$table} SET created_at = '2020-01-01 10:00:00'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->check_in_household( $event, $this->make_household( array( 'Ana' ) ), array( 'Ana' ) );

		$this->assertSame( 0, chkm_run_retention_cleanup()['keep_attendance'], 'Forever is the default' );

		update_option( 'chkm_settings', array_merge( (array) get_option( 'chkm_settings', array() ), array( 'keep_attendance' => 12 ) ) );
		$this->assertSame( 1, chkm_run_retention_cleanup()['keep_attendance'] );
		$names = $wpdb->get_col( "SELECT member_name FROM {$table} ORDER BY id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->assertSame( array( chkm_erased_name(), 'Ana Diaz' ), $names );
	}
}
