-- Data uji lengkap 2026: 1 manager, 21 pegawai, jadwal, absensi, izin/cuti, tukar shift.
-- PERINGATAN: skrip ini mengosongkan seluruh tabel aplikasi sebelum mengisi ulang.
-- Akun demo semuanya memakai password: password

BEGIN;

TRUNCATE TABLE tukar_shift, absensi, izin_cuti, jadwal, shift,
               password_resets, users
RESTART IDENTITY CASCADE;

-- Password hash bcrypt yang sama dengan akun demo pada seed.sql (password = "password").
INSERT INTO users
    (kode_pegawai, nama, email, password_hash, role, jabatan,
     kontrak_mulai, kontrak_selesai, rfid_uid, status)
VALUES
    ('RF-MGR01', 'Anisa Putri',          'manager@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'manager', 'Store Manager', '2025-01-01', '2027-12-31', 'RFID-MGR-001', 'aktif'),
    ('RF-EMP01', 'Lala Maharani',         'cashier01@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Cashier',       '2026-01-01', '2026-12-31', 'RFID-EMP-001', 'aktif'),
    ('RF-EMP02', 'Dimas Saputra',         'cashier02@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Cashier',       '2026-01-01', '2026-12-31', 'RFID-EMP-002', 'aktif'),
    ('RF-EMP03', 'Nabila Rahma',          'cashier03@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Cashier',       '2026-01-01', '2026-12-31', 'RFID-EMP-003', 'aktif'),
    ('RF-EMP04', 'Farhan Akbar',          'kitchen01@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Kitchen Staff', '2026-01-01', '2026-12-31', 'RFID-EMP-004', 'aktif'),
    ('RF-EMP05', 'Siti Nur Aini',         'kitchen02@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Kitchen Staff', '2026-01-01', '2026-12-31', 'RFID-EMP-005', 'aktif'),
    ('RF-EMP06', 'Reza Maulana',          'kitchen03@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Kitchen Staff', '2026-01-01', '2026-12-31', 'RFID-EMP-006', 'aktif'),
    ('RF-EMP07', 'Bayu Pratama',          'crew01@richeese.test',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Crew',          '2026-01-01', '2026-12-31', 'RFID-EMP-007', 'aktif'),
    ('RF-EMP08', 'Citra Lestari',         'crew02@richeese.test',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Crew',          '2026-01-01', '2026-12-31', 'RFID-EMP-008', 'aktif'),
    ('RF-EMP09', 'Aldi Firmansyah',       'crew03@richeese.test',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Crew',          '2026-01-01', '2026-12-31', 'RFID-EMP-009', 'aktif'),
    ('RF-EMP10', 'Nadia Permata',         'cashier04@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Cashier',       '2026-01-01', '2026-12-31', 'RFID-EMP-010', 'aktif'),
    ('RF-EMP11', 'Rafi Hidayat',          'cashier05@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Cashier',       '2026-01-01', '2026-12-31', 'RFID-EMP-011', 'aktif'),
    ('RF-EMP12', 'Intan Maharani',        'cashier06@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Cashier',       '2026-01-01', '2026-12-31', 'RFID-EMP-012', 'aktif'),
    ('RF-EMP13', 'Yoga Prabowo',          'kitchen04@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Kitchen Staff', '2026-01-01', '2026-12-31', 'RFID-EMP-013', 'aktif'),
    ('RF-EMP14', 'Dewi Anggraini',        'kitchen05@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Kitchen Staff', '2026-01-01', '2026-12-31', 'RFID-EMP-014', 'aktif'),
    ('RF-EMP15', 'Fikri Ramadhan',        'kitchen06@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Kitchen Staff', '2026-01-01', '2026-12-31', 'RFID-EMP-015', 'aktif'),
    ('RF-EMP16', 'Putri Amelia',          'kitchen07@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Kitchen Staff', '2026-01-01', '2026-12-31', 'RFID-EMP-016', 'aktif'),
    ('RF-EMP17', 'Rizal Kurniawan',       'kitchen08@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Kitchen Staff', '2026-01-01', '2026-12-31', 'RFID-EMP-017', 'aktif'),
    ('RF-EMP18', 'Ayu Safitri',           'kitchen09@richeese.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Kitchen Staff', '2026-01-01', '2026-12-31', 'RFID-EMP-018', 'aktif'),
    ('RF-EMP19', 'Galih Nugraha',         'crew04@richeese.test',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Crew',          '2026-01-01', '2026-12-31', 'RFID-EMP-019', 'aktif'),
    ('RF-EMP20', 'Maya Puspita',          'crew05@richeese.test',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Crew',          '2026-01-01', '2026-12-31', 'RFID-EMP-020', 'aktif'),
    ('RF-EMP21', 'Doni Setiawan',         'crew06@richeese.test',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pegawai', 'Crew',          '2026-01-01', '2026-12-31', 'RFID-EMP-021', 'aktif');

INSERT INTO shift (nama_shift, keterangan, jam_mulai, jam_selesai) VALUES
    ('Pagi',  'Shift operasional pegawai outlet pagi',  '07:30:00', '15:00:00'),
    ('Sore',  'Shift operasional pegawai outlet sore',  '14:30:00', '22:00:00'),
    ('Malam', 'Shift operasional pegawai outlet malam', '22:00:00', '07:30:00');

-- Jadwal setiap pegawai untuk seluruh 2026; satu hari libur bergilir per pekan.
-- Shift berganti tiap pekan dan antarpegawai agar ada pilihan tukar shift.
WITH staff AS (
    SELECT id, row_number() OVER (ORDER BY kode_pegawai)::int AS urut
    FROM users
    WHERE role = 'pegawai'
), days AS (
    SELECT gs::date AS tanggal
    FROM generate_series(DATE '2026-01-01', DATE '2026-12-31', INTERVAL '1 day') AS gs
), manager AS (
    SELECT id FROM users WHERE kode_pegawai = 'RF-MGR01'
)
INSERT INTO jadwal (user_id, shift_id, created_by, tanggal, status)
SELECT
    staff.id,
    CASE
        WHEN ((days.tanggal - DATE '2026-01-01' + staff.urut) % 7) = 0 THEN NULL
        ELSE (((days.tanggal - DATE '2026-01-01') / 7 + staff.urut - 1) % 3) + 1
    END,
    manager.id,
    days.tanggal,
    CASE
        WHEN ((days.tanggal - DATE '2026-01-01' + staff.urut) % 7) = 0 THEN 'libur'
        ELSE 'terjadwal'
    END
FROM staff
CROSS JOIN days
CROSS JOIN manager
ORDER BY days.tanggal, staff.id;

-- Pengajuan lampau yang diterima sudah disetujui; sampel menunggu memakai tanggal ke depan.
-- Lampiran dibiarkan NULL agar seed tidak menunjuk berkas yang tidak ikut disertakan.
INSERT INTO izin_cuti
    (user_id, approved_by, jenis, tanggal_mulai, tanggal_selesai,
     alasan, lampiran, status_approval, alasan_penolakan)
SELECT u.id,
       CASE WHEN v.status IN ('disetujui', 'ditolak') THEN m.id ELSE NULL END,
       v.jenis, v.mulai, v.selesai, v.alasan, NULL, v.status, v.penolakan
FROM (VALUES
    ('RF-EMP01', 'cuti',  DATE '2026-01-20', DATE '2026-01-22', 'Keperluan keluarga.',                         'disetujui', NULL),
    ('RF-EMP02', 'sakit', DATE '2026-02-15', DATE '2026-02-16', 'Demam dan perlu istirahat.',                  'disetujui', NULL),
    ('RF-EMP03', 'izin',  DATE '2026-03-06', DATE '2026-03-06', 'Mengurus dokumen administrasi.',              'disetujui', NULL),
    ('RF-EMP04', 'cuti',  DATE '2026-04-10', DATE '2026-04-12', 'Acara keluarga di luar kota.',                'disetujui', NULL),
    ('RF-EMP05', 'sakit', DATE '2026-05-25', DATE '2026-05-26', 'Pemulihan setelah pemeriksaan kesehatan.',    'disetujui', NULL),
    ('RF-EMP06', 'izin',  DATE '2026-06-15', DATE '2026-06-15', 'Keperluan mendesak keluarga.',                'disetujui', NULL),
    ('RF-EMP07', 'cuti',  DATE '2026-07-07', DATE '2026-07-09', 'Menghadiri acara keluarga.',                  'disetujui', NULL),
    ('RF-EMP08', 'sakit', DATE '2026-08-20', DATE '2026-08-21', 'Flu dan perlu istirahat.',                    'disetujui', NULL),
    ('RF-EMP09', 'izin',  DATE '2026-09-14', DATE '2026-09-15', 'Mengurus keperluan pendidikan.',              'disetujui', NULL),
    ('RF-EMP03', 'izin',  DATE '2026-09-22', DATE '2026-09-22', 'Ada keperluan pribadi.',                      'ditolak',   'Kebutuhan operasional outlet sedang tinggi.'),
    ('RF-EMP02', 'cuti',  DATE '2026-12-15', DATE '2026-12-16', 'Keperluan keluarga.',                         'disetujui', NULL),
    ('RF-EMP02', 'cuti',  CURRENT_DATE + 7,   CURRENT_DATE + 8,   'Rencana keperluan keluarga.',                 'menunggu',  NULL),
    ('RF-EMP08', 'sakit', CURRENT_DATE + 2,   CURRENT_DATE + 3,   'Sedang menunggu pemeriksaan dokter.',         'menunggu',  NULL)
) AS v(kode, jenis, mulai, selesai, alasan, status, penolakan)
JOIN users u ON u.kode_pegawai = v.kode
CROSS JOIN (SELECT id FROM users WHERE kode_pegawai = 'RF-MGR01') m;

-- Siapkan contoh seluruh status tukar shift. Request aktif memakai tanggal ke depan
-- dan memilih jadwal yang tidak berbenturan dengan izin/cuti menunggu atau disetujui.
CREATE TEMP TABLE seed_swap_rows (
    status           varchar(20),
    pemohon_id       int,
    rekan_id         int,
    jadwal_pemohon   int,
    jadwal_rekan     int,
    tanggal          date,
    alasan           text,
    catatan           text
) ON COMMIT DROP;

INSERT INTO seed_swap_rows
    (status, pemohon_id, rekan_id, jadwal_pemohon, jadwal_rekan, tanggal, alasan, catatan)
SELECT f.status, pemohon.id, rekan.id, pilihan.jp, pilihan.jr, pilihan.tanggal, f.alasan, f.catatan
FROM (VALUES
    ('menunggu_rekan',   'RF-EMP01', 'RF-EMP02', CURRENT_DATE + 1,   DATE '2026-12-31', 'Ada keperluan keluarga, mohon bertukar shift.',                         NULL),
    ('menunggu_manager', 'RF-EMP02', 'RF-EMP03', CURRENT_DATE + 2,   DATE '2026-12-31', 'Perlu menukar jadwal karena ada urusan penting.',                       NULL),
    ('disetujui',        'RF-EMP05', 'RF-EMP06', DATE '2026-03-01', DATE '2026-04-30', 'Menghadiri acara keluarga.',                                           NULL),
    ('ditolak_rekan',    'RF-EMP07', 'RF-EMP08', DATE '2026-10-01', DATE '2026-10-31', 'Perlu mengantar keluarga.',                                             'Maaf, saya sudah memiliki keperluan pada tanggal tersebut.'),
    ('ditolak_manager',  'RF-EMP08', 'RF-EMP09', DATE '2026-11-01', DATE '2026-11-30', 'Ada keperluan mendadak.',                                                'Komposisi pegawai pada shift tersebut perlu dipertahankan.'),
    ('kedaluwarsa',      'RF-EMP10', 'RF-EMP11', DATE '2026-11-01', DATE '2026-11-30', 'Perlu bertukar shift karena ada keperluan keluarga.',                      'Permintaan kedaluwarsa karena belum selesai disetujui sebelum tanggal shift.')
) AS f(status, kode_pemohon, kode_rekan, tanggal_awal, tanggal_akhir, alasan, catatan)
JOIN users pemohon ON pemohon.kode_pegawai = f.kode_pemohon
JOIN users rekan ON rekan.kode_pegawai = f.kode_rekan
CROSS JOIN LATERAL (
    SELECT jp.id AS jp, jr.id AS jr, jp.tanggal
    FROM jadwal jp
    JOIN jadwal jr ON jr.tanggal = jp.tanggal
    JOIN shift sp ON sp.id = jp.shift_id
    JOIN shift sr ON sr.id = jr.shift_id
    WHERE jp.user_id = pemohon.id
      AND jr.user_id = rekan.id
      AND jp.status = 'terjadwal'
      AND jr.status = 'terjadwal'
      AND jp.shift_id <> jr.shift_id
      AND jp.tanggal BETWEEN f.tanggal_awal AND f.tanggal_akhir
      AND NOT EXISTS (
          SELECT 1 FROM izin_cuti i
          WHERE i.status_approval IN ('menunggu', 'disetujui')
            AND i.user_id IN (pemohon.id, rekan.id)
            AND jp.tanggal BETWEEN i.tanggal_mulai AND i.tanggal_selesai
      )
    ORDER BY jp.tanggal
    LIMIT 1
) pilihan;

DO $$
BEGIN
    IF (SELECT count(*) FROM seed_swap_rows) <> 6 THEN
        RAISE EXCEPTION 'Seed tukar shift gagal: tidak menemukan pasangan jadwal valid untuk keenam status.';
    END IF;
END $$;

-- Tukar yang disetujui benar-benar menukar pemilik dua baris jadwal.
SET CONSTRAINTS uq_jadwal_user_tanggal DEFERRED;
UPDATE jadwal j
SET user_id = CASE
    WHEN j.id = s.jadwal_pemohon THEN s.rekan_id
    ELSE s.pemohon_id
END
FROM seed_swap_rows s
WHERE s.status = 'disetujui'
  AND j.id IN (s.jadwal_pemohon, s.jadwal_rekan);

INSERT INTO tukar_shift
    (pemohon_id, rekan_id, jadwal_pemohon, jadwal_rekan, status,
     catatan_penolakan, alasan, waktu_dibuat, waktu_diputuskan, diputuskan_oleh)
SELECT
    s.pemohon_id,
    s.rekan_id,
    s.jadwal_pemohon,
    s.jadwal_rekan,
    s.status,
    s.catatan,
    s.alasan,
    (s.tanggal - 2) + TIME '10:00',
    CASE WHEN s.status IN ('disetujui', 'ditolak_manager', 'kedaluwarsa')
         THEN (s.tanggal - 1) + TIME '14:00'
         ELSE NULL
    END,
    CASE WHEN s.status IN ('disetujui', 'ditolak_manager') THEN m.id ELSE NULL END
FROM seed_swap_rows s
CROSS JOIN (SELECT id FROM users WHERE kode_pegawai = 'RF-MGR01') m;

-- Buat data absensi hanya untuk shift yang waktu pulangnya (shift selesai + 5 menit)
-- sudah lewat saat seed dijalankan. Shift malam memakai tanggal mulai jadwal.
-- Sekitar 1 dari 4 jadwal dibuat terlambat (masuk 12 menit setelah mulai); sekitar
-- 1 dari 10 jadwal selesai sengaja tidak memiliki baris absensi agar dibaca sebagai Alfa.
-- Hari libur dan izin/cuti yang disetujui tidak dibuatkan absensi.
WITH staff AS (
    SELECT id, row_number() OVER (ORDER BY kode_pegawai)::int AS urut
    FROM users
    WHERE role = 'pegawai'
)
INSERT INTO absensi (jadwal_id, user_id, check_in, check_out, status_kehadiran)
SELECT
    j.id,
    j.user_id,
    j.tanggal + s.jam_mulai +
        CASE WHEN ((EXTRACT(DOY FROM j.tanggal)::int + staff.urut) % 4) = 0
             THEN INTERVAL '12 minutes' ELSE INTERVAL '-5 minutes' END,
    j.tanggal + s.jam_selesai +
        CASE WHEN s.jam_selesai <= s.jam_mulai
             THEN INTERVAL '1 day' ELSE INTERVAL '0 days' END + INTERVAL '5 minutes',
    CASE WHEN ((EXTRACT(DOY FROM j.tanggal)::int + staff.urut) % 4) = 0
         THEN 'terlambat' ELSE 'tepat_waktu' END
FROM jadwal j
JOIN staff ON staff.id = j.user_id
JOIN shift s ON s.id = j.shift_id
WHERE j.status = 'terjadwal'
  AND j.tanggal <= LEAST(CURRENT_DATE, DATE '2026-12-31')
  AND (CASE
        WHEN s.jam_selesai <= s.jam_mulai
            THEN j.tanggal + s.jam_selesai + INTERVAL '1 day'
        ELSE j.tanggal + s.jam_selesai
      END) + INTERVAL '5 minutes' <= CURRENT_TIMESTAMP
  AND ((EXTRACT(DOY FROM j.tanggal)::int + staff.urut) % 10) <> 0
  AND NOT EXISTS (
      SELECT 1 FROM izin_cuti i
      WHERE i.user_id = j.user_id
        AND i.status_approval = 'disetujui'
        AND j.tanggal BETWEEN i.tanggal_mulai AND i.tanggal_selesai
  );

COMMIT;
