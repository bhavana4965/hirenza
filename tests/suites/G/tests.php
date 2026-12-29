<?php
// Group G (candidate experience) tests.  Usage: php tests.php <BASE_URL> <DB_NAME>
// Creates its own tagged fixtures (G-FX ..., gfx.<run>.<n>@example.test). Prints PASS|FAIL lines and exits 1 on any FAIL.
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_fixg', '/');
$DBN = $argv[2] ?? 'hz_fixg';
if (in_array(strtolower($DBN), ['talentassessmentdb'], true)) { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$db = new PDO("mysql:host=localhost;dbname=$DBN;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
const SESS_DIR = 'C:/xampp/tmp';
$RUN = substr(bin2hex(random_bytes(4)), 0, 6);
$errLog = 'C:/xampp/apache/logs/error.log';
$errStart = is_file($errLog) ? filesize($errLog) : 0;

/* ------------------------------------------------------------ helpers */
function ins(PDO $db, string $sql, array $p): int { $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(PDO $db, string $sql, array $p = []) { $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
/** Write a PHP session file directly (php serialize handler: key|serialize(value)). */
function writesess(string $sid, array $data): void {
    $s = '';
    foreach ($data as $k => $v) $s .= $k . '|' . serialize($v);
    file_put_contents(SESS_DIR . '/sess_' . $sid, $s);
}
function readsess(string $sid): string { return (string)@file_get_contents(SESS_DIR . '/sess_' . $sid); }
function mksess(PDO $db, int $uid, string $sid, array $extra = []): void {
    $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 'gfx-csrf-' . $sid, 'last_activity' => time()];
    if (array_key_exists('session_version', $u)) { $data['session_version'] = (int)$u['session_version']; $data['user']['session_version'] = (int)$u['session_version']; }
    writesess($sid, $data + $extra);
}
function http(string $method, string $path, array $post = [], ?string $sid = null, bool $follow = true): array {
    global $BASE;
    $ch = curl_init($BASE . $path);
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_TIMEOUT => 60, CURLOPT_ENCODING => ''];
    if ($sid) $opt[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = http_build_query($post); }
    curl_setopt_array($ch, $opt);
    $body = (string)curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return ['code' => (int)$info['http_code'], 'body' => $body, 'url' => (string)$info['url']];
}
/** Visible text of a page (no scripts/styles/tags). */
function vis(string $html): string {
    $h = preg_replace('~<(script|style|noscript)\b.*?</\1>~is', ' ', $html);
    $h = preg_replace('~<[^>]+>~', ' ', (string)$h);
    return preg_replace('~\s+~u', ' ', html_entity_decode((string)$h, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}
/** The table row (<tr>...</tr>) that contains $needle, as visible text. */
function rowtext(string $html, string $needle): string {
    if (preg_match_all('~<tr\b.*?</tr>~is', $html, $m)) foreach ($m[0] as $tr) if (stripos($tr, $needle) !== false) return vis($tr);
    return '';
}
$results = [];
function t(string $id, string $title, callable $fn): void {
    global $results;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage(); }
    $results[] = $ok;
    echo ($ok ? 'PASS' : 'FAIL') . " $id $title | $actual\n";
}

/* ------------------------------------------------------------ fixtures */
$jdSql = 'INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)';
$J1 = ins($db, $jdSql, [70, 'Pamten', 'gfx1.txt', "G-FX Java Developer $RUN", 'Dexcom', "GFX-$RUN-1", 'Java Spring', 'High', '30 Days', 'Full-Time', 1, 'Open']);
$J2 = ins($db, $jdSql, [70, 'Pamten', 'gfx2.txt', "G-FX SQL Analyst $RUN", 'Kforce', "GFX-$RUN-2", 'SQL', 'Medium', '30 Days', 'Full-Time', 1, 'Open']);
$J3 = ins($db, $jdSql, [70, 'Pamten', 'gfx3.txt', "G-FX Closed Role $RUN", 'Dexcom', "GFX-$RUN-3", 'Excel', 'Low', '30 Days', 'Full-Time', 1, 'Open']);
$J4 = ins($db, $jdSql, [70, 'Pamten', 'gfx4.txt', "G-FX Interview Role $RUN", 'Kforce', "GFX-$RUN-4", 'Python', 'Low', '30 Days', 'Full-Time', 1, 'Open']);
foreach ([$J1, $J2, $J3, $J4] as $j) ins($db, 'INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)', [$j, 1, 70]);
$pw = password_hash('Gfx-Unused-Pass-123!', PASSWORD_DEFAULT);
$uSql = "INSERT INTO users (email,hashed_password,full_name,organization_name,role,is_active,email_verified_at) VALUES (?,?,?,?,'candidate',1,?)";
$E1 = "gfx.$RUN.1@example.test";
$C1 = ins($db, $uSql, [$E1, $pw, 'G-FX Candidate User', '', date('Y-m-d H:i:s')]);
$C2 = ins($db, $uSql, ["gfx.$RUN.2@example.test", $pw, 'G-FX Self Registered', '', date('Y-m-d H:i:s')]);
$C3 = ins($db, $uSql, ["gfx.$RUN.3@example.test", $pw, 'G-FX Unverified', '', null]);
$resSql = 'INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status) VALUES (?,?,?,?,?,?,?,?)';
$R1 = ins($db, $resSql, [$J1, 1, 'G-FX Resume One', $E1, 'g1.pdf', 'Java', 'Resume Shortlisted', 'Invited']);
$R2 = ins($db, $resSql, [$J2, 1, 'G-FX Resume Two', $E1, 'g2.pdf', 'SQL', 'Resume Shortlisted', 'Invited']);
$R3 = ins($db, $resSql, [$J3, 1, 'G-FX Resume Three', $E1, 'g3.pdf', 'Excel', 'Rejected', 'Not Started']);
$R4 = ins($db, $resSql, [$J4, 1, 'G-FX Resume Four', $E1, 'g4.pdf', 'Python', 'Resume Shortlisted', 'Completed']);
foreach ([[$J1, $R1], [$J2, $R2], [$J3, $R3], [$J4, $R4]] as $m) ins($db, "INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,matched_skills,skill_gaps) VALUES (?,?,63.37,63.37,'[]','[]')", $m);
$qs = json_encode(['questions' => [
    ['question_type' => 'MCQ', 'question_text' => 'G-FX Q1?', 'options' => ['A1', 'B1', 'C1', 'D1'], 'correct_answer' => 'A1', 'points' => 10, 'competency' => 'Technical'],
    ['question_type' => 'MCQ', 'question_text' => 'G-FX Q2?', 'options' => ['A2', 'B2', 'C2', 'D2'], 'correct_answer' => 'B2', 'points' => 10, 'competency' => 'Technical'],
    ['question_type' => 'MCQ', 'question_text' => 'G-FX Q3?', 'options' => ['A3', 'B3', 'C3', 'D3'], 'correct_answer' => 'C3', 'points' => 10, 'competency' => 'Technical'],
]]);
$gSql = "INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,?,3,'Mid-Level','MCQ',?)";
$G1 = ins($db, $gSql, [$J1, 1, $qs]); $G2 = ins($db, $gSql, [$J2, 1, $qs]); $G4 = ins($db, $gSql, [$J4, 1, $qs]);
$REP4 = ins($db, "INSERT INTO candidate_evaluation_reports (assessment_generation_id,candidate_name,candidate_answers,evaluations,total_score,max_score,job_knowledge_match,is_selected,submitted_by_user_id,candidate_user_id) VALUES (?,?,'[]','[]',7.5,10,63.37,1,1,?)", [$G4, 'G-FX Candidate Four', $C1]);
$iSql = "INSERT INTO assessment_invitations (assessment_generation_id,candidate_resume_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id,candidate_user_id,evaluation_report_id) VALUES (?,?,?,?,?,?,0,'link_ready',20,1,?,?)";
$T1 = "gfx-$RUN-t1-" . bin2hex(random_bytes(8)); $T2 = "gfx-$RUN-t2-" . bin2hex(random_bytes(8)); $T4 = "gfx-$RUN-t4-" . bin2hex(random_bytes(8));
$INV1 = ins($db, $iSql, [$G1, $R1, 'G-FX InvName One', $E1, $T1, 'pending', $C1, null]);
$INV2 = ins($db, $iSql, [$G2, $R2, 'G-FX InvName Two', $E1, $T2, 'pending', $C1, null]);
$INV4 = ins($db, $iSql, [$G4, $R4, 'G-FX InvName Four', $E1, $T4, 'submitted', $C1, $REP4]);
$db->prepare('UPDATE assessment_invitations SET started_at=NOW() - INTERVAL 1 DAY, submitted_at=NOW() - INTERVAL 1 DAY + INTERVAL 10 MINUTE WHERE id=?')->execute([$INV4]);
$ivDate = date('Y-m-d', strtotime('+5 days'));
$db->prepare("INSERT INTO candidate_interviews (report_id,level,interview_date,interview_time,status,interview_mode,meeting_details,updated_by_user_id) VALUES (?,'L1',?,'10:30:00','Scheduled','Video call','G-FX secret meeting note',1)")->execute([$REP4, $ivDate]);
// Make sure the invitations are not expired if another group's expiry column exists.
try { $db->exec("UPDATE assessment_invitations SET expires_at=NOW() + INTERVAL 14 DAY WHERE invitation_token LIKE 'gfx-$RUN-%'"); } catch (Throwable $ignored) {}

$sidC1 = "gfxc1$RUN"; $sidC2 = "gfxc2$RUN"; $sidC3 = "gfxc3$RUN"; $sidRec = "gfxrec$RUN";
mksess($db, $C1, $sidC1); mksess($db, $C2, $sidC2); mksess($db, $C3, $sidC3);
mksess($db, 1, $sidRec, ['source_id' => $J1, 'source_role' => "G-FX Java Developer $RUN"]);
// Anonymous browsers (assessment link opened without signing in).
$sidA = "gfxanona$RUN"; writesess($sidA, ['csrf' => 'gfx-anon-a-' . $RUN]);
$sidB = "gfxanonb$RUN"; writesess($sidB, ['csrf' => 'gfx-anon-b-' . $RUN]);

/* ------------------------------------------------------------ CAND-06 */
t('CAND-06', 'Link opens an instructions page; the clock has not started', function () use ($T1, $INV1, $db, $sidA, $RUN) {
    $r = http('GET', '/candidate-assessment?token=' . urlencode($T1), [], $sidA);
    $v = vis($r['body']);
    $st = q($db, 'SELECT started_at FROM assessment_invitations WHERE id=?', [$INV1]);
    $ok = str_contains($v, 'Before you start') && str_contains($v, "G-FX Java Developer $RUN") && str_contains($v, '20 minutes') && preg_match('~Questions\s*3~', $v) && str_contains($v, 'Start assessment') && str_contains($v, 'submitted automatically') && $st === null && !str_contains($r['body'], 'id="timer_display"');
    return [$ok, 'intro=' . (str_contains($v, 'Before you start') ? 'yes' : 'no') . ', started_at=' . var_export($st, true)];
});
t('CAND-06', 'Start without a valid session token does not start the clock', function () use ($T1, $INV1, $db, $sidA) {
    $r = http('POST', '/candidate-assessment?token=' . urlencode($T1), ['_action' => 'start-assessment', '_csrf' => 'wrong'], $sidA);
    $st = q($db, 'SELECT started_at FROM assessment_invitations WHERE id=?', [$INV1]);
    return [$st === null && str_contains(vis($r['body']), 'could not be started'), 'started_at=' . var_export($st, true)];
});
t('CAND-06', 'Start sets started_at and opens the test with the timer', function () use ($T1, $INV1, $db, $sidA, $RUN) {
    $r = http('POST', '/candidate-assessment?token=' . urlencode($T1), ['_action' => 'start-assessment', '_csrf' => 'gfx-anon-a-' . $RUN], $sidA);
    $st = q($db, 'SELECT started_at FROM assessment_invitations WHERE id=?', [$INV1]);
    return [$st !== null && str_contains($r['body'], 'id="timer_display"') && !str_contains(vis($r['body']), 'Before you start'), 'started_at=' . var_export($st, true) . ', code=' . $r['code']];
});
t('CAND-06', 'Re-opening after Start goes straight to the test with remaining time', function () use ($T1, $INV1, $db, $sidA) {
    $db->prepare('UPDATE assessment_invitations SET started_at=NOW() - INTERVAL 5 MINUTE WHERE id=?')->execute([$INV1]);
    $before = q($db, 'SELECT started_at FROM assessment_invitations WHERE id=?', [$INV1]);
    $r = http('GET', '/candidate-assessment?token=' . urlencode($T1), [], $sidA);
    $after = q($db, 'SELECT started_at FROM assessment_invitations WHERE id=?', [$INV1]);
    $sec = preg_match('~let index=0,seconds=(\d+);~', $r['body'], $m) ? (int)$m[1] : -1;
    return [$before === $after && !str_contains(vis($r['body']), 'Before you start') && $sec > 800 && $sec <= 900, "remaining=$sec s, started_at unchanged=" . ($before === $after ? 'yes' : 'no')];
});

t('CAND-06', 'A signed-in candidate can press Start (candidate allowlist)', function () use ($db, $sidC1, $G1, $C1, $E1, $RUN) {
    $t = "gfx-$RUN-ts-" . bin2hex(random_bytes(6));
    $J6 = ins($db, 'INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text) VALUES (70,\'Pamten\',\'gfx6.txt\',?,\'Dexcom\',?,\'x\')', ["G-FX Started Role $RUN", "GFX-$RUN-6"]);
    $G6 = ins($db, "INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) SELECT ?,1,3,'Mid-Level','MCQ',questions FROM assessment_generations WHERE id=?", [$J6, $G1]);
    $id = ins($db, "INSERT INTO assessment_invitations (assessment_generation_id,candidate_name,candidate_email,invitation_token,status,email_sent,duration_minutes,invited_by_user_id,candidate_user_id) VALUES (?,?,?,?,'pending',0,20,1,?)", [$G6, 'G-FX Signed In', $E1, $t, $C1]);
    try { $db->exec("UPDATE assessment_invitations SET expires_at=NOW() + INTERVAL 14 DAY WHERE id=$id"); } catch (Throwable $ignored) {}
    $intro = vis(http('GET', '/candidate-assessment?token=' . urlencode($t), [], $sidC1)['body']);
    $r = http('POST', '/candidate-assessment?token=' . urlencode($t), ['_action' => 'start-assessment', '_csrf' => 'gfx-csrf-' . $sidC1], $sidC1);
    $st = q($db, 'SELECT started_at FROM assessment_invitations WHERE id=?', [$id]);
    return [str_contains($intro, 'Before you start') && $r['code'] === 200 && $st !== null && str_contains($r['body'], 'id="timer_display"'), 'code=' . $r['code'] . ', started_at=' . var_export($st, true)];
});

/* ------------------------------------------------------------ CAND-07 */
t('CAND-07', 'Submit opens a confirmation that counts unanswered questions', function () use ($T1, $sidA) {
    $b = http('GET', '/candidate-assessment?token=' . urlencode($T1), [], $sidA)['body'];
    $ok = str_contains($b, 'id="hzSubmitConfirm"') && str_contains($b, '__hzSubmitGate') && str_contains($b, 'unanswered question') && str_contains($b, 'window.__hzSubmitGate(ev,answers,questions,seconds)');
    return [$ok, $ok ? 'confirm dialog + gate present' : 'missing'];
});
t('CAND-07', 'Time-out auto-submit shows "Time is up", not the normal completion', function () use ($T2, $INV2, $db, $sidB) {
    $db->prepare('UPDATE assessment_invitations SET started_at=NOW() - INTERVAL 20 MINUTE - INTERVAL 5 SECOND WHERE id=?')->execute([$INV2]);
    $r = http('POST', '/candidate-assessment?token=' . urlencode($T2), ['_action' => 'submit-assessment', 'token' => $T2, 'answer_0' => 'A1', 'answer_1' => '', 'answer_2' => '', 'auto_submit' => '1'], $sidB);
    $v = vis($r['body']);
    $st = q($db, 'SELECT status FROM assessment_invitations WHERE id=?', [$INV2]);
    return [$st === 'submitted' && str_contains($v, 'Time is up. Your answers were submitted automatically.') && !str_contains($v, 'Assessment completed'), "status=$st, timeup=" . (str_contains($v, 'Time is up') ? 'yes' : 'no')];
});
t('CAND-07', 'Normal submit still works and shows the completion message', function () use ($T1, $INV1, $db, $sidA) {
    $r = http('POST', '/candidate-assessment?token=' . urlencode($T1), ['_action' => 'submit-assessment', 'token' => $T1, 'answer_0' => 'A1', 'answer_1' => 'B2', 'answer_2' => 'C3'], $sidA);
    $v = vis($r['body']);
    $rep = (int)q($db, 'SELECT evaluation_report_id FROM assessment_invitations WHERE id=?', [$INV1]);
    return [$rep > 0 && str_contains($v, 'Assessment completed') && !str_contains($v, 'Time is up') && str_contains($v, 'Overall score'), "report=$rep"];
});

/* ------------------------------------------------------------ candidate pages */
$pages = [];
foreach (['candidate-dashboard', 'candidate-assessments', 'candidate-reports'] as $p) $pages[$p] = http('GET', '/' . $p, [], $sidC1)['body'];
$pages['public-report'] = http('GET', '/public-report?token=' . urlencode($T4), [], $sidC1)['body'];

t('CAND-08', 'No resume match / "Job knowledge" on candidate pages', function () use ($pages) {
    $bad = [];
    foreach ($pages as $p => $b) { $v = vis($b); foreach (['Job knowledge', 'Job match', '63.37', '63.4'] as $n) if (stripos($v, $n) !== false) $bad[] = "$p:$n"; }
    $scoreOk = str_contains(vis($pages['public-report']), '75%');
    return [!$bad && $scoreOk, $bad ? implode(', ', $bad) : 'assessment score 75% shown, no match score'];
});
t('CAND-09', 'My Assessments lists job titles and dates, not the candidate name', function () use ($pages, $RUN) {
    $b = $pages['candidate-assessments']; $v = vis($b);
    $row = rowtext($b, "G-FX SQL Analyst $RUN");
    $ok = str_contains($v, "G-FX Java Developer $RUN") && $row !== '' && !str_contains($v, 'G-FX InvName') && preg_match('~\d{2} [A-Z][a-z]{2} \d{4}~', $row) && str_contains($row, 'Submitted') && str_contains($row, '20 min');
    return [$ok, 'row: ' . trim($row)];
});
t('CAND-09', 'My Evaluation Reports show the job, not a candidate column', function () use ($pages, $RUN) {
    $v = vis($pages['candidate-reports']);
    return [str_contains($v, "G-FX Interview Role $RUN") && !str_contains($v, 'G-FX Candidate Four') && !preg_match('~\bCandidate\b\s+Overall~', $v), 'jobs listed'];
});
t('CAND-10', 'Candidate pages show no internal labels', function () use ($pages) {
    $bad = [];
    foreach ($pages as $p => $b) if (preg_match_all('~\b(Unselected|Selected|Strong Match|Potential Match|Needs Review|Disqualified|Rejected|Recommendation)\b~', vis($b), $m)) $bad[] = $p . ':' . implode('/', array_unique($m[1]));
    return [!$bad, $bad ? implode(', ', $bad) : 'none found'];
});
t('CAND-11', 'Dashboard "My applications" shows stage and next interview per job', function () use ($pages, $RUN, $ivDate) {
    $b = $pages['candidate-dashboard'];
    $r4 = rowtext($b, "G-FX Interview Role $RUN"); $r3 = rowtext($b, "G-FX Closed Role $RUN"); $r1 = rowtext($b, "G-FX Java Developer $RUN");
    $ivTxt = date('d M Y', strtotime($ivDate));
    $ok = str_contains(vis($b), 'My applications') && str_contains($r4, 'Interview scheduled') && str_contains($r4, $ivTxt) && str_contains($r4, '10:30 AM') && str_contains($r4, 'Video call')
        && str_contains($r3, 'Not progressing') && str_contains($r1, 'Assessment submitted');
    return [$ok, "L4=[" . trim($r4) . "] L3=[" . trim($r3) . "] L1=[" . trim($r1) . "]"];
});
t('CAND-11', 'No notes, recruiter names or meeting notes on the dashboard', function () use ($pages, $db) {
    $v = vis($pages['candidate-dashboard']);
    $rec = trim((string)q($db, 'SELECT full_name FROM users WHERE id=1'));
    $bad = array_filter(['G-FX secret meeting note', $rec !== '' ? $rec : '§none§', 'Kforce', 'Dexcom'], fn($n) => str_contains($v, $n));
    return [!$bad, $bad ? 'found: ' . implode(', ', $bad) : 'clean'];
});
t('CAND-11', 'Open invitation offers Start from the dashboard', function () use ($db, $sidC1, $RUN) {
    $J5 = ins($db, 'INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text) VALUES (70,\'Pamten\',\'gfx5.txt\',?,\'Dexcom\',?,\'x\')', ["G-FX Pending Role $RUN", "GFX-$RUN-5"]);
    $G5 = ins($db, "INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,1,1,'Mid-Level','MCQ','{\"questions\":[]}')", [$J5]);
    $t5 = "gfx-$RUN-t5-" . bin2hex(random_bytes(6));
    ins($db, "INSERT INTO assessment_invitations (assessment_generation_id,candidate_name,candidate_email,invitation_token,status,email_sent,duration_minutes,invited_by_user_id,candidate_user_id) VALUES (?,?,?,?,'pending',0,15,1,?)", [$G5, 'x', "gfx.$RUN.1@example.test", $t5, (int)q($db, 'SELECT id FROM users WHERE email=?', ["gfx.$RUN.1@example.test"])]);
    try { $db->exec("UPDATE assessment_invitations SET expires_at=NOW() + INTERVAL 14 DAY WHERE invitation_token='$t5'"); } catch (Throwable $ignored) {}
    $b = http('GET', '/candidate-dashboard', [], $sidC1)['body'];
    $row = rowtext($b, "G-FX Pending Role $RUN");
    return [(str_contains($row, 'Assessment pending') || str_contains($row, 'Not started')) && str_contains($row, 'Start assessment') && str_contains($b, urlencode($t5)), trim($row)];
});
t('CAND-12', 'Sign in links to Register and Register links back', function () {
    $l = http('GET', '/login')['body']; $r = http('GET', '/register')['body'];
    $ok = str_contains(vis($l), 'New candidate? Create an account') && preg_match('~href="[^"]*register"~', $l) && str_contains(vis($r), 'Already have an account? Sign in');
    return [(bool)$ok, $ok ? 'links present' : 'missing'];
});
t('CAND-12', 'Self-registered candidate with nothing linked sees a welcome state', function () use ($sidC2, $sidC3) {
    $v2 = vis(http('GET', '/candidate-dashboard', [], $sidC2)['body']);
    $v3 = vis(http('GET', '/candidate-dashboard', [], $sidC3)['body']);
    $vA = vis(http('GET', '/candidate-assessments', [], $sidC2)['body']);
    $ok = str_contains($v2, 'Welcome to Hirenza') && str_contains($v2, 'what happens next') && !str_contains($v2, 'Overall Score')
        && str_contains($v3, 'Welcome to Hirenza') && str_contains($v3, 'Verify your email address') && str_contains($vA, 'No assessments yet');
    return [$ok, 'verified=' . (str_contains($v2, 'Welcome') ? 'welcome' : 'none') . ', unverified=' . (str_contains($v3, 'Verify your email') ? 'welcome+verify' : 'none')];
});
t('CAND-14', 'Candidate tables stack as cards on small screens', function () use ($pages) {
    $ok = true; $why = [];
    foreach (['candidate-dashboard', 'candidate-assessments', 'candidate-reports'] as $p) {
        $b = $pages[$p];
        $has = str_contains($b, 'class="hz-cand-cards"') && str_contains($b, '@media (max-width:640px)') && str_contains($b, 'data-label=') && str_contains($b, 'hz-cc-action');
        if (!$has) { $ok = false; $why[] = $p; }
    }
    return [$ok, $ok ? 'cards CSS + data-labels on 3 pages' : 'missing on ' . implode(',', $why)];
});

/* ------------------------------------------------------------ REC-14 / REC-15 */
t('REC-14', 'Assessment page names the job and filters the status table to it', function () use ($sidRec, $RUN) {
    $b = http('GET', '/assessment', [], $sidRec)['body']; $v = vis($b);
    $ctx = preg_match('~<div class="panel" id="assessJobContext".*?</div></div>~s', $b, $m) ? vis($m[0]) : '';
    $ok = str_contains($ctx, "G-FX Java Developer $RUN") && str_contains($ctx, 'Dexcom') && str_contains($ctx, "GFX-$RUN-1")
        && str_contains($v, 'G-FX InvName One') && !str_contains($v, 'G-FX InvName Two') && str_contains(rowtext($b, 'G-FX InvName One'), "GFX-$RUN-1");
    return [$ok, 'context=[' . trim($ctx) . ']'];
});
t('REC-14', 'All jobs view lists other jobs with a Job column', function () use ($sidRec, $RUN) {
    $b = http('GET', '/assessment?inv_job=0', [], $sidRec)['body'];
    $r2 = rowtext($b, 'G-FX InvName Two');
    return [str_contains($r2, "G-FX SQL Analyst $RUN") && str_contains($b, '<th>Job</th>') && str_contains(vis($b), 'G-FX InvName One'), 'row2=[' . trim($r2) . ']'];
});
t('REC-15', 'Full report header shows candidate, job, client, ref and total score', function () use ($sidRec, $REP4, $RUN) {
    $b = http('GET', '/report?id=' . $REP4, [], $sidRec)['body'];
    $h = preg_match('~<div class="hz-rep-head".*?</div></div></div>~s', $b, $m) ? vis($m[0]) : '';
    $ok = str_contains($h, 'G-FX Candidate Four') && str_contains($h, "G-FX Interview Role $RUN") && str_contains($h, 'Kforce') && str_contains($h, "GFX-$RUN-4") && str_contains($h, '7.5 / 10') && str_contains($h, '75%') && str_contains(vis($b), 'Question Breakdown');
    return [$ok, 'header=[' . trim($h) . ']'];
});
t('REC-15', 'Candidate view of a report is unchanged (completion summary only)', function () use ($sidC1, $REP4) {
    $v = vis(http('GET', '/report?id=' . $REP4, [], $sidC1)['body']);
    return [str_contains($v, 'Overall score') && !str_contains($v, 'Question Breakdown') && !str_contains($v, 'Total score'), 'summary only'];
});

/* ------------------------------------------------------------ no new PHP warnings */
t('LOG', 'No PHP warnings/notices from the app during the run', function () use ($errLog, $errStart) {
    clearstatcache();
    $new = is_file($errLog) ? (string)file_get_contents($errLog, false, null, $errStart) : '';
    $hits = array_filter(explode("\n", $new), fn($l) => preg_match('~PHP (Warning|Notice|Deprecated|Fatal|Parse)~', $l) && stripos($l, 'talentAssessmentAI_fix') !== false);
    return [!$hits, $hits ? substr(implode(' || ', $hits), 0, 400) : 'clean'];
});

foreach ([$sidC1, $sidC2, $sidC3, $sidRec, $sidA, $sidB] as $s) @unlink(SESS_DIR . '/sess_' . $s);
$n = count($results); $p = count(array_filter($results));
echo "$n cases, $p passed, " . ($n - $p) . " failed\n";
exit($n === $p ? 0 : 1);
