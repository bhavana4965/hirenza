<?php
// Group A regression tests (AM-02, AM-03, HR-01, REC-02).
// Usage: php tests.php <BASE_URL> <DB_NAME>   e.g. php tests.php http://localhost/talentAssessmentAI_fixa hz_fixa
// Creates its own FX-A tagged fixtures (unique per run); prints PASS|FAIL lines; exit 1 on any FAIL.
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? '', '/');
$DBN = $argv[2] ?? '';
if ($BASE === '' || $DBN === '' || strcasecmp($DBN, 'talentAssessmentDB') === 0) { fwrite(STDERR, "usage: php tests.php <BASE_URL> <DB_NAME> (never the live DB)\n"); exit(2); }
$db = new PDO('mysql:host=localhost;dbname=' . $DBN . ';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
session_save_path('C:/xampp/tmp');
$RUN = substr(bin2hex(random_bytes(3)), 0, 6);

/* ---------------- fixtures ---------------- */
function ins(PDO $db, string $sql, array $p): int { $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(PDO $db, string $sql, array $p = []) { $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
$jdSql = 'INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)';
$JDP = ins($db, $jdSql, [70, 'Pamten', 'fxa1.txt', "FX-A Pamten Role $RUN", 'Dexcom', "FXA-P-$RUN", "Java, Spring Boot, SQL", 'High', '30 Days', 'Full-Time', 2, 'Open']);
$JDH = ins($db, $jdSql, [698, 'Hirenza QA', 'fxa2.txt', "FX-A HQA Role $RUN", 'Kforce', "FXA-H-$RUN", "SQL, Python, Power BI", 'Low', '60 Days', 'Contract', 1, 'Open']);
$asg = 'INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)';
ins($db, $asg, [$JDP, 1, 70]); ins($db, $asg, [$JDH, 699, 698]);
$resSql = 'INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status) VALUES (?,?,?,?,?,?,?,?)';
$CP = "FX-A Pamten Cand $RUN"; $CH = "FX-A HQA Cand $RUN"; $CH2 = "FX-A HQA Sel $RUN";
$RP = ins($db, $resSql, [$JDP, 1, $CP, "fxa.1.$RUN@example.test", 'p.pdf', 'Java', 'Pending', 'Invited']);
$RH = ins($db, $resSql, [$JDH, 699, $CH, "fxa.2.$RUN@example.test", 'h.pdf', 'SQL', 'Pending', 'Invited']);
$RH2 = ins($db, $resSql, [$JDH, 699, $CH2, "fxa.3.$RUN@example.test", 'h2.pdf', 'SQL', 'Resume Shortlisted', 'Invited']);
$gSql = "INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,?,5,'Medium','Mixed','[]')";
$GP = ins($db, $gSql, [$JDP, 1]); $GH = ins($db, $gSql, [$JDH, 699]);
$rSql = "INSERT INTO candidate_evaluation_reports (assessment_generation_id,candidate_name,candidate_answers,evaluations,total_score,max_score,job_knowledge_match,is_selected,submitted_by_user_id) VALUES (?,?,'[]','[]',8,10,80,?,?)";
$REPP = ins($db, $rSql, [$GP, $CP, 0, 1]);
$REPH = ins($db, $rSql, [$GH, $CH, 0, 699]);
$REPH2 = ins($db, $rSql, [$GH, $CH2, 1, 699]);
$iSql = "INSERT INTO assessment_invitations (assessment_generation_id,candidate_resume_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id,evaluation_report_id) VALUES (?,?,?,?,?,'submitted',0,'link_ready',30,?,?)";
ins($db, $iSql, [$GP, $RP, $CP, "fxa.1.$RUN@example.test", "fxa-tok-p-$RUN", 1, $REPP]);
ins($db, $iSql, [$GH, $RH, $CH, "fxa.2.$RUN@example.test", "fxa-tok-h-$RUN", 699, $REPH]);
ins($db, $iSql, [$GH, $RH2, $CH2, "fxa.3.$RUN@example.test", "fxa-tok-h2-$RUN", 699, $REPH2]);
$db->prepare('UPDATE candidate_evaluation_reports SET selected_by_user_id=699, selected_at=NOW() WHERE id=?')->execute([$REPH2]);

/* ---------------- sessions + http ---------------- */
function mksess(PDO $db, int $uid, string $sid): void {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    session_id($sid); session_start();
    $u = $db->query('SELECT id,email,full_name,role,organization_name,profile_image FROM users WHERE id=' . $uid)->fetch();
    $_SESSION = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 'fxa-csrf-' . $sid, 'last_activity' => time()];
    session_write_close();
}
$S = ['admin' => 'fxaadmin' . $RUN, 'am' => 'fxaam' . $RUN, 'am2' => 'fxaamhqa' . $RUN, 'rec' => 'fxarec' . $RUN, 'rec2' => 'fxarechqa' . $RUN, 'hr' => 'fxahr' . $RUN];
$U = ['admin' => 657, 'am' => 70, 'am2' => 698, 'rec' => 1, 'rec2' => 699, 'hr' => 23];
foreach ($S as $k => $sid) mksess($db, $U[$k], $sid);
function http(string $method, string $path, array $post = [], ?string $sid = null): array {
    global $BASE;
    $ch = curl_init($BASE . $path);
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 90];
    if ($sid) $opt[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = http_build_query($post); }
    curl_setopt_array($ch, $opt);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body];
}
function get(string $who, string $path): array { global $S; return http('GET', $path, [], $S[$who]); }
function post(string $who, array $data, string $path = '/reports'): array { global $S; return http('POST', $path, $data + ['_csrf' => 'fxa-csrf-' . $S[$who]], $S[$who]); }
function has(array $r, string $n): bool { return stripos($r['body'], $n) !== false; }
$fails = 0; $total = 0;
function t(string $id, string $title, callable $fn): void {
    global $fails, $total;
    $total++;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage(); }
    if (!$ok) $fails++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ' ' . $title . ' | ' . $actual . "\n";
}
function yn(bool $b): string { return $b ? 'yes' : 'no'; }
$E699 = (string)q($db, 'SELECT email FROM users WHERE id=699');
$E1 = (string)q($db, 'SELECT email FROM users WHERE id=1');
$E8 = (string)q($db, 'SELECT email FROM users WHERE id=8');

