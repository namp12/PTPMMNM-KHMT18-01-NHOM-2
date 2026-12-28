<?php

namespace App\Models;

use App\Config\Database;
use App\Services\DefectTranslator;
use App\Services\EvidenceStorage;
use PDO;

class ProductModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Gắn Signed URL bảo mật cho original_image & result_image, giữ nguyên mã tham chiếu lưu trữ vật lý
     */
    public static function hydrateMediaRow(array $row): array
    {
        $rawRef = isset($row['original_image']) ? EvidenceStorage::extractRef((string)$row['original_image']) : '';
        $annRef = isset($row['result_image']) && $row['result_image'] !== null
            ? EvidenceStorage::extractRef((string)$row['result_image'])
            : '';
        $row['raw_storage_ref'] = $rawRef;
        $row['annotated_storage_ref'] = $annRef !== '' ? $annRef : null;
        if ($rawRef !== '') {
            $row['original_image'] = EvidenceStorage::signedUrl($rawRef);
        }
        if ($annRef !== '') {
            $row['result_image'] = EvidenceStorage::signedUrl($annRef);
        }
        return $row;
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

        if ($status === 'UNCERTAIN') {
            $sql .= " AND i.final_status = 'DEFECT' AND i.reviewed_by IS NULL AND i.confidence_score IS NOT NULL AND i.confidence_score > 0 AND i.confidence_score < 0.65";
        } elseif ($status && in_array($status, ['OK', 'DEFECT', 'PENDING'], true)) {
            $sql .= " AND i.final_status = :status";
            $params[':status'] = $status;
        }

        if ($keyword) {
            $sql .= " AND (i.product_code LIKE :kw1 OR i.batch_no LIKE :kw2 OR i.operator_note LIKE :kw3)";
            $like = "%{$keyword}%";
            $params[':kw1'] = $like;
            $params[':kw2'] = $like;
            $params[':kw3'] = $like;
        }

        $sql .= " ORDER BY i.created_at DESC LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return array_map([self::class, 'hydrateMediaRow'], $stmt->fetchAll());
    }

    /**
     * Đếm tổng số bản ghi phục vụ phân trang
     */
    public function countAll(?string $status = null, ?string $keyword = null): int
    {
        $sql = "SELECT COUNT(*) FROM inspections WHERE 1=1";
        $params = [];

        if ($status === 'UNCERTAIN') {
            $sql .= " AND final_status = 'DEFECT' AND reviewed_by IS NULL AND confidence_score IS NOT NULL AND confidence_score > 0 AND confidence_score < 0.65";
        } elseif ($status && in_array($status, ['OK', 'DEFECT', 'PENDING'], true)) {
            $sql .= " AND final_status = :status";
            $params[':status'] = $status;
        }

        if ($keyword) {
            $sql .= " AND (product_code LIKE :kw1 OR batch_no LIKE :kw2 OR operator_note LIKE :kw3)";
            $like = "%{$keyword}%";
            $params[':kw1'] = $like;
            $params[':kw2'] = $like;
            $params[':kw3'] = $like;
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
        return $result ? self::hydrateMediaRow($result) : null;
    }

    /**
     * Tạo bản ghi kiểm định mới khi người dùng tải ảnh lên (hỗ trợ SHA-256 ảnh gốc & Rework Loop)
     */
    public function create(array $data): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO inspections 
            (product_code, batch_no, original_image, raw_image_sha256, ai_status, final_status, rework_of_inspection_id, ncr_id, operator_id, operator_note, model_version)
            VALUES 
            (:product_code, :batch_no, :original_image, :raw_sha256, 'PENDING', 'PENDING', :rework_of, :ncr_id, :operator_id, :operator_note, :model_version)
        ");

        $stmt->execute([
            ':product_code'   => $data['product_code'],
            ':batch_no'       => ($data['batch_no'] ?? '') !== '' ? $data['batch_no'] : null,
            ':original_image' => EvidenceStorage::extractRef((string)$data['original_image']),
            ':raw_sha256'     => !empty($data['raw_image_sha256']) ? strtolower((string)$data['raw_image_sha256']) : null,
            ':rework_of'      => !empty($data['rework_of_inspection_id']) ? (int)$data['rework_of_inspection_id'] : null,
            ':ncr_id'         => !empty($data['ncr_id']) ? (int)$data['ncr_id'] : null,
            ':operator_id'    => $data['operator_id'] ?? null,
            ':operator_note'  => $data['operator_note'] ?? null,
            ':model_version'  => $data['model_version'] ?? 'yolov8n-surface-v1'
        ]);

        $newId = (int)$this->db->lastInsertId();
        if (!empty($data['shift_session_id']) && $newId > 0) {
            try {
                $this->db->prepare('UPDATE inspections SET shift_session_id = :sid WHERE id = :id')
                    ->execute([':sid' => (int)$data['shift_session_id'], ':id' => $newId]);
            } catch (\Throwable $e) {
                // Cột shift_session_id có thể chưa migrate ở môi trường cũ
            }
        }

        return $newId;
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
    public function updatePendingSubmission(int $id, ?string $batchNo, string $originalImage, int $operatorId, ?string $note, ?string $rawSha256 = null): bool
    {
        $stmt = $this->db->prepare("
            UPDATE inspections
            SET batch_no = :batch_no,
                original_image = :original_image,
                raw_image_sha256 = COALESCE(:raw_sha256, raw_image_sha256),
                operator_id = :operator_id,
                operator_note = :operator_note,
                updated_at = NOW()
            WHERE id = :id
        ");
        return $stmt->execute([
            ':id'             => $id,
            ':batch_no'       => ($batchNo ?? '') !== '' ? $batchNo : null,
            ':original_image' => EvidenceStorage::extractRef($originalImage),
            ':raw_sha256'     => $rawSha256 !== null && $rawSha256 !== '' ? strtolower($rawSha256) : null,
            ':operator_id'    => $operatorId,
            ':operator_note'  => $note,
        ]);
    }

    public function updateQmsEvaluation(
        int $id,
        string $businessVerdict,
        ?int $standardId,
        ?string $violationSummary,
        bool $aiBypassed = false
    ): void {
        try {
            $stmt = $this->db->prepare("
                UPDATE inspections
                SET business_verdict = :verdict,
                    applied_standard_id = :std_id,
                    rule_violation_summary = :summary,
                    ai_bypassed = :bypassed,
                    updated_at = NOW()
                WHERE id = :id
            ");
            $stmt->execute([
                ':verdict'  => $businessVerdict,
                ':std_id'   => $standardId,
                ':summary'  => $violationSummary !== null ? mb_substr($violationSummary, 0, 500) : null,
                ':bypassed' => $aiBypassed ? 1 : 0,
                ':id'       => $id,
            ]);
        } catch (\Throwable $e) {
            // Tương thích ngược khi chạy trên schema tối giản
        }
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
                        INSERT INTO defect_catalog (code, display_name_vi, severity_level, recommended_action, description)
                        VALUES (:code, :name, :sev, :act, :desc)
                        ON DUPLICATE KEY UPDATE
                            display_name_vi = VALUES(display_name_vi),
                            recommended_action = COALESCE(NULLIF(recommended_action, ''), VALUES(recommended_action))
                    ");
                    $insDefect = $this->db->prepare("
                        INSERT INTO inspection_defects
                        (inspection_id, defect_code, confidence, bbox_x1, bbox_y1, bbox_x2, bbox_y2, area_px, severity)
                        VALUES
                        (:inspection_id, :defect_code, :confidence, :x1, :y1, :x2, :y2, :area_px, :severity)
                    ");
                    foreach ($defectsList as $d) {
                        $box = $d['box'] ?? [];
                        $defectCode = substr(trim((string)($d['defect_type'] ?? 'unknown')), 0, 64) ?: 'unknown';
                        $meta = DefectTranslator::getMetadata($defectCode);
                        $ensureCatalog->execute([
                            ':code' => $defectCode,
                            ':name' => $meta['vi'],
                            ':sev'  => $meta['severity'],
                            ':act'  => $meta['action'],
                            ':desc' => $meta['desc'],
                        ]);
                        $conf = (float)($d['confidence'] ?? 0);
                        $severity = $conf >= 0.85 ? 'HIGH' : ($conf >= 0.65 ? 'MEDIUM' : 'LOW');
                        $x1 = (int)($box['x1'] ?? 0);
                        $y1 = (int)($box['y1'] ?? 0);
                        $x2 = (int)($box['x2'] ?? 0);
                        $y2 = (int)($box['y2'] ?? 0);
                        $areaPx = max(0, ($x2 - $x1) * ($y2 - $y1));
                        $insDefect->execute([
                            ':inspection_id' => $id,
                            ':defect_code'   => $defectCode,
                            ':confidence'    => $conf,
                            ':x1'            => $x1,
                            ':y1'            => $y1,
                            ':x2'            => $x2,
                            ':y2'            => $y2,
                            ':area_px'       => $areaPx,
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
                SUM(CASE WHEN final_status = 'PENDING' THEN 1 ELSE 0 END) AS pending_count,
                SUM(CASE WHEN final_status = 'DEFECT' AND reviewed_by IS NULL AND confidence_score IS NOT NULL AND confidence_score > 0 AND confidence_score < 0.65 THEN 1 ELSE 0 END) AS uncertain_count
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
            'total'           => $total,
            'ok_count'        => $ok,
            'defect_count'    => (int)($res['defect_count'] ?? 0),
            'pending_count'   => (int)($res['pending_count'] ?? 0),
            'uncertain_count' => (int)($res['uncertain_count'] ?? 0),
            'pass_rate'       => $total > 0 ? round(($ok / $total) * 100, 1) : 0.0,
            'avg_latency_ms'  => $avgLatency,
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

    /**
     * Tính Bản đồ nhiệt vị trí khuyết tật 2D (Spatial Defect Heatmap cols x rows) toàn hệ thống hoặc theo từng Lô (batch_no)
     */
    public function getSpatialDefectHeatmap(int $cols = 8, int $rows = 6, ?string $batchNo = null): array
    {
        $cols = max(2, min(16, $cols));
        $rows = max(2, min(16, $rows));
        $cleanBatch = ($batchNo !== null && trim($batchNo) !== '') ? trim($batchNo) : null;
        $grid = array_fill(0, $rows, array_fill(0, $cols, 0));
        $totalBoxes = 0;
        $publicRoot = realpath(__DIR__ . '/../../public') ?: (__DIR__ . '/../../public');
        $dimCache = [];

        $resolveDims = static function (string $relPath) use (&$dimCache): array {
            if (isset($dimCache[$relPath])) {
                return $dimCache[$relPath];
            }
            $dims = [640, 640];
            $full = EvidenceStorage::resolvePhysicalPath($relPath);
            if ($full !== null && is_file($full)) {
                $info = @getimagesize($full);
                if (is_array($info) && !empty($info[0]) && !empty($info[1])) {
                    $dims = [(int)$info[0], (int)$info[1]];
                }
            }
            $dimCache[$relPath] = $dims;
            return $dims;
        };

        try {
            $sql = "
                SELECT d.bbox_x1, d.bbox_y1, d.bbox_x2, d.bbox_y2, i.original_image
                FROM inspection_defects d
                INNER JOIN inspections i ON i.id = d.inspection_id
                WHERE d.is_false_positive = 0 AND i.final_status = 'DEFECT'
            ";
            $params = [];
            if ($cleanBatch !== null) {
                $sql .= " AND i.batch_no = :batch_no";
                $params[':batch_no'] = $cleanBatch;
            }
            $sql .= " ORDER BY d.id DESC LIMIT 500";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $rowsData = $stmt->fetchAll();
            foreach ($rowsData as $r) {
                [$w, $h] = $resolveDims((string)($r['original_image'] ?? ''));
                $cx = (((float)$r['bbox_x1'] + (float)$r['bbox_x2']) * 0.5) / max(1, $w);
                $cy = (((float)$r['bbox_y1'] + (float)$r['bbox_y2']) * 0.5) / max(1, $h);
                $cIdx = max(0, min($cols - 1, (int)floor(max(0.0, min(0.9999, $cx)) * $cols)));
                $rIdx = max(0, min($rows - 1, (int)floor(max(0.0, min(0.9999, $cy)) * $rows)));
                $grid[$rIdx][$cIdx]++;
                $totalBoxes++;
            }
        } catch (\Throwable $e) {
            // Fallback đọc từ JSON defect_details nếu chưa có bảng inspection_defects
        }

        if ($totalBoxes === 0) {
            try {
                $sql = "
                    SELECT original_image, defect_details
                    FROM inspections
                    WHERE final_status = 'DEFECT' AND defect_details IS NOT NULL
                ";
                $params = [];
                if ($cleanBatch !== null) {
                    $sql .= " AND batch_no = :batch_no";
                    $params[':batch_no'] = $cleanBatch;
                }
                $sql .= " ORDER BY id DESC LIMIT 300";
                $stmt = $this->db->prepare($sql);
                $stmt->execute($params);
                foreach ($stmt->fetchAll() as $r) {
                    $list = json_decode((string)$r['defect_details'], true);
                    if (!is_array($list)) {
                        continue;
                    }
                    [$w, $h] = $resolveDims((string)($r['original_image'] ?? ''));
                    foreach ($list as $d) {
                        $b = $d['box'] ?? null;
                        if (!is_array($b)) {
                            continue;
                        }
                        $cx = (((float)($b['x1'] ?? 0) + (float)($b['x2'] ?? 0)) * 0.5) / max(1, $w);
                        $cy = (((float)($b['y1'] ?? 0) + (float)($b['y2'] ?? 0)) * 0.5) / max(1, $h);
                        $cIdx = max(0, min($cols - 1, (int)floor(max(0.0, min(0.9999, $cx)) * $cols)));
                        $rIdx = max(0, min($rows - 1, (int)floor(max(0.0, min(0.9999, $cy)) * $rows)));
                        $grid[$rIdx][$cIdx]++;
                        $totalBoxes++;
                    }
                }
            } catch (\Throwable $e2) {
                // Ignore
            }
        }

        $maxCell = 0;
        $hotR = 0;
        $hotC = 0;
        for ($r = 0; $r < $rows; $r++) {
            for ($c = 0; $c < $cols; $c++) {
                if ($grid[$r][$c] > $maxCell) {
                    $maxCell = $grid[$r][$c];
                    $hotR = $r;
                    $hotC = $c;
                }
            }
        }

        $xZone = $hotC < ($cols / 3) ? 'Mép trái' : ($hotC >= (2 * $cols / 3) ? 'Mép phải' : 'Tâm ngang');
        $yZone = $hotR < ($rows / 3) ? 'Đầu tấm' : ($hotR >= (2 * $rows / 3) ? 'Cuối tấm' : 'Giữa tấm');

        return [
            'batch_no'      => $cleanBatch ?? 'ALL',
            'cols'          => $cols,
            'rows'          => $rows,
            'grid'          => $grid,
            'max_cell'      => $maxCell,
            'total_boxes'   => $totalBoxes,
            'hotspot_cell'  => ['row' => $hotR, 'col' => $hotC],
            'hotspot_label' => $maxCell > 0 ? "{$yZone} · {$xZone} (Ô [" . ($hotR + 1) . "," . ($hotC + 1) . "])" : 'Chưa có điểm nóng',
        ];
    }
}
