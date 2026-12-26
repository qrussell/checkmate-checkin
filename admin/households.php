<?php
/**
 * CheckMate → People: the People directory shared by every workspace. Find,
 * add and edit any household, its people (with notes for staff), who may pick
 * up its children, its owner account and its family code, and export
 * everyone's contact details. Users with chkm_manage_people (Administrators
 * and CheckMate Managers) can open it, and each sees only the households of
 * the workspaces they belong to, plus the ones they added.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Admin URL of the households screen, with optional query args. */
function chkm_households_admin_url( array $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'chkm-households' ), $args ), admin_url( 'admin.php' ) );
}

add_action( 'admin_post_chkm_admin_household', 'chkm_handle_admin_household' );
add_action( 'admin_enqueue_scripts', 'chkm_people_assets' );
/**
 * Styles for the People screen.
 *
 * @param string $hook Current admin page hook.
 */
function chkm_people_assets( $hook ) {
	if ( chkm_admin_hook( 'people' ) === $hook ) {
		wp_enqueue_style( 'chkm-admin', CHKM_URL . 'assets/admin.css', array(), CHKM_VERSION );
	}
}

/** Form handler: every change made on the People screen. */
function chkm_handle_admin_household() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_PEOPLE ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	check_admin_referer( 'chkm_admin_household' );
	$post = wp_unslash( $_POST );
	$op   = sanitize_key( (string) ( $post['op'] ?? '' ) );
	$id   = absint( $post['household_id'] ?? 0 );
	$done = function ( $household_id, $notice ) {
		wp_safe_redirect(
			$household_id
				? chkm_households_admin_url(
					array(
						'household'   => $household_id,
						'chkm_notice' => $notice,
					)
				)
				: chkm_households_admin_url( array( 'chkm_notice' => $notice ) )
		);
		exit;
	};

	if ( 'create' === $op ) {
		$name = trim( sanitize_text_field( (string) ( $post['household_name'] ?? '' ) ) );
		if ( '' === $name ) {
			$done( 0, 'need_name' );
		}
		$new = chkm_create_household(
			array(
				'household_name' => $name,
				'email'          => (string) ( $post['email'] ?? '' ),
				'phone'          => (string) ( $post['phone'] ?? '' ),
			)
		);
		$done( $new ? $new : 0, $new ? 'created' : 'error' );
	}

	$household = chkm_user_can_see_household( $id ) ? chkm_get_household( $id ) : null;
	if ( ! $household ) {
		$done( 0, 'error' );
	}
	switch ( $op ) {
		case 'details':
			chkm_update_household(
				$id,
				array(
					'household_name' => (string) ( $post['household_name'] ?? '' ),
					'email'          => (string) ( $post['email'] ?? '' ),
					'phone'          => (string) ( $post['phone'] ?? '' ),
					'contact_method' => (string) ( $post['contact_method'] ?? 'email' ),
				)
			);
			$done( $id, 'saved' );
			break;
		case 'owner':
			$email = sanitize_email( (string) ( $post['owner_email'] ?? '' ) );
			if ( '' === $email ) {
				chkm_set_household_owner( $id, null );
				$done( $id, 'owner_cleared' );
			}
			$user = get_user_by( 'email', $email );
			if ( ! $user ) {
				$done( $id, 'no_user' );
			}
			$other = chkm_get_household_for_user( $user->ID );
			if ( $other && (int) $other->id !== $id ) {
				$done( $id, 'owner_taken' );
			}
			chkm_set_household_owner( $id, $user->ID );
			$done( $id, 'owner_set' );
			break;
		case 'new_code':
			if ( chkm_regenerate_household_code( $id ) ) {
				chkm_family_code_changed( $id, 'admin' );
			}
			$done( $id, 'new_code' );
			break;
		case 'save_members':
			$done( $id, chkm_admin_save_members_table( $id, is_array( $post['members'] ?? null ) ? $post['members'] : array() ) );
			break;
		case 'add_adult':
			if ( ! empty( $post['blocked'] ) ) {
				// Added by a site admin: confirmed at once, logged and told.
				$new = chkm_add_confirmed_restriction(
					$id,
					array(
						'name'         => (string) ( $post['name'] ?? '' ),
						'relationship' => (string) ( $post['relationship'] ?? '' ),
						'note'         => (string) ( $post['block_note'] ?? '' ),
					)
				);
				$done( $id, $new ? 'adult_added' : 'need_name' );
			}
			$email   = sanitize_email( (string) ( $post['email'] ?? '' ) );
			$account = '' !== $email ? get_user_by( 'email', $email ) : false;
			$new     = chkm_add_authorized_adult(
				$id,
				array(
					'name'         => (string) ( $post['name'] ?? '' ),
					'phone'        => (string) ( $post['phone'] ?? '' ),
					'relationship' => (string) ( $post['relationship'] ?? '' ),
					'user_id'      => $account && empty( $post['blocked'] ) ? $account->ID : 0,
					'email'        => ! $account && empty( $post['blocked'] ) ? $email : '',
					'blocked'      => ! empty( $post['blocked'] ),
				)
			);
			if ( ! $new ) {
				$done( $id, 'need_name' );
			}
			$done( $id, '' !== $email && ! $account ? 'adult_no_account' : 'adult_added' );
			break;
		case 'remove_adult':
			$adult = chkm_get_authorized_adult( absint( $post['adult_id'] ?? 0 ) );
			if ( $adult && (int) $adult->household_id === $id && ! empty( $adult->blocked ) ) {
				chkm_remove_restriction( $adult, 'restriction_removed' );
				$done( $id, 'adult_removed' );
			}
			chkm_remove_authorized_adult( $id, absint( $post['adult_id'] ?? 0 ) );
			$done( $id, 'adult_removed' );
			break;
	}
	$done( $id, 'error' );
}

