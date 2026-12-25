<?php
/**
 * Privacy: WordPress's Export and Erase Personal Data tools, suggested
 * privacy policy text, and optional clean-up of old records.
 *
 * - Tools → Export Personal Data finds everything CheckMate holds for an
 *   email address: the account's phone and choices, households they keep and
 *   their people, pickup lists that name them, registrations, attendance,
 *   permission slips, volunteer shifts, urgent messages to their family and
 *   the change log of what they did.
 * - Tools → Erase Personal Data removes it. A household they keep alone is
 *   deleted with its people and photos; one they share with another parent
 *   stays with that parent. Attendance, slips and registrations keep their
 *   counts with names, signatures, phone numbers and codes removed. Rows that
 *   say someone must NOT pick a child up, and the change log, are kept for
 *   the children's safety and accountability, and the tool says so.
 * - Settings → "Keep old records" removes names from old attendance and
 *   deletes old slips, urgent messages and change log entries. Every choice
 *   is "Forever" until an admin changes it, so nothing is deleted unexpectedly.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Attendance rows exported per page of the exporter. */
define( 'CHKM_PRIVACY_PAGE', 500 );

/** Rows changed per batch by the daily clean-up. */
define( 'CHKM_RETENTION_BATCH', 1000 );

/** Text that replaces an erased name. */
function chkm_erased_name() {
	return __( '(removed)', 'checkmate-checkin' );
}

// ---------------------------------------------------------------------------
// Retention settings
// ---------------------------------------------------------------------------

/**
 * Choices for how long to keep old records, in months (0 = forever).
 *
 * @return array<int, string>
 */
function chkm_retention_choices() {
	return array(
		0  => __( 'Forever', 'checkmate-checkin' ),
		6  => __( '6 months', 'checkmate-checkin' ),
		12 => __( '1 year', 'checkmate-checkin' ),
		24 => __( '2 years', 'checkmate-checkin' ),
		36 => __( '3 years', 'checkmate-checkin' ),
		60 => __( '5 years', 'checkmate-checkin' ),
		84 => __( '7 years', 'checkmate-checkin' ),
	);
}

/**
 * The record types that can be cleaned up, with their setting key.
 *
 * @return array<string, string> Setting key => label.
 */
function chkm_retention_kinds() {
	return array(
		'keep_attendance' => __( 'Names on attendance', 'checkmate-checkin' ),
		'keep_slips'      => __( 'Signed permission slips', 'checkmate-checkin' ),
		'keep_messages'   => __( 'Urgent messages, conversations with families, and who they went to', 'checkmate-checkin' ),
		'keep_log'        => __( 'Change log', 'checkmate-checkin' ),
	);
}

/**
 * A saved retention choice, cleaned.
 *
 * @param mixed $months Months.
 * @return int One of chkm_retention_choices()'s keys.
 */
function chkm_clean_retention( $months ) {
	$months = absint( $months );
	return array_key_exists( $months, chkm_retention_choices() ) ? $months : 0;
}

/**
 * The date before which records go, or '' to keep them.
 *
 * @param int $months Months to keep (0 = forever).
 * @param int $now    Unix time.
 * @return string UTC "Y-m-d H:i:s", or ''.
 */
function chkm_retention_cutoff( $months, $now ) {
	$months = chkm_clean_retention( $months );
	if ( ! $months ) {
		return '';
	}
	return gmdate( 'Y-m-d H:i:s', strtotime( '-' . $months . ' months', (int) $now ) );
}

add_action( 'init', 'chkm_schedule_retention_cleanup' );
/** Make sure the daily clean-up of old records is scheduled. */
function chkm_schedule_retention_cleanup() {
	if ( ! wp_next_scheduled( 'chkm_retention_cleanup' ) ) {
		wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', 'chkm_retention_cleanup' );
	}
}

add_action( 'chkm_retention_cleanup', 'chkm_run_retention_cleanup' );
/**
 * Remove old records as the settings say. Does nothing for "Forever".
 *
 * @param int|null $now Unix time; now when null.
 * @return array<string, int> Rows changed per kind.
 */
