<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('psychologist');
$pid = (int)$user['id'];
$pdo = db();

if (is_post()) {
    require_csrf();
    handle_2fa_post($user, 'psychologist/psychologist-settings.php');
    $action = $_POST['action'] ?? '';
    if ($action === 'password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        if (!password_verify($current, $user['password_hash'])) {
            flash('error', 'Current password is incorrect.');
        } elseif (($pwErr = validate_strong_password($new)) !== null) {
            flash('error', $pwErr);
        } elseif ($new !== $confirm) {
            flash('error', 'New passwords do not match.');
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), sql_now(), $pid]);
            if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            log_audit($pid, 'change_password', 'user', $pid, 'Psychologist changed password');
            flash('success', 'Password updated.');
        }
    } elseif ($action === 'preferences') {
        $pdo->prepare('UPDATE users SET notify_appointments = ?, notify_system = ?, updated_at = ? WHERE id = ?')
            ->execute([isset($_POST['notify_appointments']) ? 1 : 0, isset($_POST['notify_system']) ? 1 : 0, sql_now(), $pid]);
        flash('success', 'Notification settings saved.');
    }
    redirect('psychologist/psychologist-settings.php');
}

$pageTitle = 'Settings';
$activeNav = 'settings';
$extraCss = ['css/psychologist/psychologist-settings.css'];
require __DIR__ . '/../includes/layouts/psych_header.php';
?>
        <div class="page-header">
            <div>
                <h1><?= e(t('Settings')) ?></h1>
                <p>Manage language, security, and notification preferences</p>
            </div>
        </div>
        <?= render_language_card() ?>
        <?= render_2fa_card($user, url('psychologist/psychologist-settings.php')) ?>
        <div class="cc-form-row" style="align-items:start;">
            <div class="cc-card">
                <h3 style="margin-bottom:14px;"><i class="bi bi-bell"></i> Notification Preferences</h3>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="preferences">
                    <label style="display:flex;gap:10px;padding:10px 0;border-bottom:1px solid #e2e8f0;">
                        <input type="checkbox" name="notify_appointments" value="1" <?= $user['notify_appointments'] ? 'checked' : '' ?>>
                        <span>Appointment booking &amp; update alerts</span>
                    </label>
                    <label style="display:flex;gap:10px;padding:10px 0;margin-bottom:14px;">
                        <input type="checkbox" name="notify_system" value="1" <?= $user['notify_system'] ? 'checked' : '' ?>>
                        <span>New anonymous post &amp; verification alerts</span>
                    </label>
                    <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-save"></i> Save Preferences</button>
                </form>
            </div>
            <div class="cc-card">
                <h3 style="margin-bottom:14px;"><i class="bi bi-shield-lock"></i> Change Password</h3>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="password">
                    <div class="cc-form-group"><label>Current Password *</label><input type="password" name="current_password" required></div>
                    <div class="cc-form-group"><label>New Password *</label><input type="password" name="new_password" minlength="6" required></div>
                    <div class="cc-form-group"><label>Confirm Password *</label><input type="password" name="confirm_password" minlength="6" required></div>
                    <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-key"></i> Update Password</button>
                </form>
            </div>
        </div>
<?php require __DIR__ . '/../includes/layouts/psych_footer.php'; ?>
