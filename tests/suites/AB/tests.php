<?php
// Group AB tests (fix20): php tests.php <BASE_URL> <DB_NAME>
//   AB-MIG   The inactive leftover "P1" job priority is removed (no job used it); the other priorities stay
//   AB-WV    Admin-only "Waived" interview status with a required reason (audited); a waived level counts as cleared
//            (a waived L3 counts as no L3); the Account Manager form keeps it; only the latest level with a result
//   AB-A1    Client settings and the Clients page read the client record by jd_uploads.client_id
//   AB-ORG   Organization names are checked when an account is created (form and scripts/create_admin.php)
//   AB-LOCK  One email (and one audit entry) per account lock, not one per refused attempt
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
$TAG = 'QAB' . bin2hex(random_bytes(3));

function ins(string $sql, array $p): int { global $db; $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(string $sql, array $p = []) { global $db; $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
function qa(string $sql, array $p = []): array { global $db; $st = $db->prepare($sql); $st->execute($p); return $st->fetchAll(); }
$SIDS = [];
function mksess(int $uid, string $sid): void {
    global $db, $SIDS;
    $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
    $s = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image'] ?? null], 'csrf' => 'qab-csrf-' . $sid, 'last_activity' => time()];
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
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($post + ($sid ? ['_csrf' => 'qab-csrf-' . $sid] : [])); }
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
    $jar = tempnam(sys_get_temp_dir(), 'qab'); $JARS[] = $jar;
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
    $f = tempnam(sys_get_temp_dir(), 'qabsteps');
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
        [$gen, $res, "$TAG Cand $cn", strtolower($TAG) . '.c' . $cn . '@example.test', 'qab-' . bin2hex(random_bytes(12)), $rep]);
    return $rep;
}
function setLevel(int $rep, string $lv, string $date, string $time, string $st): void {
    global $db;
    $db->prepare('INSERT INTO candidate_interviews (report_id, level, interview_date, interview_time, status) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE interview_date=VALUES(interview_date), interview_time=VALUES(interview_time), status=VALUES(status), removed_at=NULL')->execute([$rep, $lv, $date, $time, $st]);
}
function lvStatus(int $rep, string $lv): string { return (string)q('SELECT status FROM candidate_interviews WHERE report_id=? AND level=? AND removed_at IS NULL', [$rep, $lv]); }
function d(int $days): string { return date('Y-m-d', time() + $days * 86400); }
const L1SEL = 'Selected / Proceed to Next Level';
$S = ['adm' => 'qabadm' . strtolower($TAG), 'am' => 'qabam' . strtolower($TAG)];
mksess(657, $S['adm']); mksess(70, $S['am']);

$jobIv = mkJob($IVC, $IVCID);
$repA = mkReport($jobIv);              // L1 Selected, L2 On Hold -> waive L2
setLevel($repA, 'L1', d(-5), '10:00', L1SEL);
setLevel($repA, 'L2', d(-2), '11:00', 'On Hold');
$repB = mkReport($jobIv);              // L1 Scheduled -> not waivable (use Remove)
setLevel($repB, 'L1', d(5), '10:00', 'Scheduled');

/* ============================================================ MIG */
t('AB-MIG-1', 'Leftover inactive "P1" priority removed; the 4 active priorities stay; migration recorded', function () {
    $p1 = (int)q("SELECT COUNT(*) FROM jd_parameters_data WHERE category='priority' AND value='P1'");
    $act = (int)q("SELECT COUNT(*) FROM jd_parameters_data WHERE category='priority' AND is_active=1");
    $mig = (int)q("SELECT COUNT(*) FROM schema_migrations WHERE version='2026_12_p1_cleanup_v1'");
    return [$p1 === 0 && $act >= 4 && $mig === 1, "P1 rows=$p1; active priorities=$act; migration=" . $mig];
});