function chkm_run_retention_cleanup( $now = null ) {
	global $wpdb;
	$now      = null === $now ? time() : (int) $now;
	$settings = chkm_get_settings();
	$done     = array_fill_keys( array_keys( chkm_retention_kinds() ), 0 );
	$batches  = 50; // At most 50,000 rows a kind per day; the rest go tomorrow.

	$cut = chkm_retention_cutoff( $settings['keep_attendance'] ?? 0, $now );
	if ( '' !== $cut ) {
		$table = chkm_table( 'attendance' );
		for ( $i = 0; $i < $batches; $i++ ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
			$n                        = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET member_name = %s, signature = '', guest_phone = '', pickup_code = '', card_number = '', screening_note = '', verified_by_name = '', parent_location = '', other_parent = '', birthdate = NULL, grade = NULL, member_id = NULL, household_id = NULL, user_id = NULL, registration_person_id = NULL WHERE created_at < %s AND member_name <> %s LIMIT %d", chkm_erased_name(), $cut, chkm_erased_name(), CHKM_RETENTION_BATCH ) );
			$done['keep_attendance'] += $n;
			if ( $n < CHKM_RETENTION_BATCH ) {
				break;
			}
		}
	}

	$cut = chkm_retention_cutoff( $settings['keep_attendance'] ?? 0, $now );
	if ( '' !== $cut ) {
		// Follow-up notes on first-time guests go with the attendance they are about.
		$table = chkm_table( 'followups' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
		$done['keep_attendance'] += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE updated_at < %s", $cut ) );
		// So do lessons and notes about children's days.
		$table = chkm_table( 'child_notes' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
		$done['keep_attendance'] += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cut ) );
		$table = chkm_table( 'lessons' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
		$done['keep_attendance'] += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE updated_at < %s", $cut ) );
	}

	$cut = chkm_retention_cutoff( $settings['keep_slips'] ?? 0, $now );
	if ( '' !== $cut ) {
		$table = chkm_table( 'slips' );
		for ( $i = 0; $i < $batches; $i++ ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
			$n                   = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE signed_at < %s LIMIT %d", $cut, CHKM_RETENTION_BATCH ) );
			$done['keep_slips'] += $n;
			if ( $n < CHKM_RETENTION_BATCH ) {
				break;
			}
		}
	}

	$cut = chkm_retention_cutoff( $settings['keep_messages'] ?? 0, $now );
	if ( '' !== $cut ) {
		$alerts     = chkm_table( 'alerts' );
		$recipients = chkm_table( 'alert_recipients' );
		for ( $i = 0; $i < $batches; $i++ ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
			$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$alerts} WHERE created_at < %s AND expires_at < %s ORDER BY id LIMIT %d", $cut, gmdate( 'Y-m-d H:i:s', $now ), CHKM_RETENTION_BATCH ) ) );
			if ( ! $ids ) {
				break;
			}
			$in = implode( ',', $ids );
			$wpdb->query( "DELETE FROM {$recipients} WHERE alert_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- integers only.
			$wpdb->query( "DELETE FROM {$alerts} WHERE id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- integers only.
			$done['keep_messages'] += count( $ids );
			if ( count( $ids ) < CHKM_RETENTION_BATCH ) {
				break;
			}
		}
	}

	$cut = chkm_retention_cutoff( $settings['keep_messages'] ?? 0, $now );
	if ( '' !== $cut ) {
		$conv = chkm_table( 'conversations' );
		$msgs = chkm_table( 'conversation_messages' );
		for ( $i = 0; $i < $batches; $i++ ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
			$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$conv} WHERE last_at < %s ORDER BY id LIMIT %d", $cut, CHKM_RETENTION_BATCH ) ) );
			if ( ! $ids ) {
				break;
			}
			$in = implode( ',', $ids );
			$wpdb->query( "DELETE FROM {$msgs} WHERE conversation_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- integers only.
			$wpdb->query( "DELETE FROM {$conv} WHERE id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- integers only.
			$done['keep_messages'] += count( $ids );
			if ( count( $ids ) < CHKM_RETENTION_BATCH ) {
				break;
			}
		}
	}
	if ( '' !== $cut ) {
		$casts = chkm_table( 'broadcasts' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
		$done['keep_messages'] += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$casts} WHERE created_at < %s", $cut ) );
	}

	$cut = chkm_retention_cutoff( $settings['keep_log'] ?? 0, $now );
	if ( '' !== $cut ) {
		$table = chkm_table( 'audit_log' );
		for ( $i = 0; $i < $batches; $i++ ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table name from chkm_table().
			$n                 = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s LIMIT %d", $cut, CHKM_RETENTION_BATCH ) );
			$done['keep_log'] += $n;
			if ( $n < CHKM_RETENTION_BATCH ) {
				break;
			}
		}
	}

	if ( array_sum( $done ) ) {
		update_option( 'chkm_retention_last', array( 'at' => gmdate( 'Y-m-d H:i:s', $now ) ) + $done, false );
	}
	return $done;
}

// ---------------------------------------------------------------------------
// Privacy policy text
// ---------------------------------------------------------------------------

add_action( 'admin_init', 'chkm_add_privacy_policy_text' );
/** Suggest text for the site's privacy policy (Settings → Privacy → Policy guide). */
function chkm_add_privacy_policy_text() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	wp_add_privacy_policy_content( 'CheckMate', wp_kses_post( wpautop( chkm_privacy_policy_text(), false ) ) );
}

/**
 * Suggested privacy policy text, for the site owner to edit.
 *
 * @return string HTML.
 */
function chkm_privacy_policy_text() {
	$p   = array();
	$p[] = '<strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'checkmate-checkin' ) . '</strong> ' . esc_html__( 'We use CheckMate to run registration and check-in for our activities. This section explains what it keeps about you and your family.', 'checkmate-checkin' );
	$p[] = '<strong>' . esc_html__( 'What we collect', 'checkmate-checkin' ) . '</strong><br>' . esc_html__( 'Your name, email address and mobile number, and how you prefer to be contacted. For your household: the names of the people in it, children\'s birthdates or grades, allergies, medical alerts and notes you give us, optional photos, the adults allowed (or not allowed) to pick your children up, and the name and email address of anyone you share a pickup code with. When you register or check in: who came, when, to which room, who signed in and out, pickup codes, answers to registration questions and signed permission slips (with the network address they were signed from). Guests who check in without an account give their names and a phone number.', 'checkmate-checkin' );
	$p[] = '<strong>' . esc_html__( 'Why', 'checkmate-checkin' ) . '</strong><br>' . esc_html__( 'To check people in and out safely, make sure children go home only with the right adults, reach you during an activity or an emergency, keep attendance records, and run volunteer schedules.', 'checkmate-checkin' );
	$p[] = '<strong>' . esc_html__( 'Who can see it', 'checkmate-checkin' ) . '</strong><br>' . esc_html__( 'Only the staff and volunteers of the programs your family takes part in, and only what their role needs. Site administrators do not see your family\'s details without an emergency reason that is logged and sent to the program\'s owner. Check-in devices may keep the day\'s check-in list, encrypted, until the end of the day if offline check-in is on.', 'checkmate-checkin' );
	$p[] = '<strong>' . esc_html__( 'Messages', 'checkmate-checkin' ) . '</strong><br>' . esc_html__( 'We send pickup codes, confirmations, reminders and urgent messages by app notification, email or text message. Texts go through our text message provider (Twilio or Telnyx) if we use one, and app notifications through your phone\'s push service (Google, Apple or Mozilla). Only the message itself and your number or device address are sent.', 'checkmate-checkin' );
	$p[] = '<strong>' . esc_html__( 'Cookies', 'checkmate-checkin' ) . '</strong><br>' . esc_html__( 'CheckMate sets cookies only to make it work: to keep you signed in, to remember a check-in station, to remember that a device scanned our QR code, and to remember that a device has used your family\'s code or signed in before, so typing mistakes by strangers on the same Wi-Fi do not lock you out.', 'checkmate-checkin' );
	$p[] = '<strong>' . esc_html__( 'How long we keep it', 'checkmate-checkin' ) . '</strong><br>' . esc_html__( 'Your household and account stay until you or we remove them. Screening results are wiped after a few days. [Edit this: say how long you keep names on attendance, permission slips, urgent messages and the change log, as set under CheckMate → Settings → Keep old records.]', 'checkmate-checkin' );
	$p[] = '<strong>' . esc_html__( 'Your rights', 'checkmate-checkin' ) . '</strong><br>' . esc_html__( 'You can see and change your household at any time in the app. You can ask us for a copy of everything we hold about you, or ask us to erase it. When we erase it, a household you keep alone is deleted; attendance and signed slips keep their counts with your names removed; and a record that someone must not pick up a child is kept for the children\'s safety.', 'checkmate-checkin' );
	return implode( "\n\n", $p );
}

// ---------------------------------------------------------------------------
// Finding someone's data
// ---------------------------------------------------------------------------

/**
 * Everything that ties CheckMate records to an email address.
 *
 * @param string $email Email address.
 * @return array{user_id: int, own: int[], shared: int[], named_in: object[], by_email: int[]}
 *         own: households they keep alone; shared: households they keep with
 *         another parent; named_in: pickup rows in other families' lists;
 *         by_email: households with this contact email and no owner.
 */
function chkm_privacy_subject( $email ) {
	global $wpdb;
	$email   = sanitize_email( (string) $email );
	$user    = $email ? get_user_by( 'email', $email ) : false;
	$user_id = $user ? (int) $user->ID : 0;
	$out     = array(
		'user_id'  => $user_id,
		'email'    => $email,
		'own'      => array(),
		'shared'   => array(),
		'named_in' => array(),
		'by_email' => array(),
	);
	if ( '' === $email ) {
		return $out;
	}
	$homes  = chkm_table( 'households' );
	$adults = chkm_table( 'authorized_adults' );
	if ( $user_id ) {
		foreach ( chkm_get_households_for_user( $user_id ) as $household ) {
			if ( empty( $household->is_owner ) ) {
				continue;
			}
			$parents = count( chkm_get_coparents( (int) $household->id ) ) + ( $household->owner_user_id ? 1 : 0 );
			if ( $parents > 1 ) {
				$out['shared'][] = (int) $household->id;
			} else {
				$out['own'][] = (int) $household->id;
			}
		}
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$out['by_email'] = array_values( array_diff( array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$homes} WHERE email = %s AND owner_user_id IS NULL", $email ) ) ), $out['own'], $out['shared'] ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
	$out['named_in'] = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$adults} WHERE co_parent = 0 AND ( email = %s OR ( user_id IS NOT NULL AND user_id = %d ) )", $email, $user_id ) );
	return $out;
}

/**
 * Household ids whose whole record belongs to the person.
 *
 * @param array $subject From chkm_privacy_subject().
 * @return int[]
 */
function chkm_privacy_households( array $subject ) {
	return array_values( array_unique( array_merge( $subject['own'], $subject['shared'], $subject['by_email'] ) ) );
}

/**
 * An "IN (...)" list of integers, or "(0)" when empty.
 *
 * @param int[] $ids Ids.
 * @return string
 */
function chkm_sql_ids( array $ids ) {
	$ids = array_filter( array_map( 'absint', $ids ) );
	return '(' . ( $ids ? implode( ',', $ids ) : '0' ) . ')';
}

// ---------------------------------------------------------------------------
// Exporter
// ---------------------------------------------------------------------------

add_filter( 'wp_privacy_personal_data_exporters', 'chkm_register_privacy_exporter' );
/**
 * Add CheckMate to Tools → Export Personal Data.
 *
 * @param array $exporters Exporters.
 * @return array
 */
function chkm_register_privacy_exporter( $exporters ) {
	$exporters['checkmate-checkin'] = array(
		'exporter_friendly_name' => __( 'CheckMate', 'checkmate-checkin' ),
		'callback'               => 'chkm_privacy_export',
	);
	return $exporters;
}

/**
 * One export item.
 *
 * @param string $group    Group id.
 * @param string $label    Group label.
 * @param string $item_id  Item id.
 * @param array  $fields   Label => value; empty values are left out.
 * @return array
 */
function chkm_privacy_item( $group, $label, $item_id, array $fields ) {
	$data = array();
	foreach ( $fields as $name => $value ) {
		if ( null === $value || '' === (string) $value ) {
			continue;
		}
		$data[] = array(
			'name'  => $name,
			'value' => (string) $value,
		);
	}
	return array(
		'group_id'    => 'checkmate-' . $group,
		'group_label' => $label,
		'item_id'     => $group . '-' . $item_id,
		'data'        => $data,
	);
}

/**
 * Export one page of someone's CheckMate data. Pages 1-7 are the small
 * groups; from page 8, attendance in pages of CHKM_PRIVACY_PAGE rows.
 *
 * @param string $email Email address.
 * @param int    $page  Page, from 1.
 * @return array{data: array, done: bool}
 */
function chkm_privacy_export( $email, $page = 1 ) {
	global $wpdb;
	$page    = max( 1, (int) $page );
	$subject = chkm_privacy_subject( $email );
	$uid     = $subject['user_id'];
	$homes   = chkm_privacy_households( $subject );
	$in      = chkm_sql_ids( $homes );
	$items   = array();
	$t       = function ( $name ) {
		return chkm_table( $name );
	};
	switch ( $page ) {
		case 1: // Account.
			if ( $uid ) {
				$items[] = chkm_privacy_item(
					'account',
					__( 'CheckMate account', 'checkmate-checkin' ),
					(string) $uid,
					array(
						__( 'Mobile number', 'checkmate-checkin' )      => get_user_meta( $uid, 'chkm_phone', true ),
						__( 'Contact by', 'checkmate-checkin' )         => get_user_meta( $uid, 'chkm_contact_pref', true ),
						__( 'Check-in notices by', 'checkmate-checkin' ) => get_user_meta( $uid, 'chkm_received_via', true ),
					)
				);
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.*, w.name AS ws_name FROM {$t( 'workspace_people' )} p LEFT JOIN {$t( 'workspaces' )} w ON w.id = p.workspace_id WHERE p.user_id = %d", $uid ) ) as $row ) {
					$items[] = chkm_privacy_item(
						'roles',
						__( 'CheckMate roles', 'checkmate-checkin' ),
						(string) $row->id,
						array(
							__( 'Workspace', 'checkmate-checkin' ) => $row->ws_name,
							__( 'Role', 'checkmate-checkin' )      => $row->role_key,
							__( 'Since', 'checkmate-checkin' )     => $row->created_at,
						)
					);
				}
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t( 'user_logins' )} WHERE user_id = %d", $uid ) ) as $row ) {
					$items[] = chkm_privacy_item(
						'logins',
						__( 'CheckMate linked sign-ins', 'checkmate-checkin' ),
						(string) $row->id,
						array(
							__( 'Provider', 'checkmate-checkin' ) => $row->provider,
							__( 'Email', 'checkmate-checkin' )    => $row->email,
							__( 'Linked', 'checkmate-checkin' )   => $row->linked_at,
						)
					);
				}
			}
			break;
		case 2: // Households, people and pickup lists.
			foreach ( $homes as $hid ) {
				$h = chkm_get_household( $hid );
				if ( ! $h ) {
					continue;
				}
				$items[] = chkm_privacy_item(
					'households',
					__( 'CheckMate households', 'checkmate-checkin' ),
					(string) $h->id,
					array(
						__( 'Household', 'checkmate-checkin' ) => $h->household_name,
						__( 'Email', 'checkmate-checkin' ) => $h->email,
						__( 'Phone', 'checkmate-checkin' ) => $h->phone,
						__( 'Contact by', 'checkmate-checkin' ) => $h->contact_method,
						__( 'Created', 'checkmate-checkin' ) => $h->created_at,
					)
				);
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $in holds integers only.
			foreach ( (array) $wpdb->get_results( "SELECT * FROM {$t( 'members' )} WHERE household_id IN {$in}" ) as $m ) {
				$items[] = chkm_privacy_item(
					'people',
					__( 'CheckMate household people', 'checkmate-checkin' ),
					(string) $m->id,
					array(
						__( 'Name', 'checkmate-checkin' )  => chkm_person_name( $m->first_name, $m->last_name ),
						__( 'Adult or child', 'checkmate-checkin' ) => $m->member_type,
						__( 'Birthdate', 'checkmate-checkin' ) => $m->birthdate,
						__( 'Grade', 'checkmate-checkin' ) => $m->grade,
						__( 'Alerts', 'checkmate-checkin' ) => $m->alerts,
						__( 'Notes', 'checkmate-checkin' ) => $m->notes,
						__( 'Photo on file', 'checkmate-checkin' ) => '' !== (string) $m->photo ? __( 'Yes', 'checkmate-checkin' ) : '',
						__( 'Still listed', 'checkmate-checkin' ) => $m->active ? __( 'Yes', 'checkmate-checkin' ) : __( 'No', 'checkmate-checkin' ),
					)
				);
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $in holds integers only.
			$adults = (array) $wpdb->get_results( "SELECT * FROM {$t( 'authorized_adults' )} WHERE household_id IN {$in}" );
			foreach ( array_merge( $adults, $subject['named_in'] ) as $a ) {
				$items[] = chkm_privacy_item(
					'pickups',
					__( 'CheckMate pickup lists', 'checkmate-checkin' ),
					(string) $a->id,
					array(
						__( 'Household', 'checkmate-checkin' ) => in_array( (int) $a->household_id, $homes, true ) ? __( 'Yours', 'checkmate-checkin' ) : __( 'Another family names you', 'checkmate-checkin' ),
						__( 'Name', 'checkmate-checkin' )  => $a->name,
						__( 'Email', 'checkmate-checkin' ) => $a->email,
						__( 'Phone', 'checkmate-checkin' ) => $a->phone,
						__( 'Relationship', 'checkmate-checkin' ) => $a->relationship,
						__( 'Parent', 'checkmate-checkin' ) => $a->co_parent ? __( 'Yes', 'checkmate-checkin' ) : '',
						__( 'May not pick up', 'checkmate-checkin' ) => $a->blocked ? __( 'Yes', 'checkmate-checkin' ) : '',
					)
				);
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table(); $in holds integers only.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT s.*, e.title FROM {$t( 'pickup_shares' )} s LEFT JOIN {$t( 'events' )} e ON e.id = s.event_id WHERE s.household_id IN {$in} OR s.email = %s", $subject['email'] ) ) as $s ) {
				$items[] = chkm_privacy_item(
					'pickup_shares',
					__( 'CheckMate shared pickup codes', 'checkmate-checkin' ),
					(string) $s->id,
					array(
						__( 'Name', 'checkmate-checkin' )  => $s->name,
						__( 'Email', 'checkmate-checkin' ) => $s->email,
						__( 'Activity', 'checkmate-checkin' ) => $s->title,
						__( 'Shared by', 'checkmate-checkin' ) => $s->shared_name,
						__( 'Created', 'checkmate-checkin' ) => $s->created_at,
					)
				);
			}
			break;
		case 3: // Registrations.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table(); $in holds integers only.
			$regs = (array) $wpdb->get_results( $wpdb->prepare( "SELECT r.*, e.title FROM {$t( 'registrations' )} r LEFT JOIN {$t( 'events' )} e ON e.id = r.event_id WHERE r.email = %s OR ( r.user_id IS NOT NULL AND r.user_id = %d ) OR r.household_id IN {$in}", $subject['email'], $uid ) );
			foreach ( $regs as $r ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
				$people  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT first_name, last_name, answers FROM {$t( 'registration_people' )} WHERE registration_id = %d", (int) $r->id ) );
				$names   = array_map(
					function ( $p ) {
						return chkm_person_name( $p->first_name, $p->last_name );
					},
					$people
				);
				$answers = json_decode( (string) $r->answers, true );
				$answers = is_array( $answers ) ? $answers : array();
				foreach ( $people as $i => $p ) {
					$own = json_decode( (string) $p->answers, true );
					if ( is_array( $own ) && $own ) {
						$answers[ $names[ $i ] ] = $own;
					}
				}
				$items[] = chkm_privacy_item(
					'registrations',
					__( 'CheckMate registrations', 'checkmate-checkin' ),
					(string) $r->id,
					array(
						__( 'Activity', 'checkmate-checkin' ) => $r->title,
						__( 'Contact', 'checkmate-checkin' ) => $r->contact_name,
						__( 'Email', 'checkmate-checkin' ) => $r->email,
						__( 'Phone', 'checkmate-checkin' ) => $r->phone,
						__( 'Status', 'checkmate-checkin' ) => $r->status,
						__( 'People', 'checkmate-checkin' ) => implode( ', ', $names ),
						__( 'Answers', 'checkmate-checkin' ) => $answers ? wp_json_encode( $answers ) : '',
						__( 'Signed up', 'checkmate-checkin' ) => $r->created_at,
					)
				);
			}
			break;
		case 4: // Permission slips.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table(); $in holds integers only.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT s.*, e.title FROM {$t( 'slips' )} s LEFT JOIN {$t( 'events' )} e ON e.id = s.event_id WHERE s.household_id IN {$in} OR ( s.signer_user_id IS NOT NULL AND s.signer_user_id = %d )", $uid ) ) as $s ) {
				$items[] = chkm_privacy_item(
					'slips',
					__( 'CheckMate permission slips', 'checkmate-checkin' ),
					(string) $s->id,
					array(
						__( 'Activity', 'checkmate-checkin' ) => $s->title,
						__( 'For', 'checkmate-checkin' ) => $s->member_name,
						__( 'Signed by', 'checkmate-checkin' ) => $s->signer_name,
						__( 'Signed at', 'checkmate-checkin' ) => $s->signed_at,
						__( 'Network address', 'checkmate-checkin' ) => $s->ip,
					)
				);
			}
			break;
		case 5: // Volunteering.
			if ( $uid ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table().
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT a.*, p.name AS position, e.title FROM {$t( 'assignments' )} a LEFT JOIN {$t( 'positions' )} p ON p.id = a.position_id LEFT JOIN {$t( 'events' )} e ON e.id = a.event_id WHERE a.user_id = %d", $uid ) ) as $a ) {
					$items[] = chkm_privacy_item(
						'shifts',
						__( 'CheckMate volunteer shifts', 'checkmate-checkin' ),
						(string) $a->id,
						array(
							__( 'Activity', 'checkmate-checkin' ) => $a->title,
							__( 'Position', 'checkmate-checkin' ) => $a->position,
							__( 'Date', 'checkmate-checkin' )     => $a->session_date,
							__( 'Status', 'checkmate-checkin' )   => $a->status,
						)
					);
				}
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t( 'blockouts' )} WHERE user_id = %d", $uid ) ) as $b ) {
					$items[] = chkm_privacy_item(
						'blockouts',
						__( 'CheckMate dates away', 'checkmate-checkin' ),
						(string) $b->id,
						array(
							__( 'From', 'checkmate-checkin' ) => $b->starts_on,
							__( 'To', 'checkmate-checkin' )   => $b->ends_on,
							__( 'Note', 'checkmate-checkin' ) => $b->note,
						)
					);
				}
			}
			break;
		case 6: // Urgent messages to their family.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table(); $in holds integers only.
			foreach ( (array) $wpdb->get_results( "SELECT r.id, r.people, a.message, a.created_at FROM {$t( 'alert_recipients' )} r JOIN {$t( 'alerts' )} a ON a.id = r.alert_id WHERE r.household_id IN {$in}" ) as $m ) {
				$items[] = chkm_privacy_item(
					'messages',
					__( 'CheckMate urgent messages', 'checkmate-checkin' ),
					(string) $m->id,
					array(
						__( 'Sent', 'checkmate-checkin' )  => $m->created_at,
						__( 'About', 'checkmate-checkin' ) => $m->people,
						__( 'Message', 'checkmate-checkin' ) => $m->message,
					)
				);
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table(); $in holds integers only.
			$regs = chkm_sql_ids( array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t( 'registrations' )} WHERE email = %s OR ( user_id IS NOT NULL AND user_id = %d )", $subject['email'], $uid ) ) ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table(); $in and $regs hold integers only.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.id, m.sender, m.body, m.created_at, c.people FROM {$t( 'conversation_messages' )} m JOIN {$t( 'conversations' )} c ON c.id = m.conversation_id WHERE c.kind = 'family' AND ( c.household_id IN {$in} OR c.registration_id IN {$regs} OR ( c.user_id IS NOT NULL AND c.user_id = %d ) ) ORDER BY m.id", $uid ) ) as $m ) {
				$items[] = chkm_privacy_item(
					'conversations',
					__( 'CheckMate conversations with staff', 'checkmate-checkin' ),
					(string) $m->id,
					array(
						__( 'Sent', 'checkmate-checkin' )  => $m->created_at,
						__( 'From', 'checkmate-checkin' )  => 'family' === $m->sender ? __( 'Family', 'checkmate-checkin' ) : __( 'Staff', 'checkmate-checkin' ),
						__( 'About', 'checkmate-checkin' ) => $m->people,
						__( 'Message', 'checkmate-checkin' ) => $m->body,
					)
				);
			}
			break;
		case 7: // What they did, from the change log.
			if ( $uid ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from chkm_table().
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t( 'audit_log' )} WHERE user_id = %d ORDER BY id LIMIT 5000", $uid ) ) as $l ) {
					$items[] = chkm_privacy_item(
						'log',
						__( 'CheckMate change log', 'checkmate-checkin' ),
						(string) $l->id,
						array(
							__( 'When', 'checkmate-checkin' )    => $l->created_at,
							__( 'Action', 'checkmate-checkin' )  => $l->action,
							__( 'Details', 'checkmate-checkin' ) => $l->details,
						)
					);
				}
			}
			break;
		default: // Attendance, a page at a time.
			$offset = ( $page - 8 ) * CHKM_PRIVACY_PAGE;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from chkm_table(); $in holds integers only.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT a.*, e.title FROM {$t( 'attendance' )} a LEFT JOIN {$t( 'events' )} e ON e.id = a.event_id WHERE a.household_id IN {$in} OR ( a.user_id IS NOT NULL AND a.user_id = %d ) ORDER BY a.id LIMIT %d OFFSET %d", $uid, CHKM_PRIVACY_PAGE, $offset ) );
			foreach ( $rows as $a ) {
				$items[] = chkm_privacy_item(
					'attendance',
					__( 'CheckMate attendance', 'checkmate-checkin' ),
					(string) $a->id,
					array(
						__( 'Activity', 'checkmate-checkin' ) => $a->title,
						__( 'Who', 'checkmate-checkin' )   => $a->member_name,
						__( 'In or out', 'checkmate-checkin' ) => $a->action,
						__( 'When', 'checkmate-checkin' )  => $a->created_at,
						__( 'How', 'checkmate-checkin' )   => $a->method,
						__( 'Signed by', 'checkmate-checkin' ) => $a->signature,
						__( 'Phone', 'checkmate-checkin' ) => $a->guest_phone,
						__( 'Screening', 'checkmate-checkin' ) => trim( $a->screening . ' ' . $a->screening_note ),
						__( 'Where the parent would be', 'checkmate-checkin' ) => (string) ( $a->parent_location ?? '' ),
						__( 'Other parent or guardian', 'checkmate-checkin' ) => (string) ( $a->other_parent ?? '' ),
					)
				);
			}
			return array(
				'data' => $items,
				'done' => count( $rows ) < CHKM_PRIVACY_PAGE,
			);
	}
	return array(
		'data' => $items,
		'done' => false,
	);
}

