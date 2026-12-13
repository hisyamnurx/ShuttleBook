-- TUGAS 5 KELOMPOK 3
-- ShuttleBook: Sistem Reservasi Lapangan Badminton Berbasis Web
-- Gunakan MySQL 8.0.16 atau lebih baru dengan mesin penyimpanan InnoDB.
-- Skema awal berisi 15 tabel beserta data contoh untuk demo.
-- Jalankan pada basis data baru. Skrip ini tidak menjalankan DROP atau TRUNCATE.
CREATE DATABASE shuttlebook
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE shuttlebook;
SET NAMES utf8mb4;
SET @hash_demo = CONCAT(
  '$2y$12$0EDlkhm.7Nucdq3Mq9ci8eLTyivZRuvLUFeck2/dD7MuZ2SMfJCjq'
);

-- Bagian A. Pembuatan tabel

-- 01. Pengguna
CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama_lengkap VARCHAR(100) NOT NULL,
  email VARCHAR(100) NOT NULL UNIQUE,
  no_telp VARCHAR(20) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('Admin', 'Penyewa') NOT NULL,
  status ENUM('Aktif', 'Nonaktif') NOT NULL DEFAULT 'Aktif',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 02. Lapangan
CREATE TABLE courts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL UNIQUE,
  deskripsi TEXT,
  harga_per_jam DECIMAL(12,2) NOT NULL,
  status ENUM('Aktif', 'Nonaktif') NOT NULL DEFAULT 'Aktif',
  CONSTRAINT ck_courts_harga CHECK (harga_per_jam >= 0)
) ENGINE=InnoDB;

-- 03. Jadwal Lapangan
CREATE TABLE schedules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  court_id INT UNSIGNED NOT NULL,
  tanggal DATE NOT NULL,
  jam_mulai TIME NOT NULL,
  jam_selesai TIME NOT NULL,
  status_slot ENUM('Tersedia', 'Ditahan', 'Terpesan',
                   'Maintenance') NOT NULL DEFAULT 'Tersedia',
  CONSTRAINT fk_schedule_court FOREIGN KEY (court_id)
    REFERENCES courts(id) ON DELETE RESTRICT,
  CONSTRAINT uq_schedule_start
    UNIQUE (court_id, tanggal, jam_mulai),
  CONSTRAINT ck_schedule_jam CHECK (jam_selesai > jam_mulai),
  INDEX idx_schedule_tanggal (tanggal, status_slot)
) ENGINE=InnoDB;

-- 04. Reservasi
CREATE TABLE reservations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode_booking VARCHAR(30) NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  schedule_id INT UNSIGNED NOT NULL,
  status ENUM('Menunggu Pembayaran', 'Confirmed', 'Selesai',
              'Dibatalkan', 'Kedaluwarsa') NOT NULL,
  total_lapangan DECIMAL(12,2) NOT NULL,
  created_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  active_schedule_id INT UNSIGNED GENERATED ALWAYS AS
    (CASE WHEN status IN ('Menunggu Pembayaran', 'Confirmed')
      THEN schedule_id ELSE NULL END) STORED,
  CONSTRAINT uq_reservation_active UNIQUE (active_schedule_id),
  CONSTRAINT fk_reservation_user FOREIGN KEY (user_id)
    REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_reservation_schedule FOREIGN KEY (schedule_id)
    REFERENCES schedules(id) ON DELETE RESTRICT,
  CONSTRAINT ck_reservation_total CHECK (total_lapangan >= 0),
  CONSTRAINT ck_reservation_expiry CHECK (expires_at > created_at),
  INDEX idx_reservation_status (status)
) ENGINE=InnoDB;

-- 05. Riwayat Reservasi
CREATE TABLE reservation_histories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT UNSIGNED NOT NULL,
  status_lama VARCHAR(30) NOT NULL,
  status_baru VARCHAR(30) NOT NULL,
  catatan TEXT NOT NULL,
  changed_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_history_reservation FOREIGN KEY (reservation_id)
    REFERENCES reservations(id) ON DELETE RESTRICT,
  CONSTRAINT fk_history_actor FOREIGN KEY (changed_by)
    REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT ck_history_status CHECK (status_lama <> status_baru)
) ENGINE=InnoDB;

