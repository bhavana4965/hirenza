<?php
declare(strict_types=1);

@ini_set('session.gc_maxlifetime', '2400');
session_start();

const DB_HOST = '127.0.0.1';
const DB_NAME = 'talentAssessmentDB';
const DB_USER = 'root';
const DB_PASS = '';
const SESSION_IDLE_TIMEOUT = 1800; // 30 minutes of inactivity

function app_env(string $key, string $default = ''): string {
    static $dotEnv;
    if ($dotEnv === null) {
        $dotEnv = [];
        $envFile = __DIR__ . '/.env';
        if (is_file($envFile)) {
            foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
                [$k, $v] = explode('=', $line, 2);
                $dotEnv[trim($k)] = trim($v, " \t\n\r\0\x0B\"'");
            }
        }
    }
    $val = getenv($key);
    if ($val !== false && trim((string)$val) !== '') return trim((string)$val);
    return $dotEnv[$key] ?? $default;
}

/**
 * CONC-15: business time zone (APP_TIMEZONE in .env, default Asia/Kolkata). PHP uses it for every date, and each
 * database connection uses the same zone's current UTC offset, so NOW() in SQL and date() in PHP read the same clock.
 */
function app_timezone(): string {
    static $tz;
    if ($tz === null) {
        $tz = app_env('APP_TIMEZONE', 'Asia/Kolkata');
        try {
            new DateTimeZone($tz);
        } catch (Throwable $e) {
            error_log("Hirenza: APP_TIMEZONE '" . substr($tz, 0, 60) . "' is not a valid time zone; using Asia/Kolkata.");
            $tz = 'Asia/Kolkata';
        }
    }
    return $tz;
}
date_default_timezone_set(app_timezone());

// Optional fallback SMTP constants (or set SMTP_HOST / SMTP_PORT / SMTP_USER / SMTP_PASS in .env)
const SMTP_HOST = '';
const SMTP_PORT = 587;
const SMTP_SECURE = 'tls'; // 'tls' (587 STARTTLS), 'ssl' (465), or 'none'
const SMTP_USER = '';
const SMTP_PASS = '';
const SMTP_FROM_EMAIL = '';
const SMTP_FROM_NAME = 'TalentAssess AI';

function smtp_read_response($fp): string {
    $data = '';
    while (($line = fgets($fp, 515)) !== false) {
        $data .= $line;
        if (strlen($line) < 4 || $line[3] === ' ') break;
    }
    return $data;
}

function smtp_expect($fp, array $expectedCodes, ?string &$error = null): bool {
    $resp = smtp_read_response($fp);
    $code = (int)substr($resp, 0, 3);
    if (!in_array($code, $expectedCodes, true)) {
        $error = 'SMTP error: ' . trim($resp ?: 'no response');
        return false;
    }
    return true;
}

function sendgrid_send_mail(string $toEmail, string $subject, string $body, string $apiKey, string $fromEmail, string $fromName, ?string &$error = null, ?string $htmlBody = null): bool {
    $error = null;
    if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        $error = 'SendGrid error: set a valid verified sender in SENDGRID_FROM_EMAIL (or SMTP_FROM_EMAIL) in .env.';
        return false;
    }
    $contentParts = [
        ['type' => 'text/plain', 'value' => $body],
    ];
    if ($htmlBody !== null && trim($htmlBody) !== '') {
        $contentParts[] = ['type' => 'text/html', 'value' => $htmlBody];
    }
    $payload = json_encode([
        'personalizations' => [
            ['to' => [['email' => $toEmail]]],
        ],
        'from' => [
            'email' => $fromEmail,
            'name' => $fromName,
        ],
        'subject' => $subject,
        'content' => $contentParts,
    ]);

    $response = false;
    $httpCode = 0;
    $transportErr = '';

    if (function_exists('curl_init')) {
        $ch = curl_init('https://api.sendgrid.com/v3/mail/send');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $apiKey,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => 20,
        ]);
        $response = curl_exec($ch);
        $transportErr = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    } elseif (ini_get('allow_url_fopen') && in_array('https', stream_get_wrappers(), true)) {
        $caFile = 'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt';
        $sslOpts = ['verify_peer' => true, 'verify_peer_name' => true];
        if (is_file($caFile)) $sslOpts['cafile'] = $caFile;
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Authorization: Bearer {$apiKey}\r\nContent-Type: application/json\r\n",
                'content' => (string)$payload,
                'ignore_errors' => true,
                'timeout' => 20,
            ],
            'ssl' => $sslOpts,
        ]);
        $response = @file_get_contents('https://api.sendgrid.com/v3/mail/send', false, $ctx);
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\b/', $http_response_header[0], $m)) {
            $httpCode = (int)$m[1];
        }
        if ($response === false && $httpCode === 0) {
            $lastErr = error_get_last();
            $transportErr = $lastErr['message'] ?? 'HTTPS stream request failed';
        }
    } else {
        $error = 'SendGrid error: neither PHP cURL nor HTTPS stream wrapper is enabled.';
        return false;
    }

    if (($response === false && $httpCode === 0) || $transportErr !== '') {
        $error = 'SendGrid request failed: ' . ($transportErr ?: 'network error');
        return false;
    }
    if ($httpCode >= 200 && $httpCode < 300) {
        return true;
    }
    $decoded = json_decode((string)$response, true);
    $msg = $decoded['errors'][0]['message'] ?? trim((string)$response);
    $error = "SendGrid error (HTTP $httpCode): " . ($msg ?: 'request rejected');
    return false;
}

