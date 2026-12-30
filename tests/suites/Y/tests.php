<?php
// Group Y tests (fix17): php tests.php <BASE_URL> <DB_NAME>
//   Y-REO   A reopened candidate shows where to resume ("Next: Resume at L2 ...", "... record the offer outcome")
//           on the Account Manager's and the Admin's Evaluation Reports, after a real reopen
//   Y-JSON  audit_log.details only accepts valid JSON (check constraint), like the other JSON columns
//   Y-RESET scripts/reset_transactional_data.sql keeps the audit log by default and records the reset
//   Y-ARCH  The deprecated Python backend is archived and not reachable from the web
//   Y-LOC   Screening form: State / City are hidden for a country without states (a temporary QA-only country) and shown for USA and India
// Changes one QA evaluation report, its interview rows and its client's interview setting, then restores them.
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_qa', '/');
$DBN = $argv[2] ?? 'hz_qa';
if (strtolower($DBN) === 'talentassessmentdb') { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$db = new PDO("mysql:host=localhost;dbname={$DBN};charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
const SESS_DIR = 'C:/xampp/tmp';
$APPDIR = 'C:/xampp/htdocs/' . basename((string)parse_url($BASE, PHP_URL_PATH));
$LOG = 'C:/xampp/apache/logs/error.log';
$logStart = is_file($LOG) ? filesize($LOG) : 0;

$SIDS = [];
function mksess(int $uid, string $sid): void {
    global $db, $SIDS;
    $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 's17-csrf-' . $sid, 'last_activity' => time()];
    if (array_key_exists('session_version', $u)) { $data['session_version'] = (int)$u['session_version']; $data['user']['session_version'] = (int)$u['session_version']; }
    $s = '';
    foreach ($data as $k => $v) $s .= $k . '|' . serialize($v);
    file_put_contents(SESS_DIR . '/sess_' . $sid, $s);
    $SIDS[] = $sid;
}
function http(string $method, string $path, array $post = [], ?string $sid = null): array {
    global $BASE;
    $ch = curl_init($BASE . $path);
    $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 120, CURLOPT_ENCODING => ''];
    if ($sid) $o[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($post + ['_csrf' => 's17-csrf-' . $sid]); }
    curl_setopt_array($ch, $o);
    $body = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ['code' => $code, 'body' => $body];
}
function get(string $path, string $sid): array { return http('GET', $path, [], $sid); }
function has(string $body, string $needle): bool { return stripos($body, $needle) !== false; }
function yn(bool $b): string { return $b ? 'yes' : 'no'; }
function browser(string $scenario, string $sid, string ...$args): array {
    global $BASE;
    $cmd = 'node ' . escapeshellarg(dirname(__DIR__) . '/Q/browser.js') . ' ' . escapeshellarg($scenario) . ' ' . escapeshellarg($BASE) . ' ' . escapeshellarg($sid) . ' ' . implode(' ', array_map('escapeshellarg', $args));
    $out = (string)shell_exec($cmd . ' 2>&1');
    $j = json_decode(trim((string)strrchr("\n" . trim($out), "\n")), true);
    return is_array($j) ? $j : ['error' => 'no JSON: ' . substr($out, 0, 200)];
}
/** Runs browser steps (list of ['js' => ..] / ['go' => ..] / ['wait' => ..]); returns the values. */
function steps(string $sid, string $path, array $steps): array {
    $f = tempnam(sys_get_temp_dir(), 's17steps');
    file_put_contents($f, json_encode($steps));
    $r = browser('steps', $sid, $path, '@' . $f);
    @unlink($f);
    if (!empty($r['error'])) throw new RuntimeException('browser: ' . $r['error']);
    return $r;
}
$results = [];
function t(string $id, string $title, callable $fn): void {
    global $results;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage() . ' @' . $e->getLine(); }
    $results[] = $ok;
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ' ' . $title . ' | ' . preg_replace('/\s+/', ' ', (string)$actual) . "\n";
}
$admin = (int)$db->query("SELECT id FROM users WHERE role='admin' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
$sidA = 's17a' . bin2hex(random_bytes(8)); mksess($admin, $sidA);
$REPO = dirname(__DIR__, 3);

/* ------------------------------------------------------------ Y-REO (one report, restored at the end) */
$REP = $db->query('SELECT r.*, j.client_name AS y_client, j.user_id AS y_owner, i.candidate_resume_id AS y_res FROM candidate_evaluation_reports r JOIN assessment_generations a ON a.id=r.assessment_generation_id JOIN jd_uploads j ON j.id=a.source_material_id LEFT JOIN assessment_invitations i ON i.evaluation_report_id=r.id ORDER BY r.id DESC LIMIT 1')->fetch();
$RID = $REP ? (int)$REP['id'] : 0;
$COLS = $REP ? array_values(array_filter(array_keys($REP), static fn($c) => $c !== 'id' && !str_starts_with($c, 'y_'))) : [];
$IVROWS = $RID ? $db->query('SELECT * FROM candidate_interviews WHERE report_id=' . $RID)->fetchAll() : [];
$RES = ($REP && $REP['y_res']) ? $db->query('SELECT id, screening_status, assessment_status FROM candidate_resumes WHERE id=' . (int)$REP['y_res'])->fetch() : null;
$CL = $REP ? $db->query('SELECT id, interviews_required FROM clients WHERE name=' . $db->quote((string)$REP['y_client']))->fetch() : null;
$ownerRole = $REP ? (string)$db->query('SELECT role FROM users WHERE id=' . (int)$REP['y_owner'])->fetchColumn() : '';
$sidM = '';
if ($ownerRole === 'account_manager') { $sidM = 's17m' . bin2hex(random_bytes(8)); mksess((int)$REP['y_owner'], $sidM); }
$restore = static function () use ($db, $REP, $RID, $COLS, $IVROWS, $RES, $CL): void {
    if (!$REP) return;
    $db->prepare('UPDATE candidate_evaluation_reports SET ' . implode(', ', array_map(static fn($c) => "`$c`=?", $COLS)) . ' WHERE id=?')->execute(array_merge(array_map(static fn($c) => $REP[$c], $COLS), [$RID]));
    $db->exec('DELETE FROM candidate_interviews WHERE report_id=' . $RID);
    foreach ($IVROWS as $r) { $k = array_keys($r); $db->prepare('INSERT INTO candidate_interviews (`' . implode('`,`', $k) . '`) VALUES (' . implode(',', array_fill(0, count($k), '?')) . ')')->execute(array_values($r)); }
    if ($RES) $db->prepare('UPDATE candidate_resumes SET screening_status=?, assessment_status=? WHERE id=?')->execute([$RES['screening_status'], $RES['assessment_status'], $RES['id']]);
    if ($CL) $db->prepare('UPDATE clients SET interviews_required=? WHERE id=?')->execute([$CL['interviews_required'], $CL['id']]);
};
/** close the candidate with the given interview results, then reopen it through the app */
$closeAndReopen = static function (array $levels, string $decision, ?string $offer, string $closedLevel) use ($db, $RID, $CL, $sidA): array {
    if ($CL) $db->prepare('UPDATE clients SET interviews_required=1 WHERE id=?')->execute([$CL['id']]);
    $db->exec('DELETE FROM candidate_interviews WHERE report_id=' . $RID);
    foreach ($levels as $lv => $st) $db->prepare("INSERT INTO candidate_interviews (report_id, level, interview_date, status, created_at, updated_at) VALUES (?,?,CURDATE(),?,NOW(),NOW())")->execute([$RID, $lv, $st]);
    $db->prepare("UPDATE candidate_evaluation_reports SET is_selected=1, is_onboarded=0, onboarding_decision=?, offer_status=?, closed_reason='Y17 test closure', closed_level=?, closed_at=NOW(), reopened_at=NULL WHERE id=?")->execute([$decision, $offer, $closedLevel ?: null, $RID]);
    $b = http('POST', '/closed-candidates', ['_action' => 'reopen-candidate', 'report_id' => $RID, 'reason' => 'Y17 reopen for the test'], $sidA)['body'];
    $dec = (string)$db->query('SELECT COALESCE(onboarding_decision,"") FROM candidate_evaluation_reports WHERE id=' . $RID)->fetchColumn();
    return [$dec, $b];
};
$nextIn = static function (string $sid) use ($RID): string {
    $b = get('/reports', $sid)['body'];
    foreach (explode('<tr>', $b) as $tr) if (str_contains($tr, 'report_id" value="' . $RID . '"') && preg_match('/hz-reopen-next[^>]*><strong>Next:<\/strong> ([^<]*)</', $tr, $m)) return html_entity_decode($m[1]);
    return '';
};
try {
t('Y-REO-1', 'Rejected at L2, then reopened: Account Manager and Admin see "Resume at L2: schedule the L2 interview."', function () use ($REP, $closeAndReopen, $nextIn, $sidA, $sidM, $CL) {
    if (!$REP || !$CL) return [false, 'needs a report whose job has a client row'];
    [$dec] = $closeAndReopen(['L1' => 'Selected', 'L2' => 'Rejected'], 'rejected', null, 'L2');
    $want = 'Resume at L2: schedule the L2 interview.';
    $adm = $nextIn($sidA); $am = $sidM !== '' ? $nextIn($sidM) : $want;
    return [$dec === 'pending' && $adm === $want && $am === $want, "after reopen: decision=$dec; Admin sees \"$adm\"; Account Manager sees " . ($sidM !== '' ? "\"$am\"" : '(job not owned by an AM; skipped)')];
});
t('Y-REO-2', 'Offer declined after L3, then reopened: the hint says to record the offer outcome', function () use ($REP, $closeAndReopen, $nextIn, $sidA, $CL) {
    if (!$REP || !$CL) return [false, 'needs a report whose job has a client row'];
    [$dec] = $closeAndReopen(['L1' => 'Selected', 'L2' => 'Selected', 'L3' => 'Selected'], 'offer_declined', 'Offer Declined', '');
    $got = $nextIn($sidA);
    return [$dec === 'pending' && $got === 'Resume at the offer: record the offer outcome.', "decision=$dec; Admin sees \"$got\""];
});
t('Y-REO-3', 'A candidate that was never reopened shows no hint', function () use ($REP, $db, $RID, $nextIn, $sidA, $CL) {
    if (!$REP || !$CL) return [false, 'needs a report whose job has a client row'];
    $db->prepare("UPDATE candidate_evaluation_reports SET reopened_at=NULL, reopen_history=NULL, onboarding_decision=NULL WHERE id=?")->execute([$RID]);
    $got = $nextIn($sidA);
    return [$got === '', 'hint="' . $got . '"'];
});
} finally { $restore(); }

/* ------------------------------------------------------------ Y-JSON */
t('Y-JSON-1', 'audit_log.details has a JSON_VALID check; invalid JSON is refused, valid JSON and NULL are accepted', function () use ($db) {
    $chk = (string)$db->query("SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='audit_log' AND CONSTRAINT_NAME='chk_audit_details_json'")->fetchColumn();
    $refused = false;
    try { $db->exec("INSERT INTO audit_log (action, entity_type, details, created_at) VALUES ('y17_test','system','not json',NOW())"); } catch (PDOException $e) { $refused = true; }
    $db->exec("INSERT INTO audit_log (action, entity_type, details, created_at) VALUES ('y17_test','system','{\"ok\":1}',NOW()), ('y17_test','system',NULL,NOW())");
    $ok2 = (int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action='y17_test'")->fetchColumn();
    $db->exec("DELETE FROM audit_log WHERE action='y17_test'");
    $mig = (int)$db->query("SELECT COUNT(*) FROM schema_migrations WHERE version='2026_12_json_check_v1'")->fetchColumn();
    return [$chk !== '' && $refused && $ok2 === 2 && $mig === 1, 'check=' . ($chk ?: 'none') . ', invalid refused=' . yn($refused) . ", valid+NULL stored=$ok2, migration recorded=" . yn($mig === 1)];
});

/* ------------------------------------------------------------ Y-RESET */
t('Y-RESET-1', 'Reset script keeps the audit log by default, records the reset, and offers clearing it only as an optional step', function () use ($REPO) {
    $sql = (string)file_get_contents($REPO . '/scripts/reset_transactional_data.sql');
    $active = implode("\n", array_filter(preg_split('/\R/', $sql), static fn($l) => !preg_match('/^\s*--/', $l)));
    $ok = !preg_match('/DELETE\s+FROM\s+audit_log/i', $active) && str_contains($active, "'transactional_data_reset'") && str_contains($sql, '-- DELETE FROM audit_log;');
    return [$ok, 'active DELETE FROM audit_log=' . yn((bool)preg_match('/DELETE\s+FROM\s+audit_log/i', $active)) . ', reset recorded=' . yn(str_contains($active, "'transactional_data_reset'")) . ', optional step present=' . yn(str_contains($sql, '-- DELETE FROM audit_log;'))];
});

/* ------------------------------------------------------------ Y-ARCH */
t('Y-ARCH-1', 'The Python backend is archived with a deprecation note and blocked from the web', function () use ($REPO) {
    $base = 'http://localhost/' . basename($REPO);
    $code = static function (string $u): int { $ch = curl_init($u); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_NOBODY => true]); curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); return $c; };
    $a = $code($base . '/archive/python-backend-deprecated/app/main.py'); $o = $code($base . '/backend/app/main.py');
    $readme = is_file($REPO . '/archive/python-backend-deprecated/README.md') && str_contains((string)file_get_contents($REPO . '/archive/python-backend-deprecated/README.md'), 'do not deploy');
    $ok = !is_dir($REPO . '/backend') && $readme && $a === 403 && in_array($o, [403, 404], true);
    return [$ok, 'old folder present=' . yn(is_dir($REPO . '/backend')) . ', README=' . yn($readme) . ", archived file over HTTP=$a, old path=$o"];
});

