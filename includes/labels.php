<?php
/**
 * Name labels: label sizes, what each label says, and printing with QZ Tray.
 *
 * Labels are drawn in the browser (assets/labels.js) from the data here, so
 * the on-screen preview is exactly what prints. A station prints them one of
 * two ways, chosen on the device itself and kept in its browser:
 *
 * - the browser's print dialog, which Chrome's kiosk printing skips, sending
 *   straight to the default printer;
 * - QZ Tray, a small free app on the station computer, which lists printers
 *   and prints silently to the one the device chose. QZ Tray asks before a
 *   site may print unless the site signs its requests: the site keeps its
 *   own key and self-signed certificate (made on first use), staff put the
 *   certificate in QZ Tray once, and the site signs for stations and people
 *   who run check-in.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding the QZ Tray certificate and its private key. */
define( 'CHKM_QZ_OPTION', 'chkm_qz_signing' );

/** The longest QZ Tray request the site will sign, in bytes. */
define( 'CHKM_QZ_MAX_SIGN', 65536 );

/**
 * Label sizes a device can choose, in inches (width x height as the label is
 * read). The first is the default.
 *
 * @return array<string, array{label: string, w: float, h: float}>
 */
function chkm_label_sizes() {
	return array(
		'in225x125' => array(
			'label' => __( '2.25 × 1.25 in (DYMO 30334, most name badge rolls)', 'checkmate-checkin' ),
			'w'     => 2.25,
			'h'     => 1.25,
		),
		'in35x1125' => array(
			'label' => __( '3.5 × 1.125 in (DYMO 30252 address labels)', 'checkmate-checkin' ),
			'w'     => 3.5,
			'h'     => 1.125,
		),
		'in4x2'     => array(
			'label' => __( '4 × 2 in (Zebra, Rollo and other 4 inch printers)', 'checkmate-checkin' ),
			'w'     => 4.0,
			'h'     => 2.0,
		),
		'mm62x29'   => array(
			'label' => __( '62 × 29 mm (Brother DK-11209)', 'checkmate-checkin' ),
			'w'     => round( 62 / 25.4, 4 ),
			'h'     => round( 29 / 25.4, 4 ),
		),
		'mm62x40'   => array(
			'label' => __( '62 × 40 mm (Brother 62 mm continuous roll, DK-22205)', 'checkmate-checkin' ),
			'w'     => round( 62 / 25.4, 4 ),
			'h'     => round( 40 / 25.4, 4 ),
		),
		'mm90x29'   => array(
			'label' => __( '90 × 29 mm (Brother DK-11201 address labels)', 'checkmate-checkin' ),
			'w'     => round( 90 / 25.4, 4 ),
			'h'     => round( 29 / 25.4, 4 ),
		),
		'mm62x100'  => array(
			'label' => __( '62 × 100 mm (Brother DK-11202)', 'checkmate-checkin' ),
			'w'     => round( 62 / 25.4, 4 ),
			'h'     => round( 100 / 25.4, 4 ),
		),
	);
}

/**
 * What each label of a check-in says: one per child (name, room, activity,
 * date, alerts, pickup code, card) and a pickup stub for the adult (code and
 * date only, so it shows nothing about the child or where they are).
 * Private notes are never on a label.
 *
 * @param object $event  Event row.
 * @param array  $result A check-in result.
 * @return array<int, array<string, string>>
 */
