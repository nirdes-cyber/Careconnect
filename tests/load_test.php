<?php
declare(strict_types=1);

/**
 * CareConnect Load Balancer & Concurrency Stress Test (CLI-only)
 * Spins up 2 backend PHP HTTP servers (simulating round-robin load balancer)
 * and fires concurrent traffic across public pages + /public/health.php.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$root = dirname(__DIR__);
$ports = [18091, 18092];
$servers = [];
$logs = [];

foreach ($ports as $p) {
    $log = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "cc_lb_$p.log";
    $logs[] = $log;
    $servers[] = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:$p", '-t', $root],
        [1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']],
        $pipes
    );
}
usleep(700000);

echo "=== Load Balancer & Concurrency Stress Test ===\n";

function lb_get_single(string $url): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_PROXY          => '',
        CURLOPT_NOPROXY        => '*',
        CURLOPT_TIMEOUT        => 10,
    ]);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body];
}

$exitCode = 0;

try {
    // 1. Verify health check probes on BOTH backend pool members
    $healthyNodes = 0;
    foreach ($ports as $p) {
        $h = lb_get_single("http://127.0.0.1:$p/public/health.php");
        $json = json_decode($h['body'], true);
        $ok = ($h['code'] === 200 && ($json['status'] ?? '') === 'ok' && ($json['db'] ?? '') === 'ok');
        echo '  [' . ($ok ? 'PASS' : 'FAIL') . "] Backend node 127.0.0.1:$p /public/health.php -> HTTP {$h['code']} status=" . ($json['status'] ?? 'err') . "\n";
        if ($ok) $healthyNodes++;
        else $exitCode = 1;
    }

    // 2. Round-robin concurrency benchmark (120 requests, concurrency 12)
    $paths = [
        '/public/health.php',
        '/public/index.php',
        '/public/features.php',
        '/public/login.php',
    ];
    $totalRequests = 120;
    $concurrency = 12;
    $latencies = [];
    $okCount = 0;
    $errCount = 0;
    $nodeHits = [18091 => 0, 18092 => 0];

    $tStart = microtime(true);
    for ($offset = 0; $offset < $totalRequests; $offset += $concurrency) {
        $mh = curl_multi_init();
        $handles = [];
        $batch = min($concurrency, $totalRequests - $offset);
        for ($i = 0; $i < $batch; $i++) {
            $idx = $offset + $i;
            $port = $ports[$idx % count($ports)];
            $path = $paths[$idx % count($paths)];
            $nodeHits[$port]++;
            $ch = curl_init("http://127.0.0.1:$port$path");
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_PROXY          => '',
                CURLOPT_NOPROXY        => '*',
                CURLOPT_TIMEOUT        => 10,
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[] = ['ch' => $ch, 't0' => microtime(true)];
        }
        $running = null;
        do {
            curl_multi_exec($mh, $running);
            if ($running > 0) curl_multi_select($mh, 0.2);
        } while ($running > 0);

        foreach ($handles as $h) {
            $code = (int)curl_getinfo($h['ch'], CURLINFO_RESPONSE_CODE);
            $ms = (float)curl_getinfo($h['ch'], CURLINFO_TOTAL_TIME) * 1000.0;
            $latencies[] = $ms;
            if ($code >= 200 && $code < 400) $okCount++;
            else $errCount++;
            curl_multi_remove_handle($mh, $h['ch']);
            curl_close($h['ch']);
        }
        curl_multi_close($mh);
    }
    $elapsed = max(0.001, microtime(true) - $tStart);
    sort($latencies);
    $n = count($latencies);
    $avg = $n ? array_sum($latencies) / $n : 0.0;
    $p50 = $n ? $latencies[(int)floor($n * 0.50)] : 0.0;
    $p95 = $n ? $latencies[min($n - 1, (int)floor($n * 0.95))] : 0.0;
    $max = $n ? $latencies[$n - 1] : 0.0;
    $rps = $totalRequests / $elapsed;

    echo "\n  --- Round-Robin Load Balancer Results ---\n";
    echo "  Total requests : $totalRequests (concurrency: $concurrency)\n";
    echo "  Node split     : 18091={$nodeHits[18091]} | 18092={$nodeHits[18092]}\n";
    echo "  Healthy (2xx)  : $okCount | Errors: $errCount\n";
    echo sprintf("  Throughput     : %.1f req/s (total %.2fs)\n", $rps, $elapsed);
    echo sprintf("  Latency (ms)   : avg=%.1f | p50=%.1f | p95=%.1f | max=%.1f\n", $avg, $p50, $p95, $max);

    $passLoad = ($healthyNodes === 2 && $errCount === 0);
    echo '  [' . ($passLoad ? 'PASS' : 'FAIL') . "] Zero-error dual-node load balance check\n";
    if (!$passLoad) $exitCode = 1;
} finally {
    foreach ($servers as $srv) {
        if (is_resource($srv)) {
            proc_terminate($srv);
            proc_close($srv);
        }
    }
    foreach ($logs as $l) {
        @unlink($l);
    }
}

exit($exitCode);
