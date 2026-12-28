<?php

namespace App\Controllers;

use App\Models\BatchModel;
use App\Models\DirectorSuiteModel;
use App\Services\AlertNotifierService;
use App\Services\ApprovalService;
use App\Services\CompanySettingsService;
use App\Services\SecurityHelper;

class DirectorController
{
    private DirectorSuiteModel $model;

    public function __construct()
    {
        $this->model = new DirectorSuiteModel();
    }

    /**
     * #1 Báo cáo Sáng cho Giám đốc + #3 Đơn hàng PO + #6 Tổ Bảo trì & Bảng KPI Thưởng/Phạt
     */
    public function executive(): void
    {
        $user = AuthController::requireAuth();
        $message = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF). Vui lòng tải lại trang.';
            } elseif (isset($_POST['create_order'])) {
                $po = trim((string)($_POST['po_number'] ?? ''));
                $cust = trim((string)($_POST['customer_name'] ?? ''));
                $due = trim((string)($_POST['due_date'] ?? ''));
                if ($po === '' || $cust === '' || $due === '') {
                    $error = 'Vui lòng nhập đủ Số đơn hàng (PO), Tên khách hàng và Hạn giao.';
                } else {
                    try {
                        $this->model->createCustomerOrder($_POST, (int)$user['id']);
                        $message = "Đã tạo đơn hàng khách hàng {$po} ({$cust}) thành công.";
                    } catch (\Throwable $e) {
                        $error = 'Không thể tạo đơn hàng (số PO có thể đã tồn tại).';
                    }
                }
            } elseif (isset($_POST['create_maintenance'])) {
                $line = trim((string)($_POST['production_line'] ?? 'LINE-STEEL-01'));
                $equip = trim((string)($_POST['equipment_name'] ?? 'Trục cán chính'));
                $issue = trim((string)($_POST['issue_summary'] ?? ''));
                if ($issue === '') {
                    $error = 'Vui lòng mô tả sự cố máy cần gọi Tổ Bảo trì.';
                } else {
                    $code = $this->model->createMaintenanceTicket($_POST, (int)$user['id']);
                    AlertNotifierService::notify(
                        'MAINTENANCE_DISPATCH',
                        "Gọi Tổ Bảo trì [{$code}] — {$line}",
                        "Thiết bị: {$equip}. Sự cố: {$issue}",
                        'CRITICAL'
                    );
                    $message = "Đã tạo phiếu gọi Tổ Bảo trì {$code} và bắn cảnh báo tới quản đốc.";
                }
            } elseif (isset($_POST['resolve_maintenance'])) {
                $id = (int)($_POST['ticket_id'] ?? 0);
                $note = trim((string)($_POST['resolution_note'] ?? 'Đã sửa xong & chạy thử đạt chuẩn'));
                if ($id > 0 && $this->model->resolveMaintenanceTicket($id, $note)) {
                    $message = "Đã đóng phiếu bảo trì #{$id} và ghi nhận thời gian dừng máy (Downtime).";
                }
            } elseif (isset($_POST['test_alert'])) {
                $ch = trim((string)($_POST['alert_channel'] ?? 'ZALO'));
                $res = AlertNotifierService::notify(
                    'DIRECTOR_TEST_ALERT',
                    'Cảnh báo kiểm thử hệ thống Zalo/Telegram',
                    'Xưởng đang kiểm thử luồng bắn tin tự động cho Ban Giám đốc & Quản đốc.',
                    'WARNING',
                    $ch
                );
                $st = $res[0]['status'] ?? 'SIMULATED';
                $message = "Đã gửi cảnh báo thử nghiệm qua kênh {$ch} (Trạng thái: {$st}).";
            }
        }

        $company = CompanySettingsService::get();
        $summary = $this->model->getExecutiveSummary();
        $maintenanceTickets = $this->model->getMaintenanceTickets(20);
        $downtimeByLine = $this->model->getDowntimeSummaryByLine();
        $recentAlerts = AlertNotifierService::getRecentDispatches(10);

        require __DIR__ . '/../../templates/director/executive.php';
    }

    /**
     * Xuất Excel (CSV) Bảng xếp hạng KPI Thưởng / Phạt theo Ca & Dây chuyền
     */
    public function exportKpiCsv(): void
    {
        AuthController::requireAuth();
        $rows = $this->model->getShiftKpiRanking();
        $filename = 'bang_kpi_thuong_phat_theo_ca_' . date('Ymd_His') . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');

        $out = fopen('php://output', 'w');
        fputs($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Dây chuyền', 'Ca sản xuất', 'Tổng đã quét', 'Số đạt (OK)', 'Số lỗi (NG)', 'Tỷ lệ đạt (%)', 'Thiệt hại ước tính (VNĐ)', 'Xếp loại KPI Thưởng/Phạt']);
        foreach ($rows as $r) {
            fputcsv($out, [
                SecurityHelper::sanitizeCsvCell((string)$r['production_line']),
                SecurityHelper::sanitizeCsvCell((string)$r['shift_name']),
                (int)$r['total_inspected'],
                (int)$r['ok_cnt'],
                (int)$r['defect_cnt'],
                (float)$r['pass_rate_pct'],
                (int)$r['est_loss_vnd'],
                SecurityHelper::sanitizeCsvCell((string)$r['kpi_tier']),
            ]);
        }
        fclose($out);
        exit;
    }

    /**
     * #7 Sổ Khiếu nại Khách hàng (RMA) & Đối chất ảnh gốc xuất xưởng
     */
    public function complaints(): void
    {
        $user = AuthController::requireAuth();
        $message = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF).';
            } elseif (isset($_POST['create_complaint'])) {
                $cust = trim((string)($_POST['customer_name'] ?? ''));
                $bno = trim((string)($_POST['batch_no'] ?? ''));
                $desc = trim((string)($_POST['complaint_desc'] ?? ''));
                if ($cust === '' || $bno === '' || $desc === '') {
                    $error = 'Vui lòng nhập Tên khách hàng, Mã lô và Nội dung khiếu nại.';
                } else {
                    $code = $this->model->createComplaint($_POST, (int)$user['id']);
                    AlertNotifierService::notify(
                        'CUSTOMER_COMPLAINT',
                        "Khiếu nại khách hàng mới [{$code}] — {$cust}",
                        "Lô {$bno}: {$desc}",
                        'CRITICAL'
                    );
                    $message = "Đã tiếp nhận hồ sơ khiếu nại {$code} cho lô {$bno}.";
                }
            } elseif (isset($_POST['resolve_complaint'])) {
                $id = (int)($_POST['complaint_id'] ?? 0);
                $attr = (string)($_POST['fault_attribution'] ?? 'UNDER_INVESTIGATION');
                $st = (string)($_POST['status'] ?? 'INVESTIGATING');
                $note = (string)($_POST['resolution_note'] ?? '');
                if ($id > 0 && $this->model->updateComplaintResolution($id, $attr, $st, $note)) {
                    $message = "Đã cập nhật kết luận đối chất cho hồ sơ khiếu nại #{$id}.";
                }
            }
        }

        $lookupBatch = trim((string)($_GET['lookup_batch'] ?? ''));
        $lookupProduct = trim((string)($_GET['lookup_product'] ?? ''));
        $evidence = $lookupBatch !== '' ? $this->model->lookupDepartureEvidence($lookupBatch, $lookupProduct) : null;
        $complaints = $this->model->getComplaints(50);
        $batches = (new BatchModel())->getAllWithStats();

        require __DIR__ . '/../../templates/director/complaints.php';
    }

    /**
     * #7 Cài đặt Thương hiệu Công ty & #2 Kênh Cảnh báo Zalo / Telegram / Email
     */
    public function companySettings(): void
    {
        $user = AuthController::requireAuth();
        $message = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF).';
            } elseif (!in_array($user['role'] ?? '', ['admin', 'qa_manager', 'qc_lead'], true)) {
                $error = 'Chỉ Ban Giám đốc / Quản trị / Trưởng nhóm QA mới được đổi cài đặt công ty.';
            } elseif (isset($_POST['save_company'])) {
                CompanySettingsService::update($_POST);
                SecurityHelper::logSecurityEvent('COMPANY_SETTINGS_UPDATED', 'by=' . ($user['username'] ?? 'admin'));
                $message = 'Đã lưu thông tin thương hiệu Công ty, đơn giá thiệt hại & kênh cảnh báo Zalo/Telegram.';
            } elseif (isset($_POST['send_test_alert'])) {
                $ch = (string)($_POST['channel'] ?? 'ZALO');
                $res = AlertNotifierService::notify(
                    'SETTINGS_TEST',
                    'Tin nhắn thử nghiệm từ Hệ thống Quản trị Xưởng QC',
                    'Kết nối kênh cảnh báo đã sẵn sàng bắn tin khi phát hiện lỗi liên tiếp hoặc Lô bị tạm giữ (HOLD).',
                    'INFO',
                    $ch
                );
                $message = 'Đã gửi tin nhắn thử nghiệm (' . ($res[0]['status'] ?? 'SIMULATED') . '): ' . ($res[0]['note'] ?? '');
            }
        }

        $company = CompanySettingsService::get();
        $recentAlerts = AlertNotifierService::getRecentDispatches(20);
        require __DIR__ . '/../../templates/director/company_settings.php';
    }

    /**
     * #5 Trang Chứng nhận Lô QR Công khai cho Khách hàng tự quét bằng điện thoại (KHÔNG cần đăng nhập)
     */
    public function publicLotQr(): void
    {
        $batchNo = trim((string)($_GET['batch_no'] ?? ''));
        $isLabelPrint = (($_GET['page'] ?? '') === 'batch_qr_label');
        $company = CompanySettingsService::get();

        $batchModel = new BatchModel();
        $batch = $batchNo !== '' ? $batchModel->getByBatchNo($batchNo) : null;
        $approvals = $batch ? ApprovalService::getApprovalsForEntity('BATCH', (int)$batch['id']) : [];

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? '127.0.0.1:8080';
        $publicUrl = $scheme . '://' . $host . '/index.php?page=public_lot_qr&batch_no=' . rawurlencode($batchNo);

        require __DIR__ . '/../../templates/director/public_lot_qr.php';
    }
}
