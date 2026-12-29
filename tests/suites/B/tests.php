<?php
// Group B regression tests (REC-01, CAND-01..04). Usage: php tests.php <BASE_URL> <DB_NAME>
// Creates its own fixtures tagged FX-B (emails fxb.<n>@example.test). Never sends email (SMTP is not configured on test copies).
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_fixb', '/');
$DBN = $argv[2] ?? 'hz_fixb';
if (in_array(strtolower($DBN), ['talentassessmentdb'], true)) { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$db = new PDO("mysql:host=localhost;dbname=$DBN;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
session_save_path('C:/xampp/tmp');
ini_set('session.use_cookies', '0');
ini_set('session.cache_limiter', '');
$RUN = substr(bin2hex(random_bytes(3)), 0, 6);
$JAR = sys_get_temp_dir() . '/fxb_' . $RUN;
@mkdir($JAR);
$n = 0;
function em(): string { global $RUN, $n; $n++; return "fxb.$RUN$n@example.test"; }
function ins(string $sql, array $p): int { global $db; $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(string $sql, array $p = []) { global $db; $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }

/* ------------------------------------------------------------ fixtures */
$pwHash = password_hash('FxbOldPass#2026', PASSWORD_BCRYPT);
$JD = ins('INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', [70, 'Pamten', 'fxb.txt', "FX-B Java Developer $RUN", 'Dexcom', "FXB-$RUN", 'Java Spring SQL', 'High', '30 Days', 'Full-Time', 2, 'Open']);
ins('INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)', [$JD, 1, 70]);
$questions = json_encode(['title' => 'FX-B', 'duration_minutes' => 30, 'questions' => [
    ['question_type' => 'MCQ', 'question_text' => 'FX-B capital question', 'options' => ['A) Paris', 'B) Rome'], 'correct_answer' => 'A) Paris', 'points' => 10, 'competency' => 'Knowledge', 'explanation' => 'FXB-SECRET-EXPLANATION'],
]]);
$G = ins("INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,?,1,'Medium','MCQ',?)", [$JD, 1, $questions]);
function resume(string $name, string $email): int {
    global $JD;
    $r = ins('INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status) VALUES (?,?,?,?,?,?,?,?)', [$JD, 1, $name, $email, 'fxb.pdf', 'Java Spring', 'Resume Shortlisted', 'Not Started']);
    ins("INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,matched_skills,skill_gaps) VALUES (?,?,80,80,'[]','[]')", [$JD, $r]);
    return $r;
}
function user(string $email, string $role, int $verified = 1, int $active = 1): int {
    global $pwHash;
    return ins('INSERT INTO users (email,hashed_password,full_name,organization_name,role,must_reset_password,is_active,email_verified_at) VALUES (?,?,?,?,?,0,?,' . ($verified ? 'NOW()' : 'NULL') . ')', [$email, $pwHash, 'FX-B ' . $role . ' ' . $email, 'Pamten', $role, $active]);
}
function invitation(int $resumeId, string $name, string $email, string $status = 'pending', ?int $reportId = null, ?int $candUser = null): array {
    global $G;
    $tok = 'fxb-' . bin2hex(random_bytes(12));
    $id = ins("INSERT INTO assessment_invitations (assessment_generation_id,candidate_resume_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id,evaluation_report_id,candidate_user_id) VALUES (?,?,?,?,?,?,0,'link_ready',30,1,?,?)", [$G, $resumeId, $name, $email, $tok, $status, $reportId, $candUser]);
    return [$id, $tok];
}
function report(string $name, ?int $candUser = null): int {
    global $G;
    $ev = json_encode(['0' => ['question' => 'FX-B capital question', 'attempted_answer' => 'B) Rome', 'overall_score' => 0, 'max_points' => 10, 'feedback' => 'FXB-EVAL-FEEDBACK', 'correct_answer' => 'A) Paris']]);
    return ins("INSERT INTO candidate_evaluation_reports (assessment_generation_id,candidate_name,candidate_answers,evaluations,total_score,max_score,job_knowledge_match,is_selected,submitted_by_user_id,candidate_user_id) VALUES (?,?,?,?,7,10,80,0,1,?)", [$G, $name, json_encode(['0' => 'B) Rome']), $ev, $candUser]);
}

/* ------------------------------------------------------------ sessions + http */
function mksess(int $uid, string $sid, array $extra = []): string {
    global $db;
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    session_id($sid); session_start();
    $u = $db->query('SELECT id,email,full_name,role,organization_name,profile_image FROM users WHERE id=' . $uid)->fetch();
    $_SESSION = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 'fxb-csrf-' . $sid, 'last_activity' => time()] + $extra;
    session_write_close();
    return $sid;
}
function http(string $method, string $path, array $post = [], ?string $sid = null, ?string $jar = null): array {
    global $BASE;
    $ch = curl_init($BASE . $path);
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60];
    if ($sid) $opt[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($jar) { $opt[CURLOPT_COOKIEJAR] = $jar; $opt[CURLOPT_COOKIEFILE] = $jar; }
    if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = http_build_query($post); }
    curl_setopt_array($ch, $opt);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body];
}
function post(string $sid, string $path, array $data): array { return http('POST', $path, $data + ['_csrf' => 'fxb-csrf-' . $sid], $sid); }
function has(array $r, string $s): bool { return stripos($r['body'], $s) !== false; }
// Case-sensitive: the breakdown heading / answer-key label, not the page subtitle text.
function hasExact(array $r, string $s): bool { return strpos($r['body'], $s) !== false; }
$fails = 0; $total = 0;
function t(string $id, string $title, callable $fn): void {
    global $fails, $total;
    $total++;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage(); }
    if (!$ok) $fails++;
    echo ($ok ? 'PASS ' : 'FAIL ') . "$id $title | $actual\n";
}
// Opens a report by id through the GET ?id= path (stores it in the session, then renders).
function openReport(string $sid, int $rid): array { return http('GET', '/report?id=' . $rid, [], $sid); }

