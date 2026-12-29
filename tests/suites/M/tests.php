<?php
// Group M tests (REC-09, REC-11, REC-18, REC-20, BA-G4, FILE-07, FILE-08).
// Usage: php tests.php <BASE_URL> <DB_NAME>. Creates its own HZM-<run> fixtures, prints one line per case, exits 1 on any FAIL.
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_fixm', '/');
$DBN = $argv[2] ?? 'hz_fixm';
if (strtolower($DBN) === 'talentassessmentdb') { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$db = new PDO("mysql:host=localhost;dbname={$DBN};charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
const SESS_DIR = 'C:/xampp/tmp';
$RUN = substr(bin2hex(random_bytes(3)), 0, 6);
$TAG = 'HZM-' . $RUN;
$tg = strtolower(str_replace('-', '', $TAG));
$APPDIR = 'C:/xampp/htdocs/' . basename((string)parse_url($BASE, PHP_URL_PATH));
$TMP = __DIR__ . '/tmp-' . $RUN;
@mkdir($TMP, 0777, true);
$LOG = 'C:/xampp/apache/logs/error.log';
$logStart = is_file($LOG) ? filesize($LOG) : 0;

/* ------------------------------------------------------------ helpers */
function ins(string $sql, array $p): int { global $db; $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(string $sql, array $p = []) { global $db; $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
function qr(string $sql, array $p = []): array { global $db; $st = $db->prepare($sql); $st->execute($p); return $st->fetch() ?: []; }
$SIDS = [];
function mksess(int $uid, string $sid, array $extra = []): void {
    global $db, $SIDS;
    $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
    $s = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image'] ?? null], 'csrf' => 'hzm-csrf-' . $sid, 'last_activity' => time(), '_sla_last_run' => time() + 3600];
    if (array_key_exists('session_version', $u)) { $s['user']['session_version'] = (int)$u['session_version']; $s['session_version'] = (int)$u['session_version']; }
    $s = $extra + $s;
    $out = '';
    foreach ($s as $k => $v) $out .= $k . '|' . serialize($v);
    file_put_contents(SESS_DIR . '/sess_' . $sid, $out);
    $SIDS[$sid] = true;
}
function sessFlash(string $sid): string {
    $raw = (string)@file_get_contents(SESS_DIR . '/sess_' . $sid);
    if (!preg_match('/_flash\|a:2:\{s:4:"type";s:\d+:"[a-z]+";s:7:"message";s:(\d+):"/', $raw, $m, PREG_OFFSET_CAPTURE)) return '';
    return substr($raw, $m[0][1] + strlen($m[0][0]), (int)$m[1][0]);
}
function req(string $method, string $path, array $post, string $sid, bool $follow = true): array {
    global $BASE;
    $ch = curl_init($BASE . '/' . ltrim($path, '/'));
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_TIMEOUT => 180, CURLOPT_COOKIE => 'PHPSESSID=' . $sid];
    if ($method === 'POST') {
        $post['_csrf'] = 'hzm-csrf-' . $sid;
        $hasFile = false; foreach ($post as $v) if ($v instanceof CURLFile) $hasFile = true;
        $opt[CURLOPT_POST] = true;
        $opt[CURLOPT_POSTFIELDS] = $hasFile ? $post : http_build_query($post);
    }
    curl_setopt_array($ch, $opt);
    $body = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ['code' => $code, 'body' => $body];
}
function get(string $path, string $sid): array { return req('GET', $path, [], $sid); }
function post(string $path, array $data, string $sid, bool $follow = true): array { return req('POST', $path, $data, $sid, $follow); }
function plain(string $html): string { return trim((string)preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string)preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'))); }
function php_err(string $body): bool { return (bool)preg_match('/(Fatal error|Warning|Notice|Deprecated|Parse error)<\/b>:|Uncaught (Error|Exception)/', $body); }
/** The <tr> of a table row containing $needle. */
function row_of(string $body, string $needle): string {
    foreach (preg_split('#<tr[\s>]#i', $body) as $chunk) { $c = explode('</tr>', $chunk)[0]; if (strpos($c, $needle) !== false) return $c; }
    return '';
}
$results = [];
function t(string $id, string $title, callable $fn): void {
    global $results;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage() . ' @' . $e->getLine(); }
    $results[] = $ok;
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ' ' . $title . ' | ' . str_replace("\n", ' ', substr((string)$actual, 0, 300)) . "\n";
}

/* ------------------------------------------------------------ fixtures */
const AM = 70; const REC = 1; const ADMIN = 657; const REC_OTHER = 699;
$db->prepare('INSERT IGNORE INTO clients (name, interviews_required, notify_candidates, is_active, sort_order) VALUES (?,1,0,1,950)')->execute(["$TAG Iv Client"]);
$IVC = "$TAG Iv Client";
$javaJd = "Java Backend Developer\nWe need a Java backend developer.\nRequired skills: Java, Spring Boot, Microservices, REST APIs, SQL, Docker, Git.\nBuild and maintain Java services.";
function mkJob(string $title, string $text, string $client, string $due = 'NOW() + INTERVAL 10 DAY', ?string $file = null): int {
    global $TAG; static $n = 0; $n++;
    $id = ins('INSERT INTO jd_uploads (user_id,organization_name,filename,jd_file_path,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [AM, 'Pamten', $file ? basename($file) : null, $file, "$title $TAG", $client, "$TAG-$n", $text, 'High', '30 Days', 'Full-Time', 3, 'Open']);
    ins("INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,$due)", [$id, REC, AM]);
    return $id;
}
function mkResume(int $job, string $name, float $score, string $status = 'Pending', array $extra = []): int {
    global $tg; static $n = 0; $n++;
    $id = ins('INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status,is_deleted_from_match,is_bulk_upload) VALUES (?,?,?,?,?,?,?,?,0,0)',
        [$job, REC, $name, "$tg.r$n@example.test", "r$n.txt", 'Java Spring Boot SQL Microservices', $status, 'Not Started']);
    ins("INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,linkedin_penalty,score_breakdown,matched_skills,skill_gaps) VALUES (?,?,?,?,0,'{}','[]','[]')", [$job, $id, $score, $score]);
    foreach ($extra as $col => $val) { $GLOBALS['db']->prepare("UPDATE candidate_resumes SET `$col`=? WHERE id=?")->execute([$val, $id]); }
    return $id;
}
function mkReport(int $job, string $name, float $total, float $max, int $selected): int {
    global $tg;
    $res = mkResume($job, $name, 80, 'Resume Shortlisted');
    $gen = ins("INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,1,5,'Medium','Mixed','{\"duration_minutes\":30,\"questions\":[]}')", [$job]);
    $rep = ins("INSERT INTO candidate_evaluation_reports (assessment_generation_id,candidate_name,candidate_answers,evaluations,total_score,max_score,job_knowledge_match,is_selected,selected_by_user_id,submitted_by_user_id) VALUES (?,?,'[]','[]',?,?,64,?,?,1)", [$gen, $name, $total, $max, $selected, $selected ? 1 : null]);
    ins("INSERT INTO assessment_invitations (assessment_generation_id,candidate_resume_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id,evaluation_report_id) VALUES (?,?,?,?,?,'submitted',0,'link_ready',30,1,?)",
        [$gen, $res, $name, "$tg.rep$rep@example.test", 'hzm-' . bin2hex(random_bytes(12)), $rep]);
    return $rep;
}
$S = [];
foreach (['rec', 'rec2', 'am', 'adm', 'other'] as $k) $S[$k] = $tg . $k . bin2hex(random_bytes(5));

$JOB = mkJob('Java Backend Developer', $javaJd, 'PamTen', 'NOW() + INTERVAL 2 DAY + INTERVAL 2 HOUR');
$insQ = $db->prepare('INSERT INTO jd_screening_questions (source_material_id, question_key, question_label, is_generated, is_custom, sort_order) VALUES (?,?,?,0,0,?)');
foreach ([['interested', 'Candidate interested in position'], ['notice_period', 'Candidate notice period is immediate or less than 30 days'], ['other_offers', 'Candidate holding any other offers']] as $i => [$k, $l]) $insQ->execute([$JOB, $k, $l, $i + 1]);

/* ============================================================ REC-09 */
$recMatch = static function (string $sid) use ($JOB): void { mksess(REC, $sid, ['source_id' => $JOB]); };
$screen = static function (int $res, string $decision, array $checks, string $notes) use ($S): string {
    $p = ['_action' => 'submit-screening-checklist', 'resume_id' => $res, 'screening_decision' => $decision, 'recruiter_notes' => $notes];
    foreach ($checks as $i => $c) $p["screening_checks[$i]"] = $c;
    post('/match', $p, $S['rec'], false);
    return sessFlash($S['rec']);
};
$R9a = mkResume($JOB, "$TAG Screen A", 80);
$R9b = mkResume($JOB, "$TAG Screen B", 80);
$R9c = mkResume($JOB, "$TAG Screen C", 80);
// fix9 (29 Dec 2026): screening notes are optional, so a shortlist needs no note and no particular ticks.
$unscreen = static function (int $res): void { global $db; $db->prepare("UPDATE candidate_resumes SET screening_status='Pending', screening_notes=NULL, screening_checks=NULL WHERE id=?")->execute([$res]); };
t('REC-09a', 'Shortlist with no checks and no note is accepted (notes are optional)', function () use ($recMatch, $S, $screen, $R9a, $unscreen) {
    $recMatch($S['rec']);
    $f = $screen($R9a, 'shortlisted', [], '');
    $st = q('SELECT screening_status FROM candidate_resumes WHERE id=?', [$R9a]);
    $unscreen($R9a);
    return [$st === 'Resume Shortlisted' && stripos($f, '10 characters') === false, "status=$st; flash=$f"];
});
t('REC-09b', 'One key check and a short note: accepted', function () use ($recMatch, $S, $screen, $R9a, $unscreen) {
    $recMatch($S['rec']);
    $f = $screen($R9a, 'shortlisted', ['interested', 'other_offers'], 'ok call');
    $st = q('SELECT screening_status FROM candidate_resumes WHERE id=?', [$R9a]);
    $unscreen($R9a);
    return [$st === 'Resume Shortlisted', "status=$st; flash=$f"];
});
t('REC-09c', 'Both key checks (interest + notice period) without a note: shortlisted', function () use ($recMatch, $S, $screen, $R9a) {
    $recMatch($S['rec']);
    $f = $screen($R9a, 'shortlisted', ['interested', 'notice_period'], '');
    $r = qr('SELECT screening_status, screening_checks FROM candidate_resumes WHERE id=?', [$R9a]);
    return [$r['screening_status'] === 'Resume Shortlisted' && str_contains((string)$r['screening_checks'], 'notice_period'), "status={$r['screening_status']}; flash=$f"];
});
t('REC-09d', 'No checks but a written reason of 10+ characters: shortlisted', function () use ($recMatch, $S, $screen, $R9b) {
    $recMatch($S['rec']);
    $f = $screen($R9b, 'shortlisted', [], 'Strong Java profile, confirmed on a call');
    $r = qr('SELECT screening_status, screening_notes FROM candidate_resumes WHERE id=?', [$R9b]);
    return [$r['screening_status'] === 'Resume Shortlisted' && str_contains((string)$r['screening_notes'], 'confirmed on a call'), "status={$r['screening_status']}; flash=$f"];
});
t('REC-09e', 'Disqualify still works without checks or a note', function () use ($recMatch, $S, $screen, $R9c) {
    $recMatch($S['rec']);
    $f = $screen($R9c, 'disqualified', [], '');
    $st = q('SELECT screening_status FROM candidate_resumes WHERE id=?', [$R9c]);
    return [$st === 'Rejected', "status=$st; flash=$f"];
});
$R9leg = mkResume($JOB, "$TAG Screen Legacy", 80, 'Resume Shortlisted', ['screening_notes' => 'Recruiter Screening Shortlisted (1/3 verified): Candidate holding any other offers']);
t('REC-09f', 'Checklist shows the Yes/No question wording; old saved label is shown with the new wording', function () use ($recMatch, $S) {
    $recMatch($S['rec']);
    $b = get('/match', $S['rec'])['body'];
    $new = substr_count($b, 'Does the candidate hold other offers?');
    $old = substr_count($b, '>Candidate holding any other offers<');
    $hint = stripos($b, 'Notes are optional') !== false && stripos($b, 'at least 10 characters') === false; // fix9
    return [$new >= 1 && $old === 0 && $hint && !php_err($b), "new wording x$new; old label in checklist x$old; rule hint " . ($hint ? 'shown' : 'missing')];
});
t('REC-09g', 'Existing saved checklist (old label in notes, no keys) still maps to the ticked item', function () use ($recMatch, $S, $R9leg) {
    $recMatch($S['rec']);
    $b = get('/match', $S['rec'])['body'];
    $ok = (bool)preg_match('/"' . $R9leg . '":\{[^{}]*"checked_keys":\["other_offers"\]/', $b);
    return [$ok, $ok ? 'checked_keys=[other_offers]' : 'legacy check not mapped'];
});

/* ============================================================ REC-11 */
$designer = "Jordan $TAG\nEmail: $tg.designer@example.test\nGraphic Designer\nSkills: Photoshop, Illustrator, Figma, branding, typography, print layouts.\nCreated brand identities, posters and social media artwork for retail clients.";
$javaRes = "Casey $TAG\nEmail: $tg.java@example.test\nJava Developer\nSkills: Java, Spring Boot, Microservices, REST APIs, SQL, Docker, Git.\nBuilt Java Spring Boot microservices with REST APIs and SQL databases.";
$cnt = static fn(): int => (int)q('SELECT COUNT(*) FROM candidate_resumes WHERE source_material_id=?', [$JOB]);
$notifCnt = static fn(): int => (int)q("SELECT COUNT(*) FROM recruiter_notifications WHERE user_id=? AND source_material_id<=>? ", [AM, $JOB]) + (int)q('SELECT COUNT(*) FROM recruiter_notifications WHERE user_id=? AND message LIKE ?', [AM, '%Jordan ' . $TAG . '%']);
t('REC-11a', 'Unrelated resume (no recognised track) for a Java job: not saved, no AM notification, says it does not match the role', function () use ($recMatch, $S, $designer, $cnt, $notifCnt) {
    $recMatch($S['rec']);
    $c0 = $cnt(); $n0 = $notifCnt();
    $b = post('/match', ['_action' => 'save-resume', 'resume_text' => $designer], $S['rec'])['body'];
    $msg = plain($b);
    $ok = $cnt() === $c0 && $notifCnt() === $n0 && stripos($msg, "doesn't match the job's role") !== false;
    return [$ok && !php_err($b), 'rows +' . ($cnt() - $c0) . '; notifications +' . ($notifCnt() - $n0) . '; message ' . (stripos($msg, "doesn't match the job's role") !== false ? 'shown' : 'missing')];
});
t('REC-11b', 'Matching Java resume is still saved (legitimate path)', function () use ($recMatch, $S, $javaRes, $cnt, $JOB, $tg) {
    $recMatch($S['rec']);
    $c0 = $cnt();
    post('/match', ['_action' => 'save-resume', 'resume_text' => $javaRes], $S['rec']);
    $saved = (int)q('SELECT COUNT(*) FROM candidate_resumes WHERE source_material_id=? AND candidate_email=?', [$JOB, "$tg.java@example.test"]);
    return [$cnt() === $c0 + 1 && $saved === 1, 'rows +' . ($cnt() - $c0)];
});
t('REC-11c', 'Bulk upload: the unrelated file is skipped with the reason, the Java file is saved', function () use ($recMatch, $S, $designer, $javaRes, $TMP, $JOB, $tg) {
    $recMatch($S['rec']);
    file_put_contents("$TMP/designer_bulk.txt", str_replace('designer@', 'designer2@', $designer));
    file_put_contents("$TMP/java_bulk.txt", str_replace(['java@', 'Casey'], ['java2@', 'Morgan'], $javaRes));
    $b = post('/match', ['_action' => 'save-resume', 'resume_file[0]' => new CURLFile("$TMP/designer_bulk.txt", 'text/plain', 'designer_bulk.txt'), 'resume_file[1]' => new CURLFile("$TMP/java_bulk.txt", 'text/plain', 'java_bulk.txt')], $S['rec'])['body'];
    $d = (int)q('SELECT COUNT(*) FROM candidate_resumes WHERE source_material_id=? AND filename=?', [$JOB, 'designer_bulk.txt']);
    $j = (int)q('SELECT COUNT(*) FROM candidate_resumes WHERE source_material_id=? AND filename=?', [$JOB, 'java_bulk.txt']);
    $reason = stripos(plain($b), 'no skills for this role found') !== false;
    return [$d === 0 && $j === 1 && $reason && !php_err($b), "designer saved=$d; java saved=$j; reason " . ($reason ? 'shown' : 'missing')];
});
$R11rej = mkResume($JOB, "$TAG Auto Rejected", 20, 'Rejected', ['screening_notes' => 'Auto-rejected on job match analysis (20%).']);
t('REC-11d', 'Auto-rejected row has a Delete action with a confirm naming the candidate', function () use ($recMatch, $S, $R11rej, $TAG) {
    $recMatch($S['rec']);
    $b = get('/match', $S['rec'])['body'];
    $row = row_of($b, "$TAG Auto Rejected");
    $ok = str_contains($row, 'submitDeleteMatchResume(' . $R11rej . ')') && str_contains($row, 'hzConfirm(') && str_contains(html_entity_decode($row), "auto-rejected resume of $TAG Auto Rejected");
    return [$ok, $ok ? 'delete with confirm' : 'no delete in row: ' . substr(plain($row), 0, 120)];
});
t('REC-11e', 'Another organisation\'s recruiter cannot delete it', function () use ($S, $R11rej, $JOB) {
    mksess(REC_OTHER, $S['other'], ['source_id' => $JOB]);
    post('/match', ['_action' => 'delete-match-resume', 'resume_id' => $R11rej], $S['other'], false);
    $del = (int)q('SELECT is_deleted_from_match FROM candidate_resumes WHERE id=?', [$R11rej]);
    return [$del === 0, "is_deleted_from_match=$del; flash=" . sessFlash($S['other'])];
});
t('REC-11f', 'Delete of the auto-rejected row works and is audited', function () use ($recMatch, $S, $R11rej) {
    $recMatch($S['rec']);
    post('/match', ['_action' => 'delete-match-resume', 'resume_id' => $R11rej], $S['rec'], false);
    $del = (int)q('SELECT is_deleted_from_match FROM candidate_resumes WHERE id=?', [$R11rej]);
    $aud = (int)q("SELECT COUNT(*) FROM audit_log WHERE action='match_resume_deleted' AND entity_type='candidate_resume' AND entity_id=?", [$R11rej]);
    return [$del === 1 && $aud === 1, "deleted=$del; audit entries=$aud"];
});

/* ============================================================ REC-18 */
$REPu = mkReport($JOB, "$TAG Report Low", 3, 10, 0);
$REPs = mkReport($JOB, "$TAG Report High", 8, 10, 1);
t('REC-18a', 'Recruiter list: "Awaiting review", Score % badge coloured by band, points, "Resume match" header', function () use ($S, $TAG) {
    mksess(REC, $S['rec']);
    $b = get('/reports', $S['rec'])['body'];
    $lo = row_of($b, "$TAG Report Low"); $hi = row_of($b, "$TAG Report High");
    $ok = str_contains($b, '<th>Resume match</th>') && !str_contains($b, '<th>Job match</th>') && str_contains($lo, 'Awaiting review') && !str_contains($lo, 'Unselected')
        && (bool)preg_match('/#b91c1c[^>]*>30%</', $lo) && str_contains($lo, '3 / 10') && (bool)preg_match('/#065f46[^>]*>80%</', $hi) && str_contains($hi, 'Selected');
    return [$ok && !php_err($b), 'low: ' . substr(plain($lo), 0, 110) . ' || high: ' . substr(plain($hi), 0, 80)];
});
t('REC-18b', 'Admin list: same Score %, "Awaiting review" and "Resume match"', function () use ($S, $TAG) {
    mksess(ADMIN, $S['adm']);
    $b = get('/reports', $S['adm'])['body'];
    $lo = row_of($b, "$TAG Report Low");
    $ok = str_contains($b, '<th>Resume match</th>') && str_contains($b, '<th>Score %</th>') && str_contains($lo, 'Awaiting review') && (bool)preg_match('/>30%</', $lo);
    return [$ok && !php_err($b), substr(plain($lo), 0, 160)];
});
t('REC-18c', 'Account Manager list: Score % and "Resume match"', function () use ($S, $TAG) {
    mksess(AM, $S['am']);
    $b = get('/reports', $S['am'])['body'];
    $hi = row_of($b, "$TAG Report High");
    $ok = str_contains($b, '<th>Resume match</th>') && (bool)preg_match('/>80%</', $hi) && str_contains($hi, '8 / 10');
    return [$ok && !php_err($b), substr(plain($hi), 0, 140)];
});

/* ============================================================ REC-20 */
$JOB_OVER = mkJob('Overdue Java Role', $javaJd, 'PamTen', 'NOW() - INTERVAL 1 DAY');
$JOB_FAR = mkJob('Later Java Role', $javaJd, 'PamTen', 'NOW() + INTERVAL 20 DAY', 'uploads/jds/hzm-none.txt');
t('REC-20a', 'Recruiter dashboard heading is "My Assigned Jobs"; table has a Due column', function () use ($S) {
    mksess(REC, $S['rec2']);
    $b = get('/dashboard', $S['rec2'])['body'];
    $ok = (bool)preg_match('#<title>[^<]*My Assigned Jobs#', $b) && str_contains($b, '<th>Due</th>');
    return [$ok && !php_err($b), (preg_match('#<title>(.*?)</title>#', $b, $m) ? $m[1] : 'no title') . '; Due column ' . (str_contains($b, '<th>Due</th>') ? 'yes' : 'no')];
});
t('REC-20b', 'Due cells: red "Overdue", amber "Due in 2 days", plain for later dates', function () use ($S, $TAG) {
    $b = get('/dashboard', $S['rec2'])['body'];
    $over = row_of($b, "Overdue Java Role $TAG"); $soon = row_of($b, "Java Backend Developer $TAG"); $far = row_of($b, "Later Java Role $TAG");
    $ok = str_contains($over, '#b91c1c') && str_contains($over, 'Overdue') && str_contains($soon, '#92400e') && str_contains($soon, 'Due in 2 days') && !str_contains($far, '#92400e') && !str_contains($far, 'Overdue') && preg_match('/\d{2} [A-Z][a-z]{2} \d{4}/', plain($far));
    return [$ok, 'overdue: ' . (str_contains($over, 'Overdue') ? 'red' : 'missing') . '; soon: ' . (str_contains($soon, 'Due in 2 days') ? 'amber' : substr(plain($soon), 0, 80)) . '; later: plain'];
});
t('REC-20c', 'Gear action labelled "SLA & status"; text-only JD shows "Text" instead of "-"', function () use ($S, $TAG) {
    $b = get('/dashboard', $S['rec2'])['body'];
    $soon = row_of($b, "Java Backend Developer $TAG"); $far = row_of($b, "Later Java Role $TAG");
    $ok = str_contains($soon, 'aria-label="SLA &amp; status"') && str_contains($soon, 'title="SLA &amp; status"') && str_contains($soon, '>Text</span>') && str_contains($far, 'Download JD Attachment');
    return [$ok, 'gear ' . (str_contains($soon, 'SLA &amp; status') ? 'labelled' : 'unlabelled') . '; JD cell ' . (str_contains($soon, '>Text</span>') ? '"Text"' : 'no Text') . '; file JD ' . (str_contains($far, 'Download JD Attachment') ? 'download kept' : 'missing')];
});

/* ============================================================ BA-G4 */
$IVJOB = mkJob('Interview Java Role', $javaJd, $IVC);
$REPiv = mkReport($IVJOB, "$TAG Interviewee", 8, 10, 1);
$REPold = mkReport($IVJOB, "$TAG Old Level", 7, 10, 1);
$db->prepare("INSERT INTO candidate_interviews (report_id, level, interview_date, interview_time, status, updated_by_user_id) VALUES (?, 'L1', CURDATE() - INTERVAL 3 DAY, '10:00:00', 'Selected / Proceed to Next Level', ?)")->execute([$REPold, AM]);
$ver = static fn(int $id): int => (int)q('SELECT row_version FROM candidate_evaluation_reports WHERE id=?', [$id]);
$ivp = static function (int $rep, ?int $v, string $who, string $fb): array {
    return ['_action' => 'save-interview-schedule', 'return_to' => 'reports', 'report_id' => $rep, 'row_version' => $v,
        'iv[L1][date]' => date('Y-m-d', time() - 2 * 86400), 'iv[L1][time]' => '11:00', 'iv[L1][status]' => 'Selected / Proceed to Next Level', 'iv[L1][mode]' => '', 'iv[L1][details]' => '',
        'iv[L1][interviewer]' => $who, 'iv[L1][feedback]' => $fb];
};
t('BA-G4a', 'Interviewer and feedback are saved with the level', function () use ($S, $ivp, $ver, $REPiv, $TAG) {
    mksess(AM, $S['am']);
    post('/reports', $ivp($REPiv, $ver($REPiv), "$TAG Panel Lead", "Good Java depth.\nWeak on Docker."), $S['am'], false);
    $r = qr("SELECT status, interviewer_name, interviewer_feedback FROM candidate_interviews WHERE report_id=? AND level='L1'", [$REPiv]);
    return [($r['interviewer_name'] ?? '') === "$TAG Panel Lead" && str_contains((string)($r['interviewer_feedback'] ?? ''), 'Weak on Docker'), json_encode($r) . ' flash=' . sessFlash($S['am'])];
});
t('BA-G4b', 'Too long interviewer (121 chars) or feedback (2001 chars) is refused, nothing changes', function () use ($S, $ivp, $ver, $REPiv, $TAG) {
    $f1 = plain(post('/reports', $ivp($REPiv, $ver($REPiv), str_repeat('x', 121), 'ok'), $S['am'])['body']);
    $f1 = preg_match('/L1 interviewer is too long[^.]*\./', $f1, $m1) ? $m1[0] : 'no message';
    $f2 = plain(post('/reports', $ivp($REPiv, $ver($REPiv), 'Someone', str_repeat('y', 2001)), $S['am'])['body']);
    $f2 = preg_match('/L1 feedback is too long[^.]*\./', $f2, $m2) ? $m2[0] : 'no message';
    $who = q("SELECT interviewer_name FROM candidate_interviews WHERE report_id=? AND level='L1'", [$REPiv]);
    return [$who === "$TAG Panel Lead" && stripos($f1, '120') !== false && stripos($f2, '2000') !== false, "interviewer=$who; $f1 / $f2"];
});
t('BA-G4c', 'Stale form (old row_version) cannot overwrite interviewer / feedback', function () use ($S, $ivp, $ver, $REPiv, $TAG) {
    $stale = $ver($REPiv) - 1;
    $b = plain(post('/reports', $ivp($REPiv, $stale, 'Stale Person', 'stale'), $S['am'])['body']);
    $who = q("SELECT interviewer_name FROM candidate_interviews WHERE report_id=? AND level='L1'", [$REPiv]);
    $conf = stripos($b, 'changed') !== false;
    return [$who === "$TAG Panel Lead" && $conf, "interviewer=$who; conflict message " . ($conf ? 'shown' : 'missing')];
});
t('BA-G4d', 'Schedule form has the fields and is prefilled; progress chip names the interviewer', function () use ($S, $TAG, $REPiv) {
    $b = get('/reports', $S['am'])['body'];
    $ok = str_contains($b, 'name="iv[L1][interviewer]"') && str_contains($b, 'name="iv[L2][feedback]"') && str_contains($b, '"interviewer":"' . $TAG . ' Panel Lead"') && str_contains(html_entity_decode($b), "Interviewer: $TAG Panel Lead");
    return [$ok && !php_err($b), $ok ? 'fields, prefill and chip title present' : 'missing'];
});
t('BA-G4e', 'Evaluation Report shows the interviews with interviewer and feedback; an older level shows "-"', function () use ($S, $REPiv, $REPold, $TAG) {
    mksess(AM, $S['am'], ['active_report_id' => $REPiv]);
    $b1 = get('/report', $S['am'])['body'];
    mksess(AM, $S['am'], ['active_report_id' => $REPold]);
    $b2 = get('/report', $S['am'])['body'];
    $r2 = row_of($b2, '<strong>L1</strong>');
    $ok = str_contains($b1, '<h3>Interviews</h3>') && str_contains($b1, "$TAG Panel Lead") && str_contains($b1, 'Good Java depth.<br') && str_contains($r2, '<td>-</td><td style="min-width:200px;max-width:420px;overflow-wrap:anywhere">-</td>');
    return [$ok && !php_err($b1 . $b2), 'with data: ' . (str_contains($b1, "$TAG Panel Lead") ? 'shown' : 'missing') . '; old level: ' . substr(plain($r2), 0, 90)];
});

/* ============================================================ FILE-07 / FILE-08 */
$LIJOB = $JOB;
$savedUrl = "https://www.linkedin.com/in/$tg-saved";
$R7 = mkResume($LIJOB, "$TAG Linked Saved", 80, 'Pending', ['linkedin_url' => $savedUrl]);
$R7b = mkResume($LIJOB, "$TAG Linked None", 80);
$liText = "Riley $TAG\nSenior Java Developer at Example Corp\nExperience: Java, Spring Boot, Microservices, SQL.\nProfile: www.linkedin.com/in/$tg-fromdoc";
file_put_contents("$TMP/li_profile.txt", $liText);
file_put_contents("$TMP/li_scanned.pdf", "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\nstartxref\n0\n%%EOF\n");
$liPost = static fn(int $res, string $url, string $file, string $name): array => ['_action' => 'update-candidate-linkedin', 'resume_id' => (string)$res, 'linkedin_url' => $url, 'linkedin_file' => new CURLFile($file, 'application/octet-stream', $name)];
$liCount = static fn(): int => count(glob("$APPDIR/uploads/linkedin/*") ?: []);
t('FILE-07a', 'LinkedIn document with an empty URL field keeps the saved URL', function () use ($recMatch, $S, $liPost, $R7, $TMP, $savedUrl) {
    $recMatch($S['rec']);
    $b = post('/match', $liPost($R7, '', "$TMP/li_profile.txt", 'li_profile.txt'), $S['rec'])['body'];
    $r = qr('SELECT linkedin_url, linkedin_filename FROM candidate_resumes WHERE id=?', [$R7]);
    return [$r['linkedin_url'] === $savedUrl && $r['linkedin_filename'] === 'li_profile.txt' && !php_err($b), "url={$r['linkedin_url']}; file={$r['linkedin_filename']}"];
});
t('FILE-07b', 'No saved URL: the URL found in the uploaded document is used', function () use ($recMatch, $S, $liPost, $R7b, $TMP, $tg) {
    $recMatch($S['rec']);
    post('/match', $liPost($R7b, '', "$TMP/li_profile.txt", 'li_profile.txt'), $S['rec']);
    $u = (string)q('SELECT linkedin_url FROM candidate_resumes WHERE id=?', [$R7b]);
    return [str_contains($u, "linkedin.com/in/$tg-fromdoc"), "url=$u"];
});
t('FILE-07c', 'An explicitly entered URL still replaces the saved one', function () use ($recMatch, $S, $liPost, $R7, $TMP, $tg) {
    $recMatch($S['rec']);
    post('/match', $liPost($R7, "https://www.linkedin.com/in/$tg-typed", "$TMP/li_profile.txt", 'li_profile.txt'), $S['rec']);
    $u = (string)q('SELECT linkedin_url FROM candidate_resumes WHERE id=?', [$R7]);
    return [$u === "https://www.linkedin.com/in/$tg-typed", "url=$u"];
});
t('FILE-08a', 'Unreadable LinkedIn file: error shown, nothing stored on disk, row unchanged', function () use ($recMatch, $S, $liPost, $R7, $TMP, $liCount, $tg) {
    $recMatch($S['rec']);
    $n0 = $liCount();
    $b = post('/match', $liPost($R7, '', "$TMP/li_scanned.pdf", 'li_scanned.pdf'), $S['rec'])['body'];
    $r = qr('SELECT linkedin_url, linkedin_filename FROM candidate_resumes WHERE id=?', [$R7]);
    $n1 = $liCount();
    $err = (bool)preg_match('/class="[^"]*(error|al--e)[^"]*"[^>]*>|role="alert"/', $b) && stripos(plain($b), 'li_scanned.pdf') !== false;
    return [$n1 === $n0 && $r['linkedin_filename'] === 'li_profile.txt' && $r['linkedin_url'] === "https://www.linkedin.com/in/$tg-typed" && $err, "files $n0 -> $n1; file={$r['linkedin_filename']}; error " . ($err ? 'shown' : 'missing')];
});
t('FILE-08b', 'Readable LinkedIn file is stored (one new file)', function () use ($recMatch, $S, $liPost, $R7b, $TMP, $liCount) {
    $recMatch($S['rec']);
    $n0 = $liCount();
    post('/match', $liPost($R7b, '', "$TMP/li_profile.txt", 'li_profile.txt'), $S['rec']);
    $p = (string)q('SELECT linkedin_file_path FROM candidate_resumes WHERE id=?', [$R7b]);
    return [$liCount() === $n0 + 1 && $p !== '', "files $n0 -> " . $liCount() . "; path=$p"];
});

/* ============================================================ logs + cleanup */
t('LOG', 'No PHP warnings, notices or fatal errors logged for this copy during the run', function () use ($LOG, $logStart, $BASE) {
    clearstatcache();
    $new = is_file($LOG) ? (string)file_get_contents($LOG, false, null, $logStart) : '';
    $dir = basename((string)parse_url($BASE, PHP_URL_PATH));
    $bad = array_values(array_filter(explode("\n", $new), static fn($l) => preg_match('/PHP (Warning|Notice|Fatal|Deprecated)|Uncaught/i', $l) && (stripos($l, '\\' . $dir . '\\') !== false || stripos($l, '/' . $dir . '/') !== false)));
    return [!$bad, $bad ? count($bad) . ' line(s): ' . substr($bad[0], 0, 220) : 'clean'];
});
foreach (array_keys($SIDS) as $sid) @unlink(SESS_DIR . '/sess_' . $sid);
foreach (glob("$TMP/*") ?: [] as $f) @unlink($f);
@rmdir($TMP);

$n = count($results); $p = count(array_filter($results));
echo "$n cases, $p passed, " . ($n - $p) . " failed\n";
exit($n === $p ? 0 : 1);
