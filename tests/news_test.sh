#!/usr/bin/env bash
# End-to-end test of the news (T16, W6): the administrator writes a post as a
# draft or publishes it at once, reads it as it will appear, changes it, its
# cover and whether it leads "Në fokus", publishes it, takes it back to a
# draft and deletes it; the sections of the news are added, renamed, put in
# order and deleted while empty. Also: what the form and the photo checks
# refuse (nothing stored), addresses made from Albanian titles, the markup
# shown safely, files on disk, the activity log, who may, and the dashboard.
# Development database only; everything it adds is removed again.
#
#   bash tests/news_test.sh
cd "$(dirname "$0")/.." || exit 1
B="${BASE_URL:-http://localhost/lms-system}"
PHP="${PHP_BIN:-/c/xampp_ick/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp_ick/mysql/bin/mysql.exe}"
SQL() { "$MYSQL" -u root --default-character-set=utf8mb4 -N "${DB_NAME:-kuvendi_lms}" -e "$1"; }
UPLOADS=public/uploads/posts

restore() {
  for f in $(SQL "SELECT cover_image FROM posts WHERE title LIKE 'T16 %' AND cover_image IS NOT NULL" | tr -d '\r'); do rm -f "public/uploads/$f"; done
  SQL "DELETE FROM posts WHERE title LIKE 'T16 %';
       DELETE FROM post_categories WHERE name LIKE 'T16 %';"
  if [ -n "$(SQL "SHOW TABLES LIKE 't16_saved_log'")" ]; then
    SQL "DELETE FROM activity_log WHERE id > (SELECT last_id FROM t16_saved_log); DROP TABLE t16_saved_log;"
  fi
  rm -f "$UPLOADS/t16-probe.php"
  "$PHP" database/demo/test-accounts.php > /dev/null
}
restore
SQL "CREATE TABLE t16_saved_log AS SELECT IFNULL(MAX(id), 0) AS last_id FROM activity_log;"
mkdir -p "$UPLOADS"
FILES_BEFORE=$(ls "$UPLOADS" | wc -l)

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
# The post form, sent as the browser sends it (multipart, with the photo when there is one)
form()   { local jar=$1 path=$2 page=$3; shift 3; local t; t=$(token "$jar" "$page")
           curl -s -o "$T/body" -w "%{http_code} %{redirect_url}" -b "$jar" -c "$jar" --form-string "_token=$t" "$@" "$B$path" | sed "s#$B##"; }
win()    { cygpath -w "$1"; }
text()   { printf '%s' "$2" > "$T/$1"; echo "$1=<$(win "$T/$1")"; }   # a UTF-8 field value, read from a file
post_id(){ SQL "SELECT MAX(id) FROM posts WHERE title = '$1'"; }
col()    { SQL "SELECT $2 FROM posts WHERE id = $1"; }
logged() { SQL "SELECT CONCAT(user_id, ' ', action) FROM activity_log WHERE subject_type = 'post' AND subject_id = $1 ORDER BY id DESC LIMIT 1"; }
log_count() { SQL "SELECT COUNT(*) FROM activity_log WHERE id > (SELECT last_id FROM t16_saved_log)"; }
files()  { ls "$UPLOADS" | wc -l; }

ADMIN=$(SQL "SELECT id FROM users WHERE username='prove.admin'")
LAJME=$(SQL "SELECT id FROM post_categories WHERE slug='lajme'")
ARRITJE=$(SQL "SELECT id FROM post_categories WHERE slug='arritje'")
POSTS_BEFORE=$(SQL "SELECT COUNT(*) FROM posts")

# Photos: the school's (JPG 640×480), the favicon (PNG 447×447), and some that are not what they say
JPG=public/assets/img/school.jpg
PNG=public/assets/img/favicon.png
"$PHP" -r '$w=120;$h=60;$row="\x00".str_repeat("\x00\x7a\x8c",$w);$c=fn($t,$d)=>pack("N",strlen($d)).$t.$d.pack("N",crc32($t.$d));
           echo "\x89PNG\r\n\x1a\n".$c("IHDR",pack("NNCCCCC",$w,$h,8,2,0,0,0)).$c("IDAT",gzcompress(str_repeat($row,$h))).$c("IEND","");' > "$T/small.png"
