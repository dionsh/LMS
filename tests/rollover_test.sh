#!/usr/bin/env bash
# The end of the school year (W8, T23): the next year is added through its
# form; its plan shows what moving the classes will do, and nothing changes
# until the button is pressed; the classes move one grade up into it — with
# their stream, homeroom teacher, the next grade's subjects (a subject kept
# keeps its teacher) and their active students — the highest grade finishing
# school (accounts closed when asked); it is done once only; the old year
# goes on unchanged until the new one is made current, and after that it
# stays as it was: teachers change nothing of it, the administrator neither
# corrects its marks nor edits its classes. Who may.
# Development database only; everything it adds or changes is put back.
#
#   bash tests/rollover_test.sh
cd "$(dirname "$0")/.." || exit 1
B="${BASE_URL:-http://localhost/lms-system}"
PHP="${PHP_BIN:-/c/xampp_ick/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp_ick/mysql/bin/mysql.exe}"
SQL() { "$MYSQL" -u root --default-character-set=utf8mb4 -N "${DB_NAME:-kuvendi_lms}" -e "$1" | tr -d '\r'; }
LOG_MARK=$(SQL "SELECT IFNULL(MAX(id), 0) FROM activity_log")
Y1=$(SQL "SELECT id FROM academic_years WHERE is_current = 1")
NEXT_NAME=$(SQL "SELECT CONCAT(YEAR(starts_on) + 1, '/', YEAR(starts_on) + 2) FROM academic_years WHERE id = $Y1")
if [ -n "$(SQL "SELECT id FROM academic_years WHERE name = '$NEXT_NAME'")" ] && [ -z "$(SQL "SHOW TABLES LIKE 't23_graduates'")" ]; then
  echo "The year $NEXT_NAME exists already in this database: the test only runs where it does not."; exit 1
fi

restore() {
  SQL "UPDATE academic_years SET is_current = (id = $Y1);"
  for Y2 in $(SQL "SELECT id FROM academic_years WHERE name = '$NEXT_NAME'"); do
    SQL "DELETE FROM enrollments WHERE academic_year_id = $Y2;
         DELETE FROM schedule_entries WHERE class_id IN (SELECT id FROM classes WHERE academic_year_id = $Y2);
         DELETE FROM class_subjects WHERE class_id IN (SELECT id FROM classes WHERE academic_year_id = $Y2);
         DELETE FROM classes WHERE academic_year_id = $Y2;
         DELETE FROM academic_years WHERE id = $Y2;"
  done
  if [ -n "$(SQL "SHOW TABLES LIKE 't23_graduates'")" ]; then
    SQL "UPDATE users SET status = 'active' WHERE id IN (SELECT id FROM t23_graduates); DROP TABLE t23_graduates;"
  fi
  SQL "DELETE FROM activity_log WHERE id > $LOG_MARK"
  "$PHP" database/demo/test-accounts.php > /dev/null
}
trap restore EXIT
restore
# The students who finish school this year, whose accounts the rollover closes: opened again at the end
SQL "CREATE TABLE t23_graduates AS SELECT u.id FROM enrollments en JOIN classes c ON c.id = en.class_id JOIN users u ON u.id = en.student_id
     WHERE en.academic_year_id = $Y1 AND c.grade_level = (SELECT MAX(level) FROM grade_levels) AND u.status = 'active';"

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

