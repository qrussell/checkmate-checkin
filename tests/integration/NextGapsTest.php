<?php
/**
 * Background checks and training, lesson notes and the parents' daily report,
 * Planning Center / Breeze sync, and registration payments through a payment
 * page (gaps 4 to 7 of the 2026-12-15 comparison).
 */
final class NextGapsTest extends CHKM_Integration_TestCase {

	private $ws;
	private $event;
	private $room;

	/** Requests made through wp_remote_get(), and answers by URL part. */
	private $requests = array();
	private $answers  = array();

	public function set_up() {
		parent::set_up();
		$this->ws    = $this->make_workspace();
		$this->room  = $this->make_room( $this->ws, 'Elementary' );
		$this->event = $this->make_event( $this->ws );
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'fake_http' ), 10 );
		parent::tear_down();
	}

	/** Answer the provider APIs from $this->answers (first matching part wins). */
	public function fake_http( $pre, $args, $url ) {
		$this->requests[] = array(
			'url'     => $url,
			'headers' => $args['headers'] ?? array(),
		);
		foreach ( $this->answers as $part => $body ) {
			if ( false !== strpos( $url, $part ) ) {
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $body ),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			}
		}
		return new WP_Error( 'http_request_failed', 'no fake answer for ' . $url );
	}

	private function staff_user( $role = 'staff' ) {
		$user = self::factory()->user->create( array( 'display_name' => 'Sam Staff' ) );
		chkm_set_workspace_role( $this->ws, $user, $role );
		$GLOBALS['chkm_permission_cache'] = array();
		return $user;
	}

	/* Background checks and training. */

	public function test_clearance_status_follows_the_dates() {
		$today = '2026-12-15';
		$this->assertSame( 'missing', chkm_clearance_status( null, $today, 30 ) );
		$this->assertSame( 'current', chkm_clearance_status( (object) array( 'completed_on' => '2026-01-01', 'expires_on' => null ), $today, 30 ) );
		$this->assertSame( 'expired', chkm_clearance_status( (object) array( 'completed_on' => '2024-01-01', 'expires_on' => '2026-12-14' ), $today, 30 ) );
		$this->assertSame( 'expiring', chkm_clearance_status( (object) array( 'completed_on' => '2025-01-01', 'expires_on' => '2027-01-10' ), $today, 30 ) );
		$this->assertSame( 'current', chkm_clearance_status( (object) array( 'completed_on' => '2025-01-01', 'expires_on' => '2027-06-01' ), $today, 30 ) );
	}

	public function test_staff_without_a_check_are_listed_and_the_digest_is_sent_once() {
		$sam      = $this->staff_user();
		$settings = chkm_clearance_settings( $this->ws );
		$this->assertContains( 'staff', $settings['roles'], 'roles that check children out need checks by default' );

		$problems = chkm_clearance_problems( $this->ws, '2026-12-15' );
		$this->assertSame( array( 'background', 'training' ), array_keys( $problems[ $sam ]['problems'] ) );

		$this->assertTrue( chkm_save_clearance( $this->ws, $sam, 'background', '2024-12-20', '2026-12-20', 'Cleared' ) );
		$this->assertTrue( chkm_save_clearance( $this->ws, $sam, 'training', '2026-09-01', null, '' ) );
		$problems = chkm_clearance_problems( $this->ws, '2026-12-15' );
		$this->assertSame( 'expiring', $problems[ $sam ]['problems']['background']['status'] );
		$this->assertArrayNotHasKey( 'training', $problems[ $sam ]['problems'] );

		$owner = self::factory()->user->create( array( 'user_email' => 'owner@example.org' ) );
		chkm_set_workspace_role( $this->ws, $owner, 'admin' );
		reset_phpmailer_instance();
		$this->assertGreaterThan( 0, chkm_send_clearance_digests( '2026-12-15' ) );
		$this->assertSame( 0, chkm_send_clearance_digests( '2026-12-16' ), 'same status: no second email' );

		chkm_save_clearance_settings( $this->ws, array(), 30, true );
		$this->assertSame( array(), chkm_clearance_problems( $this->ws, '2026-12-15' ), 'no role needs checks' );

		$this->assertTrue( chkm_save_clearance( $this->ws, $sam, 'background', null, null, '' ) );
		$this->assertArrayNotHasKey( 'background', chkm_get_clearances( $this->ws )[ $sam ], 'empty dates and note remove the record' );
	}

	/* Lesson notes and the daily report. */

	public function test_lesson_and_child_notes_show_on_the_family_report() {
		$family = $this->make_household( array( 'Ana' ) );
		$this->check_in_household( $this->event, $family, array( 'Ana' ) );
		$rows = chkm_lesson_checkins( $this->event, 0 );
		$this->assertCount( 1, $rows );
		$ana = $rows[0];

		$this->assertTrue( chkm_save_lesson( $this->event, (int) $ana->room_id, 'Noah and the ark', 'We built an ark from boxes.', 0, 'Station Front desk' ) );
		$lesson = chkm_get_lesson( $this->event->id, chkm_event_session_date( $this->event ), (int) $ana->room_id );
		$this->assertSame( 'Noah and the ark', $lesson->title );

		$shared  = chkm_add_child_note( $this->event, $ana, 'meal', 'Ate all her snack', true, 0, 'Sam' );
		$private = chkm_add_child_note( $this->event, $ana, 'note', 'Talk to mum about allergies', false, 0, 'Sam' );
		$this->assertIsInt( $shared );
		$this->assertIsInt( $private );
		$this->assertFalse( chkm_add_child_note( $this->event, $ana, 'note', '   ', true, 0, 'Sam' ), 'empty note' );

		$this->assertCount( 2, chkm_get_child_notes( array( $ana->id ) )[ $ana->id ] );
		$this->assertCount( 1, chkm_get_child_notes( array( $ana->id ), true )[ $ana->id ], 'families see shared notes only' );

		ob_start();
		chkm_render_child_day_report(
			array(
				'id'       => (int) $ana->id,
				'event'    => $this->event,
				'room_id'  => (int) $ana->room_id,
				'session'  => chkm_event_session_date( $this->event ),
			)
		);
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Noah and the ark', $html );
		$this->assertStringContainsString( 'Ate all her snack', $html );
		$this->assertStringNotContainsString( 'allergies', $html );

		chkm_erase_household( $family['id'] );
		$this->assertSame( array(), chkm_get_child_notes( array( $ana->id ) ), 'erasing a family removes notes about it' );
	}

	/* Planning Center and Breeze sync. */

	private function pco_page() {
		return array(
			'data'     => array(
				array(
					'type'          => 'Person',
					'id'            => '11',
					'attributes'    => array(
						'first_name' => 'Maria',
						'last_name'  => 'Lopez',
						'child'      => false,
					),
					'relationships' => array(
						'households'    => array( 'data' => array( array( 'type' => 'Household', 'id' => '900' ) ) ),
						'emails'        => array( 'data' => array( array( 'type' => 'Email', 'id' => 'e1' ) ) ),
						'phone_numbers' => array( 'data' => array() ),
					),
				),
				array(
					'type'          => 'Person',
					'id'            => '12',
					'attributes'    => array(
						'first_name' => 'Leo',
						'last_name'  => 'Lopez',
						'child'      => true,
						'birthdate'  => '2018-04-02',
						'grade'      => 2,
					),
					'relationships' => array(
						'households' => array( 'data' => array( array( 'type' => 'Household', 'id' => '900' ) ) ),
					),
				),
			),
			'included' => array(
				array(
					'type'       => 'Household',
					'id'         => '900',
					'attributes' => array( 'name' => 'Lopez Household' ),
				),
				array(
					'type'       => 'Email',
					'id'         => 'e1',
					'attributes' => array(
						'address' => 'maria@example.org',
						'primary' => true,
					),
				),
			),
			'links'    => array(),
		);
	}

	public function test_planning_center_families_come_in_once_and_are_linked() {
		chkm_sync_save_settings(
			$this->ws,
			array(
				'provider'   => 'pco',
				'pco_id'     => 'app',
				'pco_secret' => 'secret',
			)
		);
		$this->answers = array( 'api.planningcenteronline.com/people/v2/people' => $this->pco_page() );

		$first = chkm_sync_families( $this->ws );
		$this->assertIsArray( $first );
		$this->assertSame( 2, $first['read'] );
		$this->assertStringStartsWith( 'Basic ', $this->requests[0]['headers']['Authorization'] );

		$link = chkm_sync_link( $this->ws, 'pco', 'household', 'h900' );
		$this->assertNotNull( $link );
		$members = chkm_get_household_members( (int) $link->household_id );
		$this->assertCount( 2, $members );
		$this->assertNotNull( chkm_sync_link( $this->ws, 'pco', 'person', '12' ) );

		chkm_sync_families( $this->ws );
		$again = chkm_sync_link( $this->ws, 'pco', 'household', 'h900' );
		$this->assertSame( (int) $link->household_id, (int) $again->household_id, 'the same household is updated, not copied' );
		$this->assertCount( 2, chkm_get_household_members( (int) $link->household_id ) );
	}

	public function test_a_refused_key_is_reported_and_nothing_changes() {
		chkm_sync_save_settings(
			$this->ws,
			array(
				'provider'   => 'breeze',
				'breeze_sub' => 'grace',
				'breeze_key' => 'bad',
			)
		);
		$result = chkm_sync_families( $this->ws );
		$this->assertWPError( $result );
		$this->assertNotSame( '', chkm_sync_settings( $this->ws )['last_error'] );
		$this->assertSame( 'grace', chkm_sync_breeze_subdomain( 'https://grace.breezechms.com/' ) );
		$this->assertSame( '', chkm_sync_breeze_subdomain( 'not a subdomain!' ) );
	}

	public function test_breeze_people_come_in_and_check_ins_go_back_as_attendance() {
		chkm_sync_save_settings(
			$this->ws,
			array(
				'provider'   => 'breeze',
				'breeze_sub' => 'grace',
				'breeze_key' => 'key',
				'attendance' => true,
				'event_map'  => array( (int) $this->event->id => '555' ),
				'since'      => chkm_add_days( chkm_site_today(), -1 ),
			)
		);
		$this->answers = array(
			'/api/people'                 => array(
				array(
					'id'         => '501',
					'first_name' => 'Tom',
					'last_name'  => 'Reyes',
					'family'     => array(
						array(
							'family_id' => '77',
							'person_id' => '501',
							'role_name' => 'Head of Household',
						),
						array(
							'family_id' => '77',
							'person_id' => '502',
							'role_name' => 'Child',
						),
					),
					'details'    => array( '1' => array( array( 'address' => 'tom@example.org' ) ) ),
				),
				array(
					'id'         => '502',
					'first_name' => 'Mia',
					'last_name'  => 'Reyes',
					'family'     => array(
						array(
							'family_id' => '77',
							'person_id' => '502',
							'role_name' => 'Child',
						),
					),
				),
			),
			'/api/events/attendance/add' => true,
			'/api/events?'               => array(
				array(
					'id'       => '9001',
					'event_id' => '555',
					'name'     => 'Sunday School',
				),
			),
		);
		$stats = chkm_sync_families( $this->ws );
		$this->assertSame( 2, $stats['read'] );
		$link = chkm_sync_link( $this->ws, 'breeze', 'person', '502' );
		$this->assertNotNull( $link );

		chkm_check_in(
			$this->event,
			array(
				array(
					'first_name'   => 'Mia',
					'last_name'    => 'Reyes',
					'member_type'  => 'child',
					'member_id'    => (int) $link->member_id,
					'household_id' => (int) $link->household_id,
				),
			),
			array(
				'method'       => 'account',
				'household_id' => (int) $link->household_id,
				'signature'    => 'Tom Reyes',
				'staff'        => false,
			)
		);
		$guest = $this->make_household( array( 'Ana' ) );
		$this->check_in_household( $this->event, $guest, array( 'Ana' ) );

		$this->requests = array();
		$done           = chkm_sync_send_attendance( $this->ws );
		$this->assertSame(
			array(
				'sent'    => 1,
				'skipped' => 1,
				'failed'  => 0,
			),
			$done,
			'Mia is in Breeze; Ana is not'
		);
		$added = array_values( array_filter( wp_list_pluck( $this->requests, 'url' ), fn( $u ) => false !== strpos( $u, 'attendance/add' ) ) );
		$this->assertCount( 1, $added );
		$this->assertStringContainsString( 'person_id=502', $added[0] );
		$this->assertStringContainsString( 'instance_id=9001', $added[0] );

		$this->assertSame(
			array(
				'sent'    => 0,
				'skipped' => 0,
				'failed'  => 0,
			),
			chkm_sync_send_attendance( $this->ws ),
			'each check-in is sent once'
		);
	}

	public function test_attendance_is_not_sent_when_that_part_is_off() {
		chkm_sync_save_settings(
			$this->ws,
			array(
				'provider'   => 'breeze',
				'breeze_sub' => 'grace',
				'breeze_key' => 'key',
				'attendance' => false,
				'event_map'  => array( (int) $this->event->id => '555' ),
			)
		);
		$this->check_in_household( $this->event, $this->make_household( array( 'Ana' ) ), array( 'Ana' ) );
		chkm_sync_send_attendance( $this->ws );
		$this->assertSame( array(), $this->requests );
	}

	/* Payments through a payment page. */

	public function test_payment_page_link_and_paid_tick() {
		$this->assertSame( 'https://kindrid.example/give/camp', chkm_clean_payment_url( 'kindrid.example/give/camp' ) );
		$this->assertSame( '', chkm_clean_payment_url( 'javascript:alert(1)' ) );
		$this->assertSame( '', chkm_clean_payment_url( 'nothing' ) );

		$event = $this->make_event(
			$this->ws,
			array(
				'title'                => 'Camp',
				'registration_enabled' => 1,
				'payment_url'          => 'https://kindrid.example/give/camp',
				'payment_note'         => '$25 per child',
			)
		);
		$made  = chkm_create_registration(
			$event,
			array(
				'contact' => array(
					'contact_name'   => 'Maria Lopez',
					'email'          => 'maria@example.org',
					'phone'          => '',
					'contact_method' => 'email',
				),
				'people'  => array(
					array(
						'first_name'  => 'Leo',
						'last_name'   => 'Lopez',
						'member_type' => 'child',
					),
				),
				'answers' => array(),
			)
		);
		$reg   = chkm_get_registration( $made['id'] );
		$this->assertSame( 'https://kindrid.example/give/camp', chkm_registration_payment_url( $event, $reg ) );

		ob_start();
		chkm_render_registration_payment( $event, $reg );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Pay now', $html );
		$this->assertStringContainsString( '$25 per child', $html );

		$user = $this->staff_user();
		$this->assertTrue( chkm_set_registration_paid( $reg, true, $user ) );
		$reg = chkm_get_registration( $reg->id );
		$this->assertTrue( chkm_registration_is_paid( $reg ) );
		$this->assertSame( '', chkm_registration_payment_url( $event, $reg ), 'paid: no more Pay now' );
		$this->assertFalse( chkm_set_registration_paid( $reg, true, $user ), 'already paid' );

		$rows = chkm_registrations_csv_rows( array( (object) array_merge( (array) $reg, array( 'people' => chkm_get_registration_people( $reg->id ), 'event_title' => 'Camp' ) ) ), array(), false, new DateTimeZone( 'UTC' ) );
		$this->assertSame( 'Paid', end( $rows[0] ) );
		$this->assertNotSame( '', end( $rows[1] ) );

		$this->assertTrue( chkm_set_registration_paid( $reg, false, $user ) );
		$this->assertFalse( chkm_registration_is_paid( chkm_get_registration( $reg->id ) ) );
	}
}
