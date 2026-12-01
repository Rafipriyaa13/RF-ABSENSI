<?php
// pegawai/tukar_shift.php  (FRONTEND SAJA, data masih dummy)
// CSS ada di assets/css/style.css (bagian "Tukar shift"), JS ada di bagian bawah file ini.
require_once __DIR__ . '/../includes/Functions.php';
// require_once __DIR__ . '/../includes/Auth.php';
// cek_role('pegawai');   // aktifkan setelah login selesai

date_default_timezone_set('Asia/Jakarta');

$HARI  = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
$BULAN = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$hariIni = new DateTimeImmutable('today');

/*
 * ===== DATA DUMMY (backend cukup mengisi tiga array ini) =====
 *
 * Satu "shift" selalu berbentuk:
 *   ['id' => id jadwal, 'tanggal' => 'Y-m-d', 'label' => 'Rab, 2 Des', 'shift' => 'Shift Pagi', 'jam' => '07:30 - 12:30']
 *
 * $jadwalSaya : jadwal shift milik pegawai yang login (hanya yang akan datang)
 * $rekan      : rekan kerja beserta jadwal mendatang mereka
 *               ['id', 'nama', 'jabatan', 'jadwal' => [shift, ...]]
 * $permintaan : semua permintaan tukar shift yang melibatkan pegawai ini
 *   arah   : 'keluar' (diajukan pegawai ini) | 'masuk' (diajukan rekan ke pegawai ini)
 *   rekan  : nama rekan, rekan_jabatan
 *   shift_saya / shift_rekan : bentuk "shift" di atas
 *   status : menunggu_rekan | menunggu_manager | disetujui | ditolak_rekan | ditolak_manager
 *   catatan: alasan penolakan (atau null)
 *
 * Alur: pegawai mengajukan -> rekan menyetujui -> diteruskan ke manager -> jadwal diperbarui.
 */
$SHIFT = ['pagi' => ['Shift Pagi', '07:30 - 12:30'], 'sore' => ['Shift Sore', '15:30 - 21:30']];

$buat = function (int $id, int $selisih, string $kode) use ($hariIni, $HARI, $BULAN, $SHIFT) {
    $d = $hariIni->modify(sprintf('%+d days', $selisih));
    return [
        'id'      => $id,
        'tanggal' => $d->format('Y-m-d'),
        'label'   => $HARI[(int) $d->format('w')] . ', ' . $d->format('j') . ' ' . $BULAN[(int) $d->format('n')],
        'shift'   => $SHIFT[$kode][0],
        'jam'     => $SHIFT[$kode][1],
    ];
};

$jadwalSaya = [
    $buat(11, 1, 'pagi'), $buat(12, 2, 'sore'), $buat(13, 4, 'pagi'),
    $buat(14, 5, 'sore'), $buat(15, 6, 'pagi'),
];

$rekan = [
    ['id' => 2, 'nama' => 'Feno Zikrillah', 'jabatan' => 'Crew',
     'jadwal' => [$buat(21, 1, 'sore'), $buat(22, 3, 'pagi'), $buat(23, 5, 'pagi')]],
    ['id' => 3, 'nama' => 'Rizky Prasetio', 'jabatan' => 'Crew',
     'jadwal' => [$buat(31, 2, 'pagi'), $buat(32, 4, 'sore'), $buat(33, 6, 'sore')]],
    ['id' => 4, 'nama' => 'Zhafran Andhana Fandra', 'jabatan' => 'Kitchen Staff',
     'jadwal' => [$buat(41, 1, 'pagi'), $buat(42, 3, 'sore'), $buat(43, 5, 'sore')]],
];

