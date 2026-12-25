# CareConnect — Complete Project Update & Security Report

**Project Title:** CareConnect: Anonymous Mental Health Support and Counseling System  
**Version:** `v6.4.0` (Google OAuth Sign-In, Strict @gmail.com Policy, Multipart Approval Mailer & Admin Quick-Approve)  
**Date:** December 25, 2026  
**Live Test URL:** `https://careconnect-weld-mu.vercel.app/`  
**Tech Stack:** Core PHP 8.2 · MySQL (MariaDB / XAMPP) · SQLite (Isolated Automated Tests) · Pure PHP RFC 6455 WebSocket Server · Vanilla JS · Custom Flat CSS Design System  
**Repository:** `https://github.com/nirdes-cyber/Careconnect.git` (`main`)

---

## 1. Executive Summary

CareConnect evolved from a static final-semester prototype (`HealLink`) into a **full-stack, production-hardened anonymous mental health support and counseling platform** with three strictly separated portals:

1. **Member (User) Portal** — Anonymous posting, daily mood tracking, wellness score, verified doctor replies, appointment booking, dedicated `Messages` inbox (real-time WebSocket + post-session chat), clinical `Reports` & anonymous doctor-to-doctor sharing, and payment-ready billing.
2. **Psychologist (Doctor) Portal** — Credential verification gating, priority anonymous case triage queue, clinical replies, appointment management, dedicated `Messages` inbox, 1-click **Auto-Report Generator**, `Shared With Me` reports view, and anonymous `Earnings` ledger.
3. **Administrator Portal** — User & psychologist identity verification, protected document viewer, post/reply moderation, flagged report resolution, contact inbox, audit trail, platform health snapshot bars, analytics + anonymized CSV export, and `/public/health.php` load-balancer probe.

---

## 2. Version History & Major Milestones

