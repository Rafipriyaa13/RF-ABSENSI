<?php
// manager/absensi/clock_out.php
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/Auth.php';
cek_role('manager');   // aktifkan setelah login selesai

cek_role('manager');
date_default_timezone_set('Asia/Jakarta');

$pageTitle    = 'Terminal Clock Out';
$pageSubtitle = 'Tempelkan kartu RFID pegawai untuk mencatat jam pulang';
$activeMenu   = 'absensi';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rfidUid   = strtoupper(trim($_POST['rfid_uid'] ?? ''));
    $hariIni   = date('Y-m-d');

    if ($rfidUid === '') {
        $error = 'Silakan tempelkan kartu RFID terlebih dahulu.';
    } else {
        $stmt = $pdo->prepare("SELECT id, nama, kode_pegawai FROM users WHERE rfid_uid = ? AND status = 'aktif'");
        $stmt->execute([$rfidUid]);
        $user = $stmt->fetch();

        if (!$user) {
            $error = 'Kartu RFID tidak valid.';
        } else {
            // Cari absensi masuk yang masih terbuka, termasuk shift malam yang dimulai kemarin.
            $stmtA = $pdo->prepare("
                SELECT a.id, a.check_in, a.check_out, j.tanggal,
                       s.jam_mulai, s.jam_selesai
                FROM absensi a
                JOIN jadwal j ON a.jadwal_id = j.id
                JOIN shift s ON s.id = j.shift_id
                WHERE a.user_id = ?
                  AND (j.tanggal = ? OR (j.tanggal = ? AND s.jam_selesai <= s.jam_mulai))
                  AND a.check_in IS NOT NULL
                  AND a.check_out IS NULL
                ORDER BY a.check_in DESC
                LIMIT 1
            ");
            $stmtA->execute([$user['id'], $hariIni, date('Y-m-d', strtotime('-1 day'))]);
            $absen = $stmtA->fetch();

            if (!$absen || !$absen['check_in']) {
                $error = $user['nama'] . ' belum memiliki Clock In yang bisa diselesaikan.';
            } else {
                $sekarang = new DateTimeImmutable('now');
                [, $selesaiShift] = jendela_shift($absen['tanggal'], $absen['jam_mulai'], $absen['jam_selesai']);

                $pulangAwal = $sekarang < $selesaiShift;
                $alasanPulangAwal = null;
                if ($pulangAwal) {
                    $alasanPulangAwal = trim((string)($_POST['alasan_pulang_awal'] ?? ''));
                    $panjangAlasan = function_exists('mb_strlen') ? mb_strlen($alasanPulangAwal) : strlen($alasanPulangAwal);
                    if ($panjangAlasan < 5 || $panjangAlasan > 500) {
                        $error = 'Alasan pulang lebih awal harus diisi 5–500 karakter.';
                    }
                }

                if ($error === '') {
                    $timestamp = $sekarang->format('Y-m-d H:i:s');
                    $upd = $pdo->prepare("UPDATE absensi SET check_out = ?, alasan_pulang_awal = ? WHERE id = ? AND check_out IS NULL");
                    $upd->execute([$timestamp, $alasanPulangAwal, $absen['id']]);

                    if ($upd->rowCount() !== 1) {
                        $error = $user['nama'] . ' sudah melakukan Clock Out.';
                    } else {
                        $pesan = $pulangAwal ? 'Pulang lebih awal tercatat' : 'Clock Out berhasil';
                        set_flash('sukses', $pesan . ': ' . $user['nama'] . ' (' . $user['kode_pegawai'] . ') pukul ' . date('H:i', strtotime($timestamp)) . ' WIB.');
                        header('Location: /manager/absensi/clock_out.php');
                        exit;
                    }
                }
            }
        }
    }
}

include __DIR__ . '/../../includes/Header.php';
?>

