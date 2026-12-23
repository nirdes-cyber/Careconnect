<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('user');
$uid = (int)$user['id'];
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $postId = (int)($_POST['post_id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM posts WHERE id = ? AND user_id = ?');
        $stmt->execute([$postId, $uid]);
        if ($stmt->rowCount() > 0) {
            log_audit($uid, 'delete_post', 'post', $postId, 'User deleted own post');
            flash('success', 'Post permanently deleted.');
        } else {
            flash('error', 'Post not found or permission denied.');
        }
        redirect('dashboard/userdash/my-posts.php');
    }

    if ($action === 'update') {
        $postId = (int)($_POST['post_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $isAnon = ($_POST['privacy'] ?? 'anonymous') === 'public' ? 0 : 1;

        if ($title === '' || mb_strlen($title) > 150 || !in_array($category, POST_CATEGORIES, true) || mb_strlen($content) < 10 || mb_strlen($content) > 2000) {
            flash('error', 'Please provide a valid title (max 150 chars), category, and content (10–2000 chars).');
        } else {
            $stmt = $pdo->prepare(
                'UPDATE posts SET title = ?, category = ?, content = ?, is_anonymous = ?, updated_at = ?
                 WHERE id = ? AND user_id = ?'
            );
            $stmt->execute([$title, $category, $content, $isAnon, sql_now(), $postId, $uid]);
            flash('success', 'Post updated successfully.');
        }
        redirect('dashboard/userdash/my-posts.php');
    }
}

$filterCat = trim($_GET['category'] ?? 'all');
$whereSql = ' WHERE p.user_id = ?';
$params = [$uid];
if ($filterCat !== 'all' && in_array($filterCat, POST_CATEGORIES, true)) {
    $whereSql .= ' AND p.category = ?';
    $params[] = $filterCat;
}
$cntStmt = $pdo->prepare('SELECT COUNT(*) FROM posts p' . $whereSql);
$cntStmt->execute($params);
$pgMeta = paginate_meta((int)$cntStmt->fetchColumn(), 10);

$sql = "SELECT p.*, (SELECT COUNT(*) FROM replies r WHERE r.post_id = p.id AND r.status = 'published') AS reply_count FROM posts p"
     . $whereSql . ' ORDER BY p.created_at DESC, p.id DESC LIMIT ' . (int)$pgMeta['per_page'] . ' OFFSET ' . (int)$pgMeta['offset'];
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$posts = $stmt->fetchAll();

$pageTitle = 'My Posts';
$activeNav = 'my-posts';
require __DIR__ . '/../../includes/layouts/user_header.php';
?>
        <div class="page-header">
            <div>
                <h1>My Posts</h1>
                <p>Manage all your anonymous and public mental health posts</p>
            </div>
            <a href="<?= e(url('dashboard/userdash/create-post.php')) ?>" class="edit-profile-btn">
                <i class="bi bi-plus"></i> New Post
            </a>
        </div>

        <div class="cc-card" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
            <span style="font-weight:600;color:#475569;">Total: <?= count($posts) ?> post<?= count($posts) === 1 ? '' : 's' ?></span>
            <form method="GET" style="display:flex;gap:8px;align-items:center;">
                <select name="category" onchange="this.form.submit()" style="padding:8px 12px;border-radius:8px;border:1px solid #cbd5e1;font-family:inherit;">
                    <option value="all">All Categories</option>
                    <?php foreach (POST_CATEGORIES as $cat): ?>
                        <option value="<?= e($cat) ?>" <?= $filterCat === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>

        <?php if (!$posts): ?>
            <div class="cc-empty-state">
                <i class="bi bi-journal-text"></i>
                <h3>No posts found</h3>
                <p>Share what you're going through in a safe, anonymous environment.</p>
                <a href="<?= e(url('dashboard/userdash/create-post.php')) ?>" class="cc-btn cc-btn-primary" style="margin-top:12px;"><i class="bi bi-pencil-square"></i> Create Post</a>
            </div>
        <?php else: ?>
            <?php foreach ($posts as $p): $visStatus = cc_user_visible_post_status((string)$p['status']); ?>
                <div class="cc-card">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
                        <div>
                            <h3 style="margin:0 0 6px;"><?= e($p['title']) ?></h3>
                            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                                <span class="cc-code-pill"><?= e($p['anon_post_code']) ?></span>
                                <span class="cc-badge cc-badge-<?= e($visStatus['class']) ?>"><?= e($visStatus['label']) ?></span>
                                <span class="cc-badge <?= $p['is_anonymous'] ? 'cc-badge-anon' : 'cc-badge-public' ?>">
                                    <i class="bi <?= $p['is_anonymous'] ? 'bi-incognito' : 'bi-person' ?>"></i>
                                    <?= $p['is_anonymous'] ? 'Anonymous' : 'Public' ?>
                                </span>
                                <span class="cc-badge cc-badge-public"><?= e($p['category']) ?></span>
                            </div>
                        </div>
                        <small style="color:#64748b;"><i class="bi bi-clock"></i> <?= e(time_ago($p['created_at'])) ?></small>
                    </div>

                    <p style="margin:14px 0;line-height:1.7;color:#334155;white-space:pre-line;"><?= e($p['content']) ?></p>

                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;padding-top:12px;border-top:1px solid #e2e8f0;">
                        <a href="<?= e(url('dashboard/userdash/replies.php?post_id=' . (int)$p['id'])) ?>" class="cc-btn cc-btn-primary cc-btn-sm">
                            <i class="bi bi-chat-heart"></i> <?= (int)$p['reply_count'] ?> Repl<?= (int)$p['reply_count'] === 1 ? 'y' : 'ies' ?>
                        </a>
                        <div style="display:flex;gap:8px;">
                            <button type="button" class="cc-btn cc-btn-light cc-btn-sm" data-modal-open="editPost<?= (int)$p['id'] ?>">
                                <i class="bi bi-pencil"></i> Edit
                            </button>
                            <form method="POST" class="cc-inline-form" data-confirm="Permanently delete this post and all its replies?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="post_id" value="<?= (int)$p['id'] ?>">
                                <button type="submit" class="cc-btn cc-btn-danger cc-btn-sm"><i class="bi bi-trash"></i> Delete</button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Edit Modal -->
                <div class="cc-modal-backdrop" id="editPost<?= (int)$p['id'] ?>">
                    <div class="cc-modal">
                        <div class="cc-modal-header">
                            <h3>Edit Post (<?= e($p['anon_post_code']) ?>)</h3>
                            <button type="button" class="cc-modal-close" data-modal-close><i class="bi bi-x-lg"></i></button>
                        </div>
                        <form method="POST">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="post_id" value="<?= (int)$p['id'] ?>">
                            <div class="cc-form-group">
                                <label>Title</label>
                                <input type="text" name="title" maxlength="150" value="<?= e($p['title']) ?>" required>
                            </div>
                            <div class="cc-form-row">
                                <div class="cc-form-group">
                                    <label>Category</label>
                                    <select name="category" required>
                                        <?php foreach (POST_CATEGORIES as $cat): ?>
                                            <option value="<?= e($cat) ?>" <?= $p['category'] === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="cc-form-group">
                                    <label>Privacy</label>
                                    <select name="privacy">
                                        <option value="anonymous" <?= $p['is_anonymous'] ? 'selected' : '' ?>>Anonymous</option>
                                        <option value="public" <?= !$p['is_anonymous'] ? 'selected' : '' ?>>Public</option>
                                    </select>
                                </div>
                            </div>
                            <div class="cc-form-group">
                                <label>Content</label>
                                <textarea name="content" rows="6" maxlength="2000" minlength="10" required><?= e($p['content']) ?></textarea>
                            </div>
                            <div style="display:flex;justify-content:flex-end;gap:8px;">
                                <button type="button" class="cc-btn cc-btn-light" data-modal-close>Cancel</button>
                                <button type="submit" class="cc-btn cc-btn-primary">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
            <?= render_pagination($pgMeta, 'dashboard/userdash/my-posts.php') ?>
        <?php endif; ?>
<?php require __DIR__ . '/../../includes/layouts/user_footer.php'; ?>
