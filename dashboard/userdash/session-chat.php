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

$canSend = ($appt['status'] === 'confirmed');

if (is_post()) {
    require_csrf();
    if (!$canSend) {
        flash('error', 'This session is completed and chat is now read-only.');
        redirect('dashboard/userdash/session-chat.php?id=' . $apptId);
    }
    $text = trim($_POST['message'] ?? '');
    if ($text === '' || mb_strlen($text) > 2000) {
        flash('error', 'Message must be between 1 and 2000 characters.');
    } else {
        $pdo->prepare("INSERT INTO session_messages (appointment_id, sender_role, sender_id, message) VALUES (?, 'user', ?, ?)")
            ->execute([$apptId, $uid, $text]);
        create_notification(
            (int)$appt['psychologist_id'],
            'appointment',
            'New Session Message',
            'New private message received for session [' . $appt['booking_code'] . '].',
            'psychologist/session-chat.php?id=' . $apptId
        );
        redirect('dashboard/userdash/session-chat.php?id=' . $apptId);
    }
}

// Mark incoming messages read
$pdo->prepare("UPDATE session_messages SET is_read = 1 WHERE appointment_id = ? AND sender_role = 'psychologist' AND is_read = 0")
    ->execute([$apptId]);

$mStmt = $pdo->prepare('SELECT id, sender_role, message, is_read, created_at FROM session_messages WHERE appointment_id = ? ORDER BY id ASC');
$mStmt->execute([$apptId]);
$messages = $mStmt->fetchAll();
$lastMsgId = $messages ? (int)end($messages)['id'] : 0;

$pageTitle = 'Session Chat';
$activeNav = 'appointments';
require __DIR__ . '/../../includes/layouts/user_header.php';
?>
        <a href="<?= e(url('dashboard/userdash/appointments.php')) ?>" class="back-link"><i class="bi bi-arrow-left"></i> Back to Appointments</a>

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
                <div style="display:flex;gap:8px;align-items:center;">
                    <?php if ($appt['is_anonymous']): ?>
                        <span class="cc-badge cc-badge-anon"><i class="bi bi-incognito"></i> Identity Hidden</span>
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
                        <i class="bi bi-chat-heart"></i>
                        <h3>Private session ready</h3>
                        <p>Start your confidential counseling conversation safely inside CareConnect. Your personal identity stays hidden.</p>
                    </div>
                <?php else: foreach ($messages as $m): $mine = ($m['sender_role'] === 'user'); ?>
                    <div class="cc-msg <?= $mine ? 'cc-msg-mine' : 'cc-msg-peer' ?>">
                        <div style="white-space:pre-line;"><?= e($m['message']) ?></div>
                        <div class="cc-msg-meta">
                            <span><?= $mine ? 'You' : e($appt['psych_first']) ?></span>
                            <span><?= e(time_ago($m['created_at'])) ?><?= $mine && $m['is_read'] ? ' &bull; Read' : '' ?></span>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>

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
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            var stream = document.getElementById('chatStream');
            if (!stream) return;
            stream.scrollTop = stream.scrollHeight;
            <?php if ($canSend): ?>
            var lastId = <?= (int)$lastMsgId ?>;
            var pollUrl = <?= json_encode(url('dashboard/userdash/session-chat-poll.php?id=' . $apptId)) ?>;
            var peerLabel = <?= json_encode($appt['psych_first']) ?>;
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
                            var mine = m.sender_role === 'user';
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
<?php require __DIR__ . '/../../includes/layouts/user_footer.php'; ?>
