-- database/schema.sql
-- Sistem Monitoring Absensi Pegawai Richeese Factory

DROP TABLE IF EXISTS absensi   CASCADE;
DROP TABLE IF EXISTS izin_cuti CASCADE;
DROP TABLE IF EXISTS jadwal    CASCADE;
DROP TABLE IF EXISTS shift     CASCADE;
DROP TABLE IF EXISTS users     CASCADE;
DROP TABLE IF EXISTS tukar_shift CASCADE;
DROP TABLE IF EXISTS password_resets CASCADE;

-- 1. USERS
CREATE TABLE users (
    id              SERIAL PRIMARY KEY,
    kode_pegawai    VARCHAR(20) UNIQUE,              -- RF-EMP01
    nama            VARCHAR(100) NOT NULL,
    email           VARCHAR(100) NOT NULL UNIQUE,
    password_hash   VARCHAR(255),                    -- NULL = belum registrasi
    role            VARCHAR(10)  NOT NULL CHECK (role IN ('manager', 'pegawai')),
    jabatan         VARCHAR(50),                     -- Store Manager, Cashier, Kitchen Staff
    kontrak_mulai   DATE,
    kontrak_selesai DATE,
    foto_profil     VARCHAR(255),
    rfid_uid        VARCHAR(30) UNIQUE,              -- NULL = kartu belum didaftarkan
    status          VARCHAR(10)  NOT NULL DEFAULT 'aktif'
                    CHECK (status IN ('aktif', 'nonaktif')),
    CONSTRAINT chk_kontrak
        CHECK (kontrak_mulai IS NULL OR kontrak_selesai IS NULL
               OR kontrak_selesai >= kontrak_mulai)
);

-- 2. SHIFT (master data)
CREATE TABLE shift (
    id          SERIAL PRIMARY KEY,
    nama_shift  VARCHAR(30) NOT NULL UNIQUE,
    keterangan  TEXT NOT NULL DEFAULT '',
    jam_mulai   TIME NOT NULL,
    jam_selesai TIME NOT NULL
);

-- 3. JADWAL
CREATE TABLE jadwal (
    id         SERIAL PRIMARY KEY,
    user_id    INT  NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    shift_id   INT  REFERENCES shift(id) ON DELETE RESTRICT,
    created_by INT  NOT NULL REFERENCES users(id),
    tanggal    DATE NOT NULL,
    status     VARCHAR(10) NOT NULL DEFAULT 'terjadwal'
               CHECK (status IN ('terjadwal', 'libur')),
    CONSTRAINT uq_jadwal_user_tanggal UNIQUE (user_id, tanggal) DEFERRABLE INITIALLY IMMEDIATE,
    CONSTRAINT chk_jadwal_shift CHECK (status = 'libur' OR shift_id IS NOT NULL)
);

-- 4. IZIN_CUTI
CREATE TABLE izin_cuti (
    id               SERIAL PRIMARY KEY,
    user_id          INT  NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    approved_by      INT  REFERENCES users(id),     -- NULL selama masih menunggu
    diajukan_pada    TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    jenis            VARCHAR(10) NOT NULL CHECK (jenis IN ('izin', 'sakit', 'cuti')),
    tanggal_mulai    DATE NOT NULL,
    tanggal_selesai  DATE NOT NULL,
    alasan           TEXT NOT NULL,
    lampiran         VARCHAR(255),
    status_approval  VARCHAR(10) NOT NULL DEFAULT 'menunggu'
                     CHECK (status_approval IN ('menunggu', 'disetujui', 'ditolak')),
    alasan_penolakan TEXT,
    CHECK (tanggal_selesai >= tanggal_mulai),
    CONSTRAINT chk_alasan_tolak
        CHECK (status_approval <> 'ditolak' OR alasan_penolakan IS NOT NULL)
);

-- 5. ABSENSI
CREATE TABLE absensi (
    id               SERIAL PRIMARY KEY,
    jadwal_id        INT NOT NULL REFERENCES jadwal(id) ON DELETE CASCADE,
    user_id          INT NOT NULL REFERENCES users(id)  ON DELETE CASCADE,
    check_in         TIMESTAMP,
    check_out        TIMESTAMP,
    alasan_pulang_awal TEXT,
    status_kehadiran VARCHAR(15) NOT NULL
                     CHECK (status_kehadiran IN ('tepat_waktu', 'terlambat')),
    UNIQUE (jadwal_id),
    CHECK (check_out IS NULL OR check_out >= check_in)
);

-- 6. RESET PASSWORD
CREATE TABLE password_resets (
    id         SERIAL PRIMARY KEY,
    email      VARCHAR(100) NOT NULL,
    token      VARCHAR(255) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 7. TUKAR_SHIFT
CREATE TABLE tukar_shift (
    id                SERIAL PRIMARY KEY,
    pemohon_id        INT NOT NULL REFERENCES users(id),
    rekan_id          INT NOT NULL REFERENCES users(id),
    jadwal_pemohon    INT NOT NULL REFERENCES jadwal(id),
    jadwal_rekan      INT NOT NULL REFERENCES jadwal(id),
    status            VARCHAR(20) NOT NULL DEFAULT 'menunggu_rekan',
    catatan_penolakan TEXT,
    alasan            TEXT NOT NULL
                      CHECK (char_length(btrim(alasan)) BETWEEN 1 AND 300),
    waktu_dibuat      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    waktu_diputuskan  TIMESTAMP,
    diputuskan_oleh   INT REFERENCES users(id),
    CONSTRAINT chk_tukar_shift_status
        CHECK (status IN ('menunggu_rekan', 'menunggu_manager', 'disetujui', 'ditolak_rekan', 'ditolak_manager', 'kedaluwarsa')),
    CONSTRAINT chk_pemohon_rekan_berbeda CHECK (pemohon_id <> rekan_id),
    CONSTRAINT chk_jadwal_berbeda CHECK (jadwal_pemohon <> jadwal_rekan),
    CONSTRAINT chk_catatan_tolak
        CHECK (status NOT IN ('ditolak_rekan', 'ditolak_manager')
               OR (catatan_penolakan IS NOT NULL AND btrim(catatan_penolakan) <> '')),
    CONSTRAINT chk_keputusan_manager
        CHECK (status NOT IN ('disetujui', 'ditolak_manager')
               OR (diputuskan_oleh IS NOT NULL AND waktu_diputuskan IS NOT NULL))
);

CREATE INDEX idx_jadwal_tanggal        ON jadwal (tanggal);
CREATE INDEX idx_jadwal_user           ON jadwal (user_id, tanggal);
CREATE INDEX idx_izin_user_status      ON izin_cuti (user_id, status_approval);
CREATE INDEX idx_absensi_user          ON absensi (user_id);

-- Index untuk pencarian token reset password & daftar pengajuan tukar shift
CREATE INDEX idx_password_resets_token ON password_resets (token);
CREATE INDEX idx_password_resets_email_created ON password_resets (email, created_at DESC);
CREATE INDEX idx_tukar_pemohon         ON tukar_shift (pemohon_id, status);
CREATE INDEX idx_tukar_rekan           ON tukar_shift (rekan_id, status);

-- Cegah 1 jadwal masuk ke 2 pengajuan aktif bersamaan
CREATE UNIQUE INDEX uq_ts_aktif_pemohon ON tukar_shift (jadwal_pemohon)
    WHERE status IN ('menunggu_rekan', 'menunggu_manager');
CREATE UNIQUE INDEX uq_ts_aktif_rekan   ON tukar_shift (jadwal_rekan)
    WHERE status IN ('menunggu_rekan', 'menunggu_manager');