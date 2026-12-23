"""A workspace's own branding: with "Ask first", its owner asks from the
workspace's Settings in the app, a site admin approves on the Workspaces
screen, and the workspace's pages and posters wear the new colors."""
from conftest import sql, mail_log
from test_pages import assert_clean

PURPLE = '#6a1fb0'


def make_owner(fx):
    """Jordan runs the Events workspace without overseeing it."""
    sql("INSERT INTO wp_chkm_workspace_people (workspace_id, user_id, role_key, created_at, updated_at) "
        "SELECT %d, ID, 'admin', NOW(), NOW() FROM wp_users WHERE user_login = 'jordan'" % fx['events_ws'])


def drop_owner(fx):
    sql("DELETE p FROM wp_chkm_workspace_people p JOIN wp_users u ON u.ID = p.user_id "
        "WHERE p.workspace_id = %d AND u.user_login = 'jordan'" % fx['events_ws'])
    sql("DELETE FROM wp_options WHERE option_name IN ('chkm_ws_branding', 'chkm_ws_branding_policy')")


def test_owner_asks_and_admin_approves(visitor, fx):
    ws = fx['events_ws']
    make_owner(fx)
    try:
        # The site setting, "Ask first" until someone changes it.
        admin = visitor('desktop', user='admin')
        admin.go('/wp-admin/admin.php?page=chkm-settings&tab=branding')
        assert admin.page.is_checked('input[name=chkm_ws_branding_policy][value=ask]')

        owner = visitor('phone', user='jordan')
        owner.go('/checkmate/app/?s=workspaces&action=edit&workspace=%d&tab=settings' % ws)
        assert 'Ask for approval' in owner.text()
        owner.page.check('input[name="branding[source]"][value=custom]')
        owner.page.fill('input[name="branding[primary]"]', PURPLE)
        owner.page.fill('input[name="branding[header]"]', 'rgb(30, 20, 60)')
        owner.submit(owner.page.locator('button', has_text='Ask for approval'))
        assert 'sent for approval' in owner.text()
        assert 'Waiting for approval' in owner.text()
        assert_clean(owner, 'branding request')
        assert 'Branding waiting for approval: Events' in mail_log()
        # Not shown before approval.
        owner.go('/checkmate/app/?s=workspace&ws=%d' % ws)
        assert PURPLE not in owner.page.content()

        admin.go('/wp-admin/admin.php?page=chkm-workspaces')
        assert 'Branding waiting for approval' in admin.text()
        admin.submit(admin.page.locator('#chkm-pending-branding ~ table button', has_text='Approve'))
        assert 'Branding approved' in admin.text()
        assert 'Branding approved: Events' in mail_log()

        owner.go('/checkmate/app/?s=workspace&ws=%d' % ws)
        assert PURPLE in owner.page.content(), 'the workspace wears its colors'
        # Its sign-in poster too.
        admin.go('/wp-admin/admin.php?page=chkm-workspaces&action=edit&workspace=%d&tab=settings' % ws)
        href = admin.page.locator('a', has_text='Sign-in poster').get_attribute('href')
        admin.go(href + '&layout=clean&colors=brand')
        poster = admin.page.locator('main.chkm-poster-sheet').inner_html()
        assert PURPLE in poster or '#1e143c' in poster, 'poster colors come from the workspace branding'
        assert_clean(admin, 'poster with workspace branding')
    finally:
        drop_owner(fx)


def test_not_allowed_hides_the_section(visitor, fx):
    admin = visitor('desktop', user='admin')
    admin.go('/wp-admin/admin.php?page=chkm-settings&tab=branding')
    admin.page.check('input[name=chkm_ws_branding_policy][value=no]')
    admin.submit(admin.page.locator('#submit').first)
    try:
        admin.go('/wp-admin/admin.php?page=chkm-workspaces&action=edit&workspace=%d&tab=settings' % fx['kids_ws'])
        assert admin.page.locator('#chkm-ws-branding').count() == 0
    finally:
        sql("DELETE FROM wp_options WHERE option_name = 'chkm_ws_branding_policy'")
