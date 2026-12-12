<?php
// pegawai/tukar_shift/index.php
// CSS ada di assets/css/style.css (bagian "Tukar shift")
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../includes/Auth.php';   // aktifkan setelah login selesai
require_once __DIR__ . '/../../includes/TukarShift.php';
cek_role('pegawai');
kedaluwarsakan_permintaan_tukar_shift($pdo);
date_default_timezone_set('Asia/Jakarta');

$idPegawai = (int)($_SESSION['user_id'] ?? -1);
if ($idPegawai <= 0) {
    header('Location: /auth/login.php');
    exit;
}

// Ambil flash message & input lama (jika gagal validasi dari simpan.php / respons.php)
$flashErrors  = $_SESSION['flash_errors'] ?? [];
$flashSuccess = $_SESSION['flash_success'] ?? null;
$oldInput     = $_SESSION['flash_old'] ?? [];
$oldTolak     = $_SESSION['flash_tolak'] ?? [];
unset($_SESSION['flash_errors'], $_SESSION['flash_success'], $_SESSION['flash_old'], $_SESSION['flash_tolak']);

$BULAN   = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$hariIni = new DateTimeImmutable('today');

$mulaiTanggal = $hariIni->modify('+1 day')->format('Y-m-d');
$batasTanggal = $hariIni->modify('+30 days')->format('Y-m-d');

