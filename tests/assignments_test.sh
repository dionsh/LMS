#!/usr/bin/env bash
# End-to-end tests for assignments (T10): the teacher creates homework with
# materials, saves it as a draft, edits it, publishes it, takes it back and
# deletes it; the class's students see what is published (on Detyrat, on its
# page and on the subject's page); files go only to those allowed; everyone
# else gets 404. Moments are set with ?tani= (development only).
# Development database only; everything it changes is restored at the end.
#
#   bash tests/assignments_test.sh
cd "$(dirname "$0")/.." || exit 1
B="${BASE_URL:-http://localhost/lms-system}"
PHP="${PHP_BIN:-/c/xampp_ick/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp_ick/mysql/bin/mysql.exe}"
SQL() { "$MYSQL" -u root --default-character-set=utf8mb4 -N "${DB_NAME:-kuvendi_lms}" -e "$1"; }
# The activity log is kept as it was: what this run adds (the setup and clean-up included) is removed at exit, whatever happens
LOG_MARK=$(SQL "SELECT IFNULL(MAX(id), 0) FROM activity_log" | tr -d '\r')
trap 'SQL "DELETE FROM activity_log WHERE id > $LOG_MARK"' EXIT
YEAR="(SELECT id FROM academic_years WHERE is_current = 1)"
STORE=storage/uploads/assignments
OTHER=""; OTHER_USER=""; CS=""; TEACHER=""

