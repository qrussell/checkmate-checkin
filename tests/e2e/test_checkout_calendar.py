"""Paying online with Stripe or PayPal, and adding an activity to a calendar."""
import os

from conftest import sql

SHOTS = os.environ.get('E2E_SHOTS', '')


def shot(page, name):
    if SHOTS:
        os.makedirs(SHOTS, exist_ok=True)
        page.screenshot(path=os.path.join(SHOTS, name + '.png'), full_page=True)


def register_pat(visitor, fx):
    guest = visitor('phone')
    page = guest.go('/checkmate/register/%s/' % fx['dinner_reg_key'])
    form = page.locator('form#chkm-register')
    form.locator('input[name="people[0][first_name]"]').fill('Pat')
    form.locator('input[name="people[0][last_name]"]').fill('Payer')
    form.locator('input[name=contact_name]').fill('Pat Payer')
    form.locator('input[name=email]').fill('pat@example.com')
    guest.submit(form.locator('button[type=submit]').last)
    return guest, page


def cleanup(fx):
    sql("UPDATE wp_chkm_events SET payment_method = 'link', price_cents = 0, payment_url = '' WHERE id = %d" % fx['dinner'])
    sql("DELETE p FROM wp_chkm_registration_people p JOIN wp_chkm_registrations r ON r.id = p.registration_id WHERE r.email = 'pat@example.com'")
    sql("DELETE FROM wp_chkm_registrations WHERE email = 'pat@example.com'")
    sql("DELETE FROM wp_options WHERE option_name = 'chkm_payment_settings'")


def test_stripe_settings_activity_choice_and_pay_button(visitor, fx):
    try:
        admin = visitor('desktop', user='admin')
        page = admin.go('/wp-admin/admin.php?page=chkm-settings')
        section = page.locator('form.chkm-payment-settings')
        section.locator('#chkm-stripe-secret').fill('sk_test_e2e_not_real')
        admin.submit(section.get_by_role('button', name='Save payment settings'))
        assert 'Payment settings saved.' in page.content()
        assert 'sk_test_e2e_not_real' not in page.content(), 'the key is never shown again'
        page.locator('#chkm-payments').scroll_into_view_if_needed()
        shot(page, 'payment-settings')

        page = admin.go('/wp-admin/admin.php?page=chkm-events&action=edit&event=%d' % fx['dinner'])
        page.locator('input[name=payment_method][value=stripe]').check()
        page.fill('#chkm-price', '12.50')
        admin.submit(page.get_by_role('button', name='Save activity'))
        row = sql("SELECT payment_method, price_cents FROM wp_chkm_events WHERE id = %d" % fx['dinner'])[0]
        assert row['payment_method'] == 'stripe' and int(row['price_cents']) == 1250
        page.locator('.chkm-payment-method').scroll_into_view_if_needed()
        shot(page, 'activity-payment-choice')

        guest, page = register_pat(visitor, fx)
        box = page.locator('#chkm-payment')
        assert '$12.50' in box.inner_text()
        assert box.get_by_role('button', name='Pay by card').count() == 1
        shot(page, 'registration-pay-by-card')

        # Stripe can't be reached from the test site: the person is told and it is logged.
        guest.submit(box.get_by_role('button', name='Pay by card'))
        assert 'chkm_pay=error' in page.url
        assert 'could not be opened' in page.locator('#chkm-payment').inner_text()
        assert sql("SELECT id FROM wp_chkm_audit_log WHERE action = 'payment_failed'")
    finally:
        cleanup(fx)


def test_add_to_calendar_links_and_file(visitor, fx):
    try:
        guest, page = register_pat(visitor, fx)
        links = page.locator('.chkm-add-calendar')
        assert links.count() == 1
        google = links.locator('a', has_text='Google Calendar').get_attribute('href')
        assert google.startswith('https://calendar.google.com/calendar/render?action=TEMPLATE')
        assert 'Family%20Dinner' in google
        ics_url = links.locator('a', has_text='.ics').get_attribute('href')
        response = page.request.get(ics_url)
        assert response.ok
        assert response.headers['content-type'].startswith('text/calendar')
        body = response.text()
        assert 'BEGIN:VEVENT' in body and 'SUMMARY:Family Dinner' in body
        links.scroll_into_view_if_needed()
        shot(page, 'registration-add-to-calendar')
    finally:
        cleanup(fx)
