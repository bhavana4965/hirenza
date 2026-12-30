<?php
// Group Z tests (fix18): php tests.php <BASE_URL> <DB_NAME>
//   Z-DD    Tables use dropdown filters instead of a search box (Recent Team Submissions, Assigned Jobs & Status View,
//           Assigned Jobs, Evaluation Reports, Users, Clients, Master lists, Closed Candidates tabs)
//   Z-FIND  A long dropdown has a box that narrows its options as you type
//   Z-TM    Team Matrix opens on the Team Matrix tab
//   Z-FB    Post-Onboarding Feedback Tracker: Job Role dropdown instead of the search box, and it filters
//   Z-EMPTY Closed Candidates: empty tabs show a picture with the existing message
//   Z-CLAMP Table cells show one line with "..." and the full text as a tooltip on hover
// Z-DD-7 marks one QA report rejected and one resume disqualified for the check, then restores both.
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
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image'] ?? null], 'csrf' => 'z18-csrf-' . $sid];
    if (array_key_exists('session_version', $u)) { $data['session_version'] = (int)$u['session_version']; $data['user']['session_version'] = (int)$u['session_version']; }
    $s = '';
    foreach ($data as $k => $v) $s .= $k . '|' . serialize($v);
    file_put_contents(SESS_DIR . '/sess_' . $sid, $s);
    $SIDS[] = $sid;
}
function yn(bool $b): string { return $b ? 'yes' : 'no'; }
function browser(string $scenario, string $sid, string ...$args): array {
    global $BASE;
    $cmd = 'node ' . escapeshellarg(dirname(__DIR__) . '/Q/browser.js') . ' ' . escapeshellarg($scenario) . ' ' . escapeshellarg($BASE) . ' ' . escapeshellarg($sid) . ' ' . implode(' ', array_map('escapeshellarg', $args));
    $out = (string)shell_exec($cmd . ' 2>&1');
    $j = json_decode(trim((string)strrchr("\n" . trim($out), "\n")), true);
    return is_array($j) ? $j : ['error' => 'no JSON: ' . substr($out, 0, 200)];
}
function steps(string $sid, string $path, array $steps): array {
    $f = tempnam(sys_get_temp_dir(), 'z18steps');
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
$sidA = 'z18a' . bin2hex(random_bytes(8)); mksess($admin, $sidA);
$sidM = 'z18m' . bin2hex(random_bytes(8)); mksess($am, $sidM);

// Finds the table whose headers include all of $heads (after opening every tab) and describes its filter toolbar.
function toolbar_js(array $heads): string {
    return '(function(){[].forEach.call(document.querySelectorAll(".hz-tab-bar [role=tab]"),function(t){t.click();});'
        . 'var want=' . json_encode($heads) . ';var tb=[].find.call(document.querySelectorAll("table"),function(t){var h=[].map.call(t.querySelectorAll("th"),function(x){return x.textContent.replace(/\s+/g," ").trim();});return want.every(function(w){return h.indexOf(w)!==-1;});});'
        . 'if(!tb)return {found:false};var a=tb.closest(".hz-table-wrap")||(tb.parentElement&&/overflow/.test(tb.parentElement.getAttribute("style")||"")?tb.parentElement:null)||tb;var bar=a.previousElementSibling;'
        . 'if(!bar||!bar.classList.contains("hz-tf-toolbar"))return {found:true,toolbar:false,rows:tb.querySelectorAll("tbody tr,tr").length};'
        . 'return {found:true,toolbar:true,server:bar.classList.contains("hz-srv-toolbar"),search:!!bar.querySelector(".hz-tf-search"),ph:(bar.querySelector(".hz-tf-search")||{}).placeholder||"",dd:[].map.call(bar.querySelectorAll(".hz-tf-sum"),function(s){return s.textContent.trim();})};})()';
}
function check_dd(string $id, string $title, string $sid, string $path, array $heads, array $wantDd, ?string $nameSearch = null): void {
    t($id, $title, function () use ($sid, $path, $heads, $wantDd, $nameSearch) {
        $v = steps($sid, $path, [['viewport' => [1400, 1000]], ['js' => toolbar_js($heads)]])['values'][1];
        if (empty($v['found'])) return [false, 'table not found on ' . $path];
        if (empty($v['toolbar'])) return [false, 'no filter toolbar (rows=' . ($v['rows'] ?? '?') . ')'];
        $missing = array_values(array_filter($wantDd, static fn($w) => !in_array($w, $v['dd'], true)));
        $searchOk = $nameSearch === null ? !$v['search'] : $v['ph'] === $nameSearch;
        return [$searchOk && !$missing, 'search box=' . ($v['search'] ? '"' . $v['ph'] . '"' : 'none') . ', dropdowns=[' . implode(' | ', $v['dd']) . ']' . ($missing ? ', MISSING ' . implode(', ', $missing) : '') . ($v['server'] ? ' (server-paged)' : '')];
    });
}

/* ------------------------------------------------------------ Z-DD */
check_dd('Z-DD-1', 'Recent Team Submissions: Job Role and Team Member dropdowns', $sidA, '/admin-dashboard', ['Candidate', 'Job Role', 'Team Member'], ['All Job Roles', 'All Team Members'], 'Search candidate...');
check_dd('Z-DD-3', 'Assigned Jobs & Status View: Job Role and Client Name dropdowns', $sidM, '/dashboard', ['Job Role', 'Client Name', 'Vacancies Filled'], ['All Job Roles', 'All Client Names']);
check_dd('Z-DD-4', 'Assigned Jobs (Admin): Job Role, Client Name, Account Manager and Status dropdowns', $sidA, '/opportunities', ['Job Role', 'Client Name', 'Account Manager', 'Recruiters'], ['All Job Roles', 'All Client Names', 'All Account Managers', 'All Statuses']);
check_dd('Z-DD-5', 'Evaluation Reports (Admin): Job Role, Client, Owner, Owner role and Status dropdowns', $sidA, '/reports', ['Candidate', 'Job Role', 'Client', 'Owner', 'Owner role'], ['All Job Roles', 'All Clients', 'All Owners', 'All Owner roles', 'All Statuses'], 'Search candidate...');
check_dd('Z-DD-8', 'Users: Organization dropdown (with Role)', $sidA, '/user-management', ['Name', 'Email', 'Organization'], ['All Organizations', 'All Roles'], 'Search name...');
check_dd('Z-DD-9', 'Clients: Client dropdown', $sidA, '/client-master', ['Client', 'Client interviews required'], ['All Clients']);
check_dd('Z-DD-10a', 'Master lists: Value dropdown', $sidA, '/master-lists', ['Value', 'Status', 'In use'], ['All Values']);
check_dd('Z-DD-10b', 'Master lists (Locations): Value and State / country dropdowns', $sidA, '/master-lists?list=location', ['Value', 'State / country'], ['All Values', 'All State / countries']);
// Stage one closed and one disqualified candidate (restored below).
$stRep = $db->query("SELECT r.id, r.onboarding_decision, r.closed_reason, r.closed_by_user_id, r.closed_at FROM candidate_evaluation_reports r JOIN assessment_generations a ON a.id=r.assessment_generation_id JOIN jd_uploads j ON j.id=a.source_material_id ORDER BY r.id DESC LIMIT 1")->fetch() ?: null;
$stRes = $db->query("SELECT id, screening_status, disqualified_at, disqualified_by FROM candidate_resumes WHERE COALESCE(is_deleted_from_match,0)=0 AND source_material_id IS NOT NULL ORDER BY id DESC LIMIT 1")->fetch() ?: null;
if ($stRep) $db->prepare("UPDATE candidate_evaluation_reports SET onboarding_decision='rejected', closed_reason='Rejected by Admin (Z test)', closed_by_user_id=?, closed_at=NOW() WHERE id=?")->execute([$admin, $stRep['id']]);
if ($stRes) $db->prepare("UPDATE candidate_resumes SET screening_status='Rejected', disqualified_at=NOW(), disqualified_by=? WHERE id=?")->execute([$admin, $stRes['id']]);
$hasClosed = (int)$db->query("SELECT COUNT(*) FROM candidate_evaluation_reports WHERE onboarding_decision IN ('rejected','offer_declined')")->fetchColumn();
$hasDq = (int)$db->query("SELECT COUNT(*) FROM candidate_resumes WHERE screening_status='Rejected' AND disqualified_at IS NOT NULL AND COALESCE(is_deleted_from_match,0)=0")->fetchColumn();
if ($hasClosed) check_dd('Z-DD-7a', 'Closed Candidates, Rejected & Offer Declined: Job Role, Client and Status dropdowns', $sidA, '/closed-candidates', ['Candidate', 'Closed by'], ['All Job Roles', 'All Clients', 'All Statuses'], 'Search candidate...');
else t('Z-DD-7a', 'Closed Candidates, Rejected & Offer Declined filters', fn() => [true, 'skipped: no closed candidates in this QA copy']);
if ($hasDq) check_dd('Z-DD-7b', 'Closed Candidates, Disqualified: Job Role and Client dropdowns', $sidA, '/closed-candidates', ['Candidate', 'Disqualified by'], ['All Job Roles', 'All Clients'], 'Search candidate...');
else t('Z-DD-7b', 'Closed Candidates, Disqualified filters', fn() => [true, 'skipped: no disqualified candidates in this QA copy']);

if ($stRep) $db->prepare("UPDATE candidate_evaluation_reports SET onboarding_decision=?, closed_reason=?, closed_by_user_id=?, closed_at=? WHERE id=?")->execute([$stRep['onboarding_decision'], $stRep['closed_reason'], $stRep['closed_by_user_id'], $stRep['closed_at'], $stRep['id']]);
if ($stRes) $db->prepare("UPDATE candidate_resumes SET screening_status=?, disqualified_at=?, disqualified_by=? WHERE id=?")->execute([$stRes['screening_status'], $stRes['disqualified_at'], $stRes['disqualified_by'], $stRes['id']]);
t('Z-DD-7c', 'The staged closed and disqualified rows were restored', function () use ($db, $stRep, $stRes) {
    $a = $stRep ? $db->query('SELECT onboarding_decision, closed_reason FROM candidate_evaluation_reports WHERE id=' . (int)$stRep['id'])->fetch() : null;
    $b = $stRes ? $db->query('SELECT screening_status, disqualified_at FROM candidate_resumes WHERE id=' . (int)$stRes['id'])->fetch() : null;
    $ok = (!$stRep || ($a['onboarding_decision'] === $stRep['onboarding_decision'] && $a['closed_reason'] === $stRep['closed_reason'])) && (!$stRes || ($b['screening_status'] === $stRes['screening_status'] && $b['disqualified_at'] === $stRes['disqualified_at']));
    return [$ok, 'report restored=' . yn(!$stRep || $a['onboarding_decision'] === $stRep['onboarding_decision']) . ', resume restored=' . yn(!$stRes || $b['screening_status'] === $stRes['screening_status'])];
});

/* ------------------------------------------------------------ Z-FIND */
t('Z-FIND-1', 'A dropdown with more than 8 options has a find box; typing narrows the options, clearing shows them all', function () use ($sidA) {
    $js = '(function(){[].forEach.call(document.querySelectorAll(".hz-tab-bar [role=tab]"),function(t){t.click();});var dd=[].find.call(document.querySelectorAll(".hz-tf-multi:not(details)"),function(d){return d.querySelectorAll(".hz-tf-menu label[role=option]").length>8;});'
        . 'var small=[].find.call(document.querySelectorAll(".hz-tf-multi:not(details)"),function(d){return d.querySelectorAll(".hz-tf-menu label[role=option]").length<=8;});'
        . 'if(!dd)return {found:false,smallHasFind:small?!!small.querySelector(".hz-tf-find"):null};dd.querySelector(".hz-tf-btn").click();var f=dd.querySelector(".hz-tf-find");if(!f)return {found:true,find:false};'
        . 'var opts=[].slice.call(dd.querySelectorAll(".hz-tf-menu label[role=option]"));var first=opts[0].textContent.trim();var q=first;f.value=q;f.dispatchEvent(new Event("input"));'
        . 'var vis=opts.filter(function(l){return l.style.display!=="none";});var allMatch=vis.every(function(l){return l.textContent.toLowerCase().indexOf(q.toLowerCase())!==-1;});'
        . 'f.value="zzqq-no-such";f.dispatchEvent(new Event("input"));var none=dd.querySelector(".hz-tf-none").style.display!=="none";f.value="";f.dispatchEvent(new Event("input"));'
        . 'return {found:true,find:true,focused:document.activeElement===f,total:opts.length,q:q,shown:vis.length,allMatch:allMatch,none:none,back:opts.filter(function(l){return l.style.display!=="none";}).length,smallHasFind:small?!!small.querySelector(".hz-tf-find"):null};})()';
    foreach (['/reports', '/admin-dashboard', '/user-management', '/opportunities'] as $p) {
        $v = steps($sidA, $p, [['viewport' => [1400, 1000]], ['js' => $js]])['values'][1];
        if (!empty($v['found'])) {
            $ok = $v['find'] && $v["shown"] >= 1 && $v["shown"] < $v["total"] && $v['allMatch'] && $v['none'] && $v['back'] === $v['total'] && $v['smallHasFind'] !== true;
            return [$ok, "$p: options={$v['total']}, typed \"{$v['q']}\" -> {$v['shown']} shown (all match=" . yn($v['allMatch']) . '), nonsense -> "No matching options" ' . yn($v['none']) . ", cleared -> {$v['back']}, focus on open=" . yn((bool)$v['focused']) . ', short list has box=' . yn((bool)$v['smallHasFind'])];
        }
    }
    // No long list in this QA copy: build a 12-row table on the page and let the filter script set it up.
    $mk = '(function(){var t=document.createElement("table");t.setAttribute("data-hz-filter",JSON.stringify({search:false,cols:[{col:"Job Role",always:true},{col:"Kind",always:true}]}));var h="<tr><th>Job Role</th><th>Kind</th></tr>";for(var i=1;i<=12;i++)h+="<tr><td>Role "+(i<10?"0":"")+i+(i%3?" Analyst":" Engineer")+"</td><td>"+(i%2?"A":"B")+"</td></tr>";t.innerHTML=h;var d=document.createElement("div");d.id="zFindHost";d.appendChild(t);document.querySelector("main,.main,body").appendChild(d);window.hzInitTableFilters(d);return 1;})()';
    $v = steps($sidA, '/profile', [['viewport' => [1400, 1000]], ['js' => $mk], ['js' => $js]])['values'][2];
    if (empty($v['found'])) return [false, 'synthetic table got no long dropdown'];
    $ok = $v["find"] && $v["shown"] >= 1 && $v["shown"] < $v["total"] && $v["allMatch"] && $v['none'] && $v['back'] === $v['total'] && $v['smallHasFind'] === false;
    return [$ok, "synthetic 12-row table: options={$v['total']}, typed \"{$v['q']}\" -> {$v['shown']} shown (all match=" . yn($v['allMatch']) . '), nonsense -> "No matching options" ' . yn($v['none']) . ", cleared -> {$v['back']}, focus on open=" . yn((bool)$v['focused']) . ', 2-option list has box=' . yn((bool)$v['smallHasFind'])];
});

/* ------------------------------------------------------------ Z-TM */
t('Z-TM-1', 'Team Matrix opens on the Team Matrix tab (Admin and Account Manager), also after a reload', function () use ($sidA, $sidM) {
    $js = '(function(){var b=[].slice.call(document.querySelectorAll(".hz-tab-bar [role=tab]"));return {active:(b.find(function(x){return x.getAttribute("aria-selected")==="true";})||{}).textContent||"",panel:(function(){var p=document.getElementById("teamMatrixPanel");return !!p&&p.style.display!=="none"&&!p.querySelector("template[data-hz-lazy]");})()};})()';
    $out = []; $ok = true;
    foreach (['Admin' => $sidA, 'Account Manager' => $sidM] as $who => $sid) {
        $v = steps($sid, '/team-matrix', [['js' => $js], ['js' => 'location.reload(),1', 'load' => true], ['js' => $js]])['values'];
        $good = str_starts_with($v[0]['active'], 'Team Matrix') && $v[0]['panel'] && str_starts_with($v[2]['active'], 'Team Matrix') && $v[2]['panel'];
        $ok = $ok && $good;
        $out[] = "$who: open=" . ($v[0]['active'] ?: '(none)') . ', after reload=' . ($v[2]['active'] ?: '(none)');
    }
    return [$ok, implode('; ', $out)];
});

/* ------------------------------------------------------------ Z-FB */
t('Z-FB-1', 'Feedback Tracker: Job Role dropdown replaces the search box; choosing a job shows only its rows; status filter still works with it', function () use ($sidM) {
    $js = '(function(){var s=document.getElementById("fbJobFilter");if(!s)return {sel:false,search:!!document.getElementById("fbSearchInput")};var rows=[].slice.call(document.querySelectorAll(".fb-row"));var opts=[].map.call(s.options,function(o){return o.value;});'
        . 'var r={sel:true,search:!!document.getElementById("fbSearchInput"),first:s.options[0].textContent,opts:opts.length-1,rows:rows.length};if(opts.length<2)return r;s.value=opts[1];s.dispatchEvent(new Event("change"));'
        . 'var vis=rows.filter(function(t){return t.style.display!=="none";});r.job=opts[1];r.shown=vis.length;r.allJob=vis.every(function(t){return t.getAttribute("data-job")===opts[1];});'
        . 'var st=document.getElementById("fbStatusFilter");st.value="Completed";st.dispatchEvent(new Event("change"));r.both=rows.filter(function(t){return t.style.display!=="none";}).every(function(t){return t.getAttribute("data-job")===opts[1]&&t.getAttribute("data-status")==="Completed";});'
        . 'st.value="all";s.value="all";s.dispatchEvent(new Event("change"));r.back=rows.filter(function(t){return t.style.display!=="none";}).length;return r;})()';
    $v = steps($sidM, '/onboarding-feedback', [['js' => $js]])['values'][0];
    if (empty($v['sel'])) return [false, 'no Job Role dropdown; search box=' . yn((bool)$v['search'])];
    $ok = !$v['search'] && $v['first'] === 'All Job Roles' && ($v['opts'] === 0 || ($v['shown'] >= 1 && $v['allJob'] && $v['both'] && $v['back'] === $v['rows']));
    return [$ok, 'search box=' . yn($v['search']) . ", first option={$v['first']}, job options={$v['opts']}, rows={$v['rows']}" . (isset($v['job']) ? ", one job -> {$v['shown']} rows (all that job=" . yn($v['allJob']) . '), with status Completed all match=' . yn($v['both']) . ", back to all -> {$v['back']}" : '')];
});

/* ------------------------------------------------------------ Z-EMPTY */
t('Z-EMPTY-1', 'Closed Candidates: a tab with no records shows the picture and its message', function () use ($db, $SIDS) {
    // A recruiter with no assigned jobs sees both tabs empty.
    $rid = (int)$db->query("SELECT u.id FROM users u WHERE u.role='recruiter' AND u.is_active=1 AND NOT EXISTS (SELECT 1 FROM jd_assignments ja WHERE ja.assigned_to_user_id=u.id) AND NOT EXISTS (SELECT 1 FROM jd_uploads j WHERE j.user_id=u.id) ORDER BY u.id LIMIT 1")->fetchColumn();
    if (!$rid) return [true, 'skipped: no recruiter without jobs in this QA copy'];
    $sid = 'z18r' . bin2hex(random_bytes(8)); mksess($rid, $sid);
    $js = '(function(){[].forEach.call(document.querySelectorAll(".hz-tab-bar [role=tab]"),function(t){t.click();});return [].map.call(document.querySelectorAll(".hz-empty-state"),function(e){var img=e.querySelector("svg.hz-empty-img");var r=img?img.getBoundingClientRect():{width:0,height:0};return {msg:e.textContent.trim(),img:!!img,w:Math.round(r.width),h:Math.round(r.height)};});})()';
    $v = steps($sid, '/closed-candidates', [['viewport' => [1400, 1000]], ['js' => $js]])['values'][1];
    $msgs = array_column((array)$v, 'msg');
    $ok = in_array('No closed candidates.', $msgs, true) && in_array('No disqualified candidates.', $msgs, true) && !array_filter((array)$v, static fn($e) => !$e['img']);
    return [$ok, implode('; ', array_map(static fn($e) => '"' . $e['msg'] . '" picture=' . yn($e['img']) . ' (' . $e['w'] . 'x' . $e['h'] . ')', (array)$v)) ?: 'no empty-state block found'];
});
t('Z-EMPTY-2', 'The picture is the shared helper and both empty messages keep their wording', function () use ($APPDIR) {
    $src = (string)file_get_contents($APPDIR . '/index.php');
    $ok = str_contains($src, "hz_empty_state_html('No closed candidates.')") && str_contains($src, "hz_empty_state_html('No disqualified candidates.')") && str_contains($src, 'function hz_empty_state_html(string $msg): string');
    return [$ok, 'helper used for both tabs=' . yn($ok)];
});

/* ------------------------------------------------------------ Z-CLAMP */
t('Z-CLAMP-1', 'Table cells show one line with "..."; hovering a cut cell shows the full text; cells with buttons and short cells are left alone', function () use ($sidA) {
    $mk = '(function(){var t=document.createElement("table");t.className="hz-table";t.innerHTML="<tr><th>A</th><th>B</th><th>C</th><th>D</th></tr><tr><td id=zc1>"+"Long note text that keeps going ".repeat(12)+"</td><td id=zc2><strong>Main line</strong><div class=\"muted small\">"+"Second line words ".repeat(6)+"</div></td><td id=zc3>Short</td><td id=zc4><span>Act</span><button type=button>Go</button><div class=\"muted small\">under the button</div></td></tr>";var d=document.createElement("div");d.style.width="900px";d.appendChild(t);document.querySelector("main,.main,body").appendChild(d);return 1;})()';
    $chk = '(function(){function g(id){var td=document.getElementById(id),c=td.querySelector(".hz-clamp-in");if(!c)return {clamped:false,h:Math.round(td.getBoundingClientRect().height)};c.dispatchEvent(new MouseEvent("mouseover",{bubbles:true}));return {clamped:true,h:Math.round(c.getBoundingClientRect().height),lh:parseFloat(getComputedStyle(c).lineHeight)||20,title:c.getAttribute("title")||""};}return {a:g("zc1"),b:g("zc2"),c:g("zc3"),d:g("zc4")};})()';
    $v = steps($sidA, '/profile', [['viewport' => [1400, 1000]], ['js' => $mk], ['wait' => 400], ['js' => $chk]])['values'][3];
    [$a, $b, $c, $d] = [$v['a'], $v['b'], $v['c'], $v['d']];
    $one = static fn($x) => $x['clamped'] && $x['h'] <= $x['lh'] * 1.5;
    $ok = $one($a) && str_starts_with($a['title'], 'Long note text') && $one($b) && str_starts_with($b['title'], 'Main line · Second line words')
        && $c['clamped'] && $c['title'] === '' && !$d['clamped'];
    return [$ok, "long text: one line=" . yn($one($a)) . ", tooltip=" . yn($a['title'] !== '') . "; two-line cell: one line=" . yn($one($b)) . ", tooltip=\"{$b['title']}\"; short cell tooltip=" . yn(($c['title'] ?? '') !== '') . '; cell with a button clamped=' . yn($d['clamped'])];
});

/* ------------------------------------------------------------ LOG */
t('Z-LOG', 'No new PHP warnings or errors in the Apache log during this suite', function () use ($LOG, $logStart) {
    clearstatcache();
    if (!is_file($LOG)) return [true, 'no log file'];
    $new = (string)file_get_contents($LOG, false, null, $logStart);
    $bad = array_values(array_filter(explode("\n", $new), static fn($l) => preg_match('/PHP (Warning|Fatal|Parse|Notice|Deprecated)/', $l)));
    return [!$bad, $bad ? count($bad) . ' new: ' . substr($bad[0], 0, 200) : 'clean'];
});

foreach ($SIDS as $sid) @unlink(SESS_DIR . '/sess_' . $sid);
$pass = count(array_filter($results));
echo "\nGroup Z: $pass/" . count($results) . " passed\n";
exit($pass === count($results) ? 0 : 1);
