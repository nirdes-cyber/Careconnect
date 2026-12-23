<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$pdo = db();

$code = trim((string)($_GET['code'] ?? ''));
if ($code === '') {
    redirect('public/organizations.php');
}

$oStmt = $pdo->prepare("SELECT * FROM organizations WHERE org_code = ? AND status = 'active' AND is_public = 1 LIMIT 1");
$oStmt->execute([$code]);
$org = $oStmt->fetch();

if (!$org) {
    http_response_code(404);
    $pageTitle = 'Center Not Found';
    $activeNav = 'organizations';
    require __DIR__ . '/../includes/layouts/public_header.php';
    echo '<section style="padding:140px 20px 80px;text-align:center;"><h1>Organization not found</h1><p style="color:#64748b;">This partner center is unavailable or not publicly listed.</p><a href="' . e(url('public/organizations.php')) . '" style="color:#4f46e5;font-weight:700;">Browse Partner Centers</a></section>';
    require __DIR__ . '/../includes/layouts/public_footer.php';
    exit;
}

$orgId = (int)$org['id'];
$loggedUser = current_user();

if (is_post() && ($_POST['action'] ?? '') === 'inquiry') {
    require_csrf();
    // Honeypot bot check
    if (trim((string)($_POST['website_url_hp'] ?? '')) !== '') {
        flash('success', 'Thank you! Your inquiry has been received.');
        redirect('public/organization.php?code=' . rawurlencode($org['org_code']));
    }
    $rl = cc_rate_limit_hit('org_inquiry', client_ip() . '|' . $orgId, RATE_LIMIT_INQUIRY_MAX, 900);
    if (!$rl['allowed']) {
        cc_send_429($rl['retry_after']);
        flash('error', 'Too many inquiries submitted. Please wait a few minutes before sending another.');
    } else {
    $isAnon = isset($_POST['is_anonymous']) ? 1 : 0;
    $senderName = $isAnon ? 'Anonymous Member' : trim((string)($_POST['sender_name'] ?? ''));
    $senderEmail = $isAnon ? '' : trim((string)($_POST['sender_email'] ?? ''));
    $subject = trim((string)($_POST['subject'] ?? ''));
    $message = trim((string)($_POST['message'] ?? ''));

    if (!$isAnon && $senderName === '') {
        $senderName = $loggedUser ? ($loggedUser['first_name'] . ' ' . $loggedUser['last_name']) : '';
    }
    if (!$isAnon && $senderEmail === '' && $loggedUser) {
        $senderEmail = (string)$loggedUser['email'];
    }

    if ($senderName === '' || $subject === '' || mb_strlen($message) < 10) {
        flash('error', 'Please enter your name (or choose anonymous), subject, and a message of at least 10 characters.');
    } elseif ($senderEmail !== '' && !filter_var($senderEmail, FILTER_VALIDATE_EMAIL)) {
        flash('error', 'Please enter a valid email address.');
    } else {
        $inqCode = 'INQ-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $pdo->prepare(
            "INSERT INTO org_inquiries (inquiry_code, organization_id, user_id, sender_name, sender_email, subject, message, is_anonymous, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'new')"
        )->execute([
            $inqCode,
            $orgId,
            ($isAnon || !$loggedUser) ? null : (int)$loggedUser['id'],
            mb_substr($senderName, 0, 120),
            ($isAnon || $senderEmail === '') ? null : mb_substr($senderEmail, 0, 150),
            mb_substr($subject, 0, 180),
            mb_substr($message, 0, 2000),
            $isAnon,
        ]);

        // Notify org_admin(s) belonging to this organization
        $oaStmt = $pdo->prepare("SELECT id FROM users WHERE role = 'org_admin' AND organization_id = ? AND status = 'active'");
        $oaStmt->execute([$orgId]);
        foreach ($oaStmt->fetchAll() as $oa) {
            create_notification(
                (int)$oa['id'],
                'system',
                'New Inquiry [' . $inqCode . ']',
                ($isAnon ? 'Anonymous Member' : $senderName) . ' sent an inquiry: ' . mb_substr($subject, 0, 80),
                'org/org-inquiries.php'
            );
        }
        flash('success', "Inquiry sent ({$inqCode})! {$org['name']} will review your message shortly.");
        redirect('public/organization.php?code=' . rawurlencode($org['org_code']));
    }
    }
}

