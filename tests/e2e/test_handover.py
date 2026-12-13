"""A staff member hands their phone to a parent at the classroom door: the
phone becomes a kiosk for one activity, children checked in there count as
received, and the staff member's PIN brings their phone back. Also the
activity's door scan setting (off, optional, required)."""
from conftest import sql


def guest_form(page, first, last, age='6'):
    page.evaluate("document.querySelectorAll('details').forEach(d => d.open = true)")
    form = page.locator('form:has(input[value="chkm_checkin_guest"])')
    form.locator('input[name="people[0][first_name]"]').fill(first)
    form.locator('input[name="people[0][last_name]"]').fill(last)
    form.locator('select[name="people[0][age]"]').select_option(age)
    form.locator('input[name="signature"]').fill('Parent ' + last)
    form.locator('input[name="phone"]').fill('5125550188')
    return form


def door_status(name):
    rows = sql("SELECT door_status, verified_by_name FROM wp_chkm_attendance WHERE member_name = '%s' AND action = 'check_in' ORDER BY id DESC LIMIT 1" % name)
    return rows[0] if rows else None


def test_staff_hand_their_phone_to_a_parent_at_the_door(visitor, fx):
    sql("UPDATE wp_chkm_events SET door_check = 1 WHERE id = %d" % fx['sunday'])
    v = visitor('phone', user='sam')
    page = v.go('/checkmate/app/?s=checkin&event=%d&chkm_view=roster' % fx['sunday'])
    page.locator('select[name=room_id]').select_option(str(fx['rooms']['Elementary']))
    v.submit(page.locator('.chkm-door-bar button').first)

    page = v.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
    v.submit(page.locator('a', has_text='Hand to a parent'))
    assert 'Elementary' in v.text(), 'says which door the phone is at'
    page.evaluate("document.querySelectorAll('details').forEach(d => d.open = true)")  # Change my PIN, after the first time.
    page.fill('input[name=pin]', '2468')
    page.fill('input[name=pin2]', '2468')
    v.submit(page.get_by_role('button', name='Hand to a parent now'))

    # A kiosk for this activity only: no tabs, no account, nothing else.
    assert page.locator('.chkm-app-nav').count() == 0
    assert page.locator('.chkm-app-back-staff').is_visible()
    for path in ('/checkmate/app/?s=menu', '/checkmate/app/?s=checkin&event=%d&chkm_view=roster' % fx['sunday']):
        v.go(path)
        assert 'Sam Okafor' not in page.locator('main').inner_text()
        assert page.locator('.chkm-roster-item').count() == 0

    page = v.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
    v.submit(guest_form(page, 'Hugo', 'Hand').get_by_role('button', name='Check in', exact=True))
    assert 'hand the phone back' in v.text()
    assert door_status('Hugo Hand') == {'door_status': 'verified', 'verified_by_name': 'Sam Okafor'}, 'received at the door by Sam'

    v.submit(page.locator('.chkm-app-back-staff'))
    page.fill('input[name=pin]', '1111')
    v.submit(page.get_by_role('button', name='Back to staff').last)
    assert 'not right' in v.text()
    page.fill('input[name=pin]', '2468')
    v.submit(page.get_by_role('button', name='Back to staff').last)
    assert 'back in staff mode' in v.text()
    assert page.locator('.chkm-app-nav').is_visible()


def test_door_scan_optional_or_required(visitor, fx):
    try:
        sql("UPDATE wp_chkm_events SET door_check = 1 WHERE id = %d" % fx['sunday'])
        v = visitor('phone')
        page = v.go('/checkmate/%s/' % fx['sunday_key'])
        page.locator('summary', has_text='without an account').click()
        v.submit(guest_form(page, 'Rita', 'Required').get_by_role('button', name='Check in', exact=True))
        assert 'At the classroom door' in v.text(), 'required: the family is told to go through the door check'
        assert door_status('Rita Required')['door_status'] == 'waiting'

        sql("UPDATE wp_chkm_events SET door_check = 2 WHERE id = %d" % fx['sunday'])
        page = v.go('/checkmate/%s/' % fx['sunday_key'])
        page.locator('summary', has_text='without an account').click()
        v.submit(guest_form(page, 'Otto', 'Optional').get_by_role('button', name='Check in', exact=True))
        assert 'At the classroom door' not in v.text(), 'optional: no door step for the family'

        staff = visitor('phone', user='sam')
        roster = staff.go('/checkmate/app/?s=checkin&event=%d&chkm_view=roster' % fx['sunday'])
        roster.evaluate("document.querySelectorAll('details').forEach(d => d.open = true)")
        item = roster.locator('.chkm-roster-item', has_text='Otto Optional').first
        assert 'Not scanned at the door (optional)' in item.inner_text()
        assert item.get_by_role('button', name='Verify at the door').count() == 1, 'staff may still scan'
    finally:
        sql("UPDATE wp_chkm_events SET door_check = 1 WHERE id = %d" % fx['sunday'])
