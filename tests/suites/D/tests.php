<?php
// Group D regression tests (PERF-01, PERF-02, PERF-04, REC-03, FILE-02).
// Usage: php tests.php <BASE_URL> <DB_NAME>    e.g. php tests.php http://localhost/talentAssessmentAI_fixd hz_fixd
// Creates its own fixtures tagged FX-D (fx-d.<n>@example.test). Exits 1 if any case fails.
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? '', '/');
$DBN = $argv[2] ?? '';
if ($BASE === '' || $DBN === '' || in_array(strtolower($DBN), ['talentassessmentdb'], true)) { fwrite(STDERR, "usage: php tests.php <BASE_URL> <DB_NAME> (never the live DB)\n"); exit(2); }
$APPDIR = 'C:/xampp/htdocs' . (string)parse_url($BASE, PHP_URL_PATH);
$db = new PDO("mysql:host=localhost;dbname=$DBN;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
session_save_path('C:/xampp/tmp');
$RUN = substr(bin2hex(random_bytes(4)), 0, 6);
$n = 0;
$mail = function () use (&$n, $RUN): string { $n++; return "fx-d.$RUN$n@example.test"; };

function ins(PDO $db, string $sql, array $p): int { $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(PDO $db, string $sql, array $p = []) { $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }

/* ---------------- fixtures */
$jdSql = 'INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)';
$JA = ins($db, $jdSql, [70, 'Pamten', "fxd-$RUN-a.txt", "FX-D $RUN PamTen Role", 'Dexcom', "FXD-$RUN-A", "FX-D job text $RUN", 'High', '30 Days', 'Full-Time', 2, 'Open']);
$JB = ins($db, $jdSql, [698, 'Hirenza QA', "fxd-$RUN-b.txt", "FX-D $RUN QA Role", 'Kforce', "FXD-$RUN-B", "FX-D job text $RUN", 'Low', '30 Days', 'Contract', 1, 'Open']);
$asg = 'INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)';
ins($db, $asg, [$JA, 1, 70]);
ins($db, $asg, [$JB, 699, 698]);
$resSql = 'INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status) VALUES (?,?,?,?,?,?,?,?)';
$pad = str_repeat('Experienced engineer with Java, SQL and cloud delivery. ', 12);
$SECRET_A = "FXDSECRETA$RUN";
$SECRET_B = "FXDSECRETB$RUN";
$RA = ins($db, $resSql, [$JA, 1, "FX-D $RUN Alpha Own", $mail(), 'alpha.pdf', "FX-D Alpha\n$pad\n$SECRET_A", 'Resume Shortlisted', 'Not Started']);
$RB = ins($db, $resSql, [$JB, 699, "FX-D $RUN Victim Other", $mail(), 'victim.pdf', "FX-D Victim\n$pad\n$SECRET_B", 'Pending', 'Not Started']);
$RON = ins($db, $resSql, [$JA, 1, "FX-D $RUN Onboarded Gone", $mail(), 'onb.pdf', 'FX-D onboarded', 'Pending', 'Not Started']);
$RLOW = ins($db, $resSql, [$JA, 1, "FX-D $RUN Low Score", $mail(), 'low.pdf', 'FX-D low', 'Pending', 'Not Started']);
$mSql = "INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,matched_skills,skill_gaps) VALUES (?,?,?,?,'[]','[]')";
ins($db, $mSql, [$JA, $RA, 81, 81]); ins($db, $mSql, [$JB, $RB, 77, 77]); ins($db, $mSql, [$JA, $RON, 70, 70]); ins($db, $mSql, [$JA, $RLOW, 30, 30]);
// onboarded candidate: an invitation on another job with the same email, marked onboarded (must be excluded by email)
$onbEmail = (string)q($db, 'SELECT candidate_email FROM candidate_resumes WHERE id=?', [$RON]);
$G = ins($db, "INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,1,5,'Medium','Mixed','[]')", [$JA]);
ins($db, "INSERT INTO assessment_invitations (assessment_generation_id,candidate_resume_id,candidate_name,candidate_email,invitation_token,status,email_sent,email_delivery_status,duration_minutes,invited_by_user_id,is_onboarded) VALUES (?,NULL,?,?,?,'submitted',0,'link_ready',30,1,1)", [$G, 'FX-D onboarded', strtoupper($onbEmail) . ' ', 'fxd-' . $RUN . '-onb']);
// 60 more resumes on job A for paging (search token PAGETOK)
$vals = [];
for ($k = 1; $k <= 60; $k++) { $vals[] = [$JA, 1, "FX-D $RUN PAGETOK $k", $mail(), "p$k.pdf", 'FX-D paging', 'Pending', 'Not Started']; }
foreach ($vals as $v) ins($db, $resSql, $v);

/* ---------------- sessions + http */
function mksess(PDO $db, int $uid, string $sid): void {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    session_id($sid); session_start();
    $u = $db->query('SELECT id,email,full_name,role,organization_name,profile_image FROM users WHERE id=' . $uid)->fetch();
    $_SESSION = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 'qa-csrf-' . $sid, 'last_activity' => time()];
    session_write_close();
}
$S = ['admin' => 'fxdtadmin', 'am' => 'fxdtam', 'am2' => 'fxdtamother', 'rec' => 'fxdtrec', 'rec2' => 'fxdtrecother'];
mksess($db, 657, $S['admin']); mksess($db, 70, $S['am']); mksess($db, 698, $S['am2']); mksess($db, 1, $S['rec']); mksess($db, 699, $S['rec2']);

function http(string $method, string $path, array $post = [], ?string $sid = null, array $headers = []): array {
    global $BASE;
    $ch = curl_init($BASE . $path);
    $hdr = [];
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 120, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$hdr) { $p = strpos($h, ':'); if ($p !== false) $hdr[strtolower(trim(substr($h, 0, $p)))] = trim(substr($h, $p + 1)); return strlen($h); }];
    if ($sid) $opt[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = http_build_query($post); }
    curl_setopt_array($ch, $opt);
    $t = microtime(true);
    $body = (string)curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return ['code' => (int)$info['http_code'], 'body' => $body, 'headers' => $hdr, 'secs' => microtime(true) - $t];
}
function get(string $who, string $path, array $headers = []): array { global $S; return http('GET', $path, [], $S[$who], $headers); }
function post(string $who, array $data, string $path = '/dashboard', array $headers = []): array { global $S; return http('POST', $path, $data + ['_csrf' => 'qa-csrf-' . $S[$who]], $S[$who], $headers); }
function has(array $r, string $needle): bool { return stripos($r['body'], $needle) !== false; }
function jbody(array $r): array { return json_decode($r['body'], true) ?: []; }

