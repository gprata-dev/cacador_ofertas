-- Initial application schema for MySQL 8.

CREATE TABLE `free_games` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `app_id` VARCHAR(50) NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `link` VARCHAR(500) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `app_id_UNIQUE` (`app_id`),
    KEY `idx_link_created` (`link`(255), `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `tracked_products` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `url` VARCHAR(2048) NOT NULL,
    `target_price` DECIMAL(10,2) NOT NULL,
    `last_price` DECIMAL(10,2) DEFAULT NULL,
    `product_name` VARCHAR(255) DEFAULT 'Buscando nome...',
    `last_checked` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `last_notified_at` DATETIME DEFAULT NULL,
    `last_notified_price` DECIMAL(10,2) DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_url` (`url`(255))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `webcontinental_state` (
    `id` TINYINT UNSIGNED NOT NULL,
    `status` VARCHAR(16) NOT NULL,
    `image_hash` CHAR(64) NOT NULL,
    `notified_chats` JSON DEFAULT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
