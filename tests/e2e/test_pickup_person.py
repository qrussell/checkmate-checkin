"""Staff check a child out from Who's here by picking who is picking up from
the family's parents and pickup people."""
from conftest import sql


def checked_in_diaz(visitor, fx):
    """Leo and Sofia Diaz checked in by Maria (once for the whole run)."""
    open_rows = sql("SELECT a.member_name FROM wp_chkm_attendance a WHERE a.event_id = %d AND a.household_id = %d AND a.action = 'check_in' "
                    "AND NOT EXISTS (SELECT 1 FROM wp_chkm_attendance b WHERE b.action = 'check_out' AND b.checkin_id = a.id)" % (fx['sunday'], fx['diaz']))
    names = {r['member_name'] for r in open_rows}
    want = [n for n in ('Leo', 'Sofia') if n + ' Diaz' not in names]
    if want:
        v = visitor('phone', user='maria')
        page = v.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
        form = page.locator('form:has(input[value="chkm_checkin_account"])')
        for name in want:
            form.locator('label.chkm-person-choice', has_text=name).locator('input').check()
        v.submit(form.locator('button[value="check_in"]'))


def last_checkout(name):
    rows = sql("SELECT signature FROM wp_chkm_attendance WHERE member_name = '%s' AND action = 'check_out' ORDER BY id DESC LIMIT 1" % name)
    return rows[0]['signature'] if rows else None


def no_code(item):
    box = item.locator('input[name="override"]')
    if box.count():
        box.check()


def test_whos_here_check_out_opens_the_family(visitor, fx):
    checked_in_diaz(visitor, fx)
    staff = visitor('phone', user='sam')
    page = staff.go('/checkmate/app/?s=checkin&event=%d&chkm_view=roster' % fx['sunday'])
    item = page.locator('.chkm-roster-item', has_text='Leo Diaz').first
    assert item.locator('summary.chkm-roster-head strong').inner_text() == 'Leo Diaz'
    out = item.locator('a', has_text='Check out')
    assert not out.is_visible(), 'a row starts folded: just the name'
    item.locator('summary.chkm-roster-head').click()
    staff.submit(out)
    assert 'chkm_view=checkout' in page.url
    family = page.locator('#chkm-out-%d' % fx['diaz'])
    assert family.locator('details').evaluate('d => d.open'), "the child's family opens, ready to check out"
    ticked = family.locator('input[name="checkin_ids[]"]:checked')
    assert ticked.count() == 2, 'brothers and sisters are ticked together'


def family_card(staff, fx):
    page = staff.go('/checkmate/app/?s=checkin&event=%d&chkm_view=checkout' % fx['sunday'])
    item = page.locator('#chkm-out-%d' % fx['diaz'])
    item.locator('details.chkm-roster-row').evaluate('d => d.open = true')
    return item


def test_staff_pick_who_is_picking_up(visitor, fx):
    sql("INSERT INTO wp_chkm_authorized_adults (household_id, name, relationship, created_at) VALUES (%d, 'Rosa Diaz', 'Grandmother', NOW())" % fx['diaz'])
    try:
        checked_in_diaz(visitor, fx)
        staff = visitor('phone', user='sam')
        item = family_card(staff, fx)
        pick = item.locator('select[name="signature_pick"]')
        assert pick.is_visible()
        options = pick.locator('option').all_inner_texts()
        assert options == ['Maria Diaz', 'Rosa Diaz (Grandmother)']
        assert pick.input_value() == 'Maria Diaz', 'the parent who dropped off is already chosen'
        assert item.locator('input[name="signature"]').count() == 0, 'no name can be typed: it must be on record'

        # No code: Rosa is on the list but not verified, so staff can't let her.
        item.locator('label.chkm-person-choice', has_text='Sofia Diaz').locator('input').uncheck()
        pick.select_option('Rosa Diaz')
        no_code(item)
        staff.submit(item.get_by_role('button', name='Check out').last)
        assert 'not verified yet' in staff.text()

        # A coordinator who checked her ID can, this once.
        coordinator = visitor('phone', user='jordan')
        item = family_card(coordinator, fx)
        item.locator('label.chkm-person-choice', has_text='Sofia Diaz').locator('input').uncheck()
        item.locator('select[name="signature_pick"]').select_option('Rosa Diaz')
        no_code(item)
        coordinator.submit(item.get_by_role('button', name='Check out').last)
        assert last_checkout('Leo Diaz').startswith('Rosa Diaz (no code, photo ID checked by ')
        assert not sql("SELECT id FROM wp_chkm_authorized_adults WHERE name = 'Rosa Diaz' AND verified_ws <> ''"), 'only this once'
        assert last_checkout('Sofia Diaz') is None or 'Rosa' not in last_checkout('Sofia Diaz')

        # Sofia goes with her mother, who lost the code: any staff check her ID.
        item = family_card(staff, fx)
        assert item.locator('input[name="checkin_ids[]"]').count() == 1, 'only Sofia is left'
        item.locator('select[name="signature_pick"]').select_option('Maria Diaz')
        no_code(item)
        # A name slipped past the list is refused too.
        item.locator('select[name="signature_pick"]').evaluate("s => { s.options[0].value = 'Nina Neighbor'; }")
        staff.submit(item.get_by_role('button', name='Check out').last)
        assert 'Nina Neighbor is not on record to pick up this child' in staff.text()
        item = family_card(staff, fx)
        no_code(item)
        staff.submit(item.get_by_role('button', name='Check out').last)
        assert last_checkout('Sofia Diaz') == 'Maria Diaz (no code, photo ID checked by Sam Okafor)'
    finally:
        sql("DELETE FROM wp_chkm_authorized_adults WHERE household_id = %d AND name = 'Rosa Diaz'" % fx['diaz'])


