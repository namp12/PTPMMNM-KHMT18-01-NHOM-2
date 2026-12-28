<?php

namespace App\Services;

class SecurityHelper
{
    private const MAX_IMAGE_PIXELS = 25000000; // ~25MP chống Decompression Bomb
    private const MAX_AUDIT_LOG_BYTES = 5242880; // 5 MB

    /**
     * Khởi tạo phiên làm việc (Session) với các cờ bảo mật cookie an toàn
     */
    public static function startSecureSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            $isHttps = self::isHttpsRequest();

            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.use_trans_sid', '0');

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
        $idleLimit = max(300, (int)(getenv('SESSION_IDLE_TIMEOUT') ?: 1800));
        if (!empty($_SESSION['user']) && isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > $idleLimit) {
            $expiredUser = $_SESSION['user']['username'] ?? 'unknown';
            $_SESSION = [];
            session_regenerate_id(true);
            self::logSecurityEvent('SESSION_EXPIRED', "username={$expiredUser}");
        }
        $_SESSION['last_activity'] = time();
    }

    public static function isHttpsRequest(): bool
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            return true;
        }
        if ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443) {
            return true;
        }
        if (self::isTrustedProxy($_SERVER['REMOTE_ADDR'] ?? '') && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
            return true;
        }
        return false;
    }

    /**
     * Lấy địa chỉ IP thực của client, chỉ tin cậy X-Forwarded-For khi đến từ TRUSTED_PROXIES
     */
    public static function getClientIp(): string
    {
        $remoteAddr = (string)($_SERVER['REMOTE_ADDR'] ?? 'cli');
        if ($remoteAddr !== 'cli' && self::isTrustedProxy($remoteAddr) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']);
            $candidate = trim($parts[0]);
            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                return $candidate;
            }
        }
        return $remoteAddr;
    }

    private static function isTrustedProxy(string $ip): bool
    {
        $raw = trim((string)(getenv('TRUSTED_PROXIES') ?: ''));
        if ($raw === '' || $ip === '') {
            return false;
        }
        $trusted = array_map('trim', explode(',', $raw));
        return in_array($ip, $trusted, true);
    }

    /**
     * Gửi các HTTP Security Headers chống Clickjacking, MIME sniffing, XSS, Cross-Origin leaks
     */
    public static function sendSecurityHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        header_remove('X-Powered-By');
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('X-Permitted-Cross-Domain-Policies: none');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Cross-Origin-Resource-Policy: same-origin');
        header('Permissions-Policy: camera=(self), microphone=(), geolocation=(), payment=(), usb=()');
        if (self::isHttpsRequest()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
        header(
            "Content-Security-Policy: default-src 'self'; " .
            "base-uri 'self'; " .
            "form-action 'self'; " .
            "frame-ancestors 'self'; " .
            "object-src 'none'; " .
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net; " .
            "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; " .
            "font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com data:; " .
            "img-src 'self' data: blob: https://api.qrserver.com; " .
            "media-src 'self' blob:; " .
            "connect-src 'self' ws://127.0.0.1:8000 ws://localhost:8000 http://127.0.0.1:8000 http://localhost:8000;"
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
     * Xác thực CSRF Token trên mọi yêu cầu POST (hỗ trợ cả Header X-CSRF-Token)
     */
    public static function verifyCsrfToken(?string $submittedToken = null): bool
    {
        self::startSecureSession();
        $candidate = $submittedToken ?? ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null));
        if (empty($_SESSION['csrf_token']) || empty($candidate) || !is_string($candidate)) {
            self::logSecurityEvent('CSRF_FAILED', 'uri=' . ($_SERVER['REQUEST_URI'] ?? ''));
            return false;
        }
        $valid = hash_equals($_SESSION['csrf_token'], $candidate);
        if (!$valid) {
            self::logSecurityEvent('CSRF_FAILED', 'uri=' . ($_SERVER['REQUEST_URI'] ?? ''));
        }
        return $valid;
    }

    /**
     * Kiểm tra tệp ảnh tải lên bằng Magic Bytes + giới hạn độ phân giải (chống giả mạo đuôi file & Pixel Bomb)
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
            'image/jpeg'     => 'jpg',
            'image/png'      => 'png',
            'image/bmp'      => 'bmp',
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

        $width = (int)($imageInfo[0] ?? 0);
        $height = (int)($imageInfo[1] ?? 0);
        if ($width <= 0 || $height <= 0 || ($width * $height) > self::MAX_IMAGE_PIXELS) {
            return ['valid' => false, 'ext' => null, 'error' => 'Độ phân giải ảnh vượt quá giới hạn an toàn (tối đa 25 MP).'];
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
     * Giải mã & xác thực chuỗi Base64 ảnh trả về từ AI Service trước khi ghi xuống ổ đĩa
     */
    public static function decodeValidatedImageBase64(string $b64, int $maxBytes = 15728640): ?string
    {
        if ($b64 === '') {
            return null;
        }
        if (str_contains($b64, ',')) {
            $b64 = explode(',', $b64, 2)[1];
        }
        $bytes = base64_decode($b64, true);
        if ($bytes === false || strlen($bytes) < 16 || strlen($bytes) > $maxBytes) {
            return null;
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false) {
            return null;
        }
        $w = (int)($info[0] ?? 0);
        $h = (int)($info[1] ?? 0);
        $type = $info[2] ?? null;
        if ($w <= 0 || $h <= 0 || ($w * $h) > self::MAX_IMAGE_PIXELS) {
            return null;
        }
        if (!in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_BMP], true)) {
            return null;
        }
        return $bytes;
    }

    /**
     * Phân giải đường dẫn con an toàn bên trong thư mục gốc (chống Path Traversal & Prefix Collision)
     */
    public static function resolvePathWithin(string $baseDir, string $relativePath): ?string
    {
        $realBase = realpath($baseDir);
        if ($realBase === false || !is_dir($realBase)) {
            return null;
        }
        $cleanRel = ltrim(str_replace(['\\', "\0"], ['/', ''], $relativePath), '/');
        if ($cleanRel === '') {
            return null;
        }
        $candidate = realpath($realBase . DIRECTORY_SEPARATOR . $cleanRel);
        if ($candidate === false || !is_file($candidate)) {
            return null;
        }
        $basePrefix = rtrim($realBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($candidate, $basePrefix)) {
            return null;
        }
        return $candidate;
    }

    /**
     * Kiểm tra URL outbound an toàn (chống SSRF vào mạng nội bộ, localhost, cloud metadata 169.254.169.254)
     */
    public static function isSafeOutboundUrl(string $url): bool
    {
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $parts = parse_url($url);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower(trim((string)($parts['host'] ?? ''), '[]'));
        if (!in_array($scheme, ['https', 'http'], true) || $host === '') {
            return false;
        }
        if (in_array($host, ['localhost', 'localhost.localdomain'], true) || str_ends_with($host, '.internal') || str_ends_with($host, '.local')) {
            return false;
        }

        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips[] = $host;
        } else {
            $resolved = @gethostbynamel($host);
            if (is_array($resolved)) {
                $ips = array_merge($ips, $resolved);
            }
            if (function_exists('dns_get_record')) {
                $aaaa = @dns_get_record($host, DNS_AAAA);
                if (is_array($aaaa)) {
                    foreach ($aaaa as $rec) {
                        if (!empty($rec['ipv6'])) {
                            $ips[] = $rec['ipv6'];
                        }
                    }
                }
            }
        }

        if (empty($ips)) {
            return false;
        }

        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Chống CSV Formula Injection (DDE/Excel Injection)
     */
    public static function sanitizeCsvCell(mixed $value): string
    {
        $str = (string)($value ?? '');
        if ($str !== '' && preg_match('/^[\s]*[=+\-@\t\r]/', $str)) {
            return "'" . $str;
        }
        return $str;
    }

    /**
     * Thư mục lưu trữ nội bộ ngoài public/ cho nhật ký kiểm toán & bộ đếm rate-limit
     */
    private static function getPrivateSecurityDir(): string
    {
        $dir = __DIR__ . '/../../storage/security';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            return $dir;
        }
        return sys_get_temp_dir();
    }

    /**
     * Giới hạn tần suất gọi API (Sliding Window Rate Limiter theo IP + Session/User)
     */
    public static function checkRateLimit(string $action, int $maxRequests = 30, int $windowSeconds = 60): bool
    {
        $actor = ($_SESSION['user']['id'] ?? null) !== null
            ? ('u_' . (int)$_SESSION['user']['id'])
            : ('ip_' . self::getClientIp());
        $key = hash('sha256', $action . '|' . $actor);
        $file = self::getPrivateSecurityDir() . DIRECTORY_SEPARATOR . 'rl_' . substr($key, 0, 24) . '.json';

        $now = time();
        $allowed = true;

        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            return true;
        }

        if (flock($fp, LOCK_EX)) {
            $raw = stream_get_contents($fp);
            $timestamps = is_string($raw) && $raw !== '' ? (json_decode($raw, true) ?: []) : [];
            $cutoff = $now - $windowSeconds;
            $timestamps = array_values(array_filter($timestamps, static fn($ts) => is_int($ts) && $ts > $cutoff));

            if (count($timestamps) >= $maxRequests) {
                $allowed = false;
            } else {
                $timestamps[] = $now;
            }

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($timestamps));
            fflush($fp);
            flock($fp, LOCK_UN);
        }
        fclose($fp);

        if (!$allowed) {
            self::logSecurityEvent('RATE_LIMITED', "action={$action}");
        }
        return $allowed;
    }

    private static function getLoginLockFile(string $username = ''): string
    {
        $ip = self::getClientIp();
        $normUser = strtolower(trim($username));
        $key = hash('sha256', 'login_guard|' . $ip . '|' . $normUser);
        return self::getPrivateSecurityDir() . DIRECTORY_SEPARATOR . 'lock_' . substr($key, 0, 24) . '.json';
    }

    private static function readLockState(string $file): array
    {
        if (!is_file($file)) {
            return ['attempts' => 0, 'locked_until' => 0];
        }
        $data = json_decode((string)@file_get_contents($file), true);
        return is_array($data)
            ? ['attempts' => (int)($data['attempts'] ?? 0), 'locked_until' => (int)($data['locked_until'] ?? 0)]
            : ['attempts' => 0, 'locked_until' => 0];
    }

    /**
     * Chống Brute-Force bền vững theo cả Session + Địa chỉ IP + Tài khoản (chống bypass không gửi cookie)
     */
    public static function isLoginLocked(int $maxAttempts = 5, int $lockSeconds = 60, string $username = ''): int
    {
        self::startSecureSession();
        $now = time();
        $remaining = 0;

        $sessionLockedUntil = (int)($_SESSION['login_locked_until'] ?? 0);
        if ($sessionLockedUntil > $now) {
            $remaining = max($remaining, $sessionLockedUntil - $now);
        } elseif ($sessionLockedUntil > 0) {
            unset($_SESSION['login_locked_until'], $_SESSION['login_attempts']);
        }

        // Kiểm tra khóa theo IP chung và theo cặp IP + Username
        $files = [self::getLoginLockFile('')];
        if ($username !== '') {
            $files[] = self::getLoginLockFile($username);
        }
        foreach ($files as $file) {
            $state = self::readLockState($file);
            if ($state['locked_until'] > $now) {
                $remaining = max($remaining, $state['locked_until'] - $now);
            } elseif ($state['locked_until'] > 0 && $state['locked_until'] <= $now) {
                @unlink($file);
            }
        }

        return $remaining;
    }

    public static function recordFailedLogin(int $maxAttempts = 5, int $lockSeconds = 60, string $username = ''): void
    {
        self::startSecureSession();
        $now = time();
        $attempts = (int)($_SESSION['login_attempts'] ?? 0) + 1;
        $_SESSION['login_attempts'] = $attempts;
        if ($attempts >= $maxAttempts) {
            $_SESSION['login_locked_until'] = $now + $lockSeconds;
        }

        // Ghi nhận thất bại theo cặp (IP + Username) và theo IP tổng (ngưỡng 2x chống password spraying)
        $targets = [
            [self::getLoginLockFile(''), $maxAttempts * 2],
        ];
        if ($username !== '') {
            $targets[] = [self::getLoginLockFile($username), $maxAttempts];
        }

        $justLocked = false;
        foreach ($targets as [$file, $limit]) {
            $fp = @fopen($file, 'c+');
            if ($fp === false) {
                continue;
            }
            if (flock($fp, LOCK_EX)) {
                $raw = stream_get_contents($fp);
                $state = is_string($raw) && $raw !== '' ? (json_decode($raw, true) ?: []) : [];
                $cnt = (int)($state['attempts'] ?? 0) + 1;
                $lockedUntil = (int)($state['locked_until'] ?? 0);
                if ($cnt >= $limit) {
                    // Exponential backoff tối đa 15 phút nếu tiếp tục cố thử
                    $multiplier = min(15, max(1, $cnt - $limit + 1));
                    $lockedUntil = $now + ($lockSeconds * $multiplier);
                    $justLocked = true;
                }
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, json_encode(['attempts' => $cnt, 'locked_until' => $lockedUntil, 'updated_at' => $now]));
                fflush($fp);
                flock($fp, LOCK_UN);
            }
            fclose($fp);
        }

        if ($justLocked) {
            self::logSecurityEvent('LOGIN_LOCKED', "username={$username}");
        }
    }

    public static function clearLoginAttempts(string $username = ''): void
    {
        self::startSecureSession();
        unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);
        @unlink(self::getLoginLockFile(''));
        if ($username !== '') {
            @unlink(self::getLoginLockFile($username));
        }
    }

    /**
     * Kiểm tra độ mạnh mật khẩu (tối thiểu 8 ký tự, tối đa 128 ký tự, gồm cả chữ và số)
     */
    public static function validatePasswordStrength(string $password): ?string
    {
        if (strlen($password) < 8 || strlen($password) > 128) {
            return 'Mật khẩu phải dài từ 8 đến 128 ký tự.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            return 'Mật khẩu phải chứa ít nhất 1 chữ cái và 1 chữ số.';
        }
        return null;
    }

    public static function getSecurityAuditLogPath(): string
    {
        return self::getPrivateSecurityDir() . DIRECTORY_SEPARATOR . 'qc_security_audit.log';
    }

    /**
     * Ghi nhật ký sự kiện bảo mật (JSON Lines) ngoài thư mục public, tự động xoay vòng khi vượt 5MB
     */
    public static function logSecurityEvent(string $event, string $detail = ''): void
    {
        $logPath = self::getSecurityAuditLogPath();
        if (is_file($logPath) && @filesize($logPath) > self::MAX_AUDIT_LOG_BYTES) {
            @rename($logPath, $logPath . '.1');
        }

        $cleanDetail = preg_replace('/[\r\n\t]+/', ' ', $detail) ?? '';
        $entry = json_encode([
            'ts'     => date('c'),
            'event'  => $event,
            'ip'     => self::getClientIp(),
            'user'   => $_SESSION['user']['username'] ?? 'guest',
            'detail' => mb_substr($cleanDetail, 0, 300),
        ], JSON_UNESCAPED_UNICODE);
        @file_put_contents($logPath, $entry . "\n", FILE_APPEND | LOCK_EX);
    }

    /**
     * Đọc danh sách sự kiện bảo mật mới nhất phục vụ trang Quản trị
     */
    public static function readSecurityLogs(string $eventFilter = '', int $limit = 200): array
    {
        $paths = [
            self::getSecurityAuditLogPath(),
            sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qc_security_audit.log',
        ];
        $seenPaths = [];
        $logs = [];

        foreach ($paths as $logFile) {
            $real = is_file($logFile) ? (realpath($logFile) ?: $logFile) : null;
            if (!$real || isset($seenPaths[$real])) {
                continue;
            }
            $seenPaths[$real] = true;
            $lines = file($real, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach (array_reverse($lines) as $line) {
                $item = json_decode($line, true);
                if (!is_array($item)) {
                    continue;
                }
                if ($eventFilter !== '' && ($item['event'] ?? '') !== $eventFilter) {
                    continue;
                }
                $logs[] = $item;
                if (count($logs) >= $limit) {
                    return $logs;
                }
            }
        }
        return $logs;
    }

    /**
     * Lấy khóa bí mật HMAC dùng để ký chống giả mạo Phiếu Kiểm Định QC
     */
    private static function getCertificateSigningKey(): string
    {
        $envKey = trim((string)(getenv('CERT_SIGNING_SECRET') ?: getenv('AI_API_KEY') ?: ''));
        if ($envKey !== '') {
            return $envKey;
        }
        $keyFile = self::getPrivateSecurityDir() . DIRECTORY_SEPARATOR . 'cert_hmac.key';
        if (is_file($keyFile)) {
            $saved = trim((string)@file_get_contents($keyFile));
            if (strlen($saved) >= 32) {
                return $saved;
            }
        }
        $generated = bin2hex(random_bytes(32));
        @file_put_contents($keyFile, $generated, LOCK_EX);
        return $generated;
    }

    /**
     * Ký số HMAC-SHA256 cho biên bản kiểm định bề mặt (chống chỉnh sửa kết quả in giấy)
     */
    public static function signInspectionCertificate(array $inspection): string
    {
        $canonical = implode('|', [
            (int)($inspection['id'] ?? 0),
            (string)($inspection['product_code'] ?? ''),
            (string)($inspection['batch_no'] ?? ''),
            (string)($inspection['final_status'] ?? ''),
            (int)($inspection['defect_count'] ?? 0),
            (string)($inspection['created_at'] ?? ''),
        ]);
        return substr(hash_hmac('sha256', $canonical, self::getCertificateSigningKey()), 0, 24);
    }

    public static function verifyInspectionCertificate(array $inspection, string $signature): bool
    {
        if ($signature === '' || strlen($signature) !== 24) {
            return false;
        }
        $expected = self::signInspectionCertificate($inspection);
        return hash_equals($expected, strtolower(trim($signature)));
    }
}
