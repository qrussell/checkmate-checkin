<?php
/**
 * Event registration: people sign up ahead of an event from their phones.
 *
 * - An event takes registrations when registration is turned on, the event is
 *   not a draft or closed, and the time is inside its registration window.
 * - Each registration signs up one or more people. People count against the
 *   event's capacity; when it is full, new registrations go on the waitlist
 *   (or are turned away if the event has no waitlist). Cancelling a confirmed
 *   registration moves waitlisted ones up, oldest first, while they fit.
 * - An event can ask extra questions (its form fields), answered once per
 *   registration.
 * - Each registration has a confirmation code to show at the door and a
 *   secret manage link to see or cancel it.
 *
 * The functions down to chkm_registration_input() hold no WordPress state, so
 * they can be unit tested.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Most people one registration can sign up. */
define( 'CHKM_MAX_PEOPLE_PER_REGISTRATION', 12 );

/** Types of question an event's form can ask. */
function chkm_form_field_types() {
	return array( 'text', 'textarea', 'email', 'phone', 'number', 'select', 'checkbox' );
}

/** Values allowed in registrations.status. */
function chkm_registration_statuses() {
	return array( 'confirmed', 'waitlisted', 'cancelled' );
}

/**
 * Read an event's questions from the text a coordinator types: one question
 * per line, "Label | type | required | Option A, Option B". Only the label is
 * needed; the type defaults to text. Lines starting with # are skipped.
 * "each person" with (or instead of) required asks the question once for
 * every person on the registration, not once for the whole registration.
 *
 * Examples:
 *   T-shirt size | select | required | S, M, L, XL
 *   Allergies or medical notes | textarea
 *   Photo permission | checkbox
 *   Shoe size | number | required, each person
 *
 * @param string $text Typed definition.
 * @return array<int, array{key: string, label: string, type: string, required: bool, each: bool, options: string[]}>
 */
function chkm_parse_form_fields( $text ) {
	$fields = array();
	$keys   = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
		$line = trim( $line );
		if ( '' === $line || '#' === $line[0] ) {
			continue;
		}
		$parts = array_map( 'trim', explode( '|', $line ) );
		$label = trim( wp_strip_all_tags( $parts[0] ) );
		if ( '' === $label ) {
			continue;
		}
		$type     = strtolower( $parts[1] ?? '' );
		$type     = in_array( $type, chkm_form_field_types(), true ) ? $type : 'text';
		$rules    = array_map( 'trim', explode( ',', strtolower( $parts[2] ?? '' ) ) );
		$required = (bool) array_intersect( $rules, array( 'required', 'yes', 'true', '1', '*' ) );
		$each     = (bool) array_intersect( $rules, array( 'each person', 'each child', 'each' ) );
		$options  = array();
		if ( 'select' === $type && isset( $parts[3] ) ) {
			foreach ( explode( ',', $parts[3] ) as $option ) {
				$option = trim( wp_strip_all_tags( $option ) );
				if ( '' !== $option && ! in_array( $option, $options, true ) ) {
					$options[] = $option;
				}
			}
		}
		if ( 'select' === $type && ! $options ) {
			$type = 'text';
		}
		$base = trim( (string) preg_replace( '/[^a-z0-9]+/', '_', strtolower( $label ) ), '_' );
		$base = '' !== $base ? substr( $base, 0, 40 ) : 'field';
		$key  = $base;
		$n    = 2;
		while ( in_array( $key, $keys, true ) ) {
			$key = $base . '_' . $n;
			++$n;
		}
		$keys[]   = $key;
		$fields[] = array(
			'key'      => $key,
			'label'    => mb_substr( $label, 0, 150 ),
			'type'     => $type,
			'required' => $required,
			'each'     => $each,
			'options'  => $options,
		);
		if ( count( $fields ) >= 30 ) {
			break;
		}
	}
	return $fields;
}

/**
 * An event's questions as the text chkm_parse_form_fields() reads, for editing.
 *
 * @param array $fields Parsed fields.
 * @return string
 */
