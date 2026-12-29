<?php
// Group Q tests (fix7): php tests.php <BASE_URL> <DB_NAME>
// Five app issues found while writing the December 2026 handover documents:
//   Q-INI  initials ignore brackets and punctuation ("A(" before)
//   Q-PIC  profile picture shows and checks one limit, 5 MB (the page also said "Maximum file size: 40 MB")
//   Q-ASM  assessment summary mentions links already sent for the job (said only "not created yet")
//   Q-UNA  Unassign asks for confirmation (removed the person at once)
//   Q-CNF  confirmations use the app's own window, not the browser's confirm box (Reopen, Deactivate, ...)
// Creates its own tagged fixtures (Q7xxxx), removes them at the end, prints "PASS|FAIL <id> <title> | <actual>" per case.
// The browser cases need Microsoft Edge and Node 22+ (browser.js drives headless Edge).
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_qa', '/');
$DBN = $argv[2] ?? 'hz_qa';
if (strtolower($DBN) === 'talentassessmentdb') { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$APPDIR = 'C:/xampp/htdocs/' . basename((string)parse_url($BASE, PHP_URL_PATH));
if (!is_file("$APPDIR/config.php")) { fwrite(STDERR, "app folder not found: $APPDIR\n"); exit(2); }
$db = new PDO("mysql:host=localhost;dbname={$DBN};charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
const SESS_DIR = 'C:/xampp/tmp';
$TAG = 'Q7' . substr(bin2hex(random_bytes(3)), 0, 5);
$tagl = strtolower($TAG);
$LOG = 'C:/xampp/apache/logs/error.log';
$logStart = is_file($LOG) ? filesize($LOG) : 0;

/* ------------------------------------------------------------ helpers */
function ins(string $sql, array $p): int { global $db; $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(string $sql, array $p = []) { global $db; $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
$SIDS = [];
function mksess(int $uid, string $sid, array $extra = []): void {
    global $db, $SIDS;
    $data = ['csrf' => 'q7-csrf-' . $sid, 'last_activity' => time()];
    if ($uid > 0) {
        $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
        $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']]] + $data;
        if (array_key_exists('session_version', $u)) { $data['session_version'] = (int)$u['session_version']; $data['user']['session_version'] = (int)$u['session_version']; }
    }
    $data = $extra + $data;
    $s = '';
    foreach ($data as $k => $v) $s .= $k . '|' . serialize($v);
    file_put_contents(SESS_DIR . '/sess_' . $sid, $s);
    $SIDS[] = $sid;
}
function http(string $method, string $path, $post = [], ?string $sid = null): array {
    global $BASE;
    $ch = curl_init($BASE . $path);
    $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 120, CURLOPT_ENCODING => ''];
    if ($sid) $o[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = is_array($post) ? $post + ['_csrf' => 'q7-csrf-' . $sid] : $post; }
    curl_setopt_array($ch, $o);
    $body = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ['code' => $code, 'body' => $body];
}
function get(string $path, string $sid): array { return http('GET', $path, [], $sid); }
function has(string $body, string $needle): bool { return stripos($body, $needle) !== false; }
function plain(string $html): string { return html_entity_decode(strip_tags((string)preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
function yn(bool $b): string { return $b ? 'yes' : 'no'; }
/** Runs browser.js; returns its JSON as an array (['error' => ...] when it failed). */
function browser(string $scenario, string $sid, string ...$args): array {
    global $BASE;
    $cmd = 'node ' . escapeshellarg(__DIR__ . '/browser.js') . ' ' . escapeshellarg($scenario) . ' ' . escapeshellarg($BASE) . ' ' . escapeshellarg($sid) . ' ' . implode(' ', array_map('escapeshellarg', $args));
    $out = (string)shell_exec($cmd . ' 2>&1');
    $line = trim((string)strrchr("\n" . trim($out), "\n"));
    $j = json_decode($line, true);
    return is_array($j) ? $j : ['error' => 'no JSON: ' . substr($out, 0, 200)];
}
$results = [];
function t(string $id, string $title, callable $fn): void {
    global $results;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage() . ' @' . $e->getLine(); }
    $results[] = $ok;
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ' ' . $title . ' | ' . preg_replace('/\s+/', ' ', (string)$actual) . "\n";
}
/** A confirmation run passed: our window opened with the text, no browser dialog, Cancel did nothing, Confirm submitted. */
function confirm_ok(array $r, string $text, string $okLabel): array {
    $f = $r['first'] ?? [];
    $ok = empty($r['error']) && !empty($r['pressed']) && !empty($f['open']) && str_contains((string)($f['msg'] ?? ''), $text) && ($f['ok'] ?? '') === $okLabel
        && (int)($r['nativeDialogs'] ?? 1) === 0 && empty($r['afterCancel']['open']) && empty($r['loadedOnCancel']) && !empty($r['submittedOnConfirm']);
    return [$ok, ($r['error'] ?? '') . ' window=' . yn(!empty($f['open'])) . ', text="' . substr((string)($f['msg'] ?? ''), 0, 90) . '", ok="' . ($f['ok'] ?? '') . '", browser dialogs=' . ($r['nativeDialogs'] ?? '?')
        . ', cancel kept page=' . yn(empty($r['loadedOnCancel']) && empty($r['afterCancel']['open'])) . ', confirm submitted=' . yn(!empty($r['submittedOnConfirm']))];
}

/* ------------------------------------------------------------ fixtures */
$pw = password_hash('Q7-unused-' . bin2hex(random_bytes(6)), PASSWORD_DEFAULT);
$ORG = 'Pamten';
$mkUser = static function (string $n, string $name, string $role) use ($pw, $tagl, $ORG): int {
    return ins("INSERT INTO users (email, full_name, hashed_password, role, organization_name, is_active, email_verified_at) VALUES (?,?,?,?,?,1,NOW())", ["$tagl.$n@example.test", $name, $pw, $role, $ORG]);
};
$RBR = $mkUser('br', 'Zed (QA) Tester', 'recruiter');      // name with brackets
$RA = $mkUser('ra', "$TAG Rec Una", 'recruiter');          // to be unassigned
$RD = $mkUser('rd', "$TAG Deact User", 'recruiter');       // to be deactivated
$CLIENT = "$TAG Direct";
$db->prepare('INSERT IGNORE INTO clients (name, interviews_required, notify_candidates, is_active, sort_order) VALUES (?,0,0,1,950)')->execute([$CLIENT]);
$jn = 0;
function mkJob(array $assign = []): int {
    global $TAG, $jn, $CLIENT; $jn++;
    $id = ins('INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [70, 'Pamten', null, "$TAG Job $jn", $CLIENT, "$TAG-$jn", "Java SQL $TAG", 'High', '30 Days', 'Full-Time', 3, 'Open']);
    foreach ($assign as $a) ins('INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)', [$id, $a, 70]);
    return $id;
}
$S = ['admin' => 'q7adm' . bin2hex(random_bytes(5)), 'br' => 'q7br' . bin2hex(random_bytes(5)), 'ra' => 'q7ra' . bin2hex(random_bytes(5))];
mksess(657, $S['admin']); mksess($RBR, $S['br']);

/* ============================================================ initials */
t('Q-INI-1', 'user_initials() skips brackets and punctuation', function () use ($APPDIR) {
    if (!preg_match('/function user_initials\(string \$name\): string \{.*?\n\}\n/s', (string)file_get_contents("$APPDIR/index.php"), $m)) return [false, 'function not found'];
    if (!function_exists('user_initials')) eval(str_replace('function user_initials', 'function user_initials', $m[0]));
    $cases = ['Zed (QA) Tester' => 'ZT', 'Ana (QA)' => 'AQ', '(Test) User' => 'TU', 'Kay Tester' => 'KT', 'madonna' => 'M', 'José Núñez' => 'JN', '() -' => 'U', "O'Neil Smith" => 'OS', '[HR] Lead, Team' => 'HT'];
    $bad = [];
    foreach ($cases as $in => $want) { $got = user_initials($in); if ($got !== $want) $bad[] = "$in => $got (want $want)"; }
    return [!$bad, $bad ? implode('; ', $bad) : count($cases) . ' names ok'];
});
t('Q-INI-2', 'Sidebar avatar of "Zed (QA) Tester" shows ZT', function () use ($S) {
    $b = get('/dashboard', $S['br'])['body'];
    return [(has($b, '<span class="av">ZT</span>') || has($b, 'class="profile-avatar">ZT<')) && !has($b, '>Z(<'), 'ZT=' . yn(has($b, '>ZT<')) . ', Z(=' . yn(has($b, '>Z(<'))];
});

/* ============================================================ profile picture limit */
t('Q-PIC-1', 'Profile page: picture input carries the 5 MB limit and the hint says max 5 MB', function () use ($S) {
    $b = get('/profile', $S['br'])['body'];
    return [has($b, 'name="profile_image" accept=".jpg,.jpeg,.png,.gif,.webp" data-max-mb="5"') && has($b, 'max 5 MB'), 'data-max-mb=' . yn(has($b, 'data-max-mb="5"')) . ', hint=' . yn(has($b, 'max 5 MB'))];
});
t('Q-PIC-2', 'In the browser: no "40 MB" note on the picture, and a 6 MB picture is refused with "maximum 5 MB"', function () use ($S) {
    $r = browser('profile-size', $S['br']);
    $notes = implode(' | ', (array)($r['notes'] ?? []));
    // fix9: the message shows in the app's window (OK only), not the browser's alert
    $ok = empty($r['error']) && !str_contains($notes, '40 MB') && str_contains((string)($r['message'] ?? ''), 'maximum 5 MB') && !empty($r['fileCleared'])
        && ($r['window']['ok'] ?? '') === 'OK' && empty($r['window']['cancelShown']) && (int)($r['nativeDialogs'] ?? 1) === 0;
    return [$ok, ($r['error'] ?? '') . " notes=[$notes], message=\"" . ($r['message'] ?? '') . '", app window=' . yn(!empty($r['window'])) . ', browser dialogs=' . ($r['nativeDialogs'] ?? '?') . ', cleared=' . yn(!empty($r['fileCleared']))];
});
t('Q-PIC-3', 'Server refuses a 6 MB picture with the 5 MB message', function () use ($S, $tagl) {
    $f = sys_get_temp_dir() . "/$tagl-big.png";
    file_put_contents($f, "\x89PNG\r\n\x1a\n" . str_repeat("\0", 6 * 1024 * 1024));
    $r = http('POST', '/', ['_action' => 'profile', 'full_name' => 'Zed (QA) Tester', 'profile_image' => new CURLFile($f, 'image/png', 'big.png')], $S['br']);
    @unlink($f);
    $p = plain($r['body']);
    return [str_contains($p, 'no larger than 5 MB') && !str_contains($p, 'maximum 40 MB'), 'code=' . $r['code'] . ', 5MB msg=' . yn(str_contains($p, 'no larger than 5 MB'))];
});

/* ============================================================ assessment summary */
$JA = mkJob([$RBR]);                     // links were sent earlier
$gen = ins("INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,1,5,'Medium','Mixed','{\"duration_minutes\":30,\"questions\":[]}')", [$JA]);
foreach ([1, 2] as $i) ins("INSERT INTO assessment_invitations (assessment_generation_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id) VALUES (?,?,?,?,'pending',0,'link_ready',30,?)",
    [$gen, "$TAG Cand $i", "$tagl.i$i@example.test", 'q7-' . bin2hex(random_bytes(12)), $RBR]);
$JB = mkJob([$RBR]);                     // nothing sent yet
t('Q-ASM-1', 'Assessment summary for a job with links sent earlier says so (not just "not created yet")', function () use ($S, $RBR, $JA) {
    mksess($RBR, $S['br'], ['source_id' => $JA, 'assessment_id' => 0, 'assessment_ready_id' => 0]);
    $p = plain(get('/assessment', $S['br'])['body']);
    mksess($RBR, $S['br']);
    $want = 'Links from an earlier assessment for this job were sent to 2 candidate(s).';
    return [str_contains($p, $want), str_contains($p, $want) ? 'earlier links mentioned' : 'text: ' . substr((string)preg_replace('/.*(Assessment:.{0,120}).*/s', '$1', $p), 0, 160)];
});
t('Q-ASM-2', 'A job with nothing sent still says "not created yet"', function () use ($S, $RBR, $JB) {
    mksess($RBR, $S['br'], ['source_id' => $JB, 'assessment_id' => 0, 'assessment_ready_id' => 0]);
    $p = plain(get('/assessment', $S['br'])['body']);
    mksess($RBR, $S['br']);
    return [str_contains($p, 'not created yet') && !str_contains($p, 'Links from an earlier assessment'), 'not created=' . yn(str_contains($p, 'not created yet'))];
});

/* ============================================================ Unassign */
$JU = mkJob([$RA]);
$AID = (int)q('SELECT id FROM jd_assignments WHERE source_material_id=? AND assigned_to_user_id=?', [$JU, $RA]);
t('Q-UNA-1', 'Unassign asks in the app window naming the person; Cancel keeps, Confirm removes the assignment', function () use ($S, $JU, $AID, $TAG) {
    $r = browser('unassign', $S['admin'], (string)$JU);
    [$ok, $txt] = confirm_ok($r, "Unassign $TAG Rec Una from this job role?", 'Unassign');
    $gone = (int)q('SELECT COUNT(*) FROM jd_assignments WHERE id=?', [$AID]) === 0;
    return [$ok && $gone, $txt . ', assignment removed=' . yn($gone)];
});

/* ============================================================ in-app confirmations */
t('Q-CNF-1', 'Deactivate user: app window (OK reads "Deactivate"), Cancel keeps the user active, Confirm deactivates', function () use ($S, $RD, $TAG) {
    $r = browser('confirm-form', $S['admin'], '/user-management', "Deactivate $TAG Deact User?");
    [$ok, $txt] = confirm_ok($r, "Deactivate $TAG Deact User?", 'Deactivate');
    $off = (int)q('SELECT is_active FROM users WHERE id=?', [$RD]) === 0;
    return [$ok && $off, $txt . ', user inactive=' . yn($off)];
});
$JR = mkJob();
$resR = ins('INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status) VALUES (?,?,?,?,?,?,?,?)',
    [$JR, 1, "$TAG Closed Cand", "$tagl.cc@example.test", 'cc.pdf', 'Java SQL', 'Resume Shortlisted', 'Submitted']);
$genR = ins("INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,1,5,'Medium','Mixed','{\"duration_minutes\":30,\"questions\":[]}')", [$JR]);
$repR = ins("INSERT INTO candidate_evaluation_reports (assessment_generation_id,candidate_name,candidate_answers,evaluations,total_score,max_score,job_knowledge_match,is_selected,selected_by_user_id,submitted_by_user_id,onboarding_decision,is_onboarded,closed_reason,closed_at,closed_prev_status) VALUES (?,?,'[]','[]',8,10,80,1,1,1,'rejected',0,'Q7 rejected for the test',NOW(),'Resume Shortlisted')",
    [$genR, "$TAG Closed Cand"]);
ins("INSERT INTO assessment_invitations (assessment_generation_id,candidate_resume_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id,evaluation_report_id,is_onboarded) VALUES (?,?,?,?,?,'submitted',0,'link_ready',30,1,?,0)",
    [$genR, $resR, "$TAG Closed Cand", "$tagl.ci@example.test", 'q7-' . bin2hex(random_bytes(12)), $repR]);
t('Q-CNF-2', 'Reopen on Closed Candidates: app window (OK reads "Reopen"), Cancel keeps it closed, Confirm reopens', function () use ($S, $repR, $TAG) {
    $r = browser('confirm-form', $S['admin'], '/closed-candidates', "Reopen $TAG Closed Cand for");
    [$ok, $txt] = confirm_ok($r, "Reopen $TAG Closed Cand for $TAG Job", 'Reopen');
    $dec = (string)q('SELECT onboarding_decision FROM candidate_evaluation_reports WHERE id=?', [$repR]);
    return [$ok && $dec !== 'rejected', $txt . ", decision now=$dec"];
});
t('Q-CNF-3', 'No browser confirm() is left in the app; pages carry the shared confirmation window', function () use ($APPDIR, $S) {
    $src = (string)file_get_contents("$APPDIR/index.php");
    $left = preg_match_all('/[^a-zA-Z_.]confirm\(/', $src);
    $pages = [];
    foreach (['/user-management', '/closed-candidates', '/opportunities', '/client-master', '/audit-log'] as $pth) {
        $b = get($pth, $S['admin'])['body'];
        $pages[] = $pth . '=' . yn(has($b, 'id="hzConfirmModal"') && !preg_match('/[^a-zA-Z_.]confirm\(/', $b));
    }
    $allPages = !array_filter($pages, static fn($x) => str_ends_with($x, '=no'));
    return [$left === 0 && $allPages, "confirm() in code: $left; " . implode(', ', $pages)];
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
if ($users) {
    $ul = implode(',', $users);
    $clean[] = "DELETE FROM audit_log WHERE entity_type='user' AND entity_id IN ($ul)";
    $clean[] = "DELETE FROM users WHERE id IN ($ul)";
}
$clean[] = "DELETE FROM audit_log WHERE details LIKE " . $db->quote("%$TAG%");
$clean[] = 'DELETE FROM clients WHERE name=' . $db->quote($CLIENT);
foreach ($clean as $sql) { try { $db->exec($sql); } catch (Throwable $e) { /* best effort */ } }
foreach ($SIDS as $sid) @unlink(SESS_DIR . '/sess_' . $sid);

$n = count($results); $p = count(array_filter($results));
echo "$n cases, $p passed, " . ($n - $p) . " failed\n";
exit($n === $p ? 0 : 1);
