<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$viewer = current_user();
if (!$viewer) {
    http_response_code(403);
    exit('Access denied.');
}

$role = (string)$viewer['role'];
$vid = (int)$viewer['id'];
$pdo = db();

// Strictly restrict to Verified Psychologists and Super Admin ONLY (block users & org_admins!)
$isSuperAdmin = ($role === 'super_admin' || $role === 'admin');
$isVerifiedDoc = ($role === 'psychologist' && $viewer['verification_status'] === 'verified');
if (!$isSuperAdmin && !$isVerifiedDoc) {
    http_response_code(403);
    exit('Forbidden: Only verified doctors and Super Admin can view consultation history.');
}

// Resolve patient safely via ?appt_id=..., ?report_id=..., or (super_admin only) ?user_id=...
$apptId = (int)($_GET['appt_id'] ?? 0);
$reportId = (int)($_GET['report_id'] ?? 0);
$directUserId = (int)($_GET['user_id'] ?? 0);

$patientId = 0;
$hideIdentity = true;

if ($isSuperAdmin && $directUserId > 0) {
    $patientId = $directUserId;
    $hideIdentity = false;
} elseif ($apptId > 0) {
    $sql = $isSuperAdmin
        ? 'SELECT user_id, is_anonymous FROM appointments WHERE id = ? LIMIT 1'
        : 'SELECT user_id, is_anonymous FROM appointments WHERE id = ? AND psychologist_id = ? LIMIT 1';
    $st = $pdo->prepare($sql);
    $st->execute($isSuperAdmin ? [$apptId] : [$apptId, $vid]);
    $row = $st->fetch();
    if ($row) {
        $patientId = (int)$row['user_id'];
        $hideIdentity = !$isSuperAdmin && ((int)$row['is_anonymous'] === 1);
    }
} elseif ($reportId > 0) {
    if ($isSuperAdmin) {
        $st = $pdo->prepare('SELECT patient_id FROM patient_reports WHERE id = ? LIMIT 1');
        $st->execute([$reportId]);
        $patientId = (int)($st->fetchColumn() ?: 0);
        $hideIdentity = false;
    } else {
        $st = $pdo->prepare(
            "SELECT r.patient_id, rs.is_anonymous AS share_anon, a.is_anonymous AS appt_anon, r.doctor_id
             FROM patient_reports r
             LEFT JOIN appointments a ON a.id = r.appointment_id
             LEFT JOIN report_shares rs ON rs.report_id = r.id AND rs.target_doctor_id = ? AND rs.status = 'active'
             WHERE r.id = ? AND (r.doctor_id = ? OR rs.id IS NOT NULL) LIMIT 1"
        );
        $st->execute([$vid, $reportId, $vid]);
        $row = $st->fetch();
        if ($row) {
            $patientId = (int)$row['patient_id'];
            $hideIdentity = ((int)$row['doctor_id'] === $vid)
                ? ((int)($row['appt_anon'] ?? 1) === 1)
                : ((int)($row['share_anon'] ?? 1) === 1);
        }
    }
}

if ($patientId <= 0) {
    http_response_code(403);
    exit('Forbidden: No valid clinical relationship or record found.');
}

// Fetch patient record (strict anonymity projection for doctors!)
$pStmt = $pdo->prepare(
    $hideIdentity
        ? "SELECT id, wellness_score, created_at FROM users WHERE id = ? AND role = 'user' LIMIT 1"
        : "SELECT id, first_name, last_name, email, phone, wellness_score, created_at FROM users WHERE id = ? AND role = 'user' LIMIT 1"
);
$pStmt->execute([$patientId]);
$patient = $pStmt->fetch();
if (!$patient) {
    http_response_code(404);
    exit('Patient record not found.');
}

