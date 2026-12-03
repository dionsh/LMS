#!/usr/bin/env bash
# End-to-end test of the administrator's school content and insight (T18):
# the school's details as the public site shows them, the questions of
# Pyetje të shpeshta and the useful links, the platform settings (how points
# suggest a mark, the largest upload, the weights of marks), the contact
# inbox, the whole activity log, the year in figures, and the oversight of
# every assignment of the year. Also: what each form refuses (nothing stored,
# nothing logged), unchanged saves logging nothing, the public site showing a
# change at once and escaping it, GET changing nothing, who may.
# Development database only; everything it adds or changes is put back.
#
#   bash tests/admin_test.sh
cd "$(dirname "$0")/.." || exit 1
B="${BASE_URL:-http://localhost/lms-system}"
PHP="${PHP_BIN:-/c/xampp_ick/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp_ick/mysql/bin/mysql.exe}"
SQL() { "$MYSQL" -u root --default-character-set=utf8mb4 -N "${DB_NAME:-kuvendi_lms}" -e "$1"; }
# A value as stored (no escaping of newlines; mysql.exe's \r\n turned back into \n)
RAW() { "$MYSQL" -u root --default-character-set=utf8mb4 -N -r "${DB_NAME:-kuvendi_lms}" -e "$1" | tr -d '\r'; }

restore() {
  SQL "DELETE FROM submissions WHERE assignment_id IN (SELECT id FROM assignments WHERE title LIKE 'T18 %');
       DELETE FROM assignments WHERE title LIKE 'T18 %';
       DELETE FROM faqs WHERE question LIKE 'T18 %';
       DELETE FROM useful_links WHERE title LIKE 'T18 %';
       DELETE FROM contact_messages WHERE subject LIKE 'T18 %';"
  if [ -n "$(SQL "SHOW TABLES LIKE 't18_saved_settings'")" ]; then
    SQL "UPDATE settings s JOIN t18_saved_settings o ON o.setting_key = s.setting_key SET s.setting_value = o.setting_value;
         DELETE FROM settings WHERE setting_key NOT IN (SELECT setting_key FROM t18_saved_settings);
         UPDATE grade_types g JOIN t18_saved_types o ON o.id = g.id SET g.weight = o.weight;
         DELETE FROM activity_log WHERE id > (SELECT last_id FROM t18_saved_log);
         DROP TABLE t18_saved_settings, t18_saved_types, t18_saved_log;"
  fi
  "$PHP" database/demo/test-accounts.php > /dev/null
}
restore
SQL "CREATE TABLE t18_saved_settings AS SELECT setting_key, setting_value FROM settings;
     CREATE TABLE t18_saved_types AS SELECT id, weight FROM grade_types;
     CREATE TABLE t18_saved_log AS SELECT IFNULL(MAX(id), 0) AS last_id FROM activity_log;"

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
bare()   { curl -s -o "$T/body" -w "%{http_code}" -b "$1" -c "$1" --data "x=1" "$B$2"; }   # a POST without the token
win()    { cygpath -w "$1"; }
file()   { printf '%s' "$2" > "$T/$1"; win "$T/$1"; }   # a UTF-8 value in a file, for --data-urlencode "name@file"
setting(){ RAW "SELECT setting_value FROM settings WHERE setting_key = '$1'"; }
log_count() { SQL "SELECT COUNT(*) FROM activity_log WHERE id > (SELECT last_id FROM t18_saved_log)"; }
last_log()  { SQL "SELECT CONCAT(user_id, ' ', action) FROM activity_log WHERE id > (SELECT last_id FROM t18_saved_log) ORDER BY id DESC LIMIT 1"; }
last_text() { RAW "SELECT description FROM activity_log WHERE id > (SELECT last_id FROM t18_saved_log) ORDER BY id DESC LIMIT 1" > "$T/logtext"; echo "$T/logtext"; }

# The school's details: every field as stored, so a save changes only what a test sets
KEYS="school_name school_short_name school_tagline school_founded_year principal_name school_address school_city school_phone
      school_email school_map_url facebook_url instagram_url about_intro about_body principal_message
      figure_students figure_teachers figure_classes figure_subjects"
stored_info() { for k in $KEYS; do printf '%s' "$(RAW "SELECT COALESCE(setting_value, '') FROM settings WHERE setting_key = '$k'")" > "$T/info_$k"; done; }
set_info()    { printf '%s' "$2" > "$T/info_$1"; }
save_info()   { local args=(); for k in $KEYS; do args+=(--data-urlencode "$k@$(win "$T/info_$k")"); done
                post $A /admin/faqja /admin/faqja "${args[@]}"; }

