# Changelog

All notable changes to **CareConnect: Anonymous Mental Health Support and Counseling System** are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [3.1.0] — 2026-12-23

### Security & Hardening
- **WebSocket Daemon Hardening (`websocket/server.php`, `assets/js/careconnect-ws-chat.js`):** Switched browser authentication to first-frame JSON `{type:"auth", token}` (no bearer token in URL/logs); enforced exact-port `Origin` matching (anti-CSWSH) + `--allow-no-origin` test-only flag; live `JOIN users` check requiring active account & verified psychologist status; RFC 6455 masking/FIN/RSV frame enforcement; global (`200`) & per-IP (`20`) connection caps; per-user chat & typing rate limits; room-switch re-auth block; `db(true)` MySQL reconnect helper.
- **Auth & Config Hardening:** Fail-closed `!APP_DEBUG` error handler (`includes/bootstrap.php`), conditional HSTS header, strict key separation for `WS_SHARED_SECRET` + `SESSION_SECURE` default `true` in production (`config/config.php`), atomic `flock()` multi-scope login rate limiting (pair/account/IP) + timing-safe dummy bcrypt verification (`includes/auth.php`), sanitized password-reset host URL (`public/forgot-password.php`), unverified doctor badge gate (`includes/layouts/psych_header.php`), and expanded `.htaccess`/`.gitignore` deny rules.

### Fixed (UX & Messaging Bugs)
- Draft-preserving `try/catch` WS send, safe reconnect resetting only on `authenticated`, `online`/`visibilitychange` retry, typing auto-expiry & clear on disconnect/blur/empty input, Nepali IME `isComposing` Enter guard, whitespace submit guard, `inFlight` poll lock + stop on 401/403/404 + live `completed` session lock.
- Fixed wide-screen `1220px` alignment for `.cc-welcome-strip`/`.cc-quick-pill-bar`/`.cc-helpline-flat`, mobile chat header badge wrapping, `pre-wrap` message rendering, `overflow-wrap: anywhere`, dark-mode danger icon contrast, `:focus-visible` mood outline, `rescheduled` session sort priority, Admin `Report Resolution` zero state, and `Clear Search` empty state.

## [3.0.0] — 2026-12-23

### Added
- **Real-Time WebSocket Messaging (Doctor ↔ User):** Added zero-dependency pure PHP RFC 6455 WebSocket server (`websocket/server.php`, `websocket/start-ws.bat`, `websocket/.htaccess`), HMAC-SHA256 short-lived token helper (`includes/ws_token.php`), and browser client (`assets/js/careconnect-ws-chat.js`) with live typing indicators, peer online/offline presence, instant DB-persisted delivery, strict anonymity, CSWSH Origin protection, IDOR room verification, rate limiting, and seamless fallback to 2-second JSON polling when WS is offline.
- **Load Balancer Health Endpoint & Stress Test:** Added `public/health.php` (minimal non-sensitive JSON status with optional bearer-token diagnostics via `HEALTH_CHECK_TOKEN`), `tests/load_test.php` (dual-node round-robin concurrency test), and `tests/test_websocket.php` (WebSocket security, anonymity, and IDOR E2E test).
- **Hardened `.env` Secrets Management:** Added `APP_KEY`, `WS_SHARED_SECRET`, `WS_ENABLED`, `WS_HOST`, `WS_PORT`, `WS_PUBLIC_URL`, `WS_TOKEN_TTL`, `WS_ALLOWED_ORIGINS`, `SESSION_SAMESITE`, `SESSION_IDLE_TIMEOUT`, `HEALTH_CHECK_TOKEN`, and `MAIL_*` placeholders to `.env.example` and generated 256-bit local secrets inside `.env`. Blocked `websocket/` in root `.htaccess` and via `websocket/.htaccess`.

### Changed
- **Distinct Clean Flat `v3.0` Dashboards:** Redesigned **User** (sanctuary indigo accent, wellness progress bar, quick pills, direct `Private Chat` links), **Psychologist** (clinical teal accent, priority triage queue, `Chat` / `Transcript` shortcuts, helpful impact bar), and **Admin** (executive ops slate accent, platform health snapshot bars, health JSON link, pending verification queue & audit feed) while keeping the flat shadow-free design system (`?v=3.0`).

