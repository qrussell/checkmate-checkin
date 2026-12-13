"""Practice mode can be ended from where people look for it: the striped
Practice bar on every practice page, the Home card and Menu."""
import os

from conftest import E2E_DIR, sql


def practice_count(fx):
    return len(sql('SELECT id FROM wp_chkm_workspaces WHERE is_practice = 1 AND practice_of = %d' % fx['kids_ws']))


def test_end_practice_from_the_practice_bar(visitor, fx):
    v = visitor('phone', user='admin')
    page = v.go('/checkmate/app/?s=practice')
    start = page.get_by_role('button', name='Start practice for Kids Church')
    if start.count():
        v.submit(start)
    assert practice_count(fx) == 1

    # Start over and End practice come first on the practice screen, not after the steps.
    page = v.go('/checkmate/app/?s=practice')
    end = page.locator('.chkm-practice-end button')
    steps = page.locator('.chkm-practice-steps')
    assert end.is_visible()
    assert end.bounding_box()['y'] < steps.bounding_box()['y']

    # Home and Menu lead to it.
    page = v.go('/checkmate/app/?s=home&mode=family')
    assert page.locator('.chkm-practice-card-end button', has_text='End practice').is_visible()
    page = v.go('/checkmate/app/?s=menu')
    assert page.locator('.chkm-menu-practice', has_text='Practice is on').is_visible()

    # Every practice page has End practice on the striped bar.
    page = v.go('/checkmate/app/?s=practice')
    v.submit(page.get_by_role('link', name='Open practice check-in'))
    bar = page.locator('.chkm-practice-banner')
    assert bar.get_by_role('button', name='End practice').is_visible()
    if os.environ.get('E2E_SHOTS'):
        page.screenshot(path=os.path.join(E2E_DIR, 'practice-bar-end.png'))
    page.once('dialog', lambda d: d.accept())
    v.submit(bar.get_by_role('button', name='End practice'))
    assert 'Practice ended' in v.text()
    assert practice_count(fx) == 0
