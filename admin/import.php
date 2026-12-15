<?php
/**
 * A workspace's Import tab (wp-admin and the app's Workspaces screen): upload
 * a CSV of families, check which column is which, preview, import. The
 * parsing, matching and import itself are in includes/import.php.
 *
 * Between the upload and the import the file's rows wait in a transient that
 * belongs to the person and the workspace, for an hour at most; importing or
 * cancelling deletes it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Transient name of an upload waiting to be imported.
 *
 * @param int    $workspace_id Workspace id.
 * @param string $kind         file (the rows) or done (the last result).
 * @return string
 */
function chkm_import_transient( $workspace_id, $kind = 'file' ) {
	return 'chkm_import_' . $kind . '_' . get_current_user_id() . '_' . absint( $workspace_id );
}

/**
 * Whether the person may import families into a workspace.
 *
 * @param object $ws Workspace row.
 * @return bool
 */
function chkm_may_import_families( $ws ) {
	return $ws && chkm_can( 'edit_workspace', (int) $ws->id ) && ! chkm_emergency_only( (int) $ws->id );
}

/**
 * The mapping posted from the form: field => column index, for the fields
 * given a column.
 *
 * @param array $posted  map[field] => column index or ''.
 * @param int   $columns Number of columns in the file.
 * @return array<string, int>
 */
function chkm_import_posted_mapping( $posted, $columns ) {
	$map = array();
	foreach ( array_keys( chkm_import_fields() ) as $field ) {
		$value = is_array( $posted ) && isset( $posted[ $field ] ) ? (string) $posted[ $field ] : '';
		if ( '' !== $value && ctype_digit( $value ) && (int) $value < $columns ) {
			$map[ $field ] = (int) $value;
		}
	}
	return $map;
}

/**
 * Handle the Import tab's forms (called from chkm_handle_workspace()).
 *
 * @param string $op   import_upload, import_preview, import_run or import_cancel.
 * @param object $ws   Workspace row.
 * @param array  $post Unslashed $_POST.
 */
