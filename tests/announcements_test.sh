#!/usr/bin/env bash
# End-to-end test of announcements and notifications (T14). The bell: its
# count, the list, opening one (marked as read, never leading off the site)
# and marking all as read. Announcements (W7): the administrator's for
# everyone, the students, the teachers or one class, a teacher's for their own
# classes; who reads which, pinned ones on top, the last day they show,
# changes and deletions in the activity log, and nobody touching what is not
# theirs. Development database only; everything it changes is restored.
#
#   bash tests/announcements_test.sh
cd "$(dirname "$0")/.." || exit 1
B="${BASE_URL:-http://localhost/lms-system}"
PHP="${PHP_BIN:-/c/xampp_ick/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp_ick/mysql/bin/mysql.exe}"
SQL() { "$MYSQL" -u root --default-character-set=utf8mb4 -N "${DB_NAME:-kuvendi_lms}" -e "$1"; }
YEAR="(SELECT id FROM academic_years WHERE is_current = 1)"

# Notifications are added, opened and marked as read along the way, so they
# are saved first and put back exactly, also after a run that was cut short.
restore() {
  SQL "DELETE FROM announcements WHERE title LIKE 'T14 %';"
  if [ -n "$(SQL "SHOW TABLES LIKE 't14_saved_log'")" ]; then
    SQL "DELETE FROM notifications;
         INSERT INTO notifications SELECT * FROM t14_saved_notifications;
         DELETE FROM activity_log WHERE id > (SELECT last_id FROM t14_saved_log);
         DROP TABLE t14_saved_notifications, t14_saved_log;"
  fi
  "$PHP" database/demo/test-accounts.php > /dev/null
}
restore
# What must be exactly as before once the test is over
snapshot() { SQL "SELECT CONCAT(
  (SELECT CONCAT(COUNT(*), '/', IFNULL(SUM(CRC32(CONCAT_WS('/', id, user_id, type, title, IFNULL(body, '-'), IFNULL(url, '-'), IFNULL(read_at, '-'), created_at))), 0)) FROM notifications), '|',
  (SELECT CONCAT(COUNT(*), '/', IFNULL(SUM(CRC32(CONCAT_WS('/', id, IFNULL(author_id, '-'), title, body, audience, IFNULL(class_id, '-'), is_pinned, published_at, IFNULL(expires_at, '-')))), 0)) FROM announcements))"; }
DEMO=$(snapshot)
SQL "CREATE TABLE t14_saved_notifications AS SELECT * FROM notifications;
     CREATE TABLE t14_saved_log AS SELECT IFNULL(MAX(id), 0) AS last_id FROM activity_log;"
LOG_START=$(SQL "SELECT last_id FROM t14_saved_log")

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
post()   { local jar=$1 path=$2 page=$3; shift 3; local t; t=$(token "$jar" "$page")
           curl -s -o "$T/body" -w "%{http_code} %{redirect_url}" -b "$jar" -c "$jar" --data-urlencode "_token=$t" "$@" "$B$path" | sed "s#$B##"; }
# Whether the first text comes before the second on the page (each title is on its own line)
before() { local a b; a=$(grep -n -- "$1" "$T/body" | head -1 | cut -d: -f1); b=$(grep -n -- "$2" "$T/body" | head -1 | cut -d: -f1)
           if [ -n "$a" ] && [ -n "$b" ] && [ "$a" -lt "$b" ]; then echo yes; else echo no; fi; }
first_title() { grep -oE 'announcement__title"[^>]*>[^<]*' "$T/body" | head -1 | sed 's/.*>//'; }
article() { sed -n "/id=\"njoftimi-$1\"/,/<\/article>/p" "$T/body"; }
id_of()  { SQL "SELECT MAX(id) FROM announcements WHERE title = '$1'"; }
logged() { SQL "SELECT CONCAT(user_id, ' ', action) FROM activity_log WHERE subject_type = 'announcement' AND subject_id = $1 ORDER BY id DESC LIMIT 1"; }
log_count() { SQL "SELECT COUNT(*) FROM activity_log WHERE id > $LOG_START AND subject_type = 'announcement'"; }

