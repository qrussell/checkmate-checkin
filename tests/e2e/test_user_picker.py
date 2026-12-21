"""Adding a person to a workspace: start typing a name and pick an account
that is already on the site, instead of remembering its username or email.
Only people who may add others get suggestions, a few at a time, and only
site admins see whole emails."""
from conftest import sql


def set_role(fx, login, role):
    sql("INSERT INTO wp_chkm_workspace_people (workspace_id, user_id, role_key, created_at, updated_at) "
        "SELECT %d, ID, '%s', NOW(), NOW() FROM wp_users WHERE user_login = '%s'" % (fx['events_ws'], role, login))


def drop_roles(fx, *logins):
    sql("DELETE p FROM wp_chkm_workspace_people p JOIN wp_users u ON u.ID = p.user_id "
        "WHERE p.workspace_id = %d AND u.user_login IN (%s)" % (fx['events_ws'], ', '.join("'%s'" % x for x in logins)))


def suggestions(page):
    box = page.locator('#chkm-person-list')
    box.locator('li').first.wait_for()
    return box


def test_pick_existing_account_when_adding_people(visitor, fx):
    ws = fx['events_ws']
    set_role(fx, 'jordan', 'admin')  # Jordan runs Events without being a WordPress admin.
    try:
        # A site admin in wp-admin: whole emails, keyboard choice.
        admin = visitor('desktop', user='admin')
        page = admin.go('/wp-admin/admin.php?page=chkm-workspaces&action=edit&workspace=%d&tab=people' % ws)
        page.locator('#chkm-person').press_sequentially('mari', delay=30)
        box = suggestions(page)
        assert 'Maria Diaz' in box.inner_text()
        assert 'maria@example.com' in box.inner_text()
        page.locator('#chkm-person').press('ArrowDown')
        page.locator('#chkm-person').press('Enter')
        assert box.is_hidden()
        assert page.input_value('#chkm-person') == 'Maria Diaz (maria@example.com)'
        assert page.input_value('input[name=user_pick]') != ''
        page.locator('form:has(#chkm-person) select[name=role]').select_option('member')
        admin.submit(page.locator('form:has(#chkm-person) button[type=submit]'))
        assert 'Person added.' in admin.text()

        # Already in the workspace: still listed, with the role they hold.
        page.locator('#chkm-person').press_sequentially('mari', delay=30)
        assert 'Already here' in suggestions(page).inner_text()

        # A workspace admin in the app: names, emails partly hidden.
        owner = visitor('phone', user='jordan')
        page = owner.go('/checkmate/app/?s=workspaces&action=edit&workspace=%d&tab=people' % ws)
        page.locator('#chkm-person').press_sequentially('oka', delay=30)
        box = suggestions(page)
        assert 'Sam Okafor' in box.inner_text()
        assert 'sam@example.com' not in box.inner_text()
        assert '@example.com' in box.inner_text()
        box.locator('li', has_text='Sam Okafor').click()
        assert page.input_value('#chkm-person') == 'Sam Okafor'
        owner.submit(page.locator('form:has(#chkm-person) button[type=submit]'))
        assert 'Person added.' in owner.text()
        assert sql("SELECT p.role_key FROM wp_chkm_workspace_people p JOIN wp_users u ON u.ID = p.user_id "
                   "WHERE p.workspace_id = %d AND u.user_login = 'sam'" % ws)

        # Typing a username still works without picking.
        page.locator('#chkm-person').fill('maria')
        page.locator('#chkm-person').press('Escape')
        owner.submit(page.locator('form:has(#chkm-person) button[type=submit]'))
        assert 'Person added.' in owner.text()

        # The search itself: too short gets nothing, and only where they may add people.
        nonce = page.locator('[data-chkm-user-picker]').first.get_attribute('data-nonce')
        api = fx['url'] + '/wp-admin/admin-ajax.php?action=chkm_user_search&nonce=%s&scope=people&ws=%d&q=%s'
        short = owner.context.request.get(api % (nonce, ws, 'm')).json()
        assert short['success'] and short['data'] == []
        elsewhere = owner.context.request.get(api % (nonce, fx['kids_ws'], 'ma'))  # Jordan is a Coordinator there.
        assert elsewhere.status == 403
        anyone = visitor('phone', user='maria')
        assert anyone.context.request.get(api % (nonce, ws, 'ma')).status in (400, 403)
    finally:
        drop_roles(fx, 'jordan', 'maria', 'sam')
