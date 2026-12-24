<?php
declare(strict_types=1);

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $cached = null;
    static $cachedId = null;

    $uid = (int)$_SESSION['user_id'];
    if ($cached !== null && $cachedId === $uid) {
        return $cached;
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$uid]);
    $user = $stmt->fetch();
    if (!$user || $user['status'] === 'suspended' || $user['status'] === 'inactive') {
        unset($_SESSION['user_id'], $_SESSION['user_role']);
        $cached = null;
        $cachedId = null;
        return null;
    }

    $cached = $user;
    $cachedId = $uid;
    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function dashboard_path_for_role(string $role): string
{
    return match ($role) {
        'super_admin'  => 'admin/admin-dashboard.php',
        'admin'        => 'admin/admin-dashboard.php',
        'org_admin'    => 'org/org-dashboard.php',
        'psychologist' => 'psychologist/psychologist-dashboard.php',
        default        => 'dashboard/userdash/user-dashboard.php',
    };
}

function is_super_admin(?array $user): bool
{
    return $user !== null && in_array($user['role'], ['super_admin', 'admin'], true);
}

function redirect_by_role(array $user): never
{
    redirect(dashboard_path_for_role($user['role']));
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        flash('warning', 'Please log in to continue.');
        redirect('public/login.php');
    }
    return $user;
}

function require_role(string|array $roles): array
{
    $user = require_login();
    $allowed = is_array($roles) ? $roles : [$roles];
    // Allow super_admin on legacy 'admin' routes while strictly keeping org_admin isolated
    if (in_array('admin', $allowed, true) && !in_array('super_admin', $allowed, true)) {
        $allowed[] = 'super_admin';
    }
    if (!in_array($user['role'], $allowed, true)) {
        flash('error', 'You do not have permission to access that area.');
        redirect_by_role($user);
    }
    return $user;
}

function login_throttle_file(string $scopeKey): string
{
    $dir = CACHE_DIR . DIRECTORY_SEPARATOR . 'login_attempts';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir . DIRECTORY_SEPARATOR . hash('sha256', $scopeKey) . '.json';
}

function login_throttle_check_file(string $file): ?int
{
    if (!is_file($file)) {
        return null;
    }
    $data = json_decode((string)@file_get_contents($file), true);
    if (!is_array($data)) {
        return null;
    }
    $lockedUntil = (int)($data['locked_until'] ?? 0);
    return ($lockedUntil > time()) ? ($lockedUntil - time()) : null;
}

function login_throttle_record_file(string $file, int $maxAttempts): void
{
    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return;
    }
    if (flock($fp, LOCK_EX)) {
        $raw = stream_get_contents($fp);
        $now = time();
        $data = $raw ? (json_decode($raw, true) ?: []) : [];
        $attempts = array_filter((array)($data['attempts'] ?? []), fn($ts) => (int)$ts > ($now - LOGIN_LOCKOUT_SECONDS));
        $attempts[] = $now;
        $lockedUntil = count($attempts) >= $maxAttempts ? ($now + LOGIN_LOCKOUT_SECONDS) : 0;
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, (string)json_encode(['attempts' => array_values($attempts), 'locked_until' => $lockedUntil]));
        fflush($fp);
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

function login_is_locked(string $email): ?int
{
    $normEmail = strtolower(trim($email));
    $ip = client_ip();
    $checks = [
        login_throttle_file('pair|' . $ip . '|' . $normEmail),
        login_throttle_file('acct|' . $normEmail),
        login_throttle_file('ip|' . $ip),
    ];
    foreach ($checks as $f) {
        $wait = login_throttle_check_file($f);
        if ($wait !== null) {
            return $wait;
        }
    }
    return null;
}

function login_record_failure(string $email): void
{
    $normEmail = strtolower(trim($email));
    $ip = client_ip();
    login_throttle_record_file(login_throttle_file('pair|' . $ip . '|' . $normEmail), LOGIN_MAX_ATTEMPTS);
    login_throttle_record_file(login_throttle_file('acct|' . $normEmail), LOGIN_MAX_ATTEMPTS * 2);
    login_throttle_record_file(login_throttle_file('ip|' . $ip), LOGIN_MAX_ATTEMPTS * 4);
}

