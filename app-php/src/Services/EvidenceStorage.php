<?php

namespace App\Services;

class EvidenceStorage
{
    private static function getSigningSecret(): string
    {
        $envSecret = trim((string)(getenv('MEDIA_SIGNING_KEY') ?: getenv('CERT_SIGNING_KEY') ?: getenv('AI_API_KEY') ?: ''));
        if ($envSecret !== '') {
            return hash('sha256', 'qms-media-v1|' . $envSecret);
        }
        $secretFile = self::protectedRoot() . DIRECTORY_SEPARATOR . '.media_hmac_key';
        if (is_file($secretFile)) {
            $k = trim((string)@file_get_contents($secretFile));
            if (strlen($k) >= 32) {
                return $k;
            }
        }
        $generated = bin2hex(random_bytes(32));
        @file_put_contents($secretFile, $generated);
        return $generated;
    }

    public static function protectedRoot(): string
    {
        $dir = __DIR__ . '/../../storage/evidence';
        if (!is_dir($dir . '/raw')) {
            @mkdir($dir . '/raw', 0750, true);
        }
        if (!is_dir($dir . '/annotated')) {
            @mkdir($dir . '/annotated', 0750, true);
        }
        return realpath($dir) ?: $dir;
    }

    public static function legacyPublicStorageRoot(): string
    {
        $dir = __DIR__ . '/../../public/storage';
        return realpath($dir) ?: $dir;
    }

    public static function getStorageDirectories(): array
    {
        $prot = self::protectedRoot();
        $leg = self::legacyPublicStorageRoot();
        return [
            'raw_dir'            => $prot . DIRECTORY_SEPARATOR . 'raw' . DIRECTORY_SEPARATOR,
            'annotated_dir'      => $prot . DIRECTORY_SEPARATOR . 'annotated' . DIRECTORY_SEPARATOR,
            'legacy_uploads_dir' => $leg . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR,
            'legacy_results_dir' => $leg . DIRECTORY_SEPARATOR . 'results' . DIRECTORY_SEPARATOR,
        ];
    }

    /**
     * Lưu ảnh gốc (Raw Evidence) ra ngoài web root và tính mã băm SHA-256 bất biến.
     *
     * @return array{ref: string, abs_path: string, sha256: string}|null
     */
    public static function storeUploadedRaw(string $tmpFile, string $ext, string $prefix = 'raw'): ?array
    {
        $safeExt = preg_replace('/[^a-z0-9]/', '', strtolower($ext)) ?: 'jpg';
        $safePrefix = preg_replace('/[^a-z0-9_-]/i', '', $prefix) ?: 'raw';
        $fileName = $safePrefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(16)) . '.' . $safeExt;
        $rawDir = self::protectedRoot() . DIRECTORY_SEPARATOR . 'raw';
        $dest = $rawDir . DIRECTORY_SEPARATOR . $fileName;

        $moved = is_uploaded_file($tmpFile)
            ? @move_uploaded_file($tmpFile, $dest)
            : @copy($tmpFile, $dest);

        if (!$moved || !is_file($dest)) {
            return null;
        }

