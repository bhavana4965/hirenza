<?php
// Group T tests (fix10): php tests.php <BASE_URL> <DB_NAME>
//   T-PERF  Performance opens on its Breakdown tab (the other tables are built when their tab is pressed)
//   T-PG    Performance tables show 5 rows at a time once they have more than 5, with a page bar;
//           the table search/filters and the pages work together
//   T-CAW   Candidate assessment status table fits its box at 1200 and 1400 px (Actions column not cut off)
// Read-only: changes no data. Uses ../Q/browser.js (headless Edge, Node 22+).
// Changes one QA candidate's screening status and restores it. Uses ../Q/browser.js (headless Edge, Node 22+).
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
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 's10-csrf-' . $sid, 'last_activity' => time()];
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
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($post + ['_csrf' => 's10-csrf-' . $sid]); }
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
    $f = tempnam(sys_get_temp_dir(), 's10steps');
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
$am = (int)$db->query("SELECT id FROM users WHERE role='account_manager' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
$sidA = 's10a' . bin2hex(random_bytes(8)); mksess($admin, $sidA);
$sidM = 's10m' . bin2hex(random_bytes(8)); mksess($am, $sidM);
// visible state of the executive tabs on a page
$TABSTATE = '(function(){var bar=document.querySelector(".hz-tab-bar[role=tablist]");var ps=[].slice.call(document.querySelectorAll("[data-hz-tab]"));var h=document.querySelector(".hz-tab-hint");return {tabs:bar?[].map.call(bar.querySelectorAll("[role=tab]"),function(b){return b.textContent.replace(/ \\(\\d+\\)$/,"");}):[],active:bar&&bar.querySelector(".active")?bar.querySelector(".active").textContent.replace(/ \\(\\d+\\)$/,""):"",visible:ps.filter(function(p){return p.offsetParent!==null;}).map(function(p){return p.getAttribute("data-hz-tab");}),lazy:document.querySelectorAll("[data-hz-tab]>template[data-hz-lazy]").length,hint:!!h&&h.offsetParent!==null};})()';
// rows of one table: all data rows, the ones shown, and its page bar
$PG = 'function(t){var rows=[].filter.call(t.rows,function(r){return !r.querySelector("th")&&!r.classList.contains("hz-tf-nomatch")&&!(r.cells.length===1&&r.cells[0].colSpan>1);});var w=t.closest(".panel"),bar=w?w.querySelector(".hz-tp-bar"):null,info=bar?bar.querySelector(".hz-pager-info"):null;return {total:rows.length,visible:rows.filter(function(r){return r.style.display!=="none";}).length,info:info?info.textContent:"",size:bar&&bar.querySelector("select")?bar.querySelector("select").value:""};}';

/* ------------------------------------------------------------ T-PERF */
t('T-PERF-1', 'Performance opens on Yearly Breakdown, the other tables are not built yet; it opens there again when the user comes back', function () use ($sidA, $TABSTATE) {
    $r = steps($sidA, '/yearly-performance', [
        ['js' => $TABSTATE],
        ['js' => '(function(){document.querySelectorAll(".hz-tab-bar [role=tab]")[1].click();return 1;})()'], ['js' => $TABSTATE],
        ['go' => '/profile'], ['go' => '/yearly-performance'], ['js' => $TABSTATE],
    ]);
    $v = $r['values'];
    [$a, $b, $c] = [$v[0], $v[2], $v[5]];
    $n = count($a['tabs']);
    $ok = ($a['tabs'][0] ?? '') === 'Yearly Breakdown' && $a['visible'] === ['Yearly Breakdown'] && $a['active'] === 'Yearly Breakdown' && !$a['hint'] && $a['lazy'] === $n - 1
        && $b['visible'] === [$a['tabs'][1]] && $c['visible'] === ['Yearly Breakdown'];
    return [$ok, 'tabs=[' . implode(' | ', $a['tabs']) . '], start=' . implode(',', $a['visible']) . ', hint=' . yn($a['hint']) . ', not built=' . $a['lazy'] . '/' . $n . ', pressed=' . implode(',', $b['visible']) . ', on return=' . implode(',', $c['visible'])];
});
t('T-PERF-2', 'A link with #perfOnboardedDetail still opens Who Onboarded; weekly view opens on Weekly Breakdown', function () use ($sidA, $TABSTATE) {
    $a = steps($sidA, '/yearly-performance#perfOnboardedDetail', [['js' => $TABSTATE]])['values'][0];
    $src = (string)file_get_contents($GLOBALS['APPDIR'] . '/index.php');
    $first = str_contains($src, '<div id="perfBreakdownPanel" class="panel" style="margin-bottom:18px" data-hz-tab-start="first" data-hz-tab="\'.e(ucfirst($periodType)).\' Breakdown">');
    return [$a['visible'] === ['Who Onboarded'] && $first, 'with #anchor=' . implode(',', $a['visible']) . ', first tab is the period Breakdown for every period=' . yn($first)];
});

/* ------------------------------------------------------------ T-PG */
t('T-PG-1', 'Every Performance table: at most 5 rows shown; a page bar only when it has more than 5', function () use ($sidA, $PG) {
    $r = steps($sidA, '/yearly-performance', [['js' => "(function(){var pg=$PG,out=[];[].forEach.call(document.querySelectorAll('.hz-tab-bar [role=tab]'),function(b){b.click();var p=document.getElementById(b.getAttribute('aria-controls'));var t=p.querySelector('table[data-hz-page]');out.push(t?Object.assign({tab:b.textContent.replace(/ \\(\\d+\\)$/,'')},pg(t)):{tab:b.textContent,missing:true});});return out;})()"]]);
    $ok = true; $txt = [];
    foreach ($r['values'][0] as $x) {
        if (!empty($x['missing'])) { $ok = false; $txt[] = $x['tab'] . ': no paged table'; continue; }
        $want = min(5, $x['total']);
        $good = $x['visible'] === $want && ($x['total'] > 5 ? str_starts_with($x['info'], 'Showing 1–5 of ' . $x['total'] . ' rows') && $x['size'] === '5' : $x['info'] === '');
        $ok = $ok && $good;
        $txt[] = $x['tab'] . ': ' . $x['visible'] . '/' . $x['total'] . ($x['info'] !== '' ? ' "' . $x['info'] . '"' : ' (no bar)');
    }
    return [$ok && count($r['values'][0]) === 4, implode('; ', $txt)];
});
// A 12-row table added to the real Performance page and set up by the page's own table script (no data is changed).
$DEMO = "(function(){var h='';for(var i=1;i<=12;i++)h+='<tr><td>Row '+i+'</td><td>'+(i%2?'Odd':'Even')+'</td></tr>';var d=document.createElement('div');d.className='panel';d.id='t10demo';d.innerHTML='<div style=\"overflow-x:auto\"><table data-hz-page=\"5\" data-hz-filter=\'{\"search\":\"Search...\",\"cols\":[\"Kind\"]}\'><tr><th>Name</th><th>Kind</th></tr>'+h+'</table></div>';document.querySelector('[data-hz-tab]').parentNode.appendChild(d);hzInitTableFilters(d);window.__t=d.querySelector('table');return 1;})()";
$ACT = fn(string $js) => "(function(){var pg=$PG,t=window.__t,bar=document.querySelector('#t10demo .hz-tp-bar');$js;var s=pg(t);s.shown=[].filter.call(t.rows,function(r){return r.cells[0].tagName==='TD'&&r.cells.length>1&&r.style.display!=='none';}).map(function(r){return r.cells[0].textContent.replace('Row ','');}).join(',');return s;})()";
$SIZE = fn(string $v) => "var s=bar.querySelector('select');s.value='$v';s.dispatchEvent(new Event('change'))";
$FIND = fn(string $q) => "var b=document.querySelector('#t10demo .hz-tf-search');b.value='$q';b.dispatchEvent(new Event('input'))";
t('T-PG-2', 'Page bar on a 12-row table: 5 rows, next page, rows per page 10 and All, back to 5', function () use ($sidA, $DEMO, $ACT, $SIZE) {
    $r = steps($sidA, '/yearly-performance', [['js' => $DEMO], ['js' => $ACT('')],
        ['js' => $ACT("bar.querySelector('button[aria-label=\"Next page\"]').click()")],
        ['js' => $ACT("bar.querySelector('button[aria-label=\"Next page\"]').click()")],
        ['js' => $ACT($SIZE('10'))], ['js' => $ACT($SIZE('0'))], ['js' => $ACT($SIZE('5'))]]);
    [, $a, $b, $c, $d, $e, $f] = $r['values'];
    $ok = $a['shown'] === '1,2,3,4,5' && $a['info'] === 'Showing 1–5 of 12 rows' && $a['size'] === '5'
        && $b['shown'] === '6,7,8,9,10' && $c['shown'] === '11,12' && $c['info'] === 'Showing 11–12 of 12 rows'
        && $d['visible'] === 10 && $e['visible'] === 12 && $f['shown'] === '1,2,3,4,5';
    return [$ok, 'page 1=' . $a['shown'] . ' "' . $a['info'] . '", page 2=' . $b['shown'] . ', page 3=' . $c['shown'] . ' "' . $c['info'] . '", 10 per page=' . $d['visible'] . ', All=' . $e['visible'] . ', back to 5=' . $f['shown']];
});
t('T-PG-3', 'Search and pages together: a search from page 3 starts again at page 1 and counts only matches; the bar goes when 5 or fewer match', function () use ($sidA, $DEMO, $ACT, $FIND) {
    $r = steps($sidA, '/yearly-performance', [['js' => $DEMO],
        ['js' => $ACT("bar.querySelector('button[aria-label=\"Page 3\"]').click()")],
        ['js' => $ACT($FIND('Odd'))],
        ['js' => $ACT($FIND('Row 1'))],
        ['js' => $ACT($FIND('zzzz'))],
        ['js' => $ACT($FIND(''))]]);
    [, $a, $b, $c, $d, $e] = $r['values'];
    $ok = $a['shown'] === '11,12' && $b['shown'] === '1,3,5,7,9' && $b['info'] === 'Showing 1–5 of 6 rows'
        && $c['shown'] === '1,10,11,12' && $c['info'] === '' && $d['visible'] === 0 && $e['shown'] === '1,2,3,4,5' && $e['info'] === 'Showing 1–5 of 12 rows';
    return [$ok, 'page 3=' . $a['shown'] . '; "Odd": ' . $b['shown'] . ' "' . $b['info'] . '"; "Row 1": ' . $c['shown'] . ($c['info'] === '' ? ' (no bar)' : ' "' . $c['info'] . '"') . '; no match: ' . $d['visible'] . ' shown; cleared: ' . $e['shown'] . ' "' . $e['info'] . '"'];
});
t('T-PG-4', 'Other pages keep their tables unpaged (only Performance tables carry data-hz-page)', function () use ($sidA) {
    $src = (string)file_get_contents($GLOBALS['APPDIR'] . '/index.php');
    $dash = get('/admin-dashboard', $sidA)['body'];
    return [substr_count($src, 'data-hz-page=\"5\"') + substr_count($src, 'data-hz-page="5"') === 4 && !str_contains($dash, 'data-hz-page'), 'markers in code=' . (substr_count($src, 'data-hz-page=\"5\"') + substr_count($src, 'data-hz-page="5"')) . ', on Executive Dashboard=' . yn(str_contains($dash, 'data-hz-page'))];
});

/* ------------------------------------------------------------ T-CAW */
t('T-CAW', 'Candidate assessment status: the table fits its box and every action button is fully visible at 1200 and 1400 px', function () use ($db) {
    $uid = (int)$db->query("SELECT u.id FROM users u JOIN assessment_invitations i ON i.invited_by_user_id=u.id WHERE u.role='recruiter' AND u.is_active=1 AND i.status<>'submitted' GROUP BY u.id ORDER BY COUNT(*) DESC LIMIT 1")->fetchColumn();
    if (!$uid) return [false, 'no recruiter with open invitations in QA'];
    $sid = 's10c' . bin2hex(random_bytes(8)); mksess($uid, $sid);
    $m = '(function(){var t=document.getElementById("assessStatusTable");if(!t)return null;var w=t.parentElement,wr=w.getBoundingClientRect(),bad=0,btns=t.querySelectorAll("tr td:last-child .icon-action-btn");[].forEach.call(btns,function(b){var r=b.getBoundingClientRect();if(r.width&&(r.right>wr.right+0.5||r.left<wr.left-0.5))bad++;});return {scroll:t.scrollWidth,box:w.clientWidth,btns:btns.length,cut:bad,rows:t.rows.length-1};})()';
    $r = steps($sid, '/assessment', [
        ['viewport' => [1200, 900]], ['js' => '(function(){document.getElementById("assessStatusPanelTab").click();return 1;})()'], ['wait' => 300], ['js' => $m],
        ['viewport' => [1400, 900]], ['wait' => 200], ['js' => $m],
    ]);
    $v = $r['values'];
    [$a, $b] = [$v[3], $v[6]];
    if (!is_array($a)) return [false, 'status table not found'];
    $ok = $a['btns'] > 0 && $a['scroll'] <= $a['box'] + 1 && $a['cut'] === 0 && $b['scroll'] <= $b['box'] + 1 && $b['cut'] === 0;
    return [$ok, 'rows=' . $a['rows'] . ', action buttons=' . $a['btns'] . '; 1200 px: table ' . $a['scroll'] . ' in box ' . $a['box'] . ', cut off=' . $a['cut'] . '; 1400 px: table ' . $b['scroll'] . ' in box ' . $b['box'] . ', cut off=' . $b['cut']];
});

/* ------------------------------------------------------------ log + cleanup */
t('LOG', 'No PHP warnings or errors in the Apache log during this run', function () use ($LOG, $logStart) {
    $new = is_file($LOG) ? (string)file_get_contents($LOG, false, null, $logStart) : '';
    $bad = preg_grep('/PHP (Warning|Fatal|Parse|Notice|Deprecated)/', explode("\n", $new));
    return [!$bad, $bad ? substr(implode(' / ', $bad), 0, 300) : 'clean'];
});
foreach ($SIDS as $s) @unlink(SESS_DIR . '/sess_' . $s);
$pass = count(array_filter($results));
echo "T: $pass / " . count($results) . " passed\n";
exit($pass === count($results) ? 0 : 1);
