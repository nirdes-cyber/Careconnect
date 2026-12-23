<?php
declare(strict_types=1);

/**
 * CareConnect Real-Time WebSocket Messaging Server (RFC 6455, Pure PHP)
 * ----------------------------------------------------------------------
 * Zero external dependencies — runs natively on XAMPP PHP 8.2+ CLI.
 * Strictly enforces:
 *   - CLI-only execution
 *   - Origin allowlist (anti-CSWSH)
 *   - HMAC-SHA256 short-lived token verification (.env WS_SHARED_SECRET)
 *   - Appointment ownership + confirmed status check in DB (IDOR-proof)
 *   - Strict client anonymity (NEVER broadcasts sender_id or PII)
 *   - Frame size limit (8 KB) & per-client rate limiting
 *
 * Start: php websocket/server.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI only.');
}

require_once __DIR__ . '/../includes/bootstrap.php';

if (!WS_ENABLED) {
    fwrite(STDERR, "WebSocket server is disabled via .env (WS_ENABLED=false).\n");
    exit(1);
}
if (strlen(WS_SHARED_SECRET) < 16) {
    fwrite(STDERR, "WS_SHARED_SECRET is missing or too weak in .env (min 16 chars).\n");
    exit(1);
}

$host = WS_HOST;
$port = WS_PORT;
$optPort = getopt('', ['host:', 'port:', 'max-seconds:', 'allow-no-origin']);
if (!empty($optPort['host'])) {
    $host = (string)$optPort['host'];
}
if (!empty($optPort['port'])) {
    $port = max(1024, min(65535, (int)$optPort['port']));
}
$maxSeconds = isset($optPort['max-seconds']) ? max(1, (int)$optPort['max-seconds']) : 0;
$allowNoOrigin = array_key_exists('allow-no-origin', $optPort);
$MAX_TOTAL_CLIENTS = 200;
$MAX_CLIENTS_PER_IP = 20;

if (!is_dir(LOG_DIR)) {
    @mkdir(LOG_DIR, 0775, true);
}
$wsLog = LOG_DIR . DIRECTORY_SEPARATOR . 'ws.log';

function ws_log(string $level, string $msg): void
{
    global $wsLog;
    $clean = preg_replace('/[\r\n]+/', ' ', $msg);
    $line = '[' . date('Y-m-d H:i:s') . '] [' . strtoupper($level) . '] ' . $clean . PHP_EOL;
    @file_put_contents($wsLog, $line, FILE_APPEND | LOCK_EX);
    fwrite(STDOUT, $line);
}

function ws_normalize_origin(string $url): ?string
{
    $p = parse_url($url);
    if (!$p || empty($p['scheme']) || empty($p['host'])) {
        return null;
    }
    $scheme = strtolower($p['scheme']);
    $host = strtolower($p['host']);
    $port = isset($p['port']) ? (int)$p['port'] : ($scheme === 'https' ? 443 : 80);
    $defaultPort = ($scheme === 'https' ? 443 : 80);
    return $port === $defaultPort ? "{$scheme}://{$host}" : "{$scheme}://{$host}:{$port}";
}

function ws_origin_allowed(?string $origin): bool
{
    global $allowNoOrigin;
    if ($origin === null || $origin === '') {
        return $allowNoOrigin || (APP_ENV !== 'production');
    }
    $norm = ws_normalize_origin($origin);
    if ($norm === null) {
        return false;
    }
    foreach (WS_ALLOWED_ORIGINS as $allowed) {
        $a = ws_normalize_origin(rtrim($allowed, '/'));
        if ($a !== null && $norm === $a) {
            return true;
        }
    }
    return false;
}

function ws_encode_frame(string $payload, int $opcode = 0x1): string
{
    $len = strlen($payload);
    $header = chr(0x80 | ($opcode & 0x0F));
    if ($len <= 125) {
        $header .= chr($len);
    } elseif ($len <= 65535) {
        $header .= chr(126) . pack('n', $len);
    } else {
        $header .= chr(127) . pack('J', $len);
    }
    return $header . $payload;
}

function ws_decode_frames(string &$buffer): array
{
    $frames = [];
    while (strlen($buffer) >= 2) {
        $b1 = ord($buffer[0]);
        $b2 = ord($buffer[1]);
        $fin = ($b1 & 0x80) !== 0;
        $rsv = $b1 & 0x70;
        $opcode = $b1 & 0x0F;
        $masked = ($b2 & 0x80) !== 0;
        $len = $b2 & 0x7F;
        $offset = 2;

        // RFC 6455 §5.1/5.4: reject unmasked client frames, reserved bits, or fragmented frames
        if (!$masked || !$fin || $rsv !== 0 || $opcode === 0x0) {
            $frames[] = ['opcode' => 0x8, 'payload' => pack('n', 1002)];
            $buffer = '';
            break;
        }

        if ($len === 126) {
            if (strlen($buffer) < 4) break;
            $len = unpack('n', substr($buffer, 2, 2))[1];
            $offset = 4;
        } elseif ($len === 127) {
            if (strlen($buffer) < 10) break;
            $len = unpack('J', substr($buffer, 2, 8))[1];
            $offset = 10;
        }

        // Reject oversized payloads (> 8 KB) to prevent memory abuse
        if ($len > 8192) {
            $frames[] = ['opcode' => 0x8, 'payload' => pack('n', 1009)];
            $buffer = '';
            break;
        }

        $maskLen = $masked ? 4 : 0;
        $total = $offset + $maskLen + $len;
        if (strlen($buffer) < $total) {
            break;
        }

        $mask = $masked ? substr($buffer, $offset, 4) : '';
        $payload = substr($buffer, $offset + $maskLen, $len);
        $buffer = substr($buffer, $total);

        if ($masked) {
            $unmasked = '';
            for ($i = 0; $i < $len; $i++) {
                $unmasked .= $payload[$i] ^ $mask[$i % 4];
            }
            $payload = $unmasked;
        }

        $frames[] = ['opcode' => $opcode, 'payload' => $payload];
    }
    return $frames;
}

function ws_db_verify_access(array $auth): ?array
{
    static $retries = 0;
    try {
        $pdo = db($retries > 0);
        // Verify appointment ownership + confirmed status AND live user status/verification
        $stmt = $pdo->prepare(
            'SELECT a.id, a.user_id, a.psychologist_id, a.booking_code, a.is_anonymous, a.status,
                    u.status AS actor_status, u.verification_status AS actor_verif
             FROM appointments a
             JOIN users u ON u.id = ?
             WHERE a.id = ? LIMIT 1'
        );
        $stmt->execute([$auth['uid'], $auth['appt_id']]);
        $appt = $stmt->fetch();
        $retries = 0;
    } catch (Throwable $e) {
        if ($retries < 1) {
            $retries++;
            ws_log('warn', 'DB error during verify; reconnecting: ' . $e->getMessage());
            return ws_db_verify_access($auth);
        }
        $retries = 0;
        return null;
    }

    if (!$appt || $appt['status'] !== 'confirmed') {
        return null;
    }
    if (($appt['actor_status'] ?? '') !== 'active') {
        return null;
    }
    if ($auth['role'] === 'user' && (int)$appt['user_id'] !== $auth['uid']) {
        return null;
    }
    if ($auth['role'] === 'psychologist') {
        if ((int)$appt['psychologist_id'] !== $auth['uid'] || ($appt['actor_verif'] ?? '') !== 'verified') {
            return null;
        }
    }
    return $appt;
}

function ws_send_json($socket, array $data): void
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json !== false) {
        @fwrite($socket, ws_encode_frame($json, 0x1));
    }
}

function ws_broadcast_room(array &$clients, int $apptId, array $data, ?int $exceptId = null): void
{
    foreach ($clients as $cid => $meta) {
        if (!$meta['handshake'] || !$meta['auth']) {
            continue;
        }
        if ((int)$meta['auth']['appt_id'] !== $apptId) {
            continue;
        }
        if ($exceptId !== null && $cid === $exceptId) {
            continue;
        }
        ws_send_json($meta['socket'], $data);
    }
}

function ws_room_presence(array &$clients, int $apptId): void
{
    $roles = [];
    foreach ($clients as $meta) {
        if ($meta['handshake'] && $meta['auth'] && (int)$meta['auth']['appt_id'] === $apptId) {
            $roles[$meta['auth']['role']] = true;
        }
    }
    foreach ($clients as $meta) {
        if ($meta['handshake'] && $meta['auth'] && (int)$meta['auth']['appt_id'] === $apptId) {
            $peerRole = $meta['auth']['role'] === 'user' ? 'psychologist' : 'user';
            ws_send_json($meta['socket'], [
                'type'        => 'presence',
                'peer_online' => !empty($roles[$peerRole]),
                'online'      => count($roles),
            ]);
        }
    }
}

function ws_disconnect(array &$clients, int $cid): void
{
    if (!isset($clients[$cid])) {
        return;
    }
    $apptId = $clients[$cid]['auth']['appt_id'] ?? null;
    @fclose($clients[$cid]['socket']);
    unset($clients[$cid]);
    if ($apptId !== null) {
        ws_room_presence($clients, (int)$apptId);
    }
}

$errno = 0;
$errstr = '';
$server = @stream_socket_server("tcp://{$host}:{$port}", $errno, $errstr);
if (!$server) {
    ws_log('error', "Failed to bind tcp://{$host}:{$port} — {$errstr} ({$errno})");
    exit(1);
}
stream_set_blocking($server, false);
ws_log('info', "CareConnect WebSocket Server listening on ws://{$host}:{$port}");

$clients = [];
$userMsgRate = [];
$userTypingRate = [];
$startedAt = time();
$nextId = 1;

while (true) {
    if ($maxSeconds > 0 && (time() - $startedAt) >= $maxSeconds) {
        ws_log('info', 'Reached --max-seconds limit; shutting down cleanly.');
        break;
    }

    $read = [$server];
    foreach ($clients as $meta) {
        $read[] = $meta['socket'];
    }
    $write = null;
    $except = null;

    $changed = @stream_select($read, $write, $except, 1, 0);
    if ($changed === false) {
        continue;
    }

    // Accept incoming socket connections (global & per-IP caps)
    if (in_array($server, $read, true)) {
        $conn = @stream_socket_accept($server, 0);
        if ($conn) {
            $peerName = (string)(@stream_socket_get_name($conn, true) ?: 'unknown');
            $peerIp = str_contains($peerName, ':') ? substr($peerName, 0, strrpos($peerName, ':')) : $peerName;
            $ipCount = 0;
            foreach ($clients as $cm) {
                if (($cm['ip'] ?? '') === $peerIp) $ipCount++;
            }
            if (count($clients) >= $MAX_TOTAL_CLIENTS || $ipCount >= $MAX_CLIENTS_PER_IP) {
                @fclose($conn);
            } else {
                stream_set_blocking($conn, false);
                $cid = $nextId++;
                $clients[$cid] = [
                    'id'        => $cid,
                    'ip'        => $peerIp,
                    'socket'    => $conn,
                    'handshake' => false,
                    'buffer'    => '',
                    'auth'      => null,
                    'appt'      => null,
                    'joined_at' => time(),
                ];
            }
        }
        $read = array_filter($read, fn($s) => $s !== $server);
    }

    foreach ($read as $sock) {
        $cid = null;
        foreach ($clients as $id => $meta) {
            if ($meta['socket'] === $sock) {
                $cid = $id;
                break;
            }
        }
        if ($cid === null) {
            continue;
        }

        $chunk = @fread($sock, 8192);
        if ($chunk === '' || $chunk === false) {
            ws_disconnect($clients, $cid);
            continue;
        }

        $clients[$cid]['buffer'] .= $chunk;

        // RFC 6455 Opening Handshake
        if (!$clients[$cid]['handshake']) {
            if (!str_contains($clients[$cid]['buffer'], "\r\n\r\n")) {
                if (strlen($clients[$cid]['buffer']) > 4096) {
                    ws_disconnect($clients, $cid);
                }
                continue;
            }
            $headerBlock = $clients[$cid]['buffer'];
            $clients[$cid]['buffer'] = '';
            $lines = explode("\r\n", $headerBlock);
            $requestLine = array_shift($lines) ?: '';
            if (!preg_match('#^GET\s+(\S+)\s+HTTP/1\.[01]$#i', $requestLine, $mReq)) {
                @fwrite($sock, "HTTP/1.1 400 Bad Request\r\nConnection: close\r\n\r\n");
                ws_disconnect($clients, $cid);
                continue;
            }
            $headers = [];
            foreach ($lines as $line) {
                $pos = strpos($line, ':');
                if ($pos !== false) {
                    $headers[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
                }
            }
            $wsKey = $headers['sec-websocket-key'] ?? '';
            $origin = $headers['origin'] ?? null;
            if ($wsKey === '' || !ws_origin_allowed($origin)) {
                ws_log('warn', "Rejected WS handshake (bad key or origin).");
                @fwrite($sock, "HTTP/1.1 403 Forbidden\r\nConnection: close\r\n\r\n");
                ws_disconnect($clients, $cid);
                continue;
            }

            // Parse optional ?token=... query param on handshake
            $queryStr = parse_url($mReq[1], PHP_URL_QUERY) ?: '';
            parse_str($queryStr, $qParams);
            $token = isset($qParams['token']) ? (string)$qParams['token'] : '';

            $auth = null;
            $appt = null;
            if ($token !== '') {
                $auth = ws_verify_chat_token($token);
                if (!$auth) {
                    ws_log('warn', 'Rejected WS connection (invalid or expired token).');
                    @fwrite($sock, "HTTP/1.1 401 Unauthorized\r\nConnection: close\r\n\r\n");
                    ws_disconnect($clients, $cid);
                    continue;
                }
                $appt = ws_db_verify_access($auth);
                if (!$appt) {
                    ws_log('warn', 'Rejected WS connection (appointment access denied or not confirmed).');
                    @fwrite($sock, "HTTP/1.1 403 Forbidden\r\nConnection: close\r\n\r\n");
                    ws_disconnect($clients, $cid);
                    continue;
                }
            }

            $accept = base64_encode(sha1($wsKey . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
            $resp = "HTTP/1.1 101 Switching Protocols\r\n"
                  . "Upgrade: websocket\r\n"
                  . "Connection: Upgrade\r\n"
                  . "Sec-WebSocket-Accept: {$accept}\r\n\r\n";
            @fwrite($sock, $resp);

            $clients[$cid]['handshake'] = true;
            $clients[$cid]['auth'] = $auth;
            $clients[$cid]['appt'] = $appt;

            if ($auth && $appt) {
                ws_send_json($sock, [
                    'type'    => 'authenticated',
                    'appt_id' => (int)$auth['appt_id'],
                    'role'    => $auth['role'],
                ]);
                ws_room_presence($clients, (int)$auth['appt_id']);
            }
            continue;
        }

        // Decode RFC 6455 Frames
        $frames = ws_decode_frames($clients[$cid]['buffer']);
        foreach ($frames as $frame) {
            $op = $frame['opcode'];
            if ($op === 0x8) {
                // Close frame
                @fwrite($sock, ws_encode_frame('', 0x8));
                ws_disconnect($clients, $cid);
                continue 2;
            }
            if ($op === 0x9) {
                // Ping -> Pong
                @fwrite($sock, ws_encode_frame($frame['payload'], 0xA));
                continue;
            }
            if ($op !== 0x1) {
                continue;
            }

            $msg = json_decode($frame['payload'], true);
            if (!is_array($msg)) {
                continue;
            }
            $type = (string)($msg['type'] ?? '');

            // Allow token authentication as first JSON frame (disallows re-auth room switching)
            if ($type === 'auth') {
                if ($clients[$cid]['auth'] !== null) {
                    ws_send_json($sock, ['type' => 'error', 'error' => 'Already authenticated.']);
                    continue;
                }
                $t = (string)($msg['token'] ?? '');
                $auth = ws_verify_chat_token($t);
                $appt = $auth ? ws_db_verify_access($auth) : null;
                if (!$auth || !$appt) {
                    ws_send_json($sock, ['type' => 'error', 'error' => 'Unauthorized session token.']);
                    @fwrite($sock, ws_encode_frame(pack('n', 1008), 0x8));
                    ws_disconnect($clients, $cid);
                    continue 2;
                }
                $clients[$cid]['auth'] = $auth;
                $clients[$cid]['appt'] = $appt;
                ws_send_json($sock, [
                    'type'    => 'authenticated',
                    'appt_id' => (int)$auth['appt_id'],
                    'role'    => $auth['role'],
                ]);
                ws_room_presence($clients, (int)$auth['appt_id']);
                continue;
            }

            if (!$clients[$cid]['auth'] || !$clients[$cid]['appt']) {
                ws_send_json($sock, ['type' => 'error', 'error' => 'Authentication required.']);
                continue;
            }

            $auth = $clients[$cid]['auth'];
            $appt = $clients[$cid]['appt'];
            $actorUid = (int)$auth['uid'];

            if ($type === 'ping') {
                ws_send_json($sock, ['type' => 'pong', 'ts' => time()]);
                continue;
            }

            if ($type === 'typing' || $type === 'stop_typing') {
                $nowT = time();
                $userTypingRate[$actorUid] = array_values(array_filter(
                    $userTypingRate[$actorUid] ?? [],
                    fn($ts) => $ts > ($nowT - 5)
                ));
                if ($type === 'typing' && count($userTypingRate[$actorUid]) >= 6) {
                    continue;
                }
                $userTypingRate[$actorUid][] = $nowT;
                ws_broadcast_room($clients, (int)$auth['appt_id'], [
                    'type'        => 'typing',
                    'sender_role' => $auth['role'],
                    'active'      => ($type === 'typing'),
                ], $cid);
                continue;
            }

            if ($type === 'chat') {
                // Re-check token expiry & per-user rate limit (20 msgs / 10 sec across all sockets)
                if ((int)$auth['exp'] < time()) {
                    ws_send_json($sock, ['type' => 'error', 'error' => 'Session token expired. Please reload chat.']);
                    ws_disconnect($clients, $cid);
                    continue 2;
                }
                $now = time();
                $userMsgRate[$actorUid] = array_values(array_filter(
                    $userMsgRate[$actorUid] ?? [],
                    fn($ts) => $ts > ($now - 10)
                ));
                if (count($userMsgRate[$actorUid]) >= 20) {
                    ws_send_json($sock, ['type' => 'error', 'error' => 'Rate limit exceeded. Slow down briefly.']);
                    continue;
                }
                $text = trim((string)($msg['message'] ?? ''));
                if ($text === '' || mb_strlen($text) > 2000) {
                    ws_send_json($sock, ['type' => 'error', 'error' => 'Message must be 1–2000 characters.']);
                    continue;
                }

                // Re-verify appointment & user status live before persisting
                $freshAppt = ws_db_verify_access($auth);
                if (!$freshAppt) {
                    ws_send_json($sock, ['type' => 'error', 'error' => 'This session is no longer active.']);
                    continue;
                }

                try {
                    $pdo = db();
                    $ins = $pdo->prepare(
                        'INSERT INTO session_messages (appointment_id, sender_role, sender_id, message) VALUES (?, ?, ?, ?)'
                    );
                    $ins->execute([(int)$auth['appt_id'], $auth['role'], $actorUid, $text]);
                    $newId = (int)$pdo->lastInsertId();
                    $userMsgRate[$actorUid][] = $now;

                    // Create in-app notification for recipient
                    $recipientId = $auth['role'] === 'user' ? (int)$freshAppt['psychologist_id'] : (int)$freshAppt['user_id'];
                    $notifLink = $auth['role'] === 'user'
                        ? 'psychologist/session-chat.php?id=' . (int)$auth['appt_id']
                        : 'dashboard/userdash/session-chat.php?id=' . (int)$auth['appt_id'];
                    $notifBody = $auth['role'] === 'user'
                        ? 'New private message received for session [' . $freshAppt['booking_code'] . '].'
                        : 'Your psychologist sent a private message in session [' . $freshAppt['booking_code'] . '].';
                    create_notification($recipientId, 'appointment', 'New Session Message', $notifBody, $notifLink);

                    // STRICT ANONYMITY: NEVER include sender_id, email, phone, or client name
                    ws_broadcast_room($clients, (int)$auth['appt_id'], [
                        'type'           => 'chat',
                        'id'             => $newId,
                        'appointment_id' => (int)$auth['appt_id'],
                        'sender_role'    => $auth['role'],
                        'message'        => $text,
                        'time_label'     => 'Just now',
                        'created_at'     => sql_now(),
                    ]);
                } catch (Throwable $e) {
                    ws_log('error', 'Failed to persist WS message: ' . $e->getMessage());
                    ws_send_json($sock, ['type' => 'error', 'error' => 'Could not save message.']);
                }
            }
        }
    }

    // Drop unauthenticated sockets after 5 seconds
    $now = time();
    foreach (array_keys($clients) as $cid) {
        if (!$clients[$cid]['auth'] && ($now - $clients[$cid]['joined_at']) > 5) {
            ws_disconnect($clients, $cid);
        }
    }
}

foreach (array_keys($clients) as $cid) {
    ws_disconnect($clients, $cid);
}
@fclose($server);
ws_log('info', 'WebSocket server stopped.');
