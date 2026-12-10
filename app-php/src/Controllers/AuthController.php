<?php

namespace App\Controllers;

use App\Config\Database;
use App\Services\SecurityHelper;

class AuthController
{
    public function __construct()
    {
        SecurityHelper::startSecureSession();
    }

    public function login(): void
    {
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên làm việc không hợp lệ hoặc đã hết hạn (CSRF). Vui lòng tải lại trang.';
            } else {
                $username = trim($_POST['username'] ?? '');
                $password = (string)($_POST['password'] ?? '');

                $lockRemaining = SecurityHelper::isLoginLocked(5, 60, $username);
                if ($lockRemaining > 0) {
                    $error = "Bạn đã nhập sai quá số lần quy định. Vui lòng thử lại sau {$lockRemaining} giây.";
                } elseif ($username === '' || $password === '' || strlen($username) > 50 || strlen($password) > 128) {
                    $error = 'Vui lòng nhập tên đăng nhập và mật khẩu hợp lệ.';
                } else {
                    try {
                        $db = Database::getConnection();
                        $stmt = $db->prepare("SELECT id, username, password_hash, full_name, role FROM users WHERE username = :u AND is_active = 1 LIMIT 1");
                        $stmt->execute([':u' => $username]);
                        $user = $stmt->fetch();

                        // Luôn chạy password_verify với dummy hash khi không tìm thấy user để chống Timing Attack dò tài khoản
                        $dummyHash = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
                        $targetHash = $user ? (string)$user['password_hash'] : $dummyHash;
                        $passwordOk = password_verify($password, $targetHash);

                        if ($user && $passwordOk) {
                            SecurityHelper::clearLoginAttempts($username);
                            session_regenerate_id(true);
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $_SESSION['auth_verified_at'] = time();
                            $_SESSION['user'] = [
                                'id'        => (int)$user['id'],
                                'username'  => $user['username'],
                                'full_name' => $user['full_name'],
                                'role'      => $user['role']
                            ];
                            SecurityHelper::logSecurityEvent('LOGIN_SUCCESS', "username={$username}");
                            header('Location: index.php?page=inspection');
                            exit;
                        } else {
                            SecurityHelper::recordFailedLogin(5, 60, $username);
                            SecurityHelper::logSecurityEvent('LOGIN_FAILED', "username={$username}");
                            $error = 'Tên đăng nhập hoặc mật khẩu không chính xác.';
                        }
                    } catch (\Throwable $e) {
                        error_log('[AuthController::login] ' . $e->getMessage());
                        $error = 'Không thể kết nối hệ thống xác thực. Vui lòng thử lại sau.';
                    }
                }
            }
        }

        require __DIR__ . '/../../templates/auth/login.php';
    }

    public function changePassword(): void
    {
        $sessionUser = self::requireAuth();
        $message = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF).';
            } else {
                $current = (string)($_POST['current_password'] ?? '');
                $newPw = (string)($_POST['new_password'] ?? '');
                $confirm = (string)($_POST['confirm_password'] ?? '');

                $db = Database::getConnection();
                $stmt = $db->prepare('SELECT password_hash FROM users WHERE id = :id AND is_active = 1 LIMIT 1');
                $stmt->execute([':id' => (int)$sessionUser['id']]);
                $row = $stmt->fetch();

                if (!$row || !password_verify($current, (string)$row['password_hash'])) {
                    SecurityHelper::logSecurityEvent('PASSWORD_CHANGE_FAILED', 'invalid_current_password');
                    $error = 'Mật khẩu hiện tại không chính xác.';
                } elseif ($newPw !== $confirm) {
                    $error = 'Xác nhận mật khẩu mới không khớp.';
                } elseif (hash_equals($current, $newPw)) {
                    $error = 'Mật khẩu mới không được trùng với mật khẩu hiện tại.';
                } elseif (($pwErr = SecurityHelper::validatePasswordStrength($newPw)) !== null) {
                    $error = $pwErr;
                } else {
                    $hash = password_hash($newPw, PASSWORD_BCRYPT);
                    $db->prepare('UPDATE users SET password_hash = :h WHERE id = :id')
                        ->execute([':h' => $hash, ':id' => (int)$sessionUser['id']]);
                    session_regenerate_id(true);
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    SecurityHelper::logSecurityEvent('PASSWORD_CHANGED', 'self-service');
                    $message = 'Đã cập nhật mật khẩu mới thành công.';
                }
            }
        }

        require __DIR__ . '/../../templates/auth/change_password.php';
    }

    public function profile(): void
    {
        $sessionUser = self::requireAuth();
        $uid = (int)$sessionUser['id'];
        $db = Database::getConnection();
        $message = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                $error = 'Phiên gửi biểu mẫu không hợp lệ (CSRF).';
            } else {
                $fullName = trim((string)($_POST['full_name'] ?? ''));
                if ($fullName === '' || mb_strlen($fullName) > 100) {
                    $error = 'Họ và tên không được để trống (tối đa 100 ký tự).';
                } else {
                    $db->prepare('UPDATE users SET full_name = :fn WHERE id = :id')
                        ->execute([':fn' => $fullName, ':id' => $uid]);
                    $_SESSION['user']['full_name'] = $fullName;
                    $message = 'Đã cập nhật hồ sơ cá nhân.';
                }
            }
        }

        $stmt = $db->prepare('SELECT id, username, full_name, role FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $uid]);
        $profile = $stmt->fetch() ?: $sessionUser;

        $uploaded = 0;
        $overrides = 0;
        try {
            $q1 = $db->prepare('SELECT COUNT(*) FROM product_inspections WHERE operator_id = :id');
            $q1->execute([':id' => $uid]);
            $uploaded = (int)$q1->fetchColumn();
        } catch (\Throwable $e) {
            $uploaded = 0;
        }
        try {
            $q2 = $db->prepare("SELECT COUNT(*) FROM inspection_history WHERE user_id = :id AND action = 'LABEL_OVERRIDE'");
            $q2->execute([':id' => $uid]);
            $overrides = (int)$q2->fetchColumn();
        } catch (\Throwable $e) {
            $overrides = 0;
        }

        $myStats = [
            'uploaded'  => $uploaded,
            'overrides' => $overrides,
        ];

        require __DIR__ . '/../../templates/auth/profile.php';
    }

    public function logout(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            die('Yêu cầu đăng xuất phải thực hiện qua biểu mẫu hợp lệ (CSRF).');
        }

        $username = $_SESSION['user']['username'] ?? 'guest';
        SecurityHelper::logSecurityEvent('LOGOUT', "username={$username}");

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
        header('Location: index.php?page=login');
        exit;
    }

    public static function checkAuth(): ?array
    {
        SecurityHelper::startSecureSession();
        $user = $_SESSION['user'] ?? null;
        if (!$user || empty($user['id'])) {
            return null;
        }

        // Định kỳ mỗi 60 giây đối chiếu lại CSDL để thu hồi tức thì tài khoản vừa bị khóa hoặc đổi quyền
        $lastVerified = (int)($_SESSION['auth_verified_at'] ?? 0);
        if ((time() - $lastVerified) >= 60) {
            try {
                $db = Database::getConnection();
                $stmt = $db->prepare('SELECT id, username, full_name, role, is_active FROM users WHERE id = :id LIMIT 1');
                $stmt->execute([':id' => (int)$user['id']]);
                $fresh = $stmt->fetch();
                if (!$fresh || (int)($fresh['is_active'] ?? 0) !== 1) {
                    SecurityHelper::logSecurityEvent('SESSION_REVOKED', 'account_inactive id=' . (int)$user['id']);
                    $_SESSION = [];
                    session_regenerate_id(true);
                    return null;
                }
                $_SESSION['user'] = [
                    'id'        => (int)$fresh['id'],
                    'username'  => $fresh['username'],
                    'full_name' => $fresh['full_name'],
                    'role'      => $fresh['role'],
                ];
                $_SESSION['auth_verified_at'] = time();
                $user = $_SESSION['user'];
            } catch (\Throwable $e) {
                // Giữ phiên hiện tại nếu CSDL tạm thời bận
            }
        }

        return $user;
    }

    public static function requireAuth(bool $jsonResponse = false): array
    {
        $user = self::checkAuth();
        if (!$user) {
            if ($jsonResponse) {
                header('Content-Type: application/json; charset=UTF-8');
                http_response_code(401);
                echo json_encode(['success' => false, 'error' => 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: index.php?page=login');
            exit;
        }
        return $user;
    }

    /**
     * Kiểm tra phân quyền RBAC tập trung theo danh sách vai trò cho phép
     */
    public static function requireRole(array $allowedRoles, bool $jsonResponse = false): array
    {
        $user = self::requireAuth($jsonResponse);
        $role = (string)($user['role'] ?? '');
        if (!in_array($role, $allowedRoles, true)) {
            SecurityHelper::logSecurityEvent('RBAC_DENIED', 'role=' . $role . ' uri=' . ($_SERVER['REQUEST_URI'] ?? ''));
            http_response_code(403);
            if ($jsonResponse) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['success' => false, 'error' => 'Tài khoản của bạn không đủ quyền thực hiện thao tác này.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            die('Bạn không có quyền truy cập chức năng này.');
        }
        return $user;
    }

    /**
     * Xác thực CSRF Token tập trung cho các API / Controller action
     */
    public static function verifyCsrfToken(bool $jsonResponse = true): void
    {
        if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            if ($jsonResponse) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['success' => false, 'error' => 'Phiên gửi biểu mẫu không hợp lệ (CSRF). Vui lòng tải lại trang.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            die('Phiên gửi biểu mẫu không hợp lệ (CSRF). Vui lòng tải lại trang.');
        }
    }
}