$sAdmin = mksess(657, "fxbadm$RUN");
$sRec = mksess(1, "fxbrec$RUN", ['assessment_id' => $G, 'source_id' => $JD, 'source_role' => 'FX-B Java Developer']);
$sRecOther = mksess(699, "fxbrecx$RUN");

/* ============================================================ REC-01 */
$staffEmail = em();
$staffId = user($staffEmail, 'account_manager');
$rStaff = resume('FX-B Staff Victim', $staffEmail);
$r = post($sRec, '/assessment', ['_action' => 'create-resume-links', 'selected_resume_ids' => [$rStaff], 'create_candidate_login' => '1']);
t('REC-01', 'staff email: login refused, staff password untouched', function () use ($r, $staffId, $pwHash, $rStaff) {
    $u = q('SELECT CONCAT(hashed_password,"|",must_reset_password,"|",role) FROM users WHERE id=?', [$staffId]);
    $inv = (int)q('SELECT COUNT(*) FROM assessment_invitations WHERE candidate_resume_id=?', [$rStaff]);
    $ok = $u === $pwHash . '|0|account_manager' && $inv === 0 && has($r, 'This email belongs to a staff account');
    return [$ok, 'hash unchanged=' . (str_starts_with((string)$u, $pwHash) ? 'yes' : 'no') . ', invitations=' . $inv . ', message=' . (has($r, 'staff account') ? 'yes' : 'no')];
});
t('REC-01', 'staff email refusal is audit-logged', function () use ($staffId) {
    $c = (int)q("SELECT COUNT(*) FROM audit_log WHERE action='candidate_login_refused_staff_email' AND entity_id=?", [$staffId]);
    return [$c >= 1, "audit rows=$c"];
});
$exEmail = em();
$exId = user($exEmail, 'candidate', 1, 0); // existing candidate, deactivated
$rEx = resume('FX-B Existing Cand', $exEmail);
$r = post($sRec, '/assessment', ['_action' => 'create-resume-links', 'selected_resume_ids' => [$rEx], 'create_candidate_login' => '1']);
t('REC-01', 'existing candidate: linked, no password reset, no reactivation', function () use ($r, $exId, $pwHash, $rEx) {
    $u = q('SELECT CONCAT(hashed_password,"|",must_reset_password,"|",is_active) FROM users WHERE id=?', [$exId]);
    $link = (int)q('SELECT candidate_user_id FROM assessment_invitations WHERE candidate_resume_id=? LIMIT 1', [$rEx]);
    $ok = $u === $pwHash . '|0|0' && $link === $exId && has($r, 'already have a login');
    return [$ok, "user=" . substr((string)$u, -4) . ", linked user=" . ($link === $exId ? 'yes' : $link) . ', message=' . (has($r, 'already have a login') ? 'yes' : 'no')];
});
$newEmail = em();
$rNew = resume('FX-B New Cand', $newEmail);
$r = post($sRec, '/assessment', ['_action' => 'create-resume-links', 'selected_resume_ids' => [$rNew], 'create_candidate_login' => '1']);
t('REC-01', 'new email: candidate login created (verified) and audit-logged', function () use ($r, $newEmail, $rNew) {
    $u = q("SELECT id FROM users WHERE email=? AND role='candidate' AND must_reset_password=1 AND email_verified_at IS NOT NULL", [$newEmail]);
    $aud = $u ? (int)q("SELECT COUNT(*) FROM audit_log WHERE action='candidate_login_created' AND entity_id=?", [$u]) : 0;
    $link = $u ? (int)q('SELECT candidate_user_id FROM assessment_invitations WHERE candidate_resume_id=?', [$rNew]) : 0;
    return [$u && $aud === 1 && $link === (int)$u, "user=" . ($u ?: 'none') . ", audit=$aud, linked=" . ($link === (int)$u ? 'yes' : 'no')];
});
$r = post($sRec, '/assessment', ['_action' => 'create-candidate-login', 'candidate_name' => 'FX-B Staff', 'candidate_email' => $staffEmail, 'candidate_password' => 'Whatever#123', 'duration_minutes' => 30]);
t('REC-01', 'create-candidate-login: staff email refused', function () use ($r, $staffId, $pwHash, $staffEmail) {
    $u = q('SELECT hashed_password FROM users WHERE id=?', [$staffId]);
    $inv = (int)q('SELECT COUNT(*) FROM assessment_invitations WHERE candidate_email=?', [$staffEmail]);
    return [$u === $pwHash && $inv === 0 && has($r, 'staff account'), "hash unchanged=" . ($u === $pwHash ? 'yes' : 'no') . ", invitations=$inv"];
});
$r = post($sRec, '/assessment', ['_action' => 'create-candidate-login', 'candidate_name' => 'FX-B Existing', 'candidate_email' => $exEmail, 'candidate_password' => 'Whatever#123', 'duration_minutes' => 30]);
t('REC-01', 'create-candidate-login: existing candidate linked, password unchanged', function () use ($r, $exId, $pwHash, $exEmail) {
    $u = q('SELECT hashed_password FROM users WHERE id=?', [$exId]);
    $inv = (int)q('SELECT COUNT(*) FROM assessment_invitations WHERE candidate_email=? AND candidate_user_id=? AND login_created=0 AND candidate_name=?', [$exEmail, $exId, 'FX-B Existing']);
    return [$u === $pwHash && $inv === 1 && has($r, 'already has a login'), "hash unchanged=" . ($u === $pwHash ? 'yes' : 'no') . ", linked invitations=$inv"];
});