TEACHER=$(SQL "SELECT id FROM users WHERE username = 'prove.mesimdhenes'")
DEA=$(SQL "SELECT id FROM users WHERE username = 'dea.hasani'")
ERION=$(SQL "SELECT id FROM users WHERE username = 'erion.shala'")
ARIANA=$(SQL "SELECT id FROM users WHERE username = 'ariana.gashi'")
X13=$(SQL "SELECT class_id FROM enrollments WHERE student_id = $DEA AND academic_year_id = $Y1")
X13_SECTION=$(SQL "SELECT section FROM classes WHERE id = $X13")
X13_GRADE=$(SQL "SELECT grade_level FROM classes WHERE id = $X13")
MATH=$(SQL "SELECT id FROM subjects WHERE name LIKE 'Matematik_' LIMIT 1")
OLD_CS=$(SQL "SELECT id FROM class_subjects WHERE class_id = $X13 AND subject_id = $MATH")
OLD_MATH_TEACHER=$(SQL "SELECT teacher_id FROM class_subjects WHERE id = $OLD_CS")
OLD_HOMEROOM=$(SQL "SELECT IFNULL(homeroom_teacher_id, 'NULL') FROM classes WHERE id = $X13")
OLD_HW=$(SQL "SELECT a.id FROM assignments a JOIN class_subjects cs ON cs.id = a.class_subject_id JOIN classes c ON c.id = cs.class_id
              WHERE c.academic_year_id = $Y1 AND cs.teacher_id = $TEACHER ORDER BY a.id LIMIT 1")
OLD_MARK=$(SQL "SELECT g.id FROM grades g JOIN terms t ON t.id = g.term_id WHERE t.academic_year_id = $Y1 ORDER BY g.id LIMIT 1")
MOVING=$(SQL "SELECT COUNT(*) FROM classes WHERE academic_year_id = $Y1 AND grade_level < (SELECT MAX(level) FROM grade_levels)")
MOVING_STUDENTS=$(SQL "SELECT COUNT(*) FROM enrollments en JOIN classes c ON c.id = en.class_id JOIN users u ON u.id = en.student_id
                       WHERE en.academic_year_id = $Y1 AND c.grade_level < (SELECT MAX(level) FROM grade_levels) AND u.status = 'active'")
GRADUATES=$(SQL "SELECT COUNT(*) FROM t23_graduates")
NEXT_START=$(SQL "SELECT DATE_ADD(starts_on, INTERVAL 1 YEAR) FROM academic_years WHERE id = $Y1")

A="$T/admin";   login $A prove.admin Prove-Admin-2026 >/dev/null
M="$T/teacher"; login $M prove.mesimdhenes Prove-Mesimdhenes-2026 >/dev/null
S="$T/student"; login $S dea.hasani Nxenes-Demo-2026 >/dev/null

echo "== The next year, and the plan =="
check "the year $NEXT_NAME is added" "302 /admin/vitet-shkollore" "$(post $A /admin/vitet-shkollore/shto /admin/vitet-shkollore \
      --data-urlencode "name=$NEXT_NAME" --data-urlencode "starts_on=$NEXT_START" --data-urlencode "ends_on=$(SQL "SELECT DATE_ADD(ends_on, INTERVAL 1 YEAR) FROM academic_years WHERE id = $Y1")" \
      --data-urlencode "term1_starts_on=$NEXT_START" --data-urlencode "term1_ends_on=$(SQL "SELECT DATE_ADD(ends_on, INTERVAL 1 YEAR) FROM terms WHERE academic_year_id = $Y1 AND sort_order = 1")" \
      --data-urlencode "term2_starts_on=$(SQL "SELECT DATE_ADD(starts_on, INTERVAL 1 YEAR) FROM terms WHERE academic_year_id = $Y1 AND sort_order = 2")" \
      --data-urlencode "term2_ends_on=$(SQL "SELECT DATE_ADD(ends_on, INTERVAL 1 YEAR) FROM terms WHERE academic_year_id = $Y1 AND sort_order = 2")")"
Y2=$(SQL "SELECT id FROM academic_years WHERE name = '$NEXT_NAME'")
check "  not current" "0" "$(SQL "SELECT is_current FROM academic_years WHERE id = $Y2")"
check "the years page" 200 "$(code $A /admin/vitet-shkollore)"
contains "  offers to move the classes into it" "$T/body" "/admin/vitet-shkollore/$Y2/kalimi"
lacks "  and not into the current year" "$T/body" "/admin/vitet-shkollore/$Y1/kalimi"
check "the plan" 200 "$(code $A /admin/vitet-shkollore/$Y2/kalimi)"
contains "  every class one grade up" "$T/body" "<span class=\"stat__value\">$MOVING</span>"
contains "  with its active students" "$T/body" "<span class=\"stat__value\">$MOVING_STUDENTS</span>"
contains "  the twelfth grades finish school" "$T/body" "<span class=\"stat__value\">$GRADUATES</span>"
contains "  X-13 becomes XI-13" "$T/body" "X-$X13_SECTION → XI-$X13_SECTION"
contains "  closing the graduates' accounts is offered, ticked" "$T/body" 'name="mbyll_maturantet" value="1" checked'
contains "  pressing the button asks first" "$T/body" "data-confirm=\"Të kalojnë klasat në vitin $NEXT_NAME?\""
check "  nothing has changed yet" "0" "$(SQL "SELECT COUNT(*) FROM classes WHERE academic_year_id = $Y2")"
check "a plan into the current year itself" 200 "$(code $A /admin/vitet-shkollore/$Y1/kalimi)"
contains "  is refused" "$T/body" 'Klasat kalojnë vetëm në një vit shkollor që vjen pas vitit'
lacks "  without a button" "$T/body" 'name="mbyll_maturantet"'
check "a teacher gets 403" 403 "$(code $M /admin/vitet-shkollore/$Y2/kalimi)"
check "a student gets 403" 403 "$(code $S /admin/vitet-shkollore/$Y2/kalimi)"
check "moving without the token → 403" 403 "$(curl -s -o /dev/null -w '%{http_code}' -b $A -c $A --data 'mbyll_maturantet=1' "$B/admin/vitet-shkollore/$Y2/kalimi")"
check "  still nothing changed" "0" "$(SQL "SELECT COUNT(*) FROM classes WHERE academic_year_id = $Y2")"

echo "== Moving the classes =="
check "the classes move" "302 /admin/vitet-shkollore" "$(post $A /admin/vitet-shkollore/$Y2/kalimi /admin/vitet-shkollore/$Y2/kalimi --data-urlencode "mbyll_maturantet=1")"
code $A /admin/vitet-shkollore >/dev/null
contains "  the page says what was done" "$T/body" "Klasat kaluan në vitin $NEXT_NAME: $MOVING klasa, $MOVING_STUDENTS nxënës"
check "  the new year has them" "$MOVING" "$(SQL "SELECT COUNT(*) FROM classes WHERE academic_year_id = $Y2")"
check "  no class of the highest grade is carried" "0" "$(SQL "SELECT COUNT(*) FROM classes WHERE academic_year_id = $Y2 AND grade_level > (SELECT MAX(level) FROM grade_levels)")"
NEW13=$(SQL "SELECT id FROM classes WHERE academic_year_id = $Y2 AND grade_level = $((X13_GRADE + 1)) AND section = $X13_SECTION")
check "  X-13's class is XI-13" "yes" "$([ -n "$NEW13" ] && echo yes || echo no)"
check "  in the next grade's shift" "$(SQL "SELECT shift FROM grade_levels WHERE level = $((X13_GRADE + 1))")" "$(SQL "SELECT shift FROM classes WHERE id = $NEW13")"
check "  with its homeroom teacher" "$OLD_HOMEROOM" "$(SQL "SELECT IFNULL(homeroom_teacher_id, 'NULL') FROM classes WHERE id = $NEW13")"
check "  and the next grade's subjects" "$(SQL "SELECT COUNT(*) FROM grade_subjects WHERE grade_level = $((X13_GRADE + 1))")" "$(SQL "SELECT COUNT(*) FROM class_subjects WHERE class_id = $NEW13")"
check "  Matematikë keeps its teacher" "$OLD_MATH_TEACHER" "$(SQL "SELECT teacher_id FROM class_subjects WHERE class_id = $NEW13 AND subject_id = $MATH")"
check "  no room and no timetable yet" "0 0" "$(SQL "SELECT COUNT(*) FROM classes WHERE academic_year_id = $Y2 AND home_room_id IS NOT NULL") $(SQL "SELECT COUNT(*) FROM schedule_entries se JOIN classes c ON c.id = se.class_id WHERE c.academic_year_id = $Y2")"
check "Dea is in XI-$X13_SECTION next year" "$NEW13" "$(SQL "SELECT class_id FROM enrollments WHERE student_id = $DEA AND academic_year_id = $Y2")"
check "  and still in X-$X13_SECTION this year" "$X13" "$(SQL "SELECT class_id FROM enrollments WHERE student_id = $DEA AND academic_year_id = $Y1")"
check "Erion (XI) is in a twelfth grade next year" "12" "$(SQL "SELECT c.grade_level FROM enrollments en JOIN classes c ON c.id = en.class_id WHERE en.student_id = $ERION AND en.academic_year_id = $Y2")"
check "every active student moved" "$MOVING_STUDENTS" "$(SQL "SELECT COUNT(*) FROM enrollments WHERE academic_year_id = $Y2")"
check "Ariana (XII) finishes school: no class next year" "0" "$(SQL "SELECT COUNT(*) FROM enrollments WHERE student_id = $ARIANA AND academic_year_id = $Y2")"
check "  her account is closed" "inactive" "$(SQL "SELECT status FROM users WHERE id = $ARIANA")"
check "  as are all the graduates'" "$GRADUATES" "$(SQL "SELECT COUNT(*) FROM users WHERE id IN (SELECT id FROM t23_graduates) AND status = 'inactive'")"
check "logged once" "1" "$(SQL "SELECT COUNT(*) FROM activity_log WHERE id > $LOG_MARK AND action = 'year.rollover'")"
contains "  with what was done" <(SQL "SELECT description FROM activity_log WHERE id > $LOG_MARK AND action = 'year.rollover'") "Kaloi klasat e vitit"
check "this year is still the current one" "1" "$(SQL "SELECT is_current FROM academic_years WHERE id = $Y1")"
check "  Dea's Paneli still shows X-$X13_SECTION" 200 "$(code $S /nxenesi)"
contains "  " "$T/body" "Klasa X-$X13_SECTION"
check "moving again is refused" "302 /admin/vitet-shkollore/$Y2/kalimi" "$(post $A /admin/vitet-shkollore/$Y2/kalimi /admin/vitet-shkollore/$Y2/kalimi --data-urlencode "mbyll_maturantet=1")"
code $A /admin/vitet-shkollore/$Y2/kalimi >/dev/null
contains "  says why" "$T/body" "ka tashmë klasa: kalimi bëhet vetëm një herë"
check "  nothing was added" "$MOVING" "$(SQL "SELECT COUNT(*) FROM classes WHERE academic_year_id = $Y2")"

echo "== The new year current: the old one stays as it was =="
check "the new year made current" "302 /admin/vitet-shkollore" "$(post $A /admin/vitet-shkollore/$Y2/aktual /admin/vitet-shkollore)"
check "Dea's Paneli shows XI-$X13_SECTION" 200 "$(code $S /nxenesi)"
contains "  " "$T/body" "Klasa XI-$X13_SECTION"
NEW_CS=$(SQL "SELECT id FROM class_subjects WHERE class_id = $NEW13 AND subject_id = $MATH")
if [ "$OLD_MATH_TEACHER" = "$TEACHER" ]; then
  check "the teacher's new class" 200 "$(code $M /mesimdhenesi/klasat/$NEW_CS)"
fi
check "the teacher's class of last year → 404" 404 "$(code $M /mesimdhenesi/klasat/$OLD_CS)"
[ -n "$OLD_HW" ] && check "  last year's homework → 404" 404 "$(code $M /mesimdhenesi/detyrat/$OLD_HW)"
[ -n "$OLD_HW" ] && check "  and its page for changes → 404" 404 "$(code $M /mesimdhenesi/detyrat/$OLD_HW/ndrysho)"
check "the administrator: last year's class → 404" 404 "$(code $A /admin/klasat/$X13)"
check "  its timetable → 404" 404 "$(code $A /admin/orari/klasa/$X13)"
check "  this year's class" 200 "$(code $A /admin/klasat/$NEW13)"
[ -n "$OLD_MARK" ] && check "  last year's mark is no longer corrected → 404" 404 "$(code $A /admin/notat/$OLD_MARK)"
check "  the homework of last year can still be looked at" 200 "$(code $A /admin/detyrat/$OLD_HW)"
check "back to the old year as current" "302 /admin/vitet-shkollore" "$(post $A /admin/vitet-shkollore/$Y1/aktual /admin/vitet-shkollore)"
check "  the teacher's homework opens again" 200 "$(code $M /mesimdhenesi/detyrat/$OLD_HW)"
check "  and the next year's classes can be prepared" 200 "$(code $A /admin/klasat/$NEW13)"

restore
trap - EXIT
rm -rf "$T"
check "everything put back: the year is gone, the graduates' accounts open" "0 active" "$(SQL "SELECT COUNT(*) FROM academic_years WHERE name = '$NEXT_NAME'") $(SQL "SELECT status FROM users WHERE id = $ARIANA")"
echo
echo "Passed: $pass  Failed: $fail"
[ "$fail" -eq 0 ]
