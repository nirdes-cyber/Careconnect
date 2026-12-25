<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = db();

if (is_post()) {
    require_csrf();
    handle_2fa_post($admin, 'admin/admin-settings.php');
    $action = $_POST['action'] ?? '';

    if ($action === 'site_settings') {
        set_setting('site_name', trim($_POST['site_name'] ?? 'CareConnect'));
        set_setting('support_email', trim($_POST['support_email'] ?? 'support@careconnect.com'));
        set_setting('support_phone', trim($_POST['support_phone'] ?? '+977-9800000000'));
        set_setting('helpline_number', trim($_POST['helpline_number'] ?? '1166'));
        log_audit((int)$admin['id'], 'update_settings', 'settings', null, 'Updated platform settings');
        flash('success', 'Platform settings updated.');
    } elseif ($action === 'password') {
        $cur = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $conf = $_POST['confirm_password'] ?? '';
        if (!password_verify($cur, $admin['password_hash'])) {
            flash('error', 'Current password is incorrect.');
        } elseif (($pwErr = validate_strong_password($new)) !== null) {
            flash('error', $pwErr);
        } elseif ($new !== $conf) {
            flash('error', 'New passwords do not match.');
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), sql_now(), (int)$admin['id']]);
            if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            log_audit((int)$admin['id'], 'change_password', 'user', (int)$admin['id'], 'Admin changed password');
            flash('success', 'Admin password updated.');
        }
    } elseif ($action === 'mark_msg_read') {
        $msgId = (int)($_POST['msg_id'] ?? 0);
        $pdo->prepare("UPDATE contact_messages SET status = 'read' WHERE id = ?")->execute([$msgId]);
        flash('success', 'Message marked as read.');
    } elseif ($action === 'delete_msg') {
        $msgId = (int)($_POST['msg_id'] ?? 0);
        $pdo->prepare('DELETE FROM contact_messages WHERE id = ?')->execute([$msgId]);
        flash('success', 'Message deleted.');
    } elseif ($action === 'test_email') {
        $testTo = trim((string)($_POST['test_email_to'] ?? ''));
        if (!filter_var($testTo, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Please enter a valid recipient email address for the test email.');
        } else {
            $ok = cc_send_approval_email($testTo, 'Test Recipient', 'CareConnect Test', 'This confirms your SMTP email pipeline is working cleanly.');
            flash($ok ? 'success' : 'warning', 'Test email check: ' . cc_mail_status_note());
        }
    }
    redirect('admin/admin-settings.php');
}

$messages = $pdo->query('SELECT * FROM contact_messages ORDER BY id DESC LIMIT 30')->fetchAll();

