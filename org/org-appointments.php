<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('org_admin');
$pdo = db();

$orgId = (int)($user['organization_id'] ?? 0);
$orgStmt = $pdo->prepare('SELECT * FROM organizations WHERE id = ? LIMIT 1');
$orgStmt->execute([$orgId]);
$org = $orgStmt->fetch();

if (!$org || $org['status'] !== 'active') {
    flash('error', 'Your organization is inactive or suspended.');
    logout_user();
    redirect('public/login.php');
}

if (is_post() && ($_POST['action'] ?? '') === 'resolve_flag') {
    require_csrf();
    $flagId = (int)($_POST['flag_id'] ?? 0);
    // Strict tenant isolation: ONLY resolve flags belonging to THIS organization!
    $upd = $pdo->prepare("UPDATE clinical_flags SET status = 'resolved', resolved_by = ?, resolved_at = ? WHERE id = ? AND organization_id = ?");
    $upd->execute([(int)$user['id'], sql_now(), $flagId, $orgId]);
    if ($upd->rowCount() > 0) {
        log_audit((int)$user['id'], 'org_resolve_clinical_flag', 'clinical_flag', $flagId, "Resolved private care alert in {$org['name']}");
        flash('success', 'Private care alert marked as resolved.');
    } else {
        flash('error', 'Care alert not found in your organization.');
    }
    redirect('org/org-appointments.php');
}

$status = trim((string)($_GET['status'] ?? ''));
$allowedStatuses = ['pending', 'confirmed', 'rescheduled', 'completed', 'cancelled'];
if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}
$docFilter = (int)($_GET['doctor_id'] ?? 0);

// Strictly ANONYMIZED query — NEVER selects patient name, email, phone, user_id, or private reason!
$sql = "SELECT a.id, a.booking_code, a.appointment_date, a.appointment_time, a.session_type,
               a.duration_minutes, a.status, a.created_at,
               u.first_name AS doc_first, u.last_name AS doc_last, u.specialization AS doc_spec
        FROM appointments a
        JOIN users u ON u.id = a.psychologist_id
        WHERE u.organization_id = ?";
$params = [$orgId];
if ($status !== '') {
    $sql .= ' AND a.status = ?';
    $params[] = $status;
}
if ($docFilter > 0) {
    $sql .= ' AND a.psychologist_id = ?';
    $params[] = $docFilter;
}
$sql .= ' ORDER BY a.appointment_date DESC, a.id DESC LIMIT 100';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$appointments = $stmt->fetchAll();

$docStmt = $pdo->prepare("SELECT id, first_name, last_name FROM users WHERE organization_id = ? AND role = 'psychologist' ORDER BY first_name ASC");
$docStmt->execute([$orgId]);
$orgDocs = $docStmt->fetchAll();

// Strictly ANONYMIZED private care flags belonging ONLY to THIS organization (zero patient PII!)
$cfStmt = $pdo->prepare(
    "SELECT cf.id, cf.flag_level, cf.flag_label, cf.note, cf.status, cf.created_at,
            d.first_name AS doc_first, d.last_name AS doc_last,
            a.booking_code, p.anon_post_code
     FROM clinical_flags cf
     JOIN users d ON d.id = cf.doctor_id
     LEFT JOIN appointments a ON a.id = cf.appointment_id
     LEFT JOIN posts p ON p.id = cf.post_id
     WHERE cf.organization_id = ?
     ORDER BY CASE WHEN cf.status = 'active' THEN 0 ELSE 1 END, cf.created_at DESC LIMIT 50"
);
$cfStmt->execute([$orgId]);
$orgFlags = $cfStmt->fetchAll();

