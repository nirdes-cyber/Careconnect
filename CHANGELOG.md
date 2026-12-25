# Changelog

All notable changes to **CareConnect: Anonymous Mental Health Support and Counseling System** are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [6.4.0] — 2026-12-25
### Added
- **Create Account / Continue with Google OAuth 2.0 (`includes/google_auth.php`, `public/google-auth.php`, `public/google-callback.php`, `public/google-complete.php`):** Zero-dependency Google OAuth 2.0 flow with CSPRNG CSRF `state`, verified-email checks, `google_id` & `auth_provider` schema columns (`database/careconnect.sql`, `database/schema_sqlite.sql`, idempotent `cc_ensure_google_schema()`), 2FA support, and role-completion step (`Psychologist` NMC license/specialization & `Partner Organization` onboarding). Newly registered Google accounts notify Super Admin immediately, receive a registration confirmation email, and stay on `public/pending-verification.php` until approved.
- **Google Sign-In Buttons (`public/login.php`, `public/register.php`):** Added `Continue with Google (@gmail.com)` and dynamic role-aware `Create Account with Google (@gmail.com)` buttons alongside `.env.example` & `config/config.php` (`GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`).
- **Strict `@gmail.com` Policy (`cc_is_gmail_address()` in `includes/auth.php`):** Strictly rejects non-`@gmail.com` email addresses across both public registration and Google OAuth, while preserving login compatibility for existing seeded/organization accounts.
- **Admin Dashboard 1-Click Quick-Approve & Email/OAuth Diagnostics (`admin/admin-dashboard.php`, `admin/admin-settings.php`):** Added `quick_approve` buttons right inside the Admin Dashboard Pending Queue (up to 15 pending accounts), a **Vercel Ephemeral SQLite Warning Banner** when Cloud MySQL (`DB_HOST`) isn't connected yet, and live **Email Dispatch (SMTP) + Google OAuth Status + Send Test Email** panel in Admin Settings.
- **Multipart HTML + Plain-Text Approval & Rejection Emails (`includes/mailer.php`):** Upgraded `cc_smtp_send()` with `AUTH PLAIN` fallback, clean branded HTML + plain-text `multipart/alternative` emails, `cc_send_rejection_email()`, and `cc_mail_status_note()` feedback on every Admin verification/approval flash message.

### Fixed
- **Admin Approval Queue Ordering (`admin/admin-users.php`, `admin/admin-psychologists.php`, `admin/admin-organizations.php`):** Floated all `pending` users, psychologists, and partner organizations strictly to the top of every list (`Pending Approval` spotlight banners + filter links) so new registrations never get buried under verified accounts.
- **Verified:** Syntax check (`109` PHP files — `0` errors) and full automated test suites (`327 / 327` passing across `tests/test_v6_features.php`, `tests/run_tests.php`, `tests/test_v5_multitenant.php`, `tests/test_v4_features.php`, and `tests/test_websocket.php`).

## [6.3.0] — 2026-12-24
### Added
- **Dedicated Approval Waiting Gate (`public/pending-verification.php`):** Newly registered users, psychologists, and organization admins log in using the exact email and password they chose during signup, land on **"Waiting for Your Verification"** (showing live approval status, reviewer notes if rejected, optional ID/credential upload, `Check Approval Status`, Nepal Helpline `1166`, and Logout), and are strictly blocked from accessing their role dashboards until approved by a Super Admin (`is_account_approved()`, `login_destination_for_user()`, `redirect_by_role()`, `require_role()` in `includes/auth.php`).
- **Partner Organization Self-Registration (`public/register.php` & `admin/admin-organizations.php`):** Added `Partner Organization` signup option (`org_name`, `org_type`, `org_location`) creating a `pending` organization (`database/careconnect.sql`, `database/schema_sqlite.sql`) plus a 1-click **`Approve & Activate`** action, Pending badge, and Pending Verification Queue card inside the Super Admin portal (`admin/admin-dashboard.php`, `includes/layouts/admin_header.php`).
- **Automated Registration & Approval Email Alerts (`includes/mailer.php`, `.env.example`):** Added zero-dependency pure PHP authenticated SMTP TLS/SSL client (`cc_smtp_send()`) plus `cc_send_registration_email()` (sent immediately when a user/doctor/organization registers) and `cc_send_approval_email()` (sent immediately when Super Admin approves an account in `admin/admin-users.php`, `admin/admin-view-user.php`, `admin/admin-psychologists.php`, `admin/admin-view-psychologist.php`, and `admin/admin-organizations.php`), with dev `storage/logs/mail.log` fallback when `MAIL_ENABLED=false`.
- **App-Grade Mobile Session Chat Layout (`assets/css/careconnect-ui-v2.css?v=6.4`, `dashboard/userdash/session-chat.php`, `psychologist/session-chat.php`):** Redesigned mobile (`<= 768px`) chat into a full-screen `100dvh` flex view (`body.cc-chat-page`) with compact `← Messages` action row, hidden sticky footer/bottom-nav overlap, cleanly wrapping anti-leak notice bar (`.cc-chat-safety-bar`), proper `[hidden] { display: none !important; }` visibility for `#ccWsError`, and constrained flex composer (`width: 0; min-width: 0`) so the `Send` button stays cleanly inside mobile viewports (`390×844` verified with zero horizontal overflow).

