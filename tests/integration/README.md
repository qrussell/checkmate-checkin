# Integration tests

PHPUnit tests that run CheckMate inside a real WordPress with a real database,
using the WordPress core test suite (`wp-phpunit/wp-phpunit`, with WordPress
itself from `johnpbloch/wordpress-core`, both installed by Composer). Each test
runs in a database transaction that is rolled back, so tests never see each
other's data.

The fast unit tests in `tests/*Test.php` stand in for WordPress with stubs and
check pure functions. Tests here are for anything that reads or writes the
database or depends on WordPress itself: check-in and check-out, rooms,
roles and room limits, accounts, sign-in and rate limits, privacy export,
erase and the "Keep old records" clean-up.

## Run them

You need PHP with `mysqli` and an empty MySQL or MariaDB database. **The tests
empty this database: never use a real site's.**

```bash
composer install
# MariaDB on this machine, for example:
mysql -uroot -e "CREATE DATABASE wp_tests; CREATE USER 'wp'@'localhost' IDENTIFIED BY 'wp'; GRANT ALL ON wp_tests.* TO 'wp'@'localhost';"
composer test:integration
```

The database settings come from environment variables, with these defaults:
`WP_TESTS_DB_HOST` (`127.0.0.1`), `WP_TESTS_DB_NAME` (`wp_tests`),
`WP_TESTS_DB_USER` (`wp`), `WP_TESTS_DB_PASSWORD` (`wp`).

CI runs them in the `integration` job (PHP 8.3 and a MariaDB 11 service) on
every merge request, push to `main` and release tag.

## Writing one

Extend `CHKM_Integration_TestCase` (in `TestCase.php`), which has helpers that
make a workspace, rooms, an activity, a household and a check-in the way the
plugin does. Name the file `<Something>Test.php`. Mail is caught by the test
suite's mock mailer: `$this->sent_mail()`.