function chkm_form_fields_to_text( array $fields ) {
	$lines = array();
	foreach ( $fields as $field ) {
		$parts = array( $field['label'] );
		$each  = ! empty( $field['each'] );
		if ( 'text' !== $field['type'] || $field['required'] || $each || $field['options'] ) {
			$parts[] = $field['type'];
		}
		if ( $field['required'] || $each || $field['options'] ) {
			$parts[] = ( $field['required'] ? 'required' : 'optional' ) . ( $each ? ', each person' : '' );
		}
		if ( $field['options'] ) {
			$parts[] = implode( ', ', $field['options'] );
		}
		$lines[] = implode( ' | ', $parts );
	}
	return implode( "\n", $lines );
}

/**
 * An event's questions, from its form_fields column.
 *
 * @param object $event Event row.
 * @return array
 */
function chkm_event_form_fields( $event ) {
	$fields = json_decode( (string) ( $event->form_fields ?? '' ), true );
	return is_array( $fields ) ? $fields : array();
}

/**
 * An event's questions split by who they are for.
 *
 * @param array $fields Parsed fields.
 * @return array{0: array, 1: array} Asked once per registration, and once for each person.
 */
function chkm_split_form_fields( array $fields ) {
	$once = array();
	$each = array();
	foreach ( $fields as $field ) {
		if ( ! empty( $field['each'] ) ) {
			$each[] = $field;
		} else {
			$once[] = $field;
		}
	}
	return array( $once, $each );
}

/**
 * A registered person's answer to a question: their own, or else the one
 * given for the whole registration (also when the question was changed from
 * one to the other after people signed up).
 *
 * @param object $reg    Registration row.
 * @param object $person Its registration_people row.
 * @param string $key    Question key.
 * @return string
 */
function chkm_registration_person_answer( $reg, $person, $key ) {
	foreach ( array( $person, $reg ) as $row ) {
		$answers = json_decode( (string) ( $row->answers ?? '' ), true );
		if ( ! is_array( $answers ) || ! isset( $answers[ $key ] ) || ! is_scalar( $answers[ $key ] ) ) {
			continue;
		}
		$value = is_bool( $answers[ $key ] ) ? ( $answers[ $key ] ? __( 'Yes', 'checkmate-checkin' ) : '' ) : (string) $answers[ $key ];
		if ( '' !== $value ) {
			return $value;
		}
	}
	return '';
}

/**
 * The answers to a question as lines to show for a registration: one line for
 * the whole registration, or "Name: answer" for each person who gave one.
 *
 * @param object $reg Registration row, with people.
 * @param string $key Question key.
 * @return string[]
 */
function chkm_registration_answer_lines( $reg, $key ) {
	$people = (array) ( $reg->people ?? array() );
	$own    = false;
	foreach ( $people as $person ) {
		$answers = json_decode( (string) ( $person->answers ?? '' ), true );
		$own     = $own || ( is_array( $answers ) && isset( $answers[ $key ] ) );
	}
	$lines = array();
	if ( ! $own || 1 === count( $people ) ) {
		$lines[] = chkm_registration_person_answer( $reg, $people ? reset( $people ) : (object) array(), $key );
	} else {
		foreach ( $people as $person ) {
			$value = chkm_registration_person_answer( $reg, $person, $key );
			if ( '' !== $value ) {
				$lines[] = $person->first_name . ': ' . $value;
			}
		}
	}
	return array_values( array_filter( $lines, 'strlen' ) );
}

/**
 * Check answers to an event's questions.
 *
 * @param array $fields Parsed fields.
 * @param array $input  Submitted answers, by field key (unslashed).
 * @return array{0: array<string, string>, 1: array<string, string>} Clean answers by key, and errors by key.
 */
