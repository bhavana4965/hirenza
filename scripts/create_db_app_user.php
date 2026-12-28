<?php
/**
 * Create (or re-key) the MySQL/MariaDB account the app uses, limited to one database, and store its
 * credentials in the app's .env. Command line only; run it with an administrative MySQL account.
 *
 *   php scripts/create_db_app_user.php [--db=talentAssessmentDB] [--user=hirenza_app] [--env=<path to .env>]
 *                                      [--admin-user=root] [--admin-pass-env=MYSQL_ADMIN_PASS]
 *
 * - The password is generated here (32 random characters) and written only to the .env file; it is never printed.
 * - Privileges: data (SELECT, INSERT, UPDATE, DELETE) plus the schema changes the app's self-migrations need
 *   (CREATE, ALTER, INDEX, DROP, REFERENCES) and CREATE TEMPORARY TABLES / LOCK TABLES, on that database only.
 *   No global privileges, no access to other databases, no GRANT OPTION.
 * - Accounts are created for 'localhost' and '127.0.0.1' (the app connects to 127.0.0.1).
 * - Running it again replaces the password (both in MySQL and in .env).
 * - The administrative password, if any, is read from the environment variable named by --admin-pass-env.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$opt = getopt('', ['db::', 'user::', 'env::', 'admin-user::', 'admin-pass-env::', 'host::']);
$dbName = (string)($opt['db'] ?? 'talentAssessmentDB');
$appUser = (string)($opt['user'] ?? 'hirenza_app');
$envFile = (string)($opt['env'] ?? dirname(__DIR__) . '/.env');
$adminUser = (string)($opt['admin-user'] ?? 'root');
$adminPass = (string)(getenv((string)($opt['admin-pass-env'] ?? 'MYSQL_ADMIN_PASS')) ?: '');
$host = (string)($opt['host'] ?? '127.0.0.1');

if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $dbName) || !preg_match('/^[A-Za-z0-9_]{1,32}$/', $appUser)) {
    fwrite(STDERR, "Database and user names may contain only letters, digits and underscores.\n"); exit(2);
}
if (strtolower($appUser) === 'root') { fwrite(STDERR, "Refusing to change the root account.\n"); exit(2); }
if (!is_dir(dirname($envFile))) { fwrite(STDERR, "Folder for the .env file not found.\n"); exit(2); }

// 32 characters from a set that needs no quoting in .env or SQL and survives the app's .env parser.
$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789-_.~!%^*+';
$password = '';
for ($i = 0; $i < 32; $i++) { $password .= $alphabet[random_int(0, strlen($alphabet) - 1)]; }

try {
    $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $adminUser, $adminPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $exists = $pdo->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?');
    $exists->execute([$dbName]);
    if ((int)$exists->fetchColumn() === 0) { fwrite(STDERR, "Database $dbName does not exist.\n"); exit(2); }
    $privs = 'SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, CREATE TEMPORARY TABLES, LOCK TABLES';
    foreach (['localhost', '127.0.0.1'] as $h) {
        $acct = $pdo->quote($appUser) . '@' . $pdo->quote($h);
        $pdo->exec("CREATE USER IF NOT EXISTS $acct IDENTIFIED BY " . $pdo->quote($password));
        $pdo->exec("ALTER USER $acct IDENTIFIED BY " . $pdo->quote($password));
        $pdo->exec("REVOKE ALL PRIVILEGES, GRANT OPTION FROM $acct");
        $pdo->exec("GRANT $privs ON `$dbName`.* TO $acct");
    }
    $pdo->exec('FLUSH PRIVILEGES');
} catch (Throwable $e) {
    fwrite(STDERR, 'MySQL error: ' . $e->getMessage() . "\n"); exit(1);
}

// Write DB_USER / DB_PASS into .env (replace existing lines, keep everything else as it is).
$lines = is_file($envFile) ? array_map(static fn($l) => rtrim($l, "\r"), file($envFile, FILE_IGNORE_NEW_LINES) ?: []) : [];
$set = ['DB_USER' => $appUser, 'DB_PASS' => $password];
foreach ($lines as $i => $line) {
    foreach ($set as $k => $v) {
        if (preg_match('/^\s*' . $k . '\s*=/', $line)) { $lines[$i] = "$k=$v"; unset($set[$k]); }
    }
}
foreach ($set as $k => $v) { $lines[] = "$k=$v"; }
$tmp = $envFile . '.tmp' . bin2hex(random_bytes(4));
if (file_put_contents($tmp, implode(PHP_EOL, $lines) . PHP_EOL) === false || !rename($tmp, $envFile)) {
    @unlink($tmp);
    fwrite(STDERR, "Could not write $envFile. The MySQL account was changed: run this script again once the file is writable.\n"); exit(1);
}

// Check the new account can connect and see the database.
try {
    $app = new PDO("mysql:host=$host;dbname=$dbName;charset=utf8mb4", $appUser, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $tables = (int)$app->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->fetchColumn();
} catch (Throwable $e) {
    fwrite(STDERR, 'The new account could not connect: ' . $e->getMessage() . "\n"); exit(1);
}
echo "Account $appUser (localhost, 127.0.0.1) can use $dbName ($tables tables). Credentials written to the .env file (DB_USER, DB_PASS); the password is not shown.\n";
