"""CheckMate → Settings: tabs that keep unsaved changes, and one Save for all of them."""
from conftest import sql
from test_pages import assert_clean

SETTINGS = '/wp-admin/admin.php?page=chkm-settings'
TABS = ['General', 'QR codes', 'Accounts', 'Check-in', 'Messages', 'Branding', 'Privacy and data', 'Add-ons and license']


def tab(page, name):
    page.locator('.chkm-settings-tabs a', has_text=name).click()
    assert page.locator('.chkm-settings-tabs a[aria-current=page]').inner_text() == name


def test_one_tab_at_a_time(visitor):
    for kind in ('desktop', 'phone'):
        v = visitor(kind, user='admin')
        page = v.go(SETTINGS)
        assert page.locator('.chkm-settings-tabs a').all_inner_texts() == TABS
        assert page.locator('#chkm-organization-name').is_visible()
        for name, shows, saves in (
            ('QR codes', '#chkm-qr svg, #chkm-qr canvas', False),
            ('Accounts', '#chkm-google-id', True),
            ('Check-in', '#chkm-code-refresh', True),
            ('Messages', '#chkm-text-provider', True),
            ('Branding', '#chkm-branding', True),
            ('Privacy and data', '#chkm-proxy', True),
            ('Add-ons and license', '#chkm-addons', False),
            ('General', '#chkm-organization-name', True),
        ):
            tab(page, name)
            assert page.locator(shows).first.is_visible(), name
            assert page.locator('#chkm-settings-form #submit').is_visible() == saves, name
            # Every shown panel belongs to this tab.
            assert len(set(page.eval_on_selector_all(
                '[data-chkm-tab]:not([hidden])', 'els => els.map(e => e.dataset.chkmTab)'))) == 1
            assert page.evaluate('document.documentElement.scrollWidth <= window.innerWidth + 1'), name
        assert_clean(v, 'settings tabs')


def test_save_keeps_changes_made_on_other_tabs(visitor):
    v = visitor('desktop', user='admin')
    page = v.go(SETTINGS + '&tab=checkin')
    before = sql("SELECT option_value FROM wp_options WHERE option_name = 'chkm_settings'")
    try:
        page.select_option('#chkm-code-refresh', index=1)
        chosen = page.input_value('#chkm-code-refresh')
        assert chosen != 'never'
        tab(page, 'Privacy and data')
        page.fill('#chkm-screening-days', '21')
        v.submit(page.locator('#chkm-settings-form #submit'))
        assert 'tab=privacy' in page.url
        assert page.locator('#chkm-screening-days').is_visible()
        assert page.locator('.notice-success', has_text='Settings saved.').count() == 1
        assert page.input_value('#chkm-screening-days') == '21'
        assert page.input_value('#chkm-code-refresh') == chosen
        # A value the browser refuses on another tab opens that tab instead of blocking Save silently.
        page.fill('#chkm-screening-days', '999')
        tab(page, 'General')
        page.click('#chkm-settings-form #submit')
        assert page.locator('#chkm-screening-days').is_visible()
    finally:
        if before:
            sql("UPDATE wp_options SET option_value = '%s' WHERE option_name = 'chkm_settings'"
                % before[0]['option_value'].replace("'", "''"))
        else:
            sql("DELETE FROM wp_options WHERE option_name = 'chkm_settings'")


def test_old_links_open_the_right_tab(visitor):
    v = visitor('desktop', user='admin')
    for anchor in ('chkm-license', 'chkm-branding', 'chkm-access-links'):
        v.go('/wp-admin/')
        page = v.go(SETTINGS + '#' + anchor)
        assert page.locator('#' + anchor).is_visible(), anchor
    # An unknown tab falls back to the first one.
    assert v.go(SETTINGS + '&tab=nope').locator('#chkm-organization-name').is_visible()


def test_new_secret_url_comes_back_to_the_qr_codes(visitor, fx):
    """Only the address it returns to: the key itself is put back."""
    v = visitor('desktop', user='admin')
    key = sql("SELECT option_value FROM wp_options WHERE option_name = 'chkm_secret_key'")[0]['option_value']
    page = v.go(SETTINGS + '&tab=qr')
    page.on('dialog', lambda d: d.accept())
    try:
        v.submit(page.locator('#chkm-regenerate-form button[type=submit]'))
        assert 'tab=qr' in page.url
        assert 'A new secret URL was made.' in v.text()
        assert page.locator('#chkm-url').is_visible()
    finally:
        sql("UPDATE wp_options SET option_value = '%s' WHERE option_name = 'chkm_secret_key'" % key)
