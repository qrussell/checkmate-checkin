<?php
/**
 * Paying for a registration with Stripe Checkout or PayPal, marked paid
 * automatically; and the activity's calendar file.
 */
final class CheckoutTest extends CHKM_Integration_TestCase {

	private $ws;
	private $requests = array();
	/** Each: method, URL part, status, body. First match wins. */
	private $answers = array();

	public function set_up() {
		parent::set_up();
		$this->ws = $this->make_workspace( array( 'checkin', 'registration' ) );
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );
		update_option(
			CHKM_PAYMENT_OPTION,
			array(
				'currency'       => 'USD',
				'stripe_secret'  => 'sk_test_123',
				'stripe_webhook' => 'whsec_test',
				'paypal_id'      => 'pp-client',
				'paypal_secret'  => 'pp-secret',
				'paypal_sandbox' => true,
			)
		);
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'fake_http' ), 10 );
		delete_option( CHKM_PAYMENT_OPTION );
		parent::tear_down();
	}

	public function fake_http( $pre, $args, $url ) {
		$method           = strtoupper( $args['method'] ?? 'GET' );
		$this->requests[] = array(
			'method'  => $method,
			'url'     => $url,
			'body'    => $args['body'] ?? null,
			'headers' => $args['headers'] ?? array(),
		);
		foreach ( $this->answers as $answer ) {
			if ( $answer[0] === $method && false !== strpos( $url, $answer[1] ) ) {
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $answer[3] ),
					'response' => array(
						'code'    => $answer[2],
						'message' => '',
					),
					'cookies'  => array(),
				);
			}
		}
		return new WP_Error( 'http_request_failed', 'no fake answer for ' . $method . ' ' . $url );
	}

	private function paid_event( $method ) {
		return $this->make_event(
			$this->ws,
			array(
				'title'                => 'Winter Camp',
				'preset'               => 'general',
				'registration_enabled' => 1,
				'payment_method'       => $method,
				'price_cents'          => 2500,
				'starts_at'            => '2027-01-20 15:00:00',
				'ends_at'              => '2027-01-22 18:00:00',
				'location'             => 'Pine Lake',
			)
		);
	}

	private function register( $event ) {
		$made = chkm_create_registration(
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
					array(
						'first_name'  => 'Mia',
						'last_name'   => 'Lopez',
						'member_type' => 'child',
					),
				),
				'answers' => array(),
			)
		);
		return chkm_get_registration( $made['id'] );
	}

	public function test_prices_and_money() {
		$this->assertSame( 2500, chkm_parse_price_cents( '$25' ) );
		$this->assertSame( 2550, chkm_parse_price_cents( '25,50' ) );
		$this->assertSame( 125000, chkm_parse_price_cents( '1,250.00' ) );
		$this->assertSame( 0, chkm_parse_price_cents( 'free' ) );
		$this->assertSame( '$50.00', chkm_format_money( 5000, 'USD' ) );
		$this->assertSame( '€12.50', chkm_format_money( 1250, 'EUR' ) );
	}

	public function test_saving_settings_keeps_secrets_unless_replaced() {
		$saved = chkm_payment_settings();
		$clean = chkm_clean_payment_settings(
			array(
				'currency'      => 'cad',
				'stripe_secret' => '',
				'paypal_id'     => 'new-id',
			),
			$saved
		);
		$this->assertSame( 'CAD', $clean['currency'] );
		$this->assertSame( 'sk_test_123', $clean['stripe_secret'], 'blank keeps the saved key' );
		$this->assertSame( 'pp-secret', $clean['paypal_secret'] );
		$this->assertFalse( $clean['paypal_sandbox'] );
		$gone = chkm_clean_payment_settings( array( 'forget_stripe_secret' => '1' ), $saved );
		$this->assertSame( '', $gone['stripe_secret'] );
	}

	public function test_stripe_checkout_marks_the_registration_paid() {
		$event = $this->paid_event( 'stripe' );
		$reg   = $this->register( $event );
		$this->assertTrue( chkm_event_takes_payment( $event ) );
		$this->assertSame( 5000, chkm_registration_amount_cents( $event, $reg ) );
		$this->assertStringContainsString( 'chkm_manage=', chkm_registration_payment_url( $event, $reg ), 'messages send people to the registration page to pay' );

		$this->answers = array(
			array(
				'POST',
				'api.stripe.com/v1/checkout/sessions',
				200,
				array(
					'id'  => 'cs_test_1',
					'url' => 'https://checkout.stripe.com/c/pay/cs_test_1',
				),
			),
		);
		$this->assertSame( 'https://checkout.stripe.com/c/pay/cs_test_1', chkm_stripe_start( $event, $reg ) );
		$body = $this->requests[0]['body'];
		$this->assertSame( 2, $body['line_items'][0]['quantity'] );
		$this->assertSame( 2500, $body['line_items'][0]['price_data']['unit_amount'] );
		$this->assertSame( 'usd', $body['line_items'][0]['price_data']['currency'] );
		$this->assertSame( (string) $reg->id, $body['client_reference_id'] );
		$this->assertStringContainsString( '{CHECKOUT_SESSION_ID}', $body['success_url'] );
		$this->assertSame( 'Bearer sk_test_123', $this->requests[0]['headers']['Authorization'] );

		$reg     = chkm_get_registration( $reg->id );
		$session = array(
			'id'                  => 'cs_test_1',
			'payment_status'      => 'paid',
			'client_reference_id' => (string) $reg->id,
			'amount_total'        => 5000,
			'payment_intent'      => 'pi_123',
		);
		$this->answers = array( array( 'GET', 'checkout/sessions/cs_test_1', 200, $session ) );
		$this->assertFalse( chkm_stripe_finish( $event, $reg, 'cs_other' ), 'only the session started for this registration' );
		$this->assertTrue( chkm_stripe_finish( $event, $reg, 'cs_test_1' ) );
		$reg = chkm_get_registration( $reg->id );
		$this->assertTrue( chkm_registration_is_paid( $reg ) );
		$this->assertSame( 'stripe', $reg->paid_via );
		$this->assertSame( 'pi_123', $reg->paid_ref );
		$this->assertSame( 5000, (int) $reg->paid_amount );
		$this->assertSame( '', chkm_registration_payment_url( $event, $reg ) );
	}

	public function test_stripe_refuses_an_unpaid_or_short_session() {
		$event = $this->paid_event( 'stripe' );
		$reg   = $this->register( $event );
		chkm_set_pay_session( $reg, 'cs_test_2' );
		$reg  = chkm_get_registration( $reg->id );
		$base = array(
			'id'                  => 'cs_test_2',
			'client_reference_id' => (string) $reg->id,
		);
		$this->assertFalse( chkm_stripe_apply_session( $event, $reg, $base + array( 'payment_status' => 'unpaid', 'amount_total' => 5000 ) ) );
		$this->assertFalse( chkm_stripe_apply_session( $event, $reg, $base + array( 'payment_status' => 'paid', 'amount_total' => 2500 ) ), 'paid for one of two' );
		$this->assertFalse( chkm_registration_is_paid( chkm_get_registration( $reg->id ) ) );
	}

	public function test_stripe_webhook_checks_the_signature() {
		$event = $this->paid_event( 'stripe' );
		$reg   = $this->register( $event );
		chkm_set_pay_session( $reg, 'cs_test_3' );
		$payload = wp_json_encode(
			array(
				'type' => 'checkout.session.completed',
				'data' => array(
					'object' => array(
						'id'                  => 'cs_test_3',
						'payment_status'      => 'paid',
						'client_reference_id' => (string) $reg->id,
						'amount_total'        => 5000,
						'payment_intent'      => 'pi_hook',
					),
				),
			)
		);
		$now  = time();
		$good = 't=' . $now . ',v1=' . hash_hmac( 'sha256', $now . '.' . $payload, 'whsec_test' );
		$this->assertFalse( chkm_stripe_signature_ok( $payload, 't=' . $now . ',v1=bad', 'whsec_test', $now ) );
		$this->assertFalse( chkm_stripe_signature_ok( $payload, $good, 'whsec_test', $now + 3600 ), 'too old' );
		$this->assertTrue( chkm_stripe_signature_ok( $payload, $good, 'whsec_test', $now ) );

		$bad = new WP_REST_Request( 'POST', '/checkmate/v1/stripe' );
		$bad->set_body( $payload );
		$bad->set_header( 'Stripe-Signature', 't=' . $now . ',v1=bad' );
		$this->assertSame( 400, chkm_handle_stripe_webhook( $bad )->get_status() );
		$this->assertFalse( chkm_registration_is_paid( chkm_get_registration( $reg->id ) ) );

		$request = new WP_REST_Request( 'POST', '/checkmate/v1/stripe' );
		$request->set_body( $payload );
		$request->set_header( 'Stripe-Signature', $good );
		$this->assertSame( 200, chkm_handle_stripe_webhook( $request )->get_status() );
		$this->assertSame( 'pi_hook', chkm_get_registration( $reg->id )->paid_ref );
	}

	public function test_paypal_order_is_captured_on_return() {
		$event = $this->paid_event( 'paypal' );
		$reg   = $this->register( $event );

		$this->answers = array(
			array( 'POST', 'sandbox.paypal.com/v1/oauth2/token', 200, array( 'access_token' => 'A21', 'expires_in' => 32400 ) ),
			array(
				'POST',
				'sandbox.paypal.com/v2/checkout/orders',
				200,
				array(
					'id'     => 'ORDER1',
					'status' => 'PAYER_ACTION_REQUIRED',
					'links'  => array(
						array(
							'rel'  => 'self',
							'href' => 'https://api-m.sandbox.paypal.com/v2/checkout/orders/ORDER1',
						),
						array(
							'rel'  => 'payer-action',
							'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER1',
						),
					),
				),
			),
		);
		$this->assertSame( 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER1', chkm_paypal_start( $event, $reg ) );
		$order = json_decode( $this->requests[1]['body'], true );
		$this->assertSame( '50.00', $order['purchase_units'][0]['amount']['value'] );
		$this->assertSame( 'USD', $order['purchase_units'][0]['amount']['currency_code'] );
		$this->assertSame( (string) $reg->id, $order['purchase_units'][0]['custom_id'] );
		$this->assertStringContainsString( 'chkm_pay=paid-paypal', $order['payment_source']['paypal']['experience_context']['return_url'] );

		$reg           = chkm_get_registration( $reg->id );
		$this->answers = array(
			array(
				'POST',
				'orders/ORDER1/capture',
				201,
				array(
					'id'             => 'ORDER1',
					'status'         => 'COMPLETED',
					'purchase_units' => array(
						array(
							'payments' => array(
								'captures' => array(
									array(
										'id'        => 'CAP9',
										'status'    => 'COMPLETED',
										'custom_id' => (string) $reg->id,
										'amount'    => array(
											'currency_code' => 'USD',
											'value'         => '50.00',
										),
									),
								),
							),
						),
					),
				),
			),
		);
		$this->assertFalse( chkm_paypal_finish( $event, $reg, 'ORDER2' ) );
		$this->assertTrue( chkm_paypal_finish( $event, $reg, 'ORDER1' ) );
		$reg = chkm_get_registration( $reg->id );
		$this->assertSame( 'paypal', $reg->paid_via );
		$this->assertSame( 'CAP9', $reg->paid_ref );
		$this->assertSame( 5000, (int) $reg->paid_amount );
	}

	public function test_link_payment_still_needs_staff_and_calendar_file() {
		$event = $this->make_event(
			$this->ws,
			array(
				'title'                => 'Dinner',
				'preset'               => 'general',
				'registration_enabled' => 1,
				'payment_url'          => 'https://kindrid.example/give',
				'starts_at'            => '2027-01-20 23:00:00',
			)
		);
		$this->assertFalse( chkm_event_checkout_online( $event ) );
		$this->assertTrue( chkm_event_takes_payment( $event ) );
		$reg = $this->register( $event );
		$this->assertSame( 'https://kindrid.example/give', chkm_registration_payment_url( $event, $reg ) );

		$ics = chkm_event_ics( $event );
		$this->assertStringContainsString( 'SUMMARY:Dinner', $ics );
		$this->assertStringContainsString( 'DTSTART:20270120T230000Z', $ics );
		$this->assertStringContainsString( 'chkm_ics=1', chkm_calendar_file_url( $event ) );
	}

	public function test_a_provider_that_is_disconnected_falls_back_to_the_link() {
		$event = $this->paid_event( 'paypal' );
		update_option( CHKM_PAYMENT_OPTION, array( 'stripe_secret' => 'sk_test_123' ) );
		$this->assertSame( 'link', chkm_event_payment_method( $event ) );
		$this->assertFalse( chkm_event_checkout_online( $event ) );
	}
}
