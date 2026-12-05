#!/usr/bin/env bash
# End-to-end test of the public website (T17): Ballina, Lajme (the list, a
# section, an article), Rreth nesh, Programet, Stafi, Pyetje të shpeshta and
# Kontakti, the footer, and the student dashboard's line of school news.
# Since T24 the staff and the principal's name are for signed-in readers only,
# and a figure the administrator sets ("900+") replaces the counted one.
# Everything shown must come from the school's data and nothing must be
# invented: the numbers, shifts, curriculum and staff are compared with the
# database, a text the school has not written is not shown, drafts never are.
# The contact form: what it refuses, the honeypot, the limit per network.
# Development database only; everything it adds or changes is put back.
#
#   bash tests/site_test.sh
cd "$(dirname "$0")/.." || exit 1
B="${BASE_URL:-http://localhost/lms-system}"
PHP="${PHP_BIN:-/c/xampp_ick/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp_ick/mysql/bin/mysql.exe}"
SQL() { "$MYSQL" -u root --default-character-set=utf8mb4 -N "${DB_NAME:-kuvendi_lms}" -e "$1"; }
# The activity log is kept as it was: what this run adds (the setup and clean-up included) is removed at exit, whatever happens
LOG_MARK=$(SQL "SELECT IFNULL(MAX(id), 0) FROM activity_log" | tr -d '\r')
trap 'SQL "DELETE FROM activity_log WHERE id > $LOG_MARK"' EXIT
YEAR="(SELECT id FROM academic_years WHERE is_current = 1)"
SETTINGS="'about_intro','about_body','principal_message','school_map_url','facebook_url','instagram_url','school_tagline','figure_students','figure_teachers','figure_classes','figure_subjects'"

restore() {
  for f in $(SQL "SELECT cover_image FROM posts WHERE title LIKE 'T17 %' AND cover_image IS NOT NULL" | tr -d '\r'); do rm -f "public/uploads/$f"; done
  SQL "DELETE FROM posts WHERE title LIKE 'T17 %';
       DELETE FROM faqs WHERE question LIKE 'T17 %';
       DELETE FROM useful_links WHERE title LIKE 'T17 %';
       DELETE FROM contact_messages WHERE subject LIKE 'T17 %' OR email LIKE '%@t17.test';"
  if [ -n "$(SQL "SHOW TABLES LIKE 't17_saved_settings'")" ]; then
    SQL "UPDATE settings s JOIN t17_saved_settings k ON k.setting_key = s.setting_key SET s.setting_value = k.setting_value;
         UPDATE teacher_profiles tp JOIN t17_saved_staff k ON k.user_id = tp.user_id SET tp.show_on_website = k.show_on_website;
         DROP TABLE t17_saved_settings, t17_saved_staff;"
  fi
  "$PHP" database/demo/test-accounts.php > /dev/null
}
restore
SQL "CREATE TABLE t17_saved_settings AS SELECT setting_key, setting_value FROM settings WHERE setting_key IN ($SETTINGS);
     CREATE TABLE t17_saved_staff AS SELECT user_id, show_on_website FROM teacher_profiles;
     UPDATE settings SET setting_value = '' WHERE setting_key IN ($SETTINGS);"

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
module() { sed -n "/id=\"$1\"/,/<\/section>/p" "$T/body" > "$T/mod"; }
setting(){ SQL "UPDATE settings SET setting_value = '$2' WHERE setting_key = '$1'"; }
hex32()  { head -c 16 /dev/urandom | od -An -tx1 | tr -d ' \n'; }

ADMIN=$(SQL "SELECT id FROM users WHERE username='prove.admin'")
LAJME=$(SQL "SELECT id FROM post_categories WHERE slug='lajme'")
ARRITJE=$(SQL "SELECT id FROM post_categories WHERE slug='arritje'")
SHPALLJE=$(SQL "SELECT id FROM post_categories WHERE slug='shpallje'")

