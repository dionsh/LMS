#!/usr/bin/env bash
# End-to-end test of the homework loop (W3, ARCHITECTURE §8) with reviewing
# (T12): the teacher publishes, the student hands in, the teacher returns it
# for revision with a comment, the student hands it in again, the teacher
# marks it (points suggest the mark) and changes their mind; the student is
# notified each time and sees the mark and the comment.
# Development database only; everything it changes is restored at the end.
#
#   bash tests/reviews_test.sh
cd "$(dirname "$0")/.." || exit 1
B="${BASE_URL:-http://localhost/lms-system}"
PHP="${PHP_BIN:-/c/xampp_ick/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp_ick/mysql/bin/mysql.exe}"
SQL() { "$MYSQL" -u root --default-character-set=utf8mb4 -N "${DB_NAME:-kuvendi_lms}" -e "$1"; }
# The activity log is kept as it was: what this run adds (the setup and clean-up included) is removed at exit, whatever happens
LOG_MARK=$(SQL "SELECT IFNULL(MAX(id), 0) FROM activity_log" | tr -d '\r')
trap 'SQL "DELETE FROM activity_log WHERE id > $LOG_MARK"' EXIT
YEAR="(SELECT id FROM academic_years WHERE is_current = 1)"
STORE=storage/uploads/submissions
OTHER=""; OTHER_USER=""
T12="(SELECT id FROM assignments WHERE title LIKE 'T12 %')"

restore() {
  for f in $(SQL "SELECT sf.stored_name FROM submission_files sf JOIN submissions sb ON sb.id = sf.submission_id WHERE sb.assignment_id IN $T12" | tr -d '\r'); do
    rm -f "$STORE/$f"
  done
  SQL "DELETE FROM notifications WHERE url IN (SELECT CONCAT('/nxenesi/detyrat/', id) FROM assignments WHERE title LIKE 'T12 %');
       DELETE FROM grades WHERE assignment_id IN $T12;
       DELETE FROM submissions WHERE assignment_id IN $T12;
       DELETE FROM assignments WHERE title LIKE 'T12 %';"
  if [ -n "$OTHER" ]; then
    SQL "UPDATE users SET password_hash = NULL, must_change_password = 1, last_login_at = NULL WHERE id = $OTHER;
         DELETE FROM login_attempts WHERE identifier = '$OTHER_USER';"
  fi
  "$PHP" database/demo/test-accounts.php > /dev/null
  "$PHP" database/demo/school.php > /dev/null
}
restore
FILES_START=$(find "$STORE" -type f ! -name .gitkeep | wc -l | tr -d " ")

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
           curl -s -o "$T/body" -w "%{http_code} %{redirect_url}" -b "$jar" -c "$jar" -F "_token=$t" "$@" "$B$path" | sed "s#$B##"; }
W()      { cygpath -w "$1"; }
stored() { find "$STORE" -type f ! -name .gitkeep | wc -l | tr -d ' '; }
badge_of() { sed -n "/$1/,\$p" "$T/body" | grep -o 'class="badge[^"]*">[^<]*' | head -1; }
grade_of() { sed -n "/$1/,\$p" "$T/body" | grep -oE 'class="grade grade--[1-5]"' | head -1 | grep -oE '[1-5]'; }
unread() { SQL "SELECT COUNT(*) FROM notifications WHERE user_id=$1 AND type='$2' AND url='/nxenesi/detyrat/$3' AND read_at IS NULL"; }

"$PHP" -r 'file_put_contents($argv[1] . "/zgjidhja.pdf", "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");' "$(W "$T")"
head -c 5100 /dev/zero | tr '\0' 'a' > "$T/long.txt"

XII1=$(SQL "SELECT id FROM classes WHERE grade_level=12 AND section=1 AND academic_year_id=$YEAR")
TEACHER=$(SQL "SELECT id FROM users WHERE username='prove.mesimdhenes'")
CS=$(SQL "SELECT id FROM class_subjects WHERE class_id=$XII1 AND teacher_id=$TEACHER")
HOMEWORK=$(SQL "SELECT id FROM grade_types WHERE code='homework'")
ARIANA=$(SQL "SELECT id FROM users WHERE username='ariana.gashi'")
BLEND=$(SQL "SELECT id FROM users WHERE username='blend.hoxha'")
ACTIVE_STUDENTS=$(SQL "SELECT COUNT(*) FROM enrollments en JOIN users u ON u.id=en.student_id AND u.status='active' WHERE en.class_id=$XII1")
OTHER=$(SQL "SELECT u.id FROM class_subjects cs JOIN users u ON u.id=cs.teacher_id WHERE cs.class_id=$XII1 AND u.id<>$TEACHER AND u.status='active' ORDER BY (u.first_name='Demo') DESC, cs.id LIMIT 1")
OTHER_USER=$(SQL "SELECT username FROM users WHERE id=$OTHER")
"$PHP" -r 'require "app/bootstrap.php"; App\Models\User::updatePassword((int) $argv[1], "Prove-Tjeter-2026");' "$OTHER"
DUE=$(date -d '+5 days' +%Y-%m-%d)