// ---------------------------------------------------------------------------
// Eraser
// ---------------------------------------------------------------------------

add_filter( 'wp_privacy_personal_data_erasers', 'chkm_register_privacy_eraser' );
/**
 * Add CheckMate to Tools → Erase Personal Data.
 *
 * @param array $erasers Erasers.
 * @return array
 */
function chkm_register_privacy_eraser( $erasers ) {
	$erasers['checkmate-checkin'] = array(
		'eraser_friendly_name' => __( 'CheckMate', 'checkmate-checkin' ),
		'callback'             => 'chkm_privacy_erase',
	);
	return $erasers;
}

/**
 * Delete a household and everything only it holds. Attendance, slips,
 * registrations and urgent message lists keep their rows with names removed.
 *
 * @param int $household_id Household id.
 */
function chkm_erase_household( $household_id ) {
	global $wpdb;
	$hid  = absint( $household_id );
	$gone = chkm_erased_name();
	$t    = function ( $name ) {
		return chkm_table( $name );
	};
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table names from chkm_table().
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT photo FROM {$t( 'members' )} WHERE household_id = %d AND photo <> ''", $hid ) ) as $photo ) {
		chkm_delete_photo_file( $photo );
	}
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT photo FROM {$t( 'authorized_adults' )} WHERE household_id = %d AND photo <> ''", $hid ) ) as $photo ) {
		chkm_delete_photo_file( $photo );
	}
	$wpdb->query( $wpdb->prepare( "UPDATE {$t( 'attendance' )} SET member_name = %s, signature = '', guest_phone = '', pickup_code = '', card_number = '', screening_note = '', parent_location = '', other_parent = '', birthdate = NULL, grade = NULL, member_id = NULL, household_id = NULL, registration_person_id = NULL WHERE household_id = %d", $gone, $hid ) );
	$wpdb->query( $wpdb->prepare( "UPDATE {$t( 'slips' )} SET member_name = %s, signer_name = %s, ip = '', member_id = NULL, household_id = NULL, signer_user_id = NULL WHERE household_id = %d", $gone, $gone, $hid ) );
	$reg_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t( 'registrations' )} WHERE household_id = %d", $hid ) ) );
	chkm_erase_registrations( $reg_ids, true );
	$wpdb->query( $wpdb->prepare( "UPDATE {$t( 'alert_recipients' )} SET label = %s, people = '', user_ids = '', household_id = NULL WHERE household_id = %d", $gone, $hid ) );
	chkm_delete_family_conversations( 'household_id', array( $hid ) );
	chkm_delete_household_child_notes( $hid );
	$wpdb->delete( $t( 'sync_links' ), array( 'household_id' => $hid ) );
	chkm_delete_member_followups( array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t( 'members' )} WHERE household_id = %d", $hid ) ) ) );
	foreach ( array( 'members', 'authorized_adults', 'household_workspaces', 'invites', 'pickup_shares' ) as $table ) {
		$wpdb->delete( $t( $table ), array( 'household_id' => $hid ) );
	}
	$wpdb->query( $wpdb->prepare( "UPDATE {$t( 'audit_log' )} SET details = '' WHERE object_type = 'household' AND object_id = %d AND action IN ( 'pickup_shared', 'pickup_share_stopped', 'pickup_verified', 'pickup_unverified' )", $hid ) );
	$wpdb->delete( $t( 'households' ), array( 'id' => $hid ) );
	// phpcs:enable
	chkm_log( 'privacy_erased', null, 'household', $hid );
}

