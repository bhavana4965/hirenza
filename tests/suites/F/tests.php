<?php
// Group F tests: php tests.php <BASE_URL> <DB_NAME>
// Creates its own tagged fixtures (QAF ...), prints "PASS|FAIL <id> <title> | <actual>" per case and a summary.
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_fixf', '/');
$DBN = $argv[2] ?? 'hz_fixf';
if (in_array(strtolower($DBN), ['talentassessmentdb'], true)) { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$db = new PDO("mysql:host=localhost;dbname={$DBN};charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
const SESS_DIR = 'C:/xampp/tmp';
$TAG = 'QAF' . substr(bin2hex(random_bytes(3)), 0, 5);
$LOG = 'C:/xampp/apache/logs/error.log';
$logStart = is_file($LOG) ? filesize($LOG) : 0;

/* ------------------------------------------------------------ helpers */
function ins(string $sql, array $p): int { global $db; $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(string $sql, array $p = []) { global $db; $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
function qa(string $sql, array $p = []): array { global $db; $st = $db->prepare($sql); $st->execute($p); return $st->fetchAll(); }
function hasCol(string $t, string $c): bool { return (bool)q("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?", [$t, $c]); }

/** Write a session file the way login does (plus extra keys). Copies a session version column if another group added one. */
function mksess(int $uid, string $sid, array $extra = []): void {
    global $db;
    $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
    $user = ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image'] ?? null];
    $s = ['user' => $user, 'csrf' => 'qaf-csrf-' . $sid, 'last_activity' => time()];
    if (array_key_exists('session_version', $u)) { $s['user']['session_version'] = (int)$u['session_version']; $s['session_version'] = (int)$u['session_version']; }
    $s = $extra + $s;
    $out = '';
    foreach ($s as $k => $v) { $out .= $k . '|' . serialize($v); }
    file_put_contents(SESS_DIR . '/sess_' . $sid, $out);
}
/** The flash message left in a session (after a request that redirected without following). */
function sessFlash(string $sid): string {
    $raw = (string)@file_get_contents(SESS_DIR . '/sess_' . $sid);
    if (!preg_match('/_flash\|a:2:\{s:4:"type";s:\d+:"[a-z]+";s:7:"message";s:(\d+):"/', $raw, $m, PREG_OFFSET_CAPTURE)) return '';
    return substr($raw, $m[0][1] + strlen($m[0][0]), (int)$m[1][0]);
}
function req(string $method, string $path, array $post = [], ?string $sid = null, bool $follow = true) {
    global $BASE;
    $ch = curl_init($BASE . $path);
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_TIMEOUT => 90];
    if ($sid) $opt[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = http_build_query($post + ['_csrf' => 'qaf-csrf-' . $sid]); }
    curl_setopt_array($ch, $opt);
    return $ch;
}
function run($ch): array { $body = (string)curl_exec($ch); $i = curl_getinfo($ch); curl_close($ch); return ['code' => (int)$i['http_code'], 'body' => $body, 'url' => (string)$i['url']]; }
function get(string $path, string $sid): array { return run(req('GET', $path, [], $sid)); }
function post(string $path, array $data, string $sid, bool $follow = true): array { return run(req('POST', $path, $data, $sid, $follow)); }
/** Truly parallel requests (curl_multi). */
function parallel(array $handles): array {
    $mh = curl_multi_init();
    foreach ($handles as $h) curl_multi_add_handle($mh, $h);
    do { $st = curl_multi_exec($mh, $running); if ($running) curl_multi_select($mh, 1.0); } while ($running && $st === CURLM_OK);
    $out = [];
    foreach ($handles as $k => $h) { $out[$k] = ['code' => (int)curl_getinfo($h, CURLINFO_HTTP_CODE), 'body' => (string)curl_multi_getcontent($h)]; curl_multi_remove_handle($mh, $h); curl_close($h); }
    curl_multi_close($mh);
    return $out;
}
function has(string $body, string $needle): bool { return stripos($body, $needle) !== false; }
function plain(string $html): string { return html_entity_decode(strip_tags((string)preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'); }

$results = [];
function t(string $id, string $title, callable $fn): void {
    global $results;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage() . ' @' . $e->getLine(); }
    $results[] = $ok;
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ' ' . $title . ' | ' . preg_replace('/\s+/', ' ', (string)$actual) . "\n";
}

/* ------------------------------------------------------------ fixtures */
$db->prepare('INSERT IGNORE INTO clients (name, interviews_required, notify_candidates, is_active, sort_order) VALUES (?,1,0,1,900)')->execute(["$TAG Iv Client"]);
$db->prepare('INSERT IGNORE INTO clients (name, interviews_required, notify_candidates, is_active, sort_order) VALUES (?,0,0,1,901)')->execute(["$TAG Direct Client"]);
$IVC = "$TAG Iv Client"; $DIRC = "$TAG Direct Client";
$pw = password_hash('Qaf-unused-' . bin2hex(random_bytes(6)), PASSWORD_DEFAULT);
$AM2 = ins("INSERT INTO users (email, full_name, hashed_password, role, organization_name, is_active, email_verified_at) VALUES (?,?,?,'account_manager','Pamten',1,NOW())", [strtolower($TAG) . '.1@example.test', "$TAG AM Two", $pw]);
$STAFF = ins("INSERT INTO users (email, full_name, hashed_password, role, organization_name, is_active, email_verified_at) VALUES (?,?,?,'recruiter','Pamten',1,NOW())", [strtolower($TAG) . '.2@example.test', "$TAG Staff Three", $pw]);
$jn = 0;
function mkJob(string $client, int $owner = 70, string $org = 'Pamten', array $assign = [1, 6], string $status = 'Open'): int {
    global $TAG, $jn; $jn++;
    $id = ins('INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [$owner, $org, null, "$TAG Job $jn", $client, $TAG . '-' . $jn, "Java SQL $TAG", 'High', '30 Days', 'Full-Time', 5, $status]);
    foreach ($assign as $a) ins('INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)', [$id, $a, $owner]);
    return $id;
}
$cn = 0;
function mkResume(int $job, string $status = 'Pending', float $score = 80, string $assess = 'Not Started'): int {
    global $TAG, $cn; $cn++;
    $id = ins('INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status) VALUES (?,?,?,?,?,?,?,?)',
        [$job, 1, "$TAG Cand $cn", strtolower($TAG) . '.c' . $cn . '@example.test', "c$cn.pdf", "Java SQL", $status, $assess]);
    ins("INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,matched_skills,skill_gaps) VALUES (?,?,?,?,'[]','[]')", [$job, $id, $score, $score]);
    return $id;
}
function mkGen(int $job): int { return ins("INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,1,5,'Medium','Mixed','{\"duration_minutes\":30,\"questions\":[]}')", [$job]); }
/** Selected report with a submitted invitation for a new resume. Returns [reportId, resumeId]. */
function mkReport(int $job): array {
    $res = mkResume($job, 'Resume Shortlisted', 80, 'Submitted');
    $gen = mkGen($job);
    $name = q('SELECT candidate_name FROM candidate_resumes WHERE id=?', [$res]);
    $rep = ins("INSERT INTO candidate_evaluation_reports (assessment_generation_id,candidate_name,candidate_answers,evaluations,total_score,max_score,job_knowledge_match,is_selected,selected_by_user_id,submitted_by_user_id) VALUES (?,?,'[]','[]',8,10,80,1,1,1)", [$gen, $name]);
    ins("INSERT INTO assessment_invitations (assessment_generation_id,candidate_resume_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id,evaluation_report_id) VALUES (?,?,?,?,?,'submitted',0,'link_ready',30,1,?)",
        [$gen, $res, $name, q('SELECT candidate_email FROM candidate_resumes WHERE id=?', [$res]), 'qaf-' . bin2hex(random_bytes(12)), $rep]);
    return [$rep, $res];
}
function ver(string $table, int $id): int { return (int)q("SELECT row_version FROM {$table} WHERE id=?", [$id]); }
function d(int $days): string { return date('Y-m-d', time() + $days * 86400); }
function ivPost(int $rep, array $levels, $ver, array $extra = []): array {
    $p = ['_action' => 'save-interview-schedule', 'return_to' => 'reports', 'report_id' => $rep] + $extra;
    if ($ver !== null) $p['row_version'] = $ver;
    foreach ($levels as $lv => [$date, $time, $st]) { $p["iv[$lv][date]"] = $date; $p["iv[$lv][time]"] = $time; $p["iv[$lv][status]"] = $st; $p["iv[$lv][mode]"] = ''; $p["iv[$lv][details]"] = ''; }
    return $p;
}
function auditCount(string $action, int $entityId): int { return (int)q('SELECT COUNT(*) FROM audit_log WHERE action=? AND entity_id=?', [$action, $entityId]); }

$S = ['am' => 'qafam' . $TAG, 'am2' => 'qafamtwo' . $TAG, 'adm' => 'qafadm' . $TAG, 'rec' => 'qafrec' . $TAG, 'rec6' => 'qafrecsix' . $TAG, 'rec699' => 'qafrecother' . $TAG, 'am698' => 'qafamother' . $TAG];
$S = array_map(static fn($s) => strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $s)), $S);
mksess(70, $S['am']); mksess($AM2, $S['am2']); mksess(657, $S['adm']); mksess(1, $S['rec']); mksess(6, $S['rec6']); mksess(699, $S['rec699']); mksess(698, $S['am698']);

/* ============================================================ AM-05 / REC-17 */
$jobD = mkJob($DIRC);
[$repA, $resA] = mkReport($jobD);
t('AM-05a', 'Reject without a reason is refused on the server', function () use ($repA, $S) {
    post('/reports', ['_action' => 'am-onboarding-decision', 'report_id' => $repA, 'decision' => 'reject', 'return_to' => 'reports'], $S['am'], false);
    $dec = q('SELECT onboarding_decision FROM candidate_evaluation_reports WHERE id=?', [$repA]);
    $fl = sessFlash($S['am']);
    return [$dec === 'pending' && has($fl, 'reason'), "decision=$dec; flash=$fl"];
});
t('AM-05b', 'Reject with a reason: stored, audited, closed reason shows it', function () use ($repA, $S, $TAG) {
    $why = "$TAG client feedback: not enough AWS depth";
    post('/reports', ['_action' => 'am-onboarding-decision', 'report_id' => $repA, 'decision' => 'reject', 'onboarding_notes' => $why, 'return_to' => 'reports'], $S['am'], false);
    $r = qa('SELECT onboarding_decision, onboarding_notes, closed_reason FROM candidate_evaluation_reports WHERE id=?', [$repA])[0];
    $aud = (string)q("SELECT details FROM audit_log WHERE action='onboarding_decision' AND entity_id=? ORDER BY id DESC LIMIT 1", [$repA]);
    $ok = $r['onboarding_decision'] === 'rejected' && $r['onboarding_notes'] === $why && has((string)$r['closed_reason'], 'AWS depth') && has($aud, 'AWS depth');
    return [$ok, "decision={$r['onboarding_decision']}; closed_reason={$r['closed_reason']}; audit has reason=" . (has($aud, 'AWS depth') ? 'yes' : 'no')];
});
t('REC-17a', 'Recruiter notification names the AM rejection reason', function () use ($repA) {
    $m = (string)q("SELECT message FROM recruiter_notifications WHERE report_id=? AND type='am_onboarding_decision' AND user_id=1 ORDER BY id DESC LIMIT 1", [$repA]);
    return [has($m, 'Reason:') && has($m, 'AWS depth'), $m];
});
t('REC-17b', 'Closed Candidates and the report page show the reason to the recruiter', function () use ($repA, $S) {
    $cc = plain(get('/closed-candidates', $S['rec'])['body']);
    get('/report?id=' . $repA, $S['rec']);
    $rp = plain(get('/report', $S['rec'])['body']);
    return [has($cc, 'AWS depth') && has($rp, 'AWS depth') && has($cc, 'status the candidate had before closing'), 'closed list: ' . (has($cc, 'AWS depth') ? 'reason shown' : 'missing') . '; report: ' . (has($rp, 'AWS depth') ? 'reason shown' : 'missing') . '; subtitle fixed: ' . (has($cc, 'status the candidate had before closing') ? 'yes' : 'no')];
});
t('AM-05c', 'Reports page has the confirmation modal (Reject / Mark Onboarded)', function () use ($S) {
    $b = get('/reports', $S['am'])['body'];
    return [has($b, 'hzfConfirmModal') && has($b, "'Reject candidate'") && has($b, "'Mark Onboarded'") && has($b, 'onboarding_notes'), has($b, 'hzfConfirmModal') ? 'modal present' : 'no modal'];
});
$jobC = mkJob($DIRC);
t('AM-05d', 'Close role needs a reason (min 5); with a reason it is stored and audited', function () use ($jobC, $S) {
    post('/dashboard', ['_action' => 'toggle-jd-status', 'source_material_id' => $jobC, 'job_status' => 'Closed', 'status_reason' => 'no'], $S['am']);
    $st1 = q('SELECT job_status FROM jd_uploads WHERE id=?', [$jobC]);
    $r = post('/dashboard', ['_action' => 'toggle-jd-status', 'source_material_id' => $jobC, 'job_status' => 'Closed', 'status_reason' => 'Client put the role on ice'], $S['am']);
    $row = qa('SELECT job_status, status_reason FROM jd_uploads WHERE id=?', [$jobC])[0];
    $aud = auditCount('job_status_changed', $jobC);
    return [$st1 === 'Open' && $row['job_status'] === 'Closed' && $row['status_reason'] === 'Client put the role on ice' && $aud === 1 && has($r['body'], 'hzfConfirmModal'), "without reason: $st1; with reason: {$row['job_status']} ({$row['status_reason']}); audits=$aud"];
});
[$repOn] = mkReport($jobD);
t('AM-05e/CONC-09', 'Mark Onboarded double click (parallel): one change, one audit, one notification per person', function () use ($repOn, $S) {
    $h = [];
    for ($i = 0; $i < 2; $i++) $h[] = req('POST', '/reports', ['_action' => 'am-onboarding-decision', 'report_id' => $repOn, 'decision' => 'onboard'], $S['am']);
    $res = parallel($h);
    $dec = q('SELECT onboarding_decision FROM candidate_evaluation_reports WHERE id=?', [$repOn]);
    $aud = auditCount('onboarding_decision', $repOn);
    $notes = (int)q("SELECT COUNT(*) FROM recruiter_notifications WHERE report_id=? AND type='am_onboarding_decision'", [$repOn]);
    $people = (int)q("SELECT COUNT(DISTINCT user_id) FROM recruiter_notifications WHERE report_id=? AND type='am_onboarding_decision'", [$repOn]);
    $noChange = has($res[0]['body'] . $res[1]['body'], 'No change');
    return [$dec === 'onboarded' && $aud === 1 && $notes === $people && $people >= 1 && $noChange, "decision=$dec; audits=$aud; notifications=$notes for $people people; second told 'No change'=" . ($noChange ? 'yes' : 'no')];
});

/* ============================================================ AM-06 */
$jobI = mkJob($IVC);
[$rep6] = mkReport($jobI);
t('AM-06a', 'Scheduling a future interview still works', function () use ($rep6, $S) {
    $r = post('/reports', ivPost($rep6, ['L1' => [d(3), '10:00', 'Scheduled']], ver('candidate_evaluation_reports', $rep6)), $S['am']);
    $st = q("SELECT status FROM candidate_interviews WHERE report_id=? AND level='L1'", [$rep6]);
    return [$st === 'Scheduled', "L1=$st"];
});
t('AM-06b', 'A result cannot be saved for an interview still in the future', function () use ($rep6, $S) {
    $r = post('/reports', ivPost($rep6, ['L1' => [d(3), '10:00', 'Selected / Proceed to Next Level']], ver('candidate_evaluation_reports', $rep6)), $S['am']);
    $st = q("SELECT status FROM candidate_interviews WHERE report_id=? AND level='L1'", [$rep6]);
    return [$st === 'Scheduled' && has(plain($r['body']), 'You can record a result after the interview time'), "L1=$st; message " . (has(plain($r['body']), 'after the interview time') ? 'shown' : 'missing')];
});
t('AM-06c', 'A result with a past date/time is still allowed', function () use ($rep6, $S) {
    post('/reports', ivPost($rep6, ['L1' => [d(-1), '10:00', 'Selected / Proceed to Next Level']], ver('candidate_evaluation_reports', $rep6)), $S['am']);
    $st = q("SELECT status FROM candidate_interviews WHERE report_id=? AND level='L1'", [$rep6]);
    return [$st === 'Selected / Proceed to Next Level', "L1=$st"];
});
t('AM-06d', 'Interview modal script mirrors the rule in the browser', function () use ($S) {
    $b = get('/reports', $S['am'])['body'];
    return [has($b, 'You can record a result after the interview time') && has($b, 'ivRowVersion'), has($b, 'ivRowVersion') ? 'version field + rule present' : 'missing'];
});

/* ============================================================ AM-10 */
$orphanTitle = "$TAG Orphan QA Engineer";
$jobO = ins('INSERT INTO jd_uploads (user_id,organization_name,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (70,?,?,?,?,?,?,?,?,1,?)', ['Pamten', $orphanTitle, $DIRC, $TAG . '-ORPH', 'QA text', 'High', '30 Days', 'Full-Time', 'Open']);
t('AM-10a', 'Unassigned JD is listed on Opportunities for the uploader with Not assigned + Assign', function () use ($S, $orphanTitle) {
    $b = get('/opportunities', $S['am'])['body'];
    $p = plain($b);
    return [has($p, $orphanTitle) && has($p, 'Not assigned') && has($b, 'hzfOpenAssign('), has($p, $orphanTitle) ? 'listed' : 'not listed'];
});
t('AM-10b', 'Visible to another AM of the organisation and to Admin; not to another organisation', function () use ($S, $orphanTitle) {
    $a2 = has(plain(get('/opportunities', $S['am2'])['body']), $orphanTitle);
    $ad = has(plain(get('/opportunities', $S['adm'])['body']), $orphanTitle);
    $ot = has(plain(get('/opportunities', $S['am698'])['body']), $orphanTitle);
    return [$a2 && $ad && !$ot, "same-org AM=" . ($a2 ? 'yes' : 'no') . "; admin=" . ($ad ? 'yes' : 'no') . "; other org=" . ($ot ? 'yes' : 'no')];
});
t('AM-10c', 'Assign action from Opportunities assigns the job (org AM)', function () use ($S, $jobO) {
    post('/opportunities', ['_action' => 'assign-job', 'source_material_ids' => [$jobO], 'assignee_ids' => [1]], $S['am2']);
    $n = (int)q('SELECT COUNT(*) FROM jd_assignments WHERE source_material_id=? AND assigned_to_user_id=1', [$jobO]);
    return [$n === 1, "assignments=$n"];
});
t('AM-10d', 'Assigned jobs of the AM are still listed (regression)', function () use ($S, $jobC) {
    $p = plain(get('/opportunities', $S['am'])['body']);
    $title = q('SELECT role_or_topic FROM jd_uploads WHERE id=?', [$jobC]);
    return [has($p, $title), has($p, $title) ? 'listed' : 'missing'];
});

/* ============================================================ AM-11 */
t('AM-11a', 'Extend SLA on a Closed job is refused and the status stays Closed', function () use ($S, $jobC) {
    $aid = (int)q('SELECT id FROM jd_assignments WHERE source_material_id=? ORDER BY id LIMIT 1', [$jobC]);
    $due0 = q('SELECT due_at FROM jd_assignments WHERE id=?', [$aid]);
    $r = post('/dashboard', ['_action' => 'extend-assignment-deadline', 'assignment_id' => $aid, 'extend_days' => 7], $S['am']);
    $st = q('SELECT job_status FROM jd_uploads WHERE id=?', [$jobC]);
    $due1 = q('SELECT due_at FROM jd_assignments WHERE id=?', [$aid]);
    return [$st === 'Closed' && $due0 === $due1 && has(plain($r['body']), 'Reopen the job first'), "status=$st; due unchanged=" . ($due0 === $due1 ? 'yes' : 'no')];
});
t('AM-11b', 'Reopen job needs a reason; with one it reopens and is audited', function () use ($S, $jobC) {
    post('/dashboard', ['_action' => 'toggle-jd-status', 'source_material_id' => $jobC, 'job_status' => 'Open'], $S['am2']);
    $st1 = q('SELECT job_status FROM jd_uploads WHERE id=?', [$jobC]);
    post('/dashboard', ['_action' => 'toggle-jd-status', 'source_material_id' => $jobC, 'job_status' => 'Open', 'status_reason' => 'Client restarted hiring'], $S['am2']);
    $st2 = q('SELECT job_status FROM jd_uploads WHERE id=?', [$jobC]);
    $aud = auditCount('job_reopened', $jobC);
    return [$st1 === 'Closed' && $st2 === 'Open' && $aud === 1, "without reason=$st1; with reason (org AM)=$st2; audits=$aud"];
});
t('AM-11c', 'Extend SLA on an Open job works and never changes the status', function () use ($S, $jobC) {
    $aid = (int)q('SELECT id FROM jd_assignments WHERE source_material_id=? ORDER BY id LIMIT 1', [$jobC]);
    $due0 = q('SELECT due_at FROM jd_assignments WHERE id=?', [$aid]);
    post('/dashboard', ['_action' => 'extend-assignment-deadline', 'assignment_id' => $aid, 'extend_days' => 7], $S['am']);
    $due1 = q('SELECT due_at FROM jd_assignments WHERE id=?', [$aid]);
    $st = q('SELECT job_status FROM jd_uploads WHERE id=?', [$jobC]);
    return [$due1 > $due0 && $st === 'Open', "due $due0 -> $due1; status=$st"];
});
t('AM-11d', 'Edit Role cannot close/reopen without the reason flow', function () use ($S, $jobC) {
    $j = qa('SELECT * FROM jd_uploads WHERE id=?', [$jobC])[0];
    post('/dashboard', ['_action' => 'edit-jd-role', 'source_material_id' => $jobC, 'role_or_topic' => $j['role_or_topic'], 'priority' => $j['priority'], 'time_limit' => $j['time_limit'], 'job_type' => $j['job_type'], 'budget' => '', 'vacancies' => $j['vacancies'], 'job_status' => 'Closed', 'extracted_text' => $j['extracted_text']], $S['am']);
    $st = q('SELECT job_status FROM jd_uploads WHERE id=?', [$jobC]);
    return [$st === 'Open', "status=$st"];
});

/* ============================================================ ADM-04 */
t('ADM-04a', 'User Management: role change asks for confirmation naming user, old and new role; Actions reachable', function () use ($S) {
    $b = get('/user-management', $S['adm'])['body'];
    return [has($b, 'hzfRoleConfirm(this') && has($b, 'function hzfRoleConfirm') && has($b, 'Reset password'), has($b, 'hzfRoleConfirm(this') ? 'confirm wired' : 'no confirm'];
});
t('ADM-04b', 'Role change itself still works (server)', function () use ($S, $STAFF) {
    post('/user-management', ['_action' => 'admin-user-role', 'user_id' => $STAFF, 'role' => 'hr'], $S['adm']);
    $r = q('SELECT role FROM users WHERE id=?', [$STAFF]);
    return [$r === 'hr', "role=$r"];
});

/* ============================================================ ADM-06 */
$jobR = mkJob($IVC);
[$repR] = mkReport($jobR);
t('ADM-06a', 'Reopen after L1 Rejected: L1 kept as history, next step offered, status Reopened', function () use ($S, $repR) {
    post('/reports', ivPost($repR, ['L1' => [d(-2), '11:00', 'Rejected']], ver('candidate_evaluation_reports', $repR)), $S['am']);
    $dec0 = q('SELECT onboarding_decision FROM candidate_evaluation_reports WHERE id=?', [$repR]);
    post('/closed-candidates', ['_action' => 'reopen-candidate', 'report_id' => $repR, 'reason' => 'Client wants a second look'], $S['adm'], false);
    $fl = sessFlash($S['adm']);
    $row = qa('SELECT onboarding_decision, reopened_at, reopen_history FROM candidate_evaluation_reports WHERE id=?', [$repR])[0];
    $active = (int)q("SELECT COUNT(*) FROM candidate_interviews WHERE report_id=? AND level='L1' AND removed_at IS NULL", [$repR]);
    $p = plain(get('/reports', $S['am'])['body']);
    $ok = $dec0 === 'rejected' && $row['onboarding_decision'] === 'pending' && $active === 0 && has((string)$row['reopen_history'], 'L1 Rejected before reopen on') && !empty($row['reopened_at']) && has($fl, 'schedule L1 again') && has($p, 'Reopened') && has($p, 'L1 Rejected before reopen on');
    return [$ok, "before=$dec0; after={$row['onboarding_decision']}; active L1 rows=$active; history={$row['reopen_history']}; flash=$fl"];
});
t('ADM-06b', 'AM can schedule L1 again; Reopened clears, history stays', function () use ($S, $repR) {
    post('/reports', ivPost($repR, ['L1' => [d(4), '09:30', 'Scheduled']], ver('candidate_evaluation_reports', $repR)), $S['am']);
    $row = qa("SELECT r.reopened_at, r.reopen_history, i.status FROM candidate_evaluation_reports r LEFT JOIN candidate_interviews i ON i.report_id=r.id AND i.level='L1' AND i.removed_at IS NULL WHERE r.id=?", [$repR])[0];
    return [$row['status'] === 'Scheduled' && empty($row['reopened_at']) && has((string)$row['reopen_history'], 'L1 Rejected'), "L1={$row['status']}; reopened_at=" . ($row['reopened_at'] ?: 'cleared')];
});

/* ============================================================ ADM-08 */
t('ADM-08a', 'Client switches show meaning + value and confirm the effect', function () use ($S, $IVC) {
    $b = get('/client-master', $S['adm'])['body'];
    $p = plain($b);
    // the switches are icon buttons (fix11): meaning + value are in each button's tooltip / accessible name
    return [has($b, 'aria-label="Interviews required: Yes') && has($b, 'aria-label="Email candidates: No') && has($b, 'Turn OFF client interviews for') && has($b, 'open job'), (has($b, 'aria-label="Interviews required: Yes') ? 'labels ok' : 'labels missing') . '; ' . (has($b, 'Turn OFF client interviews') ? 'confirm ok' : 'confirm missing')];
});
t('ADM-08b', 'Switch change works; add-client message reports both settings', function () use ($S, $TAG, $DIRC) {
    $cid = (int)q('SELECT id FROM clients WHERE name=?', [$DIRC]);
    post('/client-master', ['_action' => 'admin-client-update', 'client_id' => $cid, 'field' => 'notify_candidates', 'value' => 1], $S['adm']);
    $v = (int)q('SELECT notify_candidates FROM clients WHERE id=?', [$cid]);
    post('/client-master', ['_action' => 'admin-client-update', 'client_id' => $cid, 'field' => 'notify_candidates', 'value' => 0], $S['adm']);
    $r = post('/client-master', ['_action' => 'admin-client-add', 'name' => "$TAG Added Client", 'interviews_required' => 1], $S['adm'], false);
    $fl = sessFlash($S['adm']);
    return [$v === 1 && has($fl, 'email candidates about interviews: No') && has($fl, 'interviews required: Yes'), "toggle=$v; flash=$fl"];
});

/* ============================================================ CONC-06 */
$jobX = mkJob($IVC);
[$repX] = mkReport($jobX);
t('CONC-06a', 'Two AMs schedule L1 at the same moment: one saved, the other refused, one candidate email', function () use ($S, $repX) {
    $v = ver('candidate_evaluation_reports', $repX);
    $mail0 = auditCount('candidate_interview_email', $repX);
    $res = parallel([
        req('POST', '/reports', ivPost($repX, ['L1' => [d(5), '10:00', 'Scheduled']], $v), $S['am']),
        req('POST', '/reports', ivPost($repX, ['L1' => [d(5), '15:30', 'Scheduled']], $v), $S['am2']),
    ]);
    $conf = 0; $ok = 0;
    foreach ($res as $r) { $p = plain($r['body']); if (has($p, 'This candidate was changed by')) $conf++; elseif (has($p, 'Interview progress saved')) $ok++; }
    $mails = auditCount('candidate_interview_email', $repX) - $mail0;
    $saved = auditCount('interview_saved', $repX);
    return [$conf === 1 && $ok === 1 && $mails === 1 && $saved === 1, "success=$ok; conflict=$conf; candidate emails=$mails; interview_saved audits=$saved"];
});
t('CONC-06b', 'Stale form (sequential): refused with who/when, nothing overwritten', function () use ($S, $repX) {
    $v = ver('candidate_evaluation_reports', $repX);
    post('/reports', ivPost($repX, ['L1' => [d(6), '12:00', 'Rescheduled']], $v), $S['am2']);
    $r = post('/reports', ivPost($repX, ['L1' => [d(7), '16:00', 'Rescheduled']], $v), $S['am']);
    $t = q("SELECT CONCAT(interview_date,' ',interview_time) FROM candidate_interviews WHERE report_id=? AND level='L1'", [$repX]);
    $p = plain($r['body']);
    return [has($p, "changed by") && has($p, 'AM Two') && str_starts_with((string)$t, d(6) . ' 12:00'), "kept=$t; message=" . (preg_match('/This candidate was changed by[^.]*\.[^.]*\./', $p, $m) ? $m[0] : 'none')];
});

/* ============================================================ CONC-07 */
$jobY = mkJob($IVC);
[$repY] = mkReport($jobY);
post('/reports', ivPost($repY, ['L1' => [d(-3), '10:00', 'Selected / Proceed to Next Level'], 'L2' => [d(4), '10:00', 'Scheduled']], ver('candidate_evaluation_reports', $repY)), $S['am']);
t('CONC-07a', 'Admin removes L2; an AM form opened before cannot bring it back', function () use ($S, $repY) {
    $vAm = ver('candidate_evaluation_reports', $repY);
    post('/reports', ['_action' => 'admin-remove-interview-level', 'report_id' => $repY, 'level' => 'L2', 'reason' => 'Added by mistake'], $S['adm'], false);
    $fl = sessFlash($S['adm']);
    $r = post('/reports', ivPost($repY, ['L1' => [d(-3), '10:00', 'Selected / Proceed to Next Level'], 'L2' => [d(4), '10:00', 'Scheduled']], $vAm), $S['am']);
    $removed = q("SELECT removed_at IS NOT NULL FROM candidate_interviews WHERE report_id=? AND level='L2'", [$repY]);
    return [has($fl, 'L2 interview removed') && (int)$removed === 1 && has(plain($r['body']), 'This candidate was changed by') && !has(plain($r['body']), 'Interview progress saved'), "admin=$fl; L2 still removed=" . ((int)$removed ? 'yes' : 'no')];
});
t('CONC-07b', 'Admin remove vs AM result in parallel (3 runs): never both told success; state matches', function () use ($S) {
    global $IVC; $runs = [];
    $allOk = true;
    for ($i = 0; $i < 3; $i++) {
        $job = mkJob($IVC); [$rep] = mkReport($job);
        post('/reports', ivPost($rep, ['L1' => [d(-3), '10:00', 'Selected / Proceed to Next Level'], 'L2' => [d(2), '10:00', 'Scheduled']], ver('candidate_evaluation_reports', $rep)), $S['am']);
        $v = ver('candidate_evaluation_reports', $rep);
        $nb = (int)q("SELECT COUNT(*) FROM recruiter_notifications WHERE report_id=? AND type='interview_level_removed'", [$rep]);
        $res = parallel([
            'adm' => req('POST', '/reports', ['_action' => 'admin-remove-interview-level', 'report_id' => $rep, 'level' => 'L2', 'reason' => 'Parallel test'], $S['adm'], false),
            'am' => req('POST', '/reports', ivPost($rep, ['L1' => [d(-3), '10:00', 'Selected / Proceed to Next Level'], 'L2' => [d(-1), '10:00', 'Selected']], $v), $S['am'], false),
        ]);
        $admOk = has(sessFlash($S['adm']), 'L2 interview removed');
        $amOk = $res['am']['code'] === 302 && has(sessFlash($S['am']), 'Interview progress saved');
        $row = qa("SELECT status, removed_at FROM candidate_interviews WHERE report_id=? AND level='L2'", [$rep])[0];
        $na = (int)q("SELECT COUNT(*) FROM recruiter_notifications WHERE report_id=? AND type='interview_level_removed'", [$rep]) - $nb;
        $consistent = ($admOk xor $amOk) && ($admOk ? ($row['removed_at'] !== null && $na > 0) : ($row['removed_at'] === null && $row['status'] === 'Selected' && $na === 0));
        $allOk = $allOk && $consistent;
        $runs[] = ($admOk ? 'admin' : '') . ($amOk ? 'am' : '') . ' won/' . ($row['removed_at'] ? 'removed' : $row['status']) . "/notif=$na";
        get('/reports', $S['am']); // consume flash
    }
    return [$allOk, implode('; ', $runs)];
});

/* ============================================================ CONC-08 */
t('CONC-08a', 'Shortlist vs Disqualify in parallel (3 runs): one wins, the other is told it changed', function () use ($S) {
    global $IVC; $runs = []; $allOk = true;
    for ($i = 0; $i < 3; $i++) {
        $job = mkJob($IVC); $res = mkResume($job, 'Pending', 80);
        $v = ver('candidate_resumes', $res);
        parallel([
            req('POST', '/match', ['_action' => 'submit-screening-checklist', 'resume_id' => $res, 'screening_decision' => 'shortlisted', 'screening_checks[0]' => 'interested', 'screening_checks[1]' => 'notice_period', 'row_version' => $v], $S['rec'], false),
            req('POST', '/match', ['_action' => 'submit-screening-checklist', 'resume_id' => $res, 'screening_decision' => 'disqualified', 'row_version' => $v], $S['rec6'], false),
        ]);
        $fa = sessFlash($S['rec']); $fb = sessFlash($S['rec6']);
        $st = q('SELECT screening_status FROM candidate_resumes WHERE id=?', [$res]);
        $aWon = has($fa, 'marked as Resume Shortlisted'); $bWon = has($fb, 'has been Disqualified');
        $ok = ($aWon xor $bWon) && ($aWon ? ($st === 'Resume Shortlisted' && has($fb, 'changed by')) : ($st === 'Rejected' && has($fa, 'changed by')));
        $allOk = $allOk && $ok;
        $runs[] = ($aWon ? 'shortlist' : ($bWon ? 'disqualify' : 'none')) . " won, final=$st";
    }
    return [$allOk, implode('; ', $runs)];
});
t('CONC-08b', 'Stale screening form after another recruiter decided: refused', function () use ($S) {
    global $IVC;
    $job = mkJob($IVC); $res = mkResume($job, 'Pending', 80);
    $v = ver('candidate_resumes', $res);
    post('/match', ['_action' => 'submit-screening-checklist', 'resume_id' => $res, 'screening_decision' => 'shortlisted', 'screening_checks[0]' => 'interested', 'screening_checks[1]' => 'notice_period', 'row_version' => $v], $S['rec6'], false);
    post('/match', ['_action' => 'submit-screening-checklist', 'resume_id' => $res, 'screening_decision' => 'disqualified', 'row_version' => $v], $S['rec'], false);
    $fl = sessFlash($S['rec']);
    $st = q('SELECT screening_status FROM candidate_resumes WHERE id=?', [$res]);
    return [$st === 'Resume Shortlisted' && has($fl, 'This candidate was changed by'), "final=$st; flash=$fl"];
});
t('CONC-08c', 'Disqualify vs Create link in parallel (5 runs): never Rejected with a live link', function () use ($S) {
    global $IVC; $runs = []; $allOk = true;
    for ($i = 0; $i < 5; $i++) {
        $job = mkJob($IVC); $res = mkResume($job, 'Resume Shortlisted', 80); $gen = mkGen($job);
        mksess(1, $S['rec'], ['source_id' => $job, 'assessment_id' => $gen]);
        $v = ver('candidate_resumes', $res);
        parallel([
            req('POST', '/assessment', ['_action' => 'create-resume-links', 'selected_resume_ids' => [$res]], $S['rec']),
            req('POST', '/match', ['_action' => 'submit-screening-checklist', 'resume_id' => $res, 'screening_decision' => 'disqualified', 'row_version' => $v], $S['rec6'], false),
        ]);
        $st = q('SELECT screening_status FROM candidate_resumes WHERE id=?', [$res]);
        $inv = (int)q('SELECT COUNT(*) FROM assessment_invitations WHERE candidate_resume_id=?', [$res]);
        $ok = ($st === 'Rejected' && $inv === 0) || ($st === 'Resume Shortlisted' && $inv === 1);
        $allOk = $allOk && $ok;
        $runs[] = "$st/inv=$inv";
    }
    mksess(1, $S['rec']);
    return [$allOk, implode('; ', $runs)];
});
t('CONC-08d', 'Job Match screening forms carry the row version; Disqualify asks for confirmation', function () use ($S) {
    global $IVC;
    $job = mkJob($IVC); mkResume($job, 'Pending', 80);
    mksess(1, $S['rec'], ['source_id' => $job]);
    $b = get('/match', $S['rec'])['body'];
    mksess(1, $S['rec']);
    return [has($b, 'window.hzfResVer=') && has($b, 'Disqualify "+(name'), has($b, 'window.hzfResVer=') ? 'version map present' : 'missing'];
});

/* ============================================================ CONC-09 */
t('CONC-09a', 'Create job double submit (parallel, same form token): one job', function () use ($S, $TAG) {
    $title = "$TAG Double Click Job";
    $tok = bin2hex(random_bytes(16));
    $p = ['_action' => 'process-ingestion', 'form_token' => $tok, 'role_or_source' => $title, 'priority' => 'High', 'time_limit' => '30 Days', 'job_type' => 'Full-Time', 'vacancies' => 1, 'client_name' => 'PamTen', 'jd_text' => "Java developer $TAG", 'screening_questions' => ['interested']];
    // Same session: PHP serialises the two requests; the later one leaves its message in the session.
    $res = parallel([req('POST', '/opportunities', $p, $S['am'], false), req('POST', '/opportunities', $p, $S['am'], false)]);
    $n = (int)q('SELECT COUNT(*) FROM jd_uploads WHERE role_or_topic=?', [$title]);
    $told = has(sessFlash($S['am']), 'repeated submit was ignored');
    get('/opportunities', $S['am']); // consume the flash
    return [$n === 1 && $told, "jobs created=$n; duplicate told=" . ($told ? 'yes' : 'no')];
});
t('CONC-09b', 'A new form (new token) still creates a job; a failed submit can be corrected and resent', function () use ($S, $TAG) {
    $title = "$TAG Second Job";
    $tok = bin2hex(random_bytes(16));
    $p = ['_action' => 'process-ingestion', 'form_token' => $tok, 'role_or_source' => $title, 'priority' => 'High', 'time_limit' => '30 Days', 'job_type' => 'Full-Time', 'vacancies' => 0, 'client_name' => 'PamTen', 'jd_text' => "PHP developer $TAG", 'screening_questions' => ['interested']];
    post('/opportunities', $p, $S['am']); // fails: 0 vacancies
    $p['vacancies'] = 2;
    post('/opportunities', $p, $S['am']);
    $n = (int)q('SELECT COUNT(*) FROM jd_uploads WHERE role_or_topic=?', [$title]);
    return [$n === 1, "jobs created=$n"];
});
t('CONC-09c', 'Pages disable submit buttons after the first click (JS)', function () use ($S) {
    $b = get('/opportunities', $S['am'])['body'];
    return [has($b, 'lockButtons(f)') && has($b, 'name="form_token"'), has($b, 'name="form_token"') ? 'token + button lock present' : 'missing'];
});

/* ============================================================ CONC-10 */
t('CONC-10', 'Two recruiters create links for the same candidate at once (5 runs): one invitation, no error', function () use ($S) {
    global $IVC; $runs = []; $allOk = true;
    for ($i = 0; $i < 5; $i++) {
        $job = mkJob($IVC); $res = mkResume($job, 'Resume Shortlisted', 80); $gen = mkGen($job);
        $mail = q('SELECT candidate_email FROM candidate_resumes WHERE id=?', [$res]);
        mksess(1, $S['rec'], ['source_id' => $job, 'assessment_id' => $gen]);
        mksess(6, $S['rec6'], ['source_id' => $job, 'assessment_id' => $gen]);
        $out = parallel([
            req('POST', '/assessment', ['_action' => 'create-resume-links', 'selected_resume_ids' => [$res], 'create_candidate_login' => 1], $S['rec']),
            req('POST', '/assessment', ['_action' => 'create-resume-links', 'selected_resume_ids' => [$res], 'create_candidate_login' => 1], $S['rec6']),
        ]);
        $inv = (int)q('SELECT COUNT(*) FROM assessment_invitations WHERE assessment_generation_id=? AND candidate_resume_id=?', [$gen, $res]);
        $users = (int)q('SELECT COUNT(*) FROM users WHERE LOWER(email)=?', [strtolower($mail)]);
        $fatal = has($out[0]['body'] . $out[1]['body'], 'Fatal error') || $out[0]['code'] >= 500 || $out[1]['code'] >= 500;
        $ok = $inv === 1 && $users === 1 && !$fatal;
        $allOk = $allOk && $ok;
        $runs[] = "inv=$inv users=$users" . ($fatal ? ' FATAL' : '');
    }
    mksess(1, $S['rec']); mksess(6, $S['rec6']);
    return [$allOk, implode('; ', $runs)];
});

/* ============================================================ REC-08 */
$jobQ = mkJob($IVC);
$resQ = mkResume($jobQ, 'Pending', 80);
t('REC-08a', 'Disqualified candidate appears in Closed Candidates with reason Disqualified', function () use ($S, $resQ) {
    post('/match', ['_action' => 'submit-screening-checklist', 'resume_id' => $resQ, 'screening_decision' => 'disqualified', 'recruiter_notes' => 'No relevant experience', 'row_version' => ver('candidate_resumes', $resQ)], $S['rec'], false);
    $name = q('SELECT candidate_name FROM candidate_resumes WHERE id=?', [$resQ]);
    $b = get('/closed-candidates', $S['rec'])['body'];
    $p = plain($b);
    $row = qa('SELECT screening_status, disqualified_at, disq_prev_status FROM candidate_resumes WHERE id=?', [$resQ])[0];
    return [$row['screening_status'] === 'Rejected' && $row['disqualified_at'] !== null && has($p, $name) && has($p, 'Disqualified') && has($b, 'reinstate-candidate'), "status={$row['screening_status']}; prev={$row['disq_prev_status']}; listed=" . (has($p, $name) ? 'yes' : 'no')];
});
t('REC-08b', 'Reinstate needs access and a reason', function () use ($S, $resQ) {
    post('/closed-candidates', ['_action' => 'reinstate-candidate', 'resume_id' => $resQ, 'reason' => 'Other org trying'], $S['rec699'], false);
    $st1 = q('SELECT screening_status FROM candidate_resumes WHERE id=?', [$resQ]);
    post('/closed-candidates', ['_action' => 'reinstate-candidate', 'resume_id' => $resQ, 'reason' => 'no'], $S['rec'], false);
    $st2 = q('SELECT screening_status FROM candidate_resumes WHERE id=?', [$resQ]);
    return [$st1 === 'Rejected' && $st2 === 'Rejected', "other org: $st1; short reason: $st2"];
});
t('REC-08c', 'Reinstate restores the status before disqualification, audited, leaves the list', function () use ($S, $resQ) {
    post('/closed-candidates', ['_action' => 'reinstate-candidate', 'resume_id' => $resQ, 'reason' => 'Recruiter mis-clicked Disqualify'], $S['rec'], false);
    $fl = sessFlash($S['rec']);
    $row = qa('SELECT screening_status, disqualified_at, screening_notes FROM candidate_resumes WHERE id=?', [$resQ])[0];
    $aud = auditCount('candidate_reinstated', $resQ);
    $name = q('SELECT candidate_name FROM candidate_resumes WHERE id=?', [$resQ]);
    get('/closed-candidates', $S['rec']); // shows (and clears) the flash naming the candidate
    $listed = has(plain(get('/closed-candidates', $S['rec'])['body']), $name);
    return [$row['screening_status'] === 'Pending' && $row['disqualified_at'] === null && $aud === 1 && !$listed && !str_starts_with((string)$row['screening_notes'], 'Disqualified'), "status={$row['screening_status']}; audits=$aud; still listed=" . ($listed ? 'yes' : 'no') . "; flash=$fl"];
});

/* ============================================================ REC-10 */
t('REC-10', '"Candidate is not qualified" banner shows once, right after the action, naming the candidate', function () use ($S, $TAG) {
    global $IVC;
    $job = mkJob($IVC); mkResume($job, 'Pending', 80); $res = mkResume($job, 'Rejected', 20);
    $gate = ['source_id' => $job, 'resume_id' => $res, 'candidate_name' => "$TAG Low Scorer", 'score' => 20.0, 'screening_status' => 'Rejected', 'screened_decision' => '', 'qualified' => false];
    mksess(1, $S['rec'], ['source_id' => $job, 'match_upload_gate' => $gate]);
    $b1 = get('/match', $S['rec'])['body'];
    $b2 = get('/match', $S['rec'])['body'];
    mksess(1, $S['rec']);
    $first = has($b1, 'id="notQualifiedMatchError"') && has($b1, "$TAG Low Scorer");
    $second = has($b2, 'id="notQualifiedMatchError"');
    return [$first && !$second, 'first load: ' . ($first ? 'banner with name' : 'no banner') . '; reload: ' . ($second ? 'banner still shown' : 'gone')];
});

/* ============================================================ logs */
t('LOG', 'No PHP warnings, notices or fatal errors logged during the run', function () use ($LOG, $logStart) {
    clearstatcache();
    $new = is_file($LOG) ? (string)file_get_contents($LOG, false, null, $logStart) : '';
    // Only lines naming this app's folder: the Apache log is shared with the other test copies.
    $dir = basename((string)parse_url($GLOBALS['BASE'], PHP_URL_PATH));
    $bad = array_values(array_filter(explode("\n", $new), static fn($l) => preg_match('/PHP (Warning|Notice|Fatal|Deprecated)|Uncaught/i', $l) && ($dir === '' || stripos($l, DIRECTORY_SEPARATOR . $dir . DIRECTORY_SEPARATOR) !== false || stripos($l, '/' . $dir . '/') !== false)));
    return [!$bad, $bad ? count($bad) . ' line(s): ' . substr($bad[0], 0, 220) : 'clean'];
});

$n = count($results); $p = count(array_filter($results));
echo "$n cases, $p passed, " . ($n - $p) . " failed\n";
exit($n === $p ? 0 : 1);
