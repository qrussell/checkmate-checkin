<?php
/**
 * The sign-up form people use from their phones, its form handlers, and the
 * [checkmate_register event="ID"] shortcode that puts the form on any page.
 *
 * Forms post to admin-post.php. When something needs fixing, the answers are
 * kept for a few minutes under a random token and the person is sent back to
 * the form with that token, so nothing they typed is lost.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Most sign-ups one visitor can send in 10 minutes. */
define( 'CHKM_REGISTRATION_RATE_LIMIT', 10 );

/** Rows for new people shown on the form before "Add another person". */
define( 'CHKM_FORM_PEOPLE_ROWS', 1 );

/**
 * The signed-in person's household and its members, if they can register
 * from their account.
 *
 * @return array{user: WP_User|null, household: object|null, members: object[]}
 */
function chkm_registration_account() {
	$user = wp_get_current_user();
	if ( ! $user || ! $user->exists() ) {
		return array(
			'user'      => null,
			'household' => null,
			'members'   => array(),
		);
	}
	$household = chkm_get_household_for_user( $user->ID );
	return array(
		'user'      => $user,
		'household' => $household,
		'members'   => $household ? chkm_get_household_members( $household->id, true ) : array(),
	);
}

/**
 * Remember a form submission with its errors for 10 minutes.
 *
 * @param array $post   Submitted values.
 * @param array $errors Error messages by field.
 * @return string Token for the URL.
 */
function chkm_stash_form( array $post, array $errors ) {
	$token = chkm_random_string( 20, CHKM_KEY_ALPHABET );
	unset( $post['_wpnonce'], $post['_wp_http_referer'] );
	set_transient(
		'chkm_form_' . $token,
		array(
			'post'   => $post,
			'errors' => $errors,
		),
		10 * MINUTE_IN_SECONDS
	);
	return $token;
}

/**
 * A stashed form submission, named in the URL.
 *
 * @return array{post: array, errors: array}
 */
function chkm_unstash_form() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads back our own stash.
	$token = isset( $_GET['chkm_form'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['chkm_form'] ) ) : '';
	$data  = '' !== $token ? get_transient( 'chkm_form_' . $token ) : false;
	return is_array( $data ) ? $data : array(
		'post'   => array(),
		'errors' => array(),
	);
}

/**
 * Whether this visitor (their account, station, known device or network)
 * has sent too many sign-ups lately. Counts the attempt.
 *
 * @return bool
 */
function chkm_registration_rate_limited() {
	return chkm_rate_attempt( 'signup', CHKM_REGISTRATION_RATE_LIMIT, 10 * MINUTE_IN_SECONDS );
}

/**
 * Where to send the person after a form post: the page the form was on, or
 * the event's sign-up page.
 *
 * @param object $event  Event row.
 * @param string $return_url Submitted return URL.
 * @return string
 */
function chkm_registration_return_url( $event, $return_url ) {
	$fallback = chkm_registration_url( $event );
	$url      = wp_validate_redirect( $return_url, $fallback );
	return remove_query_arg( array( 'chkm_form', 'chkm_manage', 'chkm_done' ), $url );
}

/**
 * A "Sign in" link on a sign-up form. With "QR codes only" and a visitor
 * who can't open the account page (a sign-up on an ordinary website page),
 * a note to use the sign-in QR code or link instead.
 *
 * @param string $return_url Where to come back to.
 * @param string $label  Link text.
 * @param bool   $button Show it as a button.
 */
