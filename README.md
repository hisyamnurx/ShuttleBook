# ShuttleBook

ShuttleBook adalah aplikasi web reservasi lapangan badminton dan kasir (POS). Penyewa dapat memilih jadwal, menyewa raket, membeli produk, membayar, mengunduh invoice, dan memberi ulasan. Admin mengelola lapangan, reservasi, pembayaran tunai, inventori, dan laporan.

**Kelompok 3 | Implementasi dan Pengujian Perangkat Lunak (IPPL)**  
S1 Teknik Informatika, Universitas Telkom Kampus Purwokerto

| Anggota | NIM |
|---|---|
| Setyo Nugroho | 103112400024 |
| Hisyam Nurdiatmoko | 103112400049 |
| Mohammad Reyhan Aretha Fatin | 103112400078 |
| Muhammad Faris Rachmadi | 103112400079 |

[Hosting utama](https://shuttlebook.eclyzer.com) · [Hosting cadangan](https://shuttlebook.eclyzer.net)

Data kedua hosting terpisah. Selesaikan transaksi pada alamat yang digunakan saat memesan. Pembayaran digital (QRIS, e-wallet, dan transfer) serta refund hanya simulasi. Gunakan tombol simulator tanpa mengirim uang sungguhan. Admin mengesahkan pembayaran tunai dan mencatat penyelesaian refund simulasi.

## Kebutuhan

- PHP CLI 64-bit versi 8.3 atau lebih baru. Instalasi lokal diuji dengan PHP 8.6.0. Aktifkan PDO MySQL, mbstring, DOM, iconv, GD dengan PNG, dan session. Uji HTTP memerlukan cURL dan `proc_open`.
- MySQL 8.0.16 atau lebih baru dengan InnoDB, klien `mysql`, dan Composer 2. Versi MySQL yang diuji adalah 8.0.46.
- Peramban modern untuk antarmuka HTML, CSS, dan JavaScript. Pengujian peramban otomatis memerlukan Node.js 22.4+ dan Google Chrome.

## Struktur proyek

| Lokasi | Isi |
|---|---|
| `public/` | Direktori web, router, CSS, JavaScript, dan gambar |
| `src/` | Kelas domain, layanan, pengendali HTTP, repositori, dan infrastruktur |
| `views/` | Templat halaman Penyewa dan Admin |
| `database/` | Skema, migrasi, dan data demo |
| `tests/` | Pengujian domain, Tugas 9, integrasi, konkurensi, dan peramban |
| `bootstrap.php`, `composer.*` | Konfigurasi awal, pemuatan kelas, dan dependensi termasuk Dompdf |
| `storage/` | Data lokal yang dibuat saat aplikasi berjalan, termasuk invoice dan log |

## Instalasi dari ZIP

Ekstrak ZIP ke folder yang dapat ditulisi. Buka PowerShell di folder `ShuttleBook` yang berisi `composer.json`. Pastikan `php`, `composer`, dan `mysql` tersedia di PATH. Tidak perlu melakukan clone.

### 1. Pasang dependensi dan buat konfigurasi

```powershell
php -v
php -m
composer install
composer check-platform-reqs
Copy-Item .env.example .env
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Salin hasil perintah terakhir ke `PAYMENT_MOCK_SECRET` di `.env`. Gunakan rahasia lokal baru. Sesuaikan `DB_HOST` (127.0.0.1), `DB_PORT` (3306), `DB_USER`, dan `DB_PASSWORD` dengan MySQL lokal. Gunakan `DB_NAME=shuttlebook` dalam huruf kecil, termasuk di Linux. Nilai variabel lingkungan sistem yang sudah diatur akan mendahului isi berkas. Jangan menyertakan `.env` dalam pengumpulan atau Git.

### 2. Siapkan database baru

Jalankan layanan MySQL. Dari folder proyek, masuk dengan akun pengelola MySQL lokal yang dapat membuat database dan tabel. Sesuaikan port dan nama pengguna jika perlu.

```powershell
mysql -h 127.0.0.1 -P 3306 -u root -p
```

Jalankan perintah ini di konsol MySQL **hanya jika database `shuttlebook` belum ada**. Skema awal membuat 15 tabel dan lima akun demo. Migrasi 02 dan 03 melengkapinya menjadi 18 tabel. Migrasi 04 menambahkan kolom riwayat pada tabel reservasi. Jika terjadi kesalahan, hentikan proses dan periksa penyebabnya.

```sql
SOURCE database/01_schema_base.sql
USE shuttlebook;
SOURCE database/02_migration_operational.sql
SOURCE database/03_reservation_slots.sql
SOURCE database/04_closed_snapshot.sql
SHOW TABLES;
```

Untuk memperbarui instalasi lama, cadangkan database dan pilih database ShuttleBook. Jalankan migrasi 03 dan 04 untuk versi 17 tabel atau hanya migrasi 04 jika tabel reservation_slots sudah ada. Jadwal disimpan saat reservasi ditutup. Riwayat yang ditutup sebelum migrasi tetap memakai data jadwal yang tersedia.

Gunakan akun MySQL lokal khusus aplikasi. Jika belum ada, ganti penanda kata sandi berikut dengan kata sandi lokal baru, lalu jalankan perintah ini. Untuk akun yang sudah ada, cukup berikan hak yang diperlukan. Samakan kredensial dengan `.env`.

```sql
CREATE USER 'shuttlebook_app'@'127.0.0.1' IDENTIFIED BY 'GANTI_DENGAN_PASSWORD_LOKAL';
GRANT SELECT, INSERT, UPDATE, DELETE ON shuttlebook.* TO 'shuttlebook_app'@'127.0.0.1';
EXIT
```

### 3. Buat jadwal dan jalankan aplikasi

Kembali ke PowerShell. Seed menambahkan jadwal hari ini hingga 14 hari ke depan dan contoh transaksi. Jalankan lagi saat membutuhkan jadwal baru.

```powershell
php database/seed_demo.php
php -S 127.0.0.1:8080 -t public public/router.php
```

Buka [aplikasi lokal](http://127.0.0.1:8080/). Hentikan server dengan Ctrl+C. Jika port terpakai, ganti port pada perintah dan `APP_URL` di `.env`. Gunakan hanya `public/` sebagai direktori web.

**Cara cepat di Windows.** Setelah langkah instalasi dan seed selesai, klik dua kali `start.bat` sebagai pengganti perintah `php -S`. Klik `stop.bat` untuk menghentikan server yang dijalankan dengan cara ini. Kedua tombol menggunakan skrip pendukung `scripts/server.ps1`. Skrip memprioritaskan PHP portabel di `runtime/php86/` jika tersedia, lalu mencari `php.exe` di PATH. Runtime tidak disertakan.

Mode bawaan hanya melayani komputer sendiri. Jika port 8080 terpakai, gunakan alamat yang ditampilkan. Untuk jaringan tepercaya, `.\start.bat -Lan` mengaktifkan akses LAN dan dapat meminta izin firewall. Hentikan server dengan `stop.bat` setelah selesai.

## Pesan beberapa jam dan lapangan

Pada halaman Lapangan, pilih tanggal, lalu klik satu atau beberapa jam. Buka Matriks Semua untuk memilih lapangan lain pada tanggal yang sama. Klik lagi slot hijau atau tanda silang pada ringkasan untuk melepas pilihan. Mengganti tanggal mengosongkan pilihan.

Semua slot dibayar dalam satu transaksi. Jika salah satu slot sudah diambil, sistem menolak seluruh pilihan. Rincian biaya tersedia di Riwayat melalui Detail & Aksi dan pada invoice. Untuk reservasi gabungan, perubahan jadwal berlaku per slot pada tanggal yang sama. Pembatalan berlaku untuk seluruh reservasi.

## Akun demo lokal

| Username | Kata sandi | Peran |
|---|---|---|
| admin_sb | password | Admin |
| rizky_r | password | Penyewa |
| fajar_n | password | Penyewa |
| nadia_p | password | Penyewa |
| salsa_a | password | Penyewa |

Akun ini hanya untuk instalasi lokal baru. Masuk dengan username atau email contoh yang tercatat di SQL. Akun hosting dikelola terpisah. Gunakan akun yang diberikan tim untuk UAT. Jangan memublikasikan instalasi berisi data dan kata sandi contoh.

## Pengujian lokal

Pengujian integrasi menambah dan mengubah data. Siapkan database kosong bernama `shuttlebook_test` di MySQL lokal. Jangan gunakan database demo, hosting, atau data UAT. Hentikan server demo sebelum menjalankan langkah ini.

**1. Buat salinan skema dan konfigurasi uji** dari folder proyek di PowerShell. Pastikan belum ada `.env.test` atau database `shuttlebook_test` yang perlu dipertahankan.

```powershell
New-Item -ItemType Directory -Force storage | Out-Null
$sql = Get-Content database/01_schema_base.sql -Raw -Encoding UTF8
$sql = $sql.Replace('CREATE DATABASE shuttlebook', 'CREATE DATABASE shuttlebook_test').Replace('USE shuttlebook;', 'USE shuttlebook_test;')
[IO.File]::WriteAllText("$PWD/storage/schema_test.sql", $sql)
$cfg = Get-Content .env -Raw -Encoding UTF8
[IO.File]::WriteAllText("$PWD/.env.test", $cfg.Replace('DB_NAME=shuttlebook', 'DB_NAME=shuttlebook_test'))
mysql -h 127.0.0.1 -P 3306 -u root -p
```

Di konsol MySQL, sesuaikan nama akun aplikasi jika berbeda.

```sql
SOURCE storage/schema_test.sql
USE shuttlebook_test;
SOURCE database/02_migration_operational.sql
SOURCE database/03_reservation_slots.sql
SOURCE database/04_closed_snapshot.sql
GRANT SELECT, INSERT, UPDATE, DELETE ON shuttlebook_test.* TO 'shuttlebook_app'@'127.0.0.1';
EXIT
```

**2. Jalankan pengujian PHP.** Pastikan `.env.test` menunjuk ke `shuttlebook_test` dan tidak ada variabel lingkungan `DB_*` yang menimpanya. Uji integrasi menjalankan dua proses pemesanan dan server HTTP lokal secara otomatis.

```powershell
$env:SHUTTLEBOOK_ENV_FILE = "$PWD/.env.test"
php database/seed_demo.php
php tests/test_domain_unit.php
php tests/test_tugas9.php
php tests/test_fr_all.php
```

Tugas 9 memeriksa validasi booking, POS, dan pembayaran tunai di sisi layanan. Uji FR-01 sampai FR-20 mencakup reservasi, stok, pembayaran, invoice, laporan, dan hak akses.

**3. Uji peramban.** Di terminal yang sama, jalankan server dengan konfigurasi uji. Di terminal kedua, jalankan skrip Node.js dari folder proyek.

```powershell
# Terminal pertama
php -S 127.0.0.1:8080 -t public public/router.php
```

```powershell
# Terminal kedua
$env:SB_QA_PORT = '8080'
node tests/browser_qa.cjs
```

Jika Chrome terpasang di lokasi lain, isi `$env:CHROME_PATH` dengan lokasi executable Chrome sebelum menjalankan skrip. Hasil muncul di terminal dan tangkapan layar disimpan di `docs/screenshots/`. Hentikan server dengan Ctrl+C. Tutup kedua terminal atau hapus variabel uji di terminal masing-masing agar sesi demo berikutnya kembali memakai `.env`.
