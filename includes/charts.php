<?php
declare(strict_types=1);

/**
 * CareConnect Zero-Dependency Responsive SVG Chart Helpers
 * Works 100% offline with zero third-party CDN leaks and strict XSS escaping.
 */

if (!function_exists('cc_mood_chart_data')) {
    /**
     * Fetches daily averaged mood logs over the last $days days for a user.
     * @return array{points: array<int, array{date: string, label: string, score: float|null, mood: string, count: int}>, counts: array<string,int>, avg: int, min: int, max: int, total_entries: int, streak_days: int}
     */
    function cc_mood_chart_data(int $userId, int $days = 7): array
    {
        $days = in_array($days, [7, 14, 30], true) ? $days : 7;
        $since = date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));
        $stmt = db()->prepare(
            'SELECT mood, score, created_at FROM mood_logs WHERE user_id = ? AND created_at >= ? ORDER BY created_at ASC, id ASC'
        );
        $stmt->execute([$userId, $since]);
        $rows = $stmt->fetchAll();

        $byDay = [];
        $counts = [];
        $scores = [];
        foreach ($rows as $r) {
            $d = substr((string)$r['created_at'], 0, 10);
            $sc = max(0, min(100, (int)$r['score']));
            $byDay[$d][] = ['score' => $sc, 'mood' => (string)$r['mood']];
            $m = (string)$r['mood'];
            $counts[$m] = ($counts[$m] ?? 0) + 1;
            $scores[] = $sc;
        }

        $points = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $label = $days <= 7 ? date('D', strtotime($d)) : date('d M', strtotime($d));
            if (isset($byDay[$d])) {
                $dayScores = array_column($byDay[$d], 'score');
                $avgDay = round(array_sum($dayScores) / count($dayScores), 1);
                $lastMood = $byDay[$d][count($byDay[$d]) - 1]['mood'];
                $points[] = ['date' => $d, 'label' => $label, 'score' => $avgDay, 'mood' => $lastMood, 'count' => count($dayScores)];
            } else {
                $points[] = ['date' => $d, 'label' => $label, 'score' => null, 'mood' => 'No log', 'count' => 0];
            }
        }

        // Consecutive check-in streak ending today or yesterday
        $streak = 0;
        for ($i = count($points) - 1; $i >= 0; $i--) {
            if ($points[$i]['count'] > 0) {
                $streak++;
            } elseif ($i === count($points) - 1) {
                continue; // allow today not logged yet
            } else {
                break;
            }
        }

        arsort($counts);
        return [
            'points'        => $points,
            'counts'        => $counts,
            'avg'           => $scores ? (int)round(array_sum($scores) / count($scores)) : 0,
            'min'           => $scores ? min($scores) : 0,
            'max'           => $scores ? max($scores) : 0,
            'total_entries' => count($scores),
            'streak_days'   => $streak,
        ];
    }
}