### Fixed
- **Super Admin Notification Routing Bug (`includes/notifications.php`):** Fixed `notify_admins()` querying only `role = 'admin'`; updated to `role IN ('admin', 'super_admin') AND status = 'active'` so Super Admins now receive instant in-app verification alerts whenever any User, Psychologist, or Partner Organization registers (including users without an uploaded ID document yet).
- **Verified:** Syntax check (`105` PHP files — `0` errors), full automated test suites (`312 / 312` passing across `tests/run_tests.php`, `tests/test_v6_features.php`, `tests/test_v5_multitenant.php`, `tests/test_v4_features.php`, `tests/test_websocket.php`), and live mobile (`390×844`) browser QA screenshot verification on `session-chat.php`.

## [6.2.0] — 2026-12-24

### Added & Fixed
- **Vercel Serverless Live Deployment (`vercel.json`, `api/index.php`, `.vercelignore`, `VERCEL_DEPLOY.md`):**
  - Deployed CareConnect live at `https://careconnect-weld-mu.vercel.app/` via `vercel-php@0.7.3` (PHP 8.3) with strict allowlisted routing, path-traversal/null-byte protection, `rawurldecode()` fix for space-containing filenames (fixed `public/about.php` `About%20us%20img.png` `404`), and static asset/PWA/favicon serving with proper MIME & `Cache-Control` headers.
  - Added exclusive `flock()` SQLite cold-start bootstrap lock + `busy_timeout=5000` + `stderr` exception logging + universal SQLite `INSERT OR REPLACE` (`includes/helpers.php`, `includes/db_session.php`), eliminating Vercel Lambda `HTTP 500` errors.
- **Permanent Cloud MySQL TLS & DB-Backed Sessions (`includes/db_session.php`, `config/database.php`, `config/config.php`):**
  - Added `user_sessions` table (**22nd normalized table**), `CareConnectDbSessionHandler` (`SESSION_DRIVER=database`, auto-enabled on Vercel+MySQL), and optional `DB_SSL`/`DB_SSL_CA` TLS support for TiDB Cloud, Aiven, RDS, and DigitalOcean Managed MySQL.
- **Vercel Session Persistence & Upload Path Fixes (`includes/auth.php`, `includes/bootstrap.php`, `includes/helpers.php`):**
  - Added HMAC-SHA256 signed `HttpOnly; Secure; SameSite=Lax` `cc_auth` cookie fallback on Vercel ephemeral-disk mode so normal (`F5`) & hard (`Ctrl+Shift+R`) refreshes never log users out while enforcing 7-day (`168h`) expiry.
  - Added centralized traversal-proof **`upload_abs_path()`** helper mapping `uploads/{avatars,documents}` to `UPLOAD_AVATARS_DIR`/`UPLOAD_DOCS_DIR` across all 7 file checks (`helpers.php`, `avatar.php`, `org-logo.php`, `organization.php`, `organizations.php`, `download-document.php`) with `?v=<mtime>` cache-busting.
