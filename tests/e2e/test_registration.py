"""Signing up for an event ahead of time, and the waitlist once it is full."""
from conftest import sql, mail_log


def register(v, fx, people, contact, email):
    page = v.go('/checkmate/register/%s/' % fx['dinner_reg_key'])
    form = page.locator('form#chkm-register')
    for i, (first, last) in enumerate(people):
        if i:
            form.locator('.chkm-add-person').click()
        form.locator('input[name="people[%d][first_name]"]' % i).fill(first)
        form.locator('input[name="people[%d][last_name]"]' % i).fill(last)
    form.locator('input[name=contact_name]').fill(contact)
    form.locator('input[name=email]').fill(email)
    form.locator('textarea[name="answers[dietary_needs]"]').fill('Vegetarian')
    v.submit(form.locator('button[type=submit]').last)
    return sql("SELECT r.status, r.answers, COUNT(p.id) people FROM wp_chkm_registrations r "
               "JOIN wp_chkm_registration_people p ON p.registration_id = r.id "
               "WHERE r.email = '%s' GROUP BY r.id" % email)


def test_a_guest_registers_and_is_emailed_then_the_waitlist_takes_over(visitor, fx):
    rows = register(visitor('phone'), fx, [('Hannah', 'Reyes'), ('Tomas', 'Reyes')], 'Hannah Reyes', 'hannah@example.com')
    assert len(rows) == 1 and rows[0]['people'] == '2'
    assert rows[0]['status'] in ('confirmed', 'registered')
    assert 'Vegetarian' in rows[0]['answers']
    assert 'TO: hannah@example.com' in mail_log()

    # Capacity is 3: two places are taken, so a family of two is waitlisted.
    rows = register(visitor('phone'), fx, [('Wes', 'Lane'), ('Ada', 'Lane')], 'Wes Lane', 'wes@example.com')
    assert rows and 'wait' in rows[0]['status']
