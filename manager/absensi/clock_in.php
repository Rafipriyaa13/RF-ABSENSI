<?php
// manager/absensi/clock_in.php
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../config/database.php';


cek_role('manager');

$pageTitle    = 'Terminal Clock In';
$pageSubtitle = 'Tempelkan kartu RFID pegawai untuk mencatat jam masuk';
$activeMenu   = 'absensi';

$error = '';
$flash = get_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rfidUid   = strtoupper(trim($_POST['rfid_uid'] ?? ''));
    $jamKini   = date('H:i:s');

    if ($rfidUid === '') {
        $error = 'Silakan tempelkan kartu RFID terlebih dahulu.';
    } else {
        $stmt = $pdo->prepare("SELECT id, nama, kode_pegawai FROM users WHERE rfid_uid = ? AND status = 'aktif'");
        $stmt->execute([$rfidUid]);
        $user = $stmt->fetch();

        if (!$user) {
            $error = 'Kartu RFID tidak valid atau pegawai nonaktif.';
        } else {
            try {
                $pdo->beginTransaction();
                $stKunci = $pdo->prepare("SELECT id FROM users WHERE id = ? AND status = 'aktif' FOR UPDATE");
                $stKunci->execute([(int)$user['id']]);
                if (!$stKunci->fetchColumn()) {
                    $pdo->rollBack();
                    $error = 'Akun pegawai tidak aktif atau tidak ditemukan.';
                } else {
                    $sekarang = new DateTimeImmutable('now');
                    $jamKini = $sekarang->format('H:i:s');
                    $timestamp = $sekarang->format('Y-m-d H:i:s');
                    $kelayakan = cek_kelayakan_clock_in($pdo, (int)$user['id'], $sekarang);
                    $jadwal = $kelayakan['jadwal'];
                    if (!$jadwal) {
                        $pdo->rollBack();
                        $error = $user['nama'] . ': ' . $kelayakan['error'];
                    } else {
                    $mulaiShift = $jadwal['_mulai'];
                    // Sesuai constraint schema.sql: 'tepat_waktu' atau 'terlambat'
                    $statusKehadiran = ($sekarang->setTime((int)$sekarang->format('H'), (int)$sekarang->format('i'), 0) > $mulaiShift) ? 'terlambat' : 'tepat_waktu';

                    try {
                        $ins = $pdo->prepare("
                            INSERT INTO absensi (jadwal_id, user_id, check_in, status_kehadiran)
                            VALUES (?, ?, ?, ?)
                        ");
                        $ins->execute([$jadwal['id'], $user['id'], $timestamp, $statusKehadiran]);
                        $pdo->commit();

                        set_flash('sukses', 'Clock In berhasil: ' . $user['nama'] . ' (' . $user['kode_pegawai'] . ') pukul ' . substr($jamKini, 0, 5) . ' ' . label_zona_waktu() . '.');
                        header('Location: /manager/absensi/clock_in.php');
                        exit;
                    } catch (PDOException $ex) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        $error = 'Gagal menyimpan: ' . $user['nama'] . ' sudah melakukan Clock In hari ini.';
                    }
                    }
                }
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('Gagal mengunci clock-in manager: ' . $ex->getMessage());
                $error = 'Clock-in gagal diproses. Silakan coba lagi.';
            }
        }
    }
}

include __DIR__ . '/../../includes/Header.php';
?>

<div class="form-layout">
    <div class="card form">
        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['tipe']) ?>" role="status"><?= e($flash['pesan']) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <ul class="form-errors"><li><?= e($error) ?></li></ul>
        <?php endif; ?>

        <form method="POST" action="" id="formClockIn" autocomplete="off">
            <section class="fsec">
                <div class="fsec-head">
                    <h2>1. Pindai Kartu</h2>
                    <p>Pastikan kursor aktif di kolom input lalu tempelkan kartu RFID.</p>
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
                    <h2>2. Pratinjau Pegawai</h2>
                    <p>Verifikasi identitas pegawai sebelum menekan tombol Submit.</p>
                </div>
                <div class="fsec-body">
                    <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;padding:16px;display:grid;gap:10px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #e5e7eb;padding-bottom:10px;">
                            <div>
                                <b id="prevNama" style="font-size:16px;display:block;">-</b>
                                <small id="prevKode" style="color:#6b7280;">-</small>
                            </div>
                            <span class="badge hadir" id="prevShift">-</span>
                        </div>
                        <div class="grid2" style="font-size:13px;">
                            <div>
                                <span style="color:#6b7280;display:block;">Jadwal Shift</span>
                                <b id="prevJamShift">-</b>
                            </div>
                            <div>
                                <span style="color:#6b7280;display:block;">Waktu Clock In</span>
                                <b id="prevWaktu" style="color:#166534;">-</b>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <div class="form-actions">
                <a class="btn-ghost" href="/manager/absensi/index.php">Daftar Kehadiran</a>
                <button type="button" class="btn-ghost" id="btnResetScan">Reset Kartu</button>
                <button type="submit" class="btn" id="btnSubmitAbsen" disabled>Submit Clock In</button>
            </div>
        </form>
    </div>

    <aside class="card side">
        <div class="kode-box">
            <small>Waktu Server (<?= e(label_zona_waktu()) ?>)</small>
            <b id="liveClock" style="font-size:28px;font-variant-numeric:tabular-nums;"><?= date('H:i:s') ?></b>
            <span><?= date('l, d F Y') ?></span>
        </div>
        <div>
            <h3>Mode Terminal Manager</h3>
            <ol class="steps">
                <li><b>Tempel Kartu</b>Pegawai menempelkan kartu pada reader USB.</li>
                <li><b>Cek Pratinjau</b>Pastikan nama dan shift pegawai sesuai.</li>
                <li><b>Klik Submit</b>Data tercatat dan layar otomatis siap untuk pegawai berikutnya.</li>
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
    const btnSubmit  = document.getElementById('btnSubmitAbsen');
    const btnReset   = document.getElementById('btnResetScan');
    const liveClock  = document.getElementById('liveClock');

    setInterval(() => {
        if (liveClock) liveClock.textContent = new Intl.DateTimeFormat('en-GB', { timeZone: <?= json_encode($timezone) ?>, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' }).format(new Date());
    }, 1000);

    function resetForm() {
        rfidInput.value = '';
        wrap.classList.remove('filled');
        previewSec.hidden = true;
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
            const res  = await fetch('/manager/absensi/api_cek_rfid.php?tipe=in&uid=' + encodeURIComponent(uid));
            const json = await res.json();

            if (json.ok) {
                wrap.classList.add('filled');
                stateText.style.color = '#166534';
                stateText.textContent = 'Kartu valid. Periksa pratinjau lalu klik Submit.';

                document.getElementById('prevNama').textContent     = json.data.nama;
                document.getElementById('prevKode').textContent     = json.data.kode_pegawai + ' • ' + json.data.jabatan;
                document.getElementById('prevShift').textContent    = json.data.shift;
                document.getElementById('prevJamShift').textContent = json.data.jam_shift;
                document.getElementById('prevWaktu').textContent    = json.data.waktu_sekarang + ' <?= e(label_zona_waktu()) ?>';

                previewSec.hidden = false;
                btnSubmit.disabled = false;
                btnSubmit.focus();
            } else {
                wrap.classList.remove('filled');
                stateText.style.color = '#b91c1c';
                stateText.textContent = json.pesan;
                previewSec.hidden = true;
                btnSubmit.disabled = true;
                rfidInput.select();
            }
        } catch (err) {
            stateText.style.color = '#b91c1c';
            stateText.textContent = 'Gagal terhubung ke server.';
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
