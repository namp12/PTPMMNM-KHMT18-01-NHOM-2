-- ============================================================================
-- 005_qms_phase2_enterprise.sql
-- Giai đoạn 2 (Vận hành Hệ thống Doanh nghiệp QMS / MES / B2B):
--   1. Quản lý Ca sản xuất, Golden Sample đầu ca, Khóa sổ ca (Shift Lock) & Phiếu điều chỉnh (shift_sessions, shift_amendments)
--   2. Cảnh báo Dừng chuyền Andon / OCAP & Chống gian lận Anti-Bypass (ocap_alerts)
--   3. Nhà cung cấp & Đánh giá IQC Supplier Scorecard (suppliers)
--   4. Hàng đợi Tích hợp Doanh nghiệp ERP / WMS / MES Outbox (integration_outbox)
-- ============================================================================

USE `surface_defect_db`;

-- 1. Phiên Ca sản xuất, Golden Sample Check & Khóa sổ ca (Shift Lock)
CREATE TABLE IF NOT EXISTS `shift_sessions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `shift_date` DATE NOT NULL,
    `shift_code` ENUM('CA-SANG', 'CA-CHIEU', 'CA-DEM') NOT NULL DEFAULT 'CA-SANG',
    `production_line` VARCHAR(64) NOT NULL DEFAULT 'LINE-STEEL-01',
    `golden_ok_passed` TINYINT(1) NOT NULL DEFAULT 0,
    `golden_ng_passed` TINYINT(1) NOT NULL DEFAULT 0,
    `golden_checked_at` DATETIME DEFAULT NULL,
    `golden_checked_by` INT DEFAULT NULL,
    `station_status` ENUM('PENDING_GOLDEN', 'STATION_READY', 'LOCKED') NOT NULL DEFAULT 'PENDING_GOLDEN',
    `handover_notes` TEXT DEFAULT NULL,
    `summary_json` JSON DEFAULT NULL,
    `locked_by` INT DEFAULT NULL,
    `locked_at` DATETIME DEFAULT NULL,
    `lock_signature_hash` CHAR(64) DEFAULT NULL,
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_shift_line_date` (`shift_date`, `shift_code`, `production_line`),
    CONSTRAINT `fk_shift_golden_user` FOREIGN KEY (`golden_checked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_shift_lock_user` FOREIGN KEY (`locked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Phiếu yêu cầu điều chỉnh dữ liệu sau khi Ca đã Khóa sổ (Amendment Request)
CREATE TABLE IF NOT EXISTS `shift_amendments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `shift_session_id` INT NOT NULL,
    `inspection_id` INT NOT NULL,
    `proposed_status` ENUM('OK', 'DEFECT') NOT NULL,
    `reason` TEXT NOT NULL,
    `requested_by` INT NOT NULL,
    `status` ENUM('PENDING', 'APPROVED', 'REJECTED') NOT NULL DEFAULT 'PENDING',
    `decided_by` INT DEFAULT NULL,
    `decision_comment` TEXT DEFAULT NULL,
    `decided_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_amend_shift_status` (`shift_session_id`, `status`),
    CONSTRAINT `fk_amend_shift` FOREIGN KEY (`shift_session_id`) REFERENCES `shift_sessions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_amend_inspection` FOREIGN KEY (`inspection_id`) REFERENCES `inspections` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_amend_requester` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_amend_decider` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Luật cảnh báo dừng chuyền OCAP / Andon & Chống gian lận Anti-Bypass
CREATE TABLE IF NOT EXISTS `ocap_alerts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `alert_code` VARCHAR(48) NOT NULL UNIQUE,
    `rule_type` ENUM('CONSECUTIVE_DEFECTS', 'SPATIAL_REPEAT_DEFECT', 'DUPLICATE_SHA256_SPOOF', 'RUBBER_STAMP_OVERRIDE') NOT NULL,
    `severity` ENUM('WARNING', 'ANDON_STOP') NOT NULL DEFAULT 'WARNING',
    `production_line` VARCHAR(64) DEFAULT NULL,
    `batch_no` VARCHAR(64) DEFAULT NULL,
    `inspection_id` INT DEFAULT NULL,
    `details` TEXT NOT NULL,
    `status` ENUM('ACTIVE', 'ACKNOWLEDGED', 'RESOLVED') NOT NULL DEFAULT 'ACTIVE',
    `resolution_note` TEXT DEFAULT NULL,
    `resolved_by` INT DEFAULT NULL,
    `resolved_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ocap_status_sev` (`status`, `severity`),
    CONSTRAINT `fk_ocap_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Danh mục Nhà cung cấp & Phôi đầu vào (Supplier IQC Scorecard)
CREATE TABLE IF NOT EXISTS `suppliers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `supplier_code` VARCHAR(32) NOT NULL UNIQUE,
    `supplier_name` VARCHAR(120) NOT NULL,
    `material_category` VARCHAR(120) NOT NULL DEFAULT 'Thép cuộn / Phôi kim loại',
    `contact_email` VARCHAR(120) DEFAULT NULL,
    `lead_time_days` INT NOT NULL DEFAULT 7,
    `manual_status` ENUM('APPROVED', 'PROBATION', 'BLACKLIST') NOT NULL DEFAULT 'APPROVED',
    `notes` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Hàng đợi Tích hợp Doanh nghiệp ERP / Kho WMS / MES (Transactional Outbox Queue)
CREATE TABLE IF NOT EXISTS `integration_outbox` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `idempotency_key` VARCHAR(80) NOT NULL UNIQUE,
    `target_system` ENUM('WMS_WAREHOUSE', 'SAP_ERP', 'MES_PLC') NOT NULL,
    `event_type` VARCHAR(64) NOT NULL,
    `entity_ref` VARCHAR(64) NOT NULL,
    `payload_json` JSON NOT NULL,
    `hmac_signature` CHAR(64) NOT NULL,
    `delivery_status` ENUM('PENDING', 'DELIVERED', 'FAILED_RETRY', 'DEAD_LETTER') NOT NULL DEFAULT 'PENDING',
    `attempt_count` INT NOT NULL DEFAULT 0,
    `last_response` VARCHAR(255) DEFAULT NULL,
    `delivered_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_outbox_status_target` (`delivery_status`, `target_system`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Seed Nhà cung cấp công nghiệp mẫu & Gắn kết với các Lô hiện hữu
INSERT INTO `suppliers` (`supplier_code`, `supplier_name`, `material_category`, `contact_email`, `lead_time_days`, `manual_status`, `notes`) VALUES
('SUP-FORMOSA', 'Formosa Ha Tinh Steel', 'Thép cuộn cán nóng/nguội SS400', 'iqc-support@fhs.com.vn', 5, 'APPROVED', 'Nhà cung cấp phôi thép chủ lực tuyến LINE-STEEL-01'),
('SUP-HOAPHAT', 'Thép Hòa Phát Dung Quất', 'Phôi thép tấm & cuộn HRC', 'quality@hoaphat.com.vn', 4, 'APPROVED', 'Cung cấp phôi thép tấm LINE-STEEL-02'),
('SUP-ALCOA',   'Alcoa Aluminum Industrial', 'Nhôm tấm hợp kim 6061-T6', 'qa@alcoa-partner.example', 10, 'APPROVED', 'Cung cấp nhôm tấm chính xác cao LINE-ALU-02')
ON DUPLICATE KEY UPDATE
    `material_category` = VALUES(`material_category`);

UPDATE `production_batches` SET `supplier_name` = 'Formosa Ha Tinh Steel', `material_lot` = COALESCE(`material_lot`, 'FHS-COIL-2026-01') WHERE `batch_no` = 'BATCH-2026-A1' AND (`supplier_name` IS NULL OR `supplier_name` = '');
UPDATE `production_batches` SET `supplier_name` = 'Alcoa Aluminum Industrial', `material_lot` = COALESCE(`material_lot`, 'ALC-6061-88') WHERE `batch_no` = 'BATCH-2026-B2' AND (`supplier_name` IS NULL OR `supplier_name` = '');
UPDATE `production_batches` SET `supplier_name` = 'Thép Hòa Phát Dung Quất', `material_lot` = COALESCE(`material_lot`, 'HPDQ-RAW-19') WHERE `batch_no` IN ('BATCH-2026-C3', 'BATCH-2026-D4') AND (`supplier_name` IS NULL OR `supplier_name` = '');
