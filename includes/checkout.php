<?php
/**
 * Online checkout for registrations with Stripe or PayPal.
 *
 * An activity's payment can be a plain payment page link (includes/payments.php,
 * any provider, staff tick Paid by hand), Stripe Checkout or PayPal checkout.
 * With Stripe or PayPal the activity has a price per person; the person who
 * registered taps Pay on their registration page, pays on Stripe's or PayPal's
 * own page, and the registration is marked paid when they come back (and, for
 * Stripe, by its webhook too). CheckMate never sees card numbers.
 *
 * Keys are site-wide (option chkm_payment_settings, CheckMate → Settings,
 * site admins only). The secret keys are never shown again after saving.
 *
 * Columns: events.payment_method (link, stripe or paypal), events.price_cents,
 * registrations.pay_session (the Stripe session or PayPal order being paid),
 * paid_via (staff, stripe or paypal), paid_ref (Stripe payment or PayPal
 * capture id) and paid_amount (cents).
 *
 * @package CheckMate
 */

defined( 'ABSPATH' ) || exit;

const CHKM_PAYMENT_OPTION = 'chkm_payment_settings';

/**
 * Currencies offered: two-decimal currencies both Stripe and PayPal take.
 *
 * @return array<string, string> Code => label.
 */
function chkm_payment_currencies() {
	return array(
		'USD' => 'US dollar (USD)',
		'CAD' => 'Canadian dollar (CAD)',
		'MXN' => 'Mexican peso (MXN)',
		'EUR' => 'Euro (EUR)',
		'GBP' => 'British pound (GBP)',
		'AUD' => 'Australian dollar (AUD)',
		'NZD' => 'New Zealand dollar (NZD)',
	);
}

/**
 * The site's payment settings, with defaults.
 *
 * @return array{currency: string, stripe_secret: string, stripe_webhook: string, paypal_id: string, paypal_secret: string, paypal_sandbox: bool}
 */
function chkm_payment_settings() {
	$saved = get_option( CHKM_PAYMENT_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();
	$out   = array_merge(
		array(
			'currency'       => 'USD',
			'stripe_secret'  => '',
			'stripe_webhook' => '',
			'paypal_id'      => '',
			'paypal_secret'  => '',
			'paypal_sandbox' => false,
		),
		$saved
	);
	if ( ! isset( chkm_payment_currencies()[ $out['currency'] ] ) ) {
		$out['currency'] = 'USD';
	}
	$out['paypal_sandbox'] = (bool) $out['paypal_sandbox'];
	return $out;
}

/**
 * Clean posted payment settings. A blank secret keeps the saved one.
 *
 * @param array $input Posted values.
 * @param array $saved Current settings.
 * @return array
 */
function chkm_clean_payment_settings( array $input, array $saved ) {
	$keep     = function ( $field, $pattern ) use ( $input, $saved ) {
		$value = trim( (string) ( $input[ $field ] ?? '' ) );
		if ( ! empty( $input[ 'forget_' . $field ] ) ) {
			return '';
		}
		return '' === $value ? (string) $saved[ $field ] : (string) preg_replace( $pattern, '', $value );
	};
	$currency = strtoupper( (string) ( $input['currency'] ?? 'USD' ) );
	return array(
		'currency'       => isset( chkm_payment_currencies()[ $currency ] ) ? $currency : 'USD',
		'stripe_secret'  => $keep( 'stripe_secret', '/[^A-Za-z0-9_]/' ),
		'stripe_webhook' => $keep( 'stripe_webhook', '/[^A-Za-z0-9_]/' ),
		'paypal_id'      => (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $input['paypal_id'] ?? '' ) ),
		'paypal_secret'  => $keep( 'paypal_secret', '/[^A-Za-z0-9_\-]/' ),
		'paypal_sandbox' => ! empty( $input['paypal_sandbox'] ),
	);
}

/**
 * Ways to take payment for an activity: always a payment page link, plus
 * Stripe and PayPal when their keys are saved.
 *
 * @param bool $all True to list every way, connected or not.
 * @return array<string, string> Key => label.
 */
