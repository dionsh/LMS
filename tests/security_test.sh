#!/usr/bin/env bash
# The security review's checks (T21):
#   1. the authorization sweep: every route of app/routes.php, as a guest and
#      as each role — who reaches it, who gets 403, who is sent to sign in;
#      a POST without the form's token is refused; unknown IDs never give 500;
#      only the public pages are open to everyone;
#   2. hostile text in every field a person can type (names, titles, texts,
#      comments, the school's details, addresses …): every page of every role
#      shows it as text, never as markup or as an attribute;
#   3. uploads: names with folders or direction-changing characters, scripts
#      and server files under any name;
#   4. the headers, the session cookie, signing out, the private folders.
# Development database only; everything it changes is put back.
#
#   bash tests/security_test.sh
cd "$(dirname "$0")/.." || exit 1
B="${BASE_URL:-http://localhost/lms-system}"
PHP="${PHP_BIN:-/c/xampp_ick/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp_ick/mysql/bin/mysql.exe}"
SQL() { "$MYSQL" -u root --default-character-set=utf8mb4 -N "${DB_NAME:-kuvendi_lms}" -e "$1" | tr -d '\r'; }
LOG_MARK=$(SQL "SELECT IFNULL(MAX(id), 0) FROM activity_log")
trap 'SQL "DELETE FROM activity_log WHERE id > $LOG_MARK"' EXIT
STORE=storage/uploads/assignments

restore() {
  for f in $(SQL "SELECT af.stored_name FROM assignment_files af JOIN assignments a ON a.id = af.assignment_id WHERE a.title LIKE 'T21%'"); do rm -f "$STORE/$f"; done
  SQL "DELETE FROM notifications WHERE title LIKE 'T21%';
       DELETE FROM grades WHERE title LIKE 'T21%' OR assessment_id IN (SELECT id FROM assessments WHERE title LIKE 'T21%');
       DELETE FROM assessments WHERE title LIKE 'T21%';
       DELETE FROM submissions WHERE assignment_id IN (SELECT id FROM assignments WHERE title LIKE 'T21%');
       DELETE FROM assignments WHERE title LIKE 'T21%';
       DELETE FROM announcements WHERE title LIKE 'T21%';
       DELETE FROM posts WHERE slug LIKE 't21-%';
       DELETE FROM faqs WHERE question LIKE 'T21%';
       DELETE FROM useful_links WHERE title LIKE 'T21%';
       DELETE FROM contact_messages WHERE subject LIKE 'T21%';"
  if [ -n "$(SQL "SHOW TABLES LIKE 't21_saved_settings'")" ]; then
    SQL "UPDATE settings s JOIN t21_saved_settings o ON o.setting_key = s.setting_key SET s.setting_value = o.setting_value;
         UPDATE users u JOIN t21_saved_users o ON o.id = u.id SET u.first_name = o.first_name, u.last_name = o.last_name;
         UPDATE teacher_profiles p JOIN t21_saved_profiles o ON o.user_id = p.user_id SET p.title = o.title;
         UPDATE subjects s JOIN t21_saved_subjects o ON o.id = s.id SET s.name = o.name;
         UPDATE grade_types g JOIN t21_saved_types o ON o.id = g.id SET g.name = o.name;
         UPDATE academic_years y JOIN t21_saved_years o ON o.id = y.id SET y.name = o.name;
         UPDATE classes c JOIN t21_saved_classes o ON o.id = c.id SET c.stream = o.stream;
         UPDATE duty_posts d JOIN t21_saved_duty o ON o.id = d.id SET d.name = o.name;
         UPDATE post_categories p JOIN t21_saved_categories o ON o.id = p.id SET p.name = o.name;
         DROP TABLE t21_saved_settings, t21_saved_users, t21_saved_profiles, t21_saved_subjects, t21_saved_types,
                    t21_saved_years, t21_saved_classes, t21_saved_duty, t21_saved_categories;"
  fi
  "$PHP" database/demo/test-accounts.php > /dev/null
}
restore
FILES_BEFORE=$(ls "$STORE" 2>/dev/null | wc -l)

