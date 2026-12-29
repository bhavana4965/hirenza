#!/bin/bash
# Fresh-install check: builds an empty database from mysql_schema.sql (without its CREATE DATABASE / USE lines),
# deploys the code from this working tree (or from [code-dir]) to a throwaway folder, opens the app once so the
# self-migrations run, then compares the resulting columns with the live database's structure. Removes everything after.
#   bash tests/tools/fresh-install.sh [code-dir]
# Reads the live database only through information_schema (structure, no data).
SRC=$(cd "$(dirname "$0")/../.." && pwd); CODE=${1:-$SRC}
M=/c/xampp/mysql/bin/mysql; NAME=talentAssessmentAI_fresh; DB=hz_fresh; E=/c/xampp/htdocs/$NAME; LOG=/c/xampp/apache/logs/error.log
$M -uroot -e "DROP DATABASE IF EXISTS $DB; CREATE DATABASE $DB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" || exit 1
grep -viE '^(CREATE DATABASE|USE )' "$SRC/mysql_schema.sql" | $M -uroot $DB || exit 1
rm -rf "$E"; mkdir -p "$E/uploads/profiles"
cp "$SRC/.htaccess" "$SRC/style.css" "$SRC/logo.png" "$SRC/pamten_logo.png" "$E/"; cp -r "$SRC/css" "$SRC/assets" "$SRC/scripts" "$E/"
cp "$CODE/index.php" "$CODE/config.php" "$CODE/ai.php" "$E/"
printf 'DB_NAME=%s\n' "$DB" > "$E/.env"   # the database name comes only from .env, as on cPanel hosting
n0=$(wc -l < "$LOG")
login=$(curl -s -o /dev/null -w '%{http_code}' "http://localhost/$NAME/login")
setup=$(curl -s -L "http://localhost/$NAME/setup" | grep -c 'value="setup-admin"')
q="SELECT CONCAT(TABLE_NAME,'.',COLUMN_NAME,' ',COLUMN_TYPE) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY 1"
diffout=$(diff <($M -uroot -N talentAssessmentDB -e "$q") <($M -uroot -N $DB -e "$q"))
errs=$(tail -n +$((n0+1)) "$LOG" | grep -i "$NAME" | grep -ci "fatal\|warning")
cols=$($M -uroot -N $DB -e "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='$DB'")
rm -rf "$E"; $M -uroot -e "DROP DATABASE IF EXISTS $DB"
echo "login HTTP $login; setup form shown: $setup; columns: $cols; PHP errors: $errs"
if [ "$login" = "200" ] && [ "$setup" = "1" ] && [ -z "$diffout" ] && [ "$errs" = "0" ]; then echo "FRESH INSTALL OK (same structure as live)"; exit 0; fi
echo "FRESH INSTALL FAILED"; [ -n "$diffout" ] && echo "$diffout" | head -20; exit 1
