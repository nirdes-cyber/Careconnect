<?php
declare(strict_types=1);

/**
 * Lightweight zero-dependency email dispatcher.
 * When MAIL_ENABLED=true in .env, sends via PHP mail().
 * Otherwise logs the outgoing message safely to storage/logs/mail.log for local dev inspection.
 */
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
