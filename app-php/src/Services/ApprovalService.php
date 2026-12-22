<?php

namespace App\Services;

use App\Config\Database;
use PDO;

class ApprovalService
{
    public const ROLE_LEVELS = [
        'qc_operator' => 1,
        'qc_lead'     => 2,
        'qa_manager'  => 3,
        'admin'       => 4,
    ];

    public static function hasMinRole(array $user, string $minRole): bool
    {
        $userRole = (string)($user['role'] ?? 'qc_operator');
        $uLvl = self::ROLE_LEVELS[$userRole] ?? 0;
        $reqLvl = self::ROLE_LEVELS[$minRole] ?? 99;
        return $uLvl >= $reqLvl;
    }

    public static function roleToApprovalLevel(string $role): string
    {
        return match ($role) {
            'qa_manager' => 'QA_MANAGER',
            'admin'      => 'ADMIN',
            'qc_lead'    => 'QC_LEAD',
            default      => 'QC_OPERATOR',
        };
    }

    /**
     * Xác thực lại mật khẩu hiện tại của người phê duyệt (E-Signature Re-Authentication).
     */
    public static function verifyPasswordReauth(int $userId, string $plainPassword): bool
    {
        if ($userId <= 0 || $plainPassword === '') {
            return false;
        }
        $db = Database::getConnection();
        $stmt = $db->prepare('SELECT password_hash FROM users WHERE id = :id AND is_active = 1 LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $hash = $stmt->fetchColumn();
        if (!is_string($hash) || $hash === '') {
            return false;
        }
        return password_verify($plainPassword, $hash);
    }

    /**
     * Ghi nhận chữ ký điện tử phê duyệt QMS bất biến có chuỗi băm SHA-256 (Hash Chain).
     *
     * @param array{
     *   user: array,
     *   min_role: string,
     *   entity_type: string,
     *   entity_id: int,
     *   approval_type: string,
     *   decision?: string,
     *   meaning_of_signature: string,
     *   comment: string,
     *   password?: string,
     *   require_password?: bool
     * } $params
     * @return array{success: bool, id?: int, signature_hash?: string, error?: string}
     */
    public static function recordSignedApproval(array $params): array
    {
        $user = $params['user'] ?? [];
        $userId = (int)($user['id'] ?? 0);
        $minRole = (string)($params['min_role'] ?? 'qc_lead');

        if ($userId <= 0 || !self::hasMinRole($user, $minRole)) {
            return ['success' => false, 'error' => "Thao tác này yêu cầu quyền tối thiểu: {$minRole}."];
        }

        $meaning = trim((string)($params['meaning_of_signature'] ?? ''));
        $comment = trim((string)($params['comment'] ?? ''));
        if ($meaning === '' || $comment === '') {
            return ['success' => false, 'error' => 'Vui lòng nhập đầy đủ Ý nghĩa chữ ký (Meaning of Signature) và Nhận xét phê duyệt.'];
        }

        $requirePassword = (bool)($params['require_password'] ?? true);
        if ($requirePassword) {
            $pw = (string)($params['password'] ?? '');
            if (!self::verifyPasswordReauth($userId, $pw)) {
                SecurityHelper::logSecurityEvent('ESIGN_AUTH_FAILED', "user_id={$userId} entity=" . ($params['entity_type'] ?? ''));
                return ['success' => false, 'error' => 'Xác thực chữ ký điện tử (E-Signature) thất bại: Mật khẩu xác nhận không đúng.'];
            }
        }

        $db = Database::getConnection();
        $ownTx = !$db->inTransaction();
        try {
            if ($ownTx) {
                $db->beginTransaction();
            }

            $prevStmt = $db->query('SELECT signature_hash FROM qms_approvals WHERE signature_hash IS NOT NULL ORDER BY id DESC LIMIT 1');
            $prevHash = $prevStmt ? ($prevStmt->fetchColumn() ?: 'GENESIS_QMS_APPROVAL_CHAIN_2026') : 'GENESIS_QMS_APPROVAL_CHAIN_2026';

            $entityType = strtoupper(trim((string)$params['entity_type']));
            $entityId = (int)$params['entity_id'];
            $approvalType = strtoupper(trim((string)$params['approval_type']));
            $rawDec = strtoupper(trim((string)($params['decision'] ?? 'APPROVED')));
            $decision = in_array($rawDec, ['APPROVED', 'REJECTED'], true) ? $rawDec : 'APPROVED';
            $level = self::roleToApprovalLevel((string)($user['role'] ?? 'qc_lead'));
            $ip = SecurityHelper::getClientIp();
            $ts = gmdate('Y-m-d\TH:i:s\Z');

            $payload = implode('|', [
                $prevHash,
                $entityType,
                (string)$entityId,
                $approvalType,
                $level,
                $decision,
                (string)$userId,
                $meaning,
                $comment,
                $ip,
                $ts,
            ]);
            $sigHash = hash('sha256', $payload);

            $ins = $db->prepare("
                INSERT INTO qms_approvals
                (entity_type, entity_id, approval_type, approval_level, decision, meaning_of_signature, comment, approved_by, ip_address, prev_hash, signature_hash)
                VALUES
                (:etype, :eid, :atype, :alevel, :dec, :meaning, :comment, :uid, :ip, :prev, :sig)
            ");
            $ins->execute([
                ':etype'   => $entityType,
                ':eid'     => $entityId,
                ':atype'   => $approvalType,
                ':alevel'  => $level,
                ':dec'     => $decision,
                ':meaning' => mb_substr($meaning, 0, 255),
                ':comment' => mb_substr($comment, 0, 2000),
                ':uid'     => $userId,
                ':ip'      => mb_substr($ip, 0, 64),
                ':prev'    => $prevHash,
                ':sig'     => $sigHash,
            ]);
            $id = (int)$db->lastInsertId();

            if ($ownTx) {
                $db->commit();
            }

            SecurityHelper::logSecurityEvent('ESIGN_RECORDED', "{$entityType}#{$entityId} {$approvalType} hash=" . substr($sigHash, 0, 12));
            return ['success' => true, 'id' => $id, 'signature_hash' => $sigHash];
        } catch (\Throwable $e) {
            if ($ownTx && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[ApprovalService] ' . $e->getMessage());
            return ['success' => false, 'error' => 'Không thể lưu chữ ký phê duyệt QMS.'];
        }
    }

    public static function getApprovalsForEntity(string $entityType, int $entityId): array
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("
                SELECT a.*, u.full_name AS approver_name, u.role AS approver_role
                FROM qms_approvals a
                LEFT JOIN users u ON u.id = a.approved_by
                WHERE a.entity_type = :etype AND a.entity_id = :eid
                ORDER BY a.approved_at DESC, a.id DESC
            ");
            $stmt->execute([':etype' => strtoupper($entityType), ':eid' => $entityId]);
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }
}