M="$T/teacher"; login $M prove.mesimdhenes Prove-Mesimdhenes-2026 >/dev/null
S="$T/ariana"; login $S ariana.gashi Nxenes-Demo-2026 >/dev/null
S3="$T/blend"; login $S3 blend.hoxha Nxenes-Demo-2026 >/dev/null
O="$T/other"; login $O "$OTHER_USER" Prove-Tjeter-2026 >/dev/null
A="$T/admin"; login $A prove.admin Prove-Admin-2026 >/dev/null

echo "== W3·1 The teacher sets the homework and publishes it =="
mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo --form-string "class_subject_id=$CS" --form-string "grade_type_id=$HOMEWORK" \
  --form-string "title=T12 Funksionet lineare" --form-string "description=Ndertoni grafiket e funksioneve te ushtrimit 4." \
  --form-string "due_date=$DUE" --form-string "due_time=23:59" --form-string "max_points=20" --form-string "allow_late=1" --form-string "veprimi=skice" >/dev/null
ID=$(SQL "SELECT id FROM assignments WHERE title='T12 Funksionet lineare'")
check "a draft, with 20 points"                              "draft|20.00" "$(SQL "SELECT CONCAT(status,'|',max_points) FROM assignments WHERE id=$ID")"
check "published from its page"                              "302 /mesimdhenesi/detyrat/$ID" "$(post $M /mesimdhenesi/detyrat/$ID/publiko /mesimdhenesi/detyrat/$ID)"
check "…every student of the class notified"                 "$ACTIVE_STUDENTS" "$(SQL "SELECT COUNT(*) FROM notifications WHERE type='assignment.published' AND url='/nxenesi/detyrat/$ID'")"

echo; echo "== W3·2 The student hands it in =="
code $S /nxenesi/detyrat >/dev/null
contains "Ariana finds it on Detyrat"                        "$T/body" "T12 Funksionet lineare"
check "…hands in text and a file"                            "302 /nxenesi/detyrat/$ID" "$(mpost $S /nxenesi/detyrat/$ID/dorezo /nxenesi/detyrat/$ID --form-string "body=Grafiket jane ne skedar." -F "files[]=@$(W $T/zgjidhja.pdf)")"
SUB=$(SQL "SELECT id FROM submissions WHERE assignment_id=$ID AND student_id=$ARIANA")
check "…E dorëzuar"                                          "submitted" "$(SQL "SELECT status FROM submissions WHERE id=$SUB")"

echo; echo "== W3·3 The teacher sees the class in one table =="
code $M /mesimdhenesi/detyrat/$ID >/dev/null
check "Ariana: handed in"                                    'class="badge badge--info">E dorëzuar' "$(badge_of 'Ariana Gashi')"
check "Blend: not yet"                                       'class="badge">Pa dorëzuar' "$(badge_of 'Blend Hoxha')"
contains "…a link to review Ariana's work"                   "$T/body" "/mesimdhenesi/dorezimet/$SUB\">Vlerëso"
check "the review page"                                      "200" "$(code $M /mesimdhenesi/dorezimet/$SUB)"
contains "…points out of 20"                                 "$T/body" 'data-max="20"'
contains "…the five marks"                                   "$T/body" 'name="grade" value="1"'
contains "…a comment"                                        "$T/body" "Komenti i mësimdhënësit"
contains "…mark it"                                          "$T/body" 'name="veprimi" value="vlereso"'
contains "…or send it back"                                  "$T/body" 'name="veprimi" value="kthe"'

