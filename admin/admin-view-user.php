<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = db();

$uid = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'user' LIMIT 1");
$stmt->execute([$uid]);
$target = $stmt->fetch();
if (!$target) {
    flash('error', 'User not found.');
    redirect('admin/admin-users.php');
}

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $note = trim($_POST['verification_note'] ?? '');

    if ($action === 'verify') {
        $pdo->prepare("UPDATE users SET verification_status = 'verified', status = 'active', verified_at = ?, verified_by = ?, verification_note = ?, updated_at = ? WHERE id = ?")
            ->execute([sql_now(), (int)$admin['id'], $note !== '' ? $note : null, sql_now(), $uid]);
        create_notification($uid, 'verification', 'Identity Verified!', 'Your account identity verification has been approved by Admin.', 'dashboard/userdash/user-dashboard.php');
        cc_send_approval_email((string)$target['email'], $target['first_name'] . ' ' . $target['last_name'], 'Member', $note);
        log_audit((int)$admin['id'], 'verify_user', 'user', $uid, 'Approved ID verification');
        flash('success', 'User verified successfully! ' . cc_mail_status_note());
    } elseif ($action === 'reject') {
        $reason = $note !== '' ? $note : 'Document unclear or invalid.';
        $pdo->prepare("UPDATE users SET verification_status = 'rejected', verification_note = ?, updated_at = ? WHERE id = ?")
            ->execute([$reason, sql_now(), $uid]);
        create_notification($uid, 'verification', 'Verification Needs Attention', 'Your ID verification was rejected: ' . $reason, 'dashboard/userdash/profile.php');
        cc_send_rejection_email((string)$target['email'], $target['first_name'] . ' ' . $target['last_name'], 'Member', $reason);
        log_audit((int)$admin['id'], 'reject_user_verification', 'user', $uid, $note);
        flash('warning', 'Verification rejected and user notified. ' . cc_mail_status_note());
    } elseif ($action === 'toggle_status') {
        $newStatus = $target['status'] === 'suspended' ? 'active' : 'suspended';
        $pdo->prepare('UPDATE users SET status = ?, updated_at = ? WHERE id = ?')->execute([$newStatus, sql_now(), $uid]);
        log_audit((int)$admin['id'], $newStatus === 'suspended' ? 'suspend_user' : 'activate_user', 'user', $uid, null);
        flash('success', 'User status updated to ' . $newStatus . '.');
    } elseif ($action === 'delete') {
        safe_unlink_upload($target['avatar_path'] ?? null);
        safe_unlink_upload($target['id_document_path'] ?? null);
        $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'user'")->execute([$uid]);
        log_audit((int)$admin['id'], 'delete_user', 'user', $uid, $target['email'] . ' and files');
        flash('success', 'User deleted.');
        redirect('admin/admin-users.php');
    }
    redirect('admin/admin-view-user.php?id=' . $uid);
}

$stmtPosts = $pdo->prepare('SELECT * FROM posts WHERE user_id = ? ORDER BY created_at DESC LIMIT 10');
$stmtPosts->execute([$uid]);
$posts = $stmtPosts->fetchAll();

$stmtAppts = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE user_id = ?');
$stmtAppts->execute([$uid]);
$apptCount = (int)$stmtAppts->fetchColumn();

