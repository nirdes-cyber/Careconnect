<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('psychologist');
$pid = (int)$user['id'];
$pdo = db();

if ($user['verification_status'] !== 'verified') {
    flash('error', 'Only admin-verified psychologists can access session chats.');
    redirect('psychologist/psychologist-appointments.php');
}

$apptId = (int)($_GET['id'] ?? 0);
// STRICT ANONYMITY PROJECTION: never select user email/phone/id_number, and hide name when is_anonymous = 1
$stmt = $pdo->prepare(
    "SELECT a.id, a.booking_code, a.user_id, a.appointment_date, a.appointment_time, a.session_type,
            a.is_anonymous, a.status,
            CASE WHEN a.is_anonymous = 1 THEN NULL ELSE u.first_name END AS client_first,
            CASE WHEN a.is_anonymous = 1 THEN NULL ELSE u.last_name END AS client_last
     FROM appointments a
     LEFT JOIN users u ON u.id = a.user_id AND a.is_anonymous = 0
     WHERE a.id = ? AND a.psychologist_id = ? LIMIT 1"
);
$stmt->execute([$apptId, $pid]);
$appt = $stmt->fetch();

if (!$appt) {
    flash('error', 'Session not found or access denied.');
    redirect('psychologist/psychologist-appointments.php');
}

if (!in_array($appt['status'], ['confirmed', 'completed'], true)) {
    flash('warning', 'Confirm the appointment first to open the private counseling chat.');
    redirect('psychologist/psychologist-appointments.php');
}

$clientLabel = $appt['is_anonymous'] ? 'Anonymous Client' : trim(($appt['client_first'] ?? '') . ' ' . ($appt['client_last'] ?? ''));
// Messaging remains open even after a session ends (completed) for ongoing follow-up
$canSend = in_array($appt['status'], ['confirmed', 'completed'], true);

