"""A brand-new account is told what to do first: set up the household."""
import re

from conftest import sql, mail_log


def last_code(email):
    for message in reversed(mail_log().split('-----\n')):
        if 'TO: ' + email in message:
            m = re.search(r'\b(\d{6})\b', message)
            return m.group(1) if m else None
    return None


def test_new_account_starts_by_setting_up_the_household(visitor, fx):
    v = visitor('phone')
    page = v.go('/checkmate/%s/' % fx['sunday_key'])
    new = page.locator('.chkm-panel-new')
    new.locator('input[name=first_name]').fill('Noah')
    new.locator('input[name=last_name]').fill('Brooks')
    new.locator('input[name=email]').fill('noah.brooks@example.com')
    v.submit(new.get_by_role('button', name='Email me a code'))
    page.locator('input[name=code]').fill(last_code('noah.brooks@example.com'))
    v.submit(page.get_by_role('button', name='Continue'))

    page = v.go('/checkmate/app/')
    start = page.locator('.chkm-get-started')
    assert start.is_visible(), 'Home starts with what to do first'
    assert start.locator('[aria-current="step"]').inner_text().startswith('Set up your household')
    assert page.locator('.chkm-family-card').count() == 0, 'no pass while nobody is on it'
    assert v.go('/checkmate/account/').locator('.chkm-get-started').is_visible(), 'the account page says it too'

    page = v.go('/checkmate/app/')
    v.submit(page.locator('.chkm-get-started').get_by_role('button', name='Set up my household'))
    assert 's=household' in page.url
    assert 'Brooks household' in v.text()
    assert sql("SELECT h.household_name FROM wp_chkm_households h JOIN wp_users u ON u.ID = h.owner_user_id "
               "WHERE u.user_email = 'noah.brooks@example.com'") == [{'household_name': 'Brooks household'}]
    add = page.locator('details#chkm-add-person')
    assert add.get_attribute('open') is not None, 'the add-a-person form is open, first on the screen'

    page = v.go('/checkmate/app/')
    assert page.locator('.chkm-get-started').get_by_role('link', name='Add your family').is_visible()

    page = v.go('/checkmate/app/?s=household')
    form = page.locator('form:has(input[name=op][value=add_member])')
    form.locator('input[name=first_name]').fill('Ella')
    v.submit(form.get_by_role('button', name='Add'))

    page = v.go('/checkmate/app/')
    assert page.locator('.chkm-get-started').count() == 0, 'gone once someone is in the household'
    assert page.locator('.chkm-family-card').is_visible()