# News of the test's own, newer than anything else: a featured one with a photo, an achievement,
# twelve more (so the list has a second page), a draft, and one whose title holds markup
COVER="posts/$(hex32).jpg"; cp public/assets/img/school.jpg "public/uploads/$COVER"
SQL "INSERT INTO posts (category_id, author_id, title, slug, excerpt, body, cover_image, cover_caption, is_featured, status, published_at) VALUES
       ($LAJME, $ADMIN, 'T17 Ne fokus', 't17-ne-fokus', 'T17 permbledhja e fokusit', 'T17 teksti i fokusit', '$COVER', 'T17 shkolla', 1, 'published', NOW() + INTERVAL 2 DAY),
       ($ARRITJE, $ADMIN, 'T17 Arritje', 't17-arritje', NULL, 'T17 **arritja** e nxenesve', NULL, NULL, 0, 'published', NOW() + INTERVAL 1 DAY),
       ($LAJME, $ADMIN, 'T17 Skice', 't17-skice', NULL, 'T17 skice', NULL, NULL, 1, 'draft', NULL),
       ($SHPALLJE, $ADMIN, 'T17 <b>Shenje</b>', 't17-shenje', 'T17 <i>permbledhje</i>', 'T17 <script>alert(1)</script>', NULL, NULL, 0, 'published', NOW() + INTERVAL 1 DAY - INTERVAL 1 HOUR);"
for n in $(seq -w 1 12); do
  SQL "INSERT INTO posts (category_id, author_id, title, slug, body, status, published_at)
       VALUES ($LAJME, $ADMIN, 'T17 Lajm $n', 't17-lajm-$n', 'T17 lajmi $n', 'published', NOW() + INTERVAL 1 DAY - INTERVAL 2 HOUR - INTERVAL $n MINUTE);"
done

G="$T/guest"
S="$T/student"; login $S ariana.gashi Nxenes-Demo-2026 >/dev/null

echo "== Ballina =="
check "Ballina"                                              "200" "$(code $G /)"
contains "…the school's statement, upright, “bashkë” in teal" "$T/body" 'Dija ndërtohet <span class="hero__accent">bashkë</span>.</h1>'
contains "…the school's name behind it, for every reader"    "$T/body" 'visually-hidden">Gjimnazi “Kuvendi i Arbërit”: </span>'
contains "…a lead made of facts"                             "$T/body" "Gjimnaz në Ferizaj me klasat X, XI dhe XII, në dy ndërrime."
setting school_tagline 'T17 fjalia e shkolles'
code $G / >/dev/null
contains "…the school's own sentence when it has one"        "$T/body" "T17 fjalia e shkolles"
setting school_tagline ''
code $G / >/dev/null
module feature-title
contains "Në fokus: the newest featured post"                "$T/mod" "T17 Ne fokus"
contains "…its summary as the quotation"                     "$T/mod" "feature__quote\">T17 permbledhja e fokusit<"
contains "…its photo"                                        "$T/body" "src=\"/lms-system/uploads/$COVER\""
lacks "…never a draft"                                       "$T/body" "T17 Skice"
module latest-title
contains "Lajmet e fundit: the next ones"                    "$T/mod" "T17 Arritje"
lacks "…not the one in focus again"                          "$T/mod" "T17 Ne fokus"
contains "…each leads to its article"                        "$T/mod" 'href="/lms-system/lajme/t17-arritje"'
contains "…a title's markup shown as text"                   "$T/body" "T17 &lt;b&gt;Shenje&lt;/b&gt;"
lacks "…never as markup"                                     "$T/body" "<b>Shenje"
STUDENTS=$(SQL "SELECT COUNT(*) FROM enrollments en JOIN users u ON u.id=en.student_id WHERE en.academic_year_id=$YEAR AND u.status='active'")
TEACHERS=$(SQL "SELECT COUNT(*) FROM teacher_profiles tp JOIN users u ON u.id=tp.user_id WHERE tp.show_on_website=1 AND u.role='teacher' AND u.status='active'")
CLASSES=$(SQL "SELECT COUNT(*) FROM classes WHERE academic_year_id=$YEAR")
SUBJECTS=$(SQL "SELECT COUNT(DISTINCT cs.subject_id) FROM class_subjects cs JOIN classes c ON c.id=cs.class_id WHERE c.academic_year_id=$YEAR")
contains "Shkolla në numra: students this year"              "$T/body" "<dt>Nxënës</dt><dd>$STUDENTS</dd>"
contains "…teachers on the site"                             "$T/body" "<dt>Mësimdhënës</dt><dd>$TEACHERS</dd>"
contains "…classes"                                          "$T/body" "<dt>Klasa</dt><dd>$CLASSES</dd>"
contains "…subjects taught"                                  "$T/body" "<dt>Lëndë</dt><dd>$SUBJECTS</dd>"
setting figure_students '900+'
code $G / >/dev/null
contains "…a figure the school set itself, as it is (T24)"   "$T/body" "<dt>Nxënës</dt><dd>900+</dd>"
contains "…the others still counted"                         "$T/body" "<dt>Klasa</dt><dd>$CLASSES</dd>"
code $G /rreth-nesh >/dev/null
contains "…the same figure on Rreth nesh"                    "$T/body" "<dt>Nxënës</dt><dd>900+</dd>"
setting figure_students ''
code $G / >/dev/null
contains "Programet: grade XI in both shifts"                "$T/body" "15 klasa, paradite dhe pasdite"
contains "…X in the afternoon"                               "$T/body" "15 klasa, pasdite"
module achievements-title
lacks "Arritjet: none shown twice on the page"               "$T/mod" "T17 Arritje"
lacks "no principal's word while there is none"             "$T/body" 'id="principal-title"'
setting principal_message 'T17 Fjala e drejtorit <script>x</script>.'
code $G / >/dev/null
contains "the principal's word once there is one"            "$T/body" "T17 Fjala e drejtorit &lt;script&gt;x&lt;/script&gt;."
contains "…signed by the role for a visitor (T24)"           "$T/body" 'pull-quote__by">Drejtori i shkollës<'
lacks "…never the principal's name for a visitor"           "$T/body" "Bajram Rexhepi"
code $S / >/dev/null
contains "…signed with the name for a signed-in student"     "$T/body" "Bajram Rexhepi, drejtor i shkollës"
setting principal_message ''
contains "the way into the portal"                           "$T/body" 'id="portal-title"'

