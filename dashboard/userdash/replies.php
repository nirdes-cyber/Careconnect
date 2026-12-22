<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('user');
$uid = (int)$user['id'];
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $replyId = (int)($_POST['reply_id'] ?? 0);

    // Ensure reply belongs to one of this user's posts
    $chk = $pdo->prepare('SELECT r.id, r.post_id FROM replies r JOIN posts p ON p.id = r.post_id WHERE r.id = ? AND p.user_id = ?');
    $chk->execute([$replyId, $uid]);
    $target = $chk->fetch();

    if (!$target) {
        flash('error', 'Reply not found.');
        redirect('dashboard/userdash/replies.php');
    }

    if ($action === 'helpful') {
        $pdo->prepare('UPDATE replies SET is_helpful = 1, is_read_by_user = 1 WHERE id = ?')->execute([$replyId]);
        flash('success', 'Thank you for marking this reply as helpful!');
    } elseif ($action === 'mark_read') {
        $pdo->prepare('UPDATE replies SET is_read_by_user = 1 WHERE id = ?')->execute([$replyId]);
        flash('success', 'Reply marked as read.');
    } elseif ($action === 'report') {
        $dup = $pdo->prepare("SELECT id FROM reports WHERE reporter_id = ? AND target_type = 'reply' AND target_id = ? AND status = 'open' LIMIT 1");
        $dup->execute([$uid, $replyId]);
        if ($dup->fetch()) {
            flash('warning', 'You already have an open report on this reply. Our team is reviewing it.');
            redirect('dashboard/userdash/replies.php');
        }
        $reason = trim($_POST['reason'] ?? 'Inappropriate guidance');
        $details = trim($_POST['details'] ?? '');
        $pdo->prepare("INSERT INTO reports (reporter_id, target_type, target_id, reason, details) VALUES (?, 'reply', ?, ?, ?)")
            ->execute([$uid, $replyId, mb_substr($reason, 0, 120), mb_substr($details, 0, 1000)]);
        $pdo->prepare("UPDATE replies SET status = 'flagged' WHERE id = ?")->execute([$replyId]);
        notify_admins('report', 'Reply Flagged by User', 'A reply was reported for: ' . $reason, 'admin/admin-posts.php?tab=reports');
        log_audit($uid, 'report_reply', 'reply', $replyId, $reason);
        flash('success', 'Reply reported. Our admin moderation team will review it shortly.');
    }
    redirect('dashboard/userdash/replies.php');
}

$filterPostId = (int)($_GET['post_id'] ?? 0);
$sql = "SELECT r.*, p.title AS post_title, p.anon_post_code, p.category,
               u.first_name, u.last_name, u.specialization, u.verification_status
        FROM replies r
        JOIN posts p ON p.id = r.post_id
        JOIN users u ON u.id = r.psychologist_id
        WHERE p.user_id = ? AND r.status != 'hidden'";
$params = [$uid];
if ($filterPostId > 0) {
    $sql .= ' AND p.id = ?';
    $params[] = $filterPostId;
}
$sql .= ' ORDER BY r.created_at DESC, r.id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$replies = $stmt->fetchAll();

