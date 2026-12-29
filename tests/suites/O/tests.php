<?php
// Group O tests: FILE-09, FILE-10, FILE-11, FILE-12, FILE-13, BA-G7.
// Usage: php tests.php <BASE_URL> <DB_NAME>. Creates HZO-<run> fixtures (and test files under ./files), removes them, exits 1 on any FAIL.
error_reporting(E_ALL);
require __DIR__ . '/mkfiles.php';
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_fixo', '/');
$DBN = $argv[2] ?? 'hz_fixo';
if (strtolower($DBN) === 'talentassessmentdb') { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$db = new PDO('mysql:host=localhost;dbname=' . $DBN . ';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$RUN = substr(bin2hex(random_bytes(3)), 0, 6);
$TAG = 'HZO-' . $RUN;
const SESS_DIR = 'C:/xampp/tmp';
const ERRLOG = 'C:/xampp/apache/logs/error.log';
const ADMIN = 657; const AM = 70; const AM_QA = 698; const REC = 1; const REC_QA = 699;
$LOG0 = (int)@filesize(ERRLOG);
$APPDIR = 'C:/xampp/htdocs/' . basename((string)parse_url($BASE, PHP_URL_PATH));
$FDIR = __DIR__ . '/files';
if (!is_dir($FDIR)) mkdir($FDIR, 0777, true);

function ins(PDO $db, string $sql, array $p): int { $db->prepare($sql)->execute($p); return (int)$db->lastInsertId(); }
function q(PDO $db, string $sql, array $p = []) { $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
$SIDS = [];
function mksess(PDO $db, int $uid, string $sid, array $extra = []): void {
    global $SIDS;
    $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 'hzo-csrf-' . $sid, 'last_activity' => time()];
    if (array_key_exists('session_version', $u)) { $data['session_version'] = (int)$u['session_version']; }
    $data += $extra;
    $s = '';
    foreach ($data as $k => $v) $s .= $k . '|' . serialize($v);
    file_put_contents(SESS_DIR . '/sess_' . $sid, $s);
    $SIDS[] = $sid;
}
function req(string $method, string $path, ?string $sid, $body = null, array $headers = []): array {
    global $BASE;
    $ch = curl_init();
    $o = [CURLOPT_URL => $BASE . $path, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 180, CURLOPT_ENCODING => '', CURLOPT_HEADER => true];
    if ($sid) $o[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = $body; }
    if ($headers) $o[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $o);
    $raw = (string)curl_exec($ch);
    $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $blocks = preg_split("/\r\n\r\n(?=HTTP\/)/", trim(substr($raw, 0, $hs)));
    return ['code' => $code, 'head' => (string)end($blocks), 'body' => substr($raw, $hs)];
}
function get(string $sid, string $path): array { return req('GET', $path, $sid); }
function post(string $sid, array $data, string $path = '/dashboard'): array { return req('POST', $path, $sid, http_build_query($data + ['_csrf' => 'hzo-csrf-' . $sid])); }
/** Raw multipart POST: $fields name => value|list; $files list of [field, raw filename as the browser sends it, bytes, mime]. */
function mpost(string $sid, string $path, array $fields, array $files): array {
    $b = '----hzo' . bin2hex(random_bytes(8));
    $fields += ['_csrf' => 'hzo-csrf-' . $sid];
    $body = '';
    foreach ($fields as $k => $v) {
        foreach ((is_array($v) ? $v : [$v]) as $vv) {
            $body .= "--$b\r\nContent-Disposition: form-data; name=\"" . (is_array($v) ? $k . '[]' : $k) . "\"\r\n\r\n" . $vv . "\r\n";
        }
    }
    foreach ($files as [$field, $fname, $bytes, $mime]) {
        $body .= "--$b\r\nContent-Disposition: form-data; name=\"$field\"; filename=\"$fname\"\r\nContent-Type: $mime\r\n\r\n" . $bytes . "\r\n";
    }
    $body .= "--$b--\r\n";
    return req('POST', $path, $sid, $body, ['Content-Type: multipart/form-data; boundary=' . $b]);
}
function flash(string $body): string {
    if (preg_match('#role="status">.*?<span>(.*?)</span></div>#s', $body, $m) || preg_match('#<p class="(?:success|error|info)">(.*?)</p>#s', $body, $m)) return trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES));
    return '(no flash)';
}
function hdr(string $head, string $name): string { return preg_match('/^' . preg_quote($name, '/') . ':\s*(.*)$/mi', $head, $m) ? trim($m[1]) : ''; }
function csv_rows(string $body): array {
    $rows = [];
    $h = fopen('php://memory', 'r+'); fwrite($h, $body); rewind($h);
    while (($r = fgetcsv($h, 0, ',', '"', '\\')) !== false) $rows[] = $r;
    fclose($h);
    return $rows;
}
$results = [];
function t(string $id, string $title, callable $fn): void {
    global $results;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage() . ' @' . $e->getLine(); }
    $results[] = $ok;
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ' ' . $title . ' | ' . str_replace(["\n", "\r"], ' ', substr((string)$actual, 0, 320)) . "\n";
}