function chkm_label_items( $event, array $result ) {
	$rows    = chkm_get_attendance_rows( $result['ids'] ?? array() );
	$members = chkm_get_members_by_ids( array_filter( array_map( 'absint', wp_list_pluck( $rows, 'member_id' ) ) ) );
	$date    = wp_date( get_option( 'date_format' ), null, chkm_site_timezone() );
	$code    = (string) ( $result['pickup_code'] ?? '' );
	$rooms   = array();
	$items   = array();
	foreach ( $rows as $row ) {
		if ( 'child' !== $row->member_type ) {
			continue;
		}
		$member = ! empty( $row->member_id ) ? ( $members[ (int) $row->member_id ] ?? null ) : null;
		$room   = '';
		if ( ! empty( $row->room_id ) ) {
			if ( ! array_key_exists( (int) $row->room_id, $rooms ) ) {
				$rooms[ (int) $row->room_id ] = chkm_get_room( (int) $row->room_id );
			}
			$room = $rooms[ (int) $row->room_id ] ? (string) $rooms[ (int) $row->room_id ]->name : '';
		}
		$items[] = array(
			'kind'  => 'child',
			'name'  => (string) $row->member_name,
			'room'  => $room,
			'event' => (string) $event->title,
			'date'  => (string) $date,
			'alert' => $member ? (string) $member->alerts : '',
			'code'  => $code,
			'card'  => '' !== (string) ( $row->card_number ?? '' ) ? chkm_card_label( $row->card_number ) : '',
		);
	}
	if ( '' !== $code && $items ) {
		$items[] = array(
			'kind' => 'stub',
			'date' => (string) $date,
			'code' => $code,
		);
	}
	return $items;
}

/**
 * Settings and words for assets/labels.js.
 *
 * @return array<string, mixed>
 */
function chkm_labels_client_config() {
	$sizes = array();
	foreach ( chkm_label_sizes() as $key => $size ) {
		$sizes[] = array(
			'key'   => $key,
			'label' => $size['label'],
			'w'     => $size['w'],
			'h'     => $size['h'],
		);
	}
	return array(
		'sizes'   => $sizes,
		'ajax'    => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'chkm_qz' ),
		'qzSrc'   => CHKM_URL . 'assets/vendor/qz-tray.js?ver=2.3.0',
		'certUrl' => add_query_arg(
			array(
				'action' => 'chkm_qz_cert',
				'save'   => 1,
			),
			admin_url( 'admin-ajax.php' )
		),
		'i18n'    => array(
			'pickup'       => __( 'Pickup', 'checkmate-checkin' ),
			'stubNote'     => __( 'Show this to pick up your children.', 'checkmate-checkin' ),
			'sampleName'   => __( 'Sample Child', 'checkmate-checkin' ),
			'sampleRoom'   => __( 'Room', 'checkmate-checkin' ),
			'sampleEvent'  => __( 'Test label', 'checkmate-checkin' ),
			'sampleAlert'  => __( 'Peanut allergy', 'checkmate-checkin' ),
			'connecting'   => __( 'Connecting to QZ Tray…', 'checkmate-checkin' ),
			'connected'    => __( 'Connected to QZ Tray.', 'checkmate-checkin' ),
			'noQz'         => __( 'QZ Tray is not running on this computer. Install it from qz.io, start it, and try again.', 'checkmate-checkin' ),
			'noPrinter'    => __( 'Choose a printer first.', 'checkmate-checkin' ),
			'choose'       => __( 'Choose a printer', 'checkmate-checkin' ),
			'printing'     => __( 'Printing…', 'checkmate-checkin' ),
			'printed'      => __( 'Sent to the printer.', 'checkmate-checkin' ),
			/* translators: %s: error from QZ Tray */
			'failed'       => __( 'The labels did not print: %s', 'checkmate-checkin' ),
			/* translators: %s: printer name */
			'printTo'      => __( 'Prints to %s', 'checkmate-checkin' ),
			'printDialog'  => __( 'Opens the print dialog (Chrome kiosk printing skips it).', 'checkmate-checkin' ),
			'saved'        => __( 'Saved on this device.', 'checkmate-checkin' ),
			'autoprinting' => __( 'Printing labels…', 'checkmate-checkin' ),
		),
	);
}

/**
 * Whether the person or device here may use the site's QZ Tray signature:
 * a station, or someone who runs check-in somewhere.
 *
 * @return bool
 */
function chkm_qz_may_print() {
	if ( chkm_acting_station() ) {
		return true;
	}
	return is_user_logged_in() && (bool) chkm_workspace_ids_where( 'run_station' );
}

/**
 * The site's QZ Tray certificate and key, made on first use: a 2048-bit RSA
 * key and a self-signed certificate valid for ten years.
 *
 * @return array{cert: string, key: string}|null Null without PHP's OpenSSL.
 */
