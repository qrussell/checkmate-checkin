<?php
/**
 * Starter programs: ready-made workspaces for the programs a church runs most
 * (Sunday kids, VBS, youth group, volunteer team, small groups).
 *
 * A starter is more than a workspace type: besides the modules, audience,
 * color and icon it fills in the rooms (by age and grade), the activities with
 * their weekday and times, registration questions and volunteer positions,
 * so a new admin starts with something that works and changes what does not
 * fit. Everything it makes is ordinary data: rooms, activities and positions
 * are edited and removed the usual way afterwards.
 *
 * Offered by the setup wizard (admin/setup.php) and by Add workspace, in
 * wp-admin and in the app.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding the kids modules a self-serve draft asked for, by workspace id, until it is approved. */
define( 'CHKM_DRAFT_WANTED_OPTION', 'chkm_draft_wanted_modules' );

/**
 * The starter programs.
 *
 * Rooms: min_age/max_age in years ("2 to 3" takes children until their 4th
 * birthday), grades as in chkm_grades(); a room with both takes a child who
 * fits either, and children go to the first room that fits, so the order
 * matters. Activities: weekday 1 (Monday) to 7 (Sunday) for weekly ones, or
 * "vbs" for a one-off week in summer; start and end as H:i, local time.
 *
 * @return array<string, array{label: string, summary: string, name: string, ws_type: string, modules: string[], audience: string, color: string, icon: string, rooms: array, activities: array, next: string[]}>
 */
