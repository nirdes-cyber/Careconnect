<?php
declare(strict_types=1);

/**
 * CareConnect Supportive Wellness Watchlist Engine (Rule-Based Care Signal)
 * ------------------------------------------------------------------------
 * Helps Super Admin spot members posting repeated sad/distressed content
 * or showing sustained low mood streaks so supportive outreach & 1166 helpline
 * resources can be offered early.
 *
 * NOTE: This is a supportive safety heuristic, NOT a clinical diagnosis.
 * Accessible strictly to Super Admin (never exposed publicly or to other users).
 */

if (!function_exists('cc_distress_keywords')) {
    function cc_distress_keywords(): array
    {
        return [
            'critical' => [
                'suicide', 'kill myself', 'end my life', 'want to die', 'better off dead',
                'self harm', 'self-harm', 'hurt myself', 'cut myself', 'no reason to live',
                'marna man', 'marnu man', 'marnu paryo', 'jyan din', 'aafai lai',
                'आत्महत्या', 'मर्न मन', 'मर्नु पर्यो', 'बाँच्न मन छैन',
            ],
            'sad' => [
                'hopeless', 'worthless', 'helpless', 'depressed', 'lonely', 'alone',
                'crying', 'broken', 'empty', 'exhausted', 'tired of life', 'give up',
                'cannot sleep', 'panic', 'overwhelmed', 'nobody cares', 'hate myself',
                'dukha', 'dukh', 'udash', 'udas', 'eklo', 'runa man', 'garo vayo',
                'tensan', 'chinta', 'nirash',
                'उदास', 'निराश', 'एक्लो', 'दुःख', 'रुन मन', 'तनाव', 'चिन्ता',
            ],
        ];
    }
}

if (!function_exists('cc_analyze_text_distress')) {
    /**
     * @return array{critical: int, sad: int, matched_critical: array<int,string>, matched_sad: array<int,string>}
     */
    function cc_analyze_text_distress(string $text): array
    {
        $kw = cc_distress_keywords();
        $lower = mb_strtolower($text, 'UTF-8');
        $critHits = [];
        $sadHits = [];
        foreach ($kw['critical'] as $phrase) {
            if (mb_strpos($lower, $phrase, 0, 'UTF-8') !== false) {
                $critHits[] = $phrase;
            }
        }
        foreach ($kw['sad'] as $phrase) {
            if (mb_strpos($lower, $phrase, 0, 'UTF-8') !== false) {
                $sadHits[] = $phrase;
            }
        }
        return [
            'critical'         => count($critHits),
            'sad'              => count($sadHits),
            'matched_critical' => $critHits,
            'matched_sad'      => $sadHits,
        ];
    }
}

if (!function_exists('cc_get_wellness_watchlist')) {
    /**
     * Evaluates active members using recent posts & mood logs (last 14 days).
     * Returns sorted list of users needing supportive monitoring.
     */
    function cc_get_wellness_watchlist(int $daysWindow = 14): array
    {
        $pdo = db();
        $cutoff = date('Y-m-d H:i:s', time() - ($daysWindow * 86400));

        $users = $pdo->query(
            "SELECT id, first_name, last_name, email, wellness_score, avatar_path, status, created_at
             FROM users
             WHERE role = 'user' AND status = 'active'"
        )->fetchAll();

        if (!$users) {
            return [];
        }

        $pStmt = $pdo->prepare('SELECT user_id, title, content, category, created_at FROM posts WHERE created_at >= ? ORDER BY created_at DESC');
        $pStmt->execute([$cutoff]);
        $postsByUser = [];
        foreach ($pStmt->fetchAll() as $p) {
            $postsByUser[(int)$p['user_id']][] = $p;
        }

        $mStmt = $pdo->prepare('SELECT user_id, mood, score, created_at FROM mood_logs WHERE created_at >= ? ORDER BY id DESC');
        $mStmt->execute([$cutoff]);
        $moodsByUser = [];
        foreach ($mStmt->fetchAll() as $m) {
            $moodsByUser[(int)$m['user_id']][] = $m;
        }

        $watchlist = [];
        foreach ($users as $u) {
            $uid = (int)$u['id'];
            $uPosts = $postsByUser[$uid] ?? [];
            $uMoods = $moodsByUser[$uid] ?? [];

            $score = 0;
            $reasons = [];
            $critPostCount = 0;
            $sadPostCount = 0;
            $depCatCount = 0;

            foreach ($uPosts as $p) {
                $scan = cc_analyze_text_distress($p['title'] . ' ' . $p['content']);
                if ($scan['critical'] > 0) {
                    $critPostCount++;
                }
                if ($scan['sad'] > 0) {
                    $sadPostCount++;
                }
                if (in_array($p['category'], ['Depression', 'Anxiety'], true)) {
                    $depCatCount++;
                }
            }

            if ($critPostCount > 0) {
                $score += 65 + min(25, ($critPostCount - 1) * 15);
                $reasons[] = $critPostCount . ' crisis-keyword post' . ($critPostCount === 1 ? '' : 's');
            }
            if ($sadPostCount >= 2) {
                $score += min(40, $sadPostCount * 14);
                $reasons[] = $sadPostCount . ' distressed/sad posts in ' . $daysWindow . 'd';
            } elseif ($sadPostCount === 1 && $depCatCount >= 2) {
                $score += 22;
                $reasons[] = 'Repeated Depression/Anxiety posts (' . $depCatCount . ')';
            }
            if ($depCatCount >= 3) {
                $score += 22;
                $reasons[] = $depCatCount . ' heavy-topic posts back-to-back';
            }

            // Count consecutive low/anxious/stressed mood check-ins
            $lowMoodCount = 0;
            foreach (array_slice($uMoods, 0, 5) as $m) {
                if ((int)$m['score'] <= 55 || in_array($m['mood'], ['Low', 'Anxious', 'Stressed'], true)) {
                    $lowMoodCount++;
                }
            }
            if ($lowMoodCount >= 2) {
                $score += min(30, $lowMoodCount * 10);
                $reasons[] = $lowMoodCount . ' low/anxious mood check-ins';
            }
            if ((int)$u['wellness_score'] < 50) {
                $score += 20;
                $reasons[] = 'Low wellness score (' . (int)$u['wellness_score'] . '/100)';
            }

            $score = min(100, $score);
            if ($score < 28) {
                continue;
            }

            $level = $critPostCount > 0 || $score >= 70
                ? 'Critical'
                : ($score >= 48 ? 'High Priority' : 'Watch');

            $watchlist[] = [
                'user_id'        => $uid,
                'name'           => trim($u['first_name'] . ' ' . $u['last_name']),
                'email'          => (string)$u['email'],
                'avatar_path'    => $u['avatar_path'],
                'wellness_score' => (int)$u['wellness_score'],
                'care_score'     => $score,
                'level'          => $level,
                'reasons'        => array_values(array_unique($reasons)),
                'recent_posts'   => count($uPosts),
                'sad_posts'      => $sadPostCount,
                'critical_posts' => $critPostCount,
                'last_post_at'   => $uPosts ? (string)$uPosts[0]['created_at'] : null,
            ];
        }

        usort($watchlist, fn($a, $b) => $b['care_score'] <=> $a['care_score']);
        return $watchlist;
    }
}