printf '<?php echo "ran"; ?>' > "$T/script.jpg"
printf '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><rect width="900" height="500"/></svg>' > "$T/drawing.svg"
cp "$PNG" "$T/png-named.jpg"
head -c 5300000 /dev/zero > "$T/huge.jpg"
: > "$T/empty.jpg"

A="$T/admin";   login $A prove.admin Prove-Admin-2026 >/dev/null
M="$T/teacher"; login $M prove.mesimdhenes Prove-Mesimdhenes-2026 >/dev/null
S="$T/student"; login $S prove.nxenes Prove-Nxenes-2026 >/dev/null
G="$T/guest"

echo "== The list and the form =="
check "Lajmet"                                               "200" "$(code $A /admin/lajmet)"
contains "…write one"                                        "$T/body" 'href="/lms-system/admin/lajmet/shto"'
contains "…the sections"                                     "$T/body" 'href="/lms-system/admin/kategorite"'
check "the form"                                             "200" "$(code $A /admin/lajmet/shto)"
contains "…sent with its photo"                              "$T/body" 'enctype="multipart/form-data"'
contains "…Lajme chosen first"                               "$T/body" "value=\"$LAJME\" selected"
contains "…Enter only saves"                                 "$T/body" 'class="visually-hidden" type="submit" name="veprimi" value="ruaj"'
contains "…how the text is written"                          "$T/body" "Si shkruhet teksti"
check "?kategoria= chooses the section"                      "200" "$(code $A "/admin/lajmet/shto?kategoria=$ARRITJE")"
contains "…Arritje"                                          "$T/body" "value=\"$ARRITJE\" selected"