| Version | Key Deliverables |
|---|---|
| `v1.0.0` | Full Core PHP 8.2 + MySQL backend across Public, User, Psychologist, and Admin portals with strict anonymity, CSRF, RBAC, and protected uploads. |
| `v1.1.0` | Unified responsive CSS (`careconnect-ui-v2.css`), emoji mood check-in, mobile bottom navigation bar, and XAMPP MySQL seeding fixes. |
| `v1.2.0` | `.env` zero-dependency loader, `.gitignore`, root `.htaccess`, production error logging, `CHANGELOG.md`, and brute-force login throttle. |
| `v1.3.0` | Multi-agent remediation (mobile drawer stacking, CLI-only guards, deny-all `.htaccess` files, local SVG initials avatars, session hardening, doctor verification gates). |
| `v1.4.0` | Single-use 256-bit password reset tokens, strong password policy, Doctor & Admin notifications, double-booking prevention, moderation quick actions. |
| `v1.5.0` | Pagination across tables/lists, GDPR JSON data export, self-service account deletion with disk cleanup, zero-dependency mail logger. |
| `v1.6.0`–`v1.7.0` | In-app private anonymous session chat (`session_messages`), IDOR-proof JSON polling, `View Transcript` access. |
| `v2.0.0`–`v2.2.0` | Silent 2-second live background sync (`careconnect-live.js`), collapsible left sidebar (`Ctrl + B`, `260px` ↔ `76px`), clean flat shadow-free UI overhaul. |
| `v3.0.0`–`v3.1.0` | Pure PHP RFC 6455 **WebSocket chat** (`websocket/server.php`), `.env` `APP_KEY`/`WS_SHARED_SECRET` key separation, distinct User/Doctor/Admin v3 dashboards, `public/health.php`, dual-node load-balancer stress test, and security/UX remediation. |
| `v3.2.0`–`v3.3.1` | Full-width **sticky-bottom color-graded footer** aligned to sidebar expand/collapse and responsive across mobile (`+21px` clearance above tab bar). |
| `v4.0.0` | Dedicated sidebar **`Messages`** inbox (post-session chat stays open), **anti-leak privacy guard** (links/emails/phones/Devanagari digits auto-blocked & deleted), **Patient Reports + Doctor Auto-Report Generator + Anonymous Sharing + Print/PDF**, and **Payment-Ready foundation (`eSewa`, `Khalti`, `Stripe`)**. |
| `v4.1.0` | **Smart Notification Routing** — chat alerts stay strictly in `Messages`; session bookings notify doctors; new user posts notify only verified doctors; newly verified doctors notify all active users (never on unverified registration). |
| `v4.2.0` | **Atomic Sliding-Window Rate Limiter** across Login (`HTTP 429`), Forgot Password, Register, and Contact forms; **honeypot anti-bot fields**; **trusted-proxy IP handling**; and **COOP / CORP / `X-Permitted-Cross-Domain-Policies` / `CSP-Report-Only`** headers. |
| `v4.3.0`–`v4.3.1` | **Fixed Sticky Dashboard Footers (`position: fixed; bottom: 0`)** always visible while scrolling up or down (`Ctrl + B` synced `260px` ↔ `76px`, non-overlapping above mobile bottom tab bar) + clickable **`CareConnect · Powered by Aarambha Core Technology`** link (`https://aarambhacoretechnology.com/`, `rel="noopener noreferrer"`) across all 3 dashboard footers and public site footer. |
| `v5.0.0` | **Multi-Tenant B2B/B2G SaaS + 7-Day (168h) Auto-Logout + Consultation History:** Added `organizations` table & `users.organization_id`, **Super Admin** tower (`admin/admin-organizations.php`) monitoring all orgs/admins/doctors/users & access grants, isolated **Organization Admin** portal (`org/` for hospitals, clinics, schools, local governments, NGOs — cross-tenant IDOR blocked!), **7-day (`604800s`) persistent login with automatic logout**, and **`public/patient-history.php`** (strictly for verified doctors & Super Admin — zero PII leak for doctors, `403` for users/org admins/unrelated doctors). |
| `v5.1.0` | **Super Admin Avatar Fix, Complete Favicon Coverage & EN/नेपाली Language Switcher:** Fixed `public/avatar.php` & `public/print-report.php` for `super_admin`, added `rel="icon"` + `apple-touch-icon` to standalone pages (`patient-history.php`, `print-report.php`) and all headers, and built zero-dependency **`EN / नेपाली` language switcher** (`includes/i18n.php`, `public/set-lang.php`) inside User, Psychologist, and Admin Settings. |
| `v5.2.0` | **Supportive Wellness Watchlist & Early-Care Monitoring:** Added `includes/safety_watch.php` (English / Romanized Nepali / Devanagari distress & crisis signal scorer) and `super_admin`-only `admin/admin-watchlist.php`, dashboard alert card, sidebar badge, instant **1166 Helpline** user banner on crisis posts, and 1-click gentle care outreach. |
| `v6.0.0` | **2FA/TOTP, SVG Mood Charts, PWA & Full Organization Partner Ecosystem:** Added zero-dependency RFC 6238 **2FA / TOTP** (`includes/totp.php`, `public/verify-2fa.php`, AES-256-GCM encrypted with `.env` `TOTP_ENC_KEY`, 8 SHA-256 recovery codes across all 4 portals), offline-safe **SVG Mood Trend & Volume Charts** (`includes/charts.php`), safe static-only **PWA** (`manifest.webmanifest`, `public/sw.js`, `public/offline.html`), **Public Partner Centers Directory & Profiles** (`public/organizations.php`, `public/organization.php`, `public/org-logo.php`), and upgraded **`org/` Portal** (`org-appointments.php` anonymized, `org-inquiries.php`, `org-announcements.php`, `org-profile.php`, inline doctor schedule editor). Fixed `safe_external_url()` `null` check & HTTP `429` inline rendering. Verified **102 PHP files — 0 errors** and **284 / 284 automated tests PASS**. |
| `v6.1.0` | **Global Password Eye Toggle, Doctor Star Ratings & Silent Private Care Flags:** Added automatic `bi-eye` / `bi-eye-slash` toggle on every password field (`careconnect-ui.js`, `careconnect-app.css`), **`doctor_ratings`** (`1–5` stars after completed sessions, IDOR-proof, recalculates `users.rating` shown on doctor dashboard & public org pages), and **`clinical_flags`** (strictly invisible to users — post `flagged` masked as `Pending`, excluded from GDPR export; visible to doctors, org_admin scoped/anonymized in `org-appointments.php`, and super_admin in `admin-watchlist.php`). Verified **102 PHP files — 0 errors** and **296 / 296 automated tests PASS**. |
| `v6.2.0` | **Vercel Live Deployment, Cloud MySQL TLS, DB Sessions, Emblem Favicons & QA Guide:** Configured `vercel.json` + `api/index.php` (`vercel-php@0.7.3`) live at `https://careconnect-weld-mu.vercel.app/`; fixed cold-start SQLite `flock()` lock, universal `INSERT OR REPLACE`, `rawurldecode()` space filenames (`About us img.png`), and static asset routing; added **`user_sessions`** DB session handler + `DB_SSL` TLS support (`includes/db_session.php`, `config/database.php`, `VERCEL_DEPLOY.md`); fixed Vercel `/tmp` avatar/upload checks via **`upload_abs_path()`** (7 spots) and refresh logout via HMAC-SHA256 `cc_auth` cookie; generated crisp `6.1 KB` emblem **`favicon.ico`** & multi-size PNGs (`?v=6.2`); and created PDF-ready **`QA_TESTER_GUIDE.md`**. Verified **104 PHP files — 0 errors** and live `HTTP 200` on Vercel (`0` 404/500 errors). |
| `v6.3.0` | **Approval Gate, Automated Registration/Approval Emails, Org Signup & Mobile Chat Overhaul:** Fixed `notify_admins()` (`role IN ('admin', 'super_admin')`) so Super Admin receives instant registration alerts for every new User, Psychologist, and Partner Organization; added **`public/pending-verification.php`** (*"Waiting for Your Verification"*) gating dashboard access until Super Admin approval; added **Partner Organization** signup + 1-click **`Approve & Activate`**; built authenticated SMTP TLS/SSL mailer (`includes/mailer.php`) sending registration & approval confirmation emails; and rebuilt **Mobile Session Chat (`390×844`)** into a full-screen `100dvh` flex experience (`body.cc-chat-page`, `careconnect-ui-v2.css?v=6.4`) with zero overlap or clipped `Send` button. Verified **105 PHP files — 0 errors**, **312 / 312 automated tests PASS**, and live `390×844` mobile browser QA. |
| `v6.4.0` | **Google OAuth (`@gmail.com` Only), Quick-Approve Queues & HTML SMTP Mailer:** Added zero-dependency **Create Account / Continue with Google** (`includes/google_auth.php`, `public/google-auth.php`, `public/google-callback.php`, `public/google-complete.php`) with CSPRNG `state`, `google_id`/`auth_provider` schema sync, and strict **`@gmail.com`** enforcement (`cc_is_gmail_address()`); floated `pending` Users, Psychologists & Organizations first with Admin Dashboard **`Approve`** buttons, Vercel `/tmp` SQLite warning banner, **`Send Test Email` & Google OAuth diagnostics** (`admin/admin-settings.php`), and `multipart/alternative` HTML+Text SMTP emails (`includes/mailer.php`). Verified **109 PHP files — 0 errors** and **327 / 327 automated tests PASS**. |

