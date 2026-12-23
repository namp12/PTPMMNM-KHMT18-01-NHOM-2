<?php

namespace App\Controllers;

use App\Services\ApprovalService;
use App\Services\OutboxService;
use App\Services\SecurityHelper;

class OutboxController
{
    public function index(): void
    {
        $user = AuthController::requireAuth();
        $message = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF).';
            } elseif (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                $error = 'Chỉ QC Lead, QA Manager hoặc Admin được vận hành hàng đợi tích hợp ERP / Kho WMS.';
            } elseif (isset($_POST['dispatch_single'])) {
                $id = (int)($_POST['outbox_id'] ?? 0);
                $res = OutboxService::dispatchById($id);
                if (!empty($res['success'])) {
                    $message = "Đã đẩy thành công bản tin Outbox #{$id} sang hệ thống đích (DELIVERED).";
                } else {
                    $error = "Gửi bản tin #{$id} thất bại: " . ($res['error'] ?? 'Unknown error');
                }
            } elseif (isset($_POST['dispatch_all_pending'])) {
                $cnt = OutboxService::dispatchAllPending(30);
                $message = "Đã đồng bộ thành công {$cnt} bản tin PENDING / FAILED_RETRY sang cổng ERP / WMS / MES.";
            } elseif (isset($_POST['simulate_failure'])) {
                $id = (int)($_POST['outbox_id'] ?? 0);
                if (OutboxService::simulateFailureById($id)) {
                    $message = "Đã mô phỏng lỗi kết nối mạng (FAILED_RETRY / Exponential Backoff) cho bản tin #{$id}. Bạn có thể bấm Retry để kiểm chứng cơ chế chống mất gói tin.";
                } else {
                    $error = 'Không thể cập nhật trạng thái bản tin.';
                }
            } elseif (isset($_POST['emit_demo_event'])) {
                $scenario = (string)($_POST['demo_scenario'] ?? 'WMS_HOLD');
                $batchRef = strtoupper(trim((string)($_POST['entity_ref'] ?? 'BATCH-2026-A1'))) ?: 'BATCH-2026-A1';
                if ($scenario === 'WMS_RELEASE') {
                    $newId = OutboxService::enqueue('WMS_WAREHOUSE', 'WMS_FG_RECEIPT_RELEASE', $batchRef, [
                        'batch_no'         => $batchRef,
                        'warehouse_action' => 'ALLOW_FINISHED_GOODS_PUTAWAY_AND_SHIP',
                        'triggered_by'     => $user['username'] ?? 'qa',
                    ]);
                } elseif ($scenario === 'ERP_SCRAP') {
                    $newId = OutboxService::enqueue('SAP_ERP', 'ERP_SCRAP_INVENTORY_WRITE_OFF', $batchRef, [
                        'entity_ref'       => $batchRef,
                        'movement_type'    => '551_SCRAP_GI',
                        'scrap_qty'        => 4,
                        'cost_center'      => 'CC-STEEL-QC01',
                        'triggered_by'     => $user['username'] ?? 'qa',
                    ]);
                } elseif ($scenario === 'MES_ANDON') {
                    $newId = OutboxService::enqueue('MES_PLC', 'MES_ANDON_LINE_STOP', $batchRef, [
                        'production_line'  => 'LINE-STEEL-01',
                        'batch_no'         => $batchRef,
                        'plc_signal'       => 'RED_TOWER_LIGHT_ON',
                        'triggered_by'     => $user['username'] ?? 'qa',
                    ]);
                } else {
                    $newId = OutboxService::enqueue('WMS_WAREHOUSE', 'WMS_LOT_HOLD_LOCK', $batchRef, [
                        'batch_no'         => $batchRef,
                        'warehouse_action' => 'BLOCK_OUTBOUND_PICKING_AND_SHIPPING',
                        'quarantine_zone'  => 'WH-HOLD-ZONE-A',
                        'triggered_by'     => $user['username'] ?? 'qa',
                    ]);
                }
                $message = "Đã sinh bản tin sự kiện tích hợp chuẩn doanh nghiệp #{$newId} (kèm Idempotency Key & chữ ký HMAC-SHA256) vào hàng đợi Outbox.";
            }
        }

        $filterStatus = isset($_GET['status']) && $_GET['status'] !== '' ? (string)$_GET['status'] : null;
        $messages = OutboxService::getAll($filterStatus, 100);
        $stats = OutboxService::getStats();

        require __DIR__ . '/../../templates/qms/outbox.php';
    }
}
