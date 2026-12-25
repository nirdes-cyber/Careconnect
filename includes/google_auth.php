<?php
declare(strict_types=1);

/**
 * CareConnect Google OAuth 2.0 Helper (@gmail.com strictly enforced)
 * Zero third-party library required — uses cURL (or PHP stream HTTP fallback).
 */

function cc_google_is_configured(): bool
{
    return defined('GOOGLE_CLIENT_ID') && GOOGLE_CLIENT_ID !== ''
        && defined('GOOGLE_CLIENT_SECRET') && GOOGLE_CLIENT_SECRET !== '';
}

function cc_google_redirect_uri(): string
{
    if (defined('GOOGLE_REDIRECT_URI') && GOOGLE_REDIRECT_URI !== '') {
        return GOOGLE_REDIRECT_URI;
    }
    $rel = url('public/google-callback.php');
    if (PHP_SAPI !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            ? 'https' : 'http';
        return $scheme . '://' . $_SERVER['HTTP_HOST'] . $rel;
    }
    $appUrl = rtrim(cc_env('APP_URL', ''), '/');
    return $appUrl !== '' ? $appUrl . $rel : $rel;
}

function cc_ensure_google_schema(?PDO $pdo = null): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    $pdo = $pdo ?? db();
    try {
        if (DB_DRIVER === 'sqlite') {
            $cols = [];
            foreach ($pdo->query('PRAGMA table_info(users)') as $c) {
                $cols[(string)$c['name']] = true;
            }
            if (empty($cols['google_id'])) {
                $pdo->exec('ALTER TABLE users ADD COLUMN google_id TEXT DEFAULT NULL');
                $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_users_google_id ON users(google_id)');
            }
            if (empty($cols['auth_provider'])) {
                $pdo->exec("ALTER TABLE users ADD COLUMN auth_provider TEXT NOT NULL DEFAULT 'local'");
            }
        } else {
            $cols = [];
            foreach ($pdo->query('SHOW COLUMNS FROM users') as $c) {
                $cols[(string)$c['Field']] = true;
            }
            if (empty($cols['google_id'])) {
                $pdo->exec('ALTER TABLE users ADD COLUMN google_id VARCHAR(64) DEFAULT NULL AFTER totp_enabled_at');
                $pdo->exec('ALTER TABLE users ADD UNIQUE KEY uq_users_google_id (google_id)');
            }
            if (empty($cols['auth_provider'])) {
                $pdo->exec("ALTER TABLE users ADD COLUMN auth_provider VARCHAR(20) NOT NULL DEFAULT 'local' AFTER google_id");
            }
        }
    } catch (Throwable $e) {
        app_log('warning', 'Google schema check note: ' . $e->getMessage());
    }
}

function cc_google_auth_url(string $mode = 'login', string $role = 'user'): string
{
    $mode = $mode === 'register' ? 'register' : 'login';
    $role = in_array($role, ['user', 'psychologist', 'organization'], true) ? $role : 'user';
    $state = bin2hex(random_bytes(32));

    $_SESSION['_google_oauth'] = [
        'state'      => $state,
        'mode'       => $mode,
        'role'       => $role,
        'created_at' => time(),
    ];

    $params = [
        'client_id'     => GOOGLE_CLIENT_ID,
        'redirect_uri'  => cc_google_redirect_uri(),
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $state,
        'prompt'        => 'select_account',
        'hd'            => 'gmail.com',
    ];
    return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

function cc_google_http_json(string $url, ?array $postFields = null, ?string $bearerToken = null): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $headers = ['Accept: application/json'];
        if ($bearerToken !== null && $bearerToken !== '') {
            $headers[] = 'Authorization: Bearer ' . $bearerToken;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        if ($postFields !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields, '', '&'));
        }
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $json = is_string($raw) ? json_decode($raw, true) : null;
        return [
            'ok'     => $status >= 200 && $status < 300 && is_array($json),
            'status' => $status,
            'data'   => is_array($json) ? $json : [],
            'error'  => $err ?: (is_array($json) ? (string)($json['error_description'] ?? $json['error'] ?? '') : 'HTTP ' . $status),
        ];
    }

    $headers = "Accept: application/json\r\n";
    $opts = ['http' => ['timeout' => 15, 'ignore_errors' => true]];
    if ($postFields !== null) {
        $headers .= "Content-Type: application/x-www-form-urlencoded\r\n";
        $opts['http']['method'] = 'POST';
        $opts['http']['content'] = http_build_query($postFields, '', '&');
    } else {
        $opts['http']['method'] = 'GET';
    }
    if ($bearerToken !== null && $bearerToken !== '') {
        $headers .= "Authorization: Bearer {$bearerToken}\r\n";
    }
    $opts['http']['header'] = $headers;
    $raw = @file_get_contents($url, false, stream_context_create($opts));
    $json = is_string($raw) ? json_decode($raw, true) : null;
    return [
        'ok'     => is_array($json) && empty($json['error']),
        'status' => is_array($json) ? 200 : 500,
        'data'   => is_array($json) ? $json : [],
        'error'  => is_array($json) ? (string)($json['error_description'] ?? $json['error'] ?? '') : 'Request failed',
    ];
}