## [2.2.0] — 2026-12-23

### Changed
- **Clean Flat Design (Removed Heavy CSS Shadows):** Stripped heavy colored glow and drop-shadow effects across all icons (including KPI icon boxes), cards, hero banners, sidebar/nav items, badges, buttons, chat bubbles, and public/auth cards in `careconnect-ui-v2.css`, `careconnect-public-v2.css`, and `careconnect-app.css` (`?v=2.2`). Replaced elevation shadows with crisp `1px` borders for a simpler, calmer look while keeping minimal neutral depth on floating modals, dropdowns, tooltips, and mobile overlays.

## [2.1.0] — 2026-12-23

### Added
- **Unified Collapsible Left Sidebar (`Ctrl + B`):** Converted horizontal navigation bars across **User**, **Doctor (Psychologist)**, and **Admin** portals into a fixed left sidebar (`260px` expanded ↔ `76px` icon-only collapsed).
  - Toggle anytime via **`Ctrl + B`** (`Cmd + B` on Mac) or the sidebar header collapse button; state persists smoothly across page loads in `localStorage` with zero layout flash.
  - Collapsed icon-only mode displays centered icons, corner notification/pending badges, and crisp hover tooltips (`data-tooltip`).
  - Replaced heavy top nav links with a minimal slim top bar (page title + bell badge + theme toggle + avatar dropdown).
  - On mobile (`<= 1024px`), the sidebar becomes a smooth `100dvh` slide-over drawer opened by `#mobileMenuBtn`, paired with the floating bottom tab bar.
  - Updated `careconnect-live.js` to silently sync sidebar badges every 2 seconds without disturbing collapse/open state.

### Fixed
- **Sidebar Header Role Pill Clipping:** Stacked the `MEMBER` / `DOCTOR` / `ADMIN` pill cleanly beneath the `CareConnect` wordmark in `.cc-sb-brand-text` so it never truncates beside the collapse/close buttons on desktop (`260px`) or mobile (`274px`).
- **Mobile Filter Bar Vertical Stretch (`<= 480px`):** Fixed `.filter-group select` / `.btn-filter` height bug caused by `flex: 1 1 120px` in column flex mode on `admin-users.php`, keeping stacked controls crisp at `42px` height.
- Bumped `careconnect-ui-v2.css` cache-buster to `?v=2.1.1`.

## [2.0.0] — 2026-12-23

### Added
- **Major UI Overhaul (`v2.0` Calm × Linear × Headspace Design System):**
  - Completely redesigned `assets/css/careconnect-ui-v2.css` with aurora mesh backgrounds (light & obsidian dark mode), luminous frosted-glass cards with crisp 1px specular borders, dot-grid gradient hero banners with pulsing live eyebrow indicator, elevated gradient KPI cards, floating segmented navbar pill container, sleek floating mobile bottom tab bar, elevated chat bubbles, custom scrollbars, and tactile micro-interactions.
  - Added `assets/css/careconnect-public-v2.css` upgrading all public & auth pages (`index`, `about`, `features`, `works`, `faq`, `contact`, `login`, `register`, `forgot-password`, `reset-password`) to match the modern `Plus Jakarta Sans` visual language.
- **Seamless Silent 2-Second Background Live-Sync (`assets/js/careconnect-live.js`):**
  - Silently fetches & diffs live portal regions (KPIs, badges, notification bells, mobile bottom nav, dashboard queues, posts, appointments, admin tables, analytics stats, pagination) every **2 seconds** with zero flash, zero scroll jump, and zero interruption while typing, selecting text, or viewing open modals/drawers/dropdowns.
  - Upgraded `careconnect-ui.js` to use **event delegation** for modals and `data-confirm` forms so dynamically synced elements stay 100% interactive.
  - Accelerated private counseling `session-chat.php` live JSON polling from **4 seconds → 2 seconds**.
  - Added `?v=2.0` asset cache-busting query strings so updated CSS/JS load immediately without manual hard refresh.

## [1.7.0] — 2026-12-23

### Added
- **Live Auto-Sync Session Chat Polling:** Added `dashboard/userdash/session-chat-poll.php` and `psychologist/session-chat-poll.php` (read-only, IDOR-proof, strictly anonymous JSON endpoints) with 4-second visibility-aware polling using safe `textContent` rendering and a **Live** status pill in active chat headers.
- **View Transcript Button:** Added `View Transcript` button on `completed` appointment cards in both User and Psychologist portals so past counseling chat transcripts remain accessible read-only.

