<?php
// Proses Clock In pegawai (dipanggil dari form di pegawai/absensi.php)
require_once __DIR__ . '/../includes/Functions.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/Auth.php';
cek_roles(['pegawai', 'manager']);


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /pegawai/absensi.php');
    exit;
}

$idPegawai = (int)($_SESSION['user_id'] ?? -1);
if ($idPegawai <= 0) {
    header('Location: /auth/login.php');
    exit;
}

$sekarang   = new DateTimeImmutable('now');

function selesai($tipe, $pesan)
{
    set_flash($tipe, $pesan);
    header('Location: /pegawai/absensi.php');
    exit;
}

try {
    $pdo->beginTransaction();
    $stKunci = $pdo->prepare("SELECT id FROM users WHERE id = ? AND status = 'aktif' FOR UPDATE");
    $stKunci->execute([$idPegawai]);
    if (!$stKunci->fetchColumn()) {
        $pdo->rollBack();
        selesai('error', 'Akun pegawai tidak aktif atau tidak ditemukan.');
    }

    // Kunci akun menyelaraskan clock-in dengan approval izin/cuti yang juga mengunci baris user.
    $kelayakan = cek_kelayakan_clock_in($pdo, $idPegawai, $sekarang);
    if (!$kelayakan['jadwal']) {
        $pdo->rollBack();
        selesai('error', $kelayakan['error']);
    }
    $jadwal = $kelayakan['jadwal'];
    $mulai = $jadwal['_mulai'];
    $menitSekarang = $sekarang->setTime((int)$sekarang->format('H'), (int)$sekarang->format('i'), 0);
    $status = $menitSekarang > $mulai ? 'terlambat' : 'tepat_waktu';

    $st = $pdo->prepare("
        INSERT INTO absensi (jadwal_id, user_id, check_in, status_kehadiran)
        VALUES (?, ?, ?, ?)
    ");
    $st->execute([$jadwal['id'], $idPegawai, $sekarang->format('Y-m-d H:i:s'), $status]);
    $pdo->commit();
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    // UNIQUE (jadwal_id): klik ganda / dua tab bersamaan
    selesai('error', 'Anda sudah melakukan absen masuk hari ini.');
}

selesai('sukses', $status === 'terlambat'
    ? 'Absen masuk tercatat pukul ' . $sekarang->format('H:i') . ' (terlambat).'
    : 'Absen masuk tercatat pukul ' . $sekarang->format('H:i') . ' (tepat waktu).');