T=$(mktemp -d); pass=0; fail=0
check()    { if [ "$2" = "$3" ]; then pass=$((pass+1)); printf "PASS  %-62s %s\n" "$1" "$3";
             else fail=$((fail+1)); printf "FAIL  %-62s got '%s' expected '%s'\n" "$1" "$3" "$2"; fi; }
contains() { if grep -q -- "$3" "$2"; then pass=$((pass+1)); printf "PASS  %-62s contains \"%s\"\n" "$1" "$3";
             else fail=$((fail+1)); printf "FAIL  %-62s missing \"%s\"\n" "$1" "$3"; fi; }
lacks()    { if ! grep -q -- "$3" "$2"; then pass=$((pass+1)); printf "PASS  %-62s no \"%s\"\n" "$1" "$3";
             else fail=$((fail+1)); printf "FAIL  %-62s unexpected \"%s\"\n" "$1" "$3"; fi; }
token()  { curl -s -b "$1" -c "$1" "$B$2" | grep -oE 'name="_token" value="[a-f0-9]+"' | head -1 | sed -E 's/.*value="([a-f0-9]+)"/\1/'; }
code()   { curl -s -o "$T/body" -w "%{http_code}" -b "$1" -c "$1" "$B$2"; }
go()     { curl -s -o "$T/body" -w "%{http_code} %{redirect_url}" -b "$1" -c "$1" "$B$2" | sed "s#$B##"; }
login()  { local t; t=$(token "$1" /hyr); curl -s -o "$T/body" -w "%{http_code} %{redirect_url}" -b "$1" -c "$1" \
             --data-urlencode "_token=$t" --data-urlencode "login=$2" --data-urlencode "password=$3" "$B/hyr" | sed "s#$B##"; }
mpost()  { local jar=$1 path=$2 page=$3; shift 3; local t; t=$(token "$jar" "$page")
           curl -s -o "$T/body" -w "%{http_code} %{redirect_url}" -b "$jar" -c "$jar" --form-string "_token=$t" "$@" "$B$path" | sed "s#$B##"; }
win()    { cygpath -w "$1"; }

A="$T/admin";   login $A prove.admin Prove-Admin-2026 >/dev/null
M="$T/teacher"; login $M prove.mesimdhenes Prove-Mesimdhenes-2026 >/dev/null
S="$T/student"; login $S prove.nxenes Prove-Nxenes-2026 >/dev/null
X="$T/ariana";  login $X ariana.gashi Nxenes-Demo-2026 >/dev/null
G="$T/guest";   code $G /hyr >/dev/null

echo "== 1. Who reaches every route =="
"$PHP" tests/routes_list.php > "$T/routes"
check "the routes are listed" "yes" "$([ "$(wc -l < "$T/routes")" -gt 150 ] && echo yes || echo no)"
check "development has its tools (/_sistemi, /_stilet)" "4" "$(awk -F'\t' '$2 ~ /^\/_/' "$T/routes" | wc -l | tr -d ' ')"
check "  the live server has none of them" "0" "$("$PHP" tests/routes_list.php production | awk -F'\t' '$2 ~ /^\/_/' | wc -l | tr -d ' ')"
# Only these are open to everyone (and, in development, the style guide and the system check);
# /gjendja is Render's health check, which only says "ok"
check "only the public pages need no sign-in" \
  "GET / | GET /gjendja | GET /kontakti | GET /lajme | GET /lajme/kategoria/{slug:[a-z0-9-]+} | GET /lajme/{slug:[a-z0-9-]+} | GET /programet | GET /pyetje-te-shpeshta | GET /rreth-nesh | POST /asistenti | POST /asistenti/rifillo | POST /dil | POST /kontakti" \
  "$(awk -F'\t' '$3 == "-" && $2 !~ /^\/_/ {print $1" "$2}' "$T/routes" | sort | paste -sd'|' | sed 's/|/ | /g')"
