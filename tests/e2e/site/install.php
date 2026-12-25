<?php
/**
 * Install WordPress for the e2e site, activate CheckMate and add a small
 * church: a Kids Church workspace with two rooms and an activity open
 * today, a sign-up event, the Diaz family (Maria signs in, Leo and Sofia
 * check in), staff member Sam and a coordinator. Writes the ids tests need
 * to fixtures.json in E2E_DIR.
 *
 * php install.php <site url>
 */
if ( PHP_SAPI !== 'cli' ) {
	exit;
}
define( 'WP_INSTALLING', true );
$chkm_url               = rtrim( $argv[1] ?? 'http://127.0.0.1:8080', '/' );
$_SERVER['HTTP_HOST']   = (string) parse_url( $chkm_url, PHP_URL_HOST ) . ( parse_url( $chkm_url, PHP_URL_PORT ) ? ':' . parse_url( $chkm_url, PHP_URL_PORT ) : '' );
$_SERVER['REQUEST_URI'] = '/';
require __DIR__ . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

wp_install( 'Grace Fellowship', 'admin', 'admin@example.com', false, '', 'adminpass' );
update_option( 'siteurl', $chkm_url );
update_option( 'home', $chkm_url );
update_option( 'permalink_structure', '/%postname%/' );
update_option( 'timezone_string', 'America/Chicago' );

$chkm_result = activate_plugin( 'checkmate-checkin/checkmate-checkin.php' );
if ( is_wp_error( $chkm_result ) ) {
	fwrite( STDERR, 'Activation failed: ' . $chkm_result->get_error_message() . "\n" );
	exit( 1 );
}
delete_transient( 'chkm_setup_redirect' );
update_option( 'chkm_setup_done', 1 );

wp_set_current_user( 1 );
wp_update_user(
	array(
		'ID'           => 1,
		'display_name' => 'Pat Admin',
	)
);

/** A user whose password is <login>pass. */
function chkm_e2e_user( $login, $name, $role = 'chkm_member' ) {
	list( $first, $last ) = explode( ' ', $name );
	return wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => $login . 'pass',
			'user_email'   => $login . '@example.com',
			'display_name' => $name,
			'first_name'   => $first,
			'last_name'    => $last,
			'role'         => $role,
		)
	);
}
$jordan = chkm_e2e_user( 'jordan', 'Jordan Lee' );
$sam    = chkm_e2e_user( 'sam', 'Sam Okafor' );
$maria  = chkm_e2e_user( 'maria', 'Maria Diaz' );

$tz = chkm_site_timezone();

/** A workspace owned by the admin. */
function chkm_e2e_workspace( $name, $type ) {
	$data             = chkm_sanitize_workspace(
		array(
			'name'    => $name,
			'ws_type' => $type,
		)
	);
	$data['owner_id'] = 1;
	$id               = chkm_create_workspace( $data );
	chkm_set_workspace_role( $id, 1, CHKM_WORKSPACE_ADMIN_ROLE );
	return $id;
}
$kids   = chkm_e2e_workspace( 'Kids Church', 'kids' );
$events = chkm_e2e_workspace( 'Events', 'event' );
chkm_set_workspace_role( $kids, $jordan, 'coordinator' );
chkm_set_workspace_role( $kids, $sam, 'staff' );
chkm_set_workspace_role( $kids, $maria, 'member' );

$nursery    = chkm_save_room(
	$kids,
	chkm_sanitize_room(
		array(
			'name'       => 'Nursery',
			'min_age'    => 0,
			'max_age'    => 3,
			'sort_order' => 0,
		)
	)
);
$elementary = chkm_save_room(
	$kids,
	chkm_sanitize_room(
		array(
			'name'       => 'Elementary',
			'min_age'    => 4,
			'max_age'    => 11,
			'sort_order' => 1,
		)
	)
);

