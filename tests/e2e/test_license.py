"""The optional license and updates through Cielo Cloud's license server.

Runs CheckMate's license client against the pretend server and pretend GitHub
in site/license-mock.php, through site/license-drive.php (the client's own
calls, as WordPress would make them), and checks the License box in the
browser. Nothing here reaches the network.
"""
import json
import os
import subprocess

import pytest

from conftest import E2E_DIR, SITE

OTHER = 'copy.example.org'
# What the license SDK sends with the update check: the license (empty without
# one), this site's domain, the plugin and its version, the SDK's version, and a
# system report (assert_report_is_plain).
SENT = ['domain', 'email', 'license_key', 'plugin', 'report', 'sdk', 'version']


def assert_report_is_plain(report):
    """The system report names software and versions only: no people, emails or paths."""
    assert report['level'] in ('full', 'minimum') and report['licensed'] in (True, False)
    text = json.dumps(report)
    assert '@' not in text and '/tmp/' not in text and 'admin' not in text.lower()


def drive(steps, mode=None, domain=''):
    """Runs steps on the site and returns {step name: result} (last one wins) plus the list."""
    out = subprocess.run(['php', os.path.join(SITE, 'license-drive.php'),
                          json.dumps({'domain': domain, 'mode': mode or {}, 'do': steps})],
                         capture_output=True, text=True, check=True, cwd=SITE)
    rows = json.loads(out.stdout)
    return {name: result for name, result in rows}, rows


def calls():
    """Every call the pretend server and pretend GitHub saw, oldest first; then empties the log."""
    path = os.path.join(E2E_DIR, 'license.log')
    with open(path) as f:
        rows = [json.loads(line) for line in f if line.strip()]
    open(path, 'w').close()
    return rows


@pytest.fixture(autouse=True)
def clean():
    drive([['deactivate']])
    calls()
    yield
    drive([['deactivate']])
    calls()


def test_without_a_license_only_a_keyless_question_is_sent():
    r, _ = drive([['check'], ['saved'], ['active']])
    assert r['check']['status'] == 'no_license'
    assert r['saved']['key'] == '' and r['saved']['status'] == ''
    assert r['active'] == {'active': False, 'updates': False}
    seen = [c for c in calls() if c['host'] != 'github']
    assert len(seen) == 1 and seen[0]['action'] == 'update'
    body = seen[0]['body']
    assert sorted(body) == SENT
    assert_report_is_plain(body['report'])
    assert body['license_key'] == '' and body['email'] == '' and body['plugin'] == 'checkmate-checkin'


def test_sites_without_a_license_still_get_updates():
    # The product's "Sites without a license: Can update". This site runs a beta,
    # so it is offered the newer beta; a draft release is never offered.
    r, _ = drive([['update'], ['download']])
    assert r['update']['new_version'] == '9.9.10-beta.1'
    assert r['update']['package'].endswith('/v9.9.10-beta.1/checkmate-checkin.zip')
    assert r['download'] == 'pretend-zip'
    gh = [c for c in calls() if c['host'] == 'github']
    assert gh, 'GitHub asked for the releases'
    assert all('Authorization' not in (c['headers'] or {}) for c in gh), 'GitHub gets a plain request'


def test_betas_only_when_the_store_gives_them():
    r, _ = drive([['update']], mode={'no_betas': 1})
    assert r['update']['new_version'] == '9.9.9'


def test_see_new_versions_and_nothing_settings():
    r, _ = drive([['update'], ['download']], mode={'unlicensed': 'see'})
    assert r['update']['new_version'] == '9.9.9' and r['update']['package'] == ''
    assert r['download'] == 'license_package'
    r, _ = drive([['update']], mode={'unlicensed': 'nothing'})
    assert r['update'] is None


def test_zip_must_match_githubs_checksum():
    r, _ = drive([['download']], mode={'wrong_sha': 1})
    assert r['download'] == 'license_package_mismatch'


