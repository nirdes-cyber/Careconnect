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

if (is_post()) {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'add_doctor') {
        $first = trim((string)($_POST['first_name'] ?? ''));
        $last = trim((string)($_POST['last_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $license = trim((string)($_POST['license_number'] ?? ''));
        $spec = trim((string)($_POST['specialization'] ?? ''));
        $pw = (string)($_POST['password'] ?? '');

        if ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $license === '') {
            flash('error', 'Name, valid email, and license number are required.');
        } elseif (($pwErr = validate_strong_password($pw)) !== null) {
            flash('error', $pwErr);
        } else {
            $dup = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = ? OR license_number = ? LIMIT 1');
            $dup->execute([$email, $license]);
            if ($dup->fetch()) {
                flash('error', 'Email or license number is already registered.');
            } else {
                $uname = generate_unique_username($first, $last);
                $pdo->prepare(
                    "INSERT INTO users (first_name, last_name, username, email, phone, password_hash, role, organization_id, status, verification_status, license_number, specialization, verified_at, verified_by)
                     VALUES (?, ?, ?, ?, ?, ?, 'psychologist', ?, 'active', 'verified', ?, ?, ?, ?)"
                )->execute([
                    $first, $last, $uname, $email, $phone !== '' ? $phone : null,
                    password_hash($pw, PASSWORD_DEFAULT), $orgId, $license,
                    $spec !== '' ? $spec : 'Mental Health Counselor', sql_now(), (int)$user['id']
                ]);
                $newDocId = (int)$pdo->lastInsertId();
                log_audit((int)$user['id'], 'org_add_doctor', 'user', $newDocId, "Added doctor $first $last ($license) under {$org['name']}");
                notify_active_users(
                    'system',
                    'New Verified Doctor Available!',
                    "$first $last ($spec) from {$org['name']} is now verified and available for anonymous counseling sessions.",
                    'dashboard/userdash/appointments.php'
                );
                notify_admins('verification', 'Org Admin Added Doctor', "{$user['first_name']} {$user['last_name']} added $first $last ($license) under {$org['name']}.", 'admin/admin-organizations.php');
                flash('success', "Doctor $first $last added & granted access under {$org['name']}!");
            }
        }
        redirect('org/org-doctors.php');
    }

    // Strict tenant isolation: ONLY allow modifying doctors belonging to THIS organization!
    if ($action === 'update_doctor') {
        $docId = (int)($_POST['doctor_id'] ?? 0);
        $spec = mb_substr(trim((string)($_POST['specialization'] ?? '')), 0, 255);
        $avail = mb_substr(trim((string)($_POST['availability'] ?? '')), 0, 255);
        $chk = $pdo->prepare("SELECT id, first_name, last_name FROM users WHERE id = ? AND role = 'psychologist' AND organization_id = ? LIMIT 1");
        $chk->execute([$docId, $orgId]);
        $doc = $chk->fetch();
        if (!$doc) {
            flash('error', 'Doctor not found in your organization.');
        } else {
            $pdo->prepare('UPDATE users SET specialization = ?, availability = ?, updated_at = ? WHERE id = ? AND organization_id = ?')
                ->execute([$spec !== '' ? $spec : null, $avail !== '' ? $avail : null, sql_now(), $docId, $orgId]);
            log_audit((int)$user['id'], 'org_update_doctor', 'user', $docId, "Updated schedule/specialization for {$doc['first_name']} {$doc['last_name']}");
            flash('success', "Updated profile details for {$doc['first_name']} {$doc['last_name']}.");
        }
        redirect('org/org-doctors.php');
    }

    if (in_array($action, ['suspend_doctor', 'grant_doctor'], true)) {
        $docId = (int)($_POST['doctor_id'] ?? 0);
        $chk = $pdo->prepare("SELECT id, first_name, last_name, status FROM users WHERE id = ? AND role = 'psychologist' AND organization_id = ? LIMIT 1");
        $chk->execute([$docId, $orgId]);
        $doc = $chk->fetch();
        if (!$doc) {
            flash('error', 'Doctor not found in your organization.');
        } else {
            $newStatus = $action === 'grant_doctor' ? 'active' : 'suspended';
            $pdo->prepare('UPDATE users SET status = ?, updated_at = ? WHERE id = ? AND organization_id = ?')
                ->execute([$newStatus, sql_now(), $docId, $orgId]);
            log_audit(
                (int)$user['id'],
                $action === 'grant_doctor' ? 'org_grant_doctor_access' : 'org_suspend_doctor',
                'user',
                $docId,
                ($action === 'grant_doctor' ? 'Restored' : 'Suspended') . " access for {$doc['first_name']} {$doc['last_name']} in {$org['name']}"
            );
            flash('success', "Access " . ($newStatus === 'active' ? 'granted' : 'suspended') . " for {$doc['first_name']} {$doc['last_name']}.");
        }
        redirect('org/org-doctors.php');
    }
}

$dStmt = $pdo->prepare(
    "SELECT u.id, u.first_name, u.last_name, u.email, u.license_number, u.specialization, u.availability,
            u.status, u.verification_status, u.created_at,
            (SELECT COUNT(*) FROM appointments a WHERE a.psychologist_id = u.id) AS total_appts,
            (SELECT COUNT(*) FROM appointments a WHERE a.psychologist_id = u.id AND a.status = 'completed') AS done_appts
     FROM users u
     WHERE u.role = 'psychologist' AND u.organization_id = ?
     ORDER BY u.created_at DESC"
);
$dStmt->execute([$orgId]);
$doctors = $dStmt->fetchAll();

$pageTitle = 'Doctors & Access';
$activeNav = 'doctors';
require __DIR__ . '/../includes/layouts/org_header.php';
?>
        <section class="cc-welcome-strip psych">
            <div class="cc-welcome-main">
                <span class="cc-welcome-kicker"><i class="bi bi-person-badge-fill"></i> <?= e($org['name']) ?></span>
                <h1>Doctors &amp; Access Control</h1>
                <p>Add doctors belonging to your organization and manage their counseling access. Every change is logged transparently for Super Admin monitoring.</p>
            </div>
            <div class="cc-welcome-right">
                <div class="cc-welcome-metric">
                    <strong><?= count($doctors) ?></strong>
                    <span>Org Doctors</span>
                </div>
            </div>
        </section>

        <div class="cc-card" style="margin-bottom:20px;">
            <div class="cc-card-header"><h3><i class="bi bi-person-plus"></i> Add Doctor &amp; Grant Access</h3></div>
            <form method="POST" style="display:grid;gap:12px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_doctor">
                <div class="cc-form-row">
                    <div class="cc-form-group" style="margin:0;"><label>First Name</label><input type="text" name="first_name" placeholder="Dr. Name" required></div>
                    <div class="cc-form-group" style="margin:0;"><label>Last Name</label><input type="text" name="last_name" required></div>
                </div>
                <div class="cc-form-row">
                    <div class="cc-form-group" style="margin:0;"><label>Email</label><input type="email" name="email" required placeholder="doctor@hospital.com"></div>
                    <div class="cc-form-group" style="margin:0;"><label>Phone</label><input type="text" name="phone" placeholder="+977-..."></div>
                </div>
                <div class="cc-form-row">
                    <div class="cc-form-group" style="margin:0;"><label>License Number</label><input type="text" name="license_number" required placeholder="NMC-2026-XXXX"></div>
                    <div class="cc-form-group" style="margin:0;"><label>Specialization</label><input type="text" name="specialization" placeholder="Clinical Psychology"></div>
                </div>
                <div class="cc-form-group" style="margin:0;">
                    <label>Temporary Password (8+ chars, letter + number)</label>
                    <input type="password" name="password" required minlength="8">
                </div>
                <div>
                    <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-shield-check"></i> Add Doctor &amp; Grant Access</button>
                </div>
            </form>
        </div>

        <div class="cc-card">
            <div class="cc-card-header"><h3><i class="bi bi-people"></i> Doctors Under <?= e($org['name']) ?></h3></div>
            <?php if (!$doctors): ?>
                <p style="color:var(--cc-muted);margin:0;">No doctors assigned to your organization yet.</p>
            <?php else: foreach ($doctors as $d): ?>
                <div class="cc-list-item">
                    <div class="cc-list-top" style="align-items:center;">
                        <div>
                            <span class="cc-list-title"><?= e($d['first_name'] . ' ' . $d['last_name']) ?></span>
                            <span class="cc-code-pill" style="margin-left:6px;"><?= e($d['license_number'] ?: 'N/A') ?></span>
                            <span class="cc-badge cc-badge-<?= e($d['status']) ?>" style="margin-left:4px;"><?= e(ucfirst($d['status'])) ?></span>
                            <div class="cc-list-meta" style="margin-top:4px;">
                                <span><?= e($d['email']) ?></span>
                                <span>&bull; <?= e($d['specialization'] ?: 'Counselor') ?></span>
                                <span>&bull; <?= (int)$d['total_appts'] ?> appt(s), <?= (int)$d['done_appts'] ?> done</span>
                                <?php if (!empty($d['availability'])): ?><span>&bull; <i class="bi bi-clock"></i> <?= e($d['availability']) ?></span><?php endif; ?>
                            </div>
                        </div>
                        <form method="POST" style="display:inline;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="doctor_id" value="<?= (int)$d['id'] ?>">
                            <?php if ($d['status'] === 'active'): ?>
                                <input type="hidden" name="action" value="suspend_doctor">
                                <button type="submit" class="cc-btn cc-btn-warning cc-btn-sm"><i class="bi bi-slash-circle"></i> Suspend Access</button>
                            <?php else: ?>
                                <input type="hidden" name="action" value="grant_doctor">
                                <button type="submit" class="cc-btn cc-btn-success cc-btn-sm"><i class="bi bi-check-circle"></i> Grant Access</button>
                            <?php endif; ?>
                        </form>
                    </div>
                    <details style="margin-top:10px;">
                        <summary style="cursor:pointer;font-size:0.82rem;font-weight:600;color:var(--cc-primary);">Edit Schedule / Specialization</summary>
                        <form method="POST" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;align-items:end;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update_doctor">
                            <input type="hidden" name="doctor_id" value="<?= (int)$d['id'] ?>">
                            <input type="text" name="specialization" value="<?= e((string)($d['specialization'] ?? '')) ?>" placeholder="Specialization" style="padding:7px 10px;border:1px solid var(--cc-border);border-radius:8px;min-width:190px;">
                            <input type="text" name="availability" value="<?= e((string)($d['availability'] ?? '')) ?>" placeholder="e.g. Sun–Fri, 10 AM – 4 PM" style="padding:7px 10px;border:1px solid var(--cc-border);border-radius:8px;min-width:210px;">
                            <button type="submit" class="cc-btn cc-btn-primary cc-btn-sm">Save</button>
                        </form>
                    </details>
                </div>
            <?php endforeach; endif; ?>
        </div>
<?php require __DIR__ . '/../includes/layouts/org_footer.php'; ?>
