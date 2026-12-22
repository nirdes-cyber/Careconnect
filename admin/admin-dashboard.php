<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('admin');
$pdo = db();

$totalUsers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
$totalPsychs = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'psychologist'")->fetchColumn();
$totalPosts = (int)$pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn();
$totalReplies = (int)$pdo->query('SELECT COUNT(*) FROM replies')->fetchColumn();
$pendingPsychs = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'psychologist' AND verification_status = 'pending'")->fetchColumn();
$pendingUsers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user' AND verification_status = 'pending'")->fetchColumn();
$openReports = (int)$pdo->query("SELECT COUNT(*) FROM reports WHERE status = 'open'")->fetchColumn();
$totalAppts = (int)$pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn();
$unreadMsgs = (int)$pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn();

$pendingQueue = $pdo->query(
    "SELECT id, first_name, last_name, email, role, id_type, license_number, specialization, created_at
     FROM users
     WHERE verification_status = 'pending' AND role IN ('user','psychologist')
     ORDER BY created_at DESC LIMIT 6"
)->fetchAll();

$recentAudit = $pdo->query(
    "SELECT a.*, u.first_name, u.last_name, u.role AS actor_role
     FROM audit_logs a
     LEFT JOIN users u ON u.id = a.actor_id
     ORDER BY a.id DESC LIMIT 8"
)->fetchAll();