-- 06. Data raket
CREATE TABLE rackets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(30) NOT NULL UNIQUE,
  nama VARCHAR(100) NOT NULL,
  harga_sewa DECIMAL(12,2) NOT NULL,
  stok INT NOT NULL,
  status ENUM('Aktif', 'Nonaktif') NOT NULL DEFAULT 'Aktif',
  CONSTRAINT ck_racket_harga CHECK (harga_sewa >= 0),
  CONSTRAINT ck_racket_stok CHECK (stok >= 0)
) ENGINE=InnoDB;

-- 07. Produk POS
CREATE TABLE products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(30) NOT NULL UNIQUE,
  nama VARCHAR(100) NOT NULL,
  satuan VARCHAR(20) NOT NULL,
  harga DECIMAL(12,2) NOT NULL,
  stockmin INT NOT NULL DEFAULT 0,
  stok INT NOT NULL DEFAULT 0,
  status ENUM('Aktif', 'Nonaktif') NOT NULL DEFAULT 'Aktif',
  CONSTRAINT ck_product_harga CHECK (harga >= 0),
  CONSTRAINT ck_product_stockmin CHECK (stockmin >= 0),
  CONSTRAINT ck_product_stok CHECK (stok >= 0)
) ENGINE=InnoDB;

-- 08. Transaksi Penjualan
CREATE TABLE transactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nomor_transaksi VARCHAR(30) NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  reservation_id INT UNSIGNED NULL UNIQUE,
  subtotal DECIMAL(12,2) NOT NULL,
  grand_total DECIMAL(12,2) NOT NULL,
  status ENUM('Draft', 'Pending', 'Lunas', 'Batal') NOT NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_transaction_user FOREIGN KEY (user_id)
    REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_transaction_reservation FOREIGN KEY (reservation_id)
    REFERENCES reservations(id) ON DELETE RESTRICT,
  CONSTRAINT ck_transaction_total
    CHECK (subtotal >= 0 AND grand_total = subtotal),
  INDEX idx_transaction_date (created_at, status)
) ENGINE=InnoDB;

-- 09. Detail Produk Penjualan
CREATE TABLE transaction_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transaction_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  nama_item VARCHAR(100) NOT NULL,
  qty INT NOT NULL,
  harga_satuan DECIMAL(12,2) NOT NULL,
  subtotal DECIMAL(12,2) GENERATED ALWAYS AS
    (ROUND(qty * harga_satuan, 2)) STORED,
  CONSTRAINT fk_item_transaction FOREIGN KEY (transaction_id)
    REFERENCES transactions(id) ON DELETE RESTRICT,
  CONSTRAINT fk_item_product FOREIGN KEY (product_id)
    REFERENCES products(id) ON DELETE RESTRICT,
  CONSTRAINT uq_item_product UNIQUE (transaction_id, product_id),
  CONSTRAINT ck_item_qty CHECK (qty > 0),
  CONSTRAINT ck_item_harga CHECK (harga_satuan >= 0)
) ENGINE=InnoDB;

-- 10. Detail Penyewaan Raket
CREATE TABLE racket_rentals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transaction_id INT UNSIGNED NOT NULL,
  racket_id INT UNSIGNED NOT NULL,
  qty INT NOT NULL,
  harga_satuan DECIMAL(12,2) NOT NULL,
  subtotal DECIMAL(12,2) GENERATED ALWAYS AS
    (ROUND(qty * harga_satuan, 2)) STORED,
  qty_dikembalikan INT NOT NULL DEFAULT 0,
  returned_at DATETIME NULL,
  CONSTRAINT fk_rental_transaction FOREIGN KEY (transaction_id)
    REFERENCES transactions(id) ON DELETE RESTRICT,
  CONSTRAINT fk_rental_racket FOREIGN KEY (racket_id)
    REFERENCES rackets(id) ON DELETE RESTRICT,
  CONSTRAINT uq_rental_racket UNIQUE (transaction_id, racket_id),
  CONSTRAINT ck_rental_qty CHECK (qty > 0),
  CONSTRAINT ck_rental_harga CHECK (harga_satuan >= 0),
  CONSTRAINT ck_rental_return CHECK
    (qty_dikembalikan BETWEEN 0 AND qty),
  CONSTRAINT ck_rental_return_time CHECK
    ((qty_dikembalikan = 0 AND returned_at IS NULL) OR
     (qty_dikembalikan > 0 AND returned_at IS NOT NULL))
) ENGINE=InnoDB;

