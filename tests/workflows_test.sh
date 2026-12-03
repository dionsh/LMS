#!/usr/bin/env bash
# One school story across the three roles, end to end, on new data (T20):
#   W1  the administrator sets up a new class — its subjects from the
#       curriculum, a teacher for Matematikë, a lesson in the timetable;
#   W2  two new students are added with login slips, sign in with them,
#       choose their own password and land on Paneli, which shows the day's
#       lesson, their subjects and teachers;
#   W3  the teacher sets homework and publishes it; one student hands it in,
#       gets it back for revision, hands it in again and is marked;
#   W4  a test: held, its results entered in one grid, the students notified;
#   W5  the term grades set from the grade book, seen on Notat;
#   W7  announcements for the class, from the administrator and the teacher,
#       read by exactly the class and its teacher;
#   W6  a news post published, on the public site;
# and the administrator's view of it all (Detyrat, Statistikat, Aktiviteti).
# The other suites test each step in depth; this one proves they hold
# together for a class that did not exist before. Development database
# only; everything it adds is removed again.
#
#   bash tests/workflows_test.sh
cd "$(dirname "$0")/.." || exit 1
B="${BASE_URL:-http://localhost/lms-system}"
PHP="${PHP_BIN:-/c/xampp_ick/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp_ick/mysql/bin/mysql.exe}"
SQL() { "$MYSQL" -u root --default-character-set=utf8mb4 -N "${DB_NAME:-kuvendi_lms}" -e "$1" | tr -d '\r'; }
# The activity log is kept as it was: what this run adds is removed at exit, whatever happens
LOG_MARK=$(SQL "SELECT IFNULL(MAX(id), 0) FROM activity_log")
trap 'SQL "DELETE FROM activity_log WHERE id > $LOG_MARK"' EXIT

# Everything of this story is marked: the class's stream "T20", the students' surname "Rrjedhat", titles "T20 …"
CLASSES="(SELECT id FROM classes WHERE stream = 'T20')"
PUPILS="(SELECT id FROM users WHERE last_name = 'Rrjedhat')"
restore() {
  SQL "DELETE FROM notifications WHERE user_id IN $PUPILS OR title LIKE '%T20 %';
       DELETE FROM grades WHERE class_subject_id IN (SELECT id FROM class_subjects WHERE class_id IN $CLASSES);
       DELETE FROM term_grades WHERE class_subject_id IN (SELECT id FROM class_subjects WHERE class_id IN $CLASSES);
       DELETE FROM submissions WHERE assignment_id IN (SELECT id FROM assignments WHERE title LIKE 'T20 %');
       DELETE FROM assignments WHERE title LIKE 'T20 %';
       DELETE FROM assessments WHERE title LIKE 'T20 %';
       DELETE FROM announcements WHERE title LIKE 'T20 %';
       DELETE FROM posts WHERE title LIKE 'T20 %';
       DELETE FROM schedule_entries WHERE class_id IN $CLASSES;
       DELETE FROM enrollments WHERE class_id IN $CLASSES OR student_id IN $PUPILS;
       DELETE FROM class_subjects WHERE class_id IN $CLASSES;
       DELETE FROM classes WHERE stream = 'T20';
       DELETE FROM login_attempts WHERE identifier IN (SELECT username FROM users WHERE last_name = 'Rrjedhat');
       DELETE FROM users WHERE last_name = 'Rrjedhat';"
  "$PHP" database/demo/test-accounts.php > /dev/null
}
restore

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
post()   { local jar=$1 path=$2 page=$3; shift 3; local t; t=$(token "$jar" "$page")
           curl -s -o "$T/body" -w "%{http_code} %{redirect_url}" -b "$jar" -c "$jar" --data-urlencode "_token=$t" "$@" "$B$path" | sed "s#$B##"; }
mpost()  { local jar=$1 path=$2 page=$3; shift 3; local t; t=$(token "$jar" "$page")
           curl -s -o "$T/body" -w "%{http_code} %{redirect_url}" -b "$jar" -c "$jar" --form-string "_token=$t" "$@" "$B$path" | sed "s#$B##"; }
slip_password() { grep -oE 'slip__password">[^<]+' "$1" | head -1 | sed 's/.*">//'; }

