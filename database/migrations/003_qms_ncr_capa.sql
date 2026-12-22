-- QMS vertical slice: inspection standards, non-conformance and CAPA.
USE `surface_defect_db`;

CREATE TABLE IF NOT EXISTS `inspection_standards` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `standard_code` VARCHAR(64) NOT NULL UNIQUE,
    `product_pattern` VARCHAR(120) NOT NULL,
    `version` VARCHAR(32) NOT NULL,
    `status` ENUM('DRAFT', 'ACTIVE', 'RETIRED') NOT NULL DEFAULT 'DRAFT',
    `max_defect_count` INT NOT NULL DEFAULT 0,
    `max_defect_area_pct` DECIMAL(6,3) NOT NULL DEFAULT 0,
    `min_review_confidence` DECIMAL(4,3) NOT NULL DEFAULT 0.500,
    `effective_from` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `effective_to` DATETIME DEFAULT NULL,
    `created_by` INT DEFAULT NULL,
    `approved_by` INT DEFAULT NULL,
    `approved_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_inspection_standards_product` (`product_pattern`, `status`),
    CONSTRAINT `fk_standard_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_standard_approved_by` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `nonconformances` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `ncr_no` VARCHAR(40) NOT NULL UNIQUE,
    `inspection_id` INT DEFAULT NULL,
    `batch_no` VARCHAR(64) DEFAULT NULL,
    `product_code` VARCHAR(64) DEFAULT NULL,
    `title` VARCHAR(255) NOT NULL,
    `defect_code` VARCHAR(64) DEFAULT NULL,
    `severity` ENUM('LOW', 'MEDIUM', 'HIGH', 'CRITICAL') NOT NULL DEFAULT 'MEDIUM',
    `status` ENUM('OPEN', 'UNDER_REVIEW', 'CONTAINED', 'ROOT_CAUSE_ANALYSIS', 'CORRECTIVE_ACTION', 'VERIFICATION', 'CLOSED') NOT NULL DEFAULT 'OPEN',
    `description` TEXT NOT NULL,
    `containment_action` TEXT DEFAULT NULL,
    `root_cause` TEXT DEFAULT NULL,
    `disposition` ENUM('REWORK', 'SCRAP', 'USE_AS_IS', 'RETURN_TO_VENDOR', 'REINSPECT', 'PENDING') NOT NULL DEFAULT 'PENDING',
    `reported_by` INT DEFAULT NULL,
    `owner_id` INT DEFAULT NULL,
    `closed_by` INT DEFAULT NULL,
    `due_date` DATE DEFAULT NULL,
    `closed_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_ncr_batch_status` (`batch_no`, `status`),
    INDEX `idx_ncr_status_due` (`status`, `due_date`),
    CONSTRAINT `fk_ncr_inspection` FOREIGN KEY (`inspection_id`) REFERENCES `inspections` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_ncr_reporter` FOREIGN KEY (`reported_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_ncr_owner` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_ncr_closer` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ncr_history` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `ncr_id` INT NOT NULL,
    `action` VARCHAR(64) NOT NULL,
    `previous_status` VARCHAR(40) DEFAULT NULL,
    `new_status` VARCHAR(40) DEFAULT NULL,
    `changed_by` INT DEFAULT NULL,
    `reason` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ncr_history_ncr` (`ncr_id`, `created_at`),
    CONSTRAINT `fk_ncr_history_ncr` FOREIGN KEY (`ncr_id`) REFERENCES `nonconformances` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ncr_history_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ncr_actions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `ncr_id` INT NOT NULL,
    `action_type` ENUM('CONTAINMENT', 'CORRECTIVE', 'PREVENTIVE', 'VERIFICATION') NOT NULL DEFAULT 'CORRECTIVE',
    `description` TEXT NOT NULL,
    `owner_id` INT DEFAULT NULL,
    `status` ENUM('OPEN', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED') NOT NULL DEFAULT 'OPEN',
    `due_date` DATE DEFAULT NULL,
    `completed_at` DATETIME DEFAULT NULL,
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_ncr_actions_ncr` (`ncr_id`, `status`),
    CONSTRAINT `fk_ncr_action_ncr` FOREIGN KEY (`ncr_id`) REFERENCES `nonconformances` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ncr_action_owner` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_ncr_action_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `qms_approvals` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `entity_type` VARCHAR(40) NOT NULL,
    `entity_id` INT NOT NULL,
    `approval_type` VARCHAR(40) NOT NULL,
    `decision` ENUM('APPROVED', 'REJECTED') NOT NULL,
    `meaning_of_signature` VARCHAR(255) NOT NULL,
    `comment` TEXT DEFAULT NULL,
    `approved_by` INT NOT NULL,
    `approved_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_qms_approval_entity` (`entity_type`, `entity_id`),
    CONSTRAINT `fk_qms_approval_user` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;