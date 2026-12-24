<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_login();
$pdo = db();

// Already approved? Send straight to their portal dashboard!
if (is_account_approved($user)) {
    redirect(dashboard_path_for_role($user['role']));
}

// Allow user / doctor to upload/update ID or license document while waiting
if (is_post()) {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'upload_doc' && in_array($user['role'], ['user', 'psychologist'], true)) {
        $idType = trim((string)($_POST['id_type'] ?? ($user['id_type'] ?? '')));
        $idNumber = trim((string)($_POST['id_number'] ?? ($user['id_number'] ?? '')));
        $docFile = $_FILES['id_document'] ?? null;

        if (!$docFile || ($docFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            flash('error', 'Please choose a JPG, PNG, WEBP, or PDF document to upload.');
        } else {
            $up = handle_upload($docFile, 'document');
            if (!$up['ok']) {
                flash('error', $up['error']);
            } else {
                if (!empty($user['id_document_path'])) {
                    safe_unlink_upload((string)$user['id_document_path']);
                }
                $pdo->prepare("UPDATE users SET id_type = ?, id_number = ?, id_document_path = ?, verification_status = 'pending', updated_at = ? WHERE id = ?")
                    ->execute([
                        $idType !== '' ? $idType : $user['id_type'],
                        $idNumber !== '' ? $idNumber : $user['id_number'],
                        $up['path'],
                        sql_now(),
                        (int)$user['id'],
                    ]);
                notify_admins(
                    'verification',
                    'Updated Verification Document',
                    $user['first_name'] . ' ' . $user['last_name'] . ' (' . $user['email'] . ') uploaded an updated verification document.',
                    $user['role'] === 'psychologist' ? 'admin/admin-view-psychologist.php?id=' . (int)$user['id'] : 'admin/admin-view-user.php?id=' . (int)$user['id']
                );
                flash('success', 'Document uploaded! Super Admin has been notified for review.');
            }
        }
        redirect('public/pending-verification.php');
    }
}

$org = null;
if (!empty($user['organization_id'])) {
    $oStmt = $pdo->prepare('SELECT * FROM organizations WHERE id = ? LIMIT 1');
    $oStmt->execute([(int)$user['organization_id']]);
    $org = $oStmt->fetch();
}

$roleTitle = match ($user['role']) {
    'psychologist' => 'Psychologist Account',
    'org_admin'    => 'Organization Partner Account',
    default        => 'Member Account',
};
$isRejected = ($user['verification_status'] === 'rejected');

