<?php
/**
 * First-time guests: who came back, and following up with them.
 *
 * The workspace Dashboard lists the people whose first check-in in the
 * workspace falls in its dates. Here each of them gets how often they came
 * back since (and when last), and a follow-up status (To do, Contacted,
 * Connected, No follow-up) with a short staff note, so a team can share who
 * has been welcomed. The Dashboard also shows how many came back.
 *
 * Who counts as one person is the same as everywhere in reports: a household
 * member by their id, a guest by their typed name (chkm_person_key()). Only
 * roles that view reports see or set follow-ups, never with emergency access.
 * Notes go with Keep old records (attendance) and with a family's erasure.
 *
 * @package CheckMate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Longest follow-up note. */
define( 'CHKM_FOLLOWUP_NOTE_MAX', 500 );

/**
 * Follow-up statuses and their labels. "todo" is also what a guest with no
 * row has.
 *
 * @return array<string, string>
 */
function chkm_followup_statuses() {
	return array(
		'todo'      => __( 'To do', 'checkmate-checkin' ),
		'contacted' => __( 'Contacted', 'checkmate-checkin' ),
		'connected' => __( 'Connected', 'checkmate-checkin' ),
		'skip'      => __( 'No follow-up', 'checkmate-checkin' ),
	);
}

/**
 * Whether the current person may see and set follow-ups in a workspace.
 *
 * @param int $workspace_id Workspace id.
 * @return bool
 */
function chkm_may_follow_up( $workspace_id ) {
	return is_user_logged_in() && chkm_can( 'view_reports', (int) $workspace_id ) && ! chkm_emergency_only( (int) $workspace_id );
}

/**
 * Follow-up rows of some people in a workspace.
 *
 * @param int      $workspace_id Workspace id.
 * @param string[] $keys         Person keys.
 * @return array<string, object> By person key.
 */
function chkm_get_followups( $workspace_id, array $keys ) {
	global $wpdb;
	$keys = array_values( array_filter( array_map( 'strval', $keys ), 'strlen' ) );
	if ( ! $keys ) {
		return array();
	}
	$table = chkm_table( 'followups' );
	$out   = array();
	foreach ( array_chunk( $keys, 200 ) as $chunk ) {
		$marks = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table name from chkm_table(); one %s per key.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE workspace_id = %d AND person_key IN ({$marks})", array_merge( array( absint( $workspace_id ) ), $chunk ) ) );
		foreach ( $rows as $row ) {
			$out[ (string) $row->person_key ] = $row;
		}
	}
	return $out;
}

/**
 * Save a person's follow-up status and note.
 *
 * @param int    $workspace_id Workspace id.
 * @param string $key          Person key.
 * @param string $status       One of chkm_followup_statuses().
 * @param string $note         Staff note.
 * @param int    $user_id      Who saved it.
 * @return bool
 */
function chkm_save_followup( $workspace_id, $key, $status, $note, $user_id ) {
	global $wpdb;
	$key = mb_substr( (string) $key, 0, 191 );
	if ( '' === $key || ! isset( chkm_followup_statuses()[ $status ] ) ) {
		return false;
	}
	$table = chkm_table( 'followups' );
	$row   = array(
		'status'     => $status,
		'note'       => mb_substr( trim( sanitize_textarea_field( (string) $note ) ), 0, CHKM_FOLLOWUP_NOTE_MAX ),
		'updated_by' => $user_id ? absint( $user_id ) : null,
		'updated_at' => current_time( 'mysql', true ),
	);
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE workspace_id = %d AND person_key = %s", absint( $workspace_id ), $key ) );
	if ( $id ) {
		return false !== $wpdb->update( $table, $row, array( 'id' => $id ) );
	}
	return (bool) $wpdb->insert(
		$table,
		array_merge(
			$row,
			array(
				'workspace_id' => absint( $workspace_id ),
				'person_key'   => $key,
			)
		)
	);
}

/**
 * How often some people came to a workspace up to a day: the number of
 * different sessions (dates) they checked in on, and the last one.
 *
 * @param int      $workspace_id Workspace id.
 * @param string[] $keys         Person keys.
 * @param string   $until        Y-m-d, last day counted.
 * @return array<string, array{visits: int, last: string}> By person key.
 */
function chkm_person_visits( $workspace_id, array $keys, $until ) {
	global $wpdb;
	$keys = array_values( array_filter( array_map( 'strval', $keys ), 'strlen' ) );
	if ( ! $keys ) {
		return array();
	}
	$att  = chkm_table( 'attendance' );
	$pkey = chkm_person_key_sql();
	$date = chkm_session_date_sql();
	$out  = array();
	foreach ( array_chunk( $keys, 200 ) as $chunk ) {
		$marks = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table name from chkm_table(); $pkey and $date are fixed SQL; one %s per key.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pkey, COUNT(DISTINCT d) AS visits, MAX(d) AS last_date FROM (SELECT {$pkey} AS pkey, {$date} AS d FROM {$att} WHERE workspace_id = %d AND action = 'check_in') t WHERE d <= %s AND pkey IN ({$marks}) GROUP BY pkey",
				array_merge( array( absint( $workspace_id ), (string) $until ), $chunk )
			)
		);
		// phpcs:enable
		foreach ( $rows as $row ) {
			$out[ (string) $row->pkey ] = array(
				'visits' => (int) $row->visits,
				'last'   => (string) $row->last_date,
			);
		}
	}
	return $out;
}