function chkm_payment_methods( $all = false ) {
	$s   = chkm_payment_settings();
	$out = array( 'link' => __( 'Link to a payment page (staff tick Paid)', 'checkmate-checkin' ) );
	if ( $all || '' !== $s['stripe_secret'] ) {
		$out['stripe'] = __( 'Stripe: card, Apple Pay and Google Pay, marked paid automatically', 'checkmate-checkin' );
	}
	if ( $all || ( '' !== $s['paypal_id'] && '' !== $s['paypal_secret'] ) ) {
		$out['paypal'] = __( 'PayPal: PayPal, Venmo or card, marked paid automatically', 'checkmate-checkin' );
	}
	return $out;
}

/**
 * An activity's payment method, falling back to the link when the chosen
 * provider has been disconnected.
 *
 * @param object $event Event row.
 * @return string link, stripe or paypal.
 */
function chkm_event_payment_method( $event ) {
	$method = (string) ( $event->payment_method ?? 'link' );
	return isset( chkm_payment_methods()[ $method ] ) ? $method : 'link';
}

/**
 * Whether an activity takes payment online through Stripe or PayPal.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_event_checkout_online( $event ) {
	return 'link' !== chkm_event_payment_method( $event ) && (int) ( $event->price_cents ?? 0 ) > 0;
}

/**
 * A typed price ("25", "25.00", "$25,50") in cents.
 *
 * @param mixed $value Typed price.
 * @return int Cents, 0 for none.
 */
function chkm_parse_price_cents( $value ) {
	$value = preg_replace( '/[^0-9.,]/', '', (string) $value );
	if ( '' === $value ) {
		return 0;
	}
	// A comma with two digits after it is a decimal comma.
	if ( preg_match( '/,\d{2}$/', $value ) && false === strpos( $value, '.' ) ) {
		$value = str_replace( ',', '.', $value );
	}
	$value = str_replace( ',', '', $value );
	$cents = (int) round( (float) $value * 100 );
	return max( 0, min( 100000000, $cents ) );
}

/**
 * Money as people read it, e.g. "$25.00" or "25.00 EUR".
 *
 * @param int    $cents    Amount in cents.
 * @param string $currency Currency code.
 * @return string
 */
function chkm_format_money( $cents, $currency = '' ) {
	$currency = '' !== $currency ? strtoupper( $currency ) : chkm_payment_settings()['currency'];
	$amount   = number_format_i18n( $cents / 100, 2 );
	$symbols  = array(
		'USD' => '$',
		'CAD' => '$',
		'MXN' => '$',
		'AUD' => '$',
		'NZD' => '$',
		'GBP' => '£',
		'EUR' => '€',
	);
	return isset( $symbols[ $currency ] ) ? $symbols[ $currency ] . $amount : $amount . ' ' . $currency;
}

/**
 * What a registration costs: the price per person times its people.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 * @return int Cents.
 */
function chkm_registration_amount_cents( $event, $reg ) {
	return (int) ( $event->price_cents ?? 0 ) * max( 1, count( chkm_get_registration_people( $reg->id ) ) );
}

/**
 * Remember which Stripe session or PayPal order a registration is paying with.
 *
 * @param object $reg Registration row.
 * @param string $id  Session or order id.
 */
function chkm_set_pay_session( $reg, $id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
	$wpdb->update( chkm_table( 'registrations' ), array( 'pay_session' => mb_substr( (string) $id, 0, 191 ) ), array( 'id' => (int) $reg->id ) );
}

/**
 * Where to come back to after paying.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 * @param string $state paid-stripe, paid-paypal or cancel.
 * @return string
 */
function chkm_checkout_return_url( $event, $reg, $state ) {
	return add_query_arg( 'chkm_pay', $state, chkm_registration_manage_url( $event, $reg ) );
}

/**
 * Call a provider's API.
 *
 * @param string $method  GET or POST.
 * @param string $url     URL.
 * @param array  $headers Headers.
 * @param mixed  $body    Body: an array (form fields) or a string.
 * @return array{code: int, data: array}|WP_Error
 */
function chkm_checkout_request( $method, $url, array $headers, $body = null ) {
	$args = array(
		'method'  => $method,
		'timeout' => 30,
		'headers' => $headers,
	);
	if ( null !== $body ) {
		$args['body'] = $body;
	}
	$response = wp_remote_request( $url, $args );
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	return array(
		'code' => (int) wp_remote_retrieve_response_code( $response ),
		'data' => is_array( $data ) ? $data : array(),
	);
}

