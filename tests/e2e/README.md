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
`E2E_CHROME` to use an installed Chrome instead of Playwright's.

Tests share one site, so each uses its own people (names are not reused
across tests). Run `setup-site.sh` again for a fresh site.

CI runs them in the `e2e` job (the Playwright Docker image and a MariaDB 11
service). When a test fails, a full-page screenshot of every page it had open
is saved to `e2e-output/failures/` and kept as a job artifact with the logs.
