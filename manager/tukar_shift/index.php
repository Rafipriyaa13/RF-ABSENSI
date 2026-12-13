<?php
// manager/tukar_shift/index.php
// CSS ada di assets/css/style.css (bagian "Tukar shift - manager")
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/TukarShift.php';
cek_role('manager');   // aktifkan setelah login selesai
kedaluwarsakan_permintaan_tukar_shift($pdo);

date_default_timezone_set('Asia/Jakarta');
$pdo->exec("SET TIME ZONE 'Asia/Jakarta'");

$idManager = (int) ($_SESSION['user_id'] ?? 0);
if ($idManager <= 0) {
    header('Location: /auth/login.php');
    exit;
}

// Ambil flash message dari proses.php
$flashErrors  = $_SESSION['flash_errors'] ?? [];
$flashSuccess = $_SESSION['flash_success'] ?? null;
$oldTolak     = $_SESSION['flash_tolak'] ?? [];
unset($_SESSION['flash_errors'], $_SESSION['flash_success'], $_SESSION['flash_tolak']);

$BULAN    = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$hariIni  = new DateTimeImmutable('today');
$sekarang = new DateTimeImmutable('now');
$besokStr = $hariIni->modify('+1 day')->format('Y-m-d');

$toLower = static function (string $str): string {
    return function_exists('mb_strtolower') ? mb_strtolower($str, 'UTF-8') : strtolower($str);
};

$formatWaktuLalu = static function (string $waktuStr) use ($sekarang, $hariIni, $BULAN): string {
    $dt = new DateTimeImmutable($waktuStr);
    $selisihDetik = $sekarang->getTimestamp() - $dt->getTimestamp();

    if ($selisihDetik < 60) {
        return 'Baru saja';
    }
    if ($selisihDetik < 3600) {
        return floor($selisihDetik / 60) . ' menit lalu';
    }
    if ($dt->format('Y-m-d') === $hariIni->format('Y-m-d')) {
        return floor($selisihDetik / 3600) . ' jam lalu';
    }
    if ($dt->format('Y-m-d') === $hariIni->modify('-1 day')->format('Y-m-d')) {
        return 'Kemarin, ' . $dt->format('H:i');
    }
    return $dt->format('j') . ' ' . $BULAN[(int) $dt->format('n')] . ' ' . $dt->format('Y, H:i');
};

// 1. Hitung statistik langsung dari seluruh tabel tukar_shift
$hitung = [
    'menunggu_manager' => 0,
    'menunggu_rekan'   => 0,
    'disetujui'        => 0,
    'ditolak'          => 0,
    'kedaluwarsa'      => 0,
    'semua'            => 0,
];

