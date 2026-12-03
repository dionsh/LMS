#!/usr/bin/env bash
# The backup routine and the live server's database users (T23):
#   - database/backup.php writes the whole database and the uploaded files into
#     two dated archives, keeping the newest N of each;
#   - database/restore.php puts the copy back into an empty database — every
#     table equal to the original, row for row (CHECKSUM TABLE), the UTF-8
#     text intact — refuses to overwrite a database without --yes, and puts
#     files back only inside the two upload folders;
#   - database/production-user.sql gives the portal's user only rows to read
#     and write, and the backup user only reading; the portal's code never
#     changes the schema or anyone's rights, so those are all it needs; and
#     database/check-launch.php flags a portal that connects as root.
# The users themselves are not created here: that changes MariaDB's own
# tables, and on the live server check-launch.php checks the real ones.
# Development only.
#
#   bash tests/backup_test.sh
cd "$(dirname "$0")/.." || exit 1
PHP="${PHP_BIN:-/c/xampp_ick/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp_ick/mysql/bin/mysql.exe}"
SQL() { "$MYSQL" -u root --default-character-set=utf8mb4 -N "${DB_NAME:-kuvendi_lms}" -e "$1" | tr -d '\r'; }
T=$(mktemp -d); W() { cygpath -m "$1"; }

restore() { "$MYSQL" -u root -e "DROP DATABASE IF EXISTS kuvendi_backup_check;"; rm -f app/t23-keq.php; }
trap 'restore; rm -rf "$T"' EXIT
restore

pass=0; fail=0
check()    { if [ "$2" = "$3" ]; then pass=$((pass+1)); printf "PASS  %-62s %s\n" "$1" "$3";
             else fail=$((fail+1)); printf "FAIL  %-62s got '%s' expected '%s'\n" "$1" "$3" "$2"; fi; }
contains() { if grep -q -- "$3" "$2"; then pass=$((pass+1)); printf "PASS  %-62s contains \"%s\"\n" "$1" "$3";
             else fail=$((fail+1)); printf "FAIL  %-62s missing \"%s\"\n" "$1" "$3"; fi; }
sums()   { "$MYSQL" -u root -N "$1" -e "CHECKSUM TABLE $(SQL "SELECT GROUP_CONCAT(table_name) FROM information_schema.tables WHERE table_schema = 'kuvendi_lms' AND table_name NOT LIKE 't2%'")" | tr -d '\r' | sed -E 's/^[a-z_]+\.//' | sort; }

