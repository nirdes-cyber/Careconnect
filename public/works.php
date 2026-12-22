<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$pageTitle = 'How It Works';
$activeNav = 'works';
$extraJs = [];
require __DIR__ . '/../includes/layouts/public_header.php';
?>
    <section class="how-section" id="how-it-works">
        <div class="section-title">
            <span>HOW IT WORKS</span>
            <h2>Your Journey to Better Mental Well-Being</h2>
            <p>Getting professional support is simple, secure, and completely confidential.</p>
        </div>

        <div class="steps">
            <div class="step-card">
                <div class="step-number">1</div>
                <i class="ri-user-add-line"></i>
                <h3>Create Your Account</h3>
                <p>Register securely and verify your identity. Your identity remains private while your posts stay anonymous.</p>
            </div>
            <div class="step-card">
                <div class="step-number">2</div>
                <i class="ri-edit-box-line"></i>
                <h3>Share Your Feelings</h3>
                <p>Share your thoughts, stress, anxiety, depression, or any personal challenge anonymously with a unique post code.</p>
            </div>
            <div class="step-card">
                <div class="step-number">3</div>
                <i class="ri-mental-health-line"></i>
                <h3>Get Expert Guidance</h3>
                <p>Verified psychologists review your anonymous post and provide trusted professional guidance without seeing your identity.</p>
            </div>
            <div class="step-card">
                <div class="step-number">4</div>
                <i class="ri-heart-pulse-line"></i>
                <h3>Continue Your Healing Journey</h3>
                <p>Follow expert recommendations, log daily moods, book counseling appointments, and improve your mental well-being.</p>
            </div>
        </div>
    </section>

    <section class="ai-section">
        <div class="ai-container">
            <div class="ai-left">
                <span>ASSISTANT</span>
                <h2>Ask CareConnect Helper</h2>
                <p>
                    Our helper bot answers common questions about how CareConnect works, explains platform features,
                    privacy, anonymous posting, psychologist verification, appointments, and provides general mental wellness tips.
                </p>
                <ul>
                    <li><i class="ri-check-fill"></i>Instant Answers</li>
                    <li><i class="ri-check-fill"></i>Platform Guidance</li>
                    <li><i class="ri-check-fill"></i>24/7 Availability</li>
                    <li><i class="ri-check-fill"></i>Mental Wellness Tips</li>
                </ul>
            </div>

            <div class="ai-right">
                <div class="chat-box">
                    <div class="chat-header">
                        <i class="ri-robot-2-line"></i>
                        <span>CareConnect Assistant</span>
                    </div>
                    <div class="chat-body" id="chat-messages">
                        <div class="bot-message">
                            Hello! Welcome to <strong>CareConnect</strong>.<br><br>
                            I can help you learn about anonymous posting, verified psychologists,
                            appointments, privacy, and basic mental wellness guidance.
                        </div>
                    </div>
                    <form id="chat-form" class="chat-input">
                        <input type="text" id="user-input" placeholder="Ask me anything about CareConnect..." autocomplete="off" required>
                        <button type="submit"><i class="ri-send-plane-fill"></i></button>
                    </form>
                </div>
            </div>
        </div>
    </section>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('chat-form');
    const input = document.getElementById('user-input');
    const messages = document.getElementById('chat-messages');
    if (!form || !input || !messages) return;

    const replies = [
        { k: ['hello', 'hi', 'hey', 'namaste'], r: 'Hello! Welcome to CareConnect. How can I help you today?' },
        { k: ['anonymous', 'privacy', 'identity', 'hide'], r: 'Your personal identity is verified once during signup and stored separately. Anonymous posts display only a unique code like CC-2026-XXXXXX so psychologists never see your name, email, or phone.' },
        { k: ['psychologist', 'doctor', 'counselor', 'counsellor'], r: 'Only licensed psychologists manually verified by the CareConnect administrator can reply to anonymous posts and accept counseling appointments.' },
        { k: ['appointment', 'book', 'session'], r: 'After logging in as a user, open the Appointments tab to request a Video, Audio, Chat, or In-Person session with any verified psychologist.' },
        { k: ['register', 'signup', 'account', 'verify'], r: 'Click Register, choose User or Psychologist, submit your verification details, and sign in to access your dashboard.' },
        { k: ['suicide', 'self-harm', 'hurt myself', 'emergency', 'crisis'], r: 'If you are in immediate danger or crisis, please call Nepal Suicide Prevention Helpline 1166 (free, 24/7) or emergency services immediately. You are not alone.' },
        { k: ['depressed', 'sad', 'stress', 'anxiety', 'worried', 'alone', 'exam'], r: "I'm sorry you're going through a tough time. Try taking slow deep breaths, and whenever you're ready, share anonymously on CareConnect so a verified psychologist can support you." },
        { k: ['thank'], r: "You're welcome! Take care of yourself — we're always here for you." }
    ];

    function appendMsg(text, cls) {
        const div = document.createElement('div');
        div.className = cls;
        div.textContent = text;
        messages.appendChild(div);
        messages.scrollTop = messages.scrollHeight;
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        const text = input.value.trim();
        if (!text) return;
        appendMsg(text, 'user-message');
        input.value = '';
        const lower = text.toLowerCase();
        let ans = 'CareConnect offers anonymous posting, verified psychologist replies, appointment booking, and strict privacy protection. Try asking about "anonymous", "psychologist", "appointment", or "register".';
        for (const item of replies) {
            if (item.k.some(k => lower.includes(k))) {
                ans = item.r;
                break;
            }
        }
        setTimeout(() => appendMsg(ans, 'bot-message'), 350);
    });
});
</script>
<?php require __DIR__ . '/../includes/layouts/public_footer.php'; ?>
