<?php
/**
 * Headcounts: count people without names.
 *
 * For gatherings where nobody checks in (a sanctuary, an adult service, an
 * overflow room), staff count heads with a + and - counter on their phone or
 * a staff station and save the number for an area. Each area has one count
 * per session; saving it again replaces it, so two counters can't add the
 * same people twice. The workspace Dashboard shows each session's counts and
 * total next to its check-ins. No names are kept: only the area, the number
 * and who saved it.
 *
 * @package CheckMate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Longest area name. */
define( 'CHKM_HEADCOUNT_AREA_MAX', 100 );

/** Highest count one area can hold. */
define( 'CHKM_HEADCOUNT_MAX', 100000 );

/**
 * Whether the current person (or staff station) may take headcounts here.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_may_headcount( $event ) {
	return chkm_can_in_event( 'run_station', $event ) || chkm_can_in_event( 'check_out', $event );
}

/**
 * The URL of an activity's headcount screen.
 *
 * @param object $event Event row.
 * @return string
 */
function chkm_headcount_url( $event ) {
	return add_query_arg( 'chkm_view', 'headcount', chkm_checkin_page_url( $event ) );
}

/**
 * Tidy an area name: plain text, one line, not too long.
 *
 * @param mixed $area Typed area.
 * @return string '' when empty.
 */
function chkm_headcount_area( $area ) {
	$area = is_scalar( $area ) ? trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $area ) ) ) : '';
	return mb_substr( $area, 0, CHKM_HEADCOUNT_AREA_MAX );
}

/**
 * Headcounts of one activity's session.
 *
 * @param int    $event_id     Event id.
 * @param string $session_date Y-m-d.
 * @return object[] Oldest first.
 */
