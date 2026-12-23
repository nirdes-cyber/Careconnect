    </main>

    <footer class="main-footer cc-footer cc-footer-psych">
        <div class="footer-content">
            <div class="footer-left">
                <a href="<?= e(url('psychologist/psychologist-dashboard.php')) ?>" class="footer-brand">
                    <img src="<?= e(asset('image/logo.png')) ?>" alt="CareConnect">
                    <span>CareConnect</span>
                </a>
                <span class="footer-role-tag">Doctor</span>
                <span class="footer-sep" aria-hidden="true"></span>
                <p>&copy; <?= date('Y') ?> CareConnect &middot; Powered by <a href="https://aarambhacoretechnology.com/" target="_blank" rel="noopener noreferrer" class="footer-powered-link">Aarambha Core Technology</a></p>
            </div>
            <nav class="footer-links" aria-label="Footer links">
                <a href="<?= e(url('public/privacy.php')) ?>">Privacy</a>
                <a href="<?= e(url('public/terms.php')) ?>">Terms</a>
                <a href="<?= e(url('public/contact.php')) ?>">Contact</a>
                <a href="<?= e(url('psychologist/psychologist-settings.php')) ?>">Settings</a>
            </nav>
        </div>
    </footer>

    <!-- Mobile Bottom Navigation -->
    <nav class="cc-mobile-bottom-nav" aria-label="Mobile navigation">
        <a href="<?= e(url('psychologist/psychologist-dashboard.php')) ?>" class="<?= $activeNav === 'dashboard' ? 'active' : '' ?>">
            <i class="bi bi-grid-1x2-fill"></i><span>Home</span>
        </a>
        <a href="<?= e(url('psychologist/psychologist-posts.php')) ?>" class="<?= $activeNav === 'posts' ? 'active' : '' ?>">
            <i class="bi bi-journal-text"></i><span>Cases</span>
            <?php if (!empty($newPostsBadge) && $newPostsBadge > 0): ?><span class="cc-nav-dot"><?= (int)$newPostsBadge ?></span><?php endif; ?>
        </a>
        <a href="<?= e(url('psychologist/psychologist-replies.php')) ?>" class="<?= $activeNav === 'replies' ? 'active' : '' ?>">
            <i class="bi bi-chat-left-heart-fill"></i><span>Replies</span>
        </a>
        <a href="<?= e(url('psychologist/psychologist-appointments.php')) ?>" class="<?= $activeNav === 'appointments' ? 'active' : '' ?>">
            <i class="bi bi-calendar2-check-fill"></i><span>Sessions</span>
            <?php if (!empty($pendingApptBadge) && $pendingApptBadge > 0): ?><span class="cc-nav-dot"><?= (int)$pendingApptBadge ?></span><?php endif; ?>
        </a>
        <a href="<?= e(url('psychologist/psychologist-profile.php')) ?>" class="<?= $activeNav === 'profile' ? 'active' : '' ?>">
            <i class="bi bi-person-circle"></i><span>Profile</span>
        </a>
    </nav>

    <script src="<?= e(asset('js/careconnect-ui.js')) ?>?v=6.1"></script>
    <script src="<?= e(asset('js/careconnect-live.js')) ?>?v=2.1"></script>
</body>
</html>
