<?php
// Group X tests (fix16): php tests.php <BASE_URL> <DB_NAME>
//   X-REJ  A rejection names who decided: "Rejected by Admin: <reason>" or "Rejected by Account Manager: <reason>"
//   X-UM   The unreachable "Make another user an Admin first" message is gone; Admin roles stay read-only
//   X-AL   Audit Log filters and buttons share one line from 1024 to 1600 px
// Changes one QA evaluation report and its candidate, then restores them. Uses ../Q/browser.js (headless Edge, Node 22+).
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_qa', '/');
$DBN = $argv[2] ?? 'hz_qa';
if (strtolower($DBN) === 'talentassessmentdb') { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$db = new PDO("mysql:host=localhost;dbname={$DBN};charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
const SESS_DIR = 'C:/xampp/tmp';
$APPDIR = 'C:/xampp/htdocs/' . basename((string)parse_url($BASE, PHP_URL_PATH));
$LOG = 'C:/xampp/apache/logs/error.log';
$logStart = is_file($LOG) ? filesize($LOG) : 0;

$SIDS = [];
function mksess(int $uid, string $sid): void {
    global $db, $SIDS;
    $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 's16-csrf-' . $sid, 'last_activity' => time()];
    if (array_key_exists('session_version', $u)) { $data['session_version'] = (int)$u['session_version']; $data['user']['session_version'] = (int)$u['session_version']; }
    $s = '';
    foreach ($data as $k => $v) $s .= $k . '|' . serialize($v);
    file_put_contents(SESS_DIR . '/sess_' . $sid, $s);
    $SIDS[] = $sid;
}
function http(string $method, string $path, array $post = [], ?string $sid = null): array {
    global $BASE;
    $ch = curl_init($BASE . $path);
    $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 120, CURLOPT_ENCODING => ''];
    if ($sid) $o[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($post + ['_csrf' => 's16-csrf-' . $sid]); }
    curl_setopt_array($ch, $o);
    $body = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ['code' => $code, 'body' => $body];
}
function get(string $path, string $sid): array { return http('GET', $path, [], $sid); }
function has(string $body, string $needle): bool { return stripos($body, $needle) !== false; }
function yn(bool $b): string { return $b ? 'yes' : 'no'; }
function browser(string $scenario, string $sid, string ...$args): array {
    global $BASE;
    $cmd = 'node ' . escapeshellarg(dirname(__DIR__) . '/Q/browser.js') . ' ' . escapeshellarg($scenario) . ' ' . escapeshellarg($BASE) . ' ' . escapeshellarg($sid) . ' ' . implode(' ', array_map('escapeshellarg', $args));
    $out = (string)shell_exec($cmd . ' 2>&1');
    $j = json_decode(trim((string)strrchr("\n" . trim($out), "\n")), true);
    return is_array($j) ? $j : ['error' => 'no JSON: ' . substr($out, 0, 200)];
}
/** Runs browser steps (list of ['js' => ..] / ['go' => ..] / ['wait' => ..]); returns the values. */
function steps(string $sid, string $path, array $steps): array {
    $f = tempnam(sys_get_temp_dir(), 's16steps');
    file_put_contents($f, json_encode($steps));
    $r = browser('steps', $sid, $path, '@' . $f);
    @unlink($f);
    if (!empty($r['error'])) throw new RuntimeException('browser: ' . $r['error']);
    return $r;
}
$results = [];
function t(string $id, string $title, callable $fn): void {
    global $results;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage() . ' @' . $e->getLine(); }
    $results[] = $ok;
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ' ' . $title . ' | ' . preg_replace('/\s+/', ' ', (string)$actual) . "\n";
}
$admin = (int)$db->query("SELECT id FROM users WHERE role='admin' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
$sidA = 's16a' . bin2hex(random_bytes(8)); mksess($admin, $sidA);

/* ------------------------------------------------------------ X-REJ (one report: saved now, restored at the end) */
$REP = $db->query('SELECT r.*, i.candidate_resume_id AS x_res, j.user_id AS x_owner FROM candidate_evaluation_reports r JOIN assessment_generations a ON a.id=r.assessment_generation_id JOIN jd_uploads j ON j.id=a.source_material_id LEFT JOIN assessment_invitations i ON i.evaluation_report_id=r.id ORDER BY r.id DESC LIMIT 1')->fetch();
$COLS = $REP ? array_values(array_filter(array_keys($REP), static fn($c) => $c !== 'id' && !str_starts_with($c, 'x_'))) : [];
$RES = ($REP && $REP['x_res']) ? $db->query('SELECT id, screening_status, assessment_status FROM candidate_resumes WHERE id=' . (int)$REP['x_res'])->fetch() : null;
$restore = static function () use ($db, $REP, $COLS, $RES): void {
    if (!$REP) return;
    $db->prepare('UPDATE candidate_evaluation_reports SET ' . implode(', ', array_map(static fn($c) => "`$c`=?", $COLS)) . ' WHERE id=?')->execute(array_merge(array_map(static fn($c) => $REP[$c], $COLS), [(int)$REP['id']]));
    if ($RES) $db->prepare('UPDATE candidate_resumes SET screening_status=?, assessment_status=? WHERE id=?')->execute([$RES['screening_status'], $RES['assessment_status'], $RES['id']]);
};
$reject = static function (string $sid, string $why) use ($db, $REP): string {
    $db->prepare("UPDATE candidate_evaluation_reports SET is_selected=1, onboarding_decision=NULL, is_onboarded=0, closed_reason=NULL, on_hold_at=NULL WHERE id=?")->execute([(int)$REP['id']]);
    http('POST', '/reports', ['_action' => 'am-onboarding-decision', 'report_id' => (int)$REP['id'], 'decision' => 'reject', 'onboarding_notes' => $why, 'return_to' => 'reports'], $sid);
    return (string)$db->query('SELECT COALESCE(closed_reason,"") FROM candidate_evaluation_reports WHERE id=' . (int)$REP['id'])->fetchColumn();
};
try {
t('X-REJ-1', 'Admin rejection is saved as "Rejected by Admin: <reason>" and shown so on the report page', function () use ($REP, $reject, $sidA) {
    if (!$REP) return [false, 'no evaluation report'];
    $why = $reject($sidA, 'X16 admin reason for the test');
    http('POST', '/reports', ['_action' => 'open-report', 'report_id' => (int)$REP['id']], $sidA);
    $page = get('/report', $sidA)['body'];
    $ok = $why === 'Rejected by Admin: X16 admin reason for the test' && has($page, 'Rejected by Admin: X16 admin reason for the test');
    return [$ok, 'saved="' . $why . '", report page shows it=' . yn(has($page, 'Rejected by Admin: X16 admin reason for the test'))];
});
t('X-REJ-2', 'Account Manager rejection still says "Rejected by Account Manager: <reason>"', function () use ($db, $REP, $reject) {
    if (!$REP) return [false, 'no evaluation report'];
    $owner = (int)$REP['x_owner'];
    $role = (string)$db->query('SELECT role FROM users WHERE id=' . $owner)->fetchColumn();
    if ($role !== 'account_manager') $owner = (int)$db->query("SELECT id FROM users WHERE role='account_manager' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
    $sid = 's16m' . bin2hex(random_bytes(8)); mksess($owner, $sid);
    $why = $reject($sid, 'X16 account manager reason');
    $ok = $why === 'Rejected by Account Manager: X16 account manager reason' || ($why === '' && $role !== 'account_manager');
    return [$ok, 'saved="' . $why . '"' . ($role !== 'account_manager' ? ' (job not owned by an Account Manager; the AM may have no access)' : '')];
});
} finally { $restore(); }
t('X-REJ-3', 'The status filter names the stage, not a role', function () use ($APPDIR) {
    $src = (string)file_get_contents($APPDIR . '/index.php');
    return [str_contains($src, "'am-eval:Rejected' => 'Rejected at onboarding decision'"), 'label=' . yn(str_contains($src, 'Rejected at onboarding decision'))];
});

/* ------------------------------------------------------------ X-UM */
t('X-UM-1', 'The unreachable "Make another user an Admin first" message is removed from the code', function () use ($APPDIR) {
    $src = (string)file_get_contents($APPDIR . '/index.php');
    return [!str_contains($src, 'Make another user an Admin first') && str_contains($src, 'This is the last active Admin and cannot be deactivated.'), 'old message present=' . yn(str_contains($src, 'Make another user an Admin first')) . ', last-Admin deactivation guard kept=' . yn(str_contains($src, 'cannot be deactivated'))];
});

/* ------------------------------------------------------------ X-AL */
t('X-AL-1', 'Audit Log: filters and buttons share one line at 1024, 1100, 1200, 1280 and 1600 px', function () use ($sidA) {
    $out = []; $ok = true;
    foreach ([1024, 1100, 1200, 1280, 1600] as $w) {
        $d = steps($sidA, '/audit-log', [['viewport' => [$w, 900]], ['js' => '(function(){var q=document.querySelector("#auditFilterForm input[name=q]").getBoundingClientRect(),b=document.querySelector("#auditFilterForm .hz-adm-btns").getBoundingClientRect(),a=document.querySelector("#auditFilterForm select[name=actor]").getBoundingClientRect();return Math.max(Math.abs(Math.round(q.bottom)-Math.round(b.bottom)),Math.abs(Math.round(a.bottom)-Math.round(b.bottom)));})()']])['values'][1];
        $ok = $ok && $d <= 1; $out[] = "$w px: " . ($d <= 1 ? 'one line' : "off by {$d}px");
    }
    return [$ok, implode(', ', $out)];
});

/* ------------------------------------------------------------ log + cleanup */
t('LOG', 'No PHP warnings or errors in the Apache log during this run', function () use ($LOG, $logStart) {
    $new = is_file($LOG) ? (string)file_get_contents($LOG, false, null, $logStart) : '';
    $bad = preg_grep('/PHP (Warning|Fatal|Parse|Notice|Deprecated)/', explode("\n", $new));
    return [!$bad, $bad ? substr(implode(' / ', $bad), 0, 300) : 'clean'];
});
foreach ($SIDS as $s) @unlink(SESS_DIR . '/sess_' . $s);
$pass = count(array_filter($results));
echo "X: $pass / " . count($results) . " passed\n";
exit($pass === count($results) ? 0 : 1);