function chkm_get_headcounts( $event_id, $session_date ) {
	global $wpdb;
	$table = chkm_table( 'headcounts' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND session_date = %s ORDER BY id ASC", absint( $event_id ), (string) $session_date ) );
}

/**
 * Save the count of an area for the activity's current session, replacing an
 * earlier count of the same area.
 *
 * @param object $event Event row.
 * @param string $area  Area name (already tidied).
 * @param int    $count People counted.
 * @param int    $user  Who counted (0 for a station).
 * @param string $by    Name to show for who counted.
 * @return bool
 */
function chkm_save_headcount( $event, $area, $count, $user, $by ) {
	global $wpdb;
	$area = chkm_headcount_area( $area );
	if ( '' === $area ) {
		return false;
	}
	$table   = chkm_table( 'headcounts' );
	$session = chkm_event_session_date( $event );
	$now     = current_time( 'mysql', true );
	$count   = max( 0, min( CHKM_HEADCOUNT_MAX, (int) $count ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$id  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE event_id = %d AND session_date = %s AND area = %s", absint( $event->id ), $session, $area ) );
	$row = array(
		'head_count'   => $count,
		'counted_by'   => $user ? absint( $user ) : null,
		'counted_name' => mb_substr( (string) $by, 0, 191 ),
		'updated_at'   => $now,
	);
	if ( $id ) {
		return false !== $wpdb->update( $table, $row, array( 'id' => $id ) );
	}
	return (bool) $wpdb->insert(
		$table,
		array_merge(
			$row,
			array(
				'workspace_id' => absint( $event->workspace_id ?? 0 ),
				'event_id'     => absint( $event->id ),
				'session_date' => $session,
				'area'         => $area,
				'created_at'   => $now,
			)
		)
	);
}

/**
 * Remove one count of the activity's current session.
 *
 * @param object $event Event row.
 * @param int    $id    Headcount id.
 * @return object|null The removed row.
 */
function chkm_delete_headcount( $event, $id ) {
	global $wpdb;
	$table = chkm_table( 'headcounts' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND event_id = %d AND session_date = %s", absint( $id ), absint( $event->id ), chkm_event_session_date( $event ) ) );
	if ( $row ) {
		$wpdb->delete( $table, array( 'id' => (int) $row->id ) );
	}
	return $row;
}

/**
 * Headcounts of a workspace in a date range, for the Dashboard.
 *
 * @param int    $workspace_id Workspace id.
 * @param string $from         Y-m-d.
 * @param string $to           Y-m-d.
 * @return array<string, array{date: string, event_id: int, areas: array<string, int>, total: int}> Newest session first, keyed "date|event".
 */
function chkm_get_report_headcounts( $workspace_id, $from, $to ) {
	global $wpdb;
	$table = chkm_table( 'headcounts' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT event_id, session_date, area, head_count FROM {$table} WHERE workspace_id = %d AND session_date BETWEEN %s AND %s ORDER BY session_date DESC, event_id ASC, id ASC", absint( $workspace_id ), $from, $to ) );
	return chkm_group_headcounts( $rows );
}

/**
 * Group headcount rows by session and activity, with each session's total.
 *
 * @param object[] $rows Rows with event_id, session_date, area, head_count.
 * @return array<string, array{date: string, event_id: int, areas: array<string, int>, total: int}>
 */
function chkm_group_headcounts( array $rows ) {
	$out = array();
	foreach ( $rows as $row ) {
		$key = $row->session_date . '|' . (int) $row->event_id;
		if ( ! isset( $out[ $key ] ) ) {
			$out[ $key ] = array(
				'date'     => (string) $row->session_date,
				'event_id' => (int) $row->event_id,
				'areas'    => array(),
				'total'    => 0,
			);
		}
		$out[ $key ]['areas'][ (string) $row->area ] = (int) $row->head_count;
		$out[ $key ]['total']                       += (int) $row->head_count;
	}
	return $out;
}

/**
 * Area names to offer: the activity's rooms and areas counted before.
 *
 * @param object $event Event row.
 * @return string[]
 */
function chkm_headcount_area_choices( $event ) {
	global $wpdb;
	$names = wp_list_pluck( chkm_event_rooms( $event ), 'name' );
	$table = chkm_table( 'headcounts' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$used = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT area FROM {$table} WHERE event_id = %d ORDER BY area LIMIT 30", absint( $event->id ) ) );
	return array_values( array_unique( array_merge( array_map( 'strval', $used ), array_map( 'strval', $names ) ) ) );
}

/**
 * The headcount screen: a counter, and this session's counts.
 *
 * @param object $event Event row.
 */
function chkm_render_headcount( $event ) {
	$counts  = chkm_get_headcounts( $event->id, chkm_event_session_date( $event ) );
	$choices = chkm_headcount_area_choices( $event );
	$total   = array_sum( array_map( 'intval', wp_list_pluck( $counts, 'head_count' ) ) );
	$tz      = chkm_site_timezone();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only: which area to start on, and a saved notice.
	$area  = isset( $_GET['chkm_area'] ) ? chkm_headcount_area( wp_unslash( $_GET['chkm_area'] ) ) : '';
	$saved = ! empty( $_GET['chkm_saved'] );
	// phpcs:enable
	$start = 0;
	foreach ( $counts as $row ) {
		if ( (string) $row->area === $area ) {
			$start = (int) $row->head_count;
		}
	}
	if ( '' === $area ) {
		$area = $choices ? $choices[0] : __( 'Main room', 'checkmate-checkin' );
	}
	chkm_page_script( CHKM_URL . 'assets/headcount.js?ver=' . CHKM_VERSION . '.' . (int) @filemtime( CHKM_DIR . 'assets/headcount.js' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file just gets no time.
	?>
	<div class="chkm-section chkm-headcount">
		<p><a href="<?php echo esc_url( chkm_checkin_page_url( $event ) ); ?>">&larr; <?php esc_html_e( 'Back to check-in', 'checkmate-checkin' ); ?></a></p>
		<h2><?php esc_html_e( 'Headcount', 'checkmate-checkin' ); ?></h2>
		<p class="chkm-note"><?php esc_html_e( 'Count the people in an area without taking names, then save. Saving an area again replaces its count.', 'checkmate-checkin' ); ?></p>
		<?php if ( $saved ) : ?>
			<p class="chkm-ok" role="status"><?php esc_html_e( 'Count saved.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-form chkm-headcount-form">
			<?php chkm_checkin_form_fields( $event, 'chkm_headcount' ); ?>
			<p>
				<label for="chkm-hc-area"><?php esc_html_e( 'Area', 'checkmate-checkin' ); ?></label>
				<input type="text" id="chkm-hc-area" name="area" value="<?php echo esc_attr( $area ); ?>" list="chkm-hc-areas" maxlength="<?php echo (int) CHKM_HEADCOUNT_AREA_MAX; ?>" required autocomplete="off">
				<datalist id="chkm-hc-areas">
					<?php foreach ( $choices as $choice ) : ?>
						<option value="<?php echo esc_attr( $choice ); ?>"></option>
					<?php endforeach; ?>
				</datalist>
			</p>
			<div class="chkm-counter" data-chkm-counter>
				<button type="button" class="chkm-counter-step" data-step="-1" aria-label="<?php esc_attr_e( 'One less', 'checkmate-checkin' ); ?>">&minus;</button>
				<label class="screen-reader-text" for="chkm-hc-count"><?php esc_html_e( 'People counted', 'checkmate-checkin' ); ?></label>
				<input type="number" id="chkm-hc-count" name="count" value="<?php echo (int) $start; ?>" min="0" max="<?php echo (int) CHKM_HEADCOUNT_MAX; ?>" inputmode="numeric" class="chkm-counter-n">
				<button type="button" class="chkm-counter-step chkm-counter-plus" data-step="1" aria-label="<?php esc_attr_e( 'One more', 'checkmate-checkin' ); ?>">+</button>
			</div>
			<p><button type="submit" class="chkm-button"><?php esc_html_e( 'Save count', 'checkmate-checkin' ); ?></button></p>
		</form>
		<h3>
			<?php
			/* translators: %d: people counted this session */
			echo esc_html( sprintf( __( 'This session: %d counted', 'checkmate-checkin' ), $total ) );
			?>
		</h3>
		<?php if ( ! $counts ) : ?>
			<p><?php esc_html_e( 'No counts saved yet.', 'checkmate-checkin' ); ?></p>
		<?php else : ?>
			<ul class="chkm-headcount-list">
				<?php foreach ( $counts as $row ) : ?>
					<li>
						<a href="<?php echo esc_url( add_query_arg( 'chkm_area', rawurlencode( (string) $row->area ), chkm_headcount_url( $event ) ) ); ?>"><strong><?php echo esc_html( $row->area ); ?></strong></a>
						<span class="chkm-headcount-n"><?php echo esc_html( number_format_i18n( (int) $row->head_count ) ); ?></span>
						<span class="chkm-note">
							<?php
							/* translators: 1: who counted, 2: time */
							echo esc_html( sprintf( __( '%1$s at %2$s', 'checkmate-checkin' ), (string) $row->counted_name, chkm_format_utc( $row->updated_at, $tz, get_option( 'time_format', 'g:i a' ) ) ) );
							?>
						</span>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-inline-form">
							<?php chkm_checkin_form_fields( $event, 'chkm_headcount' ); ?>
							<input type="hidden" name="remove" value="<?php echo (int) $row->id; ?>">
							<button type="submit" class="chkm-link-button"><?php esc_html_e( 'Remove', 'checkmate-checkin' ); ?></button>
						</form>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
}

add_action( 'admin_post_chkm_headcount', 'chkm_handle_headcount' );
add_action( 'admin_post_nopriv_chkm_headcount', 'chkm_handle_headcount' );
/** Form handler: save or remove a headcount. */
function chkm_handle_headcount() {
	$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in chkm_checkin_posted_event().
	$event = chkm_checkin_posted_event( $post );
	if ( ! chkm_may_headcount( $event ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'checkmate-checkin' ), 403 );
	}
	$args = array( 'chkm_view' => 'headcount' );
	if ( ! empty( $post['remove'] ) ) {
		$row = chkm_delete_headcount( $event, absint( $post['remove'] ) );
		if ( $row && ! empty( $event->workspace_id ) ) {
			chkm_log(
				'headcount_removed',
				(int) $event->workspace_id,
				'event',
				(int) $event->id,
				array(
					'area'  => (string) $row->area,
					'count' => (int) $row->head_count,
				)
			);
		}
		chkm_checkin_redirect( $event, $args );
	}
	$area = chkm_headcount_area( $post['area'] ?? '' );
	if ( '' === $area ) {
		chkm_checkin_fail( $event, __( 'Name the area you counted.', 'checkmate-checkin' ), array(), $args );
	}
	$count = is_scalar( $post['count'] ?? null ) ? (int) $post['count'] : -1;
	if ( $count < 0 || $count > CHKM_HEADCOUNT_MAX ) {
		chkm_checkin_fail( $event, __( 'Enter how many people you counted.', 'checkmate-checkin' ), array(), $args );
	}
	$station = chkm_acting_station();
	$user    = $station ? 0 : get_current_user_id();
	/* translators: %s: station name */
	$by = $station ? sprintf( __( 'Station %s', 'checkmate-checkin' ), $station->label ) : wp_get_current_user()->display_name;
	if ( ! chkm_save_headcount( $event, $area, $count, $user, $by ) ) {
		chkm_checkin_fail( $event, __( 'The count could not be saved. Please try again.', 'checkmate-checkin' ), array(), $args );
	}
	if ( ! empty( $event->workspace_id ) ) {
		chkm_log(
			'headcount_saved',
			(int) $event->workspace_id,
			'event',
			(int) $event->id,
			array(
				'area'  => $area,
				'count' => $count,
			)
		);
	}
	$args['chkm_saved'] = 1;
	$args['chkm_area']  = rawurlencode( $area );
	chkm_checkin_redirect( $event, $args );
}