echo; echo "== W3·4 Back for revision =="
check "sending it back without a comment → 422"              "422 " "$(post $M /mesimdhenesi/dorezimet/$SUB/vlereso /mesimdhenesi/dorezimet/$SUB --data-urlencode "veprimi=kthe")"
contains "…a comment is needed"                              "$T/body" "Shkruani çfarë duhet përmirësuar, që nxënësi ta dijë."
check "…still waiting"                                       "submitted" "$(SQL "SELECT status FROM submissions WHERE id=$SUB")"
check "with a comment"                                       "302 /mesimdhenesi/dorezimet/$SUB" "$(post $M /mesimdhenesi/dorezimet/$SUB/vlereso /mesimdhenesi/dorezimet/$SUB --data-urlencode "veprimi=kthe" --data-urlencode "feedback=Shtoni boshtet dhe shenjoni pikat ku grafiku pret boshtet. <i>Faleminderit</i>")"
check "…returned, with the comment and who"                  "returned|$TEACHER" "$(SQL "SELECT CONCAT(status,'|',reviewed_by) FROM submissions WHERE id=$SUB")"
check "…no mark"                                             "0" "$(SQL "SELECT COUNT(*) FROM grades WHERE assignment_id=$ID")"
check "…Ariana is notified"                                  "1" "$(unread $ARIANA submission.returned $ID)"
code $M /mesimdhenesi/dorezimet/$SUB >/dev/null
contains "…the teacher is told"                              "$T/body" "Detyra iu kthye për përmirësim nxënësit Ariana Gashi. U njoftua."
code $S /nxenesi/detyrat/$ID >/dev/null
contains "Ariana reads why"                                  "$T/body" "Mësimdhënësi jua ktheu për përmirësim."
contains "…the comment, escaped"                             "$T/body" "Shtoni boshtet dhe shenjoni pikat ku grafiku pret boshtet. &lt;i&gt;Faleminderit&lt;/i&gt;"
check "…marked Kthyer për përmirësim"                        'class="badge badge--warning">Kthyer për përmirësim' "$(badge_of 'id="submission-title"')"
check "…and hands it in again"                               "302 /nxenesi/detyrat/$ID" "$(mpost $S /nxenesi/detyrat/$ID/dorezo /nxenesi/detyrat/$ID --form-string "body=Grafiket me boshtet dhe pikat e prerjes.")"
check "…waiting for the teacher again"                       "submitted" "$(SQL "SELECT status FROM submissions WHERE id=$SUB")"
code $M /mesimdhenesi/detyrat/$ID >/dev/null
check "…the teacher's table says so"                         'class="badge badge--info">E dorëzuar' "$(badge_of 'Ariana Gashi')"

echo; echo "== W3·4 What a mark must be =="
check "no mark and no points → 422"                          "422 " "$(post $M /mesimdhenesi/dorezimet/$SUB/vlereso /mesimdhenesi/dorezimet/$SUB --data-urlencode "veprimi=vlereso")"
contains "…named"                                            "$T/body" "Zgjidhni notën (1–5)."
check "25 points of 20 → 422"                                "422 " "$(post $M /mesimdhenesi/dorezimet/$SUB/vlereso /mesimdhenesi/dorezimet/$SUB --data-urlencode "veprimi=vlereso" --data-urlencode "points=25")"
contains "…named"                                            "$T/body" "Shkruani pikët nga 0 deri në 20"
check "a mark of 7 → 422"                                    "422 " "$(post $M /mesimdhenesi/dorezimet/$SUB/vlereso /mesimdhenesi/dorezimet/$SUB --data-urlencode "veprimi=vlereso" --data-urlencode "grade=7")"
contains "…named"                                            "$T/body" "Nota duhet të jetë nga 1 deri në 5."
check "a comment over 5 000 characters → 422"               "422 " "$(post $M /mesimdhenesi/dorezimet/$SUB/vlereso /mesimdhenesi/dorezimet/$SUB --data-urlencode "veprimi=vlereso" --data-urlencode "grade=4" --data-urlencode "feedback@$(W $T/long.txt)")"
check "…nothing was marked"                                  "0|submitted" "$(SQL "SELECT CONCAT((SELECT COUNT(*) FROM grades WHERE assignment_id=$ID),'|',status) FROM submissions WHERE id=$SUB")"