/* ============================================================ WV */
t('AB-WV-1', 'Admin reports show "Waive L2" for a level with a result, and no Waive button for a Scheduled level', function () use ($S, $repA, $repB) {
    $b = get('/reports', $S['adm'])['body'];
    $a = (bool)preg_match('/openWaiveLevel\(' . $repA . ', &quot;L2&quot;/', $b);
    $bb = (bool)preg_match('/openWaiveLevel\(' . $repB . ',/', $b);
    $modal = str_contains($b, 'id="waiveLevelModal"');
    return [$a && !$bb && $modal, 'waive L2 on report A=' . ($a ? 'yes' : 'no') . '; waive on Scheduled report B=' . ($bb ? 'yes' : 'no') . '; modal=' . ($modal ? 'yes' : 'no')];
});
t('AB-WV-2', 'A reason shorter than 5 characters is refused; nothing changes', function () use ($S, $repA) {
    post('/reports', ['_action' => 'admin-waive-interview-level', 'report_id' => $repA, 'level' => 'L2', 'reason' => 'no'], $S['adm']);
    $fl = sessFlash($S['adm']);
    get('/reports', $S['adm']);
    return [lvStatus($repA, 'L2') === 'On Hold' && str_contains($fl, 'at least 5 characters'), 'L2=' . lvStatus($repA, 'L2') . "; flash=$fl"];
});
t('AB-WV-3', 'An Account Manager cannot waive (Admin only)', function () use ($S, $repA) {
    post('/reports', ['_action' => 'admin-waive-interview-level', 'report_id' => $repA, 'level' => 'L2', 'reason' => 'AM trying to waive'], $S['am']);
    return [lvStatus($repA, 'L2') === 'On Hold', 'L2=' . lvStatus($repA, 'L2')];
});
t('AB-WV-4', 'Only the latest level can be waived; a Scheduled level is refused with "use Remove"', function () use ($S, $repA, $repB) {
    post('/reports', ['_action' => 'admin-waive-interview-level', 'report_id' => $repA, 'level' => 'L1', 'reason' => 'Waive the first level'], $S['adm']);
    $f1 = sessFlash($S['adm']); get('/reports', $S['adm']);
    post('/reports', ['_action' => 'admin-waive-interview-level', 'report_id' => $repB, 'level' => 'L1', 'reason' => 'Waive a scheduled level'], $S['adm']);
    $f2 = sessFlash($S['adm']); get('/reports', $S['adm']);
    $ok = lvStatus($repA, 'L1') === L1SEL && lvStatus($repB, 'L1') === 'Scheduled' && str_contains($f1, 'Only L2') && str_contains($f2, 'Use Remove L1');
    return [$ok, "not latest: $f1 | scheduled: $f2"];
});
t('AB-WV-5', 'Waive L2 with a reason: status Waived, audit has level, previous status and reason, version bumped, team notified', function () use ($S, $repA) {
    $v0 = (int)q('SELECT row_version FROM candidate_evaluation_reports WHERE id=?', [$repA]);
    post('/reports', ['_action' => 'admin-waive-interview-level', 'report_id' => $repA, 'level' => 'L2', 'reason' => 'Client dropped the second round'], $S['adm']);
    $fl = sessFlash($S['adm']); get('/reports', $S['adm']);
    $aud = qa("SELECT details FROM audit_log WHERE action='interview_level_waived' AND entity_id=?", [$repA]);
    $d = $aud ? json_decode((string)$aud[0]['details'], true) : [];
    $v1 = (int)q('SELECT row_version FROM candidate_evaluation_reports WHERE id=?', [$repA]);
    $ntf = (int)q("SELECT COUNT(*) FROM recruiter_notifications WHERE type='interview_level_waived' AND message LIKE ?", ['%Client dropped the second round%']);
    $ok = lvStatus($repA, 'L2') === 'Waived' && count($aud) === 1 && ($d['level'] ?? '') === 'L2' && ($d['from'] ?? '') === 'On Hold' && ($d['reason'] ?? '') === 'Client dropped the second round' && $v1 === $v0 + 1 && $ntf >= 1;
    return [$ok, 'L2=' . lvStatus($repA, 'L2') . '; audits=' . count($aud) . '; details=' . json_encode($d) . "; version $v0->$v1; notifications=$ntf; flash=$fl"];
});
t('AB-WV-6', 'The waived level shows a purple "Waived" chip and can no longer be waived or removed', function () use ($S, $repA) {
    $b = get('/reports', $S['adm'])['body'];
    $chip = (bool)preg_match('/<span class="hz-iv-chip" style="background:#f3f0ff[^"]*"[^>]*><b>L2<\/b> Waived/', $b);
    $btn = (bool)preg_match('/open(Waive|Remove)Level\(' . $repA . ',/', $b);
    return [$chip && !$btn, 'chip=' . ($chip ? 'yes' : 'no') . '; waive/remove button still shown=' . ($btn ? 'yes' : 'no')];
});
t('AB-WV-7', 'Interview form: waived L2 is read-only and shown as "Waived"; L3 is open', function () use ($S, $repA) {
    $js = '(function(){openInterviewModal(' . $repA . '); var st=[].map.call(document.querySelectorAll("#ivSteps small"),function(e){return e.textContent;}); return {l2:document.getElementById("ivLevelL2").disabled, l3:document.getElementById("ivLevelL3").disabled, steps:st, hint:document.getElementById("ivOnbHint").textContent};})()';
    $v = steps($S['adm'], '/reports', [['viewport' => [1400, 1000]], ['js' => $js]])['values'][1];
    $ok = $v['l2'] === true && $v['l3'] === false && ($v['steps'][1] ?? '') === 'Waived';
    return [$ok, 'L2 disabled=' . json_encode($v['l2']) . '; L3 disabled=' . json_encode($v['l3']) . '; steps=' . implode(', ', $v['steps']) . '; hint=' . $v['hint']];
});
t('AB-WV-8', 'Account Manager save keeps L2 Waived and can add L3 after it', function () use ($S, $repA) {
    $ver = (int)q('SELECT row_version FROM candidate_evaluation_reports WHERE id=?', [$repA]);
    $p = ['_action' => 'save-interview-schedule', 'return_to' => 'reports', 'report_id' => $repA, 'row_version' => $ver,
        'iv[L1][date]' => d(-5), 'iv[L1][time]' => '10:00', 'iv[L1][status]' => L1SEL, 'iv[L1][mode]' => '', 'iv[L1][details]' => '',
        'iv[L2][date]' => d(3), 'iv[L2][time]' => '09:00', 'iv[L2][status]' => 'Scheduled', 'iv[L2][mode]' => '', 'iv[L2][details]' => '',
        'iv[L3][date]' => d(6), 'iv[L3][time]' => '15:00', 'iv[L3][status]' => 'Scheduled', 'iv[L3][mode]' => '', 'iv[L3][details]' => ''];
    post('/reports', $p, $S['am']);
    $fl = sessFlash($S['am']); get('/reports', $S['am']);
    return [lvStatus($repA, 'L2') === 'Waived' && lvStatus($repA, 'L3') === 'Scheduled', 'L2=' . lvStatus($repA, 'L2') . '; L3=' . lvStatus($repA, 'L3') . "; flash=$fl"];
});
t('AB-WV-9', 'A waived L3 counts as no L3: onboarding allowed without an offer outcome', function () use ($S, $repA) {
    setLevel($repA, 'L3', d(-1), '15:00', 'Rejected'); // result recorded by mistake (candidate not closed in this fixture)
    $blocked = post('/reports', ['_action' => 'am-onboarding-decision', 'report_id' => $repA, 'decision' => 'onboard', 'return_to' => 'reports'], $S['am']);
    $f0 = sessFlash($S['am']); get('/reports', $S['am']);
    $on0 = (int)q('SELECT is_onboarded FROM candidate_evaluation_reports WHERE id=?', [$repA]);
    post('/reports', ['_action' => 'admin-waive-interview-level', 'report_id' => $repA, 'level' => 'L3', 'reason' => 'L3 result entered for the wrong candidate'], $S['adm']);
    get('/reports', $S['adm']);
    post('/reports', ['_action' => 'am-onboarding-decision', 'report_id' => $repA, 'decision' => 'onboard', 'return_to' => 'reports'], $S['am']);
    $f1 = sessFlash($S['am']); get('/reports', $S['am']);
    $on1 = (int)q('SELECT is_onboarded FROM candidate_evaluation_reports WHERE id=?', [$repA]);
    return [$on0 === 0 && lvStatus($repA, 'L3') === 'Waived' && $on1 === 1, "before waive: onboarded=$on0 ($f0); L3=" . lvStatus($repA, 'L3') . "; after: onboarded=$on1 ($f1)"];
});

