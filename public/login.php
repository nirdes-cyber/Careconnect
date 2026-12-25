<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if ($existing = current_user()) {
    redirect_by_role($existing);
}

$emailValue = '';
if (is_post()) {
    require_csrf();
    $emailValue = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $res = attempt_login($emailValue, $password);
    if ($res['ok']) {
        flash('success', 'Welcome back, ' . $res['user']['first_name'] . '!');
        redirect_by_role($res['user']);
    } elseif (!empty($res['requires_2fa'])) {
        if (session_status() === PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
            session_regenerate_id(true);
        }
        $_SESSION['_pending_2fa'] = [
            'user_id'    => (int)$res['user']['id'],
            'expires_at' => time() + 300,
        ];
        redirect('public/verify-2fa.php');
    } else {
        if (str_contains((string)$res['error'], 'Too many failed')) {
            cc_send_429(LOGIN_LOCKOUT_SECONDS);
        }
        flash('error', $res['error']);
    }
}

$pageTitle = 'Login';
$activeNav = 'login';
require __DIR__ . '/../includes/layouts/public_header.php';
?>
<style>
.auth-section { padding: 130px 20px 60px; background: linear-gradient(135deg, #f8fafc 0%, #eef2ff 100%); min-height: calc(100vh - 200px); }
.auth-card { max-width: 1100px; margin: 0 auto; background: #fff; border-radius: 28px; overflow: hidden; box-shadow: 0 25px 60px rgba(79,70,229,0.12); display: grid; grid-template-columns: 1.05fr 0.95fr; }
.auth-visual { background: linear-gradient(135deg, #4f46e5 0%, #312e81 100%); color: #fff; padding: 56px 44px; display: flex; flex-direction: column; justify-content: center; }
.auth-badge { display: inline-block; align-self: flex-start; padding: 8px 16px; border-radius: 999px; background: rgba(255,255,255,0.14); border: 1px solid rgba(255,255,255,0.22); font-size: 0.78rem; letter-spacing: 0.06em; text-transform: uppercase; margin-bottom: 18px; }
.auth-visual h1 { font-size: clamp(1.9rem, 3.5vw, 2.7rem); line-height: 1.2; margin-bottom: 16px; font-weight: 800; color: #fff; }
.auth-visual p { font-size: 1rem; line-height: 1.75; color: rgba(255,255,255,0.85); margin-bottom: 24px; }
.auth-points { display: grid; gap: 12px; list-style: none; padding: 0; margin: 0; }
.auth-points li { display: flex; align-items: center; gap: 12px; color: rgba(255,255,255,0.95); }
.auth-points i { width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center; border-radius: 50%; background: rgba(255,255,255,0.14); }
.auth-form-panel { padding: 52px 44px; display: flex; align-items: center; justify-content: center; }
.auth-form-wrap { width: 100%; max-width: 420px; }
.auth-form-wrap h2 { font-size: 1.9rem; color: #1e293b; margin-bottom: 8px; }
.auth-subtitle { color: #64748b; margin-bottom: 22px; line-height: 1.6; }
.auth-form { display: grid; gap: 16px; }
.input-group { display: grid; gap: 7px; }
.input-group label { font-size: 0.9rem; font-weight: 600; color: #334155; }
.input-group input { width: 100%; padding: 12px 14px; border-radius: 12px; border: 1px solid #cbd5e1; background: #f8fafc; font-size: 0.96rem; box-sizing: border-box; }
.input-group input:focus { outline: none; border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79,70,229,0.12); background: #fff; }
.auth-btn { padding: 13px 18px; border-radius: 12px; border: none; background: linear-gradient(135deg, #4f46e5 0%, #4338ca 100%); color: #fff; font-weight: 700; font-size: 1rem; cursor: pointer; }
.auth-btn:hover { opacity: 0.95; }
.cc-google-btn { display: flex; align-items: center; justify-content: center; gap: 10px; width: 100%; padding: 12px 16px; border-radius: 12px; border: 1.5px solid #cbd5e1; background: #fff; color: #1e293b; font-weight: 700; font-size: 0.95rem; text-decoration: none; cursor: pointer; transition: background 0.15s ease, border-color 0.15s ease; box-sizing: border-box; }
.cc-google-btn:hover { background: #f8fafc; border-color: #94a3b8; }
.cc-oauth-divider { display: flex; align-items: center; gap: 12px; margin: 16px 0; color: #94a3b8; font-size: 0.76rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; }
.cc-oauth-divider::before, .cc-oauth-divider::after { content: ''; flex: 1; height: 1px; background: #e2e8f0; }
.switch-text { text-align: center; color: #64748b; font-size: 0.92rem; }
.switch-text a { color: #4f46e5; font-weight: 600; }
@media (max-width: 900px) { .auth-card { grid-template-columns: 1fr; } .auth-visual { padding: 36px 28px; } .auth-form-panel { padding: 36px 28px; } }
</style>

<section class="auth-section">
  <div class="auth-card">
    <div class="auth-visual">
      <span class="auth-badge">Secure &amp; Confidential</span>
      <h1>Welcome back to CareConnect</h1>
      <p>Sign in to manage your anonymous posts, read guidance from verified psychologists, and track your counseling sessions privately.</p>
      <ul class="auth-points">
        <li><i class="ri-eye-off-line"></i> Strict anonymous posting protection</li>
        <li><i class="ri-shield-check-line"></i> Verified licensed psychologists</li>
        <li><i class="ri-lock-password-line"></i> Encrypted &amp; CSRF-protected sessions</li>
      </ul>
    </div>

    <div class="auth-form-panel">
      <div class="auth-form-wrap">
        <h2>Login</h2>
        <p class="auth-subtitle">Enter your email and password or continue with your Google (@gmail.com) account.</p>

        <?= render_flashes() ?>

        <a href="<?= e(url('public/google-auth.php?mode=login')) ?>" class="cc-google-btn">
          <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path fill="#EA4335" d="M12 10.2v3.9h5.5c-.2 1.3-1.5 3.9-5.5 3.9-3.3 0-6-2.7-6-6s2.7-6 6-6c1.9 0 3.1.8 3.9 1.5l2.6-2.5C16.8 3.5 14.6 2.5 12 2.5 6.8 2.5 2.5 6.8 2.5 12s4.3 9.5 9.5 9.5c5.5 0 9.1-3.8 9.1-9.2 0-.6-.1-1.1-.2-1.6H12z"/><path fill="#4285F4" d="M21.1 12.3c0-.6-.1-1.1-.2-1.6H12v3.9h5.5c-.3 1.2-1 2.2-2.1 2.9l3.2 2.5c1.9-1.7 2.5-4.3 2.5-7.7z"/><path fill="#FBBC05" d="M6 14.1c-.2-.6-.4-1.3-.4-2.1s.1-1.5.4-2.1L2.7 7.3C2.1 8.7 1.7 10.3 1.7 12s.4 3.3 1 4.7L6 14.1z"/><path fill="#34A853" d="M12 21.5c2.6 0 4.8-.9 6.4-2.4l-3.2-2.5c-.9.6-2 .9-3.2.9-2.5 0-4.6-1.7-5.4-4l-3.3 2.6c1.6 3.2 4.9 5.4 8.7 5.4z"/></svg>
          <span>Continue with Google (@gmail.com)</span>
        </a>
        <div class="cc-oauth-divider"><span>or sign in with email</span></div>

        <form class="auth-form" method="POST" action="<?= e(url('public/login.php')) ?>">
          <?= csrf_field() ?>
          <div class="input-group">
            <label for="email">Email Address</label>
            <input id="email" name="email" type="email" autocomplete="email" placeholder="you@example.com" value="<?= e($emailValue) ?>" required />
          </div>

          <div class="input-group">
            <div style="display:flex;justify-content:space-between;align-items:center;">
              <label for="password">Password</label>
              <a href="<?= e(url('public/forgot-password.php')) ?>" style="font-size:0.82rem;color:#4f46e5;font-weight:600;">Forgot password?</a>
            </div>
            <input id="password" name="password" type="password" autocomplete="current-password" placeholder="Enter your password" required />
          </div>

          <button type="submit" class="auth-btn">Sign In</button>

          <p class="switch-text">
            Don't have an account? <a href="<?= e(url('public/register.php')) ?>">Create Account</a>
          </p>
        </form>
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
