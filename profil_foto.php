<?php
require_once __DIR__ . '/includes/Functions.php';
require_once __DIR__ . '/config/database.php';

$idPengguna = (int) ($_SESSION['user_id'] ?? 0);
if ($idPengguna <= 0) {
    http_response_code(404);
    exit;
}

$stmt = $pdo->prepare('SELECT foto_profil FROM users WHERE id = ? AND status = \'aktif\'');
$stmt->execute([$idPengguna]);
$namaFoto = $stmt->fetchColumn();
$polaNamaFoto = '/\Aprofil_' . $idPengguna . '_[a-f0-9]{32}\.(jpg|png|webp)\z/i';

if (!is_string($namaFoto) || !preg_match($polaNamaFoto, $namaFoto)) {
    http_response_code(404);
    exit;
}

$pathFoto = __DIR__ . '/uploads/profil/' . $namaFoto;
if (!is_file($pathFoto)) {
    http_response_code(404);
    exit;
}

$mimeFoto = (new finfo(FILEINFO_MIME_TYPE))->file($pathFoto);
if (!in_array($mimeFoto, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $mimeFoto);
header('Content-Length: ' . (string) filesize($pathFoto));
header('Content-Disposition: inline; filename="' . $namaFoto . '"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
readfile($pathFoto);