<?php
// Group N tests: CAND-16, CAND-17, CAND-18, CAND-19, CAND-20, CONC-17.
// Usage: php tests.php <BASE_URL> <DB_NAME>. Creates HZN-<run> fixtures, removes them, exits 1 on any FAIL.
// Needs a copy without .env (no mail is sent; every send fails), like the QA copies.
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_fixn', '/');
$DBN = $argv[2] ?? 'hz_fixn';
if (strtolower($DBN) === 'talentassessmentdb') { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$db = new PDO('mysql:host=localhost;dbname=' . $DBN . ';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$RUN = substr(bin2hex(random_bytes(3)), 0, 6);
$TAG = 'HZN-' . $RUN;
const SESS_DIR = 'C:/xampp/tmp';
const REC = 1;

function ins(PDO $db, string $sql, array $p): int { $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(PDO $db, string $sql, array $p = []) { $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
function mail_of(int $n): string { global $RUN; return 'hzn-' . $RUN . '.' . $n . '@example.test'; }
$SIDS = [];
function sid(string $p): string { global $RUN; return 'hzn' . $p . $RUN . bin2hex(random_bytes(3)); }
function wsess(string $sid, array $data): void {
    global $SIDS;
    $s = '';
    foreach ($data as $k => $v) $s .= $k . '|' . serialize($v);
    file_put_contents(SESS_DIR . '/sess_' . $sid, $s);
    $SIDS[] = $sid;
}
function mksess(PDO $db, int $uid, string $sid, array $extra = []): void {
    $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 'hzn-csrf-' . $sid, 'last_activity' => time(), 'session_version' => (int)($u['session_version'] ?? 0)];
    wsess($sid, array_merge($data, $extra));
}
function anon(string $sid): void { wsess($sid, ['csrf' => 'hzn-csrf-' . $sid]); }
function sessdata(string $sid): string { return (string)@file_get_contents(SESS_DIR . '/sess_' . $sid); }
/** One request. $cookies: name => value. No redirects followed unless $follow. Returns code, body, headers, location, set-cookies, ms. */
function req(string $method, string $path, array $post = [], array $cookies = [], bool $follow = false): array {
    global $BASE;
    $ch = curl_init();
    $o = [CURLOPT_URL => $BASE . $path, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_TIMEOUT => 120, CURLOPT_ENCODING => ''];
    if ($cookies) { $o[CURLOPT_COOKIE] = implode('; ', array_map(fn($k, $v) => $k . '=' . $v, array_keys($cookies), $cookies)); }
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($post); }
    curl_setopt_array($ch, $o);
    $t = microtime(true);
    $raw = (string)curl_exec($ch);
    $ms = (int)round((microtime(true) - $t) * 1000);
    $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $head = substr($raw, 0, $hs); $body = substr($raw, $hs);
    preg_match_all('/^Set-Cookie:\s*([^\r\n]+)/mi', $head, $m);
    foreach ($m[1] as $c) if (preg_match('/^PHPSESSID=([A-Za-z0-9,-]+)/', $c, $pm)) $GLOBALS['SIDS'][] = $pm[1];
    preg_match('/^Location:\s*([^\r\n]+)/mi', $head, $lm);
    return ['code' => $code, 'body' => $body, 'head' => $head, 'loc' => trim($lm[1] ?? ''), 'setc' => $m[1], 'ms' => $ms];
}
function sp(string $sid, array $data, string $path): array { return req('POST', $path, $data + ['_csrf' => 'hzn-csrf-' . $sid], ['PHPSESSID' => $sid], true); }
function sg(string $sid, string $path): array { return req('GET', $path, [], ['PHPSESSID' => $sid], true); }
function authflash(string $body): string { return preg_match('#class="au__(?:errmsg|okmsg)" role="(?:alert|status)">(.*?)</div>#s', $body, $m) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES)) : '(no flash)'; }
function cookieval(array $setc, string $name): string { foreach ($setc as $c) if (str_starts_with($c, $name . '=')) return (string)explode(';', substr($c, strlen($name) + 1))[0]; return ''; }
$results = [];
function t(string $id, string $title, callable $fn): void {
    global $results;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage() . ' @' . $e->getLine(); }
    $results[] = $ok;
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ' ' . $title . ' | ' . str_replace("\n", ' ', substr((string)$actual, 0, 300)) . "\n";
}
const NEUTRAL_FORGOT = "If an active account exists for that email, we've sent a code.";
const FAIL_CODE = 'We could not send the code right now. Please try again later or contact support.';

