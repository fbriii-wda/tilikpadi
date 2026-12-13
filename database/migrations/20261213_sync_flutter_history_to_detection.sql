ALTER TABLE `detection`
    MODIFY COLUMN `confidence` FLOAT NULL DEFAULT NULL,
    ADD COLUMN `source_ref` VARCHAR(160) NULL DEFAULT NULL AFTER `image_path`,
    ADD UNIQUE KEY `uq_detection_user_source_ref` (`id_user`, `source_ref`);
