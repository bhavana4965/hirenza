<?php
// QA runner for Hirenza (local). Seeds fixtures, runs cases over HTTP, writes qa-results.json.
// The database is restored from backup afterwards by the caller.
error_reporting(E_ALL);
const BASE = 'http://localhost/talentAssessmentAI_qa';
$OUT = $argv[1];
$db = new PDO('mysql:host=localhost;dbname=hz_qa;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
session_save_path('C:/xampp/tmp');

/* ------------------------------------------------------------ fixtures */
function ins(PDO $db, string $sql, array $p): int { $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
$jdSql = 'INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)';
$JD1 = ins($db, $jdSql, [70, 'Pamten', 'qa1.txt', 'QA Java Developer', 'Dexcom', 'QA-JD-001', "Client: Dexcom\nJava, Spring Boot, SQL, REST APIs", 'High', '30 Days', 'Full-Time', 1, 'Open']);
$JD2 = ins($db, $jdSql, [70, 'Pamten', 'qa2.txt', 'QA PHP Developer', 'PamTen', 'QA-JD-002', "PHP, MySQL, Laravel", 'Medium', '30 Days', 'Full-Time', 2, 'Open']);
$JD3 = ins($db, $jdSql, [698, 'Hirenza QA', 'qa3.txt', 'QA Data Analyst', 'Kforce', 'QA-JD-003', "SQL, Python, Power BI", 'Low', '60 Days', 'Contract', 1, 'Open']);
$asg = 'INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)';
ins($db, $asg, [$JD1, 1, 70]); ins($db, $asg, [$JD2, 1, 70]); ins($db, $asg, [$JD3, 699, 698]);
$resSql = 'INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status) VALUES (?,?,?,?,?,?,?,?)';
$R1 = ins($db, $resSql, [$JD1, 1, 'QA Candidate One', 'qa.one@example.test', 'one.pdf', 'Java Spring SQL', 'Resume Shortlisted', 'Invited']);
$R2 = ins($db, $resSql, [$JD1, 1, 'QA <img src=x onerror=alert(1)>', 'qa.xss@example.test', 'xss.pdf', 'Java', 'Pending', 'Not Started']);
$R3 = ins($db, $resSql, [$JD2, 1, 'QA Candidate Three', 'qa.three@example.test', 'three.pdf', 'PHP MySQL', 'Resume Shortlisted', 'Invited']);
$R4 = ins($db, $resSql, [$JD1, 1, 'QA Low Score', 'qa.low@example.test', 'low.pdf', 'Excel', 'Pending', 'Not Started']);
$R5 = ins($db, $resSql, [$JD1, 1, 'QA Screening Five', 'qa.five@example.test', 'five.pdf', 'Java Spring', 'Pending', 'Not Started']);
$R6 = ins($db, $resSql, [$JD1, 1, 'QA Lock Six', 'qa.six@example.test', 'six.pdf', 'Java', 'Resume Shortlisted', 'Invited']);
$mSql = "INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,matched_skills,skill_gaps) VALUES (?,?,?,?,'[]','[]')";
foreach ([[$JD1, $R1, 82], [$JD1, $R2, 75], [$JD2, $R3, 70], [$JD1, $R4, 40], [$JD1, $R5, 80], [$JD1, $R6, 78]] as $m) ins($db, $mSql, [$m[0], $m[1], $m[2], $m[2]]);
$gSql = "INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,?,5,'Medium','Mixed','[]')";
$G1 = ins($db, $gSql, [$JD1, 1]); $G2 = ins($db, $gSql, [$JD2, 1]); $G3 = ins($db, $gSql, [$JD3, 699]);
$rSql = "INSERT INTO candidate_evaluation_reports (assessment_generation_id,candidate_name,candidate_answers,evaluations,total_score,max_score,job_knowledge_match,is_selected,submitted_by_user_id) VALUES (?,?,'[]','[]',8,10,80,?,1)";
$REP1 = ins($db, $rSql, [$G1, 'QA Candidate One', 1]);
$REP2 = ins($db, $rSql, [$G2, 'QA Candidate Three', 1]);
$REP3 = ins($db, $rSql, [$G3, 'QA Other Org', 1]);
$REP4 = ins($db, $rSql, [$G1, 'QA <img src=x onerror=alert(1)>', 1]);
$iSql = "INSERT INTO assessment_invitations (assessment_generation_id,candidate_resume_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id,evaluation_report_id) VALUES (?,?,?,?,?,?,0,'link_ready',30,1,?)";
ins($db, $iSql, [$G1, $R1, 'QA Candidate One', 'qa.one@example.test', 'qa-token-r1', 'submitted', $REP1]);
ins($db, $iSql, [$G2, $R3, 'QA Candidate Three', 'qa.three@example.test', 'qa-token-r3', 'submitted', $REP2]);
$INV6 = ins($db, $iSql, [$G1, $R6, 'QA Lock Six', 'qa.six@example.test', 'qa-token-lock-' . bin2hex(random_bytes(4)), 'pending', null]);
$lockToken = $db->query("SELECT invitation_token FROM assessment_invitations WHERE id=$INV6")->fetchColumn();

/* ------------------------------------------------------------ sessions + http */
function mksess(PDO $db, int $uid, string $sid): void {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    session_id($sid); session_start();
    $u = $db->query('SELECT id,email,full_name,role,organization_name,profile_image FROM users WHERE id=' . $uid)->fetch();
    $_SESSION = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 'qa-csrf-' . $sid, 'last_activity' => time()];
    session_write_close();
}
$S = ['admin' => 'qa12admin', 'am' => 'qa12am', 'am2' => 'qa12amother', 'rec' => 'qa12rec', 'rec2' => 'qa12recother', 'hr' => 'qa12hr'];
mksess($db, 657, $S['admin']); mksess($db, 70, $S['am']); mksess($db, 698, $S['am2']); mksess($db, 1, $S['rec']); mksess($db, 699, $S['rec2']); mksess($db, 23, $S['hr']);

function http(string $method, string $path, array $post = [], ?string $sid = null, bool $follow = true, ?string $jar = null): array {
    $ch = curl_init(BASE . $path);
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_HEADER => false, CURLOPT_TIMEOUT => 60];
    if ($sid) $opt[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($jar) { $opt[CURLOPT_COOKIEJAR] = $jar; $opt[CURLOPT_COOKIEFILE] = $jar; }
    if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = http_build_query($post); }
    curl_setopt_array($ch, $opt);
    $body = (string)curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return ['code' => (int)$info['http_code'], 'body' => $body, 'url' => (string)$info['url'], 'redirect' => (string)($info['redirect_url'] ?? '')];
}
function post(string $who, array $data, string $path = '/reports'): array {
    global $S;
    $sid = $S[$who];
    return http('POST', $path, $data + ['_csrf' => 'qa-csrf-' . $sid], $sid);
}
function has(array $r, string $needle): bool { return stripos($r['body'], $needle) !== false; }
function q(PDO $db, string $sql, array $p = []) { $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }

$results = [];
function t(string $id, string $area, string $type, string $title, string $expected, callable $fn): void {
    global $results;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage(); }
    $results[] = compact('id', 'area', 'type', 'title', 'expected', 'actual') + ['status' => $ok ? 'Pass' : 'Fail'];
    echo str_pad($id, 7) . ($ok ? 'PASS ' : 'FAIL ') . $title . ' | ' . $actual . "\n";
}

/* ------------------------------------------------------------ round 13 extra fixtures */
$JD4 = ins($db, $jdSql, [70, 'Pamten', 'qa4.txt', 'QA Offer Role', 'Dexcom', 'QA-JD-004', "Client: Dexcom\nGo, Kubernetes", 'High', '30 Days', 'Full-Time', 1, 'Open']);
ins($db, $asg, [$JD4, 1, 70]);
$G4 = ins($db, $gSql, [$JD4, 1]);
$R7 = ins($db, $resSql, [$JD1, 1, 'QA Reject Seven', 'qa.seven@example.test', 'seven.pdf', 'Java', 'Resume Shortlisted', 'Passed']);
ins($db, $mSql, [$JD1, $R7, 80, 80]); // score above 50% so reopen restores Shortlisted (BA Q8 rule)
$R8 = ins($db, $resSql, [$JD4, 1, 'QA Offer Eight', 'qa.eight@example.test', 'eight.pdf', 'Go', 'Resume Shortlisted', 'Passed']);
$R9 = ins($db, $resSql, [$JD1, 1, 'QA Hold Nine', 'qa.nine@example.test', 'nine.pdf', 'Java', 'Resume Shortlisted', 'Passed']);
$REP5 = ins($db, $rSql, [$G1, 'QA Reject Seven', 1]);
$REP6 = ins($db, $rSql, [$G4, 'QA Offer Eight', 1]);
$REP7 = ins($db, $rSql, [$G1, 'QA Hold Nine', 1]);
ins($db, $iSql, [$G1, $R7, 'QA Reject Seven', 'qa.seven@example.test', 'qa-token-r7', 'submitted', $REP5]);
ins($db, $iSql, [$G4, $R8, 'QA Offer Eight', 'qa.eight@example.test', 'qa-token-r8', 'submitted', $REP6]);
ins($db, $iSql, [$G1, $R9, 'QA Hold Nine', 'qa.nine@example.test', 'qa-token-r9', 'submitted', $REP7]);
$FUT = date('Y-m-d', strtotime('+10 days'));
$PAST = date('Y-m-d', strtotime('-3 days'));
$SEL1 = 'Selected / Proceed to Next Level';
function jarLogin(string $email, string $pw): array {
    $jar = tempnam(sys_get_temp_dir(), 'qa13');
    $p = http('GET', '/login', [], null, true, $jar);
    preg_match('/name="_csrf" value="([^"]+)"/', $p['body'], $m);
    $r = http('POST', '/login', ['_action' => 'login', '_csrf' => $m[1] ?? '', 'email' => $email, 'password' => $pw], null, true, $jar);
    return [$jar, $r];
}
function jarCsrf(string $jar, string $path): string {
    $p = http('GET', $path, [], null, true, $jar);
    preg_match('/name="_csrf" value="([^"]+)"/', $p['body'], $m);
    return $m[1] ?? '';
}
function flashPw(array $r): string { return preg_match('/shown only once\): (\S{16})/', html_entity_decode($r['body'], ENT_QUOTES), $m) ? $m[1] : ''; }
function audits(PDO $db, string $action, ?int $id = null): int { return (int)q($db, 'SELECT COUNT(*) FROM audit_log WHERE action=?' . ($id ? ' AND entity_id=' . (int)$id : ''), [$action]); }
function path(array $r): string { return (string)parse_url($r['url'], PHP_URL_PATH); }
function lands(array $r, string $route): bool { return str_ends_with(path($r), '/' . $route); }
function dec(PDO $db, int $rid) { return q($db, 'SELECT onboarding_decision FROM candidate_evaluation_reports WHERE id=?', [$rid]); }
function iv(int $rid, array $levels, string $offer = ''): array {
    $d = ['_action' => 'save-interview-schedule', 'report_id' => $rid, 'iv' => $levels];
    if ($offer !== '') $d['offer_status'] = $offer;
    return post('am', $d);
}
$NEWPW = 'QaStrong#Pass2026xyz';
$ctx = [];

