<?php
declare(strict_types=1);
/**
 * Expected: $pageTitle (string), $activeNav (string), $extraCss (array of asset paths)
 */
$pageTitle = $pageTitle ?? 'CareConnect';
$activeNav = $activeNav ?? 'home';
$extraCss = $extraCss ?? [];
$loggedInUser = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link href="https://cdn.jsdelivr.net/npm/remixicon@4.6.0/fonts/remixicon.css" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
  <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>" />
  <link rel="stylesheet" href="<?= e(asset('css/responsive.css')) ?>" />
  <?php foreach ($extraCss as $css): ?>
    <link rel="stylesheet" href="<?= e(asset($css)) ?>" />
  <?php endforeach; ?>
  <link rel="stylesheet" href="<?= e(asset('css/careconnect-app.css')) ?>?v=6.1" />
  <link rel="stylesheet" href="<?= e(asset('css/careconnect-public-v2.css')) ?>?v=2.2" />
  <link rel="icon" href="<?= e(url('favicon.ico')) ?>?v=6.2" sizes="any" />
  <link rel="icon" href="<?= e(asset('image/favicon-32.png')) ?>?v=6.2" type="image/png" sizes="32x32" />
  <link rel="icon" href="<?= e(asset('image/favicon-192.png')) ?>?v=6.2" type="image/png" sizes="192x192" />
  <link rel="shortcut icon" href="<?= e(url('favicon.ico')) ?>?v=6.2" type="image/x-icon" />
  <link rel="apple-touch-icon" href="<?= e(asset('image/favicon-192.png')) ?>?v=6.2" />
  <link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>" />
  <meta name="theme-color" content="#4f46e5" />
  <title><?= e($pageTitle) ?> | CareConnect</title>
</head>
<body>
  <nav>
    <div class="nav__header">
      <div class="nav__logo">
        <a href="<?= e(url('public/index.php')) ?>">
          <img src="<?= e(asset('image/logowhite.png')) ?>" alt="CareConnect logo" class="logo-white" />
          <img src="<?= e(asset('image/logo.png')) ?>" alt="CareConnect logo" class="logo-dark" />
        </a>
      </div>
      <button type="button" class="nav__menu__btn" id="menu-btn" aria-label="Toggle navigation menu" aria-expanded="false" style="background:none;border:none;cursor:pointer;">
        <i class="ri-menu-4-line"></i>
      </button>
    </div>
    <ul class="nav__links" id="nav-links">
      <li><a href="<?= e(url('public/index.php')) ?>" class="<?= $activeNav === 'home' ? 'active' : '' ?>">Home</a></li>
      <li><a href="<?= e(url('public/about.php')) ?>" class="<?= $activeNav === 'about' ? 'active' : '' ?>">About</a></li>
      <li><a href="<?= e(url('public/features.php')) ?>" class="<?= $activeNav === 'features' ? 'active' : '' ?>">Features</a></li>
      <li><a href="<?= e(url('public/organizations.php')) ?>" class="<?= $activeNav === 'organizations' ? 'active' : '' ?>">Centers</a></li>
      <li><a href="<?= e(url('public/works.php')) ?>" class="<?= $activeNav === 'works' ? 'active' : '' ?>">How It Works</a></li>
      <li><a href="<?= e(url('public/faq.php')) ?>" class="<?= $activeNav === 'faq' ? 'active' : '' ?>">FAQ</a></li>
      <li><a href="<?= e(url('public/contact.php')) ?>" class="<?= $activeNav === 'contact' ? 'active' : '' ?>">Contact</a></li>
      <?php if ($loggedInUser): ?>
        <li><a href="<?= e(url(dashboard_path_for_role($loggedInUser['role']))) ?>" class="register-btn">Dashboard</a></li>
      <?php else: ?>
        <li><a href="<?= e(url('public/login.php')) ?>" class="<?= $activeNav === 'login' ? 'active' : '' ?>">Login</a></li>
        <li><a href="<?= e(url('public/register.php')) ?>" class="register-btn">Register</a></li>
      <?php endif; ?>
    </ul>
  </nav>
