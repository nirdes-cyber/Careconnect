<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('org_admin');
$pdo = db();

$orgId = (int)($user['organization_id'] ?? 0);
$orgStmt = $pdo->prepare('SELECT * FROM organizations WHERE id = ? LIMIT 1');
$orgStmt->execute([$orgId]);
$org = $orgStmt->fetch();

if (!$org || $org['status'] !== 'active') {
    flash('error', 'Your organization is inactive or suspended.');
    logout_user();
    redirect('public/login.php');
}

if (is_post()) {
    require_csrf();
    handle_2fa_post($user, 'org/org-profile.php');
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'update_profile') {
        $tagline = mb_substr(trim((string)($_POST['tagline'] ?? '')), 0, 180);
        $description = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 3000);
        $services = mb_substr(trim((string)($_POST['services'] ?? '')), 0, 500);
        $hours = mb_substr(trim((string)($_POST['operating_hours'] ?? '')), 0, 180);
        $location = mb_substr(trim((string)($_POST['location'] ?? '')), 0, 180);
        $email = trim((string)($_POST['contact_email'] ?? ''));
        $phone = mb_substr(trim((string)($_POST['contact_phone'] ?? '')), 0, 30);
        $emergency = mb_substr(trim((string)($_POST['emergency_phone'] ?? '')), 0, 40);
        $website = trim((string)($_POST['website'] ?? ''));
        $isPublic = isset($_POST['is_public']) ? 1 : 0;

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Please enter a valid contact email.');
        } elseif ($website !== '' && safe_external_url($website) === null) {
            flash('error', 'Website must start with https:// or http://.');
        } else {
            $logoPath = $org['logo_path'] ?? null;
            if (!empty($_FILES['logo']['name'])) {
                $up = handle_upload($_FILES['logo'], 'avatar');
                if (!$up['ok']) {
                    flash('error', $up['error']);
                    redirect('org/org-profile.php');
                }
                if (!empty($org['logo_path'])) {
                    safe_unlink_upload((string)$org['logo_path']);
                }
                $logoPath = $up['path'];
            }

            $pdo->prepare(
                'UPDATE organizations SET tagline = ?, description = ?, services = ?, operating_hours = ?, location = ?,
                 contact_email = ?, contact_phone = ?, emergency_phone = ?, website = ?, is_public = ?, logo_path = ?, updated_at = ?
                 WHERE id = ?'
            )->execute([
                $tagline !== '' ? $tagline : null,
                $description !== '' ? $description : null,
                $services !== '' ? $services : null,
                $hours !== '' ? $hours : null,
                $location !== '' ? $location : null,
                $email !== '' ? $email : null,
                $phone !== '' ? $phone : null,
                $emergency !== '' ? $emergency : null,
                $website !== '' ? $website : null,
                $isPublic,
                $logoPath,
                sql_now(),
                $orgId,
            ]);
            log_audit((int)$user['id'], 'org_update_profile', 'organization', $orgId, "Updated public profile for {$org['name']}");
            flash('success', 'Organization profile updated successfully.');
        }
        redirect('org/org-profile.php');
    }

    if ($action === 'password') {
        $cur = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $conf = (string)($_POST['confirm_password'] ?? '');
        if (!password_verify($cur, (string)$user['password_hash'])) {
            flash('error', 'Current password is incorrect.');
        } elseif (($pwErr = validate_strong_password($new)) !== null) {
            flash('error', $pwErr);
        } elseif ($new !== $conf) {
            flash('error', 'New passwords do not match.');
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), sql_now(), (int)$user['id']]);
            if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            log_audit((int)$user['id'], 'change_password', 'user', (int)$user['id'], 'Org admin changed password');
            flash('success', 'Password updated.');
        }
        redirect('org/org-profile.php');
    }
}

