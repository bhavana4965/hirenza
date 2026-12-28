<?php
// Group L tests (Account Manager screens): AM-12, AM-14, AM-15, AM-16, AM-17, AM-18, AM-19, ADM-14, BA-G8.
// Usage: php tests.php <BASE_URL> <DB_NAME>. Creates HZL-<run> fixtures, removes them, exits 1 on any FAIL.
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_fixl', '/');
$DBN = $argv[2] ?? 'hz_fixl';
if (strtolower($DBN) === 'talentassessmentdb') { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$db = new PDO('mysql:host=localhost;dbname=' . $DBN . ';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$RUN = substr(bin2hex(random_bytes(3)), 0, 6);
$TAG = 'HZL-' . $RUN;
const SESS_DIR = 'C:/xampp/tmp';
const ADMIN = 657;
const AM = 70;      // org Pamten
const AM_QA = 698;  // org Hirenza QA
const REC = 1;      // PamTen
const REC_QA = 699; // Hirenza QA

function ins(PDO $db, string $sql, array $p): int { $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(PDO $db, string $sql, array $p = []) { $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
function row(PDO $db, string $sql, array $p = []): array { $st = $db->prepare($sql); $st->execute($p); return $st->fetch() ?: []; }
$SIDS = [];
function mksess(PDO $db, int $uid, string $sid, array $extra = []): void {
    global $SIDS;
    $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 'hzl-csrf-' . $sid, 'last_activity' => time()];
    if (array_key_exists('session_version', $u)) { $data['session_version'] = (int)$u['session_version']; }
    $data += $extra;
    $s = '';
    foreach ($data as $k => $v) $s .= $k . '|' . serialize($v);
    file_put_contents(SESS_DIR . '/sess_' . $sid, $s);
    $SIDS[] = $sid;
}
function opts(string $method, string $path, array $post, ?string $sid): array {
    global $BASE;
    $o = [CURLOPT_URL => $BASE . $path, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 120, CURLOPT_ENCODING => ''];
    if ($sid) $o[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($post); }
    return $o;
}
function http(string $method, string $path, array $post = [], ?string $sid = null): array {
    $ch = curl_init(); curl_setopt_array($ch, opts($method, $path, $post, $sid));
    $body = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ['code' => $code, 'body' => $body];
}
function post(string $sid, array $data, string $path = '/dashboard'): array { return http('POST', $path, $data + ['_csrf' => 'hzl-csrf-' . $sid], $sid); }
function get(string $sid, string $path): array { return http('GET', $path, [], $sid); }
function flash(string $body): string { if (preg_match('#class="al al--[eis]" role="status">.*?<span>(.*?)</span></div>#s', $body, $m) || preg_match('#<p class="(?:success|error|info)">(.*?)</p>#s', $body, $m)) return trim(html_entity_decode(strip_tags($m[1]))); return '(no flash)'; }
function txt(string $html): string { return trim((string)preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html)))); }
$results = [];
function t(string $id, string $title, callable $fn): void {
    global $results;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage() . ' @' . $e->getLine(); }
    $results[] = $ok;
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ' ' . $title . ' | ' . str_replace("\n", ' ', substr((string)$actual, 0, 300)) . "\n";
}
function status_of(PDO $db, int $jd): string { return (string)q($db, "SELECT COALESCE(NULLIF(job_status,''),'Open') FROM jd_uploads WHERE id=?", [$jd]); }

