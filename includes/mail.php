<?php
/**
 * CheckMate's emails: written as plain text, sent as HTML in the app's look
 * (the logo and colors from includes/branding.php), with the plain text kept
 * as the alternative for mail apps that show text only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Send a CheckMate email. Same arguments as wp_mail(), and the organization
 * whose branding it carries.
 *
 * @param string|string[] $to          Recipients.
 * @param string          $subject     Subject.
 * @param string          $message     Plain text: blank lines between paragraphs, links on lines of their own.
 * @param string|string[] $headers     Extra headers.
 * @param string|string[] $attachments Files.
 * @param int             $org_id      Branding key: 0 for the site, an organization id, or minus a workspace id (chkm_branding_org_id()).
 * @param string          $qr          Text to show as a QR code where the message has a line CHKM_MAIL_QR ('' for none).
 * @return bool
 */
function chkm_mail( $to, $subject, $message, $headers = '', $attachments = array(), $org_id = 0, $qr = '' ) {
	if ( function_exists( 'chkm_practice_blocks_mail' ) && chkm_practice_blocks_mail( $to ) ) {
		// Practice: nothing leaves the site. Reported as sent, so practice runs like the real thing.
		return true;
	}
	/**
	 * Send CheckMate's emails as plain text only.
	 *
	 * @param bool $html Send HTML (default true).
	 */
	$png   = '' !== (string) $qr ? chkm_qr_png( (string) $qr, 8, 4 ) : '';
	$plain = chkm_mail_without_qr( (string) $message );
	$image = function ( $phpmailer ) use ( $png ) {
		$phpmailer->addStringEmbeddedImage( $png, 'chkm-qr', 'qr-code.png', 'base64', 'image/png' );
	};
	if ( ! apply_filters( 'chkm_html_email', true ) ) {
		if ( '' !== $png ) {
			$attach = function ( $phpmailer ) use ( $png ) {
				$phpmailer->addStringAttachment( $png, 'qr-code.png', 'base64', 'image/png' );
			};
			add_action( 'phpmailer_init', $attach );
			$sent = wp_mail( $to, $subject, $plain, $headers, $attachments );
			remove_action( 'phpmailer_init', $attach );
			return $sent;
		}
		return wp_mail( $to, $subject, $plain, $headers, $attachments );
	}
	$headers   = is_array( $headers ) ? $headers : array_filter( explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) ) );
	$headers[] = 'Content-Type: text/html; charset=UTF-8';
	$alt       = function ( $phpmailer ) use ( $plain ) {
		$phpmailer->AltBody = $plain; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's property.
	};
	add_action( 'phpmailer_init', $alt );
	if ( '' !== $png ) {
		add_action( 'phpmailer_init', $image );
	}
	$html = chkm_email_html( $subject, '' !== $png ? (string) $message : $plain, chkm_branding( $org_id ) );
	$sent = wp_mail( $to, $subject, $html, $headers, $attachments );
	remove_action( 'phpmailer_init', $image );
	remove_action( 'phpmailer_init', $alt );
	return $sent;
}

/** A line of its own in an email's text: where its QR code goes. */
define( 'CHKM_MAIL_QR', '{chkm-qr}' );

/**
 * An email's text with the QR code's place taken out.
 *
 * @param string $text Plain text.
 * @return string
 */
function chkm_mail_without_qr( $text ) {
	return preg_replace( "/\n*\\{chkm-qr\\}\n*/", "\n\n", (string) $text );
}

/**
 * The organization whose branding an event's emails carry.
 *
 * @param object|null $event Event row.
 * @return int
 */
function chkm_mail_org_for_event( $event ) {
	return $event ? chkm_branding_org_id( $event ) : 0;
}

/**
 * Plain text as email HTML: paragraphs, line breaks, links, and a link on a
 * line of its own as a button.
 *
 * @param string $text Plain text.
 * @param string $color Button color.
 * @param string $ink   Button text color.
 * @return string
 */