restore() {
  # mysql.exe ends lines with \r\n: strip the \r, or every name but the last misses its file
  for f in $(SQL "SELECT af.stored_name FROM assignment_files af JOIN assignments a ON a.id = af.assignment_id WHERE a.title LIKE 'T10 %'" | tr -d '\r'); do
    rm -f "$STORE/$f"
  done
  SQL "DELETE FROM notifications WHERE type = 'assignment.published' AND title LIKE '%T10 %';
       DELETE FROM submissions WHERE assignment_id IN (SELECT id FROM assignments WHERE title LIKE 'T10 %');
       DELETE FROM assignments WHERE title LIKE 'T10 %';"
  if [ -n "$OTHER" ]; then
    SQL "UPDATE users SET password_hash = NULL, must_change_password = 1, last_login_at = NULL WHERE id = $OTHER;
         DELETE FROM login_attempts WHERE identifier = '$OTHER_USER';"
  fi
  if [ -n "$CS" ] && [ -n "$TEACHER" ]; then SQL "UPDATE class_subjects SET teacher_id = $TEACHER WHERE id = $CS"; fi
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
# multipart (files); text fields go with --form-string so "<" or "@" are never read as files
mpost()  { local jar=$1 path=$2 page=$3; shift 3; local t; t=$(token "$jar" "$page")
           curl -s -o "$T/body" -w "%{http_code} %{redirect_url}" -b "$jar" -c "$jar" -F "_token=$t" "$@" "$B$path" | sed "s#$B##"; }
W()      { cygpath -w "$1"; }                       # curl.exe needs Windows paths for @file
stored() { find "$STORE" -type f ! -name .gitkeep | wc -l | tr -d ' '; }
# The part of the last page about one thing, so other (sample) assignments never count:
section() { sed -n "/id=\"group-$1\"/,/<\/section>/p" "$T/body" > "$T/section"; }    # a group of the student's list
badge_of() { sed -n "/$1/,\$p" "$T/body" | grep -o 'class="badge[^"]*">[^<]*' | head -1; } # the first badge after a title
item_of() { sed -n "/$1/,/<\/li>/p" "$T/body" > "$T/item"; }                          # a list item from its title on
unread() { SQL "SELECT COUNT(*) FROM notifications WHERE type = 'assignment.published' AND url = '/nxenesi/detyrat/$1' AND read_at IS NULL"; }

# Test files: real ones, a script with a PDF's name, a page with a text file's name, an empty one, a too-large one
"$PHP" -r '
$d = $argv[1];
file_put_contents("$d/material.pdf", "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
file_put_contents("$d/foto.png", base64_decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=="));
file_put_contents("$d/shenime.txt", "Shenime per detyren: kapitulli 3, ushtrimet 1-10.\n");
file_put_contents("$d/fake.pdf", "<?php echo \"hello\"; ?>\n");
file_put_contents("$d/page.txt", "<!doctype html><html><body><p>Hello</p></body></html>\n");
file_put_contents("$d/script.php", "<?php echo 1;\n");
file_put_contents("$d/empty.pdf", "");
$big = fopen("$d/big.pdf", "w"); fwrite($big, "%PDF-1.4\n" . str_repeat("0", 10 * 1024 * 1024 + 64)); fclose($big);
' "$(W "$T")"

XII1=$(SQL "SELECT id FROM classes WHERE grade_level=12 AND section=1 AND academic_year_id=$YEAR")
XI5=$(SQL "SELECT id FROM classes WHERE grade_level=11 AND section=5 AND academic_year_id=$YEAR")
TEACHER=$(SQL "SELECT id FROM users WHERE username='prove.mesimdhenes'")
CS=$(SQL "SELECT id FROM class_subjects WHERE class_id=$XII1 AND teacher_id=$TEACHER")
CS_XI5=$(SQL "SELECT id FROM class_subjects WHERE class_id=$XI5 AND teacher_id=$TEACHER")
CS_NOT_MINE=$(SQL "SELECT id FROM class_subjects WHERE class_id=$XII1 AND (teacher_id IS NULL OR teacher_id<>$TEACHER) LIMIT 1")
CS_XI5_OTHER=$(SQL "SELECT id FROM class_subjects WHERE class_id=$XI5 AND (teacher_id IS NULL OR teacher_id<>$TEACHER) LIMIT 1")
HOMEWORK=$(SQL "SELECT id FROM grade_types WHERE code='homework'")
PROJECT=$(SQL "SELECT id FROM grade_types WHERE code='project'")
EXAM=$(SQL "SELECT id FROM grade_types WHERE code='exam'")
STUDENT_ID=$(SQL "SELECT id FROM users WHERE username='ariana.gashi'")
XII1_STUDENTS=$(SQL "SELECT COUNT(*) FROM enrollments en JOIN users u ON u.id=en.student_id AND u.status='active' WHERE en.class_id=$XII1")
# Another teacher of XII-1 (a demo teacher when there is one), given a password for this run only
OTHER=$(SQL "SELECT u.id FROM class_subjects cs JOIN users u ON u.id=cs.teacher_id WHERE cs.class_id=$XII1 AND u.id<>$TEACHER AND u.status='active' ORDER BY (u.first_name='Demo') DESC, cs.id LIMIT 1")
OTHER_USER=$(SQL "SELECT username FROM users WHERE id=$OTHER")
"$PHP" -r 'require "app/bootstrap.php"; App\Models\User::updatePassword((int) $argv[1], "Prove-Tjeter-2026");' "$OTHER"
LOG_START=$(SQL "SELECT COALESCE(MAX(id), 0) FROM activity_log")
DUE=$(date -d '+5 days' +%Y-%m-%d)

M="$T/teacher"; login $M prove.mesimdhenes Prove-Mesimdhenes-2026 >/dev/null
S="$T/student"; login $S ariana.gashi Nxenes-Demo-2026 >/dev/null
S2="$T/student2"; login $S2 erion.shala Nxenes-Demo-2026 >/dev/null
O="$T/other"; login $O "$OTHER_USER" Prove-Tjeter-2026 >/dev/null
A="$T/admin"; login $A prove.admin Prove-Admin-2026 >/dev/null

echo "== Who may open the assignment pages =="
check "student → the teacher's Detyrat is forbidden"         "403" "$(code $S /mesimdhenesi/detyrat)"
check "teacher → the student's Detyrat is forbidden"         "403" "$(code $M /nxenesi/detyrat)"
check "admin → the teacher's Detyrat is forbidden"           "403" "$(code $A /mesimdhenesi/detyrat/krijo)"
check "guest → sign-in page"                                 "302" "$(curl -s -o /dev/null -w '%{http_code}' $B/mesimdhenesi/detyrat)"
check "creating without a token is refused"                  "403" "$(curl -s -o /dev/null -w '%{http_code}' -b $M -X POST $B/mesimdhenesi/detyrat/krijo)"

echo; echo "== The teacher's form =="
check "Detyrat"                                              "200" "$(code $M /mesimdhenesi/detyrat)"
contains "…has a button for a new one"                       "$T/body" "Detyrë e re"
check "the new-assignment form"                              "200" "$(code $M "/mesimdhenesi/detyrat/krijo?lenda=$CS")"
contains "…offers the teacher's classes"                     "$T/body" ">XII-1 · Matematik"
contains "…and XI-5"                                         "$T/body" ">XI-5 · Matematik"
contains "…with XII-1 chosen from ?lenda="                   "$T/body" "value=\"$CS\" selected"
contains "…homework or project"                              "$T/body" "Projekt"
lacks "…but not an exam (that is an assessment)"            "$T/body" "value=\"$EXAM\""
contains "…accepts files"                                    "$T/body" 'enctype="multipart/form-data"'
contains "…saves as a draft when Enter is pressed"           "$T/body" 'name="veprimi" value="skice" tabindex="-1"'

echo; echo "== What the form refuses (nothing is saved) =="
FILES_BEFORE=$(stored)
check "an empty form → 422"                                  "422 " "$(mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo --form-string "veprimi=publiko")"
contains "…asks for the class"                               "$T/body" "Zgjidhni klasën dhe lëndën nga lista."
contains "…the title"                                        "$T/body" "Shkruani titullin e detyrës."
contains "…the description"                                  "$T/body" "Shkruani përshkrimin"
contains "…and the deadline"                                 "$T/body" "Zgjidhni datën e afatit."
FORM=(--form-string "class_subject_id=$CS" --form-string "grade_type_id=$HOMEWORK" --form-string "title=T10 Ekuacionet kuadratike"
      --form-string "description=Zgjidhni ushtrimet 1-10 te faqes 54. <b>Mos</b> harroni vizatimin: https://www.geogebra.org/graphing." --form-string "due_date=$DUE"
      --form-string "due_time=9:30" --form-string "max_points=12,5" --form-string "allow_late=1")
check "a deadline that has passed → 422"                     "422 " "$(mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo "${FORM[@]}" --form-string "due_date=2026-09-01")"
contains "…named"                                            "$T/body" "Afati duhet të jetë pas këtij momenti."
contains "…the typed title comes back"                       "$T/body" 'value="T10 Ekuacionet kuadratike"'
check "a deadline after the school year → 422"               "422 " "$(mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo "${FORM[@]}" --form-string "due_date=2027-07-15")"
contains "…named"                                            "$T/body" "brenda vitit shkollor 2026/2027"
check "another teacher's class-subject → 422"                "422 " "$(mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo "${FORM[@]}" --form-string "class_subject_id=$CS_NOT_MINE")"
contains "…named"                                            "$T/body" "Zgjidhni klasën dhe lëndën nga lista."
check "points that are not a number → 422"                   "422 " "$(mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo "${FORM[@]}" --form-string "max_points=shume")"
contains "…named"                                            "$T/body" "Shkruani pikët si numër"
check "a time that is not a time → 422"                      "422 " "$(mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo "${FORM[@]}" --form-string "due_time=25:00")"
check "a .php file → 422"                                    "422 " "$(mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo "${FORM[@]}" -F "files[]=@$(W $T/script.php)")"
contains "…not allowed, by name"                             "$T/body" "“script.php” nuk lejohet"
contains "…and the files must be chosen again"               "$T/body" "zgjidhini përsëri"
check "a script named .pdf → 422"                            "422 " "$(mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo "${FORM[@]}" -F "files[]=@$(W $T/fake.pdf)")"
contains "…its content does not match"                       "$T/body" "Përmbajtja e “fake.pdf” nuk përputhet"
check "a web page named .txt → 422"                          "422 " "$(mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo "${FORM[@]}" -F "files[]=@$(W $T/page.txt)")"
check "an empty file → 422"                                  "422 " "$(mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo "${FORM[@]}" -F "files[]=@$(W $T/empty.pdf)")"
contains "…named"                                            "$T/body" "“empty.pdf” është bosh."
check "a file over 10 MB → 422"                              "422 " "$(mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo "${FORM[@]}" -F "files[]=@$(W $T/big.pdf)")"
contains "…named"                                            "$T/body" "“big.pdf” është më i madh se 10 MB."
SIX=(); for i in 1 2 3 4 5 6; do SIX+=(-F "files[]=@$(W $T/material.pdf)"); done
check "six files → 422"                                      "422 " "$(mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo "${FORM[@]}" "${SIX[@]}")"
contains "…at most five"                                     "$T/body" "deri në 5 skedarë"
check "…no assignment was saved"                             "0" "$(SQL "SELECT COUNT(*) FROM assignments WHERE title LIKE 'T10 %'")"
check "…and no file was kept"                                "$FILES_BEFORE" "$(stored)"

echo; echo "== A draft with materials =="
R=$(mpost $M /mesimdhenesi/detyrat/krijo /mesimdhenesi/detyrat/krijo "${FORM[@]}" --form-string "veprimi=skice" -F "files[]=@$(W $T/material.pdf)" -F "files[]=@$(W $T/foto.png)")
ID=$(SQL "SELECT id FROM assignments WHERE title='T10 Ekuacionet kuadratike'")
check "saved as a draft → its page"                          "302 /mesimdhenesi/detyrat/$ID" "$R"
check "…status draft, due $DUE at 09:30"                     "draft|$DUE 09:30:00" "$(SQL "SELECT CONCAT(status,'|',due_at) FROM assignments WHERE id=$ID")"
check "…12,5 points, late work accepted, by the teacher"     "12.50|1|$TEACHER" "$(SQL "SELECT CONCAT(max_points,'|',allow_late,'|',created_by) FROM assignments WHERE id=$ID")"
check "…two files, typed by their content"                   "application/pdf,image/png" "$(SQL "SELECT GROUP_CONCAT(mime_type ORDER BY id) FROM assignment_files WHERE assignment_id=$ID")"
check "…stored under random names without extension"         "2" "$(SQL "SELECT COUNT(*) FROM assignment_files WHERE assignment_id=$ID AND stored_name REGEXP '^[a-f0-9]{32}$'")"
check "…and both are on disk"                                "$((FILES_BEFORE + 2))" "$(stored)"
check "…nobody was notified"                                 "0" "$(unread $ID)"
code $M /mesimdhenesi/detyrat/$ID >/dev/null
contains "the page says it is a draft"                       "$T/body" "Kjo detyrë është skicë: nxënësit nuk e shohin."
contains "…shows the description escaped"                    "$T/body" "&lt;b&gt;Mos&lt;/b&gt; harroni"
contains "…with the address as a link"                       "$T/body" 'href="https://www.geogebra.org/graphing" rel="noopener noreferrer nofollow"'
contains "…the sentence's full stop outside the link"        "$T/body" 'graphing</a>.'
contains "…and its two materials"                            "$T/body" "foto.png"
code $M /mesimdhenesi/detyrat >/dev/null
check "the list shows it as Skicë"                           'class="badge badge--warning">Skicë' "$(badge_of 'T10 Ekuacionet')"
contains "…with no submissions column yet"                   "$T/body" '<span class="meta">—</span>'
code $M "/mesimdhenesi/detyrat?gjendja=skicat&lenda=$CS" >/dev/null
contains "…and under Skicat for XII-1"                       "$T/body" "T10 Ekuacionet kuadratike"
code $M "/mesimdhenesi/detyrat?gjendja=skicat&lenda=$CS_XI5" >/dev/null
lacks "…but not for XI-5"                                    "$T/body" "T10 Ekuacionet kuadratike"
check "students cannot open a draft"                         "404" "$(code $S /nxenesi/detyrat/$ID)"
code $S /nxenesi/detyrat >/dev/null
lacks "…nor see it in their list"                            "$T/body" "T10 Ekuacionet"
PDF_ID=$(SQL "SELECT MIN(id) FROM assignment_files WHERE assignment_id=$ID")
PNG_ID=$(SQL "SELECT MAX(id) FROM assignment_files WHERE assignment_id=$ID")
check "…nor download its files"                              "404" "$(code $S /skedari/detyre/$PDF_ID)"

echo; echo "== Editing the draft =="
check "the edit form"                                        "200" "$(code $M /mesimdhenesi/detyrat/$ID/ndrysho)"
contains "…comes filled in (time as 09:30)"                  "$T/body" 'value="09:30"'
contains "…points as typed"                                  "$T/body" 'value="12,5"'
contains "…the files can be removed"                         "$T/body" "name=\"remove_files\[\]\" value=\"$PNG_ID\""
EDIT=("${FORM[@]}" --form-string "title=T10 Ekuacionet kuadratike (pjesa 1)" --form-string "due_time=23.59")
R=$(mpost $M /mesimdhenesi/detyrat/$ID/ndrysho /mesimdhenesi/detyrat/$ID/ndrysho "${EDIT[@]}" --form-string "veprimi=skice" --form-string "remove_files[]=$PNG_ID" -F "files[]=@$(W $T/shenime.txt)")
check "saved"                                                "302 /mesimdhenesi/detyrat/$ID" "$R"
check "…new title and time (23.59 read as 23:59)"           "T10 Ekuacionet kuadratike (pjesa 1)|$DUE 23:59:00" "$(SQL "SELECT CONCAT(title,'|',due_at) FROM assignments WHERE id=$ID")"
check "…the photo was taken off, the notes added"            "application/pdf,text/plain" "$(SQL "SELECT GROUP_CONCAT(mime_type ORDER BY id) FROM assignment_files WHERE assignment_id=$ID")"
check "…and the photo's file is gone from disk"              "$((FILES_BEFORE + 2))" "$(stored)"
check "…still a draft"                                       "draft" "$(SQL "SELECT status FROM assignments WHERE id=$ID")"

echo; echo "== Publishing =="
R=$(post $M /mesimdhenesi/detyrat/$ID/publiko /mesimdhenesi/detyrat/$ID)
check "Publiko → its page"                                   "302 /mesimdhenesi/detyrat/$ID" "$R"
check "…published, with the moment"                          "published|1" "$(SQL "SELECT CONCAT(status,'|',published_at IS NOT NULL) FROM assignments WHERE id=$ID")"
check "…every student of XII-1 is notified"                  "$XII1_STUDENTS" "$(unread $ID)"
check "…with the title and the deadline"                     "1" "$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id=$STUDENT_ID AND url='/nxenesi/detyrat/$ID' AND title LIKE 'Detyr% e re: T10 Ekuacionet%' AND body LIKE 'Matematik% afati %, 23:59'")"
code $M /mesimdhenesi/detyrat/$ID >/dev/null
contains "…the teacher is told how many"                     "$T/body" "Detyra u publikua. $XII1_STUDENTS nxënës u njoftuan."
lacks "…and it is no longer a draft"                         "$T/body" "Kjo detyrë është skicë"
check "publishing twice changes nothing"                     "302 /mesimdhenesi/detyrat/$ID" "$(post $M /mesimdhenesi/detyrat/$ID/publiko /mesimdhenesi/detyrat/$ID)"
check "…no second notification"                              "$XII1_STUDENTS" "$(unread $ID)"
check "…it is in the activity log"                           "1" "$(SQL "SELECT COUNT(*) FROM activity_log WHERE id>$LOG_START AND action='assignment.published' AND subject_id=$ID AND user_id=$TEACHER")"
check "publishing without a token is refused"                "403" "$(curl -s -o /dev/null -w '%{http_code}' -b $M -X POST $B/mesimdhenesi/detyrat/$ID/publiko)"

echo; echo "== A published assignment stays with its class =="
R=$(mpost $M /mesimdhenesi/detyrat/$ID/ndrysho /mesimdhenesi/detyrat/$ID/ndrysho "${EDIT[@]}" --form-string "due_time=23:59" --form-string "class_subject_id=$CS_XI5" --form-string "veprimi=ruaj")
check "saving with another class chosen"                     "302 /mesimdhenesi/detyrat/$ID" "$R"
check "…keeps it in XII-1"                                   "$CS" "$(SQL "SELECT class_subject_id FROM assignments WHERE id=$ID")"
code $M /mesimdhenesi/detyrat/$ID/ndrysho >/dev/null
contains "…whose form shows the class read-only"             "$T/body" "Një detyrë e publikuar mbetet te klasa e saj."

echo; echo "== The student of the class =="
check "Detyrat"                                              "200" "$(code $S /nxenesi/detyrat)"
section todo
contains "…lists it under Në pritje"                         "$T/section" "T10 Ekuacionet kuadratike (pjesa 1)"
check "…as E re"                                             'class="badge badge--info">E re' "$(badge_of 'T10 Ekuacionet')"
item_of 'T10 Ekuacionet'
contains "…with the deadline"                                "$T/item" "Afati: "
check "its page"                                             "200" "$(code $S /nxenesi/detyrat/$ID)"
contains "…title"                                            "$T/body" "T10 Ekuacionet kuadratike (pjesa 1)"
contains "…its subject, linking to the subject's page"       "$T/body" "/nxenesi/lendet/$CS\">Matematik"
contains "…the materials"                                    "$T/body" "/skedari/detyre/$PDF_ID"
contains "…late work accepted"                               "$T/body" "Pranohet, si “Me vonesë”"
contains "…12,5 points"                                      "$T/body" "<dd>12,5</dd>"
curl -s -D "$T/headers" -o "$T/download" -b $S -c $S "$B/skedari/detyre/$PDF_ID"
check "the student downloads the material"                   "200" "$(head -1 $T/headers | cut -d' ' -f2)"
contains "…as a download"                                    "$T/headers" "Content-Disposition: attachment; filename=\"material.pdf\""
contains "…never sniffed as something else"                  "$T/headers" "X-Content-Type-Options: nosniff"
contains "…never cached"                                     "$T/headers" "Cache-Control: no-store"
check "…the same bytes"                                      "same" "$(cmp -s $T/download $T/material.pdf && echo same)"
check "opening it changed nothing (GET)"                     "$XII1_STUDENTS" "$(unread $ID)"
check "the subject's page"                                   "200" "$(code $S /nxenesi/lendet/$CS)"
contains "…lists its homework"                               "$T/body" "T10 Ekuacionet kuadratike (pjesa 1)"
contains "…its teacher"                                      "$T/body" "Provë Mësimdhënëse"
contains "…and its lessons"                                  "$T/body" "Orët në javë"
code $S /nxenesi/lendet >/dev/null
contains "Lëndët links each subject to its page"             "$T/body" "/nxenesi/lendet/$CS\""
check "a subject of another class → 404"                     "404" "$(code $S /nxenesi/lendet/$CS_XI5_OTHER)"
check "an unknown assignment → 404"                          "404" "$(code $S /nxenesi/detyrat/999999)"
check "an unknown file → 404"                                "404" "$(code $S /skedari/detyre/999999)"
check "an unknown kind of file → 404"                        "404" "$(code $S /skedari/tjeter/$PDF_ID)"

echo; echo "== A student of another class (XI-5) =="
check "cannot open it"                                       "404" "$(code $S2 /nxenesi/detyrat/$ID)"
check "…nor download its files"                              "404" "$(code $S2 /skedari/detyre/$PDF_ID)"
code $S2 /nxenesi/detyrat >/dev/null
lacks "…nor see it in the list"                              "$T/body" "T10 Ekuacionet"
check "…nor open XII-1's subject"                            "404" "$(code $S2 /nxenesi/lendet/$CS)"

echo; echo "== The deadline, seen at chosen moments =="
code $S "/nxenesi/detyrat?tani=$(date -d "$DUE -1 day" +%Y-%m-%d)T07:00" >/dev/null
contains "the day before: tomorrow"                          "$T/body" "Nesër, deri në 23:59"
code $S "/nxenesi/detyrat?tani=${DUE}T07:00" >/dev/null
contains "that morning: today"                               "$T/body" "Sot, deri në 23:59"
code $S "/nxenesi/detyrat/$ID?tani=${DUE}T23:19" >/dev/null
contains "40 minutes before"                                 "$T/body" "Edhe 40 minuta"
code $S "/nxenesi/detyrat?tani=$(date -d "$DUE +1 day" +%Y-%m-%d)T10:00" >/dev/null
section missed
contains "the day after: under Afati ka kaluar"              "$T/section" "T10 Ekuacionet kuadratike (pjesa 1)"
check "…marked so"                                           'class="badge badge--danger">Afati ka kaluar' "$(badge_of 'T10 Ekuacionet')"
item_of 'T10 Ekuacionet'
contains "…late work still accepted"                         "$T/item" "pranohet me vonesë"
code $M "/mesimdhenesi/detyrat?gjendja=te-kaluara&tani=$(date -d "$DUE +1 day" +%Y-%m-%d)T10:00" >/dev/null
contains "the teacher sees it under Të kaluara"              "$T/body" "T10 Ekuacionet kuadratike (pjesa 1)"
check "…as Afati kaloi"                                      'class="badge">Afati kaloi' "$(badge_of 'T10 Ekuacionet')"

echo; echo "== A file name in Albanian =="
printf 'form = "files[]=@%s;filename=Ushtrime \xe2\x80\x93 kapitulli 3 (\xc3\xab).pdf"\n' "$(cygpath -m "$T/material.pdf")" > "$T/upload.cfg"
t=$(token $M /mesimdhenesi/detyrat/$ID/ndrysho)
R=$(curl -s -o "$T/body" -w "%{http_code} %{redirect_url}" -b $M -c $M -K "$(W "$T/upload.cfg")" -F "_token=$t" "${EDIT[@]}" --form-string "due_time=23:59" --form-string "veprimi=ruaj" "$B/mesimdhenesi/detyrat/$ID/ndrysho" | sed "s#$B##")
check "uploaded"                                             "302 /mesimdhenesi/detyrat/$ID" "$R"
UNI_ID=$(SQL "SELECT MAX(id) FROM assignment_files WHERE assignment_id=$ID")
# "Ushtrime – kapitulli 3 (ë).pdf" in UTF-8, byte for byte
check "…the name is kept as typed"                           "5573687472696D6520E28093206B61706974756C6C6920332028C3AB292E706466" "$(SQL "SELECT HEX(original_name) FROM assignment_files WHERE id=$UNI_ID")"
curl -s -D "$T/headers" -o /dev/null -b $S -c $S "$B/skedari/detyre/$UNI_ID"
contains "…offered under its own name (UTF-8)"               "$T/headers" "filename\*=UTF-8''Ushtrime%20%E2%80%93%20kapitulli%203%20%28%C3%AB%29.pdf"
contains "…with a plain fallback"                            "$T/headers" 'filename="Ushtrime _ kapitulli 3 (e).pdf"'

echo; echo "== Another teacher ($OTHER_USER) =="
check "cannot open it"                                       "404" "$(code $O /mesimdhenesi/detyrat/$ID)"
check "…nor edit it"                                         "404" "$(code $O /mesimdhenesi/detyrat/$ID/ndrysho)"
check "…nor take it back"                                    "404" "$(post $O /mesimdhenesi/detyrat/$ID/skice /mesimdhenesi/detyrat | cut -d' ' -f1)"
check "…nor delete it"                                       "404" "$(post $O /mesimdhenesi/detyrat/$ID/fshij /mesimdhenesi/detyrat | cut -d' ' -f1)"
check "…nor download its files"                              "404" "$(code $O /skedari/detyre/$PDF_ID)"
code $O /mesimdhenesi/detyrat >/dev/null
lacks "…nor see it in their list"                            "$T/body" "T10 Ekuacionet"
SQL "UPDATE class_subjects SET teacher_id=$OTHER WHERE id=$CS"
check "when they take XII-1 · Matematikë over, they can"     "200" "$(code $O /mesimdhenesi/detyrat/$ID)"
check "…and the first teacher no longer can"                 "404" "$(code $M /mesimdhenesi/detyrat/$ID)"
SQL "UPDATE class_subjects SET teacher_id=$TEACHER WHERE id=$CS"
check "the administrator may download it (oversight)"        "200" "$(code $A /skedari/detyre/$PDF_ID)"

echo; echo "== Work handed in is kept =="
SQL "INSERT INTO submissions (assignment_id, student_id, body, status, submitted_at) VALUES ($ID, $STUDENT_ID, 'Zgjidhja', 'submitted', NOW())"
code $S /nxenesi/detyrat >/dev/null
section done
contains "the student's list shows it handed in"             "$T/section" "T10 Ekuacionet kuadratike (pjesa 1)"
check "…as E dorëzuar"                                       'class="badge">E dorëzuar' "$(badge_of 'T10 Ekuacionet')"
check "taking it back is refused"                            "302 /mesimdhenesi/detyrat/$ID" "$(post $M /mesimdhenesi/detyrat/$ID/skice /mesimdhenesi/detyrat/$ID)"
check "…it stays published"                                  "published" "$(SQL "SELECT status FROM assignments WHERE id=$ID")"
code $M /mesimdhenesi/detyrat/$ID >/dev/null
contains "…with the reason"                                  "$T/body" "Detyra ka dorëzime ose nota, prandaj nuk mund të kthehet në skicë."
check "deleting is refused"                                  "302 /mesimdhenesi/detyrat/$ID" "$(post $M /mesimdhenesi/detyrat/$ID/fshij /mesimdhenesi/detyrat/$ID)"
check "…it is still there"                                   "1" "$(SQL "SELECT COUNT(*) FROM assignments WHERE id=$ID")"
SQL "DELETE FROM submissions WHERE assignment_id=$ID"

echo; echo "== Taking it back and deleting it =="
check "Kthe në skicë"                                        "302 /mesimdhenesi/detyrat/$ID" "$(post $M /mesimdhenesi/detyrat/$ID/skice /mesimdhenesi/detyrat/$ID)"
check "…a draft again"                                       "draft|0" "$(SQL "SELECT CONCAT(status,'|',published_at IS NOT NULL) FROM assignments WHERE id=$ID")"
check "…the students' notifications about it are gone"      "0" "$(SQL "SELECT COUNT(*) FROM notifications WHERE url='/nxenesi/detyrat/$ID'")"
check "…and they can no longer open it"                      "404" "$(code $S /nxenesi/detyrat/$ID)"
check "a draft past its deadline cannot be published"        "302 /mesimdhenesi/detyrat/$ID/ndrysho" "$(post $M "/mesimdhenesi/detyrat/$ID/publiko?tani=$(date -d "$DUE +1 day" +%Y-%m-%d)T10:00" /mesimdhenesi/detyrat/$ID)"
check "…it stays a draft"                                    "draft" "$(SQL "SELECT status FROM assignments WHERE id=$ID")"
FILES_OF_ID=$(SQL "SELECT COUNT(*) FROM assignment_files WHERE assignment_id=$ID")
BEFORE_DELETE=$(stored)
check "Fshij → the list"                                     "302 /mesimdhenesi/detyrat" "$(post $M /mesimdhenesi/detyrat/$ID/fshij /mesimdhenesi/detyrat/$ID)"
check "…the assignment is gone"                              "0" "$(SQL "SELECT COUNT(*) FROM assignments WHERE id=$ID")"
check "…with its files, on disk too"                         "$((BEFORE_DELETE - FILES_OF_ID))" "$(stored)"
check "…logged: published, taken back, deleted"              "assignment.published,assignment.unpublished,assignment.deleted" "$(SQL "SELECT GROUP_CONCAT(action ORDER BY id) FROM activity_log WHERE id>$LOG_START AND subject_type='assignment' AND subject_id=$ID")"

echo; echo "== Published at once, from a class's page =="
code $M /mesimdhenesi/klasat/$CS >/dev/null
contains "the class page offers a new assignment for it"     "$T/body" "/mesimdhenesi/detyrat/krijo?lenda=$CS"
R=$(mpost $M /mesimdhenesi/detyrat/krijo "/mesimdhenesi/detyrat/krijo?lenda=$CS" "${FORM[@]}" --form-string "title=T10 Projekti i grupit" --form-string "grade_type_id=$PROJECT" --form-string "veprimi=publiko")
ID2=$(SQL "SELECT id FROM assignments WHERE title='T10 Projekti i grupit'")
check "Publiko detyrën → its page"                           "302 /mesimdhenesi/detyrat/$ID2" "$R"
check "…published as a project, without files"               "published|project|0" "$(SQL "SELECT CONCAT(a.status,'|',gt.code,'|',(SELECT COUNT(*) FROM assignment_files f WHERE f.assignment_id=a.id)) FROM assignments a JOIN grade_types gt ON gt.id=a.grade_type_id WHERE a.id=$ID2")"
check "…the class notified"                                  "$XII1_STUDENTS" "$(unread $ID2)"
code $M /mesimdhenesi/klasat/$CS >/dev/null
contains "…and listed on the class page"                     "$T/body" "T10 Projekti i grupit"
check "deleting a published one without work"               "302 /mesimdhenesi/detyrat" "$(post $M /mesimdhenesi/detyrat/$ID2/fshij /mesimdhenesi/detyrat/$ID2)"
check "…takes its notifications with it"                     "0" "$(SQL "SELECT COUNT(*) FROM notifications WHERE url='/nxenesi/detyrat/$ID2'")"

restore
check "after the test nothing is left on disk"              "$FILES_START" "$(stored)"
echo; echo "RESULT: $pass passed, $fail failed"
rm -r "$T"
[ "$fail" -eq 0 ]
