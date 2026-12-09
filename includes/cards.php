<?php
/**
 * Card numbers: the numbered cards a check-in table hands out.
 *
 * With the workspace's Card numbers module on, each child checked in gets
 * the number of the physical card the family was handed. Siblings may share
 * one card by typing the same number. A card is never given to two families
 * at once: while a child is checked in with card 7, no other family can be
 * checked in with card 7 at the same activity.
 *
 * The workspace chooses whether a card is optional or required, what a card
 * number looks like (digits, or letters and digits) and how long it can be,
 * and whether staff can check a child out with the card. Check-out with a
 * card is for staff only (Who's here, staff stations, offline stations):
 * a one- or two-digit number is too easy to guess to let anyone check a
 * child out with it from their own phone.
 *
 * The functions down to chkm_card_conflicts() hold no WordPress state, so
 * they can be unit tested.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Longest card number any workspace can allow (the attendance column's size). */
define( 'CHKM_CARD_MAX_LENGTH', 10 );

/**
 * A workspace's card settings when it saved none.
 *
 * @return array{mode: string, format: string, length: int, checkout: bool}
 */
function chkm_card_defaults() {
	return array(
		'mode'     => 'optional',
		'format'   => 'digits',
		'length'   => 2,
		'checkout' => true,
	);
}

/**
 * Card number formats.
 *
 * @return array<string, string>
 */
function chkm_card_formats() {
	return array(
		'digits'  => __( 'Numbers only', 'checkmate-checkin' ),
		'letters' => __( 'Letters and numbers', 'checkmate-checkin' ),
	);
}

/**
 * Clean card settings from a form or the database.
 *
 * @param mixed $raw Array, or JSON text.
 * @return array{mode: string, format: string, length: int, checkout: bool}
 */
function chkm_sanitize_card_settings( $raw ) {
	if ( is_string( $raw ) ) {
		$raw = json_decode( $raw, true );
	}
	$raw = is_array( $raw ) ? $raw : array();
	$out = chkm_card_defaults();
	if ( isset( $raw['mode'] ) && in_array( $raw['mode'], array( 'optional', 'required' ), true ) ) {
		$out['mode'] = $raw['mode'];
	}
	if ( isset( $raw['format'] ) && isset( chkm_card_formats()[ $raw['format'] ] ) ) {
		$out['format'] = $raw['format'];
	}
	if ( isset( $raw['length'] ) && is_numeric( $raw['length'] ) ) {
		$out['length'] = max( 1, min( CHKM_CARD_MAX_LENGTH, (int) $raw['length'] ) );
	}
	if ( array_key_exists( 'checkout', $raw ) ) {
		$out['checkout'] = ! empty( $raw['checkout'] );
	}
	return $out;
}

/**
 * A typed card number, cleaned: spaces and dashes go, letters are upper
 * case, and a number's leading zeros go ("07" is card 7).
 *
 * @param mixed $typed    What was typed.
 * @param array $settings Card settings.
 * @return string|false '' when nothing was typed, false when it can't be a card number.
 */
function chkm_normalize_card_number( $typed, array $settings ) {
	if ( ! is_scalar( $typed ) ) {
		return false;
	}
	$card = strtoupper( preg_replace( '/[\s\-]+/', '', (string) $typed ) );
	if ( '' === $card ) {
		return '';
	}
	$pattern = 'letters' === ( $settings['format'] ?? 'digits' ) ? '/^[A-Z0-9]+$/' : '/^[0-9]+$/';
	if ( ! preg_match( $pattern, $card ) ) {
		return false;
	}
	if ( ctype_digit( $card ) ) {
		$card = ltrim( $card, '0' );
		$card = '' === $card ? '0' : $card;
	}
	$max = max( 1, min( CHKM_CARD_MAX_LENGTH, (int) ( $settings['length'] ?? 2 ) ) );
	return strlen( $card ) > $max ? false : $card;
}

/**
 * The problem with a card number, in words people at a check-in table
 * understand.
 *
 * @param array $settings Card settings.
 * @return string
 */