- **Crisp Emblem Favicons (`?v=6.2`):** Generated auto-trimmed heart-hands-brain emblem `favicon.ico` (`6.1 KB`, `32×32`+`64×64`), `favicon-32.png` (`1.6 KB`), `favicon-64.png` (`4.4 KB`), and `favicon-192.png` (`24.8 KB`) replacing the `748 KB` `logo.png` favicon across all 5 layout headers, standalone pages, offline page, and PWA manifest.
- **QA Tester Guide (`QA_TESTER_GUIDE.md`):** Created complete PDF-ready end-to-end testing guide with all 7 test accounts, live URLs, feature-by-feature checklists across all 5 roles, security/privacy negative tests, bug-report template, and sign-off table.

## [6.1.0] — 2026-12-24

### Added & Changed
- **Global Password Show / Hide Eye Toggle (`assets/js/careconnect-ui.js`, `assets/css/careconnect-app.css`):** Automatically adds an accessible `bi-eye` / `bi-eye-slash` toggle button inside every `<input type="password">` across public pages and all 4 portals (Login, Register, Reset Password, Settings, Org Doctors, Admin).
- **Post-Consultation Doctor Rating System (`doctor_ratings` table, `includes/helpers.php`, `dashboard/userdash/appointments.php`, `psychologist/psychologist-dashboard.php`, `public/organization.php`):**
  - Members can rate their own completed counseling sessions `1–5` stars with optional anonymous feedback (`UNIQUE(appointment_id)`, IDOR-protected).
  - Automatically recalculates `users.rating`, displaying live star ratings & review counts on the doctor dashboard and public organization profile pages.
- **Silent Private Clinical Care Flags (`clinical_flags` table):**
  - **100% Hidden from Users:** Masked internal `flagged`/`hidden` post statuses as `Pending` across `my-posts.php` and `user-dashboard.php` (`cc_user_visible_post_status()`), and excluded all `clinical_flags` from every user view and GDPR JSON export so members never feel judged or hesitant to share openly.
  - **Doctor-Raised Private Flags:** Added `Private Care Flag` modal inside `psychologist/session-chat.php` and silent `clinical_flags` creation on `psychologist/psychologist-posts.php` (automatically links `organization_id` when doctor belongs to an organization).
  - **Scoped Staff Visibility:** Verified doctors see flags anonymously in `public/patient-history.php`; `org_admin` sees **strictly anonymized, org-scoped** alerts inside `org/org-appointments.php` (with `Care Alerts` pill on `org-dashboard.php` & `Mark Resolved`); `super_admin` monitors & resolves all flags across all orgs in `admin/admin-watchlist.php`.
- Extended `tests/test_v6_features.php` (**64 / 64 PASS**; grand total **296 / 296 PASS** across `102 PHP files — Errors: 0`).

## [6.0.0] — 2026-12-24

### Added
- **Two-Factor Authentication — RFC 6238 TOTP & Recovery Codes (`includes/totp.php`, `public/verify-2fa.php`):**
  - Pure PHP, zero-dependency 6-digit TOTP authentication (`SHA-1`, 30s window, `±1` skew tolerance) with **AES-256-GCM secret encryption at rest** using dedicated `.env` key `TOTP_ENC_KEY` (never hardcoded, never sent to external QR APIs).
  - 8 single-use `XXXX-XXXX` recovery codes stored strictly as SHA-256 hashes; login defers session creation until `public/verify-2fa.php` passes (rate-limited with HTTP `429`).
  - Integrated into Settings across all 4 portals (Member, Psychologist, Admin/Super Admin, Org Admin).
- **Offline-Safe SVG Mood Trend & Volume Charts (`includes/charts.php`):**
  - Added 7/14/30-day interactive inline SVG **Mood Trend Chart** (min/avg/peak/streak + distribution pills) to `dashboard/userdash/user-dashboard.php` and anonymized 14-day trend summary to `public/patient-history.php`.
  - Added 7/14-day **Session Volume Bar Chart** to `org/org-dashboard.php`.
- **Installable PWA Support (`manifest.webmanifest`, `public/sw.js`, `public/offline.html`):**
  - Safe static-only Service Worker: never caches authenticated HTML, PHP APIs, CSRF tokens, or PHI/chat responses; network-first navigation with offline fallback featuring **1166 Helpline**.
