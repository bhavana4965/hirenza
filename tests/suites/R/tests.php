<?php
// Group R tests (fix8): php tests.php <BASE_URL> <DB_NAME>
// Executive Suite pages show their tables in tabs (one table at a time); Recruiters Directory has role tabs.
//   R-HTML  the table panels carry tab labels and the tab script is on the page
//   R-TAB   in the browser: a tab bar, each tab shows its table, how the page opens (see tabs_ok), #anchor opens its tab
//   R-DIR   Recruiters Directory role tabs: counts, and pressing a tab filters the cards
// Read-only on existing data, except the session's directory filter. Uses ../Q/browser.js (headless Edge, Node 22+).
error_reporting(E_ALL);
$BASE = rtrim($argv[1] ?? 'http://localhost/talentAssessmentAI_qa', '/');
$DBN = $argv[2] ?? 'hz_qa';
if (strtolower($DBN) === 'talentassessmentdb') { fwrite(STDERR, "refusing live DB\n"); exit(2); }
$db = new PDO("mysql:host=localhost;dbname={$DBN};charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
const SESS_DIR = 'C:/xampp/tmp';
$LOG = 'C:/xampp/apache/logs/error.log';
$logStart = is_file($LOG) ? filesize($LOG) : 0;

$SIDS = [];
function mksess(int $uid, string $sid): void {
    global $db, $SIDS;
    $u = $db->query('SELECT * FROM users WHERE id=' . $uid)->fetch();
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 'r8-csrf-' . $sid, 'last_activity' => time()];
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
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($post + ['_csrf' => 'r8-csrf-' . $sid]); }
    curl_setopt_array($ch, $o);
    $body = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ['code' => $code, 'body' => $body];
}
function get(string $path, string $sid): array { return http('GET', $path, [], $sid); }
function has(string $body, string $needle): bool { return stripos($body, $needle) !== false; }
function yn(bool $b): string { return $b ? 'yes' : 'no'; }
function tabs_in(string $html): array { preg_match_all('/data-hz-tab="([^"]*)"/', $html, $m); return array_map(static fn($x) => html_entity_decode($x, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $m[1]); }
function browser(string $scenario, string $sid, string ...$args): array {
    global $BASE;
    $cmd = 'node ' . escapeshellarg(dirname(__DIR__) . '/Q/browser.js') . ' ' . escapeshellarg($scenario) . ' ' . escapeshellarg($BASE) . ' ' . escapeshellarg($sid) . ' ' . implode(' ', array_map('escapeshellarg', $args));
    $out = (string)shell_exec($cmd . ' 2>&1');
    $j = json_decode(trim((string)strrchr("\n" . trim($out), "\n")), true);
    return is_array($j) ? $j : ['error' => 'no JSON: ' . substr($out, 0, 200)];
}
$results = [];
function t(string $id, string $title, callable $fn): void {
    global $results;
    try { [$ok, $actual] = $fn(); } catch (Throwable $e) { $ok = false; $actual = 'Exception: ' . $e->getMessage() . ' @' . $e->getLine(); }
    $results[] = $ok;
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ' ' . $title . ' | ' . preg_replace('/\s+/', ' ', (string)$actual) . "\n";
}
/** Each press shows exactly the pressed tab's table. Opening the page again (fix9): the Executive Dashboard shows its first
 *  tab (Recent Team Submissions); Team Matrix and Performance show no table until a tab is pressed. */
function tabs_ok(array $r, array $want, bool $startsEmpty = false): array {
    if (!empty($r['error'])) return [false, 'browser: ' . $r['error']];
    $labels = array_map(static fn($t) => preg_replace('/ \(\d+\)$/', '', $t), (array)($r['initial']['tabs'] ?? []));
    $ok = $labels === $want && count($r['initial']['visible'] ?? []) === ($startsEmpty ? 0 : 1);
    foreach ((array)($r['clicks'] ?? []) as $i => $c) $ok = $ok && ($c['visible'] ?? []) === [$want[$i]] && preg_replace('/ \(\d+\)$/', '', (string)$c['active']) === $want[$i];
    $again = $startsEmpty ? '' : $want[0];
    $ok = $ok && preg_replace('/ \(\d+\)$/', '', (string)($r['afterReload']['active'] ?? '')) === $again && ($r['afterReload']['visible'] ?? []) === ($startsEmpty ? [] : [$again]);
    return [$ok, 'tabs=[' . implode(' | ', (array)($r['initial']['tabs'] ?? [])) . '], visible at start=' . count($r['initial']['visible'] ?? []) . ', opened again=' . (($r['afterReload']['active'] ?? '') ?: '(no tab)')];
}

$S = ['admin' => 'r8adm' . bin2hex(random_bytes(5)), 'am' => 'r8am' . bin2hex(random_bytes(5)), 'hr' => 'r8hr' . bin2hex(random_bytes(5))];
$HR = (int)$db->query("SELECT id FROM users WHERE role='hr' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
mksess(657, $S['admin']); mksess(70, $S['am']); if ($HR) mksess($HR, $S['hr']);
$PAGES = [
    '/admin-dashboard' => ['Recent Team Submissions', 'Recent Resume Submissions', 'Pending & Overdue Job Roles'],
    '/team-matrix' => ['Team Matrix', 'Candidate Recruitment Performance'],
    '/yearly-performance' => ['Yearly Breakdown', 'Who Submitted', 'Who Onboarded', 'Pending & Overdue Job Roles'],
];

/* ============================================================ markup */
foreach ($PAGES as $path => $want) {
    t('R-HTML' . $path, "$path: table panels carry the tab labels; the tab script is on the page", function () use ($S, $path, $want) {
        $b = get($path, $S['admin'])['body'];
        $got = tabs_in($b);
        return [$got === $want && has($b, 'window.hzTabShow='), 'labels=[' . implode(' | ', $got) . '], script=' . yn(has($b, 'window.hzTabShow='))];
    });
}
t('R-HTML-roles', 'Account Manager and HR see the same tabs on the Executive Dashboard', function () use ($S, $HR) {
    $am = tabs_in(get('/admin-dashboard', $S['am'])['body']);
    $hr = $HR ? tabs_in(get('/admin-dashboard', $S['hr'])['body']) : ['(no HR user)'];
    $want = ['Recent Team Submissions', 'Recent Resume Submissions', 'Pending & Overdue Job Roles'];
    return [$am === $want && $hr === $want, 'AM=[' . implode(' | ', $am) . '], HR=[' . implode(' | ', $hr) . ']'];
});

/* ============================================================ in the browser */
foreach ($PAGES as $path => $want) {
    t('R-TAB' . $path, "$path in the browser: one table at a time, each tab shows its table; how the page opens", function () use ($S, $path, $want) {
        return tabs_ok(browser('tabs', $S['admin'], $path), $want, $path !== '/admin-dashboard');
    });
}
t('R-TAB-anchor', 'A link to /yearly-performance#perfOnboardedDetail opens the Who Onboarded tab', function () use ($S) {
    $r = browser('tabs', $S['admin'], '/yearly-performance#perfOnboardedDetail');
    $ok = empty($r['error']) && str_starts_with((string)($r['initial']['active'] ?? ''), 'Who Onboarded') && ($r['initial']['visible'] ?? []) === ['Who Onboarded'];
    return [$ok, ($r['error'] ?? '') . ' active=' . ($r['initial']['active'] ?? '')];
});

/* ============================================================ Recruiters Directory */
t('R-DIR-1', 'Recruiters Directory: role tabs All / Account Managers / HR / Recruiters; the counts add up', function () use ($S) {
    http('POST', '/', ['_action' => 'filter-directory', 'dir_cmd' => 'reset'], $S['admin']);
    $b = get('/recruiters-list', $S['admin'])['body'];
    preg_match_all('/name="role_tab" value="([a-z_]+)"[^>]*>([^<(]+) \((\d+)\)</', $b, $m, PREG_SET_ORDER);
    $tabs = []; foreach ($m as $x) $tabs[$x[1]] = [trim($x[2]), (int)$x[3]];
    $sum = array_sum(array_map(static fn($v) => $v[1], array_diff_key($tabs, ['all' => 1])));
    $ok = array_keys($tabs) === ['all', 'account_manager', 'hr', 'recruiter'] && ($tabs['all'][1] ?? -1) === $sum && ($tabs['hr'][0] ?? '') === 'HR' && ($tabs['recruiter'][0] ?? '') === 'Recruiters';
    return [$ok, implode(', ', array_map(static fn($k, $v) => "$k={$v[0]} ({$v[1]})", array_keys($tabs), $tabs))];
});
t('R-DIR-2', 'Pressing the HR tab shows only HR cards and marks the tab selected', function () use ($S) {
    $b = http('POST', '/', ['_action' => 'filter-directory', 'q' => '', 'role' => 'all', 'status' => 'all', 'role_tab' => 'hr'], $S['admin'])['body'];
    $roles = preg_match_all('/<div class="dir-card[^"]*">.*?<span class="badge">([^<]+)<\/span>/s', $b, $m) ? array_unique($m[1]) : [];
    $active = (bool)preg_match('/name="role_tab" value="hr" class="tab-btn btn-sm active" role="tab" aria-selected="true"/', $b);
    http('POST', '/', ['_action' => 'filter-directory', 'dir_cmd' => 'reset'], $S['admin']);
    return [array_values($roles) === ['HR'] || ($roles === [] && has($b, 'No team members match')) ? $active : false, 'card roles=[' . implode(', ', $roles) . '], HR tab selected=' . yn($active)];
});
t('R-DIR-3', 'In the browser: each role tab reloads the page with that tab selected', function () use ($S) {
    $r = browser('tabs', $S['admin'], '/recruiters-list');
    $act = array_map(static fn($c) => preg_replace('/ \(\d+\)$/', '', (string)$c['active']), (array)($r['clicks'] ?? []));
    http('POST', '/', ['_action' => 'filter-directory', 'dir_cmd' => 'reset'], $S['admin']);
    return [empty($r['error']) && $act === ['All', 'Account Managers', 'HR', 'Recruiters'], ($r['error'] ?? '') . ' selected after each press: ' . implode(', ', $act)];
});

/* ============================================================ logs */
t('LOG', 'No PHP warnings, notices or fatal errors for this app during the run', function () use ($LOG, $logStart) {
    clearstatcache();
    $new = is_file($LOG) ? (string)file_get_contents($LOG, false, null, $logStart) : '';
    $dir = basename((string)parse_url($GLOBALS['BASE'], PHP_URL_PATH));
    $bad = array_values(array_filter(explode("\n", $new), static fn($l) => preg_match('/PHP (Warning|Notice|Fatal|Deprecated)|Uncaught/i', $l) && stripos($l, $dir) !== false));
    return [!$bad, $bad ? count($bad) . ' line(s): ' . substr($bad[0], 0, 220) : 'clean'];
});

foreach ($SIDS as $sid) @unlink(SESS_DIR . '/sess_' . $sid);
$n = count($results); $p = count(array_filter($results));
echo "$n cases, $p passed, " . ($n - $p) . " failed\n";
exit($n === $p ? 0 : 1);
