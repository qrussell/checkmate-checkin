"""Quick items found on 2026-12-16: a barcode scanner at stations, time
limits, staff taking a photo, following up with people not seen lately, and
where the parent will be."""
import os
import re
import struct
import subprocess
import zlib

from conftest import SITE, sql
from test_gap_features import shot
from test_pickup_person import checked_in_diaz


def wp(code):
    """Run PHP with WordPress loaded on the e2e site; prints are returned."""
    boot = "$_SERVER['HTTP_HOST'] = 'localhost'; $_SERVER['REQUEST_URI'] = '/'; require 'wp-load.php'; "
    out = subprocess.run(['php', '-r', boot + code], capture_output=True, text=True, check=True, cwd=SITE)
    return out.stdout


def set_setting(key, value):
    wp("$s = get_option( CHKM_SETTINGS_OPTION, array() ); $s['%s'] = %s; update_option( CHKM_SETTINGS_OPTION, $s );" % (key, value))


def check_out_diaz(fx):
    """End the Diaz children's open check-ins straight in the database."""
    rows = sql("SELECT a.id FROM wp_chkm_attendance a WHERE a.event_id = %d AND a.household_id = %d AND a.action = 'check_in' "
               "AND NOT EXISTS (SELECT 1 FROM wp_chkm_attendance b WHERE b.action = 'check_out' AND b.checkin_id = a.id)" % (fx['sunday'], fx['diaz']))
    for r in rows:
        sql("INSERT INTO wp_chkm_attendance (event_id, workspace_id, action, method, member_name, checkin_id, session_date, created_at) "
            "SELECT event_id, workspace_id, 'check_out', 'staff', member_name, id, session_date, UTC_TIMESTAMP() FROM wp_chkm_attendance WHERE id = %s" % r['id'])