### Fixed
- **User Top Navbar Overlap (`1280x800`):** Moved User portal `Notifications` link to the compact bell icon button with unread red counter badge (matching Doctor & Admin portals), eliminating overlap between the active `Settings` pill and the dark-mode toggle button.

## [1.6.0] — 2026-12-23

### Added
- **In-App Private Anonymous Session Chat:** Added `session_messages` table (MySQL & SQLite), `dashboard/userdash/session-chat.php`, and `psychologist/session-chat.php` so confirmed counseling sessions happen confidentially inside CareConnect without exposing external Google/Zoom identities.
  - Strict IDOR ownership protection (only exact `user_id` or `psychologist_id` of that appointment can access).
  - Strict anonymity on psychologist view (displays `Anonymous Client` when `is_anonymous = 1`; never queries or prints real name, email, phone, or `sender_id`).
  - Read receipts, notification alerts, XSS escaping, CSRF protection, and read-only transcript after session completion.
  - Added **Private Chat** button directly on confirmed appointment cards in both User and Psychologist portals.
- **Documentation & Production Deployment Guide:** Synced `README.md` with all `v1.0.0–v1.6.0` features, `.env` configuration, security hardening, and step-by-step Production Deployment Checklist.

## [1.5.0] — 2026-12-23

### Added
- **Pagination System:** Added `paginate_meta()` and `render_pagination()` helpers in `includes/helpers.php` (preserving active search/status/category filters) and styled `.cc-pagination` in `assets/css/careconnect-ui-v2.css`. Enabled across `admin-users.php`, `admin-psychologists.php`, `admin-posts.php`, `psychologist-posts.php`, and `my-posts.php` (10 items/page).
- **GDPR Personal Data Export & Self-Service Account Deletion:** Added JSON personal data export (`dashboard/userdash/settings.php?export=json`, excluding `password_hash`, `id_document_path`, `avatar_path`) and password-confirmed self-service permanent account deletion.
- **Orphaned Upload Cleanup:** Added `safe_unlink_upload()` in `includes/helpers.php` and invoked it on both self-service deletion and Admin user/psychologist deletions (`admin-users.php`, `admin-psychologists.php`, `admin-view-user.php`, `admin-view-psychologist.php`).
- **Lightweight Mailer (`includes/mailer.php`):** Zero-dependency `send_app_email()` supporting PHP `mail()` when `MAIL_ENABLED=true` in `.env`, and safely logging outgoing messages to `storage/logs/mail.log` in dev mode. Integrated with `public/forgot-password.php`.

### Fixed
- **Audit Logging:** Added missing `log_audit()` call on `activate_psychologist` in `admin/admin-psychologists.php`.

## [1.4.0] — 2026-12-23

### Added
- **Forgot / Reset Password Flow:** Added `password_resets` table (MySQL & SQLite) storing SHA-256 hashed single-use tokens with 30-minute expiration, `public/forgot-password.php`, `public/reset-password.php`, and *"Forgot password?"* link on `public/login.php`. Anti-enumeration neutral response, invalidates previous unused tokens, clears brute-force lockouts on reset, and shows a clear dev-only preview link when `APP_ENV=development`.
- **Stronger Password Policy:** Added `validate_strong_password()` (min 8 chars with letter + number) enforced across registration, password reset, and all 3 settings pages, plus `session_regenerate_id(true)` and `log_audit()` on password changes.
- **Psychologist & Admin Notification Inboxes:** Added `psychologist/psychologist-notifications.php` and `admin/admin-notifications.php` with bell icon unread badges in top nav and mobile drawer, and wired `notify_replies`, `notify_appointments`, and `notify_system` preference checks inside `create_notification()`.
- **Appointment Double-Booking Prevention:** Added conflict checks on both booking and rescheduling (blocks same psychologist/date/time for active bookings), shared `APPOINTMENT_TIME_SLOTS` allowlist, strict `YYYY-MM-DD` validation and `meeting_link` clearing on reschedule, and an anonymity privacy tip on external session links.
- **Enhanced Moderation Workflow:** Added actual post/reply content preview, one-click Hide Post / Hide Reply actions, reporter notifications, and automatic target status restore on dismissal in `admin/admin-posts.php`, plus duplicate open-report guard in `dashboard/userdash/replies.php`.