YEAR=$(SQL "SELECT id FROM academic_years WHERE is_current = 1")
TEACHER=$(SQL "SELECT id FROM users WHERE username = 'prove.mesimdhenes'")
MATH=$(SQL "SELECT id FROM subjects WHERE name LIKE 'Matematik_' LIMIT 1")   # Matematikë (SQL literals stay ASCII)
TEST_TYPE=$(SQL "SELECT id FROM grade_types WHERE code = 'test'")
HOMEWORK=$(SQL "SELECT id FROM grade_types WHERE code = 'homework'")
LAJME=$(SQL "SELECT id FROM post_categories WHERE slug = 'lajme'")
SECTION=$(SQL "SELECT COALESCE(MAX(section), 0) + 1 FROM classes WHERE academic_year_id = $YEAR AND grade_level = 11")
LABEL="XI-$SECTION"
CURRICULUM=$(SQL "SELECT COUNT(*) FROM grade_subjects WHERE grade_level = 11")
HOMEROOM=$(SQL "SELECT IF(EXISTS (SELECT 1 FROM classes WHERE homeroom_teacher_id = $TEACHER AND academic_year_id = $YEAR), '', $TEACHER)")
DUE=$(date -d '+5 days' +%Y-%m-%d)
HELD=$(date -d '-1 day' +%Y-%m-%d)
TERM=$(SQL "SELECT sort_order FROM terms WHERE academic_year_id = $YEAR AND '$HELD' BETWEEN starts_on AND ends_on")
TERM_ID=$(SQL "SELECT id FROM terms WHERE academic_year_id = $YEAR AND sort_order = $TERM")

A="$T/admin";   login $A prove.admin Prove-Admin-2026 >/dev/null
M="$T/teacher"; login $M prove.mesimdhenes Prove-Mesimdhenes-2026 >/dev/null
X="$T/other";   login $X ariana.gashi Nxenes-Demo-2026 >/dev/null     # a student of another class
G="$T/guest"

echo "== W1 · The administrator sets up a new class =="
check "the class $LABEL in the morning, stream T20" "302 /admin/klasat/" "$(post $A /admin/klasat/shto /admin/klasat/shto --data-urlencode grade_level=11 \
      --data-urlencode section=$SECTION --data-urlencode shift=1 --data-urlencode stream=T20 --data-urlencode homeroom_teacher_id=$HOMEROOM | sed -E 's#[0-9]+$##')"
