<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

/**
 * CareConnect Full-Phase Automated Test Suite
 * Tests:
 *   1. Database schema & idempotent seeding (SQLite mirror of MySQL)
 *   2. Registration, unique verified identity enforcement, password hashing, login/logout
 *   3. Role-based access control (RBAC) across Public / User / Psychologist / Admin
 *   4. CSRF rejection on unauthenticated/tampered POSTs
 *   5. Anonymous Posting + STRICT ANONYMITY LEAK VERIFICATION via real HTTP requests
 *   6. Psychologist verification gate (unverified cannot reply -> admin verifies -> can reply)
 *   7. Full end-to-end flows: mood check-in, post edit/delete, reply helpful/report,
 *      appointments book/reschedule/confirm/complete/cancel, contact form, CSV export PII check,
 *      protected document download security
 *   8. Every PHP page renders cleanly (HTTP 200, no PHP warnings/notices/fatal errors)
 */

$root = dirname(__DIR__);
$testDbPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'careconnect_test_' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('CARECONNECT_DB_DRIVER=sqlite');
putenv('CARECONNECT_SQLITE_PATH=' . $testDbPath);
putenv('CARECONNECT_BASE_URL=');
putenv('CARECONNECT_APP_ENV=development');

require_once $root . '/includes/bootstrap.php';

$passed = 0;
$failed = 0;

function assert_true(bool $cond, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] $label\n";
    } else {
        $failed++;
        echo "  [FAIL] $label" . ($detail !== '' ? " — $detail" : '') . "\n";
    }
}

echo "=== 1. Schema & Seeding ===\n";
function run_seeder(string $root, string $testDbPath): string
{
    $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $env = array_merge(array_filter($_ENV, 'is_string'), [
        'CARECONNECT_DB_DRIVER'   => 'sqlite',
        'CARECONNECT_SQLITE_PATH' => $testDbPath,
        'CARECONNECT_BASE_URL'    => '',
        'CARECONNECT_APP_ENV'     => 'development',
    ]);
    $p = proc_open([PHP_BINARY, $root . '/database/seed.php'], $desc, $pipes, $root, $env);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($p);
    return $out;
}

$seedOut = run_seeder($root, $testDbPath);
assert_true(str_contains($seedOut, '[OK] Seed data ready.'), 'Initial seed runs cleanly', $seedOut);
// Run seed a second time to verify idempotency
$seedOut2 = run_seeder($root, $testDbPath);
assert_true(str_contains($seedOut2, '[OK] Seed data ready.'), 'Seeder is idempotent on re-run', $seedOut2);

$pdo = db();
assert_true((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 7, '7 seeded users exist (incl. org_admin)');
assert_true((int)$pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn() === 3, '3 seeded posts exist');

echo "\n=== 2. Auth & Unique Identity Verification ===\n";
$nonGmail = register_account([
    'first_name'       => 'Yahoo',
    'last_name'        => 'Tester',
    'email'            => 'blocked.user@yahoo.com',
    'password'         => 'SecurePass99',
    'confirm_password' => 'SecurePass99',
    'role'             => 'user',
]);
assert_true($nonGmail['ok'] === false && str_contains($nonGmail['error'], '@gmail.com'), 'Reject non-Gmail registration (@yahoo.com blocked)');

$regUser = register_account([
    'first_name'       => 'SecretPerson',
    'last_name'        => 'HiddenLast',
    'email'            => 'secret.person@gmail.com',
    'phone'            => '+977-9801112233',
    'id_type'          => 'Citizenship Card',
    'id_number'        => 'CIT-99887766',
    'password'         => 'SecurePass99',
    'confirm_password' => 'SecurePass99',
    'role'             => 'user',
]);
assert_true($regUser['ok'] === true, 'Register new @gmail.com user with identity details');

$dupEmail = register_account([
    'first_name' => 'Clone', 'last_name' => 'User',
    'email' => 'secret.person@gmail.com', 'password' => 'SecurePass99', 'confirm_password' => 'SecurePass99', 'role' => 'user'
]);
assert_true($dupEmail['ok'] === false, 'Reject duplicate email registration');

$dupPhone = register_account([
    'first_name' => 'Clone', 'last_name' => 'Phone',
    'email' => 'unique2@gmail.com', 'phone' => '+977-9801112233',
    'password' => 'SecurePass99', 'confirm_password' => 'SecurePass99', 'role' => 'user'
]);
assert_true($dupPhone['ok'] === false, 'Reject duplicate phone (one account per identity)');

$dupId = register_account([
    'first_name' => 'Clone', 'last_name' => 'ID',
    'email' => 'unique3@gmail.com', 'id_number' => 'CIT-99887766',
    'password' => 'SecurePass99', 'confirm_password' => 'SecurePass99', 'role' => 'user'
]);
assert_true($dupId['ok'] === false, 'Reject duplicate ID number (one account per identity)');

$badLogin = attempt_login('secret.person@gmail.com', 'WrongPass');
assert_true($badLogin['ok'] === false, 'Reject wrong password login');

$goodLogin = attempt_login('secret.person@gmail.com', 'SecurePass99');
assert_true($goodLogin['ok'] === true, 'Accept valid password login');
$storedHash = $pdo->query("SELECT password_hash FROM users WHERE email='secret.person@gmail.com'")->fetchColumn();
assert_true($storedHash !== 'SecurePass99' && password_verify('SecurePass99', (string)$storedHash), 'Password stored hashed (not plaintext)');

// Place a dummy protected document for secret user to verify admin-only access
$dummyDocName = 'document_test_' . bin2hex(random_bytes(4)) . '.pdf';
$dummyDocFull = $root . '/uploads/documents/' . $dummyDocName;
file_put_contents($dummyDocFull, "%PDF-1.4\n%CareConnect test doc\n");
$pdo->prepare('UPDATE users SET id_document_path = ? WHERE id = ?')
    ->execute(['uploads/documents/' . $dummyDocName, (int)$regUser['user_id']]);

echo "\n=== 3. Start Live PHP Server for Full HTTP E2E Tests ===\n";
$port = 18089;
$baseUrl = "http://127.0.0.1:$port";
$serverLog = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'careconnect_server_' . bin2hex(random_bytes(3)) . '.log';
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', $serverLog, 'a'],
    2 => ['file', $serverLog, 'a'],
];
$sessDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'careconnect_sess_' . bin2hex(random_bytes(3));
@mkdir($sessDir, 0775, true);
$serverEnv = array_merge($_ENV, $_SERVER, [
    'CARECONNECT_DB_DRIVER'   => 'sqlite',
    'CARECONNECT_SQLITE_PATH' => $testDbPath,
    'CARECONNECT_BASE_URL'    => '',
    'CARECONNECT_SESSION_DIR' => $sessDir,
    'CARECONNECT_APP_ENV'     => 'development',
]);
// Filter only string values for proc_open env
$cleanEnv = [];
foreach ($serverEnv as $k => $v) {
    if (is_string($k) && (is_string($v) || is_numeric($v))) {
        $cleanEnv[$k] = (string)$v;
    }
}
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $root], $descriptors, $pipes, $root, $cleanEnv);
if (!is_resource($proc)) {
    echo "Failed to start built-in PHP server.\n";
    @unlink($dummyDocFull);
    @unlink($testDbPath);
    exit(1);
}

