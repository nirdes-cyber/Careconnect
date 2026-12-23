<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('user');
$uid = (int)$user['id'];
$pdo = db();

$stmt = $pdo->prepare(
    "SELECT a.id, a.booking_code, a.appointment_date, a.appointment_time, a.session_type, a.is_anonymous, a.status,
            u.first_name AS psych_first, u.last_name AS psych_last, u.specialization,
            (SELECT COUNT(*) FROM session_messages sm WHERE sm.appointment_id = a.id AND sm.sender_role = 'psychologist' AND sm.is_read = 0) AS unread_count,
            (SELECT sm2.message FROM session_messages sm2 WHERE sm2.appointment_id = a.id ORDER BY sm2.id DESC LIMIT 1) AS last_msg,
            (SELECT sm3.created_at FROM session_messages sm3 WHERE sm3.appointment_id = a.id ORDER BY sm3.id DESC LIMIT 1) AS last_msg_at,
            (SELECT sm4.sender_role FROM session_messages sm4 WHERE sm4.appointment_id = a.id ORDER BY sm4.id DESC LIMIT 1) AS last_sender
     FROM appointments a
     JOIN users u ON u.id = a.psychologist_id
     WHERE a.user_id = ? AND a.status IN ('confirmed', 'completed')
     ORDER BY COALESCE(last_msg_at, a.updated_at) DESC, a.id DESC"
);
$stmt->execute([$uid]);
$threads = $stmt->fetchAll();

$totalUnread = 0;
foreach ($threads as $t) {
    $totalUnread += (int)$t['unread_count'];
}

$pageTitle = 'Messages';
$activeNav = 'messages';
require __DIR__ . '/../../includes/layouts/user_header.php';
?>
        <section class="cc-welcome-strip user">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-chat-dots-fill"></i> Private Messaging Inbox</span>
                <h1>Messages</h1>
                <p>Continue chatting safely with your psychologists even after a session ends. Links, emails, and phone numbers are automatically blocked and deleted.</p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric">
                    <strong><?= count($threads) ?></strong>
                    <span>Conversations</span>
                </div>
                <div class="cc-welcome-metric">
                    <strong><?= $totalUnread ?></strong>
                    <span>Unread</span>
                </div>
            </div>
        </section>

        <div class="cc-alert cc-alert-info" style="margin-bottom:18px;">
            <i class="bi bi-shield-lock-fill"></i>
            <span><strong>Safety Rule Active:</strong> Sharing links/URLs, email addresses, or phone numbers is disabled in all chats. Any message containing them is automatically deleted.</span>
        </div>

        <div class="cc-card">
            <div class="cc-card-header">
                <h3><i class="bi bi-inbox-fill"></i> Your Conversations</h3>
                <a href="<?= e(url('dashboard/userdash/appointments.php')) ?>" class="cc-link-more">Book New Session <i class="bi bi-arrow-right"></i></a>
            </div>
            <?php if (!$threads): ?>
                <div class="cc-empty-state" style="padding:36px;">
                    <i class="bi bi-chat-heart"></i>
                    <h3>No active message threads yet</h3>
                    <p>Book a counseling session — once confirmed by your psychologist, it stays open here permanently for follow-up messaging.</p>
                    <a href="<?= e(url('dashboard/userdash/appointments.php')) ?>" class="cc-btn cc-btn-primary cc-btn-sm" style="margin-top:12px;">Go to Appointments</a>
                </div>
            <?php else: foreach ($threads as $t): ?>
                <a href="<?= e(url('dashboard/userdash/session-chat.php?id=' . (int)$t['id'])) ?>" class="cc-inbox-row">
                    <div class="cc-inbox-avatar"><?= e(strtoupper(mb_substr($t['psych_first'], 0, 1) . mb_substr($t['psych_last'], 0, 1))) ?></div>
                    <div class="cc-inbox-body">
                        <div class="cc-inbox-top">
                            <strong><?= e($t['psych_first'] . ' ' . $t['psych_last']) ?></strong>
                            <span class="cc-code-pill"><?= e($t['booking_code']) ?></span>
                            <span class="cc-badge cc-badge-<?= e($t['status']) ?>"><?= $t['status'] === 'completed' ? 'Session Ended (Chat Open)' : 'Active' ?></span>
                            <?php if ($t['is_anonymous']): ?><span class="cc-badge cc-badge-anon"><i class="bi bi-eye-off"></i> Anonymous</span><?php endif; ?>
                            <span class="cc-inbox-time"><?= e($t['last_msg_at'] ? time_ago($t['last_msg_at']) : format_date($t['appointment_date'])) ?></span>
                        </div>
                        <div class="cc-inbox-preview">
                            <?php if ($t['last_msg']): ?>
                                <strong><?= $t['last_sender'] === 'user' ? 'You: ' : '' ?></strong><?= e(mb_strimwidth($t['last_msg'], 0, 120, '...')) ?>
                            <?php else: ?>
                                <em>No messages yet — tap to start your private conversation.</em>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="cc-inbox-right">
                        <?php if ((int)$t['unread_count'] > 0): ?>
                            <span class="cc-sb-badge"><?= (int)$t['unread_count'] ?></span>
                        <?php endif; ?>
                        <span class="cc-btn cc-btn-primary cc-btn-sm">Open <i class="bi bi-arrow-right"></i></span>
                    </div>
                </a>
            <?php endforeach; endif; ?>
        </div>
<?php require __DIR__ . '/../../includes/layouts/user_footer.php'; ?>
