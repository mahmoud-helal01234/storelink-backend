-- MySQL one-time migration for an existing StoreLink database created from the previous schema scripts.
-- It keeps existing text by copying it to both language columns, then removes the single-language columns.

ALTER TABLE `stores`
    ADD COLUMN `address_ar` VARCHAR(255) NULL,
    ADD COLUMN `address_en` VARCHAR(255) NULL,
    ADD COLUMN `description_ar` TEXT NULL,
    ADD COLUMN `description_en` TEXT NULL;

UPDATE `stores`
SET `address_ar` = `address`,
    `address_en` = `address`,
    `description_ar` = `description`,
    `description_en` = `description`;

ALTER TABLE `stores`
    MODIFY COLUMN `address_ar` VARCHAR(255) NOT NULL,
    MODIFY COLUMN `address_en` VARCHAR(255) NOT NULL,
    DROP COLUMN `address`,
    DROP COLUMN `description`;

ALTER TABLE `store_branches`
    ADD COLUMN `address_ar` VARCHAR(255) NULL,
    ADD COLUMN `address_en` VARCHAR(255) NULL;

UPDATE `store_branches`
SET `address_ar` = `address`,
    `address_en` = `address`;

ALTER TABLE `store_branches`
    MODIFY COLUMN `address_ar` VARCHAR(255) NOT NULL,
    MODIFY COLUMN `address_en` VARCHAR(255) NOT NULL,
    DROP COLUMN `address`;

ALTER TABLE `store_offers`
    ADD COLUMN `name_ar` VARCHAR(150) NULL,
    ADD COLUMN `name_en` VARCHAR(150) NULL,
    ADD COLUMN `details_ar` TEXT NULL,
    ADD COLUMN `details_en` TEXT NULL;

UPDATE `store_offers`
SET `name_ar` = `name`,
    `name_en` = `name`,
    `details_ar` = `details`,
    `details_en` = `details`;

ALTER TABLE `store_offers`
    MODIFY COLUMN `name_ar` VARCHAR(150) NOT NULL,
    MODIFY COLUMN `name_en` VARCHAR(150) NOT NULL,
    MODIFY COLUMN `details_ar` TEXT NOT NULL,
    MODIFY COLUMN `details_en` TEXT NOT NULL,
    DROP COLUMN `name`,
    DROP COLUMN `details`;

-- Mark the migration as applied so Laravel does not rerun it after this SQL patch.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_09_000005_localize_store_content', COALESCE(MAX(`batch`), 0) + 1
FROM `migrations`
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations`
    WHERE `migration` = '2026_11_09_000005_localize_store_content'
);
