CREATE TABLE `api_token` (
    `id_api_token` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_user` INT NOT NULL,
    `token_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `revoked_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id_api_token`),
    UNIQUE KEY `uq_api_token_hash` (`token_hash`),
    KEY `idx_api_token_user_expiration` (`id_user`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
