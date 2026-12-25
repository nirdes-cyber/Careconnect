<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$admin = require_role('admin');
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $targetId = (int)($_POST['user_id'] ?? 0);

    $chk = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'user'");
    $chk->execute([$targetId]);
    $target = $chk->fetch();
    if (!$target) {
        flash('error', 'User not found.');
        redirect('admin/admin-users.php');
    }

    if ($action === 'verify') {
        $pdo->prepare("UPDATE users SET verification_status = 'verified', status = 'active', verified_at = ?, verified_by = ?, updated_at = ? WHERE id = ?")
            ->execute([sql_now(), (int)$admin['id'], sql_now(), $targetId]);
        create_notification($targetId, 'verification', 'Identity Verified!', 'Your identity has been verified by the administrator. Thank you for helping keep CareConnect safe.', 'dashboard/userdash/user-dashboard.php');
        cc_send_approval_email((string)$target['email'], $target['first_name'] . ' ' . $target['last_name'], 'Member');
        log_audit((int)$admin['id'], 'verify_user', 'user', $targetId, 'Verified ' . $target['email']);
        flash('success', $target['first_name'] . ' has been verified! ' . cc_mail_status_note());
    } elseif ($action === 'suspend') {
        $pdo->prepare("UPDATE users SET status = 'suspended', updated_at = ? WHERE id = ?")->execute([sql_now(), $targetId]);
        log_audit((int)$admin['id'], 'suspend_user', 'user', $targetId, 'Suspended ' . $target['email']);
        flash('warning', $target['first_name'] . ' has been suspended.');
    } elseif ($action === 'activate') {
        $pdo->prepare("UPDATE users SET status = 'active', updated_at = ? WHERE id = ?")->execute([sql_now(), $targetId]);
        log_audit((int)$admin['id'], 'activate_user', 'user', $targetId, 'Activated ' . $target['email']);
        flash('success', $target['first_name'] . ' has been reactivated.');
    } elseif ($action === 'delete') {
        safe_unlink_upload($target['avatar_path'] ?? null);
        safe_unlink_upload($target['id_document_path'] ?? null);
        $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'user'")->execute([$targetId]);
        log_audit((int)$admin['id'], 'delete_user', 'user', $targetId, 'Deleted ' . $target['email'] . ' and associated files');
        flash('success', 'User account permanently deleted.');
    }
    redirect('admin/admin-users.php');
}

$search = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? 'all');
$verifFilter = trim($_GET['verification'] ?? 'all');

