<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if ($existing = current_user()) {
    redirect_by_role($existing);
}

$pendingSignup = $_SESSION['_google_pending_signup'] ?? null;
if (
    !is_array($pendingSignup)
    || empty($pendingSignup['profile']['sub'])
    || empty($pendingSignup['profile']['email'])
    || (time() - (int)($pendingSignup['created_at'] ?? 0)) > 900
) {
    unset($_SESSION['_google_pending_signup']);
    flash('warning', 'Your Google signup session expired. Please start again.');
    redirect('public/register.php');
}

$profile = $pendingSignup['profile'];
$role = in_array($pendingSignup['role'] ?? 'user', ['user', 'psychologist', 'organization'], true)
    ? (string)$pendingSignup['role']
    : 'user';

$old = [
    'role'           => $role,
    'phone'          => '',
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
        $old[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $chosenRole = in_array($old['role'], ['user', 'psychologist', 'organization'], true) ? $old['role'] : 'user';
    if ($old['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $old['phone'])) {
        flash('error', 'Please enter a valid phone number.');
    } elseif ($chosenRole === 'psychologist' && ($old['license_number'] === '' || $old['specialization'] === '')) {
        flash('error', 'License number and specialization are required for psychologist registration.');
    } elseif ($chosenRole === 'organization' && $old['org_name'] === '') {
        flash('error', 'Organization name is required for partner registration.');
    } else {
        $res = cc_google_process_profile($profile, 'register', $chosenRole, $old);
        if (!$res['ok']) {
            flash('error', $res['error']);
        } else {
            unset($_SESSION['_google_pending_signup']);
            flash('success', 'Account created with Google! Confirmation email sent. Waiting for Super Admin verification.');
            redirect((string)$res['redirect']);
        }
    }
}

$pageTitle = 'Complete Google Registration';
$activeNav = 'register';
require __DIR__ . '/../includes/layouts/public_header.php';
?>
<section style="padding:125px 20px 70px;min-height:calc(100vh - 200px);background:linear-gradient(135deg,#f8fafc 0%,#eef2ff 100%);display:flex;align-items:center;justify-content:center;">
  <div style="max-width:560px;width:100%;background:#fff;border-radius:24px;padding:34px;border:1px solid #e2e8f0;">
    <span style="display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:999px;background:#eef2ff;color:#4338ca;font-size:0.78rem;font-weight:700;margin-bottom:12px;">
      <i class="bi bi-google"></i> Verified Gmail: <?= e((string)$profile['email']) ?>
    </span>
    <h1 style="margin:0 0 8px;font-size:1.55rem;color:#0f172a;">Complete Your Account Details</h1>
    <p style="margin:0 0 18px;color:#64748b;font-size:0.93rem;">Add the remaining role details below so the Super Administrator can review and approve your account.</p>

    <?= render_flashes() ?>

    <form method="POST" style="display:grid;gap:14px;">
      <?= csrf_field() ?>
      <div style="display:grid;gap:6px;">
        <label for="gc_role" style="font-weight:600;font-size:0.86rem;color:#334155;">Registering As *</label>
        <select id="gc_role" name="role" style="padding:11px 13px;border-radius:10px;border:1px solid #cbd5e1;background:#f8fafc;">
          <option value="user" <?= $old['role'] === 'user' ? 'selected' : '' ?>>User (Seeking Support)</option>
          <option value="psychologist" <?= $old['role'] === 'psychologist' ? 'selected' : '' ?>>Psychologist (Licensed Professional)</option>
          <option value="organization" <?= $old['role'] === 'organization' ? 'selected' : '' ?>>Partner Organization (Hospital / Clinic / School / NGO)</option>
        </select>
      </div>

      <div style="display:grid;gap:6px;">
        <label for="gc_phone" style="font-weight:600;font-size:0.86rem;color:#334155;">Phone Number (optional)</label>
        <input id="gc_phone" name="phone" type="text" placeholder="+977-98XXXXXXXX" value="<?= e($old['phone']) ?>" style="padding:11px 13px;border-radius:10px;border:1px solid #cbd5e1;background:#f8fafc;">
      </div>

      <div id="gcPsychFields" style="display:none;gap:12px;padding:14px;border-radius:14px;background:#f8fafc;border:1px solid #e2e8f0;">
        <div style="display:grid;gap:6px;">
          <label for="gc_lic" style="font-weight:600;font-size:0.86rem;color:#334155;">License / NMC Number *</label>
          <input id="gc_lic" name="license_number" type="text" value="<?= e($old['license_number']) ?>" placeholder="e.g. NMC-2026-0789" style="padding:10px 12px;border-radius:10px;border:1px solid #cbd5e1;background:#fff;">
        </div>
        <div style="display:grid;gap:6px;">
          <label for="gc_spec" style="font-weight:600;font-size:0.86rem;color:#334155;">Specialization *</label>
          <input id="gc_spec" name="specialization" type="text" value="<?= e($old['specialization']) ?>" placeholder="e.g. Clinical Psychology" style="padding:10px 12px;border-radius:10px;border:1px solid #cbd5e1;background:#fff;">
        </div>
        <div style="display:grid;gap:6px;">
          <label for="gc_qual" style="font-weight:600;font-size:0.86rem;color:#334155;">Qualification</label>
          <input id="gc_qual" name="qualification" type="text" value="<?= e($old['qualification']) ?>" placeholder="e.g. M.Sc. Clinical Psychology" style="padding:10px 12px;border-radius:10px;border:1px solid #cbd5e1;background:#fff;">
        </div>
      </div>

      <div id="gcOrgFields" style="display:none;gap:12px;padding:14px;border-radius:14px;background:#f8fafc;border:1px solid #e2e8f0;">
        <div style="display:grid;gap:6px;">
          <label for="gc_org_name" style="font-weight:600;font-size:0.86rem;color:#334155;">Organization Name *</label>
          <input id="gc_org_name" name="org_name" type="text" value="<?= e($old['org_name']) ?>" placeholder="e.g. Lumbini Wellness Center" style="padding:10px 12px;border-radius:10px;border:1px solid #cbd5e1;background:#fff;">
        </div>
        <div style="display:grid;gap:6px;">
          <label for="gc_org_type" style="font-weight:600;font-size:0.86rem;color:#334155;">Organization Type *</label>
          <select id="gc_org_type" name="org_type" style="padding:10px 12px;border-radius:10px;border:1px solid #cbd5e1;background:#fff;">
            <?php foreach (['hospital','clinic','school','government','ngo','other'] as $ot): ?>
              <option value="<?= e($ot) ?>" <?= $old['org_type'] === $ot ? 'selected' : '' ?>><?= e(ucfirst($ot)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div style="display:grid;gap:6px;">
          <label for="gc_org_loc" style="font-weight:600;font-size:0.86rem;color:#334155;">City / Address</label>
          <input id="gc_org_loc" name="org_location" type="text" value="<?= e($old['org_location']) ?>" placeholder="e.g. Kathmandu, Nepal" style="padding:10px 12px;border-radius:10px;border:1px solid #cbd5e1;background:#fff;">
        </div>
      </div>

      <button type="submit" style="padding:13px 18px;border-radius:12px;border:none;background:#4f46e5;color:#fff;font-weight:700;font-size:0.98rem;cursor:pointer;">Finish &amp; Submit for Approval</button>
    </form>
  </div>
</section>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const r = document.getElementById('gc_role');
    const pb = document.getElementById('gcPsychFields');
    const ob = document.getElementById('gcOrgFields');
    const lic = document.getElementById('gc_lic');
    const spec = document.getElementById('gc_spec');
    const orgN = document.getElementById('gc_org_name');
    function sync() {
        const v = r.value;
        pb.style.display = v === 'psychologist' ? 'grid' : 'none';
        ob.style.display = v === 'organization' ? 'grid' : 'none';
        lic.required = v === 'psychologist';
        spec.required = v === 'psychologist';
        orgN.required = v === 'organization';
    }
    r.addEventListener('change', sync);
    sync();
});
</script>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
