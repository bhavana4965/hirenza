<?php
// Group E tests: php tests.php <BASE_URL> <DB_NAME>
// Creates its own tagged fixtures (fixe.*@example.test, "FIXE ..." names). Never changes shared accounts' passwords,
// roles, status or session versions: every account that is changed is a fixture created here.
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_fixe', '/');
$DBN = $argv[2] ?? 'hz_fixe';
$db = new PDO("mysql:host=localhost;dbname=$DBN;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
const SESS_DIR = 'C:/xampp/tmp';
$TAG = 'fixe' . substr(bin2hex(random_bytes(3)), 0, 6);
$JAR_DIR = sys_get_temp_dir() . '/' . $TAG;
clearstatcache();
$LOG_START = (int)@filesize('C:/xampp/apache/logs/error.log');
@mkdir($JAR_DIR, 0777, true);

/* ------------------------------------------------------------ helpers */
function ins(PDO $db, string $sql, array $p): int { $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(PDO $db, string $sql, array $p = []) { $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
function sv(PDO $db, int $uid): int { return (int)q($db, 'SELECT session_version FROM users WHERE id=?', [$uid]); }
/** Write a session file the way login stores it (user, csrf, last_activity, session_version). */
function mksess(PDO $db, int $uid, string $sid, array $extra = [], ?int $lastActivity = null, bool $withVersion = true): void {
    $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']],
        'csrf' => 'fixe-csrf-' . $sid, 'last_activity' => $lastActivity ?? time()];
    if ($withVersion) $data['session_version'] = (int)($u['session_version'] ?? 0);
    $data = $extra + $data;
    $s = '';
    foreach ($data as $k => $v) $s .= $k . '|' . serialize($v);
    file_put_contents(SESS_DIR . '/sess_' . $sid, $s);
}
function sessfile(string $sid): string { return (string)@file_get_contents(SESS_DIR . '/sess_' . $sid); }
function http(string $method, string $path, array $o = []): array {
    global $BASE;
    $url = str_starts_with($path, 'http') ? $path : $BASE . $path;
    $ch = curl_init($url);
    $hdrs = [];
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => $o['follow'] ?? false, CURLOPT_TIMEOUT => 120, CURLOPT_ENCODING => '',
        CURLOPT_HEADERFUNCTION => function ($ch, $h) use (&$hdrs) { $hdrs[] = trim($h); return strlen($h); }];
    if (!empty($o['sid'])) $opt[CURLOPT_COOKIE] = 'PHPSESSID=' . $o['sid'];
    if (!empty($o['jar'])) { $opt[CURLOPT_COOKIEJAR] = $o['jar']; $opt[CURLOPT_COOKIEFILE] = $o['jar']; }
    if (!empty($o['headers'])) $opt[CURLOPT_HTTPHEADER] = $o['headers'];
    if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = $o['raw'] ?? http_build_query($o['post'] ?? []); }
    curl_setopt_array($ch, $opt);
    $body = (string)curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return ['code' => (int)$info['http_code'], 'body' => $body, 'url' => (string)$info['url'], 'loc' => (string)($info['redirect_url'] ?? ''), 'headers' => $hdrs];
}
function post(string $sid, string $path, array $data, array $o = []): array { return http('POST', $path, $o + ['sid' => $sid, 'post' => $data + ['_csrf' => 'fixe-csrf-' . $sid]]); }
function get(string $sid, string $path, array $o = []): array { return http('GET', $path, $o + ['sid' => $sid]); }
/** Session id after a response that may have regenerated it (as a browser would follow Set-Cookie). */
function newsid(array $r, string $old): string {
    $id = $old;
    foreach ($r['headers'] as $h) if (preg_match('/^Set-Cookie:\s*PHPSESSID=([^;]+)/i', $h, $m) && $m[1] !== 'deleted') $id = $m[1];
    return $id;
}
function has(array $r, string $needle): bool { return stripos($r['body'], $needle) !== false; }
function csrf_from(string $html): string { return preg_match('/name="_csrf" value="([^"]+)"/', $html, $m) ? html_entity_decode($m[1]) : ''; }
$pass = 0; $fail = 0;
function t(string $id, string $title, callable $fn): void {
    global $pass, $fail;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage() . ' @' . $e->getLine(); }
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS' : 'FAIL') . " $id $title | $actual\n";
}
function sid(string $s): string { global $TAG; return preg_replace('/[^a-z0-9]/i', '', $TAG . $s); }

/* ------------------------------------------------------------ fixtures */
$uSql = 'INSERT INTO users (email, hashed_password, full_name, organization_name, role, must_reset_password, is_active, email_verified_at) VALUES (?,?,?,?,?,0,1,NOW())';
$PW = 'Fixe!Pass2026x';
$mk = function (string $n, string $role, string $org = 'PamTen', ?string $pw = null) use ($db, $uSql, $TAG, $PW): int {
    return ins($db, $uSql, ["$TAG.$n@example.test", password_hash($pw ?? $PW, PASSWORD_BCRYPT), "FIXE $role $n", $org, $role]);
};
$C1 = $mk('1', 'candidate', '');
$C2 = $mk('2', 'candidate', '', 'abc123');          // legacy weak password: must keep working
$R1 = $mk('3', 'recruiter');                         // password change / two sessions
$R2 = $mk('4', 'recruiter');                         // deactivate / reactivate
$R3 = $mk('5', 'recruiter');                         // role change
$R4 = $mk('6', 'recruiter');                         // admin reset
$R5 = $mk('7', 'recruiter');                         // forgot password reset
$R6 = $mk('8', 'recruiter');                         // fixation login
$A2 = $mk('9', 'admin');                             // CLI reset (removed at the end)
$c1Email = "$TAG.1@example.test";

