<?php
require_once __DIR__ . '/../includes/bootstrap.php';
logout_user();
session_name(SESSION_COOKIE_NAME);
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    session_start();
}
flash('success', 'You have been logged out safely.');
redirect('public/login.php');
