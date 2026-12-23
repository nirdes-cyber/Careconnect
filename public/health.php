<?php
declare(strict_types=1);

/**
 * Load Balancer & Uptime Health Check Endpoint
 * Safe for Nginx / HAProxy / AWS ALB / Cloudflare probes.
 * Never exposes secrets, stack traces, file paths, or DB error details.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

$dbOk = false;
$dbLatencyMs = 0.0;
$t0 = microtime(true);
try {
    $res = db()->query('SELECT 1')->fetchColumn();
    $dbOk = ((int)$res === 1);
    $dbLatencyMs = round((microtime(true) - $t0) * 1000, 2);
} catch (Throwable) {
    $dbOk = false;
}

http_response_code($dbOk ? 200 : 503);

$payload = [
    'status'  => $dbOk ? 'ok' : 'degraded',
    'service' => 'careconnect',
    'db'      => $dbOk ? 'ok' : 'error',
    'ts'      => gmdate('c'),
];

// Optional extended diagnostics only when valid bearer token matches .env HEALTH_CHECK_TOKEN
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$sentToken = '';
if (preg_match('/^Bearer\s+(\S+)$/i', $authHeader, $m)) {
    $sentToken = $m[1];
}
if (HEALTH_CHECK_TOKEN !== '' && $sentToken !== '' && hash_equals(HEALTH_CHECK_TOKEN, $sentToken)) {
    $payload['db_latency_ms'] = $dbLatencyMs;
    $payload['ws_enabled'] = WS_ENABLED;
    $payload['php_version'] = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
    $payload['env'] = APP_ENV;
}

echo json_encode($payload, JSON_UNESCAPED_SLASHES);
