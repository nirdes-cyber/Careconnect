<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('user');
$uid = (int)$user['id'];
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'preferences') {
        $notifyReplies = isset($_POST['notify_replies']) ? 1 : 0;
        $notifyAppts = isset($_POST['notify_appointments']) ? 1 : 0;
        $notifySys = isset($_POST['notify_system']) ? 1 : 0;
        $defaultAnon = isset($_POST['default_anonymous']) ? 1 : 0;

        $pdo->prepare('UPDATE users SET notify_replies = ?, notify_appointments = ?, notify_system = ?, default_anonymous = ?, updated_at = ? WHERE id = ?')
            ->execute([$notifyReplies, $notifyAppts, $notifySys, $defaultAnon, sql_now(), $uid]);
        flash('success', 'Preferences saved.');
        redirect('dashboard/userdash/settings.php');
    }

    if ($action === 'password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!password_verify($current, $user['password_hash'])) {
            flash('error', 'Current password is incorrect.');
        } elseif (strlen($new) < 6) {
            flash('error', 'New password must be at least 6 characters.');
        } elseif ($new !== $confirm) {
            flash('error', 'New passwords do not match.');
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), sql_now(), $uid]);
            log_audit($uid, 'change_password', 'user', $uid, 'User changed password');
            flash('success', 'Password changed successfully.');
        }
        redirect('dashboard/userdash/settings.php');
    }
}

$pageTitle = 'Settings';
$activeNav = 'settings';
$extraCss = ['css/usersetting.css'];
require __DIR__ . '/../../includes/layouts/user_header.php';
?>
        <div class="page-header">
            <div>
                <h1>Settings</h1>
                <p>Manage your privacy defaults, notifications, and account security</p>
            </div>
        </div>

        <div class="cc-form-row" style="align-items:start;">
            <div class="cc-card">
                <h3 style="margin-bottom:14px;"><i class="bi bi-sliders"></i> Privacy &amp; Notification Preferences</h3>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="preferences">
                    <label style="display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid #e2e8f0;">
                        <input type="checkbox" name="default_anonymous" value="1" <?= $user['default_anonymous'] ? 'checked' : '' ?>>
                        <span><strong>Post Anonymously by Default</strong><br><small style="color:#64748b;">Keep anonymous mode pre-selected when creating posts</small></span>
                    </label>
                    <label style="display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid #e2e8f0;">
                        <input type="checkbox" name="notify_replies" value="1" <?= $user['notify_replies'] ? 'checked' : '' ?>>
                        <span><strong>Psychologist Reply Alerts</strong><br><small style="color:#64748b;">Notify me when a psychologist responds to my post</small></span>
                    </label>
                    <label style="display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid #e2e8f0;">
                        <input type="checkbox" name="notify_appointments" value="1" <?= $user['notify_appointments'] ? 'checked' : '' ?>>
                        <span><strong>Appointment Reminders</strong><br><small style="color:#64748b;">Notify me about session confirmations &amp; updates</small></span>
                    </label>
                    <label style="display:flex;align-items:center;gap:10px;padding:10px 0;margin-bottom:14px;">
                        <input type="checkbox" name="notify_system" value="1" <?= $user['notify_system'] ? 'checked' : '' ?>>
                        <span><strong>System Announcements</strong><br><small style="color:#64748b;">Important platform &amp; verification updates</small></span>
                    </label>
                    <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-save"></i> Save Preferences</button>
                </form>
            </div>

            <div class="cc-card">
                <h3 style="margin-bottom:14px;"><i class="bi bi-shield-lock"></i> Change Password</h3>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="password">
                    <div class="cc-form-group">
                        <label>Current Password *</label>
                        <input type="password" name="current_password" required>
                    </div>
                    <div class="cc-form-group">
                        <label>New Password * (min 6 chars)</label>
                        <input type="password" name="new_password" minlength="6" required>
                    </div>
                    <div class="cc-form-group">
                        <label>Confirm New Password *</label>
                        <input type="password" name="confirm_password" minlength="6" required>
                    </div>
                    <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-key"></i> Update Password</button>
                </form>
            </div>
        </div>
<?php require __DIR__ . '/../../includes/layouts/user_footer.php'; ?>
