<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('user');
$uid = (int)$user['id'];
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'add_patient_note') {
        $title = trim((string)($_POST['title'] ?? ''));
        $severity = in_array($_POST['severity_level'] ?? 'Low', ['Low', 'Moderate', 'High'], true) ? $_POST['severity_level'] : 'Low';
        $symptoms = trim((string)($_POST['symptoms_notes'] ?? ''));
        $summary = trim((string)($_POST['diagnosis_summary'] ?? ''));
        $recs = trim((string)($_POST['recommendations'] ?? ''));

        if ($title === '' || $summary === '') {
            flash('error', 'Report title and summary are required.');
        } else {
            $code = generate_report_code();
            $pdo->prepare(
                "INSERT INTO patient_reports (report_code, patient_id, doctor_id, title, severity_level, symptoms_notes, diagnosis_summary, recommendations, auto_generated, source_type)
                 VALUES (?, ?, NULL, ?, ?, ?, ?, ?, 0, 'patient_note')"
            )->execute([$code, $uid, mb_substr($title, 0, 160), $severity, $symptoms !== '' ? $symptoms : null, $summary, $recs !== '' ? $recs : null]);
            log_audit($uid, 'patient_report_added', 'report', (int)$pdo->lastInsertId(), 'Added personal health note ' . $code);
            flash('success', "Personal report [$code] saved. You can share it anytime with a verified doctor.");
        }
        redirect('dashboard/userdash/reports.php');
    }

    if ($action === 'share_report') {
        $reportId = (int)($_POST['report_id'] ?? 0);
        $targetDocId = (int)($_POST['target_doctor_id'] ?? 0);
        $isAnon = !empty($_POST['is_anonymous']) ? 1 : 0;
        $consent = trim((string)($_POST['consent_note'] ?? ''));

        $chkR = $pdo->prepare('SELECT id, report_code, title FROM patient_reports WHERE id = ? AND patient_id = ? LIMIT 1');
        $chkR->execute([$reportId, $uid]);
        $rep = $chkR->fetch();

        $chkD = $pdo->prepare("SELECT id, first_name, last_name FROM users WHERE id = ? AND role = 'psychologist' AND verification_status = 'verified' AND status = 'active' LIMIT 1");
        $chkD->execute([$targetDocId]);
        $doc = $chkD->fetch();

        if (!$rep || !$doc) {
            flash('error', 'Invalid report or doctor selected.');
        } else {
            $exists = $pdo->prepare('SELECT id FROM report_shares WHERE report_id = ? AND target_doctor_id = ? LIMIT 1');
            $exists->execute([$reportId, $targetDocId]);
            if ($exists->fetch()) {
                $pdo->prepare("UPDATE report_shares SET status = 'active', is_anonymous = ?, consent_note = ? WHERE report_id = ? AND target_doctor_id = ?")
                    ->execute([$isAnon, $consent !== '' ? mb_substr($consent, 0, 255) : null, $reportId, $targetDocId]);
            } else {
                $pdo->prepare(
                    "INSERT INTO report_shares (report_id, shared_by_patient_id, target_doctor_id, is_anonymous, consent_note, status)
                     VALUES (?, ?, ?, ?, ?, 'active')"
                )->execute([$reportId, $uid, $targetDocId, $isAnon, $consent !== '' ? mb_substr($consent, 0, 255) : null]);
            }
            create_notification(
                $targetDocId,
                'system',
                'Patient Report Shared With You',
                'A patient shared clinical report [' . $rep['report_code'] . '] with you for review.',
                'psychologist/reports.php?tab=shared'
            );
            log_audit($uid, 'report_shared', 'report', $reportId, 'Shared ' . $rep['report_code'] . ' with doctor #' . $targetDocId);
            flash('success', 'Report [' . $rep['report_code'] . '] shared with ' . $doc['first_name'] . ' ' . $doc['last_name'] . ($isAnon ? ' (anonymously).' : '.'));
        }
        redirect('dashboard/userdash/reports.php');
    }

    if ($action === 'revoke_share') {
        $shareId = (int)($_POST['share_id'] ?? 0);
        $pdo->prepare("UPDATE report_shares SET status = 'revoked' WHERE id = ? AND shared_by_patient_id = ?")
            ->execute([$shareId, $uid]);
        flash('success', 'Report share access revoked.');
        redirect('dashboard/userdash/reports.php');
    }
}

$doctors = $pdo->query(
    "SELECT id, first_name, last_name, specialization FROM users WHERE role = 'psychologist' AND verification_status = 'verified' AND status = 'active' ORDER BY first_name ASC"
)->fetchAll();