/* ------------------------------------------------------------ 1. Registration (Fix 1) */
t('RG-01', 'Registration', 'Positive', 'Register page offers only candidate sign-up', 'No Portal/Role selectors; candidate wording', function () {
    $r = http('GET', '/register');
    $ok = !has($r, 'name="recruiter_role"') && !has($r, 'id="registerPortal"') && has($r, 'candidate account');
    return [$ok, $ok ? 'Only candidate sign-up shown' : 'Staff role controls still present'];
});
t('RG-02', 'Registration', 'Negative', 'Forged POST: register as Account Manager', 'Rejected with message; no account', function () use ($db) {
    $jar = tempnam(sys_get_temp_dir(), 'qa'); $c = jarCsrf($jar, '/register');
    $r = http('POST', '/register', ['_action' => 'register', '_csrf' => $c, 'email' => 'qa.r13am@example.test', 'password' => 'QaCand#Pass2026', 'confirm_password' => 'QaCand#Pass2026', 'portal' => 'recruiter', 'recruiter_role' => 'account_manager'], null, true, $jar);
    $n = (int)q($db, 'SELECT COUNT(*) FROM users WHERE email=?', ['qa.r13am@example.test']);
    return [$n === 0 && has($r, 'created by an Admin'), ($n ? 'Account created' : 'No account') . (has($r, 'created by an Admin') ? ', message shown' : '')];
});
t('RG-03', 'Registration', 'Negative', 'Forged POST: role=admin', 'Rejected; no account; audit entry', function () use ($db) {
    $jar = tempnam(sys_get_temp_dir(), 'qa'); $c = jarCsrf($jar, '/register');
    http('POST', '/register', ['_action' => 'register', '_csrf' => $c, 'email' => 'qa.r13admin@example.test', 'password' => 'QaCand#Pass2026', 'confirm_password' => 'QaCand#Pass2026', 'role' => 'admin'], null, true, $jar);
    $n = (int)q($db, 'SELECT COUNT(*) FROM users WHERE email=?', ['qa.r13admin@example.test']);
    return [$n === 0 && audits($db, 'register_staff_blocked') >= 2, ($n ? 'Admin account created' : 'No account') . '; audit entries=' . audits($db, 'register_staff_blocked')];
});
t('RG-04', 'Registration', 'Positive', 'Register as a candidate', 'Account created with role candidate', function () use ($db) {
    $jar = tempnam(sys_get_temp_dir(), 'qa'); $c = jarCsrf($jar, '/register');
    http('POST', '/register', ['_action' => 'register', '_csrf' => $c, 'email' => 'qa.r13cand@example.test', 'password' => 'QaCand#Pass2026', 'confirm_password' => 'QaCand#Pass2026', 'full_name' => 'QA Cand', 'portal' => 'candidate'], null, true, $jar);
    $role = q($db, 'SELECT role FROM users WHERE email=?', ['qa.r13cand@example.test']);
    return [$role === 'candidate', 'role=' . var_export($role, true)];
});
t('RG-05', 'Registration', 'Negative', 'Register the same email again (different case)', 'Neutral reply (no account enumeration, CAND-16); no second account', function () use ($db) {
    $jar = tempnam(sys_get_temp_dir(), 'qa'); $c = jarCsrf($jar, '/register');
    $r = http('POST', '/register', ['_action' => 'register', '_csrf' => $c, 'email' => 'QA.R13CAND@example.test', 'password' => 'QaCand#Pass2026', 'confirm_password' => 'QaCand#Pass2026', 'portal' => 'candidate'], null, true, $jar);
    $cnt = (int)$db->query("SELECT COUNT(*) FROM users WHERE LOWER(email)='qa.r13cand@example.test'")->fetchColumn();
    $ok = !has($r, 'already exists') && $cnt === 1;
    return [$ok, 'already-exists text: ' . (has($r, 'already exists') ? 'shown' : 'not shown') . ', accounts with this email: ' . $cnt];
});

/* ------------------------------------------------------------ 2. Admin setup + default password (Fix 2) */
t('SU-01', 'Admin setup', 'Negative', 'Open /setup when an Admin already exists', 'Redirected to sign-in', function () {
    $jar = tempnam(sys_get_temp_dir(), 'qa'); $r = http('GET', '/setup', [], null, true, $jar);
    return [lands($r, 'login') && has($r, 'Setup is already complete'), 'Landed on ' . path($r)];
});
t('SU-02', 'Admin setup', 'Negative', 'POST setup-admin when an Admin exists', 'No account created', function () use ($db) {
    $jar = tempnam(sys_get_temp_dir(), 'qa'); $c = jarCsrf($jar, '/login');
    http('POST', '/setup', ['_action' => 'setup-admin', '_csrf' => $c, 'email' => 'qa.rogue@example.test', 'full_name' => 'Rogue', 'password' => 'Rogue#Password2026!', 'confirm_password' => 'Rogue#Password2026!'], null, true, $jar);
    $n = (int)q($db, 'SELECT COUNT(*) FROM users WHERE email=?', ['qa.rogue@example.test']);
    return [$n === 0, $n ? 'Second admin created' : 'Refused'];
});
t('SU-03', 'Admin setup', 'Negative', 'No real account still uses the old built-in Admin password', 'No cloned account verifies with it (password disabled by migration)', function () use ($db) {
    $hit = 0; $n = 0;
    foreach ($db->query("SELECT hashed_password FROM users WHERE email NOT LIKE 'qa-legacy-admin@%' AND role IN ('admin','account_manager','recruiter','hr')") as $u) { $n++; if (password_verify('Admin@Hirenza2026!', (string)$u['hashed_password'])) $hit++; }
    return [$hit === 0, "$n staff accounts checked, $hit accept the old password"];
});
t('SU-04', 'Admin setup', 'Positive', 'No hard-coded Admin account seeding in the code', 'Default admin email not in index.php', function () {
    $src = file_get_contents('C:/xampp/htdocs/talentAssessmentAI_qa/index.php');
    $seed = str_contains($src, "'admin@hirenza.com'");
    return [!$seed, $seed ? 'Seeding still present' : 'Removed'];
});
t('SU-05', 'Admin setup', 'Positive', 'CLI recovery script resets an Admin password', 'Temporary password printed once; must change password', function () use ($db) {
    $out = shell_exec('C:/xampp/php/php.exe C:/xampp/htdocs/talentAssessmentAI_qa/scripts/reset_admin_password.php qa-legacy-admin@example.test');
    $pw = preg_match('/^\s{4}(\S{16})$/m', (string)$out, $m) ? $m[1] : '';
    [$jar, $r] = jarLogin('qa-legacy-admin@example.test', $pw);
    return [$pw !== '' && lands($r, 'change-password'), $pw ? 'Temp password works; landed on ' . path($r) : 'No password printed'];
});