/* ============================================================ CAND-01 / CAND-04 */
$aEmail = em(); $aId = user($aEmail, 'candidate');
$rA = resume('FX-B Cand A', $aEmail); $repA = report('FX-B Cand A'); [$invA, $tokA] = invitation($rA, 'FX-B Cand A', $aEmail, 'submitted', $repA);
$bEmail = em();
$rB = resume('FX-B Cand B', $bEmail); $repB = report('FX-B Cand B'); [$invB, $tokB] = invitation($rB, 'FX-B Cand B', $bEmail, 'submitted', $repB);
$sA = mksess($aId, "fxbca$RUN");
t('CAND-01', "candidate cannot open another candidate's report", function () use ($sA, $repB) {
    $r = openReport($sA, $repB);
    return [$r['code'] === 404 && has($r, 'Report not found') && !has($r, 'FX-B Cand B') && !has($r, 'FXB-EVAL-FEEDBACK'), "HTTP {$r['code']}, not-found=" . (has($r, 'Report not found') ? 'yes' : 'no')];
});
t('CAND-01', 'open-report POST path is refused too', function () use ($sA, $repB) {
    $r = post($sA, '/reports', ['_action' => 'open-report', 'report_id' => $repB]);
    return [has($r, 'Report not found') && !has($r, 'FXB-EVAL-FEEDBACK'), 'HTTP ' . $r['code']];
});
t('CAND-01', 'candidate can open own report', function () use ($sA, $repA) {
    $r = openReport($sA, $repA);
    return [$r['code'] === 200 && has($r, 'Overall score') && has($r, '70%'), "HTTP {$r['code']}, score shown=" . (has($r, '70%') ? 'yes' : 'no')];
});
t('CAND-04', 'candidate report view hides answers/feedback', function () use ($sA, $repA) {
    $r = openReport($sA, $repA);
    $leak = hasExact($r, 'Correct Answer') || has($r, 'FXB-EVAL-FEEDBACK') || has($r, 'FXB-SECRET-EXPLANATION') || hasExact($r, 'Question Breakdown &amp;');
    return [!$leak && has($r, 'Assessment completed'), 'leak=' . ($leak ? 'yes' : 'no')];
});
t('CAND-01', 'recruiter of another org cannot open the report', function () use ($sRecOther, $repA) {
    $r = openReport($sRecOther, $repA);
    return [$r['code'] === 404 && has($r, 'Report not found'), "HTTP {$r['code']}"];
});
t('CAND-01', 'assigned recruiter still opens the full report (staff view unchanged)', function () use ($sRec, $repA) {
    $r = openReport($sRec, $repA);
    return [$r['code'] === 200 && hasExact($r, 'Question Breakdown &amp;') && has($r, 'FX-B capital question'), "HTTP {$r['code']}, breakdown=" . (hasExact($r, 'Question Breakdown &amp;') ? 'yes' : 'no')];
});
t('CAND-01', 'admin opens any report', function () use ($sAdmin, $repB) {
    $r = openReport($sAdmin, $repB);
    return [$r['code'] === 200 && hasExact($r, 'Question Breakdown &amp;'), "HTTP {$r['code']}"];
});
t('CAND-04', 'public token page: completion + overall score only, no session needed', function () use ($tokA) {
    $r = http('GET', '/public-report?token=' . urlencode($tokA));
    $leak = hasExact($r, 'Correct Answer') || has($r, 'FXB-EVAL-FEEDBACK') || hasExact($r, 'Question Breakdown &amp;') || has($r, 'FXB-SECRET-EXPLANATION');
    return [$r['code'] === 200 && !$leak && has($r, 'Overall score') && has($r, '70%'), "HTTP {$r['code']}, leak=" . ($leak ? 'yes' : 'no')];
});

