<?php
declare(strict_types=1);

/**
 * CareConnect v5.0 Multi-Tenant, RBAC, 7-Day Session & Consultation History Suite (CLI-only)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$root = dirname(__DIR__);
$tmpDb = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cc_v5_test_' . bin2hex(random_bytes(4)) . '.sqlite';
$port = 18097;
$baseUrl = "http://127.0.0.1:$port";
$sessDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cc_v5_sess_' . bin2hex(random_bytes(3));
@mkdir($sessDir, 0775, true);

putenv('CARECONNECT_DB_DRIVER=sqlite');
putenv('CARECONNECT_SQLITE_PATH=' . $tmpDb);
putenv('CARECONNECT_APP_ENV=development');
putenv('CARECONNECT_BASE_URL=');
putenv('CARECONNECT_SESSION_DIR=' . $sessDir);

$pSeed = proc_open([PHP_BINARY, $root . '/database/seed.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $sp);
stream_get_contents($sp[1]);
stream_get_contents($sp[2]);
proc_close($pSeed);

require_once $root . '/includes/bootstrap.php';
$pdo = db();

$passed = 0;
$failed = 0;
function v5_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) { $passed++; echo "  [PASS] $label\n"; }
    else { $failed++; echo "  [FAIL] $label\n"; }
}

function v5_http(string $url, string $cookie, string $method = 'GET', array $post = [], bool $follow = true): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => $follow,
        CURLOPT_COOKIEJAR      => $cookie,
        CURLOPT_COOKIEFILE     => $cookie,
        CURLOPT_PROXY          => '',
        CURLOPT_NOPROXY        => '*',
        CURLOPT_TIMEOUT        => 10,
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $effUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $redir = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    return ['code' => $code, 'body' => $body, 'url' => $effUrl, 'redirect' => $redir];
}

function v5_csrf(string $html): string
{
    return preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $html, $m) ? $m[1] : '';
}

function v5_no_err(string $html, string $label): void
{
    $plain = strip_tags($html);
    $bad = (bool)preg_match('/\b(Fatal error|Parse error|Warning:|Notice:|Deprecated:|Undefined variable|Undefined array key)\b/i', $plain);
    v5_assert(!$bad, "$label has no PHP errors/warnings");
}

echo "=== 1. 7-Day (168h) Session Lifetime Configuration ===\n";
v5_assert(SESSION_ABSOLUTE_TIMEOUT === 604800, 'SESSION_ABSOLUTE_TIMEOUT is exactly 604800s (7 days / 168 hours)');
v5_assert(SESSION_IDLE_TIMEOUT >= 604800, 'SESSION_IDLE_TIMEOUT allows 7-day persistence');

$srvLog = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cc_v5_srv.log';
$srvProc = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $sessDir, '-S', "127.0.0.1:$port", '-t', $root], [1 => ['file', $srvLog, 'w'], 2 => ['file', $srvLog, 'a']], $sp2);
usleep(600000);

$cSuper = sys_get_temp_dir() . '/cc_v5_sa.cookie';
$cOrgA  = sys_get_temp_dir() . '/cc_v5_oa.cookie';
$cDoc1  = sys_get_temp_dir() . '/cc_v5_d1.cookie';
$cDoc2  = sys_get_temp_dir() . '/cc_v5_d2.cookie';
$cUser  = sys_get_temp_dir() . '/cc_v5_u.cookie';
$cOther = sys_get_temp_dir() . '/cc_v5_o.cookie';
foreach ([$cSuper, $cOrgA, $cDoc1, $cDoc2, $cUser, $cOther] as $j) @unlink($j);

try {
    // Logins
    foreach ([
        [$cSuper, 'admin@careconnect.com', 'Admin@123'],
        [$cOrgA,  'orgadmin@hospital.com', 'OrgAdmin@123'],
        [$cDoc1,  'dr.jagadish@careconnect.com', 'Psych@123'],
        [$cDoc2,  'dr.ashma@careconnect.com', 'Psych@123'],
        [$cUser,  'nirdesh@careconnect.com', 'User@123'],
        [$cOther, 'anita@careconnect.com', 'User@123'],
    ] as [$jar, $em, $pw]) {
        $lg = v5_http("$baseUrl/public/login.php", $jar);
        v5_http("$baseUrl/public/login.php", $jar, 'POST', ['_csrf_token' => v5_csrf($lg['body']), 'email' => $em, 'password' => $pw]);
    }

    // Verify expired (>7 days) session auto-logs out immediately!
    $cSuperLines = (string)@file_get_contents($cSuper);
    $foundSess = false;
    if (preg_match('/(?:careconnect_sess|PHPSESSID)\s+(\S+)/', $cSuperLines, $sm)) {
        foreach ([$sessDir, sys_get_temp_dir(), 'D:/xampp/tmp'] as $candDir) {
            $exactFile = rtrim($candDir, '/\\') . '/sess_' . $sm[1];
            if (is_file($exactFile)) {
                $cRaw = (string)file_get_contents($exactFile);
                $oldT = time() - 604805; // 168h + 5s ago
                $patched = preg_replace('/_login_at\|i:\d+;/', '_login_at|i:' . $oldT . ';', $cRaw);
                if ($patched !== null && $patched !== $cRaw) {
                    file_put_contents($exactFile, $patched);
                    $foundSess = true;
                }
                break;
            }
        }
    }
    $expiredSuper = v5_http("$baseUrl/admin/admin-dashboard.php", $cSuper, 'GET', [], false);
    v5_assert($foundSess && $expiredSuper['code'] === 302 && str_contains($expiredSuper['redirect'], 'login.php'), 'Session older than 7 days (168h) auto-logs out');

    // Fresh Super Admin login
    $lgSa = v5_http("$baseUrl/public/login.php", $cSuper);
    v5_http("$baseUrl/public/login.php", $cSuper, 'POST', ['_csrf_token' => v5_csrf($lgSa['body']), 'email' => 'admin@careconnect.com', 'password' => 'Admin@123']);

    echo "\n=== 2. Multi-Tenant Organizations & Strict RBAC ===\n";
    $saOrgs = v5_http("$baseUrl/admin/admin-organizations.php", $cSuper);
    v5_assert($saOrgs['code'] === 200, 'Super Admin accesses Organizations tower (200)');
    v5_no_err($saOrgs['body'], 'admin-organizations.php');

    // Org Admin portal smoke test
    foreach (['/org/org-dashboard.php', '/org/org-doctors.php', '/org/org-activity.php'] as $p) {
        $r = v5_http("$baseUrl$p", $cOrgA);
        v5_assert($r['code'] === 200, "Org Admin accesses $p (200)");
        v5_no_err($r['body'], $p);
    }

    // Strict RBAC: Org Admin BLOCKED from Super Admin tower!
    $oaTryAdmin = v5_http("$baseUrl/admin/admin-dashboard.php", $cOrgA, 'GET', [], false);
    v5_assert($oaTryAdmin['code'] === 302 && str_contains($oaTryAdmin['redirect'], 'org-dashboard.php'), 'Org Admin BLOCKED from Super Admin dashboard (302)');
    $oaTryOrgs = v5_http("$baseUrl/admin/admin-organizations.php", $cOrgA, 'GET', [], false);
    v5_assert($oaTryOrgs['code'] === 302 && str_contains($oaTryOrgs['redirect'], 'org-dashboard.php'), 'Org Admin BLOCKED from Super Admin organizations (302)');

    // Strict RBAC: User & Doctor BLOCKED from Org Admin portal!
    $uTryOrg = v5_http("$baseUrl/org/org-dashboard.php", $cUser, 'GET', [], false);
    v5_assert($uTryOrg['code'] === 302 && str_contains($uTryOrg['redirect'], 'user-dashboard.php'), 'User BLOCKED from Org Admin portal (302)');
    $dTryOrg = v5_http("$baseUrl/org/org-dashboard.php", $cDoc1, 'GET', [], false);
    v5_assert($dTryOrg['code'] === 302 && str_contains($dTryOrg['redirect'], 'psychologist-dashboard.php'), 'Doctor BLOCKED from Org Admin portal (302)');

    // Org Admin A adds a new doctor -> Super Admin monitors it!
    $oaDocPage = v5_http("$baseUrl/org/org-doctors.php", $cOrgA);
    v5_http("$baseUrl/org/org-doctors.php", $cOrgA, 'POST', [
        '_csrf_token'    => v5_csrf($oaDocPage['body']),
        'action'         => 'add_doctor',
        'first_name'     => 'Dr. Suman',
        'last_name'      => 'KC',
        'email'          => 'dr.suman@hospital.com',
        'license_number' => 'NMC-2026-9988',
        'specialization' => 'Youth Counseling',
        'password'       => 'DocPass@123',
    ]);
    $newDocRow = $pdo->query("SELECT id, organization_id, status, verification_status FROM users WHERE email = 'dr.suman@hospital.com' LIMIT 1")->fetch();
    v5_assert($newDocRow && $newDocRow['status'] === 'active' && $newDocRow['verification_status'] === 'verified', 'Org Admin adds & grants access to new doctor');

    $saMonitor = v5_http("$baseUrl/admin/admin-organizations.php", $cSuper);
    v5_assert(str_contains($saMonitor['body'], 'Dr. Suman KC') && str_contains($saMonitor['body'], 'Org Add Doctor'), 'Super Admin sees Org Admin doctor-access grant in audit monitor');

    // Cross-Tenant IDOR: Org Admin A CANNOT suspend a doctor in School B!
    v5_http("$baseUrl/admin/admin-organizations.php", $cSuper, 'POST', [
        '_csrf_token'   => v5_csrf($saMonitor['body']),
        'action'        => 'create_org',
        'name'          => 'Lumbini Model School',
        'org_type'      => 'school',
        'location'      => 'Butwal',
    ]);
    $orgBId = (int)$pdo->query("SELECT id FROM organizations WHERE name = 'Lumbini Model School' LIMIT 1")->fetchColumn();
    $pdo->prepare("UPDATE users SET organization_id = ? WHERE email = 'dr.ashma@careconnect.com'")->execute([$orgBId]);
    $docBId = (int)$pdo->query("SELECT id FROM users WHERE email = 'dr.ashma@careconnect.com' LIMIT 1")->fetchColumn();

    $oaDocPage2 = v5_http("$baseUrl/org/org-doctors.php", $cOrgA);
    v5_http("$baseUrl/org/org-doctors.php", $cOrgA, 'POST', [
        '_csrf_token' => v5_csrf($oaDocPage2['body']),
        'action'      => 'suspend_doctor',
        'doctor_id'   => $docBId,
    ]);
    $docBStatus = (string)$pdo->query("SELECT status FROM users WHERE id = $docBId")->fetchColumn();
    v5_assert($docBStatus === 'active', 'Cross-Tenant IDOR blocked: Org A cannot suspend Org B doctor');

    echo "\n=== 3. Patient Previous Consultation History RBAC & Anonymity ===\n";
    $userRow = $pdo->query("SELECT * FROM users WHERE email = 'nirdesh@careconnect.com' LIMIT 1")->fetch();
    $doc1Id = (int)$pdo->query("SELECT id FROM users WHERE email = 'dr.jagadish@careconnect.com' LIMIT 1")->fetchColumn();

    // Create consultation with Doc 1 (past) and Doc 2 (current)
    $pdo->prepare("INSERT INTO appointments (booking_code, user_id, psychologist_id, appointment_date, appointment_time, session_type, is_anonymous, status) VALUES ('APT-V5-D1', ?, ?, ?, '09:00 AM', 'Chat Counseling', 1, 'completed')")
        ->execute([(int)$userRow['id'], $doc1Id, date('Y-m-d', strtotime('-5 days'))]);
    $pdo->prepare("INSERT INTO appointments (booking_code, user_id, psychologist_id, appointment_date, appointment_time, session_type, is_anonymous, status) VALUES ('APT-V5-D2', ?, ?, ?, '10:30 AM', 'Chat Counseling', 1, 'confirmed')")
        ->execute([(int)$userRow['id'], $docBId, date('Y-m-d', strtotime('+1 days'))]);
    $d2ApptId = (int)$pdo->lastInsertId();

    // Doc 2 checks history -> sees prior consultation with Dr. Jagadish Oli, ZERO PII leaked!
    $hDoc2 = v5_http("$baseUrl/public/patient-history.php?appt_id=$d2ApptId", $cDoc2);
    v5_assert($hDoc2['code'] === 200 && str_contains($hDoc2['body'], 'Dr. Jagadish Oli'), 'Second doctor sees patient prior consultation with Dr. Jagadish Oli');
    v5_assert(!str_contains($hDoc2['body'], (string)$userRow['first_name']) && !str_contains($hDoc2['body'], (string)$userRow['email']), 'ANONYMITY: Zero patient PII leaked in consultation history');

    // Super Admin sees full history
    $hSuper = v5_http("$baseUrl/public/patient-history.php?user_id=" . (int)$userRow['id'], $cSuper);
    v5_assert($hSuper['code'] === 200 && str_contains($hSuper['body'], 'Dr. Jagadish Oli') && str_contains($hSuper['body'], (string)$userRow['first_name']), 'Super Admin sees full audit consultation history');

    // User & Org Admin strictly BLOCKED (403)
    $hUser = v5_http("$baseUrl/public/patient-history.php?appt_id=$d2ApptId", $cUser);
    v5_assert($hUser['code'] === 403, 'Regular user BLOCKED from consultation history endpoint (403)');
    $hOrgA = v5_http("$baseUrl/public/patient-history.php?appt_id=$d2ApptId", $cOrgA);
    v5_assert($hOrgA['code'] === 403, 'Org Admin BLOCKED from consultation history endpoint (403)');

    echo "\n=== 4. v5.1 Avatar Fix (Super Admin), Favicon & EN/NE i18n ===\n";
    // Create a tiny real 1x1 PNG in uploads/avatars/ temporarily and assign to user
    $avDir = $root . '/uploads/avatars';
    if (!is_dir($avDir)) @mkdir($avDir, 0775, true);
    $avFile = $avDir . '/avatar_test_v51.png';
    $pngData = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');
    file_put_contents($avFile, $pngData);
    $pdo->prepare("UPDATE users SET avatar_path = 'uploads/avatars/avatar_test_v51.png' WHERE id = ?")->execute([(int)$userRow['id']]);

    $avSuper = v5_http("$baseUrl/public/avatar.php?u=" . (int)$userRow['id'], $cSuper);
    v5_assert($avSuper['code'] === 200 && strlen($avSuper['body']) > 20, 'Super Admin can view user uploaded profile photo (200)');
    $avOther = v5_http("$baseUrl/public/avatar.php?u=" . (int)$userRow['id'], $cOther);
    v5_assert($avOther['code'] === 403, 'Unrelated user still blocked from viewing another user photo (403)');
    @unlink($avFile);

    // Favicon presence on standalone pages
    v5_assert(str_contains($hSuper['body'], 'rel="icon"'), 'Favicon present on patient-history.php');

    // Language toggle EN -> Nepali
    $setPg = v5_http("$baseUrl/dashboard/userdash/settings.php", $cUser);
    v5_assert(str_contains($setPg['body'], 'नेपाली (Nepali)'), 'Settings page displays EN/Nepali language switcher');
    v5_http("$baseUrl/public/set-lang.php", $cUser, 'POST', ['_csrf_token' => v5_csrf($setPg['body']), 'lang' => 'ne']);
    $uDashNe = v5_http("$baseUrl/dashboard/userdash/user-dashboard.php", $cUser);
    v5_assert(str_contains($uDashNe['body'], 'ड्यासबोर्ड') && str_contains($uDashNe['body'], 'सन्देशहरू'), 'Nepali language switcher translates sidebar labels live');

    echo "\n=== 5. v5.2 Wellness Watchlist & Supportive Care Alerts ===\n";
    // Insert 2 sad/distressed posts for userRow to trigger monitoring suggestion
    $pdo->prepare("INSERT INTO posts (anon_post_code, user_id, title, category, content, is_anonymous, status) VALUES ('CC-WL-01', ?, 'Feeling hopeless and empty', 'Depression', 'I feel so lonely and exhausted every day, crying alone.', 1, 'new')")
        ->execute([(int)$userRow['id']]);
    $pdo->prepare("INSERT INTO posts (anon_post_code, user_id, title, category, content, is_anonymous, status) VALUES ('CC-WL-02', ?, 'Still very sad and broken', 'Depression', 'Everything feels hopeless and I am overwhelmed with dukha.', 1, 'new')")
        ->execute([(int)$userRow['id']]);

    $wlPage = v5_http("$baseUrl/admin/admin-watchlist.php", $cSuper);
    v5_assert($wlPage['code'] === 200 && str_contains($wlPage['body'], (string)$userRow['first_name']), 'Super Admin sees user with repeated sad posts in Wellness Watchlist');
    v5_no_err($wlPage['body'], 'admin-watchlist.php');

    // Dashboard alert card also surfaces the user
    $saDashWl = v5_http("$baseUrl/admin/admin-dashboard.php", $cSuper);
    v5_assert(str_contains($saDashWl['body'], 'Suggested Wellness Monitoring'), 'Super Admin dashboard surfaces Wellness Monitoring alert card');

    // Org Admin & regular user strictly BLOCKED from Watchlist
    $oaTryWl = v5_http("$baseUrl/admin/admin-watchlist.php", $cOrgA, 'GET', [], false);
    v5_assert($oaTryWl['code'] === 302, 'Org Admin BLOCKED from Super Admin Wellness Watchlist (302)');

    // Send supportive care message & 1166 helpline
    $careBefore = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = " . (int)$userRow['id'] . " AND title LIKE '%Not Alone%'")->fetchColumn();
    v5_http("$baseUrl/admin/admin-watchlist.php", $cSuper, 'POST', [
        '_csrf_token' => v5_csrf($wlPage['body']),
        'action'      => 'send_care',
        'user_id'     => (int)$userRow['id'],
    ]);
    $careAfter = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = " . (int)$userRow['id'] . " AND title LIKE '%Not Alone%'")->fetchColumn();
    v5_assert($careAfter === ($careBefore + 1), 'Super Admin sends supportive 1166 care check-in notification');
} finally {
    if (is_resource($srvProc)) { proc_terminate($srvProc); proc_close($srvProc); }
    @unlink($tmpDb);
    @unlink($srvLog);
    foreach ([$cSuper, $cOrgA, $cDoc1, $cDoc2, $cUser, $cOther] as $j) @unlink($j);
}

echo "\nV5 TEST SUMMARY: PASSED=$passed | FAILED=$failed\n";
exit($failed > 0 ? 1 : 0);