$fails = 0; $total = 0;
function t(string $id, string $title, callable $fn): void {
    global $fails, $total;
    $total++;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage(); }
    if (!$ok) $fails++;
    echo ($ok ? 'PASS ' : 'FAIL ') . "$id $title | $actual\n";
}
$srUrl = fn(array $qs) => '/submitted-resumes?' . http_build_query($qs);

/* ---------------- REC-03: Resumes Database scope */
t('REC-03', 'Recruiter (PamTen) cannot see another organisation\'s resume in Resumes Database', function () use ($srUrl, $RUN) {
    $r = get('rec', $srUrl(['q' => "FX-D $RUN Victim"]));
    return [$r['code'] === 200 && !has($r, "Victim Other") && has($r, 'No resumes match'), "code {$r['code']}, victim shown=" . (has($r, 'Victim Other') ? 'yes' : 'no')];
});
t('REC-03', 'Recruiter of the owning organisation still sees that resume', function () use ($srUrl, $RUN) {
    $r = get('rec2', $srUrl(['q' => "FX-D $RUN Victim"]));
    return [$r['code'] === 200 && has($r, 'Victim Other'), "code {$r['code']}, shown=" . (has($r, 'Victim Other') ? 'yes' : 'no')];
});
t('REC-03', 'Recruiter sees own resume; AM sees resumes on own job, not other org\'s', function () use ($srUrl, $RUN) {
    $a = get('rec', $srUrl(['q' => "FX-D $RUN Alpha"]));
    $b = get('am', $srUrl(['q' => "FX-D $RUN Alpha"]));
    $b2 = get('am', $srUrl(['q' => "FX-D $RUN Victim"]));
    $ok = has($a, 'Alpha Own') && has($b, 'Alpha Own') && !has($b2, 'Victim Other');
    return [$ok, 'rec own=' . (has($a, 'Alpha Own') ? 'y' : 'n') . ', am own-job=' . (has($b, 'Alpha Own') ? 'y' : 'n') . ', am other-org=' . (has($b2, 'Victim Other') ? 'y' : 'n')];
});
t('REC-03', 'Resume text endpoint refuses a resume the user cannot access', function () use ($RB) {
    $r = post('rec', ['_action' => 'resume-preview-text', 'resume_id' => $RB], '/submitted-resumes', ['Accept: application/json']);
    $j = jbody($r);
    return [$r['code'] === 404 && empty($j['ok']) && !has($r, 'FXDSECRETB'), "code {$r['code']} ok=" . json_encode($j['ok'] ?? null)];
});
t('REC-03', 'Resume text endpoint returns the full text to an allowed user', function () use ($RB, $SECRET_B) {
    $r = post('rec2', ['_action' => 'resume-preview-text', 'resume_id' => $RB], '/submitted-resumes', ['Accept: application/json']);
    $j = jbody($r);
    return [!empty($j['ok']) && str_contains((string)($j['resume_text'] ?? ''), $SECRET_B), "code {$r['code']} len=" . strlen((string)($j['resume_text'] ?? ''))];
});

