<?php
declare(strict_types=1);
$user = $user ?? ($admin ?? current_user() ?? ['id' => 0, 'first_name' => 'Admin', 'last_name' => '', 'avatar_path' => null]);
$pageTitle = $pageTitle ?? 'Admin Dashboard';
$activeNav = $activeNav ?? 'dashboard';
$extraCss = $extraCss ?? [];
$avatar = avatar_url($user, 96);
$openReportsCount = (int)db()->query("SELECT COUNT(*) FROM reports WHERE status = 'open'")->fetchColumn();
$pendingPsychCount = (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'psychologist' AND verification_status = 'pending'")->fetchColumn();
$pendingOrgCount = (int)db()->query("SELECT COUNT(*) FROM organizations WHERE status = 'pending'")->fetchColumn();
$pendingUserHeaderCount = (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'user' AND verification_status = 'pending'")->fetchColumn();
$watchlistCount = count(cc_get_wellness_watchlist(14));
$adminUnreadNotifs = unread_notification_count((int)$user['id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | CareConnect Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= e(asset('css/admin/admin-dashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/admin/admin-responsive.css')) ?>">
    <?php foreach ($extraCss as $css): ?>
        <link rel="stylesheet" href="<?= e(asset($css)) ?>">
    <?php endforeach; ?>
    <link rel="stylesheet" href="<?= e(asset('css/careconnect-app.css')) ?>?v=6.1">
    <link rel="stylesheet" href="<?= e(asset('css/careconnect-ui-v2.css')) ?>?v=6.4">
    <link rel="icon" href="<?= e(url('favicon.ico')) ?>?v=6.2" sizes="any">
    <link rel="icon" href="<?= e(asset('image/favicon-32.png')) ?>?v=6.2" type="image/png" sizes="32x32">
    <link rel="icon" href="<?= e(asset('image/favicon-192.png')) ?>?v=6.2" type="image/png" sizes="192x192">
    <link rel="shortcut icon" href="<?= e(url('favicon.ico')) ?>?v=6.2" type="image/x-icon">
    <link rel="apple-touch-icon" href="<?= e(asset('image/favicon-192.png')) ?>?v=6.2">
    <link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>">
    <meta name="theme-color" content="#312e81">
</head>
<body class="has-sidebar">
<script>try{if(localStorage.getItem('careconnect-sidebar-collapsed')==='1'&&window.innerWidth>1024){document.body.classList.add('sidebar-collapsed');}if(localStorage.getItem('careconnect-theme')==='dark'){document.body.classList.add('dark-mode');}}catch(e){}</script>

    <!-- Collapsible Left Sidebar (Desktop icon-only via Ctrl+B / Mobile slide-over drawer) -->
    <aside class="cc-sidebar" id="mobileSidebar" aria-label="Admin navigation">
        <div class="cc-sb-header">
            <a href="<?= e(url('admin/admin-dashboard.php')) ?>" class="cc-sb-brand">
                <img src="<?= e(asset('image/logo.png')) ?>" alt="CareConnect">
                <span class="cc-sb-brand-text">CareConnect <span class="portal-pill admin">Admin</span></span>
            </a>
            <button type="button" class="cc-sb-toggle" id="sidebarToggleBtn" title="Collapse sidebar (Ctrl+B)" aria-label="Toggle sidebar">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>
            <button type="button" class="cc-sb-close" id="mobileSidebarClose" aria-label="Close menu"><i class="bi bi-x-lg"></i></button>
        </div>

        <nav class="cc-sb-nav">
            <span class="cc-sb-section"><?= e(t('Management')) ?></span>
            <a href="<?= e(url('admin/admin-dashboard.php')) ?>" class="cc-sb-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>" data-tooltip="<?= e(t('Dashboard')) ?>">
                <i class="bi bi-grid-1x2-fill"></i><span class="cc-sb-label"><?= e(t('Dashboard')) ?></span>
            </a>
            <a href="<?= e(url('admin/admin-organizations.php')) ?>" class="cc-sb-link <?= $activeNav === 'organizations' ? 'active' : '' ?>" data-tooltip="<?= e(t('Organizations')) ?>">
                <i class="bi bi-buildings-fill"></i><span class="cc-sb-label"><?= e(t('Organizations')) ?></span>
                <?php if ($pendingOrgCount > 0): ?><span class="cc-sb-badge warn"><?= $pendingOrgCount ?></span><?php endif; ?>
            </a>
            <a href="<?= e(url('admin/admin-watchlist.php')) ?>" class="cc-sb-link <?= $activeNav === 'watchlist' ? 'active' : '' ?>" data-tooltip="<?= e(t('Watchlist')) ?>">
                <i class="bi bi-heart-pulse-fill"></i><span class="cc-sb-label"><?= e(t('Watchlist')) ?></span>
                <?php if ($watchlistCount > 0): ?><span class="cc-sb-badge"><?= $watchlistCount ?></span><?php endif; ?>
            </a>
            <a href="<?= e(url('admin/admin-users.php')) ?>" class="cc-sb-link <?= $activeNav === 'users' ? 'active' : '' ?>" data-tooltip="<?= e(t('Users')) ?>">
                <i class="bi bi-people-fill"></i><span class="cc-sb-label"><?= e(t('Users')) ?></span>
                <?php if ($pendingUserHeaderCount > 0): ?><span class="cc-sb-badge warn"><?= $pendingUserHeaderCount ?></span><?php endif; ?>
            </a>
            <a href="<?= e(url('admin/admin-psychologists.php')) ?>" class="cc-sb-link <?= $activeNav === 'psychologists' ? 'active' : '' ?>" data-tooltip="<?= e(t('Psychologists')) ?>">
                <i class="bi bi-person-badge-fill"></i><span class="cc-sb-label"><?= e(t('Psychologists')) ?></span>
                <?php if ($pendingPsychCount > 0): ?><span class="cc-sb-badge warn"><?= $pendingPsychCount ?></span><?php endif; ?>
            </a>
            <a href="<?= e(url('admin/admin-posts.php')) ?>" class="cc-sb-link <?= $activeNav === 'posts' ? 'active' : '' ?>" data-tooltip="<?= e(t('Posts & Moderation')) ?>">
                <i class="bi bi-shield-exclamation"></i><span class="cc-sb-label"><?= e(t('Posts & Moderation')) ?></span>
                <?php if ($openReportsCount > 0): ?><span class="cc-sb-badge"><?= $openReportsCount ?></span><?php endif; ?>
            </a>
            <a href="<?= e(url('admin/admin-reports.php')) ?>" class="cc-sb-link <?= $activeNav === 'reports' ? 'active' : '' ?>" data-tooltip="<?= e(t('Reports')) ?>">
                <i class="bi bi-bar-chart-fill"></i><span class="cc-sb-label"><?= e(t('Reports')) ?></span>
            </a>
            <a href="<?= e(url('admin/admin-notifications.php')) ?>" class="cc-sb-link <?= $activeNav === 'notifications' ? 'active' : '' ?>" data-tooltip="<?= e(t('Notifications')) ?>">
                <i class="bi bi-bell-fill"></i><span class="cc-sb-label"><?= e(t('Notifications')) ?></span>
                <?php if ($adminUnreadNotifs > 0): ?><span class="cc-sb-badge"><?= $adminUnreadNotifs ?></span><?php endif; ?>
            </a>

            <span class="cc-sb-section"><?= e(t('System')) ?></span>
            <a href="<?= e(url('admin/admin-settings.php')) ?>" class="cc-sb-link <?= $activeNav === 'settings' ? 'active' : '' ?>" data-tooltip="<?= e(t('Settings')) ?>">
                <i class="bi bi-gear-fill"></i><span class="cc-sb-label"><?= e(t('Settings')) ?></span>
            </a>
            <a href="<?= e(url('public/logout.php')) ?>" class="cc-sb-link logout" data-tooltip="<?= e(t('Logout')) ?>">
                <i class="bi bi-box-arrow-right"></i><span class="cc-sb-label"><?= e(t('Logout')) ?></span>
            </a>
        </nav>

        <div class="cc-sb-shortcut">
            <span>Toggle sidebar</span>
            <span class="cc-kbd">Ctrl + B</span>
        </div>

        <div class="cc-sb-footer">
            <img src="<?= e($avatar) ?>" alt="Admin">
            <div class="cc-sb-footer-info">
                <h4><?= e($user['first_name'] . ' ' . $user['last_name']) ?></h4>
                <span>Administrator</span>
            </div>
        </div>
    </aside>
    <div class="mobile-overlay" id="mobileOverlay"></div>

    <!-- Slim Top Bar -->
    <nav class="top-nav">
        <div class="nav-container">
            <div class="nav-left">
                <button class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Open menu"><i class="bi bi-list"></i></button>
                <a href="<?= e(url('admin/admin-dashboard.php')) ?>" class="cc-topbar-mobile-brand">
                    <img src="<?= e(asset('image/logo.png')) ?>" alt="CareConnect">
                    <span>CareConnect</span>
                </a>
                <span class="cc-topbar-title"><?= e($pageTitle) ?></span>
            </div>
            <div class="nav-right">
                <a href="<?= e(url('admin/admin-notifications.php')) ?>" class="nav-theme" title="Notifications" style="position:relative;text-decoration:none;">
                    <i class="bi bi-bell"></i>
                    <?php if ($adminUnreadNotifs > 0): ?><span class="nav-badge" style="position:absolute;top:-5px;right:-6px;margin:0;"><?= $adminUnreadNotifs ?></span><?php endif; ?>
                </a>
                <button class="nav-theme" id="navThemeBtn" title="Toggle theme"><i class="bi bi-moon"></i></button>
                <div class="nav-profile">
                    <button class="nav-profile-btn" id="navProfileBtn">
                        <img src="<?= e($avatar) ?>" alt="Admin">
                        <span><?= e($user['first_name']) ?></span>
                        <i class="bi bi-chevron-down"></i>
                    </button>
                    <div class="nav-dropdown" id="navDropdown">
                        <a href="<?= e(url('admin/admin-settings.php')) ?>"><i class="bi bi-gear"></i> Settings</a>
                        <a href="<?= e(url('public/logout.php')) ?>"><i class="bi bi-box-arrow-right"></i> Logout</a>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <main class="main-content">
        <?= render_flashes() ?>