function cc_google_exchange_code(string $code): array
{
    $tok = cc_google_http_json('https://oauth2.googleapis.com/token', [
        'code'          => $code,
        'client_id'     => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'redirect_uri'  => cc_google_redirect_uri(),
        'grant_type'    => 'authorization_code',
    ]);
    if (!$tok['ok'] || empty($tok['data']['access_token'])) {
        return ['ok' => false, 'error' => 'Google sign-in could not be verified: ' . ($tok['error'] ?: 'token error')];
    }
    $info = cc_google_http_json('https://openidconnect.googleapis.com/v1/userinfo', null, (string)$tok['data']['access_token']);
    if (!$info['ok'] || empty($info['data']['sub']) || empty($info['data']['email'])) {
        return ['ok' => false, 'error' => 'Could not load your Google account profile.'];
    }
    return ['ok' => true, 'profile' => $info['data']];
}

/**
 * Process a verified Google OpenID profile:
 * - Strictly enforces @gmail.com + verified email
 * - Signs in existing linked/matching user (respecting suspension, 2FA, and pending verification gate)
 * - Or creates a new pending account (User directly, or Psychologist / Partner Organization via google-complete.php),
 *   notifies Super Admin immediately, and sends Registration Confirmation email.
 */
function cc_google_process_profile(array $profile, string $mode = 'login', string $role = 'user', array $extra = []): array
{
    $sub = trim((string)($profile['sub'] ?? ''));
    $email = strtolower(trim((string)($profile['email'] ?? '')));
    $emailVerified = !empty($profile['email_verified']);
    $givenName = trim((string)($profile['given_name'] ?? ''));
    $familyName = trim((string)($profile['family_name'] ?? ''));
    $fullName = trim((string)($profile['name'] ?? ''));

    if ($sub === '' || $email === '' || !$emailVerified) {
        return ['ok' => false, 'error' => 'Google account email must be verified before continuing.'];
    }
    if (!cc_is_gmail_address($email)) {
        return ['ok' => false, 'error' => 'Only @gmail.com Google accounts are allowed on CareConnect.'];
    }

    if ($givenName === '' && $fullName !== '') {
        $parts = preg_split('/\s+/', $fullName, 2) ?: [];
        $givenName = trim((string)($parts[0] ?? 'Member'));
        $familyName = $familyName !== '' ? $familyName : trim((string)($parts[1] ?? 'User'));
    }
    if ($givenName === '') {
        $givenName = 'Member';
    }
    if ($familyName === '') {
        $familyName = 'User';
    }

    $pdo = db();
    cc_ensure_google_schema($pdo);

    $stmt = $pdo->prepare('SELECT * FROM users WHERE google_id = ? OR LOWER(email) = ? LIMIT 1');
    $stmt->execute([$sub, $email]);
    $existing = $stmt->fetch();

    if ($existing) {
        if ($existing['status'] === 'suspended') {
            return ['ok' => false, 'error' => 'Your account has been suspended. Please contact support.'];
        }
        if ($existing['status'] === 'inactive') {
            return ['ok' => false, 'error' => 'Your account is currently inactive. Please contact support.'];
        }
        if (empty($existing['google_id'])) {
            $pdo->prepare("UPDATE users SET google_id = ?, auth_provider = CASE WHEN auth_provider = 'local' THEN 'google' ELSE auth_provider END, updated_at = ? WHERE id = ?")
                ->execute([$sub, sql_now(), (int)$existing['id']]);
            $existing['google_id'] = $sub;
        }
        if (!empty($existing['totp_enabled']) && !empty($existing['totp_secret_enc'])) {
            if (session_status() === PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
                session_regenerate_id(true);
            }
            $_SESSION['_pending_2fa'] = [
                'user_id'    => (int)$existing['id'],
                'expires_at' => time() + 300,
            ];
            return ['ok' => true, 'requires_2fa' => true, 'user' => $existing, 'redirect' => 'public/verify-2fa.php'];
        }
        complete_login_session($existing, 'Signed in with Google');
        return [
            'ok'       => true,
            'is_new'   => false,
            'user'     => $existing,
            'redirect' => login_destination_for_user($existing),
        ];
    }

    // Brand-new Google user: if creating Psychologist or Organization and extra fields are missing, prompt completion step
    $roleChoice = in_array($role, ['user', 'psychologist', 'organization'], true) ? $role : 'user';
    $licenseNumber = trim((string)($extra['license_number'] ?? ''));
    $specialization = trim((string)($extra['specialization'] ?? ''));
    $qualification = trim((string)($extra['qualification'] ?? ''));
    $orgName = trim((string)($extra['org_name'] ?? ''));
    $orgTypeCandidate = (string)($extra['org_type'] ?? 'hospital');
    $orgType = in_array($orgTypeCandidate, ['hospital', 'clinic', 'school', 'government', 'ngo', 'other'], true) ? $orgTypeCandidate : 'hospital';
    $orgLocation = trim((string)($extra['org_location'] ?? ''));
    $phone = trim((string)($extra['phone'] ?? ''));

    if ($roleChoice === 'psychologist' && ($licenseNumber === '' || $specialization === '')) {
        $_SESSION['_google_pending_signup'] = [
            'profile'    => $profile,
            'role'       => 'psychologist',
            'created_at' => time(),
        ];
        return ['ok' => true, 'needs_completion' => true, 'redirect' => 'public/google-complete.php'];
    }
    if ($roleChoice === 'organization' && $orgName === '') {
        $_SESSION['_google_pending_signup'] = [
            'profile'    => $profile,
            'role'       => 'organization',
            'created_at' => time(),
        ];
        return ['ok' => true, 'needs_completion' => true, 'redirect' => 'public/google-complete.php'];
    }

    if ($phone !== '') {
        $chkPhone = $pdo->prepare('SELECT id FROM users WHERE phone = ? LIMIT 1');
        $chkPhone->execute([$phone]);
        if ($chkPhone->fetch()) {
            return ['ok' => false, 'error' => 'An account with this phone number already exists.'];
        }
    }
    if ($roleChoice === 'psychologist' && $licenseNumber !== '') {
        $chkLic = $pdo->prepare('SELECT id FROM users WHERE license_number = ? LIMIT 1');
        $chkLic->execute([$licenseNumber]);
        if ($chkLic->fetch()) {
            return ['ok' => false, 'error' => 'This license number is already registered.'];
        }
    }

    $dbRole = match ($roleChoice) {
        'psychologist' => 'psychologist',
        'organization' => 'org_admin',
        default        => 'user',
    };
    $status = $dbRole === 'user' ? 'active' : 'pending';
    $orgId = null;

    if ($dbRole === 'org_admin') {
        $orgCode = generate_org_code();
        $pdo->prepare(
            "INSERT INTO organizations (org_code, name, org_type, location, contact_email, contact_phone, status)
             VALUES (?, ?, ?, ?, ?, ?, 'pending')"
        )->execute([
            $orgCode,
            mb_substr($orgName, 0, 160),
            $orgType,
            $orgLocation !== '' ? mb_substr($orgLocation, 0, 180) : null,
            $email,
            $phone !== '' ? $phone : null,
        ]);
        $orgId = (int)$pdo->lastInsertId();
    }

    $username = generate_unique_username($givenName, $familyName);
    $randomPwHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

    $pdo->prepare(
        "INSERT INTO users (
            first_name, last_name, username, email, phone, password_hash, role, organization_id, status,
            verification_status, license_number, specialization, qualification, google_id, auth_provider
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, 'google')"
    )->execute([
        mb_substr($givenName, 0, 80),
        mb_substr($familyName, 0, 80),
        $username,
        $email,
        $phone !== '' ? $phone : null,
        $randomPwHash,
        $dbRole,
        $orgId,
        $status,
        $dbRole === 'psychologist' ? $licenseNumber : null,
        $dbRole === 'psychologist' ? $specialization : null,
        $dbRole === 'psychologist' && $qualification !== '' ? $qualification : null,
        $sub,
    ]);

    $newId = (int)$pdo->lastInsertId();
    $roleLabel = match ($dbRole) {
        'psychologist' => 'Psychologist',
        'org_admin'    => 'Partner Organization',
        default        => 'Member',
    };

    create_notification(
        $newId,
        'system',
        'Welcome to CareConnect!',
        "Your {$roleLabel} account was created with Google and is waiting for Super Admin verification.",
        'public/pending-verification.php'
    );

    $adminLink = match ($dbRole) {
        'psychologist' => 'admin/admin-view-psychologist.php?id=' . $newId,
        'org_admin'    => 'admin/admin-organizations.php',
        default        => 'admin/admin-view-user.php?id=' . $newId,
    };
    $adminSummary = $dbRole === 'org_admin'
        ? "New Organization \"{$orgName}\" ({$orgType}) registered via Google by {$givenName} {$familyName} ({$email}) — awaiting approval."
        : "New {$roleLabel} account via Google: {$givenName} {$familyName} ({$email}) — awaiting verification approval.";

    notify_admins('verification', "New {$roleLabel} Pending Approval", $adminSummary, $adminLink);
    cc_send_registration_email($email, $givenName . ' ' . $familyName, $roleLabel);
    log_audit($newId, 'register_google', 'user', $newId, 'Registered via Google as ' . $dbRole);

    $uStmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $uStmt->execute([$newId]);
    $createdUser = $uStmt->fetch();
    if ($createdUser) {
        complete_login_session($createdUser, 'Created account with Google');
    }

    return [
        'ok'       => true,
        'is_new'   => true,
        'user'     => $createdUser,
        'redirect' => 'public/pending-verification.php',
    ];
}
