<?php
// manager/laporan/rekap.php  
// CSS ada di assets/css/style.css, JS ada di assets/js/app.js
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/Auth.php';
cek_role('manager');   // aktifkan setelah login selesai

$pageTitle    = 'Laporan';
$pageSubtitle = 'Rekapitulasi absensi bulanan';
$activeMenu   = 'laporan';
$topAction    = null;

$daftarJabatan = $pdo->query("
    SELECT DISTINCT jabatan 
    FROM users 
    WHERE jabatan IS NOT NULL AND jabatan != '' 
    ORDER BY jabatan ASC
")->fetchAll(PDO::FETCH_COLUMN);

// Menangkap input dari URL
$q       = trim($_GET['q'] ?? '');
$jabatan = $_GET['jabatan'] ?? '';
$bulanRaw   = $_GET['bulan'] ?? date('Y-m'); // Default bulan ini (YYYY-MM)

$bulan = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulanRaw) ? $bulanRaw : date('Y-m');

// QUERY SQL (Agregasi per Pegawai)
$akhirShiftSql = sql_akhir_shift('j', 's');
$sql = "
WITH input_bulan AS (
    SELECT TO_DATE(:bulan || '-01', 'YYYY-MM-DD') AS awal_bulan
), periode AS (
    SELECT awal_bulan, (awal_bulan + INTERVAL '1 month - 1 day')::date AS akhir_bulan
    FROM input_bulan
), baris_shift AS (
    SELECT j.user_id, a.check_in, a.status_kehadiran,
           ic.jenis AS jenis_izin, {$akhirShiftSql} AS shift_selesai
    FROM jadwal j
    JOIN shift s ON s.id = j.shift_id
    CROSS JOIN periode p
    LEFT JOIN absensi a ON a.jadwal_id = j.id
    LEFT JOIN LATERAL (
        SELECT i.jenis
        FROM izin_cuti i
        WHERE i.user_id = j.user_id AND i.status_approval = 'disetujui'
          AND j.tanggal BETWEEN i.tanggal_mulai AND i.tanggal_selesai
        ORDER BY i.id DESC
        LIMIT 1
    ) ic ON TRUE
    WHERE j.status = 'terjadwal'
      AND j.tanggal BETWEEN p.awal_bulan AND p.akhir_bulan
), rekap_absensi AS (
    SELECT user_id,
        COUNT(*) FILTER (
            WHERE (check_in <= CURRENT_TIMESTAMP OR shift_selesai <= CURRENT_TIMESTAMP)
              AND (check_in <= CURRENT_TIMESTAMP OR jenis_izin IS NULL)
        ) AS hari_kerja,
        COUNT(*) FILTER (WHERE check_in <= CURRENT_TIMESTAMP
            AND status_kehadiran IN ('tepat_waktu', 'terlambat')) AS hadir,
        COUNT(*) FILTER (WHERE check_in <= CURRENT_TIMESTAMP
            AND status_kehadiran = 'terlambat') AS terlambat,
        COUNT(*) FILTER (WHERE check_in IS NULL AND shift_selesai <= CURRENT_TIMESTAMP
            AND jenis_izin = 'cuti') AS cuti,
        COUNT(*) FILTER (WHERE check_in IS NULL AND shift_selesai <= CURRENT_TIMESTAMP
            AND jenis_izin = 'sakit') AS sakit,
        COUNT(*) FILTER (WHERE check_in IS NULL AND shift_selesai <= CURRENT_TIMESTAMP
            AND jenis_izin = 'izin') AS izin
    FROM baris_shift
    GROUP BY user_id
)
    SELECT 
        u.kode_pegawai AS kode, 
        u.nama, 
        u.jabatan,
        COALESCE(ra.hari_kerja, 0) AS hari_kerja,
        COALESCE(ra.hadir, 0) AS hadir,
        COALESCE(ra.terlambat, 0) AS terlambat,
        COALESCE(ra.cuti, 0) AS cuti,
        COALESCE(ra.sakit, 0) AS sakit,
        COALESCE(ra.izin, 0) AS izin
    FROM users u
    LEFT JOIN rekap_absensi ra ON ra.user_id = u.id
    WHERE u.status = 'aktif'
