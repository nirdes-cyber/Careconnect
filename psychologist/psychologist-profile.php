<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('psychologist');
$pid = (int)$user['id'];
$pdo = db();

if (is_post()) {
    require_csrf();
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $spec = trim($_POST['specialization'] ?? '');
    $qual = trim($_POST['qualification'] ?? '');
    $exp = (int)($_POST['experience_years'] ?? 0);
    $avail = trim($_POST['availability'] ?? '');
    $bio = trim($_POST['bio'] ?? '');
    $license = trim($_POST['license_number'] ?? '');

    if ($firstName === '' || $lastName === '' || $spec === '' || $license === '') {
        flash('error', 'Name, specialization, and license number are required.');
        redirect('psychologist/psychologist-profile.php');
    }
    if ($exp < 0 || $exp > 60) {
        flash('error', 'Years of experience must be between 0 and 60.');
        redirect('psychologist/psychologist-profile.php');
    }
    if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
        flash('error', 'Please enter a valid phone number.');
        redirect('psychologist/psychologist-profile.php');
    }

    // Uniqueness checks for phone & license number
    if ($phone !== '') {
        $chkPhone = $pdo->prepare('SELECT id FROM users WHERE phone = ? AND id != ?');
        $chkPhone->execute([$phone, $pid]);
        if ($chkPhone->fetch()) {
            flash('error', 'This phone number is already used by another account.');
            redirect('psychologist/psychologist-profile.php');
        }
    }
    $chkLic = $pdo->prepare('SELECT id FROM users WHERE license_number = ? AND id != ?');
    $chkLic->execute([$license, $pid]);
    if ($chkLic->fetch()) {
        flash('error', 'This license number is already registered with another account.');
        redirect('psychologist/psychologist-profile.php');
    }

    $docPath = $user['id_document_path'];
    $docChanged = false;
    if (!empty($_FILES['credential_doc']['name'])) {
        $up = handle_upload($_FILES['credential_doc'], 'document');
        if (!$up['ok']) {
            flash('error', $up['error']);
            redirect('psychologist/psychologist-profile.php');
        }
        $docPath = $up['path'];
        $docChanged = true;
    }

    $avatarPath = $user['avatar_path'];
    if (!empty($_FILES['avatar']['name'])) {
        $upAv = handle_upload($_FILES['avatar'], 'avatar');
        if (!$upAv['ok']) {
            flash('error', $upAv['error']);
            redirect('psychologist/psychologist-profile.php');
        }
        $avatarPath = $upAv['path'];
    }

    // SECURITY: If license number or credential doc changes, require admin re-verification!
    $licenseChanged = ($license !== (string)($user['license_number'] ?? ''));
    $needsReverify = ($licenseChanged || $docChanged) && $user['verification_status'] === 'verified';

    if ($needsReverify) {
        $pdo->prepare(
            "UPDATE users SET first_name = ?, last_name = ?, phone = ?, specialization = ?, qualification = ?,
             experience_years = ?, availability = ?, bio = ?, license_number = ?, id_document_path = ?, avatar_path = ?,
             verification_status = 'pending', verified_at = NULL, verified_by = NULL, updated_at = ?
             WHERE id = ?"
        )->execute([
            $firstName, $lastName, $phone !== '' ? $phone : null, $spec, $qual !== '' ? $qual : null,
            $exp > 0 ? $exp : null, $avail !== '' ? $avail : null, $bio !== '' ? $bio : null,
            $license, $docPath, $avatarPath, sql_now(), $pid
        ]);
        notify_admins('verification', 'Psychologist Credential Changed', $firstName . ' ' . $lastName . ' updated license/credentials and requires re-verification.', 'admin/admin-view-psychologist.php?id=' . $pid);
        log_audit($pid, 'credential_change_reverify', 'user', $pid, 'License or document updated; reset to pending');
        flash('warning', 'Profile saved. Because your license/credential changed, Admin re-verification is required.');
    } else {
        $pdo->prepare(
            'UPDATE users SET first_name = ?, last_name = ?, phone = ?, specialization = ?, qualification = ?,
             experience_years = ?, availability = ?, bio = ?, license_number = ?, id_document_path = ?, avatar_path = ?, updated_at = ?
             WHERE id = ?'
        )->execute([
            $firstName, $lastName, $phone !== '' ? $phone : null, $spec, $qual !== '' ? $qual : null,
            $exp > 0 ? $exp : null, $avail !== '' ? $avail : null, $bio !== '' ? $bio : null,
            $license, $docPath, $avatarPath, sql_now(), $pid
        ]);
        flash('success', 'Professional profile updated.');
    }
    redirect('psychologist/psychologist-profile.php');
}