---

## 3. Database Architecture (22 Normalized Tables)

| # | Table | Purpose |
|---|---|---|
| 1 | `users` | Auth accounts, roles, verification status, encrypted bcrypt hashes, preferences, doctor credentials. |
| 2 | `posts` | Anonymous/public mental health posts with unique `anon_post_code` (`CC-YYYY-XXXXXX`). |
| 3 | `replies` | Verified psychologist responses linked to posts. |
| 4 | `appointments` | Counseling bookings with `booking_code` (`APT-YYYY-XXXXXX`) and double-booking checks. |
| 5 | `notifications` | Role-filtered system, verification, booking, and post alerts (no chat noise). |
| 6 | `reports` | Content moderation & flagged post/reply reports. |
| 7 | `mood_logs` | Daily emoji mood check-ins driving smoothed 7-entry wellness score. |
| 8 | `contact_messages` | Public Contact Us inquiries visible in Admin inbox. |
| 9 | `settings` | Global platform settings (support email, phone, helpline `1166`). |
| 10 | `audit_logs` | Security and moderation activity trail. |
| 11 | `password_resets` | SHA-256 hashed single-use expiring password reset tokens. |
| 12 | `session_messages` | Real-time private counseling chat messages (ongoing even after session ends). |
| 13 | `patient_reports` | Doctor auto-generated clinical summaries & patient personal health notes. |
| 14 | `report_shares` | Consent-based doctor-to-doctor sharing with anonymous toggle & instant revoke. |
| 15 | `payment_transactions` | Payment ledger ready for `eSewa`, `Khalti`, and `Stripe`. |
| 16 | `message_violations` | Privacy-safe log of blocked link, email, and phone-number attempts. |
| 17 | `organizations` | Multi-tenant organizations (`hospital`, `clinic`, `school`, `government`, `ngo`, `other`) with scoped `org_admin` & doctor access isolation plus public profile showcase fields. |
| 18 | `org_inquiries` | Direct & optional-anonymous inquiries sent from public organization profiles to `org_admin`. |
| 19 | `org_announcements` | Public wellness camps, workshops, notices, and schedule updates published by organizations. |
| 20 | `doctor_ratings` | Post-consultation `1–5` star anonymous ratings per completed appointment (`UNIQUE(appointment_id)`). |
| 21 | `clinical_flags` | Silent private care flags visible only to doctors, org_admin (org-scoped/anonymized), and super_admin — **never** shown to patients. |
| 22 | `user_sessions` | Persistent DB-backed 7-day (`168h`) login sessions for Vercel / cloud / multi-node deployments. |

