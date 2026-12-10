<?php
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/Auth.php';
cek_roles(['pegawai', 'manager']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /pegawai/izin_cuti/');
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
$alasan = trim($_POST['alasan'] ?? '');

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
    $_SESSION['old_izin'] = $_POST;
    set_flash('danger', 'Tanggal tersebut sudah memiliki pengajuan aktif.');
    header('Location: /pegawai/izin_cuti/ajukan.php');
    exit;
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

$tahunMulai = (int) date('Y', strtotime($tanggalMulai));
$tahunSelesai = (int) date('Y', strtotime($tanggalSelesai));
$tahunIni = (int) date('Y');

if ($jenis === 'cuti') {
    $batasH7 = (new DateTimeImmutable('today'))->modify('+7 days')->format('Y-m-d');
    if ($tanggalMulai < $batasH7) {
        $_SESSION['old_izin'] = $_POST;
        set_flash('danger', 'Cuti harus diajukan minimal 7 hari sebelumnya.');
        header('Location: /pegawai/izin_cuti/ajukan.php');
        exit;
    }

    if ($tahunMulai !== $tahunIni || $tahunSelesai !== $tahunIni) {
        $_SESSION['old_izin'] = $_POST;
        set_flash('danger', 'Cuti hanya dapat diajukan untuk tahun ini.');
        header('Location: ' . $_SERVER['HTTP_REFERER']);
        exit;
    }
    if ($hariDiminta === 0) {
        $_SESSION['old_izin'] = $_POST;
        set_flash('danger', 'Tidak ada jadwal masuk pada tanggal cuti yang dipilih.');
        header('Location: ' . $_SERVER['HTTP_REFERER']);
        exit;
    }
    if ($jumlahCuti + $hariDiminta > 12) {
        $_SESSION['old_izin'] = $_POST;
        set_flash('danger', 'Sisa kuota cuti tidak mencukupi.');
        header('Location: ' . $_SERVER['HTTP_REFERER']);
        exit;
    }
}

// Cek apakah ada file yang diupload
if (isset($_FILES['lampiran']) && $_FILES['lampiran']['error'] !== UPLOAD_ERR_NO_FILE) {
    $file = $_FILES['lampiran'];

    // 1. Cek error bawaan PHP
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['old_izin'] = $_POST;
        // Pastikan fungsi set_flash sesuai dengan yang ada di Functions.php kamu
        set_flash('danger', 'Gagal mengunggah file (Kode error: ' . $file['error'] . ').');
        header('Location: ' . $_SERVER['HTTP_REFERER']);
        exit;
    }

    // 2. Validasi ukuran (maks 2MB)
    if ($file['size'] > 2 * 1024 * 1024) {
        $_SESSION['old_izin'] = $_POST;
        set_flash('danger', 'Ukuran foto/dokumen maksimal 2 MB.');
        header('Location: ' . $_SERVER['HTTP_REFERER']);
        exit;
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
        $_SESSION['old_izin'] = $_POST;
        set_flash('danger', 'Format file tidak didukung. Gunakan JPG, PNG, atau PDF.');
        header('Location: ' . $_SERVER['HTTP_REFERER']);
        exit;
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
        $_SESSION['old_izin'] = $_POST;
        set_flash('danger', 'Gagal memindahkan file ke folder server. Cek izin folder (permission).');
        header('Location: ' . $_SERVER['HTTP_REFERER']);
        exit;
    }
} elseif ($jenis === 'sakit') {
    $_SESSION['old_izin'] = $_POST;
    set_flash('danger', 'Pengajuan sakit wajib melampirkan surat dokter.');
    header('Location: ' . $_SERVER['HTTP_REFERER']);
    exit;
}

// 6. Simpan ke database (Sesuai struktur tabel izin_cuti)
try {
    $stmt = $pdo->prepare("
        INSERT INTO izin_cuti (user_id, jenis, tanggal_mulai, tanggal_selesai, alasan, lampiran, status_approval)
        VALUES (?, ?, ?, ?, ?, ?, 'menunggu')
    ");
    $stmt->execute([$idPegawai, $jenis, $tanggalMulai, $tanggalSelesai, $alasan, $namaFileSimpan]);

    set_flash('success', 'Pengajuan berhasil dikirim!');
    header('Location: ' . $_SERVER['HTTP_REFERER']);
    exit;
} catch (PDOException $e) {
    // Hapus file jika gagal insert ke database
    if ($namaFileSimpan && file_exists(__DIR__ . '/../../uploads/izin/' . $namaFileSimpan)) {
        unlink(__DIR__ . '/../../uploads/izin/' . $namaFileSimpan);
    }
    die('Database Error: ' . $e->getMessage());
}
