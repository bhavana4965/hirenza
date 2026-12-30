<?php
// Group W tests (fix15): php tests.php <BASE_URL> <DB_NAME>
//   W-ADM   User Management: an Admin's role is shown, not editable, and the server refuses to change it;
//           scripts/create_admin.php creates an Admin (temporary password, must change it, audit entry) and refuses a duplicate
//   W-APPLY Every Apply-filter button is disabled when the page loads, enabled once a filter changes, disabled again when undone
//   W-VT    Recruiters Directory view toggle: icons only (names kept as tooltips / for screen readers), compact
// Creates and removes one QA Admin account through the script. Uses ../Q/browser.js (headless Edge, Node 22+).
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
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 's15-csrf-' . $sid, 'last_activity' => time()];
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
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($post + ['_csrf' => 's15-csrf-' . $sid]); }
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
    $f = tempnam(sys_get_temp_dir(), 's15steps');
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
$admin2 = (int)$db->query("SELECT id FROM users WHERE role='admin' AND id<>$admin ORDER BY id LIMIT 1")->fetchColumn();
$am = (int)$db->query("SELECT id FROM users WHERE role='account_manager' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
$rec = (int)$db->query("SELECT id FROM users WHERE role IN ('recruiter','hr') AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
$sidA = 's15a' . bin2hex(random_bytes(8)); mksess($admin, $sidA);
$sidM = 's15m' . bin2hex(random_bytes(8)); mksess($am, $sidM);
$sidR = 's15r' . bin2hex(random_bytes(8)); mksess($rec, $sidR);

/* ------------------------------------------------------------ W-ADM */
t('W-ADM-1', "User Management shows another Admin's role as text, with no role form", function () use ($sidA, $admin2) {
    if (!$admin2) return [false, 'needs a second Admin'];
    $b = get('/user-management', $sidA)['body'];
    $form = (bool)preg_match('/name="_action" value="admin-user-role"><input type="hidden" name="user_id" value="' . $admin2 . '"/', $b);
    return [!$form && has($b, 'Admin roles cannot be changed'), 'role form for the other Admin=' . yn($form) . ', help text=' . yn(has($b, 'Admin roles cannot be changed'))];
});
t('W-ADM-2', "Changing an Admin's role is refused by the server", function () use ($db, $sidA, $admin2) {
    if (!$admin2) return [false, 'needs a second Admin'];
    $b = http('POST', '/user-management', ['_action' => 'admin-user-role', 'user_id' => $admin2, 'role' => 'recruiter'], $sidA)['body'];
    $role = (string)$db->query('SELECT role FROM users WHERE id=' . $admin2)->fetchColumn();
    return [$role === 'admin' && has($b, 'Admin roles cannot be changed here'), "role=$role, message=" . yn(has($b, 'Admin roles cannot be changed here'))];
});
t('W-ADM-3', 'scripts/create_admin.php creates an active Admin who must change the password, writes an audit entry, refuses a duplicate and bad input', function () use ($db, $APPDIR) {
    $script = $APPDIR . '/scripts/create_admin.php';
    if (!is_file($script)) return [false, 'script missing in ' . basename($APPDIR)];
    $em = 'w15.admin.' . bin2hex(random_bytes(3)) . '@example.test';
    $php = PHP_BINARY;
    exec(escapeshellarg($php) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($em) . ' ' . escapeshellarg('W15 QA Admin') . ' 2>&1', $out1, $rc1); // output (with the password) is not printed
    $u = $db->query('SELECT id, role, must_reset_password, is_active, hashed_password FROM users WHERE email=' . $db->quote($em))->fetch();
    $audit = $u ? (int)$db->query("SELECT COUNT(*) FROM audit_log WHERE action='admin_created_cli' AND entity_id=" . (int)$u['id'])->fetchColumn() : 0;
    $shown = (bool)preg_grep('/Temporary password/', $out1);
    exec(escapeshellarg($php) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($em) . ' ' . escapeshellarg('W15 QA Admin') . ' 2>&1', $out2, $rc2);
    exec(escapeshellarg($php) . ' ' . escapeshellarg($script) . ' not-an-email x 2>&1', $out3, $rc3);
    if ($u) { $db->exec('DELETE FROM audit_log WHERE action=\'admin_created_cli\' AND entity_id=' . (int)$u['id']); $db->exec('DELETE FROM users WHERE id=' . (int)$u['id']); }
    $ok = $rc1 === 0 && $u && $u['role'] === 'admin' && (int)$u['must_reset_password'] === 1 && (int)$u['is_active'] === 1 && str_starts_with((string)$u['hashed_password'], '$2y$') && $audit === 1 && $shown && $rc2 !== 0 && $rc3 !== 0;
    return [$ok, "created=" . yn((bool)$u) . ', role=' . ($u['role'] ?? '-') . ', must change password=' . yn($u && (int)$u['must_reset_password'] === 1) . ", audit entries=$audit, password shown once=" . yn($shown) . ", duplicate refused=" . yn($rc2 !== 0) . ', bad input refused=' . yn($rc3 !== 0)];
});
t('W-ADM-4', 'create_admin.php cannot be opened from a browser', function () {
    $r = http('GET', '/scripts/create_admin.php');
    return [$r['code'] === 403 || $r['code'] === 404, 'HTTP ' . $r['code']];
});

/* ------------------------------------------------------------ W-APPLY */
$APPLYJS = '(function(){[].forEach.call(document.querySelectorAll(".hz-tab-bar [role=tab]"),function(t){t.click();});var w=function(ms){return new Promise(function(r){setTimeout(r,ms);});};return w(400).then(function(){var bs=[].slice.call(document.querySelectorAll("button[data-hz-apply]"));var out=[];var chain=Promise.resolve();bs.forEach(function(b){chain=chain.then(function(){var f=b.form,r={label:b.textContent.trim(),load:b.disabled};var e=[].find.call(f.elements,function(x){return x.tagName==="SELECT"&&!x.multiple&&x.options.length>1&&x.name;})||[].find.call(f.elements,function(x){return x.tagName==="INPUT"&&(x.type==="text"||x.type==="search")&&x.name;});if(!e){r.field="";out.push(r);return;}r.field=e.name;var old=e.value,isSel=e.tagName==="SELECT",oi=isSel?e.selectedIndex:0;if(isSel){e.selectedIndex=(oi+1)%e.options.length;e.dispatchEvent(new Event("change",{bubbles:true}));}else{e.value=old+"x";e.dispatchEvent(new Event("input",{bubbles:true}));}return w(80).then(function(){r.changed=b.disabled;if(isSel){e.selectedIndex=oi;e.dispatchEvent(new Event("change",{bubbles:true}));}else{e.value=old;e.dispatchEvent(new Event("input",{bubbles:true}));}return w(80);}).then(function(){r.undone=b.disabled;out.push(r);});});});return chain.then(function(){return out;});});})()';
foreach ([['W-APPLY-1', 'Recruiter dashboard submissions filter', 'R', '/dashboard'], ['W-APPLY-2', 'Audit Log filter', 'A', '/audit-log'], ['W-APPLY-3', 'Team Matrix filter', 'A', '/team-matrix'], ['W-APPLY-4', 'Recruiters Directory filter', 'A', '/recruiters-list'], ['W-APPLY-5', 'Performance filter', 'M', '/yearly-performance']] as [$id, $what, $who, $path]) {
    t($id, "$what: Apply is disabled on load, enabled after a change, disabled again when undone", function () use ($who, $path, $APPLYJS, $sidA, $sidM, $sidR) {
        $sid = ['A' => $sidA, 'M' => $sidM, 'R' => $sidR][$who];
        $v = steps($sid, $path, [['viewport' => [1400, 1000]], ['js' => $APPLYJS]])['values'][1];
        if (!is_array($v) || !$v) return [false, 'no Apply button found on ' . $path];
        $ok = true; $out = [];
        foreach ($v as $r) {
            $good = $r['field'] !== '' && $r['load'] === true && $r['changed'] === false && $r['undone'] === true;
            $ok = $ok && $good;
            $out[] = $r['label'] . ': load=' . ($r['load'] ? 'disabled' : 'ENABLED') . ', after changing ' . $r['field'] . '=' . (($r['changed'] ?? true) ? 'DISABLED' : 'enabled') . ', undone=' . (($r['undone'] ?? false) ? 'disabled' : 'ENABLED');
        }
        return [$ok, implode('; ', $out)];
    });
}
t('W-APPLY-6', 'Every Apply-filter button in the app is covered by the guard', function () use ($APPDIR) {
    $src = (string)file_get_contents($APPDIR . '/index.php');
    preg_match_all('/<button type="submit"[^>]*>(Apply(?: Filters?)?)<\/button>/', $src, $m, PREG_SET_ORDER);
    $missing = array_filter($m, static fn($x) => !str_contains($x[0], 'data-hz-apply'));
    return [count($m) >= 5 && !$missing, count($m) . ' Apply buttons, without the guard: ' . count($missing)];
});

/* ------------------------------------------------------------ W-VT */
t('W-VT-1', 'Recruiters Directory toggle shows icons only, names kept as tooltips, compact, and still switches views', function () use ($sidA) {
    $v = steps($sidA, '/recruiters-list', [['viewport' => [1400, 1000]], ['js' => '(function(){var t=document.querySelector(".hz-view-toggle"),r=t.getBoundingClientRect(),bs=[].slice.call(t.querySelectorAll("button"));var l=document.querySelector("[data-dir-view=list]");l.click();var lv=document.getElementById("recruitersListView");var shown=!!lv&&lv.offsetParent!==null;document.querySelector("[data-dir-view=cards]").click();return {text:t.textContent.trim(),w:Math.round(r.width),h:Math.round(r.height),labels:bs.map(function(b){return (b.getAttribute("aria-label")||"")+"/"+(b.getAttribute("title")||"");}),svgs:t.querySelectorAll("svg").length,list:shown};})()']])['values'][1];
    $ok = $v['text'] === '' && $v['svgs'] === 2 && $v['labels'] === ['Card view/Card view', 'List view/List view'] && $v['w'] <= 80 && $v['h'] <= 36 && $v['list'];
    return [$ok, 'text="' . $v['text'] . '", icons=' . $v['svgs'] . ', labels=' . implode(', ', $v['labels']) . ", size={$v['w']}x{$v['h']}px, List view works=" . yn($v['list'])];
});

/* ------------------------------------------------------------ log + cleanup */
t('LOG', 'No PHP warnings or errors in the Apache log during this run', function () use ($LOG, $logStart) {
    $new = is_file($LOG) ? (string)file_get_contents($LOG, false, null, $logStart) : '';
    $bad = preg_grep('/PHP (Warning|Fatal|Parse|Notice|Deprecated)/', explode("\n", $new));
    return [!$bad, $bad ? substr(implode(' / ', $bad), 0, 300) : 'clean'];
});
foreach ($SIDS as $s) @unlink(SESS_DIR . '/sess_' . $s);
$pass = count(array_filter($results));
echo "W: $pass / " . count($results) . " passed\n";
exit($pass === count($results) ? 0 : 1);
