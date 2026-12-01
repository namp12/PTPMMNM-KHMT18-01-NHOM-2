<?php

namespace App\Models;

use App\Config\Database;
use PDO;

class ModelRegistryModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Lấy danh sách toàn bộ phiên bản mô hình AI đã đăng ký
     */
    public function getAll(): array
    {
        try {
            $stmt = $this->db->query("
                SELECT m.*,
                       (SELECT COUNT(*) FROM inspections i WHERE i.model_version = m.model_version) AS usage_count
                FROM model_registry m
                ORDER BY m.is_active DESC, m.deployed_at DESC
            ");
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Cập nhật ngưỡng tin cậy mặc định và trạng thái kích hoạt của mô hình
     */
    public function updateConfig(int $id, float $defaultConf, bool $isActive): bool
    {
        $stmt = $this->db->prepare("
            UPDATE model_registry
            SET default_conf_threshold = :conf,
                is_active = :active
            WHERE id = :id
        ");
        return $stmt->execute([
            ':conf'   => $defaultConf,
            ':active' => $isActive ? 1 : 0,
            ':id'     => $id,
        ]);
    }

    /**
     * Lấy tập mẫu đã được QC xác thực (loại bỏ vùng dương tính giả) phục vụ Active Learning
     */
    public function getVerifiedActiveLearningSamples(int $limit = 500): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT i.id, i.product_code, i.original_image, i.final_status, i.model_version,
                       d.defect_code, d.bbox_x1, d.bbox_y1, d.bbox_x2, d.bbox_y2, d.confidence
                FROM inspections i
                LEFT JOIN inspection_defects d
                       ON i.id = d.inspection_id AND d.is_false_positive = 0
                WHERE i.final_status IN ('OK', 'DEFECT')
                ORDER BY i.updated_at DESC
                LIMIT :limit
            ");
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }
}
