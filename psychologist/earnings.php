<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('psychologist');
$pid = (int)$user['id'];
$pdo = db();

$stmtTx = $pdo->prepare(
    "SELECT pt.id, pt.tx_code, pt.amount, pt.currency, pt.gateway, pt.status, pt.paid_at, pt.created_at,
            a.booking_code, a.is_anonymous
     FROM payment_transactions pt
     LEFT JOIN appointments a ON a.id = pt.appointment_id
     WHERE pt.psychologist_id = ?
     ORDER BY pt.created_at DESC LIMIT 30"
);
$stmtTx->execute([$pid]);
$txs = $stmtTx->fetchAll();

$earned = 0.0;
$pending = 0.0;
foreach ($txs as $t) {
    if ($t['status'] === 'paid') $earned += (float)$t['amount'];
    elseif ($t['status'] === 'pending') $pending += (float)$t['amount'];
}

$pageTitle = 'Earnings';
$activeNav = 'earnings';
require __DIR__ . '/../includes/layouts/psych_header.php';
?>
        <section class="cc-welcome-strip psych">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-cash-stack"></i> Payout &amp; Billing Ready</span>
                <h1>Earnings &amp; Payments</h1>
                <p>Track consultation payouts once <strong>eSewa</strong>, <strong>Khalti</strong>, or <strong>Stripe</strong> integration is activated in <code>.env</code>. Client identities stay protected.</p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric">
                    <strong><?= e(PAYMENT_CURRENCY) ?> <?= number_format($earned, 0) ?></strong>
                    <span>Total Paid</span>
                </div>
                <div class="cc-welcome-metric">
                    <strong><?= e(PAYMENT_CURRENCY) ?> <?= number_format($pending, 0) ?></strong>
                    <span>Pending</span>
                </div>
            </div>
        </section>

        <div class="cc-card">
            <div class="cc-card-header">
                <h3><i class="bi bi-receipt"></i> Payout Ledger</h3>
                <span class="cc-badge cc-badge-new"><?= PAYMENT_ENABLED ? 'Live Gateway Active' : 'Gateway Ready (Demo Mode)' ?></span>
            </div>
            <?php if (!$txs): ?>
                <div class="cc-empty-state" style="padding:32px;">
                    <i class="bi bi-cash-coin"></i>
                    <h3>No payment records yet</h3>
                    <p>When online consultation billing is turned on in <code>.env</code>, every completed payment will be logged anonymously here.</p>
                </div>
            <?php else: foreach ($txs as $t): ?>
                <div class="cc-list-item">
                    <div class="cc-list-top">
                        <div>
                            <span class="cc-code-pill"><?= e($t['tx_code']) ?></span>
                            <strong style="margin-left:8px;"><?= e($t['currency']) ?> <?= number_format((float)$t['amount'], 2) ?></strong>
                        </div>
                        <span class="cc-badge cc-badge-<?= $t['status'] === 'paid' ? 'verified' : 'pending' ?>"><?= e(ucfirst($t['status'])) ?></span>
                    </div>
                    <div class="cc-list-meta">
                        <span>Gateway: <?= e(strtoupper($t['gateway'])) ?></span>
                        <?php if ($t['booking_code']): ?><span>&bull; Session <?= e($t['booking_code']) ?></span><?php endif; ?>
                        <span>&bull; <?= e(format_date($t['created_at'])) ?></span>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
<?php require __DIR__ . '/../includes/layouts/psych_footer.php'; ?>
