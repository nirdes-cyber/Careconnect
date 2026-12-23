<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$admin = require_role('super_admin');
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');
    $targetUid = (int)($_POST['user_id'] ?? 0);

    $chk = $pdo->prepare("SELECT id, first_name, last_name FROM users WHERE id = ? AND role = 'user' LIMIT 1");
    $chk->execute([$targetUid]);
    $target = $chk->fetch();

    if (!$target) {
        flash('error', 'Member not found.');
    } elseif ($action === 'send_care') {
        $helpline = get_setting('helpline_number', '1166');
        create_notification(
            $targetUid,
            'system',
            'You Are Not Alone — We Are Here For You',
            "We noticed things have felt heavy lately. Free & confidential 24/7 crisis support is always available at Helpline {$helpline} (Nepal), or book an anonymous session with a verified psychologist anytime.",
            'dashboard/userdash/appointments.php'
        );
        log_audit((int)$admin['id'], 'watchlist_care_sent', 'user', $targetUid, 'Sent supportive helpline check-in');
        flash('success', "Supportive care message & Helpline {$helpline} sent gently to {$target['first_name']} {$target['last_name']}.");
    } elseif ($action === 'mark_reviewed') {
        log_audit((int)$admin['id'], 'watchlist_reviewed', 'user', $targetUid, 'Reviewed wellness watchlist entry');
        flash('success', "Marked {$target['first_name']} {$target['last_name']} as reviewed.");
    }
    redirect('admin/admin-watchlist.php');
}

$watchlist = cc_get_wellness_watchlist(14);
$cntCritical = count(array_filter($watchlist, fn($w) => $w['level'] === 'Critical'));
$cntHigh     = count(array_filter($watchlist, fn($w) => $w['level'] === 'High Priority'));
$cntWatch    = count(array_filter($watchlist, fn($w) => $w['level'] === 'Watch'));

