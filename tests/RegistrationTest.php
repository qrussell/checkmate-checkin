<?php
use PHPUnit\Framework\TestCase;

final class RegistrationTest extends TestCase {

	public function test_questions_are_parsed_from_text() {
		$fields = chkm_parse_form_fields( "T-shirt size | select | required | S, M, L, M\n# a comment\n\nAllergies | textarea\nPhoto permission | checkbox\nT-shirt size\nFavorite color | nonsense | yes\nEmpty choices | select" );
		$this->assertCount( 6, $fields );
		$this->assertSame(
			[
				'key'      => 't_shirt_size',
				'label'    => 'T-shirt size',
				'type'     => 'select',
				'required' => true,
				'each'     => false,
				'options'  => [ 'S', 'M', 'L' ],
			],
			$fields[0]
		);
		$this->assertSame( 'textarea', $fields[1]['type'] );
		$this->assertFalse( $fields[1]['required'] );
		$this->assertSame( 'checkbox', $fields[2]['type'] );
		$this->assertSame( 't_shirt_size_2', $fields[3]['key'], 'Repeated labels get unique keys' );
		$this->assertSame( 'text', $fields[4]['type'] );
		$this->assertTrue( $fields[4]['required'] );
		$this->assertSame( 'text', $fields[5]['type'], 'A select without choices becomes text' );
	}

	public function test_select_without_choices_becomes_text() {
		$fields = chkm_parse_form_fields( 'Empty choices | select' );
		$this->assertSame( 'text', $fields[0]['type'] );
	}

	public function test_questions_round_trip_through_text() {
		$text = "T-shirt size | select | required | S, M, L\nAllergies | textarea\nNickname\nAge | number | required";
		$this->assertSame( $text, chkm_form_fields_to_text( chkm_parse_form_fields( $text ) ) );
	}

	public function test_answers_are_validated() {
		$fields = chkm_parse_form_fields( "Size | select | required | S, M\nNotes | textarea\nOK to photograph | checkbox\nParent email | email\nAge | number\nCell | phone" );
		list( $answers, $errors ) = chkm_validate_answers(
			$fields,
			[
				'size'             => 'XL',
				'notes'            => ' <b>Peanuts</b> ',
				'ok_to_photograph' => '1',
				'parent_email'     => 'nope',
				'age'              => 'ten',
				'cell'             => '12',
			]
		);
		$this->assertSame( '', $answers['size'] );
		$this->assertSame( 'Peanuts', $answers['notes'] );
		$this->assertSame( 'Yes', $answers['ok_to_photograph'] );
		$this->assertSame( [ 'size', 'parent_email', 'age', 'cell' ], array_keys( $errors ) );

		list( $answers, $errors ) = chkm_validate_answers( $fields, [ 'size' => 'M', 'parent_email' => 'a@b.org', 'age' => '7' ] );
		$this->assertSame( [], $errors );
		$this->assertSame( 'M', $answers['size'] );
		$this->assertSame( '', $answers['ok_to_photograph'] );
	}

	public function test_capacity_decides_confirmed_waitlisted_or_full() {
		$this->assertSame( 'confirmed', chkm_registration_decision( null, 500, 3, false ) );
		$this->assertSame( 'confirmed', chkm_registration_decision( 10, 7, 3, false ) );
		$this->assertSame( 'waitlisted', chkm_registration_decision( 10, 8, 3, true ) );
		$this->assertSame( 'full', chkm_registration_decision( 10, 8, 3, false ) );
		$this->assertSame( 'full', chkm_registration_decision( 10, 10, 1, false ) );
	}

