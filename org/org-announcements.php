<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('org_admin');
$pdo = db();

$orgId = (int)($user['organization_id'] ?? 0);
$orgStmt = $pdo->prepare('SELECT * FROM organizations WHERE id = ? LIMIT 1');
$orgStmt->execute([$orgId]);
$org = $orgStmt->fetch();

if (!$org || $org['status'] !== 'active') {
    flash('error', 'Your organization is inactive or suspended.');
    logout_user();
    redirect('public/login.php');
}

$categories = ['Notice', 'Wellness Camp', 'Workshop', 'Schedule Update', 'Helpline'];

if (is_post()) {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 160);
        $cat = (string)($_POST['category'] ?? 'Notice');
        if (!in_array($cat, $categories, true)) {
            $cat = 'Notice';
        }
        $body = mb_substr(trim((string)($_POST['body'] ?? '')), 0, 2000);
        $eventDate = trim((string)($_POST['event_date'] ?? ''));
        if ($eventDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $eventDate)) {
            $eventDate = '';
        }

        if ($title === '' || mb_strlen($body) < 10) {
            flash('error', 'Title and announcement body (at least 10 characters) are required.');
        } else {
            $pdo->prepare(
                "INSERT INTO org_announcements (organization_id, title, category, body, event_date, status, created_by)
                 VALUES (?, ?, ?, ?, ?, 'published', ?)"
            )->execute([$orgId, $title, $cat, $body, $eventDate !== '' ? $eventDate : null, (int)$user['id']]);
            $annId = (int)$pdo->lastInsertId();
            log_audit((int)$user['id'], 'org_publish_announcement', 'org_announcement', $annId, "Published: {$title}");
            flash('success', "Announcement \"{$title}\" published on your public center page!");
        }
        redirect('org/org-announcements.php');
    }

    if (in_array($action, ['archive', 'publish'], true)) {
        $annId = (int)($_POST['announcement_id'] ?? 0);
        $newStatus = $action === 'archive' ? 'archived' : 'published';
        $pdo->prepare('UPDATE org_announcements SET status = ? WHERE id = ? AND organization_id = ?')
            ->execute([$newStatus, $annId, $orgId]);
        log_audit((int)$user['id'], 'org_' . $action . '_announcement', 'org_announcement', $annId, "Set announcement #{$annId} to {$newStatus}");
        flash('success', 'Announcement updated.');
        redirect('org/org-announcements.php');
    }
}

$stmt = $pdo->prepare('SELECT * FROM org_announcements WHERE organization_id = ? ORDER BY created_at DESC');
$stmt->execute([$orgId]);
$announcements = $stmt->fetchAll();

$pageTitle = 'Announcements & Camps';
$activeNav = 'announcements';
require __DIR__ . '/../includes/layouts/org_header.php';
?>
        <section class="cc-welcome-strip psych">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-megaphone-fill"></i> <?= e($org['name']) ?></span>
                <h1>Wellness Camps &amp; Announcements</h1>
                <p>Share free mental health camps, workshops, schedule notices, or helpline updates directly on your public CareConnect organization page.</p>
            </div>
            <div class="cc-welcome-right">
                <a href="<?= e(url('public/organization.php?code=' . rawurlencode($org['org_code']))) ?>" target="_blank" rel="noopener" class="cc-btn cc-btn-primary"><i class="bi bi-box-arrow-up-right"></i> Preview Live</a>
            </div>
        </section>

        <div class="cc-card" style="margin-bottom:20px;">
            <div class="cc-card-header"><h3><i class="bi bi-plus-circle"></i> Publish New Update</h3></div>
            <form method="POST" style="display:grid;gap:12px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">
                <div class="cc-form-row">
                    <div class="cc-form-group" style="margin:0;"><label>Title *</label><input type="text" name="title" required maxlength="160" placeholder="e.g. Free Student Stress Workshop"></div>
                    <div class="cc-form-group" style="margin:0;">
                        <label>Category</label>
                        <select name="category">
                            <?php foreach ($categories as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="cc-form-group" style="margin:0;"><label>Details *</label><textarea name="body" rows="3" required maxlength="2000" placeholder="Describe location, timings, who can join, and confidentiality..."></textarea></div>
                <div class="cc-form-group" style="margin:0;max-width:260px;"><label>Event Date (optional)</label><input type="date" name="event_date"></div>
                <div><button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-megaphone"></i> Publish Now</button></div>
            </form>
        </div>

        <div class="cc-card">
            <div class="cc-card-header"><h3><i class="bi bi-card-list"></i> All Announcements (<?= count($announcements) ?>)</h3></div>
            <?php if (!$announcements): ?>
                <p style="color:var(--cc-muted);margin:0;">No announcements published yet.</p>
            <?php else: foreach ($announcements as $an): ?>
                <div class="cc-list-item">
                    <div class="cc-list-top">
                        <div>
                            <strong><?= e($an['title']) ?></strong>
                            <span class="cc-code-pill" style="margin-left:6px;"><?= e($an['category']) ?></span>
                            <span class="cc-badge cc-badge-<?= $an['status'] === 'published' ? 'verified' : 'suspended' ?>" style="margin-left:4px;"><?= e(ucfirst($an['status'])) ?></span>
                        </div>
                        <form method="POST" style="display:inline;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="announcement_id" value="<?= (int)$an['id'] ?>">
                            <?php if ($an['status'] === 'published'): ?>
                                <input type="hidden" name="action" value="archive">
                                <button type="submit" class="cc-btn cc-btn-light cc-btn-sm">Archive</button>
                            <?php else: ?>
                                <input type="hidden" name="action" value="publish">
                                <button type="submit" class="cc-btn cc-btn-success cc-btn-sm">Publish</button>
                            <?php endif; ?>
                        </form>
                    </div>
                    <p style="margin:6px 0 4px;font-size:0.88rem;line-height:1.5;"><?= nl2br(e($an['body'])) ?></p>
                    <div class="cc-list-meta">
                        <?php if (!empty($an['event_date'])): ?><span><i class="bi bi-calendar-event"></i> <?= e(format_date($an['event_date'])) ?> &bull;</span><?php endif; ?>
                        <span>Posted <?= e(time_ago($an['created_at'])) ?></span>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
<?php require __DIR__ . '/../includes/layouts/org_footer.php'; ?>
