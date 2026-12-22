<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = db();

// CSV Export (aggregated, preserves user anonymity!)
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="careconnect-report-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Post Code', 'Category', 'Privacy', 'Status', 'Replies Count', 'Created At']);
    $rows = $pdo->query(
        "SELECT p.anon_post_code, p.category,
                CASE WHEN p.is_anonymous = 1 THEN 'Anonymous' ELSE 'Public' END AS privacy,
                p.status,
                (SELECT COUNT(*) FROM replies r WHERE r.post_id = p.id) AS reply_count,
                p.created_at
         FROM posts p ORDER BY p.created_at DESC"
    )->fetchAll();
    $csvCell = static function (mixed $v): string {
        $s = (string)$v;
        return ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) ? ("'" . $s) : $s;
    };
    foreach ($rows as $row) {
        fputcsv($out, [
            $csvCell($row['anon_post_code']),
            $csvCell($row['category']),
            $csvCell($row['privacy']),
            $csvCell($row['status']),
            (int)$row['reply_count'],
            $csvCell($row['created_at']),
        ]);
    }
    log_audit((int)$admin['id'], 'export_csv', 'report', null, 'Exported anonymized posts CSV');
    fclose($out);
    exit;
}

$totalUsers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
$verifiedUsers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user' AND verification_status = 'verified'")->fetchColumn();
$totalPsychs = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'psychologist'")->fetchColumn();
$verifiedPsychs = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'psychologist' AND verification_status = 'verified'")->fetchColumn();
$totalPosts = (int)$pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn();
$anonPosts = (int)$pdo->query('SELECT COUNT(*) FROM posts WHERE is_anonymous = 1')->fetchColumn();
$totalReplies = (int)$pdo->query('SELECT COUNT(*) FROM replies')->fetchColumn();
$totalAppts = (int)$pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn();
$avgWellness = (float)($pdo->query("SELECT AVG(wellness_score) FROM users WHERE role = 'user'")->fetchColumn() ?: 0);

// Category breakdown
$catRows = $pdo->query('SELECT category, COUNT(*) AS cnt FROM posts GROUP BY category ORDER BY cnt DESC')->fetchAll();
$maxCat = 1;
foreach ($catRows as $cr) {
    if ((int)$cr['cnt'] > $maxCat) {
        $maxCat = (int)$cr['cnt'];
    }
}

// Post status breakdown
$statusRows = $pdo->query('SELECT status, COUNT(*) AS cnt FROM posts GROUP BY status ORDER BY cnt DESC')->fetchAll();

// Appointment status breakdown
$apptRows = $pdo->query('SELECT status, COUNT(*) AS cnt FROM appointments GROUP BY status ORDER BY cnt DESC')->fetchAll();