// Prior consultations across ALL doctors (shows doctor names, dates, statuses — zero PII!)
$cStmt = $pdo->prepare(
    "SELECT a.booking_code, a.appointment_date, a.appointment_time, a.session_type, a.status,
            d.first_name AS doc_first, d.last_name AS doc_last, d.specialization AS doc_spec,
            o.name AS org_name
     FROM appointments a
     JOIN users d ON d.id = a.psychologist_id
     LEFT JOIN organizations o ON o.id = d.organization_id
     WHERE a.user_id = ?
     ORDER BY a.appointment_date DESC, a.id DESC"
);
$cStmt->execute([$patientId]);
$consultations = $cStmt->fetchAll();

// Patient's doctor-authored reports + any reports shared with THIS doctor (super_admin sees all)
if ($isSuperAdmin) {
    $rStmt = $pdo->prepare(
        "SELECT r.id, r.report_code, r.title, r.severity_level, r.diagnosis_summary, r.recommendations, r.mood_snapshot, r.created_at,
                d.first_name AS doc_first, d.last_name AS doc_last
         FROM patient_reports r
         LEFT JOIN users d ON d.id = r.doctor_id
         WHERE r.patient_id = ?
         ORDER BY r.created_at DESC"
    );
    $rStmt->execute([$patientId]);
} else {
    $rStmt = $pdo->prepare(
        "SELECT DISTINCT r.id, r.report_code, r.title, r.severity_level, r.diagnosis_summary, r.recommendations, r.mood_snapshot, r.created_at,
                d.first_name AS doc_first, d.last_name AS doc_last
         FROM patient_reports r
         LEFT JOIN users d ON d.id = r.doctor_id
         LEFT JOIN report_shares rs ON rs.report_id = r.id AND rs.target_doctor_id = ? AND rs.status = 'active'
         WHERE r.patient_id = ? AND (r.doctor_id = ? OR rs.id IS NOT NULL)
         ORDER BY r.created_at DESC"
    );
    $rStmt->execute([$vid, $patientId, $vid]);
}
$reports = $rStmt->fetchAll();

// Anonymized recent mood trend (scores only)
$mStmt = $pdo->prepare('SELECT mood, score, created_at FROM mood_logs WHERE user_id = ? ORDER BY id DESC LIMIT 7');
$mStmt->execute([$patientId]);
$moods = $mStmt->fetchAll();

$patientLabel = $hideIdentity
    ? 'Anonymous Patient (Identity Protected)'
    : trim(($patient['first_name'] ?? '') . ' ' . ($patient['last_name'] ?? ''));