def test_activate_check_and_deactivate():
    r, _ = drive([['activate', 'pat@example.com', 'CHKM-GOOD-1'], ['active'], ['saved'], ['update'], ['download']])
    assert r['activate'] is True
    assert r['active'] == {'active': True, 'updates': True}
    assert r['saved']['plan'] == 'free' and r['saved']['expires'] == 'lifetime'
    assert r['update']['new_version'] == '9.9.10-beta.1' and r['download'] == 'pretend-zip'
    sent = [c['body'] for c in calls() if c['host'] != 'github']
    for body in sent:
        assert sorted(body) in (SENT, sorted(set(SENT) - {'report', 'sdk'}))
    assert sent[0]['license_key'] == 'CHKM-GOOD-1' and sent[0]['email'] == 'pat@example.com'
    # Deactivate frees it, so another site can use it.
    r, _ = drive([['deactivate'], ['active']])
    assert r['deactivate'] is True and r['active']['active'] is False
    r, _ = drive([['activate', 'pat@example.com', 'CHKM-GOOD-1']], domain=OTHER)
    assert r['activate'] is True
    drive([['deactivate']], domain=OTHER)


def test_refusals():
    r, _ = drive([['activate', 'pat@example.com', 'CHKM-OLD']])
    assert r['activate'] == 'license_expired'
    r, _ = drive([['activate', 'sam@example.com', 'CHKM-GOOD-1']])
    assert r['activate'] == 'license_email_mismatch'
    r, _ = drive([['activate', 'pat@example.com', 'CHKM-NOPE']])
    assert r['activate'] == 'license_invalid'
    r, _ = drive([['activate', 'not-an-email', 'CHKM-GOOD-1']])
    assert r['activate'] == 'license_input'


def test_one_site_at_a_time():
    r, _ = drive([['activate', 'pat@example.com', 'CHKM-GOOD-2']])
    assert r['activate'] is True
    r, _ = drive([['activate', 'pat@example.com', 'CHKM-GOOD-2']], domain=OTHER)
    assert r['activate'] == 'license_domain_limit'


def test_a_copy_on_another_domain_is_unlicensed():
    drive([['activate', 'pat@example.com', 'CHKM-GOOD-1']])
    calls()
    r, _ = drive([['active'], ['check']], domain=OTHER)
    assert r['active']['active'] is False
    assert r['check']['status'] == 'no_license'
    body = [c['body'] for c in calls() if c['host'] != 'github'][0]
    assert body['license_key'] == '' and body['email'] == '' and body['domain'] == OTHER


def test_plan_without_updates():
    r, _ = drive([['activate', 'pat@example.com', 'CHKM-NOUPD'], ['active'], ['update'], ['download']])
    assert r['activate'] is True and r['active'] == {'active': True, 'updates': False}
    assert r['update']['package'] == ''
    assert r['download'] == 'license_package'


@pytest.mark.parametrize('mode', [{'bad_sig': 1}, {'tamper': 1}])
def test_unsigned_or_changed_answers_are_refused(mode):
    r, _ = drive([['activate', 'pat@example.com', 'CHKM-GOOD-1' if 'bad_sig' in mode else 'CHKM-OLD'], ['active']], mode=mode)
    assert r['activate'] == 'license_server'
    assert r['active']['active'] is False


def test_fallback_address_and_server_down():
    r, _ = drive([['activate', 'pat@example.com', 'CHKM-GOOD-1']], mode={'down': 1})
    assert r['activate'] is True
    hosts = [c['host'] for c in calls() if c['host'] != 'github']
    assert hosts == ['license', 'license-fallback']
    # Both down: the last good answer is kept, nothing is switched off.
    r, _ = drive([['check'], ['active'], ['box']], mode={'down_all': 1})
    assert r['check'] is None and r['active']['active'] is True
    assert 'more than 30 days' not in r['box']
    r, _ = drive([['age', 31], ['check'], ['active'], ['box']], mode={'down_all': 1})
    assert r['active']['active'] is True
    assert 'has not answered for more than 30 days' in r['box']


@pytest.mark.parametrize('key', ['', 'CHKM-GOOD-1'])
def test_an_outage_does_not_stop_an_update(key):
    # The license SDK (1.2.6 and later) goes by the store's last signed answer
    # while the store doesn't answer, so the update it allowed still installs.
    # Updates on the site that hosts the license server itself (maintenance mode)
    # are answered by the server since 1.4.8: test_same_site.py checks that.
    first = [['activate', 'pat@example.com', key]] if key else []
    r, _ = drive(first + [['update'], ['mode', {'down_all': 1}], ['download'], ['update']])
    assert r['download'] == 'pretend-zip'
    assert r['update']['new_version'] == '9.9.10-beta.1' and r['update']['package']
    # The zip must still match the checksum given for it.
    r, _ = drive(first + [['update'], ['mode', {'down_all': 1, 'wrong_sha': 1}], ['download']])
    assert r['download'] == 'license_package_mismatch'
    # Nothing was allowed before: nothing to install.
    r, _ = drive(first + [['mode', {'down_all': 1}], ['download']])
    assert r['download'] == 'license_package'


