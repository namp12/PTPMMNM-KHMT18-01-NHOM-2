<?php

namespace App\Services;

use App\Config\Database;
use PDO;

class OcapService
{
    /**
     * Anti-Bypass Gate trước khi lưu: Chặn công nhân tải lại ảnh cũ trùng mã băm SHA-256 để lấy kết quả Đạt giả.
     */
    public static function checkDuplicateSha256BeforeScan(
        string $rawSha256,
        ?string $batchNo = null,
        ?int $userId = null,
        bool $allowRework = false
    ): ?array {
        if ($allowRework || strlen($rawSha256) !== 64) {
            return null;
        }
        try {
            $db = Database::getConnection();
            $cleanSha = strtolower($rawSha256);
            $stmt = $db->prepare("
                SELECT id, product_code, batch_no, final_status
                FROM inspections
                WHERE raw_image_sha256 = :sha
                  AND final_status IN ('OK', 'DEFECT')
                  AND created_at >= NOW() - INTERVAL 24 HOUR
                ORDER BY id DESC LIMIT 1
            ");
            $stmt->execute([':sha' => $cleanSha]);
            $dup = $stmt->fetch();
            if (!$dup) {
                return null;
            }

            $cleanBatch = ($batchNo !== null && trim($batchNo) !== '') ? trim($batchNo) : ($dup['batch_no'] ?? null);
            $line = 'LINE-STEEL-01';
            if (!empty($cleanBatch)) {
                $lStmt = $db->prepare('SELECT production_line FROM production_batches WHERE batch_no = :bno LIMIT 1');
                $lStmt->execute([':bno' => $cleanBatch]);
                $foundLine = $lStmt->fetchColumn();
                if (is_string($foundLine) && $foundLine !== '') {
                    $line = $foundLine;
                }
            }

            $actorText = $userId ? " (user #{$userId})" : '';
            $msg = "Anti-Bypass CHẶN TẢI LẠI ẢNH CŨ{$actorText}: Tệp ảnh tải lên trùng khớp 100% mã băm SHA-256 (" . substr($cleanSha, 0, 12) . "...) với hồ sơ #{$dup['id']} ({$dup['product_code']}, kết quả {$dup['final_status']}). Hệ thống đã từ chối nhận ảnh để chống gian lận!";
            self::raiseAlert('DUPLICATE_SHA256_SPOOF', 'WARNING', $line, $cleanBatch, (int)$dup['id'], $msg);
            SecurityHelper::logSecurityEvent('ANTI_BYPASS_SHA256_BLOCKED', "existing_id={$dup['id']} sha=" . substr($cleanSha, 0, 16));

            return [
                'blocked'       => true,
                'existing_id'   => (int)$dup['id'],
                'existing_code' => (string)$dup['product_code'],
                'reason'        => $msg,
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Kiểm tra xem Lô hoặc Dây chuyền có đang bị khóa bởi lệnh dừng chuyền đỏ ANDON_STOP chưa xử lý hay không.
     */
    public static function findActiveAndonStop(?string $batchNo = null): ?array
    {
        try {
            $db = Database::getConnection();
            $cleanBatch = ($batchNo !== null && trim($batchNo) !== '') ? trim($batchNo) : null;
            if ($cleanBatch !== null) {
                $line = null;
                $lStmt = $db->prepare('SELECT production_line FROM production_batches WHERE batch_no = :bno LIMIT 1');
                $lStmt->execute([':bno' => $cleanBatch]);
                $foundLine = $lStmt->fetchColumn();
                if (is_string($foundLine) && $foundLine !== '') {
                    $line = $foundLine;
                }

                $sql = "SELECT * FROM ocap_alerts WHERE status = 'ACTIVE' AND severity = 'ANDON_STOP' AND (batch_no = :bno";
                $params = [':bno' => $cleanBatch];
                if ($line !== null) {
                    $sql .= ' OR production_line = :line';
                    $params[':line'] = $line;
                }
                $sql .= ') ORDER BY id DESC LIMIT 1';
                $stmt = $db->prepare($sql);
                $stmt->execute($params);
                $row = $stmt->fetch();
                return $row ?: null;
            }
        } catch (\Throwable $e) {
        }
        return null;
    }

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

                // 3. Luật OCAP 2: Lỗi lặp lại cùng 1 vị trí không gian >= 5 lần (mẻ trục cán / bẩn ống kính cố định) HOẶC cùng loại lỗi >= 5 lần trên lô
                $boxStmt = $db->prepare("
                    SELECT d.defect_code, d.bbox_x1, d.bbox_y1, d.bbox_x2, d.bbox_y2
                    FROM inspection_defects d
                    INNER JOIN inspections i ON i.id = d.inspection_id
                    WHERE i.batch_no = :bno AND d.is_false_positive = 0
                    ORDER BY d.id DESC LIMIT 120
                ");
                $boxStmt->execute([':bno' => $cleanBatch]);
                $allBoxes = $boxStmt->fetchAll();

                $spatialZones = [];
                $typeCounts = [];
                foreach ($allBoxes as $bx) {
                    $code = (string)$bx['defect_code'];
                    $typeCounts[$code] = ($typeCounts[$code] ?? 0) + 1;
                    $cx = (((int)$bx['bbox_x1'] + (int)$bx['bbox_x2']) * 0.5) / 640.0;
                    $cy = (((int)$bx['bbox_y1'] + (int)$bx['bbox_y2']) * 0.5) / 640.0;
                    $col = max(1, min(4, (int)floor($cx * 4) + 1));
                    $row = max(1, min(3, (int)floor($cy * 3) + 1));
                    $zoneKey = "Ô [C{$col}-R{$row}]";
                    $spatialZones[$zoneKey] = ($spatialZones[$zoneKey] ?? 0) + 1;
                }
                arsort($spatialZones);
                arsort($typeCounts);
                $topZone = array_key_first($spatialZones);
                $topZoneCnt = $topZone !== null ? $spatialZones[$topZone] : 0;
                $topCode = array_key_first($typeCounts);
                $topCodeCnt = $topCode !== null ? $typeCounts[$topCode] : 0;

                if ($topZoneCnt >= 5 || $topCodeCnt >= 5) {
                    $chkRep = $db->prepare("
                        SELECT COUNT(*) FROM ocap_alerts
                        WHERE rule_type = 'SPATIAL_REPEAT_DEFECT'
                          AND batch_no = :bno
                          AND status = 'ACTIVE'
                    ");
                    $chkRep->execute([':bno' => $cleanBatch]);
                    if ((int)$chkRep->fetchColumn() === 0) {
                        $msg = $topZoneCnt >= 5
                            ? "ANDON DỪNG CHUYỀN (Lặp vị trí không gian): Phát hiện {$topZoneCnt} khuyết tật lặp lại đúng cùng tọa độ {$topZone} trên lô {$cleanBatch}. Cảnh báo mẻ trục cán hoặc dị vật bám cố định!"
                            : "ANDON DỪNG CHUYỀN (Lặp chu kỳ lỗi): Lỗi '{$topCode}' lặp lại {$topCodeCnt} lần trên lô {$cleanBatch}. Yêu cầu kiểm tra trục cán & thông số dây chuyền!";
                        $aid = self::raiseAlert('SPATIAL_REPEAT_DEFECT', 'ANDON_STOP', $line, $cleanBatch, $inspectionId, $msg);
                        if ($aid > 0) {
                            OutboxService::enqueue('MES_PLC', 'MES_ANDON_SPATIAL_REPEAT_STOP', $cleanBatch, [
                                'alert_id'        => $aid,
                                'production_line' => $line,
                                'batch_no'        => $cleanBatch,
                                'hotspot_zone'    => $topZone,
                                'repeat_count'    => max($topZoneCnt, $topCodeCnt),
                            ]);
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
        $id = (int)$db->lastInsertId();
        if ($severity === 'ANDON_STOP') {
            AlertNotifierService::notify(
                $ruleType,
                "ANDON DỪNG CHUYỀN [{$code}] — " . ($line ?: 'Dây chuyền QC'),
                $details,
                'CRITICAL'
            );
        }
        return $id;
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
