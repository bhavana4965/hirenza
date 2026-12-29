<?php
// Group U tests (fix11): php tests.php <BASE_URL> <DB_NAME>
//   U-NAV   Admin sidebar: Job Setup & Oversight has Dashboard, Role Templates, Onboarding Feedback and Notifications;
//           Administration keeps User Management, Clients, Master lists, Audit Log
//   U-ACC   Admin opens the job Dashboard, Role Templates and Onboarding Feedback (every organisation); Recruiters still cannot
//   U-TPL   Admin sees and can delete any organisation's custom template; an Account Manager still only their own
//   U-ICON  Administration pages use icon buttons (with tooltips) for row actions; forms and buttons line up
//   U-DIR   Recruiters Directory: Cards / List toggle sits above the cards and list, below the filters
// Creates and removes one tagged custom role template. Uses ../Q/browser.js (headless Edge, Node 22+).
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
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 's11-csrf-' . $sid, 'last_activity' => time()];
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
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($post + ['_csrf' => 's11-csrf-' . $sid]); }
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
    $f = tempnam(sys_get_temp_dir(), 's11steps');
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
$sidA = 's11a' . bin2hex(random_bytes(8)); mksess($admin, $sidA);
$sidM = 's11m' . bin2hex(random_bytes(8)); mksess($am, $sidM);
// visible state of the executive tabs on a page
$TABSTATE = '(function(){var bar=document.querySelector(".hz-tab-bar[role=tablist]");var ps=[].slice.call(document.querySelectorAll("[data-hz-tab]"));var h=document.querySelector(".hz-tab-hint");return {tabs:bar?[].map.call(bar.querySelectorAll("[role=tab]"),function(b){return b.textContent.replace(/ \\(\\d+\\)$/,"");}):[],active:bar&&bar.querySelector(".active")?bar.querySelector(".active").textContent.replace(/ \\(\\d+\\)$/,""):"",visible:ps.filter(function(p){return p.offsetParent!==null;}).map(function(p){return p.getAttribute("data-hz-tab");}),lazy:document.querySelectorAll("[data-hz-tab]>template[data-hz-lazy]").length,hint:!!h&&h.offsetParent!==null};})()';
$rec = (int)$db->query("SELECT id FROM users WHERE role='recruiter' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
$sidR = 's11r' . bin2hex(random_bytes(8)); mksess($rec, $sidR);
$am2 = (int)$db->query("SELECT id FROM users WHERE role='account_manager' AND is_active=1 AND id<>$am ORDER BY id LIMIT 1")->fetchColumn();
$sidM2 = '';
if ($am2) { $sidM2 = 's11n' . bin2hex(random_bytes(8)); mksess($am2, $sidM2); }
/** sidebar groups -> link labels */
function nav_groups(string $html): array {
    $out = []; $cur = '';
    if (!preg_match('/<aside class="sb sidebar">(.*?)<\/aside>/s', $html, $m)) return [];
    preg_match_all('/<div class="sb-g">(.*?)<\/div>|<a [^>]*class="[^"]*sb-i[^"]*"[^>]*>(.*?)<\/a>/s', $m[1], $mm, PREG_SET_ORDER);
    foreach ($mm as $x) {
        if (($x[1] ?? '') !== '') { $cur = html_entity_decode(strip_tags($x[1])); $out[$cur] = []; continue; }
        $lbl = trim(html_entity_decode(strip_tags($x[2] ?? '')));
        if ($lbl === 'Profile') break; // account links at the foot of the sidebar
        if ($cur !== '') $out[$cur][] = $lbl;
    }
    return $out;
}

/* ------------------------------------------------------------ U-NAV */
t('U-NAV-1', 'Admin sidebar: Job Setup & Oversight and Administration hold the agreed menus', function () use ($sidA) {
    $g = nav_groups(get('/admin-dashboard', $sidA)['body']);
    $job = $g['Job Setup & Oversight'] ?? []; $adm = $g['Administration'] ?? [];
    $ok = $job === ['Dashboard', 'Role Templates', 'Opportunities', 'Evaluation Reports', 'Onboarding Feedback', 'Closed Candidates', 'Notifications']
        && $adm === ['User Management', 'Clients', 'Master lists', 'Audit Log'];
    return [$ok, 'Job Setup & Oversight=[' . implode(', ', $job) . ']; Administration=[' . implode(', ', $adm) . ']'];
});
t('U-NAV-2', 'Account Manager sidebar is unchanged', function () use ($sidM) {
    $g = nav_groups(get('/dashboard', $sidM)['body']);
    $job = $g['Job Setup & Assignment'] ?? [];
    return [$job === ['My dashboard', 'Role Templates', 'Opportunities', 'Evaluation Reports', 'Onboarding Feedback', 'Notifications'] && !isset($g['Administration']), 'Job Setup & Assignment=[' . implode(', ', $job) . ']'];
});

/* ------------------------------------------------------------ U-ACC */
t('U-ACC-1', 'Admin opens Dashboard (job dashboard, not a redirect), Role Templates and Onboarding Feedback', function () use ($sidA) {
    $out = []; $ok = true;
    foreach (['/dashboard' => 'Dashboard', '/role-templates' => 'Role Templates', '/onboarding-feedback' => 'Onboarding Feedback'] as $p => $h) {
        $r = http('GET', $p, [], $sidA);
        $good = $r['code'] === 200 && str_contains($r['body'], '<h1>' . $h . '</h1>') && !has($r['body'], 'Access Denied') && !has($r['body'], 'do not have access');
        $ok = $ok && $good; $out[] = "$p={$r['code']}" . ($good ? '' : ' (wrong page)');
    }
    $d = get('/dashboard', $sidA)['body'];
    $ok = $ok && has($d, 'Assigned Jobs &amp; Status View') && has($d, 'across all organisations');
    return [$ok, implode(', ', $out) . ', job table=' . yn(has($d, 'Assigned Jobs &amp; Status View'))];
});
t('U-ACC-2', 'Admin sees every organisation: the job dashboard lists all jobs; Onboarding Feedback lists all onboarded candidates', function () use ($db, $sidA) {
    $jobs = (int)$db->query('SELECT COUNT(*) FROM jd_uploads')->fetchColumn();
    $notMine = (int)$db->query("SELECT COUNT(*) FROM jd_uploads j JOIN users u ON u.id=j.user_id WHERE u.role<>'admin'")->fetchColumn();
    $onb = $db->query("SELECT DISTINCT r.id FROM candidate_evaluation_reports r JOIN assessment_generations a ON a.id=r.assessment_generation_id JOIN jd_uploads j ON j.id=a.source_material_id WHERE COALESCE(r.is_onboarded,0)=1 OR LOWER(COALESCE(r.onboarding_decision,''))='onboarded'")->fetchAll(PDO::FETCH_COLUMN);
    $d = get('/dashboard', $sidA)['body'];
    preg_match_all('/openEditJobRoleModal\((\d+)\)/', $d, $m);
    $shown = count(array_unique($m[1]));
    $f = get('/onboarding-feedback', $sidA)['body'];
    $miss = array_filter($onb, static fn($id) => !str_contains($f, '"report_id":' . (int)$id));
    $ok = $jobs > 0 && $notMine > 0 && $shown === $jobs && $onb && !$miss;
    return [$ok, "jobs in DB=$jobs (owned by others=$notMine), on Admin dashboard=$shown; onboarded=" . count($onb) . ', missing on Admin feedback page=' . count($miss)];
});
t('U-ACC-3', 'Account Manager dashboard still shows only their own jobs', function () use ($db, $am, $sidM) {
    $own = (int)$db->query("SELECT COUNT(*) FROM jd_uploads WHERE user_id=$am")->fetchColumn();
    preg_match_all('/openEditJobRoleModal\((\d+)\)/', get('/dashboard', $sidM)['body'], $m);
    $shown = count(array_unique($m[1]));
    return [$shown === $own, "own jobs=$own, shown=$shown"];
});
t('U-ACC-4', 'Recruiter is still refused Role Templates, Onboarding Feedback and the onboarding actions', function () use ($sidR) {
    $a = http('GET', '/role-templates', [], $sidR); $b = http('GET', '/onboarding-feedback', [], $sidR);
    $c = http('POST', '/onboarding-feedback', ['_action' => 'open-onboarding-feedback', 'report_id' => 1], $sidR);
    $ok = $a['code'] === 403 && $b['code'] === 403 && $c['code'] === 403;
    return [$ok, "role-templates={$a['code']}, onboarding-feedback={$b['code']}, open-onboarding-feedback POST={$c['code']}"];
});
t('U-ACC-5', 'Admin may use the onboarding actions (open feedback goes to the page; a save for a missing record is refused politely, not 403)', function () use ($sidA) {
    $o = http('POST', '/onboarding-feedback', ['_action' => 'open-onboarding-feedback', 'report_id' => 1], $sidA);
    $s = http('POST', '/onboarding-feedback', ['_action' => 'save-onboarding-feedback', 'report_id' => 999999999], $sidA);
    $ok = $o['code'] === 200 && has($o['body'], '<h1>Onboarding Feedback</h1>') && $s['code'] === 200 && has($s['body'], 'not found or access denied');
    return [$ok, "open={$o['code']}, save missing record={$s['code']} message=" . yn(has($s['body'], 'not found or access denied'))];
});

/* ------------------------------------------------------------ U-TPL */
$TPLKEY = 'u11-' . bin2hex(random_bytes(4));
$db->prepare('INSERT INTO role_templates (user_id,template_key,role_title,description,dimensions,is_system) VALUES (?,?,?,?,?,0)')->execute([$am, $TPLKEY, 'U11 QA template', 'QA', json_encode([['name' => 'QA', 'weight' => 100, 'skills' => []]])]);
$TPLID = (int)$db->lastInsertId();
t('U-TPL-1', "Admin sees another user's custom template on Role Templates", function () use ($sidA, $TPLID) {
    $b = get('/role-templates', $sidA)['body'];
    return [has($b, 'U11 QA template') && has($b, 'deleteTemplateFromModal(' . $TPLID . ')'), 'listed=' . yn(has($b, 'U11 QA template')) . ', delete button=' . yn(has($b, 'deleteTemplateFromModal(' . $TPLID . ')'))];
});
t('U-TPL-2', "Another Account Manager cannot delete it; Admin can", function () use ($db, $sidA, $sidM2, $TPLID) {
    $left = static fn(): int => (int)$db->query('SELECT COUNT(*) FROM role_templates WHERE id=' . $TPLID)->fetchColumn();
    $other = 'no second AM';
    if ($sidM2 !== '') { http('POST', '/role-templates', ['_action' => 'delete-template', 'template_id' => $TPLID, 'return_to' => 'role-templates'], $sidM2); $other = $left() === 1 ? 'kept' : 'DELETED'; }
    http('POST', '/role-templates', ['_action' => 'delete-template', 'template_id' => $TPLID, 'return_to' => 'role-templates'], $sidA);
    $after = $left();
    return [($other === 'kept' || $other === 'no second AM') && $after === 0, "other AM delete: $other; after Admin delete: " . ($after ? 'still there' : 'gone')];
});

/* ------------------------------------------------------------ U-ICON */
t('U-ICON-1', 'Administration row actions are icon buttons with tooltips; no text buttons left', function () use ($sidA) {
    $um = get('/user-management', $sidA)['body']; $cl = get('/client-master', $sidA)['body'];
    $ml = get('/master-lists', $sidA)['body']; $al = get('/audit-log', $sidA)['body'];
    $txt = '/class="secondary btn-sm">(Save|Deactivate|Activate|Reactivate|Reset password|Rename|Delete|Run purge now|Interviews required|Email candidates|Active|Inactive)/';
    $old = preg_match($txt, $um . $cl . $ml . $al);
    $chk = [
        'users: Save role' => has($um, 'class="icon-action-btn" title="Save role"'),
        'users: Reset password' => has($um, 'title="Reset password" aria-label="Reset password"'),
        'users: Deactivate' => has($um, 'class="icon-action-btn icon-danger" title="Deactivate"'),
        'clients: 3 toggles per client' => preg_match_all('/class="icon-action-btn" title="[^"]*" aria-label="[^"]*" aria-pressed=/', $cl) === 3 * substr_count($cl, 'name="field" value="is_active"'),
        'master lists: Rename' => has($ml, 'title="Rename" aria-label="Rename"'),
        'audit: Run purge now' => has($al, 'aria-label="Run purge now"'),
        'audit: Reset / Export icons' => has($al, 'aria-label="Reset filters"') && has($al, 'aria-label="Export CSV"'),
    ];
    $bad = array_keys(array_filter($chk, static fn($v) => !$v));
    return [!$old && !$bad, 'old text buttons=' . yn((bool)$old) . ($bad ? ', missing: ' . implode(', ', $bad) : ', all icon buttons present')];
});
t('U-ICON-2', 'Administration forms: fields and buttons share one baseline; row icons sit on one line', function () use ($sidA) {
    $m = '(function(){var f=document.querySelector(".hz-adm-form");var bots=[];[].forEach.call(f.children,function(c){if(c.type==="hidden"||c.tagName==="DATALIST"||c.tagName==="NOSCRIPT"||c.classList.contains("hz-adm-hint"))return;var i=c.matches("label")&&!c.classList.contains("hz-adm-check")?c.querySelector("input,select"):c;if(i&&i.offsetParent!==null)bots.push(Math.round(i.getBoundingClientRect().bottom));});var row=document.querySelector(".hz-row-act");var tops=row?[].map.call(row.querySelectorAll(".icon-action-btn"),function(b){return Math.round(b.getBoundingClientRect().top);}):[];return {bots:bots,spread:bots.length?Math.max.apply(null,bots)-Math.min.apply(null,bots):-1,rowTops:tops.length?Math.max.apply(null,tops)-Math.min.apply(null,tops):0};})()';
    $ok = true; $out = [];
    foreach (['/user-management', '/client-master', '/master-lists', '/audit-log'] as $p) {
        $v = steps($sidA, $p, [['viewport' => [1400, 1000]], ['js' => $m]])['values'][1];
        $first = $p === '/audit-log' ? true : $v['spread'] <= 1; // audit filters wrap onto two lines; checked below
        $ok = $ok && $first && $v['rowTops'] <= 1;
        $out[] = basename($p) . ': form spread=' . $v['spread'] . 'px, row icons spread=' . $v['rowTops'] . 'px';
    }
    $al = steps($sidA, '/audit-log', [['viewport' => [1400, 1000]], ['js' => '(function(){var q=document.querySelector("#auditFilterForm input[name=q]").getBoundingClientRect(),b=document.querySelector("#auditFilterForm .hz-adm-btns").getBoundingClientRect();return Math.abs(Math.round(q.bottom)-Math.round(b.bottom));})()']])['values'][1];
    $ok = $ok && $al <= 1;
    return [$ok, implode('; ', $out) . '; audit Search vs buttons=' . $al . 'px'];
});

t('U-ICON-3', 'Administration inputs and dropdowns use the design style (also inside tables); sections are spaced apart', function () use ($sidA) {
    $m = '(function(){var bad=[];[].forEach.call(document.querySelectorAll(".hz-adm input:not([type=hidden]):not([type=checkbox]),.hz-adm select"),function(e){if(!e.offsetParent)return;var c=getComputedStyle(e);if(parseFloat(c.borderRadius)<8||parseFloat(c.borderTopWidth)>1||(e.tagName==="SELECT"&&c.backgroundImage.indexOf("svg")<0))bad.push((e.name||e.id||e.tagName)+" r="+c.borderRadius+" b="+c.borderTopWidth);});var ps=[].slice.call(document.querySelectorAll(".hz-adm .sec3 > *")).filter(function(e){return e.offsetParent&&e.getBoundingClientRect().height>0;});var minGap=999;for(var i=1;i<ps.length;i++){var g=Math.round(ps[i].getBoundingClientRect().top-ps[i-1].getBoundingClientRect().bottom);if(g<minGap)minGap=g;}var ss=[].slice.call(document.querySelectorAll(".hz-adm > .sec3")),secGap=999;for(var j=1;j<ss.length;j++){var h=Math.round(ss[j].getBoundingClientRect().top-ss[j-1].getBoundingClientRect().bottom);if(h<secGap)secGap=h;}return {bad:bad.slice(0,4),n:bad.length,minGap:minGap,secGap:ss.length>1?secGap:22};})()';
    $ok = true; $out = [];
    foreach (['/user-management', '/client-master', '/master-lists', '/audit-log'] as $p) {
        $v = steps($sidA, $p, [['viewport' => [1400, 1000]], ['js' => $m]])['values'][1];
        $good = $v['n'] === 0 && $v['minGap'] >= 8 && $v['secGap'] >= 20;
        $ok = $ok && $good;
        $out[] = basename($p) . ': off-design fields=' . $v['n'] . ($v['n'] ? ' (' . implode(', ', $v['bad']) . ')' : '') . ', smallest gap between blocks=' . $v['minGap'] . 'px, between sections=' . $v['secGap'] . 'px';
    }
    return [$ok, implode('; ', $out)];
});

/* ------------------------------------------------------------ U-DIR */
t('U-DIR-1', 'Recruiters Directory: Cards / List toggle is below the filters and directly above the cards (and the list)', function () use ($sidA) {
    $r = steps($sidA, '/recruiters-list', [['viewport' => [1400, 1000]], ['js' => '(function(){var t=document.querySelector(".hz-view-toggle"),f=document.querySelector(".dir-filter-bar"),g=document.getElementById("recruitersCardsGrid");var tr=t.getBoundingClientRect();var a={inFilters:!!t.closest(".panel")&&t.closest(".panel").contains(f),belowFilters:tr.top>f.getBoundingClientRect().bottom,aboveCards:tr.bottom<=g.getBoundingClientRect().top};document.querySelector("[data-dir-view=list]").click();var l=document.getElementById("recruitersListView");a.aboveList=tr.bottom<=l.getBoundingClientRect().top;a.list=l.offsetParent!==null;return a;})()']]);
    $v = $r['values'][1];
    return [!$v['inFilters'] && $v['belowFilters'] && $v['aboveCards'] && $v['aboveList'] && $v['list'], 'in filter panel=' . yn($v['inFilters']) . ', below filters=' . yn($v['belowFilters']) . ', above cards=' . yn($v['aboveCards']) . ', above list=' . yn($v['aboveList']) . ', list works=' . yn($v['list'])];
});

/* ------------------------------------------------------------ log + cleanup */
t('LOG', 'No PHP warnings or errors in the Apache log during this run', function () use ($LOG, $logStart) {
    $new = is_file($LOG) ? (string)file_get_contents($LOG, false, null, $logStart) : '';
    $bad = preg_grep('/PHP (Warning|Fatal|Parse|Notice|Deprecated)/', explode("\n", $new));
    return [!$bad, $bad ? substr(implode(' / ', $bad), 0, 300) : 'clean'];
});
$db->prepare('DELETE FROM role_templates WHERE template_key=?')->execute([$TPLKEY]);
foreach ($SIDS as $s) @unlink(SESS_DIR . '/sess_' . $s);
$pass = count(array_filter($results));
echo "U: $pass / " . count($results) . " passed\n";
exit($pass === count($results) ? 0 : 1);
