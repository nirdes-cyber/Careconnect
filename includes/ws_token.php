<?php
declare(strict_types=1);

/**
 * CareConnect WebSocket Token Helpers (HMAC-SHA256)
 * Uses WS_SHARED_SECRET from .env exclusively server-side.
 * Never exposes secrets or client PII inside issued tokens.
 */

if (!function_exists('cc_base64url_encode')) {
    function cc_base64url_encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}

if (!function_exists('cc_base64url_decode')) {
    function cc_base64url_decode(string $data): string|false
    {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        return base64_decode(strtr($data, '-_', '+/'), true);
    }
}

if (!function_exists('ws_issue_chat_token')) {
    function ws_issue_chat_token(int $userId, string $role, int $appointmentId, string $bookingCode, bool $isAnonymous): ?string
    {
        if (!defined('WS_SHARED_SECRET') || strlen(WS_SHARED_SECRET) < 16) {
            return null;
        }
        if (!in_array($role, ['user', 'psychologist'], true) || $userId <= 0 || $appointmentId <= 0) {
            return null;
        }
        $now = time();
        $payload = [
            'v'       => 1,
            'uid'     => $userId,
            'role'    => $role,
            'appt_id' => $appointmentId,
            'code'    => substr($bookingCode, 0, 32),
            'anon'    => $isAnonymous ? 1 : 0,
            'iat'     => $now,
            'exp'     => $now + (defined('WS_TOKEN_TTL') ? WS_TOKEN_TTL : 900),
            'jti'     => bin2hex(random_bytes(8)),
        ];
        $encoded = cc_base64url_encode((string)json_encode($payload, JSON_UNESCAPED_SLASHES));
        $sig = cc_base64url_encode(hash_hmac('sha256', $encoded, WS_SHARED_SECRET, true));
        return $encoded . '.' . $sig;
    }
}

if (!function_exists('ws_verify_chat_token')) {
    function ws_verify_chat_token(string $token): ?array
    {
        if (!defined('WS_SHARED_SECRET') || strlen(WS_SHARED_SECRET) < 16) {
            return null;
        }
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }
        [$encoded, $sentSig] = $parts;
        if ($encoded === '' || $sentSig === '') {
            return null;
        }
        $expectedSig = cc_base64url_encode(hash_hmac('sha256', $encoded, WS_SHARED_SECRET, true));
        if (!hash_equals($expectedSig, $sentSig)) {
            return null;
        }
        $raw = cc_base64url_decode($encoded);
        if ($raw === false) {
            return null;
        }
        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            return null;
        }
        $now = time();
        if (($payload['v'] ?? 0) !== 1) {
            return null;
        }
        if (empty($payload['exp']) || (int)$payload['exp'] < $now) {
            return null;
        }
        if (!in_array((string)($payload['role'] ?? ''), ['user', 'psychologist'], true)) {
            return null;
        }
        if ((int)($payload['uid'] ?? 0) <= 0 || (int)($payload['appt_id'] ?? 0) <= 0) {
            return null;
        }
        return [
            'uid'     => (int)$payload['uid'],
            'role'    => (string)$payload['role'],
            'appt_id' => (int)$payload['appt_id'],
            'code'    => (string)($payload['code'] ?? ''),
            'anon'    => (int)($payload['anon'] ?? 1) === 1,
            'exp'     => (int)$payload['exp'],
        ];
    }
}
