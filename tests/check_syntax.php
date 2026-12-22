<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

$root = dirname(__DIR__);
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
$files = [];
foreach ($it as $file) {
    if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
        $path = $file->getPathname();
        if (str_contains($path, DIRECTORY_SEPARATOR . 'HealLink' . DIRECTORY_SEPARATOR)) {
            continue;
        }
        $files[] = $path;
    }
}
sort($files);

$errors = 0;
foreach ($files as $f) {
    $cmd = escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($f) . ' 2>&1';
    $out = [];
    $code = 0;
    exec($cmd, $out, $code);
    if ($code !== 0) {
        echo "[FAIL] $f\n" . implode("\n", $out) . "\n";
        $errors++;
    }
}

echo "Checked " . count($files) . " PHP files — Errors: $errors\n";
exit($errors === 0 ? 0 : 1);
