#!/usr/bin/env bash
# End-to-end test of marks (T13): a test scheduled and its results entered in
# one grid (W4), marks entered by hand in the grade book, the weighted average
# and the term grades (W5), the student's Notat, and the administrator's
# corrections, each logged with its reason and the student notified.
# Development database only; everything it changes is restored at the end.
#
#   bash tests/grades_test.sh
cd "$(dirname "$0")/.." || exit 1
B="${BASE_URL:-http://localhost/lms-system}"
PHP="${PHP_BIN:-/c/xampp_ick/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp_ick/mysql/bin/mysql.exe}"
SQL() { "$MYSQL" -u root --default-character-set=utf8mb4 -N "${DB_NAME:-kuvendi_lms}" -e "$1"; }
YEAR="(SELECT id FROM academic_years WHERE is_current = 1)"
T13="(SELECT id FROM assessments WHERE title LIKE 'T13 %')"
OTHER=""; OTHER_USER=""

# The demo data's notifications about marks, its term grades and the weights
# are changed along the way, so they are saved first and put back exactly,
# also after a run that was cut short.
restore() {
  SQL "DELETE FROM grades WHERE assessment_id IN $T13 OR (assignment_id IS NULL AND assessment_id IS NULL AND title LIKE 'T13 %');
       DELETE FROM assessments WHERE title LIKE 'T13 %';"
  if [ -n "$(SQL "SHOW TABLES LIKE 't13_saved_log'")" ]; then
    SQL "DELETE FROM notifications WHERE type = 'grade.created';
         INSERT INTO notifications SELECT * FROM t13_saved_notifications;
         DELETE FROM term_grades;
         INSERT INTO term_grades SELECT * FROM t13_saved_term_grades;
         UPDATE grade_types gt JOIN t13_saved_weights s ON s.id = gt.id SET gt.weight = s.weight;
         DELETE FROM activity_log WHERE id > (SELECT last_id FROM t13_saved_log);
         DROP TABLE t13_saved_notifications, t13_saved_term_grades, t13_saved_weights, t13_saved_log;"
  fi
  if [ -n "$OTHER" ]; then
    SQL "UPDATE users SET password_hash = NULL, must_change_password = 1, last_login_at = NULL WHERE id = $OTHER;
         DELETE FROM login_attempts WHERE identifier = '$OTHER_USER';"
  fi
  "$PHP" database/demo/test-accounts.php > /dev/null
  "$PHP" database/demo/school.php > /dev/null
}
restore
# What must be exactly as before once the test is over
snapshot() { SQL "SELECT CONCAT((SELECT GROUP_CONCAT(CONCAT(code, '=', weight) ORDER BY id) FROM grade_types), '|',
  (SELECT CONCAT(COUNT(*), '/', IFNULL(SUM(CRC32(CONCAT_WS('/', id, user_id, title, body, url, IFNULL(read_at, '-'), created_at))), 0)) FROM notifications WHERE type = 'grade.created'), '|',
  (SELECT CONCAT(COUNT(*), '/', IFNULL(SUM(CRC32(CONCAT_WS('/', id, student_id, class_subject_id, term_id, grade, decided_by))), 0)) FROM term_grades))"; }
DEMO=$(snapshot)
SQL "CREATE TABLE t13_saved_notifications AS SELECT * FROM notifications WHERE type = 'grade.created';
     CREATE TABLE t13_saved_term_grades AS SELECT * FROM term_grades;
     CREATE TABLE t13_saved_weights AS SELECT id, weight FROM grade_types;
     CREATE TABLE t13_saved_log AS SELECT IFNULL(MAX(id), 0) AS last_id FROM activity_log;"
