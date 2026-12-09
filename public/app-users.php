<?php
/**
 * The app's Users screen (?s=users): every CheckMate account in one place,
 * for Administrators and CheckMate Managers, without wp-admin.
 *
 * The list searches and filters accounts (waiting for approval, email not
 * confirmed, locked, managers, members). One account shows its access, its
 * status, how it signs in, the workspaces it belongs to with its role in each
 * (never what is inside them), its household's name, and its site-wide
 * history, with the actions chkm_user_ops_for() allows (see includes/users.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Address of the Users screen.
 *
 * @param array $args user, filter, q, paged, m.
 * @return string
 */
function chkm_app_users_url( array $args = array() ) {
	return chkm_app_url( array_merge( array( 's' => 'users' ), array_filter( $args, 'strlen' ) ) );
}

add_action( 'admin_post_chkm_users', 'chkm_handle_users' );
/** Form handler for the Users screen: every action checks its rule again. */
function chkm_handle_users() {
	check_admin_referer( 'chkm_users' );
	$post    = wp_unslash( $_POST );
	$user_id = absint( $post['user_id'] ?? 0 );
	$op      = sanitize_key( (string) ( $post['op'] ?? '' ) );
	$user    = get_userdata( $user_id );
	if ( ! $user || ! in_array( $op, chkm_user_ops_for( $user ), true ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$back = function ( $msg, $gone = false ) use ( $user_id ) {
		wp_safe_redirect(
			chkm_app_users_url(
				array(
					'user' => $gone ? '' : (string) $user_id,
					'm'    => $msg,
				)
			)
		);
		exit;
	};
	switch ( $op ) {
		case 'approve':
			$back( chkm_approve_account( $user_id ) ? 'user_approved' : 'user_error' );
			break;
		case 'decline':
			if ( chkm_decline_account( $user_id ) ) {
				$back( 'user_declined', true );
			}
			$back( 'user_error' );
			break;
		case 'resend':
			if ( get_transient( 'chkm_resent_' . $user_id ) ) {
				$back( 'user_resend_wait' );
			}
			set_transient( 'chkm_resent_' . $user_id, 1, 5 * MINUTE_IN_SECONDS );
			chkm_send_verification( $user );
			chkm_log( 'verification_resent', null, 'user', $user_id );
			$back( 'user_resent' );
			break;
		case 'reset':
			$sent = retrieve_password( $user->user_login );
			if ( true !== $sent ) {
				$back( 'user_error' );
			}
			chkm_log( 'password_reset_sent', null, 'user', $user_id );
			$back( 'user_reset_sent' );
			break;
		case 'lock':
			$back( chkm_lock_account( $user_id, (string) ( $post['reason'] ?? '' ) ) ? 'user_locked' : 'user_error' );
			break;
		case 'unlock':
			$back( chkm_unlock_account( $user_id ) ? 'user_unlocked' : 'user_error' );
			break;
		case 'access':
			$access = sanitize_key( (string) ( $post['access'] ?? '' ) );
			$back( chkm_set_checkmate_access( $user_id, $access ) ? 'user_access' : 'user_unchanged' );
			break;
	}
	$back( 'user_error' );
}

/**
 * The Users screen's messages.
 *
 * @return array<string, array{0: bool, 1: string}>
 */
function chkm_app_users_messages() {
	return array(
		'user_approved'    => array( true, __( 'Account approved. They got an email and can sign in now.', 'checkmate-checkin' ) ),
		'user_declined'    => array( true, __( 'Account declined and deleted.', 'checkmate-checkin' ) ),
		'user_resent'      => array( true, __( 'A new confirmation link is on its way to their email.', 'checkmate-checkin' ) ),
		'user_resend_wait' => array( false, __( 'A link was sent a few minutes ago. Please wait 5 minutes before sending another.', 'checkmate-checkin' ) ),
		'user_reset_sent'  => array( true, __( 'They got an email with a link to choose a new password.', 'checkmate-checkin' ) ),
		'user_locked'      => array( true, __( 'Account locked and signed out everywhere. Their household and history are kept.', 'checkmate-checkin' ) ),
		'user_unlocked'    => array( true, __( 'Account unlocked. They can sign in again.', 'checkmate-checkin' ) ),
		'user_access'      => array( true, __( 'CheckMate access changed. Their WordPress role stays as it was.', 'checkmate-checkin' ) ),
		'user_unchanged'   => array( true, __( 'Nothing changed.', 'checkmate-checkin' ) ),
		'user_error'       => array( false, __( 'That could not be done.', 'checkmate-checkin' ) ),
	);
}

/**
 * Open a form that posts one action for one account.
 *
 * @param WP_User $user  The account.
 * @param string  $op    Action.
 * @param string  $css_class Extra class.
 */
function chkm_app_user_form( $user, $op, $css_class = '' ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="chkm-user-action ' . esc_attr( $css_class ) . '">';
	echo '<input type="hidden" name="action" value="chkm_users">';
	echo '<input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
	echo '<input type="hidden" name="user_id" value="' . esc_attr( (string) $user->ID ) . '">';
	wp_nonce_field( 'chkm_users' );
}

/**
 * Status tags for an account.
 *
 * @param WP_User $user The account.
 * @return array<string, string> Class suffix => label.
 */
function chkm_user_tags( $user ) {
	$tags = array();
	if ( chkm_account_locked( $user->ID ) ) {
		$tags['locked'] = __( 'Locked', 'checkmate-checkin' );
	}
	if ( get_user_meta( $user->ID, 'chkm_pending', true ) ) {
		$tags['pending'] = __( 'Waiting for approval', 'checkmate-checkin' );
	}
	if ( get_user_meta( $user->ID, 'chkm_unverified', true ) ) {
		$tags['unverified'] = __( 'Email not confirmed', 'checkmate-checkin' );
	}
	return $tags;
}

/**
 * Print status tags.
 *
 * @param array<string, string> $tags From chkm_user_tags().
 */
function chkm_print_user_tags( array $tags ) {
	foreach ( $tags as $key => $label ) {
		echo '<span class="chkm-user-tag chkm-user-tag-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</span>';
	}
}

/** The Users screen: one account, or the list. */
function chkm_render_app_users() {
	if ( ! chkm_may_manage_users() ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only routing.
	$user_id = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0;
	$user    = $user_id ? get_userdata( $user_id ) : false;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only message key.
	$msg      = isset( $_GET['m'] ) ? sanitize_key( wp_unslash( $_GET['m'] ) ) : '';
	$messages = chkm_app_users_messages();
	if ( isset( $messages[ $msg ] ) ) {
		printf( '<p class="%1$s" role="status">%2$s</p>', $messages[ $msg ][0] ? 'chkm-ok' : 'chkm-alert', esc_html( $messages[ $msg ][1] ) );
	}
	if ( $user ) {
		chkm_render_app_user( $user );
		return;
	}
	chkm_render_app_user_list();
}

/** Hidden fields of a GET form that reloads the Users screen: the app address's own query args. */
function chkm_app_users_get_fields() {
	$fields = array();
	wp_parse_str( (string) wp_parse_url( chkm_app_url(), PHP_URL_QUERY ), $fields );
	$fields['s'] = 'users';
	foreach ( $fields as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '">';
	}
}

/** The list of accounts, with search, filters and pages. */
function chkm_render_app_user_list() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only search and filters.
	$search = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	$filter = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'all';
	$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$filters = chkm_user_filters();
	$filter  = isset( $filters[ $filter ] ) ? $filter : 'all';
	$found   = chkm_find_users(
		array(
			'search' => $search,
			'filter' => $filter,
			'page'   => $page,
		)
	);
	$counts  = chkm_workspace_counts( wp_list_pluck( $found['users'], 'ID' ) );
	$levels  = chkm_access_labels();
	$pending = count( chkm_pending_accounts() );
	?>
	<h1><?php esc_html_e( 'Users', 'checkmate-checkin' ); ?></h1>
	<?php chkm_hint( __( 'Everyone with an account on this site. You see which workspaces each person belongs to, not what is inside them.', 'checkmate-checkin' ) ); ?>
	<form method="get" action="<?php echo esc_url( chkm_app_url() ); ?>" class="chkm-form chkm-user-search" role="search">
		<?php chkm_app_users_get_fields(); ?>
		<?php if ( 'all' !== $filter ) : ?>
			<input type="hidden" name="filter" value="<?php echo esc_attr( $filter ); ?>">
		<?php endif; ?>
		<label class="screen-reader-text" for="chkm-user-q"><?php esc_html_e( 'Search by name, username or email', 'checkmate-checkin' ); ?></label>
		<input type="search" id="chkm-user-q" name="q" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search by name, username or email', 'checkmate-checkin' ); ?>">
		<button type="submit" class="chkm-button"><?php esc_html_e( 'Search', 'checkmate-checkin' ); ?></button>
	</form>
	<nav class="chkm-user-filters" aria-label="<?php esc_attr_e( 'Show', 'checkmate-checkin' ); ?>">
		<?php foreach ( $filters as $key => $label ) : ?>
			<?php
			$filter_url = chkm_app_users_url(
				array(
					'filter' => 'all' === $key ? '' : $key,
					'q'      => $search,
				)
			);
			?>
			<a href="<?php echo esc_url( $filter_url ); ?>"<?php echo $key === $filter ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( $label ); ?>
				<?php if ( 'pending' === $key && $pending ) : ?>
					<span class="chkm-user-count"><?php echo esc_html( number_format_i18n( $pending ) ); ?></span>
				<?php endif; ?>
			</a>
		<?php endforeach; ?>
	</nav>
	<p class="chkm-meta">
		<?php
		/* translators: %s: number of accounts */
		echo esc_html( sprintf( _n( '%s account', '%s accounts', $found['total'], 'checkmate-checkin' ), number_format_i18n( $found['total'] ) ) );
		?>
	</p>
	<?php if ( ! $found['users'] ) : ?>
		<p class="chkm-note"><?php esc_html_e( 'No accounts match.', 'checkmate-checkin' ); ?></p>
		<?php
		return;
	endif;
	?>
	<ul class="chkm-event-list chkm-user-list">
		<?php foreach ( $found['users'] as $user ) : ?>
			<?php
			$level = chkm_access_level( (array) $user->roles );
			$n     = $counts[ (int) $user->ID ] ?? 0;
			$meta  = array(
				$user->user_email,
				$levels[ $level ],
				/* translators: %d: number of workspaces */
				sprintf( _n( '%d workspace', '%d workspaces', $n, 'checkmate-checkin' ), $n ),
			);
			?>
			<li>
				<a href="<?php echo esc_url( chkm_app_users_url( array( 'user' => (string) $user->ID ) ) ); ?>">
					<strong><?php echo esc_html( $user->display_name ); ?></strong>
					<?php chkm_print_user_tags( chkm_user_tags( $user ) ); ?>
					<span><?php echo esc_html( implode( ' · ', $meta ) ); ?></span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if ( $found['pages'] > 1 ) : ?>
		<nav class="chkm-user-pages" aria-label="<?php esc_attr_e( 'Pages', 'checkmate-checkin' ); ?>">
			<?php
			$args = array(
				'filter' => 'all' === $filter ? '' : $filter,
				'q'      => $search,
			);
			if ( $page > 1 ) {
				echo '<a href="' . esc_url( chkm_app_users_url( $args + array( 'paged' => (string) ( $page - 1 ) ) ) ) . '">' . esc_html__( 'Previous', 'checkmate-checkin' ) . '</a>';
			}
			/* translators: 1: page, 2: number of pages */
			echo '<span>' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'checkmate-checkin' ), $page, $found['pages'] ) ) . '</span>';
			if ( $page < $found['pages'] ) {
				echo '<a href="' . esc_url( chkm_app_users_url( $args + array( 'paged' => (string) ( $page + 1 ) ) ) ) . '">' . esc_html__( 'Next', 'checkmate-checkin' ) . '</a>';
			}
			?>
		</nav>
	<?php endif; ?>
	<?php
}

