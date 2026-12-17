<?php
/**
 * Hirenza — audit log retention purge (command line only). BA-Q9.
 *
 * Removes audit log entries older than AUDIT_RETENTION_DAYS (.env; default 730 days = 2 years).
 * Entries about candidates who are still active are kept. Each run is itself recorded in the
 * audit log ("Audit Log Purged", with the number removed), so you can see that the job ran.
 *
 * Schedule it, for example daily, with Windows Task Scheduler:
 *   C:\xampp\php\php.exe C:\xampp\htdocs\talentAssessmentAI\scripts\purge_audit_log.php
 * or on Linux with cron:
 *   15 2 * * *  php /var/www/talentAssessmentAI/scripts/purge_audit_log.php
 *
 * Admins can also run it from Admin > Audit Log > "Run purge now".
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require __DIR__ . '/../config.php';

try {
    $r = purge_audit_log(db(), 'scheduled job (CLI)');
    echo date('Y-m-d H:i:s') . " Audit log purge: {$r['deleted']} entries older than {$r['days']} days removed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Audit log purge failed: ' . $e->getMessage() . "\n");
    exit(1);
}