/* ------------------------------------------------------------ fixtures */
$pw = password_hash('Hzn#Pass2026', PASSWORD_BCRYPT);
$uSql = "INSERT INTO users (email,hashed_password,full_name,organization_name,role,must_reset_password,is_active,email_verified_at) VALUES (?,?,?,?,?,0,1,?)";
$C1 = ins($db, $uSql, [mail_of(1), $pw, "Robin Oak $TAG", null, 'candidate', date('Y-m-d H:i:s')]);   // verified candidate: dashboard / test
$C2 = ins($db, $uSql, [mail_of(2), $pw, "Existing $TAG", 'Keep Org', 'candidate', date('Y-m-d H:i:s')]); // existing account for register / forgot
$C3 = ins($db, $uSql, [mail_of(3), $pw, "Unverified $TAG", null, 'candidate', null]);              // unverified: resend verification
$USERS = [$C1, $C2, $C3];
$jdSql = 'INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)';
$JOBS = []; $GENS = []; $INVS = []; $REPS = [];
foreach (['A' => 'Java Developer', 'B' => 'QA Analyst', 'C' => 'Data Engineer'] as $k => $title) {
    $JOBS[$k] = ins($db, $jdSql, [70, 'Pamten', 'hzn.txt', "$TAG $title", 'PamTen', "$TAG-$k", 'Java, SQL', 'High', '30 Days', 'Full-Time', 1, 'Open']);
}
$questions = json_encode(['duration_minutes' => 30, 'questions' => [
    ['question_type' => 'MCQ', 'question_text' => 'Pick one', 'options' => ['A', 'B'], 'correct_answer' => 'A', 'points' => 5, 'competency' => 'Technical'],
    ['question_type' => 'Short_Answer', 'question_text' => 'Explain', 'points' => 5, 'competency' => 'Communication', 'expected_answer' => 'x'],
]]);
foreach ($JOBS as $k => $jid) $GENS[$k] = ins($db, "INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,?,2,'Medium','Mixed',?)", [$jid, REC, $questions]);
$iSql = "INSERT INTO assessment_invitations (assessment_generation_id,candidate_name,candidate_email,candidate_user_id,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id,created_at,expires_at,started_at,evaluation_report_id) VALUES (?,?,?,?,?,?,0,'link_ready',30,?,?,?,?,?)";
function inv(string $gen, string $status = 'pending', ?string $created = null, ?string $expires = null, ?string $started = null, ?int $rep = null, ?int $uid = null): array {
    global $db, $iSql, $GENS, $INVS, $C1, $TAG;
    $tok = bin2hex(random_bytes(16));
    $id = ins($db, $iSql, [$GENS[$gen], "Robin Oak $TAG", mail_of(1), $uid ?? $C1, $tok, $status, REC, $created ?? date('Y-m-d H:i:s'), $expires, $started, $rep]);
    $INVS[] = $id;
    return ['id' => $id, 'tok' => $tok];
}
$now = date('Y-m-d H:i:s');
$IA1 = inv('A', 'pending', $now, date('Y-m-d H:i:s', time() + 5 * 86400));                    // open
$IA2 = inv('A', 'pending', $now, date('Y-m-d H:i:s', time() + 5 * 86400), $now);              // open, started (same job)
$IB = inv('B', 'pending', date('Y-m-d H:i:s', time() - 30 * 86400), date('Y-m-d H:i:s', time() - 86400)); // expired
$REPS[] = $REP = ins($db, "INSERT INTO candidate_evaluation_reports (assessment_generation_id,candidate_name,candidate_answers,evaluations,total_score,max_score,job_knowledge_match,submitted_by_user_id,candidate_user_id) VALUES (?,?,'[]','[]',8,10,80,1,?)", [$GENS['C'], "Robin Oak $TAG", $C1]);
$IC = inv('C', 'submitted', $now, null, $now, $REP);                                          // submitted with result

