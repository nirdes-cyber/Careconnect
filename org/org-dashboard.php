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

$apStmt = $pdo->prepare("SELECT COUNT(*) FROM appointments a JOIN users u ON u.id = a.psychologist_id WHERE u.organization_id = ?");
$apStmt->execute([$orgId]);
$totalSessions = (int)$apStmt->fetchColumn();

$inqStmt = $pdo->prepare("SELECT COUNT(*) FROM org_inquiries WHERE organization_id = ? AND status = 'new'");
$inqStmt->execute([$orgId]);
$openInquiries = (int)$inqStmt->fetchColumn();

$annStmt = $pdo->prepare("SELECT COUNT(*) FROM org_announcements WHERE organization_id = ? AND status = 'published'");
$annStmt->execute([$orgId]);
$activeAnnouncements = (int)$annStmt->fetchColumn();

$cfOrgStmt = $pdo->prepare("SELECT COUNT(*) FROM clinical_flags WHERE organization_id = ? AND status = 'active'");
$cfOrgStmt->execute([$orgId]);
$activeCareFlags = (int)$cfOrgStmt->fetchColumn();

$ratStmt = $pdo->prepare("SELECT AVG(NULLIF(rating, 0)) FROM users WHERE role = 'psychologist' AND organization_id = ?");
$ratStmt->execute([$orgId]);
$avgRating = round((float)($ratStmt->fetchColumn() ?: 0), 1);

// 7-day / 14-day session volume series (anonymized aggregate counts)
$days = isset($_GET['days']) && in_array((int)$_GET['days'], [7, 14], true) ? (int)$_GET['days'] : 7;
$sinceDate = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
$volStmt = $pdo->prepare(
    "SELECT a.appointment_date, COUNT(*) AS cnt
     FROM appointments a
     JOIN users u ON u.id = a.psychologist_id
     WHERE u.organization_id = ? AND a.appointment_date >= ?
     GROUP BY a.appointment_date"
);
$volStmt->execute([$orgId, $sinceDate]);
$volMap = [];
foreach ($volStmt->fetchAll() as $vr) {
    $volMap[(string)$vr['appointment_date']] = (int)$vr['cnt'];
}
$series = [];
for ($i = $days - 1; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $cnt = $volMap[$d] ?? 0;
    $series[] = [
        'label'   => $days <= 7 ? date('D', strtotime($d)) : date('d M', strtotime($d)),
        'value'   => $cnt,
        'tooltip' => "{$d}: {$cnt} session(s)",
    ];
}

// Doctor roster workload snapshot (strictly anonymized counts)
$docLoadStmt = $pdo->prepare(
    "SELECT u.id, u.first_name, u.last_name, u.specialization, u.availability, u.status,
            (SELECT COUNT(*) FROM appointments a WHERE a.psychologist_id = u.id) AS total_appts,
            (SELECT COUNT(*) FROM appointments a WHERE a.psychologist_id = u.id AND a.status = 'completed') AS done_appts
     FROM users u
     WHERE u.role = 'psychologist' AND u.organization_id = ?
     ORDER BY total_appts DESC, u.first_name ASC LIMIT 5"
);
$docLoadStmt->execute([$orgId]);
$docLoad = $docLoadStmt->fetchAll();

$recentInqStmt = $pdo->prepare('SELECT inquiry_code, subject, sender_name, is_anonymous, status, created_at FROM org_inquiries WHERE organization_id = ? ORDER BY created_at DESC LIMIT 4');
$recentInqStmt->execute([$orgId]);
$recentInquiries = $recentInqStmt->fetchAll();

$logStmt = $pdo->prepare(
    "SELECT a.*, u.first_name, u.last_name
     FROM audit_logs a
     LEFT JOIN users u ON u.id = a.actor_id
     WHERE a.actor_id = ? OR u.organization_id = ?
     ORDER BY a.id DESC LIMIT 5"
);
$logStmt->execute([(int)$user['id'], $orgId]);
$recentLogs = $logStmt->fetchAll();

