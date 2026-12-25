<?php
declare(strict_types=1);

/**
 * CareConnect Zero-Dependency Email Dispatcher
 * - When MAIL_ENABLED=true and MAIL_HOST/MAIL_USER/MAIL_PASS are set in .env,
 *   delivers multipart/alternative (plain text + clean HTML) emails via
 *   authenticated SMTP (STARTTLS on 587 or SSL on 465).
 * - When MAIL_ENABLED=true without SMTP host, uses PHP mail().
 * - Otherwise logs cleanly to storage/logs/mail.log for dev/testing inspection.
 */

$GLOBALS['_cc_last_mail_state'] = ['mode' => 'log', 'error' => ''];

if (!function_exists('cc_last_mail_state')) {
    function cc_last_mail_state(): array
    {
        return $GLOBALS['_cc_last_mail_state'] ?? ['mode' => 'log', 'error' => ''];
    }
}

if (!function_exists('cc_mail_status_note')) {
    function cc_mail_status_note(): string
    {
        $st = cc_last_mail_state();
        return match ($st['mode'] ?? 'log') {
            'smtp'    => 'Confirmation email delivered to inbox.',
            'phpmail' => 'Confirmation email queued via server mail.',
            'error'   => 'SMTP delivery failed (' . ($st['error'] ?: 'check MAIL_* in .env') . '); saved copy to mail.log.',
            default   => 'Email logged to mail.log (set MAIL_ENABLED=true + SMTP in .env for live inbox delivery).',
        };
    }
}

if (!function_exists('cc_smtp_read')) {
    function cc_smtp_read($fp): string
    {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (strlen($line) >= 4 && $line[3] === ' ') {
                break;
            }
        }
        return $data;
    }
}

if (!function_exists('cc_smtp_cmd')) {
    function cc_smtp_cmd($fp, string $cmd, string $expectCode, ?string &$rawResp = null): bool
    {
        fwrite($fp, $cmd . "\r\n");
        $rawResp = cc_smtp_read($fp);
        return str_starts_with($rawResp, $expectCode);
    }
}

