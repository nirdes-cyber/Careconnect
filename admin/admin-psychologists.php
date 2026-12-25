<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $pid = (int)($_POST['psych_id'] ?? 0);

    $chk = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'psychologist'");
    $chk->execute([$pid]);
    $psych = $chk->fetch();
    if (!$psych) {
        flash('error', 'Psychologist not found.');
        redirect('admin/admin-psychologists.php');
    }

    if ($action === 'verify') {
        $wasAlreadyVerified = ($psych['verification_status'] === 'verified');
        $pdo->prepare("UPDATE users SET verification_status = 'verified', status = 'active', verified_at = ?, verified_by = ?, updated_at = ? WHERE id = ?")
            ->execute([sql_now(), (int)$admin['id'], sql_now(), $pid]);
        create_notification($pid, 'verification', 'Credentials Verified!', 'Your psychologist account is approved! You can now respond to anonymous posts and accept appointments.', 'psychologist/psychologist-posts.php');
        if (!$wasAlreadyVerified) {
            $docName = trim($psych['first_name'] . ' ' . $psych['last_name']);
            $specText = trim((string)($psych['specialization'] ?? '')) ?: 'Mental Health Support';
            notify_active_users(
                'system',
                'New Verified Doctor Available!',
                $docName . ' (' . $specText . ') has been verified by Admin and is now available for anonymous counseling sessions.',
                'dashboard/userdash/appointments.php'
            );
        }
        log_audit((int)$admin['id'], 'verify_psychologist', 'user', $pid, 'Verified ' . $psych['license_number']);
        cc_send_approval_email((string)$psych['email'], $psych['first_name'] . ' ' . $psych['last_name'], 'Psychologist');
        flash('success', $psych['first_name'] . ' ' . $psych['last_name'] . ' is now verified & active! ' . cc_mail_status_note());
    } elseif ($action === 'suspend') {
        $pdo->prepare("UPDATE users SET status = 'suspended', updated_at = ? WHERE id = ?")->execute([sql_now(), $pid]);
        log_audit((int)$admin['id'], 'suspend_psychologist', 'user', $pid, $psych['email']);
        flash('warning', 'Psychologist suspended.');
    } elseif ($action === 'activate') {
        $pdo->prepare("UPDATE users SET status = 'active', updated_at = ? WHERE id = ?")->execute([sql_now(), $pid]);
        log_audit((int)$admin['id'], 'activate_psychologist', 'user', $pid, $psych['email']);
        flash('success', 'Psychologist reactivated.');
    } elseif ($action === 'delete') {
        safe_unlink_upload($psych['avatar_path'] ?? null);
        safe_unlink_upload($psych['id_document_path'] ?? null);
        $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'psychologist'")->execute([$pid]);
        log_audit((int)$admin['id'], 'delete_psychologist', 'user', $pid, $psych['email'] . ' and associated files');
        flash('success', 'Psychologist removed.');
    }
    redirect('admin/admin-psychologists.php');
}

$search = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? 'all');
$verifFilter = trim($_GET['verification'] ?? 'all');

$whereSql = " WHERE u.role = 'psychologist'";
$params = [];
if ($search !== '') {
    $whereSql .= ' AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.specialization LIKE ? OR u.license_number LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if (in_array($statusFilter, ['active', 'pending', 'suspended', 'inactive'], true)) {
    $whereSql .= ' AND u.status = ?';
    $params[] = $statusFilter;
}
if (in_array($verifFilter, ['verified', 'pending', 'unverified', 'rejected'], true)) {
    $whereSql .= ' AND u.verification_status = ?';
    $params[] = $verifFilter;
}
$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM users u" . $whereSql);
$cntStmt->execute($params);
$pgMeta = paginate_meta((int)$cntStmt->fetchColumn(), 10);

$sql = "SELECT u.*, (SELECT COUNT(*) FROM replies r WHERE r.psychologist_id = u.id) AS reply_count
        FROM users u" . $whereSql . " ORDER BY CASE u.verification_status WHEN 'pending' THEN 0 ELSE 1 END, u.created_at DESC LIMIT " . (int)$pgMeta['per_page'] . ' OFFSET ' . (int)$pgMeta['offset'];
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$psychologists = $stmt->fetchAll();

$totalCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'psychologist'")->fetchColumn();
$activeCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'psychologist' AND status = 'active' AND verification_status = 'verified'")->fetchColumn();
$pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'psychologist' AND verification_status = 'pending'")->fetchColumn();