ADMIN=$(SQL "SELECT id FROM users WHERE username='prove.admin'")
TEACHER=$(SQL "SELECT id FROM users WHERE username='prove.mesimdhenes'")
TESTER=$(SQL "SELECT id FROM users WHERE username='prove.nxenes'")
ARIANA=$(SQL "SELECT id FROM users WHERE username='ariana.gashi'")
XII1=$(SQL "SELECT id FROM classes WHERE grade_level=12 AND section=1 AND academic_year_id=$YEAR")
XI5=$(SQL "SELECT id FROM classes WHERE grade_level=11 AND section=5 AND academic_year_id=$YEAR")
# A class of this year the test teacher neither teaches nor leads, and another teacher
FOREIGN=$(SQL "SELECT c.id FROM classes c WHERE c.academic_year_id=$YEAR AND c.id NOT IN (SELECT class_id FROM class_subjects WHERE teacher_id=$TEACHER)
               AND (c.homeroom_teacher_id IS NULL OR c.homeroom_teacher_id<>$TEACHER) ORDER BY c.grade_level, c.section LIMIT 1")
FOREIGN2=$(SQL "SELECT c.id FROM classes c WHERE c.academic_year_id=$YEAR AND c.id NOT IN (SELECT class_id FROM class_subjects WHERE teacher_id=$TEACHER)
                AND (c.homeroom_teacher_id IS NULL OR c.homeroom_teacher_id<>$TEACHER) AND c.id<>$FOREIGN ORDER BY c.grade_level, c.section LIMIT 1")
OTHER=$(SQL "SELECT id FROM users WHERE role='teacher' AND id<>$TEACHER AND status='active' ORDER BY id LIMIT 1")

IN3=$(date -d '+3 days' +%Y-%m-%d)
IN2=$(date -d '+2 days' +%Y-%m-%d)
IN10=$(date -d '+10 days' +%Y-%m-%d)
IN10_DOTS=$(date -d '+10 days' +%d.%m.%Y)
YESTERDAY=$(date -d '-1 day' +%Y-%m-%d)
LAST_EVENING=$(date -d '+3 days' +%Y-%m-%dT23:30)   # the last day of an announcement shown until +3 days
AFTER=$(date -d '+4 days' +%Y-%m-%dT08:00)          # …the morning after it
EARLIER=$(date -d '-1 day' +%Y-%m-%dT10:00)         # before anything this test writes was published

A="$T/admin";   login $A prove.admin Prove-Admin-2026 >/dev/null
M="$T/teacher"; login $M prove.mesimdhenes Prove-Mesimdhenes-2026 >/dev/null
S="$T/ariana";  login $S ariana.gashi Nxenes-Demo-2026 >/dev/null
S2="$T/blend";  login $S2 blend.hoxha Nxenes-Demo-2026 >/dev/null
E="$T/era";     login $E era.kelmendi Nxenes-Demo-2026 >/dev/null
P="$T/tester";  login $P prove.nxenes Prove-Nxenes-2026 >/dev/null

echo "== The bell: notifications =="
# Ariana's own, newest first: one inside the portal, three that point elsewhere, one already read yesterday
SQL "INSERT INTO notifications (user_id, type, title, body, url, created_at) VALUES
       ($ARIANA, 'assignment.published', 'T14 Detyre e re', 'T14 afati <b>neser</b>', '/nxenesi/detyrat', NOW()),
       ($ARIANA, 'grade.created', 'T14 Jashte faqes', NULL, 'https://example.com/x', NOW() - INTERVAL 1 MINUTE),
       ($ARIANA, 'schedule.changed', 'T14 Dy vija', NULL, '//example.com/x', NOW() - INTERVAL 2 MINUTE),
       ($ARIANA, 'submission.reviewed', 'T14 Pa adrese', NULL, NULL, NOW() - INTERVAL 3 MINUTE);
     INSERT INTO notifications (user_id, type, title, url, read_at, created_at) VALUES
       ($ARIANA, 'grade.created', 'T14 E lexuar', '/nxenesi/notat', NOW(), TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '14:10:00'));"
N_OPEN=$(SQL "SELECT id FROM notifications WHERE title='T14 Detyre e re'")
N_EXT=$(SQL "SELECT id FROM notifications WHERE title='T14 Jashte faqes'")
N_SLASH=$(SQL "SELECT id FROM notifications WHERE title='T14 Dy vija'")
N_NONE=$(SQL "SELECT id FROM notifications WHERE title='T14 Pa adrese'")
N_READ=$(SQL "SELECT id FROM notifications WHERE title='T14 E lexuar'")
UNREAD=$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id=$ARIANA AND read_at IS NULL")

check "the list"                                             "200" "$(code $S /lajmerimet)"
contains "…how many are unread"                              "$T/body" "Keni $UNREAD lajmërime të palexuara."
contains "…the bell says it"                                 "$T/body" "aria-label=\"Lajmërimet ($UNREAD të palexuara)\""
contains "…the bell is the current page"                     "$T/body" 'href="/lms-system/lajmerimet" aria-current="page"'
contains "…what each one is"                                 "$T/body" "Detyrë e re"
contains "…an unread one is marked"                          "$T/body" "notice notice--unread"
contains "…its text, escaped"                                "$T/body" "T14 afati &lt;b&gt;neser&lt;/b&gt;"
contains "…when: yesterday's"                                "$T/body" "Dje, 14:10"
contains "…when: today's"                                    "$T/body" "Sot, "
check "…newest first"                                        "yes" "$(before 'T14 Detyre e re' 'T14 E lexuar')"
contains "…all can be marked as read"                        "$T/body" "Shëno të gjitha si të lexuara"
check "the bell on every portal page"                        "200" "$(code $S /nxenesi/detyrat)"
contains "…with the count"                                   "$T/body" "aria-label=\"Lajmërimet ($UNREAD të palexuara)\""
contains "…and the badge"                                    "$T/body" 'class="count-badge"'
check "opening one → where it leads"                         "302 /nxenesi/detyrat" "$(post $S /lajmerimet/$N_OPEN /lajmerimet)"
check "…now read"                                            "1" "$(SQL "SELECT read_at IS NOT NULL FROM notifications WHERE id=$N_OPEN")"
check "…the bell counts one less"                            "$((UNREAD - 1))" "$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id=$ARIANA AND read_at IS NULL")"
check "an address on another site → the list instead"        "302 /lajmerimet" "$(post $S /lajmerimet/$N_EXT /lajmerimet)"
check "…read all the same"                                   "1" "$(SQL "SELECT read_at IS NOT NULL FROM notifications WHERE id=$N_EXT")"
check "\"//\" (another site too) → the list"                 "302 /lajmerimet" "$(post $S /lajmerimet/$N_SLASH /lajmerimet)"
check "no address → the list"                                "302 /lajmerimet" "$(post $S /lajmerimet/$N_NONE /lajmerimet)"
check "opening a read one again → fine"                      "302 /nxenesi/notat" "$(post $S /lajmerimet/$N_READ /lajmerimet)"
SQL "UPDATE notifications SET read_at = NULL WHERE id IN ($N_OPEN, $N_EXT)"
check "another student opens Ariana's → 404"                 "404 " "$(post $S2 /lajmerimet/$N_OPEN /lajmerimet)"
check "…the teacher too → 404"                               "404 " "$(post $M /lajmerimet/$N_OPEN /lajmerimet)"
check "…still unread"                                        "0" "$(SQL "SELECT read_at IS NOT NULL FROM notifications WHERE id=$N_OPEN")"
check "one that does not exist → 404"                        "404 " "$(post $S /lajmerimet/99999999 /lajmerimet)"
check "GET on opening one → 405"                             "405" "$(code $S /lajmerimet/$N_OPEN)"
check "…changes nothing"                                     "0" "$(SQL "SELECT read_at IS NOT NULL FROM notifications WHERE id=$N_OPEN")"
check "without the form's token → 403"                       "403" "$(curl -s -o /dev/null -w "%{http_code}" -b $S -c $S -X POST "$B/lajmerimet/lexuar")"
check "…nothing marked"                                      "2" "$(SQL "SELECT COUNT(*) FROM notifications WHERE id IN ($N_OPEN, $N_EXT) AND read_at IS NULL")"
UNREAD=$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id=$ARIANA AND read_at IS NULL")
check "marking all as read"                                  "302 /lajmerimet" "$(post $S /lajmerimet/lexuar /lajmerimet)"
check "…none unread"                                         "0" "$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id=$ARIANA AND read_at IS NULL")"
code $S /lajmerimet >/dev/null
contains "…says how many"                                    "$T/body" "$UNREAD lajmërime u shënuan si të lexuara."
contains "…nothing unread now"                               "$T/body" "Nuk keni lajmërime të palexuara."
contains "…the bell without a count"                         "$T/body" 'aria-label="Lajmërimet"'
lacks "…and without the badge"                               "$T/body" 'class="count-badge"'
lacks "…nothing left to mark"                                "$T/body" "Shëno të gjitha si të lexuara"
check "…another student's are untouched"                     "$(SQL "SELECT COUNT(*) FROM t14_saved_notifications WHERE user_id<>$ARIANA AND read_at IS NULL")" \
                                                             "$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id<>$ARIANA AND read_at IS NULL")"
