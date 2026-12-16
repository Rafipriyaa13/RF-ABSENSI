<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function e($teks) {
    return htmlspecialchars($teks ?? '', ENT_QUOTES, 'UTF-8');
}

function set_flash($tipe, $pesan) {
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function get_flash() {
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}
function tgl_indo($tanggal) {
    if (!$tanggal) return '';
    $bulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    ];
    $parts = explode('-', $tanggal);
    if (count($parts) !== 3) return $tanggal;
    [$tahun, $bln, $tgl] = $parts;
    return (int)$tgl . ' ' . ($bulan[(int)$bln] ?? '') . ' ' . $tahun;
}

function label_zona_waktu(): string
{
    return match (date_default_timezone_get()) {
        'Asia/Jakarta' => 'WIB',
        'Asia/Makassar' => 'WITA',
        'Asia/Jayapura' => 'WIT',
        default => date_default_timezone_get(),
    };
}

function jendela_shift($tanggal, $jamMulai, $jamSelesai) {
    $mulai   = new DateTimeImmutable(substr($tanggal, 0, 10) . " " . substr($jamMulai, 0, 8));
    $selesai = new DateTimeImmutable(substr($tanggal, 0, 10) . " " . substr($jamSelesai, 0, 8));
    if ($selesai <= $mulai) {
        $selesai = $selesai->modify("+1 day");
    }
    return [$mulai, $selesai];
}

function sql_akhir_shift(string $aliasJadwal = 'j', string $aliasShift = 's'): string
{
    return "CASE WHEN {$aliasShift}.jam_selesai <= {$aliasShift}.jam_mulai
        THEN {$aliasJadwal}.tanggal + {$aliasShift}.jam_selesai + INTERVAL '1 day'
        ELSE {$aliasJadwal}.tanggal + {$aliasShift}.jam_selesai END";
}

/** Ambil satu-satunya absensi terbuka yang masih aman ditutup dari terminal. */
function ambil_absensi_terbuka(PDO $pdo, int $userId, ?DateTimeImmutable $sekarang = null): array
{
    $sekarang ??= new DateTimeImmutable('now');
    $stmt = $pdo->prepare(<<<'SQL'
        SELECT a.id, a.check_in, a.check_out, j.tanggal, j.status,
               s.nama_shift, s.jam_mulai, s.jam_selesai
        FROM absensi a
        JOIN jadwal j ON j.id = a.jadwal_id
        JOIN shift s ON s.id = j.shift_id
        WHERE a.user_id = ? AND a.check_in IS NOT NULL AND a.check_in <= ? AND a.check_out IS NULL
        ORDER BY a.check_in DESC
    SQL);
    $stmt->execute([$userId, $sekarang->format('Y-m-d H:i:s')]);
    $terbuka = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$terbuka) {
        return ['absen' => null, 'error' => 'Belum ada absen masuk yang bisa diselesaikan.'];
    }
    $batasUmur = $sekarang->modify('-24 hours');
    $masihDalamJendela = array_values(array_filter(
        $terbuka,
        static fn(array $row): bool => new DateTimeImmutable($row['check_in']) >= $batasUmur
    ));
    if (count($masihDalamJendela) > 1) {
        return ['absen' => null, 'error' => 'Ada lebih dari satu absensi terbuka. Minta manager memeriksa data sebelum clock-out.'];
    }
    if (!$masihDalamJendela) {
        return ['absen' => null, 'error' => 'Absensi terbuka sudah lebih dari 24 jam. Minta manager memeriksa data sebelum clock-out.'];
    }

    return ['absen' => $masihDalamJendela[0], 'error' => null];
}

function normalisasi_jabatan_tukar_shift(string $jabatan): string
{
    $jabatan = strtolower(trim($jabatan));
    $jabatan = preg_replace('/\s+/', ' ', $jabatan) ?? $jabatan;
    return $jabatan === 'kitchen' ? 'kitchen staff' : $jabatan;
}

/** Cari jadwal yang dapat dipakai untuk clock-in: 30 menit sebelum mulai hingga sebelum selesai.
 * Tanggal jadwal tetap menjadi tanggal acuan shift, termasuk untuk shift lintas tengah malam.
 */
