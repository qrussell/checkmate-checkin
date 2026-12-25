"""Signing up for an event ahead of time, and the waitlist once it is full."""
import json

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


def camp_answers(email):
    rows = sql("SELECT p.first_name, p.answers, r.answers shared FROM wp_chkm_registration_people p "
               "JOIN wp_chkm_registrations r ON r.id = p.registration_id WHERE r.email = '%s' ORDER BY p.id" % email)
    return {r['first_name']: json.loads(r['answers'] or '{}') for r in rows}, json.loads(rows[0]['shared']) if rows else {}


def test_each_child_gets_their_own_answers(visitor, fx):
    v = visitor('phone')
    page = v.go('/checkmate/register/%s/' % fx['camp_reg_key'])
    form = page.locator('form#chkm-register')
    form.locator('input[name="people[0][first_name]"]').fill('Nia')
    form.locator('input[name="people[0][last_name]"]').fill('Brook')
    form.get_by_label('T-shirt size').select_option('S')
    form.get_by_label('Photos are OK').check()

    form.locator('.chkm-add-person').click()
    second = form.locator('.chkm-person-block').nth(1)
    assert second.get_by_label('T-shirt size').input_value() == '', 'the next child starts empty'
    assert not second.get_by_label('Photos are OK').is_checked()
    second.locator('input[name="people[1][first_name]"]').fill('Kofi')
    form.locator('input[name=contact_name]').fill('Tess Brook')
    form.locator('input[name=email]').fill('tess@example.com')
    form.get_by_label('Home church').fill('Grace')
    v.submit(form.locator('button[type=submit]').last)

    # Kofi's size is missing: the message is under Kofi, and nothing typed is lost.
    form = page.locator('form#chkm-register')
    first, second = form.locator('.chkm-person-block').nth(0), form.locator('.chkm-person-block').nth(1)
    assert first.locator('.chkm-error').count() == 0 and second.locator('.chkm-error').count() == 1
    assert first.get_by_label('T-shirt size').input_value() == 'S'
    assert first.get_by_label('Photos are OK').is_checked()
    second.get_by_label('T-shirt size').select_option('L')
    v.submit(form.locator('button[type=submit]').last)

    people, shared = camp_answers('tess@example.com')
    assert people['Nia']['t_shirt_size'] == 'S' and people['Kofi']['t_shirt_size'] == 'L'
    assert people['Nia']['photos_are_ok'] and not people['Kofi']['photos_are_ok']
    assert shared == {'home_church': 'Grace'}

    # Staff see whose answer is whose.
    admin = visitor('desktop', user='admin')
    page = admin.go('/wp-admin/admin.php?page=chkm-events&action=edit&event=%d' % fx['camp'])
    text = page.locator('tr', has_text='Tess Brook').first.inner_text()
    assert 'Nia: S' in text and 'Kofi: L' in text


def test_a_signed_in_parent_answers_for_each_child_ticked(visitor, fx):
    v = visitor('phone', user='maria')
    page = v.go('/checkmate/register/%s/' % fx['camp_reg_key'])
    form = page.locator('form#chkm-register')
    questions = {n: form.get_by_role('group', name=n + ' Diaz') for n in ('Leo', 'Sofia')}
    for name in ('Leo', 'Sofia'):
        box = form.locator('input[name="members[]"][value="%d"]' % fx['members'][name])
        box.uncheck()
        assert not questions[name].is_visible(), 'no questions for a child who is not coming'
        box.check()
        assert questions[name].is_visible()
    questions['Leo'].get_by_label('T-shirt size').select_option('M')
    questions['Sofia'].get_by_label('T-shirt size').select_option('S')
    v.submit(form.locator('button[type=submit]').last)

    people, _ = camp_answers('maria@example.com')
    assert {n: a['t_shirt_size'] for n, a in people.items()} == {'Leo': 'M', 'Sofia': 'S'}