post $S /lajmerimet/lexuar /lajmerimet >/dev/null; code $S /lajmerimet >/dev/null
contains "marking again → nothing to mark"                   "$T/body" "Nuk kishit lajmërime të palexuara."
SQL "INSERT INTO notifications (user_id, type, title, url) VALUES ($ARIANA, 'grade.created', 'T14 Nje e vetme', '/nxenesi/notat')"
code $S /lajmerimet >/dev/null
contains "one unread → said in the singular"                 "$T/body" "Keni 1 lajmërim të palexuar."
contains "…on the bell too"                                  "$T/body" 'aria-label="Lajmërimet (1 i palexuar)"'
post $S /lajmerimet/lexuar /lajmerimet >/dev/null; code $S /lajmerimet >/dev/null
contains "…and when marked"                                  "$T/body" "1 lajmërim u shënua si i lexuar."
# Pages of 20: 23 for the test student
SQL "DELETE FROM notifications WHERE user_id=$TESTER;
     INSERT INTO notifications (user_id, type, title, url, created_at)
     SELECT $TESTER, 'assignment.published', CONCAT('T14 Lajmerimi ', seq), '/nxenesi/detyrat', NOW() - INTERVAL seq MINUTE FROM seq_1_to_23;"
check "23 notifications → the first page"                    "200" "$(code $P /lajmerimet)"
check "…holds 20"                                            "20" "$(grep -c '<button class="notice' $T/body)"
contains "…the newest first"                                 "$T/body" "T14 Lajmerimi 1<"
contains "…the badge stops at 9+"                            "$T/body" '9+</span>'
check "…the second page holds 3"                             "3" "$(code $P '/lajmerimet?faqja=2' >/dev/null; grep -c '<button class="notice' $T/body)"
contains "…the oldest"                                       "$T/body" "T14 Lajmerimi 23<"
check "an odd page number (?faqja[]=) → 200"                 "200" "$(code $P '/lajmerimet?faqja%5B%5D=2')"
SQL "DELETE FROM notifications WHERE user_id=$ADMIN"
check "none at all → an empty page"                          "200" "$(code $A /lajmerimet)"
contains "…that says so"                                     "$T/body" "Nuk keni lajmërime."
check "signed out → sign in first"                           "302 /hyr" "$(go "$T/nobody" /lajmerimet)"

echo "== W7·1 The administrator writes an announcement =="
add() { post $A /admin/njoftimet/shto /admin/njoftimet/shto "$@"; }
check "the list"                                             "200" "$(code $A /admin/njoftimet)"
check "the form"                                             "200" "$(code $A /admin/njoftimet/shto)"
contains "…for everyone"                                     "$T/body" 'name="audience" value="everyone" checked'
contains "…the students"                                     "$T/body" 'name="audience" value="students"'
contains "…the teachers"                                     "$T/body" 'name="audience" value="teachers"'
contains "…or one class"                                     "$T/body" 'name="audience" value="class"'
contains "…the class only for a class"                       "$T/body" 'data-shown-for="audience" data-shown-value="class"'
contains "…the classes of this year"                         "$T/body" "<option value=\"$XII1\">XII-1</option>"
check "nothing filled in → 422"                              "422 " "$(add --data-urlencode "title=" --data-urlencode "body=" --data-urlencode "audience=everyone")"
contains "…the title"                                        "$T/body" "Shkruani titullin e njoftimit."
contains "…the text"                                         "$T/body" "Shkruani tekstin e njoftimit."
check "for nobody known → 422"                               "422 " "$(add --data-urlencode "title=T14 Kujt" --data-urlencode "body=Tekst" --data-urlencode "audience=parents")"
contains "…named"                                            "$T/body" "Zgjidhni për kë është njoftimi."
check "for a class, without one → 422"                       "422 " "$(add --data-urlencode "title=T14 Pa klase" --data-urlencode "body=Tekst" --data-urlencode "audience=class")"
contains "…named"                                            "$T/body" "Zgjidhni klasën nga lista."
contains "…what was typed is kept"                           "$T/body" 'value="T14 Pa klase"'
check "…a class that does not exist → 422"                   "422 " "$(add --data-urlencode "title=T14 Pa klase" --data-urlencode "body=Tekst" --data-urlencode "audience=class" --data-urlencode "class_id=99999999")"
check "a last day that has passed → 422"                     "422 " "$(add --data-urlencode "title=T14 Dje" --data-urlencode "body=Tekst" --data-urlencode "audience=everyone" --data-urlencode "expires_on=$YESTERDAY")"
contains "…named"                                            "$T/body" "Data nuk mund të jetë në të kaluarën."
check "a day that does not exist → 422"                      "422 " "$(add --data-urlencode "title=T14 Shkurt" --data-urlencode "body=Tekst" --data-urlencode "audience=everyone" --data-urlencode "expires_on=31.02.2027")"
contains "…named"                                            "$T/body" "Shkruani datën si dd.mm.vvvv"
check "a title of 201 characters → 422"                      "422 " "$(add --data-urlencode "title=T14 $(printf 'x%.0s' $(seq 1 197))" --data-urlencode "body=Tekst" --data-urlencode "audience=everyone")"
contains "…named"                                            "$T/body" "Titulli mund të ketë deri në 200 karaktere."
check "a text of 5001 characters → 422"                      "422 " "$(add --data-urlencode "title=T14 Gjate" --data-urlencode "body=$(printf 'y%.0s' $(seq 1 5001))" --data-urlencode "audience=everyone")"
contains "…named"                                            "$T/body" "Teksti mund të ketë deri në"
check "a list where text belongs (title[]) → 422"            "422 " "$(add --data-urlencode "title[]=T14 Liste" --data-urlencode "body=Tekst" --data-urlencode "audience=everyone")"
check "…nothing was saved"                                   "0" "$(SQL "SELECT COUNT(*) FROM announcements WHERE title LIKE 'T14 %'")"