$JD = ins($db, 'INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
    [70, 'Pamten', 'fixe.txt', 'FIXE Java Developer', 'PamTen', 'FIXE-' . strtoupper(substr($TAG, 4)), "Java, Spring, SQL", 'Medium', '30 Days', 'Full-Time', 1, 'Open']);
ins($db, 'INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)', [$JD, 1, 70]);
$questions = json_encode(['duration_minutes' => 30, 'questions' => [['type' => 'MCQ', 'question' => 'FIXE Q1?', 'options' => ['A', 'B'], 'answer' => 'A', 'points' => 1]]]);
$G = ins($db, "INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,1,1,'Medium','MCQ',?)", [$JD, $questions]);
$resSql = 'INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status) VALUES (?,?,?,?,?,?,?,?)';
$RES_NOMAIL = ins($db, $resSql, [$JD, 1, 'FIXE No Email', '', 'fixe-nomail.pdf', 'Java Spring SQL developer with ten years experience', 'Resume Shortlisted', 'Not Started']);
$RES_MAIL = ins($db, $resSql, [$JD, 1, 'FIXE With Email', "$TAG.res@example.test", 'fixe-mail.pdf', 'Java Spring SQL developer', 'Resume Shortlisted', 'Not Started']);
foreach ([$RES_NOMAIL, $RES_MAIL] as $rid) ins($db, "INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,matched_skills,skill_gaps) VALUES (?,?,80,80,'[]','[]')", [$JD, $rid]);
$iSql = "INSERT INTO assessment_invitations (assessment_generation_id,candidate_resume_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id,created_at,expires_at,started_at) VALUES (?,?,?,?,?,'pending',0,'link_ready',30,1,?,?,?)";
$tok = fn(string $s): string => "fixe-$s-" . bin2hex(random_bytes(8));
$T_OLD = $tok('old');       $INV_OLD = ins($db, $iSql, [$G, null, 'FIXE Old Link', "$TAG.old@example.test", $T_OLD, date('Y-m-d H:i:s', time() - 90 * 86400), null, null]);
$T_PAST = $tok('past');     $INV_PAST = ins($db, $iSql, [$G, null, 'FIXE Past Expiry', "$TAG.past@example.test", $T_PAST, date('Y-m-d H:i:s', time() - 20 * 86400), date('Y-m-d H:i:s', time() - 6 * 86400), null]);
$T_FRESH = $tok('fresh');   $INV_FRESH = ins($db, $iSql, [$G, null, 'FIXE Fresh', "$TAG.fresh@example.test", $T_FRESH, date('Y-m-d H:i:s'), null, date('Y-m-d H:i:s')]); // CAND-06: started, so the link opens the test page directly
$T_STARTED = $tok('start'); $INV_STARTED = ins($db, $iSql, [$G, null, 'FIXE Started', "$TAG.st@example.test", $T_STARTED, date('Y-m-d H:i:s', time() - 20 * 86400), date('Y-m-d H:i:s', time() - 6 * 86400), date('Y-m-d H:i:s', time() - 600)]);
$T_CK = $tok('ck');         $INV_CK = ins($db, $iSql, [$G, null, 'FIXE Cookies', "$TAG.ck@example.test", $T_CK, date('Y-m-d H:i:s'), null, date('Y-m-d H:i:s')]); // CAND-06: started, so the link opens the test page directly
$T_LOCK = $tok('lock');     $INV_LOCK = ins($db, $iSql, [$G, null, 'FIXE Lock', "$TAG.lock@example.test", $T_LOCK, date('Y-m-d H:i:s'), null, null]);
$T_LOCK2 = $tok('lock2'); $INV_LOCK2 = ins($db, $iSql, [$G, null, 'FIXE Lock Two', "$TAG.lock2@example.test", $T_LOCK2, date('Y-m-d H:i:s'), null, date('Y-m-d H:i:s')]); // CAND-06: started, so the link opens the test page directly
$T_LEG = $tok('leg');       $INV_LEG = ins($db, $iSql, [$G, null, 'FIXE Legacy NoMail', "resume999999@assessment.local", $T_LEG, date('Y-m-d H:i:s'), null, null]);
$T_MIG = $tok('mig');       $INV_MIG = ins($db, $iSql, [$G, null, 'FIXE Migration', "$TAG.mig@example.test", $T_MIG, date('Y-m-d H:i:s', time() - 30 * 86400), null, null]);

$S = ['admin' => sid('adm'), 'rec' => sid('rec'), 'rec2' => sid('rec2'), 'cand' => sid('cand')];
mksess($db, 657, $S['admin']);
mksess($db, 1, $S['rec'], ['assessment_id' => $G, 'source_id' => $JD, 'source_role' => 'FIXE Java Developer']);
mksess($db, 699, $S['rec2']);
mksess($db, $C1, $S['cand']);

/* login through the real form with a cookie jar; returns [response, jar] */
function login(string $email, string $pw, string $jar, ?string $plantSid = null): array {
    $o = ['jar' => $jar];
    if ($plantSid) { file_put_contents($jar, "localhost\tFALSE\t/\tFALSE\t0\tPHPSESSID\t$plantSid\n"); }
    $g = http('GET', '/login', $o);
    $r = http('POST', '/login', $o + ['post' => ['_action' => 'login', 'email' => $email, 'password' => $pw, '_csrf' => csrf_from($g['body'])]]);
    return $r;
}
function jar_sid(string $jar): string { return preg_match('/PHPSESSID\t(\S+)/', (string)@file_get_contents($jar), $m) ? $m[1] : ''; }

