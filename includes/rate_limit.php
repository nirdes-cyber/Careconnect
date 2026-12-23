<?php
declare(strict_types=1);

/**
 * CareConnect Atomic Sliding-Window Rate Limiter (Zero Dependency)
 * Uses flock(LOCK_EX) under storage/cache/rate_limits/ with SHA-256 keys.
 */

if (!function_exists('cc_rate_limit_file')) {
    function cc_rate_limit_file(string $bucket, string $identifier): string
    {
        $dir = CACHE_DIR . DIRECTORY_SEPARATOR . 'rate_limits';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir . DIRECTORY_SEPARATOR . hash('sha256', $bucket . '|' . $identifier) . '.json';
    }
}

if (!function_exists('cc_rate_limit_hit')) {
    /**
     * Records a hit and returns ['allowed' => bool, 'retry_after' => int, 'remaining' => int].
     */
    function cc_rate_limit_hit(string $bucket, string $identifier, int $maxHits, int $windowSeconds): array
    {
        $file = cc_rate_limit_file($bucket, $identifier);
        $now = time();
        $allowed = true;
        $retryAfter = 0;
        $remaining = $maxHits;

        $fp = @fopen($file, 'c+');
        if (!$fp) {
            return ['allowed' => true, 'retry_after' => 0, 'remaining' => $maxHits];
        }

        if (flock($fp, LOCK_EX)) {
            $raw = stream_get_contents($fp);
            $data = $raw ? (json_decode($raw, true) ?: []) : [];
            $hits = array_values(array_filter(
                (array)($data['hits'] ?? []),
                fn($ts) => (int)$ts > ($now - $windowSeconds)
            ));

            if (count($hits) >= $maxHits) {
                $allowed = false;
                $oldest = (int)($hits[0] ?? $now);
                $retryAfter = max(1, ($oldest + $windowSeconds) - $now);
                $remaining = 0;
            } else {
                $hits[] = $now;
                $remaining = max(0, $maxHits - count($hits));
            }

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string)json_encode(['hits' => $hits]));
            fflush($fp);
            flock($fp, LOCK_UN);
        }
        fclose($fp);

        return ['allowed' => $allowed, 'retry_after' => $retryAfter, 'remaining' => $remaining];
    }
}

if (!function_exists('cc_send_429')) {
    function cc_send_429(int $retryAfter): void
    {
        if (!headers_sent()) {
            http_response_code(429);
            header('Retry-After: ' . max(1, $retryAfter));
        }
    }
}
