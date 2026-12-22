/* CareConnect shared UI behavior (mobile sidebar, dropdown, dark mode, modals, counters) */
document.addEventListener('DOMContentLoaded', function () {
    // Mobile sidebar (dashboards)
    var menuBtn = document.getElementById('mobileMenuBtn');
    var closeBtn = document.getElementById('mobileSidebarClose');
    var sidebar = document.getElementById('mobileSidebar');
    var overlay = document.getElementById('mobileOverlay');

    function openSidebar() {
        if (sidebar) sidebar.classList.add('open');
        if (overlay) overlay.classList.add('active');
        document.body.style.overflow = 'hidden';
    }
    function closeSidebar() {
        if (sidebar) sidebar.classList.remove('open');
        if (overlay) overlay.classList.remove('active');
        document.body.style.overflow = '';
    }
    if (menuBtn) menuBtn.addEventListener('click', function (e) { e.preventDefault(); openSidebar(); });
    if (closeBtn) closeBtn.addEventListener('click', function (e) { e.preventDefault(); closeSidebar(); });
    if (overlay) overlay.addEventListener('click', closeSidebar);
    var profileBtn = document.getElementById('navProfileBtn');
    var dropdown = document.getElementById('navDropdown');
    var pubMenuBtn = document.getElementById('menu-btn');
    var pubNavLinks = document.getElementById('nav-links');

    function closeAllModals() {
        document.querySelectorAll('.cc-modal-backdrop.open').forEach(function (m) {
            m.classList.remove('open');
        });
        if (!sidebar || !sidebar.classList.contains('open')) {
            document.body.style.overflow = '';
        }
    }
    function closePublicNav() {
        if (pubNavLinks) {
            pubNavLinks.classList.remove('open');
        }
        if (pubMenuBtn) {
            pubMenuBtn.setAttribute('aria-expanded', 'false');
            var pIcon = pubMenuBtn.querySelector('i');
            if (pIcon) pIcon.setAttribute('class', 'ri-menu-4-line');
        }
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeSidebar();
            closeAllModals();
            closePublicNav();
            if (dropdown) dropdown.classList.remove('active');
        }
    });

    if (profileBtn && dropdown) {
        profileBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            dropdown.classList.toggle('active');
        });
        dropdown.addEventListener('click', function (e) {
            e.stopPropagation();
        });
        document.addEventListener('click', function () {
            dropdown.classList.remove('active');
        });
    }

    // Theme toggle (scoped to portal dashboards that actually have #navThemeBtn so public legal pages stay crisp)
    var themeBtn = document.getElementById('navThemeBtn');
    var themeKey = 'careconnect-theme';
    function safeGetTheme() {
        try { return localStorage.getItem(themeKey); } catch (err) { return null; }
    }
    function safeSetTheme(val) {
        try { localStorage.setItem(themeKey, val); } catch (err) {}
    }
    function applyTheme(dark) {
        document.body.classList.toggle('dark-mode', dark);
        safeSetTheme(dark ? 'dark' : 'light');
        if (themeBtn) {
            var icon = themeBtn.querySelector('i');
            if (icon) icon.className = dark ? 'bi bi-sun' : 'bi bi-moon';
        }
    }
    if (themeBtn) {
        applyTheme(safeGetTheme() === 'dark');
        themeBtn.addEventListener('click', function () {
            applyTheme(!document.body.classList.contains('dark-mode'));
        });
    }

    // Animated counters (respects prefers-reduced-motion)
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!reduceMotion) {
        document.querySelectorAll('.counter[data-target]').forEach(function (el) {
            var target = parseInt(el.getAttribute('data-target'), 10);
            if (isNaN(target) || target === 0) {
                el.textContent = isNaN(target) ? el.textContent : '0';
                return;
            }
            var current = 0;
            var step = Math.max(1, Math.ceil(target / 24));
            var timer = setInterval(function () {
                current += step;
                if (current >= target) {
                    el.textContent = target;
                    clearInterval(timer);
                } else {
                    el.textContent = current;
                }
            }, 18);
        });
    }

    // Modals (event delegation so dynamically synced DOM elements work seamlessly)
    document.addEventListener('click', function (e) {
        var openBtn = e.target.closest ? e.target.closest('[data-modal-open]') : null;
        if (openBtn) {
            var id = openBtn.getAttribute('data-modal-open');
            var modal = document.getElementById(id);
            if (modal) {
                modal.classList.add('open');
                document.body.style.overflow = 'hidden';
            }
            return;
        }
        var closeBtnEl = e.target.closest ? e.target.closest('[data-modal-close]') : null;
        if (closeBtnEl) {
            closeAllModals();
            return;
        }
        if (e.target.classList && e.target.classList.contains('cc-modal-backdrop')) {
            closeAllModals();
        }
    });

    // Confirmation forms (event delegation for live-synced rows)
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (form && form.getAttribute && form.hasAttribute('data-confirm')) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                e.preventDefault();
            }
        }
    });

    // Public mobile nav
    if (pubMenuBtn && pubNavLinks) {
        pubMenuBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            var isOpen = pubNavLinks.classList.toggle('open');
            pubMenuBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            var icon = pubMenuBtn.querySelector('i');
            if (icon) icon.setAttribute('class', isOpen ? 'ri-close-line' : 'ri-menu-4-line');
        });
        pubNavLinks.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', closePublicNav);
        });
        document.addEventListener('click', function (e) {
            if (!pubNavLinks.contains(e.target) && !pubMenuBtn.contains(e.target)) {
                closePublicNav();
            }
        });
    }

    // Footer year
    var yearEl = document.getElementById('year');
    if (yearEl) yearEl.textContent = new Date().getFullYear();

    // Character counters on post forms
    document.querySelectorAll('[data-char-target]').forEach(function (input) {
        var counter = document.getElementById(input.getAttribute('data-char-target'));
        var max = input.getAttribute('maxlength') || '';
        function update() {
            if (counter) counter.textContent = input.value.length + (max ? '/' + max : '');
        }
        input.addEventListener('input', update);
        update();
    });
});
