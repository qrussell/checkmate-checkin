"""Who picks up a guest's child: the adult who checked in, the other parent or
guardian they named, or one a coordinator checks; and card numbers follow the
same names."""
from conftest import pickup_code_in, sql
from test_checkin import guest_check_in
from test_pickup_person import last_checkout


def check_out_card(v, fx, child):
    page = v.go('/checkmate/app/?s=checkin&event=%d&chkm_view=checkout' % fx['sunday'])
    page.evaluate("document.querySelectorAll('details').forEach(d => d.open = true)")
    return page.locator('.chkm-roster-item', has_text=child).first


def test_the_other_parent_a_guest_named_can_pick_up(visitor, fx):
    code = pickup_code_in(guest_check_in(visitor('phone'), fx, 'Nora', 'Wells', 'Beth Wells', '5125550181', other='Ryan Wells'))
    staff = visitor('phone', user='sam')
    item = check_out_card(staff, fx, 'Nora Wells')
    pick = item.locator('select[name="signature_pick"]')
    assert pick.locator('option').all_inner_texts() == ['Beth Wells (checked them in)', 'Ryan Wells (other parent or guardian)']
    pick.select_option('Ryan Wells')
    item.locator('input[name="pickup_code"]').fill(code)
    staff.submit(item.get_by_role('button', name='Check out').last)
    assert last_checkout('Nora Wells') == 'Ryan Wells (by Sam Okafor)'


def test_a_coordinator_checks_a_parent_the_guest_did_not_name(visitor, fx):
    guest_check_in(visitor('phone'), fx, 'Eli', 'Marsh', 'Joan Marsh', '5125550182')
    coordinator = visitor('phone', user='jordan')
    item = check_out_card(coordinator, fx, 'Eli Marsh')
    name = item.locator('input[name="signature"]')
    assert not name.is_visible()
    item.locator('select[name="signature_pick"]').select_option('other')
    name.fill('Dave Marsh')
    item.locator('input[name="other_parent_ok"]').check()
    coordinator.submit(item.get_by_role('button', name='Check out').last)
    signed = last_checkout('Eli Marsh')
    assert signed.startswith('Dave Marsh (other parent or guardian, photo ID checked by '), signed

    # Scanning the code offers it too.
    code = pickup_code_in(guest_check_in(visitor('phone'), fx, 'Ada', 'Marsh', 'Joan Marsh', '5125550183'))
    page = coordinator.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
    form = page.locator('form:has(input[value="chkm_checkin_code"]):has(input[name="code"]:not([type="hidden"]))').first
    form.evaluate("f => { for (let d = f.closest('details'); d; d = d.parentElement.closest('details')) d.open = true; }")
    form.locator('input[name="code"]').fill(code)
    coordinator.submit(form.locator('button[type="submit"]').last)
    page.locator('input[name="signature_pick"][value="other"]').check()
    page.locator('input[name="signature"]').fill('Dave Marsh')
    page.locator('input[name="other_parent_ok"]').check()
    coordinator.submit(page.get_by_role('button', name='Check out', exact=True))
    assert last_checkout('Ada Marsh') == signed


def test_a_card_goes_with_the_same_names(visitor, fx):
    ws = sql('SELECT id, modules, card_settings FROM wp_chkm_workspaces WHERE id = (SELECT workspace_id FROM wp_chkm_events WHERE id = %d)' % fx['sunday'])[0]
    guest_check_in(visitor('phone'), fx, 'Gus', 'Hale', 'Vera Hale', '5125550184')
    sql("UPDATE wp_chkm_attendance SET card_number = '77' WHERE member_name = 'Gus Hale' AND action = 'check_in'")
    sql("UPDATE wp_chkm_workspaces SET modules = '%s' WHERE id = %s" % (ws['modules'].replace(']', ',"cards"]'), ws['id']))
    try:
        staff = visitor('phone', user='sam')
        item = check_out_card(staff, fx, 'Gus Hale')
        assert item.locator('input[name="signature"]').count() == 0, 'no name can be typed'
        item.locator('input[name="pickup_code"]').fill('77')
        item.locator('select[name="signature_pick"]').evaluate("s => { s.options[0].value = 'Nina Neighbor'; }")
        staff.submit(item.get_by_role('button', name='Check out').last)
        assert 'Nina Neighbor is not on record' in staff.text()
        item = check_out_card(staff, fx, 'Gus Hale')
        item.locator('input[name="pickup_code"]').fill('77')
        staff.submit(item.get_by_role('button', name='Check out').last)
        assert last_checkout('Gus Hale') == 'Vera Hale (by Sam Okafor)'
    finally:
        sql("UPDATE wp_chkm_workspaces SET modules = '%s' WHERE id = %s" % (ws['modules'], ws['id']))