/* ============================================================ A1 */
t('AB-A1-1', 'Interview requirement is read by client_id: a job linked to a no-interview client is refused interviews even if its name text differs', function () use ($S, $DIRCID, $TAG) {
    $job = mkJob("$TAG Name Only", $DIRCID); // name not in the client list; by name it would default to "interviews required"
    $rep = mkReport($job);
    $p = ['_action' => 'save-interview-schedule', 'return_to' => 'reports', 'report_id' => $rep, 'row_version' => 0,
        'iv[L1][date]' => d(4), 'iv[L1][time]' => '10:00', 'iv[L1][status]' => 'Scheduled', 'iv[L1][mode]' => '', 'iv[L1][details]' => ''];
    $r = post('/reports', $p, $S['am']);
    $fl = sessFlash($S['am']) ?: plain($r['body']); get('/reports', $S['am']);
    $fl = preg_match('/[^.]*does not require client interviews[^.]*./', $fl, $mm) ? $mm[0] : substr(trim($fl), 0, 160);
    $n = (int)q('SELECT COUNT(*) FROM candidate_interviews WHERE report_id=?', [$rep]);
    return [$n === 0 && str_contains($fl, 'does not require client interviews'), "interview rows=$n; flash=$fl"];
});
t('AB-A1-2', 'Clients page counts linked jobs by client_id (a renamed job still counts) and unlinked jobs by name', function () use ($S, $DIRC, $DIRCID) {
    mkJob($DIRC, null); // not linked yet: counted by name
    $b = get('/client-master', $S['adm'])['body'];
    $row = preg_match('/<tr[^>]*>(?:(?!<\/tr>).)*' . preg_quote(htmlspecialchars($DIRC), '/') . '(?:(?!<\/tr>).)*<\/tr>/s', $b, $m) ? $m[0] : '';
    $open = str_contains($row, '2 open jobs use this client');
    $cnt = (bool)preg_match('/<td>2<\/td>/', $row);
    return [$open && $cnt, 'row found=' . ($row !== '' ? 'yes' : 'no') . '; "2 open jobs" text=' . ($open ? 'yes' : 'no') . '; jobs cell 2=' . ($cnt ? 'yes' : 'no')];
});

