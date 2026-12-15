<?php
/**
 * Registration payments through any payment page.
 *
 * CheckMate does not take money. An activity can name a payment page (Kindrid,
 * a giving page, PayPal, Square, Stripe Payment Links, any page that takes a
 * payment), and people who register see a "Pay now" button on their
 * confirmation page and in their confirmation message. Staff then tick "Paid"
 * on each registration once the payment shows up on the provider's side.
 *
 * Columns: events.payment_url, events.payment_note, registrations.paid_at
 * (UTC, NULL while unpaid) and registrations.paid_by (user id).
 *
 * @package CheckMate
 */

defined( 'ABSPATH' ) || exit;

/**
 * A payment page link as typed by staff: http(s) only, at most 255 characters.
 *
 * @param mixed $url Typed link.
 * @return string Clean link, or '' when it isn't a web address.
 */
function chkm_clean_payment_url( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	if ( ! preg_match( '#^https?://#i', $url ) ) {
		$url = 'https://' . $url;
	}
	$clean = esc_url_raw( $url, array( 'https', 'http' ) );
	$host  = (string) wp_parse_url( $clean, PHP_URL_HOST );
	if ( '' === $clean || strlen( $clean ) > 255 || false === strpos( $host, '.' ) ) {
		return '';
	}
	return $clean;
}

/**
 * Whether an activity asks people to pay on a payment page.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_event_takes_payment( $event ) {
	if ( function_exists( 'chkm_event_checkout_online' ) && chkm_event_checkout_online( $event ) ) {
		return true;
	}
	return 'link' === (string) ( $event->payment_method ?? 'link' ) && '' !== (string) ( $event->payment_url ?? '' );
}

/**
 * Whether staff have marked a registration as paid.
 *
 * @param object $reg Registration row.
 * @return bool
 */
function chkm_registration_is_paid( $reg ) {
	return ! empty( $reg->paid_at );
}

/**
 * The payment page to show a person for a registration: only for confirmed
 * registrations that are not marked paid yet.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 * @return string Link, or ''.
 */
function chkm_registration_payment_url( $event, $reg ) {
	if ( ! chkm_event_takes_payment( $event ) || 'confirmed' !== (string) $reg->status || chkm_registration_is_paid( $reg ) ) {
		return '';
	}
	// Stripe and PayPal start from the registration page, where the Pay button is.
	return chkm_event_checkout_online( $event ) ? chkm_registration_manage_url( $event, $reg ) : (string) $event->payment_url;
}

/**
 * Mark a registration paid or not paid.
 *
 * @param object   $reg    Registration row.
 * @param bool     $paid   True for paid.
 * @param int      $by     User who ticked it (0 for an online payment).
 * @param string   $via    staff, stripe or paypal.
 * @param string   $ref    The payment's id at Stripe or PayPal.
 * @param int|null $amount Cents paid online.
 * @return bool Whether it changed.
 */
function chkm_set_registration_paid( $reg, $paid, $by, $via = 'staff', $ref = '', $amount = null ) {
	global $wpdb;
	if ( chkm_registration_is_paid( $reg ) === (bool) $paid ) {
		return false;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
	$wpdb->update(
		chkm_table( 'registrations' ),
		array(
			'paid_at'     => $paid ? current_time( 'mysql', true ) : null,
			'paid_by'     => $paid ? (int) $by : 0,
			'paid_via'    => $paid ? (string) $via : '',
			'paid_ref'    => $paid ? mb_substr( (string) $ref, 0, 191 ) : '',
			'paid_amount' => $paid && null !== $amount ? (int) $amount : 0,
			'updated_at'  => current_time( 'mysql', true ),
		),
		array( 'id' => (int) $reg->id )
	);
	chkm_log(
		$paid ? 'registration_paid' : 'registration_unpaid',
		(int) $reg->workspace_id,
		'registration',
		(int) $reg->id,
		array(
			'event_id' => (int) $reg->event_id,
			'code'     => (string) $reg->confirmation_code,
			'via'      => $paid ? (string) $via : '',
			'amount'   => $paid && null !== $amount ? (int) $amount : 0,
		)
	);
	return true;
}

/**
 * The "Pay now" box on a person's registration page.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 * @param string $state For Stripe and PayPal: how a payment just went (chkm_finish_checkout()).
 */
function chkm_render_registration_payment( $event, $reg, $state = '' ) {
	if ( ! chkm_event_takes_payment( $event ) || 'confirmed' !== (string) $reg->status ) {
		return;
	}
	if ( chkm_event_checkout_online( $event ) ) {
		chkm_render_checkout_box( $event, $reg, $state );
		return;
	}
	?>
	<div class="chkm-payment">
		<?php if ( chkm_registration_is_paid( $reg ) ) : ?>
			<p class="chkm-paid"><?php esc_html_e( 'Payment received. Thank you!', 'checkmate-checkin' ); ?></p>
		<?php else : ?>
			<p><strong><?php esc_html_e( 'Payment', 'checkmate-checkin' ); ?></strong></p>
			<?php if ( '' !== (string) $event->payment_note ) : ?>
				<p><?php echo esc_html( $event->payment_note ); ?></p>
			<?php endif; ?>
			<p><a class="chkm-button chkm-pay" href="<?php echo esc_url( $event->payment_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Pay now', 'checkmate-checkin' ); ?></a></p>
			<p class="chkm-note">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: confirmation code */
						__( 'Opens the payment page in a new tab. If it asks for a note, add your confirmation code %s. Staff mark your registration paid once the payment comes in.', 'checkmate-checkin' ),
						$reg->confirmation_code
					)
				);
				?>
			</p>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * The Paid cell of the staff registrations table: a tick form for staff who
 * manage registrations, plain text for the others.
 *
 * @param object $event  Event row.
 * @param object $reg    Registration row.
 * @param bool   $manage Whether the viewer manages registrations.
 */
