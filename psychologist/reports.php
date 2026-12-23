<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('psychologist');
$pid = (int)$user['id'];
$pdo = db();

if ($user['verification_status'] !== 'verified') {
    flash('error', 'Only verified psychologists can generate or view patient reports.');
    redirect('psychologist/psychologist-dashboard.php');
}

if (is_post() && ($_POST['action'] ?? '') === 'save_report') {
    require_csrf();
    $apptId = (int)($_POST['appointment_id'] ?? 0);
    $title = trim((string)($_POST['title'] ?? ''));
    $severity = in_array($_POST['severity_level'] ?? 'Low', ['Low', 'Moderate', 'High'], true) ? $_POST['severity_level'] : 'Low';
    $symptoms = trim((string)($_POST['symptoms_notes'] ?? ''));
    $summary = trim((string)($_POST['diagnosis_summary'] ?? ''));
    $recs = trim((string)($_POST['recommendations'] ?? ''));
    $followUp = trim((string)($_POST['follow_up_plan'] ?? ''));
    $moodSnap = trim((string)($_POST['mood_snapshot'] ?? ''));
    $isAuto = !empty($_POST['auto_generated']) ? 1 : 0;

    $chk = $pdo->prepare("SELECT id, user_id, booking_code FROM appointments WHERE id = ? AND psychologist_id = ? AND status IN ('confirmed','completed') LIMIT 1");
    $chk->execute([$apptId, $pid]);
    $appt = $chk->fetch();

    if (!$appt) {
        flash('error', 'Please select a valid confirmed or completed session.');
    } elseif ($title === '' || $summary === '') {
        flash('error', 'Report title and clinical summary are required.');
    } else {
        $code = generate_report_code();
        $pdo->prepare(
            "INSERT INTO patient_reports (report_code, appointment_id, patient_id, doctor_id, title, severity_level, symptoms_notes, diagnosis_summary, recommendations, follow_up_plan, mood_snapshot, auto_generated, source_type)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'doctor_report')"
        )->execute([
            $code,
            $apptId,
            (int)$appt['user_id'],
            $pid,
            mb_substr($title, 0, 160),
            $severity,
            $symptoms !== '' ? $symptoms : null,
            $summary,
            $recs !== '' ? $recs : null,
            $followUp !== '' ? $followUp : null,
            $moodSnap !== '' ? mb_substr($moodSnap, 0, 80) : null,
            $isAuto,
        ]);
        create_notification(
            (int)$appt['user_id'],
            'system',
            'New Counseling Report Ready',
            'Your psychologist created report [' . $code . '] for session [' . $appt['booking_code'] . ']. You can view, print, or share it securely.',
            'dashboard/userdash/reports.php'
        );
        log_audit($pid, 'doctor_report_created', 'report', (int)$pdo->lastInsertId(), 'Generated report ' . $code);
        flash('success', "Patient report [$code] saved & shared with the patient!");
        redirect('psychologist/reports.php');
    }
}

// Fetch doctor's confirmed/completed appointments (STRICT ANONYMITY!)
$stmtAppts = $pdo->prepare(
    "SELECT a.id, a.booking_code, a.user_id, a.appointment_date, a.appointment_time, a.session_type, a.is_anonymous, a.status,
            CASE WHEN a.is_anonymous = 1 THEN NULL ELSE u.first_name END AS client_first,
            CASE WHEN a.is_anonymous = 1 THEN NULL ELSE u.last_name END AS client_last,
            (SELECT COUNT(*) FROM session_messages sm WHERE sm.appointment_id = a.id) AS msg_count
     FROM appointments a
     LEFT JOIN users u ON u.id = a.user_id AND a.is_anonymous = 0
     WHERE a.psychologist_id = ? AND a.status IN ('confirmed','completed')
     ORDER BY a.appointment_date DESC, a.id DESC"
);
$stmtAppts->execute([$pid]);
$myAppts = $stmtAppts->fetchAll();

// Optional Auto-Generate Draft from ?appt_id=X&auto=1
$selectedApptId = (int)($_GET['appt_id'] ?? 0);
$autoMode = !empty($_GET['auto']);
$draft = [
    'title' => '',
    'severity_level' => 'Low',
    'symptoms_notes' => '',
    'diagnosis_summary' => '',
    'recommendations' => '',
    'follow_up_plan' => '',
    'mood_snapshot' => '',
    'auto_generated' => 0,
];

