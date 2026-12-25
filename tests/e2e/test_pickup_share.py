"""A parent shares a pickup code with someone by name: that person gets their
own code (by email when an email is given), staff see the name, the check-out
is recorded under it, and the person can be chosen again next time."""
import re

from conftest import mail_log, sql, pickup_pass_in, staff_scan_pass
from test_pickup_person import checked_in_diaz, last_checkout


def in_class(visitor, fx):
    """Leo and Sofia checked in and received at the door: My pass shows the pickup code."""
    checked_in_diaz(visitor, fx)
    sql("UPDATE wp_chkm_attendance SET door_status = 'verified' WHERE event_id = %d AND household_id = %d AND door_status = 'waiting'" % (fx['sunday'], fx['diaz']))


def share_with(v, name, email=''):
    page = v.go('/checkmate/app/?s=pass')
    box = page.locator('#chkm-share')
    new = box.locator('details.chkm-share-new')
    if not new.evaluate('d => d.open'):
        new.locator('> summary').click()
    form = box.locator('form.chkm-share-form')
    pick = form.locator('select[name="name_pick"]')
    saved = pick.locator('option').all_inner_texts() if pick.count() else []
    if name in saved:
        pick.select_option(name)
    else:
        if pick.count():
            pick.select_option('other')
        form.locator('input[name="name"]').fill(name)
        form.locator('input[name="email"]').fill(email)
    shown = form.locator('input[name="email"]').input_value()
    v.submit(form.get_by_role('button', name='Make their code'))
    card = page.locator('.chkm-share-person', has_text=name)
    return card.locator('.chkm-code-inline').inner_text().strip(), shown


def own_code(v):
    return v.go('/checkmate/app/?s=pass').locator('.chkm-family-qr-pickup > .chkm-code').first.inner_text().strip()


def use_code(v, fx, code):
    """Type a code in the check-in page's code box."""
    page = v.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
    form = page.locator('form:has(input[value="chkm_checkin_code"]):has(input[name="code"]:not([type="hidden"]))').first
    if not form.locator('input[name="code"]').is_visible():
        form.evaluate("f => { for (let d = f.closest('details'); d; d = d.parentElement.closest('details')) d.open = true; }")
    form.locator('input[name="code"]').fill(code)
    v.submit(form.locator('button[type="submit"]').last)
    return page


def test_share_by_name_and_email_then_staff_scan(visitor, fx):
    in_class(visitor, fx)
    maria = visitor('phone', user='maria')
    mine = own_code(maria)
    code, _ = share_with(maria, 'Rosa Lopez', 'rosa.lopez@example.org')
    assert re.fullmatch(r'[A-Z0-9]{6}', code) and code != mine
    assert 'Emailed' in maria.text()
    mail = mail_log()
    assert 'rosa.lopez@example.org' in mail and code in mail
    sent = maria.page.locator('.chkm-share-person', has_text='Rosa Lopez').locator('[data-chkm-share]').get_attribute('data-chkm-share')
    assert code in sent and 'Rosa Lopez' in sent and mine not in sent

    staff = visitor('phone', user='sam')
    page = use_code(staff, fx, code)
    assert 'shared with Rosa Lopez (from Maria Diaz)' in staff.text()
    assert page.locator('input[name="signature_pick"][value="Rosa Lopez"]').is_checked()
    staff.submit(page.get_by_role('button', name='Check out', exact=True))
    assert 'Checked out' in staff.text()
    assert last_checkout('Leo Diaz').startswith('Rosa Lopez')
    assert not sql("SELECT id FROM wp_chkm_authorized_adults WHERE name = 'Rosa Lopez'"), 'not on the lasting list'

    page = use_code(staff, fx, code)
    assert "couldn't find that code" in staff.text(), 'the code ended with the pickup'

    # Next time: her name is in the list and her email comes with it.
    in_class(visitor, fx)
    again, shown = share_with(maria, 'Rosa Lopez')
    assert shown == 'rosa.lopez@example.org'
    assert again != code


def test_staff_list_checks_the_name_and_a_stopped_code_fails(visitor, fx):
    in_class(visitor, fx)
    maria = visitor('phone', user='maria')
    code, _ = share_with(maria, 'Ben Park')
    staff = visitor('phone', user='sam')

    def family():
        page = staff.go('/checkmate/app/?s=checkin&event=%d&chkm_view=checkout&chkm_family=%d' % (fx['sunday'], fx['diaz']))
        item = page.locator('#chkm-out-%d' % fx['diaz'])
        return page, item

    page, item = family()
    assert 'Ben Park (from Maria Diaz)' in item.inner_text()
    pick = item.locator('select[name="signature_pick"]')
    assert pick.input_value() == '', 'staff must say who came'
    pick.select_option('Maria Diaz')
    item.locator('input[name="pickup_code"]').fill(code)
    staff.submit(item.get_by_role('button', name='Check out'))
    assert 'That code was shared with Ben Park only' in staff.text()

    page = maria.go('/checkmate/app/?s=pass')
    maria.submit(page.locator('.chkm-share-person', has_text='Ben Park').get_by_role('button', name='Stop sharing'))
    assert 'no longer works' in maria.text()
    page, item = family()
    assert 'Ben Park' not in item.inner_text()
    item.locator('input[name="pickup_code"]').fill(code)
    pick = item.locator('select[name="signature_pick"]')
    pick.select_option('Maria Diaz')
    staff.submit(item.get_by_role('button', name='Check out'))
    assert "That pickup code doesn't match" in staff.text()


def test_on_their_own_phone_the_name_is_fixed(visitor, fx):
    in_class(visitor, fx)
    maria = visitor('phone', user='maria')
    code, _ = share_with(maria, 'Tía Carmen Ruiz')
    guest = visitor('phone')
    key = sql('SELECT secret_key FROM wp_chkm_events WHERE id = %d' % fx['sunday'])[0]['secret_key']
    page = guest.go('/checkmate/%s/' % key)
    form = page.locator('form:has(input[value="chkm_checkin_code"]):has(input[name="code"]:not([type="hidden"]))').first
    form.evaluate("f => { for (let d = f.closest('details'); d; d = d.parentElement.closest('details')) d.open = true; }")
    form.locator('input[name="code"]').fill(code)
    guest.submit(form.locator('button[type="submit"]').last)
    assert 'This code is for Tía Carmen Ruiz' in guest.text()
    assert page.locator('input[name="signature"]').count() == 0
    guest.submit(page.get_by_role('button', name='Check out', exact=True))
    assert 'Checked out' in staff_scan_pass(visitor, fx, pickup_pass_in(guest.text()))
    assert last_checkout('Sofia Diaz') == 'Tía Carmen Ruiz (by Sam Okafor)'
