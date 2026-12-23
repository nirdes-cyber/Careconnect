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

$stmtPosts = $pdo->prepare('SELECT COUNT(*) FROM posts WHERE user_id = ?');
$stmtPosts->execute([$uid]);
$totalPosts = (int)$stmtPosts->fetchColumn();

$stmtReplies = $pdo->prepare("SELECT COUNT(*) FROM replies r JOIN posts p ON p.id = r.post_id WHERE p.user_id = ? AND r.status = 'published'");
$stmtReplies->execute([$uid]);
$totalReplies = (int)$stmtReplies->fetchColumn();

$stmtAppts = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE user_id = ? AND status IN ('pending','confirmed','rescheduled')");
$stmtAppts->execute([$uid]);
$upcomingAppts = (int)$stmtAppts->fetchColumn();

$wellnessScore = max(0, min(100, (int)$user['wellness_score']));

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

$stmtUpAppts = $pdo->prepare(
    "SELECT a.*, u.first_name, u.last_name, u.specialization
     FROM appointments a
     JOIN users u ON u.id = a.psychologist_id
     WHERE a.user_id = ? AND a.status IN ('pending','confirmed','rescheduled','completed')
     ORDER BY CASE WHEN a.status = 'confirmed' THEN 0 WHEN a.status = 'pending' THEN 1 WHEN a.status = 'rescheduled' THEN 2 ELSE 3 END, a.appointment_date ASC
     LIMIT 3"
);
$stmtUpAppts->execute([$uid]);
$upcomingList = $stmtUpAppts->fetchAll();

$stmtMood = $pdo->prepare('SELECT * FROM mood_logs WHERE user_id = ? ORDER BY id DESC LIMIT 1');
$stmtMood->execute([$uid]);
$latestMood = $stmtMood->fetch();

