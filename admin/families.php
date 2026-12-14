<?php
/**
 * A workspace's Families tab: every household tied to the workspace (signed
 * up, registered, checked in, imported, or a parent holds a role there), with
 * its parents, children, contact details and last check-in, a search, a CSV
 * download and a Message button. In wp-admin and in the app.
 *
 * Seen by people with "View reports" in the workspace. Contact details need
 * "See contact details", and alerts "See medical, allergy and custody notes".
 * Unlike the People directory it is read only and covers one workspace.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the current user may see a workspace's Families tab.
 *
 * @param int $workspace_id Workspace id.
 * @return bool
 */
function chkm_may_see_families( $workspace_id ) {
	return chkm_can( 'view_reports', (int) $workspace_id );
}

/**
 * A household's parents: the owner account and co-parents, by name.
 *
 * @param object   $household Household row.
 * @param object[] $adults    Its authorized adults.
 * @return string[]
 */
function chkm_household_parent_names( $household, array $adults ) {
	$names = array();
	$owner = $household->owner_user_id ? get_userdata( (int) $household->owner_user_id ) : false;
	if ( $owner ) {
		$names[] = $owner->display_name;
	}
	foreach ( $adults as $adult ) {
		if ( ! empty( $adult->co_parent ) && empty( $adult->blocked ) && '' !== $adult->name && ! in_array( $adult->name, $names, true ) ) {
			$names[] = $adult->name;
		}
	}
	return $names;
}

/**
 * One child or adult of a household, with age or grade: "Leo (6)", "Mia (Grade 2)".
 *
 * @param object $member Member row.
 * @return string
 */
function chkm_family_member_label( $member ) {
	$name = trim( $member->first_name . ' ' . $member->last_name );
	if ( 'child' !== $member->member_type ) {
		return $name;
	}
	if ( ! empty( $member->birthdate ) ) {
		$months = chkm_age_in_months( $member->birthdate, chkm_site_today() );
		if ( null !== $months && $months >= 0 ) {
			return sprintf( '%s (%d)', $name, intdiv( (int) $months, 12 ) );
		}
	}
	if ( null !== $member->grade && '' !== $member->grade ) {
		$grades = chkm_grades();
		if ( isset( $grades[ (int) $member->grade ] ) ) {
			return sprintf( '%s (%s)', $name, $grades[ (int) $member->grade ] );
		}
	}
	return $name;
}

/**
 * The Families tab.
 *
 * @param object $ws Workspace row.
 */
