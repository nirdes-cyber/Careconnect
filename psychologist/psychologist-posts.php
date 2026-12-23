<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('psychologist');
$pid = (int)$user['id'];
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $postId = (int)($_POST['post_id'] ?? 0);

    if ($action === 'reply') {
        if ($user['verification_status'] !== 'verified') {
            flash('error', 'Only admin-verified psychologists can respond to posts.');
            redirect('psychologist/psychologist-posts.php');
        }
        $content = trim($_POST['content'] ?? '');
        if (mb_strlen($content) < 10 || mb_strlen($content) > 3000) {
            flash('error', 'Reply must be between 10 and 3000 characters.');
            redirect('psychologist/psychologist-posts.php');
        }

        // Fetch post ownership only server-side to trigger private notification (never echoed to psychologist!)
        $stmtP = $pdo->prepare("SELECT id, user_id, anon_post_code, title FROM posts WHERE id = ? AND status != 'hidden'");
        $stmtP->execute([$postId]);
        $postRow = $stmtP->fetch();
        if (!$postRow) {
            flash('error', 'Post not found.');
            redirect('psychologist/psychologist-posts.php');
        }

        $pdo->prepare("INSERT INTO replies (post_id, psychologist_id, content, status) VALUES (?, ?, ?, 'published')")
            ->execute([$postId, $pid, $content]);
        $pdo->prepare("UPDATE posts SET status = 'replied', updated_at = ? WHERE id = ?")
            ->execute([sql_now(), $postId]);

        create_notification(
            (int)$postRow['user_id'],
            'reply',
            'New Psychologist Reply',
            'A verified psychologist responded to your post [' . $postRow['anon_post_code'] . '].',
            'dashboard/userdash/replies.php?post_id=' . $postId
        );
        log_audit($pid, 'psychologist_reply', 'post', $postId, 'Replied to ' . $postRow['anon_post_code']);
        flash('success', 'Your guidance has been sent to post ' . $postRow['anon_post_code'] . '.');
        redirect('psychologist/psychologist-posts.php');
    }

    if ($action === 'report') {
        if ($user['verification_status'] !== 'verified') {
            flash('error', 'Only admin-verified psychologists can flag posts for moderation.');
            redirect('psychologist/psychologist-posts.php');
        }
        $chkP = $pdo->prepare("SELECT id, user_id, anon_post_code FROM posts WHERE id = ? AND status != 'hidden'");
        $chkP->execute([$postId]);
        $flaggedPost = $chkP->fetch();
        if (!$flaggedPost) {
            flash('error', 'Post not found.');
            redirect('psychologist/psychologist-posts.php');
        }
        $reason = trim($_POST['reason'] ?? 'Safety concern');
        $details = trim($_POST['details'] ?? '');
        $pdo->prepare("INSERT INTO reports (reporter_id, target_type, target_id, reason, details) VALUES (?, 'post', ?, ?, ?)")
            ->execute([$pid, $postId, mb_substr($reason, 0, 120), mb_substr($details, 0, 1000)]);
        $pdo->prepare("UPDATE posts SET status = 'flagged', updated_at = ? WHERE id = ?")
            ->execute([sql_now(), $postId]);

        // Also record a silent private clinical flag (NEVER shown to the user!)
        $flagLevel = str_contains(strtolower($reason), 'self-harm') || str_contains(strtolower($reason), 'crisis') ? 'critical' : 'high';
        $orgIdForFlag = !empty($user['organization_id']) ? (int)$user['organization_id'] : null;
        $pdo->prepare(
            "INSERT INTO clinical_flags (patient_id, doctor_id, organization_id, post_id, flag_level, flag_label, note, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'active')"
        )->execute([
            (int)$flaggedPost['user_id'],
            $pid,
            $orgIdForFlag,
            $postId,
            $flagLevel,
            $flagLevel === 'critical' ? 'Crisis Risk' : 'Repeated Distress',
            mb_substr($reason . ($details !== '' ? ' — ' . $details : ''), 0, 1000),
        ]);
        if ($orgIdForFlag !== null) {
            $oaStmt = $pdo->prepare("SELECT id FROM users WHERE role = 'org_admin' AND organization_id = ? AND status = 'active'");
            $oaStmt->execute([$orgIdForFlag]);
            foreach ($oaStmt->fetchAll() as $oa) {
                create_notification((int)$oa['id'], 'system', 'Private Care Alert', "Dr. {$user['first_name']} {$user['last_name']} silently flagged a post ({$flaggedPost['anon_post_code']}) for supportive review.", 'org/org-appointments.php');
            }
        }
        notify_admins('report', 'Post Flagged by Psychologist', 'A post was flagged privately for: ' . $reason, 'admin/admin-watchlist.php');
        log_audit($pid, 'flag_post', 'post', $postId, $reason);
        flash('success', 'Post flagged privately for internal review (the user will not see this flag).');
        redirect('psychologist/psychologist-posts.php');
    }
}

$filterStatus = trim($_GET['status'] ?? 'all');
$filterCat = trim($_GET['category'] ?? 'all');