---

## 4. Real-Time WebSocket Messaging & Privacy Guard

- **Server:** `websocket/server.php` (zero-dependency pure PHP RFC 6455, started via `websocket/start-ws.bat` or `php websocket/server.php`).
- **Authentication:** First-frame JSON `{ "type": "auth", "token": "<HMAC-SHA256>" }` signed using server-only `.env` `WS_SHARED_SECRET` (never exposed to HTML/JS, never placed in URL query strings).
- **Security Controls:** Exact-port `Origin` validation (anti-CSWSH), live `JOIN users` check requiring active account & verified psychologist status, RFC 6455 masking/FIN/RSV checks, global (`200`) & per-IP (`20`) caps, per-user chat (`20/10s`) and typing (`6/5s`) rate limits, automatic DB reconnect, and seamless fallback to 2-second JSON polling when WS is offline.
- **Anti-Leak Privacy Guard (`includes/message_guard.php`):** Blocks and automatically rejects/deletes messages containing URLs/domains/shorteners, email addresses, obfuscated links (`dot` / `[at]`), phone numbers (including `+977`, spaced/dashed), and **Devanagari digits (`०-९`)** across both HTTP POST and WebSocket.

---

## 5. Security Controls & Rate Limiting Matrix

| Layer | Implementation | Protection |
|---|---|---|
| **SQL Injection** | `PDO::prepare()` + `?` binding + `EMULATE_PREPARES => false` + `(int)` casts | Prevents SQLi across all 3 portals |
| **Brute Force / Spam** | `includes/rate_limit.php` & `includes/auth.php` (`flock(LOCK_EX)`) | Login: `5/15m` pair, `×2` account, `×4` IP (`HTTP 429`); Forgot: `5/15m` IP + `3/15m` email; Register: `12/15m` IP; Contact: `6/15m` IP |
| **Bot Mitigation** | `honeypot_field()` on Register & Contact forms | Silently blocks automated form bots |
| **CSRF** | `require_csrf()` (`hash_equals`) on 30/30 `POST` handlers | Blocks cross-site state-changing requests |
| **XSS** | `e()` escaping in PHP + `textContent` in JS (`careconnect-ws-chat.js`) | Blocks stored & reflected XSS |
| **RBAC / IDOR** | `require_role()`, ownership queries, `print-report.php` consent checks | Blocks cross-role & unauthorized access (`403`) |
| **Anonymity** | SQL `CASE WHEN is_anonymous = 1 THEN NULL` projections + WS frame scrub | Zero PII (`name`, `email`, `phone`, `ID`, `sender_id`) leaked to doctors |
| **HTTP Headers** | `nosniff`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `COOP`, `CORP`, `X-Permitted-Cross-Domain-Policies`, `CSP-Report-Only`, conditional `HSTS` | Defense-in-depth browser protection |
| **Secrets & Files** | `.env`, `.gitignore`, root + subdir `.htaccess` (`config/`, `includes/`, `database/`, `tests/`, `storage/`, `uploads/`, `websocket/`, `HealLink/`) | All internal/secret files return **`HTTP 403`** |
| **Proxy IP Safety** | `TRUSTED_PROXIES` allowlist in `.env` | Prevents `X-Forwarded-For` IP spoofing |
| **Error Handling** | Fail-closed `!APP_DEBUG` exception handler → `storage/logs/app.log` | Never leaks stack traces or DB credentials |