-- 11. Pembayaran
CREATE TABLE payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transaction_id INT UNSIGNED NOT NULL,
  metode ENUM('Cash', 'QRIS', 'E-Wallet', 'Transfer') NOT NULL,
  gateway_ref VARCHAR(100) NULL UNIQUE,
  nominal DECIMAL(12,2) NOT NULL,
  uang_diterima DECIMAL(12,2) NULL,
  kembalian DECIMAL(12,2) NOT NULL DEFAULT 0,
  status ENUM('Pending', 'Paid', 'Failed', 'Expired') NOT NULL,
  paid_at DATETIME NULL,
  diproses_oleh INT UNSIGNED NULL,
  paid_transaction_id INT UNSIGNED GENERATED ALWAYS AS
    (CASE WHEN status = 'Paid' THEN transaction_id END) STORED,
  CONSTRAINT uq_payment_paid UNIQUE (paid_transaction_id),
  CONSTRAINT fk_payment_transaction FOREIGN KEY (transaction_id)
    REFERENCES transactions(id) ON DELETE RESTRICT,
  CONSTRAINT fk_payment_actor FOREIGN KEY (diproses_oleh)
    REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT ck_payment_nominal CHECK (nominal > 0),
  CONSTRAINT ck_payment_cash CHECK (
    (metode = 'Cash' AND uang_diterima IS NOT NULL
     AND uang_diterima >= nominal AND diproses_oleh IS NOT NULL
     AND kembalian = uang_diterima - nominal) OR
    (metode <> 'Cash' AND uang_diterima IS NULL
     AND kembalian = 0 AND gateway_ref IS NOT NULL)),
  CONSTRAINT ck_payment_time CHECK (
    (status = 'Paid' AND paid_at IS NOT NULL) OR
    (status <> 'Paid' AND paid_at IS NULL)),
  INDEX idx_payment_status (status, paid_at)
) ENGINE=InnoDB;

-- 12. Bukti pembayaran
CREATE TABLE invoices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transaction_id INT UNSIGNED NOT NULL,
  nomor_invoice VARCHAR(30) NOT NULL UNIQUE,
  file_path VARCHAR(255) NOT NULL,
  is_active TINYINT NOT NULL DEFAULT 1,
  generated_at DATETIME NOT NULL,
  active_transaction_id INT UNSIGNED GENERATED ALWAYS AS
    (CASE WHEN is_active = 1 THEN transaction_id END) STORED,
  CONSTRAINT uq_invoice_active UNIQUE (active_transaction_id),
  CONSTRAINT fk_invoice_transaction FOREIGN KEY (transaction_id)
    REFERENCES transactions(id) ON DELETE RESTRICT,
  CONSTRAINT ck_invoice_active CHECK (is_active IN (0, 1))
) ENGINE=InnoDB;

-- 13. Penilaian dan ulasan
CREATE TABLE ratings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT UNSIGNED NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  court_id INT UNSIGNED NOT NULL,
  nilai INT NOT NULL,
  ulasan TEXT,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_rating_reservation FOREIGN KEY (reservation_id)
    REFERENCES reservations(id) ON DELETE RESTRICT,
  CONSTRAINT fk_rating_user FOREIGN KEY (user_id)
    REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_rating_court FOREIGN KEY (court_id)
    REFERENCES courts(id) ON DELETE RESTRICT,
  CONSTRAINT ck_rating_nilai CHECK (nilai BETWEEN 1 AND 5)
) ENGINE=InnoDB;

