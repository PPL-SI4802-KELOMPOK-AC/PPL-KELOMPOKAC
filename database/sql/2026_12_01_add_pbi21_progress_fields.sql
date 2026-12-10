-- PBI-21 schema update for the existing progres_elektrifikasi table.
-- Target database: terangdesa. Recheck SHOW CREATE TABLE and row count before running.
-- TiDB validates each ALTER against the schema available before that statement.
-- Run statements in order. If any statement fails, inspect the live schema before continuing.
-- This is a one-time script; do not rerun statements that have already succeeded.

ALTER TABLE progres_elektrifikasi
    MODIFY COLUMN tahap_progres VARCHAR(50) NULL COMMENT 'Tahap penanganan wilayah; terpisah dari status pengajuan',
    MODIFY COLUMN tanggal_progres DATE NULL;

ALTER TABLE progres_elektrifikasi
    ADD COLUMN status VARCHAR(12) NOT NULL DEFAULT 'draft' COMMENT 'Status catatan progres: draft atau final; berbeda dari status pengajuan' AFTER tanggal_progres;

ALTER TABLE progres_elektrifikasi
    ADD COLUMN capaian_kk INT UNSIGNED NULL COMMENT 'Jumlah KK terlayani kumulatif sampai tanggal progres' AFTER status;

ALTER TABLE progres_elektrifikasi
    ADD COLUMN finalized_by BIGINT UNSIGNED NULL,
    ADD COLUMN finalized_at TIMESTAMP NULL,
    ADD COLUMN dikoreksi_dari_id BIGINT UNSIGNED NULL,
    ADD COLUMN alasan_koreksi TEXT NULL;

ALTER TABLE progres_elektrifikasi
    ADD KEY idx_progres_wilayah_status_tanggal (wilayah_id, status, tanggal_progres),
    ADD KEY idx_progres_pencatat_status (dicatat_oleh, status),
    ADD KEY idx_progres_koreksi_dari (dikoreksi_dari_id);

ALTER TABLE progres_elektrifikasi
    ADD CONSTRAINT fk_progres_finalizer FOREIGN KEY (finalized_by) REFERENCES users (id) ON DELETE RESTRICT;

ALTER TABLE progres_elektrifikasi
    ADD CONSTRAINT fk_progres_koreksi FOREIGN KEY (dikoreksi_dari_id) REFERENCES progres_elektrifikasi (id) ON DELETE RESTRICT;
