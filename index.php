<?php
require_once __DIR__ . '/includes/Functions.php';
require_once __DIR__ . '/includes/Auth.php';

$pageTitle = 'Selamat Datang';
$layout    = 'public';  

if (!sudah_login()) {
    header('Location: /auth/login.php');
    exit;
}

header('Location: ' . dashboard_url($_SESSION['role']));
exit;
