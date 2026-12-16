<?php
// pegawai/tukar_shift/simpan.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/TukarShift.php';
cek_role('pegawai');
kedaluwarsakan_permintaan_tukar_shift($pdo);



$redirectUrl = '/pegawai/tukar_shift/ajukan.php';

// 1. Cek session pegawai login
$idPegawai = (int)($_SESSION['user_id'] ?? -1);
if ($idPegawai <= 0) {
    header('Location: /auth/login.php');
    exit;
}

// 2. Hanya terima metode POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirectUrl);
    exit;
}

// TODO: CSRF — tambahkan validasi token CSRF di sini sebelum membaca input $_POST

// 3. Ambil dan validasi dasar input form (sebelum menyentuh database)
$shiftSayaId  = (int) ($_POST['shift_saya'] ?? 0);
$rekanId      = (int) ($_POST['rekan_id'] ?? 0);
$shiftRekanId = (int) ($_POST['shift_rekan'] ?? 0);

// Seragamkan CRLF (\r\n) dan CR (\r) menjadi LF (\n) agar selaras dengan maxlength browser & char_length() PostgreSQL
$alasanRaw = (string) ($_POST['alasan'] ?? '');
$alasan    = trim(str_replace(["\r\n", "\r"], "\n", $alasanRaw));

$oldInput = [
    'shift_saya'  => $shiftSayaId,
    'rekan_id'    => $rekanId,
    'shift_rekan' => $shiftRekanId,
    'alasan'      => $alasan,
];

$errors = [];

if ($shiftSayaId <= 0) {
    $errors[] = 'Pilih shift kamu yang ingin ditukar.';
}
if ($rekanId <= 0) {
    $errors[] = 'Pilih rekan kerja tujuan.';
}
if ($shiftRekanId <= 0) {
    $errors[] = 'Pilih shift rekan yang diminta.';
}
if ($shiftSayaId > 0 && $shiftRekanId > 0 && $shiftSayaId === $shiftRekanId) {
    $errors[] = 'Jadwal shift yang ditukar tidak boleh sama.';
}
if ($rekanId > 0 && $rekanId === $idPegawai) {
    $errors[] = 'Tidak dapat mengajukan tukar shift dengan diri sendiri.';
}

$panjangAlasan = function_exists('mb_strlen')
    ? mb_strlen($alasan, 'UTF-8')
    : strlen($alasan);

if ($panjangAlasan < 5) {
    $errors[] = 'Alasan pertukaran shift wajib diisi (minimal 5 karakter).';
} elseif ($panjangAlasan > 300) {
    $errors[] = 'Alasan pertukaran shift maksimal 300 karakter.';
}

if (!empty($errors)) {
    $_SESSION['flash_errors'] = $errors;
    $_SESSION['flash_old']    = $oldInput;
    header('Location: ' . $redirectUrl);
    exit;
}

// 4. Transaksi & penguncian baris jadwal
$hariIni      = new DateTimeImmutable('today');
$mulaiTanggal = $hariIni->modify('+1 day')->format('Y-m-d');
$batasTanggal = $hariIni->modify('+30 days')->format('Y-m-d');