check "the scheduler's call needs its secret"                  "cron" "$(awk -F'\t' '$2 == "/cron" {print $3}' "$T/routes")"
check "every /admin route is for administrators only" "0" "$(awk -F'\t' '$2 ~ /^\/admin/ && $3 !~ /role:admin$/' "$T/routes" | wc -l | tr -d ' ')"
check "every /mesimdhenesi route is for teachers only" "0" "$(awk -F'\t' '$2 ~ /^\/mesimdhenesi/ && $3 !~ /role:teacher$/' "$T/routes" | wc -l | tr -d ' ')"
check "every /nxenesi route is for students only" "0" "$(awk -F'\t' '$2 ~ /^\/nxenesi/ && $3 !~ /role:student$/' "$T/routes" | wc -l | tr -d ' ')"
check "every signed-in page also needs a chosen password" "0" "$(awk -F'\t' '$3 ~ /role:/ && $3 !~ /password\.changed/' "$T/routes" | wc -l | tr -d ' ')"

# A pattern with its parameters filled in: unknown IDs, real shifts and grades
fill() { echo "$1" | sed -E 's/\{(id|studentId)(:[^}]*)?\}/999999/g; s/\{slug(:[^}]*)?\}/nuk-ekziston/g; s/\{shift(:[^}]*)?\}/1/g;
                              s/\{level(:[^}]*)?\}/10/g; s/\{type(:[^}]*)?\}/detyre/g; s/\{batch(:[^}]*)?\}/abcdef/g'; }
# What a response means here: sent to sign in, refused, a server error, or reached
outcome() { local c=${1%% *} r=${1#* }
            case "$c" in 302|303) [ "${r%%\?*}" = "/hyr" ] && echo hyr || echo ok ;; 403) echo 403 ;; 5*) echo 500 ;; *) echo ok ;; esac; }
post_as() { curl -s -o /dev/null -w "%{http_code} %{redirect_url}" -b "$1" -c "$1" --data-urlencode "_token=$2" --data "t21=1" "$B$3" | sed "s#$B##"; }
TG=$(token $G /hyr); TS=$(token $S /profili); TM=$(token $M /profili); TA=$(token $A /profili)

while IFS=$'\t' read -r method pattern middleware; do
  path=$(fill "$pattern")
  case "$pattern" in /_*) continue ;; esac                     # development tools: not in production
  role=$(echo "$middleware" | grep -oE 'role:[a-z,]+' | cut -d: -f2)
  want() { if [ -z "$role" ]; then echo ok; elif [[ ",$role," == *",$1,"* ]]; then echo ok; else echo 403; fi; }
  if [ "$method" = "GET" ] && [[ "$middleware" == *cron* ]]; then
    # The scheduler's call (T29): refused without its X-Cron-Secret, whoever asks
    expected="guest=403 student=403 teacher=403 admin=403"
    actual="guest=$(outcome "$(go $G "$path")") student=$(outcome "$(go $S "$path")") teacher=$(outcome "$(go $M "$path")") admin=$(outcome "$(go $A "$path")")"
    check "GET $pattern" "$expected" "$actual"
  elif [ "$method" = "GET" ]; then
    guest=$( [[ "$middleware" == *auth* ]] && echo hyr || echo ok )
    expected="guest=$guest student=$(want student) teacher=$(want teacher) admin=$(want admin)"
    actual="guest=$(outcome "$(go $G "$path")") student=$(outcome "$(go $S "$path")") teacher=$(outcome "$(go $M "$path")") admin=$(outcome "$(go $A "$path")")"
    check "GET $pattern" "$expected" "$actual"
  else
    # No token: refused, whoever sends it. The other roles' POSTs: refused even with a valid token.
    expected="no-token=403"; actual="no-token=$(outcome "$(curl -s -o /dev/null -w "%{http_code} %{redirect_url}" -b $A -c $A --data "t21=1" "$B$path" | sed "s#$B##")")"
    if [[ "$middleware" == *auth* ]]; then
      expected="$expected guest=hyr"; actual="$actual guest=$(outcome "$(post_as $G "$TG" "$path")")"
    fi
    if [ -n "$role" ]; then
      for who in student teacher admin; do
        [ "$(want $who)" = "ok" ] && continue
        case $who in student) jar=$S; tok=$TS ;; teacher) jar=$M; tok=$TM ;; admin) jar=$A; tok=$TA ;; esac
        expected="$expected $who=403"; actual="$actual $who=$(outcome "$(post_as $jar "$tok" "$path")")"
      done
    fi
    check "POST $pattern" "$expected" "$actual"
  fi
