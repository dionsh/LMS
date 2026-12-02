#!/usr/bin/env bash
# End-to-end test of the dashboards (T15). Each role's Paneli sums up pages
# that are tested elsewhere, so besides each module's own wording, links and
# empty states, the test proves that every module agrees with its full page:
# the homework still to do with Detyrat, the assessments ahead with
# Vlerësimet, the term's average with Notat, the announcements with
# Njoftimet, the drafts with the teacher's Detyrat, the accounts never signed
# into with Llogaritë.
#
# The moment is fixed with ?tani= (Wednesday 17 February 2027, 09:10, the
# second term), so the demo coursework of December lies in the past and the
# lists below hold exactly what this test puts there. Development database
# only; everything it adds or changes is put back.
#
#   bash tests/dashboards_test.sh
cd "$(dirname "$0")/.." || exit 1
B="${BASE_URL:-http://localhost/lms-system}"
PHP="${PHP_BIN:-/c/xampp_ick/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp_ick/mysql/bin/mysql.exe}"
SQL() { "$MYSQL" -u root --default-character-set=utf8mb4 -N "${DB_NAME:-kuvendi_lms}" -e "$1"; }
YEAR="(SELECT id FROM academic_years WHERE is_current = 1)"
NOW="2027-02-17T09:10"        # a Wednesday in the second term
LATER="2027-06-25T09:10"      # the last week of the year: every deadline and test is behind
EARLY="2026-09-01T08:00"      # the first day: nothing has been announced yet

# Everything the test adds is titled "T15 …" or belongs to a t15.* account;
# what it changes is saved first and put back, also after a run that was cut short.
restore() {
  SQL "DELETE g FROM grades g LEFT JOIN assignments a ON a.id = g.assignment_id LEFT JOIN assessments x ON x.id = g.assessment_id
        WHERE g.title LIKE 'T15 %' OR a.title LIKE 'T15 %' OR x.title LIKE 'T15 %';
       DELETE FROM assignments WHERE title LIKE 'T15 %';
       DELETE FROM assessments WHERE title LIKE 'T15 %';
       DELETE FROM announcements WHERE title LIKE 'T15 %';"
  if [ -n "$(SQL "SHOW TABLES LIKE 't15_saved_log'")" ]; then
    SQL "DELETE FROM term_grades WHERE term_id IN (SELECT term_id FROM t15_saved_terms);
         INSERT INTO term_grades SELECT * FROM t15_saved_term_grades;
         UPDATE class_subjects cs JOIN t15_saved_state s ON s.kind = 'teacher' AND s.row_id = cs.id SET cs.teacher_id = s.value;
         UPDATE classes c JOIN t15_saved_state s ON s.kind = 'homeroom' AND s.row_id = c.id SET c.homeroom_teacher_id = s.value;
         DELETE FROM activity_log WHERE id > (SELECT last_id FROM t15_saved_log);
         DROP TABLE t15_saved_term_grades, t15_saved_terms, t15_saved_state, t15_saved_log;"
  fi
  SQL "DELETE FROM submissions WHERE student_id IN (SELECT id FROM users WHERE username LIKE 't15.%');
       DELETE FROM users WHERE username LIKE 't15.%';"
  "$PHP" database/demo/test-accounts.php > /dev/null
}
restore
TERM1=$(SQL "SELECT id FROM terms WHERE academic_year_id=$YEAR AND sort_order=1")
TERM2=$(SQL "SELECT id FROM terms WHERE academic_year_id=$YEAR AND sort_order=2")
SQL "CREATE TABLE t15_saved_terms AS SELECT id AS term_id FROM terms WHERE id = $TERM2;
     CREATE TABLE t15_saved_term_grades AS SELECT * FROM term_grades WHERE term_id = $TERM2;
     CREATE TABLE t15_saved_state (kind VARCHAR(20) NOT NULL, row_id INT UNSIGNED NOT NULL, value INT UNSIGNED NULL);
     CREATE TABLE t15_saved_log AS SELECT IFNULL(MAX(id), 0) AS last_id FROM activity_log;"

T=$(mktemp -d); pass=0; fail=0
check()    { if [ "$2" = "$3" ]; then pass=$((pass+1)); printf "PASS  %-62s %s\n" "$1" "$3";
             else fail=$((fail+1)); printf "FAIL  %-62s got '%s' expected '%s'\n" "$1" "$3" "$2"; fi; }
contains() { if grep -q -- "$3" "$2"; then pass=$((pass+1)); printf "PASS  %-62s contains \"%s\"\n" "$1" "$3";
             else fail=$((fail+1)); printf "FAIL  %-62s missing \"%s\"\n" "$1" "$3"; fi; }
lacks()    { if ! grep -q -- "$3" "$2"; then pass=$((pass+1)); printf "PASS  %-62s no \"%s\"\n" "$1" "$3";
             else fail=$((fail+1)); printf "FAIL  %-62s unexpected \"%s\"\n" "$1" "$3"; fi; }
