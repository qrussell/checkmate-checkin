"""Offline check-out on a staff device: a pickup code offers only the names it
works for; someone only on the pickup list is recorded as not verified."""
from conftest import sql
from test_pickup_person import checked_in_diaz, last_checkout
from test_quick_batch import set_setting


def test_offline_check_out_offers_only_verified_names(visitor, fx):
    set_setting('offline', '1')
    sql("INSERT INTO wp_chkm_authorized_adults (household_id, name, relationship, created_at) VALUES (%d, 'Rosa Diaz', 'Grandmother', NOW())" % fx['diaz'])
    try:
        checked_in_diaz(visitor, fx)
        code = sql("SELECT pickup_code FROM wp_chkm_attendance WHERE household_id = %d AND event_id = %d AND action = 'check_in' ORDER BY id DESC LIMIT 1" % (fx['diaz'], fx['sunday']))[0]['pickup_code']
        staff = visitor('phone', user='sam')
        page = staff.go('/checkmate/app/')
        page.wait_for_timeout(1500)  # The list is fetched and encrypted after the page loads.
        page = staff.go('/checkmate/app/?s=offline')
        page.locator('input[name="pickup"]').fill(code)
        page.locator('input[name="pickup"]').locator('xpath=ancestor::label/following-sibling::button[1]').click()
        pick = page.locator('select[name="signature_pick"]')
        pick.wait_for()
        assert pick.locator('option').all_inner_texts() == ['Maria Diaz', 'Rosa Diaz']
        assert pick.locator('optgroup option').all_inner_texts() == ['Rosa Diaz'], 'she was never verified'
        assert pick.input_value() == 'Maria Diaz'
        note = page.get_by_text('This person is not verified')
        assert not note.is_visible()
        pick.select_option('Rosa Diaz')
        assert note.is_visible()
        page.get_by_role('button', name='Check out', exact=True).last.click()
        page.get_by_text('Checked out: ').wait_for()

        staff.go('/checkmate/app/')
        page.wait_for_timeout(1500)
        assert last_checkout('Leo Diaz') == 'Rosa Diaz (name not verified)'
    finally:
        sql("DELETE FROM wp_chkm_authorized_adults WHERE household_id = %d AND name = 'Rosa Diaz'" % fx['diaz'])
        set_setting('offline', '0')
