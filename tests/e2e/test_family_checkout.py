"""A parent checks children out like they check in: tick who is going home
and tap Check out, which is always on screen. A parent who also serves sees
their own family's check-out in My family mode, not staff's Who's here."""
from conftest import sql
from test_pickup_person import checked_in_diaz


def open_checkin(fx, name):
    return sql("SELECT a.id FROM wp_chkm_attendance a WHERE a.event_id = %d AND a.household_id = %d AND a.action = 'check_in' AND a.member_name = '%s' "
               "AND NOT EXISTS (SELECT 1 FROM wp_chkm_attendance b WHERE b.action = 'check_out' AND b.checkin_id = a.id)" % (fx['sunday'], fx['diaz'], name))


def test_parent_ticks_children_and_checks_them_out(visitor, fx):
    checked_in_diaz(visitor, fx)
    uid = sql("SELECT ID FROM wp_users WHERE user_login = 'maria'")[0]['ID']
    sql("UPDATE wp_chkm_workspace_people SET role_key = 'staff' WHERE workspace_id = %d AND user_id = %s" % (fx['kids_ws'], uid))
    try:
        v = visitor('phone', user='maria')
        page = v.go('/checkmate/app/?s=checkin&event=%d&mode=family' % fx['sunday'])
        assert page.locator('.chkm-staff-tiles').count() == 0, 'My family mode: no staff Who\'s here / Check out tiles'

        out = page.locator('#chkm-family-checkout')
        button = out.get_by_role('button', name='Check out')
        assert button.is_visible(), 'Check out is on screen without opening anything'
        names = out.locator('.chkm-person-choice .chkm-name').all_inner_texts()
        assert 'Leo Diaz' in names and 'Sofia Diaz' in names
        assert out.locator('details').count() == 0, 'nothing to expand: just names to tick'
        assert page.locator('form.chkm-family-in .chkm-person-choice', has_text='Leo Diaz').count() == 0, 'who is here is not in the check-in list'

        out.locator('label.chkm-person-choice', has_text='Sofia').locator('input').check()
        v.submit(button)
        assert 'Checked out' in v.text()
        assert not open_checkin(fx, 'Sofia Diaz')
        assert open_checkin(fx, 'Leo Diaz'), 'only the ticked child went home'

        page = v.go('/checkmate/app/?s=checkin&event=%d&mode=family' % fx['sunday'])
        assert page.locator('form.chkm-family-in .chkm-person-choice', has_text='Sofia Diaz').count() == 1, 'Sofia can check in again'

        page = v.go('/checkmate/app/?s=checkin&event=%d&mode=serve' % fx['sunday'])
        assert page.locator('.chkm-staff-tiles .chkm-tile-out').is_visible(), 'Serving mode keeps the staff tiles'
    finally:
        sql("UPDATE wp_chkm_workspace_people SET role_key = 'member' WHERE workspace_id = %d AND user_id = %s" % (fx['kids_ws'], uid))
