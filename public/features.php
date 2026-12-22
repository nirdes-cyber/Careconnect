<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$pageTitle = 'Features';
$activeNav = 'features';
require __DIR__ . '/../includes/layouts/public_header.php';
?>
    <section class="features-section" id="features">
        <div class="section-title">
            <span>WHY CARECONNECT</span>
            <h2>Features Designed for Your Mental Well-Being</h2>
            <p>
                CareConnect provides a secure digital environment where users can seek professional mental health
                support without fear of judgment.
            </p>
        </div>

        <div class="features-grid">
            <div class="feature-card">
                <div class="feature-icon"><i class="ri-user-heart-line"></i></div>
                <h3>Anonymous Posting</h3>
                <p>Share your feelings without revealing your identity. Every anonymous post gets a unique code while your personal details remain strictly hidden.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="ri-shield-check-line"></i></div>
                <h3>Identity Verification</h3>
                <p>Every registered user completes identity verification, ensuring one genuine account per person while keeping public and psychologist views anonymous.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="ri-mental-health-line"></i></div>
                <h3>Verified Psychologists</h3>
                <p>Receive guidance only from licensed mental health professionals whose credentials are reviewed and verified by the administrator.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="ri-chat-3-line"></i></div>
                <h3>Professional Replies</h3>
                <p>Psychologists provide thoughtful, structured counseling responses directly linked to your anonymous post ID.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="ri-lock-password-line"></i></div>
                <h3>Privacy &amp; Security</h3>
                <p>Sensitive identity records and documents are isolated with hashed passwords, CSRF protection, role-based access, and strict admin-only document access.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="ri-calendar-check-line"></i></div>
                <h3>Appointment Booking</h3>
                <p>Users can request confidential video, audio, chat, or in-person counseling appointments with verified psychologists.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="ri-notification-3-line"></i></div>
                <h3>Real-Time Notifications</h3>
                <p>Receive instant dashboard alerts whenever a verified psychologist responds to your post or updates your appointment.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="ri-bar-chart-grouped-line"></i></div>
                <h3>Admin Dashboard &amp; Moderation</h3>
                <p>Administrators verify psychologists, manage users, review flagged content reports, export analytics, and ensure platform safety.</p>
            </div>
        </div>
    </section>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