/* ------------------------------------------------------------ CONC-11 */
t('CONC-11', 'Planted session id is replaced at sign-in', function () use ($JAR_DIR, $TAG) {
    $jar = "$JAR_DIR/fix.txt"; $planted = sid('planted01');
    $r = login("$TAG.8@example.test", 'Fix!e', $jar, $planted); // wrong password first: no sign-in
    $r = login("$TAG.8@example.test", 'Fixe!Pass2026x', $jar, $planted);
    $new = jar_sid($jar);
    $old = get($planted, '/dashboard');
    $ok = $r['code'] === 302 && str_contains($r['loc'], '/dashboard') && $new !== '' && $new !== $planted && $old['code'] === 302 && str_contains($old['loc'], '/login');
    return [$ok, "login={$r['code']}->" . basename($r['loc']) . ", new id differs=" . ($new !== $planted ? 'yes' : 'no') . ", planted id GET /dashboard={$old['code']}->" . basename($old['loc'])];
});
t('CONC-11', 'Signed-in session (new id) works and has a fresh CSRF token', function () use ($JAR_DIR) {
    $jar = "$JAR_DIR/fix.txt";
    $d = http('GET', '/dashboard', ['jar' => $jar]);
    $f = sessfile(jar_sid($jar));
    $ok = $d['code'] === 200 && !str_contains($f, 'csrf|s:0') && preg_match('/session_version\|i:\d+;/', $f) === 1;
    return [$ok, "GET /dashboard={$d['code']}, session stores session_version=" . (preg_match('/session_version\|i:(\d+);/', $f, $m) ? $m[1] : 'none')];
});

/* ------------------------------------------------------------ CONC-12 */
t('CONC-12', 'Password change keeps this session, ends the other session', function () use ($db, $R1, $TAG, $PW) {
    $a = sid('r1a'); $b = sid('r1b');
    mksess($db, $R1, $a); mksess($db, $R1, $b);
    $new = 'Fixe!Changed2026y';
    $r = post($a, '/change-password', ['_action' => 'change-password', 'current_password' => $PW, 'new_password' => $new, 'confirm_password' => $new]);
    $a2 = newsid($r, $a);
    $oldIdDead = get($a, '/dashboard')['code'] === 302;
    $aDash = get($a2, '/dashboard'); $bDash = get($b, '/dashboard'); $bLogin = get($b, '/login');
    $ok = has($r, 'Password changed successfully') && $a2 !== $a && $oldIdDead && $aDash['code'] === 200 && $bDash['code'] === 302 && str_contains($bDash['loc'], '/login') && has($bLogin, 'Your session ended; sign in again') && sv($db, $R1) === 1;
    return [$ok, "change ok=" . (has($r, 'Password changed successfully') ? 'yes' : 'no') . ", same session={$aDash['code']}, other session={$bDash['code']}->" . basename($bDash['loc']) . ', message=' . (has($bLogin, 'Your session ended') ? 'shown' : 'missing') . ', version=' . sv($db, $R1)];
});
t('CONC-12', 'Deactivate then reactivate: the old session does not resume', function () use ($db, $R2, $S) {
    $old = sid('r2old'); mksess($db, $R2, $old);
    post($S['admin'], '/user-management', ['_action' => 'admin-user-active', 'user_id' => $R2, 'active' => '0']);
    post($S['admin'], '/user-management', ['_action' => 'admin-user-active', 'user_id' => $R2, 'active' => '1']);
    $d = get($old, '/dashboard');
    $fresh = sid('r2new'); mksess($db, $R2, $fresh);
    $d2 = get($fresh, '/dashboard');
    $ok = $d['code'] === 302 && str_contains($d['loc'], '/login') && (int)q($db, 'SELECT is_active FROM users WHERE id=?', [$R2]) === 1 && $d2['code'] === 200;
    return [$ok, "old session={$d['code']}->" . basename($d['loc']) . ", new sign-in session={$d2['code']}, version=" . sv($db, $R2)];
});
t('CONC-12', 'Role change and Admin password reset end the user\'s sessions', function () use ($db, $R3, $R4, $S) {
    $s3 = sid('r3'); mksess($db, $R3, $s3); $s4 = sid('r4'); mksess($db, $R4, $s4);
    post($S['admin'], '/user-management', ['_action' => 'admin-user-role', 'user_id' => $R3, 'role' => 'hr']);
    $rr = post($S['admin'], '/user-management', ['_action' => 'admin-user-reset-password', 'user_id' => $R4], ['follow' => true]);
    $d3 = get($s3, '/dashboard', ['follow' => true]); $d4 = get($s4, '/dashboard', ['follow' => true]);
    $adminOk = get($S['admin'], '/user-management')['code'] === 200;
    $ok = str_contains($d3['url'], '/login') && has($d3, 'Your session ended') && str_contains($d4['url'], '/login') && has($d4, 'Your session ended') && $adminOk;
    return [$ok, "role-changed user ends at " . basename($d3['url']) . ", reset user ends at " . basename($d4['url']) . ", admin still signed in=" . ($adminOk ? 'yes' : 'no')];
});
t('CONC-12', 'Forgot-password reset ends existing sessions', function () use ($db, $R5, $TAG) {
    $live = sid('r5live'); mksess($db, $R5, $live);
    $anon = sid('r5anon');
    file_put_contents(SESS_DIR . '/sess_' . $anon, 'csrf|' . serialize('fixe-csrf-' . $anon) . 'pw_reset|' . serialize(['user_id' => $R5, 'email' => "$TAG.7@example.test", 'full_name' => 'FIXE', 'otp_hash' => 'x', 'expires_at' => time() + 600, 'attempts' => 0, 'verified' => true]));
    $new = 'Fixe!Forgot2026z';
    $r = post($anon, '/forgot', ['_action' => 'forgot-set-password', 'new_password' => $new, 'confirm_password' => $new]);
    $d = get($live, '/dashboard');
    $hash = (string)q($db, 'SELECT hashed_password FROM users WHERE id=?', [$R5]);
    $ok = password_verify($new, $hash) && $d['code'] === 302 && str_contains($d['loc'], '/login');
    return [$ok, 'password set=' . (password_verify($new, $hash) ? 'yes' : 'no') . ", old session={$d['code']}->" . basename($d['loc'])];
});
t('CONC-12', 'CLI Admin password reset bumps the session version', function () use ($db, $A2, $TAG, $BASE) {
    $dir = 'C:/xampp/htdocs/' . basename(parse_url($BASE, PHP_URL_PATH));
    $before = sv($db, $A2);
    $out = shell_exec('C:/xampp/php/php.exe ' . escapeshellarg("$dir/scripts/reset_admin_password.php") . ' ' . escapeshellarg("$TAG.9@example.test") . ' 2>&1');
    $temp = preg_match('/^\s{4}(\S+)\s*$/m', (string)$out, $m) ? $m[1] : '';
    $policy = strlen($temp) >= 12 && preg_match('/[A-Z]/', $temp) && preg_match('/[a-z]/', $temp) && preg_match('/[0-9]/', $temp) && preg_match('/[^A-Za-z0-9]/', $temp);
    $after = sv($db, $A2);
    return [$after === $before + 1 && $policy, "version $before -> $after, temp password meets policy=" . ($policy ? 'yes' : 'no')];
});
t('CONC-12', 'Session without a stored version (from before the update) keeps working', function () use ($db, $S) {
    $legacy = sid('legacy'); mksess($db, 1, $legacy, [], null, false);
    $d = get($legacy, '/dashboard');
    return [$d['code'] === 200, "GET /dashboard={$d['code']}"];
});

