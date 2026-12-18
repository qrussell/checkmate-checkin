"""Adding an activity to a calendar from the registration page."""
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
    sql("DELETE p FROM wp_chkm_registration_people p JOIN wp_chkm_registrations r ON r.id = p.registration_id WHERE r.email = 'pat@example.com'")
    sql("DELETE FROM wp_chkm_registrations WHERE email = 'pat@example.com'")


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
