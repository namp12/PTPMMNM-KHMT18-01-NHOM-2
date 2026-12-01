<?php

namespace App\Models;

use App\Config\Database;
use PDO;

class BatchModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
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
                   SUM(CASE WHEN i.final_status = 'PENDING' THEN 1 ELSE 0 END) AS pending_count
            FROM production_batches pb
            LEFT JOIN users u ON pb.inspector_lead_id = u.id
            LEFT JOIN inspections i ON pb.batch_no = i.batch_no
            GROUP BY pb.id
            ORDER BY pb.created_at DESC
        ");
        return $stmt->fetchAll();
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
}
