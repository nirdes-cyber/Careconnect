<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('admin');
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'quick_approve') {
        $targetId = (int)($_POST['target_id'] ?? 0);
        $chk = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role IN ('user','psychologist','org_admin') LIMIT 1");
        $chk->execute([$targetId]);
        $t = $chk->fetch();
        if ($t) {
            $wasVerified = ($t['verification_status'] === 'verified');
            $pdo->prepare("UPDATE users SET verification_status = 'verified', status = 'active', verified_at = ?, verified_by = ?, updated_at = ? WHERE id = ?")
                ->execute([sql_now(), (int)$user['id'], sql_now(), $targetId]);
            $fullName = trim($t['first_name'] . ' ' . $t['last_name']);
            if ($t['role'] === 'psychologist') {
                create_notification($targetId, 'verification', 'Credentials Verified!', 'Your psychologist account is approved! You can now respond to anonymous posts and accept appointments.', 'psychologist/psychologist-posts.php');
                if (!$wasVerified) {
                    $specText = trim((string)($t['specialization'] ?? '')) ?: 'Mental Health Support';
                    notify_active_users('system', 'New Verified Doctor Available!', $fullName . ' (' . $specText . ') has been verified by Admin and is now available for anonymous counseling sessions.', 'dashboard/userdash/appointments.php');
                }
                cc_send_approval_email((string)$t['email'], $fullName, 'Psychologist');
                log_audit((int)$user['id'], 'verify_psychologist', 'user', $targetId, 'Quick approved ' . $t['email']);
            } elseif ($t['role'] === 'org_admin') {
                $orgId = (int)($t['organization_id'] ?? 0);
                if ($orgId > 0) {
                    $pdo->prepare("UPDATE organizations SET status = 'active', updated_at = ? WHERE id = ?")->execute([sql_now(), $orgId]);
                    log_audit((int)$user['id'], 'approve_organization', 'organization', $orgId, 'Quick approved organization via dashboard');
                }
                create_notification($targetId, 'verification', 'Organization Approved!', 'Your partner organization has been approved by Super Admin. Your Organization Portal is now live.', 'org/org-dashboard.php');
                cc_send_approval_email((string)$t['email'], $fullName, 'Partner Organization');
            } else {
                create_notification($targetId, 'verification', 'Identity Verified!', 'Your account has been approved by Super Admin. You now have full CareConnect access.', 'dashboard/userdash/user-dashboard.php');
                cc_send_approval_email((string)$t['email'], $fullName, 'Member');
                log_audit((int)$user['id'], 'verify_user', 'user', $targetId, 'Quick approved ' . $t['email']);
            }
            flash('success', $fullName . ' approved! ' . cc_mail_status_note());
        }
        redirect('admin/admin-dashboard.php');
    }
}

$totalUsers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
$totalPsychs = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'psychologist'")->fetchColumn();
$verifiedUsers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user' AND verification_status = 'verified'")->fetchColumn();
$verifiedPsychs = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'psychologist' AND verification_status = 'verified'")->fetchColumn();
$totalPosts = (int)$pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn();
$totalReplies = (int)$pdo->query('SELECT COUNT(*) FROM replies')->fetchColumn();
$pendingPsychs = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'psychologist' AND verification_status = 'pending'")->fetchColumn();
$pendingUsers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user' AND verification_status = 'pending'")->fetchColumn();
$pendingOrgs = (int)$pdo->query("SELECT COUNT(*) FROM organizations WHERE status = 'pending'")->fetchColumn();
$openReports = (int)$pdo->query("SELECT COUNT(*) FROM reports WHERE status = 'open'")->fetchColumn();
$totalReports = (int)$pdo->query('SELECT COUNT(*) FROM reports')->fetchColumn();
$totalAppts = (int)$pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn();
$unreadMsgs = (int)$pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn();
$watchlistPreview = cc_get_wellness_watchlist(14);

$userVerifPct = $totalUsers > 0 ? (int)round(($verifiedUsers / $totalUsers) * 100) : 0;
$psychVerifPct = $totalPsychs > 0 ? (int)round(($verifiedPsychs / $totalPsychs) * 100) : 0;
$resolvedPct = $totalReports > 0 ? (int)round((($totalReports - $openReports) / $totalReports) * 100) : 0;