try {
    $pdo->beginTransaction();

    // Kunci baris kedua pegawai dengan urutan konsisten agar sinkron dengan pengajuan izin/cuti.
    $idUserPertama = min($idPegawai, $rekanId);
    $idUserKedua = max($idPegawai, $rekanId);
    $stLockUsers = $pdo->prepare("
        SELECT id FROM users
        WHERE id IN (:u1, :u2)
        ORDER BY id ASC
        FOR UPDATE
    ");
    $stLockUsers->execute(['u1' => $idUserPertama, 'u2' => $idUserKedua]);
    if (count($stLockUsers->fetchAll(PDO::FETCH_COLUMN)) !== 2) {
        $pdo->rollBack();
        $_SESSION['flash_errors'] = ['Salah satu pegawai tidak lagi tersedia.'];
        $_SESSION['flash_old'] = $oldInput;
        header('Location: ' . $redirectUrl);
        exit;
    }

    // Kunci kedua baris jadwal berurutan berdasarkan id ASC untuk mencegah deadlock
    $idPertama = min($shiftSayaId, $shiftRekanId);
    $idKedua   = max($shiftSayaId, $shiftRekanId);

    $stLock = $pdo->prepare("
        SELECT id, user_id, shift_id, tanggal, status
        FROM jadwal
        WHERE id IN (:id1, :id2)
        ORDER BY id ASC
        FOR UPDATE
    ");
    $stLock->execute([
        'id1' => $idPertama,
        'id2' => $idKedua,
    ]);

    $lockedRows = $stLock->fetchAll(PDO::FETCH_ASSOC);
    $jadwalMap  = [];
    foreach ($lockedRows as $row) {
        $jadwalMap[(int) $row['id']] = $row;
    }

    $jadwalSaya  = $jadwalMap[$shiftSayaId] ?? null;
    $jadwalRekan = $jadwalMap[$shiftRekanId] ?? null;

    // Gabungkan validasi keberadaan & kepemilikan jadwal ke satu pesan umum agar tidak membocorkan ID
    if (
        count($lockedRows) !== 2
        || !$jadwalSaya || !$jadwalRekan
        || (int) $jadwalSaya['user_id'] !== $idPegawai
        || (int) $jadwalRekan['user_id'] !== $rekanId
    ) {
        $pdo->rollBack();
        $_SESSION['flash_errors'] = ['Jadwal shift yang dipilih tidak valid atau tidak tersedia.'];
        $_SESSION['flash_old']    = $oldInput;
        header('Location: ' . $redirectUrl);
        exit;
    }

    // 5. Validasi aturan bisnis di atas baris yang sudah terkunci
    $stUser = $pdo->prepare("
        SELECT id, role, status, kontrak_selesai, jabatan
        FROM users
        WHERE id = :rekan_id
    ");
    $stUser->execute(['rekan_id' => $rekanId]);
    $rekanRow = $stUser->fetch(PDO::FETCH_ASSOC);

    $stSaya = $pdo->prepare("SELECT id, role, status, kontrak_selesai, jabatan FROM users WHERE id = :id");
    $stSaya->execute(['id' => $idPegawai]);
    $sayaRow = $stSaya->fetch(PDO::FETCH_ASSOC);
    $jabatanSaya = $sayaRow['jabatan'] ?? '';
    $jabatanSayaNormal = strtolower(trim((string)$jabatanSaya));
    $jabatanRekanNormal = strtolower(trim((string)($rekanRow['jabatan'] ?? '')));
    if ($jabatanSayaNormal === 'kitchen') $jabatanSayaNormal = 'kitchen staff';
    if ($jabatanRekanNormal === 'kitchen') $jabatanRekanNormal = 'kitchen staff';

    if (!$rekanRow || $rekanRow['role'] !== 'pegawai' || $rekanRow['status'] !== 'aktif') {
        $errors[] = 'Rekan kerja tidak valid atau berstatus nonaktif.';
    } elseif (
        $rekanRow['kontrak_selesai'] !== null
        && $jadwalRekan['tanggal'] > $rekanRow['kontrak_selesai']
    ) {
        $errors[] = 'Masa kontrak rekan kerja berakhir sebelum tanggal shift tersebut.';
    }

    if (!$sayaRow || $sayaRow['role'] !== 'pegawai' || $sayaRow['status'] !== 'aktif') {
        $errors[] = 'Akun pemohon tidak valid atau berstatus nonaktif.';
    } elseif (
        $sayaRow['kontrak_selesai'] !== null
        && $jadwalSaya['tanggal'] > $sayaRow['kontrak_selesai']
    ) {
        $errors[] = 'Masa kontrak kamu berakhir sebelum tanggal shift tersebut.';
    }

    if (
        $rekanRow
        && (
            $jabatanSayaNormal === ''
            || $jabatanRekanNormal === ''
            || $jabatanSayaNormal !== $jabatanRekanNormal
        )
    ) {
        $errors[] = 'Tukar shift hanya dapat diajukan dengan rekan yang memiliki jabatan sama.';
    }


    $sayaTerjadwal  = ($jadwalSaya['status'] === 'terjadwal' && $jadwalSaya['shift_id'] !== null);
    $rekanTerjadwal = ($jadwalRekan['status'] === 'terjadwal' && $jadwalRekan['shift_id'] !== null);

    if (!$sayaTerjadwal) {
        $errors[] = 'Jadwal shift kamu tidak dalam status terjadwal.';
    }
    if (!$rekanTerjadwal) {
        $errors[] = 'Jadwal shift rekan tidak dalam status terjadwal.';
    }

    if ($jadwalSaya['tanggal'] !== $jadwalRekan['tanggal']) {
        $errors[] = 'Pertukaran shift hanya dapat dilakukan pada tanggal yang sama.';
    }
    if (
        $sayaTerjadwal && $rekanTerjadwal
        && (int) $jadwalSaya['shift_id'] === (int) $jadwalRekan['shift_id']
    ) {
        $errors[] = 'Kedua jadwal memiliki jenis shift yang sama sehingga tidak perlu ditukar.';
    }

    // Validasi rentang tanggal (maksimal H-1 / besok s.d. 30 hari ke depan)
    if (
        $jadwalSaya['tanggal'] < $mulaiTanggal || $jadwalSaya['tanggal'] > $batasTanggal
        || $jadwalRekan['tanggal'] < $mulaiTanggal || $jadwalRekan['tanggal'] > $batasTanggal
    ) {
        $errors[] = 'Pengajuan tukar shift hanya berlaku untuk jadwal besok (H-1) hingga 30 hari ke depan.';
    }

    // Jangan tukar shift pada tanggal yang sedang memiliki pengajuan izin/cuti aktif.
    $stIzinAktif = $pdo->prepare("
        SELECT 1
        FROM izin_cuti
        WHERE user_id IN (:u1, :u2)
          AND status_approval IN ('menunggu', 'disetujui')
          AND tanggal_mulai <= :tanggal_a
          AND tanggal_selesai >= :tanggal_b
        LIMIT 1
    ");
    $stIzinAktif->execute([
        'u1' => $idPegawai,
        'u2' => $rekanId,
        'tanggal_a' => $jadwalSaya['tanggal'],
        'tanggal_b' => $jadwalSaya['tanggal'],
    ]);
    if ($stIzinAktif->fetchColumn()) {
        $errors[] = 'Salah satu pegawai memiliki pengajuan izin/cuti aktif pada tanggal tersebut.';
    }

    // Cegah celah silang: pastikan kedua jadwal tidak terlibat pengajuan aktif lain
    $stAktif = $pdo->prepare("
        SELECT 1
        FROM tukar_shift
        WHERE status IN ('menunggu_rekan', 'menunggu_manager')
          AND (
              jadwal_pemohon IN (:j1a, :j2a)
              OR jadwal_rekan IN (:j1b, :j2b)
          )
        LIMIT 1
    ");
    $stAktif->execute([
        'j1a' => $shiftSayaId,
        'j2a' => $shiftRekanId,
        'j1b' => $shiftSayaId,
        'j2b' => $shiftRekanId,
    ]);

    if ($stAktif->fetchColumn()) {
        $errors[] = 'Salah satu jadwal sudah digunakan dalam pengajuan tukar shift lain yang masih aktif.';
    }

    if (!empty($errors)) {
        $pdo->rollBack();
        $_SESSION['flash_errors'] = $errors;
        $_SESSION['flash_old']    = $oldInput;
        header('Location: ' . $redirectUrl);
        exit;
    }

    // 6. Simpan pengajuan baru
    $stInsert = $pdo->prepare("
        INSERT INTO tukar_shift (
            pemohon_id,
            rekan_id,
            jadwal_pemohon,
            jadwal_rekan,
            status,
            alasan
        ) VALUES (
            :pemohon_id,
            :rekan_id,
            :jadwal_pemohon,
            :jadwal_rekan,
            'menunggu_rekan',
            :alasan
        )
    ");
    $stInsert->execute([
        'pemohon_id'     => $idPegawai,
        'rekan_id'       => $rekanId,
        'jadwal_pemohon' => $shiftSayaId,
        'jadwal_rekan'   => $shiftRekanId,
        'alasan'         => $alasan,
    ]);

    $pdo->commit();

    $_SESSION['flash_success'] = 'Permintaan tukar shift berhasil diajukan. Menunggu persetujuan rekan.';
    header('Location: ' . $redirectUrl);
    exit;

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e instanceof PDOException && $e->getCode() === '23505') {
        $_SESSION['flash_errors'] = ['Jadwal ini baru saja dipakai dalam permintaan tukar shift lain.'];
    } else {
        error_log('Gagal menyimpan tukar_shift: ' . $e->getMessage());
        $_SESSION['flash_errors'] = ['Terjadi gangguan pada server saat menyimpan permintaan. Silakan coba lagi.'];
    }

    $_SESSION['flash_old'] = $oldInput;
    header('Location: ' . $redirectUrl);
    exit;
}
