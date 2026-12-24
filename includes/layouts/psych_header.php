<?php
declare(strict_types=1);
$user = $user ?? current_user() ?? ['id' => 0, 'first_name' => 'Doctor', 'last_name' => '', 'avatar_path' => null, 'specialization' => '', 'verification_status' => 'pending'];
$pageTitle = $pageTitle ?? 'Psychologist Dashboard';
$activeNav = $activeNav ?? 'dashboard';
$extraCss = $extraCss ?? [];
$bodyClass = $bodyClass ?? '';
$avatar = avatar_url($user, 96);
$newPostsBadge = ($user['verification_status'] === 'verified')
    ? (int)db()->query("SELECT COUNT(*) FROM posts WHERE status = 'new'")->fetchColumn()
    : 0;
$unreadCount = unread_notification_count((int)$user['id']);
$unreadChatCount = unread_chat_message_count((int)$user['id'], 'psychologist');
$pendingApptBadge = 0;
$stmtPa = db()->prepare("SELECT COUNT(*) FROM appointments WHERE psychologist_id = ? AND status = 'pending'");
$stmtPa->execute([(int)$user['id']]);
$pendingApptBadge = (int)$stmtPa->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | CareConnect</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= e(asset('css/psychologist/psychologist-dashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/psychologist/psychologist-responsive.css')) ?>">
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
    <meta name="theme-color" content="#0f766e">