if (!function_exists('cc_smtp_send')) {
    function cc_smtp_send(string $to, string $subject, string $plainBody, string $fromEmail, string $htmlBody = ''): bool
    {
        $host = trim(cc_env('MAIL_HOST', ''));
        $port = (int)cc_env('MAIL_PORT', '587');
        $enc  = strtolower(trim(cc_env('MAIL_ENCRYPTION', $port === 465 ? 'ssl' : 'tls')));
        $user = trim(cc_env('MAIL_USER', ''));
        $pass = cc_env('MAIL_PASS', '');

        if ($host === '' || $port <= 0) {
            $GLOBALS['_cc_last_mail_state'] = ['mode' => 'error', 'error' => 'MAIL_HOST not configured'];
            return false;
        }

        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            $GLOBALS['_cc_last_mail_state'] = ['mode' => 'error', 'error' => "Connect {$host}:{$port} failed: {$errstr}"];
            app_log('warning', "SMTP connect failed ({$host}:{$port}): {$errstr}");
            return false;
        }
        stream_set_timeout($fp, 15);

        try {
            $greet = cc_smtp_read($fp);
            if (!str_starts_with($greet, '220')) {
                $GLOBALS['_cc_last_mail_state'] = ['mode' => 'error', 'error' => 'SMTP banner rejected: ' . trim($greet)];
                return false;
            }
            $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'careconnect.local')) ?: 'careconnect.local';
            $ehloResp = '';
            if (!cc_smtp_cmd($fp, "EHLO {$ehloHost}", '250', $ehloResp)) {
                $GLOBALS['_cc_last_mail_state'] = ['mode' => 'error', 'error' => 'EHLO rejected: ' . trim($ehloResp)];
                return false;
            }
            if ($enc === 'tls') {
                $tlsResp = '';
                if (!cc_smtp_cmd($fp, 'STARTTLS', '220', $tlsResp)) {
                    $GLOBALS['_cc_last_mail_state'] = ['mode' => 'error', 'error' => 'STARTTLS failed: ' . trim($tlsResp)];
                    return false;
                }
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    $GLOBALS['_cc_last_mail_state'] = ['mode' => 'error', 'error' => 'TLS handshake failed'];
                    return false;
                }
                if (!cc_smtp_cmd($fp, "EHLO {$ehloHost}", '250', $ehloResp)) {
                    $GLOBALS['_cc_last_mail_state'] = ['mode' => 'error', 'error' => 'Post-TLS EHLO failed'];
                    return false;
                }
            }
            if ($user !== '' && $pass !== '') {
                $authOk = false;
                $authResp = '';
                if (cc_smtp_cmd($fp, 'AUTH LOGIN', '334', $authResp)
                    && cc_smtp_cmd($fp, base64_encode($user), '334', $authResp)
                    && cc_smtp_cmd($fp, base64_encode($pass), '235', $authResp)) {
                    $authOk = true;
                } else {
                    $plainToken = base64_encode("\0" . $user . "\0" . $pass);
                    if (cc_smtp_cmd($fp, 'AUTH PLAIN ' . $plainToken, '235', $authResp)) {
                        $authOk = true;
                    }
                }
                if (!$authOk) {
                    $GLOBALS['_cc_last_mail_state'] = ['mode' => 'error', 'error' => 'SMTP auth failed: ' . trim($authResp)];
                    app_log('warning', 'SMTP auth failed: ' . trim($authResp));
                    return false;
                }
            }

            $envelopeFrom = filter_var($user, FILTER_VALIDATE_EMAIL) ? $user : $fromEmail;
            $r = '';
            if (!cc_smtp_cmd($fp, "MAIL FROM:<{$envelopeFrom}>", '250', $r)) {
                $GLOBALS['_cc_last_mail_state'] = ['mode' => 'error', 'error' => 'MAIL FROM rejected: ' . trim($r)];
                return false;
            }
            if (!cc_smtp_cmd($fp, "RCPT TO:<{$to}>", '250', $r)) {
                $GLOBALS['_cc_last_mail_state'] = ['mode' => 'error', 'error' => 'RCPT TO rejected: ' . trim($r)];
                return false;
            }
            if (!cc_smtp_cmd($fp, 'DATA', '354', $r)) {
                $GLOBALS['_cc_last_mail_state'] = ['mode' => 'error', 'error' => 'DATA rejected: ' . trim($r)];
                return false;
            }

            $normPlain = str_replace(["\r\n", "\r"], "\n", $plainBody);
            $normPlain = str_replace("\n", "\r\n", str_replace("\n.", "\n..", $normPlain));

            $headers = 'From: ' . APP_NAME . " <{$fromEmail}>\r\n"
                     . "Reply-To: <{$fromEmail}>\r\n"
                     . "To: <{$to}>\r\n"
                     . 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\n"
                     . "MIME-Version: 1.0\r\n";

            if ($htmlBody !== '') {
                $boundary = 'cc_alt_' . bin2hex(random_bytes(12));
                $normHtml = str_replace(["\r\n", "\r"], "\n", $htmlBody);
                $normHtml = str_replace("\n", "\r\n", str_replace("\n.", "\n..", $normHtml));
                $msg = $headers
                     . "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n\r\n"
                     . "--{$boundary}\r\n"
                     . "Content-Type: text/plain; charset=UTF-8\r\n"
                     . "Content-Transfer-Encoding: 8bit\r\n\r\n"
                     . $normPlain . "\r\n\r\n"
                     . "--{$boundary}\r\n"
                     . "Content-Type: text/html; charset=UTF-8\r\n"
                     . "Content-Transfer-Encoding: 8bit\r\n\r\n"
                     . $normHtml . "\r\n\r\n"
                     . "--{$boundary}--\r\n.";
            } else {
                $msg = $headers
                     . "Content-Type: text/plain; charset=UTF-8\r\n"
                     . "Content-Transfer-Encoding: 8bit\r\n\r\n"
                     . $normPlain . "\r\n.";
            }

            if (!cc_smtp_cmd($fp, $msg, '250', $r)) {
                $GLOBALS['_cc_last_mail_state'] = ['mode' => 'error', 'error' => 'SMTP message rejected: ' . trim($r)];
                return false;
            }
            @cc_smtp_cmd($fp, 'QUIT', '221');
            $GLOBALS['_cc_last_mail_state'] = ['mode' => 'smtp', 'error' => ''];
            return true;
        } finally {
            fclose($fp);
        }
    }
}