function chkm_starter_templates() {
	return array(
		'sunday_kids'  => array(
			'label'      => __( 'Sunday kids', 'checkmate-checkin' ),
			'summary'    => __( 'Nursery to 5th grade on Sunday mornings: rooms by age and grade, parents check in from their phone and get a pickup code, and children are checked out only with that code.', 'checkmate-checkin' ),
			'name'       => __( 'Sunday kids', 'checkmate-checkin' ),
			'ws_type'    => 'kids',
			'modules'    => array( 'checkin', 'secure_pickup', 'rooms', 'messaging' ),
			'audience'   => 'public',
			'color'      => '#2e7d32',
			'icon'       => 'smiley',
			'rooms'      => array(
				array(
					'name'     => __( 'Nursery', 'checkmate-checkin' ),
					'min_age'  => 0,
					'max_age'  => 1,
					'capacity' => 8,
				),
				array(
					'name'     => __( 'Toddlers', 'checkmate-checkin' ),
					'min_age'  => 2,
					'max_age'  => 3,
					'capacity' => 10,
				),
				array(
					'name'      => __( 'Preschool', 'checkmate-checkin' ),
					'min_age'   => 4,
					'max_age'   => 4,
					'min_grade' => -2,
					'max_grade' => -1,
					'capacity'  => 12,
				),
				array(
					'name'      => __( 'Kindergarten to 2nd grade', 'checkmate-checkin' ),
					'min_age'   => 5,
					'max_age'   => 7,
					'min_grade' => 0,
					'max_grade' => 2,
					'capacity'  => 15,
				),
				array(
					'name'      => __( '3rd to 5th grade', 'checkmate-checkin' ),
					'min_age'   => 8,
					'max_age'   => 10,
					'min_grade' => 3,
					'max_grade' => 5,
					'capacity'  => 15,
				),
			),
			'activities' => array(
				array(
					'title'   => __( 'Sunday morning', 'checkmate-checkin' ),
					'preset'  => 'kids',
					'weekday' => 7,
					'start'   => '09:00',
					'end'     => '12:00',
				),
			),
			'next'       => array(
				__( 'Check the room names, ages and sizes under Rooms, and the times of Sunday morning under Activities.', 'checkmate-checkin' ),
				__( 'Show the check-in QR code at the welcome desk, or on the screen before the service.', 'checkmate-checkin' ),
			),
		),
		'vbs'          => array(
			'label'      => __( 'Vacation Bible School (VBS)', 'checkmate-checkin' ),
			'summary'    => __( 'A week in summer: families sign up ahead with T-shirt size and photo permission, children are placed by grade, and pickup codes keep check-out safe.', 'checkmate-checkin' ),
			'name'       => __( 'VBS', 'checkmate-checkin' ),
			'ws_type'    => 'event',
			'modules'    => array( 'registration', 'checkin', 'secure_pickup', 'rooms', 'messaging' ),
			'audience'   => 'public',
			'color'      => '#ef6c00',
			'icon'       => 'star-filled',
			'rooms'      => array(
				array(
					'name'      => __( 'Preschool', 'checkmate-checkin' ),
					'min_age'   => 3,
					'max_age'   => 4,
					'min_grade' => -2,
					'max_grade' => -1,
					'capacity'  => 15,
				),
				array(
					'name'      => __( 'Kindergarten and 1st grade', 'checkmate-checkin' ),
					'min_age'   => 5,
					'max_age'   => 6,
					'min_grade' => 0,
					'max_grade' => 1,
					'capacity'  => 20,
				),
				array(
					'name'      => __( '2nd and 3rd grade', 'checkmate-checkin' ),
					'min_age'   => 7,
					'max_age'   => 8,
					'min_grade' => 2,
					'max_grade' => 3,
					'capacity'  => 20,
				),
				array(
					'name'      => __( '4th and 5th grade', 'checkmate-checkin' ),
					'min_age'   => 9,
					'max_age'   => 10,
					'min_grade' => 4,
					'max_grade' => 5,
					'capacity'  => 20,
				),
			),
			'activities' => array(
				array(
					'title'           => __( 'Vacation Bible School', 'checkmate-checkin' ),
					'preset'          => 'kids',
					'weekday'         => 'vbs',
					'start'           => '09:00',
					'end'             => '12:00',
					'registration'    => true,
					'checkin_enabled' => false,
					'form_fields'     => implode(
						"\n",
						array(
							__( 'T-shirt size | select | required, each person | Youth S, Youth M, Youth L, Adult S, Adult M, Adult L', 'checkmate-checkin' ),
							__( 'Photos of my child may be shared by the church | checkbox | optional, each person', 'checkmate-checkin' ),
							__( 'Friend to be in a group with | text | optional, each person', 'checkmate-checkin' ),
						)
					),
				),
			),
			'next'       => array(
				__( 'Set the real dates of VBS under Activities: it starts as a week in late June.', 'checkmate-checkin' ),
				__( 'Share the sign-up QR code now. Check-in is off until you switch it on for VBS week.', 'checkmate-checkin' ),
			),
		),
		'youth'        => array(
			'label'      => __( 'Youth group', 'checkmate-checkin' ),
			'summary'    => __( 'Middle and high school on a weeknight: students check themselves in from their own phone, with no pickup code, and you see who came and who is new.', 'checkmate-checkin' ),
			'name'       => __( 'Youth group', 'checkmate-checkin' ),
			'ws_type'    => 'attendance',
			'modules'    => array( 'checkin', 'rooms', 'messaging' ),
			'audience'   => 'public',
			'color'      => '#1565c0',
			'icon'       => 'megaphone',
			'rooms'      => array(
				array(
					'name'      => __( 'Middle school', 'checkmate-checkin' ),
					'min_age'   => 11,
					'max_age'   => 13,
					'min_grade' => 6,
					'max_grade' => 8,
				),
				array(
					'name'      => __( 'High school', 'checkmate-checkin' ),
					'min_age'   => 14,
					'max_age'   => 17,
					'min_grade' => 9,
					'max_grade' => 12,
				),
			),
			'activities' => array(
				array(
					'title'   => __( 'Youth night', 'checkmate-checkin' ),
					'preset'  => 'general',
					'weekday' => 3,
					'start'   => '18:30',
					'end'     => '20:30',
				),
			),
			'next'       => array(
				__( 'Change the night and times of Youth night under Activities if it meets on another day.', 'checkmate-checkin' ),
				__( 'Put the check-in QR code on the screen as students arrive.', 'checkmate-checkin' ),
			),
		),
		'volunteers'   => array(
			'label'      => __( 'Volunteer team', 'checkmate-checkin' ),
			'summary'    => __( 'The Sunday serving team: greeters, kids check-in desk, nursery and teachers. Schedule people to positions, they accept or decline on their phone and get reminders.', 'checkmate-checkin' ),
			'name'       => __( 'Sunday serving team', 'checkmate-checkin' ),
			'ws_type'    => 'volunteer',
			'modules'    => array( 'checkin', 'volunteers', 'messaging' ),
			'audience'   => 'members',
			'color'      => '#6a1b9a',
			'icon'       => 'groups',
			'rooms'      => array(),
			'activities' => array(
				array(
					'title'        => __( 'Sunday serving', 'checkmate-checkin' ),
					'preset'       => 'general',
					'weekday'      => 7,
					'start'        => '08:30',
					'end'          => '12:30',
					'allow_guests' => false,
					'positions'    => array(
						array(
							'name'   => __( 'Greeters', 'checkmate-checkin' ),
							'needed' => 2,
						),
						array(
							'name'   => __( 'Kids check-in desk', 'checkmate-checkin' ),
							'needed' => 2,
						),
						array(
							'name'   => __( 'Nursery', 'checkmate-checkin' ),
							'needed' => 2,
						),
						array(
							'name'   => __( 'Kids teachers', 'checkmate-checkin' ),
							'needed' => 4,
						),
						array(
							'name'   => __( 'Hallway safety', 'checkmate-checkin' ),
							'needed' => 1,
						),
						array(
							'name'   => __( 'Coffee and hospitality', 'checkmate-checkin' ),
							'needed' => 2,
						),
					),
				),
			),
			'next'       => array(
				__( 'Invite your volunteers, then schedule them under Activities → Sunday serving → Schedule.', 'checkmate-checkin' ),
			),
		),
		'small_groups' => array(
			'label'      => __( 'Small groups', 'checkmate-checkin' ),
			'summary'    => __( 'A weekly group or class: members check in with one tap and leaders see attendance over time.', 'checkmate-checkin' ),
			'name'       => __( 'Small groups', 'checkmate-checkin' ),
			'ws_type'    => 'attendance',
			'modules'    => array( 'checkin', 'messaging' ),
			'audience'   => 'members',
			'color'      => '#00838f',
			'icon'       => 'book',
			'rooms'      => array(),
			'activities' => array(
				array(
					'title'   => __( 'Small group', 'checkmate-checkin' ),
					'preset'  => 'general',
					'weekday' => 4,
					'start'   => '19:00',
					'end'     => '20:30',
				),
			),
			'next'       => array(
				__( 'Add one activity per group under Activities, each with its own day and QR code.', 'checkmate-checkin' ),
			),
		),
	);
}

