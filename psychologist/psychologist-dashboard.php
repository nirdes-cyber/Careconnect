<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('psychologist');
$pid = (int)$user['id'];
$pdo = db();

$newPosts = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'new'")->fetchColumn();
$totalPosts = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status != 'hidden'")->fetchColumn();

$stmtMyReplies = $pdo->prepare('SELECT COUNT(*) FROM replies WHERE psychologist_id = ?');
$stmtMyReplies->execute([$pid]);
$myRepliesCount = (int)$stmtMyReplies->fetchColumn();

$stmtAppts = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE psychologist_id = ? AND status IN ('pending','confirmed','rescheduled')");
$stmtAppts->execute([$pid]);
$upcomingAppts = (int)$stmtAppts->fetchColumn();

$stmtHelpful = $pdo->prepare('SELECT COUNT(*) FROM replies WHERE psychologist_id = ? AND is_helpful = 1');
$stmtHelpful->execute([$pid]);
$helpfulCount = (int)$stmtHelpful->fetchColumn();

$helpfulPct = $myRepliesCount > 0 ? min(100, (int)round(($helpfulCount / $myRepliesCount) * 100)) : 0;

$ratStmt = $pdo->prepare('SELECT COUNT(*), AVG(rating) FROM doctor_ratings WHERE psychologist_id = ?');
$ratStmt->execute([$pid]);
[$ratingCount, $ratingAvgRaw] = $ratStmt->fetch(PDO::FETCH_NUM);
$ratingCount = (int)$ratingCount;
$ratingAvg = $ratingCount > 0 ? round((float)$ratingAvgRaw, 1) : 0.0;

// STRICT VERIFICATION & ANONYMITY: Only verified clinicians preview anonymous posts.
$recentPosts = [];
if ($user['verification_status'] === 'verified') {
    $recentPosts = $pdo->query(
        "SELECT p.id, p.anon_post_code, p.title, p.category, p.content, p.is_anonymous, p.status, p.created_at,
                CASE WHEN p.is_anonymous = 1 THEN NULL ELSE u.first_name END AS public_author
         FROM posts p
         LEFT JOIN users u ON u.id = p.user_id AND p.is_anonymous = 0
         WHERE p.status IN ('new','pending')
         ORDER BY p.created_at DESC, p.id DESC
         LIMIT 5"
    )->fetchAll();
}

// Upcoming appointments (anonymous sessions hide client identity)
$stmtUp = $pdo->prepare(
    "SELECT a.id, a.booking_code, a.appointment_date, a.appointment_time, a.session_type, a.is_anonymous, a.status,
            CASE WHEN a.is_anonymous = 1 THEN NULL ELSE u.first_name END AS client_first,
            CASE WHEN a.is_anonymous = 1 THEN NULL ELSE u.last_name END AS client_last
     FROM appointments a
     LEFT JOIN users u ON u.id = a.user_id AND a.is_anonymous = 0
     WHERE a.psychologist_id = ? AND a.status IN ('pending','confirmed','rescheduled','completed')
     ORDER BY CASE WHEN a.status = 'confirmed' THEN 0 WHEN a.status = 'pending' THEN 1 WHEN a.status = 'rescheduled' THEN 2 ELSE 3 END, a.appointment_date ASC
     LIMIT 4"
);
$stmtUp->execute([$pid]);
$upList = $stmtUp->fetchAll();

