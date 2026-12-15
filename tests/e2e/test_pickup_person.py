"""Staff check a child out from Who's here by picking who is picking up from
the family's parents and pickup people, or typing someone else."""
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
        assert options == ['Maria Diaz', 'Rosa Diaz (Grandmother)', 'Someone else…']
        assert pick.input_value() == 'Maria Diaz', 'the parent who dropped off is already chosen'
        other = item.locator('input[name="signature"]')
        assert not other.is_visible(), 'the name box waits for Someone else'

        # Leo goes home with his grandmother: untick Sofia, one pick, no typing.
        item.locator('label.chkm-person-choice', has_text='Sofia Diaz').locator('input').uncheck()
        pick.select_option('Rosa Diaz')
        no_code(item)
        staff.submit(item.get_by_role('button', name='Check out').last)
        assert last_checkout('Leo Diaz') == 'Rosa Diaz (by Sam Okafor)'
        assert last_checkout('Sofia Diaz') is None or 'Rosa' not in last_checkout('Sofia Diaz')

        # Sofia goes with a neighbour: Someone else, then the name.
        item = family_card(staff, fx)
        assert item.locator('input[name="checkin_ids[]"]').count() == 1, 'only Sofia is left'
        item.locator('select[name="signature_pick"]').select_option('other')
        other = item.locator('input[name="signature"]')
        assert other.is_visible()
        assert other.evaluate('el => el === document.activeElement'), 'the name box is ready to type in'
        other.fill('Nina Neighbor')
        no_code(item)
        staff.submit(item.get_by_role('button', name='Check out').last)
        assert last_checkout('Sofia Diaz') == 'Nina Neighbor (by Sam Okafor)'
    finally:
        sql("DELETE FROM wp_chkm_authorized_adults WHERE household_id = %d AND name = 'Rosa Diaz'" % fx['diaz'])


def test_staff_check_out_siblings_together(visitor, fx):
    checked_in_diaz(visitor, fx)
    staff = visitor('phone', user='sam')
    item = family_card(staff, fx)
    no_code(item)
    staff.submit(item.get_by_role('button', name='Check out').last)
    assert last_checkout('Leo Diaz') == last_checkout('Sofia Diaz') == 'Maria Diaz (by Sam Okafor)'
    assert 'Leo Diaz' in staff.text() and 'Sofia Diaz' in staff.text()