function chkm_validate_answers( array $fields, array $input ) {
	$answers = array();
	$errors  = array();
	foreach ( $fields as $field ) {
		$key = $field['key'];
		$raw = $input[ $key ] ?? '';
		$raw = is_scalar( $raw ) ? (string) $raw : '';
		switch ( $field['type'] ) {
			case 'checkbox':
				$value = '' !== $raw ? __( 'Yes', 'checkmate-checkin' ) : '';
				break;
			case 'textarea':
				$value = trim( wp_strip_all_tags( $raw ) );
				$value = mb_substr( $value, 0, 2000 );
				break;
			case 'select':
				$value = in_array( $raw, $field['options'], true ) ? $raw : '';
				break;
			case 'email':
				$value = trim( $raw );
				if ( '' !== $value && ! is_email( $value ) ) {
					/* translators: %s: question */
					$errors[ $key ] = sprintf( __( '%s: enter a valid email address.', 'checkmate-checkin' ), $field['label'] );
					$value          = '';
				}
				break;
			case 'phone':
				$value = chkm_normalize_phone( $raw );
				if ( '' !== trim( $raw ) && '' === $value ) {
					/* translators: %s: question */
					$errors[ $key ] = sprintf( __( '%s: enter a valid phone number.', 'checkmate-checkin' ), $field['label'] );
				}
				break;
			case 'number':
				$value = trim( $raw );
				if ( '' !== $value && ! is_numeric( $value ) ) {
					/* translators: %s: question */
					$errors[ $key ] = sprintf( __( '%s: enter a number.', 'checkmate-checkin' ), $field['label'] );
					$value          = '';
				}
				break;
			default:
				$value = mb_substr( trim( wp_strip_all_tags( $raw ) ), 0, 250 );
		}
		if ( $field['required'] && '' === $value && ! isset( $errors[ $key ] ) ) {
			/* translators: %s: question */
			$errors[ $key ] = sprintf( __( '%s is required.', 'checkmate-checkin' ), $field['label'] );
		}
		$answers[ $key ] = $value;
	}
	return array( $answers, $errors );
}

/**
 * Whether new registrations would be confirmed, waitlisted, or turned away.
 *
 * @param int|null $capacity  Event capacity, or null for no limit.
 * @param int      $taken     People already confirmed.
 * @param int      $requested People in the new registration.
 * @param bool     $waitlist  Whether the event has a waitlist.
 * @return string confirmed, waitlisted or full.
 */
function chkm_registration_decision( $capacity, $taken, $requested, $waitlist ) {
	if ( null === $capacity || (int) $capacity <= 0 || (int) $taken + (int) $requested <= (int) $capacity ) {
		return 'confirmed';
	}
	return $waitlist ? 'waitlisted' : 'full';
}

/**
 * Whether an event takes registrations at a moment.
 *
 * @param object $event   Event row.
 * @param string $now_utc UTC "Y-m-d H:i:s".
 * @return string off (registration not turned on, or draft event), not_yet, open, or closed.
 */
function chkm_registration_state( $event, $now_utc ) {
	if ( empty( $event->registration_enabled ) || 'draft' === $event->status ) {
		return 'off';
	}
	if ( 'closed' === $event->status ) {
		return 'closed';
	}
	if ( ! empty( $event->registration_opens_at ) && $now_utc < $event->registration_opens_at ) {
		return 'not_yet';
	}
	$closes = ! empty( $event->registration_closes_at ) ? $event->registration_closes_at : ( $event->ends_at ?? ( $event->starts_at ?? null ) );
	if ( ! empty( $closes ) && $now_utc >= $closes ) {
		return 'closed';
	}
	return 'open';
}

/**
 * Check a registration form: contact details and the people being signed up.
 * Members chosen from the signed-in person's household arrive as member ids;
 * the caller checks they belong to that household.
 *
 * @param array $post   Submitted form (unslashed): contact_name, email, phone,
 *                      contact_method, people[] (first_name, last_name, answers[]), members[],
 *                      member_answers[] (by member id), answers[].
 * @param array $fields The event's parsed questions.
 * @return array{contact: array, people: array, member_ids: int[], member_answers: array, answers: array, errors: string[]}
 *         Errors are keyed by form field; errors for questions are keyed "q_<key>",
 *         or "p<row>_<key>" and "m<member id>_<key>" for those asked of each person.
 *         People carry their own answers when the event asks each person something.
 */