/**
 * How many of some first-time guests came back: checked in on a later date
 * than their first.
 *
 * @param array<string, array{visits: int, last: string}> $visits From chkm_person_visits().
 * @param string[]                                        $keys   The first-time guests.
 * @return array{came_back: int, of: int, share: int} share is a whole percent.
 */
function chkm_came_back_summary( array $visits, array $keys ) {
	$back = 0;
	foreach ( $keys as $key ) {
		if ( isset( $visits[ $key ] ) && $visits[ $key ]['visits'] > 1 ) {
			++$back;
		}
	}
	$of = count( $keys );
	return array(
		'came_back' => $back,
		'of'        => $of,
		'share'     => $of ? (int) round( 100 * $back / $of ) : 0,
	);
}

/**
 * The Dashboard's first-time guests table: when they first came, whether
 * they came back, and their follow-up.
 *
 * @param object $ws        Workspace row.
 * @param array  $newcomers Person key => name, date, event_id (from chkm_summarize_attendance()).
 * @param array  $titles    Event id => title.
 * @param string $today     Y-m-d.
 */
function chkm_render_first_time_guests( $ws, array $newcomers, array $titles, $today ) {
	$keys      = array_map( 'strval', array_keys( $newcomers ) );
	$visits    = chkm_person_visits( (int) $ws->id, $keys, $today );
	$summary   = chkm_came_back_summary( $visits, $keys );
	$may       = chkm_may_follow_up( (int) $ws->id );
	$followups = $may ? chkm_get_followups( (int) $ws->id, $keys ) : array();
	$statuses  = chkm_followup_statuses();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a filter link.
	$only = isset( $_GET['chkm_fu'] ) ? sanitize_key( wp_unslash( $_GET['chkm_fu'] ) ) : '';
	$only = isset( $statuses[ $only ] ) || 'back' === $only || 'notback' === $only ? $only : '';
	$here = remove_query_arg( array( 'chkm_fu', 'chkm_fu_saved' ) );
	?>
	<p class="chkm-came-back">
		<strong>
			<?php
			/* translators: 1: guests who came back, 2: first-time guests, 3: percent */
			echo esc_html( sprintf( __( '%1$d of %2$d came back (%3$d%%)', 'checkmate-checkin' ), $summary['came_back'], $summary['of'], $summary['share'] ) );
			?>
		</strong>
		<span class="description"><?php esc_html_e( 'Came back: checked in again on a later day, up to today.', 'checkmate-checkin' ); ?></span>
	</p>
	<p class="chkm-chips chkm-followup-filter">
		<a class="chkm-chip"<?php echo '' === $only ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( $here ); ?>"><?php esc_html_e( 'All', 'checkmate-checkin' ); ?></a>
		<a class="chkm-chip"<?php echo 'back' === $only ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( add_query_arg( 'chkm_fu', 'back', $here ) ); ?>"><?php esc_html_e( 'Came back', 'checkmate-checkin' ); ?></a>
		<a class="chkm-chip"<?php echo 'notback' === $only ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( add_query_arg( 'chkm_fu', 'notback', $here ) ); ?>"><?php esc_html_e( 'Not yet back', 'checkmate-checkin' ); ?></a>
		<?php if ( $may ) : ?>
			<a class="chkm-chip"<?php echo 'todo' === $only ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( add_query_arg( 'chkm_fu', 'todo', $here ) ); ?>"><?php esc_html_e( 'Follow-up to do', 'checkmate-checkin' ); ?></a>
		<?php endif; ?>
	</p>
	<?php
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a notice after saving.
	if ( ! empty( $_GET['chkm_fu_saved'] ) ) {
		echo '<p class="chkm-ok notice notice-success inline" role="status">' . esc_html__( 'Follow-up saved.', 'checkmate-checkin' ) . '</p>';
	}
	$shown = 0;
	?>
	<table class="widefat striped chkm-report-table chkm-followups">
		<thead><tr>
			<th><?php esc_html_e( 'Name', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'First came', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Activity', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Came back', 'checkmate-checkin' ); ?></th>
			<?php if ( $may ) : ?>
				<th><?php esc_html_e( 'Follow-up', 'checkmate-checkin' ); ?></th>
			<?php endif; ?>
		</tr></thead>
		<tbody>
		<?php foreach ( array_reverse( $newcomers, true ) as $key => $person ) : ?>
			<?php
			$key    = (string) $key;
			$v      = $visits[ $key ] ?? array(
				'visits' => 1,
				'last'   => $person['date'],
			);
			$back   = $v['visits'] > 1;
			$fu     = $followups[ $key ] ?? null;
			$status = $fu && isset( $statuses[ $fu->status ] ) ? (string) $fu->status : 'todo';
			if ( ( 'back' === $only && ! $back ) || ( 'notback' === $only && $back ) || ( isset( $statuses[ $only ] ) && $status !== $only ) ) {
				continue;
			}
			if ( ++$shown > 100 ) {
				break;
			}
			?>
			<tr>
				<td><?php echo esc_html( $person['name'] ); ?></td>
				<td><?php echo esc_html( chkm_report_date( $person['date'] ) ); ?></td>
				<td><?php echo esc_html( $titles[ $person['event_id'] ] ?? '' ); ?></td>
				<td>
					<?php
					echo $back
						/* translators: 1: later visits, 2: date of the last visit */
						? esc_html( sprintf( _n( '%1$d more time, last %2$s', '%1$d more times, last %2$s', $v['visits'] - 1, 'checkmate-checkin' ), $v['visits'] - 1, chkm_report_date( $v['last'] ) ) )
						: esc_html__( 'Not yet', 'checkmate-checkin' );
					?>
				</td>
				<?php if ( $may ) : ?>
					<td>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-followup-form">
							<input type="hidden" name="action" value="chkm_followup">
							<input type="hidden" name="workspace_id" value="<?php echo (int) $ws->id; ?>">
							<input type="hidden" name="person" value="<?php echo esc_attr( $key ); ?>">
							<input type="hidden" name="back" value="<?php echo esc_attr( $here ); ?>">
							<?php wp_nonce_field( 'chkm_followup_' . (int) $ws->id ); ?>
							<label class="screen-reader-text" for="chkm-fu-<?php echo esc_attr( md5( $key ) ); ?>"><?php esc_html_e( 'Follow-up', 'checkmate-checkin' ); ?></label>
							<select name="status" id="chkm-fu-<?php echo esc_attr( md5( $key ) ); ?>">
								<?php foreach ( $statuses as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>"<?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<input type="text" name="note" value="<?php echo esc_attr( $fu ? (string) $fu->note : '' ); ?>" maxlength="<?php echo (int) CHKM_FOLLOWUP_NOTE_MAX; ?>" placeholder="<?php esc_attr_e( 'Note (who called, what was said)', 'checkmate-checkin' ); ?>" aria-label="<?php esc_attr_e( 'Note', 'checkmate-checkin' ); ?>">
							<button type="submit" class="button"><?php esc_html_e( 'Save', 'checkmate-checkin' ); ?></button>
						</form>
					</td>
				<?php endif; ?>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( ! $shown ) : ?>
		<p><?php esc_html_e( 'No first-time guests match.', 'checkmate-checkin' ); ?></p>
	<?php elseif ( $shown > 100 ) : ?>
		<p class="description"><?php esc_html_e( 'The 100 most recent. The attendance download marks every first-time check-in.', 'checkmate-checkin' ); ?></p>
	<?php endif; ?>
	<?php
}

add_action( 'admin_post_chkm_followup', 'chkm_handle_followup' );
/** Form handler: save a first-time guest's follow-up. */
function chkm_handle_followup() {
	$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked below.
	$ws   = absint( $post['workspace_id'] ?? 0 );
	check_admin_referer( 'chkm_followup_' . $ws );
	if ( ! $ws || ! chkm_may_follow_up( $ws ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$key    = is_scalar( $post['person'] ?? null ) ? (string) $post['person'] : '';
	$status = is_scalar( $post['status'] ?? null ) ? sanitize_key( (string) $post['status'] ) : '';
	// Only someone who has checked in here: no made-up keys.
	if ( '' === $key || ! chkm_person_visits( $ws, array( $key ), '9999-12-31' ) || ! chkm_save_followup( $ws, $key, $status, is_scalar( $post['note'] ?? null ) ? (string) $post['note'] : '', get_current_user_id() ) ) {
		wp_die( esc_html__( 'That follow-up could not be saved.', 'checkmate-checkin' ), 400 );
	}
	chkm_log( 'followup_saved', $ws, 'followup', 0, array( 'status' => $status ) );
	$back = is_scalar( $post['back'] ?? null ) ? (string) $post['back'] : '';
	$back = wp_validate_redirect( $back, wp_get_referer() ? wp_get_referer() : admin_url() );
	wp_safe_redirect( add_query_arg( 'chkm_fu_saved', 1, $back ) . '#chkm-first-time' );
	exit;
}

/**
 * Remove follow-ups of a household's members (when the family is erased).
 *
 * @param int[] $member_ids Member ids.
 */
function chkm_delete_member_followups( array $member_ids ) {
	global $wpdb;
	$keys = array();
	foreach ( array_filter( array_map( 'absint', $member_ids ) ) as $id ) {
		$keys[] = 'm' . $id;
	}
	if ( ! $keys ) {
		return;
	}
	$table = chkm_table( 'followups' );
	$marks = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table(); one %s per key.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE person_key IN ({$marks})", $keys ) );
}