echo; echo "== What the form refuses (nothing saved, nothing stored) =="
FILES=$(files)
check "no title"                                             "422 " "$(form $A /admin/lajmet/shto /admin/lajmet/shto --form-string title= --form-string category_id=$LAJME --form-string body=T16)"
contains "…says so"                                          "$T/body" "Shkruani titullin e lajmit."
check "a title of signs only"                                "422 " "$(form $A /admin/lajmet/shto /admin/lajmet/shto --form-string 'title=!!! ???' --form-string category_id=$LAJME --form-string body=T16)"
contains "…says so"                                          "$T/body" "Titulli duhet të ketë të paktën një shkronjë ose shifër."
check "a title over 220 characters"                          "422 " "$(form $A /admin/lajmet/shto /admin/lajmet/shto --form-string "title=T16 $(printf 'a%.0s' $(seq 1 220))" --form-string category_id=$LAJME --form-string body=T16)"
check "a section that does not exist"                        "422 " "$(form $A /admin/lajmet/shto /admin/lajmet/shto --form-string 'title=T16 Pa kategori' --form-string category_id=99999 --form-string body=T16)"
contains "…says so"                                          "$T/body" "Zgjidhni kategorinë e lajmit."
check "no text"                                              "422 " "$(form $A /admin/lajmet/shto /admin/lajmet/shto --form-string 'title=T16 Pa tekst' --form-string category_id=$LAJME --form-string body=)"
contains "…says so"                                          "$T/body" "Shkruani tekstin e lajmit."
check "a summary over 400 characters"                        "422 " "$(form $A /admin/lajmet/shto /admin/lajmet/shto --form-string 'title=T16 Permbledhje' --form-string category_id=$LAJME --form-string body=T16 --form-string "excerpt=$(printf 'b%.0s' $(seq 1 401))")"
check "a list where the title belongs"                       "422 " "$(form $A /admin/lajmet/shto /admin/lajmet/shto --form-string 'title[]=x' --form-string category_id=$LAJME --form-string body=T16)"
check "a script named .jpg"                                  "422 " "$(form $A /admin/lajmet/shto /admin/lajmet/shto --form-string 'title=T16 Skript' --form-string category_id=$LAJME --form-string body=T16 -F "cover=@$(win $T/script.jpg)")"
contains "…is not a photo"                                   "$T/body" "Skedari i zgjedhur nuk është fotografi JPG e vlefshme."
check "an SVG drawing"                                       "422 " "$(form $A /admin/lajmet/shto /admin/lajmet/shto --form-string 'title=T16 SVG' --form-string category_id=$LAJME --form-string body=T16 -F "cover=@$(win $T/drawing.svg)")"
contains "…only JPG, PNG or WebP"                            "$T/body" "Fotografia duhet të jetë JPG, PNG ose WebP."
check "a PNG named .jpg"                                     "422 " "$(form $A /admin/lajmet/shto /admin/lajmet/shto --form-string 'title=T16 PNG' --form-string category_id=$LAJME --form-string body=T16 -F "cover=@$(win $T/png-named.jpg)")"
check "a photo too small (120 × 60)"                         "422 " "$(form $A /admin/lajmet/shto /admin/lajmet/shto --form-string 'title=T16 E vogel' --form-string category_id=$LAJME --form-string body=T16 -F "cover=@$(win $T/small.png)")"
contains "…says how large it must be"                        "$T/body" "Fotografia është shumë e vogël: duhet të paktën 400 × 200 piksel."
check "a file over 5 MB"                                     "422 " "$(form $A /admin/lajmet/shto /admin/lajmet/shto --form-string 'title=T16 E madhe' --form-string category_id=$LAJME --form-string body=T16 -F "cover=@$(win $T/huge.jpg)")"
contains "…says so"                                          "$T/body" "Fotografia është më e madhe se 5 MB."
check "an empty file"                                        "422 " "$(form $A /admin/lajmet/shto /admin/lajmet/shto --form-string 'title=T16 Bosh' --form-string category_id=$LAJME --form-string body=T16 -F "cover=@$(win $T/empty.jpg)")"
check "a good photo with a form that has errors"             "422 " "$(form $A /admin/lajmet/shto /admin/lajmet/shto --form-string title= --form-string category_id=$LAJME --form-string body=T16 -F "cover=@$(win $JPG)")"
contains "…has to be chosen again"                           "$T/body" "Fotografinë e zgjedhur duhet ta zgjidhni përsëri."
check "…no post was saved"                                   "$POSTS_BEFORE" "$(SQL "SELECT COUNT(*) FROM posts")"
check "…no file was stored"                                  "$FILES" "$(files)"
check "…nothing logged"                                      "0" "$(log_count)"

echo; echo "== A draft, from an Albanian title =="
BODY=$'Teksti i pare me **fjale te theksuara** dhe *te pjerreta*.\n\n## Nentitulli\n- pika e pare\n- pika e dyte\n\n1. hapi i pare\n\n> Nje citim i vecuar.\n\nLidhja: [faqja](https://example.com/a?b=1&c=2), e rrezikshmja [kliko](javascript:alert(1)) dhe <script>alert(1)</script> si tekst.'
R=$(form $A /admin/lajmet/shto /admin/lajmet/shto -F "$(text title 'T16 Dy nxënës fitojnë Hackathonin Kombëtar!')" --form-string category_id=$ARRITJE -F "$(text body "$BODY")" --form-string 'excerpt=T16 Permbledhja e shkurter.' --form-string veprimi=ruaj -F "cover=@$(win $JPG)" -F "$(text cover_caption 'Ekipi në Prishtinë')")
P1=$(echo "$R" | grep -oE '[0-9]+$')
check "saved as a draft, leading to its preview"             "302 /admin/lajmet/$P1" "$R"
R=$(form $A /admin/lajmet/shto /admin/lajmet/shto -F "$(text title 'T16 Dy nxënës fitojnë Hackathonin Kombëtar!')" --form-string category_id=$ARRITJE --form-string body=T16 --form-string veprimi=ruaj)
P1B=$(echo "$R" | grep -oE '[0-9]+$')
check "a draft"                                              "draft" "$(col $P1 status)"
check "…not published"                                       "NULL" "$(col $P1 "IFNULL(published_at, 'NULL')")"
check "…its address from the title, without ë"               "t16-dy-nxenes-fitojne-hackathonin-kombetar" "$(col $P1 slug)"
check "the same title again: its own address"                "t16-dy-nxenes-fitojne-hackathonin-kombetar-2" "$(col $P1B slug)"
check "…in its section"                                      "$ARRITJE" "$(col $P1 category_id)"
check "…the text kept as it was typed"                       "1" "$(SQL "SELECT body LIKE '%**fjale te theksuara**%' FROM posts WHERE id=$P1")"
COVER=$(col $P1 cover_image)
check "…its photo under a random name"                       "1" "$(echo "$COVER" | grep -cE '^posts/[a-f0-9]{32}\.jpg$')"
check "…on disk, byte for byte"                              "$(md5sum < $JPG | cut -c1-32)" "$(md5sum < public/uploads/$COVER | cut -c1-32)"
check "…with its caption"                                    "1" "$(SQL "SELECT cover_caption LIKE 'Ekipi n% Prishtin%' FROM posts WHERE id=$P1")"
check "…logged as written"                                   "$ADMIN post.created" "$(logged $P1)"

