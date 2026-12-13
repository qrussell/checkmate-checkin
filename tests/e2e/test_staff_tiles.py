"""Staff's big buttons and the compact Who's here list."""
import random
import string

from test_pickup_copy import guest_check_in


def test_staff_tiles_and_compact_whos_here(visitor, fx):
    last = 'Tile' + ''.join(random.choice(string.ascii_lowercase) for _ in range(6))
    for first in ('Tia', 'Uma', 'Vic', 'Wes'):
        guest_check_in(visitor('phone'), fx, first, last, '')
    staff = visitor('phone', user='jordan')

    today = staff.go('/checkmate/app/?mode=serve')
    tiles = today.locator('.chkm-staff-tiles').first
    assert tiles.locator('.chkm-tile-here').is_visible()
    assert tiles.locator('.chkm-tile-out').is_visible()
    here = int(tiles.locator('.chkm-tile-count').inner_text())
    assert here >= 4

    page = staff.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
    tiles = page.locator('.chkm-staff-tiles')
    assert tiles.locator('.chkm-tile-handover').is_visible(), 'Hand to a parent is on the check-in screen'
    assert page.locator('form:has(input[name=code][type=text]) .chkm-scan-pass').count() == 0, 'one Scan button for staff'
    staff.submit(tiles.locator('.chkm-tile-here'))

    roster = staff.page
    assert 'chkm_view=roster' in roster.url
    item = roster.locator('.chkm-roster-item', has_text='Uma ' + last)
    assert not item.locator('.chkm-roster-details').is_visible(), 'details wait behind a tap'
    assert not item.get_by_role('button', name='Verify at the door').is_visible(), 'a row starts folded: just the name'
    item.locator('summary.chkm-roster-head').click()  # Several people here, so every row starts folded.
    item.locator('.chkm-roster-more summary').click()
    assert item.locator('.chkm-roster-details').is_visible()

    roster.locator('[data-chkm-roster-find]').fill('uma ' + last[:6].lower())
    assert roster.locator('.chkm-roster-item:visible').count() == 1
    roster.locator('[data-chkm-roster-find]').fill('')
    assert roster.locator('.chkm-roster-item:visible').count() >= 4

    staff.submit(item.get_by_role('button', name='Verify at the door'))
    item = staff.page.locator('.chkm-roster-item', has_text='Uma ' + last)
    assert item.get_by_role('button', name='Verify at the door').count() == 0