// Wait for server readiness
$ready = false;
for ($i = 0; $i < 30; $i++) {
    $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
    if ($fp) {
        fclose($fp);
        $ready = true;
        break;
    }
    usleep(100000);
}
assert_true($ready, "Built-in PHP server listening on $baseUrl");

function http_client(string $url, string $cookieFile, string $method = 'GET', array $postFields = [], bool $follow = true): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_PROXY, '');
    curl_setopt($ch, CURLOPT_NOPROXY, '*');
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, $follow);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
    }
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $finalUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $redirectUrl = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    return ['code' => $code, 'body' => (string)$body, 'url' => $finalUrl, 'redirect' => $redirectUrl];
}

function extract_csrf(string $html): string
{
    if (preg_match('/name="_csrf_token"\s+value="([a-f0-9]+)"/i', $html, $m)) {
        return $m[1];
    }
    return '';
}

function assert_no_php_errors(string $html, string $label): void
{
    $plain = strip_tags($html);
    $matched = [];
    $bad = preg_match(
        '/(Fatal error:|Parse error:|Warning:|Notice:|Deprecated:|Uncaught |Undefined variable|Undefined array key|Trying to access array offset)/i',
        $plain,
        $matched
    ) === 1;
    assert_true(!$bad, "$label has no PHP errors/warnings", $bad ? 'Matched: ' . $matched[0] : '');
}

function login_via_http(string $baseUrl, string $cookieFile, string $email, string $pass): array
{
    @unlink($cookieFile);
    $page = http_client("$baseUrl/public/login.php", $cookieFile);
    $csrf = extract_csrf($page['body']);
    return http_client("$baseUrl/public/login.php", $cookieFile, 'POST', [
        '_csrf_token' => $csrf,
        'email'       => $email,
        'password'    => $pass,
    ]);
}

$cGuest = tempnam(sys_get_temp_dir(), 'cc_g_');
$cUser  = tempnam(sys_get_temp_dir(), 'cc_u_');
$cPsych = tempnam(sys_get_temp_dir(), 'cc_p_');
$cPendP = tempnam(sys_get_temp_dir(), 'cc_pp_');
$cAdmin = tempnam(sys_get_temp_dir(), 'cc_a_');