$user = $admin;
$pageTitle = 'Admin Settings';
$activeNav = 'settings';
$extraCss = ['css/admin/admin-settings.css'];
require __DIR__ . '/../includes/layouts/admin_header.php';
?>
        <div class="page-header">
            <div>
                <h1>Settings &amp; Inbox</h1>
                <p>Configure language, platform details, admin password, and review Contact Us messages</p>
            </div>
        </div>

        <?= render_language_card() ?>
        <?= render_2fa_card($admin, url('admin/admin-settings.php')) ?>

        <?php
            $mailLive = filter_var(cc_env('MAIL_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN) && trim(cc_env('MAIL_HOST', '')) !== '';
            $googleLive = cc_google_is_configured();
        ?>
        <div class="cc-form-row" style="align-items:start;">
            <div class="cc-card">
                <h3 style="margin-bottom:10px;"><i class="bi bi-envelope-check"></i> Email Dispatch (SMTP) Status</h3>
                <p style="margin:0 0 12px;font-size:0.88rem;color:var(--cc-muted);">
                    Status:
                    <span class="cc-badge <?= $mailLive ? 'cc-badge-verified' : 'cc-badge-pending' ?>">
                        <?= $mailLive ? 'Live SMTP Active (' . e(cc_env('MAIL_HOST', '')) . ')' : 'Dev Log Mode (mail.log)' ?>
                    </span>
                </p>
                <p style="margin:0 0 12px;font-size:0.82rem;color:var(--cc-muted);line-height:1.55;">
                    To deliver real Gmail approval emails automatically, set <code>MAIL_ENABLED=true</code>, <code>MAIL_HOST=smtp.gmail.com</code>, <code>MAIL_PORT=587</code>, <code>MAIL_ENCRYPTION=tls</code>, <code>MAIL_USER</code>, and a Google App Password in <code>MAIL_PASS</code> inside <code>.env</code> (or Vercel Environment Variables).
                </p>
                <form method="POST" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="test_email">
                    <input type="email" name="test_email_to" placeholder="test-recipient@gmail.com" required style="flex:1;min-width:200px;padding:9px 12px;border-radius:10px;border:1px solid #cbd5e1;">
                    <button type="submit" class="cc-btn cc-btn-primary cc-btn-sm"><i class="bi bi-send"></i> Send Test Email</button>
                </form>
            </div>

            <div class="cc-card">
                <h3 style="margin-bottom:10px;"><i class="bi bi-google"></i> Google Sign-In (@gmail.com)</h3>
                <p style="margin:0 0 12px;font-size:0.88rem;color:var(--cc-muted);">
                    Status:
                    <span class="cc-badge <?= $googleLive ? 'cc-badge-verified' : 'cc-badge-pending' ?>">
                        <?= $googleLive ? 'Configured & Live' : 'Needs OAuth Keys in .env' ?>
                    </span>
                </p>
                <p style="margin:0 0 8px;font-size:0.82rem;color:var(--cc-muted);line-height:1.55;">
                    Add <code>GOOGLE_CLIENT_ID</code> &amp; <code>GOOGLE_CLIENT_SECRET</code> in <code>.env</code> (or Vercel Environment Variables) and add this exact Authorized Redirect URI in Google Cloud Console:
                </p>
                <code style="display:block;padding:8px 10px;border-radius:8px;background:#f1f5f9;color:#0f172a;font-size:0.78rem;word-break:break-all;"><?= e(cc_google_redirect_uri()) ?></code>
            </div>
        </div>

        <div class="cc-form-row" style="align-items:start;">
            <div class="cc-card">
                <h3 style="margin-bottom:14px;"><i class="bi bi-gear"></i> Platform Settings</h3>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="site_settings">
                    <div class="cc-form-group"><label>Platform Name</label><input type="text" name="site_name" value="<?= e(get_setting('site_name', 'CareConnect')) ?>" required></div>
                    <div class="cc-form-group"><label>Support Email</label><input type="email" name="support_email" value="<?= e(get_setting('support_email', 'support@careconnect.com')) ?>" required></div>
                    <div class="cc-form-group"><label>Support Phone</label><input type="text" name="support_phone" value="<?= e(get_setting('support_phone', '+977-9800000000')) ?>" required></div>
                    <div class="cc-form-group"><label>Crisis Helpline</label><input type="text" name="helpline_number" value="<?= e(get_setting('helpline_number', '1166')) ?>" required></div>
                    <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-save"></i> Save Settings</button>
                </form>
            </div>

            <div class="cc-card">
                <h3 style="margin-bottom:14px;"><i class="bi bi-shield-lock"></i> Admin Password</h3>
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

        <div class="cc-card" id="messages">
            <h3 style="margin-bottom:14px;"><i class="bi bi-envelope"></i> Contact Us Inbox (<?= count($messages) ?>)</h3>
            <?php if (!$messages): ?>
                <p style="color:#64748b;">No contact messages received yet.</p>
            <?php else: foreach ($messages as $m): ?>
                <div style="padding:12px 0;border-bottom:1px solid #e2e8f0;">
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                        <div>
                            <strong><?= e($m['subject']) ?></strong>
                            <span class="cc-badge <?= $m['status'] === 'unread' ? 'cc-badge-new' : 'cc-badge-public' ?>"><?= e(ucfirst($m['status'])) ?></span>
                        </div>
                        <small style="color:#64748b;"><?= e(time_ago($m['created_at'])) ?></small>
                    </div>
                    <small style="color:#4f46e5;"><?= e($m['name']) ?> (<?= e($m['email']) ?>)</small>
                    <p style="margin:6px 0 8px;color:#334155;"><?= e($m['message']) ?></p>
                    <div style="display:flex;gap:8px;">
                        <?php if ($m['status'] === 'unread'): ?>
                            <form method="POST" class="cc-inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="mark_msg_read">
                                <input type="hidden" name="msg_id" value="<?= (int)$m['id'] ?>">
                                <button type="submit" class="cc-btn cc-btn-light cc-btn-sm">Mark Read</button>
                            </form>
                        <?php endif; ?>
                        <form method="POST" class="cc-inline-form" data-confirm="Delete this message?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_msg">
                            <input type="hidden" name="msg_id" value="<?= (int)$m['id'] ?>">
                            <button type="submit" class="cc-btn cc-btn-danger cc-btn-sm"><i class="bi bi-trash"></i> Delete</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
<?php require __DIR__ . '/../includes/layouts/admin_footer.php'; ?>