printf 'Mbledhja e prindërve është të enjten.\n\nOrari: https://example.com/orari.\n<script>alert(1)</script>' > "$T/text"
TEXT=$(cygpath -w "$T/text" 2>/dev/null || echo "$T/text")   # curl may be a Windows program: give it a path it can open
check "for everyone, pinned"                                 "302 /admin/njoftimet" "$(add --data-urlencode "title=T14 Per te gjithe" --data-urlencode "body@$TEXT" \
                                                              --data-urlencode "audience=everyone" --data-urlencode "class_id=$XII1" --data-urlencode "is_pinned=1")"
A1=$(id_of 'T14 Per te gjithe')
code $A /admin/njoftimet >/dev/null
contains "…said so"                                          "$T/body" "Njoftimi u publikua për të gjithë."
check "…saved: for everyone, no class, pinned"               "everyone - 1" "$(SQL "SELECT CONCAT(audience, ' ', IFNULL(class_id, '-'), ' ', is_pinned) FROM announcements WHERE id=$A1")"
check "…by the administrator, published now"                 "$ADMIN 1" "$(SQL "SELECT CONCAT(author_id, ' ', ABS(TIMESTAMPDIFF(SECOND, published_at, NOW())) < 120) FROM announcements WHERE id=$A1")"
check "…shown until it is deleted"                           "NULL" "$(SQL "SELECT IFNULL(expires_at, 'NULL') FROM announcements WHERE id=$A1")"
check "…the text as typed"                                   "1" "$(SQL "SELECT body LIKE '%<script>alert(1)</script>' FROM announcements WHERE id=$A1")"
check "…in the activity log"                                 "$ADMIN announcement.created" "$(logged $A1)"
check "…with for whom"                                       "1" "$(SQL "SELECT description LIKE 'Publikoi njoftimin %T14 Per te gjithe%' FROM activity_log WHERE subject_type='announcement' AND subject_id=$A1")"
check "for the students, shown 3 days"                       "302 /admin/njoftimet" "$(add --data-urlencode "title=T14 Per nxenesit" --data-urlencode "body=Per nxenesit." --data-urlencode "audience=students" --data-urlencode "expires_on=$IN3")"
A2=$(id_of 'T14 Per nxenesit')
check "…to the end of that day"                              "$IN3 23:59:59" "$(SQL "SELECT expires_at FROM announcements WHERE id=$A2")"
code $A /admin/njoftimet >/dev/null
contains "…said so"                                          "$T/body" "Njoftimi u publikua për nxënësit."
check "for the teachers"                                     "302 /admin/njoftimet" "$(add --data-urlencode "title=T14 Per mesimdhenesit" --data-urlencode "body=Per mesimdhenesit." --data-urlencode "audience=teachers")"
A3=$(id_of 'T14 Per mesimdhenesit')
check "for XII-1, the day written as 15.12.2026"            "302 /admin/njoftimet" "$(add --data-urlencode "title=T14 Per XII-1" --data-urlencode "body=Per klasen." --data-urlencode "audience=class" --data-urlencode "class_id=$XII1" --data-urlencode "expires_on=$IN10_DOTS")"
A4=$(id_of 'T14 Per XII-1')
check "…saved for the class, to the end of the day"          "class $XII1 $IN10 23:59:59" "$(SQL "SELECT CONCAT(audience, ' ', class_id, ' ', expires_at) FROM announcements WHERE id=$A4")"
code $A /admin/njoftimet >/dev/null
contains "…said so"                                          "$T/body" "Njoftimi u publikua për klasën XII-1."
check "for a class the test teacher does not teach"          "302 /admin/njoftimet" "$(add --data-urlencode "title=T14 Per klase tjeter" --data-urlencode "body=Per nje klase tjeter." --data-urlencode "audience=class" --data-urlencode "class_id=$FOREIGN")"
A5=$(id_of 'T14 Per klase tjeter')
check "a title of exactly 200 characters is fine"            "302 /admin/njoftimet" "$(add --data-urlencode "title=T14 $(printf 'z%.0s' $(seq 1 196))" --data-urlencode "body=Tekst" --data-urlencode "audience=teachers")"
check "…six saved, each logged"                              "6 6" "$(SQL "SELECT CONCAT(COUNT(*), ' ', (SELECT COUNT(*) FROM activity_log WHERE id > $LOG_START AND action='announcement.created')) FROM announcements WHERE title LIKE 'T14 %'")"

