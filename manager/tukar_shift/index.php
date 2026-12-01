<?php
// manager/tukar_shift/index.php  (FRONTEND SAJA, data masih dummy)
// CSS ada di assets/css/style.css (bagian "Tukar shift - manager"), JS ada di assets/js/app.js
require_once __DIR__ . '/../../includes/Functions.php';
// require_once __DIR__ . '/../../includes/Auth.php';
// cek_role('manager');   // aktifkan setelah login selesai

date_default_timezone_set('Asia/Jakarta');

$HARI  = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
$BULAN = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$hariIni = new DateTimeImmutable('today');

/*
 * ===== DATA DUMMY (backend cukup mengisi array $permintaan) =====
 * Satu baris = satu permintaan tukar shift dari seorang pegawai (pemohon) ke rekannya.
 *   pemohon / rekan : ['nama' =>, 'jabatan' =>]
 *   shift_pemohon   : shift milik pemohon yang akan diberikan ke rekan
 *   shift_rekan     : shift milik rekan yang akan diberikan ke pemohon
 *       bentuk shift: ['label' => 'Rab, 2 Des', 'shift' => 'Shift Pagi', 'jam' => '07:30 - 12:30']
 *   alasan, diajukan (teks waktu), catatan (alasan penolakan/keterangan, atau null)
 *   peringatan : daftar teks peringatan untuk manager (mis. jabatan berbeda), boleh kosong
 *   status : menunggu_rekan | menunggu_manager | disetujui | ditolak_rekan | ditolak_manager
 *
 * Yang perlu diputuskan manager hanya status 'menunggu_manager' (rekan sudah setuju).
 * Saat manager menyetujui, backend menukar shift di tabel jadwal kedua pegawai.
 */
$SHIFT = ['pagi' => ['Shift Pagi', '07:30 - 12:30'], 'sore' => ['Shift Sore', '15:30 - 21:30']];

$buat = function (int $selisih, string $kode) use ($hariIni, $HARI, $BULAN, $SHIFT) {
    $d = $hariIni->modify(sprintf('%+d days', $selisih));
    return [
        'label' => $HARI[(int) $d->format('w')] . ', ' . $d->format('j') . ' ' . $BULAN[(int) $d->format('n')],
        'shift' => $SHIFT[$kode][0],
        'jam'   => $SHIFT[$kode][1],
    ];
};

$orang = [
    'rafi'   => ['nama' => 'Rafi Priyaa',    'jabatan' => 'Cashier'],
    'sinta'  => ['nama' => 'Sinta Maharani', 'jabatan' => 'Cashier'],
    'budi'   => ['nama' => 'Budi Santoso',   'jabatan' => 'Crew'],
    'dewi'   => ['nama' => 'Dewi Lestari',   'jabatan' => 'Crew'],
    'agus'   => ['nama' => 'Agus Pratama',   'jabatan' => 'Kitchen Staff'],
    'lina'   => ['nama' => 'Lina Wulandari', 'jabatan' => 'Cashier'],
    'tono'   => ['nama' => 'Tono Wijaya',    'jabatan' => 'Kitchen Staff'],
];