-- 14. Mutasi Stok
CREATE TABLE inventory_movements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transaction_id INT UNSIGNED NULL,
  item_type ENUM('Produk', 'Raket') NOT NULL,
  product_id INT UNSIGNED NULL,
  racket_id INT UNSIGNED NULL,
  jenis ENUM('Masuk', 'Keluar') NOT NULL,
  qty INT NOT NULL,
  catatan VARCHAR(255) NOT NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_movement_transaction FOREIGN KEY (transaction_id)
    REFERENCES transactions(id) ON DELETE RESTRICT,
  CONSTRAINT fk_movement_product FOREIGN KEY (product_id)
    REFERENCES products(id) ON DELETE RESTRICT,
  CONSTRAINT fk_movement_racket FOREIGN KEY (racket_id)
    REFERENCES rackets(id) ON DELETE RESTRICT,
  CONSTRAINT fk_movement_actor FOREIGN KEY (created_by)
    REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT ck_movement_qty CHECK (qty > 0),
  CONSTRAINT ck_movement_item CHECK (
    (item_type = 'Produk' AND product_id IS NOT NULL
     AND racket_id IS NULL) OR
    (item_type = 'Raket' AND racket_id IS NOT NULL
     AND product_id IS NULL))
) ENGINE=InnoDB;

-- 15. Audit Aktivitas
CREATE TABLE audit_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  aksi VARCHAR(100) NOT NULL,
  entity VARCHAR(50) NOT NULL,
  entity_id INT UNSIGNED NOT NULL,
  detail JSON NOT NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id)
    REFERENCES users(id) ON DELETE RESTRICT,
  INDEX idx_audit_entity (entity, entity_id),
  INDEX idx_audit_created (created_at)
) ENGINE=InnoDB;

-- Bagian B. Pengisian lima baris contoh per tabel
START TRANSACTION;

-- 01. users: 5 baris
INSERT INTO users
  (id, nama_lengkap, email, no_telp, username,
   password_hash, role, created_at)
VALUES
  (1, 'Admin ShuttleBook', 'admin@shuttlebook.example',
   '081200000001', 'admin_sb', @hash_demo, 'Admin',
   '2026-10-01 08:00:00'),
  (2, 'Rizky Ramadhan', 'rizky.ramadhan@example.com',
   '081200000002', 'rizky_r', @hash_demo, 'Penyewa',
   '2026-10-01 09:00:00'),
  (3, 'Fajar Nugroho', 'fajar.nugroho@example.com',
   '081200000003', 'fajar_n', @hash_demo, 'Penyewa',
   '2026-10-01 09:10:00'),
  (4, 'Nadia Putri', 'nadia.putri@example.com',
   '081200000004', 'nadia_p', @hash_demo, 'Penyewa',
   '2026-10-01 09:20:00'),
  (5, 'Salsa Amelia', 'salsa.amelia@example.com',
   '081200000005', 'salsa_a', @hash_demo, 'Penyewa',
   '2026-10-01 09:30:00');

-- 02. courts: 5 baris
INSERT INTO courts
  (id, nama, deskripsi, harga_per_jam, status)
VALUES
  (1, 'Lapangan A', 'Indoor, karpet sintetis', 60000, 'Aktif'),
  (2, 'Lapangan B', 'Indoor, karpet sintetis', 70000, 'Aktif'),
  (3, 'Lapangan C', 'Indoor, pencahayaan premium', 80000, 'Aktif'),
  (4, 'Lapangan D', 'Indoor, area tribun', 90000, 'Aktif'),
  (5, 'Lapangan E', 'Indoor, fasilitas premium', 100000, 'Aktif');

-- 03. schedules: 5 baris
INSERT INTO schedules
  (id, court_id, tanggal, jam_mulai, jam_selesai, status_slot)
VALUES
  (1, 1, '2026-10-12', '18:00:00', '19:00:00', 'Terpesan'),
  (2, 2, '2026-10-13', '18:00:00', '19:30:00', 'Terpesan'),
  (3, 3, '2026-10-14', '18:00:00', '20:00:00', 'Terpesan'),
  (4, 4, '2026-10-15', '18:00:00', '19:00:00', 'Terpesan'),
  (5, 5, '2026-10-16', '18:00:00', '20:00:00', 'Terpesan');

-- 04. reservations: 5 baris
INSERT INTO reservations
  (id, kode_booking, user_id, schedule_id, status,
   total_lapangan, created_at, expires_at)
