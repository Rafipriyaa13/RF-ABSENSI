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
    SELECT nama, kode_pegawai, email, jabatan, kontrak_mulai, kontrak_selesai
    FROM users WHERE id = ?
");
$st->execute([$idPengguna]);
$pegawai = $st->fetch() ?: [
    'nama' => 'Pengguna', 'kode_pegawai' => null, 'email' => null,
    'jabatan' => null, 'kontrak_mulai' => null, 'kontrak_selesai' => null,
];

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
        <div class="pf-id">
            <div class="pf-avatar" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-6 8-6s8 2 8 6"/></svg>
            </div>
            <div>
                <b><?= e($pegawai['nama']) ?></b>
                <small>NIP: <?= e($pegawai['kode_pegawai'] ?: '-') ?></small>
            </div>
        </div>
        <ul class="kv-list">
            <?php foreach ($baris as $label => $nilai): ?>
                <li><span><?= e($label) ?></span><b><?= e($nilai) ?></b></li>
            <?php endforeach; ?>
        </ul>
    </article>
</section>

<?php include __DIR__ . '/includes/Footer.php'; ?>