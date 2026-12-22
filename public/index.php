<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$pageTitle = 'Home';
$activeNav = 'home';
$user = current_user();
require __DIR__ . '/../includes/layouts/public_header.php';
?>
  <header>
    <div class="header__image">
      <img src="<?= e(asset('image/headerimg.png')) ?>" alt="CareConnect mental health support" />
    </div>
    <br>
    <div class="header__content">
      <?= render_flashes() ?>
      <h2>SECURE &bull; ANONYMOUS &bull; TRUSTED</h2>
      <h1>Professional Mental Health Support<br>At Your Fingertips.</h1>
      <p>
        CareConnect bridges the gap between individuals seeking emotional support and
        verified psychologists through a secure, anonymous, and easy-to-use online
        platform, promoting mental well-being for everyone.
      </p>
      <div class="header__btn">
        <?php if ($user): ?>
          <a href="<?= e(url(dashboard_path_for_role($user['role']))) ?>"><button type="button">Go to Dashboard</button></a>
        <?php else: ?>
          <a href="<?= e(url('public/register.php')) ?>"><button type="button">Get Started</button></a>
        <?php endif; ?>
      </div>
      <ul class="header__socials">
        <li><a href="#" aria-label="Facebook"><i class="ri-facebook-fill"></i></a></li>
        <li><a href="#" aria-label="Twitter"><i class="ri-twitter-fill"></i></a></li>
        <li><a href="#" aria-label="Instagram"><i class="ri-instagram-line"></i></a></li>
      </ul>
    </div>
  </header>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