<div class="form-layout">
    <div class="card form">
        <?php if ($error): ?>
            <ul class="form-errors"><li><?= e($error) ?></li></ul>
        <?php endif; ?>

        <form method="POST" action="" id="formClockOut" autocomplete="off">
            <section class="fsec">
                <div class="fsec-head">
                    <h2>1. Pindai Kartu</h2>
                    <p>Tempelkan kartu RFID pegawai yang akan pulang.</p>
                </div>
                <div class="fsec-body">
                    <div class="field">
                        <label for="rfid_uid">ID Kartu RFID Pegawai</label>
                        <div class="rfid ready" id="rfid-wrap">
                            <span class="rfid-dot"></span>
                            <input type="text" id="rfid_uid" name="rfid_uid"
                                   placeholder="Tempelkan kartu RFID..." maxlength="30" autofocus required>
                        </div>
                        <span class="rfid-state" id="rfid-state">Siap membaca kartu berikutnya.</span>
                    </div>
                </div>
            </section>

            <section class="fsec" id="previewSection" hidden>
                <div class="fsec-head">
                    <h2>2. Pratinjau Kepulangan</h2>
                    <p>Pastikan data jam masuk dan pulang sesuai sebelum Submit.</p>
                </div>
                <div class="fsec-body">
                    <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;padding:16px;display:grid;gap:10px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #e5e7eb;padding-bottom:10px;">
                            <div>
                                <b id="prevNama" style="font-size:16px;display:block;">-</b>
                                <small id="prevKode" style="color:#6b7280;">-</small>
                            </div>
                            <span class="badge" id="prevShift">-</span>
                        </div>
                        <div class="grid2" style="font-size:13px;">
                            <div>
                                <span style="color:#6b7280;display:block;">Jam Masuk</span>
                                <b id="prevJamMasuk">-</b>
                            </div>
                            <div>
                                <span style="color:#6b7280;display:block;">Waktu Clock Out</span>
                                <b id="prevWaktu" style="color:#dc2626;">-</b>
                            </div>
                        </div>
                        <div id="alasanPulangAwalWrap" class="field" style="grid-column:1/-1;" hidden>
                            <label for="alasan_pulang_awal">Alasan pulang lebih awal</label>
                            <textarea id="alasan_pulang_awal" name="alasan_pulang_awal" minlength="5" maxlength="500"></textarea>
                        </div>
                    </div>
                </div>
            </section>

            <div class="form-actions">
                <a class="btn-ghost" href="/manager/absensi/index.php">Daftar Kehadiran</a>
                <button type="button" class="btn-ghost" id="btnResetScan">Reset Kartu</button>
                <button type="submit" class="btn-delete" id="btnSubmitOut" disabled>Submit Clock Out</button>
            </div>
        </form>
    </div>

    <aside class="card side">
        <div class="kode-box">
            <small>Waktu Server (WIB)</small>
            <b id="liveClock" style="font-size:28px;font-variant-numeric:tabular-nums;"><?= date('H:i:s') ?></b>
            <span><?= date('l, d F Y') ?></span>
        </div>
        <div>
            <h3>Mode Terminal Manager</h3>
            <ol class="steps">
                <li><b>Tempel Kartu</b>Pastikan pegawai sudah melakukan Clock In sebelumnya.</li>
                <li><b>Verifikasi Data</b>Periksa jam masuk dan waktu keluar yang tampil.</li>
                <li><b>Klik Submit</b>Data pulang tercatat dan terminal siap untuk pegawai berikutnya.</li>
            </ol>
        </div>
    </aside>
</div>

<script>
(function () {
    const rfidInput  = document.getElementById('rfid_uid');
    const wrap       = document.getElementById('rfid-wrap');
    const stateText  = document.getElementById('rfid-state');
    const previewSec = document.getElementById('previewSection');
    const btnSubmit  = document.getElementById('btnSubmitOut');
    const btnReset   = document.getElementById('btnResetScan');
    const liveClock  = document.getElementById('liveClock');
    const alasanWrap = document.getElementById('alasanPulangAwalWrap');
    const alasanInput = document.getElementById('alasan_pulang_awal');

    setInterval(() => {
        const now = new Date();
        if (liveClock) liveClock.textContent = now.toTimeString().slice(0, 8);
    }, 1000);

    function resetForm() {
        rfidInput.value = '';
        wrap.classList.remove('filled');
        previewSec.hidden = true;
        alasanWrap.hidden = true;
        alasanInput.required = false;
        alasanInput.value = '';
        btnSubmit.disabled = true;
        stateText.style.color = '#6b7280';
        stateText.textContent = 'Siap membaca kartu berikutnya.';
        rfidInput.focus();
    }

    btnReset?.addEventListener('click', resetForm);

    async function cekKartu(uid) {
        if (!uid) return;
        stateText.textContent = 'Memeriksa kartu...';
        btnSubmit.disabled = true;

        try {
            const res  = await fetch('/manager/absensi/api_cek_rfid.php?tipe=out&uid=' + encodeURIComponent(uid));
            const json = await res.json();

            if (json.ok) {
                wrap.classList.add('filled');
                stateText.style.color = '#166534';
                stateText.textContent = json.data.pulang_awal
                    ? 'Pegawai pulang sebelum shift selesai. Isi alasan lalu Submit.'
                    : 'Kartu valid. Klik Submit Clock Out untuk menyelesaikan.';

                document.getElementById('prevNama').textContent     = json.data.nama;
                document.getElementById('prevKode').textContent     = json.data.kode_pegawai + ' • ' + json.data.jabatan;
                document.getElementById('prevShift').textContent    = json.data.shift;
                document.getElementById('prevJamMasuk').textContent = json.data.jam_masuk + ' WIB';
                document.getElementById('prevWaktu').textContent    = json.data.waktu_sekarang + ' WIB';
                alasanWrap.hidden = !json.data.pulang_awal;
                alasanInput.required = json.data.pulang_awal;

                previewSec.hidden = false;
                btnSubmit.disabled = false;
                btnSubmit.focus();
            } else {
                wrap.classList.remove('filled');
                stateText.style.color = '#b91c1c';
                stateText.textContent = json.pesan;
                previewSec.hidden = true;
                alasanWrap.hidden = true;
                alasanInput.required = false;
                alasanInput.value = '';
                btnSubmit.disabled = true;
                rfidInput.select();
            }
        } catch (err) {
            stateText.style.color = '#b91c1c';
            stateText.textContent = 'Gagal terhubung ke server.';
            alasanWrap.hidden = true;
            alasanInput.required = false;
            alasanInput.value = '';
            previewSec.hidden = true;
            btnSubmit.disabled = true;
        }
    }

    rfidInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            rfidInput.value = rfidInput.value.trim().toUpperCase();
            cekKartu(rfidInput.value);
        }
    });

    rfidInput.addEventListener('change', function () {
        rfidInput.value = rfidInput.value.trim().toUpperCase();
        cekKartu(rfidInput.value);
    });
})();
</script>

<?php include __DIR__ . '/../../includes/Footer.php'; ?>