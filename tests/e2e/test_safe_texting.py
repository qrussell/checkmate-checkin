"""Safe texting (only allowed countries, STOP and HELP replies, consent) and
the check-in session kept out of the address bar."""
import re

from test_quick_batch import wp


def text_settings(countries='1'):
    wp("update_option( CHKM_TEXT_OPTION, array( 'provider' => 'twilio', 'twilio_sid' => 'AC1', 'twilio_token' => 't', "
       "'twilio_from' => '+15125550100', 'countries' => '%s' ) );" % countries)


def send(phone):
    return wp("echo chkm_send_text( '%s', 'Your pickup code is ABC123' ) ? 'sent' : 'blocked';" % phone)


def test_texts_go_only_to_allowed_countries_and_stop_works(visitor, fx):
    text_settings()
    try:
        assert send('+447700900123') == 'blocked', 'the UK is not allowed'
        assert send('5125550150') == 'sent'
        url = wp('echo chkm_text_reply_url();')
        page = visitor('phone').go('/')
        request = page.context.request
        wrong = request.post(re.sub(r'key=\w+', 'key=nope', url), form={'From': '+15125550150', 'Body': 'STOP'})
        assert wrong.status in (401, 403), 'a reply without the secret is refused'

        stop = request.post(url, form={'From': '+15125550150', 'Body': 'Stop'})
        assert stop.status == 200
        assert '<Response>' in stop.text()
        assert send('5125550150') == 'blocked', 'STOP was saved'
        assert sql_one("SELECT opted_out_at IS NOT NULL AS o FROM wp_chkm_text_numbers WHERE phone = '+15125550150'") == '1'

        request.post(url, form={'From': '+15125550150', 'Body': 'START'})
        assert send('5125550150') == 'sent', 'START takes it back'

        help_reply = request.post(url, form={'From': '+15125550150', 'Body': 'HELP'})
        assert 'Reply STOP to stop texts.' in help_reply.text()
    finally:
        wp("delete_option( CHKM_TEXT_OPTION );")


def test_guest_phone_shows_the_text_note_and_saves_consent(visitor, fx):
    from test_checkin import guest_check_in
    text_settings()
    try:
        v = visitor('phone')
        page = v.go('/checkmate/%s/' % fx['sunday_key'])
        page.locator('summary', has_text='without an account').click()
        assert 'Reply STOP to stop' in page.locator('form:has(input[value="chkm_checkin_guest"])').inner_text()
        guest_check_in(v, fx, 'Iris', 'Cole', 'Dana Cole', '5125550177')
        assert sql_one("SELECT consent_source FROM wp_chkm_text_numbers WHERE phone = '+15125550177'") == 'guest_checkin'
    finally:
        wp("delete_option( CHKM_TEXT_OPTION );")


def test_the_check_in_session_is_not_in_the_address(visitor, fx):
    v = visitor('tablet')
    page = v.go('/checkmate/%s/' % fx['sunday_key'])
    form = page.locator('form:has(input[value="chkm_checkin_code"])')
    form.locator('input[name="code"]').fill(fx['diaz_code'])
    v.submit(form.locator('button[type=submit]'))
    assert 'Leo' in v.text(), 'the family code opened the household'
    marker = re.search(r'chkm_s=([0-9a-f]+)', page.url)
    assert marker and len(marker.group(1)) == 10, page.url
    token = [c['value'] for c in v.context.cookies() if c['name'] == 'chkm_cs']
    assert token and len(token[0]) == 24 and token[0] not in page.url, 'the token is only in the cookie'
    assert [c for c in v.context.cookies() if c['name'] == 'chkm_cs'][0]['httpOnly']

    # The same address on another device opens nothing.
    other = visitor('tablet')
    seen = other.go(page.url.replace(fx['url'].rstrip('/'), ''))
    assert 'Leo' not in other.text()
    assert 'timed out' in seen.locator('.chkm-alert').inner_text()

    # Start over ends it here too: going back opens nothing.
    address = page.url
    v.submit(page.get_by_role('link', name='Not you? Start over'))
    v.go(address.replace(fx['url'].rstrip('/'), ''))
    assert 'timed out' in v.text()


def sql_one(query):
    from conftest import sql
    rows = sql(query)
    return str(list(rows[0].values())[0]) if rows else None