/* ------------------------------------------------------------ CAND-16 / CAND-17: forgot password */
$fs1 = sid('f'); anon($fs1);
$fUnknown = sp($fs1, ['_action' => 'forgot-password', 'email' => mail_of(99)], '/forgot');
t('CAND-16a', 'Forgot password, unknown email: neutral reply and the code step', function () use ($fUnknown) {
    $f = authflash($fUnknown['body']);
    return [$f === NEUTRAL_FORGOT && str_contains($fUnknown['body'], 'id="forgotOtpForm"') && !str_contains($fUnknown['body'], 'No active account'), $f];
});
t('CAND-16b', 'Forgot password, unknown email: a code can never be verified (no reset possible)', function () use ($fs1) {
    $r = sp($fs1, ['_action' => 'forgot-verify-otp', 'otp' => '123456'], '/forgot');
    $r2 = sp($fs1, ['_action' => 'forgot-set-password', 'new_password' => 'Hzn#Other2026', 'confirm_password' => 'Hzn#Other2026'], '/forgot');
    return [str_contains(authflash($r['body']), 'Invalid OTP') && str_contains(authflash($r2['body']), 'invalid or expired'), authflash($r['body']) . ' / ' . authflash($r2['body'])];
});
$fs2 = sid('f'); anon($fs2);
$fKnown = sp($fs2, ['_action' => 'forgot-password', 'email' => mail_of(2)], '/forgot');
t('CAND-17a', 'Forgot password, mail failure: public message without server details', function () use ($fKnown) {
    $f = authflash($fKnown['body']);
    return [$f === FAIL_CODE && stripos($fKnown['body'], 'SMTP') === false && stripos($fKnown['body'], '.env') === false, $f];
});
t('CAND-17b', 'Forgot password, mail failure: real error written to the PHP error log', function () {
    $log = (string)@file_get_contents('C:/xampp/apache/logs/error.log', false, null, max(0, (int)@filesize('C:/xampp/apache/logs/error.log') - 200000));
    return [str_contains($log, 'Hirenza password reset email failed:'), 'log tail checked'];
});
t('CAND-16c', 'Forgot password, known email: OTP flow still works (code verifies, password resets)', function () use ($db, $C2) {
    // Legit path: the state is created exactly as for a sent code; verify with a known OTP written into the session.
    $s = sid('f');
    $otp = '424242';
    wsess($s, ['csrf' => 'hzn-csrf-' . $s, 'pw_reset' => ['user_id' => $C2, 'email' => mail_of(2), 'full_name' => 'x', 'otp_hash' => password_hash($otp, PASSWORD_DEFAULT), 'expires_at' => time() + 600, 'attempts' => 0, 'verified' => false]]);
    $r1 = sp($s, ['_action' => 'forgot-verify-otp', 'otp' => $otp], '/forgot');
    $r2 = sp($s, ['_action' => 'forgot-set-password', 'new_password' => 'Hzn#Reset2026', 'confirm_password' => 'Hzn#Reset2026'], '/forgot');
    $ok = password_verify('Hzn#Reset2026', (string)q($db, 'SELECT hashed_password FROM users WHERE id=?', [$C2]));
    $db->prepare('UPDATE users SET hashed_password=? WHERE id=?')->execute([$GLOBALS['pw'], $C2]);
    return [$ok && str_contains($r2['body'], 'Password updated'), authflash($r1['body']) . ' / updated=' . ($ok ? 'yes' : 'no')];
});