$pageTitle = 'Admin Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/../includes/layouts/admin_header.php';
?>
        <!-- Executive Hero Banner -->
        <section class="cc-hero cc-hero-admin">
            <div class="cc-hero-content">
                <span class="cc-hero-eyebrow"><i class="bi bi-shield-check"></i> CareConnect Control Center</span>
                <h1>Welcome, <?= e($user['first_name']) ?></h1>
                <p>Verify users &amp; licensed psychologists, moderate flagged content, review inquiries, and keep the community safe and confidential.</p>
                <div class="cc-hero-actions">
                    <a href="<?= e(url('admin/admin-psychologists.php?verification=pending')) ?>" class="cc-hero-btn cc-hero-btn-white">
                        <i class="bi bi-person-badge"></i> Verify Doctors (<?= $pendingPsychs ?>)
                    </a>
                    <a href="<?= e(url('admin/admin-posts.php?tab=reports')) ?>" class="cc-hero-btn cc-hero-btn-glass">
                        <i class="bi bi-flag"></i> Open Reports (<?= $openReports ?>)
                    </a>
                </div>
            </div>
            <div class="cc-hero-badge-card">
                <i class="bi bi-shield-lock"></i>
                <div>
                    <div class="metric counter" data-target="<?= $pendingPsychs + $pendingUsers ?>"><?= $pendingPsychs + $pendingUsers ?></div>
                    <div class="label">Pending Verifications</div>
                </div>
            </div>
        </section>

        <!-- KPI Stats Grid -->
        <section class="cc-kpi-grid">
            <a href="<?= e(url('admin/admin-users.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon indigo"><i class="bi bi-people-fill"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Total Users</span>
                    <span class="cc-kpi-value counter" data-target="<?= $totalUsers ?>"><?= $totalUsers ?></span>
                    <span class="cc-kpi-sub <?= $pendingUsers > 0 ? 'warn' : 'good' ?>"><?= $pendingUsers ?> pending ID</span>
                </div>
            </a>
            <a href="<?= e(url('admin/admin-psychologists.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon green"><i class="bi bi-person-badge-fill"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Psychologists</span>
                    <span class="cc-kpi-value counter" data-target="<?= $totalPsychs ?>"><?= $totalPsychs ?></span>
                    <span class="cc-kpi-sub <?= $pendingPsychs > 0 ? 'warn' : 'good' ?>"><?= $pendingPsychs ?> pending review</span>
                </div>
            </a>
            <a href="<?= e(url('admin/admin-posts.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon amber"><i class="bi bi-journal-text"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Total Posts</span>
                    <span class="cc-kpi-value counter" data-target="<?= $totalPosts ?>"><?= $totalPosts ?></span>
                    <span class="cc-kpi-sub good"><?= $totalReplies ?> total replies</span>
                </div>
            </a>
            <a href="<?= e(url('admin/admin-reports.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon <?= $openReports > 0 ? 'rose' : 'purple' ?>"><i class="bi <?= $openReports > 0 ? 'bi-flag-fill' : 'bi-calendar2-check-fill' ?>"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Sessions / Reports</span>
                    <span class="cc-kpi-value counter" data-target="<?= $totalAppts ?>"><?= $totalAppts ?></span>
                    <span class="cc-kpi-sub <?= $openReports > 0 ? 'warn' : 'good' ?>"><?= $openReports ?> open reports</span>
                </div>
            </a>
        </section>

        <!-- Quick Management Tiles -->
        <div class="cc-card" style="margin-bottom:22px;">
            <div class="cc-card-header">
                <h3><i class="bi bi-lightning-charge"></i> Quick Admin Actions</h3>
                <?php if ($unreadMsgs > 0): ?>
                    <span class="cc-badge cc-badge-new"><?= $unreadMsgs ?> unread inbox message<?= $unreadMsgs === 1 ? '' : 's' ?></span>
                <?php endif; ?>
            </div>
            <div class="cc-kpi-grid" style="margin-bottom:0;">
                <a href="<?= e(url('admin/admin-users.php?verification=pending')) ?>" class="cc-quick-tile">
                    <i class="bi bi-person-check"></i><span>Verify Users (<?= $pendingUsers ?>)</span>
                </a>
                <a href="<?= e(url('admin/admin-psychologists.php?verification=pending')) ?>" class="cc-quick-tile">
                    <i class="bi bi-award"></i><span>Verify Doctors (<?= $pendingPsychs ?>)</span>
                </a>
                <a href="<?= e(url('admin/admin-reports.php')) ?>" class="cc-quick-tile">
                    <i class="bi bi-bar-chart-line"></i><span>Analytics &amp; CSV</span>
                </a>
                <a href="<?= e(url('admin/admin-settings.php#messages')) ?>" class="cc-quick-tile">
                    <i class="bi bi-envelope"></i><span>Inbox (<?= $unreadMsgs ?>)</span>
                </a>
            </div>
        </div>

        <!-- Main Grid -->
        <div class="cc-dash-grid">
            <div class="cc-card">
                <div class="cc-card-header">
                    <h3><i class="bi bi-shield-exclamation"></i> Pending Verification Queue</h3>
                    <span class="cc-badge cc-badge-pending"><?= count($pendingQueue) ?> Pending</span>
                </div>
                <?php if (!$pendingQueue): ?>
                    <div class="cc-empty-state" style="padding:28px;">
                        <i class="bi bi-patch-check"></i>
                        <h3>All caught up!</h3>
                        <p>Every user identity and psychologist credential has been reviewed.</p>
                    </div>
                <?php else: foreach ($pendingQueue as $q): ?>
                    <div class="cc-list-item">
                        <div class="cc-list-top" style="align-items:center;">
                            <div>
                                <span class="cc-list-title"><?= e($q['first_name'] . ' ' . $q['last_name']) ?></span>
                                <span class="cc-badge <?= $q['role'] === 'psychologist' ? 'cc-badge-new' : 'cc-badge-public' ?>" style="margin-left:6px;"><?= e(ucfirst($q['role'])) ?></span>
                                <div class="cc-list-meta" style="margin-top:4px;">
                                    <span><?= e($q['email']) ?></span>
                                    <?php if ($q['role'] === 'psychologist' && $q['license_number']): ?>
                                        <span class="cc-code-pill"><?= e($q['license_number']) ?></span>
                                    <?php elseif ($q['id_type']): ?>
                                        <span class="cc-badge cc-badge-anon"><?= e($q['id_type']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <a href="<?= e(url($q['role'] === 'psychologist' ? 'admin/admin-view-psychologist.php?id=' . (int)$q['id'] : 'admin/admin-view-user.php?id=' . (int)$q['id'])) ?>" class="cc-btn cc-btn-primary cc-btn-sm">
                                Review <i class="bi bi-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>

            <div class="cc-card">
                <div class="cc-card-header">
                    <h3><i class="bi bi-activity"></i> Recent System Activity</h3>
                </div>
                <?php if (!$recentAudit): ?>
                    <p style="color:var(--cc-muted);font-size:0.9rem;margin:0;">No recent activity recorded yet.</p>
                <?php else: foreach ($recentAudit as $log): ?>
                    <div class="cc-list-item" style="padding:11px 13px;">
                        <div class="cc-list-top">
                            <span style="font-weight:700;font-size:0.86rem;color:var(--cc-text);"><?= e(str_replace('_', ' ', ucfirst($log['action']))) ?></span>
                            <small style="color:var(--cc-muted);font-size:0.74rem;"><?= e(time_ago($log['created_at'])) ?></small>
                        </div>
                        <div style="font-size:0.8rem;color:var(--cc-muted);margin-top:3px;">
                            <?= $log['first_name'] ? e($log['first_name'] . ' ' . $log['last_name'] . ' (' . $log['actor_role'] . ')') : 'System' ?>
                            <?php if (!empty($log['details'])): ?> &mdash; <?= e($log['details']) ?><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
<?php require __DIR__ . '/../includes/layouts/admin_footer.php'; ?>
