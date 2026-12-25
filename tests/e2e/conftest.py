"""Shared fixtures for the CheckMate end-to-end tests.

The site is built by tests/e2e/setup-site.sh; fixtures.json (written there)
holds the ids and keys of the seeded church. Each test gets fresh browser
contexts; a JavaScript error on any page fails the test that opened it.
"""
import json
import os
import re
import subprocess

import pytest
from playwright.sync_api import sync_playwright

E2E_DIR = os.environ.get('E2E_DIR', '/tmp/chkm-e2e')
SITE = os.path.join(E2E_DIR, 'site')
ROOT = os.path.realpath(os.path.join(os.path.dirname(__file__), '..', '..'))

PHONE = dict(viewport={'width': 390, 'height': 844}, device_scale_factor=2, is_mobile=True, has_touch=True,
             user_agent='Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 '
                        '(KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1')
TABLET = dict(viewport={'width': 1024, 'height': 768}, has_touch=True, is_mobile=True)
DESKTOP = dict(viewport={'width': 1280, 'height': 860})


@pytest.fixture(scope='session')
def fx():
    with open(os.path.join(E2E_DIR, 'fixtures.json')) as f:
        return json.load(f)


@pytest.fixture(scope='session')
def base_url(fx):
    return fx['url']


# Which browser engine: chromium (default) or webkit, the engine of Safari and
# of every browser on iPhone and iPad (E2E_BROWSER=webkit).
BROWSER = os.environ.get('E2E_BROWSER', 'chromium')


def pytest_collection_modifyitems(config, items):
    """Skip tests marked @pytest.mark.chromium_only on other engines."""
    if BROWSER == 'chromium':
        return
    skip = pytest.mark.skip(reason='Chromium only (needs a Chrome feature Safari lacks)')
    for item in items:
        if item.get_closest_marker('chromium_only'):
            item.add_marker(skip)


def pytest_configure(config):
    config.addinivalue_line('markers', 'chromium_only: needs a Chromium-only browser feature; skipped on WebKit')


@pytest.fixture(scope='session')
def browser():
    with sync_playwright() as p:
        if BROWSER == 'webkit':
            b = p.webkit.launch()
        else:
            args = {'args': ['--no-sandbox']}
            if os.environ.get('E2E_CHROME'):
                args['executable_path'] = os.environ['E2E_CHROME']
            b = p.chromium.launch(**args)
        yield b
        b.close()


def sql(query):
    """Rows of a query on the e2e site's database, as dicts."""
    out = subprocess.run(['php', os.path.join(SITE, 'db.php'), query], capture_output=True, text=True, check=True, cwd=SITE)
    return json.loads(out.stdout or '[]')


def mail_log():
    with open(os.path.join(E2E_DIR, 'mail.log')) as f:
        return f.read()


class Visitor:
    """One person's browser: a context, its page and the JS errors seen."""

    def __init__(self, browser, base_url, kind):
        self.base_url = base_url
        self.context = browser.new_context(base_url=base_url, **{'phone': PHONE, 'tablet': TABLET, 'desktop': DESKTOP}[kind])
        # Skip the "install the app" and notification prompts.
        self.context.add_init_script(
            "try{localStorage.setItem('chkmInstallClosed',String(Date.now()));"
            "localStorage.setItem('chkmPushCardClosed',String(Date.now()))}catch(e){}")
        # Only the test site: no Gravatar or other outside requests. Outside
        # scripts and styles get an empty answer instead of an error, so pages
        # that wait for one to load still load (Divi's builder waits for Google Maps).
        self.context.route('**/*', self._only_the_site)
        self.page = self.context.new_page()
        self.errors = []
        self.page.on('pageerror', self._page_error)

    def _page_error(self, error):
        # Chrome's own note when a theme with cross-document view transitions
        # (WordPress 7.2's default theme, Ipsum) links to a page that has none,
        # such as CheckMate's own pages: no page script threw it.
        if str(error).startswith('Transition was aborted because of invalid state'):
            return
        self.errors.append('%s: %s' % (self.page.url, error))

    def _only_the_site(self, route):
        request = route.request
        if request.url.startswith(self.base_url) or request.url.startswith('data:'):
            route.continue_()
        elif request.resource_type in ('script', 'stylesheet'):
            route.fulfill(status=200, body='', content_type='text/javascript' if request.resource_type == 'script' else 'text/css')
        else:
            route.abort()

    def go(self, path):
        self.page.goto(path)
        self.page.wait_for_load_state('networkidle')
        return self.page

    def login(self, user, password=None):
        # Straight to the app, so people without wp-admin never land on WordPress's profile page.
        self.go('/wp-login.php?redirect_to=' + self.base_url + '/checkmate/app/')
        self.page.fill('#user_login', user)
        self.page.fill('#user_pass', password or user + 'pass')
        self.page.click('#wp-submit')
        try:
            self.page.wait_for_url(lambda url: 'wp-login.php' not in url, timeout=15000)
        except Exception:
            pass
        self.page.wait_for_load_state('networkidle')
        assert 'wp-login.php' not in self.page.url, 'signed in as ' + user
        return self

    def submit(self, locator):
        if BROWSER == 'chromium':
            locator.click()
            self.page.wait_for_load_state('networkidle')
            return
        # WebKit starts a form's navigation a moment after the click, so
        # waiting for the network to be idle at once can still see the old
        # page. Mark the old page and wait (up to 10 s) until it is gone.
        self.page.evaluate('window.chkmOldPage = 1')
        locator.click()
        for _ in range(100):
            try:
                if not self.page.evaluate('!!window.chkmOldPage'):
                    break
            except Exception:
                pass  # The page is changing right now.
            self.page.wait_for_timeout(100)
        self.page.wait_for_load_state('load')
        self.page.wait_for_load_state('networkidle')

    def text(self):
        return self.page.locator('body').inner_text()


