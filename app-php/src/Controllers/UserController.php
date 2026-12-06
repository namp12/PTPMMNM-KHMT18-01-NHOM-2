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
        $currentUser = AuthController::requireAuth();
        if (($currentUser['role'] ?? '') !== 'admin') {
            http_response_code(403);
            die('Bạn không có quyền truy cập trang Quản lý tài khoản (chỉ dành cho Admin).');
        }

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
                } elseif (strlen($password) < 6 || strlen($password) > 128) {
                    $error = 'Mật khẩu phải dài tối thiểu 6 ký tự.';
                } elseif ($fullName === '' || mb_strlen($fullName) > 100) {
                    $error = 'Họ tên không hợp lệ.';
                } elseif (!in_array($role, ['qc_operator', 'qc_lead', 'admin'], true)) {
                    $error = 'Vai trò không hợp lệ.';
                } else {
                    try {
                        $this->userModel->create($username, $password, $fullName, $role);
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
                    $message = 'Đã cập nhật trạng thái hoạt động tài khoản #' . $targetId;
                }
            } elseif (isset($_POST['reset_password_user_id'])) {
                $targetId = (int)$_POST['reset_password_user_id'];
                $newPass = (string)($_POST['new_password'] ?? '');
                if (strlen($newPass) < 6 || strlen($newPass) > 128) {
                    $error = 'Mật khẩu mới phải từ 6 ký tự trở lên.';
                } else {
                    $this->userModel->resetPassword($targetId, $newPass);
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
        $currentUser = AuthController::requireAuth();
        if (($currentUser['role'] ?? '') !== 'admin') {
            SecurityHelper::logSecurityEvent('RBAC_DENIED', 'security_logs');
            http_response_code(403);
            die('Chỉ Quản trị viên (admin) mới được xem nhật ký bảo mật.');
        }

        $eventFilter = trim((string)($_GET['event'] ?? ''));
        $logFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qc_security_audit.log';
        $logs = [];
        if (is_file($logFile)) {
            $lines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach (array_reverse($lines) as $line) {
                $item = json_decode($line, true);
                if (!is_array($item)) {
                    continue;
                }
                if ($eventFilter !== '' && ($item['event'] ?? '') !== $eventFilter) {
                    continue;
                }
                $logs[] = $item;
                if (count($logs) >= 200) {
                    break;
                }
            }
        }

        require __DIR__ . '/../../templates/users/security_logs.php';
    }
}
