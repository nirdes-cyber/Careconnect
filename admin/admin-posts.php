<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if (in_array($action, ['hide_post', 'restore_post', 'delete_post'], true)) {
        $postId = (int)($_POST['post_id'] ?? 0);
        if ($action === 'hide_post') {
            $pdo->prepare("UPDATE posts SET status = 'hidden', updated_at = ? WHERE id = ?")->execute([sql_now(), $postId]);
            log_audit((int)$admin['id'], 'hide_post', 'post', $postId, 'Admin hid post');
            flash('warning', 'Post hidden from psychologists.');
        } elseif ($action === 'restore_post') {
            $cnt = $pdo->prepare("SELECT COUNT(*) FROM replies WHERE post_id = ? AND status = 'published'");
            $cnt->execute([$postId]);
            $newStatus = (int)$cnt->fetchColumn() > 0 ? 'replied' : 'new';
            $pdo->prepare('UPDATE posts SET status = ?, updated_at = ? WHERE id = ?')->execute([$newStatus, sql_now(), $postId]);
            log_audit((int)$admin['id'], 'restore_post', 'post', $postId, 'Restored to ' . $newStatus);
            flash('success', 'Post restored.');
        } elseif ($action === 'delete_post') {
            $pdo->prepare('DELETE FROM posts WHERE id = ?')->execute([$postId]);
            log_audit((int)$admin['id'], 'delete_post', 'post', $postId, 'Deleted post');
            flash('success', 'Post deleted permanently.');
        }
        redirect('admin/admin-posts.php');
    }

    if (in_array($action, ['resolve_report', 'dismiss_report'], true)) {
        $repId = (int)($_POST['report_id'] ?? 0);
        $note = trim($_POST['admin_note'] ?? '');
        $status = $action === 'resolve_report' ? 'resolved' : 'dismissed';
        $rStmt = $pdo->prepare('SELECT * FROM reports WHERE id = ? LIMIT 1');
        $rStmt->execute([$repId]);
        $repRow = $rStmt->fetch();
        if ($repRow) {
            $pdo->prepare('UPDATE reports SET status = ?, admin_note = ?, resolved_by = ?, resolved_at = ? WHERE id = ?')
                ->execute([$status, $note !== '' ? mb_substr($note, 0, 255) : null, (int)$admin['id'], sql_now(), $repId]);
            // Restore target status on dismiss if still flagged
            if ($action === 'dismiss_report') {
                if ($repRow['target_type'] === 'post') {
                    $cnt = $pdo->prepare("SELECT COUNT(*) FROM replies WHERE post_id = ? AND status = 'published'");
                    $cnt->execute([(int)$repRow['target_id']]);
                    $restoreTo = (int)$cnt->fetchColumn() > 0 ? 'replied' : 'new';
                    $pdo->prepare("UPDATE posts SET status = ? WHERE id = ? AND status = 'flagged'")->execute([$restoreTo, (int)$repRow['target_id']]);
                } elseif ($repRow['target_type'] === 'reply') {
                    $pdo->prepare("UPDATE replies SET status = 'published' WHERE id = ? AND status = 'flagged'")->execute([(int)$repRow['target_id']]);
                }
            }
            create_notification(
                (int)$repRow['reporter_id'],
                'report',
                'Moderation Report ' . ucfirst($status),
                'Your report on ' . $repRow['target_type'] . ' #' . (int)$repRow['target_id'] . ' has been ' . $status . ($note !== '' ? ': ' . $note : '.')
            );
            log_audit((int)$admin['id'], $action, 'report', $repId, $note);
            flash('success', 'Report marked as ' . $status . '.');
        }
        redirect('admin/admin-posts.php?tab=reports');
    }
    if ($action === 'hide_reply') {
        $replyId = (int)($_POST['reply_id'] ?? 0);
        $pdo->prepare("UPDATE replies SET status = 'hidden', updated_at = ? WHERE id = ?")->execute([sql_now(), $replyId]);
        log_audit((int)$admin['id'], 'hide_reply', 'reply', $replyId, 'Admin hid reported reply');
        flash('warning', 'Reported reply hidden.');
        redirect('admin/admin-posts.php?tab=reports');
    }
}

$tab = ($_GET['tab'] ?? 'posts') === 'reports' ? 'reports' : 'posts';
$statusFilter = trim($_GET['status'] ?? 'all');
$catFilter = trim($_GET['category'] ?? 'all');

$whereSql = ' WHERE 1=1';
$params = [];
if (in_array($statusFilter, ['new', 'pending', 'replied', 'flagged', 'hidden'], true)) {
    $whereSql .= ' AND p.status = ?';
    $params[] = $statusFilter;
}
if ($catFilter !== 'all' && in_array($catFilter, POST_CATEGORIES, true)) {
    $whereSql .= ' AND p.category = ?';
    $params[] = $catFilter;
}
$cntStmt = $pdo->prepare('SELECT COUNT(*) FROM posts p' . $whereSql);
$cntStmt->execute($params);
$pgMeta = paginate_meta((int)$cntStmt->fetchColumn(), 10);