LOG_START=$(SQL "SELECT last_id FROM t13_saved_log")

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
# One student's row in the grade book, the subject's row on Notat
row()     { sed -n "/nxenesit\/$1\"/,/<\/tr>/p" "$T/body"; }
subject() { sed -n "/id=\"lenda-$CS\"/,/<\/tr>/p" "$T/body"; }
average() { grep -oE 'gradebook__average">[^<]*' | head -1 | sed 's/.*">//'; }
# A student's unread notifications about marks in the subject (one per subject, kept up to date)
NOTE_URL=""
unread() { SQL "SELECT COUNT(*) FROM notifications WHERE user_id=$1 AND type='grade.created' AND url='$NOTE_URL' AND read_at IS NULL $2"; }
term_of() { SQL "SELECT sort_order FROM terms WHERE academic_year_id=$YEAR AND '$1' BETWEEN starts_on AND ends_on"; }
# The weighted average of a student's marks in the subject and term, as the pages print it (4,33)
weighted() { SQL "SELECT REPLACE(FORMAT(SUM(g.grade * gt.weight) / SUM(gt.weight), 2), '.', ',') FROM grades g JOIN grade_types gt ON gt.id = g.grade_type_id
                   WHERE g.student_id=$1 AND g.class_subject_id=$CS AND g.term_id=$TERM_ID"; }

XII1=$(SQL "SELECT id FROM classes WHERE grade_level=12 AND section=1 AND academic_year_id=$YEAR")
TEACHER=$(SQL "SELECT id FROM users WHERE username='prove.mesimdhenes'")
ADMIN=$(SQL "SELECT id FROM users WHERE username='prove.admin'")
CS=$(SQL "SELECT id FROM class_subjects WHERE class_id=$XII1 AND teacher_id=$TEACHER")
FOREIGN_CS=$(SQL "SELECT id FROM class_subjects WHERE class_id=$XII1 AND teacher_id<>$TEACHER ORDER BY id LIMIT 1")
OWN_OTHER_CS=$(SQL "SELECT cs.id FROM class_subjects cs JOIN classes c ON c.id=cs.class_id WHERE cs.teacher_id=$TEACHER AND c.academic_year_id=$YEAR AND cs.class_id<>$XII1 ORDER BY cs.id LIMIT 1")
NOTE_URL="/nxenesi/notat#lenda-$CS"
TEST=$(SQL "SELECT id FROM grade_types WHERE code='test'")
EXAM=$(SQL "SELECT id FROM grade_types WHERE code='exam'")
ORAL=$(SQL "SELECT id FROM grade_types WHERE code='oral'")
HOMEWORK=$(SQL "SELECT id FROM grade_types WHERE code='homework'")
ARIANA=$(SQL "SELECT id FROM users WHERE username='ariana.gashi'")
BLEND=$(SQL "SELECT id FROM users WHERE username='blend.hoxha'")
DIELLZA=$(SQL "SELECT id FROM users WHERE username='diellza.morina'")
LORIK=$(SQL "SELECT id FROM users WHERE username='lorik.berisha'")
ERA=$(SQL "SELECT id FROM users WHERE username='era.kelmendi'")
ACTIVE_STUDENTS=$(SQL "SELECT COUNT(*) FROM enrollments en JOIN users u ON u.id=en.student_id AND u.status='active' WHERE en.class_id=$XII1")
OTHER=$(SQL "SELECT u.id FROM class_subjects cs JOIN users u ON u.id=cs.teacher_id WHERE cs.class_id=$XII1 AND u.id<>$TEACHER AND u.status='active' ORDER BY (u.first_name='Demo') DESC, cs.id LIMIT 1")
OTHER_USER=$(SQL "SELECT username FROM users WHERE id=$OTHER")
"$PHP" -r 'require "app/bootstrap.php"; App\Models\User::updatePassword((int) $argv[1], "Prove-Tjeter-2026");' "$OTHER"
SQL "DELETE FROM term_grades WHERE class_subject_id = $CS"   # a clean column (put back at the end)

HELD=$(date -d '-3 days' +%Y-%m-%d)       # the day the test was held
MOVED=$(date -d '-5 days' +%Y-%m-%d)      # …its real day
ORAL_DAY=$(date -d '-2 days' +%Y-%m-%d)
AHEAD=$(date -d '+6 days' +%Y-%m-%d)
TOMORROW=$(date -d '+1 day' +%Y-%m-%d)
BEFORE_YEAR=$(SQL "SELECT DATE_SUB(starts_on, INTERVAL 10 DAY) FROM academic_years WHERE is_current = 1")
AFTER_YEAR=$(SQL "SELECT DATE_ADD(ends_on, INTERVAL 20 DAY) FROM academic_years WHERE is_current = 1")
TERM=$(term_of "$HELD")
TERM_ID=$(SQL "SELECT id FROM terms WHERE academic_year_id=$YEAR AND sort_order=$TERM")
ORDINAL=$([ "$TERM" = 1 ] && echo "parë" || echo "dytë")
SECOND_TERM_DAY=$(SQL "SELECT DATE_ADD(starts_on, INTERVAL 2 DAY) FROM terms WHERE academic_year_id=$YEAR AND sort_order=2")
SECOND_TERM_NOW=$(SQL "SELECT DATE_FORMAT(DATE_ADD(starts_on, INTERVAL 14 DAY), '%Y-%m-%dT10:00') FROM terms WHERE academic_year_id=$YEAR AND sort_order=2")
BOOK="/mesimdhenesi/klasat/$CS/ditari"
PAGE="/mesimdhenesi/klasat/$CS/nxenesit/$ARIANA"

M="$T/teacher"; login $M prove.mesimdhenes Prove-Mesimdhenes-2026 >/dev/null
S="$T/ariana"; login $S ariana.gashi Nxenes-Demo-2026 >/dev/null
S2="$T/blend"; login $S2 blend.hoxha Nxenes-Demo-2026 >/dev/null
E="$T/era"; login $E era.kelmendi Nxenes-Demo-2026 >/dev/null
O="$T/other"; login $O "$OTHER_USER" Prove-Tjeter-2026 >/dev/null
A="$T/admin"; login $A prove.admin Prove-Admin-2026 >/dev/null

new_test() { post $M /mesimdhenesi/vleresimet/krijo /mesimdhenesi/vleresimet/krijo "$@"; }

echo "== W4·1 The teacher schedules a test =="
check "the form, from the class"                             "200" "$(code $M "/mesimdhenesi/vleresimet/krijo?lenda=$CS")"
contains "…the class chosen"                                 "$T/body" "value=\"$CS\" selected"
lacks "…homework is not offered"                             "$T/body" "name=\"grade_type_id\" value=\"$HOMEWORK\""
check "nothing filled in → 422"                              "422 " "$(new_test --data-urlencode "class_subject_id=")"
contains "…the class"                                        "$T/body" "Zgjidhni klasën dhe lëndën nga lista."
contains "…the title"                                        "$T/body" "Shkruani titullin"
contains "…the day"                                          "$T/body" "Zgjidhni datën e vlerësimit."
check "another teacher's class → 422"                        "422 " "$(new_test --data-urlencode "class_subject_id=$FOREIGN_CS" --data-urlencode "grade_type_id=$TEST" --data-urlencode "title=T13 Jo e imja" --data-urlencode "scheduled_on=$AHEAD")"
contains "…named"                                            "$T/body" "Zgjidhni klasën dhe lëndën nga lista."
check "homework is not an assessment → 422"                  "422 " "$(new_test --data-urlencode "class_subject_id=$CS" --data-urlencode "grade_type_id=$HOMEWORK" --data-urlencode "title=T13 Detyre" --data-urlencode "scheduled_on=$AHEAD")"
contains "…named"                                            "$T/body" "Zgjidhni llojin e vlerësimit."
check "a day after the school year → 422"                    "422 " "$(new_test --data-urlencode "class_subject_id=$CS" --data-urlencode "grade_type_id=$TEST" --data-urlencode "title=T13 Vere" --data-urlencode "scheduled_on=$AFTER_YEAR")"
contains "…named"                                            "$T/body" "Data duhet të jetë brenda vitit shkollor"
check "points that are not a number → 422"                   "422 " "$(new_test --data-urlencode "class_subject_id=$CS" --data-urlencode "grade_type_id=$TEST" --data-urlencode "title=T13 Pike" --data-urlencode "scheduled_on=$AHEAD" --data-urlencode "max_points=tridhjete")"
contains "…named"                                            "$T/body" "Shkruani pikët si numër"
check "…nothing was saved"                                   "0" "$(SQL "SELECT COUNT(*) FROM assessments WHERE title LIKE 'T13 %'")"

R=$(new_test --data-urlencode "class_subject_id=$CS" --data-urlencode "grade_type_id=$TEST" --data-urlencode "title=T13 Testi i derivateve" \
      --data-urlencode "description=Derivatet e funksioneve elementare." --data-urlencode "scheduled_on=$AHEAD" --data-urlencode "max_points=30")
UP=$(SQL "SELECT id FROM assessments WHERE title='T13 Testi i derivateve'")
check "a test in six days, of 30 points"                     "302 /mesimdhenesi/vleresimet/$UP" "$R"
check "…for XII-1 · Matematikë, by the teacher, in its term" "$CS|$TEST|30.00|$TEACHER|$(term_of "$AHEAD")" "$(SQL "SELECT CONCAT(a.class_subject_id,'|',a.grade_type_id,'|',a.max_points,'|',a.created_by,'|',t.sort_order) FROM assessments a JOIN terms t ON t.id=a.term_id WHERE a.id=$UP")"
code $M /mesimdhenesi/vleresimet/$UP >/dev/null
contains "…the teacher is told the class sees it"            "$T/body" "Vlerësimi u caktua. Nxënësit e klasës e shohin te Vlerësimet."
contains "…results wait for the day"                         "$T/body" "Rezultatet shënohen nga ajo ditë"
check "results before the day → back to it"                  "302 /mesimdhenesi/vleresimet/$UP" "$(post $M /mesimdhenesi/vleresimet/$UP/rezultatet /mesimdhenesi/vleresimet/$UP --data-urlencode "grade[$ARIANA]=5")"
check "…none saved"                                          "0" "$(SQL "SELECT COUNT(*) FROM grades WHERE assessment_id=$UP")"
code $M /mesimdhenesi/vleresimet/$UP >/dev/null
contains "…and why"                                          "$T/body" "Rezultatet shënohen nga dita e vlerësimit"
code $S /nxenesi/vleresimet >/dev/null
contains "Ariana finds it among the coming ones"             "$T/body" "T13 Testi i derivateve"
check "…in six days"                                         "1" "$(grep -A1 'T13 Testi i derivateve' "$T/body" | grep -c 'Pas 6 ditësh')"
contains "…with what it covers"                              "$T/body" "Derivatet e funksioneve elementare."
check "…and its points"                                      "1" "$(grep -A8 'T13 Testi i derivateve' "$T/body" | grep -c '30 pikë')"
code $E /nxenesi/vleresimet >/dev/null
lacks "a student of another class does not"                  "$T/body" "T13 Testi i derivateve"
code $M /mesimdhenesi/vleresimet >/dev/null
contains "the teacher's list"                                "$T/body" "T13 Testi i derivateve"
code $M /mesimdhenesi/klasat/$CS >/dev/null
contains "…and the class's page"                             "$T/body" "T13 Testi i derivateve"

echo; echo "== W4·2 The results, in one grid =="
R=$(new_test --data-urlencode "class_subject_id=$CS" --data-urlencode "grade_type_id=$TEST" --data-urlencode "title=T13 Testi i kapitullit 4" \
      --data-urlencode "scheduled_on=$HELD" --data-urlencode "max_points=20")
ID=$(SQL "SELECT id FROM assessments WHERE title='T13 Testi i kapitullit 4'")
check "a test held three days ago, of 20 points"             "302 /mesimdhenesi/vleresimet/$ID" "$R"
code $M /mesimdhenesi/vleresimet/$ID >/dev/null
contains "…its results can be entered"                       "$T/body" "Vlerësimi u ruajt. Tani mund të shënoni rezultatet."
contains "…a row per student: points"                        "$T/body" "name=\"points\[$ARIANA\]\""
contains "…and the mark"                                     "$T/body" "name=\"grade\[$ARIANA\]\""
contains "…out of 20"                                        "$T/body" 'data-max="20"'
results() { post $M /mesimdhenesi/vleresimet/$ID/rezultatet /mesimdhenesi/vleresimet/$ID "$@"; }
check "25 points of 20 and a mark of 7 → 422"                "422 " "$(results --data-urlencode "points[$ARIANA]=25" --data-urlencode "grade[$BLEND]=7" --data-urlencode "grade[$DIELLZA]=3")"
contains "…two rows named"                                   "$T/body" "2 rreshta kanë gabime"
contains "…the points"                                       "$T/body" "Pikët shkojnë nga 0 deri në 20."
contains "…the mark"                                         "$T/body" "Nota shkon nga 1 deri në 5."
contains "…what was typed stays"                             "$T/body" "name=\"points\[$ARIANA\]\" value=\"25\""
check "…nothing was saved, not even the right row"           "0" "$(SQL "SELECT COUNT(*) FROM grades WHERE assessment_id=$ID")"
check "the whole class at once"                              "302 /mesimdhenesi/vleresimet/$ID" "$(results --data-urlencode "points[$ARIANA]=17,5" --data-urlencode "grade[$ARIANA]=" \
  --data-urlencode "grade[$BLEND]=5" --data-urlencode "points[$BLEND]=" --data-urlencode "points[$DIELLZA]=9" --data-urlencode "grade[$DIELLZA]=3" \
  --data-urlencode "points[$LORIK]=" --data-urlencode "grade[$LORIK]=")"
check "…17,5 of 20 suggests a 4"                             "4|17.50" "$(SQL "SELECT CONCAT(grade,'|',points) FROM grades WHERE assessment_id=$ID AND student_id=$ARIANA")"
check "…a 5 without points"                                  "5|NULL" "$(SQL "SELECT CONCAT(grade,'|',IFNULL(points,'NULL')) FROM grades WHERE assessment_id=$ID AND student_id=$BLEND")"
check "…the chosen mark counts, not the points"              "3|9.00" "$(SQL "SELECT CONCAT(grade,'|',points) FROM grades WHERE assessment_id=$ID AND student_id=$DIELLZA")"
check "…an empty row is no result"                           "0" "$(SQL "SELECT COUNT(*) FROM grades WHERE assessment_id=$ID AND student_id=$LORIK")"
check "…filed as a test, on its day and term, by the teacher" "$TEST|$HELD|$TERM|$TEACHER|$CS" "$(SQL "SELECT DISTINCT CONCAT(g.grade_type_id,'|',g.graded_on,'|',t.sort_order,'|',g.graded_by,'|',g.class_subject_id) FROM grades g JOIN terms t ON t.id=g.term_id WHERE g.assessment_id=$ID")"
code $M /mesimdhenesi/vleresimet/$ID >/dev/null
contains "…the teacher is told"                              "$T/body" "U ruajtën 3 rezultate. 3 nxënës u njoftuan."
contains "…3 of the class have a result"                     "$T/body" "3 nga $ACTIVE_STUDENTS nxënës"
check "Ariana is notified: one unread note on the subject"   "1" "$(unread $ARIANA)"
check "…what for, the mark, and where to read it"            "1" "$(unread $ARIANA "AND title LIKE 'Not% e re n% Matematik%' AND body LIKE 'Test % T13 Testi i kapitullit 4: 4 %'")"
check "Lorik, without a result, is not"                      "0" "$(unread $LORIK "AND body LIKE '%T13%'")"
TID=$(SQL "SELECT id FROM grades WHERE assessment_id=$ID AND student_id=$ARIANA")
NOTES=$(SQL "SELECT GROUP_CONCAT(CONCAT(id,title,body) ORDER BY id) FROM notifications WHERE type='grade.created'")
check "saving it again, unchanged"                           "302 /mesimdhenesi/vleresimet/$ID" "$(results --data-urlencode "points[$ARIANA]=17,5" --data-urlencode "grade[$BLEND]=5" --data-urlencode "points[$DIELLZA]=9" --data-urlencode "grade[$DIELLZA]=3" --data-urlencode "grade[$LORIK]=")"
code $M /mesimdhenesi/vleresimet/$ID >/dev/null
contains "…nothing new"                                      "$T/body" "Rezultatet janë ruajtur. Nuk kishte asgjë të re."
check "…no one notified again"                               "$NOTES" "$(SQL "SELECT GROUP_CONCAT(CONCAT(id,title,body) ORDER BY id) FROM notifications WHERE type='grade.created'")"
check "Ariana up to 5, Diellza's row emptied"                "302 /mesimdhenesi/vleresimet/$ID" "$(results --data-urlencode "points[$ARIANA]=17,5" --data-urlencode "grade[$ARIANA]=5" \
  --data-urlencode "grade[$BLEND]=5" --data-urlencode "points[$DIELLZA]=" --data-urlencode "grade[$DIELLZA]=" --data-urlencode "grade[$LORIK]=")"
check "…Ariana: 5 for the same points"                       "5|17.50" "$(SQL "SELECT CONCAT(grade,'|',points) FROM grades WHERE id=$TID")"
check "…Diellza's result is off"                             "0" "$(SQL "SELECT COUNT(*) FROM grades WHERE assessment_id=$ID AND student_id=$DIELLZA")"
code $M /mesimdhenesi/vleresimet/$ID >/dev/null
contains "…the teacher is told"                              "$T/body" "U ruajt 1 rezultat. 1 rezultat u hoq. 1 nxënës u njoftua."
check "…Ariana: still one unread note, now of the change"    "1|1" "$(unread $ARIANA)|$(unread $ARIANA "AND title LIKE 'Nota u ndryshua n% Matematik%' AND body LIKE '% T13 Testi i kapitullit 4: 5 %'")"
check "…Diellza's unread note of the mark is gone with it"   "0" "$(unread $DIELLZA "AND body LIKE '%T13%'")"
code $S /nxenesi/vleresimet >/dev/null
check "Ariana sees it held, with her 5"                      "5" "$(sed -n '/T13 Testi i kapitullit 4/,$p' "$T/body" | grep -oE 'class="grade grade--[1-5]"' | head -1 | grep -oE '[1-5]')"
contains "…and her points"                                   "$T/body" "17,5 nga 20 pikë"

echo; echo "== W4·3 The test moves, its marks follow =="
edit_test() { local query=$1; shift; post $M "/mesimdhenesi/vleresimet/$ID/ndrysho$query" /mesimdhenesi/vleresimet/$ID/ndrysho --data-urlencode "title=T13 Testi i kapitullit 4" "$@"; }
check "into the future, with results → 422"                  "422 " "$(edit_test "" --data-urlencode "class_subject_id=$CS" --data-urlencode "grade_type_id=$TEST" --data-urlencode "scheduled_on=$AHEAD" --data-urlencode "max_points=20")"
contains "…named"                                            "$T/body" "Vlerësimi ka rezultate, prandaj data e tij nuk mund të jetë në të ardhmen."
check "fewer points than a result has → 422"                 "422 " "$(edit_test "" --data-urlencode "class_subject_id=$CS" --data-urlencode "grade_type_id=$TEST" --data-urlencode "scheduled_on=$HELD" --data-urlencode "max_points=15")"
contains "…named"                                            "$T/body" "Një rezultat ka 17,5 pikë, prandaj pikët nuk mund të jenë më pak se kaq."
check "no points at all → 422"                               "422 " "$(edit_test "" --data-urlencode "class_subject_id=$CS" --data-urlencode "grade_type_id=$TEST" --data-urlencode "scheduled_on=$HELD" --data-urlencode "max_points=")"
contains "…named"                                            "$T/body" "Rezultatet janë shënuar me pikë, prandaj pikët nuk mund të hiqen."
check "really an exam, two days earlier"                     "302 /mesimdhenesi/vleresimet/$ID" "$(edit_test "" --data-urlencode "class_subject_id=$OWN_OTHER_CS" --data-urlencode "grade_type_id=$EXAM" --data-urlencode "scheduled_on=$MOVED" --data-urlencode "max_points=20")"
check "…its marks are exams of that day"                     "2|2" "$(SQL "SELECT CONCAT(COUNT(*),'|',SUM(grade_type_id=$EXAM AND graded_on='$MOVED')) FROM grades WHERE assessment_id=$ID")"
check "…the class stays: it has results"                     "$CS" "$(SQL "SELECT class_subject_id FROM assessments WHERE id=$ID")"
check "with the clock in the second term (development)"     "302 /mesimdhenesi/vleresimet/$ID" "$(edit_test "?tani=$SECOND_TERM_NOW" --data-urlencode "class_subject_id=$CS" --data-urlencode "grade_type_id=$EXAM" --data-urlencode "scheduled_on=$SECOND_TERM_DAY" --data-urlencode "max_points=20")"
check "…its marks move to the second term"                   "2|2" "$(SQL "SELECT CONCAT(COUNT(*),'|',MIN(t.sort_order)) FROM grades g JOIN terms t ON t.id=g.term_id WHERE g.assessment_id=$ID")"
check "…and back"                                            "302 /mesimdhenesi/vleresimet/$ID" "$(edit_test "" --data-urlencode "class_subject_id=$CS" --data-urlencode "grade_type_id=$EXAM" --data-urlencode "scheduled_on=$MOVED" --data-urlencode "max_points=20")"
check "…with them"                                           "2|$TERM|$MOVED" "$(SQL "SELECT CONCAT(COUNT(*),'|',MAX(t.sort_order),'|',MAX(g.graded_on)) FROM grades g JOIN terms t ON t.id=g.term_id WHERE g.assessment_id=$ID")"
check "a test with results cannot be deleted"                "302 /mesimdhenesi/vleresimet/$ID" "$(post $M /mesimdhenesi/vleresimet/$ID/fshij /mesimdhenesi/vleresimet/$ID)"
check "…it is still there"                                   "1|2" "$(SQL "SELECT CONCAT(COUNT(*),'|',(SELECT COUNT(*) FROM grades WHERE assessment_id=$ID)) FROM assessments WHERE id=$ID")"
code $M /mesimdhenesi/vleresimet/$ID >/dev/null
contains "…and why"                                          "$T/body" "Vlerësimi ka rezultate, prandaj nuk mund të fshihet."
check "the coming one can be"                                "302 /mesimdhenesi/vleresimet" "$(post $M /mesimdhenesi/vleresimet/$UP/fshij /mesimdhenesi/vleresimet/$UP)"
check "…gone"                                                "0" "$(SQL "SELECT COUNT(*) FROM assessments WHERE id=$UP")"
code $S /nxenesi/vleresimet >/dev/null
lacks "…from Ariana's list too"                              "$T/body" "T13 Testi i derivateve"

echo; echo "== Marks entered by hand =="
check "the grade book"                                       "200" "$(code $M "$BOOK?gjysmevjetori=$TERM")"
contains "…a row per student"                                "$T/body" "nxenesit/$LORIK\""
check "…Ariana's exam mark leads to the test"                "1" "$(row $ARIANA | grep -c "vleresimet/$ID\"")"
mark() { post $M "$BOOK/nota" "$BOOK" "$@"; }
check "nothing chosen → 422"                                 "422 " "$(mark --data-urlencode "student_id=" --data-urlencode "grade=" --data-urlencode "grade_type_id=$ORAL" --data-urlencode "graded_on=$ORAL_DAY")"
contains "…the student"                                      "$T/body" "Zgjidhni nxënësin nga lista."
contains "…the mark"                                         "$T/body" "Zgjidhni notën (1–5)."
check "a student of another class → 422"                     "422 " "$(mark --data-urlencode "student_id=$ERA" --data-urlencode "grade=4" --data-urlencode "grade_type_id=$ORAL" --data-urlencode "graded_on=$ORAL_DAY")"
contains "…named"                                            "$T/body" "Zgjidhni nxënësin nga lista."
check "tomorrow → 422"                                       "422 " "$(mark --data-urlencode "student_id=$BLEND" --data-urlencode "grade=4" --data-urlencode "grade_type_id=$ORAL" --data-urlencode "graded_on=$TOMORROW")"
contains "…named"                                            "$T/body" "Nota nuk mund të jepet për një ditë që nuk ka ardhur ende."
check "before the school year → 422"                         "422 " "$(mark --data-urlencode "student_id=$BLEND" --data-urlencode "grade=4" --data-urlencode "grade_type_id=$ORAL" --data-urlencode "graded_on=$BEFORE_YEAR")"
contains "…named"                                            "$T/body" "Data duhet të jetë brenda vitit shkollor"
check "a mark of 6 → 422"                                    "422 " "$(mark --data-urlencode "student_id=$BLEND" --data-urlencode "grade=6" --data-urlencode "grade_type_id=$ORAL" --data-urlencode "graded_on=$ORAL_DAY")"
contains "…named"                                            "$T/body" "Zgjidhni notën (1–5)."
check "…nothing was saved"                                   "0" "$(SQL "SELECT COUNT(*) FROM grades WHERE title LIKE 'T13 %'")"
check "an oral answer of Blend's"                            "302 $BOOK?gjysmevjetori=$TERM" "$(mark --data-urlencode "student_id=$BLEND" --data-urlencode "grade=2" --data-urlencode "grade_type_id=$ORAL" \
  --data-urlencode "graded_on=$ORAL_DAY" --data-urlencode "title=T13 Ekuacionet" --data-urlencode "comment=Duhet me shume ushtrime.")"
