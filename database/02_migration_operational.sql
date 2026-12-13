-- Migrasi skema operasional ShuttleBook untuk MySQL 8.0.16 atau lebih baru.
-- Pilih basis data tujuan dan hentikan proses penulisan data sebelum menjalankan migrasi.
-- MySQL menerapkan setiap ALTER secara atomik. Pemeriksaan metadata memungkinkan migrasi dijalankan ulang.
SET @sb_schema = DATABASE();
SET @sb_clauses = CONCAT_WS(', ',
  IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=@sb_schema AND table_name='transactions' AND column_name='checkout_key'),
     NULL, 'ADD COLUMN checkout_key CHAR(32) NULL'),
  IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=@sb_schema AND table_name='transactions' AND column_name='payment_deadline_at'),
     NULL, 'ADD COLUMN payment_deadline_at DATETIME NULL'),
  IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=@sb_schema AND table_name='transactions' AND column_name='booking_snapshot'),
     NULL, 'ADD COLUMN booking_snapshot JSON NULL'),
  IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=@sb_schema AND table_name='transactions' AND column_name='active_reservation_id'),
     NULL, 'ADD COLUMN active_reservation_id INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN status IN (''Draft'', ''Pending'', ''Lunas'') THEN reservation_id END) STORED'),
  IF(EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=@sb_schema AND table_name='transactions' AND column_name='checkout_key' AND non_unique=0),
     NULL, 'ADD UNIQUE INDEX uq_checkout_key (checkout_key)'),
  IF(EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=@sb_schema AND table_name='transactions' AND column_name='active_reservation_id' AND non_unique=0),
     NULL, 'ADD UNIQUE INDEX uq_active_reservation_id (active_reservation_id)'),
  IF(EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema=@sb_schema AND table_name='transactions' AND column_name='reservation_id' AND seq_in_index=1 AND non_unique=1),
     NULL, 'ADD INDEX ix_transaction_reservation (reservation_id)')
);
SET @sb_sql = IF(@sb_clauses='', 'DO 0', CONCAT('ALTER TABLE transactions ', @sb_clauses));
PREPARE sb_migration FROM @sb_sql;
EXECUTE sb_migration;
DEALLOCATE PREPARE sb_migration;

-- Hapus hanya indeks unik yang terdiri dari reservation_id saja. Pertahankan indeks pendukung kunci asing.
SELECT GROUP_CONCAT(CONCAT('DROP INDEX `', REPLACE(index_name, '`', '``'), '`') SEPARATOR ', ')
INTO @sb_legacy
FROM (
  SELECT index_name FROM information_schema.statistics
  WHERE table_schema=@sb_schema AND table_name='transactions' AND non_unique=0
  GROUP BY index_name HAVING COUNT(*)=1 AND MAX(column_name)='reservation_id'
) AS legacy_indexes;
SET @sb_sql = IF(@sb_legacy IS NULL, 'DO 0', CONCAT('ALTER TABLE transactions ', @sb_legacy));
PREPARE sb_migration FROM @sb_sql;
EXECUTE sb_migration;
DEALLOCATE PREPARE sb_migration;

SET @sb_sql = IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=@sb_schema AND table_name='racket_rentals' AND column_name='nama_item'),
                 'DO 0', 'ALTER TABLE racket_rentals ADD COLUMN nama_item VARCHAR(100) NULL');
PREPARE sb_migration FROM @sb_sql;
EXECUTE sb_migration;
DEALLOCATE PREPARE sb_migration;

CREATE TABLE IF NOT EXISTS booking_adjustments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  reservation_id INT UNSIGNED NOT NULL,
  target_slot_id INT UNSIGNED NULL,
  type ENUM('Reschedule', 'Refund') NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  status ENUM('Pending', 'Applied', 'Closed') NOT NULL DEFAULT 'Pending',
  reason VARCHAR(255) NOT NULL,
  reference VARCHAR(100) NULL,
  transaction_id INT UNSIGNED NULL UNIQUE,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  applied_at DATETIME NULL,
  CONSTRAINT fk_adj_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE RESTRICT,
  CONSTRAINT fk_adj_target_slot FOREIGN KEY (target_slot_id) REFERENCES schedules(id) ON DELETE RESTRICT,
  CONSTRAINT fk_adj_transaction FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE RESTRICT,
  CONSTRAINT fk_adj_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS return_actions (
  action_key CHAR(32) NOT NULL PRIMARY KEY,
  rental_id INT UNSIGNED NOT NULL,
  CONSTRAINT fk_return_rental FOREIGN KEY (rental_id) REFERENCES racket_rentals(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