$sql = 'SELECT p.*, (SELECT COUNT(*) FROM replies r WHERE r.post_id = p.id) AS reply_count FROM posts p'
     . $whereSql . " ORDER BY CASE p.status WHEN 'flagged' THEN 0 ELSE 1 END, p.created_at DESC LIMIT " . (int)$pgMeta['per_page'] . ' OFFSET ' . (int)$pgMeta['offset'];
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$posts = $stmt->fetchAll();

$reports = $pdo->query(
    "SELECT r.*, u.first_name AS rep_first, u.last_name AS rep_last, u.role AS rep_role,
            CASE WHEN r.target_type = 'post' THEN p.title ELSE NULL END AS target_post_title,
            CASE WHEN r.target_type = 'post' THEN p.content ELSE rep_t.content END AS target_content,
            CASE WHEN r.target_type = 'post' THEN p.status ELSE rep_t.status END AS target_status
     FROM reports r
     JOIN users u ON u.id = r.reporter_id
     LEFT JOIN posts p ON r.target_type = 'post' AND p.id = r.target_id
     LEFT JOIN replies rep_t ON r.target_type = 'reply' AND rep_t.id = r.target_id
     ORDER BY CASE r.status WHEN 'open' THEN 0 ELSE 1 END, r.created_at DESC"
)->fetchAll();

$openReportsCount = (int)$pdo->query("SELECT COUNT(*) FROM reports WHERE status = 'open'")->fetchColumn();

