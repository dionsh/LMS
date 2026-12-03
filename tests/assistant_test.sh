#!/usr/bin/env bash
# End-to-end test of the assistant (T25), against a stand-in for Anthropic's
# API (tests/fixtures/mock-anthropic.php), so it needs no key and costs
# nothing. It checks what the portal sends (the model, the effort, the
# fallback, the cached knowledge, the context of each question), what each
# reader may learn (no names for a visitor), the conversation, the limits,
# the errors, and that only counts are stored. Development database only;
# what it adds is removed.
#
# config/config.local.php must point the assistant at the stand-in:
#   'ai' => ['key' => 'dev-mock-key', 'base_url' => 'http://127.0.0.1:8766'],
#
#   bash tests/assistant_test.sh
cd "$(dirname "$0")/.." || exit 1
B="${BASE_URL:-http://localhost/lms-system}"
PHP="${PHP_BIN:-/c/xampp_ick/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp_ick/mysql/bin/mysql.exe}"
SQL() { "$MYSQL" -u root --default-character-set=utf8mb4 -N "${DB_NAME:-kuvendi_lms}" -e "$1" | tr -d '\r'; }
T=$(mktemp -d); MOCK_DIR="$T/mock"; mkdir -p "$MOCK_DIR"
win() { cygpath -w "$1"; }

# What the run adds is removed at exit, whatever happens: the questions counted, the activity log, the stand-in
LOG_MARK=$(SQL "SELECT IFNULL(MAX(id), 0) FROM activity_log")
REQ_MARK=$(SQL "SELECT IFNULL(MAX(id), 0) FROM assistant_requests")
cleanup() {
  SQL "DELETE FROM activity_log WHERE id > $LOG_MARK; DELETE FROM assistant_requests WHERE id > $REQ_MARK;"
  [ -n "$MOCK_PID" ] && kill "$MOCK_PID" 2>/dev/null
  rm -rf "$T"
}
trap cleanup EXIT

if curl -s -o /dev/null --max-time 2 http://127.0.0.1:8766/; then
  echo "Port 8766 is already in use: stop what runs there first."; exit 1
fi
MOCK_ANTHROPIC_DIR="$(win "$MOCK_DIR")" "$PHP" -S 127.0.0.1:8766 tests/fixtures/mock-anthropic.php > "$MOCK_DIR/server.log" 2>&1 &
MOCK_PID=$!
for i in 1 2 3 4 5 6 7 8 9 10; do curl -s -o /dev/null --max-time 1 http://127.0.0.1:8766/ && break; sleep 0.3; done

pass=0; fail=0
check()    { if [ "$2" = "$3" ]; then pass=$((pass+1)); printf "PASS  %-62s %s\n" "$1" "$3";
             else fail=$((fail+1)); printf "FAIL  %-62s got '%s' expected '%s'\n" "$1" "$3" "$2"; fi; }
contains() { if grep -q -- "$3" "$2"; then pass=$((pass+1)); printf "PASS  %-62s contains \"%s\"\n" "$1" "$3";
             else fail=$((fail+1)); printf "FAIL  %-62s missing \"%s\"\n" "$1" "$3"; fi; }
lacks()    { if ! grep -q -- "$3" "$2"; then pass=$((pass+1)); printf "PASS  %-62s no \"%s\"\n" "$1" "$3";
             else fail=$((fail+1)); printf "FAIL  %-62s unexpected \"%s\"\n" "$1" "$3"; fi; }
token()  { curl -s -b "$1" -c "$1" "$B$2" | grep -oE 'name="_token" value="[a-f0-9]+"' | head -1 | sed -E 's/.*value="([a-f0-9]+)"/\1/'; }
code()   { curl -s -o "$T/body" -w "%{http_code}" -b "$1" -c "$1" "$B$2"; }
login()  { local t; t=$(token "$1" /hyr); curl -s -o /dev/null -w "%{http_code}" -b "$1" -c "$1" \
             --data-urlencode "_token=$t" --data-urlencode "login=$2" --data-urlencode "password=$3" "$B/hyr"; }
# ask <jar> <question>: the status; the answer is in $T/answer. The question travels in a UTF-8 file.
ask()    { printf '%s' "$2" > "$T/q"; local t; t=$(token "$1" /lajme)
           curl -s -D "$T/headers" -o "$T/answer" -w "%{http_code}" -b "$1" -c "$1" \
             --data-urlencode "_token=$t" --data-urlencode "question@$(win "$T/q")" "$B/asistenti"; }
