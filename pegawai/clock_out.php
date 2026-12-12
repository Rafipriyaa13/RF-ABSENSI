<?php
// Proses Clock Out pegawai (dipanggil dari form di pegawai/absensi.php)
require_once __DIR__ . '/../includes/Functions.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/Auth.php';
cek_roles(['pegawai', 'manager']);

date_default_timezone_set('Asia/Jakarta');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /pegawai/absensi.php');
    exit;
}

$idPegawai = (int)($_SESSION['user_id'] ?? -1);
if ($idPegawai <= 0) {
    header('Location: /auth/login.php');
    exit;
}

$sekarang = new DateTimeImmutable('now');

function selesai($tipe, $pesan)
{
    set_flash($tipe, $pesan);
    header('Location: /pegawai/absensi.php');
    exit;
}

// Absen masuk yang belum ditutup (maks. mulai kemarin, agar shift malam yang lewat tengah malam tetap terbaca)
$st = $pdo->prepare("
    SELECT a.id, j.tanggal, s.jam_mulai, s.jam_selesai
    FROM absensi a
    JOIN jadwal j ON j.id = a.jadwal_id
    JOIN shift  s ON s.id = j.shift_id
    WHERE a.user_id = ? AND a.check_in IS NOT NULL AND a.check_out IS NULL AND j.tanggal >= ?
    ORDER BY a.check_in DESC
    LIMIT 1
");
$st->execute([$idPegawai, $sekarang->modify('-1 day')->format('Y-m-d')]);
$absen = $st->fetch();

if (!$absen) {
    selesai('error', 'Belum ada absen masuk yang bisa diselesaikan.');
}

[, $selesaiShift] = jendela_shift($absen['tanggal'], $absen['jam_mulai'], $absen['jam_selesai']);
$pulangAwal = $sekarang < $selesaiShift;
$alasan = null;
if ($pulangAwal) {
    $alasan = trim((string)($_POST['alasan_pulang_awal'] ?? ''));
    $panjangAlasan = function_exists('mb_strlen') ? mb_strlen($alasan) : strlen($alasan);
    if ($panjangAlasan < 5 || $panjangAlasan > 500) {
        selesai('error', 'Isi alasan pulang lebih awal (5–500 karakter).');
    }
}

$st = $pdo->prepare("UPDATE absensi SET check_out = ?, alasan_pulang_awal = ? WHERE id = ? AND check_out IS NULL");
$st->execute([$sekarang->format('Y-m-d H:i:s'), $alasan, $absen['id']]);

if ($st->rowCount() !== 1) {
    selesai('error', 'Absensi ini sudah diproses. Muat ulang halaman.');
}

if ($pulangAwal) {
    selesai('sukses', 'Pulang lebih awal tercatat pukul ' . $sekarang->format('H:i') . '.');
}

selesai('sukses', 'Absen keluar tercatat pukul ' . $sekarang->format('H:i') . '. Terima kasih atas kerja Anda hari ini.');