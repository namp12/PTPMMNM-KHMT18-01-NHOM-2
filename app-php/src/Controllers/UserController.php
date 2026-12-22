<?php

namespace App\Controllers;

use App\Models\UserModel;
use App\Services\SecurityHelper;

class UserController
{
    private UserModel $userModel;

    public function __construct()
    {
        $this->userModel = new UserModel();
    }

    /**
     * Quản lý tài khoản QC (chỉ dành cho role admin)
     */
    public function index(): void
    {
        $currentUser = AuthController::requireRole(['admin']);

        $message = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF). Vui lòng tải lại trang.';
            } elseif (isset($_POST['create_user'])) {
                $username = trim($_POST['username'] ?? '');
                $fullName = trim($_POST['full_name'] ?? '');
                $password = (string)($_POST['password'] ?? '');
                $role = $_POST['role'] ?? 'qc_operator';

                if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
                    $error = 'Tên đăng nhập chỉ gồm chữ, số, (- _ .) và dài 3–50 ký tự.';
                } elseif (($pwErr = SecurityHelper::validatePasswordStrength($password)) !== null) {
                    $error = $pwErr;
                } elseif ($fullName === '' || mb_strlen($fullName) > 100) {
                    $error = 'Họ tên không hợp lệ.';
                } elseif (!in_array($role, ['qc_operator', 'qc_lead', 'qa_manager', 'admin'], true)) {
                    $error = 'Vai trò không hợp lệ.';
                } else {
                    try {
                        $this->userModel->create($username, $password, $fullName, $role);
                        SecurityHelper::logSecurityEvent('USER_CREATED', "username={$username} role={$role}");
                        $message = "Đã tạo tài khoản mới: {$username}";
                    } catch (\Throwable $e) {
                        error_log('[UserController::create] ' . $e->getMessage());
                        $error = 'Không thể tạo tài khoản (tên đăng nhập có thể đã tồn tại).';
                    }
                }
            } elseif (isset($_POST['toggle_user_id'])) {
                $targetId = (int)$_POST['toggle_user_id'];
                $newActive = ((int)($_POST['new_active'] ?? 0)) === 1;
                if ($targetId === (int)$currentUser['id']) {
                    $error = 'Không thể tự khóa tài khoản admin đang đăng nhập.';
                } else {
                    $this->userModel->toggleActive($targetId, $newActive);
                    SecurityHelper::logSecurityEvent('USER_STATUS_CHANGED', "target_id={$targetId} active=" . ($newActive ? '1' : '0'));
                    $message = 'Đã cập nhật trạng thái hoạt động tài khoản #' . $targetId;
                }
            } elseif (isset($_POST['reset_password_user_id'])) {
                $targetId = (int)$_POST['reset_password_user_id'];
                $newPass = (string)($_POST['new_password'] ?? '');
                if (($pwErr = SecurityHelper::validatePasswordStrength($newPass)) !== null) {
                    $error = $pwErr;
                } else {
                    $this->userModel->resetPassword($targetId, $newPass);
                    SecurityHelper::logSecurityEvent('USER_PASSWORD_RESET', "target_id={$targetId}");
                    $message = 'Đã đặt lại mật khẩu (BCRYPT) cho tài khoản #' . $targetId;
                }
            }
        }

        $users = $this->userModel->getAll();
        require __DIR__ . '/../../templates/users/staff_access.php';
    }

    /**
     * Xem nhật ký sự kiện bảo mật (chỉ Admin)
     */
    public function securityLogs(): void
    {
        AuthController::requireRole(['admin']);

        $eventFilter = trim((string)($_GET['event'] ?? ''));
        $logs = SecurityHelper::readSecurityLogs($eventFilter, 200);

        require __DIR__ . '/../../templates/users/security_logs.php';
    }
}
