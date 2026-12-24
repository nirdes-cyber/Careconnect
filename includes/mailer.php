<?php
declare(strict_types=1);

/**
 * CareConnect Zero-Dependency Email Dispatcher
 * - When MAIL_ENABLED=true and MAIL_HOST/MAIL_USER/MAIL_PASS are set in .env,
 *   delivers via authenticated SMTP (STARTTLS on 587 or SSL on 465).
 * - When MAIL_ENABLED=true without SMTP host, uses PHP mail().
 * - Otherwise logs cleanly to storage/logs/mail.log for dev/testing inspection.
 */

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
    function cc_smtp_cmd($fp, string $cmd, string $expectCode): bool
    {
        fwrite($fp, $cmd . "\r\n");
        $resp = cc_smtp_read($fp);
        return str_starts_with($resp, $expectCode);
    }
}

if (!function_exists('cc_smtp_send')) {
    function cc_smtp_send(string $to, string $subject, string $plainBody, string $fromEmail): bool
    {
        $host = trim(cc_env('MAIL_HOST', ''));
        $port = (int)cc_env('MAIL_PORT', '587');
        $enc  = strtolower(trim(cc_env('MAIL_ENCRYPTION', $port === 465 ? 'ssl' : 'tls')));
        $user = trim(cc_env('MAIL_USER', ''));
        $pass = cc_env('MAIL_PASS', '');

        if ($host === '' || $port <= 0) {
            return false;
        }

        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $fp = @stream_socket_client($remote, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            app_log('warning', "SMTP connect failed ({$host}:{$port}): {$errstr}");
            return false;
        }
        stream_set_timeout($fp, 12);

        try {
            if (!str_starts_with(cc_smtp_read($fp), '220')) {
                return false;
            }
            $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'careconnect.local')) ?: 'careconnect.local';
            if (!cc_smtp_cmd($fp, "EHLO {$ehloHost}", '250')) {
                return false;
            }
            if ($enc === 'tls') {
                if (!cc_smtp_cmd($fp, 'STARTTLS', '220')) {
                    return false;
                }
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    return false;
                }
                if (!cc_smtp_cmd($fp, "EHLO {$ehloHost}", '250')) {
                    return false;
                }
            }
            if ($user !== '' && $pass !== '') {
                if (!cc_smtp_cmd($fp, 'AUTH LOGIN', '334')) {
                    return false;
                }
                if (!cc_smtp_cmd($fp, base64_encode($user), '334')) {
                    return false;
                }
                if (!cc_smtp_cmd($fp, base64_encode($pass), '235')) {
                    return false;
                }
            }

            if (!cc_smtp_cmd($fp, "MAIL FROM:<{$fromEmail}>", '250')) {
                return false;
            }
            if (!cc_smtp_cmd($fp, "RCPT TO:<{$to}>", '250')) {
                return false;
            }
            if (!cc_smtp_cmd($fp, 'DATA', '354')) {
                return false;
            }

            $safeBody = str_replace(["\r\n.", "\n."], ["\r\n..", "\n.."], str_replace(["\r\n", "\r"], "\n", $plainBody));
            $safeBody = str_replace("\n", "\r\n", $safeBody);
            $msg = 'From: ' . APP_NAME . " <{$fromEmail}>\r\n"
                 . "To: <{$to}>\r\n"
                 . 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\n"
                 . "MIME-Version: 1.0\r\n"
                 . "Content-Type: text/plain; charset=UTF-8\r\n"
                 . "Content-Transfer-Encoding: 8bit\r\n\r\n"
                 . $safeBody . "\r\n.";

            if (!cc_smtp_cmd($fp, $msg, '250')) {
                return false;
            }
            @cc_smtp_cmd($fp, 'QUIT', '221');
            return true;
        } finally {
            fclose($fp);
        }
    }
}

function send_app_email(string $to, string $subject, string $plainBody): bool
{
    $to = trim($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    // Prevent email header injection
    $cleanSubject = preg_replace('/[\r\n]+/', ' ', trim($subject)) ?? '';
    $fromEmail = filter_var(cc_env('MAIL_FROM', 'noreply@careconnect.local'), FILTER_VALIDATE_EMAIL)
        ? cc_env('MAIL_FROM', 'noreply@careconnect.local')
        : 'noreply@careconnect.local';

    $mailEnabled = filter_var(cc_env('MAIL_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN);

    if ($mailEnabled) {
        $smtpHost = trim(cc_env('MAIL_HOST', ''));
        if ($smtpHost !== '') {
            if (cc_smtp_send($to, $cleanSubject, $plainBody, $fromEmail)) {
                return true;
            }
        }
        $headers = [
            'From: ' . APP_NAME . ' <' . $fromEmail . '>',
            'Reply-To: ' . $fromEmail,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
        ];
        return @mail($to, $cleanSubject, $plainBody, implode("\r\n", $headers));
    }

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
          . "You can sign in anytime with the email and password you created at:\n{$loginUrl}\n\n"
          . "While your account is under review, you will see your live verification waiting screen. "
          . "As soon as the administrator approves your account, you will receive another email confirmation and unlock full dashboard access.\n\n"
          . "Need urgent support? Nepal 24/7 Helpline: " . get_setting('helpline_number', '1166') . "\n\n"
          . "— CareConnect Security & Care Team\n";
    return send_app_email($to, 'CareConnect Account Created — Waiting for Verification', $body);
}

function cc_send_approval_email(string $to, string $name, string $roleLabel, string $extraNote = ''): bool
{
    $loginUrl = cc_email_login_url();
    $body = "Hello {$name},\n\n"
          . "Great news! Your CareConnect {$roleLabel} account has been APPROVED and verified by the Super Administrator.\n\n"
          . ($extraNote !== '' ? "Reviewer Note: {$extraNote}\n\n" : '')
          . "You can now sign in with your email and password to access your full dashboard:\n{$loginUrl}\n\n"
          . "Thank you for helping keep CareConnect safe, trusted, and supportive.\n"
          . "— CareConnect Security & Care Team\n";
    return send_app_email($to, "Your CareConnect {$roleLabel} Account Is Approved!", $body);
}
