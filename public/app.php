<?php
/**
 * The CheckMate app: one page, phone first, that installs to the home screen
 * (web app manifest and service worker) and shows each person only the
 * screens their permissions allow:
 *
 * - Home: their workspaces as colored tiles, and upcoming activities.
 * - My household: the people in it, who may pick up, the family code.
 * - Check-in: an activity's check-in screen (the same one its QR code opens).
 * - Station: for people who run check-in, their activities, Who's here, and
 *   turning a shared tablet into a station (see includes/stations.php).
 * - Coordinator: today's and upcoming activities with counts and links.
 * - Users (from Home, for Administrators and CheckMate Managers): every
 *   account, approvals, access and locking (see public/app-users.php).
 *
 * It lives at /checkmate/app/, or on any page holding the [checkmate_app]
 * shortcode, which then shows the app full screen without the theme.
 * Workspaces and activities are managed in the app's Workspaces and
 * Activities screens (public/app-manage.php) or in wp-admin.
 *
 * The service worker caches only the app's styles, scripts, icons and an
 * offline notice, never a page with someone's data.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ---------------------------------------------------------------------------
// Routes and addresses
// ---------------------------------------------------------------------------

/** Raise when the app's routes change, so an update rebuilds rewrite rules. */
const CHKM_APP_ROUTES = '2';

add_action( 'init', 'chkm_register_app_rewrite' );
/** Route /checkmate/app/, its manifest and its service worker. */
function chkm_register_app_rewrite() {
	add_rewrite_rule( '^' . CHKM_URL_BASE . '/app/?$', 'index.php?chkm_app=shell', 'top' );
	add_rewrite_rule( '^' . CHKM_URL_BASE . '/app/manifest\.webmanifest$', 'index.php?chkm_app=manifest', 'top' );
	// The worker's address has no .js: hosts such as GoDaddy hand every *.js
	// address to their web server, which answers 404 before WordPress runs.
	add_rewrite_rule( '^' . CHKM_URL_BASE . '/app/sw/?$', 'index.php?chkm_app=sw', 'top' );
	// Phones that installed the worker from the old address update from it.
	add_rewrite_rule( '^' . CHKM_URL_BASE . '/app/sw\.js$', 'index.php?chkm_app=sw', 'top' );
	if ( CHKM_APP_ROUTES !== get_option( 'chkm_app_routes' ) ) {
		update_option( 'chkm_app_routes', CHKM_APP_ROUTES );
		update_option( 'chkm_flush_rewrites', 1 );
	}
}

add_filter(
	'query_vars',
	function ( $vars ) {
		$vars[] = 'chkm_app';
		return $vars;
	}
);

/**
 * The page that holds [checkmate_app], if there is a published one.
 *
 * @return int Page id, or 0.
 */
function chkm_app_page_id() {
	$id   = (int) get_option( 'chkm_app_page', 0 );
	$post = $id ? get_post( $id ) : null;
	return $post && 'publish' === $post->post_status && has_shortcode( (string) $post->post_content, 'checkmate_app' ) ? $id : 0;
}

add_action( 'save_post', 'chkm_remember_app_page', 10, 2 );
/**
 * Remember the page that holds [checkmate_app], so the app lives there.
 *
 * @param int     $post_id Post id.
 * @param WP_Post $post    Post.
 */
function chkm_remember_app_page( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || ! $post ) {
		return;
	}
	if ( 'publish' === $post->post_status && has_shortcode( (string) $post->post_content, 'checkmate_app' ) ) {
		update_option( 'chkm_app_page', (int) $post_id, false );
	} elseif ( (int) get_option( 'chkm_app_page', 0 ) === (int) $post_id ) {
		delete_option( 'chkm_app_page' );
	}
}

/**
 * The app's address, with screen arguments.
 *
 * @param array $args Query args (s for the screen, event, m for a message).
 * @return string
 */
function chkm_app_url( array $args = array() ) {
	$page = chkm_app_page_id();
	if ( $page ) {
		$url = get_permalink( $page );
	} elseif ( get_option( 'permalink_structure' ) ) {
		$url = home_url( user_trailingslashit( CHKM_URL_BASE . '/app' ) );
	} else {
		$url = add_query_arg( 'chkm_app', 'shell', home_url( '/' ) );
	}
	return $args ? add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), $url ) : $url;
}

/**
 * Address of the manifest or the service worker.
 *
 * @param string $which manifest or sw.
 * @return string
 */
function chkm_app_asset_url( $which ) {
	if ( get_option( 'permalink_structure' ) ) {
		return home_url( CHKM_URL_BASE . '/app/' . ( 'sw' === $which ? 'sw/' : 'manifest.webmanifest' ) );
	}
	return add_query_arg( 'chkm_app', $which, home_url( '/' ) );
}

/**
 * The path the app (and its service worker) covers.
 *
 * @return string
 */
function chkm_app_scope() {
	$path = (string) wp_parse_url( chkm_app_url(), PHP_URL_PATH );
	return '' !== $path ? trailingslashit( $path ) : '/';
}

add_action( 'template_redirect', 'chkm_maybe_render_app', 0 );
/** Serve the app, its manifest and its service worker. */
function chkm_maybe_render_app() {
	$which = (string) get_query_var( 'chkm_app' );
	if ( 'manifest' === $which ) {
		chkm_send_app_manifest();
	}
	if ( 'sw' === $which ) {
		chkm_send_app_service_worker();
	}
	$page = chkm_app_page_id();
	if ( ( 'shell' === $which || ( $page && is_page( $page ) ) ) && chkm_access_gate() ) {
		chkm_render_app_page();
	}
}

add_shortcode( 'checkmate_app', 'chkm_app_shortcode' );
/**
 * [checkmate_app]: the page holding it shows the app full screen (see
 * chkm_maybe_render_app()). Anywhere else it is a link to the app.
 *
 * @return string
 */
function chkm_app_shortcode() {
	if ( ! chkm_visitor_has_access() ) {
		return ''; // "QR codes only": no way in from an ordinary page.
	}
	return '<p><a class="button" href="' . esc_url( chkm_app_url() ) . '">' . esc_html__( 'Open the CheckMate app', 'checkmate-checkin' ) . '</a></p>';
}

/** The web app manifest. */
function chkm_send_app_manifest() {
	$icons    = chkm_app_icons()['icons'];
	$manifest = array(
		'name'             => chkm_organization_name(),
		'short_name'       => mb_substr( chkm_organization_name(), 0, 12 ),
		'description'      => __( 'Check-in, sign-ups and your household.', 'checkmate-checkin' ),
		'id'               => chkm_app_scope(),
		'start_url'        => chkm_app_url( chkm_manifest_pass() ),
		'scope'            => chkm_app_scope(),
		'display'          => 'standalone',
		'background_color' => '#f4f6fb',
		'theme_color'      => chkm_branding()['header'],
		'icons'            => $icons,
	);
	nocache_headers();
	header( 'Content-Type: application/manifest+json; charset=utf-8' );
	echo wp_json_encode( $manifest, JSON_UNESCAPED_SLASHES );
	exit;
}

