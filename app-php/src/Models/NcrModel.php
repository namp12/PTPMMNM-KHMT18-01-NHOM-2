<?php

namespace App\Models;

use App\Config\Database;
use PDO;

class NcrModel
{
    private PDO $db;

    public const STATUSES = [
        'OPEN',
        'UNDER_REVIEW',
        'CONTAINED',
        'ROOT_CAUSE_ANALYSIS',
        'CORRECTIVE_ACTION',
        'VERIFICATION',
        'CLOSED',
    ];

    public const DISPOSITIONS = [
        'PENDING',
        'QUARANTINE',
        'REWORK',
        'SCRAP',
        'USE_AS_IS',
        'RETURN_TO_VENDOR',
        'REINSPECT',
    ];

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function getAll(?string $status = null, int $limit = 100): array
    {
        $sql = 'SELECT n.*,
                       u.full_name AS owner_name,
                       r.full_name AS reporter_name,
                       c.full_name AS closer_name,
                       rw.final_status AS rework_final_status,
                       rw.business_verdict AS rework_verdict
                FROM nonconformances n
                LEFT JOIN users u ON u.id = n.owner_id
                LEFT JOIN users r ON r.id = n.reported_by
                LEFT JOIN users c ON c.id = n.closed_by
                LEFT JOIN inspections rw ON rw.id = n.rework_inspection_id';
        $params = [];
        if ($status !== null && in_array($status, self::STATUSES, true)) {
            $sql .= ' WHERE n.status = :status';
            $params[':status'] = $status;
        }
        $sql .= ' ORDER BY FIELD(n.severity, "CRITICAL", "HIGH", "MEDIUM", "LOW"), n.updated_at DESC LIMIT :limit';
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', max(1, min(500, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getById(int $id): ?array
    {
        $stmt = $this->db->prepare('
            SELECT n.*, rw.final_status AS rework_final_status, rw.business_verdict AS rework_verdict
            FROM nonconformances n
            LEFT JOIN inspections rw ON rw.id = n.rework_inspection_id
            WHERE n.id = :id LIMIT 1
        ');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $ncrNo = 'NCR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $disposition = in_array($data['disposition'] ?? '', self::DISPOSITIONS, true) ? $data['disposition'] : 'PENDING';
        $stmt = $this->db->prepare(
            'INSERT INTO nonconformances
             (ncr_no, inspection_id, batch_no, product_code, production_line, process_stage, title, defect_code, violated_standard_code, severity, description, containment_action, preliminary_cause, disposition, quarantine_location, reported_by, owner_id, due_date)
             VALUES (:ncr_no, :inspection_id, :batch_no, :product_code, :line, :stage, :title, :defect_code, :std_code, :severity, :description, :containment, :prelim, :disposition, :quarantine, :reported_by, :owner_id, :due_date)'
        );
        $stmt->execute([
            ':ncr_no'        => $ncrNo,
            ':inspection_id' => !empty($data['inspection_id']) ? (int)$data['inspection_id'] : null,
            ':batch_no'      => ($data['batch_no'] ?? '') !== '' ? $data['batch_no'] : null,
            ':product_code'  => ($data['product_code'] ?? '') !== '' ? $data['product_code'] : null,
            ':line'          => ($data['production_line'] ?? '') !== '' ? $data['production_line'] : null,
            ':stage'         => ($data['process_stage'] ?? '') !== '' ? $data['process_stage'] : 'FINAL_QC',
            ':title'         => $data['title'],
            ':defect_code'   => ($data['defect_code'] ?? '') !== '' ? $data['defect_code'] : null,
            ':std_code'      => ($data['violated_standard_code'] ?? '') !== '' ? $data['violated_standard_code'] : null,
            ':severity'      => $data['severity'],
            ':description'   => $data['description'],
            ':containment'   => ($data['containment_action'] ?? '') !== '' ? $data['containment_action'] : null,
            ':prelim'        => ($data['preliminary_cause'] ?? '') !== '' ? $data['preliminary_cause'] : null,
            ':disposition'   => $disposition,
            ':quarantine'    => ($data['quarantine_location'] ?? '') !== '' ? $data['quarantine_location'] : null,
            ':reported_by'   => (int)$data['reported_by'],
            ':owner_id'      => !empty($data['owner_id']) ? (int)$data['owner_id'] : null,
            ':due_date'      => ($data['due_date'] ?? '') !== '' ? $data['due_date'] : null,
        ]);
        $id = (int)$this->db->lastInsertId();
        $this->logHistory($id, 'NCR_CREATED', null, 'OPEN', (int)$data['reported_by'], 'Mở hồ sơ không phù hợp.');
        return $id;
    }

    public function updateStatus(int $id, string $status, int $userId, ?string $note = null): bool
    {
        if ($status === 'CLOSED' || !in_array($status, self::STATUSES, true)) {
            return false;
        }
        $current = $this->getById($id);
        if (!$current) {
            return false;
        }
        $stmt = $this->db->prepare("UPDATE nonconformances SET status = :status, updated_at = NOW() WHERE id = :id");
        $ok = $stmt->execute([':status' => $status, ':id' => $id]);
        if ($ok) {
            $this->logHistory($id, 'NCR_STATUS_UPDATED', (string)$current['status'], $status, $userId, $note ?: 'Cập nhật trạng thái NCR.');
        }
        return $ok;
    }

    public function updateMrbAndRca(int $id, array $data, int $userId): bool
    {
        $cur = $this->getById($id);
        if (!$cur || $cur['status'] === 'CLOSED') {
            return false;
        }
        $disp = in_array($data['disposition'] ?? '', self::DISPOSITIONS, true) ? $data['disposition'] : $cur['disposition'];
        $stmt = $this->db->prepare("
            UPDATE nonconformances
            SET disposition = :disp,
                quarantine_location = :qloc,
                containment_action = :contain,
                preliminary_cause = :prelim,
                root_cause = :rcause,
                mrb_decided_by = :uid,
                mrb_decided_at = NOW(),
                updated_at = NOW()
            WHERE id = :id
        ");
        $ok = $stmt->execute([
            ':disp'    => $disp,
            ':qloc'    => trim((string)($data['quarantine_location'] ?? '')) ?: null,
            ':contain' => trim((string)($data['containment_action'] ?? '')) ?: null,
            ':prelim'  => trim((string)($data['preliminary_cause'] ?? '')) ?: null,
            ':rcause'  => trim((string)($data['root_cause'] ?? '')) ?: null,
            ':uid'     => $userId,
            ':id'      => $id,
        ]);
        if ($ok) {
            $this->logHistory($id, 'MRB_RCA_UPDATED', (string)$cur['status'], (string)$cur['status'], $userId, "Cập nhật MRB ({$disp}) & Phân tích nguyên nhân gốc.");
        }
        return $ok;
    }

    /**
     * Kiểm tra điều kiện nghiệp vụ trước khi đóng NCR (Rework Loop & CAPA hoàn tất)
     */
    public function validateClosureEligibility(int $id): ?string
    {
        $ncr = $this->getById($id);
        if (!$ncr) {
            return 'Không tìm thấy hồ sơ NCR.';
        }
        if ($ncr['status'] === 'CLOSED') {
            return 'Hồ sơ NCR này đã được đóng trước đó.';
        }
        if ($ncr['disposition'] === 'REWORK') {
            if (empty($ncr['rework_inspection_id']) || ($ncr['rework_final_status'] ?? '') !== 'OK') {
                return 'NCR có hướng xử lý REWORK: bắt buộc phải thực hiện Kiểm định lại sau Rework và đạt chuẩn (PASS_AFTER_REWORK) trước khi đóng!';
            }
        }
        $openActionsStmt = $this->db->prepare("SELECT COUNT(*) FROM ncr_actions WHERE ncr_id = :id AND status IN ('OPEN', 'IN_PROGRESS')");
        $openActionsStmt->execute([':id' => $id]);
        $openCnt = (int)$openActionsStmt->fetchColumn();
        if ($openCnt > 0) {
            return "Còn {$openCnt} hành động CAPA chưa hoàn tất (OPEN / IN_PROGRESS) — vui lòng hoàn tất trước khi đóng NCR.";
        }
        return null;
    }

    public function closeWithApproval(int $id, int $userId, string $meaning, string $comment): bool
    {
        try {
            $this->db->beginTransaction();
            $current = $this->db->prepare('SELECT status FROM nonconformances WHERE id = :id FOR UPDATE');
            $current->execute([':id' => $id]);
            $previousStatus = $current->fetchColumn();
            if ($previousStatus === false || $previousStatus === 'CLOSED') {
                $this->db->rollBack();
                return false;
            }
            $stmt = $this->db->prepare(
                "UPDATE nonconformances SET status = 'CLOSED', closed_by = :user_id, closed_at = NOW(), updated_at = NOW() WHERE id = :id"
            );
            $stmt->execute([':user_id' => $userId, ':id' => $id]);
            if ($stmt->rowCount() < 1) {
                $this->db->rollBack();
                return false;
            }
            $this->logHistory($id, 'NCR_CLOSED', (string)$previousStatus, 'CLOSED', $userId, $comment);
            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return false;
        }
    }

    public function addAction(int $ncrId, array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO ncr_actions (ncr_id, action_type, description, owner_id, due_date, created_by)
             VALUES (:ncr_id, :action_type, :description, :owner_id, :due_date, :created_by)'
        );
        $stmt->execute([
            ':ncr_id'     => $ncrId,
            ':action_type'=> $data['action_type'],
            ':description'=> $data['description'],
            ':owner_id'   => !empty($data['owner_id']) ? (int)$data['owner_id'] : null,
            ':due_date'   => ($data['due_date'] ?? '') !== '' ? $data['due_date'] : null,
            ':created_by' => (int)$data['created_by'],
        ]);
        $id = (int)$this->db->lastInsertId();
        $this->logHistory($ncrId, 'NCR_ACTION_CREATED', null, null, (int)$data['created_by'], $data['action_type'] . ': ' . $data['description']);
        return $id;
    }

    public function updateActionStatus(int $actionId, string $status, int $userId): bool
    {
        if (!in_array($status, ['OPEN', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED'], true)) {
            return false;
        }
        $stmt = $this->db->prepare("
            UPDATE ncr_actions
            SET status = :st,
                completed_at = CASE WHEN :st2 = 'COMPLETED' THEN NOW() ELSE completed_at END,
                updated_at = NOW()
            WHERE id = :id
        ");
        return $stmt->execute([':st' => $status, ':st2' => $status, ':id' => $actionId]);
    }

    public function getActions(int $ncrId): array
    {
        $stmt = $this->db->prepare('SELECT a.*, u.full_name AS owner_name FROM ncr_actions a LEFT JOIN users u ON u.id = a.owner_id WHERE a.ncr_id = :id ORDER BY a.created_at DESC');
        $stmt->execute([':id' => $ncrId]);
        return $stmt->fetchAll();
    }

    private function logHistory(int $ncrId, string $action, ?string $previousStatus, ?string $newStatus, ?int $userId, string $reason): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO ncr_history (ncr_id, action, previous_status, new_status, changed_by, reason)
             VALUES (:ncr_id, :action, :previous_status, :new_status, :changed_by, :reason)'
        );
        $stmt->execute([
            ':ncr_id'          => $ncrId,
            ':action'          => $action,
            ':previous_status' => $previousStatus,
            ':new_status'      => $newStatus,
            ':changed_by'      => $userId,
            ':reason'          => $reason,
        ]);
    }
}