function chkm_registration_input( array $post, array $fields ) {
	$errors = array();
	$name   = mb_substr( trim( wp_strip_all_tags( (string) ( $post['contact_name'] ?? '' ) ) ), 0, 191 );
	$email  = trim( (string) ( $post['email'] ?? '' ) );
	$phone  = chkm_normalize_phone( $post['phone'] ?? '' );
	$method = in_array( $post['contact_method'] ?? '', chkm_contact_methods(), true ) ? $post['contact_method'] : 'email';
	if ( '' === $name ) {
		$errors['contact_name'] = __( 'Enter your name.', 'checkmate-checkin' );
	}
	if ( '' !== $email && ! is_email( $email ) ) {
		$errors['email'] = __( 'Enter a valid email address.', 'checkmate-checkin' );
		$email           = '';
	}
	if ( '' !== trim( (string) ( $post['phone'] ?? '' ) ) && '' === $phone ) {
		$errors['phone'] = __( 'Enter a valid phone number.', 'checkmate-checkin' );
	}
	if ( 'email' === $method && '' === $email && ! isset( $errors['email'] ) ) {
		$errors['email'] = __( 'Enter an email address for your confirmation.', 'checkmate-checkin' );
	}
	if ( 'phone' === $method && '' === $phone && ! isset( $errors['phone'] ) ) {
		$errors['phone'] = __( 'Enter a mobile number for your confirmation.', 'checkmate-checkin' );
	}

	list( $once, $each ) = chkm_split_form_fields( $fields );

	$people = array();
	$rows   = isset( $post['people'] ) && is_array( $post['people'] ) ? array_values( $post['people'] ) : array();
	foreach ( $rows as $i => $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$first = mb_substr( trim( wp_strip_all_tags( (string) ( $row['first_name'] ?? '' ) ) ), 0, 100 );
		$last  = mb_substr( trim( wp_strip_all_tags( (string) ( $row['last_name'] ?? '' ) ) ), 0, 100 );
		$given = isset( $row['answers'] ) && is_array( $row['answers'] ) ? $row['answers'] : array();
		if ( '' === $first && '' === $last && ( ! $each || ! array_filter( $given ) ) ) {
			continue;
		}
		if ( '' === $first ) {
			$errors['people'] = __( 'Enter a first name for each person.', 'checkmate-checkin' );
			continue;
		}
		$person = array(
			'first_name' => $first,
			'last_name'  => $last,
		);
		if ( $each ) {
			list( $person['answers'], $wrong ) = chkm_validate_answers( $each, $given );
			$errors                           += chkm_prefix_keys( $wrong, 'p' . $i . '_' );
		}
		$people[] = $person;
	}

	$member_ids = array();
	if ( isset( $post['members'] ) && is_array( $post['members'] ) ) {
		$member_ids = array_values( array_unique( array_filter( array_map( 'absint', $post['members'] ) ) ) );
	}
	$member_answers = array();
	if ( $each ) {
		foreach ( $member_ids as $id ) {
			$given                                = $post['member_answers'][ $id ] ?? array();
			list( $member_answers[ $id ], $wrong ) = chkm_validate_answers( $each, is_array( $given ) ? $given : array() );
			$errors                              += chkm_prefix_keys( $wrong, 'm' . $id . '_' );
		}
	}

	$total = count( $people ) + count( $member_ids );
	if ( 0 === $total && ! isset( $errors['people'] ) ) {
		$errors['people'] = __( 'Add at least one person to register.', 'checkmate-checkin' );
	}
	if ( $total > CHKM_MAX_PEOPLE_PER_REGISTRATION ) {
		/* translators: %d: number of people */
		$errors['people'] = sprintf( __( 'One registration can sign up at most %d people.', 'checkmate-checkin' ), CHKM_MAX_PEOPLE_PER_REGISTRATION );
	}

	list( $answers, $answer_errors ) = chkm_validate_answers( $once, isset( $post['answers'] ) && is_array( $post['answers'] ) ? $post['answers'] : array() );

	return array(
		'contact'        => array(
			'contact_name'   => $name,
			'email'          => $email,
			'phone'          => $phone,
			'contact_method' => $method,
		),
		'people'         => $people,
		'member_ids'     => $member_ids,
		'member_answers' => $member_answers,
		'answers'        => $answers,
		'errors'         => array_merge( $errors, chkm_prefix_keys( $answer_errors, 'q_' ) ),
	);
}