// STRICT VERIFICATION & ANONYMITY PROJECTION:
// Unverified psychologists cannot browse sensitive user posts.
// When is_anonymous = 1, we DO NOT join or select ANY user identity columns.
$isVerifiedPsych = ($user['verification_status'] === 'verified');
$posts = [];
$pgMeta = ['total' => 0, 'per_page' => 10, 'page' => 1, 'total_pages' => 1, 'offset' => 0];
if ($isVerifiedPsych) {
    $whereSql = " WHERE p.status != 'hidden'";
    $params = [];
    if (in_array($filterStatus, ['new', 'pending', 'replied', 'flagged'], true)) {
        $whereSql .= ' AND p.status = ?';
        $params[] = $filterStatus;
    }
    if ($filterCat !== 'all' && in_array($filterCat, POST_CATEGORIES, true)) {
        $whereSql .= ' AND p.category = ?';
        $params[] = $filterCat;
    }
    $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM posts p' . $whereSql);
    $cntStmt->execute($params);
    $pgMeta = paginate_meta((int)$cntStmt->fetchColumn(), 10);

    $sql = "SELECT p.id, p.anon_post_code, p.title, p.category, p.content, p.is_anonymous, p.status, p.created_at,
                   CASE WHEN p.is_anonymous = 1 THEN NULL ELSE u.first_name END AS public_author,
                   (SELECT COUNT(*) FROM replies r WHERE r.post_id = p.id AND r.status = 'published') AS reply_count
            FROM posts p
            LEFT JOIN users u ON u.id = p.user_id AND p.is_anonymous = 0"
         . $whereSql . " ORDER BY CASE p.status WHEN 'new' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END, p.created_at DESC LIMIT " . (int)$pgMeta['per_page'] . ' OFFSET ' . (int)$pgMeta['offset'];
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $posts = $stmt->fetchAll();
}

// Preload published replies by post (only psychologist info, never user info)
$repliesByPost = [];
if ($posts) {
    $postIds = array_column($posts, 'id');
    $in = implode(',', array_fill(0, count($postIds), '?'));
    $rStmt = $pdo->prepare(
        "SELECT r.id, r.post_id, r.psychologist_id, r.content, r.created_at, u.first_name, u.last_name
         FROM replies r JOIN users u ON u.id = r.psychologist_id
         WHERE r.post_id IN ($in) AND r.status = 'published'
         ORDER BY r.created_at ASC"
    );
    $rStmt->execute($postIds);
    foreach ($rStmt->fetchAll() as $rep) {
        $repliesByPost[(int)$rep['post_id']][] = $rep;
    }
}

