<?php
/**
 * Users → Edit user: "CheckMate access" next to the WordPress role, and a
 * CheckMate column on the Users list.
 *
 * CheckMate access is a second role added beside the person's WordPress role,
 * so an Editor can also be a CheckMate Manager without any new WordPress
 * rights, and a CheckMate Manager never gains WordPress admin rights. Only
 * Administrators (chkm_manage_settings and promote_user) can change it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** CheckMate access choices, by key. */
function chkm_access_choices() {
	return array(
		'none'    => __( 'None', 'checkmate-checkin' ),
		'member'  => __( 'CheckMate Member: their household, check-in, and any workspace roles', 'checkmate-checkin' ),
		'manager' => __( 'CheckMate Manager: oversees every workspace, keeps the People directory of their own workspaces (no WordPress admin rights)', 'checkmate-checkin' ),
	);
}

/**
 * Whether the current user may change someone's CheckMate access.
 *
 * @param int $user_id The person.
 * @return bool
 */
function chkm_can_set_access( $user_id ) {
	return current_user_can( CHKM_CAP_MANAGE_SETTINGS ) && current_user_can( 'promote_user', $user_id );
}

add_action( 'show_user_profile', 'chkm_render_access_field' );
add_action( 'edit_user_profile', 'chkm_render_access_field' );
/**
 * The CheckMate access field on the user screen.
 *
 * @param WP_User $user The user being edited.
 */
function chkm_render_access_field( $user ) {
	if ( ! chkm_can_set_access( $user->ID ) ) {
		return;
	}
	$level = chkm_access_level( (array) $user->roles );
	?>
	<h2><?php esc_html_e( 'CheckMate', 'checkmate-checkin' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th><label for="chkm-access"><?php esc_html_e( 'CheckMate access', 'checkmate-checkin' ); ?></label></th>
			<td>
				<?php if ( 'admin' === $level ) : ?>
					<p><?php esc_html_e( 'WordPress Administrators oversee every workspace and change CheckMate settings. Inside a workspace they have only the role its owner gives them.', 'checkmate-checkin' ); ?></p>
				<?php else : ?>
					<select id="chkm-access" name="chkm_access">
						<?php foreach ( chkm_access_choices() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $level, $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Added beside the WordPress role above, which stays as it is. What they do inside each workspace comes from their workspace role (CheckMate → Workspaces → People).', 'checkmate-checkin' ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
	</table>
	<?php
}

add_action( 'profile_update', 'chkm_save_access_field', 20 );
/**
 * Save CheckMate access after WordPress has saved the user's role.
 *
 * @param int $user_id User id.
 */
function chkm_save_access_field( $user_id ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked with check_admin_referer() below.
	if ( ! isset( $_POST['chkm_access'] ) || ! chkm_can_set_access( $user_id ) ) {
		return;
	}
	check_admin_referer( 'update-user_' . $user_id );
	$access = sanitize_key( wp_unslash( $_POST['chkm_access'] ) );
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	chkm_set_checkmate_access( $user_id, $access );
}

add_filter( 'manage_users_columns', 'chkm_users_column' );
/**
 * Add a CheckMate column to the Users list.
 *
 * @param array $columns Columns.
 * @return array
 */
function chkm_users_column( $columns ) {
	$columns['chkm_access'] = __( 'CheckMate', 'checkmate-checkin' );
	return $columns;
}

add_filter( 'manage_users_custom_column', 'chkm_users_column_value', 10, 3 );
/**
 * The CheckMate column: access level, and a note when the account waits.
 *
 * @param string $output  Column output.
 * @param string $column  Column key.
 * @param int    $user_id User id.
 * @return string
 */
function chkm_users_column_value( $output, $column, $user_id ) {
	if ( 'chkm_access' !== $column ) {
		return $output;
	}
	$user   = get_userdata( $user_id );
	$labels = array(
		'admin'   => __( 'Full (Administrator)', 'checkmate-checkin' ),
		'manager' => __( 'Manager', 'checkmate-checkin' ),
		'member'  => __( 'Member', 'checkmate-checkin' ),
		'none'    => '—',
	);
	$out    = esc_html( $labels[ chkm_access_level( $user ? (array) $user->roles : array() ) ] );
	$hold   = chkm_account_hold( $user_id );
	if ( 'locked_account' === $hold ) {
		$out .= '<br><em>' . esc_html__( 'Locked', 'checkmate-checkin' ) . '</em>';
	} elseif ( 'pending' === $hold ) {
		$out .= '<br><em>' . esc_html__( 'Waiting for approval', 'checkmate-checkin' ) . '</em>';
	} elseif ( 'unverified' === $hold ) {
		$out .= '<br><em>' . esc_html__( 'Email not confirmed', 'checkmate-checkin' ) . '</em>';
	}
	return $out;
}
