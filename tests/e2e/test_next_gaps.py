"""Gaps 4 to 7 of the 2026-12-15 comparison: background checks and training
dates, lesson notes and the parents' daily report, Planning Center / Breeze
sync settings."""
import os

from conftest import sql
from test_pickup_person import checked_in_diaz

SHOTS = os.environ.get('E2E_SHOTS', '')


def shot(page, name):
    if SHOTS:
        os.makedirs(SHOTS, exist_ok=True)
        page.screenshot(path=os.path.join(SHOTS, name + '.png'), full_page=True)


def test_background_checks_tab_and_warning_for_the_staff_member(visitor, fx):
    admin = visitor('desktop', user='admin')
    page = admin.go('/checkmate/app/?s=workspaces&action=edit&workspace=%d&tab=safety' % fx['kids_ws'])
    row = page.locator('table.chkm-clearances tr', has_text='Sam Okafor')
    assert 'Missing' in row.inner_text()
    shot(page, 'clearances-missing')

    staff = visitor('phone', user='sam')
    home = staff.go('/checkmate/app/')
    assert 'Kids Church:' in home.locator('.chkm-my-clearance').inner_text()

    details = row.locator('details').first
    details.locator('summary').click()
    details.locator('input[name=done]').fill('2025-01-10')
    details.locator('input[name=expires]').fill('2030-01-10')
    admin.submit(details.get_by_role('button', name='Save'))
    saved = sql("SELECT expires_on FROM wp_chkm_clearances WHERE kind = 'background' AND workspace_id = %d" % fx['kids_ws'])
    assert saved and str(saved[0]['expires_on']).startswith('2030-01-10')
    row = page.locator('table.chkm-clearances tr', has_text='Sam Okafor')
    assert 'Current' in row.inner_text()
    shot(page, 'clearances')
    assert sql("SELECT action FROM wp_chkm_audit_log WHERE action = 'clearance_saved'")


def test_lesson_and_note_reach_the_family_home(visitor, fx):
    checked_in_diaz(visitor, fx)
    staff = visitor('phone', user='sam')
    page = staff.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
    staff.submit(page.locator('a.chkm-lesson-entry, .chkm-lesson-entry a').first)
    assert 'chkm_view=lesson' in page.url
    rooms = page.locator('.chkm-lesson .chkm-chips a')
    if rooms.count():
        staff.submit(rooms.filter(has_text='Elementary'))
    page.fill('#chkm-lesson-title', 'Noah and the ark')
    page.fill('#chkm-lesson-body', 'We built an ark from boxes.')
    staff.submit(page.get_by_role('button', name='Save lesson'))
    leo = page.locator('.chkm-lesson-kids li', has_text='Leo Diaz')
    leo.locator('summary').click()
    leo.locator('select[name=kind]').select_option('meal')
    leo.locator('input[name=body]').fill('Ate all of the snack')
    staff.submit(leo.get_by_role('button', name='Add note'))
    assert sql("SELECT body FROM wp_chkm_child_notes WHERE body = 'Ate all of the snack'")
    shot(page, 'lesson-notes')

    parent = visitor('phone', user='maria')
    home = parent.go('/checkmate/app/')
    report = home.locator('details.chkm-day-report').first
    report.locator('summary').click()
    text = report.inner_text()
    assert 'Ate all of the snack' in text
    shot(home, 'family-day-report')


def test_sync_settings_keep_the_key_secret(visitor, fx):
    admin = visitor('desktop', user='admin')
    page = admin.go('/checkmate/app/?s=workspaces&action=edit&workspace=%d&tab=import' % fx['kids_ws'])
    section = page.locator('#chkm-sync')
    assert section.count() == 1
    page.locator('input[name=provider][value=breeze]').check()
    page.locator('input[name=breeze_sub]').fill('https://grace.breezechms.com/')
    page.locator('input[name=breeze_key]').fill('e2e-secret-key')
    page.locator('input[name=attendance]').check()
    admin.submit(page.locator('form:has(input[name=op][value=save]) button[type=submit]'))
    assert 'e2e-secret-key' not in page.content(), 'the key is never shown again'
    assert page.locator('input[name=breeze_sub]').input_value() == 'grace.breezechms.com'
    assert page.locator('input[name=attendance]').is_checked()
    shot(page, 'sync-settings')
    # Leave sync off for the other tests.
    page.locator('input[name=provider][value=""]').check()
    admin.submit(page.locator('form:has(input[name=op][value=save]) button[type=submit]'))
