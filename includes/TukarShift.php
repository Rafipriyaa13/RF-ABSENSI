<?php

function kedaluwarsakan_permintaan_tukar_shift(PDO $pdo): int
{
    $stmt = $pdo->prepare("
        UPDATE tukar_shift AS ts
        SET status = 'kedaluwarsa',
            catatan_penolakan = 'Permintaan kedaluwarsa karena belum selesai disetujui sebelum tanggal shift.',
            waktu_diputuskan = CURRENT_TIMESTAMP
        FROM jadwal AS jp, jadwal AS jr
        WHERE ts.jadwal_pemohon = jp.id
          AND ts.jadwal_rekan = jr.id
          AND ts.status IN ('menunggu_rekan', 'menunggu_manager')
          AND (jp.tanggal <= CURRENT_DATE OR jr.tanggal <= CURRENT_DATE)
    ");
    $stmt->execute();

    return $stmt->rowCount();
}
