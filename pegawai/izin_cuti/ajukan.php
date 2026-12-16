<?php
// Bagian backend AWAL =======================
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/Auth.php';
cek_role('pegawai');



// PEGAWAI SEMENTARA: ganti dengan $_SESSION['user_id'] setelah login selesai
$idPegawai = (int)($_SESSION['user_id'] ?? -1);
if ($idPegawai <= 0) {
    header('Location: /auth/login.php');
    exit;
}

$st = $pdo->prepare("SELECT nama FROM users WHERE id = ?");
$st->execute([$idPegawai]);
$pegawai = $st->fetch() ?: ['nama' => 'Pegawai'];

// Ambil riwayat pengajuan izin / cuti pegawai ini (diurutkan dari yang terbaru)
$st = $pdo->prepare("
    SELECT 
        i.jenis, 
        i.tanggal_mulai AS mulai, 
        i.tanggal_selesai AS selesai, 
        i.status_approval AS status, 
        i.alasan, 
        i.lampiran,
        i.diajukan_pada,
        i.alasan_penolakan AS catatan,
        durasi.hari_kerja_terjadwal
    FROM izin_cuti i
    LEFT JOIN LATERAL (
        SELECT COUNT(DISTINCT j.tanggal) AS hari_kerja_terjadwal
        FROM jadwal j
        WHERE j.user_id = i.user_id
          AND j.status = 'terjadwal'
          AND j.shift_id IS NOT NULL
          AND j.tanggal BETWEEN i.tanggal_mulai AND i.tanggal_selesai
    ) durasi ON TRUE
    WHERE i.user_id = ?
    ORDER BY i.diajukan_pada DESC NULLS LAST, i.id DESC
");
$st->execute([$idPegawai]);
$pengajuan = $st->fetchAll() ?: [];

$mulaiTahunIni = date('Y-01-01');
$mulaiTahunDepan = (date('Y') + 1) . '-01-01';

$st = $pdo->prepare("
   SELECT COUNT(DISTINCT j.tanggal)
    FROM jadwal j
    JOIN izin_cuti i
      ON i.user_id = j.user_id
     AND j.tanggal BETWEEN i.tanggal_mulai AND i.tanggal_selesai
    WHERE j.user_id = ?
      AND i.jenis = 'cuti'
      AND i.status_approval IN ('menunggu', 'disetujui')
      AND j.status = 'terjadwal'
      AND j.shift_id IS NOT NULL
      AND j.tanggal >= ?
      AND j.tanggal < ?
");
$st->execute([$idPegawai, $mulaiTahunIni, $mulaiTahunDepan]);
$jumlahCuti = $st->fetchColumn() ?: 0;

$kuotaCuti = 12;
$sisaCuti = $kuotaCuti - $jumlahCuti;

$flash = get_flash();
$old   = $_SESSION['old_izin'] ?? null;
unset($_SESSION['old_izin']);

$hariIni    = new DateTimeImmutable('today');
$tglHariIni = $hariIni->format('Y-m-d');
$BULAN      = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

$jenisOpsi  = ['izin' => 'Izin', 'sakit' => 'Sakit', 'cuti' => 'Cuti'];
$jenisPilih = $old['jenis'] ?? 'izin';
$mulaiIsi   = $old['tanggal_mulai'] ?? $tglHariIni;
$selesaiIsi = $old['tanggal_selesai'] ?? $tglHariIni;
$alasanIsi  = $old['alasan'] ?? '';

$pageTitle    = 'Pengajuan Izin & Cuti';
$pageSubtitle = 'Formulir permohonan izin, sakit, atau cuti karyawan';
$activeMenu   = 'ajukan';
$sidebarRole  = 'pegawai';
$topDate      = 'Hari ini: ' . $hariIni->format('j') . ' ' . $BULAN[(int)$hariIni->format('n')] . ' ' . $hariIni->format('Y');
$namaLogin    = $pegawai['nama'];

// Ikon kecil (isi tag <svg>)
$ikon = [
    'cal'  => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    'note' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
    'clip' => '<path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/>',
    'warn' => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4M12 17h.01"/>',
    'ok'   => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4L12 14.01l-3-3"/>',
];
$svg = fn($k) => '<svg class="pj-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $ikon[$k] . '</svg>';
// Bagian backend AKHIR ======================

// Bagian halaman frontend ==================================
include __DIR__ . '/../../includes/Header.php';
?>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['tipe']) ?>"><?= e($flash['pesan']) ?></div>
<?php endif; ?>

<section class="pf-grid">
    <!-- Kolom 1: Formulir pengajuan izin / cuti -->
    <article class="card dcard">
        <h2>Formulir Pengajuan Izin / Cuti</h2>
        <div class="pf-quota<?= $sisaCuti <= 0 ? ' habis' : '' ?>">
            <?= $svg('cal') ?>
            <span>Sisa cuti tahun ini (hari kerja terjadwal)</span>
            <b><?= max(0, (int) $sisaCuti) ?> <small>/ <?= (int) $kuotaCuti ?> hari kerja</small></b>
        </div>
        <form method="post" action="/pegawai/izin_cuti/simpan.php" class="pf-form" id="pf-form" enctype="multipart/form-data">
            <div class="field">
                <label for="jenis">Tipe Pengajuan</label>
                <select id="jenis" name="jenis" required>
                    <?php foreach ($jenisOpsi as $nilai => $label): ?>
                        <option value="<?= e($nilai) ?>" <?= $jenisPilih === $nilai ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label for="tanggal_mulai">Tanggal Mulai s/d Selesai</label>
                <div class="pf-range">
                    <input type="date" id="tanggal_mulai" name="tanggal_mulai" value="<?= e($mulaiIsi) ?>" required>
                    <span>s/d</span>
                    <input type="date" id="tanggal_selesai" name="tanggal_selesai" value="<?= e($selesaiIsi) ?>" min="<?= e($mulaiIsi) ?>" required>
                </div>
            </div>

            <div class="field">
                <label for="alasan">Alasan Detail</label>
                <textarea id="alasan" name="alasan" rows="4" maxlength="500" required placeholder="Masukkan keterangan medis atau keperluan mendesak..."><?= e($alasanIsi) ?></textarea>
            </div>

            <div class="field">
                <label for="lampiran">
                    Surat / Dokumen Pendukung
                    <span class="up-tag up-tag-opt" id="up-opsional">Opsional</span>
                    <span class="up-tag" id="up-wajib" hidden>Wajib untuk Sakit</span>
                </label>

                <div class="up-drop" id="up-drop" role="button" tabindex="0" aria-label="Pilih file surat atau dokumen">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M17 8l-5-5-5 5M12 3v12"/></svg>
                    <span><b>Pilih file</b> atau tarik ke sini</span>
                    <small>Surat dokter / surat izin · JPG, PNG, atau PDF · maks. 2 MB</small>
                </div>
                <input type="file" id="lampiran" name="lampiran" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" style="display:none;">

                <div class="up-file" id="up-file" hidden>
                    <img id="up-thumb" alt="Preview foto" style="max-width: 60px; max-height: 60px; object-fit: cover; border-radius: 4px;" hidden>
                    <span class="up-pdf" id="up-pdf" hidden>PDF</span>
                    <div class="up-info">
                        <b id="up-nama"></b>
                        <small id="up-ukuran"></small>
                    </div>
                    <button type="button" class="up-remove" id="up-remove" aria-label="Hapus file">×</button>
                </div>
                <p class="up-error" id="up-error" role="alert" hidden></p>
            </div>

            <button type="submit" class="btn pf-submit">Ajukan Permohonan</button>
        </form>
    </article>

    <!-- Kolom 2: Card Status Pengajuan Izin / Cuti -->
    <article class="card dcard">
        <div class="pj-head">
            <h2>Status Pengajuan Izin / Cuti</h2>
        </div>

        <div class="pj-list">
            <?php if (!empty($pengajuan)): ?>
                <?php foreach ($pengajuan as $p):
                    $a = new DateTimeImmutable($p['mulai']);
                    $b = new DateTimeImmutable($p['selesai']);
                    $diajukanPada = !empty($p['diajukan_pada'])
                        ? (new DateTimeImmutable($p['diajukan_pada']))->format('d/m/Y H:i')
                        : 'Waktu pengajuan lama tidak tercatat';
                    $durasi = (int) $p['hari_kerja_terjadwal'];
                    $rentangHari = $a->diff($b)->days + 1;
                    $fmt = fn($d) => $d->format('j') . ' ' . $BULAN[(int)$d->format('n')];
                    $periode = $rentangHari > 1
                        ? $fmt($a) . ' - ' . $fmt($b) . ' ' . $b->format('Y')
                        : $fmt($a) . ' ' . $a->format('Y');
                ?>
                    <section class="pj-item">
                        <div class="pj-top">
                            <b><?= ucfirst(e($p['jenis'])) ?></b>
                            <span class="pj-badge pj-<?= e($p['status']) ?>"><?= e(strtoupper($p['status'])) ?></span>
                        </div>

                        <p class="pj-row"><?= $svg('cal') ?><span><?= e($periode) ?> (<?= $durasi ?> hari kerja terjadwal)</span></p>
                        <p class="pj-row"><span>Diajukan: <?= e($diajukanPada) ?></span></p>
                        <p class="pj-row"><?= $svg('note') ?><span>Alasan: <?= e($p['alasan']) ?></span></p>

                        <?php if (!empty($p['lampiran'])): ?>
                            <p class="pj-row"><?= $svg('clip') ?>
                                <a href="/manager/izin_cuti/file.php?file=<?= rawurlencode($p['lampiran']) ?>" target="_blank" rel="noopener">
                                    Lihat Lampiran
                                </a>
                            </p>
                        <?php endif; ?>

                        <?php if (!empty($p['catatan'])): ?>
                            <div class="pj-note pj-note-<?= e($p['status']) ?>">
                                <?= $svg($p['status'] === 'ditolak' ? 'warn' : 'ok') ?>
                                <div>
                                    <b><?= $p['status'] === 'ditolak' ? 'Alasan Penolakan:' : 'Catatan Manager:' ?></b>
                                    <p><?= e($p['catatan']) ?></p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="pj-empty">Belum ada pengajuan izin atau cuti.</p>
            <?php endif; ?>
        </div>
    </article>
</section>

<script>
(function () {
    var mulai = document.getElementById('tanggal_mulai');
    var selesai = document.getElementById('tanggal_selesai');
    mulai.addEventListener('change', function () {
        selesai.min = mulai.value;
        if (selesai.value < mulai.value) selesai.value = mulai.value;
    });
})();
</script>

<script>
// Unggah surat / dokumen pendukung
(function () {
    var form     = document.getElementById('pf-form');
    var jenis    = document.getElementById('jenis');
    var file     = document.getElementById('lampiran');
    var drop     = document.getElementById('up-drop');
    var box      = document.getElementById('up-file');
    var thumb    = document.getElementById('up-thumb');
    var pdf      = document.getElementById('up-pdf');
    var nama     = document.getElementById('up-nama');
    var ukuran   = document.getElementById('up-ukuran');
    var wajib    = document.getElementById('up-wajib');
    var opsi     = document.getElementById('up-opsional');
    var galat    = document.getElementById('up-error');
    var MAKS     = 2 * 1024 * 1024;
    var TIPE     = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf'];
    var EKSTENSI = ['jpg', 'jpeg', 'png', 'pdf'];

    function ukur(b) {
        return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
    }
    function tampilGalat(teks) {
        galat.textContent = teks;
        galat.hidden = !teks;
        drop.classList.toggle('error', !!teks);
    }
    function kosongkan() {
        file.value = '';
        box.hidden = true;
        thumb.hidden = pdf.hidden = true;
        if (thumb.src && thumb.src.indexOf('blob:') === 0) URL.revokeObjectURL(thumb.src);
        thumb.removeAttribute('src');
    }
    function pilih(f) {
        if (!f) { kosongkan(); return; }

        var ext = f.name.split('.').pop().toLowerCase();
        var tipeValid = TIPE.indexOf(f.type) !== -1 || EKSTENSI.indexOf(ext) !== -1;

        if (!tipeValid) { 
            kosongkan(); 
            tampilGalat('Format file harus JPG, PNG, atau PDF.'); 
            return; 
        }
        if (f.size > MAKS) { 
            kosongkan(); 
            tampilGalat('Ukuran file maksimal 2 MB.'); 
            return; 
        }

        tampilGalat('');
        nama.textContent = f.name;
        ukuran.textContent = ukur(f.size);
        box.hidden = false;

        if (f.type === 'application/pdf' || ext === 'pdf') {
            thumb.hidden = true;
            pdf.hidden = false;
        } else {
            pdf.hidden = true;
            thumb.src = URL.createObjectURL(f);
            thumb.hidden = false;
        }
    }

    function perbaruiTipe() {
        var sakit = jenis.value === 'sakit';
        wajib.hidden = !sakit;
        opsi.hidden = sakit;
        if (!sakit) tampilGalat('');
    }
    jenis.addEventListener('change', perbaruiTipe);

    drop.addEventListener('click', function () { file.click(); });
    drop.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); file.click(); }
    });
    file.addEventListener('change', function () { pilih(file.files[0]); });
    document.getElementById('up-remove').addEventListener('click', kosongkan);

    ['dragenter', 'dragover'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); });
    });
    drop.addEventListener('drop', function (e) {
        if (!e.dataTransfer.files.length) return;
        var dt = new DataTransfer();
        dt.items.add(e.dataTransfer.files[0]);
        file.files = dt.files;
        pilih(file.files[0]);
    });

    form.addEventListener('submit', function (e) {
        if (jenis.value === 'sakit' && !file.files.length) {
            e.preventDefault();
            tampilGalat('Pengajuan sakit wajib melampirkan surat dokter.');
            drop.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });

    perbaruiTipe();
})();
</script>

<?php include __DIR__ . '/../../includes/Footer.php'; ?>