## [1.3.0] — 2026-12-22

### Fixed (Mobile, QA & Multi-Agent Audit)
- **Mobile Hamburger Menu Click Blocker:** Fixed `.mobile-sidebar` and `.mobile-overlay` both sharing `z-index: 999` (backdrop was intercepting clicks over every drawer link). Set `.mobile-overlay` to `z-index: 1090` (`pointer-events: none` when inactive) and `.mobile-sidebar` to `z-index: 1100` (`height: 100dvh`, `bottom: 0`), and aligned resize threshold in `assets/js/careconnect-ui.js` to `1120px`. Verified live in mobile `390x844` browser testing (all 7 drawer links + 5 bottom nav links working).
- **Mobile Layout & Stacking:** Prevented horizontal overflow (`overflow-x: clip`), raised `.top-nav` (`z-index: 400`) above `.cc-mobile-bottom-nav` (`z-index: 300`), kept `.portal-pill` visible on mobile, collapsed nested `.cc-form-row` cleanly at `<= 820px`, added `max-height: calc(100dvh - 70px); overflow-y: auto` on public mobile `.nav__links.open`, and made `#menu-btn`, `#mobileMenuBtn`, `#mobileSidebarClose` keyboard-accessible with `aria-label`.
- **Login/Register Icon & Autocomplete:** Replaced missing RemixIcon `ri-incognito-line` with `ri-eye-off-line` and added `autocomplete` attributes on auth forms.
- **JS & Dark Mode Polish:** Guarded `localStorage` in `try/catch`, scoped dark-mode toggle to dashboard portals (prevents dark-mode bleed on public legal pages), closed public nav & dropdown on `Escape`, stopped dropdown click bubbling, locked scroll when modals open, fixed unread notification `border-left` class (`.cc-notif-unread`), and added dark-mode contrast rules for form controls, badges, `.cc-btn-light`, and `.verify-ok` buttons.
- **Validation & State Guards:** Added server-side max-length checks in `my-posts.php` and `psychologist-replies.php`, `maxlength="255"` on `admin_note`, dynamic max upload MB text in `includes/uploads.php`, and confirmation dialogs on admin suspend/reactivate buttons.

### Security (Security Tester & PM Audit Remediation)
- **CLI-Only Guards:** Added `PHP_SAPI !== 'cli'` guards to `database/seed.php`, `tests/run_tests.php`, and `tests/check_syntax.php`, plus refused seeding default demo passwords when `APP_ENV=production` without `--force-prod`.
- **Internal Directory Protection:** Added deny-all `.htaccess` files inside `config/`, `includes/`, `database/`, and `tests/`; wrapped `php_flag engine off` in `<IfModule mod_php.c>` in `uploads/.htaccess` for PHP-FPM compatibility; blocked `HealLink/` prototype directory in root `.htaccess`.
- **Zero External PII Avatar Leak:** Replaced external `ui-avatars.com` GET requests in `includes/helpers.php` with locally generated inline SVG initials (`local_initials_svg()`).
- **Avatar Enumeration & Document Security:** Protected `public/avatar.php` with `require_login`/owner/admin/doctor authorization; added trailing `DIRECTORY_SEPARATOR` path-traversal guards to both `public/avatar.php` and `admin/download-document.php`; added MIME allowlist, `Cache-Control: no-store, private`, PDF attachment disposition, and `log_audit()` to `admin/download-document.php`.
- **Open Redirect & Log Injection:** Restricted `require_csrf()` referrer redirects to same-host URLs only and sanitized control characters/newlines in `app_log()`.
- **Psychologist Verification & Credential Tampering:** Blocked unverified psychologists from reading or flagging anonymous posts; required `phone` & `license_number` uniqueness checks, `experience_years` bounds (`0..60`), and automatic reset to `verification_status = 'pending'` when a verified psychologist edits their license number or credential document.
- **Appointment State Transitions & Audit Trail:** Blocked confirming/completing/cancelling invalid appointment states, set `status = 'pending'` when Admin rejects a psychologist, added audit logging for appointment/admin actions and CSV exports, and added CSV formula-injection neutralization.
- **Session Hardening:** Enabled `session.use_strict_mode = 1`, `session.use_only_cookies = 1`, 60-minute idle timeout, subdirectory-safe 500 error `Return Home` link, and fixed `public/logout.php` to use `SESSION_COOKIE_NAME`.