/* ------------------------------------------------------------ fixtures */
$jdSql = 'INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)';
$JDS = [];
$mkJd = function (string $name, string $ref, int $owner = AM, string $org = 'Pamten', int $vac = 1, string $st = 'Open') use ($db, $jdSql, $TAG, &$JDS): int {
    $id = ins($db, $jdSql, [$owner, $org, 'hzl.txt', "$TAG $name", 'PamTen', "$TAG-$ref", 'Java, Spring Boot, SQL', 'High', '30 Days', 'Full-Time', $vac, $st]);
    $JDS[] = $id;
    return $id;
};
$JD_A = $mkJd('Java Developer', 'A');           // AM-12 / AM-18 / AM-19
$JD_B = $mkJd('Filled Role', 'B');              // BA-G8 manual Filled
$JD_C = $mkJd('Auto Fill Role', 'C');           // BA-G8 Filled by Mark Onboarded
$JD_D = $mkJd('Feedback Role', 'D', AM, 'Pamten', 3); // AM-15 / AM-16
$JD_Q = $mkJd('QA Org Role', 'Q', AM_QA, 'Hirenza QA'); // ADM-14 (org Hirenza QA)
$asSql = 'INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)';
$AS_A = ins($db, $asSql, [$JD_A, REC, AM]);
foreach ([$JD_B, $JD_C, $JD_D] as $j) ins($db, $asSql, [$j, REC, AM]);
$resSql = 'INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status,is_deleted_from_match,is_bulk_upload) VALUES (?,?,?,?,?,?,?,?,0,0)';
$mSql = "INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,linkedin_penalty,score_breakdown,matched_skills,skill_gaps) VALUES (?,?,?,?,0,'{}','[]','[]')";
$genSql = "INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,?,1,'Mid-Level','Mixed','{\"questions\":[]}')";
$invSql = "INSERT INTO assessment_invitations (assessment_generation_id,candidate_resume_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id,evaluation_report_id,expires_at,submitted_at) VALUES (?,?,?,?,?,?,0,'link_ready',25,?,?,NOW() + INTERVAL 5 DAY,?)";
$repSql = "INSERT INTO candidate_evaluation_reports (assessment_generation_id,candidate_name,candidate_answers,evaluations,total_score,max_score,job_knowledge_match,is_selected,submitted_by_user_id,onboarding_decision,is_onboarded,offer_status,hold_prev_screening) VALUES (?,?,'[]','[]',8,10,80,1,1,?,?,?,?)";
$GENS = [];
$n = 0;
/** One candidate for $jd: resume (+ invitation, + report when $dec !== null). Returns [resume id, report id, invitation id]. */
$cand = function (int $jd, string $name, string $scr, ?string $dec = null, int $onb = 0, ?string $offer = null, bool $invite = false, ?string $holdPrev = null) use ($db, $resSql, $mSql, $genSql, $invSql, $repSql, $RUN, &$GENS, &$n): array {
    $n++;
    $em = "hzl.$n.$RUN@example.test";
    $r = ins($db, $resSql, [$jd, REC, $name, $em, "hzl$n.pdf", 'Java Spring SQL', $scr, $dec !== null ? 'Completed' : ($invite ? 'Invited' : 'Not Started')]);
    ins($db, $mSql, [$jd, $r, 80, 80]);
    $rep = 0; $inv = 0;
    if ($dec !== null || $invite) {
        $g = ins($db, $genSql, [$jd, REC]); $GENS[] = $g;
        if ($dec !== null) $rep = ins($db, $repSql, [$g, $name, $dec, $onb, $offer, $holdPrev]);
        $inv = ins($db, $invSql, [$g, $r, $name, $em, bin2hex(random_bytes(16)), $rep ? 'submitted' : 'pending', REC, $rep ?: null, $rep ? date('Y-m-d H:i:s') : null]);
    }
    return [$r, $rep, $inv];
};
// BA-G8 job B: in process = screening (B1), invited not submitted (B2), on hold (B3), awaiting decision (B8); not in process = offer accepted (B4), rejected (B5), disqualified (B6), onboarded (B7).
[$B1] = $cand($JD_B, "$TAG Bee One", 'Pending');
[$B2, , $B2inv] = $cand($JD_B, "$TAG Bee Two", 'Resume Shortlisted', null, 0, null, true);
[$B3r, $B3] = $cand($JD_B, "$TAG Bee Three", 'On Hold', 'on_hold', 0, 'Offer Pending', false, 'Resume Shortlisted');
[, $B4] = $cand($JD_B, "$TAG Bee Four", 'Resume Shortlisted', 'pending', 0, 'Offer Accepted');
[, $B5] = $cand($JD_B, "$TAG Bee Five", 'Rejected', 'rejected');
[$B6] = $cand($JD_B, "$TAG Bee Six", 'Rejected');
$db->prepare('UPDATE candidate_resumes SET disqualified_at=NOW(), disqualified_by=? WHERE id=?')->execute([REC, $B6]);
[, $B7] = $cand($JD_B, "$TAG Bee Seven", 'Resume Shortlisted', 'onboarded', 1);
[$B8r, $B8] = $cand($JD_B, "$TAG Bee Eight", 'Resume Shortlisted', 'pending');
$db->prepare("UPDATE candidate_evaluation_reports SET onboarding_decision='rejected', closed_reason='x', closed_at=NOW() WHERE id=?")->execute([$B5]);
// BA-G8 job C (vacancies 1): C1 selected, will be Mark Onboarded; C2 still in screening.
[, $C1] = $cand($JD_C, "$TAG Cee One", 'Resume Shortlisted', 'pending');
[$C2] = $cand($JD_C, "$TAG Cee Two", 'Pending');
// AM-15 / AM-16 job D.
[, $D1] = $cand($JD_D, "$TAG Dee One", 'Resume Shortlisted', '', 0);
$db->prepare("UPDATE candidate_evaluation_reports SET is_selected=0, onboarding_decision=NULL WHERE id=?")->execute([$D1]);
[, $D2] = $cand($JD_D, "$TAG Dee Two", 'Resume Shortlisted', 'onboarded', 1);
[, $D3] = $cand($JD_D, "$TAG Dee Three", 'Resume Shortlisted', 'pending');
$NOTIF0 = (int)q($db, 'SELECT COALESCE(MAX(id),0) FROM recruiter_notifications');
$AUDIT0 = (int)q($db, 'SELECT COALESCE(MAX(id),0) FROM audit_log');
$S = [];
foreach (['am', 'amqa', 'rec', 'adm', 'opp', 'opp0', 'recqa'] as $k) $S[$k] = 'hzl' . $RUN . $k . bin2hex(random_bytes(6));
mksess($db, AM, $S['am']);
mksess($db, AM_QA, $S['amqa']);
mksess($db, REC, $S['rec']);
mksess($db, ADMIN, $S['adm']);
mksess($db, REC_QA, $S['recqa']);
mksess($db, AM, $S['opp'], ['opp_jd_clicked' => true, 'opp_panel_open' => true, 'opp_uploaded_jd_ids' => [$JD_A], 'source_id' => $JD_A, 'opp_proceed_assign_clicked' => false]);
mksess($db, AM, $S['opp0'], ['opp_panel_open' => true]);

