<?php

namespace App\Controllers;

use App\Models\NcrModel;
use App\Models\ProductModel;
use App\Services\SecurityHelper;

class NcrController
{
    private NcrModel $model;

    public function __construct()
    {
        $this->model = new NcrModel();
    }

    public function index(): void
    {
        $user = AuthController::requireAuth();
        $message = null;
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF).';
            } elseif (isset($_POST['create_ncr'])) {
                $severity = (string)($_POST['severity'] ?? 'MEDIUM');
                $disposition = (string)($_POST['disposition'] ?? 'PENDING');
                if (!in_array($severity, ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'], true) || !in_array($disposition, ['REWORK', 'SCRAP', 'USE_AS_IS', 'RETURN_TO_VENDOR', 'REINSPECT', 'PENDING'], true)) {
                    $error = 'Mức độ hoặc hướng xử lý không hợp lệ.';
                } elseif (trim((string)($_POST['title'] ?? '')) === '' || trim((string)($_POST['description'] ?? '')) === '') {
                    $error = 'NCR cần có tiêu đề và mô tả không phù hợp.';
                } else {
                    $inspectionId = (int)($_POST['inspection_id'] ?? 0);
                    $inspection = $inspectionId > 0 ? (new ProductModel())->getById($inspectionId) : null;
                    if ($inspectionId > 0 && !$inspection) {
                        $error = 'Không tìm thấy hồ sơ kiểm định liên kết.';
                    } else {
                    $id = $this->model->create([
                        'inspection_id' => $inspectionId,
                        'batch_no' => $inspection['batch_no'] ?? trim((string)($_POST['batch_no'] ?? '')),
                        'product_code' => $inspection['product_code'] ?? trim((string)($_POST['product_code'] ?? '')),
                        'title' => mb_substr(trim((string)$_POST['title']), 0, 255),
                        'defect_code' => trim((string)($_POST['defect_code'] ?? '')),
                        'severity' => $severity,
                        'description' => mb_substr(trim((string)$_POST['description']), 0, 5000),
                        'disposition' => $disposition,
                        'reported_by' => (int)$user['id'],
                        'owner_id' => (int)($_POST['owner_id'] ?? 0),
                        'due_date' => trim((string)($_POST['due_date'] ?? '')),
                    ]);
                    SecurityHelper::logSecurityEvent('NCR_CREATED', "ncr_id={$id}");
                    $message = "Đã mở hồ sơ NCR #{$id}.";
                    }
                }
            } elseif (isset($_POST['update_ncr_status'])) {
                $id = (int)($_POST['ncr_id'] ?? 0);
                $status = (string)($_POST['status'] ?? '');
                $approvalComment = mb_substr(trim((string)($_POST['approval_comment'] ?? '')), 0, 2000);
                $meaning = mb_substr(trim((string)($_POST['meaning_of_signature'] ?? '')), 0, 255);
                if (!in_array($user['role'] ?? '', ['qc_lead', 'admin'], true)) {
                    $error = 'Chỉ QC Lead hoặc Admin được chuyển trạng thái NCR.';
                } elseif ($status === 'CLOSED' && ($approvalComment === '' || $meaning === '')) {
                    $error = 'Đóng NCR cần nhập nhận xét phê duyệt và ý nghĩa chữ ký.';
                } elseif ($id <= 0 || ($status === 'CLOSED'
                    ? !$this->model->closeWithApproval($id, (int)$user['id'], $meaning, $approvalComment)
                    : !$this->model->updateStatus($id, $status, (int)$user['id'], $approvalComment))) {
                    $error = 'Không thể cập nhật trạng thái NCR.';
                } else {
                    SecurityHelper::logSecurityEvent('NCR_STATUS_UPDATED', "ncr_id={$id} status={$status}");
                    $message = "Đã cập nhật NCR #{$id} sang {$status}.";
                }
            } elseif (isset($_POST['add_ncr_action'])) {
                $id = (int)($_POST['ncr_id'] ?? 0);
                $type = (string)($_POST['action_type'] ?? 'CORRECTIVE');
                $description = mb_substr(trim((string)($_POST['action_description'] ?? '')), 0, 5000);
                if ($id <= 0 || !in_array($type, ['CONTAINMENT', 'CORRECTIVE', 'PREVENTIVE', 'VERIFICATION'], true) || $description === '') {
                    $error = 'Hành động CAPA không hợp lệ.';
                } else {
                    $this->model->addAction($id, ['action_type' => $type, 'description' => $description, 'owner_id' => (int)($_POST['owner_id'] ?? 0), 'due_date' => trim((string)($_POST['due_date'] ?? '')), 'created_by' => (int)$user['id']]);
                    SecurityHelper::logSecurityEvent('NCR_ACTION_CREATED', "ncr_id={$id} type={$type}");
                    $message = "Đã thêm hành động {$type} cho NCR #{$id}.";
                }
            }
        }
        $ncrs = $this->model->getAll($_GET['status'] ?? null);
        foreach ($ncrs as &$ncr) {
            $ncr['actions'] = $this->model->getActions((int)$ncr['id']);
        }
        unset($ncr);
        $users = (new \App\Models\BatchModel())->getAssignableUsers();
        require __DIR__ . '/../../templates/qms/ncr.php';
    }
}