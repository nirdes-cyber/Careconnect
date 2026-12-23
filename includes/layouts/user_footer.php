    </main>

    <footer class="main-footer cc-footer cc-footer-user">
        <div class="footer-content">
            <div class="footer-left">
                <a href="<?= e(url('dashboard/userdash/user-dashboard.php')) ?>" class="footer-brand">
                    <img src="<?= e(asset('image/logo.png')) ?>" alt="CareConnect">
                    <span>CareConnect</span>
                </a>
                <span class="footer-role-tag">Member</span>
                <span class="footer-sep" aria-hidden="true"></span>
                <p>&copy; <?= date('Y') ?> CareConnect &middot; Powered by <a href="https://aarambhacoretechnology.com/" target="_blank" rel="noopener noreferrer" class="footer-powered-link">Aarambha Core Technology</a></p>
            </div>
            <nav class="footer-links" aria-label="Footer links">
                <a href="<?= e(url('public/privacy.php')) ?>">Privacy</a>
                <a href="<?= e(url('public/terms.php')) ?>">Terms</a>
                <a href="<?= e(url('public/contact.php')) ?>">Contact</a>
                <a href="tel:1166" class="footer-helpline"><i class="bi bi-telephone-fill"></i> Helpline 1166</a>
            </nav>
        </div>
    </footer>

    <!-- Mobile Bottom Navigation -->
    <nav class="cc-mobile-bottom-nav" aria-label="Mobile navigation">
        <a href="<?= e(url('dashboard/userdash/user-dashboard.php')) ?>" class="<?= $activeNav === 'dashboard' ? 'active' : '' ?>">
            <i class="bi bi-grid-1x2-fill"></i><span>Home</span>
        </a>
        <a href="<?= e(url('dashboard/userdash/my-posts.php')) ?>" class="<?= $activeNav === 'my-posts' ? 'active' : '' ?>">
            <i class="bi bi-journal-text"></i><span>Posts</span>
        </a>
        <a href="<?= e(url('dashboard/userdash/create-post.php')) ?>" class="<?= $activeNav === 'create-post' ? 'active' : '' ?>">
            <i class="bi bi-plus-circle-fill"></i><span>New</span>
        </a>
        <a href="<?= e(url('dashboard/userdash/appointments.php')) ?>" class="<?= $activeNav === 'appointments' ? 'active' : '' ?>">
            <i class="bi bi-calendar2-check"></i><span>Sessions</span>
        </a>
        <a href="<?= e(url('dashboard/userdash/notifications.php')) ?>" class="<?= $activeNav === 'notifications' ? 'active' : '' ?>">
            <i class="bi bi-bell-fill"></i><span>Alerts</span>
            <?php if (!empty($unreadCount) && $unreadCount > 0): ?><span class="cc-nav-dot"><?= (int)$unreadCount ?></span><?php endif; ?>
        </a>
    </nav>

    <script src="<?= e(asset('js/careconnect-ui.js')) ?>?v=6.1"></script>
    <script src="<?= e(asset('js/careconnect-live.js')) ?>?v=2.1"></script>
</body>
</html>