function chkm_qz_signing() {
	$saved = get_option( CHKM_QZ_OPTION );
	if ( is_array( $saved ) && ! empty( $saved['cert'] ) && ! empty( $saved['key'] ) ) {
		return $saved;
	}
	if ( ! function_exists( 'openssl_pkey_new' ) ) {
		return null;
	}
	$key = openssl_pkey_new(
		array(
			'private_key_bits' => 2048,
			'private_key_type' => OPENSSL_KEYTYPE_RSA,
		)
	);
	if ( ! $key ) {
		return null;
	}
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$dn   = array(
		'commonName'       => '' !== $host ? $host : 'CheckMate',
		'organizationName' => substr( 'CheckMate ' . get_bloginfo( 'name' ), 0, 64 ),
	);
	$csr  = openssl_csr_new( $dn, $key, array( 'digest_alg' => 'sha256' ) );
	$x509 = $csr ? openssl_csr_sign( $csr, null, $key, 3650, array( 'digest_alg' => 'sha256' ), random_int( 1, PHP_INT_MAX ) ) : false;
	if ( ! $x509 || ! openssl_x509_export( $x509, $cert ) || ! openssl_pkey_export( $key, $pem ) ) {
		return null;
	}
	$saved = array(
		'cert' => $cert,
		'key'  => $pem,
	);
	add_option( CHKM_QZ_OPTION, $saved, '', false );
	$stored = get_option( CHKM_QZ_OPTION ); // Another request may have made one first: use what was kept.
	return is_array( $stored ) && ! empty( $stored['cert'] ) ? $stored : $saved;
}

/**
 * Sign a QZ Tray request with the site's key (SHA-512, as labels.js asks).
 *
 * @param string $data The text QZ Tray asked to have signed.
 * @return string Base64 signature, or '' when it cannot be signed.
 */
function chkm_qz_sign( $data ) {
	$data = (string) $data;
	if ( '' === $data || strlen( $data ) > CHKM_QZ_MAX_SIGN ) {
		return '';
	}
	$signing = chkm_qz_signing();
	if ( ! $signing ) {
		return '';
	}
	$key = openssl_pkey_get_private( $signing['key'] );
	if ( ! $key || ! openssl_sign( $data, $signature, $key, OPENSSL_ALGO_SHA512 ) ) {
		return '';
	}
	return base64_encode( $signature ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- QZ Tray expects a base64 signature.
}

add_action( 'wp_ajax_chkm_qz_cert', 'chkm_handle_qz_cert' );
add_action( 'wp_ajax_nopriv_chkm_qz_cert', 'chkm_handle_qz_cert' );
/**
 * The site's QZ Tray certificate, as text (for labels.js) or as a file to
 * save as override.crt in QZ Tray's folder. The certificate is public; it
 * is only handed to stations and people who run check-in so the site's
 * printing stays out of sight of everyone else.
 */
function chkm_handle_qz_cert() {
	if ( ! chkm_qz_may_print() ) {
		status_header( 403 );
		exit;
	}
	$signing = chkm_qz_signing();
	if ( ! $signing ) {
		status_header( 404 );
		exit;
	}
	nocache_headers();
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Content-Type-Options: nosniff' );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only download of a public certificate.
	if ( ! empty( $_GET['save'] ) ) {
		header( 'Content-Disposition: attachment; filename="override.crt"' );
	}
	echo $signing['cert']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a PEM certificate served as text/plain.
	exit;
}

add_action( 'wp_ajax_chkm_qz_sign', 'chkm_handle_qz_sign' );
add_action( 'wp_ajax_nopriv_chkm_qz_sign', 'chkm_handle_qz_sign' );
/** Sign one QZ Tray request for a station or someone who runs check-in. */
function chkm_handle_qz_sign() {
	if ( ! check_ajax_referer( 'chkm_qz', 'nonce', false ) || ! chkm_qz_may_print() ) {
		status_header( 403 );
		exit;
	}
	$signature = chkm_qz_sign( (string) wp_unslash( $_POST['request'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- signed exactly as sent; never stored or shown.
	if ( '' === $signature ) {
		status_header( 400 );
		exit;
	}
	nocache_headers();
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo $signature; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- base64 text.
	exit;
}
