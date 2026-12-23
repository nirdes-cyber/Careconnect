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
    $inqId = (int)($_POST['inquiry_id'] ?? 0);
    $newStatus = (string)($_POST['status'] ?? 'in_progress');
    $reply = mb_substr(trim((string)($_POST['staff_reply'] ?? '')), 0, 2000);
    if (!in_array($newStatus, ['new', 'in_progress', 'resolved'], true)) {
        $newStatus = 'in_progress';
    }

    // Strict tenant isolation: ONLY update inquiries belonging to THIS org!
    $chk = $pdo->prepare('SELECT * FROM org_inquiries WHERE id = ? AND organization_id = ? LIMIT 1');
    $chk->execute([$inqId, $orgId]);
    $inq = $chk->fetch();
    if (!$inq) {
        flash('error', 'Inquiry not found in your organization.');
    } else {
        $pdo->prepare(
            'UPDATE org_inquiries SET status = ?, staff_reply = ?, replied_by = ?, replied_at = ?, updated_at = ? WHERE id = ? AND organization_id = ?'
        )->execute([$newStatus, $reply !== '' ? $reply : $inq['staff_reply'], (int)$user['id'], sql_now(), sql_now(), $inqId, $orgId]);

        if (!empty($inq['user_id']) && $reply !== '') {
            create_notification(
                (int)$inq['user_id'],
                'system',
                'Reply from ' . $org['name'],
                'Response to [' . $inq['inquiry_code'] . ']: ' . mb_substr($reply, 0, 120),
                'public/organization.php?code=' . rawurlencode($org['org_code'])
            );
        }
        log_audit((int)$user['id'], 'org_update_inquiry', 'org_inquiry', $inqId, "Updated {$inq['inquiry_code']} to {$newStatus}");
        flash('success', "Inquiry {$inq['inquiry_code']} updated to " . ucwords(str_replace('_', ' ', $newStatus)) . '.');
    }
    redirect('org/org-inquiries.php');
}

$stmt = $pdo->prepare('SELECT * FROM org_inquiries WHERE organization_id = ? ORDER BY CASE WHEN status = \'new\' THEN 0 WHEN status = \'in_progress\' THEN 1 ELSE 2 END, created_at DESC LIMIT 80');
$stmt->execute([$orgId]);
$inquiries = $stmt->fetchAll();

$pageTitle = 'User Inquiries';
$activeNav = 'inquiries';
require __DIR__ . '/../includes/layouts/org_header.php';
?>
        <section class="cc-welcome-strip psych">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-chat-square-dots-fill"></i> <?= e($org['name']) ?></span>
                <h1>Direct User Inquiries</h1>
                <p>Questions and workshop/camp requests submitted from your public CareConnect center page. Anonymous senders remain completely hidden.</p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric"><strong><?= count($inquiries) ?></strong><span>Total</span></div>
            </div>
        </section>

        <div class="cc-card">
            <?php if (!$inquiries): ?>
                <div class="cc-empty-state" style="padding:32px;">
                    <i class="bi bi-inbox"></i>
                    <h3>No inquiries yet</h3>
                    <p>Share your <a href="<?= e(url('public/organization.php?code=' . rawurlencode($org['org_code']))) ?>" target="_blank" rel="noopener">public center page</a> so users can ask questions directly.</p>
                </div>
            <?php else: foreach ($inquiries as $inq):
                $badgeCls = $inq['status'] === 'resolved' ? 'verified' : ($inq['status'] === 'in_progress' ? 'pending' : 'new');
            ?>
                <div class="cc-list-item" style="margin-bottom:14px;">
                    <div class="cc-list-top">
                        <div>
                            <span class="cc-code-pill"><?= e($inq['inquiry_code']) ?></span>
                            <strong style="margin-left:6px;"><?= e($inq['subject']) ?></strong>
                            <span class="cc-badge cc-badge-<?= e($badgeCls) ?>" style="margin-left:6px;"><?= e(ucwords(str_replace('_', ' ', $inq['status']))) ?></span>
                        </div>
                        <small style="color:var(--cc-muted);"><?= e(time_ago($inq['created_at'])) ?></small>
                    </div>
                    <div class="cc-list-meta" style="margin:6px 0;">
                        <span><i class="bi bi-person"></i> <?= !empty($inq['is_anonymous']) ? 'Anonymous Member' : e($inq['sender_name']) ?></span>
                        <?php if (empty($inq['is_anonymous']) && !empty($inq['sender_email'])): ?>
                            <span>&bull; <?= e($inq['sender_email']) ?></span>
                        <?php endif; ?>
                    </div>
                    <p style="margin:6px 0 12px;line-height:1.55;"><?= nl2br(e($inq['message'])) ?></p>
                    <form method="POST" style="display:grid;gap:8px;background:var(--cc-bg-soft,#f8fafc);padding:12px;border-radius:10px;border:1px solid var(--cc-border-soft);">
                        <?= csrf_field() ?>
                        <input type="hidden" name="inquiry_id" value="<?= (int)$inq['id'] ?>">
                        <textarea name="staff_reply" rows="2" placeholder="Write internal note or response (sent in-app if signed-in non-anonymous member)..."><?= e((string)($inq['staff_reply'] ?? '')) ?></textarea>
                        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                            <select name="status" style="padding:7px 10px;border:1px solid var(--cc-border);border-radius:8px;background:#fff;">
                                <option value="new" <?= $inq['status'] === 'new' ? 'selected' : '' ?>>New</option>
                                <option value="in_progress" <?= $inq['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                                <option value="resolved" <?= $inq['status'] === 'resolved' ? 'selected' : '' ?>>Resolved</option>
                            </select>
                            <button type="submit" class="cc-btn cc-btn-primary cc-btn-sm"><i class="bi bi-send"></i> Save Update</button>
                        </div>
                    </form>
                </div>
            <?php endforeach; endif; ?>
        </div>
<?php require __DIR__ . '/../includes/layouts/org_footer.php'; ?>