/* ---------------- AM-02: executive views (Account Manager) ---------------- */
foreach (['admin-dashboard' => 'Executive Dashboard', 'team-matrix' => 'Team Matrix', 'yearly-performance' => 'Performance'] as $route => $label) {
    $r70 = get('am', '/' . $route);
    t('AM-02', "AM Pamten $label hides Hirenza QA candidates", fn() => [$r70['code'] === 200 && !has($r70, $CH) && !has($r70, $CH2), "HTTP {$r70['code']}, other-org cand shown: " . yn(has($r70, $CH) || has($r70, $CH2))]);
    t('AM-02', "AM Pamten $label still shows own-org candidate", fn() => [has($r70, $CP), 'own cand shown: ' . yn(has($r70, $CP))]);
    $r698 = get('am2', '/' . $route);
    t('AM-02', "AM Hirenza QA $label hides Pamten candidate", fn() => [$r698['code'] === 200 && !has($r698, $CP), "HTTP {$r698['code']}, Pamten cand shown: " . yn(has($r698, $CP))]);
    t('AM-02', "AM Hirenza QA $label shows own-org candidate", fn() => [has($r698, $CH), 'own cand shown: ' . yn(has($r698, $CH))]);
}
$mx = get('am', '/team-matrix');
t('AM-02', 'AM Pamten Team Matrix excludes Hirenza QA recruiter, includes "PamTen, Inc." recruiter', fn() => [!has($mx, $E699) && has($mx, $E1) && has($mx, $E8), 'rec699: ' . yn(has($mx, $E699)) . ', rec1: ' . yn(has($mx, $E1)) . ', rec8 (PamTen, Inc.): ' . yn(has($mx, $E8))]);
t('AM-02', 'Team Matrix scope label shows organisation', fn() => [has($mx, 'Organisation: Pamten'), 'label: ' . yn(has($mx, 'Organisation: Pamten'))]);
$dir = get('am', '/recruiters-list');
t('AM-02', 'AM Pamten Recruiters Directory excludes other org', fn() => [$dir['code'] === 200 && !has($dir, $E699) && has($dir, $E1) && has($dir, $E8), "HTTP {$dir['code']}, rec699: " . yn(has($dir, $E699)) . ', rec1: ' . yn(has($dir, $E1)) . ', rec8: ' . yn(has($dir, $E8))]);
$dir2 = get('am2', '/recruiters-list');
t('AM-02', 'AM Hirenza QA Recruiters Directory shows only own org', fn() => [has($dir2, $E699) && !has($dir2, $E1), 'rec699: ' . yn(has($dir2, $E699)) . ', rec1: ' . yn(has($dir2, $E1))]);
$adm = get('admin', '/admin-dashboard');
t('AM-02', 'Admin Executive Dashboard still sees all organisations', fn() => [has($adm, $CP) && has($adm, $CH), 'Pamten: ' . yn(has($adm, $CP)) . ', HQA: ' . yn(has($adm, $CH))]);
$admMx = get('admin', '/team-matrix');
t('AM-02', 'Admin Team Matrix still lists all orgs and hierarchy label', fn() => [has($admMx, $E699) && has($admMx, $E1) && has($admMx, 'Hierarchy Scope'), 'rec699: ' . yn(has($admMx, $E699)) . ', rec1: ' . yn(has($admMx, $E1))]);

