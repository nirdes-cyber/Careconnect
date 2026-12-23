<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if ($existing = current_user()) {
    redirect_by_role($existing);
}

$pending = $_SESSION['_pending_2fa'] ?? null;
if (!is_array($pending) || empty($pending['user_id']) || (int)($pending['expires_at'] ?? 0) < time()) {
    unset($_SESSION['_pending_2fa']);
    flash('warning', 'Your 2FA verification step expired. Please sign in again.');
    redirect('public/login.php');
}

$pendingUid = (int)$pending['user_id'];
$stmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$pendingUid]);
$targetUser = $stmt->fetch();

if (!$targetUser || $targetUser['status'] !== 'active' && $targetUser['status'] !== 'pending') {
    unset($_SESSION['_pending_2fa']);
    flash('error', 'Account is no longer accessible.');
    redirect('public/login.php');
}

if (is_post()) {
    require_csrf();
    if (($_POST['action'] ?? '') === 'cancel') {
        unset($_SESSION['_pending_2fa']);
        redirect('public/login.php');
    }

    $rl = cc_rate_limit_hit('2fa_verify', client_ip() . '|' . $pendingUid, RATE_LIMIT_2FA_MAX, 300);
    if (!$rl['allowed']) {
        cc_send_429($rl['retry_after']);
        flash('error', 'Too many invalid 2FA attempts. Please wait a few minutes and try again.');
    } else {
        $code = trim((string)($_POST['code'] ?? ''));
        $mode = (string)($_POST['mode'] ?? 'totp');
        $ok = false;

        if ($mode === 'recovery') {
            $ok = cc_consume_recovery_code($pendingUid, $code);
        } else {
            $secret = cc_totp_decrypt((string)($targetUser['totp_secret_enc'] ?? ''));
            $ok = ($secret !== null && cc_totp_verify($secret, $code, 1));
        }

        if (!$ok) {
            log_audit($pendingUid, '2fa_failed', 'user', $pendingUid, 'Failed 2FA verification (' . $mode . ')');
            flash('error', $mode === 'recovery' ? 'Invalid or already-used recovery code.' : 'Invalid 6-digit authenticator code.');
            redirect('public/verify-2fa.php');
        }

        unset($_SESSION['_pending_2fa']);
        complete_login_session($targetUser, $mode === 'recovery' ? 'Successful login with 2FA recovery code' : 'Successful login with 2FA TOTP');
        flash('success', 'Verified! Welcome back, ' . $targetUser['first_name'] . '.');
        redirect_by_role($targetUser);
    }
}

$pageTitle = 'Two-Factor Verification';
$activeNav = 'login';
require __DIR__ . '/../includes/layouts/public_header.php';
?>
<section style="padding:130px 20px 60px;min-height:calc(100vh - 180px);background:#f8fafc;display:flex;align-items:center;justify-content:center;">
  <div style="width:100%;max-width:440px;background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:34px;">
    <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
      <span style="width:42px;height:42px;border-radius:12px;background:#eef2ff;color:#4f46e5;display:inline-flex;align-items:center;justify-content:center;font-size:1.3rem;">
        <i class="bi bi-shield-lock-fill"></i>
      </span>
      <div>
        <h1 style="font-size:1.35rem;margin:0;color:#0f172a;">Two-Factor Verification</h1>
        <p style="margin:0;font-size:0.84rem;color:#64748b;">Signed in as <?= e($targetUser['email']) ?></p>
      </div>
    </div>

    <?= render_flashes() ?>

    <form method="POST" action="<?= e(url('public/verify-2fa.php')) ?>" style="display:grid;gap:14px;margin-top:16px;">
      <?= csrf_field() ?>
      <div style="display:flex;gap:8px;">
        <label style="flex:1;display:flex;align-items:center;gap:6px;padding:8px 10px;border:1px solid #cbd5e1;border-radius:10px;font-size:0.84rem;cursor:pointer;">
          <input type="radio" name="mode" value="totp" checked> Authenticator App
        </label>
        <label style="flex:1;display:flex;align-items:center;gap:6px;padding:8px 10px;border:1px solid #cbd5e1;border-radius:10px;font-size:0.84rem;cursor:pointer;">
          <input type="radio" name="mode" value="recovery"> Recovery Code
        </label>
      </div>
      <div>
        <label for="code" style="display:block;font-size:0.86rem;font-weight:600;margin-bottom:6px;color:#334155;">6-digit code or XXXX-XXXX recovery code</label>
        <input id="code" name="code" type="text" autocomplete="one-time-code" placeholder="123456" required
               style="width:100%;padding:12px 14px;border:1px solid #cbd5e1;border-radius:10px;font-size:1.1rem;font-weight:700;letter-spacing:0.14em;text-align:center;box-sizing:border-box;">
      </div>
      <button type="submit" style="padding:12px;border-radius:10px;border:none;background:#4f46e5;color:#fff;font-weight:700;cursor:pointer;">Verify &amp; Continue</button>
    </form>

    <form method="POST" action="<?= e(url('public/verify-2fa.php')) ?>" style="margin-top:10px;text-align:center;">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="cancel">
      <button type="submit" style="background:none;border:none;color:#64748b;font-size:0.85rem;cursor:pointer;text-decoration:underline;">Cancel and return to Login</button>
    </form>
  </div>
</section>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
