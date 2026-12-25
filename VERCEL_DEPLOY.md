# CareConnect — Permanent Cloud Deployment Guide (Vercel + Cloud MySQL)

This setup gives CareConnect a **permanent, persistent database** and **permanent 7-day DB-backed login sessions** across Vercel serverless instances!

---

## Step 1: Create a Free Permanent Cloud MySQL Database (TiDB Cloud Serverless)

1. Go to [tidbcloud.com](https://tidbcloud.com) → Sign up (Free Tier, no credit card needed).
2. Click **Create Cluster** → Choose **Serverless** → Pick region closest to Nepal (e.g., **Singapore** `ap-southeast-1`) → Create.
3. Click **Connect** → Select **PHP / PDO** → Copy:
   - `Host` (e.g. `gateway01.ap-southeast-1.prod.aws.tidbcloud.com`)
   - `Port` (`4000`)
   - `Username`
   - `Password` (click **Generate Password** and save it safely — NEVER commit to GitHub!)
4. Open the **SQL Editor** inside TiDB Cloud (or connect via MySQL Workbench / DBeaver):
   - Paste & run the entire **`database/careconnect.sql`** file to create all **22 normalized tables** (including `user_sessions`!).
   - *(Tip: To create your first Super Admin / demo accounts cleanly, run locally against the cloud DB OR insert via CLI with `DB_DRIVER=mysql DB_HOST=... DB_PORT=4000 DB_SSL=true php database/seed.php` — remember to change default passwords immediately in production!)*

*(Alternative: **Aiven MySQL**, **Railway MySQL**, or **Hostinger Remote MySQL** all work identically!)*

---

## Step 2: Configure Vercel Environment Variables

In **Vercel → Project Settings → Environment Variables**, add these (Production & Preview):

```env
APP_ENV=production
APP_DEBUG=false
APP_TIMEZONE=Asia/Kathmandu

# Permanent Cloud MySQL (with TLS encryption!)
DB_DRIVER=mysql
DB_HOST=<your-cloud-mysql-host>
DB_PORT=4000
DB_NAME=careconnect
DB_USER=<your-cloud-mysql-user>
DB_PASS=<your-cloud-mysql-password>
DB_SSL=true

# Permanent 7-day Login Sessions stored in MySQL (user_sessions table)
SESSION_DRIVER=database
SESSION_SECURE=true
SESSION_SAMESITE=Lax
SESSION_ABSOLUTE_TIMEOUT=604800
SESSION_IDLE_TIMEOUT=604800

# Security Secrets (generate fresh 64-hex keys locally; NEVER push to GitHub!)
APP_KEY=<64-hex random string>
TOTP_ENC_KEY=<64-hex random string>
WS_ENABLED=false
VERCEL_DEMO_SEED=false

# Live Gmail Approval Emails (use a 16-char Google App Password, NOT normal Gmail password)
MAIL_ENABLED=true
MAIL_FROM=<your-gmail>@gmail.com
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USER=<your-gmail>@gmail.com
MAIL_PASS=<16-char-google-app-password>

# Google Sign-In ("Continue / Create Account with Google" - @gmail.com only)
GOOGLE_CLIENT_ID=<your-google-oauth-client-id>
GOOGLE_CLIENT_SECRET=<your-google-oauth-client-secret>
GOOGLE_REDIRECT_URI=https://<your-vercel-domain>/public/google-callback.php
```

Generate fresh random keys locally:
```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

---

## Step 3: Deploy / Redeploy on Vercel

1. Go to **Vercel → Deployments → Redeploy** (or push to `main`).
2. Visit your live Vercel URL — every user, post, reply, appointment, rating, clinical flag, organization, inquiry, announcement, 2FA secret, and login session is now **100% permanently stored in Cloud MySQL**!

---

## Security & Long-Term Scaling Note

- **Never commit `.env`** or paste real DB passwords/keys into GitHub. Keep them ONLY in Vercel Environment Variables (and your private local `.env`).
- **Change all default demo passwords** immediately after seeding (`admin@careconnect.com`, `orgadmin@hospital.com`, doctors, users).
- **Enable 2FA / TOTP** on Super Admin, Org Admin, and Doctor accounts right after first login.
- **File Uploads (`avatars/`, `documents/`) & Live WebSocket (`wss://`):** Vercel's disk is ephemeral, so when you're ready for permanent user-uploaded ID documents/photos and live WebSocket chat, either attach **Cloudflare R2 / S3** or move to a **VPS / cPanel + Docker** server (your exact same MySQL database moves right over with zero code rewrite!).
