<?php

namespace App\Models;

use App\Config\Database;
use App\Services\DefectTranslator;
use App\Services\EvidenceStorage;
use App\Services\SecurityHelper;
use PDO;

class BatchModel
{
    private PDO $db;

    public const VALID_STATUSES = [
        'DRAFT',
        'IN_PROGRESS',
        'IN_INSPECTION',
        'HOLD',
        'PARTIAL_RELEASE',
        'RELEASED',
        'COMPLETED',
        'CLOSED',
        'ARCHIVED',
    ];

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Lấy danh sách lô sản xuất kèm thống kê số lượng kiểm định & chi phí COQ ước tính
     */
    public function getAllWithStats(): array
    {
        $stmt = $this->db->query("
            SELECT pb.*,
                   u.full_name AS lead_name,
                   COUNT(i.id) AS inspected_count,
                   SUM(CASE WHEN i.final_status = 'OK' THEN 1 ELSE 0 END) AS ok_count,
                   SUM(CASE WHEN i.final_status = 'DEFECT' THEN 1 ELSE 0 END) AS defect_count,
                   SUM(CASE WHEN i.final_status = 'PENDING' THEN 1 ELSE 0 END) AS pending_count,
                   ROUND(100.0 * SUM(CASE WHEN i.final_status = 'OK' THEN 1 ELSE 0 END) / NULLIF(COUNT(i.id), 0), 2) AS pass_rate_pct,
                   ROUND(100.0 * SUM(CASE WHEN i.final_status = 'DEFECT' THEN 1 ELSE 0 END) / NULLIF(COUNT(i.id), 0), 2) AS defect_rate_pct,
                   ROUND(AVG(i.confidence_score), 4) AS avg_confidence,
                   ROUND(AVG(i.processing_time_ms), 2) AS avg_processing_ms,
                   MAX(i.model_version) AS dominant_model_version,
                   ANY_VALUE(bap.id) AS action_plan_id,
                   ANY_VALUE(bap.recommended_action) AS action_plan_action,
                   ANY_VALUE(bap.status) AS action_plan_status,
                   ANY_VALUE(bap.due_date) AS action_plan_due_date,
                   ANY_VALUE(bap.reason) AS action_plan_reason,
                   CASE
                       WHEN COUNT(i.id) = 0 THEN 'REINSPECT'
                       WHEN SUM(CASE WHEN i.final_status = 'PENDING' THEN 1 ELSE 0 END) > 0 THEN 'REINSPECT'
                       WHEN 100.0 * SUM(CASE WHEN i.final_status = 'DEFECT' THEN 1 ELSE 0 END) / NULLIF(COUNT(i.id), 0) >= 20 THEN 'SCRAP'
                       WHEN 100.0 * SUM(CASE WHEN i.final_status = 'DEFECT' THEN 1 ELSE 0 END) / NULLIF(COUNT(i.id), 0) > 10 THEN 'REWORK'
                       ELSE 'PASS'
                   END AS suggested_action
            FROM production_batches pb
            LEFT JOIN users u ON pb.inspector_lead_id = u.id
            LEFT JOIN inspections i ON pb.batch_no = i.batch_no
            LEFT JOIN batch_action_plans bap ON bap.id = (
                SELECT p.id FROM batch_action_plans p WHERE p.batch_no = pb.batch_no
                ORDER BY FIELD(p.status, 'OPEN', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED'), p.updated_at DESC LIMIT 1
            )
            GROUP BY pb.id
            ORDER BY pb.created_at DESC
        ");
        $rows = $stmt->fetchAll();
        $openNcrMap = [];
        try {
            $ncrRows = $this->db->query("SELECT batch_no, COUNT(*) AS cnt FROM nonconformances WHERE batch_no IS NOT NULL AND status <> 'CLOSED' GROUP BY batch_no")->fetchAll();
            foreach ($ncrRows as $nr) {
                $openNcrMap[(string)$nr['batch_no']] = (int)$nr['cnt'];
            }
        } catch (\Throwable $e) {
        }

        foreach ($rows as &$row) {
            $position = $this->getPositionStats((string)$row['batch_no']);
            $unitCost = (float)($row['unit_cost_vnd'] ?? 150000);
            $reworkUnit = (float)($row['rework_unit_cost_vnd'] ?? 35000);
            $defCnt = (int)($row['defect_count'] ?? 0);
            $inspCnt = (int)($row['inspected_count'] ?? 0);
            $openNcrs = $openNcrMap[(string)$row['batch_no']] ?? 0;
            $row['open_ncr_count'] = $openNcrs;
            $row['coa_eligible'] = ((string)($row['status'] ?? '') === 'RELEASED')
                && $openNcrs === 0
                && $inspCnt > 0
                && (int)($row['pending_count'] ?? 0) === 0;
            $coq = [
                'hold_value_vnd'  => ($row['status'] ?? '') === 'HOLD' ? ($inspCnt * $unitCost) : ($defCnt * $unitCost),
                'rework_cost_vnd' => $defCnt * $reworkUnit,
                'scrap_cost_vnd'  => $defCnt * $unitCost,
            ];
            $row = array_merge($row, $position, $this->getDefectBreakdown((string)$row['batch_no']), $coq);
        }
        unset($row);
        return $rows;
    }

    public function getByBatchNo(string $batchNo): ?array
    {
        foreach ($this->getAllWithStats() as $b) {
            if ((string)$b['batch_no'] === $batchNo) {
                return $b;
            }
        }
        return null;
    }

    /**
     * Lấy danh sách mã lô đang hoạt động phục vụ dropdown khi tải ảnh
     */
    public function getActiveBatchCodes(): array
    {
        try {
            $stmt = $this->db->query("
                SELECT batch_no, COALESCE(batch_name, material_type) AS material_type, production_line
                FROM production_batches
                WHERE status IN ('DRAFT', 'IN_PROGRESS', 'IN_INSPECTION', 'PARTIAL_RELEASE')
                ORDER BY created_at DESC
            ");
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Tạo mới một lô sản xuất kèm ghi nhận Batch Audit Log bất biến
     */
    public function create(array $data): int
    {
        $status = in_array($data['status'] ?? '', self::VALID_STATUSES, true) ? $data['status'] : 'IN_INSPECTION';
        $stmt = $this->db->prepare("
            INSERT INTO production_batches
            (batch_no, batch_name, material_type, po_number, material_lot, supplier_name, production_line, shift_code, target_quantity, inspector_lead_id, standard_id, unit_cost_vnd, rework_unit_cost_vnd, notes, status, started_at)
            VALUES
            (:batch_no, :batch_name, :material_type, :po_number, :material_lot, :supplier_name, :production_line, :shift_code, :target_quantity, :inspector_lead_id, :standard_id, :unit_cost, :rework_cost, :notes, :status, NOW())
        ");

        $stmt->execute([
            ':batch_no'          => $data['batch_no'],
            ':batch_name'        => ($data['batch_name'] ?? '') !== '' ? $data['batch_name'] : null,
            ':material_type'     => $data['material_type'],
            ':po_number'         => ($data['po_number'] ?? '') !== '' ? $data['po_number'] : null,
            ':material_lot'      => ($data['material_lot'] ?? '') !== '' ? $data['material_lot'] : null,
            ':supplier_name'     => ($data['supplier_name'] ?? '') !== '' ? $data['supplier_name'] : null,
            ':production_line'   => $data['production_line'],
            ':shift_code'        => $data['shift_code'],
            ':target_quantity'   => (int)$data['target_quantity'],
            ':inspector_lead_id' => $data['inspector_lead_id'] ?: null,
            ':standard_id'       => !empty($data['standard_id']) ? (int)$data['standard_id'] : null,
            ':unit_cost'         => isset($data['unit_cost_vnd']) ? (float)$data['unit_cost_vnd'] : 150000.00,
            ':rework_cost'       => isset($data['rework_unit_cost_vnd']) ? (float)$data['rework_unit_cost_vnd'] : 35000.00,
            ':notes'             => ($data['notes'] ?? '') !== '' ? $data['notes'] : null,
            ':status'            => $status,
        ]);

        $id = (int)$this->db->lastInsertId();
        $this->syncSupplierIdLink($id, $data['supplier_name'] ?? null, !empty($data['supplier_id']) ? (int)$data['supplier_id'] : null);
        $this->logBatchAudit(
            (string)$data['batch_no'],
            'BATCH_CREATED',
            null,
            ['batch_no' => $data['batch_no'], 'material_type' => $data['material_type'], 'status' => $status],
            'Khởi tạo lô sản xuất mới',
            !empty($data['inspector_lead_id']) ? (int)$data['inspector_lead_id'] : null
        );

        return $id;
    }

    /**
     * Chỉnh sửa thông tin Lô có kiểm soát (khóa batch_no sau khi có kiểm định/CoA, lưu JSON trước/sau)
     */
    public function updateControlledMetadata(int $id, array $data, int $actorId, string $reason): array
    {
        if (trim($reason) === '') {
            return ['success' => false, 'error' => 'Bắt buộc nhập lý do chỉnh sửa thông tin lô để ghi Audit Log.'];
        }
        $curStmt = $this->db->prepare('SELECT * FROM production_batches WHERE id = :id LIMIT 1');
        $curStmt->execute([':id' => $id]);
        $current = $curStmt->fetch();
        if (!$current) {
            return ['success' => false, 'error' => 'Không tìm thấy lô sản xuất.'];
        }
        if (in_array((string)$current['status'], ['CLOSED', 'ARCHIVED'], true)) {
            return ['success' => false, 'error' => 'Lô đã ĐÓNG / LƯU TRỮ — phải mở lại lô có lý do trước khi sửa thông tin.'];
        }

        $oldSnapshot = [
            'batch_name'           => $current['batch_name'] ?? null,
            'material_type'        => $current['material_type'],
            'po_number'            => $current['po_number'] ?? null,
            'material_lot'         => $current['material_lot'] ?? null,
            'supplier_name'        => $current['supplier_name'] ?? null,
            'production_line'      => $current['production_line'],
            'shift_code'           => $current['shift_code'],
            'target_quantity'      => (int)$current['target_quantity'],
            'inspector_lead_id'    => !empty($current['inspector_lead_id']) ? (int)$current['inspector_lead_id'] : null,
            'standard_id'          => $current['standard_id'] ?? null,
            'unit_cost_vnd'        => (float)($current['unit_cost_vnd'] ?? 150000),
            'rework_unit_cost_vnd' => (float)($current['rework_unit_cost_vnd'] ?? 35000),
            'notes'                => $current['notes'] ?? null,
        ];

        $newLeadId = array_key_exists('inspector_lead_id', $data)
            ? ((int)$data['inspector_lead_id'] > 0 ? (int)$data['inspector_lead_id'] : null)
            : $oldSnapshot['inspector_lead_id'];

        $newSnapshot = [
            'batch_name'           => trim((string)($data['batch_name'] ?? '')) ?: null,
            'material_type'        => trim((string)($data['material_type'] ?? $current['material_type'])) ?: $current['material_type'],
            'po_number'            => trim((string)($data['po_number'] ?? ($current['po_number'] ?? ''))) ?: null,
            'material_lot'         => trim((string)($data['material_lot'] ?? ($current['material_lot'] ?? ''))) ?: null,
            'supplier_name'        => trim((string)($data['supplier_name'] ?? ($current['supplier_name'] ?? ''))) ?: null,
            'production_line'      => strtoupper(trim((string)($data['production_line'] ?? $current['production_line'])) ?: $current['production_line']),
            'shift_code'           => in_array($data['shift_code'] ?? '', ['CA-SANG', 'CA-CHIEU', 'CA-DEM'], true) ? $data['shift_code'] : $current['shift_code'],
            'target_quantity'      => max(1, (int)($data['target_quantity'] ?? $current['target_quantity'])),
            'inspector_lead_id'    => $newLeadId,
            'standard_id'          => array_key_exists('standard_id', $data) ? (!empty($data['standard_id']) ? (int)$data['standard_id'] : null) : $oldSnapshot['standard_id'],
            'unit_cost_vnd'        => max(0, (float)($data['unit_cost_vnd'] ?? $oldSnapshot['unit_cost_vnd'])),
            'rework_unit_cost_vnd' => max(0, (float)($data['rework_unit_cost_vnd'] ?? $oldSnapshot['rework_unit_cost_vnd'])),
            'notes'                => array_key_exists('notes', $data) ? (trim((string)$data['notes']) ?: null) : $oldSnapshot['notes'],
        ];

        $upd = $this->db->prepare("
            UPDATE production_batches
            SET batch_name = :batch_name,
                material_type = :material_type,
                po_number = :po_number,
                material_lot = :material_lot,
                supplier_name = :supplier_name,
                production_line = :production_line,
                shift_code = :shift_code,
                target_quantity = :target_quantity,
                inspector_lead_id = :inspector_lead_id,
                standard_id = :standard_id,
                unit_cost_vnd = :unit_cost_vnd,
                rework_unit_cost_vnd = :rework_unit_cost_vnd,
                notes = :notes
            WHERE id = :id
        ");
        $params = [':id' => $id];
        foreach ($newSnapshot as $k => $v) {
            $params[':' . $k] = $v;
        }
        $upd->execute($params);
        $this->syncSupplierIdLink($id, $newSnapshot['supplier_name'], !empty($data['supplier_id']) ? (int)$data['supplier_id'] : null);

        $this->logBatchAudit((string)$current['batch_no'], 'BATCH_METADATA_EDITED', $oldSnapshot, $newSnapshot, $reason, $actorId);
        return ['success' => true];
    }

    /**
     * Cập nhật trạng thái lô sản xuất theo vòng đời QMS (yêu cầu lý do khi mở lại lô đã đóng)
     */
    public function updateStatus(int $id, string $status, ?int $actorId = null, ?string $reason = null): bool
    {
        if (!in_array($status, self::VALID_STATUSES, true)) {
            return false;
        }
        $curStmt = $this->db->prepare('SELECT batch_no, status FROM production_batches WHERE id = :id LIMIT 1');
        $curStmt->execute([':id' => $id]);
        $cur = $curStmt->fetch();
        if (!$cur) {
            return false;
        }
        $res = $this->transitionByBatchNo((string)$cur['batch_no'], $status, $actorId, (string)($reason ?? 'Cập nhật trạng thái lô.'));
        return $res['success'];
    }

    public function transitionByBatchNo(string $batchNo, string $newStatus, ?int $actorId = null, string $reason = ''): array
    {
        if (!in_array($newStatus, self::VALID_STATUSES, true)) {
            return ['success' => false, 'error' => 'Trạng thái vòng đời lô không hợp lệ.'];
        }
        $curStmt = $this->db->prepare('SELECT id, status FROM production_batches WHERE batch_no = :bno LIMIT 1');
        $curStmt->execute([':bno' => $batchNo]);
        $cur = $curStmt->fetch();
        if (!$cur) {
            return ['success' => false, 'error' => 'Không tìm thấy lô sản xuất.'];
        }

        $prev = (string)$cur['status'];
        $isReopening = in_array($prev, ['CLOSED', 'ARCHIVED', 'RELEASED', 'COMPLETED'], true)
            && in_array($newStatus, ['IN_INSPECTION', 'IN_PROGRESS', 'HOLD'], true);

        if ($isReopening && trim($reason) === '') {
            return ['success' => false, 'error' => 'Mở lại lô đã đóng / đã phát hành bắt buộc phải nhập lý do.'];
        }

        $endedSql = in_array($newStatus, ['RELEASED', 'COMPLETED', 'CLOSED', 'ARCHIVED'], true) ? ', ended_at = NOW()' : '';
        $closedSql = $newStatus === 'CLOSED' ? ', closed_reason = :creason' : '';
        $reopenSql = $isReopening ? ', reopen_reason = :rreason' : '';

        $sql = "UPDATE production_batches SET status = :st{$endedSql}{$closedSql}{$reopenSql} WHERE id = :id";
        $params = [':st' => $newStatus, ':id' => (int)$cur['id']];
        if ($closedSql !== '') {
            $params[':creason'] = $reason ?: 'Đóng sổ lô sản xuất';
        }
        if ($reopenSql !== '') {
            $params[':rreason'] = $reason;
        }
        $this->db->prepare($sql)->execute($params);

        $this->logBatchAudit(
            $batchNo,
            $isReopening ? 'BATCH_REOPENED' : 'BATCH_STATUS_CHANGED',
            ['status' => $prev],
            ['status' => $newStatus],
            $reason ?: "Chuyển trạng thái {$prev} -> {$newStatus}",
            $actorId
        );

        if ($prev !== $newStatus) {
            if ($newStatus === 'HOLD') {
                \App\Services\OutboxService::enqueue('WMS_WAREHOUSE', 'WMS_LOT_HOLD_LOCK', $batchNo, [
                    'batch_no'         => $batchNo,
                    'previous_status'  => $prev,
                    'new_status'       => 'HOLD',
                    'warehouse_action' => 'BLOCK_OUTBOUND_PICKING_AND_SHIPPING',
                    'reason'           => $reason ?: 'Tạm giữ lô QC',
                ]);
            } elseif (in_array($newStatus, ['RELEASED', 'PARTIAL_RELEASE'], true)) {
                \App\Services\OutboxService::enqueue('WMS_WAREHOUSE', 'WMS_FG_RECEIPT_RELEASE', $batchNo, [
                    'batch_no'         => $batchNo,
                    'previous_status'  => $prev,
                    'release_mode'     => $newStatus,
                    'warehouse_action' => 'ALLOW_FINISHED_GOODS_PUTAWAY_AND_SHIP',
                    'reason'           => $reason ?: 'Giải phóng lô nhập kho thành phẩm',
                ]);
            } elseif ($newStatus === 'CLOSED') {
                \App\Services\OutboxService::enqueue('SAP_ERP', 'ERP_BATCH_ORDER_CLOSE', $batchNo, [
                    'batch_no' => $batchNo,
                    'status'   => 'CLOSED',
                    'reason'   => $reason ?: 'Chốt sổ lệnh sản xuất',
                ]);
            }
        }

        return ['success' => true];
    }

    public function syncSupplierIdLink(int $batchId, ?string $supplierName, ?int $supplierId = null): void
    {
        if ($batchId <= 0) {
            return;
        }
        try {
            if ($supplierId !== null && $supplierId > 0) {
                $sStmt = $this->db->prepare('SELECT id, supplier_name FROM suppliers WHERE id = :id LIMIT 1');
                $sStmt->execute([':id' => $supplierId]);
                $sRow = $sStmt->fetch();
                if ($sRow) {
                    $this->db->prepare('UPDATE production_batches SET supplier_id = :sid, supplier_name = :sname WHERE id = :bid')
                        ->execute([':sid' => (int)$sRow['id'], ':sname' => (string)$sRow['supplier_name'], ':bid' => $batchId]);
                    return;
                }
            }
            $cleanName = trim((string)$supplierName);
            if ($cleanName !== '') {
                $sStmt = $this->db->prepare('SELECT id FROM suppliers WHERE supplier_name = :n OR supplier_code = :c LIMIT 1');
                $sStmt->execute([':n' => $cleanName, ':c' => strtoupper($cleanName)]);
                $foundId = $sStmt->fetchColumn();
                if ($foundId) {
                    $this->db->prepare('UPDATE production_batches SET supplier_id = :sid WHERE id = :bid')
                        ->execute([':sid' => (int)$foundId, ':bid' => $batchId]);
                }
            }
        } catch (\Throwable $e) {
        }
    }

    public function getSuppliersList(): array
    {
        try {
            return $this->db->query('SELECT id, supplier_code, supplier_name, material_category, manual_status FROM suppliers ORDER BY supplier_code ASC')->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function checkCoaEligibility(string $batchNo): array
    {
        $batch = $this->getByBatchNo($batchNo);
        if (!$batch) {
            return ['eligible' => false, 'open_ncr_count' => 0, 'open_ncrs' => [], 'reasons' => ['Không tìm thấy lô sản xuất.']];
        }

        $reasons = [];
        $status = (string)($batch['status'] ?? '');
        if ($status !== 'RELEASED') {
            $reasons[] = "Trạng thái lô hiện tại là '{$status}' — bắt buộc phải được ký phê duyệt sang 'RELEASED' trước khi xuất CoA/CoC.";
        }

        $inspected = (int)($batch['inspected_count'] ?? 0);
        $pending = (int)($batch['pending_count'] ?? 0);
        if ($inspected <= 0) {
            $reasons[] = 'Lô chưa có sản phẩm nào được kiểm định chất lượng.';
        }
        if ($pending > 0) {
            $reasons[] = "Còn {$pending} mẫu đang ở trạng thái PENDING (chưa có kết luận QC cuối cùng).";
        }

        $openNcrs = [];
        try {
            $nStmt = $this->db->prepare("
                SELECT id, ncr_no, title, severity, status, disposition
                FROM nonconformances
                WHERE batch_no = :bno AND status <> 'CLOSED'
                ORDER BY id DESC
            ");
            $nStmt->execute([':bno' => $batchNo]);
            $openNcrs = $nStmt->fetchAll();
        } catch (\Throwable $e) {
        }

        $openNcrCount = count($openNcrs);
        if ($openNcrCount > 0) {
            $reasons[] = "Đang còn {$openNcrCount} hồ sơ sự cố không phù hợp (NCR) chưa đóng — hệ thống khóa cứng nút phát hành CoA/CoC theo quy chuẩn B2B!";
        }

        if (!empty($batch['supplier_name'])) {
            try {
                $supStmt = $this->db->prepare('SELECT manual_status FROM suppliers WHERE supplier_name = :n LIMIT 1');
                $supStmt->execute([':n' => (string)$batch['supplier_name']]);
                $supSt = $supStmt->fetchColumn();
                if ($supSt === 'BLACKLIST') {
                    $reasons[] = "Nhà cung cấp phôi '{$batch['supplier_name']}' đang nằm trong danh sách BLACKLIST IQC — cần QA Manager thẩm định trước khi cấp CoA.";
                }
            } catch (\Throwable $e) {
            }
        }

        return [
            'eligible'       => empty($reasons),
            'open_ncr_count' => $openNcrCount,
            'open_ncrs'      => $openNcrs,
            'reasons'        => $reasons,
        ];
    }

    public function issueCoaCertificate(string $batchNo, ?int $actorId = null): string
    {
        $batch = $this->getByBatchNo($batchNo) ?: ['batch_no' => $batchNo];
        $secret = trim((string)(getenv('CERT_SIGNING_SECRET') ?: getenv('OUTBOX_HMAC_SECRET') ?: 'qms-coa-b2b-hmac-2026'));
        $canonical = implode('|', [
            'COA-V2',
            (string)($batch['batch_no'] ?? $batchNo),
            (string)($batch['po_number'] ?? ''),
            (string)($batch['material_lot'] ?? ''),
            (string)($batch['supplier_name'] ?? ''),
            (string)($batch['inspected_count'] ?? 0),
            (string)($batch['ok_count'] ?? 0),
            (string)($batch['defect_count'] ?? 0),
        ]);
        $sig = hash_hmac('sha256', $canonical, $secret);

        try {
            $this->db->prepare('UPDATE production_batches SET coa_issued_at = COALESCE(coa_issued_at, NOW()), coa_signature_hash = :sig WHERE batch_no = :bno')
                ->execute([':sig' => $sig, ':bno' => $batchNo]);
        } catch (\Throwable $e) {
            try {
                $this->db->prepare('UPDATE production_batches SET coa_issued_at = COALESCE(coa_issued_at, NOW()) WHERE batch_no = :bno')
                    ->execute([':bno' => $batchNo]);
            } catch (\Throwable $e2) {
            }
        }

        if (empty($batch['coa_issued_at'])) {
            $this->logBatchAudit($batchNo, 'COA_CERTIFICATE_ISSUED', null, ['coa_signature_hash' => substr($sig, 0, 16)], 'Phát hành chứng nhận CoA/CoC B2B xuất xưởng', $actorId);
            \App\Services\OutboxService::enqueue('SAP_ERP', 'B2B_COA_CERTIFICATE_ISSUED', $batchNo, [
                'batch_no'        => $batchNo,
                'po_number'       => $batch['po_number'] ?? null,
                'material_lot'    => $batch['material_lot'] ?? null,
                'supplier_name'   => $batch['supplier_name'] ?? null,
                'coa_hmac_sha256' => $sig,
            ]);
        }

        return $sig;
    }

    /**
     * Tách phần sản phẩm lỗi sang Lô con Rework/Quarantine (Split Lot) và lưu phả hệ batch_lineages
     */
    public function splitDefectsToChildBatch(string $parentBatchNo, string $suffix, int $actorId, string $reason): array
    {
        $cleanSuffix = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', $suffix) ?: 'RW');
        $childNo = substr($parentBatchNo, 0, 50) . '-' . $cleanSuffix;
        if (trim($reason) === '') {
            return ['success' => false, 'error' => 'Vui lòng nhập lý do tách lô.'];
        }

        try {
            $this->db->beginTransaction();
            $pStmt = $this->db->prepare('SELECT * FROM production_batches WHERE batch_no = :bno FOR UPDATE');
            $pStmt->execute([':bno' => $parentBatchNo]);
            $parent = $pStmt->fetch();
            if (!$parent) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Không tìm thấy lô cha.'];
            }

            $defStmt = $this->db->prepare("SELECT id FROM inspections WHERE batch_no = :bno AND final_status = 'DEFECT'");
            $defStmt->execute([':bno' => $parentBatchNo]);
            $defIds = $defStmt->fetchAll(PDO::FETCH_COLUMN);
            if (empty($defIds)) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Lô hiện tại không có sản phẩm DEFECT nào để tách sang lô con.'];
            }

            // Đảm bảo mã lô con là duy nhất
            $chk = $this->db->prepare('SELECT COUNT(*) FROM production_batches WHERE batch_no = :cno');
            $chk->execute([':cno' => $childNo]);
            if ((int)$chk->fetchColumn() > 0) {
                $childNo .= '-' . date('Hi');
            }

            $movedCount = count($defIds);
            $insChild = $this->db->prepare("
                INSERT INTO production_batches
                (batch_no, batch_name, material_type, po_number, material_lot, supplier_name, production_line, shift_code, target_quantity, inspector_lead_id, standard_id, unit_cost_vnd, rework_unit_cost_vnd, notes, status, started_at)
                VALUES
                (:bno, :bname, :mat, :po, :mlot, :sup, :line, :shift, :qty, :lead, :std, :ucost, :rcost, :notes, 'HOLD', NOW())
            ");
            $insChild->execute([
                ':bno'   => $childNo,
                ':bname' => 'Lô tách xử lý lỗi từ ' . $parentBatchNo,
                ':mat'   => $parent['material_type'],
                ':po'    => $parent['po_number'] ?? null,
                ':mlot'  => $parent['material_lot'] ?? null,
                ':sup'   => $parent['supplier_name'] ?? null,
                ':line'  => $parent['production_line'],
                ':shift' => $parent['shift_code'],
                ':qty'   => $movedCount,
                ':lead'  => $parent['inspector_lead_id'] ?? $actorId,
                ':std'   => $parent['standard_id'] ?? null,
                ':ucost' => $parent['unit_cost_vnd'] ?? 150000,
                ':rcost' => $parent['rework_unit_cost_vnd'] ?? 35000,
                ':notes' => "Tách từ {$parentBatchNo}: {$reason}",
            ]);

            $this->db->prepare("UPDATE inspections SET batch_no = :cno WHERE batch_no = :pno AND final_status = 'DEFECT'")
                ->execute([':cno' => $childNo, ':pno' => $parentBatchNo]);

            $this->db->prepare("
                INSERT INTO batch_lineages (parent_batch_no, child_batch_no, relation_type, moved_quantity, reason, created_by)
                VALUES (:pno, :cno, 'SPLIT_REWORK', :qty, :reason, :uid)
            ")->execute([
                ':pno'    => $parentBatchNo,
                ':cno'    => $childNo,
                ':qty'    => $movedCount,
                ':reason' => $reason,
                ':uid'    => $actorId,
            ]);

            $this->db->prepare("UPDATE production_batches SET status = 'PARTIAL_RELEASE' WHERE batch_no = :pno")
                ->execute([':pno' => $parentBatchNo]);

            $this->db->commit();

            $this->logBatchAudit($parentBatchNo, 'BATCH_SPLIT_OUT', ['defect_items' => $movedCount], ['child_batch_no' => $childNo, 'status' => 'PARTIAL_RELEASE'], $reason, $actorId);
            $this->logBatchAudit($childNo, 'BATCH_SPLIT_CREATED', null, ['parent_batch_no' => $parentBatchNo, 'moved_quantity' => $movedCount], $reason, $actorId);

            return ['success' => true, 'child_batch_no' => $childNo, 'moved' => $movedCount];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('[BatchModel::split] ' . $e->getMessage());
            return ['success' => false, 'error' => 'Không thể tách lô sản xuất.'];
        }
    }

    /**
     * Gộp lô con đã xử lý đạt chuẩn trở lại lô đích (Merge Lot)
     */
    public function mergeChildBatch(string $targetBatchNo, string $sourceChildBatchNo, int $actorId, string $reason): array
    {
        if ($targetBatchNo === $sourceChildBatchNo || trim($reason) === '') {
            return ['success' => false, 'error' => 'Mã lô gộp không hợp lệ hoặc thiếu lý do.'];
        }
        try {
            $this->db->beginTransaction();
            $chkStmt = $this->db->prepare("
                SELECT COUNT(*) AS total,
                       SUM(CASE WHEN final_status IN ('DEFECT', 'PENDING') THEN 1 ELSE 0 END) AS unresolved
                FROM inspections WHERE batch_no = :cno
            ");
            $chkStmt->execute([':cno' => $sourceChildBatchNo]);
            $stat = $chkStmt->fetch();
            $total = (int)($stat['total'] ?? 0);
            $unresolved = (int)($stat['unresolved'] ?? 0);
            if ($total === 0) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Lô nguồn không có mẫu kiểm định nào để gộp.'];
            }
            if ($unresolved > 0) {
                $this->db->rollBack();
                return ['success' => false, 'error' => "Lô nguồn vẫn còn {$unresolved} mẫu DEFECT/PENDING chưa xử lý đạt chuẩn — không được gộp vào lô chính."];
            }

            $this->db->prepare('UPDATE inspections SET batch_no = :tno WHERE batch_no = :sno')
                ->execute([':tno' => $targetBatchNo, ':sno' => $sourceChildBatchNo]);
            $this->db->prepare("UPDATE production_batches SET status = 'CLOSED', closed_reason = :rsn, ended_at = NOW() WHERE batch_no = :sno")
                ->execute([':rsn' => "Đã gộp vào {$targetBatchNo}: {$reason}", ':sno' => $sourceChildBatchNo]);
            $this->db->prepare("
                INSERT INTO batch_lineages (parent_batch_no, child_batch_no, relation_type, moved_quantity, reason, created_by)
                VALUES (:tno, :sno, 'MERGE', :qty, :reason, :uid)
            ")->execute([
                ':tno'    => $targetBatchNo,
                ':sno'    => $sourceChildBatchNo,
                ':qty'    => $total,
                ':reason' => $reason,
                ':uid'    => $actorId,
            ]);

            $this->db->commit();
            $this->logBatchAudit($targetBatchNo, 'BATCH_MERGED_IN', null, ['merged_from' => $sourceChildBatchNo, 'quantity' => $total], $reason, $actorId);
            return ['success' => true, 'moved' => $total];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return ['success' => false, 'error' => 'Không thể gộp lô sản xuất.'];
        }
    }

    /**
     * Ghi nhận Audit Log bất biến có chuỗi băm SHA-256 cho mọi biến động của Lô
     */
    public function logBatchAudit(string $batchNo, string $action, ?array $oldVal, ?array $newVal, ?string $reason, ?int $actorId): void
    {
        try {
            $prevStmt = $this->db->query('SELECT record_hash FROM batch_audit_logs ORDER BY id DESC LIMIT 1');
            $prevHash = $prevStmt ? ($prevStmt->fetchColumn() ?: 'GENESIS_BATCH_AUDIT_2026') : 'GENESIS_BATCH_AUDIT_2026';
            $oldJson = $oldVal !== null ? json_encode($oldVal, JSON_UNESCAPED_UNICODE) : null;
            $newJson = $newVal !== null ? json_encode($newVal, JSON_UNESCAPED_UNICODE) : null;
            $ip = SecurityHelper::getClientIp();
            $recordHash = hash('sha256', implode('|', [
                $prevHash,
                $batchNo,
                $action,
                (string)$oldJson,
                (string)$newJson,
                (string)$reason,
                (string)$actorId,
                $ip,
                gmdate('c'),
            ]));

            $stmt = $this->db->prepare("
                INSERT INTO batch_audit_logs
                (batch_no, action, old_value_json, new_value_json, reason, actor_id, ip_address, prev_hash, record_hash)
                VALUES (:bno, :act, :oldj, :newj, :rsn, :uid, :ip, :prev, :hash)
            ");
            $stmt->execute([
                ':bno'  => $batchNo,
                ':act'  => $action,
                ':oldj' => $oldJson,
                ':newj' => $newJson,
                ':rsn'  => $reason,
                ':uid'  => $actorId,
                ':ip'   => mb_substr($ip, 0, 64),
                ':prev' => $prevHash,
                ':hash' => $recordHash,
            ]);
        } catch (\Throwable $e) {
            // Không chặn luồng chính nếu môi trường test tối giản
        }
    }

    /**
     * Tổng hợp toàn bộ 5 biểu đồ trong lô + Phả hệ + Activity Feed hợp nhất
     */
    public function getInBatchAnalytics(string $batchNo): array
    {
        // 1. Pareto lỗi (80/20)
        $pStmt = $this->db->prepare("
            SELECT d.defect_code, COALESCE(dc.display_name_vi, d.defect_code) AS label_vi, COUNT(*) AS cnt
            FROM inspections i
            INNER JOIN inspection_defects d ON d.inspection_id = i.id
            LEFT JOIN defect_catalog dc ON dc.code = d.defect_code
            WHERE i.batch_no = :bno AND d.is_false_positive = 0
            GROUP BY d.defect_code, dc.display_name_vi
            ORDER BY cnt DESC
        ");
        $pStmt->execute([':bno' => $batchNo]);
        $pRows = $pStmt->fetchAll();
        $totalDefects = array_sum(array_map(static fn($r) => (int)$r['cnt'], $pRows));
        $cum = 0;
        $pareto = ['labels' => [], 'counts' => [], 'cumulative_pct' => []];
        foreach ($pRows as $r) {
            $c = (int)$r['cnt'];
            $cum += $c;
            $lbl = (string)$r['label_vi'];
            if (strtolower($lbl) === strtolower((string)$r['defect_code'])) {
                $lbl = DefectTranslator::toVietnamese((string)$r['defect_code']);
            }
            $pareto['labels'][] = $lbl;
            $pareto['counts'][] = $c;
            $pareto['cumulative_pct'][] = $totalDefects > 0 ? round(($cum / $totalDefects) * 100, 1) : 0.0;
        }

        // 2. Run Chart / SPC theo thứ tự kiểm tra + 4. Breakdown kết quả + 5. Histogram diện tích
        $iStmt = $this->db->prepare("
            SELECT i.id, i.product_code, i.final_status, i.business_verdict, i.defect_count,
                   i.confidence_score, i.reviewed_by, i.original_image, i.created_at,
                   COALESCE((SELECT SUM(d.area_px) FROM inspection_defects d WHERE d.inspection_id = i.id AND d.is_false_positive = 0), 0) AS total_area_px,
                   COALESCE((SELECT SUM(CASE WHEN d.is_false_positive = 1 THEN 1 ELSE 0 END) FROM inspection_defects d WHERE d.inspection_id = i.id), 0) AS fp_count
            FROM inspections i
            WHERE i.batch_no = :bno
            ORDER BY i.id ASC
            LIMIT 200
        ");
        $iStmt->execute([':bno' => $batchNo]);
        $inspRows = $iStmt->fetchAll();

        $spcRun = ['seq_labels' => [], 'defect_counts' => [], 'confidences' => []];
        $breakdown = [
            'AUTO_PASS'         => 0,
            'UNCERTAIN'         => 0,
            'QC_OVERRIDE'       => 0,
            'FALSE_POSITIVE'    => 0,
            'FAIL_RULE'         => 0,
            'PASS_AFTER_REWORK' => 0,
        ];
        $areaHist = [
            '0% (OK)'  => 0,
            '0–1%'     => 0,
            '1–2.5%'   => 0,
            '2.5–5%'   => 0,
            '>5%'      => 0,
        ];

        foreach ($inspRows as $idx => $ir) {
            $spcRun['seq_labels'][] = '#' . ($idx + 1) . ' ' . substr((string)$ir['product_code'], -8);
            $spcRun['defect_counts'][] = (int)$ir['defect_count'];
            $spcRun['confidences'][] = round(((float)($ir['confidence_score'] ?? 0)) * 100, 1);

            $bv = (string)($ir['business_verdict'] ?? '');
            if ($bv === 'PASS_AFTER_REWORK') {
                $breakdown['PASS_AFTER_REWORK']++;
            } elseif ($bv === 'MANUAL_OVERRIDE' || $ir['reviewed_by'] !== null) {
                $breakdown['QC_OVERRIDE']++;
            } elseif ($bv === 'UNCERTAIN' || ($ir['final_status'] === 'DEFECT' && (float)($ir['confidence_score'] ?? 1) < 0.65)) {
                $breakdown['UNCERTAIN']++;
            } elseif ($ir['final_status'] === 'OK') {
                $breakdown['AUTO_PASS']++;
            } else {
                $breakdown['FAIL_RULE']++;
            }
            if ((int)$ir['fp_count'] > 0) {
                $breakdown['FALSE_POSITIVE'] += (int)$ir['fp_count'];
            }

            $absPath = EvidenceStorage::resolvePhysicalPath((string)$ir['original_image']);
            $dims = ($absPath && is_file($absPath)) ? @getimagesize($absPath) : false;
            $imgArea = (is_array($dims) && !empty($dims[0]) && !empty($dims[1])) ? max(1, (int)$dims[0] * (int)$dims[1]) : (640 * 640);
            $pct = ((int)$ir['total_area_px'] / $imgArea) * 100.0;
            if ($ir['final_status'] === 'OK' || $pct <= 0.0001) {
                $areaHist['0% (OK)']++;
            } elseif ($pct <= 1.0) {
                $areaHist['0–1%']++;
            } elseif ($pct <= 2.5) {
                $areaHist['1–2.5%']++;
            } elseif ($pct <= 5.0) {
                $areaHist['2.5–5%']++;
            } else {
                $areaHist['>5%']++;
            }
        }

        // Phả hệ tách / gộp lô
        $linStmt = $this->db->prepare("
            SELECT l.*, u.full_name AS actor_name
            FROM batch_lineages l
            LEFT JOIN users u ON u.id = l.created_by
            WHERE l.parent_batch_no = :bno1 OR l.child_batch_no = :bno2
            ORDER BY l.created_at DESC
        ");
        $linStmt->execute([':bno1' => $batchNo, ':bno2' => $batchNo]);
        $lineages = $linStmt->fetchAll();

        // Activity Feed hợp nhất (Audit Logs + NCR + Approvals)
        $feed = [];
        try {
            $aStmt = $this->db->prepare("
                SELECT a.*, u.full_name AS actor_name
                FROM batch_audit_logs a
                LEFT JOIN users u ON u.id = a.actor_id
                WHERE a.batch_no = :bno
                ORDER BY a.created_at DESC LIMIT 40
            ");
            $aStmt->execute([':bno' => $batchNo]);
            foreach ($aStmt->fetchAll() as $a) {
                $feed[] = [
                    'time'  => $a['created_at'],
                    'type'  => 'AUDIT',
                    'title' => $a['action'],
                    'actor' => $a['actor_name'] ?: 'System',
                    'note'  => (string)($a['reason'] ?? ''),
                    'hash'  => substr((string)$a['record_hash'], 0, 12),
                ];
            }
        } catch (\Throwable $e) {
        }

        try {
            $nStmt = $this->db->prepare("
                SELECT ncr_no, title, status, severity, disposition, created_at
                FROM nonconformances WHERE batch_no = :bno ORDER BY created_at DESC LIMIT 20
            ");
            $nStmt->execute([':bno' => $batchNo]);
            foreach ($nStmt->fetchAll() as $n) {
                $feed[] = [
                    'time'  => $n['created_at'],
                    'type'  => 'NCR',
                    'title' => "{$n['ncr_no']} ({$n['status']} / {$n['disposition']})",
                    'actor' => 'QMS NCR',
                    'note'  => (string)$n['title'],
                    'hash'  => null,
                ];
            }
        } catch (\Throwable $e) {
        }

        usort($feed, static fn($x, $y) => strcmp((string)$y['time'], (string)$x['time']));

        return [
            'pareto'            => $pareto,
            'spc_run'           => $spcRun,
            'verdict_breakdown' => $breakdown,
            'area_histogram'    => $areaHist,
            'lineages'          => $lineages,
            'activity_feed'     => $feed,
        ];
    }

    /**
     * Đánh giá ngưỡng tỷ lệ lỗi tối đa của lô (gọi Stored Procedure sp_evaluate_batch_hold)
     */
    public function evaluateBatchHold(string $batchNo, float $maxDefectPct = 10.0): array
    {
        try {
            $stmt = $this->db->prepare("CALL sp_evaluate_batch_hold(:batch_no, :max_pct)");
            $stmt->execute([
                ':batch_no' => $batchNo,
                ':max_pct'  => $maxDefectPct,
            ]);
            $result = $stmt->fetch();
            $stmt->closeCursor();
            return $result ?: [
                'batch_no'        => $batchNo,
                'total_inspected' => 0,
                'defect_count'    => 0,
                'defect_rate_pct' => 0.0,
            ];
        } catch (\Throwable $e) {
            $stmt = $this->db->prepare("
                SELECT COUNT(*) AS total_inspected,
                       SUM(CASE WHEN final_status = 'DEFECT' THEN 1 ELSE 0 END) AS defect_count
                FROM inspections
                WHERE batch_no = :batch_no
            ");
            $stmt->execute([':batch_no' => $batchNo]);
            $row = $stmt->fetch();
            $total = (int)($row['total_inspected'] ?? 0);
            $defects = (int)($row['defect_count'] ?? 0);
            $pct = $total > 0 ? round(($defects / $total) * 100, 2) : 0.0;
            if ($total > 0 && $pct > $maxDefectPct) {
                $upd = $this->db->prepare("UPDATE production_batches SET status = 'HOLD' WHERE batch_no = :batch_no");
                $upd->execute([':batch_no' => $batchNo]);
            }
            return [
                'batch_no'        => $batchNo,
                'total_inspected' => $total,
                'defect_count'    => $defects,
                'defect_rate_pct' => $pct,
            ];
        }
    }

    public function getDefectCatalog(): array
    {
        try {
            $stmt = $this->db->query("SELECT * FROM defect_catalog ORDER BY id ASC");
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function getPositionStats(string $batchNo): array
    {
        $stmt = $this->db->prepare("SELECT i.original_image, d.bbox_x1, d.bbox_x2 FROM inspections i JOIN inspection_defects d ON d.inspection_id = i.id WHERE i.batch_no = :batch_no AND i.final_status = 'DEFECT'");
        $stmt->execute([':batch_no' => $batchNo]);
        $stats = ['left_defects' => 0, 'center_defects' => 0, 'right_defects' => 0, 'dominant_defect_side' => 'NONE'];
        foreach ($stmt->fetchAll() as $defect) {
            $abs = EvidenceStorage::resolvePhysicalPath((string)$defect['original_image']);
            $size = ($abs !== null && is_file($abs)) ? @getimagesize($abs) : false;
            $width = is_array($size) ? (int)$size[0] : 0;
            $mid = ((float)$defect['bbox_x1'] + (float)$defect['bbox_x2']) / 2;
            $ratio = $width > 0 ? $mid / $width : 0.5;
            if ($ratio < 0.34) $stats['left_defects']++;
            elseif ($ratio > 0.66) $stats['right_defects']++;
            else $stats['center_defects']++;
        }
        $counts = ['LEFT' => $stats['left_defects'], 'CENTER' => $stats['center_defects'], 'RIGHT' => $stats['right_defects']];
        $max = max($counts);
        if ($max > 0) $stats['dominant_defect_side'] = array_search($max, $counts, true);
        return $stats;
    }

    private function getDefectBreakdown(string $batchNo): array
    {
        try {
            $stmt = $this->db->prepare("SELECT d.defect_code, COALESCE(c.display_name_vi, d.defect_code) AS defect_name, COUNT(*) AS occurrence_count FROM inspections i JOIN inspection_defects d ON d.inspection_id = i.id LEFT JOIN defect_catalog c ON c.code = d.defect_code WHERE i.batch_no = :batch_no AND d.is_false_positive = 0 GROUP BY d.defect_code, c.display_name_vi ORDER BY occurrence_count DESC, d.defect_code ASC LIMIT 1");
            $stmt->execute([':batch_no' => $batchNo]);
            $row = $stmt->fetch() ?: [];
            $code = (string)($row['defect_code'] ?? 'NONE');
            $rawName = (string)($row['defect_name'] ?? '');
            $viName = ($rawName !== '' && strtolower($rawName) !== strtolower($code))
                ? $rawName
                : DefectTranslator::toVietnamese($code);
            return [
                'top_defect_code'  => $code,
                'top_defect_name'  => $code === 'NONE' ? 'Chưa có lỗi' : $viName,
                'top_defect_count' => (int)($row['occurrence_count'] ?? 0),
            ];
        } catch (\Throwable $e) {
            return ['top_defect_code' => 'NONE', 'top_defect_name' => 'Chưa có lỗi', 'top_defect_count' => 0];
        }
    }

    public function getAssignableUsers(): array
    {
        try {
            $stmt = $this->db->query("SELECT id, full_name, role FROM users WHERE is_active = 1 ORDER BY full_name ASC");
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function saveActionPlan(array $data): int
    {
        $stmt = $this->db->prepare("INSERT INTO batch_action_plans (batch_no, recommended_action, reason, owner_id, due_date, status, created_by) VALUES (:batch_no, :action, :reason, :owner_id, :due_date, 'OPEN', :created_by)");
        $stmt->execute([
            ':batch_no' => $data['batch_no'], ':action' => $data['recommended_action'],
            ':reason' => $data['reason'], ':owner_id' => $data['owner_id'] ?: null,
            ':due_date' => $data['due_date'] ?: null, ':created_by' => $data['created_by'],
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function updateActionPlanStatus(int $id, string $status): bool
    {
        $stmt = $this->db->prepare("UPDATE batch_action_plans SET status = :status, completed_at = CASE WHEN :status2 = 'COMPLETED' THEN NOW() ELSE NULL END WHERE id = :id");
        return $stmt->execute([':status' => $status, ':status2' => $status, ':id' => $id]);
    }

    /**
     * Tự động khởi tạo Lô sản xuất nếu người dùng quét đơn lẻ/hàng loạt/camera với mã lô mới chưa có trong danh mục.
     */
    public function ensureBatchExists(string $batchNo, array $defaults = []): bool
    {
        $cleanNo = strtoupper(trim($batchNo));
        if ($cleanNo === '' || !preg_match('/^[A-Z0-9._-]{2,64}$/', $cleanNo)) {
            return false;
        }
        try {
            $chk = $this->db->prepare('SELECT id, batch_name FROM production_batches WHERE batch_no = :bno LIMIT 1');
            $chk->execute([':bno' => $cleanNo]);
            $existing = $chk->fetch();
            if ($existing) {
                if (empty($existing['batch_name']) && !empty($defaults['batch_name'])) {
                    $this->db->prepare('UPDATE production_batches SET batch_name = :bname WHERE id = :id')
                        ->execute([':bname' => trim((string)$defaults['batch_name']), ':id' => (int)$existing['id']]);
                }
                return false;
            }
            $this->create([
                'batch_no'          => $cleanNo,
                'batch_name'        => trim((string)($defaults['batch_name'] ?? '')) ?: ('Lô kiểm định ' . $cleanNo),
                'material_type'     => trim((string)($defaults['material_type'] ?? '')) ?: 'Bề mặt công nghiệp (Tự động khởi tạo khi quét)',
                'production_line'   => strtoupper(trim((string)($defaults['production_line'] ?? 'LINE-AUTO-01'))),
                'shift_code'        => in_array($defaults['shift_code'] ?? '', ['CA-SANG', 'CA-CHIEU', 'CA-DEM'], true) ? $defaults['shift_code'] : 'CA-SANG',
                'target_quantity'   => max(10, (int)($defaults['target_quantity'] ?? 100)),
                'inspector_lead_id' => !empty($defaults['inspector_lead_id']) ? (int)$defaults['inspector_lead_id'] : null,
                'notes'             => $defaults['notes'] ?? 'Tự động tạo từ luồng quét ảnh QC.',
                'status'            => 'IN_INSPECTION',
            ]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Đồng bộ các mã lô đang có trong bảng inspections nhưng chưa có dòng quản lý trong production_batches.
     */
    public function syncOrphanBatchesFromInspections(?int $actorId = null): int
    {
        try {
            $stmt = $this->db->query("
                SELECT i.batch_no, COUNT(*) AS cnt
                FROM inspections i
                LEFT JOIN production_batches pb ON pb.batch_no = i.batch_no
                WHERE i.batch_no IS NOT NULL
                  AND i.batch_no <> ''
                  AND i.batch_no <> 'UNIT-TEST'
                  AND pb.id IS NULL
                GROUP BY i.batch_no
            ");
            $synced = 0;
            foreach ($stmt->fetchAll() as $row) {
                $bno = (string)$row['batch_no'];
                $cnt = (int)$row['cnt'];
                if ($this->ensureBatchExists($bno, [
                    'batch_name'        => "Lô đồng bộ {$bno} ({$cnt} mẫu)",
                    'target_quantity'   => max(50, $cnt),
                    'inspector_lead_id' => $actorId,
                    'notes'             => 'Đồng bộ tự động từ lịch sử kiểm định ảnh.',
                ])) {
                    $synced++;
                }
            }
            return $synced;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Thống kê các ca kiểm định lẻ chưa được gán vào bất kỳ lô nào (batch_no IS NULL / rỗng).
     */
    public function getUnassignedInspectionStats(): array
    {
        try {
            $cnt = (int)$this->db->query("SELECT COUNT(*) FROM inspections WHERE batch_no IS NULL OR batch_no = ''")->fetchColumn();
            $recent = $this->db->query("
                SELECT id, product_code, final_status, created_at
                FROM inspections
                WHERE batch_no IS NULL OR batch_no = ''
                ORDER BY id DESC LIMIT 12
            ")->fetchAll();
            return ['count' => $cnt, 'recent' => $recent];
        } catch (\Throwable $e) {
            return ['count' => 0, 'recent' => []];
        }
    }

    /**
     * Gom các mẫu kiểm định chưa gán lô vào một Lô sản xuất (tự tạo lô nếu chưa có).
     */
    public function assignUnassignedToBatch(string $targetBatchNo, ?string $batchName, int $limit, int $actorId): int
    {
        $cleanNo = strtoupper(trim($targetBatchNo));
        if ($cleanNo === '' || !preg_match('/^[A-Z0-9._-]{2,64}$/', $cleanNo)) {
            return 0;
        }
        $limit = max(1, min(500, $limit));
        $this->ensureBatchExists($cleanNo, [
            'batch_name'        => $batchName,
            'inspector_lead_id' => $actorId,
            'target_quantity'   => max(50, $limit),
        ]);

        $idsStmt = $this->db->prepare("
            SELECT id FROM inspections
            WHERE batch_no IS NULL OR batch_no = ''
            ORDER BY id DESC LIMIT :lim
        ");
        $idsStmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $idsStmt->execute();
        $ids = $idsStmt->fetchAll(PDO::FETCH_COLUMN);
        if (empty($ids)) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $upd = $this->db->prepare("UPDATE inspections SET batch_no = ? WHERE id IN ({$placeholders})");
        $upd->execute(array_merge([$cleanNo], array_map('intval', $ids)));
        $moved = $upd->rowCount();

        $this->logBatchAudit($cleanNo, 'UNASSIGNED_ITEMS_GROUPED', null, ['assigned_count' => $moved], "Gom {$moved} mẫu lẻ chưa có lô vào {$cleanNo}", $actorId);
        return $moved;
    }

    /**
     * Nhân bản cấu hình một lô mẫu sang mã lô & tên lô mới (Clone Batch Template).
     */
    public function cloneBatch(int $sourceId, string $newBatchNo, string $newBatchName, int $actorId): array
    {
        $cleanNo = strtoupper(trim($newBatchNo));
        if (!preg_match('/^[A-Z0-9._-]{2,64}$/', $cleanNo)) {
            return ['success' => false, 'error' => 'Mã lô nhân bản chỉ gồm chữ, số, (- _ .) và dài 2–64 ký tự.'];
        }
        $stmt = $this->db->prepare('SELECT * FROM production_batches WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $sourceId]);
        $src = $stmt->fetch();
        if (!$src) {
            return ['success' => false, 'error' => 'Không tìm thấy lô mẫu để nhân bản.'];
        }
        try {
            $newId = $this->create([
                'batch_no'              => $cleanNo,
                'batch_name'            => trim($newBatchName) !== '' ? trim($newBatchName) : (($src['batch_name'] ?: $src['material_type']) . ' (Bản sao)'),
                'material_type'         => $src['material_type'],
                'po_number'             => $src['po_number'] ?? null,
                'material_lot'          => $src['material_lot'] ?? null,
                'supplier_name'         => $src['supplier_name'] ?? null,
                'production_line'       => $src['production_line'],
                'shift_code'            => $src['shift_code'],
                'target_quantity'       => (int)$src['target_quantity'],
                'inspector_lead_id'     => $actorId,
                'standard_id'           => $src['standard_id'] ?? null,
                'unit_cost_vnd'         => $src['unit_cost_vnd'] ?? 150000,
                'rework_unit_cost_vnd'  => $src['rework_unit_cost_vnd'] ?? 35000,
                'notes'                 => "Nhân bản cấu hình từ lô {$src['batch_no']}.",
                'status'                => 'IN_INSPECTION',
            ]);
            return ['success' => true, 'id' => $newId, 'batch_no' => $cleanNo];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Không thể nhân bản lô (mã lô mới có thể đã tồn tại).'];
        }
    }

    /**
     * Thao tác chuyển trạng thái hàng loạt trên nhiều lô đã chọn (Bulk Batch Action).
     */
    public function bulkTransition(array $batchIds, string $newStatus, int $actorId, string $reason): int
    {
        if (!in_array($newStatus, self::VALID_STATUSES, true) || empty($batchIds)) {
            return 0;
        }
        $updated = 0;
        foreach ($batchIds as $rawId) {
            $id = (int)$rawId;
            if ($id > 0 && $this->updateStatus($id, $newStatus, $actorId, $reason ?: "Thao tác hàng loạt -> {$newStatus}")) {
                $updated++;
            }
        }
        return $updated;
    }

    /**
     * Xóa lô nháp trống (chỉ cho phép khi có 0 mẫu kiểm định), nếu đã có mẫu thì chuyển sang ARCHIVED.
     */
    public function deleteOrArchiveBatch(int $id, int $actorId, string $reason): array
    {
        $stmt = $this->db->prepare('SELECT * FROM production_batches WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $batch = $stmt->fetch();
        if (!$batch) {
            return ['success' => false, 'error' => 'Không tìm thấy lô sản xuất.'];
        }
        $cntStmt = $this->db->prepare('SELECT COUNT(*) FROM inspections WHERE batch_no = :bno');
        $cntStmt->execute([':bno' => $batch['batch_no']]);
        $cnt = (int)$cntStmt->fetchColumn();

        if ($cnt === 0 && in_array((string)$batch['status'], ['DRAFT', 'IN_INSPECTION', 'IN_PROGRESS'], true)) {
            $this->db->prepare('DELETE FROM production_batches WHERE id = :id')->execute([':id' => $id]);
            $this->logBatchAudit((string)$batch['batch_no'], 'BATCH_DRAFT_DELETED', ['batch_no' => $batch['batch_no']], null, $reason ?: 'Xóa lô trống 0 mẫu', $actorId);
            return ['success' => true, 'mode' => 'DELETED'];
        }

        $this->transitionByBatchNo((string)$batch['batch_no'], 'ARCHIVED', $actorId, $reason ?: 'Lưu trữ lô đã phát sinh dữ liệu kiểm định');
        return ['success' => true, 'mode' => 'ARCHIVED'];
    }
}
