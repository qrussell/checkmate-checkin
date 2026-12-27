"""Evacuation roll call: staff start one, two phones tick children at the
meeting point, each sees the other's ticks and who is still missing, and
ending it writes the numbers to the Log."""
import json
import re

import pytest

from conftest import sql
from test_pickup_person import checked_in_diaz


def expected(total):
    """How many people the roll call expects (earlier tests may leave others checked in)."""
    return int(re.search(r'of (\d+) accounted', total.inner_text()).group(1))


@pytest.fixture(autouse=True)
def same_attendance_after():
    """Leave check-ins as they were, for the tests that run after these."""
    last = sql("SELECT COALESCE(MAX(id), 0) AS id FROM wp_chkm_attendance")[0]['id']
    yield
    sql("DELETE FROM wp_chkm_attendance WHERE id > %s" % last)
    sql("DELETE FROM wp_chkm_rollcall_marks")
    sql("DELETE FROM wp_chkm_rollcalls")


def test_roll_call_shows_who_is_missing_live(visitor, fx):
    checked_in_diaz(visitor, fx)
    sam = visitor('phone', user='sam')
    page = sam.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
    sam.submit(page.locator('a.chkm-rollcall-entry'))
    sam.submit(page.get_by_role('button', name='Start roll call'))
    total = page.locator('.chkm-rollcall-total')
    n = expected(total)
    assert n >= 2 and 'Missing: %d' % n in total.inner_text()

    jordan = visitor('phone', user='jordan')
    other = jordan.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
    assert other.locator('.chkm-rollcall-banner').is_visible(), 'everyone running check-in sees a roll call is on'
    jordan.submit(other.locator('.chkm-rollcall-banner a'))

    page.locator('.chkm-rollcall-person', has_text='Leo Diaz').locator('button').click()
    page.locator('.chkm-rollcall-total', has_text='Missing: %d' % (n - 1)).wait_for()
    assert page.locator('.chkm-rollcall-person', has_text='Leo Diaz').get_attribute('class').endswith('is-here')

    # The other phone picks up the tick on its own.
    other.locator('.chkm-rollcall-total', has_text='Missing: %d' % (n - 1)).wait_for(timeout=15000)
    other.locator('.chkm-rollcall-person', has_text='Leo Diaz').get_by_text('Here (Sam Okafor)').wait_for()

    # The other phone ticks the second child.
    other.locator('.chkm-rollcall-person', has_text='Sofia Diaz').locator('button').click()
    other.locator('.chkm-rollcall-total', has_text='Missing: %d' % (n - 2)).wait_for()

    jordan.submit(other.get_by_role('button', name='End roll call'))
    assert 'Last roll call ended at' in jordan.text() and '2 of %d accounted for' % n in jordan.text()
    logs = sql("SELECT action, details FROM wp_chkm_audit_log WHERE action LIKE 'rollcall_%' ORDER BY id")
    assert [r['action'] for r in logs] == ['rollcall_started', 'rollcall_ended']
    assert json.loads(logs[1]['details'])['accounted'] == 2
    sam.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
    assert not sam.page.locator('.chkm-rollcall-banner').count(), 'no banner once it ended'


def test_roll_call_offline_sends_its_ticks_later(visitor, fx):
    from test_quick_batch import set_setting
    set_setting('offline', '1')
    try:
        checked_in_diaz(visitor, fx)
        sam = visitor('phone', user='sam')
        page = sam.go('/checkmate/app/')
        page.wait_for_timeout(1500)  # The list is fetched and encrypted after the page loads.
        page = sam.go('/checkmate/app/?s=offline')
        page.get_by_role('button', name='Start roll call').click()
        total = page.locator('.chkm-rollcall-total')
        n = expected(total)
        assert n >= 2 and 'Missing: %d' % n in total.inner_text()
        page.locator('.chkm-rollcall-person', has_text='Leo Diaz').locator('button').click()
        assert 'Missing: %d' % (n - 1) in total.inner_text()
        page.reload()
        assert 'Missing: %d' % (n - 1) in page.locator('.chkm-rollcall-total').inner_text(), 'ticks are kept on the device'
        page.get_by_role('button', name='End roll call').click()
        page.get_by_text('Roll call ended').wait_for()

        sam.go('/checkmate/app/')
        page.wait_for_timeout(2000)  # Back online: the device sends what it kept.
        marks = sql("SELECT a.member_name FROM wp_chkm_rollcall_marks m JOIN wp_chkm_attendance a ON a.id = m.checkin_id")
        assert [m['member_name'] for m in marks] == ['Leo Diaz']
        assert len(sql("SELECT id FROM wp_chkm_rollcalls WHERE ended_at IS NULL")) == 1, 'the coordinator sees it on the roll call screen and ends it'
    finally:
        set_setting('offline', '0')
