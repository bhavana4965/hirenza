<?php
// Group S tests (fix9): php tests.php <BASE_URL> <DB_NAME>
//   S-TPL   All Templates (Role Templates page and the All Role Templates window): 10 per page, page bar, rows per page
//   S-CC    Closed Candidates: tabs "Rejected & Offer Declined" and "Disqualified"; Reinstate comes back to Disqualified
//   S-DIR   Recruiters Directory: Cards (default) and List view
//   S-EXEC  Team Matrix opens no table until a tab is pressed; tables are built only then (Performance: see suite T);
//           Executive Dashboard always opens on Recent Team Submissions
//   S-ALR   messages use the app's window instead of the browser's alert (role unchanged, picture too large)
//   S-SCR   screening window: Disqualified asks first; notes are optional (shortlist without a note)
//   S-CA    Candidate Assessment: tables in tabs, Job dropdown aligned in the filter bar, Extend link as an icon
//   S-CLI   client-setting confirmations have short OK labels
//   S-SRDB  Resumes Database cards open the list with the matching filter
//   S-RDASH Recruiter dashboard (My Assigned Jobs): All Submissions as Qualified / Rejected tabs (Rejected built on demand);
//           the five summary cards on one line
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
    $data = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image']], 'csrf' => 's9-csrf-' . $sid, 'last_activity' => time()];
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
    if ($method === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($post + ['_csrf' => 's9-csrf-' . $sid]); }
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
    $f = tempnam(sys_get_temp_dir(), 's9steps');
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
$sidA = 's9a' . bin2hex(random_bytes(8)); mksess($admin, $sidA);
$sidM = 's9m' . bin2hex(random_bytes(8)); mksess($am, $sidM);
// visible state of the executive tabs on a page
$TABSTATE = '(function(){var bar=document.querySelector(".hz-tab-bar[role=tablist]");var ps=[].slice.call(document.querySelectorAll("[data-hz-tab]"));var h=document.querySelector(".hz-tab-hint");return {tabs:bar?[].map.call(bar.querySelectorAll("[role=tab]"),function(b){return b.textContent.replace(/ \\(\\d+\\)$/,"");}):[],active:bar&&bar.querySelector(".active")?bar.querySelector(".active").textContent.replace(/ \\(\\d+\\)$/,""):"",visible:ps.filter(function(p){return p.offsetParent!==null;}).map(function(p){return p.getAttribute("data-hz-tab");}),lazy:document.querySelectorAll("[data-hz-tab]>template[data-hz-lazy]").length,hint:!!h&&h.offsetParent!==null};})()';