</head>
<body class="has-sidebar<?= $bodyClass !== '' ? ' ' . e($bodyClass) : '' ?>">
<script>try{if(localStorage.getItem('careconnect-sidebar-collapsed')==='1'&&window.innerWidth>1024){document.body.classList.add('sidebar-collapsed');}if(localStorage.getItem('careconnect-theme')==='dark'){document.body.classList.add('dark-mode');}}catch(e){}</script>

    <!-- Collapsible Left Sidebar (Desktop icon-only via Ctrl+B / Mobile slide-over drawer) -->
    <aside class="cc-sidebar" id="mobileSidebar" aria-label="Doctor navigation">
        <div class="cc-sb-header">
            <a href="<?= e(url('psychologist/psychologist-dashboard.php')) ?>" class="cc-sb-brand">
                <img src="<?= e(asset('image/logo.png')) ?>" alt="CareConnect">
                <span class="cc-sb-brand-text">CareConnect <span class="portal-pill psych">Doctor</span></span>
            </a>
            <button type="button" class="cc-sb-toggle" id="sidebarToggleBtn" title="Collapse sidebar (Ctrl+B)" aria-label="Toggle sidebar">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>
            <button type="button" class="cc-sb-close" id="mobileSidebarClose" aria-label="Close menu"><i class="bi bi-x-lg"></i></button>
        </div>

        <nav class="cc-sb-nav">
            <span class="cc-sb-section"><?= e(t('Clinical Portal')) ?></span>
            <a href="<?= e(url('psychologist/psychologist-dashboard.php')) ?>" class="cc-sb-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>" data-tooltip="<?= e(t('Dashboard')) ?>">
                <i class="bi bi-grid-1x2-fill"></i><span class="cc-sb-label"><?= e(t('Dashboard')) ?></span>
            </a>
            <a href="<?= e(url('psychologist/psychologist-posts.php')) ?>" class="cc-sb-link <?= $activeNav === 'posts' ? 'active' : '' ?>" data-tooltip="<?= e(t('Anonymous Posts')) ?>">
                <i class="bi bi-journal-text"></i><span class="cc-sb-label"><?= e(t('Anonymous Posts')) ?></span>
                <?php if ($newPostsBadge > 0): ?><span class="cc-sb-badge"><?= $newPostsBadge ?></span><?php endif; ?>
            </a>
            <a href="<?= e(url('psychologist/psychologist-replies.php')) ?>" class="cc-sb-link <?= $activeNav === 'replies' ? 'active' : '' ?>" data-tooltip="<?= e(t('My Replies')) ?>">
                <i class="bi bi-chat-left-heart-fill"></i><span class="cc-sb-label"><?= e(t('My Replies')) ?></span>
            </a>
            <a href="<?= e(url('psychologist/messages.php')) ?>" class="cc-sb-link <?= $activeNav === 'messages' ? 'active' : '' ?>" data-tooltip="<?= e(t('Messages')) ?>">
                <i class="bi bi-chat-dots-fill"></i><span class="cc-sb-label"><?= e(t('Messages')) ?></span>
                <?php if ($unreadChatCount > 0): ?><span class="cc-sb-badge"><?= $unreadChatCount ?></span><?php endif; ?>
            </a>
            <a href="<?= e(url('psychologist/psychologist-appointments.php')) ?>" class="cc-sb-link <?= $activeNav === 'appointments' ? 'active' : '' ?>" data-tooltip="<?= e(t('Appointments')) ?>">
                <i class="bi bi-calendar2-check-fill"></i><span class="cc-sb-label"><?= e(t('Appointments')) ?></span>
                <?php if ($pendingApptBadge > 0): ?><span class="cc-sb-badge warn"><?= $pendingApptBadge ?></span><?php endif; ?>
            </a>
            <a href="<?= e(url('psychologist/reports.php')) ?>" class="cc-sb-link <?= $activeNav === 'reports' ? 'active' : '' ?>" data-tooltip="<?= e(t('Patient Reports')) ?>">
                <i class="bi bi-file-earmark-medical-fill"></i><span class="cc-sb-label"><?= e(t('Patient Reports')) ?></span>
            </a>
            <a href="<?= e(url('psychologist/earnings.php')) ?>" class="cc-sb-link <?= $activeNav === 'earnings' ? 'active' : '' ?>" data-tooltip="<?= e(t('Earnings')) ?>">
                <i class="bi bi-cash-stack"></i><span class="cc-sb-label"><?= e(t('Earnings')) ?></span>
            </a>
            <a href="<?= e(url('psychologist/psychologist-notifications.php')) ?>" class="cc-sb-link <?= $activeNav === 'notifications' ? 'active' : '' ?>" data-tooltip="<?= e(t('Notifications')) ?>">
                <i class="bi bi-bell-fill"></i><span class="cc-sb-label"><?= e(t('Notifications')) ?></span>
                <?php if ($unreadCount > 0): ?><span class="cc-sb-badge"><?= $unreadCount ?></span><?php endif; ?>
            </a>

            <span class="cc-sb-section"><?= e(t('Account')) ?></span>
            <a href="<?= e(url('psychologist/psychologist-profile.php')) ?>" class="cc-sb-link <?= $activeNav === 'profile' ? 'active' : '' ?>" data-tooltip="<?= e(t('Profile')) ?>">
                <i class="bi bi-person-badge-fill"></i><span class="cc-sb-label"><?= e(t('Profile')) ?></span>
            </a>
            <a href="<?= e(url('psychologist/psychologist-settings.php')) ?>" class="cc-sb-link <?= $activeNav === 'settings' ? 'active' : '' ?>" data-tooltip="<?= e(t('Settings')) ?>">
                <i class="bi bi-gear"></i><span class="cc-sb-label"><?= e(t('Settings')) ?></span>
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
            <img src="<?= e($avatar) ?>" alt="<?= e($user['first_name']) ?>">
            <div class="cc-sb-footer-info">
                <h4><?= e($user['first_name'] . ' ' . $user['last_name']) ?></h4>
                <span><?= e($user['specialization'] ?: 'Psychologist') ?></span>
            </div>
        </div>
    </aside>
    <div class="mobile-overlay" id="mobileOverlay"></div>

    <!-- Slim Top Bar -->
    <nav class="top-nav">
        <div class="nav-container">
            <div class="nav-left">
                <button class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Open menu"><i class="bi bi-list"></i></button>
                <a href="<?= e(url('psychologist/psychologist-dashboard.php')) ?>" class="cc-topbar-mobile-brand">
                    <img src="<?= e(asset('image/logo.png')) ?>" alt="CareConnect">
                    <span>CareConnect</span>
                </a>
                <span class="cc-topbar-title"><?= e($pageTitle) ?></span>
            </div>
            <div class="nav-right">
                <a href="<?= e(url('psychologist/psychologist-notifications.php')) ?>" class="nav-theme" title="Notifications" style="position:relative;text-decoration:none;">
                    <i class="bi bi-bell"></i>
                    <?php if ($unreadCount > 0): ?><span class="nav-badge" style="position:absolute;top:-5px;right:-6px;margin:0;"><?= $unreadCount ?></span><?php endif; ?>
                </a>
                <button class="nav-theme" id="navThemeBtn" title="Toggle theme"><i class="bi bi-moon"></i></button>
                <div class="nav-profile">
                    <button class="nav-profile-btn" id="navProfileBtn">
                        <img src="<?= e($avatar) ?>" alt="<?= e($user['first_name']) ?>">
                        <span><?= e($user['first_name']) ?></span>
                        <i class="bi bi-chevron-down"></i>
                    </button>
                    <div class="nav-dropdown" id="navDropdown">
                        <a href="<?= e(url('psychologist/psychologist-profile.php')) ?>"><i class="bi bi-person"></i> Profile</a>
                        <a href="<?= e(url('psychologist/psychologist-settings.php')) ?>"><i class="bi bi-gear"></i> Settings</a>
                        <a href="<?= e(url('public/logout.php')) ?>"><i class="bi bi-box-arrow-right"></i> Logout</a>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <main class="main-content">
        <?= render_flashes() ?>
        <?php if ($user['verification_status'] !== 'verified'): ?>
            <div class="cc-verification-banner">
                <div>
                    <strong><i class="bi bi-shield-exclamation"></i> Credential Verification <?= e(ucfirst($user['verification_status'])) ?>:</strong>
                    You can view your dashboard and profile, while responding to anonymous posts &amp; confirming appointments is enabled once Admin verifies your license.
                </div>
                <a href="<?= e(url('psychologist/psychologist-profile.php')) ?>" class="cc-btn cc-btn-warning cc-btn-sm">Update Credentials</a>
            </div>
        <?php endif; ?>