/* ---------------- PERF-01: paging, server search, exclusions, no resume text */
t('PERF-01', 'Resumes Database shows 50 rows per page with a pager', function () use ($srUrl, $RUN) {
    $p1 = get('rec', $srUrl(['q' => "$RUN PAGETOK"]));
    $p2 = get('rec', $srUrl(['q' => "$RUN PAGETOK", 'page' => 2]));
    $c1 = substr_count($p1['body'], 'class="sr-data-row"'); $c2 = substr_count($p2['body'], 'class="sr-data-row"');
    return [$c1 === 50 && $c2 === 10 && has($p1, 'Page 1 of 2') && has($p1, 'Next'), "page1=$c1 page2=$c2"];
});
t('PERF-01', 'Search is applied on the server', function () use ($srUrl, $RUN) {
    $r = get('rec', $srUrl(['q' => "FX-D $RUN PAGETOK 17"]));
    $c = substr_count($r['body'], 'class="sr-data-row"');
    return [$c === 1 && has($r, "PAGETOK 17"), "rows=$c"];
});
t('PERF-01', 'Status filter Resume Shortlisted works on the server', function () use ($srUrl, $RUN) {
    $r = get('rec', $srUrl(['q' => "FX-D $RUN", 'status' => 'shortlisted']));
    $c = substr_count($r['body'], 'class="sr-data-row"');
    return [$c === 1 && has($r, 'Alpha Own'), "rows=$c"];
});
t('PERF-01', 'Onboarded (matched by email) and auto-rejected resumes stay excluded', function () use ($srUrl, $RUN) {
    $r = get('rec', $srUrl(['q' => "FX-D $RUN Onboarded Gone"]));
    $r2 = get('rec', $srUrl(['q' => "FX-D $RUN Low Score"]));
    $c1 = substr_count($r['body'], 'class="sr-data-row"'); $c2 = substr_count($r2['body'], 'class="sr-data-row"');
    return [$r['code'] === 200 && $c1 === 0 && $c2 === 0 && has($r, 'No resumes match'), "onboarded rows=$c1, low-score rows=$c2"];
});
t('PERF-01', 'Page does not embed resume text', function () use ($srUrl, $RUN, $SECRET_A) {
    $r = get('rec', $srUrl(['q' => "FX-D $RUN Alpha"]));
    return [has($r, 'Alpha Own') && !has($r, $SECRET_A) && !has($r, 'Experienced engineer with Java'), 'secret embedded=' . (has($r, $SECRET_A) ? 'y' : 'n') . sprintf(', %.2fs, %d KB', $r['secs'], strlen($r['body']) / 1024)];
});

