<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

// Ensure runtime log directory exists
if (!is_dir(LOG_DIR)) {
    @mkdir(LOG_DIR, 0775, true);
}
$logFile = LOG_DIR . DIRECTORY_SEPARATOR . 'app.log';
ini_set('log_errors', '1');
ini_set('error_log', $logFile);

// Environment-aware error visibility (fail-closed: hide stack traces unless APP_DEBUG=true)
if (!APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    set_exception_handler(function (Throwable $e) use ($logFile): void {
        $msg = '[' . date('Y-m-d H:i:s') . '] Uncaught ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . PHP_EOL;
        @file_put_contents($logFile, $msg, FILE_APPEND | LOCK_EX);
        if (defined('IS_VERCEL') && IS_VERCEL) {
            @file_put_contents('php://stderr', $msg);
        }
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $msg);
            exit(1);
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=UTF-8');
        }
        $homeHref = (BASE_URL === '' ? '/' : BASE_URL . '/');
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Something went wrong | CareConnect</title><style>body{font-family:system-ui,sans-serif;background:#f4f6fb;color:#0f172a;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px}.box{max-width:460px;background:#fff;padding:34px;border-radius:18px;box-shadow:0 12px 32px rgba(15,23,42,.08);text-align:center}h1{margin:0 0 10px;font-size:1.4rem}p{color:#64748b;line-height:1.6}a{display:inline-block;margin-top:16px;padding:10px 20px;border-radius:10px;background:#4f46e5;color:#fff;text-decoration:none;font-weight:600}</style></head><body><div class="box"><h1>Something went wrong</h1><p>We hit an unexpected issue while processing your request. The error has been logged safely.</p><a href="' . htmlspecialchars($homeHref, ENT_QUOTES, 'UTF-8') . '">Return Home</a></div></body></html>';
        exit;
    });
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
}

// Security headers (web requests)
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    header('X-Permitted-Cross-Domain-Policies: none');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header("Content-Security-Policy-Report-Only: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net; font-src 'self' https://fonts.gstatic.com https://cdn.jsdelivr.net; img-src 'self' data:; connect-src 'self' ws: wss:;");
    if (SESSION_SECURE_COOKIE || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    header_remove('X-Powered-By');
}

// Start hardened session
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    if (SESSION_DRIVER === 'database') {
        require_once __DIR__ . '/db_session.php';
        try {
            session_set_save_handler(new CareConnectDbSessionHandler(db(), SESSION_ABSOLUTE_TIMEOUT), true);
        } catch (Throwable $se) {
            @file_put_contents($logFile, '[' . date('Y-m-d H:i:s') . '] DB session init failed, falling back to files: ' . $se->getMessage() . PHP_EOL, FILE_APPEND | LOCK_EX);
        }
    } else {
        $customSessDir = getenv('CARECONNECT_SESSION_DIR');
        if ($customSessDir && is_dir($customSessDir) && is_writable($customSessDir)) {
            session_save_path($customSessDir);
        } elseif (!session_save_path() || !@is_writable(session_save_path())) {
            session_save_path(sys_get_temp_dir());
        }
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)SESSION_ABSOLUTE_TIMEOUT);
    $isHttps = SESSION_SECURE_COOKIE || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => SESSION_ABSOLUTE_TIMEOUT,
        'path'     => '/',
        'httponly' => true,
        'samesite' => SESSION_SAMESITE,
        'secure'   => $isHttps,
    ]);
    session_name(SESSION_COOKIE_NAME);
    session_start();

    $nowTs = time();
    $sessionExpired = false;
    // Absolute 7-day (168-hour) login session expiration -> automatic logout
    if (!empty($_SESSION['user_id']) && !empty($_SESSION['_login_at']) && ($nowTs - (int)$_SESSION['_login_at']) >= SESSION_ABSOLUTE_TIMEOUT) {
        $sessionExpired = true;
    }
    // Idle timeout guard (defaults to 7 days as well, configurable via .env)
    if (!empty($_SESSION['user_id']) && !empty($_SESSION['_last_activity']) && ($nowTs - (int)$_SESSION['_last_activity']) >= SESSION_IDLE_TIMEOUT) {
        $sessionExpired = true;
    }
    if ($sessionExpired) {
        $_SESSION = [];
        session_regenerate_id(true);
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie('cc_auth', '', [
                'expires'  => time() - 42000,
                'path'     => '/',
                'httponly' => true,
                'samesite' => SESSION_SAMESITE,
                'secure'   => $isHttps,
            ]);
        }
        $_SESSION['_flashes'] = [['type' => 'warning', 'message' => 'Your 7-day login session has expired. Please log in again.']];
    }
    $_SESSION['_last_activity'] = $nowTs;
} elseif (session_status() === PHP_SESSION_NONE && !isset($_SESSION)) {
    $_SESSION = [];
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/rate_limit.php';
require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/charts.php';
require_once __DIR__ . '/ws_token.php';
require_once __DIR__ . '/message_guard.php';
require_once __DIR__ . '/safety_watch.php';
require_once __DIR__ . '/payments.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/uploads.php';
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/google_auth.php';

// On Vercel ephemeral-disk mode (no external MySQL session store yet),
// restore session cleanly from HMAC-SHA256 signed HttpOnly cc_auth cookie.
if (defined('IS_VERCEL') && IS_VERCEL && SESSION_DRIVER === 'files' && PHP_SAPI !== 'cli' && empty($_SESSION['user_id']) && !empty($_COOKIE['cc_auth'])) {
    $restored = cc_read_stateless_auth_cookie();
    if ($restored !== null) {
        $_SESSION['user_id'] = (int)$restored['uid'];
        $_SESSION['user_role'] = (string)$restored['role'];
        $_SESSION['_login_at'] = (int)$restored['login_at'];
        $_SESSION['_last_activity'] = time();
    } else {
        cc_clear_stateless_auth_cookie();
    }
}