echo; echo "== The preview: the post as it will read =="
check "its page"                                             "200" "$(code $A /admin/lajmet/$P1)"
contains "…a draft"                                          "$T/body" 'badge badge--warning">Skicë<'
contains "…as it will appear once published"                 "$T/body" "Parapamja: kështu do të shfaqet lajmi sapo ta publikoni."
contains "…the section and the day"                          "$T/body" "Arritje"
contains "…the title"                                        "$T/body" 'id="article-title">T16 Dy nxënës fitojnë Hackathonin Kombëtar!<'
contains "…the summary"                                      "$T/body" 'article__lead">T16 Permbledhja e shkurter.<'
contains "…the photo, with its size"                         "$T/body" "src=\"/lms-system/uploads/$COVER\" alt=\"\" width=\"640\" height=\"480\""
contains "…and its caption"                                  "$T/body" "<figcaption>Ekipi në Prishtinë</figcaption>"
contains "bold"                                              "$T/body" "<strong>fjale te theksuara</strong>"
contains "italic"                                            "$T/body" "<em>te pjerreta</em>"
contains "a heading"                                         "$T/body" "<h2>Nentitulli</h2>"
contains "a list"                                            "$T/body" "<ul><li>pika e pare</li><li>pika e dyte</li></ul>"
contains "a numbered list"                                   "$T/body" "<ol><li>hapi i pare</li></ol>"
contains "a quotation"                                       "$T/body" "<blockquote><p>Nje citim i vecuar.</p></blockquote>"
contains "a link, opening apart"                             "$T/body" 'href="https://example.com/a?b=1&amp;c=2" rel="noopener noreferrer nofollow" target="_blank">faqja</a>'
lacks "…never javascript:"                                   "$T/body" 'href="javascript'
contains "markup typed as text stays text"                   "$T/body" "&lt;script&gt;alert(1)&lt;/script&gt; si tekst"
lacks "…never a script"                                      "$T/body" "<script>alert"
contains "the address it will have"                          "$T/body" "/lajme/t16-dy-nxenes-fitojne-hackathonin-kombetar<"
check "the photo is served as an image"                      "200" "$(curl -s -o /dev/null -w '%{http_code}' $B/uploads/$COVER)"
check "…a JPEG"                                              "image/jpeg" "$(curl -s -D - -o /dev/null $B/uploads/$COVER | grep -i '^content-type' | tr -d '\r' | awk '{print $2}')"
check "…not to be sniffed as anything else"                  "nosniff" "$(curl -s -D - -o /dev/null $B/uploads/$COVER | grep -i '^x-content-type-options' | tr -d '\r' | awk '{print $2}')"
printf '<?php echo "ran"; ?>' > "$UPLOADS/t16-probe.php"
check "a script put among the photos is never run"           "403" "$(curl -s -o $T/probe -w '%{http_code}' $B/uploads/posts/t16-probe.php)"
lacks "…nothing ran"                                         "$T/probe" "^ran"
rm -f "$UPLOADS/t16-probe.php"