/* ------------------------------------------------------------ CAND-16 / CAND-17 / CAND-20: register */
$c2Before = $db->query("SELECT hashed_password, full_name, organization_name, session_version FROM users WHERE id=$C2")->fetch();
$rs1 = sid('r'); anon($rs1);
$regNew = sp($rs1, ['_action' => 'register', 'portal' => 'candidate', 'full_name' => "New $TAG", 'organization_name' => 'Should Be Ignored', 'email' => mail_of(4), 'password' => 'Hzn#Pass2026', 'confirm_password' => 'Hzn#Pass2026'], '/register');
$C4 = (int)q($db, 'SELECT id FROM users WHERE email=?', [mail_of(4)]);
if ($C4) $USERS[] = $C4;
$rs2 = sid('r'); anon($rs2);
$regOld = sp($rs2, ['_action' => 'register', 'portal' => 'candidate', 'full_name' => 'Attacker Name', 'organization_name' => 'X', 'email' => strtoupper(mail_of(2)), 'password' => 'Hzn#Attack2026', 'confirm_password' => 'Hzn#Attack2026'], '/register');
t('CAND-16d', 'Register with an existing email: same outcome as a new registration', function () use ($regNew, $regOld) {
    $a = authflash($regNew['body']); $b = authflash($regOld['body']);
    $sameKind = str_contains($regNew['body'], 'id="loginForm"') && str_contains($regOld['body'], 'id="loginForm"');
    return [$a === $b && $a !== '(no flash)' && $sameKind && !str_contains($regOld['body'], 'already exists'), "new='$a' existing='$b'"];
});
t('CAND-16e', 'Register with an existing email: account unchanged, nobody signed in, notice audited', function () use ($db, $C2, $c2Before, $rs2) {
    $after = $db->query("SELECT hashed_password, full_name, organization_name, session_version FROM users WHERE id=$C2")->fetch();
    $aud = (int)q($db, "SELECT COUNT(*) FROM audit_log WHERE action='register_existing_email' AND entity_id=?", [$C2]);
    $signedIn = str_contains(sessdata($rs2), 'user|');
    $dupes = (int)q($db, 'SELECT COUNT(*) FROM users WHERE LOWER(email)=?', [mail_of(2)]);
    return [$after == $c2Before && !$signedIn && $aud >= 1 && $dupes === 1, "unchanged=" . ($after == $c2Before ? 'yes' : 'no') . " signedIn=" . ($signedIn ? 'yes' : 'no') . " audit=$aud accounts=$dupes"];
});
t('CAND-16f', 'Register new candidate still works; no organisation stored (CAND-20)', function () use ($db, $C4) {
    $r = $C4 ? $db->query("SELECT role, organization_name, is_active, email_verified_at FROM users WHERE id=$C4")->fetch() : null;
    return [$r && $r['role'] === 'candidate' && $r['organization_name'] === null && (int)$r['is_active'] === 1, json_encode($r)];
});
t('CAND-16g', 'Register timing: existing-email path also hashes the password (similar time)', function () use ($regNew, $regOld) {
    $d = abs($regNew['ms'] - $regOld['ms']);
    return [$d < 1500, "new={$regNew['ms']}ms existing={$regOld['ms']}ms"];
});
t('CAND-17c', 'Register, mail failure: public message without server details', function () use ($regNew) {
    $f = authflash($regNew['body']);
    return [str_starts_with($f, 'We could not send the email right now. Please try again later or contact support.') && stripos($regNew['body'], 'SMTP') === false, $f];
});
t('CAND-17d', 'Resend verification, mail failure: public message without server details', function () use ($db, $C3) {
    $s = sid('v'); mksess($db, $C3, $s);
    $db->prepare('UPDATE users SET email_verify_sent_at=NULL WHERE id=?')->execute([$C3]);
    $r = sp($s, ['_action' => 'resend-verification'], '/candidate-dashboard');
    return [str_contains($r['body'], 'We could not send the verification email right now. Please try again later or contact support.') && stripos($r['body'], 'SMTP') === false && !str_contains($r['body'], 'contact your recruiter.</'), 'checked'];
});

/* ------------------------------------------------------------ CAND-20: auth pages, profile */
$ls = sid('l'); anon($ls);
$login = sg($ls, '/login'); $reg = sg($ls, '/register'); $fg = sg($ls, '/forgot?reset=1');
t('CAND-20a', 'Register: no Organization field, "Enter your email", candidate side copy', function () use ($reg) {
    $b = $reg['body'];
    return [!str_contains($b, 'registerOrg') && !str_contains($b, 'name="organization_name"') && str_contains($b, 'placeholder="Enter your email"') && !str_contains($b, 'work email') && str_contains($b, 'For candidates') && !str_contains($b, 'Hire with clarity'), 'register page checked'];
});
t('CAND-20b', 'Sign in: no Remember me, generic side copy, Forgot password link kept', function () use ($login, $fg) {
    $b = $login['body'];
    return [!str_contains($b, 'Remember me') && str_contains($b, 'Where talent meets intelligence.') && !str_contains($b, 'Hire with clarity') && str_contains($b, '>Forgot password?</a>') && str_contains($b, 'placeholder="Enter your email"') && !str_contains($fg['body'], 'work email'), 'login/forgot checked'];
});
t('CAND-20c', 'Candidate profile: no Organization; initials match the sidebar', function () use ($db, $C1) {
    $s = sid('p'); mksess($db, $C1, $s);
    $b = sg($s, '/profile')['body'];
    preg_match('#id="profileAvatarPreview"[^>]*><span>([^<]*)</span>#', $b, $pm);
    preg_match('#<span class="av"[^>]*>([^<]*)</span>#', $b, $sm);
    return [!str_contains($b, 'Organization') && ($pm[1] ?? '') === ($sm[1] ?? '-') && ($pm[1] ?? '') === 'RH', 'profile=' . ($pm[1] ?? '?') . ' sidebar=' . ($sm[1] ?? '?')];
});
t('CAND-20d', 'Staff profile still shows Organization', function () use ($db) {
    $s = sid('p'); mksess($db, REC, $s);
    $b = sg($s, '/profile')['body'];
    return [str_contains($b, '>Organization</span>') && str_contains($b, 'id="profileOrgName"'), 'recruiter profile checked'];
});