VALUES
  (1, 'SB-20261012-001', 2, 1, 'Selesai', 60000,
   '2026-10-11 09:00:00', '2026-10-11 09:15:00'),
  (2, 'SB-20261013-002', 3, 2, 'Selesai', 105000,
   '2026-10-11 09:20:00', '2026-10-11 09:35:00'),
  (3, 'SB-20261014-003', 4, 3, 'Selesai', 160000,
   '2026-10-11 09:40:00', '2026-10-11 09:55:00'),
  (4, 'SB-20261015-004', 5, 4, 'Selesai', 90000,
   '2026-10-11 10:00:00', '2026-10-11 10:15:00'),
  (5, 'SB-20261016-005', 2, 5, 'Selesai', 200000,
   '2026-10-11 10:20:00', '2026-10-11 10:35:00');

-- 05. reservation_histories: 5 baris
INSERT INTO reservation_histories
  (id, reservation_id, status_lama, status_baru,
   catatan, changed_by, created_at)
VALUES
  (1, 1, 'Confirmed', 'Selesai', 'Sesi lapangan A selesai.',
   1, '2026-10-12 19:00:00'),
  (2, 2, 'Confirmed', 'Selesai', 'Sesi lapangan B selesai.',
   1, '2026-10-13 19:30:00'),
  (3, 3, 'Confirmed', 'Selesai', 'Sesi lapangan C selesai.',
   1, '2026-10-14 20:00:00'),
  (4, 4, 'Confirmed', 'Selesai', 'Sesi lapangan D selesai.',
   1, '2026-10-15 19:00:00'),
  (5, 5, 'Confirmed', 'Selesai', 'Sesi lapangan E selesai.',
   1, '2026-10-16 20:00:00');

-- 06. rackets: 5 baris
INSERT INTO rackets
  (id, kode, nama, harga_sewa, stok, status)
VALUES
  (1, 'RKT-001', 'Raket Latihan', 15000, 6, 'Aktif'),
  (2, 'RKT-002', 'Raket Ringan', 20000, 5, 'Aktif'),
  (3, 'RKT-003', 'Raket Serbaguna', 25000, 4, 'Aktif'),
  (4, 'RKT-004', 'Raket Power', 30000, 6, 'Aktif'),
  (5, 'RKT-005', 'Raket Premium', 35000, 3, 'Aktif');

-- 07. products: 5 baris
INSERT INTO products
  (id, kode, nama, satuan, harga, stockmin, stok, status)
VALUES
  (1, 'PRD-001', 'Air Mineral', 'botol',
   5000, 10, 48, 'Aktif'),
  (2, 'PRD-002', 'Minuman Isotonik', 'botol',
   10000, 10, 29, 'Aktif'),
  (3, 'PRD-003', 'Shuttlecock', 'buah',
   25000, 5, 18, 'Aktif'),
  (4, 'PRD-004', 'Grip Raket', 'buah',
   20000, 5, 14, 'Aktif'),
  (5, 'PRD-005', 'Handuk Olahraga', 'lembar',
   30000, 3, 9, 'Aktif');

-- 08. transactions: 5 baris
INSERT INTO transactions
  (id, nomor_transaksi, user_id, reservation_id,
   subtotal, grand_total, status, created_at)
VALUES
  (1, 'TRX-20261011-001', 2, 1,
   85000, 85000, 'Lunas', '2026-10-11 09:01:00'),
  (2, 'TRX-20261011-002', 3, 2,
   135000, 135000, 'Lunas', '2026-10-11 09:21:00'),
  (3, 'TRX-20261011-003', 4, 3,
   260000, 260000, 'Lunas', '2026-10-11 09:41:00'),
  (4, 'TRX-20261011-004', 5, 4,
   140000, 140000, 'Lunas', '2026-10-11 10:01:00'),
  (5, 'TRX-20261011-005', 2, 5,
   265000, 265000, 'Lunas', '2026-10-11 10:21:00');

-- 09. transaction_items: 5 baris
INSERT INTO transaction_items
  (id, transaction_id, product_id, nama_item, qty, harga_satuan)
VALUES
  (1, 1, 1, 'Air Mineral', 2, 5000),
  (2, 2, 2, 'Minuman Isotonik', 1, 10000),
  (3, 3, 3, 'Shuttlecock', 2, 25000),
  (4, 4, 4, 'Grip Raket', 1, 20000),
  (5, 5, 5, 'Handuk Olahraga', 1, 30000);

