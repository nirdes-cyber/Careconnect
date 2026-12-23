<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (is_post()) {
    require_csrf();
    if (honeypot_triggered()) {
        app_log('warning', 'Bot honeypot triggered on contact.php');
        flash('success', 'Thank you! Your message has been sent to our support team.');
        redirect('public/contact.php');
    }
    $rl = cc_rate_limit_hit('contact_ip', client_ip(), RATE_LIMIT_CONTACT_MAX, 900);
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if (!$rl['allowed']) {
        cc_send_429($rl['retry_after']);
        flash('error', 'Too many messages sent. Please wait a few minutes and try again.');
    } elseif ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $subject === '' || $message === '') {
        flash('error', 'Please complete all fields with a valid email address.');
    } else {
        $stmt = db()->prepare(
            'INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$name, $email, $subject, $message]);
        notify_admins(
            'system',
            'New Contact Inquiry',
            $name . ' sent a message: ' . $subject,
            'admin/admin-settings.php#messages'
        );
        flash('success', 'Thank you! Your message has been sent to our support team.');
        redirect('public/contact.php');
    }
}

$pageTitle = 'Contact Us';
$activeNav = 'contact';
$supportEmail = get_setting('support_email', 'careconnect.nepal@gmail.com');
$supportPhone = get_setting('support_phone', '+977 9800000000');
require __DIR__ . '/../includes/layouts/public_header.php';
?>
  <section class="contact-section">
    <div class="section-title">
      <span>CONTACT US</span>
      <h2>We're Here to Listen</h2>
      <p>Have questions about CareConnect, privacy, verification, or feedback? Reach out to our team.</p>
    </div>

    <div style="max-width:1100px;margin:0 auto 20px;padding:0 20px;">
      <?= render_flashes() ?>
    </div>

    <div class="contact-container">
      <div class="contact-info">
        <div class="info-card">
          <div class="info-icon location"><i class="ri-map-pin-2-fill"></i></div>
          <div class="info-text">
            <h3>Location</h3>
            <p>Ghorahi-15, Dang, Nepal</p>
            <a href="https://maps.google.com/?q=Ghorahi,Dang,Nepal" target="_blank" rel="noopener">Open Google Maps</a>
          </div>
        </div>

        <div class="info-card">
          <div class="info-icon email"><i class="ri-mail-fill"></i></div>
          <div class="info-text">
            <h3>Email Us</h3>
            <a href="mailto:<?= e($supportEmail) ?>"><?= e($supportEmail) ?></a>
          </div>
        </div>

        <div class="info-card">
          <div class="info-icon phone"><i class="ri-phone-fill"></i></div>
          <div class="info-text">
            <h3>Call Us</h3>
            <a href="tel:<?= e(preg_replace('/\s+/', '', $supportPhone)) ?>"><?= e($supportPhone) ?></a>
          </div>
        </div>

        <div class="info-card">
          <div class="info-icon support"><i class="ri-customer-service-2-fill"></i></div>
          <div class="info-text">
            <h3>Support Hours</h3>
            <p>Sunday - Friday</p>
            <p>9:00 AM - 5:00 PM</p>
          </div>
        </div>
      </div>

      <div class="contact-form-box">
        <form method="POST" action="<?= e(url('public/contact.php')) ?>" id="contactForm">
          <?= csrf_field() ?>
          <?= honeypot_field() ?>
          <div class="input-group">
            <input type="text" name="name" id="name" placeholder="Your Full Name" required>
          </div>
          <div class="input-group">
            <input type="email" name="email" id="email" placeholder="Email Address" required>
          </div>
          <div class="input-group">
            <input type="text" name="subject" id="subject" placeholder="Subject" required>
          </div>
          <div class="input-group">
            <textarea name="message" id="message" rows="6" placeholder="Write your message here..." required></textarea>
          </div>
          <button type="submit" class="contact-btn">Send Message</button>
        </form>
      </div>
    </div>
  </section>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
