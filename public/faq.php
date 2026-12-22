<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$pageTitle = 'FAQ';
$activeNav = 'faq';
require __DIR__ . '/../includes/layouts/public_header.php';
?>
    <section class="faq-section" id="faq">
        <div class="faq-wrapper">
            <div class="faq-image">
                <img src="<?= e(asset('image/faq-img.png')) ?>" alt="CareConnect FAQ">
                <div class="faq-image-content">
                    <h2>Need Help?</h2>
                    <p>We're here to answer your questions about CareConnect, privacy, anonymous posting, psychologists, and appointments.</p>
                </div>
            </div>
            <div class="faq-content">
                <div class="section-title">
                    <span>FAQs</span>
                    <h2>Frequently Asked Questions</h2>
                    <p>Everything you need to know before using CareConnect.</p>
                </div>
                <div class="faq-list">
                    <details class="faq-item" open>
                        <summary>Is my identity really anonymous?<i class="ri-add-line"></i></summary>
                        <p>Yes. During registration your identity is verified privately, and whenever you post anonymously only a unique anonymous post code (e.g. CC-2026-XXXXXX) is displayed to psychologists — your name, email, and phone are never exposed.</p>
                    </details>
                    <details class="faq-item">
                        <summary>Who can reply to my posts?<i class="ri-add-line"></i></summary>
                        <p>Only licensed psychologists approved and verified by the administrator can respond to your anonymous posts.</p>
                    </details>
                    <details class="faq-item">
                        <summary>Can I book an appointment?<i class="ri-add-line"></i></summary>
                        <p>Yes. Logged-in users can request Video, Audio, Chat, or In-Person appointments with verified psychologists directly from the dashboard.</p>
                    </details>
                    <details class="faq-item">
                        <summary>Is CareConnect free to use?<i class="ri-add-line"></i></summary>
                        <p>Yes. Registration, anonymous posting, daily wellness check-ins, and receiving guidance from verified psychologists on posts are free.</p>
                    </details>
                    <details class="faq-item">
                        <summary>How are psychologists verified?<i class="ri-add-line"></i></summary>
                        <p>Each psychologist submits their license number, specialization, and credential document which are manually reviewed and approved by the administrator.</p>
                    </details>
                    <details class="faq-item">
                        <summary>Can I delete or edit my anonymous posts?<i class="ri-add-line"></i></summary>
                        <p>Yes. You have full control to edit or permanently delete your own posts anytime from the My Posts page.</p>
                    </details>
                </div>
            </div>
        </div>
    </section>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