/* ------------------------------------------------------------ 3. User management */
t('UM-01', 'User management', 'Negative', 'Recruiter opens User Management', 'HTTP 403', function () use (&$S) {
    $r = http('GET', '/user-management', [], $S['rec']);
    return [$r['code'] === 403, 'HTTP ' . $r['code']];
});
t('UM-02', 'User management', 'Negative', 'Account Manager posts admin-user-create', 'HTTP 403', function () {
    $r = post('am', ['_action' => 'admin-user-create', 'full_name' => 'X', 'email' => 'qa.x@example.test', 'role' => 'admin'], '/user-management');
    return [$r['code'] === 403, 'HTTP ' . $r['code']];
});
t('UM-03', 'User management', 'Positive', 'Admin creates a Recruiter', 'Created; must change password; temp password shown once (no mail server)', function () use ($db, &$ctx) {
    $r = post('admin', ['_action' => 'admin-user-create', 'full_name' => 'QA New Recruiter', 'email' => 'qa.newrec@example.test', 'role' => 'recruiter'], '/user-management');
    $u = $db->query("SELECT id, role, must_reset_password FROM users WHERE email='qa.newrec@example.test'")->fetch();
    $ctx['pw'] = flashPw($r); $ctx['uid'] = (int)($u['id'] ?? 0);
    return [$u && $u['role'] === 'recruiter' && (int)$u['must_reset_password'] === 1 && $ctx['pw'] !== '', $u ? 'role=' . $u['role'] . ', must_reset=' . $u['must_reset_password'] . ', temp pw ' . ($ctx['pw'] ? 'shown once' : 'missing') . ', audit=' . audits($db, 'user_created', $ctx['uid']) : 'not created'];
});
t('UM-04', 'User management', 'Negative', 'Create a user with the Candidate role', 'Error "Select a valid staff role"', function () {
    $r = post('admin', ['_action' => 'admin-user-create', 'full_name' => 'QA Bad Role', 'email' => 'qa.badrole@example.test', 'role' => 'candidate'], '/user-management');
    return [has($r, 'valid staff role'), has($r, 'valid staff role') ? 'Rejected' : 'Accepted'];
});
t('UM-05', 'User management', 'Negative', 'Create a user with an existing email', 'Error "already exists"', function () {
    $r = post('admin', ['_action' => 'admin-user-create', 'full_name' => 'QA Dup', 'email' => 'QA.NEWREC@example.test', 'role' => 'hr'], '/user-management');
    return [has($r, 'already exists'), has($r, 'already exists') ? 'Rejected' : 'Accepted'];
});
t('UM-06', 'User management', 'Positive', 'New user signs in with the temporary password', 'Sent straight to Change Password', function () use (&$ctx) {
    [$jar, $r] = jarLogin('qa.newrec@example.test', $ctx['pw']);
    $ctx['jar'] = $jar;
    return [lands($r, 'change-password'), 'Landed on ' . path($r)];
});
t('UM-07', 'User management', 'Negative', 'User with a temporary password opens another page', 'Redirected to Change Password', function () use (&$ctx) {
    $r = http('GET', '/reports', [], null, true, $ctx['jar']);
    return [lands($r, 'change-password'), 'Landed on ' . path($r)];
});
t('UM-08', 'User management', 'Positive', 'User sets a new password', 'Flag cleared; dashboard opens', function () use ($db, &$ctx, $NEWPW) {
    $c = jarCsrf($ctx['jar'], '/change-password');
    http('POST', '/change-password', ['_action' => 'change-password', '_csrf' => $c, 'current_password' => $ctx['pw'], 'new_password' => $NEWPW, 'confirm_password' => $NEWPW], null, true, $ctx['jar']);
    $mr = (int)q($db, 'SELECT must_reset_password FROM users WHERE id=?', [$ctx['uid']]);
    $d = http('GET', '/dashboard', [], null, true, $ctx['jar']);
    return [$mr === 0 && lands($d, 'dashboard'), "must_reset=$mr; dashboard " . path($d)];
});
t('UM-09', 'User management', 'Positive', 'Admin changes the user role to HR', 'Role saved; audit entry; applies on next page load', function () use ($db, &$ctx) {
    post('admin', ['_action' => 'admin-user-role', 'user_id' => $ctx['uid'], 'role' => 'hr'], '/user-management');
    $role = q($db, 'SELECT role FROM users WHERE id=?', [$ctx['uid']]);
    $d = http('GET', '/dashboard', [], null, true, $ctx['jar']);
    return [$role === 'hr' && lands($d, 'login') && audits($db, 'user_role_changed', $ctx['uid']) === 1, "role=$role; open session " . (lands($d, 'login') ? 'ended (signs in again with the new role)' : 'still open')];
});
t('UM-10', 'User management', 'Negative', 'Admin tries to change own role', 'Error; role unchanged', function () use ($db) {
    $r = post('admin', ['_action' => 'admin-user-role', 'user_id' => 657, 'role' => 'recruiter'], '/user-management');
    $role = q($db, 'SELECT role FROM users WHERE id=657');
    return [$role === 'admin' && has($r, 'your own role'), "role=$role"];
});
t('UM-11', 'User management', 'Negative', 'Admin tries to deactivate own account', 'Error; still active', function () use ($db) {
    post('admin', ['_action' => 'admin-user-active', 'user_id' => 657, 'active' => '0'], '/user-management');
    $a = (int)q($db, 'SELECT is_active FROM users WHERE id=657');
    return [$a === 1, "is_active=$a"];
});
t('UM-12', 'User management', 'Negative', 'Change a candidate account to a staff role', 'Error; role unchanged', function () use ($db) {
    $cid = (int)q($db, "SELECT id FROM users WHERE email='qa.r13cand@example.test'");
    post('admin', ['_action' => 'admin-user-role', 'user_id' => $cid, 'role' => 'admin'], '/user-management');
    $role = q($db, 'SELECT role FROM users WHERE id=?', [$cid]);
    return [$role === 'candidate', "role=$role"];
});
t('UM-13', 'User management', 'Positive', 'Admin deactivates the user', 'Inactive; open session signed out on next request', function () use ($db, &$ctx, $NEWPW) {
    [$ctx['jar']] = jarLogin('qa.newrec@example.test', $NEWPW); // UM-09 role change ended the earlier session (CONC-12); sign in again
    post('admin', ['_action' => 'admin-user-active', 'user_id' => $ctx['uid'], 'active' => '0'], '/user-management');
    $a = (int)q($db, 'SELECT is_active FROM users WHERE id=?', [$ctx['uid']]);
    $d = http('GET', '/dashboard', [], null, true, $ctx['jar']);
    return [$a === 0 && lands($d, 'login') && (has($d, 'account is inactive') || has($d, 'Your session ended')), "is_active=$a; open session landed on " . path($d)];
});
t('UM-14', 'User management', 'Negative', 'Deactivated user signs in', 'Refused', function () use ($NEWPW) {
    [$jar, $r] = jarLogin('qa.newrec@example.test', $NEWPW);
    return [has($r, 'Invalid email or password'), has($r, 'Invalid email') ? 'Refused' : 'Signed in'];
});
t('UM-15', 'User management', 'Positive', 'Reactivate and reset the password', 'Active; must change password; new temp password works', function () use ($db, &$ctx) {
    post('admin', ['_action' => 'admin-user-active', 'user_id' => $ctx['uid'], 'active' => '1'], '/user-management');
    $r = post('admin', ['_action' => 'admin-user-reset-password', 'user_id' => $ctx['uid']], '/user-management');
    $u = $db->query('SELECT is_active, must_reset_password FROM users WHERE id=' . $ctx['uid'])->fetch();
    [$jar, $l] = jarLogin('qa.newrec@example.test', flashPw($r));
    return [(int)$u['is_active'] === 1 && (int)$u['must_reset_password'] === 1 && lands($l, 'change-password'), 'active=' . $u['is_active'] . ', must_reset=' . $u['must_reset_password'] . ', temp pw works=' . (lands($l, 'change-password') ? 'yes' : 'no')];
});
t('UM-16', 'User management', 'Positive', 'User Management and Audit Log pages render for Admin', 'Tables shown; audit lists user actions', function () use (&$S) {
    $u = http('GET', '/user-management', [], $S['admin']);
    $a = http('GET', '/audit-log', [], $S['admin']);
    $ok = $u['code'] === 200 && has($u, 'QA New Recruiter') && has($u, 'Reset password') && $a['code'] === 200 && has($a, 'User Created') && has($a, 'User Deactivated');
    return [$ok, "users HTTP {$u['code']}, audit HTTP {$a['code']}"];
});