$user = $admin;
$pageTitle = 'View User';
$activeNav = 'users';
$extraCss = ['css/admin/admin-view-user.css'];
require __DIR__ . '/../includes/layouts/admin_header.php';
?>
        <div class="back-section">
            <a href="<?= e(url('admin/admin-users.php')) ?>" class="back-link"><i class="bi bi-arrow-left"></i> Back to Users</a>
        </div>

        <div class="cc-card">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:18px;flex-wrap:wrap;">
                <div style="display:flex;align-items:center;gap:16px;">
                    <img src="<?= e(avatar_url($target, 120)) ?>" alt="<?= e($target['first_name']) ?>" style="width:82px;height:82px;border-radius:50%;object-fit:cover;">
                    <div>
                        <h1 style="margin:0;"><?= e($target['first_name'] . ' ' . $target['last_name']) ?></h1>
                        <p style="margin:4px 0;color:#64748b;">@<?= e($target['username']) ?> &bull; <?= e($target['email']) ?></p>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <span class="cc-badge cc-badge-<?= e($target['status']) ?>"><?= e(ucfirst($target['status'])) ?></span>
                            <span class="cc-badge cc-badge-<?= e($target['verification_status']) ?>">ID: <?= e(ucfirst($target['verification_status'])) ?></span>
                            <span class="cc-badge cc-badge-public">Joined <?= e(format_date($target['created_at'])) ?></span>
                        </div>
                    </div>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <a href="<?= e(url('public/patient-history.php?user_id=' . $uid)) ?>" class="cc-btn cc-btn-primary cc-btn-sm"><i class="bi bi-clock-history"></i> Consultation History</a>
                    <form method="POST" class="cc-inline-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_status">
                        <button type="submit" class="cc-btn cc-btn-warning cc-btn-sm">
                            <i class="bi <?= $target['status'] === 'suspended' ? 'bi-check-circle' : 'bi-slash-circle' ?>"></i>
                            <?= $target['status'] === 'suspended' ? 'Reactivate' : 'Suspend' ?>
                        </button>
                    </form>
                    <form method="POST" class="cc-inline-form" data-confirm="Permanently delete this user?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <button type="submit" class="cc-btn cc-btn-danger cc-btn-sm"><i class="bi bi-trash"></i> Delete</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="cc-form-row" style="align-items:start;">
            <div class="cc-card">
                <h3 style="margin-bottom:14px;"><i class="bi bi-person-vcard"></i> Identity &amp; Account Details</h3>
                <table style="width:100%;font-size:0.92rem;border-collapse:collapse;">
                    <tr><td style="padding:8px 0;color:#64748b;">Phone</td><td style="padding:8px 0;font-weight:600;"><?= e($target['phone'] ?: '—') ?></td></tr>
                    <tr><td style="padding:8px 0;color:#64748b;">ID Type</td><td style="padding:8px 0;font-weight:600;"><?= e($target['id_type'] ?: 'Not submitted') ?></td></tr>
                    <tr><td style="padding:8px 0;color:#64748b;">ID Number</td><td style="padding:8px 0;font-weight:600;"><?= e($target['id_number'] ?: '—') ?></td></tr>
                    <tr><td style="padding:8px 0;color:#64748b;">Address</td><td style="padding:8px 0;font-weight:600;"><?= e($target['address'] ?: '—') ?></td></tr>
                    <tr><td style="padding:8px 0;color:#64748b;">Appointments</td><td style="padding:8px 0;font-weight:600;"><?= $apptCount ?></td></tr>
                    <tr><td style="padding:8px 0;color:#64748b;">Wellness Score</td><td style="padding:8px 0;font-weight:600;"><?= (int)$target['wellness_score'] ?>/100</td></tr>
                    <tr>
                        <td style="padding:8px 0;color:#64748b;">ID Document</td>
                        <td style="padding:8px 0;">
                            <?php if (!empty($target['id_document_path'])): ?>
                                <a href="<?= e(url('admin/download-document.php?user_id=' . $uid)) ?>" target="_blank" class="cc-btn cc-btn-primary cc-btn-sm"><i class="bi bi-file-earmark-lock"></i> View Document</a>
                            <?php else: ?>
                                <span style="color:#94a3b8;">None uploaded</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>

                <hr style="margin:18px 0;border:none;border-top:1px solid #e2e8f0;">
                <h4>Verification Decision</h4>
                <form method="POST" style="margin-top:10px;">
                    <?= csrf_field() ?>
                    <div class="cc-form-group">
                        <label>Admin Note (optional for approval, shown on rejection)</label>
                        <textarea name="verification_note" rows="2"><?= e($target['verification_note']) ?></textarea>
                    </div>
                    <div style="display:flex;gap:8px;">
                        <button type="submit" name="action" value="verify" class="cc-btn cc-btn-success cc-btn-sm"><i class="bi bi-check-circle"></i> Approve Verification</button>
                        <button type="submit" name="action" value="reject" class="cc-btn cc-btn-danger cc-btn-sm"><i class="bi bi-x-circle"></i> Reject</button>
                    </div>
                </form>
            </div>

            <div class="cc-card">
                <h3 style="margin-bottom:14px;"><i class="bi bi-journal-text"></i> Recent Posts (<?= count($posts) ?>)</h3>
                <p style="font-size:0.82rem;color:#64748b;margin-bottom:12px;">Visible to Admin only for safety &amp; moderation; psychologists cannot link anonymous posts to this identity.</p>
                <?php if (!$posts): ?>
                    <p style="color:#64748b;">This user has not created any posts yet.</p>
                <?php else: foreach ($posts as $p): ?>
                    <div style="padding:10px 0;border-bottom:1px solid #e2e8f0;">
                        <div style="display:flex;justify-content:space-between;gap:8px;">
                            <strong><?= e($p['title']) ?></strong>
                            <span class="cc-badge cc-badge-<?= e($p['status']) ?>"><?= e(ucfirst($p['status'])) ?></span>
                        </div>
                        <small style="color:#64748b;">
                            <span class="cc-code-pill"><?= e($p['anon_post_code']) ?></span>
                            <?= e($p['category']) ?> &bull; <?= $p['is_anonymous'] ? 'Anonymous' : 'Public' ?> &bull; <?= e(time_ago($p['created_at'])) ?>
                        </small>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
<?php require __DIR__ . '/../includes/layouts/admin_footer.php'; ?>