/* ------------------------------------------------------------ AM-12 */
t('AM12-1', 'Close role on another organisation\'s job: access denied, job stays Open', function () use ($db, $S, $JD_A) {
    $r = post($S['amqa'], ['_action' => 'toggle-jd-status', 'source_material_id' => $JD_A, 'job_status' => 'Closed', 'status_reason' => 'Testing other org']);
    $f = flash($r['body']);
    return [str_contains($f, 'Job role not found or access denied') && status_of($db, $JD_A) === 'Open', $f . ' / ' . status_of($db, $JD_A)];
});
t('AM12-2', 'Close role with a missing job id says not found (no silent success)', function () use ($S) {
    $f = flash(post($S['am'], ['_action' => 'toggle-jd-status', 'source_material_id' => 0, 'job_status' => 'Closed', 'status_reason' => 'Testing missing'])['body']);
    return [str_contains($f, 'Job role not found or access denied'), $f];
});
t('AM12-3', 'Unassign / extend deadline of another AM\'s assignment: error, nothing changes', function () use ($db, $S, $AS_A) {
    $due0 = q($db, 'SELECT due_at FROM jd_assignments WHERE id=?', [$AS_A]);
    $f1 = flash(post($S['amqa'], ['_action' => 'unassign-job', 'assignment_id' => $AS_A])['body']);
    $f2 = flash(post($S['amqa'], ['_action' => 'extend-assignment-deadline', 'assignment_id' => $AS_A, 'extend_days' => 7])['body']);
    $still = (int)q($db, 'SELECT COUNT(*) FROM jd_assignments WHERE id=?', [$AS_A]);
    $due1 = q($db, 'SELECT due_at FROM jd_assignments WHERE id=?', [$AS_A]);
    return [str_contains($f1, 'Assignment not found or access denied') && str_contains($f2, 'Assignment not found or access denied') && $still === 1 && $due0 === $due1, "$f1 | $f2 | rows=$still"];
});
t('AM12-4', 'Legit: owner AM closes (reason) and reopens the job', function () use ($db, $S, $JD_A) {
    $f1 = flash(post($S['am'], ['_action' => 'toggle-jd-status', 'source_material_id' => $JD_A, 'job_status' => 'Closed', 'status_reason' => 'Client paused hiring'], '/opportunities')['body']);
    $s1 = status_of($db, $JD_A);
    $f2 = flash(post($S['am'], ['_action' => 'toggle-jd-status', 'source_material_id' => $JD_A, 'job_status' => 'Open', 'status_reason' => 'Client resumed hiring'], '/opportunities')['body']);
    return [str_contains($f1, 'status updated to Closed') && $s1 === 'Closed' && str_contains($f2, 'reopened') && status_of($db, $JD_A) === 'Open', "$f1 | $f2"];
});