$pendingQueue = $pdo->query(
    "SELECT u.id, u.first_name, u.last_name, u.email, u.role, u.id_type, u.license_number, u.specialization, u.auth_provider, u.created_at, o.name AS org_name
     FROM users u
     LEFT JOIN organizations o ON o.id = u.organization_id
     WHERE u.verification_status = 'pending' AND u.role IN ('user','psychologist','org_admin')
     ORDER BY u.created_at DESC, u.id DESC LIMIT 15"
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
        <!-- v3.0 Flat Executive Operations Strip -->
        <section class="cc-welcome-strip admin">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-shield-check"></i> Operations Control Center</span>
                <h1>Welcome, <?= e($user['first_name']) ?></h1>
                <p>Oversee identity &amp; credential verification, moderate flagged posts, review inquiries, and monitor live system health.</p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric">
                    <strong class="counter" data-target="<?= $pendingPsychs + $pendingUsers + $pendingOrgs ?>"><?= $pendingPsychs + $pendingUsers + $pendingOrgs ?></strong>
                    <span>Pending Reviews</span>
                </div>
                <div style="display:flex;flex-direction:column;gap:8px;">
                    <a href="<?= e(url('admin/admin-psychologists.php?verification=pending')) ?>" class="cc-btn cc-btn-primary"><i class="bi bi-person-badge"></i> Verify Doctors</a>
                    <a href="<?= e(url('admin/admin-posts.php?tab=reports')) ?>" class="cc-btn cc-btn-light"><i class="bi bi-flag"></i> Reports (<?= $openReports ?>)</a>
                </div>
            </div>
        </section>

        <!-- Quick Ops Pills -->
        <div class="cc-quick-pill-bar">
            <a href="<?= e(url('admin/admin-watchlist.php')) ?>" class="cc-quick-pill <?= $watchlistPreview ? 'danger' : '' ?>"><i class="bi bi-heart-pulse-fill"></i> Watchlist (<?= count($watchlistPreview) ?>)</a>
            <a href="<?= e(url('admin/admin-organizations.php')) ?>" class="cc-quick-pill <?= $pendingOrgs > 0 ? 'danger' : '' ?>"><i class="bi bi-buildings"></i> Organizations<?= $pendingOrgs > 0 ? " ($pendingOrgs pending)" : '' ?></a>
            <a href="<?= e(url('admin/admin-users.php?verification=pending')) ?>" class="cc-quick-pill"><i class="bi bi-person-check"></i> Pending Users (<?= $pendingUsers ?>)</a>
            <a href="<?= e(url('admin/admin-psychologists.php?verification=pending')) ?>" class="cc-quick-pill"><i class="bi bi-award"></i> Pending Doctors (<?= $pendingPsychs ?>)</a>
            <a href="<?= e(url('admin/admin-reports.php')) ?>" class="cc-quick-pill"><i class="bi bi-bar-chart-line"></i> Analytics &amp; CSV</a>
            <a href="<?= e(url('admin/admin-settings.php#messages')) ?>" class="cc-quick-pill"><i class="bi bi-envelope"></i> Inbox (<?= $unreadMsgs ?>)</a>
            <span class="cc-quick-pill cc-quick-pill-static"><i class="bi bi-broadcast"></i> WS <?= WS_ENABLED ? 'Configured' : 'Disabled' ?></span>
        </div>

        <?php if (defined('IS_VERCEL') && IS_VERCEL && DB_DRIVER === 'sqlite'): ?>
        <div class="cc-alert cc-alert-warning" style="margin-bottom:16px;" role="alert">
            <i class="bi bi-database-exclamation"></i>
            <span><strong>Vercel Temporary SQLite Mode Active:</strong> Serverless containers use isolated <code>/tmp</code> storage, so accounts registered on one container may not appear across restarts until you connect a permanent Cloud MySQL database (TiDB Cloud) in Vercel Environment Variables.</span>
        </div>
        <?php endif; ?>

        <?php if ($watchlistPreview): ?>
        <!-- Supportive Wellness Watchlist Alert Card -->
        <div class="cc-card" style="margin-bottom:20px;border-left:4px solid #e11d48 !important;">
            <div class="cc-card-header">
                <h3><i class="bi bi-heart-pulse-fill"></i> Suggested Wellness Monitoring (<?= count($watchlistPreview) ?> Member<?= count($watchlistPreview) === 1 ? '' : 's' ?>)</h3>
                <a href="<?= e(url('admin/admin-watchlist.php')) ?>" class="cc-link-more">Open Watchlist <i class="bi bi-arrow-right"></i></a>
            </div>
            <?php foreach (array_slice($watchlistPreview, 0, 3) as $wp):
                $wCls = $wp['level'] === 'Critical' ? 'flagged' : ($wp['level'] === 'High Priority' ? 'pending' : 'new');
            ?>
                <div class="cc-list-item" style="padding:11px 14px;">
                    <div class="cc-list-top" style="align-items:center;">
                        <div>
                            <span class="cc-list-title"><?= e($wp['name']) ?></span>
                            <span class="cc-badge cc-badge-<?= e($wCls) ?>" style="margin-left:6px;"><?= e($wp['level']) ?></span>
                            <span class="cc-code-pill" style="margin-left:4px;">Score <?= (int)$wp['care_score'] ?>/100</span>
                            <div class="cc-list-meta" style="margin-top:3px;"><?= e(implode(' · ', $wp['reasons'])) ?></div>
                        </div>
                        <a href="<?= e(url('admin/admin-watchlist.php')) ?>" class="cc-btn cc-btn-primary cc-btn-sm">Check In</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Clean Flat KPI Strip -->
        <section class="cc-kpi-grid">
            <a href="<?= e(url('admin/admin-users.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-indigo"><i class="bi bi-people-fill"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Total Users</span>
                    <span class="cc-kpi-value counter" data-target="<?= $totalUsers ?>"><?= $totalUsers ?></span>
                    <span class="cc-kpi-sub <?= $pendingUsers > 0 ? 'warn' : 'good' ?>"><?= $pendingUsers ?> pending ID</span>
                </div>
            </a>
            <a href="<?= e(url('admin/admin-psychologists.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-teal"><i class="bi bi-person-badge-fill"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Psychologists</span>
                    <span class="cc-kpi-value counter" data-target="<?= $totalPsychs ?>"><?= $totalPsychs ?></span>
                    <span class="cc-kpi-sub <?= $pendingPsychs > 0 ? 'warn' : 'good' ?>"><?= $pendingPsychs ?> pending review</span>
                </div>
            </a>
            <a href="<?= e(url('admin/admin-posts.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-amber"><i class="bi bi-journal-text"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Total Posts</span>
                    <span class="cc-kpi-value counter" data-target="<?= $totalPosts ?>"><?= $totalPosts ?></span>
                    <span class="cc-kpi-sub good"><?= $totalReplies ?> replies</span>
                </div>
            </a>
            <a href="<?= e(url('admin/admin-reports.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon <?= $openReports > 0 ? 'soft-rose' : 'soft-purple' ?>"><i class="bi <?= $openReports > 0 ? 'bi-flag-fill' : 'bi-calendar2-check-fill' ?>"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Sessions / Reports</span>
                    <span class="cc-kpi-value counter" data-target="<?= $totalAppts ?>"><?= $totalAppts ?></span>
                    <span class="cc-kpi-sub <?= $openReports > 0 ? 'warn' : 'good' ?>"><?= $openReports ?> open reports</span>
                </div>
            </a>
        </section>

        <!-- Flat Verification & Safety Progress Strip -->
        <div class="cc-card" style="margin-bottom:20px;">
            <div class="cc-card-header">
                <h3><i class="bi bi-speedometer2"></i> Platform Health Snapshot</h3>
                <a href="<?= e(url('public/health.php')) ?>" target="_blank" rel="noopener" class="cc-link-more">Health JSON <i class="bi bi-box-arrow-up-right"></i></a>
            </div>
            <div class="cc-progress-grid">
                <div class="cc-progress-item">
                    <div class="cc-progress-head"><span>User Verification</span><span><?= $verifiedUsers ?> / <?= $totalUsers ?> (<?= $userVerifPct ?>%)</span></div>
                    <div class="cc-progress-track"><div class="cc-progress-fill" style="width:<?= $userVerifPct ?>%;"></div></div>
                </div>
                <div class="cc-progress-item">
                    <div class="cc-progress-head"><span>Doctor Verification</span><span><?= $verifiedPsychs ?> / <?= $totalPsychs ?> (<?= $psychVerifPct ?>%)</span></div>
                    <div class="cc-progress-track"><div class="cc-progress-fill teal" style="width:<?= $psychVerifPct ?>%;"></div></div>
                </div>
                <div class="cc-progress-item">
                    <div class="cc-progress-head"><span>Report Resolution</span><span><?= $totalReports > 0 ? ($totalReports - $openReports) . " / $totalReports ($resolvedPct%)" : 'No reports' ?></span></div>
                    <div class="cc-progress-track"><div class="cc-progress-fill <?= $openReports > 0 ? 'amber' : 'teal' ?>" style="width:<?= $totalReports > 0 ? $resolvedPct : 0 ?>%;"></div></div>
                </div>
            </div>
        </div>

        <!-- 2-Column Ops Workspace -->
        <div class="cc-dash-grid">
            <div class="cc-card">
                <div class="cc-card-header">
                    <h3><i class="bi bi-shield-exclamation"></i> Pending Verification Queue</h3>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <span class="cc-badge cc-badge-pending"><?= $pendingPsychs + $pendingUsers + $pendingOrgs ?> Pending</span>
                        <?php if ($pendingPsychs + $pendingUsers > 6): ?>
                            <a href="<?= e(url('admin/admin-psychologists.php?verification=pending')) ?>" class="cc-link-more">View All</a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (!$pendingQueue): ?>
                    <div class="cc-empty-state" style="padding:26px;">
                        <i class="bi bi-patch-check"></i>
                        <h3>All caught up!</h3>
                        <p>Every user identity and psychologist credential has been reviewed.</p>
                    </div>
                <?php else: foreach ($pendingQueue as $q): ?>
                    <div class="cc-list-item">
                        <div class="cc-list-top" style="align-items:center;">
                            <div>
                                <span class="cc-list-title"><?= e($q['role'] === 'org_admin' && !empty($q['org_name']) ? $q['org_name'] : ($q['first_name'] . ' ' . $q['last_name'])) ?></span>
                                <span class="cc-badge <?= $q['role'] === 'psychologist' ? 'cc-badge-new' : ($q['role'] === 'org_admin' ? 'cc-badge-pending' : 'cc-badge-public') ?>" style="margin-left:6px;"><?= e($q['role'] === 'org_admin' ? 'Organization' : ucfirst($q['role'])) ?></span>
                                <div class="cc-list-meta" style="margin-top:4px;">
                                    <span><?= e($q['email']) ?></span>
                                    <?php if ($q['role'] === 'psychologist' && $q['license_number']): ?>
                                        <span class="cc-code-pill"><?= e($q['license_number']) ?></span>
                                    <?php elseif ($q['id_type']): ?>
                                        <span class="cc-badge cc-badge-anon"><?= e($q['id_type']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                <form method="POST" class="cc-inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="quick_approve">
                                    <input type="hidden" name="target_id" value="<?= (int)$q['id'] ?>">
                                    <button type="submit" class="cc-btn cc-btn-success cc-btn-sm"><i class="bi bi-check-circle"></i> Approve</button>
                                </form>
                                <?php $revHref = match ($q['role']) {
                                    'psychologist' => 'admin/admin-view-psychologist.php?id=' . (int)$q['id'],
                                    'org_admin'    => 'admin/admin-organizations.php',
                                    default        => 'admin/admin-view-user.php?id=' . (int)$q['id'],
                                }; ?>
                                <a href="<?= e(url($revHref)) ?>" class="cc-btn cc-btn-primary cc-btn-sm">
                                    Review <i class="bi bi-arrow-right"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>

            <div class="cc-card">
                <div class="cc-card-header">
                    <h3><i class="bi bi-activity"></i> Recent System Activity</h3>
                </div>
                <?php if (!$recentAudit): ?>
                    <p style="color:var(--cc-muted);font-size:0.88rem;margin:0;">No recent activity recorded yet.</p>
                <?php else: foreach ($recentAudit as $log): ?>
                    <div class="cc-list-item" style="padding:10px 13px;">
                        <div class="cc-list-top">
                            <span style="font-weight:700;font-size:0.85rem;color:var(--cc-text);"><?= e(str_replace('_', ' ', ucfirst($log['action']))) ?></span>
                            <small style="color:var(--cc-muted);font-size:0.74rem;"><?= e(time_ago($log['created_at'])) ?></small>
                        </div>
                        <div style="font-size:0.79rem;color:var(--cc-muted);margin-top:3px;">
                            <?= $log['first_name'] ? e($log['first_name'] . ' ' . $log['last_name'] . ' (' . $log['actor_role'] . ')') : 'System' ?>
                            <?php if (!empty($log['details'])): ?> &mdash; <?= e($log['details']) ?><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
<?php require __DIR__ . '/../includes/layouts/admin_footer.php'; ?>
