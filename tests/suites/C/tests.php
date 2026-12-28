<?php
// Group C regression tests: php tests.php <BASE_URL> <DB_NAME>
// e.g. php tests.php http://localhost/talentAssessmentAI_fixc hz_fixc
// Creates its own FX-C fixtures (unique per run). Prints PASS|FAIL lines; exits 1 on any FAIL.
error_reporting(E_ALL);
if ($argc < 3) { fwrite(STDERR, "usage: php tests.php <BASE_URL> <DB_NAME>\n"); exit(2); }
define('BASE', rtrim($argv[1], '/'));
$DBN = $argv[2];
if (in_array(strtolower($DBN), ['talentassessmentdb'], true)) { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$db = new PDO("mysql:host=localhost;dbname=$DBN;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
session_save_path('C:/xampp/tmp');
$RUN = substr(bin2hex(random_bytes(3)), 0, 6);
$TAG = 'FX-C ' . $RUN;

/* ------------------------------------------------------------ helpers */
function ins(PDO $db, string $sql, array $p): int { $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(PDO $db, string $sql, array $p = []) { $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
function row(PDO $db, string $sql, array $p = []): array { $st = $db->prepare($sql); $st->execute($p); return $st->fetch() ?: []; }
function mksess(PDO $db, int $uid, string $sid): void {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    session_id($sid); session_start();
    $u = $db->query('SELECT id,email,full_name,role,organization_name,profile_image FROM users WHERE id=' . $uid)->fetch();
    $_SESSION = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 'fxc-csrf-' . $sid, 'last_activity' => time()];
    session_write_close();
}
function copt(string $method, string $path, array $post, ?string $sid): array {
    $opt = [CURLOPT_URL => BASE . $path, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_HEADER => false, CURLOPT_TIMEOUT => 90];
    if ($sid) $opt[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = http_build_query($post + ($sid ? ['_csrf' => 'fxc-csrf-' . $sid] : [])); }
    return $opt;
}
function http(string $method, string $path, array $post = [], ?string $sid = null): array {
    $ch = curl_init(); curl_setopt_array($ch, copt($method, $path, $post, $sid));
    $body = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ['code' => $code, 'body' => $body];
}
/** Fire several POSTs at the same moment. $reqs = [[path, post, sid], ...] */
function parallel(array $reqs): array {
    $mh = curl_multi_init(); $hs = [];
    foreach ($reqs as $i => [$path, $post, $sid]) { $hs[$i] = curl_init(); curl_setopt_array($hs[$i], copt('POST', $path, $post, $sid)); curl_multi_add_handle($mh, $hs[$i]); }
    do { $st = curl_multi_exec($mh, $running); if ($running) curl_multi_select($mh, 1.0); } while ($running && $st === CURLM_OK);
    $out = [];
    foreach ($hs as $i => $h) { $out[$i] = (string)curl_multi_getcontent($h); curl_multi_remove_handle($mh, $h); curl_close($h); }
    curl_multi_close($mh);
    return $out;
}
$fails = 0; $total = 0;
function t(string $id, string $title, callable $fn): void {
    global $fails, $total;
    $total++;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage(); }
    if (!$ok) $fails++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ' ' . $title . ' | ' . $actual . "\n";
}
function flashOf(string $body): string {
    if (preg_match('/class="[^"]*(?:flash|alert|toast)[^"]*"[^>]*>(.{0,300})/is', $body, $m)) return trim(preg_replace('/\s+/', ' ', strip_tags($m[1])));
    return '';
}

/* ------------------------------------------------------------ fixtures */
$jdSql = 'INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)';
$mkJob = function (string $title, string $client, int $vac) use ($db, $jdSql, $RUN): int {
    $id = ins($db, $jdSql, [70, 'Pamten', 'fxc.txt', $title, $client, 'FXC-' . $RUN . '-' . mt_rand(100, 999), "Java, Spring Boot, SQL, REST APIs, Microservices", 'High', '30 Days', 'Full-Time', $vac, 'Open']);
    ins($db, 'INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)', [$id, 1, 70]);
    return $id;
};
$n = 0;
/** Selected candidate with resume, invitation and evaluation report. Returns [reportId, resumeId]. */
$mkCand = function (int $jd, string $name, int $score = 80) use ($db, &$n, $RUN): array {
    $n++;
    $res = ins($db, 'INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status) VALUES (?,?,?,?,?,?,?,?)', [$jd, 1, $name, "fx-c.$RUN.$n@example.test", "fxc$n.pdf", 'Java Spring SQL', 'Resume Shortlisted', 'Completed']);
    ins($db, "INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,matched_skills,skill_gaps) VALUES (?,?,?,?,'[]','[]')", [$jd, $res, $score, $score]);
    $gen = ins($db, "INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,1,5,'Medium','Mixed','[]')", [$jd]);
    $rep = ins($db, "INSERT INTO candidate_evaluation_reports (assessment_generation_id,candidate_name,candidate_answers,evaluations,total_score,max_score,job_knowledge_match,is_selected,submitted_by_user_id) VALUES (?,?,'[]','[]',8,10,80,1,1)", [$gen, $name]);
    ins($db, "INSERT INTO assessment_invitations (assessment_generation_id,candidate_resume_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id,evaluation_report_id) VALUES (?,?,?,?,?,'submitted',0,'link_ready',30,1,?)", [$gen, $res, $name, "fx-c.$RUN.$n@example.test", 'fxc-tok-' . $RUN . '-' . $n, $rep]);
    return [$rep, $res];
};
$ivPass = function (int $rep) use ($db): void {
    foreach (['L1' => 'Selected / Proceed to Next Level', 'L2' => 'Selected', 'L3' => 'Selected'] as $lv => $st) {
        $db->prepare("INSERT INTO candidate_interviews (report_id,level,interview_date,interview_time,status,updated_by_user_id) VALUES (?,?,CURDATE() - INTERVAL 3 DAY,'10:00:00',?,70)")->execute([$rep, $lv, $st]);
    }
};
$ivPost = function (int $rep, string $offer): array {
    $d = date('Y-m-d', strtotime('-3 days'));
    return ['_action' => 'save-interview-schedule', 'report_id' => $rep, 'return_to' => 'reports', 'offer_status' => $offer,
        'iv' => ['L1' => ['date' => $d, 'time' => '10:00', 'status' => 'Selected / Proceed to Next Level'], 'L2' => ['date' => $d, 'time' => '10:00', 'status' => 'Selected'], 'L3' => ['date' => $d, 'time' => '10:00', 'status' => 'Selected']]];
};
$dec = fn(int $rep, string $d): array => ['_action' => 'am-onboarding-decision', 'report_id' => $rep, 'decision' => $d, 'return_to' => 'reports'] + ($d === 'reject' ? ['onboarding_notes' => 'FX-C test rejection reason'] : []);
$state = fn(int $rep): array => row($db, 'SELECT onboarding_decision, is_onboarded, offer_status, on_hold_at, closed_prev_status FROM candidate_evaluation_reports WHERE id=?', [$rep]);

$JA = $mkJob("$TAG Job A", 'PamTen', 1);          // no interviews, 1 vacancy
[$A1, $A1r] = $mkCand($JA, "$TAG Cand A1");
[$A2, $A2r] = $mkCand($JA, "$TAG Cand A2");
[$A3, $A3r] = $mkCand($JA, "$TAG Cand A3");
$JP = $mkJob("$TAG Job Parallel", 'PamTen', 1);   // parallel onboarding
[$P1] = $mkCand($JP, "$TAG Cand P1");
[$P2] = $mkCand($JP, "$TAG Cand P2");
$JB = $mkJob("$TAG Job Offer", 'Dexcom', 1);      // interviews required, 1 vacancy
[$B1] = $mkCand($JB, "$TAG Cand B1"); $ivPass($B1);
[$B2] = $mkCand($JB, "$TAG Cand B2"); $ivPass($B2);
$JO = $mkJob("$TAG Job Offer Parallel", 'Dexcom', 1);
[$O1] = $mkCand($JO, "$TAG Cand O1"); $ivPass($O1);
[$O2] = $mkCand($JO, "$TAG Cand O2"); $ivPass($O2);
$JH = $mkJob("$TAG Job Hold", 'PamTen', 2);
[$H1, $H1r] = $mkCand($JH, "$TAG Cand H1");
[$H2, $H2r] = $mkCand($JH, "$TAG Cand H2");
// resumes without invitation for the dashboard status modal
$plain = function (int $jd, string $name, int $score, string $scr) use ($db, &$n, $RUN): int {
    $n++;
    $res = ins($db, 'INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status) VALUES (?,?,?,?,?,?,?,?)', [$jd, 1, $name, "fx-c.$RUN.$n@example.test", "fxc$n.pdf", 'Java', $scr, 'Not Started']);
    ins($db, "INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,matched_skills,skill_gaps) VALUES (?,?,?,?,'[]','[]')", [$jd, $res, $score, $score]);
    return $res;
};
$RLow = $plain($JH, "$TAG Low Score", 40, 'Reviewed');
$ROk = $plain($JH, "$TAG Good Score", 80, 'Reviewed');
$RAuto = $plain($JH, "$TAG Auto Rejected", 30, 'Rejected');

$S = ['am' => "fxcam$RUN", 'am2' => "fxcambis$RUN", 'amo' => "fxcamother$RUN", 'admin' => "fxcadmin$RUN", 'rec' => "fxcrec$RUN"];
mksess($db, 70, $S['am']); mksess($db, 70, $S['am2']); mksess($db, 698, $S['amo']); mksess($db, 657, $S['admin']); mksess($db, 1, $S['rec']);

/* ------------------------------------------------------------ AM-01 */
t('AM-01', 'toggle-onboard from other-org AM no longer onboards', function () use ($S, $A3, $state) {
    http('POST', '/reports', ['_action' => 'toggle-onboard', 'report_id' => $A3], $S['amo']);
    $s = $state($A3);
    return [(int)$s['is_onboarded'] === 0 && $s['onboarding_decision'] === 'pending', json_encode($s)];
});
t('AM-01', 'toggle-onboard by own AM also has no effect (action removed)', function () use ($S, $A3, $state) {
    http('POST', '/reports', ['_action' => 'toggle-onboard', 'report_id' => $A3], $S['am']);
    $s = $state($A3);
    return [(int)$s['is_onboarded'] === 0 && $s['onboarding_decision'] === 'pending', json_encode($s)];
});
t('AM-01', 'no page posts toggle-onboard', function () use ($S) {
    $r = http('GET', '/reports', [], $S['am']);
    return [$r['code'] === 200 && stripos($r['body'], 'toggle-onboard') === false, 'HTTP ' . $r['code']];
});

/* ------------------------------------------------------------ CONC-03 */
t('CONC-03', 'AM can onboard the first candidate (legit path)', function () use ($S, $A1, $dec, $state, $db, $JA) {
    $r = http('POST', '/reports', $dec($A1, 'onboard'), $S['am']);
    $s = $state($A1);
    return [$s['onboarding_decision'] === 'onboarded' && (int)$s['is_onboarded'] === 1, json_encode($s) . ' job=' . q($db, 'SELECT job_status FROM jd_uploads WHERE id=?', [$JA])];
});
t('CONC-03', 'second onboarding on a 1-vacancy job is refused', function () use ($S, $A2, $dec, $state) {
    $r = http('POST', '/reports', $dec($A2, 'onboard'), $S['am']);
    $s = $state($A2);
    return [$s['onboarding_decision'] === 'pending' && stripos($r['body'], 'already filled') !== false, json_encode($s)];
});
t('CONC-03', 'two parallel Mark Onboarded on 1 vacancy: exactly one succeeds', function () use ($S, $P1, $P2, $dec, $db, $JP) {
    $out = parallel([['/reports', $dec($P1, 'onboard'), $S['am']], ['/reports', $dec($P2, 'onboard'), $S['am2']]]);
    $cnt = (int)q($db, "SELECT COUNT(*) FROM candidate_evaluation_reports WHERE id IN (?,?) AND onboarding_decision='onboarded'", [$P1, $P2]);
    $refused = (int)(stripos($out[0], 'already filled') !== false) + (int)(stripos($out[1], 'already filled') !== false);
    return [$cnt === 1 && $refused === 1, "onboarded=$cnt refusedMsgs=$refused"];
});
t('CONC-03', 'Offer Accepted for first candidate is saved (legit path)', function () use ($S, $B1, $ivPost, $state) {
    http('POST', '/reports', $ivPost($B1, 'Offer Accepted'), $S['am']);
    $s = $state($B1);
    return [$s['offer_status'] === 'Offer Accepted', json_encode($s)];
});
t('CONC-03', 'second Offer Accepted on 1-vacancy job is refused', function () use ($S, $B2, $ivPost, $state) {
    $r = http('POST', '/reports', $ivPost($B2, 'Offer Accepted'), $S['am']);
    $s = $state($B2);
    return [(string)$s['offer_status'] === '' && stripos($r['body'], 'already filled') !== false, json_encode($s)];
});
t('CONC-03', 'two parallel Offer Accepted on 1 vacancy: exactly one saved', function () use ($S, $O1, $O2, $ivPost, $db) {
    parallel([['/reports', $ivPost($O1, 'Offer Accepted'), $S['am']], ['/reports', $ivPost($O2, 'Offer Accepted'), $S['am2']]]);
    $cnt = (int)q($db, "SELECT COUNT(*) FROM candidate_evaluation_reports WHERE id IN (?,?) AND offer_status='Offer Accepted'", [$O1, $O2]);
    return [$cnt === 1, "accepted=$cnt"];
});
t('CONC-03', 'candidate with Offer Accepted can still be onboarded (not counted twice)', function () use ($S, $B1, $dec, $state) {
    http('POST', '/reports', $dec($B1, 'onboard'), $S['am']);
    $s = $state($B1);
    return [$s['onboarding_decision'] === 'onboarded', json_encode($s)];
});

/* ------------------------------------------------------------ CONC-05 */
t('CONC-05', 'onboarded candidate cannot be rejected (stale page)', function () use ($S, $A1, $dec, $state) {
    $r = http('POST', '/reports', $dec($A1, 'reject'), $S['am2']);
    $s = $state($A1);
    return [$s['onboarding_decision'] === 'onboarded' && stripos($r['body'], 'Already onboarded') !== false, json_encode($s)];
});
t('CONC-05', 'onboarded candidate cannot be put on hold', function () use ($S, $A1, $dec, $state) {
    $r = http('POST', '/reports', $dec($A1, 'hold'), $S['am']);
    $s = $state($A1);
    return [$s['onboarding_decision'] === 'onboarded' && stripos($r['body'], 'Already onboarded') !== false, json_encode($s)];
});
t('CONC-05', 'rejecting an Offer Accepted candidate reopens the Filled job', function () use ($S, $O1, $O2, $JO, $dec, $db, $state) {
    $acc = (string)q($db, "SELECT id FROM candidate_evaluation_reports WHERE id IN (?,?) AND offer_status='Offer Accepted'", [$O1, $O2]);
    $before = q($db, 'SELECT job_status FROM jd_uploads WHERE id=?', [$JO]);
    http('POST', '/reports', $dec((int)$acc, 'reject'), $S['am']);
    $after = q($db, 'SELECT job_status FROM jd_uploads WHERE id=?', [$JO]);
    return [$before === 'Filled' && $after === 'Open' && $state((int)$acc)['onboarding_decision'] === 'rejected', "job $before -> $after"];
});

/* ------------------------------------------------------------ AM-04 */
t('AM-04', 'Hold stores hold date and previous status', function () use ($S, $H1, $H1r, $dec, $state, $db) {
    http('POST', '/reports', $dec($H1, 'hold'), $S['am']);
    $s = $state($H1);
    $prev = q($db, 'SELECT hold_prev_screening FROM candidate_evaluation_reports WHERE id=?', [$H1]);
    return [$s['onboarding_decision'] === 'on_hold' && !empty($s['on_hold_at']) && $prev === 'Resume Shortlisted' && q($db, 'SELECT screening_status FROM candidate_resumes WHERE id=?', [$H1r]) === 'On Hold', json_encode($s) . " prev=$prev"];
});
t('AM-04', 'On Hold row offers Onboard, Resume, Reject and shows hold date', function () use ($S, $H1) {
    $r = http('GET', '/reports', [], $S['am']);
    $i = strpos($r['body'], 'name="report_id" value="' . $H1 . '"');
    $seg = $i === false ? '' : substr($r['body'], $i, 4000);
    $ok = $seg !== '' && str_contains($seg, 'value="resume"') && str_contains($seg, 'value="onboard"') && str_contains($seg, 'value="reject"') && str_contains($seg, 'On hold since ' . date('d M Y'));
    return [$ok, $ok ? 'buttons + date present' : 'missing in row'];
});
t('AM-04', 'Hold twice is refused', function () use ($S, $H1, $dec) {
    $r = http('POST', '/reports', $dec($H1, 'hold'), $S['am']);
    return [stripos($r['body'], 'already On Hold') !== false, flashOf($r['body'])];
});
t('AM-04', 'Resume returns the candidate to the state before hold', function () use ($S, $H1, $H1r, $dec, $state, $db) {
    http('POST', '/reports', $dec($H1, 'resume'), $S['am']);
    $s = $state($H1);
    $scr = q($db, 'SELECT screening_status FROM candidate_resumes WHERE id=?', [$H1r]);
    $ass = q($db, 'SELECT assessment_status FROM candidate_resumes WHERE id=?', [$H1r]);
    return [$s['onboarding_decision'] === 'pending' && $s['on_hold_at'] === null && $scr === 'Resume Shortlisted' && $ass === 'Completed', json_encode($s) . " $scr/$ass"];
});
t('AM-04', 'Reject from hold works and keeps the pre-hold status for Reopen', function () use ($S, $H2, $dec, $state) {
    http('POST', '/reports', $dec($H2, 'hold'), $S['am']);
    http('POST', '/reports', $dec($H2, 'reject'), $S['am']);
    $s = $state($H2);
    return [$s['onboarding_decision'] === 'rejected' && $s['closed_prev_status'] === 'Resume Shortlisted', json_encode($s)];
});
t('AM-04', 'Resume on a candidate that is not on hold is refused', function () use ($S, $A3, $dec, $state) {
    $r = http('POST', '/reports', $dec($A3, 'resume'), $S['am']);
    return [$state($A3)['onboarding_decision'] === 'pending' && stripos($r['body'], 'not On Hold') !== false, flashOf($r['body'])];
});
t('AM-04', 'other-org AM cannot hold this candidate', function () use ($S, $A3, $dec, $state) {
    http('POST', '/reports', $dec($A3, 'hold'), $S['amo']);
    return [$state($A3)['onboarding_decision'] === 'pending', json_encode($state($A3))];
});

/* ------------------------------------------------------------ CONC-04 */
$ucs = fn(int $res, string $scr, string $ass): array => ['_action' => 'update-candidate-status', 'resume_id' => $res, 'screening_status' => $scr, 'assessment_status' => $ass, 'screening_notes' => ''];
$resSt = fn(int $res): string => (string)q($db, "SELECT CONCAT(screening_status,'/',assessment_status) FROM candidate_resumes WHERE id=?", [$res]);
t('CONC-04', 'cannot shortlist a 40% candidate from the dashboard modal', function () use ($S, $RLow, $ucs, $resSt) {
    $r = http('POST', '/dashboard', $ucs($RLow, 'Resume Shortlisted', 'Not Started'), $S['rec']);
    return [$resSt($RLow) === 'Reviewed/Not Started', $resSt($RLow)];
});
t('CONC-04', 'an 80% candidate can be shortlisted, with an audit entry', function () use ($S, $ROk, $ucs, $resSt, $db) {
    http('POST', '/dashboard', $ucs($ROk, 'Resume Shortlisted', 'Not Started'), $S['rec']);
    $aud = (int)q($db, "SELECT COUNT(*) FROM audit_log WHERE action='candidate_status_updated' AND entity_type='candidate_resume' AND entity_id=?", [$ROk]);
    return [$resSt($ROk) === 'Resume Shortlisted/Not Started' && $aud === 1, $resSt($ROk) . " audit=$aud"];
});
t('CONC-04', 'AM-rejected candidate cannot be set back to Shortlisted', function () use ($S, $H2r, $ucs, $resSt) {
    $before = $resSt($H2r);
    http('POST', '/dashboard', $ucs($H2r, 'Resume Shortlisted', 'Passed'), $S['rec']);
    return [$resSt($H2r) === $before, "$before -> " . $resSt($H2r)];
});
t('CONC-04', 'screening of a candidate with an assessment is locked', function () use ($S, $A3r, $ucs, $resSt) {
    $before = $resSt($A3r);
    http('POST', '/dashboard', $ucs($A3r, 'Rejected', 'Failed'), $S['rec']);
    return [$resSt($A3r) === $before, "$before -> " . $resSt($A3r)];
});
t('CONC-04', 'auto-rejected (<=50%) candidate cannot be moved back', function () use ($S, $RAuto, $ucs, $resSt) {
    http('POST', '/dashboard', $ucs($RAuto, 'Reviewed', 'Not Started'), $S['rec']);
    return [$resSt($RAuto) === 'Rejected/Not Started', $resSt($RAuto)];
});
t('CONC-04', 'modal no longer offers Offer Declined', function () use ($S) {
    $r = http('GET', '/dashboard', [], $S['rec']);
    $i = strpos($r['body'], 'id="qualStatusScreenSel"');
    if ($i === false) return [true, 'modal not on this dashboard (server rules still apply)'];
    $seg = substr($r['body'], $i, 1200);
    return [!str_contains(substr($seg, 0, strpos($seg, '</select>')), 'Offer Declined'), 'checked select'];
});

/* ------------------------------------------------------------ ADM-01 */
t('ADM-01', 'new audit entries store the target name', function () use ($db, $H1, $TAG) {
    $d = (string)q($db, "SELECT details FROM audit_log WHERE entity_type='evaluation_report' AND entity_id=? ORDER BY id DESC LIMIT 1", [$H1]);
    $j = json_decode($d, true) ?: [];
    return [($j['target'] ?? '') === "$TAG Cand H1 – $TAG Job Hold", (string)($j['target'] ?? $d)];
});
t('ADM-01', 'Audit Log shows candidate – job and user names next to the id', function () use ($S, $db, $H1, $TAG) {
    $uName = (string)q($db, 'SELECT full_name FROM users WHERE id=699');
    $db->prepare("INSERT INTO audit_log (actor_user_id, actor_role, action, entity_type, entity_id, details) VALUES (657,'admin','user_role_changed','user',699,?)")->execute([json_encode(['from' => 'recruiter', 'to' => 'recruiter', 'test' => 'FX-C'])]);
    $r = http('GET', '/audit-log', [], $S['admin']);
    $okRep = str_contains($r['body'], htmlspecialchars("$TAG Cand H1 – $TAG Job Hold", ENT_QUOTES)) && str_contains($r['body'], 'Evaluation Report #' . $H1);
    $okUser = $uName === '' || str_contains($r['body'], htmlspecialchars($uName, ENT_QUOTES) . '</strong><div class="muted small">User #699');
    return [$r['code'] === 200 && $okRep && $okUser, "report=" . ($okRep ? 'yes' : 'no') . " user=" . ($okUser ? 'yes' : 'no')];
});
t('ADM-01', 'non-admin cannot open the Audit Log', function () use ($S) {
    $r = http('GET', '/audit-log', [], $S['am']);
    return [$r['code'] === 403, 'HTTP ' . $r['code']];
});

/* ------------------------------------------------------------ ADM-02 */
$admRow = function (string $html, string $name): string {
    $i = strpos($html, '<strong>' . htmlspecialchars($name, ENT_QUOTES) . '</strong>');
    if ($i === false) return '';
    $j = strpos($html, '</tr>', $i);
    return substr($html, $i, $j - $i);
};
t('ADM-02', 'Admin list shows pipeline status, Job Role, Client, Owner role, d M Y', function () use ($S, $TAG, $admRow) {
    $r = http('GET', '/reports', [], $S['admin']);
    $rowRej = $admRow($r['body'], "$TAG Cand H2");
    $rowOnb = $admRow($r['body'], "$TAG Cand A1");
    $rowSel = $admRow($r['body'], "$TAG Cand A3");
    $hdr = str_contains($r['body'], '<th>Job Role</th><th>Client</th><th>Owner</th><th>Owner role</th>');
    $ok = $hdr && str_contains($rowRej, '>Rejected<') && !str_contains($rowRej, '>Selected<') && str_contains($rowRej, "$TAG Job Hold") && str_contains($rowRej, '<td>PamTen</td>')
        && str_contains($rowOnb, '>Onboarded<') && str_contains($rowSel, '>Selected<') && str_contains($rowRej, date('d M Y'));
    return [$ok, 'hdr=' . ($hdr ? 'y' : 'n') . ' rej=' . (str_contains($rowRej, '>Rejected<') ? 'y' : 'n') . ' onb=' . (str_contains($rowOnb, '>Onboarded<') ? 'y' : 'n')];
});

/* ------------------------------------------------------------ REC-04 */
$up = fn(string $email, string $name): array => ['_action' => 'save-resume', 'source_id' => $JH, 'candidate_name' => $name, 'candidate_email' => $email,
    'resume_text' => "$name\n$email\nPhone: +1 555 010 7788\nSenior Java Developer with 8 years of Java, Spring Boot, SQL, REST APIs and Microservices experience."];
$dupEmail = "fx-c.$RUN.dup@example.test";
t('REC-04', 'first resume upload for the job is saved (legit path)', function () use ($S, $up, $dupEmail, $db, $JH, $TAG) {
    http('GET', '/match', [], $S['rec']);
    http('POST', '/match', $up($dupEmail, "$TAG Dup Cand"), $S['rec']);
    $c = (int)q($db, 'SELECT COUNT(*) FROM candidate_resumes WHERE source_material_id=? AND candidate_email=?', [$JH, $dupEmail]);
    return [$c === 1, "rows=$c"];
});
t('REC-04', 'same email again is skipped with "Already submitted", no new row or notification', function () use ($S, $up, $dupEmail, $db, $JH, $TAG) {
    $notes = (int)q($db, 'SELECT COUNT(*) FROM recruiter_notifications');
    $r = http('POST', '/match', $up($dupEmail, "$TAG Dup Cand"), $S['rec']);
    $c = (int)q($db, 'SELECT COUNT(*) FROM candidate_resumes WHERE source_material_id=? AND candidate_email=?', [$JH, $dupEmail]);
    $notes2 = (int)q($db, 'SELECT COUNT(*) FROM recruiter_notifications');
    $msgOk = str_contains($r['body'], 'Already submitted for this job on ' . date('d M Y'));
    return [$c === 1 && $msgOk && $notes2 === $notes, "rows=$c msg=" . ($msgOk ? 'y' : 'n') . ' newNotifs=' . ($notes2 - $notes)];
});
t('REC-04', 'a different candidate can still be uploaded to the job', function () use ($S, $up, $db, $JH, $RUN, $TAG) {
    $e = "fx-c.$RUN.other@example.test";
    $p = $up($e, "$TAG Other Cand");
    $p['resume_text'] = str_replace('+1 555 010 7788', '+1 555 010 9911', $p['resume_text']);
    http('POST', '/match', $p, $S['rec']);
    $c = (int)q($db, 'SELECT COUNT(*) FROM candidate_resumes WHERE source_material_id=? AND candidate_email=?', [$JH, $e]);
    return [$c === 1, "rows=$c"];
});

echo "\nGroup C: " . ($total - $fails) . "/$total passed\n";
exit($fails ? 1 : 0);
