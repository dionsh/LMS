#!/usr/bin/env bash
# The hosting (T26), as far as it runs on this machine: the configuration
# from the environment (which wins over config.local.php), HTTPS and the
# visitor's address behind a proxy, the demo notice, the container's files,
# and database/install.php building a throwaway database
# (kuvendi_install_test) with the demo in its hosted mode — no published
# password, four logins with temporary passwords that work, the photo the
# image carries. The throwaway database is dropped at the end.
#
#   bash tests/hosting_test.sh
cd "$(dirname "$0")/.." || exit 1
PHP="${PHP_BIN:-/c/xampp_ick/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp_ick/mysql/bin/mysql.exe}"
TESTDB=kuvendi_install_test
SQLT() { "$MYSQL" -u root --default-character-set=utf8mb4 -N "$TESTDB" -e "$1" | tr -d '\r'; }
ROOT() { "$MYSQL" -u root -N -e "$1" | tr -d '\r'; }
T=$(mktemp -d)
cleanup() { ROOT "DROP DATABASE IF EXISTS $TESTDB"; [ -n "$DOWN_PID" ] && kill "$DOWN_PID" 2>/dev/null; [ -n "$CRON_PID" ] && kill "$CRON_PID" 2>/dev/null; rm -rf "$T"; }
trap cleanup EXIT

pass=0; fail=0
check()    { if [ "$2" = "$3" ]; then pass=$((pass+1)); printf "PASS  %-62s %s\n" "$1" "$3";
             else fail=$((fail+1)); printf "FAIL  %-62s got '%s' expected '%s'\n" "$1" "$3" "$2"; fi; }
contains() { if grep -q -- "$3" "$2"; then pass=$((pass+1)); printf "PASS  %-62s contains \"%s\"\n" "$1" "$3";
             else fail=$((fail+1)); printf "FAIL  %-62s missing \"%s\"\n" "$1" "$3"; fi; }
lacks()    { if ! grep -q -- "$3" "$2"; then pass=$((pass+1)); printf "PASS  %-62s no \"%s\"\n" "$1" "$3";
             else fail=$((fail+1)); printf "FAIL  %-62s unexpected \"%s\"\n" "$1" "$3"; fi; }
fact()     { grep "^$1=" "$T/facts" | cut -d= -f2-; }
verify()   { "$PHP" -r 'echo password_verify($argv[1], $argv[2]) ? "yes" : "no";' -- "$1" "$2"; }

echo "== The configuration from the environment =="
"$PHP" tests/hosting_checks.php > "$T/facts"
check "without variables: this machine's own"                 "development" "$(fact app.env)"
check "…no proxy trusted"                                     "false" "$(fact app.trusted_proxy)"
check "…so a forwarded https is not believed"                 "false" "$(fact https)"
check "…nor a forwarded address"                              "10.1.2.3" "$(fact ip)"
check "…no notice for search engines"                         "none" "$(fact robots)"
# MSYS_*: Git Bash would otherwise turn /etc/secrets/… into a Windows path on its way to php.exe
MSYS_NO_PATHCONV=1 MSYS2_ENV_CONV_EXCL='*' APP_ENV=production APP_URL=https://kuvendi.example TRUST_PROXY=1 DEMO_NOTICE=1 LOG_CHANNEL=stderr DB_HOST=db.example.org \
DB_PORT=12345 DB_NAME=defaultdb DB_USER=avnadmin DB_PASS='a pass with spaces' DB_SSL_CA=/etc/secrets/ca.pem \
ANTHROPIC_API_KEY=test-key AI_MODEL=claude-haiku-5-5 AI_MODEL_FALLBACK=openai/gpt-oss-20b AI_DAILY_LIMIT=100 "$PHP" tests/hosting_checks.php > "$T/facts"
check "APP_ENV wins over config.local.php"                    "production" "$(fact app.env)"
check "APP_URL"                                               "https://kuvendi.example" "$(fact app.url)"
check "TRUST_PROXY"                                           "true" "$(fact app.trusted_proxy)"
check "DEMO_NOTICE"                                           "true" "$(fact app.demo_notice)"
check "LOG_CHANNEL"                                           "stderr" "$(fact app.log)"
check "DB_HOST"                                               "db.example.org" "$(fact db.host)"
check "DB_PORT, as a number"                                  "12345" "$(fact db.port)"
check "DB_NAME"                                               "defaultdb" "$(fact db.name)"
check "DB_USER wins over config.local.php's root"             "avnadmin" "$(fact db.user)"
check "DB_PASS"                                               "true" "$(fact db.pass.set)"
check "DB_SSL_CA"                                             "/etc/secrets/ca.pem" "$(fact db.ssl_ca)"
check "ANTHROPIC_API_KEY"                                     "test-key" "$(fact ai.key)"
check "AI_MODEL"                                              "claude-haiku-5-5" "$(fact ai.model)"
check "AI_MODEL_FALLBACK"                                     "openai/gpt-oss-20b" "$(fact ai.fallback_models)"
check "AI_DAILY_LIMIT, as a number"                           "100" "$(fact ai.daily_limit)"
check "behind the proxy: HTTPS"                               "true" "$(fact https)"
check "…so HSTS too"                                          "true" "$(fact hsts)"
check "…the visitor's address, the first forwarded"           "203.0.113.7" "$(fact ip)"
check "…search engines asked to stay away"                    "noindex, nofollow" "$(fact robots)"
TRUST_PROXY=1 TEST_CF_IP=198.51.100.9 "$PHP" tests/hosting_checks.php > "$T/facts"
check "…the CDN's own header comes first"                     "198.51.100.9" "$(fact ip)"
TRUST_PROXY=1 TEST_FORWARDED_FOR='not-an-address' "$PHP" tests/hosting_checks.php > "$T/facts"
check "…a forwarded value that is no address is ignored"      "10.1.2.3" "$(fact ip)"
DB_HOST='' DB_USER='' "$PHP" tests/hosting_checks.php > "$T/facts"
check "an empty variable changes nothing"                     "127.0.0.1 root" "$(fact db.host) $(fact db.user)"