echo; echo "== Changing a draft =="
check "the edit form"                                        "200" "$(code $A /admin/lajmet/$P1/ndrysho)"
contains "…shows the photo it has"                           "$T/body" "src=\"/lms-system/uploads/$COVER\""
contains "…its address follows the title until published"    "$T/body" "ndjek titullin derisa lajmi të publikohet"
check "a new title: the address follows"                     "302 /admin/lajmet/$P1" "$(form $A /admin/lajmet/$P1/ndrysho /admin/lajmet/$P1/ndrysho -F "$(text title 'T16 Çeta e Ëndrrave fiton')" --form-string category_id=$ARRITJE -F "$(text body "$BODY")" --form-string 'excerpt=T16 Permbledhja e shkurter.' -F "$(text cover_caption 'Ekipi në Prishtinë')" --form-string veprimi=ruaj)"
check "…ç and ë written plainly"                             "t16-ceta-e-endrrave-fiton" "$(col $P1 slug)"
check "…still a draft (Enter only saves)"                    "draft" "$(col $P1 status)"
check "…the photo kept"                                      "$COVER" "$(col $P1 cover_image)"
check "…logged"                                              "$ADMIN post.updated" "$(logged $P1)"
LOGS=$(log_count)
check "saving it unchanged"                                  "302 /admin/lajmet/$P1" "$(form $A /admin/lajmet/$P1/ndrysho /admin/lajmet/$P1/ndrysho -F "$(text title 'T16 Çeta e Ëndrrave fiton')" --form-string category_id=$ARRITJE -F "$(text body "$BODY")" --form-string 'excerpt=T16 Permbledhja e shkurter.' -F "$(text cover_caption 'Ekipi në Prishtinë')" --form-string veprimi=ruaj)"
code $A /admin/lajmet/$P1 >/dev/null
contains "…says there was nothing to change"                 "$T/body" "Nuk kishte asgjë për të ndryshuar."
check "…logs nothing"                                        "$LOGS" "$(log_count)"
check "a new photo replaces the old one"                     "302 /admin/lajmet/$P1" "$(form $A /admin/lajmet/$P1/ndrysho /admin/lajmet/$P1/ndrysho -F "$(text title 'T16 Çeta e Ëndrrave fiton')" --form-string category_id=$ARRITJE -F "$(text body "$BODY")" -F "$(text cover_caption 'Ekipi në Prishtinë')" --form-string veprimi=ruaj -F "cover=@$(win $PNG)")"
NEWCOVER=$(col $P1 cover_image)
check "…a PNG now"                                           "1" "$(echo "$NEWCOVER" | grep -cE '^posts/[a-f0-9]{32}\.png$')"
check "…the old one gone from disk"                          "no" "$([ -f public/uploads/$COVER ] && echo yes || echo no)"
check "…an emptied summary is none"                          "NULL" "$(col $P1 "IFNULL(excerpt, 'NULL')")"
check "taking the photo off"                                 "302 /admin/lajmet/$P1" "$(form $A /admin/lajmet/$P1/ndrysho /admin/lajmet/$P1/ndrysho -F "$(text title 'T16 Çeta e Ëndrrave fiton')" --form-string category_id=$ARRITJE -F "$(text body "$BODY")" -F "$(text cover_caption 'Ekipi në Prishtinë')" --form-string remove_cover=1 --form-string veprimi=ruaj)"
check "…no photo"                                            "NULL" "$(col $P1 "IFNULL(cover_image, 'NULL')")"
check "…nor a caption for it"                                "NULL" "$(col $P1 "IFNULL(cover_caption, 'NULL')")"
check "…the file gone from disk"                             "no" "$([ -f public/uploads/$NEWCOVER ] && echo yes || echo no)"
check "a wrong change saves nothing"                         "422 " "$(form $A /admin/lajmet/$P1/ndrysho /admin/lajmet/$P1/ndrysho --form-string title= --form-string category_id=$ARRITJE --form-string body=T16 --form-string veprimi=ruaj)"
check "…the title as it was"                                 "1" "$(SQL "SELECT title LIKE 'T16 %eta e %ndrrave fiton' FROM posts WHERE id=$P1")"

