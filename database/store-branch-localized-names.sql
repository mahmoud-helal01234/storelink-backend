-- MySQL one-time upgrade for existing installations with store_branches.name.
-- Preserves the existing branch name in both languages, then allows Arabic and English names to differ.

ALTER TABLE `store_branches`
    CHANGE COLUMN `name` `name_en` VARCHAR(100) NOT NULL,
    ADD COLUMN `name_ar` VARCHAR(100) NULL AFTER `name_en`;

UPDATE `store_branches`
SET `name_ar` = `name_en`
WHERE `name_ar` IS NULL;

ALTER TABLE `store_branches`
    MODIFY COLUMN `name_ar` VARCHAR(100) NOT NULL;

-- Mark the upgrade as applied so Laravel does not try to apply it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_09_000004_localize_store_branch_names', COALESCE(MAX(`batch`), 0) + 1
FROM `migrations`
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations`
    WHERE `migration` = '2026_11_09_000004_localize_store_branch_names'
);