echo; echo "== Lajme =="
check "the list"                                             "200" "$(code $G /lajme)"
contains "…the newest first, large"                          "$T/body" 'news-lead'
check "…the featured one leads it"                           "1" "$(sed -n '/news-lead/,/story-grid/p' $T/body | grep -c 'T17 Ne fokus')"
lacks "…never a draft"                                       "$T/body" "T17 Skice"
contains "…the sections with news, as pills"                 "$T/body" 'href="/lms-system/lajme/kategoria/arritje"'
contains "…“Të gjitha” marked"                               "$T/body" 'href="/lms-system/lajme" aria-current="page"'
contains "…twelve a page, then a second page"                "$T/body" 'href="/lms-system/lajme?faqja=2"'
check "page 2"                                               "200" "$(code $G '/lajme?faqja=2')"
lacks "…without the first page's news"                       "$T/body" "T17 Ne fokus"
check "odd pages never fail"                                 "200 200" "$(code $G '/lajme?faqja=abc'; echo -n ' '; code $G '/lajme?faqja%5B%5D=1')"
check "a section"                                            "200" "$(code $G /lajme/kategoria/arritje)"
contains "…its news"                                         "$T/body" "T17 Arritje"
lacks "…not the others'"                                     "$T/body" "T17 Lajm 01"
contains "…marked"                                           "$T/body" 'href="/lms-system/lajme/kategoria/arritje" aria-current="page"'
check "a section that does not exist → 404"                  "404" "$(code $G /lajme/kategoria/nuk-ekziston)"
check "an article"                                           "200" "$(code $G /lajme/t17-ne-fokus)"
contains "…its title"                                        "$T/body" 'id="article-title">T17 Ne fokus<'
contains "…its photo with its caption"                       "$T/body" "<figcaption>T17 shkolla</figcaption>"
contains "…its section leading to the section"               "$T/body" '<a href="/lms-system/lajme/kategoria/lajme">Lajme</a>'
contains "…more news below"                                  "$T/body" 'id="related-title"'
contains "…the address it is shared by"                      "$T/body" '<link rel="canonical" href="http://localhost/lms-system/lajme/t17-ne-fokus">'
contains "…shared as an article"                             "$T/body" '<meta property="og:type" content="article">'
contains "…with its photo"                                   "$T/body" "<meta property=\"og:image\" content=\"http://localhost/lms-system/uploads/$COVER\">"
contains "…its summary as the description"                  "$T/body" '<meta name="description" content="T17 permbledhja e fokusit">'
check "an article with markup in it"                         "200" "$(code $G /lajme/t17-shenje)"
contains "…its text escaped"                                 "$T/body" "T17 &lt;script&gt;alert(1)&lt;/script&gt;"
lacks "…never run"                                           "$T/body" "<script>alert"
contains "…its title escaped in the page title too"          "$T/body" "<title>T17 &lt;b&gt;Shenje&lt;/b&gt; · "
check "a draft → 404"                                        "404" "$(code $G /lajme/t17-skice)"
check "an address that does not exist → 404"                 "404" "$(code $G /lajme/nuk-ekziston-asgje)"
check "an address with odd characters → 404"                 "404" "$(code $G '/lajme/T17-NE-FOKUS')"
SQL "UPDATE posts SET status='draft' WHERE slug='t17-arritje'"
check "taken back to a draft: gone from the site"            "404" "$(code $G /lajme/t17-arritje)"
SQL "UPDATE posts SET status='published' WHERE slug='t17-arritje'"

