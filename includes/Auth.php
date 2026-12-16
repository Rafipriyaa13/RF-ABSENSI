<?php

require_once __DIR__ . '/Functions.php';

function sudah_login():bool
{
    return !empty($_SESSION['user_id']);
}

function dashboard_url(string $role): string
{
    return $role === 'manager' ?  '/manager/dashboard.php' : '/pegawai/dashboard.php';
}

function cek_login():void
{
    if (!sudah_login()) {
        header('Location: /auth/login.php');
        exit;
    }

    global $pdo;
    if (!isset($pdo)) {
        require_once __DIR__ . '/../config/database.php';
    }
    try {
        $stmt = $pdo->prepare("SELECT id, role, status, nama FROM users WHERE id = ?");
        $stmt->execute([(int)$_SESSION['user_id']]);
        $user = $stmt->fetch();
    } catch (Throwable $e) {
        error_log('Validasi sesi gagal: ' . $e->getMessage());
        $user = false;
    }

    if (!$user || $user['status'] !== 'aktif') {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        header('Location: /auth/login.php');
        exit;
    }

    // Role session bisa stale setelah perubahan akun; gunakan nilai database.
    $_SESSION['role'] = $user['role'];
    $_SESSION['nama'] = $user['nama'];
}

function cek_roles(array $roles): void
{
    cek_login();

    if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
        http_response_code(403);
        exit('Akses ditolak.');
    }
}

function cek_role(string $role): void
{
    cek_login();
    if($_SESSION['role']!==$role){
        header('Location: '. dashboard_url($_SESSION['role']));
        exit;
    }
}


