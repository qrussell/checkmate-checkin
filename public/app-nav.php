<?php
/**
 * Getting around the app on a phone (see templates/app-page.php):
 *
 * - Two modes for people who serve: "My family" (their own household) and
 *   "Serving" (staff and coordinator tools). Each mode has its own short tab
 *   bar; the switch sits under the app bar. The choice is kept per device.
 * - Menu: every other screen, the person's workspaces, Account and Sign out.
 * - Who's here: straight to the roster of the activity they serve now.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CHKM_MODE_COOKIE', 'chkm_mode' );

/**
 * The app mode for this request: family or serve. Only people who serve
 * somewhere get serve. A ?mode= link sets it; otherwise the device's last
 * choice; otherwise Serving when they have no household or serve an activity
 * open right now.
 *
 * @param bool $serves The person runs check-in or coordinates somewhere.
 * @return string
 */
function chkm_app_mode( $serves ) {
	if ( ! $serves ) {
		return 'family';
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display preference, nothing is changed but the cookie.
	$asked = isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : '';
	if ( in_array( $asked, array( 'family', 'serve' ), true ) ) {
		if ( ! headers_sent() ) {
			setcookie( CHKM_MODE_COOKIE, $asked, time() + YEAR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}
		$_COOKIE[ CHKM_MODE_COOKIE ] = $asked;
		return $asked;
	}
	$kept = isset( $_COOKIE[ CHKM_MODE_COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ CHKM_MODE_COOKIE ] ) ) : '';
	if ( in_array( $kept, array( 'family', 'serve' ), true ) ) {
		return $kept;
	}
	if ( ! chkm_get_household_for_user( get_current_user_id() ) ) {
		return 'serve';
	}
	return chkm_app_served_events() ? 'serve' : 'family';
}

/**
 * The mode of the app page being shown, '' outside the app or for people who
 * do not serve.
 *
 * @return string
 */
function chkm_app_current_mode() {
	return (string) ( $GLOBALS['chkm_app_mode'] ?? '' );
}

/**
 * Activities open for check-in now that the signed-in person serves at:
 * runs check-in or coordinates.
 *
 * @return object[]
 */
function chkm_app_served_events() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$cache = array();
	if ( ! is_user_logged_in() ) {
		return $cache;
	}
	$ids = array_unique( array_merge( chkm_workspace_ids_where( 'run_station' ), chkm_workspace_ids_where( chkm_coordinator_permissions() ) ) );
	if ( ! $ids ) {
		return $cache;
	}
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
	if ( ! $spaces ) {
		return $cache;
	}
	$events = chkm_get_events(
		array(
			'status'        => 'open',
			'workspace_ids' => wp_list_pluck( $spaces, 'id' ),
		)
	);
	$cache  = array_values(
		array_filter(
			$events,
			function ( $event ) {
				return chkm_checkin_is_open( $event ) && chkm_can_in_event( 'run_station', $event );
			}
		)
	);
	// Who's here is about today: activities on another day drop out unless people are still checked in.
	$today = array_values(
		array_filter(
			$cache,
			function ( $event ) {
				return chkm_event_is_today( $event ) || chkm_event_attendance_counts( $event->id )['here'];
			}
		)
	);
	$cache = $today ? $today : $cache;
	return $cache;
}

/**
 * The roster ("Who's here") address of an activity in the app.
 *
 * @param object $event Event row.
 * @return string
 */
function chkm_app_roster_url( $event ) {
	return chkm_app_url(
		array(
			's'         => 'checkin',
			'event'     => (int) $event->id,
			'chkm_view' => 'roster',
		)
	);
}

/**
 * Where a tab goes. Who's here opens the activity's roster straight away when
 * only one is open.
 *
 * @param string $key Screen key.
 * @return string
 */
function chkm_app_tab_url( $key ) {
	if ( 'whoshere' === $key ) {
		$events = chkm_app_served_events();
		if ( 1 === count( $events ) ) {
			return chkm_app_roster_url( $events[0] );
		}
	}
	return chkm_app_url( array( 's' => $key ) );
}

/**
 * Whether a tab is the screen being shown.
 *
 * @param string $key    Tab's screen key.
 * @param string $screen Current screen.
 * @return bool
 */
function chkm_app_tab_current( $key, $screen ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$view = isset( $_GET['chkm_view'] ) ? sanitize_key( wp_unslash( $_GET['chkm_view'] ) ) : '';
	if ( 'checkin' === $screen ) {
		return 'roster' === $view ? 'whoshere' === $key : false;
	}
	return $key === $screen;
}