/* ------------------------------------------------------------ CAND-05 */
t('CAND-05', 'Candidate GET on staff pages is redirected to the candidate dashboard', function () use ($S) {
    $res = [];
    $ok = true;
    foreach (['/dashboard', '/generate', '/match', '/assessment', '/reports', '/notifications', '/opportunities', '/user-management'] as $p) {
        $r = get($S['cand'], $p);
        $good = $r['code'] === 302 && str_contains($r['loc'], '/candidate-dashboard');
        $ok = $ok && $good;
        $res[] = basename($p) . '=' . $r['code'];
    }
    return [$ok, implode(' ', $res)];
});
t('CAND-05', 'Candidate POST to staff actions gets HTTP 403', function () use ($S) {
    $a = post($S['cand'], '/assessment', ['_action' => 'invite', 'candidate_emails' => 'x@example.test']);
    $b = post($S['cand'], '/reports', ['_action' => 'mark-reports-selected', 'report_ids' => [1]]);
    $c = post($S['cand'], '/candidate-dashboard', ['_action' => 'generate-assessment']);
    return [$a['code'] === 403 && $b['code'] === 403 && $c['code'] === 403, "invite={$a['code']} mark-selected={$b['code']} generate={$c['code']}"];
});
t('CAND-05', 'Candidate pages still work for candidates', function () use ($S) {
    $res = []; $ok = true;
    foreach (['/candidate-dashboard', '/candidate-assessments', '/candidate-reports', '/profile', '/change-password'] as $p) {
        $r = get($S['cand'], $p); $ok = $ok && $r['code'] === 200; $res[] = basename($p) . '=' . $r['code'];
    }
    $pr = post($S['cand'], '/profile', ['_action' => 'profile', 'full_name' => 'FIXE candidate 1']);
    $ok = $ok && $pr['code'] === 200 && has($pr, 'Profile updated');
    return [$ok, implode(' ', $res) . " profile-save={$pr['code']}"];
});
t('CAND-05', 'Staff do not land on candidate-only pages', function () use ($S) {
    $r = get($S['rec'], '/candidate-dashboard'); $a = get($S['admin'], '/candidate-assessments');
    $ok = $r['code'] === 302 && str_contains($r['loc'], '/dashboard') && !str_contains($r['loc'], 'candidate') && $a['code'] === 302 && str_contains($a['loc'], '/admin-dashboard');
    return [$ok, "recruiter={$r['code']}->" . basename($r['loc']) . " admin={$a['code']}->" . basename($a['loc'])];
});

