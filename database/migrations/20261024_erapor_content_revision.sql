-- Additive content revision workflow; existing values, approval evidence and PDFs remain untouched.
CREATE TABLE erapor_revisi_isian (
 id INT AUTO_INCREMENT PRIMARY KEY,
 sesi_id INT NOT NULL,
 jenis ENUM('MAIN','PPI') NOT NULL,
 tahap_id INT NULL,
 tahap_kode VARCHAR(40) NOT NULL,
 peminta_id INT NOT NULL,
 pic_id INT NOT NULL,
 catatan TEXT NOT NULL,
 status ENUM('OPEN','RETURNED','CLOSED','SUPERSEDED') NOT NULL DEFAULT 'OPEN',
 bukti_sebelum JSON NOT NULL,
 dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 dikirim_pada DATETIME NULL,
 selesai_pada DATETIME NULL,
 KEY erapor_revisi_active(sesi_id,status),
 FOREIGN KEY (sesi_id) REFERENCES erapor_sesi(id) ON DELETE RESTRICT,
 FOREIGN KEY (peminta_id) REFERENCES users(id) ON DELETE RESTRICT,
 FOREIGN KEY (pic_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE erapor_revisi_dokumen (
 revisi_id INT NOT NULL,
 dokumen_id INT NOT NULL,
 jenis_dokumen VARCHAR(16) NOT NULL,
 sebelum JSON NOT NULL,
 sesudah JSON NULL,
 PRIMARY KEY(revisi_id,dokumen_id),
 FOREIGN KEY (revisi_id) REFERENCES erapor_revisi_isian(id) ON DELETE RESTRICT,
 FOREIGN KEY (dokumen_id) REFERENCES erapor_dokumen(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE erapor_revisi_log (
 id INT AUTO_INCREMENT PRIMARY KEY,
 revisi_id INT NOT NULL,
 aktor_id INT NOT NULL,
 aksi VARCHAR(32) NOT NULL,
 dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (revisi_id) REFERENCES erapor_revisi_isian(id) ON DELETE RESTRICT,
 FOREIGN KEY (aktor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