        $sha256 = hash_file('sha256', $dest) ?: '';
        return [
            'ref'      => 'evidence/raw/' . $fileName,
            'abs_path' => $dest,
            'sha256'   => $sha256,
        ];
    }

    /**
     * Lưu ảnh kết quả AI đã vẽ khung (Annotated) tách biệt hoàn toàn với ảnh gốc Raw.
     *
     * @return array{ref: string, abs_path: string}|null
     */
    public static function storeAnnotatedBytes(string $bytes, string $ext = 'jpg'): ?array
    {
        $safeExt = preg_replace('/[^a-z0-9]/', '', strtolower($ext)) ?: 'jpg';
        $fileName = 'ann_' . date('Ymd_His') . '_' . bin2hex(random_bytes(12)) . '.' . $safeExt;
        $annDir = self::protectedRoot() . DIRECTORY_SEPARATOR . 'annotated';
        $dest = $annDir . DIRECTORY_SEPARATOR . $fileName;

        if (@file_put_contents($dest, $bytes) === false) {
            return null;
        }

        return [
            'ref'      => 'evidence/annotated/' . $fileName,
            'abs_path' => $dest,
        ];
    }

    /**
     * Trích xuất mã tham chiếu lưu trữ gốc (ref) từ chuỗi DB hoặc từ URL media đã ký.
     */
    public static function extractRef(?string $refOrUrl): string
    {
        $val = trim((string)$refOrUrl);
        if ($val === '') {
            return '';
        }
        if (str_contains($val, 'page=media') && str_contains($val, 'ref=')) {
            $parts = parse_url($val);
            if (!empty($parts['query'])) {
                parse_str($parts['query'], $q);
                if (!empty($q['ref']) && is_string($q['ref'])) {
                    $val = $q['ref'];
                }
            }
        }
        return ltrim(str_replace('\\', '/', $val), '/');
    }

    /**
     * Phân giải tham chiếu ảnh về đường dẫn vật lý an toàn (hỗ trợ cả evidence/* ngoài web root và storage/* cũ).
     */
    public static function resolvePhysicalPath(?string $refOrUrl): ?string
    {
        $ref = self::extractRef($refOrUrl);
        if ($ref === '' || str_contains($ref, '..')) {
            return null;
        }

        if (str_starts_with($ref, 'evidence/')) {
            $sub = substr($ref, strlen('evidence/'));
            return SecurityHelper::resolvePathWithin(self::protectedRoot(), $sub);
        }

        if (str_starts_with($ref, 'storage/')) {
            $sub = substr($ref, strlen('storage/'));
            return SecurityHelper::resolvePathWithin(self::legacyPublicStorageRoot(), $sub);
        }

        // Fallback nếu chỉ lưu uploads/... hoặc results/...
        return SecurityHelper::resolvePathWithin(self::legacyPublicStorageRoot(), $ref);
    }

    /**
     * Sinh URL có chữ ký HMAC-SHA256 và thời hạn (Signed URL) để hiển thị qua cổng kiểm soát quyền.
     */
    public static function signedUrl(?string $refOrUrl, int $ttlSeconds = 7200): ?string
    {
        $ref = self::extractRef($refOrUrl);
        if ($ref === '') {
            return null;
        }
        $exp = time() + max(60, $ttlSeconds);
        $sig = hash_hmac('sha256', $ref . '|' . $exp, self::getSigningSecret());
        return 'index.php?page=media&ref=' . rawurlencode($ref) . '&exp=' . $exp . '&sig=' . $sig;
    }

    public static function verifySignedParams(string $ref, int $exp, string $sig): bool
    {
        $cleanRef = self::extractRef($ref);
        if ($cleanRef === '' || $sig === '' || $exp < time()) {
            return false;
        }
        $expected = hash_hmac('sha256', $cleanRef . '|' . $exp, self::getSigningSecret());
        return hash_equals($expected, $sig);
    }

    /**
     * Xác minh tính toàn vẹn bằng chứng ảnh gốc (Evidence SHA-256 Integrity Check).
     *
     * @return array{status: string, expected_sha256: ?string, actual_sha256: ?string, is_valid: bool, label_vi: string}
     */
    public static function verifyIntegrity(array $inspection): array
    {
        $expected = !empty($inspection['raw_image_sha256']) ? strtolower(trim((string)$inspection['raw_image_sha256'])) : null;
        $rawRef = $inspection['raw_storage_ref'] ?? ($inspection['original_image'] ?? '');
        $absPath = self::resolvePhysicalPath((string)$rawRef);

        if ($absPath === null || !is_file($absPath)) {
            return [
                'status'          => 'MISSING',
                'expected_sha256' => $expected,
                'actual_sha256'   => null,
                'is_valid'        => false,
                'label_vi'        => 'Không tìm thấy tệp ảnh gốc trên kho lưu trữ',
            ];
        }

        $actual = strtolower((string)hash_file('sha256', $absPath));
        if ($expected === null || $expected === '') {
            return [
                'status'          => 'LEGACY_UNHASHED',
                'expected_sha256' => null,
                'actual_sha256'   => $actual,
                'is_valid'        => true,
                'label_vi'        => 'Bản ghi cũ trước QMS (SHA-256 hiện tại đã tính trực tiếp)',
            ];
        }

        $ok = hash_equals($expected, $actual);
        return [
            'status'          => $ok ? 'VERIFIED' : 'TAMPERED',
            'expected_sha256' => $expected,
            'actual_sha256'   => $actual,
            'is_valid'        => $ok,
            'label_vi'        => $ok
                ? 'Toàn vẹn bằng chứng SHA-256 khớp 100% (Raw tách biệt Annotated)'
                : 'CẢNH BÁO: Mã băm SHA-256 ảnh gốc đã bị thay đổi so với lúc thu thập!',
        ];
    }
}
