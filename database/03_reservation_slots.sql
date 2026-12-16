-- Jalankan setelah migrasi operasional pada basis data ShuttleBook yang dipilih.
-- Reservasi satu slot tetap memakai reservations.schedule_id.
CREATE TABLE IF NOT EXISTS reservation_slots (
 reservation_id INT UNSIGNED NOT NULL,
 schedule_id INT UNSIGNED NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 active TINYINT NOT NULL DEFAULT 1,
 active_schedule_id INT UNSIGNED GENERATED ALWAYS AS (IF(active=1,schedule_id,NULL)) STORED,
 PRIMARY KEY (reservation_id,schedule_id),
 UNIQUE KEY uq_reserved_slot (active_schedule_id),
 FOREIGN KEY (reservation_id) REFERENCES reservations(id),
 FOREIGN KEY (schedule_id) REFERENCES schedules(id)
) ENGINE=InnoDB;
