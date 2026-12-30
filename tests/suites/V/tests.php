<?php
// Group V tests (fix14): php tests.php <BASE_URL> <DB_NAME>
//   V-DEC   Admin has the Account Manager's decision buttons on Evaluation Reports (Schedule Interview, Mark Onboarded,
//           Hold / Resume, Reject) for every organisation, and the decisions work; the Account Manager's page is unchanged
//   V-TPL   Deleting a template you may not delete says that nothing was removed (no "Template removed.")
//   V-CHK   Clients form: checkbox label text sits on the checkbox's centre line
//   V-ROLE  User Management: no user is created as, or changed to, Admin
//   V-SB    Every page starts with the sidebar collapsed
// Changes one QA evaluation report (and its candidate) and one client's interview setting, then restores them.
// Creates and removes one tagged custom role template. Uses ../Q/browser.js (headless Edge, Node 22+).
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
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 's14-csrf-' . $sid, 'last_activity' => time()];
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
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($post + ['_csrf' => 's14-csrf-' . $sid]); }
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
    $f = tempnam(sys_get_temp_dir(), 's14steps');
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
$am = (int)$db->query("SELECT id FROM users WHERE role='account_manager' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
$am2 = (int)$db->query("SELECT id FROM users WHERE role='account_manager' AND is_active=1 AND id<>$am ORDER BY id LIMIT 1")->fetchColumn();
$sidA = 's14a' . bin2hex(random_bytes(8)); mksess($admin, $sidA);
$sidM = 's14m' . bin2hex(random_bytes(8)); mksess($am, $sidM);
$sidM2 = ''; if ($am2) { $sidM2 = 's14n' . bin2hex(random_bytes(8)); mksess($am2, $sidM2); }

/* ------------------------------------------------------------ test report (the newest one with no interview records, so it is on the first page of the list and no interview gate is met yet): saved now, restored at the end */
$REP = $db->query('SELECT r.*, j.client_name AS v_client, i.candidate_resume_id AS v_res FROM candidate_evaluation_reports r JOIN assessment_generations a ON a.id=r.assessment_generation_id JOIN jd_uploads j ON j.id=a.source_material_id LEFT JOIN assessment_invitations i ON i.evaluation_report_id=r.id WHERE NOT EXISTS (SELECT 1 FROM candidate_interviews ci WHERE ci.report_id=r.id) ORDER BY r.id DESC LIMIT 1')->fetch();
if (!$REP) { echo "V: no evaluation report in this database; nothing to test\n"; exit(1); }
$RID = (int)$REP['id'];
$CLIENT = trim((string)$REP['v_client']);
$RES = $REP['v_res'] ? $db->query('SELECT id, screening_status, assessment_status FROM candidate_resumes WHERE id=' . (int)$REP['v_res'])->fetch() : null;
$CLROW = $CLIENT !== '' ? $db->query('SELECT id, interviews_required FROM clients WHERE name=' . $db->quote($CLIENT))->fetch() : null;
$REPCOLS = array_values(array_filter(array_keys($REP), static fn($c) => $c !== 'id' && !str_starts_with($c, 'v_')));
function restore_report(): void {
    global $db, $REP, $RID, $REPCOLS, $RES, $CLROW;
    $db->prepare('UPDATE candidate_evaluation_reports SET ' . implode(', ', array_map(static fn($c) => "`$c`=?", $REPCOLS)) . ' WHERE id=?')
        ->execute(array_merge(array_map(static fn($c) => $REP[$c], $REPCOLS), [$RID]));
    if ($RES) $db->prepare('UPDATE candidate_resumes SET screening_status=?, assessment_status=? WHERE id=?')->execute([$RES['screening_status'], $RES['assessment_status'], $RES['id']]);
    if ($CLROW) $db->prepare('UPDATE clients SET interviews_required=? WHERE id=?')->execute([$CLROW['interviews_required'], $CLROW['id']]);
}
function set_state(array $cols, ?int $interviews = null): void {
    global $db, $RID, $CLROW;
    $db->prepare('UPDATE candidate_evaluation_reports SET ' . implode(', ', array_map(static fn($c) => "`$c`=?", array_keys($cols))) . ' WHERE id=?')->execute(array_merge(array_values($cols), [$RID]));
    if ($interviews !== null && $CLROW) $db->prepare('UPDATE clients SET interviews_required=? WHERE id=?')->execute([$interviews, $CLROW['id']]);
}
/** the Status cell of the test report's row on Admin's Evaluation Reports (the row holding its View link) */
function admin_row(string $sid): string {
    global $RID;
    $b = get('/reports', $sid)['body'];
    foreach (explode('<tr>', $b) as $tr) if (preg_match('/value="' . $RID . '"/', $tr) || str_contains($tr, 'report_id=' . $RID . '"') || preg_match('/[?&]id=' . $RID . '\b/', $tr)) { if (str_contains($tr, 'View Evaluation Report')) return $tr; }
    return '';
}
$PENDING = ['is_selected' => 1, 'onboarding_decision' => null, 'is_onboarded' => 0, 'onboarded_at' => null, 'on_hold_at' => null, 'closed_reason' => null, 'offer_status' => null];

/* ------------------------------------------------------------ V-DEC */
try {
t('V-DEC-1', 'Admin: a Selected candidate (client without interviews) has Mark Onboarded, Hold and Reject', function () use ($PENDING) {
    set_state($PENDING, 0);
    $tr = admin_row($GLOBALS['sidA']);
    $ok = $tr !== '' && has($tr, 'value="am-onboarding-decision"') && has($tr, 'aria-label="Mark Onboarded"') && has($tr, 'aria-label="Hold"') && has($tr, 'aria-label="Reject"') && !has($tr, 'aria-label="Schedule Interview"');
    return [$ok, 'row found=' . yn($tr !== '') . ', onboard=' . yn(has($tr, 'aria-label="Mark Onboarded"')) . ', hold=' . yn(has($tr, 'aria-label="Hold"')) . ', reject=' . yn(has($tr, 'aria-label="Reject"')) . ', schedule=' . yn(has($tr, 'aria-label="Schedule Interview"'))];
});
t('V-DEC-2', 'Admin: with client interviews required, Schedule Interview opens the interview window and Mark Onboarded waits for L1/L2', function () use ($PENDING, $CLROW) {
    if (!$CLROW) return [false, 'the job has no client row to switch interviews on'];
    set_state($PENDING, 1);
    $tr = admin_row($GLOBALS['sidA']);
    $v = steps($GLOBALS['sidA'], '/reports', [['viewport' => [1400, 1000]], ['js' => '(function(){var b=document.querySelector("button[aria-label=\'Schedule Interview\'][onclick*=\'openInterviewModal(' . $GLOBALS['RID'] . ')\']");if(!b)return "no button";b.click();var m=document.getElementById("interviewModal");return m&&m.classList.contains("open")?"open":"closed";})()']])['values'][1];
    $ok = has($tr, 'aria-label="Schedule Interview"') && !has($tr, 'aria-label="Mark Onboarded"') && $v === 'open';
    return [$ok, 'schedule=' . yn(has($tr, 'aria-label="Schedule Interview"')) . ', onboard before interviews=' . yn(has($tr, 'aria-label="Mark Onboarded"')) . ', interview window=' . $v];
});
t('V-DEC-3', 'Admin: Reject asks for a reason in the confirm window', function () use ($PENDING) {
    set_state($PENDING, 0);
    $v = steps($GLOBALS['sidA'], '/reports', [['viewport' => [1400, 1000]], ['js' => '(function(){var f=[].find.call(document.querySelectorAll("form"),function(x){var r=x.querySelector("input[name=report_id]"),a=x.querySelector("input[name=_action]");return r&&a&&a.value==="am-onboarding-decision"&&r.value==="' . $GLOBALS['RID'] . '";});if(!f)return "no form";f.querySelector("button[value=reject]").click();var m=document.getElementById("hzfConfirmModal");return (m&&m.classList.contains("open")?"open":"closed")+"|"+document.getElementById("hzfConfirmTitle").textContent+"|"+(getComputedStyle(document.getElementById("hzfConfirmReason")).display!=="none"?"reason":"no reason");})()']])['values'][1];
    return [$v === 'open|Reject candidate|reason', 'confirm window: ' . $v];
});
t('V-DEC-4', 'Admin decisions are saved: Hold, then Resume, then Reject (with a reason)', function () use ($db, $PENDING, $RID) {
    set_state($PENDING, 0);
    $st = static fn(): string => (string)$db->query('SELECT COALESCE(onboarding_decision,"") FROM candidate_evaluation_reports WHERE id=' . $RID)->fetchColumn();
    $post = static fn(string $d, string $n = '') => http('POST', '/reports', ['_action' => 'am-onboarding-decision', 'report_id' => $RID, 'decision' => $d, 'onboarding_notes' => $n, 'return_to' => 'reports'], $GLOBALS['sidA']);
    $post('hold'); $a = $st();
    $resumeBtn = has(admin_row($GLOBALS['sidA']), 'aria-label="Resume (remove hold)"');
    $post('resume'); $b = $st();
    $r1 = $post('reject', ''); $c = $st();
    $post('reject', 'Not a fit for the V test role'); $d = $st();
    $ok = $a === 'on_hold' && $resumeBtn && $b === 'pending' && $c === 'pending' && has($r1['body'], 'reason for rejecting') && $d === 'rejected';
    return [$ok, "hold=$a, resume button=" . yn($resumeBtn) . ", resume=$b, reject without reason=$c, reject with reason=$d"];
});
t('V-DEC-5', 'Admin: an onboarded candidate has the Onboarding Feedback button; a rejected one has no decision buttons', function () use ($PENDING) {
    set_state(['onboarding_decision' => 'rejected', 'is_onboarded' => 0] + $PENDING, 0);
    $rej = admin_row($GLOBALS['sidA']);
    set_state(['onboarding_decision' => 'onboarded', 'is_onboarded' => 1] + $PENDING, 0);
    $onb = admin_row($GLOBALS['sidA']);
    $ok = $rej !== '' && !has($rej, 'value="am-onboarding-decision"') && has($onb, 'value="open-onboarding-feedback"') && !has($onb, 'value="am-onboarding-decision"');
    return [$ok, 'rejected: decision buttons=' . yn(has($rej, 'value="am-onboarding-decision"')) . '; onboarded: feedback button=' . yn(has($onb, 'value="open-onboarding-feedback"'))];
});
t('V-DEC-6', 'Account Manager Evaluation Reports page is unchanged (no Owner column, own hero)', function () use ($sidM) {
    $b = get('/reports', $sidM)['body'];
    return [has($b, 'Candidate Evaluation Reports') && has($b, 'awaiting your decision') && !has($b, '<th>Owner</th>'), 'hero=' . yn(has($b, 'awaiting your decision')) . ', owner column=' . yn(has($b, '<th>Owner</th>'))];
});
} finally { restore_report(); }

/* ------------------------------------------------------------ V-TPL */
$TPLKEY = 'v14-' . bin2hex(random_bytes(4));
$db->prepare('INSERT INTO role_templates (user_id,template_key,role_title,description,dimensions,is_system) VALUES (?,?,?,?,?,0)')->execute([$am, $TPLKEY, 'V14 QA template', 'QA', json_encode([['name' => 'QA', 'weight' => 100]])]);
$TPLID = (int)$db->lastInsertId();
t('V-TPL-1', "Deleting another Account Manager's template says nothing was removed; the owner's delete says Template removed", function () use ($db, $sidM, $sidM2, $TPLID) {
    if ($sidM2 === '') return [false, 'needs a second Account Manager'];
    $left = static fn(): int => (int)$db->query('SELECT COUNT(*) FROM role_templates WHERE id=' . $TPLID)->fetchColumn();
    $o = http('POST', '/role-templates', ['_action' => 'delete-template', 'template_id' => $TPLID, 'return_to' => 'role-templates'], $sidM2)['body'];
    $kept = $left();
    $w = http('POST', '/role-templates', ['_action' => 'delete-template', 'template_id' => $TPLID, 'return_to' => 'role-templates'], $sidM)['body'];
    $ok = $kept === 1 && has($o, 'Nothing was removed') && !has($o, 'Template removed.') && $left() === 0 && has($w, 'Template removed.');
    return [$ok, 'other AM: kept=' . yn($kept === 1) . ', message "Nothing was removed"=' . yn(has($o, 'Nothing was removed')) . ', "Template removed."=' . yn(has($o, 'Template removed.')) . '; owner: removed=' . yn($left() === 0) . ', message=' . yn(has($w, 'Template removed.'))];
});
t('V-TPL-2', 'Deleting a built-in template says nothing was removed', function () use ($db, $sidA) {
    $sys = (int)$db->query('SELECT id FROM role_templates WHERE is_system=1 ORDER BY id LIMIT 1')->fetchColumn();
    if (!$sys) return [true, 'no built-in template in this database (skipped)'];
    $b = http('POST', '/role-templates', ['_action' => 'delete-template', 'template_id' => $sys, 'return_to' => 'role-templates'], $sidA)['body'];
    $still = (int)$db->query('SELECT COUNT(*) FROM role_templates WHERE id=' . $sys)->fetchColumn();
    return [$still === 1 && has($b, 'Nothing was removed'), 'kept=' . yn($still === 1) . ', message=' . yn(has($b, 'Nothing was removed'))];
});

/* ------------------------------------------------------------ V-CHK */
t('V-CHK-1', 'Clients form: checkbox and its label text sit on the centre line of the row', function () use ($sidA) {
    $v = steps($sidA, '/client-master', [['viewport' => [1400, 1000]], ['js' => '(function(){return [].map.call(document.querySelectorAll(".hz-adm-check"),function(l){var i=l.querySelector("input").getBoundingClientRect(),rg=document.createRange();rg.selectNodeContents(l);var rs=[].slice.call(rg.getClientRects()).filter(function(x){return x.width>20;});var t=rs.length?rs[rs.length-1]:null,L=l.getBoundingClientRect(),c=(L.top+L.bottom)/2,r=function(x){return Math.round(x*10)/10;};return t?Math.max(r(Math.abs((t.top+t.bottom)/2-c)),r(Math.abs((i.top+i.bottom)/2-c))):99;});})()']])['values'][1];
    $ok = is_array($v) && count($v) >= 2 && max($v) <= 2;
    return [$ok, 'largest offset of text or checkbox from the row centre (px): ' . (is_array($v) ? implode(', ', $v) : 'none')];
});

/* ------------------------------------------------------------ V-ROLE */
t('V-ROLE-1', 'User Management offers no Admin role: not in the create form, not in the role list of a non-Admin user', function () use ($db, $sidA, $admin) {
    $b = get('/user-management', $sidA)['body'];
    $create = preg_match('/<select name="role" required>(.*?)<\/select>/s', $b, $m) ? $m[1] : '';
    preg_match_all('/<input type="hidden" name="_action" value="admin-user-role"><input type="hidden" name="user_id" value="(\d+)">.*?<select name="role"[^>]*>(.*?)<\/select>/s', $b, $rows, PREG_SET_ORDER);
    $roles = $db->query('SELECT id, role FROM users')->fetchAll(PDO::FETCH_KEY_PAIR);
    $bad = 0; $adm = 0; $other = 0;
    foreach ($rows as $r) { $isAdm = ($roles[(int)$r[1]] ?? '') === 'admin'; $hasOpt = str_contains($r[2], 'value="admin"'); if ($isAdm) { $adm++; if (!str_contains($r[2], 'value="admin" selected')) $bad++; } else { $other++; if ($hasOpt) $bad++; } }
    $ok = $create !== '' && !str_contains($create, 'value="admin"') && str_contains($create, 'value="recruiter"') && $other > 0 && $bad === 0;
    return [$ok, 'create form Admin option=' . yn(str_contains($create, 'value="admin"')) . "; role lists checked: non-Admin users=$other, Admin users=$adm, wrong=$bad"];
});
t('V-ROLE-2', 'Creating an Admin account is refused (even with a hand-made request)', function () use ($db, $sidA) {
    $em = 'v14.admin.' . bin2hex(random_bytes(3)) . '@example.test';
    $b = http('POST', '/user-management', ['_action' => 'admin-user-create', 'full_name' => 'V14 Admin Try', 'email' => $em, 'organization_name' => 'PamTen', 'role' => 'admin'], $sidA)['body'];
    $n = (int)$db->query('SELECT COUNT(*) FROM users WHERE email=' . $db->quote($em))->fetchColumn();
    if ($n) $db->exec('DELETE FROM users WHERE email=' . $db->quote($em));
    return [$n === 0 && has($b, 'Admin accounts cannot be created here'), 'account created=' . yn($n > 0) . ', message=' . yn(has($b, 'Admin accounts cannot be created here'))];
});
t('V-ROLE-3', 'Changing a user to Admin is refused; changing to another staff role still works', function () use ($db, $sidA) {
    $u = (int)$db->query("SELECT id FROM users WHERE role='hr' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
    if (!$u) return [false, 'no HR user'];
    $role = static fn(): string => (string)$db->query('SELECT role FROM users WHERE id=' . $u)->fetchColumn();
    $b = http('POST', '/user-management', ['_action' => 'admin-user-role', 'user_id' => $u, 'role' => 'admin'], $sidA)['body'];
    $a = $role();
    http('POST', '/user-management', ['_action' => 'admin-user-role', 'user_id' => $u, 'role' => 'recruiter'], $sidA); $c = $role();
    http('POST', '/user-management', ['_action' => 'admin-user-role', 'user_id' => $u, 'role' => 'hr'], $sidA); $d = $role();
    return [$a === 'hr' && has($b, 'cannot be changed to Admin') && $c === 'recruiter' && $d === 'hr', "to Admin: role=$a, message=" . yn(has($b, 'cannot be changed to Admin')) . "; to Recruiter: $c; back: $d"];
});

/* ------------------------------------------------------------ V-SB */
t('V-SB-1', 'Every page starts with the sidebar collapsed (even after it was expanded); the toggle still expands it', function () use ($sidA, $sidM) {
    $st = '(function(){return document.body.classList.contains("sidebar-collapsed")?"collapsed":"expanded";})()';
    $v = steps($sidA, '/admin-dashboard', [['viewport' => [1400, 1000]], ['js' => $st], ['js' => '(function(){toggleHzSidebar();try{localStorage.setItem("hz_sidebar_collapsed","0");}catch(e){}return document.body.classList.contains("sidebar-collapsed")?"collapsed":"expanded";})()'], ['go' => '/user-management'], ['js' => $st]])['values'];
    $m = steps($sidM, '/reports', [['viewport' => [1400, 1000]], ['js' => $st]])['values'][1];
    $ok = $v[1] === 'collapsed' && $v[2] === 'expanded' && end($v) === 'collapsed' && $m === 'collapsed';
    return [$ok, "Admin dashboard: {$v[1]}; after toggle: {$v[2]}; next page: " . end($v) . "; Account Manager reports: $m"];
});

/* ------------------------------------------------------------ log + cleanup */
t('LOG', 'No PHP warnings or errors in the Apache log during this run', function () use ($LOG, $logStart) {
    $new = is_file($LOG) ? (string)file_get_contents($LOG, false, null, $logStart) : '';
    $bad = preg_grep('/PHP (Warning|Fatal|Parse|Notice|Deprecated)/', explode("\n", $new));
    return [!$bad, $bad ? substr(implode(' / ', $bad), 0, 300) : 'clean'];
});
$db->prepare('DELETE FROM role_templates WHERE template_key=?')->execute([$TPLKEY]);
foreach ($SIDS as $s) @unlink(SESS_DIR . '/sess_' . $s);
$pass = count(array_filter($results));
echo "V: $pass / " . count($results) . " passed\n";
exit($pass === count($results) ? 0 : 1);