# The last request the stand-in received, in parts: meta (one setting a line), knowledge, context, messages
inspect() {
  "$PHP" -r '
    $r = json_decode(file_get_contents($argv[1] . "/last-request.json"), true);
    $b = $r["body"]; $dir = $argv[2]; $last = end($b["messages"]);
    file_put_contents("$dir/meta", implode("\n", [
      "model=" . $b["model"], "max_tokens=" . $b["max_tokens"], "effort=" . ($b["output_config"]["effort"] ?? ""),
      "fallbacks=" . json_encode($b["fallbacks"] ?? null), "beta=" . ($r["headers"]["anthropic-beta"] ?? ""),
      "cache=" . ($b["cache_control"]["type"] ?? ""), "knowledge_cache=" . ($b["system"][0]["cache_control"]["type"] ?? ""),
      "thinking=" . json_encode($b["thinking"] ?? null), "tools=" . json_encode($b["tools"] ?? null),
      "roles=" . implode(",", array_column($b["messages"], "role")), "count=" . count($b["messages"]),
    ]) . "\n");
    file_put_contents("$dir/knowledge", $b["system"][0]["text"]);
    file_put_contents("$dir/context", $last["content"]);
    $all = "";
    foreach ($b["messages"] as $m) { $all .= $m["role"] . ": " . (is_string($m["content"]) ? $m["content"] : json_encode($m["content"])) . "\n"; }
    file_put_contents("$dir/messages", $all);
  ' "$(win "$MOCK_DIR")" "$(win "$T")"
}
meta()     { grep "^$1=" "$T/meta" | cut -d= -f2-; }
asked()    { SQL "SELECT COUNT(*) FROM assistant_requests WHERE id > $REQ_MARK"; }
last_row() { SQL "SELECT CONCAT(outcome, ' ', IFNULL(user_id, '-'), ' ', input_tokens, ' ', output_tokens) FROM assistant_requests WHERE id > $REQ_MARK ORDER BY id DESC LIMIT 1"; }
fresh()    { SQL "DELETE FROM assistant_requests WHERE id > $REQ_MARK"; }   # the limits count every question of the run