MID=$(SQL "SELECT id FROM grades WHERE title='T13 Ekuacionet'")
check "…by hand: no homework, no test behind it"             "$BLEND|2|$ORAL|$ORAL_DAY|$TERM|$TEACHER|NULL|NULL" "$(SQL "SELECT CONCAT(g.student_id,'|',g.grade,'|',g.grade_type_id,'|',g.graded_on,'|',t.sort_order,'|',g.graded_by,'|',IFNULL(g.assignment_id,'NULL'),'|',IFNULL(g.assessment_id,'NULL')) FROM grades g JOIN terms t ON t.id=g.term_id WHERE g.id=$MID")"
code $M "$BOOK?gjysmevjetori=$TERM" >/dev/null
contains "…the teacher is told"                              "$T/body" "Blend Hoxha mori notën 2 · Mjaftueshëm (përgjigje me gojë). U njoftua."
check "…its chip leads to the mark"                          "1" "$(row $BLEND | grep -c "mesimdhenesi/notat/$MID\"")"
check "Blend is notified"                                    "1" "$(unread $BLEND "AND body LIKE 'P%rgjigje me goj% T13 Ekuacionet: 2 %'")"
check "Ariana's page"                                        "200" "$(code $M $PAGE)"
contains "…her exam, leading to the test"                    "$T/body" "vleresimet/$ID\""
check "a wrong mark from her page → 422, on her page"        "422 " "$(post $M "$BOOK/nota" $PAGE --data-urlencode "student_id=$ARIANA" --data-urlencode "kthehu=nxenesi" --data-urlencode "grade=" --data-urlencode "grade_type_id=$ORAL" --data-urlencode "graded_on=$ORAL_DAY")"
contains "…the form for her"                                 "$T/body" "Notë e re për Ariana"
check "…a right one → back to her page"                      "302 $PAGE" "$(post $M "$BOOK/nota" $PAGE --data-urlencode "student_id=$ARIANA" --data-urlencode "kthehu=nxenesi" --data-urlencode "grade=3" --data-urlencode "grade_type_id=$ORAL" --data-urlencode "graded_on=$ORAL_DAY" --data-urlencode "title=T13 Limitet")"
check "the mark's own page"                                  "200" "$(code $M /mesimdhenesi/notat/$MID)"
contains "…to change it"                                     "$T/body" "Ruaj ndryshimet"
contains "…or delete it"                                     "$T/body" "/mesimdhenesi/notat/$MID/fshij"
fix() { post $M /mesimdhenesi/notat/$MID /mesimdhenesi/notat/$MID --data-urlencode "grade_type_id=$ORAL" --data-urlencode "title=T13 Ekuacionet" "$@"; }
check "a day not yet come → 422"                             "422 " "$(fix --data-urlencode "grade=3" --data-urlencode "graded_on=$TOMORROW")"
check "…unchanged"                                           "2" "$(SQL "SELECT grade FROM grades WHERE id=$MID")"
check "a 3 instead, with a new comment"                      "302 $BOOK?gjysmevjetori=$TERM" "$(fix --data-urlencode "grade=3" --data-urlencode "graded_on=$ORAL_DAY" --data-urlencode "comment=Me mire pas ushtrimeve.")"
check "…changed, by the teacher"                             "3|$TEACHER|Me mire pas ushtrimeve." "$(SQL "SELECT CONCAT(grade,'|',updated_by,'|',comment) FROM grades WHERE id=$MID")"
check "…Blend is told of the change"                         "1|1" "$(unread $BLEND)|$(unread $BLEND "AND title LIKE 'Nota u ndryshua n% Matematik%' AND body LIKE '% T13 Ekuacionet: 3 %'")"
code $M "$BOOK?gjysmevjetori=$TERM" >/dev/null
contains "…the teacher is told"                              "$T/body" "Nota u ndryshua."
check "a test's mark opens at the test"                      "302 /mesimdhenesi/vleresimet/$ID" "$(go $M /mesimdhenesi/notat/$TID)"
check "…it is not changed here → 404"                        "404 " "$(post $M /mesimdhenesi/notat/$TID /mesimdhenesi/notat/$MID --data-urlencode "grade=1" --data-urlencode "grade_type_id=$ORAL" --data-urlencode "graded_on=$ORAL_DAY")"
check "…nor deleted → 404"                                   "404 " "$(post $M /mesimdhenesi/notat/$TID/fshij /mesimdhenesi/notat/$MID)"
check "…still a 5"                                           "5" "$(SQL "SELECT grade FROM grades WHERE id=$TID")"
mark --data-urlencode "student_id=$LORIK" --data-urlencode "grade=1" --data-urlencode "grade_type_id=$ORAL" --data-urlencode "graded_on=$ORAL_DAY" --data-urlencode "title=T13 Gabim" >/dev/null
WRONG=$(SQL "SELECT id FROM grades WHERE title='T13 Gabim'")
check "a mark given by mistake: Lorik is notified"           "1" "$(unread $LORIK "AND body LIKE '%T13 Gabim: 1 %'")"
mark --data-urlencode "student_id=$LORIK" --data-urlencode "grade=4" --data-urlencode "grade_type_id=$ORAL" --data-urlencode "graded_on=$ORAL_DAY" --data-urlencode "title=T13 Pyetje" >/dev/null
check "…then of a newer mark"                                "1|1" "$(unread $LORIK)|$(unread $LORIK "AND body LIKE '%T13 Pyetje: 4 %'")"
check "the mistake deleted"                                  "302 $BOOK?gjysmevjetori=$TERM" "$(post $M /mesimdhenesi/notat/$WRONG/fshij /mesimdhenesi/notat/$WRONG)"
check "…gone"                                                "0" "$(SQL "SELECT COUNT(*) FROM grades WHERE id=$WRONG")"
code $M "$BOOK?gjysmevjetori=$TERM" >/dev/null
contains "…the teacher is told"                              "$T/body" "Nota 1 e Lorik Berisha u fshi."
check "…the note of the newer mark stays"                    "1" "$(unread $LORIK "AND body LIKE '%T13 Pyetje: 4 %'")"
PYETJE=$(SQL "SELECT id FROM grades WHERE title='T13 Pyetje'")
post $M /mesimdhenesi/notat/$PYETJE/fshij /mesimdhenesi/notat/$PYETJE >/dev/null
check "deleting that one too takes its unread note away"     "0" "$(unread $LORIK "AND body LIKE '%T13%'")"

