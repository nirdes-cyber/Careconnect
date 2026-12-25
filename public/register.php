<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if ($existing = current_user()) {
    redirect_by_role($existing);
}

$old = [
    'first_name'     => '',
    'last_name'      => '',
    'email'          => '',
    'phone'          => '',
    'role'           => 'user',
    'id_type'        => '',
    'id_number'      => '',
    'license_number' => '',
    'specialization' => '',
    'qualification'  => '',
    'org_name'       => '',
    'org_type'       => 'hospital',
    'org_location'   => '',
];

if (is_post()) {
    require_csrf();
    foreach (array_keys($old) as $k) {
        $old[$k] = trim($_POST[$k] ?? '');
    }
    if (honeypot_triggered()) {
        app_log('warning', 'Bot honeypot triggered on register.php');
        flash('error', 'Request could not be processed.');
    } else {
        $rl = cc_rate_limit_hit('register_ip', client_ip(), RATE_LIMIT_REGISTER_MAX, 900);
        if (!$rl['allowed']) {
            cc_send_429($rl['retry_after']);
            flash('error', 'Too many registration attempts from this IP. Please wait before trying again.');
        } else {
            $docFile = $_FILES['id_document'] ?? null;
            $res = register_account($_POST, $docFile);
            if ($res['ok']) {
                $loginRes = attempt_login($_POST['email'] ?? '', $_POST['password'] ?? '');
                if ($loginRes['ok']) {
                    flash('success', 'Account created! Confirmation email sent. Waiting for Super Admin verification before full dashboard access.');
                    redirect('public/pending-verification.php');
                }
                flash('success', 'Account created! Please log in to check your verification status.');
                redirect('public/login.php');
            } else {
                flash('error', $res['error']);
            }
        }
    }
}

