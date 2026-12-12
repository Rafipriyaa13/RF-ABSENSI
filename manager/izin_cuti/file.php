<?php
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../config/database.php';

cek_roles(['manager', 'pegawai']);

$namaFile = $_GET['file'] ?? '';

if (
    !is_string($namaFile)
    || !preg_match('/\Aizin_[0-9]+_[0-9]+_[a-f0-9]+\.(jpg|png|pdf)\z/i', $namaFile)
) {
    http_response_code(404);
    exit;
}

$stmt = $pdo->prepare(
    'SELECT user_id FROM izin_cuti WHERE lampiran = ? LIMIT 1'
);
$stmt->execute([$namaFile]);
$pengajuan = $stmt->fetch();

if (!$pengajuan) {
    http_response_code(404);
    exit;
}

// Pegawai hanya boleh melihat lampiran milik pengajuannya sendiri.
if (
    $_SESSION['role'] === 'pegawai'
    && (int) $pengajuan['user_id'] !== (int) $_SESSION['user_id']
) {
    http_response_code(404);
    exit;
}

$path = __DIR__ . '/../../uploads/izin/' . $namaFile;

if (!is_file($path)) {
    http_response_code(404);
    exit;
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);

if (!in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . $namaFile . '"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

readfile($path);