	public function test_registration_window() {
		$event = (object) [
			'registration_enabled'   => 1,
			'status'                 => 'open',
			'registration_opens_at'  => '2027-01-01 00:00:00',
			'registration_closes_at' => null,
			'starts_at'              => '2027-01-09 15:00:00',
			'ends_at'                => '2027-01-09 18:00:00',
		];
		$this->assertSame( 'not_yet', chkm_registration_state( $event, '2026-12-31 23:59:59' ) );
		$this->assertSame( 'open', chkm_registration_state( $event, '2027-01-05 12:00:00' ) );
		$this->assertSame( 'open', chkm_registration_state( $event, '2027-01-09 16:00:00' ), 'Open until the event ends' );
		$this->assertSame( 'closed', chkm_registration_state( $event, '2027-01-09 18:00:00' ) );

		$event->registration_closes_at = '2027-01-08 12:00:00';
		$this->assertSame( 'closed', chkm_registration_state( $event, '2027-01-08 12:00:00' ) );

		$event->ends_at                = null;
		$event->registration_closes_at = null;
		$this->assertSame( 'closed', chkm_registration_state( $event, '2027-01-09 15:00:00' ), 'Without an end, closes at the start' );

		$event->status = 'closed';
		$this->assertSame( 'closed', chkm_registration_state( $event, '2027-01-05 12:00:00' ) );
		$event->status = 'draft';
		$this->assertSame( 'off', chkm_registration_state( $event, '2027-01-05 12:00:00' ) );
		$event->status               = 'open';
		$event->registration_enabled = 0;
		$this->assertSame( 'off', chkm_registration_state( $event, '2027-01-05 12:00:00' ) );
	}

	public function test_registration_input_is_cleaned() {
		$fields = chkm_parse_form_fields( 'Size | select | required | S, M' );
		$input  = chkm_registration_input(
			[
				'contact_name'   => ' Pat <i>Lee</i> ',
				'email'          => 'pat@example.org',
				'phone'          => '(555) 123-4567',
				'contact_method' => 'phone',
				'people'         => [
					[
						'first_name' => 'Ava',
						'last_name'  => 'Lee',
					],
					[
						'first_name' => '',
						'last_name'  => '',
					],
					'junk',
				],
				'members'        => [ '4', '4', 'x', '9' ],
				'answers'        => [ 'size' => 'M' ],
			],
			$fields
		);
		$this->assertSame( [], $input['errors'] );
		$this->assertSame( 'Pat Lee', $input['contact']['contact_name'] );
		$this->assertSame( '5551234567', $input['contact']['phone'] );
		$this->assertSame( 'phone', $input['contact']['contact_method'] );
		$this->assertSame(
			[
				[
					'first_name' => 'Ava',
					'last_name'  => 'Lee',
				],
			],
			$input['people']
		);
		$this->assertSame( [ 4, 9 ], $input['member_ids'] );
		$this->assertSame( [ 'size' => 'M' ], $input['answers'] );
	}

	public function test_questions_for_each_person_are_parsed() {
		$text   = "Size | select | required, each person | S, M\nAllergies | text | optional, each person\nChurch | text | required";
		$fields = chkm_parse_form_fields( $text );
		$this->assertSame( [ true, true, false ], array_column( $fields, 'each' ) );
		$this->assertSame( [ true, false, true ], array_column( $fields, 'required' ) );
		$this->assertSame( $text, chkm_form_fields_to_text( $fields ) );
		$this->assertTrue( chkm_parse_form_fields( 'Size | text | each child' )[0]['each'] );
		$this->assertFalse( chkm_parse_form_fields( 'Size | text | each child' )[0]['required'] );
	}

	public function test_each_person_answers_for_themselves() {
		$fields = chkm_parse_form_fields( "Size | select | required, each person | S, M\nChurch" );
		$post   = [
			'contact_name'   => 'Pat Lee',
			'email'          => 'pat@example.org',
			'people'         => [
				2 => [ 'first_name' => 'Ava', 'last_name' => 'Lee', 'answers' => [ 'size' => 'M' ] ],
				5 => [ 'first_name' => '', 'last_name' => '', 'answers' => [ 'size' => '' ] ],
				7 => [ 'first_name' => 'Ben', 'last_name' => 'Lee' ],
			],
			'members'        => [ '4', '9' ],
			'member_answers' => [ 4 => [ 'size' => 'S' ], 9 => [ 'size' => 'XXL' ], 12 => [ 'size' => 'M' ] ],
			'answers'        => [ 'church' => 'First', 'size' => 'M' ],
		];
		$input  = chkm_registration_input( $post, $fields );
		$this->assertSame( [ 'p2_size', 'm9_size' ], array_keys( $input['errors'] ) );
		$this->assertSame( [ 'size' => 'M' ], $input['people'][0]['answers'] );
		$this->assertSame( [ 4 => [ 'size' => 'S' ], 9 => [ 'size' => '' ] ], $input['member_answers'] );
		$this->assertSame( [ 'church' => 'First' ], $input['answers'] );

		// An answer without a name is asked about, not dropped.
		$input = chkm_registration_input( [ 'people' => [ [ 'answers' => [ 'size' => 'S' ] ] ] ] + $post, $fields );
		$this->assertArrayHasKey( 'people', $input['errors'] );
	}

