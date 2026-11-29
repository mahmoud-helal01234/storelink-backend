-- StoreLink feature schema updates (MySQL)
-- Run once against the existing StoreLink database.
-- Prerequisites: users, stores, notifications tables already exist.

ALTER TABLE `notifications`
    ADD COLUMN `read_at` TIMESTAMP NULL;

ALTER TABLE `stores`
    ADD COLUMN `address_ar` VARCHAR(255) NULL,
    ADD COLUMN `address_en` VARCHAR(255) NULL,
    ADD COLUMN `description_ar` TEXT NULL,
    ADD COLUMN `description_en` TEXT NULL,
    ADD COLUMN `facebook_url` VARCHAR(255) NULL,
    ADD COLUMN `instagram_url` VARCHAR(255) NULL,
    ADD COLUMN `website_url` VARCHAR(255) NULL;

UPDATE `stores`
SET `address_ar` = `address`, `address_en` = `address`;

ALTER TABLE `stores`
    MODIFY COLUMN `address_ar` VARCHAR(255) NOT NULL,
    MODIFY COLUMN `address_en` VARCHAR(255) NOT NULL,
    DROP COLUMN `address`;

CREATE TABLE `store_branches` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `store_id` BIGINT UNSIGNED NOT NULL,
    `name_ar` VARCHAR(100) NOT NULL,
    `name_en` VARCHAR(100) NOT NULL,
    `lat` DECIMAL(10,7) NOT NULL,
    `long` DECIMAL(10,7) NOT NULL,
    `address_ar` VARCHAR(255) NOT NULL,
    `address_en` VARCHAR(255) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    KEY `store_branches_store_id_id_index` (`store_id`, `id`),
    CONSTRAINT `store_branches_store_id_foreign`
        FOREIGN KEY (`store_id`) REFERENCES `stores` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `store_interior_images` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `store_id` BIGINT UNSIGNED NOT NULL,
    `image_path` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `store_interior_images_store_id_foreign`
        FOREIGN KEY (`store_id`) REFERENCES `stores` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `store_follows` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `store_id` BIGINT UNSIGNED NOT NULL,
    `client_id` BIGINT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `store_follows_store_id_client_id_unique` (`store_id`, `client_id`),
    CONSTRAINT `store_follows_store_id_foreign`
        FOREIGN KEY (`store_id`) REFERENCES `stores` (`user_id`) ON DELETE CASCADE,
    CONSTRAINT `store_follows_client_id_foreign`
        FOREIGN KEY (`client_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `store_reviews` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `store_id` BIGINT UNSIGNED NOT NULL,
    `client_id` BIGINT UNSIGNED NOT NULL,
    `rating` TINYINT UNSIGNED NOT NULL,
    `comment` TEXT NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `store_reviews_store_id_client_id_unique` (`store_id`, `client_id`),
    KEY `store_reviews_store_id_rating_index` (`store_id`, `rating`),
    CONSTRAINT `store_reviews_store_id_foreign`
        FOREIGN KEY (`store_id`) REFERENCES `stores` (`user_id`) ON DELETE CASCADE,
    CONSTRAINT `store_reviews_client_id_foreign`
        FOREIGN KEY (`client_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `store_offers` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `store_id` BIGINT UNSIGNED NOT NULL,
    `name_ar` VARCHAR(150) NOT NULL,
    `name_en` VARCHAR(150) NOT NULL,
    `image` VARCHAR(255) NULL,
    `details_ar` TEXT NOT NULL,
    `details_en` TEXT NOT NULL,
    `starts_at` DATETIME NOT NULL,
    `ends_at` DATETIME NOT NULL,
    `offer_type` ENUM('percentage', 'price', 'pieces') NOT NULL,
    `display_value` DECIMAL(10,2) NOT NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    KEY `store_offers_store_id_starts_at_ends_at_index` (`store_id`, `starts_at`, `ends_at`),
    CONSTRAINT `store_offers_store_id_foreign`
        FOREIGN KEY (`store_id`) REFERENCES `stores` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `store_offer_branches` (
    `store_offer_id` BIGINT UNSIGNED NOT NULL,
    `store_branch_id` BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (`store_offer_id`, `store_branch_id`),
    CONSTRAINT `store_offer_branches_store_offer_id_foreign`
        FOREIGN KEY (`store_offer_id`) REFERENCES `store_offers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `store_offer_branches_store_branch_id_foreign`
        FOREIGN KEY (`store_branch_id`) REFERENCES `store_branches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `store_offer_interactions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `store_offer_id` BIGINT UNSIGNED NOT NULL,
    `client_id` BIGINT UNSIGNED NULL,
    `visitor_id` VARCHAR(100) NOT NULL,
    `event` ENUM('view', 'click') NOT NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `store_offer_interactions_offer_visitor_event_unique` (`store_offer_id`, `visitor_id`, `event`),
    CONSTRAINT `store_offer_interactions_store_offer_id_foreign`
        FOREIGN KEY (`store_offer_id`) REFERENCES `store_offers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `store_offer_interactions_client_id_foreign`
        FOREIGN KEY (`client_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `store_activity_events` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `store_id` BIGINT UNSIGNED NOT NULL,
    `client_id` BIGINT UNSIGNED NULL,
    `visitor_id` VARCHAR(100) NOT NULL,
    `event` ENUM('view', 'facebook_click', 'instagram_click', 'website_click', 'whatsapp_click', 'phone_click', 'location_click') NOT NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    KEY `store_activity_events_store_id_event_index` (`store_id`, `event`),
    CONSTRAINT `store_activity_events_store_id_foreign`
        FOREIGN KEY (`store_id`) REFERENCES `stores` (`user_id`) ON DELETE CASCADE,
    CONSTRAINT `store_activity_events_client_id_foreign`
        FOREIGN KEY (`client_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `store_offer_notification_recipients` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `store_offer_id` BIGINT UNSIGNED NOT NULL,
    `client_id` BIGINT UNSIGNED NOT NULL,
    `sent_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `store_offer_notification_recipients_offer_client_unique` (`store_offer_id`, `client_id`),
    CONSTRAINT `store_offer_notification_recipients_store_offer_id_foreign`
        FOREIGN KEY (`store_offer_id`) REFERENCES `store_offers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `store_offer_notification_recipients_client_id_foreign`
        FOREIGN KEY (`client_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Record the equivalent Laravel migrations so `php artisan migrate` won't run them twice.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT pending.`migration`, pending.`batch`
FROM (
    SELECT '2026_11_09_000001_add_read_at_to_notifications_table' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`
    UNION ALL
    SELECT '2026_11_09_000002_add_store_details_and_branches', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`
    UNION ALL
    SELECT '2026_11_09_000003_create_store_engagement_tables', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`
    UNION ALL
    SELECT '2026_11_09_000004_localize_store_branch_names', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`
    UNION ALL
    SELECT '2026_11_09_000005_localize_store_content', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`
) AS pending
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations` existing WHERE existing.`migration` = pending.`migration`
);