def test_staff_check_out_siblings_together(visitor, fx):
    checked_in_diaz(visitor, fx)
    staff = visitor('phone', user='sam')
    item = family_card(staff, fx)
    no_code(item)
    staff.submit(item.get_by_role('button', name='Check out').last)
    assert last_checkout('Leo Diaz') == last_checkout('Sofia Diaz') == 'Maria Diaz (no code, photo ID checked by Sam Okafor)'
    assert 'Leo Diaz' in staff.text() and 'Sofia Diaz' in staff.text()


def test_someone_on_the_pickup_list_needs_a_coordinator_or_a_shared_code(visitor, fx):
    sql("INSERT INTO wp_chkm_authorized_adults (household_id, name, relationship, created_at) VALUES (%d, 'Rosa Diaz', 'Grandmother', NOW())" % fx['diaz'])
    try:
        checked_in_diaz(visitor, fx)
        code = sql("SELECT pickup_code FROM wp_chkm_attendance WHERE household_id = %d AND event_id = %d AND action = 'check_in' ORDER BY id DESC LIMIT 1" % (fx['diaz'], fx['sunday']))[0]['pickup_code']

        def scan(user):
            v = visitor('phone', user=user)
            page = v.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
            form = page.locator('form:has(input[value="chkm_checkin_code"]):has(input[name="code"]:not([type="hidden"]))').first
            form.evaluate("f => { for (let d = f.closest('details'); d; d = d.parentElement.closest('details')) d.open = true; }")
            form.locator('input[name="code"]').fill(code)
            v.submit(form.locator('button[type="submit"]').last)
            return v, page

        # Staff see her on the list, but can't choose her on the family's code.
        staff, page = scan('sam')
        assert page.locator('input[name="signature_pick"][value="Rosa Diaz"]').is_disabled()
        assert page.locator('input[name="signature_pick"][value="Maria Diaz"]').is_enabled()
        assert page.locator('input[name="verify_pickup"]').count() == 0

        # Nor from the Check out list.
        item = family_card(staff, fx)
        item.locator('select[name="signature_pick"]').select_option('Rosa Diaz')
        item.locator('input[name="pickup_code"]').fill(code)
        staff.submit(item.get_by_role('button', name='Check out').last)
        assert 'not verified yet' in staff.text()

        # A coordinator checks her ID and verifies her while checking Leo out.
        coordinator, page = scan('jordan')
        page.locator('label.chkm-person-choice', has_text='Sofia Diaz').locator('input').uncheck()
        page.locator('input[name="signature_pick"][value="Rosa Diaz"]').check()
        coordinator.submit(page.get_by_role('button', name='Check out', exact=True))
        assert 'tick that you verify them' in coordinator.text()
        page.locator('label.chkm-person-choice', has_text='Sofia Diaz').locator('input').uncheck()
        page.locator('input[name="signature_pick"][value="Rosa Diaz"]').check()
        page.locator('input[name="verify_pickup"]').check()
        coordinator.submit(page.get_by_role('button', name='Check out', exact=True))
        assert 'Checked out' in coordinator.text()
        assert last_checkout('Leo Diaz') == 'Rosa Diaz'

        # From now on the family's code works for her, for any staff.
        staff, page = scan('sam')
        page.locator('input[name="signature_pick"][value="Rosa Diaz"]').check()
        staff.submit(page.get_by_role('button', name='Check out', exact=True))
        assert last_checkout('Sofia Diaz') == 'Rosa Diaz'

        # The Families tab shows it, and takes it back.
        page = coordinator.go('/checkmate/app/?s=workspaces&action=edit&workspace=%d&tab=families' % int(sql('SELECT workspace_id FROM wp_chkm_events WHERE id = %d' % fx['sunday'])[0]['workspace_id']))
        row = page.locator('.chkm-family-pickup', has_text='Rosa Diaz')
        assert 'verified' in row.inner_text()
        coordinator.submit(row.get_by_role('button', name='Remove verification: Rosa Diaz'))
        assert 'only with a shared code' in page.locator('.chkm-family-pickup', has_text='Rosa Diaz').inner_text()
    finally:
        sql("DELETE FROM wp_chkm_authorized_adults WHERE household_id = %d AND name = 'Rosa Diaz'" % fx['diaz'])
