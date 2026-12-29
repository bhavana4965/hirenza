<?php
/**
 * Group I tests (PERF-03, PERF-05, PERF-06/D-FU, FILE-03, FILE-04, FILE-06, ADM-03/AM-13/REC-19, A-FU, B-FU2).
 * Usage: php tests.php <BASE_URL> <DB_NAME>
 * Creates its own tagged fixtures (tag FXIT + random letters, emails <tag>.<n>@example.test) and removes them at the end.
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
if ($argc < 3) { fwrite(STDERR, "Usage: php tests.php <BASE_URL> <DB_NAME>\n"); exit(2); }
$BASE = rtrim($argv[1], '/');
$DBN = $argv[2];
$db = new PDO('mysql:host=localhost;dbname=' . $DBN . ';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
$rnd = ''; for ($i = 0; $i < 4; $i++) $rnd .= $letters[random_int(0, strlen($letters) - 1)];
$TAG = 'FXIT' . $rnd;                 // e.g. FXITQWKZ
$TAGW = ucfirst(strtolower($TAG));   // e.g. Fxitqwkz (usable as a surname)
$TMP = sys_get_temp_dir() . '/fxit_' . strtolower($rnd);
@mkdir($TMP);

$results = [];
function check(string $id, string $title, bool $ok, string $actual): void {
    global $results;
    $results[] = $ok;
    echo ($ok ? 'PASS' : 'FAIL') . " $id $title | " . str_replace(["\r", "\n"], ' ', $actual) . "\n";
}
function q(string $sql, array $p = []): array { global $db; $s = $db->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function q1(string $sql, array $p = []) { global $db; $s = $db->prepare($sql); $s->execute($p); return $s->fetchColumn(); }
function has_col(string $t, string $c): bool { global $db; return (bool)$db->query("SHOW COLUMNS FROM `$t` LIKE " . $db->quote($c))->fetch(); }
function has_idx(string $t, string $i): bool { global $db; return (bool)$db->query("SHOW INDEX FROM `$t` WHERE Key_name=" . $db->quote($i))->fetch(); }

/* ---------- sessions ---------- */
$SESS = [];
function login(int $uid): string {
    global $db, $SESS, $TAG;
    if (isset($SESS[$uid])) return $SESS[$uid];
    $u = q('SELECT * FROM users WHERE id=?', [$uid])[0] ?? null;
    if (!$u) throw new RuntimeException("user $uid missing");
    $sid = strtolower('fxit' . substr(md5($TAG . $uid . microtime()), 0, 20));
    $s = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']],
        'csrf' => 'csrf' . $sid, 'last_activity' => time(), '_sla_last_run' => time() + 3600];
    if (array_key_exists('session_version', $u)) $s['session_version'] = (int)$u['session_version'];
    $out = ''; foreach ($s as $k => $v) $out .= $k . '|' . serialize($v);
    file_put_contents('C:/xampp/tmp/sess_' . $sid, $out);
    return $SESS[$uid] = $sid;
}
function req(int $uid, string $method, string $path, array $post = [], bool $follow = true): array {
    global $BASE;
    $sid = login($uid);
    $ch = curl_init($BASE . '/' . ltrim($path, '/'));
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_TIMEOUT => 300, CURLOPT_COOKIE => 'PHPSESSID=' . $sid, CURLOPT_HEADER => false];
    if ($method === 'POST') {
        $post['_csrf'] = 'csrf' . $sid;
        $hasFile = false; foreach ($post as $v) if ($v instanceof CURLFile) $hasFile = true;
        $opt[CURLOPT_POST] = true;
        $opt[CURLOPT_POSTFIELDS] = $hasFile ? $post : http_build_query($post);
    }
    curl_setopt_array($ch, $opt);
    $t0 = microtime(true);
    $body = (string)curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return ['code' => (int)$info['http_code'], 'body' => $body, 'url' => (string)$info['url'], 'redirect' => (string)($info['redirect_url'] ?? ''), 't' => microtime(true) - $t0];
}
function php_err(string $body): bool { return (bool)preg_match('/(Fatal error|Warning|Notice|Deprecated|Parse error)<\/b>:|Uncaught (Error|Exception)/', $body); }
function rows_with(string $body, string $needle): int { return substr_count($body, $needle); }

$ADMIN = 657; $AM_P = 70; $AM_Q = 698; $REC_P = 1; $REC_Q = 699;
foreach ([$ADMIN, $AM_P, $AM_Q, $REC_P, $REC_Q] as $u) if (!q1('SELECT id FROM users WHERE id=?', [$u])) { fwrite(STDERR, "Missing account $u\n"); exit(2); }