/* ------------------------------------------------------------ AM-18 */
t('AM18-1', 'Opportunities (AM): Status column, badge and Close Role action per row', function () use ($S, $TAG) {
    $b = get($S['am'], '/opportunities?opp_q=' . urlencode($TAG))['body'];
    $hasTh = (bool)preg_match('#<th>Resumes uploaded</th><th>Status</th><th>SLA / Deadline</th>#', $b);
    preg_match('#<tr>(?:(?!</tr>).)*' . preg_quote("$TAG Java Developer", '#') . '.*?</tr>#s', $b, $m);
    $rowHtml = $m[0] ?? '';
    $ok = $hasTh && str_contains($rowHtml, 'hz-badge--applied') && str_contains($rowHtml, 'value="toggle-jd-status"') && str_contains($rowHtml, 'name="job_status" value="Closed"') && str_contains($rowHtml, 'Close Role');
    return [$ok, 'th=' . (int)$hasTh . ' row=' . substr(txt($rowHtml), 0, 120)];
});
t('AM18-3', 'Opportunities search lists each job once (no duplicated rows)', function () use ($S, $TAG) {
    $b = get($S['am'], '/opportunities?opp_q=' . urlencode("$TAG Java Developer"))['body'];
    $n = substr_count($b, '<strong>' . "$TAG Java Developer" . '</strong>');
    return [$n === 1, "rows=$n"];
});
/* ------------------------------------------------------------ BA-G8 */
t('BAG8-1', 'Marking the job Filled offers "Close remaining candidates"', function () use ($db, $S, $JD_B) {
    $b = post($S['am'], ['_action' => 'toggle-jd-status', 'source_material_id' => $JD_B, 'job_status' => 'Filled'], '/opportunities')['body'];
    $ok = status_of($db, $JD_B) === 'Filled' && str_contains($b, 'fixl-close-offer') && str_contains($b, 'close-remaining?job=' . $JD_B) && str_contains(txt($b), '4 candidates are still in process');
    preg_match('#fixl-close-offer.*?</div>#s', $b, $m);
    return [$ok, status_of($db, $JD_B) . ' | ' . txt($m[0] ?? '(no banner)')];
});
t('BAG8-2', 'Banner shown once; Filled row keeps a "Close remaining (4)" link (Opportunities + My dashboard)', function () use ($S, $TAG, $JD_B) {
    $b = get($S['am'], '/opportunities?opp_q=' . urlencode($TAG))['body'];
    $d = get($S['am'], '/dashboard')['body'];
    $ok = !str_contains($b, 'fixl-close-offer') && str_contains($b, 'Close remaining (4)') && str_contains($d, 'close-remaining?job=' . $JD_B);
    return [$ok, 'banner=' . (int)str_contains($b, 'fixl-close-offer') . ' oppLink=' . (int)str_contains($b, 'Close remaining (4)') . ' dashLink=' . (int)str_contains($d, 'close-remaining?job=' . $JD_B)];
});
t('AM18-2', 'Opportunities filters include Status ("All Statuses", once statuses differ)', function () use ($S, $TAG) {
    $b = get($S['am'], '/opportunities?opp_q=' . urlencode($TAG))['body'];
    return [str_contains($b, 'All Statuses'), str_contains($b, 'All Statuses') ? 'found' : 'missing'];
});

