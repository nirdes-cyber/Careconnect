<?php
declare(strict_types=1);

/**
 * Safely handle file uploads with strict MIME, extension, and size checks.
 * Returns ['ok' => true, 'path' => 'uploads/...'] or ['ok' => false, 'error' => '...']
 */
function handle_upload(array $file, string $type = 'document'): array
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'File upload failed (code ' . (int)$file['error'] . ').'];
    }

    if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > MAX_UPLOAD_BYTES) {
        $maxMb = (int)round(MAX_UPLOAD_BYTES / (1024 * 1024));
        return ['ok' => false, 'error' => "File size must be between 1 byte and {$maxMb} MB."];
    }

    $tmpPath = $file['tmp_name'] ?? '';
    if ($tmpPath === '' || (!is_uploaded_file($tmpPath) && PHP_SAPI !== 'cli')) {
        return ['ok' => false, 'error' => 'Invalid uploaded file.'];
    }

    $allowed = $type === 'avatar'
        ? [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ]
        : [
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
            'image/webp'      => 'webp',
            'application/pdf' => 'pdf',
        ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpPath);
    if (!is_string($mime) || !isset($allowed[$mime])) {
        $label = $type === 'avatar' ? 'JPG, PNG, or WEBP image' : 'JPG, PNG, WEBP, or PDF';
        return ['ok' => false, 'error' => 'Invalid file type. Allowed: ' . $label . '.'];
    }

    $ext = $allowed[$mime];
    $dir = $type === 'avatar' ? UPLOAD_AVATARS_DIR : UPLOAD_DOCS_DIR;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $filename = $type . '_' . bin2hex(random_bytes(16)) . '.' . $ext;
    $dest = $dir . DIRECTORY_SEPARATOR . $filename;

    $moved = PHP_SAPI === 'cli' ? copy($tmpPath, $dest) : move_uploaded_file($tmpPath, $dest);
    if (!$moved) {
        return ['ok' => false, 'error' => 'Could not save uploaded file.'];
    }

    $subFolder = $type === 'avatar' ? 'avatars' : 'documents';
    return ['ok' => true, 'path' => 'uploads/' . $subFolder . '/' . $filename];
}