@pytest.hookimpl(hookwrapper=True)
def pytest_runtest_makereport(item, call):
    outcome = yield
    setattr(item, 'rep_' + call.when, outcome.get_result())


@pytest.fixture
def visitor(browser, base_url, request):
    """visitor('phone' | 'tablet' | 'desktop', user=None) -> Visitor."""
    made = []

    def make(kind='phone', user=None):
        v = Visitor(browser, base_url, kind)
        made.append(v)
        if user:
            v.login(user)
        return v

    yield make
    rep = getattr(request.node, 'rep_call', None)
    if rep is not None and rep.failed:
        # Keep a picture of every page the failed test had open (CI artifact).
        out = os.path.join(E2E_DIR, 'failures')
        os.makedirs(out, exist_ok=True)
        name = re.sub(r'[^A-Za-z0-9_.-]+', '_', request.node.name)
        for i, v in enumerate(made):
            try:
                v.page.screenshot(path=os.path.join(out, '%s-%d.png' % (name, i)), full_page=True)
            except Exception:  # noqa: BLE001 - a closed page must not hide the real failure.
                pass
    errors = [e for v in made for e in v.errors]
    for v in made:
        v.context.close()
    assert not errors, 'JavaScript errors: %s' % errors


def pickup_code_in(text):
    m = re.search(r'\b([A-HJ-NP-Z2-9]{6})\b', text[text.lower().find('pickup'):]) if 'pickup' in text.lower() else None
    return m.group(1) if m else ''


def pickup_pass_in(text):
    """The pickup pass (OUT-...) a family shows when staff complete check-out."""
    m = re.search(r'\b(OUT-[A-Z0-9]{10})\b', text)
    return m.group(1) if m else ''


def staff_scan_pass(visitor, fx, code, user='sam'):
    """A staff member scans a family's pickup pass on the activity's check-in
    page, which checks the children out. Returns the page text."""
    staff = visitor('phone', user=user)
    page = staff.go('/checkmate/app/?s=checkin&event=%d&chkm_view=checkout' % fx['sunday'])
    form = page.locator('form#chkm-checkout')
    form.locator('input[name=code]').fill(code)
    staff.submit(form.locator('button[type=submit]'))
    return staff.text()


def fill_birthdate(form, index, age):
    """Pick a date of birth that makes the child `age` years old today
    (a few weeks past the birthday) in the guest form's date selects."""
    import datetime
    today = datetime.date.today()
    try:
        born = today.replace(year=today.year - int(age))
    except ValueError:
        born = today.replace(year=today.year - int(age), day=28)
    born -= datetime.timedelta(days=45)
    prefix = 'select[name="people[%d][birthdate]' % index
    form.locator(prefix + '[m]"]').select_option(str(born.month))
    form.locator(prefix + '[d]"]').select_option(str(born.day))
    form.locator(prefix + '[y]"]').select_option(str(born.year))