t('BAG8-3', 'Close remaining page lists only candidates still in process', function () use ($S, $TAG, $JD_B) {
    $b = get($S['am'], '/close-remaining?job=' . $JD_B)['body'];
    $want = ['One', 'Two', 'Three', 'Eight']; $not = ['Four', 'Five', 'Six', 'Seven'];
    $okW = array_filter($want, fn($w) => str_contains($b, "$TAG Bee $w"));
    $okN = array_filter($not, fn($w) => !str_contains($b, "$TAG Bee $w"));
    $ok = count($okW) === 4 && count($okN) === 4 && str_contains($b, 'name="notify_candidates"') && !preg_match('#<input[^>]*name="notify_candidates"[^>]*\schecked#', $b) && str_contains($b, 'minlength="5"');
    return [$ok, 'listed ' . count($okW) . '/4, excluded ' . count($okN) . '/4, notify=' . (int)str_contains($b, 'name="notify_candidates"') . ' checked=' . (int)preg_match('#<input[^>]*name="notify_candidates"[^>]*\schecked#', $b) . ' minlen=' . (int)str_contains($b, 'minlength="5"')];
});
t('BAG8-4', 'Reason under 5 characters is refused; nothing closed', function () use ($db, $S, $JD_B, $B3) {
    $f = flash(post($S['am'], ['_action' => 'close-remaining-candidates', 'source_material_id' => $JD_B, 'reason' => 'abc', 'candidates' => ['r' . $B3]])['body']);
    return [str_contains($f, 'at least 5 characters') && q($db, 'SELECT onboarding_decision FROM candidate_evaluation_reports WHERE id=?', [$B3]) === 'on_hold', $f];
});
t('BAG8-5', 'AM of another organisation cannot use it (page + POST)', function () use ($db, $S, $JD_B, $B3) {
    $p = get($S['amqa'], '/close-remaining?job=' . $JD_B)['body'];
    $f = flash(post($S['amqa'], ['_action' => 'close-remaining-candidates', 'source_material_id' => $JD_B, 'reason' => 'Other org trying', 'candidates' => ['r' . $B3]])['body']);
    return [str_contains($p, 'Job role not found or access denied') && str_contains($f, 'Job role not found or access denied') && q($db, 'SELECT onboarding_decision FROM candidate_evaluation_reports WHERE id=?', [$B3]) === 'on_hold', $f];
});
t('BAG8-6', 'Recruiter cannot post the bulk close', function () use ($db, $S, $JD_B, $B1) {
    $r = post($S['rec'], ['_action' => 'close-remaining-candidates', 'source_material_id' => $JD_B, 'reason' => 'Recruiter trying', 'candidates' => ['c' . $B1]]);
    return [$r['code'] === 403 && q($db, 'SELECT screening_status FROM candidate_resumes WHERE id=?', [$B1]) === 'Pending', 'HTTP ' . $r['code']];
});
t('BAG8-7', 'Bulk close: report candidates Rejected (closed fields), resume candidates disqualified, links expired, one audit each', function () use ($db, $S, $JD_B, $B1, $B2, $B2inv, $B3, $B3r, $B8, $B4, $AUDIT0) {
    $f = flash(post($S['am'], ['_action' => 'close-remaining-candidates', 'source_material_id' => $JD_B, 'reason' => 'All vacancies filled', 'candidates' => ['c' . $B1, 'c' . $B2, 'r' . $B3, 'r' . $B8, 'r' . $B4]])['body']);
    $r3 = row($db, 'SELECT onboarding_decision, closed_reason, closed_prev_status, closed_at, onboarded_at FROM candidate_evaluation_reports WHERE id=?', [$B3]);
    $r8 = (string)q($db, 'SELECT onboarding_decision FROM candidate_evaluation_reports WHERE id=?', [$B8]);
    $r4 = (string)q($db, 'SELECT onboarding_decision FROM candidate_evaluation_reports WHERE id=?', [$B4]);
    $c1 = row($db, 'SELECT screening_status, disqualified_at, disq_prev_status FROM candidate_resumes WHERE id=?', [$B1]);
    $c3 = (string)q($db, 'SELECT screening_status FROM candidate_resumes WHERE id=?', [$B3r]);
    $exp = (int)q($db, 'SELECT expires_at <= NOW() FROM assessment_invitations WHERE id=?', [$B2inv]);
    $aud = (int)q($db, "SELECT COUNT(*) FROM audit_log WHERE id>? AND action='candidate_closed_job_filled'", [$AUDIT0]);
    $ok = str_contains($f, 'Closed 4 candidates') && str_contains($f, 'skipped') && $r3['onboarding_decision'] === 'rejected' && str_starts_with((string)$r3['closed_reason'], 'Job filled: All vacancies filled') && $r3['closed_prev_status'] === 'Resume Shortlisted' && $r3['closed_at'] && $r3['onboarded_at'] === null
        && $r8 === 'rejected' && $r4 === 'pending' && $c1['screening_status'] === 'Rejected' && $c1['disqualified_at'] && $c1['disq_prev_status'] === 'Pending' && $c3 === 'Rejected' && $exp === 1 && $aud === 4;
    return [$ok, "$f | r3=" . json_encode($r3) . " r4=$r4 c1=" . json_encode($c1) . " exp=$exp audits=$aud"];
});
t('BAG8-8', 'Closed candidates show in Closed Candidates and can be reopened / reinstated', function () use ($db, $S, $B3, $B1, $TAG) {
    $b = get($S['adm'], '/closed-candidates?cc_q=' . urlencode($TAG) . '&dq_q=' . urlencode($TAG))['body'];
    $listed = str_contains($b, "$TAG Bee Three") && str_contains($b, "$TAG Bee One") && str_contains($b, 'Job filled: All vacancies filled');
    $f1 = flash(post($S['adm'], ['_action' => 'reopen-candidate', 'report_id' => $B3, 'reason' => 'Reopen test'], '/closed-candidates')['body']);
    $f2 = flash(post($S['adm'], ['_action' => 'reinstate-candidate', 'resume_id' => $B1, 'reason' => 'Reinstate test'], '/closed-candidates')['body']);
    $dec = q($db, 'SELECT onboarding_decision FROM candidate_evaluation_reports WHERE id=?', [$B3]);
    $scr = q($db, 'SELECT screening_status FROM candidate_resumes WHERE id=?', [$B1]);
    return [$listed && $dec === 'pending' && $scr === 'Pending', "listed=" . (int)$listed . " | $f1 | $f2"];
});
t('BAG8-9', 'Optional email: failures reported to the user and one Admin alert (no addresses)', function () use ($db, $S, $JD_B, $B3, $TAG, $NOTIF0) {
    // B3 is back in process after the reopen; close it again with "Email the candidates" (no mail keys in QA: sending fails).
    $f = flash(post($S['am'], ['_action' => 'close-remaining-candidates', 'source_material_id' => $JD_B, 'reason' => 'Position filled now', 'candidates' => ['r' . $B3], 'notify_candidates' => '1'])['body']);
    $al = row($db, "SELECT title, message FROM recruiter_notifications WHERE id>? AND user_id=? AND type='email_failed' AND message LIKE ? ORDER BY id DESC LIMIT 1", [$NOTIF0, ADMIN, '%position filled%']);
    $aud = (string)q($db, "SELECT details FROM audit_log WHERE action='candidate_closed_job_filled' AND entity_id=? ORDER BY id DESC LIMIT 1", [$B3]);
    $ok = str_contains($f, 'Closed 1 candidate') && str_contains($f, 'could not be sent') && $al && str_contains((string)$al['title'], "$TAG Bee Three") && !str_contains((string)$al['message'], '@') && str_contains($aud, 'failed');
    return [$ok, "$f | alert=" . ($al['title'] ?? 'none')];
});
t('BAG8-10', 'Not offered for an Open job (page note, POST refused)', function () use ($db, $S, $JD_A) {
    $p = txt(get($S['am'], '/close-remaining?job=' . $JD_A)['body']);
    $f = flash(post($S['am'], ['_action' => 'close-remaining-candidates', 'source_material_id' => $JD_A, 'reason' => 'Should not work', 'candidates' => ['c1']])['body']);
    return [str_contains($p, 'offered once the job role is Filled') && str_contains($f, 'once the job role is Filled'), $f];
});
t('BAG8-11', 'Filled by Mark Onboarded (vacancy reached) also offers the bulk close', function () use ($db, $S, $JD_C, $C1) {
    $b = post($S['am'], ['_action' => 'am-onboarding-decision', 'report_id' => $C1, 'decision' => 'onboard', 'return_to' => 'reports'], '/reports')['body'];
    $ok = status_of($db, $JD_C) === 'Filled' && str_contains($b, 'close-remaining?job=' . $JD_C) && str_contains($b, 'fixl-close-offer');
    return [$ok, status_of($db, $JD_C) . ' | ' . flash($b)];
});

