<?php
// manager/tukar_shift/proses.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/TukarShift.php';
cek_role('manager');   // aktifkan setelah login selesai
kedaluwarsakan_permintaan_tukar_shift($pdo);

date_default_timezone_set('Asia/Jakarta');
$pdo->exec("SET TIME ZONE 'Asia/Jakarta'");

$redirectUrl = '/manager/tukar_shift/index.php';

// 1. Cek session manager login
$idManager = (int) ($_SESSION['user_id'] ?? 0);
if ($idManager <= 0) {
    header('Location: /auth/login.php');
    exit;
}

// 2. Hanya terima metode POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirectUrl);
    exit;
}

// TODO: CSRF — tambahkan validasi token CSRF di sini sebelum membaca input $_POST

// 3. Validasi dasar input
$idPermintaan = (int) ($_POST['id'] ?? 0);
$aksi         = trim((string) ($_POST['aksi'] ?? ''));
$catatanRaw   = (string) ($_POST['catatan'] ?? '');
$catatan      = trim(str_replace(["\r\n", "\r"], "\n", $catatanRaw));

if ($idPermintaan <= 0 || !in_array($aksi, ['setuju', 'tolak'], true)) {
    $_SESSION['flash_errors'] = ['Permintaan atau aksi tidak valid.'];
    header('Location: ' . $redirectUrl);
    exit;
}

if ($aksi === 'tolak') {
    $panjangCatatan = function_exists('mb_strlen')
        ? mb_strlen($catatan, 'UTF-8')
        : strlen($catatan);

    if ($panjangCatatan < 5) {
        $_SESSION['flash_tolak'] = [
            'id'      => $idPermintaan,
            'catatan' => $catatan,
            'error'   => 'Alasan penolakan wajib diisi (minimal 5 karakter).',
        ];
        header('Location: ' . $redirectUrl);
        exit;
    }

    if ($panjangCatatan > 300) {
        $_SESSION['flash_tolak'] = [
            'id'      => $idPermintaan,
            'catatan' => $catatan,
            'error'   => 'Alasan penolakan maksimal 300 karakter.',
        ];
        header('Location: ' . $redirectUrl);
        exit;
    }
}