$dStmt = $pdo->prepare(
    "SELECT u.id, u.first_name, u.last_name, u.specialization, u.qualification, u.experience_years, u.availability, u.consultation_fee, u.rating, u.bio, u.avatar_path,
            (SELECT COUNT(*) FROM doctor_ratings dr WHERE dr.psychologist_id = u.id) AS rating_count
     FROM users u
     WHERE u.organization_id = ? AND u.role = 'psychologist' AND u.status = 'active' AND u.verification_status = 'verified'
     ORDER BY u.rating DESC, u.first_name ASC"
);
$dStmt->execute([$orgId]);
$doctors = $dStmt->fetchAll();

$aStmt = $pdo->prepare(
    "SELECT * FROM org_announcements WHERE organization_id = ? AND status = 'published' ORDER BY created_at DESC, id DESC LIMIT 6"
);
$aStmt->execute([$orgId]);
$announcements = $aStmt->fetchAll();

$services = array_filter(array_map('trim', explode(',', (string)($org['services'] ?? ''))));
$safeWeb = !empty($org['website']) ? safe_external_url((string)$org['website']) : null;

$pageTitle = (string)$org['name'];
$activeNav = 'organizations';
require __DIR__ . '/../includes/layouts/public_header.php';
?>
<section style="padding:120px 20px 64px;background:#f8fafc;min-height:calc(100vh - 200px);">
  <div style="max-width:1160px;margin:0 auto;">
    <div style="margin-bottom:16px;">
      <a href="<?= e(url('public/organizations.php')) ?>" style="color:#4f46e5;font-weight:600;text-decoration:none;font-size:0.9rem;"><i class="bi bi-arrow-left"></i> Back to Partner Centers</a>
    </div>

    <?= render_flashes() ?>

    <!-- Org Hero -->
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:20px;padding:28px;margin-bottom:22px;display:flex;gap:22px;flex-wrap:wrap;align-items:center;justify-content:space-between;">
      <div style="display:flex;gap:18px;align-items:center;max-width:740px;">
        <?php if (!empty($org['logo_path']) && is_file(APP_ROOT . '/' . ltrim((string)$org['logo_path'], '/'))): ?>
          <img src="<?= e(url('public/org-logo.php?code=' . rawurlencode($org['org_code']))) ?>" alt="<?= e($org['name']) ?>" style="width:76px;height:76px;border-radius:18px;object-fit:cover;border:1px solid #e2e8f0;flex-shrink:0;">
        <?php else: ?>
          <div style="width:76px;height:76px;border-radius:18px;background:#eef2ff;color:#4f46e5;font-size:1.5rem;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0;"><?= e(mb_strtoupper(mb_substr((string)$org['name'], 0, 2))) ?></div>
        <?php endif; ?>
        <div>
          <span style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;background:#ecfdf5;color:#0f766e;font-size:0.75rem;font-weight:700;text-transform:uppercase;">
            <i class="bi bi-patch-check-fill"></i> Verified <?= e(ucfirst($org['org_type'])) ?> &middot; <?= e($org['org_code']) ?>
          </span>
          <h1 style="margin:6px 0 4px;font-size:clamp(1.45rem,2.8vw,2.1rem);color:#0f172a;"><?= e($org['name']) ?></h1>
          <?php if (!empty($org['tagline'])): ?><p style="margin:0;color:#475569;font-size:0.96rem;"><?= e($org['tagline']) ?></p><?php endif; ?>
        </div>
      </div>
      <div style="display:flex;flex-direction:column;gap:8px;min-width:190px;">
        <a href="#contact-org" style="padding:11px 18px;border-radius:10px;background:#4f46e5;color:#fff;font-weight:700;text-align:center;text-decoration:none;"><i class="bi bi-envelope-paper-fill"></i> Contact / Ask</a>
        <?php if (!empty($org['emergency_phone'])): ?>
          <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string)$org['emergency_phone'])) ?>" style="padding:9px 16px;border-radius:10px;background:#fef2f2;color:#b91c1c;font-weight:700;text-align:center;text-decoration:none;font-size:0.86rem;"><i class="bi bi-telephone-fill"></i> Urgent: <?= e($org['emergency_phone']) ?></a>
        <?php endif; ?>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1.45fr 0.95fr;gap:22px;align-items:start;">
      <div style="display:grid;gap:22px;">
        <!-- About & Services -->
        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:24px;">
          <h2 style="font-size:1.15rem;color:#0f172a;margin:0 0 10px;"><i class="bi bi-info-circle-fill" style="color:#4f46e5;"></i> About This Center</h2>
          <p style="color:#475569;line-height:1.7;margin:0 0 16px;"><?= nl2br(e((string)($org['description'] ?: 'Verified mental wellness partner connected to CareConnect.'))) ?></p>
          <?php if ($services): ?>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
              <?php foreach ($services as $sv): ?>
                <span style="padding:6px 12px;border-radius:999px;background:#eef2ff;color:#3730a3;font-size:0.8rem;font-weight:600;"><?= e($sv) ?></span>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <!-- Announcements & Camps -->
        <?php if ($announcements): ?>
          <div style="background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:24px;">
            <h2 style="font-size:1.15rem;color:#0f172a;margin:0 0 14px;"><i class="bi bi-megaphone-fill" style="color:#d97706;"></i> Wellness Camps &amp; Announcements</h2>
            <div style="display:grid;gap:12px;">
              <?php foreach ($announcements as $an): ?>
                <div style="border:1px solid #e2e8f0;border-radius:12px;padding:14px;background:#f8fafc;">
                  <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:4px;">
                    <strong style="color:#0f172a;"><?= e($an['title']) ?></strong>
                    <span style="font-size:0.74rem;padding:3px 9px;border-radius:999px;background:#fef3c7;color:#92400e;font-weight:700;"><?= e($an['category']) ?></span>
                  </div>
                  <p style="margin:0 0 6px;color:#475569;font-size:0.88rem;line-height:1.55;"><?= nl2br(e($an['body'])) ?></p>
                  <?php if (!empty($an['event_date'])): ?>
                    <small style="color:#0f766e;font-weight:700;"><i class="bi bi-calendar-event"></i> Date: <?= e(format_date($an['event_date'])) ?></small>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <!-- Doctors Roster -->
        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:24px;">
          <h2 style="font-size:1.15rem;color:#0f172a;margin:0 0 14px;"><i class="bi bi-person-badge-fill" style="color:#0f766e;"></i> Verified Specialists (<?= count($doctors) ?>)</h2>
          <?php if (!$doctors): ?>
            <p style="color:#64748b;margin:0;">No verified doctors are currently listed under this center.</p>
          <?php else: ?>
            <div style="display:grid;gap:12px;">
              <?php foreach ($doctors as $d): ?>
                <div style="border:1px solid #e2e8f0;border-radius:14px;padding:16px;display:flex;gap:14px;align-items:center;justify-content:space-between;flex-wrap:wrap;">
                  <div style="min-width:220px;flex:1;">
                    <div style="font-weight:700;color:#0f172a;font-size:1rem;">
                      <?= e($d['first_name'] . ' ' . $d['last_name']) ?>
                      <?php if ((int)$d['rating_count'] > 0): ?>
                        <span style="margin-left:6px;font-size:0.78rem;padding:2px 8px;border-radius:999px;background:#fef3c7;color:#92400e;font-weight:700;">★ <?= number_format((float)$d['rating'], 1) ?> (<?= (int)$d['rating_count'] ?>)</span>
                      <?php endif; ?>
                    </div>
                    <div style="font-size:0.84rem;color:#0f766e;font-weight:600;"><?= e($d['specialization'] ?: 'Licensed Psychologist') ?><?= !empty($d['qualification']) ? ' · ' . e($d['qualification']) : '' ?></div>
                    <div style="font-size:0.8rem;color:#64748b;margin-top:4px;">
                      <?php if (!empty($d['experience_years'])): ?><?= (int)$d['experience_years'] ?> yrs exp &middot; <?php endif; ?>
                      <?php if (!empty($d['availability'])): ?><i class="bi bi-clock"></i> <?= e($d['availability']) ?><?php endif; ?>
                    </div>
                  </div>
                  <a href="<?= e(url($loggedUser && $loggedUser['role'] === 'user' ? 'dashboard/userdash/appointments.php?psych=' . (int)$d['id'] : 'public/login.php')) ?>"
                     style="display:inline-flex;align-items:center;gap:6px;padding:9px 14px;border-radius:10px;background:#0f766e;color:#fff;font-weight:700;font-size:0.84rem;text-decoration:none;white-space:nowrap;">
                    <i class="bi bi-calendar2-check"></i> Book Session
                  </a>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Right Sidebar: Contact Info & Inquiry Form -->
      <div style="display:grid;gap:20px;">
        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:22px;">
          <h3 style="font-size:1.05rem;color:#0f172a;margin:0 0 12px;"><i class="bi bi-building"></i> Center Details</h3>
          <div style="display:grid;gap:10px;font-size:0.88rem;color:#334155;">
            <?php if (!empty($org['location'])): ?><div><i class="bi bi-geo-alt-fill" style="color:#4f46e5;"></i> <?= e($org['location']) ?></div><?php endif; ?>
            <?php if (!empty($org['operating_hours'])): ?><div><i class="bi bi-clock-fill" style="color:#0f766e;"></i> <?= e($org['operating_hours']) ?></div><?php endif; ?>
            <?php if (!empty($org['contact_phone'])): ?><div><i class="bi bi-telephone" style="color:#4f46e5;"></i> <?= e($org['contact_phone']) ?></div><?php endif; ?>
            <?php if (!empty($org['contact_email'])): ?><div><i class="bi bi-envelope" style="color:#4f46e5;"></i> <?= e($org['contact_email']) ?></div><?php endif; ?>
            <?php if ($safeWeb !== null): ?><div><i class="bi bi-globe" style="color:#4f46e5;"></i> <a href="<?= e($safeWeb) ?>" target="_blank" rel="noopener noreferrer" style="color:#4f46e5;font-weight:600;"><?= e($safeWeb) ?></a></div><?php endif; ?>
          </div>
        </div>

        <div id="contact-org" style="background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:22px;">
          <h3 style="font-size:1.05rem;color:#0f172a;margin:0 0 6px;"><i class="bi bi-chat-square-heart-fill" style="color:#4f46e5;"></i> Message This Center</h3>
          <p style="font-size:0.82rem;color:#64748b;margin:0 0 14px;">Ask about services, camps, timings, or support. You can stay completely anonymous.</p>
          <form method="POST" style="display:grid;gap:11px;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="inquiry">
            <input type="text" name="website_url_hp" value="" tabindex="-1" autocomplete="off" style="display:none;" aria-hidden="true">
            <label style="display:flex;align-items:center;gap:8px;font-size:0.84rem;color:#334155;font-weight:600;">
              <input type="checkbox" name="is_anonymous" value="1" <?= $loggedUser ? '' : 'checked' ?>> Send Anonymously (hide my name &amp; email)
            </label>
            <input type="text" name="sender_name" placeholder="Your Name (optional if anonymous)" value="<?= $loggedUser ? e($loggedUser['first_name'] . ' ' . $loggedUser['last_name']) : '' ?>" style="padding:10px 12px;border:1px solid #cbd5e1;border-radius:10px;font-size:0.9rem;">
            <input type="email" name="sender_email" placeholder="Your Email (optional for reply)" value="<?= $loggedUser ? e($loggedUser['email']) : '' ?>" style="padding:10px 12px;border:1px solid #cbd5e1;border-radius:10px;font-size:0.9rem;">
            <input type="text" name="subject" placeholder="Subject *" required maxlength="180" style="padding:10px 12px;border:1px solid #cbd5e1;border-radius:10px;font-size:0.9rem;">
            <textarea name="message" rows="4" placeholder="Write your question or request (min 10 chars) *" required maxlength="2000" style="padding:10px 12px;border:1px solid #cbd5e1;border-radius:10px;font-size:0.9rem;resize:vertical;"></textarea>
            <button type="submit" style="padding:11px;border-radius:10px;border:none;background:#4f46e5;color:#fff;font-weight:700;cursor:pointer;">Send Confidential Inquiry</button>
          </form>
        </div>
      </div>
    </div>
  </div>
</section>
<style>@media(max-width:900px){section > div > div[style*="grid-template-columns:1.45fr"]{grid-template-columns:1fr !important;}}</style>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
