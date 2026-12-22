<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('psychologist');
$pid = (int)$user['id'];
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $replyId = (int)($_POST['reply_id'] ?? 0);

    if ($action === 'update') {
        $content = trim($_POST['content'] ?? '');
        if (mb_strlen($content) < 10 || mb_strlen($content) > 3000) {
            flash('error', 'Reply must be between 10 and 3000 characters.');
        } else {
            $pdo->prepare('UPDATE replies SET content = ?, updated_at = ? WHERE id = ? AND psychologist_id = ?')
                ->execute([$content, sql_now(), $replyId, $pid]);
            flash('success', 'Reply updated successfully.');
        }
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM replies WHERE id = ? AND psychologist_id = ?')->execute([$replyId, $pid]);
        flash('success', 'Reply deleted.');
    }
    redirect('psychologist/psychologist-replies.php');
}

// Strict anonymity: no user identity columns selected
$stmt = $pdo->prepare(
    "SELECT r.*, p.anon_post_code, p.title AS post_title, p.category, p.is_anonymous
     FROM replies r
     JOIN posts p ON p.id = r.post_id
     WHERE r.psychologist_id = ?
     ORDER BY r.created_at DESC, r.id DESC"
);
$stmt->execute([$pid]);
$replies = $stmt->fetchAll();

$pageTitle = 'My Replies';
$activeNav = 'replies';
$extraCss = ['css/psychologist/psychologist-replies.css'];
require __DIR__ . '/../includes/layouts/psych_header.php';
?>
        <div class="page-header">
            <div>
                <h1>My Replies</h1>
                <p>Manage all counseling responses you have provided</p>
            </div>
            <span class="stat-badge total"><?= count($replies) ?> Total</span>
        </div>

        <?php if (!$replies): ?>
            <div class="cc-empty-state">
                <i class="bi bi-chat-left-heart"></i>
                <h3>No replies yet</h3>
                <p>Start helping community members by responding to anonymous posts.</p>
                <a href="<?= e(url('psychologist/psychologist-posts.php')) ?>" class="cc-btn cc-btn-primary" style="margin-top:12px;">Browse Posts</a>
            </div>
        <?php else: foreach ($replies as $r): ?>
            <div class="cc-card">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
                    <div>
                        <h3 style="margin:0 0 6px;"><?= e($r['post_title']) ?></h3>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                            <span class="cc-code-pill"><?= e($r['anon_post_code']) ?></span>
                            <span class="cc-badge cc-badge-public"><?= e($r['category']) ?></span>
                            <span class="cc-badge cc-badge-<?= $r['status'] === 'published' ? 'active' : e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span>
                            <?php if ($r['is_helpful']): ?>
                                <span class="cc-badge cc-badge-verified"><i class="bi bi-hand-thumbs-up-fill"></i> Helpful</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <small style="color:#64748b;"><?= e(time_ago($r['created_at'])) ?></small>
                </div>

                <div class="cc-reply-box">
                    <p style="margin:0;white-space:pre-line;line-height:1.7;"><?= e($r['content']) ?></p>
                </div>

                <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:12px;">
                    <button type="button" class="cc-btn cc-btn-light cc-btn-sm" data-modal-open="editRep<?= (int)$r['id'] ?>"><i class="bi bi-pencil"></i> Edit</button>
                    <form method="POST" class="cc-inline-form" data-confirm="Delete this reply?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="reply_id" value="<?= (int)$r['id'] ?>">
                        <button type="submit" class="cc-btn cc-btn-danger cc-btn-sm"><i class="bi bi-trash"></i> Delete</button>
                    </form>
                </div>
            </div>

            <div class="cc-modal-backdrop" id="editRep<?= (int)$r['id'] ?>">
                <div class="cc-modal">
                    <div class="cc-modal-header">
                        <h3>Edit Reply (<?= e($r['anon_post_code']) ?>)</h3>
                        <button type="button" class="cc-modal-close" data-modal-close><i class="bi bi-x-lg"></i></button>
                    </div>
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="reply_id" value="<?= (int)$r['id'] ?>">
                        <div class="cc-form-group">
                            <label>Response</label>
                            <textarea name="content" rows="6" minlength="10" maxlength="3000" required><?= e($r['content']) ?></textarea>
                        </div>
                        <div style="display:flex;justify-content:flex-end;gap:8px;">
                            <button type="button" class="cc-btn cc-btn-light" data-modal-close>Cancel</button>
                            <button type="submit" class="cc-btn cc-btn-primary">Save</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endforeach; endif; ?>
<?php require __DIR__ . '/../includes/layouts/psych_footer.php'; ?>