function login_clear_failures(string $email): void
{
    $normEmail = strtolower(trim($email));
    $ip = client_ip();
    foreach ([
        login_throttle_file('pair|' . $ip . '|' . $normEmail),
        login_throttle_file('acct|' . $normEmail),
    ] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
}

function attempt_login(string $email, string $password): array
{
    $email = strtolower(trim($email));
    if ($email === '' || $password === '') {
        return ['ok' => false, 'error' => 'Please enter both email and password.'];
    }

    $waitSeconds = login_is_locked($email);
    if ($waitSeconds !== null) {
        $mins = max(1, (int)ceil($waitSeconds / 60));
        return ['ok' => false, 'error' => "Too many failed login attempts. Please wait {$mins} minute(s) and try again."];
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE LOWER(email) = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    $dummyHash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
    $pwHash = $user ? (string)$user['password_hash'] : $dummyHash;
    $pwOk = password_verify($password, $pwHash);

    if (!$user || !$pwOk) {
        login_record_failure($email);
        app_log('warning', 'Failed login attempt for email: ' . $email);
        return ['ok' => false, 'error' => 'Invalid email or password.'];
    }

    if ($user['status'] === 'suspended') {
        return ['ok' => false, 'error' => 'Your account has been suspended. Please contact support.'];
    }

    if ($user['status'] === 'inactive') {
        return ['ok' => false, 'error' => 'Your account is currently inactive. Please contact support.'];
    }

    login_clear_failures($email);

    // If 2FA / TOTP is enabled on this account, defer session creation until verify-2fa.php passes
    if (!empty($user['totp_enabled']) && !empty($user['totp_secret_enc'])) {
        return ['ok' => false, 'requires_2fa' => true, 'user' => $user];
    }

    complete_login_session($user, 'Successful login');
    return ['ok' => true, 'user' => $user];
}

function cc_stateless_auth_key(): ?string
{
    if (trim((string)APP_KEY) !== '') {
        return hash('sha256', APP_KEY . '|cc-stateless-auth-v1', true);
    }
    if (defined('IS_VERCEL') && IS_VERCEL) {
        $proj = (string)(getenv('VERCEL_PROJECT_ID') ?: '');
        $repo = (string)(getenv('VERCEL_GIT_REPO_ID') ?: '');
        if ($proj !== '' || $repo !== '') {
            return hash('sha256', 'cc-vercel-auth|' . $proj . '|' . $repo . '|' . APP_NAME, true);
        }
    }
    return null;
}

function cc_set_stateless_auth_cookie(array $user, int $loginAt): void
{
    if (!defined('IS_VERCEL') || !IS_VERCEL || SESSION_DRIVER !== 'files' || PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    $key = cc_stateless_auth_key();
    if ($key === null) {
        return;
    }
    $payload = rtrim(strtr(base64_encode((string)json_encode([
        'uid'      => (int)$user['id'],
        'role'     => (string)$user['role'],
        'login_at' => $loginAt,
        'exp'      => $loginAt + SESSION_ABSOLUTE_TIMEOUT,
    ])), '+/', '-_'), '=');
    $sig = rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, $key, true)), '+/', '-_'), '=');
    $isHttps = SESSION_SECURE_COOKIE || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie('cc_auth', $payload . '.' . $sig, [
        'expires'  => $loginAt + SESSION_ABSOLUTE_TIMEOUT,
        'path'     => '/',
        'httponly' => true,
        'samesite' => SESSION_SAMESITE,
        'secure'   => $isHttps,
    ]);
}

function cc_clear_stateless_auth_cookie(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    $isHttps = SESSION_SECURE_COOKIE || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie('cc_auth', '', [
        'expires'  => time() - 42000,
        'path'     => '/',
        'httponly' => true,
        'samesite' => SESSION_SAMESITE,
        'secure'   => $isHttps,
    ]);
}

function cc_read_stateless_auth_cookie(): ?array
{
    $raw = (string)($_COOKIE['cc_auth'] ?? '');
    if ($raw === '' || !str_contains($raw, '.')) {
        return null;
    }
    $key = cc_stateless_auth_key();
    if ($key === null) {
        return null;
    }
    [$payload, $sig] = explode('.', $raw, 2);
    $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, $key, true)), '+/', '-_'), '=');
    if (!hash_equals($expected, $sig)) {
        return null;
    }
    $decoded = base64_decode(strtr($payload, '-_', '+/'), true);
    if ($decoded === false) {
        return null;
    }
    $data = json_decode($decoded, true);
    if (!is_array($data) || empty($data['uid']) || empty($data['login_at']) || empty($data['exp'])) {
        return null;
    }
    $now = time();
    if ((int)$data['exp'] <= $now || ($now - (int)$data['login_at']) >= SESSION_ABSOLUTE_TIMEOUT) {
        return null;
    }
    return $data;
}

function complete_login_session(array $user, string $auditDetail = 'Successful login'): void
{
    if (session_status() === PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
        session_regenerate_id(true);
    }

    $loginAt = time();
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['_login_at'] = $loginAt;
    $_SESSION['_last_activity'] = $loginAt;
    cc_set_stateless_auth_cookie($user, $loginAt);

    $upd = db()->prepare('UPDATE users SET last_login_at = ? WHERE id = ?');
    $upd->execute([sql_now(), (int)$user['id']]);

    log_audit((int)$user['id'], 'login', 'user', (int)$user['id'], $auditDetail);
}