/* ------------------------------------------------------------ test files */
$F = [];
$F['good_pdf'] = hzo_text_pdf(hzo_resume_lines("$TAG Good Pdf", "hzo.1.$RUN@example.test"));
$F['image_pdf'] = hzo_image_pdf();
$F['enc_pdf'] = hzo_encrypted_pdf();
$F['png'] = hzo_png(3, 3);
$F['gif'] = hzo_gif();
$F['enc_docx'] = hzo_encrypted_docx();
$F['old_doc'] = hzo_old_doc();
$F['good_docx'] = hzo_docx(hzo_resume_lines("$TAG Good Docx", "hzo.2.$RUN@example.test"));
$bigLines = array_merge(hzo_resume_lines("$TAG Cut Pdf", "hzo.3.$RUN@example.test"), array_fill(0, 40, 'Java Spring Boot SQL REST microservices project work for the Example Systems platform team.'));
$full = hzo_text_pdf($bigLines);
$F['cut_pdf'] = substr($full, 0, (int)(strlen($full) * 0.6));
$F['noeof_pdf'] = str_replace("%%EOF\n", "\n", $full);
$ext = ['good_pdf' => 'pdf', 'image_pdf' => 'pdf', 'enc_pdf' => 'pdf', 'png' => 'png', 'gif' => 'gif', 'enc_docx' => 'docx', 'old_doc' => 'docx', 'good_docx' => 'docx', 'cut_pdf' => 'pdf', 'noeof_pdf' => 'pdf'];
foreach ($F as $k => $v) file_put_contents("$FDIR/$k." . $ext[$k], $v);
file_put_contents("$FDIR/empty.txt", '');
$jdPdf = hzo_text_pdf(['Senior Data Engineer', "Client $TAG", 'We need a Data Engineer with Python, Spark, Airflow, SQL and AWS. 5+ years of experience building data pipelines.', 'Responsibilities: design ETL pipelines, data models and dashboards.']);
file_put_contents("$FDIR/jd_good.pdf", $jdPdf);

/* ------------------------------------------------------------ fixtures */
$jdSql = 'INSERT INTO jd_uploads (user_id,organization_name,filename,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)';
$JDTXT = "Java Developer\nWe need a Java Developer with Spring Boot, Hibernate, SQL, REST APIs and microservices experience. 4+ years of Java.";
$JD = ins($db, $jdSql, [AM, 'Pamten', 'hzo.txt', "$TAG Java Developer", 'PamTen', "$TAG-A", $JDTXT, 'High', '30 Days', 'Full-Time', 3, 'Open']);
$JD2 = ins($db, $jdSql, [AM, 'Pamten', 'hzo2.txt', "$TAG Other Job", 'PamTen', "$TAG-B", 'Go developer', 'High', '30 Days', 'Full-Time', 1, 'Open']);
$JDQA = ins($db, $jdSql, [AM_QA, 'Hirenza QA', 'hzo3.txt', "$TAG QA Org Job", 'PamTen', "$TAG-C", 'Python developer', 'High', '30 Days', 'Full-Time', 1, 'Open']);
ins($db, 'INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)', [$JD, REC, AM]);
ins($db, 'INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 7 DAY)', [$JD2, REC, AM]);
$resSql = 'INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status,is_deleted_from_match,is_bulk_upload) VALUES (?,?,?,?,?,?,?,?,0,0)';
$R1 = ins($db, $resSql, [$JD, REC, "$TAG Match One", "hzo.m1.$RUN@example.test", 'm1.txt', 'Java Spring SQL', 'Shortlisted', 'Not Started']);
$R2 = ins($db, $resSql, [$JD, REC, "=HYPERLINK(\"x\") $TAG Match Two", "hzo.m2.$RUN@example.test", 'm2.txt', 'Java Spring', 'Pending', 'Pending']);
$R3 = ins($db, $resSql, [$JD2, REC, "$TAG Other Job Cand", "hzo.m3.$RUN@example.test", 'm3.txt', 'Go', 'Pending', 'Pending']);
$mSql = "INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,linkedin_penalty,score_breakdown,matched_skills,skill_gaps) VALUES (?,?,?,?,0,'{}','[]','[]')";
ins($db, $mSql, [$JD, $R1, 82, 82]); ins($db, $mSql, [$JD, $R2, 71, 71]); ins($db, $mSql, [$JD2, $R3, 75, 75]);
$genSql = "INSERT INTO assessment_generations (source_material_id,created_by_user_id,num_questions,difficulty,question_type,questions) VALUES (?,?,3,'Mid-Level','Mixed','{\"questions\":[]}')";
$G = ins($db, $genSql, [$JD, REC]);
$repSql = "INSERT INTO candidate_evaluation_reports (assessment_generation_id,candidate_name,candidate_answers,evaluations,total_score,max_score,job_knowledge_match,is_selected,submitted_by_user_id,onboarding_decision,closed_reason,closed_at) VALUES (?,?,'[]','[]',8,10,80,0,1,?,?,?)";
ins($db, $repSql, [$G, "$TAG Report One", 'pending', null, null]);
ins($db, $repSql, [$G, "$TAG Report Two", 'rejected', '=cmd|calc ' . $TAG, date('Y-m-d H:i:s')]);
ins($db, $repSql, [$G, "$TAG Report Three", 'rejected', "Not a fit $TAG", date('Y-m-d H:i:s')]);
ins($db, 'INSERT INTO clients (name, interviews_required, is_active) VALUES (?,1,1)', ["$TAG Zeta Acme"]);
ins($db, 'INSERT INTO clients (name, interviews_required, is_active) VALUES (?,0,0)', ["$TAG Zeta Beta"]);
for ($i = 1; $i <= 55; $i++) {
    ins($db, "INSERT INTO users (email,full_name,hashed_password,role,organization_name,is_active) VALUES (?,?,?,?,?,1)", ["hzo.u$i.$RUN@example.test", ($i === 1 ? '-' : '') . "$TAG User $i", 'x', $i % 2 ? 'recruiter' : 'hr', 'Pamten']);
}
$PROFILE0 = q($db, 'SELECT profile_image FROM users WHERE id=?', [REC_QA]);
$FULL0 = (string)q($db, 'SELECT full_name FROM users WHERE id=?', [REC_QA]);
$AUD0 = (int)q($db, 'SELECT COALESCE(MAX(id),0) FROM audit_log');
$JOBS0 = (int)q($db, 'SELECT COALESCE(MAX(id),0) FROM jd_uploads');
$S = [];
foreach (['rec', 'am', 'adm', 'amqa', 'recqa'] as $k) $S[$k] = 'hzo' . $RUN . $k . bin2hex(random_bytes(6));
mksess($db, REC, $S['rec'], ['source_id' => $JD, 'source_role' => "$TAG Java Developer"]);
mksess($db, AM, $S['am']);
mksess($db, ADMIN, $S['adm']);
mksess($db, AM_QA, $S['amqa']);
mksess($db, REC_QA, $S['recqa']);
$resCount = static fn(int $src): int => (int)q($db, 'SELECT COUNT(*) FROM candidate_resumes WHERE source_material_id=?', [$src]);
$byEmail = static fn(string $email) => $db->query('SELECT * FROM candidate_resumes WHERE source_material_id=' . $JD . ' AND candidate_email=' . $db->quote($email))->fetch();
$upload = static function (string $sid, array $files, array $fields = []) use ($JD): array {
    return mpost($sid, '/match', $fields + ['_action' => 'save-resume', 'upload_tab' => 'bulk', 'source_id' => (string)$JD], array_map(static fn(array $f): array => ['resume_file[]', $f[0], $f[1], $f[2] ?? 'application/octet-stream'], $files));
};

