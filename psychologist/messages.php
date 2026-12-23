<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('psychologist');
$pid = (int)$user['id'];
$pdo = db();

$threads = [];
$totalUnread = 0;

if ($user['verification_status'] === 'verified') {
    // STRICT ANONYMITY PROJECTION: never expose user email/phone/id_number, and hide name when is_anonymous = 1
    $stmt = $pdo->prepare(
        "SELECT a.id, a.booking_code, a.appointment_date, a.appointment_time, a.session_type, a.is_anonymous, a.status,
                CASE WHEN a.is_anonymous = 1 THEN NULL ELSE u.first_name END AS client_first,
                CASE WHEN a.is_anonymous = 1 THEN NULL ELSE u.last_name END AS client_last,
                (SELECT COUNT(*) FROM session_messages sm WHERE sm.appointment_id = a.id AND sm.sender_role = 'user' AND sm.is_read = 0) AS unread_count,
                (SELECT sm2.message FROM session_messages sm2 WHERE sm2.appointment_id = a.id ORDER BY sm2.id DESC LIMIT 1) AS last_msg,
                (SELECT sm3.created_at FROM session_messages sm3 WHERE sm3.appointment_id = a.id ORDER BY sm3.id DESC LIMIT 1) AS last_msg_at,
                (SELECT sm4.sender_role FROM session_messages sm4 WHERE sm4.appointment_id = a.id ORDER BY sm4.id DESC LIMIT 1) AS last_sender
         FROM appointments a
         LEFT JOIN users u ON u.id = a.user_id AND a.is_anonymous = 0
         WHERE a.psychologist_id = ? AND a.status IN ('confirmed', 'completed')
         ORDER BY COALESCE(last_msg_at, a.updated_at) DESC, a.id DESC"
    );
    $stmt->execute([$pid]);
    $threads = $stmt->fetchAll();
    foreach ($threads as $t) {
        $totalUnread += (int)$t['unread_count'];
    }
}

$pageTitle = 'Messages';
$activeNav = 'messages';
require __DIR__ . '/../includes/layouts/psych_header.php';
?>
        <section class="cc-welcome-strip psych">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-chat-dots-fill"></i> Clinical Messaging Inbox</span>
                <h1>Patient Messages</h1>
                <p>Follow up safely with clients even after sessions are marked completed. Links, emails, and phone numbers are automatically blocked and deleted.</p>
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
            <span><strong>Safety Rule Active:</strong> Links/URLs, emails, and phone numbers are automatically blocked and deleted to protect client privacy and prevent off-platform leakage.</span>
        </div>

        <div class="cc-card">
            <div class="cc-card-header">
                <h3><i class="bi bi-inbox-fill"></i> Counseling Threads</h3>
                <a href="<?= e(url('psychologist/reports.php')) ?>" class="cc-link-more">Auto Reports <i class="bi bi-arrow-right"></i></a>
            </div>
            <?php if ($user['verification_status'] !== 'verified'): ?>
                <div class="cc-empty-state" style="padding:36px;">
                    <i class="bi bi-shield-lock"></i>
                    <h3>Verification Required</h3>
                    <p>Private patient messaging unlocks once Admin verifies your psychologist license.</p>
                </div>
            <?php elseif (!$threads): ?>
                <div class="cc-empty-state" style="padding:36px;">
                    <i class="bi bi-chat-left-heart"></i>
                    <h3>No conversations yet</h3>
                    <p>Confirm an appointment to start real-time counseling messaging here.</p>
                    <a href="<?= e(url('psychologist/psychologist-appointments.php')) ?>" class="cc-btn cc-btn-primary cc-btn-sm" style="margin-top:12px;">Open Appointments</a>
                </div>
            <?php else: foreach ($threads as $t):
                $label = $t['is_anonymous'] ? 'Anonymous Client' : trim(($t['client_first'] ?? '') . ' ' . ($t['client_last'] ?? ''));
                $init = $t['is_anonymous'] ? 'AN' : strtoupper(mb_substr($t['client_first'] ?? 'C', 0, 1) . mb_substr($t['client_last'] ?? '', 0, 1));
            ?>
                <div class="cc-inbox-row" style="cursor:default;">
                    <div class="cc-inbox-avatar teal"><?= e($init) ?></div>
                    <div class="cc-inbox-body">
                        <div class="cc-inbox-top">
                            <strong><?= e($label) ?></strong>
                            <span class="cc-code-pill"><?= e($t['booking_code']) ?></span>
                            <span class="cc-badge cc-badge-<?= e($t['status']) ?>"><?= $t['status'] === 'completed' ? 'Session Ended (Chat Open)' : 'Active' ?></span>
                            <span class="cc-inbox-time"><?= e($t['last_msg_at'] ? time_ago($t['last_msg_at']) : format_date($t['appointment_date'])) ?></span>
                        </div>
                        <div class="cc-inbox-preview">
                            <?php if ($t['last_msg']): ?>
                                <strong><?= $t['last_sender'] === 'psychologist' ? 'You: ' : '' ?></strong><?= e(mb_strimwidth($t['last_msg'], 0, 120, '...')) ?>
                            <?php else: ?>
                                <em>No messages yet — open chat to begin follow-up.</em>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="cc-inbox-right">
                        <?php if ((int)$t['unread_count'] > 0): ?>
                            <span class="cc-sb-badge"><?= (int)$t['unread_count'] ?></span>
                        <?php endif; ?>
                        <a href="<?= e(url('public/patient-history.php?appt_id=' . (int)$t['id'])) ?>" class="cc-btn cc-btn-light cc-btn-sm" title="View prior doctor consultations"><i class="bi bi-clock-history"></i> History</a>
                        <a href="<?= e(url('psychologist/reports.php?appt_id=' . (int)$t['id'] . '&auto=1')) ?>" class="cc-btn cc-btn-light cc-btn-sm" title="Auto-generate clinical report"><i class="bi bi-file-earmark-medical"></i> Report</a>
                        <a href="<?= e(url('psychologist/session-chat.php?id=' . (int)$t['id'])) ?>" class="cc-btn cc-btn-primary cc-btn-sm">Chat <i class="bi bi-arrow-right"></i></a>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
<?php require __DIR__ . '/../includes/layouts/psych_footer.php'; ?>