// Automatically mark displayed replies as read
if ($replies) {
    $ids = array_column($replies, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $pdo->prepare("UPDATE replies SET is_read_by_user = 1 WHERE id IN ($in)")->execute($ids);
}

$pageTitle = 'Replies';
$activeNav = 'replies';
require __DIR__ . '/../../includes/layouts/user_header.php';
?>
        <div class="page-header">
            <div>
                <h1>Psychologist Replies</h1>
                <p>Professional guidance received on your anonymous &amp; public posts</p>
            </div>
            <?php if ($filterPostId > 0): ?>
                <a href="<?= e(url('dashboard/userdash/replies.php')) ?>" class="cc-btn cc-btn-light cc-btn-sm">Show All Replies</a>
            <?php endif; ?>
        </div>

        <?php if (!$replies): ?>
            <div class="cc-empty-state">
                <i class="bi bi-chat-left-heart"></i>
                <h3>No replies yet</h3>
                <p>Once a verified psychologist responds to your post, their guidance will appear right here.</p>
                <a href="<?= e(url('dashboard/userdash/create-post.php')) ?>" class="cc-btn cc-btn-primary" style="margin-top:12px;">Create a Post</a>
            </div>
        <?php else: ?>
            <?php foreach ($replies as $r): ?>
                <div class="cc-card">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:10px;">
                        <div>
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                <strong><?= e($r['first_name'] . ' ' . $r['last_name']) ?></strong>
                                <?php if ($r['verification_status'] === 'verified'): ?>
                                    <span class="cc-badge cc-badge-verified"><i class="bi bi-patch-check-fill"></i> Verified Psychologist</span>
                                <?php endif; ?>
                                <?php if ($r['status'] === 'flagged'): ?>
                                    <span class="cc-badge cc-badge-flagged">Under Review</span>
                                <?php endif; ?>
                            </div>
                            <small style="color:#64748b;"><?= e($r['specialization'] ?: 'Mental Health Professional') ?></small>
                        </div>
                        <small style="color:#64748b;"><i class="bi bi-clock"></i> <?= e(time_ago($r['created_at'])) ?></small>
                    </div>

                    <div style="background:#f1f5f9;padding:8px 12px;border-radius:8px;font-size:0.86rem;margin-bottom:12px;">
                        <strong>Post:</strong> <?= e($r['post_title']) ?>
                        <span class="cc-code-pill" style="margin-left:6px;"><?= e($r['anon_post_code']) ?></span>
                    </div>

                    <div class="cc-reply-box">
                        <p style="margin:0;line-height:1.75;white-space:pre-line;"><?= e($r['content']) ?></p>
                    </div>

                    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:14px;flex-wrap:wrap;gap:8px;">
                        <div>
                            <?php if ($r['is_helpful']): ?>
                                <span class="cc-badge cc-badge-verified"><i class="bi bi-hand-thumbs-up-fill"></i> Marked Helpful</span>
                            <?php else: ?>
                                <form method="POST" class="cc-inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="helpful">
                                    <input type="hidden" name="reply_id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="cc-btn cc-btn-success cc-btn-sm"><i class="bi bi-hand-thumbs-up"></i> Helpful</button>
                                </form>
                            <?php endif; ?>
                        </div>
                        <div style="display:flex;gap:8px;">
                            <a href="<?= e(url('dashboard/userdash/appointments.php?psych=' . (int)$r['psychologist_id'])) ?>" class="cc-btn cc-btn-light cc-btn-sm"><i class="bi bi-calendar-plus"></i> Book Session</a>
                            <button type="button" class="cc-btn cc-btn-danger cc-btn-sm" data-modal-open="reportReply<?= (int)$r['id'] ?>"><i class="bi bi-flag"></i> Report</button>
                        </div>
                    </div>
                </div>

                <!-- Report Modal -->
                <div class="cc-modal-backdrop" id="reportReply<?= (int)$r['id'] ?>">
                    <div class="cc-modal">
                        <div class="cc-modal-header">
                            <h3>Report Reply</h3>
                            <button type="button" class="cc-modal-close" data-modal-close><i class="bi bi-x-lg"></i></button>
                        </div>
                        <form method="POST">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="report">
                            <input type="hidden" name="reply_id" value="<?= (int)$r['id'] ?>">
                            <div class="cc-form-group">
                                <label>Reason</label>
                                <select name="reason" required>
                                    <option value="Inappropriate guidance">Inappropriate guidance</option>
                                    <option value="Unprofessional language">Unprofessional language</option>
                                    <option value="Asked for personal identity">Asked for personal identity</option>
                                    <option value="Spam or irrelevant">Spam or irrelevant</option>
                                </select>
                            </div>
                            <div class="cc-form-group">
                                <label>Additional Details</label>
                                <textarea name="details" rows="3" placeholder="Explain briefly what happened..."></textarea>
                            </div>
                            <div style="display:flex;justify-content:flex-end;gap:8px;">
                                <button type="button" class="cc-btn cc-btn-light" data-modal-close>Cancel</button>
                                <button type="submit" class="cc-btn cc-btn-danger">Submit Report</button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
<?php require __DIR__ . '/../../includes/layouts/user_footer.php'; ?>