token()  { curl -s -b "$1" -c "$1" "$B$2" | grep -oE 'name="_token" value="[a-f0-9]+"' | head -1 | sed -E 's/.*value="([a-f0-9]+)"/\1/'; }
code()   { curl -s -o "$T/body" -w "%{http_code}" -b "$1" -c "$1" "$B$2"; }
login()  { local t; t=$(token "$1" /hyr); curl -s -o "$T/body" -w "%{http_code} %{redirect_url}" -b "$1" -c "$1" \
             --data-urlencode "_token=$t" --data-urlencode "login=$2" --data-urlencode "password=$3" "$B/hyr" | sed "s#$B##"; }
# One module of the page just fetched: from its <section> to the end of it
module() { sed -n "/id=\"$1\"/,/<\/section>/p" "$T/body" > "$T/mod"; }
# A part of a full page, for comparing a module with it
part()   { sed -n "/$1/,/$2/p" "$T/body" > "$T/$3"; }
# The titles of a list, in order, joined with |
titles() { grep -oE 'class="item__title"[^>]*>[^<]+' "$1" | sed 's/.*>//' | head -n "${2:-99}" | tr '\n' '|'; }
cards()  { grep -oE 'class="announcement__title"[^>]*>[^<]+' "$1" | sed 's/.*>//' | head -n "${2:-99}" | tr '\n' '|'; }
count()  { grep -oE 'card__count">[0-9]+<' "$T/mod" | grep -oE '[0-9]+'; }
before() { local a b; a=$(grep -n -- "$2" "$1" | head -1 | cut -d: -f1); b=$(grep -n -- "$3" "$1" | head -1 | cut -d: -f1)
           if [ -n "$a" ] && [ -n "$b" ] && [ "$a" -lt "$b" ]; then echo yes; else echo no; fi; }

