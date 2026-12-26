"""Two-step sign-in: someone turns it on from their account page, then every
way in (here the WordPress login page and the CheckMate sign-in page) asks
for a code from their app or a backup code. When the site requires it for
staff, a staff member sets it up during their next sign-in."""
import base64
import hashlib
import hmac
import re
import struct
import time

from conftest import sql
from test_quick_batch import wp


def totp(secret, offset=0):
    key = base64.b32decode(secret.replace(' ', '').upper() + '=' * (-len(secret.replace(' ', '')) % 8))
    step = int(time.time()) // 30 + offset
    digest = hmac.new(key, struct.pack('>Q', step), hashlib.sha1).digest()
    pos = digest[-1] & 0x0f
    return '%06d' % ((struct.unpack('>I', digest[pos:pos + 4])[0] & 0x7fffffff) % 1000000)


def make_user(login, staff=False):
    wp("if ( ! get_user_by( 'login', '%(l)s' ) ) { $id = wp_insert_user( array( 'user_login' => '%(l)s', 'user_pass' => '%(l)spass', "
       "'user_email' => '%(l)s@example.com', 'first_name' => 'Tess', 'last_name' => 'Step', 'display_name' => 'Tess Step', 'role' => 'chkm_member' ) ); "
       "%(staff)s }" % {'l': login, 'staff': "global $wpdb; chkm_set_workspace_role( (int) $wpdb->get_var( \"SELECT id FROM {$wpdb->prefix}chkm_workspaces WHERE name = 'Kids Church'\" ), $id, 'staff' );" if staff else ''})


def forget(login):
    wp("$u = get_user_by( 'login', '%s' ); if ( $u ) { chkm_two_step_turn_off( $u->ID ); } "
       "$s = get_option( CHKM_SIGNIN_OPTION, array() ); unset( $s['two_step'] ); update_option( CHKM_SIGNIN_OPTION, $s );" % login)


def password_signin(v, login):
    page = v.go('/wp-login.php?redirect_to=' + v.base_url + '/checkmate/app/')
    page.fill('#user_login', login)
    page.fill('#user_pass', login + 'pass')
    v.submit(page.locator('#wp-submit'))
    return page


def test_turn_on_then_every_sign_in_asks_for_a_code(visitor, fx):
    make_user('tess')
    try:
        v = visitor('phone', user='tess')
        page = v.go('/checkmate/account/')
        page.locator('#chkm-two-step ~ details summary', has_text='Turn on').click()
        secret = page.locator('.chkm-two-step-secret').inner_text()
        assert len(secret.replace(' ', '')) == 32
        assert page.locator('.chkm-two-step-qr svg').count() == 1, 'QR code to scan'
        form = page.locator('form:has(input[name="op"][value="two_step_on"])')
        form.locator('input[name=code]').fill('000000' if totp(secret) != '000000' else '111111')
        v.submit(form.get_by_role('button', name='Turn on two-step sign-in'))
        assert 'not right' in v.text()
        page.locator('#chkm-two-step ~ details summary', has_text='Turn on').click()
        form.locator('input[name=code]').fill(totp(secret, -1))
        v.submit(form.get_by_role('button', name='Turn on two-step sign-in'))
        text = v.text()
        assert 'Two-step sign-in is on' in text
        backups = page.locator('.chkm-two-step-codes code').all_inner_texts()
        assert len(backups) == 10
        v.go('/checkmate/account/')
        assert page.locator('.chkm-two-step-codes').count() == 0, 'backup codes are shown only once'
        assert 'backup codes left' in v.text()

        # The WordPress login page: the password is not enough.
        w = visitor('phone')
        page = password_signin(w, 'tess')
        assert 'view=two_step' in page.url
        assert not any(c['name'].startswith('wordpress_logged_in') for c in w.context.cookies()), 'no session before the code'
        assert 'chkm_2fp=' not in page.url and 'Two-step sign-in' in w.text()
        page.locator('input[name=code]').fill('000000' if totp(secret) != '000000' else '111111')
        w.submit(page.get_by_role('button', name='Continue'))
        assert 'not right' in w.text()
        page.locator('input[name=code]').fill(totp(secret, 0))
        w.submit(page.get_by_role('button', name='Continue'))
        assert '/checkmate/app/' in page.url, 'on to where they were going'
        assert any(c['name'].startswith('wordpress_logged_in') for c in w.context.cookies())

        # The CheckMate sign-in page, with a backup code; it works once.
        for attempt in range(2):
            b = visitor('phone')
            page = b.go('/checkmate/account/?view=signin')
            panel = page.locator('.chkm-panel-signin')
            panel.locator('summary', has_text='Sign in with a password').click()
            panel.locator('input[name=login]').fill('tess')
            panel.locator('input[name=password]').fill('tesspass')
            b.submit(panel.get_by_role('button', name='Sign in', exact=True))
            assert 'view=two_step' in page.url
            page.locator('input[name=code]').fill(backups[0].upper())
            b.submit(page.get_by_role('button', name='Continue'))
            if attempt == 0:
                assert 'signed in with a backup code' in b.text()
                assert '9 backup codes left' in b.text()
            else:
                assert 'not right' in b.text(), 'a used backup code does not work again'

        # Turn it off with a backup code.
        page = v.go('/checkmate/account/')
        page.locator('#chkm-two-step ~ details summary', has_text='Turn off').click()
        form = page.locator('form:has(input[name="op"][value="two_step_off"])')
        form.locator('input[name=code]').fill(backups[1])
        v.submit(form.get_by_role('button', name='Turn off two-step sign-in'))
        assert 'Two-step sign-in is off' in v.text()
        visitor('phone', user='tess')  # The password alone works again.
        actions = [r['action'] for r in sql("SELECT l.action FROM wp_chkm_audit_log l JOIN wp_users u ON u.ID = l.object_id "
                                             "WHERE l.object_type = 'user' AND u.user_login = 'tess' ORDER BY l.id")]
        assert 'two_step_on' in actions and 'two_step_backup_used' in actions and 'two_step_off' in actions
    finally:
        forget('tess')