/* ------------------------------------------------------------ FILE-09: specific reasons, paste box */
t('F09-1', 'image-only PDF: "no selectable text / scanned", points to the paste box, nothing saved', function () use ($upload, $S, $F, $JD, $resCount) {
    $n0 = $resCount($JD);
    $r = $upload($S['rec'], [['scan.pdf', $F['image_pdf'], 'application/pdf']]);
    $f = flash($r['body']);
    $ok = str_contains($f, 'scan.pdf has no selectable text') && str_contains($f, 'scanned or image-only') && str_contains($f, 'Paste resume text') && $resCount($JD) === $n0 && !str_contains($f, 'paste the text directly');
    return [$ok, 'flash=' . $f];
});
t('F09-2', 'PNG renamed .pdf: "not a real PDF file"', function () use ($upload, $S, $F) {
    $f = flash($upload($S['rec'], [['photo.pdf', $F['png'], 'application/pdf']])['body']);
    return [str_contains($f, 'photo.pdf is not a real PDF file') && !str_contains($f, 'Paste resume text'), $f];
});
t('F09-3', 'empty TXT: "is empty (0 bytes)"', function () use ($upload, $S) {
    $f = flash($upload($S['rec'], [['empty.txt', '', 'text/plain']])['body']);
    return [str_contains($f, 'empty.txt is empty (0 bytes)'), $f];
});
t('F09-4', 'password-protected DOCX: "password-protected" (not "scanned")', function () use ($upload, $S, $F) {
    $f = flash($upload($S['rec'], [['locked.docx', $F['enc_docx'], 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']])['body']);
    return [str_contains($f, 'locked.docx is password-protected') && !str_contains($f, 'scanned'), $f];
});
t('F09-5', 'password-protected PDF: "password-protected"', function () use ($upload, $S, $F) {
    $f = flash($upload($S['rec'], [['locked.pdf', $F['enc_pdf'], 'application/pdf']])['body']);
    return [str_contains($f, 'locked.pdf is password-protected'), $f];
});
t('F09-6', 'old .doc renamed .docx: says so', function () use ($upload, $S, $F) {
    $f = flash($upload($S['rec'], [['old.docx', $F['old_doc'], 'application/octet-stream']])['body']);
    return [str_contains($f, 'old.docx is an older Word (.doc) file'), $f];
});
t('F09-7', 'Job Match upload form has the optional "Paste resume text" box', function () use ($S) {
    $r = get($S['rec'], '/match');
    return [str_contains($r['body'], 'id="fxoPasteResume" name="resume_text"') && str_contains($r['body'], 'Paste resume text'), 'code=' . $r['code']];
});
t('F09-8', 'scanned PDF + pasted text: candidate saved with the pasted text, file stored for download', function () use ($upload, $S, $F, $byEmail, $RUN, $TAG) {
    $paste = implode("\n", hzo_resume_lines("$TAG Pasted Scan", "hzo.p1.$RUN@example.test"));
    $r = $upload($S['rec'], [['scanned-cv.pdf', $F['image_pdf'], 'application/pdf']], ['resume_text' => $paste]);
    $row = $byEmail("hzo.p1.$RUN@example.test");
    $ok = $row && str_contains((string)$row['resume_text'], 'Spring Boot') && !empty($row['resume_file_path']);
    $dl = $row ? post($S['rec'], ['_action' => 'download-resume', 'resume_id' => $row['id']], '/match') : ['body' => ''];
    return [$ok && $dl['body'] === $F['image_pdf'], 'path=' . ($row['resume_file_path'] ?? '-') . ' dl=' . strlen($dl['body']) . ' flash=' . flash($r['body'])];
});
t('F09-9', 'pasted text alone (no file) saves the candidate', function () use ($S, $byEmail, $JD, $RUN, $TAG) {
    $paste = implode("\n", hzo_resume_lines("$TAG Pasted Only", "hzo.p2.$RUN@example.test"));
    $r = mpost($S['rec'], '/match', ['_action' => 'save-resume', 'upload_tab' => 'bulk', 'source_id' => (string)$JD, 'resume_text' => $paste], []);
    return [(bool)$byEmail("hzo.p2.$RUN@example.test"), 'flash=' . flash($r['body'])];
});
t('F09-10', 'bulk upload: per-file reasons in the report; the good file is saved', function () use ($upload, $S, $F, $byEmail, $RUN) {
    $r = $upload($S['rec'], [['good.pdf', $F['good_pdf'], 'application/pdf'], ['scan2.pdf', $F['image_pdf'], 'application/pdf'], ['blank.txt', '', 'text/plain']], ['resume_text' => 'ignored when several files are sent']);
    $b = html_entity_decode($r['body'], ENT_QUOTES);
    $good = (bool)$byEmail("hzo.1.$RUN@example.test");
    $ok = $good && str_contains($b, 'scan2.pdf has no selectable text') && str_contains($b, 'blank.txt is empty (0 bytes)') && str_contains($b, '1 saved') && str_contains($b, '2 failed');
    return [$ok, 'good=' . (int)$good . ' flash=' . flash($r['body'])];
});
t('F09-11', 'DOCX resume still accepted (legitimate path)', function () use ($upload, $S, $F, $byEmail, $RUN) {
    $r = $upload($S['rec'], [['cv.docx', $F['good_docx'], 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']]);
    return [(bool)$byEmail("hzo.2.$RUN@example.test"), flash($r['body'])];
});

/* ------------------------------------------------------------ JD upload helpers */
$jdForm = static function (string $client, string $role, array $extra = []): array {
    return $extra + ['_action' => 'process-ingestion', 'form_token' => bin2hex(random_bytes(16)), 'role_or_source' => $role, 'client_name' => $client, 'priority' => 'High', 'time_limit' => '30 Days', 'job_type' => 'Full-Time', 'vacancies' => '1', 'screening_questions' => ['interested', 'notice_period']];
};
$CL13 = "$TAG Dup Client";
$jobsOf = static fn(string $client): int => (int)q($db, 'SELECT COUNT(*) FROM jd_uploads WHERE client_name=?', [$client]);
$jdFile = static fn(): string => (string)file_get_contents(__DIR__ . '/files/jd_good.pdf');

t('F09-12', 'JD upload of a scanned PDF: specific reason + points to Job Description Text', function () use ($S, $F, $jdForm, $CL13, $jobsOf) {
    $f = flash(mpost($S['am'], '/opportunities', $jdForm($CL13, 'Data Engineer'), [['jd_file', 'jd-scan.pdf', $F['image_pdf'], 'application/pdf']])['body']);
    return [str_contains($f, 'jd-scan.pdf has no selectable text') && str_contains($f, 'Job Description Text') && $jobsOf($CL13) === 0, $f];
});

/* ------------------------------------------------------------ FILE-10: damaged PDFs */
$DAMAGED = 'This PDF looks damaged or incomplete. Re-save or re-export it and upload again.';
t('F10-1', 'truncated PDF (readable text) rejected as a resume, not saved', function () use ($upload, $S, $F, $byEmail, $RUN, $DAMAGED) {
    $f = flash($upload($S['rec'], [['cut.pdf', $F['cut_pdf'], 'application/pdf']])['body']);
    return [!$byEmail("hzo.3.$RUN@example.test") && str_contains($f, $DAMAGED), $f];
});
t('F10-2', 'PDF without %%EOF rejected', function () use ($upload, $S, $F, $DAMAGED) {
    $f = flash($upload($S['rec'], [['noeof.pdf', $F['noeof_pdf'], 'application/pdf']])['body']);
    return [str_contains($f, $DAMAGED), $f];
});
t('F10-3', 'truncated PDF rejected as a JD (no job created)', function () use ($S, $F, $jdForm, $CL13, $jobsOf, $DAMAGED) {
    $f = flash(mpost($S['am'], '/opportunities', $jdForm($CL13, 'Java Developer'), [['jd_file', 'jd-cut.pdf', $F['cut_pdf'], 'application/pdf']])['body']);
    return [str_contains($f, $DAMAGED) && $jobsOf($CL13) === 0, $f];
});
t('F10-4', 'truncated PDF rejected as a LinkedIn document (no LinkedIn file saved on the candidate)', function () use ($S, $F, $db, $R1, $DAMAGED) {
    $f = flash(mpost($S['rec'], '/match', ['_action' => 'update-candidate-linkedin', 'resume_id' => (string)$R1], [['linkedin_file', 'li-cut.pdf', $F['cut_pdf'], 'application/pdf']])['body']);
    $li = q($db, 'SELECT linkedin_filename FROM candidate_resumes WHERE id=?', [$R1]);
    return [str_contains($f, $DAMAGED) && in_array($li, [null, false, ''], true), 'li=' . var_export($li, true) . ' flash=' . $f];
});
t('F10-5', 'complete PDF resume accepted and stored (legitimate path)', function () use ($byEmail, $RUN) {
    $row = $byEmail("hzo.1.$RUN@example.test"); // uploaded in F09-10 (good.pdf)
    return [$row && !empty($row['resume_file_path']), 'path=' . ($row['resume_file_path'] ?? '-')];
});

/* ------------------------------------------------------------ FILE-11: names with quotes, downloads with filename* */
$QNAME = 'Asha "CV" O\'Neil Résumé (final).txt';
t('F11-1', '%22 in the uploaded name is stored as a double quote', function () use ($upload, $S, $byEmail, $RUN, $TAG, $QNAME) {
    $upload($S['rec'], [['Asha %22CV%22 O\'Neil Résumé (final).txt', implode("\n", hzo_resume_lines("$TAG Quote Name", "hzo.q1.$RUN@example.test")), 'text/plain']]);
    $row = $byEmail("hzo.q1.$RUN@example.test");
    return [($row['filename'] ?? '') === $QNAME, 'filename=' . var_export($row['filename'] ?? null, true)];
});
t('F11-2', 'download sends an ASCII filename and filename*=UTF-8 with the exact name, nosniff', function () use ($S, $byEmail, $RUN, $QNAME) {
    $row = $byEmail("hzo.q1.$RUN@example.test");
    $r = post($S['rec'], ['_action' => 'download-resume', 'resume_id' => (int)($row['id'] ?? 0)], '/match');
    $cd = hdr($r['head'], 'Content-Disposition');
    $ok = str_contains($cd, "filename*=UTF-8''" . rawurlencode($QNAME)) && preg_match('/filename="([^"]*)"/', $cd, $m) && !preg_match('/[^\x20-\x7E]/', $m[1]) && !str_contains($cd, '%22CV%22 O') && strtolower(hdr($r['head'], 'X-Content-Type-Options')) === 'nosniff';
    return [(bool)$ok, $cd];
});
t('F11-3', 'CR/LF (%0D%0A) and control characters are removed from the name', function () use ($upload, $S, $byEmail, $RUN, $TAG) {
    $upload($S['rec'], [["bad%0D%0Aname\x01.txt", implode("\n", hzo_resume_lines("$TAG Crlf Name", "hzo.q2.$RUN@example.test")), 'text/plain']]);
    $row = $byEmail("hzo.q2.$RUN@example.test");
    return [($row['filename'] ?? '') === 'badname.txt', 'filename=' . var_export($row['filename'] ?? null, true)];
});
t('F11-4', 'JD file: decoded name stored, download uses filename*', function () use ($S, $jdForm, $db, $TAG, $jdFile) {
    $client = "$TAG Name Client";
    $r = mpost($S['am'], '/opportunities', $jdForm($client, 'Data Engineer'), [['jd_file', 'JD %22Data%22 Ingénieur.pdf', $jdFile(), 'application/pdf']]);
    $row = $db->query('SELECT id, filename FROM jd_uploads WHERE client_name=' . $db->quote($client))->fetch();
    if (!$row) return [false, 'no job: ' . flash($r['body'])];
    $d = post($S['am'], ['_action' => 'download-jd', 'source_id' => $row['id']], '/opportunities');
    $cd = hdr($d['head'], 'Content-Disposition');
    return [$row['filename'] === 'JD "Data" Ingénieur.pdf' && str_contains($cd, "filename*=UTF-8''" . rawurlencode('JD "Data" Ingénieur.pdf')) && $d['body'] === $jdFile(), $row['filename'] . ' | ' . $cd];
});

/* ------------------------------------------------------------ FILE-12: profile pictures */
$prof = static fn(string $fname, string $bytes, string $mime): array => mpost($S['recqa'], '/profile', ['_action' => 'profile', 'full_name' => $FULL0], [['profile_image', $fname, $bytes, $mime]]);
$img = static fn(): string => (string)q($db, 'SELECT profile_image FROM users WHERE id=?', [REC_QA]);
t('F12-1', 'HTML file named fake.png is rejected, profile picture unchanged', function () use ($prof, $img) {
    $before = $img();
    $f = flash($prof('fake.png', '<html><body><script>alert(1)</script></body></html>', 'image/png')['body']);
    return [$before === $img() && str_contains($f, 'Upload a PNG, JPG, GIF or WebP image'), 'flash=' . $f];
});
t('F12-2', 'PNG named pic.jpg is accepted and stored with the real type (.png)', function () use ($prof, $img, $F) {
    $f = flash($prof('pic.jpg', $F['png'], 'image/jpeg')['body']);
    return [str_ends_with($img(), '.png') && str_starts_with($img(), 'uploads/profiles/user_' . REC_QA . '_'), 'img=' . $img() . ' flash=' . $f];
});
t('F12-3', 'GIF accepted (legitimate path)', function () use ($prof, $img, $F) {
    $f = flash($prof('avatar.gif', $F['gif'], 'image/gif')['body']);
    return [str_ends_with($img(), '.gif'), 'img=' . $img() . ' flash=' . $f];
});
t('F12-4', 'served profile picture carries X-Content-Type-Options: nosniff', function () use ($img) {
    $r = req('GET', '/' . $img(), null);
    return [$r['code'] === 200 && strtolower(hdr($r['head'], 'X-Content-Type-Options')) === 'nosniff' && str_starts_with(hdr($r['head'], 'Content-Type'), 'image/'), $r['code'] . ' ' . hdr($r['head'], 'Content-Type') . ' nosniff=' . hdr($r['head'], 'X-Content-Type-Options')];
});
t('F12-5', 'a non-image file in uploads/profiles is not served', function () use ($APPDIR) {
    file_put_contents($APPDIR . '/uploads/profiles/hzo_probe.html', '<script>alert(1)</script>');
    $r = req('GET', '/uploads/profiles/hzo_probe.html', null);
    @unlink($APPDIR . '/uploads/profiles/hzo_probe.html');
    return [$r['code'] === 403, 'code=' . $r['code']];
});

/* ------------------------------------------------------------ FILE-13: duplicate JD warning */
$TOKEN = '';
t('F13-1', 'first JD upload creates the job and stores the file hash', function () use ($S, $jdForm, $CL13, $jobsOf, $db, $jdFile) {
    $r = mpost($S['am'], '/opportunities', $jdForm($CL13, 'Data Engineer'), [['jd_file', 'jd_dup.pdf', $jdFile(), 'application/pdf']]);
    $sha = q($db, 'SELECT file_sha256 FROM jd_uploads WHERE client_name=? ORDER BY id DESC LIMIT 1', [$CL13]);
    return [$jobsOf($CL13) === 1 && $sha === hash('sha256', $jdFile()), 'jobs=' . $jobsOf($CL13) . ' sha=' . substr((string)$sha, 0, 12) . ' flash=' . flash($r['body'])];
});
t('F13-2', 'same file again: no job, warning names the open job (title, ref), "Upload anyway" offered', function () use ($S, $jdForm, $CL13, $jobsOf, $db, $jdFile, &$TOKEN) {
    $r = mpost($S['am'], '/opportunities', $jdForm($CL13, 'Data Engineer'), [['jd_file', 'jd_dup_again.pdf', $jdFile(), 'application/pdf']]);
    $job = $db->query('SELECT role_or_topic, job_ref_code FROM jd_uploads WHERE client_name=' . $db->quote($CL13))->fetch();
    $b = html_entity_decode($r['body'], ENT_QUOTES);
    preg_match('/name="jd_dup_token" value="([a-f0-9]{32})"/', $r['body'], $m);
    $TOKEN = $m[1] ?? '';
    $ok = $jobsOf($CL13) === 1 && str_contains($b, 'Possible duplicate job description') && str_contains($b, (string)$job['job_ref_code']) && str_contains($b, (string)$job['role_or_topic']) && str_contains($b, 'Upload anyway') && $TOKEN !== '';
    return [$ok, 'jobs=' . $jobsOf($CL13) . ' flash=' . flash($r['body'])];
});
t('F13-3', 'a forged confirmation (wrong token) creates nothing', function () use ($S, $CL13, $jobsOf) {
    $f = flash(post($S['am'], ['_action' => 'process-ingestion', 'jd_dup_token' => str_repeat('0', 32)], '/opportunities')['body']);
    return [$jobsOf($CL13) === 1 && str_contains($f, 'no longer valid'), $f];
});
t('F13-4', '"Upload anyway" creates the second job with the stored file', function () use ($S, $CL13, $jobsOf, $db, $jdFile, &$TOKEN) {
    $r = post($S['am'], ['_action' => 'process-ingestion', 'jd_dup_token' => $TOKEN], '/opportunities');
    $row = $db->query('SELECT filename, jd_file_path, file_sha256 FROM jd_uploads WHERE client_name=' . $db->quote($CL13) . ' ORDER BY id DESC LIMIT 1')->fetch();
    return [$jobsOf($CL13) === 2 && $row['filename'] === 'jd_dup_again.pdf' && !empty($row['jd_file_path']) && $row['file_sha256'] === hash('sha256', $jdFile()), 'jobs=' . $jobsOf($CL13) . ' ' . json_encode($row) . ' flash=' . flash($r['body'])];
});
t('F13-5', 'the same token cannot be used twice', function () use ($S, $CL13, $jobsOf, &$TOKEN) {
    post($S['am'], ['_action' => 'process-ingestion', 'jd_dup_token' => $TOKEN], '/opportunities');
    return [$jobsOf($CL13) === 2, 'jobs=' . $jobsOf($CL13)];
});
t('F13-6', 'pasted text equal after case/spacing normalisation is also caught; Cancel creates nothing', function () use ($S, $jdForm, $CL13, $jobsOf, $db) {
    $txt = (string)q($db, 'SELECT extracted_text FROM jd_uploads WHERE client_name=? ORDER BY id LIMIT 1', [$CL13]);
    $variant = strtoupper((string)preg_replace('/\s+/', "  \n ", $txt));
    $r = post($S['am'], $jdForm($CL13, 'Data Engineer', ['jd_text' => $variant]), '/opportunities');
    $warned = str_contains(html_entity_decode($r['body'], ENT_QUOTES), 'Possible duplicate job description');
    $c = post($S['am'], ['_action' => 'jd-dup-cancel'], '/opportunities');
    return [$warned && $jobsOf($CL13) === 2 && str_contains(flash($c['body']), 'No new job was created'), 'warned=' . (int)$warned . ' jobs=' . $jobsOf($CL13) . ' cancel=' . flash($c['body'])];
});
t('F13-7', 'same file for a different client: no warning, job created', function () use ($S, $jdForm, $jobsOf, $TAG, $jdFile) {
    $other = "$TAG Other Client";
    $r = mpost($S['am'], '/opportunities', $jdForm($other, 'Data Engineer'), [['jd_file', 'jd_other.pdf', $jdFile(), 'application/pdf']]);
    return [$jobsOf($other) === 1 && !str_contains($r['body'], 'Possible duplicate job description'), 'jobs=' . $jobsOf($other) . ' flash=' . flash($r['body'])];
});
t('F13-8', 'duplicates of Filled jobs are not flagged', function () use ($S, $jdForm, $jobsOf, $db, $TAG, $jdFile) {
    $cl = "$TAG Closed Client";
    mpost($S['am'], '/opportunities', $jdForm($cl, 'Data Engineer'), [['jd_file', 'a.pdf', $jdFile(), 'application/pdf']]);
    $db->prepare("UPDATE jd_uploads SET job_status='Filled' WHERE client_name=?")->execute([$cl]);
    $r = mpost($S['am'], '/opportunities', $jdForm($cl, 'Data Engineer'), [['jd_file', 'b.pdf', $jdFile(), 'application/pdf']]);
    return [$jobsOf($cl) === 2 && !str_contains($r['body'], 'Possible duplicate job description'), 'jobs=' . $jobsOf($cl)];
});
t('F13-9', "another organisation's open job with the same file is not named (AM of Hirenza QA)", function () use ($S, $jdForm, $jobsOf, $CL13, $jdFile) {
    $r = mpost($S['amqa'], '/opportunities', $jdForm($CL13, 'Data Engineer'), [['jd_file', 'qa.pdf', $jdFile(), 'application/pdf']]);
    return [$jobsOf($CL13) === 3 && !str_contains($r['body'], 'Possible duplicate job description'), 'jobs=' . $jobsOf($CL13) . ' flash=' . flash($r['body'])];
});

/* ------------------------------------------------------------ BA-G7: CSV export */
$aud = static function (string $table) use ($db, $AUD0): array {
    $st = $db->prepare("SELECT details FROM audit_log WHERE id>? AND action='table_exported' AND entity_type='export' ORDER BY id DESC");
    $st->execute([$AUD0]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $d) { $j = json_decode((string)$d, true); if (($j['table'] ?? '') === $table) return $j; }
    return [];
};
$isCsv = static fn(array $r): bool => str_starts_with(hdr($r['head'], 'Content-Type'), 'text/csv') && str_starts_with($r['body'], "\xEF\xBB\xBF");
$rowsOf = static fn(array $r): array => csv_rows(substr($r['body'], 3));
$flat = static fn(array $rows): string => implode('|', array_map(static fn($x) => implode(',', $x), $rows));
t('G7-1', 'User Management: Export CSV button; export of a search returns all pages (55 > 50), visible columns only, audited', function () use ($S, $TAG, $isCsv, $aud, $rowsOf) {
    $page = get($S['adm'], '/user-management?um_q=' . rawurlencode($TAG));
    $btn = str_contains($page['body'], 'data-hz-csv="um"') && str_contains($page['body'], 'Export CSV');
    $r = get($S['adm'], '/user-management?um_q=' . rawurlencode($TAG) . '&hz_csv=um');
    $rows = $rowsOf($r);
    $a = $aud('User Management');
    $ok = $btn && $isCsv($r) && $rows[0] === ['Name', 'Email', 'Organization', 'Role', 'Status', 'Last sign-in'] && count($rows) === 56 && (int)($a['rows'] ?? -1) === 55 && ($a['filters']['search'] ?? '') === $TAG;
    return [$ok, 'btn=' . (int)$btn . ' head=' . json_encode($rows[0] ?? null) . ' rows=' . (count($rows) - 1) . ' audit=' . json_encode($a)];
});
t('G7-2', 'CSV injection: a cell starting with "-" is prefixed with an apostrophe', function () use ($S, $TAG, $rowsOf) {
    $rows = $rowsOf(get($S['adm'], '/user-management?um_q=' . rawurlencode("-$TAG User 1") . '&hz_csv=um'));
    return [($rows[1][0] ?? '') === "'-$TAG User 1", json_encode($rows[1] ?? null)];
});
t('G7-3', 'filter chosen in the browser toolbar (by position) is applied: Role = HR only', function () use ($S, $TAG, $rowsOf) {
    $rows = array_slice($rowsOf(get($S['adm'], '/user-management?um_q=' . rawurlencode($TAG) . '&hz_csv=um&um_fo[0][]=HR')), 1);
    $roles = array_values(array_unique(array_column($rows, 3)));
    return [count($rows) === 27 && $roles === ['HR'], 'rows=' . count($rows) . ' roles=' . json_encode($roles)];
});
t('G7-4', 'Clients: export with search, Actions column left out', function () use ($S, $TAG, $isCsv, $aud, $rowsOf) {
    $page = get($S['adm'], '/client-master');
    $r = get($S['adm'], '/client-master?hz_csv=cl&cl_q=' . rawurlencode("$TAG Zeta"));
    $rows = $rowsOf($r);
    $names = array_column(array_slice($rows, 1), 0);
    sort($names);
    $beta = array_values(array_filter($rows, static fn($x) => ($x[0] ?? '') === "$TAG Zeta Beta"))[0] ?? [];
    return [str_contains($page['body'], 'data-hz-csv="cl"') && $isCsv($r) && $rows[0] === ['Client', 'Client interviews required', 'Email candidates', 'Status', 'Jobs'] && $names === ["$TAG Zeta Acme", "$TAG Zeta Beta"] && $beta === ["$TAG Zeta Beta", 'No', 'Yes', 'Inactive', '0'] && (int)($aud('Clients')['rows'] ?? -1) === 2, json_encode($rows)];
});
t('G7-5', "Opportunities (AM): only the AM's organisation, matching rows, no Action column", function () use ($S, $TAG, $isCsv, $rowsOf, $flat) {
    $page = get($S['am'], '/opportunities');
    $r = get($S['am'], '/opportunities?hz_csv=opp&opp_q=' . rawurlencode($TAG));
    $rows = $rowsOf($r);
    $f = $flat($rows);
    $ok = str_contains($page['body'], 'data-hz-csv="opp"') && $isCsv($r) && str_contains($f, "$TAG Java Developer") && str_contains($f, "$TAG Other Job") && !str_contains($f, "$TAG QA Org Job") && !in_array('Action', $rows[0] ?? [], true);
    return [$ok, 'head=' . json_encode($rows[0] ?? null) . ' n=' . (count($rows) - 1)];
});
t('G7-6', 'Evaluation Reports (Admin): filtered rows, Action column left out', function () use ($S, $TAG, $isCsv, $rowsOf) {
    $r = get($S['adm'], '/reports?hz_csv=rep&rep_q=' . rawurlencode($TAG));
    $rows = $rowsOf($r);
    $c = array_column(array_slice($rows, 1), 0);
    sort($c);
    return [$isCsv($r) && $c === ["$TAG Report One", "$TAG Report Three", "$TAG Report Two"] && !in_array('Action', $rows[0], true) && in_array('Candidate', $rows[0], true), json_encode($rows[0] ?? null) . ' ' . json_encode($c)];
});
t('G7-7', 'Evaluation Reports: a user outside the job gets none of its rows', function () use ($S, $TAG, $isCsv, $rowsOf) {
    $r = get($S['recqa'], '/reports?hz_csv=rep&rep_q=' . rawurlencode($TAG));
    return [$isCsv($r) && count($rowsOf($r)) === 1, 'rows=' . (count($rowsOf($r)) - 1) . ' ct=' . hdr($r['head'], 'Content-Type')];
});
t('G7-8', 'Closed Candidates: rows, Reopen column left out, formula-like reason neutralised', function () use ($S, $TAG, $isCsv, $aud, $rowsOf) {
    $r = get($S['adm'], '/closed-candidates?hz_csv=cc&cc_q=' . rawurlencode($TAG));
    $rows = $rowsOf($r);
    $reasons = array_column(array_slice($rows, 1), 4);
    $ok = $isCsv($r) && $rows[0] === ['Candidate', 'Job Role', 'Client', 'Status', 'Reason', 'Closed by', 'Closed on'] && count($rows) === 3 && in_array("'=cmd|calc $TAG", $reasons, true) && (int)($aud('Closed Candidates')['rows'] ?? -1) === 2;
    return [$ok, json_encode($rows)];
});
t('G7-9', "Job Match (Recruiter): the active job's candidates only, no checkbox / Action columns", function () use ($S, $TAG, $isCsv, $rowsOf, $flat) {
    $page = get($S['rec'], '/match');
    $r = get($S['rec'], '/match?hz_csv=jm');
    $rows = $rowsOf($r);
    $f = $flat($rows);
    $ok = str_contains($page['body'], 'data-hz-csv="jm"') && $isCsv($r) && str_contains($f, "$TAG Match One") && !str_contains($f, "$TAG Other Job Cand") && ($rows[0][0] ?? '') === 'Candidate' && !in_array('Action', $rows[0], true) && str_contains($f, "'=HYPERLINK");
    return [$ok, 'head=' . json_encode($rows[0] ?? null) . ' n=' . (count($rows) - 1) . ' ' . substr($f, 0, 200)];
});
t('G7-10', 'Job Match: search parameter narrows the export', function () use ($S, $TAG, $rowsOf) {
    $rows = $rowsOf(get($S['rec'], '/match?hz_csv=jm&ms_q=' . rawurlencode(strtolower("$TAG Match One"))));
    return [count($rows) === 2 && str_contains($rows[1][0] ?? '', "$TAG Match One"), 'n=' . (count($rows) - 1) . ' ' . json_encode($rows[1] ?? null)];
});
t('G7-11', 'no export for a page the user cannot open (Recruiter on User Management)', function () use ($S, $isCsv) {
    $r = get($S['rec'], '/user-management?hz_csv=um');
    return [!$isCsv($r) && !str_contains($r['body'], 'hzo.u1.'), 'code=' . $r['code'] . ' ct=' . hdr($r['head'], 'Content-Type')];
});
t('G7-12', 'pages without hz_csv render normally (server-paged list keeps its toolbar)', function () use ($S) {
    $r = get($S['adm'], '/user-management');
    return [$r['code'] === 200 && str_contains(hdr($r['head'], 'Content-Type'), 'text/html') && str_contains($r['body'], 'data-hz-paged="um"') && str_contains($r['body'], 'data-hz-csv-key="um"'), 'code=' . $r['code']];
});
t('G7-13', 'Disqualified candidates list has its own export', function () use ($S, $isCsv, $rowsOf) {
    $r = get($S['adm'], '/closed-candidates?hz_csv=dq');
    return [$isCsv($r) && ($rowsOf($r)[0][0] ?? '') === 'Candidate', 'ct=' . hdr($r['head'], 'Content-Type')];
});

/* ------------------------------------------------------------ PHP warnings */
t('LOG-1', 'no PHP warnings/notices from the app during the run', function () use ($LOG0, $APPDIR) {
    clearstatcache();
    $tail = (string)@file_get_contents(ERRLOG, false, null, $LOG0);
    $name = basename($APPDIR);
    $hits = [];
    foreach (explode("\n", $tail) as $l) {
        if (str_contains($l, $name) && preg_match('/PHP (Warning|Notice|Deprecated|Fatal)/', $l)) $hits[] = $l;
    }
    return [!$hits, count($hits) . ' ' . substr(implode(' || ', $hits), 0, 300)];
});

/* ------------------------------------------------------------ cleanup */
$jobIds = array_map('intval', $db->query("SELECT id FROM jd_uploads WHERE id > $JOBS0 OR id IN ($JD,$JD2,$JDQA)")->fetchAll(PDO::FETCH_COLUMN));
$in = implode(',', $jobIds ?: [0]);
foreach ($db->query("SELECT resume_file_path, linkedin_file_path FROM candidate_resumes WHERE source_material_id IN ($in)")->fetchAll() as $fr) {
    foreach ($fr as $p) if ($p) @unlink($APPDIR . '/' . ltrim((string)$p, '/'));
}
foreach ($db->query("SELECT jd_file_path FROM jd_uploads WHERE id IN ($in)")->fetchAll(PDO::FETCH_COLUMN) as $p) if ($p) @unlink($APPDIR . '/' . ltrim((string)$p, '/'));
$resIds = implode(',', array_map('intval', $db->query("SELECT id FROM candidate_resumes WHERE source_material_id IN ($in)")->fetchAll(PDO::FETCH_COLUMN)) ?: [0]);
$genIds = implode(',', array_map('intval', $db->query("SELECT id FROM assessment_generations WHERE source_material_id IN ($in)")->fetchAll(PDO::FETCH_COLUMN)) ?: [0]);
$db->exec('SET FOREIGN_KEY_CHECKS=0');
foreach (["DELETE FROM candidate_evaluation_reports WHERE assessment_generation_id IN ($genIds)", "DELETE FROM assessment_generations WHERE id IN ($genIds)", "DELETE FROM job_match_results WHERE candidate_resume_id IN ($resIds) OR source_material_id IN ($in)", "DELETE FROM candidate_resumes WHERE id IN ($resIds)", "DELETE FROM jd_assignments WHERE source_material_id IN ($in)", "DELETE FROM jd_screening_questions WHERE source_material_id IN ($in)", "DELETE FROM skill_matrices WHERE source_material_id IN ($in)", "DELETE FROM recruiter_notifications WHERE source_material_id IN ($in)", "DELETE FROM jd_uploads WHERE id IN ($in)"] as $sql) {
    try { $db->exec($sql); } catch (Throwable $e) { /* optional table */ }
}
$db->exec('SET FOREIGN_KEY_CHECKS=1');
$db->prepare('DELETE FROM clients WHERE name LIKE ?')->execute(["$TAG%"]);
$db->prepare('DELETE FROM users WHERE email LIKE ?')->execute(["hzo.u%.$RUN@example.test"]);
foreach (glob($APPDIR . '/uploads/profiles/user_' . REC_QA . '_*') ?: [] as $pf) {
    if ('uploads/profiles/' . basename($pf) !== (string)$PROFILE0) @unlink($pf);
}
$db->prepare('UPDATE users SET profile_image=?, full_name=? WHERE id=?')->execute([$PROFILE0 ?: null, $FULL0, REC_QA]);
$db->prepare("DELETE FROM audit_log WHERE id > ? AND (details LIKE ? OR action='table_exported')")->execute([$AUD0, "%$TAG%"]);
foreach ($SIDS as $sid) @unlink(SESS_DIR . '/sess_' . $sid);
foreach (array_merge(glob(sys_get_temp_dir() . '/hz_jddup_*') ?: [], glob('C:/xampp/tmp/hz_jddup_*') ?: []) as $pf) @unlink($pf);

$pass = count(array_filter($results));
$n = count($results);
echo "$n cases, $pass passed, " . ($n - $pass) . " failed\n";
exit($pass === $n ? 0 : 1);
