"""Getting around the app on a phone: the short tab bar with Menu, the My
family / Serving switch, Sign out, and the family card with each child's
status from check-in to In class."""
from conftest import sql


def tabs(page):
    return page.eval_on_selector_all('.chkm-app-nav a', 'e => e.map(a => a.innerText.trim())')


def current_tab(page):
    return page.locator('.chkm-app-nav a[aria-current="page"]').inner_text().strip()


def test_parent_gets_five_tabs_menu_and_sign_out(visitor, fx):
    v = visitor('phone', user='maria')
    page = v.go('/checkmate/app/')
    names = tabs(page)
    assert len(names) <= 5 and names[0] == 'Home' and names[-1] == 'Menu', names
    assert page.locator('.chkm-mode-switch').count() == 0, 'families who do not serve get no switch'

    v.submit(page.locator('.chkm-app-nav a', has_text='Menu'))
    assert current_tab(page) == 'Menu'
    sign_out = page.get_by_role('link', name='Sign out')
    assert sign_out.is_visible()
    assert 'action=logout' in sign_out.get_attribute('href')
    assert 'Signed in as Maria Diaz' in v.text()


def test_staff_switch_between_serving_and_my_family(visitor, fx):
    v = visitor('phone', user='sam')
    page = v.go('/checkmate/app/')
    switch = page.locator('.chkm-mode-switch')
    assert switch.is_visible()
    assert switch.locator('[aria-current]').inner_text().strip() == 'Serving', 'no household: starts in Serving'
    names = tabs(page)
    assert names[:2] == ['Today', "Who's here"] and names[-1] == 'Menu' and len(names) <= 5, names

    checkin = '/checkmate/app/?s=checkin&event=%d' % fx['sunday']
    v.go(checkin)
    assert page.locator('.chkm-serving-note').is_visible(), 'Serving shows staff tools, not my own family'

    v.submit(switch.get_by_role('link', name='My family'))
    assert current_tab(page) == 'Home'
    assert switch.locator('[aria-current]').inner_text().strip() == 'My family'
    # The device keeps the choice.
    v.go(checkin)
    assert page.locator('.chkm-serving-note').count() == 0
    v.go('/checkmate/app/')
    assert current_tab(page) == 'Home'

    v.submit(page.locator('.chkm-mode-switch').get_by_role('link', name='Serving'))
    v.submit(page.locator('.chkm-app-nav a', has_text="Who's here"))
    assert 'chkm_view=roster' in page.url or 's=whoshere' in page.url, "Who's here opens the roster, or a list when several are open"
    assert current_tab(page) == "Who's here"


def test_family_card_follows_the_child_from_check_in_to_in_class(visitor, fx):
    parent = visitor('phone', user='maria')
    open_rows = "SELECT a.id, a.door_status FROM wp_chkm_attendance a LEFT JOIN wp_chkm_attendance o ON o.checkin_id = a.id AND o.action = 'check_out' " \
                "WHERE a.household_id = %d AND a.event_id = %d AND a.action = 'check_in' AND a.member_name = 'Leo Diaz' AND a.member_type = 'child' AND o.id IS NULL" % (fx['diaz'], fx['sunday'])
    if not sql(open_rows):
        page = parent.go('/checkmate/app/?s=checkin&event=%d&mode=family' % fx['sunday'])
        form = page.locator('form:has(input[value="chkm_checkin_account"])')
        form.locator('label.chkm-person-choice', has_text='Leo').locator('input').check()
        parent.submit(form.locator('button[value="check_in"]'))

    page = parent.go('/checkmate/app/')
    card = page.locator('.chkm-family-card')
    assert card.is_visible()
    assert fx['diaz_code'] in card.inner_text(), 'the family code is on Home'
    staff = visitor('phone', user='sam')
    roster_url = '/checkmate/app/?s=checkin&event=%d&chkm_view=roster' % fx['sunday']
    if [r for r in sql(open_rows) if r['door_status'] == 'waiting']:
        assert 'show at the classroom door' in card.inner_text().lower()
        assert card.locator('li', has_text='Leo Diaz').locator('.chkm-today-status').inner_text() == 'Checked in, not in class yet'
        roster = staff.go(roster_url)
        item = roster.locator('.chkm-roster-item', has_text='Leo Diaz').first
        item.locator('details.chkm-roster-row').evaluate('d => d.open = true')
        staff.submit(item.get_by_role('button', name='Verify at the door'))

    # Leo in class, a brother or sister still on the way: the door QR stays,
    # with Leo's pickup code written under it.
    others = [r for r in sql(open_rows.replace("a.member_name = 'Leo Diaz'", "a.member_name <> 'Leo Diaz'")) if r['door_status'] == 'waiting']
    if others:
        card = parent.go('/checkmate/app/').locator('.chkm-family-card')
        assert 'show at the classroom door' in card.inner_text().lower()
        assert 'Pickup code for Leo Diaz' in card.inner_text()
        for _ in others:
            roster = staff.go(roster_url)
            item = roster.locator('.chkm-roster-item', has_text='Diaz').filter(has=roster.locator('.chkm-door-verify')).first
            item.locator('details.chkm-roster-row').evaluate('d => d.open = true')
            staff.submit(item.get_by_role('button', name='Verify at the door'))

    page = parent.go('/checkmate/app/?s=pass')
    card = page.locator('.chkm-family-card')
    assert card.locator('li', has_text='Leo Diaz').locator('.chkm-today-status').inner_text().startswith('In class')
    assert 'show at pick-up' in card.inner_text().lower(), 'in class: the pass shows the pickup code'
    assert ('Family code: ' + fx['diaz_code']) in card.inner_text().replace('\n', ' ')
