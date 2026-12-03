<?php
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/Auth.php';
cek_roles(['pegawai', 'manager']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /pegawai/izin_cuti/');
    exit;
}

$idPegawai = (int)($_SESSION['user_id'] ?? -1);
if ($idPegawai <= 0) {
    header('Location: /auth/login.php');
    exit;
}
$jenis          = $_POST['jenis'] ?? '';
$tanggalMulai   = $_POST['tanggal_mulai'] ?? '';
$tanggalSelesai = $_POST['tanggal_selesai'] ?? '';
$alasan         = trim($_POST['alasan'] ?? '');

$namaFileSimpan = null;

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
    $finfo    = new finfo(FILEINFO_MIME_TYPE);
    $mimeAsli = $finfo->file($file['tmp_name']);
    $allowed  = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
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
    $ekstensi       = $allowed[$mimeAsli];
    $namaFileSimpan = 'izin_' . $idPegawai . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ekstensi;
    $tujuan         = $folderUpload . $namaFileSimpan;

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
