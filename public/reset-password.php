<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if ($existing = current_user()) {
    redirect_by_role($existing);
}

$rawToken = trim($_GET['token'] ?? $_POST['token'] ?? '');
$tokenHash = $rawToken !== '' ? hash('sha256', $rawToken) : '';
$pdo = db();

$resetRow = null;
if ($tokenHash !== '') {
    $stmt = $pdo->prepare(
        'SELECT pr.*, u.email, u.first_name FROM password_resets pr
         JOIN users u ON u.id = pr.user_id
         WHERE pr.token_hash = ? AND pr.used_at IS NULL LIMIT 1'
    );
    $stmt->execute([$tokenHash]);
    $row = $stmt->fetch();
    if ($row && strtotime($row['expires_at']) >= time()) {
        $resetRow = $row;
    }
}

if (is_post()) {
    require_csrf();
    if (!$resetRow) {
        flash('error', 'This password reset link is invalid or has expired. Please request a new one.');
        redirect('public/forgot-password.php');
    }

    $newPassword = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (($pwErr = validate_strong_password($newPassword)) !== null) {
        flash('error', $pwErr);
    } elseif ($newPassword !== $confirm) {
        flash('error', 'Passwords do not match.');
    } else {
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
            ->execute([$newHash, sql_now(), (int)$resetRow['user_id']]);
        $pdo->prepare('UPDATE password_resets SET used_at = ? WHERE id = ?')
            ->execute([sql_now(), (int)$resetRow['id']]);

        // Clear any login rate-limit lockouts for this account
        login_clear_failures((string)$resetRow['email']);
        log_audit((int)$resetRow['user_id'], 'password_reset_completed', 'user', (int)$resetRow['user_id'], 'Password reset via token');

        flash('success', 'Your password has been reset securely. You can now sign in.');
        redirect('public/login.php');
    }
}

$pageTitle = 'Reset Password';
$activeNav = 'login';
require __DIR__ . '/../includes/layouts/public_header.php';
?>
<style>
.auth-section { padding: 130px 20px 60px; background: linear-gradient(135deg, #f8fafc 0%, #eef2ff 100%); min-height: calc(100vh - 200px); }
.auth-card-sm { max-width: 520px; margin: 0 auto; background: #fff; border-radius: 24px; padding: 44px 38px; box-shadow: 0 25px 60px rgba(79,70,229,0.12); }
.auth-card-sm h2 { font-size: 1.75rem; color: #1e293b; margin-bottom: 8px; }
.auth-subtitle { color: #64748b; margin-bottom: 22px; line-height: 1.6; font-size: 0.94rem; }
.auth-form { display: grid; gap: 16px; }
.input-group { display: grid; gap: 7px; }
.input-group label { font-size: 0.9rem; font-weight: 600; color: #334155; }
.input-group input { width: 100%; padding: 12px 14px; border-radius: 12px; border: 1px solid #cbd5e1; background: #f8fafc; font-size: 0.96rem; box-sizing: border-box; }
.input-group input:focus { outline: none; border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79,70,229,0.12); background: #fff; }
.auth-btn { padding: 13px 18px; border-radius: 12px; border: none; background: linear-gradient(135deg, #4f46e5 0%, #4338ca 100%); color: #fff; font-weight: 700; font-size: 1rem; cursor: pointer; }
.switch-text { text-align: center; color: #64748b; font-size: 0.92rem; }
.switch-text a { color: #4f46e5; font-weight: 600; }
</style>

<section class="auth-section">
  <div class="auth-card-sm">
    <h2>Reset Password</h2>
    <?= render_flashes() ?>

    <?php if (!$resetRow): ?>
      <div class="cc-alert cc-alert-error">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <span>This password reset link is invalid, already used, or has expired.</span>
      </div>
      <a href="<?= e(url('public/forgot-password.php')) ?>" class="auth-btn" style="display:block;text-align:center;text-decoration:none;margin-top:12px;">Request New Reset Link</a>
    <?php else: ?>
      <p class="auth-subtitle">Choose a strong new password (at least 8 characters, including letters and numbers).</p>
      <form class="auth-form" method="POST" action="<?= e(url('public/reset-password.php?token=' . urlencode($rawToken))) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($rawToken) ?>">
        <div class="input-group">
          <label for="password">New Password *</label>
          <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" placeholder="At least 8 chars (letters + numbers)" required />
        </div>
        <div class="input-group">
          <label for="confirm_password">Confirm New Password *</label>
          <input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" minlength="8" placeholder="Repeat new password" required />
        </div>
        <button type="submit" class="auth-btn">Update Password</button>
      </form>
    <?php endif; ?>
    <p class="switch-text" style="margin-top:16px;"><a href="<?= e(url('public/login.php')) ?>">Back to Login</a></p>
  </div>
</section>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