add_action( 'admin_post_chkm_export_households', 'chkm_handle_export_households' );
/** Download every household's people and contact details as CSV. */
function chkm_handle_export_households() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_PEOPLE ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	check_admin_referer( 'chkm_export_households' );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified above.
	$query = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	$found = chkm_search_households( $query, 100000, 0, get_current_user_id() );
	$rows  = array( array( __( 'Household', 'checkmate-checkin' ), __( 'Family code', 'checkmate-checkin' ), __( 'Owner account', 'checkmate-checkin' ), __( 'Email', 'checkmate-checkin' ), __( 'Phone', 'checkmate-checkin' ), __( 'Contact by', 'checkmate-checkin' ), __( 'First name', 'checkmate-checkin' ), __( 'Last name', 'checkmate-checkin' ), __( 'Type', 'checkmate-checkin' ), __( 'Date of birth', 'checkmate-checkin' ), __( 'Grade', 'checkmate-checkin' ), __( 'Alerts', 'checkmate-checkin' ), __( 'Notes', 'checkmate-checkin' ), __( 'Authorized adults', 'checkmate-checkin' ), __( 'Not allowed to pick up', 'checkmate-checkin' ) ) );
	foreach ( $found['rows'] as $household ) {
		$owner   = $household->owner_user_id ? get_userdata( (int) $household->owner_user_id ) : false;
		$adults  = array();
		$blocked = array();
		foreach ( chkm_get_authorized_adults( $household->id ) as $adult ) {
			$line = trim( $adult->name . ' ' . implode( ' ', array_filter( array( $adult->relationship ? '(' . $adult->relationship . ')' : '', $adult->phone ) ) ) );
			if ( empty( $adult->blocked ) ) {
				$adults[] = $line;
			} else {
				$blocked[] = $line;
			}
		}
		$grades  = chkm_grades();
		$base    = array( $household->household_name, $household->household_code, $owner ? $owner->user_email : '', $household->email, $household->phone, $household->contact_method );
		$members = chkm_get_household_members( $household->id );
		if ( ! $members ) {
			$rows[] = array_merge( $base, array( '', '', '', '', '', '', '', implode( '; ', $adults ), implode( '; ', $blocked ) ) );
		}
		foreach ( $members as $member ) {
			$rows[] = array_merge( $base, array( $member->first_name, $member->last_name, $member->member_type, (string) $member->birthdate, null !== $member->grade && '' !== $member->grade ? $grades[ (int) $member->grade ] ?? '' : '', (string) $member->alerts, (string) $member->notes, implode( '; ', $adults ), implode( '; ', $blocked ) ) );
		}
	}
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="checkmate-households-' . wp_date( 'Y-m-d' ) . '.csv"' );
	header( 'X-Content-Type-Options: nosniff' );
	echo "\xEF\xBB\xBF"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- byte order mark.
	foreach ( $rows as $row ) {
		echo chkm_csv_line( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, not HTML; cells are quoted by chkm_csv_line().
	}
	exit;
}

add_action( 'admin_post_chkm_signup_review', 'chkm_handle_signup_review' );
/**
 * Approve or decline an account that waits for approval. Declining deletes
 * the account, and only ever an account that is nothing but a CheckMate
 * Member waiting for approval.
 */