/**
 * One account: who they are, their workspaces, their history and what may be
 * done to it.
 *
 * @param WP_User $user The account.
 */
function chkm_render_app_user( $user ) {
	$level     = chkm_access_level( (array) $user->roles );
	$levels    = chkm_access_labels();
	$ops       = chkm_user_ops_for( $user );
	$phone     = (string) get_user_meta( $user->ID, 'chkm_phone', true );
	$household = chkm_get_household_for_user( $user->ID );
	$spaces    = chkm_user_workspace_list( $user->ID );
	$google    = in_array( 'google', wp_list_pluck( chkm_user_logins( $user->ID ), 'provider' ), true );
	$no_pass   = (bool) get_user_meta( $user->ID, 'chkm_no_password', true );
	$date      = get_option( 'date_format' );
	?>
	<p class="chkm-user-back"><a href="<?php echo esc_url( chkm_app_users_url() ); ?>">&larr; <?php esc_html_e( 'All users', 'checkmate-checkin' ); ?></a></p>
	<h1><?php echo esc_html( $user->display_name ); ?></h1>
	<p><?php chkm_print_user_tags( chkm_user_tags( $user ) ); ?></p>
	<dl class="chkm-user-facts">
		<dt><?php esc_html_e( 'Email', 'checkmate-checkin' ); ?></dt>
		<dd><a href="mailto:<?php echo esc_attr( $user->user_email ); ?>"><?php echo esc_html( $user->user_email ); ?></a></dd>
		<?php if ( '' !== $phone ) : ?>
			<dt><?php esc_html_e( 'Phone', 'checkmate-checkin' ); ?></dt>
			<dd><a href="tel:<?php echo esc_attr( $phone ); ?>"><?php echo esc_html( $phone ); ?></a></dd>
		<?php endif; ?>
		<dt><?php esc_html_e( 'Username', 'checkmate-checkin' ); ?></dt>
		<dd><?php echo esc_html( $user->user_login ); ?></dd>
		<dt><?php esc_html_e( 'CheckMate access', 'checkmate-checkin' ); ?></dt>
		<dd><?php echo esc_html( $levels[ $level ] ); ?></dd>
		<dt><?php esc_html_e( 'Signs in with', 'checkmate-checkin' ); ?></dt>
		<dd>
			<?php
			$ways = array();
			if ( ! $no_pass ) {
				$ways[] = __( 'Password', 'checkmate-checkin' );
			}
			if ( $google ) {
				$ways[] = __( 'Google', 'checkmate-checkin' );
			}
			echo esc_html( $ways ? implode( ', ', $ways ) : __( 'Email link', 'checkmate-checkin' ) );
			?>
		</dd>
		<dt><?php esc_html_e( 'Joined', 'checkmate-checkin' ); ?></dt>
		<dd><?php echo esc_html( wp_date( $date, strtotime( $user->user_registered . ' UTC' ) ) ); ?></dd>
		<dt><?php esc_html_e( 'Household', 'checkmate-checkin' ); ?></dt>
		<dd>
			<?php
			if ( ! $household ) {
				esc_html_e( 'None yet', 'checkmate-checkin' );
			} elseif ( current_user_can( 'chkm_admin_area' ) && chkm_user_can_see_household( (int) $household->id ) ) {
				echo '<a href="' . esc_url( chkm_households_admin_url( array( 'household' => (int) $household->id ) ) ) . '">' . esc_html( $household->household_name ) . '</a>';
			} else {
				echo esc_html( $household->household_name );
			}
			?>
		</dd>
	</dl>
	<?php if ( chkm_account_locked( $user->ID ) && '' !== (string) get_user_meta( $user->ID, 'chkm_locked_reason', true ) ) : ?>
		<p class="chkm-alert">
			<?php
			/* translators: %s: reason */
			echo esc_html( sprintf( __( 'Locked because: %s', 'checkmate-checkin' ), (string) get_user_meta( $user->ID, 'chkm_locked_reason', true ) ) );
			?>
		</p>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Workspaces', 'checkmate-checkin' ); ?></h2>
	<?php if ( ! $spaces ) : ?>
		<p class="chkm-note"><?php esc_html_e( 'Not in any workspace.', 'checkmate-checkin' ); ?></p>
	<?php else : ?>
		<ul class="chkm-user-spaces">
			<?php foreach ( $spaces as $space ) : ?>
				<li>
					<span class="chkm-app-dot" style="background:<?php echo esc_attr( chkm_sanitize_color( $space['color'] ) ); ?>" aria-hidden="true"></span>
					<strong><?php echo esc_html( $space['name'] ); ?></strong>
					<span>
						<?php
						$bits = array( $space['role'] );
						if ( $space['owner'] ) {
							$bits[] = __( 'Owner', 'checkmate-checkin' );
						}
						if ( 'active' !== $space['status'] ) {
							$bits[] = chkm_workspace_status_label( $space['status'] );
						}
						echo esc_html( implode( ' · ', $bits ) );
						?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php chkm_hint( __( 'Roles are given in each workspace, under Manage workspaces → People.', 'checkmate-checkin' ) ); ?>
	<?php endif; ?>

	<?php if ( $ops ) : ?>
		<h2><?php esc_html_e( 'Actions', 'checkmate-checkin' ); ?></h2>
		<div class="chkm-user-actions">
			<?php if ( in_array( 'approve', $ops, true ) ) : ?>
				<?php chkm_app_user_form( $user, 'approve' ); ?>
					<button type="submit" class="chkm-button"><?php esc_html_e( 'Approve account', 'checkmate-checkin' ); ?></button>
				</form>
			<?php endif; ?>
			<?php if ( in_array( 'decline', $ops, true ) ) : ?>
				<?php chkm_app_user_form( $user, 'decline' ); ?>
					<button type="submit" class="chkm-button chkm-button-secondary chkm-danger" data-chkm-confirm="<?php esc_attr_e( 'Decline and delete this account? This cannot be undone.', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Decline and delete', 'checkmate-checkin' ); ?></button>
				</form>
			<?php endif; ?>
			<?php if ( in_array( 'resend', $ops, true ) ) : ?>
				<?php chkm_app_user_form( $user, 'resend' ); ?>
					<button type="submit" class="chkm-button chkm-button-secondary"><?php esc_html_e( 'Send the confirmation email again', 'checkmate-checkin' ); ?></button>
				</form>
			<?php endif; ?>
			<?php if ( in_array( 'reset', $ops, true ) ) : ?>
				<?php chkm_app_user_form( $user, 'reset' ); ?>
					<button type="submit" class="chkm-button chkm-button-secondary"><?php esc_html_e( 'Email a password reset link', 'checkmate-checkin' ); ?></button>
				</form>
			<?php endif; ?>
			<?php if ( in_array( 'access', $ops, true ) ) : ?>
				<?php chkm_app_user_form( $user, 'access', 'chkm-form' ); ?>
					<label><span><?php esc_html_e( 'CheckMate access', 'checkmate-checkin' ); ?></span>
						<select name="access">
							<?php foreach ( array( 'member', 'manager', 'none' ) as $key ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $level, $key ); ?>><?php echo esc_html( $levels[ $key ] ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<?php chkm_hint( __( 'A CheckMate Manager oversees every workspace (name, owner and status) and approves accounts. It never gives WordPress admin rights.', 'checkmate-checkin' ) ); ?>
					<button type="submit" class="chkm-button chkm-button-secondary"><?php esc_html_e( 'Save access', 'checkmate-checkin' ); ?></button>
				</form>
			<?php endif; ?>
			<?php if ( in_array( 'lock', $ops, true ) ) : ?>
				<?php chkm_app_user_form( $user, 'lock', 'chkm-form' ); ?>
					<label><span><?php esc_html_e( 'Reason (kept in the history)', 'checkmate-checkin' ); ?></span>
						<input type="text" name="reason" maxlength="200">
					</label>
					<button type="submit" class="chkm-button chkm-button-secondary chkm-danger" data-chkm-confirm="<?php esc_attr_e( 'Lock this account? They are signed out everywhere and cannot sign in until it is unlocked.', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Lock account', 'checkmate-checkin' ); ?></button>
				</form>
			<?php endif; ?>
			<?php if ( in_array( 'unlock', $ops, true ) ) : ?>
				<?php chkm_app_user_form( $user, 'unlock' ); ?>
					<button type="submit" class="chkm-button"><?php esc_html_e( 'Unlock account', 'checkmate-checkin' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
	<?php elseif ( 'admin' === $level ) : ?>
		<p class="chkm-note"><?php esc_html_e( 'WordPress Administrators are managed in WordPress, under Users.', 'checkmate-checkin' ); ?></p>
	<?php elseif ( get_current_user_id() !== (int) $user->ID ) : ?>
		<p class="chkm-note"><?php esc_html_e( 'This account has WordPress rights of its own, so only an Administrator can change it.', 'checkmate-checkin' ); ?></p>
	<?php endif; ?>

	<?php $history = chkm_user_history( $user->ID ); ?>
	<?php if ( $history ) : ?>
		<h2><?php esc_html_e( 'History', 'checkmate-checkin' ); ?></h2>
		<ul class="chkm-user-history">
			<?php foreach ( $history as $row ) : ?>
				<?php
				$details = json_decode( (string) $row->details, true );
				$who     = $row->display_name && (int) $row->user_id !== (int) $user->ID ? $row->display_name : '';
				?>
				<li>
					<time datetime="<?php echo esc_attr( gmdate( 'c', strtotime( $row->created_at . ' UTC' ) ) ); ?>"><?php echo esc_html( wp_date( $date . ' ' . get_option( 'time_format' ), strtotime( $row->created_at . ' UTC' ) ) ); ?></time>
					<?php echo esc_html( chkm_describe_user_log( (string) $row->action, is_array( $details ) ? $details : array() ) ); ?>
					<?php if ( '' !== $who ) : ?>
						<?php /* translators: %s: person who did it */ ?>
						<span class="chkm-meta"><?php echo esc_html( sprintf( __( 'by %s', 'checkmate-checkin' ), $who ) ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php
}

/** Home's link to the Users screen, with a note when accounts wait for approval. */
function chkm_render_app_user_links() {
	if ( ! chkm_may_manage_users() ) {
		return;
	}
	$pending = count( chkm_pending_accounts() );
	?>
	<?php if ( $pending ) : ?>
		<p class="chkm-alert">
			<a href="<?php echo esc_url( chkm_app_users_url( array( 'filter' => 'pending' ) ) ); ?>">
				<?php
				/* translators: %d: number of accounts */
				echo esc_html( sprintf( _n( '%d new account is waiting for approval.', '%d new accounts are waiting for approval.', $pending, 'checkmate-checkin' ), $pending ) );
				?>
			</a>
		</p>
	<?php endif; ?>
	<p class="chkm-app-manage-links">
		<a class="chkm-button chkm-button-secondary" href="<?php echo esc_url( chkm_app_users_url() ); ?>"><?php esc_html_e( 'Manage users', 'checkmate-checkin' ); ?></a>
	</p>
	<?php
}