echo "== W7·2 The administrator's list =="
check "the list"                                             "200" "$(code $A /admin/njoftimet)"
contains "…each announcement"                                "$T/body" "T14 Per mesimdhenesit"
contains "…for whom"                                         "$T/body" "Për klasën XII-1"
contains "…who wrote it"                                     "$T/body" "Administrator"
contains "…the pinned one marked"                            "$T/body" "I fiksuar"
contains "…when it stops showing"                            "$T/body" "Shfaqet deri më"
contains "…a way to change it"                               "$T/body" "/admin/njoftimet/$A1/ndrysho"
check "for the students only (?per=nxenesit)"                "200" "$(code $A '/admin/njoftimet?per=nxenesit')"
contains "…theirs"                                           "$T/body" "T14 Per nxenesit"
lacks "…not everyone's"                                      "$T/body" "T14 Per te gjithe"
check "one class (?klasa=)"                                  "200" "$(code $A "/admin/njoftimet?klasa=$XII1")"
contains "…its announcement"                                 "$T/body" "T14 Per XII-1"
lacks "…no other"                                            "$T/body" "T14 Per klase tjeter"
check "by a word (?q=mesimdhenes)"                           "200" "$(code $A '/admin/njoftimet?q=mesimdhenes')"
contains "…found"                                            "$T/body" "T14 Per mesimdhenesit"
lacks "…only that"                                           "$T/body" "T14 Per nxenesit"
check "the ones still showing (?gjendja=aktive)"             "200" "$(code $A '/admin/njoftimet?gjendja=aktive')"
contains "…include it"                                       "$T/body" "T14 Per nxenesit"
check "the expired ones (?gjendja=skaduara)"                 "200" "$(code $A '/admin/njoftimet?gjendja=skaduara')"
lacks "…none of these yet"                                   "$T/body" "T14 Per"
check "nothing found → said so"                              "200" "$(code $A '/admin/njoftimet?q=T14zzzz')"
contains "…plainly"                                          "$T/body" "Asnjë njoftim nuk përputhet me kërkimin."
check "odd addresses (?per[]=&klasa[]=&gjendja[]=&q[]=) → 200" "200" "$(code $A '/admin/njoftimet?per%5B%5D=x&klasa%5B%5D=1&gjendja%5B%5D=y&q%5B%5D=z&faqja%5B%5D=2')"
check "an unknown filter value → all of them"                "200" "$(code $A '/admin/njoftimet?per=prinderit&gjendja=sot&klasa=abc')"
contains "…all"                                              "$T/body" "T14 Per te gjithe"

echo "== W7·3 Who reads which =="
check "a student of XII-1 (Ariana)"                          "200" "$(code $S /nxenesi/njoftimet)"
contains "…for everyone"                                     "$T/body" "T14 Per te gjithe"
contains "…for the students"                                 "$T/body" "T14 Per nxenesit"
contains "…for her class"                                    "$T/body" "T14 Per XII-1"
lacks "…not for the teachers"                                "$T/body" "T14 Per mesimdhenesit"
lacks "…not for another class"                               "$T/body" "T14 Per klase tjeter"
check "…the pinned one first"                                "T14 Per te gjithe" "$(first_title)"
check "…then the newest"                                     "yes" "$(before 'T14 Per XII-1' 'T14 Per nxenesit')"
contains "…for whom it is"                                   "$T/body" "Për klasën XII-1"
contains "…who wrote it"                                     "$T/body" "Administrata e shkollës"
contains "…the text in paragraphs"                           "$T/body" "<p>Mbledhja e prindërve është të enjten.</p>"
contains "…an address becomes a link"                        "$T/body" 'href="https://example.com/orari" rel="noopener noreferrer nofollow"'
contains "…markup is only text"                              "$T/body" "&lt;script&gt;alert(1)&lt;/script&gt;"
lacks "…never run"                                           "$T/body" "<script>alert(1)"
check "a student of XI-5 (Era)"                              "200" "$(code $E /nxenesi/njoftimet)"
contains "…for everyone"                                     "$T/body" "T14 Per te gjithe"
lacks "…not XII-1's"                                         "$T/body" "T14 Per XII-1"
check "the teacher of XII-1"                                 "200" "$(code $M /mesimdhenesi/njoftimet)"
contains "…for everyone"                                     "$T/body" "T14 Per te gjithe"
contains "…for the teachers"                                 "$T/body" "T14 Per mesimdhenesit"
contains "…for a class they teach"                           "$T/body" "T14 Per XII-1"
lacks "…not for the students"                                "$T/body" "T14 Per nxenesit"
lacks "…not for a class they do not teach"                   "$T/body" "T14 Per klase tjeter"
lacks "…no way to change the administrator's"                "$T/body" "/mesimdhenesi/njoftimet/$A4/ndrysho"
check "the administrator pins an older one"                  "302 /admin/njoftimet" "$(post $A /admin/njoftimet/$A2/ndrysho /admin/njoftimet/$A2/ndrysho --data-urlencode "title=T14 Per nxenesit" \
                                                              --data-urlencode "body=Per nxenesit." --data-urlencode "audience=students" --data-urlencode "expires_on=$IN3" --data-urlencode "is_pinned=1")"
code $S /nxenesi/njoftimet >/dev/null
check "…it moves above the newer ones"                       "yes" "$(before 'T14 Per nxenesit' 'T14 Per XII-1')"
contains "…marked"                                           "$T/body" "I fiksuar"

echo "== W7·4 Shown until the end of its last day =="
check "on its last evening"                                  "200" "$(code $S "/nxenesi/njoftimet?tani=$LAST_EVENING")"
contains "…still there"                                      "$T/body" "T14 Per nxenesit"
check "the morning after"                                    "200" "$(code $S "/nxenesi/njoftimet?tani=$AFTER")"
lacks "…gone"                                                "$T/body" "T14 Per nxenesit"
contains "…the others stay"                                  "$T/body" "T14 Per te gjithe"
check "the administrator still finds it (?gjendja=skaduara)" "200" "$(code $A "/admin/njoftimet?gjendja=skaduara&tani=$AFTER")"
contains "…among the expired"                                "$T/body" "T14 Per nxenesit"
contains "…marked"                                           "$T/body" "Ka skaduar"
contains "…and until when it showed"                         "$T/body" "U shfaq deri më"
check "…its page says so"                                    "200" "$(code $A "/admin/njoftimet/$A2/ndrysho?tani=$AFTER")"
contains "…with how to show it again"                        "$T/body" "Zgjidhni një ditë tjetër, ose lëreni bosh"
check "kept as it was when changing the text → fine"         "302 /admin/njoftimet" "$(post $A "/admin/njoftimet/$A2/ndrysho?tani=$AFTER" /admin/njoftimet/$A2/ndrysho --data-urlencode "title=T14 Per nxenesit" \
                                                              --data-urlencode "body=Per nxenesit, pak ndryshe." --data-urlencode "audience=students" --data-urlencode "expires_on=$IN3" --data-urlencode "is_pinned=1")"