";

$where = [];
$params = [':bulan' => $bulan];

// Filter Pencarian
if (!empty($q)) {
    $where[] = "(u.nama ILIKE :q OR u.kode_pegawai ILIKE :q)";
    $params[':q'] = "%$q%";
}

// Filter Jabatan
if (!empty($jabatan)) {
    $where[] = "u.jabatan = :jabatan";
    $params[':jabatan'] = $jabatan;
}

if (count($where) > 0) {
    $sql .= " AND " . implode(" AND ", $where);
}

$sql .= " ORDER BY u.kode_pegawai ASC";

// EKSEKUSI QUERY
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$raw_data = $stmt->fetchAll();

// Hitung Alfa dan Persentase
$rekap = [];
$total_terlambat = 0;
$total_cuti = 0;
$total_sakit = 0;
$total_izin = 0;
$total_alfa = 0;
$total_persen = 0;
$pegawai_terjadwal = 0;

foreach ($raw_data as $row) {
    $hadir     = (int)$row['hadir'];
    $cuti      = (int)$row['cuti'];
    $sakit     = (int)$row['sakit'];
    $izin      = (int)$row['izin'];
    $hariKerja = (int)$row['hari_kerja'];
    
    // Hitung Alfa
    $alfa = max(0, $hariKerja - $hadir);
    
    // Hitung Persentase Kehadiran
    $persen = $hariKerja > 0 ? round(($hadir / $hariKerja) * 100) : null;
    
    // Level warna progress bar
    $level = $persen === null ? '' : ($persen >= 90 ? 'tinggi' : ($persen >= 75 ? 'sedang' : 'rendah'));

    $rekap[] = [
        'kode' => $row['kode'],
        'nama' => $row['nama'],
        'jabatan' => $row['jabatan'],
        'hari_kerja' => $hariKerja,
        'hadir' => $hadir,
        'terlambat' => (int)$row['terlambat'],
        'cuti' => $cuti,
        'sakit' => $sakit,
        'izin' => $izin,
        'alfa' => $alfa,
        'persen' => $persen,
        'level' => $level
    ];

    // Akumulasi untuk kartu statistik di atas
    $total_terlambat += (int)$row['terlambat'];
    $total_cuti += $cuti;
    $total_sakit += $sakit;
    $total_izin += $izin;
    $total_alfa += $alfa;

    if ($hariKerja > 0) {
        $total_persen += $persen;
        $pegawai_terjadwal++;
    }
}

$rata_rata = $pegawai_terjadwal > 0 ? round($total_persen / $pegawai_terjadwal) : 0;
$totalHariIzin = $total_cuti + $total_sakit + $total_izin;
$namaBulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$labelBulan = ($namaBulan[(int)substr($bulan, 5, 2)] ?? '') . ' ' . substr($bulan, 0, 4);

include __DIR__ . '/../../includes/Header.php';
?>

<!-- KARTU STATISTIK -->
<section class="stats">
    <article class="card stat">
        <span class="stat-label">Rata-rata Kehadiran</span>
        <p class="stat-value"><?= $rata_rata ?>%</p>
    </article>
    <article class="card stat">
        <span class="stat-label">Total Terlambat</span>
        <p class="stat-value"><?= $total_terlambat ?> <small>Kali</small></p>
    </article>
    <article class="card stat">
        <span class="stat-label">Total Cuti, Sakit, dan Izin</span>
        <p class="stat-value"><?= $totalHariIzin ?> <small>Hari</small></p>
    </article>
    <article class="card stat">
        <span class="stat-label">Total Alfa</span>
        <p class="stat-value"><?= $total_alfa ?> <small>Hari</small></p>
    </article>
</section>