function register_account(array $data, ?array $docFile = null): array
{
    $firstName = trim($data['first_name'] ?? '');
    $lastName = trim($data['last_name'] ?? '');
    $email = strtolower(trim($data['email'] ?? ''));
    $phone = trim($data['phone'] ?? '');
    $password = $data['password'] ?? '';
    $confirm = $data['confirm_password'] ?? '';
    $role = ($data['role'] ?? 'user') === 'psychologist' ? 'psychologist' : 'user';

    $idType = trim($data['id_type'] ?? '');
    $idNumber = trim($data['id_number'] ?? '');
    $licenseNumber = trim($data['license_number'] ?? '');
    $specialization = trim($data['specialization'] ?? '');
    $qualification = trim($data['qualification'] ?? '');

    // Validate required fields
    if ($firstName === '' || $lastName === '') {
        return ['ok' => false, 'error' => 'First name and last name are required.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Please enter a valid email address.'];
    }
    if (($pwErr = validate_strong_password($password)) !== null) {
        return ['ok' => false, 'error' => $pwErr];
    }
    if ($password !== $confirm) {
        return ['ok' => false, 'error' => 'Passwords do not match.'];
    }
    if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
        return ['ok' => false, 'error' => 'Please enter a valid phone number.'];
    }
    if ($role === 'psychologist' && ($licenseNumber === '' || $specialization === '')) {
        return ['ok' => false, 'error' => 'License number and specialization are required for psychologist registration.'];
    }

    // Enforce unique verified identity constraints (Algorithm 1 in proposal)
    $pdo = db();
    $chkEmail = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1');
    $chkEmail->execute([$email]);
    if ($chkEmail->fetch()) {
        return ['ok' => false, 'error' => 'An account with this email already exists.'];
    }

    if ($phone !== '') {
        $chkPhone = $pdo->prepare('SELECT id FROM users WHERE phone = ? LIMIT 1');
        $chkPhone->execute([$phone]);
        if ($chkPhone->fetch()) {
            return ['ok' => false, 'error' => 'An account with this phone number already exists (one account per verified identity).'];
        }
    }

    if ($idNumber !== '') {
        $chkId = $pdo->prepare('SELECT id FROM users WHERE id_number = ? LIMIT 1');
        $chkId->execute([$idNumber]);
        if ($chkId->fetch()) {
            return ['ok' => false, 'error' => 'This identity document number is already registered (one account per verified identity).'];
        }
    }

    if ($role === 'psychologist' && $licenseNumber !== '') {
        $chkLic = $pdo->prepare('SELECT id FROM users WHERE license_number = ? LIMIT 1');
        $chkLic->execute([$licenseNumber]);
        if ($chkLic->fetch()) {
            return ['ok' => false, 'error' => 'This license number is already registered.'];
        }
    }

    // Optional identity / credential document upload
    $docPath = null;
    if ($docFile !== null) {
        $upload = handle_upload($docFile, 'document');
        if (!$upload['ok']) {
            return ['ok' => false, 'error' => $upload['error']];
        }
        $docPath = $upload['path'];
    }

    $username = generate_unique_username($firstName, $lastName);
    $hash = password_hash($password, PASSWORD_DEFAULT);

    // Determine initial status & verification status
    $verificationStatus = 'unverified';
    $status = 'active';
    if ($role === 'psychologist') {
        $status = 'pending';
        $verificationStatus = 'pending';
    } elseif ($idNumber !== '' || $docPath !== null) {
        $verificationStatus = 'pending';
    }

    $stmt = $pdo->prepare(
        'INSERT INTO users (
            first_name, last_name, username, email, phone, password_hash, role, status,
            verification_status, id_type, id_number, id_document_path,
            license_number, specialization, qualification
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $firstName,
        $lastName,
        $username,
        $email,
        $phone !== '' ? $phone : null,
        $hash,
        $role,
        $status,
        $verificationStatus,
        $idType !== '' ? $idType : null,
        $idNumber !== '' ? $idNumber : null,
        $docPath,
        $role === 'psychologist' && $licenseNumber !== '' ? $licenseNumber : null,
        $role === 'psychologist' && $specialization !== '' ? $specialization : null,
        $role === 'psychologist' && $qualification !== '' ? $qualification : null,
    ]);

    $newId = (int)$pdo->lastInsertId();

    create_notification(
        $newId,
        'system',
        'Welcome to CareConnect!',
        $role === 'psychologist'
            ? 'Your psychologist application has been received and is pending admin credential verification.'
            : ($verificationStatus === 'pending'
                ? 'Your account is created and your identity verification is pending admin review.'
                : 'Your account is ready. Complete identity verification from your profile to unlock verified member status.'),
        $role === 'psychologist' ? 'psychologist/psychologist-profile.php' : 'dashboard/userdash/profile.php'
    );

    if ($verificationStatus === 'pending') {
        notify_admins(
            'verification',
            $role === 'psychologist' ? 'New Psychologist Verification Request' : 'New User Identity Verification',
            $firstName . ' ' . $lastName . ' (' . $email . ') submitted details for verification.',
            $role === 'psychologist'
                ? 'admin/admin-view-psychologist.php?id=' . $newId
                : 'admin/admin-view-user.php?id=' . $newId
        );
    }

    log_audit($newId, 'register', 'user', $newId, 'Registered as ' . $role);

    return ['ok' => true, 'user_id' => $newId, 'role' => $role];
}

function logout_user(): void
{
    $uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    if ($uid) {
        log_audit($uid, 'logout', 'user', $uid, 'User logged out');
    }
    $_SESSION = [];
    cc_clear_stateless_auth_cookie();
    if (ini_get('session.use_cookies') && PHP_SAPI !== 'cli') {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}