/* ------------------------------------------------------------ CAND-13 */
t('CAND-13', 'Register refuses weak passwords (6 chars; 11-char complex)', function () use ($db, $TAG) {
    $msgs = [];
    foreach (['aaaaaa', 'Abcdefg1!xy'] as $i => $pw) {
        $em = "$TAG.weak$i@example.test";
        $r = http('POST', '/register', ['jar' => sys_get_temp_dir() . "/$TAG-reg$i.txt", 'post' => ['_action' => 'register', 'email' => $em, 'full_name' => 'FIXE Weak', 'password' => $pw, 'confirm_password' => $pw, '_csrf' => csrf_from(http('GET', '/register', ['jar' => sys_get_temp_dir() . "/$TAG-reg$i.txt"])['body'])]]);
        $msgs[] = (has($r, 'at least 12 characters') ? 'refused' : 'NOT refused') . '/' . (q($db, 'SELECT COUNT(*) FROM users WHERE email=?', [$em]) ? 'created' : 'none');
    }
    return [$msgs === ['refused/none', 'refused/none'], implode(', ', $msgs)];
});
t('CAND-13', 'Register accepts a 12-character password with all classes; form shows the rule and Confirm password', function () use ($db, $TAG) {
    $jar = sys_get_temp_dir() . "/$TAG-regok.txt";
    $g = http('GET', '/register', ['jar' => $jar]);
    $em = "$TAG.strong@example.test"; $pw = 'Abcdefgh1!xy';
    $r = http('POST', '/register', ['jar' => $jar, 'post' => ['_action' => 'register', 'email' => $em, 'full_name' => 'FIXE Strong', 'password' => $pw, 'confirm_password' => $pw, '_csrf' => csrf_from($g['body'])]]);
    $made = (int)q($db, 'SELECT COUNT(*) FROM users WHERE email=?', [$em]);
    $ok = $made === 1 && has($g, 'Use at least 12 characters, including an upper-case letter') && has($g, 'registerConfirm');
    return [$ok, "created=$made, hint shown=" . (has($g, 'Use at least 12 characters') ? 'yes' : 'no') . ', confirm field=' . (has($g, 'registerConfirm') ? 'yes' : 'no')];
});
t('CAND-13', 'Change password and forgot/reset use the same 12-character rule', function () use ($db, $C1, $PW) {
    $s = sid('c1pw'); mksess($db, $C1, $s);
    $r = post($s, '/change-password', ['_action' => 'change-password', 'current_password' => $PW, 'new_password' => 'Short1!abc', 'confirm_password' => 'Short1!abc']);
    $page = get($s, '/change-password');
    $anon = sid('c1forgot');
    file_put_contents(SESS_DIR . '/sess_' . $anon, 'csrf|' . serialize('fixe-csrf-' . $anon) . 'pw_reset|' . serialize(['user_id' => $C1, 'email' => 'x', 'full_name' => 'FIXE', 'otp_hash' => 'x', 'expires_at' => time() + 600, 'attempts' => 0, 'verified' => true]));
    $f = post($anon, '/forgot', ['_action' => 'forgot-set-password', 'new_password' => 'abcdef', 'confirm_password' => 'abcdef']);
    $stillOld = password_verify($PW, (string)q($db, 'SELECT hashed_password FROM users WHERE id=?', [$C1]));
    $ok = has($r, 'at least 12 characters') && has($page, 'At least 12 characters long') && !has($page, '16 characters') && has($f, 'at least 12 characters') && $stillOld;
    return [$ok, 'change refused=' . (has($r, 'at least 12 characters') ? 'yes' : 'no') . ', checklist says 12=' . (has($page, 'At least 12 characters long') ? 'yes' : 'no') . ', reset refused=' . (has($f, 'at least 12 characters') ? 'yes' : 'no') . ', password unchanged=' . ($stillOld ? 'yes' : 'no')];
});
t('CAND-13', 'Existing weak password still signs in', function () use ($TAG, $JAR_DIR) {
    $r = login("$TAG.2@example.test", 'abc123', "$JAR_DIR/legacy.txt");
    return [$r['code'] === 302 && str_contains($r['loc'], 'candidate-dashboard'), "login={$r['code']}->" . basename($r['loc'])];
});
t('CAND-13 / REC-13', 'Admin-created user: temp password meets the rule; message says email was not sent', function () use ($db, $S, $TAG) {
    $em = "$TAG.staff@example.test";
    $r = post($S['admin'], '/user-management', ['_action' => 'admin-user-create', 'email' => $em, 'full_name' => 'FIXE Staff New', 'organization_name' => 'PamTen', 'role' => 'recruiter'], ['follow' => true]);
    $temp = preg_match('/shown only once\): (\S+?)(?:<|\s|$)/', html_entity_decode($r['body']), $m) ? $m[1] : '';
    $policy = strlen($temp) >= 12 && preg_match('/[A-Z]/', $temp) && preg_match('/[a-z]/', $temp) && preg_match('/[0-9]/', $temp) && preg_match('/[^A-Za-z0-9]/', $temp);
    $ok = has($r, 'the email could not be sent') && !has($r, 'A temporary password was emailed') && $policy;
    return [$ok, 'not-sent message=' . (has($r, 'the email could not be sent') ? 'yes' : 'no') . ', temp meets rule=' . ($policy ? 'yes' : 'no')];
});