<section class="card panel" id="rekap-panel">
    <h2>Rekapitulasi Absensi</h2>

    <form method="GET" action="" class="filter-bar" id="rekap-form">
        <input type="search" name="q" id="rekap-q" placeholder="Cari nama atau ID pegawai..." 
               value="<?= e($q) ?>" autocomplete="off">

        <select name="jabatan" id="rekap-jabatan">
            <option value="">Semua Jabatan</option>
            <?php foreach ($daftarJabatan as $j): ?>
                <option value="<?= e($j) ?>" <?= $jabatan === $j ? 'selected' : '' ?>>
                    <?= e($j) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <input type="month" name="bulan" id="rekap-bulan" value="<?= e($bulan) ?>">

        <?php if (!empty($q) || !empty($jabatan) || $bulan !== date('Y-m')): ?>
            <a href="rekap.php" class="btn-reset" style="display:inline-flex; align-items:center; text-decoration:none;">Reset</a>
        <?php endif; ?>
    </form>

    <!-- Info text tanpa tombol cetak -->
    <p class="filter-info" style="padding-bottom: 14px;">
        Rekap <strong><?= e($labelBulan) ?></strong> &middot; <strong><?= count($rekap) ?></strong> pegawai
    </p>

    <div class="table-wrap">
        <table class="table cards rekap-table">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama</th>
                    <th>Jabatan</th>
                    <th class="num">Hadir</th>
                    <th class="num">Terlambat</th>
                    <th class="num">Cuti</th>
                    <th class="num">Sakit</th>
                    <th class="num">Izin</th>
                    <th class="num">Alfa</th>
                    <th>Kehadiran</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rekap) > 0): ?>
                    <?php foreach ($rekap as $r): ?>
                        <tr class="rk-row">
                            <td data-label="Kode" class="strong c-kode"><?= e($r['kode']) ?></td>
                            <td data-label="Nama" class="c-nama"><?= e($r['nama']) ?></td>
                            <td data-label="Jabatan" class="c-jabatan"><?= e($r['jabatan']) ?></td>
                            <td data-label="Hadir" class="num c-hadir"><?= $r['hadir'] ?></td>
                            <td data-label="Terlambat" class="num c-telat"><?= $r['terlambat'] ?></td>
                            <td data-label="Cuti" class="num c-cuti"><?= $r['cuti'] ?></td>
                            <td data-label="Sakit" class="num c-sakit"><?= $r['sakit'] ?></td>
                            <td data-label="Izin" class="num c-izin"><?= $r['izin'] ?></td>
                            <td data-label="Alfa" class="num c-alfa <?= $r['alfa'] > 0 ? 'warn' : '' ?>"><?= $r['alfa'] ?></td>
                            <td data-label="Kehadiran" class="c-bar">
                                <?php if ($r['hari_kerja'] > 0): ?>
                                    <div class="bar-wrap">
                                        <div class="bar">
                                            <span class="bar-<?= e($r['level']) ?>" style="width:<?= (int)$r['persen'] ?>%"></span>
                                        </div>
                                        <b><?= (int)$r['persen'] ?>%</b>
                                    </div>
                                <?php else: ?>
                                    &ndash;
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="10" class="empty" style="text-align: center;">Tidak ada data rekap yang sesuai.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <p class="filter-info" role="note" style="padding: 12px 20px 16px;">
        <strong>Catatan:</strong> Persentase kehadiran dihitung dari hari kerja yang sudah berjalan. Hari cuti, sakit, atau izin yang disetujui tidak ikut dihitung. Alfa = tidak masuk tanpa absen dan tanpa izin atau cuti yang disetujui.
    </p>
</section>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('rekap-form');
        const searchInput = document.getElementById('rekap-q');

        // Kembalikan fokus & posisi kursor setelah page reload
        if (searchInput && searchInput.value.trim() !== '') {
            searchInput.focus();
            const len = searchInput.value.length;
            searchInput.setSelectionRange(len, len);
        }
        
        document.getElementById('rekap-jabatan').addEventListener('change', () => form.submit());
        document.getElementById('rekap-bulan').addEventListener('change', () => form.submit());
        
        let timer;
        searchInput.addEventListener('input', function() {
            clearTimeout(timer);
            timer = setTimeout(() => { form.submit(); }, 600); 
        });
    });
</script>


<?php include __DIR__ . '/../../includes/Footer.php'; ?>
