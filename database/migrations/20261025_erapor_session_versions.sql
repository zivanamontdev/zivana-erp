-- Explicit versioned attempts: archived sessions, grades and published artifacts remain intact.
ALTER TABLE erapor_sesi ADD COLUMN versi INT NOT NULL DEFAULT 1, ADD COLUMN diarsipkan_pada DATETIME NULL, ADD COLUMN slot_aktif TINYINT GENERATED ALWAYS AS (CASE WHEN diarsipkan_pada IS NULL THEN 1 ELSE NULL END) STORED, DROP INDEX murid_id, ADD UNIQUE KEY erapor_sesi_versi (murid_id,periode_id,versi), ADD UNIQUE KEY erapor_sesi_aktif (murid_id,periode_id,slot_aktif);
CREATE TABLE erapor_sesi_pengganti (
 sesi_id INT NOT NULL PRIMARY KEY,
 sesi_sebelumnya_id INT NOT NULL UNIQUE,
 aktor_id INT NOT NULL,
 mode ENUM('UPGRADE_RAS','RESET_RAS') NOT NULL,
 alasan TEXT NOT NULL,
 rencana_json JSON NOT NULL,
 dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(sesi_id) REFERENCES erapor_sesi(id) ON DELETE RESTRICT,
 FOREIGN KEY(sesi_sebelumnya_id) REFERENCES erapor_sesi(id) ON DELETE RESTRICT,
 FOREIGN KEY(aktor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