echo; echo "== Rreth nesh =="
check "Rreth nesh"                                           "200" "$(code $G /rreth-nesh)"
contains "…the school's name"                                "$T/body" 'class="page-intro__title">Gjimnazi “Kuvendi i Arbërit”<'
contains "…a lead made of facts while it has none of its own" "$T/body" "Gjimnaz në Ferizaj, me $CLASSES klasa në dy ndërrime."
read -r M_FROM M_TO <<< "$(SQL "SELECT TIME_FORMAT(MIN(starts_at),'%H:%i'), TIME_FORMAT(MAX(ends_at),'%H:%i') FROM lesson_periods WHERE shift=1")"
read -r A_FROM A_TO <<< "$(SQL "SELECT TIME_FORMAT(MIN(starts_at),'%H:%i'), TIME_FORMAT(MAX(ends_at),'%H:%i') FROM lesson_periods WHERE shift=2")"
contains "…the morning's hours"                              "$T/body" "shift__time\">$M_FROM–$M_TO<"
contains "…the afternoon's"                                  "$T/body" "shift__time\">$A_FROM–$A_TO<"
contains "…which grades, how many classes"                   "$T/body" "klasat XI (7) dhe klasat XII (15)"
lacks "…not the principal's name for a visitor (T24)"       "$T/body" "Bajram Rexhepi"
contains "…the address"                                      "$T/body" "Rruga “Fatmir Hasani” nr. 14, 70000 Ferizaj"
lacks "…no map while there is none"                          "$T/body" "Shihni në hartë"
lacks "…no text the school has not written"                  "$T/body" 'class="prose about__text"'
setting about_intro 'T17 Hyrja e shkolles.'
setting about_body 'T17 Paragrafi i pare.\n\nT17 Paragrafi i dyte me <b>shenja</b>.'
setting school_map_url 'https://maps.example.com/t17'
setting facebook_url 'javascript:alert(1)'
code $G /rreth-nesh >/dev/null
contains "the school's own introduction"                     "$T/body" '<p class="lead">T17 Hyrja e shkolles.</p>'
contains "…its text, in paragraphs"                          "$T/body" "<p>T17 Paragrafi i pare.</p><p>T17 Paragrafi i dyte me &lt;b&gt;shenja&lt;/b&gt;.</p>"
contains "…the map"                                          "$T/body" 'href="https://maps.example.com/t17" rel="noopener noreferrer" target="_blank">Shihni në hartë'
lacks "…an address that is not http(s) is never a link"     "$T/body" 'href="javascript'
code $S /rreth-nesh >/dev/null
contains "the principal, for a signed-in student"            "$T/body" "Drejtor i shkollës: <strong>Bajram Rexhepi</strong>"

