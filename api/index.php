<?php
declare(strict_types=1);

/**
 * CareConnect Vercel Serverless Front-Controller Router (TESTING / DEMO ONLY)
 *
 * Routes HTTP requests safely to CareConnect PHP pages using a strict allowlist.
 * If deployed on Vercel WITHOUT external DB_HOST/MySQL credentials, automatically
 * initializes an ephemeral SQLite demo database in /tmp so all portals can be tested.
 *
 * Note: For permanent production launch, deploy on cPanel/VPS or Docker + MySQL
 * so uploads, sessions, rate-limits, and WebSocket server persist cleanly.
 */

$appRoot = realpath(dirname(__DIR__));
if ($appRoot === false) {
    http_response_code(500);
    exit('Application root unavailable.');
}

// Parse requested route safely
$route = (string)($_GET['__route'] ?? '');
if ($route === '') {
    $reqPath = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    $route = ltrim($reqPath, '/');
} else {
    unset($_GET['__route']);
}
$route = rawurldecode($route);
$route = str_replace('\\', '/', $route);
$route = ltrim($route, '/');

// Reject path traversal & null bytes immediately (checked AFTER URL decoding!)
if ($route !== '' && (str_contains($route, "\0") || str_contains($route, '..'))) {
    http_response_code(400);
    exit('Bad request.');
}

// Explicitly forbid direct access to sensitive/internal directories
$blockedPrefixes = ['config/', 'includes/', 'database/', 'storage/', 'tests/', 'websocket/', 'uploads/', 'HealLink/', 'api/', '.env', '.git'];
foreach ($blockedPrefixes as $prefix) {
    if (stripos($route, $prefix) === 0 || $route === rtrim($prefix, '/')) {
        http_response_code(403);
        exit('Forbidden.');
    }
}

// Default root route -> public/index.php
if ($route === '' || $route === 'index.php') {
    $route = 'public/index.php';
}

// Serve static assets reliably on Vercel (where public/ folder overrides root /assets/ auto-serving)
if ($route === 'favicon.ico') {
    $route = is_file($appRoot . '/favicon.ico') ? 'favicon.ico' : 'assets/image/favicon-32.png';
} elseif ($route === 'favicon.png') {
    $route = 'assets/image/favicon-32.png';
}
$isStaticAsset = str_starts_with($route, 'assets/')
    || $route === 'favicon.ico'
    || $route === 'manifest.webmanifest'
    || $route === 'public/sw.js'
    || $route === 'public/offline.html';
if ($isStaticAsset) {
    $mimeMap = [
        'css'         => 'text/css; charset=utf-8',
        'js'          => 'application/javascript; charset=utf-8',
        'png'         => 'image/png',
        'jpg'         => 'image/jpeg',
        'jpeg'        => 'image/jpeg',
        'webp'        => 'image/webp',
        'svg'         => 'image/svg+xml',
        'ico'         => 'image/x-icon',
        'woff'        => 'font/woff',
        'woff2'       => 'font/woff2',
        'ttf'         => 'font/ttf',
        'webmanifest' => 'application/manifest+json; charset=utf-8',
        'html'        => 'text/html; charset=utf-8',
    ];
    $ext = strtolower(pathinfo($route, PATHINFO_EXTENSION));
    $staticReal = realpath($appRoot . '/' . $route);
    if (
        $staticReal === false
        || !is_file($staticReal)
        || !str_starts_with($staticReal, $appRoot . DIRECTORY_SEPARATOR)
        || !isset($mimeMap[$ext])
    ) {
        http_response_code(404);
        exit('Asset not found.');
    }
    header('Content-Type: ' . $mimeMap[$ext]);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=86400');
    readfile($staticReal);
    exit;
}

// Only allow PHP endpoints inside the 5 application portal directories
$allowedTopDirs = ['public', 'dashboard', 'psychologist', 'admin', 'org'];
$firstSlash = strpos($route, '/');
$topDir = $firstSlash !== false ? substr($route, 0, $firstSlash) : '';

if (!in_array($topDir, $allowedTopDirs, true)) {
    // Allow clean extensionless top shortcut (e.g., /login -> /public/login.php)
    $candidate = $appRoot . '/public/' . $route . '.php';
    if (!str_contains($route, '/') && is_file($candidate)) {
        $route = 'public/' . $route . '.php';
    } else {
        http_response_code(404);
        exit('Page not found.');
    }
}

