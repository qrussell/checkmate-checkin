"""Gaps found against other check-in services (2026-12-15): staff check out a
whole room at once, count heads without names, and follow up with
first-time guests on the Dashboard."""
import os
import re

from conftest import sql
from test_pickup_person import checked_in_diaz

SHOTS = os.environ.get('E2E_SHOTS', '')


def shot(page, name):
    if SHOTS:
        os.makedirs(SHOTS, exist_ok=True)
        page.screenshot(path=os.path.join(SHOTS, name + '.png'), full_page=True)


def open_diaz(fx):
    return sql("SELECT a.id, a.member_name FROM wp_chkm_attendance a WHERE a.event_id = %d AND a.household_id = %d AND a.action = 'check_in' "
               "AND NOT EXISTS (SELECT 1 FROM wp_chkm_attendance b WHERE b.action = 'check_out' AND b.checkin_id = a.id)" % (fx['sunday'], fx['diaz']))


def test_staff_check_out_a_whole_room(visitor, fx):
    checked_in_diaz(visitor, fx)
    staff = visitor('phone', user='sam')
    page = staff.go('/checkmate/app/?s=checkin&event=%d&chkm_view=roster' % fx['sunday'])
    staff.submit(page.locator('a.chkm-room-checkout-link'))
    assert 'chkm_view=endroom' in page.url
    names = page.locator('.chkm-room-checkout-list').inner_text()
    assert 'Leo Diaz' in names and 'Sofia Diaz' in names
    shot(page, 'room-checkout')

    # Without the tick the browser won't send it; the server says the same.
    button = page.locator('form.chkm-room-checkout-form button[type=submit]')
    assert re.search(r'Check out (all )?\d', button.inner_text())
    page.locator('form.chkm-room-checkout-form input[name=confirm]').check()
    staff.submit(button)
    assert 'chkm_view=roster' in page.url
    assert not open_diaz(fx), 'everyone listed is checked out'
    sig = sql("SELECT signature FROM wp_chkm_attendance WHERE member_name = 'Leo Diaz' AND action = 'check_out' ORDER BY id DESC LIMIT 1")[0]['signature']
    assert sig.startswith('Room check-out by ')
    log = sql("SELECT action FROM wp_chkm_audit_log WHERE action = 'room_checked_out'")
    assert log, 'written to the workspace Log'


def test_room_check_out_is_one_room_at_a_time_when_chosen(visitor, fx):
    checked_in_diaz(visitor, fx)
    rows = open_diaz(fx)
    room = sql("SELECT room_id FROM wp_chkm_attendance WHERE id = %s" % rows[0]['id'])[0]['room_id']
    staff = visitor('phone', user='sam')
    page = staff.go('/checkmate/app/?s=checkin&event=%d&chkm_view=endroom&chkm_room=%s' % (fx['sunday'], room))
    listed = page.locator('.chkm-room-checkout-list li').count()
    in_room = sql("SELECT COUNT(*) AS n FROM wp_chkm_attendance a WHERE a.event_id = %d AND a.room_id = %s AND a.action = 'check_in' "
                  "AND NOT EXISTS (SELECT 1 FROM wp_chkm_attendance b WHERE b.action = 'check_out' AND b.checkin_id = a.id)" % (fx['sunday'], room))[0]['n']
    assert listed == int(in_room)
    page.locator('form.chkm-room-checkout-form input[name=confirm]').check()
    staff.submit(page.locator('form.chkm-room-checkout-form button[type=submit]'))
    left = sql("SELECT COUNT(*) AS n FROM wp_chkm_attendance a WHERE a.event_id = %d AND a.room_id = %s AND a.action = 'check_in' "
               "AND NOT EXISTS (SELECT 1 FROM wp_chkm_attendance b WHERE b.action = 'check_out' AND b.checkin_id = a.id)" % (fx['sunday'], room))[0]['n']
    assert int(left) == 0


def test_headcount_counter_saves_and_replaces(visitor, fx):
    staff = visitor('phone', user='sam')
    page = staff.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
    staff.submit(page.locator('.chkm-headcount-entry a', has_text='Headcount'))
    assert 'chkm_view=headcount' in page.url
    page.fill('#chkm-hc-area', 'Sanctuary')
    for _ in range(3):
        page.locator('.chkm-counter-plus').click()
    page.locator('.chkm-counter-step').first.click()
    assert page.locator('#chkm-hc-count').input_value() == '2'
    staff.submit(page.get_by_role('button', name='Save count'))
    assert page.locator('.chkm-headcount-list').inner_text().count('Sanctuary') == 1
    page.fill('#chkm-hc-count', '41')
    staff.submit(page.get_by_role('button', name='Save count'))
    page.fill('#chkm-hc-area', 'Overflow')
    page.fill('#chkm-hc-count', '9')
    staff.submit(page.get_by_role('button', name='Save count'))
    rows = sql("SELECT area, head_count FROM wp_chkm_headcounts WHERE event_id = %d ORDER BY id" % fx['sunday'])
    assert [(r['area'], int(r['head_count'])) for r in rows] == [('Sanctuary', 41), ('Overflow', 9)]
    assert 'This session: 50 counted' in page.locator('.chkm-headcount h3').inner_text()
    shot(page, 'headcount')


def test_dashboard_shows_headcounts_came_back_and_follow_up(visitor, fx):
    checked_in_diaz(visitor, fx)
    coordinator = visitor('desktop', user='jordan')
    page = coordinator.go('/checkmate/app/?s=workspaces&action=edit&workspace=%d&tab=dashboard' % fx['kids_ws'])
    assert page.locator('h2', has_text='Headcounts').count() == 1
    assert re.search(r'\d+ of \d+ came back', page.locator('.chkm-came-back').inner_text())
    row = page.locator('table.chkm-followups tr', has_text='Leo Diaz')
    row.locator('select[name=status]').select_option('contacted')
    row.locator('input[name=note]').fill('Called Maria after church')
    coordinator.submit(row.get_by_role('button', name='Save'))
    assert 'Follow-up saved.' in page.content()
    saved = sql("SELECT status, note FROM wp_chkm_followups WHERE person_key = 'm%d'" % fx['members']['Leo'])
    assert saved and saved[0]['status'] == 'contacted' and saved[0]['note'] == 'Called Maria after church'
    row = page.locator('table.chkm-followups tr', has_text='Leo Diaz')
    assert row.locator('select[name=status]').input_value() == 'contacted'
    shot(page, 'dashboard-followup')
