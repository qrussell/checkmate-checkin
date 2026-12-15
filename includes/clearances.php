<?php
/**
 * Background checks and training for the people who serve in a workspace.
 *
 * A workspace's **Background checks** tab lists its people. For each, those
 * who manage people (assign_roles) keep the date a background check and a
 * safety training were done and when they expire, with a short note. Which
 * roles need them is a per-workspace choice; by default the roles that check
 * children in or out (run_station, check_out).
 *
 * Warnings: the tab shows who is missing a check, expired or expiring soon
 * (30 days by default); Who's here marks adults in a room whose check is not
 * current; the person sees a notice on the app's Home; and once a day the
 * workspace's people managers get one email when someone's check starts to
 * expire or has expired (each change is sent once). Nothing is blocked: the
 * workspace decides what to do.
 *
 * @package CheckMate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding each workspace's clearance settings: workspace id => roles, days. */
define( 'CHKM_CLEARANCE_OPTION', 'chkm_clearance_settings' );

/** Default days before an expiry that count as "expiring soon". */
define( 'CHKM_CLEARANCE_WARN_DAYS', 30 );

/**
 * The kinds of clearance kept, with their labels.
 *
 * @return array<string, string>
 */
function chkm_clearance_kinds() {
	return array(
		'background' => __( 'Background check', 'checkmate-checkin' ),
		'training'   => __( 'Safety training', 'checkmate-checkin' ),
	);
}

/**
 * A workspace's clearance settings.
 *
 * @param int $workspace_id Workspace id.
 * @return array{roles: string[], days: int, training: bool} roles: role keys that need a current background check (and training when training is on).
 */
function chkm_clearance_settings( $workspace_id ) {
	$all  = get_option( CHKM_CLEARANCE_OPTION, array() );
	$mine = is_array( $all ) && isset( $all[ (int) $workspace_id ] ) && is_array( $all[ (int) $workspace_id ] ) ? $all[ (int) $workspace_id ] : null;
	if ( null === $mine ) {
		$roles = array();
		foreach ( chkm_get_workspace_roles( $workspace_id ) as $key => $role ) {
			if ( array_intersect( array( 'run_station', 'check_out' ), (array) $role->permissions ) ) {
				$roles[] = (string) $key;
			}
		}
		return array(
			'roles'    => $roles,
			'days'     => CHKM_CLEARANCE_WARN_DAYS,
			'training' => true,
		);
	}
	return array(
		'roles'    => array_values( array_map( 'strval', (array) ( $mine['roles'] ?? array() ) ) ),
		'days'     => max( 1, min( 365, (int) ( $mine['days'] ?? CHKM_CLEARANCE_WARN_DAYS ) ) ),
		'training' => ! empty( $mine['training'] ),
	);
}

/**
 * Save a workspace's clearance settings.
 *
 * @param int      $workspace_id Workspace id.
 * @param string[] $roles        Role keys that need checks.
 * @param int      $days         Days of warning.
 * @param bool     $training     Training is needed too.
 */
function chkm_save_clearance_settings( $workspace_id, array $roles, $days, $training ) {
	$known = array_keys( chkm_get_workspace_roles( $workspace_id ) );
	$all   = get_option( CHKM_CLEARANCE_OPTION, array() );
	$all   = is_array( $all ) ? $all : array();

	$all[ (int) $workspace_id ] = array(
		'roles'    => array_values( array_intersect( array_map( 'strval', $roles ), $known ) ),
		'days'     => max( 1, min( 365, (int) $days ) ),
		'training' => (bool) $training,
	);
	update_option( CHKM_CLEARANCE_OPTION, $all, false );
}

/**
 * Clearance rows of a workspace, by user id and kind.
 *
 * @param int $workspace_id Workspace id.
 * @return array<int, array<string, object>>
 */
