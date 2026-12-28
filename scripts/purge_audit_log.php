<?php
/**
 * Hirenza — audit log retention purge (command line only). BA-Q9.
 *
 * Removes audit log entries older than AUDIT_RETENTION_DAYS (.env; default 730 days = 2 years).
 * Entries about candidates who are still in process are kept. Each run is itself recorded in the
 * audit log ("Audit Log Purged", with the number removed), so you can see that the job ran.
 *
 * CONC-14: AUDIT_RETENTION_DAYS must be a whole number from 30 to 3650. Any other value is ignored: the purge
 * still runs with 730 days, a warning goes to STDERR, the logged run says "configured value '<v>' ignored",
 * and the script exits with code 2 so the scheduler shows the run as failed. Exit 1 = the purge itself failed.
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

$ignored = audit_retention_ignored_value();
if ($ignored !== null) {
    fwrite(STDERR, "Warning: AUDIT_RETENTION_DAYS configured value '" . substr($ignored, 0, 40) . "' ignored (use a whole number of days from 30 to 3650); purging with the default of " . audit_retention_days() . " days.\n");
}
try {
    $r = purge_audit_log(db(), 'scheduled job (CLI)', null, 0.0, $ignored);
    echo date('Y-m-d H:i:s') . " Audit log purge: {$r['deleted']} entries older than {$r['days']} days removed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Audit log purge failed: ' . $e->getMessage() . "\n");
    exit(1);
}
exit($ignored !== null ? 2 : 0);
