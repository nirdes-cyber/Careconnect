<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('user');
$uid = (int)$user['id'];
$pdo = db();

$apptId = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    "SELECT a.*, u.first_name AS psych_first, u.last_name AS psych_last, u.specialization
     FROM appointments a
     JOIN users u ON u.id = a.psychologist_id
     WHERE a.id = ? AND a.user_id = ? LIMIT 1"
);
$stmt->execute([$apptId, $uid]);
$appt = $stmt->fetch();

if (!$appt) {
    flash('error', 'Session not found or access denied.');
    redirect('dashboard/userdash/appointments.php');
}

if (!in_array($appt['status'], ['confirmed', 'completed'], true)) {
    flash('warning', 'Private session chat unlocks once the psychologist confirms your appointment.');
    redirect('dashboard/userdash/appointments.php');
}

// Messaging remains open even after a session ends (completed) for ongoing follow-up
$canSend = in_array($appt['status'], ['confirmed', 'completed'], true);

if (is_post()) {
    require_csrf();
    $action = (string)($_POST['action'] ?? 'send');
    if ($action === 'delete_msg') {
        $msgId = (int)($_POST['message_id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM session_messages WHERE id = ? AND appointment_id = ? AND sender_role = 'user' AND sender_id = ?");
        $del->execute([$msgId, $apptId, $uid]);
        flash($del->rowCount() > 0 ? 'success' : 'error', $del->rowCount() > 0 ? 'Message deleted.' : 'Could not delete message.');
        redirect('dashboard/userdash/session-chat.php?id=' . $apptId);
    }

    if (!$canSend) {
        flash('error', 'Chat is unavailable until this appointment is confirmed.');
        redirect('dashboard/userdash/session-chat.php?id=' . $apptId);
    }
    $text = trim($_POST['message'] ?? '');
    if ($text === '' || mb_strlen($text) > 2000) {
        flash('error', 'Message must be between 1 and 2000 characters.');
        redirect('dashboard/userdash/session-chat.php?id=' . $apptId);
    }
    $guard = cc_check_message_privacy($text);
    if (!$guard['allowed']) {
        cc_log_message_violation($apptId, 'user', $uid, $guard['types']);
        flash('error', $guard['reason']);
        redirect('dashboard/userdash/session-chat.php?id=' . $apptId);
    }
    $pdo->prepare("INSERT INTO session_messages (appointment_id, sender_role, sender_id, message) VALUES (?, 'user', ?, ?)")
        ->execute([$apptId, $uid, $text]);
    // Chat alerts appear directly inside the Messages sidebar badge (not Notifications bell)
    redirect('dashboard/userdash/session-chat.php?id=' . $apptId);
}

// Mark incoming messages read
$pdo->prepare("UPDATE session_messages SET is_read = 1 WHERE appointment_id = ? AND sender_role = 'psychologist' AND is_read = 0")
    ->execute([$apptId]);

$mStmt = $pdo->prepare('SELECT id, sender_role, message, is_read, created_at FROM session_messages WHERE appointment_id = ? ORDER BY id ASC');
$mStmt->execute([$apptId]);
$messages = $mStmt->fetchAll();
$lastMsgId = $messages ? (int)end($messages)['id'] : 0;
$wsToken = ($canSend && WS_ENABLED)
    ? ws_issue_chat_token($uid, 'user', $apptId, (string)$appt['booking_code'], (bool)$appt['is_anonymous'])
    : null;

$pageTitle = 'Session Chat';
$activeNav = 'messages';
require __DIR__ . '/../../includes/layouts/user_header.php';
?>
        <a href="<?= e(url('dashboard/userdash/messages.php')) ?>" class="back-link"><i class="bi bi-arrow-left"></i> Back to Messages</a>

        <div class="cc-chat-shell">
            <div class="cc-chat-topbar">
                <div>
                    <strong style="font-size:1rem;"><?= e($appt['psych_first'] . ' ' . $appt['psych_last']) ?></strong>
                    <span class="cc-badge cc-badge-verified" style="margin-left:6px;"><i class="bi bi-patch-check-fill"></i> Verified</span>
                    <div style="font-size:0.8rem;color:var(--cc-muted);margin-top:2px;">
                        <span class="cc-code-pill"><?= e($appt['booking_code']) ?></span>
                        <?= e($appt['session_type']) ?> &bull; <?= e(format_date($appt['appointment_date'])) ?> <?= e($appt['appointment_time']) ?>
                    </div>
                </div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    <?php if ($appt['is_anonymous']): ?>
                        <span class="cc-badge cc-badge-anon"><i class="bi bi-incognito"></i> Identity Hidden</span>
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
                        <i class="bi bi-chat-heart"></i>
                        <h3>Private session ready</h3>
                        <p>Start your confidential counseling conversation safely inside CareConnect. Your personal identity stays hidden.</p>
                    </div>
                <?php else: foreach ($messages as $m): $mine = ($m['sender_role'] === 'user'); ?>
                    <div class="cc-msg <?= $mine ? 'cc-msg-mine' : 'cc-msg-peer' ?>" data-msg-id="<?= (int)$m['id'] ?>">
                        <div style="white-space:pre-wrap;"><?= e($m['message']) ?></div>
                        <div class="cc-msg-meta">
                            <span><?= $mine ? 'You' : e($appt['psych_first']) ?></span>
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
                <i class="bi bi-shield-check"></i> Links, emails, and contact numbers are automatically blocked &amp; deleted. Messaging stays open even after the session ends.
            </div>
            <div id="ccTypingIndicator" class="cc-typing-indicator" hidden></div>
            <div id="ccWsError" class="cc-alert cc-alert-error" style="margin:0 16px 8px;padding:8px 12px;font-size:0.82rem;" hidden></div>

            <?php if ($canSend): ?>
                <form method="POST" class="cc-chat-composer">
                    <?= csrf_field() ?>
                    <textarea name="message" rows="1" maxlength="2000" placeholder="Write a private message (no need to share your real name)..." required></textarea>
                    <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-send-fill"></i> Send</button>
                </form>
            <?php else: ?>
                <div class="cc-chat-composer" style="justify-content:center;color:var(--cc-muted);font-size:0.88rem;">
                    <i class="bi bi-lock"></i> This session is completed. Transcript is saved read-only.
                </div>
            <?php endif; ?>
        </div>
        <?php if ($canSend): ?>
        <div id="ccChatConfig" hidden
             data-can-send="1"
             data-ws-enabled="<?= ($wsToken !== null) ? '1' : '0' ?>"
             data-ws-url="<?= e(WS_PUBLIC_URL) ?>"
             data-ws-token="<?= e($wsToken ?? '') ?>"
             data-poll-url="<?= e(url('dashboard/userdash/session-chat-poll.php?id=' . $apptId)) ?>"
             data-role="user"
             data-peer-label="<?= e($appt['psych_first']) ?>"
             data-last-id="<?= (int)$lastMsgId ?>"></div>
        <script src="<?= e(asset('js/careconnect-ws-chat.js')) ?>?v=3.1"></script>
        <?php endif; ?>
<?php require __DIR__ . '/../../includes/layouts/user_footer.php'; ?>