-- 10. racket_rentals: 5 baris
INSERT INTO racket_rentals
  (id, transaction_id, racket_id, qty, harga_satuan,
   qty_dikembalikan, returned_at)
VALUES
  (1, 1, 1, 1, 15000, 1, '2026-10-12 19:05:00'),
  (2, 2, 2, 1, 20000, 1, '2026-10-13 19:35:00'),
  (3, 3, 3, 2, 25000, 2, '2026-10-14 20:05:00'),
  (4, 4, 4, 1, 30000, 1, '2026-10-15 19:05:00'),
  (5, 5, 5, 1, 35000, 1, '2026-10-16 20:05:00');

-- 11. payments: 5 baris
INSERT INTO payments
  (id, transaction_id, metode, gateway_ref, nominal,
   uang_diterima, kembalian, status, paid_at, diproses_oleh)
VALUES
  (1, 1, 'Cash', NULL, 85000, 100000, 15000,
   'Paid', '2026-10-11 09:05:00', 1),
  (2, 2, 'Cash', NULL, 135000, 150000, 15000,
   'Paid', '2026-10-11 09:25:00', 1),
  (3, 3, 'QRIS', 'MOCK-QRIS-003', 260000, NULL, 0,
   'Paid', '2026-10-11 09:45:00', NULL),
  (4, 4, 'Cash', NULL, 140000, 150000, 10000,
   'Paid', '2026-10-11 10:05:00', 1),
  (5, 5, 'Transfer', 'MOCK-TRF-005', 265000, NULL, 0,
   'Paid', '2026-10-11 10:25:00', NULL);

-- 12. invoices: 5 baris
INSERT INTO invoices
  (id, transaction_id, nomor_invoice, file_path, generated_at)
VALUES
  (1, 1, 'INV-SB-001', 'invoices/INV-SB-001.pdf',
   '2026-10-11 09:06:00'),
  (2, 2, 'INV-SB-002', 'invoices/INV-SB-002.pdf',
   '2026-10-11 09:26:00'),
  (3, 3, 'INV-SB-003', 'invoices/INV-SB-003.pdf',
   '2026-10-11 09:46:00'),
  (4, 4, 'INV-SB-004', 'invoices/INV-SB-004.pdf',
   '2026-10-11 10:06:00'),
  (5, 5, 'INV-SB-005', 'invoices/INV-SB-005.pdf',
   '2026-10-11 10:26:00');

-- 13. ratings: 5 baris
INSERT INTO ratings
  (id, reservation_id, user_id, court_id,
   nilai, ulasan, created_at)
VALUES
  (1, 1, 2, 1, 5, 'Lapangan bersih dan nyaman.',
   '2026-10-12 19:15:00'),
  (2, 2, 3, 2, 4, 'Jadwal sesuai dan pelayanan baik.',
   '2026-10-13 19:45:00'),
  (3, 3, 4, 3, 5, 'Pencahayaan sangat baik.',
   '2026-10-14 20:15:00'),
  (4, 4, 5, 4, 4, 'Tribun nyaman untuk menunggu.',
   '2026-10-15 19:15:00'),
  (5, 5, 2, 5, 5, 'Fasilitas lengkap dan terawat.',
   '2026-10-16 20:15:00');

-- 14. inventory_movements: 5 baris
INSERT INTO inventory_movements
  (id, transaction_id, item_type, racket_id, jenis,
   qty, catatan, created_by, created_at)
VALUES
  (1, 1, 'Raket', 1, 'Masuk', 1, 'Pengembalian sewa 1.',
   1, '2026-10-12 19:05:00'),
  (2, 2, 'Raket', 2, 'Masuk', 1, 'Pengembalian sewa 2.',
   1, '2026-10-13 19:35:00'),
  (3, 3, 'Raket', 3, 'Masuk', 2, 'Pengembalian sewa 3.',
   1, '2026-10-14 20:05:00'),
  (4, 4, 'Raket', 4, 'Masuk', 1, 'Pengembalian sewa 4.',
   1, '2026-10-15 19:05:00'),
  (5, 5, 'Raket', 5, 'Masuk', 1, 'Pengembalian sewa 5.',
   1, '2026-10-16 20:05:00');