function chkm_registration_signin_link( $return_url, $label, $button = false ) {
	if ( ! chkm_visitor_has_access() ) {
		echo '<p class="chkm-note">' . esc_html__( 'Sign in first with the sign-in QR code or link from the people who run this event, then come back to this page.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	echo '<p><a' . ( $button ? ' class="chkm-button"' : '' ) . ' href="' . esc_url( chkm_signin_url( $return_url ) ) . '">' . esc_html( $label ) . '</a></p>';
}

add_action( 'admin_post_chkm_register', 'chkm_handle_register' );
add_action( 'admin_post_nopriv_chkm_register', 'chkm_handle_register' );
/** Form handler: register for an event. */
function chkm_handle_register() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified below for signed-in people; guests have no session to forge.
	$post  = wp_unslash( $_POST );
	$event = chkm_get_event( absint( $post['event_id'] ?? 0 ) );
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	if ( ! $event || 'off' === chkm_registration_state( $event, current_time( 'mysql', true ) ) ) {
		wp_die( esc_html__( 'This event is not taking registrations.', 'checkmate-checkin' ), 404 );
	}
	$return  = chkm_registration_return_url( $event, (string) ( $post['return'] ?? '' ) );
	$account = chkm_registration_account();
	if ( $account['user'] ) {
		check_admin_referer( 'chkm_register_' . $event->id );
	}

	$back = function ( array $errors ) use ( $post, $return ) {
		wp_safe_redirect( add_query_arg( 'chkm_form', chkm_stash_form( $post, $errors ), $return ) . '#chkm-register' );
		exit;
	};

	// Bots fill in every field, including the hidden one.
	if ( '' !== trim( (string) ( $post['website'] ?? '' ) ) ) {
		wp_safe_redirect( $return );
		exit;
	}
	if ( chkm_registration_rate_limited() ) {
		$back( array( 'form' => __( 'Too many sign-ups from this device. Please wait a few minutes and try again.', 'checkmate-checkin' ) ) );
	}
	if ( ! $account['user'] && ! chkm_turnstile_passed( $post ) ) {
		$back( array( 'form' => __( 'Please complete the "I am human" check, then try again.', 'checkmate-checkin' ) ) );
	}
	if ( 'open' !== chkm_registration_state( $event, current_time( 'mysql', true ) ) ) {
		$back( array( 'form' => __( 'Registration for this event is not open.', 'checkmate-checkin' ) ) );
	}
	$access = chkm_event_access( $event );
	if ( 'denied' === $access ) {
		$back( array( 'form' => __( 'This sign-up is only for people invited to it.', 'checkmate-checkin' ) ) );
	}
	if ( 'sign_in' === $access || ( ! $account['user'] && empty( $event->allow_guests ) ) ) {
		$back( array( 'form' => __( 'Please sign in to register for this event.', 'checkmate-checkin' ) ) );
	}
	if ( 'phone' === ( $post['contact_method'] ?? '' ) && ! chkm_can_send_texts() ) {
		$post['contact_method'] = 'email';
	}

	$input = chkm_registration_input( $post, chkm_event_form_fields( $event ) );

	// Chosen members must belong to the signed-in person's household.
	$own = array();
	foreach ( $account['members'] as $member ) {
		$own[ (int) $member->id ] = $member;
	}
	$people = array();
	foreach ( $input['member_ids'] as $member_id ) {
		if ( isset( $own[ $member_id ] ) ) {
			$people[] = array(
				'member_id'   => $member_id,
				'first_name'  => $own[ $member_id ]->first_name,
				'last_name'   => $own[ $member_id ]->last_name,
				'member_type' => $own[ $member_id ]->member_type,
				'answers'     => $input['member_answers'][ $member_id ] ?? array(),
			);
		}
	}
	$typed_type = 'kids' === $event->preset ? 'child' : 'adult';
	foreach ( $input['people'] as $person ) {
		$people[] = $person + array( 'member_type' => $typed_type );
	}
	if ( ! $people && empty( $input['errors']['people'] ) ) {
		$input['errors']['people'] = __( 'Add at least one person to register.', 'checkmate-checkin' );
	}
	if ( $input['errors'] ) {
		$back( $input['errors'] );
	}
	if ( '' !== (string) ( $input['contact']['phone'] ?? '' ) ) {
		chkm_text_record_consent( (string) $input['contact']['phone'], 'registration' );
	}

	// Signed-in people can keep new names in their household for next time.
	$household_id = $account['household'] ? (int) $account['household']->id : 0;
	if ( $account['user'] && ! empty( $post['save_people'] ) && $input['people'] ) {
		if ( ! $household_id ) {
			$household_id = (int) chkm_create_household(
				array(
					/* translators: %s: person's name */
					'household_name' => sprintf( __( '%s household', 'checkmate-checkin' ), $account['user']->display_name ),
					'owner_user_id'  => $account['user']->ID,
					'email'          => $input['contact']['email'],
					'phone'          => $input['contact']['phone'],
					'contact_method' => $input['contact']['contact_method'],
				)
			);
		}
		if ( $household_id ) {
			foreach ( $people as $i => $person ) {
				if ( empty( $person['member_id'] ) ) {
					$member_id = chkm_add_household_member( $household_id, $person );
					if ( $member_id ) {
						$people[ $i ]['member_id'] = $member_id;
					}
				}
			}
		}
	}

	$result = chkm_create_registration(
		$event,
		array(
			'contact'      => $input['contact'],
			'people'       => $people,
			'answers'      => $input['answers'],
			'user_id'      => $account['user'] ? $account['user']->ID : 0,
			'household_id' => $household_id,
		)
	);
	if ( false === $result ) {
		$back( array( 'form' => __( 'Your registration could not be saved. Please try again.', 'checkmate-checkin' ) ) );
	}
	if ( 'full' === $result['status'] ) {
		$back( array( 'form' => __( 'Sorry, this event is full.', 'checkmate-checkin' ) ) );
	}
	$reg = chkm_get_registration( $result['id'] );
	chkm_notify_registration( $reg, $event, $result['status'] );
	wp_safe_redirect( add_query_arg( 'chkm_done', '1', chkm_registration_manage_url( $event, $reg ) ) );
	exit;
}

add_action( 'admin_post_chkm_cancel_registration', 'chkm_handle_cancel_registration' );
add_action( 'admin_post_nopriv_chkm_cancel_registration', 'chkm_handle_cancel_registration' );
/** Form handler: cancel one's own registration from its manage link. */
function chkm_handle_cancel_registration() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the secret token is the credential.
	$token = isset( $_POST['token'] ) ? (string) wp_unslash( $_POST['token'] ) : '';
	$reg   = chkm_get_registration_by_token( $token );
	$event = $reg ? chkm_get_event( $reg->event_id ) : null;
	if ( ! $reg || ! $event ) {
		wp_die( esc_html__( 'Registration not found.', 'checkmate-checkin' ), 404 );
	}
	if ( 'cancelled' !== $reg->status ) {
		chkm_cancel_registration( $reg );
		chkm_notify_registration( $reg, $event, 'cancelled' );
	}
	wp_safe_redirect( chkm_registration_manage_url( $event, $reg ) );
	exit;
}

