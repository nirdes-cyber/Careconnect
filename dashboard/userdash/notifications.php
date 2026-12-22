<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('user');
$uid = (int)$user['id'];
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'mark_all') {
        mark_all_notifications_read($uid);
        flash('success', 'All notifications marked as read.');
    } elseif ($action === 'mark_read') {
        mark_notification_read((int)($_POST['id'] ?? 0), $uid);
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM notifications WHERE id = ? AND user_id = ?')->execute([(int)($_POST['id'] ?? 0), $uid]);
        flash('success', 'Notification removed.');
    }
    redirect('dashboard/userdash/notifications.php');
}

$notifications = get_user_notifications($uid, 60);
$unread = unread_notification_count($uid);

$pageTitle = 'Notifications';
$activeNav = 'notifications';
$extraCss = ['css/notification.css'];
require __DIR__ . '/../../includes/layouts/user_header.php';
?>
        <div class="page-header">
            <div>
                <h1>Notifications</h1>
                <p><?= $unread ?> unread notification<?= $unread === 1 ? '' : 's' ?></p>
            </div>
            <?php if ($unread > 0): ?>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="mark_all">
                    <button type="submit" class="cc-btn cc-btn-primary cc-btn-sm"><i class="bi bi-check-all"></i> Mark All Read</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (!$notifications): ?>
            <div class="cc-empty-state">
                <i class="bi bi-bell-slash"></i>
                <h3>No notifications yet</h3>
                <p>Updates about psychologist replies, appointments, and verification will appear here.</p>
            </div>
        <?php else: ?>
            <?php foreach ($notifications as $n): ?>
                <div class="cc-card" style="<?= $n['is_read'] ? 'opacity:0.78;' : 'border-left:4px solid #4f46e5;' ?>">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
                        <div>
                            <div style="display:flex;gap:8px;align-items:center;margin-bottom:4px;">
                                <span class="cc-badge cc-badge-<?= $n['type'] === 'reply' ? 'verified' : ($n['type'] === 'appointment' ? 'pending' : 'new') ?>">
                                    <?= e(ucfirst($n['type'])) ?>
                                </span>
                                <strong><?= e($n['title']) ?></strong>
                                <?php if (!$n['is_read']): ?>
                                    <span class="cc-badge cc-badge-new">New</span>
                                <?php endif; ?>
                            </div>
                            <p style="margin:6px 0 0;color:#475569;"><?= e($n['message']) ?></p>
                            <small style="color:#94a3b8;"><?= e(time_ago($n['created_at'])) ?></small>
                        </div>
                        <div style="display:flex;gap:6px;flex-wrap:wrap;">
                            <?php if (!empty($n['link'])): ?>
                                <a href="<?= e(url($n['link'])) ?>" class="cc-btn cc-btn-light cc-btn-sm">Open</a>
                            <?php endif; ?>
                            <?php if (!$n['is_read']): ?>
                                <form method="POST" class="cc-inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="mark_read">
                                    <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                                    <button type="submit" class="cc-btn cc-btn-primary cc-btn-sm">Read</button>
                                </form>
                            <?php endif; ?>
                            <form method="POST" class="cc-inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                                <button type="submit" class="cc-btn cc-btn-danger cc-btn-sm"><i class="bi bi-trash"></i></button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
<?php require __DIR__ . '/../../includes/layouts/user_footer.php'; ?>
