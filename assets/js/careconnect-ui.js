/* CareConnect shared UI behavior (mobile sidebar, dropdown, dark mode, modals, counters) */
document.addEventListener('DOMContentLoaded', function () {
    // Mobile sidebar (dashboards)
    var menuBtn = document.getElementById('mobileMenuBtn');
    var closeBtn = document.getElementById('mobileSidebarClose');
    var sidebar = document.getElementById('mobileSidebar');
    var overlay = document.getElementById('mobileOverlay');

    var sidebarToggleBtn = document.getElementById('sidebarToggleBtn');
    var sidebarKey = 'careconnect-sidebar-collapsed';

    function safeStorageGet(k) {
        try { return localStorage.getItem(k); } catch (err) { return null; }
    }
    function safeStorageSet(k, v) {
        try { localStorage.setItem(k, v); } catch (err) {}
    }
    function setSidebarCollapsed(collapsed) {
        document.body.classList.toggle('sidebar-collapsed', collapsed);
        safeStorageSet(sidebarKey, collapsed ? '1' : '0');
        if (sidebarToggleBtn) {
            sidebarToggleBtn.setAttribute('aria-pressed', collapsed ? 'true' : 'false');
            sidebarToggleBtn.setAttribute('title', collapsed ? 'Expand sidebar (Ctrl+B)' : 'Collapse sidebar (Ctrl+B)');
        }
    }
    function toggleSidebarCollapsed() {
        setSidebarCollapsed(!document.body.classList.contains('sidebar-collapsed'));
    }

    if (document.body.classList.contains('has-sidebar')) {
        setSidebarCollapsed(safeStorageGet(sidebarKey) === '1');
    }
    if (sidebarToggleBtn) {
        sidebarToggleBtn.addEventListener('click', function (e) {
            e.preventDefault();
            toggleSidebarCollapsed();
        });
    }

    // Keyboard shortcut: Ctrl+B (or Cmd+B on Mac) toggles icon-only sidebar on desktop
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && e.key && e.key.toLowerCase() === 'b') {
            if (!document.body.classList.contains('has-sidebar')) return;
            var tag = (e.target && e.target.tagName) ? e.target.tagName.toUpperCase() : '';
            if (tag === 'TEXTAREA' || (tag === 'INPUT' && /^(text|email|password|search|url)$/i.test(e.target.type || ''))) {
                return;
            }
            if (window.innerWidth > 1024) {
                e.preventDefault();
                toggleSidebarCollapsed();
            }
        }
    });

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
    window.addEventListener('resize', function () { if (window.innerWidth > 1024) closeSidebar(); });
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

    // Register CareConnect safe static-only PWA Service Worker on HTTPS or localhost
    if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
        var manifestEl = document.querySelector('link[rel="manifest"]');
        if (manifestEl && manifestEl.href) {
            try {
                var swUrl = new URL('public/sw.js', manifestEl.href).href;
                navigator.serviceWorker.register(swUrl).catch(function () {});
            } catch (err) {}
        }
    }

    // Global Password Show / Hide Eye Toggle for every input[type="password"]
    function initPasswordToggles(root) {
        (root || document).querySelectorAll('input[type="password"]').forEach(function (input) {
            if (input.dataset.pwToggleInit === '1' || input.closest('.cc-pw-wrap')) return;
            input.dataset.pwToggleInit = '1';

            var wrap = document.createElement('div');
            wrap.className = 'cc-pw-wrap';
            input.parentNode.insertBefore(wrap, input);
            wrap.appendChild(input);

            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'cc-pw-toggle';
            btn.setAttribute('aria-label', 'Show password');
            btn.setAttribute('title', 'Show password');
            btn.innerHTML = '<i class="bi bi-eye"></i>';
            btn.addEventListener('click', function () {
                var isHidden = input.type === 'password';
                input.type = isHidden ? 'text' : 'password';
                btn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
                btn.setAttribute('title', isHidden ? 'Hide password' : 'Show password');
                btn.innerHTML = isHidden ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
                input.focus();
            });
            wrap.appendChild(btn);
        });
    }
    initPasswordToggles(document);
});