ADMIN=$(SQL "SELECT id FROM users WHERE username='prove.admin'")
TEACHER=$(SQL "SELECT id FROM users WHERE username='prove.mesimdhenes'")
YEAR=$(SQL "SELECT id FROM academic_years WHERE is_current = 1")
# A class the test teacher teaches that has students, and one of them (prove.nxenes is in no class)
CLASS=$(SQL "SELECT cs.class_id FROM class_subjects cs JOIN classes c ON c.id = cs.class_id WHERE cs.teacher_id = $TEACHER AND c.academic_year_id = $YEAR
             AND EXISTS (SELECT 1 FROM enrollments en WHERE en.class_id = cs.class_id) ORDER BY c.grade_level DESC, c.section LIMIT 1")
PUPIL=$(SQL "SELECT en.student_id FROM enrollments en JOIN users u ON u.id = en.student_id WHERE en.class_id = $CLASS ORDER BY u.last_name, u.first_name LIMIT 1")
PUPIL_NAME=$(SQL "SELECT CONCAT(first_name, ' ', last_name) FROM users WHERE id = $PUPIL")
CS=$(SQL "SELECT id FROM class_subjects WHERE class_id = $CLASS AND teacher_id = $TEACHER LIMIT 1")
SUBJECT=$(SQL "SELECT subject_id FROM class_subjects WHERE id = $CS")
HOMEWORK=$(SQL "SELECT id FROM grade_types WHERE code = 'homework'")
EXAM=$(SQL "SELECT id FROM grade_types WHERE code = 'exam'")
TEST=$(SQL "SELECT id FROM grade_types WHERE code = 'test'")
TYPES=$(SQL "SELECT id FROM grade_types ORDER BY sort_order" | tr -d '\r')

A="$T/admin";   login $A prove.admin Prove-Admin-2026 >/dev/null
M="$T/teacher"; login $M prove.mesimdhenes Prove-Mesimdhenes-2026 >/dev/null
S="$T/student"; login $S prove.nxenes Prove-Nxenes-2026 >/dev/null
G="$T/guest"

echo "== Faqja e shkollës: the school's details =="
check "the page opens" 200 "$(code $A /admin/faqja)"
contains "  the stored name is in its field" "$T/body" 'id="school_name" name="school_name" value="Gjimnazi'
contains "  the three tabs" "$T/body" 'Lidhjet e dobishme'
contains "  a hint says where a field shows" "$T/body" 'Lidhja “Shihni në hartë” te faqja Kontakti.'
contains "  the sidebar marks it" "$T/body" 'href="/lms-system/admin/faqja" aria-current="page"'
LOG0=$(log_count)
NAME0=$(setting school_name)

stored_info; set_info school_name ""
check "no name → refused" "422 " "$(save_info)"
contains "  says so" "$T/body" 'Shkruani emrin e shkollës.'
contains "  counts the errors" "$T/body" 'Formulari ka 1 gabim.'
stored_info; set_info school_email "jo-nje-email"
check "an e-mail that is not one → refused" "422 " "$(save_info)"
contains "  says so" "$T/body" 'Shkruani një adresë email të vlefshme.'
stored_info; set_info school_founded_year "99"
check "a year of two digits → refused" "422 " "$(save_info)"
contains "  says so" "$T/body" 'Shkruani vitin me katër shifra, nga 1800 deri në'
stored_info; set_info school_founded_year "2999"
check "a year still to come → refused" "422 " "$(save_info)"
stored_info; set_info school_phone "telefononi"
check "a phone of letters → refused" "422 " "$(save_info)"
contains "  says so" "$T/body" 'Shkruani numrin me shifra'
stored_info; set_info facebook_url "javascript:alert(1)"
check "a javascript: address → refused" "422 " "$(save_info)"
contains "  says so" "$T/body" 'Shkruani një adresë të plotë që fillon me https://'
contains "  keeps what was typed" "$T/body" 'value="javascript:alert(1)"'
stored_info; set_info school_map_url "ftp://example.com/harta"
check "an ftp: address → refused" "422 " "$(save_info)"
stored_info; set_info school_tagline "$(printf 'a%.0s' $(seq 1 201))"
check "a tagline of 201 characters → refused" "422 " "$(save_info)"
contains "  says so" "$T/body" 'Fjalia e shkollës mund të ketë deri në 200 karaktere.'
stored_info; set_info figure_students "shumë"
check "a figure without digits → refused (T24)" "422 " "$(save_info)"
contains "  says so" "$T/body" 'Shkruani një numër, p.sh. 900 ose 900+.'
check "nothing was stored" "$NAME0" "$(setting school_name)"
check "nothing was logged" "$LOG0" "$(log_count)"

stored_info
set_info school_tagline 'Dija ndërtohet bashkë — që nga 1999. <script>alert(1)</script>'
set_info school_founded_year 1999
set_info school_phone '+383 44 123 456'
set_info school_email 'Info@Kuvendi-Arberit.EDU'
set_info facebook_url 'https://www.facebook.com/gjimnazikuvendi'
set_info about_intro ''
check "a good save → back to the form" "302 /admin/faqja" "$(save_info)"
check "  the tagline is stored as typed" "$(cat "$T/info_school_tagline")" "$(setting school_tagline)"
check "  the e-mail in lowercase" "info@kuvendi-arberit.edu" "$(setting school_email)"
check "  the year" "1999" "$(setting school_founded_year)"
check "  the name is untouched" "$NAME0" "$(setting school_name)"
check "  logged once" "$((LOG0 + 1))" "$(log_count)"
check "  as the administrator's settings.updated" "$ADMIN settings.updated" "$(last_log)"
contains "  naming what changed" "$(last_text)" 'Ndryshoi të dhënat e shkollës: Fjalia e shkollës, Viti i themelimit, Telefoni, Email-i, Faqja në Facebook.'
check "  the form says so" 200 "$(code $A /admin/faqja)"
contains "  " "$T/body" 'Të dhënat e shkollës u ruajtën.'
check "the public site shows it at once" 200 "$(code $G /)"
contains "  the tagline, escaped" "$T/body" 'Dija ndërtohet bashkë — që nga 1999. &lt;script&gt;alert(1)&lt;/script&gt;'
lacks "  never as markup" "$T/body" '<script>alert(1)'
contains "  the phone" "$T/body" '+383 44 123 456'
contains "  the Facebook page" "$T/body" 'href="https://www.facebook.com/gjimnazikuvendi"'
check "Rreth nesh" 200 "$(code $G /rreth-nesh)"
contains "  the founding year in the lead" "$T/body" 'i themeluar më 1999'
check "Kontakti" 200 "$(code $G /kontakti)"
contains "  the e-mail" "$T/body" 'info@kuvendi-arberit.edu'

stored_info
check "saving it unchanged" "302 /admin/faqja" "$(save_info)"
check "  logs nothing" "$((LOG0 + 1))" "$(log_count)"
code $A /admin/faqja >/dev/null
contains "  says so" "$T/body" 'Nuk kishte asgjë për të ndryshuar.'

stored_info; printf 'Paragrafi i parë.\r\n\r\nParagrafi i dytë.' > "$T/info_about_body"
check "a text sent with a browser's line breaks" "302 /admin/faqja" "$(save_info)"
check "  is stored with \\n only" "0" "$(SQL "SELECT LOCATE(CHAR(13), setting_value) FROM settings WHERE setting_key = 'about_body'")"
LOG1=$(log_count)
check "  sent the same way again" "302 /admin/faqja" "$(save_info)"
check "  is unchanged (nothing logged)" "$LOG1" "$(log_count)"
code $G /rreth-nesh >/dev/null
contains "  Rreth nesh shows two paragraphs" "$T/body" '<p>Paragrafi i parë.</p><p>Paragrafi i dytë.</p>'

check "a teacher gets 403" 403 "$(code $M /admin/faqja)"
check "a student gets 403" 403 "$(code $S /admin/faqja)"
check "a guest is sent to sign in" "302 /hyr" "$(go $G /admin/faqja)"
check "a save without the token → 403" 403 "$(bare $A /admin/faqja)"
contains "  the session page" "$T/body" 'Sesioni ka skaduar'
check "  changes nothing" "$NAME0" "$(setting school_name)"

echo "== Pyetjet e shpeshta =="
check "the page opens" 200 "$(code $A /admin/faqja/pyetjet)"
contains "  marks its tab" "$T/body" 'href="/lms-system/admin/faqja/pyetjet" aria-current="page"'
if [ "$(SQL "SELECT COUNT(*) FROM faqs")" = "0" ]; then contains "  none yet says so" "$T/body" 'Ende nuk ka pyetje.'; fi
LOG2=$(log_count)
faq() { post $A "$1" /admin/faqja/pyetjet "${@:2}"; }
check "no question → refused" "422 " "$(faq /admin/faqja/pyetjet/shto --data-urlencode "question=" --data-urlencode "answer=Po.")"
contains "  says so" "$T/body" 'Shkruani pyetjen.'
check "no answer → refused" "422 " "$(faq /admin/faqja/pyetjet/shto --data-urlencode "question=T18 Pa pergjigje" --data-urlencode "answer=")"
contains "  says so" "$T/body" 'Shkruani përgjigjen.'
contains "  keeps the question" "$T/body" 'value="T18 Pa pergjigje"'
check "an order of letters → refused" "422 " "$(faq /admin/faqja/pyetjet/shto --data-urlencode "question=T18 X" --data-urlencode "answer=Po." --data-urlencode "sort_order=abc")"
contains "  says so" "$T/body" 'Renditja është një numër nga 1 deri në 999.'
check "an order of 1000 → refused" "422 " "$(faq /admin/faqja/pyetjet/shto --data-urlencode "question=T18 X" --data-urlencode "answer=Po." --data-urlencode "sort_order=1000")"
check "a question of 301 characters → refused" "422 " "$(faq /admin/faqja/pyetjet/shto --data-urlencode "question=T18 $(printf 'q%.0s' $(seq 1 297))" --data-urlencode "answer=Po.")"
contains "  says so" "$T/body" 'Pyetja mund të ketë deri në 300 karaktere.'
check "nothing was stored" "0" "$(SQL "SELECT COUNT(*) FROM faqs WHERE question LIKE 'T18 %'")"
check "nothing was logged" "$LOG2" "$(log_count)"

NEXT=$(SQL "SELECT COALESCE(MAX(sort_order), 0) + 1 FROM faqs")
check "a published question" "302 /admin/faqja/pyetjet" "$(faq /admin/faqja/pyetjet/shto --data-urlencode "question@$(file q1 'T18 Kur fillon mësimi?')" \
      --data-urlencode "answer@$(file a1 "$(printf 'Ndërrimi i paradites fillon në 7:30.\r\n\r\nShihni <b>orarin</b>.')")" --data-urlencode "sort_order=$((NEXT + 1))" --data-urlencode "is_published=1")"
Q1=$(SQL "SELECT id FROM faqs WHERE question LIKE 'T18 Kur fillon%'")
check "  in the place given" "$((NEXT + 1))" "$(SQL "SELECT sort_order FROM faqs WHERE id = $Q1")"
check "  is published" "1" "$(SQL "SELECT is_published FROM faqs WHERE id = $Q1")"
check "  logged" "$ADMIN faq.created" "$(last_log)"
code $A /admin/faqja/pyetjet >/dev/null
contains "  the list says so" "$T/body" 'Pyetja u shtua dhe shfaqet në faqe.'
check "a question kept aside (box cleared)" "302 /admin/faqja/pyetjet" "$(faq /admin/faqja/pyetjet/shto --data-urlencode "question=T18 Pyetje e fshehur" --data-urlencode "answer=Ende jo.")"
Q2=$(SQL "SELECT id FROM faqs WHERE question = 'T18 Pyetje e fshehur'")
check "  is not published" "0" "$(SQL "SELECT is_published FROM faqs WHERE id = $Q2")"
check "  without an order it goes to the end" "$((NEXT + 2))" "$(SQL "SELECT sort_order FROM faqs WHERE id = $Q2")"
contains "  logged as such" "$(last_text)" '(e pa publikuar)'
check "the public page" 200 "$(code $G /pyetje-te-shpeshta)"
contains "  shows the published one" "$T/body" 'T18 Kur fillon mësimi?'
contains "  its answer in paragraphs" "$T/body" '<p>Ndërrimi i paradites fillon në 7:30.</p><p>Shihni &lt;b&gt;orarin&lt;/b&gt;.</p>'
lacks "  not the one kept aside" "$T/body" 'T18 Pyetje e fshehur'

check "publishing it first in the order" "302 /admin/faqja/pyetjet" "$(faq /admin/faqja/pyetjet/$Q2 --data-urlencode "question=T18 Pyetje e fshehur" --data-urlencode "answer=Ende jo." --data-urlencode "sort_order=$NEXT" --data-urlencode "is_published=1")"
check "  logged" "$ADMIN faq.updated" "$(last_log)"
code $G /pyetje-te-shpeshta >/dev/null
check "  the public page shows it first" 'faq__question">T18 Pyetje e fshehur' "$(grep -o 'faq__question">T18 [^<]*' "$T/body" | head -1)"
LOG3=$(log_count)
check "the same again" "302 /admin/faqja/pyetjet" "$(faq /admin/faqja/pyetjet/$Q2 --data-urlencode "question=T18 Pyetje e fshehur" --data-urlencode "answer=Ende jo." --data-urlencode "sort_order=$NEXT" --data-urlencode "is_published=1")"
check "  logs nothing" "$LOG3" "$(log_count)"
check "a change without an answer → refused" "422 " "$(faq /admin/faqja/pyetjet/$Q2 --data-urlencode "question=T18 Pyetje e ndryshuar" --data-urlencode "answer=")"
contains "  on its own row" "$T/body" "id=\"faq-$Q2-answer\" name=\"answer\" rows=\"3\" maxlength=\"5000\" aria-invalid=\"true\""
check "  nothing changed" "T18 Pyetje e fshehur" "$(SQL "SELECT question FROM faqs WHERE id = $Q2")"
check "an unknown question → 404" "404 " "$(faq /admin/faqja/pyetjet/999999 --data-urlencode "question=T18 X" --data-urlencode "answer=Po.")"
check "deleting an unknown one → 404" "404 " "$(faq /admin/faqja/pyetjet/999999/fshij)"
check "GET on deleting → 405" 405 "$(code $A /admin/faqja/pyetjet/$Q2/fshij)"
check "deleting it" "302 /admin/faqja/pyetjet" "$(faq /admin/faqja/pyetjet/$Q2/fshij)"
check "  it is gone" "0" "$(SQL "SELECT COUNT(*) FROM faqs WHERE id = $Q2")"
check "  logged" "$ADMIN faq.deleted" "$(last_log)"
code $G /pyetje-te-shpeshta >/dev/null
lacks "  and gone from the public page" "$T/body" 'T18 Pyetje e fshehur'
check "a teacher gets 403" 403 "$(code $M /admin/faqja/pyetjet)"

echo "== Lidhjet e dobishme =="
check "the page opens" 200 "$(code $A /admin/faqja/lidhjet)"
LOG4=$(log_count)
link() { post $A "$1" /admin/faqja/lidhjet "${@:2}"; }
check "no name → refused" "422 " "$(link /admin/faqja/lidhjet/shto --data-urlencode "title=" --data-urlencode "url=https://masht.rks-gov.net/")"
contains "  says so" "$T/body" 'Shkruani emrin e lidhjes.'
check "a javascript: address → refused" "422 " "$(link /admin/faqja/lidhjet/shto --data-urlencode "title=T18 X" --data-urlencode "url=javascript:alert(1)")"
contains "  says so" "$T/body" 'Shkruani një adresë të plotë që fillon me https://'
check "an ftp: address → refused" "422 " "$(link /admin/faqja/lidhjet/shto --data-urlencode "title=T18 X" --data-urlencode "url=ftp://example.com/")"
check "an address without https:// → refused" "422 " "$(link /admin/faqja/lidhjet/shto --data-urlencode "title=T18 X" --data-urlencode "url=www.masht.rks-gov.net")"
check "no address → refused" "422 " "$(link /admin/faqja/lidhjet/shto --data-urlencode "title=T18 X" --data-urlencode "url=")"
contains "  says so" "$T/body" 'Shkruani adresën.'
check "nothing was stored" "0" "$(SQL "SELECT COUNT(*) FROM useful_links WHERE title LIKE 'T18 %'")"
check "nothing was logged" "$LOG4" "$(log_count)"
check "a good link" "302 /admin/faqja/lidhjet" "$(link /admin/faqja/lidhjet/shto --data-urlencode "title=T18 Ministria e Arsimit" \
      --data-urlencode "url=https://masht.rks-gov.net/" --data-urlencode "description=Ministria \"MASHT\" <b>")"
L1=$(SQL "SELECT id FROM useful_links WHERE title = 'T18 Ministria e Arsimit'")
check "  stored" "https://masht.rks-gov.net/" "$(SQL "SELECT url FROM useful_links WHERE id = $L1")"
check "  logged" "$ADMIN link.created" "$(last_log)"
check "the public footer" 200 "$(code $G /)"
contains "  shows it, opening apart" "$T/body" '<a href="https://masht.rks-gov.net/" rel="noopener noreferrer" target="_blank" title="Ministria &quot;MASHT&quot; &lt;b&gt;">T18 Ministria e Arsimit</a>'
check "changing its address" "302 /admin/faqja/lidhjet" "$(link /admin/faqja/lidhjet/$L1 --data-urlencode "title=T18 Ministria e Arsimit" --data-urlencode "url=https://masht.rks-gov.net/sq" --data-urlencode "description=")"
check "  stored, the description emptied" "https://masht.rks-gov.net/sq NULL" "$(SQL "SELECT CONCAT(url, ' ', IFNULL(description, 'NULL')) FROM useful_links WHERE id = $L1")"
check "  logged" "$ADMIN link.updated" "$(last_log)"
LOG5=$(log_count)
check "the same again" "302 /admin/faqja/lidhjet" "$(link /admin/faqja/lidhjet/$L1 --data-urlencode "title=T18 Ministria e Arsimit" --data-urlencode "url=https://masht.rks-gov.net/sq" --data-urlencode "description=")"
check "  logs nothing" "$LOG5" "$(log_count)"
check "a javascript: address for it → refused" "422 " "$(link /admin/faqja/lidhjet/$L1 --data-urlencode "title=T18 Ministria e Arsimit" --data-urlencode "url=javascript:alert(1)")"
check "  nothing changed" "https://masht.rks-gov.net/sq" "$(SQL "SELECT url FROM useful_links WHERE id = $L1")"
check "an unknown link → 404" "404 " "$(link /admin/faqja/lidhjet/999999/fshij)"
check "deleting it" "302 /admin/faqja/lidhjet" "$(link /admin/faqja/lidhjet/$L1/fshij)"
check "  it is gone" "0" "$(SQL "SELECT COUNT(*) FROM useful_links WHERE id = $L1")"
check "  logged" "$ADMIN link.deleted" "$(last_log)"
code $G / >/dev/null
lacks "  and gone from the footer" "$T/body" 'T18 Ministria e Arsimit'
check "a student gets 403" 403 "$(code $S /admin/faqja/lidhjet)"

echo "== Cilësimet =="
check "the page opens" 200 "$(code $A /admin/cilesimet)"
contains "  the thresholds as stored" "$T/body" 'name="threshold_2" value="50"'
contains "  the largest upload" "$T/body" 'name="upload_max_mb" value="10"'
contains "  every category's weight" "$T/body" "name=\"weight_$EXAM\" value=\"1\""
LOG6=$(log_count)
# settings t2 t3 t4 t5 mb [weight_id=value …]
settings() { local args=(--data-urlencode "threshold_2=$1" --data-urlencode "threshold_3=$2" --data-urlencode "threshold_4=$3" \
                         --data-urlencode "threshold_5=$4" --data-urlencode "upload_max_mb=$5"); shift 5
             local id v; for id in $TYPES; do v=1; for o in "$@"; do [ "${o%%=*}" = "$id" ] && v=${o#*=}; done
               args+=(--data-urlencode "weight_$id=$v"); done
             post $A /admin/cilesimet /admin/cilesimet "${args[@]}"; }
check "thresholds that fall → refused" "422 " "$(settings 50 40 80 90 10)"
contains "  says so" "$T/body" 'Përqindjet duhet të rriten'
check "a threshold of letters → refused" "422 " "$(settings 50 65 80 abc 10)"
contains "  says so" "$T/body" 'Shkruani katër përqindje të plota nga 1 deri në 100.'
check "a threshold of 0 → refused" "422 " "$(settings 0 65 80 90 10)"
check "a threshold of 101 → refused" "422 " "$(settings 50 65 80 101 10)"
check "an upload of 0 MB → refused" "422 " "$(settings 50 65 80 90 0)"
contains "  says so" "$T/body" 'Shkruani një numër nga 1 deri në'
check "an upload of 999 MB → refused" "422 " "$(settings 50 65 80 90 999)"
check "a weight of 0 → refused" "422 " "$(settings 50 65 80 90 10 "$EXAM=0")"
contains "  says so" "$T/body" 'Pesha është një numër nga 0,25 deri në 5, p.sh. 1 ose 1,5.'
contains "  on its field" "$T/body" "id=\"weight_$EXAM\" name=\"weight_$EXAM\" value=\"0\" inputmode=\"decimal\" maxlength=\"5\" aria-invalid=\"true\""
check "a weight of 6 → refused" "422 " "$(settings 50 65 80 90 10 "$EXAM=6")"
check "a weight of letters → refused" "422 " "$(settings 50 65 80 90 10 "$EXAM=abc")"
check "a weight with three decimals → refused" "422 " "$(settings 50 65 80 90 10 "$EXAM=1,234")"
check "nothing was stored" "50,65,80,90 10 1.00" "$(setting grade_thresholds) $(setting upload_max_mb) $(SQL "SELECT weight FROM grade_types WHERE id = $EXAM")"
check "nothing was logged" "$LOG6" "$(log_count)"
check "a good save" "302 /admin/cilesimet" "$(settings 45 60 75 88 8 "$EXAM=2" "$TEST=1,5")"
check "  the thresholds" "45,60,75,88" "$(setting grade_thresholds)"
check "  the largest upload" "8" "$(setting upload_max_mb)"
check "  the weights (an exam counts double)" "2.00 1.50" "$(SQL "SELECT weight FROM grade_types WHERE id = $EXAM") $(SQL "SELECT weight FROM grade_types WHERE id = $TEST")"
check "  two entries in the log" "$((LOG6 + 2))" "$(log_count)"
check "  the weights last" "$ADMIN grade_types.updated" "$(last_log)"
contains "  with the old and new weights" "$(last_text)" 'Ndryshoi peshat e notave: Test 1 → 1,5; Provim 1 → 2.'
RAW "SELECT description FROM activity_log WHERE action = 'settings.updated' ORDER BY id DESC LIMIT 1" > "$T/logtext"
contains "  and the old and new thresholds and size" "$T/logtext" 'Ndryshoi cilësimet: kufijtë e notave 50/65/80/90 → 45/60/75/88; skedari më i madh 10 → 8 MB.'
code $A /admin/cilesimet >/dev/null
contains "  the page says so" "$T/body" 'Cilësimet u ruajtën. Vlejnë menjëherë.'
contains "  and shows 1,5" "$T/body" "name=\"weight_$TEST\" value=\"1,5\""
check "46 of 100 points now suggest a 2" "2" "$("$PHP" -r 'require "app/bootstrap.php"; echo App\Services\GradeScale::suggest(46, 100);')"
check "the teacher's form" 200 "$(code $M /mesimdhenesi/detyrat/krijo)"
contains "  takes files of up to 8 MB" "$T/body" 'deri në 8 MB secili'
LOG7=$(log_count)
check "the same again" "302 /admin/cilesimet" "$(settings 45 60 75 88 8 "$EXAM=2" "$TEST=1.50")"
check "  logs nothing" "$LOG7" "$(log_count)"
code $A /admin/cilesimet >/dev/null
contains "  says so" "$T/body" 'Nuk kishte asgjë për të ndryshuar.'
check "a teacher gets 403" 403 "$(code $M /admin/cilesimet)"
check "a save without the token → 403" 403 "$(bare $A /admin/cilesimet)"

echo "== Mesazhet =="
SQL "INSERT INTO contact_messages (name, email, subject, message, ip_address, created_at) VALUES
     ('T18 Arta', 'arta.t18@example.com', 'T18 Regjistrimi', 'Pershendetje,\n\nKur fillon regjistrimi? <script>alert(1)</script>', '10.0.0.1', NOW() - INTERVAL 2 HOUR),
     ('T18 Blerim', 'blerim.t18@example.com', 'T18 Orari i provimeve', 'A mund te na dergoni orarin?', '10.0.0.2', NOW() - INTERVAL 1 HOUR);"
MSG1=$(SQL "SELECT id FROM contact_messages WHERE subject = 'T18 Regjistrimi'")
MSG2=$(SQL "SELECT id FROM contact_messages WHERE subject = 'T18 Orari i provimeve'")
UNREAD=$(SQL "SELECT COUNT(*) FROM contact_messages WHERE read_at IS NULL")
check "the inbox" 200 "$(code $A /admin/mesazhet)"
check "  the newest first" 'notice__title">T18 Orari i provimeve' "$(grep -o 'notice__title">T18 [^<]*' "$T/body" | head -1)"
contains "  the unread ones counted" "$T/body" "Të palexuara <span class=\"segmented__count\">$UNREAD</span>"
contains "  new ones marked" "$T/body" 'notice notice--unread'
check "only the unread ones" 200 "$(code $A '/admin/mesazhet?lista=te-palexuara')"
contains "  " "$T/body" 'T18 Regjistrimi'
check "found by the e-mail" 200 "$(code $A '/admin/mesazhet?q=blerim.t18')"
contains "  the one" "$T/body" 'T18 Orari i provimeve'
lacks "  not the other" "$T/body" 'T18 Regjistrimi'
check "a % in the search is only a sign" 200 "$(code $A '/admin/mesazhet?q=%25')"
lacks "  " "$T/body" 'T18 Regjistrimi'
check "the dashboard" 200 "$(code $A /admin)"
contains "  lists the new messages" "$T/body" 'T18 Orari i provimeve'
contains "  with their count" "$T/body" "Mesazhet e reja <span class=\"card__count\">$UNREAD</span>"
contains "  opening one is a POST" "$T/body" "action=\"/lms-system/admin/mesazhet/$MSG2/hap\""
check "a message's page" 200 "$(code $A /admin/mesazhet/$MSG1)"
check "  GET marks nothing as read" "NULL" "$(SQL "SELECT IFNULL(read_at, 'NULL') FROM contact_messages WHERE id = $MSG1")"
contains "  the text in paragraphs" "$T/body" '<p>Pershendetje,</p>'
contains "  escaped" "$T/body" 'Kur fillon regjistrimi? &lt;script&gt;alert(1)&lt;/script&gt;'
lacks "  never as markup" "$T/body" '<script>alert(1)'
contains "  answered by e-mail" "$T/body" 'href="mailto:arta.t18@example.com?subject=Re%3A%20T18%20Regjistrimi"'
check "opening it" "302 /admin/mesazhet/$MSG1" "$(post $A /admin/mesazhet/$MSG1/hap /admin/mesazhet)"
READ1=$(SQL "SELECT IFNULL(read_at, 'NULL') FROM contact_messages WHERE id = $MSG1")
[ "$READ1" != "NULL" ]; check "  marks it as read" 0 $?
check "opening it again" "302 /admin/mesazhet/$MSG1" "$(post $A /admin/mesazhet/$MSG1/hap /admin/mesazhet)"
check "  keeps the first moment" "$READ1" "$(SQL "SELECT IFNULL(read_at, 'NULL') FROM contact_messages WHERE id = $MSG1")"
code $A '/admin/mesazhet?lista=te-palexuara' >/dev/null
lacks "  no longer among the unread" "$T/body" 'T18 Regjistrimi'
check "marking it unread" "302 /admin/mesazhet" "$(post $A /admin/mesazhet/$MSG1/palexuar /admin/mesazhet)"
check "  it is new again" "NULL" "$(SQL "SELECT IFNULL(read_at, 'NULL') FROM contact_messages WHERE id = $MSG1")"
check "GET on deleting → 405" 405 "$(code $A /admin/mesazhet/$MSG2/fshij)"
check "deleting without the token → 403" 403 "$(bare $A /admin/mesazhet/$MSG2/fshij)"
check "  it is still there" "1" "$(SQL "SELECT COUNT(*) FROM contact_messages WHERE id = $MSG2")"
check "deleting it" "302 /admin/mesazhet" "$(post $A /admin/mesazhet/$MSG2/fshij /admin/mesazhet)"
check "  it is gone" "0" "$(SQL "SELECT COUNT(*) FROM contact_messages WHERE id = $MSG2")"
check "  logged" "$ADMIN contact.deleted" "$(last_log)"
contains "  with its subject and sender" "$(last_text)" 'Fshiu mesazhin “T18 Orari i provimeve” nga T18 Blerim.'
check "an unknown message → 404" 404 "$(code $A /admin/mesazhet/999999)"
check "opening an unknown one → 404" "404 " "$(post $A /admin/mesazhet/999999/hap /admin/mesazhet)"
check "a teacher gets 403" 403 "$(code $M /admin/mesazhet)"
check "a student gets 403" 403 "$(code $S /admin/mesazhet/$MSG1)"
check "a guest is sent to sign in" "302 /hyr" "$(go $G /admin/mesazhet)"

echo "== Aktiviteti =="
check "the whole log" 200 "$(code $A /admin/aktiviteti)"
check "  the newest first" 'activity__text">Fshiu mesazhin “T18 Orari i provimeve” nga T18 Blerim.' "$(grep -o 'activity__text">[^<]*' "$T/body" | head -1)"
contains "  who did it, and as what" "$T/body" 'Provë Administrator (administrator)'
contains "  from which network" "$T/body" 'class="activity__ip"'
check "the school's page and settings" 200 "$(code $A '/admin/aktiviteti?fusha=faqja')"
contains "  the school's details" "$T/body" 'Ndryshoi të dhënat e shkollës'
contains "  the questions" "$T/body" 'Shtoi pyetjen'
contains "  the weights" "$T/body" 'Ndryshoi peshat e notave'
lacks "  not the messages" "$T/body" 'Fshiu mesazhin'
contains "  the area chosen" "$T/body" '<option value="faqja" selected>'
check "communication" 200 "$(code $A '/admin/aktiviteti?fusha=komunikimi')"
contains "  the messages" "$T/body" 'Fshiu mesazhin'
lacks "  not the settings" "$T/body" 'Ndryshoi cilësimet'
check "the structure" 200 "$(code $A '/admin/aktiviteti?fusha=struktura')"
lacks "  not the school's page" "$T/body" 'Ndryshoi të dhënat e shkollës'
check "a word" 200 "$(code $A '/admin/aktiviteti?q=T18%20Ministria')"
contains "  finds it" "$T/body" 'Shtoi lidhjen “T18 Ministria e Arsimit”.'
lacks "  and only it" "$T/body" 'Fshiu mesazhin'
check "a name" 200 "$(code $A '/admin/aktiviteti?q=Prov%C3%AB%20Administrator&fusha=faqja')"
contains "  finds what they did" "$T/body" 'Ndryshoi cilësimet'
check "a % is only a sign" 200 "$(code $A '/admin/aktiviteti?q=%25%25')"
contains "  " "$T/body" 'Asnjë veprim nuk përputhet me kërkimin.'
check "an unknown area is ignored" 200 "$(code $A '/admin/aktiviteti?fusha=xyz')"
contains "  " "$T/body" 'Fshiu mesazhin'
check "odd pages answer" "200 200" "$(code $A '/admin/aktiviteti?faqja=99999') $(code $A '/admin/aktiviteti?faqja=abc&fusha[]=x&q[]=y')"
check "the dashboard" 200 "$(code $A /admin)"
contains "  leads to the whole log" "$T/body" 'href="/lms-system/admin/aktiviteti">Të gjitha<span class="visually-hidden"> veprimet</span>'
check "a teacher gets 403" 403 "$(code $M /admin/aktiviteti)"

echo "== Detyrat: every assignment of the year (oversight) =="
SQL "INSERT INTO assignments (class_subject_id, grade_type_id, created_by, title, description, due_at, status, published_at) VALUES
     ($CS, $HOMEWORK, $TEACHER, 'T18 Detyra e hapur', 'Pershkrimi <script>x</script>', NOW() + INTERVAL 7 DAY, 'published', NOW()),
     ($CS, $HOMEWORK, $TEACHER, 'T18 Detyra e kaluar', 'Pershkrimi', NOW() - INTERVAL 2 DAY, 'published', NOW() - INTERVAL 9 DAY),
     ($CS, $HOMEWORK, $TEACHER, 'T18 Skica', 'Pershkrimi', NOW() + INTERVAL 9 DAY, 'draft', NULL);"
OPEN=$(SQL "SELECT id FROM assignments WHERE title = 'T18 Detyra e hapur'")
PAST=$(SQL "SELECT id FROM assignments WHERE title = 'T18 Detyra e kaluar'")
DRAFT=$(SQL "SELECT id FROM assignments WHERE title = 'T18 Skica'")
SQL "INSERT INTO submissions (assignment_id, student_id, body, status, submitted_at) VALUES ($PAST, $PUPIL, 'Puna ime <b>x</b>', 'submitted', NOW() - INTERVAL 1 DAY)"
SUB=$(SQL "SELECT id FROM submissions WHERE assignment_id = $PAST AND student_id = $PUPIL")
ALL=$(SQL "SELECT COUNT(*) FROM assignments a JOIN class_subjects cs ON cs.id = a.class_subject_id JOIN classes c ON c.id = cs.class_id WHERE c.academic_year_id = $YEAR")
check "the list" 200 "$(code $A /admin/detyrat)"
contains "  counts every assignment of the year" "$T/body" "nga $ALL</p>"
contains "  the open one" "$T/body" 'T18 Detyra e hapur'
contains "  drafts too" "$T/body" 'T18 Skica'
contains "  with the teacher" "$T/body" 'Provë Mësimdhënëse'
contains "  and how many handed it in" "$T/body" "/admin/detyrat/$PAST\""
check "  open ones before drafts, drafts before past ones" "T18 Detyra e hapur|T18 Skica|T18 Detyra e kaluar" "$(grep -o 'T18 [A-Za-z ]*</a>' "$T/body" | sed 's#</a>##' | paste -sd'|')"
check "drafts only" 200 "$(code $A '/admin/detyrat?gjendja=skicat')"
contains "  " "$T/body" 'T18 Skica'
lacks "  " "$T/body" 'T18 Detyra e hapur'
check "the deadline still ahead" 200 "$(code $A '/admin/detyrat?gjendja=aktive')"
contains "  " "$T/body" 'T18 Detyra e hapur'
lacks "  " "$T/body" 'T18 Detyra e kaluar'
check "the deadline passed" 200 "$(code $A '/admin/detyrat?gjendja=te-kaluara')"
contains "  " "$T/body" 'T18 Detyra e kaluar'
lacks "  " "$T/body" 'T18 Skica'
check "one class" 200 "$(code $A "/admin/detyrat?klasa=$CLASS")"
contains "  its assignments" "$T/body" 'T18 Detyra e hapur'
check "  only its" "$(SQL "SELECT COUNT(*) FROM assignments a JOIN class_subjects cs ON cs.id = a.class_subject_id WHERE cs.class_id = $CLASS")" "$(grep -o 'class="table__primary table__link"' "$T/body" | wc -l | tr -d ' ')"
contains "  the class chosen" "$T/body" "<option value=\"$CLASS\" selected>"
check "one subject" 200 "$(code $A "/admin/detyrat?lenda=$SUBJECT")"
check "  only its" "$(SQL "SELECT COUNT(*) FROM assignments a JOIN class_subjects cs ON cs.id = a.class_subject_id JOIN classes c ON c.id = cs.class_id WHERE c.academic_year_id = $YEAR AND cs.subject_id = $SUBJECT")" "$(grep -o 'class="table__primary table__link"' "$T/body" | wc -l | tr -d ' ')"
check "a title" 200 "$(code $A '/admin/detyrat?q=T18%20Skica')"
check "  finds only it" "1" "$(grep -o 'class="table__primary table__link"' "$T/body" | wc -l | tr -d ' ')"
check "a teacher's name" 200 "$(code $A '/admin/detyrat?q=Prov%C3%AB%20M%C3%ABsimdh%C3%ABn%C3%ABse')"
contains "  finds their assignments" "$T/body" 'T18 Detyra e kaluar'
check "odd filters are ignored" 200 "$(code $A '/admin/detyrat?klasa=abc&lenda=999999&gjendja=zzz&faqja=-1')"
contains "  " "$T/body" 'T18 Detyra e hapur'
check "a class of no year → all" 200 "$(code $A '/admin/detyrat?klasa=999999')"
contains "  " "$T/body" 'T18 Detyra e hapur'
check "arrays in the address" 200 "$(code $A '/admin/detyrat?klasa[]=1&q[]=x&gjendja[]=aktive')"
check "an assignment, read-only" 200 "$(code $A /admin/detyrat/$OPEN)"
contains "  its description, escaped" "$T/body" 'Pershkrimi &lt;script&gt;x&lt;/script&gt;'
contains "  its class's students" "$T/body" "$PUPIL_NAME"
lacks "  no way to change it" "$T/body" '/mesimdhenesi/detyrat/'
contains "  says who manages it" "$T/body" 'Detyrën e menaxhon mësimdhënësi i lëndës.'
check "a draft" 200 "$(code $A /admin/detyrat/$DRAFT)"
contains "  says the students do not see it" "$T/body" 'Detyra është ende skicë: nxënësit nuk e shohin.'
check "a past one" 200 "$(code $A /admin/detyrat/$PAST)"
contains "  leads to what was handed in" "$T/body" "href=\"/lms-system/admin/dorezimet/$SUB\""
check "what a student handed in" 200 "$(code $A /admin/dorezimet/$SUB)"
contains "  the text, escaped" "$T/body" 'Puna ime &lt;b&gt;x&lt;/b&gt;'
contains "  its state" "$T/body" 'Në pritje të vlerësimit'
contains "  back to its assignment" "$T/body" "href=\"/lms-system/admin/detyrat/$PAST\""
check "an unknown assignment → 404" 404 "$(code $A /admin/detyrat/999999)"
check "an unknown submission → 404" 404 "$(code $A /admin/dorezimet/999999)"
check "a teacher gets 403" 403 "$(code $M /admin/detyrat)"
check "  also for a submission" 403 "$(code $M /admin/dorezimet/$SUB)"
check "a student gets 403" 403 "$(code $S /admin/detyrat/$OPEN)"

echo "== Statistikat =="
check "the page" 200 "$(code $A /admin/statistikat)"
STUDENTS=$(SQL "SELECT COUNT(*) FROM enrollments en JOIN users u ON u.id = en.student_id WHERE en.academic_year_id = $YEAR AND u.status = 'active'")
SIGNED=$(SQL "SELECT COUNT(*) FROM enrollments en JOIN users u ON u.id = en.student_id WHERE en.academic_year_id = $YEAR AND u.status = 'active' AND u.last_login_at IS NOT NULL")
SHARE=$(SQL "SELECT ROUND(100 * $SIGNED / $STUDENTS)")
contains "  students who signed in, as the database counts them" "$T/body" "<span class=\"stat__value\">$SHARE%</span>"
contains "  " "$T/body" "$SIGNED nga $STUDENTS ·"
MARKS=$(SQL "SELECT COUNT(*) FROM grades g JOIN terms t ON t.id = g.term_id WHERE t.academic_year_id = $YEAR")
contains "  the year's marks" "$T/body" "<span class=\"stat__value\">$MARKS</span>"
FIVES=$(SQL "SELECT COUNT(*) FROM grades g JOIN terms t ON t.id = g.term_id WHERE t.academic_year_id = $YEAR AND g.grade = 5")
if [ "$MARKS" != "0" ]; then check "  how many fives" "$FIVES" "$(grep -o 'spread__count num">[0-9]*' "$T/body" | head -1 | sed 's/.*>//')"; fi
PUBLISHED=$(SQL "SELECT COUNT(*) FROM assignments a JOIN class_subjects cs ON cs.id = a.class_subject_id JOIN classes c ON c.id = cs.class_id WHERE c.academic_year_id = $YEAR AND a.status = 'published'")
contains "  published assignments" "$T/body" "<dt>Të publikuara</dt><dd>$PUBLISHED"
sed -n "/klasat\/$CLASS\"/,/<\/tr>/p" "$T/body" > "$T/row"
IN_CLASS=$(SQL "SELECT COUNT(*) FROM enrollments en JOIN users u ON u.id = en.student_id WHERE en.class_id = $CLASS AND u.status = 'active'")
DUE=$(SQL "SELECT COUNT(*) FROM assignments a JOIN class_subjects cs ON cs.id = a.class_subject_id WHERE cs.class_id = $CLASS AND a.status = 'published' AND a.due_at < NOW()")
HANDED=$(SQL "SELECT COUNT(*) FROM submissions sb JOIN assignments a ON a.id = sb.assignment_id JOIN class_subjects cs ON cs.id = a.class_subject_id
              JOIN enrollments en ON en.student_id = sb.student_id AND en.class_id = $CLASS JOIN users u ON u.id = sb.student_id AND u.status = 'active'
              WHERE cs.class_id = $CLASS AND a.status = 'published' AND a.due_at < NOW()")
contains "  the class's students" "$T/row" "data-label=\"Nxënës\" class=\"num\">$IN_CLASS</td>"
contains "  the class's share handed in" "$T/row" "data-label=\"Të dorëzuara\">$(SQL "SELECT ROUND(100 * $HANDED / ($DUE * $IN_CLASS))")%</td>"
contains "the sidebar leads here" "$T/body" 'href="/lms-system/admin/statistikat" aria-current="page"'
check "a teacher gets 403" 403 "$(code $M /admin/statistikat)"
check "a guest is sent to sign in" "302 /hyr" "$(go $G /admin/statistikat)"

restore
rm -rf "$T"
echo
echo "Passed: $pass  Failed: $fail"
[ "$fail" -eq 0 ]