echo; echo "== W5·1 The grade book: the weighted average =="
SQL "UPDATE grade_types SET weight = 2.00 WHERE code = 'exam'"    # an exam counts double (put back at the end)
AVG_A=$(weighted $ARIANA)
PLAIN_A=$(SQL "SELECT REPLACE(FORMAT(AVG(grade), 2), '.', ',') FROM grades WHERE student_id=$ARIANA AND class_subject_id=$CS AND term_id=$TERM_ID")
check "Ariana's exam weighs double: not the plain mean"      "yes" "$([ "$AVG_A" != "$PLAIN_A" ] && echo yes || echo "no ($AVG_A)")"
code $M "$BOOK?gjysmevjetori=$TERM" >/dev/null
check "…the grade book shows the weighted one"               "$AVG_A" "$(row $ARIANA | average)"
check "…Blend's too"                                         "$(weighted $BLEND)" "$(row $BLEND | average)"
SUGGEST_A=$(SQL "SELECT FLOOR(SUM(g.grade * gt.weight) / SUM(gt.weight) + 0.5) FROM grades g JOIN grade_types gt ON gt.id=g.grade_type_id WHERE g.student_id=$ARIANA AND g.class_subject_id=$CS AND g.term_id=$TERM_ID")
check "…and the mark it points to"                           "Sipas mesatares: $SUGGEST_A" "$(row $ARIANA | grep -oE 'Sipas mesatares: [1-5]')"
AVG_D=$(weighted $DIELLZA); [ "$AVG_D" = "NULL" ] && AVG_D="—"
check "…Diellza's too (— when there are no marks)"         "$AVG_D" "$(row $DIELLZA | average)"

