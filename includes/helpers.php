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
    $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    if (defined('TRUSTED_PROXIES') && TRUSTED_PROXIES && in_array($remote, TRUSTED_PROXIES, true)) {
        $fwd = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($fwd !== '') {
            $first = trim(explode(',', $fwd)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                return $first;
            }
        }
    }
    return $remote;
}

function honeypot_field(): string
{
    return '<div style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;" aria-hidden="true">'
         . '<label>Leave blank<input type="text" name="website_url_hp" tabindex="-1" autocomplete="off" value=""></label>'
         . '</div>';
}

function honeypot_triggered(): bool
{
    return isset($_POST['website_url_hp']) && trim((string)$_POST['website_url_hp']) !== '';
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
        if ($ref !== '') {
            $parsed = parse_url($ref);
            $refScheme = strtolower((string)($parsed['scheme'] ?? ''));
            $refHost = strtolower((string)($parsed['host'] ?? ''));
            $currentHost = strtolower((string)(parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST) ?? ''));
            if (in_array($refScheme, ['http', 'https'], true) && $refHost !== '' && $refHost === $currentHost) {
                $target = ($parsed['path'] ?? '/') . (isset($parsed['query']) ? '?' . $parsed['query'] : '');
                header('Location: ' . $target);
                exit;
            }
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

function generate_org_code(): string
{
    return 'ORG-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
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
function local_initials_svg(string $initials, string $bgHex = '#4F46E5', int $size = 128): string
{
    $safeInit = htmlspecialchars(mb_strtoupper(mb_substr($initials, 0, 2)), ENT_QUOTES | ENT_XML1, 'UTF-8');
    $fontSize = (int)round($size * 0.38);
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $size . ' ' . $size . '">'
         . '<rect width="100%" height="100%" fill="' . $bgHex . '"/>'
         . '<text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" fill="#FFFFFF" font-family="system-ui,Segoe UI,Arial,sans-serif" font-weight="700" font-size="' . $fontSize . '">' . $safeInit . '</text>'
         . '</svg>';
    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

function upload_abs_path(?string $relPath): ?string
{
    if (!$relPath) {
        return null;
    }
    $clean = ltrim(str_replace('\\', '/', $relPath), '/');
    if (str_starts_with($clean, 'uploads/avatars/')) {
        $baseDir = UPLOAD_AVATARS_DIR;
        $sub = substr($clean, strlen('uploads/avatars/'));
    } elseif (str_starts_with($clean, 'uploads/documents/')) {
        $baseDir = UPLOAD_DOCS_DIR;
        $sub = substr($clean, strlen('uploads/documents/'));
    } else {
        return null;
    }
    if ($sub === '' || str_contains($sub, '..') || str_contains($sub, '/') || str_contains($sub, "\0")) {
        return null;
    }
    $baseReal = realpath($baseDir);
    $fullReal = realpath($baseDir . DIRECTORY_SEPARATOR . $sub);
    if (!$baseReal || !$fullReal || !str_starts_with($fullReal, $baseReal . DIRECTORY_SEPARATOR) || !is_file($fullReal)) {
        return null;
    }
    return $fullReal;
}

function avatar_url(?array $user, int $size = 128): string
{
    if ($user && !empty($user['avatar_path']) && !empty($user['id'])) {
        $full = upload_abs_path((string)$user['avatar_path']);
        if ($full !== null) {
            return url('public/avatar.php?u=' . (int)$user['id'] . '&v=' . (@filemtime($full) ?: 1));
        }
    }
    $first = trim((string)($user['first_name'] ?? ''));
    $last  = trim((string)($user['last_name'] ?? ''));
    $initials = ($first !== '' ? mb_substr($first, 0, 1) : '') . ($last !== '' ? mb_substr($last, 0, 1) : '');
    if ($initials === '') {
        $initials = 'CC';
    }
    return local_initials_svg($initials, '#4F46E5', $size);
}

function anon_avatar_url(string $code, int $size = 96): string
{
    return local_initials_svg('AN', '#312E81', $size);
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
            "INSERT OR REPLACE INTO settings (setting_key, setting_value, updated_at)
             VALUES (?, ?, datetime('now'))"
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
    $cleanMsg = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $message) ?? '';
    $cleanLvl = preg_replace('/[^A-Z0-9_]/', '', strtoupper($level)) ?: 'INFO';
    $line = sprintf("[%s] [%s] [%s] %s\n", date('Y-m-d H:i:s'), $cleanLvl, client_ip(), mb_substr($cleanMsg, 0, 1000));
    @file_put_contents(LOG_DIR . DIRECTORY_SEPARATOR . 'app.log', $line, FILE_APPEND | LOCK_EX);
}

/**
 * Validate strong password policy (min 8 chars, at least 1 letter & 1 number).
 * Returns error string if invalid, or null if valid.
 */
function validate_strong_password(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Password must include at least one letter and one number.';
    }
    return null;
}

/**
 * Safely delete an uploaded file inside uploads/documents/ or uploads/avatars/.
 */
function safe_unlink_upload(?string $relPath): void
{
    $full = upload_abs_path($relPath);
    if ($full !== null && is_file($full)) {
        @unlink($full);
    }
}

/**
 * Compute pagination metadata safely.
 */
function paginate_meta(int $totalItems, int $perPage = 10): array
{
    $perPage = max(1, $perPage);
    $totalPages = max(1, (int)ceil($totalItems / $perPage));
    $page = max(1, min($totalPages, (int)($_GET['page'] ?? 1)));
    $offset = ($page - 1) * $perPage;
    return [
        'total'       => $totalItems,
        'per_page'    => $perPage,
        'page'        => $page,
        'total_pages' => $totalPages,
        'offset'      => $offset,
    ];
}

/**
 * Render clean pagination links preserving existing GET filters.
 */
function render_pagination(array $meta, string $basePath): string
{
    if (($meta['total_pages'] ?? 1) <= 1) {
        return '';
    }
    $page = (int)$meta['page'];
    $totalPages = (int)$meta['total_pages'];
    $query = $_GET;

    $buildLink = static function (int $p) use ($basePath, $query): string {
        $query['page'] = $p;
        return url($basePath . '?' . http_build_query($query));
    };

    $html = '<nav class="cc-pagination" aria-label="Pagination">';
    $html .= '<span class="cc-page-info">Page ' . $page . ' of ' . $totalPages . ' (' . (int)$meta['total'] . ' items)</span>';
    $html .= '<div class="cc-page-links">';
    if ($page > 1) {
        $html .= '<a class="cc-page-btn" href="' . e($buildLink($page - 1)) . '">&laquo; Prev</a>';
    }
    $start = max(1, $page - 2);
    $end = min($totalPages, $page + 2);
    for ($i = $start; $i <= $end; $i++) {
        $active = $i === $page ? ' active' : '';
        $html .= '<a class="cc-page-btn' . $active . '" href="' . e($buildLink($i)) . '">' . $i . '</a>';
    }
    if ($page < $totalPages) {
        $html .= '<a class="cc-page-btn" href="' . e($buildLink($page + 1)) . '">Next &raquo;</a>';
    }
    $html .= '</div></nav>';
    return $html;
}

/**
 * Masks internal moderation/care flag statuses from user-facing pages so members
 * never feel judged or discouraged from sharing openly.
 * @return array{class: string, label: string}
 */
function cc_user_visible_post_status(string $status): array
{
    if (in_array($status, ['flagged', 'hidden'], true)) {
        return ['class' => 'pending', 'label' => 'Pending'];
    }
    return ['class' => $status, 'label' => ucfirst($status)];
}

/**
 * Recalculates and stores the doctor's average star rating from doctor_ratings.
 */
function cc_refresh_doctor_rating(int $doctorId): float
{
    $st = db()->prepare('SELECT AVG(rating) FROM doctor_ratings WHERE psychologist_id = ?');
    $st->execute([$doctorId]);
    $avg = round((float)($st->fetchColumn() ?: 0), 2);
    db()->prepare('UPDATE users SET rating = ? WHERE id = ?')->execute([$avg, $doctorId]);
    return $avg;
}

function cc_clinical_flag_labels(): array
{
    return [
        'Needs Follow-Up',
        'Repeated Distress',
        'Crisis Risk',
        'Priority Support',
        'Long-Term Monitoring',
    ];
}
