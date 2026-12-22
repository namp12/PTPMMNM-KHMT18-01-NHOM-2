<?php

namespace App\Controllers;

use App\Models\ShiftModel;
use App\Services\ApprovalService;
use App\Services\OcapService;
use App\Services\SecurityHelper;

class ShiftController
{
    private ShiftModel $shiftModel;

    public function __construct()
    {
        $this->shiftModel = new ShiftModel();
    }

    public function index(): void
    {
        $user = AuthController::requireAuth();
        $message = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF).';
            } elseif (isset($_POST['open_shift'])) {
                $sDate = trim((string)($_POST['shift_date'] ?? date('Y-m-d')));
                $sCode = (string)($_POST['shift_code'] ?? 'CA-SANG');
                $sLine = strtoupper(trim((string)($_POST['production_line'] ?? 'LINE-STEEL-01')));
                $sid = $this->shiftModel->openOrGetShift($sDate, $sCode, $sLine, (int)$user['id']);
                $message = "Đã mở / chọn phiên ca làm việc #{$sid} ({$sDate} · {$sCode} · {$sLine}). Hãy chạy Golden Sample để mở trạm.";
            } elseif (isset($_POST['run_golden_sample'])) {
                $sid = (int)($_POST['shift_id'] ?? 0);
                $res = $this->shiftModel->verifyGoldenSamples($sid, (int)$user['id']);
                if ($res['success']) {
                    SecurityHelper::logSecurityEvent('GOLDEN_SAMPLE_PASSED', "shift_id={$sid}");
                    $message = $res['detail'];
                } else {
                    $error = $res['detail'];
                }
            } elseif (isset($_POST['lock_shift'])) {
                $sid = (int)($_POST['shift_id'] ?? 0);
                $notes = trim((string)($_POST['handover_notes'] ?? ''));
                $esign = ApprovalService::recordSignedApproval([
                    'user'                 => $user,
                    'min_role'             => 'qc_lead',
                    'entity_type'          => 'SHIFT',
                    'entity_id'            => $sid,
                    'approval_type'        => 'SHIFT_LOCK_HANDOVER',
                    'meaning_of_signature' => 'Tôi xác nhận chốt số liệu cuối ca, khóa sổ dữ liệu kiểm định và bàn giao ca sau.',
                    'comment'              => $notes ?: 'Khóa sổ cuối ca sản xuất',
                    'password'             => (string)($_POST['esign_password'] ?? ''),
                    'require_password'     => true,
                ]);
                if (!$esign['success']) {
                    $error = $esign['error'];
                } elseif ($this->shiftModel->lockShift($sid, (int)$user['id'], $notes, (string)$esign['signature_hash'])) {
                    $message = "Đã ký số E-Signature Khóa sổ Ca #{$sid} thành công! Toàn bộ hồ sơ trong ca đã được đóng băng.";
                } else {
                    $error = 'Không thể khóa sổ ca (ca có thể đã bị khóa trước đó).';
                }
            } elseif (isset($_POST['decide_amendment'])) {
                $amendId = (int)($_POST['amendment_id'] ?? 0);
                $decision = (string)($_POST['decision'] ?? 'REJECTED');
                $comment = trim((string)($_POST['decision_comment'] ?? ''));
                $esign = ApprovalService::recordSignedApproval([
                    'user'                 => $user,
                    'min_role'             => 'qa_manager',
                    'entity_type'          => 'SHIFT_AMENDMENT',
                    'entity_id'            => $amendId,
                    'approval_type'        => 'AMENDMENT_' . $decision,
                    'decision'             => $decision === 'APPROVED' ? 'APPROVED' : 'REJECTED',
                    'meaning_of_signature' => "Tôi (QA Manager) phê duyệt quyết định {$decision} cho phiếu điều chỉnh sau khóa ca #{$amendId}.",
                    'comment'              => $comment,
                    'password'             => (string)($_POST['esign_password'] ?? ''),
                    'require_password'     => true,
                ]);
                if (!$esign['success']) {
                    $error = $esign['error'];
                } elseif ($this->shiftModel->decideAmendment($amendId, $decision, $comment, (int)$user['id'])) {
                    $message = "Đã xử lý phiếu yêu cầu điều chỉnh #{$amendId} ({$decision}).";
                } else {
                    $error = 'Không thể xử lý phiếu điều chỉnh.';
                }
            } elseif (isset($_POST['resolve_ocap'])) {
                if (!ApprovalService::hasMinRole($user, 'qc_lead')) {
                    $error = 'Chỉ QC Lead, QA Manager hoặc Admin được xác nhận xử lý cảnh báo dừng chuyền Andon/OCAP.';
                } else {
                    $alertId = (int)($_POST['alert_id'] ?? 0);
                    $newSt = (string)($_POST['alert_status'] ?? 'RESOLVED');
                    $note = trim((string)($_POST['resolution_note'] ?? ''));
                    if (OcapService::resolveAlert($alertId, $newSt, $note, (int)$user['id'])) {
                        $message = "Đã cập nhật cảnh báo Andon/OCAP #{$alertId} sang {$newSt}.";
                    } else {
                        $error = 'Vui lòng nhập nguyên nhân & biện pháp khắc phục trước khi đóng cảnh báo Andon.';
                    }
                }
            }
        }

        $shifts = $this->shiftModel->getAll(25);
        $amendments = $this->shiftModel->getAmendments();
        $ocapAlerts = OcapService::getAlerts(null, 30);

        require __DIR__ . '/../../templates/qms/shifts.php';
    }

    public function printHandover(): void
    {
        AuthController::requireAuth();
        $id = (int)($_GET['id'] ?? 0);
        $shift = $this->shiftModel->getById($id);
        if (!$shift) {
            header('Location: index.php?page=shifts');
            exit;
        }
        $snapshot = !empty($shift['summary_json'])
            ? (json_decode((string)$shift['summary_json'], true) ?: $this->shiftModel->buildShiftSnapshot($shift))
            : $this->shiftModel->buildShiftSnapshot($shift);

        require __DIR__ . '/../../templates/qms/shift_handover_print.php';
    }
}
