"""Name labels at a staff check-in: the preview drawn as it prints, Print,
this device's printer setup, printing right after each check-in, and the
site's QZ Tray certificate and signature."""
import base64
import os
import subprocess
import tempfile
import time

from conftest import sql

# window.print() would block a headless browser in some versions and prints
# nothing anyway: count the calls and note the page size asked for instead.
FAKE_PRINT = """
window.__prints = [];
window.print = function () {
    var s = document.getElementById('chkm-label-page');
    window.__prints.push({
        page: s ? s.textContent : '',
        images: document.querySelectorAll('.chkm-labels-print img').length
    });
    sessionStorage.setItem('printed', String(+(sessionStorage.getItem('printed') || 0) + 1));
    window.dispatchEvent(new Event('afterprint'));
};
"""


def staff_checks_in_guest(v, fx, first, last, alerts=''):
    page = v.go('/checkmate/app/?s=checkin&event=%d' % fx['sunday'])
    page.evaluate("document.querySelectorAll('details').forEach(d => d.open = true)")
    form = page.locator('form:has(input[value="chkm_checkin_guest"])')
    form.locator('input[name="people[0][first_name]"]').fill(first)
    form.locator('input[name="people[0][last_name]"]').fill(last)
    form.locator('select[name="people[0][age]"]').select_option('6')
    if alerts and form.locator('input[name="people[0][alerts]"]').count():
        form.locator('input[name="people[0][alerts]"]').fill(alerts)
    form.locator('input[name="signature"]').fill('Parent ' + last)
    form.locator('input[name="phone"]').fill('5125550177')
    v.submit(form.get_by_role('button', name='Check in', exact=True))
    return page


def wait_back_on_result(page, seconds=30):
    """Wait until the labels have printed and the page is back on the check-in result."""
    deadline = time.time() + seconds
    while time.time() < deadline:
        try:
            if 'chkm_view=labels' not in page.url and page.evaluate("sessionStorage.getItem('printed')") == '1':
                page.wait_for_load_state('networkidle')
                return
        except Exception:  # noqa: BLE001 - the page is between loads.
            pass
        page.wait_for_timeout(200)
    raise AssertionError('not back on the check-in result after printing: %s' % page.url)


def test_staff_preview_labels_and_print_them(visitor, fx):
    v = visitor('tablet', user='sam')
    v.context.add_init_script(FAKE_PRINT)
    page = staff_checks_in_guest(v, fx, 'Ivy', 'Label')
    assert 'Checked in' in v.text()

    v.submit(page.locator('[data-chkm-labels-link]'))
    preview = page.locator('.chkm-labels-preview img.chkm-label-image')
    assert preview.count() == 2, 'a label for Ivy and a pickup stub'
    assert not page.locator('.chkm-labels').is_visible(), 'the plain boxes are only for pages without JavaScript'
    # Drawn at 300 dpi for the default 2.25 x 1.25 inch labels.
    size = page.evaluate("(() => { const i = new Image(); i.src = document.querySelector('.chkm-label-image').src; return [i.naturalWidth, i.naturalHeight]; })()")
    assert size == [675, 375]

    page.get_by_role('button', name='Print', exact=True).click()
    page.wait_for_function('window.__prints.length === 1')
    prints = page.evaluate('window.__prints')
    assert len(prints) == 1 and prints[0]['images'] == 2
    assert 'size:2.25in 1.25in' in prints[0]['page']

    # A Brother QL roll: the preview and the page size follow, kept on this device.
    page.locator('.chkm-label-setup > summary').click()
    page.select_option('[data-chkm-label-setup] select[name="size"]', 'mm62x29')
    stored = page.evaluate("JSON.parse(localStorage.getItem('chkmLabelPrinter'))")
    assert stored['size'] == 'mm62x29' and stored['method'] == 'browser'
    page.get_by_role('button', name='Print', exact=True).click()
    page.wait_for_function('window.__prints.length === 2')
    assert 'size:2.4409in 1.1417in' in page.evaluate('window.__prints')[-1]['page']

    page.locator('input[name="method"][value="qz"]').check()
    assert page.locator('.chkm-label-qz').is_visible()
    assert 'action=chkm_qz_cert' in page.locator('[data-chkm-qz-cert]').get_attribute('href')


def test_labels_print_right_after_check_in_when_the_device_asks(visitor, fx):
    v = visitor('tablet', user='sam')
    v.context.add_init_script(FAKE_PRINT)
    v.context.add_init_script("localStorage.setItem('chkmLabelPrinter', JSON.stringify({size: 'in225x125', method: 'browser', auto: true}))")
    page = staff_checks_in_guest(v, fx, 'Max', 'Label')
    # The result page opens the labels, they print, and the page goes back to
    # the result: three page loads after the check-in, which take a while on
    # a slow runner. Wait for the last one.
    wait_back_on_result(page)
    assert 'Checked in' in v.text()
    assert page.locator('[data-chkm-labels-link]').count() == 1
    assert page.evaluate("sessionStorage.getItem('printed')") == '1', 'printed once, not again on the way back'
    assert int(sql("SELECT COUNT(*) n FROM wp_chkm_attendance WHERE member_name = 'Max Label'")[0]['n']) >= 1


def test_qz_tray_certificate_and_signature_only_for_check_in_staff(visitor, fx):
    anon = visitor('phone')
    r = anon.context.request.get('/wp-admin/admin-ajax.php?action=chkm_qz_cert')
    assert r.status == 403
    r = anon.context.request.post('/wp-admin/admin-ajax.php', form={'action': 'chkm_qz_sign', 'request': 'x'})
    assert r.status == 403

    v = visitor('tablet', user='sam')
    page = staff_checks_in_guest(v, fx, 'Zoe', 'Label')
    v.submit(page.locator('[data-chkm-labels-link]'))
    cert = v.context.request.get('/wp-admin/admin-ajax.php?action=chkm_qz_cert').text()
    assert cert.startswith('-----BEGIN CERTIFICATE-----')
    nonce = page.evaluate('window.chkmLabels.nonce')
    data = 'qz-tray request to sign'
    r = v.context.request.post('/wp-admin/admin-ajax.php', form={'action': 'chkm_qz_sign', 'nonce': nonce, 'request': data})
    assert r.status == 200
    sig = base64.b64decode(r.text())

    with tempfile.TemporaryDirectory() as d:
        paths = {name: os.path.join(d, name) for name in ('cert.pem', 'pub.pem', 'data', 'sig')}
        open(paths['cert.pem'], 'w').write(cert)
        open(paths['data'], 'w').write(data)
        open(paths['sig'], 'wb').write(sig)
        pub = subprocess.run(['openssl', 'x509', '-pubkey', '-noout', '-in', paths['cert.pem']], capture_output=True, text=True, check=True).stdout
        open(paths['pub.pem'], 'w').write(pub)
        ok = subprocess.run(['openssl', 'dgst', '-sha512', '-verify', paths['pub.pem'], '-signature', paths['sig'], paths['data']], capture_output=True, text=True)
        assert 'Verified OK' in ok.stdout