/* ---------------- HR-01: HR Executive Suite ---------------- */
foreach (['admin-dashboard' => 'Executive Dashboard', 'team-matrix' => 'Team Matrix', 'yearly-performance' => 'Performance'] as $route => $label) {
    $rh = get('hr', '/' . $route);
    t('HR-01', "HR PamTen $label hides Hirenza QA data", fn() => [$rh['code'] === 200 && !has($rh, $CH) && !has($rh, $E699), "HTTP {$rh['code']}, HQA cand: " . yn(has($rh, $CH)) . ', rec699: ' . yn(has($rh, $E699))]);
    t('HR-01', "HR PamTen $label shows own-org data", fn() => [has($rh, $CP), 'own cand: ' . yn(has($rh, $CP))]);
}
$hmx = get('hr', '/team-matrix');
t('HR-01', 'HR Team Matrix lists PamTen recruiters and org label', fn() => [has($hmx, $E1) && has($hmx, 'Organisation: PamTen') && !has($hmx, 'across your visible team hierarchy'), 'rec1: ' . yn(has($hmx, $E1)) . ', label: ' . yn(has($hmx, 'Organisation: PamTen'))]);

/* ---------------- AM-03: assignee lists + handlers ---------------- */
$d70 = get('am', '/dashboard');
$cb = static fn(array $r, int $id): bool => (bool)preg_match('/class="edit-jd-assignee-cb" name="assignee_ids\[\]" value="' . $id . '"/', $r['body']);
t('AM-03', 'AM Pamten Edit Role assignee list excludes Hirenza QA recruiter', fn() => [!$cb($d70, 699) && $cb($d70, 1) && $cb($d70, 8), '699: ' . yn($cb($d70, 699)) . ', 1: ' . yn($cb($d70, 1)) . ', 8: ' . yn($cb($d70, 8))]);
$expTeam = (int)q($db, "SELECT COUNT(*) FROM users WHERE is_active=1 AND role IN ('recruiter','hr') AND REPLACE(REPLACE(LOWER(organization_name),', inc.',''),' ','')='pamten'");
preg_match('/<div class="kn num">(\d+)<\/div><div class="kl">Recruiters &amp; HR/', $d70['body'], $mm);
t('AM-03', 'AM dashboard "On your team" counts only own org', fn() => [isset($mm[1]) && (int)$mm[1] === $expTeam, 'shown ' . ($mm[1] ?? 'n/a') . ', expected ' . $expTeam]);
$d698 = get('am2', '/dashboard');
t('AM-03', 'AM Hirenza QA assignee list shows own recruiter only', fn() => [$cb($d698, 699) && !$cb($d698, 1), '699: ' . yn($cb($d698, 699)) . ', 1: ' . yn($cb($d698, 1))]);
$cntA = fn(int $jd, int $u): int => (int)q($db, 'SELECT COUNT(*) FROM jd_assignments WHERE source_material_id=? AND assigned_to_user_id=?', [$jd, $u]);
$r = post('am', ['_action' => 'assign-job', 'source_material_ids' => [$JDP], 'assignee_ids' => [699]], '/opportunities');
t('AM-03', 'assign-job: AM Pamten cannot assign Hirenza QA recruiter', fn() => [$cntA($JDP, 699) === 0, 'assignment rows: ' . $cntA($JDP, 699) . ', msg: ' . yn(has($r, 'another organisation'))]);
post('am', ['_action' => 'assign-job', 'source_material_ids' => [$JDP], 'assignee_ids' => [8, 699]], '/opportunities');
t('AM-03', 'assign-job: same-org ("PamTen, Inc.") recruiter assigned, other-org skipped', fn() => [$cntA($JDP, 8) === 1 && $cntA($JDP, 699) === 0, 'rec8: ' . $cntA($JDP, 8) . ', rec699: ' . $cntA($JDP, 699)]);
$editBase = ['_action' => 'edit-jd-role', 'source_material_id' => $JDP, 'role_or_topic' => "FX-A Pamten Role $RUN", 'priority' => 'High', 'time_limit' => '30 Days', 'job_type' => 'Full-Time', 'budget' => '', 'vacancies' => 2, 'job_status' => 'Open', 'extracted_text' => 'Java, Spring Boot, SQL', 'sync_assignees' => 1];
post('am', $editBase + ['assignee_ids' => [1, 8, 6, 699]], '/opportunities');
t('AM-03', 'edit-jd-role: other-org assignee refused, same-org added', fn() => [$cntA($JDP, 699) === 0 && $cntA($JDP, 6) === 1 && $cntA($JDP, 1) === 1, 'rec699: ' . $cntA($JDP, 699) . ', rec6: ' . $cntA($JDP, 6) . ', rec1: ' . $cntA($JDP, 1)]);
post('admin', ['_action' => 'assign-job', 'source_material_ids' => [$JDH], 'assignee_ids' => [9]], '/opportunities');
t('AM-03', "assign-job: Admin cannot assign PamTen recruiter to Hirenza QA's job", fn() => [$cntA($JDH, 9) === 0, 'rec9 on HQA job: ' . $cntA($JDH, 9)]);
post('admin', ['_action' => 'assign-job', 'source_material_ids' => [$JDP], 'assignee_ids' => [9]], '/opportunities');
t('AM-03', "assign-job: Admin can assign PamTen recruiter to PamTen's job", fn() => [$cntA($JDP, 9) === 1, 'rec9 on Pamten job: ' . $cntA($JDP, 9)]);