/**
 * Delete conversations (and their messages) with families, by who they are with.
 *
 * @param string $column household_id, user_id or registration_id.
 * @param int[]  $ids    Ids.
 * @return int How many were deleted.
 */
function chkm_delete_family_conversations( $column, array $ids ) {
	global $wpdb;
	if ( ! in_array( $column, array( 'household_id', 'user_id', 'registration_id' ), true ) || ! array_filter( $ids ) ) {
		return 0;
	}
	$conv = chkm_table( 'conversations' );
	$in   = chkm_sql_ids( $ids );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table names from chkm_table(); $column is from the list above; $in holds integers only.
	$conv_ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$conv} WHERE kind = 'family' AND {$column} IN {$in}" ) );
	if ( $conv_ids ) {
		$in   = implode( ',', $conv_ids );
		$msgs = chkm_table( 'conversation_messages' );
		$wpdb->query( "DELETE FROM {$msgs} WHERE conversation_id IN ({$in})" );
		$wpdb->query( "DELETE FROM {$conv} WHERE id IN ({$in})" );
	}
	// phpcs:enable
	return count( $conv_ids );
}

/**
 * Remove contact details (and, when asked, people's names) from registrations.
 *
 * @param int[] $ids    Registration ids.
 * @param bool  $people Also remove the registered people's names.
 */
