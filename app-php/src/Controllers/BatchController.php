<?php

namespace App\Controllers;

use App\Models\BatchModel;
use App\Models\ProductModel;
use App\Models\StandardModel;
use App\Services\ApprovalService;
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
                $batchName = trim($_POST['batch_name'] ?? '');
                $materialType = trim($_POST['material_type'] ?? '');
                $poNumber = trim($_POST['po_number'] ?? '');
                $materialLot = trim($_POST['material_lot'] ?? '');
                $supplierName = trim($_POST['supplier_name'] ?? '');
                $productionLine = strtoupper(trim($_POST['production_line'] ?? 'LINE-01'));
                $shiftCode = $_POST['shift_code'] ?? 'CA-SANG';
                $targetQty = max(1, (int)($_POST['target_quantity'] ?? 100));
                $initialStatus = in_array($_POST['initial_status'] ?? '', ['DRAFT', 'IN_INSPECTION'], true) ? $_POST['initial_status'] : 'IN_INSPECTION';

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
                            'batch_name'        => $batchName,
                            'material_type'     => $materialType,
                            'po_number'         => $poNumber,
                            'material_lot'      => $materialLot,
                            'supplier_name'     => $supplierName,
                            'production_line'   => $productionLine ?: 'LINE-01',
                            'shift_code'        => $shiftCode,
                            'target_quantity'   => $targetQty,
                            'inspector_lead_id' => (int)$user['id'],
                            'status'            => $initialStatus,
                        ]);
                        SecurityHelper::logSecurityEvent('BATCH_CREATED', "batch_no={$batchNo}");
                        $message = "Đã tạo lô sản xuất mới: {$batchNo} ({$initialStatus})";
                    } catch (\Throwable $e) {
                        error_log('[BatchController::create] ' . $e->getMessage());
                        $error = 'Không thể tạo lô mới (mã lô có thể đã tồn tại).';
                    }
                }
            } elseif (isset($_POST['update_batch_status'])) {
                $batchId = (int)($_POST['batch_id'] ?? 0);
                $newStatus = (string)($_POST['new_status'] ?? '');
                $reason = trim((string)($_POST['status_reason'] ?? 'Cập nhật trạng thái từ bảng Lô.'));
                if (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                    SecurityHelper::logSecurityEvent('RBAC_DENIED', 'update_batch_status');
                    $error = 'Chỉ Trưởng nhóm QC, QA Manager hoặc Admin mới được đổi trạng thái lô.';
                } elseif (!in_array($newStatus, BatchModel::VALID_STATUSES, true)) {
                    $error = 'Trạng thái lô không hợp lệ.';
                } elseif ($this->batchModel->updateStatus($batchId, $newStatus, (int)$user['id'], $reason)) {
                    SecurityHelper::logSecurityEvent('BATCH_STATUS_UPDATED', "batch_id={$batchId} status={$newStatus}");
                    $message = "Đã cập nhật trạng thái lô #{$batchId} sang {$newStatus}.";
                } else {
                    $error = 'Không thể cập nhật trạng thái lô (lưu ý: mở lại lô đã đóng bắt buộc nhập lý do ở trang Chi tiết Lô).';
                }
            } elseif (isset($_POST['evaluate_hold_batch'])) {
                $batchNo = trim($_POST['batch_no'] ?? '');
                $maxPct = max(1.0, min(100.0, (float)($_POST['max_defect_pct'] ?? 10.0)));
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
                    $this->batchModel->saveActionPlan([
                        'batch_no'           => $batchNo,
                        'recommended_action' => $action,
                        'reason'             => $reason,
                        'owner_id'           => $ownerId,
                        'due_date'           => $dueDate,
                        'created_by'         => (int)$user['id'],
                    ]);
                    SecurityHelper::logSecurityEvent('BATCH_ACTION_PLAN_CREATED', "batch_no={$batchNo} action={$action}");
                    $message = "Đã lập kế hoạch xử lý cho lô {$batchNo}.";
                }
            } elseif (isset($_POST['update_action_plan'])) {
                $planId = (int)($_POST['plan_id'] ?? 0);
                $planStatus = (string)($_POST['plan_status'] ?? '');
                if (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                    SecurityHelper::logSecurityEvent('RBAC_DENIED', 'update_action_plan');
                    $error = 'Chỉ Trưởng nhóm QC, QA Manager hoặc Admin mới được cập nhật kế hoạch xử lý.';
                } elseif ($planId <= 0 || !in_array($planStatus, ['OPEN', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED'], true)) {
                    $error = 'Trạng thái kế hoạch không hợp lệ.';
                } elseif ($this->batchModel->updateActionPlanStatus($planId, $planStatus)) {
                    SecurityHelper::logSecurityEvent('BATCH_ACTION_PLAN_UPDATED', "plan_id={$planId} status={$planStatus}");
                    $message = "Đã cập nhật kế hoạch #{$planId} sang {$planStatus}.";
                } else {
                    $error = 'Không thể cập nhật kế hoạch xử lý.';
                }
            } elseif (isset($_POST['quick_edit_batch'])) {
                $editId = (int)($_POST['batch_id'] ?? 0);
                $reason = trim((string)($_POST['edit_reason'] ?? 'Đổi tên hiển thị & cập nhật thông tin lô.'));
                $res = $this->batchModel->updateControlledMetadata($editId, $_POST, (int)$user['id'], $reason);
                if ($res['success']) {
                    SecurityHelper::logSecurityEvent('BATCH_RENAMED_EDITED', "batch_id={$editId}");
                    $message = 'Đã cập nhật tên hiển thị & thông tin quản lý lô thành công.';
                } else {
                    $error = $res['error'] ?? 'Không thể cập nhật thông tin lô.';
                }
            } elseif (isset($_POST['clone_batch'])) {
                $sourceId = (int)($_POST['source_batch_id'] ?? 0);
                $newNo = strtoupper(trim((string)($_POST['new_batch_no'] ?? '')));
                $newName = trim((string)($_POST['new_batch_name'] ?? ''));
                $res = $this->batchModel->cloneBatch($sourceId, $newNo, $newName, (int)$user['id']);
                if ($res['success']) {
                    $message = "Đã nhân bản cấu hình sang lô mới: {$res['batch_no']}.";
                } else {
                    $error = $res['error'] ?? 'Không thể nhân bản lô.';
                }
            } elseif (isset($_POST['assign_unassigned_batch'])) {
                $targetNo = strtoupper(trim((string)($_POST['target_batch_no'] ?? '')));
                $targetName = trim((string)($_POST['target_batch_name'] ?? ''));
                $lim = max(1, min(500, (int)($_POST['assign_limit'] ?? 100)));
                $moved = $this->batchModel->assignUnassignedToBatch($targetNo, $targetName, $lim, (int)$user['id']);
                if ($moved > 0) {
                    $message = "Đã gom {$moved} mẫu kiểm định lẻ vào lô {$targetNo}.";
                } else {
                    $error = 'Không có mẫu lẻ nào hoặc mã lô đích không hợp lệ.';
                }
            } elseif (isset($_POST['bulk_batch_action'])) {
                if (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                    $error = 'Chỉ Trưởng nhóm QC, QA Manager hoặc Admin được thao tác hàng loạt trên nhiều lô.';
                } else {
                    $ids = is_array($_POST['batch_ids'] ?? null) ? $_POST['batch_ids'] : [];
                    $bulkStatus = (string)($_POST['bulk_status'] ?? '');
                    $bulkReason = trim((string)($_POST['bulk_reason'] ?? 'Cập nhật hàng loạt từ trung tâm Lô.'));
                    $cnt = $this->batchModel->bulkTransition($ids, $bulkStatus, (int)$user['id'], $bulkReason);
                    $message = "Đã cập nhật trạng thái {$bulkStatus} cho {$cnt} lô đã chọn.";
                }
            } elseif (isset($_POST['delete_or_archive_batch'])) {
                if (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                    $error = 'Chỉ Trưởng nhóm QC, QA Manager hoặc Admin được lưu trữ hoặc xóa lô nháp.';
                } else {
                    $targetId = (int)($_POST['batch_id'] ?? 0);
                    $res = $this->batchModel->deleteOrArchiveBatch($targetId, (int)$user['id'], 'Lưu trữ / dọn lô từ bảng Quản lý Lô');
                    if ($res['success']) {
                        $message = ($res['mode'] ?? '') === 'DELETED'
                            ? "Đã xóa lô trống #{$targetId} (0 mẫu kiểm định)."
                            : "Lô #{$targetId} đã có dữ liệu kiểm định nên được chuyển sang trạng thái ARCHIVED (Lưu trữ an toàn).";
                    } else {
                        $error = $res['error'] ?? 'Không thể xử lý lô.';
                    }
                }
            }
        }

        // Tự động đồng bộ mọi mã lô đã quét ảnh nhưng chưa có dòng quản lý trong production_batches
        $autoSyncedCount = $this->batchModel->syncOrphanBatchesFromInspections((int)$user['id']);
        if ($autoSyncedCount > 0 && $message === null) {
            $message = "Hệ thống vừa tự động đồng bộ {$autoSyncedCount} lô mới từ lịch sử quét ảnh vào danh sách quản lý.";
        }

        $batches = $this->batchModel->getAllWithStats();
        $suppliersList = $this->batchModel->getSuppliersList();
        $unassignedStats = $this->batchModel->getUnassignedInspectionStats();
        $defectCatalog = $this->batchModel->getDefectCatalog();
        $assignableUsers = $this->batchModel->getAssignableUsers();
        $productModel = new ProductModel();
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
     * Hồ sơ QMS chi tiết của 1 Lô: Chỉnh sửa có kiểm soát, Tách/Gộp lô, So sánh 2 lô, 5 Biểu đồ & Activity Feed
     */
    public function detail(): void
    {
        $user = AuthController::requireAuth();
        $batchNo = trim((string)($_GET['batch_no'] ?? $_POST['batch_no'] ?? ''));
        if ($batchNo === '') {
            header('Location: index.php?page=batches');
            exit;
        }

        $batch = $this->batchModel->getByBatchNo($batchNo);
        if (!$batch) {
            header('Location: index.php?page=batches');
            exit;
        }

        $message = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF).';
            } elseif (isset($_POST['edit_batch_metadata'])) {
                if (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                    $error = 'Chỉ QC Lead, QA Manager hoặc Admin mới được sửa thông tin lô.';
                } else {
                    $res = $this->batchModel->updateControlledMetadata(
                        (int)$batch['id'],
                        $_POST,
                        (int)$user['id'],
                        trim((string)($_POST['edit_reason'] ?? ''))
                    );
                    if ($res['success']) {
                        $message = 'Đã cập nhật thông tin lô và lưu bản ghi đối chiếu cũ/mới vào Batch Audit Log.';
                    } else {
                        $error = $res['error'] ?? 'Không thể cập nhật thông tin lô.';
                    }
                }
            } elseif (isset($_POST['lifecycle_transition'])) {
                $targetStatus = (string)($_POST['target_status'] ?? '');
                $reason = trim((string)($_POST['transition_reason'] ?? ''));
                $currentStatus = (string)$batch['status'];

                // Release khỏi HOLD bắt buộc E-Signature xác thực lại mật khẩu
                if ($currentStatus === 'HOLD' && in_array($targetStatus, ['RELEASED', 'PARTIAL_RELEASE'], true)) {
                    $esign = ApprovalService::recordSignedApproval([
                        'user'                 => $user,
                        'min_role'             => 'qc_lead',
                        'entity_type'          => 'BATCH',
                        'entity_id'            => (int)$batch['id'],
                        'approval_type'        => 'BATCH_' . $targetStatus,
                        'decision'             => 'APPROVED',
                        'meaning_of_signature' => (string)($_POST['meaning_of_signature'] ?? 'Tôi phê duyệt giải phóng lô khỏi trạng thái HOLD.'),
                        'comment'              => $reason,
                        'password'             => (string)($_POST['esign_password'] ?? ''),
                        'require_password'     => true,
                    ]);
                    if (!$esign['success']) {
                        $error = $esign['error'];
                    } else {
                        $tr = $this->batchModel->transitionByBatchNo($batchNo, $targetStatus, (int)$user['id'], $reason);
                        $message = $tr['success']
                            ? "Đã ký số E-Signature và chuyển lô {$batchNo} sang {$targetStatus}."
                            : ($tr['error'] ?? 'Lỗi chuyển trạng thái.');
                    }
                } elseif (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                    $error = 'Chỉ QC Lead, QA Manager hoặc Admin được chuyển trạng thái vòng đời lô.';
                } else {
                    $tr = $this->batchModel->transitionByBatchNo($batchNo, $targetStatus, (int)$user['id'], $reason);
                    if ($tr['success']) {
                        $message = "Đã chuyển trạng thái lô {$batchNo} sang {$targetStatus}.";
                    } else {
                        $error = $tr['error'] ?? 'Không thể chuyển trạng thái.';
                    }
                }
            } elseif (isset($_POST['split_batch'])) {
                if (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                    $error = 'Chỉ QC Lead, QA Manager hoặc Admin được phép tách lô.';
                } else {
                    $res = $this->batchModel->splitDefectsToChildBatch(
                        $batchNo,
                        (string)($_POST['child_suffix'] ?? 'RW'),
                        (int)$user['id'],
                        trim((string)($_POST['split_reason'] ?? ''))
                    );
                    if ($res['success']) {
                        $message = "Đã tách {$res['moved']} mẫu lỗi sang lô con {$res['child_batch_no']} và chuyển lô chính sang PARTIAL_RELEASE.";
                    } else {
                        $error = $res['error'] ?? 'Không thể tách lô.';
                    }
                }
            } elseif (isset($_POST['merge_batch'])) {
                if (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                    $error = 'Chỉ QC Lead, QA Manager hoặc Admin được phép gộp lô.';
                } else {
                    $res = $this->batchModel->mergeChildBatch(
                        $batchNo,
                        trim((string)($_POST['source_child_batch'] ?? '')),
                        (int)$user['id'],
                        trim((string)($_POST['merge_reason'] ?? ''))
                    );
                    if ($res['success']) {
                        $message = "Đã gộp thành công {$res['moved']} mẫu đạt chuẩn từ lô con vào {$batchNo}.";
                    } else {
                        $error = $res['error'] ?? 'Không thể gộp lô.';
                    }
                }
            }

            $batch = $this->batchModel->getByBatchNo($batchNo) ?: $batch;
        }

        $allBatches = $this->batchModel->getAllWithStats();
        $compareNo = trim((string)($_GET['compare_with'] ?? ''));
        $compareBatch = ($compareNo !== '' && $compareNo !== $batchNo) ? $this->batchModel->getByBatchNo($compareNo) : null;

        $analytics = $this->batchModel->getInBatchAnalytics($batchNo);
        $productModel = new ProductModel();
        $batchHeatmap = $productModel->getSpatialDefectHeatmap(8, 6, $batchNo);
        $globalHeatmap = $productModel->getSpatialDefectHeatmap(8, 6, null);
        $standards = (new StandardModel())->getAll();
        $suppliersList = $this->batchModel->getSuppliersList();
        $coaEligibility = $this->batchModel->checkCoaEligibility($batchNo);
        $approvals = ApprovalService::getApprovalsForEntity('BATCH', (int)$batch['id']);

        require __DIR__ . '/../../templates/batch/batch_detail.php';
    }

    /**
     * In biên bản nghiệm thu chất lượng / Chứng nhận CoA - CoC B2B cho Lô sản xuất (kèm cổng chặn CoA Gate)
     */
    public function printBatchReport(): void
    {
        $user = AuthController::requireAuth();
        $batchNo = trim($_GET['batch_no'] ?? '');
        if ($batchNo === '') {
            header('Location: index.php?page=batches');
            exit;
        }

        $batch = $this->batchModel->getByBatchNo($batchNo);
        if (!$batch) {
            header('Location: index.php?page=batches');
            exit;
        }

        $coaGate = $this->batchModel->checkCoaEligibility($batchNo);
        $coaSignature = null;
        $approvals = ApprovalService::getApprovalsForEntity('BATCH', (int)$batch['id']);
        if (!empty($coaGate['eligible'])) {
            $coaSignature = $this->batchModel->issueCoaCertificate($batchNo, (int)$user['id']);
            $batch = $this->batchModel->getByBatchNo($batchNo) ?: $batch;
        }

        $productModel = new ProductModel();
        $items = $productModel->getAll(null, $batchNo, 1, 100);
        $batchHeatmap = $productModel->getSpatialDefectHeatmap(8, 6, $batchNo);

        require __DIR__ . '/../../templates/batch/batch_print.php';
    }

    private function sendHoldWebhook(string $batchNo, float $ratePct, float $maxPct): void
    {
        \App\Services\AlertNotifierService::notify(
            'BATCH_HOLD',
            "TẠM GIỮ LÔ (HOLD): {$batchNo}",
            "Lô {$batchNo} vừa vượt ngưỡng tỷ lệ lỗi ({$ratePct}% > {$maxPct}%) và đã bị khóa xuất xưởng (HOLD). Cần Ban Giám đốc / QA xử lý ngay.",
            'CRITICAL'
        );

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
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        curl_setopt_array($ch, $opts);
        @curl_exec($ch);
        curl_close($ch);
    }
}