if ($selectedApptId > 0) {
    foreach ($myAppts as $a) {
        if ((int)$a['id'] === $selectedApptId && $autoMode) {
            $mAvg = $pdo->prepare('SELECT AVG(score), COUNT(*) FROM (SELECT score FROM mood_logs WHERE user_id = ? ORDER BY id DESC LIMIT 7) t');
            $mAvg->execute([(int)$a['user_id']]);
            $moodRow = $mAvg->fetch(PDO::FETCH_NUM);
            $avgScore = $moodRow && (int)$moodRow[1] > 0 ? (int)round((float)$moodRow[0]) : null;
            $sev = ($avgScore !== null && $avgScore < 50) ? 'High' : (($avgScore !== null && $avgScore < 70) ? 'Moderate' : 'Low');
            $snap = $avgScore !== null ? "7-day Avg Mood Score: {$avgScore}/100" : 'No mood check-ins yet';

            $draft = [
                'title'             => 'Counseling Progress Summary (' . $a['booking_code'] . ')',
                'severity_level'    => $sev,
                'symptoms_notes'    => 'Patient engaged in ' . $a['session_type'] . ' (' . (int)$a['msg_count'] . ' message(s) exchanged). Review specific symptoms during next check-in.',
                'diagnosis_summary' => 'Automated structured draft for session ' . $a['booking_code'] . ' on ' . format_date($a['appointment_date']) . '. ' . $snap . '. Please review and refine clinical observations before saving.',
                'recommendations'   => "1. Continue daily mood check-ins inside CareConnect.\n2. Practice grounding and paced breathing (4-4-4-4) during stressful moments.\n3. Reach out via CareConnect Messages for ongoing follow-up.",
                'follow_up_plan'    => 'Recommended follow-up check-in within 7–14 days or sooner if symptoms intensify. Crisis helpline: 1166 (Nepal, 24/7).',
                'mood_snapshot'     => $snap,
                'auto_generated'    => 1,
            ];
            break;
        }
    }
}

// Reports authored by this doctor (strict anonymity)
$stmtMyReports = $pdo->prepare(
    "SELECT r.*, a.booking_code, a.is_anonymous,
            CASE WHEN a.is_anonymous = 1 THEN NULL ELSE u.first_name END AS client_first,
            CASE WHEN a.is_anonymous = 1 THEN NULL ELSE u.last_name END AS client_last
     FROM patient_reports r
     LEFT JOIN appointments a ON a.id = r.appointment_id
     LEFT JOIN users u ON u.id = r.patient_id AND COALESCE(a.is_anonymous, 1) = 0
     WHERE r.doctor_id = ?
     ORDER BY r.created_at DESC, r.id DESC"
);
$stmtMyReports->execute([$pid]);
$myReports = $stmtMyReports->fetchAll();

// Reports shared with this doctor by patients (strict anonymity)
$stmtShared = $pdo->prepare(
    "SELECT r.*, rs.is_anonymous AS share_anon, rs.consent_note, rs.created_at AS shared_at,
            CASE WHEN rs.is_anonymous = 1 THEN NULL ELSE u.first_name END AS client_first,
            CASE WHEN rs.is_anonymous = 1 THEN NULL ELSE u.last_name END AS client_last
     FROM report_shares rs
     JOIN patient_reports r ON r.id = rs.report_id
     LEFT JOIN users u ON u.id = r.patient_id AND rs.is_anonymous = 0
     WHERE rs.target_doctor_id = ? AND rs.status = 'active'
     ORDER BY rs.created_at DESC"
);
$stmtShared->execute([$pid]);
$sharedReports = $stmtShared->fetchAll();

