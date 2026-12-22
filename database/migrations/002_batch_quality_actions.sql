-- Mở rộng quản lý chất lượng theo lô và kế hoạch xử lý.
USE `surface_defect_db`;

CREATE TABLE IF NOT EXISTS `batch_action_plans` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `batch_no` VARCHAR(64) NOT NULL,
    `recommended_action` ENUM('PASS', 'REWORK', 'SCRAP', 'HOLD', 'REINSPECT') NOT NULL DEFAULT 'REINSPECT',
    `reason` TEXT NOT NULL,
    `owner_id` INT DEFAULT NULL,
    `due_date` DATE DEFAULT NULL,
    `status` ENUM('OPEN', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED') NOT NULL DEFAULT 'OPEN',
    `created_by` INT DEFAULT NULL,
    `completed_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_batch_action_plans_batch` (`batch_no`),
    INDEX `idx_batch_action_plans_status` (`status`),
    CONSTRAINT `fk_batch_action_plan_batch` FOREIGN KEY (`batch_no`) REFERENCES `production_batches` (`batch_no`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_batch_action_plan_owner` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_batch_action_plan_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;