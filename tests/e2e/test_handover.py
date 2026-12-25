"""A staff member hands their phone to a parent at the classroom door: the
phone becomes a kiosk for one activity, children checked in there count as
received, and the staff member's PIN brings their phone back. Also the
activity's door scan setting (off, optional, required)."""
from conftest import sql, fill_birthdate


def guest_form(page, first, last, age='6'):
    page.evaluate("document.querySelectorAll('details').forEach(d => d.open = true)")
    form = page.locator('form:has(input[value="chkm_checkin_guest"])')
    form.locator('input[name="people[0][first_name]"]').fill(first)
    form.locator('input[name="people[0][last_name]"]').fill(last)
    fill_birthdate(form, 0, age)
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
    # Choosing the room saves it: no Set button to find.
    with page.expect_navigation():
        page.locator('select[name=room_id]').select_option(str(fx['rooms']['Elementary']))
    page.wait_for_load_state('networkidle')
    assert page.locator('select[name=room_id]').input_value() == str(fx['rooms']['Elementary'])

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


def test_lobby_kiosk_qr_then_door_scan_of_the_parents_phone(visitor, fx):
    sql("UPDATE wp_chkm_events SET door_check = 1 WHERE id = %d" % fx['sunday'])
    staff = visitor('tablet', user='sam')
    page = staff.go('/checkmate/app/?s=station')
    page.locator('summary', has_text='Make this device a station').click()
    form = page.locator('form:has(input[value=make_station])')
    form.locator('select[name=event_id]').select_option(str(fx['sunday']))
    form.locator('input[name=label]').fill('Lobby kiosk')
    form.locator('input[name=pin]').fill('5555')
    form.locator('input[name=pin2]').fill('5555')
    staff.submit(form.get_by_role('button', name='Make this device a station'))
    kiosk = staff.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
    own = kiosk.locator('.chkm-own-phone')
    assert own.is_visible() and own.locator('svg').count() == 1, 'the kiosk offers check-in on your own phone'

    # The parent scans it: the activity's page, no account.
    parent = visitor('phone')
    page = parent.go('/checkmate/%s/' % fx['sunday_key'])
    page.locator('summary', has_text='without an account').click()
    parent.submit(guest_form(page, 'Kai', 'Kiosk').get_by_role('button', name='Check in', exact=True))
    door_qr = page.locator('.chkm-door-qr')
    assert door_qr.is_visible() and door_qr.locator('svg').count() == 1, 'the phone shows a code for the door'
    assert door_status('Kai Kiosk')['door_status'] == 'waiting'
    code = door_qr.locator('.chkm-door-code').inner_text().strip()
    assert code.startswith('DOOR-'), 'the door code is not the pickup code'

    # At the door, staff scan (or type) the code and receive Kai.
    door = visitor('phone', user='jordan')
    page = door.go('/checkmate/app/?s=checkin&event=%d&mode=serve' % fx['sunday'])
    page.locator('details.chkm-other-ways').evaluate('d => d.open = true')  # Typing a code, under Scan's fallback.
    form = page.locator('form:has(input[name=code][type=text])').first
    form.locator('input[name=code]').fill(code)
    door.submit(form.locator('button[type=submit]'))
    door.submit(page.get_by_role('button', name='Verify and let in').first)
    assert door_status('Kai Kiosk')['door_status'] == 'verified'
    assert '1 child verified at the door.' in door.text()
    assert 'timed out' not in door.text(), 'the used-up code is not an error'

    # The same code no longer works: a photo of it can't let anyone in again.
    page = door.go('/checkmate/app/?s=checkin&event=%d&mode=serve' % fx['sunday'])
    page.locator('details.chkm-other-ways').evaluate('d => d.open = true')  # Typing a code, under Scan's fallback.
    form = page.locator('form:has(input[name=code][type=text])').first
    form.locator('input[name=code]').fill(code)
    door.submit(form.locator('button[type=submit]'))
    assert page.get_by_role('button', name='Verify and let in').count() == 0
    assert "couldn't find that code" in page.content() or 'find that code' in page.inner_text('body')


def test_signing_in_again_ends_the_hand_over_even_when_its_cookie_comes_back(visitor, fx):
    """Coming back from Google's sign-in, the SameSite=Strict hand-over cookie
    is not sent, so it can't be cleared then; on the next page it is sent
    again. That kept the phone signed out: a sign-in loop (Android, 2026-12-13)."""
    v = visitor('phone', user='sam')
    page = v.go('/checkmate/app/?s=handover&event=%d' % fx['sunday'])
    page.evaluate("document.querySelectorAll('details').forEach(d => d.open = true)")
    page.fill('input[name=pin]', '2468')
    page.fill('input[name=pin2]', '2468')
    v.submit(page.get_by_role('button', name='Hand to a parent now'))
    assert page.locator('.chkm-app-back-staff').is_visible(), 'kiosk'

    kept = [c for c in v.context.cookies() if c['name'] == 'chkm_handover']
    assert kept, 'hand-over cookie set'
    # Sign in again as if from Google: the request does not carry the cookie.
    v.context.clear_cookies()
    v.login('sam')
    v.context.add_cookies(kept)

    page = v.go('/checkmate/app/')
    assert page.locator('.chkm-app-back-staff').count() == 0, 'not a kiosk any more'
    assert page.locator('.chkm-app-nav').is_visible(), 'signed in, staff app'
    assert not [c for c in v.context.cookies() if c['name'] == 'chkm_handover'], 'stale hand-over cookie cleared'
