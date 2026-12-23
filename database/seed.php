<?php
declare(strict_types=1);

/**
 * CareConnect Database Schema Installer & Idempotent Seeder
 * Usage:
 *   MySQL (XAMPP): php database/seed.php
 *   SQLite (test): CARECONNECT_DB_DRIVER=sqlite php database/seed.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ . '/../includes/bootstrap.php';

if (APP_ENV === 'production' && !in_array('--force-prod', $argv ?? [], true)) {
    fwrite(STDERR, "[ABORT] Refusing to seed demo accounts with default passwords in APP_ENV=production.\n");
    fwrite(STDERR, "Pass --force-prod only if you explicitly understand the risk.\n");
    exit(1);
}

// 1. Apply schema if needed
if (DB_DRIVER === 'sqlite') {
    $pdo = db();
    $schema = file_get_contents(__DIR__ . '/schema_sqlite.sql');
    $pdo->exec($schema);
} else {
    // Connect without dbname first so CREATE DATABASE IF NOT EXISTS works on fresh MySQL
    $bootstrapPdo = new PDO(
        sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT),
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $schema = file_get_contents(__DIR__ . '/careconnect.sql');
    // Strip -- comment lines before splitting statements so CREATE TABLE blocks aren't skipped
    $lines = preg_split('/\r\n|\r|\n/', $schema);
    $cleanLines = array_filter($lines, fn($line) => !str_starts_with(ltrim($line), '--'));
    $cleanSql = implode("\n", $cleanLines);
    foreach (explode(';', $cleanSql) as $stmtSql) {
        $stmtSql = trim($stmtSql);
        if ($stmtSql !== '') {
            $bootstrapPdo->exec($stmtSql);
        }
    }
    $pdo = db();
}

echo "[OK] Schema ensured (" . DB_DRIVER . ").\n";

// 2. Default Settings
$defaults = [
    'site_name'       => 'CareConnect',
    'support_email'   => 'careconnect.nepal@gmail.com',
    'support_phone'   => '+977-9800000000',
    'helpline_number' => '1166',
];
foreach ($defaults as $k => $v) {
    set_setting($k, $v);
}

// 3. Helper to seed user only if email does not exist
function seed_user(array $u): int
{
    $pdo = db();
    $chk = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $chk->execute([$u['email']]);
    $existing = $chk->fetchColumn();
    if ($existing) {
        return (int)$existing;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO users (
            first_name, last_name, username, email, phone, password_hash, role, status,
            verification_status, id_type, id_number, license_number, specialization,
            qualification, experience_years, availability, bio, address, wellness_score, verified_at
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $u['first_name'],
        $u['last_name'],
        $u['username'],
        $u['email'],
        $u['phone'] ?? null,
        password_hash($u['password'], PASSWORD_DEFAULT),
        $u['role'],
        $u['status'],
        $u['verification_status'],
        $u['id_type'] ?? null,
        $u['id_number'] ?? null,
        $u['license_number'] ?? null,
        $u['specialization'] ?? null,
        $u['qualification'] ?? null,
        $u['experience_years'] ?? null,
        $u['availability'] ?? null,
        $u['bio'] ?? null,
        $u['address'] ?? 'Ghorahi, Dang, Nepal',
        $u['wellness_score'] ?? 75,
        $u['verification_status'] === 'verified' ? sql_now() : null,
    ]);
    return (int)$pdo->lastInsertId();
}

$adminId = seed_user([
    'first_name' => 'Super',
    'last_name'  => 'Admin',
    'username'   => 'super_admin',
    'email'      => 'admin@careconnect.com',
    'phone'      => '+977-9800000001',
    'password'   => 'Admin@123',
    'role'       => 'super_admin',
    'status'     => 'active',
    'verification_status' => 'verified',
]);

// Seed demo Organization (Hospital) + Organization Admin
$orgChk = $pdo->prepare("SELECT id FROM organizations WHERE org_code = 'ORG-2026-DEMO01' LIMIT 1");
$orgChk->execute();
$demoOrgId = (int)($orgChk->fetchColumn() ?: 0);
if ($demoOrgId === 0) {
    $pdo->prepare(
        "INSERT INTO organizations (org_code, name, org_type, location, contact_email, contact_phone, tagline, description, services, operating_hours, website, emergency_phone, is_public, status, created_by)
         VALUES ('ORG-2026-DEMO01', 'CareConnect Model Hospital', 'hospital', 'Ghorahi, Dang, Nepal', 'orgadmin@hospital.com', '+977-082-560000',
                 'Compassionate, Confidential Mental Wellness Care',
                 'A verified partner hospital providing anonymous psychological counseling, youth stress support, and clinical guidance across Dang and surrounding districts.',
                 'Anxiety Counseling,Depression Support,Student Stress Clinic,Sleep Hygiene,Family Therapy',
                 'Sun–Fri, 9:00 AM – 5:00 PM',
                 'https://careconnect.example.org',
                 '1166',
                 1, 'active', ?)"
    )->execute([$adminId]);
    $demoOrgId = (int)$pdo->lastInsertId();
}

// Seed 1 sample public wellness announcement for demo org if none exist
$annChk = $pdo->prepare('SELECT COUNT(*) FROM org_announcements WHERE organization_id = ?');
$annChk->execute([$demoOrgId]);
if ((int)$annChk->fetchColumn() === 0) {
    $pdo->prepare(
        "INSERT INTO org_announcements (organization_id, title, category, body, event_date, status, created_by)
         VALUES (?, 'Free Student Mental Wellness Camp', 'Wellness Camp', 'Join our verified clinical psychologists for a free, confidential stress-management and exam anxiety workshop. Anonymous registration available via inquiry form.', ?, 'published', ?)"
    )->execute([$demoOrgId, date('Y-m-d', strtotime('+7 days')), $adminId]);
}

$orgAdminId = seed_user([
    'first_name' => 'Hospital',
    'last_name'  => 'Admin',
    'username'   => 'hospital_admin',
    'email'      => 'orgadmin@hospital.com',
    'phone'      => '+977-9800000099',
    'password'   => 'OrgAdmin@123',
    'role'       => 'org_admin',
    'status'     => 'active',
    'verification_status' => 'verified',
]);
$pdo->prepare('UPDATE users SET organization_id = ? WHERE id = ? AND organization_id IS NULL')->execute([$demoOrgId, $orgAdminId]);

$psych1Id = seed_user([
    'first_name' => 'Dr. Jagadish',
    'last_name'  => 'Oli',
    'username'   => 'dr_jagadish_oli',
    'email'      => 'dr.jagadish@careconnect.com',
    'phone'      => '+977-9841234567',
    'password'   => 'Psych@123',
    'role'       => 'psychologist',
    'status'     => 'active',
    'verification_status' => 'verified',
    'license_number'   => 'NMC-2024-0789',
    'specialization'   => 'Clinical Psychology',
    'qualification'    => 'M.Sc. Clinical Psychology',
    'experience_years' => 6,
    'availability'     => 'Sun–Fri, 10 AM – 5 PM',
    'bio'              => 'Specializing in anxiety, academic stress, depression, and youth counseling.',
]);
$pdo->prepare('UPDATE users SET organization_id = ? WHERE id = ? AND organization_id IS NULL')->execute([$demoOrgId, $psych1Id]);

$psych2Id = seed_user([
    'first_name' => 'Dr. Ashma',
    'last_name'  => 'Malla',
    'username'   => 'dr_ashma_malla',
    'email'      => 'dr.ashma@careconnect.com',
    'phone'      => '+977-9841987654',
    'password'   => 'Psych@123',
    'role'       => 'psychologist',
    'status'     => 'active',
    'verification_status' => 'verified',
    'license_number'   => 'NMC-2025-0412',
    'specialization'   => 'Counseling Psychology',
    'qualification'    => 'M.Phil. Counseling Psychology',
    'experience_years' => 4,
    'availability'     => 'Sun–Thu, 9 AM – 4 PM',
    'bio'              => 'Focused on relationship counseling, sleep hygiene, and emotional resilience.',
]);

$psychPendingId = seed_user([
    'first_name' => 'Dr. Saurav',
    'last_name'  => 'Puri',
    'username'   => 'dr_saurav_puri',
    'email'      => 'dr.saurav@careconnect.com',
    'phone'      => '+977-9851122334',
    'password'   => 'Psych@123',
    'role'       => 'psychologist',
    'status'     => 'pending',
    'verification_status' => 'pending',
    'license_number'   => 'NMC-2026-0991',
    'specialization'   => 'Student & Adolescent Counseling',
    'qualification'    => 'M.A. Psychology',
    'experience_years' => 2,
]);

$user1Id = seed_user([
    'first_name' => 'Nirdesh',
    'last_name'  => 'Tiwari',
    'username'   => 'nirdesh_tiwari',
    'email'      => 'nirdesh@careconnect.com',
    'phone'      => '+977-9861001122',
    'password'   => 'User@123',
    'role'       => 'user',
    'status'     => 'active',
    'verification_status' => 'verified',
    'id_type'    => 'Citizenship Card',
    'id_number'  => '56-01-75-10001',
    'wellness_score' => 82,
]);

$user2Id = seed_user([
    'first_name' => 'Anita',
    'last_name'  => 'Sharma',
    'username'   => 'anita_sharma',
    'email'      => 'anita@careconnect.com',
    'phone'      => '+977-9861002233',
    'password'   => 'User@123',
    'role'       => 'user',
    'status'     => 'active',
    'verification_status' => 'pending',
    'id_type'    => 'Student ID',
    'id_number'  => 'MMC-7901-2299',
    'wellness_score' => 68,
]);

// 4. Seed sample posts if empty
if ((int)$pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn() === 0) {
    $insertPost = $pdo->prepare(
        'INSERT INTO posts (anon_post_code, user_id, title, category, content, is_anonymous, status) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $insertPost->execute([
        'CC-2026-A10001', $user1Id,
        'Feeling anxious before final semester exams',
        'Anxiety',
        'I have been feeling very anxious about my upcoming exams and defense. I overthink late at night and struggle to concentrate even after studying well.',
        1, 'replied'
    ]);
    $p1 = (int)$pdo->lastInsertId();

    $insertPost->execute([
        'CC-2026-A10002', $user2Id,
        'Difficulty sleeping for the past three weeks',
        'Sleep Issues',
        'I keep waking up multiple times at night and feel exhausted during morning lectures. Any healthy routines I can follow?',
        1, 'new'
    ]);
    $p2 = (int)$pdo->lastInsertId();

    $insertPost->execute([
        'CC-2026-A10003', $user1Id,
        'Balancing family expectations and career pressure',
        'Academic Pressure',
        'Sometimes it feels overwhelming trying to decide my next step after graduation while meeting family expectations.',
        1, 'new'
    ]);

    // Seed sample reply
    $pdo->prepare("INSERT INTO replies (post_id, psychologist_id, content, status, is_read_by_user) VALUES (?, ?, ?, 'published', 0)")
        ->execute([
            $p1, $psych1Id,
            'Thank you for sharing openly. Exam anxiety is very common before major milestones. Try breaking study time into 45-minute focused blocks with 10-minute breaks, practice 4-7-8 breathing before bed, and keep your sleep schedule consistent. If the anxiety keeps interfering with sleep, feel free to book a confidential session.'
        ]);

    // Seed sample appointment
    $pdo->prepare(
        "INSERT INTO appointments (booking_code, user_id, psychologist_id, appointment_date, appointment_time, session_type, duration_minutes, is_anonymous, reason, status)
         VALUES (?, ?, ?, ?, ?, ?, 45, 1, ?, 'confirmed')"
    )->execute([
        'APT-2026-DEMO01', $user1Id, $psych1Id,
        date('Y-m-d', strtotime('+2 days')), '10:30 AM', 'Video Consultation',
        'Managing exam stress and improving concentration.'
    ]);

    // Seed sample notifications
    create_notification($user1Id, 'reply', 'New Psychologist Reply', 'Dr. Jagadish Oli replied to your anonymous post [CC-2026-A10001].', 'dashboard/userdash/replies.php?post_id=' . $p1);
    create_notification($user1Id, 'appointment', 'Appointment Confirmed', 'Your Video Consultation [APT-2026-DEMO01] is confirmed.', 'dashboard/userdash/appointments.php');
    create_notification($adminId, 'verification', 'Pending Psychologist Verification', 'Dr. Saurav Puri (NMC-2026-0991) is awaiting credential review.', 'admin/admin-view-psychologist.php?id=' . $psychPendingId);

    // Seed mood log
    $pdo->prepare("INSERT INTO mood_logs (user_id, mood, score, note) VALUES (?, 'Good', 85, 'Feeling better after organizing study plan.')")->execute([$user1Id]);
    $pdo->prepare("INSERT INTO mood_logs (user_id, mood, score, note) VALUES (?, 'Stressed', 55, 'Tired from poor sleep.')")->execute([$user2Id]);

    // Seed contact message
    $pdo->prepare("INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)")
        ->execute(['Ramesh Khadka', 'ramesh@example.com', 'How does anonymity work?', 'Hello team, I want to know if psychologists can see my email when I post anonymously.']);
}

echo "[OK] Seed data ready.\n";
echo "Demo Accounts:\n";
echo "  Admin:        admin@careconnect.com / Admin@123\n";
echo "  Psychologist: dr.jagadish@careconnect.com / Psych@123 (verified)\n";
echo "  Psychologist: dr.saurav@careconnect.com / Psych@123 (pending verification)\n";
echo "  User:         nirdesh@careconnect.com / User@123 (verified)\n";
echo "  User:         anita@careconnect.com / User@123 (pending ID verification)\n";
