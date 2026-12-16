<?php
// Bagian backend AWAL =======================
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/Auth.php';
cek_role('manager');   // aktifkan setelah login selesai

/* =====================================================================
 * KONTRAK DATA (untuk backend)
 * URL: edit.php?kode=pagi   (kode shift, tidak boleh berubah saat edit)
 * FORM (POST ke halaman ini): nama, ket, mulai (HH:MM), selesai (HH:MM)
 *
 *  $id    kode shift yang sedang diedit.
 *  $old     ['nama'=>, 'ket'=>, 'mulai'=>, 'selesai'=>]  data shift dari database
 *           (atau isian terakhir saat validasi gagal).
 *  $errors  array of string. Isi jika validasi gagal.
 *
 * Jika kode tidak ditemukan: set_flash('error', 'Shift tidak ditemukan.'); header('Location: ../jadwal/index.php'); exit;
 * Setelah sukses simpan:     set_flash('sukses', '...'); header('Location: ../jadwal/index.php'); exit;
 * ===================================================================== */
$id = (string) ($_GET['id'] ?? '');
$errors = [];

$stmt = $pdo->prepare("SELECT * FROM shift WHERE id = ?");
$stmt->execute([$id]);
$shift = $stmt->fetch();

if (!$shift) {
    set_flash('error', 'Data shift tidak ditemukan.');
    header('Location: ../jadwal/index.php');
    exit;
}

$stJadwalTerkait = $pdo->prepare('SELECT COUNT(*) FROM jadwal WHERE shift_id = ?');
$stJadwalTerkait->execute([$id]);
$jumlahJadwalTerkait = (int) $stJadwalTerkait->fetchColumn();
$shiftSudahDipakai = $jumlahJadwalTerkait > 0;

$old = [
    'nama' => $shift['nama_shift'],
    'ket' => $shift['keterangan'],
    'mulai' => $shift['jam_mulai'],
    'selesai' => $shift['jam_selesai']
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($old as $k => $_) {
        $old[$k] = trim($_POST[$k] ?? $old[$k]);
    }
    if ($shiftSudahDipakai) {
        // Jadwal yang sudah ada tidak boleh berubah maknanya; keterangan tetap bisa dikelola.
        $old['nama'] = $shift['nama_shift'];
        $old['mulai'] = $shift['jam_mulai'];
        $old['selesai'] = $shift['jam_selesai'];
    }

    // === VALIDASI ===
    // 1) Nama wajib diisi
    if (!$shiftSudahDipakai && $old['nama'] === '') {
        $errors[] = 'Nama shift wajib diisi.';
    } elseif (!$shiftSudahDipakai && (function_exists('mb_strlen') ? mb_strlen($old['nama'], 'UTF-8') : strlen($old['nama'])) > 20) {
        $errors[] = 'Nama shift maksimal 20 karakter.';
    }

    // 2) Jam mulai & selesai wajib terisi dan berformat HH:MM
    $polaJam = '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';

    $panjangKet = function_exists('mb_strlen') ? mb_strlen($old['ket'], 'UTF-8') : strlen($old['ket']);
    if ($old['ket'] === '' || $panjangKet > 500) {
        $errors[] = 'Keterangan shift wajib diisi dan maksimal 500 karakter.';
    }

    if (!$shiftSudahDipakai && $old['mulai'] === '') {
        $errors[] = 'Jam mulai wajib diisi.';
    } elseif (!$shiftSudahDipakai && !preg_match($polaJam, $old['mulai'])) {
        $errors[] = 'Format jam mulai tidak valid (contoh: 07:00).';
    }

    if (!$shiftSudahDipakai && $old['selesai'] === '') {
        $errors[] = 'Jam selesai wajib diisi.';
    } elseif (!$shiftSudahDipakai && !preg_match($polaJam, $old['selesai'])) {
        $errors[] = 'Format jam selesai tidak valid (contoh: 15:00).';
    }

    // 3) Jam mulai tidak boleh sama dengan jam selesai
    //    (selesai < mulai tetap BOLEH, untuk shift yang lewat tengah malam)
    if (
        !$shiftSudahDipakai && $old['mulai'] !== '' && $old['selesai'] !== ''
        && $old['mulai'] === $old['selesai']
    ) {
        $errors[] = 'Jam mulai dan jam selesai tidak boleh sama.';
    }

    if (!$errors) {
        $sukses = false;
        try {
            $updateStmt = $pdo->prepare("
                UPDATE shift 
                SET nama_shift = ?, keterangan = ?, jam_mulai = ?, jam_selesai = ?
                WHERE id = ?
            ");
            $updateStmt->execute([
                $old['nama'],
                $old['ket'],
                $old['mulai'],
                $old['selesai'],
                $id
            ]);
            $sukses = true;
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23505') {
                $errors[] = 'Nama shift tersebut sudah digunakan. Pilih nama lain.';
            } else {
                $errors[] = $shiftSudahDipakai
                    ? 'Gagal memperbarui keterangan shift. Silakan coba lagi.'
                    : 'Gagal memperbarui data shift. Silakan coba lagi.';
            }
            error_log('edit shift gagal: ' . $ex->getMessage());
        }

        if ($sukses) {
            set_flash('sukses', 'Shift "' . $old['nama'] . '" berhasil diperbarui.');
            header('Location: ../jadwal/index.php');
            exit;
        }
    }
}