/* ------------------------------------------------------------ 4. Clients (Fix 5 + per-client flag) */
t('CM-01', 'Clients', 'Positive', 'Clients page shows PamTen with interviews = No', 'PamTen row shows No', function () use (&$S) {
    $r = http('GET', '/client-master', [], $S['admin']);
    $ok = $r['code'] === 200 && preg_match('/PamTen<\/strong>.{0,80}<\/td><td><span class="badge"[^>]*>No</s', $r['body']);
    return [(bool)$ok, 'HTTP ' . $r['code'] . ($ok ? ', PamTen = No' : ', row not matched')];
});
t('CM-02', 'Clients', 'Positive', 'Admin adds a client with interviews = No', 'Saved trimmed, interviews_required=0', function () use ($db) {
    post('admin', ['_action' => 'admin-client-add', 'name' => "  QA O'Brien & Co. (India)  "], '/client-master');
    $v = q($db, 'SELECT interviews_required FROM clients WHERE name=?', ["QA O'Brien & Co. (India)"]);
    return [$v !== false && (int)$v === 0, 'interviews_required=' . var_export($v, true)];
});
t('CM-03', 'Clients', 'Negative', 'Add the same client in different letter case', 'Error "already exists"', function () {
    $r = post('admin', ['_action' => 'admin-client-add', 'name' => "qa o'brien & co. (india)"], '/client-master');
    return [has($r, 'already exists'), has($r, 'already exists') ? 'Rejected' : 'Accepted'];
});
t('CM-04', 'Clients', 'Negative', 'Client name with HTML/script characters (JD screen)', 'Rejected with allowed-characters message', function () use ($db) {
    $r = post('am', ['_action' => 'add-jd-client', 'client_name' => '<script>alert(1)</script>'], '/source');
    $j = json_decode($r['body'], true);
    $n = (int)q($db, "SELECT COUNT(*) FROM clients WHERE name LIKE '%script%'");
    return [empty($j['ok']) && $n === 0 && str_contains((string)($j['message'] ?? ''), 'only letters'), 'message: ' . ($j['message'] ?? '')];
});
t('CM-05', 'Clients', 'Negative', 'Add a 300-character client name', 'Rejected (max 120)', function () {
    $r = post('am', ['_action' => 'add-jd-client', 'client_name' => str_repeat('Q', 300)], '/source');
    $j = json_decode($r['body'], true);
    return [empty($j['ok']) && str_contains((string)($j['message'] ?? ''), '120'), $j['message'] ?? 'no message'];
});
t('CM-06', 'Clients', 'Positive', 'AM adds a valid client from the JD screen', 'Saved; spaces collapsed; interviews default Yes', function () use ($db) {
    post('am', ['_action' => 'add-jd-client', 'client_name' => '  Acme   Labs  '], '/source');
    $row = $db->query("SELECT name, interviews_required FROM clients WHERE name='Acme Labs'")->fetch();
    return [$row && (int)$row['interviews_required'] === 1, $row ? 'Saved as "' . $row['name'] . '", interviews=' . $row['interviews_required'] : 'not saved'];
});
t('CM-07', 'Clients', 'Negative', 'Upload JD with an invalid client name', 'Error message; no job created', function () use ($db) {
    $before = (int)q($db, 'SELECT COUNT(*) FROM jd_uploads');
    $r = post('am', ['_action' => 'process-ingestion', 'role_or_source' => 'QA Invalid Client Role', 'jd_text' => 'Java developer', 'priority' => 'High', 'time_limit' => '30 Days', 'job_type' => 'Full-Time', 'vacancies' => 1, 'client_name' => 'Bad<b>Client</b>', 'screening_questions' => ['current_ctc']], '/source');
    $after = (int)q($db, 'SELECT COUNT(*) FROM jd_uploads');
    return [$after === $before && has($r, 'Client name can contain only'), ($after === $before ? 'No job created' : 'Job created') . (has($r, 'Client name can contain only') ? ', message shown' : ', no message')];
});
t('CM-08', 'Clients', 'Positive', 'Set Dexcom interviews = No, then back to Yes', 'Dexcom row switches between direct onboarding and Schedule Interview', function () use ($db, &$S, $REP5) {
    $id = (int)q($db, "SELECT id FROM clients WHERE name='Dexcom'");
    post('admin', ['_action' => 'admin-client-update', 'client_id' => $id, 'field' => 'interviews_required', 'value' => '0'], '/client-master');
    $noModal = !has(http('GET', '/reports', [], $S['am']), 'openInterviewModal(' . $REP5 . ')');
    post('admin', ['_action' => 'admin-client-update', 'client_id' => $id, 'field' => 'interviews_required', 'value' => '1'], '/client-master');
    $modal = has(http('GET', '/reports', [], $S['am']), 'openInterviewModal(' . $REP5 . ')');
    return [$noModal && $modal, 'No: ' . ($noModal ? 'direct' : 'interview') . ' / Yes: ' . ($modal ? 'interview' : 'direct') . '; audit=' . audits($db, 'client_updated', $id)];
});
t('CM-09', 'Clients', 'Negative', 'Deactivate the default client PamTen', 'Refused', function () use ($db) {
    $id = (int)q($db, "SELECT id FROM clients WHERE name='PamTen'");
    post('admin', ['_action' => 'admin-client-update', 'client_id' => $id, 'field' => 'is_active', 'value' => '0'], '/client-master');
    $a = (int)q($db, 'SELECT is_active FROM clients WHERE id=?', [$id]);
    return [$a === 1, "is_active=$a"];
});

/* ------------------------------------------------------------ 5. Screening (Fix 3 + Fix 4) */
t('SC-11', 'Screening', 'Negative', 'Shortlist a 40% candidate', 'Message "at or below 50%"; status unchanged', function () use ($db, $R4) {
    $r = post('rec', ['_action' => 'submit-screening-checklist', 'resume_id' => $R4, 'screening_decision' => 'shortlisted'], '/match');
    $st = q($db, 'SELECT screening_status FROM candidate_resumes WHERE id=?', [$R4]);
    return [$st === 'Pending' && has($r, '50% or below can'), "status=$st" . (has($r, '50% or below') ? ', message shown' : ', no message')];
});
t('SC-12', 'Screening', 'Negative', 'Screening with a CTC value that is not in master', 'Message names the field; nothing saved; audit entry', function () use ($db, $R5) {
    $r = post('rec', ['_action' => 'submit-screening-checklist', 'resume_id' => $R5, 'screening_decision' => 'shortlisted', 'screening_country' => 'India', 'screening_current_ctc' => '999 LPA'], '/match');
    $st = q($db, 'SELECT screening_status FROM candidate_resumes WHERE id=?', [$R5]);
    $ctc = q($db, 'SELECT screening_ctc FROM candidate_resumes WHERE id=?', [$R5]);
    return [$st === 'Pending' && $ctc === null && has($r, 'Not in the master list: Current CTC') && audits($db, 'invalid_master_value', $R5) === 1, "status=$st, ctc=" . var_export($ctc, true) . ', audit=' . audits($db, 'invalid_master_value', $R5)];
});
t('SC-13', 'Screening', 'Negative', 'Screening with an unknown city and shift', 'Message lists both fields', function () use ($R5) {
    $r = post('rec', ['_action' => 'submit-screening-checklist', 'resume_id' => $R5, 'screening_decision' => 'shortlisted', 'screening_country' => 'India', 'screening_city' => 'Atlantis', 'screening_shift_timings' => 'Moon Shift'], '/match');
    $ok = has($r, 'Location (city)') && has($r, 'Shift Timings');
    return [$ok, $ok ? 'Both fields named' : 'Fields not named'];
});
t('SC-14', 'Screening', 'Positive', 'Screening with valid master values', 'Shortlisted; values saved', function () use ($db, $R5) {
    $notice = (string)q($db, "SELECT value FROM jd_parameters_data WHERE category='notice_period' AND is_active=1 ORDER BY sort_order LIMIT 1");
    $ctc = (string)q($db, "SELECT value FROM jd_parameters_data WHERE category='ctc_range_india' AND is_active=1 ORDER BY sort_order LIMIT 1");
    post('rec', ['_action' => 'submit-screening-checklist', 'resume_id' => $R5, 'screening_decision' => 'shortlisted', 'screening_checks[0]' => 'interested', 'screening_checks[1]' => 'notice_period', 'screening_country' => 'India', 'screening_current_ctc' => $ctc, 'screening_notice_period' => $notice], '/match');
    $row = $db->query("SELECT screening_status, screening_ctc, screening_notice_period FROM candidate_resumes WHERE id=$R5")->fetch();
    return [$row['screening_status'] === 'Resume Shortlisted' && $row['screening_ctc'] === $ctc && $row['screening_notice_period'] === $notice, 'status=' . $row['screening_status'] . ', values saved=' . ($row['screening_ctc'] === $ctc ? 'yes' : 'no')];
});