def test_staff_set_it_up_at_sign_in_when_the_site_requires_it(visitor, fx):
    make_user('nell', staff=True)
    make_user('mona')
    try:
        wp("$s = get_option( CHKM_SIGNIN_OPTION, array() ); $s['two_step'] = 'staff'; update_option( CHKM_SIGNIN_OPTION, $s );")
        visitor('phone', user='mona')  # A family member is not asked.

        v = visitor('phone')
        page = password_signin(v, 'nell')
        assert 'view=two_step' in page.url
        assert 'Set up two-step sign-in' in v.text()
        secret = page.locator('.chkm-two-step-secret').inner_text()
        page.locator('input[name=code]').fill(totp(secret))
        v.submit(page.get_by_role('button', name='Continue'))
        assert 'Two-step sign-in is on' in v.text()
        assert len(page.locator('.chkm-two-step-codes code').all_inner_texts()) == 10
        assert 'stays on' in v.text(), 'staff can not turn it off while it is required'

        # A site admin (staff too: back to optional, so they sign in with a password) turns it off for someone who lost their phone.
        wp("$s = get_option( CHKM_SIGNIN_OPTION, array() ); $s['two_step'] = 'optional'; update_option( CHKM_SIGNIN_OPTION, $s );")
        admin = visitor('desktop', user='admin')
        uid = sql("SELECT ID FROM wp_users WHERE user_login = 'nell'")[0]['ID']
        page = admin.go('/wp-admin/user-edit.php?user_id=%s' % uid)
        page.locator('input[name=chkm_two_step_off]').check()
        admin.submit(page.locator('#submit'))
        assert sql("SELECT meta_value FROM wp_usermeta WHERE user_id = %s AND meta_key = 'chkm_2fa_on'" % uid) == []
    finally:
        forget('nell')


def test_google_never_skips_another_two_step_plugin(fx):
    out = wp("$u = get_user_by( 'login', 'admin' ); echo chkm_google_signin_allowed( $u ) ? 'yes' : 'no'; "
             "add_filter( 'chkm_other_two_step_plugin', '__return_true' ); echo chkm_google_signin_allowed( $u ) ? 'yes' : 'no'; "
             "echo chkm_google_signin_allowed( get_user_by( 'login', 'maria' ) ) ? 'yes' : 'no';")
    assert out == 'yesnoyes', 'admins sign in with their password when another two-step plugin is active; families keep Google'