function cek_kelayakan_clock_in(PDO $pdo, int $userId, DateTimeImmutable $sekarang): array
{
    $stTerbuka = $pdo->prepare('SELECT 1 FROM absensi WHERE user_id = ? AND check_in IS NOT NULL AND check_in <= ? AND check_out IS NULL AND check_in >= ? LIMIT 1');
    $stTerbuka->execute([
        $userId,
        $sekarang->format('Y-m-d H:i:s'),
        $sekarang->modify('-24 hours')->format('Y-m-d H:i:s'),
    ]);
    if ($stTerbuka->fetchColumn()) {
        return ['jadwal' => null, 'error' => 'Masih ada absensi masuk yang belum ditutup. Selesaikan clock-out atau minta manager memeriksanya terlebih dahulu.'];
    }

    $tanggalHariIni = $sekarang->format('Y-m-d');
    $tanggalKemarin = $sekarang->modify('-1 day')->format('Y-m-d');
    $tanggalBesok = $sekarang->modify('+1 day')->format('Y-m-d');
    $stmt = $pdo->prepare(<<<'SQL'
        SELECT j.id, j.tanggal, j.status, s.nama_shift, s.jam_mulai, s.jam_selesai
        FROM jadwal j JOIN shift s ON s.id = j.shift_id
        WHERE j.user_id = ? AND j.tanggal IN (?, ?, ?)
          AND j.status = 'terjadwal'
        ORDER BY j.tanggal, s.jam_mulai
    SQL);
    $stmt->execute([$userId, $tanggalKemarin, $tanggalHariIni, $tanggalBesok]);
    $kandidat = $stmt->fetchAll();

    $siap = [];
    $terlaluAwal = null;
    foreach ($kandidat as $jadwal) {
        [$mulai, $selesai] = jendela_shift($jadwal['tanggal'], $jadwal['jam_mulai'], $jadwal['jam_selesai']);
        $batasAwal = $mulai->modify('-30 minutes');
        if ($sekarang >= $batasAwal && $sekarang < $selesai) {
            $jadwal['_mulai'] = $mulai;
            $jadwal['_selesai'] = $selesai;
            $siap[] = $jadwal;
        } elseif ($sekarang < $batasAwal && (!$terlaluAwal || $batasAwal < $terlaluAwal['_batas'])) {
            $jadwal['_batas'] = $batasAwal;
            $terlaluAwal = $jadwal;
        }
    }

    if (count($siap) > 1) {
        return ['jadwal' => null, 'error' => 'Jadwal shift bertumpang tindih; minta manager memeriksa jadwal Anda.'];
    }
    if ($siap) {
        $jadwal = $siap[0];
        $izin = $pdo->prepare(<<<'SQL'
            SELECT jenis FROM izin_cuti
            WHERE user_id = ? AND status_approval = 'disetujui'
              AND ? BETWEEN tanggal_mulai AND tanggal_selesai
            LIMIT 1
        SQL);
        $izin->execute([$userId, $jadwal['tanggal']]);
        $jenisIzin = $izin->fetchColumn();
        if ($jenisIzin) {
            return ['jadwal' => null, 'error' => 'Jadwal ini tercakup pengajuan ' . $jenisIzin . ' yang disetujui; clock-in tidak dapat diproses.'];
        }
        $cek = $pdo->prepare('SELECT 1 FROM absensi WHERE jadwal_id = ?');
        $cek->execute([$jadwal['id']]);
        if ($cek->fetchColumn()) {
            return ['jadwal' => null, 'error' => 'Absensi untuk shift ini sudah tercatat.'];
        }
        return ['jadwal' => $jadwal, 'error' => null];
    }
    if ($terlaluAwal) {
        return ['jadwal' => null, 'error' => 'Dibuka 30 menit sebelum shift mulai (' . $terlaluAwal['_batas']->format('H:i') . ').'];
    }
    return ['jadwal' => null, 'error' => 'Tidak ada shift aktif yang dapat di-clock-in sekarang.'];
}

function format_jadwal(array $row): array
{
    static $HARI  = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    static $BULAN = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    $d = new DateTimeImmutable($row['tanggal']);

    return [
        'id'      => (int) $row['id'],
        'tanggal' => $d->format('Y-m-d'),
        'label'   => $HARI[(int) $d->format('w')] . ', ' . $d->format('j') . ' ' . $BULAN[(int) $d->format('n')],
        'shift'   => $row['nama_shift'] ?? '-',
        'jam'     => $row['jam'] ?? '-',
    ];
}
