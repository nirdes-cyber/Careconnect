<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('psychologist');
$pid = (int)$user['id'];
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'mark_all') {
        mark_all_notifications_read($pid);
        flash('success', 'All notifications marked as read.');
    } elseif ($action === 'mark_read') {
        mark_notification_read((int)($_POST['id'] ?? 0), $pid);
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM notifications WHERE id = ? AND user_id = ?')->execute([(int)($_POST['id'] ?? 0), $pid]);
        flash('success', 'Notification removed.');
    }
    redirect('psychologist/psychologist-notifications.php');
}

$notifications = get_user_notifications($pid, 60);
$unread = unread_notification_count($pid);

$pageTitle = 'Notifications';
$activeNav = 'notifications';
require __DIR__ . '/../includes/layouts/psych_header.php';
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
                <p>New anonymous case alerts, appointment bookings, and credential updates appear here.</p>
            </div>
        <?php else: foreach ($notifications as $n): ?>
            <div class="cc-card <?= $n['is_read'] ? 'cc-notif-read' : 'cc-notif-unread' ?>">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
                    <div>
                        <div style="display:flex;gap:8px;align-items:center;margin-bottom:4px;flex-wrap:wrap;">
                            <span class="cc-badge cc-badge-<?= $n['type'] === 'verification' ? 'verified' : ($n['type'] === 'appointment' ? 'pending' : 'new') ?>">
                                <?= e(ucfirst($n['type'])) ?>
                            </span>
                            <strong><?= e($n['title']) ?></strong>
                            <?php if (!$n['is_read']): ?><span class="cc-badge cc-badge-new">New</span><?php endif; ?>
                        </div>
                        <p style="margin:6px 0 0;color:var(--cc-text-secondary);"><?= e($n['message']) ?></p>
                        <small style="color:var(--cc-muted);"><?= e(time_ago($n['created_at'])) ?></small>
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
        <?php endforeach; endif; ?>
<?php require __DIR__ . '/../includes/layouts/psych_footer.php'; ?>