function chkm_email_body_html( $text, $color, $ink ) {
	$text  = str_replace( "\r\n", "\n", trim( (string) $text ) );
	$out   = '';
	$paras = preg_split( "/\n{2,}/", $text );
	foreach ( $paras as $para ) {
		$para = trim( $para );
		if ( '' === $para ) {
			continue;
		}
		if ( CHKM_MAIL_QR === $para ) {
			$out .= '<p style="margin:16px 0 20px;text-align:center;"><img src="cid:chkm-qr" width="200" height="200" alt="' . esc_attr__( 'QR code', 'checkmate-checkin' ) . '" style="display:inline-block;width:200px;height:200px;border:0;"></p>';
			continue;
		}
		if ( preg_match( '#^https?://\S+$#', $para ) ) {
			$out .= '<p style="margin:22px 0;text-align:center;"><a href="' . esc_url( $para ) . '" style="display:inline-block;padding:14px 28px;border-radius:12px;background:' . esc_attr( $color ) . ';color:' . esc_attr( $ink ) . ';font-weight:700;font-size:17px;text-decoration:none;">' . esc_html__( 'Open the link', 'checkmate-checkin' ) . '</a></p>'
				. '<p style="margin:-12px 0 20px;text-align:center;font-size:12px;color:#6b7280;word-break:break-all;">' . esc_html( $para ) . '</p>';
			continue;
		}
		if ( preg_match( '/^[A-Z0-9]{4,8}$/', $para ) ) {
			// A code on a line of its own (sign-in code, pickup code): big and easy to read.
			$out .= '<p style="margin:18px 0 22px;text-align:center;"><span style="display:inline-block;padding:12px 22px;border-radius:12px;border:2px dashed ' . esc_attr( $color ) . ';font-family:Menlo,Consolas,\'Courier New\',monospace;font-size:30px;font-weight:700;letter-spacing:6px;color:#1d2333;">' . esc_html( $para ) . '</span></p>';
			continue;
		}
		$html = esc_html( $para );
		$html = preg_replace_callback(
			'#https?://[^\s<]+#',
			function ( $m ) use ( $color ) {
				$url = html_entity_decode( $m[0], ENT_QUOTES );
				return '<a href="' . esc_url( $url ) . '" style="color:' . esc_attr( $color ) . ';word-break:break-all;">' . $m[0] . '</a>';
			},
			$html
		);
		$out .= '<p style="margin:0 0 16px;">' . nl2br( $html, false ) . '</p>';
	}
	return $out;
}

/**
 * A whole branded email: the logo or name on the brand's top bar color, the
 * message on a white card, the organization's name under it.
 *
 * @param string $subject Subject, for the <title>.
 * @param string $text    Plain text message.
 * @param array  $brand   From chkm_branding().
 * @return string
 */
function chkm_email_html( $subject, $text, array $brand ) {
	$head = '';
	if ( '' !== $brand['logo'] ) {
		$plate = '#ffffff' === $brand['header_ink'] ? 'background:#ffffff;border-radius:10px;padding:6px 12px;' : '';
		$head .= '<img src="' . esc_url( $brand['logo'] ) . '" alt="' . esc_attr( $brand['name'] ) . '" style="display:inline-block;max-width:200px;max-height:56px;border:0;vertical-align:middle;' . $plate . '">';
	}
	if ( '' === $brand['logo'] || $brand['show_name'] ) {
		$head .= '<span style="display:inline-block;vertical-align:middle;margin-left:' . ( '' !== $brand['logo'] ? '12px' : '0' ) . ';font-size:20px;font-weight:700;color:' . esc_attr( $brand['header_ink'] ) . ';">' . esc_html( $brand['name'] ) . '</span>';
	}
	$body = chkm_email_body_html( $text, $brand['primary'], $brand['primary_ink'] );
	$font = 'font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;';
	$html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light only"><title>' . esc_html( $subject ) . '</title></head>'
		. '<body style="margin:0;padding:0;background:#f4f6fb;' . $font . '">'
		. '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#f4f6fb;"><tr><td align="center" style="padding:24px 12px;">'
		. '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;">'
		. '<tr><td style="padding:16px 24px;background:' . esc_attr( $brand['header'] ) . ';border-radius:16px 16px 0 0;">' . $head . '</td></tr>'
		. '<tr><td style="padding:28px 24px 12px;background:#ffffff;border-radius:0 0 16px 16px;color:#1d2333;font-size:16px;line-height:1.55;' . $font . '">' . $body . '</td></tr>'
		. '<tr><td style="padding:16px 24px;text-align:center;color:#6b7280;font-size:12px;' . $font . '">' . esc_html( $brand['name'] ) . '</td></tr>'
		. '</table></td></tr></table></body></html>';
	/**
	 * Filter a CheckMate email's HTML.
	 *
	 * @param string $html    The email.
	 * @param string $text    The plain text it was made from.
	 * @param array  $brand   Logo, name and colors.
	 */
	return apply_filters( 'chkm_email_html', $html, $text, $brand );
}
