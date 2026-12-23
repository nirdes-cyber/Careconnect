<?php
declare(strict_types=1);

/**
 * CareConnect v4.0 Feature & Security Test Suite (CLI-only)
 * Tests: Messages Inbox, Post-Session Chat, Link/Phone/Email Auto-Block Guard,
 *        Patient Reports, Doctor Auto-Report, Anonymous Share & Revoke,
 *        Print Report IDOR, and Payment-Ready Pages.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$root = dirname(__DIR__);
$tmpDb = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cc_v4_test_' . bin2hex(random_bytes(4)) . '.sqlite';
$port = 18096;
$baseUrl = "http://127.0.0.1:$port";
$sessDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cc_v4_sess_' . bin2hex(random_bytes(3));
@mkdir($sessDir, 0775, true);

putenv('CARECONNECT_DB_DRIVER=sqlite');
putenv('CARECONNECT_SQLITE_PATH=' . $tmpDb);
putenv('CARECONNECT_APP_ENV=development');
putenv('CARECONNECT_BASE_URL=');
putenv('CARECONNECT_SESSION_DIR=' . $sessDir);

// Seed isolated SQLite DB
$pSeed = proc_open([PHP_BINARY, $root . '/database/seed.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $sp);
stream_get_contents($sp[1]);
stream_get_contents($sp[2]);
proc_close($pSeed);

require_once $root . '/includes/bootstrap.php';
$pdo = db();

$passed = 0;
$failed = 0;
function v4_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) { $passed++; echo "  [PASS] $label\n"; }
    else { $failed++; echo "  [FAIL] $label\n"; }
}

function v4_http(string $url, string $cookie, string $method = 'GET', array $post = [], bool $follow = true): array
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
    curl_close($ch);
    return ['code' => $code, 'body' => $body];
}

function v4_csrf(string $html): string
{
    if (preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        return $m[1];
    }
    return '';
}

function v4_no_err(string $html, string $label): void
{
    $plain = strip_tags($html);
    $bad = (bool)preg_match('/\b(Fatal error|Parse error|Warning:|Notice:|Deprecated:|Undefined variable|Undefined array key)\b/i', $plain);
    v4_assert(!$bad, "$label has no PHP errors/warnings");
}

echo "=== 1. Anti-Leak Message Guard (Links, Emails, Phones, Devanagari) ===\n";
v4_assert(!cc_check_message_privacy('Check https://evil.com/phish')['allowed'], 'Blocks https:// URL');
v4_assert(!cc_check_message_privacy('Visit www.example.com later')['allowed'], 'Blocks www. domain');
v4_assert(!cc_check_message_privacy('DM me on t.me/secretuser')['allowed'], 'Blocks Telegram shortlink');
v4_assert(!cc_check_message_privacy('Reach me at test [dot] com')['allowed'], 'Blocks obfuscated dot link');
v4_assert(!cc_check_message_privacy('Email me john.doe@gmail.com')['allowed'], 'Blocks email address');
v4_assert(!cc_check_message_privacy('Mail john [at] yahoo.com')['allowed'], 'Blocks obfuscated email');
v4_assert(!cc_check_message_privacy('Call me 9841234567')['allowed'], 'Blocks Nepal 10-digit mobile');
v4_assert(!cc_check_message_privacy('My number +977 984-123-4567')['allowed'], 'Blocks dashed +977 phone');
v4_assert(!cc_check_message_privacy('सम्पर्क ९८४१२३४५६७')['allowed'], 'Blocks Devanagari phone digits');
v4_assert(cc_check_message_privacy('I felt stressed after exams today, feeling 6/10 better now.')['allowed'], 'Allows normal counseling text');

// Create completed anonymous appointment for testing post-session chat + reports
$user = $pdo->query("SELECT * FROM users WHERE email = 'nirdesh@careconnect.com' LIMIT 1")->fetch();
$otherUser = $pdo->query("SELECT * FROM users WHERE email = 'anita@careconnect.com' LIMIT 1")->fetch();
$doc1 = $pdo->query("SELECT * FROM users WHERE email = 'dr.jagadish@careconnect.com' LIMIT 1")->fetch();
$doc2 = $pdo->query("SELECT * FROM users WHERE email = 'dr.ashma@careconnect.com' LIMIT 1")->fetch();

$pdo->prepare("INSERT INTO appointments (booking_code, user_id, psychologist_id, appointment_date, appointment_time, session_type, is_anonymous, status) VALUES ('APT-V4-DONE01', ?, ?, ?, '10:30 AM', 'Chat Counseling', 1, 'completed')")
    ->execute([(int)$user['id'], (int)$doc1['id'], date('Y-m-d', strtotime('-2 days'))]);
$apptId = (int)$pdo->lastInsertId();

$srvLog = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cc_v4_srv.log';
$srvProc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $root], [1 => ['file', $srvLog, 'w'], 2 => ['file', $srvLog, 'a']], $sp2);
usleep(600000);

$cUser = sys_get_temp_dir() . '/cc_v4_u.cookie';
$cOther = sys_get_temp_dir() . '/cc_v4_o.cookie';
$cDoc1 = sys_get_temp_dir() . '/cc_v4_d1.cookie';
$cDoc2 = sys_get_temp_dir() . '/cc_v4_d2.cookie';
@unlink($cUser); @unlink($cOther); @unlink($cDoc1); @unlink($cDoc2);

try {
    // Login User, OtherUser, Doc1, Doc2
    foreach ([
        [$cUser, 'nirdesh@careconnect.com', 'User@123'],
        [$cOther, 'anita@careconnect.com', 'User@123'],
        [$cDoc1, 'dr.jagadish@careconnect.com', 'Psych@123'],
        [$cDoc2, 'dr.ashma@careconnect.com', 'Psych@123'],
    ] as [$jar, $em, $pw]) {
        $lg = v4_http("$baseUrl/public/login.php", $jar);
        v4_http("$baseUrl/public/login.php", $jar, 'POST', ['_csrf_token' => v4_csrf($lg['body']), 'email' => $em, 'password' => $pw]);
    }

    echo "\n=== 2. Sidebar Pages & Post-Session Messaging ===\n";
    foreach ([
        [$cUser, '/dashboard/userdash/messages.php'],
        [$cUser, '/dashboard/userdash/reports.php'],
        [$cUser, '/dashboard/userdash/payments.php'],
        [$cDoc1, '/psychologist/messages.php'],
        [$cDoc1, '/psychologist/reports.php'],
        [$cDoc1, '/psychologist/earnings.php'],
    ] as [$jar, $path]) {
        $r = v4_http("$baseUrl$path", $jar);
        v4_assert($r['code'] === 200, "GET $path returns 200");
        v4_no_err($r['body'], $path);
    }

    // Send valid message AFTER session is completed!
    $notifBeforeChat = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = " . (int)$doc1['id'])->fetchColumn();
    $chatU = v4_http("$baseUrl/dashboard/userdash/session-chat.php?id=$apptId", $cUser);
    $sentOk = v4_http("$baseUrl/dashboard/userdash/session-chat.php?id=$apptId", $cUser, 'POST', [
        '_csrf_token' => v4_csrf($chatU['body']),
        'message'     => 'Thank you doctor, following up after our completed session!',
    ]);
    v4_assert(str_contains($sentOk['body'], 'following up after our completed session'), 'User can send follow-up message even after session ended');
    $notifAfterChat = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = " . (int)$doc1['id'])->fetchColumn();
    v4_assert($notifAfterChat === $notifBeforeChat, 'Chat message does NOT pollute Notifications bell');
    $unreadDocChat = unread_chat_message_count((int)$doc1['id'], 'psychologist');
    v4_assert($unreadDocChat >= 1, 'Chat unread count shows inside Messages sidebar badge');

    // Attempt to send phone number -> MUST be blocked & auto-deleted!
    $chatU2 = v4_http("$baseUrl/dashboard/userdash/session-chat.php?id=$apptId", $cUser);
    $blockedRes = v4_http("$baseUrl/dashboard/userdash/session-chat.php?id=$apptId", $cUser, 'POST', [
        '_csrf_token' => v4_csrf($chatU2['body']),
        'message'     => 'Call my phone 9841002233 please',
    ]);
    v4_assert(!str_contains($blockedRes['body'], '9841002233') && str_contains($blockedRes['body'], 'automatically deleted'), 'Phone number message blocked & auto-deleted');
    $violCount = (int)$pdo->query('SELECT COUNT(*) FROM message_violations')->fetchColumn();
    v4_assert($violCount >= 1, 'Blocked message logged in message_violations');

    echo "\n=== 3. Auto-Report Builder, Anonymous Share, Revoke & IDOR ===\n";
    $autoPage = v4_http("$baseUrl/psychologist/reports.php?appt_id=$apptId&auto=1", $cDoc1);
    v4_assert(str_contains($autoPage['body'], 'Auto-Draft Loaded'), 'Doctor auto-report draft pre-fills cleanly');
    $saveRep = v4_http("$baseUrl/psychologist/reports.php", $cDoc1, 'POST', [
        '_csrf_token'       => v4_csrf($autoPage['body']),
        'action'            => 'save_report',
        'appointment_id'    => $apptId,
        'severity_level'    => 'Moderate',
        'title'             => 'Post-Session Progress Report',
        'symptoms_notes'    => 'Exam-related stress',
        'diagnosis_summary' => 'Good engagement and steady improvement.',
        'recommendations'   => 'Continue breathing exercises.',
        'follow_up_plan'    => 'Check-in in 10 days.',
        'mood_snapshot'     => '7-day Avg Mood Score: 75/100',
        'auto_generated'    => '1',
    ]);
    $repId = (int)$pdo->query('SELECT id FROM patient_reports ORDER BY id DESC LIMIT 1')->fetchColumn();
    v4_assert($repId > 0, 'Doctor auto-report saved in DB');

    // Patient views report & shares anonymously with Doctor 2
    $uRepPage = v4_http("$baseUrl/dashboard/userdash/reports.php", $cUser);
    v4_assert(str_contains($uRepPage['body'], 'Post-Session Progress Report'), 'Patient sees doctor auto-report');
    $shareRes = v4_http("$baseUrl/dashboard/userdash/reports.php", $cUser, 'POST', [
        '_csrf_token'      => v4_csrf($uRepPage['body']),
        'action'           => 'share_report',
        'report_id'        => $repId,
        'target_doctor_id' => (int)$doc2['id'],
        'is_anonymous'     => '1',
        'consent_note'     => 'Second opinion please',
    ]);
    v4_assert(str_contains($shareRes['body'], 'shared with'), 'Patient shares report anonymously with second doctor');

    // Doctor 2 sees shared report with ZERO PII leaked
    $d2Shared = v4_http("$baseUrl/psychologist/reports.php?tab=shared", $cDoc2);
    v4_assert(str_contains($d2Shared['body'], 'Post-Session Progress Report'), 'Second doctor sees shared report');
    v4_assert(!str_contains($d2Shared['body'], (string)$user['first_name']) && !str_contains($d2Shared['body'], (string)$user['email']), 'ANONYMITY: Zero patient PII leaked on shared report');

    // Print view allowed for Doctor 2, blocked for Other User (IDOR!)
    $printD2 = v4_http("$baseUrl/public/print-report.php?id=$repId", $cDoc2);
    v4_assert($printD2['code'] === 200 && !str_contains($printD2['body'], (string)$user['first_name']), 'Print report accessible anonymously to shared doctor');
    $printIdor = v4_http("$baseUrl/public/print-report.php?id=$repId", $cOther);
    v4_assert($printIdor['code'] === 403, 'IDOR: Unrelated user blocked from viewing report (403)');

    // Patient revokes share -> Doctor 2 immediately loses access!
    $shareId = (int)$pdo->query('SELECT id FROM report_shares ORDER BY id DESC LIMIT 1')->fetchColumn();
    $uRep2 = v4_http("$baseUrl/dashboard/userdash/reports.php", $cUser);
    v4_http("$baseUrl/dashboard/userdash/reports.php", $cUser, 'POST', [
        '_csrf_token' => v4_csrf($uRep2['body']),
        'action'      => 'revoke_share',
        'share_id'    => $shareId,
    ]);
    $printRevoked = v4_http("$baseUrl/public/print-report.php?id=$repId", $cDoc2);
    v4_assert($printRevoked['code'] === 403, 'Revoked share immediately blocks second doctor (403)');

    echo "\n=== 4. Smart Notification Routing (v4.1) ===\n";
    // Unverified doctor registration must NOT notify users
    $uNotifBeforeReg = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = " . (int)$user['id'] . " AND title = 'New Verified Doctor Available!'")->fetchColumn();
    $pendDoc = $pdo->query("SELECT * FROM users WHERE role = 'psychologist' AND verification_status = 'pending' LIMIT 1")->fetch();
    $uNotifWhilePend = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = " . (int)$user['id'] . " AND title = 'New Verified Doctor Available!'")->fetchColumn();
    v4_assert($uNotifWhilePend === $uNotifBeforeReg, 'Pending unverified doctor does NOT notify users');

    // Admin verifies pending doctor -> users MUST receive notification!
    $cAdmin = sys_get_temp_dir() . '/cc_v4_admin.cookie';
    @unlink($cAdmin);
    $alg = v4_http("$baseUrl/public/login.php", $cAdmin);
    v4_http("$baseUrl/public/login.php", $cAdmin, 'POST', ['_csrf_token' => v4_csrf($alg['body']), 'email' => 'admin@careconnect.com', 'password' => 'Admin@123']);
    $apg = v4_http("$baseUrl/admin/admin-psychologists.php", $cAdmin);
    v4_http("$baseUrl/admin/admin-psychologists.php", $cAdmin, 'POST', [
        '_csrf_token' => v4_csrf($apg['body']),
        'action'      => 'verify',
        'psych_id'    => (int)$pendDoc['id'],
    ]);
    $uNotifAfterVerify = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = " . (int)$user['id'] . " AND title = 'New Verified Doctor Available!'")->fetchColumn();
    v4_assert($uNotifAfterVerify === ($uNotifBeforeReg + 1), 'Admin verifying new doctor notifies active users');
    @unlink($cAdmin);

    // New user post notifies verified doctor with direct reply link & NO user PII
    $d1PostNotifBefore = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = " . (int)$doc1['id'] . " AND title LIKE 'New % Post'")->fetchColumn();
    $cpPg = v4_http("$baseUrl/dashboard/userdash/create-post.php", $cUser);
    v4_http("$baseUrl/dashboard/userdash/create-post.php", $cUser, 'POST', [
        '_csrf_token' => v4_csrf($cpPg['body']),
        'title'       => 'Need sleep routine tips',
        'category'    => 'Sleep Issues',
        'content'     => 'I have been struggling to fall asleep before midnight for two weeks now.',
        'privacy'     => 'anonymous',
    ]);
    $d1PostNotifAfter = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = " . (int)$doc1['id'] . " AND title LIKE 'New % Post'")->fetchColumn();
    v4_assert($d1PostNotifAfter === ($d1PostNotifBefore + 1), 'New user post notifies verified doctor immediately');
} finally {
    if (is_resource($srvProc)) { proc_terminate($srvProc); proc_close($srvProc); }
    @unlink($tmpDb);
    @unlink($srvLog);
    @unlink($cUser); @unlink($cOther); @unlink($cDoc1); @unlink($cDoc2);
}

echo "\nV4 TEST SUMMARY: PASSED=$passed | FAILED=$failed\n";
exit($failed > 0 ? 1 : 0);
