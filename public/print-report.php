<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$viewer = require_login();
$vid = (int)$viewer['id'];
$role = (string)$viewer['role'];
$pdo = db();

$reportId = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    "SELECT r.*, u.first_name AS doc_first, u.last_name AS doc_last, u.specialization AS doc_spec,
            p.first_name AS pat_first, p.last_name AS pat_last,
            a.booking_code, a.is_anonymous AS appt_anon
     FROM patient_reports r
     LEFT JOIN users u ON u.id = r.doctor_id
     LEFT JOIN users p ON p.id = r.patient_id
     LEFT JOIN appointments a ON a.id = r.appointment_id
     WHERE r.id = ? LIMIT 1"
);
$stmt->execute([$reportId]);
$r = $stmt->fetch();

if (!$r) {
    http_response_code(404);
    exit('Report not found.');
}

// Strict RBAC/IDOR authorization check
$allowed = false;
$hidePatientIdentity = true;

if (is_super_admin($viewer)) {
    $allowed = true;
    $hidePatientIdentity = false;
} elseif ($role === 'user' && (int)$r['patient_id'] === $vid) {
    $allowed = true;
    $hidePatientIdentity = false;
} elseif ($role === 'psychologist' && $viewer['verification_status'] === 'verified') {
    if ((int)$r['doctor_id'] === $vid) {
        $allowed = true;
        $hidePatientIdentity = ((int)($r['appt_anon'] ?? 1) === 1);
    } else {
        $sh = $pdo->prepare("SELECT is_anonymous FROM report_shares WHERE report_id = ? AND target_doctor_id = ? AND status = 'active' LIMIT 1");
        $sh->execute([$reportId, $vid]);
        $shareRow = $sh->fetch();
        if ($shareRow) {
            $allowed = true;
            $hidePatientIdentity = ((int)$shareRow['is_anonymous'] === 1);
        }
    }
}

if (!$allowed) {
    http_response_code(403);
    exit('Access denied.');
}

$patientDisplay = $hidePatientIdentity ? 'Anonymous Patient (Identity Protected)' : trim(($r['pat_first'] ?? '') . ' ' . ($r['pat_last'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($r['report_code']) ?> | CareConnect Report</title>
    <link rel="icon" href="<?= e(url('favicon.ico')) ?>?v=6.2" sizes="any">
    <link rel="icon" href="<?= e(asset('image/favicon-32.png')) ?>?v=6.2" type="image/png" sizes="32x32">
    <link rel="shortcut icon" href="<?= e(url('favicon.ico')) ?>?v=6.2" type="image/x-icon">
    <link rel="apple-touch-icon" href="<?= e(asset('image/favicon-192.png')) ?>?v=6.2">
    <style>
        body { font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; background: #f5f6fc; color: #0f172a; margin: 0; padding: 28px; }
        .sheet { max-width: 780px; margin: 0 auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 16px; padding: 34px; }
        .top { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; border-bottom: 2px solid #5247f5; padding-bottom: 16px; margin-bottom: 22px; }
        h1 { margin: 0; font-size: 1.45rem; }
        .code { font-family: monospace; font-size: 0.85rem; background: #eef2ff; color: #4338ca; padding: 4px 10px; border-radius: 6px; font-weight: 700; }
        .meta { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; font-size: 0.88rem; margin-bottom: 20px; }
        .sec { margin-bottom: 18px; }
        .sec h3 { margin: 0 0 6px; font-size: 0.9rem; text-transform: uppercase; letter-spacing: 0.05em; color: #4338ca; }
        .sec p { margin: 0; line-height: 1.65; white-space: pre-wrap; color: #334155; }
        .actions { margin-top: 26px; display: flex; gap: 10px; }
        .btn { padding: 10px 18px; border-radius: 10px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; font-weight: 700; text-decoration: none; color: #0f172a; }
        .btn-p { background: #5247f5; color: #fff; border-color: #5247f5; }
        @media print { body { background: #fff; padding: 0; } .sheet { border: none; border-radius: 0; padding: 12px; } .actions { display: none; } }
    </style>
</head>
<body>
    <div class="sheet">
        <div class="top">
            <div>
                <h1>CareConnect Clinical Report</h1>
                <p style="margin:4px 0 0;color:#64748b;font-size:0.9rem;"><?= e($r['title']) ?></p>
            </div>
            <span class="code"><?= e($r['report_code']) ?></span>
        </div>

        <div class="meta">
            <div><strong>Patient:</strong> <?= e($patientDisplay) ?></div>
            <div><strong>Date:</strong> <?= e(format_date($r['created_at'])) ?></div>
            <div><strong>Severity Level:</strong> <?= e($r['severity_level']) ?></div>
            <div><strong>Author:</strong> <?= $r['doc_first'] ? e($r['doc_first'] . ' ' . $r['doc_last']) : 'Patient Personal Note' ?></div>
            <?php if ($r['booking_code']): ?><div><strong>Session Ref:</strong> <?= e($r['booking_code']) ?></div><?php endif; ?>
            <?php if ($r['mood_snapshot']): ?><div><strong>Mood Snapshot:</strong> <?= e($r['mood_snapshot']) ?></div><?php endif; ?>
        </div>

        <?php if ($r['symptoms_notes']): ?>
            <div class="sec"><h3>Symptoms &amp; Notes</h3><p><?= e($r['symptoms_notes']) ?></p></div>
        <?php endif; ?>
        <div class="sec"><h3>Clinical Summary</h3><p><?= e($r['diagnosis_summary']) ?></p></div>
        <?php if ($r['recommendations']): ?>
            <div class="sec"><h3>Recommendations</h3><p><?= e($r['recommendations']) ?></p></div>
        <?php endif; ?>
        <?php if ($r['follow_up_plan']): ?>
            <div class="sec"><h3>Follow-up Plan</h3><p><?= e($r['follow_up_plan']) ?></p></div>
        <?php endif; ?>

        <p style="margin-top:24px;padding-top:12px;border-top:1px solid #e2e8f0;font-size:0.78rem;color:#64748b;">
            Confidential mental health record generated on CareConnect. Crisis Support (Nepal 24/7): 1166.
        </p>

        <div class="actions">
            <button type="button" class="btn btn-p" onclick="window.print()">Print / Save as PDF</button>
            <button type="button" class="btn" onclick="window.close()">Close</button>
        </div>
    </div>
</body>
</html>
