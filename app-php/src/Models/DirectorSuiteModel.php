<?php

namespace App\Models;

use App\Config\Database;
use App\Services\CompanySettingsService;
use PDO;

class DirectorSuiteModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    // =========================================================================
    // 1. ĐƠN HÀNG KHÁCH HÀNG (CUSTOMER PO ORDERS) & CẢNH BÁO TRỄ HẠN
    // =========================================================================

    public function getCustomerOrdersWithProgress(): array
    {
        try {
            $orders = $this->db->query('SELECT * FROM customer_orders ORDER BY due_date ASC, id DESC')->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }

        $today = strtotime(date('Y-m-d'));
        foreach ($orders as &$o) {
            $po = (string)$o['po_number'];
            $bStmt = $this->db->prepare("
                SELECT b.batch_no, b.status AS batch_status, b.target_quantity,
                       COUNT(i.id) AS total_scanned,
                       SUM(CASE WHEN i.final_status = 'OK' THEN 1 ELSE 0 END) AS ok_cnt,
                       SUM(CASE WHEN i.final_status = 'DEFECT' THEN 1 ELSE 0 END) AS defect_cnt
                FROM production_batches b
                LEFT JOIN inspections i ON i.batch_no = b.batch_no
                WHERE b.po_number = :po
                GROUP BY b.id, b.batch_no, b.status, b.target_quantity
            ");
            $bStmt->execute([':po' => $po]);
            $batches = $bStmt->fetchAll();

            $okQty = 0;
            $defectQty = 0;
            $holdBatches = 0;
            foreach ($batches as $b) {
                $okQty += (int)$b['ok_cnt'];
                $defectQty += (int)$b['defect_cnt'];
                if (($b['batch_status'] ?? '') === 'HOLD') {
                    $holdBatches++;
                }
            }

            $orderedQty = max(1, (int)$o['ordered_qty']);
            $remainingQty = max(0, $orderedQty - $okQty);
            $progressPct = min(100, round(($okQty / $orderedQty) * 100, 1));
            $dueTs = strtotime((string)$o['due_date']);
            $daysLeft = (int)floor(($dueTs - $today) / 86400);
            $isAtRisk = ($remainingQty > 0) && ($daysLeft <= 2 || $holdBatches > 0);

            $o['batches']       = $batches;
            $o['batch_count']   = count($batches);
            $o['ok_qty']        = $okQty;
            $o['defect_qty']    = $defectQty;
            $o['hold_batches']  = $holdBatches;
            $o['remaining_qty'] = $remainingQty;
            $o['progress_pct']  = $progressPct;
            $o['days_left']     = $daysLeft;
            $o['is_at_risk']    = $isAtRisk;
            $o['order_value']   = $orderedQty * (int)$o['unit_price_vnd'];
        }
        unset($o);

        return $orders;
    }

    public function createCustomerOrder(array $data, int $userId): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO customer_orders
            (po_number, customer_name, product_spec, ordered_qty, unit_price_vnd, due_date, priority, status, notes, created_by)
            VALUES
            (:po, :cust, :spec, :qty, :price, :due, :prio, 'IN_PROGRESS', :notes, :uid)
        ");
        $stmt->execute([
            ':po'    => strtoupper(trim((string)$data['po_number'])),
            ':cust'  => trim((string)$data['customer_name']),
            ':spec'  => trim((string)($data['product_spec'] ?? 'Thép tấm tiêu chuẩn')),
            ':qty'   => max(1, (int)($data['ordered_qty'] ?? 100)),
            ':price' => max(1000, (int)($data['unit_price_vnd'] ?? 350000)),
            ':due'   => (string)$data['due_date'],
            ':prio'  => in_array($data['priority'] ?? 'NORMAL', ['NORMAL', 'HIGH', 'URGENT'], true) ? $data['priority'] : 'NORMAL',
            ':notes' => trim((string)($data['notes'] ?? '')) ?: null,
            ':uid'   => $userId,
        ]);
        return (int)$this->db->lastInsertId();
    }

    // =========================================================================
    // 2. BÁO CÁO SÁNG GIÁM ĐỐC (TIỀN, TIẾN ĐỘ, CA/CHUYỀN LỖI, CHỜ DUYỆT)
    // =========================================================================

    public function getExecutiveSummary(): array
    {
        $cfg = CompanySettingsService::get();
        $unitPrice = (int)($cfg['default_unit_price_vnd'] ?? 350000);
        $reworkCost = (int)($cfg['default_rework_cost_vnd'] ?? 85000);

        $defectTotal = 0;
        $defect7d = 0;
        $ok7d = 0;
        try {
            $r = $this->db->query("
                SELECT
                    SUM(CASE WHEN final_status = 'DEFECT' THEN 1 ELSE 0 END) AS def_all,
                    SUM(CASE WHEN final_status = 'DEFECT' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS def_7d,
                    SUM(CASE WHEN final_status = 'OK' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS ok_7d
                FROM inspections
            ")->fetch();
            $defectTotal = (int)($r['def_all'] ?? 0);
            $defect7d = (int)($r['def_7d'] ?? 0);
            $ok7d = (int)($r['ok_7d'] ?? 0);
        } catch (\Throwable $e) {
        }

        // Ước tính thiệt hại tài chính: 40% hủy (đơn giá đầy đủ) + 60% sửa lại (chi phí rework)
        $estimatedLoss7d = (int)round($defect7d * (0.4 * $unitPrice + 0.6 * $reworkCost));
        $estimatedLossTotal = (int)round($defectTotal * (0.4 * $unitPrice + 0.6 * $reworkCost));

        // Số việc chờ Giám đốc duyệt
        $holdBatches = [];
        $openNcrCount = 0;
        $openComplaintsCount = 0;
        $openMaintCount = 0;
        try {
            $holdBatches = $this->db->query("
                SELECT id, batch_no, batch_name, po_number, production_line, shift_code AS shift_name, target_quantity
                FROM production_batches WHERE status = 'HOLD' ORDER BY id DESC LIMIT 10
            ")->fetchAll();
        } catch (\Throwable $e) {
        }
        try {
            $openNcrCount = (int)$this->db->query("SELECT COUNT(*) FROM nonconformances WHERE status NOT IN ('CLOSED', 'CANCELLED')")->fetchColumn();
        } catch (\Throwable $e) {
        }
        try {
            $openComplaintsCount = (int)$this->db->query("SELECT COUNT(*) FROM customer_complaints WHERE status IN ('OPEN', 'INVESTIGATING')")->fetchColumn();
        } catch (\Throwable $e) {
        }
        try {
            $openMaintCount = (int)$this->db->query("SELECT COUNT(*) FROM maintenance_tickets WHERE status IN ('OPEN', 'IN_REPAIR')")->fetchColumn();
        } catch (\Throwable $e) {
        }

        // Bảng xếp hạng KPI theo Ca / Dây chuyền (Thưởng / Phạt)
        $shiftKpi = $this->getShiftKpiRanking();
        $worstShift = null;
        foreach ($shiftKpi as $sk) {
            if ($sk['total_inspected'] > 0 && ($worstShift === null || $sk['defect_rate_pct'] > $worstShift['defect_rate_pct'])) {
                $worstShift = $sk;
            }
        }

        $orders = $this->getCustomerOrdersWithProgress();
        $atRiskOrders = array_values(array_filter($orders, static fn($o) => !empty($o['is_at_risk'])));

        return [
            'estimated_loss_7d_vnd'    => $estimatedLoss7d,
            'estimated_loss_total_vnd' => $estimatedLossTotal,
            'defect_7d'                => $defect7d,
            'ok_7d'                    => $ok7d,
            'pass_rate_7d'             => ($ok7d + $defect7d) > 0 ? round(($ok7d / ($ok7d + $defect7d)) * 100, 1) : 100.0,
            'orders'                   => $orders,
            'at_risk_orders'           => $atRiskOrders,
            'at_risk_orders_count'     => count($atRiskOrders),
            'hold_batches'             => $holdBatches,
            'hold_batches_count'       => count($holdBatches),
            'open_ncr_count'           => $openNcrCount,
            'open_complaints_count'    => $openComplaintsCount,
            'open_maint_count'         => $openMaintCount,
            'pending_approvals_total'  => count($holdBatches) + $openNcrCount + $openComplaintsCount,
            'shift_kpi'                => $shiftKpi,
            'worst_shift'              => $worstShift,
        ];
    }

    /**
     * Bảng xếp hạng KPI theo Ca & Dây chuyền phục vụ Thưởng / Phạt cuối tháng
     */
    public function getShiftKpiRanking(): array
    {
        try {
            $rows = $this->db->query("
                SELECT
                    COALESCE(b.production_line, 'CHUYEN-CHUNG') AS production_line,
                    COALESCE(b.shift_code, 'CA-CHUNG') AS shift_name,
                    COUNT(i.id) AS total_inspected,
                    SUM(CASE WHEN i.final_status = 'OK' THEN 1 ELSE 0 END) AS ok_cnt,
                    SUM(CASE WHEN i.final_status = 'DEFECT' THEN 1 ELSE 0 END) AS defect_cnt
                FROM inspections i
                LEFT JOIN production_batches b ON b.batch_no = i.batch_no
                GROUP BY COALESCE(b.production_line, 'CHUYEN-CHUNG'), COALESCE(b.shift_code, 'CA-CHUNG')
                ORDER BY total_inspected DESC
            ")->fetchAll();

            $cfg = CompanySettingsService::get();
            $unitPrice = (int)($cfg['default_unit_price_vnd'] ?? 350000);
            $reworkCost = (int)($cfg['default_rework_cost_vnd'] ?? 85000);

            foreach ($rows as &$r) {
                $tot = max(1, (int)$r['total_inspected']);
                $ok = (int)$r['ok_cnt'];
                $def = (int)$r['defect_cnt'];
                $passRate = round(($ok / $tot) * 100, 1);
                $defRate = round(($def / $tot) * 100, 1);
                $r['pass_rate_pct'] = $passRate;
                $r['defect_rate_pct'] = $defRate;
                $r['est_loss_vnd'] = (int)round($def * (0.4 * $unitPrice + 0.6 * $reworkCost));
                if ($passRate >= 98.0) {
                    $r['kpi_tier'] = 'THƯỞNG KPI (Hạng A)';
                    $r['kpi_badge'] = 'status-ok';
                } elseif ($passRate >= 92.0) {
                    $r['kpi_tier'] = 'ĐẠT CHUẨN (Hạng B)';
                    $r['kpi_badge'] = 'status-neutral';
                } else {
                    $r['kpi_tier'] = 'NHẮC NHỞ / ĐÀO TẠO LẠI (Hạng C)';
                    $r['kpi_badge'] = 'status-defect';
                }
            }
            unset($r);
            return $rows;
        } catch (\Throwable $e) {
            return [];
        }
    }

    // =========================================================================
    // 3. PHIẾU GỌI TỔ BẢO TRÌ MÁY & ĐO THỜI GIAN DỪNG MÁY (DOWNTIME)
    // =========================================================================

    public function getMaintenanceTickets(int $limit = 50): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT m.*, u.full_name AS reporter_name
                FROM maintenance_tickets m
                LEFT JOIN users u ON u.id = m.reported_by
                ORDER BY FIELD(m.status, 'OPEN', 'IN_REPAIR', 'RESOLVED'), m.id DESC
                LIMIT :lim
            ");
            $stmt->bindValue(':lim', max(1, min(200, $limit)), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function createMaintenanceTicket(array $data, int $userId): string
    {
        $code = 'MT-' . date('Ymd-His');
        $stmt = $this->db->prepare("
            INSERT INTO maintenance_tickets
            (ticket_code, production_line, equipment_name, batch_no, issue_summary, severity, status, reported_by, assigned_team, started_at)
            VALUES
            (:code, :line, :equip, :bno, :issue, :sev, 'OPEN', :uid, :team, NOW())
        ");
        $stmt->execute([
            ':code'  => $code,
            ':line'  => trim((string)($data['production_line'] ?? 'LINE-STEEL-01')),
            ':equip' => trim((string)($data['equipment_name'] ?? 'Trục cán / Con lăn')),
            ':bno'   => trim((string)($data['batch_no'] ?? '')) ?: null,
            ':issue' => trim((string)($data['issue_summary'] ?? 'Lỗi bề mặt lặp lại bất thường, cần kiểm tra trục máy')),
            ':sev'   => in_array($data['severity'] ?? 'HIGH', ['MEDIUM', 'HIGH', 'CRITICAL'], true) ? $data['severity'] : 'HIGH',
            ':uid'   => $userId,
            ':team'  => trim((string)($data['assigned_team'] ?? 'Tổ Bảo trì Cơ điện')),
        ]);
        return $code;
    }

    public function resolveMaintenanceTicket(int $id, string $note): bool
    {
        $stmt = $this->db->prepare("
            UPDATE maintenance_tickets
            SET status = 'RESOLVED',
                resolved_at = NOW(),
                downtime_minutes = GREATEST(1, TIMESTAMPDIFF(MINUTE, started_at, NOW())),
                resolution_note = :note
            WHERE id = :id
        ");
        return $stmt->execute([
            ':note' => trim($note) ?: 'Đã căn chỉnh và chạy thử đạt chuẩn.',
            ':id'   => $id,
        ]);
    }

    public function getDowntimeSummaryByLine(): array
    {
        try {
            return $this->db->query("
                SELECT production_line,
                       COUNT(*) AS ticket_count,
                       SUM(CASE WHEN status = 'RESOLVED' THEN downtime_minutes ELSE GREATEST(1, TIMESTAMPDIFF(MINUTE, started_at, NOW())) END) AS total_downtime_min
                FROM maintenance_tickets
                GROUP BY production_line
                ORDER BY total_downtime_min DESC
                LIMIT 6
            ")->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    // =========================================================================
    // 4. SỔ KHIẾU NẠI KHÁCH HÀNG (RMA) & ĐỐI CHẤT ẢNH GỐC XUẤT XƯỞNG
    // =========================================================================

    public function getComplaints(int $limit = 50): array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT c.*, u.full_name AS handler_name
                FROM customer_complaints c
                LEFT JOIN users u ON u.id = c.handled_by
                ORDER BY FIELD(c.status, 'OPEN', 'INVESTIGATING', 'RESOLVED', 'CLOSED'), c.id DESC
                LIMIT :lim
            ");
            $stmt->bindValue(':lim', max(1, min(200, $limit)), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function createComplaint(array $data, int $userId): string
    {
        $code = 'RMA-' . date('Ymd-His');
        $stmt = $this->db->prepare("
            INSERT INTO customer_complaints
            (complaint_code, customer_name, po_number, batch_no, product_code, claimed_qty, claim_amount_vnd, complaint_desc, status, handled_by)
            VALUES
            (:code, :cust, :po, :bno, :pcode, :qty, :amt, :desc, 'INVESTIGATING', :uid)
        ");
        $stmt->execute([
            ':code'  => $code,
            ':cust'  => trim((string)$data['customer_name']),
            ':po'    => trim((string)($data['po_number'] ?? '')) ?: null,
            ':bno'   => trim((string)$data['batch_no']),
            ':pcode' => trim((string)($data['product_code'] ?? '')) ?: null,
            ':qty'   => max(1, (int)($data['claimed_qty'] ?? 1)),
            ':amt'   => max(0, (int)($data['claim_amount_vnd'] ?? 0)),
            ':desc'  => trim((string)$data['complaint_desc']),
            ':uid'   => $userId,
        ]);
        return $code;
    }

    public function updateComplaintResolution(int $id, string $attribution, string $status, string $note): bool
    {
        $validAttr = ['UNDER_INVESTIGATION', 'FACTORY_FAULT', 'SHIPPING_FAULT', 'CUSTOMER_MISUSE', 'REJECTED'];
        $validStatus = ['OPEN', 'INVESTIGATING', 'RESOLVED', 'CLOSED'];
        $stmt = $this->db->prepare("
            UPDATE customer_complaints
            SET fault_attribution = :attr,
                status = :st,
                resolution_note = :note
            WHERE id = :id
        ");
        return $stmt->execute([
            ':attr' => in_array($attribution, $validAttr, true) ? $attribution : 'UNDER_INVESTIGATION',
            ':st'   => in_array($status, $validStatus, true) ? $status : 'INVESTIGATING',
            ':note' => trim($note) ?: null,
            ':id'   => $id,
        ]);
    }

    /**
     * Đối chất tức thì cho Khiếu nại: lôi ra thông tin Lô, Nhà cung cấp phôi, Ca sản xuất và ảnh chụp gốc lúc xuất xưởng
     */
    public function lookupDepartureEvidence(string $batchNo, ?string $productCode = null): array
    {
        $batch = null;
        try {
            $bStmt = $this->db->prepare('SELECT * FROM production_batches WHERE batch_no = :bno LIMIT 1');
            $bStmt->execute([':bno' => $batchNo]);
            $batch = $bStmt->fetch() ?: null;
        } catch (\Throwable $e) {
        }

        $samples = [];
        try {
            if ($productCode !== null && trim($productCode) !== '') {
                $sStmt = $this->db->prepare("
                    SELECT i.*, u.full_name AS operator_name, r.full_name AS reviewer_name
                    FROM inspections i
                    LEFT JOIN users u ON u.id = i.operator_id
                    LEFT JOIN users r ON r.id = i.reviewed_by
                    WHERE i.batch_no = :bno OR i.product_code = :pc
                    ORDER BY i.created_at DESC LIMIT 12
                ");
                $sStmt->execute([':bno' => $batchNo, ':pc' => trim($productCode)]);
            } else {
                $sStmt = $this->db->prepare("
                    SELECT i.*, u.full_name AS operator_name, r.full_name AS reviewer_name
                    FROM inspections i
                    LEFT JOIN users u ON u.id = i.operator_id
                    LEFT JOIN users r ON r.id = i.reviewed_by
                    WHERE i.batch_no = :bno
                    ORDER BY i.created_at DESC LIMIT 12
                ");
                $sStmt->execute([':bno' => $batchNo]);
            }
            $samples = array_map([ProductModel::class, 'hydrateMediaRow'], $sStmt->fetchAll());
        } catch (\Throwable $e) {
        }

        return [
            'batch'   => $batch,
            'samples' => $samples,
        ];
    }
}
