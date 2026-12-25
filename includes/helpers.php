<?php
/**
 * Small helpers with no WordPress state, so they can be unit tested.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Letters and digits for secret URL keys. */
define( 'CHKM_KEY_ALPHABET', 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789' );

/** Length of a secret URL key: 62^32 is about 190 bits, far beyond guessing. */
define( 'CHKM_KEY_LENGTH', 32 );

/**
 * Codes people read aloud or type (family codes, pickup codes) avoid
 * look-alike characters (0/O, 1/I/L).
 */
define( 'CHKM_CODE_ALPHABET', 'ABCDEFGHJKMNPQRSTUVWXYZ23456789' );

/** Length of a family code, which checks a household in or out without logging in. */
define( 'CHKM_HOUSEHOLD_CODE_LENGTH', 6 );

/**
 * Length of a pickup code, handed out at a secure check-in and asked for at
 * check-out: 31^6, about 890 million codes, so guessing one is out of reach
 * with the wrong-code limits.
 */
define( 'CHKM_PICKUP_CODE_LENGTH', 6 );

/** Length of pickup codes handed out before 0.1.0-beta.26, still taken for those check-ins. */
define( 'CHKM_PICKUP_CODE_OLD_LENGTH', 4 );

/**
 * A random string from a cryptographically secure source.
 *
 * @param int    $length   Number of characters.
 * @param string $alphabet Characters to choose from.
 * @return string
 */
function chkm_random_string( $length, $alphabet ) {
	$max = strlen( $alphabet ) - 1;
	$out = '';
	for ( $i = 0; $i < $length; $i++ ) {
		$out .= $alphabet[ random_int( 0, $max ) ];
	}
	return $out;
}

/** A new secret key for a check-in URL (site-wide or one event). */
function chkm_generate_secret_key() {
	return chkm_random_string( CHKM_KEY_LENGTH, CHKM_KEY_ALPHABET );
}

/**
 * Whether a string has the shape of a secret key. Says nothing about whether it
 * belongs to anything: look it up for that.
 *
 * @param mixed $key Candidate key.
 * @return bool
 */
function chkm_is_well_formed_key( $key ) {
	return is_string( $key ) && 1 === preg_match( '/^[A-Za-z0-9]{' . CHKM_KEY_LENGTH . '}$/D', $key );
}

/** A new family code, e.g. "K7MPQ3". Uniqueness is checked by the caller. */
function chkm_generate_household_code() {
	return chkm_random_string( CHKM_HOUSEHOLD_CODE_LENGTH, CHKM_CODE_ALPHABET );
}

/** Length of a registration's confirmation code. */
define( 'CHKM_CONFIRMATION_CODE_LENGTH', 6 );

/** A new registration confirmation code, e.g. "R7KQ4M". Shown to people, not a secret. */
function chkm_generate_confirmation_code() {
	return chkm_random_string( CHKM_CONFIRMATION_CODE_LENGTH, CHKM_CODE_ALPHABET );
}

/** A new pickup code, e.g. "7KQ4MP". Only needs to be unique within one check-in. */
function chkm_generate_pickup_code() {
	return chkm_random_string( CHKM_PICKUP_CODE_LENGTH, CHKM_CODE_ALPHABET );
}

/**
 * A code as typed by a person, cleaned for lookup: upper case, with spaces and
 * dashes removed.
 *
 * @param mixed $code   Typed code.
 * @param int   $length Expected length.
 * @return string Empty if it cannot be such a code.
 */
function chkm_normalize_code( $code, $length ) {
	$code = strtoupper( (string) preg_replace( '/[\s\-]+/', '', (string) $code ) );
	if ( strlen( $code ) !== $length ) {
		return '';
	}
	$allowed = preg_quote( CHKM_CODE_ALPHABET, '/' );
	return 1 === preg_match( '/^[' . $allowed . ']+$/D', $code ) ? $code : '';
}

/**
 * A family code as typed by a person, cleaned for lookup.
 *
 * @param mixed $code Typed code.
 * @return string Empty if it cannot be a family code.
 */
function chkm_normalize_household_code( $code ) {
	return chkm_normalize_code( $code, CHKM_HOUSEHOLD_CODE_LENGTH );
}

/**
 * A pickup code as typed by a person, cleaned for comparison.
 *
 * @param mixed $code Typed code.
 * @return string Empty if it cannot be a pickup code.
 */
function chkm_normalize_pickup_code( $code ) {
	$clean = chkm_normalize_code( $code, CHKM_PICKUP_CODE_LENGTH );
	return '' !== $clean ? $clean : chkm_normalize_code( $code, CHKM_PICKUP_CODE_OLD_LENGTH );
}

/**
 * Whether a typed pickup code matches the one handed out at check-in
 * (timing-safe, ignores case, spaces and dashes).
 *
 * @param mixed  $typed    Code the person typed at check-out.
 * @param string $expected Code stored with the check-in.
 * @return bool
 */
function chkm_pickup_code_matches( $typed, $expected ) {
	$typed    = chkm_normalize_pickup_code( $typed );
	$expected = chkm_normalize_pickup_code( $expected );
	return '' !== $typed && '' !== $expected && hash_equals( $expected, $typed );
}

/**
 * A phone number reduced to digits and an optional leading "+".
 *
 * @param mixed $phone Typed phone number.
 * @return string Empty if it has fewer than 7 or more than 15 digits.
 */
function chkm_normalize_phone( $phone ) {
	$phone  = trim( (string) $phone );
	$plus   = ( '' !== $phone && '+' === $phone[0] ) ? '+' : '';
	$digits = preg_replace( '/\D+/', '', $phone );
	if ( strlen( $digits ) < 7 || strlen( $digits ) > 15 ) {
		return '';
	}
	return $plus . $digits;
}

/** Contact methods a household can choose. */
function chkm_contact_methods() {
	return array( 'email', 'phone' );
}

/**
 * Kinds of organization. Only labels and suggested wording: every kind can run
 * every kind of event.
 *
 * @return array<string, string>
 */
function chkm_organization_types() {
	return array(
		'church'  => __( 'Church', 'checkmate-checkin' ),
		'school'  => __( 'School', 'checkmate-checkin' ),
		'daycare' => __( 'Daycare', 'checkmate-checkin' ),
		'club'    => __( 'Club or association', 'checkmate-checkin' ),
		'other'   => __( 'Other', 'checkmate-checkin' ),
	);
}

/** Kinds of member: a child is checked out by an adult, an adult checks themselves out. */
function chkm_member_types() {
	return array( 'child', 'adult' );
}

/**
 * A UTC "Y-m-d H:i:s" string from a local date and time typed in a form, or ''
 * if it can't be read.
 *
 * @param string        $local Local date and time, e.g. "2026-12-13T09:30".
 * @param \DateTimeZone $tz    The site's time zone.
 * @return string
 */
function chkm_local_to_utc( $local, \DateTimeZone $tz ) {
	$local = trim( (string) $local );
	if ( '' === $local ) {
		return '';
	}
	foreach ( array( 'Y-m-d\TH:i', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s' ) as $format ) {
		$dt     = \DateTime::createFromFormat( '!' . $format, $local, $tz );
		$errors = \DateTime::getLastErrors();
		if ( $dt && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) ) {
			$dt->setTimezone( new \DateTimeZone( 'UTC' ) );
			return $dt->format( 'Y-m-d H:i:s' );
		}
	}
	return '';
}

/**
 * A UTC "Y-m-d H:i:s" string as a local "Y-m-d\TH:i" value for a datetime-local input.
 *
 * @param string|null   $utc UTC date and time from the database.
 * @param \DateTimeZone $tz  The site's time zone.
 * @return string
 */
function chkm_utc_to_local_input( $utc, \DateTimeZone $tz ) {
	if ( empty( $utc ) ) {
		return '';
	}
	$dt = \DateTime::createFromFormat( 'Y-m-d H:i:s', (string) $utc, new \DateTimeZone( 'UTC' ) );
	if ( ! $dt ) {
		return '';
	}
	$dt->setTimezone( $tz );
	return $dt->format( 'Y-m-d\TH:i' );
}

/**
 * Text with line endings and edge spaces evened out, to compare with a sample.
 *
 * @param string $text Text.
 * @return string
 */
function chkm_normalize_sample( $text ) {
	return trim( preg_replace( '/[ \t]*(\r\n|\r|\n)[ \t]*/', "\n", (string) $text ) );
}

/**
 * A posted text field, or the sample when its "Use the sample text" box was
 * ticked and the field left empty.
 *
 * @param array  $post   Posted values (unslashed).
 * @param string $field  Text field name.
 * @param string $box    Checkbox field name.
 * @param string $sample Sample text.
 * @return string
 */
function chkm_text_or_sample( array $post, $field, $box, $sample ) {
	$text = (string) ( $post[ $field ] ?? '' );
	return ( '' === trim( $text ) && ! empty( $post[ $box ] ) ) ? $sample : $text;
}

/**
 * Keep CheckMate's own pages out of other sites' frames, so a hostile page
 * can't show them invisibly and trick a signed-in person into tapping
 * Check out or Urgent message (clickjacking). The site's own pages may still
 * frame them.
 */
function chkm_frame_headers() {
	if ( headers_sent() ) {
		return;
	}
	/**
	 * Filters the frame-ancestors sources allowed to show CheckMate's pages
	 * in a frame. Default "'self'". Add an origin, such as
	 * "'self' https://app.example.org", only for a wrapper you trust.
	 *
	 * @param string $sources Space-separated CSP sources.
	 */
	$sources = trim( (string) apply_filters( 'chkm_frame_ancestors', "'self'" ) );
	$sources = '' !== $sources ? preg_replace( '/[^A-Za-z0-9\'*:\/.\- ]/', '', $sources ) : "'self'";
	header( 'Content-Security-Policy: frame-ancestors ' . $sources, false );
	if ( "'self'" === $sources ) {
		header( 'X-Frame-Options: SAMEORIGIN', true );
	}
}