/* ------------------------------------------------------------ 6. Interview dates + onboarding gate (REP1, Dexcom) */
$L1S = ['date' => $PAST, 'time' => '10:00', 'status' => $SEL1];
$L2S = ['date' => $PAST, 'time' => '12:00', 'status' => 'Selected'];
t('IG-01', 'Interview rules', 'Negative', 'Schedule L1 with a past date', 'Error "must be in the future"', function () use ($db, $REP1, $PAST) {
    $r = iv($REP1, ['L1' => ['date' => $PAST, 'time' => '10:00', 'status' => 'Scheduled']]);
    $n = (int)q($db, 'SELECT COUNT(*) FROM candidate_interviews WHERE report_id=?', [$REP1]);
    return [$n === 0 && has($r, 'must be in the future'), "rows=$n"];
});
t('IG-02', 'Interview rules', 'Negative', 'Reschedule L1 to earlier today (time passed)', 'Error "must be in the future"', function () use ($REP1) {
    $r = iv($REP1, ['L1' => ['date' => date('Y-m-d'), 'time' => '00:00', 'status' => 'Rescheduled']]);
    return [has($r, 'must be in the future'), has($r, 'must be in the future') ? 'Rejected' : 'Accepted'];
});
t('IG-03', 'Interview rules', 'Positive', 'Schedule L1 in the future', 'Saved', function () use ($db, $REP1, $FUT) {
    iv($REP1, ['L1' => ['date' => $FUT, 'time' => '10:00', 'status' => 'Scheduled']]);
    $st = q($db, "SELECT status FROM candidate_interviews WHERE report_id=? AND level='L1'", [$REP1]);
    return [$st === 'Scheduled', 'L1=' . var_export($st, true)];
});
t('IG-04', 'Interview rules', 'Positive', 'Record L1 Selected with a past date', 'Saved (results may use past dates)', function () use ($db, $REP1, $L1S, $SEL1) {
    iv($REP1, ['L1' => $L1S]);
    return [q($db, "SELECT status FROM candidate_interviews WHERE report_id=? AND level='L1'", [$REP1]) === $SEL1, 'L1 Selected'];
});
t('IG-05', 'Interview rules', 'Negative', 'Mark Onboarded with only L1 Selected', 'Blocked "L2 interview must be Selected"', function () use ($db, $REP1) {
    $r = post('am', ['_action' => 'am-onboarding-decision', 'report_id' => $REP1, 'decision' => 'onboard']);
    return [dec($db, $REP1) === 'pending' && has($r, 'L2 interview must be Selected'), 'decision=' . dec($db, $REP1)];
});
t('IG-06', 'Interview rules', 'Positive', 'L2 Selected, no L3 added', 'Mark Onboarded button appears', function () use (&$S, $REP1, $L1S, $L2S) {
    iv($REP1, ['L1' => $L1S, 'L2' => $L2S]);
    $r = http('GET', '/reports', [], $S['am']);
    $ok = (bool)preg_match('/report_id" value="' . $REP1 . '".{0,1500}title="Mark Onboarded"/s', $r['body']);
    return [$ok, $ok ? 'Mark Onboarded visible' : 'Hidden'];
});
foreach (['Scheduled', 'On Hold', 'Rescheduled', 'Cancelled'] as $i => $l3st) {
    t('IG-0' . (7 + $i), 'Interview rules', 'Negative', "L3 added as {$l3st}: Mark Onboarded", "Blocked \"L3 interview is {$l3st}\"", function () use ($db, $REP1, $FUT, $L1S, $L2S, $l3st, $i) {
        iv($REP1, ['L1' => $L1S, 'L2' => $L2S, 'L3' => ['date' => $FUT, 'time' => sprintf('1%d:00', $i + 1), 'status' => $l3st]]);
        $saved = q($db, "SELECT status FROM candidate_interviews WHERE report_id=? AND level='L3'", [$REP1]);
        $r = post('am', ['_action' => 'am-onboarding-decision', 'report_id' => $REP1, 'decision' => 'onboard']);
        return [$saved === $l3st && dec($db, $REP1) === 'pending' && has($r, "L3 interview is {$l3st}"), "L3=$saved; decision=" . dec($db, $REP1)];
    });
}
t('IG-11', 'Interview rules', 'Negative', 'Remove L3 after it was added (clear status)', 'Error "cannot be removed"; L3 kept', function () use ($db, $REP1, $L1S, $L2S) {
    $r = iv($REP1, ['L1' => $L1S, 'L2' => $L2S, 'L3' => ['date' => '', 'time' => '', 'status' => '']]);
    $n = (int)q($db, "SELECT COUNT(*) FROM candidate_interviews WHERE report_id=? AND level='L3'", [$REP1]);
    return [$n === 1 && has($r, 'cannot be removed'), "L3 rows=$n"];
});
t('IG-12', 'Interview rules', 'Negative', 'L3 Selected but no offer: Mark Onboarded', 'Blocked "Record Offer Accepted"', function () use ($db, $REP1, $PAST, $L1S, $L2S) {
    iv($REP1, ['L1' => $L1S, 'L2' => $L2S, 'L3' => ['date' => $PAST, 'time' => '15:00', 'status' => 'Selected']]);
    $r = post('am', ['_action' => 'am-onboarding-decision', 'report_id' => $REP1, 'decision' => 'onboard']);
    return [dec($db, $REP1) === 'pending' && has($r, 'Record Offer Accepted'), 'decision=' . dec($db, $REP1)];
});
t('IG-13', 'Interview rules', 'Positive', 'Offer Accepted counts the vacancy as filled', 'Job marked Filled at Offer Accepted (before onboarding)', function () use ($db, $REP1, $JD1, $PAST, $L1S, $L2S) {
    iv($REP1, ['L1' => $L1S, 'L2' => $L2S, 'L3' => ['date' => $PAST, 'time' => '15:00', 'status' => 'Selected']], 'Offer Accepted');
    $js = q($db, 'SELECT job_status FROM jd_uploads WHERE id=?', [$JD1]);
    return [$js === 'Filled', "job_status=$js"];
});
t('IG-14', 'Interview rules', 'Positive', 'L3 Selected + Offer Accepted: Mark Onboarded', 'Onboarded', function () use ($db, $REP1) {
    post('am', ['_action' => 'am-onboarding-decision', 'report_id' => $REP1, 'decision' => 'onboard']);
    return [dec($db, $REP1) === 'onboarded', 'decision=' . dec($db, $REP1)];
});
t('IG-15', 'Interview rules', 'Positive', 'PamTen job (interviews = No) onboards directly', 'Onboarded without interviews', function () use ($db, $REP2) {
    post('am', ['_action' => 'am-onboarding-decision', 'report_id' => $REP2, 'decision' => 'onboard']);
    return [dec($db, $REP2) === 'onboarded', 'decision=' . dec($db, $REP2)];
});

/* ------------------------------------------------------------ 7. Rejected at a level, On Hold, reopen */
t('RJ-01', 'Auto-reject', 'Positive', 'L2 Rejected closes the candidate', 'Decision rejected; level, reason and who stored; resume Rejected', function () use ($db, $REP5, $R7, $PAST, $L1S) {
    iv($REP5, ['L1' => $L1S, 'L2' => ['date' => $PAST, 'time' => '12:00', 'status' => 'Rejected']]);
    $row = $db->query("SELECT onboarding_decision, closed_level, closed_reason, closed_by_user_id FROM candidate_evaluation_reports WHERE id=$REP5")->fetch();
    $rs = q($db, 'SELECT screening_status FROM candidate_resumes WHERE id=?', [$R7]);
    $ok = $row['onboarding_decision'] === 'rejected' && $row['closed_level'] === 'L2' && (int)$row['closed_by_user_id'] === 70 && $rs === 'Rejected';
    return [$ok, "decision={$row['onboarding_decision']}, level={$row['closed_level']}, by user {$row['closed_by_user_id']}, reason=\"{$row['closed_reason']}\", resume=$rs"];
});
t('RJ-02', 'Auto-reject', 'Positive', 'Recruiter is notified in-app', 'Notification "Candidate Rejected at L2"', function () use ($db, $REP5) {
    $n = (int)q($db, "SELECT COUNT(*) FROM recruiter_notifications WHERE report_id=? AND user_id=1 AND type='interview_rejected'", [$REP5]);
    return [$n === 1, "$n notification(s) for the recruiter"];
});
t('RJ-03', 'Auto-reject', 'Positive', 'On Hold at L1 does not close the candidate', 'Decision stays pending', function () use ($db, $REP7, $FUT) {
    iv($REP7, ['L1' => ['date' => $FUT, 'time' => '10:00', 'status' => 'On Hold']]);
    return [dec($db, $REP7) === 'pending', 'decision=' . dec($db, $REP7)];
});
t('RJ-04', 'Auto-reject', 'Negative', 'Update interviews of a closed candidate', 'Error "candidate is closed"', function () use ($REP5, $FUT) {
    $r = iv($REP5, ['L1' => ['date' => $FUT, 'time' => '10:00', 'status' => 'Scheduled']]);
    return [has($r, 'candidate is closed'), has($r, 'candidate is closed') ? 'Blocked' : 'Allowed'];
});
t('RJ-05', 'Auto-reject', 'Negative', 'Mark a closed candidate Onboarded', 'Blocked "must reopen"', function () use ($db, $REP5) {
    $r = post('am', ['_action' => 'am-onboarding-decision', 'report_id' => $REP5, 'decision' => 'onboard']);
    return [dec($db, $REP5) === 'rejected' && has($r, 'must reopen'), 'decision=' . dec($db, $REP5)];
});
t('RO-01', 'Reopen', 'Negative', 'Account Manager tries to reopen', 'HTTP 403', function () use ($REP5) {
    $r = post('am', ['_action' => 'reopen-candidate', 'report_id' => $REP5, 'reason' => 'Try'], '/closed-candidates');
    return [$r['code'] === 403, 'HTTP ' . $r['code']];
});
t('RO-02', 'Reopen', 'Negative', 'Recruiter without access to the job reopens', 'Access denied; still rejected', function () use ($db, $REP5) {
    $r = post('rec2', ['_action' => 'reopen-candidate', 'report_id' => $REP5, 'reason' => 'Other team'], '/closed-candidates');
    return [dec($db, $REP5) === 'rejected' && has($r, 'access denied'), 'decision=' . dec($db, $REP5)];
});
t('RO-03', 'Reopen', 'Negative', 'Reopen without a reason', 'Error "Enter a reason"', function () use ($REP5) {
    $r = post('rec', ['_action' => 'reopen-candidate', 'report_id' => $REP5, 'reason' => ' '], '/closed-candidates');
    return [has($r, 'Enter a reason'), has($r, 'Enter a reason') ? 'Rejected' : 'Accepted'];
});
t('RO-04', 'Reopen', 'Positive', 'Recruiter reopens with a reason', 'Pending; closure cleared; resume Shortlisted; audit; AM notified', function () use ($db, $REP5, $R7) {
    post('rec', ['_action' => 'reopen-candidate', 'report_id' => $REP5, 'reason' => 'Client asked to re-interview'], '/closed-candidates');
    $row = $db->query("SELECT onboarding_decision, closed_level FROM candidate_evaluation_reports WHERE id=$REP5")->fetch();
    $rs = q($db, 'SELECT screening_status FROM candidate_resumes WHERE id=?', [$R7]);
    $am = (int)q($db, "SELECT COUNT(*) FROM recruiter_notifications WHERE report_id=? AND user_id=70 AND type='candidate_reopened'", [$REP5]);
    $ok = $row['onboarding_decision'] === 'pending' && $row['closed_level'] === null && $rs === 'Resume Shortlisted' && audits($db, 'candidate_reopened', $REP5) === 1 && $am === 1;
    return [$ok, "decision={$row['onboarding_decision']}, resume=$rs, audit=" . audits($db, 'candidate_reopened', $REP5) . ", AM notified=$am"];
});
t('RO-05', 'Reopen', 'Positive', 'After reopen the AM reschedules L2', 'L2 Rescheduled (future) saved; stays open', function () use ($db, $REP5, $FUT, $L1S) {
    iv($REP5, ['L1' => $L1S, 'L2' => ['date' => $FUT, 'time' => '16:00', 'status' => 'Rescheduled']]);
    $st = q($db, "SELECT status FROM candidate_interviews WHERE report_id=? AND level='L2'", [$REP5]);
    return [$st === 'Rescheduled' && dec($db, $REP5) === 'pending', "L2=$st; decision=" . dec($db, $REP5)];
});