$chartDays = isset($_GET['mood_days']) && in_array((int)$_GET['mood_days'], [7, 14, 30], true) ? (int)$_GET['mood_days'] : 7;
$moodChart = cc_mood_chart_data($uid, $chartDays);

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

        <!-- v3.0 Flat Sanctuary Welcome Strip -->
        <section class="cc-welcome-strip user">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-shield-lock"></i> Private Member Space</span>
                <h1>Hello, <?= e($user['first_name']) ?></h1>
                <p>Your safe, anonymous counseling space. Share openly and connect privately with verified psychologists whenever you need support.</p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric">
                    <strong class="counter" data-target="<?= $wellnessScore ?>"><?= $wellnessScore ?></strong>
                    <span>Wellness<?= $latestMood ? ' &bull; ' . e($latestMood['mood']) : '' ?></span>
                    <div class="cc-progress-track" style="margin-top:6px;height:5px;">
                        <div class="cc-progress-fill" style="width:<?= $wellnessScore ?>%;"></div>
                    </div>
                </div>
                <div style="display:flex;flex-direction:column;gap:8px;">
                    <a href="<?= e(url('dashboard/userdash/create-post.php')) ?>" class="cc-btn cc-btn-primary"><i class="bi bi-pencil-square"></i> New Post</a>
                    <a href="<?= e(url('dashboard/userdash/appointments.php')) ?>" class="cc-btn cc-btn-light"><i class="bi bi-calendar2-check"></i> Book Session</a>
                </div>
            </div>
        </section>

        <!-- Quick Action Pills -->
        <div class="cc-quick-pill-bar">
            <a href="<?= e(url('dashboard/userdash/create-post.php')) ?>" class="cc-quick-pill"><i class="bi bi-plus-circle"></i> Share Anonymously</a>
            <a href="<?= e(url('dashboard/userdash/my-posts.php')) ?>" class="cc-quick-pill"><i class="bi bi-journal-text"></i> My Posts (<?= $totalPosts ?>)</a>
            <a href="<?= e(url('dashboard/userdash/replies.php')) ?>" class="cc-quick-pill"><i class="bi bi-chat-heart"></i> Doctor Replies (<?= $totalReplies ?>)</a>
            <a href="<?= e(url('dashboard/userdash/messages.php')) ?>" class="cc-quick-pill"><i class="bi bi-chat-dots-fill"></i> Messages</a>
            <a href="<?= e(url('dashboard/userdash/reports.php')) ?>" class="cc-quick-pill"><i class="bi bi-file-earmark-medical"></i> My Reports</a>
            <a href="<?= e(url('public/organizations.php')) ?>" class="cc-quick-pill"><i class="bi bi-buildings"></i> Partner Centers</a>
            <a href="<?= e(url('dashboard/userdash/appointments.php')) ?>" class="cc-quick-pill"><i class="bi bi-calendar3"></i> Sessions (<?= $upcomingAppts ?>)</a>
            <a href="tel:1166" class="cc-quick-pill danger"><i class="bi bi-telephone-fill"></i> Helpline 1166</a>
        </div>

        <!-- Clean Flat KPI Strip -->
        <section class="cc-kpi-grid">
            <a href="<?= e(url('dashboard/userdash/my-posts.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-indigo"><i class="bi bi-journal-text"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Anonymous Posts</span>
                    <span class="cc-kpi-value counter" data-target="<?= $totalPosts ?>"><?= $totalPosts ?></span>
                    <span class="cc-kpi-sub good">Identity hidden</span>
                </div>
            </a>
            <a href="<?= e(url('dashboard/userdash/replies.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-teal"><i class="bi bi-chat-heart"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Replies Received</span>
                    <span class="cc-kpi-value counter" data-target="<?= $totalReplies ?>"><?= $totalReplies ?></span>
                    <span class="cc-kpi-sub good">Verified psychologists</span>
                </div>
            </a>
            <a href="<?= e(url('dashboard/userdash/appointments.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-amber"><i class="bi bi-calendar-event"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Upcoming Sessions</span>
                    <span class="cc-kpi-value counter" data-target="<?= $upcomingAppts ?>"><?= $upcomingAppts ?></span>
                    <span class="cc-kpi-sub"><?= $upcomingAppts > 0 ? 'Active schedule' : 'Book anytime' ?></span>
                </div>
            </a>
            <a href="<?= e(url('dashboard/userdash/profile.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-purple"><i class="bi bi-shield-check"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Identity Status</span>
                    <span class="cc-kpi-value" style="font-size:1.25rem;padding-top:4px;"><?= e(ucfirst($user['verification_status'])) ?></span>
                    <span class="cc-kpi-sub <?= $user['verification_status'] === 'verified' ? 'good' : 'warn' ?>">
                        <?= $user['verification_status'] === 'verified' ? 'Verified member' : 'Complete in profile' ?>
                    </span>
                </div>
            </a>
        </section>

        <!-- Daily Mood Check-In -->
        <div class="cc-card" style="margin-bottom:20px;">
            <div class="cc-card-header">
                <h3><i class="bi bi-heart-pulse"></i> Daily Mood Check-In</h3>
                <?php if ($latestMood): ?>
                    <span class="cc-badge cc-badge-anon">Last: <?= e($latestMood['mood']) ?> &bull; <?= e(time_ago($latestMood['created_at'])) ?></span>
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
                    <input type="text" name="note" maxlength="255" placeholder="Add a short private note about how your day is going (optional)...">
                    <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-check2-circle"></i> Save Check-In</button>
                </div>
            </form>
        </div>

        <!-- Mood Trend Chart (7 / 14 / 30 days) -->
        <div class="cc-card" style="margin-bottom:20px;">
            <div class="cc-card-header" style="flex-wrap:wrap;gap:10px;">
                <h3><i class="bi bi-graph-up-arrow"></i> Mood Trend (Last <?= $chartDays ?> Days)</h3>
                <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                    <?php foreach ([7, 14, 30] as $opt): ?>
                        <a href="<?= e(url('dashboard/userdash/user-dashboard.php?mood_days=' . $opt)) ?>" class="cc-btn <?= $chartDays === $opt ? 'cc-btn-primary' : 'cc-btn-light' ?> cc-btn-sm"><?= $opt ?>d</a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php if ($moodChart['total_entries'] === 0): ?>
                <p style="color:var(--cc-muted);font-size:0.88rem;margin:0;">Log your first mood check-in above to unlock your private wellness trend graph.</p>
            <?php else: ?>
                <div style="display:flex;gap:16px;flex-wrap:wrap;margin-bottom:10px;font-size:0.84rem;color:var(--cc-muted);">
                    <span>Avg: <strong style="color:var(--cc-text,#0f172a);"><?= $moodChart['avg'] ?>/100</strong></span>
                    <span>Low: <strong><?= $moodChart['min'] ?></strong></span>
                    <span>Peak: <strong><?= $moodChart['max'] ?></strong></span>
                    <span>Logs: <strong><?= $moodChart['total_entries'] ?></strong></span>
                    <span>Streak: <strong style="color:#0f766e;"><?= $moodChart['streak_days'] ?> day<?= $moodChart['streak_days'] === 1 ? '' : 's' ?></strong></span>
                </div>
                <?= render_mood_trend_svg($moodChart, '#4f46e5') ?>
                <?php if ($moodChart['counts']): ?>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;">
                        <?php foreach ($moodChart['counts'] as $mName => $mCnt): ?>
                            <span class="cc-code-pill"><?= e($mName) ?>: <?= (int)$mCnt ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- 2-Column Workspace -->
        <div class="cc-dash-grid">
            <div class="cc-card">
                <div class="cc-card-header">
                    <h3><i class="bi bi-journal-text"></i> Your Recent Posts</h3>
                    <a href="<?= e(url('dashboard/userdash/my-posts.php')) ?>" class="cc-link-more">View All <i class="bi bi-arrow-right"></i></a>
                </div>
                <form class="cc-search-bar" style="margin-bottom:14px;padding:4px 6px 4px 12px;" method="GET" action="<?= e(url('dashboard/userdash/user-dashboard.php')) ?>">
                    <i class="bi bi-search"></i>
                    <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search title, category, or anonymous code..." id="mainSearch">
                    <?php if ($search !== ''): ?>
                        <a href="<?= e(url('dashboard/userdash/user-dashboard.php')) ?>" class="cc-btn cc-btn-light cc-btn-sm">Clear</a>
                    <?php endif; ?>
                    <button class="cc-btn cc-btn-primary cc-btn-sm" type="submit">Find</button>
                </form>

                <?php if (!$recentPosts): ?>
                    <div class="cc-empty-state" style="padding:26px;">
                        <i class="bi bi-pencil-square"></i>
                        <h3><?= $search !== '' ? 'No matching posts found' : 'No posts yet' ?></h3>
                        <p><?= $search !== '' ? 'Try a different keyword or clear the search filter.' : 'Share your feelings anonymously to receive guidance from verified psychologists.' ?></p>
                        <?php if ($search !== ''): ?>
                            <a href="<?= e(url('dashboard/userdash/user-dashboard.php')) ?>" class="cc-btn cc-btn-light cc-btn-sm" style="margin-top:10px;">Clear Search</a>
                        <?php else: ?>
                            <a href="<?= e(url('dashboard/userdash/create-post.php')) ?>" class="cc-btn cc-btn-primary cc-btn-sm" style="margin-top:10px;">Create First Post</a>
                        <?php endif; ?>
                    </div>
                <?php else: foreach ($recentPosts as $p): $visStatus = cc_user_visible_post_status((string)$p['status']); ?>
                    <div class="cc-list-item">
                        <div class="cc-list-top">
                            <span class="cc-list-title"><?= e($p['title']) ?></span>
                            <span class="cc-badge cc-badge-<?= e($visStatus['class']) ?>"><?= e($visStatus['label']) ?></span>
                        </div>
                        <p class="cc-list-excerpt"><?= e(mb_strimwidth($p['content'], 0, 125, '...')) ?></p>
                        <div class="cc-list-meta">
                            <span class="cc-code-pill"><?= e($p['anon_post_code']) ?></span>
                            <span class="cc-badge cc-badge-public"><?= e($p['category']) ?></span>
                            <span><i class="bi bi-chat-dots"></i> <?= (int)$p['reply_count'] ?> repl<?= (int)$p['reply_count'] === 1 ? 'y' : 'ies' ?></span>
                            <span>&bull; <?= e(time_ago($p['created_at'])) ?></span>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>

            <div style="display:grid;gap:18px;">
                <div class="cc-card" style="margin:0;">
                    <div class="cc-card-header">
                        <h3><i class="bi bi-calendar2-check"></i> Counseling Sessions</h3>
                        <a href="<?= e(url('dashboard/userdash/appointments.php')) ?>" class="cc-link-more">Manage <i class="bi bi-arrow-right"></i></a>
                    </div>
                    <?php if (!$upcomingList): ?>
                        <p style="color:var(--cc-muted);font-size:0.88rem;margin:0;">No sessions scheduled yet.</p>
                    <?php else: foreach ($upcomingList as $a): ?>
                        <div class="cc-list-item">
                            <div class="cc-list-top">
                                <span class="cc-list-title"><?= e($a['first_name'] . ' ' . $a['last_name']) ?></span>
                                <span class="cc-badge cc-badge-<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span>
                            </div>
                            <div class="cc-list-meta" style="justify-content:space-between;">
                                <span><i class="bi bi-calendar3"></i> <?= e(format_date($a['appointment_date'])) ?> &bull; <?= e($a['appointment_time']) ?></span>
                                <?php if ($a['status'] === 'confirmed'): ?>
                                    <a href="<?= e(url('dashboard/userdash/session-chat.php?id=' . (int)$a['id'])) ?>" class="cc-btn cc-btn-primary cc-btn-sm"><i class="bi bi-chat-dots"></i> Private Chat</a>
                                <?php elseif ($a['status'] === 'completed'): ?>
                                    <a href="<?= e(url('dashboard/userdash/session-chat.php?id=' . (int)$a['id'])) ?>" class="cc-btn cc-btn-light cc-btn-sm"><i class="bi bi-file-text"></i> Transcript</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>

                <div class="cc-card" style="margin:0;">
                    <div class="cc-card-header">
                        <h3><i class="bi bi-chat-left-heart"></i> Latest Replies</h3>
                        <a href="<?= e(url('dashboard/userdash/replies.php')) ?>" class="cc-link-more">View All <i class="bi bi-arrow-right"></i></a>
                    </div>
                    <?php if (!$latestReplies): ?>
                        <p style="color:var(--cc-muted);font-size:0.88rem;margin:0;">Verified psychologists will respond to your posts soon.</p>
                    <?php else: foreach ($latestReplies as $r): ?>
                        <div class="cc-reply-box" style="margin-top:0;margin-bottom:10px;">
                            <div style="display:flex;justify-content:space-between;font-size:0.8rem;margin-bottom:4px;gap:6px;flex-wrap:wrap;">
                                <strong><?= e($r['first_name'] . ' ' . $r['last_name']) ?></strong>
                                <span style="color:var(--cc-muted);"><?= e(time_ago($r['created_at'])) ?></span>
                            </div>
                            <div style="font-size:0.76rem;color:var(--cc-primary);font-weight:700;margin-bottom:4px;"><?= e($r['post_title']) ?> (<?= e($r['anon_post_code']) ?>)</div>
                            <p style="font-size:0.85rem;margin:0;line-height:1.5;"><?= e(mb_strimwidth($r['content'], 0, 115, '...')) ?></p>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </div>

        <div class="cc-helpline-flat">
            <div>
                <h4><i class="bi bi-telephone-fill"></i> Need Immediate Crisis Support?</h4>
                <p>Call Nepal Suicide Prevention Helpline <strong>1166</strong> (free, confidential, 24/7) anytime you feel overwhelmed.</p>
            </div>
            <a href="<?= e(url('dashboard/userdash/create-post.php')) ?>" class="cc-btn cc-btn-primary cc-btn-sm">Share Anonymously</a>
        </div>
<?php require __DIR__ . '/../../includes/layouts/user_footer.php'; ?>
