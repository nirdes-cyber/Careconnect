        <footer class="main-footer">
            <div class="footer-content">
                <div class="footer-brand">
                    <img src="<?= e(asset('image/logo.png')) ?>" alt="CareConnect">
                    <span>CareConnect</span>
                </div>
                <p>&copy; <?= date('Y') ?> CareConnect. Safe, confidential &amp; anonymous support.</p>
                <div class="footer-links">
                    <a href="<?= e(url('public/privacy.php')) ?>">Privacy</a>
                    <a href="<?= e(url('public/terms.php')) ?>">Terms</a>
                    <a href="<?= e(url('public/contact.php')) ?>">Contact</a>
                </div>
            </div>
        </footer>
    </main>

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

    <script src="<?= e(asset('js/careconnect-ui.js')) ?>?v=2.0"></script>
    <script src="<?= e(asset('js/careconnect-live.js')) ?>?v=2.0"></script>
</body>
</html>
