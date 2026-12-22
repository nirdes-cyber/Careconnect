# Changelog

All notable changes to **CareConnect: Anonymous Mental Health Support and Counseling System** are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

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
