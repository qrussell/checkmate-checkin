<?php
/**
 * Hand a staff phone to a parent: for a while the phone is a self check-in
 * kiosk for one activity, and a PIN brings the staff member back.
 *
 * Staff tap "Hand to a parent" on an activity. The phone keeps a signed
 * cookie (user, activity, door room, expiry). While it is there, WordPress
 * treats the requests as signed out (determine_current_user), and the app
 * acts as a self check-in station for that activity only (a station row
 * that lives only for the request, id 0). The parent checks in with their
 * family code, pass or the guest form; nothing of the staff member's own is
 * reachable. Back to staff takes the staff member's PIN, kept hashed in their
 * user meta; signing in again also ends it.
 *
 * Children checked in this way count as received at the door when the phone
 * was at a room's door (the room chosen under "I'm at the door of"), and
 * wait for the door scan otherwise.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CHKM_HANDOVER_COOKIE', 'chkm_handover' );

/** How long a hand-over lasts at most. */
define( 'CHKM_HANDOVER_TTL', 12 * HOUR_IN_SECONDS );

/** User meta with the hash of a staff member's hand-over PIN. */
define( 'CHKM_HANDOVER_PIN_META', 'chkm_handover_pin' );

/**
 * The signed cookie value for a hand-over.
 *
 * @param array{u: int, e: int, r: int, x: int, t: string} $data User, event, door room, expiry, sign-in session.
 * @return string
 */