echo; echo "== W3·4 The mark: points suggest it =="
check "17,5 points, no mark chosen"                          "302 /mesimdhenesi/dorezimet/$SUB" "$(post $M /mesimdhenesi/dorezimet/$SUB/vlereso /mesimdhenesi/dorezimet/$SUB --data-urlencode "veprimi=vlereso" --data-urlencode "points=17,5" --data-urlencode "feedback=Pune shume e mire.")"
check "…87,5 % gives a 4, with the points"                   "4|17.50" "$(SQL "SELECT CONCAT(grade,'|',points) FROM grades WHERE assignment_id=$ID AND student_id=$ARIANA")"
check "…as homework, in the first term, today, by the teacher" "homework|1|1|$TEACHER|$TEACHER" "$(SQL "SELECT CONCAT(gt.code,'|',t.sort_order,'|',g.graded_on=CURDATE(),'|',g.graded_by,'|',g.updated_by) FROM grades g JOIN grade_types gt ON gt.id=g.grade_type_id JOIN terms t ON t.id=g.term_id WHERE g.assignment_id=$ID AND g.student_id=$ARIANA")"
check "…in XII-1 · Matematikë"                               "$CS" "$(SQL "SELECT class_subject_id FROM grades WHERE assignment_id=$ID AND student_id=$ARIANA")"
check "…the work is E vlerësuar, with the comment"           "reviewed|Pune shume e mire." "$(SQL "SELECT CONCAT(status,'|',feedback) FROM submissions WHERE id=$SUB")"
check "…Ariana is notified"                                  "1" "$(unread $ARIANA submission.reviewed $ID)"
check "…with the mark"                                       "1" "$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id=$ARIANA AND type='submission.reviewed' AND url='/nxenesi/detyrat/$ID' AND title LIKE 'U vler%: T12 Funksionet lineare' AND body LIKE 'Matematik% nota 4 %'")"
code $M /mesimdhenesi/dorezimet/$SUB >/dev/null
contains "…the teacher is told"                              "$T/body" "Ariana Gashi mori notën 4 · Shumë mirë. U njoftua."
contains "…the page shows the mark"                          "$T/body" 'value="4" checked'
contains "…and the points"                                   "$T/body" "17,5 nga 20"

echo; echo "== W3·5 The student sees the mark and the comment =="
code $S /nxenesi/detyrat/$ID >/dev/null
check "E vlerësuar"                                          'class="badge badge--success">E vlerësuar' "$(badge_of 'id="submission-title"')"
contains "…the mark, large"                                  "$T/body" 'class="grade grade--lg grade--4">4<'
contains "…its word"                                         "$T/body" 'mark__word">Shumë mirë<'
contains "…the points"                                       "$T/body" "17,5 nga 20 pikë"
contains "…the teacher's comment"                            "$T/body" "Pune shume e mire."
lacks "…and no more changes"                                 "$T/body" "Ndrysho dorëzimin"
code $S /nxenesi/detyrat >/dev/null
check "the list shows the mark beside it"                    "4" "$(grade_of 'T12 Funksionet lineare')"
check "…under Të dorëzuara"                                  'class="badge badge--success">E vlerësuar' "$(badge_of 'T12 Funksionet lineare')"
code $S /nxenesi/lendet/$CS >/dev/null
check "…and on the subject's page"                           "4" "$(grade_of 'T12 Funksionet lineare')"

echo; echo "== The teacher changes their mind =="
check "a 5 for the same points"                              "302 /mesimdhenesi/dorezimet/$SUB" "$(post $M /mesimdhenesi/dorezimet/$SUB/vlereso /mesimdhenesi/dorezimet/$SUB --data-urlencode "veprimi=vlereso" --data-urlencode "points=17,5" --data-urlencode "grade=5" --data-urlencode "feedback=Pune shume e mire.")"
check "…the chosen mark counts, not the suggestion"          "5|17.50" "$(SQL "SELECT CONCAT(grade,'|',points) FROM grades WHERE assignment_id=$ID AND student_id=$ARIANA")"
check "…still one mark"                                      "1" "$(SQL "SELECT COUNT(*) FROM grades WHERE assignment_id=$ID")"
check "…still one unread notification, brought up to date"   "1|1" "$(SQL "SELECT CONCAT(COUNT(*),'|',SUM(body LIKE '%nota 5 %')) FROM notifications WHERE user_id=$ARIANA AND type='submission.reviewed' AND url='/nxenesi/detyrat/$ID'")"
code $M /mesimdhenesi/dorezimet/$SUB >/dev/null
contains "…the teacher is told the new mark"                 "$T/body" "Ariana Gashi mori notën 5 · Shkëlqyeshëm. U njoftua."
code $M /mesimdhenesi/detyrat/$ID >/dev/null
check "the class table shows E vlerësuar"                    'class="badge badge--success">E vlerësuar' "$(badge_of 'Ariana Gashi')"
check "…with the 5"                                          "5" "$(grade_of 'Ariana Gashi')"