$pageTitle = 'Anonymous Posts';
$activeNav = 'posts';
$extraCss = ['css/psychologist/psychologist-posts.css'];
require __DIR__ . '/../includes/layouts/psych_header.php';
?>
        <div class="page-header">
            <div>
                <h1>Anonymous Posts</h1>
                <p>Review mental health concerns and respond professionally — anonymous user identities are strictly hidden</p>
            </div>
            <div class="page-header-stats">
                <span class="stat-badge total"><i class="bi bi-journal-text"></i> <?= count($posts) ?> Showing</span>
            </div>
        </div>

        <form method="GET" class="filter-bar">
            <div class="filter-btns">
                <?php foreach (['all' => 'All', 'new' => 'New', 'pending' => 'Pending', 'replied' => 'Replied', 'flagged' => 'Flagged'] as $k => $lbl): ?>
                    <a href="<?= e(url('psychologist/psychologist-posts.php?status=' . $k . '&category=' . urlencode($filterCat))) ?>"
                       class="filter-btn <?= $filterStatus === $k ? 'active' : '' ?>" style="text-decoration:none;"><?= e($lbl) ?></a>
                <?php endforeach; ?>
            </div>
            <input type="hidden" name="status" value="<?= e($filterStatus) ?>">
            <select name="category" id="filterCategory" onchange="this.form.submit()">
                <option value="all">All Categories</option>
                <?php foreach (POST_CATEGORIES as $cat): ?>
                    <option value="<?= e($cat) ?>" <?= $filterCat === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                <?php endforeach; ?>
            </select>
        </form>

        <div class="posts-container">
            <?php if (!$posts): ?>
                <div class="cc-empty-state">
                    <i class="bi bi-inbox"></i>
                    <h3>No posts match this filter</h3>
                    <p>Try switching status or category filters.</p>
                </div>
            <?php else: foreach ($posts as $p): ?>
                <div class="cc-card" id="post-<?= (int)$p['id'] ?>">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
                        <div>
                            <h3 style="margin:0 0 6px;"><?= e($p['title']) ?></h3>
                            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                                <span class="cc-code-pill"><?= e($p['anon_post_code']) ?></span>
                                <span class="cc-badge cc-badge-<?= e($p['status']) ?>"><?= e(ucfirst($p['status'])) ?></span>
                                <span class="cc-badge <?= $p['is_anonymous'] ? 'cc-badge-anon' : 'cc-badge-public' ?>">
                                    <i class="bi <?= $p['is_anonymous'] ? 'bi-incognito' : 'bi-person' ?>"></i>
                                    <?= $p['is_anonymous'] ? 'Anonymous Member' : e($p['public_author']) ?>
                                </span>
                                <span class="cc-badge cc-badge-public"><?= e($p['category']) ?></span>
                            </div>
                        </div>
                        <small style="color:#64748b;"><i class="bi bi-clock"></i> <?= e(time_ago($p['created_at'])) ?></small>
                    </div>

                    <p style="margin:14px 0;line-height:1.75;color:#334155;white-space:pre-line;"><?= e($p['content']) ?></p>

                    <?php if (!empty($repliesByPost[(int)$p['id']])): ?>
                        <div style="margin-top:12px;">
                            <small style="font-weight:700;color:#4f46e5;">Published Responses (<?= count($repliesByPost[(int)$p['id']]) ?>):</small>
                            <?php foreach ($repliesByPost[(int)$p['id']] as $rep): ?>
                                <div class="cc-reply-box">
                                    <div style="display:flex;justify-content:space-between;font-size:0.84rem;margin-bottom:4px;">
                                        <strong><?= e($rep['first_name'] . ' ' . $rep['last_name']) ?></strong>
                                        <span style="color:#64748b;"><?= e(time_ago($rep['created_at'])) ?></span>
                                    </div>
                                    <p style="margin:0;font-size:0.9rem;white-space:pre-line;"><?= e($rep['content']) ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:14px;padding-top:12px;border-top:1px solid #e2e8f0;flex-wrap:wrap;gap:8px;">
                        <?php if ($user['verification_status'] === 'verified'): ?>
                            <button type="button" class="cc-btn cc-btn-primary cc-btn-sm" data-modal-open="replyModal<?= (int)$p['id'] ?>">
                                <i class="bi bi-reply-fill"></i> Reply Now
                            </button>
                        <?php else: ?>
                            <span class="cc-badge cc-badge-pending"><i class="bi bi-lock"></i> Verification required to reply</span>
                        <?php endif; ?>
                        <button type="button" class="cc-btn cc-btn-danger cc-btn-sm" data-modal-open="flagModal<?= (int)$p['id'] ?>">
                            <i class="bi bi-flag"></i> Flag for Review
                        </button>
                    </div>
                </div>

                <!-- Reply Modal -->
                <div class="cc-modal-backdrop" id="replyModal<?= (int)$p['id'] ?>">
                    <div class="cc-modal">
                        <div class="cc-modal-header">
                            <h3>Respond to <?= e($p['anon_post_code']) ?></h3>
                            <button type="button" class="cc-modal-close" data-modal-close><i class="bi bi-x-lg"></i></button>
                        </div>
                        <p style="font-size:0.88rem;color:#64748b;margin-bottom:12px;">
                            <strong><?= e($p['title']) ?></strong><br>
                            <?= e(mb_strimwidth($p['content'], 0, 220, '...')) ?>
                        </p>
                        <form method="POST">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="reply">
                            <input type="hidden" name="post_id" value="<?= (int)$p['id'] ?>">
                            <div class="cc-form-group">
                                <label>Professional Guidance / Response *</label>
                                <textarea name="content" rows="6" minlength="10" maxlength="3000" placeholder="Write compassionate, evidence-based guidance without asking for the user's identity..." required></textarea>
                            </div>
                            <div style="display:flex;justify-content:flex-end;gap:8px;">
                                <button type="button" class="cc-btn cc-btn-light" data-modal-close>Cancel</button>
                                <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-send"></i> Send Reply</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Flag Modal -->
                <div class="cc-modal-backdrop" id="flagModal<?= (int)$p['id'] ?>">
                    <div class="cc-modal">
                        <div class="cc-modal-header">
                            <h3>Flag Post <?= e($p['anon_post_code']) ?></h3>
                            <button type="button" class="cc-modal-close" data-modal-close><i class="bi bi-x-lg"></i></button>
                        </div>
                        <form method="POST">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="report">
                            <input type="hidden" name="post_id" value="<?= (int)$p['id'] ?>">
                            <div class="cc-form-group">
                                <label>Reason</label>
                                <select name="reason" required>
                                    <option value="Imminent self-harm / crisis risk">Imminent self-harm / crisis risk</option>
                                    <option value="Abusive or harmful content">Abusive or harmful content</option>
                                    <option value="Spam or misuse">Spam or misuse</option>
                                    <option value="Personal contact info leaked">Personal contact info leaked</option>
                                </select>
                            </div>
                            <div class="cc-form-group">
                                <label>Moderation Note</label>
                                <textarea name="details" rows="3" placeholder="Provide brief context for the admin..."></textarea>
                            </div>
                            <div style="display:flex;justify-content:flex-end;gap:8px;">
                                <button type="button" class="cc-btn cc-btn-light" data-modal-close>Cancel</button>
                                <button type="submit" class="cc-btn cc-btn-danger">Flag Post</button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
        <?= render_pagination($pgMeta, 'psychologist/psychologist-posts.php') ?>
<?php require __DIR__ . '/../includes/layouts/psych_footer.php'; ?>
