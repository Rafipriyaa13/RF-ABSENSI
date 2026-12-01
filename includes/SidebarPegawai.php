<?php
$menu = [
    'dashboard' => ['Dashboard',       '/pegawai/dashboard.php'],
    'absensi'   => ['Absensi Pegawai', '/pegawai/absensi.php'],
    'jadwal'    => ['Jadwal Shift',    '/pegawai/jadwal.php'],
    'tukar'     => ['Tukar Shift',     '/pegawai/tukar_shift/ajukan.php'],
    'ajukan'    => ['Izin Cuti',       '/pegawai/izin_cuti/ajukan.php'],
];

// Manager di mode pegawai: menu yang butuh persetujuan manager disembunyikan
if (($_SESSION['role'] ?? '') === 'manager') {
    unset($menu['tukar'], $menu['ajukan']);
}
// $namaLogin bisa diisi oleh halaman; jika tidak, ambil dari session.
$namaLogin = $namaLogin ?? ($_SESSION['nama'] ?? 'Pegawai');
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
    <?php if (($_SESSION['role'] ?? '') === 'manager'): ?>
        <!-- Akun manager yang sedang memakai mode pegawai -->
        <div class="mode-wrap">
            <a href="/manager/dashboard.php" class="mode-switch">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 7h13M16 3l4 4-4 4M17 17H4M8 13l-4 4 4 4"/></svg>
                <span><b>Halaman Manager</b><small>Kembali ke dashboard manager</small></span>
            </a>
        </div>
    <?php endif; ?>
    <div class="me">
        <!-- Klik foto / nama untuk membuka halaman profil -->
        <a href="/pegawai/profil.php" class="me-avatar" aria-label="Buka profil saya" tabindex="-1">
            <span class="avatar"></span>
        </a>
        <div>
            <a href="/pegawai/profil.php" class="me-name" title="Buka profil saya"><b><?= e($namaLogin) ?></b></a>
            <a href="/auth/logout.php">Keluar</a>
        </div>
    </div>
</aside>
<div class="overlay" data-nav-toggle></div>