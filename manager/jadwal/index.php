<?php
// Bagian backend AWAL =======================
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/Auth.php';
cek_role('manager');   // aktifkan setelah login selesai



const HARI  = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
const BULAN = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

/* ------------------ Helper tanggal ------------------ */

function senin_dari(?string $param): DateTimeImmutable
{
    $d = false;
    if ($param && preg_match('/^\d{4}-\d{2}-\d{2}$/', $param)) {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $param);
    }
    if (!$d) {
        $d = new DateTimeImmutable('today');
    }
    return $d->modify('monday this week');
}

function rentang_minggu(DateTimeImmutable $a): string
{
    $b  = $a->modify('+6 days');
    $ta = (int)$a->format('j');
    $tb = (int)$b->format('j');
    $ba = BULAN[(int)$a->format('n')];
    $bb = BULAN[(int)$b->format('n')];
    $ya = $a->format('Y');
    $yb = $b->format('Y');
    if ($ya !== $yb) return "$ta $ba $ya – $tb $bb $yb";
    if ($ba !== $bb) return "$ta $ba – $tb $bb $ya";
    return "$ta – $tb $bb $ya";
}

/* ------------------ Helper data ------------------ */

// Jadwal satu minggu → [id_pegawai => [0..6 => 'id_shift' | 'libur']]
// (id shift sengaja berupa string, agar cocok dengan value <option> dan JS)
function ambil_jadwal(PDO $pdo, DateTimeImmutable $senin): array
{
    $st = $pdo->prepare("
        SELECT user_id, shift_id, tanggal, status
        FROM jadwal
        WHERE tanggal BETWEEN ? AND ?
    ");
    $st->execute([$senin->format('Y-m-d'), $senin->modify('+6 days')->format('Y-m-d')]);

    $hasil = [];
    foreach ($st->fetchAll() as $r) {
        $hari = (int)$senin->diff(new DateTimeImmutable(substr($r['tanggal'], 0, 10)))->days;   // 0 = Senin
        if ($r['status'] === 'libur')    $nilai = 'libur';
        elseif ($r['shift_id'] !== null) $nilai = (string)$r['shift_id'];
        else                             continue;
        $hasil[(int)$r['user_id']][$hari] = $nilai;
    }
    return $hasil;
}

// Izin/cuti yang sudah disetujui pada minggu aktif → [id_pegawai => ['YYYY-MM-DD' => 'sakit'|'izin'|'cuti']]
function ambil_cuti(PDO $pdo, DateTimeImmutable $senin): array
{
    $minggu = $senin->modify('+6 days');

    $st = $pdo->prepare("
        SELECT user_id, jenis, tanggal_mulai, tanggal_selesai
        FROM izin_cuti
        WHERE status_approval = 'disetujui'
          AND tanggal_mulai <= ?
          AND tanggal_selesai >= ?
    ");
    $st->execute([$minggu->format('Y-m-d'), $senin->format('Y-m-d')]);

    $hasil = [];
    foreach ($st->fetchAll() as $r) {
        $mulai   = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string)$r['tanggal_mulai'], 0, 10));
        $selesai = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string)$r['tanggal_selesai'], 0, 10));
        if (!$mulai || !$selesai) continue;

        // Batasi iterasi hanya pada hari Senin–Minggu di minggu yang aktif
        $awal  = $mulai < $senin ? $senin : $mulai;
        $akhir = $selesai > $minggu ? $minggu : $selesai;
        $jenis = trim((string)($r['jenis'] ?? 'cuti')) ?: 'cuti';

        for ($d = $awal; $d <= $akhir; $d = $d->modify('+1 day')) {
            $hasil[(int)$r['user_id']][$d->format('Y-m-d')] = $jenis;
        }
    }

    return $hasil;
}

// Rentang izin/cuti yang masih menunggu keputusan, untuk mengunci jadwal terkait.
function ambil_izin_menunggu(PDO $pdo, DateTimeImmutable $senin): array
{
    $akhirMinggu = $senin->modify('+6 days');
    $st = $pdo->prepare("
        SELECT user_id, jenis, tanggal_mulai, tanggal_selesai
        FROM izin_cuti
        WHERE status_approval = 'menunggu'
          AND tanggal_mulai <= ?
          AND tanggal_selesai >= ?
    ");
    $st->execute([$akhirMinggu->format('Y-m-d'), $senin->format('Y-m-d')]);

    $hasil = [];
    foreach ($st->fetchAll() as $r) {
        $mulai = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string)$r['tanggal_mulai'], 0, 10));
        $selesai = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string)$r['tanggal_selesai'], 0, 10));
        if (!$mulai || !$selesai) continue;
        $awal = $mulai < $senin ? $senin : $mulai;
        $akhir = $selesai > $akhirMinggu ? $akhirMinggu : $selesai;
        for ($d = $awal; $d <= $akhir; $d = $d->modify('+1 day')) {
            $hasil[(int)$r['user_id']][$d->format('Y-m-d')] = $r['jenis'];
        }
    }
    return $hasil;
}

