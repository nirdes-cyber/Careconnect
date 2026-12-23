<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('user');
$uid = (int)$user['id'];
$pdo = db();

// GDPR / Privacy: Export personal data as JSON (excludes password_hash)
if (isset($_GET['export']) && $_GET['export'] === 'json') {
    $safeProfile = $user;
    unset($safeProfile['password_hash'], $safeProfile['id_document_path'], $safeProfile['avatar_path']);

    $pStmt = $pdo->prepare('SELECT anon_post_code, title, category, content, is_anonymous, status, created_at FROM posts WHERE user_id = ? ORDER BY id DESC');
    $pStmt->execute([$uid]);
    $rStmt = $pdo->prepare(
        'SELECT p.anon_post_code, r.content, r.is_helpful, r.created_at
         FROM replies r JOIN posts p ON p.id = r.post_id
         WHERE p.user_id = ? ORDER BY r.id DESC'
    );
    $rStmt->execute([$uid]);
    $aStmt = $pdo->prepare('SELECT booking_code, appointment_date, appointment_time, session_type, duration_minutes, is_anonymous, reason, status, created_at FROM appointments WHERE user_id = ? ORDER BY id DESC');
    $aStmt->execute([$uid]);
    $mStmt = $pdo->prepare('SELECT mood, score, note, created_at FROM mood_logs WHERE user_id = ? ORDER BY id DESC');
    $mStmt->execute([$uid]);

    $payload = [
        'exported_at'  => date('c'),
        'profile'      => $safeProfile,
        'posts'        => $pStmt->fetchAll(),
        'replies'      => $rStmt->fetchAll(),
        'appointments' => $aStmt->fetchAll(),
        'mood_logs'    => $mStmt->fetchAll(),
    ];

    log_audit($uid, 'export_personal_data', 'user', $uid, 'User downloaded personal JSON export');

    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="careconnect-my-data-' . date('Y-m-d') . '.json"');
    header('Cache-Control: no-store, private');
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if (is_post()) {
    require_csrf();
    handle_2fa_post($user, 'dashboard/userdash/settings.php');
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
        } elseif (($pwErr = validate_strong_password($new)) !== null) {
            flash('error', $pwErr);
        } elseif ($new !== $confirm) {
            flash('error', 'New passwords do not match.');
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), sql_now(), $uid]);
            if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            log_audit($uid, 'change_password', 'user', $uid, 'User changed password');
            flash('success', 'Password changed successfully.');
        }
        redirect('dashboard/userdash/settings.php');
    }

    if ($action === 'delete_account') {
        $pw = $_POST['confirm_delete_password'] ?? '';
        if (!password_verify($pw, $user['password_hash'])) {
            flash('error', 'Incorrect password. Account was not deleted.');
            redirect('dashboard/userdash/settings.php');
        }
        safe_unlink_upload($user['avatar_path'] ?? null);
        safe_unlink_upload($user['id_document_path'] ?? null);
        log_audit($uid, 'self_delete_account', 'user', $uid, 'User permanently deleted own account');
        $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'user'")->execute([$uid]);
        logout_user();
        session_name(SESSION_COOKIE_NAME);
        if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
            session_start();
        }
        flash('success', 'Your account and personal data have been permanently deleted.');
        redirect('public/login.php');
    }
}

$pageTitle = 'Settings';
$activeNav = 'settings';
$extraCss = ['css/usersetting.css'];
require __DIR__ . '/../../includes/layouts/user_header.php';
?>
        <div class="page-header">
            <div>
                <h1><?= e(t('Settings')) ?></h1>
                <p>Manage your privacy defaults, notifications, language, data rights, and account security</p>
            </div>
        </div>

        <?= render_language_card() ?>
        <?= render_2fa_card($user, url('dashboard/userdash/settings.php')) ?>

        <div class="cc-form-row" style="align-items:start;">
            <div class="cc-card">
                <h3 style="margin-bottom:14px;"><i class="bi bi-sliders"></i> Privacy &amp; Notification Preferences</h3>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="preferences">
                    <label style="display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid var(--cc-border-soft);">
                        <input type="checkbox" name="default_anonymous" value="1" <?= $user['default_anonymous'] ? 'checked' : '' ?>>
                        <span><strong>Post Anonymously by Default</strong><br><small style="color:var(--cc-muted);">Keep anonymous mode pre-selected when creating posts</small></span>
                    </label>
                    <label style="display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid var(--cc-border-soft);">
                        <input type="checkbox" name="notify_replies" value="1" <?= $user['notify_replies'] ? 'checked' : '' ?>>
                        <span><strong>Psychologist Reply Alerts</strong><br><small style="color:var(--cc-muted);">Notify me when a psychologist responds to my post</small></span>
                    </label>
                    <label style="display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid var(--cc-border-soft);">
                        <input type="checkbox" name="notify_appointments" value="1" <?= $user['notify_appointments'] ? 'checked' : '' ?>>
                        <span><strong>Appointment Reminders</strong><br><small style="color:var(--cc-muted);">Notify me about session confirmations &amp; updates</small></span>
                    </label>
                    <label style="display:flex;align-items:center;gap:10px;padding:10px 0;margin-bottom:14px;">
                        <input type="checkbox" name="notify_system" value="1" <?= $user['notify_system'] ? 'checked' : '' ?>>
                        <span><strong>System Announcements</strong><br><small style="color:var(--cc-muted);">Important platform &amp; verification updates</small></span>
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
                        <input type="password" name="current_password" autocomplete="current-password" required>
                    </div>
                    <div class="cc-form-group">
                        <label>New Password * (min 8 chars, letters + numbers)</label>
                        <input type="password" name="new_password" autocomplete="new-password" minlength="8" required>
                    </div>
                    <div class="cc-form-group">
                        <label>Confirm New Password *</label>
                        <input type="password" name="confirm_password" autocomplete="new-password" minlength="8" required>
                    </div>
                    <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-key"></i> Update Password</button>
                </form>
            </div>
        </div>

        <div class="cc-form-row" style="align-items:start;">
            <div class="cc-card">
                <h3 style="margin-bottom:8px;"><i class="bi bi-download"></i> Export My Data</h3>
                <p style="font-size:0.88rem;color:var(--cc-muted);margin-bottom:14px;">Download a private JSON copy of your profile, posts, received replies, appointments, and mood check-in history.</p>
                <a href="<?= e(url('dashboard/userdash/settings.php?export=json')) ?>" class="cc-btn cc-btn-light"><i class="bi bi-file-earmark-arrow-down"></i> Download My Data (JSON)</a>
            </div>

            <div class="cc-card" style="border-color:rgba(239,68,68,0.35) !important;">
                <h3 style="margin-bottom:8px;color:#dc2626;"><i class="bi bi-trash3"></i> Delete My Account</h3>
                <p style="font-size:0.88rem;color:var(--cc-muted);margin-bottom:12px;">Permanently delete your account, posts, appointments, mood logs, and uploaded documents. This action cannot be undone.</p>
                <form method="POST" data-confirm="Permanently delete your entire CareConnect account? This cannot be undone.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_account">
                    <div class="cc-form-group">
                        <label>Confirm with your current password *</label>
                        <input type="password" name="confirm_delete_password" autocomplete="current-password" required>
                    </div>
                    <button type="submit" class="cc-btn cc-btn-danger"><i class="bi bi-trash"></i> Permanently Delete Account</button>
                </form>
            </div>
        </div>
<?php require __DIR__ . '/../../includes/layouts/user_footer.php'; ?>