/**
 * The error a provider gave, for the log.
 *
 * @param array $answer From chkm_checkout_request().
 * @return string
 */
function chkm_checkout_error_text( array $answer ) {
	$data = $answer['data'];
	$text = $data['error']['message'] ?? $data['message'] ?? $data['error_description'] ?? '';
	return mb_substr( (string) $text, 0, 300 );
}

// ---------------------------------------------------------------------------
// Stripe

/**
 * Start a Stripe Checkout session for a registration.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 * @return string|WP_Error The Stripe page to send the person to.
 */
function chkm_stripe_start( $event, $reg ) {
	$s      = chkm_payment_settings();
	$people = max( 1, count( chkm_get_registration_people( $reg->id ) ) );
	$body   = array(
		'mode'                => 'payment',
		'client_reference_id' => (string) $reg->id,
		'success_url'         => chkm_checkout_return_url( $event, $reg, 'paid-stripe' ) . '&chkm_session={CHECKOUT_SESSION_ID}',
		'cancel_url'          => chkm_checkout_return_url( $event, $reg, 'cancel' ),
		'line_items'          => array(
			array(
				'quantity'   => $people,
				'price_data' => array(
					'currency'     => strtolower( $s['currency'] ),
					'unit_amount'  => (int) $event->price_cents,
					'product_data' => array(
						'name' => mb_substr( (string) $event->title, 0, 200 ),
					),
				),
			),
		),
		'metadata'            => array(
			'chkm_registration' => (string) $reg->id,
			'chkm_code'         => (string) $reg->confirmation_code,
		),
	);
	if ( is_email( $reg->email ) ) {
		$body['customer_email'] = (string) $reg->email;
	}
	$answer = chkm_checkout_request(
		'POST',
		'https://api.stripe.com/v1/checkout/sessions',
		array( 'Authorization' => 'Bearer ' . $s['stripe_secret'] ),
		$body
	);
	if ( is_wp_error( $answer ) ) {
		return $answer;
	}
	if ( 200 !== $answer['code'] || empty( $answer['data']['url'] ) || empty( $answer['data']['id'] ) ) {
		return new WP_Error( 'chkm_stripe', chkm_checkout_error_text( $answer ) );
	}
	chkm_set_pay_session( $reg, (string) $answer['data']['id'] );
	return (string) $answer['data']['url'];
}

/**
 * Mark a registration paid from a Stripe Checkout session, when it was paid
 * for this registration and its full amount.
 *
 * @param object $event   Event row.
 * @param object $reg     Registration row.
 * @param array  $session Stripe Checkout session.
 * @return bool Whether it is paid now.
 */
function chkm_stripe_apply_session( $event, $reg, array $session ) {
	if ( 'paid' !== ( $session['payment_status'] ?? '' ) || (string) ( $session['client_reference_id'] ?? '' ) !== (string) $reg->id ) {
		return false;
	}
	if ( (string) ( $session['id'] ?? '' ) !== (string) $reg->pay_session ) {
		return false;
	}
	$amount = (int) ( $session['amount_total'] ?? 0 );
	if ( $amount < chkm_registration_amount_cents( $event, $reg ) ) {
		return false;
	}
	$ref = is_string( $session['payment_intent'] ?? null ) ? $session['payment_intent'] : (string) $session['id'];
	chkm_set_registration_paid( $reg, true, 0, 'stripe', $ref, $amount );
	return true;
}

/**
 * Back from Stripe: look the session up and mark the registration paid.
 *
 * @param object $event      Event row.
 * @param object $reg        Registration row.
 * @param string $session_id Session id from the return link.
 * @return bool
 */
function chkm_stripe_finish( $event, $reg, $session_id ) {
	if ( '' === $session_id || $session_id !== (string) $reg->pay_session ) {
		return false;
	}
	$answer = chkm_checkout_request(
		'GET',
		'https://api.stripe.com/v1/checkout/sessions/' . rawurlencode( $session_id ),
		array( 'Authorization' => 'Bearer ' . chkm_payment_settings()['stripe_secret'] )
	);
	if ( is_wp_error( $answer ) || 200 !== $answer['code'] ) {
		return false;
	}
	return chkm_stripe_apply_session( $event, $reg, $answer['data'] );
}