$pageTitle = 'Org Appointments';
$activeNav = 'appointments';
require __DIR__ . '/../includes/layouts/org_header.php';
?>
        <section class="cc-welcome-strip psych">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-calendar2-week-fill"></i> <?= e($org['name']) ?></span>
                <h1>Anonymized Appointments</h1>
                <p>Operational schedule overview for your organization's doctors. Patient identities and clinical notes are strictly hidden to preserve CareConnect anonymity.</p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric"><strong><?= count($appointments) ?></strong><span>Shown</span></div>
            </div>
        </section>

        <div class="cc-card">
            <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px;align-items:center;">
                <select name="status" style="padding:9px 12px;border:1px solid var(--cc-border);border-radius:10px;background:var(--cc-card,#fff);">
                    <option value="">All Statuses</option>
                    <?php foreach ($allowedStatuses as $st): ?>
                        <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="doctor_id" style="padding:9px 12px;border:1px solid var(--cc-border);border-radius:10px;background:var(--cc-card,#fff);">
                    <option value="0">All Org Doctors</option>
                    <?php foreach ($orgDocs as $d): ?>
                        <option value="<?= (int)$d['id'] ?>" <?= $docFilter === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['first_name'] . ' ' . $d['last_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="cc-btn cc-btn-primary cc-btn-sm">Filter</button>
                <?php if ($status !== '' || $docFilter > 0): ?>
                    <a href="<?= e(url('org/org-appointments.php')) ?>" class="cc-btn cc-btn-light cc-btn-sm">Reset</a>
                <?php endif; ?>
            </form>

            <?php if (!$appointments): ?>
                <div class="cc-empty-state" style="padding:32px;">
                    <i class="bi bi-calendar2-x"></i>
                    <h3>No appointments match</h3>
                    <p>When members book sessions with your organization's verified doctors, anonymized schedule rows appear here.</p>
                </div>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table style="width:100%;border-collapse:collapse;font-size:0.88rem;">
                        <thead>
                            <tr style="border-bottom:1px solid var(--cc-border);text-align:left;color:var(--cc-muted);">
                                <th style="padding:10px 8px;">Booking Code</th>
                                <th style="padding:10px 8px;">Specialist</th>
                                <th style="padding:10px 8px;">Session Type</th>
                                <th style="padding:10px 8px;">Date &amp; Time</th>
                                <th style="padding:10px 8px;">Duration</th>
                                <th style="padding:10px 8px;">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($appointments as $a): ?>
                                <tr style="border-bottom:1px solid var(--cc-border-soft);">
                                    <td style="padding:10px 8px;"><span class="cc-code-pill"><?= e($a['booking_code']) ?></span></td>
                                    <td style="padding:10px 8px;"><strong><?= e($a['doc_first'] . ' ' . $a['doc_last']) ?></strong><br><small style="color:var(--cc-muted);"><?= e($a['doc_spec'] ?: 'Counselor') ?></small></td>
                                    <td style="padding:10px 8px;"><?= e($a['session_type']) ?></td>
                                    <td style="padding:10px 8px;"><?= e(format_date($a['appointment_date'])) ?> &middot; <?= e($a['appointment_time']) ?></td>
                                    <td style="padding:10px 8px;"><?= (int)$a['duration_minutes'] ?> min</td>
                                    <td style="padding:10px 8px;"><span class="cc-badge cc-badge-<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Private Clinical Care Alerts (Strictly Scoped to Org & Anonymized — Hidden from Patient!) -->
        <div class="cc-card" style="margin-top:20px;border-color:rgba(245,158,11,0.35);">
            <div class="cc-card-header">
                <h3><i class="bi bi-flag-fill" style="color:#d97706;"></i> Private Care Alerts (Staff Only — Hidden from Patients)</h3>
                <span class="cc-badge cc-badge-pending"><?= count(array_filter($orgFlags, fn($f) => $f['status'] === 'active')) ?> active</span>
            </div>
            <?php if (!$orgFlags): ?>
                <p style="color:var(--cc-muted);margin:0;">No private care alerts raised by your organization's doctors.</p>
            <?php else: foreach ($orgFlags as $cf): ?>
                <div class="cc-list-item">
                    <div class="cc-list-top">
                        <div>
                            <span class="cc-badge cc-badge-<?= $cf['flag_level'] === 'critical' ? 'flagged' : ($cf['flag_level'] === 'high' ? 'pending' : 'new') ?>"><?= e(strtoupper($cf['flag_level'])) ?></span>
                            <strong style="margin-left:6px;"><?= e($cf['flag_label']) ?></strong>
                            <?php if (!empty($cf['booking_code'])): ?><span class="cc-code-pill" style="margin-left:4px;"><?= e($cf['booking_code']) ?></span><?php endif; ?>
                            <?php if (!empty($cf['anon_post_code'])): ?><span class="cc-code-pill" style="margin-left:4px;"><?= e($cf['anon_post_code']) ?></span><?php endif; ?>
                            <span class="cc-badge cc-badge-<?= $cf['status'] === 'resolved' ? 'verified' : 'anon' ?>" style="margin-left:4px;"><?= e(ucfirst($cf['status'])) ?></span>
                        </div>
                        <?php if ($cf['status'] === 'active'): ?>
                            <form method="POST" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="resolve_flag">
                                <input type="hidden" name="flag_id" value="<?= (int)$cf['id'] ?>">
                                <button type="submit" class="cc-btn cc-btn-success cc-btn-sm"><i class="bi bi-check2"></i> Mark Resolved</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($cf['note'])): ?><p style="margin:6px 0 4px;font-size:0.88rem;line-height:1.5;"><?= nl2br(e($cf['note'])) ?></p><?php endif; ?>
                    <div class="cc-list-meta">
                        <span>Flagged by <?= e($cf['doc_first'] . ' ' . $cf['doc_last']) ?></span>
                        <span>&bull; <?= e(time_ago($cf['created_at'])) ?></span>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
<?php require __DIR__ . '/../includes/layouts/org_footer.php'; ?>