function cc_log_mail_entry(string $to, string $cleanSubject, string $plainBody): bool
{
    if (!is_dir(LOG_DIR)) {
        @mkdir(LOG_DIR, 0775, true);
    }
    $entry = sprintf(
        "[%s] TO=%s | SUBJECT=%s\n%s\n%s\n",
        date('Y-m-d H:i:s'),
        $to,
        $cleanSubject,
        $plainBody,
        str_repeat('-', 60)
    );
    return @file_put_contents(LOG_DIR . DIRECTORY_SEPARATOR . 'mail.log', $entry, FILE_APPEND | LOCK_EX) !== false;
}

function cc_build_email_html(string $heading, string $badgeText, string $badgeColor, string $name, string $introHtml, string $ctaUrl, string $ctaLabel): string
{
    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $safeHead = htmlspecialchars($heading, ENT_QUOTES, 'UTF-8');
    $safeBadge = htmlspecialchars($badgeText, ENT_QUOTES, 'UTF-8');
    $safeUrl = htmlspecialchars($ctaUrl, ENT_QUOTES, 'UTF-8');
    $safeCta = htmlspecialchars($ctaLabel, ENT_QUOTES, 'UTF-8');
    return '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f4f6fb;font-family:Segoe UI,Arial,sans-serif;color:#1e293b;">'
         . '<div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:16px;border:1px solid #e2e8f0;overflow:hidden;">'
         . '<div style="background:linear-gradient(135deg,#4f46e5,#312e81);padding:24px 28px;color:#ffffff;">'
         . '<div style="font-size:12px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;opacity:0.85;">CareConnect</div>'
         . '<h1 style="margin:6px 0 0;font-size:20px;line-height:1.3;">' . $safeHead . '</h1>'
         . '</div>'
         . '<div style="padding:26px 28px;">'
         . '<span style="display:inline-block;padding:5px 12px;border-radius:999px;font-size:12px;font-weight:700;background:' . $badgeColor . ';margin-bottom:14px;">' . $safeBadge . '</span>'
         . '<p style="margin:0 0 12px;font-size:15px;">Hello <strong>' . $safeName . '</strong>,</p>'
         . '<div style="font-size:14px;line-height:1.7;color:#475569;">' . $introHtml . '</div>'
         . '<p style="margin:22px 0 6px;"><a href="' . $safeUrl . '" style="display:inline-block;padding:12px 22px;border-radius:10px;background:#4f46e5;color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;">' . $safeCta . '</a></p>'
         . '<p style="margin:18px 0 0;font-size:12px;color:#94a3b8;">Need urgent support? Nepal 24/7 Helpline: 1166</p>'
         . '</div></div></body></html>';
}

