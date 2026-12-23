# CareConnect — Complete Project Update & Security Report

**Project Title:** CareConnect: Anonymous Mental Health Support and Counseling System  
**Version:** `v4.3.1` (Production-Hardened Release)  
**Date:** December 23, 2026  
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

---

## 3. Database Architecture (16 Normalized Tables)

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
| `php tests/check_syntax.php` | **79 PHP files — Errors: 0** |
| `php tests/run_tests.php` | **149 PASSED \| 0 FAILED** (auth, RBAC, CSRF, XSS, anonymity, reset, pagination, GDPR, chat) |
| `php tests/test_v4_features.php` | **39 PASSED \| 0 FAILED** (anti-leak guard, post-session chat, auto-report, share/revoke, IDOR, smart notifications) |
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
5. **Demo Accounts:**
   - **Admin:** `admin@careconnect.com` / `Admin@123`
   - **Verified Doctor:** `dr.jagadish@careconnect.com` / `Psych@123`
   - **Verified User:** `nirdesh@careconnect.com` / `User@123`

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

*Tip: To export this document as a polished PDF, open `PROJECT_UPDATE_REPORT.md` in VS Code and use **Markdown PDF: Export (pdf)**, or open in Typora / Pandoc (`pandoc PROJECT_UPDATE_REPORT.md -o CareConnect_Update_Report.pdf`).*
