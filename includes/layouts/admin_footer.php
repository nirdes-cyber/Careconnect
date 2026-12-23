        <footer class="main-footer">
            <div class="footer-content">
                <div class="footer-brand">
                    <img src="<?= e(asset('image/logo.png')) ?>" alt="CareConnect">
                    <span>CareConnect</span>
                </div>
                <p>&copy; <?= date('Y') ?> CareConnect. Administration Panel.</p>
                <div class="footer-links">
                    <a href="<?= e(url('public/index.php')) ?>">Public Site</a>
                    <a href="<?= e(url('admin/admin-reports.php')) ?>">Reports</a>
                    <a href="<?= e(url('admin/admin-settings.php')) ?>">Settings</a>
                </div>
            </div>
        </footer>
    </main>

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

    <script src="<?= e(asset('js/careconnect-ui.js')) ?>?v=2.1"></script>
    <script src="<?= e(asset('js/careconnect-live.js')) ?>?v=2.1"></script>
</body>
</html>