echo "== A backup =="
OUT="$T/kopjet"
"$PHP" database/backup.php --to="$(W "$OUT")" > "$T/out" 2>&1
check "it runs" 0 $?
contains "  and says what it wrote" "$T/out" 'Kopja u bë: kuvendi-db-'
DUMP=$(ls "$OUT" | grep '^kuvendi-db-.*\.sql\.gz$' | head -1)
FILES=$(ls "$OUT" | grep '^kuvendi-files-.*\.tar\.gz$' | head -1)
check "  a database archive and a files archive" "yes yes" "$([ -n "$DUMP" ] && echo yes || echo no) $([ -n "$FILES" ] && echo yes || echo no)"
check "  the uploaded files are in it, without .htaccess" "yes no" "$("$PHP" -r '$n = 0; $dot = false; foreach (new RecursiveIteratorIterator(new PharData($argv[1])) as $f) { $n++; if (str_starts_with(basename($f->getPathname()), ".")) { $dot = true; } } echo ($n > 0 || count(glob("storage/uploads/*/*")) + count(glob("public/uploads/posts/*")) === 0 ? "yes" : "no"), " ", $dot ? "yes" : "no";' "$(W "$OUT/$FILES")")"
check "  the password never on a command line" "0" "$(grep -c -- "--password\|'-p' \. \|\"-p\" \. " database/backup.php database/restore.php | awk -F: '{s += $2} END {print s}')"

echo "== Restoring it =="
"$PHP" database/restore.php --db="$(W "$OUT/$DUMP")" --database=kuvendi_backup_check > "$T/out" 2>&1
check "into an empty database" 0 $?
contains "  says so" "$T/out" 'Databaza kuvendi_backup_check u rikthye'
sums kuvendi_lms > "$T/a"; sums kuvendi_backup_check > "$T/b"
check "  every table equal, row for row" "$(wc -l < "$T/a" | tr -d ' ') tables, no difference" "$(wc -l < "$T/b" | tr -d ' ') tables, $(diff -q "$T/a" "$T/b" > /dev/null && echo no || echo a) difference"
check "  the UTF-8 text intact" "$(SQL "SELECT setting_value FROM settings WHERE setting_key = 'school_name'")" "$("$MYSQL" -u root -N --default-character-set=utf8mb4 kuvendi_backup_check -e "SELECT setting_value FROM settings WHERE setting_key = 'school_name'" | tr -d '\r')"
"$PHP" database/restore.php --db="$(W "$OUT/$DUMP")" --database=kuvendi_backup_check > "$T/out" 2>&1
check "over a database that has tables, without --yes → refused" 1 $?
contains "  says so" "$T/out" 'Për ta mbishkruar, shtoni --yes.'
"$PHP" database/restore.php --files="$(W "$OUT/$FILES")" > "$T/out" 2>&1
check "the files, without --yes → refused" 1 $?
"$PHP" database/restore.php --files="$(W "$OUT/$FILES")" --yes > "$T/out" 2>&1
check "the files go back" 0 $?
"$PHP" -r '$p = new PharData($argv[1] . "/keq.tar"); $p->addFromString("app/t23-keq.php", "<?php echo 1;"); $p->compress(Phar::GZ);' "$(W "$T")"
"$PHP" database/restore.php --files="$(W "$T/keq.tar.gz")" --yes > "$T/out" 2>&1
check "an archive that writes outside the upload folders → refused" "1 no" "$? $([ -e app/t23-keq.php ] && echo yes || echo no)"

echo "== Keeping the newest =="
for d in 01 02 03; do : > "$OUT/kuvendi-db-2020-01-$d-000000.sql.gz"; : > "$OUT/kuvendi-files-2020-01-$d-000000.tar.gz"; done
"$PHP" database/backup.php --to="$(W "$OUT")" --keep=2 > "$T/out" 2>&1
check "a second copy in the same minute" 0 $?
check "with --keep=2, two of each are left" "2 2" "$(ls "$OUT" | grep -c '^kuvendi-db-') $(ls "$OUT" | grep -c '^kuvendi-files-')"
check "  the oldest went first" "no" "$([ -e "$OUT/kuvendi-db-2020-01-01-000000.sql.gz" ] && echo yes || echo no)"

echo "== The live server's database users =="
grep -v '^--' database/production-user.sql | tr -s ' \n' ' ' > "$T/users"
contains "the portal's user: rows only" "$T/users" "GRANT SELECT, INSERT, UPDATE, DELETE ON kuvendi_lms.\* TO 'kuvendi_app'@'localhost';"
contains "the backup user: reading only" "$T/users" "GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES ON kuvendi_lms.\* TO 'kuvendi_backup'@'localhost';"
check "  and nothing else is granted" "2" "$(grep -o 'GRANT ' "$T/users" | wc -l | tr -d ' ')"
# SQL is written in capitals here, so these words in capitals are statements, not method names like create()
check "the portal's code never changes the schema or anyone's rights" "0" \
  "$(grep -rnE "(CREATE|ALTER|DROP|RENAME) (TABLE|TEMPORARY|DATABASE|INDEX|VIEW|USER|TRIGGER)|TRUNCATE |(GRANT|REVOKE) [A-Z]|LOCK TABLES" app/ --include=*.php | wc -l | tr -d ' ')"
check "  (the scan finds such a statement when there is one)" "1" \
  "$(printf '%s\n' "self::run('DROP TABLE settings');" | grep -cE "(CREATE|ALTER|DROP|RENAME) (TABLE|TEMPORARY|DATABASE|INDEX|VIEW|USER|TRIGGER)|TRUNCATE |(GRANT|REVOKE) [A-Z]|LOCK TABLES")"
"$PHP" database/check-launch.php > "$T/out" 2>&1
check "the launch check is not satisfied here" 1 $?
contains "  it flags a portal that connects as root" "$T/out" 'MUNGON portali nuk hyn si root (root@localhost)'
contains "  and the development accounts" "$T/out" 'MUNGON asnjë llogari prove nga zhvillimi'

restore
trap - EXIT
rm -rf "$T"
echo
echo "Passed: $pass  Failed: $fail"
[ "$fail" -eq 0 ]
