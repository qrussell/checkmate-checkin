"""Not allowed to pick up belongs to staff: a parent asks, it works at once,
a coordinator confirms or removes it, and every change is logged and told."""
from conftest import mail_log, sql
from test_pickup_person import checked_in_diaz


def families_tab(fx):
    ws = int(sql('SELECT workspace_id FROM wp_chkm_events WHERE id = %d' % fx['sunday'])[0]['workspace_id'])
    return '/checkmate/app/?s=workspaces&action=edit&workspace=%d&tab=families' % ws


def test_a_parent_asks_and_a_coordinator_confirms(visitor, fx):
    try:
        maria = visitor('phone', user='maria')
        page = maria.go('/checkmate/app/?s=household')
        page.locator('summary', has_text='Add someone who may not pick up').click()
        form = page.locator('form:has(input[name="op"][value="add_blocked"])')
        form.locator('input[name="name"]').fill('Tom Brown')
        form.locator('input[name="relationship"]').fill('former partner')
        form.locator('input[name="block_note"]').fill('Court order of March 3')
        maria.submit(form.get_by_role('button', name='Add'))
        assert 'a coordinator will review it' in maria.text()
        row = page.locator('.chkm-blocked li', has_text='Tom Brown')
        assert 'Waiting for a coordinator to review' in row.inner_text()
        assert row.get_by_role('button', name='Withdraw').count() == 1, 'her own request, not reviewed yet'

        # Logged, and the coordinator is told.
        logged = sql("SELECT action FROM wp_chkm_audit_log WHERE object_type = 'household' AND object_id = %d ORDER BY id DESC LIMIT 1" % fx['diaz'])
        assert logged[0]['action'] == 'restriction_requested'
        told = [m for m in mail_log().split('-----') if 'Change to who may not pick up' in m and 'Tom Brown' in m]
        assert any('TO: jordan@example.com' in m for m in told), told

        # It works at once: staff see it at check-out.
        checked_in_diaz(visitor, fx)
        staff = visitor('phone', user='sam')
        page = staff.go('/checkmate/app/?s=checkin&event=%d&chkm_view=checkout' % fx['sunday'])
        page.evaluate("document.querySelectorAll('details').forEach(d => d.open = true)")
        assert 'Tom Brown (former partner): Court order of March 3' in staff.text()

        # The coordinator confirms it on the Families tab.
        jordan = visitor('desktop', user='jordan')
        page = jordan.go(families_tab(fx))
        item = page.locator('.chkm-family-restriction', has_text='Tom Brown')
        assert 'not reviewed yet' in item.inner_text()
        jordan.submit(item.get_by_role('button', name='Confirm restriction: Tom Brown'))
        assert 'confirmed' in page.locator('.chkm-family-restriction', has_text='Tom Brown').inner_text()

        # Now the parent can't take it off.
        page = maria.go('/checkmate/app/?s=household')
        row = page.locator('.chkm-blocked li', has_text='Tom Brown')
        assert 'Confirmed by a coordinator' in row.inner_text()
        assert row.get_by_role('button', name='Withdraw').count() == 0

        # Only the coordinator removes it, and Maria is told.
        page = jordan.go(families_tab(fx))
        jordan.submit(page.get_by_role('button', name='Remove restriction: Tom Brown'))
        assert page.locator('.chkm-family-restriction', has_text='Tom Brown').count() == 0
        actions = [r['action'] for r in sql("SELECT action FROM wp_chkm_audit_log WHERE object_type = 'household' AND object_id = %d AND action LIKE 'restriction%%' ORDER BY id" % fx['diaz'])]
        assert actions[-3:] == ['restriction_requested', 'restriction_confirmed', 'restriction_removed']
        assert 'took Tom Brown off the list' in mail_log()
    finally:
        sql("DELETE FROM wp_chkm_authorized_adults WHERE household_id = %d AND name = 'Tom Brown'" % fx['diaz'])


def test_a_parent_withdraws_their_own_request(visitor, fx):
    try:
        maria = visitor('phone', user='maria')
        page = maria.go('/checkmate/app/?s=household')
        page.locator('summary', has_text='Add someone who may not pick up').click()
        form = page.locator('form:has(input[name="op"][value="add_blocked"])')
        form.locator('input[name="name"]').fill('Ann Typo')
        maria.submit(form.get_by_role('button', name='Add'))
        maria.submit(page.locator('.chkm-blocked li', has_text='Ann Typo').get_by_role('button', name='Withdraw'))
        assert 'Withdrawn' in maria.text()
        assert not sql("SELECT id FROM wp_chkm_authorized_adults WHERE name = 'Ann Typo'")
    finally:
        sql("DELETE FROM wp_chkm_authorized_adults WHERE name = 'Ann Typo'")