echo; echo "== W5·2 The term grades =="
termgrades() { post $M "$BOOK/gjysmevjetori" "$BOOK?gjysmevjetori=$TERM" --data-urlencode "gjysmevjetori=$TERM" "$@"; }
check "a mark of 9 → 422"                                    "422 " "$(termgrades --data-urlencode "term_grade[$ARIANA]=9" --data-urlencode "term_grade[$BLEND]=3")"
contains "…named"                                            "$T/body" "Nota shkon nga 1 deri në 5."
contains "…nothing saved"                                    "$T/body" "Notat e gjysmëvjetorit nuk u ruajtën."
check "…none"                                                "0" "$(SQL "SELECT COUNT(*) FROM term_grades WHERE class_subject_id=$CS")"
check "Ariana 5, Blend 3, the others not yet"                "302 $BOOK?gjysmevjetori=$TERM" "$(termgrades --data-urlencode "term_grade[$ARIANA]=5" --data-urlencode "term_grade[$BLEND]=3" \
  --data-urlencode "term_grade[$DIELLZA]=" --data-urlencode "term_grade[$LORIK]=" --data-urlencode "term_grade[$ERA]=5")"
check "…two decided, by the teacher, in the term"            "2|2|2" "$(SQL "SELECT CONCAT(COUNT(*),'|',SUM(decided_by=$TEACHER),'|',SUM(term_id=$TERM_ID)) FROM term_grades WHERE class_subject_id=$CS")"
check "…Ariana 5, Blend 3"                                   "5|3" "$(SQL "SELECT CONCAT((SELECT grade FROM term_grades WHERE class_subject_id=$CS AND student_id=$ARIANA),'|',(SELECT grade FROM term_grades WHERE class_subject_id=$CS AND student_id=$BLEND))")"
check "…a student of another class is ignored"               "0" "$(SQL "SELECT COUNT(*) FROM term_grades WHERE student_id=$ERA AND class_subject_id=$CS")"
check "…logged once"                                         "1" "$(SQL "SELECT COUNT(*) FROM activity_log WHERE id>$LOG_START AND action='term_grades.updated' AND user_id=$TEACHER AND subject_type='class_subject' AND subject_id=$CS AND description LIKE '%(2 nx%'")"
code $M "$BOOK?gjysmevjetori=$TERM" >/dev/null
contains "…the teacher is told"                              "$T/body" "Notat e gjysmëvjetorit të $ORDINAL u ruajtën (2 nxënës)."
check "…Ariana's shows as chosen"                            "5" "$(row $ARIANA | grep -oE 'value="[1-5]" selected' | grep -oE '[1-5]')"
check "the same again"                                       "302 $BOOK?gjysmevjetori=$TERM" "$(termgrades --data-urlencode "term_grade[$ARIANA]=5" --data-urlencode "term_grade[$BLEND]=3" --data-urlencode "term_grade[$DIELLZA]=")"
code $M "$BOOK?gjysmevjetori=$TERM" >/dev/null
contains "…nothing changed"                                  "$T/body" "Notat e gjysmëvjetorit të $ORDINAL nuk kishin ndryshime."
check "…not logged again"                                    "1" "$(SQL "SELECT COUNT(*) FROM activity_log WHERE id>$LOG_START AND action='term_grades.updated'")"
check "Blend's taken back"                                   "302 $BOOK?gjysmevjetori=$TERM" "$(termgrades --data-urlencode "term_grade[$ARIANA]=5" --data-urlencode "term_grade[$BLEND]=")"
check "…only Ariana's is left"                               "1|5" "$(SQL "SELECT CONCAT(COUNT(*),'|',MAX(grade)) FROM term_grades WHERE class_subject_id=$CS")"
check "…logged"                                              "2" "$(SQL "SELECT COUNT(*) FROM activity_log WHERE id>$LOG_START AND action='term_grades.updated'")"
code $M $PAGE >/dev/null
contains "Ariana's page: the average"                        "$T/body" "Mesatarja $AVG_A"
contains "…the term grade"                                   "$T/body" 'Nota e gjysmëvjetorit: <span class="grade grade--5 grade--sm"'
contains "…her oral answer, to change"                       "$T/body" "mesimdhenesi/notat/$(SQL "SELECT id FROM grades WHERE title='T13 Limitet'")\""