check "…another day already gone → 422"                      "422 " "$(post $A "/admin/njoftimet/$A2/ndrysho?tani=$AFTER" /admin/njoftimet/$A2/ndrysho --data-urlencode "title=T14 Per nxenesit" \
                                                              --data-urlencode "body=Per nxenesit." --data-urlencode "audience=students" --data-urlencode "expires_on=$IN2" --data-urlencode "is_pinned=1")"
check "before it was written"                                "200" "$(code $S "/nxenesi/njoftimet?tani=$EARLIER")"
lacks "…not there yet"                                       "$T/body" "T14 Per te gjithe"

echo "== W7·5 The administrator changes and deletes =="
check "an announcement's page"                               "200" "$(code $A /admin/njoftimet/$A1/ndrysho)"
contains "…as saved"                                         "$T/body" 'value="T14 Per te gjithe"'
contains "…when and by whom"                                 "$T/body" "Publikuar</h2>"
contains "…a way to delete it"                               "$T/body" "/admin/njoftimet/$A1/fshij"
LOGS=$(log_count)
check "saved unchanged"                                      "302 /admin/njoftimet" "$(post $A /admin/njoftimet/$A1/ndrysho /admin/njoftimet/$A1/ndrysho --data-urlencode "title=T14 Per te gjithe" \
                                                              --data-urlencode "body@$TEXT" --data-urlencode "audience=everyone" --data-urlencode "is_pinned=1")"
code $A /admin/njoftimet >/dev/null
contains "…said so"                                          "$T/body" "Nuk kishte asgjë për të ndryshuar."
check "…nothing logged"                                      "$LOGS" "$(log_count)"
PUBLISHED=$(SQL "SELECT published_at FROM announcements WHERE id=$A1")
check "changed: a new title, no longer pinned"               "302 /admin/njoftimet" "$(post $A /admin/njoftimet/$A1/ndrysho /admin/njoftimet/$A1/ndrysho --data-urlencode "title=T14 Per te gjithe, ndryshuar" \
                                                              --data-urlencode "body@$TEXT" --data-urlencode "audience=everyone")"
code $A /admin/njoftimet >/dev/null
contains "…said so"                                          "$T/body" "Ndryshimet u ruajtën."
check "…saved"                                               "T14 Per te gjithe, ndryshuar 0" "$(SQL "SELECT CONCAT(title, ' ', is_pinned) FROM announcements WHERE id=$A1")"
check "…still published when it was"                         "$PUBLISHED" "$(SQL "SELECT published_at FROM announcements WHERE id=$A1")"
check "…logged"                                              "$ADMIN announcement.updated" "$(logged $A1)"
check "a class for the teachers' one → it becomes XII-1's"   "302 /admin/njoftimet" "$(post $A /admin/njoftimet/$A3/ndrysho /admin/njoftimet/$A3/ndrysho --data-urlencode "title=T14 Per mesimdhenesit" \
                                                              --data-urlencode "body=Per mesimdhenesit." --data-urlencode "audience=class" --data-urlencode "class_id=$XII1")"
check "…saved"                                               "class $XII1" "$(SQL "SELECT CONCAT(audience, ' ', class_id) FROM announcements WHERE id=$A3")"
check "…and back for everyone: the class is dropped"         "302 /admin/njoftimet" "$(post $A /admin/njoftimet/$A3/ndrysho /admin/njoftimet/$A3/ndrysho --data-urlencode "title=T14 Per mesimdhenesit" \
                                                              --data-urlencode "body=Per mesimdhenesit." --data-urlencode "audience=teachers" --data-urlencode "class_id=$XII1")"
check "…saved"                                               "teachers -" "$(SQL "SELECT CONCAT(audience, ' ', IFNULL(class_id, '-')) FROM announcements WHERE id=$A3")"
check "a wrong change → 422, nothing saved"                  "422 " "$(post $A /admin/njoftimet/$A3/ndrysho /admin/njoftimet/$A3/ndrysho --data-urlencode "title=" --data-urlencode "body=Per mesimdhenesit." --data-urlencode "audience=teachers")"
check "…the title as it was"                                 "T14 Per mesimdhenesit" "$(SQL "SELECT title FROM announcements WHERE id=$A3")"
check "deleting one"                                         "302 /admin/njoftimet" "$(post $A /admin/njoftimet/$A3/fshij /admin/njoftimet/$A3/ndrysho)"
code $A /admin/njoftimet >/dev/null
contains "…said so"                                          "$T/body" "Njoftimi “T14 Per mesimdhenesit” u fshi."
check "…gone"                                                "0" "$(SQL "SELECT COUNT(*) FROM announcements WHERE id=$A3")"
check "…logged"                                              "$ADMIN announcement.deleted" "$(logged $A3)"
code $M /mesimdhenesi/njoftimet >/dev/null
lacks "…the teachers no longer see it"                       "$T/body" "T14 Per mesimdhenesit"
check "one that does not exist → 404"                        "404" "$(code $A /admin/njoftimet/99999999/ndrysho)"
check "…deleting it → 404"                                   "404 " "$(post $A /admin/njoftimet/99999999/fshij /admin/njoftimet)"
check "GET on deleting → 405"                                "405" "$(code $A /admin/njoftimet/$A1/fshij)"
check "…still there"                                         "1" "$(SQL "SELECT COUNT(*) FROM announcements WHERE id=$A1")"
check "without the form's token → 403"                       "403" "$(curl -s -o /dev/null -w "%{http_code}" -b $A -c $A --data-urlencode "title=T14 Pa token" --data-urlencode "body=X" --data-urlencode "audience=everyone" "$B/admin/njoftimet/shto")"
check "…nothing saved"                                       "0" "$(SQL "SELECT COUNT(*) FROM announcements WHERE title='T14 Pa token'")"