- **Public Verified Partner Centers Directory & Organization Profile (`public/organizations.php`, `public/organization.php`, `public/org-logo.php`):**
  - Public searchable/filterable directory (`hospital`, `clinic`, `school`, `government`, `ngo`, `other`) with verified badges, operating hours, services, active wellness camps, doctor roster with direct `Book Session` links, and rate-limited + honeypot-protected **Direct / Anonymous Inquiry Form** (`org_inquiries`).
  - Added `Centers` link in public header & `Partner Centers` link in Member sidebar and dashboard quick pills.
- **Full Organization Operations Portal Upgrade (`org/`):**
  - New pages: `org/org-appointments.php` (strictly anonymized booking schedule — zero patient PII), `org/org-inquiries.php` (`new`/`in_progress`/`resolved` workflow, cross-tenant IDOR protected), `org/org-announcements.php` (publish/archive wellness camps & notices), `org/org-profile.php` (public showcase editor, logo upload, `EN/नेपाली` switcher, password & 2FA).
  - Upgraded `org/org-dashboard.php` (4 KPIs, Session Volume chart, Recent Inquiries, Specialist Workload, Access Activity) and `org/org-doctors.php` (inline schedule/specialization editor + anonymized session counts).
- **New Automated Test Suite (`tests/test_v6_features.php`):** **52 / 52 PASS** covering unit tests (TOTP crypto, AES-256-GCM, SVG XSS escaping), integration tests (Org portal, public directory, announcements, inquiries, 2FA E2E), security tests (anonymity, cross-tenant IDOR, honeypot, `javascript:` URL block, HTTP `429` rate limit, zero hardcoded secrets).

### Fixed
- `org/org-profile.php`: Fixed `safe_external_url()` check (`=== null` instead of `=== ''`) so `javascript:` URLs are strictly rejected without overwriting profile visibility.
- `public/organization.php` & `public/verify-2fa.php`: Preserved real `HTTP 429` response status on rate-limit bursts instead of overwriting with `302` redirect.

## [5.2.0] — 2026-12-24

### Added
- **Supportive Wellness Watchlist & Distress Monitoring (`includes/safety_watch.php`, `admin/admin-watchlist.php`):**
  - Rule-based early-care engine detecting repeated sad/distressed posts, back-to-back Depression/Anxiety posts, low mood streaks, and English/Romanized-Nepali/Devanagari crisis keywords (last 14 days).
  - Surfaces a **`Suggested Wellness Monitoring`** alert card on Super Admin Dashboard (`admin/admin-dashboard.php`) and live count badge on left sidebar (`Watchlist`).
  - Strictly `super_admin`-only page (`org_admin`, doctors, and users blocked) with transparent reasons, Care Priority Score (`0–100`), **1-click `Send Care & 1166`**, `History`, `Profile`, and `Reviewed` audit logging.
  - Real-time crisis check inside `dashboard/userdash/create-post.php`: alerts Super Admin immediately and shows comforting 24/7 Nepal Helpline **1166** banner to the user right away.

## [5.1.0] — 2026-12-24