/**
 * With "QR codes only", the installed app keeps the pass in its start
 * address, because a home screen app may not share the browser's cookies.
 * The app page asks for the manifest with the pass; a manifest fetched
 * without it has a plain start address.
 *
 * @return array Query args for the start address.
 */
function chkm_manifest_pass() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the pass is a secret of its own.
	$pass = isset( $_GET['p'] ) ? preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_GET['p'] ) ) : '';
	return chkm_qr_only() && chkm_pass_matches( $pass ) ? array( 'chkm_pass' => $pass ) : array();
}

/**
 * Address of the manifest, carrying the pass when "QR codes only" is on.
 *
 * @return string
 */
function chkm_app_manifest_url() {
	$url = chkm_app_asset_url( 'manifest' );
	return chkm_qr_only() ? add_query_arg( 'p', chkm_current_pass(), $url ) : $url;
}

/**
 * Address of one of the app's own files, versioned by the plugin version and
 * the file's time, so a changed file is never served from an old cache. The
 * page and the service worker use the same address, so the offline screen
 * finds its files in the cache.
 *
 * @param string $file File name under assets/.
 * @return string
 */
function chkm_app_file_url( $file ) {
	$time = @filemtime( CHKM_DIR . 'assets/' . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file just gets no time.
	return CHKM_URL . 'assets/' . $file . '?ver=' . CHKM_VERSION . ( $time ? '.' . $time : '' );
}

/** The service worker: caches the app's own files and an offline notice. */
function chkm_send_app_service_worker() {
	$files = array();
	foreach ( array( 'checkin.css', 'register.css', 'checkin-parts.css', 'account.css', 'app.css', 'ui.css', 'theme.js', 'loading.js', 'app.js', 'share.js', 'install.js', 'offline.js', 'register.js', 'push.js', 'app-icon-192.png' ) as $file ) {
		$files[] = chkm_app_file_url( $file );
	}
	$config = array(
		'cache'   => 'chkm-app-' . substr( md5( implode( ' ', $files ) ), 0, 12 ),
		'files'   => $files,
		'offline' => chkm_app_url( array( 's' => 'offline' ) ),
		'assets'  => CHKM_URL . 'assets/',
	);
	header( 'Content-Type: application/javascript; charset=utf-8' );
	header( 'Service-Worker-Allowed: /' );
	header( 'Cache-Control: no-cache' );
	echo 'self.CHKM = ' . wp_json_encode( $config, JSON_UNESCAPED_SLASHES ) . ";\n";
	echo file_get_contents( CHKM_DIR . 'assets/app-sw.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.Security.EscapeOutput.OutputNotEscaped -- the plugin's own script.
	exit;
}

// ---------------------------------------------------------------------------
// Who sees which screen
// ---------------------------------------------------------------------------

/**
 * The app's screens a person may open, in menu order, with their labels.
 *
 * @param bool $signed_in  Someone is signed in.
 * @param bool $runs       They may run a check-in station somewhere.
 * @param bool $coordinates They manage activities, registrations or reports somewhere.
 * @param array $more      Also: pass (they have a household), schedule (they
 *                         volunteer), signup (something is open for sign-up),
 *                         messages (conversations with staff or families).
 * @return array<string, string>
 */
function chkm_app_screens( $signed_in, $runs, $coordinates, array $more = array() ) {
	if ( ! $signed_in ) {
		return array();
	}
	$screens = array( 'home' => __( 'Home', 'checkmate-checkin' ) );
	if ( in_array( 'pass', $more, true ) ) {
		$screens['pass'] = __( 'My pass', 'checkmate-checkin' );
	}
	if ( in_array( 'schedule', $more, true ) ) {
		$screens['schedule'] = __( 'My schedule', 'checkmate-checkin' );
	}
	if ( in_array( 'signup', $more, true ) ) {
		$screens['signup'] = __( 'Sign up', 'checkmate-checkin' );
	}
	if ( in_array( 'messages', $more, true ) ) {
		$screens['messages'] = __( 'Messages', 'checkmate-checkin' );
	}
	$screens['household'] = __( 'Household', 'checkmate-checkin' );
	if ( $runs ) {
		$screens['station'] = __( 'Station', 'checkmate-checkin' );
	}
	if ( $runs || $coordinates ) {
		$screens['whoshere'] = __( "Who's here", 'checkmate-checkin' );
	}
	if ( $coordinates ) {
		$screens['coordinator'] = __( 'Coordinator', 'checkmate-checkin' );
	}
	$screens['menu'] = __( 'Menu', 'checkmate-checkin' );
	return $screens;
}

/**
 * The tab bar: at most five of the person's screens for the mode they are
 * in, ending with Menu, which holds the rest.
 *
 * @param array<string, string> $screens From chkm_app_screens().
 * @param string                $mode    family or serve.
 * @return array<string, string>
 */
function chkm_app_tabs( array $screens, $mode ) {
	if ( ! $screens ) {
		return array();
	}
	if ( 'serve' === $mode ) {
		$keys = array( 'station', 'whoshere', 'messages', 'coordinator', 'home' );
	} else {
		$keys = array( 'home', 'pass', 'messages', 'household', 'schedule', 'signup' );
	}
	$tabs = array();
	foreach ( $keys as $key ) {
		if ( isset( $screens[ $key ] ) && count( $tabs ) < 4 ) {
			$tabs[ $key ] = $screens[ $key ];
		}
	}
	if ( 'serve' === $mode && isset( $tabs['station'] ) ) {
		$tabs['station'] = __( 'Today', 'checkmate-checkin' );
	}
	$tabs['menu'] = $screens['menu'];
	return $tabs;
}

/**
 * The Dashicons class of a tab in the app's tab bar.
 *
 * @param string $screen Screen key from chkm_app_screens().
 * @return string
 */
function chkm_app_screen_icon( $screen ) {
	$icons = array(
		'home'        => 'dashicons-admin-home',
		'pass'        => 'dashicons-id',
		'schedule'    => 'dashicons-calendar-alt',
		'signup'      => 'dashicons-clipboard',
		'messages'    => 'dashicons-format-chat',
		'household'   => 'dashicons-groups',
		'station'     => 'dashicons-tablet',
		'coordinator' => 'dashicons-chart-bar',
		'whoshere'    => 'dashicons-groups',
		'menu'        => 'dashicons-menu',
	);
	return $icons[ $screen ] ?? 'dashicons-marker';
}

/** Permissions that open the Coordinator screen. */
function chkm_coordinator_permissions() {
	return array( 'manage_activities', 'manage_registrations', 'view_reports', 'send_alerts' );
}

/**
 * Whether the person (or station) may open an activity's check-in screen in
 * the app: a station's own activity, an activity of a workspace they belong
 * to, or one on the public "choose your event" list.
 *
 * @param object|null $event Event row.
 * @return bool
 */
function chkm_app_may_open_event( $event ) {
	if ( ! $event ) {
		return false;
	}
	$station = chkm_acting_station();
	if ( $station ) {
		return chkm_station_covers_event( $station, $event );
	}
	if ( ! is_user_logged_in() ) {
		return false;
	}
	return chkm_permissions_in( (int) $event->workspace_id ) || chkm_event_listed( $event );
}

/**
 * Open activities a person can check in to from Home: those of their
 * workspaces and those on the public list, soonest first.
 *
 * @return object[]
 */
function chkm_app_upcoming_events() {
	$mine = array_keys( chkm_user_workspace_permissions( get_current_user_id() ) );
	$list = array();
	foreach ( chkm_get_events( array( 'status' => 'open' ) ) as $event ) {
		$ws = chkm_event_workspace( $event );
		if ( chkm_workspace_is_closed( $ws ) ) {
			continue;
		}
		if ( in_array( (int) $event->workspace_id, $mine, true ) || chkm_event_listed( $event ) ) {
			$list[] = $event;
		}
	}
	usort(
		$list,
		function ( $a, $b ) {
			return strcmp( (string) $a->starts_at, (string) $b->starts_at );
		}
	);
	return $list;
}

// ---------------------------------------------------------------------------
// Form handler
// ---------------------------------------------------------------------------

add_action( 'admin_post_chkm_app', 'chkm_handle_app' );
add_action( 'admin_post_nopriv_chkm_app', 'chkm_handle_app' );
/** Form handler: set up a station on this device, or leave station mode. */
function chkm_handle_app() {
	$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked per operation below.
	$op   = sanitize_key( (string) ( $post['op'] ?? '' ) );
	$back = function ( $screen, $msg, array $more = array() ) {
		wp_safe_redirect( chkm_app_url( array_merge( array( 's' => $screen ), $more, array( 'm' => $msg ) ) ) );
		exit;
	};

	if ( 'exit_station' === $op ) {
		// Not signed in on a station: its cookie is SameSite=Strict, so no other site can post here with it.
		$station = chkm_acting_station();
		if ( ! $station ) {
			$back( 'home', '' );
		}
		if ( ! empty( $station->handover ) ) {
			// A staff phone handed to a parent: the staff member's PIN gives it back.
			$data  = chkm_handover();
			$check = chkm_handover_check_pin( $data, (string) ( $post['pin'] ?? '' ) );
			if ( 'ok' !== $check ) {
				$back( 'exit', 'locked' === $check ? 'handover_locked' : 'pin_wrong' );
			}
			chkm_set_handover_cookie( '' );
			wp_safe_redirect(
				chkm_app_url(
					array(
						's'     => 'checkin',
						'event' => (int) $data['e'],
						'm'     => 'handover_back',
					)
				)
			);
			exit;
		}
		$check = chkm_station_check_pin( $station, (string) ( $post['pin'] ?? '' ) );
		if ( 'ok' !== $check ) {
			$back( 'exit', 'locked' === $check ? 'pin_locked' : 'pin_wrong' );
		}
		chkm_revoke_station( (int) $station->workspace_id, (int) $station->id, 'station_exited' );
		chkm_set_station_cookie( '' );
		wp_safe_redirect( chkm_signin_url( chkm_app_url() ) );
		exit;
	}

	if ( 'start_handover' === $op ) {
		check_admin_referer( 'chkm_app' );
		$event = absint( $post['event'] ?? 0 );
		$msg   = chkm_start_handover( $post );
		if ( '' !== $msg ) {
			$back( 'handover', $msg, array( 'event' => $event ) );
		}
		wp_safe_redirect(
			chkm_app_url(
				array(
					's'     => 'checkin',
					'event' => $event,
				)
			)
		);
		exit;
	}

	if ( 'make_station' === $op ) {
		check_admin_referer( 'chkm_app' );
		$ws = chkm_get_workspace( absint( $post['workspace_id'] ?? 0 ) );
		if ( ! $ws || chkm_workspace_is_closed( $ws ) || ! chkm_can( 'run_station', (int) $ws->id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
		}
		if ( (string) ( $post['pin'] ?? '' ) !== (string) ( $post['pin2'] ?? '' ) ) {
			$back( 'station', 'pin_mismatch' );
		}
		$made = chkm_create_station(
			$ws,
			array(
				'label'        => $post['label'] ?? '',
				'mode'         => $post['mode'] ?? 'self',
				'event_id'     => $post['event_id'] ?? 0,
				'door_room_id' => $post['door_room_id'] ?? 0,
				'pin'          => $post['pin'] ?? '',
			)
		);
		if ( is_wp_error( $made ) ) {
			$back( 'station', 'station_' . $made->get_error_code() );
		}
		wp_logout();
		chkm_set_station_cookie( $made['token'] );
		wp_safe_redirect( chkm_app_url( array( 'm' => 'station_ready' ) ) );
		exit;
	}
	$back( 'home', '' );
}

/**
 * The app's messages.
 *
 * @return array<string, array{0: bool, 1: string}>
 */
function chkm_app_messages() {
	return array(
		'station_ready'    => array( true, __( 'This device is a station now. Nobody is signed in on it. Use the PIN to leave station mode.', 'checkmate-checkin' ) ),
		'pin_wrong'        => array( false, __( 'That PIN is not right.', 'checkmate-checkin' ) ),
		'pin_locked'       => array( false, __( 'Too many wrong PINs. Try again in 15 minutes, or ask an admin to revoke this station.', 'checkmate-checkin' ) ),
		'pin_mismatch'     => array( false, __( 'The two PINs are not the same.', 'checkmate-checkin' ) ),
		'station_pin'      => array( false, __( 'Choose a PIN of 4 to 8 digits.', 'checkmate-checkin' ) ),
		'station_event'    => array( false, __( 'That activity is not in this workspace.', 'checkmate-checkin' ) ),
		'station_mode'     => array( false, __( 'You can only set up a station with what you may do yourself.', 'checkmate-checkin' ) ),
		'station_db'       => array( false, __( 'The station could not be saved. Please try again.', 'checkmate-checkin' ) ),
		'not_found'        => array( false, __( 'That activity is not open to you here.', 'checkmate-checkin' ) ),
		'door_in'          => array( true, __( 'Thank you. Your children are marked In class.', 'checkmate-checkin' ) ),
		'door_none'        => array( false, __( 'Nobody was marked In class. Tick who is going in.', 'checkmate-checkin' ) ),
		'handover_pin'     => array( false, __( 'Choose a PIN of 4 to 8 digits.', 'checkmate-checkin' ) ),
		'handover_locked'  => array( false, __( 'Too many wrong PINs. Try again in 15 minutes, or sign in again with your account.', 'checkmate-checkin' ) ),
		'handover_back'    => array( true, __( 'Your phone is back in staff mode.', 'checkmate-checkin' ) ),
		'shift_accepted'   => array( true, __( 'Thank you. You are on the schedule.', 'checkmate-checkin' ) ),
		'shift_declined'   => array( true, __( 'Declined. The scheduler can see it.', 'checkmate-checkin' ) ),
		'shift_swap'       => array( true, __( 'Others who serve here can now take your shift. It stays yours until someone does, and you will get an email.', 'checkmate-checkin' ) ),
		'shift_taken'      => array( true, __( 'The shift is yours now. Thank you.', 'checkmate-checkin' ) ),
		'shift_gone'       => array( false, __( 'That shift has changed. Here is the schedule as it is now.', 'checkmate-checkin' ) ),
		'blockout_added'   => array( true, __( 'Saved. Schedulers will see you cannot serve then.', 'checkmate-checkin' ) ),
		'blockout_removed' => array( true, __( 'Removed.', 'checkmate-checkin' ) ),
		'blockout_date'    => array( false, __( 'Choose a date.', 'checkmate-checkin' ) ),
		'setup_done'       => array( true, __( 'CheckMate is set up. Your program is under My workspaces, and check-in opens on its day.', 'checkmate-checkin' ) ),
		'push_removed'     => array( true, __( 'Removed. That device gets no more notifications.', 'checkmate-checkin' ) ),
	);
}

// ---------------------------------------------------------------------------
// The page
// ---------------------------------------------------------------------------

/** Render the app page and stop. */
function chkm_render_app_page() {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow', true );
	header( 'Referrer-Policy: no-referrer', true );
	chkm_frame_headers();
	status_header( 200 );
	$GLOBALS['chkm_in_app'] = true;
	include CHKM_DIR . 'templates/app-page.php';
	exit;
}

/**
 * The screen to show and its menu.
 *
 * @return array{screen: string, menu: array<string, string>, station: object|null}
 */
function chkm_app_state() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only routing.
	$screen  = isset( $_GET['s'] ) ? sanitize_key( wp_unslash( $_GET['s'] ) ) : '';
	$station = chkm_acting_station();
	$uid     = get_current_user_id();
	$more    = array();
	if ( $uid && ! $station ) {
		if ( chkm_get_household_for_user( $uid ) ) {
			$more[] = 'pass';
		}
		if ( chkm_user_volunteers( $uid ) ) {
			$more[] = 'schedule';
		}
		if ( chkm_app_signup_events() ) {
			$more[] = 'signup';
		}
		if ( chkm_app_has_messages( $uid ) ) {
			$more[] = 'messages';
		}
	}
	$runs    = $uid && ! $station && chkm_workspace_ids_where( 'run_station' );
	$coord   = $uid && ! $station && chkm_workspace_ids_where( chkm_coordinator_permissions() );
	$screens = chkm_app_screens( (bool) $uid, $runs, $coord, $more );
	$mode    = '';
	if ( $uid && ! $station && 'offline' !== $screen ) {
		$mode = chkm_app_mode( $runs || $coord );
		// Only people who serve get the switch; everyone else is always "family".
		$GLOBALS['chkm_app_mode'] = ( $runs || $coord ) ? $mode : '';
	}
	$menu = chkm_app_tabs( $screens, $mode ? $mode : 'family' );
	if ( 'offline' === $screen ) {
		return array(
			'screen'  => 'offline',
			'menu'    => array(),
			'screens' => array(),
			'mode'    => '',
			'runs'    => false,
			'station' => null,
		);
	}
	if ( '' === $screen && 'serve' === $mode ) {
		// Opening the app in Serving mode starts at today's activities.
		$screen = $runs ? 'station' : 'coordinator';
	}
	if ( $station ) {
		$screen = in_array( $screen, array( 'checkin', 'exit' ), true ) ? $screen : 'station_home';
	} elseif ( 'messages' === $screen && ( $uid || chkm_app_request_has_reply_key() ) ) {
		// A family's reply link works signed out; signed in, the screen checks access itself.
		$screen = 'messages';
	} elseif ( ! $uid ) {
		$screen = 'signin';
	} elseif ( 'workspaces' === $screen && chkm_app_may_manage_workspaces() ) {
		// Reached from Home, not the tab bar (see chkm_render_app_manage_links()).
		$screen = 'workspaces';
	} elseif ( 'setup' === $screen && chkm_may_run_setup() ) {
		// Reached from Home's checklist (see admin/setup.php).
		$screen = 'setup';
	} elseif ( 'users' === $screen && chkm_may_manage_users() ) {
		// Reached from Home (see chkm_render_app_user_links()).
		$screen = 'users';
	} elseif ( 'handover' === $screen ) {
		// Reached from an activity's staff bar (see includes/handover.php); it checks access itself.
		$screen = 'handover';
	} elseif ( 'practice' === $screen ) {
		// Reached from Home (see chkm_render_practice_home_card()); it lists only what the person may use.
		$screen = 'practice';
	} elseif ( 'notifications' === $screen ) {
		// Reached from Home and the account page (see public/app-push.php).
		$screen = 'notifications';
	} elseif ( 'workspace' === $screen ) {
		// Where a workspace link lands (see includes/workspace-link.php); it checks access itself.
		$screen = 'workspace';
	} elseif ( 'alert' === $screen && chkm_app_may_send_alerts() ) {
		// Reached from Coordinator and Who's here (see public/app-alerts.php).
		$screen = 'alert';
	} elseif ( 'classes' === $screen && $uid && chkm_roster_workspaces() ) {
		// Reached from Menu, Who's here and a workspace's Classes tab (see includes/rosters.php).
		$screen = 'classes';
	} elseif ( 'activities' === $screen && chkm_app_may_manage_activities() ) {
		// Reached from Coordinator and the Workspaces screen.
		$screen = 'activities';
	} elseif ( 'door' === $screen ) {
		// A classroom door QR (see includes/door-room.php); it checks the QR's key itself.
		$screen = 'door';
	} elseif ( 'doorposters' === $screen ) {
		// From a workspace's Rooms tab; it checks access itself.
		$screen = 'doorposters';
	} elseif ( 'checkin' !== $screen && ! isset( $screens[ $screen ] ) ) {
		$screen = 'home';
	}
	return array(
		'screen'  => $screen,
		'menu'    => $menu,
		'screens' => $screens,
		'mode'    => ( $runs || $coord ) ? $mode : '',
		'runs'    => (bool) $runs,
		'station' => $station,
	);
}

/**
 * The body of the current screen.
 *
 * @param array $state From chkm_app_state().
 */
function chkm_render_app_screen( array $state ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only message key.
	$msg      = isset( $_GET['m'] ) ? sanitize_key( wp_unslash( $_GET['m'] ) ) : '';
	$messages = chkm_app_messages() + chkm_practice_messages();
	if ( isset( $messages[ $msg ] ) ) {
		printf( '<p class="%1$s" role="status">%2$s</p>', $messages[ $msg ][0] ? 'chkm-ok' : 'chkm-alert', esc_html( $messages[ $msg ][1] ) );
	}
	switch ( $state['screen'] ) {
		case 'offline':
			echo '<div id="chkm-offline-app">';
			echo '<h1>' . esc_html__( 'You are offline', 'checkmate-checkin' ) . '</h1>';
			echo '<p>' . esc_html__( 'Check-in and sign-up need a connection. This page will work again when you are back online.', 'checkmate-checkin' ) . '</p>';
			echo '</div>';
			break;
		case 'pass':
			chkm_render_app_pass();
			break;
		case 'schedule':
			chkm_render_app_schedule();
			break;
		case 'signup':
			chkm_render_app_signup();
			break;
		case 'signin':
			echo '<div class="chkm-account">';
			chkm_render_signin( chkm_app_url(), '', false );
			echo '</div>';
			break;
		case 'household':
			echo '<h1>' . esc_html__( 'My household', 'checkmate-checkin' ) . '</h1>';
			chkm_render_household_manager( chkm_app_url( array( 's' => 'household' ) ) );
			break;
		case 'checkin':
			chkm_render_app_checkin();
			break;
		case 'station':
			chkm_render_app_station();
			break;
		case 'coordinator':
			chkm_render_app_coordinator();
			break;
		case 'workspaces':
			chkm_render_app_workspaces();
			break;
		case 'workspace':
			chkm_render_app_workspace();
			break;
		case 'practice':
			chkm_render_app_practice();
			break;
		case 'activities':
			chkm_render_app_activities();
			break;
		case 'classes':
			chkm_render_app_classes();
			break;
		case 'alert':
			chkm_render_app_alert();
			break;
		case 'users':
			chkm_render_app_users();
			break;
		case 'setup':
			chkm_render_app_setup();
			break;
		case 'notifications':
			chkm_render_app_notifications();
			break;
		case 'messages':
			chkm_render_app_messages();
			break;
		case 'station_home':
			chkm_render_station_home( $state['station'] );
			break;
		case 'exit':
			if ( ! empty( $state['station']->handover ) ) {
				chkm_render_handover_exit();
				break;
			}
			chkm_render_station_exit( $state['station'] );
			break;
		case 'menu':
			chkm_render_app_menu( $state );
			break;
		case 'handover':
			chkm_render_app_handover();
			break;
		case 'whoshere':
			chkm_render_app_whoshere();
			break;
		case 'door':
			chkm_render_app_door();
			break;
		case 'doorposters':
			chkm_render_app_door_posters();
			break;
		default:
			chkm_render_app_home();
	}
}

/**
 * A list of activities with links into the app.
 *
 * @param object[] $events Event rows.
 * @param callable $extra  Optional: more links for one event, as HTML.
 */
function chkm_render_app_event_list( array $events, $extra = null ) {
	echo '<ul class="chkm-event-list chkm-app-events">';
	foreach ( $events as $event ) {
		$ws   = chkm_event_workspace( $event );
		$when = chkm_event_when( $event );
		echo '<li><a href="' . esc_url(
			chkm_app_url(
				array(
					's'     => 'checkin',
					'event' => (int) $event->id,
				)
			)
		) . '">';
		if ( $ws ) {
			echo '<span class="chkm-app-dot" style="background:' . esc_attr( chkm_sanitize_color( $ws->color ) ) . '" aria-hidden="true"></span>';
		}
		echo '<strong>' . esc_html( $event->title ) . '</strong>';
		$meta = array_filter( array( $when, $ws ? $ws->name : '' ) );
		if ( $meta ) {
			echo '<span>' . esc_html( implode( ' · ', $meta ) ) . '</span>';
		}
		echo '</a>';
		if ( $extra ) {
			echo $extra( $event ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- callers escape.
		}
		echo '</li>';
	}
	echo '</ul>';
}

/** Home: workspaces as tiles, then upcoming activities. */
function chkm_render_app_home() {
	$user   = wp_get_current_user();
	$perms  = chkm_user_workspace_permissions( $user->ID );
	$spaces = array_filter(
		chkm_get_workspaces(
			array(
				'ids'      => array_keys( $perms ),
				'practice' => 'any',
			)
		),
		function ( $ws ) {
			return ! chkm_workspace_is_closed( $ws );
		}
	);
	?>
	<h1>
		<?php
		/* translators: %s: person's name */
		echo esc_html( sprintf( __( 'Hi, %s', 'checkmate-checkin' ), $user->display_name ) );
		?>
	</h1>
	<?php
	$getting_started = 'serve' !== chkm_app_current_mode() && chkm_needs_household_setup();
	if ( $getting_started ) {
		// A new person: one clear first step before anything else.
		chkm_render_get_started();
	}
	chkm_render_messages_home_card();
	if ( 'serve' !== chkm_app_current_mode() && ! $getting_started ) {
		// The pass waits until there is someone on it.
		chkm_render_family_card();
	}
	?>
	<?php
	// In My family mode, Home is only the family's: setup, practice and managing are under Serving and Menu.
	$family_mode = 'family' === chkm_app_current_mode();
	if ( ! $family_mode ) {
		chkm_render_ready_checklist( true );
		chkm_render_my_clearance_notice( (int) $user->ID );
	}
	?>
	<?php
	if ( ! $getting_started ) {
		chkm_render_push_card();
	}
	?>
	<?php if ( $spaces ) : ?>
		<h2><?php esc_html_e( 'My workspaces', 'checkmate-checkin' ); ?></h2>
		<ul class="chkm-app-tiles">
			<?php foreach ( $spaces as $ws ) : ?>
				<?php
				$role = '';
				foreach ( chkm_get_workspace_people( (int) $ws->id ) as $person ) {
					if ( (int) $person->user_id === (int) $user->ID ) {
						$roles = chkm_get_workspace_roles( (int) $ws->id );
						$role  = isset( $roles[ $person->role_key ] ) ? $roles[ $person->role_key ]->label : '';
					}
				}
				?>
				<li class="chkm-app-tile" style="--chkm-tile:<?php echo esc_attr( chkm_sanitize_color( $ws->color ) ); ?>">
					<?php
					$tile_url = chkm_app_url(
						array(
							's'  => 'workspace',
							'ws' => (int) $ws->id,
						)
					);
					?>
					<a class="chkm-app-tile-link" href="<?php echo esc_url( $tile_url ); ?>">
					<span class="dashicons dashicons-<?php echo esc_attr( $ws->icon ); ?>" aria-hidden="true"></span>
					<strong><?php echo esc_html( $ws->name ); ?></strong>
					<?php if ( '' !== $role ) : ?>
						<span><?php echo esc_html( $role ); ?></span>
					<?php elseif ( chkm_emergency_only( (int) $ws->id ) ) : ?>
						<span><?php esc_html_e( 'Emergency access', 'checkmate-checkin' ); ?></span>
					<?php endif; ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php
	if ( ! $family_mode || chkm_practice_workspaces_for_user() ) {
		// Practice that is on stays in sight, so it can be ended.
		chkm_render_practice_home_card();
	}
	if ( ! $family_mode ) {
		chkm_render_app_manage_links();
		chkm_render_app_user_links();
	}
	$events = chkm_app_upcoming_events();
	$today  = array_values( array_filter( $events, 'chkm_event_is_today' ) );
	$later  = array_values(
		array_filter(
			$events,
			function ( $event ) {
				return ! chkm_event_is_today( $event );
			}
		)
	);
	?>
	<h2><?php esc_html_e( 'Today', 'checkmate-checkin' ); ?></h2>
	<?php
	if ( $today ) {
		chkm_render_app_event_list( $today );
	} else {
		echo '<p class="chkm-note">' . esc_html__( 'Nothing is on today.', 'checkmate-checkin' ) . '</p>';
	}
	if ( $later ) {
		echo '<details class="chkm-section chkm-coming-up"><summary><h2>' . esc_html__( 'Coming up', 'checkmate-checkin' ) . '</h2></summary>';
		chkm_render_app_event_list( $later );
		echo '</details>';
	}
}

/** An activity's check-in screen inside the app. */
function chkm_render_app_checkin() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only routing.
	$event = isset( $_GET['event'] ) ? chkm_get_event( absint( $_GET['event'] ) ) : null;
	if ( ! chkm_app_may_open_event( $event ) ) {
		echo '<p class="chkm-alert" role="status">' . esc_html( chkm_app_messages()['not_found'][1] ) . '</p>';
		return;
	}
	$when = chkm_event_when( $event );
	echo '<h1>' . esc_html( $event->title ) . '</h1>';
	if ( '' !== $when || '' !== $event->location ) {
		echo '<p class="chkm-meta">' . esc_html( implode( ' · ', array_filter( array( $when, $event->location ) ) ) ) . '</p>';
	}
	chkm_render_checkin( $event );
}

/** Station: the activities this person runs, and making this device a station. */
function chkm_render_app_station() {
	$ids    = chkm_workspace_ids_where( 'run_station' );
	$spaces = array_filter(
		chkm_get_workspaces(
			array(
				'ids'      => $ids,
				'practice' => 'any',
			)
		),
		function ( $ws ) {
			return ! chkm_workspace_is_closed( $ws );
		}
	);
	$events = array_filter(
		chkm_get_events(
			array(
				'status'        => 'open',
				'workspace_ids' => wp_list_pluck( $spaces, 'id' ),
			)
		),
		'chkm_checkin_is_open'
	);
	$serving = 'serve' === chkm_app_current_mode();
	// Today's activities (and any with people still here) get the big buttons; the rest wait under Coming up.
	$now   = array();
	$later = array();
	foreach ( $events as $event ) {
		if ( chkm_event_is_today( $event ) || chkm_event_attendance_counts( $event->id )['here'] ) {
			$now[] = $event;
		} else {
			$later[] = $event;
		}
	}
	?>
	<h1><?php echo $serving ? esc_html__( 'Today', 'checkmate-checkin' ) : esc_html__( 'Station', 'checkmate-checkin' ); ?></h1>
	<?php
	if ( $serving ) {
		chkm_render_my_clearance_notice( get_current_user_id() );
	}
	?>
	<?php if ( ! $now ) : ?>
		<p class="chkm-note"><?php esc_html_e( 'None of your activities is on today.', 'checkmate-checkin' ); ?></p>
	<?php else : ?>
		<?php
		chkm_render_app_event_list(
			$now,
			function ( $event ) {
				return chkm_staff_tiles( $event );
			}
		);
		?>
	<?php endif; ?>
	<?php if ( $later ) : ?>
		<details class="chkm-section chkm-coming-up">
			<summary><h2><?php esc_html_e( 'Coming up', 'checkmate-checkin' ); ?></h2></summary>
			<?php chkm_render_app_event_list( $later ); ?>
		</details>
	<?php endif; ?>

	<?php if ( $spaces ) : ?>
		<details class="chkm-section chkm-app-make-station">
			<summary><h2><?php esc_html_e( 'Make this device a station', 'checkmate-checkin' ); ?></h2></summary>
			<?php
			chkm_hint(
				array(
					__( 'For a shared tablet at the door. You will be signed out here, and the device keeps working as a station without anyone\'s account. The PIN takes it out of station mode.', 'checkmate-checkin' ),
					__( 'The app keeps the screen on while it is a station. After it starts, lock the tablet in the app with the steps below, so nobody can switch apps.', 'checkmate-checkin' ),
				)
			);
			?>
			<?php chkm_render_station_lockdown_steps(); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
				<input type="hidden" name="action" value="chkm_app">
				<input type="hidden" name="op" value="make_station">
				<?php wp_nonce_field( 'chkm_app' ); ?>
				<label><span><?php esc_html_e( 'Workspace', 'checkmate-checkin' ); ?></span>
					<select name="workspace_id">
						<?php foreach ( $spaces as $ws ) : ?>
							<option value="<?php echo esc_attr( (string) $ws->id ); ?>"><?php echo esc_html( $ws->name ); ?></option>
						<?php endforeach; ?>
					</select></label>
				<label><span><?php esc_html_e( 'Activity', 'checkmate-checkin' ); ?></span>
					<select name="event_id">
						<option value="0"><?php esc_html_e( 'Any open activity of the workspace', 'checkmate-checkin' ); ?></option>
						<?php foreach ( $events as $event ) : ?>
							<option value="<?php echo esc_attr( (string) $event->id ); ?>"><?php echo esc_html( $event->title ); ?></option>
						<?php endforeach; ?>
					</select></label>
				<fieldset class="chkm-fieldset">
					<legend><?php esc_html_e( 'Kind of station', 'checkmate-checkin' ); ?></legend>
					<?php foreach ( chkm_station_modes() as $key => $label ) : ?>
						<label class="chkm-check"><input type="radio" name="mode" value="<?php echo esc_attr( $key ); ?>" <?php checked( 'self', $key ); ?>> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
				</fieldset>
				<?php
				$door_rooms = array();
				foreach ( $spaces as $ws ) {
					foreach ( chkm_get_rooms( (int) $ws->id ) as $room ) {
						$door_rooms[] = array( $ws, $room );
					}
				}
				?>
				<?php if ( $door_rooms ) : ?>
					<label><span><?php esc_html_e( 'Where is this kiosk?', 'checkmate-checkin' ); ?></span>
						<select name="door_room_id">
							<option value="0"><?php esc_html_e( 'In the lobby: children wait for the door scan when it is required', 'checkmate-checkin' ); ?></option>
							<?php foreach ( $door_rooms as $pair ) : ?>
								<option value="<?php echo (int) $pair[1]->id; ?>">
									<?php
									/* translators: 1: room, 2: workspace */
									echo esc_html( sprintf( __( 'At the door of %1$s (%2$s): children go straight in', 'checkmate-checkin' ), $pair[1]->name, $pair[0]->name ) );
									?>
								</option>
							<?php endforeach; ?>
						</select></label>
				<?php endif; ?>
				<label><span><?php esc_html_e( 'Name of this station', 'checkmate-checkin' ); ?></span>
					<input type="text" name="label" maxlength="100" placeholder="<?php esc_attr_e( 'Front door tablet', 'checkmate-checkin' ); ?>"></label>
				<label><span><?php esc_html_e( 'PIN to leave station mode (4 to 8 digits)', 'checkmate-checkin' ); ?></span>
					<input type="password" name="pin" inputmode="numeric" pattern="[0-9]{4,8}" autocomplete="new-password" required></label>
				<label><span><?php esc_html_e( 'PIN again', 'checkmate-checkin' ); ?></span>
					<input type="password" name="pin2" inputmode="numeric" pattern="[0-9]{4,8}" autocomplete="new-password" required></label>
				<button type="submit" class="chkm-button"><?php esc_html_e( 'Make this device a station', 'checkmate-checkin' ); ?></button>
			</form>
		</details>
	<?php endif; ?>
	<?php
}

/** Coordinator: activities of the workspaces they coordinate, with counts. */
function chkm_render_app_coordinator() {
	$ids    = chkm_workspace_ids_where( chkm_coordinator_permissions() );
	$events = array();
	foreach ( chkm_get_events( array( 'workspace_ids' => $ids ) ) as $event ) {
		if ( 'open' === $event->status || ( $event->starts_at && strtotime( $event->starts_at . ' UTC' ) >= strtotime( 'today' ) ) ) {
			$events[] = $event;
		}
	}
	?>
	<h1><?php esc_html_e( 'Coordinator', 'checkmate-checkin' ); ?></h1>
	<?php chkm_render_alert_button( null, 'chkm-alert-top' ); ?>
	<?php if ( chkm_app_may_manage_activities() ) : ?>
		<p class="chkm-app-manage-links"><a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( chkm_app_url( array( 's' => 'activities' ) ) ); ?>"><?php esc_html_e( 'Manage activities', 'checkmate-checkin' ); ?></a></p>
	<?php endif; ?>
	<?php if ( ! $events ) : ?>
		<p class="chkm-note"><?php esc_html_e( 'No open or upcoming activities.', 'checkmate-checkin' ); ?></p>
	<?php endif; ?>
	<ul class="chkm-app-coord">
		<?php foreach ( $events as $event ) : ?>
			<?php
			$ws     = chkm_event_workspace( $event );
			$counts = chkm_event_attendance_counts( $event->id );
			$regs   = array();
			if ( ! empty( $event->registration_enabled ) ) {
				foreach ( chkm_get_event_registrations( $event->id ) as $reg ) {
					$regs[ $reg->status ] = ( $regs[ $reg->status ] ?? 0 ) + 1;
				}
			}
			?>
			<li class="chkm-section">
				<h2><?php echo esc_html( $event->title ); ?></h2>
				<p class="chkm-meta"><?php echo esc_html( implode( ' · ', array_filter( array( chkm_event_when( $event ), $ws ? $ws->name : '', 'open' === $event->status ? __( 'Open', 'checkmate-checkin' ) : __( 'Closed', 'checkmate-checkin' ) ) ) ) ); ?></p>
				<dl class="chkm-app-counts">
					<div><dt><?php esc_html_e( 'Here now', 'checkmate-checkin' ); ?></dt><dd><?php echo esc_html( (string) $counts['here'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Check-ins', 'checkmate-checkin' ); ?></dt><dd><?php echo esc_html( (string) $counts['check_in'] ); ?></dd></div>
					<?php if ( ! empty( $event->registration_enabled ) ) : ?>
						<div><dt><?php esc_html_e( 'Registered', 'checkmate-checkin' ); ?></dt><dd><?php echo esc_html( (string) ( $regs['confirmed'] ?? 0 ) ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Waitlist', 'checkmate-checkin' ); ?></dt><dd><?php echo esc_html( (string) ( $regs['waitlist'] ?? 0 ) ); ?></dd></div>
					<?php endif; ?>
				</dl>
				<?php if ( 'open' === $event->status ) : ?>
					<?php foreach ( chkm_event_short_rooms( $event ) as $short ) : ?>
						<p class="chkm-coord-short"><?php echo esc_html( chkm_short_room_text( $short ) ); ?></p>
					<?php endforeach; ?>
					<?php $too_long = $counts['here'] ? chkm_event_overstay_summary( $event ) : ''; ?>
					<?php if ( '' !== $too_long ) : ?>
						<p class="chkm-coord-short chkm-coord-overstay"><?php echo esc_html( $too_long ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( chkm_staff_can_check_out( $event ) && 'open' === $event->status ) : ?>
					<a class="chkm-button chkm-button-out chkm-coord-out" href="
					<?php
					echo esc_url(
						add_query_arg(
							'chkm_view',
							'roster',
							chkm_app_url(
								array(
									's'     => 'checkin',
									'event' => (int) $event->id,
								)
							)
						)
					);
					?>
					"><?php esc_html_e( 'Check out', 'checkmate-checkin' ); ?></a>
				<?php endif; ?>
				<?php if ( $counts['here'] && 'open' === $event->status ) : ?>
					<?php chkm_render_alert_button( $event, 'chkm-coord-alert' ); ?>
				<?php endif; ?>
				<p class="chkm-links chkm-chips">
					<?php if ( chkm_can_in_event( 'run_station', $event ) && 'open' === $event->status ) : ?>
						<a href="
						<?php
						echo esc_url(
							add_query_arg(
								'chkm_view',
								'roster',
								chkm_app_url(
									array(
										's'     => 'checkin',
										'event' => (int) $event->id,
									)
								)
							)
						);
						?>
						"><?php esc_html_e( "Who's here", 'checkmate-checkin' ); ?></a>
					<?php endif; ?>
					<?php if ( chkm_can_in_event( 'manage_activities', $event ) || chkm_can_in_event( 'manage_registrations', $event ) ) : ?>
						<a href="
						<?php
						echo esc_url(
							chkm_app_url(
								array(
									's'      => 'activities',
									'action' => 'edit',
									'event'  => (int) $event->id,
								)
							)
						);
						?>
						"><?php esc_html_e( 'Edit and registrations', 'checkmate-checkin' ); ?></a>
					<?php endif; ?>
					<?php if ( chkm_can_in_event( 'view_reports', $event ) ) : ?>
						<?php
						$dash_url = chkm_app_url(
							array(
								's'         => 'workspaces',
								'action'    => 'edit',
								'workspace' => (int) $event->workspace_id,
								'tab'       => 'dashboard',
							)
						);
						?>
						<a href="<?php echo esc_url( $dash_url ); ?>"><?php esc_html_e( 'Dashboard', 'checkmate-checkin' ); ?></a>
					<?php endif; ?>
				</p>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php
}

/**
 * A station's home: its activity, or a choice of its workspace's open ones.
 *
 * @param object $station Station row.
 */
function chkm_render_station_home( $station ) {
	$events = array();
	foreach ( chkm_get_events(
		array(
			'status'        => 'open',
			'workspace_ids' => array( (int) $station->workspace_id ),
		)
	) as $event ) {
		if ( chkm_station_covers_event( $station, $event ) && chkm_checkin_is_open( $event ) ) {
			$events[] = $event;
		}
	}
	if ( empty( $station->handover ) ) {
		echo '<h1>' . esc_html( $station->label ) . '</h1>';
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only message key.
	if ( isset( $_GET['m'] ) && 'station_ready' === $_GET['m'] ) {
		chkm_render_station_lockdown_steps( true );
	}
	if ( ! $events ) {
		echo '<p class="chkm-note">' . esc_html__( 'Nothing is open for check-in at this station right now.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	if ( 1 === count( $events ) ) {
		$_GET['event'] = (string) $events[0]->id; // The one activity: show it straight away.
		chkm_render_app_checkin();
		return;
	}
	echo '<p>' . esc_html__( 'Choose your activity.', 'checkmate-checkin' ) . '</p>';
	chkm_render_app_event_list( $events );
}

/**
 * Leave station mode with the PIN.
 *
 * @param object $station Station row.
 */
function chkm_render_station_exit( $station ) {
	?>
	<h1><?php esc_html_e( 'Leave station mode', 'checkmate-checkin' ); ?></h1>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form">
		<input type="hidden" name="action" value="chkm_app">
		<input type="hidden" name="op" value="exit_station">
		<label><span><?php esc_html_e( 'PIN', 'checkmate-checkin' ); ?></span>
			<input type="password" name="pin" inputmode="numeric" autocomplete="off" required></label>
		<button type="submit" class="chkm-button"><?php esc_html_e( 'Leave station mode', 'checkmate-checkin' ); ?></button>
	</form>
	<p class="chkm-note">
		<?php
		/* translators: %s: station name */
		echo esc_html( sprintf( __( 'This ends the station %s on this device.', 'checkmate-checkin' ), $station->label ) );
		?>
	</p>
	<?php
}

/**
 * How to lock a tablet in the app (kiosk mode), for its kind of device. A web
 * app cannot stop people switching apps itself; the tablet's own setting
 * does. Both sets of steps are in the page, and app.js shows the one for
 * this device.
 *
 * @param bool $open Show the steps open, not folded away.
 */
function chkm_render_station_lockdown_steps( $open = false ) {
	?>
	<details class="chkm-section chkm-lockdown"<?php echo $open ? ' open' : ''; ?>>
		<summary><h2><?php esc_html_e( 'Lock this tablet in the app (kiosk mode)', 'checkmate-checkin' ); ?></h2></summary>
		<div class="chkm-lockdown-ios">
			<h3><?php esc_html_e( 'iPad or iPhone: Guided Access', 'checkmate-checkin' ); ?></h3>
			<ol>
				<li><?php esc_html_e( 'Open Settings, then Accessibility, then Guided Access, and turn it on.', 'checkmate-checkin' ); ?></li>
				<li><?php esc_html_e( 'Tap Passcode Settings and set a passcode that only staff know.', 'checkmate-checkin' ); ?></li>
				<li><?php esc_html_e( 'In the same Guided Access screen, set Display Auto-Lock to Never.', 'checkmate-checkin' ); ?></li>
				<li><?php esc_html_e( 'Come back to this app, triple-click the top button (or the Home button), and tap Start.', 'checkmate-checkin' ); ?></li>
				<li><?php esc_html_e( 'To leave: triple-click again, type the Guided Access passcode, and tap End.', 'checkmate-checkin' ); ?></li>
			</ol>
		</div>
		<div class="chkm-lockdown-android">
			<h3><?php esc_html_e( 'Android: app pinning', 'checkmate-checkin' ); ?></h3>
			<ol>
				<li><?php esc_html_e( 'Open Settings, then Security (on some tablets Security and privacy, then More security settings), and turn on App pinning (also called Screen pinning or Pin app).', 'checkmate-checkin' ); ?></li>
				<li><?php esc_html_e( 'Turn on asking for the PIN, pattern or password before unpinning.', 'checkmate-checkin' ); ?></li>
				<li><?php esc_html_e( 'In Settings, then Display, set Screen timeout to the longest time.', 'checkmate-checkin' ); ?></li>
				<li><?php esc_html_e( 'Come back to this app, open the recent apps screen, tap this app\'s icon at the top of its card, and tap Pin.', 'checkmate-checkin' ); ?></li>
				<li><?php esc_html_e( 'To leave: touch and hold Back and Recent apps together (or swipe up and hold), then unlock the tablet.', 'checkmate-checkin' ); ?></li>
			</ol>
		</div>
		<?php
		chkm_hint(
			array(
				__( 'Keep the tablet plugged in: a screen that stays on uses the battery quickly. The station PIN and the tablet\'s Guided Access or unpinning code are different: the first ends station mode, the second lets someone leave the app.', 'checkmate-checkin' ),
				__( 'For a tablet that starts in this app even after a restart, use a device management tool: Single App Mode on iPad (Apple Configurator or an MDM), or a kiosk app such as Fully Kiosk Browser or a managed kiosk mode on Android.', 'checkmate-checkin' ),
			),
			__( 'Tips', 'checkmate-checkin' )
		);
		?>
	</details>
	<?php
}