def test_with_github_down_an_update_waits():
    # GitHub holds the zip: while it can't be reached the update waits, then installs.
    r, _ = drive([['update'], ['mode', {'github_down': 1}], ['download'], ['mode', {}], ['download']])
    assert [row for row in _ if row[0] == 'download'] == [['download', 'license_package'], ['download', 'pretend-zip']]


def test_a_refusal_still_stands_after_an_allowed_update():
    r, _ = drive([['update'], ['mode', {'unlicensed': 'nothing'}], ['download'], ['update']])
    assert r['download'] == 'license_package' and r['update'] is None
    r, _ = drive([['update'], ['mode', {'unlicensed': 'see'}], ['download']])
    assert r['download'] == 'license_package'
    # A licensed site's update is not kept once the license is taken off.
    r, _ = drive([['activate', 'pat@example.com', 'CHKM-GOOD-1'], ['update'], ['deactivate'],
                  ['mode', {'down_all': 1}], ['download']])
    assert r['download'] == 'license_package'


def test_end_of_support_notice_shows():
    r, _ = drive([['activate', 'pat@example.com', 'CHKM-GOOD-1'], ['box']], mode={'notice': 1})
    assert 'Support for this version ends soon.' in r['box']


def test_license_box_and_plugins_link(visitor):
    v = visitor('desktop', user='admin')
    v.go('/wp-admin/admin.php?page=chkm-settings#chkm-license')
    box = v.page.locator('#chkm_license')
    assert box.is_visible()
    assert 'optional but recommended' in v.text()
    assert box.get_by_role('button', name='Get license').is_visible()
    v.go('/wp-admin/plugins.php')
    link = v.page.locator('tr[data-plugin="checkmate-checkin/checkmate-checkin.php"] a', has_text='Get a free license')
    assert link.count() == 1 and '#chkm-license' in link.get_attribute('href')
    # With a license the link goes away and the box says so.
    drive([['activate', 'pat@example.com', 'CHKM-GOOD-1']])
    v.go('/wp-admin/plugins.php')
    assert v.page.locator('tr[data-plugin="checkmate-checkin/checkmate-checkin.php"] a', has_text='Get a free license').count() == 0
    v.go('/wp-admin/admin.php?page=chkm-settings#chkm-license')
    assert 'Active on this site.' in v.page.locator('#chkm_license').inner_text()


def test_only_administrators_can_use_the_license_form(visitor, base_url):
    v = visitor('desktop', user='jordan')
    status = v.page.evaluate(
        """async (url) => {
            const r = await fetch(url, {method: 'POST', credentials: 'same-origin',
                body: new URLSearchParams({action: 'chkm_license', do: 'deactivate'})});
            return r.status;
        }""", base_url + '/wp-admin/admin-post.php')
    assert status == 403


def test_check_for_updates_link(visitor):
    v = visitor('desktop', user='admin')
    v.go('/wp-admin/plugins.php')
    row = 'tr[data-plugin="checkmate-checkin/checkmate-checkin.php"]'
    link = v.page.locator(row + ' a', has_text='Check for updates')
    assert link.count() == 1
    # Without a license CheckMate still updates: the newer beta is offered with a download.
    link.click()
    v.page.wait_for_load_state()
    assert 'cls_updates=chkm_license%3Anew' in v.page.url
    assert 'CheckMate 9.9.10-beta.1 is available.' in v.text()
    assert any(c['action'] == 'update' for c in calls() if c['host'] != 'github')
    # The store says nothing for sites without a license: up to date.
    v.go('/wp-admin/plugins.php?cls_updates=chkm_license%3Anone')
    assert 'CheckMate is up to date' in v.text()


def test_check_for_updates_needs_update_rights(visitor, base_url):
    v = visitor('desktop', user='jordan')
    v.go('/wp-admin/admin-post.php?action=chkm_license_updates')
    assert 'not allowed' in v.text()
