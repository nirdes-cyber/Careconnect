<?php
/**
 * Read-only JSON polling endpoint for verified Psychologist's private session chat.
 * STRICT ANONYMITY: Never selects or emits client name, email, phone, or sender_id.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

$user = current_user();
if (!$user || $user['role'] !== 'psychologist' || $user['verification_status'] !== 'verified') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

$apptId = (int)($_GET['id'] ?? 0);
$afterId = max(0, (int)($_GET['after'] ?? 0));
$pdo = db();

$chk = $pdo->prepare("SELECT id, status FROM appointments WHERE id = ? AND psychologist_id = ? AND status IN ('confirmed','completed') LIMIT 1");
$chk->execute([$apptId, (int)$user['id']]);
$appt = $chk->fetch();
if (!$appt) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Not found']);
    exit;
}

$pdo->prepare("UPDATE session_messages SET is_read = 1 WHERE appointment_id = ? AND sender_role = 'user' AND is_read = 0 AND id > ?")
    ->execute([$apptId, $afterId]);

$stmt = $pdo->prepare('SELECT id, sender_role, message, is_read, created_at FROM session_messages WHERE appointment_id = ? AND id > ? ORDER BY id ASC LIMIT 50');
$stmt->execute([$apptId, $afterId]);
$rows = $stmt->fetchAll();

$out = [];
foreach ($rows as $r) {
    $out[] = [
        'id'          => (int)$r['id'],
        'sender_role' => $r['sender_role'],
        'message'     => $r['message'],
        'is_read'     => (int)$r['is_read'],
        'time_label'  => time_ago($r['created_at']),
    ];
}

echo json_encode(['ok' => true, 'status' => $appt['status'], 'messages' => $out]);
