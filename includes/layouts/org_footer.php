    </main>

    <footer class="main-footer cc-footer cc-footer-psych">
        <div class="footer-content">
            <div class="footer-left">
                <a href="<?= e(url('org/org-dashboard.php')) ?>" class="footer-brand">
                    <img src="<?= e(asset('image/logo.png')) ?>" alt="CareConnect">
                    <span>CareConnect</span>
                </a>
                <span class="footer-role-tag">Org Admin</span>
                <span class="footer-sep" aria-hidden="true"></span>
                <p>&copy; <?= date('Y') ?> CareConnect &middot; Powered by <a href="https://aarambhacoretechnology.com/" target="_blank" rel="noopener noreferrer" class="footer-powered-link">Aarambha Core Technology</a></p>
            </div>
            <nav class="footer-links" aria-label="Footer links">
                <a href="<?= e(url('org/org-dashboard.php')) ?>">Dashboard</a>
                <a href="<?= e(url('org/org-doctors.php')) ?>">Doctors</a>
                <a href="<?= e(url('org/org-inquiries.php')) ?>">Inquiries</a>
                <a href="<?= e(url('org/org-profile.php')) ?>">Profile</a>
            </nav>
        </div>
    </footer>

    <nav class="cc-mobile-bottom-nav" aria-label="Mobile navigation">
        <a href="<?= e(url('org/org-dashboard.php')) ?>" class="<?= $activeNav === 'dashboard' ? 'active' : '' ?>">
            <i class="bi bi-grid-1x2-fill"></i><span>Home</span>
        </a>
        <a href="<?= e(url('org/org-doctors.php')) ?>" class="<?= $activeNav === 'doctors' ? 'active' : '' ?>">
            <i class="bi bi-person-badge-fill"></i><span>Doctors</span>
        </a>
        <a href="<?= e(url('org/org-appointments.php')) ?>" class="<?= $activeNav === 'appointments' ? 'active' : '' ?>">
            <i class="bi bi-calendar2-week-fill"></i><span>Appts</span>
        </a>
        <a href="<?= e(url('org/org-inquiries.php')) ?>" class="<?= $activeNav === 'inquiries' ? 'active' : '' ?>">
            <i class="bi bi-chat-square-dots-fill"></i><span>Inquiries</span>
        </a>
        <a href="<?= e(url('org/org-profile.php')) ?>" class="<?= $activeNav === 'profile' ? 'active' : '' ?>">
            <i class="bi bi-building-gear"></i><span>Profile</span>
        </a>
    </nav>

    <script src="<?= e(asset('js/careconnect-ui.js')) ?>?v=6.1"></script>
    <script src="<?= e(asset('js/careconnect-live.js')) ?>?v=2.1"></script>
</body>
</html>