/* ============================================================ CAND-02 */
$vEmail = em(); // invited person who never registered
$rV = resume('FX-B Victim', $vEmail); $repV = report('FX-B Victim'); invitation($rV, 'FX-B Victim', $vEmail, 'submitted', $repV);
[$invVp, $tokVp] = invitation($rV, 'FX-B Victim', $vEmail, 'pending');
$jar = "$JAR/reg.txt";
http('GET', '/register', [], null, $jar);
$csrfPage = http('GET', '/register', [], null, $jar);
preg_match('/name="_csrf" value="([^"]+)"/', $csrfPage['body'], $m);
$reg = http('POST', '/register', ['_action' => 'register', '_csrf' => $m[1] ?? '', 'portal' => 'candidate', 'full_name' => 'FX-B Attacker', 'email' => $vEmail, 'password' => 'Attack#2026pw'], null, $jar);
$attId = (int)q('SELECT id FROM users WHERE email=?', [$vEmail]);
t('CAND-02', 'self-registration creates an unverified account; mail failure is explained', function () use ($reg, $attId) {
    $unv = $attId ? q('SELECT email_verified_at IS NULL AND email_verify_token_hash IS NOT NULL FROM users WHERE id=?', [$attId]) : 0;
    return [$attId > 0 && (int)$unv === 1 && (has($reg, 'contact your recruiter') || has($reg, 'We could not send')), "user=" . ($attId ?: 'none') . ", unverified+token=" . (int)$unv];
});
$sAtt = $attId ? mksess($attId, "fxbatt$RUN") : 'none';
t('CAND-02', 'unverified: dashboard shows Verify notice, not the score', function () use ($sAtt) {
    $r = http('GET', '/candidate-dashboard', [], $sAtt);
    return [has($r, 'Verify your email') && has($r, 'Resend verification email') && !has($r, '70%'), 'notice=' . (has($r, 'Verify your email') ? 'yes' : 'no') . ', score shown=' . (has($r, '70%') ? 'yes' : 'no')];
});
t('CAND-02', 'unverified: My Assessments hides invitations', function () use ($sAtt, $tokVp) {
    $r = http('GET', '/candidate-assessments', [], $sAtt);
    return [has($r, 'Verify your email') && !has($r, $tokVp), 'token exposed=' . (has($r, $tokVp) ? 'yes' : 'no')];
});
t('CAND-02', 'unverified: My Evaluation Reports and report view hidden', function () use ($sAtt, $repV) {
    $r1 = http('GET', '/candidate-reports', [], $sAtt);
    $r2 = openReport($sAtt, $repV);
    return [has($r1, 'Verify your email') && !has($r1, 'FX-B Java') && $r2['code'] === 404, 'list hidden=' . (!has($r1, 'FX-B Java') ? 'yes' : 'no') . ", report HTTP {$r2['code']}"];
});
t('CAND-02', 'Resend with mail unavailable shows the contact-recruiter message', function () use ($sAtt, $attId) {
    q('UPDATE users SET email_verify_sent_at=NOW() - INTERVAL 5 MINUTE WHERE id=?', [$attId]);
    $r = post($sAtt, '/candidate-dashboard', ['_action' => 'resend-verification']);
    return [has($r, "couldn&#039;t send the email; contact your recruiter") || has($r, "couldn't send the email; contact your recruiter") || has($r, 'We could not send'), 'HTTP ' . $r['code']];
});
t('CAND-02', 'expired verification link is refused', function () use ($attId) {
    $tok = bin2hex(random_bytes(32));
    q('UPDATE users SET email_verify_token_hash=?, email_verify_expires_at=NOW() - INTERVAL 1 MINUTE WHERE id=?', [hash('sha256', $tok), $attId]);
    http('GET', '/verify-email?token=' . $tok);
    $v = q('SELECT email_verified_at FROM users WHERE id=?', [$attId]);
    return [$v === null, 'verified=' . ($v === null ? 'no' : 'yes')];
});
$goodTok = bin2hex(random_bytes(32));
q('UPDATE users SET email_verify_token_hash=?, email_verify_expires_at=NOW() + INTERVAL 24 HOUR WHERE id=?', [hash('sha256', $goodTok), $attId]);
t('CAND-02', 'valid link verifies once; data then visible', function () use ($goodTok, $attId, $sAtt, $tokVp) {
    $r = http('GET', '/verify-email?token=' . $goodTok, [], null, sys_get_temp_dir() . '/fxb_v_' . $goodTok);
    $v = q('SELECT email_verified_at IS NOT NULL AND email_verify_token_hash IS NULL FROM users WHERE id=?', [$attId]);
    $a = http('GET', '/candidate-assessments', [], $sAtt);
    return [(int)$v === 1 && has($r, 'Your email is verified') && has($a, $tokVp), 'verified=' . (int)$v . ', invitations shown=' . (has($a, $tokVp) ? 'yes' : 'no')];
});
t('CAND-02', 'verification link is single-use', function () use ($goodTok) {
    $r = http('GET', '/verify-email?token=' . $goodTok, [], null, sys_get_temp_dir() . '/fxb_v2_' . $goodTok);
    return [has($r, 'invalid, has expired or was already used'), 'refused=' . (has($r, 'already used') ? 'yes' : 'no')];
});
t('CAND-02', 'pre-existing accounts are verified by the migration', function () {
    $c = (int)q("SELECT COUNT(*) FROM users WHERE id IN (1,6,8,9,23,70,657,698,699) AND email_verified_at IS NULL");
    return [$c === 0, "unverified pre-existing=$c"];
});

