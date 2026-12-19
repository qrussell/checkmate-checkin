#!/usr/bin/env bash
# Build a throwaway WordPress site with CheckMate for the end-to-end tests,
# install it into an empty database and start PHP's web server.
#
#   tests/e2e/setup-site.sh            # site in $E2E_DIR (default /tmp/chkm-e2e)
#
# Needs: PHP with mysqli, `composer install` done (WordPress core comes from
# vendor/johnpbloch/wordpress-core), and an empty MySQL/MariaDB database
# (E2E_DB_HOST, E2E_DB_NAME, E2E_DB_USER, E2E_DB_PASSWORD). The database is
# wiped. Never point it at a real site's database.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
HERE="$ROOT/tests/e2e/site"
export E2E_DIR="${E2E_DIR:-/tmp/chkm-e2e}"
E2E_URL="${E2E_URL:-http://127.0.0.1:8080}"
SITE="$E2E_DIR/site"

if [ ! -f "$ROOT/vendor/johnpbloch/wordpress-core/wp-settings.php" ]; then
  echo "WordPress core missing: run composer install first" >&2
  exit 1
fi

# Stop a web server left from an earlier run.
if [ -f "$E2E_DIR/server.pid" ]; then
  kill "$(cat "$E2E_DIR/server.pid")" 2>/dev/null || true
  rm -f "$E2E_DIR/server.pid"
  sleep 0.5
fi

rm -rf "$SITE"
mkdir -p "$SITE"
cp -r "$ROOT/vendor/johnpbloch/wordpress-core/." "$SITE/"
cp "$HERE/wp-config.php" "$HERE/router.php" "$HERE/install.php" "$HERE/db.php" "$HERE/license-drive.php" "$SITE/"
mkdir -p "$SITE/wp-content/plugins" "$SITE/wp-content/mu-plugins"
ln -s "$ROOT" "$SITE/wp-content/plugins/checkmate-checkin"
cp "$HERE/mail-log.php" "$HERE/license-mock.php" "$SITE/wp-content/mu-plugins/"

# Optionally a theme to run everything under (the Divi CI jobs): its zip in
# E2E_THEME_ZIP. It is unpacked into the throwaway site only, never into
# this checkout.
export E2E_THEME=""
if [ -n "${E2E_THEME_ZIP:-}" ]; then
  E2E_THEME="$(unzip -Z1 "$E2E_THEME_ZIP" | awk -F/ 'NR == 1 { print $1 }')"
  unzip -q -o "$E2E_THEME_ZIP" -d "$SITE/wp-content/themes/"
  echo "Theme: $E2E_THEME $(grep -m1 '^Version' "$SITE/wp-content/themes/$E2E_THEME/style.css" || true)"
fi
: > "$E2E_DIR/debug.log"; : > "$E2E_DIR/mail.log"; : > "$E2E_DIR/text.log"; : > "$E2E_DIR/license.log"

# Start from an empty database: drop every table.
php -r '
  $db = new mysqli(getenv("E2E_DB_HOST") ?: "127.0.0.1", getenv("E2E_DB_USER") ?: "wp",
                   getenv("E2E_DB_PASSWORD") !== false ? getenv("E2E_DB_PASSWORD") : "wp", getenv("E2E_DB_NAME") ?: "wp_e2e");
  $db->query("SET FOREIGN_KEY_CHECKS=0");
  foreach ($db->query("SHOW TABLES")->fetch_all() as $t) { $db->query("DROP TABLE `{$t[0]}`"); }
'

(cd "$SITE" && php install.php "$E2E_URL" > /dev/null)

HOSTPORT="${E2E_URL#http://}"
nohup php -S "$HOSTPORT" -t "$SITE" "$SITE/router.php" > "$E2E_DIR/server.log" 2>&1 < /dev/null &
echo $! > "$E2E_DIR/server.pid"
for _ in $(seq 1 30); do
  if curl -fs -o /dev/null "$E2E_URL/wp-login.php"; then
    echo "E2E site ready at $E2E_URL (files in $E2E_DIR)"
    exit 0
  fi
  sleep 0.5
done
echo "Web server did not start; see $E2E_DIR/server.log" >&2
exit 1
