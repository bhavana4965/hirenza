<?php
// Group K tests (fix5): php tests.php <BASE_URL> <DB_NAME>
// ADM-07, ADM-10, ADM-11, ADM-12, ADM-13, ADM-15, AM-21, CONC-14, CONC-15, CONC-16, AM-20.
// Creates its own tagged fixtures (K5xxxx), removes them at the end, prints "PASS|FAIL <id> <title> | <actual>" per case.
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_fixk', '/');
$DBN = $argv[2] ?? 'hz_fixk';
if (strtolower($DBN) === 'talentassessmentdb') { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$APPDIR = 'C:/xampp/htdocs/' . basename((string)parse_url($BASE, PHP_URL_PATH));
if (!is_file("$APPDIR/config.php")) { fwrite(STDERR, "app folder not found: $APPDIR\n"); exit(2); }
$db = new PDO("mysql:host=localhost;dbname={$DBN};charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
const SESS_DIR = 'C:/xampp/tmp';
const PHPCLI = 'C:/xampp/php/php.exe';
$TAG = 'K5' . substr(bin2hex(random_bytes(3)), 0, 5);
$tagl = strtolower($TAG);
$LOG = 'C:/xampp/apache/logs/error.log';
$logStart = is_file($LOG) ? filesize($LOG) : 0;
$CLISESS = __DIR__ . '/clisess_' . $tagl;   // session files of CLI runs go here (config.php starts a session), removed at the end
@mkdir($CLISESS);

/* ------------------------------------------------------------ helpers */
function ins(string $sql, array $p): int { global $db; $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(string $sql, array $p = []) { global $db; $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
$SIDS = [];
function mksess(int $uid, string $sid): void {
    global $db, $SIDS;
    $data = ['csrf' => 'k5-csrf-' . $sid, 'last_activity' => time()];
    if ($uid > 0) {
        $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
        $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']]] + $data;
        if (array_key_exists('session_version', $u)) { $data['session_version'] = (int)$u['session_version']; $data['user']['session_version'] = (int)$u['session_version']; }
    }
    $s = '';
    foreach ($data as $k => $v) $s .= $k . '|' . serialize($v);
    file_put_contents(SESS_DIR . '/sess_' . $sid, $s);
    $SIDS[] = $sid;
}
function http(string $method, string $path, array $post = [], ?string $sid = null, bool $follow = true): array {
    global $BASE;
    $ch = curl_init($BASE . $path);
    $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_TIMEOUT => 120, CURLOPT_ENCODING => ''];
    if ($sid) $o[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($post + ['_csrf' => 'k5-csrf-' . $sid]); }
    curl_setopt_array($ch, $o);
    $body = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $url = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL); curl_close($ch);
    return ['code' => $code, 'body' => $body, 'url' => $url];
}
function get(string $path, string $sid): array { return http('GET', $path, [], $sid); }
function post(string $path, array $data, string $sid, bool $follow = true): array { return http('POST', $path, $data, $sid, $follow); }
function has(string $body, string $needle): bool { return stripos($body, $needle) !== false; }
function plain(string $html): string { return html_entity_decode(strip_tags((string)preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
function yn(bool $b): string { return $b ? 'yes' : 'no'; }
/** Runs a command and returns its output; stops it after $secs seconds (headless Edge can hang now and then). */
function run_limited(string $cmd, int $secs = 60): string {
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['file', 'NUL', 'w']], $pipes);
    if (!is_resource($p)) return '';
    stream_set_blocking($pipes[1], false);
    $out = ''; $end = time() + $secs;
    while (time() < $end) { $out .= (string)stream_get_contents($pipes[1]); $st = proc_get_status($p); if (!$st['running']) break; usleep(200000); }
    $out .= (string)stream_get_contents($pipes[1]);
    $st = proc_get_status($p);
    if ($st['running']) exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' 2>NUL');
    fclose($pipes[1]); proc_close($p);
    return $out;
}
/** Run a PHP CLI script/code in the app folder with extra environment variables. Returns [exit, stdout, stderr]. */
function cli(array $args, array $env = []): array {
    global $APPDIR, $CLISESS;
    $cmd = '"' . PHPCLI . '" -d session.save_path="' . $CLISESS . '" ' . implode(' ', array_map('escapeshellarg', $args));
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $APPDIR, $env + getenv());
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    return [proc_close($p), (string)$out, (string)$err];
}
$results = [];
function t(string $id, string $title, callable $fn): void {
    global $results;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage() . ' @' . $e->getLine(); }
    $results[] = $ok;
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ' ' . $title . ' | ' . preg_replace('/\s+/', ' ', (string)$actual) . "\n";
}

