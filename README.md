# RF Absensi

Aplikasi web untuk mengelola jadwal kerja, absensi RFID, izin/cuti, dan pertukaran shift pegawai outlet. Aplikasi memiliki area Manager dan Pegawai, menggunakan PHP dan PostgreSQL, serta dapat dijalankan lokal atau di Railway.

## Fitur

### Manager

- Dashboard kondisi kehadiran dan tindak lanjut.
- Kelola akun pegawai, status, jabatan, kontrak, dan UID RFID.
- Kelola master shift dan jadwal mingguan.
- Terminal clock-in dan clock-out menggunakan pembaca RFID yang bertindak seperti keyboard.
- Tinjau pengajuan izin/cuti dan lampirannya.
- Tinjau permintaan tukar shift.
- Lihat riwayat absensi dan rekap bulanan.

### Pegawai

- Lihat dashboard, jadwal, dan riwayat absensi pribadi.
- Clock-in dan clock-out dari halaman absensi.
- Ajukan izin, sakit, atau cuti beserta lampiran yang didukung.
- Ajukan pertukaran shift, menanggapi permintaan rekan, dan melihat statusnya.

## Teknologi dan kebutuhan

- PHP 8.2 atau lebih baru.
- PostgreSQL.
- Ekstensi PHP: `pdo_pgsql`, `mbstring`, dan `fileinfo`.
- Web server yang dapat menjalankan PHP. Railway menggunakan Railpack, FrankenPHP, dan konfigurasi pada `Caddyfile`.

`composer.json` hanya mendeklarasikan versi PHP dan ekstensi yang dibutuhkan Railpack. Proyek ini tidak menggunakan paket Composer eksternal.

## Menjalankan secara lokal

1. Siapkan PHP dan PostgreSQL. Untuk Laragon, pastikan PHP yang dipakai memiliki ekstensi `pdo_pgsql`, `mbstring`, dan `fileinfo` aktif.
2. Buat database PostgreSQL kosong, misalnya `rf_absensi`.
3. Salin `.env.example` menjadi `.env`, lalu isi koneksi database:

   ```dotenv
   APP_TIMEZONE=Asia/Jakarta
   DB_HOST=localhost
   DB_PORT=5432
   DB_NAME=rf_absensi
   DB_USER=postgres
   DB_PASS=password_database_lokal
   ```

4. Jalankan `database/schema.sql` pada database kosong untuk membuat tabel.
5. Untuk data demo, jalankan `database/seed.sql` setelah schema berhasil dibuat.
6. Arahkan document root web server ke folder proyek, yaitu folder yang berisi `index.php`, lalu buka alamat lokal aplikasi.

> **Peringatan data:** `database/schema.sql` menghapus tabel aplikasi dengan `DROP TABLE ... CASCADE`, dan `database/seed.sql` mengosongkan tabel dengan `TRUNCATE`. Keduanya ditujukan untuk setup/reset database demo. Jangan jalankan pada database yang berisi data yang ingin dipertahankan.

### Akun demo

Manager demo dan sebagian besar akun pegawai demo memakai password `password`.

| Peran | Email | Password |
| --- | --- | --- |
| Manager | `manager@richeese.test` | `password` |
| Pegawai | `cashier01@richeese.test` | `password` |

Catatan: hash password akun `RF-EMP21` pada seed saat ini tampak tidak lengkap, jadi akun demo tersebut mungkin tidak dapat login dengan password di atas.

Ganti password demo sebelum aplikasi dibuka ke pengguna lain. Untuk akun pegawai baru yang dibuat manager, pegawai mendaftar menggunakan email yang sudah dimasukkan ke sistem.

## Konfigurasi email reset password

Pengiriman email reset password menggunakan Brevo Transactional Email API melalui HTTPS; tidak menggunakan PHPMailer atau SDK Composer. Isi variabel berikut di `.env` untuk lokal atau di Railway Variables untuk deployment:

```dotenv
APP_URL=https://alamat-aplikasi.example
BREVO_API_KEY=
BREVO_FROM_EMAIL=
BREVO_FROM_NAME="Sistem Absensi Richeese Factory"
```

- `APP_URL` harus berupa URL publik HTTPS pada deployment agar tautan reset mengarah ke aplikasi yang benar.
- `BREVO_API_KEY` adalah API key Brevo. Simpan sebagai secret, jangan masukkan ke Git.
- `BREVO_FROM_EMAIL` harus merupakan sender yang sudah dikonfigurasi/diizinkan di Brevo.
- Tanpa konfigurasi Brevo yang benar, email reset tidak akan terkirim.

## Deploy ke Railway

1. Hubungkan repository GitHub ke service aplikasi Railway dan deploy dari root repository.
2. Tambahkan PostgreSQL service. Pada service aplikasi, isi variabel `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, dan `DB_PASS` dengan Railway reference variables dari service PostgreSQL. Kode juga menerima variabel bawaan `PGHOST`, `PGPORT`, `PGDATABASE`, `PGUSER`, dan `PGPASSWORD`.
3. Pastikan Railpack membaca `composer.json`; deklarasi `ext-pdo_pgsql`, `ext-mbstring`, dan `ext-fileinfo` di sana diperlukan agar ekstensi tersedia saat runtime.
4. Isi `APP_URL` dengan domain publik HTTPS Railway dan isi variabel Brevo seperti pada bagian konfigurasi email.
5. Jalankan `database/schema.sql` satu kali terhadap database PostgreSQL Railway yang kosong. Jalankan `database/seed.sql` hanya bila memang ingin mengisi data demo.
6. Jika lampiran harus bertahan melewati redeploy, pasang Railway Volume pada service aplikasi di `/app/uploads`. Tanpa volume atau penyimpanan persisten lain, file di filesystem deployment dapat hilang saat redeploy.

`Caddyfile` membalas 404 untuk akses langsung ke `/uploads/izin/*`. Lampiran aplikasi disajikan melalui `manager/izin_cuti/file.php`, yang memerlukan login dan membatasi pegawai ke lampiran miliknya sendiri.

## Struktur proyek

```text
auth/                  Login, registrasi, logout, dan reset password
config/                Loader environment, koneksi database, konfigurasi email
database/              Schema dan seed PostgreSQL
includes/              Fungsi umum, autentikasi, layout, dan aturan tukar shift
manager/               Halaman dan proses untuk manager
pegawai/               Halaman dan proses untuk pegawai
assets/                CSS, JavaScript, dan gambar
uploads/izin/           Lampiran pengajuan izin/cuti
Caddyfile              Konfigurasi web server Railway
composer.json          Deklarasi PHP dan ekstensi untuk Railpack
```

## Catatan keamanan operasional

- Jangan commit `.env`, API key, password database, atau kredensial pribadi.
- Jangan gunakan akun demo dan password `password` pada deployment yang dapat diakses umum.
- Batasi akses ke deployment sesuai kebutuhan outlet dan rotasi secret jika pernah terlihat di screenshot, log, atau repository.
- Database demo berisi identitas dan UID RFID sintetis; ganti dengan data yang memang disetujui sebelum penggunaan nyata.
ersih tidak menjamin deployment aktif sudah sama.
ersih tidak menjamin deployment aktif sudah sama.