/* ============================================================ CAND-03 */
$tEmail = em();
$rT = resume('FX-B Timer', $tEmail); [$invT, $tokT] = invitation($rT, 'FX-B Timer', $tEmail);
$tj = "$JAR/timer.txt";
// CAND-06: the link first shows a "Before you start" page; the timer starts when Start is pressed.
$p0 = http('GET', '/candidate-assessment?token=' . urlencode($tokT), [], null, $tj);
$c0 = preg_match('/name="_csrf" value="([^"]+)"/', $p0['body'], $cm) ? $cm[1] : '';
http('POST', '/candidate-assessment?token=' . urlencode($tokT), ['_action' => 'start-assessment', '_csrf' => $c0], null, $tj);
$p1 = http('GET', '/candidate-assessment?token=' . urlencode($tokT), [], null, $tj);
$sec = static function (array $r): int { return preg_match('/let index=0,seconds=(\d+);/', $r['body'], $mm) ? (int)$mm[1] : -1; };
t('CAND-03', 'first open stores started_at and renders server time', function () use ($p1, $invT, $sec) {
    $st = q('SELECT started_at FROM assessment_invitations WHERE id=?', [$invT]);
    $s = $sec($p1);
    return [$st !== null && $s >= 1790 && $s <= 1800, "started_at=" . ($st ?: 'NULL') . ", seconds=$s"];
});
t('CAND-03', 'reload does not reset the timer', function () use ($invT, $tokT, $tj, $sec) {
    q('UPDATE assessment_invitations SET started_at=NOW() - INTERVAL 25 MINUTE WHERE id=?', [$invT]);
    $s = $sec(http('GET', '/candidate-assessment?token=' . urlencode($tokT), [], null, $tj));
    return [$s >= 290 && $s <= 300, "seconds after 25 min=$s"];
});
t('CAND-03', 'browser auto-submit at zero syncs answers before submitting', function () use ($p1) {
    return [has($p1, 'if(seconds<=0){syncHidden();'), 'auto-submit code present=' . (has($p1, 'if(seconds<=0){syncHidden();') ? 'yes' : 'no')];
});
t('CAND-03', 'submission within limit + grace is on time', function () use ($invT, $tokT, $tj) {
    q('UPDATE assessment_invitations SET started_at=NOW() - INTERVAL 31 MINUTE WHERE id=?', [$invT]);
    http('POST', '/candidate-assessment?token=' . urlencode($tokT), ['_action' => 'submit-assessment', 'token' => $tokT, 'answer_0' => 'A) Paris'], null, $tj);
    $row = q("SELECT CONCAT(status,'|',submitted_late) FROM assessment_invitations WHERE id=?", [$invT]);
    return [$row === 'submitted|0', "invitation=$row"];
});
$lEmail = em();
$rL = resume('FX-B Late', $lEmail); [$invL, $tokL] = invitation($rL, 'FX-B Late', $lEmail);
q('UPDATE assessment_invitations SET started_at=NOW() - INTERVAL 40 MINUTE WHERE id=?', [$invL]);
$lj = "$JAR/late.txt";
$sub = http('POST', '/candidate-assessment?token=' . urlencode($tokL), ['_action' => 'submit-assessment', 'token' => $tokL, 'answer_0' => 'A) Paris'], null, $lj);
$repL = (int)q('SELECT evaluation_report_id FROM assessment_invitations WHERE id=?', [$invL]);
t('CAND-03', 'late submission saved and flagged (invitation, report, audit)', function () use ($invL, $repL) {
    $inv = q("SELECT CONCAT(status,'|',submitted_late) FROM assessment_invitations WHERE id=?", [$invL]);
    $rep = $repL ? (int)q('SELECT submitted_late FROM candidate_evaluation_reports WHERE id=?', [$repL]) : -1;
    $aud = $repL ? (int)q("SELECT COUNT(*) FROM audit_log WHERE action='assessment_submitted_late' AND entity_id=?", [$repL]) : 0;
    return [$inv === 'submitted|1' && $rep === 1 && $aud === 1, "invitation=$inv, report flag=$rep, audit=$aud"];
});
t('CAND-03', 'staff report view shows "Submitted late" badge', function () use ($sRec, $repL) {
    $r = openReport($sRec, $repL);
    $l = http('GET', '/reports', [], $sRec);
    return [has($r, 'Submitted late') && has($l, 'Submitted late'), 'report=' . (has($r, 'Submitted late') ? 'yes' : 'no') . ', list=' . (has($l, 'Submitted late') ? 'yes' : 'no')];
});
t('CAND-04', 'after submit the candidate lands on a summary without answers', function () use ($sub) {
    $leak = hasExact($sub, 'Correct Answer') || hasExact($sub, 'Question Breakdown &amp;') || has($sub, 'FXB-SECRET-EXPLANATION');
    return [has($sub, 'Overall score') && !$leak, 'leak=' . ($leak ? 'yes' : 'no') . ', score=' . (has($sub, 'Overall score') ? 'yes' : 'no')];
});

echo "\nGroup B: " . ($total - $fails) . "/$total passed\n";
exit($fails ? 1 : 0);
