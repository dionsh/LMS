#!/usr/bin/env bash
# End-to-end tests for submissions (T11): students hand in text and files,
# change them until the deadline, hand in late when the teacher accepts it,
# and again after work is returned; the teacher sees every student of the
# class in one table (handed in, late, missing) and opens what each handed in.
# Moments are set with ?tani= (development only). "Returned" and "reviewed"
# are set in the database here; T12 builds the teacher's side of them.
# Development database only; everything it changes is restored at the end.
#
#   bash tests/submissions_test.sh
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

restore() {
  # mysql.exe ends lines with \r\n: strip the \r, or every name but the last misses its file
  for f in $(SQL "SELECT sf.stored_name FROM submission_files sf JOIN submissions sb ON sb.id = sf.submission_id JOIN assignments a ON a.id = sb.assignment_id WHERE a.title LIKE 'T11 %'" | tr -d '\r'); do
    rm -f "$STORE/$f"
  done
  SQL "DELETE FROM notifications WHERE type = 'assignment.published' AND title LIKE '%T11 %';
       DELETE FROM submissions WHERE assignment_id IN (SELECT id FROM assignments WHERE title LIKE 'T11 %');
       DELETE FROM assignments WHERE title LIKE 'T11 %';"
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
section() { sed -n "/id=\"group-$1\"/,/<\/section>/p" "$T/body" > "$T/section"; }
sub() { SQL "SELECT $2 FROM submissions WHERE assignment_id=$1 AND student_id=$3"; }

"$PHP" -r '
$d = $argv[1];
file_put_contents("$d/zgjidhja.pdf", "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
file_put_contents("$d/foto.png", base64_decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=="));
file_put_contents("$d/shenime.txt", "Hapat e zgjidhjes: 1, 2, 3.\n");
file_put_contents("$d/script.php", "<?php echo 1;\n");
file_put_contents("$d/long.txt", str_repeat("a", 20001));
' "$(W "$T")"

XII1=$(SQL "SELECT id FROM classes WHERE grade_level=12 AND section=1 AND academic_year_id=$YEAR")
TEACHER=$(SQL "SELECT id FROM users WHERE username='prove.mesimdhenes'")
CS=$(SQL "SELECT id FROM class_subjects WHERE class_id=$XII1 AND teacher_id=$TEACHER")
HOMEWORK=$(SQL "SELECT id FROM grade_types WHERE code='homework'")
ARIANA=$(SQL "SELECT id FROM users WHERE username='ariana.gashi'")
BLEND=$(SQL "SELECT id FROM users WHERE username='blend.hoxha'")
STUDENTS=$(SQL "SELECT COUNT(*) FROM enrollments WHERE class_id=$XII1")
OTHER=$(SQL "SELECT u.id FROM class_subjects cs JOIN users u ON u.id=cs.teacher_id WHERE cs.class_id=$XII1 AND u.id<>$TEACHER AND u.status='active' ORDER BY (u.first_name='Demo') DESC, cs.id LIMIT 1")
OTHER_USER=$(SQL "SELECT username FROM users WHERE id=$OTHER")
"$PHP" -r 'require "app/bootstrap.php"; App\Models\User::updatePassword((int) $argv[1], "Prove-Tjeter-2026");' "$OTHER"
DUE=$(date -d '+5 days' +%Y-%m-%d)
AFTER="$(date -d "$DUE +1 day" +%Y-%m-%d)T10:00"
LATER="$(date -d "$DUE +2 days" +%Y-%m-%d)T10:00"

M="$T/teacher"; login $M prove.mesimdhenes Prove-Mesimdhenes-2026 >/dev/null
S="$T/ariana"; login $S ariana.gashi Nxenes-Demo-2026 >/dev/null
S3="$T/blend"; login $S3 blend.hoxha Nxenes-Demo-2026 >/dev/null
S2="$T/erion"; login $S2 erion.shala Nxenes-Demo-2026 >/dev/null
O="$T/other"; login $O "$OTHER_USER" Prove-Tjeter-2026 >/dev/null
A="$T/admin"; login $A prove.admin Prove-Admin-2026 >/dev/null

# Three assignments for XII-1 · Matematikë: late work accepted, not accepted, and a draft
new_assignment() { mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo --form-string "class_subject_id=$CS" --form-string "grade_type_id=$HOMEWORK" \
  --form-string "title=$1" --form-string "description=Zgjidhni ushtrimet." --form-string "due_date=$DUE" --form-string "due_time=23:59" "${@:2}" >/dev/null
  SQL "SELECT id FROM assignments WHERE title='$1'"; }
OPEN=$(new_assignment "T11 Ushtrimet e kapitullit 5" --form-string "allow_late=1" --form-string "veprimi=publiko")
STRICT=$(new_assignment "T11 Pa vonese" --form-string "veprimi=publiko")
DRAFT=$(new_assignment "T11 Ende skice" --form-string "allow_late=1" --form-string "veprimi=skice")
check "three assignments for the test"                       "published|published|draft" "$(SQL "SELECT GROUP_CONCAT(status ORDER BY id SEPARATOR '|') FROM assignments WHERE id IN ($OPEN,$STRICT,$DRAFT)")"

echo; echo "== Who may hand in =="
check "the student's page"                                   "200" "$(code $S /nxenesi/detyrat/$OPEN)"
contains "…has Dorëzimi juaj"                                "$T/body" 'id="submission-title">Dorëzimi juaj<'
contains "…with the form"                                    "$T/body" "/nxenesi/detyrat/$OPEN/dorezo"
contains "…and its button"                                   "$T/body" "Dorëzo detyrën"
check "handing in without a token is refused"                "403" "$(curl -s -o /dev/null -w '%{http_code}' -b $S -X POST $B/nxenesi/detyrat/$OPEN/dorezo)"
check "a student of another class → 404"                     "404 " "$(post $S2 /nxenesi/detyrat/$OPEN/dorezo /nxenesi/detyrat --data-urlencode "body=x")"
check "a draft → 404"                                        "404 " "$(post $S /nxenesi/detyrat/$DRAFT/dorezo /nxenesi/detyrat --data-urlencode "body=x")"
check "a teacher cannot hand in"                             "403 " "$(post $M /nxenesi/detyrat/$OPEN/dorezo /mesimdhenesi/detyrat --data-urlencode "body=x")"
check "…nothing was saved"                                   "0" "$(SQL "SELECT COUNT(*) FROM submissions WHERE assignment_id IN ($OPEN,$STRICT,$DRAFT)")"

echo; echo "== What is refused =="
FILES_BEFORE=$(stored)
check "nothing at all → 422"                                 "422 " "$(mpost $S /nxenesi/detyrat/$OPEN/dorezo /nxenesi/detyrat/$OPEN --form-string "body=")"
contains "…asks for an answer or a file"                     "$T/body" "Shkruani përgjigjen ose bashkëngjitni të paktën një skedar."
check "a .php file → 422"                                    "422 " "$(mpost $S /nxenesi/detyrat/$OPEN/dorezo /nxenesi/detyrat/$OPEN -F "files[]=@$(W $T/script.php)")"
contains "…named"                                            "$T/body" "“script.php” nuk lejohet"
contains "…and the files must be chosen again"               "$T/body" "zgjidhini përsëri"
SIX=(); for i in 1 2 3 4 5 6; do SIX+=(-F "files[]=@$(W $T/zgjidhja.pdf)"); done
check "six files → 422"                                      "422 " "$(mpost $S /nxenesi/detyrat/$OPEN/dorezo /nxenesi/detyrat/$OPEN "${SIX[@]}")"
contains "…at most five"                                     "$T/body" "deri në 5 skedarë"
check "an answer over 20 000 characters → 422"               "422 " "$(mpost $S /nxenesi/detyrat/$OPEN/dorezo /nxenesi/detyrat/$OPEN -F "body=<$(W $T/long.txt)")"
contains "…named"                                            "$T/body" "Përgjigja mund të ketë deri në 20"
check "…nothing was saved"                                   "0" "$(SQL "SELECT COUNT(*) FROM submissions WHERE assignment_id=$OPEN")"
check "…and no file was kept"                                "$FILES_BEFORE" "$(stored)"

echo; echo "== Handing in =="
R=$(mpost $S /nxenesi/detyrat/$OPEN/dorezo /nxenesi/detyrat/$OPEN --form-string "body=Zgjidhja e plote eshte ne skedar. <b>x</b>" -F "files[]=@$(W $T/zgjidhja.pdf)" -F "files[]=@$(W $T/foto.png)")
check "text and two files → back to the assignment"          "302 /nxenesi/detyrat/$OPEN" "$R"
check "…submitted, now"                                      "submitted|1" "$(SQL "SELECT CONCAT(status,'|',TIMESTAMPDIFF(SECOND,submitted_at,NOW()) BETWEEN -5 AND 60) FROM submissions WHERE assignment_id=$OPEN AND student_id=$ARIANA")"
SUB=$(sub $OPEN id $ARIANA)
check "…with both files, typed by their content"             "application/pdf,image/png" "$(SQL "SELECT GROUP_CONCAT(mime_type ORDER BY id) FROM submission_files WHERE submission_id=$SUB")"
check "…stored outside the web root"                         "$((FILES_BEFORE + 2))" "$(stored)"
code $S /nxenesi/detyrat/$OPEN >/dev/null
contains "the student is told"                               "$T/body" "Detyra u dorëzua."
contains "…sees when"                                        "$T/body" "E dorëzuat më "
contains "…sees the answer, escaped"                         "$T/body" "Zgjidhja e plote eshte ne skedar. &lt;b&gt;x&lt;/b&gt;"
PDF=$(SQL "SELECT MIN(id) FROM submission_files WHERE submission_id=$SUB")
PNG=$(SQL "SELECT MAX(id) FROM submission_files WHERE submission_id=$SUB")
contains "…and the files"                                    "$T/body" "/skedari/dorezim/$PDF"
contains "…may still change it"                              "$T/body" "Ndrysho dorëzimin"
check "…the state is E dorëzuar"                             'class="badge">E dorëzuar' "$(badge_of 'id="submission-title"')"
code $S /nxenesi/detyrat >/dev/null
section done
contains "the list has it under Të dorëzuara"                "$T/section" "T11 Ushtrimet e kapitullit 5"

echo; echo "== The teacher's table =="
check "the assignment's page"                                "200" "$(code $M /mesimdhenesi/detyrat/$OPEN)"
contains "…counts what came in"                              "$T/body" "1 nga $STUDENTS nxënës e kanë dorëzuar"
check "…Ariana handed in"                                    'class="badge badge--info">E dorëzuar' "$(badge_of 'Ariana Gashi')"
check "…Blend not yet"                                       'class="badge">Pa dorëzuar' "$(badge_of 'Blend Hoxha')"
contains "…a link to Ariana's work"                          "$T/body" "/mesimdhenesi/dorezimet/$SUB"
check "…every student of the class is a row"                 "$STUDENTS" "$(sed -n '/id="submissions-title"/,$p' $T/body | grep -c 'data-label="Nxënësi"')"
code $M "/mesimdhenesi/detyrat?lenda=$CS" >/dev/null
contains "the list counts it"                                "$T/body" "1 / $STUDENTS"
check "what Ariana handed in"                                "200" "$(code $M /mesimdhenesi/dorezimet/$SUB)"
contains "…her name"                                         "$T/body" 'page-header__title">Ariana Gashi<'
contains "…the answer, escaped"                              "$T/body" "&lt;b&gt;x&lt;/b&gt;"
contains "…and the files"                                    "$T/body" "/skedari/dorezim/$PNG"
check "another teacher → 404"                                "404" "$(code $O /mesimdhenesi/dorezimet/$SUB)"
check "a student → 403"                                      "403" "$(code $S /mesimdhenesi/dorezimet/$SUB)"
check "an unknown submission → 404"                          "404" "$(code $M /mesimdhenesi/dorezimet/999999)"

echo; echo "== Who may download what was handed in =="
curl -s -D "$T/headers" -o "$T/download" -b $S -c $S "$B/skedari/dorezim/$PDF"
check "the student who handed it in"                         "200" "$(head -1 $T/headers | cut -d' ' -f2)"
check "…the same bytes"                                      "same" "$(cmp -s $T/download $T/zgjidhja.pdf && echo same)"
contains "…as a download"                                    "$T/headers" "Content-Disposition: attachment"
check "the teacher"                                          "200" "$(code $M /skedari/dorezim/$PDF)"
check "the administrator"                                    "200" "$(code $A /skedari/dorezim/$PDF)"
check "a classmate → 404"                                    "404" "$(code $S3 /skedari/dorezim/$PDF)"
check "a student of another class → 404"                     "404" "$(code $S2 /skedari/dorezim/$PDF)"
check "another teacher → 404"                                "404" "$(code $O /skedari/dorezim/$PDF)"
check "a guest → sign-in page"                               "302" "$(curl -s -o /dev/null -w '%{http_code}' $B/skedari/dorezim/$PDF)"

echo; echo "== Changing it before the deadline =="
check "the form to change it"                                "200" "$(code $S "/nxenesi/detyrat/$OPEN?ndrysho=1")"
contains "…keeps the answer"                                 "$T/body" "Zgjidhja e plote eshte ne skedar."
contains "…lets a file be removed"                           "$T/body" "name=\"remove_files\[\]\" value=\"$PNG\""
contains "…hands in again"                                   "$T/body" "Dorëzo përsëri"
R=$(mpost $S /nxenesi/detyrat/$OPEN/dorezo /nxenesi/detyrat/$OPEN --form-string "body=Zgjidhja e korrigjuar." --form-string "remove_files[]=$PNG" -F "files[]=@$(W $T/shenime.txt)")
check "saved"                                                "302 /nxenesi/detyrat/$OPEN" "$R"
check "…the new answer"                                      "Zgjidhja e korrigjuar." "$(sub $OPEN body $ARIANA)"
check "…the photo off, the notes on"                         "application/pdf,text/plain" "$(SQL "SELECT GROUP_CONCAT(mime_type ORDER BY id) FROM submission_files WHERE submission_id=$SUB")"
check "…the photo gone from disk"                            "$((FILES_BEFORE + 2))" "$(stored)"
check "…still one submission"                                "1" "$(SQL "SELECT COUNT(*) FROM submissions WHERE assignment_id=$OPEN AND student_id=$ARIANA")"
code $S /nxenesi/detyrat/$OPEN >/dev/null
contains "…the student is told"                              "$T/body" "Dorëzimi u përditësua."
check "removing every file and the text → 422"               "422 " "$(mpost $S /nxenesi/detyrat/$OPEN/dorezo /nxenesi/detyrat/$OPEN --form-string "body=" --form-string "remove_files[]=$PDF" --form-string "remove_files[]=$(SQL "SELECT MAX(id) FROM submission_files WHERE submission_id=$SUB")")"
check "…nothing changed"                                     "2" "$(SQL "SELECT COUNT(*) FROM submission_files WHERE submission_id=$SUB")"

echo; echo "== After the deadline =="
code $S "/nxenesi/detyrat/$OPEN?tani=$AFTER" >/dev/null
contains "a submission can no longer be changed"             "$T/body" "Afati ka kaluar, prandaj dorëzimi nuk mund të ndryshohet më."
lacks "…no link to change it"                                "$T/body" "Ndrysho dorëzimin"
check "…changing it is refused"                              "302 /nxenesi/detyrat/$OPEN" "$(post $S "/nxenesi/detyrat/$OPEN/dorezo?tani=$AFTER" /nxenesi/detyrat/$OPEN --data-urlencode "body=Shume vone")"
check "…nothing changed"                                     "Zgjidhja e korrigjuar." "$(sub $OPEN body $ARIANA)"
code $S3 "/nxenesi/detyrat/$OPEN?tani=$AFTER" >/dev/null
contains "a classmate may still hand in, warned"             "$T/body" "Mund ta dorëzoni ende, por do të shënohet “Me vonesë”."
check "…hands in late"                                       "302 /nxenesi/detyrat/$OPEN" "$(mpost $S3 "/nxenesi/detyrat/$OPEN/dorezo?tani=$AFTER" /nxenesi/detyrat/$OPEN --form-string "body=Me vonese, por e plote.")"
check "…recorded at that moment"                             "$(date -d "$DUE +1 day" +%Y-%m-%d) 10:00:00" "$(sub $OPEN submitted_at $BLEND)"
code $S3 "/nxenesi/detyrat/$OPEN?tani=$AFTER" >/dev/null
contains "…told it is late"                                  "$T/body" "Detyra u dorëzua me vonesë."
check "…marked Me vonesë"                                    'class="badge badge--warning">Me vonesë' "$(badge_of 'id="submission-title"')"
code $M "/mesimdhenesi/detyrat/$OPEN?tani=$AFTER" >/dev/null
check "the teacher sees Blend late"                          'class="badge badge--warning">Me vonesë' "$(badge_of 'Blend Hoxha')"
contains "…and the others missing"                           "$T/body" "2 nga $STUDENTS nxënës e kanë dorëzuar · 1 me vonesë · $((STUDENTS - 2)) mungojnë"
check "…as Mungon"                                           'class="badge badge--danger">Mungon' "$(badge_of 'Diellza Morina')"
code $S "/nxenesi/detyrat/$STRICT?tani=$AFTER" >/dev/null
contains "no late work: the page says so"                    "$T/body" "Afati ka kaluar dhe kjo detyrë nuk pranon dorëzime me vonesë."
lacks "…without a form"                                      "$T/body" "/nxenesi/detyrat/$STRICT/dorezo"
check "…handing in is refused"                               "302 /nxenesi/detyrat/$STRICT" "$(post $S "/nxenesi/detyrat/$STRICT/dorezo?tani=$AFTER" /nxenesi/detyrat/$STRICT --data-urlencode "body=Provoj")"
check "…nothing saved"                                       "0" "$(SQL "SELECT COUNT(*) FROM submissions WHERE assignment_id=$STRICT")"
code $S "/nxenesi/detyrat?tani=$AFTER" >/dev/null
section missed
contains "…the list has it under Afati ka kaluar"            "$T/section" "T11 Pa vonese"

echo; echo "== Returned for revision =="
SQL "UPDATE submissions SET status='returned', feedback='Shtoni hapat e zgjidhjes per ushtrimin 3.', reviewed_by=$TEACHER, reviewed_at=NOW() WHERE id=$SUB"
code $S "/nxenesi/detyrat/$OPEN?tani=$LATER" >/dev/null
contains "the student is told"                               "$T/body" "Mësimdhënësi jua ktheu për përmirësim."
contains "…with the teacher's comment"                       "$T/body" "Shtoni hapat e zgjidhjes per ushtrimin 3."
contains "…and the form, after the deadline too"             "$T/body" "Dorëzo përsëri"
check "…marked Kthyer për përmirësim"                        'class="badge badge--warning">Kthyer për përmirësim' "$(badge_of 'id="submission-title"')"
code $S "/nxenesi/detyrat?tani=$LATER" >/dev/null
section todo
contains "…back under Në pritje"                             "$T/section" "T11 Ushtrimet e kapitullit 5"
check "handing it in again"                                  "302 /nxenesi/detyrat/$OPEN" "$(mpost $S "/nxenesi/detyrat/$OPEN/dorezo?tani=$LATER" /nxenesi/detyrat/$OPEN --form-string "body=Me hapat e shtuar.")"
check "…waits for the teacher again, late"                   "submitted|1" "$(SQL "SELECT CONCAT(sb.status,'|',sb.submitted_at > a.due_at) FROM submissions sb JOIN assignments a ON a.id=sb.assignment_id WHERE sb.id=$SUB")"
code $M "/mesimdhenesi/detyrat/$OPEN?tani=$LATER" >/dev/null
check "…the teacher sees it late"                            'class="badge badge--warning">Me vonesë' "$(badge_of 'Ariana Gashi')"

echo; echo "== Reviewed =="
SQL "UPDATE submissions SET status='reviewed', feedback='Shume mire.', reviewed_at=NOW() WHERE id=$SUB"
code $S /nxenesi/detyrat/$OPEN >/dev/null
contains "the student sees it was reviewed"                  "$T/body" "Mësimdhënësi e vlerësoi dorëzimin tuaj"
contains "…with the comment"                                 "$T/body" "Shume mire."
lacks "…and cannot change it"                                "$T/body" "Ndrysho dorëzimin"
check "…handing in again is refused"                         "302 /nxenesi/detyrat/$OPEN" "$(post $S /nxenesi/detyrat/$OPEN/dorezo /nxenesi/detyrat/$OPEN --data-urlencode "body=Edhe nje here")"
code $S /nxenesi/detyrat/$OPEN >/dev/null
contains "…with the reason"                                  "$T/body" "Detyra është vlerësuar, prandaj dorëzimi nuk ndryshon më."
check "…the work stays as it was"                            "Me hapat e shtuar." "$(sub $OPEN body $ARIANA)"

echo; echo "== Work handed in is kept =="
check "the teacher cannot delete the assignment"             "302 /mesimdhenesi/detyrat/$OPEN" "$(post $M /mesimdhenesi/detyrat/$OPEN/fshij /mesimdhenesi/detyrat/$OPEN)"
check "…it is still there, with its work"                    "1|2" "$(SQL "SELECT CONCAT(COUNT(DISTINCT a.id),'|',COUNT(sb.id)) FROM assignments a JOIN submissions sb ON sb.assignment_id=a.id WHERE a.id=$OPEN")"
COUNT=$(SQL "SELECT COUNT(*) FROM submissions")
code $S /nxenesi/detyrat/$OPEN >/dev/null; code $M /mesimdhenesi/detyrat/$OPEN >/dev/null; code $M /mesimdhenesi/dorezimet/$SUB >/dev/null
check "opening the pages (GET) changes nothing"              "$COUNT" "$(SQL "SELECT COUNT(*) FROM submissions")"

restore
check "after the test nothing is left on disk"              "$FILES_START" "$(stored)"
echo; echo "RESULT: $pass passed, $fail failed"
rm -r "$T"
[ "$fail" -eq 0 ]