function smtp_send_mail(string $toEmail, string $subject, string $body, ?string &$error = null, ?string $htmlBody = null): bool {
    $error = null;
    $sendgridKey = app_env('SENDGRID_API_KEY');
    $fromName = app_env('SENDGRID_FROM_NAME', app_env('SMTP_FROM_NAME', SMTP_FROM_NAME));
    if ($sendgridKey !== '') {
        $sgFrom = app_env('SENDGRID_FROM_EMAIL', app_env('SMTP_FROM_EMAIL', SMTP_FROM_EMAIL));
        return sendgrid_send_mail($toEmail, $subject, $body, $sendgridKey, $sgFrom, $fromName, $error, $htmlBody);
    }

    $host = app_env('SMTP_HOST', app_env('SMTP_SERVER', SMTP_HOST));
    $port = (int)app_env('SMTP_PORT', (string)SMTP_PORT);
    $secure = strtolower(app_env('SMTP_SECURE', SMTP_SECURE));
    $user = app_env('SMTP_USER', app_env('SMTP_USERNAME', SMTP_USER));
    $pass = app_env('SMTP_PASS', app_env('SMTP_PASSWORD', SMTP_PASS));
    $fromEmail = app_env('SMTP_FROM_EMAIL', SMTP_FROM_EMAIL ?: $user ?: 'no-reply@localhost');

    $hasHtml = ($htmlBody !== null && trim($htmlBody) !== '');
    if ($host === '') {
        $headers = 'From: ' . $fromName . ' <' . $fromEmail . ">\r\nMIME-Version: 1.0\r\nContent-Type: " . ($hasHtml ? 'text/html' : 'text/plain') . '; charset=UTF-8';
        $sent = @mail($toEmail, $subject, $hasHtml ? (string)$htmlBody : $body, $headers);
        if (!$sent) {
            $error = 'SMTP is not configured. Set SMTP_HOST, SMTP_PORT, SMTP_USER, and SMTP_PASS in config.php or .env.';
        }
        return $sent;
    }

    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false]]);
    $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        $error = "SMTP connection failed ($errno): $errstr";
        return false;
    }
    stream_set_timeout($fp, 15);

    if (!smtp_expect($fp, [220], $error)) { fclose($fp); return false; }
    $ehloHost = preg_replace('/[^A-Za-z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
    fwrite($fp, "EHLO {$ehloHost}\r\n");
    if (!smtp_expect($fp, [250], $error)) { fclose($fp); return false; }

    if ($secure === 'tls') {
        fwrite($fp, "STARTTLS\r\n");
        if (!smtp_expect($fp, [220], $error)) { fclose($fp); return false; }
        $crypto = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT);
        if ($crypto !== true) {
            $error = 'SMTP STARTTLS handshake failed.';
            fclose($fp);
            return false;
        }
        fwrite($fp, "EHLO {$ehloHost}\r\n");
        if (!smtp_expect($fp, [250], $error)) { fclose($fp); return false; }
    }

    if ($user !== '') {
        fwrite($fp, "AUTH LOGIN\r\n");
        if (!smtp_expect($fp, [334], $error)) { fclose($fp); return false; }
        fwrite($fp, base64_encode($user) . "\r\n");
        if (!smtp_expect($fp, [334], $error)) { fclose($fp); return false; }
        fwrite($fp, base64_encode($pass) . "\r\n");
        if (!smtp_expect($fp, [235], $error)) { fclose($fp); return false; }
    }

    fwrite($fp, "MAIL FROM:<{$fromEmail}>\r\n");
    if (!smtp_expect($fp, [250], $error)) { fclose($fp); return false; }
    fwrite($fp, "RCPT TO:<{$toEmail}>\r\n");
    if (!smtp_expect($fp, [250, 251], $error)) { fclose($fp); return false; }
    fwrite($fp, "DATA\r\n");
    if (!smtp_expect($fp, [354], $error)) { fclose($fp); return false; }

    $encodedSubject = function_exists('mb_encode_mimeheader') ? mb_encode_mimeheader($subject, 'UTF-8') : $subject;
    $normBody = str_replace(["\r\n", "\r"], "\n", $body);
    $normBody = preg_replace('/^\./m', '..', $normBody) ?? $normBody;
    $normBody = str_replace("\n", "\r\n", $normBody);

    $headers = [
        'Date: ' . date('r'),
        'From: ' . $fromName . ' <' . $fromEmail . '>',
        'To: <' . $toEmail . '>',
        'Subject: ' . $encodedSubject,
        'MIME-Version: 1.0',
    ];
    if ($hasHtml) {
        $boundary = '=_TA_' . bin2hex(random_bytes(8));
        $normHtml = str_replace(["\r\n", "\r"], "\n", (string)$htmlBody);
        $normHtml = preg_replace('/^\./m', '..', $normHtml) ?? $normHtml;
        $normHtml = str_replace("\n", "\r\n", $normHtml);
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
        $payloadBody = "--{$boundary}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . $normBody . "\r\n\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . $normHtml . "\r\n\r\n"
            . "--{$boundary}--";
    } else {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: 8bit';
        $payloadBody = $normBody;
    }
    fwrite($fp, implode("\r\n", $headers) . "\r\n\r\n" . $payloadBody . "\r\n.\r\n");
    if (!smtp_expect($fp, [250], $error)) { fclose($fp); return false; }

    fwrite($fp, "QUIT\r\n");
    fclose($fp);
    return true;
}