-- 15. audit_logs: 5 baris
INSERT INTO audit_logs
  (id, user_id, aksi, entity, entity_id, detail, created_at)
VALUES
  (1, 1, 'SELESAIKAN_RESERVASI', 'reservations', 1,
   JSON_OBJECT('dari', 'Confirmed', 'ke', 'Selesai'),
   '2026-10-12 19:00:00'),
  (2, 1, 'SELESAIKAN_RESERVASI', 'reservations', 2,
   JSON_OBJECT('dari', 'Confirmed', 'ke', 'Selesai'),
   '2026-10-13 19:30:00'),
  (3, 1, 'SELESAIKAN_RESERVASI', 'reservations', 3,
   JSON_OBJECT('dari', 'Confirmed', 'ke', 'Selesai'),
   '2026-10-14 20:00:00'),
  (4, 1, 'SELESAIKAN_RESERVASI', 'reservations', 4,
   JSON_OBJECT('dari', 'Confirmed', 'ke', 'Selesai'),
   '2026-10-15 19:00:00'),
  (5, 1, 'SELESAIKAN_RESERVASI', 'reservations', 5,
   JSON_OBJECT('dari', 'Confirmed', 'ke', 'Selesai'),
   '2026-10-16 20:00:00');

COMMIT;

-- BAGIAN C: VERIFIKASI
SELECT 'users' AS nama_tabel, COUNT(*) AS jumlah
FROM users
UNION ALL
SELECT 'courts' AS nama_tabel, COUNT(*) AS jumlah
FROM courts
UNION ALL
SELECT 'schedules' AS nama_tabel, COUNT(*) AS jumlah
FROM schedules
UNION ALL
SELECT 'reservations' AS nama_tabel, COUNT(*) AS jumlah
FROM reservations
UNION ALL
SELECT 'reservation_histories' AS nama_tabel, COUNT(*) AS jumlah
FROM reservation_histories
UNION ALL
SELECT 'rackets' AS nama_tabel, COUNT(*) AS jumlah
FROM rackets
UNION ALL
SELECT 'products' AS nama_tabel, COUNT(*) AS jumlah
FROM products
UNION ALL
SELECT 'transactions' AS nama_tabel, COUNT(*) AS jumlah
FROM transactions
UNION ALL
SELECT 'transaction_items' AS nama_tabel, COUNT(*) AS jumlah
FROM transaction_items
UNION ALL
SELECT 'racket_rentals' AS nama_tabel, COUNT(*) AS jumlah
FROM racket_rentals
UNION ALL
SELECT 'payments' AS nama_tabel, COUNT(*) AS jumlah
FROM payments
UNION ALL
SELECT 'invoices' AS nama_tabel, COUNT(*) AS jumlah
FROM invoices
UNION ALL
SELECT 'ratings' AS nama_tabel, COUNT(*) AS jumlah
FROM ratings
UNION ALL
SELECT 'inventory_movements' AS nama_tabel, COUNT(*) AS jumlah
FROM inventory_movements
UNION ALL
SELECT 'audit_logs' AS nama_tabel, COUNT(*) AS jumlah
FROM audit_logs;

SELECT t.nomor_transaksi,
  r.total_lapangan AS biaya_lapangan,
  COALESCE(p.total_produk, 0) AS biaya_produk,
  COALESCE(k.total_sewa, 0) AS biaya_sewa,
  t.grand_total AS total_tersimpan,
  COALESCE(r.total_lapangan, 0)
    + COALESCE(p.total_produk, 0)
    + COALESCE(k.total_sewa, 0) AS total_hitung
FROM transactions t
LEFT JOIN reservations r ON r.id = t.reservation_id
LEFT JOIN (
  SELECT transaction_id, SUM(subtotal) AS total_produk
  FROM transaction_items GROUP BY transaction_id
) p ON p.transaction_id = t.id
LEFT JOIN (
  SELECT transaction_id, SUM(subtotal) AS total_sewa
  FROM racket_rentals GROUP BY transaction_id
) k ON k.transaction_id = t.id
ORDER BY t.id;
