"""Messages: tappable cards, As a parent / As staff, and who you write as."""
import random
import string

from conftest import sql


def test_parent_and_staff_see_who_they_write_as(visitor, fx):
    note = 'Snack question ' + ''.join(random.choice(string.ascii_lowercase) for _ in range(6))
    parent = visitor('phone', user='maria')
    page = parent.go('/checkmate/app/?s=messages&compose=organizers')
    form = page.locator('form:has(input[name=op][value=organizers])')
    if form.locator('select[name=workspace_id]').count():
        form.locator('select[name=workspace_id]').select_option(str(fx['kids_ws']))
    form.locator('textarea[name=message]').fill(note)
    parent.submit(form.get_by_role('button', name='Send'))
    page = parent.go('/checkmate/app/?s=messages')
    card = page.locator('.chkm-conv-list a', has_text='Kids Church').first
    assert card.locator('.chkm-conv-avatar').is_visible(), 'each conversation is a card with an initial'
    parent.submit(card)
    writing = page.locator('.chkm-writing-as').inner_text()
    assert 'Maria Diaz' in writing and 'Kids Church staff' in writing
    assert page.locator('.chkm-back-button', has_text='All messages').is_visible()

    staff = visitor('phone', user='jordan')
    page = staff.go('/checkmate/app/?s=messages')
    card = page.locator('.chkm-conv-list a', has_text=note).first
    staff.submit(card)
    writing = page.locator('.chkm-writing-as').inner_text()
    assert 'staff of Kids Church' in writing and 'Diaz' in writing

    # A parent who also serves picks a side.
    uid = sql("SELECT ID FROM wp_users WHERE user_login = 'maria'")[0]['ID']
    sql("UPDATE wp_chkm_workspace_people SET role_key = 'staff' WHERE workspace_id = %d AND user_id = %s" % (fx['kids_ws'], uid))
    try:
        page = parent.go('/checkmate/app/?s=messages&as=family')
        side = page.locator('.chkm-msg-side')
        assert side.locator('[aria-current=page]').inner_text().strip() == 'As a parent'
        assert page.locator('.chkm-conv-list a', has_text='Kids Church').count() >= 1
        assert page.get_by_text('Conversations with families').count() == 0
        parent.submit(side.get_by_role('link', name='As staff'))
        assert page.get_by_text('Conversations with families').count() == 1
        assert page.locator('.chkm-msg-side [aria-current=page]').inner_text().strip() == 'As staff'
    finally:
        sql("UPDATE wp_chkm_workspace_people SET role_key = 'member' WHERE workspace_id = %d AND user_id = %s" % (fx['kids_ws'], uid))
