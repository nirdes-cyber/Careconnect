<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (!is_post()) {
    redirect('public/index.php');
}
require_csrf();

$lang = ($_POST['lang'] ?? 'en') === 'ne' ? 'ne' : 'en';
cc_set_lang($lang);
flash('success', $lang === 'ne' ? 'भाषा नेपालीमा परिवर्तन गरियो।' : 'Language changed to English.');

$ref = $_SERVER['HTTP_REFERER'] ?? '';
if ($ref !== '') {
    $parsed = parse_url($ref);
    $refScheme = strtolower((string)($parsed['scheme'] ?? ''));
    $refHost = strtolower((string)($parsed['host'] ?? ''));
    $currentHost = strtolower((string)(parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST) ?? ''));
    if (in_array($refScheme, ['http', 'https'], true) && $refHost !== '' && $refHost === $currentHost) {
        $target = ($parsed['path'] ?? '/') . (isset($parsed['query']) ? '?' . $parsed['query'] : '');
        header('Location: ' . $target);
        exit;
    }
}

$u = current_user();
redirect($u ? dashboard_path_for_role($u['role']) : 'public/index.php');
