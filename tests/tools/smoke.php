<?php
// Read-only smoke test: php smoke.php <base_url> <db>
// Opens every sidebar page for one active user per staff role and reports HTTP status, size, time and PHP error text.
$base = rtrim($argv[1], '/'); $dbn = $argv[2];
$db = new PDO("mysql:host=localhost;dbname=$dbn;charset=utf8mb4", 'root', '', [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
session_save_path('C:/xampp/tmp');
$bad = 0;
foreach (['admin', 'account_manager', 'recruiter', 'hr'] as $role) {
    $u = $db->query("SELECT * FROM users WHERE role='$role' AND is_active=1 ORDER BY id LIMIT 1")->fetch();
    if (!$u) { echo "$role: no active user\n"; continue; }
    $sid = 'smoke' . bin2hex(random_bytes(8));
    $sess = ['user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'],
        'organization_name' => $u['organization_name'], 'profile_image' => $u['profile_image'] ?? null], 'last_activity' => time()];
    $raw = ''; foreach ($sess as $k => $v) { $raw .= $k . '|' . serialize($v); }
    file_put_contents("C:/xampp/tmp/sess_$sid", $raw);
    $get = function (string $path) use ($base, $sid) {
        $c = curl_init($base . '/' . ltrim($path, '/'));
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => "PHPSESSID=$sid", CURLOPT_ENCODING => '', CURLOPT_TIMEOUT => 120]);
        $t = microtime(true); $body = (string)curl_exec($c);
        $r = [curl_getinfo($c, CURLINFO_HTTP_CODE), $body, microtime(true) - $t, curl_getinfo($c, CURLINFO_SIZE_DOWNLOAD)];
        curl_close($c); return $r;
    };
    $home = $role === 'admin' ? 'admin-dashboard' : 'dashboard';
    [$code, $body] = $get($home);
    preg_match_all('#href="[^"]*/talentAssessmentAI[^/"]*/([a-z0-9-]+)"#', $body, $m);
    $pages = array_values(array_unique(array_merge([$home], $m[1])));
    $pages = array_diff($pages, ['logout', 'assets', 'css']);
    echo "== $role (user {$u['id']}): " . count($pages) . " pages\n";
    foreach ($pages as $p) {
        [$code, $body, $secs, $bytes] = $get($p);
        $err = preg_match('#(Fatal error|Parse error|Warning</b>|Notice</b>|Deprecated</b>|Uncaught|SQLSTATE)#', $body, $e) ? $e[1] : '';
        $flag = ($code >= 500 || $err !== '') ? 'BAD' : 'ok ';
        if ($flag === 'BAD') $bad++;
        printf("  %s %-28s %d %7.1f KB %5.2fs %s\n", $flag, $p, $code, $bytes / 1024, $secs, $err);
    }
    @unlink("C:/xampp/tmp/sess_$sid");
}
echo $bad ? "$bad page(s) with errors\n" : "no errors\n";