$permintaan = [
    // ===== Perlu persetujuan (menunggu_manager) =====
    [
        'id' => 1,
        'pemohon'       => $orang['rafi'],
        'rekan'         => $orang['sinta'],
        'shift_pemohon' => $buat(1, 'pagi'),
        'shift_rekan'   => $buat(2, 'sore'),
        'alasan'        => 'Ada keperluan keluarga di pagi hari.',
        'diajukan'      => '2 jam lalu',
        'catatan'       => null,
        'peringatan'    => [],
        'status'        => 'menunggu_manager',
    ],
    [
        'id' => 2,
        'pemohon'       => $orang['budi'],
        'rekan'         => $orang['agus'],
        'shift_pemohon' => $buat(3, 'sore'),
        'shift_rekan'   => $buat(3, 'pagi'),
        'alasan'        => 'Jadwal kuliah bentrok dengan shift sore.',
        'diajukan'      => 'Kemarin, 16:20',
        'catatan'       => null,
        'peringatan'    => ['Jabatan berbeda: Barista dan Dapur.'],
        'status'        => 'menunggu_manager',
    ],
    [
        'id' => 3,
        'pemohon'       => $orang['dewi'],
        'rekan'         => $orang['lina'],
        'shift_pemohon' => $buat(5, 'pagi'),
        'shift_rekan'   => $buat(6, 'pagi'),
        'alasan'        => 'Menghadiri acara pernikahan saudara.',
        'diajukan'      => '3 hari lalu',
        'catatan'       => null,
        'peringatan'    => ['Jabatan berbeda: Barista dan Kasir.', 'Lina sudah memiliki 5 shift minggu ini.'],
        'status'        => 'menunggu_manager',
    ],

    // ===== Menunggu rekan =====
    [
        'id' => 4,
        'pemohon'       => $orang['tono'],
        'rekan'         => $orang['agus'],
        'shift_pemohon' => $buat(2, 'sore'),
        'shift_rekan'   => $buat(4, 'sore'),
        'alasan'        => 'Perlu mengantar orang tua berobat.',
        'diajukan'      => '30 menit lalu',
        'catatan'       => null,
        'peringatan'    => [],
        'status'        => 'menunggu_rekan',
    ],
    [
        'id' => 5,
        'pemohon'       => $orang['sinta'],
        'rekan'         => $orang['lina'],
        'shift_pemohon' => $buat(4, 'pagi'),
        'shift_rekan'   => $buat(5, 'sore'),
        'alasan'        => 'Ada urusan administrasi di bank.',
        'diajukan'      => '5 jam lalu',
        'catatan'       => null,
        'peringatan'    => [],
        'status'        => 'menunggu_rekan',
    ],

    // ===== Disetujui =====
    [
        'id' => 6,
        'pemohon'       => $orang['lina'],
        'rekan'         => $orang['rafi'],
        'shift_pemohon' => $buat(-2, 'sore'),
        'shift_rekan'   => $buat(-1, 'pagi'),
        'alasan'        => 'Sedang kurang enak badan.',
        'diajukan'      => '4 hari lalu',
        'catatan'       => 'Disetujui oleh manager.',
        'peringatan'    => [],
        'status'        => 'disetujui',
    ],
    [
        'id' => 7,
        'pemohon'       => $orang['agus'],
        'rekan'         => $orang['tono'],
        'shift_pemohon' => $buat(-4, 'pagi'),
        'shift_rekan'   => $buat(-3, 'pagi'),
        'alasan'        => 'Ada acara keluarga.',
        'diajukan'      => '1 minggu lalu',
        'catatan'       => null,
        'peringatan'    => [],
        'status'        => 'disetujui',
    ],

    // ===== Ditolak rekan =====
    [
        'id' => 8,
        'pemohon'       => $orang['rafi'],
        'rekan'         => $orang['budi'],
        'shift_pemohon' => $buat(6, 'sore'),
        'shift_rekan'   => $buat(7, 'pagi'),
        'alasan'        => 'Ingin libur di sore hari.',
        'diajukan'      => '2 hari lalu',
        'catatan'       => 'Maaf, saya ada janji di hari itu.',
        'peringatan'    => [],
        'status'        => 'ditolak_rekan',
    ],

    // ===== Ditolak manager =====
    [
        'id' => 9,
        'pemohon'       => $orang['dewi'],
        'rekan'         => $orang['sinta'],
        'shift_pemohon' => $buat(-6, 'pagi'),
        'shift_rekan'   => $buat(-5, 'sore'),
        'alasan'        => 'Ada keperluan pribadi.',
        'diajukan'      => '1 minggu lalu',
        'catatan'       => 'Jumlah pegawai pada shift tersebut tidak mencukupi.',
        'peringatan'    => [],
        'status'        => 'ditolak_manager',
    ],
];

$pageTitle    = 'Tukar Shift';
$pageSubtitle = 'Tinjau dan setujui permintaan tukar shift pegawai';
$activeMenu   = 'tukar';
$topAction    = null;

include __DIR__ . '/../../includes/Header.php';
?>

<div id="toast" class="toast" role="status" aria-live="polite"></div>

<section class="stats" id="mt-stats"></section>

<section class="card panel mt" id="mt-panel" data-permintaan="<?= e(json_encode($permintaan, JSON_UNESCAPED_UNICODE)) ?>">
    <h2>Permintaan Tukar Shift</h2>

    <div class="izin-tabs" id="mt-tabs">
        <button type="button" data-status="menunggu_manager" class="active">Perlu Persetujuan</button>
        <button type="button" data-status="menunggu_rekan">Menunggu Rekan</button>
        <button type="button" data-status="disetujui">Disetujui</button>
        <button type="button" data-status="ditolak">Ditolak</button>
        <button type="button" data-status="semua">Semua</button>
    </div>

    <div class="izin-search">
        <input type="search" id="mt-q" placeholder="Cari nama pemohon atau rekan..." autocomplete="off">
    </div>

    <div class="table-wrap">
        <table class="table cards mt-table">
            <thead>
                <tr>
                    <th>Pemohon</th><th>Rekan</th><th>Pertukaran Shift</th>
                    <th>Alasan</th><th>Status</th><th>Aksi</th>
                </tr>
            </thead>
            <tbody id="mt-rows"></tbody>
        </table>
    </div>
</section>

<!-- Pop-up alasan penolakan -->
<dialog id="mt-dialog" class="viewer mt-dialog">
    <div class="viewer-head">
        <div>
            <strong>Tolak Tukar Shift</strong>
            <div class="muted" id="mt-d-info"></div>
        </div>
        <button type="button" id="mt-d-close" aria-label="Tutup">&times;</button>
    </div>
    <div class="mt-d-body">
        <div class="field">
            <label for="mt-d-alasan">Alasan penolakan</label>
            <textarea id="mt-d-alasan" rows="3" maxlength="200" placeholder="Contoh: Jumlah pegawai pada shift tersebut tidak mencukupi."></textarea>
            <p class="up-error" id="mt-d-err" hidden></p>
        </div>
    </div>
    <div class="viewer-foot">
        <span class="spacer"></span>
        <button type="button" class="btn-aksi tolak" id="mt-d-batal">Batal</button>
        <button type="button" class="btn-aksi mt-danger" id="mt-d-kirim">Tolak Permintaan</button>
    </div>
</dialog>

<?php include __DIR__ . '/../../includes/Footer.php'; ?>