/** An activity, open today (a one-off on today's date). */
function chkm_e2e_event( array $data ) {
	$clean                 = chkm_sanitize_event( $data, chkm_site_timezone() );
	$clean['workspace_id'] = $data['workspace_id'];
	return chkm_create_event( $clean );
}
$today   = chkm_site_today();
$sunday  = chkm_e2e_event(
	array(
		'workspace_id' => $kids,
		'title'        => 'Sunday School',
		'preset'       => 'kids',
		'status'       => 'open',
		'starts_at'    => $today . 'T00:05',
		'ends_at'      => $today . 'T23:55',
		'location'     => "Children's wing",
	)
);
$dinner  = chkm_e2e_event(
	array(
		'workspace_id'         => $events,
		'title'                => 'Family Dinner',
		'preset'               => 'general',
		'status'               => 'open',
		'starts_at'            => gmdate( 'Y-m-d', strtotime( '+10 days' ) ) . 'T17:30',
		'ends_at'              => gmdate( 'Y-m-d', strtotime( '+10 days' ) ) . 'T20:00',
		'capacity'             => 3,
		'registration_enabled' => 1,
		'waitlist_enabled'     => 1,
		'form_fields'          => 'Dietary needs | textarea',
	)
);

$camp    = chkm_e2e_event(
	array(
		'workspace_id'         => $events,
		'title'                => 'Day Camp',
		'preset'               => 'general',
		'status'               => 'open',
		'starts_at'            => gmdate( 'Y-m-d', strtotime( '+20 days' ) ) . 'T09:00',
		'ends_at'              => gmdate( 'Y-m-d', strtotime( '+20 days' ) ) . 'T12:00',
		'registration_enabled' => 1,
		'form_fields'          => "T-shirt size | select | required, each person | S, M, L\nPhotos are OK | checkbox | optional, each person\nHome church",
	)
);

$diaz = chkm_create_household(
	array(
		'household_name' => 'Diaz family',
		'owner_user_id'  => $maria,
		'email'          => 'maria@example.com',
	)
);
chkm_set_household_owner( $diaz, $maria );
chkm_add_household_to_workspace( $diaz, $kids );
$members = array();
foreach ( array(
	array( 'Maria', 'adult', '' ),
	array( 'Leo', 'child', '2018-04-12' ),
	array( 'Sofia', 'child', '2023-08-30' ),
) as $chkm_person ) {
	$id = chkm_add_household_member(
		$diaz,
		array(
			'first_name'  => $chkm_person[0],
			'last_name'   => 'Diaz',
			'member_type' => $chkm_person[1],
		)
	);
	if ( '' !== $chkm_person[2] ) {
		chkm_update_household_member( $id, array( 'birthdate' => $chkm_person[2] ) );
	}
	$members[ $chkm_person[0] ] = $id;
}

/** A published page with the given content; meta are extra post meta. */
function chkm_e2e_page( $title, $content, array $meta = array() ) {
	$id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_name'    => sanitize_title( $title ),
			'post_content' => wp_slash( $content ), // wp_insert_post() unslashes; Divi 5 keeps \u0022 in block JSON.
			'meta_input'   => $meta,
		)
	);
	return (int) $id;
}

// The shortcodes on ordinary pages, laid out by whatever theme is active.
$chkm_shortcodes = array(
	'register'  => '[checkmate_register event="' . $dinner . '"]',
	'household' => '[checkmate_household]',
	'account'   => '[checkmate_account]',
	'qr'        => '[checkmate_qr link="signup"]',
);
// Not [checkmate_app]: saving a page with it moves the app onto that page.
$pages           = array();
foreach ( $chkm_shortcodes as $chkm_name => $chkm_code ) {
	$pages[ $chkm_name ] = chkm_e2e_page( 'CheckMate ' . $chkm_name, $chkm_code );
}

