<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = db();

$pid = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'psychologist' LIMIT 1");
$stmt->execute([$pid]);
$psych = $stmt->fetch();
if (!$psych) {
    flash('error', 'Psychologist not found.');
    redirect('admin/admin-psychologists.php');
}

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $note = trim($_POST['verification_note'] ?? '');

    if ($action === 'verify') {
        $wasAlreadyVerified = ($psych['verification_status'] === 'verified');
        $pdo->prepare("UPDATE users SET verification_status = 'verified', status = 'active', verified_at = ?, verified_by = ?, verification_note = ?, updated_at = ? WHERE id = ?")
            ->execute([sql_now(), (int)$admin['id'], $note !== '' ? $note : null, sql_now(), $pid]);
        create_notification($pid, 'verification', 'Credentials Approved!', 'Your license has been verified. You can now reply to anonymous posts and confirm appointments.', 'psychologist/psychologist-posts.php');
        if (!$wasAlreadyVerified) {
            $docName = trim($psych['first_name'] . ' ' . $psych['last_name']);
            $specText = trim((string)($psych['specialization'] ?? '')) ?: 'Mental Health Support';
            notify_active_users(
                'system',
                'New Verified Doctor Available!',
                $docName . ' (' . $specText . ') has been verified by Admin and is now available for anonymous counseling sessions.',
                'dashboard/userdash/appointments.php'
            );
        }
        log_audit((int)$admin['id'], 'verify_psychologist', 'user', $pid, $psych['license_number']);
        cc_send_approval_email((string)$psych['email'], $psych['first_name'] . ' ' . $psych['last_name'], 'Psychologist', $note);
        flash('success', 'Psychologist approved and verified! ' . cc_mail_status_note());
    } elseif ($action === 'reject') {
        $reason = $note !== '' ? $note : 'Credential document could not be verified.';
        $pdo->prepare("UPDATE users SET verification_status = 'rejected', status = 'pending', verification_note = ?, updated_at = ? WHERE id = ?")
            ->execute([$reason, sql_now(), $pid]);
        create_notification($pid, 'verification', 'Credential Verification Rejected', 'Please review: ' . $reason, 'psychologist/psychologist-profile.php');
        cc_send_rejection_email((string)$psych['email'], $psych['first_name'] . ' ' . $psych['last_name'], 'Psychologist', $reason);
        log_audit((int)$admin['id'], 'reject_psychologist', 'user', $pid, $note);
        flash('warning', 'Verification rejected. ' . cc_mail_status_note());
    } elseif ($action === 'toggle_status') {
        $newStatus = $psych['status'] === 'suspended' ? 'active' : 'suspended';
        $pdo->prepare('UPDATE users SET status = ?, updated_at = ? WHERE id = ?')->execute([$newStatus, sql_now(), $pid]);
        log_audit((int)$admin['id'], $newStatus === 'suspended' ? 'suspend_psychologist' : 'activate_psychologist', 'user', $pid, $psych['email']);
        flash('success', 'Status updated to ' . $newStatus . '.');
    } elseif ($action === 'delete') {
        safe_unlink_upload($psych['avatar_path'] ?? null);
        safe_unlink_upload($psych['id_document_path'] ?? null);
        $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'psychologist'")->execute([$pid]);
        log_audit((int)$admin['id'], 'delete_psychologist', 'user', $pid, $psych['email'] . ' and files');
        flash('success', 'Psychologist deleted.');
        redirect('admin/admin-psychologists.php');
    }
    redirect('admin/admin-view-psychologist.php?id=' . $pid);
}

$stmtRep = $pdo->prepare('SELECT COUNT(*) FROM replies WHERE psychologist_id = ?');
$stmtRep->execute([$pid]);
$replyCount = (int)$stmtRep->fetchColumn();

$stmtPosts = $pdo->prepare('SELECT COUNT(DISTINCT post_id) FROM replies WHERE psychologist_id = ?');
$stmtPosts->execute([$pid]);
$casesCount = (int)$stmtPosts->fetchColumn();

$stmtAppt = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE psychologist_id = ?');
$stmtAppt->execute([$pid]);
$apptCount = (int)$stmtAppt->fetchColumn();