$user = $admin;
$pageTitle = 'Posts & Moderation';
$activeNav = 'posts';
$extraCss = ['css/admin/admin-posts.css'];
require __DIR__ . '/../includes/layouts/admin_header.php';
?>
        <div class="page-header">
            <div>
                <h1>Posts &amp; Moderation</h1>
                <p>Monitor posts and resolve flagged safety reports</p>
            </div>
            <div style="display:flex;gap:8px;">
                <a href="<?= e(url('admin/admin-posts.php?tab=posts')) ?>" class="cc-btn <?= $tab === 'posts' ? 'cc-btn-primary' : 'cc-btn-light' ?> cc-btn-sm">Posts (<?= count($posts) ?>)</a>
                <a href="<?= e(url('admin/admin-posts.php?tab=reports')) ?>" class="cc-btn <?= $tab === 'reports' ? 'cc-btn-primary' : 'cc-btn-light' ?> cc-btn-sm">Flagged Reports (<?= $openReportsCount ?> Open)</a>
            </div>
        </div>

        <?php if ($tab === 'reports'): ?>
            <?php if (!$reports): ?>
                <div class="cc-empty-state">
                    <i class="bi bi-shield-check"></i>
                    <h3>No moderation reports</h3>
                    <p>Everything looks safe and supportive right now.</p>
                </div>
            <?php else: foreach ($reports as $rep): ?>
                <div class="cc-card">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
                        <div>
                            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                                <span class="cc-badge cc-badge-<?= e($rep['status']) ?>"><?= e(ucfirst($rep['status'])) ?></span>
                                <span class="cc-badge cc-badge-public"><?= e(ucfirst($rep['target_type'])) ?> #<?= (int)$rep['target_id'] ?></span>
                                <strong><?= e($rep['reason']) ?></strong>
                            </div>
                            <p style="margin:8px 0 4px;color:var(--cc-text-secondary);"><?= e($rep['details'] ?: 'No extra details provided.') ?></p>
                            <?php if (!empty($rep['target_content'])): ?>
                                <div class="cc-reply-box" style="margin:8px 0;">
                                    <?php if (!empty($rep['target_post_title'])): ?>
                                        <strong><?= e($rep['target_post_title']) ?></strong><br>
                                    <?php endif; ?>
                                    <span style="font-size:0.88rem;"><?= e(mb_strimwidth($rep['target_content'], 0, 260, '...')) ?></span>
                                    <?php if (!empty($rep['target_status'])): ?>
                                        <span class="cc-badge cc-badge-<?= e($rep['target_status']) ?>" style="margin-left:6px;"><?= e(ucfirst($rep['target_status'])) ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <small style="color:var(--cc-muted);">Reported by <?= e($rep['rep_first'] . ' ' . $rep['rep_last']) ?> (<?= e($rep['rep_role']) ?>) &bull; <?= e(time_ago($rep['created_at'])) ?></small>
                        </div>
                    </div>
                    <?php if ($rep['status'] === 'open'): ?>
                        <form method="POST" style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="report_id" value="<?= (int)$rep['id'] ?>">
                            <input type="text" name="admin_note" maxlength="255" placeholder="Admin resolution note..." style="flex:1;min-width:200px;padding:8px 12px;border-radius:8px;border:1px solid #cbd5e1;">
                            <?php if ($rep['target_type'] === 'post' && ($rep['target_status'] ?? '') !== 'hidden'): ?>
                                <button type="submit" name="action" value="hide_post" formnovalidate onclick="this.form.insertAdjacentHTML('beforeend','<input type=hidden name=post_id value=<?= (int)$rep['target_id'] ?>>')" class="cc-btn cc-btn-warning cc-btn-sm"><i class="bi bi-eye-slash"></i> Hide Post</button>
                            <?php elseif ($rep['target_type'] === 'reply' && ($rep['target_status'] ?? '') !== 'hidden'): ?>
                                <button type="submit" name="action" value="hide_reply" formnovalidate onclick="this.form.insertAdjacentHTML('beforeend','<input type=hidden name=reply_id value=<?= (int)$rep['target_id'] ?>>')" class="cc-btn cc-btn-warning cc-btn-sm"><i class="bi bi-eye-slash"></i> Hide Reply</button>
                            <?php endif; ?>
                            <button type="submit" name="action" value="resolve_report" class="cc-btn cc-btn-success cc-btn-sm"><i class="bi bi-check-circle"></i> Resolve</button>
                            <button type="submit" name="action" value="dismiss_report" class="cc-btn cc-btn-light cc-btn-sm">Dismiss</button>
                        </form>
                    <?php elseif (!empty($rep['admin_note'])): ?>
                        <div class="cc-reply-box" style="margin-top:10px;"><strong>Resolution:</strong> <?= e($rep['admin_note']) ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; endif; ?>
        <?php else: ?>
            <form method="GET" class="cc-card" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                <input type="hidden" name="tab" value="posts">
                <select name="status" style="padding:9px 12px;border-radius:8px;border:1px solid #cbd5e1;">
                    <option value="all">All Status</option>
                    <?php foreach (['new', 'pending', 'replied', 'flagged', 'hidden'] as $st): ?>
                        <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="category" style="padding:9px 12px;border-radius:8px;border:1px solid #cbd5e1;">
                    <option value="all">All Categories</option>
                    <?php foreach (POST_CATEGORIES as $cat): ?>
                        <option value="<?= e($cat) ?>" <?= $catFilter === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="cc-btn cc-btn-primary cc-btn-sm"><i class="bi bi-funnel"></i> Filter</button>
            </form>

            <?php if (!$posts): ?>
                <div class="cc-empty-state">
                    <i class="bi bi-journal-x"></i>
                    <h3>No posts found</h3>
                    <p>Try adjusting the filters above.</p>
                </div>
            <?php else: foreach ($posts as $p): ?>
                <div class="cc-card">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
                        <div>
                            <h3 style="margin:0 0 6px;"><?= e($p['title']) ?></h3>
                            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                                <span class="cc-code-pill"><?= e($p['anon_post_code']) ?></span>
                                <span class="cc-badge cc-badge-<?= e($p['status']) ?>"><?= e(ucfirst($p['status'])) ?></span>
                                <span class="cc-badge cc-badge-public"><?= e($p['category']) ?></span>
                                <span class="cc-badge <?= $p['is_anonymous'] ? 'cc-badge-anon' : 'cc-badge-public' ?>"><?= $p['is_anonymous'] ? 'Anonymous' : 'Public' ?></span>
                                <small style="color:#64748b;"><?= (int)$p['reply_count'] ?> replies</small>
                            </div>
                        </div>
                        <small style="color:#64748b;"><?= e(time_ago($p['created_at'])) ?></small>
                    </div>
                    <p style="margin:12px 0;line-height:1.65;color:#334155;"><?= e($p['content']) ?></p>
                    <div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;padding-top:10px;border-top:1px solid #e2e8f0;">
                        <?php if ($p['status'] === 'hidden'): ?>
                            <form method="POST" class="cc-inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="post_id" value="<?= (int)$p['id'] ?>">
                                <button type="submit" name="action" value="restore_post" class="cc-btn cc-btn-success cc-btn-sm"><i class="bi bi-arrow-counterclockwise"></i> Restore</button>
                            </form>
                        <?php else: ?>
                            <form method="POST" class="cc-inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="post_id" value="<?= (int)$p['id'] ?>">
                                <button type="submit" name="action" value="hide_post" class="cc-btn cc-btn-warning cc-btn-sm"><i class="bi bi-eye-slash"></i> Hide</button>
                            </form>
                        <?php endif; ?>
                        <form method="POST" class="cc-inline-form" data-confirm="Permanently delete this post?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="post_id" value="<?= (int)$p['id'] ?>">
                            <button type="submit" name="action" value="delete_post" class="cc-btn cc-btn-danger cc-btn-sm"><i class="bi bi-trash"></i> Delete</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; endif; ?>
            <?= render_pagination($pgMeta, 'admin/admin-posts.php') ?>
        <?php endif; ?>
<?php require __DIR__ . '/../includes/layouts/admin_footer.php'; ?>
