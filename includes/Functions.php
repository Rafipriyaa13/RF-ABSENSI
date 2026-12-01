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

function jendela_shift($tanggal, $jamMulai, $jamSelesai) {
    $mulai   = new DateTimeImmutable(substr($tanggal, 0, 10) . " " . substr($jamMulai, 0, 8));
    $selesai = new DateTimeImmutable(substr($tanggal, 0, 10) . " " . substr($jamSelesai, 0, 8));
    if ($selesai <= $mulai) {
        $selesai = $selesai->modify("+1 day");
    }
    return [$mulai, $selesai];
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