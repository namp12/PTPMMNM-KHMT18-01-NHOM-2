<?php

namespace App\Controllers;

use App\Models\BatchModel;
use App\Services\SecurityHelper;

class BatchController
{
    private BatchModel $batchModel;

    public function __construct()
    {
        $this->batchModel = new BatchModel();
    }

    /**
     * Quản lý danh sách Lô sản xuất & Danh mục khuyết tật
     */
    public function index(): void
    {
        $user = AuthController::requireAuth();
        $message = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF). Vui lòng tải lại trang.';
            } elseif (isset($_POST['create_batch'])) {
                $batchNo = strtoupper(trim($_POST['batch_no'] ?? ''));
                $materialType = trim($_POST['material_type'] ?? '');
                $productionLine = strtoupper(trim($_POST['production_line'] ?? 'LINE-01'));
                $shiftCode = $_POST['shift_code'] ?? 'CA-SANG';
                $targetQty = max(1, (int)($_POST['target_quantity'] ?? 100));

                if ($batchNo === '' || !preg_match('/^[A-Za-z0-9._-]{2,64}$/', $batchNo)) {
                    $error = 'Mã lô chỉ gồm chữ, số, dấu (- _ .) và dài 2–64 ký tự.';
                } elseif ($materialType === '' || mb_strlen($materialType) > 120) {
                    $error = 'Vui lòng nhập loại vật liệu hợp lệ (tối đa 120 ký tự).';
                } elseif (!in_array($shiftCode, ['CA-SANG', 'CA-CHIEU', 'CA-DEM'], true)) {
                    $error = 'Ca làm việc không hợp lệ.';
                } else {
                    try {
                        $this->batchModel->create([
                            'batch_no'          => $batchNo,
                            'material_type'     => $materialType,
                            'production_line'   => $productionLine ?: 'LINE-01',
                            'shift_code'        => $shiftCode,
                            'target_quantity'   => $targetQty,
                            'inspector_lead_id' => (int)$user['id'],
                        ]);
                        SecurityHelper::logSecurityEvent('BATCH_CREATED', "batch_no={$batchNo}");
                        $message = "Đã tạo lô sản xuất mới: {$batchNo}";
                    } catch (\Throwable $e) {
                        error_log('[BatchController::create] ' . $e->getMessage());
                        $error = 'Không thể tạo lô mới (mã lô có thể đã tồn tại).';
                    }
                }
            } elseif (isset($_POST['update_batch_status'])) {
                $batchId = (int)($_POST['batch_id'] ?? 0);
                $newStatus = $_POST['new_status'] ?? '';
                if (!in_array($user['role'] ?? '', ['qc_lead', 'admin'], true)) {
                    SecurityHelper::logSecurityEvent('RBAC_DENIED', 'update_batch_status');
                    $error = 'Chỉ Trưởng nhóm QC hoặc Quản trị viên mới được đổi trạng thái lô sản xuất.';
                } elseif (!in_array($newStatus, ['IN_PROGRESS', 'COMPLETED', 'HOLD'], true)) {
                    $error = 'Trạng thái lô không hợp lệ.';
                } else {
                    $this->batchModel->updateStatus($batchId, $newStatus);
                    SecurityHelper::logSecurityEvent('BATCH_STATUS_UPDATED', "batch_id={$batchId} status={$newStatus}");
                    $message = "Đã cập nhật trạng thái lô #{$batchId} sang {$newStatus}.";
                }
            } elseif (isset($_POST['evaluate_hold_batch'])) {
                $batchNo = trim($_POST['batch_no'] ?? '');
                $maxPct = (float)($_POST['max_defect_pct'] ?? 10.0);
                $maxPct = max(1.0, min(100.0, $maxPct));
                $res = $this->batchModel->evaluateBatchHold($batchNo, $maxPct);
                $rate = number_format((float)($res['defect_rate_pct'] ?? 0), 2);
                $message = "Đã kiểm tra lô {$batchNo}: tỷ lệ lỗi hiện tại {$rate}% (ngưỡng cho phép {$maxPct}%).";

                if (($res['status'] ?? '') === 'HOLD' || (float)($res['defect_rate_pct'] ?? 0) > $maxPct) {
                    $this->sendHoldWebhook($batchNo, (float)($res['defect_rate_pct'] ?? 0), $maxPct);
                }
            } elseif (isset($_POST['create_action_plan'])) {
                $batchNo = trim((string)($_POST['batch_no'] ?? ''));
                $action = (string)($_POST['recommended_action'] ?? 'REINSPECT');
                $reason = mb_substr(trim((string)($_POST['reason'] ?? '')), 0, 2000);
                $dueDate = trim((string)($_POST['due_date'] ?? ''));
                $ownerId = (int)($_POST['owner_id'] ?? 0);
                if (!in_array($action, ['PASS', 'REWORK', 'SCRAP', 'HOLD', 'REINSPECT'], true) || $reason === '') {
                    $error = 'Kế hoạch xử lý không hợp lệ: cần chọn hành động và nhập nguyên nhân.';
                } else {
                    $this->batchModel->saveActionPlan(['batch_no' => $batchNo, 'recommended_action' => $action, 'reason' => $reason, 'owner_id' => $ownerId, 'due_date' => $dueDate, 'created_by' => (int)$user['id']]);
                    SecurityHelper::logSecurityEvent('BATCH_ACTION_PLAN_CREATED', "batch_no={$batchNo} action={$action}");
                    $message = "Đã lập kế hoạch xử lý cho lô {$batchNo}.";
                }
            } elseif (isset($_POST['update_action_plan'])) {
                $planId = (int)($_POST['plan_id'] ?? 0);
                $planStatus = (string)($_POST['plan_status'] ?? '');
                if (!in_array($user['role'] ?? '', ['qc_lead', 'admin'], true)) {
                    SecurityHelper::logSecurityEvent('RBAC_DENIED', 'update_action_plan');
                    $error = 'Chỉ Trưởng nhóm QC hoặc Quản trị viên mới được cập nhật kế hoạch xử lý.';
                } elseif ($planId <= 0 || !in_array($planStatus, ['OPEN', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED'], true)) {
                    $error = 'Trạng thái kế hoạch không hợp lệ.';
                } elseif ($this->batchModel->updateActionPlanStatus($planId, $planStatus)) {
                    SecurityHelper::logSecurityEvent('BATCH_ACTION_PLAN_UPDATED', "plan_id={$planId} status={$planStatus}");
                    $message = "Đã cập nhật kế hoạch #{$planId} sang {$planStatus}.";
                } else {
                    $error = 'Không thể cập nhật kế hoạch xử lý.';
                }
            }
        }

        $batches = $this->batchModel->getAllWithStats();
        $defectCatalog = $this->batchModel->getDefectCatalog();
        $assignableUsers = $this->batchModel->getAssignableUsers();
        $productModel = new \App\Models\ProductModel();
        $batchHeatmaps = [];
        foreach ($batches as $bRow) {
            $bCode = (string)($bRow['batch_no'] ?? '');
            if ($bCode !== '') {
                $batchHeatmaps[$bCode] = $productModel->getSpatialDefectHeatmap(8, 6, $bCode);
            }
        }

        require __DIR__ . '/../../templates/batch/batch_monitor.php';
    }

    /**
     * In biên bản nghiệm thu chất lượng cho cả Lô sản xuất
     */
    public function printBatchReport(): void
    {
        AuthController::requireAuth();
        $batchNo = trim($_GET['batch_no'] ?? '');
        if ($batchNo === '') {
            header('Location: index.php?page=batches');
            exit;
        }

        $batches = $this->batchModel->getAllWithStats();
        $batch = null;
        foreach ($batches as $b) {
            if ((string)$b['batch_no'] === $batchNo) {
                $batch = $b;
                break;
            }
        }

        if (!$batch) {
            header('Location: index.php?page=batches');
            exit;
        }

        $productModel = new \App\Models\ProductModel();
        $items = $productModel->getAll(null, $batchNo, 1, 100);
        $batchHeatmap = $productModel->getSpatialDefectHeatmap(8, 6, $batchNo);

        require __DIR__ . '/../../templates/batch/batch_print.php';
    }

    private function sendHoldWebhook(string $batchNo, float $ratePct, float $maxPct): void
    {
        $webhookUrl = trim((string)(getenv('HOLD_WEBHOOK_URL') ?: ''));
        if ($webhookUrl === '') {
            return;
        }
        if (!SecurityHelper::isSafeOutboundUrl($webhookUrl)) {
            SecurityHelper::logSecurityEvent('WEBHOOK_BLOCKED_SSRF', 'blocked_url=' . parse_url($webhookUrl, PHP_URL_HOST));
            return;
        }
        $payload = json_encode([
            'event'           => 'BATCH_HOLD',
            'batch_no'        => $batchNo,
            'defect_rate_pct' => $ratePct,
            'max_defect_pct'  => $maxPct,
            'timestamp'       => date('c'),
        ], JSON_UNESCAPED_UNICODE);

        $headers = ['Content-Type: application/json'];
        $webhookSecret = trim((string)(getenv('HOLD_WEBHOOK_SECRET') ?: ''));
        if ($webhookSecret !== '' && is_string($payload)) {
            $headers[] = 'X-QC-Signature: sha256=' . hash_hmac('sha256', $payload, $webhookSecret);
        }

        $ch = curl_init($webhookUrl);
        $opts = [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS      => 0,
        ];
        if (defined('CURLPROTO_HTTPS') && defined('CURLPROTO_HTTP')) {
            $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS | CURLPROTO_HTTP;
            $opts[CURLOPT_REDIR_PROTOCOLS] = 0;
        }
        curl_setopt_array($ch, $opts);
        @curl_exec($ch);
        curl_close($ch);
    }
}