done < "$T/routes"
check "after the sweep the administrator is still signed in" 200 "$(code $A /admin)"
check "unknown IDs give 404 to the right role" "404 404 404" "$(code $A /admin/klasat/999999) $(code $M /mesimdhenesi/detyrat/999999) $(code $X /nxenesi/detyrat/999999)"

echo "== 2. Hostile text is shown as text, everywhere =="
P='T21<x-t21>"data-t21="1'
U='https://example.com/t21"<x-t21>'
YEAR=$(SQL "SELECT id FROM academic_years WHERE is_current = 1")
TERM_ID=$(SQL "SELECT id FROM terms WHERE academic_year_id = $YEAR AND CURDATE() BETWEEN starts_on AND ends_on")
[ -n "$TERM_ID" ] || TERM_ID=$(SQL "SELECT id FROM terms WHERE academic_year_id = $YEAR ORDER BY sort_order LIMIT 1")
ADMIN=$(SQL "SELECT id FROM users WHERE username = 'prove.admin'")
TEACHER=$(SQL "SELECT id FROM users WHERE username = 'prove.mesimdhenes'")
ARIANA=$(SQL "SELECT id FROM users WHERE username = 'ariana.gashi'")
XII1=$(SQL "SELECT class_id FROM enrollments WHERE student_id = $ARIANA AND academic_year_id = $YEAR")
CS=$(SQL "SELECT id FROM class_subjects WHERE class_id = $XII1 AND teacher_id = $TEACHER LIMIT 1")
SUBJECT=$(SQL "SELECT subject_id FROM class_subjects WHERE id = $CS")
HOMEWORK=$(SQL "SELECT id FROM grade_types WHERE code = 'homework'")
TEST_TYPE=$(SQL "SELECT id FROM grade_types WHERE code = 'test'")
DUTY=$(SQL "SELECT id FROM duty_posts ORDER BY sort_order LIMIT 1")
LAJME=$(SQL "SELECT id FROM post_categories WHERE slug = 'lajme'")

SQL "CREATE TABLE t21_saved_settings AS SELECT setting_key, setting_value FROM settings;
     CREATE TABLE t21_saved_users AS SELECT id, first_name, last_name FROM users WHERE id IN ($ADMIN, $TEACHER, $ARIANA);
     CREATE TABLE t21_saved_profiles AS SELECT user_id, title FROM teacher_profiles WHERE user_id = $TEACHER;
     CREATE TABLE t21_saved_subjects AS SELECT id, name FROM subjects WHERE id = $SUBJECT;
     CREATE TABLE t21_saved_types AS SELECT id, name FROM grade_types WHERE id IN ($HOMEWORK, $TEST_TYPE);
     CREATE TABLE t21_saved_years AS SELECT id, name FROM academic_years WHERE id = $YEAR;
     CREATE TABLE t21_saved_classes AS SELECT id, stream FROM classes WHERE id = $XII1;
     CREATE TABLE t21_saved_duty AS SELECT id, name FROM duty_posts WHERE id = $DUTY;
     CREATE TABLE t21_saved_categories AS SELECT id, name FROM post_categories WHERE id = $LAJME;"
