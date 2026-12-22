<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$pageTitle = 'About Us';
$activeNav = 'about';
require __DIR__ . '/../includes/layouts/public_header.php';
?>
<section class="about-hero">
    <div class="about-hero__container">
        <div class="about-hero__content">
            <span class="about-tag">
                <i class="ri-heart-pulse-line"></i>
                About CareConnect
            </span>
            <h1>Building a Safer Digital Space for Mental Well-Being</h1>
            <p>
                CareConnect is a secure and anonymous mental health support platform
                developed to connect individuals facing emotional challenges with
                verified psychologists. Our mission is to reduce the stigma surrounding
                mental health by providing a confidential environment where users can
                freely express themselves and receive professional guidance.
            </p>
            <div class="about-buttons">
                <a href="<?= e(url('public/register.php')) ?>" class="btn-primary">Get Started</a>
                <a href="<?= e(url('public/contact.php')) ?>" class="btn-outline">Contact Us</a>
            </div>
        </div>
        <div class="about-hero__image">
            <img src="<?= e(asset('image/About us img.png')) ?>" alt="Mental Health Support">
        </div>
    </div>
</section>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
