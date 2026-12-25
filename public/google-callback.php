<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if ($existing = current_user()) {
    redirect_by_role($existing);
}

$oauthErr = trim((string)($_GET['error'] ?? ''));
if ($oauthErr !== '') {
    flash('warning', 'Google sign-in was cancelled or denied (' . $oauthErr . ').');
    redirect('public/login.php');
}

$code = trim((string)($_GET['code'] ?? ''));
$state = trim((string)($_GET['state'] ?? ''));
$sessionOauth = $_SESSION['_google_oauth'] ?? null;
unset($_SESSION['_google_oauth']);

if (
    $code === ''
    || $state === ''
    || !is_array($sessionOauth)
    || empty($sessionOauth['state'])
    || !hash_equals((string)$sessionOauth['state'], $state)
    || (time() - (int)($sessionOauth['created_at'] ?? 0)) > 600
) {
    flash('error', 'Google sign-in verification expired or was invalid. Please try again.');
    redirect('public/login.php');
}

$mode = ($sessionOauth['mode'] ?? 'login') === 'register' ? 'register' : 'login';
$role = (string)($sessionOauth['role'] ?? 'user');

$ex = cc_google_exchange_code($code);
if (!$ex['ok']) {
    flash('error', $ex['error']);
    redirect($mode === 'register' ? 'public/register.php' : 'public/login.php');
}

$res = cc_google_process_profile($ex['profile'], $mode, $role);
if (!$res['ok']) {
    flash('error', $res['error']);
    redirect($mode === 'register' ? 'public/register.php' : 'public/login.php');
}

if (!empty($res['needs_completion'])) {
    redirect('public/google-complete.php');
}

if (!empty($res['requires_2fa'])) {
    redirect('public/verify-2fa.php');
}

if (!empty($res['is_new'])) {
    flash('success', 'Account created with Google! Confirmation email sent. Waiting for Super Admin verification.');
} else {
    flash('success', 'Welcome back, ' . ($res['user']['first_name'] ?? 'Member') . '!');
}
redirect((string)$res['redirect']);