// 4. Transaksi & eksekusi keputusan manager
try {
    $pdo->beginTransaction();

    // Kunci baris permintaan tukar shift
    $stTs = $pdo->prepare("
        SELECT id, pemohon_id, rekan_id, jadwal_pemohon, jadwal_rekan, status
        FROM tukar_shift
        WHERE id = :id
        FOR UPDATE
    ");
    $stTs->execute(['id' => $idPermintaan]);
    $ts = $stTs->fetch(PDO::FETCH_ASSOC);

    if (!$ts || $ts['status'] !== 'menunggu_manager') {
        $pdo->rollBack();
        $_SESSION['flash_errors'] = ($ts && $ts['status'] === 'kedaluwarsa')
            ? ['Permintaan tukar shift sudah kedaluwarsa karena tanggal shift telah tiba.']
            : ['Permintaan tukar shift sudah diproses atau belum disetujui rekan.'];
        header('Location: ' . $redirectUrl);
        exit;
    }

    if ($aksi === 'setuju') {
        $jpId      = (int) $ts['jadwal_pemohon'];
        $jrId      = (int) $ts['jadwal_rekan'];
        $pemohonId = (int) $ts['pemohon_id'];
        $rekanId   = (int) $ts['rekan_id'];

        // Sinkronkan keputusan tukar dengan pengajuan izin/cuti kedua pegawai.
        $stLockUsers = $pdo->prepare("
            SELECT id FROM users
            WHERE id IN (:u1, :u2)
            ORDER BY id ASC
            FOR UPDATE
        ");
        $stLockUsers->execute([
            'u1' => min($pemohonId, $rekanId),
            'u2' => max($pemohonId, $rekanId),
        ]);
        if (count($stLockUsers->fetchAll(PDO::FETCH_COLUMN)) !== 2) {
            $pdo->rollBack();
            $_SESSION['flash_errors'] = ['Salah satu pegawai tidak lagi tersedia.'];
            header('Location: ' . $redirectUrl);
            exit;
        }

        // Kunci kedua baris jadwal urut id ASC untuk mencegah deadlock
        $stLock = $pdo->prepare("
            SELECT id, user_id, shift_id, tanggal, status
            FROM jadwal
            WHERE id IN (:id1, :id2)
            ORDER BY id ASC
            FOR UPDATE
        ");
        $stLock->execute([
            'id1' => min($jpId, $jrId),
            'id2' => max($jpId, $jrId),
        ]);

        $jadwalMap = [];
        foreach ($stLock->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $jadwalMap[(int) $row['id']] = $row;
        }

        $jadwalPemohon = $jadwalMap[$jpId] ?? null;
        $jadwalRekan   = $jadwalMap[$jrId] ?? null;

        $errors       = [];
        $hariIni      = new DateTimeImmutable('today');
        $mulaiTanggal = $hariIni->modify('+1 day')->format('Y-m-d');

        if (!$jadwalPemohon || !$jadwalRekan) {
            $errors[] = 'Salah satu jadwal pada permintaan ini tidak ditemukan.';
        } else {
            if (
                (int) $jadwalPemohon['user_id'] !== $pemohonId
                || (int) $jadwalRekan['user_id'] !== $rekanId
            ) {
                $errors[] = 'Pemilik salah satu jadwal sudah berubah. Silakan tolak permintaan ini.';
            }

            // Pastikan kedua pegawai masih berstatus aktif dan masa kontraknya berlaku
            $stUsers = $pdo->prepare("
                SELECT id, role, status, kontrak_selesai, jabatan
                FROM users
                WHERE id IN (:u1, :u2)
            ");
            $stUsers->execute(['u1' => $pemohonId, 'u2' => $rekanId]);
            $userMap = [];
            foreach ($stUsers->fetchAll(PDO::FETCH_ASSOC) as $uRow) {
                $userMap[(int) $uRow['id']] = $uRow;
            }

            $uPemohon = $userMap[$pemohonId] ?? null;
            $uRekan   = $userMap[$rekanId] ?? null;

            if (
                !$uPemohon || $uPemohon['role'] !== 'pegawai' || $uPemohon['status'] !== 'aktif'
                || !$uRekan || $uRekan['role'] !== 'pegawai' || $uRekan['status'] !== 'aktif'
            ) {
                $errors[] = 'Salah satu pegawai sudah berstatus nonaktif. Silakan tolak permintaan ini.';
            } elseif (
                ($uPemohon['kontrak_selesai'] !== null && $jadwalRekan['tanggal'] > $uPemohon['kontrak_selesai'])
                || ($uRekan['kontrak_selesai'] !== null && $jadwalPemohon['tanggal'] > $uRekan['kontrak_selesai'])
            ) {
                $errors[] = 'Masa kontrak salah satu pegawai berakhir sebelum tanggal shift. Silakan tolak permintaan ini.';
            }

            if ($uPemohon && $uRekan) {
                $jabatanPemohon = trim((string) ($uPemohon['jabatan'] ?? ''));
                $jabatanRekan = trim((string) ($uRekan['jabatan'] ?? ''));
                $jabatanPemohonNormal = strtolower($jabatanPemohon);
                $jabatanRekanNormal = strtolower($jabatanRekan);
                if ($jabatanPemohonNormal === 'kitchen') $jabatanPemohonNormal = 'kitchen staff';
                if ($jabatanRekanNormal === 'kitchen') $jabatanRekanNormal = 'kitchen staff';

                if (
                    $jabatanPemohonNormal === ''
                    || $jabatanRekanNormal === ''
                    || $jabatanPemohonNormal !== $jabatanRekanNormal
                ) {
                    $errors[] = 'Jabatan kedua pegawai berbeda. Pertukaran shift tidak dapat disetujui.';
                }
            }

            $pemohonTerjadwal = ($jadwalPemohon['status'] === 'terjadwal' && $jadwalPemohon['shift_id'] !== null);
            $rekanTerjadwal   = ($jadwalRekan['status'] === 'terjadwal' && $jadwalRekan['shift_id'] !== null);

            if (!$pemohonTerjadwal || !$rekanTerjadwal) {
                $errors[] = 'Salah satu jadwal berstatus libur. Silakan tolak permintaan ini.';
            }

            if ($jadwalPemohon['tanggal'] !== $jadwalRekan['tanggal']) {
                $errors[] = 'Tanggal kedua jadwal tidak sama. Silakan tolak permintaan ini.';
            } elseif (
                $pemohonTerjadwal && $rekanTerjadwal
                && (int) $jadwalPemohon['shift_id'] === (int) $jadwalRekan['shift_id']
            ) {
                $errors[] = 'Jenis shift kedua jadwal sudah sama. Silakan tolak permintaan ini.';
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
                'u1' => $pemohonId,
                'u2' => $rekanId,
                'tanggal_a' => $jadwalPemohon['tanggal'],
                'tanggal_b' => $jadwalPemohon['tanggal'],
            ]);
            if ($stIzinAktif->fetchColumn()) {
                $errors[] = 'Salah satu pegawai memiliki pengajuan izin/cuti aktif pada tanggal shift. Silakan tolak permintaan tukar shift.';
            }

            if ($jadwalPemohon['tanggal'] < $mulaiTanggal || $jadwalRekan['tanggal'] < $mulaiTanggal) {
                $errors[] = 'Tanggal shift sudah hari ini atau terlewat (melewati batas H-1). Silakan tolak permintaan ini.';
            }

            // Pastikan belum ada data absensi pada kedua jadwal
            $stAbsen = $pdo->prepare("
                SELECT 1
                FROM absensi
                WHERE jadwal_id IN (:j1, :j2)
                LIMIT 1
            ");
            $stAbsen->execute(['j1' => $jpId, 'j2' => $jrId]);
            if ($stAbsen->fetchColumn()) {
                $errors[] = 'Salah satu jadwal sudah memiliki catatan absensi sehingga tidak dapat ditukar.';
            }
        }

        if (!empty($errors)) {
            $pdo->rollBack();
            $_SESSION['flash_errors'] = $errors;
            header('Location: ' . $redirectUrl);
            exit;
        }

        // Tunda pengecekan constraint UNIQUE (user_id, tanggal) sampai COMMIT
        $pdo->exec("SET CONSTRAINTS uq_jadwal_user_tanggal DEFERRED");

        // Tukar pemilik (user_id) antar kedua baris jadwal
        $stSwap = $pdo->prepare("UPDATE jadwal SET user_id = :uid WHERE id = :jid");
        $stSwap->execute(['uid' => $rekanId,   'jid' => $jpId]);
        $stSwap->execute(['uid' => $pemohonId, 'jid' => $jrId]);

        // Perbarui status pengajuan tukar shift
        $stUpdate = $pdo->prepare("
            UPDATE tukar_shift
            SET status = 'disetujui',
                diputuskan_oleh = :manager_id,
                waktu_diputuskan = CURRENT_TIMESTAMP
            WHERE id = :id
              AND status = 'menunggu_manager'
        ");
        $stUpdate->execute([
            'manager_id' => $idManager,
            'id'         => $idPermintaan,
        ]);

        if ($stUpdate->rowCount() !== 1) {
            $pdo->rollBack();
            $_SESSION['flash_errors'] = ['Permintaan tukar shift sudah diproses oleh manager lain.'];
            header('Location: ' . $redirectUrl);
            exit;
        }

        $pdo->commit();
        $_SESSION['flash_success'] = 'Pertukaran shift disetujui dan jadwal kedua pegawai telah diperbarui.';
        header('Location: ' . $redirectUrl);
        exit;
    }

    // Aksi: tolak oleh manager
    $stUpdate = $pdo->prepare("
        UPDATE tukar_shift
        SET status = 'ditolak_manager',
            catatan_penolakan = :catatan,
            diputuskan_oleh = :manager_id,
            waktu_diputuskan = CURRENT_TIMESTAMP
        WHERE id = :id
          AND status = 'menunggu_manager'
    ");
    $stUpdate->execute([
        'catatan'    => $catatan,
        'manager_id' => $idManager,
        'id'         => $idPermintaan,
    ]);

    if ($stUpdate->rowCount() !== 1) {
        $pdo->rollBack();
        $_SESSION['flash_errors'] = ['Permintaan tukar shift sudah diproses oleh manager lain.'];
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

    error_log('Gagal memproses keputusan manager tukar_shift: ' . $e->getMessage());
    $_SESSION['flash_errors'] = ['Terjadi gangguan pada server saat memproses keputusan. Silakan coba lagi.'];
    header('Location: ' . $redirectUrl);
    exit;
}
