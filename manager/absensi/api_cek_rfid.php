<?php
// manager/absensi/api_cek_rfid.php
header('Content-Type: application/json');
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../config/database.php';

if (!sudah_login() || ($_SESSION['role'] ?? '') !== 'manager') {
    echo json_encode(['ok' => false, 'pesan' => 'Sesi manager tidak valid.']);
    exit;
}

date_default_timezone_set('Asia/Jakarta');

$uid  = strtoupper(trim($_GET['uid'] ?? ''));
$tipe = $_GET['tipe'] ?? 'in';
$pulangAwal = false;

if (!in_array($tipe, ['in', 'out'], true)) {
    echo json_encode(['ok' => false, 'pesan' => 'Jenis absensi tidak valid.']);
    exit;
}

if ($uid === '') {
    echo json_encode(['ok' => false, 'pesan' => 'UID kartu kosong.']);
    exit;
}

$stmt = $pdo->prepare("SELECT id, kode_pegawai, nama, jabatan, status FROM users WHERE rfid_uid = ?");
$stmt->execute([$uid]);
$pegawai = $stmt->fetch();

if (!$pegawai) {
    echo json_encode(['ok' => false, 'pesan' => 'Kartu RFID (' . $uid . ') tidak terdaftar di sistem.']);
    exit;
}

if ($pegawai['status'] !== 'aktif') {
    echo json_encode(['ok' => false, 'pesan' => 'Akun pegawai ' . $pegawai['nama'] . ' berstatus Nonaktif.']);
    exit;
}

$hariIni = date('Y-m-d');

// Ambil jadwal hari ini beserta data shift
$stmtJadwal = $pdo->prepare("
    SELECT j.id AS jadwal_id, j.status, s.nama_shift, s.jam_mulai, s.jam_selesai
    FROM jadwal j
    JOIN shift s ON j.shift_id = s.id
    WHERE j.user_id = ? AND j.tanggal = ?
");
$stmtJadwal->execute([$pegawai['id'], $hariIni]);
$jadwal = $stmtJadwal->fetch();

// Cek data absensi berdasarkan jadwal_id hari ini
$absen = null;
if ($jadwal) {
    $stmtAbsen = $pdo->prepare("SELECT id, check_in, check_out FROM absensi WHERE jadwal_id = ?");
    $stmtAbsen->execute([$jadwal['jadwal_id']]);
    $absen = $stmtAbsen->fetch();
}

if ($tipe === 'in') {
    if (!$jadwal || $jadwal['status'] !== 'terjadwal') {
        echo json_encode(['ok' => false, 'pesan' => $pegawai['nama'] . ' tidak memiliki jadwal berstatus terjadwal hari ini.']);
        exit;
    }
    if ($absen && $absen['check_in']) {
        $jamMasukStr = date('H:i', strtotime($absen['check_in']));
        echo json_encode(['ok' => false, 'pesan' => $pegawai['nama'] . ' sudah Clock In pukul ' . $jamMasukStr . ' WIB.']);
        exit;
    }

    [, $selesaiShift] = jendela_shift($hariIni, $jadwal['jam_mulai'], $jadwal['jam_selesai']);
    $sekarang = new DateTimeImmutable('now');
    if ($sekarang >= $selesaiShift) {
        echo json_encode(['ok' => false, 'pesan' => 'Shift pegawai ini sudah berakhir.']);
        exit;
    }
} else {
    // Cari absensi terbuka hari ini atau shift malam yang dimulai kemarin.
    $stmtOpen = $pdo->prepare("
        SELECT a.id, a.check_in, a.check_out,
               j.tanggal, j.status,
               s.nama_shift, s.jam_mulai, s.jam_selesai
        FROM absensi a
        JOIN jadwal j ON j.id = a.jadwal_id
        JOIN shift s ON s.id = j.shift_id
        WHERE a.user_id = ?
          AND (j.tanggal = ? OR (j.tanggal = ? AND s.jam_selesai <= s.jam_mulai))
          AND a.check_in IS NOT NULL
          AND a.check_out IS NULL
        ORDER BY a.check_in DESC
        LIMIT 1
    ");
    $stmtOpen->execute([$pegawai['id'], date('Y-m-d'), date('Y-m-d', strtotime('-1 day'))]);
    $absenTerbuka = $stmtOpen->fetch();

    if (!$absenTerbuka) {
        echo json_encode(['ok' => false, 'pesan' => $pegawai['nama'] . ' belum melakukan Clock In hari ini.']);
        exit;
    }

    [, $selesaiShift] = jendela_shift($absenTerbuka['tanggal'], $absenTerbuka['jam_mulai'], $absenTerbuka['jam_selesai']);
    $pulangAwal = new DateTimeImmutable('now') < $selesaiShift;

    $jadwal = $absenTerbuka;
    $absen = $absenTerbuka;
}

echo json_encode([
    'ok'   => true,
    'data' => [
        'kode_pegawai'   => $pegawai['kode_pegawai'],
        'nama'           => $pegawai['nama'],
        'jabatan'        => $pegawai['jabatan'] ?: 'Crew',
        'shift'          => $jadwal['nama_shift'] ?? '-',
        'jam_shift'      => isset($jadwal['jam_mulai']) ? substr($jadwal['jam_mulai'], 0, 5) . ' - ' . substr($jadwal['jam_selesai'], 0, 5) : '-',
        'jam_masuk'      => ($absen && $absen['check_in']) ? date('H:i', strtotime($absen['check_in'])) : null,
        'waktu_sekarang' => date('H:i:s'),
        'pulang_awal'    => $pulangAwal
    ]
]);