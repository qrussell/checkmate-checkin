<?php
/**
 * Sample data for the CheckMate demo in WordPress Playground
 * (playground/blueprint.json runs it once, after the plugin is active).
 *
 * Makes the setup wizard's result by hand: a "Sunday kids" workspace with its
 * rooms, an activity open every day, the practice sample families (as real
 * families of this demo site), two of them checked in, and a parent account
 * "ana" (password "demo") for the family side of the app.
 *
 * Not part of the plugin zip. Locally: CHKM_WP_LOAD=/path/to/wp-load.php php playground/seed.php
 *
 * @package CheckMate
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- a stand-alone script.
$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';
require getenv( 'CHKM_WP_LOAD' ) ? getenv( 'CHKM_WP_LOAD' ) : '/wordpress/wp-load.php';

if ( ! function_exists( 'chkm_apply_starter' ) ) {
	exit( "CheckMate is not active.\n" );
}
if ( get_option( 'chkm_demo_seeded' ) ) {
	exit( "Already seeded.\n" );
}

$admin_id = 1;
wp_set_current_user( $admin_id );
chkm_maybe_upgrade();

// The organization and the app's look.
chkm_update_organization(
	chkm_default_organization_id(),
	array(
		'name'     => 'Grace Fellowship',
		'org_type' => 'church',
	)
);

// A "Sunday kids" workspace from the setup wizard's ready-made program.
$chkm_data                    = chkm_starter_workspace_data( 'sunday_kids', 'Sunday kids' );
$chkm_data['organization_id'] = chkm_default_organization_id();
$chkm_ws_id                   = (int) chkm_create_workspace( $chkm_data );
chkm_set_workspace_owner( $chkm_ws_id, $admin_id );
chkm_apply_starter( $chkm_ws_id, 'sunday_kids' );
$chkm_ws = chkm_get_workspace( $chkm_ws_id );

// An activity open every day, so the demo works whenever it is opened.
$chkm_event_id = chkm_create_event(
	array(
		'organization_id' => (int) $chkm_ws->organization_id,
		'workspace_id'    => $chkm_ws_id,
		'title'           => 'Kids church (open every day in this demo)',
		'preset'          => 'kids',
		'status'          => 'open',
		'starts_at'       => null,
		'repeat_weekly'   => 0,
		'location'        => "Children's wing",
		'allow_guests'    => 1,
		'checkin_enabled' => 1,
		'secure_checkout' => 1,
	)
);
$chkm_event    = chkm_get_event( $chkm_event_id );

// The practice sample families, as real families of this demo site.
$chkm_today = chkm_site_today();
foreach ( chkm_practice_families() as $chkm_family ) {
	$chkm_hid = chkm_create_household(
		array(
			'household_name' => $chkm_family['last'] . ' family',
			'email'          => strtolower( $chkm_family['last'] ) . '@example.com',
			'phone'          => $chkm_family['phone'],
			'contact_method' => 'email',
		)
	);
	if ( ! $chkm_hid ) {
		continue;
	}
	$chkm_people = array();
	foreach ( $chkm_family['kids'] as $chkm_kid ) {
		$chkm_mid = chkm_add_household_member(
			$chkm_hid,
			array(
				'first_name'  => $chkm_kid['first'],
				'last_name'   => $chkm_family['last'],
				'member_type' => 'child',
			)
		);
		if ( ! $chkm_mid ) {
			continue;
		}
		$chkm_birth = chkm_birthdate_for_age( (string) $chkm_kid['age'], $chkm_today );
		chkm_update_household_member(
			$chkm_mid,
			array(
				'birthdate' => $chkm_birth,
				'grade'     => isset( $chkm_kid['grade'] ) ? (string) $chkm_kid['grade'] : '',
				'alerts'    => $chkm_kid['alerts'] ?? '',
			)
		);
		$chkm_people[] = array(
			'first_name'   => $chkm_kid['first'],
			'last_name'    => $chkm_family['last'],
			'member_type'  => 'child',
			'member_id'    => $chkm_mid,
			'household_id' => $chkm_hid,
			'birthdate'    => $chkm_birth,
			'grade'        => $chkm_kid['grade'] ?? null,
		);
	}
	$chkm_parts = explode( ' ', $chkm_family['parent'], 2 );
	chkm_add_household_member(
		$chkm_hid,
		array(
			'first_name'  => $chkm_parts[0],
			'last_name'   => $chkm_parts[1] ?? '',
			'member_type' => 'adult',
		)
	);
	foreach ( $chkm_family['adults'] ?? array() as $chkm_adult ) {
		chkm_add_authorized_adult(
			$chkm_hid,
			array(
				'name'         => $chkm_adult['name'],
				'relationship' => $chkm_adult['relationship'] ?? '',
				'blocked'      => ! empty( $chkm_adult['blocked'] ),
			)
		);
	}
	if ( function_exists( 'chkm_add_household_to_workspace' ) ) {
		chkm_add_household_to_workspace( $chkm_hid, $chkm_ws_id );
	}
	if ( 'Garcia' === $chkm_family['last'] && ! username_exists( 'ana' ) ) {
		// A parent account for the family side of the app.
		$chkm_user = wp_insert_user(
			array(
				'user_login'   => 'ana',
				'user_pass'    => 'demo',
				'user_email'   => 'ana@example.com',
				'first_name'   => 'Ana',
				'last_name'    => 'Garcia',
				'display_name' => 'Ana Garcia',
				'role'         => get_role( 'chkm_member' ) ? 'chkm_member' : 'subscriber',
			)
		);
		if ( ! is_wp_error( $chkm_user ) ) {
			global $wpdb;
			$wpdb->update( chkm_table( 'households' ), array( 'owner_user_id' => (int) $chkm_user ), array( 'id' => (int) $chkm_hid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
	if ( $chkm_family['checked_in'] && $chkm_people && $chkm_event ) {
		chkm_check_in(
			$chkm_event,
			$chkm_people,
			array(
				'method'       => 'household_code',
				'household_id' => $chkm_hid,
				'signature'    => $chkm_family['parent'],
			)
		);
	}
}

if ( function_exists( 'chkm_update_setup_state' ) ) {
	chkm_update_setup_state(
		array(
			'completed'  => true,
			'org'        => true,
			'workspace'  => $chkm_ws_id,
			'starter'    => 'sunday_kids',
			'shared'     => true,
			'hide_ready' => true,
		)
	);
}
update_option( 'chkm_demo_seeded', 1, false );
echo "CheckMate demo ready.\n";
