<?php
// Group AD tests (W4): php tests.php <BASE_URL> <DB_NAME>
//   AD-LOC  States / provinces and main cities for USA, UK, Canada, Australia, Germany, Singapore and UAE
//           (migration 2026_12_locations_intl_v1): loaded once, India unchanged, shown on the screening form,
//           and accepted or refused by the server against the master list
// Adds one audit row (the refused city); the two screening posts change no candidate data.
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
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 'sad-csrf-' . $sid, 'last_activity' => time()];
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
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($post + ['_csrf' => 'sad-csrf-' . $sid]); }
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
    $f = tempnam(sys_get_temp_dir(), 'sadsteps');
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
function sessFlash(string $sid): string {
    $raw = (string)@file_get_contents(SESS_DIR . '/sess_' . $sid);
    if (!preg_match('/_flash\|a:2:\{s:4:"type";s:\d+:"[a-z]+";s:7:"message";s:(\d+):"/', $raw, $m, PREG_OFFSET_CAPTURE)) return '';
    return substr($raw, $m[0][1] + strlen($m[0][0]), (int)$m[1][0]);
}
/** POST without following the redirect, so the flash message stays in the session file. */
function postNoFollow(string $path, array $post, string $sid): int {
    global $BASE;
    $ch = curl_init($BASE . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 120, CURLOPT_COOKIE => 'PHPSESSID=' . $sid, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post + ['_csrf' => 'sad-csrf-' . $sid])]);
    curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return $code;
}
$cnt = static fn(string $sql): int => (int)$db->query($sql)->fetchColumn();

/* ------------------------------------------------------------ AD-LOC */
t('AD-LOC-1', 'Migration loaded states and cities for the 7 countries; every state has a city; India unchanged', function () use ($db, $cnt) {
    $want = ['USA' => 51, 'UK' => 4, 'Canada' => 13, 'Australia' => 8, 'Germany' => 16, 'Singapore' => 1, 'UAE' => 7];
    $got = [];
    foreach ($db->query("SELECT country, COUNT(DISTINCT state) n FROM location_master WHERE state<>'' AND city='' GROUP BY country")->fetchAll() as $r) $got[$r['country']] = (int)$r['n'];
    $short = [];
    foreach ($want as $c => $n) if (($got[$c] ?? 0) < $n) $short[] = "$c " . ($got[$c] ?? 0) . "/$n";
    $orphan = $cnt("SELECT COUNT(*) FROM location_master l WHERE state<>'' AND city='' AND NOT EXISTS (SELECT 1 FROM location_master c WHERE c.country=l.country AND c.state=l.state AND c.city<>'')");
    $mig = $cnt("SELECT COUNT(*) FROM schema_migrations WHERE version='2026_12_locations_intl_v1'");
    $india = $cnt("SELECT COUNT(*) FROM location_master WHERE country='India'");
    return [!$short && $orphan === 0 && $mig === 1 && $india === 132, 'short=' . ($short ? implode(', ', $short) : 'none') . " states without a city=$orphan migration=$mig India rows=$india"];
});
t('AD-LOC-2', 'Migration runs once: another page load adds no rows', function () use ($cnt) {
    $before = $cnt('SELECT COUNT(*) FROM location_master');
    http('GET', '/login');
    $after = $cnt('SELECT COUNT(*) FROM location_master');
    return [$before === $after && $before > 400, "rows before=$before after=$after"];
});