$user = $admin;
$pageTitle = 'View Psychologist';
$activeNav = 'psychologists';
$extraCss = ['css/admin/admin-view-psychologist.css'];
require __DIR__ . '/../includes/layouts/admin_header.php';
?>
        <div class="back-section">
            <a href="<?= e(url('admin/admin-psychologists.php')) ?>" class="back-link"><i class="bi bi-arrow-left"></i> Back to Psychologists</a>
        </div>

        <div class="cc-card">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:18px;flex-wrap:wrap;">
                <div style="display:flex;align-items:center;gap:16px;">
                    <img src="<?= e(avatar_url($psych, 120)) ?>" alt="<?= e($psych['first_name']) ?>" style="width:86px;height:86px;border-radius:50%;object-fit:cover;">
                    <div>
                        <h1 style="margin:0;"><?= e($psych['first_name'] . ' ' . $psych['last_name']) ?></h1>
                        <p style="margin:4px 0;color:#64748b;"><?= e($psych['email']) ?> &bull; License: <strong><?= e($psych['license_number']) ?></strong></p>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <span class="cc-badge cc-badge-<?= e($psych['status']) ?>"><?= e(ucfirst($psych['status'])) ?></span>
                            <span class="cc-badge cc-badge-<?= e($psych['verification_status']) ?>"><?= e(ucfirst($psych['verification_status'])) ?></span>
                            <span class="cc-badge cc-badge-public">Joined <?= e(format_date($psych['created_at'])) ?></span>
                        </div>
                    </div>
                </div>
                <div style="display:flex;gap:8px;">
                    <form method="POST" class="cc-inline-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_status">
                        <button type="submit" class="cc-btn cc-btn-warning cc-btn-sm"><?= $psych['status'] === 'suspended' ? 'Reactivate' : 'Suspend' ?></button>
                    </form>
                    <form method="POST" class="cc-inline-form" data-confirm="Delete this psychologist?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <button type="submit" class="cc-btn cc-btn-danger cc-btn-sm"><i class="bi bi-trash"></i> Delete</button>
                    </form>
                </div>
            </div>
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-top:20px;padding-top:16px;border-top:1px solid #e2e8f0;text-align:center;">
                <div><h2 style="margin:0;color:#4f46e5;"><?= $casesCount ?></h2><small style="color:#64748b;">Cases Replied</small></div>
                <div><h2 style="margin:0;color:#10b981;"><?= $replyCount ?></h2><small style="color:#64748b;">Total Replies</small></div>
                <div><h2 style="margin:0;color:#f59e0b;"><?= $apptCount ?></h2><small style="color:#64748b;">Appointments</small></div>
            </div>
        </div>

        <div class="cc-form-row" style="align-items:start;">
            <div class="cc-card">
                <h3 style="margin-bottom:14px;"><i class="bi bi-award"></i> Professional Credentials</h3>
                <table style="width:100%;font-size:0.92rem;">
                    <tr><td style="padding:8px 0;color:#64748b;">Phone</td><td style="font-weight:600;"><?= e($psych['phone'] ?: '—') ?></td></tr>
                    <tr><td style="padding:8px 0;color:#64748b;">License No.</td><td style="font-weight:600;"><?= e($psych['license_number'] ?: '—') ?></td></tr>
                    <tr><td style="padding:8px 0;color:#64748b;">Specialization</td><td style="font-weight:600;"><?= e($psych['specialization'] ?: '—') ?></td></tr>
                    <tr><td style="padding:8px 0;color:#64748b;">Qualification</td><td style="font-weight:600;"><?= e($psych['qualification'] ?: '—') ?></td></tr>
                    <tr><td style="padding:8px 0;color:#64748b;">Experience</td><td style="font-weight:600;"><?= $psych['experience_years'] ? (int)$psych['experience_years'] . ' years' : '—' ?></td></tr>
                    <tr><td style="padding:8px 0;color:#64748b;">Availability</td><td style="font-weight:600;"><?= e($psych['availability'] ?: '—') ?></td></tr>
                    <tr>
                        <td style="padding:8px 0;color:#64748b;">Credential File</td>
                        <td>
                            <?php if (!empty($psych['id_document_path'])): ?>
                                <a href="<?= e(url('admin/download-document.php?user_id=' . $pid)) ?>" target="_blank" class="cc-btn cc-btn-primary cc-btn-sm"><i class="bi bi-file-earmark-lock"></i> View Document</a>
                            <?php else: ?>
                                <span style="color:#94a3b8;">None uploaded</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
                <?php if (!empty($psych['bio'])): ?>
                    <p style="margin-top:14px;padding-top:12px;border-top:1px solid #e2e8f0;color:#475569;font-size:0.9rem;"><?= e($psych['bio']) ?></p>
                <?php endif; ?>
            </div>

            <div class="cc-card">
                <h3 style="margin-bottom:14px;"><i class="bi bi-shield-check"></i> Credential Verification Decision</h3>
                <form method="POST">
                    <?= csrf_field() ?>
                    <div class="cc-form-group">
                        <label>Verification Note</label>
                        <textarea name="verification_note" rows="4" placeholder="Note about license check or reason for rejection..."><?= e($psych['verification_note']) ?></textarea>
                    </div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                        <button type="submit" name="action" value="verify" class="cc-btn cc-btn-success"><i class="bi bi-patch-check-fill"></i> Approve &amp; Verify</button>
                        <button type="submit" name="action" value="reject" class="cc-btn cc-btn-danger"><i class="bi bi-x-circle"></i> Reject</button>
                    </div>
                </form>
            </div>
        </div>
<?php require __DIR__ . '/../includes/layouts/admin_footer.php'; ?>