echo; echo "== Programet =="
check "Programet"                                            "200" "$(code $G /programet)"
for level in 10 11 12; do
  N=$(SQL "SELECT COUNT(*) FROM grade_subjects gs JOIN subjects s ON s.id=gs.subject_id WHERE gs.grade_level=$level AND s.is_active=1")
  H=$(SQL "SELECT SUM(gs.weekly_hours) FROM grade_subjects gs JOIN subjects s ON s.id=gs.subject_id WHERE gs.grade_level=$level AND s.is_active=1")
  sed -n "/id=\"klasa-$level\"/,/<\/section>/p" $T/body > $T/grade
  check "grade $level: its subjects"                         "$N" "$(grep -c '<th scope="row">' $T/grade | awk '{print $1 - 1}')"
  contains "…its lessons a week"                             "$T/grade" "<th scope=\"row\">Gjithsej</th><td class=\"num\">$H</td>"
done
contains "XII studies Astronomi, 2 a week"                   "$T/body" '<th scope="row">Astronomi</th>'
ELECTIVE=$(SQL "SELECT COUNT(*) FROM class_subjects cs JOIN classes c ON c.id=cs.class_id JOIN subjects s ON s.id=cs.subject_id WHERE c.academic_year_id=$YEAR AND s.name LIKE 'Orientim n%'")
contains "…its elective, in how many classes"                "$T/body" "<strong>Orientim në karrierë</strong>, lëndë zgjedhore në vend të “Mësim zgjedhor”,"
contains "…the number of classes"                            "$T/body" "në $ELECTIVE klasa."

echo; echo "== Stafi =="
V="$T/visitor"
check "a visitor is asked to sign in first (T24)"           "302 /hyr" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -b $V -c $V $B/stafi | sed "s#$B##")"
check "…and is brought back to Stafi after signing in"       "302 /stafi" "$(login $V ariana.gashi Nxenes-Demo-2026)"
check "Stafi, signed in"                                     "200" "$(code $S /stafi)"
check "…every teacher the site may show"                     "$TEACHERS" "$(grep -c 'class="person"' $T/body)"
contains "…with the subjects they teach"                     "$T/body" "Matematikë · Orientim në karrierë"
contains "…and the class they lead"                          "$T/body" "Klasa kujdestare: XII-1"
lacks "…no demo teachers"                                    "$T/body" "Demo Matematik"
sed -n '/class="staff-group"/,/<footer/p' $T/body > $T/staff
lacks "…no e-mail of anyone"                                 "$T/staff" "@"
HIDDEN=$(SQL "SELECT u.id FROM users u JOIN teacher_profiles tp ON tp.user_id=u.id WHERE u.username='enver.bajrami'")
SQL "UPDATE teacher_profiles SET show_on_website=0 WHERE user_id=$HIDDEN"
code $S /stafi >/dev/null
lacks "a teacher kept off the site is not shown"             "$T/body" "Enver Bajrami"
check "…one less"                                            "$((TEACHERS - 1))" "$(grep -c 'class="person"' $T/body)"
SQL "UPDATE teacher_profiles SET show_on_website=1 WHERE user_id=$HIDDEN"

echo; echo "== Pyetje të shpeshta =="
SQL "DELETE FROM faqs WHERE question LIKE 'T17 %'"
FAQS=$(SQL "SELECT COUNT(*) FROM faqs WHERE is_published=1")
code $G /pyetje-te-shpeshta >/dev/null
if [ "$FAQS" = "0" ]; then contains "none yet: says so, and where to ask" "$T/body" "Ende nuk ka pyetje të publikuara."; fi
SQL "INSERT INTO faqs (question, answer, sort_order, is_published) VALUES
       ('T17 Pyetja e dyte?', 'T17 Pergjigjja e dyte.', 202, 1),
       ('T17 Pyetja e pare?', 'T17 Pergjigjja <b>e pare</b>.', 201, 1),
       ('T17 Pyetja e fshehur?', 'T17 fshehur', 200, 0);"
check "the questions"                                        "200" "$(code $G /pyetje-te-shpeshta)"
check "…in their order"                                      "yes" "$(a=$(grep -n 'T17 Pyetja e pare' $T/body | cut -d: -f1); b=$(grep -n 'T17 Pyetja e dyte' $T/body | cut -d: -f1); [ -n "$a" ] && [ -n "$b" ] && [ "$a" -lt "$b" ] && echo yes || echo no)"
contains "…each opening to its answer"                       "$T/body" '<summary class="faq__question">T17 Pyetja e pare?</summary>'
contains "…the answer escaped"                               "$T/body" "T17 Pergjigjja &lt;b&gt;e pare&lt;/b&gt;."
lacks "…not an unpublished one"                              "$T/body" "T17 Pyetja e fshehur"