---

## 6. Verification & Load Balancer Results

| Test Suite | Result |
|---|---|
| `php tests/check_syntax.php` | **109 PHP files — Errors: 0** |
| `php tests/run_tests.php` | **153 PASSED \| 0 FAILED** (strict `@gmail.com`, auth, approval gate, RBAC, CSRF, XSS, anonymity, reset, pagination, GDPR, chat) |
| `php tests/test_v4_features.php` | **39 PASSED \| 0 FAILED** (anti-leak guard, post-session chat, auto-report, share/revoke, IDOR, smart notifications) |
| `php tests/test_v5_multitenant.php` | **33 PASSED \| 0 FAILED** (7-day `168h` session expiry, multi-tenant RBAC, cross-tenant IDOR block, consultation history anonymity & `403` guards, avatar & i18n, watchlist) |
| `php tests/test_v6_features.php` | **91 PASSED \| 0 FAILED** (2FA/TOTP AES-256-GCM, SVG charts, PWA, Partner Centers, Org Admin cross-tenant isolation, ratings, silent clinical flags, v6.3 approval gate, org signup, mailer, mobile chat layout, v6.4 `@gmail.com` & Google OAuth creation/approval) |
| `php tests/test_websocket.php` | **11 PASSED \| 0 FAILED** (first-frame auth, forged `401`, CSWSH `403`, IDOR `403`, zero PII leak) |
| `php tests/load_test.php` (Dual-node Round-Robin) | **120 / 120 HTTP 200 (60/60 split), 0 errors, `89.2 req/s`, avg `69.9ms`, p50 `68.5ms`, p95 `138.2ms`** |
| Live Browser QA (`1280×800` & `390×844`) | **PASS** across User, Psychologist, Admin, sidebar `Ctrl + B`, flat UI, fixed sticky footer (`v4.3.0`), `Aarambha Core Technology` footer branding, Messages, Reports, Payments |
| Direct HTTP Secret Block Check | `/.env`, `/websocket/server.php`, `/config/config.php`, `/includes/ws_token.php`, `/storage/logs/app.log`, `/database/careconnect.sql` → **all `HTTP 403`** |

---

## 7. Quick How-To-Run Guide (Local XAMPP)

1. Start **Apache** and **MySQL** in XAMPP Control Panel.
2. Open **`http://localhost/Careconnect/public/`** in your browser.
3. Optional real-time WebSocket daemon: double-click **`websocket/start-ws.bat`** (or run `php websocket/server.php`). If stopped, chat automatically falls back to 2-second JSON polling.
4. Press **`Ctrl + B`** inside any dashboard to toggle icon-only sidebar collapse.
5. **Demo Accounts (Local Testing Only):**
   - **Roles seeded by `database/seed.php`:** Super Admin, Organization Admin (`CareConnect Model Hospital`), Verified & Pending Psychologists, Verified & Pending Users.
   - *(Credentials are intentionally omitted from public documentation — see your local private `QA_TESTER_GUIDE.md` or `database/seed.php`, and always rotate passwords before production.)*

