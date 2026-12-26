"""Offline lists are hard to crack: codes are kept only as slow, shortened
hashes, children's alerts are left out unless turned on, and an admin can give
every family on recent lists a new family code when a device is lost."""
import json
import re

import pytest

from conftest import sql
from test_pickup_person import checked_in_diaz
from test_quick_batch import set_setting, wp


@pytest.fixture(autouse=True)
def same_attendance_after():
    """Leave check-ins as they were, for the tests that run after these."""
    last = sql("SELECT COALESCE(MAX(id), 0) AS id FROM wp_chkm_attendance")[0]['id']
    yield
    sql("DELETE FROM wp_chkm_attendance WHERE id > %s" % last)


def roster(fx):
    return json.loads(wp("echo wp_json_encode( chkm_offline_roster( chkm_get_event( %d ), array( 'list' => true, 'staff' => true, 'check_out' => true ) ) );" % fx['sunday']))


def test_list_holds_slow_short_hashes_and_alerts_only_when_turned_on(visitor, fx):
    set_setting('offline', '1')
    checked_in_diaz(visitor, fx)  # The list holds families seen in the workspace.
    sql("UPDATE wp_chkm_members SET alerts = 'Peanut allergy' WHERE id = %d" % fx['members']['Leo'])
    try:
        first = roster(fx)
        assert first['hash'] == 'pbkdf2' and first['rounds'] >= 10000 and first['bits'] == 24
        diaz = [h for h in first['homes'] if h['id'] == fx['diaz']][0]
        assert re.fullmatch(r'[0-9a-f]{6}', diaz['h'])
        leo = [m for m in diaz['members'] if m['id'] == fx['members']['Leo']][0]
        assert leo['alerts'] == '', 'alerts are left out by default'
        assert roster(fx)['salt'] == first['salt'], 'one salt a day per workspace, so codes are hashed once'

        set_setting('offline_alerts', '1')
        diaz = [h for h in roster(fx)['homes'] if h['id'] == fx['diaz']][0]
        assert [m for m in diaz['members'] if m['id'] == fx['members']['Leo']][0]['alerts'] == 'Peanut allergy'
    finally:
        sql("UPDATE wp_chkm_members SET alerts = '' WHERE id = %d" % fx['members']['Leo'])
        set_setting('offline_alerts', '0')
        set_setting('offline', '0')


def test_offline_station_finds_a_family_by_its_code(visitor, fx):
    set_setting('offline', '1')
    checked_in_diaz(visitor, fx)
    try:
        code = sql("SELECT household_code FROM wp_chkm_households WHERE id = %d" % fx['diaz'])[0]['household_code']
        staff = visitor('phone', user='sam')
        page = staff.go('/checkmate/app/')
        page.wait_for_timeout(1500)  # The list is fetched and encrypted after the page loads.
        page = staff.go('/checkmate/app/?s=offline')
        box = page.locator('input[name="code"]')
        box.fill('ZZZZZZ' if code != 'ZZZZZZ' else 'YYYYYY')
        box.locator('xpath=ancestor::label/following-sibling::button[1]').click()
        page.get_by_text('No household with that code').wait_for()
        box.fill(code.lower())
        box.locator('xpath=ancestor::label/following-sibling::button[1]').click()
        page.locator('h3', has_text='Diaz').wait_for()
    finally:
        set_setting('offline', '0')


def test_a_lost_device_gives_recent_families_new_codes(visitor, fx):
    set_setting('offline', '1')
    codes = sql("SELECT id, household_code FROM wp_chkm_households")
    checked_in_diaz(visitor, fx)
    try:
        wp("$e = chkm_get_event( %d ); chkm_log( 'offline_list', (int) $e->workspace_id, 'event', (int) $e->id, array() );" % fx['sunday'])
        before = sql("SELECT household_code FROM wp_chkm_households WHERE id = %d" % fx['diaz'])[0]['household_code']
        admin = visitor('desktop', user='admin')
        page = admin.go('/wp-admin/admin.php?page=chkm-settings&tab=checkin')
        page.on('dialog', lambda d: d.accept())
        admin.submit(page.get_by_role('link', name='A device was lost: new family codes'))
        assert re.search(r'\d+ famil(y|ies) got a new family code', admin.text())
        after = sql("SELECT household_code FROM wp_chkm_households WHERE id = %d" % fx['diaz'])[0]['household_code']
        assert after != before
        queue = wp("echo wp_json_encode( get_option( CHKM_CODE_EMAIL_QUEUE ) );")
        assert '"%d":"lost"' % fx['diaz'] in queue
    finally:
        for row in codes:  # Later tests use the families' first codes.
            sql("UPDATE wp_chkm_households SET household_code = '%s' WHERE id = %s" % (row['household_code'], row['id']))
        wp("delete_option( CHKM_CODE_EMAIL_QUEUE );")
        set_setting('offline', '0')