function chkm_handle_signup_review() {
	check_admin_referer( 'chkm_signup_review' );
	if ( ! current_user_can( CHKM_CAP_MANAGE_PEOPLE ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$user_id = absint( $_POST['user_id'] ?? 0 );
	$op      = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
	$user    = get_userdata( $user_id );
	$notice  = 'error';
	if ( $user && get_user_meta( $user_id, 'chkm_pending', true ) ) {
		if ( 'approve' === $op ) {
			$notice = chkm_approve_account( $user_id ) ? 'account_approved' : 'error';
		} elseif ( 'decline' === $op ) {
			$notice = chkm_decline_account( $user_id ) ? 'account_declined' : 'error';
		}
	}
	wp_safe_redirect( chkm_households_admin_url( array( 'chkm_notice' => $notice ) ) );
	exit;
}

/** Accounts waiting for approval, on the People screen. */
function chkm_render_pending_accounts() {
	$pending = chkm_pending_accounts();
	if ( ! $pending ) {
		return;
	}
	?>
	<h2><?php esc_html_e( 'New accounts waiting for approval', 'checkmate-checkin' ); ?></h2>
	<?php
	$users_url = chkm_app_url(
		array(
			's'      => 'users',
			'filter' => 'pending',
		)
	);
	?>
	<p class="description"><a href="<?php echo esc_url( $users_url ); ?>"><?php esc_html_e( 'Manage all accounts in the CheckMate app (Users)', 'checkmate-checkin' ); ?></a></p>
	<table class="widefat striped chkm-narrow-table">
		<tbody>
		<?php foreach ( $pending as $user ) : ?>
			<tr>
				<td><strong><?php echo esc_html( $user->display_name ); ?></strong><br><span class="description"><?php echo esc_html( $user->user_email . ' · ' . (string) get_user_meta( $user->ID, 'chkm_phone', true ) ); ?></span></td>
				<td><?php echo esc_html( get_user_meta( $user->ID, 'chkm_unverified', true ) ? __( 'Email not confirmed yet', 'checkmate-checkin' ) : __( 'Email confirmed', 'checkmate-checkin' ) ); ?></td>
				<td>
					<?php
					foreach ( array(
						'approve' => __( 'Approve', 'checkmate-checkin' ),
						'decline' => __( 'Decline and delete', 'checkmate-checkin' ),
					) as $op => $label ) :
						?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
							<input type="hidden" name="action" value="chkm_signup_review">
							<input type="hidden" name="op" value="<?php echo esc_attr( $op ); ?>">
							<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user->ID ); ?>">
							<?php wp_nonce_field( 'chkm_signup_review' ); ?>
							<button type="submit" class="<?php echo 'approve' === $op ? 'button button-primary' : 'button-link button-link-delete'; ?>"><?php echo esc_html( $label ); ?></button>
						</form>
					<?php endforeach; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/** Notice text for a chkm_notice flag on the households screen. */
function chkm_households_notice( $notice ) {
	$messages = array(
		'created'           => array( 'success', __( 'Household added. Add its people below.', 'checkmate-checkin' ) ),
		'saved'             => array( 'success', __( 'Saved.', 'checkmate-checkin' ) ),
		'owner_set'         => array( 'success', __( 'Owner set. They can now keep this household and check it in from their account.', 'checkmate-checkin' ) ),
		'owner_cleared'     => array( 'success', __( 'This household no longer has an owner account.', 'checkmate-checkin' ) ),
		'no_user'           => array( 'error', __( 'No account uses that email address.', 'checkmate-checkin' ) ),
		'owner_taken'       => array( 'error', __( 'That account already owns another household. Add them as an authorized adult instead, or clear the other household\'s owner first.', 'checkmate-checkin' ) ),
		'new_code'          => array( 'success', __( 'New family code made. The old code no longer works.', 'checkmate-checkin' ) ),
		'members_saved'     => array( 'success', __( 'People saved.', 'checkmate-checkin' ) ),
		'members_name'      => array( 'error', __( 'People saved, except a row with no first name: give it a name and save again.', 'checkmate-checkin' ) ),
		'members_birthdate' => array( 'error', __( 'People saved, but a date of birth was left as it was: choose its month, day and year (a date that has passed).', 'checkmate-checkin' ) ),
		'adult_added'       => array( 'success', __( 'Authorized adult added.', 'checkmate-checkin' ) ),
		'adult_no_account'  => array( 'warning', __( 'Authorized adult added. No account uses that email yet: they are linked when they create one with it and confirm the address.', 'checkmate-checkin' ) ),
		'adult_removed'     => array( 'success', __( 'Authorized adult removed.', 'checkmate-checkin' ) ),
		'need_name'         => array( 'error', __( 'Enter a name.', 'checkmate-checkin' ) ),
		'account_approved'  => array( 'success', __( 'Account approved. They got an email and can sign in now.', 'checkmate-checkin' ) ),
		'account_declined'  => array( 'success', __( 'Account declined and deleted.', 'checkmate-checkin' ) ),
		'error'             => array( 'error', __( 'That could not be done.', 'checkmate-checkin' ) ),
	);
	if ( isset( $messages[ $notice ] ) ) {
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $notice ][0] ), esc_html( $messages[ $notice ][1] ) );
	}
}

/**
 * Open a form that posts to the households handler.
 *
 * @param string $op           Operation.
 * @param int    $household_id Household id (0 to create).
 * @param string $css_class        Extra CSS class.
 * @param string $form_id      Form id, for inputs elsewhere in a table row that join it with form="".
 */
function chkm_admin_household_form( $op, $household_id, $css_class = '', $form_id = '' ) {
	$rows = 'chkm-rows-form' === $css_class ? sprintf(
		' data-chkm-rows-form data-unsaved="%s" data-removed="%s" data-undo="%s"',
		esc_attr__( 'You have changes to this household that are not saved yet.', 'checkmate-checkin' ),
		esc_attr__( 'Removed when you save.', 'checkmate-checkin' ),
		esc_attr__( 'Undo', 'checkmate-checkin' )
	) : '';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $css_class ) . '"' . ( '' !== $form_id ? ' id="' . esc_attr( $form_id ) . '"' : '' ) . $rows . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $rows is escaped above.
	echo '<input type="hidden" name="action" value="chkm_admin_household">';
	echo '<input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
	echo '<input type="hidden" name="household_id" value="' . esc_attr( (string) $household_id ) . '">';
	wp_nonce_field( 'chkm_admin_household' );
}

