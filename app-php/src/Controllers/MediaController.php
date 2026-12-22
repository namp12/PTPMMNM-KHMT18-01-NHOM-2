<?php

namespace App\Controllers;

use App\Services\EvidenceStorage;
use App\Services\SecurityHelper;

class MediaController
{
    /**
     * Phục vụ tệp ảnh bằng chứng (Raw / Annotated) qua kiểm tra phiên đăng nhập và/hoặc Signed URL HMAC-SHA256.
     */
    public function serve(): void
    {
        $ref = EvidenceStorage::extractRef((string)($_GET['ref'] ?? ''));
        $exp = (int)($_GET['exp'] ?? 0);
        $sig = (string)($_GET['sig'] ?? '');

        $user = AuthController::checkAuth();
        $hasValidSignature = EvidenceStorage::verifySignedParams($ref, $exp, $sig);

        // Bắt buộc phải đăng nhập HOẶC có chữ ký Signed URL còn hạn (phục vụ trang verify_certificate/in phiếu)
        if ($user === null && !$hasValidSignature) {
            SecurityHelper::logSecurityEvent('MEDIA_ACCESS_DENIED', "ref={$ref}");
            http_response_code(403);
            exit('403 Forbidden - Yêu cầu xác thực hoặc Signed URL hợp lệ.');
        }

        $absPath = EvidenceStorage::resolvePhysicalPath($ref);
        if ($absPath === null || !is_file($absPath)) {
            http_response_code(404);
            exit('404 Not Found');
        }

        $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
        $mimeMap = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'bmp'  => 'image/bmp',
        ];
        if (!isset($mimeMap[$ext])) {
            http_response_code(403);
            exit('403 Unsupported Media Type');
        }

        $etag = '"' . md5($absPath . '|' . filemtime($absPath) . '|' . filesize($absPath)) . '"';
        if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string)$_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
            http_response_code(304);
            exit;
        }

        header('Content-Type: ' . $mimeMap[$ext]);
        header('Content-Length: ' . (string)filesize($absPath));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=300');
        header('ETag: ' . $etag);
        header('Content-Disposition: inline; filename="' . basename($absPath) . '"');
        readfile($absPath);
        exit;
    }
}
