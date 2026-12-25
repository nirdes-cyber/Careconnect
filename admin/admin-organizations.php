<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$admin = require_role('super_admin');
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_org') {
        $name = trim((string)($_POST['name'] ?? ''));
        $type = in_array($_POST['org_type'] ?? 'hospital', ['hospital','clinic','school','government','ngo','other'], true) ? $_POST['org_type'] : 'hospital';
        $location = trim((string)($_POST['location'] ?? ''));
        $email = strtolower(trim((string)($_POST['contact_email'] ?? '')));
        $phone = trim((string)($_POST['contact_phone'] ?? ''));

        if ($name === '') {
            flash('error', 'Organization name is required.');
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Please enter a valid contact email.');
        } else {
            $code = generate_org_code();
            $pdo->prepare(
                'INSERT INTO organizations (org_code, name, org_type, location, contact_email, contact_phone, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, \'active\', ?)'
            )->execute([$code, mb_substr($name, 0, 160), $type, $location !== '' ? $location : null, $email !== '' ? $email : null, $phone !== '' ? $phone : null, (int)$admin['id']]);
            log_audit((int)$admin['id'], 'create_organization', 'organization', (int)$pdo->lastInsertId(), "Created $type organization $name ($code)");
            flash('success', "Organization \"$name\" ($code) created successfully!");
        }
        redirect('admin/admin-organizations.php');
    }

    if ($action === 'create_org_admin') {
        $orgId = (int)($_POST['organization_id'] ?? 0);
        $first = trim((string)($_POST['first_name'] ?? ''));
        $last = trim((string)($_POST['last_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $pw = (string)($_POST['password'] ?? '');

        $orgChk = $pdo->prepare('SELECT id, name FROM organizations WHERE id = ? LIMIT 1');
        $orgChk->execute([$orgId]);
        $orgRow = $orgChk->fetch();

        if (!$orgRow) {
            flash('error', 'Please select a valid organization.');
        } elseif ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Valid name and email are required.');
        } elseif (($pwErr = validate_strong_password($pw)) !== null) {
            flash('error', $pwErr);
        } else {
            $dup = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1');
            $dup->execute([$email]);
            if ($dup->fetch()) {
                flash('error', 'An account with this email already exists.');
            } else {
                $uname = generate_unique_username($first, $last);
                $pdo->prepare(
                    "INSERT INTO users (first_name, last_name, username, email, phone, password_hash, role, organization_id, status, verification_status, verified_at, verified_by)
                     VALUES (?, ?, ?, ?, ?, ?, 'org_admin', ?, 'active', 'verified', ?, ?)"
                )->execute([$first, $last, $uname, $email, $phone !== '' ? $phone : null, password_hash($pw, PASSWORD_DEFAULT), $orgId, sql_now(), (int)$admin['id']]);
                $newAdminId = (int)$pdo->lastInsertId();
                cc_send_approval_email($email, $first . ' ' . $last, 'Organization Admin (' . $orgRow['name'] . ')');
                log_audit((int)$admin['id'], 'create_org_admin', 'user', $newAdminId, "Assigned Org Admin ($email) to {$orgRow['name']}");
                flash('success', "Org Admin $first $last assigned to {$orgRow['name']} (email sent)!");
            }
        }
        redirect('admin/admin-organizations.php');
    }

    if ($action === 'approve_org') {
        $orgId = (int)($_POST['org_id'] ?? 0);
        $chk = $pdo->prepare('SELECT * FROM organizations WHERE id = ? LIMIT 1');
        $chk->execute([$orgId]);
        $row = $chk->fetch();
        if ($row) {
            $pdo->prepare("UPDATE organizations SET status = 'active', updated_at = ? WHERE id = ?")->execute([sql_now(), $orgId]);
            $oaStmt = $pdo->prepare("SELECT id, first_name, last_name, email FROM users WHERE organization_id = ? AND role = 'org_admin'");
            $oaStmt->execute([$orgId]);
            $orgAdminsToApprove = $oaStmt->fetchAll();

            $pdo->prepare("UPDATE users SET status = 'active', verification_status = 'verified', verified_at = ?, verified_by = ?, updated_at = ? WHERE organization_id = ? AND role = 'org_admin'")
                ->execute([sql_now(), (int)$admin['id'], sql_now(), $orgId]);

            $emailed = [];
            foreach ($orgAdminsToApprove as $oa) {
                create_notification((int)$oa['id'], 'verification', 'Organization Approved!', "Your partner organization \"{$row['name']}\" has been approved by Super Admin. Your Organization Portal is now live.", 'org/org-dashboard.php');
                cc_send_approval_email((string)$oa['email'], $oa['first_name'] . ' ' . $oa['last_name'], 'Partner Organization (' . $row['name'] . ')');
                $emailed[strtolower((string)$oa['email'])] = true;
            }
            if (!empty($row['contact_email']) && empty($emailed[strtolower((string)$row['contact_email'])])) {
                cc_send_approval_email((string)$row['contact_email'], (string)$row['name'], 'Partner Organization');
            }
            log_audit((int)$admin['id'], 'approve_organization', 'organization', $orgId, "Approved {$row['name']} ({$row['org_code']})");
            flash('success', "Organization \"{$row['name']}\" approved & activated! " . cc_mail_status_note());
        }
        redirect('admin/admin-organizations.php');
    }

    if ($action === 'toggle_org') {
        $orgId = (int)($_POST['org_id'] ?? 0);
        $chk = $pdo->prepare('SELECT id, name, status FROM organizations WHERE id = ? LIMIT 1');
        $chk->execute([$orgId]);
        $row = $chk->fetch();
        if ($row) {
            $next = $row['status'] === 'active' ? 'suspended' : 'active';
            $pdo->prepare('UPDATE organizations SET status = ?, updated_at = ? WHERE id = ?')->execute([$next, sql_now(), $orgId]);
            log_audit((int)$admin['id'], $next === 'suspended' ? 'suspend_organization' : 'activate_organization', 'organization', $orgId, $row['name']);
            flash('success', "{$row['name']} is now $next.");
        }
        redirect('admin/admin-organizations.php');
    }
}

$orgs = $pdo->query(
    "SELECT o.*,
            (SELECT COUNT(*) FROM users u WHERE u.organization_id = o.id AND u.role = 'org_admin') AS admin_count,
            (SELECT COUNT(*) FROM users u WHERE u.organization_id = o.id AND u.role = 'psychologist') AS doctor_count,
            (SELECT COUNT(*) FROM users u WHERE u.organization_id = o.id AND u.role = 'user') AS member_count
     FROM organizations o
     ORDER BY CASE o.status WHEN 'pending' THEN 0 ELSE 1 END, o.created_at DESC, o.id DESC"
)->fetchAll();

$orgAdmins = $pdo->query(
    "SELECT u.id, u.first_name, u.last_name, u.email, u.status, u.last_login_at, o.name AS org_name, o.org_code, o.org_type
     FROM users u
     LEFT JOIN organizations o ON o.id = u.organization_id
     WHERE u.role = 'org_admin'
     ORDER BY u.created_at DESC"
)->fetchAll();

$accessLogs = $pdo->query(
    "SELECT a.*, u.first_name, u.last_name, u.role AS actor_role, o.name AS org_name
     FROM audit_logs a
     LEFT JOIN users u ON u.id = a.actor_id
     LEFT JOIN organizations o ON o.id = u.organization_id
     WHERE a.action IN ('org_add_doctor','org_grant_doctor_access','org_suspend_doctor','org_revoke_doctor','create_organization','approve_organization','create_org_admin','suspend_organization','activate_organization')
     ORDER BY a.id DESC LIMIT 20"
)->fetchAll();

$user = $admin;
$pageTitle = 'Organizations & Admins';
$activeNav = 'organizations';
require __DIR__ . '/../includes/layouts/admin_header.php';
?>
        <section class="cc-welcome-strip admin">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-buildings-fill"></i> Multi-Tenant Super Admin Tower</span>
                <h1>Organizations &amp; Access Monitor</h1>
                <p>Onboard hospitals, clinics, schools, or local governments, assign scoped Organization Admins, and monitor every doctor access grant across the platform.</p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric">
                    <strong><?= count($orgs) ?></strong>
                    <span>Organizations</span>
                </div>
                <div class="cc-welcome-metric">
                    <strong><?= count($orgAdmins) ?></strong>
                    <span>Org Admins</span>
                </div>
            </div>
        </section>

        <!-- Forms Grid: Create Organization + Assign Org Admin -->
        <div class="cc-dash-grid equal" style="margin-bottom:20px;">
            <div class="cc-card" style="margin:0;">
                <div class="cc-card-header"><h3><i class="bi bi-building-add"></i> Add New Organization</h3></div>
                <form method="POST" style="display:grid;gap:11px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_org">
                    <div class="cc-form-group" style="margin:0;">
                        <label>Organization Name</label>
                        <input type="text" name="name" maxlength="160" placeholder="e.g., Rapti Provincial Hospital / Ghorahi Municipality" required>
                    </div>
                    <div class="cc-form-row">
                        <div class="cc-form-group" style="margin:0;">
                            <label>Type</label>
                            <select name="org_type">
                                <option value="hospital">Hospital</option>
                                <option value="clinic">Clinic</option>
                                <option value="school">School / College</option>
                                <option value="government">Local Government</option>
                                <option value="ngo">NGO / INGO</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="cc-form-group" style="margin:0;">
                            <label>Location</label>
                            <input type="text" name="location" placeholder="City / District">
                        </div>
                    </div>
                    <div class="cc-form-row">
                        <div class="cc-form-group" style="margin:0;">
                            <label>Contact Email</label>
                            <input type="email" name="contact_email" placeholder="info@org.example">
                        </div>
                        <div class="cc-form-group" style="margin:0;">
                            <label>Contact Phone</label>
                            <input type="text" name="contact_phone" placeholder="+977-...">
                        </div>
                    </div>
                    <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-plus-circle"></i> Create Organization</button>
                </form>
            </div>

            <div class="cc-card" style="margin:0;">
                <div class="cc-card-header"><h3><i class="bi bi-person-plus-fill"></i> Assign Organization Admin</h3></div>
                <form method="POST" style="display:grid;gap:11px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_org_admin">
                    <div class="cc-form-group" style="margin:0;">
                        <label>Select Organization</label>
                        <select name="organization_id" required>
                            <option value="">Choose organization...</option>
                            <?php foreach ($orgs as $o): ?>
                                <option value="<?= (int)$o['id'] ?>"><?= e($o['name'] . ' (' . ucfirst($o['org_type']) . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="cc-form-row">
                        <div class="cc-form-group" style="margin:0;">
                            <label>First Name</label>
                            <input type="text" name="first_name" required>
                        </div>
                        <div class="cc-form-group" style="margin:0;">
                            <label>Last Name</label>
                            <input type="text" name="last_name" required>
                        </div>
                    </div>
                    <div class="cc-form-row">
                        <div class="cc-form-group" style="margin:0;">
                            <label>Email</label>
                            <input type="email" name="email" required placeholder="admin@hospital.com">
                        </div>
                        <div class="cc-form-group" style="margin:0;">
                            <label>Phone</label>
                            <input type="text" name="phone" placeholder="+977-...">
                        </div>
                    </div>
                    <div class="cc-form-group" style="margin:0;">
                        <label>Temporary Password (8+ chars, letter + number)</label>
                        <input type="password" name="password" required minlength="8">
                    </div>
                    <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-shield-plus"></i> Create &amp; Assign Admin</button>
                </form>
            </div>
        </div>

        <!-- Organizations Table -->
        <div class="cc-card" style="margin-bottom:20px;">
            <div class="cc-card-header"><h3><i class="bi bi-buildings"></i> Registered Organizations</h3></div>
            <div class="table-responsive">
                <table class="users-table" style="width:100%;border-collapse:collapse;min-width:660px;">
                    <thead>
                        <tr style="text-align:left;border-bottom:1px solid var(--cc-border);font-size:0.75rem;text-transform:uppercase;color:var(--cc-muted);">
                            <th style="padding:10px;">Organization</th>
                            <th style="padding:10px;">Type</th>
                            <th style="padding:10px;">Admins</th>
                            <th style="padding:10px;">Doctors</th>
                            <th style="padding:10px;">Status</th>
                            <th style="padding:10px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$orgs): ?>
                            <tr><td colspan="6" style="padding:18px;color:var(--cc-muted);text-align:center;">No organizations yet.</td></tr>
                        <?php else: foreach ($orgs as $o): ?>
                            <tr style="border-bottom:1px solid var(--cc-border-soft);">
                                <td style="padding:12px 10px;">
                                    <strong><?= e($o['name']) ?></strong><br>
                                    <span class="cc-code-pill"><?= e($o['org_code']) ?></span>
                                    <?php if ($o['location']): ?><small style="color:var(--cc-muted);margin-left:6px;"><?= e($o['location']) ?></small><?php endif; ?>
                                </td>
                                <td style="padding:12px 10px;"><span class="cc-badge cc-badge-public"><?= e(ucfirst($o['org_type'])) ?></span></td>
                                <td style="padding:12px 10px;"><?= (int)$o['admin_count'] ?></td>
                                <td style="padding:12px 10px;"><?= (int)$o['doctor_count'] ?></td>
                                <td style="padding:12px 10px;"><span class="cc-badge cc-badge-<?= e($o['status']) ?>"><?= e(ucfirst($o['status'])) ?></span></td>
                                <td style="padding:12px 10px;">
                                    <?php if ($o['status'] === 'pending'): ?>
                                        <form method="POST" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="approve_org">
                                            <input type="hidden" name="org_id" value="<?= (int)$o['id'] ?>">
                                            <button type="submit" class="cc-btn cc-btn-success cc-btn-sm"><i class="bi bi-check-circle"></i> Approve &amp; Activate</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle_org">
                                            <input type="hidden" name="org_id" value="<?= (int)$o['id'] ?>">
                                            <button type="submit" class="cc-btn cc-btn-<?= $o['status'] === 'active' ? 'warning' : 'success' ?> cc-btn-sm">
                                                <?= $o['status'] === 'active' ? 'Suspend' : 'Activate' ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Super Admin Access-Grant Monitor -->
        <div class="cc-card">
            <div class="cc-card-header">
                <h3><i class="bi bi-eye-fill"></i> Admin Access Grant &amp; Change Monitor</h3>
                <span class="cc-badge cc-badge-new">Live Audit Feed</span>
            </div>
            <?php if (!$accessLogs): ?>
                <p style="color:var(--cc-muted);margin:0;">No organization admin access changes recorded yet.</p>
            <?php else: foreach ($accessLogs as $log): ?>
                <div class="cc-list-item" style="padding:11px 14px;">
                    <div class="cc-list-top">
                        <strong><?= e(ucwords(str_replace('_', ' ', $log['action']))) ?></strong>
                        <small style="color:var(--cc-muted);"><?= e(time_ago($log['created_at'])) ?></small>
                    </div>
                    <div class="cc-list-meta" style="margin-top:4px;">
                        <span>By: <strong><?= e(($log['first_name'] ? $log['first_name'] . ' ' . $log['last_name'] : 'System')) ?></strong> (<?= e($log['actor_role'] ?: 'system') ?>)</span>
                        <?php if ($log['org_name']): ?><span class="cc-badge cc-badge-anon"><?= e($log['org_name']) ?></span><?php endif; ?>
                        <?php if ($log['details']): ?><span>&mdash; <?= e($log['details']) ?></span><?php endif; ?>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
<?php require __DIR__ . '/../includes/layouts/admin_footer.php'; ?>