echo; echo "== W5·3 The student's Notat =="
check "Ariana's Notat"                                       "200" "$(code $S "/nxenesi/notat?gjysmevjetori=$TERM")"
check "…Matematikë: the same weighted average"               "$AVG_A" "$(subject | average)"
check "…the term grade"                                      "5" "$(subject | grep -A1 'class="term-grade"' | grep -oE 'grade grade--[1-5]' | grep -oE '[1-5]')"
contains "…her exam's chip leads to it on the subject page"  "$T/body" "nxenesi/lendet/$CS#nota-$TID\""
contains "…the overall average comes from the term grades"   "$T/body" "Sipas notave të gjysmëvjetorit (1 lëndë)"
check "…5,00"                                                "5,00" "$(grep -oE 'stat__value">[^<]*' "$T/body" | head -1 | sed 's/.*">//')"
code $S2 "/nxenesi/notat?gjysmevjetori=$TERM" >/dev/null
contains "Blend, no term grade yet: from the subjects' averages" "$T/body" "Sipas mesatareve të lëndëve"
check "…Matematikë not decided"                              "1" "$(subject | grep -c 'Ende e pavendosur')"
check "…his average"                                         "$(weighted $BLEND)" "$(subject | average)"
code $S /nxenesi/lendet/$CS >/dev/null
contains "Ariana's subject page: the mark, as an anchor"     "$T/body" "id=\"nota-$TID\""
contains "…what it was for"                                  "$T/body" "T13 Testi i kapitullit 4"
contains "…with the points"                                  "$T/body" "17,5 nga 20 pikë"
code $S2 /nxenesi/lendet/$CS >/dev/null
contains "Blend reads the teacher's comment"                 "$T/body" "Me mire pas ushtrimeve."