SQL "UPDATE settings SET setting_value = '$P' WHERE setting_key IN ('school_name', 'school_short_name', 'school_tagline', 'principal_name',
       'school_address', 'school_city', 'school_phone', 'school_email', 'about_intro', 'about_body', 'principal_message');
     UPDATE settings SET setting_value = '$U' WHERE setting_key IN ('school_map_url', 'facebook_url', 'instagram_url');
     UPDATE users SET first_name = '$P' WHERE id = $ADMIN;
     UPDATE users SET last_name = '$P' WHERE id IN ($TEACHER, $ARIANA);
     UPDATE teacher_profiles SET title = 'T21<x-t21>\"data-t21=\"1' WHERE user_id = $TEACHER;
     UPDATE subjects SET name = '$P' WHERE id = $SUBJECT;
     UPDATE grade_types SET name = '$P' WHERE id IN ($HOMEWORK, $TEST_TYPE);
     UPDATE academic_years SET name = '<x-t21>2026' WHERE id = $YEAR;   -- the name holds 20 characters
     UPDATE classes SET stream = '$P' WHERE id = $XII1;
     UPDATE duty_posts SET name = '$P' WHERE id = $DUTY;
     UPDATE post_categories SET name = '$P' WHERE id = $LAJME;
     INSERT INTO posts (category_id, author_id, title, slug, excerpt, body, status, published_at, is_featured)
       VALUES ($LAJME, $ADMIN, '$P', 't21-lajm', '$P', '$P $U', 'published', NOW(), 1);
     INSERT INTO announcements (author_id, title, body, audience, is_pinned, published_at) VALUES ($ADMIN, '$P', '$P $U', 'everyone', 1, NOW());
     INSERT INTO assignments (class_subject_id, grade_type_id, created_by, title, description, instructions, due_at, status, published_at)
       VALUES ($CS, $HOMEWORK, $TEACHER, '$P', '$P $U', '$P', NOW() + INTERVAL 3 DAY, 'published', NOW());
     INSERT INTO assessments (class_subject_id, term_id, grade_type_id, created_by, title, description, scheduled_on, max_points)
       VALUES ($CS, $TERM_ID, $TEST_TYPE, $TEACHER, '$P', '$P', CURDATE() + INTERVAL 2 DAY, 20);
     INSERT INTO grades (student_id, class_subject_id, term_id, grade_type_id, grade, title, comment, graded_on, graded_by)
       VALUES ($ARIANA, $CS, $TERM_ID, $TEST_TYPE, 4, '$P', '$P', CURDATE(), $TEACHER);
     INSERT INTO notifications (user_id, type, title, body, url) VALUES ($ARIANA, 'schedule.changed', '$P', '$P', '/nxenesi');
     INSERT INTO faqs (question, answer, sort_order, is_published) VALUES ('$P', '$P $U', 1, 1);
     INSERT INTO useful_links (title, url, description, sort_order) VALUES ('$P', '$U', '$P', 1);
     INSERT INTO contact_messages (name, email, subject, message, ip_address) VALUES ('$P', '$P', '$P', '$P $U', '10.0.0.21');
     INSERT INTO activity_log (user_id, action, description) VALUES ($ADMIN, 'settings.updated', '$P');"
HW=$(SQL "SELECT id FROM assignments WHERE title LIKE 'T21%'")
TST=$(SQL "SELECT id FROM assessments WHERE title LIKE 'T21%'")
SQL "INSERT INTO submissions (assignment_id, student_id, body, status, submitted_at, feedback) VALUES ($HW, $ARIANA, '$P $U', 'returned', NOW(), '$P')"
SUB=$(SQL "SELECT id FROM submissions WHERE assignment_id = $HW")
POST_ID=$(SQL "SELECT id FROM posts WHERE slug = 't21-lajm'")
MSG=$(SQL "SELECT id FROM contact_messages WHERE subject LIKE 'T21%'")
MARK=$(SQL "SELECT id FROM grades WHERE title LIKE 'T21%'")

