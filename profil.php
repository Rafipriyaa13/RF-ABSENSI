<?php
// profil.php  (di folder utama proyek)
// Halaman profil bersama: pegawai dan manager sama-sama bisa membuka, selalu menampilkan akun yang sedang login.
// Manager bisa membuka dari mode manager (profil.php) atau dari mode pegawai (profil.php?mode=pegawai).

// Bagian backend AWAL =======================
require_once __DIR__ . '/includes/Functions.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/Auth.php';

date_default_timezone_set('Asia/Jakarta');

// Wajib login. Peran pegawai dan manager sama-sama diizinkan.
$idPengguna = (int) ($_SESSION['user_id'] ?? 0);
$role       = $_SESSION['role'] ?? '';
if (!sudah_login() || $idPengguna <= 0 || !in_array($role, ['pegawai', 'manager'], true)) {
    header('Location: /auth/login.php');
    exit;
}

// Tampilan sidebar: pegawai selalu sidebar pegawai; manager mengikuti mode yang sedang dipakai
$modePegawai = $role === 'pegawai' || ($_GET['mode'] ?? '') === 'pegawai';

// Data diambil dari session, bukan dari URL, jadi tiap orang hanya bisa melihat profilnya sendiri
$st = $pdo->prepare("
    SELECT nama, kode_pegawai, email, jabatan, kontrak_mulai, kontrak_selesai, foto_profil
    FROM users WHERE id = ?
");
$st->execute([$idPengguna]);
$pegawai = $st->fetch() ?: [
    'nama' => 'Pengguna', 'kode_pegawai' => null, 'email' => null,
    'jabatan' => null, 'kontrak_mulai' => null, 'kontrak_selesai' => null, 'foto_profil' => null,
];

$_SESSION['foto_profil'] = $pegawai['foto_profil'];

if (empty($_SESSION['csrf_profil'])) {
    $_SESSION['csrf_profil'] = bin2hex(random_bytes(32));
}
$csrfProfil = $_SESSION['csrf_profil'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tokenKirim = $_POST['csrf_token'] ?? '';
    $aksiFoto = $_POST['aksi_foto'] ?? 'unggah';
    $folderFoto = __DIR__ . '/uploads/profil';
    $fotoLama = (string) ($pegawai['foto_profil'] ?? '');
    $polaNamaFoto = '/\Aprofil_' . $idPengguna . '_[a-f0-9]{32}\.(jpg|png|webp)\z/i';

    if (!is_string($tokenKirim) || !hash_equals($csrfProfil, $tokenKirim)) {
        set_flash('error', 'Permintaan tidak valid. Muat ulang halaman lalu coba lagi.');
    } elseif ($aksiFoto === 'hapus') {
        try {
            $hapus = $pdo->prepare('UPDATE users SET foto_profil = NULL WHERE id = ?');
            $hapus->execute([$idPengguna]);
            $_SESSION['foto_profil'] = null;

            if (preg_match($polaNamaFoto, $fotoLama)) {
                $pathFotoLama = $folderFoto . DIRECTORY_SEPARATOR . $fotoLama;
                if (is_file($pathFotoLama)) {
                    @unlink($pathFotoLama);
                }
            }
            set_flash('sukses', 'Foto profil berhasil dihapus.');
        } catch (PDOException $e) {
            error_log('Gagal menghapus foto profil: ' . $e->getMessage());
            set_flash('error', 'Foto profil gagal dihapus. Silakan coba lagi.');
        }
    } elseif ($aksiFoto !== 'unggah') {
        set_flash('error', 'Aksi foto profil tidak valid.');
    } elseif (
        !isset($_FILES['foto_profil'])
        || !is_array($_FILES['foto_profil'])
        || ($_FILES['foto_profil']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE
    ) {
        set_flash('error', 'Pilih foto terlebih dahulu.');
    } else {
        $fileFoto = $_FILES['foto_profil'];
        $errorUpload = (int) ($fileFoto['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($errorUpload !== UPLOAD_ERR_OK) {
            $pesanUpload = $errorUpload === UPLOAD_ERR_INI_SIZE || $errorUpload === UPLOAD_ERR_FORM_SIZE
                ? 'Ukuran foto maksimal 2 MB.'
                : 'Foto gagal diunggah. Silakan pilih ulang file.';
            set_flash('error', $pesanUpload);
        } elseif ((int) ($fileFoto['size'] ?? 0) > 2 * 1024 * 1024) {
            set_flash('error', 'Ukuran foto maksimal 2 MB.');
        } elseif (!is_string($fileFoto['tmp_name'] ?? null) || !is_uploaded_file($fileFoto['tmp_name'])) {
            set_flash('error', 'File foto yang diterima tidak valid.');
        } else {
            $tmpFoto = $fileFoto['tmp_name'];
            $tipeFoto = (new finfo(FILEINFO_MIME_TYPE))->file($tmpFoto);
            $ekstensiFoto = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ][$tipeFoto] ?? null;
            $infoFoto = @getimagesize($tmpFoto);
            $dimensiValid = is_array($infoFoto)
                && $infoFoto[0] > 0 && $infoFoto[1] > 0
                && $infoFoto[0] <= 6000 && $infoFoto[1] <= 6000
                && ($infoFoto[0] * $infoFoto[1]) <= 20000000;

            if (!$ekstensiFoto || !$dimensiValid) {
                set_flash('error', 'Format foto tidak valid. Gunakan JPG, PNG, atau WebP.');
            } else {
                if (!is_dir($folderFoto) && !mkdir($folderFoto, 0755, true) && !is_dir($folderFoto)) {
                    set_flash('error', 'Folder penyimpanan foto tidak dapat dibuat.');
                } else {
                    $namaFotoBaru = 'profil_' . $idPengguna . '_' . bin2hex(random_bytes(16)) . '.' . $ekstensiFoto;
                    $pathFotoBaru = $folderFoto . DIRECTORY_SEPARATOR . $namaFotoBaru;

                    if (!move_uploaded_file($tmpFoto, $pathFotoBaru)) {
                        set_flash('error', 'Foto gagal disimpan. Silakan coba lagi.');
                    } else {
                        try {
                            $simpanFoto = $pdo->prepare('UPDATE users SET foto_profil = ? WHERE id = ?');
                            $simpanFoto->execute([$namaFotoBaru, $idPengguna]);
                            $_SESSION['foto_profil'] = $namaFotoBaru;

                            if (preg_match($polaNamaFoto, $fotoLama)) {
                                $pathFotoLama = $folderFoto . DIRECTORY_SEPARATOR . $fotoLama;
                                if (is_file($pathFotoLama)) {
                                    @unlink($pathFotoLama);
                                }
                            }
                            set_flash('sukses', 'Foto profil berhasil diperbarui.');
                        } catch (PDOException $e) {
                            @unlink($pathFotoBaru);
                            error_log('Gagal menyimpan foto profil: ' . $e->getMessage());
                            set_flash('error', 'Foto profil gagal disimpan. Silakan coba lagi.');
                        }
                    }
                }
            }
        }
    }

    $urlProfil = '/profil.php' . ($modePegawai ? '?mode=pegawai' : '');
    header('Location: ' . $urlProfil);
    exit;
}

$flash   = get_flash();
$hariIni = new DateTimeImmutable('today');
$BULAN   = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

$baris = [
    'Jabatan'         => $pegawai['jabatan'] ?: '-',
    'Email Kerja'     => $pegawai['email'] ?: '-',
    'Kontrak Mulai'   => tgl_indo($pegawai['kontrak_mulai']) ?: '-',
    'Kontrak Selesai' => tgl_indo($pegawai['kontrak_selesai']) ?: '-',
];

$pageTitle    = 'Profil Saya';
$pageSubtitle = 'Informasi akun dan data pribadi';
$activeMenu   = 'profil';
if ($modePegawai) {
    $sidebarRole = 'pegawai';        // manager tidak mengisi ini, sehingga memakai sidebar manager
}
$topDate      = 'Hari ini: ' . $hariIni->format('j') . ' ' . $BULAN[(int)$hariIni->format('n')] . ' ' . $hariIni->format('Y');
$namaLogin    = $pegawai['nama'];
// Bagian backend AKHIR ======================

// Bagian halaman frontend ==================================
include __DIR__ . '/includes/Header.php';
?>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['tipe']) ?>"><?= e($flash['pesan']) ?></div>
<?php endif; ?>

<section class="pf-grid">
    <!-- Data pribadi -->
    <article class="card dcard">
        <h2>Data Pribadi</h2>
        <div class="pf-profile-head">
            <div class="pf-photo-line">
                <form id="formFotoProfil" class="pf-avatar-form" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfProfil) ?>">
                    <input type="hidden" name="aksi_foto" value="unggah">
                    <input class="pf-file-input" type="file" id="foto_profil" name="foto_profil" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required>
                    <label class="pf-avatar pf-avatar-edit" for="foto_profil" title="Pilih foto profil" aria-label="Pilih foto profil">
                        <span id="avatarPlaceholder" <?= !empty($pegawai['foto_profil']) ? 'hidden' : '' ?>>
                            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-6 8-6s8 2 8 6"/></svg>
                        </span>
                        <img id="avatarPreview" src="<?= !empty($pegawai['foto_profil']) ? '/profil_foto.php?v=' . rawurlencode((string) $pegawai['foto_profil']) : '' ?>" alt="Foto profil <?= e($pegawai['nama']) ?>" <?= empty($pegawai['foto_profil']) ? 'hidden' : '' ?>>
                        <span class="pf-avatar-edit-icon" aria-hidden="true">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4Z"/></svg>
                        </span>
                    </label>
                </form>
                <?php if (!empty($pegawai['foto_profil'])): ?>
                    <div class="pf-photo-side-actions">
                        <a class="btn-ghost" href="/profil_foto.php?v=<?= rawurlencode((string) $pegawai['foto_profil']) ?>" target="_blank" rel="noopener">Lihat Foto</a>
                        <form method="post" onsubmit="return confirm('Hapus foto profil?')">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfProfil) ?>">
                            <input type="hidden" name="aksi_foto" value="hapus">
                            <button type="submit" class="btn-ghost">Hapus Foto</button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
                <span id="fotoTerpilih" class="pf-photo-hint">Klik foto untuk mengubah | JPG, PNG, atau WebP · Maksimal 2 MB</span>
            <div class="pf-id pf-identity">
                <b><?= e($pegawai['nama']) ?></b>
                <small>NIP: <?= e($pegawai['kode_pegawai'] ?: '-') ?></small>
            </div>
        </div>
        <ul class="kv-list">
            <?php foreach ($baris as $label => $nilai): ?>
                <li><span><?= e($label) ?></span><b><?= e($nilai) ?></b></li>
            <?php endforeach; ?>
        </ul>
        <div class="pf-photo-footer">
            <button id="simpanFotoProfil" type="submit" class="btn" form="formFotoProfil" hidden>Simpan Foto</button>
        </div>
    </article>
</section>

<script>
(function () {
    var input = document.getElementById('foto_profil');
    var preview = document.getElementById('avatarPreview');
    var placeholder = document.getElementById('avatarPlaceholder');
    var selectedName = document.getElementById('fotoTerpilih');
    var saveButton = document.getElementById('simpanFotoProfil');
    var previewUrl = null;

    input?.addEventListener('change', function () {
        var file = input.files && input.files[0];
        if (!file) return;

        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = URL.createObjectURL(file);
        preview.src = previewUrl;
        preview.hidden = false;
        placeholder.hidden = true;
        selectedName.textContent = file.name;
        selectedName.classList.add('selected');
        saveButton.hidden = false;
    });
})();
</script>

<?php include __DIR__ . '/includes/Footer.php'; ?>