// 1. Jadwal milik pegawai login
$stJadwal = $pdo->prepare("
    SELECT
        j.id,
        j.tanggal,
        s.nama_shift,
        to_char(s.jam_mulai, 'HH24:MI') || ' - ' || to_char(s.jam_selesai, 'HH24:MI') AS jam
    FROM jadwal j
    JOIN shift s ON s.id = j.shift_id
    WHERE j.user_id = :uid
      AND j.status = 'terjadwal'
      AND j.tanggal BETWEEN :mulai AND :batas
      AND NOT EXISTS (
          SELECT 1
          FROM tukar_shift ts
          WHERE ts.status IN ('menunggu_rekan', 'menunggu_manager')
            AND (ts.jadwal_pemohon = j.id OR ts.jadwal_rekan = j.id)
      )
      AND NOT EXISTS (
          SELECT 1 FROM izin_cuti i
          WHERE i.user_id = j.user_id
            AND i.status_approval IN ('menunggu', 'disetujui')
            AND j.tanggal BETWEEN i.tanggal_mulai AND i.tanggal_selesai
      )
    ORDER BY j.tanggal ASC
");
$stJadwal->execute([
    'uid'   => $idPegawai,
    'mulai' => $mulaiTanggal,
    'batas' => $batasTanggal,
]);
$jadwalSaya = array_map('format_jadwal', $stJadwal->fetchAll(PDO::FETCH_ASSOC));

// 2. Daftar rekan kerja & jadwal mereka yang valid untuk ditukar

$stJabatan = $pdo->prepare("
    SELECT
        jabatan
    FROM users WHERE id = ?
");
$stJabatan->execute([$idPegawai]);
$jabatanSaya = $stJabatan->fetchColumn();
$jabatanSayaNormal = strtolower(trim((string)$jabatanSaya));
if ($jabatanSayaNormal === 'kitchen') $jabatanSayaNormal = 'kitchen staff';

$stRekan = $pdo->prepare("
    SELECT
        u.id   AS user_id,
        u.nama,
        u.jabatan,
        jr.id  AS jadwal_id,
        jr.tanggal,
        s.nama_shift,
        to_char(s.jam_mulai, 'HH24:MI') || ' - ' || to_char(s.jam_selesai, 'HH24:MI') AS jam
    FROM users u
    JOIN jadwal jr ON jr.user_id = u.id
    JOIN shift s   ON s.id = jr.shift_id
    WHERE u.role = 'pegawai'
      AND u.status = 'aktif'
      AND u.id <> :uid_rekan
      AND CASE
            WHEN lower(trim(u.jabatan)) = 'kitchen' THEN 'kitchen staff'
            ELSE lower(trim(u.jabatan))
          END = :jabatanSaya
      AND (u.kontrak_selesai IS NULL OR u.kontrak_selesai >= jr.tanggal)
      AND jr.status = 'terjadwal'
      AND jr.tanggal BETWEEN :mulai AND :batas
      AND NOT EXISTS (
          SELECT 1
          FROM tukar_shift ts
          WHERE ts.status IN ('menunggu_rekan', 'menunggu_manager')
            AND (ts.jadwal_pemohon = jr.id OR ts.jadwal_rekan = jr.id)
      )
      AND NOT EXISTS (
          SELECT 1 FROM izin_cuti i
          WHERE i.user_id = jr.user_id
            AND i.status_approval IN ('menunggu', 'disetujui')
            AND jr.tanggal BETWEEN i.tanggal_mulai AND i.tanggal_selesai
      )
      AND EXISTS (
          SELECT 1
          FROM jadwal js
          WHERE js.user_id = :uid_saya
            AND js.tanggal = jr.tanggal
            AND js.status = 'terjadwal'
            AND js.shift_id <> jr.shift_id
            AND NOT EXISTS (
                SELECT 1 FROM izin_cuti i
                WHERE i.user_id = js.user_id
                  AND i.status_approval IN ('menunggu', 'disetujui')
                  AND js.tanggal BETWEEN i.tanggal_mulai AND i.tanggal_selesai
            )
            AND NOT EXISTS (
                SELECT 1
                FROM tukar_shift ts2
                WHERE ts2.status IN ('menunggu_rekan', 'menunggu_manager')
                  AND (ts2.jadwal_pemohon = js.id OR ts2.jadwal_rekan = js.id)
            )
      )
    ORDER BY u.nama ASC, u.id ASC, jr.tanggal ASC
");
$stRekan->execute([
    'jabatanSaya' => $jabatanSayaNormal,
    'uid_rekan' => $idPegawai,
    'uid_saya'  => $idPegawai,
    'mulai'     => $mulaiTanggal,
    'batas'     => $batasTanggal,
]);

$rekanList       = [];
$jadwalRekanList = [];

foreach ($stRekan->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $uid = (int) $row['user_id'];
    if (!isset($rekanList[$uid])) {
        $rekanList[$uid] = [
            'id'      => $uid,
            'nama'    => $row['nama'],
            'jabatan' => $row['jabatan'] ?? '',
        ];
    }

    $formatted = format_jadwal([
        'id'         => $row['jadwal_id'],
        'tanggal'    => $row['tanggal'],
        'nama_shift' => $row['nama_shift'],
        'jam'        => $row['jam'],
    ]);

    $jadwalRekanList[] = array_merge($formatted, [
        'rekan_id'   => $uid,
        'rekan_nama' => $row['nama'],
    ]);
}

// 3. Permintaan masuk & riwayat pertukaran shift
$stPermintaan = $pdo->prepare("
    SELECT
        ts.id,
        ts.pemohon_id,
        ts.status,
        ts.alasan,
        ts.catatan_penolakan,
        ts.waktu_dibuat,
        up.nama    AS nama_pemohon,
        up.jabatan AS jabatan_pemohon,
        ur.nama    AS nama_rekan,
        ur.jabatan AS jabatan_rekan,
        jp.id      AS jp_id,
        jp.tanggal AS jp_tanggal,
        sp.nama_shift AS jp_nama_shift,
        to_char(sp.jam_mulai, 'HH24:MI') || ' - ' || to_char(sp.jam_selesai, 'HH24:MI') AS jp_jam,
        jr.id      AS jr_id,
        jr.tanggal AS jr_tanggal,
        sr.nama_shift AS jr_nama_shift,
        to_char(sr.jam_mulai, 'HH24:MI') || ' - ' || to_char(sr.jam_selesai, 'HH24:MI') AS jr_jam
    FROM tukar_shift ts
    JOIN users up       ON up.id = ts.pemohon_id
    JOIN users ur       ON ur.id = ts.rekan_id
    JOIN jadwal jp      ON jp.id = ts.jadwal_pemohon
    LEFT JOIN shift sp  ON sp.id = jp.shift_id
    JOIN jadwal jr      ON jr.id = ts.jadwal_rekan
    LEFT JOIN shift sr  ON sr.id = jr.shift_id
    WHERE ts.pemohon_id = :uid_pemohon
       OR ts.rekan_id   = :uid_rekan
    ORDER BY ts.waktu_dibuat DESC, ts.id DESC
    LIMIT 50
");
$stPermintaan->execute([
    'uid_pemohon' => $idPegawai,
    'uid_rekan'   => $idPegawai,
]);

$permintaanMasuk = [];
$riwayat         = [];

foreach ($stPermintaan->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $isKeluar = ((int) $row['pemohon_id'] === $idPegawai);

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

    $catatan = $row['catatan_penolakan'];
    if ($row['status'] === 'disetujui' && $catatan === null) {
        $catatan = 'Disetujui manager. Jadwal sudah diperbarui.';
    }

    $item = [
        'id'            => (int) $row['id'],
        'arah'          => $isKeluar ? 'keluar' : 'masuk',
        'rekan'         => $isKeluar ? $row['nama_rekan'] : $row['nama_pemohon'],
        'rekan_jabatan' => ($isKeluar ? $row['jabatan_rekan'] : $row['jabatan_pemohon']) ?? '',
        'shift_saya'    => $isKeluar ? $shiftPemohon : $shiftRekan,
        'shift_rekan'   => $isKeluar ? $shiftRekan : $shiftPemohon,
        'alasan'        => $row['alasan'],
        'status'        => $row['status'],
        'catatan'       => $catatan,
    ];

    if (!$isKeluar && $row['status'] === 'menunggu_rekan') {
        $permintaanMasuk[] = $item;
    } else {
        $riwayat[] = $item;
    }
}

// Helper tampilan untuk merender kotak pertukaran shift di HTML
$statusMeta = [
    'menunggu_rekan'   => ['Menunggu rekan',   'wait', ['done', 'now',  'todo']],
    'menunggu_manager' => ['Menunggu manager', 'info', ['done', 'done', 'now']],
    'disetujui'        => ['Disetujui',        'ok',   ['done', 'done', 'done']],
    'ditolak_rekan'    => ['Ditolak rekan',    'bad',  ['done', 'fail', 'todo']],
    'ditolak_manager'  => ['Ditolak manager',  'bad',  ['done', 'done', 'fail']],
    'kedaluwarsa'      => ['Kedaluwarsa',      'bad',  []],
];
$namaLangkah = ['Diajukan', 'Setuju rekan', 'Setuju manager'];
$panahSvg    = '<svg class="ts-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 7h13M16 3l4 4-4 4M17 17H4M8 13l-4 4 4 4"/></svg>';

$renderSwapBox = function (array $saya, array $dia, string $namaRekan) use ($panahSvg): string {
    $namaDepan = explode(' ', trim($namaRekan))[0];
    return '<div class="ts-swap">'
        . '<div class="ts-box"><small>Shift kamu</small><b>' . e($saya['label']) . '</b><span>' . e($saya['shift']) . ' (' . e($saya['jam']) . ')</span></div>'
        . $panahSvg
        . '<div class="ts-box"><small>Shift ' . e($namaDepan) . '</small><b>' . e($dia['label']) . '</b><span>' . e($dia['shift']) . ' (' . e($dia['jam']) . ')</span></div>'
        . '</div>';
};

$pageTitle    = 'Tukar Shift';
$pageSubtitle = 'Ajukan pertukaran shift dengan rekan, lalu diteruskan ke manager';
$activeMenu   = 'tukar';
$sidebarRole  = 'pegawai';
$topDate      = 'Hari ini: ' . $hariIni->format('j') . ' ' . $BULAN[(int) $hariIni->format('n')] . ' ' . $hariIni->format('Y');
$namaLogin    = $_SESSION['nama'] ?? 'Pegawai';

include __DIR__ . '/../../includes/Header.php';
?>

<div id="toast" class="toast<?= $flashSuccess ? ' show' : '' ?>" role="status" aria-live="polite">
    <?= $flashSuccess ? e($flashSuccess) : '' ?>
</div>

<section class="ts-grid" id="ts-page">

    <!-- ===== Formulir ===== -->
    <article class="card dcard">
        <h2>Ajukan Tukar Shift</h2>

        <ol class="ts-flow" aria-label="Alur tukar shift">
            <li>Kamu mengajukan</li>
            <li>Rekan menyetujui</li>
            <li>Manager menyetujui</li>
            <li>Jadwal diperbarui</li>
        </ol>

        <ul class="ts-error" id="ts-error" <?= empty($flashErrors) ? 'hidden' : '' ?>>
            <?php foreach ($flashErrors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>

        <form method="post" action="/pegawai/tukar_shift/simpan.php" class="pf-form" id="ts-form">
            <!-- TODO: CSRF — tambahkan input hidden token CSRF di sini -->
            <div class="field">
                <label for="ts-saya">Shift kamu yang ingin ditukar</label>
                <select id="ts-saya" name="shift_saya" required>
                    <option value="">Pilih shift kamu...</option>
                    <?php foreach ($jadwalSaya as $j): ?>
                        <?php $selected = ((int) ($oldInput['shift_saya'] ?? 0) === $j['id']) ? 'selected' : ''; ?>
                        <option value="<?= $j['id'] ?>"
                                data-tanggal="<?= e($j['tanggal']) ?>"
                                data-label="<?= e($j['label']) ?>"
                                data-shift="<?= e($j['shift']) ?>"
                                data-jam="<?= e($j['jam']) ?>"
                                <?= $selected ?>>
                            <?= e($j['label'] . ' · ' . $j['shift'] . ' (' . $j['jam'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label for="ts-rekan">Tukar dengan rekan</label>
                <select id="ts-rekan" name="rekan_id" required>
                    <option value="">Pilih rekan...</option>
                    <?php foreach ($rekanList as $r): ?>
                        <?php $selected = ((int) ($oldInput['rekan_id'] ?? 0) === $r['id']) ? 'selected' : ''; ?>
                        <option value="<?= $r['id'] ?>" <?= $selected ?>>
                            <?= e($r['nama'] . ($r['jabatan'] !== '' ? ' (' . $r['jabatan'] . ')' : '')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label for="ts-shift-rekan">Shift rekan yang diminta</label>
                <select id="ts-shift-rekan" name="shift_rekan" required>
                    <option value="">Pilih shift rekan...</option>
                    <?php foreach ($jadwalRekanList as $jr): ?>
                        <?php $selected = ((int) ($oldInput['shift_rekan'] ?? 0) === $jr['id']) ? 'selected' : ''; ?>
                        <option value="<?= $jr['id'] ?>"
                                data-rekan="<?= $jr['rekan_id'] ?>"
                                data-rekan-nama="<?= e($jr['rekan_nama']) ?>"
                                data-tanggal="<?= e($jr['tanggal']) ?>"
                                data-label="<?= e($jr['label']) ?>"
                                data-shift="<?= e($jr['shift']) ?>"
                                data-jam="<?= e($jr['jam']) ?>"
                                <?= $selected ?>>
                            <?= e($jr['rekan_nama'] . ' — ' . $jr['label'] . ' · ' . $jr['shift'] . ' (' . $jr['jam'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="ts-preview" id="ts-preview" hidden></div>

            <div class="field">
                <label for="ts-alasan">Alasan</label>
                <textarea id="ts-alasan" name="alasan" rows="3" minlength="5" maxlength="300" required
                    placeholder="Contoh: Ada acara keluarga pada tanggal tersebut."><?= e($oldInput['alasan'] ?? '') ?></textarea>
            </div>

            <button type="submit" class="btn pf-submit">Kirim Permintaan</button>
        </form>
    </article>

    <div class="ts-col">
        <!-- ===== Perlu persetujuanmu ===== -->
        <article class="card dcard">
            <h2>
                Perlu Persetujuanmu
                <?php if (count($permintaanMasuk) > 0): ?>
                    <span class="ts-count" id="ts-count"><?= count($permintaanMasuk) ?></span>
                <?php endif; ?>
            </h2>
            <div class="ts-list" id="ts-masuk">
                <?php if (empty($permintaanMasuk)): ?>
                    <p class="ts-empty">Tidak ada permintaan yang menunggu persetujuanmu.</p>
                <?php else: ?>
                    <?php foreach ($permintaanMasuk as $p): ?>
                        <?php
                        $sedangTolak = ((int) ($oldTolak['id'] ?? 0) === $p['id']);
                        $isiCatatan  = $sedangTolak ? ($oldTolak['catatan'] ?? '') : '';
                        ?>
                        <form method="post" action="/pegawai/tukar_shift/respons.php"
                              class="ts-item ts-resp-form"
                              data-rekan="<?= e($p['rekan']) ?>">
                            <input type="hidden" name="id" value="<?= $p['id'] ?>">
                            <!-- TODO: CSRF — tambahkan input hidden token CSRF di sini -->

                            <div class="ts-top">
                                <div>
                                    <b><?= e($p['rekan']) ?></b>
                                    <small><?= e($p['rekan_jabatan']) ?> &middot; mengajak tukar shift</small>
                                </div>
                            </div>

                            <?= $renderSwapBox($p['shift_saya'], $p['shift_rekan'], $p['rekan']) ?>
                            <p class="ts-alasan">Alasan: <?= e($p['alasan']) ?></p>

                            <div class="field ts-tolak-box" <?= $sedangTolak ? '' : 'hidden' ?>>
                                <label for="ts-catatan-<?= $p['id'] ?>">Alasan penolakan</label>
                                <textarea id="ts-catatan-<?= $p['id'] ?>" name="catatan" rows="2"
                                    minlength="5" maxlength="300"
                                    <?= $sedangTolak ? 'required' : '' ?>
                                    placeholder="Tuliskan alasan menolak permintaan ini (min. 5 karakter)..."><?= e($isiCatatan) ?></textarea>
                            </div>

                            <div class="ts-actions">
                                <button type="submit" name="aksi" value="tolak" class="ts-btn ts-btn-no">
                                    <?= $sedangTolak ? 'Konfirmasi Tolak' : 'Tolak' ?>
                                </button>
                                <button type="submit" name="aksi" value="setuju" class="ts-btn ts-btn-yes" formnovalidate>
                                    Setujui
                                </button>
                            </div>
                            <p class="ts-hint">Jika kamu setuju, permintaan diteruskan ke manager.</p>
                        </form>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </article>

        <!-- ===== Riwayat ===== -->
        <article class="card dcard">
            <h2>Riwayat Permintaan</h2>
            <div class="ts-list" id="ts-riwayat">
                <?php if (empty($riwayat)): ?>
                    <p class="ts-empty">Belum ada riwayat permintaan.</p>
                <?php else: ?>
                    <?php foreach ($riwayat as $p): ?>
                        <?php
                        [$labelStatus, $badgeClass, $stepClasses] = $statusMeta[$p['status']] ?? ['Menunggu', 'wait', ['done', 'now', 'todo']];
                        $arahTeks = ($p['arah'] === 'keluar') ? 'Ke ' : 'Dari ';
                        ?>
                        <section class="ts-item">
                            <div class="ts-top">
                                <div>
                                    <b><?= e($arahTeks . $p['rekan']) ?></b>
                                    <small><?= e($p['rekan_jabatan']) ?></small>
                                </div>
                                <span class="ts-badge ts-<?= e($badgeClass) ?>"><?= e($labelStatus) ?></span>
                            </div>
                            <?= $renderSwapBox($p['shift_saya'], $p['shift_rekan'], $p['rekan']) ?>
                            <p class="ts-alasan">Alasan: <?= e($p['alasan']) ?></p>
                            <?php if ($p['status'] !== 'kedaluwarsa'): ?>
                                <ol class="ts-steps">
                                    <?php foreach ($namaLangkah as $i => $namaStep): ?>
                                        <li class="<?= e($stepClasses[$i]) ?>"><i></i><span><?= e($namaStep) ?></span></li>
                                    <?php endforeach; ?>
                                </ol>
                            <?php endif; ?>
                            <?php if (!empty($p['catatan'])): ?>
                                <div class="ts-note ts-note-<?= $p['status'] === 'disetujui' ? 'ok' : 'bad' ?>">
                                    <?= e($p['catatan']) ?>
                                </div>
                            <?php endif; ?>
                        </section>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </article>
    </div>
</section>

<script>
(function () {
    // Sembunyikan toast flash otomatis
    var toastEl = document.getElementById('toast');
    if (toastEl && toastEl.classList.contains('show')) {
        setTimeout(function () { toastEl.classList.remove('show'); }, 2800);
    }

    // Filter opsi shift rekan berdasarkan rekan & tanggal shift yang dipilih
    var selSaya       = document.getElementById('ts-saya');
    var selRekan      = document.getElementById('ts-rekan');
    var selShiftRekan = document.getElementById('ts-shift-rekan');
    var preview       = document.getElementById('ts-preview');

    if (selSaya && selRekan && selShiftRekan) {
        var semuaOpsiRekan = Array.from(selShiftRekan.options).filter(function (opt) {
            return opt.value !== '';
        });

        function perbaruiPratinjau() {
            if (!preview) return;
            var optSaya  = selSaya.options[selSaya.selectedIndex];
            var optRekan = selShiftRekan.options[selShiftRekan.selectedIndex];
            if (!optSaya || !optSaya.value || !optRekan || !optRekan.value) {
                preview.hidden = true;
                return;
            }
            var namaDepan = (optRekan.dataset.rekanNama || 'Rekan').split(' ')[0];
            preview.innerHTML =
                '<div class="ts-swap">' +
                    '<div class="ts-box"><small>Shift kamu</small><b>' + optSaya.dataset.label + '</b><span>' + optSaya.dataset.shift + ' (' + optSaya.dataset.jam + ')</span></div>' +
                    '<svg class="ts-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 7h13M16 3l4 4-4 4M17 17H4M8 13l-4 4 4 4"/></svg>' +
                    '<div class="ts-box"><small>Shift ' + namaDepan + '</small><b>' + optRekan.dataset.label + '</b><span>' + optRekan.dataset.shift + ' (' + optRekan.dataset.jam + ')</span></div>' +
                '</div>';
            preview.hidden = false;
        }

        function filterOpsiRekan() {
            var rekanId = selRekan.value;
            var optSaya = selSaya.options[selSaya.selectedIndex];
            var tglSaya = optSaya && optSaya.value ? optSaya.dataset.tanggal : '';
            var nilaiLama = selShiftRekan.value;

            var cocok = semuaOpsiRekan.filter(function (opt) {
                return (!rekanId || opt.dataset.rekan === rekanId)
                    && (!tglSaya || opt.dataset.tanggal === tglSaya);
            });

            selShiftRekan.replaceChildren(
                selShiftRekan.options[0].cloneNode(true),
                ...cocok.map(function (opt) { return opt.cloneNode(true); })
            );

            if (cocok.some(function (opt) { return opt.value === nilaiLama; })) {
                selShiftRekan.value = nilaiLama;
            }

            perbaruiPratinjau();
        }

        selSaya.addEventListener('change', filterOpsiRekan);
        selRekan.addEventListener('change', filterOpsiRekan);
        selShiftRekan.addEventListener('change', perbaruiPratinjau);
        filterOpsiRekan();
    }

    // Handler dua langkah untuk tombol Tolak & konfirmasi untuk Setujui / Tolak
    document.querySelectorAll('.ts-resp-form').forEach(function (respForm) {
        var tolakBox  = respForm.querySelector('.ts-tolak-box');
        var textarea  = tolakBox ? tolakBox.querySelector('textarea') : null;
        var btnTolak  = respForm.querySelector('button[name="aksi"][value="tolak"]');
        var namaRekan = respForm.dataset.rekan || 'rekan';

        if (btnTolak && tolakBox && textarea) {
            btnTolak.addEventListener('click', function (e) {
                if (tolakBox.hidden) {
                    e.preventDefault();
                    tolakBox.hidden = false;
                    textarea.required = true;
                    btnTolak.textContent = 'Konfirmasi Tolak';
                    textarea.focus();
                }
            });
        }

        respForm.addEventListener('submit', function (e) {
            var submitter = e.submitter;
            if (!submitter) return;

            if (submitter.value === 'setuju') {
                if (textarea) textarea.required = false;
                if (!confirm('Setujui tukar shift dengan ' + namaRekan + '? Permintaan akan diteruskan ke manager.')) {
                    e.preventDefault();
                }
            } else if (submitter.value === 'tolak') {
                if (!confirm('Tolak permintaan tukar shift dari ' + namaRekan + '?')) {
                    e.preventDefault();
                }
            }
        });
    });
})();
</script>

<?php include __DIR__ . '/../../includes/Footer.php'; ?>