safe() {   # every page the list names, for one person: answered, and never the markup
  local jar=$1; shift
  for page in "$@"; do
    local c; c=$(code $jar "$page")
    local ok=200; [[ "$page" == *nuk-ekziston* ]] && ok=404   # the error page carries the school's name too
    if [ "$c" != "$ok" ]; then check "$page answers" "$ok" "$c"; continue; fi
    if grep -q -- '<x-t21' "$T/body" || grep -q -- 'data-t21="1"' "$T/body"; then
      fail=$((fail+1)); printf "FAIL  %-62s the text came out as markup\n" "$page"
    else
      pass=$((pass+1)); printf "PASS  %-62s %s\n" "$page" "$(grep -c -- '&lt;x-t21&gt;' "$T/body") times, as text"
    fi
  done
}
echo "-- a visitor"
safe $G / /lajme /lajme/t21-lajm /lajme/kategoria/lajme /rreth-nesh /programet /pyetje-te-shpeshta /kontakti /hyr /faqja-qe-nuk-ekziston
echo "-- a student of the class"
safe $X / /rreth-nesh /stafi /nxenesi /nxenesi/orari /nxenesi/lendet /nxenesi/lendet/$CS /nxenesi/detyrat /nxenesi/detyrat/$HW /nxenesi/vleresimet /nxenesi/notat \
        /nxenesi/njoftimet /lajmerimet /profili
echo "-- the teacher"
safe $M /mesimdhenesi /mesimdhenesi/orari /mesimdhenesi/klasat /mesimdhenesi/klasat/$CS /mesimdhenesi/detyrat /mesimdhenesi/detyrat/$HW \
        /mesimdhenesi/detyrat/$HW/ndrysho /mesimdhenesi/dorezimet/$SUB /mesimdhenesi/vleresimet /mesimdhenesi/vleresimet/$TST \
        /mesimdhenesi/vleresimet/$TST/ndrysho "/mesimdhenesi/klasat/$CS/ditari" "/mesimdhenesi/klasat/$CS/nxenesit/$ARIANA" \
        /mesimdhenesi/notat/$MARK /mesimdhenesi/njoftimet /mesimdhenesi/njoftimet/krijo /mesimdhenesi/detyrat/krijo
echo "-- the administrator"
safe $A /admin /admin/nxenesit "/admin/nxenesit?klasa=$XII1" /admin/mesimdhenesit /admin/perdoruesit /admin/perdoruesit/$ARIANA/ndrysho \
        /admin/perdoruesit/$TEACHER/ndrysho /admin/klasat /admin/klasat/$XII1 /admin/klasat/$XII1/ndrysho /admin/orari "/admin/orari?shfaq=mesimdhenesit" \
        /admin/orari/klasa/$XII1 /admin/orari/mesimdhenesi/$TEACHER /admin/orari/numrat /admin/orari/oret /admin/kujdestaria /admin/plani-mesimor \
        /admin/plani-mesimor/12 /admin/lendet /admin/lendet/$SUBJECT/ndrysho /admin/sallat /admin/vitet-shkollore /admin/notat "/admin/notat?lista=gjysmevjetori" \
        /admin/notat/$MARK /admin/njoftimet /admin/lajmet /admin/lajmet/$POST_ID /admin/lajmet/$POST_ID/ndrysho /admin/kategorite /admin/detyrat \
        /admin/detyrat/$HW /admin/dorezimet/$SUB /admin/mesazhet /admin/mesazhet/$MSG /admin/faqja /admin/faqja/pyetjet /admin/faqja/lidhjet \
        /admin/cilesimet /admin/statistikat /admin/aktiviteti
