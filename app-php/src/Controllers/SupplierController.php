<?php

namespace App\Controllers;

use App\Config\Database;
use App\Services\ApprovalService;
use App\Services\SecurityHelper;
use PDO;

class SupplierController
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function index(): void
    {
        $user = AuthController::requireAuth();
        $message = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF).';
            } elseif (isset($_POST['create_supplier'])) {
                if (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                    $error = 'Chỉ QC Lead, QA Manager hoặc Admin được thêm nhà cung cấp.';
                } else {
                    $code = strtoupper(trim((string)($_POST['supplier_code'] ?? '')));
                    $name = trim((string)($_POST['supplier_name'] ?? ''));
                    if (!preg_match('/^[A-Z0-9_-]{3,32}$/', $code) || $name === '') {
                        $error = 'Mã nhà cung cấp (3–32 ký tự) và tên nhà cung cấp không hợp lệ.';
                    } else {
                        try {
                            $stmt = $this->db->prepare("
                                INSERT INTO suppliers (supplier_code, supplier_name, material_category, contact_email, lead_time_days, manual_status, notes)
                                VALUES (:code, :name, :cat, :email, :lead, :st, :notes)
                            ");
                            $stmt->execute([
                                ':code'  => $code,
                                ':name'  => $name,
                                ':cat'   => trim((string)($_POST['material_category'] ?? 'Phôi công nghiệp')),
                                ':email' => trim((string)($_POST['contact_email'] ?? '')) ?: null,
                                ':lead'  => max(1, (int)($_POST['lead_time_days'] ?? 7)),
                                ':st'    => in_array($_POST['manual_status'] ?? '', ['APPROVED', 'PROBATION', 'BLACKLIST'], true) ? $_POST['manual_status'] : 'APPROVED',
                                ':notes' => trim((string)($_POST['notes'] ?? '')) ?: null,
                            ]);
                            $message = "Đã đăng ký nhà cung cấp {$code} ({$name}) vào danh mục IQC.";
                        } catch (\Throwable $e) {
                            $error = 'Mã nhà cung cấp đã tồn tại.';
                        }
                    }
                }
            } elseif (isset($_POST['update_supplier_status'])) {
                if (!ApprovalService::hasMinRole($user, 'qa_manager')) {
                    $error = 'Chỉ QA Manager hoặc Admin được đổi trạng thái phê duyệt Nhà cung cấp (Approved / Probation / Blacklist).';
                } else {
                    $sid = (int)($_POST['supplier_id'] ?? 0);
                    $mst = (string)($_POST['manual_status'] ?? 'APPROVED');
                    if (in_array($mst, ['APPROVED', 'PROBATION', 'BLACKLIST'], true)) {
                        $this->db->prepare('UPDATE suppliers SET manual_status = :st WHERE id = :id')
                            ->execute([':st' => $mst, ':id' => $sid]);
                        $message = "Đã cập nhật trạng thái IQC Nhà cung cấp #{$sid} sang {$mst}.";
                    }
                }
            }
        }

        $scorecards = $this->getSupplierScorecards();
        require __DIR__ . '/../../templates/qms/suppliers.php';
    }

    public function getSupplierScorecards(): array
    {
        try {
            $rows = $this->db->query("
                SELECT s.*,
                       COUNT(DISTINCT pb.id) AS total_batches,
                       SUM(CASE WHEN pb.status = 'HOLD' THEN 1 ELSE 0 END) AS hold_batches,
                       COUNT(i.id) AS total_inspected,
                       SUM(CASE WHEN i.final_status = 'DEFECT' THEN 1 ELSE 0 END) AS defect_items,
                       (SELECT COUNT(*) FROM nonconformances n
                        INNER JOIN production_batches pb2 ON pb2.batch_no = n.batch_no
                        WHERE (pb2.supplier_id = s.id OR pb2.supplier_name = s.supplier_name) AND n.disposition = 'RETURN_TO_VENDOR') AS rtv_ncr_count
                FROM suppliers s
                LEFT JOIN production_batches pb ON (pb.supplier_id = s.id OR pb.supplier_name = s.supplier_name)
                LEFT JOIN inspections i ON i.batch_no = pb.batch_no
                GROUP BY s.id
                ORDER BY s.supplier_code ASC
            ")->fetchAll();
        } catch (\Throwable $e) {
            $rows = $this->db->query("
                SELECT s.*,
                       COUNT(DISTINCT pb.id) AS total_batches,
                       SUM(CASE WHEN pb.status = 'HOLD' THEN 1 ELSE 0 END) AS hold_batches,
                       COUNT(i.id) AS total_inspected,
                       SUM(CASE WHEN i.final_status = 'DEFECT' THEN 1 ELSE 0 END) AS defect_items,
                       (SELECT COUNT(*) FROM nonconformances n
                        INNER JOIN production_batches pb2 ON pb2.batch_no = n.batch_no
                        WHERE pb2.supplier_name = s.supplier_name AND n.disposition = 'RETURN_TO_VENDOR') AS rtv_ncr_count
                FROM suppliers s
                LEFT JOIN production_batches pb ON pb.supplier_name = s.supplier_name
                LEFT JOIN inspections i ON i.batch_no = pb.batch_no
                GROUP BY s.id
                ORDER BY s.supplier_code ASC
            ")->fetchAll();
        }

        foreach ($rows as &$r) {
            $insp = (int)($r['total_inspected'] ?? 0);
            $def = (int)($r['defect_items'] ?? 0);
            $rtv = (int)($r['rtv_ncr_count'] ?? 0);
            $hold = (int)($r['hold_batches'] ?? 0);
            $defRate = $insp > 0 ? round(($def / $insp) * 100.0, 2) : 0.0;

            $score = max(0, round(100.0 - ($defRate * 1.4) - ($rtv * 15) - ($hold * 6), 1));
            if ($r['manual_status'] === 'BLACKLIST' || $rtv >= 2 || $score < 45) {
                $grade = 'BLACKLIST';
            } elseif ($score >= 85) {
                $grade = 'A';
            } elseif ($score >= 70) {
                $grade = 'B';
            } else {
                $grade = 'C';
            }

            $r['defect_rate_pct'] = $defRate;
            $r['quality_score'] = $score;
            $r['auto_grade'] = $grade;
        }
        unset($r);
        return $rows;
    }
}
