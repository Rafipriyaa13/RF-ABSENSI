<?php
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/Auth.php';
cek_role('pegawai');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /pegawai/izin_cuti/ajukan.php');
    exit;
}

$idPegawai = (int) ($_SESSION['user_id'] ?? -1);
if ($idPegawai <= 0) {
    header('Location: /auth/login.php');
    exit;
}
$jenis = $_POST['jenis'] ?? '';
$tanggalMulai = $_POST['tanggal_mulai'] ?? '';
$tanggalSelesai = $_POST['tanggal_selesai'] ?? '';
$alasanInput = $_POST['alasan'] ?? '';
$alasan = is_string($alasanInput) ? trim($alasanInput) : '';

$namaFileSimpan = null;

// Validasi input tanggal dan jenis
if (!is_string($jenis) || !in_array($jenis, ['izin', 'sakit', 'cuti'], true)) {
    $_SESSION['old_izin'] = $_POST;
    set_flash('danger', 'Jenis pengajuan tidak valid.');
    header('Location: /pegawai/izin_cuti/ajukan.php');
    exit;
}

if (!is_string($tanggalMulai) || !is_string($tanggalSelesai)) {
    $_SESSION['old_izin'] = $_POST;
    set_flash('danger', 'Tanggal pengajuan tidak valid.');
    header('Location: /pegawai/izin_cuti/ajukan.php');
    exit;
}

$mulai = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggalMulai);
$selesai = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggalSelesai);

if (
    !$mulai || !$selesai
    || $mulai->format('Y-m-d') !== $tanggalMulai
    || $selesai->format('Y-m-d') !== $tanggalSelesai
    || $selesai < $mulai
) {
    $_SESSION['old_izin'] = $_POST;
    set_flash('danger', 'Tanggal tidak valid atau tanggal selesai sebelum tanggal mulai.');
    header('Location: /pegawai/izin_cuti/ajukan.php');
    exit;
}

$panjangAlasan = preg_match_all('/./us', $alasan);
if ($alasan === '' || $panjangAlasan === false || $panjangAlasan > 500) {
    $_SESSION['old_izin'] = [
        'jenis' => $jenis,
        'tanggal_mulai' => $tanggalMulai,
        'tanggal_selesai' => $tanggalSelesai,
        'alasan' => $alasan,
    ];
    set_flash('danger', 'Alasan wajib diisi dan maksimal 500 karakter.');
    header('Location: /pegawai/izin_cuti/ajukan.php');
    exit;
}

// Izin dan sakit boleh diajukan pada hari H, tetapi tidak untuk tanggal lampau.
if (in_array($jenis, ['izin', 'sakit'], true) && $mulai < new DateTimeImmutable('today')) {
    $_SESSION['old_izin'] = $_POST;
    set_flash('danger', 'Izin atau sakit tidak dapat diajukan untuk tanggal yang sudah lewat.');
    header('Location: /pegawai/izin_cuti/ajukan.php');
    exit;
}

$oldForm = [
    'jenis' => $jenis,
    'tanggal_mulai' => $tanggalMulai,
    'tanggal_selesai' => $tanggalSelesai,
    'alasan' => $alasan,
];
$gagalPengajuan = function (string $pesan) use ($pdo, $oldForm): void {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['old_izin'] = $oldForm;
    set_flash('danger', $pesan);
    header('Location: /pegawai/izin_cuti/ajukan.php');
    exit;
};

