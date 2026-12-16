<?php
/**
 * Reports screens: each workspace's Dashboard tab, the CSV downloads, and
 * CheckMate → Reports (totals per workspace).
 *
 * Who sees what (see includes/reports.php): the Dashboard and its downloads
 * need view_reports in the workspace; phone and email columns need
 * see_contacts; emergency access can look but never download; every download
 * is written to the workspace's Log. CheckMate → Reports shows counts only,
 * never names, for the workspaces a person oversees or reports on.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Admin URL of CheckMate → Reports, with optional query args. */
function chkm_reports_admin_url( array $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'chkm-reports' ), $args ), admin_url( 'admin.php' ) );
}

/** The report date range asked for in this request. */
function chkm_requested_report_range() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filters.
	return chkm_report_range( wp_unslash( $_GET ), chkm_site_today() );
}

/** The day weeks start on, from Settings → General. */
function chkm_report_week_start() {
	return max( 0, min( 6, (int) get_option( 'start_of_week', 0 ) ) );
}

/**
 * A Y-m-d date as the site writes dates.
 *
 * @param string $ymd    Y-m-d.
 * @param string $format Date format; the site's when empty.
 * @return string
 */
function chkm_report_date( $ymd, $format = '' ) {
	$ts = strtotime( $ymd . ' 12:00:00 UTC' );
	return $ts ? wp_date( $format ? $format : get_option( 'date_format' ), $ts, new \DateTimeZone( 'UTC' ) ) : (string) $ymd;
}

/**
 * The address of a CSV download.
 *
 * @param string $kind         attendance, registrations or overview.
 * @param int    $workspace_id Workspace id (0 for the overview).
 * @param array  $range        Output of chkm_report_range().
 * @param int    $event_id     One activity, or 0.
 * @return string
 */
function chkm_report_export_url( $kind, $workspace_id, array $range, $event_id = 0 ) {
	$args = array(
		'action'    => 'chkm_report_export',
		'kind'      => $kind,
		'workspace' => (int) $workspace_id,
		'event'     => (int) $event_id,
		'range'     => $range['range'],
	);
	if ( 'custom' === $range['range'] ) {
		$args['from'] = $range['from'];
		$args['to']   = $range['to'];
	}
	return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'chkm_report_export_' . (int) $workspace_id );
}

/**
 * The date range picker of a report.
 *
 * @param array $keep  Query args the form keeps (page, tab, …).
 * @param array $range Output of chkm_report_range().
 */