function chkm_handover_sign( array $data ) {
	$body = rtrim( strtr( base64_encode( (string) wp_json_encode( $data ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a signed cookie, not code.
	return $body . '.' . hash_hmac( 'sha256', $body, wp_salt( 'auth' ) );
}

/**
 * The hand-over in a cookie value, when its signature and time hold.
 *
 * @param string $value Cookie value.
 * @return array{u: int, e: int, r: int, x: int, t: string}|null
 */
function chkm_handover_read( $value ) {
	$parts = explode( '.', (string) $value );
	if ( 2 !== count( $parts ) || ! hash_equals( hash_hmac( 'sha256', $parts[0], wp_salt( 'auth' ) ), $parts[1] ) ) {
		return null;
	}
	$data = json_decode( (string) base64_decode( strtr( $parts[0], '-_', '+/' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- our own signed cookie.
	if ( ! is_array( $data ) || empty( $data['u'] ) || empty( $data['e'] ) || (int) ( $data['x'] ?? 0 ) < time() ) {
		return null;
	}
	return array(
		'u' => (int) $data['u'],
		'e' => (int) $data['e'],
		'r' => (int) ( $data['r'] ?? 0 ),
		'x' => (int) $data['x'],
		't' => (string) ( $data['t'] ?? '' ),
	);
}

/**
 * A short fingerprint of this browser's sign-in session, so a hand-over only
 * holds for the sign-in it started under. Signing in again makes a new
 * session, which ends the hand-over even when its cookie could not be
 * cleared (a SameSite=Strict cookie is not sent back from Google's sign-in).
 *
 * @return string
 */
function chkm_handover_session() {
	$token = wp_get_session_token();
	return '' === $token ? '' : substr( hash_hmac( 'sha256', $token, wp_salt( 'auth' ) ), 0, 16 );
}

/**
 * Set or clear the hand-over cookie.
 *
 * @param string $value Signed value, or '' to clear.
 */
function chkm_set_handover_cookie( $value ) {
	if ( headers_sent() ) {
		return;
	}
	setcookie(
		CHKM_HANDOVER_COOKIE,
		$value,
		array(
			'expires'  => '' === $value ? time() - DAY_IN_SECONDS : time() + CHKM_HANDOVER_TTL,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Strict',
		)
	);
	if ( '' === $value ) {
		unset( $_COOKIE[ CHKM_HANDOVER_COOKIE ] );
	}
}

/**
 * The hand-over this request is under, or null.
 *
 * @return array{u: int, e: int, r: int, x: int}|null
 */
function chkm_handover() {
	return $GLOBALS['chkm_handover'] ?? null;
}

add_filter( 'determine_current_user', 'chkm_handover_user', 30 );
/**
 * While a staff member's phone is handed to a parent, every request from it
 * is signed out, and the app acts as a kiosk for the activity.
 *
 * @param int|false $user_id User WordPress found from the sign-in cookie.
 * @return int|false
 */
function chkm_handover_user( $user_id ) {
	if ( ! $user_id || empty( $_COOKIE[ CHKM_HANDOVER_COOKIE ] ) ) {
		return $user_id;
	}
	$data = chkm_handover_read( sanitize_text_field( wp_unslash( $_COOKIE[ CHKM_HANDOVER_COOKIE ] ) ) );
	if ( ! $data || (int) $user_id !== $data['u'] ) {
		return $user_id;
	}
	if ( ! hash_equals( $data['t'], chkm_handover_session() ) ) {
		// Signed in again since the hand-over began: it is over.
		chkm_set_handover_cookie( '' );
		return $user_id;
	}
	$GLOBALS['chkm_handover'] = $data;
	unset( $GLOBALS['chkm_station_cache'] );
	return 0;
}

/**
 * The self check-in station a handed-over phone acts as, for this request only.
 *
 * @param array $data From chkm_handover_read().
 * @return object|null
 */
function chkm_handover_station( array $data ) {
	if ( ! function_exists( 'chkm_get_event' ) || ! function_exists( 'chkm_table' ) ) {
		return null;
	}
	$event = chkm_get_event( $data['e'] );
	$user  = get_userdata( $data['u'] );
	if ( ! $event || ! $user ) {
		return null;
	}
	return (object) array(
		'id'           => 0,
		'workspace_id' => (int) $event->workspace_id,
		'event_id'     => (int) $event->id,
		/* translators: %s: staff member's name */
		'label'        => sprintf( __( '%s\'s phone', 'checkmate-checkin' ), $user->display_name ),
		'mode'         => 'self',
		'permissions'  => '[]',
		'pin_hash'     => (string) get_user_meta( $data['u'], CHKM_HANDOVER_PIN_META, true ),
		'handover'     => true,
	);
}

/**
 * Whether children checked in during this hand-over count as received: the
 * phone was at a door of the activity.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_handover_at_door( $event ) {
	$data = chkm_handover();
	return $data && $data['r'] && (int) $event->id === $data['e'];
}

/**
 * Who received children checked in during a hand-over at a door.
 *
 * @return array{id: int, name: string}|null
 */
function chkm_handover_actor() {
	$data = chkm_handover();
	$user = $data ? get_userdata( $data['u'] ) : null;
	return $user ? array(
		'id'   => (int) $user->ID,
		'name' => (string) $user->display_name,
	) : null;
}

add_action( 'wp_login', 'chkm_handover_end_on_sign_in' );
add_action( 'wp_logout', 'chkm_handover_end_on_sign_in' );
/**
 * Signing in again ends a hand-over (the way back when the PIN is forgotten),
 * and so does signing out. The cookie is cleared even when this request did
 * not carry it: coming back from Google's sign-in, a SameSite=Strict cookie
 * is not sent, but it would be on the next page.
 */
function chkm_handover_end_on_sign_in() {
	chkm_set_handover_cookie( '' );
}

/**
 * Check the PIN of a hand-over, with a limit on wrong tries.
 *
 * @param array  $data From chkm_handover().
 * @param string $pin  Typed PIN.
 * @return string ok, wrong or locked.
 */
function chkm_handover_check_pin( array $data, $pin ) {
	$key   = 'chkm_handover_pin_' . (int) $data['u'];
	$tries = (int) get_transient( $key );
	if ( $tries >= 5 ) {
		return 'locked';
	}
	$hash = (string) get_user_meta( $data['u'], CHKM_HANDOVER_PIN_META, true );
	if ( '' !== $hash && wp_check_password( (string) $pin, $hash ) ) {
		delete_transient( $key );
		return 'ok';
	}
	set_transient( $key, $tries + 1, 15 * MINUTE_IN_SECONDS );
	return 'wrong';
}

/**
 * Whether the signed-in person may hand their phone to a parent for an
 * activity: they check people in there, and it is open.
 *
 * @param object|null $event Event row.
 * @return bool
 */
function chkm_may_hand_over( $event ) {
	return $event && is_user_logged_in() && ! chkm_handover() && chkm_can_in_event( 'run_station', $event ) && chkm_checkin_is_open( $event );
}

/**
 * Address of the hand-over screen for an activity.
 *
 * @param object $event Event row.
 * @return string
 */
function chkm_handover_url( $event ) {
	return chkm_app_url(
		array(
			's'     => 'handover',
			'event' => (int) $event->id,
		)
	);
}

/**
 * Start a hand-over (form handler op start_handover in chkm_handle_app()).
 *
 * @param array $post Posted fields.
 * @return string '' when started (the caller redirects into the kiosk), or a message key.
 */
function chkm_start_handover( array $post ) {
	$event = chkm_get_event( absint( $post['event'] ?? 0 ) );
	if ( ! chkm_may_hand_over( $event ) ) {
		return 'not_found';
	}
	$uid  = get_current_user_id();
	$pin  = (string) ( $post['pin'] ?? '' );
	$has  = '' !== (string) get_user_meta( $uid, CHKM_HANDOVER_PIN_META, true );
	$want = '' !== $pin || ! $has;
	if ( $want ) {
		if ( ! chkm_station_pin_ok( $pin ) ) {
			return 'handover_pin';
		}
		if ( (string) ( $post['pin2'] ?? '' ) !== $pin ) {
			return 'pin_mismatch';
		}
		update_user_meta( $uid, CHKM_HANDOVER_PIN_META, wp_hash_password( $pin ) );
	}
	$room = chkm_door_room( $event );
	chkm_set_handover_cookie(
		chkm_handover_sign(
			array(
				'u' => $uid,
				'e' => (int) $event->id,
				'r' => $room ? (int) $room->id : 0,
				'x' => time() + CHKM_HANDOVER_TTL,
				't' => chkm_handover_session(),
			)
		)
	);
	chkm_log( 'handover_started', (int) $event->workspace_id, 'event', (int) $event->id, array( 'room' => $room ? (int) $room->id : 0 ) );
	return '';
}

/**
 * The hand-over screen: what happens, the PIN (chosen once per person), and
 * the button.
 */
function chkm_render_app_handover() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only routing.
	$event = isset( $_GET['event'] ) ? chkm_get_event( absint( $_GET['event'] ) ) : null;
	if ( ! chkm_may_hand_over( $event ) ) {
		echo '<p class="chkm-alert" role="status">' . esc_html( chkm_app_messages()['not_found'][1] ) . '</p>';
		return;
	}
	$has  = '' !== (string) get_user_meta( get_current_user_id(), CHKM_HANDOVER_PIN_META, true );
	$room = chkm_door_room( $event );
	?>
	<h1><?php esc_html_e( 'Hand to a parent', 'checkmate-checkin' ); ?></h1>
	<p class="chkm-meta"><?php echo esc_html( $event->title ); ?></p>
	<p><?php esc_html_e( 'Your phone becomes a check-in screen for this activity only. The parent checks in with their family code, their pass or the guest form, and can\'t open anything else.', 'checkmate-checkin' ); ?></p>
	<?php if ( chkm_event_door_check( $event ) ) : ?>
		<p class="chkm-panel chkm-handover-door">
			<?php
			if ( $room ) {
				/* translators: %s: room name */
				echo esc_html( sprintf( __( 'You are at the door of %s: children checked in here count as received (In class).', 'checkmate-checkin' ), $room->name ) );
			} elseif ( chkm_door_required( $event ) ) {
				esc_html_e( 'No door chosen on this phone: children checked in here wait for the door scan. To count them as received, choose your room under "I\'m at the door of" on Who\'s here first.', 'checkmate-checkin' );
			} else {
				esc_html_e( 'The door scan is optional for this activity: children checked in here count as in class.', 'checkmate-checkin' );
			}
			?>
		</p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
		<input type="hidden" name="action" value="chkm_app">
		<input type="hidden" name="op" value="start_handover">
		<input type="hidden" name="event" value="<?php echo (int) $event->id; ?>">
		<?php wp_nonce_field( 'chkm_app' ); ?>
		<?php if ( ! $has ) : ?>
			<p><?php esc_html_e( 'Choose a PIN of 4 to 8 digits. You type it to get your phone back. It is the same on all your phones until you change it.', 'checkmate-checkin' ); ?></p>
		<?php else : ?>
			<details class="chkm-add"><summary><?php esc_html_e( 'Change my PIN', 'checkmate-checkin' ); ?></summary>
		<?php endif; ?>
		<label><span><?php esc_html_e( 'PIN', 'checkmate-checkin' ); ?></span>
			<input type="password" name="pin" inputmode="numeric" pattern="[0-9]{4,8}" autocomplete="off"<?php echo $has ? '' : ' required'; ?>></label>
		<label><span><?php esc_html_e( 'PIN again', 'checkmate-checkin' ); ?></span>
			<input type="password" name="pin2" inputmode="numeric" pattern="[0-9]{4,8}" autocomplete="off"<?php echo $has ? '' : ' required'; ?>></label>
		<?php if ( $has ) : ?>
			</details>
		<?php endif; ?>
		<button type="submit" class="chkm-button chkm-button-in"><?php esc_html_e( 'Hand to a parent now', 'checkmate-checkin' ); ?></button>
	</form>
	<?php
}

/**
 * The hand-over's link in an activity's staff bar.
 *
 * @param object $event Event row.
 */
function chkm_render_handover_link( $event ) {
	if ( empty( $GLOBALS['chkm_in_app'] ) || ! chkm_may_hand_over( $event ) ) {
		return;
	}
	echo '<a class="chkm-chip chkm-chip-handover" href="' . esc_url( chkm_handover_url( $event ) ) . '"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span> ' . esc_html__( 'Hand to a parent', 'checkmate-checkin' ) . '</a>';
}

/**
 * Leaving a hand-over: the PIN form (station exit screen for a handed-over phone).
 */
function chkm_render_handover_exit() {
	?>
	<h1><?php esc_html_e( 'Back to staff', 'checkmate-checkin' ); ?></h1>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
		<input type="hidden" name="action" value="chkm_app">
		<input type="hidden" name="op" value="exit_station">
		<label><span><?php esc_html_e( 'Your PIN', 'checkmate-checkin' ); ?></span>
			<input type="password" name="pin" inputmode="numeric" autocomplete="off" required autofocus></label>
		<button type="submit" class="chkm-button"><?php esc_html_e( 'Back to staff', 'checkmate-checkin' ); ?></button>
	</form>
	<p class="chkm-note"><?php esc_html_e( 'Forgot your PIN? Sign in again with your account: that ends the hand-over too.', 'checkmate-checkin' ); ?> <a href="<?php echo esc_url( wp_login_url( chkm_app_url() ) ); ?>"><?php esc_html_e( 'Sign in', 'checkmate-checkin' ); ?></a></p>
	<?php
}