---

## 8. Production Deployment Checklist

- [ ] Set `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE=true`, and strong unique `APP_KEY` & `WS_SHARED_SECRET` in `.env`.
- [ ] Switch `DB_USER` from `root` to a least-privilege MySQL user with a strong password.
- [ ] Configure `WS_PUBLIC_URL=wss://yourdomain.com/ws` behind a TLS reverse proxy (Nginx / Apache `mod_proxy_wstunnel`).
- [ ] Configure `TRUSTED_PROXIES` only with your real load-balancer/CDN proxy IP(s).
- [ ] Configure `MAIL_ENABLED=true` with verified SMTP credentials.
- [ ] When activating billing, set `PAYMENT_ENABLED=true` and add real **eSewa / Khalti / Stripe** keys in `.env`.
- [ ] Remove `tests/` and `HealLink/` before exposing the server to the public internet.
- [ ] Schedule automated daily backups of MySQL database and `uploads/`.
- [ ] Monitor `public/health.php` from your uptime monitor / load balancer.

---

## 9. Future Feature Roadmap (Recommended Next Updates)

### Priority 1 — Launch-Critical Features
1. **Live Payment Gateway Activation (`eSewa`, `Khalti`, `Stripe`)**: Wire server-side checkout & signature/webhook verification using the existing `payment_transactions` table and `.env` keys, with automatic invoice PDF receipts.
2. **Two-Factor Authentication (2FA / TOTP)**: Optional 2FA for Users, **mandatory 2FA** for **Admin** and **Verified Psychologists** (Google Authenticator / Authy compatible) with single-use recovery codes.
3. **Email Verification & SMTP Integration**: Real SMTP delivery (`PHPMailer` or socket SMTP) for account verification, password resets, appointment reminders, and doctor approval emails.
4. **Live Appointment Video / Audio Room**: Integrate Jitsi Meet / WebRTC room links generated securely per confirmed appointment (time-limited tokens, never exposing personal emails/phones).

### Priority 2 — Clinical & User Experience Upgrades
5. **Interactive Mood Analytics Charts**: 7-day / 30-day mood & wellness trend line graphs for members (and anonymized aggregate trend chart for their doctor during sessions).
6. **Smart Psychologist Matching & Availability Calendar**: Filter doctors by specialization, language (Nepali/English), fee, rating, and real-time open slots instead of fixed slot dropdowns.
7. **Doctor Ratings & Anonymous Feedback**: Post-session 1–5 star ratings and anonymous reviews visible on booking cards.
8. **Multi-Language Support (English / Nepali)**: Toggle UI copy between English and नेपाली (`i18n` JSON dictionaries) so more Nepali users feel comfortable seeking help.
9. **Crisis Keyword Detection & Instant Helpline Banner**: When a post contains high-risk distress words, automatically display the free 24/7 Nepal Helpline (**1166**) banner and flag priority review for admins/doctors.
10. **Session Reminders & Follow-Up Scheduler**: Automated cron reminders 24h and 1h before counseling appointments.
11. **PWA (Installable Mobile App Experience)**: Add `manifest.json` + service worker so members and doctors can install CareConnect on Android/iOS home screens with push notifications.

### Priority 3 — Admin & Scale Features
12. **Admin Security & Violations Dashboard**: Dedicated screen to review `message_violations` trends (repeat link/phone leakers), failed logins, active lockouts, and audit-log filters/CSV export.
13. **Automated Encrypted Backups**: Daily cron script dumping MySQL + archiving `uploads/` with GPG/AES encryption to off-site cloud storage (S3 / R2 / Google Drive).
14. **Role-Based Admin Sub-Roles**: Separate `Moderator` (content/reports only) from `Super Admin` (settings/verification/account deletion).

