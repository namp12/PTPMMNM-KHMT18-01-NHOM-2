<?php

namespace App\Models;

use App\Config\Database;
use PDO;

class NcrModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function getAll(?string $status = null, int $limit = 100): array
    {
        $sql = 'SELECT n.*, u.full_name AS owner_name, r.full_name AS reporter_name
                FROM nonconformances n
                LEFT JOIN users u ON u.id = n.owner_id
                LEFT JOIN users r ON r.id = n.reported_by';
        $params = [];
        if ($status !== null && in_array($status, ['OPEN', 'UNDER_REVIEW', 'CONTAINED', 'ROOT_CAUSE_ANALYSIS', 'CORRECTIVE_ACTION', 'VERIFICATION', 'CLOSED'], true)) {
            $sql .= ' WHERE n.status = :status';
            $params[':status'] = $status;
        }
        $sql .= ' ORDER BY n.updated_at DESC LIMIT :limit';
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) $stmt->bindValue($key, $value);
        $stmt->bindValue(':limit', max(1, min(500, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function create(array $data): int
    {
        $ncrNo = 'NCR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $stmt = $this->db->prepare(
            'INSERT INTO nonconformances
             (ncr_no, inspection_id, batch_no, product_code, title, defect_code, severity, description, disposition, reported_by, owner_id, due_date)
             VALUES (:ncr_no, :inspection_id, :batch_no, :product_code, :title, :defect_code, :severity, :description, :disposition, :reported_by, :owner_id, :due_date)'
        );
        $stmt->execute([
            ':ncr_no' => $ncrNo,
            ':inspection_id' => $data['inspection_id'] ?: null,
            ':batch_no' => $data['batch_no'] ?: null,
            ':product_code' => $data['product_code'] ?: null,
            ':title' => $data['title'],
            ':defect_code' => $data['defect_code'] ?: null,
            ':severity' => $data['severity'],
            ':description' => $data['description'],
            ':disposition' => $data['disposition'],
            ':reported_by' => $data['reported_by'],
            ':owner_id' => $data['owner_id'] ?: null,
            ':due_date' => $data['due_date'] ?: null,
        ]);
        $id = (int)$this->db->lastInsertId();
        $this->logHistory($id, 'NCR_CREATED', null, 'OPEN', (int)$data['reported_by'], 'Mở hồ sơ không phù hợp.');
        return $id;
    }

    public function updateStatus(int $id, string $status, int $userId, ?string $note = null): bool
    {
        $allowed = ['OPEN', 'UNDER_REVIEW', 'CONTAINED', 'ROOT_CAUSE_ANALYSIS', 'CORRECTIVE_ACTION', 'VERIFICATION', 'CLOSED'];
        if ($status === 'CLOSED' || !in_array($status, $allowed, true)) return false;
        $currentStmt = $this->db->prepare('SELECT status FROM nonconformances WHERE id = :id LIMIT 1');
        $currentStmt->execute([':id' => $id]);
        $previousStatus = $currentStmt->fetchColumn();
        if ($previousStatus === false) return false;
        $stmt = $this->db->prepare(
            "UPDATE nonconformances SET status = :status, closed_by = CASE WHEN :status2 = 'CLOSED' THEN :user_id ELSE closed_by END,
             closed_at = CASE WHEN :status3 = 'CLOSED' THEN NOW() ELSE closed_at END, updated_at = NOW() WHERE id = :id"
        );
        $ok = $stmt->execute([':status' => $status, ':status2' => $status, ':status3' => $status, ':user_id' => $userId, ':id' => $id]);
        if ($ok) {
            $this->logHistory($id, 'NCR_STATUS_UPDATED', (string)$previousStatus, $status, $userId, $note ?: 'Cập nhật trạng thái NCR.');
        }
        return $ok;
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
            $approval = $this->db->prepare(
                "INSERT INTO qms_approvals (entity_type, entity_id, approval_type, decision, meaning_of_signature, comment, approved_by)
                 VALUES ('NCR', :entity_id, 'NCR_CLOSURE', 'APPROVED', :meaning, :comment, :approved_by)"
            );
            $approval->execute([
                ':entity_id' => $id,
                ':meaning' => $meaning,
                ':comment' => $comment,
                ':approved_by' => $userId,
            ]);
            $this->logHistory($id, 'NCR_CLOSED', (string)$previousStatus, 'CLOSED', $userId, $comment);
            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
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
            ':ncr_id' => $ncrId,
            ':action_type' => $data['action_type'],
            ':description' => $data['description'],
            ':owner_id' => $data['owner_id'] ?: null,
            ':due_date' => $data['due_date'] ?: null,
            ':created_by' => $data['created_by'],
        ]);
        $id = (int)$this->db->lastInsertId();
        $this->logHistory($ncrId, 'NCR_ACTION_CREATED', null, null, (int)$data['created_by'], $data['action_type'] . ': ' . $data['description']);
        return $id;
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
            ':ncr_id' => $ncrId,
            ':action' => $action,
            ':previous_status' => $previousStatus,
            ':new_status' => $newStatus,
            ':changed_by' => $userId,
            ':reason' => $reason,
        ]);
    }
}