function chkm_handle_import_op( $op, $ws, array $post ) {
	if ( ! chkm_may_import_families( $ws ) ) {
		chkm_forbidden();
	}
	$id  = (int) $ws->id;
	$key = chkm_import_transient( $id );
	if ( 'import_cancel' === $op ) {
		delete_transient( $key );
		chkm_workspace_redirect( $id, 'import', 'import_cancelled' );
	}
	if ( 'import_upload' === $op ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- chkm_handle_workspace() checked the nonce.
		$file = isset( $_FILES['csv'] ) && is_array( $_FILES['csv'] ) ? $_FILES['csv'] : null;
		if ( ! $file || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			chkm_workspace_redirect( $id, 'import', 'import_no_file' );
		}
		if ( (int) $file['size'] > CHKM_IMPORT_MAX_BYTES ) {
			chkm_workspace_redirect( $id, 'import', 'import_too_big' );
		}
		$name = sanitize_file_name( (string) $file['name'] );
		if ( ! preg_match( '/\.(csv|txt|tsv)$/i', $name ) ) {
			chkm_workspace_redirect( $id, 'import', 'import_not_csv' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading the uploaded temporary file.
		$parsed = chkm_import_parse_csv( (string) file_get_contents( (string) $file['tmp_name'] ) );
		if ( '' !== $parsed['error'] ) {
			chkm_workspace_redirect( $id, 'import', 'too_many_rows' === $parsed['error'] ? 'import_too_many' : 'import_empty' );
		}
		set_transient(
			$key,
			array(
				'name'    => $name,
				'headers' => $parsed['headers'],
				'rows'    => $parsed['rows'],
				'map'     => chkm_import_guess_mapping( $parsed['headers'] ),
			),
			HOUR_IN_SECONDS
		);
		delete_transient( chkm_import_transient( $id, 'done' ) );
		chkm_workspace_redirect( $id, 'import', '' );
	}
	$upload = get_transient( $key );
	if ( ! is_array( $upload ) ) {
		chkm_workspace_redirect( $id, 'import', 'import_expired' );
	}
	$upload['map'] = chkm_import_posted_mapping( $post['map'] ?? array(), count( $upload['headers'] ) );
	if ( 'import_preview' === $op ) {
		set_transient( $key, $upload, HOUR_IN_SECONDS );
		chkm_workspace_redirect( $id, 'import', '' );
	}
	if ( 'import_run' === $op ) {
		if ( ! isset( $upload['map']['first_name'] ) && ! isset( $upload['map']['full_name'] ) ) {
			set_transient( $key, $upload, HOUR_IN_SECONDS );
			chkm_workspace_redirect( $id, 'import', 'import_need_name' );
		}
		$plan  = chkm_import_plan( $upload['rows'], $upload['headers'], $upload['map'], chkm_site_today() );
		$stats = chkm_import_run( $plan, $id );
		delete_transient( $key );
		set_transient( chkm_import_transient( $id, 'done' ), array_merge( $stats, array( 'skipped' => count( $plan['skipped'] ) ) ), HOUR_IN_SECONDS );
		chkm_workspace_redirect( $id, 'import', '' );
	}
	chkm_workspace_redirect( $id, 'import', 'error' );
}

/**
 * Messages for the Import tab's notice flags.
 *
 * @return array<string, array{0: string, 1: string}>
 */
function chkm_import_notices() {
	return array(
		'import_no_file'   => array( 'error', __( 'Choose a CSV file first.', 'checkmate-checkin' ) ),
		/* translators: %s: size such as 2 MB */
		'import_too_big'   => array( 'error', sprintf( __( 'That file is larger than %s. Split it into smaller files and import each one.', 'checkmate-checkin' ), size_format( CHKM_IMPORT_MAX_BYTES ) ) ),
		'import_not_csv'   => array( 'error', __( 'That is not a CSV file. In your spreadsheet or old system, export or "Save as" CSV, then upload that.', 'checkmate-checkin' ) ),
		'import_empty'     => array( 'error', __( 'That file has no rows below its header row.', 'checkmate-checkin' ) ),
		/* translators: %d: most rows */
		'import_too_many'  => array( 'error', sprintf( __( 'That file has more than %d rows. Split it into smaller files and import each one.', 'checkmate-checkin' ), CHKM_IMPORT_MAX_ROWS ) ),
		'import_expired'   => array( 'error', __( 'The uploaded file is no longer here (uploads are kept for an hour). Upload it again.', 'checkmate-checkin' ) ),
		'import_need_name' => array( 'error', __( 'Choose the column with first names (or full names) before importing.', 'checkmate-checkin' ) ),
		'import_cancelled' => array( 'success', __( 'Import cancelled. The uploaded file was deleted.', 'checkmate-checkin' ) ),
	);
}

/**
 * The Import tab.
 *
 * @param object $ws Workspace row.
 */
function chkm_render_workspace_import_tab( $ws ) {
	$id     = (int) $ws->id;
	$upload = get_transient( chkm_import_transient( $id ) );
	$done   = get_transient( chkm_import_transient( $id, 'done' ) );
	if ( is_array( $upload ) ) {
		chkm_render_import_preview( $ws, $upload );
		return;
	}
	?>
	<div class="chkm-import">
		<?php if ( is_array( $done ) ) : ?>
			<div class="notice notice-success inline chkm-import-done">
				<p><strong><?php esc_html_e( 'Import finished.', 'checkmate-checkin' ); ?></strong></p>
				<ul>
					<?php /* translators: %d: number of households */ ?>
					<li><?php echo esc_html( sprintf( _n( '%d new household', '%d new households', (int) $done['created'], 'checkmate-checkin' ), (int) $done['created'] ) ); ?></li>
					<?php /* translators: %d: number of households */ ?>
					<li><?php echo esc_html( sprintf( _n( '%d household that was already here got new details', '%d households that were already here got new details', (int) $done['updated'], 'checkmate-checkin' ), (int) $done['updated'] ) ); ?></li>
					<?php /* translators: %d: number of people */ ?>
					<li><?php echo esc_html( sprintf( _n( '%d person added', '%d people added', (int) $done['people'], 'checkmate-checkin' ), (int) $done['people'] ) ); ?></li>
					<?php /* translators: %d: number of people */ ?>
					<li><?php echo esc_html( sprintf( _n( '%d authorized pickup added', '%d authorized pickups added', (int) $done['pickups'], 'checkmate-checkin' ), (int) $done['pickups'] ) ); ?></li>
					<?php if ( ! empty( $done['linked'] ) ) : ?>
						<?php /* translators: %d: number of households */ ?>
						<li><?php echo esc_html( sprintf( _n( '%d household linked to the account that uses its email', '%d households linked to the accounts that use their email', (int) $done['linked'], 'checkmate-checkin' ), (int) $done['linked'] ) ); ?></li>
					<?php endif; ?>
					<?php if ( ! empty( $done['skipped'] ) ) : ?>
						<?php /* translators: %d: number of rows */ ?>
						<li><?php echo esc_html( sprintf( _n( '%d row skipped (no name)', '%d rows skipped (no name)', (int) $done['skipped'], 'checkmate-checkin' ), (int) $done['skipped'] ) ); ?></li>
					<?php endif; ?>
				</ul>
				<p><?php esc_html_e( 'Families who sign up with the email in their household get it as theirs, with their children already listed.', 'checkmate-checkin' ); ?></p>
			</div>
		<?php endif; ?>
		<h2><?php esc_html_e( 'Import families from a spreadsheet', 'checkmate-checkin' ); ?></h2>
		<p><?php esc_html_e( 'Moving from another check-in system? Upload a CSV file with one person per row. CheckMate puts people in households, finds families that are already here by email or phone, and shows you everything before anything is saved.', 'checkmate-checkin' ); ?></p>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-import-upload">
			<?php chkm_workspace_form_fields( 'import_upload', $id ); ?>
			<p>
				<label for="chkm-import-file"><strong><?php esc_html_e( 'CSV file', 'checkmate-checkin' ); ?></strong></label><br>
				<input type="file" id="chkm-import-file" name="csv" accept=".csv,.txt,.tsv,text/csv" required>
			</p>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Upload and preview', 'checkmate-checkin' ); ?></button></p>
		</form>
		<h3><?php esc_html_e( 'Where to get the file', 'checkmate-checkin' ); ?></h3>
		<ul class="chkm-import-sources">
			<li><strong>KidCheck:</strong> <?php esc_html_e( 'Reports, then Database Export. Choose a date range that covers everyone.', 'checkmate-checkin' ); ?></li>
			<li><strong>Planning Center:</strong> <?php esc_html_e( 'People, then the gear menu, then Export. Include Household ID, Household Name, Child, Birthdate, Grade, Medical Notes, email and mobile phone.', 'checkmate-checkin' ); ?></li>
			<li><strong><?php esc_html_e( 'Another CheckMate site:', 'checkmate-checkin' ); ?></strong> <?php esc_html_e( 'People, then Export CSV.', 'checkmate-checkin' ); ?></li>
			<li><strong><?php esc_html_e( 'Your own spreadsheet:', 'checkmate-checkin' ); ?></strong> <?php esc_html_e( 'One row per person, with a header row. Useful columns: First name, Last name, Family ID or Household name, Child (yes or no), Date of birth, Grade, Email, Phone, Allergies, Notes, Authorized pickups (separated by semicolons). Save it as CSV.', 'checkmate-checkin' ); ?></li>
		</ul>
		<p class="description"><?php esc_html_e( 'The file is kept on this site for an hour at most while you check it, and deleted when you import or cancel.', 'checkmate-checkin' ); ?></p>
		<?php chkm_render_sync_section( $ws ); ?>
	</div>
	<?php
}

/**
 * Step two: which column is which, and what will be imported.
 *
 * @param object $ws     Workspace row.
 * @param array  $upload The waiting upload.
 */
function chkm_render_import_preview( $ws, array $upload ) {
	$id      = (int) $ws->id;
	$headers = (array) $upload['headers'];
	$map     = (array) $upload['map'];
	$sample  = (array) ( $upload['rows'][0] ?? array() );
	$named   = isset( $map['first_name'] ) || isset( $map['full_name'] );
	$plan    = $named ? chkm_import_plan( $upload['rows'], $headers, $map, chkm_site_today() ) : array(
		'families' => array(),
		'skipped'  => array(),
	);
	$totals  = chkm_import_totals( $plan );
	$matched = 0;
	$shown   = 25;
	$found   = array();
	foreach ( $plan['families'] as $i => $family ) {
		$home = chkm_import_match_household( $family, get_current_user_id() );
		if ( $home ) {
			++$matched;
			if ( $i < $shown ) {
				$found[ $i ] = $home;
			}
		}
	}
	$grades = chkm_grades();
	?>
	<div class="chkm-import">
		<h2>
			<?php
			/* translators: %s: file name */
			echo esc_html( sprintf( __( 'Check the columns in %s', 'checkmate-checkin' ), $upload['name'] ) );
			?>
		</h2>
		<p><?php esc_html_e( 'CheckMate guessed what each column holds from its header. Fix any that are wrong, then update the preview.', 'checkmate-checkin' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php chkm_workspace_form_fields( 'import_preview', $id ); ?>
			<div class="chkm-import-map">
				<?php foreach ( chkm_import_fields() as $field => $label ) : ?>
					<p>
						<label for="chkm-map-<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label>
						<select id="chkm-map-<?php echo esc_attr( $field ); ?>" name="map[<?php echo esc_attr( $field ); ?>]">
							<option value=""><?php esc_html_e( '(not in this file)', 'checkmate-checkin' ); ?></option>
							<?php foreach ( $headers as $col => $header ) : ?>
								<?php $example = (string) ( $sample[ $col ] ?? '' ); ?>
								<option value="<?php echo esc_attr( (string) $col ); ?>" <?php selected( isset( $map[ $field ] ) && $map[ $field ] === (int) $col ); ?>>
									<?php echo esc_html( ( '' !== $header ? $header : '#' . ( $col + 1 ) ) . ( '' !== $example ? ' (' . mb_strimwidth( $example, 0, 24, '…' ) . ')' : '' ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</p>
				<?php endforeach; ?>
			</div>
			<p><button type="submit" class="button"><?php esc_html_e( 'Update preview', 'checkmate-checkin' ); ?></button></p>

			<h2><?php esc_html_e( 'Preview', 'checkmate-checkin' ); ?></h2>
			<?php if ( ! $named ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'Choose the column with first names (or full names) to see the preview.', 'checkmate-checkin' ); ?></p></div>
			<?php else : ?>
				<p class="chkm-import-totals">
					<?php
					echo esc_html(
						implode(
							' · ',
							array(
								/* translators: %d: number of households */
								sprintf( _n( '%d household', '%d households', $totals['families'], 'checkmate-checkin' ), $totals['families'] ),
								/* translators: %d: number of children */
								sprintf( _n( '%d child', '%d children', $totals['children'], 'checkmate-checkin' ), $totals['children'] ),
								/* translators: %d: number of adults */
								sprintf( _n( '%d adult', '%d adults', $totals['adults'], 'checkmate-checkin' ), $totals['adults'] ),
								/* translators: %d: number of pickups */
								sprintf( _n( '%d authorized pickup', '%d authorized pickups', $totals['pickups'], 'checkmate-checkin' ), $totals['pickups'] ),
							)
						)
					);
					?>
				</p>
				<?php if ( $matched ) : ?>
					<p>
						<?php
						/* translators: %d: number of households */
						echo esc_html( sprintf( _n( '%d household is already here (same email or phone). Only the people and details it lacks are added; nothing it has is changed.', '%d households are already here (same email or phone). Only the people and details they lack are added; nothing they have is changed.', $matched, 'checkmate-checkin' ), $matched ) );
						?>
					</p>
				<?php endif; ?>
				<?php if ( $plan['skipped'] ) : ?>
					<div class="notice notice-warning inline"><p>
						<?php
						$lines = array_map(
							function ( $skip ) {
								return (int) $skip['row'];
							},
							array_slice( $plan['skipped'], 0, 20 )
						);
						/* translators: 1: number of rows, 2: row numbers */
						echo esc_html( sprintf( _n( '%1$d row has no name and will be skipped: row %2$s.', '%1$d rows have no name and will be skipped: rows %2$s.', count( $plan['skipped'] ), 'checkmate-checkin' ), count( $plan['skipped'] ), implode( ', ', $lines ) . ( count( $plan['skipped'] ) > 20 ? ', …' : '' ) ) );
						?>
					</p></div>
				<?php endif; ?>
				<ul class="chkm-import-families">
					<?php foreach ( array_slice( $plan['families'], 0, $shown ) as $i => $family ) : ?>
						<li>
							<p class="chkm-import-family">
								<strong><?php echo esc_html( isset( $found[ $i ] ) ? $found[ $i ]->household_name : $family['name'] ); ?></strong>
								<?php if ( isset( $found[ $i ] ) ) : ?>
									<span class="chkm-import-tag"><?php esc_html_e( 'Already here', 'checkmate-checkin' ); ?></span>
								<?php else : ?>
									<span class="chkm-import-tag chkm-import-new"><?php esc_html_e( 'New', 'checkmate-checkin' ); ?></span>
								<?php endif; ?>
								<br><small><?php echo esc_html( implode( ' · ', array_filter( array( $family['email'], $family['phone'] ) ) ) ); ?></small>
							</p>
							<ul>
								<?php foreach ( $family['people'] as $person ) : ?>
									<li>
										<?php
										$bits = array( 'child' === $person['member_type'] ? __( 'Child', 'checkmate-checkin' ) : __( 'Adult', 'checkmate-checkin' ) );
										if ( null !== $person['birthdate'] ) {
											$bits[] = $person['birthdate'];
										}
										if ( null !== $person['grade'] ) {
											$bits[] = $grades[ $person['grade'] ] ?? '';
										}
										echo esc_html( trim( $person['first_name'] . ' ' . $person['last_name'] ) . ' (' . implode( ', ', array_filter( $bits ) ) . ')' );
										?>
										<?php if ( '' !== $person['alerts'] ) : ?>
											<span class="chkm-import-alert"><?php echo esc_html( $person['alerts'] ); ?></span>
										<?php endif; ?>
									</li>
								<?php endforeach; ?>
								<?php if ( $family['pickups'] ) : ?>
									<li class="chkm-import-pickups">
										<?php
										/* translators: %s: names */
										echo esc_html( sprintf( __( 'Pickups: %s', 'checkmate-checkin' ), implode( ', ', wp_list_pluck( $family['pickups'], 'name' ) ) ) );
										?>
									</li>
								<?php endif; ?>
							</ul>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php if ( count( $plan['families'] ) > $shown ) : ?>
					<p class="description">
						<?php
						/* translators: %d: number of households not shown */
						echo esc_html( sprintf( _n( 'and %d more household.', 'and %d more households.', count( $plan['families'] ) - $shown, 'checkmate-checkin' ), count( $plan['families'] ) - $shown ) );
						?>
					</p>
				<?php endif; ?>
				<p class="chkm-import-actions">
					<button type="submit" class="button button-primary" name="op" value="import_run">
						<?php
						/* translators: %d: number of households */
						echo esc_html( sprintf( _n( 'Import %d household', 'Import %d households', $totals['families'], 'checkmate-checkin' ), $totals['families'] ) );
						?>
					</button>
				</p>
			<?php endif; ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php chkm_workspace_form_fields( 'import_cancel', $id ); ?>
			<p><button type="submit" class="button-link chkm-import-cancel"><?php esc_html_e( 'Cancel and delete the uploaded file', 'checkmate-checkin' ); ?></button></p>
		</form>
	</div>
	<?php
}
