"""Children who live in two households: shared by invite, checked in by
either household, both parents may pick up, every household's restrictions
apply, and either household can stop sharing."""
import re

from conftest import mail_log, sql
from test_pickup_person import last_checkout
from test_quick_batch import check_out_diaz, wp


def make_carlos():
    wp("if ( ! get_user_by( 'login', 'carlos' ) ) { wp_insert_user( array( 'user_login' => 'carlos', 'user_pass' => 'carlospass', "
       "'user_email' => 'carlos@example.com', 'first_name' => 'Carlos', 'last_name' => 'Ruiz', 'display_name' => 'Carlos Ruiz', 'role' => 'chkm_member' ) ); }")


def test_children_shared_between_two_households(visitor, fx):
    make_carlos()
    leo = fx['members']['Leo']
    try:
        check_out_diaz(fx)
        maria = visitor('phone', user='maria')
        page = maria.go('/checkmate/app/?s=household')
        page.locator('#chkm-second-homes summary', has_text='Share children').click()
        form = page.locator('form:has(input[name="op"][value="invite_home"])')
        form.locator('label', has_text='Sofia Diaz').locator('input').uncheck()
        form.locator('input[name="email"]').fill('carlos@example.com')
        maria.submit(form.get_by_role('button', name='Send invite'))
        assert 'Invite sent' in maria.text()
        link = re.findall(r'https?://\S+chkm_invite=\w+', [m for m in mail_log().split('-----') if 'TO: carlos@example.com' in m][-1])[0]

        carlos = visitor('phone', user='carlos')
        page = carlos.go(link.replace(fx['url'].rstrip('/'), ''))
        assert 'invited you to add Leo Diaz to your own household' in carlos.text()
        carlos.submit(page.get_by_role('button', name='Join'))
        assert 'the children are now also in your household' in carlos.text()
        home = sql("SELECT id FROM wp_chkm_households WHERE owner_user_id = (SELECT ID FROM wp_users WHERE user_login = 'carlos')")[0]['id']

        page = carlos.go('/checkmate/app/?s=household')
        assert 'Leo Diaz also lives here. Diaz family keeps their details.' in carlos.text()
        assert 'Sofia' not in page.locator('#chkm-second-homes').inner_text()

        # Carlos checks Leo in with his own household.
        page = carlos.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
        form = page.locator('form:has(input[value="chkm_checkin_account"])')
        form.locator('label.chkm-person-choice', has_text='Leo').locator('input').check()
        carlos.submit(form.locator('button[value="check_in"]'))
        row = sql("SELECT household_id, pickup_code FROM wp_chkm_attendance WHERE member_id = %d AND action = 'check_in' ORDER BY id DESC LIMIT 1" % leo)[0]
        assert int(row['household_id']) == int(home)

        # Maria's restriction applies to Carlos's check-in, and Maria may pick up.
        wp("chkm_request_restriction( %d, 'Tom Brown', '', 'Court order' );" % fx['diaz'])
        staff = visitor('phone', user='sam')
        page = staff.go('/checkmate/app/?s=checkin&event=%d&chkm_view=checkout' % fx['sunday'])
        page.evaluate("document.querySelectorAll('details').forEach(d => d.open = true)")
        item = page.locator('.chkm-roster-item', has_text='Leo Diaz').first
        assert 'Tom Brown' in item.inner_text()
        options = item.locator('select[name="signature_pick"] option').all_inner_texts()
        assert any(o.startswith('Carlos Ruiz') for o in options), options
        assert any(o.startswith('Maria Diaz') for o in options), options
        item.locator('select[name="signature_pick"]').select_option(label=[o for o in options if o.startswith('Maria Diaz')][0])
        item.locator('input[name="pickup_code"]').fill(row['pickup_code'])
        if item.locator('input[name="override_block"]').count():
            item.locator('input[name="override_block"]').check()
        staff.submit(item.get_by_role('button', name='Check out').last)
        assert last_checkout('Leo Diaz').startswith('Maria Diaz'), last_checkout('Leo Diaz')

        # Maria stops sharing; Carlos no longer sees Leo.
        page = maria.go('/checkmate/app/?s=household')
        maria.submit(page.locator('#chkm-second-homes li', has_text='Leo Diaz').get_by_role('button', name='Stop sharing'))
        assert 'no longer shared' in maria.text()
        carlos.go('/checkmate/app/?s=household')
        assert 'Leo Diaz' not in carlos.text()
        logged = [r['action'] for r in sql("SELECT action FROM wp_chkm_audit_log WHERE object_type = 'household' AND object_id = %d AND action LIKE 'second_home%%' ORDER BY id" % fx['diaz'])]
        assert logged[-3:] == ['second_home_invited', 'second_home_added', 'second_home_stopped']
    finally:
        sql("DELETE FROM wp_chkm_member_homes WHERE member_id = %d" % leo)
        sql("DELETE FROM wp_chkm_authorized_adults WHERE name = 'Tom Brown'")
        check_out_diaz(fx)