// a recruiter's job and a candidate on it that is not locked (no assessment) and scores 50 or less,
// so a "shortlisted" post is always refused after the location check and no candidate data changes
$CAND = $db->query("SELECT r.id AS rid, r.source_material_id AS src, ja.assigned_to_user_id AS uid, r.screening_country, r.screening_state, r.screening_city, r.screening_status
    FROM candidate_resumes r JOIN jd_assignments ja ON ja.source_material_id=r.source_material_id JOIN users u ON u.id=ja.assigned_to_user_id AND u.role IN ('recruiter','hr') AND u.is_active=1
    WHERE NOT EXISTS (SELECT 1 FROM assessment_invitations i WHERE i.candidate_resume_id=r.id)
      AND COALESCE(r.assessment_status,'') <> 'Submitted'
      AND COALESCE((SELECT match_score FROM job_match_results m WHERE m.candidate_resume_id=r.id ORDER BY m.id DESC LIMIT 1), 0) <= 50
    ORDER BY r.id DESC LIMIT 1")->fetch();
$sidR = 'sadr' . bin2hex(random_bytes(8));
if ($CAND) mksess((int)$CAND['uid'], $sidR);

t('AD-LOC-3', 'Screening form: USA, Germany and UAE show State and City with the loaded values', function () use ($CAND, $sidR) {
    if (!$CAND) return [false, 'no unlocked candidate on a recruiter job in this database'];
    $js = '(function(){var c=document.getElementById("screeningModalCountry"),s=document.getElementById("screeningModalState"),ci=document.getElementById("screeningModalCity");if(!c||!s||typeof scrDetailsCountryChanged!=="function")return "no form";'
        . 'var vis=function(id){var e=document.getElementById(id);return e&&e.style.display!=="none"?"shown":"hidden";};var opts=function(e){return [].map.call(e.options,function(o){return o.value;});};var r=[];'
        . '[["USA","California","San Jose"],["Germany","Baden-W\u00fcrttemberg","Stuttgart"],["UAE","Dubai","Dubai"]].forEach(function(x){c.value=x[0];scrDetailsCountryChanged();var st=opts(s).indexOf(x[1])>-1;s.value=x[1];if(typeof scrDetailsStateChanged==="function")scrDetailsStateChanged();r.push(x[0]+": state "+vis("screeningModalStateWrap")+(st?" has ":" lacks ")+x[1]+", city "+vis("screeningModalCityWrap")+(opts(ci).indexOf(x[2])>-1?" has ":" lacks ")+x[2]);});return r.join("; ");})()';
    $v = steps($sidR, '/match?source_id=' . (int)$CAND['src'], [['viewport' => [1400, 1000]], ['js' => $js]])['values'][1];
    $want = 'USA: state shown has California, city shown has San Jose; Germany: state shown has Baden-Württemberg, city shown has Stuttgart; UAE: state shown has Dubai, city shown has Dubai';
    return [$v === $want, (string)$v];
});
t('AD-LOC-4', 'Server: a city from another country is refused; a loaded USA state and city pass the master-list check', function () use ($db, $CAND, $sidR) {
    if (!$CAND) return [false, 'no unlocked candidate on a recruiter job in this database'];
    $base = ['_action' => 'submit-screening-checklist', 'resume_id' => (int)$CAND['rid'], 'screening_decision' => 'shortlisted', 'screening_country' => 'USA', 'screening_state' => 'California'];
    $auditBefore = (int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action='invalid_master_value' AND entity_id=" . (int)$CAND['rid'])->fetchColumn();
    postNoFollow('/match?source_id=' . (int)$CAND['src'], $base + ['screening_city' => 'Toronto'], $sidR);
    $bad = sessFlash($sidR);
    $auditAfter = (int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action='invalid_master_value' AND entity_id=" . (int)$CAND['rid'])->fetchColumn();
    postNoFollow('/match?source_id=' . (int)$CAND['src'], $base + ['screening_city' => 'San Jose'], $sidR);
    $good = sessFlash($sidR);
    $row = $db->query('SELECT screening_country, screening_state, screening_city, screening_status FROM candidate_resumes WHERE id=' . (int)$CAND['rid'])->fetch();
    $unchanged = $row['screening_country'] === $CAND['screening_country'] && $row['screening_state'] === $CAND['screening_state'] && $row['screening_city'] === $CAND['screening_city'] && $row['screening_status'] === $CAND['screening_status'];
    $ok = str_contains($bad, 'Location (city)') && $auditAfter === $auditBefore + 1 && $good !== '' && !str_contains($good, 'Not in the master list') && $unchanged;
    return [$ok, "Toronto: \"$bad\" (audit +" . ($auditAfter - $auditBefore) . "); San Jose: \"$good\"; candidate unchanged=" . yn($unchanged)];
});

/* ------------------------------------------------------------ log + cleanup */
t('LOG', 'No PHP warnings or errors in the Apache log during this run', function () use ($LOG, $logStart) {
    $new = is_file($LOG) ? (string)file_get_contents($LOG, false, null, $logStart) : '';
    $bad = preg_grep('/PHP (Warning|Fatal|Parse|Notice|Deprecated)/', explode("\n", $new));
    return [!$bad, $bad ? substr(implode(' / ', $bad), 0, 300) : 'clean'];
});
foreach ($SIDS as $s) @unlink(SESS_DIR . '/sess_' . $s);
$pass = count(array_filter($results));
echo "AD: $pass / " . count($results) . " passed\n";
exit($pass === count($results) ? 0 : 1);