$pageTitle = 'Register';
$activeNav = 'register';
require __DIR__ . '/../includes/layouts/public_header.php';
?>
<style>
.auth-section { padding: 125px 20px 60px; background: linear-gradient(135deg, #f8fafc 0%, #eef2ff 100%); }
.auth-card { max-width: 1150px; margin: 0 auto; background: #fff; border-radius: 28px; overflow: hidden; box-shadow: 0 25px 60px rgba(79,70,229,0.12); display: grid; grid-template-columns: 0.92fr 1.08fr; }
.auth-visual { background: linear-gradient(135deg, #4f46e5 0%, #312e81 100%); color: #fff; padding: 52px 42px; display: flex; flex-direction: column; justify-content: center; }
.auth-badge { display: inline-block; align-self: flex-start; padding: 8px 16px; border-radius: 999px; background: rgba(255,255,255,0.14); border: 1px solid rgba(255,255,255,0.22); font-size: 0.78rem; letter-spacing: 0.06em; text-transform: uppercase; margin-bottom: 18px; }
.auth-visual h1 { font-size: clamp(1.9rem, 3.5vw, 2.6rem); line-height: 1.2; margin-bottom: 16px; font-weight: 800; color: #fff; }
.auth-visual p { font-size: 0.98rem; line-height: 1.75; color: rgba(255,255,255,0.85); margin-bottom: 24px; }
.auth-points { display: grid; gap: 12px; list-style: none; padding: 0; margin: 0; }
.auth-points li { display: flex; align-items: center; gap: 12px; color: rgba(255,255,255,0.95); font-size: 0.95rem; }
.auth-points i { width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center; border-radius: 50%; background: rgba(255,255,255,0.14); flex-shrink: 0; }
.auth-form-panel { padding: 44px 42px; }
.auth-form-wrap h2 { font-size: 1.85rem; color: #1e293b; margin-bottom: 6px; }
.auth-subtitle { color: #64748b; margin-bottom: 20px; font-size: 0.94rem; }
.auth-form { display: grid; gap: 14px; }
.input-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.input-group { display: grid; gap: 6px; }
.input-group label { font-size: 0.86rem; font-weight: 600; color: #334155; }
.input-group input, .input-group select { width: 100%; padding: 11px 13px; border-radius: 10px; border: 1px solid #cbd5e1; background: #f8fafc; font-size: 0.94rem; box-sizing: border-box; font-family: inherit; }
.input-group input:focus, .input-group select:focus { outline: none; border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79,70,229,0.12); background: #fff; }
.auth-btn { padding: 13px 18px; border-radius: 12px; border: none; background: linear-gradient(135deg, #4f46e5 0%, #4338ca 100%); color: #fff; font-weight: 700; font-size: 1rem; cursor: pointer; margin-top: 4px; }
.cc-google-btn { display: flex; align-items: center; justify-content: center; gap: 10px; width: 100%; padding: 12px 16px; border-radius: 12px; border: 1.5px solid #cbd5e1; background: #fff; color: #1e293b; font-weight: 700; font-size: 0.94rem; text-decoration: none; cursor: pointer; transition: background 0.15s ease, border-color 0.15s ease; box-sizing: border-box; }
.cc-google-btn:hover { background: #f8fafc; border-color: #94a3b8; }
.cc-oauth-divider { display: flex; align-items: center; gap: 12px; margin: 14px 0; color: #94a3b8; font-size: 0.75rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; }
.cc-oauth-divider::before, .cc-oauth-divider::after { content: ''; flex: 1; height: 1px; background: #e2e8f0; }
.cc-gmail-note { font-size: 0.76rem; color: #4f46e5; font-weight: 600; margin-top: 2px; }
.switch-text { text-align: center; color: #64748b; font-size: 0.9rem; }
.switch-text a { color: #4f46e5; font-weight: 600; }
@media (max-width: 900px) { .auth-card { grid-template-columns: 1fr; } .input-row { grid-template-columns: 1fr; } .auth-form-panel { padding: 32px 24px; } }
</style>

<main class="auth-section">
  <div class="auth-card">
    <div class="auth-visual">
      <span class="auth-badge">Verified &amp; Anonymous</span>
      <h1>Create your CareConnect account</h1>
      <p>
        We verify real identities to keep the community safe — one account per person —
        while strictly separating your personal details from every anonymous post you create.
      </p>
      <ul class="auth-points">
        <li><i class="ri-shield-check-line"></i> Private identity verification (Admin-only review)</li>
        <li><i class="ri-eye-off-line"></i> Unique anonymous post codes hide your identity</li>
        <li><i class="ri-mental-health-line"></i> Licensed psychologists manually verified</li>
        <li><i class="ri-file-lock-line"></i> Documents protected from public access</li>
      </ul>
    </div>

    <div class="auth-form-panel">
      <div class="auth-form-wrap">
        <h2>Register</h2>
        <p class="auth-subtitle">Join as a support seeker, licensed psychologist, or partner organization using a verified <strong>@gmail.com</strong> account.</p>

        <?= render_flashes() ?>

        <a href="<?= e(url('public/google-auth.php?mode=register&role=' . urlencode($old['role']))) ?>" id="googleRegisterBtn" class="cc-google-btn">
          <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path fill="#EA4335" d="M12 10.2v3.9h5.5c-.2 1.3-1.5 3.9-5.5 3.9-3.3 0-6-2.7-6-6s2.7-6 6-6c1.9 0 3.1.8 3.9 1.5l2.6-2.5C16.8 3.5 14.6 2.5 12 2.5 6.8 2.5 2.5 6.8 2.5 12s4.3 9.5 9.5 9.5c5.5 0 9.1-3.8 9.1-9.2 0-.6-.1-1.1-.2-1.6H12z"/><path fill="#4285F4" d="M21.1 12.3c0-.6-.1-1.1-.2-1.6H12v3.9h5.5c-.3 1.2-1 2.2-2.1 2.9l3.2 2.5c1.9-1.7 2.5-4.3 2.5-7.7z"/><path fill="#FBBC05" d="M6 14.1c-.2-.6-.4-1.3-.4-2.1s.1-1.5.4-2.1L2.7 7.3C2.1 8.7 1.7 10.3 1.7 12s.4 3.3 1 4.7L6 14.1z"/><path fill="#34A853" d="M12 21.5c2.6 0 4.8-.9 6.4-2.4l-3.2-2.5c-.9.6-2 .9-3.2.9-2.5 0-4.6-1.7-5.4-4l-3.3 2.6c1.6 3.2 4.9 5.4 8.7 5.4z"/></svg>
          <span>Create Account with Google (@gmail.com)</span>
        </a>
        <div class="cc-oauth-divider"><span>or register with Gmail &amp; password</span></div>

        <form class="auth-form" method="POST" action="<?= e(url('public/register.php')) ?>" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <?= honeypot_field() ?>

          <div class="input-row">
            <div class="input-group">
              <label for="first_name">First Name *</label>
              <input id="first_name" name="first_name" type="text" placeholder="Enter first name" value="<?= e($old['first_name']) ?>" required />
            </div>
            <div class="input-group">
              <label for="last_name">Last Name *</label>
              <input id="last_name" name="last_name" type="text" placeholder="Enter last name" value="<?= e($old['last_name']) ?>" required />
            </div>
          </div>

          <div class="input-row">
            <div class="input-group">
              <label for="email">Gmail Address * (@gmail.com only)</label>
              <input id="email" name="email" type="email" placeholder="yourname@gmail.com" pattern="^[a-zA-Z0-9._%+\-]+@gmail\.com$" title="Please use a valid @gmail.com address" value="<?= e($old['email']) ?>" required />
              <span class="cc-gmail-note"><i class="bi bi-envelope-check"></i> Only @gmail.com addresses accepted</span>
            </div>
            <div class="input-group">
              <label for="phone">Phone Number</label>
              <input id="phone" name="phone" type="text" placeholder="+977-98XXXXXXXX" value="<?= e($old['phone']) ?>" />
            </div>
          </div>

          <div class="input-group">
            <label for="role">I am registering as *</label>
            <select id="role" name="role" required>
              <option value="user" <?= !in_array($old['role'], ['psychologist','organization'], true) ? 'selected' : '' ?>>User (Seeking Support)</option>
              <option value="psychologist" <?= $old['role'] === 'psychologist' ? 'selected' : '' ?>>Psychologist (Licensed Professional)</option>
              <option value="organization" <?= $old['role'] === 'organization' ? 'selected' : '' ?>>Partner Organization (Hospital / Clinic / School / NGO)</option>
            </select>
          </div>

          <!-- User Identity Verification Box -->
          <div class="cc-conditional-box" id="userVerifyBox">
            <h4><i class="bi bi-shield-check"></i> Identity Verification (Optional now, private to Admin)</h4>
            <div class="input-row">
              <div class="input-group">
                <label for="id_type">ID Type</label>
                <select id="id_type" name="id_type">
                  <option value="">Select ID type</option>
                  <?php foreach (ID_TYPES as $idType): ?>
                    <option value="<?= e($idType) ?>" <?= $old['id_type'] === $idType ? 'selected' : '' ?>><?= e($idType) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="input-group">
                <label for="id_number">ID Number</label>
                <input id="id_number" name="id_number" type="text" placeholder="e.g. 56-01-75-12345" value="<?= e($old['id_number']) ?>" />
              </div>
            </div>
            <div class="input-group">
              <label for="id_document_user">ID Document (JPG, PNG, WEBP, or PDF — max 5 MB)</label>
              <input id="id_document_user" name="id_document" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" />
            </div>
          </div>

          <!-- Psychologist Credential Box -->
          <div class="cc-conditional-box" id="psychVerifyBox" style="display:none;">
            <h4><i class="bi bi-person-badge"></i> Psychologist License &amp; Credentials</h4>
            <div class="input-row">
              <div class="input-group">
                <label for="license_number">License / NMC Number *</label>
                <input id="license_number" name="license_number" type="text" placeholder="e.g. NMC-2024-0789" value="<?= e($old['license_number']) ?>" />
              </div>
              <div class="input-group">
                <label for="specialization">Specialization *</label>
                <input id="specialization" name="specialization" type="text" placeholder="e.g. Clinical Psychology" value="<?= e($old['specialization']) ?>" />
              </div>
            </div>
            <div class="input-group">
              <label for="qualification">Qualification</label>
              <input id="qualification" name="qualification" type="text" placeholder="e.g. M.Sc. Clinical Psychology" value="<?= e($old['qualification']) ?>" />
            </div>
            <div class="input-group">
              <label for="id_document_psych">License / Credential Document (JPG, PNG, WEBP, PDF)</label>
              <input id="id_document_psych" name="id_document" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" disabled />
            </div>
          </div>

          <!-- Partner Organization Box -->
          <div class="cc-conditional-box" id="orgVerifyBox" style="display:none;">
            <h4><i class="bi bi-buildings"></i> Partner Organization Details</h4>
            <div class="input-row">
              <div class="input-group">
                <label for="org_name">Organization Name *</label>
                <input id="org_name" name="org_name" type="text" placeholder="e.g. Lumbini Mental Wellness Center" value="<?= e($old['org_name']) ?>" />
              </div>
              <div class="input-group">
                <label for="org_type">Organization Type *</label>
                <select id="org_type" name="org_type">
                  <?php foreach (['hospital','clinic','school','government','ngo','other'] as $ot): ?>
                    <option value="<?= e($ot) ?>" <?= $old['org_type'] === $ot ? 'selected' : '' ?>><?= e(ucfirst($ot)) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="input-group">
              <label for="org_location">City / Address</label>
              <input id="org_location" name="org_location" type="text" placeholder="e.g. Ghorahi, Dang, Nepal" value="<?= e($old['org_location']) ?>" />
            </div>
          </div>

          <div class="input-row">
            <div class="input-group">
              <label for="password">Password * (min 8 chars, letters + numbers)</label>
              <input id="password" name="password" type="password" autocomplete="new-password" placeholder="Create strong password" minlength="8" required />
            </div>
            <div class="input-group">
              <label for="confirm_password">Confirm Password *</label>
              <input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" placeholder="Repeat password" minlength="8" required />
            </div>
          </div>

          <p class="cc-role-note">
            By registering, you agree to our <a href="<?= e(url('public/terms.php')) ?>" style="color:#4f46e5;">Terms</a> and <a href="<?= e(url('public/privacy.php')) ?>" style="color:#4f46e5;">Privacy Policy</a>.
          </p>

          <button type="submit" class="auth-btn">Create Account</button>

          <p class="switch-text">
            Already have an account? <a href="<?= e(url('public/login.php')) ?>">Login</a>
          </p>
        </form>
      </div>
    </div>
  </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const roleSelect = document.getElementById('role');
    const userBox = document.getElementById('userVerifyBox');
    const psychBox = document.getElementById('psychVerifyBox');
    const orgBox = document.getElementById('orgVerifyBox');
    const userFile = document.getElementById('id_document_user');
    const psychFile = document.getElementById('id_document_psych');
    const licInput = document.getElementById('license_number');
    const specInput = document.getElementById('specialization');
    const orgNameInput = document.getElementById('org_name');
    const googleRegBtn = document.getElementById('googleRegisterBtn');
    const googleBaseHref = googleRegBtn ? googleRegBtn.getAttribute('href').split('?')[0] : '';

    function syncRole() {
        const val = roleSelect.value;
        const isPsych = val === 'psychologist';
        const isOrg = val === 'organization';
        userBox.style.display = (!isPsych && !isOrg) ? 'grid' : 'none';
        psychBox.style.display = isPsych ? 'grid' : 'none';
        orgBox.style.display = isOrg ? 'grid' : 'none';
        userFile.disabled = (isPsych || isOrg);
        psychFile.disabled = !isPsych;
        licInput.required = isPsych;
        specInput.required = isPsych;
        orgNameInput.required = isOrg;
        if (googleRegBtn && googleBaseHref) {
            googleRegBtn.setAttribute('href', googleBaseHref + '?mode=register&role=' + encodeURIComponent(val));
        }
    }
    roleSelect.addEventListener('change', syncRole);
    syncRole();
});
</script>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