$user = $admin;
$pageTitle = 'Reports & Analytics';
$activeNav = 'reports';
$extraCss = ['css/admin/admin-reports.css'];
require __DIR__ . '/../includes/layouts/admin_header.php';
?>
        <div class="page-header">
            <div>
                <h1>Reports &amp; Analytics</h1>
                <p>Live platform metrics and anonymized statistical exports</p>
            </div>
            <a href="<?= e(url('admin/admin-reports.php?export=csv')) ?>" class="btn-export" style="text-decoration:none;">
                <i class="bi bi-download"></i> Export Anonymized CSV
            </a>
        </div>

        <div class="reports-stats">
            <div class="report-stat-card">
                <div class="report-stat-icon blue"><i class="bi bi-people"></i></div>
                <div>
                    <span class="report-stat-num"><?= $totalUsers ?></span>
                    <span class="report-stat-label">Total Users</span>
                    <span class="report-stat-change up"><?= $verifiedUsers ?> verified</span>
                </div>
            </div>
            <div class="report-stat-card">
                <div class="report-stat-icon green"><i class="bi bi-person-badge"></i></div>
                <div>
                    <span class="report-stat-num"><?= $totalPsychs ?></span>
                    <span class="report-stat-label">Psychologists</span>
                    <span class="report-stat-change up"><?= $verifiedPsychs ?> verified</span>
                </div>
            </div>
            <div class="report-stat-card">
                <div class="report-stat-icon orange"><i class="bi bi-journal-text"></i></div>
                <div>
                    <span class="report-stat-num"><?= $totalPosts ?></span>
                    <span class="report-stat-label">Total Posts</span>
                    <span class="report-stat-change"><?= $anonPosts ?> anonymous</span>
                </div>
            </div>
            <div class="report-stat-card">
                <div class="report-stat-icon purple"><i class="bi bi-chat-heart"></i></div>
                <div>
                    <span class="report-stat-num"><?= $totalReplies ?></span>
                    <span class="report-stat-label">Total Replies</span>
                    <span class="report-stat-change up"><?= $totalPosts > 0 ? round(($totalReplies / $totalPosts) * 100) : 0 ?>% ratio</span>
                </div>
            </div>
            <div class="report-stat-card">
                <div class="report-stat-icon red"><i class="bi bi-calendar-event"></i></div>
                <div>
                    <span class="report-stat-num"><?= $totalAppts ?></span>
                    <span class="report-stat-label">Appointments</span>
                </div>
            </div>
            <div class="report-stat-card">
                <div class="report-stat-icon yellow"><i class="bi bi-emoji-smile"></i></div>
                <div>
                    <span class="report-stat-num"><?= number_format($avgWellness, 1) ?></span>
                    <span class="report-stat-label">Avg Wellness Score</span>
                </div>
            </div>
        </div>

        <div class="cc-form-row" style="margin-top:24px;align-items:start;">
            <div class="cc-card">
                <h3 style="margin-bottom:16px;"><i class="bi bi-pie-chart"></i> Posts by Category</h3>
                <?php if (!$catRows): ?>
                    <p style="color:#64748b;">No posts yet.</p>
                <?php else: ?>
                    <div class="cc-bar-list">
                        <?php foreach ($catRows as $cr): $pct = round(((int)$cr['cnt'] / $maxCat) * 100); ?>
                            <div class="cc-bar-row">
                                <span><?= e($cr['category']) ?></span>
                                <div class="cc-bar-track"><div class="cc-bar-fill" style="width:<?= $pct ?>%;"></div></div>
                                <strong style="text-align:right;"><?= (int)$cr['cnt'] ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div>
                <div class="cc-card">
                    <h3 style="margin-bottom:14px;"><i class="bi bi-layers"></i> Posts by Status</h3>
                    <div style="display:flex;gap:10px;flex-wrap:wrap;">
                        <?php foreach ($statusRows as $sr): ?>
                            <div style="padding:10px 14px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;">
                                <span class="cc-badge cc-badge-<?= e($sr['status']) ?>"><?= e(ucfirst($sr['status'])) ?></span>
                                <strong style="margin-left:8px;"><?= (int)$sr['cnt'] ?></strong>
                            </div>
                        <?php endforeach; if (!$statusRows): ?><p style="color:#64748b;">No data yet.</p><?php endif; ?>
                    </div>
                </div>
                <div class="cc-card">
                    <h3 style="margin-bottom:14px;"><i class="bi bi-calendar2-week"></i> Appointments by Status</h3>
                    <div style="display:flex;gap:10px;flex-wrap:wrap;">
                        <?php foreach ($apptRows as $ar): ?>
                            <div style="padding:10px 14px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;">
                                <span class="cc-badge cc-badge-<?= e($ar['status']) ?>"><?= e(ucfirst($ar['status'])) ?></span>
                                <strong style="margin-left:8px;"><?= (int)$ar['cnt'] ?></strong>
                            </div>
                        <?php endforeach; if (!$apptRows): ?><p style="color:#64748b;">No appointments yet.</p><?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
<?php require __DIR__ . '/../includes/layouts/admin_footer.php'; ?>
