<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$pageTitle = 'Privacy Policy';
$activeNav = '';
$extraCss = ['css/privacy.css'];
require __DIR__ . '/../includes/layouts/public_header.php';
?>
  <main class="legal-page" style="max-width:900px;margin:130px auto 60px;padding:0 24px;">
    <div class="cc-card">
      <h1 style="margin-bottom:8px;">Privacy Policy</h1>
      <p style="color:#64748b;margin-bottom:24px;">Last updated: <?= date('F Y') ?></p>
      <h3>1. Separation of Identity &amp; Anonymous Posts</h3>
      <p style="margin:8px 0 18px;line-height:1.8;color:#334155;">CareConnect verifies user accounts to prevent spam and abuse, while strictly separating your personal identity from anonymous posts. When you create an anonymous post, only a unique code (e.g., <code>CC-2026-XXXXXX</code>) is displayed to psychologists. Your real name, email, phone number, and ID documents are never revealed.</p>
      <h3>2. Document &amp; Credential Protection</h3>
      <p style="margin:8px 0 18px;line-height:1.8;color:#334155;">Uploaded identity verification documents and psychologist license files are stored in a protected directory blocked from direct public access and are accessible exclusively to authorized administrators for verification.</p>
      <h3>3. Data Security</h3>
      <p style="margin:8px 0 18px;line-height:1.8;color:#334155;">All passwords are stored using strong cryptographic hashing (bcrypt/Argon2 via PHP <code>password_hash</code>). Database queries use parameterized prepared statements, and all forms are protected against Cross-Site Request Forgery (CSRF).</p>
      <h3>4. Safety &amp; Moderation</h3>
      <p style="margin:8px 0 18px;line-height:1.8;color:#334155;">To keep our community safe, administrators monitor flagged reports and may review misuse while maintaining confidentiality standards.</p>
      <h3>5. Your Control</h3>
      <p style="margin:8px 0 0;line-height:1.8;color:#334155;">You may edit or permanently delete your posts, update your profile details, and manage notification preferences at any time.</p>
    </div>
  </main>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