/** The households screen: the list, or one household. */
function chkm_render_households_page() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_PEOPLE ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only routing and flags.
	$household = isset( $_GET['household'] ) && chkm_user_can_see_household( absint( $_GET['household'] ) ) ? chkm_get_household( absint( $_GET['household'] ) ) : null;
	$notice    = isset( $_GET['chkm_notice'] ) ? sanitize_key( $_GET['chkm_notice'] ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	echo '<div class="wrap chkm-households">';
	if ( $household ) {
		chkm_render_household_edit( $household, $notice );
	} else {
		chkm_render_households_list( $notice );
	}
	echo '</div>';
}

/**
 * Households, searchable, 50 to a page.
 *
 * @param string $notice Notice flag.
 */
function chkm_render_households_list( $notice ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only search and paging.
	$query = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$per   = 50;
	$found = chkm_search_households( $query, $per, ( $paged - 1 ) * $per, get_current_user_id() );
	$pages = max( 1, (int) ceil( $found['total'] / $per ) );
	?>
	<h1 class="wp-heading-inline"><?php esc_html_e( 'People', 'checkmate-checkin' ); ?></h1>
	<?php
	$export_url = add_query_arg(
		array_filter(
			array(
				'action' => 'chkm_export_households',
				'q'      => $query,
			)
		),
		admin_url( 'admin-post.php' )
	);
	?>
	<a class="page-title-action" href="<?php echo esc_url( wp_nonce_url( $export_url, 'chkm_export_households' ) ); ?>"><?php esc_html_e( 'Export CSV', 'checkmate-checkin' ); ?></a>
	<hr class="wp-header-end">
	<p class="description"><?php esc_html_e( 'You see the households of the workspaces you belong to (their owner or one of their people has a role there, or they signed up or checked in there), and the ones you added.', 'checkmate-checkin' ); ?></p>
	<?php chkm_households_notice( $notice ); ?>
	<?php chkm_render_pending_accounts(); ?>
	<form method="get" class="chkm-filters">
		<input type="hidden" name="page" value="chkm-households">
		<label><span><?php esc_html_e( 'Search', 'checkmate-checkin' ); ?></span><input type="search" name="q" value="<?php echo esc_attr( $query ); ?>" placeholder="<?php esc_attr_e( 'Name, person, code, email, phone', 'checkmate-checkin' ); ?>"></label>
		<button type="submit" class="button"><?php esc_html_e( 'Search', 'checkmate-checkin' ); ?></button>
		<?php if ( '' !== $query ) : ?>
			<a href="<?php echo esc_url( chkm_households_admin_url() ); ?>"><?php esc_html_e( 'Clear', 'checkmate-checkin' ); ?></a>
		<?php endif; ?>
	</form>

	<?php if ( ! $found['rows'] ) : ?>
		<p><?php echo '' !== $query ? esc_html__( 'No households match.', 'checkmate-checkin' ) : esc_html__( 'No households in your workspaces yet. Members add theirs from the check-in page, or add one below.', 'checkmate-checkin' ); ?></p>
	<?php else : ?>
		<table class="widefat striped chkm-report">
			<thead><tr>
				<th><?php esc_html_e( 'Household', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Code', 'checkmate-checkin' ); ?></th>
				<th class="num"><?php esc_html_e( 'People', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Owner', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Contact', 'checkmate-checkin' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $found['rows'] as $row ) : ?>
				<?php $owner = $row->owner_user_id ? get_userdata( (int) $row->owner_user_id ) : false; ?>
				<tr>
					<td><strong><a href="<?php echo esc_url( chkm_households_admin_url( array( 'household' => $row->id ) ) ); ?>"><?php echo esc_html( '' !== $row->household_name ? $row->household_name : __( '(no name)', 'checkmate-checkin' ) ); ?></a></strong></td>
					<td><code><?php echo esc_html( $row->household_code ); ?></code></td>
					<td class="num"><?php echo esc_html( (string) (int) $row->member_count ); ?></td>
					<td><?php echo $owner ? esc_html( $owner->display_name ) : '&mdash;'; ?></td>
					<td><?php echo esc_html( implode( ' · ', array_filter( array( $row->email, $row->phone ) ) ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $pages > 1 ) : ?>
			<p class="chkm-pages">
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%', chkm_households_admin_url( array_filter( array( 'q' => $query ) ) ) ),
							'format'  => '',
							'current' => $paged,
							'total'   => $pages,
						)
					)
				);
				?>
			</p>
		<?php endif; ?>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Add a household', 'checkmate-checkin' ); ?></h2>
	<?php chkm_admin_household_form( 'create', 0 ); ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><label for="chkm-hh-name"><?php esc_html_e( 'Household name', 'checkmate-checkin' ); ?></label></th>
				<td><input type="text" id="chkm-hh-name" name="household_name" class="regular-text" required></td></tr>
			<tr><th scope="row"><label for="chkm-hh-email"><?php esc_html_e( 'Email', 'checkmate-checkin' ); ?></label></th>
				<td><input type="email" id="chkm-hh-email" name="email" class="regular-text"></td></tr>
			<tr><th scope="row"><label for="chkm-hh-phone"><?php esc_html_e( 'Phone', 'checkmate-checkin' ); ?></label></th>
				<td><input type="tel" id="chkm-hh-phone" name="phone" class="regular-text"></td></tr>
		</table>
		<?php submit_button( __( 'Add household', 'checkmate-checkin' ), 'secondary' ); ?>
	</form>
	<?php
}

