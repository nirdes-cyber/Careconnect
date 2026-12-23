<?php
declare(strict_types=1);
$supportEmail = get_setting('support_email', 'support@careconnect.com');
$supportPhone = get_setting('support_phone', '+977-9800000000');
?>
  <footer class="footer">
    <div class="footer__container">
      <div class="footer__about">
        <img src="<?= e(asset('image/logowhite.png')) ?>" alt="CareConnect Logo">
        <p>
          CareConnect is a secure and anonymous mental health support platform
          connecting individuals with verified psychologists in a safe,
          confidential, and supportive environment.
        </p>
        <div class="footer__socials">
          <a href="#" aria-label="Facebook"><i class="ri-facebook-fill"></i></a>
          <a href="#" aria-label="Instagram"><i class="ri-instagram-line"></i></a>
          <a href="#" aria-label="LinkedIn"><i class="ri-linkedin-fill"></i></a>
          <a href="#" aria-label="X"><i class="ri-twitter-x-line"></i></a>
        </div>
      </div>

      <div class="footer__links">
        <h4>Quick Links</h4>
        <a href="<?= e(url('public/index.php')) ?>">Home</a>
        <a href="<?= e(url('public/about.php')) ?>">About</a>
        <a href="<?= e(url('public/features.php')) ?>">Features</a>
        <a href="<?= e(url('public/works.php')) ?>">How It Works</a>
        <a href="<?= e(url('public/faq.php')) ?>">FAQ</a>
        <a href="<?= e(url('public/contact.php')) ?>">Contact</a>
      </div>

      <div class="footer__links">
        <h4>Services</h4>
        <a href="<?= e(url('public/features.php')) ?>">Anonymous Support</a>
        <a href="<?= e(url('public/works.php')) ?>">Verified Psychologists</a>
        <a href="<?= e(url('public/register.php')) ?>">Identity Verification</a>
        <a href="<?= e(url('public/privacy.php')) ?>">Privacy Policy</a>
        <a href="<?= e(url('public/terms.php')) ?>">Terms &amp; Conditions</a>
      </div>

      <div class="footer__contact">
        <h4>Contact</h4>
        <p><i class="ri-map-pin-line"></i> Ghorahi, Dang, Nepal</p>
        <p><i class="ri-mail-line"></i> <?= e($supportEmail) ?></p>
        <p><i class="ri-phone-line"></i> <?= e($supportPhone) ?></p>
        <p><i class="ri-phone-line"></i> Crisis Helpline: 1166 (Nepal)</p>
      </div>
    </div>

    <div class="footer__bottom">
      <p>&copy; <span id="year"><?= date('Y') ?></span> CareConnect &middot; Powered by <a href="https://aarambhacoretechnology.com/" target="_blank" rel="noopener noreferrer" style="color:#a5b4fc;font-weight:700;text-decoration:none;">Aarambha Core Technology</a>. All Rights Reserved.</p>
      <div>
        <a href="<?= e(url('public/privacy.php')) ?>">Privacy Policy</a>
        <span>|</span>
        <a href="<?= e(url('public/terms.php')) ?>">Terms &amp; Conditions</a>
      </div>
    </div>
  </footer>
  <script src="<?= e(asset('js/careconnect-ui.js')) ?>?v=6.1"></script>
  <?php if (!empty($extraJs)): foreach ($extraJs as $js): ?>
    <script src="<?= e(asset($js)) ?>"></script>
  <?php endforeach; endif; ?>
</body>
</html>
