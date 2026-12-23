    </main>

    <footer class="main-footer cc-footer cc-footer-admin">
        <div class="footer-content">
            <div class="footer-left">
                <a href="<?= e(url('admin/admin-dashboard.php')) ?>" class="footer-brand">
                    <img src="<?= e(asset('image/logo.png')) ?>" alt="CareConnect">
                    <span>CareConnect</span>
                </a>
                <span class="footer-role-tag">Admin</span>
                <span class="footer-sep" aria-hidden="true"></span>
                <p>&copy; <?= date('Y') ?> CareConnect &middot; Powered by <a href="https://aarambhacoretechnology.com/" target="_blank" rel="noopener noreferrer" class="footer-powered-link">Aarambha Core Technology</a></p>
            </div>
            <nav class="footer-links" aria-label="Footer links">
                <a href="<?= e(url('public/index.php')) ?>">Public Site</a>
                <a href="<?= e(url('admin/admin-reports.php')) ?>">Reports</a>
                <a href="<?= e(url('admin/admin-settings.php')) ?>">Settings</a>
                <a href="<?= e(url('public/health.php')) ?>" target="_blank" rel="noopener" class="footer-health"><i class="bi bi-heart-pulse"></i> Health</a>
            </nav>
        </div>
    </footer>

    <!-- Mobile Bottom Navigation -->
    <nav class="cc-mobile-bottom-nav" aria-label="Mobile navigation">
        <a href="<?= e(url('admin/admin-dashboard.php')) ?>" class="<?= $activeNav === 'dashboard' ? 'active' : '' ?>">
            <i class="bi bi-grid-1x2-fill"></i><span>Home</span>
        </a>
        <a href="<?= e(url('admin/admin-users.php')) ?>" class="<?= $activeNav === 'users' ? 'active' : '' ?>">
            <i class="bi bi-people-fill"></i><span>Users</span>
        </a>
        <a href="<?= e(url('admin/admin-psychologists.php')) ?>" class="<?= $activeNav === 'psychologists' ? 'active' : '' ?>">
            <i class="bi bi-person-badge-fill"></i><span>Doctors</span>
            <?php if (!empty($pendingPsychCount) && $pendingPsychCount > 0): ?><span class="cc-nav-dot"><?= (int)$pendingPsychCount ?></span><?php endif; ?>
        </a>
        <a href="<?= e(url('admin/admin-posts.php')) ?>" class="<?= $activeNav === 'posts' ? 'active' : '' ?>">
            <i class="bi bi-shield-exclamation"></i><span>Posts</span>
            <?php if (!empty($openReportsCount) && $openReportsCount > 0): ?><span class="cc-nav-dot"><?= (int)$openReportsCount ?></span><?php endif; ?>
        </a>
        <a href="<?= e(url('admin/admin-reports.php')) ?>" class="<?= $activeNav === 'reports' ? 'active' : '' ?>">
            <i class="bi bi-bar-chart-fill"></i><span>Reports</span>
        </a>
    </nav>

    <script src="<?= e(asset('js/careconnect-ui.js')) ?>?v=6.1"></script>
    <script src="<?= e(asset('js/careconnect-live.js')) ?>?v=2.1"></script>
</body>
</html>