$tab = ($_GET['tab'] ?? 'create') === 'shared' ? 'shared' : 'create';
$pageTitle = 'Patient Reports';
$activeNav = 'reports';
require __DIR__ . '/../includes/layouts/psych_header.php';
?>
        <section class="cc-welcome-strip psych">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-file-earmark-medical-fill"></i> Auto-Report Generator</span>
                <h1>Patient Reports</h1>
                <p>Generate structured clinical summaries from anonymous sessions in one click and review reports shared with you by patients.</p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric">
                    <strong><?= count($myReports) ?></strong>
                    <span>Created</span>
                </div>
                <div class="cc-welcome-metric">
                    <strong><?= count($sharedReports) ?></strong>
                    <span>Shared With Me</span>
                </div>
            </div>
        </section>

        <div class="cc-quick-pill-bar">
            <a href="<?= e(url('psychologist/reports.php?tab=create')) ?>" class="cc-quick-pill teal"><i class="bi bi-stars"></i> Create / Auto-Generate (<?= count($myReports) ?>)</a>
            <a href="<?= e(url('psychologist/reports.php?tab=shared')) ?>" class="cc-quick-pill teal"><i class="bi bi-share"></i> Shared With Me (<?= count($sharedReports) ?>)</a>
        </div>

        <?php if ($tab === 'create'): ?>
            <div class="cc-card" style="margin-bottom:20px;">
                <div class="cc-card-header">
                    <h3><i class="bi bi-stars"></i> Build or Auto-Generate Clinical Report</h3>
                    <?php if ($selectedApptId > 0 && $autoMode): ?>
                        <span class="cc-badge cc-badge-new"><i class="bi bi-magic"></i> Auto-Draft Loaded</span>
                    <?php endif; ?>
                </div>

                <!-- Step 1: Quick Auto-Draft selector -->
                <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px;padding-bottom:14px;border-bottom:1px dashed var(--cc-border);">
                    <select name="appt_id" required style="flex:1;min-width:220px;padding:9px 12px;border-radius:10px;border:1px solid var(--cc-border);background:var(--cc-surface-soft);color:var(--cc-text);">
                        <option value="">Select session to auto-draft...</option>
                        <?php foreach ($myAppts as $a):
                            $lbl = $a['is_anonymous'] ? 'Anonymous Client' : trim(($a['client_first'] ?? '') . ' ' . ($a['client_last'] ?? ''));
                        ?>
                            <option value="<?= (int)$a['id'] ?>" <?= $selectedApptId === (int)$a['id'] ? 'selected' : '' ?>>
                                <?= e($a['booking_code'] . ' — ' . $lbl . ' (' . format_date($a['appointment_date']) . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="auto" value="1">
                    <button type="submit" class="cc-btn cc-btn-light"><i class="bi bi-stars"></i> Auto-Fill Draft</button>
                </form>

                <!-- Step 2: Review & Save Report -->
                <form method="POST" style="display:grid;gap:12px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_report">
                    <input type="hidden" name="auto_generated" value="<?= (int)$draft['auto_generated'] ?>">
                    <input type="hidden" name="mood_snapshot" value="<?= e($draft['mood_snapshot']) ?>">
                    <div class="cc-form-row">
                        <div class="cc-form-group" style="margin:0;">
                            <label>Session</label>
                            <select name="appointment_id" required>
                                <option value="">Choose session...</option>
                                <?php foreach ($myAppts as $a):
                                    $lbl = $a['is_anonymous'] ? 'Anonymous Client' : trim(($a['client_first'] ?? '') . ' ' . ($a['client_last'] ?? ''));
                                ?>
                                    <option value="<?= (int)$a['id'] ?>" <?= $selectedApptId === (int)$a['id'] ? 'selected' : '' ?>>
                                        <?= e($a['booking_code'] . ' — ' . $lbl) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cc-form-group" style="margin:0;">
                            <label>Severity Level</label>
                            <select name="severity_level">
                                <?php foreach (['Low', 'Moderate', 'High'] as $sv): ?>
                                    <option value="<?= e($sv) ?>" <?= $draft['severity_level'] === $sv ? 'selected' : '' ?>><?= e($sv) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="cc-form-group" style="margin:0;">
                        <label>Report Title</label>
                        <input type="text" name="title" maxlength="160" value="<?= e($draft['title']) ?>" placeholder="e.g., Stress Management Assessment" required>
                    </div>
                    <div class="cc-form-group" style="margin:0;">
                        <label>Observed Symptoms &amp; Context</label>
                        <textarea name="symptoms_notes" rows="2" placeholder="Observed symptoms (do not include real identity if anonymous)..."><?= e($draft['symptoms_notes']) ?></textarea>
                    </div>
                    <div class="cc-form-group" style="margin:0;">
                        <label>Clinical Summary</label>
                        <textarea name="diagnosis_summary" rows="3" required placeholder="Clinical summary visible to both doctor and patient..."><?= e($draft['diagnosis_summary']) ?></textarea>
                    </div>
                    <div class="cc-form-row">
                        <div class="cc-form-group" style="margin:0;">
                            <label>Recommendations</label>
                            <textarea name="recommendations" rows="3"><?= e($draft['recommendations']) ?></textarea>
                        </div>
                        <div class="cc-form-group" style="margin:0;">
                            <label>Follow-up Plan</label>
                            <textarea name="follow_up_plan" rows="3"><?= e($draft['follow_up_plan']) ?></textarea>
                        </div>
                    </div>
                    <div>
                        <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-check2-circle"></i> Save &amp; Send Report to Patient</button>
                    </div>
                </form>
            </div>

            <div class="cc-card">
                <div class="cc-card-header"><h3><i class="bi bi-journal-check"></i> Reports You Created</h3></div>
                <?php if (!$myReports): ?>
                    <p style="color:var(--cc-muted);margin:0;">No reports created yet.</p>
                <?php else: foreach ($myReports as $r):
                    $who = ($r['is_anonymous'] ?? 1) ? 'Anonymous Client' : trim(($r['client_first'] ?? '') . ' ' . ($r['client_last'] ?? ''));
                ?>
                    <div class="cc-list-item">
                        <div class="cc-list-top">
                            <div>
                                <span class="cc-list-title"><?= e($r['title']) ?></span>
                                <span class="cc-code-pill" style="margin-left:6px;"><?= e($r['report_code']) ?></span>
                                <span class="cc-badge cc-badge-public"><?= e($who) ?></span>
                                <?php if ($r['auto_generated']): ?><span class="cc-badge cc-badge-new">Auto Report</span><?php endif; ?>
                            </div>
                            <a href="<?= e(url('public/print-report.php?id=' . (int)$r['id'])) ?>" target="_blank" rel="noopener" class="cc-btn cc-btn-light cc-btn-sm"><i class="bi bi-printer"></i> Print / PDF</a>
                        </div>
                        <p class="cc-list-excerpt"><?= e(mb_strimwidth($r['diagnosis_summary'], 0, 150, '...')) ?></p>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        <?php else: ?>
            <div class="cc-card">
                <div class="cc-card-header"><h3><i class="bi bi-share"></i> Reports Shared With You by Patients</h3></div>
                <?php if (!$sharedReports): ?>
                    <div class="cc-empty-state" style="padding:32px;">
                        <i class="bi bi-share"></i>
                        <h3>No shared reports yet</h3>
                        <p>When a patient chooses to share a previous report or personal note with you, it will appear here with privacy consent details.</p>
                    </div>
                <?php else: foreach ($sharedReports as $sr):
                    $who = $sr['share_anon'] ? 'Anonymous Patient' : trim(($sr['client_first'] ?? '') . ' ' . ($sr['client_last'] ?? ''));
                ?>
                    <div class="cc-list-item">
                        <div class="cc-list-top">
                            <div>
                                <span class="cc-list-title"><?= e($sr['title']) ?></span>
                                <span class="cc-code-pill" style="margin-left:6px;"><?= e($sr['report_code']) ?></span>
                                <span class="cc-badge cc-badge-anon"><?= e($who) ?></span>
                            </div>
                            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                <a href="<?= e(url('public/patient-history.php?report_id=' . (int)$sr['id'])) ?>" class="cc-btn cc-btn-light cc-btn-sm"><i class="bi bi-clock-history"></i> History</a>
                                <a href="<?= e(url('public/print-report.php?id=' . (int)$sr['id'])) ?>" target="_blank" rel="noopener" class="cc-btn cc-btn-light cc-btn-sm"><i class="bi bi-printer"></i> View / Print</a>
                            </div>
                        </div>
                        <div class="cc-list-meta">
                            <span>Shared <?= e(time_ago($sr['shared_at'])) ?></span>
                            <span>&bull; Severity: <strong><?= e($sr['severity_level']) ?></strong></span>
                            <?php if ($sr['consent_note']): ?><span>&bull; Note: <?= e($sr['consent_note']) ?></span><?php endif; ?>
                        </div>
                        <p class="cc-list-excerpt"><?= nl2br(e($sr['diagnosis_summary'])) ?></p>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        <?php endif; ?>
<?php require __DIR__ . '/../includes/layouts/psych_footer.php'; ?>
