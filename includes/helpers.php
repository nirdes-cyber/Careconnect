<?php
declare(strict_types=1);

/**
 * HTML-escape helper (XSS prevention)
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Build app-relative URL that works under XAMPP (/Careconnect/...) and php -S (/...)
 */
function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    if (BASE_URL === '') {
        return '/' . $clean;
    }
    return BASE_URL . ($clean === '' ? '/' : '/' . $clean);
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

function redirect(string $path): never
{
    $target = preg_match('#^https?://#i', $path) ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
}

// ---------- CSRF Protection ----------
function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): bool
{
    $sent = $_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['_csrf_token'] ?? '';
    return is_string($sent) && $sent !== '' && $expected !== '' && hash_equals($expected, $sent);
}

function require_csrf(): void
{
    if (!csrf_verify()) {
        flash('error', 'Your session expired or the security token was invalid. Please try again.');
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        if ($ref !== '' && str_starts_with($ref, 'http')) {
            header('Location: ' . $ref);
            exit;
        }
        redirect('public/index.php');
    }
}

// ---------- Flash Messages ----------
function flash(string $type, string $message): void
{
    if (!isset($_SESSION['_flashes'])) {
        $_SESSION['_flashes'] = [];
    }
    $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return $flashes;
}

function render_flashes(): string
{
    $flashes = get_flashes();
    if (!$flashes) {
        return '';
    }
    $icons = [
        'success' => 'bi-check-circle-fill',
        'error'   => 'bi-exclamation-triangle-fill',
        'warning' => 'bi-exclamation-circle-fill',
        'info'    => 'bi-info-circle-fill',
    ];
    $html = '';
    foreach ($flashes as $f) {
        $type = in_array($f['type'], ['success', 'error', 'warning', 'info'], true) ? $f['type'] : 'info';
        $icon = $icons[$type];
        $html .= '<div class="cc-alert cc-alert-' . $type . '" role="alert">';
        $html .= '<i class="bi ' . $icon . '"></i>';
        $html .= '<span>' . e($f['message']) . '</span>';
        $html .= '</div>';
    }
    return $html;
}

// ---------- Code Generators ----------
function generate_anon_post_code(): string
{
    return 'CC-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function generate_booking_code(): string
{
    return 'APT-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function generate_unique_username(string $firstName, string $lastName): string
{
    $base = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', trim($firstName . '_' . $lastName)));
    $base = trim($base, '_') ?: 'member';
    $candidate = $base;
    $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
    $i = 1;
    while (true) {
        $stmt->execute([$candidate]);
        if ((int)$stmt->fetchColumn() === 0) {
            return $candidate;
        }
        $i++;
        $candidate = $base . '_' . $i;
    }
}

// ---------- Formatting ----------
function avatar_url(?array $user, int $size = 128): string
{
    if ($user && !empty($user['avatar_path'])) {
        $full = APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($user['avatar_path'], '/'));
        if (is_file($full)) {
            return url('public/avatar.php?u=' . (int)$user['id']);
        }
    }
    $name = $user ? trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) : 'Member';
    if ($name === '') {
        $name = 'CareConnect';
    }
    return 'https://ui-avatars.com/api/?name=' . urlencode($name) . '&background=4F46E5&color=fff&size=' . $size;
}

function anon_avatar_url(string $code, int $size = 96): string
{
    return 'https://ui-avatars.com/api/?name=' . urlencode('AN') . '&background=312E81&color=fff&size=' . $size;
}

function time_ago(?string $datetime): string
{
    if (!$datetime) {
        return 'Just now';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return 'Just now';
    }
    if ($diff < 3600) {
        $m = (int)floor($diff / 60);
        return $m . ' min' . ($m === 1 ? '' : 's') . ' ago';
    }
    if ($diff < 86400) {
        $h = (int)floor($diff / 3600);
        return $h . ' hour' . ($h === 1 ? '' : 's') . ' ago';
    }
    if ($diff < 604800) {
        $d = (int)floor($diff / 86400);
        return $d . ' day' . ($d === 1 ? '' : 's') . ' ago';
    }
    return date('d M Y', $ts);
}

function format_date(?string $date, string $format = 'd M Y'): string
{
    if (!$date) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts === false ? $date : date($format, $ts);
}

function category_css_class(string $category): string
{
    return match ($category) {
        'Anxiety'           => 'anxiety',
        'Depression'        => 'depression',
        'Stress'            => 'stress',
        'Sleep Issues'      => 'sleep',
        'Relationships'     => 'relationships',
        'Academic Pressure' => 'academic',
        default             => 'other',
    };
}

// ---------- Settings ----------
function get_setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $rows = db()->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
            foreach ($rows as $row) {
                $cache[$row['setting_key']] = (string)($row['setting_value'] ?? '');
            }
        } catch (Throwable) {
            // Settings table may not exist yet before setup
        }
    }
    return $cache[$key] ?? $default;
}

function set_setting(string $key, string $value): void
{
    if (DB_DRIVER === 'sqlite') {
        $stmt = db()->prepare(
            "INSERT INTO settings (setting_key, setting_value, updated_at)
             VALUES (?, ?, datetime('now'))
             ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value, updated_at = datetime('now')"
        );
        $stmt->execute([$key, $value]);
    } else {
        $stmt = db()->prepare(
            'INSERT INTO settings (setting_key, setting_value, updated_at)
             VALUES (?, ?, NOW())
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()'
        );
        $stmt->execute([$key, $value]);
    }
}

// ---------- Audit Log ----------
function log_audit(?int $actorId, string $action, ?string $entityType = null, ?int $entityId = null, ?string $details = null): void
{
    try {
        $stmt = db()->prepare(
            'INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, details, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$actorId, $action, $entityType, $entityId, $details, client_ip()]);
    } catch (Throwable) {
        // Do not break user flow if audit logging fails
    }
}

// ---------- SQL Date helpers (MySQL + SQLite portable) ----------
function sql_now(): string
{
    return date('Y-m-d H:i:s');
}

function sql_safe_redirect_path(string $urlPath, string $fallback): string
{
    if ($urlPath === '' || str_contains($urlPath, '://') || str_starts_with($urlPath, '//')) {
        return $fallback;
    }
    return $urlPath;
}

/**
 * Allow only http:// or https:// URLs (prevents javascript:/data: XSS links).
 */
function safe_external_url(?string $url): ?string
{
    $trimmed = trim((string)($url ?? ''));
    if ($trimmed === '') {
        return null;
    }
    if (!filter_var($trimmed, FILTER_VALIDATE_URL)) {
        return null;
    }
    $scheme = strtolower((string)parse_url($trimmed, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true) ? $trimmed : null;
}

/**
 * Structured application logger writing to storage/logs/app.log
 */
function app_log(string $level, string $message): void
{
    if (!is_dir(LOG_DIR)) {
        @mkdir(LOG_DIR, 0775, true);
    }
    $line = sprintf("[%s] [%s] [%s] %s\n", date('Y-m-d H:i:s'), strtoupper($level), client_ip(), $message);
    @file_put_contents(LOG_DIR . DIRECTORY_SEPARATOR . 'app.log', $line, FILE_APPEND | LOCK_EX);
}