/* ------------------------------------------------------------ CAND-19: candidate dashboard */
$ds = sid('d'); mksess($db, $C1, $ds);
$dash = sg($ds, '/candidate-dashboard')['body'];
t('CAND-19a', 'Dashboard lists every open, unexpired invitation with Start / Continue', function () use ($dash, $IA1, $IA2, $IB) {
    $ok = str_contains($dash, 'Pending assessments (2)') && str_contains($dash, $IA1['tok']) && str_contains($dash, $IA2['tok']) && !str_contains($dash, $IB['tok'])
        && str_contains($dash, '>Start assessment</a>') && str_contains($dash, '>Continue assessment</a>');
    return [$ok, 'pending(2)=' . (str_contains($dash, 'Pending assessments (2)') ? 'y' : 'n') . ' expiredHidden=' . (!str_contains($dash, $IB['tok']) ? 'y' : 'n')];
});
t('CAND-19b', 'Dashboard: "Assessments to take" counts open unexpired invitations; results per job', function () use ($dash, $IC, $TAG) {
    $cnt = preg_match('#Assessments to take</span><strong>(\d+)</strong>#', $dash, $m) ? (int)$m[1] : -1;
    $ok = $cnt === 2 && str_contains($dash, $IC['tok']) && str_contains($dash, '>View result</a>') && str_contains($dash, "$TAG Data Engineer") && str_contains($dash, "$TAG QA Analyst");
    return [$ok, "to take=$cnt"];
});
t('CAND-19c', 'Dashboard has no self-linking "Candidate Dashboard" button', function () use ($dash) {
    return [!preg_match('#<a[^>]*class="[^"]*(?:btn|hz-btn)[^"]*"[^>]*href="[^"]*candidate-dashboard"#', $dash) && !preg_match('#href="[^"]*candidate-dashboard"[^>]*class="[^"]*(?:btn|hz-btn)#', $dash), 'checked'];
});

/* ------------------------------------------------------------ CAND-18: test page */
$t18 = inv('A', 'pending', $now, null, $now);
$ts = sid('t'); anon($ts);
$tp = req('GET', '/candidate-assessment?token=' . $t18['tok'], [], ['PHPSESSID' => $ts]);
t('CAND-18a', 'Test page: candidate placeholder, human type labels', function () use ($tp) {
    $b = $tp['body'];
    return [str_contains($b, 'placeholder="Type your answer here..."') && !str_contains($b, 'candidate answer') && str_contains($b, 'Short answer') && str_contains($b, 'Multiple choice') && str_contains($b, '${esc(hzQType(q.question_type))}'), 'checked'];
});
t('CAND-18b', 'Test page: textarea stays inside the card; job title in the header', function () use ($tp, $TAG) {
    $b = $tp['body'];
    return [str_contains($b, 'textarea,input[type=text]{width:100%;max-width:100%;box-sizing:border-box') && str_contains($b, 'Assessment for <strong style="color:var(--hz-text-primary)">' . $TAG . ' Java Developer</strong>') && str_contains($b, 'id="assessmentForm"'), 'checked'];
});