	public function test_answers_are_shown_per_person_or_once() {
		$ann = (object) [ 'first_name' => 'Ann', 'answers' => '{"size":"S"}' ];
		$ben = (object) [ 'first_name' => 'Ben', 'answers' => '{"size":"M"}' ];
		$reg = (object) [ 'answers' => '{"church":"First"}', 'people' => [ $ann, $ben ] ];
		$this->assertSame( [ 'Ann: S', 'Ben: M' ], chkm_registration_answer_lines( $reg, 'size' ) );
		$this->assertSame( [ 'First' ], chkm_registration_answer_lines( $reg, 'church' ) );
		$this->assertSame( [], chkm_registration_answer_lines( $reg, 'nope' ) );
		$this->assertSame( 'First', chkm_registration_person_answer( $reg, $ben, 'church' ) );
		$reg->people = [ $ann ];
		$this->assertSame( [ 'S' ], chkm_registration_answer_lines( $reg, 'size' ) );

		// Signed up before the question was asked of each person.
		$old = (object) [ 'answers' => '{"size":"M"}', 'people' => [ (object) [ 'first_name' => 'Ann' ], (object) [ 'first_name' => 'Ben' ] ] ];
		$this->assertSame( [ 'M' ], chkm_registration_answer_lines( $old, 'size' ) );
	}

	public function test_registration_input_errors() {
		$fields = chkm_parse_form_fields( 'Size | select | required | S, M' );
		$input  = chkm_registration_input(
			[
				'contact_method' => 'email',
				'people'         => [ [ 'last_name' => 'Lee' ] ],
			],
			$fields
		);
		$this->assertSame( [ 'contact_name', 'email', 'people', 'q_size' ], array_keys( $input['errors'] ) );

		$input = chkm_registration_input(
			[
				'contact_name'   => 'Pat',
				'contact_method' => 'phone',
			],
			[]
		);
		$this->assertArrayHasKey( 'phone', $input['errors'], 'Text confirmation needs a phone number' );
		$this->assertSame( 'Add at least one person to register.', $input['errors']['people'] );

		$many = [];
		for ( $i = 0; $i <= CHKM_MAX_PEOPLE_PER_REGISTRATION; $i++ ) {
			$many[] = [ 'first_name' => 'P' . $i ];
		}
		$input = chkm_registration_input(
			[
				'contact_name' => 'Pat',
				'email'        => 'pat@example.org',
				'people'       => $many,
			],
			[]
		);
		$this->assertArrayHasKey( 'people', $input['errors'] );
	}

	public function test_messages() {
		$vars = [
			'org'        => 'Grace Fellowship',
			'event'      => 'Winter Camp',
			'when'       => 'January 9, 2027 9:00 am',
			'location'   => 'Hall',
			'code'       => 'AX8CJR',
			'people'     => [ 'Ava Lee' ],
			'manage_url' => 'https://example.org/m',
			'extra'      => 'Bring water.',
		];
		$mail = chkm_registration_message( 'confirmed', $vars );
		$this->assertSame( "You're registered for Winter Camp", $mail['subject'] );
		foreach ( [ 'AX8CJR', 'Hall', '- Ava Lee', 'Bring water.', 'https://example.org/m', 'Grace Fellowship' ] as $part ) {
			$this->assertStringContainsString( $part, $mail['body'] );
		}
		$text = chkm_registration_message( 'waitlisted', $vars, true );
		$this->assertStringStartsWith( "Grace Fellowship: You're on the waitlist for Winter Camp.", $text['body'] );
		$this->assertStringNotContainsString( 'Bring water.', $text['body'] );

		$cancel = chkm_registration_message( 'cancelled', $vars );
		$this->assertStringNotContainsString( 'AX8CJR', $cancel['body'] );
		$this->assertStringNotContainsString( 'https://example.org/m', $cancel['body'] );
	}

	public function test_phone_numbers_for_texts() {
		$this->assertSame( '+15551234567', chkm_e164( '(555) 123-4567' ) );
		$this->assertSame( '+15551234567', chkm_e164( '1 555 123 4567' ) );
		$this->assertSame( '+447911123456', chkm_e164( '+44 7911 123456' ) );
		$this->assertSame( '', chkm_e164( '12' ) );
	}
}