// Serialisasi perubahan izin/cuti dengan perubahan jadwal dan pengajuan tukar shift.
try {
    $pdo->beginTransaction();
    $stKunciPegawai = $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
    $stKunciPegawai->execute([$idPegawai]);
    if (!$stKunciPegawai->fetchColumn()) {
        $gagalPengajuan('Akun pegawai tidak ditemukan.');
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Gagal mengunci pengajuan izin/cuti: ' . $e->getMessage());
    set_flash('danger', 'Pengajuan gagal diproses. Silakan coba lagi.');
    header('Location: /pegawai/izin_cuti/ajukan.php');
    exit;
}

// Pengecekan untuk pengajuan tidak boleh duplikat ditanggal sama
$st = $pdo->prepare("
    SELECT 1
    FROM izin_cuti
    WHERE user_id = ?
      AND status_approval IN ('menunggu', 'disetujui')
      AND tanggal_mulai <= ?
      AND tanggal_selesai >= ?
    LIMIT 1
");
$st->execute([$idPegawai, $tanggalSelesai, $tanggalMulai]);

if ($st->fetchColumn()) {
    $gagalPengajuan('Tanggal tersebut sudah memiliki pengajuan aktif.');
}

// Izin/sakit untuk hari ini tidak boleh diajukan setelah pegawai sudah clock-in.
// Jadwal menjadi tanggal acuan, jadi shift malam juga diperiksa pada tanggal jadwalnya.
if (in_array($jenis, ['izin', 'sakit'], true)) {
    $st = $pdo->prepare(<<<'SQL'
        SELECT 1
        FROM absensi a
        JOIN jadwal j ON j.id = a.jadwal_id
        WHERE a.user_id = ?
          AND a.check_in IS NOT NULL
          AND j.tanggal BETWEEN ? AND ?
        LIMIT 1
    SQL);
    $st->execute([$idPegawai, $tanggalMulai, $tanggalSelesai]);
    if ($st->fetchColumn()) {
        $gagalPengajuan('Izin atau sakit tidak dapat diajukan untuk tanggal yang sudah memiliki catatan clock-in.');
    }
}

// Jangan ajukan izin/cuti pada tanggal yang sedang terlibat dalam tukar shift aktif.
$st = $pdo->prepare("
    SELECT 1
    FROM tukar_shift ts
    JOIN jadwal jp ON jp.id = ts.jadwal_pemohon
    JOIN jadwal jr ON jr.id = ts.jadwal_rekan
    WHERE ts.status IN ('menunggu_rekan', 'menunggu_manager')
      AND ((jp.user_id = :user_id AND jp.tanggal > CURRENT_DATE AND jp.tanggal BETWEEN :mulai_a AND :selesai_a)
        OR (jr.user_id = :user_id AND jr.tanggal > CURRENT_DATE AND jr.tanggal BETWEEN :mulai_b AND :selesai_b))
    LIMIT 1
");
$st->execute([
    'user_id' => $idPegawai,
    'mulai_a' => $tanggalMulai,
    'selesai_a' => $tanggalSelesai,
    'mulai_b' => $tanggalMulai,
    'selesai_b' => $tanggalSelesai,
]);
if ($st->fetchColumn()) {
    $gagalPengajuan('Tanggal pengajuan sedang terlibat dalam tukar shift yang masih menunggu.');
}

// Pengecekan apakah kuota cuti mencukupi
$mulaiTahunIni = date('Y-01-01');
$mulaiTahunDepan = (date('Y') + 1) . '-01-01';
$st = $pdo->prepare("
    SELECT COUNT(DISTINCT j.tanggal)
    FROM jadwal j
    JOIN izin_cuti i
      ON i.user_id = j.user_id
     AND j.tanggal BETWEEN i.tanggal_mulai AND i.tanggal_selesai
    WHERE j.user_id = ?
      AND i.jenis = 'cuti'
      AND i.status_approval IN ('menunggu', 'disetujui')
      AND j.status = 'terjadwal'
      AND j.shift_id IS NOT NULL
      AND j.tanggal >= ?
      AND j.tanggal < ?
");
$st->execute([$idPegawai, $mulaiTahunIni, $mulaiTahunDepan]);
$jumlahCuti = $st->fetchColumn() ?: 0;

$st = $pdo->prepare("
    SELECT COUNT(*)
    FROM jadwal
    WHERE user_id = ?
      AND tanggal BETWEEN ? AND ?
      AND status = 'terjadwal'
      AND shift_id IS NOT NULL
");
$st->execute([$idPegawai, $tanggalMulai, $tanggalSelesai]);
$hariDiminta = (int) $st->fetchColumn();

if ($hariDiminta === 0) {
    $gagalPengajuan('Tanggal pengajuan harus mencakup setidaknya satu hari jadwal masuk.');
}

$tahunMulai = (int) date('Y', strtotime($tanggalMulai));
$tahunSelesai = (int) date('Y', strtotime($tanggalSelesai));
$tahunIni = (int) date('Y');

if ($jenis === 'cuti') {
    $batasH7 = (new DateTimeImmutable('today'))->modify('+7 days')->format('Y-m-d');
    if ($tanggalMulai < $batasH7) {
        $gagalPengajuan('Cuti harus diajukan minimal 7 hari sebelumnya.');
    }

    if ($tahunMulai !== $tahunIni || $tahunSelesai !== $tahunIni) {
        $gagalPengajuan('Cuti hanya dapat diajukan untuk tahun ini.');
    }
    if ($jumlahCuti + $hariDiminta > 12) {
        $gagalPengajuan('Sisa kuota cuti tidak mencukupi.');
    }
}

// Cek apakah ada file yang diupload
if (isset($_FILES['lampiran']) && $_FILES['lampiran']['error'] !== UPLOAD_ERR_NO_FILE) {
    $file = $_FILES['lampiran'];

    // 1. Cek error bawaan PHP
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $gagalPengajuan('Gagal mengunggah file (Kode error: ' . $file['error'] . ').');
    }

    // 2. Validasi ukuran (maks 2MB)
    if ($file['size'] > 2 * 1024 * 1024) {
        $gagalPengajuan('Ukuran foto/dokumen maksimal 2 MB.');
    }

    // 3. Validasi tipe MIME asli file (lebih aman daripada cek ekstensi saja)
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeAsli = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf'
    ];

    if (!isset($allowed[$mimeAsli])) {
        $gagalPengajuan('Format file tidak didukung. Gunakan JPG, PNG, atau PDF.');
    }

    // 4. Siapkan folder tujuan upload
    $folderUpload = __DIR__ . '/../../uploads/izin/';
    if (!is_dir($folderUpload)) {
        mkdir($folderUpload, 0755, true); // Buat folder otomatis jika belum ada
    }

    // 5. Buat nama file unik agar tidak saling menimpa
    $ekstensi = $allowed[$mimeAsli];
    $namaFileSimpan = 'izin_' . $idPegawai . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ekstensi;
    $tujuan = $folderUpload . $namaFileSimpan;

    if (!move_uploaded_file($file['tmp_name'], $tujuan)) {
        $gagalPengajuan('Gagal memindahkan file ke folder server. Cek izin folder (permission).');
    }
} elseif ($jenis === 'sakit') {
    $gagalPengajuan('Pengajuan sakit wajib melampirkan surat dokter.');
}

// 6. Simpan ke database (Sesuai struktur tabel izin_cuti)
try {
    $stmt = $pdo->prepare("
        INSERT INTO izin_cuti (user_id, jenis, tanggal_mulai, tanggal_selesai, alasan, lampiran, status_approval)
        VALUES (?, ?, ?, ?, ?, ?, 'menunggu')
    ");
    $stmt->execute([$idPegawai, $jenis, $tanggalMulai, $tanggalSelesai, $alasan, $namaFileSimpan]);
    $pdo->commit();

    set_flash('sukses', 'Pengajuan berhasil dikirim!');
    header('Location: /pegawai/izin_cuti/ajukan.php');
    exit;
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Gagal menyimpan pengajuan izin/cuti: ' . $e->getMessage());

    if ($namaFileSimpan && file_exists(__DIR__ . '/../../uploads/izin/' . $namaFileSimpan)) {
        unlink(__DIR__ . '/../../uploads/izin/' . $namaFileSimpan);
    }

    set_flash('danger', 'Pengajuan gagal disimpan. Silakan coba lagi.');
    header('Location: /pegawai/izin_cuti/ajukan.php');
    exit;
}