/**
 * One household.
 *
 * @param object $household Household row.
 * @param string $notice    Notice flag.
 */
function chkm_render_household_edit( $household, $notice ) {
	$id      = (int) $household->id;
	$members = chkm_get_household_members( $id );
	$adults  = chkm_get_authorized_adults( $id );
	$owner   = $household->owner_user_id ? get_userdata( (int) $household->owner_user_id ) : false;
	?>
	<h1><?php echo esc_html( '' !== $household->household_name ? $household->household_name : __( 'Household', 'checkmate-checkin' ) ); ?></h1>
	<p><a href="<?php echo esc_url( chkm_households_admin_url() ); ?>">&larr; <?php esc_html_e( 'All households', 'checkmate-checkin' ); ?></a></p>
	<?php chkm_households_notice( $notice ); ?>
	<?php
	$msg_spaces = chkm_conversation_staff_workspaces( get_current_user_id() );
	foreach ( $msg_spaces as $msg_ws ) {
		$msg_row = 1 < count( $msg_spaces ) ? chkm_get_workspace( $msg_ws ) : null;
		/* translators: %s: workspace */
		chkm_render_message_button( $msg_ws, array( 'household_id' => $id ), 0, 'button', $msg_row ? sprintf( __( 'Message as %s', 'checkmate-checkin' ), $msg_row->name ) : __( 'Message this family', 'checkmate-checkin' ) );
	}
	?>

	<h2><?php esc_html_e( 'People', 'checkmate-checkin' ); ?></h2>
	<?php
	// One table row. $key is the member id, or "new…" for a person to add.
	$row = function ( $member, $key ) {
		$name = function ( $field ) use ( $key ) {
			return 'members[' . $key . '][' . $field . ']';
		};
		?>
		<tr class="<?php echo $member ? 'chkm-member-row' : 'chkm-member-row chkm-add-row chkm-row-new'; ?>" data-chkm-row>
			<td><input type="text" name="<?php echo esc_attr( $name( 'first_name' ) ); ?>" maxlength="100" value="<?php echo esc_attr( $member ? $member->first_name : '' ); ?>" <?php echo $member ? 'required' : 'placeholder="' . esc_attr__( 'First name', 'checkmate-checkin' ) . '"'; ?> aria-label="<?php esc_attr_e( 'First name', 'checkmate-checkin' ); ?>"></td>
			<td><input type="text" name="<?php echo esc_attr( $name( 'last_name' ) ); ?>" maxlength="100" value="<?php echo esc_attr( $member ? $member->last_name : '' ); ?>" <?php echo $member ? '' : 'placeholder="' . esc_attr__( 'Last name', 'checkmate-checkin' ) . '"'; ?> aria-label="<?php esc_attr_e( 'Last name', 'checkmate-checkin' ); ?>"></td>
			<td>
				<select name="<?php echo esc_attr( $name( 'member_type' ) ); ?>" aria-label="<?php esc_attr_e( 'Type', 'checkmate-checkin' ); ?>">
					<option value="child" <?php selected( $member ? $member->member_type : 'child', 'child' ); ?>><?php esc_html_e( 'Child', 'checkmate-checkin' ); ?></option>
					<option value="adult" <?php selected( $member ? $member->member_type : 'child', 'adult' ); ?>><?php esc_html_e( 'Adult', 'checkmate-checkin' ); ?></option>
				</select>
			</td>
			<td><?php chkm_admin_member_age_fields( $member, 'members[' . $key . ']' ); ?></td>
			<td><input type="text" name="<?php echo esc_attr( $name( 'alerts' ) ); ?>" maxlength="255" value="<?php echo esc_attr( $member ? (string) $member->alerts : '' ); ?>" <?php echo $member ? '' : 'placeholder="' . esc_attr__( 'Peanut allergy', 'checkmate-checkin' ) . '"'; ?> aria-label="<?php esc_attr_e( 'Alerts (printed on labels)', 'checkmate-checkin' ); ?>"></td>
			<td><textarea name="<?php echo esc_attr( $name( 'notes' ) ); ?>" rows="1" aria-label="<?php esc_attr_e( 'Private notes for staff', 'checkmate-checkin' ); ?>"><?php echo esc_textarea( $member ? (string) $member->notes : '' ); ?></textarea></td>
			<td class="chkm-row-actions">
				<?php if ( $member ) : ?>
					<label class="chkm-row-remove"><input type="checkbox" name="<?php echo esc_attr( $name( 'remove' ) ); ?>" value="1"> <?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></label>
				<?php else : ?>
					<button type="button" class="button-link button-link-delete chkm-row-discard" hidden><?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></button>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	};
	?>
	<?php chkm_admin_household_form( 'save_members', $id, 'chkm-rows-form' ); ?>
		<table class="widefat striped chkm-report chkm-members-table">
			<thead><tr>
				<th><?php esc_html_e( 'First name', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Last name', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Type', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Date of birth and grade', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Alerts (printed on labels)', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Private notes for staff', 'checkmate-checkin' ); ?></th>
				<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'checkmate-checkin' ); ?></span></th>
			</tr></thead>
			<tbody>
				<?php foreach ( $members as $member ) : ?>
					<?php $row( $member, (int) $member->id ); ?>
				<?php endforeach; ?>
				<?php $row( null, 'new0' ); ?>
			</tbody>
		</table>
		<template class="chkm-row-template"><?php $row( null, 'new__N__' ); ?></template>
		<p class="chkm-rows-actions">
			<button type="button" class="button chkm-row-add" hidden><?php esc_html_e( '+ Add another person', 'checkmate-checkin' ); ?></button>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Save people', 'checkmate-checkin' ); ?></button>
		</p>
		<p class="description"><?php esc_html_e( 'Type a new person in the empty row at the bottom. Nothing changes until you press Save people. A person you remove keeps their past attendance.', 'checkmate-checkin' ); ?></p>
	</form>
	<?php chkm_rows_form_script(); ?>

	<h2><?php esc_html_e( 'Who may pick up the children', 'checkmate-checkin' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Staff see this list at check-out. Someone whose account email is entered can also check the children in and out from their own phone. Tick "Not allowed to pick up" for someone who must never collect the children (a custody order): staff are warned at check-out.', 'checkmate-checkin' ); ?></p>
	<table class="widefat striped chkm-report">
		<thead><tr>
			<th><?php esc_html_e( 'Name', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Relationship', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Phone', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Account', 'checkmate-checkin' ); ?></th>
			<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'checkmate-checkin' ); ?></span></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $adults as $adult ) : ?>
			<?php $account = $adult->user_id ? get_userdata( (int) $adult->user_id ) : false; ?>
			<tr>
				<td><?php echo esc_html( $adult->name ); ?></td>
				<td><?php echo esc_html( $adult->relationship ); ?></td>
				<td><?php echo esc_html( $adult->phone ); ?></td>
				<td>
					<?php
					if ( ! empty( $adult->blocked ) ) {
						echo '<strong class="chkm-danger">' . esc_html__( 'Not allowed to pick up', 'checkmate-checkin' ) . '</strong> ';
						echo esc_html( chkm_restriction_confirmed( $adult ) ? __( '(confirmed)', 'checkmate-checkin' ) : __( '(asked by the family, not reviewed yet)', 'checkmate-checkin' ) );
						if ( '' !== (string) $adult->block_note ) {
							echo '<br>' . esc_html( (string) $adult->block_note );
						}
					} elseif ( $account ) {
						echo esc_html( $account->user_email );
						if ( ! empty( $adult->co_parent ) ) {
							echo ' <span class="chkm-badge">' . esc_html__( 'Co-parent: keeps the household', 'checkmate-checkin' ) . '</span>';
						}
					} elseif ( '' !== (string) $adult->email ) {
						/* translators: %s: email address */
						echo esc_html( sprintf( __( '%s (linked when they confirm this email)', 'checkmate-checkin' ), $adult->email ) );
					} else {
						echo '&mdash;';
					}
					?>
				</td>
				<td>
					<?php chkm_admin_household_form( 'remove_adult', $id, 'chkm-inline-form' ); ?>
						<input type="hidden" name="adult_id" value="<?php echo esc_attr( (string) $adult->id ); ?>">
						<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></button>
					</form>
				</td>
			</tr>
		<?php endforeach; ?>
		<tr class="chkm-add-row">
			<?php $adult_id = 'chkm-adult-new'; ?>
			<td><input type="text" name="name" form="<?php echo esc_attr( $adult_id ); ?>" placeholder="<?php esc_attr_e( 'Name', 'checkmate-checkin' ); ?>"></td>
			<td><input type="text" name="relationship" form="<?php echo esc_attr( $adult_id ); ?>" placeholder="<?php esc_attr_e( 'Grandparent', 'checkmate-checkin' ); ?>"></td>
			<td><input type="tel" name="phone" form="<?php echo esc_attr( $adult_id ); ?>"></td>
			<td><input type="email" name="email" form="<?php echo esc_attr( $adult_id ); ?>" placeholder="<?php esc_attr_e( 'Account email (optional)', 'checkmate-checkin' ); ?>">
				<label><input type="checkbox" name="blocked" value="1" form="<?php echo esc_attr( $adult_id ); ?>"> <?php esc_html_e( 'Not allowed to pick up', 'checkmate-checkin' ); ?></label>
				<input type="text" name="block_note" maxlength="255" form="<?php echo esc_attr( $adult_id ); ?>" placeholder="<?php esc_attr_e( 'Why (court order…)', 'checkmate-checkin' ); ?>"></td>
			<td>
				<?php chkm_admin_household_form( 'add_adult', $id, 'chkm-inline-form', $adult_id ); ?>
					<button type="submit" class="button button-small"><?php esc_html_e( 'Add', 'checkmate-checkin' ); ?></button>
				</form>
			</td>
		</tr>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Details', 'checkmate-checkin' ); ?></h2>
	<?php chkm_admin_household_form( 'details', $id ); ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><label for="chkm-hh-name"><?php esc_html_e( 'Household name', 'checkmate-checkin' ); ?></label></th>
				<td><input type="text" id="chkm-hh-name" name="household_name" class="regular-text" value="<?php echo esc_attr( $household->household_name ); ?>"></td></tr>
			<tr><th scope="row"><label for="chkm-hh-email"><?php esc_html_e( 'Email', 'checkmate-checkin' ); ?></label></th>
				<td><input type="email" id="chkm-hh-email" name="email" class="regular-text" value="<?php echo esc_attr( $household->email ); ?>"></td></tr>
			<tr><th scope="row"><label for="chkm-hh-phone"><?php esc_html_e( 'Phone', 'checkmate-checkin' ); ?></label></th>
				<td><input type="tel" id="chkm-hh-phone" name="phone" class="regular-text" value="<?php echo esc_attr( $household->phone ); ?>"></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Contact by', 'checkmate-checkin' ); ?></th>
				<td>
					<label><input type="radio" name="contact_method" value="email" <?php checked( $household->contact_method, 'email' ); ?>> <?php esc_html_e( 'Email', 'checkmate-checkin' ); ?></label>
					<label><input type="radio" name="contact_method" value="phone" <?php checked( $household->contact_method, 'phone' ); ?>> <?php esc_html_e( 'Text message', 'checkmate-checkin' ); ?></label>
				</td></tr>
		</table>
		<?php submit_button( __( 'Save details', 'checkmate-checkin' ), 'secondary' ); ?>
	</form>

	<h2><?php esc_html_e( 'Owner account', 'checkmate-checkin' ); ?></h2>
	<p class="description"><?php esc_html_e( 'The account that keeps this household under My household and checks it in by signing in. Leave empty for none.', 'checkmate-checkin' ); ?></p>
	<?php chkm_admin_household_form( 'owner', $id ); ?>
		<p><input type="email" name="owner_email" class="regular-text" value="<?php echo esc_attr( $owner ? $owner->user_email : '' ); ?>" placeholder="<?php esc_attr_e( 'Account email', 'checkmate-checkin' ); ?>">
		<button type="submit" class="button"><?php esc_html_e( 'Set owner', 'checkmate-checkin' ); ?></button></p>
	</form>

	<h2><?php esc_html_e( 'Family code', 'checkmate-checkin' ); ?></h2>
	<p><code class="chkm-big-code"><?php echo esc_html( $household->household_code ); ?></code></p>
	<?php chkm_admin_household_form( 'new_code', $id ); ?>
		<button type="submit" class="button button-link-delete" onclick="return window.confirm(this.getAttribute('data-confirm'));" data-confirm="<?php esc_attr_e( 'Make a new family code? The old code stops working, and the family\'s parents get the new code by email.', 'checkmate-checkin' ); ?>"><?php esc_html_e( 'Make a new code', 'checkmate-checkin' ); ?></button>
		<span class="description"><?php esc_html_e( 'Use this if the code was shared with someone who should not have it.', 'checkmate-checkin' ); ?></span>
	</form>
	<?php $changes = chkm_family_code_history( $id ); ?>
	<?php if ( $changes ) : ?>
		<h3><?php esc_html_e( 'Code changes', 'checkmate-checkin' ); ?></h3>
		<ul class="chkm-code-changes">
			<?php foreach ( $changes as $change ) : ?>
				<?php
				$details = json_decode( (string) $change->details, true );
				$who     = '' !== (string) $change->display_name ? $change->display_name : __( 'Someone', 'checkmate-checkin' );
				$when    = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $change->created_at . ' UTC' ) );
				?>
				<li>
				<?php
				echo esc_html(
					'admin' === ( $details['by'] ?? '' )
						/* translators: 1: date and time, 2: person's name */
						? sprintf( __( '%1$s: %2$s made a new code here in wp-admin', 'checkmate-checkin' ), $when, $who )
						/* translators: 1: date and time, 2: parent's name */
						: sprintf( __( '%1$s: %2$s made a new code from My household', 'checkmate-checkin' ), $when, $who )
				);
				?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php
}

