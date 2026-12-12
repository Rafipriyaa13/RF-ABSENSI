<?php
// pegawai/tukar_shift/respons.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/TukarShift.php';
cek_role('pegawai');
kedaluwarsakan_permintaan_tukar_shift($pdo);
date_default_timezone_set('Asia/Jakarta');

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

// 3. Ambil dan validasi dasar input
$idPermintaan = (int) ($_POST['id'] ?? 0);
$aksi         = trim((string) ($_POST['aksi'] ?? ''));
$catatanRaw   = (string) ($_POST['catatan'] ?? '');
$catatan      = trim(str_replace(["\r\n", "\r"], "\n", $catatanRaw));

if ($idPermintaan <= 0 || !in_array($aksi, ['setuju', 'tolak'], true)) {
    $_SESSION['flash_errors'] = ['Permintaan atau aksi yang dipilih tidak valid.'];
    header('Location: ' . $redirectUrl);
    exit;
}

if ($aksi === 'tolak') {
    $panjangCatatan = function_exists('mb_strlen')
        ? mb_strlen($catatan, 'UTF-8')
        : strlen($catatan);

    if ($panjangCatatan < 5) {
        $_SESSION['flash_errors'] = ['Alasan penolakan wajib diisi (minimal 5 karakter).'];
        $_SESSION['flash_tolak']  = ['id' => $idPermintaan, 'catatan' => $catatan];
        header('Location: ' . $redirectUrl);
        exit;
    }

    if ($panjangCatatan > 300) {
        $_SESSION['flash_errors'] = ['Alasan penolakan maksimal 300 karakter.'];
        $_SESSION['flash_tolak']  = ['id' => $idPermintaan, 'catatan' => $catatan];
        header('Location: ' . $redirectUrl);
        exit;
    }
}

