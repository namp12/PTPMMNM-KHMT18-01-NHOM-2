-- ============================================================================
-- 006_qms_phase2_complete.sql
-- Hoàn thiện kết nối khóa ngoại & truy xuất Doanh nghiệp Giai đoạn 2:
--   1. Liên kết trực tiếp production_batches.supplier_id -> suppliers.id + coa_signature_hash
--   2. Liên kết trực tiếp inspections.shift_session_id -> shift_sessions.id
--   3. Đồng bộ dữ liệu nhà cung cấp mẫu cho các lô hiện có
-- ============================================================================

USE `surface_defect_db`;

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

CALL `_qms_add_col_if_missing`('production_batches', 'supplier_id', 'INT DEFAULT NULL AFTER `material_lot`');
CALL `_qms_add_col_if_missing`('production_batches', 'coa_signature_hash', 'CHAR(64) DEFAULT NULL AFTER `coa_issued_at`');
CALL `_qms_add_col_if_missing`('inspections', 'shift_session_id', 'INT DEFAULT NULL AFTER `batch_no`');

DROP PROCEDURE IF EXISTS `_qms_add_col_if_missing`;

-- Đồng bộ supplier_id cho các lô đã có supplier_name trùng khớp danh mục AVL
UPDATE `production_batches` pb
INNER JOIN `suppliers` s ON s.`supplier_name` = pb.`supplier_name`
SET pb.`supplier_id` = s.`id`
WHERE pb.`supplier_id` IS NULL;
