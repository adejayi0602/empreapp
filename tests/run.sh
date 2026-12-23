#!/bin/bash
# Runs the whole test suite against a throw-away copy of the site database. Needs: php (sqlite), node, playwright.
# Usage: bash tests/run.sh      (from anywhere)
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"; cd "$ROOT"
export SITE_DIR="$ROOT" BASE="http://127.0.0.1:8099" EMPRE_TEST_MAIL=1
echo "== 1. PHP syntax"; bad=0
while IFS= read -r f; do php -l "$f" >/dev/null 2>/tmp/lint.err || { echo "SYNTAX ERROR in $f"; cat /tmp/lint.err; bad=1; }; done < <(find . -name '*.php' -not -path './data/*' -not -path './node_modules/*')
[ $bad = 0 ] || exit 1; echo "ok"
echo "== 2. Fresh database + test accounts"
pkill -f "php -S 127.0.0.1:8099" 2>/dev/null; sleep 0.5; mkdir -p data; rm -f data/*.sqlite* data/identity.key; rm -rf data/uploads/*
php -r '$_SERVER["REQUEST_METHOD"]="GET"; require "lib/bootstrap.php"; db(); $h=password_hash("Passw0rd!x",PASSWORD_DEFAULT);
foreach([["Super Boss","super@t.com","super_admin"],["Tola Tutor","tutora@t.com","tutor"]] as $u) run("INSERT INTO admins(name,email,password_hash,role,active,created_at) VALUES(?,?,?,?,1,?)",[$u[0],$u[1],$h,$u[2],now()]); sch_set("dates_on","0");' || { echo "could not build the database"; exit 1; }
(PHP_CLI_SERVER_WORKERS=4 setsid php -S 127.0.0.1:8099 -t "$ROOT" "$ROOT/tests/router.php" >/tmp/empre-php.log 2>&1 &); sleep 1
code=$(curl -s -m 120 -o /dev/null -w "%{http_code}" localhost:8099/partner); echo "server answered $code"; [ "$code" = 200 ] || { cat /tmp/empre-php.log | tail -20; exit 1; }
echo "== 3. Public pages answer"
for u in / /about /services /training /contact /signin /partner /tutor /staffs /student-login /admin/login; do c=$(curl -s -m 60 -o /dev/null -w "%{http_code}" "localhost:8099$u"); echo "$c $u"; [ "$c" = 200 ] || { echo "FAIL $u"; exit 1; }; done
echo "== 4. Browser tests"; fail=0
for t in tests/e2e/[0-9]*.js; do
  echo "-- $t"; timeout 240 node "$t" > /tmp/empre-e2e.out 2>&1; rc=$?
  grep -v "^PASS" /tmp/empre-e2e.out; echo "passed: $(grep -c '^PASS' /tmp/empre-e2e.out)"
  if [ $rc != 0 ] || grep -q "^FAIL" /tmp/empre-e2e.out || ! grep -q "^PASS" /tmp/empre-e2e.out; then echo "!! $t FAILED (exit $rc)"; fail=1; fi
done
pkill -f "php -S 127.0.0.1:8099" 2>/dev/null
[ $fail = 0 ] && echo "ALL TESTS PASSED" || { echo "SOME TESTS FAILED"; exit 1; }
