-- ============================================================================
-- 007_director_enterprise_suite.sql
-- Bộ tính năng Giám đốc Công xưởng (7 hạng mục thực chiến):
--   1. Cài đặt Thương hiệu Công ty & Kênh cảnh báo Zalo/Telegram (company_settings)
--   2. Đơn hàng Khách hàng PO & Hạn giao (customer_orders)
--   3. Phiếu gọi Tổ Bảo trì Máy & Downtime (maintenance_tickets)
--   4. Sổ Khiếu nại Khách hàng / Đối chất xuất xưởng (customer_complaints)
--   5. Nhật ký bắn cảnh báo Zalo / Telegram / Email (alert_dispatches)
-- ============================================================================

CREATE TABLE IF NOT EXISTS `company_settings` (
    `id` INT PRIMARY KEY DEFAULT 1,
    `company_name` VARCHAR(180) NOT NULL DEFAULT 'CÔNG TY CỔ PHẦN CƠ KHÍ & THÉP VIỆT NAM',
    `plant_name` VARCHAR(180) NOT NULL DEFAULT 'Nhà máy Cán Thép Số 1 - KCN VSIP',
    `tax_code` VARCHAR(40) NOT NULL DEFAULT '0108999888',
    `address` VARCHAR(255) NOT NULL DEFAULT 'Lô CN-05, Khu Công Nghiệp VSIP, Bắc Ninh',
    `hotline` VARCHAR(40) NOT NULL DEFAULT '024-3888-9999',
    `email` VARCHAR(120) NOT NULL DEFAULT 'qa@vietsteel-factory.vn',
    `director_name` VARCHAR(120) NOT NULL DEFAULT 'Nguyễn Văn Giám Đốc',
    `logo_url` VARCHAR(255) DEFAULT NULL,
    `default_unit_price_vnd` INT NOT NULL DEFAULT 350000,
    `default_rework_cost_vnd` INT NOT NULL DEFAULT 85000,
    `telegram_bot_token` VARCHAR(255) DEFAULT NULL,
    `telegram_chat_id` VARCHAR(120) DEFAULT NULL,
    `zalo_webhook_url` VARCHAR(255) DEFAULT NULL,
    `alert_email` VARCHAR(150) DEFAULT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `company_settings` (`id`) VALUES (1);

CREATE TABLE IF NOT EXISTS `customer_orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `po_number` VARCHAR(64) NOT NULL UNIQUE,
    `customer_name` VARCHAR(150) NOT NULL,
    `product_spec` VARCHAR(180) NOT NULL DEFAULT 'Thép tấm cán nguội SS400',
    `ordered_qty` INT NOT NULL DEFAULT 100,
    `unit_price_vnd` INT NOT NULL DEFAULT 350000,
    `due_date` DATE NOT NULL,
    `priority` ENUM('NORMAL', 'HIGH', 'URGENT') NOT NULL DEFAULT 'NORMAL',
    `status` ENUM('OPEN', 'IN_PROGRESS', 'COMPLETED', 'DELAYED') NOT NULL DEFAULT 'IN_PROGRESS',
    `notes` TEXT DEFAULT NULL,
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_po_due` (`due_date`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `customer_orders` (`po_number`, `customer_name`, `product_spec`, `ordered_qty`, `unit_price_vnd`, `due_date`, `priority`, `status`, `notes`) VALUES
('PO-TOYOTA-2026-01', 'Toyota Motor Vietnam', 'Thép cuộn cán nguội SS400 (1.2mm)', 120, 420000, DATE_ADD(CURDATE(), INTERVAL 2 DAY), 'URGENT', 'IN_PROGRESS', 'Giao thẳng kho Vĩnh Phúc, yêu cầu tem QR & CoA'),
('PO-VINFAST-2026-08', 'VinFast Manufacturing', 'Nhôm tấm hợp kim 6061-T6', 80, 580000, DATE_ADD(CURDATE(), INTERVAL 5 DAY), 'HIGH', 'IN_PROGRESS', 'Kiểm tra 100% bề mặt không vết xước'),
('PO-HOA-PHAT-2026-12', 'Hòa Phát Industrial', 'Phôi thép tấm tiêu chuẩn', 150, 310000, DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'URGENT', 'IN_PROGRESS', 'Đơn gấp bổ sung cuối tuần');

UPDATE `production_batches` SET `po_number` = 'PO-TOYOTA-2026-01' WHERE `batch_no` = 'BATCH-2026-A1' AND (`po_number` IS NULL OR `po_number` = '');
UPDATE `production_batches` SET `po_number` = 'PO-VINFAST-2026-08' WHERE `batch_no` = 'BATCH-2026-B2' AND (`po_number` IS NULL OR `po_number` = '');
UPDATE `production_batches` SET `po_number` = 'PO-HOA-PHAT-2026-12' WHERE `batch_no` = 'BATCH-2026-D4' AND (`po_number` IS NULL OR `po_number` = '');

CREATE TABLE IF NOT EXISTS `maintenance_tickets` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `ticket_code` VARCHAR(40) NOT NULL UNIQUE,
    `production_line` VARCHAR(64) NOT NULL,
    `equipment_name` VARCHAR(120) NOT NULL DEFAULT 'Trục cán / Con lăn chính',
    `batch_no` VARCHAR(64) DEFAULT NULL,
    `issue_summary` VARCHAR(255) NOT NULL,
    `severity` ENUM('MEDIUM', 'HIGH', 'CRITICAL') NOT NULL DEFAULT 'HIGH',
    `status` ENUM('OPEN', 'IN_REPAIR', 'RESOLVED') NOT NULL DEFAULT 'OPEN',
    `reported_by` INT DEFAULT NULL,
    `assigned_team` VARCHAR(100) NOT NULL DEFAULT 'Tổ Bảo trì Cơ điện',
    `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `resolved_at` DATETIME DEFAULT NULL,
    `downtime_minutes` INT NOT NULL DEFAULT 0,
    `resolution_note` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_maint_status` (`status`, `production_line`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `customer_complaints` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `complaint_code` VARCHAR(40) NOT NULL UNIQUE,
    `customer_name` VARCHAR(150) NOT NULL,
    `po_number` VARCHAR(64) DEFAULT NULL,
    `batch_no` VARCHAR(64) NOT NULL,
    `product_code` VARCHAR(64) DEFAULT NULL,
    `claimed_qty` INT NOT NULL DEFAULT 1,
    `claim_amount_vnd` INT NOT NULL DEFAULT 0,
    `complaint_desc` TEXT NOT NULL,
    `fault_attribution` ENUM('UNDER_INVESTIGATION', 'FACTORY_FAULT', 'SHIPPING_FAULT', 'CUSTOMER_MISUSE', 'REJECTED') NOT NULL DEFAULT 'UNDER_INVESTIGATION',
    `status` ENUM('OPEN', 'INVESTIGATING', 'RESOLVED', 'CLOSED') NOT NULL DEFAULT 'OPEN',
    `evidence_summary` TEXT DEFAULT NULL,
    `resolution_note` TEXT DEFAULT NULL,
    `handled_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_complaint_batch` (`batch_no`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `alert_dispatches` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `channel` ENUM('TELEGRAM', 'ZALO', 'EMAIL', 'SYSTEM') NOT NULL DEFAULT 'TELEGRAM',
    `event_type` VARCHAR(64) NOT NULL,
    `severity` ENUM('INFO', 'WARNING', 'CRITICAL') NOT NULL DEFAULT 'WARNING',
    `title` VARCHAR(180) NOT NULL,
    `message_body` TEXT NOT NULL,
    `delivery_status` ENUM('SENT', 'SIMULATED', 'FAILED') NOT NULL DEFAULT 'SIMULATED',
    `response_note` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_alert_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
