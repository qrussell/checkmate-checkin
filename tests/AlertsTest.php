<?php
use PHPUnit\Framework\TestCase;

class AlertsTest extends TestCase {

	public function test_templates_fill_place() {
		$t = chkm_alert_templates();
		$this->assertSame( [ 'lockdown', 'weather', 'come_now', 'all_clear', 'custom' ], array_keys( $t ) );
		$this->assertStringContainsString( 'lockdown at Sunday School.', chkm_alert_fill( $t['lockdown']['text'], 'Sunday School' ) );
		$this->assertSame( '', $t['custom']['text'] );
	}

	public function test_clean_message() {
		$this->assertSame( "Line one\n\nLine two", chkm_alert_clean_message( "  <b>Line</b>   one \r\n\r\n\r\n\r\n Line two  " ) );
		$this->assertSame( CHKM_ALERT_MAX_LENGTH, mb_strlen( chkm_alert_clean_message( str_repeat( 'é', 900 ) ) ) );
		$this->assertSame( '', chkm_alert_clean_message( '   ' ) );
	}

	public function test_group_checkins_by_household_and_guest_phone() {
		$rows = [
			(object) [ 'id' => 1, 'event_id' => 9, 'household_id' => 4, 'member_name' => 'Leo', 'guest_phone' => '', 'user_id' => 7 ],
			(object) [ 'id' => 2, 'event_id' => 9, 'household_id' => 4, 'member_name' => 'Sofia', 'guest_phone' => '', 'user_id' => 7 ],
			(object) [ 'id' => 3, 'event_id' => 9, 'household_id' => null, 'member_name' => 'Theo', 'guest_phone' => '(555) 201-3344', 'user_id' => null ],
			(object) [ 'id' => 4, 'event_id' => 10, 'household_id' => null, 'member_name' => 'Ana', 'guest_phone' => '555 201 3344', 'user_id' => null ],
			(object) [ 'id' => 5, 'event_id' => 9, 'household_id' => null, 'member_name' => 'Kim', 'guest_phone' => '', 'user_id' => null ],
		];
		$g = chkm_alert_group_checkins( $rows );
		$this->assertSame( [ 'h4', 'g5552013344', 'a5' ], array_keys( $g ) );
		$this->assertSame( [ 'Leo', 'Sofia' ], $g['h4']['people'] );
		$this->assertSame( [ 7 ], $g['h4']['user_ids'] );
		$this->assertSame( [ 'Theo', 'Ana' ], $g['g5552013344']['people'] );
		$this->assertSame( [ 9, 10 ], $g['g5552013344']['event_ids'] );
		$this->assertSame( [], $g['a5']['phones'] );
	}

	public function test_unique_contacts() {
		$this->assertSame( [ 'Ann@x.org', 'bo@x.org' ], chkm_alert_unique_emails( [ 'Ann@x.org', '', 'ann@X.org', 'not an email', ' bo@x.org ' ] ) );
		$this->assertSame( [ '5552013344' ], chkm_alert_unique_phones( [ '555-201-3344', '+1 555 201 3344', '12' ] ) );
	}

	public function test_delivery_status() {
		$this->assertSame( 'none', chkm_alert_delivery_status( [] ) );
		$this->assertSame( 'sent', chkm_alert_delivery_status( [ true, true ] ) );
		$this->assertSame( 'partial', chkm_alert_delivery_status( [ true, false ] ) );
		$this->assertSame( 'failed', chkm_alert_delivery_status( [ false ] ) );
	}

	public function test_text_body_and_permission() {
		$this->assertSame( 'URGENT from Kids Church: Come now.', chkm_alert_text_body( 'Kids Church', 'Come now.' ) );
		$this->assertArrayHasKey( 'send_alerts', chkm_workspace_permissions() );
		$roles = chkm_default_workspace_roles();
		$this->assertContains( 'send_alerts', $roles['coordinator']['permissions'] );
		$this->assertNotContains( 'send_alerts', $roles['staff']['permissions'] );
	}
}
