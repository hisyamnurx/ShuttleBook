-- Simpan jadwal saat reservasi ditutup. Riwayat lama tanpa bukti tetap NULL.
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE()
 AND table_name='reservations' AND column_name='closed_snapshot'),
 'SELECT 1', 'ALTER TABLE reservations ADD COLUMN closed_snapshot JSON NULL');
PREPARE snapshot_stmt FROM @ddl;
EXECUTE snapshot_stmt;
DEALLOCATE PREPARE snapshot_stmt;
