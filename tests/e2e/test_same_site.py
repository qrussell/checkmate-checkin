"""CheckMate updating itself on the website that hosts the license server.

cielocloud.org runs the Cielo License Server and CheckMate on one WordPress.
While WordPress installs an update it puts the site in maintenance mode, so the
site can't answer its own license calls over HTTP; license server 1.4.8 answers
plugins on its own site directly instead. This runs the real license server
(a checkout named by CLS_DIR, tag v1.4.9 or later; CI uses v1.4.11) on the e2e site next to
CheckMate, points CheckMate's license SDK at it as cielocloud.org's
cielo-license.json does, blocks every HTTP request the site makes to itself,
and checks that the update is offered and downloads in maintenance mode, with
and without a license. GitHub is the pretend one in site/license-mock.php.

Skipped without CLS_DIR. CI clones the server from GitHub for it.
"""
import json
import os
import subprocess

import pytest

from conftest import SITE

CLS_DIR = os.environ.get('CLS_DIR', '')
pytestmark = pytest.mark.skipif(not CLS_DIR, reason='CLS_DIR (a Cielo License Server checkout) is not set')

HOST = '127.0.0.1:8080'
SERVER_PLUGIN = 'cielo-license-server/cielo_license_server.php'

# Loaded before each snippet: WordPress as a request to this site, every HTTP
# request to the site itself refused and counted (as when the site is in
# maintenance mode or its host blocks loopback calls), and CheckMate's SDK
# client set up the way the store's Licenses > Integrate sets it up on the
# store's own site: this site's License API address and this store's keys.
PRELUDE = r"""<?php
$_SERVER['HTTP_HOST'] = '%(host)s'; $_SERVER['REQUEST_URI'] = '/';
require '%(site)s/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
$out = array();
add_filter( 'pre_http_request', function ( $p, $a, $u ) use ( &$out ) {
	if ( false === $p && false !== strpos( $u, '//%(host)s/' ) ) { $out[] = $u; return new WP_Error( 'http_request_failed', 'blocked: the site calling itself' ); }
	return $p;
}, 99, 3 );
add_filter( 'chkm_license_servers', function () { return array( rest_url( 'cielo-licenses/v1/' ) ); }, 99 );
$c = cielo_license( 'checkmate-checkin' );
$args = new ReflectionProperty( get_class( $c ), 'args' );
if ( PHP_VERSION_ID < 80100 ) { $args->setAccessible( true ); }
$value = $args->getValue( $c );
$value['public_keys'] = CLS_Signing::keys();
$args->setValue( $c, $value );
wp_set_current_user( 1 );
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%%transient%%cls_%%'" );
"""

MAINTENANCE = r"""
file_put_contents( ABSPATH . '.maintenance', '<?php $upgrading = ' . time() . ';' );
register_shutdown_function( function () { @unlink( ABSPATH . '.maintenance' ); } );
"""

DOWNLOAD = r"""
$f = apply_filters( 'upgrader_pre_download', false, 'ignored', null, array( 'plugin' => 'checkmate-checkin/checkmate-checkin.php' ) );
echo wp_json_encode( array( 'err' => is_wp_error( $f ) ? $f->get_error_code() : '', 'body' => is_string( $f ) && file_exists( $f ) ? file_get_contents( $f ) : '', 'out' => $out, 'user' => get_current_user_id(), 'host' => $_SERVER['HTTP_HOST'] ) );
"""


def php(code, prelude=True):
    path = os.path.join(SITE, 'same-site-step.php')
    head = PRELUDE % {'host': HOST, 'site': SITE} if prelude else "<?php $_SERVER['HTTP_HOST'] = '%s'; $_SERVER['REQUEST_URI'] = '/'; require '%s/wp-load.php'; require_once ABSPATH . 'wp-admin/includes/admin.php';\n" % (HOST, SITE)
    with open(path, 'w') as f:
        f.write(head + code)
    try:
        r = subprocess.run(['php', path], capture_output=True, text=True, cwd=SITE)
    finally:
        os.remove(path)
    try:
        return json.loads(r.stdout.strip().splitlines()[-1])
    except (ValueError, IndexError):
        raise AssertionError((r.stdout + r.stderr)[-2000:])


def store(**product):
    """Saves CheckMate's product on the test store, as on cielocloud.org."""
    row = dict({'name': 'CheckMate', 'repo': 'qrussell/checkmate-checkin', 'updates_from': 'github',
                'unlicensed': 'update', 'betas': 'beta_sites', 'free_from': '2026-12-19'}, **product)
    php("$p = (array) get_option( 'cls_products', array() ); $p['checkmate-checkin'] = json_decode( '%s', true ); update_option( 'cls_products', $p ); echo 1;" % json.dumps(row), prelude=False)


@pytest.fixture(scope='module', autouse=True)
def license_server():
    link = os.path.join(SITE, 'wp-content', 'plugins', 'cielo-license-server')
    if not os.path.exists(link):
        os.symlink(os.path.join(CLS_DIR, 'cielo-license-server'), link)
    php("$r = activate_plugin( '%s' ); update_option( 't_same_products', get_option( 'cls_products', array() ) ); echo wp_json_encode( is_wp_error( $r ) ? $r->get_error_message() : 1 );" % SERVER_PLUGIN, prelude=False)
    yield
    php("@unlink( ABSPATH . '.maintenance' ); delete_option( 'chkm_license' ); update_option( 'cls_products', get_option( 't_same_products' ) ); delete_option( 't_same_products' ); foreach ( get_posts( array( 'post_type' => 'cielo_license', 'numberposts' => -1, 'post_status' => 'any' ) ) as $x ) { wp_delete_post( $x->ID, true ); } deactivate_plugins( '%s' ); echo 1;" % SERVER_PLUGIN, prelude=False)
    os.remove(link)


def test_the_update_is_offered_without_the_site_calling_itself():
    store()
    r = php("$l = $c->latest( true ); echo wp_json_encode( array( 'v' => $l ? $l['version'] : '', 'package' => $l ? (bool) $l['package'] : false, 'out' => $out ) );")
    assert r == {'v': '9.9.10-beta.1', 'package': True, 'out': []}


def test_without_a_license_the_update_downloads_in_maintenance_mode():
    store()
    r = php(MAINTENANCE + DOWNLOAD)
    assert r['err'] == '' and r['body'] == 'pretend-zip', r
    assert r['out'] == [], 'the site called itself'
    assert r['user'] == 1 and r['host'] == HOST, 'the administrator and address must be put back'


def test_with_a_license_the_update_downloads_in_maintenance_mode():
    store()
    r = php("$id = cls_create_license( array( 'plugin' => 'checkmate-checkin', 'email' => 'same-site@example.com' ) ); $l = cls_license( $id ); $a = $c->activate( 'same-site@example.com', $l['key'] ); echo wp_json_encode( array( 'ok' => ! is_wp_error( $a ) && $c->is_active(), 'out' => $out ) );")
    assert r == {'ok': True, 'out': []}
    r = php(MAINTENANCE + DOWNLOAD)
    assert r['err'] == '' and r['body'] == 'pretend-zip' and r['out'] == [], r
    r = php("$c->deactivate(); echo wp_json_encode( array( 'active' => $c->is_active(), 'out' => $out ) );")
    assert r == {'active': False, 'out': []}


def test_the_store_still_decides_in_maintenance_mode():
    # A product that gives sites without a license nothing: no download, even here.
    store(unlicensed='nothing')
    r = php(MAINTENANCE + DOWNLOAD)
    assert r['err'] == 'license_package' and r['out'] == [], r