/* ------------------------------------------------------------ CAND-15 */
t('CAND-15', 'Old link (90 days, no expiry stored) shows the expired message', function () use ($T_OLD) {
    $r = http('GET', '/candidate-assessment?token=' . urlencode($T_OLD));
    return [has($r, 'This assessment link has expired. Ask your recruiter for a new one.') && !has($r, 'assess_counter'), 'expired message=' . (has($r, 'has expired') ? 'yes' : 'no')];
});
t('CAND-15', 'Past expires_at: expired; unknown token: its own message', function () use ($T_PAST) {
    $a = http('GET', '/candidate-assessment?token=' . urlencode($T_PAST));
    $b = http('GET', '/candidate-assessment?token=fixe-does-not-exist');
    $ok = has($a, 'has expired. Ask your recruiter') && has($b, 'not valid') && !has($b, 'expired');
    return [$ok, 'past=' . (has($a, 'has expired') ? 'expired' : 'other') . ', unknown=' . (has($b, 'not valid') ? 'not valid' : 'other')];
});
t('CAND-15', 'Fresh link opens; a started test past expiry can still be finished', function () use ($T_FRESH, $T_STARTED, $JAR_DIR) {
    $a = http('GET', '/candidate-assessment?token=' . urlencode($T_FRESH), ['jar' => "$JAR_DIR/fresh.txt", 'follow' => true]);
    $b = http('GET', '/candidate-assessment?token=' . urlencode($T_STARTED), ['jar' => "$JAR_DIR/started.txt", 'follow' => true]);
    $ok = !has($a, 'expired') && !has($a, 'not valid') && $a['code'] === 200 && !has($b, 'has expired');
    return [$ok, "fresh={$a['code']} expired-msg=" . (has($a, 'expired') ? 'yes' : 'no') . ', started past expiry blocked=' . (has($b, 'has expired') ? 'yes' : 'no')];
});
t('CAND-15', 'Recruiter extends an expired link by 14 days (audited); link opens again', function () use ($db, $S, $INV_PAST, $T_PAST, $JAR_DIR) {
    $page = get($S['rec'], '/assessment');
    $r = post($S['rec'], '/assessment', ['_action' => 'extend-invitation', 'invitation_id' => $INV_PAST]);
    $days = (int)q($db, 'SELECT TIMESTAMPDIFF(DAY, NOW(), expires_at) FROM assessment_invitations WHERE id=?', [$INV_PAST]);
    $aud = (int)q($db, "SELECT COUNT(*) FROM audit_log WHERE action='invitation_extended' AND entity_id=?", [$INV_PAST]);
    $open = http('GET', '/candidate-assessment?token=' . urlencode($T_PAST), ['jar' => "$JAR_DIR/past.txt", 'follow' => true]);
    $ok = has($page, 'extend-invitation') && $r['code'] === 302 && $days >= 13 && $aud === 1 && !has($open, 'has expired');
    return [$ok, 'button on status table=' . (has($page, 'extend-invitation') ? 'yes' : 'no') . ", days left=$days, audit rows=$aud, opens=" . (has($open, 'has expired') ? 'no' : 'yes')];
});
t('CAND-15', 'A recruiter without access to the job cannot extend', function () use ($db, $S, $INV_OLD) {
    $before = q($db, 'SELECT expires_at FROM assessment_invitations WHERE id=?', [$INV_OLD]);
    post($S['rec2'], '/assessment', ['_action' => 'extend-invitation', 'invitation_id' => $INV_OLD]);
    $after = q($db, 'SELECT expires_at FROM assessment_invitations WHERE id=?', [$INV_OLD]);
    return [$before === $after, 'expires_at ' . var_export($before, true) . ' -> ' . var_export($after, true)];
});
t('CAND-15', 'Migration gives unsubmitted links already sent a fresh 14-day window', function () use ($db, $INV_MIG, $S) {
    $db->exec("DELETE FROM schema_migrations WHERE version='2026_12_fix_e_v1'");
    get($S['rec'], '/profile');
    $days = (int)q($db, 'SELECT TIMESTAMPDIFF(HOUR, NOW(), expires_at) FROM assessment_invitations WHERE id=?', [$INV_MIG]);
    $mig = (int)q($db, "SELECT COUNT(*) FROM schema_migrations WHERE version='2026_12_fix_e_v1'");
    return [$days >= 13 * 24 && $mig === 1, "hours left=$days, migration recorded=$mig"];
});

/* ------------------------------------------------------------ CONC-13 */
t('CONC-13', 'Keep-alive refreshes last_activity; signed-out ping gets 401', function () use ($db) {
    $s = sid('ka'); mksess($db, 1, $s, [], time() - 1700);
    $r = get($s, '/keep-alive', ['headers' => ['Accept: application/json']]);
    $la = preg_match('/last_activity\|i:(\d+);/', sessfile($s), $m) ? (int)$m[1] : 0;
    $n = http('GET', '/keep-alive', ['headers' => ['Accept: application/json']]);
    $ok = $r['code'] === 200 && str_contains($r['body'], '"ok":true') && $la >= time() - 5 && $n['code'] === 401;
    return [$ok, "ping={$r['code']}, last_activity age=" . (time() - $la) . "s, no session={$n['code']}"];
});
t('CONC-13', 'Pages carry the 2-minute warning with Stay signed in and the keep-alive URL', function () use ($S) {
    $r = get($S['rec'], '/profile');
    $ok = has($r, 'sessionWarnModal') && has($r, 'Stay signed in') && has($r, 'keep-alive') && has($r, 'warnMs=120000') && has($r, 'pingEvery=300000');
    return [$ok, 'warning modal=' . (has($r, 'Stay signed in') ? 'yes' : 'no') . ', keep-alive=' . (has($r, 'keep-alive') ? 'yes' : 'no')];
});
t('CONC-13', 'Idle timeout itself is unchanged (31 min idle = signed out)', function () use ($db) {
    $s = sid('idle'); mksess($db, 1, $s, [], time() - 1860);
    $r = get($s, '/dashboard');
    return [$r['code'] === 302 && str_contains($r['loc'], '/login'), "GET /dashboard={$r['code']}->" . basename($r['loc'])];
});
t('CONC-13', 'Assessment never loses answers to the idle timeout', function () use ($db, $C1, $T_LOCK) {
    $s = sid('candidle'); mksess($db, $C1, $s, [], time() - 4000);
    $g = get($s, '/candidate-assessment?token=' . urlencode($T_LOCK));
    $h = http('POST', '/candidate-assessment?token=' . urlencode($T_LOCK), ['sid' => $s, 'post' => ['_action' => 'assessment-heartbeat', 'token' => $T_LOCK]]);
    $f = sessfile($s);
    $ok = $g['code'] === 200 && str_contains($h['body'], '"ok":true') && str_contains($f, 'user|');
    return [$ok, "page={$g['code']}, heartbeat=" . substr($h['body'], 0, 40) . ', still signed in=' . (str_contains($f, 'user|') ? 'yes' : 'no')];
});

