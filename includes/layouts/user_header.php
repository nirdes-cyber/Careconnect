<?php
declare(strict_types=1);
/**
 * Expected: $user (array), $pageTitle (string), $activeNav (string), $extraCss (array)
 */
$user = $user ?? current_user() ?? ['id' => 0, 'first_name' => 'Member', 'last_name' => '', 'avatar_path' => null, 'verification_status' => 'unverified'];
$pageTitle = $pageTitle ?? 'Dashboard';
$activeNav = $activeNav ?? 'dashboard';
$extraCss = $extraCss ?? [];
$unreadCount = unread_notification_count((int)$user['id']);
$avatar = avatar_url($user, 96);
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
    <link rel="stylesheet" href="<?= e(asset('css/userdashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/responsivedashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/dashall.css')) ?>">
    <?php foreach ($extraCss as $css): ?>
        <link rel="stylesheet" href="<?= e(asset($css)) ?>">
    <?php endforeach; ?>
    <link rel="stylesheet" href="<?= e(asset('css/careconnect-app.css')) ?>?v=2.0">
    <link rel="stylesheet" href="<?= e(asset('css/careconnect-ui-v2.css')) ?>?v=2.0">
    <link rel="icon" href="<?= e(asset('image/logo.png')) ?>" type="image/png">
</head>
<body>
    <nav class="top-nav">
        <div class="nav-container">
            <div class="nav-left">
                <a href="<?= e(url('dashboard/userdash/user-dashboard.php')) ?>" class="nav-brand">
                    <img src="<?= e(asset('image/logo.png')) ?>" alt="CareConnect">
                    <span>CareConnect</span>
                    <span class="portal-pill user">Member</span>
                </a>
            </div>
            <div class="nav-center">
                <ul class="nav-links">
                    <li><a href="<?= e(url('dashboard/userdash/user-dashboard.php')) ?>" class="<?= $activeNav === 'dashboard' ? 'active' : '' ?>">Dashboard</a></li>
                    <li><a href="<?= e(url('dashboard/userdash/profile.php')) ?>" class="<?= $activeNav === 'profile' ? 'active' : '' ?>">Profile</a></li>
                    <li><a href="<?= e(url('dashboard/userdash/create-post.php')) ?>" class="<?= $activeNav === 'create-post' ? 'active' : '' ?>">Create Post</a></li>
                    <li><a href="<?= e(url('dashboard/userdash/my-posts.php')) ?>" class="<?= $activeNav === 'my-posts' ? 'active' : '' ?>">My Posts</a></li>
                    <li><a href="<?= e(url('dashboard/userdash/replies.php')) ?>" class="<?= $activeNav === 'replies' ? 'active' : '' ?>">Replies</a></li>
                    <li><a href="<?= e(url('dashboard/userdash/appointments.php')) ?>" class="<?= $activeNav === 'appointments' ? 'active' : '' ?>">Appointments</a></li>
                    <li><a href="<?= e(url('dashboard/userdash/settings.php')) ?>" class="<?= $activeNav === 'settings' ? 'active' : '' ?>">Settings</a></li>
                </ul>
            </div>
            <div class="nav-right">
                <a href="<?= e(url('dashboard/userdash/notifications.php')) ?>" class="nav-theme" title="Notifications" style="position:relative;text-decoration:none;">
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
                        <a href="<?= e(url('dashboard/userdash/profile.php')) ?>"><i class="bi bi-person"></i> Profile</a>
                        <a href="<?= e(url('dashboard/userdash/settings.php')) ?>"><i class="bi bi-gear"></i> Settings</a>
                        <a href="<?= e(url('public/logout.php')) ?>"><i class="bi bi-box-arrow-right"></i> Logout</a>
                    </div>
                </div>
            </div>
            <button class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Open menu">
                <i class="bi bi-list"></i>
            </button>
        </div>
    </nav>

    <div class="mobile-sidebar" id="mobileSidebar">
        <div class="mobile-sidebar-header">
            <div class="mobile-brand">
                <img src="<?= e(asset('image/logo.png')) ?>" alt="CareConnect">
                <span>CareConnect</span>
            </div>
            <button class="mobile-sidebar-close" id="mobileSidebarClose" aria-label="Close menu"><i class="bi bi-x-lg"></i></button>
        </div>
        <ul class="mobile-sidebar-links">
            <li><a href="<?= e(url('dashboard/userdash/user-dashboard.php')) ?>" class="<?= $activeNav === 'dashboard' ? 'active' : '' ?>"><i class="bi bi-grid-1x2-fill"></i> Dashboard</a></li>
            <li><a href="<?= e(url('dashboard/userdash/profile.php')) ?>" class="<?= $activeNav === 'profile' ? 'active' : '' ?>"><i class="bi bi-person-circle"></i> My Profile</a></li>
            <li><a href="<?= e(url('dashboard/userdash/create-post.php')) ?>" class="<?= $activeNav === 'create-post' ? 'active' : '' ?>"><i class="bi bi-pencil-square"></i> Create Post</a></li>
            <li><a href="<?= e(url('dashboard/userdash/my-posts.php')) ?>" class="<?= $activeNav === 'my-posts' ? 'active' : '' ?>"><i class="bi bi-journal-text"></i> My Posts</a></li>
            <li><a href="<?= e(url('dashboard/userdash/replies.php')) ?>" class="<?= $activeNav === 'replies' ? 'active' : '' ?>"><i class="bi bi-chat-left-heart"></i> Replies</a></li>
            <li><a href="<?= e(url('dashboard/userdash/appointments.php')) ?>" class="<?= $activeNav === 'appointments' ? 'active' : '' ?>"><i class="bi bi-calendar2-check"></i> Appointments</a></li>
            <li><a href="<?= e(url('dashboard/userdash/notifications.php')) ?>" class="<?= $activeNav === 'notifications' ? 'active' : '' ?>"><i class="bi bi-bell"></i> Notifications<?php if ($unreadCount > 0): ?> <span class="badge"><?= $unreadCount ?></span><?php endif; ?></a></li>
            <li><a href="<?= e(url('dashboard/userdash/settings.php')) ?>" class="<?= $activeNav === 'settings' ? 'active' : '' ?>"><i class="bi bi-gear"></i> Settings</a></li>
            <li><a href="<?= e(url('public/logout.php')) ?>" class="logout-item"><i class="bi bi-box-arrow-right"></i> Logout</a></li>
        </ul>
        <div class="mobile-sidebar-footer">
            <img src="<?= e($avatar) ?>" alt="<?= e($user['first_name']) ?>">
            <div>
                <h4><?= e($user['first_name'] . ' ' . $user['last_name']) ?></h4>
                <span><?= $user['verification_status'] === 'verified' ? 'Verified Member' : 'Member' ?></span>
            </div>
        </div>
    </div>
    <div class="mobile-overlay" id="mobileOverlay"></div>

    <main class="main-content">
        <?= render_flashes() ?>
