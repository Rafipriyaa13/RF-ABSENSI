<?php
// manager/izin_cuti/index.php
require_once __DIR__ . '/../../includes/Functions.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/Auth.php';
cek_role('manager');   // aktifkan setelah login selesai

$pageTitle = 'Izin / Cuti';
$pageSubtitle = 'Tinjau dan setujui pengajuan izin & cuti pegawai';
$activeMenu = 'izin';
$topAction = null;

// 1. TANGKAP & VALIDASI INPUT FILTER
$tabValid = ['semua', 'menunggu', 'disetujui', 'ditolak'];
$tab = in_array($_GET['tab'] ?? '', $tabValid, true) ? $_GET['tab'] : 'semua';
$q = trim($_GET['q'] ?? '');

$limit = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

// 2. PROSES PERSETUJUAN / PENOLAKAN (METHOD POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $izin_id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    $status = $_POST['status'] ?? '';
    $alasan = trim($_POST['alasan_penolakan'] ?? '');

    $backTab = in_array($_POST['tab'] ?? '', $tabValid, true) ? $_POST['tab'] : 'semua';
    $backQ = trim($_POST['q'] ?? '');
    $backPage = max(1, (int) ($_POST['page'] ?? 1));

    if (!$izin_id || !in_array($status, ['disetujui', 'ditolak'], true)) {
        set_flash('error', 'Permintaan aksi tidak valid.');
    } elseif ($status === 'ditolak' && $alasan === '') {
        set_flash('error', 'Alasan penolakan wajib diisi.');
    } else {
        try {
            $pdo->beginTransaction();
            $stPengajuan = $pdo->prepare("
                SELECT id, user_id, jenis, tanggal_mulai, tanggal_selesai, status_approval
                FROM izin_cuti
                WHERE id = :id
                FOR UPDATE
            ");
            $stPengajuan->execute(['id' => $izin_id]);
            $pengajuan = $stPengajuan->fetch(PDO::FETCH_ASSOC);

            if (!$pengajuan || $pengajuan['status_approval'] !== 'menunggu') {
                $pdo->rollBack();
                set_flash('error', 'Pengajuan tidak ditemukan atau sudah diproses sebelumnya.');
            } else {
                $stKunciPegawai = $pdo->prepare('SELECT id FROM users WHERE id = :id FOR UPDATE');
                $stKunciPegawai->execute(['id' => (int)$pengajuan['user_id']]);
                if (!$stKunciPegawai->fetchColumn()) {
                    $pdo->rollBack();
                    set_flash('error', 'Pegawai pengaju tidak ditemukan.');
                } else {
                    $alasanGagal = null;
                    if ($status === 'disetujui') {
                        $stSudahAbsen = $pdo->prepare(<<<'SQL'
                            SELECT 1
                            FROM absensi a
                            JOIN jadwal j ON j.id = a.jadwal_id
                            WHERE a.user_id = :user_id
                              AND a.check_in IS NOT NULL
                              AND a.check_in <= CURRENT_TIMESTAMP
                              AND j.tanggal BETWEEN :mulai AND :selesai
                            LIMIT 1
                        SQL);
                        $stSudahAbsen->execute([
                            'user_id' => (int)$pengajuan['user_id'],
                            'mulai' => $pengajuan['tanggal_mulai'],
                            'selesai' => $pengajuan['tanggal_selesai'],
                        ]);
                        if ($stSudahAbsen->fetchColumn()) {
                            $alasanGagal = 'Pengajuan tidak dapat disetujui karena pegawai sudah clock-in pada salah satu tanggal pengajuan.';
                        }

                        $stTumpangTindih = $pdo->prepare("
                            SELECT 1
                            FROM izin_cuti
                            WHERE user_id = :user_id
                              AND id <> :id
                              AND status_approval IN ('menunggu', 'disetujui')
                              AND tanggal_mulai <= :selesai
                              AND tanggal_selesai >= :mulai
                            LIMIT 1
                        ");
                        $stTumpangTindih->execute([
                            'user_id' => (int)$pengajuan['user_id'],
                            'id' => $izin_id,
                            'mulai' => $pengajuan['tanggal_mulai'],
                            'selesai' => $pengajuan['tanggal_selesai'],
                        ]);
                        if ($alasanGagal === null && $stTumpangTindih->fetchColumn()) {
                            $alasanGagal = 'Pengajuan bertumpang tindih dengan izin/cuti aktif lain dan tidak dapat disetujui.';
                        }

                        $stTukarAktif = $pdo->prepare("
                            SELECT 1
                            FROM tukar_shift ts
                            JOIN jadwal jp ON jp.id = ts.jadwal_pemohon
                            JOIN jadwal jr ON jr.id = ts.jadwal_rekan
                            WHERE ts.status IN ('menunggu_rekan', 'menunggu_manager')
                              AND ((jp.user_id = :user_a AND jp.tanggal > CURRENT_DATE AND jp.tanggal BETWEEN :mulai_a AND :selesai_a)
                                OR (jr.user_id = :user_b AND jr.tanggal > CURRENT_DATE AND jr.tanggal BETWEEN :mulai_b AND :selesai_b))
                            LIMIT 1
                        ");
                        $stTukarAktif->execute([
                            'user_a' => (int)$pengajuan['user_id'],
                            'user_b' => (int)$pengajuan['user_id'],
                            'mulai_a' => $pengajuan['tanggal_mulai'],
                            'selesai_a' => $pengajuan['tanggal_selesai'],
                            'mulai_b' => $pengajuan['tanggal_mulai'],
                            'selesai_b' => $pengajuan['tanggal_selesai'],
                        ]);
                        if ($alasanGagal === null && $stTukarAktif->fetchColumn()) {
                            $alasanGagal = 'Pengajuan tidak dapat disetujui karena tanggalnya masih terlibat dalam tukar shift aktif. Selesaikan tukar shift terlebih dahulu.';
                        }

                        // Pastikan pegawai yang tidak masuk tidak membuat shift terkait
                        // turun di bawah komposisi minimum yang ditetapkan.
                        if ($alasanGagal === null) {
                            $stJadwalTarget = $pdo->prepare("
                                SELECT DISTINCT j.tanggal, j.shift_id, s.nama_shift
                                FROM jadwal j
                                JOIN shift s ON s.id = j.shift_id
                                WHERE j.user_id = :user_id
                                  AND j.tanggal BETWEEN :mulai AND :selesai
                                  AND j.status = 'terjadwal'
                                  AND j.shift_id IS NOT NULL
                            ");
                            $stJadwalTarget->execute([
                                'user_id' => (int)$pengajuan['user_id'],
                                'mulai' => $pengajuan['tanggal_mulai'],
                                'selesai' => $pengajuan['tanggal_selesai'],
                            ]);
                            $jadwalTerdampak = $stJadwalTarget->fetchAll(PDO::FETCH_ASSOC);

                            $stKomposisi = $pdo->prepare("
                                SELECT j.tanggal, j.shift_id, lower(trim(u.jabatan)) AS jabatan, COUNT(*) AS jumlah
                                FROM jadwal j
                                JOIN users u ON u.id = j.user_id
                                WHERE j.tanggal BETWEEN :mulai AND :selesai
                                  AND j.status = 'terjadwal'
                                  AND j.shift_id IS NOT NULL
                                  AND u.status = 'aktif'
                                  AND j.user_id <> :user_id
                                  AND NOT EXISTS (
                                      SELECT 1 FROM izin_cuti ic
                                      WHERE ic.user_id = j.user_id
                                        AND ic.status_approval = 'disetujui'
                                        AND j.tanggal BETWEEN ic.tanggal_mulai AND ic.tanggal_selesai
                                  )
                                GROUP BY j.tanggal, j.shift_id, lower(trim(u.jabatan))
                            ");
                            $stKomposisi->execute([
                                'mulai' => $pengajuan['tanggal_mulai'],
                                'selesai' => $pengajuan['tanggal_selesai'],
                                'user_id' => (int)$pengajuan['user_id'],
                            ]);
                            $jumlahPerShift = [];
                            foreach ($stKomposisi->fetchAll(PDO::FETCH_ASSOC) as $r) {
                                $role = $r['jabatan'] === 'kitchen' ? 'kitchen staff' : $r['jabatan'];
                                $jumlahPerShift[substr((string)$r['tanggal'], 0, 10)][(int)$r['shift_id']][$role] = (int)$r['jumlah'];
                            }

                            $minimumShift = ['crew' => 1, 'cashier' => 1, 'kitchen staff' => 2];
                            foreach ($jadwalTerdampak as $j) {
                                $tanggal = substr((string)$j['tanggal'], 0, 10);
                                $shiftId = (int)$j['shift_id'];
                                foreach ($minimumShift as $role => $minimal) {
                                    $jumlah = $jumlahPerShift[$tanggal][$shiftId][$role] ?? 0;
                                    if ($jumlah < $minimal) {
                                        $namaRole = $role === 'kitchen staff' ? 'Kitchen Staff' : ucfirst($role);
                                        $alasanGagal = 'Tidak dapat disetujui: Shift ' . $j['nama_shift'] . ' tanggal ' . $tanggal
                                            . ' akan kekurangan ' . $namaRole . ' (minimal ' . $minimal . ' orang).';
                                        break 2;
                                    }
                                }
                            }
                        }

                        if ($alasanGagal === null && $pengajuan['jenis'] === 'cuti') {
                            $tahun = (int)substr((string)$pengajuan['tanggal_mulai'], 0, 4);
                            $awalTahun = sprintf('%04d-01-01', $tahun);
                            $awalTahunBerikut = sprintf('%04d-01-01', $tahun + 1);
                            $stCutiLain = $pdo->prepare("
                                SELECT COUNT(DISTINCT j.tanggal)
                                FROM jadwal j
                                JOIN izin_cuti i
                                  ON i.user_id = j.user_id
                                 AND j.tanggal BETWEEN i.tanggal_mulai AND i.tanggal_selesai
                                WHERE j.user_id = :user_id
                                  AND i.id <> :izin_id
                                  AND i.jenis = 'cuti'
                                  AND i.status_approval IN ('menunggu', 'disetujui')
                                  AND j.status = 'terjadwal'
                                  AND j.shift_id IS NOT NULL
                                  AND j.tanggal >= :awal_tahun
                                  AND j.tanggal < :awal_tahun_berikut
                            ");
                            $stCutiLain->execute([
                                'user_id' => (int)$pengajuan['user_id'],
                                'izin_id' => $izin_id,
                                'awal_tahun' => $awalTahun,
                                'awal_tahun_berikut' => $awalTahunBerikut,
                            ]);
                            $cutiTerpakai = (int)$stCutiLain->fetchColumn();

                            $stHariCuti = $pdo->prepare("
                                SELECT COUNT(*)
                                FROM jadwal
                                WHERE user_id = :user_id
                                  AND tanggal BETWEEN :mulai AND :selesai
                                  AND status = 'terjadwal'
                                  AND shift_id IS NOT NULL
                            ");
                            $stHariCuti->execute([
                                'user_id' => (int)$pengajuan['user_id'],
                                'mulai' => $pengajuan['tanggal_mulai'],
                                'selesai' => $pengajuan['tanggal_selesai'],
                            ]);
                            $hariCutiDiminta = (int)$stHariCuti->fetchColumn();
                            if ($hariCutiDiminta === 0) {
                                $alasanGagal = 'Cuti tidak dapat disetujui karena tidak ada jadwal masuk pada tanggal tersebut.';
                            } elseif ($cutiTerpakai + $hariCutiDiminta > 12) {
                                $alasanGagal = 'Cuti tidak dapat disetujui karena kuota cuti pegawai tidak mencukupi.';
                            }
                        }
                    }

                    if ($alasanGagal !== null) {
                        $pdo->rollBack();
                        set_flash('error', $alasanGagal);
                    } else {
                        $stmt = $pdo->prepare("
                            UPDATE izin_cuti
                            SET status_approval = :status,
                                approved_by = :approver,
                                alasan_penolakan = :alasan
                            WHERE id = :id AND status_approval = 'menunggu'
                        ");
                        $stmt->execute([
                            ':status' => $status,
                            ':approver' => (int)($_SESSION['user_id'] ?? 0),
                            ':alasan' => $status === 'ditolak' ? $alasan : null,
                            ':id' => $izin_id,
                        ]);
                        if ($stmt->rowCount() === 1) {
                            $pdo->commit();
                            $pesan = $status === 'ditolak'
                                ? 'Pengajuan berhasil ditolak. (Alasan: ' . $alasan . ')'
                                : 'Pengajuan berhasil disetujui.';
                            set_flash('sukses', $pesan);
                        } else {
                            $pdo->rollBack();
                            set_flash('error', 'Pengajuan tidak ditemukan atau sudah diproses sebelumnya.');
                        }
                    }
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Approval izin gagal: ' . $e->getMessage());
            set_flash('error', 'Gagal memproses data pengajuan.');
        }
    }

    $redirectQuery = http_build_query(array_filter([
        'tab' => $backTab !== 'semua' ? $backTab : null,
        'q' => $backQ !== '' ? $backQ : null,
        'page' => $backPage > 1 ? $backPage : null,
    ]));
    header('Location: index.php' . ($redirectQuery ? '?' . $redirectQuery : ''));
    exit;
}

// 3. SUSUN QUERY SQL (Tambahkan i.lampiran & i.alasan_penolakan)
$sql = "
    SELECT 
        i.id,
        u.kode_pegawai AS kode,
        u.nama,
        u.jabatan,
        i.jenis,
        i.alasan,
        i.lampiran,
        i.alasan_penolakan,
        i.diajukan_pada,
        TO_CHAR(i.tanggal_mulai, 'YYYY-MM-DD') AS mulai,
        TO_CHAR(i.tanggal_selesai, 'YYYY-MM-DD') AS selesai,
        i.status_approval AS status,
        durasi.hari_kerja_terjadwal
    FROM izin_cuti i
    INNER JOIN users u ON i.user_id = u.id
    LEFT JOIN LATERAL (
        SELECT COUNT(DISTINCT j.tanggal) AS hari_kerja_terjadwal
        FROM jadwal j
        WHERE j.user_id = i.user_id
          AND j.status = 'terjadwal'
          AND j.shift_id IS NOT NULL
          AND j.tanggal BETWEEN i.tanggal_mulai AND i.tanggal_selesai
    ) durasi ON TRUE
";

$where = [];
$params = [];

if ($tab !== 'semua') {
    $where[] = "i.status_approval = :status";
    $params[':status'] = $tab;
}

if ($q !== '') {
    $where[] = "(u.nama ILIKE :q OR u.kode_pegawai ILIKE :q)";
    $params[':q'] = "%$q%";
}

if (count($where) > 0) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sqlCount = "SELECT COUNT(*) FROM izin_cuti i INNER JOIN users u ON i.user_id = u.id";
if ($where) $sqlCount .= " WHERE " . implode(" AND ", $where);
$countStmt = $pdo->prepare($sqlCount);
$countStmt->execute($params);
$totalData = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalData / $limit));
$page = min($page, $totalPages);
$offset = ($page - 1) * $limit;

$sql .= " ORDER BY CASE WHEN i.status_approval = 'menunggu' THEN 1 ELSE 2 END,
    CASE WHEN i.status_approval = 'menunggu' THEN i.diajukan_pada END ASC NULLS FIRST,
    i.diajukan_pada DESC NULLS LAST, i.id DESC LIMIT $limit OFFSET $offset";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$izin = $stmt->fetchAll();


// 4. HITUNG STATISTIK
$st_stats = $pdo->query("SELECT status_approval, COUNT(*) as jumlah FROM izin_cuti GROUP BY status_approval");
$stats_raw = $st_stats->fetchAll(PDO::FETCH_KEY_PAIR);
$stat_menunggu = $stats_raw['menunggu'] ?? 0;
$stat_disetujui = $stats_raw['disetujui'] ?? 0;
$stat_ditolak = $stats_raw['ditolak'] ?? 0;

include __DIR__ . '/../../includes/Header.php';
?>

<?php if ($flash = get_flash()): ?>
    <div class="alert alert-<?= e($flash['tipe']) ?>"><?= e($flash['pesan']) ?></div>
<?php endif; ?>

<!-- KARTU STATISTIK -->
<section class="stats">
    <article class="card stat">
        <span class="stat-label">Menunggu</span>
        <p class="stat-value"><?= $stat_menunggu ?> <small>Pengajuan</small></p>
    </article>
    <article class="card stat">
        <span class="stat-label">Disetujui</span>
        <p class="stat-value"><?= $stat_disetujui ?> <small>Pengajuan</small></p>
    </article>
    <article class="card stat">
        <span class="stat-label">Ditolak</span>
        <p class="stat-value"><?= $stat_ditolak ?> <small>Pengajuan</small></p>
    </article>
</section>

<section class="card panel izin">
    <h2>Pengajuan Izin / Cuti</h2>

    <!-- TAB MENU -->
    <div class="izin-tabs" id="izin-tabs">
        <?php foreach (['semua' => 'Semua', 'menunggu' => 'Menunggu', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak'] as $key => $label): ?>
            <button type="button" onclick="window.location.href='?tab=<?= $key ?>&q=<?= urlencode($q) ?>'"
                class="<?= $tab === $key ? 'active' : '' ?>">
                <?= $label ?>
            </button>
        <?php endforeach; ?>
    </div>

    <!-- FORM PENCARIAN -->
    <form method="GET" action="" class="izin-search" id="izin-filter-form" style="display:flex; gap:10px;">
        <input type="hidden" name="tab" value="<?= e($tab) ?>">
        <input type="search" name="q" id="izin-q" placeholder="Cari nama atau ID pegawai..." value="<?= e($q) ?>"
            autocomplete="off" style="flex:1;">
        <?php if ($q !== ''): ?>
            <a href="?tab=<?= e($tab) ?>" class="btn-reset"
                style="display:inline-flex; align-items:center; text-decoration:none;">Reset</a>
        <?php endif; ?>
    </form>

    <p class="filter-info">
        Menampilkan <strong><?= count($izin) ?></strong> dari <strong><?= $totalData ?></strong> pengajuan
        (Halaman <?= $page ?> dari <?= $totalPages ?>).
    </p>

    <div class="table-wrap">
        <table class="table cards">
            <thead>
                <tr>
                    <th>Pegawai</th>
                    <th>Diajukan</th>
                    <th>Jenis</th>
                    <th>Periode</th>
                    <th>Alasan</th>
                    <th>Durasi</th>
                    <th style="width: 140px;">Dokumen</th>
                    <th style="width: 130px;">Status</th>
                    <th style="width: 165px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($izin) > 0): ?>
                    <?php foreach ($izin as $row):
                        $durasi = (int) $row['hari_kerja_terjadwal'];
                        $diajukanPada = !empty($row['diajukan_pada'])
                            ? (new DateTimeImmutable($row['diajukan_pada']))->format('d/m/Y H:i')
                            : 'Waktu pengajuan lama tidak tercatat';
                        ?>
                        <tr class="iz-row">
                            <td data-label="Pegawai">
                                <span class="strong"><?= e($row['nama']) ?></span><br>
                                <small class="muted"><?= e($row['kode']) ?> · <?= e($row['jabatan']) ?></small>
                            </td>
                            <td data-label="Diajukan"><?= e($diajukanPada) ?></td>
                            <td data-label="Jenis"><?= ucfirst(e($row['jenis'])) ?></td>
                            <td data-label="Periode">
                                <?php if ($row['mulai'] === $row['selesai']): ?>
                                    <?= date('d M Y', strtotime($row['mulai'])) ?>
                                <?php else: ?>
                                    <?= date('d M', strtotime($row['mulai'])) ?> - <?= date('d M Y', strtotime($row['selesai'])) ?>
                                <?php endif; ?>
                            </td>
                            <td data-label="Alasan"><?= e($row['alasan']) ?></td>
                            <td data-label="Durasi"><?= $durasi ?> hari kerja terjadwal</td>

                            <!-- KOLOM DOKUMEN (AKTIF) -->
                            <td data-label="Dokumen">
                                <?php if (!empty($row['lampiran'])): ?>
                                    <button type="button" class="btn-doc"
                                        data-file="<?= e($row['lampiran']) ?>"
                                        data-nama="<?= e($row['nama']) ?>"
                                        data-jenis="<?= ucfirst(e($row['jenis'])) ?>"
                                        onclick="bukaModalDokumen(this)">
                                        Lihat Surat
                                    </button>
                                <?php else: ?>
                                    <span class="muted">-</span>
                                <?php endif; ?>
                            </td>

                            <td data-label="Status">
                                <span class="st st-<?= e($row['status']) ?>"><?= ucfirst(e($row['status'])) ?></span> 
                            </td>

                            <td data-label="Aksi">
                                <?php if ($row['status'] === 'menunggu'): ?>
                                    <div class="aksi" style="display:flex; align-items:center; gap:8px;">
                                        <form method="POST" action="" style="margin:0;" data-nama="<?= e($row['nama']) ?>"
                                            onsubmit="return confirm('Setujui pengajuan izin/cuti ' + this.dataset.nama + '?')">
                                            <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                            <input type="hidden" name="status" value="disetujui">
                                            <input type="hidden" name="tab" value="<?= e($tab) ?>">
                                            <input type="hidden" name="q" value="<?= e($q) ?>">
                                            <input type="hidden" name="page" value="<?= $page ?>">
                                            <button type="submit" class="btn-aksi setuju"
                                                style="border:none; cursor:pointer; padding:6px 12px; border-radius:6px; font-weight:600; font-size:13px;">Setujui</button>
                                        </form>

                                        <button type="button" class="btn-aksi tolak"
                                            style="background:#dc2626; color:#fff; border:none; cursor:pointer; padding:6px 12px; border-radius:6px; font-weight:600; font-size:13px;"
                                            data-id="<?= (int) $row['id'] ?>" data-nama="<?= e($row['nama']) ?>"
                                            onclick="bukaModalTolak(this)">
                                            Tolak
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <span class="muted">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9" class="empty" style="text-align:center;">Tidak ada pengajuan yang sesuai dengan
                            filter.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- PAGINATION -->
    <?php if ($totalPages > 1): ?>
        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 1rem;">
            <?php if ($page > 1): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="btn-reset"
                    style="text-decoration:none;">« Sebelumnya</a>
            <?php else: ?>
                <span></span>
            <?php endif; ?>

            <span>Halaman <?= $page ?> / <?= $totalPages ?></span>

            <?php if ($page < $totalPages): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="btn-reset"
                    style="text-decoration:none;">Berikutnya »</a>
            <?php else: ?>
                <span></span>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<!-- MODAL ALASAN PENOLAKAN -->
<dialog id="modal-tolak" class="dlg">
    <form method="POST" action="">
        <h2>Tolak Pengajuan</h2>

        <div class="dlg-body">
            <p class="hint" style="margin: 0; margin-bottom: 8px;">
                Masukkan alasan penolakan untuk <strong id="tolak-nama"></strong>:
            </p>

            <input type="hidden" name="id" id="tolak-id">
            <input type="hidden" name="status" value="ditolak">
            <input type="hidden" name="tab" value="<?= e($tab) ?>">
            <input type="hidden" name="q" value="<?= e($q) ?>">
            <input type="hidden" name="page" value="<?= $page ?>">

            <textarea name="alasan_penolakan" id="tolak-alasan" rows="3" required
                placeholder="Contoh: Jadwal outlet sedang padat, silakan ajukan di minggu berikutnya..."
                style="width:100%; padding:12px; border:1px solid #d1d5db; border-radius:8px; font-family:inherit; font-size:14px; box-sizing:border-box; resize:vertical; outline:none; color:var(--ink);"></textarea>
        </div>

        <div class="form-actions">
            <button type="button" class="btn-ghost"
                onclick="document.getElementById('modal-tolak').close()">Batal</button>
            <button type="submit" class="btn-delete">Kirim Penolakan</button>
        </div>
    </form>
</dialog>

<!-- MODAL PREVIEW DOKUMEN / FOTO LAMPIRAN -->
<dialog id="modal-dokumen" class="dlg" style="max-width: 680px; width: 92%;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
        <h2 style="margin:0;">Lampiran <span id="doc-jenis"></span> - <span id="doc-nama"></span></h2>
        <button type="button" onclick="tutupModalDokumen()" 
            style="background:none; border:none; font-size:24px; cursor:pointer; line-height:1; color:#6b7280;">×</button>
    </div>

    <div class="dlg-body" style="text-align:center; background:#f9fafb; border:1px solid #e5e7eb; border-radius:8px; padding:12px; min-height:200px; display:flex; align-items:center; justify-content:center;">
        <!-- Preview untuk Foto (JPG/PNG) -->
        <img id="doc-img" src="" alt="Lampiran Surat" 
            style="max-width:100%; max-height:65vh; object-fit:contain; border-radius:6px; display:none;">
        
        <!-- Preview untuk Dokumen PDF -->
        <object id="doc-pdf" data="" type="application/pdf"
    style="width:100%; height:65vh; border:none; border-radius:6px; display:none;">
    <p>Browser tidak mendukung preview PDF. Silakan klik <strong>Buka di Tab Baru / Unduh</strong> di bawah.</p>
</object>
    </div>

    <div class="form-actions" style="margin-top:16px; display:flex; justify-content:space-between; align-items:center;">
        <a id="doc-download" href="#" target="_blank" rel="noopener" class="btn-reset" style="text-decoration:none;">
            Buka di Tab Baru / Unduh
        </a>
        <button type="button" class="btn-ghost" onclick="tutupModalDokumen()">Tutup</button>
    </div>
</dialog>



<?php include __DIR__ . '/../../includes/Footer.php'; ?>
