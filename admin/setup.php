<?php
/**
 * First-run setup wizard, and the "Getting ready" checklist.
 *
 * Activating CheckMate creates no workspace, activity or room, so a new
 * admin used to start on empty screens. The wizard takes them, in six short
 * steps, from nothing to a QR code families can scan:
 *
 * 1. Organization: name and kind (and a warning when the site's time zone is
 *    still UTC, since weekly activities use it).
 * 2. Look: CheckMate blue, the website's logo and colors, or chosen colors.
 * 3. Who can join: the sign-up mode and "QR codes only".
 * 4. First program: a starter (includes/starters.php) with its rooms,
 *    activity and times, or skip.
 * 5. Team: invite staff by email to the new workspace (optional).
 * 6. Share: the activity's QR codes and links to show on a screen, send, or
 *    print; then done.
 *
 * It runs in wp-admin (CheckMate → Setup) and in the app (?s=setup), for
 * people who may change CheckMate's settings (Administrators). Each step
 * posts to admin-post.php?action=chkm_setup and saves at once, so leaving
 * half way loses nothing. After the wizard, Home in the app (and the
 * Workspaces screen in wp-admin) shows a short checklist until it is done or
 * hidden.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding the wizard's progress. */
define( 'CHKM_SETUP_OPTION', 'chkm_setup' );

/**
 * The wizard's saved progress.
 *
 * @return array{completed: bool, org: bool, workspace: int, starter: string, invited: bool, shared: bool, hide_ready: bool}
 */
function chkm_setup_state() {
	$saved = get_option( CHKM_SETUP_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();
	return array(
		'completed'  => ! empty( $saved['completed'] ),
		'org'        => ! empty( $saved['org'] ),
		'workspace'  => absint( $saved['workspace'] ?? 0 ),
		'starter'    => sanitize_key( (string) ( $saved['starter'] ?? '' ) ),
		'invited'    => ! empty( $saved['invited'] ),
		'shared'     => ! empty( $saved['shared'] ),
		'hide_ready' => ! empty( $saved['hide_ready'] ),
	);
}

/**
 * Change some of the wizard's progress.
 *
 * @param array $changes Keys of chkm_setup_state().
 */
function chkm_update_setup_state( array $changes ) {
	update_option( CHKM_SETUP_OPTION, array_merge( chkm_setup_state(), array_intersect_key( $changes, chkm_setup_state() ) ), false );
}

/**
 * The wizard's steps, in order.
 *
 * @return array<string, string> Step key => short label.
 */
function chkm_setup_steps() {
	return array(
		'org'     => __( 'Organization', 'checkmate-checkin' ),
		'look'    => __( 'Look', 'checkmate-checkin' ),
		'join'    => __( 'Who can join', 'checkmate-checkin' ),
		'program' => __( 'First program', 'checkmate-checkin' ),
		'team'    => __( 'Team', 'checkmate-checkin' ),
		'share'   => __( 'Share', 'checkmate-checkin' ),
	);
}

/**
 * The step after another one, or '' after the last.
 *
 * @param string $step Step key.
 * @return string
 */
function chkm_setup_next_step( $step ) {
	$keys = array_keys( chkm_setup_steps() );
	$at   = array_search( $step, $keys, true );
	return false !== $at && isset( $keys[ $at + 1 ] ) ? $keys[ $at + 1 ] : '';
}

/**
 * The step before another one, or '' before the first.
 *
 * @param string $step Step key.
 * @return string
 */
function chkm_setup_previous_step( $step ) {
	$keys = array_keys( chkm_setup_steps() );
	$at   = array_search( $step, $keys, true );
	return $at ? $keys[ $at - 1 ] : '';
}

/**
 * Whether the signed-in person may run the wizard.
 *
 * @return bool
 */
function chkm_may_run_setup() {
	return is_user_logged_in() && current_user_can( CHKM_CAP_MANAGE_SETTINGS );
}

/**
 * Whether CheckMate still looks brand new: the wizard was never finished and
 * there is no workspace yet.
 *
 * @return bool
 */
function chkm_setup_needed() {
	return ! chkm_setup_state()['completed'] && ! chkm_get_workspaces();
}

/**
 * Address of a wizard step.
 *
 * @param string    $step   Step key, or '' for the first.
 * @param bool|null $in_app In the app; null: where the wizard is showing now.
 * @param array     $more   More query args.
 * @return string
 */
function chkm_setup_url( $step = '', $in_app = null, array $more = array() ) {
	$in_app = null === $in_app ? chkm_manage_in_app() : $in_app;
	$args   = array_merge( '' !== $step ? array( 'step' => $step ) : array(), $more );
	if ( $in_app ) {
		return chkm_app_url( array_merge( array( 's' => 'setup' ), $args ) );
	}
	return add_query_arg( array_merge( array( 'page' => 'chkm-setup' ), $args ), admin_url( 'admin.php' ) );
}

/**
 * A weekday and times in words, such as "Sundays, 9:00 am to 12:00 pm".
 *
 * @param array $activity A starter's activity.
 * @return string
 */
function chkm_setup_activity_when( array $activity ) {
	$format = (string) get_option( 'time_format', 'g:i a' );
	$utc    = new DateTimeZone( 'UTC' );
	$start  = wp_date( $format, strtotime( '2024-01-01 ' . $activity['start'] . ':00 UTC' ), $utc );
	$end    = wp_date( $format, strtotime( '2024-01-01 ' . $activity['end'] . ':00 UTC' ), $utc );
	if ( 'vbs' === $activity['weekday'] ) {
		/* translators: 1: start time, 2: end time */
		return sprintf( __( 'One week in summer, Monday to Friday, %1$s to %2$s', 'checkmate-checkin' ), $start, $end );
	}
	// 2024-01-01 is a Monday: day N of that week has the weekday's name.
	$day = wp_date( 'l', strtotime( '2024-01-0' . (int) $activity['weekday'] . ' 12:00:00 UTC' ), $utc );
	/* translators: 1: weekday name, 2: start time, 3: end time */
	return sprintf( __( 'Every %1$s, %2$s to %3$s', 'checkmate-checkin' ), $day, $start, $end );
}

// ---------------------------------------------------------------------------
// wp-admin: menu, first redirect, notice
// ---------------------------------------------------------------------------

add_action( 'admin_menu', 'chkm_setup_menu', 20 );
/** CheckMate → Setup. */
function chkm_setup_menu() {
	$hook = add_submenu_page(
		'chkm-workspaces',
		__( 'Set up CheckMate', 'checkmate-checkin' ),
		__( 'Setup', 'checkmate-checkin' ),
		CHKM_CAP_MANAGE_SETTINGS,
		'chkm-setup',
		'chkm_render_setup_page'
	);
	if ( $hook ) {
		$GLOBALS['chkm_admin_hooks']['setup'] = $hook;
	}
}

add_action( 'admin_enqueue_scripts', 'chkm_setup_assets' );
/**
 * The wizard's styles and script on CheckMate → Setup, and the checklist's
 * styles on the Workspaces screen.
 *
 * @param string $hook Page hook.
 */
function chkm_setup_assets( $hook ) {
	if ( chkm_admin_hook( 'setup' ) === $hook ) {
		chkm_enqueue_branding_admin();
		wp_enqueue_style( 'chkm-setup', CHKM_URL . 'assets/setup.css', array(), CHKM_VERSION );
		wp_enqueue_script( 'chkm-setup', CHKM_URL . 'assets/setup.js', array(), CHKM_VERSION, true );
	} elseif ( chkm_admin_hook( 'workspaces' ) === $hook ) {
		wp_enqueue_style( 'chkm-setup', CHKM_URL . 'assets/setup.css', array(), CHKM_VERSION );
	}
}

add_action( 'admin_init', 'chkm_maybe_redirect_to_setup' );
/**
 * Right after CheckMate is activated on a new site, open the wizard once.
 * Not after activating several plugins at once, and never on a site that
 * already has workspaces.
 */
function chkm_maybe_redirect_to_setup() {
	if ( ! get_transient( 'chkm_setup_redirect' ) ) {
		return;
	}
	delete_transient( 'chkm_setup_redirect' );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides whether to redirect.
	if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! chkm_may_run_setup() || ! chkm_setup_needed() ) {
		return;
	}
	wp_safe_redirect( chkm_setup_url( '', false ) );
	exit;
}