/* ------------------------------------------------------------ S-TPL */
t('S-TPL-1', 'Role Templates page: 10 templates per page, page bar, next page, rows per page and search', function () use ($sidM) {
    $n = (int)$GLOBALS['db']->query('SELECT COUNT(*) FROM role_templates')->fetchColumn();
    $vis = '[].filter.call(document.querySelectorAll(".rt-dir-row"),function(r){return r.style.display!=="none";}).length';
    $r = steps($sidM, '/role-templates', [
        ['js' => "({rows:document.querySelectorAll('.rt-dir-row').length,visible:$vis,info:(document.querySelector('#rtDirPager .hz-pager-info')||{}).textContent||''})"],
        ['js' => "(function(){var b=document.querySelector('#rtDirPager button[aria-label=\"Next page\"]');if(b)b.click();return {visible:$vis,info:(document.querySelector('#rtDirPager .hz-pager-info')||{}).textContent||''};})()"],
        ['js' => "(function(){var s=document.querySelector('#rtDirPager select');s.value='25';s.dispatchEvent(new Event('change'));return {visible:$vis,info:document.querySelector('#rtDirPager .hz-pager-info').textContent};})()"],
        ['js' => "(function(){var i=document.getElementById('rtDirSearch');i.value='zzzz-no-such-template';i.dispatchEvent(new Event('input'));return {visible:$vis,empty:document.getElementById('rtDirEmpty').style.display!=='none'};})()"],
    ]);
    [$a, $b, $c, $d] = $r['values'];
    $rows = (int)$a['rows'];
    $ok = $rows > 10 && $a['visible'] === 10 && str_starts_with((string)$a['info'], "Showing 1–10 of $rows")
        && $b['visible'] === min(10, $rows - 10) && str_starts_with((string)$b['info'], 'Showing 11–')
        && $c['visible'] === min(25, $rows) && $d['visible'] === 0 && $d['empty'] === true;
    return [$ok, "templates=$rows (db $n), first page=" . $a['visible'] . ' "' . $a['info'] . '", page 2=' . $b['visible'] . ' "' . $b['info'] . '", 25 per page=' . $c['visible'] . ', no match shows message=' . yn(!empty($d['empty']))];
});
t('S-TPL-2', 'All Role Templates window: 10 templates per page with a page bar', function () use ($sidM) {
    $cards = 'document.querySelectorAll("#allTemplatesBody > .tpl-card").length';
    $r = steps($sidM, '/role-templates', [
        ['js' => "(function(){openAllTemplatesModal();return {cards:$cards,info:(document.querySelector('#allTemplatesPager .hz-pager-info')||{}).textContent||'',total:roleTemplateData.length};})()"],
        ['js' => "(function(){document.querySelector('#allTemplatesPager button[aria-label=\"Next page\"]').click();return {cards:$cards,info:document.querySelector('#allTemplatesPager .hz-pager-info').textContent};})()"],
    ]);
    [$a, $b] = $r['values'];
    $tot = (int)$a['total'];
    $ok = $tot > 10 && $a['cards'] === 10 && str_starts_with((string)$a['info'], "Showing 1–10 of $tot") && $b['cards'] === min(10, $tot - 10);
    return [$ok, "templates=$tot, first page cards=" . $a['cards'] . ' "' . $a['info'] . '", page 2 cards=' . $b['cards']];
});

/* ------------------------------------------------------------ S-CC */
t('S-CC-1', 'Closed Candidates: two tabs, Rejected & Offer Declined first; #disqualifiedCandidates opens Disqualified', function () use ($sidA, $TABSTATE) {
    $r = steps($sidA, '/closed-candidates', [['js' => $TABSTATE], ['go' => '/closed-candidates#disqualifiedCandidates'], ['js' => $TABSTATE]]);
    [$a, , $b] = $r['values'];
    $ok = $a['tabs'] === ['Rejected & Offer Declined', 'Disqualified'] && $a['visible'] === ['Rejected & Offer Declined'] && $b['visible'] === ['Disqualified'];
    return [$ok, 'tabs=[' . implode(' | ', $a['tabs']) . '], start=' . implode(',', $a['visible']) . ', with #anchor=' . implode(',', $b['visible'])];
});
t('S-CC-2', 'Reinstate returns to the Disqualified tab', function () {
    $src = (string)file_get_contents($GLOBALS['APPDIR'] . '/index.php');
    return [str_contains($src, "route_url('closed-candidates') . '#disqualifiedCandidates'"), 'redirect has #disqualifiedCandidates=' . yn(str_contains($src, "route_url('closed-candidates') . '#disqualifiedCandidates'"))];
});