### Fixed & Added
- **Super Admin Avatar Visibility Bug Fix (`public/avatar.php` & `public/print-report.php`):** Updated hardcoded `role === 'admin'` checks to `is_super_admin($viewer)` (plus `org_admin` access for own org's doctors), fixing broken/403 user profile photos when viewed by Super Admin. Also unlinks old replaced avatar files on upload (`dashboard/userdash/profile.php`).
- **Complete Favicon Coverage:** Added `rel="icon"` and `apple-touch-icon` to standalone pages (`public/patient-history.php`, `public/print-report.php`) and all layout headers (`user_header.php`, `psych_header.php`, `admin_header.php`, `org_header.php`, `public_header.php`).
- **English ↔ नेपाली Language Switcher (`includes/i18n.php`, `public/set-lang.php`):** Added zero-dependency `EN / नेपाली` selector inside User, Psychologist, and Admin Settings pages (session + 1-year cookie persistence) translating sidebar navigation & common labels smoothly.

## [5.0.0] — 2026-12-24

### Added
- **7-Day (168-Hour) Persistent Login with Automatic Logout:** Added `SESSION_ABSOLUTE_TIMEOUT=604800` and `SESSION_IDLE_TIMEOUT=604800` (`.env`, `.env.example`, `config/config.php`), `$_SESSION['_login_at']` tracking (`includes/auth.php`), and automatic session destruction + login redirect after 168 hours (`includes/bootstrap.php`).
- **Multi-Tenant Organizations (B2B / B2G SaaS Ready):** Added `organizations` table and `users.organization_id`, supporting `hospital`, `clinic`, `school`, `government`, `ngo`, and `other` organizations (`database/careconnect.sql`, `database/schema_sqlite.sql`, `database/seed.php`).
- **Super Admin Tower (`admin/admin-organizations.php`):** Exclusively for `super_admin` (`admin@careconnect.com`) to create organizations, assign `org_admin` accounts, suspend/activate orgs, and monitor **every doctor addition & access grant/revoke** across all organizations.
- **Isolated Organization Admin Portal (`org/`):** Added `org/org-dashboard.php`, `org/org-doctors.php`, `org/org-activity.php`, and `includes/layouts/org_header.php` / `org_footer.php` strictly isolated to each admin's `organization_id` (zero cross-tenant IDOR; strictly blocked from Super Admin `admin/` tower).
- **Patient Previous Consultation History (`public/patient-history.php`):** Strictly accessible only to **verified doctors with a clinical relationship** (session/shared report, **zero patient PII leaked**) and **`super_admin`** (`403` for users, org admins, unverified/unrelated doctors). Linked from `psychologist/messages.php`, `psychologist/session-chat.php`, `psychologist/reports.php`, and `admin/admin-view-user.php`.
- Added automated suite `tests/test_v5_multitenant.php` (**23/23 PASS**; grand total **222/222 PASS** across `87 PHP files — Errors: 0`).

## [4.3.1] — 2026-12-23

### Changed
- **Clickable Company Branding Link:** Linked **`Aarambha Core Technology`** to `https://aarambhacoretechnology.com/` (`target="_blank" rel="noopener noreferrer"`) across all 4 footers (`user_footer.php`, `psych_footer.php`, `admin_footer.php`, `public_footer.php`) with crisp `.footer-powered-link` hover styling (`careconnect-ui-v2.css?v=4.3.1`).
- **Documentation Sync:** Updated `PROJECT_UPDATE_REPORT.md` to `v4.3.1` with fixed sticky footer, company branding link, and `79 PHP files — Errors: 0` verification status.

## [4.3.0] — 2026-12-23

### Changed
- **Fixed Sticky Footer & Aarambha Core Technology Branding (`?v=4.3`):** Upgraded dashboard footers (`user_footer.php`, `psych_footer.php`, `admin_footer.php`, `careconnect-ui-v2.css`) to a slim **`position: fixed; bottom: 0`** bar (always visible when scrolling up or down, synchronized cleanly with `Ctrl + B` sidebar collapse `260px` ↔ `76px`, with safe `padding-bottom` on `<main>` so content is never obscured; cleanly non-overlapping above the mobile bottom tab bar on `<= 768px`).
- Added **`CareConnect · Powered by Aarambha Core Technology`** attribution to all 3 dashboard footers and the public site footer (`public_footer.php`).

## [4.2.0] — 2026-12-23

### Security & Documentation
- **Atomic Sliding-Window Rate Limiter (`includes/rate_limit.php`):** Applied `flock(LOCK_EX)` rate limiting with `HTTP 429 Too Many Requests` + `Retry-After` headers across `public/login.php` (lockout response), `public/forgot-password.php` (per-IP & per-email), `public/register.php` (per-IP), and `public/contact.php` (per-IP). All thresholds configurable via `.env`.
- **Anti-Bot Honeypots & Proxy-Safe IP Resolution (`includes/helpers.php`):** Added `honeypot_field()` / `honeypot_triggered()` on Register and Contact forms and `TRUSTED_PROXIES`-guarded `X-Forwarded-For` handling in `client_ip()`.
- **Expanded Security Headers (`includes/bootstrap.php`):** Added `X-Permitted-Cross-Domain-Policies: none`, `Cross-Origin-Opener-Policy: same-origin`, `Cross-Origin-Resource-Policy: same-origin`, and non-breaking `Content-Security-Policy-Report-Only`.
- Added PDF-ready documentation report: **`PROJECT_UPDATE_REPORT.md`** summarizing `v1.0.0` → `v4.2.0`.

## [4.1.0] — 2026-12-23

### Changed
- **Smart Notification Routing (Zero Noise):**
  - Removed chat message alerts from the `Notifications` bell/page (`dashboard/userdash/session-chat.php`, `psychologist/session-chat.php`, `websocket/server.php`); unread chat messages now appear strictly inside the **`Messages`** sidebar badge and thread inbox.
  - Added `notify_verified_psychologists()` and `notify_active_users()` helpers in `includes/notifications.php`.
  - New anonymous user posts notify **only verified doctors** with a direct link to `psychologist/psychologist-posts.php?status=new` (so doctors can reply right away, zero PII leaked).
  - When Admin verifies a new psychologist (transition to `verified` only — never on unverified registration and never duplicated on re-verify), all active users receive a **`New Verified Doctor Available!`** notification linking to `dashboard/userdash/appointments.php` (`admin/admin-psychologists.php`, `admin/admin-view-psychologist.php`).

## [4.0.0] — 2026-12-23

### Added
- **Dedicated Sidebar `Messages` Inbox & Ongoing Post-Session Chat:** Added `dashboard/userdash/messages.php` and `psychologist/messages.php` directly inside the left sidebar with live unread message badges. Messaging now stays open even after a session is marked `completed` (both HTTP & WebSocket). Added sender-only message delete button.
- **Anti-Leak Privacy Guard (`includes/message_guard.php`):** Blocks & auto-deletes any message containing URLs/links/social handles, email addresses, or phone/contact numbers (including spaced/dashed `+977` and Devanagari numerals `०-९`) across both HTTP POST and real-time WebSocket chat, logging anonymized counts to `message_violations`.
- **Patient Clinical Reports, Doctor Auto-Report Generator & Consent Sharing:** Added `patient_reports` & `report_shares` tables, `dashboard/userdash/reports.php` (view reports, add personal health notes, share anonymously with another verified doctor, 1-click revoke), `psychologist/reports.php` (1-click auto-report draft from session + 7-day mood snapshot, authored reports, `Shared With Me` inbox), and `public/print-report.php` (RBAC/IDOR-safe printable PDF view).
- **Payment Integration-Ready Foundation (`includes/payments.php`):** Added `payment_transactions` table, `.env.example` gateway placeholders (`eSewa`, `Khalti`, `Stripe`), `dashboard/userdash/payments.php`, and `psychologist/earnings.php`.
- Added automated test suite `tests/test_v4_features.php`.

## [3.3.0] — 2026-12-23

### Changed
- **Sticky-Bottom Color-Graded Full-Width Dashboard Footer (`?v=3.3`):** Moved `<footer class="main-footer cc-footer">` cleanly outside `<main>` across User, Psychologist, and Admin portals and upgraded `body.has-sidebar` to a full-height flex column (`min-height: 100dvh; main { flex: 1 0 auto }`) so the footer stays permanently anchored to the bottom edge (never floating mid-page on short views).
  - Full-width edge-to-edge bar smoothly aligned to sidebar expand/collapse (`260px` ↔ `76px` on `Ctrl + B`).
  - Role-specific subtle color grading + `2px` top gradient accent bar (Member indigo-mint, Doctor teal-indigo, Admin slate-indigo) with crisp Light & Dark mode pill links and role tags.
  - Full mobile responsiveness (`<= 768px`) with safe clearance above the floating bottom tab bar.

## [3.2.0] — 2026-12-23

### Changed
- **Unified Clean Flat Dashboard Footers:** Replaced legacy unaligned footer styling across **User**, **Psychologist**, and **Admin** portals (`includes/layouts/*_footer.php`, `assets/css/careconnect-ui-v2.css?v=3.2`) with a sleek flat rounded footer bar matching the `v3.1` dashboard aesthetic (26px logo, divider, portal copyright, pill-hover links, `Helpline 1166` / `Health` quick links, full dark-mode support, and clean centered mobile stacking above the bottom nav bar).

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