CLASS=$(SQL "SELECT id FROM classes WHERE stream = 'T20'")
check "  it gets the curriculum's subjects for XI" "$CURRICULUM" "$(SQL "SELECT COUNT(*) FROM class_subjects WHERE class_id = $CLASS")"
CS=$(SQL "SELECT id FROM class_subjects WHERE class_id = $CLASS AND subject_id = $MATH")
check "  Matematikë given to the teacher" "302 /admin/klasat/$CLASS" "$(post $A /admin/klasat/$CLASS/lendet /admin/klasat/$CLASS --data-urlencode "teacher[$CS]=$TEACHER")"
check "  stored" "$TEACHER" "$(SQL "SELECT teacher_id FROM class_subjects WHERE id = $CS")"
# A lesson on a morning when the teacher is free (the timetable refuses a clash)
SLOT=""
for day in 1 2 3 4 5; do for period in 1 2 3 4 5; do
  busy=$(SQL "SELECT COUNT(*) FROM schedule_entries se JOIN class_subjects cs ON cs.id = se.class_subject_id JOIN classes c ON c.id = se.class_id
              WHERE cs.teacher_id = $TEACHER AND c.shift = 1 AND c.academic_year_id = $YEAR AND se.day_of_week = $day AND se.period_number = $period")
  if [ "$busy" = "0" ] && [ "$(post $A /admin/orari/klasa/$CLASS /admin/orari/klasa/$CLASS --data-urlencode "cell[$day][$period]=$CS")" = "302 /admin/orari/klasa/$CLASS" ]; then
    SLOT="$day $period"; break 2
  fi
done; done
check "  a lesson of Matematikë in the timetable" "1" "$(SQL "SELECT COUNT(*) FROM schedule_entries WHERE class_id = $CLASS AND class_subject_id = $CS")"
read -r DAY PERIOD <<< "$SLOT"
LESSON_DATE=$(SQL "SELECT DATE_ADD(CURDATE(), INTERVAL (7 + $DAY - DAYOFWEEK(CURDATE()) + 1) % 7 DAY)")
[ "$(SQL "SELECT WEEKDAY('$LESSON_DATE') + 1")" = "$DAY" ] || LESSON_DATE=$(SQL "SELECT DATE_ADD('$LESSON_DATE', INTERVAL 7 DAY)")
check "the class's page" 200 "$(code $A /admin/klasat/$CLASS)"
contains "  shows the teacher of Matematikë" "$T/body" 'Provë Mësimdhënëse'

echo "== W2 · Two new students, their slips, their first sign-in =="
add_student() { post $A /admin/nxenesit/shto /admin/nxenesit/shto --data-urlencode "first_name=$1" --data-urlencode "last_name=Rrjedhat" \
                  --data-urlencode "class_id=$CLASS" --data-urlencode "issue_slip=1"; }
R=$(add_student Teuta)
check "Teuta added, with a slip to print" "302 /admin/fletet-e-hyrjes/" "$(echo "$R" | sed -E 's#[a-f0-9]+$##')"
code $A "$(echo "$R" | awk '{print $2}')" >/dev/null
contains "  the slip names the class" "$T/body" "Klasa $LABEL"
P1=$(slip_password "$T/body")
R=$(add_student Dren)
check "Dren added, with a slip" "302 /admin/fletet-e-hyrjes/" "$(echo "$R" | sed -E 's#[a-f0-9]+$##')"
code $A "$(echo "$R" | awk '{print $2}')" >/dev/null
P2=$(slip_password "$T/body")
S1ID=$(SQL "SELECT id FROM users WHERE last_name = 'Rrjedhat' AND first_name = 'Teuta'")
S2ID=$(SQL "SELECT id FROM users WHERE last_name = 'Rrjedhat' AND first_name = 'Dren'")
U1=$(SQL "SELECT username FROM users WHERE id = $S1ID")
U2=$(SQL "SELECT username FROM users WHERE id = $S2ID")
check "  both enrolled in $LABEL" "2" "$(SQL "SELECT COUNT(*) FROM enrollments WHERE class_id = $CLASS AND academic_year_id = $YEAR")"
S1="$T/s1"; S2="$T/s2"
check "Teuta signs in with the slip → choose a password" "302 /ndrysho-fjalekalimin" "$(login $S1 "$U1" "$P1")"
check "  her own password" "302 /nxenesi" "$(post $S1 /ndrysho-fjalekalimin /ndrysho-fjalekalimin --data-urlencode "current_password=$P1" \
      --data-urlencode "password=Rrjedha-Teuta-2026" --data-urlencode "password_confirmation=Rrjedha-Teuta-2026")"
check "  the slip's password no longer works" "422 " "$(login "$T/old" "$U1" "$P1")"
check "Dren signs in and chooses one too" "302 /nxenesi" "$(login $S2 "$U2" "$P2" >/dev/null; post $S2 /ndrysho-fjalekalimin /ndrysho-fjalekalimin \
      --data-urlencode "current_password=$P2" --data-urlencode "password=Rrjedha-Dren-2026" --data-urlencode "password_confirmation=Rrjedha-Dren-2026")"
check "Teuta's Paneli on the day of the lesson" 200 "$(code $S1 "/nxenesi?tani=${LESSON_DATE}T07:00")"
contains "  greets her" "$T/body" 'Teuta.'
contains "  her class" "$T/body" "Klasa $LABEL"
contains "  the day's lesson" "$T/body" 'Matematikë'
check "her subjects" 200 "$(code $S1 /nxenesi/lendet)"
check "  all the class's subjects" "$CURRICULUM" "$(grep -o 'href="/lms-system/nxenesi/lendet/[0-9]*"' "$T/body" | sort -u | wc -l | tr -d ' ')"
contains "  with Matematikë's teacher" "$T/body" 'Provë Mësimdhënëse'
check "her week" 200 "$(code $S1 /nxenesi/orari)"
contains "  has the lesson" "$T/body" 'Matematikë'
check "the teacher's classes now include $LABEL" 200 "$(code $M /mesimdhenesi/klasat)"
contains "  " "$T/body" "$LABEL"

echo "== W3 · Homework: set, handed in, back for revision, marked =="
check "the teacher drafts it" "302 /mesimdhenesi/detyrat/" "$(mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo --form-string "class_subject_id=$CS" \
      --form-string "grade_type_id=$HOMEWORK" --form-string "title=T20 Funksionet lineare" --form-string "description=Zgjidhni ushtrimet 1-6." \
      --form-string "due_date=$DUE" --form-string "due_time=23:59" --form-string "allow_late=1" --form-string "veprimi=skice" | sed -E 's#[0-9]+$##')"
HW=$(SQL "SELECT id FROM assignments WHERE title = 'T20 Funksionet lineare'")
check "  and publishes it" "302 /mesimdhenesi/detyrat/$HW" "$(post $M /mesimdhenesi/detyrat/$HW/publiko /mesimdhenesi/detyrat/$HW)"
check "  both students notified" "2" "$(SQL "SELECT COUNT(*) FROM notifications WHERE type = 'assignment.published' AND url = '/nxenesi/detyrat/$HW'")"
check "Teuta's list" 200 "$(code $S1 /nxenesi/detyrat)"
contains "  has it" "$T/body" 'T20 Funksionet lineare'
check "  she hands it in" "302 /nxenesi/detyrat/$HW" "$(mpost $S1 /nxenesi/detyrat/$HW/dorezo /nxenesi/detyrat/$HW --form-string "body=Ushtrimet jane zgjidhur.")"
SUB=$(SQL "SELECT id FROM submissions WHERE assignment_id = $HW AND student_id = $S1ID")
check "the teacher's table of the class" 200 "$(code $M /mesimdhenesi/detyrat/$HW)"
contains "  Teuta, handed in" "$T/body" "/mesimdhenesi/dorezimet/$SUB"
contains "  Dren, not yet" "$T/body" 'Dren Rrjedhat'
check "back for revision, with a comment" "302 /mesimdhenesi/dorezimet/$SUB" "$(post $M /mesimdhenesi/dorezimet/$SUB/vlereso /mesimdhenesi/dorezimet/$SUB \
      --data-urlencode "veprimi=kthe" --data-urlencode "feedback=Shtoni grafiket.")"
check "  Teuta is told" "1" "$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id = $S1ID AND type = 'submission.returned'")"
check "  she hands it in again" "302 /nxenesi/detyrat/$HW" "$(mpost $S1 /nxenesi/detyrat/$HW/dorezo /nxenesi/detyrat/$HW --form-string "body=Ushtrimet dhe grafiket.")"
check "  waiting for the teacher again" "submitted" "$(SQL "SELECT status FROM submissions WHERE id = $SUB")"
check "marked 5" "302 /mesimdhenesi/dorezimet/$SUB" "$(post $M /mesimdhenesi/dorezimet/$SUB/vlereso /mesimdhenesi/dorezimet/$SUB \
      --data-urlencode "veprimi=vlereso" --data-urlencode "grade=5" --data-urlencode "feedback=Shume mire.")"