// Support directory URLs (e.g., /public -> /public/index.php)
if (str_ends_with($route, '/') || is_dir($appRoot . '/' . $route)) {
    $route = rtrim($route, '/') . '/index.php';
}

if (!str_ends_with(strtolower($route), '.php')) {
    http_response_code(404);
    exit('Not found.');
}

$targetReal = realpath($appRoot . '/' . $route);
if ($targetReal === false || !is_file($targetReal) || !str_starts_with($targetReal, $appRoot . DIRECTORY_SEPARATOR)) {
    http_response_code(404);
    exit('Page not found.');
}

// On Vercel test deploys with ephemeral SQLite, safely initialize schema + demo accounts ONCE
// using an exclusive flock() so concurrent cold-start requests never race or throw HTTP 500.
require_once $appRoot . '/config/config.php';
if (IS_VERCEL && DB_DRIVER === 'sqlite') {
    $allowDemoSeed = filter_var(cc_env('VERCEL_DEMO_SEED', 'true'), FILTER_VALIDATE_BOOLEAN);
    if ($allowDemoSeed && is_file($appRoot . '/database/schema_sqlite.sql')) {
        $lockFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'careconnect_sqlite_init.lock';
        $lockFp = @fopen($lockFile, 'c+');
        if ($lockFp && flock($lockFp, LOCK_EX)) {
            try {
                require_once $appRoot . '/includes/bootstrap.php';
                $pdo = db();
                $hasUsers = (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='users'")->fetchColumn();
                if ($hasUsers === 0) {
                    $schema = (string)file_get_contents($appRoot . '/database/schema_sqlite.sql');
                    $pdo->exec($schema);
                }
                if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
                    $settings = [
                        'site_name'       => 'CareConnect',
                        'support_email'   => 'careconnect.nepal@gmail.com',
                        'support_phone'   => '+977-9800000000',
                        'helpline_number' => '1166',
                    ];
                    foreach ($settings as $sk => $sv) {
                        set_setting($sk, $sv);
                    }

                    $demoUsers = [
                        ['Super', 'Admin', 'super_admin', 'admin@careconnect.com', '+977-9800000001', 'Admin@123', 'super_admin', 'active', 'verified', null, null, null, null, null, 80],
                        ['Hospital', 'Admin', 'hospital_admin', 'orgadmin@hospital.com', '+977-9800000099', 'OrgAdmin@123', 'org_admin', 'active', 'verified', null, null, null, null, null, 80],
                        ['Dr. Jagadish', 'Oli', 'dr_jagadish_oli', 'dr.jagadish@careconnect.com', '+977-9841234567', 'Psych@123', 'psychologist', 'active', 'verified', 'NMC-2024-0789', 'Clinical Psychology', 'M.Sc. Clinical Psychology', 6, 'Sun–Fri, 10 AM – 5 PM', 85],
                        ['Dr. Ashma', 'Malla', 'dr_ashma_malla', 'dr.ashma@careconnect.com', '+977-9841987654', 'Psych@123', 'psychologist', 'active', 'verified', 'NMC-2025-0412', 'Counseling Psychology', 'M.Phil. Counseling Psychology', 4, 'Sun–Thu, 9 AM – 4 PM', 85],
                        ['Dr. Saurav', 'Puri', 'dr_saurav_puri', 'dr.saurav@careconnect.com', '+977-9851122334', 'Psych@123', 'psychologist', 'pending', 'pending', 'NMC-2026-0991', 'Student Counseling', 'M.A. Psychology', 2, 'Sun–Fri, 11 AM – 4 PM', 75],
                        ['Nirdesh', 'Tiwari', 'nirdesh_tiwari', 'nirdesh@careconnect.com', '+977-9861001122', 'User@123', 'user', 'active', 'verified', null, null, null, null, null, 82],
                        ['Anita', 'Sharma', 'anita_sharma', 'anita@careconnect.com', '+977-9861002233', 'User@123', 'user', 'active', 'pending', null, null, null, null, null, 68],
                    ];
                    $ids = [];
                    $insU = $pdo->prepare(
                        "INSERT OR IGNORE INTO users (first_name, last_name, username, email, phone, password_hash, role, status, verification_status, license_number, specialization, qualification, experience_years, availability, wellness_score, verified_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    foreach ($demoUsers as $du) {
                        $insU->execute([
                            $du[0], $du[1], $du[2], $du[3], $du[4],
                            password_hash($du[5], PASSWORD_DEFAULT),
                            $du[6], $du[7], $du[8], $du[9], $du[10], $du[11], $du[12], $du[13], $du[14],
                            $du[8] === 'verified' ? sql_now() : null,
                        ]);
                        $q = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
                        $q->execute([$du[3]]);
                        $ids[$du[3]] = (int)$q->fetchColumn();
                    }

                    $pdo->prepare(
                        "INSERT OR IGNORE INTO organizations (org_code, name, org_type, location, contact_email, contact_phone, tagline, description, services, operating_hours, emergency_phone, is_public, status, created_by)
                         VALUES ('ORG-2026-DEMO01', 'CareConnect Model Hospital', 'hospital', 'Ghorahi, Dang, Nepal', 'orgadmin@hospital.com', '+977-082-560000',
                                 'Compassionate, Confidential Mental Wellness Care',
                                 'A verified partner hospital providing anonymous psychological counseling, youth stress support, and clinical guidance.',
                                 'Anxiety Counseling,Depression Support,Student Stress Clinic,Sleep Hygiene,Family Therapy',
                                 'Sun–Fri, 9:00 AM – 5:00 PM', '1166', 1, 'active', ?)"
                    )->execute([$ids['admin@careconnect.com']]);
                    $demoOrgId = (int)$pdo->query("SELECT id FROM organizations WHERE org_code = 'ORG-2026-DEMO01' LIMIT 1")->fetchColumn();

                    $pdo->prepare('UPDATE users SET organization_id = ? WHERE id IN (?, ?)')->execute([
                        $demoOrgId, $ids['orgadmin@hospital.com'], $ids['dr.jagadish@careconnect.com']
                    ]);
                    if ((int)$pdo->query('SELECT COUNT(*) FROM org_announcements')->fetchColumn() === 0) {
                        $pdo->prepare(
                            "INSERT INTO org_announcements (organization_id, title, category, body, event_date, status, created_by)
                             VALUES (?, 'Free Student Mental Wellness Camp', 'Wellness Camp', 'Join our verified clinical psychologists for a free, confidential stress-management and exam anxiety workshop.', ?, 'published', ?)"
                        )->execute([$demoOrgId, date('Y-m-d', strtotime('+7 days')), $ids['admin@careconnect.com']]);
                    }
                    if ((int)$pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn() === 0) {
                        $pdo->prepare("INSERT INTO posts (anon_post_code, user_id, title, category, content, is_anonymous, status) VALUES ('CC-2026-A10001', ?, 'Feeling anxious before final semester exams', 'Anxiety', 'I overthink late at night and struggle to concentrate even after studying well.', 1, 'replied')")
                            ->execute([$ids['nirdesh@careconnect.com']]);
                        $p1 = (int)$pdo->lastInsertId();
                        $pdo->prepare("INSERT INTO replies (post_id, psychologist_id, content, status) VALUES (?, ?, 'Thank you for sharing openly. Try 45-minute study blocks with 10-minute breaks and 4-7-8 breathing before bed.', 'published')")
                            ->execute([$p1, $ids['dr.jagadish@careconnect.com']]);
                        $pdo->prepare("INSERT INTO appointments (booking_code, user_id, psychologist_id, appointment_date, appointment_time, session_type, duration_minutes, is_anonymous, reason, status) VALUES ('APT-2026-DEMO01', ?, ?, ?, '10:30 AM', 'Video Consultation', 45, 1, 'Managing exam stress and improving concentration.', 'confirmed')")
                            ->execute([$ids['nirdesh@careconnect.com'], $ids['dr.jagadish@careconnect.com'], date('Y-m-d', strtotime('+2 days'))]);
                        $pdo->prepare("INSERT INTO mood_logs (user_id, mood, score, note) VALUES (?, 'Good', 85, 'Feeling better after organizing study plan.')")
                            ->execute([$ids['nirdesh@careconnect.com']]);
                    }
                }
            } finally {
                flock($lockFp, LOCK_UN);
                fclose($lockFp);
            }
        }
    }
}

// Keep script context accurate and run the target CareConnect page
$_SERVER['SCRIPT_NAME'] = '/' . $route;
$_SERVER['PHP_SELF'] = '/' . $route;
chdir(dirname($targetReal));
require $targetReal;
