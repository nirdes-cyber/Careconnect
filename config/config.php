<?php
declare(strict_types=1);

// Prevent double-loading
if (defined('CARECONNECT_CONFIG_LOADED')) {
    return;
}
define('CARECONNECT_CONFIG_LOADED', true);

define('APP_ROOT', dirname(__DIR__));
define('IS_VERCEL', getenv('VERCEL') === '1' || getenv('VERCEL_ENV') !== false);

/**
 * Lightweight zero-dependency .env loader.
 * Real environment variables (e.g., from server/tests) always take precedence.
 */
if (!function_exists('cc_load_env')) {
    function cc_load_env(string $envFile): void
    {
        if (!is_file($envFile)) {
            return;
        }
        $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $val = trim(substr($trimmed, $pos + 1));
            if ($key === '' || !preg_match('/^[A-Z0-9_]+$/i', $key)) {
                continue;
            }
            // Strip surrounding matching quotes
            if (strlen($val) >= 2 && (($val[0] === '"' && $val[-1] === '"') || ($val[0] === "'" && $val[-1] === "'"))) {
                $val = substr($val, 1, -1);
            }
            // Do not overwrite already-set process env vars
            if (getenv($key) === false && !array_key_exists($key, $_ENV)) {
                putenv("$key=$val");
                $_ENV[$key] = $val;
            }
        }
    }
}

if (!function_exists('cc_env')) {
    function cc_env(string $key, string $default = ''): string
    {
        $val = getenv($key);
        if ($val !== false) {
            return $val;
        }
        return isset($_ENV[$key]) ? (string)$_ENV[$key] : $default;
    }
}

cc_load_env(APP_ROOT . DIRECTORY_SEPARATOR . '.env');

define('APP_NAME', cc_env('APP_NAME', 'CareConnect'));
define('APP_TAGLINE', 'Anonymous Mental Health Support & Counseling System');
define('APP_ENV', cc_env('CARECONNECT_APP_ENV', cc_env('APP_ENV', 'production')));
define('APP_DEBUG', filter_var(cc_env('APP_DEBUG', APP_ENV === 'development' ? 'true' : 'false'), FILTER_VALIDATE_BOOLEAN));

// Auto-detect base URL so app works at BOTH http://localhost/Careconnect/ (XAMPP),
// http://127.0.0.1:8080/ (PHP built-in server), and Vercel root domain (/).
if (!defined('BASE_URL')) {
    $envBase = getenv('CARECONNECT_BASE_URL');
    $appUrl = cc_env('APP_URL', '');
    if ($envBase !== false) {
        define('BASE_URL', rtrim($envBase, '/'));
    } elseif ($appUrl !== '') {
        $parsedPath = parse_url($appUrl, PHP_URL_PATH) ?: '';
        define('BASE_URL', rtrim($parsedPath, '/'));
    } elseif (PHP_SAPI === 'cli' || IS_VERCEL) {
        define('BASE_URL', '');
    } else {
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        $appReal = realpath(APP_ROOT);
        if ($docRoot && $appReal && str_starts_with(strtolower($appReal), strtolower($docRoot))) {
            $rel = str_replace('\\', '/', substr($appReal, strlen($docRoot)));
            define('BASE_URL', rtrim($rel, '/'));
        } else {
            define('BASE_URL', '');
        }
    }
}

// Database driver: supports CARECONNECT_* test overrides first, then .env DB_*.
// On Vercel test deployments without DB_HOST set, safely fall back to ephemeral SQLite in /tmp.
$defaultDbDriver = (IS_VERCEL && cc_env('DB_HOST', '') === '' && cc_env('CARECONNECT_DB_HOST', '') === '') ? 'sqlite' : 'mysql';
$defaultSqlitePath = IS_VERCEL
    ? '/tmp/careconnect.sqlite'
    : (APP_ROOT . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'careconnect.sqlite');
define('DB_DRIVER', cc_env('CARECONNECT_DB_DRIVER', cc_env('DB_DRIVER', $defaultDbDriver)));
define('DB_HOST', cc_env('CARECONNECT_DB_HOST', cc_env('DB_HOST', '127.0.0.1')));
define('DB_PORT', cc_env('CARECONNECT_DB_PORT', cc_env('DB_PORT', '3306')));
define('DB_NAME', cc_env('CARECONNECT_DB_NAME', cc_env('DB_NAME', 'careconnect')));
define('DB_USER', cc_env('CARECONNECT_DB_USER', cc_env('DB_USER', 'root')));
define('DB_PASS', getenv('CARECONNECT_DB_PASS') !== false ? (string)getenv('CARECONNECT_DB_PASS') : cc_env('DB_PASS', ''));
define('DB_SSL', filter_var(cc_env('DB_SSL', 'false'), FILTER_VALIDATE_BOOLEAN));
define('DB_SSL_CA', cc_env('DB_SSL_CA', ''));
define('DB_SQLITE_PATH', cc_env('CARECONNECT_SQLITE_PATH', $defaultSqlitePath));

// Storage & Upload Paths (/tmp on Vercel because serverless bundle filesystem is read-only)
define('STORAGE_DIR', IS_VERCEL ? '/tmp/careconnect_storage' : (APP_ROOT . DIRECTORY_SEPARATOR . 'storage'));
define('LOG_DIR', STORAGE_DIR . DIRECTORY_SEPARATOR . 'logs');
define('CACHE_DIR', STORAGE_DIR . DIRECTORY_SEPARATOR . 'cache');
define('UPLOAD_DIR', IS_VERCEL ? '/tmp/careconnect_uploads' : (APP_ROOT . DIRECTORY_SEPARATOR . 'uploads'));
define('UPLOAD_DOCS_DIR', UPLOAD_DIR . DIRECTORY_SEPARATOR . 'documents');
define('UPLOAD_AVATARS_DIR', UPLOAD_DIR . DIRECTORY_SEPARATOR . 'avatars');
define('MAX_UPLOAD_BYTES', max(1, (int)cc_env('MAX_UPLOAD_MB', '5')) * 1024 * 1024);