echo; echo "== The demo notice =="
DEMO_NOTICE=1 "$PHP" -r 'require "app/bootstrap.php"; echo partial("partials/site-footer"), partial("partials/head", ["title" => "x"]);' > "$T/notice"
contains "the footer says it is a class project"              "$T/notice" 'Nuk është faqja zyrtare e shkollës.'
contains "…and the page asks search engines to stay away"     "$T/notice" '<meta name="robots" content="noindex, nofollow">'
"$PHP" -r 'require "app/bootstrap.php"; echo partial("partials/site-footer"), partial("partials/head", ["title" => "x"]);' > "$T/notice"
lacks "without DEMO_NOTICE, neither"                          "$T/notice" 'faqja zyrtare'
lacks "…nor the robots line"                                  "$T/notice" 'name="robots"'

echo; echo "== The container's files =="
contains "Apache serves public/ only"                         docker/apache.conf 'DocumentRoot /var/www/kuvendi/public'
contains "…on the port Render gives"                          docker/ports.conf 'Listen ${PORT}'
contains "the image installs the SDK from the lock file"      Dockerfile 'composer install --no-dev'
contains "…carries the demo news photo"                       Dockerfile 'public/uploads/posts/demo-shkolla.jpg'
contains "…logs to the container's output"                    Dockerfile 'LOG_CHANNEL=stderr'
contains "this machine's config never goes in"                .dockerignore 'config/config.local.php'
check "the start script has Unix line endings"                "0" "$(tr -cd '\r' < docker/entrypoint.sh | wc -c | tr -d ' ')"
# Render's secret files may be readable by root only; PHP runs as www-data (the first deploys failed on it)
contains "…it gives PHP a readable copy of the database's CA"  docker/entrypoint.sh 'chmod 0644 /usr/local/etc/db-ca.pem'
DB_SSL_CA=/no/such/ca.pem MSYS_NO_PATHCONV=1 MSYS2_ENV_CONV_EXCL='*' "$PHP" -r 'require "app/bootstrap.php"; try { App\Core\Database::connection(); } catch (Throwable $e) { echo $e->getMessage(); }' > "$T/ca-error"
contains "a CA PHP cannot read is named in the error"          "$T/ca-error" 'db.ssl_ca: /no/such/ca.pem) cannot be read by PHP'
contains "render.yaml: a free Docker service"                 render.yaml 'runtime: docker'
check "…every secret typed in the dashboard, none in git"     "DB_HOST DB_PORT DB_USER DB_PASS ANTHROPIC_API_KEY GROQ_API_KEY" \
      "$(awk '/^ +- key:/ {key=$3} /^ +sync: false/ {printf "%s ", key}' render.yaml | sed 's/ $//')"

