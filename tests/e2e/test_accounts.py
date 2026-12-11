"""A new family signs up with an emailed code on the activity's page and
checks their children in for the first time."""
import re

from conftest import sql, mail_log, pickup_code_in


def last_code(email):
    for message in reversed(mail_log().split('-----\n')):
        if 'TO: ' + email in message:
            m = re.search(r'\b(\d{6})\b', message)
            return m.group(1) if m else None
    return None


def test_new_family_signs_up_by_email_code_and_checks_in(visitor, fx):
    v = visitor('phone')
    activity = '/checkmate/%s/' % fx['sunday_key']
    page = v.go(activity)
    new = page.locator('.chkm-panel-new')
    assert new.is_visible(), "I'm new is shown first"
    new.locator('input[name=first_name]').fill('Rachel')
    new.locator('input[name=last_name]').fill('Hart')
    new.locator('input[name=email]').fill('rachel@example.com')
    v.submit(new.get_by_role('button', name='Email me a code'))
    assert 'chkm_ec=' in page.url, 'code step'

    code = last_code('rachel@example.com')
    assert code, 'code emailed'
    page.locator('input[name=code]').fill('000000' if code != '000000' else '111111')
    v.submit(page.get_by_role('button', name='Continue'))
    assert 'not right' in v.text(), 'wrong code refused'

    page.locator('input[name=code]').fill(code[:3] + ' ' + code[3:])
    v.submit(page.get_by_role('button', name='Continue'))
    assert page.url.startswith(fx['url'] + activity)
    assert 'Hi, Rachel' in v.text()
    caps = sql("SELECT m.meta_value FROM wp_usermeta m JOIN wp_users u ON u.ID = m.user_id "
               "WHERE u.user_email = 'rachel@example.com' AND m.meta_key = 'wp_capabilities'")
    assert 'chkm_member' in caps[0]['meta_value']

    form = page.locator('form.chkm-first-checkin')
    form.locator('input[name="people[0][first_name]"]').fill('Willa')
    form.locator('select[name="people[0][birthdate][m]"]').select_option('5')
    form.locator('select[name="people[0][birthdate][d]"]').select_option('2')
    form.locator('select[name="people[0][birthdate][y]"]').select_option('2019')
    form.locator('input[name=phone]').fill('(512) 555-0177')
    v.submit(form.get_by_role('button', name='Check in'))

    text = v.text()
    assert 'Checked in' in text and pickup_code_in(text)
    assert sql("SELECT room_id FROM wp_chkm_attendance WHERE member_name = 'Willa Hart'") == [{'room_id': str(fx['rooms']['Elementary'])}]