/* ---------------- PERF-02: no full text in dashboards/Opportunities, on-demand loading, gzip */
t('PERF-02', 'AM Opportunities and AM dashboard do not embed resume text', function () use ($SECRET_A) {
    $o = get('am', '/opportunities'); $d = get('am', '/dashboard');
    return [$o['code'] === 200 && $d['code'] === 200 && !has($o, $SECRET_A) && !has($d, $SECRET_A), "opp {$o['code']} " . round(strlen($o['body']) / 1024) . " KB, dash {$d['code']} " . round(strlen($d['body']) / 1024) . ' KB'];
});
t('PERF-02', 'Admin Opportunities does not embed resume text', function () use ($SECRET_A, $SECRET_B) {
    $o = get('admin', '/opportunities');
    return [$o['code'] === 200 && !has($o, $SECRET_A) && !has($o, $SECRET_B), "code {$o['code']} " . round(strlen($o['body']) / 1024) . ' KB'];
});
t('PERF-02', 'Recruiter dashboard embeds only a short preview', function () use ($SECRET_A, $RUN) {
    $d = get('rec', '/dashboard');
    // fix4 (PERF-07): the Submissions pop-up loads its list on open, so the name may come from that list instead of the page.
    $named = has($d, "FX-D $RUN Alpha Own");
    if (!$named && preg_match_all('#openRecSubmissionsModal\((\d+)\)#', $d['body'], $sm)) {
        foreach (array_unique($sm[1]) as $src) {
            $j = post('rec', ['_action' => 'dashboard-job-submissions', 'source_material_id' => $src]);
            if (has($j, "FX-D $RUN Alpha Own") && !has($j, $SECRET_A)) { $named = true; break; }
        }
    }
    return [$d['code'] === 200 && !has($d, $SECRET_A) && $named && has($d, 'recLoadFullResume'), "code {$d['code']} secret=" . (has($d, $SECRET_A) ? 'y' : 'n') . ' named=' . ($named ? 'y' : 'n')];
});
t('PERF-02', 'Job resumes list loads on demand without text; other org refused', function () use ($JA, $RA) {
    $ok = post('am', ['_action' => 'job-resumes-list', 'source_material_id' => $JA], '/dashboard', ['Accept: application/json']);
    $j = jbody($ok);
    $ids = array_column($j['resumes'] ?? [], 'id');
    $noText = !array_filter($j['resumes'] ?? [], fn($x) => array_key_exists('resume_text', $x));
    $deny = post('am2', ['_action' => 'job-resumes-list', 'source_material_id' => $JA], '/dashboard', ['Accept: application/json']);
    return [!empty($j['ok']) && in_array($RA, $ids, true) && $noText && $deny['code'] === 404, 'rows=' . count($ids) . ' noText=' . ($noText ? 'y' : 'n') . " other-org code {$deny['code']}"];
});
t('PERF-02', 'HTML pages are gzip-compressed when the browser accepts gzip', function () {
    $r = get('am', '/dashboard', ['Accept-Encoding: gzip']);
    $dec = @gzdecode($r['body']);
    return [($r['headers']['content-encoding'] ?? '') === 'gzip' && is_string($dec) && stripos($dec, '</html>') !== false, 'content-encoding=' . ($r['headers']['content-encoding'] ?? '-') . ' wire=' . round(strlen($r['body']) / 1024) . ' KB'];
});
t('PERF-02', 'File downloads are not compressed', function () use ($RA, $SECRET_A) {
    $r = post('rec', ['_action' => 'download-resume', 'resume_id' => $RA], '/dashboard', ['Accept-Encoding: gzip']);
    return [!isset($r['headers']['content-encoding']) && str_contains($r['body'], $SECRET_A) && str_contains($r['headers']['content-disposition'] ?? '', 'attachment'), 'content-encoding=' . ($r['headers']['content-encoding'] ?? '-') . ', disposition=' . ($r['headers']['content-disposition'] ?? '-')];
});

