<?php

namespace App\Services;

class SecurityHelper
{
    /**
     * Khởi tạo phiên làm việc (Session) với các cờ bảo mật cookie an toàn
     */
    public static function startSecureSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['SERVER_PORT'] ?? null) == 443);

            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');

            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'domain'   => '',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            session_start();
        }

        // Tự động hết hạn phiên đăng nhập sau 30 phút không hoạt động
        $idleLimit = 1800;
        if (!empty($_SESSION['user']) && isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > $idleLimit) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['last_activity'] = time();
    }

    /**
     * Gửi các HTTP Security Headers chống Clickjacking, MIME sniffing, XSS
     */
    public static function sendSecurityHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('X-Permitted-Cross-Domain-Policies: none');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
        header(
            "Content-Security-Policy: default-src 'self'; " .
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net; " .
            "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; " .
            "font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com data:; " .
            "img-src 'self' data: blob:; " .
            "connect-src 'self';"
        );
    }

    /**
     * Tạo hoặc lấy CSRF Token hiện tại trong Session
     */
    public static function getCsrfToken(): string
    {
        self::startSecureSession();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Sinh thẻ <input type="hidden"> chứa CSRF Token cho các form HTML
     */
    public static function csrfField(): string
    {
        $token = htmlspecialchars(self::getCsrfToken(), ENT_QUOTES, 'UTF-8');
        return '<input type="hidden" name="csrf_token" value="' . $token . '">';
    }

    /**
     * Xác thực CSRF Token trên mọi yêu cầu POST
     */
    public static function verifyCsrfToken(?string $submittedToken): bool
    {
        self::startSecureSession();
        if (empty($_SESSION['csrf_token']) || empty($submittedToken)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $submittedToken);
    }

    /**
     * Kiểm tra tệp ảnh tải lên bằng Magic Bytes (finfo + getimagesize), chống giả mạo đuôi file
     *
     * @return array{valid: bool, ext: string|null, error: string|null}
     */
    public static function validateUploadedImage(array $file, int $maxBytes = 10485760): array
    {
        if (!isset($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['valid' => false, 'ext' => null, 'error' => 'Vui lòng chọn tệp ảnh bề mặt hợp lệ.'];
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            $maxMb = round($maxBytes / (1024 * 1024));
            return ['valid' => false, 'ext' => null, 'error' => "Kích thước ảnh phải từ 1 byte đến tối đa {$maxMb} MB."];
        }

        $tmpPath = $file['tmp_name'];
        if (!is_uploaded_file($tmpPath) && !file_exists($tmpPath)) {
            return ['valid' => false, 'ext' => null, 'error' => 'Tệp tải lên không hợp lệ.'];
        }

        $allowedMimeToExt = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/bmp'  => 'bmp',
            'image/x-ms-bmp' => 'bmp',
        ];

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $realMime = $finfo ? finfo_file($finfo, $tmpPath) : null;
            if ($finfo) {
                finfo_close($finfo);
            }
            if (!$realMime || !isset($allowedMimeToExt[$realMime])) {
                return ['valid' => false, 'ext' => null, 'error' => 'Nội dung tệp không phải ảnh JPG, PNG hoặc BMP hợp lệ.'];
            }
        }

        $imageInfo = @getimagesize($tmpPath);
        if ($imageInfo === false) {
            return ['valid' => false, 'ext' => null, 'error' => 'Không thể xác minh cấu trúc ảnh hợp lệ.'];
        }

        $typeMap = [
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG  => 'png',
            IMAGETYPE_BMP  => 'bmp',
        ];

        $imgType = $imageInfo[2] ?? null;
        if (!isset($typeMap[$imgType])) {
            return ['valid' => false, 'ext' => null, 'error' => 'Chỉ chấp nhận ảnh định dạng JPEG, PNG hoặc BMP.'];
        }

        return ['valid' => true, 'ext' => $typeMap[$imgType], 'error' => null];
    }

    /**
     * Chống CSV Formula Injection (DDE/Excel Injection)
     */
    public static function sanitizeCsvCell(mixed $value): string
    {
        $str = (string)($value ?? '');
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
            return "'" . $str;
        }
        return $str;
    }

    /**
     * Chống Brute-Force: kiểm tra xem người dùng có đang bị tạm khóa đăng nhập không
     */
    public static function isLoginLocked(int $maxAttempts = 5, int $lockSeconds = 60): int
    {
        self::startSecureSession();
        $lockedUntil = (int)($_SESSION['login_locked_until'] ?? 0);
        if ($lockedUntil > time()) {
            return $lockedUntil - time();
        }
        if ($lockedUntil > 0 && $lockedUntil <= time()) {
            unset($_SESSION['login_locked_until'], $_SESSION['login_attempts']);
        }
        return 0;
    }

    public static function recordFailedLogin(int $maxAttempts = 5, int $lockSeconds = 60): void
    {
        self::startSecureSession();
        $attempts = (int)($_SESSION['login_attempts'] ?? 0) + 1;
        $_SESSION['login_attempts'] = $attempts;
        if ($attempts >= $maxAttempts) {
            $_SESSION['login_locked_until'] = time() + $lockSeconds;
        }
    }

    public static function clearLoginAttempts(): void
    {
        self::startSecureSession();
        unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);
    }

    /**
     * Kiểm tra độ mạnh mật khẩu (tối thiểu 8 ký tự, gồm cả chữ và số)
     */
    public static function validatePasswordStrength(string $password): ?string
    {
        if (strlen($password) < 8) {
            return 'Mật khẩu phải có ít nhất 8 ký tự.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            return 'Mật khẩu phải chứa ít nhất 1 chữ cái và 1 chữ số.';
        }
        return null;
    }

    /**
     * Ghi nhật ký sự kiện bảo mật (JSON Lines) ngoài thư mục public
     */
    public static function logSecurityEvent(string $event, string $detail = ''): void
    {
        $entry = json_encode([
            'ts'     => date('c'),
            'event'  => $event,
            'ip'     => $_SERVER['REMOTE_ADDR'] ?? 'cli',
            'user'   => $_SESSION['user']['username'] ?? 'guest',
            'detail' => mb_substr($detail, 0, 300),
        ], JSON_UNESCAPED_UNICODE);
        @file_put_contents(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qc_security_audit.log', $entry . "\n", FILE_APPEND | LOCK_EX);
    }
}
