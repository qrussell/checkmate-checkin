"""CheckMate's shortcodes on ordinary pages, laid out by the active theme.

Runs with WordPress's default theme in the e2e job and with Divi 4 and
Divi 5 in the e2e-divi jobs (E2E_THEME_ZIP; see tests/e2e/README.md). With
Divi it also checks the shortcodes inside Divi Builder layouts (Divi 4's
[et_pb_*] layouts, and Divi 5's own blocks) and that the Visual Builder
opens on a page holding them.
"""
import os

import pytest

from conftest import sql
from test_pages import assert_clean

# What each shortcode page must show.
SHOWS = {
    'register': 'form#chkm-register',
    'household': '#chkm-household',
    'account': '.chkm-embed .chkm-form',
    'qr': '.chkm-access-qr',
}


def test_the_theme_under_test_is_active(fx):
    wanted = os.environ.get('E2E_THEME', '')
    if wanted:
        assert fx['theme'] == wanted, 'active theme %s, wanted %s' % (fx['theme'], wanted)
    print('Theme: %s %s' % (fx['theme'], fx['theme_version']))


@pytest.mark.parametrize('kind', ['phone', 'desktop'])
def test_shortcode_pages_show_in_the_theme(visitor, fx, kind):
    v = visitor(kind)
    for name, selector in SHOWS.items():
        path = '/?page_id=%d' % fx['pages'][name]
        response = v.page.goto(path)
        v.page.wait_for_load_state('networkidle')
        assert response.status == 200, path
        assert_clean(v, path)
        # Still the theme's page around it, and CheckMate's part visible in it.
        assert 'wp-theme-' in (v.page.locator('body').get_attribute('class') or ''), path
        assert v.page.locator(selector + ':visible').count() >= 1, '%s: %s not shown' % (path, selector)


def test_a_guest_signs_up_on_the_shortcode_page(visitor, fx):
    v = visitor('phone')
    page = v.go('/?page_id=%d' % fx['pages']['register'])
    form = page.locator('form#chkm-register')
    form.locator('input[name="people[0][first_name]"]').fill('Ines')
    form.locator('input[name="people[0][last_name]"]').fill('Theme')
    form.locator('input[name=contact_name]').fill('Ines Theme')
    form.locator('input[name=email]').fill('ines.theme@example.com')
    v.submit(form.locator('button[type=submit]').last)
    assert_clean(v, 'after signing up')
    rows = sql("SELECT status FROM wp_chkm_registrations WHERE email = 'ines.theme@example.com'")
    assert len(rows) == 1, rows


def builder_pages(fx):
    return sorted((fx.get('builder_pages') or {}).items())


def test_divi_layouts_show_the_shortcodes(visitor, fx):
    if not builder_pages(fx):
        pytest.skip('Divi is not the active theme')
    v = visitor('desktop')
    for layout, page_id in builder_pages(fx):
        path = '/?page_id=%d' % page_id
        response = v.page.goto(path)
        v.page.wait_for_load_state('networkidle')
        assert response.status == 200, path
        assert_clean(v, layout)
        assert v.page.locator('.et_pb_text').count() >= 1, '%s: no Divi text module' % layout
        for name, selector in SHOWS.items():
            assert v.page.locator('.et_pb_text ' + selector + ':visible').count() >= 1, '%s: %s not shown' % (layout, name)


def test_divi_visual_builder_opens_on_a_checkmate_page(visitor, fx):
    if not builder_pages(fx):
        pytest.skip('Divi is not the active theme')
    v = visitor('desktop', user='admin')
    for layout, page_id in builder_pages(fx):
        v.page.goto('/?page_id=%d&et_fb=1' % page_id)
        v.page.wait_for_load_state('networkidle')
        assert_clean(v, layout + ' in the Visual Builder')
        # The builder draws the page in its own frame: every CheckMate part
        # must show up there once it has loaded. (Divi 5 shows only the first
        # of several shortcodes in one Divi 4 Text module, so one per module.)
        found = ''
        for _ in range(120):
            for frame in v.page.frames:
                if frame is not v.page.main_frame:
                    try:
                        if all(frame.locator(selector).count() for selector in SHOWS.values()):
                            found = frame.url
                    except Exception:  # noqa: BLE001 - frames come and go while the builder loads.
                        pass
            if found:
                break
            v.page.wait_for_timeout(500)
        assert found, '%s: the Visual Builder did not show every CheckMate part' % layout
