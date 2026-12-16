<?php
// manager/absensi/index.php
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../config/database.php';
cek_role('manager');


$pageTitle    = 'Absensi Pegawai';
$pageSubtitle = 'Terminal absensi RFID & monitoring kehadiran hari ini';
$activeMenu   = 'absensi';

$hariIni = date('Y-m-d');

// Ambil log absensi hari ini melalui join tabel jadwal & shift
$stmt = $pdo->prepare("
    SELECT a.id, a.check_in, a.check_out, a.status_kehadiran, a.alasan_pulang_awal, j.tanggal,
           u.kode_pegawai, u.nama, u.jabatan,
           s.nama_shift, s.jam_mulai, s.jam_selesai
    FROM absensi a
    JOIN users u ON a.user_id = u.id
    JOIN jadwal j ON a.jadwal_id = j.id
    JOIN shift s ON j.shift_id = s.id
    WHERE j.tanggal = ? OR a.check_out::date = ?
       OR (j.tanggal = ? AND s.jam_selesai <= s.jam_mulai AND a.check_out IS NULL)
    ORDER BY GREATEST(a.check_in, a.check_out) DESC
");
$stmt->execute([$hariIni, $hariIni, date('Y-m-d', strtotime('-1 day'))]);
$daftarAbsen = $stmt->fetchAll();

include __DIR__ . '/../../includes/Header.php';
?>

<!-- Pintasan Terminal Absensi ala Talenta -->
<div class="grid2">
    <a href="/manager/absensi/clock_in.php" class="card" style="padding:22px;display:flex;align-items:center;justify-content:space-between;border:1px solid #d1d5db;">
        <div>
            <b style="font-size:16px;display:block;color:#166534;">Terminal Clock In →</b>
            <small style="color:#6b7280;">Buka layar pemindaian RFID untuk absen masuk pegawai</small>
        </div>
        <span class="badge hadir">Masuk</span>
    </a>

    <a href="/manager/absensi/clock_out.php" class="card" style="padding:22px;display:flex;align-items:center;justify-content:space-between;border:1px solid #d1d5db;">
        <div>
            <b style="font-size:16px;display:block;color:#dc2626;">Terminal Clock Out →</b>
            <small style="color:#6b7280;">Buka layar pemindaian RFID untuk absen pulang pegawai</small>
        </div>
        <span class="badge" style="background:#fee2e2;border-color:#fecaca;color:#991b1b;">Pulang</span>
    </a>
</div>

<!-- Tabel Kehadiran Hari Ini -->
<div class="card panel">
    <div class="panel-head">
        <h2>Log Kehadiran Hari Ini (<?= date('d M Y') ?>)</h2>
    </div>
    <div class="table-wrap">
        <table class="table cards">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama Pegawai</th>
                    <th>Shift</th>
                    <th>Jam Masuk</th>
                    <th>Jam Keluar</th>
                    <th>Status</th>
                    <th>Alasan Pulang Awal</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftarAbsen)): ?>
                    <tr><td colspan="7" class="empty">Belum ada pegawai yang melakukan absensi hari ini.</td></tr>
                <?php else: ?>
                    <?php foreach ($daftarAbsen as $row): ?>
                        <?php
                            $isTepat  = $row['status_kehadiran'] === 'tepat_waktu';
                            $badgeCls = $isTepat ? 'hadir' : 'terlambat';
                            $labelSts = $isTepat ? 'Tepat Waktu' : 'Terlambat';
                            $pulangAwal = false;
                            if ($row['check_out']) {
                                [, $akhirShift] = jendela_shift($row['tanggal'], $row['jam_mulai'], $row['jam_selesai']);
                                $pulangAwal = new DateTimeImmutable($row['check_out']) < $akhirShift;
                            }
                        ?>
                        <tr>
                            <td data-label="Kode" class="strong"><?= e($row['kode_pegawai']) ?></td>
                            <td data-label="Nama Pegawai"><?= e($row['nama']) ?></td>
                            <td data-label="Shift"><?= e($row['nama_shift']) ?></td>
                            <td data-label="Jam Masuk"><?= $row['check_in'] ? date('H:i', strtotime($row['check_in'])) . ' ' . e(label_zona_waktu()) : '-' ?></td>
                            <td data-label="Jam Keluar"><?= $row['check_out'] ? date('H:i', strtotime($row['check_out'])) . ' ' . e(label_zona_waktu()) : '-' ?></td>
                            <td data-label="Status">
                                <span class="badge <?= $badgeCls ?>"><?= $labelSts ?></span>
                                <?php if ($pulangAwal): ?>
                                    <span class="badge pulang-lebih-awal">Pulang Lebih Awal</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Alasan Pulang Awal">
                                <?= $pulangAwal ? e($row['alasan_pulang_awal'] ?: '-') : '-' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../../includes/Footer.php'; ?>