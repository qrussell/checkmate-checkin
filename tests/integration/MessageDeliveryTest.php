<?php
/**
 * Staff messages to a family: saved first and sent after the response,
 * Urgent sends app notification, text and email together, delivery badges
 * per channel, and an account whose phones are gone gets an email instead.
 */
final class MessageDeliveryTest extends CHKM_Integration_TestCase {

	/** Push service answers, by endpoint. */
	private $push_answers = array();

	/** Texts "sent". */
	private $texts = array();

	public function set_up() {
		parent::set_up();
		$this->push_answers = array();
		$this->texts        = array();
		add_filter( 'pre_http_request', array( $this, 'fake_push' ), 10, 3 );
		add_filter( 'chkm_can_send_texts', '__return_true' );
		add_filter( 'chkm_send_text', array( $this, 'fake_text' ), 10, 3 );
		add_filter( 'chkm_send_dispatch_mode', array( $this, 'inline' ) );
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'fake_push' ), 10 );
		remove_filter( 'chkm_can_send_texts', '__return_true' );
		remove_filter( 'chkm_send_text', array( $this, 'fake_text' ), 10 );
		remove_filter( 'chkm_send_dispatch_mode', array( $this, 'inline' ) );
		parent::tear_down();
	}

	public function fake_push( $pre, $args, $url ) {
		if ( ! isset( $this->push_answers[ $url ] ) ) {
			return $pre;
		}
		$code = $this->push_answers[ $url ];
		return array(
			'headers'  => array(),
			'body'     => 410 === $code ? '{"reason":"Unregistered"}' : '',
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	public function inline() {
		return 'inline';
	}

	public function fake_text( $sent, $to, $body ) {
		$this->texts[] = array( $to, $body );
		return true;
	}

	/**
	 * Give a user one phone with notifications on.
	 *
	 * @param int $user_id User id.
	 * @param int $answer  What the push service answers for it.
	 * @return string Endpoint.
	 */
	private function add_phone( $user_id, $answer ) {
		$key   = chkm_push_new_key();
		$point = chkm_push_key_point( $key );
		$url   = 'https://web.push.apple.com/Q' . wp_generate_password( 20, false );
		$this->assertIsString( chkm_push_subscribe( $user_id, $url, chkm_b64url_encode( $point ), chkm_b64url_encode( random_bytes( 16 ) ), 'iPhone' ) );
		$this->push_answers[ $url ] = $answer;
		return $url;
	}

	private function family_conversation() {
		$ws     = $this->make_workspace( array( 'checkin', 'secure_pickup', 'rooms', 'messaging' ) );
		$parent = self::factory()->user->create( array( 'user_email' => 'maria@example.org' ) );
		$family = $this->make_household( array( 'Leo' ), $parent );
		chkm_update_household( $family['id'], array( 'phone' => '+15555550100' ) );
		$conversation = chkm_family_conversation( $ws, array( 'household_id' => $family['id'] ) );
		$this->assertNotEmpty( $conversation, 'conversation made' );
		return array( $conversation, $parent );
	}

	public function test_send_returns_before_sending_then_fills_in_delivery() {
		list( $conversation, $parent ) = $this->family_conversation();
		$this->add_phone( $parent, 201 );

		$result = chkm_conversation_send_to_family( $conversation, 'Leo needs you in the Nursery.', null, array( 'async' => true ) );
		$this->assertTrue( $result['queued'] );
		$this->assertSame( array(), $this->texts );
		$this->assertSame( array(), $this->sent_mail() );
		$this->assertTrue( chkm_get_message_delivery( $result['message_id'] )['pending'] );

		chkm_send_jobs_at_shutdown();
		$delivery = chkm_get_message_delivery( $result['message_id'] );
		$this->assertArrayNotHasKey( 'pending', $delivery );
		$this->assertSame( 'sent', $delivery['push'] );
		$this->assertSame( 'skipped', $delivery['text'] );
		$this->assertFalse( chkm_run_send_job( $result['message_id'] ), 'never sent twice (cron after shutdown)' );
	}

	public function test_urgent_sends_push_text_and_email_together() {
		list( $conversation, $parent ) = $this->family_conversation();
		$this->add_phone( $parent, 201 );

		$result = chkm_conversation_send_to_family( $conversation, 'Leo is sick, please come.', null, array( 'urgent' => true ) );
		$this->assertSame( 1, $result['push'] );
		$this->assertCount( 1, $this->texts );
		$this->assertTrue( $result['email'] );
		$delivery = chkm_get_message_delivery( $result['message_id'] );
		$this->assertTrue( $delivery['urgent'] );
		$this->assertSame( array( 'sent', 'sent', 'sent' ), array( $delivery['push'], $delivery['text'], $delivery['email'] ) );
		$last = chkm_conversation_last_message( chkm_get_conversation( (int) $conversation->id ), 'staff' );
		$this->assertSame( 'urgent', $last->kind );
	}

	public function test_an_account_whose_phone_is_gone_gets_an_email() {
		$android = self::factory()->user->create( array( 'user_email' => 'dad@example.org' ) );
		$iphone  = self::factory()->user->create( array( 'user_email' => 'mom@example.org' ) );
		$this->add_phone( $android, 201 );
		$this->add_phone( $iphone, 410 );

		$result = chkm_send_message(
			array(
				'user_ids' => array( $android, $iphone ),
				'email'    => 'family@example.org',
			),
			array(
				'subject' => 'Message from Kids',
				'short'   => 'Leo is ready.',
			)
		);
		$this->assertSame( 1, $result['push'] );
		$this->assertFalse( $result['email'], 'the family email is not needed: a phone took it' );
		$this->assertSame( 1, $result['fallback'] );
		$mail = $this->sent_mail();
		$this->assertCount( 1, $mail );
		$this->assertSame( 'mom@example.org', $mail[0]['to'][0][0] );
		$this->assertSame( array(), chkm_push_devices( $iphone ), 'the gone phone is forgotten' );
	}

	public function test_a_job_that_never_finished_shows_not_confirmed() {
		list( $conversation ) = $this->family_conversation();
		$result               = chkm_conversation_send_to_family( $conversation, 'Hello', null, array( 'async' => true ) );
		// The worker claimed it and stopped.
		delete_option( CHKM_SEND_JOB_PREFIX . $result['message_id'] );
		chkm_check_send_job( $result['message_id'] );
		$this->assertTrue( chkm_get_message_delivery( $result['message_id'] )['stalled'] );
	}

	public function test_loopback_signature_is_tied_to_the_ids() {
		$this->assertTrue( hash_equals( chkm_send_jobs_signature( '4,5' ), chkm_send_jobs_signature( '4,5' ) ) );
		$this->assertNotSame( chkm_send_jobs_signature( '4,5' ), chkm_send_jobs_signature( '4,6' ) );
	}
}