function chkm_erase_registrations( array $ids, $people ) {
	global $wpdb;
	if ( ! $ids ) {
		return;
	}
	chkm_delete_family_conversations( 'registration_id', $ids );
	$in   = chkm_sql_ids( $ids );
	$gone = chkm_erased_name();
	$regs = chkm_table( 'registrations' );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table names from chkm_table(); $in holds integers only.
	$wpdb->query( $wpdb->prepare( "UPDATE {$regs} SET contact_name = %s, email = '', phone = '', answers = NULL, user_id = NULL, household_id = NULL WHERE id IN {$in}", $gone ) );
	$table = chkm_table( 'registration_people' );
	$wpdb->query( "UPDATE {$table} SET answers = NULL WHERE registration_id IN {$in}" );
	if ( $people ) {
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET first_name = %s, last_name = '', member_id = NULL WHERE registration_id IN {$in}", $gone ) );
	}
	// phpcs:enable
}

/**
 * Erase someone's CheckMate data, found by email. Runs in one page.
 *
 * @param string $email Email address.
 * @param int    $page  Page (only 1 is used).
 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
 */
function chkm_privacy_erase( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes a page; one is enough.
	global $wpdb;
	$subject  = chkm_privacy_subject( $email );
	$uid      = $subject['user_id'];
	$removed  = false;
	$retained = false;
	$messages = array();
	$gone     = chkm_erased_name();
	$t        = function ( $name ) {
		return chkm_table( $name );
	};

	foreach ( array_merge( $subject['own'], $subject['by_email'] ) as $hid ) {
		chkm_erase_household( $hid );
		$removed = true;
	}
	foreach ( $subject['shared'] as $hid ) {
		$household = chkm_get_household( $hid );
		if ( ! $household ) {
			continue;
		}
		$coparents = chkm_get_coparents( $hid );
		if ( (int) $household->owner_user_id === $uid ) {
			foreach ( $coparents as $row ) {
				if ( (int) $row->user_id !== $uid ) {
					chkm_pass_household_to( $household, (int) $row->user_id );
					break;
				}
			}
		}
		foreach ( $coparents as $row ) {
			if ( (int) $row->user_id === $uid ) {
				chkm_remove_authorized_adult( $hid, (int) $row->id );
			}
		}
		if ( $household->email === $subject['email'] ) {
			chkm_update_household( $hid, array( 'email' => '' ) );
		}
		$removed  = true;
		$retained = true;
		/* translators: %s: household name */
		$messages[] = sprintf( __( 'CheckMate: %s is shared with another parent, so it was kept with them. This person was taken off it.', 'checkmate-checkin' ), chkm_household_display_name( $household ) );
	}
	foreach ( $subject['named_in'] as $row ) {
		if ( (int) $row->blocked ) {
			$retained   = true;
			$messages[] = __( 'CheckMate: a family lists this person as someone who must not pick up their children. That entry was kept for the children\'s safety.', 'checkmate-checkin' );
			continue;
		}
		chkm_remove_authorized_adult( (int) $row->household_id, (int) $row->id );
		$removed = true;
	}

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- table names from chkm_table().
	$reg_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t( 'registrations' )} WHERE email = %s OR ( user_id IS NOT NULL AND user_id = %d )", $subject['email'], $uid ) ) );
	if ( $reg_ids ) {
		chkm_erase_registrations( $reg_ids, false );
		$removed = true;
	}
	// Saved by a family that shared a pickup code with them.
	if ( $wpdb->delete( $t( 'pickup_shares' ), array( 'email' => $subject['email'] ) ) ) {
		$removed = true;
	}
	if ( $uid ) {
		if ( $wpdb->query( $wpdb->prepare( "UPDATE {$t( 'attendance' )} SET signature = '', user_id = NULL WHERE user_id = %d", $uid ) ) ) {
			$removed = true;
		}
		if ( $wpdb->query( $wpdb->prepare( "UPDATE {$t( 'attendance' )} SET verified_by_name = '', verified_by = NULL WHERE verified_by = %d", $uid ) ) ) {
			$removed = true;
		}
		if ( $wpdb->query( $wpdb->prepare( "UPDATE {$t( 'slips' )} SET signer_name = %s, ip = '', signer_user_id = NULL WHERE signer_user_id = %d", $gone, $uid ) ) ) {
			$removed = true;
		}
		if ( $wpdb->delete( $t( 'blockouts' ), array( 'user_id' => $uid ) ) ) {
			$removed = true;
		}
		if ( chkm_delete_family_conversations( 'user_id', array( $uid ) ) ) {
			$removed = true;
		}
		foreach ( array( 'chkm_phone', 'chkm_contact_pref', 'chkm_received_via', 'chkm_push_subs', 'chkm_push_endpoint', 'chkm_muted_workspaces', 'chkm_reply_notify_all' ) as $key ) {
			if ( delete_user_meta( $uid, $key ) ) {
				$removed = true;
			}
		}
		$retained   = true;
		$messages[] = __( 'CheckMate: the account\'s workspace roles, volunteer shifts, linked sign-ins and change log entries were kept while the WordPress account exists. Delete the account under Users to remove its roles and sign-ins; the change log is kept for accountability and cleared by the "Keep old records" setting.', 'checkmate-checkin' );
	}
	// phpcs:enable
	if ( $removed ) {
		chkm_log( 'privacy_erase', null, 'user', $uid, array( 'households' => count( $subject['own'] ) + count( $subject['by_email'] ) ) );
	}
	return array(
		'items_removed'  => $removed,
		'items_retained' => $retained,
		'messages'       => array_values( array_unique( $messages ) ),
		'done'           => true,
	);
}
