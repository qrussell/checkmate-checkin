"""Every CheckMate screen opens for the people who use it, without PHP
errors or JavaScript errors: the wp-admin pages for an administrator and
the app's screens for a coordinator, staff and a parent."""
import pytest

PROBLEMS = ('Fatal error', 'Warning:', 'Notice:', 'Deprecated:', 'There has been a critical error')


def assert_clean(v, what):
    text = v.text()
    for problem in PROBLEMS:
        assert problem not in text, '%s shows "%s"' % (what, problem)


def test_every_checkmate_admin_menu_page_opens(visitor):
    v = visitor('desktop', user='admin')
    v.go('/wp-admin/')
    links = v.page.eval_on_selector_all('#adminmenu a[href*="page=chkm-"]', 'els => [...new Set(els.map(e => e.href))]')
    assert len(links) >= 5, 'CheckMate menu: %s' % links
    for link in links:
        response = v.page.goto(link)
        v.page.wait_for_load_state('networkidle')
        assert response.status == 200, link
        assert v.page.locator('#wpbody-content').count() == 1, link
        assert_clean(v, link)


def test_admin_workspace_and_activity_editors_open(visitor, fx):
    v = visitor('desktop', user='admin')
    for path in ('/wp-admin/admin.php?page=chkm-workspaces&action=edit&workspace=%d' % fx['kids_ws'],
                 '/wp-admin/admin.php?page=chkm-events&action=edit&event=%d' % fx['sunday'],
                 '/wp-admin/admin.php?page=chkm-events&action=new'):
        response = v.page.goto(path)
        v.page.wait_for_load_state('networkidle')
        assert response.status == 200, path
        assert_clean(v, path)


@pytest.mark.parametrize('user,kind,screens', [
    ('jordan', 'tablet', ['', 'activities', 'checkin&event={sunday}', 'checkin&event={sunday}&chkm_view=roster',
                          'workspace&ws={kids_ws}', 'coordinator', 'station', 'schedule']),
    ('sam', 'tablet', ['', 'checkin&event={sunday}', 'checkin&event={sunday}&chkm_view=roster', 'station']),
    ('maria', 'phone', ['', 'household', 'pass', 'checkin&event={sunday}', 'schedule', 'notifications']),
])
def test_app_screens_open(visitor, fx, user, kind, screens):
    v = visitor(kind, user=user)
    for screen in screens:
        path = '/checkmate/app/' + ('?s=' + screen.format(**fx) if screen else '')
        response = v.page.goto(path)
        v.page.wait_for_load_state('networkidle')
        assert response.status == 200, path
        assert v.page.locator('.chkm-app, .chkm-page, main').count() >= 1, path
        assert_clean(v, path)


@pytest.mark.parametrize('user,path', [
    (None, '/checkmate/{sunday_key}/'),
    (None, '/checkmate/account/'),
    ('maria', '/checkmate/app/'),
])
def test_checkmate_pages_refuse_other_sites_frames(visitor, fx, user, path):
    v = visitor('phone', user=user)
    response = v.page.goto(path.format(**fx))
    assert response.status == 200, path
    headers = response.all_headers()
    assert "frame-ancestors 'self'" in headers.get('content-security-policy', ''), path
    assert headers.get('x-frame-options', '').upper() == 'SAMEORIGIN', path