$pageTitle = 'My Profile';
$activeNav = 'profile';
$extraCss = ['css/psychologist/profile.css'];
require __DIR__ . '/../includes/layouts/psych_header.php';
?>
        <div class="page-header">
            <div>
                <h1>Professional Profile</h1>
                <p>Keep your specialization, license, and availability updated for verification</p>
            </div>
        </div>

        <div class="cc-card">
            <div style="display:flex;align-items:center;gap:18px;flex-wrap:wrap;margin-bottom:20px;">
                <img src="<?= e(avatar_url($user, 120)) ?>" alt="Avatar" style="width:88px;height:88px;border-radius:50%;object-fit:cover;">
                <div>
                    <h2 style="margin:0;"><?= e($user['first_name'] . ' ' . $user['last_name']) ?></h2>
                    <p style="margin:4px 0;color:#64748b;"><?= e($user['email']) ?> &bull; License: <?= e($user['license_number']) ?></p>
                    <span class="cc-badge cc-badge-<?= e($user['verification_status']) ?>"><?= e(ucfirst($user['verification_status'])) ?></span>
                </div>
            </div>

            <form method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <div class="cc-form-row">
                    <div class="cc-form-group"><label>First Name *</label><input type="text" name="first_name" value="<?= e($user['first_name']) ?>" required></div>
                    <div class="cc-form-group"><label>Last Name *</label><input type="text" name="last_name" value="<?= e($user['last_name']) ?>" required></div>
                </div>
                <div class="cc-form-row">
                    <div class="cc-form-group"><label>Phone</label><input type="text" name="phone" value="<?= e($user['phone']) ?>"></div>
                    <div class="cc-form-group"><label>License / NMC Number *</label><input type="text" name="license_number" value="<?= e($user['license_number']) ?>" required></div>
                </div>
                <div class="cc-form-row">
                    <div class="cc-form-group"><label>Specialization *</label><input type="text" name="specialization" value="<?= e($user['specialization']) ?>" required></div>
                    <div class="cc-form-group"><label>Qualification</label><input type="text" name="qualification" value="<?= e($user['qualification']) ?>"></div>
                </div>
                <div class="cc-form-row">
                    <div class="cc-form-group"><label>Years of Experience</label><input type="number" min="0" max="60" name="experience_years" value="<?= e($user['experience_years']) ?>"></div>
                    <div class="cc-form-group"><label>Availability</label><input type="text" name="availability" value="<?= e($user['availability']) ?>" placeholder="e.g. Sun–Fri, 10 AM – 5 PM"></div>
                </div>
                <div class="cc-form-group"><label>Professional Bio</label><textarea name="bio" rows="4"><?= e($user['bio']) ?></textarea></div>
                <div class="cc-form-row">
                    <div class="cc-form-group">
                        <label>Credential / License Document (JPG, PNG, WEBP, PDF)</label>
                        <input type="file" name="credential_doc" accept=".jpg,.jpeg,.png,.webp,.pdf">
                        <?php if (!empty($user['id_document_path'])): ?>
                            <small style="color:#166534;"><i class="bi bi-file-earmark-check"></i> Credential document uploaded</small>
                        <?php endif; ?>
                    </div>
                    <div class="cc-form-group">
                        <label>Profile Avatar</label>
                        <input type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp">
                    </div>
                </div>
                <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-save"></i> Save Profile</button>
            </form>
        </div>
<?php require __DIR__ . '/../includes/layouts/psych_footer.php'; ?>