/* ------------------------------------------------------------ S-DIR */
t('S-DIR-1', 'Recruiters Directory: Cards by default, List shows a table of the same members, Cards again', function () use ($sidA) {
    $st = '(function(){var g=document.getElementById("recruitersCardsGrid"),l=document.getElementById("recruitersListView");return {cards:!!g&&g.offsetParent!==null,list:!!l&&l.offsetParent!==null,nCards:document.querySelectorAll(".dir-card").length,nRows:document.querySelectorAll("#recruitersListView tbody tr").length,pressed:((document.querySelector("[data-dir-view][aria-pressed=true]")||{getAttribute:function(){return "";}}).getAttribute("aria-label")||"")||""};})()';
    $r = steps($sidA, '/recruiters-list', [
        ['js' => $st],
        ['js' => '(function(){document.querySelector("[data-dir-view=list]").click();return 1;})()'], ['js' => $st],
        ['go' => '/recruiters-list'], ['js' => $st],
        ['js' => '(function(){document.querySelector("[data-dir-view=cards]").click();return 1;})()'], ['js' => $st],
    ]);
    $v = $r['values'];
    [$a, $b, $c, $d] = [$v[0], $v[2], $v[4], $v[6]];
    $ok = $a['cards'] && !$a['list'] && $a['pressed'] === 'Card view' && $a['nCards'] > 0 && $a['nCards'] === $a['nRows']
        && $b['list'] && !$b['cards'] && $b['pressed'] === 'List view' && $c['list'] && $d['cards'] && !$d['list'];
    return [$ok, 'default cards=' . yn($a['cards']) . ', cards=' . $a['nCards'] . ', list rows=' . $a['nRows'] . ', after List: list=' . yn($b['list']) . ', kept after reload=' . yn($c['list']) . ', back to cards=' . yn($d['cards'])];
});
t('S-DIR-2', 'A new browser session opens the directory in Cards view', function () use ($sidA) {
    $r = steps($sidA, '/recruiters-list', [['js' => '(document.querySelector("[data-dir-view][aria-pressed=true]")||{getAttribute:function(){return "";}}).getAttribute("aria-label")||""']]);
    return [$r['values'][0] === 'Card view', 'pressed=' . $r['values'][0]];
});

/* ------------------------------------------------------------ S-EXEC */
foreach (['/team-matrix' => ['Team Matrix', 'Candidate Recruitment Performance']] as $path => $want) {
    t('S-EXEC' . $path, "$path opens on its first tab (FIX18); other tables are built when their tab is pressed; a reload of the same page keeps the tab that was pressed", function () use ($sidA, $TABSTATE, $path, $want) {
        $r = steps($sidA, $path, [
            ['js' => $TABSTATE],
            ['js' => '(function(){var b=document.querySelectorAll(".hz-tab-bar [role=tab]")[1];b.click();var p=document.getElementById(b.getAttribute("aria-controls"));return {filterReady:!!p.querySelector("table[data-hz-filter-ready=\"1\"]")||!p.querySelector("table[data-hz-filter]"),rows:p.querySelectorAll("tr").length};})()'],
            ['js' => $TABSTATE],
            ['js' => 'location.reload(),1', 'load' => true],
            ['js' => $TABSTATE],
        ]);
        [$a, $b, $c, , $e] = $r['values'];
        $n = count($a['tabs']);
        $ok = $n >= 2 && ($want === null || $a['tabs'] === $want) && $a['visible'] === [$a['tabs'][0]] && !$a['hint'] && $a['lazy'] === $n - 1
            && $b['rows'] > 0 && $b['filterReady'] && $c['visible'] === [$a['tabs'][1]] && !$c['hint'] && $c['lazy'] === $n - 2 && $e['visible'] === [$a['tabs'][1]];
        return [$ok, 'tabs=[' . implode(' | ', $a['tabs']) . '], visible at start=' . count($a['visible']) . ', hint=' . yn($a['hint']) . ", not built=" . $a['lazy'] . '/' . $n . ', after press: ' . implode(',', $c['visible']) . ' (rows ' . $b['rows'] . ', filters ' . yn($b['filterReady']) . '), not built=' . $c['lazy'] . ', after reload=' . implode(',', $e['visible'])];
    });
}
t('S-EXEC-anchor', '/yearly-performance#perfOnboardedDetail still opens Who Onboarded', function () use ($sidA, $TABSTATE) {
    $r = steps($sidA, '/yearly-performance#perfOnboardedDetail', [['js' => $TABSTATE]]);
    return [$r['values'][0]['visible'] === ['Who Onboarded'], 'visible=' . implode(',', $r['values'][0]['visible'])];
});
t('S-EXEC-dash', 'Executive Dashboard opens on Recent Team Submissions, also after another tab was used and the user comes back', function () use ($sidA, $TABSTATE) {
    $r = steps($sidA, '/admin-dashboard', [
        ['js' => $TABSTATE],
        ['js' => '(function(){document.querySelectorAll(".hz-tab-bar [role=tab]")[2].click();return 1;})()'], ['js' => $TABSTATE],
        ['go' => '/profile'], ['go' => '/admin-dashboard'], ['js' => $TABSTATE],
    ]);
    $v = $r['values'];
    [$a, $b, $c] = [$v[0], $v[2], $v[5]];
    $ok = ($a['tabs'][0] ?? '') === 'Recent Team Submissions' && $a['visible'] === ['Recent Team Submissions'] && $a['lazy'] === count($a['tabs']) - 1
        && $b['visible'] === [$a['tabs'][2]] && $c['visible'] === ['Recent Team Submissions'];
    return [$ok, 'tabs=[' . implode(' | ', $a['tabs']) . '], start=' . implode(',', $a['visible']) . ', not built=' . $a['lazy'] . ', pressed=' . implode(',', $b['visible']) . ', on return=' . implode(',', $c['visible'])];
});
t('S-EXEC-am', 'Account Manager: Team Matrix also opens on the Team Matrix tab', function () use ($sidM, $TABSTATE) {
    $r = steps($sidM, '/team-matrix', [['js' => $TABSTATE]]);
    $a = $r['values'][0];
    return [count($a['tabs']) >= 2 && $a['visible'] === ['Team Matrix'] && !$a['hint'], 'tabs=' . count($a['tabs']) . ', visible=' . count($a['visible'])];
});