function chkm_render_workspace_families_tab( $ws ) {
	$ws_id = (int) $ws->id;
	if ( ! chkm_may_see_families( $ws_id ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only search and paging.
	$query = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$per      = 50;
	$found    = chkm_workspace_households( $ws_id, $query, $per, ( $paged - 1 ) * $per );
	$pages    = max( 1, (int) ceil( $found['total'] / $per ) );
	$contacts = chkm_can( 'see_contacts', $ws_id );
	$medical  = chkm_can( 'see_medical', $ws_id );
	$base     = array(
		'action'    => 'edit',
		'workspace' => $ws_id,
		'tab'       => 'families',
	);
	$in_app   = chkm_manage_in_app();
	chkm_hint( __( 'Every family tied to this workspace: they signed up or checked in at one of its activities, registered, were imported, or a parent has a role here.', 'checkmate-checkin' ) );
	?>
	<form method="get" class="chkm-filters" action="<?php echo esc_url( $in_app ? chkm_app_url() : admin_url( 'admin.php' ) ); ?>">
		<?php
		$hidden = $in_app ? array_merge( array( 's' => 'workspaces' ), $base ) : array_merge( array( 'page' => 'chkm-workspaces' ), $base );
		foreach ( $hidden as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		?>
		<label><span><?php esc_html_e( 'Search', 'checkmate-checkin' ); ?></span><input type="search" name="q" value="<?php echo esc_attr( $query ); ?>" placeholder="<?php echo esc_attr( $contacts ? __( 'Name, person, code, email, phone', 'checkmate-checkin' ) : __( 'Name, person, code', 'checkmate-checkin' ) ); ?>"></label>
		<button type="submit" class="button"><?php esc_html_e( 'Search', 'checkmate-checkin' ); ?></button>
		<?php if ( '' !== $query ) : ?>
			<a href="<?php echo esc_url( chkm_workspaces_admin_url( $base ) ); ?>"><?php esc_html_e( 'Clear', 'checkmate-checkin' ); ?></a>
		<?php endif; ?>
	</form>
	<p>
		<?php
		/* translators: %d: families */
		echo esc_html( sprintf( _n( '%d family', '%d families', $found['total'], 'checkmate-checkin' ), $found['total'] ) );
		if ( $found['total'] && ! chkm_emergency_only( $ws_id ) ) {
			$csv = wp_nonce_url(
				add_query_arg(
					array_filter(
						array(
							'action'    => 'chkm_families_export',
							'workspace' => $ws_id,
							'q'         => $query,
						)
					),
					admin_url( 'admin-post.php' )
				),
				'chkm_families_export_' . $ws_id
			);
			echo ' · <a href="' . esc_url( $csv ) . '">' . esc_html__( 'Download CSV', 'checkmate-checkin' ) . '</a>';
		}
		?>
	</p>
	<?php if ( ! $found['rows'] ) : ?>
		<p><?php echo '' !== $query ? esc_html__( 'No families match.', 'checkmate-checkin' ) : esc_html__( 'No families yet. Families show here once they sign up or check in at one of this workspace\'s activities, register, or are imported.', 'checkmate-checkin' ); ?></p>
		<?php
		return;
	endif;
	?>
	<table class="widefat striped chkm-narrow-table chkm-families">
		<thead><tr>
			<th><?php esc_html_e( 'Family', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Parents', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Children', 'checkmate-checkin' ); ?></th>
			<?php if ( $contacts ) : ?>
				<th><?php esc_html_e( 'Contact', 'checkmate-checkin' ); ?></th>
			<?php endif; ?>
			<th><?php esc_html_e( 'Last check-in', 'checkmate-checkin' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $found['rows'] as $row ) : ?>
			<?php
			$adults   = chkm_get_authorized_adults( (int) $row->id );
			$members  = chkm_get_household_members( (int) $row->id );
			$parents  = chkm_household_parent_names( $row, $adults );
			$children = array();
			$grown    = array();
			$alerts   = array();
			foreach ( $members as $member ) {
				if ( 'child' === $member->member_type ) {
					$children[] = chkm_family_member_label( $member );
				} else {
					$grown[] = chkm_family_member_label( $member );
				}
				if ( $medical && '' !== (string) $member->alerts ) {
					$alerts[] = $member->first_name . ': ' . $member->alerts;
				}
			}
			if ( ! $parents ) {
				$parents = $grown;
			}
			$pickups = array();
			foreach ( $adults as $adult ) {
				if ( empty( $adult->co_parent ) && empty( $adult->blocked ) && '' !== $adult->name ) {
					$pickups[] = $adult->name . ( '' !== $adult->relationship ? ' (' . $adult->relationship . ')' : '' );
				}
			}
			?>
			<tr>
				<td>
					<strong><?php echo esc_html( '' !== $row->household_name ? $row->household_name : __( '(no name)', 'checkmate-checkin' ) ); ?></strong>
					<?php if ( $row->owner_user_id ) : ?>
						<br><span class="description"><?php esc_html_e( 'Has an account', 'checkmate-checkin' ); ?></span>
					<?php endif; ?>
					<?php chkm_render_message_button( $ws_id, array( 'household_id' => (int) $row->id ) ); ?>
				</td>
				<td><?php echo $parents ? esc_html( implode( ', ', $parents ) ) : '&mdash;'; ?>
					<?php if ( $pickups ) : ?>
						<br><span class="description">
						<?php
						/* translators: %s: list of names */
						echo esc_html( sprintf( __( 'Also picks up: %s', 'checkmate-checkin' ), implode( ', ', $pickups ) ) );
						?>
						</span>
					<?php endif; ?>
				</td>
				<td><?php echo $children ? esc_html( implode( ', ', $children ) ) : '&mdash;'; ?>
					<?php if ( $alerts ) : ?>
						<br><span class="chkm-import-alert"><?php echo esc_html( implode( '; ', $alerts ) ); ?></span>
					<?php endif; ?>
				</td>
				<?php if ( $contacts ) : ?>
					<td><?php echo esc_html( implode( ' · ', array_filter( array( $row->email, $row->phone ) ) ) ); ?></td>
				<?php endif; ?>
				<td><?php echo $row->last_checkin ? esc_html( wp_date( get_option( 'date_format' ), strtotime( $row->last_checkin . ' UTC' ) ) ) : esc_html__( 'Not yet', 'checkmate-checkin' ); ?></td>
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
						'base'    => add_query_arg( 'paged', '%#%', chkm_workspaces_admin_url( array_merge( $base, array_filter( array( 'q' => $query ) ) ) ) ),
						'format'  => '',
						'current' => $paged,
						'total'   => $pages,
					)
				)
			);
			?>
		</p>
	<?php endif; ?>
	<?php
}