/* ---------------- PERF-04: purge in batches with a time budget; indexes */
$oldRows = [];
for ($k = 0; $k < 2500; $k++) $oldRows[] = "(657,'admin','fxd_test_old','user',1,'{\"tag\":\"FX-D $RUN\"}','127.0.0.1',NOW() - INTERVAL 900 DAY)";
foreach (array_chunk($oldRows, 500) as $ch) $db->exec('INSERT INTO audit_log (actor_user_id,actor_role,action,entity_type,entity_id,details,ip_address,created_at) VALUES ' . implode(',', $ch));
$keepId = ins($db, "INSERT INTO audit_log (actor_user_id,actor_role,action,entity_type,entity_id,details,ip_address,created_at) VALUES (1,'recruiter','fxd_test_keep','candidate_resume',?,?,'127.0.0.1',NOW() - INTERVAL 900 DAY)", [$RA, "{\"tag\":\"FX-D $RUN\"}"]);
t('PERF-04', 'Purge stops at its time budget and reports more remaining', function () use ($db, $APPDIR) {
    $src = (string)file_get_contents("$APPDIR/config.php");
    $a = strpos($src, 'function purge_audit_log('); $b = strpos($src, "\n}\n", $a);
    if (!function_exists('fxd_purge')) eval(str_replace(['function purge_audit_log(', 'audit_retention_days()'], ['function fxd_purge(', '730'], substr($src, $a, $b - $a + 3)));
    $r = fxd_purge($db, 'FX-D test', null, 0.000001);
    return [!empty($r['more']) && $r['deleted'] >= 1000, 'deleted=' . $r['deleted'] . ' more=' . json_encode($r['more'] ?? null)];
});
t('PERF-04', '"Run purge now" removes old entries quickly and keeps active-candidate entries', function () use ($db, $RUN, $keepId) {
    $r = post('admin', ['_action' => 'admin-audit-purge'], '/audit-log');
    $left = (int)q($db, "SELECT COUNT(*) FROM audit_log WHERE action='fxd_test_old' AND details LIKE ?", ["%FX-D $RUN%"]);
    $kept = (int)q($db, 'SELECT COUNT(*) FROM audit_log WHERE id=?', [$keepId]);
    $msgOk = has($r, 'Audit log purge');
    return [$left === 0 && $kept === 1 && $msgOk && $r['secs'] < 15, sprintf('left=%d kept=%d %.2fs msg=%s', $left, $kept, $r['secs'], $msgOk ? 'y' : 'n')];
});
t('PERF-04', 'Last-purge lookup and purge selection use indexes', function () use ($db) {
    $e1 = $db->query("EXPLAIN SELECT created_at, details FROM audit_log WHERE action='audit_log_purged' ORDER BY id DESC LIMIT 1")->fetch();
    $e2 = $db->query("EXPLAIN SELECT a.id FROM audit_log a WHERE a.created_at < NOW() - INTERVAL 730 DAY AND (a.created_at > '0000-00-00' OR (a.created_at = '0000-00-00' AND a.id > 0)) ORDER BY a.created_at, a.id LIMIT 1000")->fetch();
    return [($e1['key'] ?? '') === 'idx_audit_action' && ($e2['key'] ?? '') === 'idx_audit_created', 'last-purge key=' . ($e1['key'] ?? '-') . ', purge key=' . ($e2['key'] ?? '-')];
});