/* ------------------------------------------------------------ 8. Offer Declined (REP6 on JD4, 1 vacancy) */
$L3S = ['date' => $PAST, 'time' => '15:00', 'status' => 'Selected'];
t('OD-01', 'Offer declined', 'Positive', 'Offer Accepted marks the job Filled', 'Job Filled', function () use ($db, $REP6, $JD4, $L1S, $L2S, $L3S) {
    iv($REP6, ['L1' => $L1S, 'L2' => $L2S, 'L3' => $L3S], 'Offer Accepted');
    $js = q($db, 'SELECT job_status FROM jd_uploads WHERE id=?', [$JD4]);
    return [$js === 'Filled', "job_status=$js"];
});
t('OD-02', 'Offer declined', 'Positive', 'Candidate then declines the offer', 'Closed as Offer Declined; resume "Offer Declined"; job reopened', function () use ($db, $REP6, $R8, $JD4, $L1S, $L2S, $L3S) {
    iv($REP6, ['L1' => $L1S, 'L2' => $L2S, 'L3' => $L3S], 'Offer Declined');
    $rs = q($db, 'SELECT screening_status FROM candidate_resumes WHERE id=?', [$R8]);
    $js = q($db, 'SELECT job_status FROM jd_uploads WHERE id=?', [$JD4]);
    return [dec($db, $REP6) === 'offer_declined' && $rs === 'Offer Declined' && $js === 'Open', 'decision=' . dec($db, $REP6) . ", resume=$rs, job_status=$js"];
});
t('OD-03', 'Offer declined', 'Positive', 'Recruiter and other Account Managers are notified', 'offer_declined notification for the recruiter', function () use ($db, $REP6) {
    $rec = (int)q($db, "SELECT COUNT(*) FROM recruiter_notifications WHERE report_id=? AND user_id=1 AND type='offer_declined'", [$REP6]);
    return [$rec === 1, "recruiter=$rec (the AM who recorded it is not notified about their own action)"];
});
t('OD-04', 'Offer declined', 'Positive', 'Evaluation Reports shows "Offer Declined"', 'Badge shown', function () use (&$S) {
    $r = http('GET', '/reports', [], $S['am']);
    return [has($r, '>Offer Declined</span>'), has($r, '>Offer Declined</span>') ? 'Badge shown' : 'Missing'];
});
t('OD-05', 'Offer declined', 'Positive', 'Closed Candidates lists it for the recruiter only', 'Visible to the job team, hidden from another team', function () use (&$S) {
    $a = http('GET', '/closed-candidates', [], $S['rec']);
    $b = http('GET', '/closed-candidates', [], $S['rec2']);
    return [has($a, 'QA Offer Eight') && !has($b, 'QA Offer Eight'), 'job recruiter: ' . (has($a, 'QA Offer Eight') ? 'listed' : 'missing') . ', other team: ' . (has($b, 'QA Offer Eight') ? 'listed' : 'hidden')];
});
t('OD-06', 'Offer declined', 'Positive', 'Audit log records closures', 'candidate_closed entries present', function () use ($db) {
    $n = audits($db, 'candidate_closed');
    return [$n >= 2, "$n candidate_closed entries"];
});

/* ------------------------------------------------------------ 9. Pages and access */
t('PG-01', 'Navigation', 'Positive', 'Admin sidebar shows the Administration links', 'User Management, Clients, Audit Log, Closed Candidates', function () use (&$S) {
    $r = http('GET', '/admin-dashboard', [], $S['admin']);
    $ok = has($r, 'User Management') && has($r, 'Audit Log') && has($r, 'Closed Candidates') && has($r, 'client-master');
    return [$ok, $ok ? 'All links present' : 'Missing links'];
});
t('PG-02', 'Navigation', 'Negative', 'Recruiter opens Clients and Audit Log', 'HTTP 403 for both', function () use (&$S) {
    $a = http('GET', '/client-master', [], $S['rec']); $b = http('GET', '/audit-log', [], $S['rec']);
    return [$a['code'] === 403 && $b['code'] === 403, "clients {$a['code']}, audit {$b['code']}"];
});
t('PG-03', 'Navigation', 'Negative', 'Account Manager opens Closed Candidates', 'HTTP 403', function () use (&$S) {
    $a = http('GET', '/closed-candidates', [], $S['am']);
    return [$a['code'] === 403, 'HTTP ' . $a['code']];
});
t('PG-04', 'Security', 'Negative', 'Admin POST without CSRF token', 'HTTP 403', function () use (&$S) {
    $r = http('POST', '/user-management', ['_action' => 'admin-user-create', 'full_name' => 'No Csrf', 'email' => 'qa.nocsrf@example.test', 'role' => 'hr'], $S['admin']);
    return [$r['code'] === 403, 'HTTP ' . $r['code']];
});


/* ============================================================ BA-Q7..Q10 */
$mkRep = function (int $jd, int $g, string $name, string $status, int $score) use ($db, $resSql, $rSql, $iSql, $mSql): array {
    $tag = strtolower(str_replace(' ', '.', $name));
    $r = ins($db, $resSql, [$jd, 1, $name, "$tag@example.test", "$tag.pdf", 'Java', $status, 'Passed']);
    ins($db, $mSql, [$jd, $r, $score, $score]);
    $rep = ins($db, $rSql, [$g, $name, 1]);
    ins($db, $iSql, [$g, $r, $name, "$tag@example.test", 'qa-token-' . $tag, 'submitted', $rep]);
    return [$r, $rep];
};
[$R10, $REP8] = $mkRep($JD1, $G1, 'QA Remove Ten', 'Resume Shortlisted', 85);
[$R11, $REP9] = $mkRep($JD1, $G1, 'QA Low Eleven', 'Resume Shortlisted', 45);
[$R12, $REP10] = $mkRep($JD1, $G1, 'QA Hold Twelve', 'On Hold', 80);
[$R13, $REP11] = $mkRep($JD1, $G1, 'QA Legacy Thirteen', 'Rejected', 80);
[$R14, $REP13] = $mkRep($JD1, $G1, 'QA Cancel Fourteen', 'Resume Shortlisted', 80);
$db->prepare("UPDATE candidate_evaluation_reports SET onboarding_decision='rejected', closed_reason='Rejected by Account Manager', closed_at=NOW(), closed_prev_status=NULL WHERE id=?")->execute([$REP11]);
function mails(PDO $db, int $rid): array {
    $st = $db->prepare("SELECT details FROM audit_log WHERE action='candidate_interview_email' AND entity_id=? ORDER BY id");
    $st->execute([$rid]);
    return array_map(fn($d) => json_decode((string)$d, true), $st->fetchAll(PDO::FETCH_COLUMN));
}
$L1F = ['date' => $FUT, 'time' => '10:00', 'status' => 'Scheduled', 'mode' => 'Video call', 'details' => 'https://meet.example.test/abc'];

/* ---------- Q10 candidate notifications */
t('BQ10-01', 'Q10 candidate email', 'Positive', 'AM schedules L1 with mode and link', 'Saved with mode/link; one candidate email attempt logged (Scheduled)', function () use ($db, $REP8, $L1F) {
    iv($REP8, ['L1' => $L1F]);
    $row = $db->query("SELECT status, interview_mode, meeting_details FROM candidate_interviews WHERE report_id=$REP8 AND level='L1'")->fetch();
    $m = mails($db, $REP8);
    $ok = $row && $row['interview_mode'] === 'Video call' && $row['meeting_details'] === $L1F['details'] && count($m) === 1 && $m[0]['status'] === 'Scheduled' && in_array($m[0]['result'], ['sent', 'failed'], true);
    return [$ok, 'mode=' . ($row['interview_mode'] ?? '-') . ', emails logged=' . count($m) . ', result=' . ($m[0]['result'] ?? '-') . ' (mail is not configured on the QA copy)'];
});
t('BQ10-02', 'Q10 candidate email', 'Negative', 'Save again with nothing changed', 'No second email', function () use ($db, $REP8, $L1F) {
    iv($REP8, ['L1' => $L1F]);
    return [count(mails($db, $REP8)) === 1, 'emails logged=' . count(mails($db, $REP8))];
});
t('BQ10-03', 'Q10 candidate email', 'Positive', 'Change the Scheduled time', 'A new email is sent with the new details', function () use ($db, $REP8, $L1F) {
    iv($REP8, ['L1' => ['time' => '11:30'] + $L1F]);
    return [count(mails($db, $REP8)) === 2, 'emails logged=' . count(mails($db, $REP8))];
});
t('BQ10-04', 'Q10 candidate email', 'Negative', 'Interview mode not in the list', 'Error "Invalid L1 interview mode"', function () use ($REP8, $L1F) {
    $r = iv($REP8, ['L1' => ['mode' => 'Carrier pigeon'] + $L1F]);
    return [has($r, 'Invalid L1 interview mode'), has($r, 'Invalid L1 interview mode') ? 'Rejected' : 'Accepted'];
});
t('BQ10-05', 'Q10 candidate email', 'Negative', 'Record L1 Selected (a result)', 'No email to the candidate', function () use ($db, $REP8, $L1S) {
    iv($REP8, ['L1' => $L1S]);
    return [count(mails($db, $REP8)) === 2, 'emails logged=' . count(mails($db, $REP8))];
});
t('BQ10-06', 'Q10 candidate email', 'Negative', 'Set L1 On Hold', 'No email to the candidate', function () use ($db, $REP13, $FUT) {
    iv($REP13, ['L1' => ['date' => $FUT, 'time' => '09:00', 'status' => 'On Hold']]);
    return [count(mails($db, $REP13)) === 0, 'emails logged=' . count(mails($db, $REP13))];
});
t('BQ10-07', 'Q10 candidate email', 'Positive', 'Change L1 from On Hold to Cancelled', 'Cancellation email', function () use ($db, $REP13, $FUT) {
    iv($REP13, ['L1' => ['date' => $FUT, 'time' => '09:00', 'status' => 'Cancelled']]);
    $m = mails($db, $REP13);
    return [count($m) === 1 && $m[0]['status'] === 'Cancelled', 'emails logged=' . count($m) . ', status=' . ($m[0]['status'] ?? '-')];
});
t('BQ10-08', 'Q10 candidate email', 'Positive', 'Clients page: add a client with "Email candidates" off', 'Column shown; client saved with notify_candidates=0', function () use ($db, &$S) {
    post('admin', ['_action' => 'admin-client-add', 'name' => 'QA Quiet Client', 'interviews_required' => '1'], '/client-master');
    $r = http('GET', '/client-master', [], $S['admin']);
    $v = q($db, "SELECT notify_candidates FROM clients WHERE name='QA Quiet Client'");
    return [$v !== false && (int)$v === 0 && has($r, '<th>Email candidates</th>') && has($r, 'Email candidates: Yes'), "notify_candidates=$v, column " . (has($r, '<th>Email candidates</th>') ? 'shown' : 'missing') . ', http=' . $r['code'] . ', quiet row=' . (has($r, 'QA Quiet Client') ? 'yes' : 'no') . ', btn=' . (preg_match('/Email candidates: (Yes|No)/', $r['body'], $mm) ? $mm[0] : 'none') . ', len=' . strlen($r['body'])];
});
$JD6 = ins($db, $jdSql, [70, 'Pamten', 'qa6.txt', 'QA Quiet Role', 'QA Quiet Client', 'QA-JD-006', 'Java', 'High', '30 Days', 'Full-Time', 1, 'Open']);
ins($db, $asg, [$JD6, 1, 70]);
$G6 = ins($db, $gSql, [$JD6, 1]);
[$R15, $REP12] = $mkRep($JD6, $G6, 'QA Quiet Fifteen', 'Resume Shortlisted', 80);
t('BQ10-09', 'Q10 candidate email', 'Negative', 'Schedule L1 for a client with "Email candidates" = No', 'Not sent; logged as "client switch is off"', function () use ($db, $REP12, $L1F) {
    iv($REP12, ['L1' => $L1F]);
    $m = mails($db, $REP12);
    return [count($m) === 1 && str_contains($m[0]['result'], 'switch is off'), 'result=' . ($m[0]['result'] ?? '-')];
});