ADMIN=$(SQL "SELECT id FROM users WHERE username='prove.admin'")
TEACHER=$(SQL "SELECT id FROM users WHERE username='prove.mesimdhenes'")
ARIANA=$(SQL "SELECT id FROM users WHERE username='ariana.gashi'")
BLEND=$(SQL "SELECT id FROM users WHERE username='blend.hoxha'")
ERA=$(SQL "SELECT id FROM users WHERE username='era.kelmendi'")
XII1=$(SQL "SELECT id FROM classes WHERE grade_level=12 AND section=1 AND academic_year_id=$YEAR")
XI5=$(SQL "SELECT id FROM classes WHERE grade_level=11 AND section=5 AND academic_year_id=$YEAR")
CS1=$(SQL "SELECT id FROM class_subjects WHERE class_id=$XII1 AND teacher_id=$TEACHER")
CS5=$(SQL "SELECT id FROM class_subjects WHERE class_id=$XI5 AND teacher_id=$TEACHER")
# A subject in a class without students, for a teacher who has nothing yet
EMPTY_CS=$(SQL "SELECT cs.id FROM class_subjects cs JOIN classes c ON c.id=cs.class_id WHERE c.academic_year_id=$YEAR
                AND NOT EXISTS (SELECT 1 FROM enrollments en WHERE en.class_id=c.id) ORDER BY c.grade_level DESC, c.section, cs.id LIMIT 1")
HOMEROOM_CLASS=$(SQL "SELECT id FROM classes WHERE academic_year_id=$YEAR AND homeroom_teacher_id IS NOT NULL ORDER BY grade_level DESC, section DESC LIMIT 1")
SQL "INSERT INTO t15_saved_state VALUES ('teacher', $EMPTY_CS, (SELECT teacher_id FROM class_subjects WHERE id=$EMPTY_CS)),
                                        ('homeroom', $HOMEROOM_CLASS, (SELECT homeroom_teacher_id FROM classes WHERE id=$HOMEROOM_CLASS));"

# Two accounts of the test's own: a student of XII-1 without any marks, and a titled teacher without classes
HASH=$("$PHP" -r 'echo password_hash("Prove-T15-2026", PASSWORD_DEFAULT);')
SQL "INSERT INTO users (role, username, first_name, last_name, password_hash, status, must_change_password) VALUES
       ('student', 't15.nxenes', 'Teuta', 'Nxenese', '$HASH', 'active', 0),
       ('teacher', 't15.mesimdhenes', 'Teuta', 'Prova', '$HASH', 'active', 0);
     INSERT INTO enrollments (student_id, class_id, academic_year_id) SELECT id, $XII1, $YEAR FROM users WHERE username='t15.nxenes';
     INSERT INTO teacher_profiles (user_id, title, show_on_website) SELECT id, 'Prof.', 0 FROM users WHERE username='t15.mesimdhenes';"

# Homework of XII-1 (Matematikë, the test teacher's), counted from Wednesday 09:10
SQL "INSERT INTO assignments (class_subject_id, grade_type_id, created_by, title, description, due_at, allow_late, status, published_at) VALUES
       ($CS1, 1, $TEACHER, 'T15 Detyra 1', 'T15', '2027-02-17 11:10:00', 1, 'published', '2027-02-15 08:00:00'),
       ($CS1, 1, $TEACHER, 'T15 Detyra 2', 'T15', '2027-02-18 09:10:00', 1, 'published', '2027-02-15 08:00:00'),
       ($CS1, 1, $TEACHER, 'T15 Detyra 3', 'T15', '2027-02-19 23:59:00', 1, 'published', '2027-02-15 08:00:00'),
       ($CS1, 1, $TEACHER, 'T15 Detyra 4', 'T15', '2027-02-20 23:59:00', 1, 'published', '2027-02-15 08:00:00'),
       ($CS1, 1, $TEACHER, 'T15 Detyra 5', 'T15', '2027-02-21 23:59:00', 1, 'published', '2027-02-15 08:00:00'),
       ($CS1, 1, $TEACHER, 'T15 E dorezuar', 'T15', '2027-02-18 23:59:00', 1, 'published', '2027-02-15 08:00:00'),
       ($CS1, 1, $TEACHER, 'T15 Me vonese', 'T15', '2027-02-16 23:59:00', 1, 'published', '2027-02-10 08:00:00'),
       ($CS1, 1, $TEACHER, 'T15 Pa vonese', 'T15', '2027-02-16 23:59:00', 0, 'published', '2027-02-10 08:00:00'),
       ($CS1, 1, $TEACHER, 'T15 Per vleresim', 'T15', '2026-09-16 23:59:00', 1, 'published', '2026-09-10 08:00:00'),
       ($CS5, 1, $TEACHER, 'T15 Klase tjeter', 'T15', '2027-02-17 10:10:00', 1, 'published', '2027-02-15 08:00:00');
     INSERT INTO assignments (class_subject_id, grade_type_id, created_by, title, description, due_at, allow_late, status) VALUES
       ($CS1, 1, $TEACHER, 'T15 Skice', 'T15', '2027-02-18 23:59:00', 1, 'draft');
     INSERT INTO assignments (class_subject_id, grade_type_id, created_by, title, description, due_at, allow_late, status, published_at)
       SELECT $CS5, 1, $TEACHER, CONCAT('T15 Pritje ', n), 'T15', '2026-09-25 23:59:00', 1, 'published', '2026-09-18 08:00:00'
         FROM (SELECT 1 AS n UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5) k;"
aid() { SQL "SELECT id FROM assignments WHERE title='$1'"; }
D1=$(aid 'T15 Detyra 1'); D2=$(aid 'T15 Detyra 2'); HANDED=$(aid 'T15 E dorezuar'); PV=$(aid 'T15 Per vleresim')
SQL "INSERT INTO submissions (assignment_id, student_id, body, status, submitted_at, feedback, reviewed_by, reviewed_at) VALUES
       ($D2, $ARIANA, 'T15', 'returned', '2027-02-16 10:00:00', 'T15 permiresoje', $TEACHER, '2027-02-16 12:00:00');
     INSERT INTO submissions (assignment_id, student_id, body, status, submitted_at) VALUES
       ($HANDED, $ARIANA, 'T15', 'submitted', '2027-02-17 08:10:00'),
       ($PV, $ARIANA, 'T15', 'submitted', '2026-09-15 10:00:00'),
       ($PV, $BLEND, 'T15', 'submitted', '2026-09-17 08:00:00');
     INSERT INTO submissions (assignment_id, student_id, body, status, submitted_at)
       SELECT id, $ERA, 'T15', 'submitted', CONCAT('2026-09-', 19 + CAST(SUBSTRING(title, 12) AS UNSIGNED), ' 10:00:00')
         FROM assignments WHERE title LIKE 'T15 Pritje %';"

# Tests: today, tomorrow, next Monday, one in XI-5, and one held in September that still has no results
SQL "INSERT INTO assessments (class_subject_id, term_id, grade_type_id, created_by, title, scheduled_on, max_points) VALUES
       ($CS1, $TERM2, 2, $TEACHER, 'T15 Test sot', '2027-02-17', 20),
       ($CS1, $TERM2, 2, $TEACHER, 'T15 Test neser', '2027-02-18', NULL),
       ($CS5, $TERM2, 2, $TEACHER, 'T15 Test tjeter', '2027-02-18', NULL),
       ($CS1, $TERM2, 3, $TEACHER, 'T15 Test pas', '2027-02-22', 50),
       ($CS1, $TERM1, 2, $TEACHER, 'T15 Test i kaluar', '2026-09-14', 20);"
X_TODAY=$(SQL "SELECT id FROM assessments WHERE title='T15 Test sot'")
X_PAST=$(SQL "SELECT id FROM assessments WHERE title='T15 Test i kaluar'")

# Ariana's marks in the second term: a 5, then a 3 (the newest)
SQL "INSERT INTO grades (student_id, class_subject_id, term_id, grade_type_id, grade, title, graded_on, graded_by) VALUES
       ($ARIANA, $CS1, $TERM2, 5, 5, 'T15 Nota A', '2027-02-10', $TEACHER),
       ($ARIANA, $CS1, $TERM2, 5, 3, 'T15 Nota B', '2027-02-15', $TEACHER);"
NB=$(SQL "SELECT id FROM grades WHERE title='T15 Nota B'")

# Announcements around Wednesday: pinned for everyone, for XII-1, for the students, the teachers, XI-5; one expired, one not yet out
printf 'T15 <b>Kujdes</b> per testin e se hennes: perseritni ushtrimet e kapitullit te funksioneve, sidomos grafiket dhe zgjidhjen e ekuacioneve me nje te panjohur, se do te jene ne test.' > "$T/long.txt"
SQL "INSERT INTO announcements (author_id, title, body, audience, class_id, is_pinned, published_at, expires_at) VALUES
       ($ADMIN, 'T15 Fiksuar', 'T15 fiksuar', 'everyone', NULL, 1, '2027-02-14 08:00:00', NULL),
       ($TEACHER, 'T15 Klasa', '$(cat "$T/long.txt")', 'class', $XII1, 0, '2027-02-17 08:10:00', NULL),
       ($ADMIN, 'T15 Nxenesit', 'T15 nxenesit', 'students', NULL, 0, '2027-02-16 09:00:00', NULL),
       ($ADMIN, 'T15 Mesimdhenesit', 'T15 mesimdhenesit', 'teachers', NULL, 0, '2027-02-16 10:00:00', NULL),
       ($TEACHER, 'T15 Klase tjeter', 'T15 XI-5', 'class', $XI5, 0, '2027-02-16 11:00:00', NULL),
       ($ADMIN, 'T15 Skaduar', 'T15 skaduar', 'everyone', NULL, 0, '2027-02-10 08:00:00', '2027-02-16 23:59:59'),
       ($ADMIN, 'T15 Ardhshme', 'T15 ardhshme', 'everyone', NULL, 0, '2027-02-18 08:00:00', NULL);"
FIXED=$(SQL "SELECT id FROM announcements WHERE title='T15 Fiksuar'")

S="$T/ariana";  login $S ariana.gashi Nxenes-Demo-2026 >/dev/null
M="$T/teacher"; login $M prove.mesimdhenes Prove-Mesimdhenes-2026 >/dev/null
A="$T/admin";   login $A prove.admin Prove-Admin-2026 >/dev/null
N="$T/new";     login $N t15.nxenes Prove-T15-2026 >/dev/null
P="$T/prof";    login $P t15.mesimdhenes Prove-T15-2026 >/dev/null
U="$T/noclass"; login $U prove.nxenes Prove-Nxenes-2026 >/dev/null

echo "== The student's dashboard (Ariana, XII-1, Wednesday 09:10) =="
UNREAD=$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id=$ARIANA AND read_at IS NULL")
check "Paneli"                                               "200" "$(code $S "/nxenesi?tani=$NOW")"
contains "…the day"                                          "$T/body" "E mërkurë, 17 shkurt 2027"
contains "…the greeting"                                     "$T/body" "Mirëmëngjes, Ariana."
contains "…the class and its homeroom teacher"               "$T/body" "Klasa XII-1"
contains "…the lesson in progress"                           "$T/body" "Tani · Ora 2"
check "opening it marks nothing as read"                     "$UNREAD" "$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id=$ARIANA AND read_at IS NULL")"
cp "$T/body" "$T/page-student"