$pageTitle = 'Org Profile & Security';
$activeNav = 'profile';
require __DIR__ . '/../includes/layouts/org_header.php';
?>
        <section class="cc-welcome-strip psych">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-building-gear"></i> <?= e($org['org_code']) ?></span>
                <h1>Public Profile &amp; Security</h1>
                <p>Customize how users discover <?= e($org['name']) ?> in the Verified Partner Centers directory and protect your admin account with 2FA.</p>
            </div>
            <div class="cc-welcome-right">
                <a href="<?= e(url('public/organization.php?code=' . rawurlencode($org['org_code']))) ?>" target="_blank" rel="noopener" class="cc-btn cc-btn-primary"><i class="bi bi-box-arrow-up-right"></i> View Public Page</a>
            </div>
        </section>

        <?= render_language_card() ?>
        <?= render_2fa_card($user, url('org/org-profile.php')) ?>

        <div class="cc-card" style="margin-bottom:20px;">
            <div class="cc-card-header"><h3><i class="bi bi-globe"></i> Public Center Showcase</h3></div>
            <form method="POST" enctype="multipart/form-data" style="display:grid;gap:12px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_profile">
                <div class="cc-form-row">
                    <div class="cc-form-group" style="margin:0;"><label>Tagline</label><input type="text" name="tagline" maxlength="180" value="<?= e((string)($org['tagline'] ?? '')) ?>" placeholder="Compassionate Mental Wellness Care"></div>
                    <div class="cc-form-group" style="margin:0;"><label>Location / Address</label><input type="text" name="location" maxlength="180" value="<?= e((string)($org['location'] ?? '')) ?>"></div>
                </div>
                <div class="cc-form-group" style="margin:0;">
                    <label>About Your Organization</label>
                    <textarea name="description" rows="4" maxlength="3000" placeholder="Share your mission, departments, and how patients can reach you confidentially..."><?= e((string)($org['description'] ?? '')) ?></textarea>
                </div>
                <div class="cc-form-group" style="margin:0;">
                    <label>Services / Departments (comma-separated)</label>
                    <input type="text" name="services" maxlength="500" value="<?= e((string)($org['services'] ?? '')) ?>" placeholder="Anxiety Counseling, Youth Stress Clinic, Family Therapy">
                </div>
                <div class="cc-form-row">
                    <div class="cc-form-group" style="margin:0;"><label>Operating Hours</label><input type="text" name="operating_hours" maxlength="180" value="<?= e((string)($org['operating_hours'] ?? '')) ?>" placeholder="Sun–Fri, 9:00 AM – 5:00 PM"></div>
                    <div class="cc-form-group" style="margin:0;"><label>Website (https://...)</label><input type="url" name="website" maxlength="255" value="<?= e((string)($org['website'] ?? '')) ?>" placeholder="https://example.org"></div>
                </div>
                <div class="cc-form-row">
                    <div class="cc-form-group" style="margin:0;"><label>Public Email</label><input type="email" name="contact_email" value="<?= e((string)($org['contact_email'] ?? '')) ?>"></div>
                    <div class="cc-form-group" style="margin:0;"><label>Phone</label><input type="text" name="contact_phone" value="<?= e((string)($org['contact_phone'] ?? '')) ?>"></div>
                </div>
                <div class="cc-form-row">
                    <div class="cc-form-group" style="margin:0;"><label>Urgent / Helpline Phone</label><input type="text" name="emergency_phone" value="<?= e((string)($org['emergency_phone'] ?? '')) ?>" placeholder="1166"></div>
                    <div class="cc-form-group" style="margin:0;"><label>Organization Logo (JPG/PNG/WEBP, max 5MB)</label><input type="file" name="logo" accept="image/jpeg,image/png,image/webp"></div>
                </div>
                <label style="display:flex;align-items:center;gap:10px;font-weight:600;padding:8px 0;">
                    <input type="checkbox" name="is_public" value="1" <?= !empty($org['is_public']) ? 'checked' : '' ?>>
                    Show <?= e($org['name']) ?> publicly in the CareConnect Partner Centers Directory
                </label>
                <div><button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-save"></i> Save Public Profile</button></div>
            </form>
        </div>

        <div class="cc-card">
            <div class="cc-card-header"><h3><i class="bi bi-key"></i> Change Org Admin Password</h3></div>
            <form method="POST" style="display:grid;gap:12px;max-width:480px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="password">
                <div class="cc-form-group" style="margin:0;"><label>Current Password *</label><input type="password" name="current_password" required></div>
                <div class="cc-form-group" style="margin:0;"><label>New Password *</label><input type="password" name="new_password" minlength="8" required></div>
                <div class="cc-form-group" style="margin:0;"><label>Confirm Password *</label><input type="password" name="confirm_password" minlength="8" required></div>
                <div><button type="submit" class="cc-btn cc-btn-primary">Update Password</button></div>
            </form>
        </div>
<?php require __DIR__ . '/../includes/layouts/org_footer.php'; ?>
