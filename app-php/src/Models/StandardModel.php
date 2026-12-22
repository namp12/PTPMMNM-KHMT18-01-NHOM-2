<?php

namespace App\Models;

use App\Config\Database;
use PDO;

class StandardModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function getAll(): array
    {
        $stmt = $this->db->query("
            SELECT s.*,
                   c.full_name AS creator_name,
                   a.full_name AS approver_name
            FROM inspection_standards s
            LEFT JOIN users c ON c.id = s.created_by
            LEFT JOIN users a ON a.id = s.approved_by
            ORDER BY FIELD(s.status, 'ACTIVE', 'DRAFT', 'RETIRED'), s.updated_at DESC
        ");
        $standards = $stmt->fetchAll();
        foreach ($standards as &$std) {
            $std['rules'] = $this->getRules((int)$std['id']);
        }
        unset($std);
        return $standards;
    }

    public function getById(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM inspection_standards WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['rules'] = $this->getRules((int)$row['id']);
        return $row;
    }

    public function getRules(int $standardId): array
    {
        $stmt = $this->db->prepare("
            SELECT r.*, dc.display_name_vi
            FROM inspection_standard_rules r
            LEFT JOIN defect_catalog dc ON dc.code = r.defect_code
            WHERE r.standard_id = :sid
            ORDER BY FIELD(r.severity, 'CRITICAL', 'HIGH', 'MEDIUM', 'LOW'), r.defect_code ASC
        ");
        $stmt->execute([':sid' => $standardId]);
        return $stmt->fetchAll();
    }

    /**
     * Xác định Tiêu chuẩn kiểm tra đang ACTIVE phù hợp nhất cho Lô hoặc Mã sản phẩm.
     */
    public function resolveActiveStandard(string $productCode, ?string $batchNo = null): ?array
    {
        try {
            if ($batchNo !== null && trim($batchNo) !== '') {
                $bStmt = $this->db->prepare("
                    SELECT s.*
                    FROM production_batches pb
                    INNER JOIN inspection_standards s ON s.id = pb.standard_id
                    WHERE pb.batch_no = :bno AND s.status = 'ACTIVE'
                    LIMIT 1
                ");
                $bStmt->execute([':bno' => trim($batchNo)]);
                $bStd = $bStmt->fetch();
                if ($bStd) {
                    $bStd['rules'] = $this->getRules((int)$bStd['id']);
                    return $bStd;
                }
            }

            $actives = $this->db->query("
                SELECT * FROM inspection_standards
                WHERE status = 'ACTIVE'
                  AND (effective_to IS NULL OR effective_to >= NOW())
                ORDER BY CHAR_LENGTH(product_pattern) DESC, approved_at DESC, id DESC
            ")->fetchAll();

            foreach ($actives as $cand) {
                $pattern = trim((string)($cand['product_pattern'] ?? '*'));
                if ($pattern === '*' || $pattern === '%') {
                    $cand['rules'] = $this->getRules((int)$cand['id']);
                    return $cand;
                }
                $regex = '/^' . str_replace(['\*', '\%'], '.*', preg_quote($pattern, '/')) . '$/i';
                if (preg_match($regex, $productCode)) {
                    $cand['rules'] = $this->getRules((int)$cand['id']);
                    return $cand;
                }
            }
        } catch (\Throwable $e) {
            return null;
        }
        return null;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO inspection_standards
            (standard_code, title, product_pattern, version, status, sampling_mode, max_defect_count, max_defect_area_pct, min_review_confidence, auto_pass_confidence, hold_defect_rate_pct, visual_guide_notes, created_by)
            VALUES
            (:code, :title, :pattern, :version, 'DRAFT', :sampling, :max_cnt, :max_area, :min_conf, :auto_conf, :hold_pct, :notes, :uid)
        ");
        $stmt->execute([
            ':code'      => strtoupper(trim((string)$data['standard_code'])),
            ':title'     => trim((string)$data['title']),
            ':pattern'   => trim((string)($data['product_pattern'] ?: '*')),
            ':version'   => trim((string)($data['version'] ?: '1.0')),
            ':sampling'  => in_array($data['sampling_mode'] ?? '', ['INLINE_100', 'AQL_LOT', 'TIGHTENED_100'], true) ? $data['sampling_mode'] : 'INLINE_100',
            ':max_cnt'   => max(0, (int)($data['max_defect_count'] ?? 0)),
            ':max_area'  => max(0.0, (float)($data['max_defect_area_pct'] ?? 2.5)),
            ':min_conf'  => max(0.05, min(0.99, (float)($data['min_review_confidence'] ?? 0.50))),
            ':auto_conf' => max(0.10, min(0.99, (float)($data['auto_pass_confidence'] ?? 0.85))),
            ':hold_pct'  => max(0.1, min(100.0, (float)($data['hold_defect_rate_pct'] ?? 10.0))),
            ':notes'     => trim((string)($data['visual_guide_notes'] ?? '')) ?: null,
            ':uid'       => (int)$data['created_by'],
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function addRule(int $standardId, array $rule): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO inspection_standard_rules
            (standard_id, defect_code, severity, max_allowed_count, max_single_area_pct, forbidden_zone, min_confidence, violation_action, visual_limit_note)
            VALUES
            (:sid, :code, :sev, :max_cnt, :max_area, :zone, :min_conf, :act, :note)
        ");
        $stmt->execute([
            ':sid'      => $standardId,
            ':code'     => trim((string)($rule['defect_code'] ?: '*')),
            ':sev'      => in_array($rule['severity'] ?? '', ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'], true) ? $rule['severity'] : 'HIGH',
            ':max_cnt'  => max(0, (int)($rule['max_allowed_count'] ?? 0)),
            ':max_area' => max(0.0, (float)($rule['max_single_area_pct'] ?? 2.0)),
            ':zone'     => in_array($rule['forbidden_zone'] ?? '', ['NONE', 'BORDER', 'CENTER', 'LEFT', 'RIGHT', 'ANY'], true) ? $rule['forbidden_zone'] : 'NONE',
            ':min_conf' => max(0.05, min(0.99, (float)($rule['min_confidence'] ?? 0.45))),
            ':act'      => in_array($rule['violation_action'] ?? '', ['QC_REVIEW', 'HOLD_BATCH', 'OPEN_NCR', 'SCRAP'], true) ? $rule['violation_action'] : 'QC_REVIEW',
            ':note'     => trim((string)($rule['visual_limit_note'] ?? '')) ?: null,
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function deleteRule(int $ruleId): bool
    {
        $stmt = $this->db->prepare("DELETE FROM inspection_standard_rules WHERE id = :id");
        return $stmt->execute([':id' => $ruleId]);
    }

    public function updateStatus(int $id, string $status, ?int $approverId = null): bool
    {
        if (!in_array($status, ['DRAFT', 'ACTIVE', 'RETIRED'], true)) {
            return false;
        }
        $stmt = $this->db->prepare("
            UPDATE inspection_standards
            SET status = :st,
                approved_by = CASE WHEN :st2 = 'ACTIVE' THEN :uid ELSE approved_by END,
                approved_at = CASE WHEN :st3 = 'ACTIVE' THEN NOW() ELSE approved_at END,
                effective_to = CASE WHEN :st4 = 'RETIRED' THEN NOW() ELSE effective_to END,
                updated_at = NOW()
            WHERE id = :id
        ");
        return $stmt->execute([
            ':st'  => $status,
            ':st2' => $status,
            ':st3' => $status,
            ':st4' => $status,
            ':uid' => $approverId,
            ':id'  => $id,
        ]);
    }

    public function tightenSamplingMode(int $id): void
    {
        $this->db->prepare("
            UPDATE inspection_standards
            SET sampling_mode = 'TIGHTENED_100', updated_at = NOW()
            WHERE id = :id AND sampling_mode = 'AQL_LOT'
        ")->execute([':id' => $id]);
    }
}