$stmtReports = $pdo->prepare(
    "SELECT r.*, u.first_name AS doc_first, u.last_name AS doc_last, u.specialization AS doc_spec, a.booking_code
     FROM patient_reports r
     LEFT JOIN users u ON u.id = r.doctor_id
     LEFT JOIN appointments a ON a.id = r.appointment_id
     WHERE r.patient_id = ?
     ORDER BY r.created_at DESC, r.id DESC"
);
$stmtReports->execute([$uid]);
$reports = $stmtReports->fetchAll();

$sharesByReport = [];
if ($reports) {
    $ids = array_map(fn($r) => (int)$r['id'], $reports);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $sStmt = $pdo->prepare(
        "SELECT rs.*, u.first_name AS doc_first, u.last_name AS doc_last
         FROM report_shares rs
         JOIN users u ON u.id = rs.target_doctor_id
         WHERE rs.report_id IN ($ph) AND rs.status = 'active'
         ORDER BY rs.created_at DESC"
    );
    $sStmt->execute($ids);
    foreach ($sStmt->fetchAll() as $sh) {
        $sharesByReport[(int)$sh['report_id']][] = $sh;
    }
}

$pageTitle = 'My Reports';
$activeNav = 'reports';
require __DIR__ . '/../../includes/layouts/user_header.php';
?>
        <section class="cc-welcome-strip user">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-file-earmark-medical-fill"></i> Private Clinical Records</span>
                <h1>My Health Reports</h1>
                <p>View doctor auto-generated reports, add your own personal notes, print PDF copies, and securely share any report with another verified doctor.</p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric">
                    <strong><?= count($reports) ?></strong>
                    <span>Total Reports</span>
                </div>
            </div>
        </section>

        <!-- Add Personal Patient Note / Report -->
        <div class="cc-card" style="margin-bottom:20px;">
            <div class="cc-card-header">
                <h3><i class="bi bi-plus-circle"></i> Add Personal Report / Health Note</h3>
            </div>
            <form method="POST" style="display:grid;gap:12px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_patient_note">
                <div class="cc-form-row">
                    <div class="cc-form-group" style="margin:0;">
                        <label>Report Title</label>
                        <input type="text" name="title" maxlength="160" placeholder="e.g., Sleep &amp; Anxiety Weekly Log" required>
                    </div>
                    <div class="cc-form-group" style="margin:0;">
                        <label>Concern Level</label>
                        <select name="severity_level">
                            <option value="Low">Low</option>
                            <option value="Moderate">Moderate</option>
                            <option value="High">High</option>
                        </select>
                    </div>
                </div>
                <div class="cc-form-group" style="margin:0;">
                    <label>Symptoms / Feelings (optional)</label>
                    <input type="text" name="symptoms_notes" placeholder="e.g., Trouble sleeping, mild restlessness before exams">
                </div>
                <div class="cc-form-group" style="margin:0;">
                    <label>Summary / Details</label>
                    <textarea name="diagnosis_summary" rows="3" placeholder="Summarize what you want doctors to know (external reports, medication notes, timeline)..." required></textarea>
                </div>
                <div class="cc-form-group" style="margin:0;">
                    <label>Goals / Questions for Doctor (optional)</label>
                    <input type="text" name="recommendations" placeholder="e.g., Looking for CBT coping strategies">
                </div>
                <div>
                    <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-save"></i> Save Report</button>
                </div>
            </form>
        </div>

        <!-- Existing Reports List -->
        <div class="cc-card">
            <div class="cc-card-header">
                <h3><i class="bi bi-folder2-open"></i> Saved Clinical &amp; Personal Reports</h3>
            </div>
            <?php if (!$reports): ?>
                <div class="cc-empty-state" style="padding:32px;">
                    <i class="bi bi-file-earmark-medical"></i>
                    <h3>No reports yet</h3>
                    <p>When your psychologist generates a session report, or when you save a personal health note above, it will appear here.</p>
                </div>
            <?php else: foreach ($reports as $r):
                $rid = (int)$r['id'];
                $sevClass = match ($r['severity_level']) { 'High' => 'flagged', 'Moderate' => 'pending', default => 'verified' };
                $activeShares = $sharesByReport[$rid] ?? [];
            ?>
                <div class="cc-list-item" style="margin-bottom:14px;">
                    <div class="cc-list-top">
                        <div>
                            <span class="cc-list-title"><?= e($r['title']) ?></span>
                            <span class="cc-code-pill" style="margin-left:6px;"><?= e($r['report_code']) ?></span>
                            <span class="cc-badge cc-badge-<?= e($sevClass) ?>" style="margin-left:4px;"><?= e($r['severity_level']) ?></span>
                            <?php if ($r['auto_generated']): ?>
                                <span class="cc-badge cc-badge-new"><i class="bi bi-stars"></i> Auto Report</span>
                            <?php elseif ($r['source_type'] === 'patient_note'): ?>
                                <span class="cc-badge cc-badge-public">Personal Note</span>
                            <?php endif; ?>
                        </div>
                        <a href="<?= e(url('public/print-report.php?id=' . $rid)) ?>" target="_blank" rel="noopener" class="cc-btn cc-btn-light cc-btn-sm"><i class="bi bi-printer"></i> Print / PDF</a>
                    </div>
                    <div class="cc-list-meta" style="margin-top:6px;">
                        <span><i class="bi bi-calendar3"></i> <?= e(format_date($r['created_at'])) ?></span>
                        <?php if ($r['doc_first']): ?>
                            <span>&bull; By <?= e($r['doc_first'] . ' ' . $r['doc_last']) ?></span>
                        <?php endif; ?>
                        <?php if ($r['booking_code']): ?>
                            <span>&bull; Session <?= e($r['booking_code']) ?></span>
                        <?php endif; ?>
                        <?php if ($r['mood_snapshot']): ?>
                            <span class="cc-badge cc-badge-anon"><?= e($r['mood_snapshot']) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($r['symptoms_notes']): ?>
                        <p class="cc-list-excerpt"><strong>Symptoms:</strong> <?= e($r['symptoms_notes']) ?></p>
                    <?php endif; ?>
                    <p class="cc-list-excerpt"><strong>Summary:</strong> <?= nl2br(e($r['diagnosis_summary'])) ?></p>
                    <?php if ($r['recommendations']): ?>
                        <p class="cc-list-excerpt"><strong>Recommendations:</strong> <?= nl2br(e($r['recommendations'])) ?></p>
                    <?php endif; ?>
                    <?php if ($r['follow_up_plan']): ?>
                        <p class="cc-list-excerpt"><strong>Follow-up Plan:</strong> <?= nl2br(e($r['follow_up_plan'])) ?></p>
                    <?php endif; ?>

                    <!-- Active Shares -->
                    <?php if ($activeShares): ?>
                        <div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                            <small style="color:var(--cc-muted);font-weight:700;">Shared with:</small>
                            <?php foreach ($activeShares as $sh): ?>
                                <form method="POST" style="display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:999px;background:var(--cc-surface-solid);border:1px solid var(--cc-border);font-size:0.75rem;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="revoke_share">
                                    <input type="hidden" name="share_id" value="<?= (int)$sh['id'] ?>">
                                    <span><?= e($sh['doc_first'] . ' ' . $sh['doc_last']) ?><?= $sh['is_anonymous'] ? ' (Anon)' : '' ?></span>
                                    <button type="submit" title="Revoke access" style="background:none;border:none;color:#e11d48;cursor:pointer;padding:0;font-weight:800;">&times;</button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Share with Another Doctor Form -->
                    <?php if ($doctors): ?>
                        <form method="POST" style="margin-top:12px;padding-top:10px;border-top:1px dashed var(--cc-border);display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="share_report">
                            <input type="hidden" name="report_id" value="<?= $rid ?>">
                            <select name="target_doctor_id" required style="padding:7px 10px;border-radius:9px;border:1px solid var(--cc-border);background:var(--cc-surface-solid);color:var(--cc-text);font-size:0.82rem;">
                                <option value="">Share with another doctor...</option>
                                <?php foreach ($doctors as $d): ?>
                                    <option value="<?= (int)$d['id'] ?>"><?= e($d['first_name'] . ' ' . $d['last_name'] . ($d['specialization'] ? ' — ' . $d['specialization'] : '')) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label style="font-size:0.79rem;color:var(--cc-text-secondary);display:inline-flex;align-items:center;gap:5px;">
                                <input type="checkbox" name="is_anonymous" value="1" checked> Hide my name
                            </label>
                            <input type="text" name="consent_note" maxlength="255" placeholder="Consent note (optional)" style="flex:1;min-width:160px;padding:7px 10px;border-radius:9px;border:1px solid var(--cc-border);background:var(--cc-surface-solid);color:var(--cc-text);font-size:0.82rem;">
                            <button type="submit" class="cc-btn cc-btn-primary cc-btn-sm"><i class="bi bi-share-fill"></i> Share</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; endif; ?>
        </div>
<?php require __DIR__ . '/../../includes/layouts/user_footer.php'; ?>