// 4. Transaksi & penguncian baris
try {
    $pdo->beginTransaction();

    // Kunci baris permintaan tukar shift terlebih dahulu
    $stTs = $pdo->prepare("
        SELECT id, pemohon_id, rekan_id, jadwal_pemohon, jadwal_rekan, status
        FROM tukar_shift
        WHERE id = :id
        FOR UPDATE
    ");
    $stTs->execute(['id' => $idPermintaan]);
    $ts = $stTs->fetch(PDO::FETCH_ASSOC);

    if (!$ts || (int) $ts['rekan_id'] !== $idPegawai || $ts['status'] !== 'menunggu_rekan') {
        $pdo->rollBack();
        $_SESSION['flash_errors'] = ($ts && (int) $ts['rekan_id'] === $idPegawai && $ts['status'] === 'kedaluwarsa')
            ? ['Permintaan tukar shift sudah kedaluwarsa karena tanggal shift telah tiba.']
            : ['Permintaan tukar shift sudah diproses atau bukan untukmu.'];
        header('Location: ' . $redirectUrl);
        exit;
    }

    if ($aksi === 'setuju') {
        // Kunci kedua baris jadwal berurutan menurut id ASC untuk mencegah deadlock
        $jpId      = (int) $ts['jadwal_pemohon'];
        $jrId      = (int) $ts['jadwal_rekan'];
        $u1 = min((int)$ts['pemohon_id'], (int)$ts['rekan_id']);
        $u2 = max((int)$ts['pemohon_id'], (int)$ts['rekan_id']);
        $stLockUsers = $pdo->prepare("
            SELECT id FROM users
            WHERE id IN (:u1, :u2)
            ORDER BY id ASC
            FOR UPDATE
        ");
        $stLockUsers->execute(['u1' => $u1, 'u2' => $u2]);
        if (count($stLockUsers->fetchAll(PDO::FETCH_COLUMN)) !== 2) {
            $pdo->rollBack();
            $_SESSION['flash_errors'] = ['Salah satu pegawai tidak lagi tersedia.'];
            header('Location: ' . $redirectUrl);
            exit;
        }

        $idPertama = min($jpId, $jrId);
        $idKedua   = max($jpId, $jrId);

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

        $jadwalMap = [];
        foreach ($stLock->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $jadwalMap[(int) $row['id']] = $row;
        }

        $jadwalPemohon = $jadwalMap[$jpId] ?? null;
        $jadwalRekan   = $jadwalMap[$jrId] ?? null;

        // Validasi ulang kondisi jadwal terkini sebelum diteruskan ke manager
        $errors       = [];
        $hariIni      = new DateTimeImmutable('today');
        $mulaiTanggal = $hariIni->modify('+1 day')->format('Y-m-d');

        if (!$jadwalPemohon || !$jadwalRekan) {
            $errors[] = 'Salah satu jadwal pada permintaan ini sudah tidak tersedia. Silakan tolak permintaan ini.';
        } else {
            if (
                (int) $jadwalPemohon['user_id'] !== (int) $ts['pemohon_id']
                || (int) $jadwalRekan['user_id'] !== (int) $ts['rekan_id']
            ) {
                $errors[] = 'Pemilik salah satu jadwal sudah berubah sejak pengajuan dibuat. Silakan tolak permintaan ini.';
            }

            $pemohonTerjadwal = ($jadwalPemohon['status'] === 'terjadwal' && $jadwalPemohon['shift_id'] !== null);
            $rekanTerjadwal   = ($jadwalRekan['status'] === 'terjadwal' && $jadwalRekan['shift_id'] !== null);

            if (!$pemohonTerjadwal || !$rekanTerjadwal) {
                $errors[] = 'Salah satu jadwal sudah tidak berstatus terjadwal (misalnya diubah menjadi libur). Silakan tolak permintaan ini.';
            }

            if ($jadwalPemohon['tanggal'] !== $jadwalRekan['tanggal']) {
                $errors[] = 'Tanggal kedua jadwal sudah tidak sama. Silakan tolak permintaan ini.';
            } elseif (
                $pemohonTerjadwal && $rekanTerjadwal
                && (int) $jadwalPemohon['shift_id'] === (int) $jadwalRekan['shift_id']
            ) {
                $errors[] = 'Jenis shift kedua jadwal kini sama sehingga tidak dapat ditukar. Silakan tolak permintaan ini.';
            }

            $stIzinAktif = $pdo->prepare("
                SELECT 1 FROM izin_cuti
                WHERE user_id IN (:u1, :u2)
                  AND status_approval IN ('menunggu', 'disetujui')
                  AND tanggal_mulai <= :tanggal_a
                  AND tanggal_selesai >= :tanggal_b
                LIMIT 1
            ");
            $stIzinAktif->execute([
                'u1' => (int)$ts['pemohon_id'],
                'u2' => (int)$ts['rekan_id'],
                'tanggal_a' => $jadwalPemohon['tanggal'],
                'tanggal_b' => $jadwalPemohon['tanggal'],
            ]);
            if ($stIzinAktif->fetchColumn()) {
                $errors[] = 'Salah satu pegawai memiliki pengajuan izin/cuti aktif pada tanggal tersebut. Silakan tolak permintaan tukar shift.';
            }

            if ($jadwalPemohon['tanggal'] < $mulaiTanggal || $jadwalRekan['tanggal'] < $mulaiTanggal) {
                $errors[] = 'Tanggal shift sudah hari ini atau terlewat (melewati batas H-1). Silakan tolak permintaan ini.';
            }
        }

        if (!empty($errors)) {
            $pdo->rollBack();
            $_SESSION['flash_errors'] = $errors;
            header('Location: ' . $redirectUrl);
            exit;
        }

        $stUpdate = $pdo->prepare("
            UPDATE tukar_shift
            SET status = 'menunggu_manager'
            WHERE id = :id
              AND rekan_id = :rekan_id
              AND status = 'menunggu_rekan'
        ");
        $stUpdate->execute([
            'id'       => $idPermintaan,
            'rekan_id' => $idPegawai,
        ]);

        if ($stUpdate->rowCount() !== 1) {
            $pdo->rollBack();
            $_SESSION['flash_errors'] = ['Permintaan tukar shift sudah diproses atau bukan untukmu.'];
            header('Location: ' . $redirectUrl);
            exit;
        }

        $pdo->commit();
        $_SESSION['flash_success'] = 'Permintaan tukar shift disetujui dan diteruskan ke manager.';
        header('Location: ' . $redirectUrl);
        exit;
    }

    // Aksi: tolak (selalu diizinkan tanpa validasi ulang tanggal/jadwal)
    $stUpdate = $pdo->prepare("
        UPDATE tukar_shift
        SET status = 'ditolak_rekan',
            catatan_penolakan = :catatan
        WHERE id = :id
          AND rekan_id = :rekan_id
          AND status = 'menunggu_rekan'
    ");
    $stUpdate->execute([
        'catatan'  => $catatan,
        'id'       => $idPermintaan,
        'rekan_id' => $idPegawai,
    ]);

    if ($stUpdate->rowCount() !== 1) {
        $pdo->rollBack();
        $_SESSION['flash_errors'] = ['Permintaan tukar shift sudah diproses atau bukan untukmu.'];
        header('Location: ' . $redirectUrl);
        exit;
    }

    $pdo->commit();
    $_SESSION['flash_success'] = 'Permintaan tukar shift berhasil ditolak.';
    header('Location: ' . $redirectUrl);
    exit;

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Gagal memproses respons tukar_shift: ' . $e->getMessage());
    $_SESSION['flash_errors'] = ['Terjadi gangguan pada server saat memproses permintaan. Silakan coba lagi.'];
    header('Location: ' . $redirectUrl);
    exit;
}