/**
 * The My family / Serving switch under the app bar.
 *
 * @param string $mode   Current mode.
 * @param bool   $runs   They run check-in somewhere.
 */
function chkm_render_mode_switch( $mode, $runs ) {
	$family = chkm_app_url(
		array(
			's'    => 'home',
			'mode' => 'family',
		)
	);
	$serve  = chkm_app_url(
		array(
			's'    => $runs ? 'station' : 'coordinator',
			'mode' => 'serve',
		)
	);
	?>
	<nav class="chkm-mode-switch" aria-label="<?php esc_attr_e( 'Mode', 'checkmate-checkin' ); ?>">
		<a href="<?php echo esc_url( $family ); ?>"<?php echo 'family' === $mode ? ' aria-current="true"' : ''; ?>><span class="dashicons dashicons-groups" aria-hidden="true"></span><?php esc_html_e( 'My family', 'checkmate-checkin' ); ?></a>
		<a href="<?php echo esc_url( $serve ); ?>"<?php echo 'serve' === $mode ? ' aria-current="true"' : ''; ?>><span class="dashicons dashicons-id-alt" aria-hidden="true"></span><?php esc_html_e( 'Serving', 'checkmate-checkin' ); ?></a>
	</nav>
	<?php
}

/**
 * One row of the Menu screen.
 *
 * @param string $url   Address.
 * @param string $label Text.
 * @param string $icon  Dashicons class.
 * @param string $extra Optional class.
 */
function chkm_render_menu_row( $url, $label, $icon, $extra = '' ) {
	echo '<li><a class="chkm-menu-row' . ( '' !== $extra ? ' ' . esc_attr( $extra ) : '' ) . '" href="' . esc_url( $url ) . '"><span class="dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span><span class="chkm-menu-label">' . esc_html( $label ) . '</span></a></li>';
}

/**
 * The Menu screen: the screens not on the tab bar, workspaces, and the
 * account, settings and sign-out.
 *
 * @param array $state From chkm_app_state().
 */
