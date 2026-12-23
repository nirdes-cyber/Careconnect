<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$viewer = current_user();
if (!$viewer) {
    http_response_code(403);
    exit;
}

$uid = (int)($_GET['u'] ?? 0);
if ($uid <= 0) {
    http_response_code(404);
    exit;
}

$stmt = db()->prepare('SELECT id, role, organization_id, avatar_path FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$uid]);
$row = $stmt->fetch();
if (!$row || empty($row['avatar_path'])) {
    http_response_code(404);
    exit;
}

// Allow owner, super_admin/admin, org_admin viewing own org doctors, or anyone viewing a verified psychologist
$sameOrgDoc = ($viewer['role'] === 'org_admin' && $row['role'] === 'psychologist' && !empty($viewer['organization_id']) && (int)$viewer['organization_id'] === (int)($row['organization_id'] ?? 0));
$allowedViewer = ((int)$viewer['id'] === (int)$row['id']) || is_super_admin($viewer) || $sameOrgDoc || ($row['role'] === 'psychologist');
if (!$allowedViewer) {
    http_response_code(403);
    exit;
}

$rel = ltrim($row['avatar_path'], '/');
if (!str_starts_with($rel, 'uploads/avatars/')) {
    http_response_code(403);
    exit;
}

$full = realpath(APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel));
$base = realpath(UPLOAD_AVATARS_DIR);
if (!$full || !$base || !str_starts_with($full, $base . DIRECTORY_SEPARATOR) || !is_file($full)) {
    http_response_code(404);
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($full) ?: 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($full));
header('Cache-Control: private, max-age=3600');
readfile($full);
