-- ============================================================================
-- 004_qms_phase1_foundation.sql
-- Giai đoạn 1 (Nền tảng & Pilot QMS/QC tích hợp AI):
--   1. Mở rộng vai trò phê duyệt 3 cấp (qc_operator -> qc_lead -> qa_manager / admin)
--   2. Bảo vệ bằng chứng ảnh (raw_image_sha256, tách Raw/Annotated, Business Verdict, Rework Loop)
--   3. Vòng đời Lô sản xuất, Metadata kiểm soát, Phả hệ tách/gộp lô (batch_lineages) & Audit bất biến (batch_audit_logs)
--   4. Quy tắc Tiêu chuẩn kiểm tra chi tiết (inspection_standard_rules) & Visual Limit Guide
--   5. Mở rộng NCR/MRB/Rework & Chữ ký điện tử chuỗi băm bất biến (qms_approvals)
-- ============================================================================

USE `surface_defect_db`;

CREATE TABLE IF NOT EXISTS `schema_migrations` (
    `version` VARCHAR(120) PRIMARY KEY,
    `applied_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 1. Mở rộng vai trò 3 cấp phê duyệt (thêm qa_manager)
ALTER TABLE `users`
    MODIFY COLUMN `role` ENUM('qc_operator', 'qc_lead', 'qa_manager', 'admin') NOT NULL DEFAULT 'qc_operator';

-- 2. Mở rộng vòng đời trạng thái Lô sản xuất (tương thích ngược IN_PROGRESS / COMPLETED)
ALTER TABLE `production_batches`
    MODIFY COLUMN `status` ENUM(
        'DRAFT',
        'IN_PROGRESS',
        'IN_INSPECTION',
        'HOLD',
        'PARTIAL_RELEASE',
        'RELEASED',
        'COMPLETED',
        'CLOSED',
        'ARCHIVED'
    ) NOT NULL DEFAULT 'IN_INSPECTION';

-- Helper procedure để thêm cột idempotent trên MySQL 8.0
DROP PROCEDURE IF EXISTS `_qms_add_col_if_missing`;
DELIMITER $$
CREATE PROCEDURE `_qms_add_col_if_missing`(
    IN p_table VARCHAR(64),
    IN p_col VARCHAR(64),
    IN p_ddl TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = p_table
          AND COLUMN_NAME = p_col
    ) THEN
        SET @sql_stmt = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_col, '` ', p_ddl);
        PREPARE stmt FROM @sql_stmt;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$
DELIMITER ;

-- 2A. Các cột kiểm soát Lô sản xuất & Chi phí chất lượng (COQ)
CALL `_qms_add_col_if_missing`('production_batches', 'batch_name', 'VARCHAR(160) DEFAULT NULL AFTER `batch_no`');
CALL `_qms_add_col_if_missing`('production_batches', 'po_number', 'VARCHAR(64) DEFAULT NULL AFTER `material_type`');
CALL `_qms_add_col_if_missing`('production_batches', 'material_lot', 'VARCHAR(64) DEFAULT NULL AFTER `po_number`');
CALL `_qms_add_col_if_missing`('production_batches', 'supplier_name', 'VARCHAR(120) DEFAULT NULL AFTER `material_lot`');
CALL `_qms_add_col_if_missing`('production_batches', 'standard_id', 'INT DEFAULT NULL AFTER `inspector_lead_id`');
CALL `_qms_add_col_if_missing`('production_batches', 'unit_cost_vnd', 'DECIMAL(12,2) NOT NULL DEFAULT 150000.00');
CALL `_qms_add_col_if_missing`('production_batches', 'rework_unit_cost_vnd', 'DECIMAL(12,2) NOT NULL DEFAULT 35000.00');
CALL `_qms_add_col_if_missing`('production_batches', 'notes', 'TEXT DEFAULT NULL');
CALL `_qms_add_col_if_missing`('production_batches', 'coa_issued_at', 'DATETIME DEFAULT NULL');
CALL `_qms_add_col_if_missing`('production_batches', 'closed_reason', 'TEXT DEFAULT NULL');
CALL `_qms_add_col_if_missing`('production_batches', 'reopen_reason', 'TEXT DEFAULT NULL');

-- 2B. Bảng phả hệ Tách / Gộp Lô (Split & Merge Lineage)
CREATE TABLE IF NOT EXISTS `batch_lineages` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `parent_batch_no` VARCHAR(64) NOT NULL,
    `child_batch_no` VARCHAR(64) NOT NULL,
    `relation_type` ENUM('SPLIT_REWORK', 'SPLIT_HOLD', 'MERGE') NOT NULL DEFAULT 'SPLIT_REWORK',
    `moved_quantity` INT NOT NULL DEFAULT 0,
    `reason` TEXT NOT NULL,
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_lineage_parent` (`parent_batch_no`),
    INDEX `idx_lineage_child` (`child_batch_no`),
    CONSTRAINT `fk_lineage_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2C. Nhật ký kiểm toán Lô bất biến có chuỗi băm (Immutable Hash-Chained Batch Audit Feed)
CREATE TABLE IF NOT EXISTS `batch_audit_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `batch_no` VARCHAR(64) NOT NULL,
    `action` VARCHAR(64) NOT NULL,
    `old_value_json` JSON DEFAULT NULL,
    `new_value_json` JSON DEFAULT NULL,
    `reason` TEXT DEFAULT NULL,
    `actor_id` INT DEFAULT NULL,
    `ip_address` VARCHAR(64) DEFAULT NULL,
    `prev_hash` CHAR(64) DEFAULT NULL,
    `record_hash` CHAR(64) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_batch_audit_no` (`batch_no`, `created_at`),
    CONSTRAINT `fk_batch_audit_actor` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Bảo vệ bằng chứng ảnh, Business Rules Verdict & Rework Loop trên inspections
CALL `_qms_add_col_if_missing`('inspections', 'raw_image_sha256', 'CHAR(64) DEFAULT NULL AFTER `original_image`');
CALL `_qms_add_col_if_missing`('inspections', 'business_verdict', "ENUM('AUTO_PASS', 'REVIEW_REQUIRED', 'UNCERTAIN', 'FAIL_RULE', 'PASS_AFTER_REWORK', 'MANUAL_OVERRIDE') DEFAULT NULL AFTER `final_status`");
CALL `_qms_add_col_if_missing`('inspections', 'applied_standard_id', 'INT DEFAULT NULL AFTER `business_verdict`');
CALL `_qms_add_col_if_missing`('inspections', 'rule_violation_summary', 'VARCHAR(500) DEFAULT NULL AFTER `applied_standard_id`');
CALL `_qms_add_col_if_missing`('inspections', 'rework_of_inspection_id', 'INT DEFAULT NULL AFTER `rule_violation_summary`');
CALL `_qms_add_col_if_missing`('inspections', 'ncr_id', 'INT DEFAULT NULL AFTER `rework_of_inspection_id`');
CALL `_qms_add_col_if_missing`('inspections', 'ai_bypassed', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `enhance_contrast`');

-- 4. Mở rộng Tiêu chuẩn kiểm tra (Inspection Standards & Per-Defect Business Rules)
CALL `_qms_add_col_if_missing`('inspection_standards', 'title', 'VARCHAR(160) DEFAULT NULL AFTER `standard_code`');
CALL `_qms_add_col_if_missing`('inspection_standards', 'sampling_mode', "ENUM('INLINE_100', 'AQL_LOT', 'TIGHTENED_100') NOT NULL DEFAULT 'INLINE_100' AFTER `status`");
CALL `_qms_add_col_if_missing`('inspection_standards', 'auto_pass_confidence', 'DECIMAL(4,3) NOT NULL DEFAULT 0.850 AFTER `min_review_confidence`');
CALL `_qms_add_col_if_missing`('inspection_standards', 'hold_defect_rate_pct', 'DECIMAL(5,2) NOT NULL DEFAULT 10.00 AFTER `auto_pass_confidence`');
CALL `_qms_add_col_if_missing`('inspection_standards', 'visual_guide_notes', 'TEXT DEFAULT NULL');

CREATE TABLE IF NOT EXISTS `inspection_standard_rules` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `standard_id` INT NOT NULL,
    `defect_code` VARCHAR(64) NOT NULL DEFAULT '*',
    `severity` ENUM('LOW', 'MEDIUM', 'HIGH', 'CRITICAL') NOT NULL DEFAULT 'HIGH',
    `max_allowed_count` INT NOT NULL DEFAULT 0,
    `max_single_area_pct` DECIMAL(6,3) NOT NULL DEFAULT 3.000,
    `forbidden_zone` ENUM('NONE', 'BORDER', 'CENTER', 'LEFT', 'RIGHT', 'ANY') NOT NULL DEFAULT 'NONE',
    `min_confidence` DECIMAL(4,3) NOT NULL DEFAULT 0.450,
    `violation_action` ENUM('QC_REVIEW', 'HOLD_BATCH', 'OPEN_NCR', 'SCRAP') NOT NULL DEFAULT 'QC_REVIEW',
    `visual_limit_note` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_std_rules_std` (`standard_id`, `defect_code`),
    CONSTRAINT `fk_std_rule_standard` FOREIGN KEY (`standard_id`) REFERENCES `inspection_standards` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Mở rộng NCR / MRB / Rework & Chữ ký điện tử chuỗi băm bất biến (qms_approvals)
ALTER TABLE `nonconformances`
    MODIFY COLUMN `disposition` ENUM(
        'PENDING',
        'QUARANTINE',
        'REWORK',
        'SCRAP',
        'USE_AS_IS',
        'RETURN_TO_VENDOR',
        'REINSPECT'
    ) NOT NULL DEFAULT 'PENDING';

CALL `_qms_add_col_if_missing`('nonconformances', 'production_line', 'VARCHAR(64) DEFAULT NULL AFTER `product_code`');
CALL `_qms_add_col_if_missing`('nonconformances', 'process_stage', "VARCHAR(64) NOT NULL DEFAULT 'FINAL_QC' AFTER `production_line`");
CALL `_qms_add_col_if_missing`('nonconformances', 'violated_standard_code', 'VARCHAR(64) DEFAULT NULL AFTER `defect_code`');
CALL `_qms_add_col_if_missing`('nonconformances', 'preliminary_cause', 'TEXT DEFAULT NULL AFTER `containment_action`');
CALL `_qms_add_col_if_missing`('nonconformances', 'quarantine_location', 'VARCHAR(120) DEFAULT NULL AFTER `disposition`');
CALL `_qms_add_col_if_missing`('nonconformances', 'rework_inspection_id', 'INT DEFAULT NULL AFTER `quarantine_location`');
CALL `_qms_add_col_if_missing`('nonconformances', 'mrb_decided_by', 'INT DEFAULT NULL');
CALL `_qms_add_col_if_missing`('nonconformances', 'mrb_decided_at', 'DATETIME DEFAULT NULL');

CALL `_qms_add_col_if_missing`('qms_approvals', 'approval_level', "ENUM('QC_OPERATOR', 'QC_LEAD', 'QA_MANAGER', 'ADMIN') NOT NULL DEFAULT 'QC_LEAD' AFTER `approval_type`");
CALL `_qms_add_col_if_missing`('qms_approvals', 'ip_address', 'VARCHAR(64) DEFAULT NULL');
CALL `_qms_add_col_if_missing`('qms_approvals', 'prev_hash', 'CHAR(64) DEFAULT NULL');
CALL `_qms_add_col_if_missing`('qms_approvals', 'signature_hash', 'CHAR(64) DEFAULT NULL');

DROP PROCEDURE IF EXISTS `_qms_add_col_if_missing`;

-- 6. Seed tài khoản QA Manager & Tiêu chuẩn kiểm tra Pilot mặc định (idempotent)
INSERT INTO `users` (`username`, `password_hash`, `full_name`, `role`, `is_active`)
VALUES ('qa_manager', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Pham Minh D (QA Manager)', 'qa_manager', 1)
ON DUPLICATE KEY UPDATE
    `full_name` = VALUES(`full_name`),
    `role` = 'qa_manager';

INSERT INTO `inspection_standards`
(`standard_code`, `title`, `product_pattern`, `version`, `status`, `sampling_mode`, `max_defect_count`, `max_defect_area_pct`, `min_review_confidence`, `auto_pass_confidence`, `hold_defect_rate_pct`, `visual_guide_notes`)
VALUES
('STD-STEEL-PILOT-V1', 'Tiêu chuẩn Bề mặt Thép cán nguội Pilot QMS', '*', '1.0', 'ACTIVE', 'INLINE_100', 0, 2.500, 0.500, 0.850, 10.00,
 'OK: Bề mặt đồng nhất, không có nứt rạn/lỗ thủng. Limit Sample: Vết ố nhẹ < 0.5% diện tích ngoài vùng tâm. NG: Bất kỳ vết nứt crazing, lỗ đột sai hoặc vết xước > 2.5% diện tích.')
ON DUPLICATE KEY UPDATE
    `title` = VALUES(`title`),
    `visual_guide_notes` = VALUES(`visual_guide_notes`);

INSERT INTO `inspection_standard_rules`
(`standard_id`, `defect_code`, `severity`, `max_allowed_count`, `max_single_area_pct`, `forbidden_zone`, `min_confidence`, `violation_action`, `visual_limit_note`)
SELECT s.`id`, r.`defect_code`, r.`severity`, r.`max_cnt`, r.`max_area`, r.`zone`, r.`min_conf`, r.`act`, r.`note`
FROM `inspection_standards` s
JOIN (
    SELECT 'crazing' AS `defect_code`, 'CRITICAL' AS `severity`, 0 AS `max_cnt`, 0.500 AS `max_area`, 'ANY' AS `zone`, 0.450 AS `min_conf`, 'OPEN_NCR' AS `act`, 'Không cho phép vết nứt chân chim ở bất kỳ vị trí nào.' AS `note`
    UNION ALL
    SELECT 'punching_hole', 'CRITICAL', 0, 0.500, 'ANY', 0.450, 'HOLD_BATCH', 'Lỗi thủng/đột sai bắt buộc tạm giữ lô (HOLD).'
    UNION ALL
    SELECT 'scratches', 'HIGH', 0, 2.000, 'CENTER', 0.500, 'QC_REVIEW', 'Vết xước vùng tâm hoặc > 2.0% diện tích phải tách Rework.'
    UNION ALL
    SELECT 'pitted_surface', 'HIGH', 0, 1.500, 'ANY', 0.500, 'OPEN_NCR', 'Rỗ bề mặt vượt ngưỡng phải mở NCR truy vết phôi.'
    UNION ALL
    SELECT 'patches', 'LOW', 1, 1.000, 'CENTER', 0.550, 'QC_REVIEW', 'Limit Sample: cho phép tối đa 1 vết ố mờ < 1.0% ở rìa.'
) r
WHERE s.`standard_code` = 'STD-STEEL-PILOT-V1'
  AND NOT EXISTS (
      SELECT 1 FROM `inspection_standard_rules` existing
      WHERE existing.`standard_id` = s.`id` AND existing.`defect_code` = r.`defect_code`
  );