try {
    echo "\n=== 4. Public Pages Smoke Test ===\n";
    foreach (['index.php', 'about.php', 'features.php', 'works.php', 'faq.php', 'contact.php', 'privacy.php', 'terms.php', 'login.php', 'register.php'] as $pg) {
        $r = http_client("$baseUrl/public/$pg", $cGuest);
        assert_true($r['code'] === 200, "GET /public/$pg returns 200");
        assert_no_php_errors($r['body'], "/public/$pg");
    }

    // Submit Contact Us message
    $contactPage = http_client("$baseUrl/public/contact.php", $cGuest);
    $resContact = http_client("$baseUrl/public/contact.php", $cGuest, 'POST', [
        '_csrf_token' => extract_csrf($contactPage['body']),
        'name'        => 'E2E Visitor',
        'email'       => 'visitor@example.test',
        'subject'     => 'Automated test inquiry',
        'message'     => 'Testing real database persistence on contact form.',
    ]);
    assert_true($resContact['code'] === 200 && str_contains($resContact['body'], 'has been sent'), 'Contact form saves inquiry to DB');

    echo "\n=== 5. Security: RBAC & CSRF & Unauth Redirects ===\n";
    $rUnauth = http_client("$baseUrl/admin/admin-dashboard.php", $cGuest, 'GET', [], false);
    assert_true($rUnauth['code'] === 302 && str_contains($rUnauth['redirect'], 'login.php'), 'Guest redirected from admin panel to login');

    $rUnauthDoc = http_client("$baseUrl/admin/download-document.php?user_id=" . (int)$regUser['user_id'], $cGuest, 'GET', [], false);
    assert_true($rUnauthDoc['code'] === 302, 'Guest blocked from protected ID document');

    echo "\n=== 6. User Portal Full E2E + Pending Verification Gate + Anonymous Post Creation ===\n";
    // Before Super Admin approves, newly registered user sees Waiting for Verification page
    $uWaitLogin = login_via_http($baseUrl, $cUser, 'secret.person@gmail.com', 'SecurePass99');
    assert_true(str_contains($uWaitLogin['url'], 'pending-verification.php') && str_contains($uWaitLogin['body'], 'Waiting for Admin Approval'), 'Unapproved user sees Waiting for Verification page upon login');
    $uDashBlocked = http_client("$baseUrl/dashboard/userdash/user-dashboard.php", $cUser, 'GET', [], false);
    assert_true($uDashBlocked['code'] === 302 && str_contains($uDashBlocked['redirect'], 'pending-verification.php'), 'Unapproved user blocked from dashboard until Admin approves');

    // Approve user via DB for rest of User Portal E2E (Admin approval UI + email tested in Section 8 & test_v6)
    $pdo->prepare("UPDATE users SET verification_status = 'verified', status = 'active' WHERE id = ?")->execute([(int)$regUser['user_id']]);
    $uLogin = login_via_http($baseUrl, $cUser, 'secret.person@gmail.com', 'SecurePass99');
    assert_true(str_contains($uLogin['url'], 'user-dashboard.php'), 'Approved user login redirects to user-dashboard.php');

    // RBAC: User cannot open Admin or Psychologist pages
    $uTryAdmin = http_client("$baseUrl/admin/admin-dashboard.php", $cUser, 'GET', [], false);
    assert_true($uTryAdmin['code'] === 302 && str_contains($uTryAdmin['redirect'], 'user-dashboard.php'), 'User blocked from admin panel (RBAC)');

    $uTryDoc = http_client("$baseUrl/admin/download-document.php?user_id=" . (int)$regUser['user_id'], $cUser, 'GET', [], false);
    assert_true($uTryDoc['code'] === 302, 'User blocked from admin document viewer (RBAC)');

    // Check all user pages render cleanly
    foreach (['user-dashboard.php', 'profile.php', 'create-post.php', 'my-posts.php', 'replies.php', 'appointments.php', 'notifications.php', 'settings.php'] as $pg) {
        $r = http_client("$baseUrl/dashboard/userdash/$pg", $cUser);
        assert_true($r['code'] === 200, "GET /dashboard/userdash/$pg returns 200");
        assert_no_php_errors($r['body'], "/dashboard/userdash/$pg");
    }

    // CSRF rejection test on create-post
    $badCsrf = http_client("$baseUrl/dashboard/userdash/create-post.php", $cUser, 'POST', [
        '_csrf_token' => 'deadbeef_invalid',
        'title'       => 'Should Fail CSRF',
        'category'    => 'Anxiety',
        'content'     => 'This must never be inserted without valid CSRF.',
        'privacy'     => 'anonymous',
    ]);
    assert_true(str_contains($badCsrf['body'], 'security token was invalid'), 'Invalid CSRF token rejected');
    assert_true((int)$pdo->query("SELECT COUNT(*) FROM posts WHERE title='Should Fail CSRF'")->fetchColumn() === 0, 'Tampered CSRF post NOT inserted');

    // Valid anonymous post creation
    $cpPage = http_client("$baseUrl/dashboard/userdash/create-post.php", $cUser);
    $cpRes = http_client("$baseUrl/dashboard/userdash/create-post.php", $cUser, 'POST', [
        '_csrf_token' => extract_csrf($cpPage['body']),
        'title'       => 'E2E Anonymous Stress Concern',
        'category'    => 'Stress',
        'content'     => 'I feel completely overwhelmed with finals and need anonymous professional support.',
        'privacy'     => 'anonymous',
    ]);
    assert_true(str_contains($cpRes['body'], 'E2E Anonymous Stress Concern'), 'Anonymous post created & visible in My Posts');

    $anonPost = $pdo->query("SELECT * FROM posts WHERE title='E2E Anonymous Stress Concern' LIMIT 1")->fetch();
    assert_true(!empty($anonPost['anon_post_code']) && str_starts_with($anonPost['anon_post_code'], 'CC-'), 'Unique anonymous post code generated: ' . ($anonPost['anon_post_code'] ?? ''));

    // Daily Mood Check-in
    $udPage = http_client("$baseUrl/dashboard/userdash/user-dashboard.php", $cUser);
    $moodRes = http_client("$baseUrl/dashboard/userdash/user-dashboard.php", $cUser, 'POST', [
        '_csrf_token' => extract_csrf($udPage['body']),
        'action'      => 'mood_checkin',
        'mood'        => 'Great',
        'note'        => 'Feeling hopeful today',
    ]);
    assert_true(str_contains($moodRes['body'], 'Check-in saved!'), 'Daily mood check-in updates wellness score');

    // Book anonymous appointment with Dr. Jagadish
    $psych1Row = $pdo->query("SELECT id FROM users WHERE email='dr.jagadish@careconnect.com'")->fetch();
    $apptPage = http_client("$baseUrl/dashboard/userdash/appointments.php", $cUser);
    $apptRes = http_client("$baseUrl/dashboard/userdash/appointments.php", $cUser, 'POST', [
        '_csrf_token'      => extract_csrf($apptPage['body']),
        'action'           => 'book',
        'psychologist_id'  => (int)$psych1Row['id'],
        'appointment_date' => date('Y-m-d', strtotime('+3 days')),
        'appointment_time' => '02:00 PM',
        'session_type'     => 'Video Consultation',
        'reason'           => 'Need confidential guidance',
        'is_anonymous'     => '1',
    ]);
    assert_true(str_contains($apptRes['body'], 'Appointment requested'), 'User booked anonymous appointment');

    echo "\n=== 7. STRICT ANONYMITY LEAK & Psychologist Portal E2E ===\n";
    $pLogin = login_via_http($baseUrl, $cPsych, 'dr.jagadish@careconnect.com', 'Psych@123');
    assert_true(str_contains($pLogin['url'], 'psychologist-dashboard.php'), 'Verified psychologist login redirects properly');

    foreach (['psychologist-dashboard.php', 'psychologist-posts.php', 'psychologist-replies.php', 'psychologist-appointments.php', 'psychologist-profile.php', 'psychologist-settings.php'] as $pg) {
        $r = http_client("$baseUrl/psychologist/$pg", $cPsych);
        assert_true($r['code'] === 200, "GET /psychologist/$pg returns 200");
        assert_no_php_errors($r['body'], "/psychologist/$pg");
    }

    // Check STRICT ANONYMITY on posts, dashboard, and appointments
    $pPostsHtml = http_client("$baseUrl/psychologist/psychologist-posts.php", $cPsych)['body'];
    $pDashHtml  = http_client("$baseUrl/psychologist/psychologist-dashboard.php", $cPsych)['body'];
    $pApptHtml  = http_client("$baseUrl/psychologist/psychologist-appointments.php", $cPsych)['body'];
    $combinedPsych = $pPostsHtml . "\n" . $pDashHtml . "\n" . $pApptHtml;

    $anonCode = is_array($anonPost) ? (string)$anonPost['anon_post_code'] : '';
    assert_true($anonCode !== '' && str_contains($pPostsHtml, $anonCode), 'Psychologist sees anonymous post code');
    assert_true(!str_contains($combinedPsych, 'SecretPerson'), 'ANONYMITY CHECK: First name NEVER leaked to psychologist');
    assert_true(!str_contains($combinedPsych, 'HiddenLast'), 'ANONYMITY CHECK: Last name NEVER leaked to psychologist');
    assert_true(!str_contains($combinedPsych, 'secret.person@gmail.com'), 'ANONYMITY CHECK: Email NEVER leaked to psychologist');
    assert_true(!str_contains($combinedPsych, '9801112233'), 'ANONYMITY CHECK: Phone NEVER leaked to psychologist');
    assert_true(!str_contains($combinedPsych, 'CIT-99887766'), 'ANONYMITY CHECK: ID number NEVER leaked to psychologist');

    // Verified psychologist replies to anonymous post
    $replyRes = http_client("$baseUrl/psychologist/psychologist-posts.php", $cPsych, 'POST', [
        '_csrf_token' => extract_csrf($pPostsHtml),
        'action'      => 'reply',
        'post_id'     => (int)$anonPost['id'],
        'content'     => 'You are doing your best and it is okay to feel overwhelmed. Try prioritizing sleep and taking short breathing breaks.',
    ]);
    assert_true(str_contains($replyRes['body'], 'guidance has been sent'), 'Verified psychologist replied to anonymous post');

    // Confirm anonymous appointment
    $bookedAppt = $pdo->query("SELECT id FROM appointments WHERE reason='Need confidential guidance' LIMIT 1")->fetch();
    $pApptConfirm = http_client("$baseUrl/psychologist/psychologist-appointments.php", $cPsych, 'POST', [
        '_csrf_token'    => extract_csrf($pApptHtml),
        'action'         => 'confirm',
        'appointment_id' => (int)$bookedAppt['id'],
        'meeting_link'   => 'https://meet.google.com/abc-defg-hij',
    ]);
    assert_true(str_contains($pApptConfirm['body'], 'Appointment confirmed'), 'Psychologist confirmed anonymous appointment');

    // Verify user sees reply & notification
    $uRepliesHtml = http_client("$baseUrl/dashboard/userdash/replies.php", $cUser)['body'];
    assert_true(str_contains($uRepliesHtml, 'prioritizing sleep'), 'User receives psychologist reply in Replies page');

    // Unverified psychologist cannot access clinical portal (redirected to waiting screen) and CANNOT reply
    $sauravWait = login_via_http($baseUrl, $cPendP, 'dr.saurav@careconnect.com', 'Psych@123');
    assert_true(str_contains($sauravWait['url'], 'pending-verification.php') && str_contains($sauravWait['body'], 'Waiting for Admin Approval'), 'Unverified psychologist lands on Waiting for Verification page');
    $ppTry = http_client("$baseUrl/psychologist/psychologist-posts.php", $cPendP, 'GET', [], false);
    assert_true($ppTry['code'] === 302 && str_contains($ppTry['redirect'], 'pending-verification.php'), 'Unverified psychologist blocked from clinical posts queue');

    echo "\n=== 8. Admin Panel Full E2E + Verification + CSV Privacy Check ===\n";
    $aLogin = login_via_http($baseUrl, $cAdmin, 'admin@careconnect.com', 'Admin@123');
    assert_true(str_contains($aLogin['url'], 'admin-dashboard.php'), 'Admin login redirects to admin-dashboard.php');

    foreach ([
        'admin-dashboard.php', 'admin-users.php', 'admin-psychologists.php',
        'admin-posts.php', 'admin-reports.php', 'admin-settings.php',
        'admin-view-user.php?id=' . (int)$regUser['user_id'],
        'admin-view-psychologist.php?id=' . (int)$psych1Row['id'],
    ] as $pg) {
        $r = http_client("$baseUrl/admin/$pg", $cAdmin);
        assert_true($r['code'] === 200, "GET /admin/$pg returns 200");
        assert_no_php_errors($r['body'], "/admin/$pg");
    }

    // Admin CAN view protected ID document
    $aDoc = http_client("$baseUrl/admin/download-document.php?user_id=" . (int)$regUser['user_id'], $cAdmin);
    assert_true($aDoc['code'] === 200 && str_contains($aDoc['body'], '%PDF-1.4'), 'Admin can view protected ID document');

    // Admin verifies pending psychologist Dr. Saurav
    $sauravId = (int)$pdo->query("SELECT id FROM users WHERE email='dr.saurav@careconnect.com'")->fetchColumn();
    $avpPage = http_client("$baseUrl/admin/admin-view-psychologist.php?id=$sauravId", $cAdmin);
    $verifyRes = http_client("$baseUrl/admin/admin-view-psychologist.php?id=$sauravId", $cAdmin, 'POST', [
        '_csrf_token'       => extract_csrf($avpPage['body']),
        'action'            => 'verify',
        'verification_note' => 'License verified in NMC registry.',
    ]);
    assert_true(str_contains($verifyRes['body'], 'approved and verified'), 'Admin approves pending psychologist');
    $newStatus = $pdo->query("SELECT verification_status FROM users WHERE id=$sauravId")->fetchColumn();
    assert_true($newStatus === 'verified', 'Psychologist verification_status updated in DB');

    // Now Dr. Saurav CAN reply!
    $ppAfter = http_client("$baseUrl/psychologist/psychologist-posts.php", $cPendP);
    $ppReplyOk = http_client("$baseUrl/psychologist/psychologist-posts.php", $cPendP, 'POST', [
        '_csrf_token' => extract_csrf($ppAfter['body']),
        'action'      => 'reply',
        'post_id'     => (int)$anonPost['id'],
        'content'     => 'Welcome! After verification I can now offer supportive guidance on your stress.',
    ]);
    assert_true(str_contains($ppReplyOk['body'], 'guidance has been sent'), 'Newly verified psychologist can now reply');

    // Admin sees Contact Us inquiry in inbox
    $aSettings = http_client("$baseUrl/admin/admin-settings.php", $cAdmin)['body'];
    assert_true(str_contains($aSettings, 'Automated test inquiry'), 'Admin sees submitted Contact Us message in inbox');

    // CSV export must contain post code & category, NEVER real user PII
    $csv = http_client("$baseUrl/admin/admin-reports.php?export=csv", $cAdmin);
    assert_true($csv['code'] === 200 && str_contains($csv['body'], $anonPost['anon_post_code']), 'Admin CSV export works');
    assert_true(!str_contains($csv['body'], 'SecretPerson') && !str_contains($csv['body'], 'secret.person@gmail.com'), 'CSV export preserves anonymity (no PII)');

    // XSS escaping test
    $cpPage2 = http_client("$baseUrl/dashboard/userdash/create-post.php", $cUser);
    http_client("$baseUrl/dashboard/userdash/create-post.php", $cUser, 'POST', [
        '_csrf_token' => extract_csrf($cpPage2['body']),
        'title'       => 'XSS <script>alert(1)</script> Test',
        'category'    => 'Other',
        'content'     => 'Checking output escaping for <img src=x onerror=alert(1)> safely.',
        'privacy'     => 'anonymous',
    ]);
    $xssCheck = http_client("$baseUrl/psychologist/psychologist-posts.php", $cPsych)['body'];
    assert_true(!str_contains($xssCheck, '<script>alert(1)</script>') && str_contains($xssCheck, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'XSS payload properly HTML-escaped');

    echo "\n=== 9. Production Readiness & Hardening Checks ===\n";
    assert_true(is_file($root . '/.env.example') && is_file($root . '/.gitignore') && is_file($root . '/.htaccess') && is_file($root . '/CHANGELOG.md'), '.env.example, .gitignore, .htaccess, and CHANGELOG.md exist');
    assert_true(safe_external_url('javascript:alert(1)') === null, 'safe_external_url blocks javascript: XSS');
    assert_true(safe_external_url('https://meet.google.com/abc-defg-hij') === 'https://meet.google.com/abc-defg-hij', 'safe_external_url allows valid HTTPS link');

    // Brute-force login lockout test (uses dedicated email)
    $bfEmail = 'ratelimit.test@example.test';
    login_clear_failures($bfEmail);
    for ($i = 0; $i < LOGIN_MAX_ATTEMPTS; $i++) {
        attempt_login($bfEmail, 'wrong-password');
    }
    $lockedRes = attempt_login($bfEmail, 'wrong-password');
    assert_true(str_contains($lockedRes['error'], 'Too many failed login attempts'), 'Brute-force login rate limiter locks out repeated failures');
    login_clear_failures($bfEmail);

    // Unauthenticated avatar access blocked (no ID enumeration)
    $guestAvatar = http_client("$baseUrl/public/avatar.php?u=" . (int)$regUser['user_id'], $cGuest, 'GET', [], false);
    assert_true($guestAvatar['code'] === 403, 'Guest blocked from avatar enumeration endpoint');

    // Local SVG avatars (no external ui-avatars.com PII leak)
    $av = avatar_url(['id' => 999999, 'first_name' => 'SecretPerson', 'last_name' => 'HiddenLast', 'avatar_path' => null]);
    assert_true(str_starts_with($av, 'data:image/svg+xml;base64,') && !str_contains($av, 'ui-avatars.com'), 'Avatars generated locally as SVG (zero external PII leak)');

    // Internal directory .htaccess protection exists
    assert_true(
        is_file($root . '/config/.htaccess') && is_file($root . '/includes/.htaccess')
        && is_file($root . '/database/.htaccess') && is_file($root . '/tests/.htaccess'),
        'Deny-all .htaccess files exist inside config/, includes/, database/, tests/'
    );

    // Unverified psychologist cannot see posts
    $unvRes = register_account([
        'first_name' => 'Unv', 'last_name' => 'Doc', 'email' => 'unv.doc@gmail.com',
        'password' => 'Pass@1234', 'confirm_password' => 'Pass@1234',
        'role' => 'psychologist', 'license_number' => 'TMP-UNV-999', 'specialization' => 'General',
    ]);
    assert_true($unvRes['ok'] === true, 'Registered unverified psychologist for gate test');
    $cUnv = tempnam(sys_get_temp_dir(), 'cc_unv_');
    login_via_http($baseUrl, $cUnv, 'unv.doc@gmail.com', 'Pass@1234');
    $unvPostsHtml = http_client("$baseUrl/psychologist/psychologist-posts.php", $cUnv)['body'];
    assert_true(!str_contains($unvPostsHtml, 'E2E Anonymous Stress Concern'), 'Unverified psychologist CANNOT read anonymous posts');
    @unlink($cUnv);

    echo "\n=== 10. v1.4.0 Features: Password Reset, Strong Policy, Notifs & Double-Booking ===\n";
    // Weak password rejected
    $weakRes = register_account([
        'first_name' => 'Weak', 'last_name' => 'Pass', 'email' => 'weak@gmail.com',
        'password' => 'abc123', 'confirm_password' => 'abc123', 'role' => 'user',
    ]);
    assert_true($weakRes['ok'] === false && str_contains($weakRes['error'], '8 characters'), 'Weak 6-char password rejected by strong policy');

    // Forgot + Reset Password pages & token lifecycle
    $fpGet = http_client("$baseUrl/public/forgot-password.php", $cGuest);
    assert_true($fpGet['code'] === 200, 'GET /public/forgot-password.php returns 200');
    assert_no_php_errors($fpGet['body'], '/public/forgot-password.php');
    $fpPost = http_client("$baseUrl/public/forgot-password.php", $cGuest, 'POST', [
        '_csrf_token' => extract_csrf($fpGet['body']),
        'email'       => 'secret.person@gmail.com',
    ]);
    assert_true(str_contains($fpPost['body'], 'reset-password.php?token='), 'Dev mode shows expiring one-time reset link');
    preg_match('/reset-password\.php\?token=([a-f0-9]+)/i', $fpPost['body'], $tm);
    $resetToken = $tm[1] ?? '';
    assert_true($resetToken !== '', 'Extracted 256-bit reset token');

    $rpGet = http_client("$baseUrl/public/reset-password.php?token=$resetToken", $cGuest);
    assert_true($rpGet['code'] === 200, 'GET /public/reset-password.php returns 200');
    $rpPost = http_client("$baseUrl/public/reset-password.php?token=$resetToken", $cGuest, 'POST', [
        '_csrf_token'      => extract_csrf($rpGet['body']),
        'token'            => $resetToken,
        'password'         => 'NewStrongPass99',
        'confirm_password' => 'NewStrongPass99',
    ]);
    assert_true(str_contains($rpPost['body'], 'has been reset securely'), 'Password reset completes via single-use token');
    // Reusing token must fail
    $rpReuse = http_client("$baseUrl/public/reset-password.php?token=$resetToken", $cGuest);
    assert_true(str_contains($rpReuse['body'], 'invalid, already used, or has expired'), 'Single-use reset token cannot be reused');

    // Verify new password works
    $newLoginCheck = attempt_login('secret.person@gmail.com', 'NewStrongPass99');
    assert_true($newLoginCheck['ok'] === true, 'Login succeeds with newly reset password');

    // Psychologist & Admin notification inbox pages
    $pNotif = http_client("$baseUrl/psychologist/psychologist-notifications.php", $cPsych);
    assert_true($pNotif['code'] === 200, 'GET /psychologist/psychologist-notifications.php returns 200');
    assert_no_php_errors($pNotif['body'], '/psychologist/psychologist-notifications.php');

    $aNotif = http_client("$baseUrl/admin/admin-notifications.php", $cAdmin);
    assert_true($aNotif['code'] === 200, 'GET /admin/admin-notifications.php returns 200');
    assert_no_php_errors($aNotif['body'], '/admin/admin-notifications.php');

    // Double-booking prevention test
    $apptDateDup = date('Y-m-d', strtotime('+3 days'));
    $uApptPage = http_client("$baseUrl/dashboard/userdash/appointments.php", $cUser);
    $dupBook = http_client("$baseUrl/dashboard/userdash/appointments.php", $cUser, 'POST', [
        '_csrf_token'      => extract_csrf($uApptPage['body']),
        'action'           => 'book',
        'psychologist_id'  => (int)$psych1Row['id'],
        'appointment_date' => $apptDateDup,
        'appointment_time' => '02:00 PM',
        'session_type'     => 'Video Consultation',
        'reason'           => 'Duplicate slot attempt',
    ]);
    assert_true(str_contains($dupBook['body'], 'already booked'), 'Double-booking same doctor/date/time slot is blocked');

    echo "\n=== 11. v1.5.0 Features: Pagination, Mailer, GDPR Export & Self-Delete ===\n";
    // Pagination helper math
    $pm = paginate_meta(25, 10);
    assert_true($pm['total_pages'] === 3 && $pm['per_page'] === 10, 'Pagination computes 3 pages for 25 items');

    // GDPR JSON export excludes password_hash
    $gdprRes = http_client("$baseUrl/dashboard/userdash/settings.php?export=json", $cUser);
    assert_true($gdprRes['code'] === 200 && str_contains($gdprRes['body'], '"profile"') && !str_contains($gdprRes['body'], 'password_hash'), 'GDPR JSON export succeeds and excludes password_hash');

    // Mailer writes dev email safely
    assert_true(send_app_email('devcheck@example.test', 'Test Subject', 'Hello world') === true, 'Mailer logs email cleanly in dev mode');

    // Self-service account deletion removes user + unlinks uploaded file
    $delUser = register_account([
        'first_name' => 'SelfDel', 'last_name' => 'User', 'email' => 'selfdel@gmail.com',
        'password' => 'DeleteMe99', 'confirm_password' => 'DeleteMe99', 'role' => 'user',
    ]);
    assert_true($delUser['ok'] === true, 'Created temp account for self-delete test');
    $delFileName = 'document_selfdel_' . bin2hex(random_bytes(4)) . '.pdf';
    $delFileFull = $root . '/uploads/documents/' . $delFileName;
    file_put_contents($delFileFull, '%PDF-1.4 temp');
    $pdo->prepare("UPDATE users SET id_document_path = ?, verification_status = 'verified' WHERE id = ?")->execute(['uploads/documents/' . $delFileName, (int)$delUser['user_id']]);

    $cDel = tempnam(sys_get_temp_dir(), 'cc_del_');
    login_via_http($baseUrl, $cDel, 'selfdel@gmail.com', 'DeleteMe99');
    $sPage = http_client("$baseUrl/dashboard/userdash/settings.php", $cDel);
    $delPost = http_client("$baseUrl/dashboard/userdash/settings.php", $cDel, 'POST', [
        '_csrf_token'             => extract_csrf($sPage['body']),
        'action'                  => 'delete_account',
        'confirm_delete_password' => 'DeleteMe99',
    ]);
    assert_true(str_contains($delPost['body'], 'permanently deleted'), 'Self-service account deletion completes cleanly');
    assert_true((int)$pdo->query("SELECT COUNT(*) FROM users WHERE email='selfdel@gmail.com'")->fetchColumn() === 0, 'Deleted user removed from DB');
    assert_true(!file_exists($delFileFull), 'Deleted user uploaded ID document unlinked from disk');
    @unlink($cDel);

    echo "\n=== 12. v1.6.0 Feature: In-App Private Anonymous Session Chat ===\n";
    $chatApptId = (int)$bookedAppt['id'];
    // User sends private message in confirmed anonymous appointment
    $uChatPage = http_client("$baseUrl/dashboard/userdash/session-chat.php?id=$chatApptId", $cUser);
    assert_true($uChatPage['code'] === 200, 'GET /dashboard/userdash/session-chat.php returns 200');
    assert_no_php_errors($uChatPage['body'], 'user session-chat.php');
    $uChatSend = http_client("$baseUrl/dashboard/userdash/session-chat.php?id=$chatApptId", $cUser, 'POST', [
        '_csrf_token' => extract_csrf($uChatPage['body']),
        'message'     => 'Hello Doctor, sharing privately inside CareConnect chat.',
    ]);
    assert_true(str_contains($uChatSend['body'], 'sharing privately inside CareConnect chat'), 'User sent message in private session chat');

    // Psychologist sees message with STRICT ANONYMITY (no PII leak!)
    $pChatPage = http_client("$baseUrl/psychologist/session-chat.php?id=$chatApptId", $cPsych);
    assert_true($pChatPage['code'] === 200 && str_contains($pChatPage['body'], 'sharing privately inside CareConnect chat'), 'Psychologist reads message in session chat');
    assert_true(str_contains($pChatPage['body'], 'Anonymous Client') && !str_contains($pChatPage['body'], 'SecretPerson') && !str_contains($pChatPage['body'], 'secret.person@gmail.com'), 'ANONYMITY CHECK: Session chat hides client PII from psychologist');
    assert_no_php_errors($pChatPage['body'], 'psychologist session-chat.php');

    // Psychologist replies inside chat
    $pChatSend = http_client("$baseUrl/psychologist/session-chat.php?id=$chatApptId", $cPsych, 'POST', [
        '_csrf_token' => extract_csrf($pChatPage['body']),
        'message'     => 'Welcome, you are completely safe here. Take your time.',
    ]);
    assert_true(str_contains($pChatSend['body'], 'completely safe here'), 'Psychologist replied in private session chat');

    // IDOR check: Another verified user (nirdesh) CANNOT read secret user's session chat!
    $cOtherUser = tempnam(sys_get_temp_dir(), 'cc_ou_');
    login_via_http($baseUrl, $cOtherUser, 'nirdesh@careconnect.com', 'User@123');
    $idorChat = http_client("$baseUrl/dashboard/userdash/session-chat.php?id=$chatApptId", $cOtherUser);
    assert_true(!str_contains($idorChat['body'], 'sharing privately inside CareConnect chat'), 'IDOR CHECK: Other user blocked from reading private session chat');

    // v1.7.0 Live JSON polling endpoints + IDOR + anonymity
    $uPoll = http_client("$baseUrl/dashboard/userdash/session-chat-poll.php?id=$chatApptId&after=0", $cUser);
    assert_true($uPoll['code'] === 200 && str_contains($uPoll['body'], 'completely safe here'), 'User JSON polling returns session messages');
    $pPoll = http_client("$baseUrl/psychologist/session-chat-poll.php?id=$chatApptId&after=0", $cPsych);
    assert_true($pPoll['code'] === 200 && str_contains($pPoll['body'], 'sharing privately inside CareConnect chat') && !str_contains($pPoll['body'], 'SecretPerson') && !str_contains($pPoll['body'], 'sender_id'), 'Psychologist JSON polling preserves strict anonymity', 'code=' . $pPoll['code'] . ' body=' . substr($pPoll['body'], 0, 200));
    $idorPoll = http_client("$baseUrl/dashboard/userdash/session-chat-poll.php?id=$chatApptId&after=0", $cOtherUser);
    assert_true($idorPoll['code'] === 404, 'IDOR CHECK: Other user blocked from JSON polling endpoint');
    @unlink($cOtherUser);

} finally {
    proc_terminate($proc);
    proc_close($proc);
    foreach ([$cGuest, $cUser, $cPsych, $cPendP, $cAdmin, $dummyDocFull, $testDbPath, $serverLog] as $tmp) {
        if ($tmp && file_exists($tmp)) {
            @unlink($tmp);
        }
    }
    foreach ([$testDbPath . '-wal', $testDbPath . '-shm'] as $wal) {
        if (file_exists($wal)) {
            @unlink($wal);
        }
    }
}

echo "\n====================================\n";
echo "TOTAL PASSED: $passed | FAILED: $failed\n";
echo "====================================\n";
exit($failed === 0 ? 0 : 1);