/* ============================================================ ORG */
t('AB-ORG-1', 'Account form: an organization name with < > is refused; extra spaces are collapsed', function () use ($S, $TAG) {
    $tl = strtolower($TAG);
    post('/user-management', ['_action' => 'admin-user-create', 'full_name' => 'QAB Org Bad', 'email' => "$tl.ob@example.test", 'organization_name' => 'Bad<b>Org', 'role' => 'recruiter'], $S['adm']);
    $fl = sessFlash($S['adm']); get('/user-management', $S['adm']);
    $bad = (int)q('SELECT COUNT(*) FROM users WHERE email=?', ["$tl.ob@example.test"]);
    post('/user-management', ['_action' => 'admin-user-create', 'full_name' => 'QAB Org Good', 'email' => "$tl.og@example.test", 'organization_name' => "  $TAG   New  Co  ", 'role' => 'recruiter'], $S['adm']);
    get('/user-management', $S['adm']);
    $org = (string)q('SELECT organization_name FROM users WHERE email=?', ["$tl.og@example.test"]);
    return [$bad === 0 && str_contains($fl, 'organization name') && $org === "$TAG New Co", "bad created=$bad ($fl); good stored as '" . $org . "'"];
});
t('AB-ORG-2', 'scripts/create_admin.php refuses a bad organization name before touching the database', function () use ($APPDIR, $TAG) {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($APPDIR . '/scripts/create_admin.php') . ' ' . escapeshellarg(strtolower($TAG) . '.ca@example.test') . ' "QAB Script Admin" "Org<script>" 2>&1';
    exec($cmd, $out, $code);
    $made = (int)q('SELECT COUNT(*) FROM users WHERE email=?', [strtolower($TAG) . '.ca@example.test']);
    return [$code === 1 && $made === 0 && str_contains(implode(' ', $out), 'organization name'), "exit=$code; created=$made; " . substr(implode(' ', $out), 0, 140)];
});

/* ============================================================ LOCK */
t('AB-LOCK-1', 'Five wrong passwords lock the account with one audit entry carrying the email result; further attempts add none', function () use ($TAG) {
    $em = strtolower($TAG) . '.lock@example.test';
    $pw = 'Qab-' . bin2hex(random_bytes(8)) . '!A1';
    $uid = ins("INSERT INTO users (email, full_name, hashed_password, role, organization_name, is_active, email_verified_at) VALUES (?,?,?,'recruiter','Pamten',1,NOW())", [$em, "$TAG Lock User", password_hash($pw, PASSWORD_DEFAULT)]);
    for ($i = 0; $i < 5; $i++) signin($em, 'wrong-' . $i);
    $a5 = qa("SELECT details FROM audit_log WHERE action='login_locked' AND entity_id=?", [$uid]);
    signin($em, 'wrong-6'); signin($em, $pw);
    $a7 = (int)q("SELECT COUNT(*) FROM audit_log WHERE action='login_locked' AND entity_id=?", [$uid]);
    $d = $a5 ? json_decode((string)$a5[0]['details'], true) : [];
    $locked = q('SELECT locked_until > NOW() FROM users WHERE id=?', [$uid]);
    return [count($a5) === 1 && $a7 === 1 && isset($d['email']) && (int)$locked === 1, 'audits after 5=' . count($a5) . "; after 7=$a7; email=" . ($d['email'] ?? 'missing') . '; locked=' . $locked];
});

/* ============================================================ logs */
t('AB-LOG', 'No PHP warnings, notices or fatal errors logged during the run', function () use ($LOG, $logStart) {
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