echo; echo "== Publishing =="
check "Publiko"                                              "302 /admin/lajmet/$P1" "$(post $A /admin/lajmet/$P1/publiko /admin/lajmet/$P1)"
check "…published"                                           "published" "$(col $P1 status)"
FIRST=$(col $P1 published_at)
check "…now"                                                 "1" "$(SQL "SELECT published_at > NOW() - INTERVAL 5 MINUTE FROM posts WHERE id=$P1")"
check "…logged"                                              "$ADMIN post.published" "$(logged $P1)"
code $A /admin/lajmet/$P1 >/dev/null
contains "…shown as published"                               "$T/body" 'badge badge--success">E publikuar<'
contains "…as it reads on the site"                          "$T/body" "Kështu shfaqet lajmi në faqen e shkollës."
check "publishing it again changes nothing"                  "302 /admin/lajmet/$P1" "$(post $A /admin/lajmet/$P1/publiko /admin/lajmet/$P1)"
check "…the same moment"                                     "$FIRST" "$(col $P1 published_at)"
code $A /admin/lajmet/$P1/ndrysho >/dev/null
contains "the edit form of a published post: only Ruaj"      "$T/body" "Ruaj ndryshimet"
lacks "…no Publiko"                                          "$T/body" 'value="publiko"'
check "a new title: the address stays"                       "302 /admin/lajmet/$P1" "$(form $A /admin/lajmet/$P1/ndrysho /admin/lajmet/$P1/ndrysho --form-string 'title=T16 Titull i ri pas publikimit' --form-string category_id=$ARRITJE -F "$(text body "$BODY")" --form-string veprimi=ruaj --form-string is_featured=1)"
check "…the same address"                                    "t16-ceta-e-endrrave-fiton" "$(col $P1 slug)"
check "…in Në fokus"                                         "1" "$(col $P1 is_featured)"
check "Kthe në skicë"                                        "302 /admin/lajmet/$P1" "$(post $A /admin/lajmet/$P1/skice /admin/lajmet/$P1)"
check "…a draft again"                                       "draft" "$(col $P1 status)"
check "…it keeps the moment it was first published"          "$FIRST" "$(col $P1 published_at)"
check "…logged"                                              "$ADMIN post.unpublished" "$(logged $P1)"
check "…and its address, even with a new title"              "302 /admin/lajmet/$P1" "$(form $A /admin/lajmet/$P1/ndrysho /admin/lajmet/$P1/ndrysho --form-string 'title=T16 Edhe nje titull' --form-string category_id=$ARRITJE -F "$(text body "$BODY")" --form-string veprimi=ruaj --form-string is_featured=1)"
check "…unchanged"                                           "t16-ceta-e-endrrave-fiton" "$(col $P1 slug)"
check "published from the form (veprimi=publiko)"           "302 /admin/lajmet/$P1" "$(form $A /admin/lajmet/$P1/ndrysho /admin/lajmet/$P1/ndrysho --form-string 'title=T16 Edhe nje titull' --form-string category_id=$ARRITJE -F "$(text body "$BODY")" --form-string veprimi=publiko --form-string is_featured=1)"
check "…published again, at its first moment"                "published $FIRST" "$(col $P1 "CONCAT(status, ' ', published_at)")"
check "a new post published at once"                         "302 " "$(form $A /admin/lajmet/shto /admin/lajmet/shto --form-string 'title=T16 Publikuar menjehere' --form-string category_id=$LAJME --form-string body=T16 --form-string veprimi=publiko | cut -c1-4)"
P2=$(post_id 'T16 Publikuar menjehere')
check "…published"                                           "published" "$(col $P2 status)"
check "…not in Në fokus"                                     "0" "$(col $P2 is_featured)"