$user = $admin;
$pageTitle = 'Wellness Watchlist';
$activeNav = 'watchlist';
require __DIR__ . '/../includes/layouts/admin_header.php';
?>
        <section class="cc-welcome-strip admin">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-heart-pulse-fill"></i> Supportive Safety Monitoring</span>
                <h1>Wellness Watchlist</h1>
                <p>Early-care overview of members posting repeated distressed content or sustained low moods (last 14 days). Strictly private to Super Admin for supportive outreach — never punitive.</p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric">
                    <strong><?= count($watchlist) ?></strong>
                    <span>Needs Monitoring</span>
                </div>
            </div>
        </section>

        <div class="cc-alert cc-alert-info" style="margin-bottom:18px;">
            <i class="bi bi-info-circle-fill"></i>
            <span><strong>Supportive Disclaimer:</strong> Flags use rule-based keyword &amp; mood patterns to suggest gentle check-ins (Nepal 24/7 Helpline: <strong>1166</strong>). This is <strong>not</strong> a clinical diagnosis.</span>
        </div>

        <section class="cc-kpi-grid">
            <div class="cc-kpi-card">
                <div class="cc-kpi-icon soft-rose"><i class="bi bi-exclamation-octagon-fill"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Critical Signals</span>
                    <span class="cc-kpi-value"><?= $cntCritical ?></span>
                    <span class="cc-kpi-sub <?= $cntCritical > 0 ? 'warn' : 'good' ?>"><?= $cntCritical > 0 ? 'Immediate care check' : 'None detected' ?></span>
                </div>
            </div>
            <div class="cc-kpi-card">
                <div class="cc-kpi-icon soft-amber"><i class="bi bi-exclamation-triangle-fill"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">High Priority</span>
                    <span class="cc-kpi-value"><?= $cntHigh ?></span>
                    <span class="cc-kpi-sub">Repeated distress</span>
                </div>
            </div>
            <div class="cc-kpi-card">
                <div class="cc-kpi-icon soft-indigo"><i class="bi bi-eye-fill"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Watch List</span>
                    <span class="cc-kpi-value"><?= $cntWatch ?></span>
                    <span class="cc-kpi-sub">Keep gentle eye</span>
                </div>
            </div>
            <div class="cc-kpi-card">
                <div class="cc-kpi-icon soft-teal"><i class="bi bi-shield-check"></i></div>
                <div class="cc-kpi-body">
                    <span class="cc-kpi-label">Total Monitored</span>
                    <span class="cc-kpi-value"><?= count($watchlist) ?></span>
                    <span class="cc-kpi-sub good">Last 14 days</span>
                </div>
            </div>
        </section>

        <div class="cc-card">
            <div class="cc-card-header">
                <h3><i class="bi bi-people-fill"></i> Suggested Members for Gentle Monitoring</h3>
            </div>
            <?php if (!$watchlist): ?>
                <div class="cc-empty-state" style="padding:36px;">
                    <i class="bi bi-patch-check"></i>
                    <h3>All clear right now</h3>
                    <p>No members are showing repeated sad/crisis post patterns or sustained low-mood streaks over the past 14 days.</p>
                </div>
            <?php else: foreach ($watchlist as $w):
                $badgeCls = $w['level'] === 'Critical' ? 'flagged' : ($w['level'] === 'High Priority' ? 'pending' : 'new');
                $avatarSrc = avatar_url(['id' => $w['user_id'], 'first_name' => $w['name'], 'last_name' => '', 'avatar_path' => $w['avatar_path']], 80);
            ?>
                <div class="cc-list-item" style="margin-bottom:14px;">
                    <div class="cc-list-top" style="align-items:center;gap:12px;">
                        <div style="display:flex;align-items:center;gap:12px;min-width:0;">
                            <img src="<?= e($avatarSrc) ?>" alt="<?= e($w['name']) ?>" style="width:44px;height:44px;border-radius:50%;object-fit:cover;border:1px solid var(--cc-border);flex-shrink:0;">
                            <div style="min-width:0;">
                                <span class="cc-list-title"><?= e($w['name']) ?></span>
                                <span class="cc-badge cc-badge-<?= e($badgeCls) ?>" style="margin-left:6px;"><?= e($w['level']) ?></span>
                                <span class="cc-code-pill" style="margin-left:4px;">Care Score: <?= (int)$w['care_score'] ?>/100</span>
                                <div class="cc-list-meta" style="margin-top:4px;">
                                    <span><?= e($w['email']) ?></span>
                                    <span>&bull; Wellness: <strong><?= (int)$w['wellness_score'] ?>/100</strong></span>
                                    <span>&bull; <?= (int)$w['recent_posts'] ?> post(s) in 14d</span>
                                    <?php if ($w['last_post_at']): ?><span>&bull; Last post: <?= e(time_ago($w['last_post_at'])) ?></span><?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div style="display:flex;gap:7px;flex-wrap:wrap;align-items:center;">
                            <form method="POST" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="send_care">
                                <input type="hidden" name="user_id" value="<?= (int)$w['user_id'] ?>">
                                <button type="submit" class="cc-btn cc-btn-primary cc-btn-sm"><i class="bi bi-heart-fill"></i> Send Care &amp; 1166</button>
                            </form>
                            <a href="<?= e(url('public/patient-history.php?user_id=' . (int)$w['user_id'])) ?>" class="cc-btn cc-btn-light cc-btn-sm"><i class="bi bi-clock-history"></i> History</a>
                            <a href="<?= e(url('admin/admin-view-user.php?id=' . (int)$w['user_id'])) ?>" class="cc-btn cc-btn-light cc-btn-sm"><i class="bi bi-person"></i> Profile</a>
                            <form method="POST" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="mark_reviewed">
                                <input type="hidden" name="user_id" value="<?= (int)$w['user_id'] ?>">
                                <button type="submit" class="cc-btn cc-btn-success cc-btn-sm"><i class="bi bi-check2"></i> Reviewed</button>
                            </form>
                        </div>
                    </div>
                    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:10px;">
                        <?php foreach ($w['reasons'] as $reason): ?>
                            <span class="cc-badge cc-badge-anon"><i class="bi bi-dot"></i> <?= e($reason) ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
<?php require __DIR__ . '/../includes/layouts/admin_footer.php'; ?>