## [1.2.0] — 2026-12-22

### Fixed
- **Admin Undefined Variable Warnings:** Fixed `Warning: Undefined variable $user` and `Trying to access array offset on value of type null` in `includes/layouts/admin_header.php` when opening Users, Psychologists, Posts, Reports, Settings, View User, and View Psychologist pages.
  - Set `$user = $admin;` consistently across all 7 secondary admin pages.
  - Added defensive `$user` fallback guards in `admin_header.php`, `user_header.php`, and `psych_header.php`.
- **Admin Navbar Spacing:** Fixed crowding between the `ADMIN` portal pill and the `Dashboard` navigation link (`ADMINDashboard`), added balanced flex spacing and responsive breakpoints.
- **Test Suite Error Detection:** Upgraded `assert_no_php_errors()` in `tests/run_tests.php` to strip HTML tags and strictly catch `<b>Warning</b>:`, `Undefined variable`, `Undefined array key`, and `Trying to access array offset`.

### Security & Production Hardening
- Added `.env` (local, gitignored) and `.env.example` (deployment template) for externalized configuration (DB credentials, `APP_ENV`, `APP_DEBUG`, session flags, rate-limit settings).
- Added zero-dependency `.env` loader (`cc_load_env()` / `cc_env()`) in `config/config.php` while preserving server/test environment overrides.
- Added comprehensive `.gitignore` protecting `.env`, private uploads (`uploads/documents/*`, `uploads/avatars/*`), runtime logs, caches, SQLite test DBs, and editor files.
- Added root `.htaccess` and `storage/.htaccess` blocking direct HTTP access to dotfiles, `.env`, `.sql`, `.log`, `.md`, `config/`, `includes/`, `database/`, `tests/`, `storage/`, and `uploads/`, disabling directory listing, and setting security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`).
- Added environment-aware error handling and structured logging to `storage/logs/app.log` in `includes/bootstrap.php` (never exposes stack traces when `APP_ENV=production`).
- Added brute-force **login rate limiting** in `includes/auth.php` (locks out after `LOGIN_MAX_ATTEMPTS` failed attempts for `LOGIN_LOCKOUT_SECONDS`, clears on successful login).
- Added `safe_external_url()` validation for appointment `meeting_link` values in both Psychologist and User appointment views to prevent `javascript:` / `data:` XSS links.

### UI / UX Improvements
- Polished secondary tables, search/filter bars, action icon buttons, back links, report stat cards, and badges in `assets/css/careconnect-ui-v2.css` across Desktop, Mobile, and Dark Mode.
- Improved responsive breakpoints so the top navbar gracefully collapses to the mobile menu before links collide.

### Testing
- Added automated checks for `.env` / `.gitignore` / `.htaccess`, brute-force login lockout, and `safe_external_url()` XSS protection.

## [1.1.0] — 2026-12-22

### Added
- Unified modern responsive dashboard design system (`assets/css/careconnect-ui-v2.css`) with role-tailored hero banners, modern KPI grids, frosted-glass top nav, and complete dark-mode styling.
- Interactive emoji-based **Daily Mood Check-In** pill selector on the User Dashboard.
- Fixed translucent **mobile bottom navigation bar** with live unread/pending badges across User, Psychologist, and Admin portals.
- Enhanced `database/seed.php` to create `careconnect` database automatically on fresh MySQL and strip `--` comment headers before splitting SQL statements.

## [1.0.0] — 2026-12-21

### Added
- Initial full-phase Core PHP 8.2 + MySQL backend built on the existing `HealLink/` CareConnect UI design.
- Complete Public, User, Psychologist, and Admin portals with strict anonymity enforcement, identity verification workflow, admin-only document viewer (`admin/download-document.php`), moderation reports, daily wellness score, appointments booking/management, anonymized CSV exports, and CSRF/XSS/RBAC/PDO security controls.
- Automated syntax checker (`tests/check_syntax.php`) and end-to-end test suite (`tests/run_tests.php`) passing 108/108 checks.