function chkm_render_registration_paid_cell( $event, $reg, $manage ) {
	$paid = chkm_registration_is_paid( $reg );
	$when = $paid ? wp_date( get_option( 'date_format' ), strtotime( $reg->paid_at . ' UTC' ) ) : '';
	$via  = array(
		'stripe' => 'Stripe',
		'paypal' => 'PayPal',
	);
	if ( $paid && isset( $via[ (string) ( $reg->paid_via ?? '' ) ] ) ) {
		/* translators: 1: date, 2: Stripe or PayPal, 3: amount */
		$when = sprintf( __( '%1$s, %2$s %3$s', 'checkmate-checkin' ), $when, $via[ $reg->paid_via ], (int) $reg->paid_amount > 0 ? chkm_format_money( (int) $reg->paid_amount ) : '' );
	}
	if ( ! $manage || 'cancelled' === $reg->status ) {
		echo esc_html( $paid ? $when : '' );
		return;
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-paid-form">
		<input type="hidden" name="action" value="chkm_registration_paid">
		<input type="hidden" name="registration_id" value="<?php echo esc_attr( (string) $reg->id ); ?>">
		<input type="hidden" name="paid" value="<?php echo $paid ? '0' : '1'; ?>">
		<?php wp_nonce_field( 'chkm_registration_paid' ); ?>
		<?php chkm_in_app_field(); ?>
		<label>
			<input type="checkbox" <?php checked( $paid ); ?> onchange="this.form.submit()">
			<?php echo esc_html( $paid ? $when : __( 'Paid', 'checkmate-checkin' ) ); ?>
		</label>
		<noscript><button type="submit" class="button button-small"><?php echo $paid ? esc_html__( 'Not paid', 'checkmate-checkin' ) : esc_html__( 'Mark paid', 'checkmate-checkin' ); ?></button></noscript>
	</form>
	<?php
}

add_action( 'admin_post_chkm_registration_paid', 'chkm_handle_registration_paid' );
/**
 * Form handler: staff tick or untick Paid on a registration.
 */
function chkm_handle_registration_paid() {
	check_admin_referer( 'chkm_registration_paid' );
	$reg   = chkm_get_registration( isset( $_POST['registration_id'] ) ? absint( $_POST['registration_id'] ) : 0 );
	$event = $reg ? chkm_get_event( $reg->event_id ) : null;
	chkm_require_event_permission( 'manage_registrations', $event );
	$paid    = ! empty( $_POST['paid'] );
	$changed = $reg && 'cancelled' !== $reg->status && chkm_set_registration_paid( $reg, $paid, get_current_user_id() );
	wp_safe_redirect(
		chkm_events_admin_url(
			array(
				'action'      => 'edit',
				'event'       => $event ? $event->id : 0,
				'chkm_notice' => $changed ? ( $paid ? 'reg_paid' : 'reg_unpaid' ) : 'reg_paid_same',
			)
		) . '#chkm-registrations'
	);
	exit;
}
