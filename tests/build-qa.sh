#!/bin/bash
# Build an isolated QA copy of Hirenza from this repository's working tree.
#   bash tests/build-qa.sh [folder] [db]        defaults: talentAssessmentAI_qa  hz_qa
# Creates C:/xampp/htdocs/<folder> (code + assets, empty uploads with the same .htaccess protection)
# and database <db> cloned from the live database with every email address replaced by @example.test.
# The copy gets a .env with only its own restricted database account, so it never sends email (SendGrid/SMTP)
# and never calls the AI service.
set -e
NAME=${1:-talentAssessmentAI_qa}; DB=${2:-hz_qa}
SRC=$(cd "$(dirname "$0")/.." && pwd)
HT=/c/xampp/htdocs; M=/c/xampp/mysql/bin; P=/c/xampp/php/php.exe; LIVE_DB=talentAssessmentDB
QA=$HT/$NAME
case "$(echo "$DB" | tr 'A-Z' 'a-z')" in talentassessmentdb) echo "refusing: $DB is the live database"; exit 1;; esac
case "$NAME" in talentAssessmentAI|"") echo "refusing: $NAME is the live folder"; exit 1;; esac
[ "$QA" != "$SRC" ] || { echo "refusing: target is the source folder"; exit 1; }

rm -rf "$QA"; mkdir -p "$QA/uploads/profiles"
cd "$SRC"
cp .htaccess index.php config.php ai.php style.css logo.png pamten_logo.png "$QA"/
cp -r css assets scripts "$QA"/
cp uploads/.htaccess "$QA/uploads/"; cp uploads/profiles/.htaccess "$QA/uploads/profiles/"
sed -i "s/const DB_NAME = '$LIVE_DB';/const DB_NAME = '$DB';/" "$QA/config.php"
grep -q "const DB_NAME = '$DB';" "$QA/config.php" || { echo "could not point config.php at $DB"; exit 1; }

# Local-only helper used by the screenshot / 390 px tools: sets the session cookie and redirects.
cat > "$QA/qa_shot.php" <<PHP
<?php
if (!in_array(\$_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) { http_response_code(404); exit; }
\$sid = preg_replace('/[^a-zA-Z0-9]/', '', \$_GET['sid'] ?? '');
\$to = preg_replace('/[^a-zA-Z0-9_\-\/?=&.]/', '', \$_GET['to'] ?? 'dashboard');
setcookie(session_name(), \$sid, 0, '/');
header('Location: /$NAME/' . \$to); exit;
PHP

# Database: clone live (read-only dump), then scrub every email address.
$M/mysql -uroot -e "DROP DATABASE IF EXISTS \`$DB\`; CREATE DATABASE \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
$M/mysqldump -uroot --routines $LIVE_DB | $M/mysql -uroot $DB
$M/mysql -uroot $DB -e "UPDATE users SET email=CONCAT('qa-user',id,'@example.test'); UPDATE candidate_resumes SET candidate_email=CONCAT('qa-cand',id,'@example.test') WHERE candidate_email IS NOT NULL; UPDATE assessment_invitations SET candidate_email=CONCAT('qa-inv',id,'@example.test') WHERE candidate_email IS NOT NULL;"
# Fixture admin used by the regression suite (SU-05).
$P -r '$db=new PDO("mysql:host=localhost;dbname=".$argv[1],"root","");$db->prepare("INSERT INTO users (email,hashed_password,full_name,role,must_reset_password,is_active) VALUES (?,?,?,?,0,1)")->execute(["qa-legacy-admin@example.test",password_hash("Admin@Hirenza2026!",PASSWORD_BCRYPT),"QA Legacy Admin","admin"]);' "$DB"

# The copy connects with its own restricted account (same privileges as production, this database only);
# its .env holds only DB_USER / DB_PASS, so no email is sent and no AI service is called.
$P "$SRC/scripts/create_db_app_user.php" --db="$DB" --user="${DB}_app" --env="$QA/.env" || exit 1

$P -l "$QA/index.php" >/dev/null
curl -s -o /dev/null "http://localhost/$NAME/login"   # first request runs the migrations
echo "$NAME ready on DB $DB; migrations: $($M/mysql -uroot -N $DB -e 'SELECT GROUP_CONCAT(version ORDER BY version) FROM schema_migrations')"