// Security & Rate Limiting
define('APP_KEY', cc_env('APP_KEY', ''));
define('TOTP_ENC_KEY', cc_env('TOTP_ENC_KEY', ''));
define('SESSION_COOKIE_NAME', cc_env('SESSION_NAME', 'careconnect_sess'));
// Default to database sessions on Vercel + MySQL so logins survive across serverless instances
$defaultSessionDriver = (IS_VERCEL && DB_DRIVER === 'mysql') ? 'database' : 'files';
define('SESSION_DRIVER', cc_env('SESSION_DRIVER', $defaultSessionDriver));
define('SESSION_SECURE_COOKIE', filter_var(cc_env('SESSION_SECURE', APP_ENV === 'production' ? 'true' : 'false'), FILTER_VALIDATE_BOOLEAN));
define('SESSION_SAMESITE', in_array(cc_env('SESSION_SAMESITE', 'Lax'), ['Lax', 'Strict', 'None'], true) ? cc_env('SESSION_SAMESITE', 'Lax') : 'Lax');
// 7 days (168 hours = 604800 seconds) login lifetime before automatic logout
define('SESSION_ABSOLUTE_TIMEOUT', max(300, (int)cc_env('SESSION_ABSOLUTE_TIMEOUT', '604800')));
define('SESSION_IDLE_TIMEOUT', max(300, (int)cc_env('SESSION_IDLE_TIMEOUT', '604800')));
define('LOGIN_MAX_ATTEMPTS', max(3, (int)cc_env('LOGIN_MAX_ATTEMPTS', '5')));
define('LOGIN_LOCKOUT_SECONDS', max(60, (int)cc_env('LOGIN_LOCKOUT_SECONDS', '900')));
define('RATE_LIMIT_REGISTER_MAX', max(5, (int)cc_env('RATE_LIMIT_REGISTER_MAX', '12')));
define('RATE_LIMIT_FORGOT_MAX', max(3, (int)cc_env('RATE_LIMIT_FORGOT_MAX', '5')));
define('RATE_LIMIT_CONTACT_MAX', max(3, (int)cc_env('RATE_LIMIT_CONTACT_MAX', '6')));
define('RATE_LIMIT_2FA_MAX', max(3, (int)cc_env('RATE_LIMIT_2FA_MAX', '5')));
define('RATE_LIMIT_INQUIRY_MAX', max(3, (int)cc_env('RATE_LIMIT_INQUIRY_MAX', '6')));
define('TRUSTED_PROXIES', array_values(array_filter(array_map('trim', explode(',', cc_env('TRUSTED_PROXIES', ''))))));

// Real-Time WebSocket Messaging (server-side secret NEVER exposed to browser; strict key separation)
// On Vercel serverless, default to false so chat uses clean HTTP polling fallback automatically.
define('WS_ENABLED', filter_var(cc_env('WS_ENABLED', IS_VERCEL ? 'false' : 'true'), FILTER_VALIDATE_BOOLEAN));
define('WS_HOST', cc_env('WS_HOST', '127.0.0.1'));
define('WS_PORT', max(1024, min(65535, (int)cc_env('WS_PORT', '8090'))));
define('WS_PUBLIC_URL', cc_env('WS_PUBLIC_URL', 'ws://127.0.0.1:8090'));
define('WS_SHARED_SECRET', cc_env('WS_SHARED_SECRET', ''));
define('WS_TOKEN_TTL', max(60, min(3600, (int)cc_env('WS_TOKEN_TTL', '900'))));
define('WS_ALLOWED_ORIGINS', array_values(array_filter(array_map('trim', explode(',', cc_env('WS_ALLOWED_ORIGINS', 'http://localhost,http://127.0.0.1'))))));

// Load Balancer / Health Check
define('HEALTH_CHECK_TOKEN', cc_env('HEALTH_CHECK_TOKEN', ''));

// Google OAuth 2.0 (Sign in / Create Account with Google)
define('GOOGLE_CLIENT_ID', trim(cc_env('GOOGLE_CLIENT_ID', '')));
define('GOOGLE_CLIENT_SECRET', trim(cc_env('GOOGLE_CLIENT_SECRET', '')));
define('GOOGLE_REDIRECT_URI', trim(cc_env('GOOGLE_REDIRECT_URI', '')));

// Timezone (Nepal Standard Time)
date_default_timezone_set(cc_env('APP_TIMEZONE', 'Asia/Kathmandu'));

// Shared Enums
define('POST_CATEGORIES', [
    'Anxiety',
    'Depression',
    'Stress',
    'Sleep Issues',
    'Relationships',
    'Academic Pressure',
    'Other',
]);

define('SESSION_TYPES', [
    'Video Consultation',
    'Audio Consultation',
    'Chat Counseling',
    'In-Person',
]);

define('APPOINTMENT_TIME_SLOTS', [
    '09:00 AM',
    '10:30 AM',
    '12:00 PM',
    '02:00 PM',
    '03:30 PM',
    '05:00 PM',
]);

define('ID_TYPES', [
    'Citizenship Card',
    'National ID',
    'Student ID',
    'Passport',
    'Driving License',
]);