module homework-title
check "Detyrat në pritje: how many"                          "5" "$(count)"
check "…the four soonest, in order"                          "T15 Detyra 1|T15 Detyra 2|T15 Detyra 3|T15 Detyra 4|" "$(titles $T/mod)"
contains "…the deadline today, with how long is left"        "$T/mod" "Afati: e mërkurë, 17 shkurt, 11:10 · Sot, deri në 11:10"
contains "…tomorrow's"                                       "$T/mod" "Nesër, deri në 09:10"
contains "…in two days"                                      "$T/mod" "Edhe 2 ditë"
contains "…one returned for revision says so"                "$T/mod" "Kthyer për përmirësim"
contains "…each leads to its page"                           "$T/mod" "href=\"/lms-system/nxenesi/detyrat/$D1\""
contains "…the fifth is one click away"                      "$T/mod" "Edhe 1 detyrë tjetër te"
lacks "…not what she has handed in"                          "$T/mod" "T15 E dorezuar"
lacks "…not a draft"                                         "$T/mod" "T15 Skice"
lacks "…not another class's"                                 "$T/mod" "T15 Klase tjeter"
lacks "…not one whose deadline has passed"                   "$T/mod" "T15 Me vonese"
LATE=$(SQL "SELECT COUNT(*) FROM assignments a JOIN class_subjects cs ON cs.id=a.class_subject_id
            WHERE cs.class_id=$XII1 AND a.status='published' AND a.due_at < '2027-02-17 09:10:00' AND a.allow_late=1
              AND NOT EXISTS (SELECT 1 FROM submissions sb WHERE sb.assignment_id=a.id AND sb.student_id=$ARIANA)")
if [ "$LATE" = "1" ]; then LATE_TEXT="1 detyrë me afat të kaluar pranohet"; else LATE_TEXT="$LATE detyra me afat të kaluar pranohen"; fi
contains "…late work still accepted is pointed out"          "$T/mod" "$LATE_TEXT ende me vonesë"
contains "…leading to them"                                  "$T/mod" 'nxenesi/detyrat#group-missed'
DASH_TODO=$(titles $T/mod)
code $S "/nxenesi/detyrat?tani=$NOW" >/dev/null
part 'id="group-todo"' '<\/section>' todo
part 'id="group-missed"' '<\/section>' missed
check "…the same as Detyrat: how many to do"                 "5" "$(grep -c 'class="item__title"' $T/todo)"
check "…the same order"                                      "$DASH_TODO" "$(titles $T/todo 4)"
check "…and as many accepted late"                           "$LATE" "$(grep -c 'pranohet me vonesë' $T/missed)"

cp "$T/page-student" "$T/body"; module tests-title
check "Vlerësimet e ardhshme: how many"                      "3" "$(count)"
check "…soonest first"                                       "T15 Test sot|T15 Test neser|T15 Test pas|" "$(titles $T/mod)"
contains "…today"                                            "$T/mod" 'badge badge--warning">Sot<'
contains "…tomorrow"                                         "$T/mod" 'badge badge--warning">Nesër<'
contains "…in five days"                                     "$T/mod" 'badge badge--info">Pas 5 ditësh<'
contains "…the day and the points"                           "$T/mod" "E mërkurë, 17 shkurt · 20 pikë"
contains "…what kind"                                        "$T/mod" "Matematikë · Provim"
lacks "…not another class's"                                 "$T/mod" "T15 Test tjeter"
lacks "…not one already held"                                "$T/mod" "T15 Test i kaluar"
DASH_TESTS=$(titles $T/mod)
code $S "/nxenesi/vleresimet?tani=$NOW" >/dev/null
part 'id="upcoming-title"' '<\/section>' upcoming
check "…the same as Vlerësimet's coming ones"                "$DASH_TESTS" "$(titles $T/upcoming)"

cp "$T/page-student" "$T/body"; module marks-title
check "Notat e fundit: the newest first"                     "yes" "$(before $T/mod 'T15 Nota B' 'T15 Nota A')"
contains "…what it was for"                                  "$T/mod" "Përgjigje me gojë · T15 Nota B"
contains "…its day"                                          "$T/mod" "15 shkurt"
contains "…its chip opens it on the subject's page"          "$T/mod" "href=\"/lms-system/nxenesi/lendet/$CS1#nota-$NB\""
contains "…and says it in words"                             "$T/mod" "aria-label=\"3 · Mirë — Matematikë, Përgjigje me gojë · T15 Nota B · 15 shkurt\""
contains "…the term's overall average"                       "$T/mod" 'module-figure__value">4,00<'
contains "…of the second term"                               "$T/mod" "Mesatarja e përgjithshme · Gjysmëvjetori i dytë"
contains "…from the subjects' averages"                      "$T/mod" "Sipas mesatareve të lëndëve"
code $S "/nxenesi/notat?tani=$NOW" >/dev/null
check "…the same as on Notat"                                "4,00" "$(grep -A1 'Mesatarja e përgjithshme' $T/body | grep -oE 'stat__value">[^<]+' | sed 's/.*>//' | head -1)"
SQL "INSERT INTO term_grades (student_id, class_subject_id, term_id, grade, decided_by) VALUES ($ARIANA, $CS1, $TERM2, 5, $TEACHER)"
code $S "/nxenesi?tani=$NOW" >/dev/null; module marks-title
contains "a term grade decided: the average follows it"      "$T/mod" 'module-figure__value">5,00<'
contains "…and says so"                                      "$T/mod" "Sipas notave të gjysmëvjetorit"
code $S "/nxenesi/notat?tani=$NOW" >/dev/null
check "…as Notat does"                                       "5,00" "$(grep -A1 'Mesatarja e përgjithshme' $T/body | grep -oE 'stat__value">[^<]+' | sed 's/.*>//' | head -1)"
SQL "DELETE FROM term_grades WHERE student_id=$ARIANA AND class_subject_id=$CS1 AND term_id=$TERM2"

cp "$T/page-student" "$T/body"; module news-title
check "Njoftimet: pinned first"                              "T15 Fiksuar" "$(titles $T/mod 1 | tr -d '|')"
contains "…marked as pinned"                                 "$T/mod" "I fiksuar"
contains "…signed by the school"                             "$T/mod" "Administrata e shkollës"
contains "…the class's, by its teacher, today"               "$T/mod" "Provë Mësimdhënëse<span aria-hidden=\"true\"> · </span><time datetime=\"2027-02-17T08:10:00\">Sot, 08:10</time>"
contains "…the start of its text, markup shown as text"      "$T/mod" "T15 &lt;b&gt;Kujdes&lt;/b&gt; per testin"
contains "…cut short"                                        "$T/mod" "…</span>"
lacks "…never as markup"                                     "$T/mod" "<b>Kujdes"
contains "…each leads to it on Njoftimet"                    "$T/mod" "href=\"/lms-system/nxenesi/njoftimet#njoftimi-$FIXED\""
DASH_NEWS=$(titles $T/mod); DASH_NEWS_COUNT=$(count)
code $S "/nxenesi/njoftimet?tani=$NOW" >/dev/null
check "…as many as Njoftimet shows"                          "$(grep -c 'class="announcement__title"' $T/body)" "$DASH_NEWS_COUNT"
check "…the same first three"                                "$(cards $T/body 3)" "$DASH_NEWS"
lacks "…none for the teachers there"                         "$T/body" "T15 Mesimdhenesit"
lacks "…none for another class"                              "$T/body" "T15 Klase tjeter"
lacks "…none expired or not yet out"                         "$T/body" "T15 Skaduar\|T15 Ardhshme"

echo; echo "== A student's empty modules =="
check "a student without marks"                              "200" "$(code $N "/nxenesi?tani=$NOW")"
contains "…is told so"                                       "$T/body" "Ende nuk keni nota këtë vit shkollor."
code $N "/nxenesi?tani=$LATER" >/dev/null
contains "…at the end of the year: no homework to do"        "$T/body" "Nuk keni detyra në pritje."
contains "…and no tests ahead"                               "$T/body" "Nuk ka teste të caktuara."
code $N "/nxenesi?tani=$EARLY" >/dev/null
contains "…on the first day: no announcements yet"           "$T/body" "Nuk ka njoftime për ju."
check "a student without a class"                            "200" "$(code $U "/nxenesi?tani=$NOW")"
contains "…is told why"                                      "$T/body" "Ende nuk jeni regjistruar në një klasë."
lacks "…has no homework module"                              "$T/body" 'id="homework-title"'
contains "…but reads the announcements for everyone"         "$T/body" "T15 Fiksuar"

echo; echo "== The teacher's dashboard (Provë Mësimdhënëse, Wednesday 09:10) =="
check "Paneli"                                               "200" "$(code $M "/mesimdhenesi?tani=$NOW")"
contains "…greeted by first name (no title)"                 "$T/body" "Mirëmëngjes, Provë."
cp "$T/body" "$T/page-teacher"
module review-title
REVIEW=$(count)
check "Për t’u vlerësuar: what has waited longest first"     "T15 Test i kaluar|T15 Per vleresim|" "$(titles $T/mod 2)"
contains "…a test held without results"                      "$T/mod" 'badge badge--warning">Pa rezultate<'
contains "…held on a Monday in September"                    "$T/mod" "U mbajt të hënën, 14 shtator"
contains "…leading to its results"                           "$T/mod" "href=\"/lms-system/mesimdhenesi/vleresimet/$X_PAST\""
contains "…work handed in, per assignment"                   "$T/mod" 'badge badge--info">2 dorëzime<'
contains "…since when, and how much came late"               "$T/mod" "Në pritje që nga 15 shtator · 1 me vonesë"
contains "…leading to the class's table"                     "$T/mod" "href=\"/lms-system/mesimdhenesi/detyrat/$PV\""
contains "…six of them"                                      "$T/mod" "T15 Pritje 4"
lacks "…the seventh waits further down"                      "$T/mod" "T15 Pritje 5"
contains "…pointed to"                                       "$T/mod" "Edhe $((REVIEW - 6)) të tjera te"
check "…nothing returned or not handed in"                   "0" "$(grep -c 'T15 Detyra' $T/mod)"
SQL "UPDATE submissions SET status='reviewed', reviewed_by=$TEACHER, reviewed_at=NOW() WHERE assignment_id=$PV AND student_id=$ARIANA"
code $M "/mesimdhenesi?tani=$NOW" >/dev/null; module review-title
contains "one reviewed: one left to do"                      "$T/mod" 'badge badge--info">1 dorëzim<'
SQL "UPDATE submissions SET status='reviewed', reviewed_by=$TEACHER, reviewed_at=NOW() WHERE assignment_id=$PV"
code $M "/mesimdhenesi?tani=$NOW" >/dev/null; module review-title
lacks "both reviewed: the assignment is off the list"        "$T/mod" "T15 Per vleresim"
check "…one less to mark"                                    "$((REVIEW - 1))" "$(count)"
SQL "INSERT INTO grades (student_id, class_subject_id, term_id, grade_type_id, assessment_id, grade, graded_on, graded_by)
     VALUES ($ARIANA, $CS1, $TERM1, 2, $X_PAST, 4, '2026-09-14', $TEACHER)"
code $M "/mesimdhenesi?tani=$NOW" >/dev/null; module review-title
lacks "a result entered: the test is off the list"           "$T/mod" "T15 Test i kaluar"
check "…another one less"                                    "$((REVIEW - 2))" "$(count)"

cp "$T/page-teacher" "$T/body"; module tests-title
check "Vlerësimet e ardhshme: soonest first, every class"    "T15 Test sot|T15 Test neser|T15 Test tjeter|T15 Test pas|" "$(titles $T/mod)"
contains "…the class and the subject"                        "$T/mod" "XI-5 · Matematikë · Test"
contains "…today"                                            "$T/mod" 'badge badge--warning">Sot<'
contains "…leading to it"                                    "$T/mod" "href=\"/lms-system/mesimdhenesi/vleresimet/$X_TODAY\""

module assignments-title
XI5_STUDENTS=$(SQL "SELECT COUNT(*) FROM enrollments WHERE class_id=$XI5")
XII1_STUDENTS=$(SQL "SELECT COUNT(*) FROM enrollments WHERE class_id=$XII1")
check "Detyrat e fundit: the open ones, soonest first"       "T15 Klase tjeter|T15 Detyra 1|" "$(titles $T/mod 2)"
contains "…how many of the class handed it in"               "$T/mod" "0 nga $XI5_STUDENTS e kanë dorëzuar"
contains "…in XII-1 too"                                     "$T/mod" "0 nga $XII1_STUDENTS e kanë dorëzuar"
contains "…with how long is left"                            "$T/mod" "Sot, deri në 10:10"
DRAFTS=$(SQL "SELECT COUNT(*) FROM assignments a JOIN class_subjects cs ON cs.id=a.class_subject_id JOIN classes c ON c.id=cs.class_id
              WHERE cs.teacher_id=$TEACHER AND c.academic_year_id=$YEAR AND a.status='draft'")
if [ "$DRAFTS" = "1" ]; then DRAFT_TEXT="Keni 1 skicë të papublikuar"; else DRAFT_TEXT="Keni $DRAFTS skica të papublikuara"; fi
contains "…drafts not yet published are pointed out"         "$T/mod" "$DRAFT_TEXT"
contains "…leading to them"                                  "$T/mod" "mesimdhenesi/detyrat?gjendja=skicat"
code $M "/mesimdhenesi/detyrat?tani=$NOW" >/dev/null
check "…as many as Detyrat counts"                           "$DRAFTS" "$(grep -A1 'gjendja=skicat' $T/body | grep -oE 'segmented__count">[0-9]+' | grep -oE '[0-9]+' | head -1)"

cp "$T/page-teacher" "$T/body"; module news-title
DASH_NEWS=$(titles $T/mod); DASH_NEWS_COUNT=$(count)
code $M "/mesimdhenesi/njoftimet?tani=$NOW" >/dev/null
check "Njoftimet: as many as “Për ju” shows"                 "$(grep -c 'class="announcement__title"' $T/body)" "$DASH_NEWS_COUNT"
check "…the same first three"                                "$(cards $T/body 3)" "$DASH_NEWS"
contains "…the teachers' are among them"                     "$T/body" "T15 Mesimdhenesit"
lacks "…the students' are not"                               "$T/body" "T15 Nxenesit"

echo; echo "== A teacher with nothing yet (Prof. Teuta Prova) =="
check "Paneli"                                               "200" "$(code $P "/mesimdhenesi?tani=$NOW")"
contains "…greeted by title and surname"                     "$T/body" "Mirëmëngjes, Prof. Prova."
contains "…without classes, is told so"                      "$T/body" "Ende nuk ju është caktuar asnjë klasë."
lacks "…and sees no marking module"                          "$T/body" 'id="review-title"'
contains "…but the announcements for the teachers"           "$T/body" 'id="news-title"'
SQL "UPDATE class_subjects SET teacher_id=(SELECT id FROM users WHERE username='t15.mesimdhenes') WHERE id=$EMPTY_CS"
code $P "/mesimdhenesi?tani=$NOW" >/dev/null
contains "given a class: nothing to mark"                    "$T/body" "Asgjë nuk pret vlerësimin tuaj."
contains "…no tests ahead"                                   "$T/body" "Nuk keni teste të caktuara përpara."
contains "…with the way to schedule one"                     "$T/body" 'href="/lms-system/mesimdhenesi/vleresimet/krijo"'
contains "…no homework published"                            "$T/body" "Ende nuk keni publikuar asnjë detyrë."
contains "…with the way to write one"                        "$T/body" 'href="/lms-system/mesimdhenesi/detyrat/krijo"'
lacks "…and no note about drafts"                            "$T/body" "skicë të papublikuar"
SQL "UPDATE class_subjects cs JOIN t15_saved_state s ON s.kind='teacher' AND s.row_id=cs.id SET cs.teacher_id=s.value"

echo; echo "== The administrator's dashboard =="
SQL "INSERT INTO activity_log (user_id, action, subject_type, subject_id, description) VALUES
       ($ADMIN, 'grade.corrected', 'grade', 1, 'T15 <script>alert(1)</script> korrigjim');
     INSERT INTO activity_log (user_id, action, description) VALUES (NULL, 'announcement.created', 'T15 pa perdorues');"
check "Paneli"                                               "200" "$(code $A /admin)"
STUDENTS=$(SQL "SELECT COUNT(*) FROM users WHERE role='student' AND status='active'")
TEACHERS=$(SQL "SELECT COUNT(*) FROM users WHERE role='teacher' AND status='active'")
CLASSES=$(SQL "SELECT COUNT(*) FROM classes WHERE academic_year_id=$YEAR")
NEVER=$(SQL "SELECT COUNT(*) FROM users WHERE status='active' AND last_login_at IS NULL")
check "the active students"                                  "$STUDENTS" "$(grep -A1 'Nxënës aktivë' $T/body | grep -oE 'stat__value">[^<]+' | sed 's/.*>//' | tr -d '\302\240 ')"
check "the teachers"                                         "$TEACHERS" "$(grep -A1 '>Mësimdhënës<' $T/body | grep -oE 'stat__value">[^<]+' | sed 's/.*>//' | tr -d '\302\240 ')"
check "the classes"                                          "$CLASSES" "$(grep -A1 '>Klasa<' $T/body | grep -oE 'stat__value">[^<]+' | sed 's/.*>//' | tr -d '\302\240 ')"
check "never signed in"                                      "$NEVER" "$(grep -A1 'Pa hyrë asnjëherë' $T/body | grep -oE 'stat__value">[^<]+' | sed 's/.*>//' | tr -d '\302\240 ')"
contains "…each number opens its list"                       "$T/body" 'href="/lms-system/admin/nxenesit?gjendja=aktiv"'
contains "…those never signed in, too"                       "$T/body" 'href="/lms-system/admin/perdoruesit?gjendja=aktiv&amp;hyrja=asnjehere"'
module activity-title
check "Aktiviteti i fundit: the newest first"                "yes" "$(before $T/mod 'T15 pa perdorues' 'T15 &lt;script')"
contains "…what was done, escaped"                           "$T/mod" "T15 &lt;script&gt;alert(1)&lt;/script&gt; korrigjim"
lacks "…never as markup"                                     "$T/mod" "<script>alert"
contains "…by whom and when"                                 "$T/mod" "Provë Administrator"
contains "…today"                                            "$T/mod" '">Sot, '
contains "…done by no account: the system"                   "$T/mod" "Sistemi"
contains "…with the icon of its area"                        "$T/mod" "icons.svg[^\"]*#chart\""
check "…eight entries"                                       "8" "$(grep -c 'class="activity__item"' $T/mod)"
module shortcuts-title
for path in /admin/nxenesit/shto /admin/mesimdhenesit/shto /admin/klasat/shto /admin/njoftimet/shto /admin/orari; do
  contains "Veprime të shpejta: $path"                        "$T/mod" "href=\"/lms-system$path\""
done
module setup-title
contains "Përgatitja e shkollës: every step done"            "$T/mod" "Të gjithë hapat janë plotësuar."
contains "…the steps folded away"                            "$T/mod" "<summary>Shfaq hapat</summary>"
contains "…still there to check"                             "$T/mod" "45 nga 45 klasa"
SQL "UPDATE classes SET homeroom_teacher_id=NULL WHERE id=$HOMEROOM_CLASS"
code $A /admin >/dev/null; module setup-title
contains "a class without a homeroom teacher: a step open"   "$T/mod" "44 nga 45 klasa"
contains "…the progress shown"                               "$T/mod" '<progress class="progress" value="8" max="9">'
lacks "…and the steps out in the open"                       "$T/mod" "Të gjithë hapat janë plotësuar."
SQL "UPDATE classes c JOIN t15_saved_state s ON s.kind='homeroom' AND s.row_id=c.id SET c.homeroom_teacher_id=s.value"

echo; echo "== Llogaritë: those who have never signed in =="
check "the list"                                             "200" "$(code $A '/admin/perdoruesit?gjendja=aktiv&hyrja=asnjehere')"
contains "…as many as the dashboard counts"                  "$T/body" "nga $NEVER</p>"
contains "…the filter shown as chosen"                       "$T/body" 'value="asnjehere" selected'
code $A '/admin/perdoruesit?gjendja=aktiv&hyrja=asnjehere&q=enver.bajrami' >/dev/null
contains "…a teacher record without a slip is on it"         "$T/body" "enver.bajrami"
code $A '/admin/perdoruesit?gjendja=aktiv&hyrja=asnjehere&q=prove.admin' >/dev/null
contains "…not someone who has signed in"                    "$T/body" "Asnjë llogari nuk përputhet"
check "an odd value is ignored"                              "200" "$(code $A '/admin/perdoruesit?hyrja%5B%5D=x')"

echo; echo "== Who may =="
check "a student on the teacher's dashboard → 403"           "403" "$(code $S /mesimdhenesi)"
check "a teacher on the administrator's → 403"               "403" "$(code $M /admin)"
check "the administrator on the student's → 403"             "403" "$(code $A /nxenesi)"
check "an odd ?tani= is ignored"                             "200" "$(code $S '/nxenesi?tani=neser')"

restore
check "everything the test added is gone"                    "0" "$(SQL "SELECT (SELECT COUNT(*) FROM assignments WHERE title LIKE 'T15 %') + (SELECT COUNT(*) FROM assessments WHERE title LIKE 'T15 %')
                                                                      + (SELECT COUNT(*) FROM announcements WHERE title LIKE 'T15 %') + (SELECT COUNT(*) FROM users WHERE username LIKE 't15.%')
                                                                      + (SELECT COUNT(*) FROM grades WHERE title LIKE 'T15 %')")"

echo; echo "RESULT: $pass passed, $fail failed"
rm -r "$T"
[ "$fail" -eq 0 ]
