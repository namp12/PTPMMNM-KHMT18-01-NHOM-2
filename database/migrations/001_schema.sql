-- ============================================================================
-- 001_schema.sql
-- Cơ sở dữ liệu hoàn chỉnh: Hệ thống Phát hiện Lỗi Bề mặt (Đề 23)
-- Tương thích: MySQL 8.0+ và MariaDB 10.4+ (XAMPP)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `surface_defect_db`
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE `surface_defect_db`;

-- ----------------------------------------------------------------------------
-- 1. Bảng tài khoản nhân viên QC & quản trị hệ thống
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(100) NOT NULL,
    `role` ENUM('qc_operator', 'qc_lead', 'admin') NOT NULL DEFAULT 'qc_operator',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Danh mục chuẩn 6 loại khuyết tật bề mặt (NEU-DET)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `defect_catalog` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(64) NOT NULL UNIQUE,
    `display_name_vi` VARCHAR(120) NOT NULL,
    `severity_level` ENUM('LOW', 'MEDIUM', 'HIGH', 'CRITICAL') NOT NULL DEFAULT 'MEDIUM',
    `description` TEXT DEFAULT NULL,
    `recommended_action` VARCHAR(255) DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Quản lý phiên bản mô hình AI & cấu hình ngưỡng tham chiếu
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `model_registry` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `model_version` VARCHAR(64) NOT NULL UNIQUE,
    `architecture` VARCHAR(64) NOT NULL,
    `dataset_name` VARCHAR(64) NOT NULL DEFAULT 'NEU-DET',
    `map50` DECIMAL(5, 4) DEFAULT NULL,
    `default_conf_threshold` DECIMAL(4, 2) NOT NULL DEFAULT 0.45,
    `weights_path` VARCHAR(255) DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `deployed_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `notes` TEXT DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Quản lý lô sản xuất, dây chuyền & ca kiểm định
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `production_batches` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `batch_no` VARCHAR(64) NOT NULL UNIQUE,
    `material_type` VARCHAR(120) NOT NULL,
    `production_line` VARCHAR(64) NOT NULL DEFAULT 'LINE-01',
    `shift_code` ENUM('CA-SANG', 'CA-CHIEU', 'CA-DEM') NOT NULL DEFAULT 'CA-SANG',
    `target_quantity` INT NOT NULL DEFAULT 100,
    `inspector_lead_id` INT DEFAULT NULL,
    `status` ENUM('IN_PROGRESS', 'COMPLETED', 'HOLD') NOT NULL DEFAULT 'IN_PROGRESS',
    `started_at` DATETIME DEFAULT NULL,
    `ended_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_batch_lead` FOREIGN KEY (`inspector_lead_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Bảng chính lưu trữ kết quả kiểm định bề mặt sản phẩm
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `inspections` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `request_id` VARCHAR(64) DEFAULT NULL UNIQUE,
    `product_code` VARCHAR(64) NOT NULL,
    `batch_no` VARCHAR(64) DEFAULT NULL,
    `original_image` VARCHAR(255) NOT NULL,
    `result_image` VARCHAR(255) DEFAULT NULL,
    `ai_status` ENUM('PENDING', 'OK', 'DEFECT', 'ERROR') NOT NULL DEFAULT 'PENDING',
    `final_status` ENUM('PENDING', 'OK', 'DEFECT') NOT NULL DEFAULT 'PENDING',
    `defect_count` INT NOT NULL DEFAULT 0,
    `confidence_score` DECIMAL(6, 4) DEFAULT NULL,
    `model_version` VARCHAR(64) DEFAULT 'yolov8n-surface-v1',
    `processing_time_ms` DECIMAL(8, 2) DEFAULT NULL,
    `enhance_contrast` TINYINT(1) NOT NULL DEFAULT 0,
    `defect_details` JSON DEFAULT NULL,
    `operator_id` INT DEFAULT NULL,
    `reviewed_by` INT DEFAULT NULL,
    `operator_note` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_inspections_product_code` (`product_code`),
    INDEX `idx_inspections_batch_no` (`batch_no`),
    INDEX `idx_inspections_final_status` (`final_status`),
    INDEX `idx_inspections_status_created` (`final_status`, `created_at`),
    CONSTRAINT `fk_inspections_operator` FOREIGN KEY (`operator_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_inspections_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Bảng chuẩn hóa chi tiết từng vùng khuyết tật (1 Inspection -> N Defects)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `inspection_defects` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `inspection_id` INT NOT NULL,
    `defect_code` VARCHAR(64) NOT NULL,
    `confidence` DECIMAL(6, 4) NOT NULL,
    `bbox_x1` INT NOT NULL,
    `bbox_y1` INT NOT NULL,
    `bbox_x2` INT NOT NULL,
    `bbox_y2` INT NOT NULL,
    `area_px` INT GENERATED ALWAYS AS (GREATEST(0, `bbox_x2` - `bbox_x1`) * GREATEST(0, `bbox_y2` - `bbox_y1`)) STORED,
    `severity` ENUM('LOW', 'MEDIUM', 'HIGH', 'CRITICAL') NOT NULL DEFAULT 'MEDIUM',
    `is_false_positive` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_defects_inspection` (`inspection_id`),
    INDEX `idx_defects_code` (`defect_code`),
    CONSTRAINT `fk_defects_inspection` FOREIGN KEY (`inspection_id`) REFERENCES `inspections` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_defects_catalog` FOREIGN KEY (`defect_code`) REFERENCES `defect_catalog` (`code`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Bảng lịch sử chấm điểm & chỉnh sửa nhãn (Audit Trail)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `inspection_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `inspection_id` INT NOT NULL,
    `action` VARCHAR(64) NOT NULL,
    `previous_status` VARCHAR(32) DEFAULT NULL,
    `new_status` VARCHAR(32) DEFAULT NULL,
    `changed_by` INT DEFAULT NULL,
    `reason` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_logs_inspection_id` (`inspection_id`),
    CONSTRAINT `fk_logs_inspection` FOREIGN KEY (`inspection_id`) REFERENCES `inspections` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_logs_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Views thống kê nhanh cho Dashboard & Báo cáo QC
-- ----------------------------------------------------------------------------
CREATE OR REPLACE VIEW `v_batch_quality_summary` AS
SELECT
    COALESCE(i.`batch_no`, 'UNASSIGNED') AS `batch_no`,
    pb.`material_type`,
    pb.`production_line`,
    pb.`status` AS `batch_status`,
    COUNT(i.`id`) AS `total_inspected`,
    SUM(CASE WHEN i.`final_status` = 'OK' THEN 1 ELSE 0 END) AS `ok_count`,
    SUM(CASE WHEN i.`final_status` = 'DEFECT' THEN 1 ELSE 0 END) AS `defect_count`,
    SUM(CASE WHEN i.`final_status` = 'PENDING' THEN 1 ELSE 0 END) AS `pending_count`,
    ROUND(100.0 * SUM(CASE WHEN i.`final_status` = 'OK' THEN 1 ELSE 0 END) / NULLIF(COUNT(i.`id`), 0), 2) AS `pass_rate_pct`,
    COALESCE(SUM(i.`defect_count`), 0) AS `total_defects`
FROM `inspections` i
LEFT JOIN `production_batches` pb ON i.`batch_no` = pb.`batch_no`
GROUP BY COALESCE(i.`batch_no`, 'UNASSIGNED'), pb.`material_type`, pb.`production_line`, pb.`status`;

CREATE OR REPLACE VIEW `v_defect_type_statistics` AS
SELECT
    dc.`code` AS `defect_code`,
    dc.`display_name_vi`,
    dc.`severity_level`,
    COUNT(d.`id`) AS `occurrence_count`,
    ROUND(AVG(d.`confidence`), 4) AS `avg_confidence`,
    ROUND(AVG(d.`area_px`), 1) AS `avg_area_px`,
    SUM(CASE WHEN d.`is_false_positive` = 1 THEN 1 ELSE 0 END) AS `false_positive_count`
FROM `defect_catalog` dc
LEFT JOIN `inspection_defects` d ON dc.`code` = d.`defect_code`
GROUP BY dc.`code`, dc.`display_name_vi`, dc.`severity_level`;

CREATE OR REPLACE VIEW `v_qc_operator_performance` AS
SELECT
    u.`id` AS `user_id`,
    u.`username`,
    u.`full_name`,
    u.`role`,
    COUNT(DISTINCT i.`id`) AS `uploaded_count`,
    COUNT(DISTINCT CASE WHEN l.`action` = 'LABEL_OVERRIDE' THEN l.`id` END) AS `override_count`
FROM `users` u
LEFT JOIN `inspections` i ON u.`id` = i.`operator_id`
LEFT JOIN `inspection_logs` l ON u.`id` = l.`changed_by`
GROUP BY u.`id`, u.`username`, u.`full_name`, u.`role`;

-- ----------------------------------------------------------------------------
-- 9. Stored Procedures hỗ trợ báo cáo & kiểm soát chất lượng lô hàng
-- ----------------------------------------------------------------------------
DROP PROCEDURE IF EXISTS `sp_get_daily_qc_report`;
DROP PROCEDURE IF EXISTS `sp_evaluate_batch_hold`;

DELIMITER $$

CREATE PROCEDURE `sp_get_daily_qc_report`(IN p_from_date DATE, IN p_to_date DATE)
BEGIN
    SELECT
        DATE(i.`created_at`) AS `inspection_date`,
        COUNT(*) AS `total_scanned`,
        SUM(CASE WHEN i.`final_status` = 'OK' THEN 1 ELSE 0 END) AS `passed_count`,
        SUM(CASE WHEN i.`final_status` = 'DEFECT' THEN 1 ELSE 0 END) AS `failed_count`,
        SUM(CASE WHEN i.`final_status` = 'PENDING' THEN 1 ELSE 0 END) AS `pending_count`,
        ROUND(AVG(i.`processing_time_ms`), 2) AS `avg_ai_latency_ms`
    FROM `inspections` i
    WHERE DATE(i.`created_at`) BETWEEN p_from_date AND p_to_date
    GROUP BY DATE(i.`created_at`)
    ORDER BY `inspection_date` DESC;
END$$

CREATE PROCEDURE `sp_evaluate_batch_hold`(IN p_batch_no VARCHAR(64), IN p_max_defect_pct DECIMAL(5,2))
BEGIN
    DECLARE v_total INT DEFAULT 0;
    DECLARE v_defects INT DEFAULT 0;
    DECLARE v_defect_pct DECIMAL(5,2) DEFAULT 0.00;

    SELECT
        COUNT(*),
        SUM(CASE WHEN `final_status` = 'DEFECT' THEN 1 ELSE 0 END)
    INTO v_total, v_defects
    FROM `inspections`
    WHERE `batch_no` = p_batch_no;

    IF v_total > 0 THEN
        SET v_defect_pct = ROUND(100.0 * v_defects / v_total, 2);
        IF v_defect_pct > p_max_defect_pct THEN
            UPDATE `production_batches` SET `status` = 'HOLD' WHERE `batch_no` = p_batch_no;
        END IF;
    END IF;

    SELECT p_batch_no AS `batch_no`, v_total AS `total_inspected`, v_defects AS `defect_count`, v_defect_pct AS `defect_rate_pct`;
END$$

DELIMITER ;