/**
 * The next date, from today on, that falls on a weekday.
 *
 * @param int    $weekday 1 (Monday) to 7 (Sunday).
 * @param string $today   Y-m-d.
 * @return string Y-m-d: today when today is that weekday.
 */
function chkm_starter_next_weekday( $weekday, $today ) {
	$day  = new DateTimeImmutable( $today . ' 12:00:00', new DateTimeZone( 'UTC' ) );
	$diff = ( (int) $weekday - (int) $day->format( 'N' ) + 7 ) % 7;
	return $day->modify( '+' . $diff . ' days' )->format( 'Y-m-d' );
}

/**
 * The Monday a starter VBS week begins: the fourth Monday of June, this year
 * if it is still ahead, otherwise next year.
 *
 * @param string $today Y-m-d.
 * @return string Y-m-d.
 */
function chkm_starter_vbs_monday( $today ) {
	$year = (int) substr( $today, 0, 4 );
	for ( $try = 0; $try < 2; $try++, $year++ ) {
		$first  = chkm_starter_next_weekday( 1, sprintf( '%04d-06-01', $year ) );
		$monday = ( new DateTimeImmutable( $first . ' 12:00:00', new DateTimeZone( 'UTC' ) ) )->modify( '+21 days' )->format( 'Y-m-d' );
		if ( $monday > $today ) {
			return $monday;
		}
	}
	return $monday;
}

/**
 * The activity form values (see chkm_sanitize_event()) for a starter's activity.
 *
 * @param array  $activity     One of a starter's activities.
 * @param int    $workspace_id Workspace id.
 * @param string $today        Y-m-d, site time.
 * @return array
 */
function chkm_starter_activity_data( array $activity, $workspace_id, $today ) {
	$weekly = 'vbs' !== $activity['weekday'];
	if ( $weekly ) {
		$start_day = chkm_starter_next_weekday( (int) $activity['weekday'], $today );
		$end_day   = $start_day;
	} else {
		$start_day = chkm_starter_vbs_monday( $today );
		$end_day   = ( new DateTimeImmutable( $start_day . ' 12:00:00', new DateTimeZone( 'UTC' ) ) )->modify( '+4 days' )->format( 'Y-m-d' );
	}
	$data = array(
		'workspace_id'  => (int) $workspace_id,
		'title'         => $activity['title'],
		'preset'        => $activity['preset'],
		'status'        => 'open',
		'starts_at'     => $start_day . 'T' . $activity['start'],
		'ends_at'       => $end_day . 'T' . $activity['end'],
		'repeat_weekly' => $weekly ? 1 : 0,
	);
	if ( array_key_exists( 'allow_guests', $activity ) ) {
		$data['allow_guests'] = $activity['allow_guests'] ? 1 : 0;
	}
	if ( array_key_exists( 'checkin_enabled', $activity ) ) {
		$data['checkin_enabled'] = $activity['checkin_enabled'] ? 1 : 0;
	}
	if ( ! empty( $activity['registration'] ) ) {
		$data['registration_enabled'] = 1;
		$data['waitlist_enabled']     = 1;
		$data['form_fields']          = (string) ( $activity['form_fields'] ?? '' );
	}
	return $data;
}