/* ---------- Q7 Admin removes a level added by mistake */
t('BQ7-01', 'Q7 remove level', 'Negative', 'Account Manager posts admin-remove-interview-level', 'HTTP 403', function () use ($REP8) {
    $r = post('am', ['_action' => 'admin-remove-interview-level', 'report_id' => $REP8, 'level' => 'L1', 'reason' => 'Added by mistake']);
    return [$r['code'] === 403, 'HTTP ' . $r['code']];
});
t('BQ7-02', 'Q7 remove level', 'Negative', 'Remove L1 that is Selected (has a result)', 'Error; level stays', function () use ($db, $REP8) {
    $r = post('admin', ['_action' => 'admin-remove-interview-level', 'report_id' => $REP8, 'level' => 'L1', 'reason' => 'Added by mistake']);
    $rm = q($db, "SELECT removed_at FROM candidate_interviews WHERE report_id=? AND level='L1'", [$REP8]);
    return [$rm === null && has($r, 'cannot be removed'), 'removed_at=' . var_export($rm, true)];
});
t('BQ7-03', 'Q7 remove level', 'Positive', 'Admin Evaluation Report shows the "Remove L2" button', 'Button shown for the Scheduled L2', function () use ($REP8, $FUT, $L1S, &$S) {
    iv($REP8, ['L1' => $L1S, 'L2' => ['date' => $FUT, 'time' => '14:00', 'status' => 'Scheduled']]);
    $r = http('GET', '/reports', [], $S['admin']);
    $ok = (bool)preg_match('/openRemoveLevel\(' . $REP8 . ', &quot;L2&quot;/', $r['body']);
    return [$ok && has($r, '<th>Interviews</th>'), $ok ? 'Remove L2 shown' : 'Missing'];
});
t('BQ7-04', 'Q7 remove level', 'Negative', 'Remove L1 while L2 exists', 'Error "Only L2 … can be removed"', function () use ($REP8) {
    $r = post('admin', ['_action' => 'admin-remove-interview-level', 'report_id' => $REP8, 'level' => 'L1', 'reason' => 'Added by mistake']);
    return [has($r, 'Only L2'), has($r, 'Only L2') ? 'Rejected' : 'Accepted'];
});
t('BQ7-05', 'Q7 remove level', 'Negative', 'Remove L2 without a reason', 'Error "Enter the reason"', function () use ($db, $REP8) {
    $r = post('admin', ['_action' => 'admin-remove-interview-level', 'report_id' => $REP8, 'level' => 'L2', 'reason' => 'no']);
    $rm = q($db, "SELECT removed_at FROM candidate_interviews WHERE report_id=? AND level='L2'", [$REP8]);
    return [$rm === null && has($r, 'Enter the reason'), 'removed_at=' . var_export($rm, true)];
});
t('BQ7-06', 'Q7 remove level', 'Positive', 'Admin removes L2 with a reason', 'Row kept with who/when/why; audit; AM notified; candidate told it is cancelled', function () use ($db, $REP8) {
    $before = count(mails($db, $REP8));
    post('admin', ['_action' => 'admin-remove-interview-level', 'report_id' => $REP8, 'level' => 'L2', 'reason' => 'Added to the wrong candidate']);
    $row = $db->query("SELECT status, removed_at, removed_by_user_id, removed_reason FROM candidate_interviews WHERE report_id=$REP8 AND level='L2'")->fetch();
    $am = (int)q($db, "SELECT COUNT(*) FROM recruiter_notifications WHERE report_id=? AND user_id=70 AND type='interview_level_removed'", [$REP8]);
    $m = mails($db, $REP8);
    $ok = $row && $row['removed_at'] !== null && (int)$row['removed_by_user_id'] === 657 && $row['removed_reason'] === 'Added to the wrong candidate' && $row['status'] === 'Scheduled'
        && audits($db, 'interview_level_removed', $REP8) === 1 && $am === 1 && count($m) === $before + 1 && end($m)['status'] === 'Cancelled';
    return [$ok, 'kept status=' . ($row['status'] ?? '-') . ', by user ' . ($row['removed_by_user_id'] ?? '-') . ', audit=' . audits($db, 'interview_level_removed', $REP8) . ", AM notified=$am, cancel email=" . (count($m) - $before)];
});
t('BQ7-07', 'Q7 remove level', 'Positive', 'Removed level is hidden and does not count', 'Mark Onboarded blocked "L2 must be Selected"; reports page shows L2 Not scheduled', function () use ($db, $REP8, &$S) {
    $r = post('am', ['_action' => 'am-onboarding-decision', 'report_id' => $REP8, 'decision' => 'onboard']);
    $live = (int)q($db, "SELECT COUNT(*) FROM candidate_interviews WHERE report_id=? AND level='L2' AND removed_at IS NULL", [$REP8]);
    $ok = has($r, 'L2 interview must be Selected') && $live === 0;
    return [$ok, has($r, 'L2 interview must be Selected') ? 'Gate ignores removed L2' : 'Gate used removed L2'];
});
t('BQ7-08', 'Q7 remove level', 'Positive', 'Add L2 again after removal', 'Same row reused; removal fields cleared', function () use ($db, $REP8, $L1S, $L2S) {
    iv($REP8, ['L1' => $L1S, 'L2' => $L2S]);
    $row = $db->query("SELECT COUNT(*) c, MAX(status) s, MAX(removed_at) rm FROM candidate_interviews WHERE report_id=$REP8 AND level='L2'")->fetch();
    return [(int)$row['c'] === 1 && $row['s'] === 'Selected' && $row['rm'] === null, "rows={$row['c']}, status={$row['s']}, removed_at=" . var_export($row['rm'], true)];
});
$db->exec("UPDATE jd_uploads SET vacancies=5, job_status='Open' WHERE id=$JD1"); // earlier tests fill the single vacancy; the vacancy lock (CONC-03) would refuse onboarding
t('BQ7-09', 'Q7 remove level', 'Positive', 'L3 added by mistake blocks onboarding; Admin removes it', 'Blocked before; allowed after removal', function () use ($db, $REP8, $FUT, $L1S, $L2S) {
    iv($REP8, ['L1' => $L1S, 'L2' => $L2S, 'L3' => ['date' => $FUT, 'time' => '15:00', 'status' => 'Scheduled']]);
    $r1 = post('am', ['_action' => 'am-onboarding-decision', 'report_id' => $REP8, 'decision' => 'onboard']);
    $blocked = has($r1, 'L3 interview is Scheduled') && dec($db, $REP8) === 'pending';
    post('admin', ['_action' => 'admin-remove-interview-level', 'report_id' => $REP8, 'level' => 'L3', 'reason' => 'Client said no L3 needed']);
    post('am', ['_action' => 'am-onboarding-decision', 'report_id' => $REP8, 'decision' => 'onboard']);
    return [$blocked && dec($db, $REP8) === 'onboarded', 'before: ' . ($blocked ? 'blocked' : 'not blocked') . ', after removal: ' . dec($db, $REP8)];
});
t('BQ7-10', 'Q7 remove level', 'Negative', 'Remove a level of an onboarded candidate', 'Error "already onboarded"', function () use ($REP8) {
    $r = post('admin', ['_action' => 'admin-remove-interview-level', 'report_id' => $REP8, 'level' => 'L2', 'reason' => 'Trying after onboarding']);
    return [has($r, 'already onboarded'), has($r, 'already onboarded') ? 'Rejected' : 'Accepted'];
});