/* ------------------------------------------------------------ fixtures */
$pw = password_hash('K5-unused-' . bin2hex(random_bytes(6)), PASSWORD_DEFAULT);
$KORG = "$TAG Org";
// ADM-13: a recruiter whose picture file is missing, and one whose picture exists.
$RK = ins("INSERT INTO users (email, full_name, hashed_password, role, organization_name, profile_image, is_active, email_verified_at) VALUES (?,?,?,'recruiter',?,?,1,NOW())", ["$tagl.1@example.test", "$TAG Kay Tester", $pw, $KORG, "uploads/profiles/{$tagl}_missing.png"]);
@mkdir("$APPDIR/uploads/profiles", 0775, true);
$IMGREL = "uploads/profiles/{$tagl}_ok.png";
file_put_contents("$APPDIR/$IMGREL", base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
$RK2 = ins("INSERT INTO users (email, full_name, hashed_password, role, organization_name, profile_image, is_active, email_verified_at) VALUES (?,?,?,'recruiter',?,?,1,NOW())", ["$tagl.2@example.test", "$TAG Lee Picture", $pw, $KORG, $IMGREL]);
$db->prepare('INSERT IGNORE INTO clients (name, interviews_required, notify_candidates, is_active, sort_order) VALUES (?,0,0,1,950)')->execute(["$TAG Direct"]);
$CLIENT = "$TAG Direct";
$jn = 0;
function mkJob(array $assign = [], string $timeLimit = '30 Days'): int {
    global $TAG, $jn, $CLIENT; $jn++;
    $id = ins('INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [70, 'Pamten', null, "$TAG Job $jn", $CLIENT, "$TAG-$jn", "Java SQL $TAG", 'High', $timeLimit, 'Full-Time', 9, 'Open']);
    foreach ($assign as $a) ins('INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)', [$id, $a, 70]);
    return $id;
}
$cn = 0;
function mkResume(int $job, string $status = 'Resume Shortlisted'): int {
    global $TAG, $tagl, $cn; $cn++;
    $id = ins('INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status) VALUES (?,?,?,?,?,?,?,?)',
        [$job, 1, "$TAG Cand $cn", "$tagl.c$cn@example.test", "c$cn.pdf", 'Java SQL', $status, 'Submitted']);
    ins("INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,matched_skills,skill_gaps) VALUES (?,?,80,80,'[]','[]')", [$job, $id]);
    return $id;
}
/** Selected report with a submitted invitation. Returns [reportId, resumeId, candidateName]. */
function mkReport(int $job, string $decision = 'pending', string $resumeStatus = 'Resume Shortlisted'): array {
    global $tagl;
    $res = mkResume($job, $resumeStatus);
    $gen = ins("INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,1,5,'Medium','Mixed','{\"duration_minutes\":30,\"questions\":[]}')", [$job]);
    $name = (string)q('SELECT candidate_name FROM candidate_resumes WHERE id=?', [$res]);
    $onb = $decision === 'onboarded' ? 1 : 0;
    $rep = ins("INSERT INTO candidate_evaluation_reports (assessment_generation_id,candidate_name,candidate_answers,evaluations,total_score,max_score,job_knowledge_match,is_selected,selected_by_user_id,submitted_by_user_id,onboarding_decision,is_onboarded,onboarded_at,closed_reason,closed_at,closed_prev_status) VALUES (?,?,'[]','[]',8,10,80,1,1,1,?,?,IF(?=1,NOW(),NULL),?,?,?)",
        [$gen, $name, $decision, $onb, $onb, $decision === 'rejected' ? 'K5 rejected for the test' : null, $decision === 'rejected' ? date('Y-m-d H:i:s') : null, $decision === 'rejected' ? 'Resume Shortlisted' : null]);
    ins("INSERT INTO assessment_invitations (assessment_generation_id,candidate_resume_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id,evaluation_report_id,is_onboarded) VALUES (?,?,?,?,?,'submitted',0,'link_ready',30,1,?,?)",
        [$gen, $res, $name, "$tagl.i$res@example.test", 'k5-' . bin2hex(random_bytes(12)), $rep, $onb]);
    return [$rep, $res, $name];
}
function oldAudit(string $entityType, ?int $entityId, int $daysAgo, string $action = 'k5_test_old'): int {
    global $TAG;
    return ins("INSERT INTO audit_log (actor_user_id, actor_role, action, entity_type, entity_id, details, created_at) VALUES (657,'admin',?,?,?,?,NOW() - INTERVAL $daysAgo DAY)", [$action, $entityType, $entityId, json_encode(['tag' => $TAG])]);
}
$S = ['admin' => 'k5adm' . bin2hex(random_bytes(5)), 'am' => 'k5am' . bin2hex(random_bytes(5)), 'rk' => 'k5rk' . bin2hex(random_bytes(5)), 'rk2' => 'k5rkb' . bin2hex(random_bytes(5)), 'anon' => 'k5anon' . bin2hex(random_bytes(5))];
mksess(657, $S['admin']); mksess(70, $S['am']); mksess($RK, $S['rk']); mksess($RK2, $S['rk2']); mksess(0, $S['anon']);

/* ============================================================ ADM-07 */
$J1 = mkJob([1]);
[$REJ, , $REJNAME] = mkReport($J1, 'rejected');
t('ADM-07', 'Closed Candidates caption says reopening restores the previous status; confirm names candidate and job', function () use ($S, $REJNAME, $TAG) {
    $b = get('/closed-candidates', $S['admin'])['body'];
    $cap = has($b, 'Reopening restores the status the candidate had before closing.');
    $txt = html_entity_decode($b, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $conf = (bool)preg_match('/data-hz-confirm="Reopen ' . preg_quote($REJNAME, '/') . ' for ' . preg_quote("$TAG Job 1", '/') . ' \(' . preg_quote("$TAG-1", '/') . '\)\?/', $txt);
    return [$cap && $conf && !has($b, "Reopen this candidate?"), "caption=" . yn($cap) . ", named confirm=" . yn($conf)];
});
t('ADM-07', 'Reopen still works (candidate back to pending, previous status restored)', function () use ($S, $REJ) {
    post('/closed-candidates', ['_action' => 'reopen-candidate', 'report_id' => $REJ, 'reason' => 'K5 reopen check'], $S['admin']);
    $dec = (string)q('SELECT onboarding_decision FROM candidate_evaluation_reports WHERE id=?', [$REJ]);
    return [$dec === 'pending', "decision=$dec"];
});

/* ============================================================ ADM-10 */
$AUDROW = ins("INSERT INTO audit_log (actor_user_id, actor_role, action, entity_type, entity_id, details) VALUES (657,'admin','user_role_changed','user',?,?)",
    [$RK, json_encode(['role' => 'account_manager', 'interviews_required' => 0, 'decision' => 'rejected', 'from' => 'recruiter', 'to' => 'hr', 'k5_tag' => $TAG, 'some_new_key' => 'x', 'temp_password' => 'K5SECRET'])]);
t('ADM-10', 'Audit details use readable labels and values (role, Yes/No, decision, unknown keys humanised, secrets removed)', function () use ($S, $TAG) {
    $p = plain(get('/audit-log?q=' . urlencode($TAG), $S['admin'])['body']);
    $want = ['Role: Account Manager', 'Client interviews required: No', 'Decision: Rejected', 'From: Recruiter', 'To: HR', 'Some new key: x', 'Temp password: [removed]'];
    $miss = array_values(array_filter($want, static fn($w) => !has($p, $w)));
    $raw = has($p, 'role: account_manager') || has($p, 'interviews_required') || has($p, 'K5SECRET');
    return [!$miss && !$raw, $miss ? 'missing: ' . implode('; ', $miss) : ('all labels shown, raw keys=' . yn($raw))];
});
t('ADM-10', 'CSV export uses the same readable details', function () use ($S, $TAG) {
    $b = get('/audit-log?export=csv&q=' . urlencode($TAG), $S['admin'])['body'];
    return [has($b, 'Role: Account Manager') && has($b, 'Client interviews required: No') && !has($b, 'K5SECRET'), 'csv readable=' . yn(has($b, 'Role: Account Manager'))];
});
t('ADM-10', 'Retention panel in plain words with the effective value, no setting or script names', function () use ($S) {
    $b = get('/audit-log', $S['admin'])['body'];
    $ok = (bool)preg_match('/Entries older than (\d+) days are removed automatically every day\./', plain($b), $m);
    $dev = has($b, 'AUDIT_RETENTION_DAYS') || has($b, 'purge_audit_log');
    return [$ok && !$dev, 'sentence=' . yn($ok) . ($ok ? " ({$m[1]} days)" : '') . ', developer names=' . yn($dev)];
});

/* ============================================================ CONC-16 (+ ADM-10 purge actor_role) */
$J2 = mkJob([1]);
[$EON, $RON] = mkReport($J2, 'onboarded');          // onboarded: process closed
[$EPEND, $RPEND] = mkReport($J2, 'pending');        // still in process
$aOnRep = oldAudit('evaluation_report', $EON, 800); $aOnRes = oldAudit('candidate_resume', $RON, 800);
$aPRep = oldAudit('evaluation_report', $EPEND, 800); $aPRes = oldAudit('candidate_resume', $RPEND, 800);
$purgeResp = post('/audit-log', ['_action' => 'admin-audit-purge'], $S['admin']);
t('CONC-16', "Onboarded candidate: old resume entries purged like the report entries", function () use ($aOnRep, $aOnRes) {
    $rep = (int)q('SELECT COUNT(*) FROM audit_log WHERE id=?', [$aOnRep]); $res = (int)q('SELECT COUNT(*) FROM audit_log WHERE id=?', [$aOnRes]);
    return [$rep === 0 && $res === 0, "report entry left=$rep, resume entry left=$res"];
});
t('CONC-16', 'Candidate still in process: old report and resume entries kept', function () use ($aPRep, $aPRes) {
    $rep = (int)q('SELECT COUNT(*) FROM audit_log WHERE id=?', [$aPRep]); $res = (int)q('SELECT COUNT(*) FROM audit_log WHERE id=?', [$aPRes]);
    return [$rep === 1 && $res === 1, "report entry kept=$rep, resume entry kept=$res"];
});
t('ADM-10', 'Purge entry stores the actor role; shown as "Admin (Run purge now)"', function () use ($S, $purgeResp) {
    $row = $GLOBALS['db']->query("SELECT actor_user_id, actor_role FROM audit_log WHERE action='audit_log_purged' ORDER BY id DESC LIMIT 1")->fetch() ?: [];
    $p = plain(get('/audit-log?act=audit_log_purged', $S['admin'])['body']);
    $ok = (int)($row['actor_user_id'] ?? 0) === 657 && ($row['actor_role'] ?? '') === 'admin';
    return [$ok && has($p, 'Run by: Admin (Run purge now)') && !has($p, '()') && has($purgeResp['body'], 'Audit log purge'), 'actor_role=' . ($row['actor_role'] ?? 'NULL') . ', label=' . yn(has($p, 'Run by: Admin (Run purge now)'))];
});

/* ============================================================ ADM-11 */
t('ADM-11', '/setup after setup: Login shows an info message (al--i), no red error, fields not marked invalid', function () use ($S) {
    $r = get('/setup', $S['anon']);
    $info = (bool)preg_match('#class="al al--i[^"]*"[^>]*>Setup is already complete#', $r['body']);
    $red = has($r['body'], 'class="au__errmsg"') || has($r['body'], 'class="hz-input hz-input--error"');
    return [str_contains($r['url'], '/login') && $info && !$red, 'url=' . basename($r['url']) . ', info=' . yn($info) . ', red error/fields=' . yn($red)];
});
t('ADM-11', 'A failed sign-in still shows the red error and marks the fields', function () use ($S, $tagl) {
    $r = post('/login', ['_action' => 'login', 'email' => "$tagl.nobody@example.test", 'password' => 'Wrong-pass-123'], $S['anon']);
    return [has($r['body'], 'class="au__errmsg"') && has($r['body'], 'class="hz-input hz-input--error"'), 'error box=' . yn(has($r['body'], 'class="au__errmsg"')) . ', red fields=' . yn(has($r['body'], 'class="hz-input hz-input--error"'))];
});

/* ============================================================ ADM-12 */
$orgSpell = static function (string $typed): string {
    // Expected: the most used staff spelling equal ignoring case and surrounding spaces (ties: oldest account), else the trimmed input.
    $r = $GLOBALS['db']->prepare("SELECT TRIM(organization_name) AS o, COUNT(*) AS c, MIN(id) AS m FROM users WHERE role<>'candidate' AND LOWER(TRIM(organization_name))=LOWER(?) GROUP BY BINARY TRIM(organization_name) ORDER BY c DESC, m ASC LIMIT 1");
    $r->execute([trim($typed)]);
    return (string)($r->fetchColumn() ?: trim($typed));
};
$variantsBefore = $db->query("SELECT GROUP_CONCAT(CONCAT(BINARY organization_name, '=', c) ORDER BY BINARY organization_name SEPARATOR '; ') FROM (SELECT organization_name, COUNT(*) c FROM users GROUP BY BINARY organization_name) x")->fetchColumn();
t('ADM-12', 'New user with organisation "  pamten  " is saved in the existing spelling', function () use ($S, $tagl, $orgSpell) {
    $exp = $orgSpell('pamten');
    post('/user-management', ['_action' => 'admin-user-create', 'full_name' => 'K5 Org Case', 'email' => "$tagl.3@example.test", 'organization_name' => '  pamten  ', 'role' => 'recruiter'], $S['admin']);
    $got = (string)q('SELECT organization_name FROM users WHERE email=?', ["$tagl.3@example.test"]);
    return [$got !== '' && $got === $exp, "saved='$got', expected='$exp'"];
});
t('ADM-12', 'A new organisation name is kept as typed (trimmed)', function () use ($S, $tagl, $TAG) {
    post('/user-management', ['_action' => 'admin-user-create', 'full_name' => 'K5 Org New', 'email' => "$tagl.4@example.test", 'organization_name' => "  $TAG NewCo  ", 'role' => 'recruiter'], $S['admin']);
    $got = (string)q('SELECT organization_name FROM users WHERE email=?', ["$tagl.4@example.test"]);
    return [$got === "$TAG NewCo", "saved='$got'"];
});
t('ADM-12', 'Existing organisation spellings are not rewritten', function () use ($db, $variantsBefore, $tagl, $TAG) {
    $now = $db->query("SELECT GROUP_CONCAT(CONCAT(BINARY organization_name, '=', c) ORDER BY BINARY organization_name SEPARATOR '; ') FROM (SELECT organization_name, COUNT(*) c FROM users WHERE email NOT LIKE '$tagl.%' GROUP BY BINARY organization_name) x")->fetchColumn();
    $before = implode('; ', array_filter(explode('; ', (string)$variantsBefore), static fn($v) => !str_starts_with($v, "$TAG Org=")));
    return [$now === $before, 'unchanged=' . yn($now === $before)];
});
t('ADM-12', 'Add staff user form suggests existing organisations, one spelling per name', function () use ($S) {
    $b = get('/user-management', $S['admin'])['body'];
    $list = preg_match('#<datalist id="hzOrgNames">(.*?)</datalist>#s', $b, $m) ? $m[1] : '';
    preg_match_all('#<option value="([^"]*)"#', $list, $o);
    $names = array_map(static fn($x) => html_entity_decode($x, ENT_QUOTES), $o[1]);
    $lower = array_map('strtolower', $names);
    $ok = has($b, 'list="hzOrgNames"') && count($names) > 0 && count($lower) === count(array_unique($lower));
    return [$ok, count($names) . ' suggestions: ' . implode(', ', array_slice($names, 0, 6))];
});

/* ============================================================ ADM-13 / ADM-15 */
t('ADM-13', 'Directory card: missing picture file shows the initials, not a broken image', function () use ($S, $TAG, $tagl) {
    $b = get('/recruiters-list', $S['admin'])['body'];
    $i = strpos($b, "$tagl.1@example.test");
    $card = $i === false ? '' : substr($b, max(0, $i - 1500), 1500);
    $ok = has($card, '<span class="dir-avatar">KT</span>') && !has($card, "{$tagl}_missing.png");
    return [$ok, $i === false ? 'card not found' : ('initials=' . yn(has($card, 'dir-avatar">KT<')) . ', img to missing file=' . yn(has($card, "{$tagl}_missing.png")))];
});
t('ADM-13', 'Directory card with a picture falls back to initials if it fails to load (onerror)', function () use ($S, $tagl) {
    $b = get('/recruiters-list', $S['admin'])['body'];
    $ok = (bool)preg_match('#<img src="' . preg_quote("uploads/profiles/{$tagl}_ok.png", '#') . '"[^>]*data-fb="&lt;span class=&quot;dir-avatar&quot;&gt;KP&lt;/span&gt;" onerror="this.onerror=null;this.outerHTML=this.dataset.fb"#', $b);
    return [$ok, 'img with initials fallback=' . yn($ok)];
});
t('ADM-13/15', 'Sidebar and Profile: missing picture -> same initials in both places', function () use ($S, $tagl) {
    $b = get('/profile', $S['rk'])['body'];
    $side = (bool)preg_match('#<span class="av">KT</span>#', $b);
    $prof = (bool)preg_match('#id="profileAvatarPreview"[^>]*><span>KT</span>#', $b);
    return [$side && $prof && !has($b, "{$tagl}_missing.png"), 'sidebar KT=' . yn($side) . ', profile KT=' . yn($prof)];
});
t('ADM-13', 'Sidebar picture that exists is shown with an initials fallback', function () use ($S, $tagl) {
    $b = get('/profile', $S['rk2'])['body'];
    $ok = (bool)preg_match('#<span class="av"><img src="' . preg_quote("uploads/profiles/{$tagl}_ok.png", '#') . '"[^>]*data-fb="KP" onerror=#', $b);
    return [$ok, 'sidebar img with fallback=' . yn($ok)];
});
t('ADM-15', 'Menu labels equal page titles (Evaluation Reports, Team Matrix & Performance), Admin and AM', function () use ($S) {
    $out = []; $ok = true;
    foreach (['admin' => 'admin-dashboard', 'am' => 'dashboard'] as $who => $home) {
        $b = get('/' . $home, $S[$who])['body'];
        $aside = preg_match('#<aside.*?</aside>#s', $b, $m) ? plain($m[0]) : '';
        $good = has($aside, 'Evaluation Reports') && has($aside, 'Team Matrix & Performance') && !preg_match('/Evaluation Report(?!s)/', $aside);
        $ok = $ok && $good; $out[] = "$who menu=" . yn($good);
    }
    $tm = get('/team-matrix', $S['admin'])['body'];
    $rp = get('/reports', $S['admin'])['body'];
    $titles = has($tm, '<title>Hirenza - Team Matrix &amp; Performance</title>') && has($rp, '<title>Hirenza - Evaluation Reports</title>');
    return [$ok && $titles, implode(', ', $out) . ', titles=' . yn($titles)];
});

/* ============================================================ AM-21 */
t('AM-21', 'Recruiters Directory subtitle matches who is listed (AM: no Account Managers; Admin: all three)', function () use ($S) {
    $am = plain(get('/recruiters-list', $S['am'])['body']);
    $ad = plain(get('/recruiters-list', $S['admin'])['body']);
    $amSub = preg_match('/Browse (.*?) in card or list view/', $am, $m1) ? $m1[1] : '';
    $adSub = preg_match('/Browse (.*?) in card or list view/', $ad, $m2) ? $m2[1] : '';
    $ok = $amSub !== '' && !has($amSub, 'Account Manager') && has($amSub, 'Recruiter') && has($adSub, 'Account Manager') && has($adSub, 'Recruiter');
    return [$ok, "AM: '$amSub'; Admin: '$adSub'"];
});
t('AM-21', 'Team Matrix: Avg Score column not clipped at 1440 px (table fits or scrolls inside its container)', function () use ($S, $APPDIR, $BASE) {
    $b = get('/team-matrix', $S['admin'])['body'];
    if (!has($b, 'id="teamMatrixTable"')) return [false, 'table id missing'];
    $edge = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
    if (!is_file($edge)) return [has($b, '#teamMatrixTable th{white-space:normal'), 'Edge not found; markup check only'];
    $f = 'k5_measure_' . bin2hex(random_bytes(4)) . '.html';
    file_put_contents("$APPDIR/$f", '<!doctype html><html><body style="margin:0"><iframe id="f" style="width:1440px;height:900px;border:0"></iframe><pre id="r">pending</pre><script>var f=document.getElementById("f");f.src="qa_shot.php?sid=' . $S['admin'] . '&to=team-matrix";f.onload=function(){var w=f.contentWindow;if(w.hzTabShow)w.hzTabShow("teamMatrixPanel");setTimeout(function(){var d=f.contentDocument,t=d.getElementById("teamMatrixTable"),p=t.parentElement,th=[].slice.call(t.querySelectorAll("th")).pop().getBoundingClientRect(),pr=p.getBoundingClientRect();document.getElementById("r").textContent="lastTh="+Math.round(th.right)+" wrapRight="+Math.round(pr.right)+" wrapScroll="+p.scrollWidth+" wrapClient="+p.clientWidth+" ox="+getComputedStyle(p).overflowX;},2000);};</script></body></html>');
    $prof = sys_get_temp_dir() . '/edge_k5_' . bin2hex(random_bytes(4));
    $cmd = '"' . $edge . '" --headless=new --disable-gpu --no-first-run --user-data-dir="' . $prof . '" --window-size=1480,1000 --virtual-time-budget=15000 --dump-dom "' . $BASE . '/' . $f . '" 2>NUL';
    $dom = run_limited(str_replace(' 2>NUL', '', $cmd), 60);
    @unlink("$APPDIR/$f");
    for ($i = 0; $i < 10 && is_dir($prof); $i++) { exec('rmdir /s /q ' . escapeshellarg(str_replace('/', DIRECTORY_SEPARATOR, $prof)) . ' 2>NUL'); if (is_dir($prof)) usleep(500000); } // remove the temporary Edge profile
    if (!preg_match('/lastTh=(\d+) wrapRight=(\d+) wrapScroll=(\d+) wrapClient=(\d+) ox=(\w+)/', $dom, $m)) return [false, 'no measurement'];
    // fits, or scrolls sideways inside its own box while the box stays inside the 1440 px page (as the title says)
    $fits = (int)$m[1] <= (int)$m[2] + 1 && (int)$m[3] <= (int)$m[4] + 1;
    $scrolls = in_array($m[5], ['auto', 'scroll'], true) && (int)$m[2] <= 1440;
    return [$fits || $scrolls, $m[0] . ($fits ? ' (fits)' : ($scrolls ? ' (scrolls inside its box)' : ''))];
});
t('AM-21', 'Evaluation Reports "Created" cell does not wrap', function () use ($S) {
    $b = get('/reports', $S['am'])['body'];
    $ok = (bool)preg_match('#<td style="white-space:nowrap">\d{4}-\d\d-\d\d \d\d:\d\d:\d\d</td>#', $b);
    return [$ok, 'nowrap created cell=' . yn($ok)];
});

/* ============================================================ CONC-14 */
$lastPurgeDetails = static fn(): array => json_decode((string)q("SELECT details FROM audit_log WHERE action='audit_log_purged' ORDER BY id DESC LIMIT 1"), true) ?: [];
t('CONC-14', "Invalid AUDIT_RETENTION_DAYS 'abc': STDERR warning, logged 'configured value ignored', exit 2, still purges with 730", function () use ($lastPurgeDetails) {
    [$code, $out, $err] = cli(['scripts/purge_audit_log.php'], ['AUDIT_RETENTION_DAYS' => 'abc']);
    $d = $lastPurgeDetails();
    $ok = $code === 2 && has($err, "configured value 'abc' ignored") && has((string)($d['warning'] ?? ''), "configured value 'abc' ignored") && (int)($d['retention_days'] ?? 0) === 730 && has($out, 'older than 730 days');
    return [$ok, "exit=$code, stderr=" . trim(substr($err, 0, 90)) . ", logged=" . ($d['warning'] ?? '-')];
});
t('CONC-14', 'Out-of-range or malformed values (10, 29, 0, -5, 365.5, 1e3, 3651, 99999999999999999999) all exit 2 with a warning', function () use ($lastPurgeDetails) {
    $bad = [];
    foreach (['10', '29', '0', '-5', '365.5', '1e3', '3651', '99999999999999999999'] as $v) {
        [$code, , $err] = cli(['scripts/purge_audit_log.php'], ['AUDIT_RETENTION_DAYS' => $v]);
        $d = $lastPurgeDetails();
        if ($code !== 2 || !has($err, "configured value '$v' ignored") || (int)($d['retention_days'] ?? 0) !== 730 || !has((string)($d['warning'] ?? ''), "'$v' ignored")) $bad[] = "$v(exit $code)";
    }
    return [!$bad, $bad ? 'wrong: ' . implode(', ', $bad) : 'all 8 rejected'];
});
$a4000 = oldAudit('k5_test', null, 4000); $a3000 = oldAudit('k5_test', null, 3000);
$validRun = [];
t('CONC-14', 'Valid value 3650: exit 0, no warning; a 4000-day entry removed, a 3000-day entry kept', function () use ($lastPurgeDetails, $a4000, $a3000, &$validRun) {
    $validRun = cli(['scripts/purge_audit_log.php'], ['AUDIT_RETENTION_DAYS' => '3650']);
    [$code, $out, $err] = $validRun;
    $d = $lastPurgeDetails();
    $gone = (int)q('SELECT COUNT(*) FROM audit_log WHERE id=?', [$a4000]) === 0; $kept = (int)q('SELECT COUNT(*) FROM audit_log WHERE id=?', [$a3000]) === 1;
    return [$code === 0 && trim($err) === '' && !isset($d['warning']) && (int)($d['retention_days'] ?? 0) === 3650 && $gone && $kept, "exit=$code, warning=" . yn(isset($d['warning'])) . ", 4000d removed=" . yn($gone) . ", 3000d kept=" . yn($kept)];
});
t('CONC-14', 'Not set: default 730, exit 0, no warning', function () use ($lastPurgeDetails) {
    [$code, $out, $err] = cli(['scripts/purge_audit_log.php'], ['AUDIT_RETENTION_DAYS' => '']);
    $d = $lastPurgeDetails();
    return [$code === 0 && trim($err) === '' && (int)($d['retention_days'] ?? 0) === 730 && !isset($d['warning']), "exit=$code, days=" . ($d['retention_days'] ?? '-')];
});

/* ============================================================ CONC-15 */
// No double quotes in the code: escapeshellarg() on Windows replaces them.
$tzProbe = "\$_SERVER['HTTP_HOST']='localhost'; require 'config.php'; echo date_default_timezone_get(), '|', date('Y-m-d H:i:s'), '|', db()->query('SELECT CONCAT(NOW(), CHAR(124), @@session.time_zone)')->fetchColumn();";
t('CONC-15', 'PHP and the database use the business time zone (default Asia/Kolkata, +05:30) and read the same clock', function () use ($tzProbe) {
    [$code, $out, $err] = cli(['-r', $tzProbe], ['APP_TIMEZONE' => '']);
    $p = explode('|', trim($out));
    $diff = count($p) === 4 ? abs(strtotime($p[1]) - strtotime($p[2])) : 999;
    return [$code === 0 && $p[0] === 'Asia/Kolkata' && ($p[3] ?? '') === '+05:30' && $diff <= 2, trim($out) . " diff={$diff}s" . ($err !== '' ? ' err=' . substr($err, 0, 80) : '')];
});
t('CONC-15', 'APP_TIMEZONE is honoured by PHP and the DB session (America/New_York)', function () use ($tzProbe) {
    [$code, $out] = cli(['-r', $tzProbe], ['APP_TIMEZONE' => 'America/New_York']);
    $p = explode('|', trim($out));
    $exp = (new DateTime('now', new DateTimeZone('America/New_York')))->format('P');
    $diff = count($p) === 4 ? abs(strtotime($p[1]) - strtotime($p[2])) : 999;
    return [$code === 0 && $p[0] === 'America/New_York' && ($p[3] ?? '') === $exp && $diff <= 2, trim($out) . " expected offset $exp"];
});
t('CONC-15', 'Scheduled purge: printed run time matches the logged run time', function () use (&$validRun) {
    $printed = preg_match('/^(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d) Audit log purge/m', (string)($validRun[1] ?? ''), $m) ? $m[1] : '';
    $logged = (string)q("SELECT created_at FROM audit_log WHERE action='audit_log_purged' AND details LIKE '%\"retention_days\":3650%' ORDER BY id DESC LIMIT 1");
    $diff = ($printed && $logged) ? abs(strtotime($printed) - strtotime($logged)) : 999;
    return [$diff <= 5, "printed=$printed logged=$logged diff={$diff}s"];
});

/* ============================================================ AM-20 */
$J3 = mkJob([], '30 Days');
$dueSecs = static fn(int $job, int $uid): int => (int)q('SELECT TIMESTAMPDIFF(SECOND, assigned_at, due_at) FROM jd_assignments WHERE source_material_id=? AND assigned_to_user_id=?', [$job, $uid]);
t('AM-20', 'Assign: due date = assigned time + 30 days on the same (database) clock', function () use ($S, $J3, $dueSecs) {
    post('/opportunities', ['_action' => 'assign-job', 'source_material_ids' => [$J3], 'assignee_ids' => [1]], $S['am']);
    $s = $dueSecs($J3, 1);
    return [abs($s - 30 * 86400) <= 2, "due - assigned = {$s}s (expected " . (30 * 86400) . ')'];
});
t('AM-20', 'Edit time limit (15 Days): due date recomputed from the stored assigned time', function () use ($S, $J3, $TAG, $dueSecs) {
    post('/opportunities', ['_action' => 'edit-jd-role', 'source_material_id' => $J3, 'role_or_topic' => "$TAG Job 3", 'priority' => 'High', 'time_limit' => '15 Days', 'job_type' => 'Full-Time', 'budget' => '', 'vacancies' => 9, 'job_status' => 'Open', 'extracted_text' => "Java SQL $TAG"], $S['am']);
    $s = $dueSecs($J3, 1);
    return [abs($s - 15 * 86400) <= 2, "due - assigned = {$s}s (expected " . (15 * 86400) . ')'];
});
t('AM-20', 'Extend SLA by 7 days: new due = old due + 7 days', function () use ($S, $J3) {
    $aid = (int)q('SELECT id FROM jd_assignments WHERE source_material_id=? AND assigned_to_user_id=1', [$J3]);
    $before = (string)q('SELECT due_at FROM jd_assignments WHERE id=?', [$aid]);
    post('/opportunities', ['_action' => 'extend-assignment-deadline', 'assignment_id' => $aid, 'extend_days' => 7], $S['am']);
    $after = (string)q('SELECT due_at FROM jd_assignments WHERE id=?', [$aid]);
    $d = strtotime($after) - strtotime($before);
    return [abs($d - 7 * 86400) <= 2, "before=$before after=$after"];
});
$J4 = mkJob([1]);
[$EH] = mkReport($J4); [$ER] = mkReport($J4); [$EO] = mkReport($J4);
t('AM-20', 'On Hold and Reject do not write onboarded_at; Onboard does', function () use ($S, $EH, $ER, $EO) {
    foreach ([[$EH, 'hold'], [$ER, 'reject'], [$EO, 'onboard']] as [$rep, $dec]) {
        post('/reports', ['_action' => 'am-onboarding-decision', 'report_id' => $rep, 'decision' => $dec, 'onboarding_notes' => 'K5 decision reason', 'return_to' => 'reports'], $S['am']);
    }
    $row = static fn(int $id): array => $GLOBALS['db']->query('SELECT onboarding_decision d, onboarded_at a FROM candidate_evaluation_reports WHERE id=' . $id)->fetch();
    [$h, $r, $o] = [$row($EH), $row($ER), $row($EO)];
    $ok = $h['d'] === 'on_hold' && $h['a'] === null && $r['d'] === 'rejected' && $r['a'] === null && $o['d'] === 'onboarded' && $o['a'] !== null;
    return [$ok, "hold: {$h['d']}/" . ($h['a'] ?? 'NULL') . "; reject: {$r['d']}/" . ($r['a'] ?? 'NULL') . "; onboard: {$o['d']}/" . ($o['a'] ?? 'NULL')];
});

/* ============================================================ logs */
t('LOG', 'No PHP warnings, notices or fatal errors for this app during the run', function () use ($LOG, $logStart) {
    clearstatcache();
    $new = is_file($LOG) ? (string)file_get_contents($LOG, false, null, $logStart) : '';
    $dir = basename((string)parse_url($GLOBALS['BASE'], PHP_URL_PATH));
    $bad = array_values(array_filter(explode("\n", $new), static fn($l) => preg_match('/PHP (Warning|Notice|Fatal|Deprecated)|Uncaught/i', $l) && stripos($l, $dir) !== false));
    return [!$bad, $bad ? count($bad) . ' line(s): ' . substr($bad[0], 0, 220) : 'clean'];
});

/* ------------------------------------------------------------ cleanup */
$jobs = array_map('intval', $db->query("SELECT id FROM jd_uploads WHERE job_ref_code LIKE " . $db->quote("$TAG-%"))->fetchAll(PDO::FETCH_COLUMN));
$users = array_map('intval', $db->query("SELECT id FROM users WHERE email LIKE " . $db->quote("$tagl.%"))->fetchAll(PDO::FETCH_COLUMN));
$clean = [];
if ($jobs) {
    $jl = implode(',', $jobs);
    $gens = implode(',', array_map('intval', $db->query("SELECT id FROM assessment_generations WHERE source_material_id IN ($jl)")->fetchAll(PDO::FETCH_COLUMN))) ?: '0';
    $reps = implode(',', array_map('intval', $db->query("SELECT id FROM candidate_evaluation_reports WHERE assessment_generation_id IN ($gens)")->fetchAll(PDO::FETCH_COLUMN))) ?: '0';
    $ress = implode(',', array_map('intval', $db->query("SELECT id FROM candidate_resumes WHERE source_material_id IN ($jl)")->fetchAll(PDO::FETCH_COLUMN))) ?: '0';
    $clean = ["DELETE FROM recruiter_notifications WHERE report_id IN ($reps)", "DELETE FROM assessment_invitations WHERE assessment_generation_id IN ($gens)", "DELETE FROM candidate_evaluation_reports WHERE id IN ($reps)",
        "DELETE FROM assessment_generations WHERE id IN ($gens)", "DELETE FROM job_match_results WHERE candidate_resume_id IN ($ress)", "DELETE FROM candidate_resumes WHERE id IN ($ress)",
        "DELETE FROM recruiter_notifications WHERE job_title LIKE " . $db->quote("$TAG Job %"), "DELETE FROM jd_assignments WHERE source_material_id IN ($jl)", "DELETE FROM jd_uploads WHERE id IN ($jl)",
        "DELETE FROM audit_log WHERE (entity_type='evaluation_report' AND entity_id IN ($reps)) OR (entity_type='candidate_resume' AND entity_id IN ($ress)) OR (entity_type='jd_upload' AND entity_id IN ($jl))"];
}
$clean[] = "DELETE FROM audit_log WHERE details LIKE " . $db->quote("%$TAG%");
if ($users) $clean[] = 'DELETE FROM users WHERE id IN (' . implode(',', $users) . ')';
$clean[] = 'DELETE FROM clients WHERE name=' . $db->quote($CLIENT);
foreach ($clean as $sql) { try { $db->exec($sql); } catch (Throwable $e) { /* best effort: rows referenced by another group's data stay */ } }
@unlink("$APPDIR/$IMGREL");
foreach ($SIDS as $sid) @unlink(SESS_DIR . '/sess_' . $sid);
foreach (glob("$CLISESS/*") ?: [] as $f) @unlink($f);
@rmdir($CLISESS);

$n = count($results); $p = count(array_filter($results));
echo "$n cases, $p passed, " . ($n - $p) . " failed\n";
exit($n === $p ? 0 : 1);