echo; echo "== Who may review =="
check "another teacher → 404"                                "404 " "$(post $O /mesimdhenesi/dorezimet/$SUB/vlereso /mesimdhenesi/detyrat --data-urlencode "veprimi=vlereso" --data-urlencode "grade=1")"
check "…their page too"                                      "404" "$(code $O /mesimdhenesi/dorezimet/$SUB)"
check "a student → 403"                                      "403 " "$(post $S /mesimdhenesi/dorezimet/$SUB/vlereso /nxenesi/detyrat --data-urlencode "veprimi=vlereso" --data-urlencode "grade=5")"
check "the administrator → 403 (corrects under /admin/notat)"   "403 " "$(post $A /mesimdhenesi/dorezimet/$SUB/vlereso /admin --data-urlencode "veprimi=vlereso" --data-urlencode "grade=1")"
check "without a token → 403"                                "403" "$(curl -s -o /dev/null -w '%{http_code}' -b $M -X POST $B/mesimdhenesi/dorezimet/$SUB/vlereso)"
check "an unknown submission → 404"                          "404 " "$(post $M /mesimdhenesi/dorezimet/999999/vlereso /mesimdhenesi/detyrat --data-urlencode "veprimi=vlereso" --data-urlencode "grade=1")"
check "…the mark is unchanged"                               "5" "$(SQL "SELECT grade FROM grades WHERE assignment_id=$ID AND student_id=$ARIANA")"

echo; echo "== A mark goes to the term of the deadline =="
mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo --form-string "class_subject_id=$CS" --form-string "grade_type_id=$HOMEWORK" \
  --form-string "title=T12 Projekti i shkurtit" --form-string "description=Projekt per gjysmevjetorin e dyte." \
  --form-string "due_date=2027-02-10" --form-string "due_time=23:59" --form-string "allow_late=1" --form-string "veprimi=publiko" >/dev/null
FEB=$(SQL "SELECT id FROM assignments WHERE title='T12 Projekti i shkurtit'")
mpost $S3 /nxenesi/detyrat/$FEB/dorezo /nxenesi/detyrat/$FEB --form-string "body=Projekti im." >/dev/null
FEB_SUB=$(SQL "SELECT id FROM submissions WHERE assignment_id=$FEB AND student_id=$BLEND")
code $M /mesimdhenesi/dorezimet/$FEB_SUB >/dev/null
lacks "no points scale: no points field"                     "$T/body" 'data-points'
check "a 3, without points"                                  "302 /mesimdhenesi/dorezimet/$FEB_SUB" "$(post $M /mesimdhenesi/dorezimet/$FEB_SUB/vlereso /mesimdhenesi/dorezimet/$FEB_SUB --data-urlencode "veprimi=vlereso" --data-urlencode "grade=3")"
check "…filed in the second term"                            "3|2|NULL" "$(SQL "SELECT CONCAT(g.grade,'|',t.sort_order,'|',IFNULL(g.points,'NULL')) FROM grades g JOIN terms t ON t.id=g.term_id WHERE g.assignment_id=$FEB")"

echo; echo "== The marked work is kept =="
check "the assignment cannot be deleted"                     "302 /mesimdhenesi/detyrat/$ID" "$(post $M /mesimdhenesi/detyrat/$ID/fshij /mesimdhenesi/detyrat/$ID)"
check "…it is still there, with its mark"                    "1|1" "$(SQL "SELECT CONCAT(COUNT(*),'|',(SELECT COUNT(*) FROM grades WHERE assignment_id=$ID)) FROM assignments WHERE id=$ID")"
GRADES=$(SQL "SELECT COUNT(*) FROM grades"); NOTES=$(SQL "SELECT COUNT(*) FROM notifications")
code $M /mesimdhenesi/dorezimet/$SUB >/dev/null; code $S /nxenesi/detyrat/$ID >/dev/null; code $S /nxenesi/detyrat >/dev/null
check "opening the pages (GET) changes nothing"              "$GRADES|$NOTES" "$(SQL "SELECT CONCAT((SELECT COUNT(*) FROM grades),'|',(SELECT COUNT(*) FROM notifications))")"

restore
check "after the test nothing is left on disk"              "$FILES_START" "$(stored)"
echo; echo "RESULT: $pass passed, $fail failed"
rm -r "$T"
[ "$fail" -eq 0 ]
