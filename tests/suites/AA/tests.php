<?php
// Group AA tests (fix19): php tests.php <BASE_URL> <DB_NAME>
//   AA-MIG   Migrations: users lockout columns, login_throttle table, jd_uploads.client_id foreign key, backfill
//   AA-LOCK  5 failed sign-ins lock the account for 15 minutes (correct password refused too); success resets the count;
//            an email with no account gets the same lock; a lock ends by itself; audited
//   AA-ADM   Admin sees "Locked" and can unlock; a password reset clears the lock and records the change time
//   AA-JOB   A new job stores client_id for its client
//   AA-CUR   Truncated table text shows the hand (pointer) cursor
// Adds one tagged recruiter and one tagged job to the QA database and removes them at the end.
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_qa', '/');
$DBN = $argv[2] ?? 'hz_qa';
if (strtolower($DBN) === 'talentassessmentdb') { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$db = new PDO("mysql:host=localhost;dbname={$DBN};charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
const SESS_DIR = 'C:/xampp/tmp';
$APPDIR = 'C:/xampp/htdocs/' . basename((string)parse_url($BASE, PHP_URL_PATH));
$LOG = 'C:/xampp/apache/logs/error.log';
$logStart = is_file($LOG) ? filesize($LOG) : 0;
$TAG = 'aa19' . bin2hex(random_bytes(3));

$SIDS = [];
function mksess(int $uid, string $sid): void {
    global $db, $SIDS;
    $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image'] ?? null], 'csrf' => 'aa19-csrf-' . $sid];
    if (array_key_exists('session_version', $u)) { $data['session_version'] = (int)$u['session_version']; $data['user']['session_version'] = (int)$u['session_version']; }
    $s = '';
    foreach ($data as $k => $v) $s .= $k . '|' . serialize($v);
    file_put_contents(SESS_DIR . '/sess_' . $sid, $s);
    $SIDS[] = $sid;
}
function yn(bool $b): string { return $b ? 'yes' : 'no'; }
/** HTTP with a cookie jar (sign-in tests) or a prepared session id. */
function http(string $method, string $path, array $post = [], ?string $sid = null, ?string $jar = null): array {
    global $BASE;
    $ch = curl_init($BASE . $path);
    $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 120, CURLOPT_ENCODING => ''];
    if ($sid) $o[CURLOPT_COOKIE] = 'PHPSESSID=' . $sid;
    if ($jar) { $o[CURLOPT_COOKIEJAR] = $jar; $o[CURLOPT_COOKIEFILE] = $jar; }
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($post + ($sid ? ['_csrf' => 'aa19-csrf-' . $sid] : [])); }
    curl_setopt_array($ch, $o);
    $body = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $url = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL); curl_close($ch);
    return ['code' => $code, 'body' => $body, 'path' => (string)parse_url($url, PHP_URL_PATH)];
}
$JARS = [];
/** One sign-in attempt in a fresh browser session; returns [landed path, flash text]. */
function signin(string $email, string $pw): array {
    global $JARS;
    $jar = tempnam(sys_get_temp_dir(), 'aa19'); $JARS[] = $jar;
    $p = http('GET', '/login', [], null, $jar);
    preg_match('/name="_csrf" value="([^"]+)"/', $p['body'], $m);
    $r = http('POST', '/login', ['_action' => 'login', '_csrf' => $m[1] ?? '', 'email' => $email, 'password' => $pw], null, $jar);
    $txt = html_entity_decode(strip_tags($r['body']), ENT_QUOTES);
    $flash = '';
    foreach (['Too many failed sign-in attempts[^.]*\.[^.]*\.', 'Invalid email or password\.'] as $re) if (preg_match('/' . $re . '/', $txt, $mm)) { $flash = $mm[0]; break; }
    return [basename($r['path']), $flash];
}
function browser(string $scenario, string $sid, string ...$args): array {
    global $BASE;
    $cmd = 'node ' . escapeshellarg(dirname(__DIR__) . '/Q/browser.js') . ' ' . escapeshellarg($scenario) . ' ' . escapeshellarg($BASE) . ' ' . escapeshellarg($sid) . ' ' . implode(' ', array_map('escapeshellarg', $args));
    $out = (string)shell_exec($cmd . ' 2>&1');
    $j = json_decode(trim((string)strrchr("\n" . trim($out), "\n")), true);
    return is_array($j) ? $j : ['error' => 'no JSON: ' . substr($out, 0, 200)];
}
function steps(string $sid, string $path, array $steps): array {
    $f = tempnam(sys_get_temp_dir(), 'aa19steps');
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
function q(string $sql, array $p = []) { global $db; $st = $db->prepare($sql); $st->execute($p); return $st->fetchColumn(); }

// Load one page first so the migrations run.
http('GET', '/login');

$admin = (int)$db->query("SELECT id FROM users WHERE role='admin' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
$am = (int)$db->query("SELECT id FROM users WHERE role='account_manager' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
$sidA = 'aa19a' . bin2hex(random_bytes(8)); mksess($admin, $sidA);
$sidM = 'aa19m' . bin2hex(random_bytes(8)); mksess($am, $sidM);
$EMAIL = "$TAG.locktest@example.test";
$PW = 'Lock-Test-' . bin2hex(random_bytes(4)) . '!A1';
$db->prepare("INSERT INTO users (email, hashed_password, full_name, organization_name, role, must_reset_password, is_active) VALUES (?,?,?,?, 'recruiter', 0, 1)")
    ->execute([$EMAIL, password_hash($PW, PASSWORD_BCRYPT), "QA Lock Test $TAG", 'QA Org']);
$UID = (int)$db->lastInsertId();
$auditCount = static fn(string $action): int => (int)q('SELECT COUNT(*) FROM audit_log WHERE action=? AND entity_id=?', [$action, $UID]);

/* ------------------------------------------------------------ AA-MIG */
t('AA-MIG-1', 'Migrations recorded; users has failed_login_count, locked_until, password_changed_at; login_throttle exists', function () {
    $mig = (int)q("SELECT COUNT(*) FROM schema_migrations WHERE version IN ('2026_12_login_lockout_v1','2026_12_client_fk_v1')");
    $cols = (int)q("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME IN ('failed_login_count','locked_until','password_changed_at')");
    $tbl = (int)q("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='login_throttle'");
    return [$mig === 2 && $cols === 3 && $tbl === 1, "migrations=$mig/2, user columns=$cols/3, login_throttle=" . yn($tbl === 1)];
});
t('AA-MIG-2', 'jd_uploads.client_id is a foreign key to clients.id (no delete of a client in use); jobs that existed before the migration are linked by name (later test jobs written straight to the database are not checked)', function () {
    $fk = q("SELECT CONCAT(rc.REFERENCED_TABLE_NAME, ':', rc.DELETE_RULE) FROM information_schema.REFERENTIAL_CONSTRAINTS rc JOIN information_schema.KEY_COLUMN_USAGE k ON k.CONSTRAINT_NAME=rc.CONSTRAINT_NAME AND k.CONSTRAINT_SCHEMA=rc.CONSTRAINT_SCHEMA WHERE rc.CONSTRAINT_SCHEMA=DATABASE() AND k.TABLE_NAME='jd_uploads' AND k.COLUMN_NAME='client_id'");
    $at = (string)q("SELECT applied_at FROM schema_migrations WHERE version='2026_12_client_fk_v1'");
    $named = (int)q("SELECT COUNT(*) FROM jd_uploads j JOIN clients c ON c.name=TRIM(j.client_name) WHERE j.created_at <= ?", [$at]);
    $linked = (int)q("SELECT COUNT(*) FROM jd_uploads j JOIN clients c ON c.id=j.client_id AND c.name=TRIM(j.client_name) WHERE j.created_at <= ?", [$at]);
    $wrong = (int)q("SELECT COUNT(*) FROM jd_uploads j JOIN clients c ON c.id=j.client_id WHERE c.name<>TRIM(j.client_name)");
    return [$fk === 'clients:RESTRICT' && $named === $linked && $wrong === 0, "fk=$fk, jobs naming a listed client=$named, linked=$linked, linked to a different client=$wrong"];
});
t('AA-MIG-3', 'A client used by a job cannot be deleted at the database level', function () use ($db) {
    $cid = (int)q('SELECT client_id FROM jd_uploads WHERE client_id IS NOT NULL LIMIT 1');
    if (!$cid) return [false, 'no linked job in this QA copy'];
    $db->beginTransaction();
    try { $db->exec('DELETE FROM clients WHERE id=' . $cid); $blocked = false; } catch (PDOException $e) { $blocked = str_contains($e->getMessage(), 'foreign key'); }
    $db->rollBack();
    return [$blocked, 'delete refused=' . yn($blocked)];
});

/* ------------------------------------------------------------ AA-LOCK */
t('AA-LOCK-1', 'A successful sign-in resets the failure count', function () use ($EMAIL, $PW, $UID) {
    for ($i = 0; $i < 3; $i++) signin($EMAIL, 'wrong-' . $i);
    $mid = (int)q('SELECT failed_login_count FROM users WHERE id=?', [$UID]);
    [$where] = signin($EMAIL, $PW);
    $after = (int)q('SELECT failed_login_count FROM users WHERE id=?', [$UID]);
    return [$mid === 3 && $where === 'dashboard' && $after === 0, "after 3 failures count=$mid, correct password -> /$where, count=$after"];
});
t('AA-LOCK-2', '4 failures say "Invalid email or password."; the 5th locks for 15 minutes; then even the correct password is refused; audited', function () use ($EMAIL, $PW, $UID, $auditCount) {
    $msgs = [];
    for ($i = 1; $i <= 5; $i++) $msgs[] = signin($EMAIL, 'wrong-pw-' . $i)[1];
    $secs = (int)q('SELECT TIMESTAMPDIFF(SECOND, NOW(), locked_until) FROM users WHERE id=?', [$UID]);
    [$where, $f] = signin($EMAIL, $PW);
    $ok = count(array_unique(array_slice($msgs, 0, 4))) === 1 && $msgs[0] === 'Invalid email or password.' && str_contains($msgs[4], 'locked for 15 more minutes')
        && $secs > 840 && $secs <= 900 && $where === 'login' && str_contains($f, 'Too many failed sign-in attempts') && $auditCount('login_locked') === 1;
    return [$ok, 'attempts 1-4: "' . $msgs[0] . '"; attempt 5: "' . $msgs[4] . "\"; lock seconds left=$secs; correct password -> /$where \"$f\"; login_locked audits=" . $auditCount('login_locked')];
});
t('AA-ADM-1', 'Admin sees "Locked" with an Unlock button; Unlock lets the user sign in again; audited', function () use ($sidA, $EMAIL, $PW, $UID, $auditCount) {
    $b = http('GET', '/user-management', [], $sidA)['body'];
    $row = '';
    if (preg_match('#<tr>(?:(?!</tr>).)*' . preg_quote($EMAIL, '#') . '.*?</tr>#s', $b, $m)) $row = $m[0];
    $badge = str_contains($row, '>Locked</span>');
    $btn = str_contains($row, 'value="admin-user-unlock"');
    $r = http('POST', '/user-management', ['_action' => 'admin-user-unlock', 'user_id' => $UID], $sidA);
    $flashOk = str_contains(html_entity_decode($r['body'], ENT_QUOTES), 'is unlocked and can sign in again');
    [$where] = signin($EMAIL, $PW);
    $ok = $badge && $btn && $flashOk && $where === 'dashboard' && q('SELECT locked_until FROM users WHERE id=?', [$UID]) === null && $auditCount('user_unlocked') === 1;
    return [$ok, 'Locked badge=' . yn($badge) . ', Unlock button=' . yn($btn) . ', message=' . yn($flashOk) . ", sign-in after unlock -> /$where, user_unlocked audits=" . $auditCount('user_unlocked')];
});
t('AA-LOCK-3', 'A lock ends by itself when its time is over', function () use ($db, $EMAIL, $PW, $UID) {
    $db->prepare('UPDATE users SET locked_until = NOW() - INTERVAL 1 MINUTE WHERE id=?')->execute([$UID]);
    [$where] = signin($EMAIL, $PW);
    return [$where === 'dashboard', "sign-in after the lock time -> /$where"];
});
t('AA-LOCK-4', 'An email with no account gets the same messages and the same lock (does not reveal which emails exist)', function () use ($TAG) {
    $nobody = "$TAG.nobody@example.test";
    $msgs = [];
    for ($i = 1; $i <= 6; $i++) $msgs[] = signin($nobody, 'wrong-' . $i)[1];
    $row = (int)q('SELECT COUNT(*) FROM login_throttle WHERE email_hash=?', [hash('sha256', $nobody)]);
    $stored = (int)q('SELECT COUNT(*) FROM login_throttle WHERE email_hash=?', [$nobody]);
    $ok = $msgs[0] === 'Invalid email or password.' && str_contains($msgs[4], 'locked for 15 more minutes') && str_contains($msgs[5], 'Too many failed sign-in attempts') && $row === 1 && $stored === 0;
    return [$ok, 'attempt 1: "' . $msgs[0] . '"; attempt 5: "' . $msgs[4] . '"; attempt 6: "' . substr($msgs[5], 0, 60) . '..."; stored as a hash only=' . yn($row === 1 && $stored === 0)];
});
t('AA-ADM-2', 'An Admin password reset clears a lock and records password_changed_at', function () use ($db, $sidA, $UID) {
    $db->prepare('UPDATE users SET locked_until = NOW() + INTERVAL 10 MINUTE, failed_login_count=2, password_changed_at=NULL WHERE id=?')->execute([$UID]);
    http('POST', '/user-management', ['_action' => 'admin-user-reset-password', 'user_id' => $UID], $sidA);
    $u = $db->query('SELECT locked_until, failed_login_count, password_changed_at, TIMESTAMPDIFF(SECOND, password_changed_at, NOW()) AS age FROM users WHERE id=' . $UID)->fetch();
    $ok = $u['locked_until'] === null && (int)$u['failed_login_count'] === 0 && $u['password_changed_at'] !== null && (int)$u['age'] < 120;
    return [$ok, 'locked_until=' . ($u['locked_until'] ?? 'empty') . ', failures=' . $u['failed_login_count'] . ', password changed ' . ($u['password_changed_at'] ? $u['age'] . 's ago' : 'not recorded')];
});
t('AA-ADM-3', 'The admin CLI scripts record the password change and clear a lock; the reset SQL clears lockout state', function () use ($APPDIR) {
    $r = (string)file_get_contents("$APPDIR/scripts/reset_admin_password.php");
    $c = (string)file_get_contents("$APPDIR/scripts/create_admin.php");
    $sql = (string)file_get_contents("$APPDIR/scripts/reset_transactional_data.sql");
    $ok = str_contains($r, 'password_changed_at=NOW(), failed_login_count=0, locked_until=NULL') && str_contains($c, 'password_changed_at=NOW()') && str_contains($sql, 'DELETE FROM login_throttle;') && str_contains($sql, 'UPDATE users SET failed_login_count = 0, locked_until = NULL;');
    $lint = '';
    foreach (['reset_admin_password.php', 'create_admin.php'] as $f) $lint .= trim((string)shell_exec('C:/xampp/php/php.exe -l ' . escapeshellarg("$APPDIR/scripts/$f") . ' 2>&1')) . ' ';
    return [$ok && substr_count($lint, 'No syntax errors') === 2, 'changes present=' . yn($ok) . ', ' . $lint];
});

/* ------------------------------------------------------------ AA-JOB */
$CLIENT = "QA Client $TAG";
t('AA-JOB-1', 'A new job stores client_id for its client (a new client is added to the client list)', function () use ($sidM, $CLIENT) {
    $form = ['_action' => 'process-ingestion', 'form_token' => bin2hex(random_bytes(16)), 'role_or_source' => 'QA Data Analyst', 'client_name' => $CLIENT, 'priority' => 'High', 'time_limit' => '30 Days', 'job_type' => 'Full-Time', 'vacancies' => '1',
        'jd_text' => "QA Data Analyst\nWe need a data analyst with SQL, Python, Excel and dashboard skills. " . bin2hex(random_bytes(8)) . "\nResponsibilities: reports, data cleaning, stakeholder updates.\nRequirements: 3+ years, SQL, Python, Power BI."];
    $q = http_build_query($form) . '&screening_questions%5B%5D=interested&screening_questions%5B%5D=notice_period';
    global $BASE;
    $ch = curl_init($BASE . '/opportunities');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 180, CURLOPT_COOKIE => 'PHPSESSID=' . $sidM, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $q . '&_csrf=aa19-csrf-' . $sidM]);
    curl_exec($ch); curl_close($ch);
    global $db;
    $job = $db->query('SELECT j.id, j.client_name, j.client_id, c.id AS cid FROM jd_uploads j LEFT JOIN clients c ON c.name=j.client_name WHERE j.client_name=' . $db->quote($CLIENT) . ' ORDER BY j.id DESC LIMIT 1')->fetch();
    if (!$job) return [false, 'no job was created'];
    return [(int)$job['client_id'] > 0 && (int)$job['client_id'] === (int)$job['cid'], 'job created, client_id=' . ($job['client_id'] ?? 'empty') . ', client list id=' . ($job['cid'] ?? 'missing')];
});

/* ------------------------------------------------------------ AA-CUR */
t('AA-CUR-1', 'Truncated table text shows the hand (pointer) cursor on hover; text that fits does not', function () use ($sidA) {
    $mk = '(function(){var t=document.createElement("table");t.className="hz-table";t.innerHTML="<tr><th>A</th><th>B</th></tr><tr><td id=aac1>"+"Long text that keeps going ".repeat(14)+"</td><td id=aac2>Short</td></tr>";var d=document.createElement("div");d.style.width="900px";d.appendChild(t);document.querySelector("main,.main,body").appendChild(d);return 1;})()';
    $chk = '(function(){function g(id){var c=document.querySelector("#"+id+" .hz-clamp-in");c.dispatchEvent(new MouseEvent("mouseover",{bubbles:true}));return getComputedStyle(c).cursor;}return {cut:g("aac1"),fits:g("aac2")};})()';
    $v = steps($sidA, '/profile', [['viewport' => [1400, 1000]], ['js' => $mk], ['wait' => 400], ['js' => $chk]])['values'][3];
    return [$v['cut'] === 'pointer' && $v['fits'] !== 'pointer' && $v['fits'] !== 'help', 'truncated cursor=' . $v['cut'] . ', fitting text cursor=' . $v['fits']];
});

t('AA-CUR-2', 'Truncated text uses the full column width before the "..."; long text alone does not make a column wider than about 26em', function () use ($sidA) {
    $mk = '(function(){var t=document.createElement("table");t.className="hz-table";t.style.width="1200px";t.innerHTML="<tr><th>A wide header that makes this column wider than the text cap on its own, wide wide wide</th><th>B</th><th>C</th></tr><tr><td id=aaw1>"+"Long text that keeps going ".repeat(12)+"</td><td id=aaw2>Short</td><td id=aaw3>Small</td></tr>";document.querySelector("main,.main,body").appendChild(t);'
        . 'var u=document.createElement("table");u.style.width="auto";u.innerHTML="<tr><th>X</th><th>Y</th></tr><tr><td id=aaw4>"+"Very long words in one cell ".repeat(20)+"</td><td>Y</td></tr>";document.querySelector("main,.main,body").appendChild(u);return 1;})()';
    $chk = '(function(){function w(id){var td=document.getElementById(id),c=td.querySelector(".hz-clamp-in"),cs=getComputedStyle(td);return {td:Math.round(td.clientWidth-parseFloat(cs.paddingLeft)-parseFloat(cs.paddingRight)),inner:Math.round(c.getBoundingClientRect().width),cut:c.scrollHeight>c.clientHeight+1,em:parseFloat(getComputedStyle(c).fontSize)};}return {a:w("aaw1"),d:w("aaw4")};})()';
    $v = steps($sidA, '/profile', [['viewport' => [1400, 1000]], ['js' => $mk], ['wait' => 400], ['js' => $chk]])['values'][3];
    [$a, $d] = [$v['a'], $v['d']];
    $ok = $a['cut'] && abs($a['inner'] - $a['td']) <= 1 && $a['td'] > 26 * $a['em'] && $d['cut'] && $d['td'] <= 26 * $d['em'] + 2;
    return [$ok, "wide column: text box {$a['inner']}px of {$a['td']}px (cut=" . yn($a['cut']) . "); column with only long text: {$d['td']}px (cap " . round(26 * $d['em']) . 'px)'];
});

/* ------------------------------------------------------------ AA-TM / AA-NAME / AA-EMPTY (fix19b) */
t('AA-TM-1', 'Team Matrix: Role and Organization dropdowns and a team member search on the table; no Apply form', function () use ($sidA) {
    $js = '(function(){var t=document.getElementById("teamMatrixTable");var a=t.closest(".hz-table-wrap")||t.parentElement;var bar=a.previousElementSibling;var p=document.getElementById("teamMatrixPanel");'
        . 'return {bar:!!bar&&bar.classList.contains("hz-tf-toolbar"),dd:bar?[].map.call(bar.querySelectorAll(".hz-tf-sum"),function(s){return s.textContent.trim();}):[],ph:bar&&bar.querySelector(".hz-tf-search")?bar.querySelector(".hz-tf-search").placeholder:"",form:!!p.querySelector("form[action*=team-matrix]"),apply:!!p.querySelector("button[data-hz-apply]")};})()';
    $v = steps($sidA, '/team-matrix', [['viewport' => [1400, 1000]], ['js' => $js]])['values'][1];
    $ok = $v['bar'] && in_array('All Roles', $v['dd'], true) && in_array('All Organizations', $v['dd'], true) && $v['ph'] === 'Search team member...' && !$v['form'] && !$v['apply'];
    return [$ok, 'dropdowns=[' . implode(' | ', $v['dd']) . '], search="' . $v['ph'] . '", old form=' . yn($v['form']) . ', Apply button=' . yn($v['apply'])];
});
t('AA-NAME-1', 'Name search looks only at the Candidate / Name column (not other columns); typing filters, clearing shows all', function () use ($sidA) {
    $mk = '(function(){var t=document.createElement("table");t.setAttribute("data-hz-filter",JSON.stringify({search:false,cols:[{col:"Status",always:true}]}));t.innerHTML="<tr><th>Candidate</th><th>Note</th><th>Status</th></tr><tr><td>Asha Rao</td><td>Zebra</td><td>Open</td></tr><tr><td>Ben Zebra</td><td>Plain</td><td>Open</td></tr><tr><td>Carl Moe</td><td>Zebra again</td><td>Closed</td></tr>";var d=document.createElement("div");d.id="aaNameHost";d.appendChild(t);document.querySelector("main,.main,body").appendChild(d);window.hzInitTableFilters(d);'
        . 'var s=d.querySelector(".hz-tf-search");if(!s)return {box:false};function vis(){return [].filter.call(t.rows,function(r,i){return i>0&&r.style.display!=="none"&&!r.classList.contains("hz-tf-nomatch");}).map(function(r){return r.cells[0].textContent;});}'
        . 's.value="zebra";s.dispatchEvent(new Event("input"));var a=vis();s.value="";s.dispatchEvent(new Event("input"));return {box:true,ph:s.placeholder,zebra:a,all:vis().length};})()';
    $v = steps($sidA, '/profile', [['js' => $mk]])['values'][0];
    if (empty($v['box'])) return [false, 'no search box'];
    return [$v['ph'] === 'Search candidate...' && $v['zebra'] === ['Ben Zebra'] && $v['all'] === 3, 'placeholder="' . $v['ph'] . '", "zebra" -> [' . implode(', ', $v['zebra']) . '], cleared -> ' . $v['all'] . ' rows'];
});
t('AA-NAME-2', 'Users list filtered on the server: the name search matches names, not email addresses', function () use ($sidA, $db) {
    $name = 'QA Name Search ' . bin2hex(random_bytes(3));
    $mail = 'zz' . bin2hex(random_bytes(4)) . '@example.test';
    $db->prepare("INSERT INTO users (email, hashed_password, full_name, organization_name, role, must_reset_password, is_active) VALUES (?,?,?,?, 'hr', 0, 0)")->execute([$mail, password_hash(bin2hex(random_bytes(8)), PASSWORD_BCRYPT), $name, 'QA Org']);
    $id = (int)$db->lastInsertId();
    try {
        $byName = http('GET', '/user-management?um_q=' . rawurlencode($name), [], $sidA)['body'];
        $byMail = http('GET', '/user-management?um_q=' . rawurlencode(substr($mail, 0, 10)), [], $sidA)['body'];
        $ph = preg_match('/class="hz-tf-search hz-tf-name" placeholder="([^"]+)"/', $byName, $m) ? $m[1] : '';
        $ok = str_contains($byName, $name) && !str_contains($byMail, $name) && $ph === 'Search name...';
        return [$ok, 'by name found=' . yn(str_contains($byName, $name)) . ', by email found=' . yn(str_contains($byMail, $name)) . ', placeholder="' . $ph . '"'];
    } finally { $db->exec('DELETE FROM users WHERE id=' . $id); }
});
t('AA-NAME-3', 'Feedback Tracker: candidate search box filters by candidate name', function () use ($sidM) {
    $js = '(function(){var s=document.getElementById("fbCandSearch");if(!s)return {box:false};var rows=[].slice.call(document.querySelectorAll(".fb-row"));var r={box:true,rows:rows.length};if(!rows.length)return r;var nm=rows[0].getAttribute("data-cand");s.value=nm.slice(0,4);s.dispatchEvent(new Event("input"));r.shown=rows.filter(function(t){return t.style.display!=="none";}).length;s.value="zzqq-nobody";s.dispatchEvent(new Event("input"));r.none=rows.filter(function(t){return t.style.display!=="none";}).length;s.value="";s.dispatchEvent(new Event("input"));r.back=rows.filter(function(t){return t.style.display!=="none";}).length;return r;})()';
    $v = steps($sidM, '/onboarding-feedback', [['js' => $js]])['values'][0];
    if (empty($v['box'])) return [false, 'no candidate search box'];
    $ok = $v['rows'] === 0 || ($v['shown'] >= 1 && $v['none'] === 0 && $v['back'] === $v['rows']);
    return [$ok, "rows={$v['rows']}" . (isset($v['shown']) ? ", part of a name -> {$v['shown']}, unknown name -> {$v['none']}, cleared -> {$v['back']}" : '')];
});
t('AA-EMPTY-1', 'Any table with no data shows the picture above its own message; section rows and filled tables are not changed', function () use ($sidA) {
    $mk = '(function(){var h=document.createElement("div");h.innerHTML="<table id=aae1><tr><th>A</th><th>B</th></tr><tr><td colspan=2 class=\"muted\">No widgets yet.</td></tr></table><table id=aae2><tr><th>A</th><th>B</th></tr><tr><td colspan=2><strong>Level 1</strong></td></tr><tr><td>x</td><td>y</td></tr></table><table id=aae3><tr><th>A</th><th>B</th></tr><tr><td colspan=2>There are no open jobs. <a href=\"#\">Upload one</a></td></tr></table>";document.querySelector("main,.main,body").appendChild(h);return 1;})()';
    $chk = '(function(){function g(id){var t=document.getElementById(id),e=t.querySelector(".hz-empty-state");return {img:!!(e&&e.querySelector("svg.hz-empty-img")),msg:e?e.textContent.trim():"",link:!!t.querySelector(".hz-empty-state a")};}return {a:g("aae1"),b:g("aae2"),c:g("aae3")};})()';
    $v = steps($sidA, '/profile', [['js' => $mk], ['wait' => 400], ['js' => $chk]])['values'][2];
    $ok = $v['a']['img'] && $v['a']['msg'] === 'No widgets yet.' && !$v['b']['img'] && $v['c']['img'] && $v['c']['link'];
    return [$ok, 'empty table: picture=' . yn($v['a']['img']) . ' msg="' . $v['a']['msg'] . '"; section row changed=' . yn($v['b']['img']) . '; message with a link: picture=' . yn($v['c']['img']) . ', link kept=' . yn($v['c']['link'])];
});
t('AA-EMPTY-2', 'Real page: an empty list shows the picture with the existing message (Recruiter with no reports: Evaluation Reports)', function () use ($db) {
    $rid = (int)$db->query("SELECT u.id FROM users u WHERE u.role='recruiter' AND u.is_active=1 AND NOT EXISTS (SELECT 1 FROM jd_assignments ja WHERE ja.assigned_to_user_id=u.id) AND NOT EXISTS (SELECT 1 FROM jd_uploads j WHERE j.user_id=u.id) ORDER BY u.id LIMIT 1")->fetchColumn();
    if (!$rid) return [true, 'skipped: no recruiter without jobs in this QA copy'];
    $sid = 'aa19r' . bin2hex(random_bytes(8)); mksess($rid, $sid);
    $js = '(function(){[].forEach.call(document.querySelectorAll(".hz-tab-bar [role=tab]"),function(t){t.click();});return [].map.call(document.querySelectorAll("table .hz-empty-state"),function(e){return {img:!!e.querySelector("svg,img"),msg:e.textContent.replace(/\s+/g," ").trim().slice(0,80)};});})()';
    $v = steps($sid, '/reports', [['viewport' => [1400, 1000]], ['wait' => 300], ['js' => $js]])['values'][2];
    $ok = is_array($v) && count($v) >= 1 && !array_filter($v, static fn($e) => !$e['img']) && in_array('No reports found.', array_column($v, 'msg'), true);
    return [$ok, count((array)$v) . ' empty table(s): ' . implode('; ', array_map(static fn($e) => '"' . $e['msg'] . '"', (array)$v))];
});

/* ------------------------------------------------------------ cleanup + LOG */
$jobIds = array_map('intval', $db->query('SELECT id FROM jd_uploads WHERE client_name=' . $db->quote($CLIENT))->fetchAll(PDO::FETCH_COLUMN));
foreach ($jobIds as $jid) {
    foreach (['jd_screening_questions', 'jd_assignments', 'skill_matrices'] as $tb) { try { $db->exec("DELETE FROM $tb WHERE source_material_id=$jid"); } catch (Throwable $e) {} }
    try { $db->exec("DELETE FROM jd_uploads WHERE id=$jid"); } catch (Throwable $e) { echo "note: job $jid kept: " . $e->getMessage() . "\n"; }
}
try { $db->prepare('DELETE FROM clients WHERE name=?')->execute([$CLIENT]); } catch (Throwable $e) {}
try { $db->exec('DELETE FROM users WHERE id=' . $UID); } catch (Throwable $e) { $db->exec('UPDATE users SET is_active=0 WHERE id=' . $UID); }
$db->prepare('DELETE FROM login_throttle WHERE email_hash=?')->execute([hash('sha256', "$TAG.nobody@example.test")]);
t('AA-LOG', 'No new PHP warnings or errors in the Apache log during this suite', function () use ($LOG, $logStart) {
    clearstatcache();
    if (!is_file($LOG)) return [true, 'no log file'];
    $new = (string)file_get_contents($LOG, false, null, $logStart);
    $bad = array_values(array_filter(explode("\n", $new), static fn($l) => preg_match('/PHP (Warning|Fatal|Parse|Notice|Deprecated)|Hirenza .* migration failed/', $l)));
    return [!$bad, $bad ? count($bad) . ' new: ' . substr($bad[0], 0, 200) : 'clean'];
});

foreach ($SIDS as $sid) @unlink(SESS_DIR . '/sess_' . $sid);
foreach ($JARS as $j) @unlink($j);
$pass = count(array_filter($results));
echo "\nGroup AA: $pass/" . count($results) . " passed\n";
exit($pass === count($results) ? 0 : 1);