/** The database the app uses: DB_NAME from .env when set (hosting panels such as cPanel prefix database names), else the default above. */
function app_db_name(): string {
    return app_env('DB_NAME') ?: DB_NAME;
}

function db(): PDO {
    static $pdo;
    if (!$pdo instanceof PDO) {
        $pdo = new PDO(
            // DB_HOST / DB_NAME / DB_USER / DB_PASS come from .env when set (production uses a dedicated account limited to this database);
            // without them (e.g. QA copies) the defaults above are used.
            'mysql:host=' . (app_env('DB_HOST') ?: DB_HOST) . ';dbname=' . app_db_name() . ';charset=utf8mb4',
            (app_env('DB_USER') ?: DB_USER),
            (app_env('DB_PASS') ?: DB_PASS),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        // CONC-15: the database session uses the business time zone's current offset (computed by PHP, so DST zones work).
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function require_login(): void {
    if (!current_user()) {
        header('Location: ' . route_url('login'));
        exit;
    }
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_verify(): void {
    if (
        ($_POST['_csrf'] ?? '') === ''
        || !hash_equals($_SESSION['csrf'] ?? '', (string)$_POST['_csrf'])
    ) {
        http_response_code(403);
        exit('Invalid or missing CSRF token.');
    }
}

function app_base_path(): string {
    $projectPath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $projectPath === '' ? '' : $projectPath;
}

function application_base_url(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? '127.0.0.1';
    return $scheme . '://' . $host . app_base_path();
}

function route_url(string $route, array $query = []): string {
    $route = ltrim($route, '/');
    $base = app_base_path();
    $url = ($base !== '' ? $base : '') . '/' . $route;
    if ($query) {
        $url .= '?' . http_build_query($query);
    }
    return $url;
}

function json_response(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function role_allows(array $roles): bool {
    $user = current_user();
    return $user && in_array($user['role'], $roles, true);
}

/**
 * Audit log retention (BA-Q9). Days to keep audit entries: AUDIT_RETENTION_DAYS in .env, default 730 (2 years).
 * CONC-14: only a whole number from 30 to 3650 is used; any other value is ignored and 730 is used instead.
 */
function audit_retention_days(): int {
    return audit_retention_ignored_value() === null ? (int)trim(app_env('AUDIT_RETENTION_DAYS', '730')) : 730;
}

/** CONC-14: the configured AUDIT_RETENTION_DAYS value when it is not a whole number from 30 to 3650 (so it is ignored), else null. */
function audit_retention_ignored_value(): ?string {
    $v = trim(app_env('AUDIT_RETENTION_DAYS', '730'));
    return (ctype_digit($v) && strlen($v) <= 4 && (int)$v >= 30 && (int)$v <= 3650) ? null : $v;
}

/**
 * Delete audit entries older than the retention period, in batches, and record that the purge ran.
 * Entries about a candidate who is still active (evaluation decision Pending or On Hold, or a resume
 * that is not closed) are kept. CONC-16: an onboarded candidate's process is closed, so the entries about their resume
 * are purged like their evaluation report entries. Returns ['deleted' => int, 'days' => int, 'more' => bool].
 * CONC-14: $ignoredSetting = the AUDIT_RETENTION_DAYS value that was ignored (audit_retention_ignored_value()), logged in the run.
 * PERF-04: the active report/resume ids are read once; old entries are read 30 days at a time through the
 * (created_at, entity_type, entity_id) index and deleted by primary key, 1000 per statement. With $timeBudget > 0
 * (seconds) it stops after about that long and returns more=true when entries remain (web "Run purge now");
 * 0 = run to the end (scheduled CLI job).
 */
function purge_audit_log(PDO $pdo, string $trigger, ?int $actorId = null, float $timeBudget = 0.0, ?string $ignoredSetting = null): array {
    $days = audit_retention_days();
    $started = microtime(true);
    $cutoff = (string)$pdo->query("SELECT NOW() - INTERVAL {$days} DAY")->fetchColumn();
    $activeReports = array_flip(array_map('intval', $pdo->query("SELECT id FROM candidate_evaluation_reports WHERE onboarding_decision IN ('pending','on_hold')")->fetchAll(PDO::FETCH_COLUMN)));
    $activeResumes = array_flip(array_map('intval', $pdo->query("SELECT cr.id FROM candidate_resumes cr WHERE cr.screening_status NOT IN ('Rejected','Offer Declined','Disqualified') AND NOT EXISTS (SELECT 1 FROM assessment_invitations ai JOIN candidate_evaluation_reports er ON er.id=ai.evaluation_report_id WHERE ai.candidate_resume_id=cr.id AND (er.is_onboarded=1 OR er.onboarding_decision='onboarded'))")->fetchAll(PDO::FETCH_COLUMN)));
    $from = (string)$pdo->query('SELECT MIN(created_at) FROM audit_log')->fetchColumn();
    $pick = $pdo->prepare('SELECT id, entity_type, entity_id FROM audit_log WHERE created_at >= ? AND created_at < ?');
    $deleted = 0;
    $more = false;
    while ($from !== '' && $from < $cutoff && !$more) {
        $to = min($cutoff, date('Y-m-d H:i:s', (int)strtotime($from . ' +30 days')));
        $pick->execute([$from, $to]);
        $ids = [];
        foreach ($pick->fetchAll(PDO::FETCH_NUM) as [$id, $type, $eid]) {
            $eid = (int)$eid;
            if (($type === 'evaluation_report' && isset($activeReports[$eid])) || ($type === 'candidate_resume' && isset($activeResumes[$eid]))) {
                continue;
            }
            $ids[] = (int)$id;
        }
        foreach (array_chunk($ids, 1000) as $chunk) {
            $deleted += (int)$pdo->exec('DELETE FROM audit_log WHERE id IN (' . implode(',', $chunk) . ')');
            if ($timeBudget > 0 && (microtime(true) - $started) >= $timeBudget) {
                $more = true;
                break;
            }
        }
        $from = $to;
    }
    $actorRole = null;
    if ($actorId) {
        $roleSt = $pdo->prepare('SELECT role FROM users WHERE id=?');
        $roleSt->execute([$actorId]);
        $actorRole = $roleSt->fetchColumn() ?: null;
    }
    $runDetails = ['deleted' => $deleted, 'retention_days' => $days, 'trigger' => $trigger] + ($more ? ['more_remaining' => true] : []);
    if ($ignoredSetting !== null) {
        $runDetails['warning'] = "configured value '" . substr($ignoredSetting, 0, 40) . "' ignored, {$days} days used";
    }
    $pdo->prepare("INSERT INTO audit_log (actor_user_id, actor_role, action, entity_type, details) VALUES (?, ?, 'audit_log_purged', 'audit_log', ?)")
        ->execute([$actorId, $actorRole, json_encode($runDetails, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
    return ['deleted' => $deleted, 'days' => $days, 'more' => $more];
}
