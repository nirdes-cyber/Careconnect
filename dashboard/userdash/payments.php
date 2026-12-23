<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$user = require_role('user');
$uid = (int)$user['id'];
$pdo = db();

$gateways = payment_gateways_status();
$stmtTx = $pdo->prepare(
    "SELECT pt.*, u.first_name AS doc_first, u.last_name AS doc_last, a.booking_code
     FROM payment_transactions pt
     LEFT JOIN users u ON u.id = pt.psychologist_id
     LEFT JOIN appointments a ON a.id = pt.appointment_id
     WHERE pt.user_id = ?
     ORDER BY pt.created_at DESC LIMIT 30"
);
$stmtTx->execute([$uid]);
$txs = $stmtTx->fetchAll();

$totalPaid = 0.0;
foreach ($txs as $t) {
    if ($t['status'] === 'paid') {
        $totalPaid += (float)$t['amount'];
    }
}

$pageTitle = 'Payments';
$activeNav = 'payments';
require __DIR__ . '/../../includes/layouts/user_header.php';
?>
        <section class="cc-welcome-strip user">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-wallet2"></i> Billing &amp; Future Gateway Hub</span>
                <h1>Payments</h1>
                <p>Ready for seamless <strong>eSewa</strong>, <strong>Khalti</strong>, and <strong>Stripe</strong> integration. Currently all counseling previews operate in free/demo mode until gateways are activated in <code>.env</code>.</p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric">
                    <strong><?= e(PAYMENT_CURRENCY) ?> <?= number_format($totalPaid, 0) ?></strong>
                    <span>Total Paid</span>
                </div>
            </div>
        </section>

        <div class="cc-kpi-grid" style="grid-template-columns:repeat(3,minmax(0,1fr));">
            <?php foreach ($gateways as $gw): ?>
                <div class="cc-kpi-card">
                    <div class="cc-kpi-icon <?= $gw['configured'] ? 'soft-teal' : 'soft-indigo' ?>"><i class="bi bi-credit-card-2-front"></i></div>
                    <div class="cc-kpi-body">
                        <span class="cc-kpi-label"><?= e($gw['badge']) ?></span>
                        <span class="cc-kpi-value" style="font-size:1.25rem;"><?= e($gw['name']) ?></span>
                        <span class="cc-kpi-sub <?= $gw['configured'] ? 'good' : 'warn' ?>"><?= $gw['configured'] ? 'Ready' : 'Coming Soon (.env setup)' ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="cc-card">
            <div class="cc-card-header">
                <h3><i class="bi bi-receipt"></i> Payment History</h3>
                <span class="cc-badge cc-badge-public">Default Fee: <?= e(PAYMENT_CURRENCY) ?> <?= number_format(DEFAULT_CONSULTATION_FEE, 0) ?></span>
            </div>
            <?php if (!$txs): ?>
                <div class="cc-empty-state" style="padding:32px;">
                    <i class="bi bi-wallet2"></i>
                    <h3>No payment transactions yet</h3>
                    <p>Once online payment gateways (eSewa / Khalti / Stripe) are enabled in <code>.env</code>, your session receipts will appear right here.</p>
                </div>
            <?php else: foreach ($txs as $t): ?>
                <div class="cc-list-item">
                    <div class="cc-list-top">
                        <div>
                            <span class="cc-code-pill"><?= e($t['tx_code']) ?></span>
                            <strong style="margin-left:8px;"><?= e($t['currency']) ?> <?= number_format((float)$t['amount'], 2) ?></strong>
                        </div>
                        <span class="cc-badge cc-badge-<?= $t['status'] === 'paid' ? 'verified' : ($t['status'] === 'failed' ? 'flagged' : 'pending') ?>"><?= e(ucfirst($t['status'])) ?></span>
                    </div>
                    <div class="cc-list-meta">
                        <span>Gateway: <?= e(strtoupper($t['gateway'])) ?></span>
                        <?php if ($t['booking_code']): ?><span>&bull; Session <?= e($t['booking_code']) ?></span><?php endif; ?>
                        <?php if ($t['doc_first']): ?><span>&bull; <?= e($t['doc_first'] . ' ' . $t['doc_last']) ?></span><?php endif; ?>
                        <span>&bull; <?= e(format_date($t['created_at'])) ?></span>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
<?php require __DIR__ . '/../../includes/layouts/user_footer.php'; ?>