/* ------------------------------------------------------------ CONC-17: session expiry during the test */
$answers = ['_action' => 'submit-assessment', 'answer_0' => 'A', 'answer_1' => 'My answer ' . $TAG];
// Signed-in candidate opens a started test.
$k1 = inv('A', 'pending', $now, null, $now);
$cs = sid('c'); mksess($db, $C1, $cs);
$open = req('GET', '/candidate-assessment?token=' . $k1['tok'], [], ['PHPSESSID' => $cs]);
$ck = cookieval($open['setc'], 'hz_ak_' . $k1['id']);
$ckLine = ''; foreach ($open['setc'] as $c) if (str_starts_with($c, 'hz_ak_' . $k1['id'] . '=')) $ckLine = $c;
t('CONC-17a', 'Test page sets a per-invitation HttpOnly SameSite=Lax browser cookie holding the lock key', function () use ($db, $k1, $ck, $ckLine) {
    $lock = (string)q($db, 'SELECT active_session_key FROM assessment_invitations WHERE id=?', [$k1['id']]);
    return [$ck !== '' && $lock === $ck && stripos($ckLine, 'HttpOnly') !== false && stripos($ckLine, 'SameSite=Lax') !== false, $ckLine];
});
// Session ends (idle 2,000 s, then the session is destroyed elsewhere): heartbeat and submit still work in this browser.
mksess($db, $C1, $cs, ['last_activity' => time() - 2000]);
$hbIdle = req('POST', '/candidate-assessment?token=' . $k1['tok'], ['_action' => 'assessment-heartbeat', 'token' => $k1['tok']], ['PHPSESSID' => $cs, 'hz_ak_' . $k1['id'] => $ck]);
@unlink(SESS_DIR . '/sess_' . $cs);
$hbGone = req('POST', '/candidate-assessment?token=' . $k1['tok'], ['_action' => 'assessment-heartbeat', 'token' => $k1['tok']], ['PHPSESSID' => $cs, 'hz_ak_' . $k1['id'] => $ck]);
$hbNoSess = req('POST', '/candidate-assessment?token=' . $k1['tok'], ['_action' => 'assessment-heartbeat', 'token' => $k1['tok']], ['hz_ak_' . $k1['id'] => $ck]);
t('CONC-17b', 'Heartbeat after the session expired / was removed keeps the lock (not "another browser", not "cookies blocked")', function () use ($hbIdle, $hbGone, $hbNoSess) {
    $a = json_decode($hbIdle['body'], true); $b = json_decode($hbGone['body'], true); $c = json_decode($hbNoSess['body'], true);
    return [!empty($a['ok']) && !empty($b['ok']) && !empty($c['ok']), 'idle=' . $hbIdle['body'] . ' gone=' . $hbGone['body'] . ' nosession=' . $hbNoSess['body']];
});
// A genuinely different browser is still locked out.
$os = sid('o'); anon($os);
$other = req('GET', '/candidate-assessment?token=' . $k1['tok'], [], ['PHPSESSID' => $os]);
$otherCk = cookieval($other['setc'], 'hz_ak_' . $k1['id']);
$otherHb = req('POST', '/candidate-assessment?token=' . $k1['tok'], ['_action' => 'assessment-heartbeat', 'token' => $k1['tok']], ['PHPSESSID' => $os, 'hz_ak_' . $k1['id'] => $otherCk]);
$otherSub = req('POST', '/candidate-assessment?token=' . $k1['tok'], $answers + ['token' => $k1['tok']], ['PHPSESSID' => $os, 'hz_ak_' . $k1['id'] => $otherCk]);
t('CONC-17c', 'Another browser is still refused (page, heartbeat and submit)', function () use ($db, $k1, $other, $otherHb, $otherSub, $otherCk, $ck) {
    $hb = json_decode($otherHb['body'], true);
    $st = (string)q($db, 'SELECT status FROM assessment_invitations WHERE id=?', [$k1['id']]);
    return [str_contains($other['body'], 'Assessment already open in another browser or device') && !empty($hb['taken']) && $st === 'pending' && str_contains($otherSub['body'], 'already open in another browser') && $otherCk !== $ck, 'hb=' . $otherHb['body'] . " status=$st"];
});
// Submit from the original browser after the session ended: accepted.
$sub = req('POST', '/candidate-assessment?token=' . $k1['tok'], $answers + ['token' => $k1['tok']], ['PHPSESSID' => $cs, 'hz_ak_' . $k1['id'] => $ck]);
t('CONC-17d', 'Submit after the session ended is accepted when token + browser cookie match', function () use ($db, $k1, $sub, $TAG) {
    $r = $db->query('SELECT status, evaluation_report_id FROM assessment_invitations WHERE id=' . (int)$k1['id'])->fetch();
    $ans = (string)q($db, 'SELECT candidate_answers FROM candidate_evaluation_reports WHERE id=?', [(int)$r['evaluation_report_id']]);
    if ($r['evaluation_report_id']) $GLOBALS['REPS'][] = (int)$r['evaluation_report_id'];
    return [$sub['code'] === 302 && str_contains($sub['loc'], 'public-report') && $r['status'] === 'submitted' && str_contains($ans, "My answer $TAG"), "code={$sub['code']} loc={$sub['loc']} status={$r['status']}"];
});
t('CONC-17e', 'Answers are kept in the browser until the submission is stored (cleared on the report page)', function () use ($open, $sub, $k1) {
    $rep = req('GET', '/public-report?token=' . $k1['tok']);
    $b = $open['body'];
    return [!str_contains($b, 'localStorage.removeItem(key)') && str_contains($rep['body'], 'localStorage.removeItem("assessment_' . $k1['tok'] . '")'), 'test page keeps, report clears'];
});
// No browser cookie and the lock is fresh: clear "session ended" message, nothing lost or submitted.
$k2 = inv('A', 'pending', $now, null, $now);
$db->prepare('UPDATE assessment_invitations SET active_session_key=?, active_session_seen_at=NOW() WHERE id=?')->execute([bin2hex(random_bytes(16)), $k2['id']]);
$ns = sid('n'); anon($ns);
$subNo = req('POST', '/candidate-assessment?token=' . $k2['tok'], $answers + ['token' => $k2['tok']], ['PHPSESSID' => $ns]);
t('CONC-17f', 'Submit without the browser cookie: "Your session ended. Sign in and press Submit again..."', function () use ($db, $k2, $subNo) {
    $st = (string)q($db, 'SELECT status FROM assessment_invitations WHERE id=?', [$k2['id']]);
    return [str_contains($subNo['body'], 'Your session ended. Sign in and press Submit again; your answers are kept in this browser.') && !str_contains($subNo['body'], 'another browser') && $st === 'pending', "status=$st"];
});
// Legit: link-only candidate (no sign-in) submits normally.
$k3 = inv('B', 'pending', $now, null, $now);
$ls3 = sid('k'); anon($ls3);
$p3 = req('GET', '/candidate-assessment?token=' . $k3['tok'], [], ['PHPSESSID' => $ls3]);
$c3 = cookieval($p3['setc'], 'hz_ak_' . $k3['id']);
$s3 = req('POST', '/candidate-assessment?token=' . $k3['tok'], $answers + ['token' => $k3['tok']], ['PHPSESSID' => $ls3, 'hz_ak_' . $k3['id'] => $c3]);
t('CONC-17g', 'Link-only candidate: open and submit in one browser still works', function () use ($db, $k3, $s3) {
    $r = $db->query('SELECT status, evaluation_report_id FROM assessment_invitations WHERE id=' . (int)$k3['id'])->fetch();
    if ($r['evaluation_report_id']) $GLOBALS['REPS'][] = (int)$r['evaluation_report_id'];
    return [$s3['code'] === 302 && $r['status'] === 'submitted', "code={$s3['code']} status={$r['status']}"];
});

