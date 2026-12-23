<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('user');
$uid = (int)$user['id'];
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $firstName = trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $dob = trim($_POST['date_of_birth'] ?? '');
        $gender = trim($_POST['gender'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $emergency = trim($_POST['emergency_contact'] ?? '');
        $bio = trim($_POST['bio'] ?? '');

        if ($firstName === '' || $lastName === '') {
            flash('error', 'First and last name are required.');
            redirect('dashboard/userdash/profile.php');
        }

        if ($phone !== '') {
            $chk = $pdo->prepare('SELECT id FROM users WHERE phone = ? AND id != ?');
            $chk->execute([$phone, $uid]);
            if ($chk->fetch()) {
                flash('error', 'That phone number is already registered to another account.');
                redirect('dashboard/userdash/profile.php');
            }
        }

        $avatarPath = $user['avatar_path'];
        if (!empty($_FILES['avatar']['name'])) {
            $up = handle_upload($_FILES['avatar'], 'avatar');
            if (!$up['ok']) {
                flash('error', $up['error']);
                redirect('dashboard/userdash/profile.php');
            }
            if (!empty($user['avatar_path'])) {
                safe_unlink_upload($user['avatar_path']);
            }
            $avatarPath = $up['path'];
        }

        $stmt = $pdo->prepare(
            'UPDATE users SET first_name = ?, last_name = ?, phone = ?, date_of_birth = ?, gender = ?, address = ?, emergency_contact = ?, bio = ?, avatar_path = ?, updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $firstName, $lastName, $phone !== '' ? $phone : null,
            $dob !== '' ? $dob : null, $gender !== '' ? $gender : null,
            $address !== '' ? $address : null, $emergency !== '' ? $emergency : null,
            $bio !== '' ? $bio : null, $avatarPath, sql_now(), $uid
        ]);
        flash('success', 'Profile updated successfully.');
        redirect('dashboard/userdash/profile.php');
    }

    if ($action === 'submit_verification') {
        $idType = trim($_POST['id_type'] ?? '');
        $idNumber = trim($_POST['id_number'] ?? '');

        if (!in_array($idType, ID_TYPES, true) || $idNumber === '') {
            flash('error', 'Please select a valid ID type and enter your ID number.');
            redirect('dashboard/userdash/profile.php');
        }

        $chk = $pdo->prepare('SELECT id FROM users WHERE id_number = ? AND id != ?');
        $chk->execute([$idNumber, $uid]);
        if ($chk->fetch()) {
            flash('error', 'This ID number is already registered with another account.');
            redirect('dashboard/userdash/profile.php');
        }

        $docPath = $user['id_document_path'];
        if (!empty($_FILES['id_document']['name'])) {
            $up = handle_upload($_FILES['id_document'], 'document');
            if (!$up['ok']) {
                flash('error', $up['error']);
                redirect('dashboard/userdash/profile.php');
            }
            $docPath = $up['path'];
        }

        $pdo->prepare("UPDATE users SET id_type = ?, id_number = ?, id_document_path = ?, verification_status = 'pending', verification_note = NULL, updated_at = ? WHERE id = ?")
            ->execute([$idType, $idNumber, $docPath, sql_now(), $uid]);

        notify_admins('verification', 'Identity Verification Submitted', $user['first_name'] . ' ' . $user['last_name'] . ' submitted ' . $idType . ' for review.', 'admin/admin-view-user.php?id=' . $uid);
        log_audit($uid, 'submit_verification', 'user', $uid, $idType);
        flash('success', 'Identity verification submitted! Admin will review it shortly.');
        redirect('dashboard/userdash/profile.php');
    }
}

// Refresh stats
$stmtPosts = $pdo->prepare('SELECT COUNT(*) FROM posts WHERE user_id = ?');
$stmtPosts->execute([$uid]);
$postCount = (int)$stmtPosts->fetchColumn();

$stmtRep = $pdo->prepare("SELECT COUNT(*) FROM replies r JOIN posts p ON p.id = r.post_id WHERE p.user_id = ? AND r.status = 'published'");
$stmtRep->execute([$uid]);
$replyCount = (int)$stmtRep->fetchColumn();

$stmtAppt = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE user_id = ?');
$stmtAppt->execute([$uid]);
$apptCount = (int)$stmtAppt->fetchColumn();

