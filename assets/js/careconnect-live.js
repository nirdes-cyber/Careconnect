/**
 * CareConnect Seamless Silent Background Sync (every 2 seconds)
 * Refreshes live portal data, KPIs, badges, lists, and tables silently:
 *  - ZERO full-page flash or scroll jump
 *  - NEVER interrupts typing, open modals, open drawers, or dropdowns
 *  - Skips DOM writes completely when content has not changed
 *  - Uses an in-flight lock + pauses when the browser tab is hidden
 */
(function () {
    'use strict';

    var INTERVAL_MS = 2000;
    var inFlight = false;
    var submitting = false;

    // Do not run on dedicated chat page (it already has its own lightweight JSON poller)
    // or login/register/forgot-password pages (nothing live to refresh).
    var path = window.location.pathname || '';
    if (/session-chat\.php$/i.test(path)) {
        return;
    }

    document.addEventListener('submit', function () {
        submitting = true;
        setTimeout(function () { submitting = false; }, 4000);
    }, true);

    function isUserBusy() {
        if (document.hidden || submitting || inFlight) return true;

        var active = document.activeElement;
        if (active && /^(INPUT|TEXTAREA|SELECT)$/i.test(active.tagName)) {
            return true;
        }
        if (active && active.isContentEditable) return true;

        if (document.querySelector('.cc-modal-backdrop.open')) return true;
        if (document.querySelector('.cc-sidebar.open, .mobile-sidebar.open')) return true;
        if (document.querySelector('.nav-dropdown.active')) return true;

        try {
            var sel = window.getSelection();
            if (sel && sel.toString().length > 0) return true;
        } catch (e) {}

        return false;
    }

    function containerHasDirtyInput(el) {
        var fields = el.querySelectorAll('input, textarea, select');
        for (var i = 0; i < fields.length; i++) {
            var f = fields[i];
            var type = (f.type || '').toLowerCase();
            if (type === 'hidden' || type === 'submit' || type === 'button') continue;
            if (type === 'checkbox' || type === 'radio') {
                if (f.checked !== f.defaultChecked) return true;
            } else if (f.value !== f.defaultValue) {
                return true;
            }
        }
        return false;
    }

    function normalizeHtml(html) {
        return html.replace(/\s+/g, ' ').trim();
    }

    function syncSelector(doc, selector, skipIfFormDirty) {
        var currentNodes = document.querySelectorAll(selector);
        var nextNodes = doc.querySelectorAll(selector);
        if (!currentNodes.length || currentNodes.length !== nextNodes.length) return;

        for (var i = 0; i < currentNodes.length; i++) {
            var cur = currentNodes[i];
            var nxt = nextNodes[i];

            if (skipIfFormDirty && containerHasDirtyInput(cur)) continue;

            // Avoid re-triggering entrance animation on silently synced regions
            if (normalizeHtml(cur.innerHTML) !== normalizeHtml(nxt.innerHTML)) {
                var prevAnim = cur.style.animation;
                cur.style.animation = 'none';
                cur.innerHTML = nxt.innerHTML;
                // Keep live counters showing their exact new target immediately
                cur.querySelectorAll('.counter[data-target]').forEach(function (c) {
                    c.textContent = c.getAttribute('data-target');
                });
                void cur.offsetWidth;
                cur.style.animation = prevAnim;
            }
        }
    }

    function syncBadges(doc) {
        // Update header notification/pending badge inside nav-right & nav-links without touching dropdown state
        var curBell = document.querySelector('.top-nav .nav-right a[title="Notifications"]');
        var nxtBell = doc.querySelector('.top-nav .nav-right a[title="Notifications"]');
        if (curBell && nxtBell && normalizeHtml(curBell.innerHTML) !== normalizeHtml(nxtBell.innerHTML)) {
            curBell.innerHTML = nxtBell.innerHTML;
        }

        syncSelector(doc, '.cc-sb-nav', true);
        syncSelector(doc, '.top-nav .nav-links', true);
        syncSelector(doc, '.cc-mobile-bottom-nav', true);
    }

    function performSilentSync() {
        if (isUserBusy()) return;
        inFlight = true;

        var ctrl = window.AbortController ? new AbortController() : null;
        var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, 4500) : null;

        fetch(window.location.href, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'X-CareConnect-Live': '1',
                'X-Requested-With': 'XMLHttpRequest'
            },
            signal: ctrl ? ctrl.signal : undefined
        })
        .then(function (res) {
            if (!res.ok || res.redirected) return null;
            var ct = res.headers.get('content-type') || '';
            if (ct.indexOf('text/html') === -1) return null;
            return res.text();
        })
        .then(function (html) {
            if (!html || isUserBusy()) return;
            var parser = new DOMParser();
            var doc = parser.parseFromString(html, 'text/html');

            // Bail safely if server returned login screen
            if (!doc.querySelector('main.main-content')) return;

            syncBadges(doc);

            // Sync safe live content regions across User, Doctor, and Admin dashboards/lists
            var regions = [
                '.cc-kpi-grid',
                '.cc-dash-grid',
                '.cc-hero-badge-card',
                '.posts-container',
                '.table-container',
                '.reports-stats',
                '.appt-stats',
                '.appt-grid',
                '.cc-live-list',
                '.page-header-stats',
                '.cc-pagination'
            ];
            regions.forEach(function (sel) {
                syncSelector(doc, sel, true);
            });
        })
        .catch(function () {
            // Silent fail — never interrupt user experience
        })
        .finally(function () {
            if (timer) clearTimeout(timer);
            inFlight = false;
        });
    }

    setInterval(performSilentSync, INTERVAL_MS);
})();
