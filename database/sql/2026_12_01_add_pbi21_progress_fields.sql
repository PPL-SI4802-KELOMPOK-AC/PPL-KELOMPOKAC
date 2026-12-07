-- PBI-21 schema update for the existing, empty progres_elektrifikasi table.
-- Run manually against database `terangdesa` only after reviewing the live schema.
-- One-time DDL: do not run if any of the added columns/indexes/constraints already exist.
-- Verified before preparing this script: the table had 7 base columns and 0 rows.

ALTER TABLE progres_elektrifikasi
    MODIFY COLUMN tahap_progres VARCHAR(50) NULL COMMENT 'Tahap penanganan wilayah; terpisah dari status pengajuan',
    MODIFY COLUMN tanggal_progres DATE NULL,
    ADD COLUMN status VARCHAR(12) NOT NULL DEFAULT 'draft' COMMENT 'Status catatan progres: draft atau final; berbeda dari status pengajuan' AFTER tanggal_progres,
    ADD COLUMN capaian_kk INT UNSIGNED NULL COMMENT 'Jumlah KK terlayani kumulatif sampai tanggal progres' AFTER status,
    ADD COLUMN finalized_by BIGINT UNSIGNED NULL,
    ADD COLUMN finalized_at TIMESTAMP NULL,
    ADD COLUMN dikoreksi_dari_id BIGINT UNSIGNED NULL,
    ADD COLUMN alasan_koreksi TEXT NULL,
    ADD KEY idx_progres_wilayah_status_tanggal (wilayah_id, status, tanggal_progres),
    ADD KEY idx_progres_pencatat_status (dicatat_oleh, status),
    ADD KEY idx_progres_koreksi_dari (dikoreksi_dari_id),
    ADD CONSTRAINT fk_progres_finalizer FOREIGN KEY (finalized_by) REFERENCES users (id) ON DELETE RESTRICT,
    ADD CONSTRAINT fk_progres_koreksi FOREIGN KEY (dikoreksi_dari_id) REFERENCES progres_elektrifikasi (id) ON DELETE RESTRICT;