$pageTitle = 'Psychologist Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/../includes/layouts/psych_header.php';
?>
        <!-- v3.0 Flat Clinical Welcome Strip -->
        <section class="cc-welcome-strip psych">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker">
                    <i class="bi bi-patch-check-fill"></i>
                    <?= $user['verification_status'] === 'verified' ? 'Verified Clinician Portal' : 'Verification ' . e(ucfirst($user['verification_status'])) ?>
                </span>
                <h1><?= e($user['first_name'] . ' ' . $user['last_name']) ?></h1>
                <p><?= e($user['specialization'] ?: 'Licensed Mental Health Professional') ?>. Triage anonymous member posts and conduct real-time private sessions safely.</p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric">
                    <strong class="counter" data-target="<?= $newPosts ?>"><?= $newPosts ?></strong>
                    <span>Awaiting Reply</span>
                </div>
                <div style="display:flex;flex-direction:column;gap:8px;">
                    <a href="<?= e(url('psychologist/psychologist-posts.php')) ?>" class="cc-btn cc-btn-primary"><i class="bi bi-journal-text"></i> Open Queue</a>
                    <a href="<?= e(url('psychologist/psychologist-appointments.php')) ?>" class="cc-btn cc-btn-light"><i class="bi bi-calendar2-check"></i> Sessions</a>
                </div>
            </div>
        </section>

        <!-- Quick Clinical Pills -->
        <div class="cc-quick-pill-bar">
            <a href="<?= e(url('psychologist/psychologist-posts.php?status=new')) ?>" class="cc-quick-pill teal"><i class="bi bi-envelope-paper"></i> New Cases (<?= $newPosts ?>)</a>
            <a href="<?= e(url('psychologist/messages.php')) ?>" class="cc-quick-pill teal"><i class="bi bi-chat-dots-fill"></i> Messages</a>
            <a href="<?= e(url('psychologist/reports.php')) ?>" class="cc-quick-pill teal"><i class="bi bi-file-earmark-medical"></i> Patient Reports</a>
            <a href="<?= e(url('psychologist/psychologist-appointments.php')) ?>" class="cc-quick-pill teal"><i class="bi bi-calendar2-check"></i> Sessions (<?= $upcomingAppts ?>)</a>
            <a href="<?= e(url('psychologist/psychologist-replies.php')) ?>" class="cc-quick-pill teal"><i class="bi bi-reply-all"></i> My Replies (<?= $myRepliesCount ?>)</a>
            <a href="<?= e(url('psychologist/psychologist-profile.php')) ?>" class="cc-quick-pill teal"><i class="bi bi-person-badge"></i> Credentials</a>
        </div>

        <!-- Flat Clinical KPI Strip -->
        <section class="cc-kpi-grid">
            <a href="<?= e(url('psychologist/psychologist-posts.php?status=new')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-indigo"><i class="bi bi-envelope-paper"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">New Posts</span>
                    <span class="cc-kpi-value counter" data-target="<?= $newPosts ?>"><?= $newPosts ?></span>
                    <span class="cc-kpi-sub <?= $newPosts > 0 ? 'warn' : 'good' ?>"><?= $newPosts > 0 ? 'Needs guidance' : 'All caught up' ?></span>
                </div>
            </a>
            <a href="<?= e(url('psychologist/psychologist-posts.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-sky"><i class="bi bi-folder2-open"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Active Cases</span>
                    <span class="cc-kpi-value counter" data-target="<?= $totalPosts ?>"><?= $totalPosts ?></span>
                    <span class="cc-kpi-sub">Identity protected</span>
                </div>
            </a>
            <a href="<?= e(url('psychologist/psychologist-replies.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-teal"><i class="bi bi-chat-left-heart"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Replies Given</span>
                    <span class="cc-kpi-value counter" data-target="<?= $myRepliesCount ?>"><?= $myRepliesCount ?></span>
                    <span class="cc-kpi-sub good"><?= $helpfulCount ?> marked helpful<?= $ratingCount > 0 ? ' &middot; ' . $ratingAvg . '★ (' . $ratingCount . ')' : '' ?></span>
                </div>
            </a>
            <a href="<?= e(url('psychologist/psychologist-appointments.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-amber"><i class="bi bi-calendar2-check"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Upcoming Sessions</span>
                    <span class="cc-kpi-value counter" data-target="<?= $upcomingAppts ?>"><?= $upcomingAppts ?></span>
                    <span class="cc-kpi-sub"><?= $upcomingAppts > 0 ? 'Active bookings' : 'Schedule open' ?></span>
                </div>
            </a>
        </section>

        <!-- 2-Column Clinical Workspace -->
        <div class="cc-dash-grid">
            <div class="cc-card">
                <div class="cc-card-header">
                    <h3><i class="bi bi-envelope-paper"></i> Priority Anonymous Queue</h3>
                    <a href="<?= e(url('psychologist/psychologist-posts.php')) ?>" class="cc-link-more">View Queue <i class="bi bi-arrow-right"></i></a>
                </div>
                <?php if ($user['verification_status'] !== 'verified'): ?>
                    <div class="cc-empty-state" style="padding:26px;">
                        <i class="bi bi-shield-lock"></i>
                        <h3>Verification Pending</h3>
                        <p>Anonymous member cases unlock once an administrator verifies your professional credentials.</p>
                        <a href="<?= e(url('psychologist/psychologist-profile.php')) ?>" class="cc-btn cc-btn-primary cc-btn-sm" style="margin-top:10px;">Update Credentials</a>
                    </div>
                <?php elseif (!$recentPosts): ?>
                    <div class="cc-empty-state" style="padding:26px;">
                        <i class="bi bi-check2-circle"></i>
                        <h3>All caught up!</h3>
                        <p>No unanswered anonymous posts are waiting right now.</p>
                    </div>
                <?php else: foreach ($recentPosts as $p): ?>
                    <div class="cc-list-item">
                        <div class="cc-list-top">
                            <span class="cc-list-title"><?= e($p['title']) ?></span>
                            <span class="cc-badge cc-badge-<?= e($p['status']) ?>"><?= e(ucfirst($p['status'])) ?></span>
                        </div>
                        <p class="cc-list-excerpt"><?= e(mb_strimwidth($p['content'], 0, 145, '...')) ?></p>
                        <div class="cc-list-meta" style="justify-content:space-between;">
                            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                                <span class="cc-code-pill"><?= e($p['anon_post_code']) ?></span>
                                <span class="cc-badge cc-badge-anon"><i class="bi bi-incognito"></i> <?= $p['is_anonymous'] ? 'Anonymous Member' : e($p['public_author']) ?></span>
                                <span class="cc-badge cc-badge-public"><?= e($p['category']) ?></span>
                            </div>
                            <a href="<?= e(url('psychologist/psychologist-posts.php?status=all#post-' . (int)$p['id'])) ?>" class="cc-btn cc-btn-primary cc-btn-sm">Respond</a>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>

            <div style="display:grid;gap:18px;">
                <div class="cc-card" style="margin:0;">
                    <div class="cc-card-header">
                        <h3><i class="bi bi-calendar-check"></i> Counseling Sessions</h3>
                        <a href="<?= e(url('psychologist/psychologist-appointments.php')) ?>" class="cc-link-more">Manage <i class="bi bi-arrow-right"></i></a>
                    </div>
                    <?php if (!$upList): ?>
                        <p style="color:var(--cc-muted);font-size:0.88rem;margin:0;">No upcoming counseling sessions yet.</p>
                    <?php else: foreach ($upList as $a): ?>
                        <div class="cc-list-item">
                            <div class="cc-list-top">
                                <span class="cc-list-title">
                                    <?= $a['is_anonymous'] ? 'Anonymous Client' : e(trim($a['client_first'] . ' ' . $a['client_last'])) ?>
                                </span>
                                <span class="cc-badge cc-badge-<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span>
                            </div>
                            <div class="cc-list-meta" style="justify-content:space-between;">
                                <span><span class="cc-code-pill"><?= e($a['booking_code']) ?></span> <?= e(format_date($a['appointment_date'])) ?> <?= e($a['appointment_time']) ?></span>
                                <?php if ($a['status'] === 'confirmed'): ?>
                                    <a href="<?= e(url('psychologist/session-chat.php?id=' . (int)$a['id'])) ?>" class="cc-btn cc-btn-primary cc-btn-sm"><i class="bi bi-chat-dots"></i> Chat</a>
                                <?php elseif ($a['status'] === 'completed'): ?>
                                    <a href="<?= e(url('psychologist/session-chat.php?id=' . (int)$a['id'])) ?>" class="cc-btn cc-btn-light cc-btn-sm">Transcript</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>

                <div class="cc-card" style="margin:0;">
                    <div class="cc-card-header">
                        <h3><i class="bi bi-graph-up-arrow"></i> Helpful Impact</h3>
                    </div>
                    <div class="cc-progress-item">
                        <div class="cc-progress-head">
                            <span>Replies Marked Helpful</span>
                            <span><?= $helpfulCount ?> / <?= $myRepliesCount ?> (<?= $helpfulPct ?>%)</span>
                        </div>
                        <div class="cc-progress-track">
                            <div class="cc-progress-fill teal" style="width:<?= $helpfulPct ?>%;"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
<?php require __DIR__ . '/../includes/layouts/psych_footer.php'; ?>
