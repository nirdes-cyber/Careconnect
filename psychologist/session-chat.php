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
$canSend = ($appt['status'] === 'confirmed');

if (is_post()) {
    require_csrf();
    if (!$canSend) {
        flash('error', 'This session is completed and chat is now read-only.');
        redirect('psychologist/session-chat.php?id=' . $apptId);
    }
    $text = trim($_POST['message'] ?? '');
    if ($text === '' || mb_strlen($text) > 2000) {
        flash('error', 'Message must be between 1 and 2000 characters.');
    } else {
        $pdo->prepare("INSERT INTO session_messages (appointment_id, sender_role, sender_id, message) VALUES (?, 'psychologist', ?, ?)")
            ->execute([$apptId, $pid, $text]);
        create_notification(
            (int)$appt['user_id'],
            'appointment',
            'New Message from Psychologist',
            'Your psychologist sent a private message in session [' . $appt['booking_code'] . '].',
            'dashboard/userdash/session-chat.php?id=' . $apptId
        );
        redirect('psychologist/session-chat.php?id=' . $apptId);
    }
}

// Mark incoming messages read
$pdo->prepare("UPDATE session_messages SET is_read = 1 WHERE appointment_id = ? AND sender_role = 'user' AND is_read = 0")
    ->execute([$apptId]);

// STRICT ANONYMITY: never expose sender_id to template
$mStmt = $pdo->prepare('SELECT id, sender_role, message, is_read, created_at FROM session_messages WHERE appointment_id = ? ORDER BY id ASC');
$mStmt->execute([$apptId]);
$messages = $mStmt->fetchAll();
$lastMsgId = $messages ? (int)end($messages)['id'] : 0;

$pageTitle = 'Session Chat';
$activeNav = 'appointments';
require __DIR__ . '/../includes/layouts/psych_header.php';
?>
        <a href="<?= e(url('psychologist/psychologist-appointments.php')) ?>" class="back-link"><i class="bi bi-arrow-left"></i> Back to Appointments</a>

        <div class="cc-chat-shell">
            <div class="cc-chat-topbar">
                <div>
                    <strong style="font-size:1rem;"><?= e($clientLabel) ?></strong>
                    <div style="font-size:0.8rem;color:var(--cc-muted);margin-top:2px;">
                        <span class="cc-code-pill"><?= e($appt['booking_code']) ?></span>
                        <?= e($appt['session_type']) ?> &bull; <?= e(format_date($appt['appointment_date'])) ?> <?= e($appt['appointment_time']) ?>
                    </div>
                </div>
                <div style="display:flex;gap:8px;align-items:center;">
                    <?php if ($appt['is_anonymous']): ?>
                        <span class="cc-badge cc-badge-anon"><i class="bi bi-incognito"></i> Identity Protected</span>
                    <?php endif; ?>
                    <?php if ($canSend): ?>
                        <span class="cc-badge cc-badge-verified" title="Auto-syncing every 4 seconds"><i class="bi bi-broadcast"></i> Live</span>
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
                    <div class="cc-msg <?= $mine ? 'cc-msg-mine' : 'cc-msg-peer' ?>">
                        <div style="white-space:pre-line;"><?= e($m['message']) ?></div>
                        <div class="cc-msg-meta">
                            <span><?= $mine ? 'You' : e($clientLabel) ?></span>
                            <span><?= e(time_ago($m['created_at'])) ?><?= $mine && $m['is_read'] ? ' &bull; Read' : '' ?></span>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>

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
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            var stream = document.getElementById('chatStream');
            if (!stream) return;
            stream.scrollTop = stream.scrollHeight;
            <?php if ($canSend): ?>
            var lastId = <?= (int)$lastMsgId ?>;
            var pollUrl = <?= json_encode(url('psychologist/session-chat-poll.php?id=' . $apptId)) ?>;
            var peerLabel = <?= json_encode($clientLabel) ?>;
            function poll() {
                if (document.hidden) return;
                fetch(pollUrl + '&after=' + lastId, { credentials: 'same-origin' })
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (data) {
                        if (!data || !data.ok || !Array.isArray(data.messages) || data.messages.length === 0) return;
                        var empty = stream.querySelector('.cc-empty-state');
                        if (empty) empty.remove();
                        data.messages.forEach(function (m) {
                            if (m.id <= lastId) return;
                            lastId = m.id;
                            var mine = m.sender_role === 'psychologist';
                            var bubble = document.createElement('div');
                            bubble.className = 'cc-msg ' + (mine ? 'cc-msg-mine' : 'cc-msg-peer');
                            var body = document.createElement('div');
                            body.style.whiteSpace = 'pre-line';
                            body.textContent = m.message;
                            var meta = document.createElement('div');
                            meta.className = 'cc-msg-meta';
                            var who = document.createElement('span');
                            who.textContent = mine ? 'You' : peerLabel;
                            var when = document.createElement('span');
                            when.textContent = m.time_label;
                            meta.appendChild(who);
                            meta.appendChild(when);
                            bubble.appendChild(body);
                            bubble.appendChild(meta);
                            stream.appendChild(bubble);
                        });
                        stream.scrollTop = stream.scrollHeight;
                    })
                    .catch(function () {});
            }
            setInterval(poll, 4000);
            <?php endif; ?>
        });
        </script>
<?php require __DIR__ . '/../includes/layouts/psych_footer.php'; ?>