/**
 * Check a Stripe webhook's signature (Stripe-Signature: t=...,v1=...).
 *
 * @param string $payload   Raw body.
 * @param string $header    Stripe-Signature header.
 * @param string $secret    Webhook signing secret (whsec_...).
 * @param int    $now       Unix time.
 * @param int    $tolerance Seconds allowed between signing and now.
 * @return bool
 */
function chkm_stripe_signature_ok( $payload, $header, $secret, $now, $tolerance = 300 ) {
	if ( '' === $secret || '' === $header ) {
		return false;
	}
	$time       = 0;
	$signatures = array();
	foreach ( explode( ',', $header ) as $part ) {
		$pair = explode( '=', trim( $part ), 2 );
		if ( 2 !== count( $pair ) ) {
			continue;
		}
		if ( 't' === $pair[0] ) {
			$time = (int) $pair[1];
		} elseif ( 'v1' === $pair[0] ) {
			$signatures[] = $pair[1];
		}
	}
	if ( ! $time || abs( $now - $time ) > $tolerance ) {
		return false;
	}
	$expected = hash_hmac( 'sha256', $time . '.' . $payload, $secret );
	foreach ( $signatures as $signature ) {
		if ( hash_equals( $expected, $signature ) ) {
			return true;
		}
	}
	return false;
}

add_action( 'rest_api_init', 'chkm_register_stripe_webhook' );
/** The Stripe webhook address: /wp-json/checkmate/v1/stripe. */
function chkm_register_stripe_webhook() {
	register_rest_route(
		'checkmate/v1',
		'/stripe',
		array(
			'methods'             => 'POST',
			'callback'            => 'chkm_handle_stripe_webhook',
			'permission_callback' => '__return_true', // Checked by the signature.
		)
	);
}

/**
 * Stripe webhook: a finished checkout marks its registration paid, even when
 * the person never came back to the registration page.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function chkm_handle_stripe_webhook( $request ) {
	$payload = (string) $request->get_body();
	$secret  = chkm_payment_settings()['stripe_webhook'];
	if ( ! chkm_stripe_signature_ok( $payload, (string) $request->get_header( 'stripe_signature' ), $secret, time() ) ) {
		return new WP_REST_Response( array( 'ok' => false ), 400 );
	}
	$event = json_decode( $payload, true );
	$types = array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' );
	if ( is_array( $event ) && in_array( $event['type'] ?? '', $types, true ) ) {
		$session = (array) ( $event['data']['object'] ?? array() );
		$reg     = chkm_get_registration( absint( $session['client_reference_id'] ?? 0 ) );
		$act     = $reg ? chkm_get_event( $reg->event_id ) : null;
		if ( $reg && $act && ! chkm_registration_is_paid( $reg ) ) {
			chkm_stripe_apply_session( $act, $reg, $session );
		}
	}
	return new WP_REST_Response( array( 'ok' => true ), 200 );
}

/**
 * The webhook address to give Stripe.
 *
 * @return string
 */
function chkm_stripe_webhook_url() {
	return rest_url( 'checkmate/v1/stripe' );
}

// ---------------------------------------------------------------------------
// PayPal

/**
 * PayPal's API address, live or sandbox.
 *
 * @return string
 */
function chkm_paypal_base() {
	return chkm_payment_settings()['paypal_sandbox'] ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
}

/**
 * A PayPal access token (kept until shortly before it runs out).
 *
 * @return string|WP_Error
 */