/**
 * Date of birth and grade inputs for a member row.
 *
 * @param object|null $member  Member row.
 * @param string      $form_id Form the inputs belong to.
 */
function chkm_admin_member_age_fields( $member, $prefix ) {
	?>
	<?php chkm_birthdate_field( $prefix . '[birthdate]', $member ? (string) $member->birthdate : '', false ); ?>
	<select name="<?php echo esc_attr( $prefix . '[grade]' ); ?>" aria-label="<?php esc_attr_e( 'School grade', 'checkmate-checkin' ); ?>">
		<option value=""><?php esc_html_e( 'No grade', 'checkmate-checkin' ); ?></option>
		<?php foreach ( chkm_grades() as $value => $label ) : ?>
			<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( $member && null !== $member->grade && '' !== $member->grade ? (int) $member->grade : null, $value ); ?>><?php echo esc_html( $label ); ?></option>
		<?php endforeach; ?>
	</select>
	<?php
}

/**
 * Save a household's whole People table in one go: change the people who
 * changed, take off the ones marked (their attendance stays), and add the
 * new rows with a first name. Blank new rows are skipped.
 *
 * @param int   $household_id Household id.
 * @param array $rows         Posted rows (unslashed), keyed by member id, or by "new…".
 * @return string Notice key: members_saved, or members_name when a row needs a name.
 */