$permintaan = [
    // Perlu persetujuan pegawai ini
    ['id' => 101, 'arah' => 'masuk', 'rekan' => 'Feno Zikrillah', 'rekan_jabatan' => 'Crew',
     'shift_saya' => $buat(13, 4, 'pagi'), 'shift_rekan' => $buat(22, 3, 'pagi'),
     'alasan' => 'Ada acara keluarga, mohon bantuannya untuk bertukar.', 'status' => 'menunggu_rekan', 'catatan' => null],
    ['id' => 102, 'arah' => 'masuk', 'rekan' => 'Rizky Prasetio', 'rekan_jabatan' => 'Crew',
     'shift_saya' => $buat(12, 2, 'sore'), 'shift_rekan' => $buat(31, 2, 'pagi'),
     'alasan' => 'Perlu mengantar orang tua ke dokter pada sore hari.', 'status' => 'menunggu_rekan', 'catatan' => null],
    // Diajukan pegawai ini
    ['id' => 201, 'arah' => 'keluar', 'rekan' => 'Zhafran Andhana Fandra', 'rekan_jabatan' => 'Kitchen Staff',
     'shift_saya' => $buat(14, 5, 'sore'), 'shift_rekan' => $buat(43, 5, 'sore'),
     'alasan' => 'Ada keperluan keluarga di sore hari.', 'status' => 'menunggu_rekan', 'catatan' => null],
    ['id' => 202, 'arah' => 'keluar', 'rekan' => 'Feno Zikrillah', 'rekan_jabatan' => 'Crew',
     'shift_saya' => $buat(15, 6, 'pagi'), 'shift_rekan' => $buat(23, 5, 'pagi'),
     'alasan' => 'Ingin mengikuti acara kampus.', 'status' => 'menunggu_manager', 'catatan' => null],
    ['id' => 203, 'arah' => 'keluar', 'rekan' => 'Rizky Prasetio', 'rekan_jabatan' => 'Crew',
     'shift_saya' => $buat(1, -2, 'pagi'), 'shift_rekan' => $buat(2, -3, 'sore'),
     'alasan' => 'Menghadiri wisuda saudara.', 'status' => 'disetujui', 'catatan' => 'Disetujui manager. Jadwal sudah diperbarui.'],
    ['id' => 204, 'arah' => 'keluar', 'rekan' => 'Zhafran Andhana Fandra', 'rekan_jabatan' => 'Kitchen Staff',
     'shift_saya' => $buat(3, -4, 'sore'), 'shift_rekan' => $buat(4, -5, 'pagi'),
     'alasan' => 'Ada janji kontrol kesehatan.', 'status' => 'ditolak_rekan', 'catatan' => 'Maaf, di hari itu saya sudah ada acara.'],
    ['id' => 205, 'arah' => 'keluar', 'rekan' => 'Feno Zikrillah', 'rekan_jabatan' => 'Crew',
     'shift_saya' => $buat(5, -6, 'pagi'), 'shift_rekan' => $buat(6, -7, 'pagi'),
     'alasan' => 'Keperluan mendadak.', 'status' => 'ditolak_manager', 'catatan' => 'Jumlah pegawai pada shift tersebut tidak mencukupi.'],
    ['id' => 103, 'arah' => 'masuk', 'rekan' => 'Rizky Prasetio', 'rekan_jabatan' => 'Crew',
     'shift_saya' => $buat(7, -8, 'sore'), 'shift_rekan' => $buat(8, -9, 'pagi'),
     'alasan' => 'Perlu istirahat setelah lembur.', 'status' => 'menunggu_manager', 'catatan' => null],
];

$pageTitle    = 'Tukar Shift';
$pageSubtitle = 'Ajukan pertukaran shift dengan rekan, lalu diteruskan ke manager';
$activeMenu   = 'tukar';
$sidebarRole  = 'pegawai';
$topDate      = 'Hari ini: ' . $hariIni->format('j') . ' ' . $BULAN[(int) $hariIni->format('n')] . ' ' . $hariIni->format('Y');
$namaLogin    = $_SESSION['nama'] ?? 'Pegawai';

include __DIR__ . '/../includes/Header.php';
?>

<div id="toast" class="toast" role="status" aria-live="polite"></div>

<section class="ts-grid" id="ts-root"
         data-jadwal="<?= e(json_encode($jadwalSaya, JSON_UNESCAPED_UNICODE)) ?>"
         data-rekan="<?= e(json_encode($rekan, JSON_UNESCAPED_UNICODE)) ?>"
         data-permintaan="<?= e(json_encode($permintaan, JSON_UNESCAPED_UNICODE)) ?>">

    <!-- ===== Formulir ===== -->
    <article class="card dcard">
        <h2>Ajukan Tukar Shift</h2>

        <ol class="ts-flow" aria-label="Alur tukar shift">
            <li>Kamu mengajukan</li>
            <li>Rekan menyetujui</li>
            <li>Manager menyetujui</li>
            <li>Jadwal diperbarui</li>
        </ol>

        <ul class="ts-error" id="ts-error" hidden></ul>

        <!-- data-demo: hapus atribut ini saat backend sudah siap supaya form benar-benar terkirim -->
        <form method="post" action="/pegawai/tukar_shift/simpan.php" class="pf-form" id="ts-form" data-demo="1" novalidate>
            <div class="field">
                <label for="ts-saya">Shift kamu yang ingin ditukar</label>
                <select id="ts-saya" name="shift_saya" required>
                    <option value="">Pilih shift kamu...</option>
                </select>
            </div>

            <div class="field">
                <label for="ts-rekan">Tukar dengan rekan</label>
                <select id="ts-rekan" name="rekan_id" required>
                    <option value="">Pilih rekan...</option>
                </select>
            </div>

            <div class="field">
                <label for="ts-shift-rekan">Shift rekan yang diminta</label>
                <select id="ts-shift-rekan" name="shift_rekan" required disabled>
                    <option value="">Pilih rekan terlebih dahulu</option>
                </select>
            </div>

            <div class="ts-preview" id="ts-preview" hidden></div>

            <div class="field">
                <label for="ts-alasan">Alasan</label>
                <textarea id="ts-alasan" name="alasan" rows="3" maxlength="300" required placeholder="Contoh: Ada acara keluarga pada tanggal tersebut."></textarea>
            </div>

            <button type="submit" class="btn pf-submit">Kirim Permintaan</button>
        </form>
    </article>

    <div class="ts-col">
        <!-- ===== Perlu persetujuanmu ===== -->
        <article class="card dcard">
            <h2>Perlu Persetujuanmu <span class="ts-count" id="ts-count" hidden>0</span></h2>
            <div class="ts-list" id="ts-masuk"></div>
        </article>

        <!-- ===== Riwayat ===== -->
        <article class="card dcard">
            <h2>Riwayat Permintaan</h2>
            <div class="ts-list" id="ts-riwayat"></div>
        </article>
    </div>
</section>

<?php include __DIR__ . '/../includes/Footer.php'; ?>