YEAR=$(SQL "SELECT id FROM academic_years WHERE is_current = 1")
class_teacher() { SQL "SELECT CONCAT(u.first_name, ' ', u.last_name) FROM schedule_entries se JOIN classes c ON c.id = se.class_id JOIN class_subjects cs ON cs.id = se.class_subject_id
                       JOIN users u ON u.id = cs.teacher_id WHERE c.academic_year_id = $YEAR AND c.grade_level = $1 AND c.section = $2 ORDER BY se.id LIMIT 1"; }
XII2_TEACHER=$(class_teacher 12 2)
XII1_TEACHER=$(class_teacher 12 1)
ARIANA=$(SQL "SELECT id FROM users WHERE username = 'ariana.gashi'")
G="$T/guest"; S="$T/student"; M="$T/teacher"; A="$T/admin"
login $S ariana.gashi Nxenes-Demo-2026 >/dev/null
login $M prove.mesimdhenes Prove-Mesimdhenes-2026 >/dev/null
login $A prove.admin Prove-Admin-2026 >/dev/null

echo "== The panel =="
check "Ballina" "200" "$(code $G /)"
if ! grep -q 'data-assistant' "$T/body"; then
  echo "The assistant is not set up here: see the top of this file for config/config.local.php."; exit 1
fi
contains "the panel, hidden until its script shows it"       "$T/body" '<div class="assistant" data-assistant hidden>'
contains "…its stylesheet"                                   "$T/body" 'assets/css/assistant.css'
contains "…its script"                                       "$T/body" 'assets/js/assistant.js'
contains "…a form with the token, to /asistenti"             "$T/body" 'action="/lms-system/asistenti" data-assistant-form'
contains "…a visitor's suggestions"                          "$T/body" 'Çfarë ka XII-2 orën e dytë të premten?'
contains "…says who answers"                                 "$T/body" 'Përgjigjet vijnë nga Claude i Anthropic'
code $S /nxenesi >/dev/null
contains "in the portal above the phone's tab bar"            "$T/body" 'class="assistant assistant--raised"'
contains "…a student's suggestions"                          "$T/body" 'Cilat detyra më presin?'
code $A /admin >/dev/null
contains "an administrator has no tab bar"                    "$T/body" '<div class="assistant" data-assistant hidden>'
code $G /hyr >/dev/null
lacks "not on the sign-in page"                              "$T/body" 'data-assistant'

echo; echo "== A visitor asks =="
check "an answer"                                             "200" "$(ask $G 'Çfarë ka XII-2 orën e dytë të premten?')"
check "…as JSON"                                              '{"reply":"Përgjigje prove."}' "$(cat "$T/answer")"
contains "…never cached"                                      "$T/headers" "Cache-Control: no-store"
inspect
check "the model"                                             "claude-opus-5-5" "$(meta model)"
check "…a chat's effort"                                      "low" "$(meta effort)"
check "…room for the thinking and the answer"                 "2048" "$(meta max_tokens)"
check "…the server-side fallback on a refusal"                '"default"' "$(meta fallbacks)"
check "…with its beta"                                        "server-side-fallback-2026-07-01" "$(meta beta)"
check "…no thinking setting (adaptive is the model's own)"   "null" "$(meta thinking)"
check "…no tools: the code gathers the data"                  "null" "$(meta tools)"
check "…the knowledge cached"                                 "ephemeral" "$(meta knowledge_cache)"
check "…and the conversation"                                 "ephemeral" "$(meta cache)"
check "…the question, then its context as a system message"   "user,system" "$(meta roles)"
contains "the knowledge: the school"                          "$T/knowledge" 'Gjimnazi “Kuvendi i Arbërit”'
contains "…the bell times"                                    "$T/knowledge" 'ora 1 08:00–08:45'
contains "…the classes of each shift"                         "$T/knowledge" 'Klasat e ndërrimit paradite: XI-1'
contains "…the programmes"                                    "$T/knowledge" 'Klasa XII'
contains "…how the portal works"                              "$T/knowledge" 'Dorëzo detyrën'
contains "…the figures as Ballina shows them"                 "$T/knowledge" '900+ nxënës'
lacks "…never the principal's name (shared by everyone)"     "$T/knowledge" 'Bajram Rexhepi'
contains "the context: the moment"                            "$T/context" 'Tani: '
contains "…a visitor"                                         "$T/context" 'Pyet një vizitor'
contains "…the class named, with its times"                   "$T/context" 'Orari i klasës XII-2 (paradite):'
contains "…Friday's lessons"                                  "$T/context" 'e premte: ora 1 08:00–08:45'
lacks "…no teacher's name for a visitor"                     "$T/context" "$XII2_TEACHER"
lacks "…nor the principal's"                                 "$T/context" 'Bajram Rexhepi'
check "counted: answered, no account, the tokens"             "answered - 4200 40" "$(last_row)"
check "…and nothing else is stored"                           "client_key created_at id input_tokens outcome output_tokens user_id" \
      "$(SQL "SELECT GROUP_CONCAT(column_name ORDER BY column_name SEPARATOR ' ') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'assistant_requests'")"

echo; echo "== The conversation =="
check "a follow-up"                                           "200" "$(ask $G 'Po të hënën?')"
inspect
check "…sends the conversation so far, append-only"           "user,system,assistant,user,system" "$(meta roles)"
contains "…the earlier answer as text"                        "$T/messages" 'assistant: Përgjigje prove.'
lacks "…never a thinking block"                              "$T/messages" 'mock-signature'
contains "…the class's week is still in the conversation"     "$T/messages" 'Orari i klasës XII-2 (paradite):'
lacks "…and is not sent again"                               "$T/context" 'Orari i klasës XII-2'
check "the class named again"                                 "200" "$(ask $G 'Po XII-2 të enjten?')"
inspect
contains "…points back to its week"                           "$T/context" 'Orari i klasës XII-2 është më lart në këtë bisedë.'
check "12/3 is a class too"                                   "200" "$(ask $G 'Po 12/3 të martën?')"
inspect
contains "…XII-3"                                             "$T/context" 'Orari i klasës XII-3'
check "a time is not a class"                                 "200" "$(ask $G 'Çfarë ka në 10.15?')"
inspect
lacks "…no X-15 from 10.15"                                  "$T/context" 'X-15'
check "a class that does not exist"                           "200" "$(ask $G 'Po XII-25?')"
inspect
contains "…is said not to exist"                              "$T/context" 'Klasa XII-25 nuk ekziston'
TOKEN=$(token $G /)
check "a new conversation"                                    '{"restarted":true}' "$(curl -s -b $G -c $G --data-urlencode "_token=$TOKEN" $B/asistenti/rifillo)"
ask $G 'Kur fillon mësimi?' >/dev/null; inspect
check "…starts from the question alone"                       "user,system" "$(meta roles)"
fresh
curl -s -o /dev/null -b $G -c $G --data-urlencode "_token=$TOKEN" $B/asistenti/rifillo
for n in 1 2 3 4 5 6 7 8 9 10; do ask $G "Pyetja $n" >/dev/null; done
inspect
check "the tenth question carries the nine before it"         "29" "$(meta count)"
ask $G 'Pyetja 11' >/dev/null; inspect
check "…the eleventh starts a new conversation"              "2" "$(meta count)"
fresh

echo; echo "== Who asks =="
check "a student"                                             "200" "$(ask $S 'Çfarë kam orën e dytë të premten?')"
inspect
contains "…named, with their class"                           "$T/context" 'nxënësi/ja Ariana Gashi, në klasën XII-1 (paradite)'
contains "…their class's week"                                "$T/context" 'Orari i klasës XII-1 (paradite):'
contains "…with the teachers"                                 "$T/context" "$XII1_TEACHER"
contains "…the principal, for a signed-in reader"             "$T/context" 'Drejtori i shkollës: Bajram Rexhepi'
contains "…their homework still to do"                        "$T/context" 'Detyrat që ky nxënës ende duhet t’i dorëzojë'
contains "…the tests ahead"                                   "$T/context" 'Testet e ardhshme të klasës'
check "…counted for the account"                              "answered $ARIANA 4200 40" "$(last_row)"
check "the student's next question"                           "200" "$(ask $S 'Po të hënën?')"
inspect
lacks "…does not bring their class's week again"            "$T/context" 'Orari i klasës XII-1 (paradite):'
lacks "…nor their homework"                                  "$T/context" 'Detyrat që ky nxënës'
contains "…which the conversation already holds"              "$T/messages" 'Detyrat që ky nxënës ende duhet t’i dorëzojë'
check "a teacher"                                             "200" "$(ask $M 'Ku kam orë nesër?')"
inspect
contains "…as a teacher"                                      "$T/context" 'Pyet mësimdhënësi/ja'
contains "…with their own week"                               "$T/context" 'Orari i mësimdhënësit që pyet:'
check "an administrator"                                      "200" "$(ask $A 'Si krijohen fletët e hyrjes?')"
inspect
contains "…as an administrator"                               "$T/context" 'Pyet administratori/ja'

echo; echo "== What is refused =="
BEFORE=$(asked)
check "no question"                                           "422" "$(ask $G '   ')"
contains "…says so"                                           "$T/answer" 'Shkruani pyetjen tuaj.'
check "501 characters"                                        "422" "$(ask $G "$(printf 'a%.0s' $(seq 1 501))")"
contains "…says so"                                           "$T/answer" 'deri në 500 karaktere'
check "…neither is counted"                                   "$BEFORE" "$(asked)"
check "a question without the form's token → 403"             "403" "$(curl -s -o /dev/null -w '%{http_code}' -b $G -c $G --data 'question=x' $B/asistenti)"
check "…nor counted"                                          "$BEFORE" "$(asked)"
check "a GET → 405"                                           "405" "$(curl -s -o /dev/null -w '%{http_code}' $B/asistenti)"

echo; echo "== The model's answers and the API's errors =="
check "a refusal"                                             "200" "$(ask $G '[refuzo] Diçka tjetër')"
contains "…a polite answer"                                   "$T/answer" 'Për këtë nuk mund t’ju ndihmoj.'
check "…counted as refused"                                   "refused" "$(last_row | cut -d' ' -f1)"
ask $G 'Pyetje pas refuzimit' >/dev/null; inspect
lacks "…and left out of the conversation"                    "$T/messages" 'refuzo'
check "markdown in an answer"                                 "200" "$(ask $G '[markdown] orari')"
check "…comes out as plain text"                              '{"reply":"Orari\nOra 2: Matematikë"}' "$(cat "$T/answer")"
LOGFILE="storage/logs/app-$(date +%Y-%m-%d).log"
KEYLOG=$(grep -c "the API key is not accepted" "$LOGFILE" 2>/dev/null)
check "a key the API refuses"                                 "503" "$(ask $G '[401] pyetje')"
contains "…the reader is told it is unavailable"              "$T/answer" 'Asistenti nuk është i disponueshëm tani.'
check "…logged for the administrator"                         "$((KEYLOG + 1))" "$(grep -c "the API key is not accepted" "$LOGFILE")"
check "…counted as failed"                                    "failed" "$(last_row | cut -d' ' -f1)"
check "the API overloaded"                                    "503" "$(ask $G '[529] pyetje')"
contains "…busy, try again"                                   "$T/answer" 'Asistenti është i zënë.'
fresh

echo; echo "== The limits =="
SQL "INSERT INTO assistant_requests (client_key, user_id, outcome) SELECT SHA2(CONCAT('user:', $ARIANA), 256), $ARIANA, 'answered' FROM (SELECT 1 FROM users LIMIT 20) x"
check "twenty questions in ten minutes from one account"      "429" "$(ask $S 'Edhe një pyetje')"
contains "…asks to wait"                                      "$T/answer" 'Keni bërë shumë pyetje brenda pak minutash.'
check "…another reader still asks"                            "200" "$(ask $G 'Kur fillon mësimi?')"
fresh
SQL "INSERT INTO assistant_requests (client_key, outcome) SELECT 'test-daily-limit', 'answered' FROM (SELECT 1 FROM schedule_entries LIMIT 300) x"
check "the site's questions for the day used up"              "429" "$(ask $G 'Kur fillon mësimi?')"
contains "…try again tomorrow"                                "$T/answer" 'Provoni përsëri nesër.'
fresh

echo; echo "RESULT: $pass passed, $fail failed"
[ "$fail" -eq 0 ]