function chkm_admin_save_members_table( $household_id, array $rows ) {
	$existing = array();
	foreach ( chkm_get_household_members( $household_id ) as $member ) {
		$existing[ (int) $member->id ] = $member;
	}
	$notice = 'members_saved';
	foreach ( $rows as $key => $data ) {
		if ( ! is_array( $data ) ) {
			continue;
		}
		$is_new = 0 === strpos( (string) $key, 'new' );
		$id     = $is_new ? 0 : absint( $key );
		if ( array_key_exists( 'birthdate', $data ) ) {
			// Month, day and year lists to one Y-m-d; one that can't be used is left as it was.
			if ( chkm_birthdate_problem( $data['birthdate'], chkm_site_today() ) ) {
				unset( $data['birthdate'] );
				$notice = 'members_birthdate';
			} else {
				$data['birthdate'] = chkm_birthdate_from_input( $data['birthdate'] );
			}
		}
		if ( ! $is_new && ! isset( $existing[ $id ] ) ) {
			continue;
		}
		if ( ! $is_new && ! empty( $data['remove'] ) ) {
			chkm_remove_household_member( $id );
			continue;
		}
		$first = mb_substr( trim( sanitize_text_field( (string) ( $data['first_name'] ?? '' ) ) ), 0, 100 );
		if ( '' === $first ) {
			$typed = array_filter(
				array_intersect_key( $data, array_flip( array( 'last_name', 'birthdate', 'grade', 'alerts', 'notes' ) ) ),
				function ( $v ) {
					return '' !== trim( (string) $v );
				}
			);
			if ( ! $is_new || $typed ) {
				$notice = 'members_name';
			}
			continue;
		}
		$fields = array(
			'first_name'  => $first,
			'last_name'   => (string) ( $data['last_name'] ?? '' ),
			'member_type' => (string) ( $data['member_type'] ?? 'child' ),
		);
		if ( $is_new ) {
			$member_id = chkm_add_household_member( $household_id, $fields );
			if ( $member_id ) {
				chkm_update_household_member( $member_id, chkm_posted_member_details( $data ) );
			}
			continue;
		}
		$update = $fields + chkm_posted_member_details( $data );
		if ( chkm_admin_member_changed( $existing[ $id ], $update ) ) {
			chkm_update_household_member( $id, $update );
		}
	}
	return $notice;
}

