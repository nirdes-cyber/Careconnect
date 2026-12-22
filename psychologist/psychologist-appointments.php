<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('psychologist');
$pid = (int)$user['id'];
$pdo = db();

if (is_post()) {
    require_csrf();
    if ($user['verification_status'] !== 'verified') {
        flash('error', 'Only verified psychologists can manage appointments.');
        redirect('psychologist/psychologist-appointments.php');
    }

    $apptId = (int)($_POST['appointment_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $chk = $pdo->prepare('SELECT * FROM appointments WHERE id = ? AND psychologist_id = ?');
    $chk->execute([$apptId, $pid]);
    $appt = $chk->fetch();

    if (!$appt) {
        flash('error', 'Appointment not found.');
        redirect('psychologist/psychologist-appointments.php');
    }

    if ($action === 'confirm') {
        if (!in_array($appt['status'], ['pending', 'rescheduled'], true)) {
            flash('error', 'Only pending or rescheduled appointments can be confirmed.');
            redirect('psychologist/psychologist-appointments.php');
        }
        $rawLink = trim($_POST['meeting_link'] ?? '');
        $link = safe_external_url($rawLink);
        if ($rawLink !== '' && $link === null) {
            flash('error', 'Meeting link must be a valid http:// or https:// URL.');
            redirect('psychologist/psychologist-appointments.php');
        }
        $pdo->prepare("UPDATE appointments SET status = 'confirmed', meeting_link = ?, updated_at = ? WHERE id = ?")
            ->execute([$link, sql_now(), $apptId]);
        log_audit($pid, 'confirm_appointment', 'appointment', $apptId, $appt['booking_code']);
        create_notification((int)$appt['user_id'], 'appointment', 'Appointment Confirmed', 'Your booking [' . $appt['booking_code'] . '] on ' . $appt['appointment_date'] . ' at ' . $appt['appointment_time'] . ' is confirmed.', 'dashboard/userdash/appointments.php');
        flash('success', 'Appointment confirmed!');
    } elseif ($action === 'complete') {
        if (!in_array($appt['status'], ['confirmed', 'pending', 'rescheduled'], true)) {
            flash('error', 'This appointment cannot be marked completed.');
            redirect('psychologist/psychologist-appointments.php');
        }
        $notes = trim($_POST['psychologist_notes'] ?? '');
        $pdo->prepare("UPDATE appointments SET status = 'completed', psychologist_notes = ?, updated_at = ? WHERE id = ?")
            ->execute([$notes !== '' ? $notes : null, sql_now(), $apptId]);
        log_audit($pid, 'complete_appointment', 'appointment', $apptId, $appt['booking_code']);
        create_notification((int)$appt['user_id'], 'appointment', 'Session Completed', 'Your counseling session [' . $appt['booking_code'] . '] has been marked completed.', 'dashboard/userdash/appointments.php');
        flash('success', 'Session marked completed.');
    } elseif ($action === 'cancel') {
        if (!in_array($appt['status'], ['pending', 'confirmed', 'rescheduled'], true)) {
            flash('error', 'This appointment cannot be cancelled.');
            redirect('psychologist/psychologist-appointments.php');
        }
        $pdo->prepare("UPDATE appointments SET status = 'cancelled', updated_at = ? WHERE id = ?")->execute([sql_now(), $apptId]);
        log_audit($pid, 'cancel_appointment', 'appointment', $apptId, $appt['booking_code']);
        create_notification((int)$appt['user_id'], 'appointment', 'Appointment Cancelled', 'Booking [' . $appt['booking_code'] . '] was cancelled by the psychologist.', 'dashboard/userdash/appointments.php');
        flash('success', 'Appointment cancelled.');
    }
    redirect('psychologist/psychologist-appointments.php');
}

// Strict anonymity: hide client name when is_anonymous = 1
$stmt = $pdo->prepare(
    "SELECT a.id, a.booking_code, a.appointment_date, a.appointment_time, a.session_type, a.duration_minutes,
            a.is_anonymous, a.reason, a.meeting_link, a.psychologist_notes, a.status,
            CASE WHEN a.is_anonymous = 1 THEN NULL ELSE u.first_name END AS client_first,
            CASE WHEN a.is_anonymous = 1 THEN NULL ELSE u.last_name END AS client_last
     FROM appointments a
     LEFT JOIN users u ON u.id = a.user_id AND a.is_anonymous = 0
     WHERE a.psychologist_id = ?
     ORDER BY a.appointment_date DESC, a.id DESC"
);
$stmt->execute([$pid]);
$appointments = $stmt->fetchAll();

$pageTitle = 'Appointments';
$activeNav = 'appointments';
$extraCss = ['css/psychologist/psychologist-appointments.css'];
require __DIR__ . '/../includes/layouts/psych_header.php';
?>
        <div class="page-header">
            <div>
                <h1>Appointments</h1>
                <p>Confirm, complete, or manage counseling sessions with users</p>
            </div>
        </div>

        <?php if (!$appointments): ?>
            <div class="cc-empty-state">
                <i class="bi bi-calendar-x"></i>
                <h3>No appointments yet</h3>
                <p>Booked sessions requested by users will appear here.</p>
            </div>
        <?php else: foreach ($appointments as $a): ?>
            <div class="cc-card">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
                    <div>
                        <h3 style="margin:0 0 6px;">
                            <?= $a['is_anonymous'] ? 'Anonymous Client' : e(trim($a['client_first'] . ' ' . $a['client_last'])) ?>
                        </h3>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                            <span class="cc-code-pill"><?= e($a['booking_code']) ?></span>
                            <span class="cc-badge cc-badge-<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span>
                            <span class="cc-badge cc-badge-anon"><?= e($a['session_type']) ?></span>
                            <?php if ($a['is_anonymous']): ?>
                                <span class="cc-badge cc-badge-anon"><i class="bi bi-incognito"></i> Identity Protected</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div style="text-align:right;font-size:0.9rem;color:#475569;">
                        <strong><?= e(format_date($a['appointment_date'])) ?></strong><br>
                        <span><?= e($a['appointment_time']) ?> (<?= (int)$a['duration_minutes'] ?> min)</span>
                    </div>
                </div>

                <?php if (!empty($a['reason'])): ?>
                    <p style="margin:12px 0 0;color:#475569;"><strong>Reason:</strong> <?= e($a['reason']) ?></p>
                <?php endif; ?>
                <?php if (($safeLink = safe_external_url($a['meeting_link'] ?? '')) !== null): ?>
                    <p style="margin:6px 0 0;font-size:0.9rem;"><strong>Meeting Link:</strong> <a href="<?= e($safeLink) ?>" target="_blank" rel="noopener noreferrer" style="color:var(--cc-primary);"><?= e($safeLink) ?></a></p>
                <?php endif; ?>
                <?php if (!empty($a['psychologist_notes'])): ?>
                    <div class="cc-reply-box"><strong>Session Notes:</strong> <?= e($a['psychologist_notes']) ?></div>
                <?php endif; ?>

                <?php if (in_array($a['status'], ['pending', 'rescheduled', 'confirmed'], true) && $user['verification_status'] === 'verified'): ?>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;padding-top:12px;border-top:1px solid #e2e8f0;">
                        <?php if ($a['status'] === 'confirmed'): ?>
                            <a href="<?= e(url('psychologist/session-chat.php?id=' . (int)$a['id'])) ?>" class="cc-btn cc-btn-primary cc-btn-sm"><i class="bi bi-chat-dots-fill"></i> Private Chat</a>
                        <?php else: ?>
                            <button type="button" class="cc-btn cc-btn-success cc-btn-sm" data-modal-open="confirm<?= (int)$a['id'] ?>"><i class="bi bi-check-circle"></i> Confirm</button>
                        <?php endif; ?>
                        <button type="button" class="cc-btn cc-btn-primary cc-btn-sm" data-modal-open="complete<?= (int)$a['id'] ?>"><i class="bi bi-check2-all"></i> Mark Completed</button>
                        <form method="POST" class="cc-inline-form" data-confirm="Cancel this appointment?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="cancel">
                            <input type="hidden" name="appointment_id" value="<?= (int)$a['id'] ?>">
                            <button type="submit" class="cc-btn cc-btn-danger cc-btn-sm"><i class="bi bi-x-circle"></i> Cancel</button>
                        </form>
                    </div>
                <?php elseif ($a['status'] === 'completed' && $user['verification_status'] === 'verified'): ?>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;padding-top:12px;border-top:1px solid #e2e8f0;">
                        <a href="<?= e(url('psychologist/session-chat.php?id=' . (int)$a['id'])) ?>" class="cc-btn cc-btn-light cc-btn-sm"><i class="bi bi-chat-text"></i> View Transcript</a>
                    </div>
                <?php endif; ?>
            </div>

            <div class="cc-modal-backdrop" id="confirm<?= (int)$a['id'] ?>">
                <div class="cc-modal">
                    <div class="cc-modal-header">
                        <h3>Confirm <?= e($a['booking_code']) ?></h3>
                        <button type="button" class="cc-modal-close" data-modal-close><i class="bi bi-x-lg"></i></button>
                    </div>
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="confirm">
                        <input type="hidden" name="appointment_id" value="<?= (int)$a['id'] ?>">
                        <div class="cc-form-group">
                            <label>Session / Meeting Link (Optional)</label>
                            <input type="url" name="meeting_link" value="<?= e($a['meeting_link']) ?>" placeholder="https://meet.google.com/...">
                        </div>
                        <div style="display:flex;justify-content:flex-end;gap:8px;">
                            <button type="button" class="cc-btn cc-btn-light" data-modal-close>Cancel</button>
                            <button type="submit" class="cc-btn cc-btn-success">Confirm Session</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="cc-modal-backdrop" id="complete<?= (int)$a['id'] ?>">
                <div class="cc-modal">
                    <div class="cc-modal-header">
                        <h3>Complete <?= e($a['booking_code']) ?></h3>
                        <button type="button" class="cc-modal-close" data-modal-close><i class="bi bi-x-lg"></i></button>
                    </div>
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="complete">
                        <input type="hidden" name="appointment_id" value="<?= (int)$a['id'] ?>">
                        <div class="cc-form-group">
                            <label>Follow-up Notes (Shared with client)</label>
                            <textarea name="psychologist_notes" rows="4" placeholder="Summary recommendations or coping exercises..."></textarea>
                        </div>
                        <div style="display:flex;justify-content:flex-end;gap:8px;">
                            <button type="button" class="cc-btn cc-btn-light" data-modal-close>Cancel</button>
                            <button type="submit" class="cc-btn cc-btn-primary">Mark Completed</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endforeach; endif; ?>
<?php require __DIR__ . '/../includes/layouts/psych_footer.php'; ?>