$pageTitle = 'Waiting for Verification';
$activeNav = '';
require __DIR__ . '/../includes/layouts/public_header.php';
?>
<section style="padding:125px 20px 70px;min-height:calc(100vh - 200px);background:linear-gradient(135deg,#f8fafc 0%,#eef2ff 100%);display:flex;align-items:center;justify-content:center;">
  <div style="width:100%;max-width:680px;background:#fff;border:1px solid #e2e8f0;border-radius:22px;padding:34px;">
    <?= render_flashes() ?>

    <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:16px;">
      <span style="width:52px;height:52px;border-radius:16px;background:<?= $isRejected ? '#fee2e2' : '#fef3c7' ?>;color:<?= $isRejected ? '#b91c1c' : '#b45309' ?>;display:inline-flex;align-items:center;justify-content:center;font-size:1.6rem;flex-shrink:0;">
        <i class="bi <?= $isRejected ? 'bi-exclamation-triangle-fill' : 'bi-hourglass-split' ?>"></i>
      </span>
      <div style="flex:1;min-width:200px;">
        <span style="display:inline-block;padding:4px 10px;border-radius:999px;background:<?= $isRejected ? '#fee2e2' : '#fef3c7' ?>;color:<?= $isRejected ? '#991b1b' : '#92400e' ?>;font-size:0.74rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;">
          <?= $isRejected ? 'Verification Rejected' : 'Waiting for Verification' ?>
        </span>
        <h1 style="margin:6px 0 2px;font-size:1.55rem;color:#0f172a;">
          <?= $isRejected ? 'Action Required on Your Account' : 'Waiting for Admin Approval' ?>
        </h1>
        <p style="margin:0;color:#64748b;font-size:0.9rem;">Signed in as <strong><?= e($user['email']) ?></strong> &middot; <?= e($roleTitle) ?></p>
      </div>
    </div>

    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;padding:16px 18px;margin-bottom:18px;font-size:0.92rem;color:#334155;line-height:1.65;">
      <?php if ($isRejected): ?>
        <strong>Reason from Reviewer:</strong> <?= e((string)($user['verification_note'] ?: 'Your document could not be verified. Please upload a clearer document below.')) ?>
      <?php else: ?>
        Your registration has been received and our <strong>Super Admin</strong> has been notified. For community safety and one-account-per-identity verification, full dashboard access unlocks immediately after approval. You will also receive an <strong>approval confirmation email</strong> at <strong><?= e($user['email']) ?></strong>.
      <?php endif; ?>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-bottom:20px;font-size:0.86rem;">
      <div style="padding:12px 14px;border:1px solid #e2e8f0;border-radius:12px;">
        <div style="color:#64748b;font-size:0.76rem;font-weight:700;text-transform:uppercase;">Account Holder</div>
        <div style="color:#0f172a;font-weight:700;margin-top:3px;"><?= e($user['first_name'] . ' ' . $user['last_name']) ?></div>
      </div>
      <div style="padding:12px 14px;border:1px solid #e2e8f0;border-radius:12px;">
        <div style="color:#64748b;font-size:0.76rem;font-weight:700;text-transform:uppercase;">Verification Status</div>
        <div style="color:#b45309;font-weight:700;margin-top:3px;"><?= e(ucfirst($user['verification_status'])) ?><?= $org ? ' &middot; Org: ' . e(ucfirst($org['status'])) : '' ?></div>
      </div>
      <?php if ($org): ?>
        <div style="padding:12px 14px;border:1px solid #e2e8f0;border-radius:12px;">
          <div style="color:#64748b;font-size:0.76rem;font-weight:700;text-transform:uppercase;">Organization</div>
          <div style="color:#0f172a;font-weight:700;margin-top:3px;"><?= e($org['name']) ?> (<?= e($org['org_code']) ?>)</div>
        </div>
      <?php endif; ?>
    </div>

    <?php if (in_array($user['role'], ['user', 'psychologist'], true)): ?>
      <form method="POST" enctype="multipart/form-data" style="border:1px solid #e2e8f0;border-radius:14px;padding:16px;margin-bottom:20px;display:grid;gap:10px;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="upload_doc">
        <div style="font-weight:700;color:#0f172a;font-size:0.94rem;"><i class="bi bi-file-earmark-arrow-up"></i> <?= !empty($user['id_document_path']) ? 'Update Verification Document' : 'Upload ID / Credential Document (Speeds Up Approval)' ?></div>
        <?php if ($user['role'] === 'user'): ?>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <select name="id_type" style="padding:9px 11px;border:1px solid #cbd5e1;border-radius:9px;">
              <option value="">ID Type</option>
              <?php foreach (ID_TYPES as $t): ?><option value="<?= e($t) ?>" <?= ($user['id_type'] ?? '') === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
            </select>
            <input type="text" name="id_number" value="<?= e((string)($user['id_number'] ?? '')) ?>" placeholder="ID Number" style="padding:9px 11px;border:1px solid #cbd5e1;border-radius:9px;">
          </div>
        <?php endif; ?>
        <input type="file" name="id_document" accept=".jpg,.jpeg,.png,.webp,.pdf" required style="font-size:0.88rem;">
        <div><button type="submit" style="padding:9px 16px;border-radius:9px;border:none;background:#4f46e5;color:#fff;font-weight:700;cursor:pointer;">Submit Document</button></div>
      </form>
    <?php endif; ?>

    <div style="display:flex;gap:10px;flex-wrap:wrap;justify-content:space-between;align-items:center;">
      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a href="<?= e(url('public/pending-verification.php')) ?>" style="padding:10px 18px;border-radius:10px;background:#4f46e5;color:#fff;font-weight:700;text-decoration:none;font-size:0.9rem;">
          <i class="bi bi-arrow-clockwise"></i> Check Approval Status
        </a>
        <a href="<?= e(url('public/logout.php')) ?>" style="padding:10px 18px;border-radius:10px;border:1px solid #cbd5e1;color:#334155;font-weight:700;text-decoration:none;font-size:0.9rem;">
          <i class="bi bi-box-arrow-right"></i> Logout
        </a>
      </div>
      <a href="tel:1166" style="padding:9px 14px;border-radius:10px;background:#fef2f2;color:#b91c1c;font-weight:700;text-decoration:none;font-size:0.86rem;">
        <i class="bi bi-telephone-fill"></i> Need Urgent Support? Helpline 1166
      </a>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
