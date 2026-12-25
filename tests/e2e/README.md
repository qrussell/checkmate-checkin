# End-to-end tests

Browser tests (Python, pytest and Playwright) against a throwaway WordPress
site with CheckMate: guests, parents and staff checking children in and out
on phones and tablets, a new family signing up with an emailed code,
registration and the waitlist, every CheckMate admin menu page and app
screen, and, last, no PHP errors from CheckMate in the site's `debug.log`.
A JavaScript error on any page fails the test that opened it.

They replace the scripts that used to be run by hand from the project
files; the flows are the same, written to run anywhere.

## How the site is made

`setup-site.sh` copies WordPress from `vendor/johnpbloch/wordpress-core`,
links this checkout in as the plugin, installs everything into an **empty**
database (it drops every table in it) with `site/install.php`, and starts
PHP's built-in web server. `install.php` also adds a small church: a Kids
Church workspace with Nursery and Elementary rooms, a Sunday School activity
open today, a Family Dinner with sign-up (3 places), the Diaz family
(Maria, Leo, Sofia), staff member Sam and coordinator Jordan. Passwords are
the user name plus `pass` (admin: `adminpass`). Ids and keys go to
`$E2E_DIR/fixtures.json`.

Mail and texts are written to `$E2E_DIR/mail.log` and `text.log` instead of
being sent (`site/mail-log.php`).

## Run them

You need PHP with `mysqli`, an empty MySQL/MariaDB database and Python 3.

```bash
composer install
pip install -r tests/e2e/requirements.txt && python3 -m playwright install chromium
tests/e2e/setup-site.sh            # site at http://127.0.0.1:8080, files in /tmp/chkm-e2e
python3 -m pytest tests/e2e -q
```

Settings (environment variables): `E2E_DIR` (`/tmp/chkm-e2e`), `E2E_URL`
(`http://127.0.0.1:8080`), `E2E_DB_HOST` (`127.0.0.1`), `E2E_DB_NAME`
(`wp_e2e`), `E2E_DB_USER` (`wp`), `E2E_DB_PASSWORD` (`wp`), and
`E2E_CHROME` to use an installed Chrome instead of Playwright's, and
`E2E_BROWSER=webkit` to run them in WebKit (Safari's engine, as on iPhone and
iPad; needs `python3 -m playwright install webkit`). CI runs both. A test that
needs a Chromium-only feature is marked `@pytest.mark.chromium_only` and is
skipped in WebKit.

`test_theme.py` puts CheckMate's shortcodes on ordinary pages and checks
they show inside the active theme, and that a guest can sign up there.

## Under Divi

Set `E2E_THEME_ZIP` to a theme zip and `setup-site.sh` unpacks it into the
throwaway site and activates it; everything then runs under that theme.
With Divi, `install.php` also adds a page laid out in the Divi 4 builder
(`[et_pb_*]` modules) and, on Divi 5, one made of Divi 5 blocks, each with
one Text module per CheckMate shortcode, and `test_theme.py` checks those
pages and that the Visual Builder opens on them showing every CheckMate part.

```bash
E2E_THEME_ZIP=/path/to/Divi.zip tests/e2e/setup-site.sh
E2E_THEME=Divi python3 -m pytest tests/e2e -q
```

Divi is a paid theme. Never copy it into this repository (it mirrors to
public GitHub). CI's `e2e-divi` jobs clone it from the private
`lab/wp-test-fixtures` project (`themes/divi4/Divi.zip`,
`themes/divi5/Divi.zip`) with the job's own token, which works only while
`lab/checkmate-checkin` is on that project's CI/CD job token allowlist
(Settings → CI/CD → Job token permissions). To test a newer Divi, replace the
zip there.

Tests share one site, so each uses its own people (names are not reused
across tests). Run `setup-site.sh` again for a fresh site.

CI runs them in the `e2e` job, and again under Divi 4 and Divi 5 in `e2e-divi` (the Playwright Docker image and a MariaDB 11
service). When a test fails, a full-page screenshot of every page it had open
is saved to `e2e-output/failures/` and kept as a job artifact with the logs.
