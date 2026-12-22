<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('user');
$uid = (int)$user['id'];
$pdo = db();

// Handle daily mood check-in
if (is_post() && ($_POST['action'] ?? '') === 'mood_checkin') {
    require_csrf();
    $moodMap = [
        'Great'    => 95,
        'Good'     => 85,
        'Okay'     => 70,
        'Stressed' => 55,
        'Anxious'  => 50,
        'Low'      => 40,
    ];
    $mood = $_POST['mood'] ?? '';
    $note = trim($_POST['note'] ?? '');
    if (!isset($moodMap[$mood])) {
        flash('error', 'Please select a valid mood.');
    } else {
        $score = $moodMap[$mood];
        $stmt = $pdo->prepare('INSERT INTO mood_logs (user_id, mood, score, note) VALUES (?, ?, ?, ?)');
        $stmt->execute([$uid, $mood, $score, $note !== '' ? mb_substr($note, 0, 255) : null]);

        // Smooth average of recent 7 mood entries
        $avgStmt = $pdo->prepare('SELECT AVG(score) FROM (SELECT score FROM mood_logs WHERE user_id = ? ORDER BY id DESC LIMIT 7) t');
        $avgStmt->execute([$uid]);
        $newScore = (int)round((float)$avgStmt->fetchColumn());
        $pdo->prepare('UPDATE users SET wellness_score = ? WHERE id = ?')->execute([$newScore, $uid]);

        flash('success', "Check-in saved! You're feeling $mood. Your wellness score is now $newScore.");
        redirect('dashboard/userdash/user-dashboard.php');
    }
}

// Fetch real stats
$stmtPosts = $pdo->prepare('SELECT COUNT(*) FROM posts WHERE user_id = ?');
$stmtPosts->execute([$uid]);
$totalPosts = (int)$stmtPosts->fetchColumn();

$stmtReplies = $pdo->prepare("SELECT COUNT(*) FROM replies r JOIN posts p ON p.id = r.post_id WHERE p.user_id = ? AND r.status = 'published'");
$stmtReplies->execute([$uid]);
$totalReplies = (int)$stmtReplies->fetchColumn();

$stmtAppts = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE user_id = ? AND status IN ('pending','confirmed','rescheduled')");
$stmtAppts->execute([$uid]);
$upcomingAppts = (int)$stmtAppts->fetchColumn();

$wellnessScore = (int)$user['wellness_score'];

// Optional search
$search = trim($_GET['q'] ?? '');
$recentPostsSql = "SELECT p.*, (SELECT COUNT(*) FROM replies r WHERE r.post_id = p.id AND r.status = 'published') AS reply_count
                   FROM posts p WHERE p.user_id = ?";