// A theme to test under (E2E_THEME, set by setup-site.sh from E2E_THEME_ZIP).
$chkm_theme = (string) getenv( 'E2E_THEME' );
if ( '' !== $chkm_theme ) {
	switch_theme( $chkm_theme );
	if ( get_stylesheet() !== $chkm_theme || wp_get_theme()->errors() ) {
		fwrite( STDERR, 'Theme ' . $chkm_theme . " could not be activated\n" );
		exit( 1 );
	}
}
$chkm_theme_version = (string) wp_get_theme()->get( 'Version' );

// Divi: the shortcodes inside Divi Builder layouts too, one Text module each.
// Divi 4 stores a layout as [et_pb_*] shortcodes; Divi 5 as divi/* blocks,
// and still shows Divi 4 layouts that sites made before they upgraded.
$builder = array();
if ( 'Divi' === get_template() ) {
	$chkm_divi_meta   = array(
		'_et_pb_use_builder'         => 'on',
		'_et_pb_page_layout'         => 'et_full_width_page',
		'_et_pb_built_for_post_type' => 'page',
		'_et_pb_show_page_creation'  => 'off',
	);
	$chkm_modules     = '';
	foreach ( $chkm_shortcodes as $chkm_code ) {
		$chkm_modules .= '[et_pb_text]' . $chkm_code . '[/et_pb_text]';
	}
	$builder['divi4'] = chkm_e2e_page(
		'Divi 4 layout',
		'[et_pb_section fb_built="1"][et_pb_row][et_pb_column type="4_4"]' . $chkm_modules . '[/et_pb_column][/et_pb_row][/et_pb_section]',
		$chkm_divi_meta
	);
	if ( version_compare( $chkm_theme_version, '5.0', '>=' ) ) {
		$chkm_modules = '';
		foreach ( $chkm_shortcodes as $chkm_code ) {
			$chkm_attrs    = array( 'content' => array( 'innerContent' => array( 'desktop' => array( 'value' => $chkm_code ) ) ) );
			$chkm_modules .= '<!-- wp:divi/text ' . serialize_block_attributes( $chkm_attrs ) . " /-->\n";
		}
		$builder['divi5'] = chkm_e2e_page(
			'Divi 5 layout',
			"<!-- wp:divi/placeholder -->\n<!-- wp:divi/section -->\n<!-- wp:divi/row -->\n<!-- wp:divi/column -->\n"
			. $chkm_modules
			. "<!-- /wp:divi/column -->\n<!-- /wp:divi/row -->\n<!-- /wp:divi/section -->\n<!-- /wp:divi/placeholder -->",
			array_merge( $chkm_divi_meta, array( '_et_pb_use_divi_5' => 'on' ) )
		);
	}
}
flush_rewrite_rules();

$fixtures = array(
	'url'            => $chkm_url,
	'kids_ws'        => $kids,
	'events_ws'      => $events,
	'sunday'         => $sunday,
	'sunday_key'     => chkm_get_event( $sunday )->secret_key,
	'dinner'         => $dinner,
	'dinner_reg_key' => chkm_get_event( $dinner )->registration_key,
	'camp'           => $camp,
	'camp_reg_key'   => chkm_get_event( $camp )->registration_key,
	'diaz'           => $diaz,
	'diaz_code'      => chkm_get_household( $diaz )->household_code,
	'members'        => $members,
	'rooms'          => array(
		'Nursery'    => $nursery,
		'Elementary' => $elementary,
	),
	'today'          => $today,
	'pages'          => $pages,
	'builder_pages'  => $builder,
	'theme'          => get_stylesheet(),
	'theme_version'  => $chkm_theme_version,
);
$chkm_dir = getenv( 'E2E_DIR' ) ?: '/tmp/chkm-e2e';
file_put_contents( $chkm_dir . '/fixtures.json', wp_json_encode( $fixtures, JSON_PRETTY_PRINT ) );
echo wp_json_encode( $fixtures, JSON_PRETTY_PRINT ), "\n";
