<?php
declare(strict_types=1);

function create_notification(int $userId, string $type, string $title, string $message, ?string $link = null): void
{
    $validTypes = ['reply', 'appointment', 'verification', 'system', 'report', 'mood'];
    if (!in_array($type, $validTypes, true)) {
        $type = 'system';
    }

    // Respect user notification preferences (verification & report alerts are always delivered)
    $prefCol = match ($type) {
        'reply'       => 'notify_replies',
        'appointment' => 'notify_appointments',
        'system'      => 'notify_system',
        default       => null,
    };
    if ($prefCol !== null) {
        $pStmt = db()->prepare("SELECT {$prefCol} FROM users WHERE id = ? LIMIT 1");
        $pStmt->execute([$userId]);
        $pref = $pStmt->fetchColumn();
        if ($pref !== false && (int)$pref === 0) {
            return;
        }
    }

    $stmt = db()->prepare(
        'INSERT INTO notifications (user_id, type, title, message, link) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $type, mb_substr($title, 0, 150), $message, $link]);
}

function notify_admins(string $type, string $title, string $message, ?string $link = null): void
{
    $admins = db()->query("SELECT id FROM users WHERE role IN ('admin', 'super_admin') AND status = 'active'")->fetchAll();
    foreach ($admins as $admin) {
        create_notification((int)$admin['id'], $type, $title, $message, $link);
    }
}

function notify_verified_psychologists(string $type, string $title, string $message, ?string $link = null): void
{
    $psychs = db()->query("SELECT id FROM users WHERE role = 'psychologist' AND status = 'active' AND verification_status = 'verified'")->fetchAll();
    foreach ($psychs as $ps) {
        create_notification((int)$ps['id'], $type, $title, $message, $link);
    }
}

function notify_active_users(string $type, string $title, string $message, ?string $link = null): void
{
    $users = db()->query("SELECT id FROM users WHERE role = 'user' AND status = 'active'")->fetchAll();
    foreach ($users as $u) {
        create_notification((int)$u['id'], $type, $title, $message, $link);
    }
}

function unread_notification_count(int $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

function get_user_notifications(int $userId, int $limit = 50): array
{
    $stmt = db()->prepare(
        'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ?'
    );
    $stmt->bindValue(1, $userId, PDO::PARAM_INT);
    $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function mark_notification_read(int $notificationId, int $userId): void
{
    $stmt = db()->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
    $stmt->execute([$notificationId, $userId]);
}

function mark_all_notifications_read(int $userId): void
{
    $stmt = db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?');
    $stmt->execute([$userId]);
}