$stStat = $pdo->query("
    SELECT status, COUNT(*) AS total
    FROM tukar_shift
    WHERE status IN ('menunggu_manager', 'menunggu_rekan')
       OR waktu_dibuat >= CURRENT_DATE - INTERVAL '90 days'
    GROUP BY status
");
foreach ($stStat->fetchAll(PDO::FETCH_ASSOC) as $sRow) {
    $stVal = $sRow['status'];
    $jml   = (int) $sRow['total'];
    $hitung['semua'] += $jml;

    if ($stVal === 'menunggu_manager') {
        $hitung['menunggu_manager'] += $jml;
    } elseif ($stVal === 'menunggu_rekan') {
        $hitung['menunggu_rekan'] += $jml;
    } elseif ($stVal === 'disetujui') {
        $hitung['disetujui'] += $jml;
    } elseif ($stVal === 'ditolak_rekan' || $stVal === 'ditolak_manager') {
        $hitung['ditolak'] += $jml;
    } elseif ($stVal === 'kedaluwarsa') {
        $hitung['kedaluwarsa'] += $jml;
    }
}

// 2. Ambil semua permintaan aktif (tanpa batas) + riwayat 90 hari terakhir
$st = $pdo->query("
    SELECT
        ts.id,
        ts.status,
        ts.alasan,
        ts.catatan_penolakan,
        ts.waktu_dibuat,
        up.kode_pegawai AS pemohon_kode,
        up.nama         AS pemohon_nama,
        up.jabatan      AS pemohon_jabatan,
        up.status       AS pemohon_status,
        up.kontrak_selesai AS pemohon_kontrak,
        ur.kode_pegawai AS rekan_kode,
        ur.nama         AS rekan_nama,
        ur.jabatan      AS rekan_jabatan,
        ur.status       AS rekan_status,
        ur.kontrak_selesai AS rekan_kontrak,
        jp.id           AS jp_id,
        jp.tanggal      AS jp_tanggal,
        jp.status       AS jp_status,
        jp.shift_id     AS jp_shift_id,
        sp.nama_shift   AS jp_nama_shift,
        to_char(sp.jam_mulai, 'HH24:MI') || ' - ' || to_char(sp.jam_selesai, 'HH24:MI') AS jp_jam,
        jr.id           AS jr_id,
        jr.tanggal      AS jr_tanggal,
        jr.status       AS jr_status,
        jr.shift_id     AS jr_shift_id,
        sr.nama_shift   AS jr_nama_shift,
        to_char(sr.jam_mulai, 'HH24:MI') || ' - ' || to_char(sr.jam_selesai, 'HH24:MI') AS jr_jam,
        CASE WHEN EXISTS (
            SELECT 1
            FROM absensi a
            WHERE a.jadwal_id IN (jp.id, jr.id)
        ) THEN 1 ELSE 0 END AS ada_absensi
    FROM tukar_shift ts
    JOIN users up      ON up.id = ts.pemohon_id
    JOIN users ur      ON ur.id = ts.rekan_id
    JOIN jadwal jp     ON jp.id = ts.jadwal_pemohon
    LEFT JOIN shift sp ON sp.id = jp.shift_id
    JOIN jadwal jr     ON jr.id = ts.jadwal_rekan
    LEFT JOIN shift sr ON sr.id = jr.shift_id
    WHERE ts.status IN ('menunggu_manager', 'menunggu_rekan')
       OR ts.waktu_dibuat >= CURRENT_DATE - INTERVAL '90 days'
    ORDER BY
        CASE ts.status
            WHEN 'menunggu_manager' THEN 0
            WHEN 'menunggu_rekan'   THEN 1
            ELSE 2
        END ASC,
        ts.waktu_dibuat DESC,
        ts.id DESC
");

$permintaan     = [];
$dialogInfoAuto = '';

foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $status     = $row['status'];
    $peringatan = [];
    $bisaSetuju = ($status === 'menunggu_manager');

    if ($status === 'menunggu_manager') {
        $jabPemohon = trim((string) ($row['pemohon_jabatan'] ?? ''));
        $jabRekan   = trim((string) ($row['rekan_jabatan'] ?? ''));

        if (
            $jabPemohon === ''
            || $jabRekan === ''
            || $jabPemohon !== $jabRekan
        ) {
            $peringatan[] = 'Jabatan kedua pegawai berbeda atau belum diatur.';
            $bisaSetuju = false;
        }

        if ((int) $row['ada_absensi'] === 1) {
            $peringatan[] = 'Salah satu jadwal sudah memiliki catatan absensi sehingga tidak dapat ditukar.';
            $bisaSetuju = false;
        }
        
        if ($row['jp_tanggal'] < $besokStr || $row['jr_tanggal'] < $besokStr) {
            $peringatan[] = 'Tanggal shift sudah hari ini atau terlewat (melewati batas H-1).';
            $bisaSetuju   = false;
        }
        if ($row['jp_status'] !== 'terjadwal' || $row['jr_status'] !== 'terjadwal') {
            $peringatan[] = 'Salah satu jadwal sudah diubah menjadi libur.';
            $bisaSetuju   = false;
        }
        if ($row['pemohon_status'] !== 'aktif' || $row['rekan_status'] !== 'aktif') {
            $peringatan[] = 'Salah satu pegawai sudah berstatus nonaktif.';
            $bisaSetuju   = false;
        }
        if (
            ($row['pemohon_kontrak'] !== null && $row['jr_tanggal'] > $row['pemohon_kontrak'])
            || ($row['rekan_kontrak'] !== null && $row['jp_tanggal'] > $row['rekan_kontrak'])
        ) {
            $peringatan[] = 'Masa kontrak salah satu pegawai berakhir sebelum tanggal shift.';
            $bisaSetuju   = false;
        }
    }

    $shiftPemohon = format_jadwal([
        'id'         => $row['jp_id'],
        'tanggal'    => $row['jp_tanggal'],
        'nama_shift' => $row['jp_nama_shift'],
        'jam'        => $row['jp_jam'],
    ]);

    $shiftRekan = format_jadwal([
        'id'         => $row['jr_id'],
        'tanggal'    => $row['jr_tanggal'],
        'nama_shift' => $row['jr_nama_shift'],
        'jam'        => $row['jr_jam'],
    ]);

    $infoRingkas = $row['pemohon_nama'] . ' ⇄ ' . $row['rekan_nama'] . ' (' . $shiftPemohon['label'] . ')';
    if ((int) ($oldTolak['id'] ?? 0) === (int) $row['id']) {
        $dialogInfoAuto = $infoRingkas;
    }

    $permintaan[] = [
        'id'      => (int) $row['id'],
        'pemohon' => [
            'kode'    => $row['pemohon_kode'] ?? '',
            'nama'    => $row['pemohon_nama'],
            'jabatan' => $row['pemohon_jabatan'] ?? 'Pegawai',
        ],
        'rekan' => [
            'kode'    => $row['rekan_kode'] ?? '',
            'nama'    => $row['rekan_nama'],
            'jabatan' => $row['rekan_jabatan'] ?? 'Pegawai',
        ],
        'shift_pemohon' => $shiftPemohon,
        'shift_rekan'   => $shiftRekan,
        'info'          => $infoRingkas,
        'alasan'        => $row['alasan'],
        'diajukan'      => $formatWaktuLalu($row['waktu_dibuat']),
        'catatan'       => $row['catatan_penolakan'],
        'peringatan'    => $peringatan,
        'bisa_setuju'   => $bisaSetuju,
        'status'        => $status,
    ];
}

$statusLabel = [
    'menunggu_manager' => ['Perlu persetujuan', 'info'],
    'menunggu_rekan'   => ['Menunggu rekan',    'menunggu'],
    'disetujui'        => ['Disetujui',         'disetujui'],
    'ditolak_rekan'    => ['Ditolak rekan',     'ditolak'],
    'ditolak_manager'  => ['Ditolak manager',   'ditolak'],
    'kedaluwarsa'      => ['Kedaluwarsa',       'ditolak'],
];

$tabAktif = $_GET['tab'] ?? 'menunggu_manager';
if (!array_key_exists($tabAktif, $hitung)) {
    $tabAktif = 'menunggu_manager';
}

$pageTitle    = 'Tukar Shift';
$pageSubtitle = 'Tinjau dan setujui permintaan tukar shift pegawai';
$activeMenu   = 'tukar';
$topAction    = null;

include __DIR__ . '/../../includes/Header.php';
?>

<div id="toast" class="toast<?= $flashSuccess ? ' show' : '' ?>" role="status" aria-live="polite">
    <?= $flashSuccess ? e($flashSuccess) : '' ?>
</div>

<?php if (!empty($flashErrors)): ?>
    <ul class="ts-error" id="mt-flash-error">
        <?php foreach ($flashErrors as $err): ?>
            <li><?= e($err) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<section class="stats" id="mt-stats">
    <article class="card stat">
        <span class="stat-label">Perlu persetujuan</span>
        <p class="stat-value"><?= $hitung['menunggu_manager'] ?> <small>Permintaan</small></p>
    </article>
    <article class="card stat">
        <span class="stat-label">Menunggu rekan</span>
        <p class="stat-value"><?= $hitung['menunggu_rekan'] ?> <small>Permintaan</small></p>
    </article>
    <article class="card stat">
        <span class="stat-label">Disetujui</span>
        <p class="stat-value"><?= $hitung['disetujui'] ?> <small>Permintaan</small></p>
    </article>
    <article class="card stat">
        <span class="stat-label">Ditolak</span>
        <p class="stat-value"><?= $hitung['ditolak'] ?> <small>Permintaan</small></p>
    </article>
</section>

<section class="card panel mt" id="mt-panel">
    <h2>Permintaan Tukar Shift</h2>

    <div class="izin-tabs" id="mt-tabs">
        <button type="button" data-status="menunggu_manager" class="<?= $tabAktif === 'menunggu_manager' ? 'active' : '' ?>">
            Perlu Persetujuan <span class="count"><?= $hitung['menunggu_manager'] ?></span>
        </button>
        <button type="button" data-status="menunggu_rekan" class="<?= $tabAktif === 'menunggu_rekan' ? 'active' : '' ?>">
            Menunggu Rekan <span class="count"><?= $hitung['menunggu_rekan'] ?></span>
        </button>
        <button type="button" data-status="disetujui" class="<?= $tabAktif === 'disetujui' ? 'active' : '' ?>">
            Disetujui <span class="count"><?= $hitung['disetujui'] ?></span>
        </button>
        <button type="button" data-status="ditolak" class="<?= $tabAktif === 'ditolak' ? 'active' : '' ?>">
            Ditolak <span class="count"><?= $hitung['ditolak'] ?></span>
        </button>
        <button type="button" data-status="kedaluwarsa" class="<?= $tabAktif === 'kedaluwarsa' ? 'active' : '' ?>">
            Kedaluwarsa <span class="count"><?= $hitung['kedaluwarsa'] ?></span>
        </button>
        <button type="button" data-status="semua" class="<?= $tabAktif === 'semua' ? 'active' : '' ?>">
            Semua <span class="count"><?= $hitung['semua'] ?></span>
        </button>
    </div>

    <div class="izin-search">
        <input type="search" id="mt-q" placeholder="Cari nama pemohon atau rekan..." autocomplete="off">
    </div>

    <div class="table-wrap">
        <table class="table cards mt-table">
            <thead>
                <tr>
                    <th>Pemohon</th>
                    <th>Rekan</th>
                    <th>Pertukaran Shift</th>
                    <th>Alasan</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody id="mt-rows">
                <?php foreach ($permintaan as $p): ?>
                    <?php
                    $grupStatus  = in_array($p['status'], ['ditolak_rekan', 'ditolak_manager'], true) ? 'ditolak' : $p['status'];
                    $kataCari    = $toLower($p['pemohon']['nama'] . ' ' . $p['pemohon']['kode'] . ' ' . $p['rekan']['nama'] . ' ' . $p['rekan']['kode']);
                    [$teksStatus, $classStatus] = $statusLabel[$p['status']] ?? ['Menunggu', 'menunggu'];
                    $tersembunyi = ($tabAktif !== 'semua' && $grupStatus !== $tabAktif);
                    $depanPemohon = explode(' ', trim($p['pemohon']['nama']))[0];
                    $depanRekan   = explode(' ', trim($p['rekan']['nama']))[0];
                    ?>
                    <tr class="mt-row"
                        data-status="<?= e($grupStatus) ?>"
                        data-search="<?= e($kataCari) ?>"
                        <?= $tersembunyi ? 'hidden' : '' ?>>
                        <td data-label="Pemohon">
                            <strong><?= e($p['pemohon']['nama']) ?></strong>
                            <div class="muted"><?= e(($p['pemohon']['kode'] ? $p['pemohon']['kode'] . ' · ' : '') . $p['pemohon']['jabatan']) ?></div>
                        </td>
                        <td data-label="Rekan">
                            <strong><?= e($p['rekan']['nama']) ?></strong>
                            <div class="muted"><?= e(($p['rekan']['kode'] ? $p['rekan']['kode'] . ' · ' : '') . $p['rekan']['jabatan']) ?></div>
                        </td>
                        <td data-label="Pertukaran Shift">
                            <div class="mt-shift">
                                <span class="mt-shift-who"><?= e($depanPemohon) ?> memberi</span>
                                <span class="mt-shift-val"><?= e($p['shift_pemohon']['label']) ?> &middot; <?= e($p['shift_pemohon']['shift']) ?> <small>(<?= e($p['shift_pemohon']['jam']) ?>)</small></span>
                            </div>
                            <div class="mt-shift">
                                <span class="mt-shift-who"><?= e($depanRekan) ?> memberi</span>
                                <span class="mt-shift-val"><?= e($p['shift_rekan']['label']) ?> &middot; <?= e($p['shift_rekan']['shift']) ?> <small>(<?= e($p['shift_rekan']['jam']) ?>)</small></span>
                            </div>
                            <?php foreach ($p['peringatan'] as $warn): ?>
                                <div class="mt-warn">&#9888; <?= e($warn) ?></div>
                            <?php endforeach; ?>
                        </td>
                        <td data-label="Alasan">
                            <?= e($p['alasan']) ?>
                            <?php if (!empty($p['catatan'])): ?>
                                <div class="mt-note">Catatan: <?= e($p['catatan']) ?></div>
                            <?php endif; ?>
                            <div class="muted"><?= e($p['diajukan']) ?></div>
                        </td>
                        <td data-label="Status">
                            <span class="st st-<?= e($classStatus) ?>"><?= e($teksStatus) ?></span>
                        </td>
                        <td data-label="Aksi">
                            <?php if ($p['status'] === 'menunggu_manager'): ?>
                                <div class="aksi">
                                    <?php if ($p['bisa_setuju']): ?>
                                        <form method="post" action="/manager/tukar_shift/proses.php" class="mt-setuju-form"
                                              data-info="<?= e($p['info']) ?>">
                                            <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                            <input type="hidden" name="aksi" value="setuju">
                                            <!-- TODO: CSRF — tambahkan input hidden token CSRF di sini -->
                                            <button type="submit" class="btn-aksi setuju">Setujui</button>
                                        </form>
                                    <?php endif; ?>
                                    <button type="button" class="btn-aksi tolak mt-btn-tolak"
                                            data-id="<?= $p['id'] ?>"
                                            data-info="<?= e($p['info']) ?>"
                                            data-catatan="<?= e(implode(' ', $p['peringatan'])) ?>">Tolak</button>
                                </div>
                            <?php else: ?>
                                <span class="muted">&mdash;</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr id="mt-empty-row" class="mt-empty" hidden>
                    <td colspan="6">Tidak ada permintaan yang sesuai.</td>
                </tr>
            </tbody>
        </table>
    </div>
</section>

<!-- Pop-up alasan penolakan -->
<dialog id="mt-dialog" class="viewer mt-dialog">
    <form method="post" action="/manager/tukar_shift/proses.php" id="mt-d-form">
        <input type="hidden" name="id" id="mt-d-id" value="<?= (int) ($oldTolak['id'] ?? 0) ?>">
        <input type="hidden" name="aksi" value="tolak">
        <!-- TODO: CSRF — tambahkan input hidden token CSRF di sini -->

        <div class="viewer-head">
            <div>
                <strong>Tolak Tukar Shift</strong>
                <div class="muted" id="mt-d-info"><?= e($dialogInfoAuto ?: ($oldTolak['info'] ?? '')) ?></div>
            </div>
            <button type="button" id="mt-d-close" aria-label="Tutup">&times;</button>
        </div>
        <div class="mt-d-body">
            <div class="field">
                <label for="mt-d-alasan">Alasan penolakan</label>
                <textarea id="mt-d-alasan" name="catatan" rows="3" minlength="5" maxlength="300" required
                    placeholder="Contoh: Jumlah pegawai pada shift tersebut tidak mencukupi."><?= e($oldTolak['catatan'] ?? '') ?></textarea>
                <p class="up-error" id="mt-d-err" <?= empty($oldTolak['error']) ? 'hidden' : '' ?>>
                    <?= e($oldTolak['error'] ?? '') ?>
                </p>
            </div>
        </div>
        <div class="viewer-foot">
            <span class="spacer"></span>
            <button type="button" class="btn-aksi tolak" id="mt-d-batal">Batal</button>
            <button type="submit" class="btn-aksi mt-danger" id="mt-d-kirim">Tolak Permintaan</button>
        </div>
    </form>
</dialog>

<script>
(function () {
    // Sembunyikan toast otomatis
    var toastEl = document.getElementById('toast');
    if (toastEl && toastEl.classList.contains('show')) {
        setTimeout(function () { toastEl.classList.remove('show'); }, 2800);
    }

    // Filter tab & pencarian
    var tabs      = document.getElementById('mt-tabs');
    var searchEl  = document.getElementById('mt-q');
    var rows      = Array.from(document.querySelectorAll('#mt-rows tr.mt-row'));
    var emptyRow  = document.getElementById('mt-empty-row');
    var activeTab = '<?= e($tabAktif) ?>';

    function filterTable() {
        var kw = (searchEl ? searchEl.value.trim().toLowerCase() : '');
        var visibleCount = 0;

        rows.forEach(function (tr) {
            var matchTab = (activeTab === 'semua' || tr.dataset.status === activeTab);
            var matchKw  = (!kw || (tr.dataset.search || '').indexOf(kw) !== -1);
            var show     = matchTab && matchKw;
            tr.hidden    = !show;
            if (show) visibleCount++;
        });

        if (emptyRow) emptyRow.hidden = (visibleCount > 0);
    }

    if (tabs) {
        tabs.addEventListener('click', function (e) {
            var btn = e.target.closest('button[data-status]');
            if (!btn) return;
            activeTab = btn.dataset.status;
            tabs.querySelectorAll('button').forEach(function (b) {
                b.classList.toggle('active', b === btn);
            });
            filterTable();
        });
    }

    if (searchEl) {
        searchEl.addEventListener('input', filterTable);
    }
    filterTable();

    // Konfirmasi setujui
    document.querySelectorAll('.mt-setuju-form').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (!confirm('Setujui pertukaran shift ' + (f.dataset.info || '') + '? Jadwal kedua pegawai akan langsung ditukar.')) {
                e.preventDefault();
            }
        });
    });

    // Dialog penolakan manager
    var dlg     = document.getElementById('mt-dialog');
    var dId     = document.getElementById('mt-d-id');
    var dInfo   = document.getElementById('mt-d-info');
    var dAlasan = document.getElementById('mt-d-alasan');
    var dErr    = document.getElementById('mt-d-err');

    document.querySelectorAll('.mt-btn-tolak').forEach(function (btn) {
        btn.addEventListener('click', function () {
            dId.value         = btn.dataset.id;
            dInfo.textContent = btn.dataset.info || '';
            dAlasan.value     = btn.dataset.catatan || '';
            dErr.hidden       = true;
            dlg.showModal();
            dAlasan.focus();
        });
    });

    document.getElementById('mt-d-close')?.addEventListener('click', function () { dlg.close(); });
    document.getElementById('mt-d-batal')?.addEventListener('click', function () { dlg.close(); });
    dlg?.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });

    <?php if (!empty($oldTolak)): ?>
    if (dlg) dlg.showModal();
    <?php endif; ?>
})();
</script>

<?php include __DIR__ . '/../../includes/Footer.php'; ?>