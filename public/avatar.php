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

$stmt = db()->prepare('SELECT id, role, avatar_path FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$uid]);
$row = $stmt->fetch();
if (!$row || empty($row['avatar_path'])) {
    http_response_code(404);
    exit;
}

// Allow only owner, admin, or viewing a verified psychologist's avatar
$allowedViewer = ((int)$viewer['id'] === (int)$row['id']) || ($viewer['role'] === 'admin') || ($row['role'] === 'psychologist');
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
