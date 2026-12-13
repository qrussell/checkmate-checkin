<?php
/**
 * App notifications: encryption, signatures, allowed services, and which
 * channels a message falls back to.
 */

use PHPUnit\Framework\TestCase;

class PushTest extends TestCase {

	/** RFC 8291 appendix A: the worked example, byte for byte. */
	public function test_encrypt_matches_rfc8291_example() {
		$d   = chkm_b64url_decode( 'yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw' );
		$pub = chkm_b64url_decode( 'BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8' );
		$der = hex2bin( '30770201010420' ) . $d . hex2bin( 'a00a06082a8648ce3d030107a144034200' ) . $pub;
		$key = openssl_pkey_get_private( "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END EC PRIVATE KEY-----\n" );
		$out = chkm_push_encrypt(
			'When I grow up, I want to be a watermelon',
			'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4',
			'BTBZMqHH6r4Tts7J_aSIgg',
			chkm_b64url_decode( 'DGv6ra1nlYgDCS1FRnbzlw' ),
			$key
		);
		$this->assertSame(
			'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN',
			chkm_b64url_encode( $out )
		);
	}

	public function test_encrypt_refuses_bad_keys() {
		$this->assertSame( '', chkm_push_encrypt( 'x', 'not-a-key', 'BTBZMqHH6r4Tts7J_aSIgg' ) );
		$this->assertSame( '', chkm_push_encrypt( 'x', 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4', 'c2hvcnQ' ) );
	}

	public function test_vapid_header_is_a_valid_es256_jwt() {
		$GLOBALS['chkm_test_options'] = [];
		$header = chkm_push_vapid_header( 'https://fcm.googleapis.com/fcm/send/abc', 1000 );
		$this->assertMatchesRegularExpression( '/^vapid t=[\w-]+\.[\w-]+\.[\w-]+, k=[\w-]+$/', $header );
		preg_match( '/t=([\w-]+)\.([\w-]+)\.([\w-]+), k=([\w-]+)/', $header, $m );
		$claims = json_decode( chkm_b64url_decode( $m[2] ), true );
		$this->assertSame( 'https://fcm.googleapis.com', $claims['aud'] );
		$this->assertSame( 1000 + 12 * HOUR_IN_SECONDS, $claims['exp'] );
		$sig = chkm_b64url_decode( $m[3] );
		$this->assertSame( 64, strlen( $sig ) );
		// Back to DER and check it with the public key.
		$int = function ( $b ) {
			$b = ltrim( $b, "\0" );
			if ( ord( $b[0] ) & 0x80 ) {
				$b = "\0" . $b;
			}
			return "\x02" . chr( strlen( $b ) ) . $b;
		};
		$seq = $int( substr( $sig, 0, 32 ) ) . $int( substr( $sig, 32 ) );
		$der = "\x30" . chr( strlen( $seq ) ) . $seq;
		$pem = chkm_push_point_to_pem( chkm_b64url_decode( $m[4] ) );
		$this->assertSame( 1, openssl_verify( $m[1] . '.' . $m[2], $der, $pem, OPENSSL_ALGO_SHA256 ) );
		// The keys are kept, so the next header uses the same one.
		$this->assertStringEndsWith( ', k=' . $m[4], chkm_push_vapid_header( 'https://web.push.apple.com/x' ) );
	}

	public function test_subject_prefers_plain_mailto() {
		$GLOBALS['chkm_test_options'] = [ 'admin_email' => 'office@example.org' ];
		$this->assertSame( 'mailto:office@example.org', chkm_push_subject() );
		$GLOBALS['chkm_test_options'] = [ 'admin_email' => 'not an email' ];
		$this->assertSame( 'https://example.org', chkm_push_subject() );
	}

	public function test_urgency_defaults_to_high() {
		$this->assertSame( 'high', chkm_push_urgency( [] ) );
		$this->assertSame( 'high', chkm_push_urgency( [ 'urgent' => true, 'urgency' => 'low' ] ) );
		$this->assertSame( 'normal', chkm_push_urgency( [ 'urgency' => 'normal' ] ) );
		$this->assertSame( 'high', chkm_push_urgency( [ 'urgency' => 'whenever' ] ) );
	}

	public function test_answer_reason() {
		$this->assertSame( 'HTTP 403: BadJwtToken', chkm_push_answer_reason( 403, '{"reason":"BadJwtToken"}' ) );
		$this->assertSame( 'HTTP 400: bad things', chkm_push_answer_reason( 400, "<p>bad\n things</p>" ) );
		$this->assertSame( 'HTTP 500', chkm_push_answer_reason( 500, '' ) );
		$this->assertSame( 'timed out', chkm_push_answer_reason( 0, 'timed out' ) );
	}

	public function test_dead_accounts_are_those_whose_devices_all_failed() {
		$tried = [
			5 => [ 'devices' => 2, 'sent' => 1 ],
			6 => [ 'devices' => 1, 'sent' => 0 ],
			7 => [ 'devices' => 0, 'sent' => 0 ],
		];
		$this->assertSame( [ 6 ], chkm_push_dead_accounts( $tried ) );
	}

	public function test_delivery_per_channel() {
		$d = chkm_message_delivery( [ 'push' => 1, 'push_devices' => 1, 'text' => false, 'text_tried' => false, 'can_text' => true, 'email' => false ] );
		$this->assertSame( [ 'sent', 'skipped', 'skipped' ], [ $d['push'], $d['text'], $d['email'] ] );
		$this->assertTrue( $d['reached'] );
		$d = chkm_message_delivery( [ 'push' => 0, 'push_devices' => 2, 'text_tried' => true, 'text' => false, 'can_text' => true, 'email_tried' => true, 'email' => false, 'urgent' => true ] );
		$this->assertSame( [ 'failed', 'failed', 'failed' ], [ $d['push'], $d['text'], $d['email'] ] );
		$this->assertFalse( $d['reached'] );
		$this->assertTrue( $d['urgent'] );
		$d = chkm_message_delivery( [ 'push' => 0, 'push_devices' => 0, 'can_text' => false, 'email' => true ] );
		$this->assertSame( [ 'none', 'off', 'sent' ], [ $d['push'], $d['text'], $d['email'] ] );
		$d = chkm_message_delivery( [ 'push' => 1, 'fallback' => 1 ] );
		$this->assertSame( 'sent', $d['email'] );
	}

	public function test_delivery_badges() {
		$labels = function ( $d ) {
			return array_column( chkm_message_delivery_badges( $d ), 'label' );
		};
		$this->assertSame( [ 'In app ✓', 'Push sent', 'SMS skipped', 'Email skipped' ], $labels( chkm_message_delivery( [ 'push' => 1, 'can_text' => true ] ) ) );
		// No SMS badge when texts are not set up.
		$this->assertSame( [ 'Urgent', 'In app ✓', 'No push (notifications off)', 'Email sent' ], $labels( chkm_message_delivery( [ 'urgent' => true, 'email' => true ] ) ) );
		$this->assertSame( [ 'Practice: nothing sent' ], $labels( [ 'dry_run' => true ] ) );
	}

	public function test_push_time_budget() {
		$this->assertEqualsWithDelta( CHKM_PUSH_BUDGET, chkm_push_time_left( true ), 0.5 );
		$this->assertLessThanOrEqual( CHKM_PUSH_BUDGET, chkm_push_time_left() );
	}

	public function test_only_browser_push_services_are_allowed() {
		$this->assertTrue( chkm_push_endpoint_allowed( 'https://fcm.googleapis.com/fcm/send/abc' ) );
		$this->assertTrue( chkm_push_endpoint_allowed( 'https://web.push.apple.com/QF' ) );
		$this->assertTrue( chkm_push_endpoint_allowed( 'https://updates.push.services.mozilla.com/wpush/v2/x' ) );
		$this->assertTrue( chkm_push_endpoint_allowed( 'https://wns2-par02p.notify.windows.com/w/?token=x' ) );
		$this->assertFalse( chkm_push_endpoint_allowed( 'http://fcm.googleapis.com/fcm/send/abc' ) );
		$this->assertFalse( chkm_push_endpoint_allowed( 'https://evil.example/fcm.googleapis.com' ) );
		$this->assertFalse( chkm_push_endpoint_allowed( 'https://notpush.apple.com.evil.example/' ) );
		$this->assertFalse( chkm_push_endpoint_allowed( 'https://localhost/' ) );
	}

	public function test_device_labels() {
		$this->assertSame( 'iPhone', chkm_push_device_label( 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1' ) );
		$this->assertSame( 'Android phone', chkm_push_device_label( 'Mozilla/5.0 (Linux; Android 14; Pixel 8) Chrome/120.0 Mobile Safari/537.36' ) );
		$this->assertSame( 'Chrome on Windows', chkm_push_device_label( 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36' ) );
	}

	public function test_fallback_plan() {
		$to = [
			'email'   => 'a@example.org',
			'phone'   => '5551234567',
			'prefers' => 'email',
		];
		// Pushed: nothing else.
		$this->assertSame( [ 'text' => false, 'email' => false ], chkm_message_fallback_plan( 1, $to, [], true ) );
		// Not pushed: email.
		$this->assertSame( [ 'text' => false, 'email' => true ], chkm_message_fallback_plan( 0, $to, [], true ) );
		// Prefers texts: text (email only if the text fails, decided later).
		$this->assertSame( [ 'text' => true, 'email' => true ], chkm_message_fallback_plan( 0, [ 'prefers' => 'phone' ] + $to, [], true ) );
		// Texts not set up.
		$this->assertSame( [ 'text' => false, 'email' => true ], chkm_message_fallback_plan( 0, [ 'prefers' => 'phone' ] + $to, [], false ) );
		// Urgent: everything, even after a push.
		$this->assertSame( [ 'text' => true, 'email' => true ], chkm_message_fallback_plan( 2, $to, [ 'urgent' => true ], true ) );
		// Push only: never more.
		$this->assertSame( [ 'text' => false, 'email' => false ], chkm_message_fallback_plan( 0, $to, [ 'push_only' => true ], true ) );
	}

	public function test_text_providers_need_their_details() {
		$base = chkm_get_text_settings();
		$this->assertFalse( chkm_text_provider_ready( $base ) );
		$this->assertTrue( chkm_text_provider_ready( [ 'provider' => 'telnyx', 'telnyx_key' => 'KEY1', 'telnyx_from' => '+15551234567' ] + $base ) );
		$this->assertFalse( chkm_text_provider_ready( [ 'provider' => 'telnyx', 'telnyx_key' => '' , 'telnyx_from' => '+15551234567' ] + $base ) );
		$this->assertTrue( chkm_text_provider_ready( [ 'provider' => 'twilio', 'twilio_sid' => 'AC1', 'twilio_token' => 't', 'twilio_from' => '+1555' ] + $base ) );
	}

	public function test_alert_push_status() {
		$this->assertSame( 'nodevice', chkm_alert_push_status( 0, 0 ) );
		$this->assertSame( 'sent', chkm_alert_push_status( 2, 2 ) );
		$this->assertSame( 'partial', chkm_alert_push_status( 2, 1 ) );
		$this->assertSame( 'failed', chkm_alert_push_status( 1, 0 ) );
	}
}