$pageTitle = 'My Profile';
$activeNav = 'profile';
require __DIR__ . '/../../includes/layouts/user_header.php';
?>
        <div class="page-header">
            <div>
                <h1>My Profile</h1>
                <p>Manage your private personal details &amp; identity verification</p>
            </div>
        </div>

        <div class="profile-card">
            <div class="profile-top">
                <div class="profile-avatar-wrap">
                    <img src="<?= e(avatar_url($user, 150)) ?>" alt="Profile">
                </div>
                <div class="profile-name-wrap">
                    <h2><?= e($user['first_name'] . ' ' . $user['last_name']) ?></h2>
                    <p class="profile-username">@<?= e($user['username']) ?> &bull; <?= e($user['email']) ?></p>
                    <div class="profile-badges">
                        <span class="cc-badge cc-badge-<?= e($user['verification_status']) ?>">
                            <i class="bi bi-shield-check"></i> Verification: <?= e(ucfirst($user['verification_status'])) ?>
                        </span>
                        <span class="badge member"><i class="bi bi-clock"></i> Member since <?= e(format_date($user['created_at'], 'M Y')) ?></span>
                    </div>
                </div>
            </div>
            <div class="profile-stats">
                <div class="stat-box"><span class="stat-num"><?= $postCount ?></span><span class="stat-lbl">Posts</span></div>
                <div class="stat-divider"></div>
                <div class="stat-box"><span class="stat-num"><?= $replyCount ?></span><span class="stat-lbl">Replies</span></div>
                <div class="stat-divider"></div>
                <div class="stat-box"><span class="stat-num"><?= (int)$user['wellness_score'] ?></span><span class="stat-lbl">Wellness Score</span></div>
                <div class="stat-divider"></div>
                <div class="stat-box"><span class="stat-num"><?= $apptCount ?></span><span class="stat-lbl">Appointments</span></div>
            </div>
        </div>

        <div class="cc-form-row" style="align-items:start;">
            <div class="cc-card">
                <h3 style="margin-bottom:16px;"><i class="bi bi-person-lines-fill"></i> Personal Information</h3>
                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_profile">
                    <div class="cc-form-row">
                        <div class="cc-form-group">
                            <label>First Name *</label>
                            <input type="text" name="first_name" value="<?= e($user['first_name']) ?>" required>
                        </div>
                        <div class="cc-form-group">
                            <label>Last Name *</label>
                            <input type="text" name="last_name" value="<?= e($user['last_name']) ?>" required>
                        </div>
                    </div>
                    <div class="cc-form-row">
                        <div class="cc-form-group">
                            <label>Phone Number</label>
                            <input type="text" name="phone" value="<?= e($user['phone']) ?>" placeholder="+977-98XXXXXXXX">
                        </div>
                        <div class="cc-form-group">
                            <label>Date of Birth</label>
                            <input type="date" name="date_of_birth" value="<?= e($user['date_of_birth']) ?>">
                        </div>
                    </div>
                    <div class="cc-form-row">
                        <div class="cc-form-group">
                            <label>Gender</label>
                            <select name="gender">
                                <option value="">Prefer not to say</option>
                                <?php foreach (['Female', 'Male', 'Non-binary', 'Other'] as $g): ?>
                                    <option value="<?= e($g) ?>" <?= $user['gender'] === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cc-form-group">
                            <label>Emergency Contact</label>
                            <input type="text" name="emergency_contact" value="<?= e($user['emergency_contact']) ?>" placeholder="Name / Phone">
                        </div>
                    </div>
                    <div class="cc-form-group">
                        <label>Address</label>
                        <input type="text" name="address" value="<?= e($user['address']) ?>" placeholder="City, District, Nepal">
                    </div>
                    <div class="cc-form-group">
                        <label>Bio (Private)</label>
                        <textarea name="bio" rows="3"><?= e($user['bio']) ?></textarea>
                    </div>
                    <div class="cc-form-group">
                        <label>Profile Avatar (JPG, PNG, WEBP)</label>
                        <input type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp">
                    </div>
                    <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-save"></i> Save Profile</button>
                </form>
            </div>

            <div class="cc-card">
                <h3 style="margin-bottom:10px;"><i class="bi bi-shield-lock"></i> Identity Verification</h3>
                <p style="font-size:0.88rem;color:#64748b;margin-bottom:14px;">
                    Your identity details are kept strictly private and used only by administrators to verify one authentic account per person. Anonymous posts never reveal these details.
                </p>

                <?php if ($user['verification_status'] === 'verified'): ?>
                    <div class="cc-alert cc-alert-success">
                        <i class="bi bi-patch-check-fill"></i>
                        <span>Verified on <?= e(format_date($user['verified_at'])) ?> (<?= e($user['id_type']) ?>). Your posts remain completely anonymous.</span>
                    </div>
                <?php elseif ($user['verification_status'] === 'rejected' && !empty($user['verification_note'])): ?>
                    <div class="cc-alert cc-alert-error">
                        <i class="bi bi-x-circle-fill"></i>
                        <span>Verification rejected: <?= e($user['verification_note']) ?>. Please resubmit below.</span>
                    </div>
                <?php elseif ($user['verification_status'] === 'pending'): ?>
                    <div class="cc-alert cc-alert-warning">
                        <i class="bi bi-hourglass-split"></i>
                        <span>Your <?= e($user['id_type'] ?: 'identity') ?> document is awaiting admin review.</span>
                    </div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="submit_verification">
                    <div class="cc-form-group">
                        <label>ID Type *</label>
                        <select name="id_type" required>
                            <option value="">Select ID type</option>
                            <?php foreach (ID_TYPES as $t): ?>
                                <option value="<?= e($t) ?>" <?= $user['id_type'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="cc-form-group">
                        <label>ID Number *</label>
                        <input type="text" name="id_number" value="<?= e($user['id_number']) ?>" placeholder="Unique document number" required>
                    </div>
                    <div class="cc-form-group">
                        <label>Upload ID Document (JPG, PNG, WEBP, PDF — max 5 MB)</label>
                        <input type="file" name="id_document" accept=".jpg,.jpeg,.png,.webp,.pdf">
                        <?php if (!empty($user['id_document_path'])): ?>
                            <small style="color:#166534;"><i class="bi bi-file-earmark-check"></i> Document on file (protected)</small>
                        <?php endif; ?>
                    </div>
                    <button type="submit" class="cc-btn cc-btn-primary">
                        <i class="bi bi-shield-check"></i> <?= $user['verification_status'] === 'verified' ? 'Update Verification Info' : 'Submit for Verification' ?>
                    </button>
                </form>
            </div>
        </div>
<?php require __DIR__ . '/../../includes/layouts/user_footer.php'; ?>
