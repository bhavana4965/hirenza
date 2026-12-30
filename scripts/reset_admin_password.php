<?php
/**
 * Hirenza — Admin password recovery (command line only).
 *
 * Use this when no Admin can sign in, for example after the round-13 upgrade disabled the old
 * built-in Admin password and email (Forgot password) is not configured.
 *
 *   php scripts/reset_admin_password.php admin-email@example.com
 *
 * Sets a new random temporary password for that ACTIVE Admin, marks it "must change at first
 * sign-in", writes an audit log entry, and prints the temporary password once on screen.
 * It cannot be run from a browser.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$email = strtolower(trim((string)($argv[1] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php scripts/reset_admin_password.php <admin email>\n");
    exit(1);
}
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require __DIR__ . '/../config.php';

$pdo = db();
$st = $pdo->prepare("SELECT id, full_name FROM users WHERE LOWER(email)=? AND role='admin' AND is_active=1 LIMIT 1");
$st->execute([$email]);
$admin = $st->fetch();
if (!$admin) {
    fwrite(STDERR, "No active Admin account found for that email.\n");
    exit(1);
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

$pdo->prepare('UPDATE users SET hashed_password=?, must_reset_password=1 WHERE id=?')
    ->execute([password_hash($temp, PASSWORD_BCRYPT), (int)$admin['id']]);
// FIX19 (A5): record the change and clear a sign-in lock. Skipped if the columns do not exist yet.
try {
    $pdo->prepare('UPDATE users SET password_changed_at=NOW(), failed_login_count=0, locked_until=NULL WHERE id=?')->execute([(int)$admin['id']]);
} catch (Throwable $ignored) {
}
// End every open session of this Admin (CONC-12). Skipped if the column does not exist yet.
try {
    $pdo->prepare('UPDATE users SET session_version = session_version + 1 WHERE id=?')->execute([(int)$admin['id']]);
} catch (Throwable $ignored) {
}
try {
    $pdo->prepare("INSERT INTO audit_log (action, entity_type, entity_id, details) VALUES ('admin_password_reset_cli','user',?,?)")
        ->execute([(int)$admin['id'], '{"source":"scripts/reset_admin_password.php"}']);
} catch (Throwable $ignored) {
}

echo "Temporary password for " . ($admin['full_name'] ?: 'the Admin') . " (shown once):\n\n    {$temp}\n\n";
echo "Sign in with it; Hirenza will ask for a new password straight away.\n";
