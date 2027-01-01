<?php
/**
 * Minimal WordPress stand-ins so the plugin's pure functions can be tested
 * without a WordPress install.
 */
if ( PHP_SAPI !== 'cli' ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );

$GLOBALS['chkm_test_options'] = [];

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['chkm_test_options'] ) ? $GLOBALS['chkm_test_options'][ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['chkm_test_options'][ $name ] = $value;
	return true;
}
function home_url( $path = '' ) {
	return 'https://example.org' . ( '' === $path ? '' : '/' . ltrim( $path, '/' ) );
}
function user_trailingslashit( $s ) {
	return rtrim( $s, '/' ) . '/';
}
function add_query_arg( $key, $value, $url ) {
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . rawurlencode( $key ) . '=' . rawurlencode( $value );
}
function esc_attr( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function absint( $n ) {
	return abs( (int) $n );
}
function wp_strip_all_tags( $s ) {
	return trim( strip_tags( (string) $s ) );
}
function __( $text, $domain = null ) {
	return $text;
}
if ( ! function_exists( '_n' ) ) {
	function _n( $single, $plural, $number, $domain = null ) {
		return 1 === (int) $number ? $single : $plural;
	}
}
function is_email( $email ) {
	return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
}
function wp_json_encode( $data ) {
	return json_encode( $data );
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function sanitize_text_field( $s ) {
	return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $s ) ) );
}
function sanitize_textarea_field( $s ) {
	return trim( preg_replace( '/[ \t]+/', ' ', strip_tags( (string) $s ) ) );
}
function esc_url_raw( $url, $protocols = null ) {
	$url = str_replace( ' ', '%20', trim( (string) $url ) );
	return preg_match( '#^https?://#i', $url ) ? $url : '';
}
function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}
function is_user_logged_in() {
	return get_current_user_id() > 0;
}
function add_action() {}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) {
		return $value;
	}
}
function add_filter() {}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = null ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
function add_shortcode() {}
function wp_timezone() {
	return new DateTimeZone( $GLOBALS['chkm_test_tz'] ?? 'UTC' );
}
function wp_date( $format, $timestamp = null, $timezone = null ) {
	$d = new DateTime( '@' . ( null === $timestamp ? time() : (int) $timestamp ) );
	$d->setTimezone( $timezone ? $timezone : wp_timezone() );
	return $d->format( $format );
}
function remove_accents( $s ) {
	return $s;
}

/** The signed-in user for chkm_can(): set $GLOBALS['chkm_test_user'] and $GLOBALS['chkm_test_caps'][ user id ]. */
$GLOBALS['chkm_test_user'] = 0;
$GLOBALS['chkm_test_caps'] = [];
function get_current_user_id() {
	return (int) $GLOBALS['chkm_test_user'];
}
function user_can( $user_id, $cap ) {
	return in_array( $cap, $GLOBALS['chkm_test_caps'][ (int) $user_id ] ?? [], true );
}

/** Stand-in for $wpdb: get_row() returns whatever a test puts in $rows. */
final class Chkm_Test_Wpdb {
	public $prefix = 'wp_';
	public $rows   = [];
	public $last_query;

	public function prepare( $sql, ...$args ) {
		foreach ( $args as $arg ) {
			$sql = preg_replace( '/%[sd]/', is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'", $sql, 1 );
		}
		return $sql;
	}

	public function get_row( $sql ) {
		$this->last_query = $sql;
		return array_shift( $this->rows );
	}
}
$GLOBALS['wpdb'] = new Chkm_Test_Wpdb();

require_once dirname( __DIR__ ) . '/includes/helpers.php';
require_once dirname( __DIR__ ) . '/includes/addons.php';
require_once dirname( __DIR__ ) . '/includes/limits.php';
require_once dirname( __DIR__ ) . '/includes/roles.php';
require_once dirname( __DIR__ ) . '/includes/db.php';
require_once dirname( __DIR__ ) . '/includes/workspaces.php';
require_once dirname( __DIR__ ) . '/includes/starters.php';
require_once dirname( __DIR__ ) . '/includes/events.php';
require_once dirname( __DIR__ ) . '/includes/calendar.php';
require_once dirname( __DIR__ ) . '/includes/registration.php';
require_once dirname( __DIR__ ) . '/includes/checkin.php';
require_once dirname( __DIR__ ) . '/includes/pickup-pass.php';
require_once dirname( __DIR__ ) . '/includes/notify.php';
require_once dirname( __DIR__ ) . '/includes/text-safety.php';
require_once dirname( __DIR__ ) . '/includes/pickup-restrictions.php';
require_once dirname( __DIR__ ) . '/includes/second-homes.php';
require_once dirname( __DIR__ ) . '/includes/push.php';
require_once dirname( __DIR__ ) . '/includes/messages.php';
require_once dirname( __DIR__ ) . '/includes/secret-url.php';
require_once dirname( __DIR__ ) . '/includes/access.php';
require_once dirname( __DIR__ ) . '/includes/workspace-link.php';
require_once dirname( __DIR__ ) . '/includes/people.php';
require_once dirname( __DIR__ ) . '/includes/accounts.php';
require_once dirname( __DIR__ ) . '/includes/page-cache.php';
require_once dirname( __DIR__ ) . '/includes/email-code.php';
require_once dirname( __DIR__ ) . '/includes/two-factor.php';
require_once dirname( __DIR__ ) . '/includes/roll-call.php';
require_once dirname( __DIR__ ) . '/includes/users.php';
require_once dirname( __DIR__ ) . '/includes/coparents.php';
require_once dirname( __DIR__ ) . '/includes/stations.php';
require_once dirname( __DIR__ ) . '/includes/kids.php';
require_once dirname( __DIR__ ) . '/includes/cards.php';
require_once dirname( __DIR__ ) . '/includes/volunteers.php';
require_once dirname( __DIR__ ) . '/includes/offline.php';
require_once dirname( __DIR__ ) . '/includes/reports.php';
require_once dirname( __DIR__ ) . '/includes/reminders.php';
require_once dirname( __DIR__ ) . '/includes/screening.php';
require_once dirname( __DIR__ ) . '/includes/time-limits.php';
require_once dirname( __DIR__ ) . '/includes/parent-location.php';
require_once dirname( __DIR__ ) . '/includes/door-check.php';
require_once dirname( __DIR__ ) . '/includes/slips.php';
require_once dirname( __DIR__ ) . '/includes/photos.php';
require_once dirname( __DIR__ ) . '/includes/ui.php';
require_once dirname( __DIR__ ) . '/includes/branding.php';
require_once dirname( __DIR__ ) . '/includes/mail.php';
require_once dirname( __DIR__ ) . '/includes/practice.php';
require_once dirname( __DIR__ ) . '/includes/alerts.php';
require_once dirname( __DIR__ ) . '/includes/posters.php';
require_once dirname( __DIR__ ) . '/includes/app-icon.php';
require_once dirname( __DIR__ ) . '/includes/import.php';
require_once dirname( __DIR__ ) . '/includes/ratios.php';
require_once dirname( __DIR__ ) . '/includes/rosters.php';
require_once dirname( __DIR__ ) . '/includes/notify-parent.php';
require_once dirname( __DIR__ ) . '/includes/conversations.php';
require_once dirname( __DIR__ ) . '/includes/broadcasts.php';
require_once dirname( __DIR__ ) . '/includes/privacy.php';
require_once dirname( __DIR__ ) . '/includes/family-codes.php';
require_once dirname( __DIR__ ) . '/includes/transfer.php';
