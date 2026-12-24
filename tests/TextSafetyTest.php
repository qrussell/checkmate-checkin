<?php
use PHPUnit\Framework\TestCase;

class TextSafetyTest extends TestCase {
	public function test_reply_words() {
		$this->assertSame( 'stop', chkm_text_reply_kind( 'Stop' ) );
		$this->assertSame( 'stop', chkm_text_reply_kind( ' UNSUBSCRIBE. ' ) );
		$this->assertSame( 'start', chkm_text_reply_kind( 'unstop' ) );
		$this->assertSame( 'help', chkm_text_reply_kind( 'help' ) );
		$this->assertSame( '', chkm_text_reply_kind( 'Please stop by later' ) );
	}

	public function test_calling_codes() {
		$this->assertSame( '1', chkm_calling_code( '5551234567' ) );
		$this->assertSame( '1', chkm_calling_code( '+18765551234' ) );
		$this->assertSame( '44', chkm_calling_code( '+447700900123' ) );
		$this->assertSame( '52', chkm_calling_code( '+525512345678' ) );
		$this->assertSame( '353', chkm_calling_code( '+353851234567' ) );
		$this->assertSame( '7', chkm_calling_code( '+79161234567' ) );
		$this->assertSame( '', chkm_calling_code( '' ) );
	}

	public function test_allowed_countries() {
		$this->assertSame( '1, 52, 44', chkm_sanitize_calling_codes( '+1, 52 +44, 1' ) );
		$this->assertTrue( chkm_text_country_allowed( '+15551234567', array( '1' ) ) );
		$this->assertFalse( chkm_text_country_allowed( '+447700900123', array( '1' ) ) );
		$this->assertSame( array( '44' ), chkm_text_allowed_codes( array( 'countries' => '', 'provider' => 'twilio', 'twilio_from' => '+447700900000' ) ) );
		$this->assertSame( array( '1' ), chkm_text_allowed_codes( array( 'countries' => '', 'provider' => '', 'twilio_from' => '' ) ) );
		$this->assertSame( array( '1', '52' ), chkm_text_allowed_codes( array( 'countries' => '1,52', 'provider' => 'telnyx', 'telnyx_from' => '+447700900000' ) ) );
	}

	public function test_provider_opt_out_refusals() {
		$this->assertTrue( chkm_text_refused_opted_out( 'twilio', 400, '{"code":21610,"message":"Attempt to send to unsubscribed recipient"}' ) );
		$this->assertFalse( chkm_text_refused_opted_out( 'twilio', 400, '{"code":21211}' ) );
		$this->assertTrue( chkm_text_refused_opted_out( 'telnyx', 422, '{"errors":[{"code":"40300","title":"Blocked due to STOP message"}]}' ) );
		$this->assertFalse( chkm_text_refused_opted_out( 'telnyx', 200, '{"errors":[{"code":"40300"}]}' ) );
	}

	public function test_parse_replies() {
		$this->assertSame( array( 'from' => '+15551234567', 'body' => 'STOP', 'provider' => 'twilio' ), chkm_text_parse_reply( array( 'From' => '+15551234567', 'Body' => 'STOP', 'key' => 'x' ) ) );
		$telnyx = array( 'data' => array( 'event_type' => 'message.received', 'payload' => array( 'from' => array( 'phone_number' => '+15551234567' ), 'text' => 'help' ) ) );
		$this->assertSame( array( 'from' => '+15551234567', 'body' => 'help', 'provider' => 'telnyx' ), chkm_text_parse_reply( $telnyx ) );
		$telnyx['data']['event_type'] = 'message.sent';
		$this->assertNull( chkm_text_parse_reply( $telnyx ) );
	}

	public function test_phone_tail() {
		$this->assertSame( '…4567', chkm_phone_tail( '+1 (555) 123-4567' ) );
	}
}