$whereSql = " WHERE u.role = 'user'";
$params = [];
if ($search !== '') {
    $whereSql .= ' AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
if (in_array($statusFilter, ['active', 'pending', 'suspended', 'inactive'], true)) {
    $whereSql .= ' AND u.status = ?';
    $params[] = $statusFilter;
}
if (in_array($verifFilter, ['unverified', 'pending', 'verified', 'rejected'], true)) {
    $whereSql .= ' AND u.verification_status = ?';
    $params[] = $verifFilter;
}
$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM users u" . $whereSql);
$cntStmt->execute($params);
$pgMeta = paginate_meta((int)$cntStmt->fetchColumn(), 10);

$sql = "SELECT u.*, (SELECT COUNT(*) FROM posts p WHERE p.user_id = u.id) AS post_count
        FROM users u" . $whereSql . " ORDER BY CASE u.verification_status WHEN 'pending' THEN 0 WHEN 'rejected' THEN 1 ELSE 2 END, u.created_at DESC, u.id DESC LIMIT " . (int)$pgMeta['per_page'] . ' OFFSET ' . (int)$pgMeta['offset'];
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$totalCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
$activeCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user' AND status = 'active'")->fetchColumn();
$pendingVerifCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user' AND verification_status = 'pending'")->fetchColumn();

$user = $admin;
$pageTitle = 'Manage Users';
$activeNav = 'users';
$extraCss = ['css/admin/admin-users.css'];
require __DIR__ . '/../includes/layouts/admin_header.php';
?>
        <div class="page-header">
            <div>
                <h1>Users</h1>
                <p>View, verify identities, and manage all registered users</p>
            </div>
            <div class="page-header-stats">
                <span class="stat-badge total"><i class="bi bi-people"></i> <?= $totalCount ?> Total</span>
                <span class="stat-badge active"><i class="bi bi-check-circle"></i> <?= $activeCount ?> Active</span>
                <span class="stat-badge pending"><i class="bi bi-clock"></i> <?= $pendingVerifCount ?> Pending Approval</span>
            </div>
        </div>

        <?php if ($pendingVerifCount > 0 && $verifFilter !== 'pending'): ?>
        <div class="cc-alert cc-alert-warning" style="margin-bottom:16px;justify-content:space-between;flex-wrap:wrap;" role="alert">
            <span><i class="bi bi-person-exclamation"></i> <strong><?= $pendingVerifCount ?> new user account<?= $pendingVerifCount === 1 ? '' : 's' ?></strong> waiting for your approval (shown first below).</span>
            <a href="<?= e(url('admin/admin-users.php?verification=pending')) ?>" class="cc-btn cc-btn-primary cc-btn-sm">Filter Pending Only</a>
        </div>
        <?php endif; ?>

        <form method="GET" class="search-filter-bar">
            <div class="search-box">
                <i class="bi bi-search"></i>
                <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search users by name, email, or phone...">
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
                    <?php foreach (['verified', 'pending', 'unverified', 'rejected'] as $vf): ?>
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
                            <th>User</th>
                            <th>Email / Phone</th>
                            <th>Status</th>
                            <th>Verification</th>
                            <th>Posts</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$users): ?>
                            <tr><td colspan="7" style="text-align:center;padding:30px;color:#64748b;">No users match your filters.</td></tr>
                        <?php else: foreach ($users as $u): ?>
                            <tr>
                                <td>
                                    <div class="user-cell">
                                        <img src="<?= e(avatar_url($u, 64)) ?>" alt="<?= e($u['first_name']) ?>">
                                        <span><?= e($u['first_name'] . ' ' . $u['last_name']) ?></span>
                                    </div>
                                </td>
                                <td><?= e($u['email']) ?><br><small style="color:#64748b;"><?= e($u['phone'] ?: '—') ?></small></td>
                                <td><span class="cc-badge cc-badge-<?= e($u['status']) ?>"><?= e(ucfirst($u['status'])) ?></span></td>
                                <td><span class="cc-badge cc-badge-<?= e($u['verification_status']) ?>"><?= e(ucfirst($u['verification_status'])) ?></span></td>
                                <td><?= (int)$u['post_count'] ?></td>
                                <td><?= e(format_date($u['created_at'])) ?></td>
                                <td>
                                    <div class="action-btns">
                                        <a href="<?= e(url('admin/admin-view-user.php?id=' . (int)$u['id'])) ?>" class="action-btn view" title="View details"><i class="bi bi-eye"></i></a>
                                        <?php if ($u['verification_status'] !== 'verified'): ?>
                                            <form method="POST" class="cc-inline-form">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="verify">
                                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                <button type="submit" class="action-btn verify-ok" title="Verify ID"><i class="bi bi-patch-check"></i></button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" class="cc-inline-form" data-confirm="<?= $u['status'] === 'suspended' ? 'Reactivate this user?' : 'Suspend this user?' ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="<?= $u['status'] === 'suspended' ? 'activate' : 'suspend' ?>">
                                            <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                            <button type="submit" class="action-btn suspend" title="<?= $u['status'] === 'suspended' ? 'Reactivate' : 'Suspend' ?>">
                                                <i class="bi <?= $u['status'] === 'suspended' ? 'bi-check-circle' : 'bi-slash-circle' ?>"></i>
                                            </button>
                                        </form>
                                        <form method="POST" class="cc-inline-form" data-confirm="Permanently delete this user and their posts?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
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
        <?= render_pagination($pgMeta, 'admin/admin-users.php') ?>
<?php require __DIR__ . '/../includes/layouts/admin_footer.php'; ?>