add_action( 'admin_notices', 'chkm_setup_notice' );
/** On the Plugins screen and CheckMate's own screens: "Set up CheckMate" until it has a workspace. */
function chkm_setup_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || ! chkm_may_run_setup() || ! chkm_setup_needed() ) {
		return;
	}
	$ours = false !== strpos( (string) $screen->id, 'chkm-' ) && false === strpos( (string) $screen->id, 'chkm-setup' );
	if ( 'plugins' !== $screen->id && ! $ours ) {
		return;
	}
	?>
	<div class="notice notice-info">
		<p>
			<strong><?php esc_html_e( 'CheckMate is installed. Set it up in a few minutes:', 'checkmate-checkin' ); ?></strong>
			<?php esc_html_e( 'your church name and look, who can join, a ready-made program such as Sunday kids, and the QR code families scan.', 'checkmate-checkin' ); ?>
		</p>
		<p><a class="button button-primary" href="<?php echo esc_url( chkm_setup_url( '', false ) ); ?>"><?php esc_html_e( 'Set up CheckMate', 'checkmate-checkin' ); ?></a></p>
	</div>
	<?php
}

/** CheckMate → Setup. */
function chkm_render_setup_page() {
	if ( ! chkm_may_run_setup() ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	echo '<div class="wrap">';
	chkm_render_setup_wizard();
	echo '</div>';
}

/** The app's Setup screen. */
function chkm_render_app_setup() {
	if ( ! chkm_may_run_setup() ) {
		return;
	}
	chkm_manage_in_app( true );
	chkm_render_setup_wizard();
	chkm_manage_in_app( false );
}

// ---------------------------------------------------------------------------
// Form handler
// ---------------------------------------------------------------------------

add_action( 'admin_post_chkm_setup', 'chkm_handle_setup' );
/** Save one step of the wizard, or hide the checklist, and go on. */
function chkm_handle_setup() {
	check_admin_referer( 'chkm_setup' );
	if ( ! chkm_may_run_setup() ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$post   = wp_unslash( $_POST );
	$in_app = ! empty( $post['chkm_in_app'] );
	chkm_manage_in_app( $in_app );
	$step = sanitize_key( (string) ( $post['step'] ?? '' ) );
	$skip = ! empty( $post['skip'] );
	$more = array();

	switch ( $step ) {
		case 'hide_ready':
			chkm_update_setup_state( array( 'hide_ready' => true ) );
			wp_safe_redirect( $in_app ? chkm_app_url() : chkm_workspaces_wp_admin_url() );
			exit;

		case 'org':
			$name = trim( sanitize_text_field( (string) ( $post['org_name'] ?? '' ) ) );
			chkm_update_organization(
				chkm_default_organization_id(),
				array_filter(
					array(
						'name'     => $name,
						'org_type' => sanitize_key( (string) ( $post['org_type'] ?? '' ) ),
					)
				)
			);
			chkm_update_setup_state( array( 'org' => true ) );
			break;

		case 'look':
			$saved = chkm_get_branding_settings();
			$input = is_array( $post['chkm_branding'] ?? null ) ? $post['chkm_branding'] : array();
			update_option( CHKM_BRANDING_OPTION, chkm_clean_branding( array_merge( $saved, $input ) ) );
			break;

		case 'join':
			$signin                = chkm_get_signin_settings();
			$signin['signup_mode'] = (string) ( $post['signup_mode'] ?? $signin['signup_mode'] );
			update_option( CHKM_SIGNIN_OPTION, chkm_clean_signin_settings( $signin, chkm_get_signin_settings() ) );
			$access            = chkm_get_access_settings();
			$access['qr_only'] = ! empty( $post['qr_only'] );
			update_option( CHKM_ACCESS_OPTION, chkm_clean_access_settings( $access, chkm_get_access_settings() ) );
			break;

		case 'program':
			$choice = (string) ( $post['starter'] ?? '' );
			if ( $skip || 'none' === $choice ) {
				break;
			}
			if ( 'keep' === $choice && chkm_get_workspace( chkm_setup_state()['workspace'] ) ) {
				break;
			}
			$data = chkm_starter_workspace_data( sanitize_key( $choice ), (string) ( $post['name'] ?? '' ) );
			if ( ! $data || ! chkm_oversees_all_workspaces() ) {
				wp_safe_redirect( chkm_setup_url( 'program', $in_app, array( 'chkm_notice' => 'pick' ) ) );
				exit;
			}
			$data['organization_id'] = chkm_default_organization_id();
			$id                      = chkm_create_workspace( $data );
			if ( ! $id ) {
				wp_safe_redirect( chkm_setup_url( 'program', $in_app, array( 'chkm_notice' => 'error' ) ) );
				exit;
			}
			chkm_set_workspace_owner( (int) $id, get_current_user_id() );
			chkm_apply_starter( (int) $id, sanitize_key( $choice ) );
			chkm_update_setup_state(
				array(
					'workspace' => (int) $id,
					'starter'   => sanitize_key( $choice ),
				)
			);
			break;

		case 'team':
			$ws = chkm_get_workspace( chkm_setup_state()['workspace'] );
			if ( $skip || ! $ws ) {
				break;
			}
			$role   = sanitize_key( (string) ( $post['role'] ?? '' ) );
			$emails = array_filter( array_map( 'trim', preg_split( '/[\s,;]+/', (string) ( $post['emails'] ?? '' ) ) ) );
			$sent   = 0;
			$bad    = 0;
			foreach ( array_slice( array_unique( $emails ), 0, 20 ) as $email ) {
				if ( is_email( $email ) && chkm_create_invite( (int) $ws->id, $email, $role ) ) {
					++$sent;
				} else {
					++$bad;
				}
			}
			if ( $sent ) {
				chkm_update_setup_state( array( 'invited' => true ) );
			}
			if ( $bad ) {
				wp_safe_redirect(
					chkm_setup_url(
						'team',
						$in_app,
						array(
							'chkm_notice' => 'bad_email',
							'sent'        => $sent,
						)
					)
				);
				exit;
			}
			$more = array( 'sent' => $sent );
			break;

		case 'share':
			chkm_update_setup_state(
				array(
					'completed' => true,
					'shared'    => true,
				)
			);
			if ( $in_app ) {
				wp_safe_redirect( chkm_app_url( array( 'm' => 'setup_done' ) ) );
				exit;
			}
			$ws = chkm_get_workspace( chkm_setup_state()['workspace'] );
			wp_safe_redirect(
				$ws ? chkm_workspaces_wp_admin_url(
					array(
						'action'      => 'edit',
						'workspace'   => (int) $ws->id,
						'chkm_notice' => 'setup_done',
					)
				) : chkm_workspaces_wp_admin_url( array( 'chkm_notice' => 'setup_done' ) )
			);
			exit;

		default:
			wp_safe_redirect( chkm_setup_url( '', $in_app ) );
			exit;
	}
	$next = chkm_setup_next_step( $step );
	if ( 'team' === $next && ! chkm_get_workspace( chkm_setup_state()['workspace'] ) ) {
		$next = 'share';
	}
	wp_safe_redirect( chkm_setup_url( $next, $in_app, $more ) );
	exit;
}

// ---------------------------------------------------------------------------
// The wizard
// ---------------------------------------------------------------------------

/**
 * Hidden fields every wizard form posts.
 *
 * @param string $step Step key.
 */
function chkm_setup_form_fields( $step ) {
	wp_nonce_field( 'chkm_setup' );
	echo '<input type="hidden" name="action" value="chkm_setup">';
	echo '<input type="hidden" name="step" value="' . esc_attr( $step ) . '">';
	chkm_in_app_field();
}

/**
 * The class of a main button: the app's blue button, or wp-admin's primary.
 *
 * @return string
 */
function chkm_setup_button_class() {
	return chkm_manage_in_app() ? 'chkm-button' : 'button button-primary button-hero';
}

/**
 * The class of a secondary button.
 *
 * @return string
 */
function chkm_setup_secondary_class() {
	return chkm_manage_in_app() ? 'chkm-button chkm-button-secondary' : 'button button-hero';
}

/** The wizard, at the step in the address. */
function chkm_render_setup_wizard() {
	$steps = chkm_setup_steps();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
	$step   = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
	$notice = isset( $_GET['chkm_notice'] ) ? sanitize_key( wp_unslash( $_GET['chkm_notice'] ) ) : '';
	$sent   = isset( $_GET['sent'] ) ? absint( $_GET['sent'] ) : 0;
	// phpcs:enable
	$step = isset( $steps[ $step ] ) ? $step : 'org';
	$keys = array_keys( $steps );
	$at   = array_search( $step, $keys, true );
	?>
	<div class="chkm-setup<?php echo chkm_manage_in_app() ? '' : ' chkm-setup-admin'; ?>">
		<h1><?php esc_html_e( 'Set up CheckMate', 'checkmate-checkin' ); ?></h1>
		<ol class="chkm-setup-steps">
			<?php foreach ( $keys as $i => $key ) : ?>
				<li class="<?php echo esc_attr( $i < $at ? 'chkm-step-done' : ( $i === $at ? 'chkm-step-now' : '' ) ); ?>"<?php echo $i === $at ? ' aria-current="step"' : ''; ?>>
					<a href="<?php echo esc_url( chkm_setup_url( $key ) ); ?>"><span class="chkm-step-n"><?php echo esc_html( (string) ( $i + 1 ) ); ?></span><span class="chkm-step-label"><?php echo esc_html( $steps[ $key ] ); ?></span></a>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php
		$messages = array(
			'pick'      => __( 'Choose a program, or skip this step.', 'checkmate-checkin' ),
			'error'     => __( 'Something went wrong. Please try again.', 'checkmate-checkin' ),
			/* translators: %d: invites sent */
			'bad_email' => sprintf( _n( '%d invite sent. Some addresses were not valid: check them and send again.', '%d invites sent. Some addresses were not valid: check them and send again.', $sent, 'checkmate-checkin' ), $sent ),
		);
		if ( isset( $messages[ $notice ] ) ) {
			echo '<p class="chkm-alert" role="alert">' . esc_html( $messages[ $notice ] ) . '</p>';
		}
		if ( 'share' === $step && $sent ) {
			/* translators: %d: invites sent */
			echo '<p class="chkm-ok" role="status">' . esc_html( sprintf( _n( '%d invite sent.', '%d invites sent.', $sent, 'checkmate-checkin' ), $sent ) ) . '</p>';
		}
		$render = 'chkm_render_setup_' . $step;
		$render();
		?>
	</div>
	<?php
}

/**
 * The Back link and the main button of a step.
 *
 * @param string $step  Step key.
 * @param string $label Main button.
 * @param string $skip  Skip button, or '' for none.
 */
function chkm_setup_actions( $step, $label = '', $skip = '' ) {
	$back = chkm_setup_previous_step( $step );
	?>
	<p class="chkm-setup-actions">
		<button type="submit" class="<?php echo esc_attr( chkm_setup_button_class() ); ?>"><?php echo esc_html( '' !== $label ? $label : __( 'Continue', 'checkmate-checkin' ) ); ?></button>
		<?php if ( '' !== $skip ) : ?>
			<button type="submit" name="skip" value="1" class="<?php echo esc_attr( chkm_setup_secondary_class() ); ?>" formnovalidate><?php echo esc_html( $skip ); ?></button>
		<?php endif; ?>
		<?php if ( '' !== $back ) : ?>
			<a class="chkm-setup-back" href="<?php echo esc_url( chkm_setup_url( $back ) ); ?>">&larr; <?php esc_html_e( 'Back', 'checkmate-checkin' ); ?></a>
		<?php endif; ?>
	</p>
	<?php
}

/** Step 1: the organization's name and kind. */
function chkm_render_setup_org() {
	$org  = chkm_get_organization( chkm_default_organization_id() );
	$type = $org ? (string) $org->org_type : 'church';
	$type = 'other' === $type && ! chkm_setup_state()['org'] ? 'church' : $type;
	$tz   = wp_timezone_string();
	$utc  = in_array( $tz, array( 'UTC', '+00:00' ), true );
	if ( current_user_can( CHKM_CAP_MANAGE_SETTINGS ) && chkm_transfer_site_is_empty() ) :
		?>
		<p class="chkm-setup-import"><?php esc_html_e( 'Moving from another website?', 'checkmate-checkin' ); ?> <a href="<?php echo esc_url( chkm_transfer_url() ); ?>"><?php esc_html_e( 'Import your CheckMate export file instead', 'checkmate-checkin' ); ?></a></p>
		<?php
	endif;
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-setup-form">
		<?php chkm_setup_form_fields( 'org' ); ?>
		<h2><?php esc_html_e( 'Your church or organization', 'checkmate-checkin' ); ?></h2>
		<p class="chkm-setup-lead"><?php esc_html_e( 'Families see this name at the top of the app, on check-in screens and in every email.', 'checkmate-checkin' ); ?></p>
		<p class="chkm-setup-field">
			<label for="chkm-setup-name"><?php esc_html_e( 'Name', 'checkmate-checkin' ); ?></label>
			<input type="text" id="chkm-setup-name" name="org_name" required value="<?php echo esc_attr( chkm_organization_name() ); ?>">
		</p>
		<fieldset class="chkm-setup-field">
			<legend><?php esc_html_e( 'Kind', 'checkmate-checkin' ); ?></legend>
			<div class="chkm-setup-chips">
				<?php foreach ( chkm_organization_types() as $key => $label ) : ?>
					<label class="chkm-setup-chip"><input type="radio" name="org_type" value="<?php echo esc_attr( $key ); ?>" <?php checked( $type, $key ); ?>> <span><?php echo esc_html( $label ); ?></span></label>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<p class="<?php echo esc_attr( $utc ? 'chkm-alert' : 'chkm-note' ); ?>">
			<?php
			if ( $utc ) {
				esc_html_e( 'Your website\'s time zone is still UTC, so a Sunday 9:00 activity would open at the wrong hour. Set your city under Settings → General → Timezone first.', 'checkmate-checkin' );
				echo ' <a href="' . esc_url( admin_url( 'options-general.php#timezone_string' ) ) . '">' . esc_html__( 'Set the time zone', 'checkmate-checkin' ) . '</a>';
			} else {
				/* translators: %s: time zone, such as America/Chicago */
				echo esc_html( sprintf( __( 'Activity times use your website\'s time zone: %s.', 'checkmate-checkin' ), $tz ) );
			}
			?>
		</p>
		<?php chkm_setup_actions( 'org' ); ?>
	</form>
	<?php
}

/** Step 2: logo and colors. */
function chkm_render_setup_look() {
	$settings = chkm_get_branding_settings();
	$site     = chkm_site_brand();
	$in_app   = chkm_manage_in_app();
	$primary  = '' !== $settings['primary'] ? $settings['primary'] : CHKM_DEFAULT_PRIMARY;
	$logo     = $settings['logo_id'] ? (string) wp_get_attachment_image_url( $settings['logo_id'], 'medium' ) : '';
	$source   = $settings['source'];
	if ( 'default' === $source && ( '' !== $site['logo'] || '' !== $site['primary'] ) && 'unset' === get_option( CHKM_BRANDING_OPTION, 'unset' ) ) {
		$source = 'site'; // A first visit: suggest the website's own look when it has one.
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-setup-form">
		<?php chkm_setup_form_fields( 'look' ); ?>
		<h2><?php esc_html_e( 'Logo and colors', 'checkmate-checkin' ); ?></h2>
		<p class="chkm-setup-lead"><?php esc_html_e( 'So families know they are in the right place. Check in stays green and check out yellow whatever you choose, so they always mean the same.', 'checkmate-checkin' ); ?></p>
		<div class="chkm-branding chkm-setup-field">
			<div class="chkm-setup-cards">
				<?php foreach ( chkm_branding_sources() as $key => $label ) : ?>
					<label class="chkm-setup-card">
						<input type="radio" name="chkm_branding[source]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $source, $key ); ?>>
						<span class="chkm-setup-card-body">
							<strong><?php echo esc_html( $label ); ?></strong>
							<?php if ( 'default' === $key ) : ?>
								<span class="chkm-swatch" style="background:<?php echo esc_attr( CHKM_DEFAULT_PRIMARY ); ?>"></span>
							<?php elseif ( 'site' === $key || 'site_logo' === $key ) : ?>
								<span class="chkm-setup-brand">
									<?php if ( '' !== $site['logo'] ) : ?>
										<img src="<?php echo esc_url( $site['logo'] ); ?>" alt="">
									<?php endif; ?>
									<?php if ( '' !== $site['primary'] ) : ?>
										<span class="chkm-swatch" style="background:<?php echo esc_attr( $site['primary'] ); ?>"></span>
									<?php endif; ?>
									<?php if ( '' === $site['logo'] && '' === $site['primary'] ) : ?>
										<em><?php esc_html_e( 'No logo or theme color found on this website.', 'checkmate-checkin' ); ?></em>
									<?php endif; ?>
								</span>
							<?php else : ?>
								<span class="chkm-swatch" style="background:<?php echo esc_attr( $primary ); ?>"></span>
							<?php endif; ?>
						</span>
					</label>
				<?php endforeach; ?>
			</div>
			<div class="chkm-branding-site" hidden></div>
			<div class="chkm-branding-custom chkm-setup-custom">
				<p class="chkm-branding-site-logo">
					<?php if ( '' !== $site['logo'] ) : ?>
						<img src="<?php echo esc_url( $site['logo'] ); ?>" alt="">
					<?php else : ?>
						<em><?php esc_html_e( 'No logo or site icon found. Add one under Appearance → Customize → Site Identity.', 'checkmate-checkin' ); ?></em>
					<?php endif; ?>
				</p>
				<div class="chkm-branding-own-logo">
				<?php if ( ! $in_app ) : ?>
					<p>
						<input type="hidden" class="chkm-logo-id" name="chkm_branding[logo_id]" value="<?php echo esc_attr( (string) $settings['logo_id'] ); ?>">
						<span class="chkm-logo-preview"><?php echo '' !== $logo ? '<img src="' . esc_url( $logo ) . '" alt="">' : ''; ?></span>
						<button type="button" class="button chkm-logo-pick" data-title="<?php esc_attr_e( 'Choose a logo', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Choose logo', 'checkmate-checkin' ); ?></button>
						<button type="button" class="button-link chkm-logo-clear"<?php echo '' === $logo ? ' hidden' : ''; ?>><?php esc_html_e( 'Remove logo', 'checkmate-checkin' ); ?></button>
					</p>
				<?php elseif ( '' !== $logo ) : ?>
					<p class="chkm-logo-preview"><img src="<?php echo esc_url( $logo ); ?>" alt=""></p>
				<?php else : ?>
					<p class="chkm-note"><?php esc_html_e( 'To upload a logo, open this step in the WordPress dashboard (CheckMate → Setup), or use the website\'s logo.', 'checkmate-checkin' ); ?></p>
				<?php endif; ?>
				</div>
				<p><?php chkm_color_field( 'chkm_branding[primary]', $primary, __( 'Main color: buttons, links and headings', 'checkmate-checkin' ) ); ?></p>
				<p><?php chkm_color_field( 'chkm_branding[header]', '' !== $settings['header'] ? $settings['header'] : $primary, __( "Top bar of the app (and the phone's status bar)", 'checkmate-checkin' ) ); ?></p>
			</div>
		</div>
		<?php if ( $in_app ) : ?>
			<?php chkm_page_script( chkm_app_file_url( 'branding-admin.js' ), true ); ?>
		<?php endif; ?>
		<?php chkm_setup_actions( 'look' ); ?>
	</form>
	<?php
}

/** Step 3: sign-up mode and "QR codes only". */
function chkm_render_setup_join() {
	$signin  = chkm_get_signin_settings();
	$qr_only = 'unset' === get_option( CHKM_ACCESS_OPTION, 'unset' ) ? true : chkm_qr_only();
	$hints   = array(
		'open'     => __( 'Best for most churches. Families confirm their email with a code; nobody gets staff access until you add them to a workspace.', 'checkmate-checkin' ),
		'approval' => __( 'You or a CheckMate Manager approve each new account. Families can still check their own children in while they wait.', 'checkmate-checkin' ),
		'invite'   => __( 'Only people invited from a workspace can make an account. Guests can still check in without one.', 'checkmate-checkin' ),
	);
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-setup-form">
		<?php chkm_setup_form_fields( 'join' ); ?>
		<h2><?php esc_html_e( 'Who can join', 'checkmate-checkin' ); ?></h2>
		<p class="chkm-setup-lead"><?php esc_html_e( 'Families can always check in as guests, without an account. An account remembers their children, so next time is one tap.', 'checkmate-checkin' ); ?></p>
		<fieldset class="chkm-setup-field">
			<legend><?php esc_html_e( 'New accounts', 'checkmate-checkin' ); ?></legend>
			<div class="chkm-setup-cards chkm-setup-cards-list">
				<?php foreach ( chkm_signup_modes() as $key => $label ) : ?>
					<?php $parts = explode( ':', $label, 2 ); ?>
					<label class="chkm-setup-card">
						<input type="radio" name="signup_mode" value="<?php echo esc_attr( $key ); ?>" <?php checked( $signin['signup_mode'], $key ); ?>>
						<span class="chkm-setup-card-body">
							<strong><?php echo esc_html( trim( $parts[0] ) ); ?></strong>
							<span><?php echo esc_html( $hints[ $key ] ?? trim( $parts[1] ?? '' ) ); ?></span>
						</span>
					</label>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<fieldset class="chkm-setup-field">
			<legend><?php esc_html_e( 'Finding the app', 'checkmate-checkin' ); ?></legend>
			<label class="chkm-setup-card">
				<input type="checkbox" name="qr_only" value="1" <?php checked( $qr_only ); ?>>
				<span class="chkm-setup-card-body">
					<strong><?php esc_html_e( 'Only through your QR codes and links (recommended)', 'checkmate-checkin' ); ?></strong>
					<span><?php esc_html_e( 'The app and the sign-up page stay hidden from people who just browse your website. Anyone who scans a code you share, or opens a link from one of your emails, gets in, and their phone remembers it.', 'checkmate-checkin' ); ?></span>
				</span>
			</label>
		</fieldset>
		<?php chkm_setup_actions( 'join' ); ?>
	</form>
	<?php
}

/** Step 4: a starter program. */
function chkm_render_setup_program() {
	$made  = chkm_get_workspace( chkm_setup_state()['workspace'] );
	$first = $made ? 'keep' : 'sunday_kids';
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-setup-form">
		<?php chkm_setup_form_fields( 'program' ); ?>
		<h2><?php esc_html_e( 'Your first program', 'checkmate-checkin' ); ?></h2>
		<p class="chkm-setup-lead"><?php esc_html_e( 'Pick the one you run most. It comes ready to use, with rooms, the day and times, and sign-up questions or volunteer positions where they fit. Change anything later; add the others from Workspaces → Add workspace.', 'checkmate-checkin' ); ?></p>
		<div class="chkm-setup-cards chkm-setup-cards-list">
			<?php if ( $made ) : ?>
				<label class="chkm-setup-card">
					<input type="radio" name="starter" value="keep" checked>
					<span class="chkm-setup-card-body">
						<strong>
							<?php
							/* translators: %s: workspace name */
							echo esc_html( sprintf( __( 'Keep %s, made a moment ago', 'checkmate-checkin' ), $made->name ) );
							?>
						</strong>
						<span><?php esc_html_e( 'Go on to the next step without making another one.', 'checkmate-checkin' ); ?></span>
					</span>
				</label>
			<?php endif; ?>
			<?php foreach ( chkm_starter_templates() as $key => $starter ) : ?>
				<label class="chkm-setup-card" style="--chkm-tile:<?php echo esc_attr( $starter['color'] ); ?>">
					<input type="radio" name="starter" value="<?php echo esc_attr( $key ); ?>" <?php checked( $first, $key ); ?>>
					<span class="chkm-setup-card-body">
						<strong><span class="dashicons dashicons-<?php echo esc_attr( $starter['icon'] ); ?>" aria-hidden="true"></span> <?php echo esc_html( $starter['label'] ); ?></strong>
						<span><?php echo esc_html( $starter['summary'] ); ?></span>
						<?php foreach ( $starter['activities'] as $activity ) : ?>
							<span class="chkm-setup-detail"><?php echo esc_html( $activity['title'] . ': ' . chkm_setup_activity_when( $activity ) ); ?></span>
						<?php endforeach; ?>
						<?php if ( $starter['rooms'] ) : ?>
							<span class="chkm-setup-detail">
								<?php
								/* translators: %s: room names */
								echo esc_html( sprintf( __( 'Rooms: %s', 'checkmate-checkin' ), implode( ', ', wp_list_pluck( $starter['rooms'], 'name' ) ) ) );
								?>
							</span>
						<?php endif; ?>
						<?php foreach ( $starter['activities'] as $activity ) : ?>
							<?php if ( ! empty( $activity['positions'] ) ) : ?>
								<span class="chkm-setup-detail">
									<?php
									/* translators: %s: volunteer positions */
									echo esc_html( sprintf( __( 'Positions: %s', 'checkmate-checkin' ), implode( ', ', wp_list_pluck( $activity['positions'], 'name' ) ) ) );
									?>
								</span>
							<?php endif; ?>
						<?php endforeach; ?>
					</span>
				</label>
			<?php endforeach; ?>
		</div>
		<p class="chkm-setup-field">
			<label for="chkm-setup-ws-name"><?php esc_html_e( 'Name (optional)', 'checkmate-checkin' ); ?></label>
			<input type="text" id="chkm-setup-ws-name" name="name" placeholder="<?php esc_attr_e( 'Leave empty to use the name above, such as Sunday kids', 'checkmate-checkin' ); ?>">
		</p>
		<?php chkm_setup_actions( 'program', __( 'Create and continue', 'checkmate-checkin' ), __( 'Skip: I will set it up myself', 'checkmate-checkin' ) ); ?>
	</form>
	<?php
}

/** Step 5: invite the team. */
function chkm_render_setup_team() {
	$ws = chkm_get_workspace( chkm_setup_state()['workspace'] );
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-setup-form">
		<?php chkm_setup_form_fields( 'team' ); ?>
		<h2><?php esc_html_e( 'Invite your team', 'checkmate-checkin' ); ?></h2>
		<?php if ( ! $ws ) : ?>
			<p class="chkm-setup-lead"><?php esc_html_e( 'Once you have a workspace, invite people from its People tab.', 'checkmate-checkin' ); ?></p>
			<?php chkm_setup_actions( 'team' ); ?>
		<?php else : ?>
			<?php $roles = chkm_get_workspace_roles( (int) $ws->id ); ?>
			<p class="chkm-setup-lead">
				<?php
				/* translators: %s: workspace name */
				echo esc_html( sprintf( __( 'Each person gets an email with a link to join %s. They need no WordPress account and never see the WordPress dashboard.', 'checkmate-checkin' ), $ws->name ) );
				?>
			</p>
			<p class="chkm-setup-field">
				<label for="chkm-setup-emails"><?php esc_html_e( 'Email addresses, one per line', 'checkmate-checkin' ); ?></label>
				<textarea id="chkm-setup-emails" name="emails" rows="4" placeholder="leader@example.org"></textarea>
			</p>
			<p class="chkm-setup-field">
				<label for="chkm-setup-role"><?php esc_html_e( 'As', 'checkmate-checkin' ); ?></label>
				<select id="chkm-setup-role" name="role">
					<?php foreach ( $roles as $key => $role ) : ?>
						<?php
						if ( CHKM_WORKSPACE_ADMIN_ROLE === $key ) {
							continue;
						}
						?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, 'staff' ); ?>><?php echo esc_html( $role->label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<?php
			chkm_hint(
				array(
					__( 'Coordinator: runs the program, its activities, sign-ups and reports.', 'checkmate-checkin' ),
					__( 'Staff: checks children in and out, sees allergies and Who\'s here, and can run a check-in tablet.', 'checkmate-checkin' ),
					__( 'Volunteer: sees and answers their own serving schedule.', 'checkmate-checkin' ),
					__( 'Invite people with different roles one group at a time, or change roles later under People.', 'checkmate-checkin' ),
				),
				__( 'Which role?', 'checkmate-checkin' )
			);
			?>
			<?php chkm_setup_actions( 'team', __( 'Send invites', 'checkmate-checkin' ), __( 'Skip for now', 'checkmate-checkin' ) ); ?>
		<?php endif; ?>
	</form>
	<?php
}

/**
 * One QR code card on the Share step.
 *
 * @param string $title Heading.
 * @param string $text  What it is for.
 * @param string $url   Link.
 */
function chkm_render_setup_qr_card( $title, $text, $url ) {
	$svg = chkm_qr_svg( $url, 240, $title );
	?>
	<section class="chkm-setup-qr">
		<div class="chkm-setup-qr-code"><?php echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by chkm_qr_svg() from escaped parts. ?></div>
		<div class="chkm-setup-qr-text">
			<h3><?php echo esc_html( $title ); ?></h3>
			<p class="chkm-setup-qr-org"><?php echo esc_html( chkm_organization_name() ); ?></p>
			<p><?php echo esc_html( $text ); ?></p>
			<p class="chkm-setup-qr-link"><input type="text" readonly value="<?php echo esc_attr( $url ); ?>" aria-label="<?php esc_attr_e( 'Link', 'checkmate-checkin' ); ?>" onclick="this.select()"></p>
			<p class="chkm-setup-qr-buttons">
				<button type="button" class="<?php echo esc_attr( chkm_manage_in_app() ? 'chkm-small-button' : 'button' ); ?>" data-chkm-copy="<?php echo esc_attr( $url ); ?>" data-done="<?php esc_attr_e( 'Copied', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Copy link', 'checkmate-checkin' ); ?></button>
				<button type="button" class="<?php echo esc_attr( chkm_manage_in_app() ? 'chkm-small-button' : 'button' ); ?>" data-chkm-show><?php esc_html_e( 'Show full screen', 'checkmate-checkin' ); ?></button>
				<button type="button" class="<?php echo esc_attr( chkm_manage_in_app() ? 'chkm-small-button' : 'button' ); ?>" data-chkm-print><?php esc_html_e( 'Print', 'checkmate-checkin' ); ?></button>
			</p>
		</div>
	</section>
	<?php
}

/** Step 6: the QR codes, then done. */
function chkm_render_setup_share() {
	$ws       = chkm_get_workspace( chkm_setup_state()['workspace'] );
	$events   = $ws ? chkm_get_events( array( 'workspace_ids' => array( (int) $ws->id ) ) ) : array();
	$starters = chkm_starter_templates();
	$key      = chkm_setup_state()['starter'];
	$next     = $ws && isset( $starters[ $key ] ) ? $starters[ $key ]['next'] : array();
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-setup-form">
		<?php chkm_setup_form_fields( 'share' ); ?>
		<h2><?php esc_html_e( 'Share your QR code', 'checkmate-checkin' ); ?></h2>
		<p class="chkm-setup-lead"><?php esc_html_e( 'No printer needed. Show the code on a screen at the welcome desk or in the slides before the service, put the link in your church email or on your website, or print one sign if you like. Families scan it with their phone camera.', 'checkmate-checkin' ); ?></p>
		<div class="chkm-setup-qrs">
			<?php foreach ( $events as $event ) : ?>
				<?php
				if ( ! empty( $event->registration_enabled ) && '' !== chkm_registration_url( $event ) ) {
					chkm_render_setup_qr_card(
						/* translators: %s: activity */
						sprintf( __( 'Sign up for %s', 'checkmate-checkin' ), $event->title ),
						__( 'Families scan to sign up ahead of time.', 'checkmate-checkin' ),
						chkm_registration_url( $event )
					);
				}
				if ( ! empty( $event->checkin_enabled ) || empty( $event->registration_enabled ) ) {
					chkm_render_setup_qr_card(
						/* translators: %s: activity */
						sprintf( __( 'Check in: %s', 'checkmate-checkin' ), $event->title ),
						__( 'Scan to check in. First time? It takes about a minute, and next time is one tap.', 'checkmate-checkin' ),
						chkm_event_url( $event )
					);
				}
				?>
			<?php endforeach; ?>
			<?php
			chkm_render_setup_qr_card(
				__( 'Get the app', 'checkmate-checkin' ),
				__( 'Families and staff scan to make an account and add the app to their home screen, before their first visit.', 'checkmate-checkin' ),
				chkm_access_link( 'signup' )
			);
			?>
		</div>
		<?php if ( $next ) : ?>
			<h3><?php esc_html_e( 'Before your first day', 'checkmate-checkin' ); ?></h3>
			<ul class="chkm-setup-next">
				<?php foreach ( $next as $line ) : ?>
					<li><?php echo esc_html( $line ); ?></li>
				<?php endforeach; ?>
				<li><?php esc_html_e( 'Check your own family in once, then check them out, so you know what families will see.', 'checkmate-checkin' ); ?></li>
				<li><a href="<?php echo esc_url( chkm_app_url( array( 's' => 'practice' ) ) ); ?>"><?php esc_html_e( 'Rehearse with your team in practice mode, with sample families and nothing sent to anyone.', 'checkmate-checkin' ); ?></a></li>
			</ul>
		<?php endif; ?>
		<?php chkm_setup_actions( 'share', __( 'Finish', 'checkmate-checkin' ) ); ?>
	</form>
	<?php
	if ( ! chkm_manage_in_app() ) {
		return;
	}
	?>
	<?php chkm_page_script( chkm_app_file_url( 'setup.js' ), true ); ?>
	<?php
}

// ---------------------------------------------------------------------------
// "Getting ready" checklist
// ---------------------------------------------------------------------------

/**
 * The checklist's items and whether each is done.
 *
 * @return array<int, array{label: string, done: bool, url: string}>
 */
function chkm_ready_items() {
	global $wpdb;
	$state = chkm_setup_state();
	$ws    = chkm_get_workspace( $state['workspace'] );
	$any   = $ws ? $ws : ( chkm_get_workspaces() ? chkm_get_workspaces()[0] : null );
	$team  = $state['invited'] || ( $any && count( chkm_get_workspace_people( (int) $any->id ) ) > 1 );
	$table = chkm_table( 'attendance' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$tried = (bool) $wpdb->get_var( "SELECT id FROM {$table} LIMIT 1" );
	$try   = chkm_app_url();
	if ( $any ) {
		foreach ( chkm_get_events( array( 'workspace_ids' => array( (int) $any->id ) ) ) as $event ) {
			if ( chkm_checkin_is_open( $event ) ) {
				$try = chkm_app_url(
					array(
						's'     => 'checkin',
						'event' => (int) $event->id,
					)
				);
				break;
			}
		}
	}
	return array(
		array(
			'label' => __( 'Name your church and choose its look', 'checkmate-checkin' ),
			'done'  => $state['org'] || $state['completed'],
			'url'   => chkm_setup_url( 'org' ),
		),
		array(
			'label' => __( 'Make your first program', 'checkmate-checkin' ),
			'done'  => (bool) $any,
			'url'   => chkm_setup_url( 'program' ),
		),
		array(
			'label' => __( 'Invite your team', 'checkmate-checkin' ),
			'done'  => $team,
			'url'   => chkm_setup_url( 'team' ),
		),
		array(
			'label' => __( 'Share the QR code', 'checkmate-checkin' ),
			'done'  => $state['shared'],
			'url'   => chkm_setup_url( 'share' ),
		),
		array(
			'label' => __( 'Try a check-in with your own family', 'checkmate-checkin' ),
			'done'  => $tried,
			'url'   => $try,
		),
	);
}

/**
 * The "Getting ready" checklist, for people who may run the wizard, until
 * they hide it. Shown on the app's Home and the Workspaces screen.
 *
 * @param bool $in_app Shown in the app: its links and form answer there.
 */
function chkm_render_ready_checklist( $in_app = false ) {
	if ( ! chkm_may_run_setup() || chkm_setup_state()['hide_ready'] ) {
		return;
	}
	$was = chkm_manage_in_app();
	chkm_manage_in_app( $in_app );
	$items = chkm_ready_items();
	$done  = count( array_filter( wp_list_pluck( $items, 'done' ) ) );
	$all   = count( $items ) === $done;
	?>
	<section class="chkm-ready<?php echo $all ? ' chkm-ready-all' : ''; ?>">
		<h2>
			<?php
			if ( $all ) {
				esc_html_e( 'You\'re ready', 'checkmate-checkin' );
			} elseif ( ! $done ) {
				esc_html_e( 'Set up CheckMate', 'checkmate-checkin' );
			} else {
				/* translators: 1: steps done, 2: all steps */
				echo esc_html( sprintf( __( 'Getting ready: %1$d of %2$d', 'checkmate-checkin' ), $done, count( $items ) ) );
			}
			?>
		</h2>
		<?php if ( ! $done ) : ?>
			<p><?php esc_html_e( 'A few minutes from here to a QR code families can scan.', 'checkmate-checkin' ); ?></p>
			<p><a class="<?php echo esc_attr( chkm_setup_button_class() ); ?>" href="<?php echo esc_url( chkm_setup_url() ); ?>"><?php esc_html_e( 'Start setup', 'checkmate-checkin' ); ?></a></p>
		<?php else : ?>
			<ol class="chkm-ready-list">
				<?php foreach ( $items as $item ) : ?>
					<li class="<?php echo $item['done'] ? 'chkm-ready-done' : ''; ?>">
						<?php if ( $item['done'] ) : ?>
							<span class="chkm-ready-mark" aria-hidden="true">✓</span> <span><?php echo esc_html( $item['label'] ); ?></span>
							<span class="screen-reader-text"><?php esc_html_e( '(done)', 'checkmate-checkin' ); ?></span>
						<?php else : ?>
							<span class="chkm-ready-mark" aria-hidden="true"></span> <a href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['label'] ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-ready-hide">
			<?php chkm_setup_form_fields( 'hide_ready' ); ?>
			<button type="submit" class="button-link"><?php echo esc_html( $all ? __( 'Hide this', 'checkmate-checkin' ) : __( 'Hide this list', 'checkmate-checkin' ) ); ?></button>
		</form>
	</section>
	<?php
	chkm_manage_in_app( $was );
}
