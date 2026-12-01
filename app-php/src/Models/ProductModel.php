<?php

namespace App\Models;

use App\Config\Database;
use PDO;

class ProductModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Lấy danh sách kiểm định có phân trang và bộ lọc trạng thái, từ khóa
     */
    public function getAll(?string $status = null, ?string $keyword = null, int $page = 1, int $limit = 15): array
    {
        $page = max(1, $page);
        $limit = max(1, min(10000, $limit));
        $offset = ($page - 1) * $limit;
        $sql = "SELECT i.*, u.full_name AS operator_name, r.full_name AS reviewer_name 
                FROM inspections i 
                LEFT JOIN users u ON i.operator_id = u.id 
                LEFT JOIN users r ON i.reviewed_by = r.id 
                WHERE 1=1";
        $params = [];

        if ($status && in_array($status, ['OK', 'DEFECT', 'PENDING'])) {
            $sql .= " AND i.final_status = :status";
            $params[':status'] = $status;
        }

        if ($keyword) {
            $sql .= " AND (i.product_code LIKE :kw OR i.batch_no LIKE :kw OR i.operator_note LIKE :kw)";
            $params[':kw'] = "%{$keyword}%";
        }

        $sql .= " ORDER BY i.created_at DESC LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Đếm tổng số bản ghi phục vụ phân trang
     */
    public function countAll(?string $status = null, ?string $keyword = null): int
    {
        $sql = "SELECT COUNT(*) FROM inspections WHERE 1=1";
        $params = [];

        if ($status && in_array($status, ['OK', 'DEFECT', 'PENDING'])) {
            $sql .= " AND final_status = :status";
            $params[':status'] = $status;
        }

        if ($keyword) {
            $sql .= " AND (product_code LIKE :kw OR batch_no LIKE :kw OR operator_note LIKE :kw)";
            $params[':kw'] = "%{$keyword}%";
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Lấy chi tiết một lần kiểm định theo ID
     */
    public function getById(int $id): ?array
    {
        $stmt = $this->db->prepare("
            SELECT i.*, u.full_name AS operator_name, r.full_name AS reviewer_name 
            FROM inspections i 
            LEFT JOIN users u ON i.operator_id = u.id 
            LEFT JOIN users r ON i.reviewed_by = r.id 
            WHERE i.id = :id
        ");
        $stmt->execute([':id' => $id]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Tạo bản ghi kiểm định mới khi người dùng tải ảnh lên
     */
    public function create(array $data): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO inspections 
            (product_code, batch_no, original_image, ai_status, final_status, operator_id, operator_note, model_version)
            VALUES 
            (:product_code, :batch_no, :original_image, 'PENDING', 'PENDING', :operator_id, :operator_note, :model_version)
        ");

        $stmt->execute([
            ':product_code'   => $data['product_code'],
            ':batch_no'       => $data['batch_no'] ?? null,
            ':original_image' => $data['original_image'],
            ':operator_id'    => $data['operator_id'] ?? null,
            ':operator_note'  => $data['operator_note'] ?? null,
            ':model_version'  => $data['model_version'] ?? 'yolov8n-surface-v1'
        ]);

        return (int)$this->db->lastInsertId();
    }

    /**
     * Tìm bản ghi chưa chấm (PENDING) gần nhất theo mã sản phẩm để tránh tạo bản ghi trùng
     */
    public function findPendingByProductCode(string $productCode): ?array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM inspections
            WHERE product_code = :product_code AND final_status = 'PENDING'
            ORDER BY created_at DESC LIMIT 1
        ");
        $stmt->execute([':product_code' => $productCode]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Cập nhật đường dẫn ảnh gốc và ghi chú nếu gửi lại trên đơn chưa chấm
     */
    public function updatePendingSubmission(int $id, ?string $batchNo, string $originalImage, int $operatorId, ?string $note): bool
    {
        $stmt = $this->db->prepare("
            UPDATE inspections
            SET batch_no = :batch_no,
                original_image = :original_image,
                operator_id = :operator_id,
                operator_note = :operator_note,
                updated_at = NOW()
            WHERE id = :id
        ");
        return $stmt->execute([
            ':id'             => $id,
            ':batch_no'       => $batchNo,
            ':original_image' => $originalImage,
            ':operator_id'    => $operatorId,
            ':operator_note'  => $note,
        ]);
    }

    /**
     * Cập nhật kết quả suy luận từ dịch vụ Python AI và đồng bộ chi tiết vào inspection_defects
     */
    public function updateAiResult(
        int $id,
        string $aiStatus,
        string $finalStatus,
        int $defectCount,
        ?float $confidence,
        ?string $defectDetailsJson,
        ?string $resultImage,
        ?string $modelVersion = null,
        ?float $processingTimeMs = null,
        ?array $defectsList = null
    ): bool {
        $stmt = $this->db->prepare("
            UPDATE inspections 
            SET ai_status = :ai_status,
                final_status = :final_status,
                defect_count = :defect_count,
                confidence_score = :confidence_score,
                defect_details = :defect_details,
                result_image = :result_image,
                model_version = COALESCE(:model_version, model_version),
                updated_at = NOW()
            WHERE id = :id
        ");

        $ok = $stmt->execute([
            ':id'               => $id,
            ':ai_status'        => $aiStatus,
            ':final_status'     => $finalStatus,
            ':defect_count'     => $defectCount,
            ':confidence_score' => $confidence,
            ':defect_details'   => $defectDetailsJson,
            ':result_image'     => $resultImage,
            ':model_version'    => $modelVersion
        ]);

        // Đồng bộ cột mở rộng & bảng inspection_defects nếu DB đã chạy migration 002
        if ($ok) {
            try {
                if ($processingTimeMs !== null) {
                    $extStmt = $this->db->prepare("UPDATE inspections SET processing_time_ms = :pt WHERE id = :id");
                    $extStmt->execute([':pt' => $processingTimeMs, ':id' => $id]);
                }
                if (is_array($defectsList)) {
                    $this->db->prepare("DELETE FROM inspection_defects WHERE inspection_id = :id")->execute([':id' => $id]);
                    $ensureCatalog = $this->db->prepare("
                        INSERT IGNORE INTO defect_catalog (code, display_name_vi, severity_level, description)
                        VALUES (:code, :name, 'MEDIUM', 'Lớp lỗi tự động đồng bộ từ mô hình AI')
                    ");
                    $insDefect = $this->db->prepare("
                        INSERT INTO inspection_defects
                        (inspection_id, defect_code, confidence, bbox_x1, bbox_y1, bbox_x2, bbox_y2, severity)
                        VALUES
                        (:inspection_id, :defect_code, :confidence, :x1, :y1, :x2, :y2, :severity)
                    ");
                    foreach ($defectsList as $d) {
                        $box = $d['box'] ?? [];
                        $defectCode = substr(trim((string)($d['defect_type'] ?? 'unknown')), 0, 64) ?: 'unknown';
                        $ensureCatalog->execute([
                            ':code' => $defectCode,
                            ':name' => ucfirst(str_replace(['_', '-'], ' ', $defectCode)),
                        ]);
                        $conf = (float)($d['confidence'] ?? 0);
                        $severity = $conf >= 0.85 ? 'HIGH' : ($conf >= 0.65 ? 'MEDIUM' : 'LOW');
                        $insDefect->execute([
                            ':inspection_id' => $id,
                            ':defect_code'   => $defectCode,
                            ':confidence'    => $conf,
                            ':x1'            => (int)($box['x1'] ?? 0),
                            ':y1'            => (int)($box['y1'] ?? 0),
                            ':x2'            => (int)($box['x2'] ?? 0),
                            ':y2'            => (int)($box['y2'] ?? 0),
                            ':severity'      => $severity,
                        ]);
                    }
                }
            } catch (\Throwable $e) {
                // Bỏ qua nếu môi trường chỉ cài schema cơ bản 001
            }
        }

        return $ok;
    }

    /**
     * Nhân viên QC chỉnh sửa / ghi đè nhãn kiểm định thủ công
     */
    public function updateFinalStatus(int $id, string $finalStatus, int $reviewedBy, ?string $note = null): bool
    {
        $stmt = $this->db->prepare("
            UPDATE inspections 
            SET final_status = :final_status,
                reviewed_by = :reviewed_by,
                operator_note = CONCAT(COALESCE(operator_note, ''), '\n[QC Review]: ', :note),
                updated_at = NOW()
            WHERE id = :id
        ");

        return $stmt->execute([
            ':id'           => $id,
            ':final_status' => $finalStatus,
            ':reviewed_by'  => $reviewedBy,
            ':note'         => $note ?? 'Đã cập nhật nhãn thủ công'
        ]);
    }

    /**
     * Thống kê tổng số lượng theo trạng thái kiểm định & độ trễ trung bình
     */
    public function getDashboardStats(): array
    {
        $stmt = $this->db->query("
            SELECT 
                COUNT(*) AS total,
                SUM(CASE WHEN final_status = 'OK' THEN 1 ELSE 0 END) AS ok_count,
                SUM(CASE WHEN final_status = 'DEFECT' THEN 1 ELSE 0 END) AS defect_count,
                SUM(CASE WHEN final_status = 'PENDING' THEN 1 ELSE 0 END) AS pending_count
            FROM inspections
        ");
        $res = $stmt->fetch();
        $total = (int)($res['total'] ?? 0);
        $ok = (int)($res['ok_count'] ?? 0);

        $avgLatency = null;
        try {
            $latStmt = $this->db->query("SELECT ROUND(AVG(processing_time_ms), 2) FROM inspections WHERE processing_time_ms IS NOT NULL");
            $val = $latStmt->fetchColumn();
            $avgLatency = $val !== false && $val !== null ? (float)$val : null;
        } catch (\Throwable $e) {
            $avgLatency = null;
        }

        return [
            'total'          => $total,
            'ok_count'       => $ok,
            'defect_count'   => (int)($res['defect_count'] ?? 0),
            'pending_count'  => (int)($res['pending_count'] ?? 0),
            'pass_rate'      => $total > 0 ? round(($ok / $total) * 100, 1) : 0.0,
            'avg_latency_ms' => $avgLatency,
        ];
    }

    /**
     * Thống kê chất lượng theo từng lô sản xuất (từ View v_batch_quality_summary)
     */
    public function getBatchQualitySummary(): array
    {
        try {
            $stmt = $this->db->query("SELECT * FROM v_batch_quality_summary ORDER BY batch_no ASC");
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            $stmt = $this->db->query("
                SELECT
                    COALESCE(batch_no, 'UNASSIGNED') AS batch_no,
                    NULL AS material_type,
                    NULL AS production_line,
                    NULL AS batch_status,
                    COUNT(*) AS total_inspected,
                    SUM(CASE WHEN final_status = 'OK' THEN 1 ELSE 0 END) AS ok_count,
                    SUM(CASE WHEN final_status = 'DEFECT' THEN 1 ELSE 0 END) AS defect_count,
                    SUM(CASE WHEN final_status = 'PENDING' THEN 1 ELSE 0 END) AS pending_count,
                    ROUND(100.0 * SUM(CASE WHEN final_status = 'OK' THEN 1 ELSE 0 END) / NULLIF(COUNT(*), 0), 2) AS pass_rate_pct,
                    COALESCE(SUM(defect_count), 0) AS total_defects
                FROM inspections
                GROUP BY COALESCE(batch_no, 'UNASSIGNED')
            ");
            return $stmt->fetchAll();
        }
    }

    /**
     * Thống kê tần suất 6 loại khuyết tật (từ View v_defect_type_statistics)
     */
    public function getDefectTypeStatistics(): array
    {
        try {
            $stmt = $this->db->query("SELECT * FROM v_defect_type_statistics ORDER BY occurrence_count DESC");
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Thống kê xu hướng kiểm định theo ngày (gọi SP sp_get_daily_qc_report hoặc fallback SQL)
     */
    public function getDailyTrend(int $days = 14): array
    {
        $fromDate = date('Y-m-d', strtotime("-{$days} days"));
        $toDate = date('Y-m-d');
        try {
            $stmt = $this->db->prepare("CALL sp_get_daily_qc_report(:from_date, :to_date)");
            $stmt->execute([':from_date' => $fromDate, ':to_date' => $toDate]);
            $rows = $stmt->fetchAll();
            $stmt->closeCursor();
            return array_reverse($rows);
        } catch (\Throwable $e) {
            $stmt = $this->db->prepare("
                SELECT DATE(created_at) AS inspection_date,
                       COUNT(*) AS total_scanned,
                       SUM(CASE WHEN final_status = 'OK' THEN 1 ELSE 0 END) AS passed_count,
                       SUM(CASE WHEN final_status = 'DEFECT' THEN 1 ELSE 0 END) AS failed_count,
                       SUM(CASE WHEN final_status = 'PENDING' THEN 1 ELSE 0 END) AS pending_count
                FROM inspections
                WHERE DATE(created_at) BETWEEN :from_date AND :to_date
                GROUP BY DATE(created_at)
                ORDER BY inspection_date ASC
            ");
            $stmt->execute([':from_date' => $fromDate, ':to_date' => $toDate]);
            return $stmt->fetchAll();
        }
    }

    /**
     * Thống kê hiệu suất nhân viên QC (từ View v_qc_operator_performance)
     */
    public function getOperatorPerformance(): array
    {
        try {
            $stmt = $this->db->query("SELECT * FROM v_qc_operator_performance ORDER BY uploaded_count DESC");
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Lấy danh sách vùng khuyết tật chi tiết từ bảng chuẩn hóa inspection_defects
     */
    public function getNormalizedDefects(int $inspectionId): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT d.*, dc.display_name_vi, dc.recommended_action
                FROM inspection_defects d
                LEFT JOIN defect_catalog dc ON d.defect_code = dc.code
                WHERE d.inspection_id = :inspection_id
                ORDER BY d.confidence DESC
            ");
            $stmt->execute([':inspection_id' => $inspectionId]);
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Đánh dấu / bỏ đánh dấu một vùng lỗi là dương tính giả (False Positive)
     */
    public function toggleDefectFalsePositive(int $defectId, int $inspectionId, bool $isFalsePositive): bool
    {
        try {
            $stmt = $this->db->prepare("
                UPDATE inspection_defects
                SET is_false_positive = :fp
                WHERE id = :id AND inspection_id = :inspection_id
            ");
            return $stmt->execute([
                ':fp'            => $isFalsePositive ? 1 : 0,
                ':id'            => $defectId,
                ':inspection_id' => $inspectionId,
            ]);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
