<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('user');
$uid = (int)$user['id'];
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'book') {
        $psychId = (int)($_POST['psychologist_id'] ?? 0);
        $date = trim($_POST['appointment_date'] ?? '');
        $time = trim($_POST['appointment_time'] ?? '');
        $type = trim($_POST['session_type'] ?? 'Video Consultation');
        $reason = trim($_POST['reason'] ?? '');
        $isAnon = isset($_POST['is_anonymous']) ? 1 : 0;

        $chkPsych = $pdo->prepare("SELECT id, first_name, last_name FROM users WHERE id = ? AND role = 'psychologist' AND status = 'active' AND verification_status = 'verified'");
        $chkPsych->execute([$psychId]);
        $psych = $chkPsych->fetch();

        if (!$psych) {
            flash('error', 'Please select a verified psychologist.');
        } elseif ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < date('Y-m-d')) {
            flash('error', 'Please choose today or a future date.');
        } elseif (!in_array($time, APPOINTMENT_TIME_SLOTS, true)) {
            flash('error', 'Please choose a valid time slot.');
        } elseif (!in_array($type, SESSION_TYPES, true)) {
            flash('error', 'Please select a valid session type.');
        } else {
            // Double-booking conflict prevention
            $conflict = $pdo->prepare(
                "SELECT id FROM appointments
                 WHERE psychologist_id = ? AND appointment_date = ? AND appointment_time = ?
                   AND status IN ('pending','confirmed','rescheduled') LIMIT 1"
            );
            $conflict->execute([$psychId, $date, $time]);
            if ($conflict->fetch()) {
                flash('error', 'That time slot is already booked for this psychologist. Please choose another date or time.');
                redirect('dashboard/userdash/appointments.php?psych=' . $psychId);
            }

            $code = generate_booking_code();
            $stmt = $pdo->prepare(
                'INSERT INTO appointments (booking_code, user_id, psychologist_id, appointment_date, appointment_time, session_type, duration_minutes, is_anonymous, reason, status)
                 VALUES (?, ?, ?, ?, ?, ?, 45, ?, ?, \'pending\')'
            );
            $stmt->execute([$code, $uid, $psychId, $date, $time, $type, $isAnon, mb_substr($reason, 0, 500)]);

            create_notification(
                $psychId,
                'appointment',
                'New Appointment Request',
                'Appointment [' . $code . '] requested for ' . $date . ' at ' . $time . ' (' . $type . ').',
                'psychologist/psychologist-appointments.php'
            );
            log_audit($uid, 'book_appointment', 'appointment', (int)$pdo->lastInsertId(), $code);
            flash('success', 'Appointment requested (' . $code . ') with ' . $psych['first_name'] . ' ' . $psych['last_name'] . '.');
        }
        redirect('dashboard/userdash/appointments.php');
    }

    if ($action === 'cancel') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);
        $chk = $pdo->prepare("SELECT * FROM appointments WHERE id = ? AND user_id = ? AND status IN ('pending','confirmed','rescheduled')");
        $chk->execute([$apptId, $uid]);
        $appt = $chk->fetch();
        if ($appt) {
            $pdo->prepare("UPDATE appointments SET status = 'cancelled', updated_at = ? WHERE id = ?")->execute([sql_now(), $apptId]);
            create_notification((int)$appt['psychologist_id'], 'appointment', 'Appointment Cancelled', 'Booking [' . $appt['booking_code'] . '] was cancelled by the user.', 'psychologist/psychologist-appointments.php');
            flash('success', 'Appointment cancelled.');
        } else {
            flash('error', 'Appointment cannot be cancelled.');
        }
        redirect('dashboard/userdash/appointments.php');
    }

    if ($action === 'rate_doctor') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);
        $rating = (int)($_POST['rating'] ?? 0);
        $comment = mb_substr(trim((string)($_POST['comment'] ?? '')), 0, 500);

        $chk = $pdo->prepare("SELECT id, psychologist_id, booking_code FROM appointments WHERE id = ? AND user_id = ? AND status = 'completed' LIMIT 1");
        $chk->execute([$apptId, $uid]);
        $appt = $chk->fetch();
        if (!$appt) {
            flash('error', 'Only your own completed counseling sessions can be rated.');
        } elseif ($rating < 1 || $rating > 5) {
            flash('error', 'Please select a star rating between 1 and 5.');
        } else {
            $dup = $pdo->prepare('SELECT id FROM doctor_ratings WHERE appointment_id = ? LIMIT 1');
            $dup->execute([$apptId]);
            if ($dup->fetch()) {
                $pdo->prepare('UPDATE doctor_ratings SET rating = ?, comment = ?, updated_at = ? WHERE appointment_id = ? AND user_id = ?')
                    ->execute([$rating, $comment !== '' ? $comment : null, sql_now(), $apptId, $uid]);
            } else {
                $pdo->prepare('INSERT INTO doctor_ratings (appointment_id, user_id, psychologist_id, rating, comment) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$apptId, $uid, (int)$appt['psychologist_id'], $rating, $comment !== '' ? $comment : null]);
            }
            $newAvg = cc_refresh_doctor_rating((int)$appt['psychologist_id']);
            create_notification(
                (int)$appt['psychologist_id'],
                'system',
                'New Session Rating Received',
                "An anonymous member rated completed session [{$appt['booking_code']}] {$rating}/5 stars. Your average rating is now {$newAvg}★.",
                'psychologist/psychologist-dashboard.php'
            );
            log_audit($uid, 'rate_doctor', 'appointment', $apptId, "Rated {$rating}/5 stars for {$appt['booking_code']}");
            flash('success', "Thank you! Your {$rating}-star rating has been saved.");
        }
        redirect('dashboard/userdash/appointments.php');
    }

    if ($action === 'reschedule') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);
        $newDate = trim($_POST['appointment_date'] ?? '');
        $newTime = trim($_POST['appointment_time'] ?? '');
        $chk = $pdo->prepare("SELECT * FROM appointments WHERE id = ? AND user_id = ? AND status IN ('pending','confirmed','rescheduled')");
        $chk->execute([$apptId, $uid]);
        $appt = $chk->fetch();
        if (!$appt) {
            flash('error', 'Appointment not found.');
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDate) || $newDate < date('Y-m-d') || !in_array($newTime, APPOINTMENT_TIME_SLOTS, true)) {
            flash('error', 'Please provide a valid future date and time slot.');
        } else {
            $conflict = $pdo->prepare(
                "SELECT id FROM appointments
                 WHERE psychologist_id = ? AND appointment_date = ? AND appointment_time = ?
                   AND status IN ('pending','confirmed','rescheduled') AND id != ? LIMIT 1"
            );
            $conflict->execute([(int)$appt['psychologist_id'], $newDate, $newTime, $apptId]);
            if ($conflict->fetch()) {
                flash('error', 'That time slot is already booked. Please choose a different time.');
                redirect('dashboard/userdash/appointments.php');
            }
            $pdo->prepare("UPDATE appointments SET appointment_date = ?, appointment_time = ?, meeting_link = NULL, status = 'rescheduled', updated_at = ? WHERE id = ?")
                ->execute([$newDate, $newTime, sql_now(), $apptId]);
            create_notification((int)$appt['psychologist_id'], 'appointment', 'Appointment Rescheduled', 'Booking [' . $appt['booking_code'] . '] moved to ' . $newDate . ' at ' . $newTime . '.', 'psychologist/psychologist-appointments.php');
            flash('success', 'Appointment rescheduled to ' . $newDate . ' at ' . $newTime . '.');
        }
        redirect('dashboard/userdash/appointments.php');
    }
}