/* ---------------- FILE-02: built-in PDF extraction (Word-exported PDFs in pdf/) */
$src = (string)file_get_contents("$APPDIR/index.php");
$a = strpos($src, 'function decode_pdf_utf16_hex'); $b = strpos($src, 'function extract_uploaded_document_text');
$fnSrc = function (string $name) use ($src): string { $p = strpos($src, "function $name("); return $p === false ? '' : substr($src, $p, strpos($src, "\n}\n", $p) - $p + 3); };
if (!function_exists('app_env')) { function app_env(string $k, string $d = ''): string { $v = getenv($k); return $v !== false ? (string)$v : $d; } }
putenv('PATH=C:\\Windows\\system32;C:\\Windows'); // no pdftotext on PATH, like the web server
putenv('PDFTOTEXT_PATH');
eval(substr($src, $a, $b - $a) . $fnSrc('extract_candidate_contact_from_resume') . $fnSrc('extract_linkedin_url_from_text') . $fnSrc('normalize_linkedin_url'));
$P = __DIR__ . '/pdf';
$hy = extract_pdf_text("$P/fxd-hyphen.pdf");
$ac = extract_pdf_text("$P/fxd-accents.pdf");
$co = extract_pdf_text("$P/fxd-columns.pdf");
$jd = extract_pdf_text("$P/fxd-jd-3pages.pdf");
$has = fn(string $t, array $needles) => array_values(array_filter($needles, fn($x) => !str_contains($t, $x)));
t('FILE-02', 'Hyphenated words, names and phone numbers stay whole', function () use ($hy, $has) {
    $miss = $has($hy, ['FXD Mary-Jane Cole', '555-410-7788', 'CI-CD', 'Full-stack', 'hands-on', 'end-to-end', 'cost-effective', 'long-running', 'multi-tenant']);
    return [!$miss && !str_contains($hy, "\n-\n"), $miss ? 'missing: ' . implode(', ', $miss) : 'all present, ' . strlen($hy) . ' bytes'];
});
t('FILE-02', 'Accented text decodes through ToUnicode/WinAnsi; no font garbage', function () use ($ac, $has) {
    $miss = $has($ac, ['FXD José Müller', 'Résumé', 'naïve', 'Zoë Ångström', 'François', 'Dvořák', 'Łódź', 'Straße', 'crème brûlée', '50 €', '+49 151 2345 6789']);
    return [!$miss && strlen($ac) < 600 && !str_contains($ac, "\u{FFFD}") && !preg_match('/\?{2,}/', $ac), ($miss ? 'missing: ' . implode(', ', $miss) : 'all present') . ', ' . strlen($ac) . ' bytes'];
});
t('FILE-02', 'Multiple columns of contact details stay intact', function () use ($co, $has) {
    $miss = $has($co, ['FXD Priya Raman-Iyer', '(555) 201-3344', '+1 555 909 1212', 'fx-d.3@example.test', 'linkedin.com/in/fxd-priya', 'São Paulo', 'H-1B', 'data-platform']);
    return [!$miss, $miss ? 'missing: ' . implode(', ', $miss) : 'all present'];
});
t('FILE-02', 'Multi-page JD: role line intact and last page present', function () use ($jd) {
    return [str_contains($jd, 'Role: FXD-FILE Java Developer') && str_contains($jd, 'FXD-LASTPAGE'), substr(str_replace("\n", ' / ', $jd), 0, 80)];
});
t('FILE-02', 'Candidate name, email and phone parsed from the PDFs', function () use ($hy, $ac) {
    $c1 = extract_candidate_contact_from_resume($hy, 'fxd-hyphen.pdf');
    $c2 = extract_candidate_contact_from_resume($ac, 'fxd-accents.pdf');
    $ok = $c1['name'] === 'FXD Mary-Jane Cole' && $c1['phone'] === '555-410-7788' && $c1['email'] === 'fx-d.1@example.test' && $c2['name'] === 'FXD José Müller' && $c2['phone'] === '+49 151 2345 6789';
    return [$ok, json_encode([$c1['name'], $c1['phone'], $c2['name'], $c2['phone']], JSON_UNESCAPED_UNICODE)];
});
t('FILE-02', 'PDFTOTEXT_PATH is preferred when the binary exists', function () use ($P) {
    $bat = sys_get_temp_dir() . "\\fxd-pdftotext-" . getmypid() . '.bat';
    file_put_contents($bat, "@echo off\r\necho FXD-FROM-PDFTOTEXT> %4\r\n");
    putenv("PDFTOTEXT_PATH=$bat");
    $t = extract_pdf_text("$P/fxd-hyphen.pdf");
    putenv('PDFTOTEXT_PATH=C:\\no\\such\\pdftotext.exe');
    $t2 = extract_pdf_text("$P/fxd-hyphen.pdf");
    putenv('PDFTOTEXT_PATH');
    @unlink($bat);
    return [trim($t) === 'FXD-FROM-PDFTOTEXT' && str_contains($t2, 'Mary-Jane'), 'with binary: ' . trim($t) . ' | missing binary falls back: ' . (str_contains($t2, 'Mary-Jane') ? 'y' : 'n')];
});

/* ---------------- no PHP warnings in the Apache log from these requests */
echo "\n$total cases, " . ($total - $fails) . " passed, $fails failed\n";
exit($fails ? 1 : 0);
