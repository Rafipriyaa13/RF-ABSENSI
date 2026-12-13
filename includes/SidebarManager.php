<?php
$menu = [
    'dashboard'   => ['Dashboard',   '/manager/dashboard.php'],
    'kepegawaian' => ['Kepegawaian', '/manager/pegawai/index.php'],
    'jadwal'      => ['Jadwal',      '/manager/jadwal/index.php'],
    'tukar'       => ['Tukar Shift', '/manager/tukar_shift/index.php'],
    'absensi'     => ['Absensi',     '/manager/absensi/riwayat.php'],
    'izin'        => ['Izin / Cuti', '/manager/izin_cuti/index.php'],
    'laporan'     => ['Laporan',     '/manager/laporan/rekap.php'],
];
$namaLogin = $_SESSION['nama'] ?? 'Store Manager';
?>
<aside class="sidebar" id="sidebar">
    <div class="brand">
        <div class="logo"><img src="/assets/foto/image.png" alt="Logo"></div>
        <button class="nav-close" type="button" data-nav-toggle aria-label="Tutup menu">&times;</button>
    </div>
    <nav class="nav">
        <?php foreach ($menu as $key => [$label, $url]): ?>
            <a href="<?= $url ?>" class="<?= ($activeMenu ?? '') === $key ? 'active' : '' ?>"><?= $label ?></a>
        <?php endforeach; ?>
    </nav>
    <!-- Manager juga pegawai: pindah untuk melihat absen & jadwal pribadi -->
    <div class="mode-wrap">
        <a href="/pegawai/dashboard.php" class="mode-switch">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 7h13M16 3l4 4-4 4M17 17H4M8 13l-4 4 4 4"/></svg>
            <span><b>Mode Pegawai</b><small>Lihat absen &amp; jadwal pribadimu</small></span>
        </a>
    </div>
    <div class="me">
        <!-- Klik foto / nama untuk membuka halaman profil -->
        <a href="/profil.php" class="me-avatar" aria-label="Buka profil saya" tabindex="-1">
            <span class="avatar"><img src="/profil_foto.php" alt="" onerror="this.remove()"></span>
        </a>
        <div>
            <a href="/profil.php" class="me-name" title="Buka profil saya"><b><?= e($namaLogin) ?></b></a>
            <a href="/auth/logout.php">Keluar</a>
        </div>
    </div>
</aside>
<div class="overlay" data-nav-toggle></div>