$params = [$uid];
if ($search !== '') {
    $recentPostsSql .= ' AND (p.title LIKE ? OR p.content LIKE ? OR p.category LIKE ? OR p.anon_post_code LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
$recentPostsSql .= ' ORDER BY p.created_at DESC, p.id DESC LIMIT 5';
$stmtRecent = $pdo->prepare($recentPostsSql);
$stmtRecent->execute($params);
$recentPosts = $stmtRecent->fetchAll();

// Latest replies
$stmtLatestReplies = $pdo->prepare(
    "SELECT r.*, p.title AS post_title, p.anon_post_code, u.first_name, u.last_name, u.specialization
     FROM replies r
     JOIN posts p ON p.id = r.post_id
     JOIN users u ON u.id = r.psychologist_id
     WHERE p.user_id = ? AND r.status = 'published'
     ORDER BY r.created_at DESC LIMIT 3"
);
$stmtLatestReplies->execute([$uid]);
$latestReplies = $stmtLatestReplies->fetchAll();

// Upcoming appointments
$stmtUpAppts = $pdo->prepare(
    "SELECT a.*, u.first_name, u.last_name, u.specialization
     FROM appointments a
     JOIN users u ON u.id = a.psychologist_id
     WHERE a.user_id = ? AND a.status IN ('pending','confirmed','rescheduled')
     ORDER BY a.appointment_date ASC, a.appointment_time ASC LIMIT 3"
);
$stmtUpAppts->execute([$uid]);
$upcomingList = $stmtUpAppts->fetchAll();

// Latest mood
$stmtMood = $pdo->prepare('SELECT * FROM mood_logs WHERE user_id = ? ORDER BY id DESC LIMIT 1');
$stmtMood->execute([$uid]);
$latestMood = $stmtMood->fetch();

$moodOptions = [
    'Great'    => '😄',
    'Good'     => '🙂',
    'Okay'     => '😐',
    'Stressed' => '😫',
    'Anxious'  => '😰',
    'Low'      => '😔',
];

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/../../includes/layouts/user_header.php';
?>
        <?php if ($user['verification_status'] !== 'verified'): ?>
            <div class="cc-verification-banner">
                <div>
                    <strong><i class="bi bi-shield-exclamation"></i> Identity Verification <?= e(ucfirst($user['verification_status'])) ?>:</strong>
                    <?= $user['verification_status'] === 'pending'
                        ? 'Your identity details are under admin review. You can still post anonymously while we verify.'
                        : 'Submit your ID details in your profile to earn a verified member badge and strengthen community trust.' ?>
                </div>
                <a href="<?= e(url('dashboard/userdash/profile.php')) ?>" class="cc-btn cc-btn-warning cc-btn-sm">Verify Identity</a>
            </div>
        <?php endif; ?>

        <!-- Hero Banner -->
        <section class="cc-hero cc-hero-user">
            <div class="cc-hero-content">
                <span class="cc-hero-eyebrow"><i class="bi bi-incognito"></i> Safe &amp; Anonymous Space</span>
                <h1>Welcome back, <?= e($user['first_name']) ?>!</h1>
                <p>Share how you're feeling without judgment. Your identity stays protected while verified psychologists guide you forward.</p>
                <div class="cc-hero-actions">
                    <a href="<?= e(url('dashboard/userdash/create-post.php')) ?>" class="cc-hero-btn cc-hero-btn-white">
                        <i class="bi bi-pencil-square"></i> New Anonymous Post
                    </a>
                    <a href="<?= e(url('dashboard/userdash/appointments.php')) ?>" class="cc-hero-btn cc-hero-btn-glass">
                        <i class="bi bi-calendar2-check"></i> Book Session
                    </a>
                </div>
            </div>
            <div class="cc-hero-badge-card">
                <i class="bi bi-emoji-smile"></i>
                <div>
                    <div class="metric counter" data-target="<?= $wellnessScore ?>"><?= $wellnessScore ?></div>
                    <div class="label">Wellness Score<?= $latestMood ? ' &bull; ' . e($latestMood['mood']) : '' ?></div>
                </div>
            </div>
        </section>

        <!-- Search Bar -->
        <form class="cc-search-bar" method="GET" action="<?= e(url('dashboard/userdash/user-dashboard.php')) ?>">
            <i class="bi bi-search"></i>
            <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search your posts by title, category, or anonymous code..." id="mainSearch">
            <?php if ($search !== ''): ?>
                <a href="<?= e(url('dashboard/userdash/user-dashboard.php')) ?>" class="cc-btn cc-btn-light cc-btn-sm">Clear</a>
            <?php endif; ?>
            <button class="cc-btn cc-btn-primary cc-btn-sm" type="submit"><i class="bi bi-arrow-right"></i></button>
        </form>

        <!-- KPI Stats Grid -->
        <section class="cc-kpi-grid">
            <a href="<?= e(url('dashboard/userdash/my-posts.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon indigo"><i class="bi bi-journal-text"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Total Posts</span>
                    <span class="cc-kpi-value counter" data-target="<?= $totalPosts ?>"><?= $totalPosts ?></span>
                    <span class="cc-kpi-sub good"><i class="bi bi-shield-lock"></i> Private &amp; secure</span>
                </div>
            </a>
            <a href="<?= e(url('dashboard/userdash/replies.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon green"><i class="bi bi-chat-heart"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Replies Received</span>
                    <span class="cc-kpi-value counter" data-target="<?= $totalReplies ?>"><?= $totalReplies ?></span>
                    <span class="cc-kpi-sub good"><i class="bi bi-patch-check"></i> Verified pros</span>
                </div>
            </a>
            <a href="<?= e(url('dashboard/userdash/appointments.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon amber"><i class="bi bi-calendar-event"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Upcoming Sessions</span>
                    <span class="cc-kpi-value counter" data-target="<?= $upcomingAppts ?>"><?= $upcomingAppts ?></span>
                    <span class="cc-kpi-sub"><?= $upcomingAppts > 0 ? 'Scheduled' : 'Book anytime' ?></span>
                </div>
            </a>
            <a href="<?= e(url('dashboard/userdash/profile.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon purple"><i class="bi bi-shield-check"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Identity Status</span>
                    <span class="cc-kpi-value" style="font-size:1.25rem;padding-top:4px;"><?= e(ucfirst($user['verification_status'])) ?></span>
                    <span class="cc-kpi-sub <?= $user['verification_status'] === 'verified' ? 'good' : 'warn' ?>">
                        <?= $user['verification_status'] === 'verified' ? 'Verified member' : 'Manage in profile' ?>
                    </span>
                </div>
            </a>
        </section>

        <!-- Daily Mood Check-In -->
        <div class="cc-card" style="margin-bottom:22px;">
            <div class="cc-card-header">
                <h3><i class="bi bi-heart-pulse"></i> Daily Mood Check-In</h3>
                <?php if ($latestMood): ?>
                    <span class="cc-badge cc-badge-anon">Last check-in: <?= e($latestMood['mood']) ?> &bull; <?= e(time_ago($latestMood['created_at'])) ?></span>
                <?php endif; ?>
            </div>
            <form method="POST" action="<?= e(url('dashboard/userdash/user-dashboard.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="mood_checkin">
                <div class="cc-mood-grid">
                    <?php foreach ($moodOptions as $mLabel => $mEmoji): $mId = 'mood_' . strtolower($mLabel); ?>
                        <div class="cc-mood-option">
                            <input type="radio" id="<?= e($mId) ?>" name="mood" value="<?= e($mLabel) ?>" <?= ($latestMood['mood'] ?? '') === $mLabel ? 'checked' : '' ?> required>
                            <label for="<?= e($mId) ?>">
                                <span class="emoji"><?= $mEmoji ?></span>
                                <span><?= e($mLabel) ?></span>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="cc-mood-submit-row">
                    <input type="text" name="note" maxlength="255" placeholder="Add a short private note about your day (optional)...">
                    <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-check2-circle"></i> Save Check-In</button>
                </div>
            </form>
        </div>

        <!-- Main Content Grid -->
        <div class="cc-dash-grid">
            <!-- Recent Posts -->
            <div class="cc-card">
                <div class="cc-card-header">
                    <h3><i class="bi bi-journal-text"></i> Recent Posts</h3>
                    <a href="<?= e(url('dashboard/userdash/my-posts.php')) ?>" class="cc-link-more">View All <i class="bi bi-arrow-right"></i></a>
                </div>
                <?php if (!$recentPosts): ?>
                    <div class="cc-empty-state" style="padding:28px;">
                        <i class="bi bi-pencil-square"></i>
                        <h3><?= $search !== '' ? 'No matching posts found' : 'No posts yet' ?></h3>
                        <p>Share your feelings anonymously to receive guidance from verified psychologists.</p>
                        <a href="<?= e(url('dashboard/userdash/create-post.php')) ?>" class="cc-btn cc-btn-primary cc-btn-sm" style="margin-top:12px;">Create First Post</a>
                    </div>
                <?php else: ?>
                    <?php foreach ($recentPosts as $p): ?>
                        <div class="cc-list-item">
                            <div class="cc-list-top">
                                <span class="cc-list-title"><?= e($p['title']) ?></span>
                                <span class="cc-badge cc-badge-<?= e($p['status']) ?>"><?= e(ucfirst($p['status'])) ?></span>
                            </div>
                            <p class="cc-list-excerpt"><?= e(mb_strimwidth($p['content'], 0, 125, '...')) ?></p>
                            <div class="cc-list-meta">
                                <span class="cc-code-pill"><?= e($p['anon_post_code']) ?></span>
                                <span class="cc-badge cc-badge-public"><?= e($p['category']) ?></span>
                                <span><i class="bi bi-chat-dots"></i> <?= (int)$p['reply_count'] ?> repl<?= (int)$p['reply_count'] === 1 ? 'y' : 'ies' ?></span>
                                <span>&bull; <?= e(time_ago($p['created_at'])) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Right Column -->
            <div style="display:grid;gap:20px;">
                <div class="cc-card" style="margin:0;">
                    <div class="cc-card-header">
                        <h3><i class="bi bi-chat-left-heart"></i> Latest Replies</h3>
                        <a href="<?= e(url('dashboard/userdash/replies.php')) ?>" class="cc-link-more">View All <i class="bi bi-arrow-right"></i></a>
                    </div>
                    <?php if (!$latestReplies): ?>
                        <p style="color:var(--cc-muted);font-size:0.9rem;margin:0;">No psychologist replies yet. Verified professionals will respond soon.</p>
                    <?php else: ?>
                        <?php foreach ($latestReplies as $r): ?>
                            <div class="cc-reply-box" style="margin-top:0;margin-bottom:10px;">
                                <div style="display:flex;justify-content:space-between;font-size:0.82rem;margin-bottom:4px;gap:6px;flex-wrap:wrap;">
                                    <strong><?= e($r['first_name'] . ' ' . $r['last_name']) ?></strong>
                                    <span style="color:var(--cc-muted);"><?= e(time_ago($r['created_at'])) ?></span>
                                </div>
                                <div style="font-size:0.78rem;color:var(--cc-primary);font-weight:600;margin-bottom:5px;"><?= e($r['post_title']) ?> (<?= e($r['anon_post_code']) ?>)</div>
                                <p style="font-size:0.86rem;margin:0;line-height:1.5;"><?= e(mb_strimwidth($r['content'], 0, 120, '...')) ?></p>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="cc-card" style="margin:0;">
                    <div class="cc-card-header">
                        <h3><i class="bi bi-calendar2-check"></i> Upcoming Sessions</h3>
                        <a href="<?= e(url('dashboard/userdash/appointments.php')) ?>" class="cc-link-more">Manage <i class="bi bi-arrow-right"></i></a>
                    </div>
                    <?php if (!$upcomingList): ?>
                        <p style="color:var(--cc-muted);font-size:0.9rem;margin:0;">No upcoming sessions scheduled.</p>
                    <?php else: ?>
                        <?php foreach ($upcomingList as $a): ?>
                            <div class="cc-list-item">
                                <div class="cc-list-top">
                                    <span class="cc-list-title"><?= e($a['first_name'] . ' ' . $a['last_name']) ?></span>
                                    <span class="cc-badge cc-badge-<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span>
                                </div>
                                <div class="cc-list-meta">
                                    <span><i class="bi bi-calendar3"></i> <?= e(format_date($a['appointment_date'])) ?></span>
                                    <span><i class="bi bi-clock"></i> <?= e($a['appointment_time']) ?></span>
                                    <span><?= e($a['session_type']) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="cc-helpline-box">
            <div>
                <h4 style="margin:0;color:#fff;"><i class="bi bi-telephone-fill"></i> Need Immediate Crisis Support?</h4>
                <p>If you are experiencing severe distress or thoughts of self-harm, call Nepal Suicide Prevention Helpline <strong>1166</strong> (free &amp; confidential, 24/7).</p>
            </div>
            <a href="<?= e(url('dashboard/userdash/create-post.php')) ?>" class="cc-hero-btn cc-hero-btn-white">Share Anonymously</a>
        </div>
<?php require __DIR__ . '/../../includes/layouts/user_footer.php'; ?>