def png(path):
    """A small blue square, so the site has a real image to shrink."""
    w = h = 64
    raw = b''.join(b'\x00' + b'\x2f\x6f\xde' * w for _ in range(h))
    def chunk(kind, data):
        return struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data) & 0xffffffff)
    with open(path, 'wb') as f:
        f.write(b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', w, h, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress(raw)) + chunk(b'IEND', b''))
    return path


def test_parent_says_where_they_will_be(visitor, fx):
    sql('UPDATE wp_chkm_events SET ask_location = 1 WHERE id = %d' % fx['sunday'])
    try:
        check_out_diaz(fx)
        v = visitor('phone', user='maria')
        page = v.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
        form = page.locator('form:has(input[value="chkm_checkin_account"])')
        form.locator('label.chkm-person-choice', has_text='Leo').locator('input').check()
        box = form.locator('input[name="parent_location"]')
        assert box.is_visible()
        assert 'Where will you be?' in form.inner_text()
        box.fill('Sanctuary, left side')
        v.submit(form.locator('button[value="check_in"]'))
        saved = sql("SELECT parent_location FROM wp_chkm_attendance WHERE member_name = 'Leo Diaz' AND action = 'check_in' ORDER BY id DESC LIMIT 1")
        assert saved[0]['parent_location'] == 'Sanctuary, left side'

        staff = visitor('phone', user='sam')
        page = staff.go('/checkmate/app/?s=checkin&event=%d&chkm_view=roster' % fx['sunday'])
        item = page.locator('.chkm-roster-item', has_text='Leo Diaz').first
        item.locator('details.chkm-roster-row').evaluate('d => d.open = true')
        assert 'Parent will be: Sanctuary, left side' in item.locator('.chkm-parent-where').inner_text()
    finally:
        sql('UPDATE wp_chkm_events SET ask_location = 0 WHERE id = %d' % fx['sunday'])


def test_children_here_too_long_are_flagged(visitor, fx):
    checked_in_diaz(visitor, fx)
    sql('UPDATE wp_chkm_events SET time_limit = 60 WHERE id = %d' % fx['sunday'])
    leo = sql("SELECT a.id FROM wp_chkm_attendance a WHERE a.member_name = 'Leo Diaz' AND a.event_id = %d AND a.action = 'check_in' "
              "AND NOT EXISTS (SELECT 1 FROM wp_chkm_attendance b WHERE b.action = 'check_out' AND b.checkin_id = a.id)" % fx['sunday'])[0]['id']
    sql('UPDATE wp_chkm_attendance SET created_at = UTC_TIMESTAMP() - INTERVAL 75 MINUTE WHERE id = %s' % leo)
    try:
        staff = visitor('phone', user='sam')
        page = staff.go('/checkmate/app/?s=checkin&event=%d&chkm_view=roster' % fx['sunday'])
        assert '1 child has been here too long' in page.locator('.chkm-overstay-summary').inner_text()
        item = page.locator('.chkm-roster-item', has_text='Leo Diaz').first
        assert item.locator('.chkm-overstay-tag').inner_text() == 'Too long'
        item.locator('details.chkm-roster-row').evaluate('d => d.open = true')
        assert re.search(r'Over the time limit: here 1 h 1[45] min', item.locator('.chkm-overstay').inner_text())
        sofia = page.locator('.chkm-roster-item', has_text='Sofia Diaz').first
        assert sofia.locator('.chkm-overstay-tag').count() == 0
        shot(page, 'time-limit')

        coordinator = visitor('phone', user='jordan')
        page = coordinator.go('/checkmate/app/?s=coordinator')
        assert '1 child has been here too long' in page.locator('.chkm-coord-overstay').inner_text()
    finally:
        sql('UPDATE wp_chkm_events SET time_limit = 0 WHERE id = %d' % fx['sunday'])
        sql('UPDATE wp_chkm_attendance SET created_at = UTC_TIMESTAMP() WHERE id = %s' % leo)


def test_staff_take_a_photo_at_check_in(visitor, fx, tmp_path):
    checked_in_diaz(visitor, fx)
    set_setting('photos', 'true')
    sql("UPDATE wp_chkm_members SET photo = '' WHERE id = %d" % fx['members']['Leo'])
    try:
        staff = visitor('phone', user='sam')
        page = staff.go('/checkmate/app/?s=checkin&event=%d&chkm_view=roster' % fx['sunday'])
        item = page.locator('.chkm-roster-item', has_text='Leo Diaz').first
        item.locator('details.chkm-roster-row').evaluate('d => d.open = true')
        take = item.locator('form.chkm-take-photo').first
        assert 'Take photo of Leo Diaz' in take.inner_text()
        assert take.locator('input[type=file]').get_attribute('capture') == 'environment'
        with page.expect_navigation():
            take.locator('input[type=file]').set_input_files(png(str(tmp_path / 'leo.png')))
        page.wait_for_load_state()
        assert 'Photo saved.' in page.content()
        photo = sql('SELECT photo FROM wp_chkm_members WHERE id = %d' % fx['members']['Leo'])[0]['photo']
        assert re.match(r'^[a-f0-9]{32}\.jpg$', photo)
        item = page.locator('.chkm-roster-item', has_text='Leo Diaz').first
        assert item.locator('summary img.chkm-photo').count() == 1, 'the new photo shows on Who\'s here'
        item.locator('details.chkm-roster-row').evaluate('d => d.open = true')
        assert item.locator('form.chkm-take-photo input[name=kind][value=member]').count() == 0, 'no second photo over the first'
        assert int(sql("SELECT COUNT(*) AS n FROM wp_chkm_audit_log WHERE action = 'photo_taken_by_staff'")[0]['n']) >= 1
        shot(page, 'take-photo')
    finally:
        wp("chkm_set_photo( 'member', %d, '' );" % fx['members']['Leo'])
        set_setting('photos', 'false')


def test_scanner_burst_opens_the_family(visitor, fx):
    check_out_diaz(fx)
    staff = visitor('tablet', user='sam')
    page = staff.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
    assert page.locator('form.chkm-tile-form input[name=code]').count() == 1
    # Typed by hand: nothing happens.
    page.locator('body').click()
    page.keyboard.type(fx['diaz_code'], delay=150)
    page.keyboard.press('Enter')
    page.wait_for_timeout(300)
    assert 'chkm_s=' not in page.url
    # A scanner: the whole code in a burst, then Enter.
    with page.expect_navigation():
        page.keyboard.type(fx['diaz_code'], delay=5)
        page.keyboard.press('Enter')
    page.wait_for_load_state()
    assert 'Leo Diaz' in page.content() and 'Sofia Diaz' in page.content()


def add_hana(fx):
    """Hana Kim came twice, two months ago, and not since."""
    wp("""
        $hid = chkm_create_household( array( 'household_name' => 'Kim family', 'email' => 'kim@example.com' ) );
        chkm_add_household_to_workspace( $hid, %d );
        $mid = chkm_add_household_member( $hid, array( 'first_name' => 'Hana', 'last_name' => 'Kim', 'member_type' => 'child' ) );
        foreach ( array( 70, 63 ) as $days ) {
            $date = gmdate( 'Y-m-d', strtotime( chkm_site_today() . " -$days days" ) );
            $in = chkm_record_attendance( array( 'event_id' => %d, 'workspace_id' => %d, 'action' => 'check_in', 'method' => 'staff',
                'member_id' => $mid, 'member_name' => 'Hana Kim', 'member_type' => 'child', 'household_id' => $hid,
                'session_date' => $date, 'created_at' => $date . ' 15:00:00' ) );
            chkm_record_attendance( array( 'event_id' => %d, 'workspace_id' => %d, 'action' => 'check_out', 'method' => 'staff',
                'member_id' => $mid, 'member_name' => 'Hana Kim', 'member_type' => 'child', 'household_id' => $hid, 'checkin_id' => $in,
                'session_date' => $date, 'created_at' => $date . ' 16:00:00' ) );
        }
    """ % (fx['kids_ws'], fx['sunday'], fx['kids_ws'], fx['sunday'], fx['kids_ws']))


def test_not_seen_lately_follow_up_and_message(visitor, fx):
    if not sql("SELECT id FROM wp_chkm_members WHERE first_name = 'Hana' AND last_name = 'Kim'"):
        add_hana(fx)
    coordinator = visitor('desktop', user='jordan')
    page = coordinator.go('/checkmate/app/?s=workspaces&action=edit&workspace=%d&tab=dashboard' % fx['kids_ws'])
    table = page.locator('table.chkm-not-seen')
    assert table.locator('tr', has_text='Hana Kim').count() == 1
    assert table.locator('tr', has_text='Leo Diaz').count() == 0, 'came lately'
    row = table.locator('tr', has_text='Hana Kim')
    row.locator('select[name=status]').select_option('contacted')
    row.locator('input[name=note]').fill('Left a voicemail')
    coordinator.submit(row.get_by_role('button', name='Save'))
    assert '#chkm-not-seen' in page.url or page.locator('#chkm-not-seen').count() == 1
    saved = sql("SELECT status, note FROM wp_chkm_followups WHERE person_key LIKE 'lapsed:m%%'")
    assert saved and saved[0]['status'] == 'contacted' and saved[0]['note'] == 'Left a voicemail'
    shot(page, 'not-seen-lately')

    link = page.locator('a.chkm-message-lapsed')
    assert link.count() == 1
    coordinator.submit(link)
    assert page.locator('input[name=audience][value=lapsed]').is_checked()
    page.fill('textarea[name=message]', 'We miss you! Hope to see Hana on Sunday.')
    coordinator.submit(page.get_by_role('button', name='Send group message'))
    sent = sql("SELECT audience, recipients FROM wp_chkm_broadcasts ORDER BY id DESC LIMIT 1")[0]
    assert sent['audience'] == 'lapsed' and int(sent['recipients']) == 1
