<?php
// Group AC tests (fix21): php tests.php <BASE_URL> <DB_NAME>
//   AC-CHIP  Table cells holding two or more badges or chips are not cut to one line, so every chip stays visible
//            (Admin Evaluation Reports interview chips after a waive; User Management Locked + Active badges)
//   AC-CLAMP Plain text cells are still cut to one line, and their sizing text collapses runs of whitespace
// Creates its own tagged fixtures in the QA database.
// Creates its own tagged fixtures in the QA database.
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_qa', '/');
$DBN = $argv[2] ?? 'hz_qa';
if (strtolower($DBN) === 'talentassessmentdb') { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$db = new PDO("mysql:host=localhost;dbname={$DBN};charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
const SESS_DIR = 'C:/xampp/tmp';
$APPDIR = 'C:/xampp/htdocs/' . basename((string)parse_url($BASE, PHP_URL_PATH));
$LOG = 'C:/xampp/apache/logs/error.log';
$logStart = is_file($LOG) ? filesize($LOG) : 0;
$TAG = 'QAC' . bin2hex(random_bytes(3));

function ins(string $sql, array $p): int { global $db; $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(string $sql, array $p = []) { global $db; $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
function qa(string $sql, array $p = []): array { global $db; $st = $db->prepare($sql); $st->execute($p); return $st->fetchAll(); }
$SIDS = [];
function mksess(int $uid, string $sid): void {
    global $db, $SIDS;
    $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
    $s = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image'] ?? null], 'csrf' => 'qac-csrf-' . $sid, 'last_activity' => time()];
    if (array_key_exists('session_version', $u)) { $s['user']['session_version'] = (int)$u['session_version']; $s['session_version'] = (int)$u['session_version']; }
    $out = '';
    foreach ($s as $k => $v) $out .= $k . '|' . serialize($v);
    file_put_contents(SESS_DIR . '/sess_' . $sid, $out);
    $SIDS[] = $sid;
}
function sessFlash(string $sid): string {
    $raw = (string)@file_get_contents(SESS_DIR . '/sess_' . $sid);
    if (!preg_match('/_flash\|a:2:\{s:4:"type";s:\d+:"[a-z]+";s:7:"message";s:(\d+):"/', $raw, $m, PREG_OFFSET_CAPTURE)) return '';
    return substr($raw, $m[0][1] + strlen($m[0][0]), (int)$m[1][0]);
}
function http(string $method, string $path, array $post = [], ?string $sid = null, ?string $jar = null, bool $follow = true): array {
    global $BASE;
    $ch = curl_init($BASE . $path);
    $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_TIMEOUT => 120, CURLOPT_ENCODING => ''];
    if ($sid) $o[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($jar) { $o[CURLOPT_COOKIEJAR] = $jar; $o[CURLOPT_COOKIEFILE] = $jar; }
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($post + ($sid ? ['_csrf' => 'qac-csrf-' . $sid] : [])); }
    curl_setopt_array($ch, $o);
    $body = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ['code' => $code, 'body' => $body];
}
function get(string $path, string $sid): array { return http('GET', $path, [], $sid); }
function post(string $path, array $data, string $sid): array { return http('POST', $path, $data, $sid, null, false); }
function plain(string $html): string { return html_entity_decode(strip_tags((string)preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
$JARS = [];
function signin(string $email, string $pw): string {
    global $JARS;
    $jar = tempnam(sys_get_temp_dir(), 'qac'); $JARS[] = $jar;
    $p = http('GET', '/login', [], null, $jar);
    preg_match('/name="_csrf" value="([^"]+)"/', $p['body'], $m);
    $r = http('POST', '/login', ['_action' => 'login', '_csrf' => $m[1] ?? '', 'email' => $email, 'password' => $pw], null, $jar);
    return plain($r['body']);
}
function browser(string $scenario, string $sid, string ...$args): array {
    global $BASE;
    $cmd = 'node ' . escapeshellarg(dirname(__DIR__) . '/Q/browser.js') . ' ' . escapeshellarg($scenario) . ' ' . escapeshellarg($BASE) . ' ' . escapeshellarg($sid) . ' ' . implode(' ', array_map('escapeshellarg', $args));
    $out = (string)shell_exec($cmd . ' 2>&1');
    $j = json_decode(trim((string)strrchr("\n" . trim($out), "\n")), true);
    return is_array($j) ? $j : ['error' => 'no JSON: ' . substr($out, 0, 200)];
}
function steps(string $sid, string $path, array $steps): array {
    $f = tempnam(sys_get_temp_dir(), 'qacsteps');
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

/* ------------------------------------------------------------ fixtures */
$IVC = "$TAG Iv Client"; $DIRC = "$TAG Direct Client";
$db->prepare('INSERT INTO clients (name, interviews_required, notify_candidates, is_active, sort_order) VALUES (?,1,0,1,950)')->execute([$IVC]);
$IVCID = (int)$db->lastInsertId();
$db->prepare('INSERT INTO clients (name, interviews_required, notify_candidates, is_active, sort_order) VALUES (?,0,0,1,951)')->execute([$DIRC]);
$DIRCID = (int)$db->lastInsertId();
$jn = 0;
function mkJob(string $clientName, ?int $clientId): int {
    global $TAG, $jn; $jn++;
    $id = ins('INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,client_id,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (70,?,?,?,?,?,?,?,?,?,?,?,?)',
        ['Pamten', null, "$TAG Job $jn", $clientName, $clientId, $TAG . '-' . $jn, 'QA text', 'High', '30 Days', 'Full-Time', 5, 'Open']);
    ins('INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,1,70,NOW() + INTERVAL 7 DAY)', [$id]);
    return $id;
}
$cn = 0;
function mkReport(int $job): int {
    global $TAG, $cn; $cn++;
    $res = ins("INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status) VALUES (?,1,?,?,?,'Java','Resume Shortlisted','Submitted')",
        [$job, "$TAG Cand $cn", strtolower($TAG) . '.c' . $cn . '@example.test', "c$cn.pdf"]);
    $gen = ins("INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,1,5,'Medium','Mixed','{\"duration_minutes\":30,\"questions\":[]}')", [$job]);
    $rep = ins("INSERT INTO candidate_evaluation_reports (assessment_generation_id,candidate_name,candidate_answers,evaluations,total_score,max_score,job_knowledge_match,is_selected,selected_by_user_id,submitted_by_user_id) VALUES (?,?,'[]','[]',8,10,80,1,1,1)", [$gen, "$TAG Cand $cn"]);
    ins("INSERT INTO assessment_invitations (assessment_generation_id,candidate_resume_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id,evaluation_report_id) VALUES (?,?,?,?,?,'submitted',0,'link_ready',30,1,?)",
        [$gen, $res, "$TAG Cand $cn", strtolower($TAG) . '.c' . $cn . '@example.test', 'qac-' . bin2hex(random_bytes(12)), $rep]);
    return $rep;
}
function setLevel(int $rep, string $lv, string $date, string $time, string $st): void {
    global $db;
    $db->prepare('INSERT INTO candidate_interviews (report_id, level, interview_date, interview_time, status) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE interview_date=VALUES(interview_date), interview_time=VALUES(interview_time), status=VALUES(status), removed_at=NULL')->execute([$rep, $lv, $date, $time, $st]);
}
function lvStatus(int $rep, string $lv): string { return (string)q('SELECT status FROM candidate_interviews WHERE report_id=? AND level=? AND removed_at IS NULL', [$rep, $lv]); }
function d(int $days): string { return date('Y-m-d', time() + $days * 86400); }
const L1SEL = 'Selected / Proceed to Next Level';
$S = ['adm' => 'qacadm' . strtolower($TAG)];
mksess(657, $S['adm']);

$jobIv = mkJob($IVC, $IVCID);
$rep = mkReport($jobIv);               // L1 Selected, L2 Waived: no Waive/Remove button left in the cell
setLevel($rep, 'L1', d(-5), '10:00', L1SEL);
setLevel($rep, 'L2', d(-2), '11:00', 'Waived');
$lockEm = strtolower($TAG) . '.locked@example.test';
$lockUid = ins("INSERT INTO users (email, full_name, hashed_password, role, organization_name, is_active, email_verified_at, locked_until) VALUES (?,?,?,'recruiter','Pamten',1,NOW(),NOW() + INTERVAL 15 MINUTE)", [$lockEm, "$TAG Locked User", password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT)]);

// JS: for the row containing `needle`, report each element matching `sel` and whether it is fully visible inside its cell.
function visJs(string $needle, string $sel): string {
    return '(function(){var tr=[].find.call(document.querySelectorAll("table tr"),function(r){return r.textContent.indexOf(' . json_encode($needle) . ')>=0;}); if(!tr) return {found:false};'
        . 'var out=[].map.call(tr.querySelectorAll(' . json_encode($sel) . '),function(el){var td=el.closest("td"),a=el.getBoundingClientRect(),b=(el.closest(".hz-clamp-in")||td).getBoundingClientRect();'
        . 'return {text:el.textContent.replace(/\s+/g," ").trim(), clamped:!!el.closest(".hz-clamp-in"), visible:a.height>0&&a.top>=b.top-1&&a.bottom<=b.bottom+1&&a.left>=b.left-1&&a.right<=b.right+1};});'
        . 'return {found:true, items:out};})()';
}
function allVisible(array $v, int $min): bool {
    if (empty($v['found']) || count($v['items'] ?? []) < $min) return false;
    foreach ($v['items'] as $i) if ($i['clamped'] || !$i['visible']) return false;
    return true;
}

/* ============================================================ CHIP */
t('AC-CHIP-1', 'Admin Evaluation Reports: with L2 Waived (no button left), all interview chips are visible', function () use ($S, $TAG) {
    $v = steps($S['adm'], '/reports', [['viewport' => [1400, 1000]], ['js' => visJs("$TAG Cand 1", '.hz-iv-chip')]])['values'][1];
    return [allVisible($v, 2), json_encode($v)];
});
t('AC-CHIP-2', 'User Management: a locked user shows both the Locked and the Active badge', function () use ($S, $lockEm) {
    $v = steps($S['adm'], '/user-management', [['viewport' => [1400, 1000]], ['js' => visJs($lockEm, '.badge')]])['values'][1];
    $txt = array_column($v['items'] ?? [], 'text');
    return [allVisible($v, 2) && in_array('Locked', $txt, true) && in_array('Active', $txt, true), json_encode($v)];
});

/* ============================================================ CLAMP */
t('AC-CLAMP-1', 'Plain text cells are still one line; sizing text collapses whitespace; a single badge cell is still clamped', function () use ($S) {
    $js = '(function(){var t=document.createElement("table");t.innerHTML="<tr><td>alpha   \n\t  beta</td><td><span class=\"badge\">One</span></td></tr>";document.body.appendChild(t);window.hzClampCells();'
        . 'var c=t.rows[0].cells;return {sz:c[0].getAttribute("data-hz-sz"), textClamped:!!c[0].querySelector(".hz-clamp-in"), badgeClamped:!!c[1].querySelector(".hz-clamp-in")};})()';
    $v = steps($S['adm'], '/reports', [['viewport' => [1400, 1000]], ['js' => $js]])['values'][1];
    return [($v['sz'] ?? '') === 'alpha beta' && $v['textClamped'] === true && $v['badgeClamped'] === true, json_encode($v)];
});

/* ============================================================ logs */
t('AC-LOG', 'No PHP warnings, notices or fatal errors logged during the run', function () use ($LOG, $logStart) {
    clearstatcache();
    $new = is_file($LOG) ? (string)file_get_contents($LOG, false, null, $logStart) : '';
    $dir = basename((string)parse_url($GLOBALS['BASE'], PHP_URL_PATH));
    $bad = array_values(array_filter(explode("\n", $new), static fn($l) => preg_match('/PHP (Warning|Notice|Fatal|Deprecated)|Uncaught|migration failed/i', $l) && (stripos($l, '\\' . $dir . '\\') !== false || stripos($l, '/' . $dir . '/') !== false || stripos($l, 'migration failed') !== false)));
    return [!$bad, $bad ? count($bad) . ' line(s): ' . substr($bad[0], 0, 220) : 'clean'];
});

foreach ($SIDS as $sid) @unlink(SESS_DIR . '/sess_' . $sid);
foreach ($JARS as $j) @unlink($j);
$n = count($results); $p = count(array_filter($results));
echo "$n cases, $p passed, " . ($n - $p) . " failed\n";
exit($n === $p ? 0 : 1);