$pageTitle = 'Edit Shift';
$pageSubtitle = 'Ubah konfigurasi shift ' . $old['nama'];
$activeMenu = 'jadwal';
// Bagian backend AKHIR ======================
//============================================

// Bagian halaman frontend ==================================
include __DIR__ . '/../../includes/Header.php'; ?>

<div style="max-width: 760px">
    <form method="post" action="" class="card form" autocomplete="off">
        <?php if ($shiftSudahDipakai): ?>
            <div class="alert alert-error" role="alert">
                Shift ini dipakai di <?= $jumlahJadwalTerkait ?> jadwal. Nama dan jam kerja dikunci; keterangan tetap dapat diubah.
            </div>
        <?php endif; ?>
        <?php if (!empty($errors)): ?>
            <ul class="form-errors">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <section class="fsec">
            <div class="fsec-head">
                <h2>Informasi Shift</h2>
                <p>Kode internal: <b><?= e($id) ?></b>. Kode tidak berubah karena dipakai oleh data jadwal.</p>
            </div>
            <div class="fsec-body">
                <div class="field">
                    <label for="nama">Nama Shift</label>
                    <input type="text" id="nama" name="nama" maxlength="20" value="<?= e($old['nama']) ?>" required
                        <?= $shiftSudahDipakai ? 'disabled' : '' ?>
                        autofocus>
                </div>
                <div class="field">
                    <label for="ket">Keterangan Shift</label>
                    <textarea id="ket" name="ket" maxlength="500" rows="3" required><?= e($old['ket']) ?></textarea>
                </div>
            </div>
        </section>

        <section class="fsec">
            <div class="fsec-head">
                <h2>Jam Kerja</h2>
                <p>Untuk shift yang melewati tengah malam, jam selesai boleh lebih kecil dari jam mulai (cth. 23:00 –
                    07:00).</p>
            </div>
            <div class="fsec-body">
                <div class="grid2">
                    <div class="field">
                        <label for="mulai">Jam Mulai</label>
                        <input type="time" id="mulai" name="mulai" value="<?= e($old['mulai']) ?>" required
                            <?= $shiftSudahDipakai ? 'disabled' : '' ?>>
                    </div>
                    <div class="field">
                        <label for="selesai">Jam Selesai</label>
                        <input type="time" id="selesai" name="selesai" value="<?= e($old['selesai']) ?>" required
                            <?= $shiftSudahDipakai ? 'disabled' : '' ?>>
                    </div>
                </div>
                <p class="hint" id="durasi" aria-live="polite"></p>
            </div>
        </section>

        <div class="form-actions">
            <a class="btn-ghost" href="../jadwal/index.php">Batal</a>
            <button type="submit" class="btn"><?= $shiftSudahDipakai ? 'Simpan Keterangan' : 'Simpan Perubahan' ?></button>
        </div>
    </form>
</div>

<script>
    (function () {
        var mulai = document.getElementById('mulai'), selesai = document.getElementById('selesai'), el = document.getElementById('durasi');
        function hitung() {
            var m = mulai.value, s = selesai.value;
            if (!m || !s || m === s) { el.textContent = ''; return; }
            var a = m.split(':'), b = s.split(':');
            var menit = (+b[0] * 60 + +b[1]) - (+a[0] * 60 + +a[1]);
            if (menit <= 0) menit += 1440;
            var j = Math.floor(menit / 60), r = menit % 60;
            el.textContent = 'Durasi: ' + j + ' jam' + (r ? ' ' + r + ' menit' : '') + (s < m ? ' (melewati tengah malam)' : '');
        }
        mulai.addEventListener('input', hitung);
        selesai.addEventListener('input', hitung);
        hitung();
    })();
</script>

<?php include __DIR__ . '/../../includes/Footer.php'; ?>