/* ------------------------------------------------------------ BRW-01 */
t('BRW-01', 'Cookies blocked: reload shows the cookie message, not "another browser"', function () use ($T_CK) {
    $first = http('GET', '/candidate-assessment?token=' . urlencode($T_CK));           // no cookie jar: cookies "blocked"
    $hb = http('POST', '/candidate-assessment?token=' . urlencode($T_CK), ['post' => ['_action' => 'assessment-heartbeat', 'token' => $T_CK]]);
    $again = http('GET', '/candidate-assessment?token=' . urlencode($T_CK), ['follow' => true]);
    $ok = has($first, 'assess_counter') && str_contains($hb['body'], '"cookies_blocked":true') && has($again, 'Cookies are blocked. Allow cookies for this site to take the assessment.') && !has($again, 'already open in another browser');
    return [$ok, 'first load renders test=' . (has($first, 'assess_counter') ? 'yes' : 'no') . ', heartbeat=' . substr($hb['body'], 0, 60) . ', reload=' . (has($again, 'Cookies are blocked') ? 'cookie message' : 'other')];
});
t('BRW-01', 'With cookies the single-browser lock still works', function () use ($T_LOCK2, $JAR_DIR) {
    $T_LOCK = $T_LOCK2;
    $j1 = "$JAR_DIR/lock1.txt"; $j2 = "$JAR_DIR/lock2.txt";
    $a = http('GET', '/candidate-assessment?token=' . urlencode($T_LOCK), ['jar' => $j1, 'follow' => true]);
    $hb = http('POST', '/candidate-assessment?token=' . urlencode($T_LOCK), ['jar' => $j1, 'post' => ['_action' => 'assessment-heartbeat', 'token' => $T_LOCK]]);
    $b = http('GET', '/candidate-assessment?token=' . urlencode($T_LOCK), ['jar' => $j2, 'follow' => true]);
    $ok = has($a, 'assess_counter') && str_contains($hb['body'], '"ok":true') && has($b, 'already open in another browser') && !has($b, 'Cookies are blocked');
    return [$ok, 'owner heartbeat=' . substr($hb['body'], 0, 40) . ', second browser=' . (has($b, 'already open in another browser') ? 'another-browser message' : 'other')];
});
t('BRW-01', 'Test page checks navigator.cookieEnabled', function () use ($T_FRESH, $JAR_DIR) {
    $a = http('GET', '/candidate-assessment?token=' . urlencode($T_FRESH), ['jar' => "$JAR_DIR/fresh.txt", 'follow' => true]);
    return [has($a, 'navigator.cookieEnabled===false') && has($a, 'cookies_blocked'), 'script present=' . (has($a, 'navigator.cookieEnabled') ? 'yes' : 'no')];
});

/* ------------------------------------------------------------ FILE-05 */
/** A multipart upload (what the upload forms send) with one file of $bytes bytes. */
function big_multipart(array $fields, int $bytes): array {
    $bd = '----fixe' . bin2hex(random_bytes(6));
    $body = '';
    foreach ($fields as $k => $v) $body .= "--$bd\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
    $body .= "--$bd\r\nContent-Disposition: form-data; name=\"jd_file\"; filename=\"fixe-big.pdf\"\r\nContent-Type: application/pdf\r\n\r\n" . str_repeat('a', $bytes) . "\r\n--$bd--\r\n";
    return [$body, "Content-Type: multipart/form-data; boundary=$bd"];
}
t('FILE-05', 'Upload over post_max_size: size message, no CSRF error, no PHP warning', function () use ($S) {
    [$body, $ct] = big_multipart(['_action' => 'upload-source', '_csrf' => 'fixe-csrf-' . $S['rec']], 45000000);
    $r = http('POST', '/opportunities', ['sid' => $S['rec'], 'raw' => $body, 'headers' => [$ct, 'Referer: ' . $GLOBALS['BASE'] . '/opportunities?fixe=1']]);
    $next = get($S['rec'], '/profile');
    $ok = in_array($r['code'], [302, 303], true) && !has($r, 'CSRF') && !has($r, 'Warning') && str_contains($r['loc'], '/opportunities?fixe=1') && has($next, 'The file is too large (maximum 40 MB)');
    return [$ok, "status={$r['code']}->" . basename((string)parse_url($r['loc'], PHP_URL_PATH)) . ', warning in body=' . (has($r, 'Warning') ? 'yes' : 'no') . ', message=' . (has($next, 'The file is too large') ? 'shown' : 'missing')];
});
t('FILE-05', 'AJAX upload over the limit gets JSON 413 with the message', function () use ($S) {
    [$body, $ct] = big_multipart(['_action' => 'upload-source'], 45000000);
    $r = http('POST', '/opportunities', ['sid' => $S['rec'], 'raw' => $body, 'headers' => [$ct, 'Accept: application/json']]);
    return [$r['code'] === 413 && str_contains($r['body'], 'The file is too large (maximum 40 MB)') && !str_contains($r['body'], 'Warning'), "status={$r['code']} body=" . substr($r['body'], 0, 90)];
});
t('FILE-05', 'Upload forms state the limit and check size in the browser; normal POST still works', function () use ($db, $R6) {
    $s6 = sid('r6prof'); mksess($db, $R6, $s6);
    $p = get($s6, '/profile');
    $s = post($s6, '/profile', ['_action' => 'profile', 'full_name' => 'FIXE recruiter 8']);
    $ok = has($p, 'Maximum file size: ') && has($p, 'hz-max-size-note') && $s['code'] === 200 && has($s, 'Profile updated');
    return [$ok, 'limit note script=' . (has($p, 'Maximum file size') ? 'yes' : 'no') . ", profile save={$s['code']}"];
});