/* ------------------------------------------------------------ S-ALR */
t('S-ALR-1', 'Same role chosen: message in the app window (OK only), no browser alert, nothing submitted', function () use ($sidA) {
    $r = steps($sidA, '/user-management', [
        ['js' => '(function(){var f=[].find.call(document.querySelectorAll("form"),function(x){return /hzfRoleConfirm/.test(x.getAttribute("onsubmit")||"");});if(!f)return null;var b=f.querySelector("button[type=submit],button:not([type])");b.click();var m=document.getElementById("hzConfirmModal");return {open:m.classList.contains("open"),title:document.getElementById("hzConfirmTitle").textContent,msg:document.getElementById("hzConfirmMsg").textContent,ok:document.getElementById("hzConfirmOk").textContent,cancel:document.getElementById("hzConfirmCancel").style.display!=="none"};})()'],
        ['js' => '(function(){document.getElementById("hzConfirmOk").click();return {open:document.getElementById("hzConfirmModal").classList.contains("open"),url:location.pathname};})()'],
    ]);
    [$a, $b] = $r['values'];
    $ok = is_array($a) && $a['open'] && str_contains((string)$a['msg'], 'already has the role') && $a['ok'] === 'OK' && !$a['cancel'] && !$b['open'] && $r['nativeDialogs'] === 0;
    return [$ok, is_array($a) ? 'title=' . $a['title'] . ', msg="' . $a['msg'] . '", ok=' . $a['ok'] . ', cancel shown=' . yn($a['cancel']) . ', browser dialogs=' . $r['nativeDialogs'] : 'no role form'];
});
t('S-ALR-2', 'No browser alert() calls are left in the page code', function () {
    $src = (string)file_get_contents($GLOBALS['APPDIR'] . '/index.php');
    preg_match_all('/(?<![\w.|(])alert\(/', $src, $m);
    return [count($m[0]) === 0 && substr_count($src, '(window.hzAlert||alert)(') === 9, 'bare alert( calls=' . count($m[0]) . ', hzAlert calls=' . substr_count($src, '(window.hzAlert||alert)(')];
});

/* ------------------------------------------------------------ S-SCR */
/** Creates a tagged QA job assigned to an active recruiter, with one candidate (match score $score) that can still be screened;
 *  returns the candidate, its job and a session for that recruiter. Removed at the end of the run. */