$user = $admin;
$pageTitle = 'Manage Psychologists';
$activeNav = 'psychologists';
$extraCss = ['css/admin/admin-psychologists.css'];
require __DIR__ . '/../includes/layouts/admin_header.php';
?>
        <div class="page-header">
            <div>
                <h1>Psychologists</h1>
                <p>Verify licenses and manage mental health professionals</p>
            </div>
            <div class="page-header-stats">
                <span class="stat-badge total"><i class="bi bi-person-badge"></i> <?= $totalCount ?> Total</span>
                <span class="stat-badge active"><i class="bi bi-check-circle"></i> <?= $activeCount ?> Verified</span>
                <span class="stat-badge pending"><i class="bi bi-clock"></i> <?= $pendingCount ?> Pending</span>
            </div>
        </div>

        <?php if ($pendingCount > 0 && $verifFilter !== 'pending'): ?>
        <div class="cc-alert cc-alert-warning" style="margin-bottom:16px;justify-content:space-between;flex-wrap:wrap;" role="alert">
            <span><i class="bi bi-person-badge"></i> <strong><?= $pendingCount ?> psychologist<?= $pendingCount === 1 ? '' : 's' ?></strong> awaiting credential review &amp; approval (listed first below).</span>
            <a href="<?= e(url('admin/admin-psychologists.php?verification=pending')) ?>" class="cc-btn cc-btn-primary cc-btn-sm">Filter Pending Only</a>
        </div>
        <?php endif; ?>

        <form method="GET" class="search-filter-bar">
            <div class="search-box">
                <i class="bi bi-search"></i>
                <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search by name, license, or specialization...">
            </div>
            <div class="filter-group">
                <select name="status">
                    <option value="all">All Status</option>
                    <?php foreach (['active', 'pending', 'suspended', 'inactive'] as $st): ?>
                        <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="verification">
                    <option value="all">All Verification</option>
                    <?php foreach (['verified', 'pending', 'rejected'] as $vf): ?>
                        <option value="<?= e($vf) ?>" <?= $verifFilter === $vf ? 'selected' : '' ?>><?= e(ucfirst($vf)) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn-filter"><i class="bi bi-funnel"></i> Apply</button>
            </div>
        </form>

        <div class="table-container">
            <div class="table-responsive">
                <table class="users-table">
                    <thead>
                        <tr>
                            <th>Psychologist</th>
                            <th>License / Email</th>
                            <th>Specialization</th>
                            <th>Status</th>
                            <th>Verification</th>
                            <th>Replies</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$psychologists): ?>
                            <tr><td colspan="7" style="text-align:center;padding:30px;color:#64748b;">No psychologists found.</td></tr>
                        <?php else: foreach ($psychologists as $ps): ?>
                            <tr>
                                <td>
                                    <div class="user-cell">
                                        <img src="<?= e(avatar_url($ps, 64)) ?>" alt="<?= e($ps['first_name']) ?>">
                                        <span><?= e($ps['first_name'] . ' ' . $ps['last_name']) ?></span>
                                    </div>
                                </td>
                                <td><strong><?= e($ps['license_number'] ?: '—') ?></strong><br><small style="color:#64748b;"><?= e($ps['email']) ?></small></td>
                                <td><?= e($ps['specialization'] ?: '—') ?></td>
                                <td><span class="cc-badge cc-badge-<?= e($ps['status']) ?>"><?= e(ucfirst($ps['status'])) ?></span></td>
                                <td><span class="cc-badge cc-badge-<?= e($ps['verification_status']) ?>"><?= e(ucfirst($ps['verification_status'])) ?></span></td>
                                <td><?= (int)$ps['reply_count'] ?></td>
                                <td>
                                    <div class="action-btns">
                                        <a href="<?= e(url('admin/admin-view-psychologist.php?id=' . (int)$ps['id'])) ?>" class="action-btn view" title="View credentials"><i class="bi bi-eye"></i></a>
                                        <?php if ($ps['verification_status'] !== 'verified'): ?>
                                            <form method="POST" class="cc-inline-form">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="verify">
                                                <input type="hidden" name="psych_id" value="<?= (int)$ps['id'] ?>">
                                                <button type="submit" class="action-btn verify-ok" title="Approve & Verify"><i class="bi bi-patch-check-fill"></i></button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" class="cc-inline-form" data-confirm="<?= $ps['status'] === 'suspended' ? 'Reactivate this psychologist?' : 'Suspend this psychologist?' ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="<?= $ps['status'] === 'suspended' ? 'activate' : 'suspend' ?>">
                                            <input type="hidden" name="psych_id" value="<?= (int)$ps['id'] ?>">
                                            <button type="submit" class="action-btn suspend" title="Toggle suspend"><i class="bi <?= $ps['status'] === 'suspended' ? 'bi-check-circle' : 'bi-slash-circle' ?>"></i></button>
                                        </form>
                                        <form method="POST" class="cc-inline-form" data-confirm="Delete this psychologist account?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="psych_id" value="<?= (int)$ps['id'] ?>">
                                            <button type="submit" class="action-btn delete" title="Delete"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?= render_pagination($pgMeta, 'admin/admin-psychologists.php') ?>
<?php require __DIR__ . '/../includes/layouts/admin_footer.php'; ?>