/* ------------------------------------------------------------ REC-12 / REC-13 */
t('REC-12', 'Candidate without email: link created, no @assessment.local, recruiter told to share it', function () use ($db, $S, $RES_NOMAIL, $G) {
    $r = post($S['rec'], '/assessment', ['_action' => 'create-resume-links', 'selected_resume_ids' => [$RES_NOMAIL]]);
    $row = $db->query("SELECT candidate_email, email_sent FROM assessment_invitations WHERE candidate_resume_id=$RES_NOMAIL AND assessment_generation_id=$G")->fetch() ?: [];
    $page = get($S['rec'], '/assessment');
    $ok = $row && (string)$row['candidate_email'] === '' && (int)$row['email_sent'] === 0 && has($r, 'No email on file for FIXE No Email') && has($page, 'No email on file: copy the link and share it yourself');
    return [$ok, 'stored email=' . var_export($row['candidate_email'] ?? null, true) . ', flash=' . (has($r, 'No email on file') ? 'yes' : 'no') . ', table=' . (has($page, 'No email on file: copy the link') ? 'yes' : 'no')];
});
t('REC-12', 'Legacy @assessment.local row is shown as "No email"', function () use ($S) {
    $page = get($S['rec'], '/assessment');
    $ok = (bool)preg_match('/FIXE Legacy NoMail.{0,400}No email/s', $page['body']);
    return [$ok, 'legacy row shows No email=' . ($ok ? 'yes' : 'no')];
});
t('REC-13', 'Login created but email not sent: no "emailed" claim, password shown once', function () use ($db, $S, $RES_MAIL, $G) {
    $r = post($S['rec'], '/assessment', ['_action' => 'create-resume-links', 'selected_resume_ids' => [$RES_MAIL], 'create_candidate_login' => '1']);
    $page = get($S['rec'], '/assessment');
    $sent = (int)q($db, "SELECT email_sent FROM assessment_invitations WHERE candidate_resume_id=? AND assessment_generation_id=?", [$RES_MAIL, $G]);
    $ok = $sent === 0 && !has($r, 'passwords are emailed') && has($r, 'share these temporary passwords now') && has($r, 'Email could not be sent to FIXE With Email')
        && has($page, 'Not emailed: share the temporary password yourself') && preg_match('/FIXE With Email.{0,1500}Temporary password emailed/s', $page['body']) === 0;
    return [$ok, "email_sent=$sent, flash honest=" . (has($r, 'share these temporary passwords now') && !has($r, 'passwords are emailed') ? 'yes' : 'no') . ', table=' . (has($page, 'Not emailed: share the temporary password') ? 'Not emailed' : 'other')];
});
t('REC-13', 'Status column uses Title Case and shows the link expiry', function () use ($S) {
    $page = get($S['rec'], '/assessment');
    $ok = has($page, '<span class="badge">Pending</span>') && has($page, 'Link expires ');
    return [$ok, 'Pending badge=' . (has($page, '>Pending<') ? 'yes' : 'no') . ', expiry shown=' . (has($page, 'Link expires') ? 'yes' : 'no')];
});

/* ------------------------------------------------------------ B-FU */
t('B-FU', 'start-live-assessment and invite never link to a staff account', function () use ($db, $S, $TAG, $G, $C1, $c1Email) {
    $staffEmail = "$TAG.4@example.test";
    post($S['rec'], '/assessment', ['_action' => 'start-live-assessment', 'candidate_name' => 'FIXE Live Staff', 'candidate_email' => $staffEmail]);
    post($S['rec'], '/assessment', ['_action' => 'start-live-assessment', 'candidate_name' => 'FIXE Live Cand', 'candidate_email' => $c1Email]);
    post($S['rec'], '/assessment', ['_action' => 'invite', 'candidate_emails' => $staffEmail . ',' . $c1Email, 'candidate_name' => 'FIXE Invite']);
    $rows = $db->query("SELECT candidate_email, candidate_user_id FROM assessment_invitations WHERE assessment_generation_id=$G AND candidate_email IN (" . $db->quote($staffEmail) . ',' . $db->quote($c1Email) . ')')->fetchAll();
    $staffLinked = 0; $candLinked = 0;
    foreach ($rows as $row) {
        if ($row['candidate_email'] === $staffEmail && $row['candidate_user_id'] !== null) $staffLinked++;
        if ($row['candidate_email'] === $c1Email && (int)$row['candidate_user_id'] === $C1) $candLinked++;
    }
    return [count($rows) === 2 && $staffLinked === 0 && $candLinked === 1, // fix3: invite reuses the open live-session link (no duplicate)
        count($rows) . " rows, staff linked=$staffLinked, candidate linked=$candLinked"];
});
t('REC-12', 'Live assessment without an email can be started', function () use ($db, $S, $G) {
    $r = post($S['rec'], '/assessment', ['_action' => 'start-live-assessment', 'candidate_name' => 'FIXE Live NoMail', 'candidate_email' => '']);
    $n = (int)q($db, "SELECT COUNT(*) FROM assessment_invitations WHERE assessment_generation_id=? AND candidate_name='FIXE Live NoMail'", [$G]);
    return [$n === 1 && $r['code'] === 302, "status={$r['code']} rows=$n"];
});

/* ------------------------------------------------------------ PHP warnings from this run */
t('ALL', 'No PHP warnings/notices from index.php during the run', function () use ($BASE) {
    $dir = basename(parse_url($BASE, PHP_URL_PATH));
    $log = (string)@file_get_contents('C:/xampp/apache/logs/error.log', false, null, $GLOBALS['LOG_START']);
    $lines = array_filter(explode("\n", $log), fn($l) => preg_match('#htdocs[\\\\/]+' . preg_quote($dir, '#') . '[\\\\/]#', $l) === 1);
    $recent = array_filter($lines, fn($l) => preg_match('/PHP (Warning|Notice|Deprecated|Fatal)/', $l));
    return [!$recent, count($recent) . ' warning line(s)' . ($recent ? ': ' . substr((string)reset($recent), 0, 200) : '')];
});

/* ------------------------------------------------------------ cleanup of the extra admin */
try { $db->prepare('DELETE FROM users WHERE id=?')->execute([$A2]); } catch (Throwable $ignored) { $db->prepare('UPDATE users SET is_active=0 WHERE id=?')->execute([$A2]); }

$total = $pass + $fail;
echo "$total cases, $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