$backUrl = $isSuperAdmin ? url('admin/admin-view-user.php?id=' . $patientId) : url('psychologist/messages.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Consultation History | CareConnect</title>
    <link rel="icon" href="<?= e(url('favicon.ico')) ?>?v=6.2" sizes="any">
    <link rel="icon" href="<?= e(asset('image/favicon-32.png')) ?>?v=6.2" type="image/png" sizes="32x32">
    <link rel="shortcut icon" href="<?= e(url('favicon.ico')) ?>?v=6.2" type="image/x-icon">
    <link rel="apple-touch-icon" href="<?= e(asset('image/favicon-192.png')) ?>?v=6.2">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= e(asset('css/careconnect-app.css')) ?>?v=3.0">
    <link rel="stylesheet" href="<?= e(asset('css/careconnect-ui-v2.css')) ?>?v=5.0">
</head>
<body style="padding:24px 16px 60px;">
    <div style="max-width:980px;margin:0 auto;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
            <a href="<?= e($backUrl) ?>" class="back-link" style="margin-bottom:0;"><i class="bi bi-arrow-left"></i> Back</a>
            <span class="cc-badge <?= $isSuperAdmin ? 'cc-badge-new' : 'cc-badge-verified' ?>">
                <i class="bi bi-shield-lock-fill"></i>
                <?= $isSuperAdmin ? 'Super Admin Audit View' : 'Verified Doctor Clinical View' ?>
            </span>
        </div>

        <section class="cc-welcome-strip <?= $isSuperAdmin ? 'admin' : 'psych' ?>">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-clock-history"></i> Prior Consultation Timeline</span>
                <h1><?= e($patientLabel) ?></h1>
                <p>
                    <?php if ($isSuperAdmin && !empty($patient['email'])): ?>
                        <?= e($patient['email']) ?><?= !empty($patient['phone']) ? ' &bull; ' . e($patient['phone']) : '' ?> &bull;
                    <?php endif; ?>
                    Wellness Score: <strong><?= (int)$patient['wellness_score'] ?>/100</strong>
                </p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric">
                    <strong><?= count($consultations) ?></strong>
                    <span>Prior Sessions</span>
                </div>
                <div class="cc-welcome-metric">
                    <strong><?= count($reports) ?></strong>
                    <span>Reports</span>
                </div>
            </div>
        </section>

        <!-- Prior Consultations With Doctors -->
        <div class="cc-card" style="margin-bottom:20px;">
            <div class="cc-card-header"><h3><i class="bi bi-person-lines-fill"></i> Previous Doctor Consultations</h3></div>
            <?php if (!$consultations): ?>
                <p style="color:var(--cc-muted);margin:0;">No prior consultations recorded yet.</p>
            <?php else: foreach ($consultations as $c): ?>
                <div class="cc-list-item">
                    <div class="cc-list-top">
                        <div>
                            <span class="cc-list-title"><?= e($c['doc_first'] . ' ' . $c['doc_last']) ?></span>
                            <span class="cc-code-pill" style="margin-left:6px;"><?= e($c['booking_code']) ?></span>
                            <span class="cc-badge cc-badge-<?= e($c['status']) ?>"><?= e(ucfirst($c['status'])) ?></span>
                        </div>
                        <small style="color:var(--cc-muted);"><?= e(format_date($c['appointment_date'])) ?> &bull; <?= e($c['appointment_time']) ?></small>
                    </div>
                    <div class="cc-list-meta">
                        <span><?= e($c['doc_spec'] ?: 'Psychologist') ?></span>
                        <?php if ($c['org_name']): ?><span class="cc-badge cc-badge-anon"><?= e($c['org_name']) ?></span><?php endif; ?>
                        <span>&bull; <?= e($c['session_type']) ?></span>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>

        <!-- Shared & Authored Clinical Reports -->
        <div class="cc-card" style="margin-bottom:20px;">
            <div class="cc-card-header"><h3><i class="bi bi-file-earmark-medical"></i> Accessible Clinical Reports</h3></div>
            <?php if (!$reports): ?>
                <p style="color:var(--cc-muted);margin:0;">No shared or authored clinical reports available.</p>
            <?php else: foreach ($reports as $r): ?>
                <div class="cc-list-item">
                    <div class="cc-list-top">
                        <div>
                            <span class="cc-list-title"><?= e($r['title']) ?></span>
                            <span class="cc-code-pill" style="margin-left:6px;"><?= e($r['report_code']) ?></span>
                            <span class="cc-badge cc-badge-public"><?= e($r['severity_level']) ?></span>
                        </div>
                        <a href="<?= e(url('public/print-report.php?id=' . (int)$r['id'])) ?>" target="_blank" rel="noopener" class="cc-btn cc-btn-light cc-btn-sm"><i class="bi bi-printer"></i> Print / PDF</a>
                    </div>
                    <div class="cc-list-meta">
                        <span><?= e(format_date($r['created_at'])) ?></span>
                        <?php if ($r['doc_first']): ?><span>&bull; By <?= e($r['doc_first'] . ' ' . $r['doc_last']) ?></span><?php endif; ?>
                        <?php if ($r['mood_snapshot']): ?><span>&bull; <?= e($r['mood_snapshot']) ?></span><?php endif; ?>
                    </div>
                    <p class="cc-list-excerpt"><?= nl2br(e($r['diagnosis_summary'])) ?></p>
                </div>
            <?php endforeach; endif; ?>
        </div>

        <!-- Private Clinical Care Flags (NEVER visible to patients/users!) -->
        <?php
        $cfStmt = $pdo->prepare(
            "SELECT cf.*, d.first_name AS doc_first, d.last_name AS doc_last, o.name AS org_name
             FROM clinical_flags cf
             JOIN users d ON d.id = cf.doctor_id
             LEFT JOIN organizations o ON o.id = cf.organization_id
             WHERE cf.patient_id = ?
             ORDER BY CASE WHEN cf.status = 'active' THEN 0 ELSE 1 END, cf.created_at DESC"
        );
        $cfStmt->execute([$patientId]);
        $careFlags = $cfStmt->fetchAll();
        ?>
        <div class="cc-card" style="margin-bottom:20px;border-color:rgba(245,158,11,0.35);">
            <div class="cc-card-header">
                <h3><i class="bi bi-flag-fill" style="color:#d97706;"></i> Private Care Flags (Staff Only — Hidden from Patient)</h3>
                <span class="cc-badge cc-badge-pending"><?= count(array_filter($careFlags, fn($f) => $f['status'] === 'active')) ?> active</span>
            </div>
            <?php if (!$careFlags): ?>
                <p style="color:var(--cc-muted);margin:0;">No private care flags recorded for this member.</p>
            <?php else: foreach ($careFlags as $cf): ?>
                <div class="cc-list-item">
                    <div class="cc-list-top">
                        <div>
                            <span class="cc-badge cc-badge-<?= $cf['flag_level'] === 'critical' ? 'flagged' : ($cf['flag_level'] === 'high' ? 'pending' : 'new') ?>"><?= e(strtoupper($cf['flag_level'])) ?></span>
                            <strong style="margin-left:6px;"><?= e($cf['flag_label']) ?></strong>
                            <span class="cc-badge cc-badge-<?= $cf['status'] === 'resolved' ? 'verified' : 'anon' ?>" style="margin-left:4px;"><?= e(ucfirst($cf['status'])) ?></span>
                        </div>
                        <small style="color:var(--cc-muted);"><?= e(time_ago($cf['created_at'])) ?></small>
                    </div>
                    <?php if (!empty($cf['note'])): ?><p style="margin:6px 0 4px;font-size:0.88rem;line-height:1.5;"><?= nl2br(e($cf['note'])) ?></p><?php endif; ?>
                    <div class="cc-list-meta">
                        <span>By <?= e($cf['doc_first'] . ' ' . $cf['doc_last']) ?></span>
                        <?php if (!empty($cf['org_name'])): ?><span>&bull; <?= e($cf['org_name']) ?></span><?php endif; ?>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>

        <!-- Recent Mood Trend -->
        <div class="cc-card">
            <div class="cc-card-header"><h3><i class="bi bi-graph-up-arrow"></i> Mood Trend Summary (Last 14 Days)</h3></div>
            <?php $phChart = cc_mood_chart_data($patientId, 14); ?>
            <?php if ($phChart['total_entries'] === 0): ?>
                <p style="color:var(--cc-muted);margin:0;">No mood check-ins logged yet.</p>
            <?php else: ?>
                <div style="display:flex;gap:14px;flex-wrap:wrap;font-size:0.84rem;color:var(--cc-muted);margin-bottom:10px;">
                    <span>Avg: <strong><?= $phChart['avg'] ?>/100</strong></span>
                    <span>Low: <strong><?= $phChart['min'] ?></strong></span>
                    <span>Peak: <strong><?= $phChart['max'] ?></strong></span>
                    <span>Entries: <strong><?= $phChart['total_entries'] ?></strong></span>
                </div>
                <?= render_mood_trend_svg($phChart, '#0f766e') ?>
                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;">
                    <?php foreach ($moods as $m): ?>
                        <span class="cc-badge cc-badge-anon"><?= e($m['mood']) ?> (<?= (int)$m['score'] ?>) &bull; <?= e(format_date($m['created_at'])) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