check "  the mark is filed as homework, in its term" "5 $HOMEWORK" "$(SQL "SELECT CONCAT(grade, ' ', grade_type_id) FROM grades WHERE assignment_id = $HW AND student_id = $S1ID")"
check "  Teuta is told" "1" "$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id = $S1ID AND type = 'submission.reviewed'")"
check "her subject page" 200 "$(code $S1 /nxenesi/lendet/$CS)"
contains "  shows the mark" "$T/body" 'T20 Funksionet lineare'
check "the assignment's page" 200 "$(code $S1 /nxenesi/detyrat/$HW)"
contains "  the teacher's comment" "$T/body" 'Shume mire.'
contains "  the mark" "$T/body" 'grade--5'

echo "== W4 · A test and its results =="
check "the teacher records the test held yesterday" "302 /mesimdhenesi/vleresimet/" "$(post $M /mesimdhenesi/vleresimet/krijo /mesimdhenesi/vleresimet/krijo \
      --data-urlencode "class_subject_id=$CS" --data-urlencode "grade_type_id=$TEST_TYPE" --data-urlencode "title=T20 Testi i funksioneve" \
      --data-urlencode "scheduled_on=$HELD" --data-urlencode "max_points=20" | sed -E 's#[0-9]+$##')"
TST=$(SQL "SELECT id FROM assessments WHERE title = 'T20 Testi i funksioneve'")
check "the results in one grid (18 of 20 points; a 3)" "302 /mesimdhenesi/vleresimet/$TST" "$(post $M /mesimdhenesi/vleresimet/$TST/rezultatet /mesimdhenesi/vleresimet/$TST \
      --data-urlencode "points[$S1ID]=18" --data-urlencode "grade[$S1ID]=" --data-urlencode "grade[$S2ID]=3")"
check "  the points suggested a 5 for Teuta; Dren a 3" "5 3" "$(SQL "SELECT grade FROM grades WHERE assessment_id = $TST AND student_id = $S1ID") $(SQL "SELECT grade FROM grades WHERE assessment_id = $TST AND student_id = $S2ID")"
check "  both told" "2" "$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id IN ($S1ID, $S2ID) AND type = 'grade.created'")"
check "Dren's Vlerësimet" 200 "$(code $S2 /nxenesi/vleresimet)"
contains "  has the test" "$T/body" 'T20 Testi i funksioneve'
contains "  with his mark" "$T/body" 'grade--3'

