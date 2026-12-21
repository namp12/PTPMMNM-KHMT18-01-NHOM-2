<?php

namespace App\Models;

use App\Config\Database;
use App\Services\DefectTranslator;
use PDO;

class BatchModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->ensureActionPlansTable();
    }

    private function ensureActionPlansTable(): void
    {
        try {
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS batch_action_plans (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    batch_no VARCHAR(64) NOT NULL,
                    recommended_action VARCHAR(32) NOT NULL DEFAULT 'REINSPECT',
                    reason TEXT NOT NULL,
                    owner_id INT UNSIGNED NULL,
                    due_date DATE NULL,
                    status ENUM('OPEN', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED') NOT NULL DEFAULT 'OPEN',
                    created_by INT UNSIGNED NULL,
                    completed_at DATETIME NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_bap_batch (batch_no)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } catch (\Throwable $e) {
            // Ignore on read-only DB users
        }
    }

    /**
     * Lấy danh sách lô sản xuất kèm thống kê số lượng kiểm định
     */
    public function getAllWithStats(): array
    {
        $stmt = $this->db->query("
            SELECT pb.*,
                   u.full_name AS lead_name,
                   COUNT(i.id) AS inspected_count,
                   SUM(CASE WHEN i.final_status = 'OK' THEN 1 ELSE 0 END) AS ok_count,
                    SUM(CASE WHEN i.final_status = 'DEFECT' THEN 1 ELSE 0 END) AS defect_count,
                    SUM(CASE WHEN i.final_status = 'PENDING' THEN 1 ELSE 0 END) AS pending_count,
                    ROUND(100.0 * SUM(CASE WHEN i.final_status = 'OK' THEN 1 ELSE 0 END) / NULLIF(COUNT(i.id), 0), 2) AS pass_rate_pct,
                    ROUND(100.0 * SUM(CASE WHEN i.final_status = 'DEFECT' THEN 1 ELSE 0 END) / NULLIF(COUNT(i.id), 0), 2) AS defect_rate_pct,
                    ROUND(AVG(i.confidence_score), 4) AS avg_confidence,
                    ROUND(AVG(i.processing_time_ms), 2) AS avg_processing_ms,
                    bap.id AS action_plan_id, bap.recommended_action AS action_plan_action,
                    bap.status AS action_plan_status, bap.due_date AS action_plan_due_date,
                    bap.reason AS action_plan_reason,
                    CASE
                        WHEN COUNT(i.id) = 0 THEN 'REINSPECT'
                        WHEN SUM(CASE WHEN i.final_status = 'PENDING' THEN 1 ELSE 0 END) > 0 THEN 'REINSPECT'
                        WHEN 100.0 * SUM(CASE WHEN i.final_status = 'DEFECT' THEN 1 ELSE 0 END) / NULLIF(COUNT(i.id), 0) >= 20 THEN 'SCRAP'
                        WHEN 100.0 * SUM(CASE WHEN i.final_status = 'DEFECT' THEN 1 ELSE 0 END) / NULLIF(COUNT(i.id), 0) > 10 THEN 'REWORK'
                        ELSE 'PASS'
                    END AS suggested_action
            FROM production_batches pb
            LEFT JOIN users u ON pb.inspector_lead_id = u.id
            LEFT JOIN inspections i ON pb.batch_no = i.batch_no
            LEFT JOIN batch_action_plans bap ON bap.id = (
                SELECT p.id FROM batch_action_plans p WHERE p.batch_no = pb.batch_no
                ORDER BY FIELD(p.status, 'OPEN', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED'), p.updated_at DESC LIMIT 1
            )
            GROUP BY pb.id
            ORDER BY pb.created_at DESC
        ");
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $position = $this->getPositionStats((string)$row['batch_no']);
            $row = array_merge($row, $position, $this->getDefectBreakdown((string)$row['batch_no']));
        }
        return $rows;
    }

    /**
     * Lấy danh sách mã lô đang hoạt động phục vụ dropdown khi tải ảnh
     */
    public function getActiveBatchCodes(): array
    {
        try {
            $stmt = $this->db->query("
                SELECT batch_no, material_type, production_line
                FROM production_batches
                WHERE status = 'IN_PROGRESS'
                ORDER BY created_at DESC
            ");
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Tạo mới một lô sản xuất
     */
    public function create(array $data): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO production_batches
            (batch_no, material_type, production_line, shift_code, target_quantity, inspector_lead_id, status, started_at)
            VALUES
            (:batch_no, :material_type, :production_line, :shift_code, :target_quantity, :inspector_lead_id, 'IN_PROGRESS', NOW())
        ");

        $stmt->execute([
            ':batch_no'          => $data['batch_no'],
            ':material_type'     => $data['material_type'],
            ':production_line'   => $data['production_line'],
            ':shift_code'        => $data['shift_code'],
            ':target_quantity'   => (int)$data['target_quantity'],
            ':inspector_lead_id' => $data['inspector_lead_id'],
        ]);

        return (int)$this->db->lastInsertId();
    }

    /**
     * Cập nhật trạng thái lô sản xuất (IN_PROGRESS / COMPLETED / HOLD)
     */
    public function updateStatus(int $id, string $status): bool
    {
        $endedAtSql = $status === 'COMPLETED' ? ', ended_at = NOW()' : '';
        $stmt = $this->db->prepare("
            UPDATE production_batches
            SET status = :status{$endedAtSql}
            WHERE id = :id
        ");
        return $stmt->execute([
            ':status' => $status,
            ':id'     => $id,
        ]);
    }

    /**
     * Đánh giá ngưỡng tỷ lệ lỗi tối đa của lô (gọi Stored Procedure sp_evaluate_batch_hold)
     */
    public function evaluateBatchHold(string $batchNo, float $maxDefectPct = 10.0): array
    {
        try {
            $stmt = $this->db->prepare("CALL sp_evaluate_batch_hold(:batch_no, :max_pct)");
            $stmt->execute([
                ':batch_no' => $batchNo,
                ':max_pct'  => $maxDefectPct,
            ]);
            $result = $stmt->fetch();
            $stmt->closeCursor();
            return $result ?: [
                'batch_no'        => $batchNo,
                'total_inspected' => 0,
                'defect_count'    => 0,
                'defect_rate_pct' => 0.0,
            ];
        } catch (\Throwable $e) {
            // Fallback nếu Stored Procedure chưa có
            $stmt = $this->db->prepare("
                SELECT COUNT(*) AS total_inspected,
                       SUM(CASE WHEN final_status = 'DEFECT' THEN 1 ELSE 0 END) AS defect_count
                FROM inspections
                WHERE batch_no = :batch_no
            ");
            $stmt->execute([':batch_no' => $batchNo]);
            $row = $stmt->fetch();
            $total = (int)($row['total_inspected'] ?? 0);
            $defects = (int)($row['defect_count'] ?? 0);
            $pct = $total > 0 ? round(($defects / $total) * 100, 2) : 0.0;
            if ($total > 0 && $pct > $maxDefectPct) {
                $upd = $this->db->prepare("UPDATE production_batches SET status = 'HOLD' WHERE batch_no = :batch_no");
                $upd->execute([':batch_no' => $batchNo]);
            }
            return [
                'batch_no'        => $batchNo,
                'total_inspected' => $total,
                'defect_count'    => $defects,
                'defect_rate_pct' => $pct,
            ];
        }
    }

    /**
     * Lấy danh mục 6 loại khuyết tật chuẩn từ defect_catalog
     */
    public function getDefectCatalog(): array
    {
        try {
            $stmt = $this->db->query("SELECT * FROM defect_catalog ORDER BY id ASC");
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Thống kê vị trí lỗi theo tương quan với chiều rộng ảnh: trái / giữa / phải. */
    private function getPositionStats(string $batchNo): array
    {
        $stmt = $this->db->prepare("SELECT i.original_image, d.bbox_x1, d.bbox_x2 FROM inspections i JOIN inspection_defects d ON d.inspection_id = i.id WHERE i.batch_no = :batch_no AND i.final_status = 'DEFECT'");
        $stmt->execute([':batch_no' => $batchNo]);
        $stats = ['left_defects' => 0, 'center_defects' => 0, 'right_defects' => 0, 'dominant_defect_side' => 'NONE'];
        foreach ($stmt->fetchAll() as $defect) {
            $width = 0;
            $path = __DIR__ . '/../../public/' . ltrim((string)$defect['original_image'], '/');
            $size = is_file($path) ? @getimagesize($path) : false;
            $width = is_array($size) ? (int)$size[0] : 0;
            $mid = ((float)$defect['bbox_x1'] + (float)$defect['bbox_x2']) / 2;
            $ratio = $width > 0 ? $mid / $width : 0.5;
            if ($ratio < 0.34) $stats['left_defects']++;
            elseif ($ratio > 0.66) $stats['right_defects']++;
            else $stats['center_defects']++;
        }
        $counts = ['LEFT' => $stats['left_defects'], 'CENTER' => $stats['center_defects'], 'RIGHT' => $stats['right_defects']];
        $max = max($counts);
        if ($max > 0) $stats['dominant_defect_side'] = array_search($max, $counts, true);
        return $stats;
    }

    /** Lấy loại lỗi phổ biến nhất trong một lô để hỗ trợ truy tìm nguyên nhân. */
    private function getDefectBreakdown(string $batchNo): array
    {
        try {
            $stmt = $this->db->prepare("SELECT d.defect_code, COALESCE(c.display_name_vi, d.defect_code) AS defect_name, COUNT(*) AS occurrence_count FROM inspections i JOIN inspection_defects d ON d.inspection_id = i.id LEFT JOIN defect_catalog c ON c.code = d.defect_code WHERE i.batch_no = :batch_no AND d.is_false_positive = 0 GROUP BY d.defect_code, c.display_name_vi ORDER BY occurrence_count DESC, d.defect_code ASC LIMIT 1");
            $stmt->execute([':batch_no' => $batchNo]);
            $row = $stmt->fetch() ?: [];
            $code = (string)($row['defect_code'] ?? 'NONE');
            $rawName = (string)($row['defect_name'] ?? '');
            $viName = ($rawName !== '' && strtolower($rawName) !== strtolower($code))
                ? $rawName
                : DefectTranslator::toVietnamese($code);
            return [
                'top_defect_code'  => $code,
                'top_defect_name'  => $code === 'NONE' ? 'Chưa có lỗi' : $viName,
                'top_defect_count' => (int)($row['occurrence_count'] ?? 0),
            ];
        } catch (\Throwable $e) {
            return ['top_defect_code' => 'NONE', 'top_defect_name' => 'Chưa có lỗi', 'top_defect_count' => 0];
        }
    }

    public function getAssignableUsers(): array
    {
        try {
            $stmt = $this->db->query("SELECT id, full_name, role FROM users WHERE is_active = 1 ORDER BY full_name ASC");
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function saveActionPlan(array $data): int
    {
        $stmt = $this->db->prepare("INSERT INTO batch_action_plans (batch_no, recommended_action, reason, owner_id, due_date, status, created_by) VALUES (:batch_no, :action, :reason, :owner_id, :due_date, 'OPEN', :created_by)");
        $stmt->execute([
            ':batch_no' => $data['batch_no'], ':action' => $data['recommended_action'],
            ':reason' => $data['reason'], ':owner_id' => $data['owner_id'] ?: null,
            ':due_date' => $data['due_date'] ?: null, ':created_by' => $data['created_by'],
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function updateActionPlanStatus(int $id, string $status): bool
    {
        $stmt = $this->db->prepare("UPDATE batch_action_plans SET status = :status, completed_at = CASE WHEN :status2 = 'COMPLETED' THEN NOW() ELSE NULL END WHERE id = :id");
        return $stmt->execute([':status' => $status, ':status2' => $status, ':id' => $id]);
    }
}
