# CareConnect — Vercel Test / Demo Deployment Guide

> **Note:** Vercel serverless is configured for **temporary testing & preview only**.  
> For full production launch (persistent MySQL, permanent file uploads, persistent sessions, and live WebSocket `wss://` server), deploy later on **cPanel / VPS / Docker + MySQL**.

---

## Steps to Deploy on Vercel (Testing Mode)

1. Go to [vercel.com](https://vercel.com) → **Add New → Project** → Import `nirdes-cyber/Careconnect` (`main` branch).
2. Leave **Framework Preset** as **Other** (Vercel automatically reads `vercel.json` using `vercel-php@0.7.3`).
3. Add these **Environment Variables** in Vercel (**Settings → Environment Variables**) — **never commit them to GitHub**:
   ```env
   APP_ENV=development
   APP_DEBUG=false
   SESSION_SECURE=true
   WS_ENABLED=false
   VERCEL_DEMO_SEED=true
   APP_KEY=<generate 64-hex random string>
   TOTP_ENC_KEY=<generate 64-hex random string>
   ```
   Generate keys locally:
   ```bash
   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```
4. Click **Deploy**.

---

## What Works on Vercel Test Deploy
- ✅ Landing page, Public pages, **Partner Centers Directory (`public/organizations.php`)** & Org Profiles
- ✅ **All 4 portals** (Super Admin, Org Admin, Psychologist, Member) with auto-seeded **ephemeral SQLite demo DB in `/tmp`**
- ✅ Password Eye Toggle, Mood Trend SVG Charts, 2FA/TOTP setup (using `TOTP_ENC_KEY` env var), Doctor Ratings, Silent Clinical Flags, Wellness Watchlist, EN/नेपाली Language Switcher
- ✅ In-app messaging automatically uses HTTP polling fallback (`WS_ENABLED=false`)

## Known Vercel Serverless Limitations (Test Only)
- ⚠️ **Data resets** whenever the serverless container recycles (unless you attach an external MySQL database via `DB_DRIVER=mysql`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`).
- ⚠️ **File uploads** (`avatars/`, `documents/`) & **file-based sessions** live in ephemeral `/tmp`.
- ⚠️ **WebSocket daemon (`websocket/server.php`)** does not run on Vercel serverless.

## Test Demo Accounts (Auto-seeded on Vercel SQLite)
- Super Admin: `admin@careconnect.com` / `Admin@123`
- Org Admin: `orgadmin@hospital.com` / `OrgAdmin@123`
- Doctor: `dr.jagadish@careconnect.com` / `Psych@123`
- User: `nirdesh@careconnect.com` / `User@123`
