<?php
declare(strict_types=1);

/**
 * CareConnect v6.0.0 Comprehensive Test Suite
 * Covers: Unit tests (TOTP RFC 6238, AES-256-GCM, SVG Charts),
 *         Integration tests (Org Directory, Inquiries, Announcements, Anonymized Appointments, 2FA E2E),
 *         Security tests (Cross-Tenant IDOR, Anonymity Leak, XSS, Rate Limit 429, Recovery Single-Use, PWA).
 */

$testDb = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'careconnect_v6_' . getmypid() . '.sqlite';
@unlink($testDb);
$cookieDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cc_v6_cookies_' . getmypid();
@mkdir($cookieDir, 0775, true);
$sessDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cc_v6_sess_' . getmypid();
@mkdir($sessDir, 0775, true);
$testTotpKey = bin2hex(random_bytes(32));

putenv('CARECONNECT_DB_DRIVER=sqlite');
putenv('CARECONNECT_SQLITE_PATH=' . $testDb);
putenv('CARECONNECT_BASE_URL=');
putenv('CARECONNECT_APP_ENV=development');
putenv('TOTP_ENC_KEY=' . $testTotpKey);
putenv('RATE_LIMIT_INQUIRY_MAX=4');
putenv('RATE_LIMIT_2FA_MAX=4');

$_ENV['CARECONNECT_DB_DRIVER'] = 'sqlite';
$_ENV['CARECONNECT_SQLITE_PATH'] = $testDb;
$_ENV['TOTP_ENC_KEY'] = $testTotpKey;

$passed = 0;
$failed = 0;

function t_assert(bool $cond, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

// Seed fresh SQLite test DB
$seedOut = shell_exec(
    'CARECONNECT_DB_DRIVER=sqlite CARECONNECT_SQLITE_PATH=' . escapeshellarg($testDb) . ' php ' . escapeshellarg(__DIR__ . '/../database/seed.php') . ' 2>&1'
);
if (PHP_OS_FAMILY === 'Windows') {
    $cmd = 'powershell -NoProfile -Command "$env:CARECONNECT_DB_DRIVER=\'sqlite\'; $env:CARECONNECT_SQLITE_PATH=\'' . $testDb . '\'; php database/seed.php"';
    $seedOut = shell_exec($cmd);
}

require_once __DIR__ . '/../includes/bootstrap.php';

echo "=== 1. Unit Tests: 2FA / TOTP RFC 6238 & AES-256-GCM ===\n";
$rawBytes = random_bytes(20);
$b32 = cc_base32_encode($rawBytes);
t_assert(cc_base32_decode($b32) === $rawBytes, 'Base32 encode/decode round-trip exact');

$secret = cc_totp_generate_secret(20);
$nowTs = 1700000000;
$codeNow = cc_totp_code($secret, $nowTs);
$codePrev = cc_totp_code($secret, $nowTs - 30);
$codeFar = cc_totp_code($secret, $nowTs - 120);
t_assert((bool)preg_match('/^\d{6}$/', $codeNow), 'TOTP code is strictly 6 numeric digits');
t_assert(cc_totp_verify($secret, $codeNow, 1, $nowTs), 'TOTP verifies exact current code');
t_assert(cc_totp_verify($secret, $codePrev, 1, $nowTs), 'TOTP verifies ±1 window skew code');
t_assert(!cc_totp_verify($secret, $codeFar, 1, $nowTs), 'TOTP rejects expired code outside skew window');
t_assert(!cc_totp_verify($secret, 'abcdef', 1, $nowTs), 'TOTP rejects non-numeric code');

$enc = cc_totp_encrypt($secret);
t_assert(is_string($enc) && str_starts_with($enc, 'v1:') && !str_contains($enc, $secret), 'TOTP secret encrypted with AES-256-GCM (not plaintext)');
t_assert(cc_totp_decrypt($enc) === $secret, 'TOTP AES-256-GCM decrypt round-trip exact');
$tampered = substr($enc, 0, -2) . (substr($enc, -2) === 'AA' ? 'BB' : 'AA');
t_assert(cc_totp_decrypt($tampered) === null, 'Tampered AES-256-GCM ciphertext rejected');

$rec = cc_generate_recovery_codes(8);
t_assert(count($rec['plain']) === 8 && count(array_unique($rec['plain'])) === 8, 'Generates 8 unique recovery codes');
t_assert(!in_array($rec['plain'][0], $rec['hashes'], true), 'Recovery codes stored as SHA-256 hashes (never plaintext)');

echo "\n=== 2. Unit Tests: SVG Chart Helpers & XSS Escaping ===\n";
$xssSeries = [
    ['label' => '<script>alert(1)</script>', 'value' => 3, 'tooltip' => '"><img src=x onerror=alert(1)>'],
    ['label' => 'Tue', 'value' => 7],
];
$barSvg = render_bar_trend_svg($xssSeries, '#0f766e');
t_assert(str_contains($barSvg, '<svg') && !str_contains($barSvg, '<script>'), 'Bar chart SVG escapes XSS in labels/tooltips');

$u1Id = (int)db()->query("SELECT id FROM users WHERE email = 'nirdesh@careconnect.com'")->fetchColumn();
$chartData = cc_mood_chart_data($u1Id, 7);
$moodSvg = render_mood_trend_svg($chartData, '#4f46e5');
t_assert($chartData['total_entries'] >= 1 && str_contains($moodSvg, '<svg'), 'Mood trend chart fetches DB logs & renders SVG');

// Helper HTTP runner
$port = 18096;
$base = "http://127.0.0.1:{$port}";
$docRoot = realpath(__DIR__ . '/..');
$phpExe = PHP_BINARY;
$envVars = [
    'CARECONNECT_DB_DRIVER'   => 'sqlite',
    'CARECONNECT_SQLITE_PATH' => $testDb,
    'CARECONNECT_BASE_URL'    => '',
    'CARECONNECT_APP_ENV'     => 'development',
    'CARECONNECT_SESSION_DIR' => $sessDir,
    'TOTP_ENC_KEY'            => $testTotpKey,
    'RATE_LIMIT_INQUIRY_MAX'  => '4',
    'RATE_LIMIT_2FA_MAX'      => '4',
];
foreach ($envVars as $k => $v) {
    putenv($k . '=' . $v);
    $_ENV[$k] = $v;
}
$desc = [0 => ['pipe', 'r'], 1 => ['file', sys_get_temp_dir() . '/cc_v6_srv.log', 'w'], 2 => ['file', sys_get_temp_dir() . '/cc_v6_srv.log', 'a']];
$proc = proc_open([$phpExe, '-d', 'session.save_path=' . $sessDir, '-S', "127.0.0.1:{$port}", '-t', $docRoot], $desc, $pipes, $docRoot);
usleep(700000);

function http_req(string $url, string $cookieFile, ?array $post = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HEADER         => true,
        CURLOPT_COOKIEJAR      => $cookieFile,
        CURLOPT_COOKIEFILE     => $cookieFile,
        CURLOPT_PROXY          => '',
        CURLOPT_NOPROXY        => '*',
        CURLOPT_TIMEOUT        => 10,
    ]);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $raw = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $loc = '';
    if (preg_match('/^Location:\s*(.+)$/mi', substr($raw, 0, $hSize), $m)) {
        $loc = trim($m[1]);
    }
    curl_close($ch);
    return ['code' => $code, 'body' => substr($raw, $hSize), 'location' => $loc];
}