/**
 * Whether saving these fields would change a member (so untouched rows keep
 * their updated time, which offline rosters use).
 *
 * @param object $member Member row.
 * @param array  $data   Fields for chkm_update_household_member().
 * @return bool
 */
function chkm_admin_member_changed( $member, array $data ) {
	$new = array(
		'first_name'  => mb_substr( sanitize_text_field( $data['first_name'] ), 0, 100 ),
		'last_name'   => mb_substr( sanitize_text_field( $data['last_name'] ), 0, 100 ),
		'member_type' => in_array( $data['member_type'], chkm_member_types(), true ) ? $data['member_type'] : $member->member_type,
		'notes'       => mb_substr( sanitize_textarea_field( $data['notes'] ), 0, 1000 ),
		'alerts'      => mb_substr( sanitize_text_field( $data['alerts'] ), 0, 255 ),
	);
	if ( array_key_exists( 'birthdate', $data ) ) {
		$new['birthdate'] = chkm_sanitize_birthdate( $data['birthdate'], chkm_site_today() );
	}
	if ( array_key_exists( 'grade', $data ) ) {
		$new['grade'] = chkm_sanitize_grade( $data['grade'] );
	}
	foreach ( $new as $field => $value ) {
		$old = $member->$field;
		if ( ( null === $value || '' === $value ? '' : (string) $value ) !== ( null === $old || '' === $old ? '' : (string) $old ) ) {
			return true;
		}
	}
	return false;
}
