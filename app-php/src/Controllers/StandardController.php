<?php

namespace App\Controllers;

use App\Models\BatchModel;
use App\Models\StandardModel;
use App\Services\ApprovalService;
use App\Services\ImpactSimulatorService;
use App\Services\SecurityHelper;

class StandardController
{
    private StandardModel $standardModel;

    public function __construct()
    {
        $this->standardModel = new StandardModel();
    }

    public function index(): void
    {
        $user = AuthController::requireAuth();
        $message = null;
        $error = null;
        $simulationReport = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF).';
            } elseif (isset($_POST['create_standard'])) {
                if (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                    $error = 'Chỉ QC Lead, QA Manager hoặc Admin mới được thiết lập tiêu chuẩn kiểm tra.';
                } else {
                    $code = strtoupper(trim((string)($_POST['standard_code'] ?? '')));
                    $title = trim((string)($_POST['title'] ?? ''));
                    if (!preg_match('/^[A-Z0-9._-]{3,64}$/', $code) || $title === '') {
                        $error = 'Mã tiêu chuẩn (3–64 ký tự chữ/số/-/_) và tên tiêu chuẩn không được để trống.';
                    } else {
                        try {
                            $newId = $this->standardModel->create([
                                'standard_code'         => $code,
                                'title'                 => $title,
                                'product_pattern'       => trim((string)($_POST['product_pattern'] ?? '*')),
                                'version'               => trim((string)($_POST['version'] ?? '1.0')),
                                'sampling_mode'         => (string)($_POST['sampling_mode'] ?? 'INLINE_100'),
                                'max_defect_count'      => (int)($_POST['max_defect_count'] ?? 0),
                                'max_defect_area_pct'   => (float)($_POST['max_defect_area_pct'] ?? 2.5),
                                'min_review_confidence' => (float)($_POST['min_review_confidence'] ?? 0.50),
                                'auto_pass_confidence'  => (float)($_POST['auto_pass_confidence'] ?? 0.85),
                                'hold_defect_rate_pct'  => (float)($_POST['hold_defect_rate_pct'] ?? 10.0),
                                'visual_guide_notes'    => trim((string)($_POST['visual_guide_notes'] ?? '')),
                                'created_by'            => (int)$user['id'],
                            ]);
                            SecurityHelper::logSecurityEvent('STANDARD_CREATED', "standard_id={$newId} code={$code}");
                            $message = "Đã khởi tạo tiêu chuẩn nháp (DRAFT): {$code}. Cần QA Manager ký duyệt để đưa vào ACTIVE.";
                        } catch (\Throwable $e) {
                            $error = 'Không thể tạo tiêu chuẩn (mã tiêu chuẩn có thể đã tồn tại).';
                        }
                    }
                }
            } elseif (isset($_POST['add_rule'])) {
                if (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                    $error = 'Chỉ QC Lead, QA Manager hoặc Admin mới được thêm quy tắc kiểm tra.';
                } else {
                    $stdId = (int)($_POST['standard_id'] ?? 0);
                    if ($stdId <= 0) {
                        $error = 'Tiêu chuẩn không hợp lệ.';
                    } else {
                        $this->standardModel->addRule($stdId, [
                            'defect_code'         => trim((string)($_POST['defect_code'] ?? '*')),
                            'severity'            => (string)($_POST['severity'] ?? 'HIGH'),
                            'max_allowed_count'   => (int)($_POST['max_allowed_count'] ?? 0),
                            'max_single_area_pct' => (float)($_POST['max_single_area_pct'] ?? 2.0),
                            'forbidden_zone'      => (string)($_POST['forbidden_zone'] ?? 'NONE'),
                            'min_confidence'      => (float)($_POST['min_confidence'] ?? 0.45),
                            'violation_action'    => (string)($_POST['violation_action'] ?? 'QC_REVIEW'),
                            'visual_limit_note'   => trim((string)($_POST['visual_limit_note'] ?? '')),
                        ]);
                        SecurityHelper::logSecurityEvent('STANDARD_RULE_ADDED', "standard_id={$stdId}");
                        $message = "Đã thêm quy tắc đánh giá lỗi vào tiêu chuẩn #{$stdId}.";
                    }
                }
            } elseif (isset($_POST['delete_rule'])) {
                if (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                    $error = 'Không đủ quyền xóa quy tắc.';
                } else {
                    $ruleId = (int)($_POST['rule_id'] ?? 0);
                    $this->standardModel->deleteRule($ruleId);
                    $message = "Đã gỡ quy tắc #{$ruleId}.";
                }
            } elseif (isset($_POST['approve_standard'])) {
                $stdId = (int)($_POST['standard_id'] ?? 0);
                $targetStatus = (string)($_POST['target_status'] ?? 'ACTIVE');
                $esign = ApprovalService::recordSignedApproval([
                    'user'                 => $user,
                    'min_role'             => 'qa_manager',
                    'entity_type'          => 'STANDARD',
                    'entity_id'            => $stdId,
                    'approval_type'        => $targetStatus === 'ACTIVE' ? 'STANDARD_RELEASE' : 'STANDARD_RETIRE',
                    'decision'             => 'APPROVED',
                    'meaning_of_signature' => (string)($_POST['meaning_of_signature'] ?? ''),
                    'comment'              => (string)($_POST['approval_comment'] ?? ''),
                    'password'             => (string)($_POST['esign_password'] ?? ''),
                    'require_password'     => true,
                ]);
                if (!$esign['success']) {
                    $error = $esign['error'];
                } else {
                    $this->standardModel->updateStatus($stdId, $targetStatus, (int)$user['id']);
                    $message = "Đã ký số E-Signature và chuyển tiêu chuẩn #{$stdId} sang trạng thái {$targetStatus} (Hash: " . substr((string)$esign['signature_hash'], 0, 12) . "...).";
                }
            } elseif (isset($_POST['run_impact_simulation'])) {
                $simStdId = (int)($_POST['sim_standard_id'] ?? 0);
                $baseStd = $simStdId > 0 ? $this->standardModel->getById($simStdId) : null;
                $candidate = $baseStd ?: [
                    'standard_code'         => 'SIM-CANDIDATE',
                    'product_pattern'       => '*',
                    'rules'                 => [],
                ];
                if (isset($_POST['sim_max_defect_count']) && $_POST['sim_max_defect_count'] !== '') {
                    $candidate['max_defect_count'] = max(0, (int)$_POST['sim_max_defect_count']);
                }
                if (isset($_POST['sim_max_area_pct']) && $_POST['sim_max_area_pct'] !== '') {
                    $candidate['max_defect_area_pct'] = max(0.05, (float)$_POST['sim_max_area_pct']);
                }
                if (isset($_POST['sim_min_review_conf']) && $_POST['sim_min_review_conf'] !== '') {
                    $candidate['min_review_confidence'] = max(0.05, min(0.99, (float)$_POST['sim_min_review_conf']));
                }
                if (isset($_POST['sim_auto_pass_conf']) && $_POST['sim_auto_pass_conf'] !== '') {
                    $candidate['auto_pass_confidence'] = max(0.05, min(0.99, (float)$_POST['sim_auto_pass_conf']));
                }
                $aiCutoff = (isset($_POST['sim_ai_threshold']) && is_numeric($_POST['sim_ai_threshold']))
                    ? (float)$_POST['sim_ai_threshold']
                    : 0.45;
                $sampleLim = max(20, min(500, (int)($_POST['sim_sample_limit'] ?? 200)));
                $simulationReport = ImpactSimulatorService::simulate($candidate, $aiCutoff, $sampleLim);
                SecurityHelper::logSecurityEvent('IMPACT_SIMULATION_RUN', "std={$candidate['standard_code']} ai_thr={$aiCutoff}");
            }
        }

        $standards = $this->standardModel->getAll();
        $defectCatalog = (new BatchModel())->getDefectCatalog();

        require __DIR__ . '/../../templates/qms/standards.php';
    }
}
