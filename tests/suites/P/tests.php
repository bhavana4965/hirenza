<?php
// fix3 tests: invite double-submit guard, Admin alerts for failed invitation emails, REC-14 header actions.
// Usage: php tests.php <BASE_URL> <DB_NAME>. Creates HZ3-<run> fixtures, removes them, exits 1 on any FAIL.
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_fix3', '/');
$DBN = $argv[2] ?? 'hz_fix3';
if (strtolower($DBN) === 'talentassessmentdb') { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$db = new PDO('mysql:host=localhost;dbname=' . $DBN . ';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$RUN = substr(bin2hex(random_bytes(3)), 0, 6);
$TAG = 'HZ3-' . $RUN;
const SESS_DIR = 'C:/xampp/tmp';
const ADMIN = 657;
const REC = 1;

function ins(PDO $db, string $sql, array $p): int { $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(PDO $db, string $sql, array $p = []) { $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
$SIDS = [];
function mksess(PDO $db, int $uid, string $sid, array $extra = []): void {
    global $SIDS;
    $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 'hz3-csrf-' . $sid, 'last_activity' => time()];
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
function post(string $sid, array $data, string $path = '/assessment'): array { return http('POST', $path, $data + ['_csrf' => 'hz3-csrf-' . $sid], $sid); }
function get(string $sid, string $path): array { return http('GET', $path, [], $sid); }
function flash(string $body): string { if (preg_match('#role="status">.*?<span>(.*?)</span></div>#s', $body, $m) || preg_match('#<p class="(?:success|error|info)">(.*?)</p>#s', $body, $m)) return trim(html_entity_decode(strip_tags($m[1]))); return '(no flash)'; }
$results = [];
function t(string $id, string $title, callable $fn): void {
    global $results;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage() . ' @' . $e->getLine(); }
    $results[] = $ok;
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ' ' . $title . ' | ' . str_replace("\n", ' ', substr((string)$actual, 0, 300)) . "\n";
}
function admin_alerts(PDO $db): array {
    $st = $db->prepare("SELECT id,title,message,candidate_name,job_title,source_material_id FROM recruiter_notifications WHERE user_id=? AND type='email_failed' AND id>? ORDER BY id");
    $st->execute([ADMIN, $GLOBALS['NOTIF0']]);
    return $st->fetchAll();
}

/* ------------------------------------------------------------ fixtures */
$jdSql = 'INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)';
$JOB = "$TAG Java Developer"; $REF = "$TAG-A";
$JD = ins($db, $jdSql, [70, 'Pamten', 'hz3.txt', $JOB, 'PamTen', $REF, 'Java, Spring Boot, SQL', 'High', '30 Days', 'Full-Time', 2, 'Open']);
$JD2 = ins($db, $jdSql, [70, 'Pamten', 'hz3b.txt', "$TAG Empty Job", 'PamTen', "$TAG-B", 'Go', 'High', '30 Days', 'Full-Time', 1, 'Open']);
ins($db, 'INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)', [$JD, REC, 70]);
ins($db, 'INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)', [$JD2, REC, 70]);
$resSql = 'INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status,is_deleted_from_match,is_bulk_upload) VALUES (?,?,?,?,?,?,?,?,0,0)';
$R1 = ins($db, $resSql, [$JD, REC, "$TAG Cand One", "hz3.1.$RUN@example.test", 'r1.pdf', 'Java Spring SQL', 'Shortlisted', 'Not Started']);
$R2 = ins($db, $resSql, [$JD, REC, "$TAG Cand Two", "hz3.2.$RUN@example.test", 'r2.pdf', 'Java Spring', 'Shortlisted', 'Not Started']);
$mSql = "INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,linkedin_penalty,score_breakdown,matched_skills,skill_gaps) VALUES (?,?,?,?,0,'{}','[]','[]')";
ins($db, $mSql, [$JD, $R1, 80, 80]); ins($db, $mSql, [$JD, $R2, 70, 70]);
$qs = json_encode(['title' => $JOB, 'duration_minutes' => 25, 'marks_per_question' => 1, 'questions' => [
    ['question_text' => 'What is a JVM?', 'question_type' => 'Short_Answer', 'competency' => 'Technical Knowledge', 'points' => 1, 'rubric' => 'Virtual machine'],
    ['question_text' => 'Spring Boot starter?', 'question_type' => 'MCQ', 'competency' => 'Technical Knowledge', 'points' => 1, 'options' => ['a', 'b', 'c', 'd'], 'correct_answer' => 'a'],
    ['question_text' => 'SQL JOIN?', 'question_type' => 'MCQ', 'competency' => 'Technical Knowledge', 'points' => 1, 'options' => ['a', 'b', 'c', 'd'], 'correct_answer' => 'b'],
]]);
$genSql = "INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,?,3,'Mid-Level','Mixed',?)";
$G = ins($db, $genSql, [$JD, REC, $qs]);      // saved assessment
$GD = ins($db, $genSql, [$JD, REC, $qs]);     // generated, not saved (draft)
$G2 = ins($db, $genSql, [$JD2, REC, $qs]);    // saved, job without candidates
$NOTIF0 = (int)q($db, 'SELECT COALESCE(MAX(id),0) FROM recruiter_notifications');
$S = [];
foreach (['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'] as $k) $S[$k] = 'hz3' . $RUN . $k . bin2hex(random_bytes(6));
$saved = ['source_id' => $JD, 'assessment_id' => $G, 'assessment_ready_id' => $G, 'source_role' => $JOB];
mksess($db, REC, $S['a'], $saved);
$invCount = static fn(string $email): int => (int)q($db, 'SELECT COUNT(*) FROM assessment_invitations WHERE assessment_generation_id=? AND LOWER(candidate_email)=?', [$G, $email]);

/* ------------------------------------------------------------ invite double-submit */
$EA = "hz3.a.$RUN@example.test"; $EB = "hz3.b.$RUN@example.test"; $EC = "hz3.c.$RUN@example.test";
t('INV-1', 'first invite creates one invitation', function () use ($S, $EA, $invCount) {
    $r = post($S['a'], ['_action' => 'invite', 'candidate_emails' => $EA, 'candidate_name' => 'Cand A']);
    return [$invCount($EA) === 1, 'rows=' . $invCount($EA) . ' flash=' . flash($r['body'])];
});
t('INV-2', 'repeating the same invite creates nothing and says already invited', function () use ($S, $EA, $invCount) {
    $r = post($S['a'], ['_action' => 'invite', 'candidate_emails' => $EA, 'candidate_name' => 'Cand A']);
    $f = flash($r['body']);
    return [$invCount($EA) === 1 && stripos($f, 'already invited') !== false && stripos($f, 'Resend') !== false, 'rows=' . $invCount($EA) . ' flash=' . $f];
});
t('INV-3', 'mixed request: new address created, repeated one reported', function () use ($S, $EA, $EB, $invCount) {
    $r = post($S['a'], ['_action' => 'invite', 'candidate_emails' => "$EB, $EA"]);
    $f = flash($r['body']);
    return [$invCount($EA) === 1 && $invCount($EB) === 1 && stripos($f, '1 invitation link(s) created') !== false && stripos($f, 'Already invited, not sent again') !== false, "a={$invCount($EA)} b={$invCount($EB)} flash=$f"];
});
t('INV-4', 'three parallel identical requests create exactly one invitation', function () use ($S, $EC, $invCount) {
    $mh = curl_multi_init(); $hs = [];
    for ($i = 0; $i < 3; $i++) {
        $h = curl_init(); curl_setopt_array($h, opts('POST', '/assessment', ['_action' => 'invite', 'candidate_emails' => $EC, '_csrf' => 'hz3-csrf-' . $S['a']], $S['a']));
        curl_multi_add_handle($mh, $h); $hs[] = $h;
    }
    do { curl_multi_exec($mh, $run); curl_multi_select($mh, 1); } while ($run > 0);
    $codes = array_map(static fn($h) => curl_getinfo($h, CURLINFO_HTTP_CODE), $hs);
    foreach ($hs as $h) { curl_multi_remove_handle($mh, $h); curl_close($h); }
    curl_multi_close($mh);
    return [$invCount($EC) === 1, 'rows=' . $invCount($EC) . ' codes=' . implode(',', $codes)];
});
t('INV-5', 'an expired invitation is not reused: a new link is created', function () use ($db, $S, $EA, $G, $invCount) {
    $db->prepare('UPDATE assessment_invitations SET expires_at=NOW() - INTERVAL 1 DAY, started_at=NULL WHERE assessment_generation_id=? AND LOWER(candidate_email)=?')->execute([$G, $EA]);
    post($S['a'], ['_action' => 'invite', 'candidate_emails' => $EA]);
    return [$invCount($EA) === 2, 'rows=' . $invCount($EA)];
});
t('INV-6', 'a submitted invitation is not reused', function () use ($db, $S, $EB, $G, $invCount) {
    $db->prepare("UPDATE assessment_invitations SET status='submitted' WHERE assessment_generation_id=? AND LOWER(candidate_email)=?")->execute([$G, $EB]);
    post($S['a'], ['_action' => 'invite', 'candidate_emails' => $EB]);
    return [$invCount($EB) === 2, 'rows=' . $invCount($EB)];
});

/* ------------------------------------------------------------ ADM-05: Admin alerts for failed invitation emails */
// No SMTP in the QA copy, so every invitation email fails.
t('ADM5-1', 'one Admin alert per invite request, naming the candidates and the job, no addresses', function () use ($db, $S, $RUN, $JOB, $JD) {
    $before = count(admin_alerts($db));
    post($S['a'], ['_action' => 'invite', 'candidate_emails' => "hz3.d.$RUN@example.test, hz3.e.$RUN@example.test"]);
    $al = admin_alerts($db); $new = array_slice($al, $before);
    $m = $new[0]['message'] ?? '';
    $ok = count($new) === 1 && str_contains($new[0]['title'], '2 invitation emails not delivered') && str_contains($m, $JOB) && !str_contains($m, '@') && (int)$new[0]['source_material_id'] === $JD;
    return [$ok, count($new) . ' alert(s): ' . ($new[0]['title'] ?? '') . ' / ' . $m];
});
t('ADM5-2', 'a repeated invite (nothing sent) gives no Admin alert', function () use ($db, $S, $EC) {
    $before = count(admin_alerts($db));
    post($S['a'], ['_action' => 'invite', 'candidate_emails' => $EC]);
    return [count(admin_alerts($db)) === $before, 'new=' . (count(admin_alerts($db)) - $before)];
});
t('ADM5-3', 'Send assessment links: one Admin alert listing both candidates', function () use ($db, $S, $R1, $R2, $TAG) {
    $before = count(admin_alerts($db));
    $r = post($S['a'], ['_action' => 'create-resume-links', 'selected_resume_ids' => [$R1, $R2]]);
    $new = array_slice(admin_alerts($db), $before);
    $m = $new[0]['message'] ?? '';
    $ok = count($new) === 1 && str_contains($m, "$TAG Cand One") && str_contains($m, "$TAG Cand Two") && !str_contains($m, '@');
    return [$ok, count($new) . ' alert(s): ' . $m . ' | flash=' . flash($r['body'])];
});
t('ADM5-4', 'Resend that fails: one Admin alert for that candidate', function () use ($db, $S, $G, $R1, $TAG) {
    $inv = (int)q($db, 'SELECT id FROM assessment_invitations WHERE assessment_generation_id=? AND candidate_resume_id=? ORDER BY id DESC LIMIT 1', [$G, $R1]);
    $before = count(admin_alerts($db));
    post($S['a'], ['_action' => 'resend-invitation', 'invitation_id' => $inv]);
    $new = array_slice(admin_alerts($db), $before);
    return [count($new) === 1 && str_contains($new[0]['title'], "Invitation email not delivered: $TAG Cand One") && $new[0]['candidate_name'] === "$TAG Cand One", count($new) . ' alert(s): ' . ($new[0]['title'] ?? '')];
});
t('ADM5-5', 'Admin sees the alert on the Notifications page with the job', function () use ($db, $S, $REF) {
    mksess($db, ADMIN, $S['h']);
    $r = get($S['h'], '/notifications');
    return [$r['code'] === 200 && stripos($r['body'], 'invitation email') !== false && str_contains($r['body'], $REF), 'code=' . $r['code']];
});
t('ADM5-6', 'the person who sent is not alerted (Admin sending)', function () use ($db, $S, $G, $JD, $JOB, $RUN) {
    mksess($db, ADMIN, $S['g'], ['source_id' => $JD, 'assessment_id' => $G, 'assessment_ready_id' => $G, 'source_role' => $JOB]);
    $before = count(admin_alerts($db));
    post($S['g'], ['_action' => 'invite', 'candidate_emails' => "hz3.f.$RUN@example.test"]);
    return [count(admin_alerts($db)) === $before, 'new for this admin=' . (count(admin_alerts($db)) - $before)];
});

/* ------------------------------------------------------------ REC-14: header actions */
function hdr(string $body): string { return preg_match('#<div class="panel" id="assessJobContext".*?</div></div></div>#s', $body, $m) ? $m[0] : ''; }
t('REC14-1', 'saved assessment, links not sent: header shows state, Edit and a visible Send button tied to the form', function () use ($db, $S, $G) {
    $db->prepare('DELETE FROM assessment_invitations WHERE assessment_generation_id=?')->execute([$G]);
    $h = hdr(get($S['a'], '/assessment')['body']);
    $ok = str_contains($h, '3 questions, 25 minutes (ready to send)') && str_contains($h, 'id="assessHdrOpenBtn"') && str_contains($h, '>Edit assessment<')
        && preg_match('#<button type="submit" form="selectiveResumeLinksForm" id="assessHdrSendBtn"[^>]*style="">Send assessment links#', $h);
    return [(bool)$ok, strip_tags($h)];
});
t('REC14-2', 'generated but not saved: header says so, Review & save button, Send hidden, questions kept for the modal', function () use ($db, $S, $GD, $JD, $JOB) {
    mksess($db, REC, $S['b'], ['source_id' => $JD, 'assessment_id' => $GD, 'assessment_ready_id' => 0, 'source_role' => $JOB]);
    $b = get($S['b'], '/assessment')['body']; $h = hdr($b);
    $ok = str_contains($h, '3 questions generated, not saved yet') && str_contains($h, 'Review &amp; save assessment')
        && preg_match('#id="assessHdrSendBtn"[^>]*style="display:none"#', $h)
        && preg_match('#id="openAssessmentStepperBtn"[^>]*>Review &amp; save assessment<#', $b)
        && preg_match('#var currentStepperQuestions=\[\{#', $b) && str_contains($b, 'var assessmentSavedReady=false');
    return [(bool)$ok, strip_tags($h)];
});
t('REC14-3', 'no assessment yet: Create assessment in the header, Send hidden', function () use ($db, $S, $JD, $JOB) {
    mksess($db, REC, $S['c'], ['source_id' => $JD, 'assessment_id' => 0, 'source_role' => $JOB]);
    $h = hdr(get($S['c'], '/assessment')['body']);
    return [str_contains($h, 'not created yet') && str_contains($h, '>Create assessment<') && (bool)preg_match('#id="assessHdrSendBtn"[^>]*style="display:none"#', $h), strip_tags($h)];
});
t('REC14-4', 'job with no shortlisted candidates: header still offers Edit, says nobody to send to', function () use ($db, $S, $G2, $JD2, $TAG) {
    mksess($db, REC, $S['d'], ['source_id' => $JD2, 'assessment_id' => $G2, 'assessment_ready_id' => $G2, 'source_role' => "$TAG Empty Job"]);
    $h = hdr(get($S['d'], '/assessment')['body']);
    return [str_contains($h, '>Edit assessment<') && str_contains($h, 'No shortlisted candidates to send links to yet') && !str_contains($h, 'assessHdrSendBtn'), strip_tags($h)];
});
t('REC14-5', 'links already sent: no Edit button, Send still offered, state says links sent', function () use ($db, $S, $G, $R1) {
    ins($db, "INSERT INTO assessment_invitations (assessment_generation_id,candidate_resume_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id) VALUES (?,?,?,?,?,'pending',0,'link_ready',25,1)", [$G, $R1, 'x', 'hz3.x@example.test', bin2hex(random_bytes(8))]);
    $h = hdr(get($S['a'], '/assessment')['body']);
    return [str_contains($h, '(links sent)') && !str_contains($h, 'assessHdrOpenBtn') && str_contains($h, 'assessHdrSendBtn'), strip_tags($h)];
});
t('REC14-6', 'page script has the send-once guard and the header sync', function () use ($S) {
    $b = get($S['a'], '/assessment')['body'];
    return [str_contains($b, 'data-sending') && str_contains($b, 'function assessSyncHeader') && str_contains($b, 'closeAssessmentStepperModal(){var m=document.getElementById("assessmentStepperModal");if(m)m.classList.remove("open");assessSyncHeader();}'), 'checked'];
});
t('REC14-7', 'page scripts parse (node --check)', function () use ($S) {
    $b = get($S['a'], '/assessment')['body'];
    preg_match_all('#<script(?![^>]*src=)[^>]*>(.*?)</script>#s', $b, $m);
    $bad = 0; $i = 0;
    foreach ($m[1] as $js) {
        $f = sys_get_temp_dir() . '/hz3js_' . (++$i) . '.js'; file_put_contents($f, $js);
        exec('node --check ' . escapeshellarg($f) . ' 2>&1', $out, $rc);
        if ($rc !== 0) { $bad++; echo implode("\n", array_slice($out, 0, 5)), "\n"; }
        @unlink($f);
    }
    return [$bad === 0 && $i > 0, "$i scripts, $bad failed"];
});

/* ------------------------------------------------------------ cleanup */
$gens = implode(',', [$G, $GD, $G2]);
$db->exec("DELETE FROM recruiter_notifications WHERE id>$NOTIF0");
$db->exec("DELETE FROM assessment_invitations WHERE assessment_generation_id IN ($gens)");
$db->exec("DELETE FROM assessment_generations WHERE id IN ($gens)");
$db->exec("DELETE FROM job_match_results WHERE source_material_id IN ($JD,$JD2)");
$db->exec("DELETE FROM candidate_resumes WHERE source_material_id IN ($JD,$JD2)");
$db->exec("DELETE FROM jd_assignments WHERE source_material_id IN ($JD,$JD2)");
$db->exec("DELETE FROM jd_uploads WHERE id IN ($JD,$JD2)");
foreach ($SIDS as $sid) @unlink(SESS_DIR . '/sess_' . $sid);
$pass = count(array_filter($results));
echo "\n$pass / " . count($results) . " passed\n";
exit($pass === count($results) ? 0 : 1);