/* ------------------------------------------------------------ cleanup */
$in = fn(array $ids) => implode(',', array_map('intval', $ids ?: [0]));
$db->exec('DELETE FROM recruiter_notifications WHERE invitation_id IN (' . $in($INVS) . ')');
$db->exec('DELETE FROM assessment_invitations WHERE id IN (' . $in($INVS) . ')');
$db->exec('DELETE FROM candidate_evaluation_reports WHERE id IN (' . $in($REPS) . ')');
$db->exec('DELETE FROM assessment_generations WHERE id IN (' . $in(array_values($GENS)) . ')');
$db->exec('DELETE FROM jd_uploads WHERE id IN (' . $in(array_values($JOBS)) . ')');
$db->exec("DELETE FROM audit_log WHERE entity_type='user' AND entity_id IN (" . $in($USERS) . ')');
$db->exec('DELETE FROM users WHERE id IN (' . $in($USERS) . ')');
foreach ($SIDS as $s) @unlink(SESS_DIR . '/sess_' . $s);
foreach (glob(SESS_DIR . '/sess_hzn*') ?: [] as $f) @unlink($f);

$n = count($results); $p = count(array_filter($results));
echo "$n cases, $p passed, " . ($n - $p) . " failed\n";
exit($n === $p ? 0 : 1);