function chkm_render_report_range_form( array $keep, array $range ) {
	?>
	<?php
	$action = admin_url( 'admin.php' );
	if ( chkm_manage_in_app() ) {
		// In the app the same form reloads the app's screen (public/app-manage.php).
		$action = chkm_app_url();
		$query  = array();
		wp_parse_str( (string) wp_parse_url( $action, PHP_URL_QUERY ), $query );
		$screen = 'chkm-events' === ( $keep['page'] ?? '' ) ? 'activities' : 'workspaces';
		unset( $keep['page'] );
		$keep = array_merge( $query, array( 's' => $screen ), $keep );
	}
	?>
	<form method="get" action="<?php echo esc_url( $action ); ?>" class="chkm-report-range">
		<?php foreach ( $keep as $name => $value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>">
		<?php endforeach; ?>
		<label for="chkm-range"><?php esc_html_e( 'Dates', 'checkmate-checkin' ); ?></label>
		<select id="chkm-range" name="range">
			<?php foreach ( chkm_report_presets() as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $range['range'], $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<span class="chkm-report-custom">
			<label><?php esc_html_e( 'From', 'checkmate-checkin' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $range['from'] ); ?>"></label>
			<label><?php esc_html_e( 'To', 'checkmate-checkin' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $range['to'] ); ?>"></label>
		</span>
		<button type="submit" class="button"><?php esc_html_e( 'Show', 'checkmate-checkin' ); ?></button>
		<span class="description">
			<?php
			/* translators: 1: first date, 2: last date */
			echo esc_html( sprintf( __( '%1$s to %2$s', 'checkmate-checkin' ), chkm_report_date( $range['from'] ), chkm_report_date( $range['to'] ) ) );
			?>
		</span>
	</form>
	<?php
}

/**
 * Check-ins per week as a column chart, with a table of the same numbers.
 *
 * @param array<string, array{check_ins: int, first_time: int}> $weeks By first day of the week.
 */
function chkm_render_week_chart( array $weeks ) {
	if ( ! $weeks ) {
		return;
	}
	$max   = max( 1, max( array_column( $weeks, 'check_ins' ) ) );
	$every = max( 1, (int) ceil( count( $weeks ) / 8 ) );
	$i     = 0;
	?>
	<figure class="chkm-chart">
		<figcaption><?php esc_html_e( 'Check-ins per week', 'checkmate-checkin' ); ?></figcaption>
		<div class="chkm-chart-plot" role="list">
			<span class="chkm-chart-max" aria-hidden="true"><?php echo esc_html( number_format_i18n( $max ) ); ?></span>
			<?php foreach ( $weeks as $week => $n ) : ?>
				<?php
				/* translators: 1: first day of the week, 2: check-ins, 3: first-time guests */
				$label = sprintf( __( 'Week of %1$s: %2$d check-ins, %3$d first-time', 'checkmate-checkin' ), chkm_report_date( $week ), $n['check_ins'], $n['first_time'] );
				?>
				<div class="chkm-chart-col" role="listitem" tabindex="0" aria-label="<?php echo esc_attr( $label ); ?>">
					<span class="chkm-chart-bar" style="height: <?php echo esc_attr( (string) round( 100 * $n['check_ins'] / $max, 1 ) ); ?>%"></span>
					<span class="chkm-chart-tip" aria-hidden="true"><?php echo esc_html( $label ); ?></span>
					<span class="chkm-chart-x" aria-hidden="true"><?php echo 0 === $i % $every ? esc_html( chkm_report_date( $week, 'M j' ) ) : ''; ?></span>
				</div>
				<?php ++$i; ?>
			<?php endforeach; ?>
		</div>
		<details class="chkm-chart-table">
			<summary><?php esc_html_e( 'Show as a table', 'checkmate-checkin' ); ?></summary>
			<table class="widefat striped chkm-narrow-table">
				<thead><tr>
					<th><?php esc_html_e( 'Week of', 'checkmate-checkin' ); ?></th>
					<th class="num"><?php esc_html_e( 'Check-ins', 'checkmate-checkin' ); ?></th>
					<th class="num"><?php esc_html_e( 'First-time', 'checkmate-checkin' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $weeks as $week => $n ) : ?>
					<tr><td><?php echo esc_html( chkm_report_date( $week ) ); ?></td><td class="num"><?php echo esc_html( number_format_i18n( $n['check_ins'] ) ); ?></td><td class="num"><?php echo esc_html( number_format_i18n( $n['first_time'] ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</details>
	</figure>
	<?php
}

/**
 * A busiest-session cell: the count, its date and the share of a capacity.
 *
 * @param int      $peak     Check-ins in the busiest session.
 * @param string   $date     Its date.
 * @param int|null $capacity Capacity, if set.
 * @return string Plain text.
 */
function chkm_report_peak_text( $peak, $date, $capacity ) {
	$share = chkm_capacity_share( $peak, $capacity );
	$text  = null === $share
		? sprintf( /* translators: 1: check-ins, 2: date */ __( '%1$d on %2$s', 'checkmate-checkin' ), $peak, chkm_report_date( $date ) )
		: sprintf( /* translators: 1: check-ins, 2: capacity, 3: percent, 4: date */ __( '%1$d of %2$d (%3$d%%) on %4$s', 'checkmate-checkin' ), $peak, (int) $capacity, $share, chkm_report_date( $date ) );
	return $text;
}

/**
 * Dashboard tab: a workspace's attendance by week, first-time guests, its
 * activities and rooms against capacity, and the CSV downloads.
 *
 * @param object $ws Workspace row.
 */
function chkm_render_workspace_dashboard_tab( $ws ) {
	if ( ! chkm_can( 'view_reports', $ws->id ) ) {
		return;
	}
	$tz     = chkm_site_timezone();
	$range  = chkm_requested_report_range();
	$rows   = chkm_get_report_checkins( $ws->id, $range['from'], $range['to'] );
	$first  = chkm_get_first_time_keys( $ws->id, $range['from'], $range['to'] );
	$sum    = chkm_summarize_attendance( $rows, $first, $range['from'], $range['to'], chkm_report_week_start(), $tz );
	$events  = array();
	$listed  = array();
	$deleted = chkm_deleted_event_titles( (int) $ws->id );
	foreach ( chkm_get_events( array( 'workspace_ids' => array( (int) $ws->id ) ) ) as $event ) {
		$events[ (int) $event->id ] = $event;
		if ( isset( $sum['activities'][ (int) $event->id ] ) || 'open' === $event->status ) {
			$listed[] = $event;
		}
	}
	$regs    = chkm_registration_counts( wp_list_pluck( $listed, 'id' ) );
	$has_reg = (bool) array_filter(
		$listed,
		function ( $e ) {
			return ! empty( $e->registration_enabled );
		}
	); // phpcs:ignore Generic.Functions.OpeningFunctionBraceKernighanRitchie.ContentAfterBrace,Generic.WhiteSpace.ScopeIndent.Incorrect -- short callback.
	$rooms   = chkm_workspace_has_module( $ws, 'rooms' ) ? chkm_get_rooms( $ws->id ) : array();
	$methods = chkm_attendance_method_labels();
	$limited = count( $rows ) >= CHKM_REPORT_ROW_LIMIT;
	chkm_render_report_range_form(
		array(
			'page'      => 'chkm-workspaces',
			'action'    => 'edit',
			'workspace' => (int) $ws->id,
			'tab'       => 'dashboard',
		),
		$range
	);
	if ( $limited ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'This range has more check-ins than one report reads. Choose fewer dates for exact numbers.', 'checkmate-checkin' ) . '</p></div>';
	}
	?>
	<div class="chkm-tiles">
		<div class="chkm-tile"><span class="chkm-tile-n"><?php echo esc_html( number_format_i18n( $sum['check_ins'] ) ); ?></span><span class="chkm-tile-l"><?php esc_html_e( 'Check-ins', 'checkmate-checkin' ); ?></span>
			<span class="chkm-tile-s">
			<?php
			/* translators: 1: children, 2: adults */
			echo esc_html( sprintf( __( '%1$d children, %2$d adults', 'checkmate-checkin' ), $sum['children'], $sum['adults'] ) );
			?>
			</span>
		</div>
		<div class="chkm-tile"><span class="chkm-tile-n"><?php echo esc_html( number_format_i18n( $sum['people'] ) ); ?></span><span class="chkm-tile-l"><?php esc_html_e( 'People', 'checkmate-checkin' ); ?></span><span class="chkm-tile-s"><?php esc_html_e( 'Each counted once', 'checkmate-checkin' ); ?></span></div>
		<div class="chkm-tile"><span class="chkm-tile-n"><?php echo esc_html( number_format_i18n( $sum['first_time'] ) ); ?></span><span class="chkm-tile-l"><?php esc_html_e( 'First-time', 'checkmate-checkin' ); ?></span><span class="chkm-tile-s"><?php esc_html_e( 'First check-in in this workspace', 'checkmate-checkin' ); ?></span></div>
		<div class="chkm-tile"><span class="chkm-tile-n"><?php echo esc_html( number_format_i18n( $sum['average'], 1 ) ); ?></span><span class="chkm-tile-l"><?php esc_html_e( 'Average per session', 'checkmate-checkin' ); ?></span>
			<span class="chkm-tile-s">
			<?php
			/* translators: %d: number of sessions */
			echo esc_html( sprintf( _n( '%d session', '%d sessions', $sum['sessions'], 'checkmate-checkin' ), $sum['sessions'] ) );
			?>
			</span>
		</div>
	</div>
	<?php chkm_render_week_chart( $sum['weeks'] ); ?>

	<h2><?php esc_html_e( 'Activities', 'checkmate-checkin' ); ?></h2>
	<?php if ( ! $listed ) : ?>
		<p><?php esc_html_e( 'No check-ins in these dates, and no open activities.', 'checkmate-checkin' ); ?></p>
	<?php else : ?>
		<table class="widefat striped chkm-report-table">
			<thead><tr>
				<th><?php esc_html_e( 'Activity', 'checkmate-checkin' ); ?></th>
				<th class="num"><?php esc_html_e( 'Sessions', 'checkmate-checkin' ); ?></th>
				<th class="num"><?php esc_html_e( 'Check-ins', 'checkmate-checkin' ); ?></th>
				<th class="num"><?php esc_html_e( 'People', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Busiest session', 'checkmate-checkin' ); ?></th>
				<?php if ( $has_reg ) : ?>
					<th class="num"><?php esc_html_e( 'Registered', 'checkmate-checkin' ); ?></th>
					<th class="num"><?php esc_html_e( 'Waitlist', 'checkmate-checkin' ); ?></th>
				<?php endif; ?>
			</tr></thead>
			<tbody>
			<?php foreach ( $listed as $event ) : ?>
				<?php $a = $sum['activities'][ (int) $event->id ] ?? null; ?>
				<tr>
					<td><?php echo esc_html( $event->title ); ?><?php echo 'open' === $event->status ? '' : ' <span class="description">(' . esc_html( chkm_event_status_label( $event->status ) ) . ')</span>'; ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( $a ? $a['sessions'] : 0 ) ); ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( $a ? $a['check_ins'] : 0 ) ); ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( $a ? $a['people'] : 0 ) ); ?></td>
					<td><?php echo $a ? esc_html( chkm_report_peak_text( $a['peak'], $a['peak_date'], $event->capacity ) ) : '&mdash;'; ?></td>
					<?php if ( $has_reg ) : ?>
						<?php if ( ! empty( $event->registration_enabled ) ) : ?>
							<?php $confirmed = $regs[ (int) $event->id ]['confirmed'] ?? 0; ?>
							<td class="num">
								<?php
								$share = chkm_capacity_share( $confirmed, $event->capacity );
								echo esc_html( null === $share ? number_format_i18n( $confirmed ) : sprintf( '%d / %d (%d%%)', $confirmed, (int) $event->capacity, $share ) );
								?>
							</td>
							<td class="num"><?php echo esc_html( number_format_i18n( $regs[ (int) $event->id ]['waitlisted'] ?? 0 ) ); ?></td>
						<?php else : ?>
							<td class="num">&mdash;</td><td class="num">&mdash;</td>
						<?php endif; ?>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<?php if ( $rooms ) : ?>
		<h2><?php esc_html_e( 'Rooms', 'checkmate-checkin' ); ?></h2>
		<table class="widefat striped chkm-report-table">
			<thead><tr>
				<th><?php esc_html_e( 'Room', 'checkmate-checkin' ); ?></th>
				<th class="num"><?php esc_html_e( 'Check-ins', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Busiest session', 'checkmate-checkin' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $rooms as $room ) : ?>
				<?php $r = $sum['rooms'][ (int) $room->id ] ?? null; ?>
				<tr>
					<td><?php echo esc_html( $room->name ); ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( $r ? $r['check_ins'] : 0 ) ); ?></td>
					<td><?php echo $r ? esc_html( chkm_report_peak_text( $r['peak'], $r['peak_date'], $room->capacity ) ) : '&mdash;'; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<h2 id="chkm-first-time"><?php esc_html_e( 'First-time guests', 'checkmate-checkin' ); ?></h2>
	<?php if ( ! $sum['newcomers'] ) : ?>
		<p><?php esc_html_e( 'Nobody checked in here for the first time in these dates.', 'checkmate-checkin' ); ?></p>
	<?php else : ?>
		<?php
		$titles = $deleted;
		foreach ( $events as $event_id => $event ) {
			$titles[ $event_id ] = $event->title;
		}
		chkm_render_first_time_guests( $ws, $sum['newcomers'], $titles, current_time( 'Y-m-d' ) );
		?>
	<?php endif; ?>

	<?php chkm_render_not_seen_lately( $ws, current_time( 'Y-m-d' ) ); ?>

	<?php $heads = chkm_get_report_headcounts( (int) $ws->id, $range['from'], $range['to'] ); ?>
	<?php if ( $heads ) : ?>
		<h2><?php esc_html_e( 'Headcounts', 'checkmate-checkin' ); ?></h2>
		<p class="description"><?php esc_html_e( 'People counted without names, by area. Check-ins are counted separately.', 'checkmate-checkin' ); ?></p>
		<table class="widefat striped chkm-report-table">
			<thead><tr>
				<th><?php esc_html_e( 'Session', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Activity', 'checkmate-checkin' ); ?></th>
				<th><?php esc_html_e( 'Areas', 'checkmate-checkin' ); ?></th>
				<th class="num"><?php esc_html_e( 'Total', 'checkmate-checkin' ); ?></th>
				<th class="num"><?php esc_html_e( 'Check-ins', 'checkmate-checkin' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $heads as $head ) : ?>
				<?php
				$areas = array();
				foreach ( $head['areas'] as $area => $n ) {
					$areas[] = $area . ' ' . number_format_i18n( $n );
				}
				?>
				<tr>
					<td><?php echo esc_html( chkm_report_date( $head['date'] ) ); ?></td>
					<td><?php echo esc_html( isset( $events[ $head['event_id'] ] ) ? $events[ $head['event_id'] ]->title : ( $deleted[ $head['event_id'] ] ?? '' ) ); ?></td>
					<td><?php echo esc_html( implode( ' · ', $areas ) ); ?></td>
					<td class="num"><strong><?php echo esc_html( number_format_i18n( $head['total'] ) ); ?></strong></td>
					<td class="num"><?php echo esc_html( number_format_i18n( $sum['activities'][ $head['event_id'] ]['by_date'][ $head['date'] ] ?? 0 ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<?php if ( $sum['methods'] ) : ?>
		<h2><?php esc_html_e( 'How people checked in', 'checkmate-checkin' ); ?></h2>
		<ul class="chkm-report-methods">
			<?php arsort( $sum['methods'] ); ?>
			<?php foreach ( $sum['methods'] as $method => $n ) : ?>
				<li><?php echo esc_html( ( $methods[ $method ] ?? $method ) . ': ' . number_format_i18n( $n ) ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Download', 'checkmate-checkin' ); ?></h2>
	<?php if ( chkm_emergency_only( (int) $ws->id ) ) : ?>
		<p><?php esc_html_e( 'Downloads are not available with emergency access.', 'checkmate-checkin' ); ?></p>
	<?php else : ?>
		<p>
			<a class="button" href="<?php echo esc_url( chkm_report_export_url( 'attendance', (int) $ws->id, $range ) ); ?>"><?php esc_html_e( 'Attendance (CSV)', 'checkmate-checkin' ); ?></a>
			<?php if ( $has_reg ) : ?>
				<a class="button" href="<?php echo esc_url( chkm_report_export_url( 'registrations', (int) $ws->id, $range ) ); ?>"><?php esc_html_e( 'Registrations made in these dates (CSV)', 'checkmate-checkin' ); ?></a>
			<?php endif; ?>
		</p>
		<p class="description">
			<?php
			echo esc_html(
				chkm_can( 'see_contacts', $ws->id )
					? __( 'Files include phone and email. Each download is recorded in the Log. Keep the files somewhere safe and delete them when you are done.', 'checkmate-checkin' )
					: __( 'Files leave out phone and email, because your role does not include contact details. Each download is recorded in the Log.', 'checkmate-checkin' )
			);
			?>
		</p>
	<?php endif; ?>
	<?php
}

/**
 * An activity's downloads, on its edit screen: every check-in and every
 * registration it has had.
 *
 * @param object $event Event row.
 */
function chkm_render_event_downloads( $event ) {
	$ws_id = (int) $event->workspace_id;
	if ( ! $ws_id || ! chkm_can( 'view_reports', $ws_id ) || chkm_emergency_only( $ws_id ) ) {
		return;
	}
	$range = chkm_report_range( array(), chkm_site_today() );
	?>
	<p class="chkm-event-downloads">
		<strong><?php esc_html_e( 'Download:', 'checkmate-checkin' ); ?></strong>
		<a href="<?php echo esc_url( chkm_report_export_url( 'attendance', $ws_id, $range, (int) $event->id ) ); ?>"><?php esc_html_e( 'Attendance (CSV)', 'checkmate-checkin' ); ?></a>
		<?php if ( ! empty( $event->registration_enabled ) ) : ?>
			· <a href="<?php echo esc_url( chkm_report_export_url( 'registrations', $ws_id, $range, (int) $event->id ) ); ?>"><?php esc_html_e( 'Registrations (CSV)', 'checkmate-checkin' ); ?></a>
		<?php endif; ?>
		<?php
		$dash_url = chkm_workspaces_admin_url(
			array(
				'action'    => 'edit',
				'workspace' => $ws_id,
				'tab'       => 'dashboard',
			)
		);
		?>
		· <a href="<?php echo esc_url( $dash_url ); ?>"><?php esc_html_e( 'Workspace dashboard', 'checkmate-checkin' ); ?></a>
	</p>
	<?php
}

/**
 * Send rows as a CSV download and stop.
 *
 * @param string $filename File name.
 * @param array  $rows     Rows, header first.
 */
function chkm_send_csv( $filename, array $rows ) {
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
	header( 'X-Content-Type-Options: nosniff' );
	echo "\xEF\xBB\xBF"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- byte order mark.
	foreach ( $rows as $row ) {
		echo chkm_csv_line( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, not HTML; cells are quoted by chkm_csv_line().
	}
	exit;
}

add_action( 'admin_post_chkm_report_export', 'chkm_handle_report_export' );
/** Download attendance or registrations of a workspace, or the overview, as CSV. */
function chkm_handle_report_export() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce checked below, before any data is read.
	$ws_id = isset( $_GET['workspace'] ) ? absint( $_GET['workspace'] ) : 0;
	$kind  = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : '';
	$event = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0;
	// phpcs:enable
	check_admin_referer( 'chkm_report_export_' . $ws_id );
	$range = chkm_requested_report_range();
	$tz    = chkm_site_timezone();
	if ( 'overview' === $kind ) {
		if ( ! is_user_logged_in() ) {
			chkm_forbidden();
		}
		chkm_send_csv( 'checkmate-overview-' . $range['from'] . '-to-' . $range['to'] . '.csv', chkm_overview_csv_rows( chkm_report_overview_lines( $range ) ) );
	}
	$ws = chkm_get_workspace( $ws_id );
	if ( ! $ws || ! in_array( $kind, array( 'attendance', 'registrations' ), true ) || ! chkm_can( 'view_reports', $ws_id ) || chkm_emergency_only( $ws_id ) ) {
		chkm_forbidden();
	}
	$activity = $event ? chkm_get_event( $event ) : null;
	if ( $event && ( ! $activity || (int) $activity->workspace_id !== $ws_id ) ) {
		chkm_forbidden();
	}
	if ( $activity ) {
		$range['from'] = '2000-01-01';
		$range['to']   = chkm_site_today();
	}
	$contacts = chkm_can( 'see_contacts', $ws_id );
	$slug     = sanitize_title( $activity ? $activity->title : $ws->name );
	$covers   = $activity ? $activity->title : $range['from'] . ' – ' . $range['to'];
	if ( 'attendance' === $kind ) {
		$titles = array();
		foreach ( chkm_get_events( array( 'workspace_ids' => array( $ws_id ) ) ) as $e ) {
			$titles[ (int) $e->id ] = $e->title;
		}
		$titles += chkm_deleted_event_titles( $ws_id );
		$rooms = array();
		foreach ( chkm_get_rooms( $ws_id ) as $room ) {
			$rooms[ (int) $room->id ] = $room->name;
		}
		$rows = chkm_attendance_csv_rows(
			chkm_get_report_checkins( $ws_id, $range['from'], $range['to'], $event ),
			array(
				'contacts'   => $contacts,
				'events'     => $titles,
				'rooms'      => $rooms,
				'first_keys' => $activity ? array() : chkm_get_first_time_keys( $ws_id, $range['from'], $range['to'] ),
			),
			$tz
		);
	} else {
		$regs   = chkm_get_report_registrations( $ws_id, $range['from'], $range['to'], $event, $tz );
		$fields = array();
		$seen   = array();
		foreach ( $regs as $reg ) {
			if ( isset( $seen[ (int) $reg->event_id ] ) ) {
				continue;
			}
			$seen[ (int) $reg->event_id ] = true;
			$e                            = chkm_get_event( (int) $reg->event_id );
			foreach ( $e ? chkm_event_form_fields( $e ) : array() as $field ) {
				if ( ! isset( $fields[ $field['key'] ] ) ) {
					$fields[ $field['key'] ] = $field['label'];
				}
			}
		}
		$rows = chkm_registrations_csv_rows( $regs, $fields, $contacts, $tz );
	}
	chkm_log(
		'report_exported',
		$ws_id,
		'workspace',
		$ws_id,
		array(
			'kind'     => $kind,
			'covers'   => $covers,
			'rows'     => count( $rows ) - 1,
			'contacts' => $contacts,
		)
	);
	chkm_send_csv( 'checkmate-' . $kind . '-' . $slug . '-' . ( $activity ? chkm_site_today() : $range['from'] . '-to-' . $range['to'] ) . '.csv', $rows );
}

/**
 * Workspaces the current person sees in the overview: those they oversee
 * and those where they hold view_reports.
 *
 * @return object[]
 */
function chkm_report_overview_workspaces() {
	$ids = array_unique( array_merge( chkm_overseen_workspace_ids(), chkm_workspace_ids_where( 'view_reports' ) ) );
	return $ids ? chkm_get_workspaces( array( 'ids' => $ids ) ) : array();
}

/**
 * Lines of the overview: totals per workspace, no names.
 *
 * @param array $range Output of chkm_report_range().
 * @return array<int, array> By workspace id, each with the workspace row under ws.
 */
function chkm_report_overview_lines( array $range ) {
	$spaces = chkm_report_overview_workspaces();
	$totals = chkm_workspace_report_totals( wp_list_pluck( $spaces, 'id' ), $range['from'], $range['to'], chkm_site_timezone() );
	$orgs   = array();
	$lines  = array();
	foreach ( $spaces as $ws ) {
		$org_id = (int) $ws->organization_id;
		if ( ! isset( $orgs[ $org_id ] ) ) {
			$org             = chkm_get_organization( $org_id );
			$orgs[ $org_id ] = $org ? (string) $org->name : '';
		}
		$lines[ (int) $ws->id ] = array_merge(
			$totals[ (int) $ws->id ],
			array(
				'ws'           => $ws,
				'name'         => (string) $ws->name,
				'organization' => $orgs[ $org_id ],
				'type'         => chkm_workspace_type_label( $ws->ws_type ),
				'status'       => chkm_workspace_status_label( $ws->status ),
			)
		);
	}
	return $lines;
}

/** CheckMate → Reports: totals per workspace for a date range. */
function chkm_render_reports_page() {
	$range = chkm_requested_report_range();
	$lines = chkm_report_overview_lines( $range );
	$orgs  = chkm_organizations_enabled();
	$sum   = array(
		'activities' => 0,
		'sessions'   => 0,
		'check_ins'  => 0,
		'people'     => 0,
		'first_time' => 0,
		'registered' => 0,
	);
	foreach ( $lines as $line ) {
		foreach ( array_keys( $sum ) as $key ) {
			$sum[ $key ] += $line[ $key ];
		}
	}
	?>
	<div class="wrap">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Reports', 'checkmate-checkin' ); ?></h1>
		<?php if ( $lines ) : ?>
			<a class="page-title-action" href="<?php echo esc_url( chkm_report_export_url( 'overview', 0, $range ) ); ?>"><?php esc_html_e( 'Download CSV', 'checkmate-checkin' ); ?></a>
		<?php endif; ?>
		<hr class="wp-header-end">
		<p class="description"><?php esc_html_e( 'Totals for each workspace you oversee or report on. Only numbers are shown here, never names. A workspace\'s own Dashboard, with names, is open to the people in it whose role includes reports.', 'checkmate-checkin' ); ?></p>
		<?php chkm_render_report_range_form( array( 'page' => 'chkm-reports' ), $range ); ?>
		<?php if ( ! $lines ) : ?>
			<p><?php esc_html_e( 'You do not oversee or report on any workspace.', 'checkmate-checkin' ); ?></p>
		<?php else : ?>
			<table class="widefat striped chkm-report-table">
				<thead><tr>
					<th><?php esc_html_e( 'Workspace', 'checkmate-checkin' ); ?></th>
					<?php if ( $orgs ) : ?>
						<th><?php esc_html_e( 'Organization', 'checkmate-checkin' ); ?></th>
					<?php endif; ?>
					<th><?php esc_html_e( 'Status', 'checkmate-checkin' ); ?></th>
					<th class="num"><?php esc_html_e( 'Activities', 'checkmate-checkin' ); ?></th>
					<th class="num"><?php esc_html_e( 'Sessions', 'checkmate-checkin' ); ?></th>
					<th class="num"><?php esc_html_e( 'Check-ins', 'checkmate-checkin' ); ?></th>
					<th class="num"><?php esc_html_e( 'People', 'checkmate-checkin' ); ?></th>
					<th class="num"><?php esc_html_e( 'First-time', 'checkmate-checkin' ); ?></th>
					<th class="num"><?php esc_html_e( 'Registered', 'checkmate-checkin' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $lines as $id => $line ) : ?>
					<tr>
						<td>
							<?php if ( chkm_can( 'view_reports', $id ) ) : ?>
								<?php
								$dash = chkm_workspaces_admin_url(
									array(
										'action'    => 'edit',
										'workspace' => $id,
										'tab'       => 'dashboard',
										'range'     => $range['range'],
										'from'      => $range['from'],
										'to'        => $range['to'],
									)
								);
								?>
								<a href="<?php echo esc_url( $dash ); ?>"><?php chkm_render_workspace_badge( $line['ws'] ); ?></a>
							<?php else : ?>
								<?php chkm_render_workspace_badge( $line['ws'] ); ?>
							<?php endif; ?>
						</td>
						<?php if ( $orgs ) : ?>
							<td><?php echo esc_html( $line['organization'] ); ?></td>
						<?php endif; ?>
						<td><?php echo esc_html( $line['status'] ); ?></td>
						<?php foreach ( array( 'activities', 'sessions', 'check_ins', 'people', 'first_time', 'registered' ) as $key ) : ?>
							<td class="num"><?php echo esc_html( number_format_i18n( $line[ $key ] ) ); ?></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
				<tfoot><tr>
					<th><?php esc_html_e( 'All', 'checkmate-checkin' ); ?></th>
					<?php if ( $orgs ) : ?>
						<th></th>
					<?php endif; ?>
					<th></th>
					<?php foreach ( $sum as $n ) : ?>
						<th class="num"><?php echo esc_html( number_format_i18n( $n ) ); ?></th>
					<?php endforeach; ?>
				</tr></tfoot>
			</table>
			<p class="description"><?php esc_html_e( 'People are counted once in each workspace, so the All line can count someone more than once if they came to several workspaces.', 'checkmate-checkin' ); ?></p>
		<?php endif; ?>
	</div>
	<?php
}