/**
 * The workspace form values (see chkm_sanitize_workspace()) for a starter.
 *
 * @param string $key  Starter key.
 * @param string $name Name typed, or '' for the starter's own.
 * @return array|false
 */
function chkm_starter_workspace_data( $key, $name = '' ) {
	$starters = chkm_starter_templates();
	if ( ! isset( $starters[ $key ] ) ) {
		return false;
	}
	$s = $starters[ $key ];
	return chkm_sanitize_workspace(
		array(
			'name'     => '' !== trim( (string) $name ) ? $name : $s['name'],
			'ws_type'  => $s['ws_type'],
			'modules'  => $s['modules'],
			'audience' => $s['audience'],
			'color'    => $s['color'],
			'icon'     => $s['icon'],
		)
	);
}

/**
 * Fill a new workspace with a starter's rooms, activities and positions.
 *
 * @param int    $workspace_id Workspace id.
 * @param string $key          Starter key.
 * @return int[] Ids of the activities made.
 */
function chkm_apply_starter( $workspace_id, $key ) {
	$starters = chkm_starter_templates();
	if ( ! isset( $starters[ $key ] ) || ! chkm_get_workspace( $workspace_id ) ) {
		return array();
	}
	$s = $starters[ $key ];
	foreach ( $s['rooms'] as $i => $room ) {
		$clean = chkm_sanitize_room( $room + array( 'sort_order' => $i ) );
		if ( $clean ) {
			chkm_save_room( $workspace_id, $clean );
		}
	}
	$tz    = chkm_site_timezone();
	$today = chkm_site_today();
	$made  = array();
	foreach ( $s['activities'] as $activity ) {
		$data = chkm_sanitize_event( chkm_starter_activity_data( $activity, $workspace_id, $today ), $tz );
		$id   = $data ? chkm_create_event( $data ) : false;
		if ( ! $id ) {
			continue;
		}
		$made[] = (int) $id;
		$event  = chkm_get_event( $id );
		foreach ( $activity['positions'] ?? array() as $i => $position ) {
			chkm_save_position( $event, $position + array( 'sort_order' => $i ) );
		}
	}
	chkm_log( 'starter_applied', $workspace_id, 'workspace', $workspace_id, array( 'starter' => $key ) );
	return $made;
}

/**
 * Remember the kids modules a self-serve draft asked for, which stay off
 * until approval (see chkm_draft_modules()), so approving it switches on
 * exactly those.
 *
 * @param int      $workspace_id Workspace id.
 * @param string[] $modules      Requested modules.
 */
function chkm_remember_draft_modules( $workspace_id, array $modules ) {
	$all                        = get_option( CHKM_DRAFT_WANTED_OPTION, array() );
	$all                        = is_array( $all ) ? $all : array();
	$all[ (int) $workspace_id ] = array_values( array_intersect( chkm_sanitize_modules( $modules ), chkm_kids_modules() ) );
	update_option( CHKM_DRAFT_WANTED_OPTION, $all, false );
}

/**
 * The kids modules a draft asked for (and forget them), or null when none
 * were remembered (drafts made before this was kept).
 *
 * @param int  $workspace_id Workspace id.
 * @param bool $forget       Remove the entry.
 * @return string[]|null
 */
function chkm_draft_wanted_modules( $workspace_id, $forget = false ) {
	$all = get_option( CHKM_DRAFT_WANTED_OPTION, array() );
	$all = is_array( $all ) ? $all : array();
	if ( ! array_key_exists( (int) $workspace_id, $all ) ) {
		return null;
	}
	$wanted = chkm_sanitize_modules( (array) $all[ (int) $workspace_id ] );
	if ( $forget ) {
		unset( $all[ (int) $workspace_id ] );
		update_option( CHKM_DRAFT_WANTED_OPTION, $all, false );
	}
	return $wanted;
}