if (!function_exists('render_mood_trend_svg')) {
    function render_mood_trend_svg(array $data, string $stroke = '#4f46e5', int $width = 680, int $height = 210): string
    {
        $points = $data['points'] ?? [];
        if (!$points) {
            return '';
        }
        $padL = 40;
        $padR = 16;
        $padT = 20;
        $padB = 34;
        $plotW = $width - $padL - $padR;
        $plotH = $height - $padT - $padB;
        $n = count($points);

        $svgPoints = [];
        $validDots = [];
        foreach ($points as $i => $pt) {
            $x = $n > 1 ? $padL + ($i / ($n - 1)) * $plotW : $padL + ($plotW / 2);
            if ($pt['score'] !== null) {
                $y = $padT + (1 - ($pt['score'] / 100)) * $plotH;
                $svgPoints[] = [round($x, 1), round($y, 1)];
                $validDots[] = ['x' => round($x, 1), 'y' => round($y, 1), 'pt' => $pt];
            }
        }

        $gid = 'ccMoodGrad' . substr(hash('crc32b', $stroke . $n . $data['total_entries']), 0, 6);
        $gridLines = '';
        foreach ([0, 25, 50, 75, 100] as $val) {
            $gy = round($padT + (1 - ($val / 100)) * $plotH, 1);
            $gridLines .= '<line x1="' . $padL . '" y1="' . $gy . '" x2="' . ($width - $padR) . '" y2="' . $gy . '" stroke="#e2e8f0" stroke-dasharray="' . ($val === 0 ? '' : '4 4') . '" stroke-width="1"/>';
            $gridLines .= '<text x="' . ($padL - 8) . '" y="' . ($gy + 4) . '" text-anchor="end" font-size="10.5" fill="#64748b">' . $val . '</text>';
        }

        $xLabels = '';
        $step = $n > 10 ? 5 : 1;
        foreach ($points as $i => $pt) {
            if ($i % $step !== 0 && $i !== $n - 1) {
                continue;
            }
            $x = $n > 1 ? $padL + ($i / ($n - 1)) * $plotW : $padL + ($plotW / 2);
            $xLabels .= '<text x="' . round($x, 1) . '" y="' . ($height - 10) . '" text-anchor="middle" font-size="10.5" fill="#64748b">' . e($pt['label']) . '</text>';
        }

        $linePath = '';
        $areaPath = '';
        if (count($svgPoints) >= 2) {
            $d = [];
            foreach ($svgPoints as $idx => [$px, $py]) {
                $d[] = ($idx === 0 ? 'M' : 'L') . $px . ',' . $py;
            }
            $linePath = '<path d="' . implode(' ', $d) . '" fill="none" stroke="' . e($stroke) . '" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>';
            $firstX = $svgPoints[0][0];
            $lastX = $svgPoints[count($svgPoints) - 1][0];
            $baseY = $padT + $plotH;
            $areaPath = '<path d="' . implode(' ', $d) . ' L' . $lastX . ',' . $baseY . ' L' . $firstX . ',' . $baseY . ' Z" fill="url(#' . $gid . ')"/>';
        }

        $dots = '';
        foreach ($validDots as $d) {
            $pt = $d['pt'];
            $color = $pt['score'] >= 75 ? '#0f766e' : ($pt['score'] >= 55 ? '#d97706' : '#dc2626');
            $tip = e($pt['date'] . ': ' . $pt['mood'] . ' (' . $pt['score'] . '/100, ' . $pt['count'] . ' log' . ($pt['count'] === 1 ? '' : 's') . ')');
            $dots .= '<circle cx="' . $d['x'] . '" cy="' . $d['y'] . '" r="4.5" fill="' . $color . '" stroke="#ffffff" stroke-width="2"><title>' . $tip . '</title></circle>';
        }

        return '<svg viewBox="0 0 ' . $width . ' ' . $height . '" style="width:100%;height:auto;display:block;" role="img" aria-label="Mood score trend chart">'
             . '<defs><linearGradient id="' . $gid . '" x1="0" y1="0" x2="0" y2="1">'
             . '<stop offset="0%" stop-color="' . e($stroke) . '" stop-opacity="0.22"/>'
             . '<stop offset="100%" stop-color="' . e($stroke) . '" stop-opacity="0.01"/>'
             . '</linearGradient></defs>'
             . $gridLines . $areaPath . $linePath . $dots . $xLabels . '</svg>';
    }
}

if (!function_exists('render_bar_trend_svg')) {
    /**
     * Renders a crisp flat SVG bar chart.
     * @param array<int, array{label: string, value: int, tooltip?: string}> $series
     */
    function render_bar_trend_svg(array $series, string $color = '#0f766e', int $width = 640, int $height = 190): string
    {
        if (!$series) {
            return '';
        }
        $padL = 34;
        $padR = 12;
        $padT = 18;
        $padB = 30;
        $plotW = $width - $padL - $padR;
        $plotH = $height - $padT - $padB;
        $maxVal = max(1, max(array_column($series, 'value')));
        $n = count($series);
        $slotW = $plotW / $n;
        $barW = max(6, min(36, $slotW * 0.62));

        $grid = '';
        foreach ([0, 0.5, 1] as $frac) {
            $y = round($padT + (1 - $frac) * $plotH, 1);
            $val = (int)round($maxVal * $frac);
            $grid .= '<line x1="' . $padL . '" y1="' . $y . '" x2="' . ($width - $padR) . '" y2="' . $y . '" stroke="#e2e8f0" stroke-width="1"/>';
            $grid .= '<text x="' . ($padL - 6) . '" y="' . ($y + 4) . '" text-anchor="end" font-size="10.5" fill="#64748b">' . $val . '</text>';
        }

        $bars = '';
        $step = $n > 10 ? 4 : 1;
        foreach ($series as $i => $s) {
            $v = max(0, (int)$s['value']);
            $bh = ($v / $maxVal) * $plotH;
            $x = round($padL + ($i * $slotW) + (($slotW - $barW) / 2), 1);
            $y = round($padT + $plotH - $bh, 1);
            $tip = e((string)($s['tooltip'] ?? ($s['label'] . ': ' . $v)));
            $fill = $v > 0 ? e($color) : '#e2e8f0';
            $drawH = $v > 0 ? max(3, round($bh, 1)) : 2;
            $drawY = $v > 0 ? $y : ($padT + $plotH - 2);
            $bars .= '<rect x="' . $x . '" y="' . $drawY . '" width="' . round($barW, 1) . '" height="' . $drawH . '" rx="4" fill="' . $fill . '"><title>' . $tip . '</title></rect>';
            if ($i % $step === 0 || $i === $n - 1) {
                $tx = round($padL + ($i * $slotW) + ($slotW / 2), 1);
                $bars .= '<text x="' . $tx . '" y="' . ($height - 8) . '" text-anchor="middle" font-size="10" fill="#64748b">' . e($s['label']) . '</text>';
            }
        }

        return '<svg viewBox="0 0 ' . $width . ' ' . $height . '" style="width:100%;height:auto;display:block;" role="img" aria-label="Trend bar chart">'
             . $grid . $bars . '</svg>';
    }
}
