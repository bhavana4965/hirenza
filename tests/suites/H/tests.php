<?php
// Group H tests. Usage: php tests.php <BASE_URL> <DB_NAME>
// Creates its own tagged fixtures (HZH-<run>), runs the cases over HTTP, removes the fixtures, exits 1 on any FAIL.
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_fixh', '/');
$DBN = $argv[2] ?? 'hz_fixh';
if (in_array(strtolower($DBN), ['talentassessmentdb'], true)) { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$db = new PDO('mysql:host=localhost;dbname=' . $DBN . ';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$RUN = substr(bin2hex(random_bytes(3)), 0, 6);
$TAG = 'HZH-' . $RUN;
const SESS_DIR = 'C:/xampp/tmp';

/* ------------------------------------------------------------ helpers */
function ins(PDO $db, string $sql, array $p): int { $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(PDO $db, string $sql, array $p = []) { $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
function hascol(PDO $db, string $t, string $c): bool { return (bool)q($db, 'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$t, $c]); }
$SIDS = [];
function mksess(PDO $db, int $uid, string $sid): void {
    global $SIDS;
    $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 'hzh-csrf-' . $sid, 'last_activity' => time()];
    if (array_key_exists('session_version', $u)) { $data['session_version'] = (int)$u['session_version']; $data['user']['session_version'] = (int)$u['session_version']; }
    $s = '';
    foreach ($data as $k => $v) $s .= $k . '|' . serialize($v);
    file_put_contents(SESS_DIR . '/sess_' . $sid, $s);
    $SIDS[] = $sid;
}
function http(string $method, string $path, array $post = [], ?string $sid = null, bool $follow = true): array {
    global $BASE;
    $ch = curl_init($BASE . $path);
    $hdrs = [];
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_TIMEOUT => 120, CURLOPT_ENCODING => '',
        CURLOPT_HEADERFUNCTION => static function ($c, $h) use (&$hdrs) { $hdrs[] = trim($h); return strlen($h); }];
    if ($sid) $opt[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = http_build_query($post); }
    curl_setopt_array($ch, $opt);
    $body = (string)curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return ['code' => (int)$info['http_code'], 'body' => $body, 'url' => (string)$info['url'], 'ctype' => (string)$info['content_type'], 'headers' => $hdrs];
}
function post(string $sid, array $data, string $path = '/dashboard'): array { return http('POST', $path, $data + ['_csrf' => 'hzh-csrf-' . $sid], $sid); }
function get(string $sid, string $path): array { return http('GET', $path, [], $sid); }
function has(array $r, string $needle): bool { return stripos($r['body'], $needle) !== false; }
$results = [];
function t(string $id, string $title, callable $fn): void {
    global $results;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage() . ' @' . $e->getLine(); }
    $results[] = $ok;
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ' ' . $title . ' | ' . str_replace("\n", ' ', (string)$actual) . "\n";
}
/** Text of the KPI tile whose label matches $label: returns the number shown. */
function kpi(string $body, string $labelRegex): ?int {
    if (preg_match('#<div class="kn num">(\d+)</div><div class="kl"[^>]*>' . $labelRegex . '#i', $body, $m)) return (int)$m[1];
    if (preg_match('#<span class="muted small"[^>]*>' . $labelRegex . '</span><strong>(\d+)</strong>#i', $body, $m)) return (int)$m[1];
    if (preg_match('#<div class="muted"[^>]*>' . $labelRegex . '</div><div class="metric">(\d+)</div>#i', $body, $m)) return (int)$m[1];
    return null;
}

/* ------------------------------------------------------------ fixtures */
$created = ['jd' => [], 'users' => [], 'notif' => [], 'audit_action' => 'hzh_test_' . $RUN];
$jdSql = 'INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)';
$JOB = "$TAG Java Developer";
$REF = "$TAG-A";
$JD = ins($db, $jdSql, [70, 'Pamten', 'hzh.txt', $JOB, 'PamTen', $REF, "Java, Spring Boot, SQL, REST APIs", 'High', '30 Days', 'Full-Time', 1, 'Open']);
$created['jd'][] = $JD;
$asg = 'INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)';
ins($db, $asg, [$JD, 1, 70]); ins($db, $asg, [$JD, 23, 70]);
$resSql = 'INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status,is_deleted_from_match,is_bulk_upload) VALUES (?,?,?,?,?,?,?,?,?,?)';
$R1 = ins($db, $resSql, [$JD, 23, "$TAG Cand Strong", "hzh.1@example.test", 'r1.pdf', 'Java Spring SQL REST', 'Reviewed', 'Pending', 0, 0]);
$R2 = ins($db, $resSql, [$JD, 1, "$TAG Cand Fifty", "hzh.2@example.test", 'r2.pdf', 'Java', 'Reviewed', 'Pending', 0, 0]);
$R3 = ins($db, $resSql, [$JD, 1, "$TAG Cand Penalty", "hzh.3@example.test", 'r3.pdf', 'Java Spring', 'Rejected', 'Not Started', 0, 1]);
$R4 = ins($db, $resSql, [$JD, 1, "$TAG Cand Removed", "hzh.4@example.test", 'r4.pdf', 'Java', 'Reviewed', 'Pending', 1, 0]);
$R5 = ins($db, $resSql, [$JD, 1, "$TAG Cand Done", "hzh.5@example.test", 'r5.pdf', 'Java Spring SQL', 'Resume Shortlisted', 'Completed', 0, 0]);
$mSql = "INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,linkedin_penalty,score_breakdown,matched_skills,skill_gaps) VALUES (?,?,?,?,?,?,?,?)";
$bd = static fn(float $base, float $pen, float $final, int $m, int $n, string $why) => json_encode(['base_score' => $base, 'linkedin_penalty' => $pen, 'final_score' => $final, 'penalty_reason' => $why, 'jd_skill_count' => $n, 'matched_skill_count' => $m]);
ins($db, $mSql, [$JD, $R1, 80, 85, 5, $bd(85, 5, 80, 17, 20, '-5% score reduction: candidate has no uploaded LinkedIn profile document or reference URL.'), '["Java"]', '["Kafka"]']);
ins($db, $mSql, [$JD, $R2, 50, 50, 0, $bd(50, 0, 50, 5, 10, 'No penalty — exported LinkedIn profile document parsed and included in evaluation.'), '["Java"]', '["SQL"]']);
ins($db, $mSql, [$JD, $R3, 45, 50, 5, $bd(50, 5, 45, 7, 14, '-5% score reduction: bulk-uploaded resume without an attached LinkedIn profile PDF/document.'), '["Java"]', '["SQL"]']);
ins($db, $mSql, [$JD, $R4, 90, 90, 0, $bd(90, 0, 90, 9, 10, ''), '["Java"]', '[]']);
ins($db, $mSql, [$JD, $R5, 75, 80, 5, $bd(80, 5, 75, 8, 10, '-5% score reduction: candidate has no uploaded LinkedIn profile document or reference URL.'), '["Java"]', '[]']);
$G = ins($db, "INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,?,5,'Medium','Mixed','[]')", [$JD, 1]);
$repSql = "INSERT INTO candidate_evaluation_reports (assessment_generation_id,candidate_name,candidate_answers,evaluations,total_score,max_score,job_knowledge_match,is_selected,selected_at,selected_by_user_id,submitted_by_user_id,onboarding_decision,is_onboarded,closed_reason,closed_at) VALUES (?,?,'[]','[]',8,10,80,?,IF(?=1,NOW(),NULL),?,1,?,?,?,?)";
$P = [];
foreach ([['Awaiting', 1, 'pending', 0, null], ['Onboarded', 1, 'onboarded', 1, null], ['Hold', 1, 'on_hold', 0, null], ['Rejected', 1, 'rejected', 0, 'Rejected by Account Manager'], ['Declined', 1, 'offer_declined', 0, 'Offer declined by candidate'], ['Unselected', 0, 'pending', 0, null]] as [$nm, $sel, $dec, $onb, $reason]) {
    $P[$nm] = ins($db, $repSql, [$G, "$TAG Rep $nm", $sel, $sel, $sel ? 1 : null, $dec, $onb, $reason, $reason ? date('Y-m-d H:i:s') : null]);
}
$invSql = "INSERT INTO assessment_invitations (assessment_generation_id,candidate_resume_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id,evaluation_report_id) VALUES (?,?,?,?,?,'submitted',0,'link_ready',30,1,?)";
$INV = ins($db, $invSql, [$G, $R5, "$TAG Cand Done", 'hzh.5@example.test', 'hzh-tok-' . $RUN, $P['Rejected']]);
// A second active Admin, so "one notification per Admin per event" is visible.
$ADM2 = ins($db, "INSERT INTO users (email,hashed_password,full_name,organization_name,role,is_active,email_verified_at) VALUES (?,?,?,?,'admin',1,NOW())", ["hzh.admin.$RUN@example.test", password_hash('x', PASSWORD_DEFAULT), "$TAG Admin Two", 'Hirenza']);
$created['users'][] = $ADM2;

$S = ['admin' => 'hzhadm' . $RUN, 'adm2' => 'hzhadmb' . $RUN, 'am' => 'hzham' . $RUN, 'rec' => 'hzhrec' . $RUN, 'hr' => 'hzhhr' . $RUN];
mksess($db, 657, $S['admin']); mksess($db, $ADM2, $S['adm2']); mksess($db, 70, $S['am']); mksess($db, 1, $S['rec']); mksess($db, 23, $S['hr']);
$notifCols = hascol($db, 'recruiter_notifications', 'source_material_id');

/* ------------------------------------------------------------ AM-07 / AM-08 */
$amDash = get($S['am'], '/dashboard');
t('AM-07', 'Assigned job roles KPI counts distinct roles', function () use ($db, $amDash) {
    $exp = (int)q($db, 'SELECT COUNT(DISTINCT a.source_material_id) FROM jd_assignments a JOIN jd_uploads j ON j.id=a.source_material_id WHERE j.user_id=70');
    $asg = (int)q($db, 'SELECT COUNT(*) FROM jd_assignments a JOIN jd_uploads j ON j.id=a.source_material_id WHERE j.user_id=70');
    $got = kpi($amDash['body'], 'Assigned job roles');
    $asgShown = preg_match('#Assigned job roles</div><div class="kf">(\d+) assignments?#', $amDash['body'], $m) ? (int)$m[1] : null;
    return [$got === $exp && $asgShown === $asg && $asg > $exp, "KPI=$got expected distinct=$exp; assignments shown=$asgShown expected=$asg"];
});
t('AM-08', 'Awaiting your decision counts only selected candidates with no decision', function () use ($db, $amDash) {
    $exp = (int)q($db, "SELECT COUNT(DISTINCT r.id) FROM candidate_evaluation_reports r JOIN assessment_generations a ON a.id=r.assessment_generation_id JOIN jd_uploads j ON j.id=a.source_material_id LEFT JOIN assessment_invitations i ON i.evaluation_report_id=r.id LEFT JOIN candidate_resumes cr ON cr.id=i.candidate_resume_id LEFT JOIN jd_assignments ja ON ja.source_material_id=j.id WHERE (j.user_id=70 OR i.invited_by_user_id=70 OR cr.uploaded_by_user_id=70 OR ja.assigned_to_user_id=70) AND COALESCE(r.is_selected,0)=1 AND COALESCE(r.is_onboarded,0)=0 AND LOWER(COALESCE(r.onboarding_decision,'')) IN ('','pending')");
    $got = kpi($amDash['body'], 'Awaiting your decision');
    return [$got === $exp && $exp >= 1, "KPI=$got expected=$exp (fixtures: 1 awaiting, onboarded/hold/rejected/declined excluded)"];
});
t('AM-08b', 'Evaluation Reports header agrees with the dashboard KPI', function () use ($S, $amDash) {
    $r = get($S['am'], '/reports');
    $hdr = preg_match('#(\d+) awaiting your decision#', $r['body'], $m) ? (int)$m[1] : null;
    $kpi = kpi($amDash['body'], 'Awaiting your decision');
    return [$hdr !== null && $hdr === $kpi, "reports header=$hdr dashboard=$kpi"];
});

/* ------------------------------------------------------------ AM-09 */
t('AM-09', 'Executive Dashboard shows Offer Declined / On Hold / Selected, not Pending', function () use ($S, $TAG) {
    $r = get($S['admin'], '/admin-dashboard');
    $ok = preg_match('#' . preg_quote("$TAG Rep Declined", '#') . '</td>.*?>Offer Declined</span>#s', $r['body'])
        && preg_match('#' . preg_quote("$TAG Rep Hold", '#') . '</td>.*?>On Hold</span>#s', $r['body'])
        && preg_match('#' . preg_quote("$TAG Rep Awaiting", '#') . '</td>.*?>Selected</span>#s', $r['body']);
    return [(bool)$ok && has($r, 'Assessments submitted') && has($r, 'title="Assessments submitted: one per candidate evaluation report'), 'code ' . $r['code'] . ($ok ? ' statuses ok' : ' statuses missing')];
});
t('AM-09b', 'Team Matrix and Performance use the same labels and definitions', function () use ($S, $TAG) {
    $m = get($S['admin'], '/team-matrix');
    $p = get($S['admin'], '/yearly-performance');
    $mOk = preg_match('#' . preg_quote("$TAG Rep Declined", '#') . '</strong></td>.*?>Offer Declined</span>#s', $m['body']) && has($m, 'Assessments submitted');
    $pOk = preg_match('#' . preg_quote("$TAG Rep Declined", '#') . '</strong></td>.*?>Offer Declined</span>#s', $p['body']) && has($p, 'Assessments submitted') && has($p, 'Selected (any outcome)');
    $pDeclRow = preg_match('#' . preg_quote("$TAG Rep Declined", '#') . '</strong></td>(.*?)</tr>#s', $p['body'], $mm) ? $mm[1] : '';
    return [$mOk && $pOk && stripos($pDeclRow, 'Pending AM') === false, 'matrix ' . ($mOk ? 'ok' : 'bad') . ', performance ' . ($pOk ? 'ok' : 'bad') . (stripos($pDeclRow, 'Pending AM') !== false ? ', declined row still says Pending AM' : '')];
});

/* ------------------------------------------------------------ HR-02 / REC-07 / REC-06 dashboard */
$hrDash = get($S['hr'], '/dashboard');
$recDash = get($S['rec'], '/dashboard');
$expCounts = static function (int $uid) use ($db): array {
    $rows = $db->query("SELECT r.id, r.source_material_id, r.uploaded_by_user_id, r.screening_status, m.match_score FROM candidate_resumes r JOIN jd_uploads j ON j.id=r.source_material_id LEFT JOIN job_match_results m ON m.id=(SELECT MAX(id) FROM job_match_results WHERE candidate_resume_id=r.id) WHERE (r.uploaded_by_user_id=$uid OR j.id IN (SELECT source_material_id FROM jd_assignments WHERE assigned_to_user_id=$uid)) AND COALESCE(r.is_deleted_from_match,0)=0")->fetchAll();
    $o = ['mine' => 0, 'team' => count($rows), 'q' => 0];
    foreach ($rows as $r) {
        if ((int)$r['uploaded_by_user_id'] === $uid) $o['mine']++;
        if (strtolower((string)$r['screening_status']) !== 'rejected' && ($r['match_score'] === null || (float)$r['match_score'] > 50)) $o['q']++;
    }
    return $o;
};
t('HR-02', 'HR dashboard separates My uploads from Team (organisation) and is called Recruitment Dashboard', function () use ($hrDash, $expCounts) {
    $e = $expCounts(23);
    $mine = kpi($hrDash['body'], 'My uploads');
    $team = preg_match('#Team \(organisation\)</span><strong>(\d+)</strong>#', $hrDash['body'], $m) ? (int)$m[1] : null;
    $nav = has($hrDash, 'Recruitment Dashboard') && !has($hrDash, 'Recruiter Dashboard');
    return [$mine === $e['mine'] && $team === $e['team'] && $nav && $mine !== $team, "my uploads=$mine/{$e['mine']} team=$team/{$e['team']} nav=" . ($nav ? 'Recruitment Dashboard' : 'old label')];
});
t('HR-02b', 'Recruiter sidebar keeps "Dashboard"', function () use ($recDash) {
    return [!has($recDash, 'Recruitment Dashboard') && has($recDash, 'My uploads'), 'code ' . $recDash['code']];
});
t('REC-07', 'Team KPI, All Submissions button and job row use one count', function () use ($recDash, $expCounts, $db, $JD) {
    $e = $expCounts(1);
    $team = preg_match('#Team \(organisation\)</span><strong>(\d+)</strong>#', $recDash['body'], $m) ? (int)$m[1] : null;
    $btn = preg_match('#All Submissions \((\d+)\)#', $recDash['body'], $m) ? (int)$m[1] : null;
    $row = preg_match('#<b>(\d+)</b><button type="button" class="icon-action-btn rec-sub-view-btn" onclick="openRecSubmissionsModal\(' . $JD . '\)#', $recDash['body'], $m) ? (int)$m[1] : null;
    $jobExp = (int)q($db, 'SELECT COUNT(*) FROM candidate_resumes WHERE source_material_id=? AND COALESCE(is_deleted_from_match,0)=0', [$JD]);
    return [$team === $e['team'] && $btn === $team && $row === $jobExp && $jobExp === 4, "team=$team btn=$btn jobRow=$row expected job=$jobExp (removed resume excluded)"];
});
t('REC-06', 'Dashboard threshold: 50% counts as auto-rejected, one wording', function () use ($recDash, $expCounts) {
    $e = $expCounts(1);
    $q = preg_match('#openDashQualRejSection\(\'qualified\'\)">(\d+)</span>#', $recDash['body'], $m) ? (int)$m[1] : null;
    $old = preg_match('/&ge; 50%|&lt; 50%|>= 50%|at or below 50%|below 50% threshold/', $recDash['body']);
    return [$q === $e['q'] && !$old && has($recDash, 'Qualified (above 50%)') && has($recDash, 'Auto-rejected (50% or below)'), "qualified=$q expected=$q/{$e['q']} oldWording=" . ($old ? 'yes' : 'no')];
});

/* ------------------------------------------------------------ REC-05 / REC-06 on Job Match */
post($S['rec'], ['_action' => 'open-source', 'source_id' => $JD, 'target' => 'match']);
$match = get($S['rec'], '/match');
t('REC-05', 'Job Match score breakdown shows base, LinkedIn -5% and final score', function () use ($match) {
    $b = str_replace('\/', '/', $match['body']);
    $b = preg_replace_callback('/\\\\u([0-9a-fA-F]{4})/', static fn($m) => mb_convert_encoding(pack('H*', $m[1]), 'UTF-8', 'UCS-2BE'), $b);
    $ok = str_contains($b, 'Base score = round((7 / 14)') && str_contains($b, 'LinkedIn adjustment = −5%') && str_contains($b, 'Final score = 45%') && str_contains($b, 'Attach the LinkedIn profile PDF');
    return [$ok && str_contains($b, 'Score calculation:'), $ok ? 'penalty line present' : 'missing penalty/final line (code ' . $match['code'] . ')'];
});
t('REC-05b', 'No-penalty candidate shows a 0% adjustment and its final score', function () use ($match) {
    $b = preg_replace_callback('/\\\\u([0-9a-fA-F]{4})/', static fn($m) => mb_convert_encoding(pack('H*', $m[1]), 'UTF-8', 'UCS-2BE'), str_replace('\/', '/', $match['body']));
    return [str_contains($b, 'LinkedIn adjustment = 0%; Final score = 50%'), 'R2 (50%, no penalty)'];
});
t('REC-06b', 'Job Match page uses the one threshold sentence and no old wording', function () use ($match) {
    $old = preg_match('/&ge; 50%|&lt; 50%|&le; 50%|>= 50% threshold|below 50% threshold|at or below 50%/', $match['body'], $mm);
    return [!$old && str_contains(html_entity_decode($match['body'], ENT_QUOTES), "Candidates scoring 50% or below can't be shortlisted."), $old ? 'old wording: ' . $mm[0] : 'ok'];
});

/* ------------------------------------------------------------ REC-16 */
$nIns = $notifCols
    ? 'INSERT INTO recruiter_notifications (user_id,invitation_id,report_id,source_material_id,type,title,message,candidate_name,job_title,is_read) VALUES (?,?,?,?,?,?,?,?,?,0)'
    : 'INSERT INTO recruiter_notifications (user_id,invitation_id,report_id,type,title,message,candidate_name,job_title,is_read) VALUES (?,?,?,?,?,?,?,?,0)';
$mkN = static function (array $v) use ($db, $nIns, $notifCols, &$created): int {
    if (!$notifCols) unset($v[3]);
    $id = ins($db, $nIns, array_values($v));
    $created['notif'][] = $id;
    return $id;
};
$N1 = $mkN([1, $INV, $P['Rejected'], null, 'report', 'Assessment submitted', 'A candidate assessment has been submitted.', null, null]);
$N2 = $mkN([1, null, null, null, 'assignment', 'New job role assigned: ' . $JOB, 'Account Manager assigned "' . $JOB . '" to you.', null, $JOB]);
t('REC-16', 'Recruiter notifications name candidate and job (title + ref) and link to it', function () use ($S, $TAG, $JOB, $REF) {
    $r = get($S['rec'], '/notifications');
    $b = $r['body'];
    $cand = str_contains($b, 'Candidate: <strong>' . "$TAG Rep Rejected" . '</strong>');
    $job = substr_count($b, 'Job: <strong>' . $JOB . '</strong> (' . $REF . ')') >= 2;
    $links = str_contains($b, 'name="_action" value="open-report"') && str_contains($b, '>Open job</button>');
    $hdr = !str_contains($b, 'Candidate Selection Notifications');
    return [$cand && $job && $links && $hdr, "candidate=" . ($cand ? 'y' : 'n') . " job+ref=" . ($job ? 'y' : 'n') . " links=" . ($links ? 'y' : 'n') . " heading=" . ($hdr ? 'renamed' : 'old')];
});
t('REC-16b', 'Bell dropdown shows the same candidate/job line', function () use ($S, $JOB, $REF) {
    $r = get($S['rec'], '/dashboard');
    return [str_contains($r['body'], 'Job: <strong>' . $JOB . '</strong> (' . $REF . ')'), 'code ' . $r['code']];
});

/* ------------------------------------------------------------ ADM-05 */
$adminNotifCount = static fn(int $uid, string $type) => (int)q($db, "SELECT COUNT(*) FROM recruiter_notifications WHERE user_id=? AND type=? AND created_at >= NOW() - INTERVAL 10 MINUTE AND (report_id IN (SELECT id FROM candidate_evaluation_reports WHERE assessment_generation_id=?) OR " . ($notifCols ? 'source_material_id=?' : '0=?') . ')', [$uid, $type, $G, $JD]);
t('ADM-05', 'Admin menu has Notifications; page uses the shared component', function () use ($S, $BASE) {
    $r = get($S['admin'], '/notifications');
    $nav = preg_match('#href="[^"]*/notifications"#', $r['body']) && str_contains($r['body'], 'Master lists');
    return [$r['code'] === 200 && $nav && str_contains($r['body'], 'id="amNotificationsPanel"'), 'code ' . $r['code'] . ' nav=' . ($nav ? 'yes' : 'no')];
});
t('ADM-05b', 'Candidate reopened: each Admin gets exactly one notification', function () use ($S, $P, $ADM2, $adminNotifCount, $db) {
    $r = post($S['rec'], ['_action' => 'reopen-candidate', 'report_id' => $P['Rejected'], 'reason' => 'HZH test reopen reason'], '/closed-candidates');
    $dec = (string)q($db, 'SELECT onboarding_decision FROM candidate_evaluation_reports WHERE id=?', [$P['Rejected']]);
    $a1 = $adminNotifCount(657, 'candidate_reopened');
    $a2 = $adminNotifCount($ADM2, 'candidate_reopened');
    return [$dec === 'pending' && $a1 === 1 && $a2 === 1, "decision=$dec admin657=$a1 admin2=$a2"];
});
t('ADM-05c', 'Admin notification names candidate and job and opens the report', function () use ($S, $TAG, $JOB) {
    $r = get($S['adm2'], '/notifications');
    $b = $r['body'];
    return [str_contains($b, "Candidate Reopened: $TAG Rep Rejected") && str_contains($b, 'Job: <strong>' . $JOB . '</strong>') && str_contains($b, 'value="open-report"'), 'code ' . $r['code']];
});
t('ADM-05d', 'Job filled: one notification per Admin', function () use ($S, $JD, $ADM2, $adminNotifCount, $db) {
    post($S['am'], ['_action' => 'toggle-jd-status', 'source_material_id' => $JD, 'job_status' => 'Filled']);
    $st = (string)q($db, 'SELECT job_status FROM jd_uploads WHERE id=?', [$JD]);
    $a1 = $adminNotifCount(657, 'job_filled');
    $a2 = $adminNotifCount($ADM2, 'job_filled');
    // Same status again: not a new event.
    post($S['am'], ['_action' => 'toggle-jd-status', 'source_material_id' => $JD, 'job_status' => 'Filled']);
    $a1b = $adminNotifCount(657, 'job_filled');
    return [$st === 'Filled' && $a1 === 1 && $a2 === 1 && $a1b === 1, "status=$st admin657=$a1 admin2=$a2 afterRepeat=$a1b"];
});
t('ADM-05e', 'Job reopened: one notification per Admin (or none if another rule refuses the reopen)', function () use ($S, $JD, $ADM2, $adminNotifCount, $db) {
    post($S['am'], ['_action' => 'toggle-jd-status', 'source_material_id' => $JD, 'job_status' => 'Open', 'reason' => 'HZH test reopen job']);
    $st = (string)q($db, 'SELECT job_status FROM jd_uploads WHERE id=?', [$JD]);
    $a1 = $adminNotifCount(657, 'job_reopened');
    $a2 = $adminNotifCount($ADM2, 'job_reopened');
    $ok = $st === 'Open' ? ($a1 === 1 && $a2 === 1) : ($a1 === 0 && $a2 === 0);
    if ($st !== 'Open') $db->prepare("UPDATE jd_uploads SET job_status='Open' WHERE id=?")->execute([$JD]);
    return [$ok, "status=$st admin657=$a1 admin2=$a2"];
});
t('ADM-05f', 'Recruiter still gets the team notification (legitimate path unchanged)', function () use ($db, $P) {
    $n = (int)q($db, "SELECT COUNT(*) FROM recruiter_notifications WHERE type='candidate_reopened' AND report_id=? AND user_id IN (SELECT id FROM users WHERE role<>'admin')", [$P['Rejected']]);
    return [$n >= 1, "team notifications=$n (actor excluded)"];
});

/* ------------------------------------------------------------ ADM-09 */
$act = $created['audit_action'];
$aIns = $db->prepare('INSERT INTO audit_log (actor_user_id, actor_role, action, entity_type, entity_id, details, created_at) VALUES (?,?,?,?,?,?,?)');
for ($i = 1; $i <= 55; $i++) {
    $when = $i <= 5 ? '2025-01-15 10:00:00' : date('Y-m-d H:i:s');
    $aIns->execute([1, 'recruiter', $act, 'candidate_resume', $R1, json_encode(['note' => "hzh-tag-$RUN-$i", 'password' => 'Secret-' . $RUN, 'reset_token' => 'tok' . $RUN]), $when]);
}
$cnt = static fn(array $r): ?int => preg_match('#Showing \d+–\d+ of (\d+) entr#u', $r['body'], $m) ? (int)$m[1] : (str_contains($r['body'], 'No audit entries match') ? 0 : null);
t('ADM-09', 'Audit log pages 50 rows per page with a pager', function () use ($S, $act) {
    $r = get($S['admin'], '/audit-log?act=' . $act);
    $rows = substr_count($r['body'], 'Hzh Test ');
    $r2 = get($S['admin'], '/audit-log?act=' . $act . '&p=2');
    $rows2 = substr_count($r2['body'], 'Hzh Test ');
    return [str_contains($r['body'], 'Showing 1–50 of 55 entries') && str_contains($r['body'], 'id="auditPager"') && str_contains($r2['body'], 'Showing 51–55 of 55'), "page1 badges=$rows page2 badges=$rows2"];
});
t('ADM-09b', 'Audit log filters: actor, date range, text', function () use ($S, $act, $RUN, $cnt) {
    $a = $cnt(get($S['admin'], "/audit-log?act=$act&actor=1"));
    $b = $cnt(get($S['admin'], "/audit-log?act=$act&actor=23"));
    $c = $cnt(get($S['admin'], "/audit-log?act=$act&from=2025-01-01&to=2025-01-31"));
    $d = $cnt(get($S['admin'], "/audit-log?act=$act&from=" . date('Y-m-d')));
    $e = $cnt(get($S['admin'], '/audit-log?q=' . urlencode("hzh-tag-$RUN-7")));
    return [$a === 55 && $b === 0 && $c === 5 && $d === 50 && $e === 1, "actor1=$a actor23=$b jan2025=$c today=$d text=$e"];
});
t('ADM-09c', 'Secrets never shown on the page', function () use ($S, $act, $RUN) {
    $r = get($S['admin'], "/audit-log?act=$act");
    return [!str_contains($r['body'], 'Secret-' . $RUN) && !str_contains($r['body'], 'tok' . $RUN) && stripos($r['body'], 'password: [removed]') !== false, 'ok'];
});
t('ADM-09d', 'CSV export of the filtered rows, audited, no secrets', function () use ($S, $act, $RUN, $db) {
    $before = (int)q($db, "SELECT COUNT(*) FROM audit_log WHERE action='audit_log_exported' AND actor_user_id=657");
    $r = get($S['admin'], "/audit-log?act=$act&from=2025-01-01&to=2025-01-31&export=csv");
    $lines = array_values(array_filter(preg_split('/\r?\n/', trim($r['body']))));
    $after = (int)q($db, "SELECT COUNT(*) FROM audit_log WHERE action='audit_log_exported' AND actor_user_id=657");
    $ok = str_contains($r['ctype'], 'text/csv') && count($lines) === 6 && !str_contains($r['body'], 'Secret-' . $RUN) && !str_contains($r['body'], 'tok' . $RUN) && $after === $before + 1;
    return [$ok, 'ctype=' . $r['ctype'] . ' lines=' . count($lines) . ' exportAudited=' . ($after - $before)];
});
t('ADM-09e', 'Non-admin cannot export the audit log', function () use ($S) {
    $r = get($S['am'], '/audit-log?export=csv');
    return [$r['code'] === 403 && !str_contains($r['ctype'], 'csv'), 'code ' . $r['code']];
});

/* ------------------------------------------------------------ BA-G2 */
$ml = static fn(array $d) => post($S['admin'], $d + ['_action' => 'admin-master-list'], '/master-lists');
$mval = static fn(string $cat, string $v) => q($db, 'SELECT id FROM jd_parameters_data WHERE category=? AND value=?', [$cat, $v]);
$V1 = "HZH $RUN 75 Days";
t('BA-G2', 'Master lists page lists the lists; add a value (audited)', function () use ($S, $ml, $mval, $V1, $db) {
    $p = get($S['admin'], '/master-lists?list=notice_period');
    $ml(['list' => 'notice_period', 'op' => 'add', 'value' => $V1]);
    $id = (int)$mval('notice_period', $V1);
    $aud = (int)q($db, "SELECT COUNT(*) FROM audit_log WHERE action='master_value_added' AND entity_id=?", [$id]);
    $opts = str_contains($p['body'], 'CTC ranges: India') && str_contains($p['body'], 'Interview modes') && str_contains($p['body'], 'Cities (locations)');
    return [$p['code'] === 200 && $opts && $id > 0 && $aud === 1, "page=" . $p['code'] . " id=$id audited=$aud"];
});
t('BA-G2b', 'Validation: duplicates, bad characters, time limit without days', function () use ($ml, $V1, $db, $RUN) {
    $before = (int)q($db, "SELECT COUNT(*) FROM jd_parameters_data WHERE value LIKE ?", ["%HZH $RUN%"]);
    $r1 = $ml(['list' => 'notice_period', 'op' => 'add', 'value' => strtolower($V1)]);
    $ml(['list' => 'notice_period', 'op' => 'add', 'value' => "HZH $RUN <script>"]);
    $r3 = $ml(['list' => 'time_limit', 'op' => 'add', 'value' => 'HZH Soon later']);
    $db->exec("DELETE FROM jd_parameters_data WHERE value='HZH Soon later'");
    $after = (int)q($db, "SELECT COUNT(*) FROM jd_parameters_data WHERE value LIKE ?", ["%HZH $RUN%"]);
    return [$before === $after && str_contains($r1['body'], 'is already in') && str_contains($r3['body'], 'number of days'), "rows before=$before after=$after"];
});
t('BA-G2c', 'Rename carries over to records; in-use value cannot be deleted, only deactivated', function () use ($ml, $mval, $V1, $db, $R1, $RUN) {
    $id = (int)$mval('notice_period', $V1);
    $db->prepare('UPDATE candidate_resumes SET screening_notice_period=? WHERE id=?')->execute([$V1, $R1]);
    $V2 = "HZH $RUN 80 Days";
    $ml(['list' => 'notice_period', 'op' => 'rename', 'id' => $id, 'value' => $V2]);
    $rec = (string)q($db, 'SELECT screening_notice_period FROM candidate_resumes WHERE id=?', [$R1]);
    $del = $ml(['list' => 'notice_period', 'op' => 'delete', 'id' => $id]);
    $still = (int)q($db, 'SELECT COUNT(*) FROM jd_parameters_data WHERE id=?', [$id]);
    $ml(['list' => 'notice_period', 'op' => 'toggle', 'id' => $id]);
    $act = (int)q($db, 'SELECT is_active FROM jd_parameters_data WHERE id=?', [$id]);
    $ml(['list' => 'notice_period', 'op' => 'toggle', 'id' => $id]);
    $act2 = (int)q($db, 'SELECT is_active FROM jd_parameters_data WHERE id=?', [$id]);
    $aud = (int)q($db, "SELECT COUNT(*) FROM audit_log WHERE entity_type='master_list' AND entity_id=? AND action IN ('master_value_renamed','master_value_deactivated','master_value_reactivated')", [$id]);
    return [$rec === $V2 && $still === 1 && str_contains($del['body'], 'cannot be deleted') && $act === 0 && $act2 === 1 && $aud === 3, "record=$rec kept=$still deactivated=" . ($act === 0 ? 'y' : 'n') . " reactivated=" . ($act2 ? 'y' : 'n') . " audits=$aud"];
});
t('BA-G2d', 'Unused value can be deleted; deactivated value leaves the dropdown', function () use ($ml, $mval, $db, $RUN, $S) {
    $v = "HZH $RUN Spare";
    $ml(['list' => 'priority', 'op' => 'add', 'value' => $v]);
    $id = (int)$mval('priority', $v);
    $ml(['list' => 'priority', 'op' => 'toggle', 'id' => $id]);
    $page = get($S['am'], '/opportunities');
    $hidden = !str_contains($page['body'], '>' . $v . '</option>');
    $ml(['list' => 'priority', 'op' => 'delete', 'id' => $id]);
    $gone = (int)q($db, 'SELECT COUNT(*) FROM jd_parameters_data WHERE id=?', [$id]) === 0;
    return [$id > 0 && $hidden && $gone, "id=$id hiddenWhenInactive=" . ($hidden ? 'y' : 'n') . " deleted=" . ($gone ? 'y' : 'n')];
});
t('BA-G2e', 'Cities: add, rename (records follow), delete', function () use ($ml, $db, $RUN, $R2) {
    $city = "Hzh $RUN Town";
    $ml(['list' => 'location', 'op' => 'add', 'state_key' => 'India|Karnataka', 'value' => $city]);
    $id = (int)q($db, "SELECT id FROM location_master WHERE country='India' AND state='Karnataka' AND city=?", [$city]);
    $db->prepare("UPDATE candidate_resumes SET screening_country='India', screening_state='Karnataka', screening_city=?, screening_location=? WHERE id=?")->execute([$city, "$city, Karnataka, India", $R2]);
    $city2 = "Hzh $RUN City";
    $ml(['list' => 'location', 'op' => 'rename', 'id' => $id, 'value' => $city2]);
    $rec = $db->query("SELECT screening_city, screening_location FROM candidate_resumes WHERE id=$R2")->fetch();
    $db->prepare("UPDATE candidate_resumes SET screening_country=NULL, screening_state=NULL, screening_city=NULL, screening_location=NULL WHERE id=?")->execute([$R2]);
    $ml(['list' => 'location', 'op' => 'delete', 'id' => $id]);
    $gone = (int)q($db, 'SELECT COUNT(*) FROM location_master WHERE id=?', [$id]) === 0;
    return [$id > 0 && $rec['screening_city'] === $city2 && $rec['screening_location'] === "$city2, Karnataka, India" && $gone, "id=$id record={$rec['screening_location']} deleted=" . ($gone ? 'y' : 'n')];
});
t('BA-G2f', 'Interview modes come from the master list; non-admins are refused', function () use ($db, $S) {
    $modes = (int)q($db, "SELECT COUNT(*) FROM jd_parameters_data WHERE category='interview_mode' AND is_active=1");
    $r = post($S['am'], ['_action' => 'admin-master-list', 'list' => 'priority', 'op' => 'add', 'value' => 'HZH Not Allowed'], '/master-lists');
    $g = get($S['am'], '/master-lists');
    $none = (int)q($db, "SELECT COUNT(*) FROM jd_parameters_data WHERE value='HZH Not Allowed'") === 0;
    return [$modes >= 3 && $r['code'] === 403 && $g['code'] === 403 && $none, "modes=$modes post=" . $r['code'] . ' get=' . $g['code']];
});

/* ------------------------------------------------------------ PHP log check */
t('LOG', 'No PHP warnings/notices from index.php during the run', function () use ($BASE) {
    $log = 'C:/xampp/apache/logs/error.log';
    $tail = is_file($log) ? (string)file_get_contents($log, false, null, max(0, filesize($log) - 200000)) : '';
    $folder = basename(parse_url($BASE, PHP_URL_PATH) ?: '');
    $bad = [];
    foreach (preg_split('/\r?\n/', $tail) as $line) {
        if (str_contains($line, $folder . '\\index.php') && preg_match('/PHP (Warning|Notice|Fatal|Deprecated)/', $line) && strtotime(substr($line, 1, 31) ?: '') >= time() - 600) $bad[] = substr($line, 0, 220);
    }
    return [!$bad, $bad ? count($bad) . ' entries, e.g. ' . $bad[0] : 'clean'];
});

/* ------------------------------------------------------------ cleanup */
if (getenv('HZH_KEEP')) { echo "fixtures kept (HZH_KEEP set): job $JD\n"; } else try {
    $db->prepare('DELETE FROM recruiter_notifications WHERE report_id IN (SELECT id FROM candidate_evaluation_reports WHERE assessment_generation_id=?)' . ($notifCols ? ' OR source_material_id=?' : ' OR 0=?'))->execute([$G, $JD]);
    if ($created['notif']) $db->exec('DELETE FROM recruiter_notifications WHERE id IN (' . implode(',', $created['notif']) . ')');
    $db->prepare('DELETE FROM recruiter_notifications WHERE user_id=?')->execute([$ADM2]);
    $db->prepare('DELETE FROM audit_log WHERE action=?')->execute([$act]);
    $db->prepare("DELETE FROM jd_parameters_data WHERE value LIKE ?")->execute(["HZH $RUN%"]);
    $db->prepare('DELETE FROM assessment_invitations WHERE assessment_generation_id=?')->execute([$G]);
    $db->prepare('DELETE FROM candidate_evaluation_reports WHERE assessment_generation_id=?')->execute([$G]);
    $db->prepare('DELETE FROM assessment_generations WHERE id=?')->execute([$G]);
    $db->prepare('DELETE FROM job_match_results WHERE source_material_id=?')->execute([$JD]);
    $db->prepare('DELETE FROM candidate_resumes WHERE source_material_id=?')->execute([$JD]);
    $db->prepare('DELETE FROM jd_assignments WHERE source_material_id=?')->execute([$JD]);
    $db->prepare('DELETE FROM jd_uploads WHERE id=?')->execute([$JD]);
    $db->prepare('UPDATE users SET is_active=0 WHERE id=?')->execute([$ADM2]);
} catch (Throwable $e) {
    echo "cleanup note: " . $e->getMessage() . "\n";
}
foreach ($SIDS as $sid) @unlink(SESS_DIR . '/sess_' . $sid);

$pass = count(array_filter($results));
$n = count($results);
echo "$n cases, $pass passed, " . ($n - $pass) . " failed\n";
exit($pass === $n ? 0 : 1);
