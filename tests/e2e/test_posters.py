"""The workspace's themed sign-in and sign-up posters: the owner opens them
from the workspace's Settings tab, and the sign-up code opens "I'm new"."""
from test_pages import assert_clean


def open_poster(v, ws, name):
    v.go('/wp-admin/admin.php?page=chkm-workspaces&action=edit&workspace=%d&tab=settings' % ws)
    link = v.page.locator('a', has_text=name)
    assert link.count() == 1, name
    href = link.get_attribute('href')
    response = v.page.goto(href)
    v.page.wait_for_load_state('networkidle')
    assert response.status == 200, href
    assert v.page.locator('main.chkm-poster-sheet svg.chkm-poster-svg').count() == 1, name
    assert_clean(v, name)
    return v.page.locator('main.chkm-poster-sheet').inner_text()


def test_workspace_sign_in_and_sign_up_posters(visitor, fx):
    v = visitor('desktop', user='admin')
    signin = open_poster(v, fx['kids_ws'], 'Sign-in poster')
    assert 'SIGN IN' in signin.upper() and 'Kids Church' in signin
    signup = open_poster(v, fx['kids_ws'], 'Sign-up poster')
    assert 'SIGN UP' in signup.upper() and 'JOIN US' in signup.upper()
    # The page offers the kids look first for a kids workspace.
    assert 'Kids at church (suggested)' in v.page.locator('select[name=theme]').inner_text()
    with v.page.expect_download() as download:
        v.page.click('[data-chkm-poster="svg"]')
    assert download.value.suggested_filename.endswith('-sign-up-poster.svg')


def test_workspace_sign_up_link_opens_im_new(visitor, fx):
    admin = visitor('desktop', user='admin')
    admin.go('/wp-admin/admin.php?page=chkm-workspaces&action=edit&workspace=%d&tab=settings' % fx['kids_ws'])
    link = admin.page.locator('input[aria-label="Workspace link"]').input_value()
    phone = visitor('phone')
    phone.go(link.rstrip('/') + '/join/')
    assert 'view=signup' in phone.page.url, phone.page.url
    assert 'Email me a code' in phone.text()


def test_front_door_poster(visitor):
    v = visitor('desktop', user='admin')
    v.go('/wp-admin/admin.php?page=chkm-settings')
    link = v.page.locator('a', has_text='Print poster')
    assert link.count() == 1
    response = v.page.goto(link.get_attribute('href'))
    v.page.wait_for_load_state('networkidle')
    assert response.status == 200
    text = v.page.locator('main.chkm-poster-sheet').inner_text()
    assert 'CHECK IN HERE' in text.upper() or 'Check in here' in text
    assert 'Kids at church (suggested)' in v.page.locator('select[name=theme]').inner_text()
    assert_clean(v, 'front door poster')