$psychologists = $pdo->query("SELECT id, first_name, last_name, specialization, availability, consultation_fee FROM users WHERE role = 'psychologist' AND status = 'active' AND verification_status = 'verified' ORDER BY first_name ASC")->fetchAll();
$preselectedPsych = (int)($_GET['psych'] ?? 0);

$stmtAppts = $pdo->prepare(
    "SELECT a.*, u.first_name, u.last_name, u.specialization,
            dr.rating AS my_rating, dr.comment AS my_rating_comment
     FROM appointments a
     JOIN users u ON u.id = a.psychologist_id
     LEFT JOIN doctor_ratings dr ON dr.appointment_id = a.id
     WHERE a.user_id = ?
     ORDER BY a.appointment_date DESC, a.id DESC"
);
$stmtAppts->execute([$uid]);
$appointments = $stmtAppts->fetchAll();

$upcoming = array_filter($appointments, fn($a) => in_array($a['status'], ['pending', 'confirmed', 'rescheduled'], true));
$completed = array_filter($appointments, fn($a) => $a['status'] === 'completed');
$cancelled = array_filter($appointments, fn($a) => $a['status'] === 'cancelled');

$pageTitle = 'Appointments';
$activeNav = 'appointments';
$extraCss = ['css/appointment.css'];
require __DIR__ . '/../../includes/layouts/user_header.php';
?>
        <div class="page-header">
            <div>
                <h1>Appointments</h1>
                <p>Book and manage your confidential counseling sessions</p>
            </div>
            <button type="button" class="btn-book" data-modal-open="bookModal">
                <i class="bi bi-plus"></i> Book New Session
            </button>
        </div>

        <div class="appt-stats">
            <div class="stat-item"><span class="stat-num"><?= count($upcoming) ?></span><span class="stat-lbl">Upcoming</span></div>
            <div class="stat-line"></div>
            <div class="stat-item"><span class="stat-num"><?= count($completed) ?></span><span class="stat-lbl">Completed</span></div>
            <div class="stat-line"></div>
            <div class="stat-item"><span class="stat-num"><?= count($cancelled) ?></span><span class="stat-lbl">Cancelled</span></div>
        </div>

        <div class="appt-grid">
            <div class="appt-col">
                <h3 class="col-title"><i class="bi bi-clock"></i> Upcoming Sessions</h3>
                <?php if (!$upcoming): ?>
                    <div class="cc-empty-state">
                        <i class="bi bi-calendar2-plus"></i>
                        <h3>No upcoming sessions</h3>
                        <p>Request a counseling session with a verified psychologist anytime.</p>
                    </div>
                <?php else: foreach ($upcoming as $a): ?>
                    <div class="appt-card">
                        <div class="appt-top">
                            <div class="appt-doctor">
                                <img src="<?= e(avatar_url(['first_name' => $a['first_name'], 'last_name' => $a['last_name']], 80)) ?>" alt="<?= e($a['first_name']) ?>">
                                <div>
                                    <h4><?= e($a['first_name'] . ' ' . $a['last_name']) ?></h4>
                                    <span><?= e($a['specialization'] ?: 'Verified Psychologist') ?></span>
                                </div>
                            </div>
                            <span class="cc-badge cc-badge-<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span>
                        </div>
                        <div class="appt-info">
                            <div class="info-row"><i class="bi bi-hash"></i><span><?= e($a['booking_code']) ?></span></div>
                            <div class="info-row"><i class="bi bi-calendar-event"></i><span><?= e(format_date($a['appointment_date'], 'l, d F Y')) ?></span></div>
                            <div class="info-row"><i class="bi bi-clock"></i><span><?= e($a['appointment_time']) ?> (<?= (int)$a['duration_minutes'] ?> min)</span></div>
                            <div class="info-row"><i class="bi bi-camera-video"></i><span><?= e($a['session_type']) ?></span></div>
                            <div class="info-row"><i class="bi <?= $a['is_anonymous'] ? 'bi-incognito' : 'bi-person' ?>"></i><span><?= $a['is_anonymous'] ? 'Anonymous Session' : 'Standard Session' ?></span></div>
                            <?php if (($safeLink = safe_external_url($a['meeting_link'] ?? '')) !== null && $a['status'] === 'confirmed'): ?>
                                <div class="info-row"><i class="bi bi-link-45deg"></i><a href="<?= e($safeLink) ?>" target="_blank" rel="noopener noreferrer" style="color:var(--cc-primary);font-weight:600;">Join Session Link</a></div>
                                <?php if ($a['is_anonymous']): ?>
                                    <small style="color:var(--cc-muted);display:block;margin-top:4px;"><i class="bi bi-shield-lock"></i> Privacy tip: For anonymity, join using a nickname / incognito browser profile.</small>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                        <div class="appt-btns" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;">
                            <?php if ($a['status'] === 'confirmed'): ?>
                                <a href="<?= e(url('dashboard/userdash/session-chat.php?id=' . (int)$a['id'])) ?>" class="cc-btn cc-btn-primary cc-btn-sm"><i class="bi bi-chat-dots-fill"></i> Private Chat</a>
                            <?php endif; ?>
                            <button type="button" class="cc-btn cc-btn-warning cc-btn-sm" data-modal-open="resched<?= (int)$a['id'] ?>"><i class="bi bi-clock"></i> Reschedule</button>
                            <form method="POST" class="cc-inline-form" data-confirm="Cancel this appointment?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="cancel">
                                <input type="hidden" name="appointment_id" value="<?= (int)$a['id'] ?>">
                                <button type="submit" class="cc-btn cc-btn-danger cc-btn-sm"><i class="bi bi-x-circle"></i> Cancel</button>
                            </form>
                        </div>
                    </div>

                    <div class="cc-modal-backdrop" id="resched<?= (int)$a['id'] ?>">
                        <div class="cc-modal">
                            <div class="cc-modal-header">
                                <h3>Reschedule <?= e($a['booking_code']) ?></h3>
                                <button type="button" class="cc-modal-close" data-modal-close><i class="bi bi-x-lg"></i></button>
                            </div>
                            <form method="POST">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="reschedule">
                                <input type="hidden" name="appointment_id" value="<?= (int)$a['id'] ?>">
                                <div class="cc-form-row">
                                    <div class="cc-form-group">
                                        <label>New Date</label>
                                        <input type="date" name="appointment_date" min="<?= date('Y-m-d') ?>" value="<?= e($a['appointment_date']) ?>" required>
                                    </div>
                                    <div class="cc-form-group">
                                        <label>New Time</label>
                                        <select name="appointment_time" required>
                                            <?php foreach (APPOINTMENT_TIME_SLOTS as $slot): ?>
                                                <option value="<?= e($slot) ?>" <?= $a['appointment_time'] === $slot ? 'selected' : '' ?>><?= e($slot) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div style="display:flex;justify-content:flex-end;gap:8px;">
                                    <button type="button" class="cc-btn cc-btn-light" data-modal-close>Cancel</button>
                                    <button type="submit" class="cc-btn cc-btn-primary">Confirm Reschedule</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>

            <div class="appt-col">
                <h3 class="col-title"><i class="bi bi-clock-history"></i> Past &amp; Cancelled Sessions</h3>
                <?php $past = array_merge($completed, $cancelled); if (!$past): ?>
                    <div class="cc-empty-state">
                        <i class="bi bi-check2-circle"></i>
                        <h3>No past sessions</h3>
                        <p>Your completed and cancelled sessions will be listed here.</p>
                    </div>
                <?php else: foreach ($past as $a): ?>
                    <div class="appt-card">
                        <div class="appt-top">
                            <div class="appt-doctor">
                                <img src="<?= e(avatar_url(['first_name' => $a['first_name'], 'last_name' => $a['last_name']], 80)) ?>" alt="<?= e($a['first_name']) ?>">
                                <div>
                                    <h4><?= e($a['first_name'] . ' ' . $a['last_name']) ?></h4>
                                    <span><?= e($a['booking_code']) ?> &bull; <?= e($a['session_type']) ?></span>
                                </div>
                            </div>
                            <span class="cc-badge cc-badge-<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span>
                        </div>
                        <div class="appt-info">
                            <div class="info-row"><i class="bi bi-calendar-event"></i><span><?= e(format_date($a['appointment_date'])) ?> at <?= e($a['appointment_time']) ?></span></div>
                            <?php if (!empty($a['psychologist_notes'])): ?>
                                <div class="cc-reply-box" style="margin-top:8px;">
                                    <strong>Session Notes:</strong>
                                    <p style="margin:4px 0 0;font-size:0.88rem;"><?= e($a['psychologist_notes']) ?></p>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if ($a['status'] === 'completed'): ?>
                            <div class="appt-btns" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:12px;">
                                <a href="<?= e(url('dashboard/userdash/session-chat.php?id=' . (int)$a['id'])) ?>" class="cc-btn cc-btn-light cc-btn-sm"><i class="bi bi-chat-text"></i> View Transcript</a>
                                <?php if (!empty($a['my_rating'])): ?>
                                    <span class="cc-badge cc-badge-verified"><i class="bi bi-star-fill"></i> Rated <?= (int)$a['my_rating'] ?>/5</span>
                                    <button type="button" class="cc-btn cc-btn-light cc-btn-sm" data-modal-open="rateModal<?= (int)$a['id'] ?>">Update Rating</button>
                                <?php else: ?>
                                    <button type="button" class="cc-btn cc-btn-primary cc-btn-sm" data-modal-open="rateModal<?= (int)$a['id'] ?>"><i class="bi bi-star-fill"></i> Rate Doctor</button>
                                <?php endif; ?>
                            </div>
                            <div class="cc-modal-backdrop" id="rateModal<?= (int)$a['id'] ?>">
                                <div class="cc-modal">
                                    <div class="cc-modal-header">
                                        <h3>Rate <?= e($a['first_name'] . ' ' . $a['last_name']) ?></h3>
                                        <button type="button" class="cc-modal-close" data-modal-close><i class="bi bi-x-lg"></i></button>
                                    </div>
                                    <form method="POST">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="rate_doctor">
                                        <input type="hidden" name="appointment_id" value="<?= (int)$a['id'] ?>">
                                        <p style="font-size:0.84rem;color:var(--cc-muted);margin:0 0 8px;">Your rating is completely anonymous and helps other members choose verified psychologists.</p>
                                        <label style="font-weight:700;font-size:0.88rem;">Star Rating *</label>
                                        <div class="cc-star-picker">
                                            <?php $curR = (int)($a['my_rating'] ?? 5); for ($s = 5; $s >= 1; $s--): ?>
                                                <input type="radio" id="star<?= (int)$a['id'] ?>_<?= $s ?>" name="rating" value="<?= $s ?>" <?= $curR === $s ? 'checked' : '' ?> required>
                                                <label for="star<?= (int)$a['id'] ?>_<?= $s ?>" title="<?= $s ?> star<?= $s === 1 ? '' : 's' ?>">&#9733;</label>
                                            <?php endfor; ?>
                                        </div>
                                        <div class="cc-form-group">
                                            <label>Anonymous Feedback (Optional)</label>
                                            <textarea name="comment" rows="3" maxlength="500" placeholder="How helpful was your consultation?"><?= e((string)($a['my_rating_comment'] ?? '')) ?></textarea>
                                        </div>
                                        <div style="display:flex;justify-content:flex-end;gap:8px;">
                                            <button type="button" class="cc-btn cc-btn-light" data-modal-close>Cancel</button>
                                            <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-star-fill"></i> Submit Rating</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>

        <!-- Book Appointment Modal -->
        <div class="cc-modal-backdrop <?= $preselectedPsych > 0 ? 'open' : '' ?>" id="bookModal">
            <div class="cc-modal">
                <div class="cc-modal-header">
                    <h3>Book Counseling Session</h3>
                    <button type="button" class="cc-modal-close" data-modal-close><i class="bi bi-x-lg"></i></button>
                </div>
                <?php if (!$psychologists): ?>
                    <p style="color:#64748b;">No verified psychologists are available yet. Please check back soon.</p>
                <?php else: ?>
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="book">
                        <div class="cc-form-group">
                            <label>Verified Psychologist *</label>
                            <select name="psychologist_id" required>
                                <option value="">Select psychologist</option>
                                <?php foreach ($psychologists as $ps): ?>
                                    <option value="<?= (int)$ps['id'] ?>" <?= $preselectedPsych === (int)$ps['id'] ? 'selected' : '' ?>>
                                        <?= e($ps['first_name'] . ' ' . $ps['last_name'] . ' — ' . ($ps['specialization'] ?: 'Counseling')) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cc-form-row">
                            <div class="cc-form-group">
                                <label>Date *</label>
                                <input type="date" name="appointment_date" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+1 day')) ?>" required>
                            </div>
                            <div class="cc-form-group">
                                <label>Preferred Time *</label>
                                <select name="appointment_time" required>
                                    <?php foreach (APPOINTMENT_TIME_SLOTS as $slot): ?>
                                        <option value="<?= e($slot) ?>"><?= e($slot) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="cc-form-group">
                            <label>Session Type *</label>
                            <select name="session_type" required>
                                <?php foreach (SESSION_TYPES as $st): ?>
                                    <option value="<?= e($st) ?>"><?= e($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cc-form-group">
                            <label>Brief Concern (Optional)</label>
                            <textarea name="reason" rows="3" maxlength="500" placeholder="What would you like to talk about?"></textarea>
                        </div>
                        <label style="display:flex;align-items:center;gap:8px;margin-bottom:16px;font-size:0.9rem;">
                            <input type="checkbox" name="is_anonymous" value="1" checked>
                            Request anonymous session (hide my real name until I choose to share)
                        </label>
                        <div style="display:flex;justify-content:flex-end;gap:8px;">
                            <button type="button" class="cc-btn cc-btn-light" data-modal-close>Cancel</button>
                            <button type="submit" class="cc-btn cc-btn-primary">Request Session</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
<?php require __DIR__ . '/../../includes/layouts/user_footer.php'; ?>