function chkm_get_clearances( $workspace_id ) {
	global $wpdb;
	$table = chkm_table( 'clearances' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE workspace_id = %d", absint( $workspace_id ) ) );
	$out  = array();
	foreach ( $rows as $row ) {
		$out[ (int) $row->user_id ][ (string) $row->kind ] = $row;
	}
	return $out;
}

/**
 * Save one person's clearance of one kind.
 *
 * @param int         $workspace_id Workspace id.
 * @param int         $user_id      Person.
 * @param string      $kind         One of chkm_clearance_kinds().
 * @param string|null $done         Y-m-d or null.
 * @param string|null $expires      Y-m-d or null.
 * @param string      $note         Short note.
 * @return bool
 */
function chkm_save_clearance( $workspace_id, $user_id, $kind, $done, $expires, $note ) {
	global $wpdb;
	if ( ! isset( chkm_clearance_kinds()[ $kind ] ) || ! $user_id ) {
		return false;
	}
	$table = chkm_table( 'clearances' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$id   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE workspace_id = %d AND user_id = %d AND kind = %s", absint( $workspace_id ), absint( $user_id ), $kind ) );
	$note = mb_substr( trim( sanitize_text_field( (string) $note ) ), 0, 191 );
	if ( null === $done && null === $expires && '' === $note ) {
		if ( $id ) {
			$wpdb->delete( $table, array( 'id' => $id ) );
		}
		return true;
	}
	$row = array(
		'completed_on' => $done,
		'expires_on'   => $expires,
		'note'         => $note,
		'updated_by'   => get_current_user_id() ? get_current_user_id() : null,
		'updated_at'   => current_time( 'mysql', true ),
		'notified'     => '',
	);
	if ( $id ) {
		return false !== $wpdb->update( $table, $row, array( 'id' => $id ) );
	}
	return (bool) $wpdb->insert(
		$table,
		array_merge(
			$row,
			array(
				'workspace_id' => absint( $workspace_id ),
				'user_id'      => absint( $user_id ),
				'kind'         => $kind,
			)
		)
	);
}

/**
 * Where a clearance stands on a day.
 *
 * @param object|null $row   Clearance row, or null when none was kept.
 * @param string      $today Y-m-d.
 * @param int         $days  Days of warning.
 * @return string missing, expired, expiring or current.
 */
function chkm_clearance_status( $row, $today, $days ) {
	if ( ! $row || ( empty( $row->completed_on ) && empty( $row->expires_on ) ) ) {
		return 'missing';
	}
	if ( empty( $row->expires_on ) ) {
		return 'current';
	}
	if ( (string) $row->expires_on < $today ) {
		return 'expired';
	}
	return (string) $row->expires_on <= chkm_add_days( $today, (int) $days ) ? 'expiring' : 'current';
}

/**
 * Labels of the clearance statuses.
 *
 * @return array<string, string>
 */
function chkm_clearance_status_labels() {
	return array(
		'missing'  => __( 'Missing', 'checkmate-checkin' ),
		'expired'  => __( 'Expired', 'checkmate-checkin' ),
		'expiring' => __( 'Expiring soon', 'checkmate-checkin' ),
		'current'  => __( 'Current', 'checkmate-checkin' ),
	);
}

/**
 * The problems of the people of a workspace whose role needs clearances:
 * each person's not-current kinds.
 *
 * @param int    $workspace_id Workspace id.
 * @param string $today        Y-m-d.
 * @return array<int, array{name: string, email: string, problems: array<string, array{status: string, expires: string}>}> By user id.
 */
function chkm_clearance_problems( $workspace_id, $today ) {
	$settings = chkm_clearance_settings( $workspace_id );
	if ( ! $settings['roles'] ) {
		return array();
	}
	$rows  = chkm_get_clearances( $workspace_id );
	$kinds = $settings['training'] ? array_keys( chkm_clearance_kinds() ) : array( 'background' );
	$out   = array();
	foreach ( chkm_get_workspace_people( $workspace_id ) as $person ) {
		if ( ! in_array( (string) $person->role_key, $settings['roles'], true ) ) {
			continue;
		}
		foreach ( $kinds as $kind ) {
			$row    = $rows[ (int) $person->user_id ][ $kind ] ?? null;
			$status = chkm_clearance_status( $row, $today, $settings['days'] );
			if ( 'current' !== $status ) {
				$out[ (int) $person->user_id ]['name']              = (string) $person->display_name;
				$out[ (int) $person->user_id ]['email']             = (string) $person->user_email;
				$out[ (int) $person->user_id ]['problems'][ $kind ] = array(
					'status'  => $status,
					'expires' => $row ? (string) $row->expires_on : '',
				);
			}
		}
	}
	return $out;
}

/**
 * One line about a person's clearance problems, e.g. "Background check
 * expired December 1, 2026; Safety training missing".
 *
 * @param array<string, array{status: string, expires: string}> $problems From chkm_clearance_problems().
 * @return string
 */
function chkm_clearance_problem_text( array $problems ) {
	$kinds = chkm_clearance_kinds();
	$parts = array();
	foreach ( $problems as $kind => $p ) {
		$label = $kinds[ $kind ] ?? $kind;
		switch ( $p['status'] ) {
			case 'expired':
				/* translators: 1: background check or training, 2: date */
				$parts[] = sprintf( __( '%1$s expired %2$s', 'checkmate-checkin' ), $label, chkm_report_date( $p['expires'] ) );
				break;
			case 'expiring':
				/* translators: 1: background check or training, 2: date */
				$parts[] = sprintf( __( '%1$s expires %2$s', 'checkmate-checkin' ), $label, chkm_report_date( $p['expires'] ) );
				break;
			default:
				/* translators: %s: background check or training */
				$parts[] = sprintf( __( '%s missing', 'checkmate-checkin' ), $label );
		}
	}
	return implode( '; ', $parts );
}

/**
 * Whether the current person may see and keep clearances in a workspace.
 *
 * @param int $workspace_id Workspace id.
 * @return bool
 */
function chkm_may_manage_clearances( $workspace_id ) {
	return chkm_can( 'assign_roles', (int) $workspace_id ) && ! chkm_emergency_only( (int) $workspace_id );
}

/**
 * A date typed in a form, or null.
 *
 * @param mixed $value Typed value.
 * @return string|null Y-m-d.
 */
function chkm_clearance_date( $value ) {
	$value = is_scalar( $value ) ? trim( (string) $value ) : '';
	return chkm_is_ymd( $value ) ? $value : null;
}

/**
 * The workspace tab: settings, and each person's checks.
 *
 * @param object $ws Workspace row.
 */
function chkm_render_workspace_clearances_tab( $ws ) {
	if ( ! chkm_may_manage_clearances( (int) $ws->id ) ) {
		return;
	}
	$settings = chkm_clearance_settings( (int) $ws->id );
	$roles    = chkm_get_workspace_roles( (int) $ws->id );
	$rows     = chkm_get_clearances( (int) $ws->id );
	$today    = current_time( 'Y-m-d' );
	$labels   = chkm_clearance_status_labels();
	$kinds    = chkm_clearance_kinds();
	$people   = chkm_get_workspace_people( (int) $ws->id );
	$problems = chkm_clearance_problems( (int) $ws->id, $today );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a notice.
	$saved = ! empty( $_GET['chkm_cl_saved'] );
	usort(
		$people,
		function ( $a, $b ) use ( $settings ) {
			$na = in_array( (string) $a->role_key, $settings['roles'], true ) ? 0 : 1;
			$nb = in_array( (string) $b->role_key, $settings['roles'], true ) ? 0 : 1;
			return 0 !== $na - $nb ? $na - $nb : strcasecmp( (string) $a->display_name, (string) $b->display_name );
		}
	);
	?>
	<?php if ( $saved ) : ?>
		<div class="notice notice-success inline"><p><?php esc_html_e( 'Saved.', 'checkmate-checkin' ); ?></p></div>
	<?php endif; ?>
	<p><?php esc_html_e( 'Keep when each person\'s background check and safety training were done and when they expire. People whose role needs them are listed first; you are warned before they expire.', 'checkmate-checkin' ); ?></p>
	<?php if ( $problems ) : ?>
		<div class="notice notice-warning inline chkm-clearance-problems">
			<p><strong>
				<?php
				/* translators: %d: people */
				echo esc_html( sprintf( _n( '%d person needs attention:', '%d people need attention:', count( $problems ), 'checkmate-checkin' ), count( $problems ) ) );
				?>
			</strong></p>
			<ul>
				<?php foreach ( $problems as $p ) : ?>
					<li><?php echo esc_html( $p['name'] . ': ' . chkm_clearance_problem_text( $p['problems'] ) ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>
	<table class="widefat striped chkm-report-table chkm-clearances">
		<thead><tr>
			<th><?php esc_html_e( 'Name', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Role', 'checkmate-checkin' ); ?></th>
			<?php foreach ( $kinds as $kind => $label ) : ?>
				<th><?php echo esc_html( $label ); ?></th>
			<?php endforeach; ?>
		</tr></thead>
		<tbody>
		<?php foreach ( $people as $person ) : ?>
			<?php
			$uid    = (int) $person->user_id;
			$needed = in_array( (string) $person->role_key, $settings['roles'], true );
			?>
			<tr>
				<td>
					<strong><?php echo esc_html( $person->display_name ); ?></strong>
					<?php if ( ! $needed ) : ?>
						<br><span class="description"><?php esc_html_e( 'Not needed for this role', 'checkmate-checkin' ); ?></span>
					<?php endif; ?>
				</td>
				<td><?php echo esc_html( isset( $roles[ $person->role_key ] ) ? $roles[ $person->role_key ]->label : (string) $person->role_key ); ?></td>
				<?php foreach ( $kinds as $kind => $label ) : ?>
					<?php
					$row    = $rows[ $uid ][ $kind ] ?? null;
					$status = chkm_clearance_status( $row, $today, $settings['days'] );
					$quiet  = ! $needed || ( 'training' === $kind && ! $settings['training'] );
					?>
					<td>
						<details class="chkm-clearance-edit">
							<summary>
								<span class="chkm-clearance chkm-clearance-<?php echo esc_attr( $quiet && 'missing' === $status ? 'none' : $status ); ?>"><?php echo esc_html( $quiet && 'missing' === $status ? '—' : $labels[ $status ] ); ?></span>
								<?php if ( $row && ! empty( $row->expires_on ) ) : ?>
									<span class="description">
										<?php
										/* translators: %s: date */
										echo esc_html( sprintf( __( 'until %s', 'checkmate-checkin' ), chkm_report_date( (string) $row->expires_on ) ) );
										?>
									</span>
								<?php endif; ?>
							</summary>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="chkm_clearance">
								<input type="hidden" name="workspace_id" value="<?php echo (int) $ws->id; ?>">
								<input type="hidden" name="user_id" value="<?php echo (int) $uid; ?>">
								<input type="hidden" name="kind" value="<?php echo esc_attr( $kind ); ?>">
								<input type="hidden" name="back" value="<?php echo esc_attr( remove_query_arg( 'chkm_cl_saved' ) ); ?>">
								<?php wp_nonce_field( 'chkm_clearance_' . (int) $ws->id ); ?>
								<label><?php esc_html_e( 'Done on', 'checkmate-checkin' ); ?> <input type="date" name="done" value="<?php echo esc_attr( $row ? (string) $row->completed_on : '' ); ?>"></label>
								<label><?php esc_html_e( 'Expires on', 'checkmate-checkin' ); ?> <input type="date" name="expires" value="<?php echo esc_attr( $row ? (string) $row->expires_on : '' ); ?>"></label>
								<label><?php esc_html_e( 'Note', 'checkmate-checkin' ); ?> <input type="text" name="note" maxlength="191" value="<?php echo esc_attr( $row ? (string) $row->note : '' ); ?>" placeholder="<?php esc_attr_e( 'Provider, reference', 'checkmate-checkin' ); ?>"></label>
								<button type="submit" class="button"><?php esc_html_e( 'Save', 'checkmate-checkin' ); ?></button>
							</form>
						</details>
					</td>
				<?php endforeach; ?>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( chkm_can( 'edit_workspace', (int) $ws->id ) ) : ?>
		<h2><?php esc_html_e( 'Who needs them', 'checkmate-checkin' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-clearance-settings">
			<input type="hidden" name="action" value="chkm_clearance_settings">
			<input type="hidden" name="workspace_id" value="<?php echo (int) $ws->id; ?>">
			<input type="hidden" name="back" value="<?php echo esc_attr( remove_query_arg( 'chkm_cl_saved' ) ); ?>">
			<?php wp_nonce_field( 'chkm_clearance_' . (int) $ws->id ); ?>
			<fieldset>
				<legend><?php esc_html_e( 'Roles that need a current background check', 'checkmate-checkin' ); ?></legend>
				<?php foreach ( $roles as $key => $role ) : ?>
					<label class="chkm-check"><input type="checkbox" name="roles[]" value="<?php echo esc_attr( $key ); ?>"<?php checked( in_array( (string) $key, $settings['roles'], true ) ); ?>> <?php echo esc_html( $role->label ); ?></label>
				<?php endforeach; ?>
			</fieldset>
			<p><label class="chkm-check"><input type="checkbox" name="training" value="1"<?php checked( $settings['training'] ); ?>> <?php esc_html_e( 'They need safety training too', 'checkmate-checkin' ); ?></label></p>
			<p><label><?php esc_html_e( 'Warn this many days before an expiry', 'checkmate-checkin' ); ?> <input type="number" name="days" min="1" max="365" value="<?php echo (int) $settings['days']; ?>" class="small-text"></label></p>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'checkmate-checkin' ); ?></button></p>
		</form>
	<?php endif; ?>
	<?php
}

/**
 * Back to the page a clearance form came from.
 *
 * @param array $post Submitted values.
 */
function chkm_clearance_redirect( array $post ) {
	$back = is_scalar( $post['back'] ?? null ) ? (string) $post['back'] : '';
	$back = wp_validate_redirect( $back, wp_get_referer() ? wp_get_referer() : admin_url() );
	wp_safe_redirect( add_query_arg( 'chkm_cl_saved', 1, $back ) );
	exit;
}

add_action( 'admin_post_chkm_clearance', 'chkm_handle_clearance' );
/** Form handler: save one person's background check or training. */
function chkm_handle_clearance() {
	$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked below.
	$ws   = absint( $post['workspace_id'] ?? 0 );
	check_admin_referer( 'chkm_clearance_' . $ws );
	if ( ! $ws || ! chkm_may_manage_clearances( $ws ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$user = absint( $post['user_id'] ?? 0 );
	$kind = is_scalar( $post['kind'] ?? null ) ? sanitize_key( (string) $post['kind'] ) : '';
	if ( ! chkm_get_user_workspace_role_key( $ws, $user ) || ! chkm_save_clearance( $ws, $user, $kind, chkm_clearance_date( $post['done'] ?? '' ), chkm_clearance_date( $post['expires'] ?? '' ), is_scalar( $post['note'] ?? null ) ? (string) $post['note'] : '' ) ) {
		wp_die( esc_html__( 'That could not be saved.', 'checkmate-checkin' ), 400 );
	}
	$who = get_userdata( $user );
	chkm_log(
		'clearance_saved',
		$ws,
		'user',
		$user,
		array(
			'name'    => $who ? $who->display_name : '',
			'kind'    => $kind,
			'expires' => (string) chkm_clearance_date( $post['expires'] ?? '' ),
		)
	);
	chkm_clearance_redirect( $post );
}

add_action( 'admin_post_chkm_clearance_settings', 'chkm_handle_clearance_settings' );
/** Form handler: which roles need checks, and the warning days. */
function chkm_handle_clearance_settings() {
	$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked below.
	$ws   = absint( $post['workspace_id'] ?? 0 );
	check_admin_referer( 'chkm_clearance_' . $ws );
	if ( ! $ws || ! chkm_can( 'edit_workspace', $ws ) || chkm_emergency_only( $ws ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	chkm_save_clearance_settings( $ws, is_array( $post['roles'] ?? null ) ? array_map( 'sanitize_key', $post['roles'] ) : array(), absint( $post['days'] ?? CHKM_CLEARANCE_WARN_DAYS ), ! empty( $post['training'] ) );
	chkm_log( 'clearance_settings_saved', $ws, 'workspace', $ws );
	chkm_clearance_redirect( $post );
}

/**
 * The role key a person holds in a workspace, or ''.
 *
 * @param int $workspace_id Workspace id.
 * @param int $user_id      User id.
 * @return string
 */
function chkm_get_user_workspace_role_key( $workspace_id, $user_id ) {
	global $wpdb;
	$table = chkm_table( 'workspace_people' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (string) $wpdb->get_var( $wpdb->prepare( "SELECT role_key FROM {$table} WHERE workspace_id = %d AND user_id = %d", absint( $workspace_id ), absint( $user_id ) ) );
}

/**
 * A person's own clearance problems across their workspaces, for their Home.
 *
 * @param int    $user_id User id.
 * @param string $today   Y-m-d.
 * @return array<int, string> Workspace id => text.
 */
function chkm_my_clearance_problems( $user_id, $today ) {
	global $wpdb;
	$table = chkm_table( 'workspace_people' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT workspace_id FROM {$table} WHERE user_id = %d", absint( $user_id ) ) ) );
	$out = array();
	foreach ( $ids as $ws ) {
		$problems = chkm_clearance_problems( $ws, $today );
		if ( isset( $problems[ (int) $user_id ] ) ) {
			$out[ $ws ] = chkm_clearance_problem_text( $problems[ (int) $user_id ]['problems'] );
		}
	}
	return $out;
}

/**
 * The notice on a person's app Home when their own check is not current.
 *
 * @param int $user_id User id.
 */
function chkm_render_my_clearance_notice( $user_id ) {
	foreach ( chkm_my_clearance_problems( $user_id, current_time( 'Y-m-d' ) ) as $ws_id => $text ) {
		$ws = chkm_get_workspace( $ws_id );
		if ( ! $ws ) {
			continue;
		}
		echo '<p class="chkm-alert chkm-my-clearance" role="status">';
		/* translators: 1: workspace, 2: what is missing or expiring */
		echo esc_html( sprintf( __( '%1$s: %2$s. Please talk to your coordinator.', 'checkmate-checkin' ), $ws->name, $text ) );
		echo '</p>';
	}
}

add_action( 'chkm_clearance_digest', 'chkm_send_clearance_digests' );
add_action( 'init', 'chkm_schedule_clearance_digest' );
/** Check clearances once a day. */
function chkm_schedule_clearance_digest() {
	if ( ! wp_next_scheduled( 'chkm_clearance_digest' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'chkm_clearance_digest' );
	}
}

/**
 * Email each workspace's people managers when someone's check starts to
 * expire or has expired. Each change is sent once (clearances.notified).
 *
 * @param string|null $today Y-m-d; today when null.
 * @return int Emails sent.
 */
function chkm_send_clearance_digests( $today = null ) {
	global $wpdb;
	$today = null === $today ? current_time( 'Y-m-d' ) : (string) $today;
	$table = chkm_table( 'clearances' );
	$sent  = 0;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
	$ws_ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT DISTINCT workspace_id FROM {$table} WHERE expires_on IS NOT NULL" ) );
	foreach ( $ws_ids as $ws_id ) {
		$ws = chkm_get_workspace( $ws_id );
		if ( ! $ws || 'active' !== (string) $ws->status ) {
			continue;
		}
		$settings = chkm_clearance_settings( $ws_id );
		$people   = array();
		foreach ( chkm_get_workspace_people( $ws_id ) as $person ) {
			$people[ (int) $person->user_id ] = $person;
		}
		$lines = array();
		foreach ( chkm_get_clearances( $ws_id ) as $uid => $by_kind ) {
			if ( ! isset( $people[ $uid ] ) || ! in_array( (string) $people[ $uid ]->role_key, $settings['roles'], true ) ) {
				continue;
			}
			foreach ( $by_kind as $kind => $row ) {
				if ( 'training' === $kind && ! $settings['training'] ) {
					continue;
				}
				$status = chkm_clearance_status( $row, $today, $settings['days'] );
				if ( ! in_array( $status, array( 'expiring', 'expired' ), true ) || (string) $row->notified === $status ) {
					continue;
				}
				$wpdb->update( $table, array( 'notified' => $status ), array( 'id' => (int) $row->id ) );
				$lines[] = '- ' . $people[ $uid ]->display_name . ': ' . chkm_clearance_problem_text(
					array(
						$kind => array(
							'status'  => $status,
							'expires' => (string) $row->expires_on,
						),
					)
				);
			}
		}
		if ( ! $lines ) {
			continue;
		}
		$to = array();
		foreach ( $people as $person ) {
			if ( chkm_can( 'assign_roles', $ws_id, (int) $person->user_id ) && is_email( $person->user_email ) ) {
				$to[] = $person->user_email;
			}
		}
		if ( ! $to ) {
			continue;
		}
		/* translators: %s: workspace */
		$subject = sprintf( __( 'Background checks and training to renew: %s', 'checkmate-checkin' ), $ws->name );
		$body    = __( 'These need renewing:', 'checkmate-checkin' ) . "\n\n" . implode( "\n", $lines ) . "\n\n" . __( 'Update the dates on the workspace\'s Background checks tab.', 'checkmate-checkin' );
		foreach ( array_unique( $to ) as $address ) {
			if ( chkm_mail( $address, $subject, $body, '', array(), (int) $ws->organization_id ) ) {
				++$sent;
			}
		}
	}
	return $sent;
}
