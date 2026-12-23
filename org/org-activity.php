<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('org_admin');
$pdo = db();

$orgId = (int)($user['organization_id'] ?? 0);
$orgStmt = $pdo->prepare('SELECT * FROM organizations WHERE id = ? LIMIT 1');
$orgStmt->execute([$orgId]);
$org = $orgStmt->fetch();

if (!$org || $org['status'] !== 'active') {
    flash('error', 'Your organization is inactive.');
    logout_user();
    redirect('public/login.php');
}

$stmt = $pdo->prepare(
    "SELECT a.*, u.first_name, u.last_name, u.role AS actor_role
     FROM audit_logs a
     LEFT JOIN users u ON u.id = a.actor_id
     WHERE a.actor_id = ? OR u.organization_id = ?
     ORDER BY a.id DESC LIMIT 40"
);
$stmt->execute([(int)$user['id'], $orgId]);
$logs = $stmt->fetchAll();

$pageTitle = 'Access Logs';
$activeNav = 'activity';
require __DIR__ . '/../includes/layouts/org_header.php';
?>
        <section class="cc-welcome-strip psych">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-clock-history"></i> Audit Trail</span>
                <h1>Organization Access Logs</h1>
                <p>Complete history of doctor additions and access changes inside <?= e($org['name']) ?>. All entries are also visible to Super Admin.</p>
            </div>
        </section>

        <div class="cc-card">
            <?php if (!$logs): ?>
                <p style="color:var(--cc-muted);margin:0;">No logs recorded yet.</p>
            <?php else: foreach ($logs as $lg): ?>
                <div class="cc-list-item" style="padding:11px 14px;">
                    <div class="cc-list-top">
                        <strong><?= e(ucwords(str_replace('_', ' ', $lg['action']))) ?></strong>
                        <small style="color:var(--cc-muted);"><?= e(time_ago($lg['created_at'])) ?></small>
                    </div>
                    <div class="cc-list-meta" style="margin-top:4px;">
                        <span>By: <?= e($lg['first_name'] ? $lg['first_name'] . ' ' . $lg['last_name'] : 'System') ?> (<?= e($lg['actor_role'] ?: 'system') ?>)</span>
                        <?php if ($lg['details']): ?><span>&mdash; <?= e($lg['details']) ?></span><?php endif; ?>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
<?php require __DIR__ . '/../includes/layouts/org_footer.php'; ?>
