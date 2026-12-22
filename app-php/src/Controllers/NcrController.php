<?php

namespace App\Controllers;

use App\Models\BatchModel;
use App\Models\NcrModel;
use App\Models\ProductModel;
use App\Services\ApprovalService;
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
                if (!in_array($severity, ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'], true)
                    || !in_array($disposition, NcrModel::DISPOSITIONS, true)) {
                    $error = 'Mức độ hoặc hướng xử lý MRB không hợp lệ.';
                } elseif (trim((string)($_POST['title'] ?? '')) === '' || trim((string)($_POST['description'] ?? '')) === '') {
                    $error = 'NCR cần có tiêu đề và mô tả không phù hợp.';
                } else {
                    $inspectionId = (int)($_POST['inspection_id'] ?? 0);
                    $inspection = $inspectionId > 0 ? (new ProductModel())->getById($inspectionId) : null;
                    if ($inspectionId > 0 && !$inspection) {
                        $error = 'Không tìm thấy hồ sơ kiểm định liên kết.';
                    } else {
                        $id = $this->model->create([
                            'inspection_id'       => $inspectionId,
                            'batch_no'            => $inspection['batch_no'] ?? trim((string)($_POST['batch_no'] ?? '')),
                            'product_code'        => $inspection['product_code'] ?? trim((string)($_POST['product_code'] ?? '')),
                            'production_line'     => trim((string)($_POST['production_line'] ?? '')),
                            'process_stage'       => trim((string)($_POST['process_stage'] ?? 'FINAL_QC')),
                            'title'               => mb_substr(trim((string)$_POST['title']), 0, 255),
                            'defect_code'         => trim((string)($_POST['defect_code'] ?? '')),
                            'severity'            => $severity,
                            'description'         => mb_substr(trim((string)$_POST['description']), 0, 5000),
                            'quarantine_location' => trim((string)($_POST['quarantine_location'] ?? '')),
                            'disposition'         => $disposition,
                            'reported_by'         => (int)$user['id'],
                            'owner_id'            => (int)($_POST['owner_id'] ?? 0),
                            'due_date'            => trim((string)($_POST['due_date'] ?? '')),
                        ]);
                        SecurityHelper::logSecurityEvent('NCR_CREATED', "ncr_id={$id}");
                        $message = "Đã mở hồ sơ NCR #{$id}.";
                    }
                }
            } elseif (isset($_POST['update_mrb_rca'])) {
                $id = (int)($_POST['ncr_id'] ?? 0);
                $disp = (string)($_POST['disposition'] ?? 'PENDING');
                $needsQaManager = in_array($disp, ['USE_AS_IS', 'SCRAP', 'RETURN_TO_VENDOR'], true);
                $minRole = $needsQaManager ? 'qa_manager' : 'qc_lead';

                if (!ApprovalService::hasMinRole($user, $minRole)) {
                    $error = $needsQaManager
                        ? "Quyết định MRB '{$disp}' (Nhượng bộ Use-As-Is / Hủy Scrap / Trả NCC) bắt buộc quyền QA Manager hoặc Admin."
                        : 'Chỉ QC Lead, QA Manager hoặc Admin được cập nhật quyết định MRB.';
                } else {
                    if ($needsQaManager) {
                        $esign = ApprovalService::recordSignedApproval([
                            'user'                 => $user,
                            'min_role'             => 'qa_manager',
                            'entity_type'          => 'NCR',
                            'entity_id'            => $id,
                            'approval_type'        => 'MRB_' . $disp,
                            'decision'             => 'APPROVED',
                            'meaning_of_signature' => "Tôi (QA Manager) phê duyệt quyết định MRB {$disp} cho hồ sơ NCR #{$id}.",
                            'comment'              => trim((string)($_POST['root_cause'] ?? $_POST['containment_action'] ?? "MRB {$disp}")),
                            'password'             => (string)($_POST['esign_password'] ?? ''),
                            'require_password'     => true,
                        ]);
                        if (!$esign['success']) {
                            $error = $esign['error'];
                        }
                    }
                    if ($error === null) {
                        if ($this->model->updateMrbAndRca($id, $_POST, (int)$user['id'])) {
                            if (in_array($disp, ['SCRAP', 'RETURN_TO_VENDOR'], true)) {
                                \App\Services\OutboxService::enqueue(
                                    'SAP_ERP',
                                    $disp === 'SCRAP' ? 'ERP_SCRAP_WRITE_OFF' : 'ERP_VENDOR_RTV_CLAIM',
                                    "NCR-{$id}",
                                    ['ncr_id' => $id, 'disposition' => $disp, 'decided_by' => $user['username'] ?? 'qa']
                                );
                            }
                            $message = "Đã lưu quyết định MRB ({$disp}) và hồ sơ nguyên nhân cho NCR #{$id}.";
                        } else {
                            $error = 'Không thể cập nhật MRB / RCA.';
                        }
                    }
                }
            } elseif (isset($_POST['update_ncr_status'])) {
                $id = (int)($_POST['ncr_id'] ?? 0);
                $status = (string)($_POST['status'] ?? '');
                $approvalComment = mb_substr(trim((string)($_POST['approval_comment'] ?? '')), 0, 2000);
                $meaning = mb_substr(trim((string)($_POST['meaning_of_signature'] ?? '')), 0, 255);

                if ($status === 'CLOSED') {
                    // Đóng NCR bắt buộc cấp QA Manager (hoặc Admin) + kiểm tra Rework Loop + E-Signature
                    $eligErr = $this->model->validateClosureEligibility($id);
                    if ($eligErr !== null) {
                        $error = $eligErr;
                    } else {
                        $esign = ApprovalService::recordSignedApproval([
                            'user'                 => $user,
                            'min_role'             => 'qa_manager',
                            'entity_type'          => 'NCR',
                            'entity_id'            => $id,
                            'approval_type'        => 'NCR_CLOSURE',
                            'decision'             => 'APPROVED',
                            'meaning_of_signature' => $meaning,
                            'comment'              => $approvalComment,
                            'password'             => (string)($_POST['esign_password'] ?? ''),
                            'require_password'     => true,
                        ]);
                        if (!$esign['success']) {
                            $error = $esign['error'];
                        } elseif ($this->model->closeWithApproval($id, (int)$user['id'], $meaning, $approvalComment)) {
                            SecurityHelper::logSecurityEvent('NCR_CLOSED_ESIGN', "ncr_id={$id}");
                            $message = "Đã xác thực E-Signature (QA Manager) và đóng hồ sơ NCR #{$id}.";
                        } else {
                            $error = 'Không thể đóng NCR.';
                        }
                    }
                } else {
                    if (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                        $error = 'Chỉ QC Lead, QA Manager hoặc Admin được chuyển trạng thái xử lý NCR.';
                    } elseif ($id <= 0 || !$this->model->updateStatus($id, $status, (int)$user['id'], $approvalComment)) {
                        $error = 'Không thể cập nhật trạng thái NCR.';
                    } else {
                        SecurityHelper::logSecurityEvent('NCR_STATUS_UPDATED', "ncr_id={$id} status={$status}");
                        $message = "Đã cập nhật NCR #{$id} sang {$status}.";
                    }
                }
            } elseif (isset($_POST['add_ncr_action'])) {
                $id = (int)($_POST['ncr_id'] ?? 0);
                $type = (string)($_POST['action_type'] ?? 'CORRECTIVE');
                $description = mb_substr(trim((string)($_POST['action_description'] ?? '')), 0, 5000);
                if ($id <= 0 || !in_array($type, ['CONTAINMENT', 'CORRECTIVE', 'PREVENTIVE', 'VERIFICATION'], true) || $description === '') {
                    $error = 'Hành động CAPA không hợp lệ.';
                } else {
                    $this->model->addAction($id, [
                        'action_type' => $type,
                        'description' => $description,
                        'owner_id'    => (int)($_POST['owner_id'] ?? 0),
                        'due_date'    => trim((string)($_POST['due_date'] ?? '')),
                        'created_by'  => (int)$user['id'],
                    ]);
                    SecurityHelper::logSecurityEvent('NCR_ACTION_CREATED', "ncr_id={$id} type={$type}");
                    $message = "Đã thêm hành động {$type} cho NCR #{$id}.";
                }
            } elseif (isset($_POST['update_capa_action'])) {
                if (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                    $error = 'Chỉ QC Lead, QA Manager hoặc Admin được xác nhận trạng thái CAPA.';
                } else {
                    $actionId = (int)($_POST['action_id'] ?? 0);
                    $actStatus = (string)($_POST['action_status'] ?? 'COMPLETED');
                    if ($this->model->updateActionStatus($actionId, $actStatus, (int)$user['id'])) {
                        $message = "Đã cập nhật hành động CAPA #{$actionId} sang {$actStatus}.";
                    }
                }
            }
        }

        $ncrs = $this->model->getAll($_GET['status'] ?? null);
        foreach ($ncrs as &$ncr) {
            $ncr['actions'] = $this->model->getActions((int)$ncr['id']);
            $ncr['approvals'] = ApprovalService::getApprovalsForEntity('NCR', (int)$ncr['id']);
        }
        unset($ncr);
        $users = (new BatchModel())->getAssignableUsers();
        $prefillInspection = !empty($_GET['inspection_id']) ? (new ProductModel())->getById((int)$_GET['inspection_id']) : null;

        require __DIR__ . '/../../templates/qms/ncr.php';
    }

    public function print8d(): void
    {
        AuthController::requireAuth();
        $id = (int)($_GET['id'] ?? 0);
        $all = $this->model->getAll(null, 500);
        $ncr = null;
        foreach ($all as $item) {
            if ((int)$item['id'] === $id) {
                $ncr = $item;
                break;
            }
        }
        if (!$ncr) {
            header('Location: index.php?page=ncr');
            exit;
        }
        $actions = $this->model->getActions($id);
        $approvals = ApprovalService::getApprovalsForEntity('NCR', $id);
        require __DIR__ . '/../../templates/qms/ncr_8d_print.php';
    }
}