restore
check "everything put back (the school's name)" "1" "$(SQL "SELECT COUNT(*) FROM settings WHERE setting_key = 'school_name' AND setting_value NOT LIKE 'T21%'")"

echo "== 3. Uploads =="
A="$T/admin2"; login $A prove.admin Prove-Admin-2026 >/dev/null
M="$T/teacher2"; login $M prove.mesimdhenes Prove-Mesimdhenes-2026 >/dev/null
"$PHP" -r 'file_put_contents($argv[1] . "/ok.pdf", "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");' "$(win "$T")"
printf '<?php echo "ran"; ?>' > "$T/script.php"
printf 'Require all granted\n' > "$T/htaccess"
DUE=$(date -d '+5 days' +%Y-%m-%d)
draft() { mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo --form-string "class_subject_id=$CS" --form-string "grade_type_id=$HOMEWORK" \
            --form-string "title=$1" --form-string "description=Pershkrim." --form-string "due_date=$DUE" --form-string "due_time=23:59" \
            --form-string "allow_late=1" --form-string "veprimi=skice" "${@:2}"; }
ROWS0=$(SQL "SELECT COUNT(*) FROM assignment_files")
check "a script → refused" "422 " "$(draft 'T21 Skript' -F "files[]=@$(win "$T/script.php");filename=detyra.php")"
check "a script named .pdf.php → refused" "422 " "$(draft 'T21 Skript 2' -F "files[]=@$(win "$T/script.php");filename=detyra.pdf.php")"
check "a server file (.htaccess) → refused" "422 " "$(draft 'T21 Htaccess' -F "files[]=@$(win "$T/htaccess");filename=.htaccess")"
check "a .phtml → refused" "422 " "$(draft 'T21 Phtml' -F "files[]=@$(win "$T/script.php");filename=faqe.phtml")"
check "  nothing stored" "$ROWS0 $FILES_BEFORE" "$(SQL "SELECT COUNT(*) FROM assignment_files") $(ls "$STORE" 2>/dev/null | wc -l)"
check "a PDF whose name climbs folders" "302 /mesimdhenesi/detyrat/" "$(draft 'T21 Emri' -F "files[]=@$(win "$T/ok.pdf");filename=../../../public/t21-dalje.pdf" | sed -E 's#[0-9]+$##')"
ROW=$(SQL "SELECT CONCAT(original_name, ' | ', stored_name) FROM assignment_files af JOIN assignments a ON a.id = af.assignment_id WHERE a.title = 'T21 Emri'")
check "  keeps only its name" "t21-dalje.pdf" "${ROW%% | *}"
check "  is stored under a random name, in the private folder" "yes" "$(echo "${ROW##* | }" | grep -qE '^[a-f0-9]{32}$' && [ -f "$STORE/${ROW##* | }" ] && echo yes || echo no)"
check "  nothing reached public/" "no" "$([ -e public/t21-dalje.pdf ] && echo yes || echo no)"
# A name with a right-to-left override, which would show "…fdp.exe" as "…exe.pdf"
printf 'form = "files[]=@%s;filename=t21-\xe2\x80\xaefdp.exe.pdf"\n' "$(win "$T/ok.pdf" | sed 's#\\#\\\\#g')" > "$T/bidi.cfg"
check "a name with a direction-changing character" "302 /mesimdhenesi/detyrat/" "$(draft 'T21 Bidi' -K "$(win "$T/bidi.cfg")" | sed -E 's#[0-9]+$##')"
check "  stored without it" "t21-fdp.exe.pdf" "$(SQL "SELECT original_name FROM assignment_files af JOIN assignments a ON a.id = af.assignment_id WHERE a.title = 'T21 Bidi'")"
FILE=$(SQL "SELECT af.id FROM assignment_files af JOIN assignments a ON a.id = af.assignment_id WHERE a.title = 'T21 Emri'")
curl -s -D "$T/headers" -o /dev/null -b $M "$B/skedari/detyre/$FILE"; tr -d '\r' < "$T/headers" > "$T/h"
contains "the download is an attachment" "$T/h" 'Content-Disposition: attachment; filename="t21-dalje.pdf"'
contains "  never sniffed" "$T/h" 'X-Content-Type-Options: nosniff'
contains "  and never kept by the browser" "$T/h" 'Cache-Control: no-store'
check "the private folder cannot be opened from a browser" "no" "$(c=$(curl -s -o /dev/null -w '%{http_code}' "$B/storage/uploads/assignments/${ROW##* | }"); [ "$c" = 200 ] && echo yes || echo no)"

echo "== 4. Headers, the session, the private folders =="
curl -s -D "$T/headers" -o /dev/null -b $A "$B/admin"; tr -d '\r' < "$T/headers" > "$T/h"
contains "a signed-in page is never stored" "$T/h" 'Cache-Control: no-store'
contains "  a content security policy" "$T/h" "Content-Security-Policy: default-src 'self'"
lacks "  without unsafe-inline" "$T/h" 'unsafe-inline'
lacks "  without unsafe-eval" "$T/h" 'unsafe-eval'
contains "  that no site may frame" "$T/h" "frame-ancestors 'none'"
contains "  nosniff" "$T/h" 'X-Content-Type-Options: nosniff'
contains "  no framing (older browsers)" "$T/h" 'X-Frame-Options: DENY'
contains "  a referrer policy" "$T/h" 'Referrer-Policy: strict-origin-when-cross-origin'
contains "  a permissions policy" "$T/h" 'Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()'
contains "  its own browsing context" "$T/h" 'Cross-Origin-Opener-Policy: same-origin'
lacks "  no X-Powered-By" "$T/h" 'X-Powered-By'
N="$T/new"
curl -s -D "$T/headers" -o "$T/body" -c $N "$B/hyr"; tr -d '\r' < "$T/headers" > "$T/h"
contains "the session cookie is HttpOnly and SameSite" "$T/h" 'HttpOnly; SameSite=Lax'
BEFORE=$(grep -o 'kai_session[[:space:]]*[a-z0-9]*' $N | awk '{print $2}')
login $N prove.admin Prove-Admin-2026 >/dev/null
AFTER=$(grep -o 'kai_session[[:space:]]*[a-z0-9]*' $N | awk '{print $2}')
check "signing in gives a new session ID" "yes" "$([ -n "$BEFORE" ] && [ -n "$AFTER" ] && [ "$BEFORE" != "$AFTER" ] && echo yes || echo no)"
check "signing out with GET → 405" 405 "$(code $N /dil)"
check "signing out (POST)" "302 /hyr" "$(t=$(token $N /admin); curl -s -o /dev/null -w "%{http_code} %{redirect_url}" -b $N -c $N --data-urlencode "_token=$t" "$B/dil" | sed "s#$B##" | sed -E 's#\?.*##')"
check "  the old session is gone" "302 /hyr" "$(go $N /admin | sed -E 's#\?.*##')"
for p in /app/routes.php /config/config.php /config/config.local.php /storage/logs/ /database/schema.sql /tests/README.md /docs/ARCHITECTURE.md /.git/HEAD /assets/img/ /uploads/; do
  c=$(curl -s -o /dev/null -w '%{http_code}' "$B$p")
  check "$p cannot be read" "no" "$([ "$c" = 200 ] && echo yes || echo no)"
done
check "an unknown page" 404 "$(code $G /nuk/ekziston)"
lacks "  shows no server path" "$T/body" 'xampp'
lacks "  nor a stack trace" "$T/body" 'Stack trace'

restore
rm -rf "$T"
echo
echo "Passed: $pass  Failed: $fail"
[ "$fail" -eq 0 ]