function chkm_paypal_token() {
	$s     = chkm_payment_settings();
	$cache = 'chkm_paypal_token_' . md5( $s['paypal_id'] . $s['paypal_secret'] . (int) $s['paypal_sandbox'] );
	$have  = get_transient( $cache );
	if ( is_string( $have ) && '' !== $have ) {
		return $have;
	}
	$answer = chkm_checkout_request(
		'POST',
		chkm_paypal_base() . '/v1/oauth2/token',
		array( 'Authorization' => 'Basic ' . base64_encode( $s['paypal_id'] . ':' . $s['paypal_secret'] ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
		array( 'grant_type' => 'client_credentials' )
	);
	if ( is_wp_error( $answer ) ) {
		return $answer;
	}
	if ( 200 !== $answer['code'] || empty( $answer['data']['access_token'] ) ) {
		return new WP_Error( 'chkm_paypal_auth', chkm_checkout_error_text( $answer ) );
	}
	$ttl = max( 60, (int) ( $answer['data']['expires_in'] ?? 3600 ) - 120 );
	set_transient( $cache, (string) $answer['data']['access_token'], $ttl );
	return (string) $answer['data']['access_token'];
}

/**
 * Headers for a PayPal API call.
 *
 * @param string $token Access token.
 * @return array
 */
function chkm_paypal_headers( $token ) {
	return array(
		'Authorization' => 'Bearer ' . $token,
		'Content-Type'  => 'application/json',
	);
}

/**
 * Start a PayPal order for a registration.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 * @return string|WP_Error The PayPal page to send the person to.
 */
function chkm_paypal_start( $event, $reg ) {
	$token = chkm_paypal_token();
	if ( is_wp_error( $token ) ) {
		return $token;
	}
	$s                            = chkm_payment_settings();
	$order                        = array(
		'intent'         => 'CAPTURE',
		'purchase_units' => array(
			array(
				'reference_id' => 'chkm-reg-' . (int) $reg->id,
				'custom_id'    => (string) $reg->id,
				'invoice_id'   => 'chkm-' . (int) $reg->id . '-' . $reg->confirmation_code,
				'description'  => mb_substr( (string) $event->title, 0, 120 ),
				'amount'       => array(
					'currency_code' => $s['currency'],
					'value'         => number_format( chkm_registration_amount_cents( $event, $reg ) / 100, 2, '.', '' ),
				),
			),
		),
		'payment_source' => array(
			'paypal' => array(
				'experience_context' => array(
					'brand_name'          => mb_substr( chkm_organization_name(), 0, 120 ),
					'shipping_preference' => 'NO_SHIPPING',
					'user_action'         => 'PAY_NOW',
					'return_url'          => chkm_checkout_return_url( $event, $reg, 'paid-paypal' ),
					'cancel_url'          => chkm_checkout_return_url( $event, $reg, 'cancel' ),
				),
			),
		),
	);
	$headers                      = chkm_paypal_headers( $token );
	$headers['PayPal-Request-Id'] = 'chkm-' . (int) $reg->id . '-' . wp_generate_password( 12, false );
	$answer                       = chkm_checkout_request( 'POST', chkm_paypal_base() . '/v2/checkout/orders', $headers, wp_json_encode( $order ) );
	if ( is_wp_error( $answer ) ) {
		return $answer;
	}
	$link = '';
	foreach ( (array) ( $answer['data']['links'] ?? array() ) as $item ) {
		if ( in_array( $item['rel'] ?? '', array( 'payer-action', 'approve' ), true ) && ! empty( $item['href'] ) ) {
			$link = (string) $item['href'];
			break;
		}
	}
	if ( ! in_array( $answer['code'], array( 200, 201 ), true ) || '' === $link || empty( $answer['data']['id'] ) ) {
		return new WP_Error( 'chkm_paypal', chkm_checkout_error_text( $answer ) );
	}
	chkm_set_pay_session( $reg, (string) $answer['data']['id'] );
	return $link;
}

/**
 * The completed capture in a PayPal order, if any.
 *
 * @param array $order PayPal order.
 * @return array{id: string, cents: int, custom: string}|null
 */
function chkm_paypal_completed_capture( array $order ) {
	if ( 'COMPLETED' !== ( $order['status'] ?? '' ) ) {
		return null;
	}
	foreach ( (array) ( $order['purchase_units'] ?? array() ) as $unit ) {
		foreach ( (array) ( $unit['payments']['captures'] ?? array() ) as $capture ) {
			if ( 'COMPLETED' === ( $capture['status'] ?? '' ) ) {
				return array(
					'id'     => (string) ( $capture['id'] ?? '' ),
					'cents'  => (int) round( (float) ( $capture['amount']['value'] ?? 0 ) * 100 ),
					'custom' => (string) ( $capture['custom_id'] ?? $unit['custom_id'] ?? '' ),
				);
			}
		}
	}
	return null;
}

/**
 * Back from PayPal: take the payment and mark the registration paid.
 *
 * @param object $event    Event row.
 * @param object $reg      Registration row.
 * @param string $order_id Order id (PayPal's "token" in the return link).
 * @return bool
 */
function chkm_paypal_finish( $event, $reg, $order_id ) {
	if ( '' === $order_id || $order_id !== (string) $reg->pay_session ) {
		return false;
	}
	$token = chkm_paypal_token();
	if ( is_wp_error( $token ) ) {
		return false;
	}
	$url    = chkm_paypal_base() . '/v2/checkout/orders/' . rawurlencode( $order_id );
	$answer = chkm_checkout_request( 'POST', $url . '/capture', chkm_paypal_headers( $token ), '{}' );
	if ( is_wp_error( $answer ) ) {
		return false;
	}
	if ( ! in_array( $answer['code'], array( 200, 201 ), true ) ) {
		// Already taken (a reload, or the other tab): read the order instead.
		$answer = chkm_checkout_request( 'GET', $url, chkm_paypal_headers( $token ) );
		if ( is_wp_error( $answer ) || 200 !== $answer['code'] ) {
			return false;
		}
	}
	$capture = chkm_paypal_completed_capture( $answer['data'] );
	if ( ! $capture || ( '' !== $capture['custom'] && $capture['custom'] !== (string) $reg->id ) || $capture['cents'] < chkm_registration_amount_cents( $event, $reg ) ) {
		return false;
	}
	chkm_set_registration_paid( $reg, true, 0, 'paypal', $capture['id'], $capture['cents'] );
	return true;
}

// ---------------------------------------------------------------------------
// Pages

add_action( 'admin_post_chkm_checkout', 'chkm_handle_checkout' );
add_action( 'admin_post_nopriv_chkm_checkout', 'chkm_handle_checkout' );
/**
 * The Pay button: start a checkout and send the person to Stripe or PayPal.
 * The registration's secret token stands in for a sign-in.
 */
function chkm_handle_checkout() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- The registration's secret token is the proof; people who registered as guests have no session.
	$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	$reg   = '' !== $token ? chkm_get_registration_by_token( $token ) : null;
	$event = $reg ? chkm_get_event( $reg->event_id ) : null;
	if ( ! $reg || ! $event ) {
		wp_die( esc_html__( 'This registration link is no longer valid.', 'checkmate-checkin' ), '', array( 'response' => 404 ) );
	}
	$back = chkm_registration_manage_url( $event, $reg );
	if ( 'confirmed' !== $reg->status || chkm_registration_is_paid( $reg ) || ! chkm_event_checkout_online( $event ) || chkm_rate_attempt( 'checkout', 20, HOUR_IN_SECONDS ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	$method = chkm_event_payment_method( $event );
	$to     = 'stripe' === $method ? chkm_stripe_start( $event, $reg ) : chkm_paypal_start( $event, $reg );
	if ( is_wp_error( $to ) ) {
		chkm_log(
			'payment_failed',
			(int) $reg->workspace_id,
			'registration',
			(int) $reg->id,
			array(
				'via'   => $method,
				'code'  => (string) $reg->confirmation_code,
				'error' => $to->get_error_message(),
			)
		);
		wp_safe_redirect( add_query_arg( 'chkm_pay', 'error', $back ) );
		exit;
	}
	wp_redirect( $to ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Stripe's or PayPal's own checkout page, from their API.
	exit;
}

/**
 * On the registration page: finish a payment the person just made, and say
 * how it went.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 * @return array{0: object, 1: string} The registration (fresh) and a state: paid, cancel, error, pending or ''.
 */
function chkm_finish_checkout( $event, $reg ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Return from Stripe or PayPal; checked with them.
	$state = isset( $_GET['chkm_pay'] ) ? sanitize_key( wp_unslash( $_GET['chkm_pay'] ) ) : '';
	if ( 'cancel' === $state || 'error' === $state ) {
		return array( $reg, $state );
	}
	if ( chkm_registration_is_paid( $reg ) ) {
		return array( $reg, '' !== $state ? 'paid' : '' );
	}
	$done = false;
	if ( 'paid-stripe' === $state ) {
		$done = chkm_stripe_finish( $event, $reg, isset( $_GET['chkm_session'] ) ? sanitize_text_field( wp_unslash( $_GET['chkm_session'] ) ) : '' );
	} elseif ( 'paid-paypal' === $state ) {
		$done = chkm_paypal_finish( $event, $reg, isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '' );
	} else {
		return array( $reg, '' );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	return array( chkm_get_registration( $reg->id ), $done ? 'paid' : 'pending' );
}

/**
 * The Pay box for Stripe or PayPal on the registration page.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 * @param string $state From chkm_finish_checkout().
 */
function chkm_render_checkout_box( $event, $reg, $state ) {
	$method = chkm_event_payment_method( $event );
	$cents  = chkm_registration_amount_cents( $event, $reg );
	$people = max( 1, count( chkm_get_registration_people( $reg->id ) ) );
	?>
	<div class="chkm-payment" id="chkm-payment">
		<?php if ( chkm_registration_is_paid( $reg ) ) : ?>
			<p class="chkm-paid" role="status"><?php esc_html_e( 'Payment received. Thank you!', 'checkmate-checkin' ); ?></p>
			<?php if ( (int) $reg->paid_amount > 0 ) : ?>
				<p class="chkm-note"><?php echo esc_html( chkm_format_money( (int) $reg->paid_amount ) ); ?></p>
			<?php endif; ?>
		<?php else : ?>
			<?php if ( 'cancel' === $state ) : ?>
				<p class="chkm-alert" role="status"><?php esc_html_e( 'Payment was not finished. You can try again.', 'checkmate-checkin' ); ?></p>
			<?php elseif ( 'error' === $state ) : ?>
				<p class="chkm-alert" role="status"><?php esc_html_e( 'The payment page could not be opened. Please try again in a few minutes, or ask the organizers.', 'checkmate-checkin' ); ?></p>
			<?php elseif ( 'pending' === $state ) : ?>
				<p class="chkm-alert" role="status"><?php esc_html_e( 'We have not had word of your payment yet. If you paid, it shows here within a few minutes; reload this page.', 'checkmate-checkin' ); ?></p>
			<?php endif; ?>
			<p><strong><?php esc_html_e( 'Payment', 'checkmate-checkin' ); ?></strong></p>
			<p>
				<?php
				echo esc_html(
					$people > 1
						/* translators: 1: total, 2: number of people, 3: price per person */
						? sprintf( __( '%1$s (%2$d × %3$s)', 'checkmate-checkin' ), chkm_format_money( $cents ), $people, chkm_format_money( (int) $event->price_cents ) )
						: chkm_format_money( $cents )
				);
				?>
			</p>
			<?php if ( '' !== (string) ( $event->payment_note ?? '' ) ) : ?>
				<p><?php echo esc_html( $event->payment_note ); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="chkm_checkout">
				<input type="hidden" name="token" value="<?php echo esc_attr( $reg->manage_token ); ?>">
				<button type="submit" class="chkm-button chkm-pay">
					<?php echo 'stripe' === $method ? esc_html__( 'Pay by card', 'checkmate-checkin' ) : esc_html__( 'Pay with PayPal', 'checkmate-checkin' ); ?>
				</button>
			</form>
			<p class="chkm-note"><?php echo 'stripe' === $method ? esc_html__( 'You pay on Stripe\'s secure page, then come back here.', 'checkmate-checkin' ) : esc_html__( 'You pay on PayPal\'s secure page, then come back here.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
	</div>
	<?php
}

// ---------------------------------------------------------------------------
// Settings

/** The Online payments section of CheckMate → Settings. */
function chkm_render_payment_settings() {
	$s = chkm_payment_settings();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag set by our own redirect.
	$saved = ! empty( $_GET['chkm_pay_saved'] );
	?>
	<h2 id="chkm-payments"><?php esc_html_e( 'Online payments', 'checkmate-checkin' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Connect Stripe or PayPal so people pay for paid activities when they register, and their registration is marked paid by itself. Each activity then chooses Stripe, PayPal or a link to any payment page (such as Kindrid). People pay on Stripe\'s or PayPal\'s own page: card numbers never reach this site. Refunds are made in your Stripe or PayPal dashboard.', 'checkmate-checkin' ); ?></p>
	<?php if ( $saved ) : ?>
		<div class="notice notice-success inline"><p><?php esc_html_e( 'Payment settings saved.', 'checkmate-checkin' ); ?></p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-payment-settings">
		<input type="hidden" name="action" value="chkm_payment_settings">
		<?php wp_nonce_field( 'chkm_payment_settings' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="chkm-pay-currency"><?php esc_html_e( 'Currency', 'checkmate-checkin' ); ?></label></th>
				<td><select id="chkm-pay-currency" name="currency">
					<?php foreach ( chkm_payment_currencies() as $code => $label ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $s['currency'], $code ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Stripe', 'checkmate-checkin' ); ?></th>
				<td>
					<p><label for="chkm-stripe-secret"><?php esc_html_e( 'Secret key', 'checkmate-checkin' ); ?></label><br>
					<input type="password" id="chkm-stripe-secret" name="stripe_secret" class="regular-text" autocomplete="new-password" placeholder="<?php echo '' !== $s['stripe_secret'] ? esc_attr__( 'Saved. Type to replace it.', 'checkmate-checkin' ) : 'sk_live_…'; ?>">
					<?php if ( '' !== $s['stripe_secret'] ) : ?>
						<label class="chkm-check"><input type="checkbox" name="forget_stripe_secret" value="1"> <?php esc_html_e( 'Disconnect', 'checkmate-checkin' ); ?></label>
					<?php endif; ?></p>
					<p class="description"><?php esc_html_e( 'In Stripe: Developers → API keys. A restricted key needs write access to Checkout Sessions. Use a test key (sk_test_…) to try it first.', 'checkmate-checkin' ); ?></p>
					<p><label for="chkm-stripe-webhook"><?php esc_html_e( 'Webhook signing secret (recommended)', 'checkmate-checkin' ); ?></label><br>
					<input type="password" id="chkm-stripe-webhook" name="stripe_webhook" class="regular-text" autocomplete="new-password" placeholder="<?php echo '' !== $s['stripe_webhook'] ? esc_attr__( 'Saved. Type to replace it.', 'checkmate-checkin' ) : 'whsec_…'; ?>"></p>
					<p class="description">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: webhook address */
								__( 'So a payment is marked even when someone closes the page before coming back: in Stripe, Developers → Webhooks → Add endpoint, address %s, event checkout.session.completed. Then paste its signing secret here.', 'checkmate-checkin' ),
								chkm_stripe_webhook_url()
							)
						);
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'PayPal', 'checkmate-checkin' ); ?></th>
				<td>
					<p><label for="chkm-paypal-id"><?php esc_html_e( 'Client ID', 'checkmate-checkin' ); ?></label><br>
					<input type="text" id="chkm-paypal-id" name="paypal_id" class="regular-text" value="<?php echo esc_attr( $s['paypal_id'] ); ?>"></p>
					<p><label for="chkm-paypal-secret"><?php esc_html_e( 'Secret', 'checkmate-checkin' ); ?></label><br>
					<input type="password" id="chkm-paypal-secret" name="paypal_secret" class="regular-text" autocomplete="new-password" placeholder="<?php echo '' !== $s['paypal_secret'] ? esc_attr__( 'Saved. Type to replace it.', 'checkmate-checkin' ) : ''; ?>">
					<?php if ( '' !== $s['paypal_secret'] ) : ?>
						<label class="chkm-check"><input type="checkbox" name="forget_paypal_secret" value="1"> <?php esc_html_e( 'Disconnect', 'checkmate-checkin' ); ?></label>
					<?php endif; ?></p>
					<p><label class="chkm-check"><input type="checkbox" name="paypal_sandbox" value="1" <?php checked( $s['paypal_sandbox'] ); ?>> <?php esc_html_e( 'Sandbox (test payments only)', 'checkmate-checkin' ); ?></label></p>
					<p class="description"><?php esc_html_e( 'In the PayPal Developer Dashboard: Apps & Credentials → Create App (a Business account), then copy its Client ID and Secret.', 'checkmate-checkin' ); ?></p>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Save payment settings', 'checkmate-checkin' ) ); ?>
	</form>
	<?php
}

add_action( 'admin_post_chkm_payment_settings', 'chkm_handle_payment_settings' );
/** Save the Online payments section. Site admins only. */
function chkm_handle_payment_settings() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_SETTINGS ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'checkmate-checkin' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'chkm_payment_settings' );
	$input = wp_unslash( $_POST );
	update_option( CHKM_PAYMENT_OPTION, chkm_clean_payment_settings( is_array( $input ) ? $input : array(), chkm_payment_settings() ), false );
	wp_safe_redirect( add_query_arg( 'chkm_pay_saved', '1', admin_url( 'admin.php?page=chkm-settings' ) ) . '#chkm-payments' );
	exit;
}