function send_app_email(string $to, string $subject, string $plainBody, string $htmlBody = ''): bool
{
    $to = trim($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    // Prevent email header injection
    $cleanSubject = preg_replace('/[\r\n]+/', ' ', trim($subject)) ?? '';
    $fallbackFrom = filter_var(cc_env('MAIL_USER', ''), FILTER_VALIDATE_EMAIL)
        ? cc_env('MAIL_USER', '')
        : 'noreply@careconnect.local';
    $fromEmail = filter_var(cc_env('MAIL_FROM', $fallbackFrom), FILTER_VALIDATE_EMAIL)
        ? cc_env('MAIL_FROM', $fallbackFrom)
        : $fallbackFrom;

    $mailEnabled = filter_var(cc_env('MAIL_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN);

    if ($mailEnabled) {
        $smtpHost = trim(cc_env('MAIL_HOST', ''));
        if ($smtpHost !== '') {
            if (cc_smtp_send($to, $cleanSubject, $plainBody, $fromEmail, $htmlBody)) {
                return true;
            }
            // Also keep a fallback audit copy in mail.log if SMTP failed
            cc_log_mail_entry($to, $cleanSubject, $plainBody);
            return false;
        }
        $headers = [
            'From: ' . APP_NAME . ' <' . $fromEmail . '>',
            'Reply-To: ' . $fromEmail,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
        ];
        if (@mail($to, $cleanSubject, $plainBody, implode("\r\n", $headers))) {
            $GLOBALS['_cc_last_mail_state'] = ['mode' => 'phpmail', 'error' => ''];
            return true;
        }
        $GLOBALS['_cc_last_mail_state'] = ['mode' => 'error', 'error' => 'PHP mail() failed (set MAIL_HOST in .env)'];
        cc_log_mail_entry($to, $cleanSubject, $plainBody);
        return false;
    }

    $GLOBALS['_cc_last_mail_state'] = ['mode' => 'log', 'error' => ''];
    return cc_log_mail_entry($to, $cleanSubject, $plainBody);
}

function cc_email_login_url(): string
{
    $rel = url('public/login.php');
    if (PHP_SAPI !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            ? 'https' : 'http';
        return $scheme . '://' . $_SERVER['HTTP_HOST'] . $rel;
    }
    $appUrl = rtrim(cc_env('APP_URL', ''), '/');
    return $appUrl !== '' ? $appUrl . $rel : $rel;
}

function cc_send_registration_email(string $to, string $name, string $roleLabel): bool
{
    $loginUrl = cc_email_login_url();
    $body = "Hello {$name},\n\n"
          . "Welcome to CareConnect! Your {$roleLabel} account has been registered successfully.\n\n"
          . "Account Status: Waiting for Super Admin Approval\n"
          . "You can sign in anytime at:\n{$loginUrl}\n\n"
          . "While your account is under review, you will see your live verification waiting screen. "
          . "As soon as the administrator approves your account, you will receive another email confirmation and unlock full dashboard access.\n\n"
          . "Need urgent support? Nepal 24/7 Helpline: " . get_setting('helpline_number', '1166') . "\n\n"
          . "— CareConnect Security & Care Team\n";
    $html = cc_build_email_html(
        'Account Created — Waiting for Approval',
        'Pending Super Admin Verification',
        '#fef3c7;color:#92400e',
        $name,
        '<p>Welcome to CareConnect! Your <strong>' . htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') . '</strong> account has been created.</p>'
        . '<p>Right now your account is waiting for Super Admin verification. As soon as your account is approved, you will receive an approval email and full dashboard access will unlock automatically.</p>',
        $loginUrl,
        'Check Verification Status'
    );
    return send_app_email($to, 'CareConnect Account Created — Waiting for Verification', $body, $html);
}

function cc_send_approval_email(string $to, string $name, string $roleLabel, string $extraNote = ''): bool
{
    $loginUrl = cc_email_login_url();
    $body = "Hello {$name},\n\n"
          . "Great news! Your CareConnect {$roleLabel} account has been APPROVED and verified by the Super Administrator.\n\n"
          . ($extraNote !== '' ? "Reviewer Note: {$extraNote}\n\n" : '')
          . "You can now sign in with your account to access your full dashboard:\n{$loginUrl}\n\n"
          . "Thank you for helping keep CareConnect safe, trusted, and supportive.\n"
          . "— CareConnect Security & Care Team\n";
    $noteHtml = $extraNote !== '' ? '<p><strong>Reviewer Note:</strong> ' . htmlspecialchars($extraNote, ENT_QUOTES, 'UTF-8') . '</p>' : '';
    $html = cc_build_email_html(
        'Your Account Is Verified & Approved!',
        'Approved · Active Access',
        '#dcfce7;color:#166534',
        $name,
        '<p>Great news! Your CareConnect <strong>' . htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') . '</strong> account has been reviewed and <strong>approved</strong> by the Super Administrator.</p>'
        . $noteHtml
        . '<p>You can now sign in anytime and access your full dashboard.</p>',
        $loginUrl,
        'Open CareConnect Dashboard'
    );
    return send_app_email($to, "Your CareConnect {$roleLabel} Account Is Verified!", $body, $html);
}

function cc_send_rejection_email(string $to, string $name, string $roleLabel, string $reason): bool
{
    $loginUrl = cc_email_login_url();
    $body = "Hello {$name},\n\n"
          . "Your CareConnect {$roleLabel} verification review needs attention:\n{$reason}\n\n"
          . "Please sign in and upload a clear, valid document so the administrator can re-review your account:\n{$loginUrl}\n\n"
          . "— CareConnect Security & Care Team\n";
    $html = cc_build_email_html(
        'Verification Needs Attention',
        'Action Required',
        '#fee2e2;color:#991b1b',
        $name,
        '<p>Your CareConnect <strong>' . htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') . '</strong> verification could not be approved yet:</p>'
        . '<p><strong>Reason:</strong> ' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<p>Please sign in and upload an updated document for review.</p>',
        $loginUrl,
        'Update Verification Document'
    );
    return send_app_email($to, "CareConnect {$roleLabel} Verification Update", $body, $html);
}
