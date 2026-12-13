"""A guest's pickup code: QR code on the done screen and in the email, where
the email went, fixing a mistyped address, and a download."""
from conftest import sql, mail_log


def guest_check_in(v, fx, first, last, email):
    page = v.go('/checkmate/%s/' % fx['sunday_key'])
    page.locator('summary', has_text='without an account').click()
    page.evaluate("document.querySelectorAll('details').forEach(d => d.open = true)")
    form = page.locator('form:has(input[value="chkm_checkin_guest"])')
    form.locator('input[name="people[0][first_name]"]').fill(first)
    form.locator('input[name="people[0][last_name]"]').fill(last)
    form.locator('select[name="people[0][age]"]').select_option('6')
    form.locator('input[name="signature"]').fill('Parent ' + last)
    form.locator('input[name="phone"]').fill('5125550177')
    if email:
        form.locator('input[name="email"]').fill(email)
    v.submit(form.get_by_role('button', name='Check in', exact=True))
    return page


def test_guest_fixes_a_mistyped_email_and_downloads_the_code(visitor, fx):
    v = visitor('phone')
    page = guest_check_in(v, fx, 'Remy', 'Typo', 'remy.typo@gmial.com')
    box = page.locator('.chkm-pickup').last
    code = box.locator('.chkm-code').inner_text().strip()
    assert box.locator('.chkm-pickup-qr svg').count() == 1, 'the pickup code has its QR code'
    if box.locator('.chkm-pickup-qr-later').count():
        assert not box.locator('.chkm-pickup-qr svg').is_visible(), 'one QR code at a time: the door code comes first'
    assert 'Sent to r…@gmial.com' in box.inner_text()
    assert 'screenshot' in box.inner_text()

    log = mail_log()
    mail = log[log.rindex('TO: remy.typo@gmial.com'):]
    assert code in mail and 'cid:chkm-qr' in mail, 'the email shows the QR code under the code'

    # The download is the QR code as a picture.
    link = box.locator('[data-chkm-pickup-download]')
    resp = page.request.get(link.get_attribute('href'))
    assert resp.status == 200 and resp.headers['content-type'] == 'image/png'
    assert resp.body()[:8] == b'\x89PNG\r\n\x1a\n'
    with page.expect_download() as dl:
        link.click()
    assert dl.value.suggested_filename == 'pickup-code-%s.png' % code.replace('-', '')

    # Fix the address: the code goes to the new one.
    box.locator('summary', has_text='Wrong address? Fix it').click()
    form = box.locator('form:has(input[value="chkm_pickup_resend"])')
    form.locator('input[name=email]').fill('remy.typo@gmail.com')
    v.submit(form.get_by_role('button', name='Send again'))
    box = page.locator('.chkm-pickup').last
    assert 'Sent. Check your inbox' in page.inner_text('body')
    assert 'Sent to r…@gmail.com' in box.inner_text()
    log = mail_log()
    assert code in log[log.rindex('TO: remy.typo@gmail.com'):]


def test_guest_without_email_can_have_the_code_emailed(visitor, fx):
    v = visitor('phone')
    page = guest_check_in(v, fx, 'Nia', 'Noemail', '')
    box = page.locator('.chkm-pickup').last
    assert 'Sent to' not in box.inner_text()
    box.locator('summary', has_text='Email me this code').click()
    form = box.locator('form:has(input[value="chkm_pickup_resend"])')
    form.locator('input[name=email]').fill('nia.noemail@example.com')
    v.submit(form.get_by_role('button', name='Send', exact=True))
    assert 'Sent to n…@example.com' in page.locator('.chkm-pickup').last.inner_text()
