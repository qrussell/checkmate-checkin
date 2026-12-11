"""Check-in and check-out on phones: a guest, a family by household code,
a signed-in parent, and staff checking children out with the pickup code."""
from conftest import sql, pickup_code_in


def guest_check_in(v, fx, first, last, parent, phone, age='6'):
    page = v.go('/checkmate/%s/' % fx['sunday_key'])
    page.locator('summary', has_text='without an account').click()
    form = page.locator('form:has(input[value="chkm_checkin_guest"])')
    form.locator('input[name="people[0][first_name]"]').fill(first)
    form.locator('input[name="people[0][last_name]"]').fill(last)
    form.locator('select[name="people[0][age]"]').select_option(age)
    form.locator('input[name="signature"]').fill(parent)
    form.locator('input[name="phone"]').fill(phone)
    v.submit(form.get_by_role('button', name='Check in', exact=True))
    return v.text()


def test_guest_checks_a_child_in_and_gets_a_pickup_code(visitor, fx):
    v = visitor('phone')
    text = guest_check_in(v, fx, 'Olivia', 'Hart', 'Rachel Hart', '(512) 555-0199')

    assert 'Checked in' in text
    assert 'Olivia Hart → Elementary' in text, 'a 6-year-old goes to Elementary'
    code = pickup_code_in(text)
    rows = sql("SELECT method, pickup_code, guest_phone, signature FROM wp_chkm_attendance WHERE member_name = 'Olivia Hart'")
    assert rows == [{'method': 'guest', 'pickup_code': code, 'guest_phone': '5125550199', 'signature': 'Rachel Hart'}]


def test_a_wrong_household_code_is_refused(visitor, fx):
    v = visitor('phone')
    page = v.go('/checkmate/%s/' % fx['sunday_key'])
    form = page.locator('form:has(input[value="chkm_checkin_code"])')
    form.locator('input[name="code"]').fill('ZZZZZ9')
    v.submit(form.locator('button[type=submit]'))
    assert 'Checked in' not in v.text()
    assert page.locator('.chkm-error, .chkm-alert').count() >= 1, 'an error is shown'


def test_signed_in_parent_checks_children_in_from_the_app(visitor, fx):
    v = visitor('phone', user='maria')
    page = v.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
    form = page.locator('form:has(input[value="chkm_checkin_account"])')
    for name in ('Leo', 'Sofia'):
        form.locator('label.chkm-person-choice', has_text=name).locator('input').check()
    v.submit(form.locator('button[value="check_in"]'))

    text = v.text()
    assert 'Leo Diaz' in text and 'Sofia Diaz' in text
    rows = sql("SELECT member_name, method, pickup_code, room_id FROM wp_chkm_attendance "
               "WHERE household_id = %d AND action = 'check_in' ORDER BY member_name" % fx['diaz'])
    assert [r['member_name'] for r in rows] == ['Leo Diaz', 'Sofia Diaz']
    assert rows[0]['pickup_code'] == rows[1]['pickup_code'] != '', 'one pickup code for the family'
    assert rows[0]['room_id'] == str(fx['rooms']['Elementary'])
    assert rows[1]['room_id'] == str(fx['rooms']['Nursery'])


def test_staff_check_out_needs_the_right_pickup_code(visitor, fx):
    guest = visitor('phone')
    code = pickup_code_in(guest_check_in(guest, fx, 'Noah', 'Brown', 'Chris Brown', '5125550142'))
    assert code

    staff = visitor('tablet', user='sam')
    roster = '/checkmate/app/?s=checkin&event=%d&chkm_view=roster' % fx['sunday']

    def check_out_noah(typed):
        page = staff.go(roster)
        page.evaluate("document.querySelectorAll('details').forEach(d => d.open = true)")
        item = page.locator('.chkm-roster-item', has_text='Noah Brown').first
        item.locator('input[name="pickup_code"]').fill(typed)
        signature = item.locator('input[name="signature"]')
        if signature.count():
            signature.fill('Chris Brown')
        staff.submit(item.get_by_role('button', name='Check out').last)

    check_out_noah('ZZZZ' if code != 'ZZZZ' else 'YYYY')
    assert sql("SELECT COUNT(*) n FROM wp_chkm_attendance WHERE member_name = 'Noah Brown' AND action = 'check_out'")[0]['n'] == '0'

    check_out_noah(code.lower())
    assert sql("SELECT COUNT(*) n FROM wp_chkm_attendance WHERE member_name = 'Noah Brown' AND action = 'check_out'")[0]['n'] == '1'