function chkm_render_app_menu( array $state ) {
	$uid  = get_current_user_id();
	$tabs = $state['menu'];
	$all  = $state['screens'];
	echo '<h1>' . esc_html__( 'Menu', 'checkmate-checkin' ) . '</h1>';

	$go = array();
	foreach ( $all as $key => $label ) {
		if ( 'menu' !== $key && ! isset( $tabs[ $key ] ) ) {
			$go[ $key ] = $label;
		}
	}
	$practice = chkm_practice_menu_row();
	$classes  = ! empty( $state['mode'] ) && chkm_roster_workspaces();
	if ( $go || $practice || $classes ) {
		echo '<ul class="chkm-menu-list">';
		foreach ( $go as $key => $label ) {
			chkm_render_menu_row( chkm_app_tab_url( $key ), $label, chkm_app_screen_icon( $key ) );
		}
		if ( $classes ) {
			chkm_render_menu_row( chkm_app_url( array( 's' => 'classes' ) ), __( 'Class rosters', 'checkmate-checkin' ), 'dashicons-groups' );
		}
		if ( $practice ) {
			chkm_render_menu_row( $practice[0], $practice[1], $practice[2], 'chkm-menu-practice' );
		}
		echo '</ul>';
	}

	$spaces = array_filter(
		chkm_get_workspaces(
			array(
				'ids'      => array_keys( chkm_user_workspace_permissions( $uid ) ),
				'practice' => 'any',
			)
		),
		function ( $ws ) {
			return ! chkm_workspace_is_closed( $ws );
		}
	);
	if ( $spaces ) {
		$manages = chkm_app_may_manage_workspaces() ? array_map( 'intval', chkm_workspace_ids_where( chkm_admin_area_permissions() ) ) : array();
		echo '<h2>' . esc_html__( 'My workspaces', 'checkmate-checkin' ) . '</h2><ul class="chkm-menu-list">';
		foreach ( $spaces as $ws ) {
			$open = chkm_app_url(
				array(
					's'  => 'workspace',
					'ws' => (int) $ws->id,
				)
			);
			echo '<li class="chkm-menu-ws" style="--chkm-tile:' . esc_attr( chkm_sanitize_color( $ws->color ) ) . '"><a class="chkm-menu-row" href="' . esc_url( $open ) . '"><span class="dashicons dashicons-' . esc_attr( $ws->icon ) . '" aria-hidden="true"></span><span class="chkm-menu-label">' . esc_html( $ws->name ) . '</span></a>';
			if ( in_array( (int) $ws->id, $manages, true ) ) {
				$base = array(
					's'         => 'workspaces',
					'action'    => 'edit',
					'workspace' => (int) $ws->id,
				);
				echo '<span class="chkm-menu-ws-links">';
				$chips = array(
					'settings' => __( 'Settings', 'checkmate-checkin' ),
					'people'   => __( 'People', 'checkmate-checkin' ),
				);
				if ( chkm_may_see_families( (int) $ws->id ) ) {
					$chips['families'] = __( 'Families', 'checkmate-checkin' );
				}
				foreach ( $chips as $tab => $label ) {
					echo '<a class="chkm-chip" href="' . esc_url( chkm_app_url( array_merge( $base, array( 'tab' => $tab ) ) ) ) . '">' . esc_html( $label ) . '</a>';
				}
				if ( chkm_app_may_manage_activities() ) {
					echo '<a class="chkm-chip" href="' . esc_url(
						chkm_app_url(
							array(
								's'         => 'activities',
								'workspace' => (int) $ws->id,
							)
						)
					) . '">' . esc_html__( 'Activities and posters', 'checkmate-checkin' ) . '</a>';
				}
				echo '</span>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	$more = array();
	if ( chkm_app_may_manage_workspaces() ) {
		$more[] = array( chkm_app_url( array( 's' => 'workspaces' ) ), __( 'All workspaces', 'checkmate-checkin' ), 'dashicons-screenoptions' );
	}
	if ( chkm_may_manage_users() ) {
		$more[] = array( chkm_app_users_url(), __( 'Users', 'checkmate-checkin' ), 'dashicons-admin-users' );
	}
	if ( chkm_push_ready() ) {
		$more[] = array( chkm_app_url( array( 's' => 'notifications' ) ), __( 'Notifications', 'checkmate-checkin' ), 'dashicons-bell' );
	}
	$more[] = array( chkm_account_url(), __( 'Account', 'checkmate-checkin' ), 'dashicons-admin-generic' );
	echo '<h2>' . esc_html__( 'Settings', 'checkmate-checkin' ) . '</h2><ul class="chkm-menu-list">';
	foreach ( $more as $row ) {
		chkm_render_menu_row( $row[0], $row[1], $row[2] );
	}
	echo '</ul>';
	echo '<div class="chkm-section chkm-menu-theme"><h2>' . esc_html__( 'Appearance', 'checkmate-checkin' ) . '</h2>';
	chkm_theme_switch();
	echo '</div>';

	$user = wp_get_current_user();
	?>
	<p class="chkm-menu-signout">
		<a class="chkm-button chkm-button-danger" href="<?php echo esc_url( wp_logout_url( chkm_account_url( array( 'chkm_msg' => 'signed_out' ) ) ) ); ?>"><span class="dashicons dashicons-exit" aria-hidden="true"></span> <?php esc_html_e( 'Sign out', 'checkmate-checkin' ); ?></a>
	</p>
	<p class="chkm-note chkm-menu-who">
		<?php
		/* translators: %s: person's name and email */
		echo esc_html( sprintf( __( 'Signed in as %s', 'checkmate-checkin' ), $user->display_name . ( $user->user_email ? ' (' . $user->user_email . ')' : '' ) ) );
		?>
	</p>
	<?php
}

/**
 * The Who's here screen when several activities are open (one opens its
 * roster straight from the tab).
 */
function chkm_render_app_whoshere() {
	$events = chkm_app_served_events();
	echo '<h1>' . esc_html__( "Who's here", 'checkmate-checkin' ) . '</h1>';
	if ( ! $events ) {
		echo '<p class="chkm-note">' . esc_html__( 'None of the activities you serve is open for check-in right now.', 'checkmate-checkin' ) . '</p>';
		return;
	}
	echo '<ul class="chkm-menu-list">';
	foreach ( $events as $event ) {
		$counts = chkm_event_attendance_counts( $event->id );
		/* translators: 1: activity, 2: people here now */
		chkm_render_menu_row( chkm_app_roster_url( $event ), sprintf( __( '%1$s (%2$d here)', 'checkmate-checkin' ), $event->title, $counts['here'] ), 'dashicons-groups' );
	}
	echo '</ul>';
}

/**
 * In Serving mode, an activity's check-in screen leaves out the person's own
 * family: this note points to My family instead.
 *
 * @param object $event Event row.
 */
function chkm_render_serving_family_note( $event ) {
	$url = chkm_app_url(
		array(
			's'     => 'checkin',
			'event' => (int) $event->id,
			'mode'  => 'family',
		)
	);
	echo '<p class="chkm-note chkm-serving-note">' . esc_html__( 'You are in Serving mode.', 'checkmate-checkin' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Check in my own family', 'checkmate-checkin' ) . '</a></p>';
}