if (is_post()) {
    require_csrf();
    $action = (string)($_POST['action'] ?? 'send');
    if ($action === 'clinical_flag') {
        $level = (string)($_POST['flag_level'] ?? 'watch');
        if (!in_array($level, ['watch', 'high', 'critical'], true)) {
            $level = 'watch';
        }
        $label = (string)($_POST['flag_label'] ?? 'Needs Follow-Up');
        if (!in_array($label, cc_clinical_flag_labels(), true)) {
            $label = 'Needs Follow-Up';
        }
        $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 1000);
        $orgIdForFlag = !empty($user['organization_id']) ? (int)$user['organization_id'] : null;

        $pdo->prepare(
            "INSERT INTO clinical_flags (patient_id, doctor_id, organization_id, appointment_id, flag_level, flag_label, note, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'active')"
        )->execute([(int)$appt['user_id'], $pid, $orgIdForFlag, $apptId, $level, $label, $note !== '' ? $note : null]);

        // Notify Super Admin & Org Admin (if org-linked) — NEVER notify the patient!
        notify_admins('verification', 'Private Care Flag Added', "Dr. {$user['first_name']} {$user['last_name']} added a private [{$level}] flag ({$label}) on booking {$appt['booking_code']}.", 'admin/admin-watchlist.php');
        if ($orgIdForFlag !== null) {
            $oaStmt = $pdo->prepare("SELECT id FROM users WHERE role = 'org_admin' AND organization_id = ? AND status = 'active'");
            $oaStmt->execute([$orgIdForFlag]);
            foreach ($oaStmt->fetchAll() as $oa) {
                create_notification((int)$oa['id'], 'system', 'Private Care Alert [' . $appt['booking_code'] . ']', "Dr. {$user['first_name']} {$user['last_name']} marked a private [{$level}] care flag ({$label}).", 'org/org-appointments.php');
            }
        }
        log_audit($pid, 'add_clinical_flag', 'appointment', $apptId, "Private {$level} flag ({$label}) on {$appt['booking_code']}");
        flash('success', 'Private care flag saved. Only doctors, your organization admin (if linked), and Super Admin can see this — never the patient.');
        redirect('psychologist/session-chat.php?id=' . $apptId);
    }

    if ($action === 'delete_msg') {
        $msgId = (int)($_POST['message_id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM session_messages WHERE id = ? AND appointment_id = ? AND sender_role = 'psychologist' AND sender_id = ?");
        $del->execute([$msgId, $apptId, $pid]);
        flash($del->rowCount() > 0 ? 'success' : 'error', $del->rowCount() > 0 ? 'Message deleted.' : 'Could not delete message.');
        redirect('psychologist/session-chat.php?id=' . $apptId);
    }

    if (!$canSend) {
        flash('error', 'Chat is unavailable until this appointment is confirmed.');
        redirect('psychologist/session-chat.php?id=' . $apptId);
    }
    $text = trim($_POST['message'] ?? '');
    if ($text === '' || mb_strlen($text) > 2000) {
        flash('error', 'Message must be between 1 and 2000 characters.');
        redirect('psychologist/session-chat.php?id=' . $apptId);
    }
    $guard = cc_check_message_privacy($text);
    if (!$guard['allowed']) {
        cc_log_message_violation($apptId, 'psychologist', $pid, $guard['types']);
        flash('error', $guard['reason']);
        redirect('psychologist/session-chat.php?id=' . $apptId);
    }
    $pdo->prepare("INSERT INTO session_messages (appointment_id, sender_role, sender_id, message) VALUES (?, 'psychologist', ?, ?)")
        ->execute([$apptId, $pid, $text]);
    // Chat alerts appear directly inside the Messages sidebar badge (not Notifications bell)
    redirect('psychologist/session-chat.php?id=' . $apptId);
}

// Mark incoming messages read
$pdo->prepare("UPDATE session_messages SET is_read = 1 WHERE appointment_id = ? AND sender_role = 'user' AND is_read = 0")
    ->execute([$apptId]);

// STRICT ANONYMITY: never expose sender_id to template
$mStmt = $pdo->prepare('SELECT id, sender_role, message, is_read, created_at FROM session_messages WHERE appointment_id = ? ORDER BY id ASC');
$mStmt->execute([$apptId]);
$messages = $mStmt->fetchAll();
$lastMsgId = $messages ? (int)end($messages)['id'] : 0;
$wsToken = ($canSend && WS_ENABLED)
    ? ws_issue_chat_token($pid, 'psychologist', $apptId, (string)$appt['booking_code'], (bool)$appt['is_anonymous'])
    : null;

$activeFlagStmt = $pdo->prepare("SELECT COUNT(*) FROM clinical_flags WHERE patient_id = ? AND status = 'active'");
$activeFlagStmt->execute([(int)$appt['user_id']]);
$activePatientFlags = (int)$activeFlagStmt->fetchColumn();

$pageTitle = 'Session Chat';
$activeNav = 'messages';
require __DIR__ . '/../includes/layouts/psych_header.php';
?>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px;">
            <a href="<?= e(url('psychologist/messages.php')) ?>" class="back-link" style="margin-bottom:0;"><i class="bi bi-arrow-left"></i> Back to Messages</a>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <button type="button" class="cc-btn cc-btn-warning cc-btn-sm" data-modal-open="privateFlagModal"><i class="bi bi-flag-fill"></i> Private Care Flag<?= $activePatientFlags > 0 ? ' (' . $activePatientFlags . ')' : '' ?></button>
                <a href="<?= e(url('public/patient-history.php?appt_id=' . $apptId)) ?>" class="cc-btn cc-btn-light cc-btn-sm"><i class="bi bi-clock-history"></i> History</a>
                <a href="<?= e(url('psychologist/reports.php?appt_id=' . $apptId . '&auto=1')) ?>" class="cc-btn cc-btn-primary cc-btn-sm"><i class="bi bi-file-earmark-medical"></i> Auto-Generate Patient Report</a>
            </div>
        </div>

        <div class="cc-chat-shell">
            <div class="cc-chat-topbar">
                <div>
                    <strong style="font-size:1rem;"><?= e($clientLabel) ?></strong>
                    <div style="font-size:0.8rem;color:var(--cc-muted);margin-top:2px;">
                        <span class="cc-code-pill"><?= e($appt['booking_code']) ?></span>
                        <?= e($appt['session_type']) ?> &bull; <?= e(format_date($appt['appointment_date'])) ?> <?= e($appt['appointment_time']) ?>
                    </div>
                </div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    <?php if ($appt['is_anonymous']): ?>
                        <span class="cc-badge cc-badge-anon"><i class="bi bi-incognito"></i> Identity Protected</span>
                    <?php endif; ?>
                    <?php if ($canSend): ?>
                        <span class="cc-badge cc-badge-public" id="peerPresenceBadge" hidden>Peer Offline</span>
                        <span class="cc-badge cc-badge-new" id="wsStatusBadge" title="Real-time WebSocket with automatic polling fallback"><i class="bi bi-broadcast"></i> <span id="wsStatusText">Live Sync</span></span>
                    <?php endif; ?>
                    <span class="cc-badge cc-badge-<?= e($appt['status']) ?>"><?= e(ucfirst($appt['status'])) ?></span>
                </div>
            </div>

            <div class="cc-chat-stream" id="chatStream">
                <?php if (!$messages): ?>
                    <div class="cc-empty-state" style="margin:auto;max-width:380px;padding:28px;">
                        <i class="bi bi-chat-left-heart"></i>
                        <h3>Ready for confidential counseling</h3>
                        <p>Messages exchanged here stay private inside CareConnect without exposing client identity.</p>
                    </div>
                <?php else: foreach ($messages as $m): $mine = ($m['sender_role'] === 'psychologist'); ?>
                    <div class="cc-msg <?= $mine ? 'cc-msg-mine' : 'cc-msg-peer' ?>" data-msg-id="<?= (int)$m['id'] ?>">
                        <div style="white-space:pre-wrap;"><?= e($m['message']) ?></div>
                        <div class="cc-msg-meta">
                            <span><?= $mine ? 'You' : e($clientLabel) ?></span>
                            <span>
                                <?= e(time_ago($m['created_at'])) ?><?= $mine && $m['is_read'] ? ' &bull; Read' : '' ?>
                                <?php if ($mine): ?>
                                    <form method="POST" style="display:inline;margin-left:6px;" data-confirm="Delete this message?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_msg">
                                        <input type="hidden" name="message_id" value="<?= (int)$m['id'] ?>">
                                        <button type="submit" title="Delete message" style="background:none;border:none;color:inherit;opacity:0.8;cursor:pointer;padding:0;font-size:0.76rem;"><i class="bi bi-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>

            <div style="padding:6px 18px;font-size:0.75rem;color:var(--cc-muted);background:var(--cc-surface-soft);border-top:1px solid var(--cc-border-soft);">
                <i class="bi bi-shield-check"></i> Links, emails, and contact numbers are automatically blocked &amp; deleted. Messaging stays open even after session completion.
            </div>
            <div id="ccTypingIndicator" class="cc-typing-indicator" hidden></div>
            <div id="ccWsError" class="cc-alert cc-alert-error" style="margin:0 16px 8px;padding:8px 12px;font-size:0.82rem;" hidden></div>

            <?php if ($canSend): ?>
                <form method="POST" class="cc-chat-composer">
                    <?= csrf_field() ?>
                    <textarea name="message" rows="1" maxlength="2000" placeholder="Write compassionate counseling guidance (do not ask for real identity)..." required></textarea>
                    <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-send-fill"></i> Send</button>
                </form>
            <?php else: ?>
                <div class="cc-chat-composer" style="justify-content:center;color:var(--cc-muted);font-size:0.88rem;">
                    <i class="bi bi-lock"></i> Session completed — transcript is read-only.
                </div>
            <?php endif; ?>
        </div>
        <?php if ($canSend): ?>
        <div id="ccChatConfig" hidden
             data-can-send="1"
             data-ws-enabled="<?= ($wsToken !== null) ? '1' : '0' ?>"
             data-ws-url="<?= e(WS_PUBLIC_URL) ?>"
             data-ws-token="<?= e($wsToken ?? '') ?>"
             data-poll-url="<?= e(url('psychologist/session-chat-poll.php?id=' . $apptId)) ?>"
             data-role="psychologist"
             data-peer-label="<?= e($clientLabel) ?>"
             data-last-id="<?= (int)$lastMsgId ?>"></div>
        <script src="<?= e(asset('js/careconnect-ws-chat.js')) ?>?v=3.1"></script>
        <?php endif; ?>

        <!-- Doctor-Only Private Care Flag Modal (Strictly Hidden from Patient) -->
        <div class="cc-modal-backdrop" id="privateFlagModal">
            <div class="cc-modal">
                <div class="cc-modal-header">
                    <h3><i class="bi bi-shield-lock-fill"></i> Private Care Flag (<?= e($appt['booking_code']) ?>)</h3>
                    <button type="button" class="cc-modal-close" data-modal-close><i class="bi bi-x-lg"></i></button>
                </div>
                <p style="font-size:0.84rem;color:var(--cc-muted);margin:0 0 12px;">
                    <strong>Strictly confidential:</strong> The patient will <strong>never</strong> see this flag. Only verified doctors, your organization admin (anonymized), and Super Admin can view it.
                </p>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="clinical_flag">
                    <div class="cc-form-row">
                        <div class="cc-form-group">
                            <label>Priority Level</label>
                            <select name="flag_level" required>
                                <option value="watch">Watch (Gentle Monitoring)</option>
                                <option value="high">High Priority</option>
                                <option value="critical">Critical Risk</option>
                            </select>
                        </div>
                        <div class="cc-form-group">
                            <label>Reason Label</label>
                            <select name="flag_label" required>
                                <?php foreach (cc_clinical_flag_labels() as $lbl): ?>
                                    <option value="<?= e($lbl) ?>"><?= e($lbl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="cc-form-group">
                        <label>Confidential Clinical Note (optional)</label>
                        <textarea name="note" rows="3" maxlength="1000" placeholder="Do NOT include patient real name, phone, or email..."></textarea>
                    </div>
                    <div style="display:flex;justify-content:flex-end;gap:8px;">
                        <button type="button" class="cc-btn cc-btn-light" data-modal-close>Cancel</button>
                        <button type="submit" class="cc-btn cc-btn-warning"><i class="bi bi-flag-fill"></i> Save Private Flag</button>
                    </div>
                </form>
            </div>
        </div>
<?php require __DIR__ . '/../includes/layouts/psych_footer.php'; ?>
