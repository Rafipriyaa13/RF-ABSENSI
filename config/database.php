<?php
require_once __DIR__ . '/env_loader.php';

loadEnv(__DIR__ . '/../.env');

$timezone = envValue('APP_TIMEZONE', 'Asia/Jakarta');
try {
    new DateTimeZone($timezone);
} catch (Throwable $e) {
    error_log('APP_TIMEZONE tidak valid; menggunakan Asia/Jakarta.');
    $timezone = 'Asia/Jakarta';
}
date_default_timezone_set($timezone);

$host     = envValue('DB_HOST', envValue('PGHOST', 'localhost'));
$port     = envValue('DB_PORT', envValue('PGPORT', '5432'));
$dbname   = envValue('DB_NAME', envValue('PGDATABASE', ''));
$user     = envValue('DB_USER', envValue('PGUSER', ''));
$password = envValue('DB_PASS', envValue('PGPASSWORD', ''));

$dsn = "pgsql:host={$host};port={$port};dbname={$dbname}";

try {
    $pdo = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    $pdo->exec('SET TIME ZONE ' . $pdo->quote($timezone));
} catch (PDOException $e) {
    error_log('Koneksi database gagal: ' . $e->getMessage());
    http_response_code(500);
    exit('Terjadi gangguan koneksi ke database.');
}