/* --------------------------------t('Y-LOC-1', 'Screening form: State / City hidden for a country without states, shown for USA and India', function () use ($db, $admin) {
    // the Match page is a recruiter page: a recruiter assigned to a job opens it for that job
    $pair = $db->query("SELECT ja.source_material_id AS src, u.id AS uid FROM jd_assignments ja JOIN users u ON u.id=ja.assigned_to_user_id AND u.role IN ('recruiter','hr') AND u.is_active=1 ORDER BY ja.source_material_id DESC LIMIT 1")->fetch();
    if (!$pair) return [false, 'no job assigned to a recruiter in this database'];
    // since W4 every listed country has states: add a temporary country with none (QA database only), removed below
    $tmp = 'Hzy Testland ' . bin2hex(random_bytes(2));
    $db->prepare("INSERT INTO location_master (country, state, city, sort_order, is_active) VALUES (?, '', '', 99, 1)")->execute([$tmp]);
    try {
        $sid = 's17l' . bin2hex(random_bytes(8)); mksess((int)$pair['uid'], $sid);
        $v = steps($sid, '/match?source_id=' . (int)$pair['src'], [['viewport' => [1400, 1000]], ['js' => '(function(){var c=document.getElementById("screeningModalCountry");if(!c||typeof scrDetailsCountryChanged!=="function")return "no form";var vis=function(id){var e=document.getElementById(id);return e&&e.style.display!=="none"?"shown":"hidden";};var r=[];[' . json_encode($tmp) . ',"USA","India"].forEach(function(n,i){var has=[].some.call(c.options,function(o){return o.value===n;});var lbl=i===0?"NoStates":n;if(!has){r.push(lbl+":missing");return;}c.value=n;scrDetailsCountryChanged();r.push(lbl+": state "+vis("screeningModalStateWrap")+", city "+vis("screeningModalCityWrap"));});return r.join("; ");})()']])['values'][1];
    } finally {
        $db->prepare("DELETE FROM location_master WHERE country=? AND state='' AND city=''")->execute([$tmp]);
    }
    return [$v === 'NoStates: state hidden, city hidden; USA: state shown, city shown; India: state shown, city shown', (string)$v];
});

shown, city shown', (string)$v];
});

/* ------------------------------------------------------------ log + cleanup */
t('LOG', 'No PHP warnings or errors in the Apache log during this run', function () use ($LOG, $logStart) {
    $new = is_file($LOG) ? (string)file_get_contents($LOG, false, null, $logStart) : '';
    $bad = preg_grep('/PHP (Warning|Fatal|Parse|Notice|Deprecated)/', explode("\n", $new));
    return [!$bad, $bad ? substr(implode(' / ', $bad), 0, 300) : 'clean'];
});
foreach ($SIDS as $s) @unlink(SESS_DIR . '/sess_' . $s);
$pass = count(array_filter($results));
echo "Y: $pass / " . count($results) . " passed\n";
exit($pass === count($results) ? 0 : 1);