echo; echo "== Corrections by the administrator =="
check "the marks of the year, filtered"                      "200" "$(code $A "/admin/notat?klasa=$XII1&lenda=$CS&gjysmevjetori=$TERM&q=Ariana")"
contains "…Ariana's exam, to correct"                        "$T/body" "admin/notat/$TID\""
lacks "…only Ariana's"                                       "$T/body" "Blend Hoxha"
TGID=$(SQL "SELECT id FROM term_grades WHERE student_id=$ARIANA AND class_subject_id=$CS AND term_id=$TERM_ID")
check "the term grades"                                      "200" "$(code $A "/admin/notat?lista=gjysmevjetori&klasa=$XII1")"
contains "…Ariana's"                                         "$T/body" "admin/notat/gjysmevjetori/$TGID\""
check "the correction page"                                  "200" "$(code $A /admin/notat/$TID)"
correct() { post $A /admin/notat/$TID /admin/notat/$TID "$@"; }
check "without a reason → 422"                               "422 " "$(correct --data-urlencode "grade=4")"
contains "…a reason is needed"                               "$T/body" "Shkruani arsyen e korrigjimit."
check "the same mark → 422"                                  "422 " "$(correct --data-urlencode "grade=5" --data-urlencode "reason=T13 Asgje")"
contains "…named"                                            "$T/body" "Kjo është nota e tanishme."
check "a reason over 150 characters → 422"                   "422 " "$(correct --data-urlencode "grade=4" --data-urlencode "reason=$(printf 'a%.0s' {1..151})")"
contains "…named"                                            "$T/body" "Arsyeja mund të ketë deri në 150 karaktere."
check "…the mark is as it was"                               "5|$TEACHER" "$(SQL "SELECT CONCAT(grade,'|',updated_by) FROM grades WHERE id=$TID")"
check "a 4, with the reason"                                 "302 /admin/notat/$TID" "$(correct --data-urlencode "grade=4" --data-urlencode "reason=T13 Pike te mbledhura gabim")"
check "…corrected, as the administrator's"                   "4|$ADMIN" "$(SQL "SELECT CONCAT(grade,'|',updated_by) FROM grades WHERE id=$TID")"
check "…logged with both marks and the reason"               "1" "$(SQL "SELECT COUNT(*) FROM activity_log WHERE id>$LOG_START AND action='grade.corrected' AND user_id=$ADMIN AND subject_type='grade' AND subject_id=$TID AND description LIKE '%: 5 % 4. Arsyeja: T13 Pike te mbledhura gabim'")"
check "…Ariana is notified"                                  "1|1" "$(unread $ARIANA)|$(unread $ARIANA "AND title LIKE 'Nota u korrigjua n% Matematik%' AND body LIKE '% T13 Testi i kapitullit 4 %: 4 %'")"
code $A /admin/notat/$TID >/dev/null
contains "…the administrator is told"                        "$T/body" "Nota u korrigjua nga 5 në 4. Ariana Gashi u njoftua."
contains "…the history keeps the reason"                     "$T/body" "T13 Pike te mbledhura gabim"
code $A "/admin/notat?klasa=$XII1&lenda=$CS&q=Ariana" >/dev/null
contains "…the list says so"                                 "$T/body" "Korrigjuar nga administrata"
code $M /mesimdhenesi/vleresimet/$ID >/dev/null
contains "the teacher's grid shows the 4"                    "$T/body" "name=\"grade\[$ARIANA\]\" value=\"4\""
check "Ariana's term grade: a 4, with the reason"            "302 /admin/notat/gjysmevjetori/$TGID" "$(post $A /admin/notat/gjysmevjetori/$TGID /admin/notat/gjysmevjetori/$TGID --data-urlencode "grade=4" --data-urlencode "reason=T13 Nota e gabuar ne ditar")"
check "…as the administrator's"                              "4|$ADMIN" "$(SQL "SELECT CONCAT(grade,'|',decided_by) FROM term_grades WHERE id=$TGID")"
check "…logged"                                              "1" "$(SQL "SELECT COUNT(*) FROM activity_log WHERE id>$LOG_START AND action='term_grade.corrected' AND user_id=$ADMIN AND subject_type='term_grade' AND subject_id=$TGID AND description LIKE '%: 5 % 4. Arsyeja: T13 Nota e gabuar ne ditar'")"
code $S "/nxenesi/notat?gjysmevjetori=$TERM" >/dev/null
check "Ariana's Notat shows the corrected term grade"        "4" "$(subject | grep -A1 'class="term-grade"' | grep -oE 'grade grade--[1-5]' | grep -oE '[1-5]')"
check "…and the overall average with it"                     "4,00" "$(grep -oE 'stat__value">[^<]*' "$T/body" | head -1 | sed 's/.*">//')"
check "an unknown mark → 404"                                "404" "$(code $A /admin/notat/999999)"
check "an unknown term grade → 404"                          "404" "$(code $A /admin/notat/gjysmevjetori/999999)"