function chkm_card_format_hint( array $settings ) {
	$max = (int) $settings['length'];
	if ( 'letters' === $settings['format'] ) {
		/* translators: %d: most characters */
		return sprintf( _n( 'A card number is up to %d letter or number.', 'A card number is up to %d letters and numbers.', $max, 'checkmate-checkin' ), $max );
	}
	/* translators: %d: most digits */
	return sprintf( _n( 'A card number is up to %d digit.', 'A card number is up to %d digits.', $max, 'checkmate-checkin' ), $max );
}

/**
 * Which family a check-in belongs to, so siblings may share a card and other
 * families may not: the household, else the guest's phone number, else no
 * family (it shares with no one).
 *
 * @param mixed  $household_id Household id.
 * @param string $guest_phone  Guest's phone.
 * @param string $fallback     Key when there is neither (unique to the check-in).
 * @return string
 */
function chkm_card_family_key( $household_id, $guest_phone, $fallback ) {
	if ( ! empty( $household_id ) ) {
		return 'h' . (int) $household_id;
	}
	if ( '' !== (string) $guest_phone ) {
		return 'p' . (string) $guest_phone;
	}
	return 'x' . (string) $fallback;
}

/**
 * Cards in a new check-in that another family already holds.
 *
 * @param object[] $open  Open check-ins at the activity (card_number, household_id, guest_phone, id).
 * @param string[] $cards Card numbers for the new check-in.
 * @param string   $key   The new check-in's family key (chkm_card_family_key()).
 * @return string[] Taken card numbers.
 */
function chkm_card_conflicts( array $open, array $cards, $key ) {
	$holders = array();
	foreach ( $open as $row ) {
		$card = (string) ( $row->card_number ?? '' );
		if ( '' !== $card ) {
			$holders[ $card ][] = chkm_card_family_key( $row->household_id ?? 0, (string) ( $row->guest_phone ?? '' ), 'row' . ( $row->id ?? '' ) );
		}
	}
	$taken = array();
	foreach ( array_unique( array_filter( array_map( 'strval', $cards ), 'strlen' ) ) as $card ) {
		foreach ( $holders[ $card ] ?? array() as $holder ) {
			if ( $holder !== $key ) {
				$taken[] = $card;
				break;
			}
		}
	}
	return $taken;
}

// ---------------------------------------------------------------------------
// WordPress
// ---------------------------------------------------------------------------

/**
 * A workspace's card settings, or null when its Card numbers module is off.
 *
 * @param object|null $workspace Workspace row.
 * @return array|null
 */
function chkm_workspace_card_settings( $workspace ) {
	if ( ! $workspace || ! chkm_workspace_has_module( $workspace, 'cards' ) ) {
		return null;
	}
	return chkm_sanitize_card_settings( (string) ( $workspace->card_settings ?? '' ) );
}

/**
 * An activity's card settings, or null when it hands out no cards.
 *
 * @param object $event Event row.
 * @return array|null
 */
function chkm_event_card_settings( $event ) {
	static $cache = array();
	$id           = (int) ( $event->workspace_id ?? 0 );
	if ( ! array_key_exists( $id, $cache ) ) {
		$cache[ $id ] = chkm_workspace_card_settings( chkm_event_workspace( $event ) );
	}
	return $cache[ $id ];
}

/**
 * Add the typed card numbers to the children about to be checked in.
 *
 * @param object $event    Event row.
 * @param array  $people   People for chkm_check_in(), each with member_type.
 * @param array  $typed    Typed card numbers, keyed like $people (or by $key_of).
 * @param callable|null $key_of Maps a person to their key in $typed; null means $people's own keys.
 * @return array{0: array, 1: string} The people, and an error ('' if none).
 */
function chkm_attach_card_numbers( $event, array $people, array $typed, $key_of = null ) {
	$settings = chkm_event_card_settings( $event );
	if ( ! $settings ) {
		return array( $people, '' );
	}
	foreach ( $people as $i => $person ) {
		if ( 'child' !== ( $person['member_type'] ?? '' ) ) {
			continue;
		}
		$key  = $key_of ? $key_of( $person, $i ) : $i;
		$card = chkm_normalize_card_number( $typed[ $key ] ?? '', $settings );
		if ( false === $card ) {
			/* translators: 1: name, 2: what a card number looks like */
			return array( $people, sprintf( __( 'Check the card number for %1$s. %2$s', 'checkmate-checkin' ), $person['first_name'], chkm_card_format_hint( $settings ) ) );
		}
		if ( '' === $card && 'required' === $settings['mode'] ) {
			/* translators: %s: name */
			return array( $people, sprintf( __( 'Enter the number on the card handed out for %s.', 'checkmate-checkin' ), $person['first_name'] ) );
		}
		$people[ $i ]['card_number'] = $card;
	}
	return array( $people, '' );
}

