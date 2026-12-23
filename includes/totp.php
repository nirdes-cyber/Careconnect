<?php
declare(strict_types=1);

/**
 * CareConnect RFC 6238 Two-Factor Authentication (TOTP) & Recovery Codes
 * Zero external dependencies.
 * Secrets are encrypted at rest with AES-256-GCM using .env TOTP_ENC_KEY
 * (or key derived from APP_KEY). NEVER uses any hardcoded fallback key.
 */

if (!function_exists('cc_totp_key_bytes')) {
    function cc_totp_key_bytes(): ?string
    {
        $raw = trim((string)TOTP_ENC_KEY);
        if ($raw !== '') {
            return hash('sha256', $raw, true);
        }
        $appKey = trim((string)APP_KEY);
        if ($appKey !== '') {
            return hash('sha256', $appKey . '|careconnect-totp-v1', true);
        }
        return null;
    }
}

if (!function_exists('cc_base32_encode')) {
    function cc_base32_encode(string $binary): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        $len = strlen($binary);
        for ($i = 0; $i < $len; $i++) {
            $bits .= str_pad(decbin(ord($binary[$i])), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        $bitLen = strlen($bits);
        for ($i = 0; $i < $bitLen; $i += 5) {
            $chunk = str_pad(substr($bits, $i, 5), 5, '0', STR_PAD_RIGHT);
            $out .= $alphabet[bindec($chunk)];
        }
        return $out;
    }
}

if (!function_exists('cc_base32_decode')) {
    function cc_base32_decode(string $base32): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $clean = strtoupper((string)preg_replace('/[^A-Z2-7]/i', '', $base32));
        if ($clean === '') {
            return '';
        }
        $bits = '';
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $pos = strpos($alphabet, $clean[$i]);
            if ($pos === false) {
                return '';
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        $bitLen = strlen($bits);
        for ($i = 0; $i + 8 <= $bitLen; $i += 8) {
            $out .= chr((int)bindec(substr($bits, $i, 8)));
        }
        return $out;
    }
}

if (!function_exists('cc_totp_generate_secret')) {
    function cc_totp_generate_secret(int $bytes = 20): string
    {
        return cc_base32_encode(random_bytes(max(16, $bytes)));
    }
}

if (!function_exists('cc_totp_code')) {
    function cc_totp_code(string $base32Secret, ?int $timestamp = null, int $period = 30, int $digits = 6): string
    {
        $key = cc_base32_decode($base32Secret);
        if ($key === '') {
            return '';
        }
        $ts = $timestamp ?? time();
        $counter = intdiv($ts, $period);
        $binCounter = pack('N*', 0) . pack('N*', $counter);
        $hash = hash_hmac('sha1', $binCounter, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $truncated = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );
        return str_pad((string)($truncated % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('cc_totp_verify')) {
    function cc_totp_verify(string $base32Secret, string $userCode, int $window = 1, ?int $timestamp = null): bool
    {
        $clean = (string)preg_replace('/\s+|-/', '', $userCode);
        if (!preg_match('/^\d{6}$/', $clean)) {
            return false;
        }
        $ts = $timestamp ?? time();
        $matched = false;
        for ($w = -$window; $w <= $window; $w++) {
            $expected = cc_totp_code($base32Secret, $ts + ($w * 30));
            if ($expected !== '' && hash_equals($expected, $clean)) {
                $matched = true;
            }
        }
        return $matched;
    }
}

if (!function_exists('cc_totp_encrypt')) {
    function cc_totp_encrypt(string $secret): ?string
    {
        $key = cc_totp_key_bytes();
        if ($key === null || !function_exists('openssl_encrypt')) {
            return null;
        }
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($secret, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ct === false || $tag === '') {
            return null;
        }
        return 'v1:' . base64_encode($iv) . ':' . base64_encode($tag) . ':' . base64_encode($ct);
    }
}

if (!function_exists('cc_totp_decrypt')) {
    function cc_totp_decrypt(?string $encoded): ?string
    {
        if (!$encoded || !str_starts_with($encoded, 'v1:')) {
            return null;
        }
        $key = cc_totp_key_bytes();
        if ($key === null || !function_exists('openssl_decrypt')) {
            return null;
        }
        $parts = explode(':', $encoded, 4);
        if (count($parts) !== 4) {
            return null;
        }
        $iv = base64_decode($parts[1], true);
        $tag = base64_decode($parts[2], true);
        $ct = base64_decode($parts[3], true);
        if ($iv === false || $tag === false || $ct === false || strlen($iv) !== 12) {
            return null;
        }
        $plain = openssl_decrypt($ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? null : $plain;
    }
}

if (!function_exists('cc_totp_otpauth_uri')) {
    function cc_totp_otpauth_uri(string $email, string $base32Secret, string $issuer = 'CareConnect'): string
    {
        $label = rawurlencode($issuer . ':' . $email);
        return 'otpauth://totp/' . $label
             . '?secret=' . rawurlencode($base32Secret)
             . '&issuer=' . rawurlencode($issuer)
             . '&algorithm=SHA1&digits=6&period=30';
    }
}

if (!function_exists('cc_generate_recovery_codes')) {
    /** @return array{plain: string[], hashes: string[]} */
    function cc_generate_recovery_codes(int $count = 8): array
    {
        $plain = [];
        $hashes = [];
        for ($i = 0; $i < $count; $i++) {
            $raw = strtoupper(bin2hex(random_bytes(4))); // 8 hex chars
            $code = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
            $plain[] = $code;
            $hashes[] = hash('sha256', str_replace('-', '', $code));
        }
        return ['plain' => $plain, 'hashes' => $hashes];
    }
}

if (!function_exists('cc_consume_recovery_code')) {
    function cc_consume_recovery_code(int $userId, string $submittedCode): bool
    {
        $clean = strtoupper((string)preg_replace('/[^A-F0-9]/i', '', $submittedCode));
        if (strlen($clean) !== 8) {
            return false;
        }
        $needle = hash('sha256', $clean);
        $pdo = db();
        $stmt = $pdo->prepare('SELECT totp_recovery_hashes FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $hashes = json_decode((string)$stmt->fetchColumn(), true);
        if (!is_array($hashes)) {
            return false;
        }
        $foundIdx = null;
        foreach ($hashes as $idx => $h) {
            if (is_string($h) && hash_equals($h, $needle)) {
                $foundIdx = $idx;
            }
        }
        if ($foundIdx === null) {
            return false;
        }
        unset($hashes[$foundIdx]);
        $pdo->prepare('UPDATE users SET totp_recovery_hashes = ?, updated_at = ? WHERE id = ?')
            ->execute([json_encode(array_values($hashes)), sql_now(), $userId]);
        return true;
    }
}

if (!function_exists('cc_totp_format_secret')) {
    function cc_totp_format_secret(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }
}

if (!function_exists('handle_2fa_post')) {
    /**
     * Handles 2FA actions in Settings pages across all portals.
     * Returns true if the POST action belonged to 2FA (already flashed).
     */
    function handle_2fa_post(array $user, string $redirectPath): bool
    {
        $action = (string)($_POST['action'] ?? '');
        if (!in_array($action, ['2fa_start', '2fa_confirm', '2fa_cancel', '2fa_disable', '2fa_regen_codes'], true)) {
            return false;
        }
        $uid = (int)$user['id'];
        $pdo = db();

        if ($action === '2fa_start') {
            if (cc_totp_key_bytes() === null) {
                flash('error', '2FA encryption key (TOTP_ENC_KEY / APP_KEY) is not configured in server .env.');
            } else {
                $_SESSION['_2fa_setup_secret'] = cc_totp_generate_secret(20);
                flash('info', 'Setup key generated! Add it to Google Authenticator / Authy and enter the 6-digit code below to activate.');
            }
            redirect($redirectPath);
        }

        if ($action === '2fa_cancel') {
            unset($_SESSION['_2fa_setup_secret']);
            redirect($redirectPath);
        }

        if ($action === '2fa_confirm') {
            $secret = (string)($_SESSION['_2fa_setup_secret'] ?? '');
            $code = (string)($_POST['totp_code'] ?? '');
            if ($secret === '') {
                flash('error', 'Please start 2FA setup first.');
            } elseif (!cc_totp_verify($secret, $code, 1)) {
                flash('error', 'Invalid 6-digit authenticator code. Please try again.');
            } else {
                $enc = cc_totp_encrypt($secret);
                if ($enc === null) {
                    flash('error', 'Server encryption key missing. Check TOTP_ENC_KEY in .env.');
                } else {
                    $rec = cc_generate_recovery_codes(8);
                    $pdo->prepare('UPDATE users SET totp_secret_enc = ?, totp_enabled = 1, totp_recovery_hashes = ?, totp_enabled_at = ?, updated_at = ? WHERE id = ?')
                        ->execute([$enc, json_encode($rec['hashes']), sql_now(), sql_now(), $uid]);
                    unset($_SESSION['_2fa_setup_secret']);
                    $_SESSION['_2fa_new_recovery_codes'] = $rec['plain'];
                    log_audit($uid, 'enable_2fa', 'user', $uid, 'Enabled TOTP two-factor authentication');
                    flash('success', 'Two-Factor Authentication (2FA) is now ENABLED! Save your one-time recovery codes safely.');
                }
            }
            redirect($redirectPath);
        }

        if ($action === '2fa_disable') {
            $pw = (string)($_POST['confirm_password'] ?? '');
            if (!password_verify($pw, (string)$user['password_hash'])) {
                flash('error', 'Current password is incorrect. 2FA remains enabled.');
            } else {
                $pdo->prepare('UPDATE users SET totp_secret_enc = NULL, totp_enabled = 0, totp_recovery_hashes = NULL, totp_enabled_at = NULL, updated_at = ? WHERE id = ?')
                    ->execute([sql_now(), $uid]);
                unset($_SESSION['_2fa_setup_secret'], $_SESSION['_2fa_new_recovery_codes']);
                log_audit($uid, 'disable_2fa', 'user', $uid, 'Disabled TOTP two-factor authentication');
                flash('warning', 'Two-Factor Authentication has been disabled.');
            }
            redirect($redirectPath);
        }

        if ($action === '2fa_regen_codes') {
            $pw = (string)($_POST['confirm_password'] ?? '');
            if (!password_verify($pw, (string)$user['password_hash'])) {
                flash('error', 'Current password is incorrect.');
            } else {
                $rec = cc_generate_recovery_codes(8);
                $pdo->prepare('UPDATE users SET totp_recovery_hashes = ?, updated_at = ? WHERE id = ?')
                    ->execute([json_encode($rec['hashes']), sql_now(), $uid]);
                $_SESSION['_2fa_new_recovery_codes'] = $rec['plain'];
                log_audit($uid, 'regen_2fa_codes', 'user', $uid, 'Regenerated 2FA recovery codes');
                flash('success', 'New recovery codes generated. Old codes are no longer valid.');
            }
            redirect($redirectPath);
        }

        return true;
    }
}

if (!function_exists('render_2fa_card')) {
    function render_2fa_card(array $user, string $postUrl): string
    {
        $enabled = !empty($user['totp_enabled']);
        $setupSecret = (string)($_SESSION['_2fa_setup_secret'] ?? '');
        $newCodes = $_SESSION['_2fa_new_recovery_codes'] ?? null;
        unset($_SESSION['_2fa_new_recovery_codes']);

        $remaining = 0;
        if ($enabled && !empty($user['totp_recovery_hashes'])) {
            $arr = json_decode((string)$user['totp_recovery_hashes'], true);
            $remaining = is_array($arr) ? count($arr) : 0;
        }
        $keyReady = cc_totp_key_bytes() !== null;
        $csrf = csrf_field();

        ob_start();
        ?>
        <div class="cc-card" id="two-factor" style="margin-bottom:20px;">
            <div class="cc-card-header">
                <h3><i class="bi bi-shield-lock-fill"></i> Two-Factor Authentication (2FA / TOTP)</h3>
                <?php if ($enabled): ?>
                    <span class="cc-badge cc-badge-verified"><i class="bi bi-check-circle"></i> Enabled</span>
                <?php else: ?>
                    <span class="cc-badge cc-badge-pending">Optional &middot; Recommended</span>
                <?php endif; ?>
            </div>
            <p style="font-size:0.88rem;color:var(--cc-muted);margin:0 0 14px;line-height:1.55;">
                Protect your account with a 6-digit code from <strong>Google Authenticator</strong>, <strong>Authy</strong>, or <strong>Microsoft Authenticator</strong>.
                Secrets are encrypted at rest with <strong>AES-256-GCM</strong> using your private server key in <code>.env</code>.
            </p>

            <?php if (!$keyReady): ?>
                <div class="cc-alert cc-alert-warning" style="margin-bottom:12px;">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <span>Server encryption key (<code>TOTP_ENC_KEY</code>) is not configured in <code>.env</code>. Add a 64-hex key to enable 2FA.</span>
                </div>
            <?php endif; ?>

            <?php if (is_array($newCodes) && $newCodes): ?>
                <div class="cc-alert cc-alert-success" style="display:block;margin-bottom:14px;">
                    <strong><i class="bi bi-key-fill"></i> Save your 8 one-time recovery codes now (shown only once):</strong>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:8px;margin-top:10px;">
                        <?php foreach ($newCodes as $c): ?>
                            <code style="background:#fff;border:1px solid var(--cc-border);padding:6px 10px;border-radius:8px;text-align:center;font-weight:700;color:#0f172a;"><?= e($c) ?></code>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!$enabled && $setupSecret === ''): ?>
                <form method="POST" action="<?= e($postUrl) ?>">
                    <?= $csrf ?>
                    <input type="hidden" name="action" value="2fa_start">
                    <button type="submit" class="cc-btn cc-btn-primary" <?= !$keyReady ? 'disabled' : '' ?>>
                        <i class="bi bi-phone-fill"></i> Set Up Authenticator App
                    </button>
                </form>
            <?php elseif (!$enabled && $setupSecret !== ''):
                $formattedKey = cc_totp_format_secret($setupSecret);
                $uri = cc_totp_otpauth_uri((string)($user['email'] ?? 'user'), $setupSecret);
            ?>
                <div style="background:var(--cc-bg-soft,#f8fafc);border:1px solid var(--cc-border);border-radius:12px;padding:16px;margin-bottom:14px;">
                    <div style="font-size:0.82rem;font-weight:700;color:var(--cc-muted);text-transform:uppercase;letter-spacing:.04em;margin-bottom:6px;">
                        Step 1: Enter this private key into your Authenticator app (never leaked to external QR APIs)
                    </div>
                    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:10px;">
                        <code id="totpSetupKey" style="font-size:1.05rem;font-weight:800;letter-spacing:0.08em;padding:8px 14px;background:#fff;border:1px solid var(--cc-border);border-radius:10px;color:#0f172a;"><?= e($formattedKey) ?></code>
                        <button type="button" class="cc-btn cc-btn-light cc-btn-sm" onclick="navigator.clipboard&&navigator.clipboard.writeText('<?= e($setupSecret) ?>');this.textContent='Copied!';">
                            <i class="bi bi-clipboard"></i> Copy Key
                        </button>
                    </div>
                    <div style="font-size:0.78rem;color:var(--cc-muted);word-break:break-all;">
                        Account: <strong><?= e((string)($user['email'] ?? '')) ?></strong> &middot; Issuer: <strong>CareConnect</strong> &middot; Type: Time-based (SHA-1, 6 digits, 30s)
                        <details style="margin-top:6px;"><summary style="cursor:pointer;font-weight:600;">Show otpauth:// URI</summary><code style="font-size:0.74rem;display:block;margin-top:4px;"><?= e($uri) ?></code></details>
                    </div>
                </div>
                <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;">
                    <form method="POST" action="<?= e($postUrl) ?>" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;">
                        <?= $csrf ?>
                        <input type="hidden" name="action" value="2fa_confirm">
                        <div class="cc-form-group" style="margin:0;">
                            <label>Step 2: Enter 6-digit code</label>
                            <input type="text" name="totp_code" inputmode="numeric" pattern="[0-9\s]{6,7}" maxlength="7" placeholder="123456" autocomplete="one-time-code" required style="width:160px;font-weight:700;letter-spacing:0.15em;text-align:center;">
                        </div>
                        <button type="submit" class="cc-btn cc-btn-primary"><i class="bi bi-shield-check"></i> Verify &amp; Enable 2FA</button>
                    </form>
                    <form method="POST" action="<?= e($postUrl) ?>">
                        <?= $csrf ?>
                        <input type="hidden" name="action" value="2fa_cancel">
                        <button type="submit" class="cc-btn cc-btn-light">Cancel</button>
                    </form>
                </div>
            <?php else: ?>
                <div style="font-size:0.86rem;margin-bottom:14px;">
                    <strong>Status:</strong> Active since <?= e(format_date($user['totp_enabled_at'] ?? null)) ?> &middot;
                    <strong>Unused recovery codes:</strong> <?= $remaining ?> / 8
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;">
                    <form method="POST" action="<?= e($postUrl) ?>" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap;">
                        <?= $csrf ?>
                        <input type="hidden" name="action" value="2fa_regen_codes">
                        <div class="cc-form-group" style="margin:0;flex:1;min-width:150px;">
                            <label>Password to regenerate codes</label>
                            <input type="password" name="confirm_password" required autocomplete="current-password">
                        </div>
                        <button type="submit" class="cc-btn cc-btn-light cc-btn-sm"><i class="bi bi-arrow-repeat"></i> New Codes</button>
                    </form>
                    <form method="POST" action="<?= e($postUrl) ?>" data-confirm="Disable Two-Factor Authentication?" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap;">
                        <?= $csrf ?>
                        <input type="hidden" name="action" value="2fa_disable">
                        <div class="cc-form-group" style="margin:0;flex:1;min-width:150px;">
                            <label>Password to disable 2FA</label>
                            <input type="password" name="confirm_password" required autocomplete="current-password">
                        </div>
                        <button type="submit" class="cc-btn cc-btn-danger cc-btn-sm"><i class="bi bi-shield-slash"></i> Disable 2FA</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}