/* ------------------------------------------------------------ AM-15 */
t('AM15-1', 'Candidate Selected notification points to Evaluation Reports and links filtered to the candidate', function () use ($db, $S, $D1, $TAG, $NOTIF0) {
    post($S['rec'], ['_action' => 'mark-reports-selected', 'report_ids' => [$D1]], '/reports');
    $msg = (string)q($db, "SELECT message FROM recruiter_notifications WHERE id>? AND user_id=? AND type='candidate_selected' AND report_id=? ORDER BY id DESC LIMIT 1", [$NOTIF0, AM, $D1]);
    $b = get($S['am'], '/notifications')['body'];
    $link = 'reports?rep_q=' . urlencode("$TAG Dee One");
    $ok = str_contains($msg, 'Open Evaluation Reports to mark Onboard, Hold, or Reject') && !str_contains($msg, 'dashboard') && str_contains($b, htmlspecialchars($link)) && str_contains($b, '<h2>Notifications</h2>') && !str_contains($b, 'Candidate Selection Notifications');
    return [$ok, $msg];
});
t('AM15-2', 'The link opens Evaluation Reports showing that candidate only', function () use ($S, $TAG) {
    $b = get($S['am'], '/reports?rep_q=' . urlencode("$TAG Dee One"))['body'];
    return [str_contains($b, "$TAG Dee One") && !str_contains($b, "$TAG Dee Three"), 'one=' . (int)str_contains($b, "$TAG Dee One") . ' three=' . (int)str_contains($b, "$TAG Dee Three")];
});

/* ------------------------------------------------------------ AM-14 */
t('AM14-1', 'Interview chip styles come from the shared stylesheet on every page', function () use ($S, $BASE) {
    $b = get($S['am'], '/reports')['body'];
    $css = http('GET', '/css/components.css')['body'];
    return [str_contains($b, 'css/components.css') && str_contains($css, '.hz-iv-chip {') && str_contains($css, '.hz-iv-progress {'), 'css chip rule ' . (str_contains($css, '.hz-iv-chip {') ? 'present' : 'missing')];
});

/* ------------------------------------------------------------ AM-16 */
$fb = function (array $over) use ($S, $D2) {
    return post($S['am'], $over + ['_action' => 'save-onboarding-feedback', 'report_id' => $D2, 'feedback_mode' => 'edit', 'cycle_number' => 1, 'client_name' => 'PamTen', 'client_contact_email' => 'hzl.client@example.test', 'client_status' => 'Received', 'client_rating' => '4', 'client_feedback' => 'Good start', 'candidate_status' => 'Pending', 'recorded_date' => date('Y-m-d')], '/onboarding-feedback');
};
t('AM16-1', 'Invalid client contact email is refused, nothing saved', function () use ($db, $fb, $D2) {
    $f = flash($fb(['client_contact_email' => 'not-an-email'])['body']);
    return [str_contains($f, 'valid client contact email') && (int)q($db, 'SELECT COUNT(*) FROM onboarding_feedback WHERE evaluation_report_id=? AND client_contact_email=?', [$D2, 'not-an-email']) === 0, $f];
});
t('AM16-2', 'Recorded date in the future is refused', function () use ($db, $fb, $D2) {
    $fut = date('Y-m-d', strtotime('+40 days'));
    $f = flash($fb(['recorded_date' => $fut])['body']);
    return [str_contains($f, 'cannot be in the future') && (int)q($db, 'SELECT COUNT(*) FROM onboarding_feedback WHERE evaluation_report_id=? AND recorded_date=?', [$D2, $fut]) === 0, $f];
});
t('AM16-3', 'Legit: valid email and today\'s date are saved; form has type=email and max', function () use ($db, $fb, $D2, $S) {
    $f = flash($fb([])['body']);
    $saved = (int)q($db, 'SELECT COUNT(*) FROM onboarding_feedback WHERE evaluation_report_id=? AND client_contact_email=?', [$D2, 'hzl.client@example.test']);
    $page = get($S['am'], '/onboarding-feedback')['body'];
    $ok = $saved === 1 && str_contains($page, 'name="client_contact_email" type="email"') && str_contains($page, 'name="recorded_date" type="hidden" value="" max="' . date('Y-m-d') . '"') && str_contains($page, 'Future dates cannot be chosen');
    return [$ok, "$f | saved=$saved"];
});