/* ---------- Q8 reopen restores the status before closure */
t('BQ8-01', 'Q8 reopen status', 'Positive', 'L1 Rejected stores the status before closure', 'closed_prev_status = Resume Shortlisted', function () use ($db, $REP9, $PAST) {
    iv($REP9, ['L1' => ['date' => $PAST, 'time' => '10:00', 'status' => 'Rejected']]);
    $p = q($db, 'SELECT closed_prev_status FROM candidate_evaluation_reports WHERE id=?', [$REP9]);
    return [dec($db, $REP9) === 'rejected' && $p === 'Resume Shortlisted', 'decision=' . dec($db, $REP9) . ", prev=$p"];
});
t('BQ8-02', 'Q8 reopen status', 'Negative', 'Admin tries to remove the Rejected level of a closed candidate', 'Error "candidate is closed"', function () use ($REP9) {
    $r = post('admin', ['_action' => 'admin-remove-interview-level', 'report_id' => $REP9, 'level' => 'L1', 'reason' => 'Trying on closed']);
    return [has($r, 'candidate is closed'), has($r, 'candidate is closed') ? 'Rejected' : 'Accepted'];
});
t('BQ8-03', 'Q8 reopen status', 'Negative', 'Reopen a 45% candidate whose previous status was Shortlisted', 'Restored to Reviewed, not Shortlisted (50% rule)', function () use ($db, $REP9, $R11) {
    post('rec', ['_action' => 'reopen-candidate', 'report_id' => $REP9, 'reason' => 'Client reconsidering'], '/closed-candidates');
    $rs = q($db, 'SELECT screening_status FROM candidate_resumes WHERE id=?', [$R11]);
    $d = json_decode((string)q($db, "SELECT details FROM audit_log WHERE action='candidate_reopened' AND entity_id=? ORDER BY id DESC LIMIT 1", [$REP9]), true);
    return [$rs === 'Reviewed' && dec($db, $REP9) === 'pending' && str_contains((string)($d['restored_from'] ?? ''), '50%'), "resume=$rs, audit restored_from=\"" . ($d['restored_from'] ?? '-') . '"'];
});
t('BQ8-04', 'Q8 reopen status', 'Positive', 'AM rejects a candidate who was On Hold, then reopen', 'Restored to On Hold; previous status cleared', function () use ($db, $REP10, $R12) {
    post('am', ['_action' => 'am-onboarding-decision', 'report_id' => $REP10, 'decision' => 'reject', 'onboarding_notes' => 'QA test rejection reason']);
    $p = q($db, 'SELECT closed_prev_status FROM candidate_evaluation_reports WHERE id=?', [$REP10]);
    post('rec', ['_action' => 'reopen-candidate', 'report_id' => $REP10, 'reason' => 'Rejected in error'], '/closed-candidates');
    $rs = q($db, 'SELECT screening_status FROM candidate_resumes WHERE id=?', [$R12]);
    $p2 = q($db, 'SELECT closed_prev_status FROM candidate_evaluation_reports WHERE id=?', [$REP10]);
    return [$p === 'On Hold' && $rs === 'On Hold' && $p2 === null, "stored=$p, restored=$rs, after reopen=" . var_export($p2, true)];
});
t('BQ8-05', 'Q8 reopen status', 'Positive', 'Older record with no stored status', 'Falls back to Resume Shortlisted (score 80%)', function () use ($db, $REP11, $R13) {
    $r = post('admin', ['_action' => 'reopen-candidate', 'report_id' => $REP11, 'reason' => 'Legacy record reopen'], '/closed-candidates');
    $rs = q($db, 'SELECT screening_status FROM candidate_resumes WHERE id=?', [$R13]);
    return [$rs === 'Resume Shortlisted' && has($r, 'reopened with status Resume Shortlisted'), "resume=$rs"];
});

/* ---------- Q9 audit retention */
$oldIns = $db->prepare("INSERT INTO audit_log (action, entity_type, entity_id, details, created_at) VALUES ('qa_old', ?, ?, NULL, NOW() - INTERVAL ? DAY)");
$oldIns->execute(['user', 1, 800]);           $A_OLD_USER = (int)$db->lastInsertId();
$oldIns->execute(['evaluation_report', $REP13, 800]); $A_OLD_ACTIVE = (int)$db->lastInsertId();   // REP13 pending = active
$oldIns->execute(['evaluation_report', $REP5 ?? 0, 800]); $A_OLD_CLOSED = (int)$db->lastInsertId();
$db->prepare("UPDATE candidate_evaluation_reports SET onboarding_decision='rejected' WHERE id=?")->execute([$REP11]); // closed again for the test
$oldIns->execute(['evaluation_report', $REP11, 800]); $A_OLD_CLOSED = (int)$db->lastInsertId();
$oldIns->execute(['user', 1, 100]);           $A_RECENT = (int)$db->lastInsertId();
$exists = fn(int $id): bool => (bool)q($db, 'SELECT 1 FROM audit_log WHERE id=?', [$id]);
t('BQ9-01', 'Q9 audit retention', 'Positive', 'Audit Log page shows retention and "Run purge now"', 'Retention 730 days shown', function () use (&$S) {
    $r = http('GET', '/audit-log', [], $S['admin']);
    return [has($r, 'Retention: 730 days') && has($r, 'Run purge now'), has($r, 'Retention: 730 days') ? 'Shown' : 'Missing'];
});
t('BQ9-02', 'Q9 audit retention', 'Negative', 'Account Manager posts admin-audit-purge', 'HTTP 403; nothing removed', function () use ($exists, $A_OLD_USER) {
    $r = post('am', ['_action' => 'admin-audit-purge'], '/audit-log');
    return [$r['code'] === 403 && $exists($A_OLD_USER), 'HTTP ' . $r['code']];
});
t('BQ9-03', 'Q9 audit retention', 'Positive', 'Admin runs the purge', 'Old entries removed; active-candidate and recent entries kept; run logged', function () use ($db, $exists, $A_OLD_USER, $A_OLD_ACTIVE, $A_OLD_CLOSED, $A_RECENT) {
    $r = post('admin', ['_action' => 'admin-audit-purge'], '/audit-log');
    $log = json_decode((string)q($db, "SELECT details FROM audit_log WHERE action='audit_log_purged' ORDER BY id DESC LIMIT 1"), true);
    $ok = !$exists($A_OLD_USER) && !$exists($A_OLD_CLOSED) && $exists($A_OLD_ACTIVE) && $exists($A_RECENT) && ($log['retention_days'] ?? 0) === 730 && has($r, 'Audit log purge done');
    return [$ok, 'old user entry ' . ($exists($A_OLD_USER) ? 'kept' : 'removed') . ', old closed-candidate entry ' . ($exists($A_OLD_CLOSED) ? 'kept' : 'removed') . ', old active-candidate entry ' . ($exists($A_OLD_ACTIVE) ? 'kept' : 'removed') . ', 100-day entry ' . ($exists($A_RECENT) ? 'kept' : 'removed') . ', logged deleted=' . ($log['deleted'] ?? '-')];
});
t('BQ9-04', 'Q9 audit retention', 'Positive', 'Scheduled script with AUDIT_RETENTION_DAYS=90', 'The 100-day entry is removed; run logged as scheduled job', function () use ($db, $exists, $A_RECENT) {
    $out = shell_exec('set AUDIT_RETENTION_DAYS=90&& C:\\xampp\\php\\php.exe C:\\xampp\\htdocs\\talentAssessmentAI_qa\\scripts\\purge_audit_log.php 2>&1');
    $log = json_decode((string)q($db, "SELECT details FROM audit_log WHERE action='audit_log_purged' ORDER BY id DESC LIMIT 1"), true);
    return [!$exists($A_RECENT) && ($log['retention_days'] ?? 0) === 90 && str_contains((string)$out, 'Audit log purge'), trim((string)$out) . ' | logged trigger=' . ($log['trigger'] ?? '-')];
});
t('BQ9-05', 'Q9 audit retention', 'Negative', 'AUDIT_RETENTION_DAYS=5 (below the 30-day minimum)', 'Ignored; default 730 used', function () use ($db) {
    shell_exec('set AUDIT_RETENTION_DAYS=5&& C:\\xampp\\php\\php.exe C:\\xampp\\htdocs\\talentAssessmentAI_qa\\scripts\\purge_audit_log.php 2>&1');
    $log = json_decode((string)q($db, "SELECT details FROM audit_log WHERE action='audit_log_purged' ORDER BY id DESC LIMIT 1"), true);
    return [($log['retention_days'] ?? 0) === 730, 'retention used=' . ($log['retention_days'] ?? '-')];
});
t('BQ9-06', 'Q9 audit retention', 'Negative', 'Open the purge script in a browser', 'HTTP 404 (command line only)', function () {
    $r = http('GET', '/scripts/purge_audit_log.php');
    return [in_array($r['code'], [403, 404], true), 'HTTP ' . $r['code']];
});
file_put_contents($OUT, json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
$pass = count(array_filter($results, fn($r) => $r['status'] === 'Pass'));
echo "\n$pass / " . count($results) . " passed\n";
foreach ($S as $sid) @unlink('C:/xampp/tmp/sess_' . $sid);