---

## 10. Advanced Security Hardening Guide (Defense Against Hackers)

CareConnect already blocks SQLi, CSRF, XSS, IDOR, unauthorized logins, link/phone leaks, and file exposure. To harden it further for **real-world public deployment**, apply these defense-in-depth layers:

### A. Account & Authentication Defense
- **Enforce 2FA (TOTP)** on Admin & Psychologist accounts so stolen passwords alone cannot hijack privileged portals.
- **Session Revocation on Password Change / Logout**: Store a `token_version` integer on `users` and verify it on every HTTP request and WebSocket frame so old cookies and WS tokens die immediately when a user logs out, changes password, or is suspended.
- **Login Anomaly Alerts**: Email/notify users whenever a login occurs from a new IP/browser device.
- **Shorten Reset Token Lifetime & Add Captcha**: Keep password-reset tokens to 15–30 minutes and add **Cloudflare Turnstile** (invisible, privacy-friendly CAPTCHA) on Login, Register, Forgot Password, and Contact forms.

### B. Web, API & Server Defense
- **Upgrade `CSP-Report-Only` → Enforcing `Content-Security-Policy`**: Move inline `<script>` / `<style>` into external `.js`/`.css` files with nonces and remove `'unsafe-inline'`. This stops nearly all XSS even if a bug ever slips in.
- **HTTPS + HSTS Everywhere + `wss://` WebSocket**: Terminate TLS via Nginx / Cloudflare / Let's Encrypt, force HTTP→HTTPS redirect, keep `SESSION_SECURE=true`, and proxy WebSocket over `wss://`.
- **Cloudflare / WAF in Front of Origin Server**: Hide the origin server IP, enable DDoS protection, bot-fight mode, and geo/rate-limit rules at the edge before traffic even reaches PHP/MySQL.
- **Least-Privilege Database Account**: Create a dedicated MySQL user granted only `SELECT, INSERT, UPDATE, DELETE` on `careconnect` (never `root`, never `DROP`/`FILE`/`SUPER`).
- **Disable Dangerous PHP Functions in `php.ini`**: Set `expose_php = Off`, `display_errors = Off`, and disable unused execution functions (`exec,shell_exec,system,passthru,proc_open,popen`) on web PHP-FPM workers (CLI WebSocket worker remains separate).

### C. File Upload & Privacy Protection
- **Re-encode Uploaded Images & Scan Documents**: Re-save avatars via GD/Imagick to strip hidden EXIF metadata and polyglot payloads; optionally scan uploaded ID documents with **ClamAV** before admin review.
- **Encrypt Sensitive Fields at Rest**: Encrypt `id_number`, `emergency_contact`, and sensitive document files at rest using `openssl_encrypt('aes-256-gcm')` or disk-level encryption with keys stored strictly outside webroot (e.g., KMS/Vault/env).
- **Zero-Log PII Hygiene**: Keep rotating logs in `storage/logs/` (`logrotate`), never log passwords, reset tokens, WS tokens, or raw counseling messages.

### D. Monitoring, Backups & Incident Response
- **Automated Off-Site Encrypted Backups + Restore Drills**: Test restoring your backup on a separate machine monthly (an untested backup is not a backup!).
- **Dependency & Security Update Schedule**: Keep OS, Apache/Nginx, PHP, MySQL, and any future Composer/npm packages patched monthly.
- **Regular Independent Security Testing**: Run authorized checks (e.g., OWASP ZAP baseline scan on a staging copy, code review, and RBAC/IDOR checklist) before every major release.
- **Uptime & Error Alerting**: Monitor `public/health.php` and alert Admin instantly on repeated `503`, `429` spikes, or database failures.

---

*Tip: To export this document as a polished PDF, open `PROJECT_UPDATE_REPORT.md` in VS Code and use **Markdown PDF: Export (pdf)**, or open in Typora / Pandoc (`pandoc PROJECT_UPDATE_REPORT.md -o CareConnect_Update_Report.pdf`).*
