<?php
declare(strict_types=1);
$user = $user ?? current_user() ?? ['id' => 0, 'first_name' => 'Org', 'last_name' => 'Admin', 'avatar_path' => null, 'organization_id' => 0];
$org = $org ?? null;
$pageTitle = $pageTitle ?? 'Organization Portal';
$activeNav = $activeNav ?? 'dashboard';
$avatar = avatar_url($user, 96);
$openInqBadge = 0;
$pendingApptOrgBadge = 0;
if ($org && !empty($org['id'])) {
    $iqStmt = db()->prepare("SELECT COUNT(*) FROM org_inquiries WHERE organization_id = ? AND status = 'new'");
    $iqStmt->execute([(int)$org['id']]);
    $openInqBadge = (int)$iqStmt->fetchColumn();

    $apOrgStmt = db()->prepare("SELECT COUNT(*) FROM appointments a JOIN users u ON u.id = a.psychologist_id WHERE u.organization_id = ? AND a.status = 'pending'");
    $apOrgStmt->execute([(int)$org['id']]);
    $pendingApptOrgBadge = (int)$apOrgStmt->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | CareConnect Organization</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= e(asset('css/admin/admin-dashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/admin/admin-responsive.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/careconnect-app.css')) ?>?v=6.1">
    <link rel="stylesheet" href="<?= e(asset('css/careconnect-ui-v2.css')) ?>?v=5.0">
    <link rel="icon" href="<?= e(url('favicon.ico')) ?>?v=6.2" sizes="any">
    <link rel="icon" href="<?= e(asset('image/favicon-32.png')) ?>?v=6.2" type="image/png" sizes="32x32">
    <link rel="icon" href="<?= e(asset('image/favicon-192.png')) ?>?v=6.2" type="image/png" sizes="192x192">
    <link rel="shortcut icon" href="<?= e(url('favicon.ico')) ?>?v=6.2" type="image/x-icon">
    <link rel="apple-touch-icon" href="<?= e(asset('image/favicon-192.png')) ?>?v=6.2">
    <link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>">
    <meta name="theme-color" content="#0f766e">
</head>
<body class="has-sidebar">
<script>try{if(localStorage.getItem('careconnect-sidebar-collapsed')==='1'&&window.innerWidth>1024){document.body.classList.add('sidebar-collapsed');}if(localStorage.getItem('careconnect-theme')==='dark'){document.body.classList.add('dark-mode');}}catch(e){}</script>

    <aside class="cc-sidebar" id="mobileSidebar" aria-label="Organization navigation">
        <div class="cc-sb-header">
            <a href="<?= e(url('org/org-dashboard.php')) ?>" class="cc-sb-brand">
                <img src="<?= e(asset('image/logo.png')) ?>" alt="CareConnect">
                <span class="cc-sb-brand-text">CareConnect <span class="portal-pill psych">Org Admin</span></span>
            </a>
            <button type="button" class="cc-sb-toggle" id="sidebarToggleBtn" title="Collapse sidebar (Ctrl+B)" aria-label="Toggle sidebar">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>
            <button type="button" class="cc-sb-close" id="mobileSidebarClose" aria-label="Close menu"><i class="bi bi-x-lg"></i></button>
        </div>

        <nav class="cc-sb-nav">
            <span class="cc-sb-section"><?= e($org ? mb_strimwidth($org['name'], 0, 22, '…') : 'Organization') ?></span>
            <a href="<?= e(url('org/org-dashboard.php')) ?>" class="cc-sb-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>" data-tooltip="<?= e(t('Dashboard')) ?>">
                <i class="bi bi-grid-1x2-fill"></i><span class="cc-sb-label"><?= e(t('Dashboard')) ?></span>
            </a>
            <a href="<?= e(url('org/org-doctors.php')) ?>" class="cc-sb-link <?= $activeNav === 'doctors' ? 'active' : '' ?>" data-tooltip="Doctors &amp; Access">
                <i class="bi bi-person-badge-fill"></i><span class="cc-sb-label">Doctors &amp; Access</span>
            </a>
            <a href="<?= e(url('org/org-appointments.php')) ?>" class="cc-sb-link <?= $activeNav === 'appointments' ? 'active' : '' ?>" data-tooltip="<?= e(t('Appointments')) ?>">
                <i class="bi bi-calendar2-week-fill"></i><span class="cc-sb-label"><?= e(t('Appointments')) ?></span>
                <?php if ($pendingApptOrgBadge > 0): ?><span class="cc-sb-badge warn"><?= $pendingApptOrgBadge ?></span><?php endif; ?>
            </a>
            <a href="<?= e(url('org/org-inquiries.php')) ?>" class="cc-sb-link <?= $activeNav === 'inquiries' ? 'active' : '' ?>" data-tooltip="<?= e(t('Inquiries')) ?>">
                <i class="bi bi-chat-square-dots-fill"></i><span class="cc-sb-label"><?= e(t('Inquiries')) ?></span>
                <?php if ($openInqBadge > 0): ?><span class="cc-sb-badge"><?= $openInqBadge ?></span><?php endif; ?>
            </a>
            <a href="<?= e(url('org/org-announcements.php')) ?>" class="cc-sb-link <?= $activeNav === 'announcements' ? 'active' : '' ?>" data-tooltip="<?= e(t('Announcements')) ?>">
                <i class="bi bi-megaphone-fill"></i><span class="cc-sb-label"><?= e(t('Announcements')) ?></span>
            </a>
            <a href="<?= e(url('org/org-activity.php')) ?>" class="cc-sb-link <?= $activeNav === 'activity' ? 'active' : '' ?>" data-tooltip="Access Logs">
                <i class="bi bi-clock-history"></i><span class="cc-sb-label">Access Logs</span>
            </a>

            <span class="cc-sb-section"><?= e(t('Account')) ?></span>
            <a href="<?= e(url('org/org-profile.php')) ?>" class="cc-sb-link <?= $activeNav === 'profile' ? 'active' : '' ?>" data-tooltip="<?= e(t('Org Profile')) ?>">
                <i class="bi bi-building-gear"></i><span class="cc-sb-label"><?= e(t('Org Profile')) ?> &amp; 2FA</span>
            </a>
            <?php if ($org && !empty($org['org_code'])): ?>
                <a href="<?= e(url('public/organization.php?code=' . rawurlencode($org['org_code']))) ?>" target="_blank" rel="noopener" class="cc-sb-link" data-tooltip="<?= e(t('Public Page')) ?>">
                    <i class="bi bi-box-arrow-up-right"></i><span class="cc-sb-label"><?= e(t('Public Page')) ?></span>
                </a>
            <?php endif; ?>
            <a href="<?= e(url('public/logout.php')) ?>" class="cc-sb-link logout" data-tooltip="<?= e(t('Logout')) ?>">
                <i class="bi bi-box-arrow-right"></i><span class="cc-sb-label"><?= e(t('Logout')) ?></span>
            </a>
        </nav>

        <div class="cc-sb-shortcut">
            <span><?= e(t('Toggle sidebar')) ?></span>
            <span class="cc-kbd">Ctrl + B</span>
        </div>

        <div class="cc-sb-footer">
            <img src="<?= e($avatar) ?>" alt="Org Admin">
            <div class="cc-sb-footer-info">
                <h4><?= e($user['first_name'] . ' ' . $user['last_name']) ?></h4>
                <span><?= e($org ? ucfirst($org['org_type']) . ' Admin' : 'Org Admin') ?></span>
            </div>
        </div>
    </aside>
    <div class="mobile-overlay" id="mobileOverlay"></div>

    <nav class="top-nav">
        <div class="nav-container">
            <div class="nav-left">
                <button class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Open menu"><i class="bi bi-list"></i></button>
                <a href="<?= e(url('org/org-dashboard.php')) ?>" class="cc-topbar-mobile-brand">
                    <img src="<?= e(asset('image/logo.png')) ?>" alt="CareConnect">
                    <span>CareConnect</span>
                </a>
                <span class="cc-topbar-title"><?= e($pageTitle) ?></span>
            </div>
            <div class="nav-right">
                <button class="nav-theme" id="navThemeBtn" title="Toggle theme"><i class="bi bi-moon"></i></button>
                <div class="nav-profile">
                    <button class="nav-profile-btn" id="navProfileBtn">
                        <img src="<?= e($avatar) ?>" alt="Org Admin">
                        <span><?= e($user['first_name']) ?></span>
                        <i class="bi bi-chevron-down"></i>
                    </button>
                    <div class="nav-dropdown" id="navDropdown">
                        <a href="<?= e(url('org/org-profile.php')) ?>"><i class="bi bi-building-gear"></i> Org Profile &amp; 2FA</a>
                        <a href="<?= e(url('public/logout.php')) ?>"><i class="bi bi-box-arrow-right"></i> Logout</a>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <main class="main-content">
        <?= render_flashes() ?>
