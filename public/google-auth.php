<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if ($existing = current_user()) {
    redirect_by_role($existing);
}

$mode = ($_GET['mode'] ?? 'login') === 'register' ? 'register' : 'login';
$roleParam = (string)($_GET['role'] ?? 'user');
$role = in_array($roleParam, ['user', 'psychologist', 'organization'], true) ? $roleParam : 'user';
$backUrl = $mode === 'register' ? 'public/register.php' : 'public/login.php';

if (!cc_google_is_configured()) {
    $cb = cc_google_redirect_uri();
    flash(
        'warning',
        'Google Sign-In is not configured on this server yet. Add GOOGLE_CLIENT_ID & GOOGLE_CLIENT_SECRET in .env (Authorized Redirect URI: ' . $cb . ').'
    );
    redirect($backUrl);
}

$rl = cc_rate_limit_hit('google_oauth_ip', client_ip(), 25, 900);
if (!$rl['allowed']) {
    cc_send_429($rl['retry_after']);
    flash('error', 'Too many Google sign-in attempts. Please wait a few minutes.');
    redirect($backUrl);
}

$authUrl = cc_google_auth_url($mode, $role);
header('Location: ' . $authUrl);
exit;
