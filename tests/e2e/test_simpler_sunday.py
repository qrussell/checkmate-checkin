"""The simpler Sunday: Home's family card has the one button a parent needs
now (Check in, then Check out), parents confirm at a classroom door by
scanning the room's door QR where the door scan is Optional, Today and the
Who's here tab are about today, and a coordinator reaches the activity's
settings from its screen."""
from conftest import sql
from test_pickup_person import checked_in_diaz


def check_everyone_out(fx):
    rows = sql("SELECT a.id FROM wp_chkm_attendance a WHERE a.event_id = %d AND a.household_id = %d AND a.action = 'check_in' "
               "AND NOT EXISTS (SELECT 1 FROM wp_chkm_attendance b WHERE b.action = 'check_out' AND b.checkin_id = a.id)" % (fx['sunday'], fx['diaz']))
    for r in rows:
        sql("INSERT INTO wp_chkm_attendance (event_id, workspace_id, action, method, member_name, household_id, checkin_id, session_date, created_at) "
            "SELECT event_id, workspace_id, 'check_out', 'staff', member_name, household_id, id, session_date, NOW() FROM wp_chkm_attendance WHERE id = %s" % r['id'])


def test_home_shows_check_in_then_check_out(visitor, fx):
    check_everyone_out(fx)
    v = visitor('phone', user='maria')
    page = v.go('/checkmate/app/?mode=family')
    card = page.locator('.chkm-family-card')
    check_in = card.locator('a.chkm-button-in')
    assert check_in.is_visible(), 'Check in is the first thing on the family card'
    assert 'Leo' in check_in.inner_text() and 'Sofia' in check_in.inner_text()
    assert card.locator('a.chkm-button-out').count() == 0, 'nothing to check out yet'
    today = page.locator('h2', has_text='Today').locator('xpath=following-sibling::ul[1]').inner_text()
    assert 'Sunday School' in today and 'Family Dinner' not in today, 'other days wait under Coming up'

    v.submit(check_in)
    assert '/checkmate/app/' in page.url and 's=checkin' in page.url
    ticked = page.locator('form.chkm-family-in input[name="ids[]"]:checked')
    assert ticked.count() == 2, 'the children come already ticked: one more tap checks them in'
    checked_in_diaz(visitor, fx)
    page = v.go('/checkmate/app/?mode=family')
    card = page.locator('.chkm-family-card')
    assert card.locator('a.chkm-button-in').count() == 0, 'everyone is checked in'
    v.submit(card.locator('a.chkm-button-out'))
    assert page.locator('#chkm-family-checkout').get_by_role('button', name='Check out').is_visible()


def test_parent_confirms_in_class_with_the_door_qr(visitor, fx):
    sql("UPDATE wp_chkm_events SET door_check = 2 WHERE id = %d" % fx['sunday'])
    try:
        check_everyone_out(fx)
        checked_in_diaz(visitor, fx)
        rows = sql("SELECT member_name, room_id FROM wp_chkm_attendance a WHERE event_id = %d AND household_id = %d AND action = 'check_in' "
                   "AND NOT EXISTS (SELECT 1 FROM wp_chkm_attendance b WHERE b.action = 'check_out' AND b.checkin_id = a.id)" % (fx['sunday'], fx['diaz']))
        room = rows[0]['room_id']
        in_room = sorted(r['member_name'] for r in rows if r['room_id'] in (room, None))

        coordinator = visitor('phone', user='jordan')
        page = coordinator.go('/checkmate/app/?s=doorposters&ws=%d' % fx['kids_ws'])
        posters = page.locator('.chkm-door-poster-list li')
        assert posters.count() == len(fx['rooms']), 'one poster per room'
        url = page.locator('.chkm-door-poster-list li[data-chkm-door-url*="room=%s&"]' % room).get_attribute('data-chkm-door-url')
        # Each room's poster is the themed poster page, like the sign-up poster: logo, pictures, QR.
        poster = coordinator.go(posters.first.locator('a').get_attribute('href'))
        assert poster.locator('.chkm-poster-tools select[name=theme]').count() == 1
        assert poster.locator('svg').count() >= 1
        assert 'Door QR poster' in coordinator.text()

        parent = visitor('phone', user='maria')
        page = parent.go('/checkmate/app/?mode=family')
        page = parent.go(url)
        names = sorted(page.locator('.chkm-door-confirm .chkm-name').all_inner_texts())
        assert names == in_room, 'only the children checked in to this room'
        parent.submit(page.get_by_role('button', name='They are in class'))
        assert 'marked In class' in parent.text()
        done = sql("SELECT member_name, door_status, verified_room_id FROM wp_chkm_attendance WHERE event_id = %d AND household_id = %d AND action = 'check_in' AND member_name IN ('%s') ORDER BY id DESC LIMIT %d"
                   % (fx['sunday'], fx['diaz'], "','".join(in_room), len(in_room)))
        assert all(r['door_status'] == 'verified' and r['verified_room_id'] == room for r in done)

        page = parent.go('/checkmate/app/?s=door&room=%s&k=wrongkey12ab' % room)
        assert 'not a classroom door QR' in parent.text()

        # Where the door scan is Required, staff still scan: the QR lets nobody in.
        sql("UPDATE wp_chkm_events SET door_check = 1 WHERE id = %d" % fx['sunday'])
        check_everyone_out(fx)
        checked_in_diaz(visitor, fx)
        parent.go(url)
        assert parent.page.locator('.chkm-door-confirm').count() == 0
    finally:
        sql("UPDATE wp_chkm_events SET door_check = 1 WHERE id = %d" % fx['sunday'])


def test_coordinator_finds_settings_and_staff_today(visitor, fx):
    v = visitor('phone', user='jordan')
    page = v.go('/checkmate/app/?s=checkin&event=%d&mode=serve' % fx['sunday'])
    settings = page.locator('a', has_text='Settings for this activity')
    assert settings.is_visible()
    v.submit(settings)
    assert 's=activities' in page.url and 'action=edit' in page.url
    # Signed in, the header has no Account or theme buttons: Menu has both.
    assert page.locator('.chkm-app-bar .chkm-app-account').count() == 0