echo; echo "== The list =="
code $A /admin/lajmet >/dev/null
contains "drafts and published ones"                         "$T/body" "T16 Publikuar menjehere"
contains "…each state shown"                                 "$T/body" 'badge badge--info">Në fokus<'
code $A '/admin/lajmet?gjendja=skicat' >/dev/null
lacks "Skicat: no published post"                            "$T/body" "T16 Publikuar menjehere"
contains "…the tab marked"                                   "$T/body" 'gjendja=skicat" aria-current="page"'
code $A '/admin/lajmet?gjendja=ne-fokus' >/dev/null
contains "Në fokus: the featured one"                        "$T/body" "T16 Edhe nje titull"
lacks "…not the other"                                       "$T/body" "T16 Publikuar menjehere"
code $A "/admin/lajmet?kategoria=$LAJME&q=T16" >/dev/null
contains "a section and a word"                              "$T/body" "T16 Publikuar menjehere"
lacks "…not the other section"                               "$T/body" "T16 Edhe nje titull"
code $A '/admin/lajmet?q=nuk-ekziston-asgje' >/dev/null
contains "nothing found says so"                             "$T/body" "Asnjë lajm nuk përputhet me kërkimin."
check "odd addresses never fail"                             "200 200 200" "$(code $A '/admin/lajmet?kategoria=abc'; echo -n ' '; code $A '/admin/lajmet?gjendja%5B%5D=x'; echo -n ' '; code $A '/admin/lajmet?faqja=-3')"

echo; echo "== The administrator's dashboard =="
code $A /admin >/dev/null
contains "Lajmet e fundit"                                   "$T/body" 'id="posts-title"'
contains "…the newest first"                                 "$T/body" "T16 Publikuar menjehere"
contains "…leading to it"                                    "$T/body" "href=\"/lms-system/admin/lajmet/$P2\""
contains "“Shkruaj lajm” among the shortcuts"                "$T/body" 'href="/lms-system/admin/lajmet/shto"'

echo; echo "== The sections of the news =="
check "Kategoritë"                                           "200" "$(code $A /admin/kategorite)"
contains "…the four of the school"                           "$T/body" 'value="Shpallje"'
check "a new one"                                            "302 /admin/kategorite" "$(post $A /admin/kategorite/shto /admin/kategorite --data-urlencode 'name=T16 Sport' --data-urlencode sort_order=)"
C1=$(SQL "SELECT id FROM post_categories WHERE name='T16 Sport'")
check "…its address"                                         "t16-sport" "$(SQL "SELECT slug FROM post_categories WHERE id=$C1")"
check "…last in the order"                                   "1" "$(SQL "SELECT sort_order = (SELECT MAX(sort_order) FROM post_categories) FROM post_categories WHERE id=$C1")"
check "…logged"                                              "$ADMIN post_category.created" "$(SQL "SELECT CONCAT(user_id, ' ', action) FROM activity_log WHERE subject_type='post_category' AND subject_id=$C1 ORDER BY id DESC LIMIT 1")"
check "the same name again"                                  "422 " "$(post $A /admin/kategorite/shto /admin/kategorite --data-urlencode 'name=T16 Sport')"
contains "…already there"                                    "$T/body" "Një kategori me këtë emër ekziston tashmë."
check "no name"                                              "422 " "$(post $A /admin/kategorite/shto /admin/kategorite --data-urlencode 'name=')"
check "an order of 100"                                      "422 " "$(post $A /admin/kategorite/shto /admin/kategorite --data-urlencode 'name=T16 Tjeter' --data-urlencode sort_order=100)"
check "renamed and moved"                                    "302 /admin/kategorite" "$(post $A /admin/kategorite/$C1 /admin/kategorite --data-urlencode 'name=T16 Sporti' --data-urlencode sort_order=7)"
check "…its address follows the name"                        "t16-sporti 7" "$(SQL "SELECT CONCAT(slug, ' ', sort_order) FROM post_categories WHERE id=$C1")"
check "taking another's name"                                "422 " "$(post $A /admin/kategorite/$C1 /admin/kategorite --data-urlencode 'name=Lajme' --data-urlencode sort_order=7)"
contains "…refused on its own row"                           "$T/body" "Një kategori me këtë emër ekziston tashmë."
check "…the name as it was"                                  "T16 Sporti" "$(SQL "SELECT name FROM post_categories WHERE id=$C1")"
form $A /admin/lajmet/$P2/ndrysho /admin/lajmet/$P2/ndrysho --form-string 'title=T16 Publikuar menjehere' --form-string category_id=$C1 --form-string body=T16 --form-string veprimi=ruaj >/dev/null
check "a post moved into it"                                 "$C1" "$(col $P2 category_id)"
check "a section with a post is not deleted"                 "302 /admin/kategorite" "$(post $A /admin/kategorite/$C1/fshij /admin/kategorite)"
check "…still there"                                         "1" "$(SQL "SELECT COUNT(*) FROM post_categories WHERE id=$C1")"
code $A /admin/kategorite >/dev/null
contains "…and why"                                          "$T/body" "ka lajme. Zhvendosini ato"
form $A /admin/lajmet/$P2/ndrysho /admin/lajmet/$P2/ndrysho --form-string 'title=T16 Publikuar menjehere' --form-string category_id=$LAJME --form-string body=T16 --form-string veprimi=ruaj >/dev/null
check "an empty one is"                                      "302 /admin/kategorite" "$(post $A /admin/kategorite/$C1/fshij /admin/kategorite)"
check "…gone"                                                "0" "$(SQL "SELECT COUNT(*) FROM post_categories WHERE id=$C1")"
check "…logged"                                              "$ADMIN post_category.deleted" "$(SQL "SELECT CONCAT(user_id, ' ', action) FROM activity_log WHERE subject_type='post_category' AND subject_id=$C1 ORDER BY id DESC LIMIT 1")"