$publicUrl = url('public/organization.php?code=' . rawurlencode($org['org_code']));
$pageTitle = 'Organization Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/../includes/layouts/org_header.php';
?>
        <section class="cc-welcome-strip psych">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-building-fill"></i> <?= e(ucfirst($org['org_type'])) ?> &middot; <?= e($org['org_code']) ?></span>
                <h1><?= e($org['name']) ?></h1>
                <p>Manage verified doctors, track anonymized appointments, publish wellness camps, and respond to user inquiries — all isolated to your organization.</p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric">
                    <strong><?= $activeDocs ?> / <?= $totalDocs ?></strong>
                    <span>Active Doctors</span>
                </div>
                <div style="display:flex;flex-direction:column;gap:8px;">
                    <a href="<?= e(url('org/org-doctors.php')) ?>" class="cc-btn cc-btn-primary"><i class="bi bi-person-plus"></i> Add Doctor</a>
                    <a href="<?= e($publicUrl) ?>" target="_blank" rel="noopener" class="cc-btn cc-btn-light"><i class="bi bi-box-arrow-up-right"></i> Public Page</a>
                </div>
            </div>
        </section>

        <div class="cc-quick-pill-bar">
            <a href="<?= e(url('org/org-doctors.php')) ?>" class="cc-quick-pill"><i class="bi bi-person-badge"></i> Doctors (<?= $totalDocs ?>)</a>
            <a href="<?= e(url('org/org-appointments.php')) ?>" class="cc-quick-pill"><i class="bi bi-calendar2-week"></i> Appointments (<?= $totalSessions ?>)</a>
            <?php if ($activeCareFlags > 0): ?><a href="<?= e(url('org/org-appointments.php')) ?>" class="cc-quick-pill danger"><i class="bi bi-flag-fill"></i> Care Alerts (<?= $activeCareFlags ?>)</a><?php endif; ?>
            <a href="<?= e(url('org/org-inquiries.php')) ?>" class="cc-quick-pill"><i class="bi bi-chat-square-dots"></i> Inquiries (<?= $openInquiries ?> new)</a>
            <a href="<?= e(url('org/org-announcements.php')) ?>" class="cc-quick-pill"><i class="bi bi-megaphone"></i> Camps &amp; Notices (<?= $activeAnnouncements ?>)</a>
            <a href="<?= e(url('org/org-profile.php')) ?>" class="cc-quick-pill"><i class="bi bi-shield-lock"></i> Profile &amp; 2FA</a>
        </div>

        <section class="cc-kpi-grid">
            <a href="<?= e(url('org/org-doctors.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-teal"><i class="bi bi-person-badge-fill"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Verified Doctors</span>
                    <span class="cc-kpi-value"><?= $activeDocs ?> / <?= $totalDocs ?></span>
                    <span class="cc-kpi-sub good">Scoped to org</span>
                </div>
            </a>
            <a href="<?= e(url('org/org-appointments.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-indigo"><i class="bi bi-calendar2-check"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Org Sessions</span>
                    <span class="cc-kpi-value"><?= $totalSessions ?></span>
                    <span class="cc-kpi-sub">Strictly anonymized</span>
                </div>
            </a>
            <a href="<?= e(url('org/org-inquiries.php')) ?>" class="cc-kpi-card">
                <div class="cc-kpi-icon soft-amber"><i class="bi bi-envelope-paper-fill"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Open Inquiries</span>
                    <span class="cc-kpi-value"><?= $openInquiries ?></span>
                    <span class="cc-kpi-sub <?= $openInquiries > 0 ? 'warn' : 'good' ?>"><?= $openInquiries > 0 ? 'Awaiting reply' : 'All caught up' ?></span>
                </div>
            </a>
            <div class="cc-kpi-card">
                <div class="cc-kpi-icon soft-purple"><i class="bi bi-star-fill"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Avg Doctor Rating</span>
                    <span class="cc-kpi-value"><?= $avgRating > 0 ? $avgRating . '★' : '—' ?></span>
                    <span class="cc-kpi-sub"><?= !empty($org['is_public']) ? 'Publicly listed' : 'Hidden from directory' ?></span>
                </div>
            </div>
        </section>

        <div class="cc-dash-grid" style="margin-bottom:20px;">
            <div class="cc-card" style="margin:0;">
                <div class="cc-card-header" style="flex-wrap:wrap;gap:8px;">
                    <h3><i class="bi bi-bar-chart-fill"></i> Session Volume (Last <?= $days ?> Days)</h3>
                    <div style="display:flex;gap:6px;">
                        <a href="<?= e(url('org/org-dashboard.php?days=7')) ?>" class="cc-btn <?= $days === 7 ? 'cc-btn-primary' : 'cc-btn-light' ?> cc-btn-sm">7d</a>
                        <a href="<?= e(url('org/org-dashboard.php?days=14')) ?>" class="cc-btn <?= $days === 14 ? 'cc-btn-primary' : 'cc-btn-light' ?> cc-btn-sm">14d</a>
                    </div>
                </div>
                <?= render_bar_trend_svg($series, '#0f766e') ?>
            </div>

            <div class="cc-card" style="margin:0;">
                <div class="cc-card-header">
                    <h3><i class="bi bi-chat-square-heart-fill"></i> Recent Inquiries</h3>
                    <a href="<?= e(url('org/org-inquiries.php')) ?>" class="cc-link-more">View All <i class="bi bi-arrow-right"></i></a>
                </div>
                <?php if (!$recentInquiries): ?>
                    <p style="color:var(--cc-muted);margin:0;font-size:0.88rem;">No user inquiries yet. Share your public center link to let users connect safely.</p>
                <?php else: foreach ($recentInquiries as $ri): ?>
                    <div class="cc-list-item" style="padding:10px 12px;">
                        <div class="cc-list-top">
                            <strong><?= e($ri['subject']) ?></strong>
                            <span class="cc-badge cc-badge-<?= $ri['status'] === 'resolved' ? 'verified' : ($ri['status'] === 'in_progress' ? 'pending' : 'new') ?>"><?= e(ucwords(str_replace('_', ' ', $ri['status']))) ?></span>
                        </div>
                        <div class="cc-list-meta">
                            <span><?= !empty($ri['is_anonymous']) ? 'Anonymous Member' : e($ri['sender_name']) ?></span>
                            <span>&bull; <?= e(time_ago($ri['created_at'])) ?></span>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>

        <div class="cc-dash-grid">
            <div class="cc-card" style="margin:0;">
                <div class="cc-card-header">
                    <h3><i class="bi bi-person-lines-fill"></i> Specialist Workload</h3>
                    <a href="<?= e(url('org/org-doctors.php')) ?>" class="cc-link-more">Manage <i class="bi bi-arrow-right"></i></a>
                </div>
                <?php if (!$docLoad): ?>
                    <p style="color:var(--cc-muted);margin:0;font-size:0.88rem;">Add your first doctor to start receiving anonymous counseling bookings.</p>
                <?php else: foreach ($docLoad as $dl): ?>
                    <div class="cc-list-item" style="padding:10px 12px;">
                        <div class="cc-list-top">
                            <strong><?= e($dl['first_name'] . ' ' . $dl['last_name']) ?></strong>
                            <span class="cc-code-pill"><?= (int)$dl['total_appts'] ?> appt(s) &middot; <?= (int)$dl['done_appts'] ?> done</span>
                        </div>
                        <div class="cc-list-meta">
                            <span><?= e($dl['specialization'] ?: 'Counselor') ?></span>
                            <?php if (!empty($dl['availability'])): ?><span>&bull; <?= e($dl['availability']) ?></span><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>

            <div class="cc-card" style="margin:0;">
                <div class="cc-card-header">
                    <h3><i class="bi bi-clock-history"></i> Recent Access Activity</h3>
                    <a href="<?= e(url('org/org-activity.php')) ?>" class="cc-link-more">View All <i class="bi bi-arrow-right"></i></a>
                </div>
                <?php if (!$recentLogs): ?>
                    <p style="color:var(--cc-muted);margin:0;font-size:0.88rem;">No organization activity recorded yet.</p>
                <?php else: foreach ($recentLogs as $lg): ?>
                    <div class="cc-list-item" style="padding:10px 12px;">
                        <div class="cc-list-top">
                            <strong><?= e(ucwords(str_replace('_', ' ', $lg['action']))) ?></strong>
                            <small style="color:var(--cc-muted);"><?= e(time_ago($lg['created_at'])) ?></small>
                        </div>
                        <?php if ($lg['details']): ?><div class="cc-list-meta"><?= e($lg['details']) ?></div><?php endif; ?>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
<?php require __DIR__ . '/../includes/layouts/org_footer.php'; ?>