/* ------------------------------------------------------------ AM-17 */
t('AM17-1', 'Filter script labels: "All Submitters", other plurals unchanged', function () {
    $js = http('GET', '/assets/js/hz-table-filters.js')['body'];
    if (!preg_match('#var PLURAL_SPECIAL = .*?;\s*function plural\(label\) \{.*?\n    \}\n#s', $js, $m) || !preg_match('#function norm\(s\) \{.*?\}#', $js, $n2)) return [false, 'plural() not found'];
    $f = sys_get_temp_dir() . '/hzl_plural_' . getmypid() . '.js';
    file_put_contents($f, $m[0] . $n2[0] . "\nconsole.log(['Submitted By','Assigned By','Assigned To','Selected By','Status','Client Name','Recruiters','Job Role','Priority','Team Member'].map(plural).join('|'));");
    $out = trim((string)shell_exec('node ' . escapeshellarg($f) . ' 2>&1'));
    @unlink($f);
    return [$out === 'Submitters|Assigners|Assignees|Selected By|Statuses|Client Names|Recruiters|Job Roles|Priorities|Team Members', $out];
});

/* ------------------------------------------------------------ AM-19 */
t('AM19-1', 'After Process & Upload JD, Assign is enabled without the template step; template marked optional', function () use ($S) {
    $b = get($S['opp'], '/opportunities')['body'];
    preg_match('#<button type="submit" id="assignSelectedJobsBtn"[^>]*>#', $b, $m);
    $btn = $m[0] ?? '';
    $ok = $btn !== '' && !str_contains($btn, 'disabled') && str_contains($b, 'Role Template (optional)') && !str_contains($b, 'Proceed to Assign Job Role');
    return [$ok, $btn ?: '(no button)'];
});
t('AM19-2', 'Before any JD upload the Assign button stays disabled', function () use ($S) {
    $b = get($S['opp0'], '/opportunities')['body'];
    preg_match('#<button type="submit" id="assignSelectedJobsBtn"[^>]*>#', $b, $m);
    $btn = $m[0] ?? '';
    return [$btn === '' || (str_contains($btn, 'disabled') && str_contains($btn, 'Process &amp; Upload JD first')), $btn ?: '(no assign form)'];
});
t('AM19-3', 'Legit: assign the uploaded JD without choosing a template', function () use ($db, $S, $JD_A) {
    $f = flash(post($S['opp'], ['_action' => 'assign-job', 'source_material_ids' => [$JD_A], 'assignee_ids' => [6], 'notes' => ''], '/opportunities')['body']);
    $n = (int)q($db, 'SELECT COUNT(*) FROM jd_assignments WHERE source_material_id=? AND assigned_to_user_id=6', [$JD_A]);
    return [$n === 1, "$f | rows=$n"];
});

