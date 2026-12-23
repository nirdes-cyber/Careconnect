<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if ($existing = current_user()) {
    redirect_by_role($existing);
}

$emailValue = '';
$devResetLink = null;
$submitted = false;

if (is_post()) {
    require_csrf();
    $emailValue = strtolower(trim($_POST['email'] ?? ''));

    $rlIp = cc_rate_limit_hit('forgot_ip', client_ip(), RATE_LIMIT_FORGOT_MAX, 900);
    $rlEm = $emailValue !== '' ? cc_rate_limit_hit('forgot_email', $emailValue, 3, 900) : ['allowed' => true, 'retry_after' => 0];
    if (!$rlIp['allowed'] || !$rlEm['allowed']) {
        cc_send_429(max($rlIp['retry_after'], $rlEm['retry_after']));
        flash('error', 'Too many password reset requests. Please wait a few minutes and try again.');
    } elseif (!filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
        flash('error', 'Please enter a valid email address.');
    } else {
        $pdo = db();
        $stmt = $pdo->prepare("SELECT id, email, first_name FROM users WHERE LOWER(email) = ? AND status != 'suspended' LIMIT 1");
        $stmt->execute([$emailValue]);
        $target = $stmt->fetch();

        if ($target) {
            // Invalidate previous unused reset tokens for this user
            $pdo->prepare('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL')
                ->execute([sql_now(), (int)$target['id']]);

            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);
            $expiresAt = date('Y-m-d H:i:s', time() + 1800); // 30 minutes

            $pdo->prepare(
                'INSERT INTO password_resets (user_id, token_hash, expires_at, requested_ip) VALUES (?, ?, ?, ?)'
            )->execute([(int)$target['id'], $tokenHash, $expiresAt, client_ip()]);

            $resetPath = 'public/reset-password.php?token=' . urlencode($rawToken);
            $configuredAppUrl = rtrim(cc_env('APP_URL', ''), '/');
            if ($configuredAppUrl !== '' && preg_match('#^https?://#i', $configuredAppUrl)) {
                $baseOrigin = parse_url($configuredAppUrl, PHP_URL_SCHEME) . '://' . parse_url($configuredAppUrl, PHP_URL_HOST)
                    . (($p = parse_url($configuredAppUrl, PHP_URL_PORT)) ? ':' . $p : '');
                $fullResetUrl = $baseOrigin . url($resetPath);
            } else {
                $rawHost = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
                $safeHost = preg_match('/^[a-zA-Z0-9.\-]+(:\d{1,5})?$/', $rawHost) ? $rawHost : 'localhost';
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
                $fullResetUrl = $scheme . $safeHost . url($resetPath);
            }
            send_app_email(
                (string)$target['email'],
                'CareConnect Password Reset Request',
                "Hello {$target['first_name']},\n\nUse the link below to reset your CareConnect password (valid for 30 minutes):\n{$fullResetUrl}\n\nIf you did not request this, you can safely ignore this email."
            );
            log_audit((int)$target['id'], 'password_reset_requested', 'user', (int)$target['id'], 'Issued expiring reset token');

            if (APP_ENV === 'development') {
                $devResetLink = url($resetPath);
            } else {
                app_log('info', 'Password reset requested for user_id=' . (int)$target['id']);
            }
        }

        // Always show neutral anti-enumeration message
        $submitted = true;
        flash('success', 'If an active account matches that email, a password reset link has been generated (valid for 30 minutes).');
    }
}

$pageTitle = 'Forgot Password';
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
    <h2>Forgot Password</h2>
    <p class="auth-subtitle">Enter the email registered with your CareConnect account and we'll generate a secure, single-use reset link valid for 30 minutes.</p>

    <?= render_flashes() ?>

    <?php if ($devResetLink !== null && APP_ENV === 'development'): ?>
      <div class="cc-alert cc-alert-warning" style="flex-direction:column;gap:8px;word-break:break-all;">
        <strong><i class="bi bi-wrench-adjustable"></i> Development Mode Preview (SMTP not configured):</strong>
        <span>Use this one-time link to reset your password:</span>
        <a href="<?= e($devResetLink) ?>" style="color:#4f46e5;font-weight:700;text-decoration:underline;"><?= e($devResetLink) ?></a>
      </div>
    <?php endif; ?>

    <form class="auth-form" method="POST" action="<?= e(url('public/forgot-password.php')) ?>">
      <?= csrf_field() ?>
      <div class="input-group">
        <label for="email">Email Address</label>
        <input id="email" name="email" type="email" autocomplete="email" placeholder="you@example.com" value="<?= e($emailValue) ?>" required />
      </div>
      <button type="submit" class="auth-btn">Send Reset Link</button>
      <p class="switch-text">Remembered your password? <a href="<?= e(url('public/login.php')) ?>">Back to Login</a></p>
    </form>
  </div>
</section>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
