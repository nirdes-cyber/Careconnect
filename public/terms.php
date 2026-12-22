<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$pageTitle = 'Terms & Conditions';
$activeNav = '';
$extraCss = ['css/terms.css'];
require __DIR__ . '/../includes/layouts/public_header.php';
?>
  <main class="legal-page" style="max-width:900px;margin:130px auto 60px;padding:0 24px;">
    <div class="cc-card">
      <h1 style="margin-bottom:8px;">Terms &amp; Conditions</h1>
      <p style="color:#64748b;margin-bottom:24px;">Last updated: <?= date('F Y') ?></p>
      <h3>1. Eligibility &amp; Authentic Accounts</h3>
      <p style="margin:8px 0 18px;line-height:1.8;color:#334155;">Each individual may register one verified account using accurate details. Psychologists must hold valid professional qualifications and are subject to administrator verification before responding to users.</p>
      <h3>2. Supportive Community Conduct</h3>
      <p style="margin:8px 0 18px;line-height:1.8;color:#334155;">Harassment, hate speech, impersonation, spam, or harmful content is strictly prohibited and may result in post removal or account suspension.</p>
      <h3>3. Non-Emergency Notice</h3>
      <p style="margin:8px 0 18px;line-height:1.8;color:#334155;">CareConnect provides supportive counseling guidance and is not a substitute for emergency medical care. In immediate danger or crisis in Nepal, please call <strong>1166</strong> (Suicide Prevention Helpline) or visit the nearest hospital.</p>
      <h3>4. Privacy &amp; Confidentiality</h3>
      <p style="margin:8px 0 0;line-height:1.8;color:#334155;">Psychologists agree to respect user anonymity and confidentiality at all times and not attempt to solicit personally identifying information from anonymous posters.</p>
    </div>
  </main>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