echo "== W5 · Closing the term =="
BOOK="/mesimdhenesi/klasat/$CS/ditari"
check "the grade book" 200 "$(code $M "$BOOK?gjysmevjetori=$TERM")"
contains "  lists Teuta" "$T/body" 'Teuta Rrjedhat'
contains "  and Dren" "$T/body" 'Dren Rrjedhat'
check "the term grades" "302 $BOOK?gjysmevjetori=$TERM" "$(post $M "$BOOK/gjysmevjetori" "$BOOK?gjysmevjetori=$TERM" --data-urlencode "gjysmevjetori=$TERM" \
      --data-urlencode "term_grade[$S1ID]=5" --data-urlencode "term_grade[$S2ID]=3")"
check "  stored" "5 3" "$(SQL "SELECT grade FROM term_grades WHERE student_id = $S1ID AND class_subject_id = $CS AND term_id = $TERM_ID") $(SQL "SELECT grade FROM term_grades WHERE student_id = $S2ID AND class_subject_id = $CS AND term_id = $TERM_ID")"
check "Teuta's Notat" 200 "$(code $S1 "/nxenesi/notat?gjysmevjetori=$TERM")"
contains "  shows Matematikë" "$T/body" 'Matematikë'
contains "  with its term grade" "$T/body" 'grade--5'

echo "== W7 · Announcements for the class =="
check "the administrator writes to $LABEL" "302 /admin/njoftimet" "$(post $A /admin/njoftimet/shto /admin/njoftimet/shto --data-urlencode "title=T20 Mire se erdhet" \
      --data-urlencode "body=Mire se erdhet ne klasen e re." --data-urlencode "audience=class" --data-urlencode "class_id=$CLASS")"
check "the teacher writes to the class" "302 /mesimdhenesi/njoftimet?lista=tuajat" "$(post $M /mesimdhenesi/njoftimet/krijo /mesimdhenesi/njoftimet/krijo \
      --data-urlencode "title=T20 Kujtese per testin" --data-urlencode "body=Sillni librin." --data-urlencode "class_id=$CLASS")"
check "Dren reads both" 200 "$(code $S2 /nxenesi/njoftimet)"
contains "  the administrator's" "$T/body" 'T20 Mire se erdhet'
contains "  the teacher's" "$T/body" 'T20 Kujtese per testin'
check "the teacher reads the administrator's" 200 "$(code $M /mesimdhenesi/njoftimet)"
contains "  " "$T/body" 'T20 Mire se erdhet'
check "a student of another class" 200 "$(code $X /nxenesi/njoftimet)"
lacks "  reads neither" "$T/body" 'T20 '

echo "== W6 · News on the public site =="
check "the administrator publishes a post" "302 /admin/lajmet/" "$(mpost $A /admin/lajmet/shto /admin/lajmet/shto --form-string "title=T20 Klasa e re fillon mesimin" \
      --form-string "category_id=$LAJME" --form-string "body=Sot filloi mesimi klasa e re." --form-string "veprimi=publiko" | sed -E 's#[0-9]+$##')"
SLUG=$(SQL "SELECT slug FROM posts WHERE title = 'T20 Klasa e re fillon mesimin'")
check "Ballina" 200 "$(code $G /)"
contains "  shows it" "$T/body" 'T20 Klasa e re fillon mesimin'
check "its article" 200 "$(code $G /lajme/$SLUG)"

echo "== The administrator's view =="
check "Detyrat of $LABEL" 200 "$(code $A "/admin/detyrat?klasa=$CLASS")"
contains "  the homework" "$T/body" 'T20 Funksionet lineare'
check "Statistikat" 200 "$(code $A /admin/statistikat)"
sed -n "/klasat\/$CLASS\"/,/<\/tr>/p" "$T/body" > "$T/row"
contains "  $LABEL with its two students" "$T/row" 'data-label="Nxënës" class="num">2</td>'
contains "  both have signed in" "$T/row" 'data-label="Kanë hyrë">2 nga 2</td>'
check "Aktiviteti" 200 "$(code $A '/admin/aktiviteti?q=T20')"
contains "  the homework published" "$T/body" 'Publikoi detyrën “T20 Funksionet lineare”'
contains "  the class added" "$T/body" "$LABEL"

restore
rm -rf "$T"
echo
echo "Passed: $pass  Failed: $fail"
[ "$fail" -eq 0 ]
