<?php
/**
 * Admin-only protected document viewer.
 * Prevents direct URL access to uploaded user ID cards and psychologist licenses.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
$admin = require_role('admin');

$targetId = (int)($_GET['user_id'] ?? 0);
if ($targetId <= 0) {
    http_response_code(400);
    exit('Invalid request.');
}

$stmt = db()->prepare('SELECT id_document_path FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$targetId]);
$row = $stmt->fetch();
if (!$row || empty($row['id_document_path'])) {
    http_response_code(404);
    exit('Document not found.');
}

$rel = ltrim($row['id_document_path'], '/');
if (!str_starts_with($rel, 'uploads/documents/')) {
    http_response_code(403);
    exit('Forbidden.');
}

$full = realpath(APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel));
$base = realpath(UPLOAD_DOCS_DIR);
if (!$full || !$base || !str_starts_with($full, $base . DIRECTORY_SEPARATOR) || !is_file($full)) {
    http_response_code(404);
    exit('Document file missing.');
}

$allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($full) ?: 'application/octet-stream';
if (!in_array($mime, $allowedMimes, true)) {
    http_response_code(415);
    exit('Unsupported document format.');
}

log_audit((int)$admin['id'], 'view_document', 'user', $targetId, 'Viewed protected verification document');

header('Content-Type: ' . $mime);
header('Content-Disposition: ' . ($mime === 'application/pdf' ? 'attachment' : 'inline') . '; filename="' . basename($full) . '"');
header('Content-Length: ' . filesize($full));
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
readfile($full);