/**
 * An array with a prefix added to each key.
 *
 * @param array  $items  Array.
 * @param string $prefix Prefix.
 * @return array
 */
function chkm_prefix_keys( array $items, $prefix ) {
	$out = array();
	foreach ( $items as $key => $value ) {
		$out[ $prefix . $key ] = $value;
	}
	return $out;
}

// ---------------------------------------------------------------------------
// Database
// ---------------------------------------------------------------------------

/**
 * People confirmed for an event.
 *
 * @param int $event_id Event id.
 * @return int
 */
function chkm_count_confirmed_people( $event_id ) {
	global $wpdb;
	$regs   = chkm_table( 'registrations' );
	$people = chkm_table( 'registration_people' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$people} p INNER JOIN {$regs} r ON r.id = p.registration_id WHERE r.event_id = %d AND r.status = 'confirmed'", absint( $event_id ) ) );
}

/**
 * Run a callback while holding a per-event database lock, so two people
 * registering at once can't both take the last place.
 *
 * @param int      $event_id Event id.
 * @param callable $callback       Work to do.
 * @return mixed What $fn returns.
 */
function chkm_with_event_lock( $event_id, callable $callback ) {
	global $wpdb;
	$name = $wpdb->prefix . 'chkm_event_' . absint( $event_id );
	$got  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $name ) );
	try {
		return $callback();
	} finally {
		if ( $got ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}
}

/**
 * Store a registration and its people, confirmed or waitlisted depending on
 * space left.
 *
 * @param object $event Event row.
 * @param array  $data  contact (from chkm_registration_input()), people (each
 *                      first_name, last_name, optional member_id, member_type, answers),
 *                      answers, optional user_id and household_id.
 * @return array{status: string, id?: int}|false status full when the event has no
 *                      room and no waitlist; false on a database error.
 */
function chkm_create_registration( $event, array $data ) {
	global $wpdb;
	return chkm_with_event_lock(
		$event->id,
		function () use ( $wpdb, $event, $data ) {
			$people   = $data['people'];
			$capacity = null !== $event->capacity ? (int) $event->capacity : null;
			$status   = chkm_registration_decision( $capacity, chkm_count_confirmed_people( $event->id ), count( $people ), ! empty( $event->waitlist_enabled ) );
			if ( 'full' === $status ) {
				return array( 'status' => 'full' );
			}
			$now = current_time( 'mysql', true );
			$ok  = $wpdb->insert(
				chkm_table( 'registrations' ),
				array(
					'event_id'          => (int) $event->id,
					'workspace_id'      => (int) ( $event->workspace_id ?? 0 ),
					'user_id'           => ! empty( $data['user_id'] ) ? absint( $data['user_id'] ) : null,
					'household_id'      => ! empty( $data['household_id'] ) ? absint( $data['household_id'] ) : null,
					'contact_name'      => $data['contact']['contact_name'],
					'email'             => $data['contact']['email'],
					'phone'             => $data['contact']['phone'],
					'contact_method'    => $data['contact']['contact_method'],
					'status'            => $status,
					'confirmation_code' => chkm_generate_confirmation_code(),
					'manage_token'      => chkm_generate_secret_key(),
					'answers'           => wp_json_encode( (object) $data['answers'] ),
					'created_at'        => $now,
					'updated_at'        => $now,
				)
			);
			if ( ! $ok ) {
				return false;
			}
			$id = (int) $wpdb->insert_id;
			foreach ( $people as $person ) {
				$wpdb->insert(
					chkm_table( 'registration_people' ),
					array(
						'registration_id' => $id,
						'event_id'        => (int) $event->id,
						'member_id'       => ! empty( $person['member_id'] ) ? absint( $person['member_id'] ) : null,
						'first_name'      => $person['first_name'],
						'last_name'       => $person['last_name'],
						'member_type'     => in_array( $person['member_type'] ?? '', chkm_member_types(), true ) ? $person['member_type'] : 'adult',
						'answers'         => ! empty( $person['answers'] ) ? wp_json_encode( (object) $person['answers'] ) : null,
						'created_at'      => $now,
					)
				);
			}
			return array(
				'status' => $status,
				'id'     => $id,
			);
		}
	);
}