// Jadwal yang sudah memiliki absensi â†’ [id_pegawai => ['YYYY-MM-DD' => true]]
function ambil_absensi(PDO $pdo, DateTimeImmutable $senin): array
{
    $st = $pdo->prepare("
        SELECT j.user_id, j.tanggal
        FROM jadwal j
        JOIN absensi a ON a.jadwal_id = j.id
        WHERE j.tanggal BETWEEN ? AND ?
        GROUP BY j.user_id, j.tanggal
    ");
    $st->execute([$senin->format('Y-m-d'), $senin->modify('+6 days')->format('Y-m-d')]);

    $hasil = [];
    foreach ($st->fetchAll() as $r) {
        $hasil[(int) $r['user_id']][substr((string) $r['tanggal'], 0, 10)] = true;
    }

    return $hasil;
}

// Jadwal yang sedang terlibat dalam permintaan tukar aktif minggu ini.
function ambil_tukar_aktif(PDO $pdo, DateTimeImmutable $senin): array
{
    $st = $pdo->prepare("
        SELECT aktif.user_id, aktif.tanggal
        FROM (
            SELECT j.user_id, j.tanggal, ts.status
            FROM tukar_shift ts
            JOIN jadwal j ON j.id = ts.jadwal_pemohon
            UNION ALL
            SELECT j.user_id, j.tanggal, ts.status
            FROM tukar_shift ts
            JOIN jadwal j ON j.id = ts.jadwal_rekan
        ) aktif
        WHERE aktif.status IN ('menunggu_rekan', 'menunggu_manager')
          AND aktif.tanggal BETWEEN ? AND ?
          AND aktif.tanggal > CURRENT_DATE
    ");
    $st->execute([$senin->format('Y-m-d'), $senin->modify('+6 days')->format('Y-m-d')]);

    $hasil = [];
    foreach ($st->fetchAll() as $r) {
        $hasil[(int)$r['user_id']][substr((string)$r['tanggal'], 0, 10)] = true;
    }

    return $hasil;
}

/* ===================== PROSES SIMPAN (POST) =====================
 * Form: aksi=simpan, minggu=Y-m-d, jadwal[ID_PEGAWAI][HARI_0_6] = id_shift | 'libur' | ''
 * ('' = belum dijadwalkan → baris jadwal dihapus)
 * ================================================================ */
$errors = [];
$hariIni = (new DateTimeImmutable('today'))->format('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan') {
    $mingguPost = senin_dari($_POST['minggu'] ?? null);
    $sen = $mingguPost->format('Y-m-d');

    // 1) Tolak minggu yang sudah lewat
    if ($sen < senin_dari(null)->format('Y-m-d')) {
        $errors[] = 'Jadwal minggu yang sudah lewat tidak bisa diubah.';
    }

    // Kunci pegawai sebelum membaca permintaan aktif agar pengajuan baru/approval
    // tidak masuk di tengah proses perubahan jadwal.
    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $pdo->query("SELECT id FROM users WHERE status = 'aktif' ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Jadwal gagal diproses. Silakan coba lagi.';
            error_log('kunci jadwal gagal [' . $ex->getCode() . ']: ' . $ex->getMessage());
        }
    }

    // 2) Data pembanding dari database (jangan percaya kiriman form)
    $idPegawai = array_map('intval', $pdo->query("SELECT id FROM users WHERE status = 'aktif'")->fetchAll(PDO::FETCH_COLUMN));
    $idShift   = array_map('intval', $pdo->query("SELECT id FROM shift")->fetchAll(PDO::FETCH_COLUMN));
    $namaShiftPost = $pdo->query("SELECT id, nama_shift FROM shift ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);
    $jabatanPost = $pdo->query("SELECT id, jabatan FROM users WHERE status = 'aktif'")->fetchAll(PDO::FETCH_KEY_PAIR);
    $kontrakPost = $pdo->query("SELECT id, kontrak_selesai FROM users WHERE status = 'aktif'")->fetchAll(PDO::FETCH_KEY_PAIR);
    $jamMulaiShiftPost = $pdo->query("SELECT id, jam_mulai FROM shift")->fetchAll(PDO::FETCH_KEY_PAIR);
    $jadwalSebelumnya = ambil_jadwal($pdo, $mingguPost);
    $cutiPost  = ambil_cuti($pdo, $mingguPost);
    $izinMenungguPost = ambil_izin_menunggu($pdo, $mingguPost);
    $absensiPost = ambil_absensi($pdo, $mingguPost);
    $tukarAktifPost = ambil_tukar_aktif($pdo, $mingguPost);

    // 3) Periksa tiap sel
    $simpan = [];   // [user_id, shift_id|null, tanggal, status]
    $hapus  = [];   // [user_id, tanggal]

    if (!$errors) {
        $kiriman = $_POST['jadwal'] ?? [];
        if (!is_array($kiriman)) {
            $errors[] = 'Data jadwal tidak valid.';
        } else {
            foreach ($kiriman as $pid => $perHari) {
                $pid = (int)$pid;
                if (!in_array($pid, $idPegawai, true) || !is_array($perHari)) continue;

                foreach ($perHari as $h => $nilai) {
                    if (!ctype_digit((string)$h) || (int)$h > 6 || !is_string($nilai)) {
                        $errors[] = 'Data jadwal tidak valid.';
                        break 2;
                    }
                    $tgl = $mingguPost->modify('+' . (int)$h . ' days')->format('Y-m-d');
                    if ($tgl < $hariIni) {
                        $errors[] = 'Jadwal pada tanggal yang sudah lewat tidak bisa diubah.';
                        break 2;
                    }
                    if ($tgl === $hariIni) {
                        $nilaiSebelumnya = $jadwalSebelumnya[$pid][(int)$h] ?? '';
                        $shiftLamaBerjalan = ctype_digit((string)$nilaiSebelumnya)
                            && isset($jamMulaiShiftPost[(int)$nilaiSebelumnya])
                            && new DateTimeImmutable($hariIni . ' ' . $jamMulaiShiftPost[(int)$nilaiSebelumnya]) <= new DateTimeImmutable('now');
                        $nilaiDiminta = trim($nilai);
                        $shiftBaruSudahMulai = ctype_digit($nilaiDiminta)
                            && isset($jamMulaiShiftPost[(int)$nilaiDiminta])
                            && new DateTimeImmutable($hariIni . ' ' . $jamMulaiShiftPost[(int)$nilaiDiminta]) <= new DateTimeImmutable('now');
                        if ($shiftLamaBerjalan || $shiftBaruSudahMulai) {
                            $errors[] = 'Jadwal hari ini tidak bisa diubah setelah shift mulai.';
                            break 2;
                        }
                    }
                    if (isset($absensiPost[$pid][$tgl])) {
                        $errors[] = 'Jadwal yang sudah memiliki catatan absensi tidak bisa diubah.';
                        break 2;
                    }
                    if (isset($tukarAktifPost[$pid][$tgl])) {
                        $errors[] = 'Jadwal sedang diajukan untuk tukar shift, jadi tidak bisa diubah.';
                        break 2;
                    }
                    if (isset($izinMenungguPost[$pid][$tgl])) {
                        $errors[] = 'Jadwal sedang terkait pengajuan izin/cuti yang menunggu, jadi tidak bisa diubah.';
                        break 2;
                    }
                    if (isset($cutiPost[$pid][$tgl])) continue;   // sel cuti tidak disentuh

                    $nilai = trim($nilai);
                    if ($nilai === '') {
                        $hapus[] = [$pid, $tgl];
                    } elseif ($nilai === 'libur') {
                        $simpan[] = [$pid, null, $tgl, 'libur'];
                    } elseif (ctype_digit($nilai) && in_array((int)$nilai, $idShift, true)) {
                        $kontrakSelesai = $kontrakPost[$pid] ?? null;
                        if ($kontrakSelesai !== null && $tgl > $kontrakSelesai) {
                            $errors[] = 'Pegawai tidak dapat dijadwalkan setelah masa kontraknya berakhir.';
                            break 2;
                        }
                        $simpan[] = [$pid, (int)$nilai, $tgl, 'terjadwal'];
                    } else {
                        $errors[] = 'Data jadwal tidak valid.';
                        break 2;
                    }
                }
            }
        }
    }

    // 3b) Pastikan komposisi minimum terpenuhi pada setiap shift yang belum lewat.
    // Jadwal yang sudah memiliki absensi dan cuti disetujui tetap dihitung sesuai kondisi aktual.
    if (!$errors) {
        $proyeksi = ambil_jadwal($pdo, $mingguPost);
        foreach ($simpan as [$pid, $sid, $tgl, $status]) {
            $hari = (int)$mingguPost->diff(new DateTimeImmutable($tgl))->days;
            $proyeksi[$pid][$hari] = $status === 'libur' ? 'libur' : (string)$sid;
        }
        foreach ($hapus as [$pid, $tgl]) {
            $hari = (int)$mingguPost->diff(new DateTimeImmutable($tgl))->days;
            unset($proyeksi[$pid][$hari]);
        }

        $minimum = ['crew' => 1, 'cashier' => 1, 'kitchen staff' => 2];
        $kurang = [];
        $hariIniDate = new DateTimeImmutable('today');
        foreach ($namaShiftPost as $shiftId => $namaShift) {
            for ($hari = 0; $hari < 7; $hari++) {
                $tanggal = $mingguPost->modify("+$hari days");
                if ($tanggal < $hariIniDate) continue;
                if ($tanggal->format('Y-m-d') === $hariIni && new DateTimeImmutable($hariIni . ' ' . $jamMulaiShiftPost[(int)$shiftId]) <= new DateTimeImmutable('now')) continue;
                $jumlah = array_fill_keys(array_keys($minimum), 0);
                foreach ($jabatanPost as $pid => $jabatan) {
                    $posisi = strtolower(trim((string)$jabatan));
                    if ($posisi === 'kitchen') $posisi = 'kitchen staff';
                    $nilai = $proyeksi[(int)$pid][$hari] ?? '';
                    $kontrakSelesai = $kontrakPost[(int)$pid] ?? null;
                    $kontrakMasihBerlaku = $kontrakSelesai === null || $kontrakSelesai >= $tanggal->format('Y-m-d');
                    if (isset($jumlah[$posisi]) && $nilai === (string)$shiftId && $kontrakMasihBerlaku && !isset($cutiPost[(int)$pid][$tanggal->format('Y-m-d')])) {
                        $jumlah[$posisi]++;
                    }
                }
                foreach ($minimum as $posisi => $butuh) {
                    if ($jumlah[$posisi] < $butuh) {
                        $nama = $namaShift ?: ('Shift ' . $shiftId);
                        $kurang[] = $nama . ' ' . $tanggal->format('d/m') . ': ' . ucfirst($posisi) . ' kurang ' . ($butuh - $jumlah[$posisi]);
                    }
                }
            }
        }
        if ($kurang) {
            $errors[] = 'Komposisi minimum belum terpenuhi: ' . implode('; ', $kurang) . '.';
        }
    }

if ($errors && $pdo->inTransaction()) {
    $pdo->rollBack();
}

    // 4) Simpan dalam satu transaksi
    if (!$errors) {
        $idManager = (int)($_SESSION['user_id'] ?? 0);
        try {
            $upd = $pdo->prepare("
                UPDATE jadwal
                SET shift_id = ?, status = ?, created_by = ?
                WHERE user_id = ? AND tanggal = ?
            ");
            $ins = $pdo->prepare("
                INSERT INTO jadwal (user_id, shift_id, tanggal, status, created_by)
                VALUES (?, ?, ?, ?, ?)
            ");

            foreach ($simpan as [$pid, $sid, $tgl, $status]) {
                $upd->execute([$sid, $status, $idManager, $pid, $tgl]);
                if ($upd->rowCount() === 0) {
                    $ins->execute([$pid, $sid, $tgl, $status, $idManager]);
                }
            }

            $del = $pdo->prepare("DELETE FROM jadwal WHERE user_id = ? AND tanggal = ?");
            foreach ($hapus as [$pid, $tgl]) {
                $del->execute([$pid, $tgl]);
            }

            $pdo->commit();

            set_flash('sukses', 'Jadwal minggu ' . rentang_minggu($mingguPost) . ' berhasil disimpan.');
            header('Location: index.php?minggu=' . $sen);
            exit;
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('simpan jadwal gagal [' . $ex->getCode() . ']: ' . $ex->getMessage());
            $errors[] = 'Gagal menyimpan jadwal ke database. Silakan coba lagi.';
        }
    }
}

/* ===================== DATA UNTUK TAMPILAN (GET) ===================== */
$senin = senin_dari($_GET['minggu'] ?? null);

$karyawan = $pdo->query("
    SELECT u.id, u.kode_pegawai, u.nama, u.jabatan,
           COALESCE(NULLIF(TRIM(u.jabatan), ''), 'Belum Ditentukan') AS jabatan_grup
    FROM users u
    WHERE u.status = 'aktif'
    ORDER BY jabatan_grup, u.nama
")->fetchAll();

$shift = $pdo->query("
    SELECT id, nama_shift AS nama, keterangan,
           to_char(jam_mulai, 'HH24:MI')   AS mulai,
           to_char(jam_selesai, 'HH24:MI') AS selesai
    FROM shift
    ORDER BY id
")->fetchAll();
$jamMulaiById = array_column($shift, 'mulai', 'id');

$KETERANGAN_SHIFT = array_column($shift, 'keterangan', 'id');

$jadwal = ambil_jadwal($pdo, $senin);
$prev   = ambil_jadwal($pdo, $senin->modify('-7 days'));
$cuti   = ambil_cuti($pdo, $senin);
$izinMenunggu = ambil_izin_menunggu($pdo, $senin);
$absensi = ambil_absensi($pdo, $senin);
$tukarAktif = ambil_tukar_aktif($pdo, $senin);

$flash = get_flash();

/* ---- Turunan untuk tampilan ---- */
$kodeShift = array_map('strval', array_column($shift, 'id'));
$kodeValid = array_merge($kodeShift, ['libur']);
$namaShiftById = [];
foreach ($shift as $s) {
    $namaShiftById[(string) $s['id']] = $s['nama'];
}
$jabatanList = array_values(array_unique(array_column($karyawan, 'jabatan_grup')));
$indeksJabatan = array_flip($jabatanList);
$minimumRingkasan = ['crew' => 1, 'cashier' => 1, 'kitchen staff' => 2];
$posisiRingkasan = [];
foreach ($jabatanList as $pos => $namaJabatan) {
    $kunciJabatan = strtolower(trim($namaJabatan));
    if ($kunciJabatan === 'kitchen') $kunciJabatan = 'kitchen staff';
    if (isset($minimumRingkasan[$kunciJabatan])) {
        $posisiRingkasan[$pos] = [$namaJabatan, $kunciJabatan];
    }
}
$mingguIni = senin_dari(null)->format('Y-m-d');

// Ringkasan awal: jumlah orang per jabatan, shift, dan hari
$ring = [];
foreach ($karyawan as $p) {
    for ($i = 0; $i < 7; $i++) {
        $v   = $jadwal[$p['id']][$i] ?? '';
        $tgl = $senin->modify("+$i days")->format('Y-m-d');
        if ($v !== '' && in_array($v, $kodeShift, true) && !isset($cuti[$p['id']][$tgl])) {
            $pos = $indeksJabatan[$p['jabatan_grup']];
            $ring[$i][$v][$pos] = ($ring[$i][$v][$pos] ?? 0) + 1;
        }
    }
}

$pageTitle    = 'Jadwal Shift';
$pageSubtitle = 'Atur konfigurasi shift kerja dan tugaskan pegawai';
$activeMenu   = 'jadwal';

// Bagian backend AKHIR ======================
//============================================

// Bagian halaman frontend ==================================
include __DIR__ . '/../../includes/Header.php'; ?>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['tipe']) ?>"><?= e($flash['pesan']) ?></div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <ul class="form-errors">
        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
    </ul>
<?php endif; ?>

<!-- ============ Konfigurasi Shift ============ -->
<section class="card">
    <div class="jd-head">
        <h2>Konfigurasi Shift</h2>
        <a class="btn btn-sm" href="../shift/tambah.php">+ Tambah</a>
    </div>
    <div class="shift-list">
        <?php foreach ($shift as $s): ?>
            <article class="shift-item s-<?= e($s['id']) ?>">
                <div class="top"><b><?= e('Shift ' . $s['nama']) ?></b><span><?= e($s['mulai']) ?> - <?= e($s['selesai']) ?></span></div>
                <p><?= e($KETERANGAN_SHIFT[$s['id']] ?? '') ?></p>
                <div class="act">
                    <a class="btn-edit btn-sm" href="../shift/edit.php?id=<?= (int)$s['id'] ?>">Edit</a>
                    <a class="btn-delete btn-sm" href="../shift/hapus.php?id=<?= (int)$s['id'] ?>">Hapus</a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <p class="jd-legend"><b>Libur</b> = hari tidak masuk. <b>Cuti</b> (gembok) sudah disetujui; <b>&#9719; menunggu</b> berarti ada pengajuan izin/cuti; <b>&#8644;</b> berarti jadwal sedang diajukan untuk tukar shift. Keduanya terkunci sampai keputusan dibuat.</p>
</section>

<!-- ============ Penjadwalan Mingguan ============ -->
<section class="card">
    <form method="post" action="" id="jd-form">
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="minggu" value="<?= e($senin->format('Y-m-d')) ?>">

        <div class="jd-head">
            <h2>Penjadwalan Mingguan</h2>
        </div>

        <div class="jd-toolbar">
            <div class="jd-week">
                <a class="icon-btn" href="index.php?minggu=<?= $senin->modify('-7 days')->format('Y-m-d') ?>" aria-label="Minggu sebelumnya">&#9664;&#xFE0E;</a>
                <strong>Minggu <?= e(rentang_minggu($senin)) ?></strong>
                <span class="jd-pick">
                    <button type="button" class="icon-btn" id="jd-pick-btn" aria-label="Pilih minggu dari kalender" title="Pilih minggu dari kalender">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                    </button>
                    <input type="date" id="jd-pick" value="<?= e($senin->format('Y-m-d')) ?>" tabindex="-1" aria-hidden="true">
                </span>
                <a class="icon-btn" href="index.php?minggu=<?= $senin->modify('+7 days')->format('Y-m-d') ?>" aria-label="Minggu berikutnya">&#9654;&#xFE0E;</a>
                <?php if ($senin->format('Y-m-d') !== $mingguIni): ?>
                    <a class="btn-ghost" href="index.php">Minggu ini</a>
                <?php endif; ?>
            </div>
            <div class="jd-actions">
                <span class="jd-dirty" id="jd-dirty" aria-live="polite"></span>
                <button type="button" class="btn-ghost" id="btnSalin">Salin dari minggu lalu</button>
                <button type="submit" class="btn">Simpan</button>
            </div>
        </div>
        <p class="jd-msg" id="jd-msg" aria-live="polite"></p>

        <div class="jd-wrap">
            <table class="jd-table" id="jd-table">
                <thead>
                    <tr>
                        <th class="left col-pos">Posisi</th>
                        <th class="left sticky">Pegawai</th>
                        <?php for ($i = 0; $i < 7; $i++):
                            $d = $senin->modify("+$i days"); ?>
                            <th class="<?= $d->format('Y-m-d') === $hariIni ? 'today' : '' ?>">
                                <?= HARI[$i] ?><small><?= $d->format('j') ?></small>
                            </th>
                        <?php endfor; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php $posisiSebelumnya = null;
                    foreach ($karyawan as $p):
                        $awalGrup = $p['jabatan_grup'] !== $posisiSebelumnya;
                        $posisiSebelumnya = $p['jabatan_grup']; ?>
                        <tr class="<?= $awalGrup ? 'grp' : '' ?>">
                            <td class="left col-pos"><?= $awalGrup ? e($p['jabatan_grup']) : '' ?></td>
                            <td class="left sticky">
                                <span class="nm"><?= e($p['nama']) ?></span>
                                <small class="pos-sub"><?= e($p['jabatan_grup']) ?></small>
                            </td>
                            <?php for ($i = 0; $i < 7; $i++):
                                $tgl = $senin->modify("+$i days")->format('Y-m-d');
                                if (isset($cuti[$p['id']][$tgl])):
                                    $labelCuti = ucfirst($cuti[$p['id']][$tgl]); ?>
                                    <td>
                                        <span class="lock" title="<?= e($labelCuti) ?> disetujui, tidak bisa diubah">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                                            <?= e($labelCuti) ?>
                                        </span>
                                    </td>
                                <?php elseif (isset($izinMenunggu[$p['id']][$tgl])):
                                    $val = $jadwal[$p['id']][$i] ?? '';
                                    $labelMenunggu = ucfirst($izinMenunggu[$p['id']][$tgl]);
                                    $shiftRingkas = in_array($val, $kodeShift, true) ? $val : ''; ?>
                                    <td>
                                        <span class="lock jd-fixed jd-izin-pending" data-hari="<?= $i ?>" data-shift="<?= e($shiftRingkas) ?>" data-pos="<?= (int) $indeksJabatan[$p['jabatan_grup']] ?>" title="Pengajuan <?= e($labelMenunggu) ?> masih menunggu, jadwal tidak bisa diubah">
                                            <span aria-hidden="true">&#9719;</span><?= e($labelMenunggu) ?> menunggu
                                        </span>
                                    </td>
                                <?php elseif (isset($tukarAktif[$p['id']][$tgl])):
                                    $val = $jadwal[$p['id']][$i] ?? '';
                                    if ($val === 'libur') {
                                        $labelJadwal = 'Libur';
                                    } elseif (isset($namaShiftById[$val])) {
                                        $labelJadwal = 'Shift ' . $namaShiftById[$val];
                                    } else {
                                        $labelJadwal = 'Belum dijadwalkan';
                                    }
                                    $shiftRingkas = in_array($val, $kodeShift, true) ? $val : ''; ?>
                                    <td>
                                        <span class="lock jd-fixed jd-swap-lock" data-hari="<?= $i ?>" data-shift="<?= e($shiftRingkas) ?>" data-pos="<?= (int) $indeksJabatan[$p['jabatan_grup']] ?>" title="Permintaan tukar shift masih menunggu, jadwal tidak bisa diubah">
                                            <span class="swap-icon" aria-hidden="true">&#8644;</span><?= e($labelJadwal) ?>
                                        </span>
                                    </td>
                                <?php elseif ($tgl < $hariIni || isset($absensi[$p['id']][$tgl]) || ($tgl === $hariIni && ctype_digit((string)($jadwal[$p['id']][$i] ?? '')) && isset($jamMulaiById[(int)$jadwal[$p['id']][$i]]) && new DateTimeImmutable($tgl . ' ' . $jamMulaiById[(int)$jadwal[$p['id']][$i]]) <= new DateTimeImmutable('now'))):
                                    $val = $jadwal[$p['id']][$i] ?? '';
                                    if ($val === 'libur') {
                                        $labelJadwal = 'Libur';
                                    } elseif (isset($namaShiftById[$val])) {
                                        $labelJadwal = 'Shift ' . $namaShiftById[$val];
                                    } else {
                                        $labelJadwal = 'Belum dijadwalkan';
                                    }
                                    $alasanKunci = $tgl < $hariIni
                                        ? 'Tanggal sudah lewat, jadwal tidak bisa diubah'
                                        : (isset($absensi[$p['id']][$tgl])
                                            ? 'Jadwal sudah memiliki catatan absensi, tidak bisa diubah'
                                            : 'Shift hari ini sudah mulai, jadwal tidak bisa diubah');
                                    $shiftRingkas = in_array($val, $kodeShift, true) ? $val : ''; ?>
                                    <td>
                                        <span class="lock jd-fixed" data-hari="<?= $i ?>" data-shift="<?= e($shiftRingkas) ?>" data-pos="<?= (int) $indeksJabatan[$p['jabatan_grup']] ?>" title="<?= e($alasanKunci) ?>">
                                            <?= e($labelJadwal) ?>
                                        </span>
                                    </td>
                                <?php else:
                                    $val = $jadwal[$p['id']][$i] ?? '';
                                    if (!in_array($val, $kodeValid, true)) $val = ''; ?>
                                    <td>
                                        <select class="cell s-<?= e($val === '' ? 'kosong' : $val) ?>"
                                                name="jadwal[<?= (int)$p['id'] ?>][<?= $i ?>]"
                                                data-pid="<?= (int)$p['id'] ?>" data-hari="<?= $i ?>" data-pos="<?= (int) $indeksJabatan[$p['jabatan_grup']] ?>" data-orig="<?= e($val) ?>"
                                                aria-label="Shift <?= e($p['nama']) ?>, <?= HARI[$i] ?>">
                                            <option value="">—</option>
                                            <?php foreach ($shift as $s): ?>
                                                <option value="<?= e($s['id']) ?>" <?= $val === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['nama']) ?></option>
                                            <?php endforeach; ?>
                                            <option value="libur" <?= $val === 'libur' ? 'selected' : '' ?>>Libur</option>
                                        </select>
                                    </td>
                                <?php endif;
                            endfor; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td class="left col-pos"></td>
                        <td class="left sticky">Ringkasan</td>

                        <?php for ($i = 0; $i < 7; $i++): ?>
                            <td>
                                <div class="sum">
                                    <?php foreach ($shift as $s):
                                        $shiftId = (string) $s['id'];
                                        $countsByJabatan = $ring[$i][$shiftId] ?? [];
                                        $totalShift = 0;
                                        foreach ($posisiRingkasan as $pos => $_) {
                                            $totalShift += $countsByJabatan[$pos] ?? 0;
                                        } ?>
                                        <div class="sum-shift">
                                            <div class="sum-shift-head s-<?= e($s['id']) ?><?= $totalShift === 0 ? ' zero' : '' ?>">
                                                <i></i><?= e($s['nama']) ?> <b data-sum-total="<?= $i ?>|<?= e($shiftId) ?>"><?= $totalShift ?></b>
                                            </div>
                                            <?php foreach ($posisiRingkasan as $pos => [$namaJabatan, $kunciJabatan]):
                                                $jumlahJabatan = $countsByJabatan[$pos] ?? 0;
                                                $minimumRole = $minimumRingkasan[$kunciJabatan]; ?>
                                                <div class="sum-role<?= $jumlahJabatan < $minimumRole ? ' below-min' : '' ?><?= $jumlahJabatan === 0 ? ' zero' : '' ?>" title="Minimum <?= $minimumRole ?> orang">
                                                    <span><?= e($namaJabatan) ?></span>
                                                    <b data-min="<?= $minimumRole ?>" data-sum-role="<?= $i ?>|<?= e($shiftId) ?>|<?= $pos ?>"><?= $jumlahJabatan ?></b>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                        <?php endfor; ?>
                    </tr>
                </tfoot>
            </table>
        </div>
    </form>
</section>

<script>
(function () {
    var form    = document.getElementById('jd-form');
    var selects = [].slice.call(form.querySelectorAll('select.cell'));
    var dirtyEl = document.getElementById('jd-dirty');
    var msgEl   = document.getElementById('jd-msg');
    var PREV    = <?= json_encode($prev, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var dirty = false, submitting = false;

    // Warna sel mengikuti shift terpilih; tandai sel yang berubah
    function cat(sel) {
        var berubah = sel.value !== sel.dataset.orig;
        sel.className = 'cell s-' + (sel.value || 'kosong') + (berubah ? ' changed' : '');
        return berubah;
    }

    // Hitung ulang ringkasan per hari
    function ringkas() {
        var total = {};
        var perJabatan = {};

        function tambah(hari, shift, jabatan) {
            if (!shift || shift === 'libur') return;
            var k = hari + '|' + shift;
            var kp = k + '|' + jabatan;
            total[k] = (total[k] || 0) + 1;
            perJabatan[kp] = (perJabatan[kp] || 0) + 1;
        }

        selects.forEach(function (s) {
            tambah(s.dataset.hari, s.value, s.dataset.pos);
        });
        form.querySelectorAll('.jd-fixed[data-shift]').forEach(function (cell) {
            tambah(cell.dataset.hari, cell.dataset.shift, cell.dataset.pos);
        });
        form.querySelectorAll('[data-sum-total]').forEach(function (b) {
            var n = total[b.dataset.sumTotal] || 0;
            b.textContent = n;
            b.parentNode.classList.toggle('zero', n === 0);
        });
        form.querySelectorAll('[data-sum-role]').forEach(function (b) {
            var n = perJabatan[b.dataset.sumRole] || 0;
            b.textContent = n;
            b.parentNode.classList.toggle('zero', n === 0);
            b.parentNode.classList.toggle('below-min', n < Number(b.dataset.min));
        });
    }

    function segarkan() {
        var n = 0;
        selects.forEach(function (s) { if (cat(s)) n++; });
        ringkas();
        dirty = n > 0;
        dirtyEl.textContent = n ? n + ' perubahan belum disimpan' : '';
    }

    selects.forEach(function (s) {
        s.addEventListener('change', function () { msgEl.textContent = ''; segarkan(); });
    });

    // Salin jadwal minggu lalu ke form (belum tersimpan sampai klik Simpan)
    document.getElementById('btnSalin').addEventListener('click', function () {
        var terisi = 0;
        selects.forEach(function (s) {
            var v = PREV[s.dataset.pid] && PREV[s.dataset.pid][s.dataset.hari];
            if (!v) return;
            var ada = [].some.call(s.options, function (o) { return o.value === v; });
            if (ada) { s.value = v; terisi++; }
        });
        segarkan();
        msgEl.textContent = terisi
            ? 'Jadwal minggu lalu disalin (' + terisi + ' sel). Periksa, lalu klik Simpan.'
            : 'Minggu lalu belum ada jadwal yang bisa disalin.';
    });

    // Pilih minggu dari kalender (tanggal apa pun -> otomatis ke Senin minggu itu)
    var pick = document.getElementById('jd-pick');
    document.getElementById('jd-pick-btn').addEventListener('click', function () {
        if (typeof pick.showPicker === 'function') { pick.showPicker(); } else { pick.focus(); pick.click(); }
    });
    pick.addEventListener('change', function () {
        if (pick.value) window.location.href = 'index.php?minggu=' + encodeURIComponent(pick.value);
    });                                            

    form.addEventListener('submit', function () { submitting = true; });
    window.addEventListener('beforeunload', function (e) {
        if (dirty && !submitting) { e.preventDefault(); e.returnValue = ''; }
    });

    segarkan();
})();
</script>

<?php include __DIR__ . '/../../includes/Footer.php'; ?>
