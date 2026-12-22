<?php
require_once __DIR__ . '/includes/bootstrap.php';
$user = current_user();
if ($user) {
    redirect_by_role($user);
}
redirect('public/index.php');
