-- database/seed.sql
-- Data uji: 1 Manager, 4 Pegawai, 3 Bulan Kerja (Oktober - Desember 2026)

BEGIN;

-- Bersihkan data lama & reset sequence ID
TRUNCATE TABLE tukar_shift, absensi, izin_cuti, jadwal, shift, password_resets, users
RESTART IDENTITY CASCADE;

-- 1. USERS (1 Manager + 4 Pegawai, password semua akun: "password")
INSERT INTO users (kode_pegawai, nama, email, password_hash, role, jabatan, kontrak_mulai, kontrak_selesai, rfid_uid, status) VALUES
('RF-MGR01', 'Hendra Wijaya',          'manager@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'manager', 'Store Manager', '2025-01-01', '2027-12-31', 'RFID-MGR-001', 'aktif'),
('RF-EMP01', 'Feno Zikrillah',         'feno@richeese.test',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Crew',          '2026-01-15', '2027-01-14', 'RFID-EMP-001', 'aktif'),
('RF-EMP02', 'Rizky Prasetio',         'rizky@richeese.test',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Crew',          '2026-02-01', '2027-01-31', 'RFID-EMP-002', 'aktif'),
('RF-EMP03', 'Zhafran Andhana Fandra', 'zhafran@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Kitchen Staff', '2026-03-01', '2027-02-28', 'RFID-EMP-003', 'aktif'),
('RF-EMP04', 'Salsabila Azzahra',      'salsa@richeese.test',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Cashier',       '2026-04-01', '2027-03-31', 'RFID-EMP-004', 'aktif');

-- 2. SHIFT (Master Data)
INSERT INTO shift (nama_shift, jam_mulai, jam_selesai) VALUES
('Shift Pagi', '07:30:00', '15:00:00'),
('Shift Sore', '14:30:00', '22:00:00');

-- 3. JADWAL (92 hari: 1 Okt 2026 - 31 Des 2026 untuk 4 pegawai = 368 baris)
-- Pola: 1 hari libur bergilir tiap 7 hari, dan rotasi Shift Pagi / Sore tiap minggu
INSERT INTO jadwal (user_id, shift_id, created_by, tanggal, status)
SELECT
    u.id AS user_id,
    CASE
        WHEN ((gs.hari_ke + u.id) % 7) = 0 THEN NULL
        WHEN (((gs.hari_ke / 7) + u.id) % 2) = 0 THEN 1
        ELSE 2
    END AS shift_id,
    1 AS created_by,
    (DATE '2026-10-01' + gs.hari_ke) AS tanggal,
    CASE
        WHEN ((gs.hari_ke + u.id) % 7) = 0 THEN 'libur'
        ELSE 'terjadwal'
    END AS status
FROM users u
CROSS JOIN generate_series(0, 91) AS gs(hari_ke)
WHERE u.role = 'pegawai'
ORDER BY tanggal, u.id;

-- 4. IZIN_CUTI (Mencakup status disetujui, ditolak, dan menunggu)
INSERT INTO izin_cuti (user_id, approved_by, jenis, tanggal_mulai, tanggal_selesai, alasan, status_approval, alasan_penolakan) VALUES
(2, 1,    'sakit', '2026-10-14', '2026-10-15', 'Demam tinggi dan flu, disertai surat dokter.',           'disetujui', NULL),
(4, 1,    'cuti',  '2026-11-10', '2026-11-11', 'Menghadiri acara pernikahan kakak di luar kota.',         'disetujui', NULL),
(3, 1,    'izin',  '2026-11-20', '2026-11-20', 'Mengurus perpanjangan SIM.',                              'ditolak',   'Operasional akhir pekan sedang padat, belum ada pengganti.'),
(5, NULL, 'izin',  '2026-12-10', '2026-12-10', 'Ada jadwal bimbingan skripsi di kampus pagi hari.',       'menunggu',  NULL);

-- 5. ABSENSI (Okt & Nov 2026 untuk jadwal 'terjadwal', mengecualikan tanggal izin disetujui & 1 hari alpha)
INSERT INTO absensi (jadwal_id, user_id, check_in, check_out, status_kehadiran)
SELECT
    j.id AS jadwal_id,
    j.user_id,
    CASE
        -- Simulasi ~15% terlambat (masuk telat 12 menit)
        WHEN (j.id % 7) = 0 THEN (j.tanggal + s.jam_mulai + INTERVAL '12 minutes')
        -- Tepat waktu (masuk 5 menit lebih awal)
        ELSE (j.tanggal + s.jam_mulai - INTERVAL '5 minutes')
    END AS check_in,
    (j.tanggal + s.jam_selesai + INTERVAL '3 minutes') AS check_out,
    CASE
        WHEN (j.id % 7) = 0 THEN 'terlambat'
        ELSE 'tepat_waktu'
    END AS status_kehadiran
FROM jadwal j
JOIN shift s ON s.id = j.shift_id
WHERE j.status = 'terjadwal'
  AND j.tanggal BETWEEN '2026-10-01' AND '2026-11-30'
  -- Kecualikan hari cuti/sakit yang disetujui
  AND NOT EXISTS (
      SELECT 1 FROM izin_cuti ic
      WHERE ic.user_id = j.user_id
        AND ic.status_approval = 'disetujui'
        AND j.tanggal BETWEEN ic.tanggal_mulai AND ic.tanggal_selesai
  )
  -- Simulasi 1 hari alpha (Rizky tidak hadir pada 5 Nov 2026 tanpa izin)
  AND NOT (j.user_id = 3 AND j.tanggal = '2026-11-05');

-- 6. TUKAR_SHIFT (Mencakup seluruh 5 status alur)
INSERT INTO tukar_shift (pemohon_id, rekan_id, jadwal_pemohon, jadwal_rekan, status, catatan_penolakan, alasan, waktu_dibuat, waktu_diputuskan, diputuskan_oleh)
SELECT * FROM (
    VALUES
    -- 1. Aktif: menunggu persetujuan rekan (Feno [Sore] -> Rizky [Pagi] pada 3 Des 2026)
    (2, 3,
     (SELECT id FROM jadwal WHERE user_id = 2 AND tanggal = '2026-12-03'),
     (SELECT id FROM jadwal WHERE user_id = 3 AND tanggal = '2026-12-03'),
     'menunggu_rekan', NULL,
     'Ada keperluan keluarga di sore hari, mohon bantuannya bertukar shift.',
     TIMESTAMP '2026-12-01 08:15:00', NULL, NULL),

    -- 2. Aktif: menunggu persetujuan manager (Zhafran [Sore] -> Salsabila [Pagi] pada 4 Des 2026)
    (4, 5,
     (SELECT id FROM jadwal WHERE user_id = 4 AND tanggal = '2026-12-04'),
     (SELECT id FROM jadwal WHERE user_id = 5 AND tanggal = '2026-12-04'),
     'menunggu_manager', NULL,
     'Ingin menghadiri seminar kampus pada jam shift saya.',
     TIMESTAMP '2026-11-30 16:40:00', NULL, NULL),

    -- 3. Riwayat: disetujui manager (Feno [Pagi] <-> Salsabila [Sore] pada 12 Nov 2026)
    (2, 5,
     (SELECT id FROM jadwal WHERE user_id = 2 AND tanggal = '2026-11-12'),
     (SELECT id FROM jadwal WHERE user_id = 5 AND tanggal = '2026-11-12'),
     'disetujui', NULL,
     'Menghadiri wisuda saudara kandung.',
     TIMESTAMP '2026-11-09 10:00:00', TIMESTAMP '2026-11-10 14:20:00', 1),

    -- 4. Riwayat: ditolak rekan (Rizky [Sore] -> Zhafran [Pagi] pada 18 Nov 2026)
    (3, 4,
     (SELECT id FROM jadwal WHERE user_id = 3 AND tanggal = '2026-11-18'),
     (SELECT id FROM jadwal WHERE user_id = 4 AND tanggal = '2026-11-18'),
     'ditolak_rekan', 'Maaf, tanggal tersebut saya sudah ada janji kontrol kesehatan.',
     'Perlu mengantar orang tua ke rumah sakit.',
     TIMESTAMP '2026-11-15 09:30:00', NULL, NULL),

    -- 5. Riwayat: ditolak manager (Salsabila [Pagi] -> Feno [Sore] pada 25 Nov 2026)
    (5, 2,
     (SELECT id FROM jadwal WHERE user_id = 5 AND tanggal = '2026-11-25'),
     (SELECT id FROM jadwal WHERE user_id = 2 AND tanggal = '2026-11-25'),
     'ditolak_manager', 'Komposisi kasir dan kitchen pada shift tersebut menjadi tidak seimbang.',
     'Ada urusan mendadak di bank.',
     TIMESTAMP '2026-11-22 11:10:00', TIMESTAMP '2026-11-23 15:45:00', 1)
) AS v(pemohon_id, rekan_id, jadwal_pemohon, jadwal_rekan, status, catatan_penolakan, alasan, waktu_dibuat, waktu_diputuskan, diputuskan_oleh);

COMMIT;