"""The home screen app icon follows the logo chosen in CheckMate's branding."""
import base64
import json
import struct

from conftest import sql


def png_size(data):
    assert data[:8] == b'\x89PNG\r\n\x1a\n'
    return struct.unpack('>II', data[16:24])


def test_app_icon_from_branding_logo(visitor, tmp_path):
    logo = tmp_path / 'church-logo.png'
    logo.write_bytes(base64.b64decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGP8z8DAwMDAxMDAwMDAAAANHQEDasKb6QAAAABJRU5ErkJggg=='))
    v = visitor('desktop', user='admin')
    v.go('/wp-admin/media-new.php?browser-uploader')
    v.page.set_input_files('#async-upload', str(logo))
    v.submit(v.page.locator('#html-upload'))
    logo_id = int(sql("SELECT ID FROM wp_posts WHERE post_type = 'attachment' AND post_name LIKE 'church-logo%' ORDER BY ID DESC LIMIT 1")[0]['ID'])

    v.go('/wp-admin/admin.php?page=chkm-settings')
    v.page.check('input[name="chkm_branding[source]"][value=custom]')
    v.page.eval_on_selector('input[name="chkm_branding[logo_id]"]', '(e, id) => { e.value = id; }', str(logo_id))
    v.page.fill('input[name="chkm_branding[header]"]', '#3b1166')
    try:
        v.submit(v.page.locator('#chkm-branding ~ p.submit #submit, #chkm-branding ~ .submit #submit').first)
        manifest = json.loads(v.page.request.get(v.base_url + '/checkmate/app/manifest.webmanifest').text())
        assert manifest['theme_color'] == '#3b1166'
        icons = {(i['sizes'], i['purpose']): i['src'] for i in manifest['icons']}
        assert set(icons) == {('192x192', 'any'), ('512x512', 'any'), ('192x192', 'maskable'), ('512x512', 'maskable')}
        for (sizes, purpose), src in icons.items():
            assert '/checkmate-app-icons/' in src, src
            res = v.page.request.get(src)
            assert res.status == 200, src
            w, h = png_size(res.body())
            assert '%dx%d' % (w, h) == sizes, src
        v.go('/checkmate/app/')
        apple = v.page.get_attribute('link[rel=apple-touch-icon]', 'href')
        assert apple.endswith('-180-apple.png'), apple
        assert png_size(v.page.request.get(apple).body()) == (180, 180)
    finally:
        sql("DELETE FROM wp_options WHERE option_name = 'chkm_branding'")