echo; echo "== The health check =="
# Render calls the health check every few seconds. On Ballina it failed whenever Aiven had powered the
# free database off (its address no longer resolves), and Render then held every request: the site
# seemed not to open. The health check now answers without the database, and pages say what is wrong.
contains "render.yaml: the health check is PHP's own answer"  render.yaml 'healthCheckPath: /gjendja'
check "/gjendja on this machine"                              "200 ok" "$(curl -s -w ' %{http_code}' "${BASE_URL:-http://localhost/lms-system}/gjendja" | awk '{print $2" "$1}')"
for port in 8767 8768; do
  if curl -s -o /dev/null --max-time 2 http://127.0.0.1:$port/; then
    echo "Port $port is already in use: stop what runs there first."; exit 1
  fi
done

echo; echo "== The scheduler's call: GET /cron with X-Cron-Secret (T29) =="
# cron-job.org calls it to keep the free service awake and the free database in use. Render makes up
# CRON_SECRET; without it, or with another, every call is refused.
check "render.yaml: Render makes up CRON_SECRET"              "true" "$(awk '/- key: CRON_SECRET/ {getline; print ($1 == "generateValue:" ? $2 : "no")}' render.yaml)"
check "/cron on this machine, where no secret is set"         "403" "$(curl -s -o /dev/null -w '%{http_code}' "${BASE_URL:-http://localhost/lms-system}/cron")"
CRON_SECRET_TEST="t29-cron-secret-$(date +%s)-abcdef"
CRON_SECRET="$CRON_SECRET_TEST" "$PHP" -S 127.0.0.1:8768 -t public public/index.php > "$T/cron.log" 2>&1 &
CRON_PID=$!
for i in 1 2 3 4 5 6 7 8 9 10; do curl -s -o /dev/null --max-time 1 http://127.0.0.1:8768/gjendja && break; sleep 0.3; done
check "a secret set, but no header: refused"                  "403" "$(curl -s -o "$T/cron.json" -w '%{http_code}' http://127.0.0.1:8768/cron)"
contains "…saying why"                                        "$T/cron.json" 'X-Cron-Secret mungon ose nuk përputhet.'
check "…another secret: refused"                              "403" "$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Cron-Secret: not-the-secret-0123456789' http://127.0.0.1:8768/cron)"
check "…the secret: the database asked, all well"             "200" "$(curl -s -o "$T/cron.json" -w '%{http_code}' -H "X-Cron-Secret: $CRON_SECRET_TEST" http://127.0.0.1:8768/cron)"
contains "…in so many words"                                  "$T/cron.json" '"ok":true,"database":"ok"'
check "…as a POST it is not a page"                           "405" "$(curl -s -o /dev/null -w '%{http_code}' -X POST -H "X-Cron-Secret: $CRON_SECRET_TEST" http://127.0.0.1:8768/cron)"
kill "$CRON_PID" 2>/dev/null; CRON_PID=
check "a secret under 16 characters refuses even itself"      "403" "$(CRON_SECRET=too-short "$PHP" -r '$_SERVER["HTTP_X_CRON_SECRET"] = "too-short"; require "app/bootstrap.php";
      $r = (new App\Middleware\CronSecret())->handle(App\Core\Request::capture()); echo $r === null ? "allowed" : $r->status();')"

echo; echo "== The database away =="
APP_ENV=production DB_HOST=lms-test.invalid LOG_CHANNEL=stderr CRON_SECRET="$CRON_SECRET_TEST" "$PHP" -S 127.0.0.1:8767 -t public public/index.php > "$T/down.log" 2>&1 &
DOWN_PID=$!
for i in 1 2 3 4 5 6 7 8 9 10; do curl -s -o /dev/null --max-time 1 http://127.0.0.1:8767/gjendja && break; sleep 0.3; done
check "a database with no address: /gjendja still answers"    "200 ok" "$(curl -s --max-time 20 -w ' %{http_code}' http://127.0.0.1:8767/gjendja | awk '{print $2" "$1}')"
check "…Ballina says it is unavailable for now (503)"          "503" "$(curl -s --max-time 30 -D "$T/down.headers" -o "$T/down.html" -w '%{http_code}' http://127.0.0.1:8767/)"
contains "…and when to try again"                             "$T/down.headers" 'Retry-After: 120'
contains "…in Albanian, without the database"                 "$T/down.html" 'Platforma është përkohësisht jashtë funksionit'
contains "…with the site's own stylesheet"                     "$T/down.html" 'href="/assets/css/site.css'
lacks "…and no technical message"                             "$T/down.html" 'SQLSTATE'
contains "the cause still reaches the log"                     "$T/down.log" 'getaddrinfo for lms-test.invalid'
check "the scheduler's call says so (503)"                     "503" "$(curl -s --max-time 30 -D "$T/cron.headers" -o "$T/cron.json" -w '%{http_code}' -H "X-Cron-Secret: $CRON_SECRET_TEST" http://127.0.0.1:8767/cron)"
contains "…so its e-mail for a failed run arrives"             "$T/cron.json" '"ok":false,"database":"unreachable"'
contains "…and when to try again"                             "$T/cron.headers" 'Retry-After: 120'
kill "$DOWN_PID" 2>/dev/null; DOWN_PID=

echo; echo "== The installer, on a throwaway database =="
ROOT "DROP DATABASE IF EXISTS $TESTDB; CREATE DATABASE $TESTDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
UPLOADS=$(ls public/uploads/posts | wc -l)
FILES=$(ls storage/uploads/assignments storage/uploads/submissions | wc -l)
DB_NAME=$TESTDB "$PHP" database/install.php --demo > "$T/install" 2>&1; echo $? > "$T/code"
check "it runs"                                               "0" "$(cat "$T/code")"
contains "…says where it is connected"                        "$T/install" "Databaza \"$TESTDB\""
TABLES=$(grep -c '^CREATE TABLE' database/schema.sql)
check "…every table of the schema"                            "$TABLES" "$(SQLT "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$TESTDB'")"
check "…the demo school's 45 classes"                         "45" "$(SQLT "SELECT COUNT(*) FROM classes")"
check "…a timetable for every class"                          "45" "$(SQLT "SELECT COUNT(DISTINCT class_id) FROM schedule_entries")"
check "…sample news, homework and announcements"              "yes yes yes" "$(for t in posts assignments announcements; do [ "$(SQLT "SELECT COUNT(*) FROM $t")" -gt 0 ] && echo -n yes || echo -n no; echo -n ' '; done | sed 's/ $//')"
check "…900+ students on Ballina"                             "900+" "$(SQLT "SELECT setting_value FROM settings WHERE setting_key = 'figure_students'")"
check "only two test accounts, the ones the demo needs"       "prove.admin prove.mesimdhenes" "$(SQLT "SELECT GROUP_CONCAT(username ORDER BY username SEPARATOR ' ') FROM users WHERE username LIKE 'prove.%'")"
sed -n '/^Llogaritë për prezantim/,$p' "$T/install" > "$T/logins"   # the installer's last part: the logins
check "four logins printed with a temporary password"         "4" "$(grep -cE '^  (prove\.admin|prove\.mesimdhenes|ariana\.gashi|erion\.shala) ' "$T/logins")"
check "…each to be changed at first sign-in"                  "4" "$(SQLT "SELECT COUNT(*) FROM users WHERE username IN ('prove.admin', 'prove.mesimdhenes', 'ariana.gashi', 'erion.shala') AND must_change_password = 1")"
PW=$(grep -E '^  ariana\.gashi ' "$T/logins" | awk '{print $2}')
check "the printed password opens the account"                "yes" "$(verify "$PW" "$(SQLT "SELECT password_hash FROM users WHERE username = 'ariana.gashi'")")"
check "…the published one does not"                           "no" "$(verify 'Nxenes-Demo-2026' "$(SQLT "SELECT password_hash FROM users WHERE username = 'ariana.gashi'")")"
check "another demo student: no published password"           "no" "$(verify 'Nxenes-Demo-2026' "$(SQLT "SELECT password_hash FROM users WHERE username = 'blend.hoxha'")")"
check "the test teacher: no published password either"        "no" "$(verify 'Prove-Mesimdhenes-2026' "$(SQLT "SELECT password_hash FROM users WHERE username = 'prove.mesimdhenes'")")"
check "the slips are logged once"                             "1" "$(SQLT "SELECT COUNT(*) FROM activity_log WHERE action = 'user.credentials_issued'")"
check "…never with a password"                                "0" "$(SQLT "SELECT COUNT(*) FROM activity_log WHERE description LIKE '%$PW%'")"
check "the news photo is the one the image carries"           "posts/demo-shkolla.jpg" "$(SQLT "SELECT GROUP_CONCAT(DISTINCT cover_image) FROM posts WHERE cover_image IS NOT NULL")"
check "…so nothing was copied on this machine"                "$UPLOADS" "$(ls public/uploads/posts | wc -l)"
check "the sample homework comes without attachments"         "0 0" "$(SQLT "SELECT (SELECT COUNT(*) FROM assignment_files), (SELECT COUNT(*) FROM submission_files)" | tr '\t' ' ')"
check "…so no file was written on this machine"               "$FILES" "$(ls storage/uploads/assignments storage/uploads/submissions | wc -l)"
# A new printed morning sheet reaches a database that has one through timetable-update.php (T30)
DB_NAME=$TESTDB "$PHP" database/demo/timetable-update.php --yes > "$T/update" 2>&1; echo $? > "$T/code"
check "timetable-update.php right after the installer"        "0" "$(cat "$T/code")"
contains "…nothing to change: the sheet is the file's"        "$T/update" 'asgjë për të ndryshuar'
contains "…the problem the printed sheet has, named"          "$T/update" '(50) është në dy klasa njëkohësisht: XI-2 dhe XII-7, e enjte, ora 3.'
XII1=$(SQLT "SELECT id FROM classes WHERE grade_level = 12 AND section = 1")
SQLT "UPDATE schedule_sheet_cells SET teacher_number = 60 WHERE class_id = $XII1 AND day_of_week = 4 AND period_number = 1"
echo "jo" | DB_NAME=$TESTDB "$PHP" database/demo/timetable-update.php > "$T/update" 2>&1; echo $? > "$T/code"
check "a cell that differs, and the answer “jo”"              "1 60" "$(cat "$T/code") $(SQLT "SELECT teacher_number FROM schedule_sheet_cells WHERE class_id = $XII1 AND day_of_week = 4 AND period_number = 1")"
contains "…the change listed first"                           "$T/update" 'XII-1, e enjte, ora 1: 60 → 36'
echo "po" | DB_NAME=$TESTDB "$PHP" database/demo/timetable-update.php > "$T/update" 2>&1; echo $? > "$T/code"
check "…and “po”: saved as the file has it"                   "0 36" "$(cat "$T/code") $(SQLT "SELECT teacher_number FROM schedule_sheet_cells WHERE class_id = $XII1 AND day_of_week = 4 AND period_number = 1")"
check "…logged as a save of the sheet"                        "1" "$(SQLT "SELECT COUNT(*) FROM activity_log WHERE action = 'schedule.sheet_updated'")"
check "…the whole sheet still there"                          "660" "$(SQLT "SELECT COUNT(*) FROM schedule_sheet_cells sc JOIN classes c ON c.id = sc.class_id WHERE c.shift = 1")"
APP_ENV=production DB_NAME=$TESTDB "$PHP" database/demo/timetable-update.php --yes > "$T/refused" 2>&1; echo $? > "$T/code"
check "…and it refuses APP_ENV=production, as the demo does"  "1" "$(cat "$T/code")"
# A class whose week is the sheet follows a new one; a week changed by hand is kept. XII-1's
# teachers get subjects (made up for the test, as in sheet_test). oldthu puts back Thursday as
# the sheet of 21.09.2026 had it in the seven classes the new one changed: only XII-1's would
# clash with the others' new Thursday (36 in XII-1 and XII-10 at once)
give()    { SQLT "INSERT INTO teacher_subjects (teacher_id, subject_id) SELECT tp.user_id, s.id FROM teacher_profiles tp, subjects s WHERE tp.timetable_number = $1 AND s.short_name = '$2'"; }
thu()     { SQLT "SELECT CONCAT(s.short_name,'/',tp.timetable_number) FROM schedule_entries se JOIN class_subjects cs ON cs.id = se.class_subject_id JOIN subjects s ON s.id = cs.subject_id JOIN teacher_profiles tp ON tp.user_id = cs.teacher_id WHERE se.class_id = $XII1 AND se.day_of_week = 4 AND se.period_number = $1"; }
oldthu()  { local sql="" pair p n
            for pair in "1:60 26 36 26 41 47" "2:26 25 55 60 55 26" "3:47 27 60 36 66 55" "7:17 9 66 50 42 17" "8:25 36 17 30 9 30" "9:66 60 25 66 50 9" "10:36 47 26 9 30 50"; do
              p=0; for n in ${pair#*:}; do p=$((p+1))
                sql+="UPDATE schedule_sheet_cells sc JOIN classes c ON c.id = sc.class_id SET sc.teacher_number = $n WHERE c.grade_level = 12 AND c.section = ${pair%%:*} AND sc.day_of_week = 4 AND sc.period_number = $p;"
              done
            done; SQLT "$sql"; }
give 3 Shqip; give 15 Gjerm.; give 36 Kimi; give 55 Biol.; give 41 Fiz.; give 25 Angl.
give 60 "Ed. fiz."; give 47 TIK; give 67 Gjeogr.; give 11 Astr.
oldthu
DB_NAME=$TESTDB "$PHP" -r 'require "app/bootstrap.php"; echo implode(",", App\Services\ScheduleSheetService::apply((int) App\Models\AcademicYear::current()["id"], 1, null));' > "$T/applied" 2>&1
check "XII-1 ready: the old sheet becomes its week"           "XII-1 Ed. fiz./60 Kimi/36" "$(cat "$T/applied") $(thu 1) $(thu 3)"
DB_NAME=$TESTDB "$PHP" database/demo/timetable-update.php --yes > "$T/update" 2>&1; echo $? > "$T/code"
contains "…the new sheet: its 18 lessons listed"               "$T/update" 'Ndryshojnë 18 orë:'
check "…XII-1's week follows it"                               "0 Kimi/36 Ed. fiz./60" "$(cat "$T/code") $(thu 1) $(thu 3)"
contains "…and says so"                                        "$T/update" 'Morën orarin e ri si orar mësimi: XII-1.'
contains "…the other classes wait for subjects"                "$T/update" '19 klasa presin lëndët e mësimdhënësve'
SQLT "UPDATE schedule_entries a JOIN schedule_entries b ON b.class_id = a.class_id AND b.day_of_week = 4 AND b.period_number = 5
        SET a.class_subject_id = b.class_subject_id, b.class_subject_id = a.class_subject_id
      WHERE a.class_id = $XII1 AND a.day_of_week = 4 AND a.period_number = 1"
oldthu
DB_NAME=$TESTDB "$PHP" database/demo/timetable-update.php --yes > "$T/update" 2>&1; echo $? > "$T/code"
check "a week changed by hand (Thursday 1st ↔ 5th) is kept"   "0 Fiz./41 Kimi/36" "$(cat "$T/code") $(thu 1) $(thu 5)"
contains "…named, with the way to apply the sheet"             "$T/update" 'Mbajnë orarin e mësimit të ndryshuar me dorë: XII-1.'
check "…while the sheet is the file's again"                  "36 60" "$(SQLT "SELECT GROUP_CONCAT(teacher_number ORDER BY period_number SEPARATOR ' ') FROM schedule_sheet_cells WHERE class_id = $XII1 AND day_of_week = 4 AND period_number IN (1, 3)")"

DB_NAME=$TESTDB "$PHP" database/install.php > "$T/again" 2>&1; echo $? > "$T/code"
check "a second run refuses a database with tables"           "1" "$(cat "$T/code")"
contains "…and says how to start again"                       "$T/again" '--fresh'
echo "nuk-eshte-emri" | DB_NAME=$TESTDB "$PHP" database/install.php --fresh > "$T/fresh" 2>&1; echo $? > "$T/code"
check "--fresh with a wrong name deletes nothing"             "1 45" "$(cat "$T/code") $(SQLT "SELECT COUNT(*) FROM classes")"
echo "$TESTDB" | DB_NAME=$TESTDB "$PHP" database/install.php --fresh > "$T/fresh" 2>&1; echo $? > "$T/code"
check "--fresh with its name builds it again, without the demo" "0 $TABLES 0" "$(cat "$T/code") $(SQLT "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$TESTDB'") $(SQLT "SELECT COUNT(*) FROM classes")"
APP_ENV=production DB_NAME=$TESTDB "$PHP" database/demo/posts.php > "$T/refused" 2>&1; echo $? > "$T/code"
check "a demo script under APP_ENV=production refuses"        "1" "$(cat "$T/code")"
contains "…and says why"                                      "$T/refused" 'Refuzohet'

echo; echo "RESULT: $pass passed, $fail failed"
[ "$fail" -eq 0 ]
