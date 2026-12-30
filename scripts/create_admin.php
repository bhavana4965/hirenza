<?php
/**
 * Hirenza — create an Admin account (command line only).
 *
 * User Management in the app cannot create Admins or change a user to Admin, so new Admins are
 * created here, by someone with access to the server:
 *
 *   php scripts/create_admin.php <email> "<full name>" ["<organization>"]
 *
 * The organization defaults to that of the first active Admin. The new Admin gets a random
 * temporary password that must be changed at first sign-in; it is printed once on screen and is
 * not stored or logged anywhere. An audit log entry is written. If an account already exists for
 * the email, nothing is changed. It cannot be run from a browser.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$email = strtolower(trim((string)($argv[1] ?? '')));
$name = trim((string)preg_replace('/\s+/u', ' ', (string)($argv[2] ?? '')));
$org = trim((string)preg_replace('/\s+/u', ' ', (string)($argv[3] ?? '')));
// FIX20 (A2): same rule as the user forms.
$orgLen = function_exists('mb_strlen') ? mb_strlen($org, 'UTF-8') : strlen($org);
if ($org !== '' && ($orgLen < 2 || $orgLen > 150 || !preg_match("/^[\\p{L}\\p{N}][\\p{L}\\p{N} .,&'()\\/-]*$/u", $org))) {
    fwrite(STDERR, "The organization name must be 2-150 characters: letters, numbers, spaces and . , & ' ( ) / -, starting with a letter or number.\n");
    exit(1);
}
$nameLen = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190 || $nameLen < 2 || $nameLen > 150) {
    fwrite(STDERR, "Usage: php scripts/create_admin.php <email> \"<full name, 2-150 characters>\" [\"<organization>\"]\n");
    exit(1);
}
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require __DIR__ . '/../config.php';

$pdo = db();
$dup = $pdo->prepare('SELECT id FROM users WHERE LOWER(email)=? LIMIT 1');
$dup->execute([$email]);
if ($dup->fetchColumn()) {
    fwrite(STDERR, "An account already exists for that email. Nothing was changed.\n");
    exit(1);
}
if ($org === '') {
    $org = (string)$pdo->query("SELECT organization_name FROM users WHERE role='admin' AND is_active=1 AND organization_name IS NOT NULL AND organization_name<>'' ORDER BY id LIMIT 1")->fetchColumn();
}

$sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!@#$%^&*'];
$all = implode('', $sets);
$chars = [];
foreach ($sets as $set) {
    $chars[] = $set[random_int(0, strlen($set) - 1)];
}
while (count($chars) < 16) {
    $chars[] = $all[random_int(0, strlen($all) - 1)];
}
shuffle($chars);
$temp = implode('', $chars);

$pdo->prepare("INSERT INTO users (email, hashed_password, full_name, organization_name, role, must_reset_password, is_active) VALUES (?,?,?,?,'admin',1,1)")
    ->execute([$email, password_hash($temp, PASSWORD_BCRYPT), $name, $org !== '' ? $org : null]);
$newId = (int)$pdo->lastInsertId();
try { // FIX19 (A5): password set now. Skipped if the column does not exist yet.
    $pdo->prepare('UPDATE users SET password_changed_at=NOW() WHERE id=?')->execute([$newId]);
} catch (Throwable $ignored) {
}
try {
    $pdo->prepare("INSERT INTO audit_log (action, entity_type, entity_id, details) VALUES ('admin_created_cli','user',?,?)")
        ->execute([$newId, '{"source":"scripts/create_admin.php"}']);
} catch (Throwable $ignored) {
}

echo "Admin account created for {$name}" . ($org !== '' ? " ({$org})" : '') . ".\n";
echo "Temporary password (shown once):\n\n    {$temp}\n\n";
echo "Sign in with it; Hirenza will ask for a new password straight away.\n";
