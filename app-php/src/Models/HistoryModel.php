<?php

namespace App\Models;

use App\Config\Database;
use PDO;

class HistoryModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Lấy toàn bộ lịch sử thao tác của một sản phẩm kiểm định
     */
    public function getByInspectionId(int $inspectionId): array
    {
        $stmt = $this->db->prepare("
            SELECT l.*, u.full_name AS user_name, u.role AS user_role
            FROM inspection_logs l
            LEFT JOIN users u ON l.changed_by = u.id
            WHERE l.inspection_id = :inspection_id
            ORDER BY l.created_at DESC
        ");
        $stmt->execute([':inspection_id' => $inspectionId]);
        return $stmt->fetchAll();
    }

    /**
     * Ghi nhận một hành động vào bảng audit log
     */
    public function log(
        int $inspectionId,
        string $action,
        ?string $prevStatus,
        ?string $newStatus,
        ?int $changedBy,
        ?string $reason = null
    ): int {
        $stmt = $this->db->prepare("
            INSERT INTO inspection_logs 
            (inspection_id, action, previous_status, new_status, changed_by, reason)
            VALUES 
            (:inspection_id, :action, :previous_status, :new_status, :changed_by, :reason)
        ");

        $stmt->execute([
            ':inspection_id'   => $inspectionId,
            ':action'          => $action,
            ':previous_status' => $prevStatus,
            ':new_status'      => $newStatus,
            ':changed_by'      => $changedBy,
            ':reason'          => $reason
        ]);

        return (int)$this->db->lastInsertId();
    }
}
