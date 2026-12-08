<?php
use PHPUnit\Framework\TestCase;

final class EventsTest extends TestCase {

	private function tz() {
		return new DateTimeZone( 'America/New_York' );
	}

	public function test_presets_set_check_in_rules() {
		$presets = chkm_event_presets();
		$this->assertArrayHasKey( 'general', $presets );
		$this->assertArrayHasKey( 'kids', $presets );
		$this->assertFalse( $presets['general']['secure_checkout'] );
		$this->assertTrue( $presets['kids']['secure_checkout'] );

		$kids = chkm_sanitize_event( [ 'title' => 'Sunday Kids', 'preset' => 'kids' ], $this->tz() );
		$this->assertSame( 1, $kids['secure_checkout'] );
		$this->assertSame( 1, $kids['allow_guests'] );

		$general = chkm_sanitize_event( [ 'title' => 'Volunteer night' ], $this->tz() );
		$this->assertSame( 'general', $general['preset'] );
		$this->assertSame( 0, $general['secure_checkout'] );
	}

	public function test_explicit_rules_override_the_preset() {
		$event = chkm_sanitize_event(
			[
				'title'           => 'Field trip',
				'preset'          => 'kids',
				'allow_guests'    => false,
				'secure_checkout' => false,
			],
			$this->tz()
		);
		$this->assertSame( 0, $event['allow_guests'] );
		$this->assertSame( 0, $event['secure_checkout'] );
	}

	public function test_checkin_mode_is_kept_only_when_given() {
		$this->assertArrayNotHasKey( 'checkin_mode', chkm_sanitize_event( [ 'title' => 'Kids' ], $this->tz() ) );
		$this->assertSame( 'attendant', chkm_sanitize_event( [ 'title' => 'Kids', 'checkin_mode' => 'attendant' ], $this->tz() )['checkin_mode'] );
		$this->assertSame( 'family', chkm_sanitize_event( [ 'title' => 'Kids', 'checkin_mode' => 'family' ], $this->tz() )['checkin_mode'] );
		$this->assertSame( 'both', chkm_sanitize_event( [ 'title' => 'Kids', 'checkin_mode' => 'nonsense' ], $this->tz() )['checkin_mode'] );
		$this->assertSame( 'attendant', chkm_event_checkin_mode( (object) [ 'checkin_mode' => 'attendant' ] ) );
		$this->assertSame( 'both', chkm_event_checkin_mode( (object) [] ) );
		$this->assertSame( [ 'both', 'attendant', 'family' ], array_keys( chkm_checkin_modes() ) );
	}

	public function test_event_fields_are_cleaned() {
		$event = chkm_sanitize_event(
			[
				'title'     => "  <b>Fall\nFestival</b> ",
				'preset'    => 'nonsense',
				'status'    => 'nonsense',
				'starts_at' => '2026-10-31T18:00',
				'ends_at'   => '2026-10-31T17:00',
				'capacity'  => '0',
				'location'  => '<i>Gym</i>',
			],
			$this->tz()
		);
		$this->assertSame( 'Fall Festival', $event['title'] );
		$this->assertSame( 'general', $event['preset'] );
		$this->assertSame( 'open', $event['status'] );
		$this->assertSame( '2026-10-31 22:00:00', $event['starts_at'] );
		$this->assertNull( $event['ends_at'], 'An end before the start is dropped' );
		$this->assertNull( $event['capacity'] );
		$this->assertSame( 'Gym', $event['location'] );
	}

	public function test_event_needs_a_title() {
		$this->assertFalse( chkm_sanitize_event( [ 'title' => '   ' ], $this->tz() ) );
		$this->assertFalse( chkm_sanitize_event( [], $this->tz() ) );
	}

	public function test_capacity_and_status() {
		$event = chkm_sanitize_event(
			[
				'title'    => 'Open house',
				'capacity' => '120',
				'status'   => 'draft',
			],
			$this->tz()
		);
		$this->assertSame( 120, $event['capacity'] );
		$this->assertSame( 'draft', $event['status'] );
	}

	public function test_registration_settings() {
		$event = chkm_sanitize_event(
			[
				'title'                  => 'Camp',
				'registration_enabled'   => '1',
				'registration_opens_at'  => '2026-12-20T08:00',
				'registration_closes_at' => '2026-12-19T08:00',
				'form_fields'            => 'Size | select | required | S, M',
				'confirmation_message'   => ' <b>Bring water</b> ',
			],
			$this->tz()
		);
		$this->assertSame( 1, $event['registration_enabled'] );
		$this->assertSame( '2026-12-20 13:00:00', $event['registration_opens_at'] );
		$this->assertNull( $event['registration_closes_at'], 'A close before the open is dropped' );
		$this->assertSame( 1, $event['waitlist_enabled'], 'Waitlist is on unless turned off' );
		$this->assertSame( 'Bring water', $event['confirmation_message'] );
		$fields = json_decode( $event['form_fields'], true );
		$this->assertSame( [ 'S', 'M' ], $fields[0]['options'] );

		$off = chkm_sanitize_event( [ 'title' => 'Service' ], $this->tz() );
		$this->assertSame( 0, $off['registration_enabled'] );
		$this->assertSame( '[]', $off['form_fields'] );
	}
}