/* ------------------------------------------------------------ ADM-14 (Hirenza QA organisation, AM 698) */
t('ADM14-1', 'No open assignments: "No open assignments."', function () use ($db, $S) {
    $open = (int)q($db, "SELECT COUNT(*) FROM jd_assignments ja JOIN jd_uploads j ON j.id=ja.source_material_id JOIN users u ON u.id=ja.assigned_to_user_id WHERE u.organization_name='Hirenza QA' AND COALESCE(NULLIF(j.job_status,''),'Open')='Open'");
    $b = get($S['amqa'], '/admin-dashboard')['body'];
    preg_match('#id="execUnsubmittedSlaPanel".*?</table>#s', $b, $m);
    $p = txt($m[0] ?? '');
    if ($open > 0) return [true, "skipped: $open open assignment(s) in the org already"];
    return [str_contains($p, 'No open assignments.') && !str_contains($p, 'have received candidate submissions'), substr($p, -120)];
});
t('ADM14-2', 'Open assignments all with submissions: keeps "All active assigned job roles have received candidate submissions."', function () use ($db, $S, $JD_Q, $asSql, $resSql, $RUN) {
    ins($db, $asSql, [$JD_Q, REC_QA, AM_QA]);
    $r = ins($db, $resSql, [$JD_Q, REC_QA, 'HZL QA Cand', "hzl.qa.$RUN@example.test", 'q.pdf', 'x', 'Pending', 'Not Started']);
    $b = get($S['amqa'], '/admin-dashboard')['body'];
    preg_match('#id="execUnsubmittedSlaPanel".*?</table>#s', $b, $m);
    $p = txt($m[0] ?? '');
    $db->prepare('DELETE FROM candidate_resumes WHERE id=?')->execute([$r]);
    $b2 = get($S['amqa'], '/admin-dashboard')['body'];
    preg_match('#id="execUnsubmittedSlaPanel".*?</table>#s', $b2, $m2);
    $p2 = txt($m2[0] ?? '');
    return [str_contains($p, 'have received candidate submissions') && str_contains($p2, "QA Org Role") && !str_contains($p2, 'No open assignments'), substr($p, -90) . ' || ' . substr($p2, -90)];
});

/* ------------------------------------------------------------ page scripts parse */
t('L-JS', 'Inline scripts on the changed pages parse (node --check)', function () use ($S, $JD_B) {
    $bad = 0; $i = 0;
    foreach ([[$S['am'], '/opportunities'], [$S['am'], '/close-remaining?job=' . $JD_B], [$S['am'], '/onboarding-feedback'], [$S['am'], '/dashboard'], [$S['opp'], '/opportunities']] as [$sid, $path]) {
        $b = get($sid, $path)['body'];
        preg_match_all('#<script(?![^>]*src=)[^>]*>(.*?)</script>#s', $b, $m);
        foreach ($m[1] as $js) {
            $f = sys_get_temp_dir() . '/hzljs_' . getmypid() . '_' . (++$i) . '.js'; file_put_contents($f, $js);
            exec('node --check ' . escapeshellarg($f) . ' 2>&1', $out, $rc);
            if ($rc !== 0) { $bad++; }
            @unlink($f);
        }
    }
    return [$bad === 0 && $i > 0, "$i scripts, $bad failed"];
});

/* ------------------------------------------------------------ cleanup */
$jds = implode(',', $JDS);
$gens = $GENS ? implode(',', $GENS) : '0';
$repIds = array_map('intval', $db->query("SELECT id FROM candidate_evaluation_reports WHERE assessment_generation_id IN ($gens)")->fetchAll(PDO::FETCH_COLUMN));
$reps = $repIds ? implode(',', $repIds) : '0';
$resIds = array_map('intval', $db->query("SELECT id FROM candidate_resumes WHERE source_material_id IN ($jds)")->fetchAll(PDO::FETCH_COLUMN));
$ress = $resIds ? implode(',', $resIds) : '0';
$db->exec("DELETE FROM recruiter_notifications WHERE id>$NOTIF0 AND (source_material_id IN ($jds) OR report_id IN ($reps) OR job_title LIKE " . $db->quote("$TAG%") . " OR candidate_name LIKE " . $db->quote("$TAG%") . ')');
$db->exec("DELETE FROM audit_log WHERE id>$AUDIT0 AND ((entity_type IN ('evaluation_report','report') AND entity_id IN ($reps)) OR (entity_type='candidate_resume' AND entity_id IN ($ress)) OR (entity_type='jd_upload' AND entity_id IN ($jds)))");
$db->exec("DELETE FROM onboarding_feedback WHERE evaluation_report_id IN ($reps)");
foreach (['candidate_interviews' => 'report_id'] as $tb => $col) { try { $db->exec("DELETE FROM $tb WHERE $col IN ($reps)"); } catch (Throwable $e) {} }
$db->exec("DELETE FROM assessment_invitations WHERE assessment_generation_id IN ($gens)");
$db->exec("DELETE FROM candidate_evaluation_reports WHERE id IN ($reps)");
$db->exec("DELETE FROM assessment_generations WHERE id IN ($gens)");
$db->exec("DELETE FROM job_match_results WHERE source_material_id IN ($jds)");
$db->exec("DELETE FROM candidate_resumes WHERE source_material_id IN ($jds)");
$db->exec("DELETE FROM jd_assignments WHERE source_material_id IN ($jds)");
$db->exec("DELETE FROM jd_uploads WHERE id IN ($jds)");
foreach ($SIDS as $sid) @unlink(SESS_DIR . '/sess_' . $sid);
$pass = count(array_filter($results));
$tot = count($results);
echo "\n$tot cases, $pass passed, " . ($tot - $pass) . " failed\n";
exit($pass === $tot ? 0 : 1);
