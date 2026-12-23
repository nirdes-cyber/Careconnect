<?php
declare(strict_types=1);

/**
 * CareConnect Anti-Leak Message Privacy Guard
 * Blocks & auto-removes messages containing:
 *   - Web links / URLs / domains / social handles / shorteners
 *   - Email addresses (including obfuscated "name [at] domain")
 *   - Phone / contact numbers (7+ digits, Nepali +977 / 98 / 97, Devanagari ०-९)
 * Shared by both HTTP chat POSTs and the real-time WebSocket daemon.
 */

if (!function_exists('cc_normalize_digits')) {
    function cc_normalize_digits(string $text): string
    {
        // Convert Devanagari numerals (०-९) to ASCII (0-9) so bypasses are caught
        $dev = ['०','१','२','३','४','५','६','७','८','९'];
        $asc = ['0','1','2','3','4','5','6','7','8','9'];
        return str_replace($dev, $asc, $text);
    }
}

if (!function_exists('cc_check_message_privacy')) {
    /**
     * @return array{allowed: bool, types: array<int,string>, reason: string}
     */
    function cc_check_message_privacy(string $message): array
    {
        $violations = [];
        $normalized = cc_normalize_digits($message);
        $lower = strtolower($normalized);

        // 1. Detect URLs / domains / social links / obfuscated links
        $linkPatterns = [
            '#\b(?:https?|ftp)://\S+#i',
            '#\bwww\.[a-z0-9\-]+\.[a-z]{2,}#i',
            '#\b(?:bit\.ly|tinyurl\.com|t\.me|wa\.me|zoom\.us|meet\.google\.com|discord\.gg|instagram\.com|facebook\.com|fb\.com|viber\.com|whatsapp\.com|youtu\.be|youtube\.com|tiktok\.com|telegram\.me)\b#i',
            '#\b[a-z0-9\-]+\.(?:com|net|org|io|np|gov|edu|me|co|app|dev|xyz|info|link|live|chat|online|site|club|vip|in|uk|us)(?:/|\b)#i',
            '#\b[a-z0-9\-]+\s*(?:\[|\(|\s)dot(?:\]|\)|\s)\s*(?:com|net|org|np|io|me)\b#i',
        ];
        foreach ($linkPatterns as $pat) {
            if (preg_match($pat, $lower)) {
                $violations[] = 'link';
                break;
            }
        }

        // 2. Detect email addresses or obfuscated emails
        if (preg_match('#[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}#i', $lower)
            || preg_match('#\b[a-z0-9._%+\-]+\s*(?:\[at\]|\(at\))\s*[a-z0-9.\-]+#i', $lower)
        ) {
            $violations[] = 'email';
        }

        // 3. Detect phone / contact numbers (including spaced/dashed/bracketed 7+ digits & Nepal mobile)
        $compactDigits = preg_replace('/[^0-9]/', '', $normalized) ?? '';
        $hasContactSequence = (bool)preg_match('#(?<!\d)(?:\+?\d[\s\-().]*){7,15}(?!\d)#', $normalized);
        $hasNepalMobile = (bool)preg_match('#\b(?:97|98|96)\d{8}\b#', $compactDigits);
        $hasIntlPlus = (bool)preg_match('#\+\s*\d[\s\-().]*\d{5,}#', $normalized);

        if ($hasContactSequence || $hasNepalMobile || $hasIntlPlus) {
            $violations[] = 'phone';
        }

        $violations = array_values(array_unique($violations));
        if (!$violations) {
            return ['allowed' => true, 'types' => [], 'reason' => ''];
        }

        $labels = [];
        if (in_array('link', $violations, true))  $labels[] = 'links/URLs';
        if (in_array('email', $violations, true)) $labels[] = 'email addresses';
        if (in_array('phone', $violations, true)) $labels[] = 'phone/contact numbers';

        return [
            'allowed' => false,
            'types'   => $violations,
            'reason'  => 'For privacy and safety, ' . implode(', ', $labels) . ' are not allowed in CareConnect messages. This message was automatically deleted.',
        ];
    }
}

if (!function_exists('cc_log_message_violation')) {
    function cc_log_message_violation(int $appointmentId, string $senderRole, int $senderId, array $types): void
    {
        try {
            $cleanTypes = implode(',', array_slice($types, 0, 5));
            db()->prepare(
                'INSERT INTO message_violations (appointment_id, sender_role, sender_id, violation_types) VALUES (?, ?, ?, ?)'
            )->execute([$appointmentId > 0 ? $appointmentId : null, $senderRole, $senderId, $cleanTypes]);
            app_log('warning', "Blocked message violation ($cleanTypes) role=$senderRole appt=$appointmentId");
        } catch (Throwable) {
            // Never break chat flow if audit table unavailable
        }
    }
}

if (!function_exists('unread_chat_message_count')) {
    function unread_chat_message_count(int $userId, string $role): int
    {
        if ($userId <= 0 || !in_array($role, ['user', 'psychologist'], true)) {
            return 0;
        }
        try {
            $col = $role === 'user' ? 'user_id' : 'psychologist_id';
            $peerRole = $role === 'user' ? 'psychologist' : 'user';
            $stmt = db()->prepare(
                "SELECT COUNT(*) FROM session_messages sm
                 JOIN appointments a ON a.id = sm.appointment_id
                 WHERE a.$col = ? AND sm.sender_role = ? AND sm.is_read = 0
                   AND a.status IN ('confirmed', 'completed')"
            );
            $stmt->execute([$userId, $peerRole]);
            return (int)$stmt->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }
}

if (!function_exists('generate_report_code')) {
    function generate_report_code(): string
    {
        return 'RPT-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }
}
