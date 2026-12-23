<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('org_admin');
$pdo = db();

$orgId = (int)($user['organization_id'] ?? 0);
$orgStmt = $pdo->prepare('SELECT * FROM organizations WHERE id = ? LIMIT 1');
$orgStmt->execute([$orgId]);
$org = $orgStmt->fetch();

if (!$org || $org['status'] !== 'active') {
    flash('error', 'Your organization is inactive or suspended. Please contact Super Admin.');
    logout_user();
    redirect('public/login.php');
}

$dCountStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'psychologist' AND organization_id = ?");
$dCountStmt->execute([$orgId]);
$totalDocs = (int)$dCountStmt->fetchColumn();

$dActStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'psychologist' AND organization_id = ? AND status = 'active' AND verification_status = 'verified'");
$dActStmt->execute([$orgId]);
$activeDocs = (int)$dActStmt->fetchColumn();

$apStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM appointments a
     JOIN users u ON u.id = a.psychologist_id
     WHERE u.organization_id = ?"
);
$apStmt->execute([$orgId]);
$totalSessions = (int)$apStmt->fetchColumn();

$logStmt = $pdo->prepare(
    "SELECT a.*, u.first_name, u.last_name
     FROM audit_logs a
     LEFT JOIN users u ON u.id = a.actor_id
     WHERE a.actor_id = ? OR u.organization_id = ?
     ORDER BY a.id DESC LIMIT 6"
);
$logStmt->execute([(int)$user['id'], $orgId]);
$recentLogs = $logStmt->fetchAll();

$pageTitle = 'Organization Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/../includes/layouts/org_header.php';
?>
        <section class="cc-welcome-strip psych">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-building-fill"></i> <?= e(ucfirst($org['org_type'])) ?> &middot; <?= e($org['org_code']) ?></span>
                <h1><?= e($org['name']) ?></h1>
                <p>Manage doctors under your organization, grant or revoke counseling access safely, and track all access activity (monitored by Super Admin).</p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric">
                    <strong><?= $activeDocs ?> / <?= $totalDocs ?></strong>
                    <span>Active Doctors</span>
                </div>
                <a href="<?= e(url('org/org-doctors.php')) ?>" class="cc-btn cc-btn-primary"><i class="bi bi-person-plus"></i> Add Doctor</a>
            </div>
        </section>

        <section class="cc-kpi-grid" style="grid-template-columns:repeat(3,minmax(0,1fr));">
            <a href="<?= e(url('org/org-doctors.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-teal"><i class="bi bi-person-badge-fill"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Total Doctors</span>
                    <span class="cc-kpi-value"><?= $totalDocs ?></span>
                    <span class="cc-kpi-sub good"><?= $activeDocs ?> active</span>
                </div>
            </a>
            <div class="cc-kpi-card">
                <div class="cc-kpi-icon soft-indigo"><i class="bi bi-calendar2-check"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Org Sessions</span>
                    <span class="cc-kpi-value"><?= $totalSessions ?></span>
                    <span class="cc-kpi-sub">Strictly anonymized</span>
                </div>
            </div>
            <a href="<?= e(url('org/org-activity.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-amber"><i class="bi bi-shield-check"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Organization Status</span>
                    <span class="cc-kpi-value" style="font-size:1.3rem;">Active</span>
                    <span class="cc-kpi-sub good">Scoped isolation enabled</span>
                </div>
            </a>
        </section>

        <div class="cc-card">
            <div class="cc-card-header">
                <h3><i class="bi bi-clock-history"></i> Recent Organization Access Activity</h3>
                <a href="<?= e(url('org/org-activity.php')) ?>" class="cc-link-more">View All <i class="bi bi-arrow-right"></i></a>
            </div>
            <?php if (!$recentLogs): ?>
                <p style="color:var(--cc-muted);margin:0;">No organization activity recorded yet.</p>
            <?php else: foreach ($recentLogs as $lg): ?>
                <div class="cc-list-item" style="padding:11px 14px;">
                    <div class="cc-list-top">
                        <strong><?= e(ucwords(str_replace('_', ' ', $lg['action']))) ?></strong>
                        <small style="color:var(--cc-muted);"><?= e(time_ago($lg['created_at'])) ?></small>
                    </div>
                    <?php if ($lg['details']): ?><div class="cc-list-meta"><?= e($lg['details']) ?></div><?php endif; ?>
                </div>
            <?php endforeach; endif; ?>
        </div>
<?php require __DIR__ . '/../includes/layouts/org_footer.php'; ?>