echo; echo "== Deleting =="
form $A /admin/lajmet/$P2/ndrysho /admin/lajmet/$P2/ndrysho --form-string 'title=T16 Publikuar menjehere' --form-string category_id=$LAJME --form-string body=T16 --form-string veprimi=ruaj -F "cover=@$(win $JPG)" >/dev/null
P2COVER=$(col $P2 cover_image)
check "a post with a photo"                                  "1" "$([ -f "public/uploads/$P2COVER" ] && echo 1 || echo 0)"
check "GET on deleting → 405"                                "405" "$(code $A /admin/lajmet/$P2/fshij)"
check "without the form's token → 403"                       "403" "$(curl -s -o /dev/null -w '%{http_code}' -b $A -c $A -X POST $B/admin/lajmet/$P2/fshij)"
check "…still there"                                         "1" "$(SQL "SELECT COUNT(*) FROM posts WHERE id=$P2")"
check "Fshij"                                                "302 /admin/lajmet" "$(post $A /admin/lajmet/$P2/fshij /admin/lajmet/$P2)"
check "…gone"                                                "0" "$(SQL "SELECT COUNT(*) FROM posts WHERE id=$P2")"
check "…its photo gone from disk"                            "0" "$([ -f "public/uploads/$P2COVER" ] && echo 1 || echo 0)"
check "…logged"                                              "$ADMIN post.deleted" "$(logged $P2)"
check "a post that does not exist → 404"                     "404 404 404" "$(code $A /admin/lajmet/99999999; echo -n ' '; code $A /admin/lajmet/99999999/ndrysho; echo -n ' '; post $A /admin/lajmet/99999999/publiko /admin/lajmet | cut -c1-3)"

echo; echo "== Who may =="
check "a teacher → 403"                                      "403 403" "$(code $M /admin/lajmet; echo -n ' '; code $M /admin/kategorite)"
check "a student → 403"                                      "403 403" "$(code $S /admin/lajmet; echo -n ' '; code $S /admin/lajmet/$P1)"
check "signed out → sign in"                                 "302 /hyr" "$(go $G /admin/lajmet)"
check "a teacher cannot publish (no token of theirs works)"  "403" "$(post $M /admin/lajmet/$P1/skice /mesimdhenesi | cut -c1-3)"
check "…still published"                                     "published" "$(col $P1 status)"

restore
check "every T16 post and section is gone"                   "0" "$(SQL "SELECT (SELECT COUNT(*) FROM posts WHERE title LIKE 'T16 %') + (SELECT COUNT(*) FROM post_categories WHERE name LIKE 'T16 %')")"
check "no photo left on disk"                                "$FILES_BEFORE" "$(files)"

echo; echo "RESULT: $pass passed, $fail failed"
rm -r "$T"
[ "$fail" -eq 0 ]
