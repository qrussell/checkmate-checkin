"""Loading feedback (assets/loading.js): the top bar, the busy button, one
send per form, the "Still working…" note and the reset on Back.

The page is kept from leaving, so what it shows while it waits can be
checked; one test sends a real check-in."""
from conftest import sql


# Let the page do everything it does on a tap, then stop the browser from
# actually leaving (a listener on window runs after CheckMate's own), and count
# what would have been sent.
HOLD = """() => {
    window.chkmSends = 0;
    window.addEventListener('submit', e => { window.chkmSends++; e.preventDefault(); });
    window.addEventListener('click', e => { if (e.target.closest('a[href]')) { e.preventDefault(); } });
}"""


def guest_form(v, fx, first):
    page = v.go('/checkmate/%s/' % fx['sunday_key'])
    page.locator('summary', has_text='without an account').click()
    form = page.locator('form:has(input[value="chkm_checkin_guest"])')
    form.locator('input[name="people[0][first_name]"]').fill(first)
    form.locator('input[name="people[0][last_name]"]').fill('Quick')
    form.locator('select[name="people[0][age]"]').select_option('6')
    form.locator('input[name="signature"]').fill('Pat Quick')
    form.locator('input[name="phone"]').fill('5125550177')
    return page, form


def test_check_in_shows_progress_and_sends_once(visitor, fx):
    v = visitor('phone')
    page, form = guest_form(v, fx, 'Ava')
    page.evaluate(HOLD)
    button = form.get_by_role('button', name='Check in', exact=True)
    button.click()

    page.wait_for_selector('.chkm-progress.is-on')
    page.wait_for_function('document.querySelector("form[data-chkm-busy] .is-busy[disabled]")')
    assert button.get_attribute('aria-busy') == 'true'
    assert page.locator('body').get_attribute('aria-busy') == 'true'
    assert page.locator('.chkm-busy-live').get_attribute('role') == 'status'
    page.wait_for_function("document.querySelector('.chkm-busy-live').textContent.includes('Loading')")

    # A second and third send of the same form are stopped.
    page.evaluate("() => { const f = document.querySelector('form[data-chkm-busy]'); f.requestSubmit(); f.requestSubmit(); }")
    assert page.evaluate('window.chkmSends') == 1, 'only one check-in is sent'


def test_check_in_still_sends_the_button_value(visitor, fx):
    """The busy button is disabled only after the form is read, so a real
    check-in goes through once and lands."""
    v = visitor('phone')
    page, form = guest_form(v, fx, 'Dee')
    button = form.get_by_role('button', name='Check in', exact=True)
    button.click()
    page.wait_for_load_state('networkidle')
    assert 'Checked in' in v.text()
    assert sql("SELECT COUNT(*) n FROM wp_chkm_attendance WHERE member_name = 'Dee Quick'")[0]['n'] == '1'


def test_slow_answer_shows_still_working_and_lets_them_retry(visitor, fx):
    v = visitor('phone')
    page, form = guest_form(v, fx, 'Ben')
    page.evaluate(HOLD)
    button = form.get_by_role('button', name='Check in', exact=True)
    button.click()
    note = page.locator('.chkm-busy-note')
    assert note.is_hidden()

    note.wait_for(state='visible', timeout=9000)
    assert 'Still working' in note.inner_text()
    page.wait_for_function("document.querySelector('.chkm-busy-live').textContent.includes('Still working')")
    assert button.is_enabled(), 'the button can be tapped again'
    assert form.get_attribute('data-chkm-busy') is None
    button.click()
    assert page.evaluate('window.chkmSends') == 2, 'a retry is sent'


def test_back_button_page_is_put_back(visitor, fx):
    v = visitor('phone')
    page, form = guest_form(v, fx, 'Cal')
    page.evaluate(HOLD)
    form.get_by_role('button', name='Check in', exact=True).click()
    page.wait_for_selector('.is-busy[disabled]')

    # What the browser does when it shows this page again from Back.
    page.evaluate("window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }))")
    page.wait_for_timeout(400)
    assert page.locator('.is-busy, [data-chkm-busy], [data-chkm-busy-disabled]').count() == 0
    assert page.locator('body').get_attribute('aria-busy') is None
    assert page.locator('.chkm-progress.is-on').count() == 0


def test_tapping_an_app_link_shows_the_bar(visitor, fx):
    v = visitor('phone', user='maria')
    page = v.go('/checkmate/app/')
    page.evaluate(HOLD)
    page.locator('.chkm-app-nav a:not([aria-current])').first.click()
    page.wait_for_selector('.chkm-progress.is-on')


def test_phone_links_and_same_page_jumps_show_no_bar(visitor, fx):
    v = visitor('phone')
    page = v.go('/checkmate/%s/' % fx['sunday_key'])
    page.evaluate('''() => {
        for (const href of ['tel:5125550100', '#top']) {
            const a = document.createElement('a');
            a.href = href;
            a.textContent = href;
            document.body.prepend(a);
        }
    }''')
    page.locator('a[href="tel:5125550100"]').click()
    page.locator('a[href="#top"]').click()
    page.wait_for_timeout(200)
    assert page.locator('.chkm-progress.is-on').count() == 0
