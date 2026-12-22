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

// Upcoming appointments (anonymous sessions hide client identity — portable across MySQL & SQLite)
$stmtUp = $pdo->prepare(
    "SELECT a.id, a.booking_code, a.appointment_date, a.appointment_time, a.session_type, a.is_anonymous, a.status,
            CASE WHEN a.is_anonymous = 1 THEN NULL ELSE u.first_name END AS client_first,
            CASE WHEN a.is_anonymous = 1 THEN NULL ELSE u.last_name END AS client_last
     FROM appointments a
     LEFT JOIN users u ON u.id = a.user_id AND a.is_anonymous = 0
     WHERE a.psychologist_id = ? AND a.status IN ('pending','confirmed','rescheduled')
     ORDER BY a.appointment_date ASC LIMIT 4"
);
$stmtUp->execute([$pid]);
$upList = $stmtUp->fetchAll();

$pageTitle = 'Psychologist Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/../includes/layouts/psych_header.php';
?>
        <!-- Hero Banner -->
        <section class="cc-hero cc-hero-psych">
            <div class="cc-hero-content">
                <span class="cc-hero-eyebrow">
                    <i class="bi bi-patch-check-fill"></i>
                    <?= $user['verification_status'] === 'verified' ? 'Verified Clinician' : 'Verification ' . e(ucfirst($user['verification_status'])) ?>
                </span>
                <h1>Welcome, <?= e($user['first_name'] . ' ' . $user['last_name']) ?></h1>
                <p><?= e($user['specialization'] ?: 'Licensed Mental Health Professional') ?>. Review anonymous cases safely and provide compassionate, evidence-based support.</p>
                <div class="cc-hero-actions">
                    <a href="<?= e(url('psychologist/psychologist-posts.php')) ?>" class="cc-hero-btn cc-hero-btn-white">
                        <i class="bi bi-journal-text"></i> Review Cases (<?= $newPosts ?>)
                    </a>
                    <a href="<?= e(url('psychologist/psychologist-appointments.php')) ?>" class="cc-hero-btn cc-hero-btn-glass">
                        <i class="bi bi-calendar2-check"></i> Manage Sessions
                    </a>
                </div>
            </div>
            <div class="cc-hero-badge-card">
                <i class="bi bi-envelope-open-heart"></i>
                <div>
                    <div class="metric counter" data-target="<?= $newPosts ?>"><?= $newPosts ?></div>
                    <div class="label">Awaiting Reply</div>
                </div>
            </div>
        </section>

        <!-- KPI Grid -->
        <section class="cc-kpi-grid">
            <a href="<?= e(url('psychologist/psychologist-posts.php?status=new')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon indigo"><i class="bi bi-envelope-paper"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">New Posts</span>
                    <span class="cc-kpi-value counter" data-target="<?= $newPosts ?>"><?= $newPosts ?></span>
                    <span class="cc-kpi-sub <?= $newPosts > 0 ? 'warn' : 'good' ?>"><?= $newPosts > 0 ? 'Needs guidance' : 'All caught up' ?></span>
                </div>
            </a>
            <a href="<?= e(url('psychologist/psychologist-posts.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon sky"><i class="bi bi-folder2-open"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Active Cases</span>
                    <span class="cc-kpi-value counter" data-target="<?= $totalPosts ?>"><?= $totalPosts ?></span>
                    <span class="cc-kpi-sub"><i class="bi bi-incognito"></i> Identity protected</span>
                </div>
            </a>
            <a href="<?= e(url('psychologist/psychologist-replies.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon green"><i class="bi bi-chat-left-heart"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Replies Given</span>
                    <span class="cc-kpi-value counter" data-target="<?= $myRepliesCount ?>"><?= $myRepliesCount ?></span>
                    <span class="cc-kpi-sub good"><i class="bi bi-hand-thumbs-up"></i> <?= $helpfulCount ?> marked helpful</span>
                </div>
            </a>
            <a href="<?= e(url('psychologist/psychologist-appointments.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon amber"><i class="bi bi-calendar2-check"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Upcoming Sessions</span>
                    <span class="cc-kpi-value counter" data-target="<?= $upcomingAppts ?>"><?= $upcomingAppts ?></span>
                    <span class="cc-kpi-sub"><?= $upcomingAppts > 0 ? 'Active bookings' : 'Schedule open' ?></span>
                </div>
            </a>
        </section>

        <!-- Main Grid -->
        <div class="cc-dash-grid">
            <div class="cc-card">
                <div class="cc-card-header">
                    <h3><i class="bi bi-envelope-paper"></i> Posts Waiting for Guidance</h3>
                    <a href="<?= e(url('psychologist/psychologist-posts.php')) ?>" class="cc-link-more">Open Queue <i class="bi bi-arrow-right"></i></a>
                </div>
                <?php if (!$recentPosts): ?>
                    <div class="cc-empty-state" style="padding:28px;">
                        <i class="bi bi-check2-circle"></i>
                        <h3>All caught up!</h3>
                        <p>No new unanswered anonymous posts right now.</p>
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

            <div style="display:grid;gap:20px;">
                <div class="cc-card" style="margin:0;">
                    <div class="cc-card-header">
                        <h3><i class="bi bi-calendar-check"></i> Upcoming Appointments</h3>
                        <a href="<?= e(url('psychologist/psychologist-appointments.php')) ?>" class="cc-link-more">Manage <i class="bi bi-arrow-right"></i></a>
                    </div>
                    <?php if (!$upList): ?>
                        <p style="color:var(--cc-muted);font-size:0.9rem;margin:0;">No upcoming counseling sessions yet.</p>
                    <?php else: foreach ($upList as $a): ?>
                        <div class="cc-list-item">
                            <div class="cc-list-top">
                                <span class="cc-list-title">
                                    <?= $a['is_anonymous'] ? 'Anonymous Client' : e(trim($a['client_first'] . ' ' . $a['client_last'])) ?>
                                </span>
                                <span class="cc-badge cc-badge-<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span>
                            </div>
                            <div class="cc-list-meta">
                                <span class="cc-code-pill"><?= e($a['booking_code']) ?></span>
                                <span><i class="bi bi-calendar3"></i> <?= e(format_date($a['appointment_date'])) ?></span>
                                <span><?= e($a['appointment_time']) ?></span>
                                <span>&bull; <?= e($a['session_type']) ?></span>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>

                <div class="cc-card" style="margin:0;">
                    <div class="cc-card-header">
                        <h3><i class="bi bi-lightning-charge"></i> Quick Actions</h3>
                    </div>
                    <div class="cc-quick-actions">
                        <a href="<?= e(url('psychologist/psychologist-posts.php?status=new')) ?>" class="cc-quick-tile">
                            <i class="bi bi-reply-fill"></i><span>Reply to Posts</span>
                        </a>
                        <a href="<?= e(url('psychologist/psychologist-appointments.php')) ?>" class="cc-quick-tile">
                            <i class="bi bi-camera-video"></i><span>Sessions</span>
                        </a>
                        <a href="<?= e(url('psychologist/psychologist-profile.php')) ?>" class="cc-quick-tile">
                            <i class="bi bi-person-badge"></i><span>Credentials</span>
                        </a>
                        <a href="<?= e(url('psychologist/psychologist-settings.php')) ?>" class="cc-quick-tile">
                            <i class="bi bi-gear"></i><span>Settings</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
<?php require __DIR__ . '/../includes/layouts/psych_footer.php'; ?>
