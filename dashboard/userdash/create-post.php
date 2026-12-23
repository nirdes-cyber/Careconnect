<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('user');
$uid = (int)$user['id'];

$title = '';
$category = '';
$content = '';
$privacy = $user['default_anonymous'] ? 'anonymous' : 'public';

if (is_post()) {
    require_csrf();
    $title = trim($_POST['title'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $privacy = ($_POST['privacy'] ?? 'anonymous') === 'public' ? 'public' : 'anonymous';
    $isAnon = $privacy === 'anonymous' ? 1 : 0;

    if ($title === '' || mb_strlen($title) > 150) {
        flash('error', 'Please enter a post title (max 150 characters).');
    } elseif (!in_array($category, POST_CATEGORIES, true)) {
        flash('error', 'Please select a valid category.');
    } elseif (mb_strlen($content) < 10 || mb_strlen($content) > 2000) {
        flash('error', 'Post content must be between 10 and 2000 characters.');
    } else {
        $pdo = db();
        // Guarantee unique anonymous post code
        $anonCode = generate_anon_post_code();
        $check = $pdo->prepare('SELECT id FROM posts WHERE anon_post_code = ?');
        while (true) {
            $check->execute([$anonCode]);
            if (!$check->fetch()) {
                break;
            }
            $anonCode = generate_anon_post_code();
        }

        $stmt = $pdo->prepare(
            'INSERT INTO posts (anon_post_code, user_id, title, category, content, is_anonymous, status)
             VALUES (?, ?, ?, ?, ?, ?, \'new\')'
        );
        $stmt->execute([$anonCode, $uid, $title, $category, $content, $isAnon]);
        $postId = (int)$pdo->lastInsertId();

        // Notify ONLY verified psychologists (WITHOUT leaking user identity!)
        notify_verified_psychologists(
            'system',
            'New ' . ($isAnon ? 'Anonymous' : 'Public') . ' Post',
            'A new post [' . $anonCode . '] under ' . $category . ' is waiting for your reply.',
            'psychologist/psychologist-posts.php?status=new'
        );

        log_audit($uid, 'create_post', 'post', $postId, 'Created ' . ($isAnon ? 'anonymous' : 'public') . ' post ' . $anonCode);

        // Supportive distress / crisis early-care check
        $distress = cc_analyze_text_distress($title . ' ' . $content);
        if ($distress['critical'] > 0) {
            notify_admins(
                'report',
                'Priority Wellness Care Alert',
                'A recent post [' . $anonCode . '] triggered crisis-support keywords. Please review the Wellness Watchlist gently.',
                'admin/admin-watchlist.php'
            );
            $helpline = get_setting('helpline_number', '1166');
            flash('warning', "You are not alone — support is available right now. Free & confidential 24/7 Nepal Helpline: {$helpline}. Your post ($anonCode) is published safely.");
        } elseif ($distress['sad'] > 0) {
            $recentCut = date('Y-m-d H:i:s', time() - (14 * 86400));
            $cntSadStmt = $pdo->prepare('SELECT COUNT(*) FROM posts WHERE user_id = ? AND created_at >= ?');
            $cntSadStmt->execute([$uid, $recentCut]);
            if ((int)$cntSadStmt->fetchColumn() >= 2) {
                notify_admins(
                    'system',
                    'Wellness Monitoring Suggestion',
                    'A member posted multiple distressed updates recently (latest: ' . $anonCode . '). Consider a gentle check-in via Wellness Watchlist.',
                    'admin/admin-watchlist.php'
                );
            }
            flash('success', 'Your post has been published safely with code ' . $anonCode . '.');
        } else {
            flash('success', 'Your post has been published safely with code ' . $anonCode . '.');
        }
        redirect('dashboard/userdash/my-posts.php');
    }
}

$pageTitle = 'Create Post';
$activeNav = 'create-post';
require __DIR__ . '/../../includes/layouts/user_header.php';
?>
        <div class="page-header">
            <div>
                <h1>Create Post</h1>
                <p>Share your thoughts anonymously or publicly — verified psychologists will respond</p>
            </div>
        </div>

        <div class="create-post-container">
            <div class="post-form-card">
                <form method="POST" action="<?= e(url('dashboard/userdash/create-post.php')) ?>" id="postForm">
                    <?= csrf_field() ?>

                    <div class="form-group">
                        <label for="postTitle">Post Title <span class="required">*</span></label>
                        <input type="text" id="postTitle" name="title" maxlength="150" value="<?= e($title) ?>" data-char-target="titleCount" placeholder="What's on your mind?" required>
                        <small class="char-count" id="titleCount">0/150</small>
                    </div>

                    <div class="form-group">
                        <label for="postCategory">Category <span class="required">*</span></label>
                        <select id="postCategory" name="category" required>
                            <option value="">Select a category</option>
                            <?php foreach (POST_CATEGORIES as $cat): ?>
                                <option value="<?= e($cat) ?>" <?= $category === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="postContent">Content <span class="required">*</span></label>
                        <textarea id="postContent" name="content" rows="7" maxlength="2000" minlength="10" data-char-target="contentCount" placeholder="Describe what you're going through..." required><?= e($content) ?></textarea>
                        <small class="char-count" id="contentCount">0/2000</small>
                    </div>

                    <div class="form-group">
                        <label>Privacy Setting</label>
                        <div class="privacy-options">
                            <label class="privacy-option">
                                <input type="radio" name="privacy" value="anonymous" <?= $privacy === 'anonymous' ? 'checked' : '' ?>>
                                <div class="privacy-label">
                                    <i class="bi bi-incognito"></i>
                                    <div>
                                        <strong>Anonymous (Recommended)</strong>
                                        <small>Only a unique code (e.g. CC-<?= date('Y') ?>-XXXXXX) is shown to psychologists</small>
                                    </div>
                                </div>
                            </label>
                            <label class="privacy-option">
                                <input type="radio" name="privacy" value="public" <?= $privacy === 'public' ? 'checked' : '' ?>>
                                <div class="privacy-label">
                                    <i class="bi bi-person"></i>
                                    <div>
                                        <strong>Public</strong>
                                        <small>Your first name will be shown alongside the post</small>
                                    </div>
                                </div>
                            </label>
                        </div>
                    </div>

                    <div class="form-actions">
                        <a href="<?= e(url('dashboard/userdash/user-dashboard.php')) ?>" class="btn-cancel-form">
                            <i class="bi bi-x-circle"></i> Cancel
                        </a>
                        <button type="submit" class="btn-submit" id="submitPostBtn">
                            <i class="bi bi-send"></i> Publish Post
                        </button>
                    </div>
                </form>
            </div>

            <div class="tips-sidebar">
                <div class="tips-card">
                    <h3><i class="bi bi-lightbulb"></i> Tips for Your Post</h3>
                    <div class="tips-list">
                        <div class="tip-item">
                            <span class="tip-num">1</span>
                            <div><h4>Be Honest</h4><p>Share openly to get the most helpful guidance</p></div>
                        </div>
                        <div class="tip-item">
                            <span class="tip-num">2</span>
                            <div><h4>Stay Safe</h4><p>Avoid writing your real phone number or address inside the post text</p></div>
                        </div>
                        <div class="tip-item">
                            <span class="tip-num">3</span>
                            <div><h4>Be Specific</h4><p>Mention how long you've felt this way and what triggers it</p></div>
                        </div>
                        <div class="tip-item">
                            <span class="tip-num">4</span>
                            <div><h4>Be Patient</h4><p>Verified psychologists typically respond within 24–48 hours</p></div>
                        </div>
                    </div>
                </div>
                <div class="tips-card">
                    <h3><i class="bi bi-shield-check"></i> Privacy Guarantee</h3>
                    <div class="privacy-info">
                        <p><i class="bi bi-check-circle"></i> Anonymous posts never expose your name, email, or phone</p>
                        <p><i class="bi bi-check-circle"></i> Only Admin-verified psychologists can respond</p>
                        <p><i class="bi bi-check-circle"></i> You can edit or delete your post anytime</p>
                    </div>
                </div>
            </div>
        </div>
<?php require __DIR__ . '/../../includes/layouts/user_footer.php'; ?>
