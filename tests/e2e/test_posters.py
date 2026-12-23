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
    v.go('/wp-admin/admin.php?page=chkm-settings&tab=qr')
    link = v.page.locator('a', has_text='Print poster')
    assert link.count() == 1
    response = v.page.goto(link.get_attribute('href'))
    v.page.wait_for_load_state('networkidle')
    assert response.status == 200
    text = v.page.locator('main.chkm-poster-sheet').inner_text()
    assert 'CHECK IN HERE' in text.upper() or 'Check in here' in text
    assert 'Kids at church (suggested)' in v.page.locator('select[name=theme]').inner_text()
    assert_clean(v, 'front door poster')


def test_poster_layouts_and_colors(visitor, fx):
    v = visitor('desktop', user='admin')
    v.go('/wp-admin/admin.php?page=chkm-workspaces&action=edit&workspace=%d&tab=settings' % fx['kids_ws'])
    href = v.page.locator('a', has_text='Sign-in poster').get_attribute('href')
    for query in ('layout=clean&colors=site', 'layout=bold&colors=custom&c1=%231b8a3a&c2=%23e0457b&c3=%23f2a900'):
        response = v.page.goto(href + '&' + query)
        v.page.wait_for_load_state('networkidle')
        assert response.status == 200, query
        assert v.page.locator('main.chkm-poster-sheet svg.chkm-poster-svg').count() == 1, query
        assert_clean(v, query)
    assert '#1b8a3a' in v.page.locator('main.chkm-poster-sheet').inner_html()
    # The choice is remembered for this poster.
    v.go(href)
    assert v.page.eval_on_selector('select[name=layout]', 'e => e.value') == 'bold'
    assert v.page.eval_on_selector('select[name=colors]', 'e => e.value') == 'custom'


def test_poster_color_by_hex_code(visitor, fx):
    v = visitor('desktop', user='admin')
    v.go('/wp-admin/admin.php?page=chkm-workspaces&action=edit&workspace=%d&tab=settings' % fx['kids_ws'])
    href = v.page.locator('a', has_text='Sign-up poster').get_attribute('href')
    v.go(href + '&layout=clean&colors=custom')
    box = v.page.locator('input[name=c1]')
    box.fill('126B5A')  # without the "#", in capitals
    with v.page.expect_navigation():
        box.press('Enter')
    v.page.wait_for_load_state('networkidle')
    assert v.page.locator('input[name=c1]').input_value() == '#126b5a'
    assert '#126b5a' in v.page.locator('main.chkm-poster-sheet').inner_html()
    # Enter in the box changed only this poster, not the default for every poster.
    assert 'make_default' not in v.page.url


def test_make_default_layout(visitor, fx):
    v = visitor('desktop', user='admin')
    v.go('/wp-admin/admin.php?page=chkm-settings&tab=qr')
    v.go(v.page.locator('a', has_text='Print poster').get_attribute('href') + '&layout=bold&colors=brand')
    with v.page.expect_navigation():
        v.page.click('.chkm-poster-default')
    v.go('/wp-admin/admin.php?page=chkm-events&action=edit&event=%d' % fx['sunday'])
    v.go(v.page.locator('a', has_text='Print poster').get_attribute('href'))
    assert v.page.eval_on_selector('select[name=layout]', 'e => e.value') == 'bold'


def test_poster_own_logo_upload(visitor, fx, tmp_path):
    import base64
    # A 2 x 2 red PNG.
    png = tmp_path / 'event-logo.png'
    png.write_bytes(base64.b64decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGP8z8DAwMDAxMDAwMDAAAANHQEDasKb6QAAAABJRU5ErkJggg=='))
    v = visitor('desktop', user='admin')
    v.go('/wp-admin/admin.php?page=chkm-workspaces&action=edit&workspace=%d&tab=settings' % fx['events_ws'])
    v.go(v.page.locator('a', has_text='Sign-in poster').get_attribute('href'))
    v.page.set_input_files('input[name=logo_file]', str(png))
    with v.page.expect_navigation():
        v.page.click('.chkm-poster-upload button[type=submit]')
    v.page.wait_for_load_state('networkidle')
    assert v.page.eval_on_selector('select[name=logo]', 'e => e.value') == 'own'
    assert 'data:image/png;base64' in v.page.locator('main.chkm-poster-sheet').inner_html()
    # No logo at all.
    with v.page.expect_navigation():
        v.page.select_option('select[name=logo]', 'none')
    assert 'data:image/png;base64' not in v.page.locator('main.chkm-poster-sheet').inner_html()
    assert_clean(v, 'poster logo')


def test_branding_website_logo_with_my_colors(visitor):
    v = visitor('desktop', user='admin')
    v.go('/wp-admin/admin.php?page=chkm-settings&tab=branding')
    v.page.check('input[name="chkm_branding[source]"][value=site_logo]')
    assert v.page.locator('.chkm-branding-own-logo').first.is_hidden()
    code = v.page.locator('input.chkm-color-code[name="chkm_branding[primary]"]')
    code.fill('rgb(18, 107, 90)')
    code.dispatch_event('input')
    # The picker follows the box, and the top bar follows the main color.
    assert v.page.locator('.chkm-color-field:has(input[name="chkm_branding[primary]"]) .chkm-color-pick').input_value() == '#126b5a'
    assert v.page.locator('input.chkm-color-code[name="chkm_branding[header]"]').input_value() == '#126b5a'
    with v.page.expect_navigation():
        v.page.locator('.chkm-branding').locator('xpath=ancestor::form').locator('[type=submit]').first.click()
    v.page.wait_for_load_state('networkidle')
    assert v.page.locator('input[name="chkm_branding[source]"][value=site_logo]').is_checked()
    assert v.page.locator('input.chkm-color-code[name="chkm_branding[primary]"]').input_value() == '#126b5a'
    # Put it back for the other tests.
    v.page.check('input[name="chkm_branding[source]"][value=default]')
    with v.page.expect_navigation():
        v.page.locator('.chkm-branding').locator('xpath=ancestor::form').locator('[type=submit]').first.click()