echo; echo "== Kontakti =="
check "Kontakti"                                             "200" "$(code $G /kontakti)"
contains "…the form, protected"                              "$T/body" 'name="_token"'
contains "…the hidden field for robots"                      "$T/body" 'class="contact__trap" aria-hidden="true"'
contains "…the school's details"                             "$T/body" 'href="tel:+38349923828"'
check "nothing filled in"                                    "422 " "$(post $G /kontakti /kontakti --data-urlencode name= --data-urlencode email= --data-urlencode subject= --data-urlencode message=)"
contains "…the name asked for"                               "$T/body" "Shkruani emrin tuaj."
contains "…the e-mail"                                       "$T/body" "Shkruani email-in tuaj, që t’ju përgjigjemi."
contains "…the subject"                                      "$T/body" "Shkruani temën e mesazhit."
contains "…the message"                                      "$T/body" "Shkruani mesazhin."
check "an e-mail that is not one"                            "422 " "$(post $G /kontakti /kontakti --data-urlencode 'name=T17 Prind' --data-urlencode email=jo-email --data-urlencode 'subject=T17 Tema' --data-urlencode message=T17)"
contains "…says so"                                          "$T/body" "Shkruani një adresë email të vlefshme"
contains "…what was typed is kept, escaped"                  "$T/body" 'value="T17 Prind"'
check "a message over 5 000 characters"                      "422 " "$(post $G /kontakti /kontakti --data-urlencode 'name=T17 Prind' --data-urlencode email=prind@t17.test --data-urlencode 'subject=T17 Tema' --data-urlencode "message=$(printf 'x%.0s' $(seq 1 5001))")"
check "markup typed in a field"                              "422 " "$(post $G /kontakti /kontakti --data-urlencode 'name=<script>alert(1)</script>' --data-urlencode email= --data-urlencode 'subject=T17 Tema' --data-urlencode message=T17)"
contains "…is shown back as text"                            "$T/body" 'value="&lt;script&gt;alert(1)&lt;/script&gt;"'
check "…nothing stored by any of them"                       "0" "$(SQL "SELECT COUNT(*) FROM contact_messages WHERE subject LIKE 'T17 %' OR email LIKE '%@t17.test'")"
check "a message"                                            "302 /kontakti" "$(post $G /kontakti /kontakti --data-urlencode 'name=T17 Prind' --data-urlencode email=prind@t17.test --data-urlencode 'subject=T17 Tema' --data-urlencode 'message=T17 Pershendetje')"
code $G /kontakti >/dev/null
contains "…thanked for"                                      "$T/body" "Faleminderit. Mesazhi juaj u dërgua"
check "…stored for the inbox"                                "T17 Prind prind@t17.test T17 Tema" "$(SQL "SELECT CONCAT_WS(' ', name, email, subject) FROM contact_messages WHERE email='prind@t17.test'")"
IP=$(SQL "SELECT ip_address FROM contact_messages WHERE email='prind@t17.test'")
check "…with the sender's network"                           "1" "$([ -n "$IP" ] && echo 1 || echo 0)"
check "a robot that fills the hidden field"                  "302 /kontakti" "$(post $G /kontakti /kontakti --data-urlencode 'name=T17 Robot' --data-urlencode email=robot@t17.test --data-urlencode 'subject=T17 Spam' --data-urlencode message=T17 --data-urlencode website=http://spam.example)"
check "…is thanked, and nothing is kept"                     "0" "$(SQL "SELECT COUNT(*) FROM contact_messages WHERE email='robot@t17.test'")"
SQL "INSERT INTO contact_messages (name, email, subject, message, ip_address) VALUES
       ('T17 Shume', 'a@t17.test', 'T17 1', 'x', '$IP'), ('T17 Shume', 'b@t17.test', 'T17 2', 'x', '$IP'),
       ('T17 Shume', 'c@t17.test', 'T17 3', 'x', '$IP'), ('T17 Shume', 'd@t17.test', 'T17 4', 'x', '$IP');"
