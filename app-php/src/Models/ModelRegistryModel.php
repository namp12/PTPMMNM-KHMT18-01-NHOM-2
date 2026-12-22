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
     * Lấy ngưỡng tin cậy mặc định từ mô hình đang kích hoạt (is_active = 1)
     */
    public function getActiveDefaultThreshold(): float
    {
        try {
            $stmt = $this->db->query("
                SELECT default_conf_threshold
                FROM model_registry
                WHERE is_active = 1
                ORDER BY deployed_at DESC, id ASC
                LIMIT 1
            ");
            $val = $stmt->fetchColumn();
            if ($val !== false && is_numeric($val)) {
                $f = (float)$val;
                if ($f >= 0.05 && $f <= 0.99) {
                    return $f;
                }
            }
        } catch (\Throwable $e) {
            // Fallback 0.45
        }
        return 0.45;
    }

    /**
     * Đăng ký thêm phiên bản mô hình AI mới vào model_registry
     */
    public function create(array $data): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO model_registry
            (model_version, architecture, dataset_name, map50, default_conf_threshold, weights_path, is_active, notes)
            VALUES
            (:model_version, :architecture, :dataset_name, :map50, :default_conf_threshold, :weights_path, :is_active, :notes)
        ");
        $stmt->execute([
            ':model_version'          => $data['model_version'],
            ':architecture'           => $data['architecture'],
            ':dataset_name'           => $data['dataset_name'],
            ':map50'                  => $data['map50'] !== null ? (float)$data['map50'] : null,
            ':default_conf_threshold' => (float)$data['default_conf_threshold'],
            ':weights_path'           => $data['weights_path'] ?: null,
            ':is_active'              => !empty($data['is_active']) ? 1 : 0,
            ':notes'                  => $data['notes'] ?: null,
        ]);
        return (int)$this->db->lastInsertId();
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
                ORDER BY CASE WHEN d.confidence BETWEEN 0.35 AND 0.65 THEN 0 ELSE 1 END ASC, i.updated_at DESC
                LIMIT :limit
            ");
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Lấy danh sách mẫu bất định (confidence thấp, chưa được QC duyệt thủ công) để ưu tiên gán nhãn
     */
    public function getUncertainInspections(float $threshold = 0.65, int $limit = 15): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT i.id, i.product_code, i.batch_no, i.original_image, i.result_image,
                       i.final_status, i.defect_count, i.confidence_score, i.model_version, i.created_at,
                       COALESCE(
                           (SELECT MIN(d.confidence) FROM inspection_defects d WHERE d.inspection_id = i.id AND d.is_false_positive = 0),
                           i.confidence_score
                       ) AS min_confidence
                FROM inspections i
                WHERE i.reviewed_by IS NULL
                  AND i.final_status = 'DEFECT'
                  AND (
                      (i.confidence_score IS NOT NULL AND i.confidence_score > 0 AND i.confidence_score < :thresh1)
                      OR EXISTS (
                          SELECT 1 FROM inspection_defects d2
                          WHERE d2.inspection_id = i.id AND d2.is_false_positive = 0 AND d2.confidence < :thresh2
                      )
                  )
                ORDER BY min_confidence ASC, i.created_at DESC
                LIMIT :limit
            ");
            $stmt->bindValue(':thresh1', $threshold);
            $stmt->bindValue(':thresh2', $threshold);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return array_map([\App\Models\ProductModel::class, 'hydrateMediaRow'], $stmt->fetchAll());
        } catch (\Throwable $e) {
            try {
                $fallback = $this->db->prepare("
                    SELECT id, product_code, batch_no, original_image, result_image,
                           final_status, defect_count, confidence_score, model_version, created_at,
                           confidence_score AS min_confidence
                    FROM inspections
                    WHERE reviewed_by IS NULL
                      AND final_status = 'DEFECT'
                      AND confidence_score IS NOT NULL
                      AND confidence_score > 0
                      AND confidence_score < :thresh
                    ORDER BY confidence_score ASC, created_at DESC
                    LIMIT :limit
                ");
                $fallback->bindValue(':thresh', $threshold);
                $fallback->bindValue(':limit', $limit, PDO::PARAM_INT);
                $fallback->execute();
                return array_map([\App\Models\ProductModel::class, 'hydrateMediaRow'], $fallback->fetchAll());
            } catch (\Throwable $e2) {
                return [];
            }
        }
    }
}