echo; echo "== Who may =="
check "another teacher: the grade book → 404"                "404" "$(code $O "$BOOK")"
check "…a student's page → 404"                              "404" "$(code $O $PAGE)"
check "…the test → 404"                                      "404" "$(code $O /mesimdhenesi/vleresimet/$ID)"
check "…its results → 404"                                   "404 " "$(post $O /mesimdhenesi/vleresimet/$ID/rezultatet /mesimdhenesi/vleresimet --data-urlencode "grade[$ARIANA]=1")"
check "…a mark → 404"                                        "404" "$(code $O /mesimdhenesi/notat/$MID)"
check "…a new mark → 404"                                    "404 " "$(post $O "$BOOK/nota" /mesimdhenesi/vleresimet --data-urlencode "student_id=$ARIANA" --data-urlencode "grade=1" --data-urlencode "grade_type_id=$ORAL" --data-urlencode "graded_on=$ORAL_DAY")"
check "…term grades → 404"                                   "404 " "$(post $O "$BOOK/gjysmevjetori" /mesimdhenesi/vleresimet --data-urlencode "gjysmevjetori=$TERM" --data-urlencode "term_grade[$ARIANA]=1")"
check "the teacher: a student of another class → 404"        "404" "$(code $M /mesimdhenesi/klasat/$CS/nxenesit/$ERA)"
check "…an unknown test → 404"                               "404" "$(code $M /mesimdhenesi/vleresimet/999999)"
check "…an unknown mark → 404"                               "404" "$(code $M /mesimdhenesi/notat/999999)"
check "…corrections → 403"                                   "403" "$(code $M /admin/notat)"
check "…posting one → 403"                                   "403 " "$(post $M /admin/notat/$TID /mesimdhenesi/vleresimet --data-urlencode "grade=1" --data-urlencode "reason=T13 x")"
check "a student: the grade book → 403"                      "403" "$(code $S "$BOOK")"
check "…a test's page → 403"                                 "403" "$(code $S /mesimdhenesi/vleresimet/$ID)"
check "…corrections → 403"                                   "403" "$(code $S /admin/notat)"
check "the administrator: the grade book → 403"              "403" "$(code $A "$BOOK")"
check "without a token → 403"                                "403" "$(curl -s -o /dev/null -w '%{http_code}' -b $M -X POST "$B$BOOK/nota")"
check "…the marks are as they were"                          "4|3|4" "$(SQL "SELECT CONCAT((SELECT grade FROM grades WHERE id=$TID),'|',(SELECT grade FROM grades WHERE id=$MID),'|',(SELECT grade FROM term_grades WHERE id=$TGID))")"

echo; echo "== Odd addresses =="
check "Notat with ?gjysmevjetori[]= → 200"                   "200" "$(code $S "/nxenesi/notat?gjysmevjetori%5B%5D=1")"
check "the grade book with ?gjysmevjetori[]= → 200"          "200" "$(code $M "$BOOK?gjysmevjetori%5B%5D=2")"
check "an unknown term → the current one"                    "200" "$(code $M "$BOOK?gjysmevjetori=9")"
check "a new test with ?lenda[]= → 200"                      "200" "$(code $M "/mesimdhenesi/vleresimet/krijo?lenda%5B%5D=1")"
check "the corrections list with arrays → 200"               "200" "$(code $A "/admin/notat?q%5B%5D=a&klasa%5B%5D=1&lenda%5B%5D=2&gjysmevjetori%5B%5D=1&lista%5B%5D=gjysmevjetori&faqja%5B%5D=2")"

echo; echo "== Opening pages changes nothing =="
state() { SQL "SELECT CONCAT((SELECT COUNT(*) FROM grades),'|',(SELECT COUNT(*) FROM term_grades),'|',(SELECT COUNT(*) FROM assessments),'|',
                (SELECT COUNT(*) FROM notifications),'|',(SELECT COUNT(*) FROM notifications WHERE read_at IS NULL),'|',(SELECT COUNT(*) FROM activity_log))"; }
BEFORE=$(state)
for p in "$BOOK" "$PAGE" /mesimdhenesi/notat/$MID /mesimdhenesi/vleresimet/$ID /mesimdhenesi/vleresimet; do code $M "$p" >/dev/null; done
for p in /nxenesi/notat /nxenesi/vleresimet /nxenesi/lendet/$CS; do code $S "$p" >/dev/null; done
for p in /admin/notat /admin/notat/$TID /admin/notat/gjysmevjetori/$TGID; do code $A "$p" >/dev/null; done
check "opening the pages (GET) changes nothing"              "$BEFORE" "$(state)"

restore
check "after the test: no tests, no marks of its own"        "0|0" "$(SQL "SELECT CONCAT((SELECT COUNT(*) FROM assessments WHERE title LIKE 'T13 %'),'|',(SELECT COUNT(*) FROM grades WHERE title LIKE 'T13 %'))")"
check "…the demo's weights, notes and term grades are back"  "$DEMO" "$(snapshot)"
check "…nothing of it in the activity log"                   "0" "$(SQL "SELECT COUNT(*) FROM activity_log WHERE id > $LOG_START")"
check "…no saved copies left behind"                         "" "$(SQL "SHOW TABLES LIKE 't13_saved%'")"
echo; echo "RESULT: $pass passed, $fail failed"
rm -r "$T"
[ "$fail" -eq 0 ]