/**
 * The message for card numbers another family holds.
 *
 * @param string[] $taken Card numbers.
 * @return string
 */
function chkm_card_taken_message( array $taken ) {
	/* translators: %s: card numbers */
	return sprintf( _n( 'Card %s is already given to another family here. Use a different card.', 'Cards %s are already given to other families here. Use different cards.', count( $taken ), 'checkmate-checkin' ), implode( ', ', $taken ) );
}

/**
 * Whether staff may check a child out with their card at this activity.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_card_checkout_allowed( $event ) {
	$settings = chkm_event_card_settings( $event );
	return $settings && $settings['checkout'];
}

/**
 * Whether a typed value is this check-in's card number.
 *
 * @param string $typed   Typed value.
 * @param object $checkin Check-in row.
 * @param object $event   Event row.
 * @return bool
 */
function chkm_card_matches( $typed, $checkin, $event ) {
	$settings = chkm_event_card_settings( $event );
	if ( ! $settings || '' === (string) ( $checkin->card_number ?? '' ) ) {
		return false;
	}
	$card = chkm_normalize_card_number( $typed, $settings );
	return is_string( $card ) && '' !== $card && hash_equals( (string) $checkin->card_number, $card );
}

/**
 * Give a checked-in child a card number, or change or clear it.
 *
 * @param object $event   Event row.
 * @param object $checkin Open check-in row.
 * @param string $card    Clean card number ('' to clear).
 * @return string '' when saved, else the problem.
 */
function chkm_set_card_number( $event, $checkin, $card ) {
	global $wpdb;
	return chkm_with_event_lock(
		$event->id,
		function () use ( $event, $checkin, $card, $wpdb ) {
			$others = array_filter(
				chkm_get_open_checkins( $event->id ),
				function ( $row ) use ( $checkin ) {
					return (int) $row->id !== (int) $checkin->id;
				}
			);
			$key    = chkm_card_family_key( $checkin->household_id, (string) $checkin->guest_phone, 'row' . $checkin->id );
			$taken  = '' === $card ? array() : chkm_card_conflicts( $others, array( $card ), $key );
			if ( $taken ) {
				return chkm_card_taken_message( $taken );
			}
			$wpdb->update( chkm_table( 'attendance' ), array( 'card_number' => $card ), array( 'id' => (int) $checkin->id ) );
			chkm_log( 'card_set', (int) ( $event->workspace_id ?? 0 ), 'attendance', (int) $checkin->id, array( 'card' => array( (string) $checkin->card_number, $card ) ) );
			return '';
		}
	);
}

/**
 * A card number box for one child on a check-in form.
 *
 * @param array  $settings Card settings.
 * @param string $name     Field name.
 * @param string $value    Value typed before an error.
 * @param string $label    Visible label.
 */
function chkm_render_card_input( array $settings, $name, $value = '', $label = '' ) {
	$digits = 'digits' === $settings['format'];
	?>
	<label class="chkm-card-field"><span><?php echo esc_html( '' !== $label ? $label : __( 'Card number', 'checkmate-checkin' ) ); ?><?php echo 'required' === $settings['mode'] ? '' : ' <em>' . esc_html__( '(optional)', 'checkmate-checkin' ) . '</em>'; ?></span>
		<input type="text" name="<?php echo esc_attr( $name ); ?>" class="chkm-card-input" value="<?php echo esc_attr( $value ); ?>" maxlength="<?php echo esc_attr( (string) ( (int) $settings['length'] + 2 ) ); ?>" autocomplete="off" spellcheck="false" <?php echo $digits ? 'inputmode="numeric" pattern="[0-9 ]*"' : 'autocapitalize="characters"'; ?>></label>
	<?php
}