check "the sixth in ten minutes from one network"            "429 " "$(post $G /kontakti /kontakti --data-urlencode 'name=T17 Prind' --data-urlencode email=gjashte@t17.test --data-urlencode 'subject=T17 Tema' --data-urlencode message=T17)"
contains "…asked to try later"                               "$T/body" "Nga ky rrjet janë dërguar shumë mesazhe në pak kohë."
check "…not stored"                                          "0" "$(SQL "SELECT COUNT(*) FROM contact_messages WHERE email='gjashte@t17.test'")"
SQL "UPDATE contact_messages SET created_at = NOW() - INTERVAL 11 MINUTE WHERE email LIKE '%@t17.test'"
check "ten minutes later it goes through"                    "302 /kontakti" "$(post $G /kontakti /kontakti --data-urlencode 'name=T17 Prind' --data-urlencode email=pas@t17.test --data-urlencode 'subject=T17 Tema' --data-urlencode message=T17)"
check "without the form's token → 403"                       "403" "$(curl -s -o /dev/null -w '%{http_code}' -X POST --data 'name=x' $B/kontakti)"

echo; echo "== The footer =="
SQL "INSERT INTO useful_links (title, url, description, sort_order) VALUES
       ('T17 Ministria', 'https://masht.example.org', 'T17 pershkrim', 1),
       ('T17 E rrezikshme', 'javascript:alert(1)', NULL, 2);"
setting facebook_url 'https://facebook.example.com/t17'
code $G /programet >/dev/null
contains "useful links, in a column of their own"            "$T/body" '<h2 id="footer-links">Lidhje të dobishme</h2>'
contains "…opening apart"                                    "$T/body" 'href="https://masht.example.org" rel="noopener noreferrer" target="_blank" title="T17 pershkrim">T17 Ministria'
lacks "…an address that is not http(s) is left out"         "$T/body" "T17 E rrezikshme"
contains "the school's page on a social network"             "$T/body" 'href="https://facebook.example.com/t17" rel="noopener noreferrer" target="_blank">Facebook'
contains "the contact details from the settings"             "$T/body" 'href="mailto:imersion7@gmail.com"'
contains "the questions in the footer"                       "$T/body" 'href="/lms-system/pyetje-te-shpeshta"'

echo; echo "== The student's dashboard: a line of school news =="
check "Paneli"                                               "200" "$(code $S /nxenesi)"
contains "…the newest news of the school"                    "$T/body" 'Nga shkolla: <a href="/lms-system/lajme/t17-ne-fokus">T17 Ne fokus</a>'

echo; echo "== Navigation and pages =="
code $G /lajme/t17-ne-fokus >/dev/null
contains "Lajme marked in the menu on an article"            "$T/body" 'href="/lms-system/lajme" aria-current="page"'
check "every page of a visitor's menu answers"              "200 200 200 200 200" "$(for p in / /rreth-nesh /lajme /programet /kontakti; do echo -n "$(code $G $p) "; done | sed 's/ $//')"
code $G / >/dev/null
lacks "…a visitor's menu has no Stafi (T24)"                 "$T/body" 'href="/lms-system/stafi"'
code $S / >/dev/null
contains "…a signed-in reader's menu has it"                 "$T/body" 'href="/lms-system/stafi"'
check "a POST to a page that only shows → 405"               "405" "$(curl -s -o /dev/null -w '%{http_code}' -X POST $B/stafi)"

restore
check "everything the test added is gone"                    "0" "$(SQL "SELECT (SELECT COUNT(*) FROM posts WHERE title LIKE 'T17 %') + (SELECT COUNT(*) FROM faqs WHERE question LIKE 'T17 %')
                                                                      + (SELECT COUNT(*) FROM useful_links WHERE title LIKE 'T17 %') + (SELECT COUNT(*) FROM contact_messages WHERE email LIKE '%@t17.test')")"
check "…and the photo"                                       "no" "$([ -f "public/uploads/$COVER" ] && echo yes || echo no)"

echo; echo "RESULT: $pass passed, $fail failed"
rm -r "$T"
[ "$fail" -eq 0 ]
