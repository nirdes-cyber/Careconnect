<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$code = trim((string)($_GET['code'] ?? ''));
if ($code === '') {
    http_response_code(404);
    exit;
}

$stmt = db()->prepare('SELECT logo_path, status, is_public FROM organizations WHERE org_code = ? LIMIT 1');
$stmt->execute([$code]);
$org = $stmt->fetch();
$viewer = current_user();
$allowed = $org && !empty($org['logo_path']) && (
    ($org['status'] === 'active' && (int)$org['is_public'] === 1) ||
    is_super_admin($viewer) ||
    ($viewer && $viewer['role'] === 'org_admin')
);
if (!$allowed) {
    http_response_code(404);
    exit;
}

$full = upload_abs_path((string)$org['logo_path']);
if ($full === null || !str_starts_with(ltrim(str_replace('\\', '/', (string)$org['logo_path']), '/'), 'uploads/avatars/')) {
    http_response_code(404);
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string)$finfo->file($full);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(403);
    exit;
}

header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=3600');
readfile($full);