/**
 * CSV rows for a workspace's families: one family per row.
 *
 * @param int    $workspace_id Workspace id.
 * @param string $query        Search.
 * @param bool   $contacts     Include email and phone.
 * @param bool   $medical      Include alerts.
 * @return array[]
 */
function chkm_families_csv_rows( $workspace_id, $query, $contacts, $medical ) {
	$head = array( __( 'Family', 'checkmate-checkin' ), __( 'Family code', 'checkmate-checkin' ), __( 'Parents', 'checkmate-checkin' ), __( 'Children', 'checkmate-checkin' ), __( 'Also picks up', 'checkmate-checkin' ) );
	if ( $contacts ) {
		array_push( $head, __( 'Email', 'checkmate-checkin' ), __( 'Phone', 'checkmate-checkin' ) );
	}
	if ( $medical ) {
		$head[] = __( 'Alerts', 'checkmate-checkin' );
	}
	$head[] = __( 'Last check-in', 'checkmate-checkin' );
	$rows   = array( $head );
	$found  = chkm_workspace_households( $workspace_id, $query, 100000, 0 );
	foreach ( $found['rows'] as $household ) {
		$adults   = chkm_get_authorized_adults( (int) $household->id );
		$parents  = chkm_household_parent_names( $household, $adults );
		$children = array();
		$grown    = array();
		$alerts   = array();
		foreach ( chkm_get_household_members( (int) $household->id ) as $member ) {
			if ( 'child' === $member->member_type ) {
				$children[] = chkm_family_member_label( $member );
			} else {
				$grown[] = chkm_family_member_label( $member );
			}
			if ( '' !== (string) $member->alerts ) {
				$alerts[] = $member->first_name . ': ' . $member->alerts;
			}
		}
		$pickups = array();
		foreach ( $adults as $adult ) {
			if ( empty( $adult->co_parent ) && empty( $adult->blocked ) && '' !== $adult->name ) {
				$pickups[] = $adult->name;
			}
		}
		$line = array( $household->household_name, $household->household_code, implode( '; ', $parents ? $parents : $grown ), implode( '; ', $children ), implode( '; ', $pickups ) );
		if ( $contacts ) {
			array_push( $line, $household->email, $household->phone );
		}
		if ( $medical ) {
			$line[] = implode( '; ', $alerts );
		}
		$line[] = $household->last_checkin ? wp_date( 'Y-m-d', strtotime( $household->last_checkin . ' UTC' ) ) : '';
		$rows[] = $line;
	}
	return $rows;
}

add_action( 'admin_post_chkm_families_export', 'chkm_handle_families_export' );
/** Download a workspace's families as CSV. */
function chkm_handle_families_export() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce checked below, before any data is read.
	$ws_id = isset( $_GET['workspace'] ) ? absint( $_GET['workspace'] ) : 0;
	$query = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	// phpcs:enable
	check_admin_referer( 'chkm_families_export_' . $ws_id );
	$ws = chkm_get_workspace( $ws_id );
	if ( ! $ws || ! chkm_may_see_families( $ws_id ) || chkm_emergency_only( $ws_id ) ) {
		chkm_forbidden();
	}
	$rows = chkm_families_csv_rows( $ws_id, $query, chkm_can( 'see_contacts', $ws_id ), chkm_can( 'see_medical', $ws_id ) );
	chkm_log( 'families_exported', $ws_id, 'workspace', $ws_id, array( 'rows' => count( $rows ) - 1 ) );
	chkm_send_csv( 'checkmate-families-' . sanitize_title( $ws->name ) . '-' . wp_date( 'Y-m-d' ) . '.csv', $rows );
}