function get_csrf(string $html): string
{
    if (preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        return $m[1];
    }
    return '';
}

function no_php_err(string $body): bool
{
    return !preg_match('/\b(Fatal error|Parse error|Warning:|Notice:|Deprecated:|Undefined variable|Undefined array key)\b/i', strip_tags($body));
}

try {
    echo "\n=== 3. System Tests: PWA Files & Public Partner Centers ===\n";
    foreach (['/manifest.webmanifest', '/public/sw.js', '/public/offline.html'] as $assetPath) {
        $r = http_req($base . $assetPath, $cookieDir . '/guest.txt');
        t_assert($r['code'] === 200, "GET {$assetPath} returns 200");
    }

    $dirPage = http_req($base . '/public/organizations.php', $cookieDir . '/guest.txt');
    t_assert($dirPage['code'] === 200 && no_php_err($dirPage['body']), 'Public organizations directory loads cleanly (200)');
    t_assert(str_contains($dirPage['body'], 'CareConnect Model Hospital'), 'Directory lists verified CareConnect Model Hospital');

    $orgPub = http_req($base . '/public/organization.php?code=ORG-2026-DEMO01', $cookieDir . '/guest.txt');
    t_assert($orgPub['code'] === 200 && no_php_err($orgPub['body']), 'Public org profile page loads cleanly (200)');
    t_assert(str_contains($orgPub['body'], 'Dr. Jagadish Oli'), 'Public org profile shows verified doctor roster');
    t_assert(str_contains($orgPub['body'], 'Free Student Mental Wellness Camp'), 'Public org profile shows published announcement');

    $org404 = http_req($base . '/public/organization.php?code=NO-SUCH-ORG', $cookieDir . '/guest.txt');
    t_assert($org404['code'] === 404, 'Unknown organization returns 404');

    // Submit anonymous inquiry via public org page
    $csrf = get_csrf($orgPub['body']);
    $inqRes = http_req($base . '/public/organization.php?code=ORG-2026-DEMO01', $cookieDir . '/guest.txt', [
        '_csrf_token'        => $csrf,
        'action'       => 'inquiry',
        'is_anonymous' => '1',
        'sender_name'  => 'ShouldBeHidden',
        'sender_email' => 'secret@hidden.test',
        'subject'      => 'Camp Timing Question',
        'message'      => 'Hello, can students join the free mental wellness camp anonymously?',
    ]);
    t_assert($inqRes['code'] === 302, 'Anonymous inquiry POST redirects cleanly');
    $inqRow = db()->query("SELECT * FROM org_inquiries WHERE subject = 'Camp Timing Question' LIMIT 1")->fetch();
    t_assert($inqRow && (int)$inqRow['is_anonymous'] === 1 && $inqRow['user_id'] === null && $inqRow['sender_email'] === null, 'Anonymous inquiry hides sender email & user_id in DB');

    // Honeypot bot check
    http_req($base . '/public/organization.php?code=ORG-2026-DEMO01', $cookieDir . '/guest.txt', [
        '_csrf_token'          => $csrf,
        'action'         => 'inquiry',
        'website_url_hp' => 'http://spam-bot.invalid',
        'subject'        => 'SPAM_BOT_INQUIRY',
        'message'        => 'Spam message that must never be stored in the database.',
    ]);
    $spamCnt = (int)db()->query("SELECT COUNT(*) FROM org_inquiries WHERE subject = 'SPAM_BOT_INQUIRY'")->fetchColumn();
    t_assert($spamCnt === 0, 'Honeypot silently drops bot inquiry');

    echo "\n=== 4. Integration Tests: Org Admin Portal, Anonymity & Cross-Tenant IDOR ===\n";
    // Login as orgadmin@hospital.com
    $oaCk = $cookieDir . '/orgadmin.txt';
    $loginGet = http_req($base . '/public/login.php', $oaCk);
    $oaLogin = http_req($base . '/public/login.php', $oaCk, [
        '_csrf_token'    => get_csrf($loginGet['body']),
        'email'    => 'orgadmin@hospital.com',
        'password' => 'OrgAdmin@123',
    ]);
    t_assert($oaLogin['code'] === 302 && str_contains($oaLogin['location'], 'org-dashboard.php'), 'Org Admin login redirects to org-dashboard.php');

    foreach (['org-dashboard.php', 'org-doctors.php', 'org-appointments.php', 'org-inquiries.php', 'org-announcements.php', 'org-profile.php', 'org-activity.php'] as $pg) {
        $r = http_req($base . '/org/' . $pg, $oaCk);
        t_assert($r['code'] === 200 && no_php_err($r['body']), "GET /org/{$pg} returns 200 with zero PHP errors");
    }

    // Strict anonymity on org/org-appointments.php
    $apPage = http_req($base . '/org/org-appointments.php', $oaCk);
    t_assert(str_contains($apPage['body'], 'APT-2026-DEMO01') && str_contains($apPage['body'], 'Dr. Jagadish Oli'), 'Org appointments lists anonymized booking code & specialist');
    t_assert(!str_contains($apPage['body'], 'Nirdesh') && !str_contains($apPage['body'], 'nirdesh@careconnect.com') && !str_contains($apPage['body'], '9861001122'), 'ANONYMITY: Zero patient PII leaked in org appointments');

    // Org admin rejects javascript: XSS website URL
    $profPage = http_req($base . '/org/org-profile.php', $oaCk);
    http_req($base . '/org/org-profile.php', $oaCk, [
        '_csrf_token'   => get_csrf($profPage['body']),
        'action'  => 'update_profile',
        'website' => 'javascript:alert(1)',
        'tagline' => 'Hack attempt',
    ]);
    $orgDb = db()->query("SELECT website, tagline FROM organizations WHERE org_code = 'ORG-2026-DEMO01'")->fetch();
    t_assert(($orgDb['website'] ?? '') !== 'javascript:alert(1)', 'Org profile rejects javascript: XSS URL');

    // Org admin updates valid profile & sees inquiry
    $inqPage = http_req($base . '/org/org-inquiries.php', $oaCk);
    t_assert(str_contains($inqPage['body'], 'Camp Timing Question') && !str_contains($inqPage['body'], 'secret@hidden.test'), 'Org inquiries displays anonymous inquiry without leaking email');

    // Cross-tenant IDOR: create Org B + Org B inquiry and verify Org A CANNOT modify it
    db()->exec("INSERT INTO organizations (org_code, name, org_type, status) VALUES ('ORG-2026-OTHER', 'Other Clinic', 'clinic', 'active')");
    $orgBId = (int)db()->lastInsertId();
    db()->prepare("INSERT INTO org_inquiries (inquiry_code, organization_id, sender_name, subject, message, status) VALUES ('INQ-OTHER-1', ?, 'Bob', 'Private Org B', 'Private message for Org B only.', 'new')")->execute([$orgBId]);
    $orgBInqId = (int)db()->lastInsertId();
    http_req($base . '/org/org-inquiries.php', $oaCk, [
        '_csrf_token'       => get_csrf($inqPage['body']),
        'inquiry_id'  => (string)$orgBInqId,
        'status'      => 'resolved',
        'staff_reply' => 'CROSS_TENANT_HACK',
    ]);
    $orgBStatus = (string)db()->query("SELECT status FROM org_inquiries WHERE id = {$orgBInqId}")->fetchColumn();
    t_assert($orgBStatus === 'new', 'Cross-Tenant IDOR blocked: Org A cannot modify Org B inquiry');

    // Org admin creates announcement
    $annPage = http_req($base . '/org/org-announcements.php', $oaCk);
    $annPost = http_req($base . '/org/org-announcements.php', $oaCk, [
        '_csrf_token'      => get_csrf($annPage['body']),
        'action'     => 'create',
        'title'      => 'QA Test Workshop',
        'category'   => 'Workshop',
        'body'       => 'Confidential stress relief session for college students.',
        'event_date' => date('Y-m-d', strtotime('+5 days')),
    ]);
    t_assert($annPost['code'] === 302, 'Org admin publishes announcement');
    $orgPub2 = http_req($base . '/public/organization.php?code=ORG-2026-DEMO01', $cookieDir . '/guest.txt');
    t_assert(str_contains($orgPub2['body'], 'QA Test Workshop'), 'Published announcement appears live on public org page');

    // RBAC: regular user blocked from new org/ pages
    $uCk = $cookieDir . '/user.txt';
    $uLoginGet = http_req($base . '/public/login.php', $uCk);
    http_req($base . '/public/login.php', $uCk, [
        '_csrf_token'    => get_csrf($uLoginGet['body']),
        'email'    => 'nirdesh@careconnect.com',
        'password' => 'User@123',
    ]);
    $uDash = http_req($base . '/dashboard/userdash/user-dashboard.php', $uCk);
    t_assert($uDash['code'] === 200 && str_contains($uDash['body'], 'Mood Trend') && str_contains($uDash['body'], '<svg'), 'User dashboard renders SVG Mood Trend Chart');
    t_assert(str_contains($uDash['body'], 'Partner Centers'), 'User dashboard surfaces Partner Centers discovery link');
    $uBlocked = http_req($base . '/org/org-inquiries.php', $uCk);
    t_assert($uBlocked['code'] === 302, 'Regular user blocked from /org/org-inquiries.php (302)');

    echo "\n=== 5. End-to-End 2FA / TOTP Login Challenge & Single-Use Recovery ===\n";
    // Isolate 2FA rate-limit bucket from prior test runs
    $oaUidForRl = (int)db()->query("SELECT id FROM users WHERE email = 'orgadmin@hospital.com'")->fetchColumn();
    $tfaRlFile = CACHE_DIR . DIRECTORY_SEPARATOR . 'rate_limits' . DIRECTORY_SEPARATOR . hash('sha256', '2fa_verify|127.0.0.1|' . $oaUidForRl) . '.json';
    @unlink($tfaRlFile);

    // Enable 2FA directly on orgadmin account using encrypted secret + hashed recovery codes
    $liveSecret = cc_totp_generate_secret(20);
    $liveEnc = cc_totp_encrypt($liveSecret);
    $liveRec = cc_generate_recovery_codes(8);
    db()->prepare("UPDATE users SET totp_secret_enc = ?, totp_enabled = 1, totp_recovery_hashes = ?, totp_enabled_at = datetime('now') WHERE email = 'orgadmin@hospital.com'")
        ->execute([$liveEnc, json_encode($liveRec['hashes'])]);

    $tfaCk = $cookieDir . '/2fa.txt';
    $l1 = http_req($base . '/public/login.php', $tfaCk);
    $l2 = http_req($base . '/public/login.php', $tfaCk, [
        '_csrf_token'    => get_csrf($l1['body']),
        'email'    => 'orgadmin@hospital.com',
        'password' => 'OrgAdmin@123',
    ]);
    t_assert($l2['code'] === 302 && str_contains($l2['location'], 'verify-2fa.php'), '2FA-enabled login redirects to verify-2fa.php');

    // Must NOT grant dashboard access before 2FA passes!
    $premature = http_req($base . '/org/org-dashboard.php', $tfaCk);
    t_assert($premature['code'] === 302, 'Dashboard strictly BLOCKED before 2FA code verified');

    // Wrong code rejected
    $vGet = http_req($base . '/public/verify-2fa.php', $tfaCk);
    $vBad = http_req($base . '/public/verify-2fa.php', $tfaCk, [
        '_csrf_token' => get_csrf($vGet['body']),
        'mode'  => 'totp',
        'code'  => '000000',
    ]);
    t_assert($vBad['code'] === 302 && str_contains($vBad['location'], 'verify-2fa.php'), 'Wrong 6-digit TOTP code rejected');

    // Valid TOTP code accepted
    $vOk = http_req($base . '/public/verify-2fa.php', $tfaCk, [
        '_csrf_token' => get_csrf($vGet['body']),
        'mode'  => 'totp',
        'code'  => cc_totp_code($liveSecret),
    ]);
    t_assert($vOk['code'] === 302 && str_contains($vOk['location'], 'org-dashboard.php'), 'Valid 6-digit TOTP code grants access to org-dashboard.php');
    $after2fa = http_req($base . '/org/org-dashboard.php', $tfaCk);
    t_assert($after2fa['code'] === 200, 'Authenticated 2FA session accesses dashboard (200)');

    // Single-use recovery code works once, fails on reuse
    $rCk = $cookieDir . '/rec.txt';
    $rl1 = http_req($base . '/public/login.php', $rCk);
    http_req($base . '/public/login.php', $rCk, [
        '_csrf_token'    => get_csrf($rl1['body']),
        'email'    => 'orgadmin@hospital.com',
        'password' => 'OrgAdmin@123',
    ]);
    $rvGet = http_req($base . '/public/verify-2fa.php', $rCk);
    $rvOk = http_req($base . '/public/verify-2fa.php', $rCk, [
        '_csrf_token' => get_csrf($rvGet['body']),
        'mode'  => 'recovery',
        'code'  => $liveRec['plain'][0],
    ]);
    t_assert($rvOk['code'] === 302 && str_contains($rvOk['location'], 'org-dashboard.php'), 'Single-use recovery code completes login');
    $oaUid = (int)db()->query("SELECT id FROM users WHERE email = 'orgadmin@hospital.com'")->fetchColumn();
    t_assert(!cc_consume_recovery_code($oaUid, $liveRec['plain'][0]), 'Reused recovery code strictly rejected');
    @unlink($tfaRlFile);

    // Rate limit test on inquiry endpoint (use Org B so test is 100% isolated from prior runs)
    $orgBIdForRl = (int)db()->query("SELECT id FROM organizations WHERE org_code = 'ORG-2026-DEMO01'")->fetchColumn();
    $rlFile = CACHE_DIR . DIRECTORY_SEPARATOR . 'rate_limits' . DIRECTORY_SEPARATOR . hash('sha256', 'org_inquiry|127.0.0.1|' . $orgBIdForRl) . '.json';
    @unlink($rlFile);
    $rlHit429 = false;
    for ($i = 0; $i < 6; $i++) {
        $rr = http_req($base . '/public/organization.php?code=ORG-2026-DEMO01', $cookieDir . '/guest.txt', [
            '_csrf_token'   => $csrf,
            'action'  => 'inquiry',
            'is_anonymous' => '1',
            'subject' => 'RL Check ' . $i,
            'message' => 'Testing inquiry rate limit threshold safely.',
        ]);
        if ($rr['code'] === 429) {
            $rlHit429 = true;
            break;
        }
    }
    @unlink($rlFile);
    t_assert($rlHit429, 'Public org inquiry rate limiter returns HTTP 429 on burst');

    // Static secret scan on new includes/totp.php
    $totpSrc = (string)file_get_contents(__DIR__ . '/../includes/totp.php');
    t_assert(!preg_match('/(sk_live|pk_live|\$key\s*=\s*[\'"][A-Za-z0-9]{12,}|\$secret\s*=\s*[\'"][A-Za-z0-9]{12,})/i', $totpSrc), 'includes/totp.php contains zero hardcoded secrets');

    echo "\n=== 6. v6.1: Password Eye Toggle, Doctor Ratings & Silent Clinical Flags ===\n";
    $uiJs = (string)file_get_contents(__DIR__ . '/../assets/js/careconnect-ui.js');
    $appCss = (string)file_get_contents(__DIR__ . '/../assets/css/careconnect-app.css');
    t_assert(str_contains($uiJs, 'initPasswordToggles') && str_contains($uiJs, 'bi-eye-slash') && str_contains($appCss, '.cc-pw-toggle'), 'Global password show/hide eye toggle present in JS & CSS');

    // Mark demo appointment completed so patient can rate doctor & doctor can add private flag
    db()->exec("UPDATE appointments SET status = 'completed' WHERE booking_code = 'APT-2026-DEMO01'");
    $demoApptId = (int)db()->query("SELECT id FROM appointments WHERE booking_code = 'APT-2026-DEMO01'")->fetchColumn();
    $doc1Id = (int)db()->query("SELECT id FROM users WHERE email = 'dr.jagadish@careconnect.com'")->fetchColumn();

    // User rates doctor 5 stars
    $uApptPage = http_req($base . '/dashboard/userdash/appointments.php', $uCk);
    $rateRes = http_req($base . '/dashboard/userdash/appointments.php', $uCk, [
        '_csrf_token'    => get_csrf($uApptPage['body']),
        'action'         => 'rate_doctor',
        'appointment_id' => (string)$demoApptId,
        'rating'         => '5',
        'comment'        => 'Very calm and helpful guidance.',
    ]);
    t_assert($rateRes['code'] === 302, 'User submits 5-star post-consultation rating');
    $newDocRating = (float)db()->query("SELECT rating FROM users WHERE id = {$doc1Id}")->fetchColumn();
    t_assert($newDocRating === 5.0, 'Doctor users.rating recalculated accurately to 5.00');
    $orgPubRated = http_req($base . '/public/organization.php?code=ORG-2026-DEMO01', $cookieDir . '/guest.txt');
    t_assert(str_contains($orgPubRated['body'], '5.0') && str_contains($orgPubRated['body'], '(1)'), 'Public org profile shows real doctor star rating');

    // IDOR: Anita CANNOT rate Nirdesh's completed session
    $aCk = $cookieDir . '/anita.txt';
    $al1 = http_req($base . '/public/login.php', $aCk);
    http_req($base . '/public/login.php', $aCk, ['_csrf_token' => get_csrf($al1['body']), 'email' => 'anita@careconnect.com', 'password' => 'User@123']);
    $aAppt = http_req($base . '/dashboard/userdash/appointments.php', $aCk);
    http_req($base . '/dashboard/userdash/appointments.php', $aCk, [
        '_csrf_token'    => get_csrf($aAppt['body']),
        'action'         => 'rate_doctor',
        'appointment_id' => (string)$demoApptId,
        'rating'         => '1',
    ]);
    $stillFive = (float)db()->query("SELECT rating FROM users WHERE id = {$doc1Id}")->fetchColumn();
    t_assert($stillFive === 5.0, 'IDOR blocked: unrelated user cannot rate another member session');

    // Doctor logs in & raises SILENT private care flag on appointment + flags a post
    $dCk = $cookieDir . '/doc1.txt';
    $dl1 = http_req($base . '/public/login.php', $dCk);
    http_req($base . '/public/login.php', $dCk, ['_csrf_token' => get_csrf($dl1['body']), 'email' => 'dr.jagadish@careconnect.com', 'password' => 'Psych@123']);
    $dChat = http_req($base . '/psychologist/session-chat.php?id=' . $demoApptId, $dCk);
    $cfRes = http_req($base . '/psychologist/session-chat.php?id=' . $demoApptId, $dCk, [
        '_csrf_token' => get_csrf($dChat['body']),
        'action'      => 'clinical_flag',
        'flag_level'  => 'high',
        'flag_label'  => 'Needs Follow-Up',
        'note'        => 'SECRET_STAFF_NOTE_999',
    ]);
    t_assert($cfRes['code'] === 302, 'Doctor adds silent private care flag in session-chat.php');

    // Mark one of Nirdesh's posts as flagged internally
    db()->exec("UPDATE posts SET status = 'flagged' WHERE anon_post_code = 'CC-2026-A10003'");

    // CRITICAL PRIVACY CHECK: User NEVER sees ANY flag word or private staff note anywhere!
    $uPosts = http_req($base . '/dashboard/userdash/my-posts.php', $uCk);
    $uDashCheck = http_req($base . '/dashboard/userdash/user-dashboard.php', $uCk);
    $uChatCheck = http_req($base . '/dashboard/userdash/session-chat.php?id=' . $demoApptId, $uCk);
    $uGdpr = http_req($base . '/dashboard/userdash/settings.php?export=json', $uCk);
    $leakFound = str_contains($uPosts['body'], 'Flagged') || str_contains($uPosts['body'], 'cc-badge-flagged')
        || str_contains($uDashCheck['body'], 'Flagged') || str_contains($uDashCheck['body'], 'cc-badge-flagged')
        || str_contains($uChatCheck['body'], 'SECRET_STAFF_NOTE_999') || str_contains($uChatCheck['body'], 'Private Care Flag')
        || str_contains($uGdpr['body'], 'SECRET_STAFF_NOTE_999') || str_contains($uGdpr['body'], 'Needs Follow-Up');
    t_assert(!$leakFound, 'PRIVACY: Flagged badge & private care flags strictly INVISIBLE to user across all pages & JSON export');
    t_assert(str_contains($uPosts['body'], 'Pending'), 'Flagged post displays gently as Pending to user');

    // Doctor sees private care flag inside patient-history.php (zero PII!)
    $dHist = http_req($base . '/public/patient-history.php?appt_id=' . $demoApptId, $dCk);
    t_assert($dHist['code'] === 200 && str_contains($dHist['body'], 'SECRET_STAFF_NOTE_999') && !str_contains($dHist['body'], 'nirdesh@careconnect.com'), 'Doctor sees private care flag anonymously in patient-history.php');

    // Org Admin sees org-linked private care alert (zero PII!)
    $oaApptCheck = http_req($base . '/org/org-appointments.php', $oaCk);
    t_assert(str_contains($oaApptCheck['body'], 'SECRET_STAFF_NOTE_999') && str_contains($oaApptCheck['body'], 'Needs Follow-Up') && !str_contains($oaApptCheck['body'], 'Nirdesh') && !str_contains($oaApptCheck['body'], 'nirdesh@careconnect.com'), 'Org Admin sees anonymized private care alert for own organization');

    // Super Admin sees flag in admin-watchlist.php and can resolve it
    $saCk = $cookieDir . '/sa.txt';
    $sal1 = http_req($base . '/public/login.php', $saCk);
    http_req($base . '/public/login.php', $saCk, ['_csrf_token' => get_csrf($sal1['body']), 'email' => 'admin@careconnect.com', 'password' => 'Admin@123']);
    $saWl = http_req($base . '/admin/admin-watchlist.php', $saCk);
    t_assert($saWl['code'] === 200 && str_contains($saWl['body'], 'SECRET_STAFF_NOTE_999') && no_php_err($saWl['body']), 'Super Admin sees doctor-raised private care flag in Watchlist');
    $flagId = (int)db()->query("SELECT id FROM clinical_flags WHERE note = 'SECRET_STAFF_NOTE_999' LIMIT 1")->fetchColumn();
    $resFlag = http_req($base . '/admin/admin-watchlist.php', $saCk, [
        '_csrf_token' => get_csrf($saWl['body']),
        'action'      => 'resolve_clinical_flag',
        'flag_id'     => (string)$flagId,
    ]);
    $flagStatus = (string)db()->query("SELECT status FROM clinical_flags WHERE id = {$flagId}")->fetchColumn();
    t_assert($resFlag['code'] === 302 && $flagStatus === 'resolved', 'Super Admin resolves private clinical flag cleanly');

    echo "\n=== 7. v6.3: Approval Gate, Registration/Approval Emails, Org Signup & Mobile Chat ===\n";
    @unlink(LOG_DIR . DIRECTORY_SEPARATOR . 'mail.log');

    // Register a new @gmail.com user WITHOUT optional ID doc -> still notifies Admin, sends email & enforces waiting screen
    $newU = register_account([
        'first_name'       => 'Sita',
        'last_name'        => 'Karki',
        'email'            => 'sita.pending@gmail.com',
        'password'         => 'SitaPass99',
        'confirm_password' => 'SitaPass99',
        'role'             => 'user',
    ]);
    t_assert($newU['ok'] === true, 'New user registers with chosen @gmail.com & password');
    $sitaAdminNotif = (int)db()->query("SELECT COUNT(*) FROM notifications WHERE title LIKE '%Member Pending Approval%' AND message LIKE '%sita.pending@gmail.com%'")->fetchColumn();
    t_assert($sitaAdminNotif >= 1, 'Super Admin notified immediately of new user awaiting approval');

    // Login as new unverified user -> lands on pending-verification.php
    $sitaCk = $cookieDir . '/sita.txt';
    $sl1 = http_req($base . '/public/login.php', $sitaCk);
    $sl2 = http_req($base . '/public/login.php', $sitaCk, ['_csrf_token' => get_csrf($sl1['body']), 'email' => 'sita.pending@gmail.com', 'password' => 'SitaPass99']);
    t_assert($sl2['code'] === 302 && str_contains($sl2['location'], 'pending-verification.php'), 'Unapproved user login redirects to Waiting for Verification');
    $sWaitPage = http_req($base . '/public/pending-verification.php', $sitaCk);
    t_assert($sWaitPage['code'] === 200 && str_contains($sWaitPage['body'], 'Waiting for Admin Approval'), 'pending-verification.php displays clear waiting message');

    // Verify admin-users.php surfaces pending account prominently first
    $saUsers = http_req($base . '/admin/admin-users.php', $saCk);
    t_assert(str_contains($saUsers['body'], 'sita.pending@gmail.com') && str_contains($saUsers['body'], 'Pending Approval'), 'Admin Users page lists newly registered pending user immediately');

    // Super Admin approves user -> sends approval email -> user now enters dashboard!
    http_req($base . '/admin/admin-users.php', $saCk, [
        '_csrf_token' => get_csrf($saUsers['body']),
        'action'      => 'verify',
        'user_id'     => (string)$newU['user_id'],
    ]);
    $sDashOk = http_req($base . '/dashboard/userdash/user-dashboard.php', $sitaCk);
    t_assert($sDashOk['code'] === 200 && str_contains($sDashOk['body'], 'Hello, Sita'), 'Approved user immediately unlocks user-dashboard.php');

    // Partner Organization self-registration -> Waiting -> Super Admin Approve & Activate
    $newOrg = register_account([
        'first_name'       => 'Ramesh',
        'last_name'        => 'Ghimire',
        'email'            => 'ramesh.org@gmail.com',
        'password'         => 'OrgPass99',
        'confirm_password' => 'OrgPass99',
        'role'             => 'organization',
        'org_name'         => 'Butwal Mental Wellness Clinic',
        'org_type'         => 'clinic',
        'org_location'     => 'Butwal, Nepal',
    ]);
    t_assert($newOrg['ok'] === true && !empty($newOrg['organization_id']), 'Partner Organization registers cleanly in pending status');
    $roCk = $cookieDir . '/rorg.txt';
    $ro1 = http_req($base . '/public/login.php', $roCk);
    $ro2 = http_req($base . '/public/login.php', $roCk, ['_csrf_token' => get_csrf($ro1['body']), 'email' => 'ramesh.org@gmail.com', 'password' => 'OrgPass99']);
    t_assert($ro2['code'] === 302 && str_contains($ro2['location'], 'pending-verification.php'), 'Pending Organization Admin sees Waiting for Verification');

    $saOrgs = http_req($base . '/admin/admin-organizations.php', $saCk);
    t_assert(str_contains($saOrgs['body'], 'Butwal Mental Wellness Clinic') && str_contains($saOrgs['body'], 'Approve'), 'Super Admin Organizations tower displays Approve button for pending org');
    http_req($base . '/admin/admin-organizations.php', $saCk, [
        '_csrf_token' => get_csrf($saOrgs['body']),
        'action'      => 'approve_org',
        'org_id'      => (string)$newOrg['organization_id'],
    ]);
    $roDashOk = http_req($base . '/org/org-dashboard.php', $roCk);
    t_assert($roDashOk['code'] === 200 && str_contains($roDashOk['body'], 'Butwal Mental Wellness Clinic'), 'Approved Org Admin immediately unlocks org-dashboard.php');

    // Verify registration + approval emails logged for User AND Organization
    $mailLog = (string)@file_get_contents(LOG_DIR . DIRECTORY_SEPARATOR . 'mail.log');
    t_assert(str_contains($mailLog, 'TO=sita.pending@gmail.com') && str_contains($mailLog, 'Is Verified!'), 'User registration & approval emails sent cleanly');
    t_assert(str_contains($mailLog, 'TO=ramesh.org@gmail.com') && str_contains($mailLog, 'Partner Organization'), 'Organization registration & approval emails sent cleanly');

    // Mobile Chat Page CSS/markup verification
    t_assert(str_contains($uChatCheck['body'], 'cc-chat-page') && str_contains($uChatCheck['body'], 'cc-chat-composer'), 'User session-chat.php uses responsive cc-chat-page layout');
    $uiV2Css = (string)file_get_contents(__DIR__ . '/../assets/css/careconnect-ui-v2.css');
    t_assert(str_contains($uiV2Css, 'body.has-sidebar.cc-chat-page') && str_contains($uiV2Css, '100dvh'), 'Mobile chat full-screen responsive CSS present in careconnect-ui-v2.css');

    echo "\n=== 8. v6.4: Strict @gmail.com Policy, Google OAuth Creation & Quick-Approve ===\n";
    // Reject non-Gmail email on signup & Google profile check
    $badReg = register_account([
        'first_name' => 'Bad', 'last_name' => 'Domain', 'email' => 'bad.domain@outlook.com',
        'password' => 'StrongPass99', 'confirm_password' => 'StrongPass99', 'role' => 'user',
    ]);
    t_assert($badReg['ok'] === false && str_contains($badReg['error'], '@gmail.com'), 'Registration rejects @outlook.com (strict @gmail.com only)');

    $badGoogle = cc_google_process_profile([
        'sub' => 'goog-sub-non-gmail', 'email' => 'staff@company.org', 'email_verified' => true,
        'given_name' => 'Staff', 'family_name' => 'User',
    ], 'register', 'user');
    t_assert($badGoogle['ok'] === false && str_contains($badGoogle['error'], '@gmail.com'), 'Google OAuth strictly rejects non-@gmail.com accounts');

    $unverifiedGoogle = cc_google_process_profile([
        'sub' => 'goog-sub-unverified', 'email' => 'unverified.user@gmail.com', 'email_verified' => false,
        'given_name' => 'Unv', 'family_name' => 'User',
    ], 'register', 'user');
    t_assert($unverifiedGoogle['ok'] === false, 'Google OAuth rejects unverified email claim');

    // Create new User via Google OAuth -> pending approval + Super Admin notified + email sent
    $gUser = cc_google_process_profile([
        'sub' => 'goog-sub-member-101', 'email' => 'aarav.google@gmail.com', 'email_verified' => true,
        'given_name' => 'Aarav', 'family_name' => 'Adhikari',
    ], 'register', 'user');
    t_assert($gUser['ok'] === true && !empty($gUser['is_new']) && $gUser['redirect'] === 'public/pending-verification.php', 'Create Account with Google registers new User into pending-verification.php');
    $gNotif = (int)db()->query("SELECT COUNT(*) FROM notifications WHERE message LIKE '%aarav.google@gmail.com%' AND message LIKE '%Google%'")->fetchColumn();
    t_assert($gNotif >= 1, 'Super Admin immediately notified of new Google user awaiting approval');

    // Create Psychologist via Google OAuth -> prompts role details if incomplete, creates once completed
    $gPsychPrompt = cc_google_process_profile([
        'sub' => 'goog-sub-psych-202', 'email' => 'dr.bikash@gmail.com', 'email_verified' => true,
        'given_name' => 'Dr. Bikash', 'family_name' => 'Thapa',
    ], 'register', 'psychologist');
    t_assert($gPsychPrompt['ok'] === true && !empty($gPsychPrompt['needs_completion']), 'Google Psychologist signup prompts for NMC License & Specialization');

    $gPsychDone = cc_google_process_profile([
        'sub' => 'goog-sub-psych-202', 'email' => 'dr.bikash@gmail.com', 'email_verified' => true,
        'given_name' => 'Dr. Bikash', 'family_name' => 'Thapa',
    ], 'register', 'psychologist', ['license_number' => 'NMC-GOOG-777', 'specialization' => 'Youth Counseling']);
    t_assert($gPsychDone['ok'] === true && !empty($gPsychDone['is_new']) && $gPsychDone['redirect'] === 'public/pending-verification.php', 'Completed Google Psychologist created as pending approval');

    // Dashboard shows Google pending accounts + 1-click quick_approve unlocks Google login
    $saDash = http_req($base . '/admin/admin-dashboard.php', $saCk);
    t_assert(str_contains($saDash['body'], 'aarav.google@gmail.com') && str_contains($saDash['body'], 'Approve'), 'Admin Dashboard Pending Queue displays Google signup with 1-click Approve');
    http_req($base . '/admin/admin-dashboard.php', $saCk, [
        '_csrf_token' => get_csrf($saDash['body']),
        'action'      => 'quick_approve',
        'target_id'   => (string)$gUser['user']['id'],
    ]);
    $gRelogin = cc_google_process_profile([
        'sub' => 'goog-sub-member-101', 'email' => 'aarav.google@gmail.com', 'email_verified' => true,
        'given_name' => 'Aarav', 'family_name' => 'Adhikari',
    ], 'login', 'user');
    t_assert($gRelogin['ok'] === true && empty($gRelogin['is_new']) && $gRelogin['redirect'] === 'dashboard/userdash/user-dashboard.php', 'Approved Google User signs in straight to user-dashboard.php');

    $mailLog2 = (string)@file_get_contents(LOG_DIR . DIRECTORY_SEPARATOR . 'mail.log');
    t_assert(str_contains($mailLog2, 'TO=aarav.google@gmail.com') && str_contains($mailLog2, 'Is Verified!'), 'Google user received registration and approval verification emails');

    // HTTP checks for Google OAuth routes + Login/Register buttons
    $googGuestCk = $cookieDir . '/goog_guest.txt';
    $loginHtml = http_req($base . '/public/login.php', $googGuestCk)['body'];
    $regHtml = http_req($base . '/public/register.php', $googGuestCk)['body'];
    t_assert(str_contains($loginHtml, 'Continue with Google') && str_contains($regHtml, 'Create Account with Google') && str_contains($regHtml, '@gmail.com only'), 'Login & Register pages render Google Sign-In buttons and @gmail.com policy');
    $gAuthRedirect = http_req($base . '/public/google-auth.php?mode=login', $googGuestCk);
    t_assert($gAuthRedirect['code'] === 302, 'google-auth.php handles unconfigured/configured redirect safely without 500');
    $gCbBadState = http_req($base . '/public/google-callback.php?code=abc&state=invalid', $googGuestCk);
    t_assert($gCbBadState['code'] === 302 && str_contains($gCbBadState['location'], 'login.php'), 'google-callback.php blocks forged OAuth state CSRF');
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    @unlink($testDb);
    foreach (glob($cookieDir . '/*') ?: [] as $f) @unlink($f);
    @rmdir($cookieDir);
    foreach (glob($sessDir . '/*') ?: [] as $f) @unlink($f);
    @rmdir($sessDir);
}

echo "\nV6 TEST SUMMARY: PASSED={$passed} | FAILED={$failed}\n";
exit($failed > 0 ? 1 : 0);
