"""The app's service worker, which app notifications need, is served from an
address without .js: hosts such as GoDaddy answer every *.js address from
their web server with a 404 before WordPress runs, so no phone could turn
notifications on there."""


def test_app_registers_its_worker_without_a_js_address(visitor):
    v = visitor('phone', user='maria')
    page = v.go('/checkmate/app/')
    script = page.evaluate(
        """async () => {
            const reg = await Promise.race([
                navigator.serviceWorker.ready,
                new Promise(r => setTimeout(() => r(null), 15000)),
            ]);
            return reg && reg.active ? reg.active.scriptURL : null;
        }"""
    )
    assert script, 'the worker never became active'
    assert script.rstrip('/').endswith('/checkmate/app/sw'), script
    assert not script.endswith('.js'), script


def test_worker_addresses_answer_with_javascript(visitor):
    v = visitor('phone')
    page = v.go('/checkmate/app/')
    for path in ('/checkmate/app/sw/', '/checkmate/app/sw.js'):
        res = page.request.get(v.base_url + path)
        assert res.status == 200, (path, res.status)
        assert 'javascript' in res.headers.get('content-type', ''), path
        assert res.text().startswith('self.CHKM = '), path