/* ---------- fixtures ---------- */
$created = ['jobs' => [], 'gens' => [], 'reports' => [], 'resumes' => [], 'notifs' => [], 'users' => []];
$jdText = "Role: PHP Developer\nWe need a PHP Developer with PHP, Laravel, MySQL, REST APIs, JavaScript, Git and Docker experience.\nResponsibilities: build PHP web applications, write unit tests, review code.";
function make_job(int $am, string $org, string $role, string $text, array $assignees): int {
    global $db, $created, $TAG;
    $db->prepare("INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status,created_at) VALUES (?,?,?,?,?,?,?,'High','30 Days','Full-Time',2,'Open',NOW())")
        ->execute([$am, $org, strtolower($TAG) . '-jd.txt', $role, $TAG . ' Client', $TAG . '-' . (count($created['jobs']) + 1), $text]);
    $jid = (int)$db->lastInsertId();
    foreach ($assignees as $r) $db->prepare('INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,assigned_at,due_at) VALUES (?,?,?,NOW(),DATE_ADD(NOW(), INTERVAL 7 DAY))')->execute([$jid, $r, $am]);
    $created['jobs'][] = $jid;
    return $jid;
}
/* ---------- files for upload ---------- */
$goodText = "Avery {$TAGW}\nEmail: " . strtolower($TAG) . ".1@example.test\nPhone: +1 555 010 2233\nPHP Developer\nSkills: PHP, Laravel, MySQL, REST APIs, JavaScript, Git, Docker\nExperience: 6 years building PHP web applications with Laravel and MySQL. Wrote unit tests and reviewed code.";
$noNameText = "PROFESSIONAL SUMMARY:\n- 5 years of experience as a PHP developer (Laravel, MySQL, REST APIs, Git, Docker).\n- e-mail: " . strtolower($TAG) . ".2@example.test\n- built PHP web applications and wrote unit tests; reviewed code daily.";
$bigText = "Blake {$TAGW}\nEmail: " . strtolower($TAG) . ".3@example.test\nPHP Developer\nSkills: PHP, Laravel, MySQL, REST APIs, Git, Docker\n" . str_repeat("Built PHP web applications with Laravel and MySQL, wrote unit tests and reviewed code. ", 3500);
$F = [
    'good' => ["Avery_{$TAGW}_Resume.txt", $goodText],
    'dup' => ["Avery_{$TAGW}_Resume_copy.txt", $goodText],
    'noname' => ["Zelda_Quartz_{$TAGW}_Resume.txt", $noNameText],
    'empty' => ["empty_{$TAGW}.txt", ''],
    'wrong' => ["photo_{$TAGW}.png", "\x89PNG\r\n\x1a\nnot really an image"],
    'big' => ["Blake_{$TAGW}_Resume.txt", $bigText],
];
foreach ($F as $k => [$fn, $content]) file_put_contents("$TMP/$fn", $content);
function cf(string $k): CURLFile { global $F, $TMP; [$fn] = $F[$k]; return new CURLFile("$TMP/$fn", 'text/plain', $fn); }