/* ---------------- REC-02: mark selected / toggle-select ---------------- */
$sel = fn(int $id): int => (int)q($db, 'SELECT COALESCE(is_selected,0) FROM candidate_evaluation_reports WHERE id=?', [$id]);
$notif698 = fn(): int => (int)q($db, "SELECT COUNT(*) FROM recruiter_notifications WHERE user_id=698 AND report_id=? AND type='candidate_selected'", [$REPH]);
post('rec', ['_action' => 'mark-reports-selected', 'report_ids' => [$REPH], 'return_to' => 'reports']);
t('REC-02', 'mark-reports-selected: PamTen recruiter cannot select Hirenza QA report', fn() => [$sel($REPH) === 0 && $notif698() === 0, 'is_selected=' . $sel($REPH) . ', AM698 notifications=' . $notif698()]);
post('rec', ['_action' => 'toggle-select', 'report_id' => $REPH, 'return_to' => 'reports']);
t('REC-02', 'toggle-select: cannot select other-org report', fn() => [$sel($REPH) === 0, 'is_selected=' . $sel($REPH)]);
post('rec', ['_action' => 'toggle-select', 'report_id' => $REPH2, 'return_to' => 'reports']);
t('REC-02', 'toggle-select: cannot unselect other-org report', fn() => [$sel($REPH2) === 1, 'is_selected=' . $sel($REPH2)]);
post('hr', ['_action' => 'mark-reports-selected', 'report_ids' => [$REPH], 'return_to' => 'reports']);
t('REC-02', 'mark-reports-selected: HR (not assigned) cannot select other-org report', fn() => [$sel($REPH) === 0, 'is_selected=' . $sel($REPH)]);
post('rec', ['_action' => 'mark-reports-selected', 'report_ids' => [$REPP, $REPH], 'return_to' => 'reports']);
t('REC-02', 'mark-reports-selected: assigned recruiter selects own report (mixed batch)', fn() => [$sel($REPP) === 1 && $sel($REPH) === 0, "own=" . $sel($REPP) . ', other=' . $sel($REPH)]);
post('rec2', ['_action' => 'toggle-select', 'report_id' => $REPH, 'return_to' => 'reports']);
t('REC-02', 'toggle-select: Hirenza QA recruiter selects own-org report', fn() => [$sel($REPH) === 1, 'is_selected=' . $sel($REPH)]);
post('rec2', ['_action' => 'toggle-select', 'report_id' => $REPH, 'return_to' => 'reports']);
t('REC-02', 'toggle-select: Hirenza QA recruiter can unselect own-org report', fn() => [$sel($REPH) === 0, 'is_selected=' . $sel($REPH)]);

echo "\n$total cases, " . ($total - $fails) . " passed, $fails failed (run $RUN)\n";
exit($fails > 0 ? 1 : 0);