$FIX = ['jobs' => [], 'res' => []];
function screen_pick(float $score): ?array {
    global $db, $am, $FIX;
    $rec = (int)$db->query("SELECT id FROM users WHERE role='recruiter' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
    if (!$rec || !$am) return null;
    $tag = 'S9' . substr(bin2hex(random_bytes(3)), 0, 5);
    $db->prepare("INSERT INTO jd_uploads (user_id,organization_name,role_or_topic,client_name,job_ref_code,extracted_text,priority,time_limit,job_type,vacancies,job_status) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$am, 'Pamten', "Java Developer $tag", 'PamTen', $tag, "Java Developer\nRequired skills: Java, Spring Boot, SQL.", 'High', '30 Days', 'Full-Time', 1, 'Open']);
    $job = (int)$db->lastInsertId(); $FIX['jobs'][] = $job;
    $db->prepare('INSERT INTO jd_assignments (source_material_id,assigned_to_user_id,assigned_by_user_id,due_at) VALUES (?,?,?,NOW() + INTERVAL 10 DAY)')->execute([$job, $rec, $am]);
    $db->prepare("INSERT INTO candidate_resumes (source_material_id,uploaded_by_user_id,candidate_name,candidate_email,filename,resume_text,screening_status,assessment_status,is_deleted_from_match,is_bulk_upload) VALUES (?,?,?,?,?,?,'Pending','Not Started',0,0)")
        ->execute([$job, $rec, "$tag Candidate", strtolower($tag) . '.c@example.test', 'c.txt', 'Java Spring Boot SQL']);
    $rid = (int)$db->lastInsertId(); $FIX['res'][] = $rid;
    $db->prepare("INSERT INTO job_match_results (source_material_id,candidate_resume_id,match_score,base_match_score,linkedin_penalty,score_breakdown,matched_skills,skill_gaps) VALUES (?,?,?,?,0,'{}','[]','[]')")->execute([$job, $rid, $score, $score]);
    $sid = 's9r' . bin2hex(random_bytes(8));
    mksess($rec, $sid);
    return ['rid' => $rid, 'src' => $job, 'sid' => $sid];
}
t('S-SCR-1', 'Screening window: Disqualified asks in the app window; Cancel submits nothing', function () use ($db) {
    $c = screen_pick(85);
    if (!$c) return [false, 'no active recruiter or Account Manager in QA'];
    $rid = $c['rid'];
    $before = (string)$db->query('SELECT screening_status FROM candidate_resumes WHERE id=' . $rid)->fetchColumn();
    $r = steps($c['sid'], '/match?source_id=' . $c['src'], [
        ['js' => '(function(){var f=document.getElementById("startScreeningForm");if(!f)return null;openStartScreeningModal(' . $rid . ',"QA candidate",80,"");f.querySelector("button[value=disqualified]").click();var m=document.getElementById("hzConfirmModal");return {open:m.classList.contains("open"),msg:document.getElementById("hzConfirmMsg").textContent,ok:document.getElementById("hzConfirmOk").textContent};})()'],
        ['js' => '(function(){document.getElementById("hzConfirmCancel").click();return 1;})()'],
        ['wait' => 800],
        ['js' => '!!document.getElementById("startScreeningModal")&&document.getElementById("startScreeningModal").classList.contains("open")'],
    ]);
    $a = $r['values'][0];
    $after = (string)$db->query('SELECT screening_status FROM candidate_resumes WHERE id=' . $rid)->fetchColumn();
    if (!is_array($a)) return [false, 'screening form not on /match for resume ' . $rid];
    $ok = $a['open'] && $a['ok'] === 'Disqualify' && str_starts_with((string)$a['msg'], 'Disqualify QA candidate?') && $after === $before && $r['values'][3] === true && $r['nativeDialogs'] === 0;
    return [$ok, "resume=$rid, asked=" . yn($a['open']) . ', ok=' . $a['ok'] . ', msg="' . substr((string)$a['msg'], 0, 50) . '…", status unchanged=' . yn($after === $before) . ', window still open=' . yn($r['values'][3] === true)];
});
t('S-SCR-2', 'Notes are optional: shortlisting with no note and no ticks is accepted; the label says (optional)', function () use ($db) {
    $c = screen_pick(85);
    if (!$c) return [false, 'no active recruiter or Account Manager in QA'];
    $rid = $c['rid'];
    $cols = ['screening_status', 'screening_notes', 'screening_checks', 'status_updated_at', 'status_updated_by', 'disqualified_at', 'disqualified_by', 'disq_prev_status', 'row_version'];
    $cols = array_values(array_intersect($cols, array_column($db->query('SHOW COLUMNS FROM candidate_resumes')->fetchAll(), 'Field')));
    $snap = $db->query('SELECT ' . implode(',', $cols) . ' FROM candidate_resumes WHERE id=' . $rid)->fetch();
    try {
        $page = get('/match?source_id=' . $c['src'], $c['sid']);
        $label = has($page['body'], 'Notes <span class="muted small">(optional)</span>');
        $res = http('POST', '/match', ['_action' => 'submit-screening-checklist', 'resume_id' => $rid, 'screening_decision' => 'shortlisted', 'recruiter_notes' => ''], $c['sid']);
        $now = (string)$db->query('SELECT screening_status FROM candidate_resumes WHERE id=' . $rid)->fetchColumn();
        $noErr = !has($res['body'], 'add a screening note');
        return [$label && $now === 'Resume Shortlisted' && $noErr, "resume=$rid, label (optional)=" . yn($label) . ", status after=$now, note demanded=" . yn(!$noErr)];
    } finally {
        $db->prepare('UPDATE candidate_resumes SET ' . implode(',', array_map(static fn($c) => "$c=?", array_keys($snap))) . ' WHERE id=?')->execute(array_merge(array_values($snap), [$rid]));
    }
});

/* ------------------------------------------------------------ S-RDASH */
t('S-RDASH-1', 'Recruiter dashboard, All Submissions: Qualified and Rejected tabs; Qualified shows first, Rejected is built when pressed', function () use ($db, $TABSTATE) {
    $uid = (int)$db->query("SELECT u.id FROM users u JOIN jd_assignments ja ON ja.assigned_to_user_id=u.id WHERE u.role='recruiter' AND u.is_active=1 GROUP BY u.id ORDER BY COUNT(*) DESC LIMIT 1")->fetchColumn();
    if (!$uid) return [false, 'no recruiter with assigned jobs in QA'];
    $sid = 's9d' . bin2hex(random_bytes(8)); mksess($uid, $sid);
    $r = steps($sid, '/dashboard', [
        ['js' => '(function(){var b=document.getElementById("dashboardSubmissionsBtn");if(!b)return null;b.click();return 1;})()'],
        ['js' => $TABSTATE],
        ['js' => '(function(){var b=document.getElementById("rejectedCandidatesPanelTab");if(b)b.click();return !!b;})()'],
        ['js' => $TABSTATE],
        ['js' => '(function(){openDashQualRejSection("qualified");return 1;})()'],
        ['js' => $TABSTATE],
    ]);
    $v = $r['values'];
    if ($v[0] === null) return [false, 'All Submissions button not on the dashboard'];
    [$a, $b, $c] = [$v[1], $v[3], $v[5]];
    $ok = $a['tabs'] === ['Qualified', 'Rejected'] && $a['visible'] === ['Qualified'] && $a['lazy'] === 1
        && $b['visible'] === ['Rejected'] && $b['lazy'] === 0 && $c['visible'] === ['Qualified'];
    return [$ok, 'tabs=[' . implode(' | ', $a['tabs']) . '], opens on=' . implode(',', $a['visible']) . ', not built=' . $a['lazy'] . ', after Rejected=' . implode(',', $b['visible']) . ' (not built=' . $b['lazy'] . '), summary card "qualified" opens=' . implode(',', $c['visible'])];
});

/* ------------------------------------------------------------ S-SRDB */
t('S-SRDB-1', 'Resumes Database: the three cards are links; each opens the list with its filter and the list count matches the card', function () use ($db, $BASE) {
    $uid = (int)$db->query("SELECT u.id FROM users u JOIN candidate_resumes cr ON cr.uploaded_by_user_id=u.id WHERE u.role='recruiter' AND u.is_active=1 GROUP BY u.id ORDER BY COUNT(*) DESC LIMIT 1")->fetchColumn();
    if (!$uid) return [false, 'no recruiter with resumes in QA'];
    $sid = 's9s' . bin2hex(random_bytes(8)); mksess($uid, $sid);
    $b = get('/submitted-resumes', $sid)['body'];
    preg_match_all('#<a class="card stat hz-card-link" href="([^"]+)"[^>]*><span class="muted small">([^<]+)</span><strong[^>]*>(\d+)</strong></a>#', $b, $m, PREG_SET_ORDER);
    if (count($m) !== 3) return [false, 'card links found=' . count($m)];
    $out = []; $ok = true;
    foreach ($m as [, $href, $label, $n]) {
        $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $path = (string)parse_url($href, PHP_URL_PATH);
        $path = substr($path, strlen((string)parse_url($BASE, PHP_URL_PATH))) . (parse_url($href, PHP_URL_QUERY) ? '?' . parse_url($href, PHP_URL_QUERY) : '');
        $page = get($path, $sid)['body'];
        $rows = preg_match('#<table id="submittedResumesTable".*?<tbody>(.*?)</tbody>#s', $page, $tb) ? preg_match_all('#<tr\b(?![^>]*class="[^"]*empty)#', $tb[1]) : -1;
        $empty = $rows === 1 && stripos($tb[1] ?? '', 'colspan') !== false;
        $listN = $empty ? 0 : $rows;
        $current = (bool)preg_match('#<a class="card stat hz-card-link" href="' . preg_quote(htmlspecialchars($href, ENT_QUOTES), '#') . '"[^>]*aria-current="true"#', $page);
        $match = (int)$n > 50 ? $listN === 50 : $listN === (int)$n;
        $ok = $ok && $match && $current && str_ends_with($href, '#submittedResumesPanel');
        $out[] = "$label: card $n, list $listN, outlined " . yn($current);
    }
    return [$ok, implode('; ', $out)];
});

t('S-RDASH-2', 'My Assigned Jobs: the five summary cards are on one line at 1400 px (3 per line at 1000 px)', function () use ($db) {
    $uid = (int)$db->query("SELECT id FROM users WHERE role='recruiter' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
    if (!$uid) return [false, 'no recruiter in QA'];
    $sid = 's9w' . bin2hex(random_bytes(8)); mksess($uid, $sid);
    $rows = '(function(){var c=[].slice.call(document.querySelectorAll("#recDashStats > .card"));var tops={};c.forEach(function(x){tops[Math.round(x.getBoundingClientRect().top)]=1;});return {cards:c.length,lines:Object.keys(tops).length};})()';
    $r = steps($sid, '/dashboard', [['viewport' => [1400, 1000]], ['js' => $rows], ['viewport' => [1000, 1000]], ['js' => $rows]]);
    [, $a, , $b] = $r['values'];
    return [$a['cards'] === 5 && $a['lines'] === 1 && $b['lines'] === 2, '1400 px: ' . $a['cards'] . ' cards on ' . $a['lines'] . ' line(s); 1000 px: ' . $b['lines'] . ' line(s)'];
});

/* ------------------------------------------------------------ S-CA */
t('S-CA-1', 'Candidate Assessment: "Create links" and "Assessment status" tabs; the Job dropdown sits in the status table\'s filter bar at the same height', function () use ($db, $TABSTATE) {
    $uid = (int)$db->query("SELECT u.id FROM users u JOIN assessment_invitations i ON i.invited_by_user_id=u.id WHERE u.role='recruiter' AND u.is_active=1 GROUP BY u.id ORDER BY COUNT(*) DESC LIMIT 1")->fetchColumn()
        ?: (int)$db->query("SELECT id FROM users WHERE role='recruiter' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn();
    if (!$uid) return [false, 'no recruiter in QA'];
    $sid = 's9c' . bin2hex(random_bytes(8)); mksess($uid, $sid);
    $job = '(function(){var f=document.getElementById("invJobForm"),s=document.getElementById("invJobFilter"),tb=f?f.closest(".hz-tf-toolbar"):null,q=tb?tb.querySelector(".hz-tf-search"):null;return {inBar:!!tb,first:!!tb&&tb.firstElementChild===f,h:s?Math.round(s.getBoundingClientRect().height):0,searchH:q?Math.round(q.getBoundingClientRect().height):0,labelMid:f?Math.round(f.querySelector("label").getBoundingClientRect().top+f.querySelector("label").getBoundingClientRect().height/2):0,selMid:s?Math.round(s.getBoundingClientRect().top+s.getBoundingClientRect().height/2):0};})()';
    $r = steps($sid, '/assessment', [['viewport' => [1400, 1000]], ['js' => $TABSTATE], ['js' => '(function(){document.getElementById("assessStatusPanelTab").click();return 1;})()'], ['js' => $TABSTATE], ['wait' => 400], ['js' => $job]]);
    [, $a, , $b, , $j] = $r['values'];
    $ok = $a['tabs'] === ['Create links', 'Assessment status'] && count($a['visible']) === 1 && $b['visible'] === ['Assessment status']
        && $j['inBar'] && $j['first'] && $j['h'] === 38 && abs($j['h'] - $j['searchH']) <= 2 && abs($j['labelMid'] - $j['selMid']) <= 2;
    return [$ok, 'tabs=[' . implode(' | ', $a['tabs']) . '], visible at start=' . implode(',', $a['visible']) . ', after press=' . implode(',', $b['visible']) . '; Job dropdown in filter bar=' . yn($j['inBar']) . ' (first ' . yn($j['first']) . '), height ' . $j['h'] . ' vs search ' . $j['searchH'] . ', label/dropdown centres ' . $j['labelMid'] . '/' . $j['selMid']];
});
t('S-CA-2', 'Extend link is an icon button with a 14-day label, not a large text button', function () {
    $src = (string)file_get_contents($GLOBALS['APPDIR'] . '/index.php');
    $icon = str_contains($src, 'class="icon-action-btn" title="Extend link: give the candidate \'.INVITATION_VALID_DAYS.\' more days to open it" aria-label="Extend link by \'.INVITATION_VALID_DAYS.\' days"><svg');
    $old = str_contains($src, '>Extend \'.INVITATION_VALID_DAYS.\' days</button>');
    return [$icon && !$old, 'icon button=' . yn($icon) . ', old text button=' . yn($old)];
});

/* ------------------------------------------------------------ S-CLI */
t('S-CLI-1', 'Clients page: each setting confirmation has a short OK label', function () use ($sidA) {
    $p = get('/client-master', $sidA)['body'];
    preg_match_all('/data-hz-confirm-ok="([^"]*)"/', $p, $m);
    $labels = array_values(array_unique($m[1]));
    $allowed = ['Turn off', 'Turn on', 'Stop emails', 'Send emails', 'Deactivate', 'Activate'];
    $ok = $labels && !array_diff($labels, $allowed) && count($m[1]) % 3 === 0;
    return [$ok, 'labels=[' . implode(', ', $labels) . '], forms=' . count($m[1])];
});

/* ------------------------------------------------------------ log + cleanup */
t('LOG', 'No PHP warnings or errors in the Apache log during this run', function () use ($LOG, $logStart) {
    $new = is_file($LOG) ? (string)file_get_contents($LOG, false, null, $logStart) : '';
    $bad = preg_grep('/PHP (Warning|Fatal|Parse|Notice|Deprecated)/', explode("\n", $new));
    return [!$bad, $bad ? substr(implode(' / ', $bad), 0, 300) : 'clean'];
});
foreach ($FIX['res'] as $r) { foreach (['job_match_results' => 'candidate_resume_id', 'candidate_resumes' => 'id'] as $tb => $col) $db->prepare("DELETE FROM $tb WHERE $col=?")->execute([$r]); }
foreach ($FIX['jobs'] as $j) { foreach (['jd_assignments' => 'source_material_id', 'jd_uploads' => 'id'] as $tb => $col) $db->prepare("DELETE FROM $tb WHERE $col=?")->execute([$j]); }
foreach ($SIDS as $s) @unlink(SESS_DIR . '/sess_' . $s);
$pass = count(array_filter($results));
echo "S: $pass / " . count($results) . " passed\n";
exit($pass === count($results) ? 0 : 1);