echo "== W7·6 A teacher writes to their classes =="
write() { post $M /mesimdhenesi/njoftimet/krijo /mesimdhenesi/njoftimet/krijo "$@"; }
check "the form"                                             "200" "$(code $M /mesimdhenesi/njoftimet/krijo)"
contains "…for a class"                                      "$T/body" 'type="hidden" name="audience" value="class"'
lacks "…nobody else"                                         "$T/body" 'value="everyone"'
contains "…their classes"                                    "$T/body" "<option value=\"$XII1\">XII-1</option>"
contains "…XI-5 too"                                         "$T/body" "<option value=\"$XI5\">XI-5</option>"
lacks "…not a class they do not teach"                       "$T/body" "<option value=\"$FOREIGN\">"
check "from a class's page (?klasa=)"                        "200" "$(code $M "/mesimdhenesi/njoftimet/krijo?klasa=$XII1")"
contains "…the class chosen"                                 "$T/body" "value=\"$XII1\" selected"
CS=$(SQL "SELECT id FROM class_subjects WHERE class_id=$XII1 AND teacher_id=$TEACHER")
check "the class's page leads there"                         "200" "$(code $M /mesimdhenesi/klasat/$CS)"
contains "…with its class"                                   "$T/body" "/mesimdhenesi/njoftimet/krijo?klasa=$XII1"
check "without a class → 422"                                "422 " "$(write --data-urlencode "title=T14 Mesuesi pa klase" --data-urlencode "body=Tekst")"
contains "…named"                                            "$T/body" "Zgjidhni klasën nga lista."
check "a class they do not teach → 422"                      "422 " "$(write --data-urlencode "title=T14 Mesuesi klase tjeter" --data-urlencode "body=Tekst" --data-urlencode "class_id=$FOREIGN")"
contains "…named"                                            "$T/body" "Zgjidhni klasën nga lista."
check "…nothing saved"                                       "0" "$(SQL "SELECT COUNT(*) FROM announcements WHERE title LIKE 'T14 Mesuesi%'")"
check "for XII-1, sent as \"for everyone\""                  "302 /mesimdhenesi/njoftimet?lista=tuajat" "$(write --data-urlencode "title=T14 Mesuesi per XII-1" --data-urlencode "body=Testi shtyhet." \
                                                              --data-urlencode "audience=everyone" --data-urlencode "class_id=$XII1")"
T1=$(id_of 'T14 Mesuesi per XII-1')
check "…saved for the class, by the teacher"                 "class $XII1 $TEACHER" "$(SQL "SELECT CONCAT(audience, ' ', class_id, ' ', author_id) FROM announcements WHERE id=$T1")"
check "…logged"                                              "$TEACHER announcement.created" "$(logged $T1)"
check "their own list"                                       "200" "$(code $M '/mesimdhenesi/njoftimet?lista=tuajat')"
contains "…said so"                                          "$T/body" "Njoftimi u publikua për klasën XII-1. Nxënësit e klasës e shohin te Njoftimet."
contains "…holds it"                                         "$T/body" "T14 Mesuesi per XII-1"
contains "…how many they wrote"                              "$T/body" "Të shkruara nga ju<span class=\"meta num\"> · $(SQL "SELECT COUNT(*) FROM announcements WHERE author_id=$TEACHER")</span>"
lacks "…not the administrator's"                             "$T/body" "T14 Per XII-1<"
check "…for them: theirs can be changed from there"          "200" "$(code $M /mesimdhenesi/njoftimet)"
contains "…a link to change it"                              "$T/body" "/mesimdhenesi/njoftimet/$T1/ndrysho"
check "Ariana (XII-1) reads it"                              "200" "$(code $S /nxenesi/njoftimet)"
contains "…there"                                            "$T/body" "T14 Mesuesi per XII-1"
check "…signed by the teacher, not the school"               "1 0" "$(article $T1 | grep -c 'announcement__author') $(article $T1 | grep -c 'Administrata e shkollës')"
code $E /nxenesi/njoftimet >/dev/null
lacks "Era (XI-5) does not"                                  "$T/body" "T14 Mesuesi per XII-1"
check "the teacher changes it: pinned, 3 days"               "302 /mesimdhenesi/njoftimet?lista=tuajat" "$(post $M /mesimdhenesi/njoftimet/$T1/ndrysho /mesimdhenesi/njoftimet/$T1/ndrysho \
                                                              --data-urlencode "title=T14 Mesuesi per XII-1" --data-urlencode "body=Testi shtyhet per te henen." --data-urlencode "class_id=$XII1" \
                                                              --data-urlencode "expires_on=$IN3" --data-urlencode "is_pinned=1")"
check "…saved"                                               "1 $IN3 23:59:59" "$(SQL "SELECT CONCAT(is_pinned, ' ', expires_at) FROM announcements WHERE id=$T1")"
check "…logged"                                              "$TEACHER announcement.updated" "$(logged $T1)"
check "…moved to a class they do not teach → 422"            "422 " "$(post $M /mesimdhenesi/njoftimet/$T1/ndrysho /mesimdhenesi/njoftimet/$T1/ndrysho \
                                                              --data-urlencode "title=T14 Mesuesi per XII-1" --data-urlencode "body=X" --data-urlencode "class_id=$FOREIGN")"
check "…still XII-1's"                                       "$XII1" "$(SQL "SELECT class_id FROM announcements WHERE id=$T1")"
check "after its last day, still in their own list"          "200" "$(code $M "/mesimdhenesi/njoftimet?lista=tuajat&tani=$AFTER")"
contains "…marked as expired"                                "$T/body" "Ka skaduar"
# One of theirs for a class they no longer teach (written when they did)
SQL "INSERT INTO announcements (author_id, title, body, audience, class_id, published_at) VALUES ($TEACHER, 'T14 Mesuesi klase e dikurshme', 'Tekst', 'class', $FOREIGN, NOW());
     INSERT INTO announcements (author_id, title, body, audience, class_id, published_at) VALUES ($OTHER, 'T14 Mesues tjeter', 'Tekst', 'class', $XII1, NOW());"
