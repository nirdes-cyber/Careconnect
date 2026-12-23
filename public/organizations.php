<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$pdo = db();

$type = trim((string)($_GET['type'] ?? ''));
$allowedTypes = ['hospital', 'clinic', 'school', 'government', 'ngo', 'other'];
if (!in_array($type, $allowedTypes, true)) {
    $type = '';
}
$q = trim((string)($_GET['q'] ?? ''));

$sql = "SELECT o.*,
          (SELECT COUNT(*) FROM users u WHERE u.organization_id = o.id AND u.role = 'psychologist' AND u.status = 'active' AND u.verification_status = 'verified') AS doctor_count,
          (SELECT COUNT(*) FROM org_announcements a WHERE a.organization_id = o.id AND a.status = 'published') AS announcement_count
        FROM organizations o
        WHERE o.status = 'active' AND o.is_public = 1";
$params = [];
if ($type !== '') {
    $sql .= ' AND o.org_type = ?';
    $params[] = $type;
}
if ($q !== '') {
    $sql .= ' AND (o.name LIKE ? OR o.location LIKE ? OR o.services LIKE ? OR o.org_code LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
$sql .= ' ORDER BY doctor_count DESC, o.name ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orgs = $stmt->fetchAll();

$pageTitle = 'Partner Wellness Centers';
$activeNav = 'organizations';
require __DIR__ . '/../includes/layouts/public_header.php';
?>
<section style="padding:125px 20px 64px;background:#f8fafc;min-height:calc(100vh - 200px);">
  <div style="max-width:1180px;margin:0 auto;">
    <div style="text-align:center;max-width:700px;margin:0 auto 30px;">
      <span style="display:inline-flex;align-items:center;gap:6px;padding:6px 14px;border-radius:999px;background:#eef2ff;color:#4f46e5;font-size:0.78rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;margin-bottom:12px;">
        <i class="bi bi-patch-check-fill"></i> Verified Partner Network
      </span>
      <h1 style="font-size:clamp(1.85rem,3.4vw,2.6rem);color:#0f172a;margin:0 0 10px;font-weight:800;">Partner Hospitals, Clinics &amp; Centers</h1>
      <p style="color:#475569;font-size:1rem;line-height:1.65;margin:0;">Discover verified mental health organizations connected to CareConnect. Browse their licensed specialists, wellness camps, and contact them confidentially.</p>
    </div>

    <form method="GET" style="background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:16px;display:flex;gap:12px;flex-wrap:wrap;align-items:center;margin-bottom:26px;">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search by hospital, clinic, city, or service..." style="flex:1;min-width:220px;padding:10px 14px;border:1px solid #cbd5e1;border-radius:10px;font-size:0.94rem;">
      <select name="type" style="padding:10px 14px;border:1px solid #cbd5e1;border-radius:10px;font-size:0.94rem;background:#fff;">
        <option value="">All Center Types</option>
        <?php foreach ($allowedTypes as $tOpt): ?>
          <option value="<?= e($tOpt) ?>" <?= $type === $tOpt ? 'selected' : '' ?>><?= e(ucfirst($tOpt)) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" style="padding:10px 20px;border-radius:10px;border:none;background:#4f46e5;color:#fff;font-weight:700;cursor:pointer;">Search</button>
      <?php if ($q !== '' || $type !== ''): ?>
        <a href="<?= e(url('public/organizations.php')) ?>" style="padding:10px 16px;border-radius:10px;border:1px solid #cbd5e1;color:#334155;font-weight:600;text-decoration:none;">Clear</a>
      <?php endif; ?>
    </form>

    <?php if (!$orgs): ?>
      <div style="background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:48px 24px;text-align:center;">
        <i class="bi bi-buildings" style="font-size:2.4rem;color:#94a3b8;"></i>
        <h3 style="margin:10px 0 6px;color:#0f172a;">No matching organizations found</h3>
        <p style="color:#64748b;margin:0;">Try clearing your filters or check back soon as new verified partner centers join CareConnect.</p>
      </div>
    <?php else: ?>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(330px,1fr));gap:18px;">
        <?php foreach ($orgs as $o):
          $serviceList = array_filter(array_map('trim', explode(',', (string)($o['services'] ?? ''))));
          $init = mb_strtoupper(mb_substr((string)$o['name'], 0, 2));
        ?>
          <article style="background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:22px;display:flex;flex-direction:column;gap:14px;">
            <div style="display:flex;align-items:center;gap:14px;">
              <?php if (!empty($o['logo_path']) && is_file(APP_ROOT . '/' . ltrim((string)$o['logo_path'], '/'))): ?>
                <img src="<?= e(url('public/org-logo.php?code=' . rawurlencode($o['org_code']))) ?>" alt="<?= e($o['name']) ?>" style="width:54px;height:54px;border-radius:14px;object-fit:cover;border:1px solid #e2e8f0;flex-shrink:0;">
              <?php else: ?>
                <div style="width:54px;height:54px;border-radius:14px;background:#eef2ff;color:#4f46e5;font-weight:800;font-size:1.1rem;display:flex;align-items:center;justify-content:center;flex-shrink:0;"><?= e($init) ?></div>
              <?php endif; ?>
              <div style="min-width:0;">
                <span style="display:inline-flex;align-items:center;gap:4px;font-size:0.74rem;font-weight:700;color:#0f766e;text-transform:uppercase;letter-spacing:.04em;">
                  <i class="bi bi-patch-check-fill"></i> <?= e(ucfirst($o['org_type'])) ?> &middot; Verified
                </span>
                <h2 style="font-size:1.15rem;color:#0f172a;margin:2px 0 0;line-height:1.3;"><?= e($o['name']) ?></h2>
              </div>
            </div>

            <?php if (!empty($o['tagline'])): ?>
              <p style="font-size:0.9rem;color:#475569;margin:0;line-height:1.55;"><?= e($o['tagline']) ?></p>
            <?php endif; ?>

            <div style="display:grid;gap:6px;font-size:0.84rem;color:#475569;">
              <?php if (!empty($o['location'])): ?><div><i class="bi bi-geo-alt-fill" style="color:#4f46e5;"></i> <?= e($o['location']) ?></div><?php endif; ?>
              <?php if (!empty($o['operating_hours'])): ?><div><i class="bi bi-clock-fill" style="color:#0f766e;"></i> <?= e($o['operating_hours']) ?></div><?php endif; ?>
              <div><i class="bi bi-person-badge-fill" style="color:#4f46e5;"></i> <strong><?= (int)$o['doctor_count'] ?></strong> verified specialist<?= (int)$o['doctor_count'] === 1 ? '' : 's' ?>
                <?php if ((int)$o['announcement_count'] > 0): ?> &middot; <span style="color:#b45309;font-weight:600;"><?= (int)$o['announcement_count'] ?> active update<?= (int)$o['announcement_count'] === 1 ? '' : 's' ?></span><?php endif; ?>
              </div>
            </div>

            <?php if ($serviceList): ?>
              <div style="display:flex;gap:6px;flex-wrap:wrap;">
                <?php foreach (array_slice($serviceList, 0, 4) as $sv): ?>
                  <span style="padding:4px 10px;border-radius:999px;background:#f1f5f9;color:#334155;font-size:0.75rem;font-weight:600;"><?= e($sv) ?></span>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <div style="margin-top:auto;padding-top:6px;">
              <a href="<?= e(url('public/organization.php?code=' . rawurlencode($o['org_code']))) ?>" style="display:inline-flex;align-items:center;gap:6px;padding:10px 16px;border-radius:10px;background:#4f46e5;color:#fff;font-weight:700;font-size:0.88rem;text-decoration:none;">
                View Profile &amp; Doctors <i class="bi bi-arrow-right"></i>
              </a>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