try {
$JOB = make_job($AM_Q, 'Hirenza QA', 'PHP Developer', $jdText, [$REC_Q]);
$JOB_P = make_job($AM_P, 'Pamten', 'PHP Developer', $jdText, [$REC_Q]); // other organisation's job, also assigned to the QA recruiter (A-FU)
$JOB_U = make_job($AM_Q, 'Hirenza QA', 'QA Analyst ' . $TAGW, "Role: QA Analyst\nManual and automated testing.", []); // not assigned to anyone (Group F shows these as "Not assigned")
// 55 notifications for the Admin (Group H added the Admin Notifications page; it must be paged, once)
for ($n = 1; $n <= 55; $n++) {
    $db->prepare("INSERT INTO recruiter_notifications (user_id,type,title,message,is_read,created_at) VALUES (?,'offer_declined',?,?,0,NOW())")
        ->execute([$ADMIN, $TAG . ' admin notice', $TAG . '-adm-' . $n . '-end']);
    $created['notifs'][] = (int)$db->lastInsertId();
}

// 55 evaluation reports on the QA job (paging), the last one submitted late (B-FU2).
$hasLate = has_col('candidate_evaluation_reports', 'submitted_late');
for ($n = 1; $n <= 55; $n++) {
    $db->prepare("INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions,created_at) VALUES (?,?,5,'Medium','MCQ','[]',NOW())")->execute([$JOB, $REC_Q]);
    $gid = (int)$db->lastInsertId(); $created['gens'][] = $gid;
    $name = 'Report ' . $TAGW . ' ' . sprintf('%02d', $n);
    $db->prepare("INSERT INTO candidate_evaluation_reports (assessment_generation_id,candidate_name,candidate_answers,evaluations,total_score,max_score,job_knowledge_match,submitted_by_user_id,created_at) VALUES (?,?,'[]','[]',7,10,70,?,DATE_SUB(NOW(), INTERVAL ? SECOND))")
        ->execute([$gid, $name, $REC_Q, 100 - $n]);
    $rid = (int)$db->lastInsertId(); $created['reports'][] = $rid;
    if ($n === 55 && $hasLate) $db->prepare('UPDATE candidate_evaluation_reports SET submitted_late=1 WHERE id=?')->execute([$rid]);
}
$LATE_NAME = 'Report ' . $TAGW . ' 55';
// 60 notifications for the QA recruiter (paging)
for ($n = 1; $n <= 60; $n++) {
    $db->prepare("INSERT INTO recruiter_notifications (user_id,type,title,message,candidate_name,job_title,is_read,created_at) VALUES (?,'candidate_selected',?,?,?,?,0,NOW())")
        ->execute([$REC_Q, $TAG . ' notice', $TAG . '-msg-' . $n . '-end', $TAG . ' Person', 'PHP Developer']);
    $created['notifs'][] = (int)$db->lastInsertId();
}
// two tagged users (User Management search)
for ($n = 1; $n <= 2; $n++) {
    $db->prepare("INSERT INTO users (email,hashed_password,full_name,organization_name,role,created_at) VALUES (?,?,?,?,'recruiter',NOW())")
        ->execute([strtolower($TAG) . ".$n@example.test", password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), "User $TAGW $n", 'Hirenza QA']);
    $created['users'][] = (int)$db->lastInsertId();
}
// 54 resumes on the QA job (Job Match list paging) with a stored match result each.
$fpCol = has_col('job_match_results', 'input_fingerprint');
for ($n = 1; $n <= 54; $n++) {
    $db->prepare("INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,is_bulk_upload,screening_status,assessment_status,is_deleted_from_match,created_at) VALUES (?,?,?,?,?,?,1,'Pending','Pending',0,DATE_SUB(NOW(), INTERVAL ? MINUTE))")
        ->execute([$JOB, $REC_Q, 'Listed ' . $TAGW . ' ' . sprintf('%02d', $n), strtolower($TAG) . '.l' . $n . '@example.test', "listed-$n.txt", "Listed candidate\nPHP Developer with PHP, Laravel and MySQL.", 200 + $n]);
    $crid = (int)$db->lastInsertId(); $created['resumes'][] = $crid;
    $db->prepare('INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,linkedin_penalty,matched_skills,skill_gaps,created_at) VALUES (?,?,?,?,0,\'["PHP"]\',\'[]\',NOW())')->execute([$JOB, $crid, 60 + ($n % 30), 60 + ($n % 30)]);
}

    /* ===== ADM-03 / AM-13 / REC-19: responsive stylesheet and labelled mobile menu ===== */
    foreach ([[$ADMIN, 'admin-dashboard', 'ADM-03'], [$AM_Q, 'dashboard', 'AM-13'], [$REC_Q, 'dashboard', 'REC-19']] as [$u, $route, $id]) {
        $r = req($u, 'GET', $route);
        $ok = $r['code'] === 200 && strpos($r['body'], 'css/responsive.css?v=') !== false && strpos($r['body'], 'sb-mobile-open') !== false && !php_err($r['body']);
        check($id, "$route loads the responsive stylesheet and the mobile menu toggle", $ok, "HTTP {$r['code']}, css link " . (strpos($r['body'], 'css/responsive.css') !== false ? 'yes' : 'no'));
    }
    $css = @file_get_contents($BASE . '/css/responsive.css');
    $ok = $css !== false && strpos($css, '@media (max-width: 720px)') !== false && strpos($css, 'body.sb-mobile-open .v3 .sb .sb-i span:not(.nav-icon) { display: inline; }') !== false && strpos($css, 'body.sidebar-collapsed .hz-root.ap.v3 { grid-template-columns: minmax(0, 1fr); }') !== false;
    check('ADM-03b', 'responsive.css shows menu labels on phones and keeps tables inside their containers', $ok && strpos($css, '.v3 .tw, .v3 .hz-table-wrap { max-width: 100%; overflow-x: auto;') !== false, $css === false ? 'not served' : strlen($css) . ' bytes');
    $ok = $css !== false && strpos($css, '.v3 .qrow > .row { flex-wrap: wrap !important; }') !== false;
    check('AM-13b', 'notification rows wrap their action buttons on phones', $ok, $ok ? 'rule present' : 'rule missing');

    /* ===== PERF-05: Executive Dashboard ===== */
    $idxOk = has_idx('candidate_evaluation_reports', 'idx_rep_exec') && has_idx('candidate_resumes', 'idx_cr_src_uploader') && has_idx('recruiter_notifications', 'idx_notif_user_list') && has_idx('candidate_evaluation_reports', 'idx_rep_people');
    $mig = (int)q1("SELECT COUNT(*) FROM schema_migrations WHERE version='2026_12_fix_i_v1'");
    check('PERF-05a', 'schema hook added the dashboard/list indexes and recorded 2026_12_fix_i_v1', $idxOk && $mig === 1, 'indexes ' . ($idxOk ? 'present' : 'missing') . ", migration rows $mig");
    req($ADMIN, 'GET', 'admin-dashboard');
    $r = req($ADMIN, 'GET', 'admin-dashboard');
    check('PERF-05b', 'Executive Dashboard (Admin) loads without errors in under 3 s', $r['code'] === 200 && !php_err($r['body']) && $r['t'] < 3.0 && strpos($r['body'], 'STRAIGHT_JOIN') === false, sprintf('HTTP %d in %.2f s', $r['code'], $r['t']));
    $r = req($AM_Q, 'GET', 'admin-dashboard');
    check('PERF-05c', 'Executive Dashboard (Account Manager) loads without errors', $r['code'] === 200 && !php_err($r['body']), sprintf('HTTP %d in %.2f s', $r['code'], $r['t']));

    /* ===== FILE-04 + FILE-03 + FILE-06: bulk upload ===== */
    req($REC_Q, 'GET', 'match?source_id=' . $JOB);
    $r = req($REC_Q, 'POST', 'match', ['_action' => 'save-resume', 'source_id' => (string)$JOB,
        'resume_file[0]' => cf('good'), 'resume_file[1]' => cf('dup'), 'resume_file[2]' => cf('noname'), 'resume_file[3]' => cf('empty'), 'resume_file[4]' => cf('wrong'), 'resume_file[5]' => cf('big')]);
    $b = $r['body'];
    $allListed = true; $missing = [];
    foreach ($F as $k => [$fn]) if (strpos($b, htmlspecialchars($fn, ENT_QUOTES)) === false) { $allListed = false; $missing[] = $k; }
    preg_match('/Upload summary: (\d+) saved, (\d+) skipped, (\d+) failed \((\d+) files?\)/', $b, $sm);
    check('FILE-04a', 'bulk upload summary lists every file', $r['code'] === 200 && $allListed && !php_err($b), $allListed ? 'all 6 files listed' : 'missing: ' . implode(',', $missing));
    check('FILE-04b', 'summary counts saved / skipped (duplicate) / failed', $sm && (int)$sm[1] === 3 && (int)$sm[2] === 1 && (int)$sm[3] === 2 && (int)$sm[4] === 6, $sm ? $sm[0] : 'no summary line');
    $hasReasons = stripos($b, 'Duplicate') !== false && (stripos($b, 'No readable text') !== false || stripos($b, 'is empty (0 bytes)') !== false) && stripos($b, 'Wrong file type') !== false;
    check('FILE-04c', 'each skipped/failed file shows its reason (duplicate, empty, wrong type)', $hasReasons, $hasReasons ? 'reasons shown' : 'reason text missing');
    $r2 = req($REC_Q, 'GET', 'match');
    check('FILE-04d', 'the summary is shown once (not repeated on the next page load)', strpos($r2['body'], 'hz-bulk-report') === false || strpos($r2['body'], htmlspecialchars($F['empty'][0])) === false, strpos($r2['body'], htmlspecialchars($F['empty'][0])) === false ? 'not repeated' : 'repeated');

    $up = q('SELECT id, candidate_name, filename, name_needs_review, LENGTH(resume_text) AS len, resume_text FROM candidate_resumes WHERE source_material_id=? AND filename NOT LIKE ? ORDER BY id', [$JOB, 'listed-%']);
    $byFile = []; foreach ($up as $u) { $byFile[$u['filename']] = $u; $created['resumes'][] = (int)$u['id']; }
    $good = $byFile[$F['good'][0]] ?? null; $nn = $byFile[$F['noname'][0]] ?? null; $big = $byFile[$F['big'][0]] ?? null;
    check('FILE-03a', 'a resume with a readable name keeps that name (legitimate path)', $good && $good['candidate_name'] === "Avery $TAGW" && (int)$good['name_needs_review'] === 0, $good ? 'name "' . $good['candidate_name'] . '", flag ' . $good['name_needs_review'] : 'not saved');
    check('FILE-03b', 'no name in resume: saved as "Name not found" and flagged, never the file name', $nn && $nn['candidate_name'] === 'Name not found' && (int)$nn['name_needs_review'] === 1 && stripos((string)$nn['candidate_name'], 'Zelda') === false, $nn ? 'name "' . $nn['candidate_name'] . '", flag ' . $nn['name_needs_review'] : 'not saved');
    check('FILE-06a', 'stored resume text is capped at 200 KB with a truncation note', $big && (int)$big['len'] <= 204800 + 200 && (int)$big['len'] > 200000 && strpos((string)$big['resume_text'], '[Text truncated') !== false && strpos($b, 'only the first 200 KB') !== false, $big ? 'stored ' . $big['len'] . ' bytes (source ' . strlen($bigText) . ')' : 'not saved');
    check('FILE-06b', 'a normal-size resume is stored in full', $good && (int)$good['len'] === strlen(trim($goodText)) || ($good && strpos((string)$good['resume_text'], 'reviewed code') !== false && strpos((string)$good['resume_text'], '[Text truncated') === false), $good ? 'stored ' . $good['len'] . ' bytes' : 'not saved');

    // single (pasted) upload without a name
    $r = req($REC_Q, 'POST', 'match', ['_action' => 'save-resume', 'source_id' => (string)$JOB, 'resume_text' => str_replace('.2@', '.4@', $noNameText)]);
    $single = q("SELECT id, candidate_name, name_needs_review FROM candidate_resumes WHERE source_material_id=? AND candidate_email=?", [$JOB, strtolower($TAG) . '.4@example.test']);
    foreach ($single as $s) $created['resumes'][] = (int)$s['id'];
    check('FILE-03c', 'single pasted resume without a name is saved as "Name not found" and flagged', $single && $single[0]['candidate_name'] === 'Name not found' && (int)$single[0]['name_needs_review'] === 1 && !php_err($r['body']), $single ? 'name "' . $single[0]['candidate_name'] . '"' : 'not saved (HTTP ' . $r['code'] . ')');

    $r = req($REC_Q, 'GET', 'match?source_id=' . $JOB); $r = req($REC_Q, 'GET', 'match?ms_q=' . urlencode('Name not found'));
    check('FILE-03d', 'Job Match shows the "Name not found" flag with an edit form', strpos($r['body'], 'Name not found in resume') !== false && strpos($r['body'], 'update-candidate-name') !== false, strpos($r['body'], 'Name not found in resume') !== false ? 'flag shown' : 'flag missing');
    if ($nn) {
        $r = req($REC_P, 'POST', 'match', ['_action' => 'update-candidate-name', 'resume_id' => (string)$nn['id'], 'candidate_name' => 'Intruder Name', 'return_to' => 'match']);
        $after = q1('SELECT candidate_name FROM candidate_resumes WHERE id=?', [$nn['id']]);
        check('FILE-03e', 'another organisation\'s recruiter cannot rename the candidate', $after === 'Name not found', 'name now "' . $after . '"');
        req($REC_Q, 'POST', 'match', ['_action' => 'update-candidate-name', 'resume_id' => (string)$nn['id'], 'candidate_name' => '1', 'return_to' => 'match']);
        $after = q1('SELECT candidate_name FROM candidate_resumes WHERE id=?', [$nn['id']]);
        check('FILE-03f', 'an invalid name is rejected', $after === 'Name not found', 'name now "' . $after . '"');
        $r = req($REC_Q, 'POST', 'match', ['_action' => 'update-candidate-name', 'resume_id' => (string)$nn['id'], 'candidate_name' => "Zoe $TAGW", 'return_to' => 'match']);
        $row = q('SELECT candidate_name, name_needs_review FROM candidate_resumes WHERE id=?', [$nn['id']])[0];
        check('FILE-03g', 'the recruiter enters the name; the flag clears', $row['candidate_name'] === "Zoe $TAGW" && (int)$row['name_needs_review'] === 0 && $r['code'] === 200, 'name "' . $row['candidate_name'] . '", flag ' . $row['name_needs_review']);
    }

    /* ===== PERF-03: stored match result reused until the resume or JD changes ===== */
    if ($good) {
        $gid = (int)$good['id'];
        $cnt0 = (int)q1('SELECT COUNT(*) FROM job_match_results WHERE candidate_resume_id=?', [$gid]);
        $r = req($REC_Q, 'POST', 'match', ['_action' => 'analyze-match', 'resume_id' => (string)$gid, 'source_id' => (string)$JOB], false);
        $cnt1 = (int)q1('SELECT COUNT(*) FROM job_match_results WHERE candidate_resume_id=?', [$gid]);
        $fp = $fpCol ? (string)q1('SELECT input_fingerprint FROM job_match_results WHERE candidate_resume_id=? ORDER BY id DESC LIMIT 1', [$gid]) : '';
        check('PERF-03a', '"Analyse match" redirects back to Job Match (no re-post on refresh)', in_array($r['code'], [302, 303], true) && strpos($r['redirect'], 'match') !== false, "HTTP {$r['code']} -> {$r['redirect']}");
        $r = req($REC_Q, 'POST', 'match', ['_action' => 'analyze-match', 'resume_id' => (string)$gid, 'source_id' => (string)$JOB]);
        $cnt2 = (int)q1('SELECT COUNT(*) FROM job_match_results WHERE candidate_resume_id=?', [$gid]);
        check('PERF-03b', 'unchanged resume + JD: the stored result is reused (no new scoring row)', strlen($fp) === 40 && $cnt2 === $cnt1 && strpos($r['body'], 'stored result was used') !== false, "rows $cnt0 -> $cnt1 -> $cnt2, fingerprint " . (strlen($fp) === 40 ? 'stored' : 'missing'));
        $db->prepare('UPDATE candidate_resumes SET resume_text=CONCAT(resume_text, ?) WHERE id=?')->execute(["\nAlso: Symfony and Redis.", $gid]);
        req($REC_Q, 'POST', 'match', ['_action' => 'analyze-match', 'resume_id' => (string)$gid, 'source_id' => (string)$JOB]);
        $cnt3 = (int)q1('SELECT COUNT(*) FROM job_match_results WHERE candidate_resume_id=?', [$gid]);
        check('PERF-03c', 'resume text changed: only that resume is rescored', $cnt3 === $cnt2 + 1, "rows $cnt2 -> $cnt3");
        $db->prepare('UPDATE jd_uploads SET extracted_text=CONCAT(extracted_text, ?) WHERE id=?')->execute(["\nNice to have: Symfony.", $JOB]);
        req($REC_Q, 'POST', 'match', ['_action' => 'analyze-match', 'resume_id' => (string)$gid, 'source_id' => (string)$JOB]);
        $cnt4 = (int)q1('SELECT COUNT(*) FROM job_match_results WHERE candidate_resume_id=?', [$gid]);
        check('PERF-03d', 'job description changed: the resume is rescored', $cnt4 === $cnt3 + 1, "rows $cnt3 -> $cnt4");
    }
    $r = req($REC_Q, 'GET', 'match?source_id=' . $JOB); // selects the job, then redirects to /match
    $rowsShown = preg_match_all('/<tr class="match-summary-row"(?![^>]*display:\s*none)/', $r['body']);
    $totalRows = (int)q1('SELECT COUNT(*) FROM candidate_resumes WHERE source_material_id=? AND COALESCE(is_deleted_from_match,0)=0', [$JOB]);
    check('PERF-03e', 'Job Match list is paged (at most 50 rows) with page links', $r['code'] === 200 && $rowsShown > 0 && $rowsShown <= 50 && strpos($r['body'], 'class="hz-pager"') !== false && !php_err($r['body']), "$rowsShown rows shown of $totalRows");
    $r2 = req($REC_Q, 'GET', 'match?ms_p=2');
    $rows2 = preg_match_all('/<tr class="match-summary-row"(?![^>]*display:\s*none)/', $r2['body']);
    preg_match('/<tr class="match-summary-row"[^>]*data-search="([^"]*)"/', $r['body'], $f1); preg_match('/<tr class="match-summary-row"[^>]*data-search="([^"]*)"/', $r2['body'], $f2);
    check('PERF-03f', 'page 2 of the Job Match list shows different rows', $rows2 >= 1 && $rows2 <= 50 && ($f1[1] ?? 'a') !== ($f2[1] ?? 'a'), "$rows2 rows on page 2");
    $r3 = req($REC_Q, 'GET', 'match?ms_q=' . urlencode("Listed $TAGW 07"));
    $rows3 = preg_match_all('/<tr class="match-summary-row"(?![^>]*display:\s*none)/', $r3['body']);
    check('PERF-03g', 'server-side search on the Job Match list finds a row on any page', $rows3 === 1 && strpos($r3['body'], "Listed $TAGW 07") !== false, "$rows3 row(s)");
    check('PERF-03h', 'past-resume picker is no longer embedded in the Job Match page', strpos($r['body'], 'id="pastResumesPickerHost"') !== false, strpos($r['body'], 'pastResumesPickerHost') !== false ? 'loaded on demand' : 'host missing');
    $r = req($REC_Q, 'POST', 'match', ['_action' => 'past-resumes-picker']);
    $j = json_decode($r['body'], true);
    check('PERF-03i', 'past-resume picker loads on demand as JSON', is_array($j) && !empty($j['ok']) && isset($j['html'], $j['map']), is_array($j) ? 'ok, ' . (int)($j['count'] ?? 0) . ' profiles' : 'not JSON (HTTP ' . $r['code'] . ')');
    $r = req($ADMIN, 'POST', 'match', ['_action' => 'past-resumes-picker']);
    $j = json_decode($r['body'], true);
    check('PERF-03j', 'past-resume picker refuses roles that cannot use it (Admin)', is_array($j) && empty($j['ok']), is_array($j) ? 'refused' : 'HTTP ' . $r['code']);

    /* ===== PERF-06 / D-FU: server-side paging of long lists ===== */
    $r = req($ADMIN, 'GET', 'reports?rep_q=' . urlencode($TAGW));
    $n1 = preg_match_all('/Report ' . $TAGW . ' \d\d/', $r['body']);
    check('PERF-06a', 'Admin Evaluation Reports: search runs on the server and pages 50 at a time', $r['code'] === 200 && $n1 === 50 && strpos($r['body'], 'of 55') !== false && !php_err($r['body']), "$n1 rows on page 1");
    $r = req($ADMIN, 'GET', 'reports?rep_q=' . urlencode($TAGW) . '&rep_p=2');
    $n2 = preg_match_all('/Report ' . $TAGW . ' \d\d/', $r['body']);
    check('PERF-06b', 'Admin Evaluation Reports page 2 shows the rest', $n2 === 5, "$n2 rows on page 2");
    $r = req($ADMIN, 'GET', 'reports');
    $trs = substr_count($r['body'], '<tr');
    $total = (int)q1('SELECT COUNT(*) FROM candidate_evaluation_reports');
    check('PERF-06c', 'Admin Evaluation Reports without a search shows at most 50 rows', $r['code'] === 200 && $trs <= 52 + 2 && ($total <= 50 || strpos($r['body'], 'class="hz-pager"') !== false), "$trs table rows, $total reports in DB");
    $r = req($REC_Q, 'GET', 'reports?rep_q=' . urlencode($TAGW));
    preg_match_all('/Report ' . $TAGW . ' \d\d/', $r['body'], $mm); $n1 = count(array_unique($mm[0]));
    check('PERF-06d', 'Recruiter Evaluation Reports are paged too', $r['code'] === 200 && $n1 === 50 && !php_err($r['body']), "$n1 rows on page 1");
    $r = req($AM_Q, 'GET', 'reports?rep_q=' . urlencode($TAGW) . '&rep_p=2');
    $n2 = preg_match_all('/Report ' . $TAGW . ' \d\d/', $r['body']);
    check('PERF-06e', 'Account Manager Evaluation Reports page 2', $r['code'] === 200 && $n2 === 5 && !php_err($r['body']), "$n2 rows on page 2");
    $r = req($REC_Q, 'GET', 'notifications');
    preg_match_all('/' . $TAG . '-msg-(\d+)-end/', $r['body'], $m1);
    $p1 = count(array_unique($m1[1]));
    $r2 = req($REC_Q, 'GET', 'notifications?page=2');
    preg_match_all('/' . $TAG . '-msg-(\d+)-end/', $r2['body'], $m2);
    $p2 = count(array_unique($m2[1]));
    check('PERF-06f', 'Notifications are paged 50 per page with page links', $r['code'] === 200 && $p1 === 50 && $p2 >= 10 && !array_intersect(array_unique($m1[1]), array_unique($m2[1])) && strpos($r['body'], 'class="hz-pager"') !== false, "page 1: $p1, page 2: $p2 of 60 tagged");
    $r = req($ADMIN, 'GET', 'user-management?um_q=' . urlencode($TAGW));
    $nu = preg_match_all('/User ' . $TAGW . ' \d/', $r['body']);
    check('PERF-06g', 'User Management search runs on the server', $r['code'] === 200 && $nu >= 2 && !php_err($r['body']), "$nu matching users");
    $r = req($ADMIN, 'GET', 'opportunities?opp_q=' . urlencode($TAG . ' Client'));
    check('PERF-06h', 'Opportunities list keeps working with a server-side search', $r['code'] === 200 && strpos($r['body'], $TAG . ' Client') !== false && !php_err($r['body']), strpos($r['body'], $TAG . ' Client') !== false ? 'job found' : 'job missing');
    $r = req($ADMIN, 'GET', 'closed-candidates');
    $trs = substr_count($r['body'], '<tr');
    check('PERF-06i', 'Closed Candidates shows at most 50 rows per page', $r['code'] === 200 && $trs <= 54 && !php_err($r['body']), "$trs table rows");
    check('PERF-06k', 'Closed Candidates keeps the "Disqualified candidates" section, with its own table', strpos($r['body'], 'Disqualified candidates') !== false && strpos($r['body'], 'id="disqualifiedCandidates"') !== false, strpos($r['body'], 'Disqualified candidates') !== false ? 'section present' : 'section missing');
    $r = req($ADMIN, 'GET', 'notifications');
    preg_match_all('/' . $TAG . '-adm-(\d+)-end/', $r['body'], $ma);
    $r2 = req($ADMIN, 'GET', 'notifications?page=2');
    preg_match_all('/' . $TAG . '-adm-(\d+)-end/', $r2['body'], $mb);
    check('PERF-06l', 'Admin Notifications are paged once (50 + the rest on page 2)', $r['code'] === 200 && count(array_unique($ma[1])) === 50 && count(array_unique($mb[1])) >= 5 && substr_count($r['body'], 'class="hz-pager"') === 1 && !php_err($r['body']), 'page 1: ' . count(array_unique($ma[1])) . ', page 2: ' . count(array_unique($mb[1])) . ', pagers ' . substr_count($r['body'], 'class="hz-pager"'));
    $r = req($AM_Q, 'GET', 'opportunities?opp_q=' . urlencode('QA Analyst ' . $TAGW));
    check('PERF-06m', 'Opportunities search still shows unassigned jobs as "Not assigned"', $r['code'] === 200 && strpos($r['body'], 'QA Analyst ' . $TAGW) !== false && strpos($r['body'], 'Not assigned') !== false, strpos($r['body'], 'QA Analyst ' . $TAGW) !== false ? (strpos($r['body'], 'Not assigned') !== false ? 'shown as Not assigned' : 'job shown, no badge') : 'job missing');
    $r = req($REC_Q, 'GET', 'dashboard?cq=' . urlencode($TAGW));
    check('D-FU', 'Recruiter dashboard Qualified/Rejected lists: server-side search and paging', $r['code'] === 200 && strpos($r['body'], 'name="cq"') !== false && !php_err($r['body']), strpos($r['body'], 'name="cq"') !== false ? 'search form present' : 'search form missing');
    $r = req($REC_Q, 'GET', 'submitted-resumes');
    check('PERF-06j', 'Submitted Resumes page still loads', $r['code'] === 200 && !php_err($r['body']), "HTTP {$r['code']}");

    /* ===== B-FU2: "Submitted late" badge on the Admin list ===== */
    if ($hasLate) {
        $r = req($ADMIN, 'GET', 'reports?rep_q=' . urlencode($LATE_NAME));
        $okLate = (bool)preg_match('/' . preg_quote($LATE_NAME, '/') . '<\/strong>\s*<span class="badge"[^>]*>Submitted late<\/span>/', $r['body']);
        check('B-FU2a', 'Admin Evaluation Report list shows "Submitted late"', $okLate, $okLate ? 'badge shown' : 'badge missing');
        $r = req($ADMIN, 'GET', 'reports?rep_q=' . urlencode('Report ' . $TAGW . ' 01'));
        $okNo = strpos($r['body'], 'Report ' . $TAGW . ' 01') !== false && !preg_match('/Report ' . $TAGW . ' 01<\/strong>\s*<span class="badge"[^>]*>Submitted late/', $r['body']);
        check('B-FU2b', 'on-time reports have no late badge', $okNo, $okNo ? 'no badge' : 'unexpected badge');
    } else {
        check('B-FU2a', 'Admin Evaluation Report list shows "Submitted late"', false, 'submitted_late column missing (Group B schema not present)');
    }

    /* ===== A-FU: Recruiters Directory counters limited to the viewer's organisation ===== */
    $recEmail = (string)q1('SELECT email FROM users WHERE id=?', [$REC_Q]);
    $cardCount = static function (string $html) use ($recEmail): ?int {
        $p = strpos($html, '>' . htmlspecialchars($recEmail, ENT_QUOTES) . '<');
        if ($p === false) return null;
        if (!preg_match('/Assigned JDs: <b>(\d+)<\/b>/', substr($html, $p, 3000), $m)) return null;
        return (int)$m[1];
    };
    $amC = $cardCount(req($AM_Q, 'GET', 'recruiters-list')['body']);
    $adC = $cardCount(req($ADMIN, 'GET', 'recruiters-list')['body']);
    $expAm = (int)q1('SELECT COUNT(*) FROM jd_assignments ja JOIN jd_uploads j ON j.id=ja.source_material_id WHERE ja.assigned_to_user_id=? AND j.user_id IN (SELECT id FROM users WHERE organization_name=?)', [$REC_Q, 'Hirenza QA']);
    $expAll = (int)q1('SELECT COUNT(*) FROM jd_assignments WHERE assigned_to_user_id=?', [$REC_Q]);
    check('A-FU-a', 'Account Manager sees only their organisation\'s jobs in the recruiter card', $amC !== null && $amC < $expAll && $amC <= $expAm, 'AM card ' . var_export($amC, true) . ", own-org $expAm, all $expAll");
    check('A-FU-b', 'Admin still sees all jobs in the recruiter card', $adC === $expAll, 'Admin card ' . var_export($adC, true) . ", all $expAll");

    /* ===== no PHP warnings on the main pages ===== */
    $bad = [];
    foreach ([[$ADMIN, 'reports'], [$ADMIN, 'user-management'], [$ADMIN, 'opportunities'], [$AM_Q, 'notifications'], [$AM_Q, 'opportunities'], [$REC_Q, 'dashboard'], [$REC_Q, 'closed-candidates']] as [$u, $p]) {
        $r = req($u, 'GET', $p);
        if ($r['code'] !== 200 || php_err($r['body'])) $bad[] = "$p({$r['code']})";
    }
    check('GEN-1', 'main list pages load without PHP warnings', !$bad, $bad ? implode(', ', $bad) : '7 pages OK');
} catch (Throwable $e) {
    check('GEN-X', 'test run completed', false, get_class($e) . ': ' . $e->getMessage());
} finally {
    /* ---------- cleanup ---------- */
    try {
        $ids = static fn(array $a): string => $a ? implode(',', array_map('intval', array_unique($a))) : '0';
        $resIds = array_merge($created['resumes'], array_map('intval', array_column(q('SELECT id FROM candidate_resumes WHERE source_material_id IN (' . $ids($created['jobs']) . ')'), 'id')));
        $db->exec('DELETE FROM job_match_results WHERE candidate_resume_id IN (' . $ids($resIds) . ') OR source_material_id IN (' . $ids($created['jobs']) . ')');
        $db->exec('DELETE FROM candidate_resumes WHERE id IN (' . $ids($resIds) . ')');
        $db->exec('DELETE FROM candidate_evaluation_reports WHERE id IN (' . $ids($created['reports']) . ')');
        $db->exec('DELETE FROM assessment_generations WHERE id IN (' . $ids($created['gens']) . ')');
        $db->exec('DELETE FROM recruiter_notifications WHERE id IN (' . $ids($created['notifs']) . ') OR title LIKE ' . $db->quote($TAG . '%'));
        $db->exec('DELETE FROM jd_assignments WHERE source_material_id IN (' . $ids($created['jobs']) . ')');
        $db->exec('DELETE FROM jd_uploads WHERE id IN (' . $ids($created['jobs']) . ')');
        $db->exec('DELETE FROM users WHERE id IN (' . $ids($created['users']) . ')');
    } catch (Throwable $e) { echo "note: cleanup incomplete: " . $e->getMessage() . "\n"; }
    foreach ($SESS as $sid) @unlink('C:/xampp/tmp/sess_' . $sid);
    foreach (glob("$TMP/*") ?: [] as $f) @unlink($f);
    @rmdir($TMP);
}
$pass = count(array_filter($results)); $fail = count($results) - $pass;
echo count($results) . " cases, $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
