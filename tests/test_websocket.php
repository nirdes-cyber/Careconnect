<?php
declare(strict_types=1);

/**
 * CareConnect WebSocket E2E, Security & Anonymity Test (CLI-only)
 * Spins up an isolated SQLite DB + websocket/server.php on 127.0.0.1:18095
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$root = dirname(__DIR__);
$tmpDb = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cc_ws_test_' . bin2hex(random_bytes(4)) . '.sqlite';
$wsPort = 18095;
$wsSecret = bin2hex(random_bytes(32));

putenv('CARECONNECT_DB_DRIVER=sqlite');
putenv('CARECONNECT_SQLITE_PATH=' . $tmpDb);
putenv('CARECONNECT_APP_ENV=development');
putenv('WS_ENABLED=true');
putenv('WS_SHARED_SECRET=' . $wsSecret);
putenv('WS_HOST=127.0.0.1');
putenv('WS_PORT=' . $wsPort);

// Seed isolated SQLite database
$seedCmd = [PHP_BINARY, $root . '/database/seed.php'];
$procSeed = proc_open($seedCmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $sp);
stream_get_contents($sp[1]);
stream_get_contents($sp[2]);
proc_close($procSeed);

require_once $root . '/includes/bootstrap.php';
$pdo = db();

// Find seeded verified user, other user, and verified psychologist
$user = $pdo->query("SELECT * FROM users WHERE email = 'nirdesh@careconnect.com' LIMIT 1")->fetch();
$otherUser = $pdo->query("SELECT * FROM users WHERE email = 'anita@careconnect.com' LIMIT 1")->fetch();
$psych = $pdo->query("SELECT * FROM users WHERE email = 'dr.jagadish@careconnect.com' LIMIT 1")->fetch();

// Ensure a confirmed anonymous appointment exists
$pdo->prepare("INSERT INTO appointments (booking_code, user_id, psychologist_id, appointment_date, appointment_time, session_type, is_anonymous, status) VALUES (?, ?, ?, ?, ?, 'Chat Counseling', 1, 'confirmed')")
    ->execute(['APT-WS-TEST01', (int)$user['id'], (int)$psych['id'], date('Y-m-d', strtotime('+2 days')), '10:30 AM']);
$apptId = (int)$pdo->lastInsertId();

$passed = 0;
$failed = 0;
function ws_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] $label\n";
    } else {
        $failed++;
        echo "  [FAIL] $label\n";
    }
}

function ws_client_connect(string $host, int $port, string $path, array $headers = []): array
{
    $sock = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, 3);
    if (!$sock) {
        return ['ok' => false, 'status' => 0, 'sock' => null];
    }
    stream_set_timeout($sock, 3);
    $key = base64_encode(random_bytes(16));
    $req = "GET {$path} HTTP/1.1\r\n"
         . "Host: {$host}:{$port}\r\n"
         . "Upgrade: websocket\r\n"
         . "Connection: Upgrade\r\n"
         . "Sec-WebSocket-Key: {$key}\r\n"
         . "Sec-WebSocket-Version: 13\r\n";
    foreach ($headers as $k => $v) {
        $req .= "{$k}: {$v}\r\n";
    }
    $req .= "\r\n";
    fwrite($sock, $req);
    $resp = '';
    while (!str_contains($resp, "\r\n\r\n")) {
        $line = fgets($sock, 1024);
        if ($line === false) break;
        $resp .= $line;
    }
    $status = 0;
    if (preg_match('#HTTP/1\.[01]\s+(\d{3})#', $resp, $m)) {
        $status = (int)$m[1];
    }
    return ['ok' => ($status === 101), 'status' => $status, 'sock' => $sock];
}

function ws_client_send($sock, array $data): void
{
    $payload = (string)json_encode($data, JSON_UNESCAPED_UNICODE);
    $len = strlen($payload);
    $mask = random_bytes(4);
    $frame = chr(0x81);
    if ($len <= 125) {
        $frame .= chr(0x80 | $len);
    } else {
        $frame .= chr(0x80 | 126) . pack('n', $len);
    }
    $frame .= $mask;
    for ($i = 0; $i < $len; $i++) {
        $frame .= $payload[$i] ^ $mask[$i % 4];
    }
    fwrite($sock, $frame);
}

function ws_client_read_json($sock, int $maxFrames = 5): array
{
    $msgs = [];
    for ($f = 0; $f < $maxFrames; $f++) {
        $head = @fread($sock, 2);
        if ($head === '' || $head === false || strlen($head) < 2) break;
        $len = ord($head[1]) & 0x7F;
        if ($len === 126) {
            $ext = fread($sock, 2);
            $len = unpack('n', $ext)[1];
        } elseif ($len === 127) {
            $ext = fread($sock, 8);
            $len = unpack('J', $ext)[1];
        }
        $payload = '';
        while (strlen($payload) < $len) {
            $chunk = fread($sock, $len - strlen($payload));
            if ($chunk === '' || $chunk === false) break;
            $payload .= $chunk;
        }
        $decoded = json_decode($payload, true);
        if (is_array($decoded)) {
            $msgs[] = $decoded;
        }
    }
    return $msgs;
}

// Launch WebSocket server
$wsLog = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cc_ws_srv.log';
$wsProc = proc_open(
    [PHP_BINARY, $root . '/websocket/server.php', '--host=127.0.0.1', '--port=' . $wsPort, '--max-seconds=15', '--allow-no-origin'],
    [0 => ['pipe', 'r'], 1 => ['file', $wsLog, 'w'], 2 => ['file', $wsLog, 'a']],
    $pipes
);
usleep(700000);

echo "=== WebSocket Security & Real-Time E2E Test ===\n";

try {
    // 1. Forged token rejected
    $forged = ws_client_connect('127.0.0.1', $wsPort, '/?token=fake.signature');
    ws_assert(!$forged['ok'] && $forged['status'] === 401, 'Forged WebSocket token rejected (401)');
    if ($forged['sock']) fclose($forged['sock']);

    // 2. Unauthorized cross-origin & wrong-port handshake rejected (CSWSH)
    $userToken = ws_issue_chat_token((int)$user['id'], 'user', $apptId, 'APT-WS-TEST01', true);
    $badOrigin = ws_client_connect('127.0.0.1', $wsPort, '/?token=' . urlencode($userToken), ['Origin' => 'https://evil-attacker.example']);
    ws_assert(!$badOrigin['ok'] && $badOrigin['status'] === 403, 'Cross-site WebSocket origin rejected (403)');
    if ($badOrigin['sock']) fclose($badOrigin['sock']);

    $badPort = ws_client_connect('127.0.0.1', $wsPort, '/', ['Origin' => 'http://localhost:9999']);
    ws_assert(!$badPort['ok'] && $badPort['status'] === 403, 'Cross-port localhost origin rejected (403)');
    if ($badPort['sock']) fclose($badPort['sock']);

    // 3. IDOR token (other user trying to access someone else's session)
    $idorToken = ws_issue_chat_token((int)$otherUser['id'], 'user', $apptId, 'APT-WS-TEST01', true);
    $idorConn = ws_client_connect('127.0.0.1', $wsPort, '/?token=' . urlencode($idorToken));
    ws_assert(!$idorConn['ok'] && $idorConn['status'] === 403, 'IDOR WebSocket access blocked (403)');
    if ($idorConn['sock']) fclose($idorConn['sock']);

    // 4. Valid User + Doctor connections using FIRST-FRAME JSON auth (no token in URL!)
    $psychToken = ws_issue_chat_token((int)$psych['id'], 'psychologist', $apptId, 'APT-WS-TEST01', true);
    $uConn = ws_client_connect('127.0.0.1', $wsPort, '/', ['Origin' => 'http://localhost']);
    ws_assert($uConn['ok'], 'Valid User connected for first-frame WS auth (101)');
    ws_client_send($uConn['sock'], ['type' => 'auth', 'token' => $userToken]);

    $pConn = ws_client_connect('127.0.0.1', $wsPort, '/', ['Origin' => 'http://127.0.0.1']);
    ws_assert($pConn['ok'], 'Valid Doctor connected for first-frame WS auth (101)');
    ws_client_send($pConn['sock'], ['type' => 'auth', 'token' => $psychToken]);
    usleep(180000);

    // Drain initial auth/presence frames
    ws_client_read_json($uConn['sock'], 3);
    ws_client_read_json($pConn['sock'], 2);

    // 5. Real-time typing indicator
    ws_client_send($uConn['sock'], ['type' => 'typing']);
    usleep(120000);
    $pTyping = ws_client_read_json($pConn['sock'], 1);
    ws_assert(!empty($pTyping) && ($pTyping[0]['type'] ?? '') === 'typing' && ($pTyping[0]['active'] ?? false) === true, 'Real-time typing indicator delivered');

    // 6. Real-time anonymous chat message delivery (User -> Doctor)
    $secretMsg = 'Real-time WS hello from anonymous client!';
    ws_client_send($uConn['sock'], ['type' => 'chat', 'message' => $secretMsg]);
    usleep(200000);
    $pMsgs = ws_client_read_json($pConn['sock'], 1);
    $receivedJson = json_encode($pMsgs);
    ws_assert(!empty($pMsgs) && ($pMsgs[0]['message'] ?? '') === $secretMsg, 'Doctor received real-time WS message instantly');
    ws_assert(
        !str_contains((string)$receivedJson, 'sender_id')
        && !str_contains((string)$receivedJson, (string)$user['email'])
        && !str_contains((string)$receivedJson, (string)$user['first_name']),
        'ANONYMITY: Zero PII or sender_id leaked over WebSocket frame'
    );

    // 7. DB persistence check
    $savedCount = (int)$pdo->query("SELECT COUNT(*) FROM session_messages WHERE appointment_id = $apptId")->fetchColumn();
    ws_assert($savedCount === 1, 'WebSocket message persisted cleanly in DB');

    // 8. Token verification rejects tampered payload
    $parts = explode('.', (string)$userToken);
    $tampered = $parts[0] . 'a.' . $parts[1];
    ws_assert(ws_verify_chat_token($tampered) === null, 'Tampered HMAC token rejected');

    if ($uConn['sock']) fclose($uConn['sock']);
    if ($pConn['sock']) fclose($pConn['sock']);
} finally {
    if (is_resource($wsProc)) {
        proc_terminate($wsProc);
        proc_close($wsProc);
    }
    @unlink($tmpDb);
    @unlink($wsLog);
}

echo "\nWS TEST SUMMARY: PASSED=$passed | FAILED=$failed\n";
exit($failed > 0 ? 1 : 0);