/**
 * One registration.
 *
 * @param int $id Registration id.
 * @return object|null
 */
function chkm_get_registration( $id ) {
	global $wpdb;
	$table = chkm_table( 'registrations' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) );
}

/**
 * The registration a manage-link token belongs to.
 *
 * @param mixed $token Token from the link.
 * @return object|null
 */
function chkm_get_registration_by_token( $token ) {
	global $wpdb;
	if ( ! chkm_is_well_formed_key( $token ) ) {
		return null;
	}
	$table = chkm_table( 'registrations' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$reg = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE manage_token = %s", $token ) );
	return ( $reg && hash_equals( (string) $reg->manage_token, $token ) ) ? $reg : null;
}

/**
 * The registration a person on it belongs to.
 *
 * @param int $person_id registration_people id.
 * @return object|null
 */
function chkm_get_registration_by_person( $person_id ) {
	global $wpdb;
	$people = chkm_table( 'registration_people' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return chkm_get_registration( (int) $wpdb->get_var( $wpdb->prepare( "SELECT registration_id FROM {$people} WHERE id = %d", absint( $person_id ) ) ) );
}

/**
 * The people a registration signs up.
 *
 * @param int $registration_id Registration id.
 * @return object[]
 */
function chkm_get_registration_people( $registration_id ) {
	global $wpdb;
	$table = chkm_table( 'registration_people' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE registration_id = %d ORDER BY id ASC", absint( $registration_id ) ) );
}

/**
 * An event's registrations, oldest first, each with a people list.
 *
 * @param int $event_id Event id.
 * @return object[]
 */
function chkm_get_event_registrations( $event_id ) {
	global $wpdb;
	$regs   = chkm_table( 'registrations' );
	$people = chkm_table( 'registration_people' );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$regs} WHERE event_id = %d ORDER BY created_at ASC, id ASC", absint( $event_id ) ) );
	$all  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$people} WHERE event_id = %d ORDER BY id ASC", absint( $event_id ) ) );
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$by_reg = array();
	foreach ( $all as $person ) {
		$by_reg[ (int) $person->registration_id ][] = $person;
	}
	foreach ( $rows as $row ) {
		$row->people = $by_reg[ (int) $row->id ] ?? array();
	}
	return $rows;
}

/**
 * Set a registration's status.
 *
 * @param int    $id     Registration id.
 * @param string $status One of chkm_registration_statuses().
 * @return bool
 */
function chkm_set_registration_status( $id, $status ) {
	global $wpdb;
	if ( ! in_array( $status, chkm_registration_statuses(), true ) ) {
		return false;
	}
	return false !== $wpdb->update(
		chkm_table( 'registrations' ),
		array(
			'status'     => $status,
			'updated_at' => current_time( 'mysql', true ),
		),
		array( 'id' => absint( $id ) )
	);
}

/**
 * Cancel a registration. If it was confirmed, waitlisted registrations move up,
 * oldest first, while they fit; each one moved up is told by its contact method.
 *
 * @param object $reg Registration row.
 * @return int[] Ids of registrations moved off the waitlist.
 */
function chkm_cancel_registration( $reg ) {
	if ( 'cancelled' === $reg->status ) {
		return array();
	}
	$event = chkm_get_event( $reg->event_id );
	$moved = chkm_with_event_lock(
		$reg->event_id,
		function () use ( $reg, $event ) {
			chkm_set_registration_status( $reg->id, 'cancelled' );
			if ( 'confirmed' !== $reg->status || ! $event ) {
				return array();
			}
			return chkm_promote_waitlist( $event );
		}
	);
	foreach ( $moved as $id ) {
		$promoted = chkm_get_registration( $id );
		if ( $promoted && $event ) {
			chkm_notify_registration( $promoted, $event, 'promoted' );
		}
	}
	return $moved;
}

/**
 * Move waitlisted registrations to confirmed, oldest first, while they fit.
 * Call while holding the event lock.
 *
 * @param object $event Event row.
 * @return int[] Ids moved up.
 */
function chkm_promote_waitlist( $event ) {
	if ( null === $event->capacity ) {
		$capacity = PHP_INT_MAX;
	} else {
		$capacity = (int) $event->capacity;
	}
	$taken = chkm_count_confirmed_people( $event->id );
	$moved = array();
	foreach ( chkm_get_event_registrations( $event->id ) as $reg ) {
		if ( 'waitlisted' !== $reg->status ) {
			continue;
		}
		$size = count( $reg->people );
		if ( $taken + $size > $capacity ) {
			break; // Keep the order fair: don't skip ahead of a larger group.
		}
		chkm_set_registration_status( $reg->id, 'confirmed' );
		$taken  += $size;
		$moved[] = (int) $reg->id;
	}
	return $moved;
}

/**
 * Members of a household, for the signed-in person's sign-up list.
 *
 * @param int  $household_id Household id.
 * @param bool $with_shared  Also children whose second home it is
 *                           (includes/second-homes.php), with shared_from set.
 * @return object[]
 */
function chkm_get_household_members( $household_id, $with_shared = false ) {
	global $wpdb;
	$table = chkm_table( 'members' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE household_id = %d AND active = 1 ORDER BY member_type ASC, first_name ASC", absint( $household_id ) ) );
	return $with_shared && function_exists( 'chkm_shared_members' ) ? array_merge( $rows, chkm_shared_members( $household_id ) ) : $rows;
}

/**
 * The household a user keeps, if any: the one they own, else one they are a
 * co-parent of.
 *
 * @param int $user_id User id.
 * @return object|null
 */
function chkm_get_household_for_user( $user_id ) {
	global $wpdb;
	if ( ! $user_id ) {
		return null;
	}
	$table  = chkm_table( 'households' );
	$adults = chkm_table( 'authorized_adults' );
	$uid    = absint( $user_id );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
	return $wpdb->get_row( $wpdb->prepare( "SELECT h.* FROM {$table} h WHERE h.owner_user_id = %d OR h.id IN (SELECT household_id FROM {$adults} WHERE user_id = %d AND co_parent = 1 AND blocked = 0) ORDER BY IF(h.owner_user_id = %d, 0, 1), h.id ASC LIMIT 1", $uid, $uid, $uid ) );
}

/**
 * Add a person to a household.
 *
 * @param int   $household_id Household id.
 * @param array $person       first_name, last_name, member_type.
 * @return int|false New member id.
 */
function chkm_add_household_member( $household_id, array $person ) {
	global $wpdb;
	$now = current_time( 'mysql', true );
	$ok  = $wpdb->insert(
		chkm_table( 'members' ),
		array(
			'household_id' => absint( $household_id ),
			'member_type'  => in_array( $person['member_type'] ?? '', chkm_member_types(), true ) ? $person['member_type'] : 'adult',
			'first_name'   => $person['first_name'],
			'last_name'    => $person['last_name'] ?? '',
			'active'       => 1,
			'created_at'   => $now,
			'updated_at'   => $now,
		)
	);
	return $ok ? (int) $wpdb->insert_id : false;
}