T2=$(id_of 'T14 Mesuesi klase e dikurshme')
T3=$(id_of 'T14 Mesues tjeter')
check "theirs for a class they no longer teach"              "200" "$(code $M /mesimdhenesi/njoftimet/$T2/ndrysho)"
contains "…its class still offered"                          "$T/body" "value=\"$FOREIGN\" selected"
check "…can keep it"                                         "302 /mesimdhenesi/njoftimet?lista=tuajat" "$(post $M /mesimdhenesi/njoftimet/$T2/ndrysho /mesimdhenesi/njoftimet/$T2/ndrysho \
                                                              --data-urlencode "title=T14 Mesuesi klase e dikurshme" --data-urlencode "body=Tekst i ri" --data-urlencode "class_id=$FOREIGN")"
check "…but not move to another such class → 422"            "422 " "$(post $M /mesimdhenesi/njoftimet/$T2/ndrysho /mesimdhenesi/njoftimet/$T2/ndrysho \
                                                              --data-urlencode "title=T14 Mesuesi klase e dikurshme" --data-urlencode "body=Tekst i ri" --data-urlencode "class_id=$FOREIGN2")"
check "another teacher's, in their own class → 404"          "404" "$(code $M /mesimdhenesi/njoftimet/$T3/ndrysho)"
check "…changing it → 404"                                   "404 " "$(post $M /mesimdhenesi/njoftimet/$T3/ndrysho /mesimdhenesi/njoftimet --data-urlencode "title=T14 Imja" --data-urlencode "body=X" --data-urlencode "class_id=$XII1")"
check "…deleting it → 404"                                   "404 " "$(post $M /mesimdhenesi/njoftimet/$T3/fshij /mesimdhenesi/njoftimet)"
check "the administrator's → 404"                            "404" "$(code $M /mesimdhenesi/njoftimet/$A4/ndrysho)"
check "…deleting it → 404"                                   "404 " "$(post $M /mesimdhenesi/njoftimet/$A4/fshij /mesimdhenesi/njoftimet)"
check "…both untouched"                                      "2" "$(SQL "SELECT COUNT(*) FROM announcements WHERE (id=$T3 AND title='T14 Mesues tjeter') OR (id=$A4 AND title='T14 Per XII-1')")"
check "the administrator changes the teacher's"              "302 /admin/njoftimet" "$(post $A /admin/njoftimet/$T1/ndrysho /admin/njoftimet/$T1/ndrysho --data-urlencode "title=T14 Mesuesi per XII-1" \
                                                              --data-urlencode "body=Testi shtyhet per te henen." --data-urlencode "audience=class" --data-urlencode "class_id=$XII1" --data-urlencode "expires_on=$IN10")"
check "…logged as theirs"                                    "$ADMIN announcement.updated" "$(logged $T1)"
check "…still the teacher's"                                 "$TEACHER" "$(SQL "SELECT author_id FROM announcements WHERE id=$T1")"
check "the teacher deletes their own"                        "302 /mesimdhenesi/njoftimet?lista=tuajat" "$(post $M /mesimdhenesi/njoftimet/$T1/fshij /mesimdhenesi/njoftimet/$T1/ndrysho)"
check "…gone"                                                "0" "$(SQL "SELECT COUNT(*) FROM announcements WHERE id=$T1")"
check "…logged"                                              "$TEACHER announcement.deleted" "$(logged $T1)"
code $S /nxenesi/njoftimet >/dev/null
lacks "…Ariana no longer sees it"                            "$T/body" "T14 Mesuesi per XII-1"

echo "== Who may, odd addresses, GET =="
check "a student on the administrator's list → 403"          "403" "$(code $S /admin/njoftimet)"
check "…on the teacher's → 403"                              "403" "$(code $S /mesimdhenesi/njoftimet)"
check "…writing one → 403"                                   "403 " "$(post $S /mesimdhenesi/njoftimet/krijo /nxenesi/njoftimet --data-urlencode "title=T14 Nxenesi" --data-urlencode "body=X" --data-urlencode "class_id=$XII1")"
check "a teacher on the administrator's list → 403"          "403" "$(code $M /admin/njoftimet)"
check "…writing there → 403"                                 "403 " "$(post $M /admin/njoftimet/shto /mesimdhenesi/njoftimet --data-urlencode "title=T14 Mesuesi si admin" --data-urlencode "body=X" --data-urlencode "audience=everyone")"
check "…the student's page → 403"                            "403" "$(code $M /nxenesi/njoftimet)"
check "the administrator on the student's page → 403"        "403" "$(code $A /nxenesi/njoftimet)"
check "…on the teacher's → 403"                              "403" "$(code $A /mesimdhenesi/njoftimet)"
check "…nothing saved by them"                               "0" "$(SQL "SELECT COUNT(*) FROM announcements WHERE title IN ('T14 Nxenesi', 'T14 Mesuesi si admin')")"
check "signed out → sign in first"                           "302 /hyr" "$(go "$T/nobody" /nxenesi/njoftimet)"
check "odd addresses: ?faqja[]= for the student → 200"       "200" "$(code $S '/nxenesi/njoftimet?faqja%5B%5D=2')"
check "…?lista[]= for the teacher → 200"                     "200" "$(code $M '/mesimdhenesi/njoftimet?lista%5B%5D=tuajat')"
check "…?klasa[]= on the form → 200"                         "200" "$(code $M '/mesimdhenesi/njoftimet/krijo?klasa%5B%5D=1')"
check "nothing to read yet (long before any) → 200"          "200" "$(code $E '/nxenesi/njoftimet?tani=2020-01-01T10:00')"
contains "…said plainly"                                     "$T/body" "Nuk ka njoftime tani."

echo "== Restoring the demo data =="
restore
check "the T14 announcements are gone"                       "0" "$(SQL "SELECT COUNT(*) FROM announcements WHERE title LIKE 'T14 %'")"
check "notifications and announcements exactly as before"    "$DEMO" "$(snapshot)"
check "nothing of this test left in the activity log"        "0" "$(SQL "SELECT COUNT(*) FROM activity_log WHERE id > $LOG_START")"
check "no saved copies left"                                 "" "$(SQL "SHOW TABLES LIKE 't14_saved%'")"

rm -rf "$T"
echo
echo "Passed: $pass  Failed: $fail"
[ "$fail" -eq 0 ]
