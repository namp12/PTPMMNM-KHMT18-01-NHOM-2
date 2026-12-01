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
     * Cập nhật kết quả suy luận từ dịch vụ Python AI
     */
    public function updateAiResult(
        int $id,
        string $aiStatus,
        string $finalStatus,
        int $defectCount,
        ?float $confidence,
        ?string $defectDetailsJson,
        ?string $resultImage,
        ?string $modelVersion = null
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

        return $stmt->execute([
            ':id'               => $id,
            ':ai_status'        => $aiStatus,
            ':final_status'     => $finalStatus,
            ':defect_count'     => $defectCount,
            ':confidence_score' => $confidence,
            ':defect_details'   => $defectDetailsJson,
            ':result_image'     => $resultImage,
            ':model_version'    => $modelVersion
        ]);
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
     * Thống kê tổng số lượng theo trạng thái kiểm định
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
        return [
            'total'        => (int)($res['total'] ?? 0),
            'ok_count'     => (int)($res['ok_count'] ?? 0),
            'defect_count' => (int)($res['defect_count'] ?? 0),
            'pending_count'=> (int)($res['pending_count'] ?? 0),
        ];
    }
}
