<?php

namespace App\Services;

use App\Config\Database;
use PDO;

class OcapService
{
    /**
     * Đánh giá các luật OCAP (Out-of-Control Action Plan) & Anti-Bypass ngay sau mỗi ca kiểm định.
     */
    public static function evaluateAfterInspection(int $inspectionId, ?string $batchNo, ?string $rawSha256): array
    {
        $triggered = [];
        try {
            $db = Database::getConnection();
            $cleanBatch = ($batchNo !== null && trim($batchNo) !== '') ? trim($batchNo) : null;
            $line = 'LINE-STEEL-01';
            if ($cleanBatch !== null) {
                $lStmt = $db->prepare('SELECT production_line FROM production_batches WHERE batch_no = :bno LIMIT 1');
                $lStmt->execute([':bno' => $cleanBatch]);
                $foundLine = $lStmt->fetchColumn();
                if (is_string($foundLine) && $foundLine !== '') {
                    $line = $foundLine;
                }
            }

            // 1. Anti-Bypass: Phát hiện tải lại ảnh trùng mã băm SHA-256 trong 24h gần nhất
            if ($rawSha256 !== null && strlen($rawSha256) === 64) {
                $dupStmt = $db->prepare("
                    SELECT id, product_code FROM inspections
                    WHERE id <> :iid
                      AND raw_image_sha256 = :sha
                      AND created_at >= NOW() - INTERVAL 24 HOUR
                    ORDER BY id DESC LIMIT 1
                ");
                $dupStmt->execute([':iid' => $inspectionId, ':sha' => strtolower($rawSha256)]);
                $dup = $dupStmt->fetch();
                if ($dup) {
                    $id = self::raiseAlert(
                        'DUPLICATE_SHA256_SPOOF',
                        'WARNING',
                        $line,
                        $cleanBatch,
                        $inspectionId,
                        "Anti-Bypass: Ảnh tải lên ở hồ sơ #{$inspectionId} trùng khớp 100% mã băm SHA-256 với hồ sơ #{$dup['id']} ({$dup['product_code']}). Nghi vấn dùng lại ảnh cũ hoặc kẹt khung hình camera!"
                    );
                    if ($id > 0) {
                        $triggered[] = 'DUPLICATE_SHA256_SPOOF';
                    }
                }
            }

            // 2. Luật OCAP 1: 3 sản phẩm DEFECT liên tiếp trên cùng Lô / Dây chuyền -> ANDON_STOP
            if ($cleanBatch !== null) {
                $seqStmt = $db->prepare("
                    SELECT final_status FROM inspections
                    WHERE batch_no = :bno AND final_status IN ('OK', 'DEFECT')
                    ORDER BY id DESC LIMIT 3
                ");
                $seqStmt->execute([':bno' => $cleanBatch]);
                $lastThree = $seqStmt->fetchAll(PDO::FETCH_COLUMN);
                if (count($lastThree) === 3 && $lastThree === ['DEFECT', 'DEFECT', 'DEFECT']) {
                    $existingStmt = $db->prepare("
                        SELECT COUNT(*) FROM ocap_alerts
                        WHERE rule_type = 'CONSECUTIVE_DEFECTS'
                          AND batch_no = :bno
                          AND status = 'ACTIVE'
                    ");
                    $existingStmt->execute([':bno' => $cleanBatch]);
                    if ((int)$existingStmt->fetchColumn() === 0) {
                        $msg = "ANDON DỪNG CHUYỀN: Phát hiện 3 sản phẩm LỖI liên tiếp trên lô {$cleanBatch} ({$line}). Yêu cầu tạm dừng dây chuyền kiểm tra thông số máy!";
                        $aid = self::raiseAlert('CONSECUTIVE_DEFECTS', 'ANDON_STOP', $line, $cleanBatch, $inspectionId, $msg);
                        if ($aid > 0) {
                            OutboxService::enqueue('MES_PLC', 'MES_ANDON_LINE_STOP', $cleanBatch, [
                                'alert_id'        => $aid,
                                'production_line' => $line,
                                'batch_no'        => $cleanBatch,
                                'rule'            => 'CONSECUTIVE_3_DEFECTS',
                                'action'          => 'TRIGGER_RED_ANDON_LIGHT',
                            ]);
                            $triggered[] = 'CONSECUTIVE_DEFECTS';
                        }
                    }
                }

                // 3. Luật OCAP 2: Cùng 1 loại lỗi lặp lại >= 4 lần trên lô (dấu hiệu hỏng trục cán / khuôn)
                $repStmt = $db->prepare("
                    SELECT d.defect_code, COUNT(*) AS cnt
                    FROM inspection_defects d
                    INNER JOIN inspections i ON i.id = d.inspection_id
                    WHERE i.batch_no = :bno AND d.is_false_positive = 0
                    GROUP BY d.defect_code
                    HAVING COUNT(*) >= 4
                    ORDER BY cnt DESC LIMIT 1
                ");
                $repStmt->execute([':bno' => $cleanBatch]);
                $rep = $repStmt->fetch();
                if ($rep) {
                    $chkRep = $db->prepare("
                        SELECT COUNT(*) FROM ocap_alerts
                        WHERE rule_type = 'SPATIAL_REPEAT_DEFECT'
                          AND batch_no = :bno
                          AND status = 'ACTIVE'
                    ");
                    $chkRep->execute([':bno' => $cleanBatch]);
                    if ((int)$chkRep->fetchColumn() === 0) {
                        $msg = "OCAP Lặp lỗi chu kỳ: Lỗi '{$rep['defect_code']}' xuất hiện {$rep['cnt']} lần trên lô {$cleanBatch}. Nghi ngờ mòn/mẻ trục cán hoặc bẩn ống kính!";
                        $aid = self::raiseAlert('SPATIAL_REPEAT_DEFECT', 'ANDON_STOP', $line, $cleanBatch, $inspectionId, $msg);
                        if ($aid > 0) {
                            $triggered[] = 'SPATIAL_REPEAT_DEFECT';
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('[OcapService] ' . $e->getMessage());
        }
        return $triggered;
    }

    /**
     * Anti-Bypass: Phát hiện nhân viên QC bấm ghi đè sang OK hàng loạt quá nhanh (Rubber-stamping: >= 3 lần trong 25 giây).
     */
    public static function checkRubberStampOverride(int $userId, int $inspectionId, ?string $batchNo = null): bool
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("
                SELECT COUNT(*) FROM inspection_logs
                WHERE changed_by = :uid
                  AND action = 'LABEL_OVERRIDE'
                  AND new_status = 'OK'
                  AND created_at >= NOW() - INTERVAL 25 SECOND
            ");
            $stmt->execute([':uid' => $userId]);
            $cnt = (int)$stmt->fetchColumn();
            if ($cnt >= 3) {
                self::raiseAlert(
                    'RUBBER_STAMP_OVERRIDE',
                    'WARNING',
                    'QC-REVIEW-STATION',
                    $batchNo,
                    $inspectionId,
                    "Anti-Bypass (Rubber-Stamping): Tài khoản user #{$userId} đã ghi đè kết quả sang OK {$cnt} lần liên tiếp trong vòng chưa đầy 25 giây!"
                );
                return true;
            }
        } catch (\Throwable $e) {
        }
        return false;
    }

    public static function raiseAlert(
        string $ruleType,
        string $severity,
        ?string $line,
        ?string $batchNo,
        ?int $inspectionId,
        string $details
    ): int {
        $db = Database::getConnection();
        $code = 'OCAP-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $stmt = $db->prepare("
            INSERT INTO ocap_alerts
            (alert_code, rule_type, severity, production_line, batch_no, inspection_id, details, status)
            VALUES (:code, :rtype, :sev, :line, :bno, :iid, :det, 'ACTIVE')
        ");
        $stmt->execute([
            ':code'  => $code,
            ':rtype' => $ruleType,
            ':sev'   => $severity,
            ':line'  => $line,
            ':bno'   => $batchNo,
            ':iid'   => $inspectionId,
            ':det'   => $details,
        ]);
        return (int)$db->lastInsertId();
    }

    public static function getAlerts(?string $status = null, int $limit = 50): array
    {
        try {
            $db = Database::getConnection();
            $sql = 'SELECT a.*, u.full_name AS resolver_name FROM ocap_alerts a LEFT JOIN users u ON u.id = a.resolved_by';
            $params = [];
            if ($status !== null && in_array($status, ['ACTIVE', 'ACKNOWLEDGED', 'RESOLVED'], true)) {
                $sql .= ' WHERE a.status = :st';
                $params[':st'] = $status;
            }
            $sql .= ' ORDER BY FIELD(a.status, "ACTIVE", "ACKNOWLEDGED", "RESOLVED"), FIELD(a.severity, "ANDON_STOP", "WARNING"), a.id DESC LIMIT :lim';
            $stmt = $db->prepare($sql);
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v);
            }
            $stmt->bindValue(':lim', max(1, min(200, $limit)), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function countActiveAndonStops(): int
    {
        try {
            $db = Database::getConnection();
            return (int)$db->query("SELECT COUNT(*) FROM ocap_alerts WHERE status = 'ACTIVE' AND severity = 'ANDON_STOP'")->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function resolveAlert(int $id, string $newStatus, string $note, int $userId): bool
    {
        if (!in_array($newStatus, ['ACKNOWLEDGED', 'RESOLVED'], true) || trim($note) === '') {
            return false;
        }
        $db = Database::getConnection();
        $stmt = $db->prepare("
            UPDATE ocap_alerts
            SET status = :st,
                resolution_note = :note,
                resolved_by = :uid,
                resolved_at = CASE WHEN :st2 = 'RESOLVED' THEN NOW() ELSE resolved_at END
            WHERE id = :id
        ");
        return $stmt->execute([
            ':st'   => $newStatus,
            ':st2'  => $newStatus,
            ':note' => $note,
            ':uid'  => $userId,
            ':id'   => $id,
        ]);
    }
}