add_shortcode( 'checkmate_register', 'chkm_register_shortcode' );
/**
 * [checkmate_register event="12"]: the sign-up form for an event, on any page.
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function chkm_register_shortcode( $atts ) {
	$atts  = shortcode_atts( array( 'event' => 0 ), $atts, 'checkmate_register' );
	$event = chkm_get_event( absint( $atts['event'] ) );
	if ( ! $event || 'off' === chkm_registration_state( $event, current_time( 'mysql', true ) ) ) {
		return '';
	}
	wp_enqueue_style( 'chkm-register', CHKM_URL . 'assets/register.css', array(), CHKM_VERSION );
	chkm_enqueue_ui_css();
	wp_enqueue_script( 'chkm-register', CHKM_URL . 'assets/register.js', array(), CHKM_VERSION, true );
	ob_start();
	echo '<div class="chkm-embed">';
	chkm_render_registration( $event, get_permalink() ? get_permalink() : chkm_registration_url( $event ) );
	echo '</div>';
	return (string) ob_get_clean();
}

/**
 * The registration area for an event: the person's registration when the URL
 * has a manage token, otherwise the sign-up form or why it is closed.
 *
 * @param object $event  Event row.
 * @param string $return_url URL of the page the form is on.
 */
function chkm_render_registration( $event, $return_url ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only.
	$token = isset( $_GET['chkm_manage'] ) ? (string) wp_unslash( $_GET['chkm_manage'] ) : '';
	$done  = ! empty( $_GET['chkm_done'] );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( '' !== $token ) {
		$reg = chkm_get_registration_by_token( $token );
		if ( $reg && (int) $reg->event_id === (int) $event->id ) {
			/**
			 * A person opened their registration from its link. Add-ons can act
			 * first (a payment provider sending them back, say) and return the
			 * registration as it now stands.
			 *
			 * @param object $reg   Registration row.
			 * @param object $event Event row.
			 */
			$reg = apply_filters( 'chkm_registration_opened', $reg, $event );
			chkm_render_registration_status( $event, $reg, $done );
			return;
		}
	}

	$access = chkm_event_access( $event );
	if ( 'denied' === $access ) {
		echo '<p class="chkm-note">' . esc_html__( 'This sign-up is only for people invited to it. Ask the organizer to add you.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	if ( 'sign_in' === $access ) {
		echo '<p class="chkm-note">' . esc_html__( 'Please sign in to register.', 'checkmate-checkin' ) . '</p>';
		chkm_registration_signin_link( $return_url, __( 'Sign in', 'checkmate-checkin' ), true );
		return;
	}
	$state = chkm_registration_state( $event, current_time( 'mysql', true ) );
	if ( 'not_yet' === $state ) {
		$opens = new DateTime( $event->registration_opens_at, new DateTimeZone( 'UTC' ) );
		/* translators: %s: date and time */
		echo '<p class="chkm-note">' . esc_html( sprintf( __( 'Registration opens %s.', 'checkmate-checkin' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $opens->getTimestamp() ) ) ) . '</p>';
		return;
	}
	if ( 'open' !== $state ) {
		echo '<p class="chkm-note">' . esc_html__( 'Registration for this event is closed.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	chkm_render_registration_form( $event, $return_url );
}

/**
 * A registration's status, people and code, with a cancel button.
 *
 * @param object $event     Event row.
 * @param object $reg       Registration row.
 * @param bool   $done      Just submitted.
 */
function chkm_render_registration_status( $event, $reg, $done ) {
	$people = chkm_get_registration_people( $reg->id );
	?>
	<div class="chkm-status chkm-status-<?php echo esc_attr( $reg->status ); ?>" id="chkm-register">
		<?php if ( 'confirmed' === $reg->status ) : ?>
			<h2><?php echo $done ? esc_html__( "You're registered!", 'checkmate-checkin' ) : esc_html__( 'Registration confirmed', 'checkmate-checkin' ); ?></h2>
		<?php elseif ( 'waitlisted' === $reg->status ) : ?>
			<h2><?php esc_html_e( "You're on the waitlist", 'checkmate-checkin' ); ?></h2>
			<p><?php esc_html_e( "The event is full. We'll let you know if a place opens up.", 'checkmate-checkin' ); ?></p>
		<?php else : ?>
			<h2><?php esc_html_e( 'Registration cancelled', 'checkmate-checkin' ); ?></h2>
		<?php endif; ?>

		<?php if ( 'cancelled' !== $reg->status ) : ?>
			<p class="chkm-code-label"><?php esc_html_e( 'Confirmation code', 'checkmate-checkin' ); ?></p>
			<p class="chkm-code"><?php echo esc_html( $reg->confirmation_code ); ?></p>
		<?php endif; ?>

		<ul class="chkm-people">
			<?php foreach ( $people as $person ) : ?>
				<li><?php echo esc_html( trim( $person->first_name . ' ' . $person->last_name ) ); ?></li>
			<?php endforeach; ?>
		</ul>

		<?php if ( 'cancelled' !== $reg->status ) : ?>
			<?php if ( '' !== (string) $event->confirmation_message ) : ?>
				<p class="chkm-extra"><?php echo nl2br( esc_html( $event->confirmation_message ) ); ?></p>
			<?php endif; ?>
			<?php
			/**
			 * More on a person's registration page, after the confirmation note
			 * (a Pay button, say). Not shown for a cancelled registration.
			 *
			 * @param object $event Event row.
			 * @param object $reg   Registration row.
			 */
			do_action( 'chkm_registration_status_extras', $event, $reg );
			?>
			<?php chkm_render_add_to_calendar( $event, $reg ); ?>
			<p class="chkm-note">
				<?php
				if ( $done ) {
					echo esc_html(
						'phone' === $reg->contact_method && chkm_can_send_texts()
							? __( 'We texted you this link. Keep it to see or cancel your registration.', 'checkmate-checkin' )
							: __( 'We emailed you this link. Keep it to see or cancel your registration.', 'checkmate-checkin' )
					);
				}
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-cancel" data-confirm="<?php esc_attr_e( 'Cancel this registration?', 'checkmate-checkin' ); ?>">
				<input type="hidden" name="action" value="chkm_cancel_registration">
				<input type="hidden" name="token" value="<?php echo esc_attr( $reg->manage_token ); ?>">
				<button type="submit" class="chkm-link-button"><?php esc_html_e( 'Cancel registration', 'checkmate-checkin' ); ?></button>
			</form>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * One of an event's questions on the sign-up form.
 *
 * @param array  $field  Parsed field.
 * @param string $group  Start of the input's name, such as answers or people[0][answers].
 * @param string $prefix Start of the input's id.
 * @param mixed  $old    Answers typed before, by question key.
 * @param array  $errors The form's errors.
 * @param string $error  Start of this question's error key.
 */
function chkm_render_registration_question( array $field, $group, $prefix, $old, array $errors, $error ) {
	$name  = $group . '[' . $field['key'] . ']';
	$id    = $prefix . '-' . $field['key'];
	$saved = is_array( $old ) && isset( $old[ $field['key'] ] ) && is_scalar( $old[ $field['key'] ] ) ? (string) $old[ $field['key'] ] : '';
	$req   = $field['required'] ? ' <abbr title="' . esc_attr__( 'required', 'checkmate-checkin' ) . '">*</abbr>' : '';
	$abbr  = array( 'abbr' => array( 'title' => true ) );
	$types = array(
		'email'  => array( 'email', 'email' ),
		'phone'  => array( 'tel', 'tel' ),
		'number' => array( 'number', 'decimal' ),
	);
	$input = $types[ $field['type'] ] ?? array( 'text', 'text' );
	?>
	<?php if ( 'checkbox' === $field['type'] ) : ?>
		<label class="chkm-check"><input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( '' !== $saved ); ?>> <?php echo esc_html( $field['label'] ) . wp_kses( $req, $abbr ); ?></label>
	<?php else : ?>
		<label for="<?php echo esc_attr( $id ); ?>"><span><?php echo esc_html( $field['label'] ) . wp_kses( $req, $abbr ); ?></span></label>
		<?php if ( 'textarea' === $field['type'] ) : ?>
			<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="3"><?php echo esc_textarea( $saved ); ?></textarea>
		<?php elseif ( 'select' === $field['type'] ) : ?>
			<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>">
				<option value=""><?php esc_html_e( 'Choose…', 'checkmate-checkin' ); ?></option>
				<?php foreach ( $field['options'] as $option ) : ?>
					<option value="<?php echo esc_attr( $option ); ?>" <?php selected( $saved, $option ); ?>><?php echo esc_html( $option ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php else : ?>
			<input type="<?php echo esc_attr( $input[0] ); ?>" inputmode="<?php echo esc_attr( $input[1] ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $saved ); ?>">
		<?php endif; ?>
	<?php endif; ?>
	<?php
	if ( isset( $errors[ $error . $field['key'] ] ) ) {
		echo '<span class="chkm-error">' . esc_html( $errors[ $error . $field['key'] ] ) . '</span>';
	}
}

/**
 * The sign-up form.
 *
 * @param object $event  Event row.
 * @param string $return_url URL of the page the form is on.
 */
function chkm_render_registration_form( $event, $return_url ) {
	$account = chkm_registration_account();
	$stash   = chkm_unstash_form();
	$old     = $stash['post'];
	$errors  = $stash['errors'];
	$texts   = chkm_can_send_texts();
	$user    = $account['user'];

	list( $once, $each ) = chkm_split_form_fields( chkm_event_form_fields( $event ) );

	$value       = function ( $key, $fallback = '' ) use ( $old ) {
		return isset( $old[ $key ] ) && is_scalar( $old[ $key ] ) ? (string) $old[ $key ] : $fallback;
	};
	$error       = function ( $key ) use ( $errors ) {
		if ( isset( $errors[ $key ] ) ) {
			echo '<span class="chkm-error">' . esc_html( $errors[ $key ] ) . '</span>';
		}
	};
	$method      = $value( 'contact_method', $account['household'] ? $account['household']->contact_method : 'email' );
	$method      = ( 'phone' === $method && $texts ) ? 'phone' : 'email';
	$old_people  = isset( $old['people'] ) && is_array( $old['people'] ) ? array_values( $old['people'] ) : array();
	$old_members = isset( $old['members'] ) && is_array( $old['members'] ) ? array_map( 'absint', $old['members'] ) : array();
	$old_answers = isset( $old['answers'] ) && is_array( $old['answers'] ) ? $old['answers'] : array();
	$rows        = max( CHKM_FORM_PEOPLE_ROWS, count( $old_people ) );
	$spots       = null;
	if ( null !== $event->capacity ) {
		$spots = max( 0, (int) $event->capacity - chkm_count_confirmed_people( $event->id ) );
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form" id="chkm-register" novalidate>
		<input type="hidden" name="action" value="chkm_register">
		<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event->id ); ?>">
		<input type="hidden" name="return" value="<?php echo esc_url( $return_url ); ?>">
		<?php if ( $user ) : ?>
			<?php wp_nonce_field( 'chkm_register_' . $event->id ); ?>
		<?php endif; ?>
		<div class="chkm-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

		<?php if ( isset( $errors['form'] ) ) : ?>
			<p class="chkm-alert" role="alert"><?php echo esc_html( $errors['form'] ); ?></p>
		<?php elseif ( $errors ) : ?>
			<p class="chkm-alert" role="alert"><?php esc_html_e( 'Please check the highlighted fields.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>

		<?php if ( null !== $spots ) : ?>
			<p class="chkm-note">
				<?php
				if ( $spots > 0 ) {
					/* translators: %d: places left */
					echo esc_html( sprintf( _n( '%d place left.', '%d places left.', $spots, 'checkmate-checkin' ), $spots ) );
				} elseif ( ! empty( $event->waitlist_enabled ) ) {
					esc_html_e( 'This event is full. New registrations join the waitlist.', 'checkmate-checkin' );
				} else {
					esc_html_e( 'This event is full.', 'checkmate-checkin' );
				}
				?>
			</p>
		<?php endif; ?>

		<?php if ( ! $user && empty( $event->allow_guests ) ) : ?>
			<?php chkm_registration_signin_link( $return_url, __( 'Sign in to register', 'checkmate-checkin' ), true ); ?>
		</form>
			<?php
			return;
		endif;
		?>

		<fieldset class="chkm-fieldset">
			<legend><?php echo 'kids' === $event->preset ? esc_html__( 'Who is coming?', 'checkmate-checkin' ) : esc_html__( 'Who is registering?', 'checkmate-checkin' ); ?></legend>
			<?php $error( 'people' ); ?>
			<?php if ( $account['members'] ) : ?>
				<div class="chkm-members">
					<?php foreach ( $account['members'] as $member ) : ?>
						<label class="chkm-check">
							<input type="checkbox" name="members[]" value="<?php echo esc_attr( (string) $member->id ); ?>" <?php checked( in_array( (int) $member->id, $old_members, true ) ); ?>>
							<?php echo esc_html( trim( $member->first_name . ' ' . $member->last_name ) ); ?>
						</label>
						<?php if ( $each ) : ?>
							<div class="chkm-member-questions" role="group" aria-label="<?php echo esc_attr( trim( $member->first_name . ' ' . $member->last_name ) ); ?>">
								<?php foreach ( $each as $field ) : ?>
									<?php chkm_render_registration_question( $field, 'member_answers[' . (int) $member->id . ']', 'chkm-m' . (int) $member->id, $old['member_answers'][ (int) $member->id ] ?? array(), $errors, 'm' . (int) $member->id . '_' ); ?>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
				<p class="chkm-sub"><?php esc_html_e( 'Someone else?', 'checkmate-checkin' ); ?></p>
			<?php endif; ?>
			<div class="chkm-people-rows" data-next="<?php echo esc_attr( (string) $rows ); ?>">
				<?php for ( $i = 0; $i < $rows; $i++ ) : ?>
					<div class="chkm-person-block">
						<div class="chkm-person">
							<label><span><?php esc_html_e( 'First name', 'checkmate-checkin' ); ?></span>
								<input type="text" name="people[<?php echo (int) $i; ?>][first_name]" autocomplete="off" value="<?php echo esc_attr( (string) ( $old_people[ $i ]['first_name'] ?? '' ) ); ?>"></label>
							<label><span><?php esc_html_e( 'Last name', 'checkmate-checkin' ); ?></span>
								<input type="text" name="people[<?php echo (int) $i; ?>][last_name]" autocomplete="off" value="<?php echo esc_attr( (string) ( $old_people[ $i ]['last_name'] ?? '' ) ); ?>"></label>
						</div>
						<?php foreach ( $each as $field ) : ?>
							<?php chkm_render_registration_question( $field, 'people[' . (int) $i . '][answers]', 'chkm-p' . (int) $i, $old_people[ $i ]['answers'] ?? array(), $errors, 'p' . (int) $i . '_' ); ?>
						<?php endforeach; ?>
					</div>
				<?php endfor; ?>
			</div>
			<button type="button" class="chkm-link-button chkm-add-person"><?php esc_html_e( '+ Add another person', 'checkmate-checkin' ); ?></button>
			<?php if ( $user ) : ?>
				<label class="chkm-check chkm-save"><input type="checkbox" name="save_people" value="1" <?php checked( ! $old || ! empty( $old['save_people'] ) ); ?>> <?php esc_html_e( 'Save new people to my household for next time', 'checkmate-checkin' ); ?></label>
			<?php endif; ?>
		</fieldset>

		<fieldset class="chkm-fieldset">
			<legend><?php esc_html_e( 'Your details', 'checkmate-checkin' ); ?></legend>
			<label><span><?php esc_html_e( 'Your name', 'checkmate-checkin' ); ?></span>
				<input type="text" name="contact_name" autocomplete="name" required value="<?php echo esc_attr( $value( 'contact_name', $user ? $user->display_name : '' ) ); ?>"></label>
			<?php $error( 'contact_name' ); ?>
			<label><span><?php esc_html_e( 'Email', 'checkmate-checkin' ); ?></span>
				<input type="email" name="email" autocomplete="email" inputmode="email" value="<?php echo esc_attr( $value( 'email', $user ? $user->user_email : '' ) ); ?>"></label>
			<?php $error( 'email' ); ?>
			<label><span><?php esc_html_e( 'Mobile phone', 'checkmate-checkin' ); ?></span>
				<input type="tel" name="phone" autocomplete="tel" inputmode="tel" value="<?php echo esc_attr( $value( 'phone', $account['household'] ? $account['household']->phone : '' ) ); ?>"></label>
			<?php $error( 'phone' ); ?>
			<?php chkm_text_consent_note_html(); ?>
			<?php if ( $texts ) : ?>
				<div class="chkm-choice" role="radiogroup" aria-label="<?php esc_attr_e( 'Send my confirmation by', 'checkmate-checkin' ); ?>">
					<span><?php esc_html_e( 'Send my confirmation by', 'checkmate-checkin' ); ?></span>
					<label class="chkm-check"><input type="radio" name="contact_method" value="email" <?php checked( $method, 'email' ); ?>> <?php esc_html_e( 'Email', 'checkmate-checkin' ); ?></label>
					<label class="chkm-check"><input type="radio" name="contact_method" value="phone" <?php checked( $method, 'phone' ); ?>> <?php esc_html_e( 'Text message', 'checkmate-checkin' ); ?></label>
				</div>
			<?php else : ?>
				<input type="hidden" name="contact_method" value="email">
			<?php endif; ?>
		</fieldset>

		<?php if ( $once ) : ?>
			<fieldset class="chkm-fieldset">
				<legend><?php esc_html_e( 'A few questions', 'checkmate-checkin' ); ?></legend>
				<?php foreach ( $once as $field ) : ?>
					<?php chkm_render_registration_question( $field, 'answers', 'chkm-q', $old_answers, $errors, 'q_' ); ?>
				<?php endforeach; ?>
			</fieldset>
		<?php endif; ?>

		<?php
		if ( ! $user ) {
			chkm_render_turnstile();
		}
		?>
		<button type="submit" class="chkm-button"><?php esc_html_e( 'Register', 'checkmate-checkin' ); ?></button>
		<?php if ( ! $user && chkm_visitor_has_access() ) : ?>
			<p class="chkm-note"><a href="<?php echo esc_url( chkm_signin_url( $return_url ) ); ?>"><?php esc_html_e( 'Have an account? Sign in to use your household.', 'checkmate-checkin' ); ?></a></p>
		<?php endif; ?>
	</form>
	<?php
}
